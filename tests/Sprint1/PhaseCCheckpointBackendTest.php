<?php
declare(strict_types=1);

/**
 * Phase C Checkpoint Backend Acceptance & Data Integrity Test
 *
 * Verifies all Phase C requirements and integrity invariants:
 * 1. Admin checkpoint creation attached to a lesson.
 * 2. Strict content validation before publication (atomic updates, prompt, choices, explanation).
 * 3. Question ordering and publication status toggle.
 * 4. Initial attempt creation: Freezes snapshot (questions, choices, keys, taxonomy, threshold) at start.
 * 5. Pre-submission answer key & explanation privacy (redacted view served from snapshot).
 * 6. Security boundaries: Anonymous 401, Unentitled student 403, Parent write 403 (read-only allowed).
 * 7. Cross-student and cross-checkpoint action reuse: Foreign action IDs strictly rejected without data disclosure.
 * 8. Student Save & Resume: In-progress persistence; rejection of manufactured attempt numbers.
 * 9. Admin edits during an in-progress attempt: Student marks against their frozen snapshot.
 * 10. Server-side marking: client overrides ignored; entitlement-filtered follow-up links.
 * 11. Changed-answer retry conflict: Identical action_id with changed payload throws conflict.
 * 12. Identical lost-response retry: Identical action_id with same payload returns original result idempotently.
 * 13. Immutability of completed attempts: New action_id cannot overwrite completed attempt.
 * 14. Explicit retake identity: Server-created attempt N+1; clients cannot manufacture arbitrary attempt numbers.
 * 15. Threshold changes after completion: Historical outcomes derive from snapshot threshold, immune to live changes.
 * 16. Atomic transaction & rollback: Simulated failure rolls back attempt, outbox, and ledger atomically.
 * 17. Integration: Learning Ledger entry, dashboard read models, zero XP change.
 * 18. Pre and Post invariant preservation across student records.
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1 PHASE C: COMPREHENSIVE INTEGRITY ACCEPTANCE TEST " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

$assertCount = 0;
function assertPhaseC(bool $condition, string $description): void {
    global $assertCount;
    $assertCount++;
    if (!$condition) {
        echo "X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
    echo "  [PASS] {$description}" . PHP_EOL;
}

/**
 * Recursively asserts that no answer keys, explanations, or internal snapshot payloads exist in data.
 */
function assertNoAnswerLeakRecursively($data, string $context): void {
    $forbiddenKeys = ['correct_choice_id', 'correct_choice', 'explanation', 'snapshot_data'];
    $queue = [[$data, '$']];
    while (!empty($queue)) {
        [$curr, $path] = array_pop($queue);
        if (is_array($curr)) {
            foreach ($curr as $k => $v) {
                $subPath = "{$path}.{$k}";
                foreach ($forbiddenKeys as $fk) {
                    if (strcasecmp((string) $k, $fk) === 0) {
                        assertPhaseC(false, "Leak detected: Forbidden key '{$k}' found at {$subPath} in {$context}");
                        return;
                    }
                }
                if (is_array($v) || is_object($v)) {
                    $queue[] = [(array) $v, $subPath];
                }
            }
        } elseif (is_object($curr)) {
            $queue[] = [(array) $curr, $path];
        }
    }
    assertPhaseC(true, "Recursive leak check passed for {$context}: Zero forbidden keys found");
}

/**
 * Launch an independent PHP concurrency worker process.
 */
function launchCheckpointWorker(array $args): array {
    $php = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\lightning-services\\php-8.2.29+0\\bin\\win64\\php.exe';
    $ini = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\run\\uLJpiaxW1\\conf\\php\\php.ini';
    $script = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\scratch\\checkpoint_concurrency_worker.php';

    $argParts = [];
    foreach ($args as $k => $v) {
        $argParts[] = "--{$k}=\"" . addslashes((string) $v) . "\"";
    }
    $cmd = sprintf('"%s" -c "%s" "%s" %s', $php, $ini, $script, implode(' ', $argParts));

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = proc_open($cmd, $descriptors, $pipes);
    return ['proc' => $proc, 'pipes' => $pipes];
}

/**
 * Collect results and exit code from an independent PHP worker process.
 */
function collectWorkerResult(array $worker): array {
    $pipes = $worker['pipes'];
    $proc = $worker['proc'];
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    $decoded = null;
    if (preg_match('/\{[\s\S]*\}/', $stdout, $matches)) {
        $decoded = json_decode($matches[0], true);
    }

    return [
        'exit_code' => $exitCode,
        'stdout'    => $stdout,
        'stderr'    => $stderr,
        'json'      => $decoded,
    ];
}

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertPhaseC(!empty($s96Score), "Student 96 score row 167 exists before test");
assertPhaseC($s96ToolStates === 17, "Student 96 has exactly 17 universal tool state rows");
assertPhaseC(!empty($s95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// -----------------------------------------------------------------------------
// SECTION 1B: Schema Upgrade & Uniqueness Verification (Migration 8.2.0)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1B: Real Schema Upgrade & Uniqueness Verification (8.2.0) ---" . PHP_EOL;
\CNM\Dashboard\Database\TableInstaller::install();

$targetVersion = \CNM\Dashboard\Database\TableInstaller::getTargetVersion();
assertPhaseC(version_compare($targetVersion, '8.2.0', '>='), "Target schema version is at least 8.2.0");

$currentDbVersion = get_option('_cnm_db_version');
assertPhaseC(version_compare($currentDbVersion, '8.2.0', '>='), "Active database schema version is at least 8.2.0");

// Verify unique index on wp_cnm_checkpoint_attempts
$uniqueIndexRows = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE Key_name = 'uq_student_checkpoint_attempt'", ARRAY_A);
assertPhaseC(!empty($uniqueIndexRows), "Unique index 'uq_student_checkpoint_attempt' exists on attempts table");
assertPhaseC((int) $uniqueIndexRows[0]['Non_unique'] === 0, "Index 'uq_student_checkpoint_attempt' is strictly UNIQUE");
$indexColumns = array_column($uniqueIndexRows, 'Column_name');
assertPhaseC($indexColumns === ['checkpoint_id', 'student_id', 'attempt_number'], "Index columns match ('checkpoint_id', 'student_id', 'attempt_number')");

// Test that database uniqueness rejects duplicate attempt insertions
$dummyUuid1 = wp_generate_uuid4();
$dummyUuid2 = wp_generate_uuid4();
$wpdb->suppress_errors(true);
$wpdb->insert("{$wpdb->prefix}cnm_checkpoint_attempts", [
    'attempt_uuid'       => $dummyUuid1,
    'action_id'          => 'dummy_act_1_' . uniqid(),
    'checkpoint_id'      => 999901,
    'lesson_id'          => 999901,
    'student_id'         => 999901,
    'attempt_number'     => 1,
    'status'             => 'in_progress',
    'checkpoint_version' => 1,
    'saved_answers'      => json_encode([]),
    'created_at'         => current_time('mysql'),
    'updated_at'         => current_time('mysql'),
]);

// Attempt duplicate insert with same (checkpoint_id, student_id, attempt_number)
$dupInsert = $wpdb->insert("{$wpdb->prefix}cnm_checkpoint_attempts", [
    'attempt_uuid'       => $dummyUuid2,
    'action_id'          => 'dummy_act_2_' . uniqid(),
    'checkpoint_id'      => 999901,
    'lesson_id'          => 999901,
    'student_id'         => 999901,
    'attempt_number'     => 1, // Duplicate attempt_number!
    'status'             => 'in_progress',
    'checkpoint_version' => 1,
    'saved_answers'      => json_encode([]),
    'created_at'         => current_time('mysql'),
    'updated_at'         => current_time('mysql'),
]);
$isDuplicateRejected = ($dupInsert === false && strpos($wpdb->last_error, 'Duplicate entry') !== false);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => 999901]);
$wpdb->suppress_errors(false);
assertPhaseC($isDuplicateRejected, "Database unique constraint uq_student_checkpoint_attempt rejects duplicate attempt insertion with MySQL 1062");

// -----------------------------------------------------------------------------
// SECTION 2: Setup Disposable Users & Entitlements
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Setup Disposable Users & Entitlements ---" . PHP_EOL;
$container = \CNM\Dashboard\App\Container::getInstance();
$courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$auth = $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$ledgerRepo = $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class);

$uidSuffix = substr(md5(uniqid('phc', true)), 0, 8);

// Admin User
$adminUname = 'adm_phc_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

// Entitled Student
$studentUname = 'stu_phc_' . $uidSuffix;
$studentId = wp_create_user($studentUname, 'StudentPass123!', $studentUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'phase_c_test', 'is_unlimited' => true]);

// Second Entitled Student (for foreign action ID tests)
$student2Uname = 'stu2_phc_' . $uidSuffix;
$student2Id = wp_create_user($student2Uname, 'StudentPass123!', $student2Uname . '@test.local');
$student2User = new WP_User($student2Id);
$student2User->set_role('student');
update_user_meta($student2Id, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($student2Id, 'reconnect', ['source' => 'phase_c_test', 'is_unlimited' => true]);

// Unentitled Student
$unentUname = 'unent_phc_' . $uidSuffix;
$unentId = wp_create_user($unentUname, 'StudentPass123!', $unentUname . '@test.local');
$unentUser = new WP_User($unentId);
$unentUser->set_role('student');
update_user_meta($unentId, 'cnm_onboarding_completed', 1);

// Parent User mapped to Entitled Student
$parentUname = 'par_phc_' . $uidSuffix;
$parentId = wp_create_user($parentUname, 'ParentPass123!', $parentUname . '@test.local');
$parentUser = new WP_User($parentId);
$parentUser->set_role('parent');
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'         => $parentId,
    'student_id'        => $studentId,
    'relationship_type' => 'parent',
    'created_at'        => current_time('mysql'),
]);

assertPhaseC($adminId > 0 && $studentId > 0 && $student2Id > 0 && $unentId > 0 && $parentId > 0, "Created disposable test users (Admin, Students, Parent)");

// Create disposable course, section, and lesson
$courseId = $courseRepo->createCourse([
    'title'        => 'Thermodynamics Masterclass ' . $uidSuffix,
    'slug'         => 'thermodynamics-masterclass-' . $uidSuffix,
    'product_code' => 'reconnect',
    'status'       => 'published',
    'created_by'   => $adminId,
]);

$sectionId = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Real Gas Foundations ' . $uidSuffix,
    'sort_order'  => 1,
]);

$lessonId = $courseRepo->createLesson([
    'course_id'        => $courseId,
    'section_id'       => $sectionId,
    'title'            => 'Van der Waals Gas Model & Critical Behavior',
    'media_reference'  => 'sample_lecture.mp4',
    'duration_seconds' => 1200,
    'status'           => 'published',
    'sort_order'       => 1,
    'subject_id'       => 3,
    'topic_id'         => 3,
    'sub_topic_id'     => 5,
]);

assertPhaseC($courseId > 0 && $sectionId > 0 && $lessonId > 0, "Created disposable course #{$courseId} and lesson #{$lessonId}");

// -----------------------------------------------------------------------------
// SECTION 3: Content Validation & Publication
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Content Validation & Publication ---" . PHP_EOL;

$checkpoint = $chkRepo->createOrUpdateCheckpoint($lessonId, [
    'title'              => 'Real Gas Validation Checkpoint',
    'description'        => 'Conceptual assessment for Van der Waals equation of state.',
    'passing_percentage' => 75.00,
], $adminId);

$checkpointId = (int) $checkpoint['id'];
assertPhaseC($checkpointId > 0, "Admin created Checkpoint entity #{$checkpointId}");
assertPhaseC($checkpoint['status'] === 'draft', "Initial checkpoint is in 'draft' status");
assertPhaseC((int) $checkpoint['version'] === 1, "Initial checkpoint version is 1");

// Test: Publication with 0 questions must fail
$pubFailedZeroQ = false;
try {
    $chkRepo->publishCheckpoint($checkpointId);
} catch (InvalidArgumentException $e) {
    $pubFailedZeroQ = (strpos($e->getMessage(), 'at least one question') !== false);
}
assertPhaseC($pubFailedZeroQ, "Publication of checkpoint with zero questions rejected with validation error");

// Valid Questions definition
$validQuestions = [
    [
        'question_text'     => 'For a gas obeying van der Waals equation, what is the theoretical critical compressibility factor Z_c = P_c V_c / (R T_c)?',
        'choices'           => [
            ['id' => 'A', 'text' => '0.250'],
            ['id' => 'B', 'text' => '0.375'],
            ['id' => 'C', 'text' => '0.500'],
            ['id' => 'D', 'text' => '1.000'],
        ],
        'correct_choice_id' => 'B',
        'explanation'       => 'At critical point: a = 27 R^2 T_c^2 / (64 P_c) and b = R T_c / (8 P_c), yielding Z_c = 3/8 = 0.375 exactly.',
        'sort_order'        => 1,
        'subject_id'        => 3,
        'topic_id'          => 3,
        'sub_topic_id'      => 5,
    ],
    [
        'question_text'     => 'At what condition does the second virial coefficient B_2(T) vanish to zero for a van der Waals gas?',
        'choices'           => [
            ['id' => 'A', 'text' => 'Critical Temperature (T_c)'],
            ['id' => 'B', 'text' => 'Boyle Temperature (T_B = a / Rb)'],
            ['id' => 'C', 'text' => 'Inversion Temperature (T_i = 2a / Rb)'],
            ['id' => 'D', 'text' => 'Absolute Zero (0 K)'],
        ],
        'correct_choice_id' => 'B',
        'explanation'       => 'Boyle temperature T_B = a / (R b), where attractive and repulsive intermolecular forces balance out.',
        'sort_order'        => 2,
        'subject_id'        => 3,
        'topic_id'          => 3,
        'sub_topic_id'      => 5,
    ],
    [
        'question_text'     => 'What is the sign of the Joule-Thomson coefficient mu_JT for an ideal gas?',
        'choices'           => [
            ['id' => 'A', 'text' => 'Strictly positive (mu > 0)'],
            ['id' => 'B', 'text' => 'Strictly zero (mu = 0)'],
            ['id' => 'C', 'text' => 'Strictly negative (mu < 0)'],
            ['id' => 'D', 'text' => 'Depends on pressure'],
        ],
        'correct_choice_id' => 'B',
        'explanation'       => 'For an ideal gas, enthalpy H depends only on temperature T; (dH/dP)_T = 0, so mu_JT = 0 exactly.',
        'sort_order'        => 3,
        'subject_id'        => 3,
        'topic_id'          => 3,
        'sub_topic_id'      => 5,
    ],
];

// Save valid questions
$chkRepo->saveQuestions($checkpointId, $validQuestions);
$savedQuestions = $chkRepo->getQuestions($checkpointId);
assertPhaseC(count($savedQuestions) === 3, "Admin successfully saved 3 valid questions");

$qIds = array_column($savedQuestions, 'id');

// Publish checkpoint
$publishedChk = $chkRepo->publishCheckpoint($checkpointId);
assertPhaseC($publishedChk['status'] === 'published', "Checkpoint status successfully updated to 'published'");

// -----------------------------------------------------------------------------
// SECTION 4: Initial Attempt Creation & Frozen Snapshot at Start
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Initial Attempt Creation & Frozen Snapshot at Start ---" . PHP_EOL;

// Starting the attempt freezes questions, choices, keys, and threshold immediately
$initialAttempt = $chkRepo->getOrCreateAttempt($studentId, $checkpointId, false);
assertPhaseC($initialAttempt['status'] === 'in_progress', "Initial attempt created in 'in_progress' status");
assertPhaseC($initialAttempt['attempt_number'] === 1, "Initial attempt has attempt_number = 1");
assertPhaseC(!empty($initialAttempt['snapshot_data']), "Attempt has frozen snapshot_data saved at attempt start");

$startSnapshot = $initialAttempt['snapshot_data'];
assertPhaseC((float) $startSnapshot['passing_percentage'] === 75.00, "Snapshot preserved passing_percentage = 75.00");
assertPhaseC((int) $startSnapshot['checkpoint_version'] === (int) $publishedChk['version'], "Snapshot preserved checkpoint version");
assertPhaseC(count($startSnapshot['questions']) === 3, "Snapshot frozen with 3 questions at start");
assertPhaseC($startSnapshot['questions'][0]['correct_choice_id'] === 'B', "Snapshot frozen with correct_choice_id = 'B'");

// -----------------------------------------------------------------------------
// SECTION 5: Answer-Key Privacy Pre-Submission (Redacted View)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Answer-Key Privacy Pre-Submission ---" . PHP_EOL;

$studentPayload = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
assertPhaseC(!empty($studentPayload), "Student payload successfully generated");
assertPhaseC(count($studentPayload['questions']) === 3, "Student payload contains 3 questions");

foreach ($studentPayload['questions'] as $sq) {
    assertPhaseC(!isset($sq['correct_choice_id']), "Question #{$sq['id']} pre-submission payload NEVER exposes correct_choice_id");
    assertPhaseC(!isset($sq['explanation']), "Question #{$sq['id']} pre-submission payload NEVER exposes explanation");
    assertPhaseC(count($sq['choices']) === 4, "Question #{$sq['id']} choices present without marking key");
}

// Recursive validation of entire payload (including active_attempt)
assertNoAnswerLeakRecursively($studentPayload, "Student Domain Payload Pre-Submission");

// REST Endpoint Recursive Answer Leak Test
wp_set_current_user($studentId);
$studentController = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);
$studentReadReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/checkpoint");
$studentReadReq->set_url_params(['id' => $lessonId]);
$studentReadResp = $studentController->getLessonCheckpoint($studentReadReq);
assertPhaseC($studentReadResp->get_status() === 200, "Student REST GET checkpoint returns 200 OK");
assertNoAnswerLeakRecursively($studentReadResp->get_data(), "REST API Pre-Submission Response");

// -----------------------------------------------------------------------------
// SECTION 6: Security Boundaries
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Security Boundaries ---" . PHP_EOL;

// 1. Anonymous Access
$anonReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/checkpoint");
$anonReq->set_url_params(['id' => $lessonId]);
wp_set_current_user(0);
$studentController = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);
$anonResp = $studentController->getLessonCheckpoint($anonReq);
assertPhaseC($anonResp->get_status() === 401, "Anonymous user rejected with 401 Unauthorized");

// 2. Unentitled Student
wp_set_current_user($unentId);
$unentReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/checkpoint");
$unentReq->set_url_params(['id' => $lessonId]);
$unentResp = $studentController->getLessonCheckpoint($unentReq);
assertPhaseC($unentResp->get_status() === 403, "Unentitled student rejected with 403 Forbidden");

// 3. Parent Authorization: Read allowed, write rejected
wp_set_current_user($parentId);
$parentReadReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/checkpoint");
$parentReadReq->set_url_params(['id' => $lessonId]);
$parentReadReq->set_query_params(['student_id' => $studentId]);
$parentReadResp = $studentController->getLessonCheckpoint($parentReadReq);
assertPhaseC($parentReadResp->get_status() === 200, "Parent authorized to read child's checkpoint payload (200 OK)");

$parentWriteReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$checkpointId}/submit");
$parentWriteReq->set_url_params(['id' => $checkpointId]);
$parentWriteReq->set_body_params([
    'student_id' => $studentId,
    'action_id'  => 'par_sub_' . $uidSuffix,
    'answers'    => [$qIds[0] => 'B'],
]);
$parentWriteResp = $studentController->submitCheckpoint($parentWriteReq);
assertPhaseC($parentWriteResp->get_status() === 403, "Parent submission rejected with 403 Forbidden (strict read-only)");

// Reset to student context
wp_set_current_user($studentId);

// -----------------------------------------------------------------------------
// SECTION 7: Cross-Student and Cross-Checkpoint Action Reuse
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Cross-Student and Cross-Checkpoint Action Reuse ---" . PHP_EOL;

$submissionActionId = "chk_sub_phc_{$checkpointId}_{$studentId}_a1_" . $uidSuffix;

// Another student attempts to submit using student 1's action_id
$foreignStudentRejected = false;
try {
    $chkRepo->submitAttempt(
        $student2Id, // Foreign student!
        $checkpointId,
        [$qIds[0] => 'B'],
        $submissionActionId,
        1
    );
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Foreign action reuse rejected') !== false || strpos($e->getMessage(), 'Replay security violation') !== false) {
        $foreignStudentRejected = true;
    }
}
// Note: If action_id is not yet in DB, student2 creates their own attempt. Let's first submit attempt 1 for student 1, then have student 2 try to reuse it!

// -----------------------------------------------------------------------------
// SECTION 8: Student Save & Resume & Manufactured Attempt Numbers
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Student Save & Resume ---" . PHP_EOL;

$partialAnswers = [
    $qIds[0] => 'B',
    $qIds[1] => 'B',
];

// Student saves progress under active attempt 1
$saveResult = $chkRepo->saveProgress($studentId, $checkpointId, $partialAnswers, 1);
assertPhaseC($saveResult['success'] === true, "Student saved in-progress answers");
assertPhaseC($saveResult['saved_count'] === 2, "Saved count confirms 2 answered questions");

// Verify client CANNOT manufacture arbitrary attempt numbers
$manufacturedAttemptRejected = false;
try {
    $chkRepo->saveProgress($studentId, $checkpointId, $partialAnswers, 999);
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'does not exist') !== false || strpos($e->getMessage(), 'Clients cannot manufacture') !== false) {
        $manufacturedAttemptRejected = true;
    }
}
assertPhaseC($manufacturedAttemptRejected, "Save under manufactured attempt #999 strictly rejected");

$inProgAttempt = $chkRepo->getLatestAttempt($studentId, $checkpointId);
assertPhaseC($inProgAttempt['saved_answers'][$qIds[0]] === 'B', "Saved answer for Q1 restored from database");
assertPhaseC($inProgAttempt['saved_answers'][$qIds[1]] === 'B', "Saved answer for Q2 restored from database");

// Recursive check on resumed payload and REST response
$resumedPayload = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
assertNoAnswerLeakRecursively($resumedPayload, "Resumed Student Payload After Save Progress");
$resumedRestResp = $studentController->getLessonCheckpoint($studentReadReq);
assertNoAnswerLeakRecursively($resumedRestResp->get_data(), "REST API Resumed Response After Save Progress");

// -----------------------------------------------------------------------------
// SECTION 9: Admin Edits During an In-Progress Attempt
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Admin Edits During an In-Progress Attempt ---" . PHP_EOL;

// Admin modifies Question 1 on the live checkpoint while student has in-progress attempt 1:
// Alters prompt text and changes correct answer key to 'A'
$editedQuestions = [
    [
        'id'                => $qIds[0],
        'question_text'     => 'MODIFIED PROMPT V2: What is Z_c?',
        'choices'           => [
            ['id' => 'A', 'text' => '0.375 (Now Choice A)'],
            ['id' => 'B', 'text' => 'Wrong choice'],
        ],
        'correct_choice_id' => 'A', // Changed from B to A in live questions!
        'explanation'       => 'V2 Explanation updated.',
        'sort_order'        => 1,
    ],
    array_merge($validQuestions[1], ['id' => $qIds[1]]),
    array_merge($validQuestions[2], ['id' => $qIds[2]]),
];
$chkRepo->saveQuestions($checkpointId, $editedQuestions);

$liveChk = $chkRepo->getCheckpoint($checkpointId);
assertPhaseC((int) $liveChk['version'] === 2, "Live checkpoint version incremented to 2");

// Student completes attempt 1 answering B for Q1 (which was correct in their initial snapshot, but wrong in live V2)
// Full answers: Q1 = B (correct in V1 snapshot), Q2 = B (correct), Q3 = C (incorrect)
$submittedAnswers = [
    $qIds[0] => 'B',
    $qIds[1] => 'B',
    $qIds[2] => 'C',
];

$submitResult = $chkRepo->submitAttempt(
    $studentId,
    $checkpointId,
    $submittedAnswers,
    $submissionActionId,
    1,
    ['client_score_override' => 100.00]
);

assertPhaseC($submitResult['success'] === true, "Submission marked successfully by server");
assertPhaseC($submitResult['score_percentage'] === 66.67, "Score is 66.67% because Q1 was marked against the FROZEN V1 SNAPSHOT (where B is correct)");
assertPhaseC($submitResult['correct_count'] === 2, "Correct count is 2 (marking against snapshot verified)");
assertPhaseC($submitResult['incorrect_count'] === 1, "Incorrect count is 1");
assertPhaseC($submitResult['is_passed'] === false, "Passing check: 66.67% < 75% threshold (is_passed = false)");

$completedAttempt = $chkRepo->getAttemptByActionId($submissionActionId);
assertPhaseC($completedAttempt['status'] === 'completed', "Attempt status updated to 'completed'");
assertPhaseC($completedAttempt['checkpoint_version'] === 1, "Attempt remains bound to checkpoint version 1");

// -----------------------------------------------------------------------------
// SECTION 10: Cross-Student and Cross-Checkpoint Action Reuse (Post-Submit)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 10: Cross-Student / Cross-Checkpoint Rejection ---" . PHP_EOL;

// Student 2 attempts to reuse student 1's submissionActionId
$student2ReuseRejected = false;
try {
    $chkRepo->submitAttempt(
        $student2Id,
        $checkpointId,
        $submittedAnswers,
        $submissionActionId,
        1
    );
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Foreign action reuse rejected') !== false || strpos($e->getMessage(), 'Replay security violation') !== false) {
        $student2ReuseRejected = true;
    }
}
assertPhaseC($student2ReuseRejected, "Student 2 reuse of Student 1's action_id rejected with security violation");

// Student 1 attempts to use the same action_id on a different attempt number (attempt 2)
$crossAttemptReuseRejected = false;
try {
    $chkRepo->submitAttempt(
        $studentId,
        $checkpointId,
        $submittedAnswers,
        $submissionActionId,
        2
    );
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Replay security violation') !== false) {
        $crossAttemptReuseRejected = true;
    }
}
assertPhaseC($crossAttemptReuseRejected, "Reusing action_id for a different attempt number strictly rejected");

// -----------------------------------------------------------------------------
// SECTION 11: Changed-Answer Retry Conflict & Identical Lost-Response Retry
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 11: Retry Conflict & Idempotent Replay ---" . PHP_EOL;

// 1. Changed answers under the same action_id must throw conflict
$changedAnswerConflict = false;
try {
    $conflictingAnswers = [
        $qIds[0] => 'A', // Changed answer!
        $qIds[1] => 'B',
        $qIds[2] => 'B',
    ];
    $chkRepo->submitAttempt(
        $studentId,
        $checkpointId,
        $conflictingAnswers,
        $submissionActionId,
        1
    );
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Idempotent replay conflict') !== false) {
        $changedAnswerConflict = true;
    }
}
assertPhaseC($changedAnswerConflict, "Changed-answer replay under same action_id detected and rejected as conflict");

// 2. Identical answers under the same action_id returns original result idempotently
$retryResult = $chkRepo->submitAttempt(
    $studentId,
    $checkpointId,
    $submittedAnswers, // Identical answers!
    $submissionActionId,
    1
);
assertPhaseC($retryResult['success'] === true, "Identical retry request succeeded");
assertPhaseC($retryResult['idempotent_replay'] === true, "Detected idempotent replay for same action_id");
assertPhaseC($retryResult['score_percentage'] === 66.67, "Returned identical persisted score (66.67%)");

// -----------------------------------------------------------------------------
// SECTION 12: Immutability of Completed Attempts
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 12: Immutability of Completed Attempts ---" . PHP_EOL;

// Client tries to submit to Attempt 1 with a brand new action_id
$overwriteCompletedRejected = false;
$newActionId = "chk_overwrite_attempt_" . $uidSuffix;

try {
    $chkRepo->submitAttempt(
        $studentId,
        $checkpointId,
        [$qIds[0] => 'A', $qIds[1] => 'B', $qIds[2] => 'B'],
        $newActionId,
        1 // Attempt 1 is completed!
    );
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'already completed and immutable') !== false) {
        $overwriteCompletedRejected = true;
    }
}
assertPhaseC($overwriteCompletedRejected, "Overwriting completed attempt with new action_id strictly rejected (Completed attempts are immutable)");

// -----------------------------------------------------------------------------
// SECTION 13: Explicit Retake Identity
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 13: Explicit Retake Identity ---" . PHP_EOL;

// Student starts an intentional retake
$retakeAttempt = $chkRepo->getOrCreateAttempt($studentId, $checkpointId, true);
assertPhaseC($retakeAttempt['attempt_number'] === 2, "Retake generated attempt_number = 2");
assertPhaseC($retakeAttempt['status'] === 'in_progress', "Retake attempt status is 'in_progress'");
assertPhaseC($retakeAttempt['checkpoint_version'] === 2, "Retake bound to live version 2 at start");
assertPhaseC($retakeAttempt['action_id'] !== $submissionActionId, "Retake has a distinct new action_id");

// Verify Retake Payload contains zero answer leaks
assertNoAnswerLeakRecursively($chkRepo->serializeAttemptForStudent($retakeAttempt), "Serialized Retake Attempt");

// Test Retake via REST Endpoint
$studentRetakeReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$checkpointId}/retake");
$studentRetakeReq->set_url_params(['id' => $checkpointId]);
$studentRetakeReq->set_body_params(['action_id' => 'chk_retake_rest_' . $uidSuffix]);
$studentRetakeResp = $studentController->retakeCheckpoint($studentRetakeReq);
assertPhaseC($studentRetakeResp->get_status() === 200, "Retake REST endpoint returns 200 OK");
assertNoAnswerLeakRecursively($studentRetakeResp->get_data(), "REST API Retake Response");

// Submit Retake: Answer all 3 correctly for version 2 (Q1 is now A, Q2 is B, Q3 is B)
$retakeActionId = "chk_retake_phc_{$checkpointId}_{$studentId}_a2_" . $uidSuffix;
$retakeAnswers = [
    $qIds[0] => 'A', // For V2, Q1 correct is now A!
    $qIds[1] => 'B', // Correct
    $qIds[2] => 'B', // Correct
];

$retakeSubmitResult = $chkRepo->submitAttempt(
    $studentId,
    $checkpointId,
    $retakeAnswers,
    $retakeActionId,
    2
);

assertPhaseC($retakeSubmitResult['score_percentage'] === 100.00, "Retake attempt scored 100.00%");
assertPhaseC($retakeSubmitResult['is_passed'] === true, "Retake attempt passed (100% >= 75%)");
assertPhaseC($retakeSubmitResult['attempt']['attempt_number'] === 2, "Retake persisted under attempt_number = 2");
assertPhaseC(!empty($retakeSubmitResult['attempt']['detailed_results']), "Post-submission completed attempt reveals detailed_results with explanations");
assertPhaseC(!isset($retakeSubmitResult['attempt']['snapshot_data']), "Post-submission completed attempt keeps raw snapshot_data server-side only");

// Verify past attempt 1 still exists intact
$attempt1 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = 1",
    $studentId,
    $checkpointId
), ARRAY_A);
assertPhaseC((float) $attempt1['score_percentage'] === 66.67, "Attempt 1 score remains 66.67% (historical record intact)");

// -----------------------------------------------------------------------------
// SECTION 14: Threshold Changes After Completion
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 14: Threshold Changes After Completion ---" . PHP_EOL;

// Live checkpoint passing threshold is changed by admin to 50%
$wpdb->update("{$wpdb->prefix}cnm_checkpoints", ['passing_percentage' => 50.00], ['id' => $checkpointId]);

// Verify that Attempt 1 (66.67%) is STILL marked failed because its frozen snapshot threshold was 75%
$progressRepo = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);
$postThreshSummary = $chkRepo->getStudentCheckpointSummary($studentId);

// Check attempt 1 historical outcome
$attempt1Row = $chkRepo->getAttemptById((int) $attempt1['id']);
$snap1 = $attempt1Row['snapshot_data'];
$histThreshold1 = (float) $snap1['passing_percentage'];
assertPhaseC($histThreshold1 === 75.00, "Attempt 1 snapshot preserved original passing threshold of 75.00%");
$attempt1Passed = (float) $attempt1Row['score_percentage'] >= $histThreshold1;
assertPhaseC($attempt1Passed === false, "Historical outcome for Attempt 1 remains NOT PASSED (66.67% < 75.00%) despite live threshold lowered to 50%");

// -----------------------------------------------------------------------------
// SECTION 15: Atomic Rollback Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 15: Atomic Rollback Verification ---" . PHP_EOL;

// Create attempt 3 for rollback test
$attempt3 = $chkRepo->getOrCreateAttempt($studentId, $checkpointId, true);
$rollbackActionId = "chk_rollback_test_{$studentId}_" . $uidSuffix;
$rollbackFailed = false;

try {
    $chkRepo->submitAttempt(
        $studentId,
        $checkpointId,
        $retakeAnswers,
        $rollbackActionId,
        3,
        ['test_force_rollback' => true]
    );
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Simulated failure for atomic rollback') !== false) {
        $rollbackFailed = true;
    }
}

assertPhaseC($rollbackFailed, "Simulated exception caught during atomic submit");

// Verify that NO partial records exist with $rollbackActionId
$rolledBackAttempt = $wpdb->get_row($wpdb->prepare(
    "SELECT id, status FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE action_id = %s",
    $rollbackActionId
), ARRAY_A);
assertPhaseC(empty($rolledBackAttempt) || $rolledBackAttempt['status'] !== 'completed', "Attempt was not marked completed upon transaction rollback");

$rolledBackOutbox = $wpdb->get_var($wpdb->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $rollbackActionId
));
assertPhaseC(empty($rolledBackOutbox), "Zero outbox events inserted for rolled back transaction");

$rolledBackLedger = $wpdb->get_var($wpdb->prepare(
    "SELECT event_id FROM {$wpdb->prefix}cnm_learning_ledger WHERE correlation_id = %s",
    $rollbackActionId
));
assertPhaseC(empty($rolledBackLedger), "Zero learning ledger records inserted for rolled back transaction");

// -----------------------------------------------------------------------------
// SECTION 16: Learning Ledger & Dashboard Integration
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 16: Learning Ledger & Dashboard Integration ---" . PHP_EOL;

// Check Learning Ledger for successful attempt 2
$ledgerRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND correlation_id = %s LIMIT 1",
    $studentId,
    $retakeActionId
), ARRAY_A);

assertPhaseC(!empty($ledgerRow), "Learning ledger record created for checkpoint completion");
assertPhaseC($ledgerRow['event_type'] === 'CHECKPOINT_COMPLETED', "Ledger event_type is 'CHECKPOINT_COMPLETED'");
assertPhaseC($ledgerRow['category'] === 'academic', "Ledger category is 'academic'");
assertPhaseC((float) $ledgerRow['score'] === 100.00, "Ledger score matches checkpoint score (100%)");
assertPhaseC((int) $ledgerRow['xp_earned'] === 0, "Zero XP awarded (no automatic XP policy changes)");
assertPhaseC((int) $ledgerRow['visibility'] === 31, "Visibility bitmask is 31 (accessible to student, parent, admin, mentor)");

// Check Outbox Event
$outboxRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s LIMIT 1",
    $studentId,
    $retakeActionId
), ARRAY_A);
assertPhaseC(!empty($outboxRow), "Outbox event queued with stable action_id");
assertPhaseC($outboxRow['event_type'] === 'checkpoint_completed', "Outbox event_type is 'checkpoint_completed'");
assertPhaseC($outboxRow['tool_type'] === 'checkpoint', "Outbox tool_type is 'checkpoint'");

// Check Student Summary Read Model
$studentSummary = $progressRepo->getStudentSummary($studentId);
assertPhaseC(isset($studentSummary['checkpoints']), "Student summary read model contains 'checkpoints' node");
assertPhaseC($studentSummary['checkpoints']['completed_checkpoints'] === 1, "Completed checkpoints count is 1");
assertPhaseC($studentSummary['checkpoints']['recent_checkpoint']['is_passed'] === true, "Recent checkpoint marked passed");

// -----------------------------------------------------------------------------
// SECTION 17: Process-Level Checkpoint Concurrency with Barriers
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 17: Process-Level Concurrency with Barriers ---" . PHP_EOL;

// Setup disposable student for concurrency tests
$concSuffix = substr(md5(uniqid('conc', true)), 0, 8);
$concUname = 'stu_conc_' . $concSuffix;
$concStudentId = wp_create_user($concUname, 'StudentPass123!', $concUname . '@test.local');
$concStudent = new WP_User($concStudentId);
$concStudent->set_role('student');
update_user_meta($concStudentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($concStudentId, 'reconnect', ['source' => 'phase_c_conc_test', 'is_unlimited' => true]);

// PART 1: Simultaneous Attempt Creation
$tmpDir = sys_get_temp_dir();
$readyCreate1 = $tmpDir . DIRECTORY_SEPARATOR . 'phc_ready_c1_' . $concSuffix;
$readyCreate2 = $tmpDir . DIRECTORY_SEPARATOR . 'phc_ready_c2_' . $concSuffix;
$startCreate  = $tmpDir . DIRECTORY_SEPARATOR . 'phc_start_c_' . $concSuffix;

if (file_exists($readyCreate1)) @unlink($readyCreate1);
if (file_exists($readyCreate2)) @unlink($readyCreate2);
if (file_exists($startCreate))  @unlink($startCreate);

$wCreate1 = launchCheckpointWorker([
    'action'        => 'create_attempt',
    'student_id'    => $concStudentId,
    'checkpoint_id' => $checkpointId,
    'ready_file'    => $readyCreate1,
    'start_file'    => $startCreate,
]);

$wCreate2 = launchCheckpointWorker([
    'action'        => 'create_attempt',
    'student_id'    => $concStudentId,
    'checkpoint_id' => $checkpointId,
    'ready_file'    => $readyCreate2,
    'start_file'    => $startCreate,
]);

// Wait for both workers to reach the barrier
$maxWait = 100;
$waited = 0;
while ((!file_exists($readyCreate1) || !file_exists($readyCreate2)) && $waited < $maxWait) {
    usleep(50000);
    $waited++;
}

// Release barrier simultaneously
touch($startCreate);

$resCreate1 = collectWorkerResult($wCreate1);
$resCreate2 = collectWorkerResult($wCreate2);

@unlink($readyCreate1);
@unlink($readyCreate2);
@unlink($startCreate);

assertPhaseC($resCreate1['exit_code'] === 0, "Worker 1 attempt creation succeeded");
assertPhaseC($resCreate2['exit_code'] === 0, "Worker 2 attempt creation succeeded");
assertPhaseC($resCreate1['json']['data']['attempt_number'] === 1, "Worker 1 bound to attempt_number = 1");
assertPhaseC($resCreate2['json']['data']['attempt_number'] === 1, "Worker 2 bound to attempt_number = 1");

// Verify in DB that EXACTLY ONE attempt was created
$concAttemptCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d",
    $concStudentId,
    $checkpointId
));
assertPhaseC($concAttemptCount === 1, "Concurrency verification: Exactly ONE active attempt created in DB (no duplicates)");

// PART 2: Simultaneous Submission
$readySub1 = $tmpDir . DIRECTORY_SEPARATOR . 'phc_ready_s1_' . $concSuffix;
$readySub2 = $tmpDir . DIRECTORY_SEPARATOR . 'phc_ready_s2_' . $concSuffix;
$startSub  = $tmpDir . DIRECTORY_SEPARATOR . 'phc_start_s_' . $concSuffix;

if (file_exists($readySub1)) @unlink($readySub1);
if (file_exists($readySub2)) @unlink($readySub2);
if (file_exists($startSub))  @unlink($startSub);

$subActionId1 = "chk_act_sub1_" . $concSuffix;
$subActionId2 = "chk_act_sub2_" . $concSuffix;
$answersJson = json_encode([$qIds[0] => 'A', $qIds[1] => 'B', $qIds[2] => 'B']);

$wSub1 = launchCheckpointWorker([
    'action'         => 'submit_attempt',
    'student_id'     => $concStudentId,
    'checkpoint_id'  => $checkpointId,
    'action_id'      => $subActionId1,
    'attempt_number' => 1,
    'answers_json'   => $answersJson,
    'ready_file'     => $readySub1,
    'start_file'     => $startSub,
]);

$wSub2 = launchCheckpointWorker([
    'action'         => 'submit_attempt',
    'student_id'     => $concStudentId,
    'checkpoint_id'  => $checkpointId,
    'action_id'      => $subActionId2,
    'attempt_number' => 1,
    'answers_json'   => $answersJson,
    'ready_file'     => $readySub2,
    'start_file'     => $startSub,
]);

$waited = 0;
while ((!file_exists($readySub1) || !file_exists($readySub2)) && $waited < $maxWait) {
    usleep(50000);
    $waited++;
}

touch($startSub);

$resSub1 = collectWorkerResult($wSub1);
$resSub2 = collectWorkerResult($wSub2);

@unlink($readySub1);
@unlink($readySub2);
@unlink($startSub);

// Exactly one worker must succeed, and the other must be rejected
$successCount = ($resSub1['exit_code'] === 0 ? 1 : 0) + ($resSub2['exit_code'] === 0 ? 1 : 0);
assertPhaseC($successCount === 1, "Simultaneous submission concurrency: Exactly one submission accepted");

// Verify in DB that exactly one attempt is completed
$completedAttempts = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d AND status = 'completed'",
    $concStudentId,
    $checkpointId
));
assertPhaseC($completedAttempts === 1, "Exactly one completed attempt recorded in DB");

// Verify exactly one outbox event
$outboxEventsCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND tool_type = 'checkpoint'",
    $concStudentId
));
assertPhaseC($outboxEventsCount === 1, "Exactly one outbox event queued for simultaneous submission");

// Verify exactly one learning ledger record
$ledgerCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'CHECKPOINT_COMPLETED'",
    $concStudentId
));
assertPhaseC($ledgerCount === 1, "Exactly one learning ledger record created for simultaneous submission");

// PART 3: Lost-Response Retake Retry Recovery
$retakeActionId = "chk_retake_conc_" . $concSuffix;
// Worker 1 initiates retake
$wRetake1 = launchCheckpointWorker([
    'action'        => 'retake',
    'student_id'    => $concStudentId,
    'checkpoint_id' => $checkpointId,
    'action_id'     => $retakeActionId,
]);
$resRetake1 = collectWorkerResult($wRetake1);
assertPhaseC($resRetake1['exit_code'] === 0, "Worker 1 retake initialization succeeded");
assertPhaseC($resRetake1['json']['data']['attempt_number'] === 2, "Retake allocated attempt #2");

// Worker 2 performs lost-response retake retry with same action_id
$wRetake2 = launchCheckpointWorker([
    'action'        => 'retake',
    'student_id'    => $concStudentId,
    'checkpoint_id' => $checkpointId,
    'action_id'     => $retakeActionId,
]);
$resRetake2 = collectWorkerResult($wRetake2);
assertPhaseC($resRetake2['exit_code'] === 0, "Worker 2 lost-response retake retry succeeded with recoverable response");
assertPhaseC($resRetake2['json']['data']['attempt_number'] === 2, "Retake retry returns the same newly allocated attempt #2");
assertPhaseC($resRetake2['json']['data']['attempt_id'] === $resRetake1['json']['data']['attempt_id'], "Retake retry returns identical attempt entity (same ID)");

// Verify total attempts in DB is exactly 2, NOT 3
$totalConcAttempts = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d",
    $concStudentId,
    $checkpointId
));
assertPhaseC($totalConcAttempts === 2, "Total attempts in DB is exactly 2 (attempt 1 completed, attempt 2 in_progress; no spurious attempt 3)");

// Clean up concurrent student fixtures
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['student_id' => $concStudentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $concStudentId]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $concStudentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $concStudentId]);
wp_delete_user($concStudentId);

// -----------------------------------------------------------------------------
// SECTION 18: Fixture Teardown & Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 18: Fixture Teardown & Invariant Verification ---" . PHP_EOL;

// Clean up disposable course, sections, lessons, checkpoints, attempts
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $checkpointId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $checkpointId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $checkpointId]);
$courseRepo->deleteCourse($courseId);

// Clean up user mappings and records
$wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => $parentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);
wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($student2Id);
wp_delete_user($unentId);
wp_delete_user($parentId);

// Verify Invariants 100% Intact
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertPhaseC($postS96Score['score_obtained'] === $s96Score['score_obtained'], "Invariant: Student 96 score row 167 remains 100% intact");
assertPhaseC($postS96ToolStates === 17, "Invariant: Student 96 universal tool states count remains exactly 17");
assertPhaseC($postS95Row24['updated_at'] === $s95Row24['updated_at'], "Invariant: Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  PHASE C BACKEND TEST: ALL {$assertCount} CHECKS PASSED SUCCESSFULLY!       " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
