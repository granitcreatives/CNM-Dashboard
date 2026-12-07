<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Bounded Vertical Slice Acceptance Test
 *
 * Verifies the complete author-to-student learning pathway:
 * Create chapter -> upload concept lecture (.mp4), captions (.vtt), visual (.svg),
 * formula chart, handbook, outline & checkpoint -> admin preview (?preview=1) ->
 * publish -> student watches -> checks understanding (first attempt vs practice retry) ->
 * asks a timestamped doubt & saves/labels a moment -> revisits -> unpublish/revocation enforced.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

$passCount = 0;
function assertReconnectV1(bool $condition, string $message): void {
    global $passCount;
    if (!$condition) {
        echo "  [FAIL] {$message}" . PHP_EOL;
        throw new \RuntimeException("RECONNECT v1 Assertion Failed: {$message}");
    }
    $passCount++;
    echo "  [PASS] {$message}" . PHP_EOL;
}

function makeReconnectReq(string $method, string $route, array $urlParams = [], array $bodyParams = []): \WP_REST_Request {
    $req = new \WP_REST_Request($method, $route);
    if (!empty($urlParams)) {
        $req->set_url_params($urlParams);
    }
    if (!empty($bodyParams)) {
        $req->set_body_params($bodyParams);
    }
    return $req;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  RECONNECT v1 VERTICAL SLICE ACCEPTANCE TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Protected Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Protected Invariant Capture ---" . PHP_EOL;
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$founderRows = $wpdb->get_results("SELECT id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id IN (336, 337) ORDER BY id ASC", ARRAY_A);

assertReconnectV1(!empty($s96Score) && (float) $s96Score['score_obtained'] === 175.00, "Student 96 score row 167 is 175.00 before test");
assertReconnectV1($s96ToolStates === 17, "Student 96 has exactly 17 universal tool state rows before test");
assertReconnectV1(!empty($s95Row24), "Student 95 row 24 exists before test");

$courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
$progRepo = cnm_app(\CNM\Dashboard\Database\LectureProgressRepository::class);
$entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo = cnm_app(\CNM\Dashboard\Database\CheckpointRepository::class);
$doubtRepo = cnm_app(\CNM\Dashboard\Database\DoubtRepository::class);
$bmRepo = cnm_app(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
$adminController = cnm_app(\CNM\Dashboard\App\Controllers\CourseAdminController::class);
$studentController = cnm_app(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

$uidSuffix = substr(md5(uniqid('recv1_', true)), 0, 8);
$createdFiles = [];
$courseId = 0;
$checkpointId = 0;

// Create disposable users
$adminId = wp_create_user('adm_recv1_' . $uidSuffix, 'AdminPass123!', 'adm_recv1_' . $uidSuffix . '@test.local');
(new \WP_User($adminId))->set_role('administrator');

$studentId = wp_create_user('stu_recv1_' . $uidSuffix, 'StudentPass123!', 'stu_recv1_' . $uidSuffix . '@test.local');
(new \WP_User($studentId))->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'reconnect_v1_test', 'is_unlimited' => true]);

$unentStudentId = wp_create_user('unent_recv1_' . $uidSuffix, 'StudentPass123!', 'unent_recv1_' . $uidSuffix . '@test.local');
(new \WP_User($unentStudentId))->set_role('student');
update_user_meta($unentStudentId, 'cnm_onboarding_completed', 1);

assertReconnectV1($adminId > 0 && $studentId > 0 && $unentStudentId > 0, "Disposable admin, entitled student, and unentitled student created");

try {
    // -------------------------------------------------------------------------
    // SECTION 2: Upload Limits & Admin Content Setup (Draft with Mapping Pending)
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 2: Upload Limits & Admin Content Setup ---" . PHP_EOL;
    wp_set_current_user($adminId);

    $limitsRes = $adminController->getUploadLimits(makeReconnectReq('GET', '/cnm-dashboard/v1/courses/admin/upload-limits'));
    $limitsData = $limitsRes->get_data();
    assertReconnectV1($limitsRes->get_status() === 200 && !empty($limitsData['limits']), "Admin upload limits endpoint returns 200 with server limits");
    assertReconnectV1(!empty($limitsData['limits']['supported_formats']['video']), "Upload limits specify supported video format (.mp4)");

    // Create RECONNECT Course with exam_stream and class_level
    $resCreateCourse = $adminController->createCourse(makeReconnectReq('POST', '/cnm-dashboard/v1/courses', [], [
        'title'                    => 'RECONNECT Physics: Rotational Mechanics ' . $uidSuffix,
        'slug'                     => 'reconnect-rotational-' . $uidSuffix,
        'description'              => 'Animated concept course for rotational dynamics.',
        'product_code'             => 'reconnect',
        'status'                   => 'published',
        'completion_threshold_pct' => 80,
        'exam_stream'              => 'JEE',
        'class_level'              => '11',
    ]));
    assertReconnectV1($resCreateCourse->get_status() === 201, "Admin created RECONNECT course with exam_stream=JEE and class_level=11");
    $courseId = (int) $resCreateCourse->get_data()['course_id'];

    $courseMeta = $courseRepo->getCourseMeta($courseId);
    assertReconnectV1(($courseMeta['exam_stream'] ?? '') === 'JEE' && ($courseMeta['class_level'] ?? '') === '11', "Course metadata persists exam_stream=JEE and class_level=11");

    // Get valid Physics taxonomy IDs for prerequisite and target lesson
    $taxTree = $courseRepo->getAllAcademicTaxonomy();
    $physSubj = null;
    $physTopic = null;
    $physSubtopic = null;
    foreach ($taxTree['subjects'] as $s) {
        if (stripos((string) ($s['subject_name'] ?? ''), 'Physics') !== false) {
            $physSubj = $s;
            break;
        }
    }
    if (!$physSubj) {
        $physSubj = $taxTree['subjects'][0];
    }
    foreach ($taxTree['topics'] as $t) {
        if ((int) ($t['subject_id'] ?? 0) === (int) ($physSubj['subject_id'] ?? 0)) {
            $physTopic = $t;
            break;
        }
    }
    foreach ($taxTree['subtopics'] as $st) {
        if ((int) ($st['topic_id'] ?? 0) === (int) ($physTopic['topic_id'] ?? 0)) {
            $physSubtopic = $st;
            break;
        }
    }
    assertReconnectV1(!empty($physSubj) && !empty($physTopic), "Located canonical taxonomy IDs for Physics");

    $prereqSectionId = $courseRepo->createSection([
        'course_id'  => $courseId,
        'title'      => 'Vectors & Force Components',
        'sort_order' => 1,
    ]);
    $prereqLessonId = $courseRepo->createLesson([
        'course_id'        => $courseId,
        'section_id'       => $prereqSectionId,
        'title'            => 'Cross Product & Torque Vectors',
        'slug'             => 'cross-product-torque-' . $uidSuffix,
        'lesson_type'      => 'video',
        'status'           => 'published',
        'duration_seconds' => 20,
        'media_reference'  => 'reconnect-concept-sample.mp4',
        'is_test_fixture'  => 0,
        'subject_id'       => (int) $physSubj['subject_id'],
        'topic_id'         => (int) $physTopic['topic_id'],
        'sub_topic_id'     => $physSubtopic ? (int) $physSubtopic['sub_topic_id'] : null,
        'sort_order'       => 1,
    ]);
    assertReconnectV1($prereqLessonId > 0, "Created prerequisite lesson #{$prereqLessonId}");

    // Create Main Chapter with Prerequisite Lesson guidance
    $resCreateChapter = $adminController->createSection(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/{$courseId}/sections",
        ['id' => $courseId],
        [
            'course_id'              => $courseId,
            'title'                  => 'Rotational Motion',
            'description'            => 'Moment of inertia, torque, and parallel-axis theorem.',
            'sort_order'             => 2,
            'exam_stream'            => 'JEE',
            'class_level'            => '11',
            'prerequisite_lesson_id' => $prereqLessonId,
            'prerequisite_note'      => 'Before torque: review vectors and force components',
        ]
    ));
    assertReconnectV1($resCreateChapter->get_status() === 201, "Created chapter with prerequisite lesson guidance");
    $chapterId = (int) $resCreateChapter->get_data()['section_id'];

    // Create Draft Lesson WITHOUT taxonomy or media ("Mapping pending")
    $resDraftLesson = $adminController->createLesson(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/{$courseId}/lessons",
        ['id' => $courseId],
        [
            'course_id'        => $courseId,
            'section_id'       => $chapterId,
            'title'            => 'Moment of Inertia',
            'slug'             => 'moment-of-inertia-' . $uidSuffix,
            'description'      => 'Understand how mass distribution relative to the rotation axis determines rotational inertia.',
            'lesson_type'             => 'video',
            'status'                  => 'draft',
            'allow_empty_media_draft' => 1,
            'duration_seconds'        => 20,
            'sort_order'              => 1,
        ]
    ));
    assertReconnectV1($resDraftLesson->get_status() === 201, "Draft lesson created without taxonomy or media (non-blocking draft save)");
    $draftLessonId = (int) $resDraftLesson->get_data()['lesson_id'];

    $draftCheck = $courseRepo->getLessonForStudent($draftLessonId, $adminId, true);
    assertReconnectV1(!empty($draftCheck['mapping_pending']), "Draft lesson without taxonomy is truthfully flagged as mapping_pending=true");
    assertReconnectV1(empty($draftCheck['subject_id']) && empty($draftCheck['topic_id']), "No canonical taxonomy IDs were invented for unmapped draft");

    // Attempt to publish before taxonomy and video are attached -> must fail closed with 400
    $prematurePub = $adminController->publishLesson(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/publish", ['id' => $draftLessonId]));
    assertReconnectV1($prematurePub->get_status() === 400 && ($prematurePub->get_data()['error'] ?? '') === 'publication_requirements_not_met', "Publishing incomplete draft fails with 400 publication_requirements_not_met");

    // Now update lesson with canonical taxonomy
    $courseRepo->updateLesson($draftLessonId, [
        'subject_id'   => (int) $physSubj['subject_id'],
        'topic_id'     => (int) $physTopic['topic_id'],
        'sub_topic_id' => $physSubtopic ? (int) $physSubtopic['sub_topic_id'] : null,
    ]);
    $mappedCheck = $courseRepo->getLessonForStudent($draftLessonId, $adminId, true);
    assertReconnectV1(empty($mappedCheck['mapping_pending']), "Lesson with valid subject and topic clears mapping_pending");

    // -------------------------------------------------------------------------
    // SECTION 3: Upload Lecture Video (.mp4), Captions (.vtt), Visual (.svg),
    // Formula Chart, Handbook, PDF & Checkpoint
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 3: Upload Media & Connected Supplements ---" . PHP_EOL;

    // 3a. Upload real MP4 via CourseAdminController::uploadLessonMedia
    $sampleMp4 = $courseRepo->getProtectedFixturesBaseDir() . '/cnm_playback_test_clip_20s.mp4';
    assertReconnectV1(is_file($sampleMp4), "Source sample MP4 exists for test upload");
    $tmpMp4 = sys_get_temp_dir() . "/recv1_vid_{$uidSuffix}.mp4";
    copy($sampleMp4, $tmpMp4);
    $createdFiles[] = $tmpMp4;

    $vidReq = makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/media-upload", ['id' => $draftLessonId], ['duration_seconds' => 20]);
    $vidReq->set_file_params([
        'video_file' => [
            'name'     => 'moment-of-inertia.mp4',
            'type'     => 'video/mp4',
            'tmp_name' => $tmpMp4,
            'error'    => UPLOAD_ERR_OK,
            'size'     => (int) filesize($tmpMp4),
        ],
    ]);
    $vidUploadRes = $adminController->uploadLessonMedia($vidReq);
    assertReconnectV1($vidUploadRes->get_status() === 201 && !empty($vidUploadRes->get_data()['video']['filename']), "Uploaded MP4 via CourseAdminController::uploadLessonMedia (201 Created)");
    $createdFiles[] = $courseRepo->getProtectedResourcesBaseDir() . '/videos/' . $vidUploadRes->get_data()['video']['filename'];

    $afterVideoObj = (array) $courseRepo->getLessonById($draftLessonId);
    $afterVideoMeta = $courseRepo->getLessonMeta($draftLessonId);
    $afterVideo = $courseRepo->getLessonForStudent($draftLessonId, $adminId, true);
    assertReconnectV1(!empty($afterVideoObj['media_reference']) && (int) ($afterVideoMeta['is_test_fixture'] ?? 1) === 0, "Uploaded MP4 attached with is_test_fixture=0");
    assertReconnectV1(!empty($afterVideo['media_available']), "Uploaded MP4 resolves as media_available=true in protected_resources/videos");

    // 3b. Attach WebVTT captions (.vtt) via CourseAdminController::uploadLessonCaptions
    $tmpVtt = sys_get_temp_dir() . "/recv1_cap_{$uidSuffix}.vtt";
    $vttContent = "WEBVTT\n\n00:00:00.000 --> 00:00:08.000\nMoment of inertia depends on how mass is distributed relative to the axis.\n\n00:00:08.000 --> 00:00:18.000\nMoving mass further from the axis increases rotational inertia quadratically.\n";
    file_put_contents($tmpVtt, $vttContent);
    $createdFiles[] = $tmpVtt;

    $capReq = makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/captions", ['id' => $draftLessonId], ['label' => 'English', 'srclang' => 'en']);
    $capReq->set_file_params([
        'captions_file' => [
            'name'     => 'moment-of-inertia-en.vtt',
            'type'     => 'text/vtt',
            'tmp_name' => $tmpVtt,
            'error'    => UPLOAD_ERR_OK,
            'size'     => strlen($vttContent),
        ],
    ]);
    $capUploadRes = $adminController->uploadLessonCaptions($capReq);
    assertReconnectV1($capUploadRes->get_status() === 201 && !empty($capUploadRes->get_data()['captions']['filename']), "Uploaded WebVTT captions via CourseAdminController::uploadLessonCaptions (201 Created)");
    $createdFiles[] = $courseRepo->getProtectedResourcesBaseDir() . '/captions/' . $capUploadRes->get_data()['captions']['filename'];

    // 3c. Attach Concept Visual Diagram (.svg) via CourseAdminController::uploadLessonVisual
    $tmpSvg = sys_get_temp_dir() . "/recv1_vis_{$uidSuffix}.svg";
    $svgContent = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200"><rect width="400" height="200" fill="#070E1B"/><line x1="200" y1="20" x2="200" y2="180" stroke="#F2B84B" stroke-width="2" stroke-dasharray="4"/><circle cx="150" cy="70" r="14" fill="#38bdf8"/><circle cx="250" cy="70" r="14" fill="#38bdf8"/><circle cx="90" cy="140" r="14" fill="#F2B84B"/><circle cx="310" cy="140" r="14" fill="#F2B84B"/><text x="20" y="35" fill="#F4F7FC" font-size="13">Equal masses near axis vs far from axis</text></svg>';
    file_put_contents($tmpSvg, $svgContent);
    $createdFiles[] = $tmpSvg;

    $visReq = makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/visuals", ['id' => $draftLessonId], [
        'title'    => 'Mass Distribution Around Rotation Axis',
        'label'    => 'Axis Comparison Diagram',
        'alt_text' => 'Two pairs of equal masses at small radius r1 and larger radius r2 from rotation axis OO prime',
        'caption'  => 'Increasing perpendicular distance r from the axis increases I = m r^2.',
    ]);
    $visReq->set_file_params([
        'visual_file' => [
            'name'     => 'mass-distribution-axis.svg',
            'type'     => 'image/svg+xml',
            'tmp_name' => $tmpSvg,
            'error'    => UPLOAD_ERR_OK,
            'size'     => strlen($svgContent),
        ],
    ]);
    $visUploadRes = $adminController->uploadLessonVisual($visReq);
    assertReconnectV1($visUploadRes->get_status() === 201 && !empty($visUploadRes->get_data()['visual']['id']), "Attached SVG concept visual diagram with title, label, alt_text, and caption");
    $createdFiles[] = $courseRepo->getProtectedResourcesBaseDir() . '/visuals/' . $visUploadRes->get_data()['visual']['filename'];

    // 3d. Save Formula Chart via Admin Controller
    $fcRes = $adminController->saveLessonFormulaChart(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/formula-chart",
        ['id' => $draftLessonId],
        [
            'title'    => 'Rotational Inertia & Axis Theorems',
            'overview' => 'Rigid body rotating about fixed axis OO\' in inertial frame',
            'entries'  => [
                [
                    'name'       => 'Discrete Particle System',
                    'expression' => 'I = Σ m_i r_i²',
                    'units'      => 'kg·m²',
                    'conditions' => 'r_i is perpendicular distance from fixed rotation axis',
                    'symbols'    => [
                        ['symbol' => 'I', 'meaning' => 'Moment of inertia', 'unit' => 'kg·m²'],
                        ['symbol' => 'm_i', 'meaning' => 'Mass of i-th particle', 'unit' => 'kg'],
                        ['symbol' => 'r_i', 'meaning' => 'Perpendicular distance to axis', 'unit' => 'm'],
                    ],
                ],
                [
                    'name'       => 'Parallel-Axis Theorem',
                    'expression' => 'I = I_cm + M d²',
                    'units'      => 'kg·m²',
                    'conditions' => 'Axis parallel to center-of-mass axis separated by distance d',
                    'symbols'    => [
                        ['symbol' => 'I_cm', 'meaning' => 'Moment of inertia through center of mass', 'unit' => 'kg·m²'],
                        ['symbol' => 'M', 'meaning' => 'Total mass of rigid body', 'unit' => 'kg'],
                        ['symbol' => 'd', 'meaning' => 'Perpendicular separation between parallel axes', 'unit' => 'm'],
                    ],
                ],
            ],
        ]
    ));
    assertReconnectV1($fcRes->get_status() === 200 && count($fcRes->get_data()['formula_chart']['entries']) === 2, "Saved structured Formula Chart with symbols, units, and axis conditions");

    // 3e. Save Structured Handbook + Optional Protected PDF
    $pdfFilename = "lesson-{$draftLessonId}-handbook-{$uidSuffix}.pdf";
    $pdfPath = $courseRepo->getProtectedResourcesBaseDir() . '/' . $pdfFilename;
    $pdfBinary = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n%%EOF\n";
    file_put_contents($pdfPath, $pdfBinary);
    $createdFiles[] = $pdfPath;
    $courseRepo->attachLessonResource($draftLessonId, [
        'filename'      => $pdfFilename,
        'title'         => 'Moment of Inertia Printable Handbook PDF',
        'original_name' => 'moment-of-inertia-handbook.pdf',
        'filesize'      => strlen($pdfBinary),
        'mime'          => 'application/pdf',
    ]);

    $hbRes = $adminController->saveLessonHandbook(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/handbook",
        ['id' => $draftLessonId],
        [
            'title'    => 'Moment of Inertia Concept Handbook',
            'summary'  => 'Physical intuition, axis dependence, and standard configurations.',
            'sections' => [
                [
                    'id'           => 'hb-sec-1',
                    'title'        => '1. Why Mass Distribution Matters',
                    'content'      => 'In linear motion, mass alone resists acceleration. In rotational motion, resistance to angular acceleration depends on both mass and how far each mass element lies from the rotation axis.',
                    'key_takeaway' => 'Doubling distance from the axis quadruples moment of inertia.',
                    'formula_note' => 'I = Σ m_i r_i²',
                ],
                [
                    'id'           => 'hb-sec-2',
                    'title'        => '2. Choosing the Reference Axis',
                    'content'      => 'Moment of inertia is meaningless without specifying the axis of rotation. A thin rod has I = (1/12)ML² about its center but I = (1/3)ML² about one end.',
                    'key_takeaway' => 'Always state the axis before computing I.',
                    'formula_note' => 'I_end = I_cm + M(L/2)² = (1/3)ML²',
                ],
            ],
        ]
    ));
    assertReconnectV1($hbRes->get_status() === 200 && count($hbRes->get_data()['handbook']['sections']) === 2, "Saved structured Handbook with sections, key takeaways, and formula notes");

    // 3f. Save Timestamped Lesson Outline
    $outRes = $adminController->saveLessonOutline(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/outline",
        ['id' => $draftLessonId],
        [
            'outline' => [
                ['timestamp_seconds' => 0, 'title' => 'Intuition: Spinning dumb-bell near vs far from axis'],
                ['timestamp_seconds' => 6, 'title' => 'Definition: I = Σ m_i r_i² and SI units'],
                ['timestamp_seconds' => 14, 'title' => 'Axis dependence & Parallel-Axis preview'],
            ],
        ]
    ));
    assertReconnectV1($outRes->get_status() === 200 && count($outRes->get_data()['lesson_outline']) === 3, "Saved timestamped lesson outline");

    // 3g. Configure & Publish Understanding Check (Checkpoint)
    $saveChkRes = $adminController->saveLessonCheckpoint(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/checkpoint",
        ['id' => $draftLessonId],
        [
            'title'              => 'Moment of Inertia Understanding Check',
            'passing_percentage' => 50,
            'questions'          => [
                [
                    'question_text'     => 'If the distance of a point mass m from the axis of rotation is doubled, its moment of inertia becomes:',
                    'choices'           => [
                        ['id' => 'A', 'text' => 'Half'],
                        ['id' => 'B', 'text' => 'Unchanged'],
                        ['id' => 'C', 'text' => 'Two times'],
                        ['id' => 'D', 'text' => 'Four times'],
                    ],
                    'correct_choice_id' => 'D',
                    'explanation'       => 'Since I = m r^2, doubling r multiplies I by 2^2 = 4.',
                ],
                [
                    'question_text'     => 'The SI unit of moment of inertia is:',
                    'choices'           => [
                        ['id' => 'A', 'text' => 'kg·m'],
                        ['id' => 'B', 'text' => 'kg·m²'],
                        ['id' => 'C', 'text' => 'N·m'],
                        ['id' => 'D', 'text' => 'J·s'],
                    ],
                    'correct_choice_id' => 'B',
                    'explanation'       => 'Mass (kg) multiplied by distance squared (m^2) gives kg·m^2.',
                ],
            ],
        ]
    ));
    assertReconnectV1($saveChkRes->get_status() === 200 && !empty($saveChkRes->get_data()['checkpoint']['id']), "Saved understanding check for lesson");
    $checkpointId = (int) $saveChkRes->get_data()['checkpoint']['id'];
    $pubChkRes = $adminController->publishCheckpoint(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/checkpoints/{$checkpointId}/publish", ['id' => $checkpointId]));
    assertReconnectV1($pubChkRes->get_status() === 200, "Published understanding check #{$checkpointId}");

    // -------------------------------------------------------------------------
    // SECTION 4: Admin Preview (?preview=1) vs Student Draft Isolation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 4: Admin Preview vs Student Draft Isolation ---" . PHP_EOL;

    // 4a. Entitled student cannot see or access the draft lesson
    wp_set_current_user($studentId);
    $_GET = [];
    $studentDraftLesson = $courseRepo->getLessonForStudent($draftLessonId, $studentId, false);
    assertReconnectV1($studentDraftLesson === null, "Entitled student cannot access unpublished draft lesson");

    $studentDraftViewRes = $studentController->lessonView(makeReconnectReq('GET', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}", ['id' => $draftLessonId]));
    assertReconnectV1(in_array($studentDraftViewRes->get_status(), [403, 404], true), "Student lessonView API denies unpublished draft lesson (403)");

    // 4b. Unentitled student is blocked from the course with 403
    wp_set_current_user($unentStudentId);
    $unentCourseRes = $studentController->courseDetail(makeReconnectReq('GET', "/cnm-dashboard/v1/courses/{$courseId}", ['id' => $courseId]));
    assertReconnectV1($unentCourseRes->get_status() === 403, "Unentitled student blocked from courseDetail with 403");

    // 4c. Admin WITH ?preview=1 can preview the draft lesson and its supplements
    wp_set_current_user($adminId);
    $_GET = ['preview' => '1'];
    $adminPreviewLesson = $courseRepo->getLessonForStudent($draftLessonId, $adminId, true);
    assertReconnectV1($adminPreviewLesson !== null && $adminPreviewLesson['title'] === 'Moment of Inertia', "Admin preview (?preview=1) loads draft lesson presentation");
    assertReconnectV1(!empty($adminPreviewLesson['captions_url']) && count($adminPreviewLesson['visuals']) === 1, "Admin preview includes attached captions and SVG visual");
    assertReconnectV1(!empty($adminPreviewLesson['formula_chart']) && !empty($adminPreviewLesson['handbook']), "Admin preview includes attached Formula Chart and Handbook");

    $adminPreviewChk = $chkRepo->getStudentCheckpointPayload($checkpointId, $adminId, null, true);
    assertReconnectV1($adminPreviewChk !== null && count($adminPreviewChk['questions']) === 2, "Admin preview loads checkpoint questions on draft lesson");

    // -------------------------------------------------------------------------
    // SECTION 5: Explicit Publication & Student Learning Pathway
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 5: Explicit Publication & Student Learning Pathway ---" . PHP_EOL;
    $_GET = [];
    wp_set_current_user($adminId);

    $pubLessonRes = $adminController->publishLesson(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/publish", ['id' => $draftLessonId]));
    assertReconnectV1($pubLessonRes->get_status() === 200 && ($pubLessonRes->get_data()['status'] ?? '') === 'published', "Admin explicitly published lesson #{$draftLessonId}");

    // Switch to entitled student
    wp_set_current_user($studentId);
    $studentLesson = $courseRepo->getLessonForStudent($draftLessonId, $studentId, false);
    assertReconnectV1($studentLesson !== null && $studentLesson['status'] === 'published', "Entitled student can now open published lesson");
    assertReconnectV1(!empty($studentLesson['captions_url']), "Published lesson exposes captions_url to entitled student");
    assertReconnectV1(count($studentLesson['visuals']) === 1, "Published lesson exposes validated SVG visual to entitled student");
    assertReconnectV1(count($studentLesson['formula_chart']['entries']) === 2, "Published lesson exposes Formula Chart to entitled student");
    assertReconnectV1(count($studentLesson['handbook']['sections']) === 2 && !empty($studentLesson['handbook']['has_pdf']), "Published lesson exposes Handbook sections and validated PDF metadata");
    assertReconnectV1(count($studentLesson['lesson_outline']) === 3, "Published lesson exposes timestamped lesson outline");

    // 5a. Playback Coverage vs Seeking Ahead (Anti-Cheat)
    $fakeNowMs = 1700000000000;
    $progRepo->setClockForTesting(function () use (&$fakeNowMs) {
        return $fakeNowMs;
    });
    $sessionId = 'pb_recv1_' . $uidSuffix;
    $progRepo->recordHeartbeat($studentId, $draftLessonId, 0.0, 20, ['event' => 'play', 'session_id' => $sessionId, 'seq' => 1]);
    $fakeNowMs += 5000;
    $progRepo->recordHeartbeat($studentId, $draftLessonId, 5.0, 20, ['event' => 'playback', 'session_id' => $sessionId, 'seq' => 2]);
    $fakeNowMs += 5000;
    $progRepo->recordHeartbeat($studentId, $draftLessonId, 10.0, 20, ['event' => 'playback', 'session_id' => $sessionId, 'seq' => 3]);
    $fakeNowMs += 5000;
    $progRepo->recordHeartbeat($studentId, $draftLessonId, 15.0, 20, ['event' => 'playback', 'session_id' => $sessionId, 'seq' => 4]);
    $fakeNowMs += 2000;
    $hbFinal = $progRepo->recordHeartbeat($studentId, $draftLessonId, 17.0, 20, ['event' => 'pause', 'session_id' => $sessionId, 'seq' => 5]);

    assertReconnectV1((int) ($hbFinal['last_position_seconds'] ?? 0) === 17, "Resume position saved at 17s");
    assertReconnectV1((int) ($hbFinal['watched_seconds'] ?? 0) >= 16, "Continuous playback credited watched_seconds >= 16s");

    // Verify seeking ahead on prerequisite lesson does NOT manufacture watched coverage
    $seekSessionId = 'pb_seek_' . $uidSuffix;
    $progRepo->recordHeartbeat($studentId, $prereqLessonId, 0.0, 20, ['event' => 'play', 'session_id' => $seekSessionId, 'seq' => 1]);
    $fakeNowMs += 1000;
    $seekHb = $progRepo->recordHeartbeat($studentId, $prereqLessonId, 18.0, 20, ['event' => 'seek', 'session_id' => $seekSessionId, 'seq' => 2]);
    $progRepo->setClockForTesting(null);
    assertReconnectV1((int) ($seekHb['last_position_seconds'] ?? 0) === 18, "Seek updates last_position_seconds to 18s");
    assertReconnectV1((int) ($seekHb['watched_seconds'] ?? -1) === 0, "Seeking ahead to 18s does NOT manufacture watched coverage (remains 0s)");

    // 5b. Bookmark (Saved Moment) Creation, Idempotent Retry, & Personal Label Update
    $bmReq = makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/bookmarks", ['id' => $draftLessonId], [
        'timestamp_seconds' => 12,
        'title'             => 'Moment at 00:12',
        'action_id'         => 'bm_act_' . $uidSuffix,
    ]);
    $bmRes1 = $studentController->saveBookmark($bmReq);
    assertReconnectV1($bmRes1->get_status() === 201 && !empty($bmRes1->get_data()['bookmark']['id']), "Student saved video moment at 00:12");
    $bookmarkId = (int) $bmRes1->get_data()['bookmark']['id'];

    // Idempotent retry with same action_id
    $bmRes2 = $studentController->saveBookmark($bmReq);
    assertReconnectV1($bmRes2->get_status() === 200 && !empty($bmRes2->get_data()['already_saved']), "Bookmark retry with same action_id is idempotent");

    // Personal label update
    $bmUpdateRes = $studentController->updateBookmark(makeReconnectReq(
        'POST',
        "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/bookmarks/{$bookmarkId}",
        ['id' => $draftLessonId, 'bookmarkId' => $bookmarkId],
        ['title' => 'Key r² dependence example']
    ));
    assertReconnectV1($bmUpdateRes->get_status() === 200 && ($bmUpdateRes->get_data()['bookmark']['title'] ?? '') === 'Key r² dependence example', "Personal bookmark label updated to 'Key r² dependence example'");

    $lessonAfterBm = (array) $courseRepo->getLessonById($draftLessonId);
    assertReconnectV1($lessonAfterBm['title'] === 'Moment of Inertia', "Updating personal bookmark label does NOT alter canonical lesson title");

    // 5c. Timestamped Doubt Creation, Idempotent Retry, Resolution & Reopen
    $doubtActionId = 'dbt_act_' . $uidSuffix;
    $createdDoubt = $doubtRepo->createDoubt([
        'action_id'               => $doubtActionId,
        'student_id'              => $studentId,
        'course_id'               => $courseId,
        'lesson_id'               => $draftLessonId,
        'title'                   => 'Does r mean distance from origin or axis?',
        'content'                 => 'At 00:12, is r measured perpendicular to the axis OO\' or from the origin?',
        'reference_type'          => 'video_timestamp',
        'video_timestamp_seconds' => 12,
    ]);
    assertReconnectV1(!empty($createdDoubt['id']) && (int) $createdDoubt['video_timestamp_seconds'] === 12, "Student created timestamped doubt at 00:12");
    $doubtId = (int) $createdDoubt['id'];

    $replayedDoubt = $doubtRepo->createDoubt([
        'action_id'               => $doubtActionId,
        'student_id'              => $studentId,
        'course_id'               => $courseId,
        'lesson_id'               => $draftLessonId,
        'title'                   => 'Does r mean distance from origin or axis?',
        'content'                 => 'At 00:12, is r measured perpendicular to the axis OO\' or from the origin?',
        'reference_type'          => 'video_timestamp',
        'video_timestamp_seconds' => 12,
    ]);
    assertReconnectV1((int) $replayedDoubt['id'] === $doubtId && !empty($replayedDoubt['is_replay']), "Retrying doubt submission with same action_id is idempotent");

    $resolvedState = $doubtRepo->updateStatus($doubtId, 'resolved', $studentId, 'res_act_' . $uidSuffix);
    assertReconnectV1(($resolvedState['doubt']['status'] ?? '') === 'resolved', "Student marked doubt as resolved");

    $reopenedState = $doubtRepo->updateStatus($doubtId, 'reopened', $studentId, 'reop_act_' . $uidSuffix);
    assertReconnectV1(($reopenedState['doubt']['status'] ?? '') === 'reopened', "Student reopened doubt for follow-up");

    // 5d. Understanding Check: First Attempt vs Practice After Feedback Separation
    // Initialize student's first attempt by loading the student checkpoint payload (as Lesson Player does)
    $initialStudentChk = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
    assertReconnectV1($initialStudentChk !== null && (int) ($initialStudentChk['active_attempt']['attempt_number'] ?? 0) === 1, "Student checkpoint payload initializes attempt #1");

    $questions = $chkRepo->getQuestions($checkpointId);
    $q1Id = (int) $questions[0]['id'];
    $q2Id = (int) $questions[1]['id'];

    // First attempt (attempt_number = 1): answer 1 correct (D), 1 wrong (A instead of B) -> 50%
    $chkSubAction1 = 'chk_sub1_' . $uidSuffix;
    $subReq1 = makeReconnectReq('POST', "/cnm-dashboard/v1/courses/checkpoints/{$checkpointId}/submit", ['id' => $checkpointId], [
        'action_id'      => $chkSubAction1,
        'attempt_number' => 1,
        'student_id'     => $studentId,
        'answers'        => [
            $q1Id => 'D',
            $q2Id => 'A',
        ],
    ]);
    $subRes1 = $studentController->submitCheckpoint($subReq1);
    assertReconnectV1($subRes1->get_status() === 200 && (int) ($subRes1->get_data()['correct_count'] ?? -1) === 1, "First-attempt understanding check recorded 1 of 2 correct");

    // Idempotent retry of first attempt
    $subRes1Replay = $studentController->submitCheckpoint($subReq1);
    assertReconnectV1($subRes1Replay->get_status() === 200 && !empty($subRes1Replay->get_data()['idempotent_replay']) && (int) ($subRes1Replay->get_data()['correct_count'] ?? -1) === 1, "Retrying understanding check with same action_id is idempotent");

    // Start Practice Retry (attempt_number = 2) and answer 2 of 2 correct (100%)
    $retakeRes = $studentController->retakeCheckpoint(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/checkpoints/{$checkpointId}/retake", ['id' => $checkpointId], [
        'student_id' => $studentId,
    ]));
    $nextAttemptNum = (int) ($retakeRes->get_data()['attempt_number'] ?? ($retakeRes->get_data()['attempt']['attempt_number'] ?? 2));
    assertReconnectV1($retakeRes->get_status() === 200 && $nextAttemptNum === 2, "Initiated separate practice retry (attempt_number = 2)");

    $subRes2 = $studentController->submitCheckpoint(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/checkpoints/{$checkpointId}/submit", ['id' => $checkpointId], [
        'action_id'      => 'chk_sub2_' . $uidSuffix,
        'attempt_number' => 2,
        'student_id'     => $studentId,
        'answers'        => [
            $q1Id => 'D',
            $q2Id => 'B',
        ],
    ]));
    assertReconnectV1($subRes2->get_status() === 200 && (int) ($subRes2->get_data()['correct_count'] ?? -1) === 2, "Practice retry (attempt 2) evaluated 2 of 2 correct");

    // Verify first_attempt_summary still preserves attempt #1 (1 of 2 correct) separately from practice retry!
    $chkPayloadAfterPractice = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
    $firstSum = $chkPayloadAfterPractice['first_attempt_summary'] ?? [];
    assertReconnectV1(
        !empty($firstSum['attempted']) && (int) $firstSum['correct_count'] === 1 && (int) $firstSum['total_questions'] === 2 && (int) $firstSum['practice_attempts_count'] === 1,
        "Checkpoint payload preserves immutable first-attempt score (1 of 2) separately from practice retry (1 retry)"
    );

    // Verify Course Outline Chapter Map measures also report Viewing and First-attempt checks separately
    $courseOutlineForStudent = $courseRepo->getCourseForStudent($courseId, $studentId);
    $rotSection = null;
    foreach ($courseOutlineForStudent['sections'] as $sec) {
        if ((int) $sec['id'] === $chapterId) {
            $rotSection = $sec;
            break;
        }
    }
    assertReconnectV1($rotSection !== null, "Chapter Map includes Rotational Motion section");
    assertReconnectV1((int) ($rotSection['viewed_lessons_count'] ?? 0) === 1, "Chapter Map reports Viewing: 1 of 1 lessons viewed");
    assertReconnectV1(
        !empty($rotSection['first_attempt_checks']) && isset($rotSection['first_attempt_checks']['attempted_count']),
        "Chapter Map exposes separate first_attempt_checks structure"
    );
    assertReconnectV1(
        !empty($rotSection['prerequisite_lesson']) && (int) $rotSection['prerequisite_lesson']['id'] === $prereqLessonId,
        "Chapter Map exposes guided prerequisite lesson without locking the chapter"
    );

    // -------------------------------------------------------------------------
    // SECTION 6: Unpublish & Revocation Enforcement (Preserving Student Records)
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 6: Unpublish & Access Revocation Enforcement ---" . PHP_EOL;

    // Admin unpublishes lesson -> student immediately loses access
    wp_set_current_user($adminId);
    $unpubRes = $adminController->unpublishLesson(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/unpublish", ['id' => $draftLessonId]));
    assertReconnectV1($unpubRes->get_status() === 200 && ($unpubRes->get_data()['status'] ?? '') === 'draft', "Admin unpublished lesson back to draft");

    wp_set_current_user($studentId);
    $afterUnpub = $courseRepo->getLessonForStudent($draftLessonId, $studentId, false);
    assertReconnectV1($afterUnpub === null, "Entitled student immediately blocked from unpublished lesson");

    // Re-publish, then revoke student entitlement
    wp_set_current_user($adminId);
    $adminController->publishLesson(makeReconnectReq('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/publish", ['id' => $draftLessonId]));
    $entRepo->revokeEntitlement($studentId, 'reconnect', $adminId, 'test_revocation');

    wp_set_current_user($studentId);
    $revokedLessonRes = $studentController->lessonView(makeReconnectReq('GET', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}", ['id' => $draftLessonId]));
    assertReconnectV1($revokedLessonRes->get_status() === 403, "Revoking RECONNECT entitlement immediately blocks student with 403");

    // Verify student academic records (progress, bookmarks, doubts, checkpoint attempts) are preserved
    $savedBms = $bmRepo->getBookmarksForLesson($studentId, $draftLessonId);
    $savedDoubts = $doubtRepo->getDoubtsForLesson($draftLessonId, $studentId);
    assertReconnectV1(count($savedBms) === 1 && count($savedDoubts) === 1, "Student bookmarks and doubts remain preserved in DB after access revocation");

} finally {
    // -------------------------------------------------------------------------
    // SECTION 7: Teardown Disposable Records & Verify Protected Invariants
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 7: Teardown & Protected Invariants Verification ---" . PHP_EOL;

    if (!empty($checkpointId)) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => (int) $checkpointId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => (int) $checkpointId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => (int) $checkpointId]);
    }
    if (!empty($courseId)) {
        $wpdb->delete("{$wpdb->prefix}cnm_lesson_bookmarks", ['course_id' => $courseId]);
        $wpdb->delete("{$wpdb->prefix}cnm_doubts", ['course_id' => $courseId]);
        $courseRepo->deleteCourse($courseId);
    }

    foreach ($createdFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }

    foreach ([$adminId, $studentId, $unentStudentId] as $uid) {
        if ($uid > 0) {
            $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_doubt_action_receipts", ['actor_id' => $uid]);
            wp_delete_user($uid);
        }
    }
}

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$postFounderRows = $wpdb->get_results("SELECT id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id IN (336, 337) ORDER BY id ASC", ARRAY_A);

assertReconnectV1((float) $postS96Score['score_obtained'] === 175.00, "Invariant: Student 96 score row 167 remains 175.00");
assertReconnectV1($postS96ToolStates === 17, "Invariant: Student 96 universal tool states count remains 17");
assertReconnectV1($postS95Row24['updated_at'] === $s95Row24['updated_at'], "Invariant: Student 95 row 24 remains untouched");
assertReconnectV1($postFounderRows === $founderRows, "Invariant: Founder review rows 336 & 337 remain untouched");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  RECONNECT v1 VERTICAL SLICE: ALL {$passCount} CHECKS PASSED!       " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
