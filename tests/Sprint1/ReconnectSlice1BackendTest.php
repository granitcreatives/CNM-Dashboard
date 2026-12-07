<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 1 Focused Backend Acceptance Test
 *
 * Verifies the authorised RECONNECT v1 Slice 1 scope:
 * 1. Shared RECONNECT visual shell & navigation context.
 * 2. First-visit Home (Board 1) with honest unassessed state and zero invented progress.
 * 3. Returning Home (Board 2) with Continue Learning, exact resume seconds, linked today's mission,
 *    honest subject cards, and revisit moments/doubts.
 * 4. Subject & Chapter Map (Board 3) with subject tab switching, accordion collapse/expand,
 *    separate honest measures (viewing coverage, first-attempt checks, Rank Snapshot self-rating),
 *    and guided prerequisite banners.
 * 5. Honest availability & error handling (Board 4) with graceful degradation and zero raw SQL leaks.
 * 6. Safe GET requests (zero database writes on view rendering).
 * 7. Strict preservation of all protected database invariants before and after test.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

$passCount = 0;
$failCount = 0;

function rs1Assert(bool $condition, string $message): void {
    global $passCount, $failCount;
    if (!$condition) {
        $failCount++;
        echo "  [FAIL] {$message}" . PHP_EOL;
        throw new \RuntimeException("RECONNECT Slice 1 Assertion Failed: {$message}");
    }
    $passCount++;
    echo "  [PASS] {$message}" . PHP_EOL;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  RECONNECT v1 SLICE 1 FOCUSED BACKEND ACCEPTANCE TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Protected Database Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Protected Invariant Capture ---" . PHP_EOL;
$p = $wpdb->prefix;
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = $wpdb->get_results("SELECT id, tool_type, tool_key, data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 96 ORDER BY id ASC", ARRAY_A);
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$revHistoryBefore = $wpdb->get_results("SELECT * FROM {$p}cnm_review_history WHERE id IN (336, 337) ORDER BY id ASC", ARRAY_A);

$s96ScoreHashBefore = md5(serialize($s96ScoreBefore));
$s96ToolsHashBefore = md5(serialize($s96ToolsBefore));
$s95Row24HashBefore = md5(serialize($s95Row24Before));
$revHistoryHashBefore = md5(serialize($revHistoryBefore));

rs1Assert($s96ScoreBefore && (float) $s96ScoreBefore['score_obtained'] === 175.00, "Student 96 score_id 167 = 175.00 before test");
rs1Assert(count($s96ToolsBefore) === 17, "Student 96 has exactly 17 universal tool states before test");
rs1Assert(!empty($s95Row24Before['updated_at']), "Student 95 row 24 exists before test");
rs1Assert(count($revHistoryBefore) === 2, "Founder review history rows 336 & 337 exist before test");

$courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
$studentController = cnm_app(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

$uidSuffix = substr(md5(uniqid('rs1_', true)), 0, 8);
$disposableUserIds = [];
$disposableCourseIds = [];
$disposableProgressIds = [];
$disposableBookmarkIds = [];

try {
    // -------------------------------------------------------------------------
    // SECTION 2: Taxonomy Truthfulness & Absence of Title Keyword Guessing
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 2: Taxonomy Truthfulness & Course Resolution ---" . PHP_EOL;

    // Test that a course with no taxonomy mapping returns mapping_pending or null subject, NOT a guessed title
    $wpdb->insert("{$p}cnm_courses", [
        'title'        => 'Chemical Thermodynamics & Gas Laws for NEET',
        'slug'         => 'chem-thermo-' . $uidSuffix,
        'description'  => 'Chemistry course for testing taxonomy truthfulness',
        'status'       => 'published',
        'product_code' => 'RECONNECT',
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $unmappedCourseId = (int) $wpdb->insert_id;
    $disposableCourseIds[] = $unmappedCourseId;

    // Create a disposable student
    $firstVisitStudentId = wp_create_user('stu_first_' . $uidSuffix, 'Pass123!', 'stu_first_' . $uidSuffix . '@test.local');
    (new \WP_User($firstVisitStudentId))->set_role('student');
    update_user_meta($firstVisitStudentId, 'cnm_onboarding_completed', 1);
    $entRepo->grantEntitlement($firstVisitStudentId, 'reconnect', ['source' => 'rs1_test', 'is_unlimited' => true]);
    $disposableUserIds[] = $firstVisitStudentId;

    // Course repository should NOT guess "Chemistry" simply from title keyword "Chemical"
    $unmappedDetail = $courseRepo->getCourseForStudent($unmappedCourseId, $firstVisitStudentId, true);
    rs1Assert(empty($unmappedDetail['subject_name']), "Unmapped course has subject_name null/empty (no title keyword guessing)");
    rs1Assert(($unmappedDetail['taxonomy_status'] ?? '') === 'mapping_pending', "Unmapped course has taxonomy_status = mapping_pending");

    // Test with canonical academic taxonomy mapping: Subject ID 2 = Physics
    $wpdb->insert("{$p}cnm_courses", [
        'title'        => 'Rotational Motion & Mechanics',
        'slug'         => 'rot-motion-' . $uidSuffix,
        'description'  => 'Physics Mechanics',
        'status'       => 'published',
        'product_code' => 'RECONNECT',
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $physicsCourseId = (int) $wpdb->insert_id;
    $disposableCourseIds[] = $physicsCourseId;

    // Map to Subject 2 (Physics) in course meta
    $courseRepo->saveCourseMeta($physicsCourseId, ['subject_id' => 2]);

    $physicsDetail = $courseRepo->getCourseForStudent($physicsCourseId, $firstVisitStudentId, true);
    rs1Assert(($physicsDetail['subject_name'] ?? '') === 'Physics', "Mapped course resolves canonical taxonomy subject_name = 'Physics'");

    // -------------------------------------------------------------------------
    // SECTION 3: First-Visit vs Returning Student State Discrimination
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 3: First-Visit vs Returning State Discrimination ---" . PHP_EOL;

    // First-visit student has 0 progress, 0 bookmarks, 0 doubts, 0 completed checks
    $hasActivityFirst = $courseRepo->hasStudentActivity($firstVisitStudentId, [$physicsCourseId, $unmappedCourseId]);
    rs1Assert($hasActivityFirst === false, "Student with 0 activity returns hasStudentActivity = false");

    // Render Catalogue for first-visit student
    wp_set_current_user($firstVisitStudentId);
    ob_start();
    $studentController->showCatalogueWeb();
    $firstVisitHtml = ob_get_clean();

    rs1Assert(strpos($firstVisitHtml, 'Choose where to begin') !== false, "First-visit Home displays 'Choose where to begin' (Board 1)");
    rs1Assert(strpos($firstVisitHtml, 'What would you like to understand?') !== false, "First-visit Home displays 'What would you like to understand?'");
    rs1Assert(strpos($firstVisitHtml, 'Start with one subject and one concept. You can explore before rating your topics.') !== false, "First-visit Home displays honest unassessed exploration guidance");
    rs1Assert(strpos($firstVisitHtml, 'Need help choosing?') !== false, "First-visit Home displays 'Need help choosing?'");
    rs1Assert(strpos($firstVisitHtml, 'Open Rank Snapshot') !== false, "First-visit Home links to Rank Snapshot");
    rs1Assert(strpos($firstVisitHtml, 'How a lesson works') !== false, "First-visit Home renders 'How a lesson works'");
    rs1Assert(strpos($firstVisitHtml, 'Watch the animated explanation') !== false, "First-visit Home step 1: Watch the animated explanation");
    rs1Assert(strpos($firstVisitHtml, 'Explore the visual') !== false, "First-visit Home step 2: Explore the visual");
    rs1Assert(strpos($firstVisitHtml, 'Check the concept') !== false, "First-visit Home step 3: Check the concept");
    rs1Assert(strpos($firstVisitHtml, 'Continue Learning') === false, "First-visit Home does NOT show Continue Learning card");

    // Create a returning student with genuine saved video progress and bookmark
    $returningStudentId = wp_create_user('stu_return_' . $uidSuffix, 'Pass123!', 'stu_return_' . $uidSuffix . '@test.local');
    (new \WP_User($returningStudentId))->set_role('student');
    update_user_meta($returningStudentId, 'cnm_onboarding_completed', 1);
    $entRepo->grantEntitlement($returningStudentId, 'reconnect', ['source' => 'rs1_test', 'is_unlimited' => true]);
    $disposableUserIds[] = $returningStudentId;

    // Create a chapter and lesson in physicsCourse
    $chKey = md5('physics_rotational_motion');
    $wpdb->insert("{$p}cnm_course_sections", [
        'course_id'    => $physicsCourseId,
        'title'        => 'Rotational Motion',
        'sort_order'   => 1,
        'created_at'   => current_time('mysql'),
    ]);
    $sectionId = (int) $wpdb->insert_id;
    $courseRepo->saveSectionMeta($sectionId, ['chapter_key' => $chKey]);

    $wpdb->insert("{$p}cnm_course_lessons", [
        'course_id'        => $physicsCourseId,
        'section_id'       => $sectionId,
        'title'            => 'Moment of Inertia',
        'slug'             => 'moment-of-inertia-' . $uidSuffix,
        'sort_order'       => 1,
        'duration_seconds' => 1120, // 18:40
        'status'           => 'published',
        'created_at'       => current_time('mysql'),
    ]);
    $lessonId = (int) $wpdb->insert_id;

    // Add progress for returning student at 504 seconds (08:24)
    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'            => $returningStudentId,
        'course_id'             => $physicsCourseId,
        'lesson_id'             => $lessonId,
        'last_position_seconds' => 504,
        'watched_seconds'       => 504,
        'is_completed'          => 0,
        'progress_percent'      => 45.0,
        'last_played_at'        => current_time('mysql'),
        'updated_at'            => current_time('mysql'),
    ]);
    $disposableProgressIds[] = (int) $wpdb->insert_id;

    // Add a saved bookmark moment
    $wpdb->insert("{$p}cnm_lesson_bookmarks", [
        'student_id'        => $returningStudentId,
        'course_id'         => $physicsCourseId,
        'lesson_id'         => $lessonId,
        'timestamp_seconds' => 504,
        'title'             => 'Mass distribution',
        'created_at'        => current_time('mysql'),
    ]);
    $disposableBookmarkIds[] = (int) $wpdb->insert_id;

    $hasActivityReturn = $courseRepo->hasStudentActivity($returningStudentId, [$physicsCourseId]);
    rs1Assert($hasActivityReturn === true, "Student with saved progress returns hasStudentActivity = true");

    $continueLesson = $courseRepo->getMostRecentAccessedLessonForStudent($returningStudentId, [$physicsCourseId]);
    rs1Assert(!empty($continueLesson), "getMostRecentAccessedLessonForStudent returns most recent lesson");
    rs1Assert((int) $continueLesson['resume_position_seconds'] === 504, "resume_position_seconds is exact saved second (504s / 08:24)");
    rs1Assert((int) $continueLesson['duration_seconds'] === 1120, "duration_seconds is 1120s (18:40)");

    // Test linked mission in canonical power_planner for today
    $todayDate = current_time('Y-m-d');
    $wpdb->insert("{$p}cnm_universal_tool_states", [
        'student_id' => $returningStudentId,
        'tool_type'  => 'power_planner',
        'tool_key'   => 'default',
        'data'       => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'          => 'task_rs1_1',
                            'title'       => 'Master Moment of Inertia',
                            'lesson_id'   => $lessonId,
                            'course_id'   => $physicsCourseId,
                            'duration_min'=> 30,
                            'scheduled_date' => $todayDate,
                        ]
                    ]
                ]
            ]
        ]),
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $plannerUtsId = (int) $wpdb->insert_id;

    // Render Catalogue for returning student
    wp_set_current_user($returningStudentId);
    ob_start();
    $studentController->showCatalogueWeb();
    $returningHtml = ob_get_clean();

    rs1Assert(strpos($returningHtml, 'Build a clear understanding') !== false, "Returning Home displays 'Build a clear understanding' (Board 2)");
    rs1Assert(strpos($returningHtml, 'CONTINUE LEARNING') !== false, "Returning Home displays 'CONTINUE LEARNING' badge");
    rs1Assert(strpos($returningHtml, 'Moment of Inertia') !== false, "Returning Home displays lesson title in hero card");
    rs1Assert(strpos($returningHtml, 'Resume at 08:24 of 18:40') !== false, "Returning Home displays exact resume mm:ss 'Resume at 08:24 of 18:40'");
    rs1Assert(strpos($returningHtml, "Linked to today's mission") !== false, "Returning Home displays linked mission badge");
    rs1Assert(strpos($returningHtml, 'Open lesson') !== false, "Returning Home displays 'Open lesson' button");
    rs1Assert(strpos($returningHtml, 'Study in a Focus Block') !== false, "Returning Home displays 'Study in a Focus Block' button");
    rs1Assert(strpos($returningHtml, 'Your subjects') !== false, "Returning Home displays 'Your subjects' section");
    rs1Assert(strpos($returningHtml, 'Revisit with a purpose') !== false, "Returning Home displays 'Revisit with a purpose' section");
    rs1Assert(strpos($returningHtml, 'Mass distribution') !== false, "Returning Home displays saved bookmark moment");

    // --- Section 3.1: Normalized Origin & URL-Only Mission Matching Focused Cases (Cases 1-6) ---
    // Focused Case 1: Exact configured absolute origin: accepted
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc1_exact_origin',
                            'title'          => 'Exact configured absolute origin',
                            'source_url'     => site_url("/dashboard/courses/lesson/{$lessonId}"),
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc1Html = ob_get_clean();
    rs1Assert(strpos($fc1Html, "Linked to today's mission") !== false, "Focused Case 1: Exact configured absolute origin is accepted");

    // Focused Case 2: Same host, different scheme: rejected
    $curScheme = parse_url(site_url(), PHP_URL_SCHEME) ?: 'http';
    $diffScheme = ($curScheme === 'https') ? 'http' : 'https';
    $siteHostOnly = parse_url(site_url(), PHP_URL_HOST);
    $diffSchemeUrl = "{$diffScheme}://{$siteHostOnly}/dashboard/courses/lesson/{$lessonId}";
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc2_diff_scheme',
                            'title'          => 'Same host different scheme',
                            'source_url'     => $diffSchemeUrl,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc2Html = ob_get_clean();
    rs1Assert(strpos($fc2Html, "Linked to today's mission") === false, "Focused Case 2: Same host, different scheme is rejected");

    // Focused Case 3: Wrong effective port: rejected
    $wrongPortUrl = "http://{$siteHostOnly}:8080/dashboard/courses/lesson/{$lessonId}";
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc3_wrong_port',
                            'title'          => 'Wrong effective port',
                            'source_url'     => $wrongPortUrl,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc3Html = ob_get_clean();
    rs1Assert(strpos($fc3Html, "Linked to today's mission") === false, "Focused Case 3: Wrong effective port is rejected");

    // Focused Case 4: Configured non-default port omitted: rejected
    $port8080Filter = function($url) use ($siteHostOnly) {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        return "http://{$siteHostOnly}:8080{$path}";
    };
    add_filter('site_url', $port8080Filter, 999);

    $omittedPortUrl = "http://{$siteHostOnly}/dashboard/courses/lesson/{$lessonId}";
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc4_port_omitted',
                            'title'          => 'Configured non-default port omitted',
                            'source_url'     => $omittedPortUrl,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc4Html = ob_get_clean();
    remove_filter('site_url', $port8080Filter, 999);
    rs1Assert(strpos($fc4Html, "Linked to today's mission") === false, "Focused Case 4: Configured non-default port omitted is rejected");

    // Focused Case 5: Absolute URL outside a configured base path: rejected
    $basePathFilter = function($url) use ($siteHostOnly) {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        return "http://{$siteHostOnly}/curriculum{$path}";
    };
    add_filter('site_url', $basePathFilter, 999);

    $outsideBasePathUrl = "http://{$siteHostOnly}/dashboard/courses/lesson/{$lessonId}";
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc5_outside_base',
                            'title'          => 'Absolute URL outside configured base path',
                            'source_url'     => $outsideBasePathUrl,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc5Html = ob_get_clean();

    $insideBasePathUrl = "http://{$siteHostOnly}/curriculum/dashboard/courses/lesson/{$lessonId}";
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc5_inside_base',
                            'title'          => 'Absolute URL inside configured base path',
                            'source_url'     => $insideBasePathUrl,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc5InsideHtml = ob_get_clean();
    remove_filter('site_url', $basePathFilter, 999);

    rs1Assert(strpos($fc5Html, "Linked to today's mission") === false, "Focused Case 5a: Absolute URL outside configured base path is rejected");
    rs1Assert(strpos($fc5InsideHtml, "Linked to today's mission") !== false, "Focused Case 5b: Absolute URL inside configured base path is accepted");

    // Focused Case 6: Existing supported relative paths: accepted
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc6_relative',
                            'title'          => 'Supported relative path /dashboard/courses/lesson/{id}',
                            'source_url'     => "/dashboard/courses/lesson/{$lessonId}",
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc6Html = ob_get_clean();
    rs1Assert(strpos($fc6Html, "Linked to today's mission") !== false, "Focused Case 6: Existing supported relative path (/dashboard/courses/lesson/{id}) is accepted");

    // Focused Case 6b: Relative /courses/lesson/{id} with query and hash: accepted
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_fc6_rel_query_hash',
                            'title'          => 'Supported relative path /courses/lesson/{id} with query and hash',
                            'source_url'     => "/courses/lesson/{$lessonId}?step=intro#overview",
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $fc6bHtml = ob_get_clean();
    rs1Assert(strpos($fc6bHtml, "Linked to today's mission") !== false, "Focused Case 6b: Existing supported relative path (/courses/lesson/{id} with query/hash) is accepted");

    // Mission Match Case B: Typed source ID match (source_type = 'reconnect_lesson' and source_id = lessonId)
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_typed_id',
                            'title'          => 'Master Moment of Inertia via Typed ID',
                            'source_type'    => 'reconnect_lesson',
                            'source_id'      => $lessonId,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $typedIdHtml = ob_get_clean();
    rs1Assert(strpos($typedIdHtml, "Linked to today's mission") !== false, "Typed ID match: source_type = 'reconnect_lesson' and source_id matches lesson");

    // Mission Match Case C: Explicit lesson_id reference
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_explicit_lesson',
                            'title'          => 'Master Moment of Inertia via lesson_id',
                            'lesson_id'      => $lessonId,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $explicitHtml = ob_get_clean();
    rs1Assert(strpos($explicitHtml, "Linked to today's mission") !== false, "Explicit lesson_id reference links to today's mission");

    // Mission Match Case D: Absent source_type with only generic source_id (must NOT match)
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_generic_id',
                            'title'          => 'Task with generic source_id and absent source_type',
                            'source_id'      => $lessonId,
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $genericIdHtml = ob_get_clean();
    rs1Assert(strpos($genericIdHtml, "Linked to today's mission") === false, "Generic source_id without recognized source_type does NOT match");

    // Mission Match Case E: Unrelated source_type (e.g. mock_autopsy) must NOT match even if source_id matches
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_unrelated_type',
                            'title'          => 'Mock Autopsy for same lesson ID',
                            'source_type'    => 'mock_autopsy',
                            'source_id'      => $lessonId,
                            'source_url'     => site_url("/dashboard/courses/lesson/{$lessonId}"),
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $unrelatedTypeHtml = ob_get_clean();
    rs1Assert(strpos($unrelatedTypeHtml, "Linked to today's mission") === false, "Unrelated source_type (mock_autopsy) is excluded from mission matching");

    // Warning capture during mission matching resolution
    $capturedMissionWarnings = [];
    set_error_handler(static function(int $errno, string $errstr) use (&$capturedMissionWarnings) {
        $capturedMissionWarnings[] = $errstr;
        return true;
    }, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE);

    ob_start();
    $studentController->showCatalogueWeb();
    ob_end_clean();
    restore_error_handler();
    rs1Assert(empty($capturedMissionWarnings), "Zero PHP warnings occurred during mission matching resolution");

    // Negative Case 1: Regex boundary test — Substring URL collision (e.g. lesson 123 must NOT match lesson 12)
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_collision',
                            'title'          => 'Other Task with similar URL',
                            'source_url'     => site_url("/dashboard/courses/lesson/{$lessonId}99"),
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $collisionHtml = ob_get_clean();
    rs1Assert(strpos($collisionHtml, "Linked to today's mission") === false, "Exact regex matching prevents substring collision (lesson {$lessonId} does NOT match URL ending in {$lessonId}99)");

    // Negative Case 1b: External origin URL (e.g. evil-external-domain.com) must NOT match
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_external_origin',
                            'title'          => 'Phishing Task with External Origin',
                            'source_url'     => "https://evil-external-domain.com/dashboard/courses/lesson/{$lessonId}",
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $externalOriginHtml = ob_get_clean();
    rs1Assert(strpos($externalOriginHtml, "Linked to today's mission") === false, "External origin URL is strictly rejected from linked mission matching");

    // Negative Case 1c: Protocol-relative external origin URL (//malicious.com) must NOT match
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_proto_rel_external',
                            'title'          => 'Task with Protocol-Relative External URL',
                            'source_url'     => "//malicious.com/dashboard/courses/lesson/{$lessonId}",
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $protoRelHtml = ob_get_clean();
    rs1Assert(strpos($protoRelHtml, "Linked to today's mission") === false, "Protocol-relative external URL is strictly rejected from linked mission matching");

    // Negative Case 1d: Unrelated prefixed path (e.g. /unrelated-app/dashboard/courses/lesson/{id}) must NOT match
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_unrelated_prefix',
                            'title'          => 'Task with Unrelated Prefixed Path',
                            'source_url'     => "/unrelated-app/dashboard/courses/lesson/{$lessonId}",
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $unrelatedPrefixHtml = ob_get_clean();
    rs1Assert(strpos($unrelatedPrefixHtml, "Linked to today's mission") === false, "Unrelated prefixed path is strictly rejected from linked mission matching");

    // Negative Case 1e: Unrelated route path (e.g. /dashboard/courses/lessons/{id} plural) must NOT match
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_unrelated_route',
                            'title'          => 'Task with Unrelated Route Path',
                            'source_url'     => "/dashboard/courses/lessons/{$lessonId}",
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $unrelatedRouteHtml = ob_get_clean();
    rs1Assert(strpos($unrelatedRouteHtml, "Linked to today's mission") === false, "Unrelated route path is strictly rejected from linked mission matching");

    // Negative Case 1f: ID collision on URL (different lesson ID e.g. 999999 vs current lesson) must NOT match
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_id_collision',
                            'title'          => 'Task with Different Lesson ID in URL',
                            'source_url'     => site_url("/dashboard/courses/lesson/999999"),
                            'scheduled_date' => $todayDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $idCollisionHtml = ob_get_clean();
    rs1Assert(strpos($idCollisionHtml, "Linked to today's mission") === false, "URL with different lesson ID does NOT match current continue-learning lesson");

    // Negative Case 2: Exclude cancelled commitments
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_cancelled',
                            'title'          => 'Master Moment of Inertia',
                            'lesson_id'      => $lessonId,
                            'scheduled_date' => $todayDate,
                            'status'         => 'cancelled',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $cancelledHtml = ob_get_clean();
    rs1Assert(strpos($cancelledHtml, "Linked to today's mission") === false, "Cancelled commitment is excluded from linked mission badge");

    // Negative Case 3: Exclude dropped commitments
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_dropped',
                            'title'          => 'Master Moment of Inertia',
                            'lesson_id'      => $lessonId,
                            'scheduled_date' => $todayDate,
                            'status'         => 'dropped',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $droppedHtml = ob_get_clean();
    rs1Assert(strpos($droppedHtml, "Linked to today's mission") === false, "Dropped commitment is excluded from linked mission badge");

    // Negative Case 4: Exclude skipped commitments
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $todayDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_skipped',
                            'title'          => 'Master Moment of Inertia',
                            'lesson_id'      => $lessonId,
                            'scheduled_date' => $todayDate,
                            'status'         => 'skipped',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $skippedHtml = ob_get_clean();
    rs1Assert(strpos($skippedHtml, "Linked to today's mission") === false, "Skipped commitment is excluded from linked mission badge");

    // Negative Case 5: Date mismatch (future scheduled task must not show as today's mission)
    $tomorrowDate = date('Y-m-d', strtotime($todayDate . ' +1 day'));
    $wpdb->update("{$p}cnm_universal_tool_states", [
        'data' => json_encode([
            'planner' => [
                $tomorrowDate => [
                    'blocks' => [
                        [
                            'id'             => 'task_rs1_tomorrow',
                            'title'          => 'Master Moment of Inertia',
                            'lesson_id'      => $lessonId,
                            'scheduled_date' => $tomorrowDate,
                            'status'         => 'pending',
                        ]
                    ]
                ]
            ]
        ])
    ], ['id' => $plannerUtsId]);

    ob_start();
    $studentController->showCatalogueWeb();
    $tomorrowHtml = ob_get_clean();
    rs1Assert(strpos($tomorrowHtml, "Linked to today's mission") === false, "Future task scheduled for tomorrow does NOT link as today's mission");

    // Clean up temporary UTS row
    $wpdb->delete("{$p}cnm_universal_tool_states", ['id' => $plannerUtsId]);

    // -------------------------------------------------------------------------
    // SECTION 4: Subject & Chapter Map (Board 3)
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 4: Subject & Chapter Map (Board 3) ---" . PHP_EOL;

    // Add a prerequisite lesson and self-rating to test chapter map measures
    $wpdb->insert("{$p}cnm_course_lessons", [
        'course_id'        => $physicsCourseId,
        'section_id'       => $sectionId,
        'title'            => 'Vectors & Force Components',
        'slug'             => 'vectors-force-' . $uidSuffix,
        'sort_order'       => 0,
        'duration_seconds' => 600,
        'status'           => 'published',
        'created_at'       => current_time('mysql'),
    ]);
    $prereqLessonId = (int) $wpdb->insert_id;

    // Add prerequisite reference to section meta
    $courseRepo->saveSectionMeta($sectionId, [
        'chapter_key'            => $chKey,
        'prerequisite_lesson_id' => $prereqLessonId,
        'prerequisite_note'      => 'Before Rotational Motion: review Vectors & Force Components',
    ]);

    // Save Rank Snapshot self-rating for chapter_key = md5('physics_rotational_motion')
    $chKey = md5('physics_rotational_motion');
    $wpdb->insert("{$p}cnm_universal_tool_states", [
        'student_id' => $returningStudentId,
        'tool_type'  => 'rank_snapshot',
        'tool_key'   => 'default',
        'data'       => json_encode([
            'ratings' => [
                $chKey => [
                    'rating'     => 'B',
                    'updated_at' => '2026-11-02 10:00:00',
                ]
            ]
        ]),
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $ratingUtsId = (int) $wpdb->insert_id;

    // Test chapter detail resolution
    $outlineData = $courseRepo->getCourseForStudent($physicsCourseId, $returningStudentId, true);
    $secData = $outlineData['sections'][0] ?? [];

    rs1Assert(!empty($secData['self_rating']), "Section resolves self_rating from Rank Snapshot");
    rs1Assert(($secData['self_rating']['rating'] ?? '') === 'B', "Self-rating is 'B'");
    rs1Assert(($secData['self_rating']['updated_label'] ?? '') === '2 Nov', "Self-rating formatted date label is '2 Nov'");
    rs1Assert(!empty($secData['prerequisite_lesson']), "Prerequisite lesson resolved");
    rs1Assert((int) $secData['prerequisite_lesson']['id'] === $prereqLessonId, "Prerequisite lesson ID matches");

    // Viewing definition test: Seek position alone is NOT viewed coverage
    // If a lesson has position 300 but watched_seconds = 0 and is_completed = 0, viewed count must not increment
    $wpdb->insert("{$p}cnm_course_lessons", [
        'course_id'        => $physicsCourseId,
        'section_id'       => $sectionId,
        'title'            => 'Torque Basics',
        'slug'             => 'torque-basics-' . $uidSuffix,
        'sort_order'       => 2,
        'duration_seconds' => 700,
        'status'           => 'published',
        'created_at'       => current_time('mysql'),
    ]);
    $seekLessonId = (int) $wpdb->insert_id;

    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'            => $returningStudentId,
        'course_id'             => $physicsCourseId,
        'lesson_id'             => $seekLessonId,
        'last_position_seconds' => 350,
        'watched_seconds'       => 0, // Seek position only, no real watching!
        'is_completed'          => 0,
        'progress_percent'      => 50.0,
        'last_played_at'        => current_time('mysql'),
        'updated_at'            => current_time('mysql'),
    ]);
    $disposableProgressIds[] = (int) $wpdb->insert_id;

    $outlineAfterSeek = $courseRepo->getCourseForStudent($physicsCourseId, $returningStudentId, true);
    $secAfterSeek = $outlineAfterSeek['sections'][0] ?? [];
    // Only 1 lesson (Moment of Inertia) was genuinely watched (504s > 0). Torque Basics had 0 watched_seconds.
    rs1Assert((int) $secAfterSeek['viewed_lessons_count'] === 1, "Viewing coverage counts genuine watched_seconds > 0 or is_completed=1 only (1 of 3 viewed, NOT 2)");

    // Render Chapter Map template
    ob_start();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    $chapterMapHtml = ob_get_clean();

    rs1Assert(strpos($chapterMapHtml, 'Physics · Chapter map') !== false, "Chapter Map header displays 'Physics · Chapter map' (Board 3)");
    rs1Assert(strpos($chapterMapHtml, 'cnm-chapter-map-search') !== false, "Chapter Map includes search input 'Find chapter or topic...'");
    rs1Assert(strpos($chapterMapHtml, 'cnm-chapter-map-filter') !== false, "Chapter Map includes filter dropdown 'Available chapters'");
    rs1Assert(strpos($chapterMapHtml, 'cnm-chapter-card') !== false, "Chapter Map renders chapter cards");
    rs1Assert(strpos($chapterMapHtml, 'Viewing:') !== false, "Chapter Map renders Viewing coverage measure");
    rs1Assert(strpos($chapterMapHtml, 'First-attempt checks:') !== false, "Chapter Map renders First-attempt checks measure");
    rs1Assert(strpos($chapterMapHtml, 'Practice after feedback is recorded separately.') !== false, "Chapter Map displays note: 'Practice after feedback is recorded separately.'");
    rs1Assert(strpos($chapterMapHtml, 'Self-rating:') !== false && strpos($chapterMapHtml, 'Updated 2 Nov') !== false, "Chapter Map displays Self-rating 'B · Updated 2 Nov'");
    rs1Assert(strpos($chapterMapHtml, 'What these measures mean') !== false, "Chapter Map displays 'What these measures mean' disclosure");
    rs1Assert(strpos($chapterMapHtml, 'Before Rotational Motion: review') !== false, "Chapter Map renders prerequisite guidance banner");
    rs1Assert(strpos($chapterMapHtml, 'Open prerequisite lesson') !== false, "Chapter Map provides prerequisite lesson link");
    rs1Assert(strpos($chapterMapHtml, 'Resume 08:24') !== false, "Chapter Map displays lesson resume badge 'Resume 08:24'");
    rs1Assert(strpos($chapterMapHtml, 'cnm-chapter-no-results') !== false, "Chapter Map includes Board 4 '#cnm-chapter-no-results' empty search container");
    rs1Assert(strpos($chapterMapHtml, 'Prerequisites guide access; they do not automatically lock lessons.') !== false, "Chapter Map includes footer guidance note");

    // Clean up temporary rating UTS row
    $wpdb->delete("{$p}cnm_universal_tool_states", ['id' => $ratingUtsId]);

    // -------------------------------------------------------------------------
    // SECTION 4.1: Subject Navigation & Access Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 4.1: Subject Navigation & Access Verification ---" . PHP_EOL;

    // Configure target exam JEE for returning student to establish curriculum scope (Physics, Chemistry, Mathematics)
    update_user_meta($returningStudentId, 'cnm_target_exam', 'JEE');

    // 4.1.1: ?subject=physics renders Physics Chapter Map
    $_GET['subject'] = 'physics';
    ob_start();
    $studentController->showCatalogueWeb();
    $subjPhysicsHtml = ob_get_clean();
    unset($_GET['subject']);
    rs1Assert(strpos($subjPhysicsHtml, 'Physics · Chapter map') !== false, "?subject=physics renders Physics Chapter Map view");
    rs1Assert(strpos($subjPhysicsHtml, 'Moment of Inertia') !== false, "Physics Chapter Map displays chapter lessons");

    // 4.1.2: ?subject=chemistry (entitled subject without published content) renders named unpublished state
    $_GET['subject'] = 'chemistry';
    ob_start();
    $studentController->showCatalogueWeb();
    $subjChemHtml = ob_get_clean();
    unset($_GET['subject']);
    rs1Assert(strpos($subjChemHtml, 'Curriculum in preparation for Chemistry') !== false, "?subject=chemistry renders named unpublished state 'Curriculum in preparation for Chemistry'");
    rs1Assert(strpos($subjChemHtml, 'Browse available chapters') !== false, "Named unpublished state provides 'Browse available chapters' navigation");
    rs1Assert(strpos($subjChemHtml, 'Choose where to begin') === false, "Named unpublished state does NOT silently reopen Home");
    rs1Assert(strpos($subjChemHtml, 'Build a clear understanding') === false, "Named unpublished state does NOT render returning student hero");

    // 4.1.3: Unentitled student accessing ?subject=physics fails closed with HTTP 403
    $unentitledStudentId = wp_create_user('stu_unent_' . $uidSuffix, 'Pass123!', 'stu_unent_' . $uidSuffix . '@test.local');
    (new \WP_User($unentitledStudentId))->set_role('student');
    $disposableUserIds[] = $unentitledStudentId;
    wp_set_current_user($unentitledStudentId);
    $_GET['subject'] = 'physics';
    $caughtDieMessage = '';
    $dieFilter = static function() use (&$caughtDieMessage) {
        return static function($message, $title, $args) use (&$caughtDieMessage) {
            $code = $args['response'] ?? 500;
            $caughtDieMessage = "STATUS_{$code}: {$message}";
            throw new \RuntimeException($caughtDieMessage);
        };
    };
    add_filter('wp_die_handler', $dieFilter);
    try {
        $studentController->showCatalogueWeb();
    } catch (\RuntimeException $e) {
        // Expected wp_die
    }
    remove_filter('wp_die_handler', $dieFilter);
    unset($_GET['subject']);
    wp_set_current_user($returningStudentId);
    rs1Assert(strpos($caughtDieMessage, 'STATUS_403') !== false, "Unentitled student accessing ?subject=physics returns HTTP 403 Forbidden");
    rs1Assert(strpos($caughtDieMessage, 'You do not have an active RECONNECT entitlement') !== false, "403 message explains active RECONNECT entitlement requirement");

    // 4.1.4: Unknown exam: student without target exam does not manufacture JEE/NEET subjects or claim 'included in your access'
    delete_user_meta($returningStudentId, 'cnm_target_exam');
    ob_start();
    $studentController->showCatalogueWeb();
    $unknownExamHtml = ob_get_clean();
    update_user_meta($returningStudentId, 'cnm_target_exam', 'JEE');
    rs1Assert(strpos($unknownExamHtml, 'Showing subjects included in your access.') === false, "When target exam is unconfigured, does not claim 'included in your access'");

    // 4.1.5: Multiple accessible courses within one subject
    $wpdb->insert("{$p}cnm_courses", [
        'title'        => 'Advanced Physics: Modern Physics',
        'slug'         => 'adv-physics-' . $uidSuffix,
        'description'  => 'Advanced Physics course',
        'status'       => 'published',
        'product_code' => 'RECONNECT',
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $secondPhysicsCourseId = (int) $wpdb->insert_id;
    $disposableCourseIds[] = $secondPhysicsCourseId;
    $courseRepo->saveCourseMeta($secondPhysicsCourseId, ['subject_id' => 2]);

    ob_start();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    $multiCourseHtml = ob_get_clean();
    rs1Assert(strpos($multiCourseHtml, 'cnm-course-switcher-bar') !== false, "Multiple courses for subject renders .cnm-course-switcher-bar");
    rs1Assert(strpos($multiCourseHtml, 'Rotational Motion &amp; Mechanics') !== false, "Switcher bar lists primary course");
    rs1Assert(strpos($multiCourseHtml, 'Advanced Physics: Modern Physics') !== false, "Switcher bar lists second course");

    // -------------------------------------------------------------------------
    // SECTION 5: Honest Availability States & Database Error Presentation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 5: Honest Availability States & Error Handling ---" . PHP_EOL;

    // Direct render with unavailable statuses to confirm honest messaging
    $view = cnm_app(\CNM\Dashboard\App\View::class);
    $unavailableHtml = $view->render('courses/catalogue', [
        'courses'          => [],
        'courseOutlines'   => [],
        'is_first_visit'   => false,
        'is_returning'     => false,
        'catalogue_status' => 'unavailable',
        'bookmarks_status' => 'unavailable',
        'doubts_status'    => 'unavailable',
        'studentId'        => $returningStudentId,
    ], 'layouts/student-shell');

    rs1Assert(strpos($unavailableHtml, 'Course catalogue is temporarily unavailable.') !== false, "Displays honest unavailable message when catalogue fails");
    rs1Assert(strpos($unavailableHtml, 'Saved revisit moments temporarily unavailable.') !== false, "Displays honest unavailable message when bookmarks fail");
    rs1Assert(strpos($unavailableHtml, 'Recent doubts temporarily unavailable.') !== false, "Displays honest unavailable message when doubts fail");
    rs1Assert(strpos($unavailableHtml, 'SELECT ') === false && strpos($unavailableHtml, 'wpdb') === false, "Zero raw SQL leaks in error output");

    // --- Genuine Query Boundary Failure Injection ---
    echo PHP_EOL . "--- Section 5.1: Query Boundary Failure Injection Harness ---" . PHP_EOL;

    class CnmReconnectSlice1QueryHarness {
        public array $recordedQueries = [];
        public array $rules = [];

        public function __construct() {
            add_filter('query', [$this, 'filterQuery'], 9999);
        }

        public function arm(string $ruleName, callable $matcher, string $token, int $limit = 1): void {
            $this->rules[$ruleName] = [
                'matcher'   => $matcher,
                'token'     => $token,
                'remaining' => $limit,
                'hit_count' => 0,
            ];
        }

        public function filterQuery(string $query): string {
            $this->recordedQueries[] = $query;
            foreach ($this->rules as $name => &$rule) {
                if ($rule['remaining'] > 0 && ($rule['matcher'])($query)) {
                    $rule['remaining']--;
                    $rule['hit_count']++;
                    return "SELECT ***SYNTAX_ERROR_FAULT_INJECTED_{$rule['token']}***";
                }
            }
            unset($rule);
            return $query;
        }

        public function wasQueryReached(string $ruleName): bool {
            return ($this->rules[$ruleName]['hit_count'] ?? 0) > 0;
        }

        public function clear(): void {
            $this->rules = [];
            $this->recordedQueries = [];
        }

        public function teardown(): void {
            remove_filter('query', [$this, 'filterQuery'], 9999);
            $this->clear();
        }
    }

    $queryHarness = new CnmReconnectSlice1QueryHarness();
    $wpdb->suppress_errors(true);

    // 5.1 Failure in getAccessibleCourses query
    $courseFaultToken = 'COURSE_FAULT_' . $uidSuffix;
    $queryHarness->arm('courses_fail', static fn(string $q) => stripos($q, "{$p}cnm_courses") !== false && stripos($q, 'SELECT') !== false, $courseFaultToken, 1);

    ob_start();
    $studentController->showCatalogueWeb();
    $courseFailHtml = ob_get_clean();
    $coursesReached = $queryHarness->wasQueryReached('courses_fail');
    $queryHarness->clear();

    rs1Assert($coursesReached, "Query boundary reached for cnm_courses failure injection");
    rs1Assert(strpos($courseFailHtml, 'Course catalogue is temporarily unavailable.') !== false, "Query failure in getAccessibleCourses displays honest unavailable message");
    rs1Assert(strpos($courseFailHtml, 'Choose where to begin') === false, "Query failure in getAccessibleCourses does NOT display first-visit onboarding");
    rs1Assert(strpos($courseFailHtml, 'Build a clear understanding') === false, "Query failure in getAccessibleCourses does NOT display returning student hero");
    rs1Assert(strpos($courseFailHtml, $courseFaultToken) === false, "Diagnostic token suppressed from client HTML (no raw SQL leak)");

    // 5.2 Failure in hasStudentActivity query
    $activityFaultToken = 'ACTIVITY_FAULT_' . $uidSuffix;
    $queryHarness->arm(
        'activity_fail',
        static fn(string $q) => stripos($q, 'SELECT COUNT(*)') !== false
            && stripos($q, 'JOIN') === false
            && stripos($q, 'last_position_seconds > 0') !== false,
        $activityFaultToken,
        1
    );

    ob_start();
    $studentController->showCatalogueWeb();
    $activityFailHtml = ob_get_clean();
    $activityReached = $queryHarness->wasQueryReached('activity_fail');
    $queryHarness->clear();

    rs1Assert($activityReached, "Query boundary reached for hasStudentActivity failure injection");
    rs1Assert(strpos($activityFailHtml, 'Learning activity is temporarily unavailable.') !== false, "Query failure in hasStudentActivity displays honest activity unavailable notice");
    rs1Assert(strpos($activityFailHtml, 'Choose where to begin') === false, "Query failure in hasStudentActivity does NOT falsely treat student as first-visit");
    rs1Assert(strpos($activityFailHtml, 'Build a clear understanding') === false, "Query failure in hasStudentActivity does NOT falsely render returning student hero");
    rs1Assert(strpos($activityFailHtml, $activityFaultToken) === false, "Diagnostic token suppressed from client HTML");

    // 5.3 Failure in resolveLinkedTodayMission query
    $missionFaultToken = 'PLANNER_FAULT_' . $uidSuffix;
    $queryHarness->arm('planner_fail', static fn(string $q) => stripos($q, "{$p}cnm_universal_tool_states") !== false && stripos($q, 'power_planner') !== false && stripos($q, 'SELECT') !== false, $missionFaultToken, 1);

    ob_start();
    $studentController->showCatalogueWeb();
    $missionFailHtml = ob_get_clean();
    $missionReached = $queryHarness->wasQueryReached('planner_fail');
    $queryHarness->clear();

    rs1Assert($missionReached, "Query boundary reached for resolveLinkedTodayMission failure injection");
    rs1Assert(strpos($missionFailHtml, 'Build a clear understanding') !== false, "Catalogue renders returning Home even when planner query fails (safe graceful degradation)");
    rs1Assert(strpos($missionFailHtml, "Linked to today's mission") === false, "Planner failure safely omits linked mission badge without throwing 500 fatal error");
    rs1Assert(strpos($missionFailHtml, $missionFaultToken) === false, "Diagnostic token suppressed from client HTML");

    // 5.4 Failure in getMostRecentAccessedLessonForStudent (resume selection)
    $resumeFaultToken = 'RESUME_FAULT_' . $uidSuffix;
    $queryHarness->arm(
        'resume_fail',
        static fn(string $q) => stripos($q, "{$p}cnm_lecture_progress") !== false
            && stripos($q, 'p.last_played_at DESC, p.updated_at DESC') !== false,
        $resumeFaultToken,
        1
    );

    ob_start();
    $studentController->showCatalogueWeb();
    $resumeFailHtml = ob_get_clean();
    $resumeReached = $queryHarness->wasQueryReached('resume_fail');
    $queryHarness->clear();

    rs1Assert($resumeReached, "Query boundary reached for getMostRecentAccessedLessonForStudent failure injection");
    rs1Assert(strpos($resumeFailHtml, 'Continue Learning is temporarily unavailable.') !== false, "Query failure in resume selection displays honest Continue Learning unavailable notice");
    rs1Assert(strpos($resumeFailHtml, 'Your subjects') !== false, "Unaffected subjects section is preserved when resume query fails");
    rs1Assert(strpos($resumeFailHtml, $resumeFaultToken) === false, "Diagnostic token suppressed from client HTML");

    // 5.5 Failure in getCourseForStudent progress query (viewing coverage)
    $progressFaultToken = 'PROGRESS_FAULT_' . $uidSuffix;
    $queryHarness->arm(
        'progress_fail',
        static fn(string $q) => stripos($q, "{$p}cnm_lecture_progress") !== false
            && stripos($q, 'course_id') !== false
            && stripos($q, 'SELECT lesson_id') !== false,
        $progressFaultToken,
        1
    );

    ob_start();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    $progressFailHtml = ob_get_clean();
    $progressReached = $queryHarness->wasQueryReached('progress_fail');
    $queryHarness->clear();

    rs1Assert($progressReached, "Query boundary reached for course progress query failure injection");
    rs1Assert(strpos($progressFailHtml, 'Viewing:') !== false && strpos($progressFailHtml, 'Temporarily unavailable') !== false, "Progress query failure in Chapter Map displays 'Viewing: Temporarily unavailable'");
    rs1Assert(strpos($progressFailHtml, 'Moment of Inertia') !== false, "Unaffected sections and lessons remain accessible when progress query fails");
    rs1Assert(strpos($progressFailHtml, $progressFaultToken) === false, "Diagnostic token suppressed from client HTML");

    // 5.6 Failure in getCourseForStudent checkpoints query (first-attempt checks)
    $checksFaultToken = 'CHECKS_FAULT_' . $uidSuffix;
    $queryHarness->arm(
        'checks_fail',
        static fn(string $q) => stripos($q, "{$p}cnm_checkpoints") !== false
            && stripos($q, 'SELECT') !== false,
        $checksFaultToken,
        1
    );

    ob_start();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    $checksFailHtml = ob_get_clean();
    $checksReached = $queryHarness->wasQueryReached('checks_fail');
    $queryHarness->clear();

    rs1Assert($checksReached, "Query boundary reached for course checkpoints query failure injection");
    rs1Assert(strpos($checksFailHtml, 'First-attempt checks:') !== false && strpos($checksFailHtml, 'Temporarily unavailable') !== false, "Checkpoints query failure in Chapter Map displays 'First-attempt checks: Temporarily unavailable'");
    rs1Assert(strpos($checksFailHtml, $checksFaultToken) === false, "Diagnostic token suppressed from client HTML");

    // Seed Rank Snapshot self-rating for returning student
    $wpdb->insert("{$p}cnm_universal_tool_states", [
        'student_id' => $returningStudentId,
        'tool_type'  => 'rank_snapshot',
        'tool_key'   => 'default',
        'data'       => json_encode([
            'ratings' => [
                $chKey => [
                    'rating'     => 'B',
                    'updated_at' => '2026-11-02 10:00:00',
                ]
            ]
        ]),
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $ratingUtsId2 = (int) $wpdb->insert_id;

    // 5.7 Failure in getStudentRankSnapshotRatings query (self-rating summary)
    $ratingFaultToken = 'RATING_FAULT_' . $uidSuffix;
    $queryHarness->arm(
        'rating_fail',
        static fn(string $q) => stripos($q, "{$p}cnm_universal_tool_states") !== false
            && stripos($q, 'rank_snapshot') !== false
            && stripos($q, 'SELECT') !== false,
        $ratingFaultToken,
        1
    );

    ob_start();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    $ratingFailHtml = ob_get_clean();
    $ratingReached = $queryHarness->wasQueryReached('rating_fail');
    $queryHarness->clear();

    rs1Assert($ratingReached, "Query boundary reached for Rank Snapshot ratings query failure injection");
    rs1Assert(strpos($ratingFailHtml, 'Self-rating:') !== false && strpos($ratingFailHtml, 'Temporarily unavailable') !== false, "Rating query failure in Chapter Map displays 'Self-rating: Temporarily unavailable'");
    rs1Assert(strpos($ratingFailHtml, $ratingFaultToken) === false, "Diagnostic token suppressed from client HTML");

    // 5.8 Clean retry after harness removal
    $queryHarness->teardown();
    unset($queryHarness);
    $wpdb->suppress_errors(false);

    ob_start();
    $studentController->showCatalogueWeb();
    $cleanRetryHtml = ob_get_clean();
    rs1Assert(strpos($cleanRetryHtml, 'Build a clear understanding') !== false, "Clean retry after fault injection restores normal returning Home");

    ob_start();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    $cleanOutlineHtml = ob_get_clean();
    rs1Assert(strpos($cleanOutlineHtml, 'Viewing:') !== false && strpos($cleanOutlineHtml, '1 of 3 lessons viewed') !== false, "Clean retry restores normal Chapter Map viewing coverage");
    rs1Assert(strpos($cleanOutlineHtml, 'Self-rating:') !== false && strpos($cleanOutlineHtml, 'B') !== false && strpos($cleanOutlineHtml, 'Updated 2 Nov') !== false, "Clean retry restores normal Chapter Map self-rating");

    $wpdb->delete("{$p}cnm_universal_tool_states", ['id' => $ratingUtsId2]);

    // -------------------------------------------------------------------------
    // SECTION 6: Safe GET Requests (Pure Read-Only Verification)
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 6: Safe GET Requests (Zero Database Writes) ---" . PHP_EOL;

    $progressCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_lecture_progress");
    $utsCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states");
    $bookmarkCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_lesson_bookmarks");

    // Render both Catalogue and Outline multiple times
    ob_start();
    $studentController->showCatalogueWeb();
    $studentController->showCourseOutlineWeb(['id' => (string) $physicsCourseId]);
    ob_end_clean();

    $progressCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_lecture_progress");
    $utsCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states");
    $bookmarkCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_lesson_bookmarks");

    rs1Assert($progressCountBefore === $progressCountAfter, "0 progress rows created on GET render");
    rs1Assert($utsCountBefore === $utsCountAfter, "0 tool state rows created on GET render");
    rs1Assert($bookmarkCountBefore === $bookmarkCountAfter, "0 bookmark rows created on GET render");

} finally {
    if (isset($queryHarness)) {
        $queryHarness->teardown();
    }
    $wpdb->suppress_errors(false);

    // -------------------------------------------------------------------------
    // SECTION 6: Disposable Fixture Cleanup
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 6: Disposable Fixture Cleanup ---" . PHP_EOL;

    foreach ($disposableProgressIds as $pid) {
        $wpdb->delete("{$p}cnm_lecture_progress", ['id' => $pid]);
    }
    foreach ($disposableBookmarkIds as $bid) {
        $wpdb->delete("{$p}cnm_lesson_bookmarks", ['id' => $bid]);
    }
    foreach ($disposableCourseIds as $cid) {
        $secIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_sections WHERE course_id = %d", $cid));
        foreach ($secIds as $sid) {
            delete_option("cnm_section_meta_{$sid}");
        }
        $wpdb->delete("{$p}cnm_course_lessons", ['course_id' => $cid]);
        $wpdb->delete("{$p}cnm_course_sections", ['course_id' => $cid]);
        $wpdb->delete("{$p}cnm_courses", ['id' => $cid]);
        delete_option("cnm_course_meta_{$cid}");
    }
    foreach ($disposableUserIds as $duid) {
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $duid]);
        $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => $duid]);
        wp_delete_user($duid);
    }
}

// -----------------------------------------------------------------------------
// SECTION 7: Post-Test Protected Database Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Post-Test Protected Invariant Verification ---" . PHP_EOL;

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = $wpdb->get_results("SELECT id, tool_type, tool_key, data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 96 ORDER BY id ASC", ARRAY_A);
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$revHistoryAfter = $wpdb->get_results("SELECT * FROM {$p}cnm_review_history WHERE id IN (336, 337) ORDER BY id ASC", ARRAY_A);

$s96ScoreHashAfter = md5(serialize($s96ScoreAfter));
$s96ToolsHashAfter = md5(serialize($s96ToolsAfter));
$s95Row24HashAfter = md5(serialize($s95Row24After));
$revHistoryHashAfter = md5(serialize($revHistoryAfter));

rs1Assert($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, "Student 96 score_id 167 = 175.00 preserved untouched");
rs1Assert($s96ScoreHashBefore === $s96ScoreHashAfter, "Student 96 score_id 167 exact data hash preserved (zero mutation)");
rs1Assert(count($s96ToolsAfter) === 17, "Student 96 universal tool states count (17) preserved untouched");
rs1Assert($s96ToolsHashBefore === $s96ToolsHashAfter, "Student 96 all 17 universal tool states exact data hash preserved (zero mutation)");
rs1Assert(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), "Student 95 row 24 updated_at preserved untouched");
rs1Assert($s95Row24HashBefore === $s95Row24HashAfter, "Student 95 row 24 exact data hash preserved (zero mutation)");
rs1Assert(count($revHistoryAfter) === 2, "Founder review history rows 336 & 337 preserved untouched");
rs1Assert($revHistoryHashBefore === $revHistoryHashAfter, "Founder review history rows 336 & 337 exact data hash preserved (zero mutation)");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passCount} passed, {$failCount} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failCount > 0 ? 1 : 0);
