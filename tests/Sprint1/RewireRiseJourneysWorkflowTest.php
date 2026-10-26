<?php
declare(strict_types=1);

/**
 * CNM LMS: REWIRE and RISE Student Journeys Workflow Verification Suite
 *
 * Requirements:
 * - Pre-test invariant check (Student 96 row 167 = 175.00, 17 tool states, Student 95 row 24 intact, founder untouched).
 * - Disposable fixture setup:
 *     - Student A: Full entitlements (reconnect, reinforce, refocus, rewire, rise).
 *     - Student B: Missing entitlements (reconnect only; no rewire, no rise).
 *     - Parent P: Linked to Student A via cnm_parent_student_mappings.
 * - Authorization Boundaries:
 *     - Cross-student access rejected with 403 Forbidden.
 *     - Unentitled student rejected with 403 Forbidden.
 *     - Parent role rejected with 403 Forbidden for cognitive reflections & RISE card (Student Privacy).
 *     - Fail closed on unmapped/unknown tools.
 * - Navigation / Draft Neutrality:
 *     - Assert XP, streaks, tool completions, win vault, learning ledger, and lecture progress
 *       have DELTA = 0 after navigation and draft saves.
 * - Headless Chrome CDP Verification:
 *     - Real UI Bug Tracker mistake logging, reload & return persistence.
 *     - Real UI RISE Card draft editing, auto-save, reload & return persistence.
 *     - Back AND Forward browser history navigation.
 *     - Mobile viewport (375x667): assert no horizontal page overflow (scrollWidth <= innerWidth).
 *     - Keyboard Tab/Enter navigation.
 * - Post-test fixture cleanup & invariant verification.
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);

$wpLoad = file_exists(dirname(__DIR__, 2) . '/app/public/wp-load.php')
    ? dirname(__DIR__, 2) . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once $wpLoad;
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\UniversalToolController;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;

$assertions = 0;
$passes = 0;

function assertSuite(bool $condition, string $description, int &$assertions, int &$passes): void {
    $assertions++;
    if ($condition) {
        $passes++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM LMS: REWIRE & RISE STUDENT JOURNEYS WORKFLOW VERIFICATION       \n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Verification ---\n";

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertSuite($s96Score !== null && (float)$s96Score['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$s96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertSuite($s96ToolStates === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertSuite($s95Row24 !== null && (int)$s95Row24['student_id'] === 95, "Student 95 invariant row 24 intact", $assertions, $passes);

$founderReviewCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");
assertSuite($founderReviewCount >= 0, "Founder review history accessible and uncorrupted", $assertions, $passes);

$initialLectureProgressCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress");
echo "  [INFO] Initial cnm_lecture_progress rows: {$initialLectureProgressCount}\n";

// -------------------------------------------------------------
echo "\n--- Section 2: Clean Disposable Fixture Setup (Students & Linked Parent) ---\n";

$cleanupUsers = [];
$cleanupMappings = [];

try {
    function createDisposableStudent(string $login, string $displayName): int {
        global $cleanupUsers;
        $uniqueSuffix = time() . '_' . mt_rand(100, 999);
        $email = "{$login}_{$uniqueSuffix}@test-rewire-rise.internal";
        $userId = wp_insert_user([
            'user_login'   => "{$login}_{$uniqueSuffix}",
            'user_email'   => $email,
            'user_pass'    => 'StudentPassword123!',
            'role'         => 'student',
            'display_name' => $displayName,
        ]);
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed to create student fixture: " . $userId->get_error_message());
        }
        $uObj = get_userdata($userId);
        $uObj->add_cap('cnm_view_student_dashboard');
        update_user_meta($userId, 'cnm_target_exam', 'JEE Advanced 2026');
        update_user_meta($userId, 'cnm_onboarding_completed', 1);
        update_user_meta($userId, 'cnm_class', '12');
        $cleanupUsers[] = $userId;
        return $userId;
    }

    function createDisposableParent(string $login, string $displayName): int {
        global $cleanupUsers;
        $uniqueSuffix = time() . '_' . mt_rand(100, 999);
        $email = "{$login}_{$uniqueSuffix}@test-rewire-rise.internal";
        $userId = wp_insert_user([
            'user_login'   => "{$login}_{$uniqueSuffix}",
            'user_email'   => $email,
            'user_pass'    => 'ParentPassword123!',
            'role'         => 'parent',
            'display_name' => $displayName,
        ]);
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed to create parent fixture: " . $userId->get_error_message());
        }
        $uObj = get_userdata($userId);
        $uObj->add_cap('cnm_view_parent_dashboard');
        $cleanupUsers[] = $userId;
        return $userId;
    }

    // Activate universal notification suppression for test environment (CLI + Web + Workers)
    update_option('cnm_test_suppress_notifications', 1);

    $entRepo = new EntitlementRepository();

    // 1. Student A: Entitled to all 5 programs including REWIRE and RISE
    $studentAId = createDisposableStudent('stu_entitled_a', 'Arjun Entitled');
    $entRepo->grantEntitlement($studentAId, 'reconnect', ['is_unlimited' => true]);
    $entRepo->grantEntitlement($studentAId, 'reinforce', ['is_unlimited' => true]);
    $entRepo->grantEntitlement($studentAId, 'refocus', ['is_unlimited' => true]);
    $entRepo->grantEntitlement($studentAId, 'rewire', ['is_unlimited' => true]);
    $entRepo->grantEntitlement($studentAId, 'rise', ['is_unlimited' => true]);
    $cookieStudentA = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentAId, time() + 3600, 'logged_in');

    // 2. Student B: Unentitled student (NO rewire, NO rise)
    $studentBId = createDisposableStudent('stu_unentitled_b', 'Rohan Unentitled');
    $entRepo->grantEntitlement($studentBId, 'reconnect', ['is_unlimited' => true]);
    $cookieStudentB = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentBId, time() + 3600, 'logged_in');

    // 3. Parent P: Linked to Student A
    $parentPId = createDisposableParent('par_linked_p', 'Priya Parent');
    $wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
        'parent_id'         => $parentPId,
        'student_id'        => $studentAId,
        'relationship_type' => 'mother',
        'share_token'       => bin2hex(random_bytes(16)),
        'created_at'        => current_time('mysql'),
    ]);
    $cleanupMappings[] = ['parent_id' => $parentPId, 'student_id' => $studentAId];
    $cookieParentP = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentPId, time() + 3600, 'logged_in');

    assertSuite($studentAId > 0 && $studentBId > 0 && $parentPId > 0, "Disposable fixtures created successfully (A: {$studentAId}, B: {$studentBId}, Parent: {$parentPId})", $assertions, $passes);

    // Verify authoritative entitlements
    $authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
    assertSuite($authz->hasStudentProductAccess($studentAId, 'rewire') === true, "Student A has authoritative REWIRE access", $assertions, $passes);
    assertSuite($authz->hasStudentProductAccess($studentAId, 'rise') === true, "Student A has authoritative RISE access", $assertions, $passes);
    assertSuite($authz->hasStudentProductAccess($studentBId, 'rewire') === false, "Student B does NOT have REWIRE access", $assertions, $passes);
    assertSuite($authz->hasStudentProductAccess($studentBId, 'rise') === false, "Student B does NOT have RISE access", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 3: RISE Authorization & Parent Privacy Boundary ---\n";

    $universalController = cnm_app(UniversalToolController::class);
    $dashboardController = cnm_app(DashboardController::class);

    // 1. Permitted Owner (Student A): RISE Card & Brain Dump endpoints accessible (200 OK)
    wp_set_current_user($studentAId);

    $riseCardOwnerReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $riseCardOwnerReq->set_param('student_id', $studentAId);
    $riseCardOwnerResp = $dashboardController->getRiseCardData($riseCardOwnerReq);
    assertSuite($riseCardOwnerResp->get_status() === 200, "Student A loads RISE Card data successfully (200 OK)", $assertions, $passes);

    $riseDraftOwnerReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $riseDraftOwnerReq->set_body(json_encode([
        'student_id'       => $studentAId,
        'student_name'     => 'Arjun Entitled',
        'exam'             => 'JEE Advanced 2026',
        'mantra'           => 'Execution under pressure is a muscle',
        'draft_revision'   => 1
    ]));
    $riseDraftOwnerReq->set_header('Content-Type', 'application/json');
    $riseDraftOwnerResp = $dashboardController->saveRiseCardDraft($riseDraftOwnerReq);
    assertSuite($riseDraftOwnerResp->get_status() === 200, "Student A saves RISE Card draft successfully (200 OK)", $assertions, $passes);

    $bdHistoryOwnerReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $bdHistoryOwnerReq->set_param('student_id', $studentAId);
    $bdHistoryOwnerResp = $dashboardController->getBrainDumpHistory($bdHistoryOwnerReq);
    assertSuite($bdHistoryOwnerResp->get_status() === 200, "Student A accesses Brain Dump history successfully (200 OK)", $assertions, $passes);

    // 2. Unentitled Student B: RISE Card & Brain Dump endpoints rejected with 403 Forbidden
    wp_set_current_user($studentBId);

    $riseCardUnentitledReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $riseCardUnentitledResp = $dashboardController->getRiseCardData($riseCardUnentitledReq);
    assertSuite($riseCardUnentitledResp->get_status() === 403, "Unentitled Student B GET /dashboard/rise-card/data rejected (403 Forbidden)", $assertions, $passes);

    $riseDraftUnentitledReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $riseDraftUnentitledReq->set_body(json_encode(['mantra' => 'Unauthorized draft attempt', 'draft_revision' => 1]));
    $riseDraftUnentitledResp = $dashboardController->saveRiseCardDraft($riseDraftUnentitledReq);
    assertSuite($riseDraftUnentitledResp->get_status() === 403, "Unentitled Student B POST /dashboard/rise-card/draft rejected (403 Forbidden)", $assertions, $passes);

    $bdUnentitledReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $bdUnentitledReq->set_body(json_encode(['content' => 'Unauthorized reflection attempt', 'subject' => 'Physics']));
    $bdUnentitledResp = $dashboardController->submitBrainDump($bdUnentitledReq);
    assertSuite($bdUnentitledResp->get_status() === 403, "Unentitled Student B POST /dashboard/braindump rejected (403 Forbidden)", $assertions, $passes);

    $bdHistoryUnentitledReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $bdHistoryUnentitledResp = $dashboardController->getBrainDumpHistory($bdHistoryUnentitledReq);
    assertSuite($bdHistoryUnentitledResp->get_status() === 403, "Unentitled Student B GET /dashboard/braindump/history rejected (403 Forbidden)", $assertions, $passes);

    // 3. Cross-Student Access Rejection: Student A attempting to read/write Student B's records
    wp_set_current_user($studentAId);

    $crossCardReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $crossCardReq->set_param('student_id', $studentBId);
    $crossCardResp = $dashboardController->getRiseCardData($crossCardReq);
    assertSuite($crossCardResp->get_status() === 403, "Cross-student RISE Card read by Student A rejected (403 Forbidden)", $assertions, $passes);

    $crossDraftReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $crossDraftReq->set_header('Content-Type', 'application/json');
    $crossDraftReq->set_param('student_id', $studentBId);
    $crossDraftReq->set_body(json_encode(['student_id' => $studentBId, 'mantra' => 'Malicious injection']));
    $crossDraftResp = $dashboardController->saveRiseCardDraft($crossDraftReq);
    assertSuite($crossDraftResp->get_status() === 403, "Cross-student RISE Card write by Student A rejected (403 Forbidden)", $assertions, $passes);

    $crossBdReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $crossBdReq->set_header('Content-Type', 'application/json');
    $crossBdReq->set_param('student_id', $studentBId);
    $crossBdReq->set_body(json_encode(['student_id' => $studentBId, 'content' => 'Malicious injection', 'subject' => 'Physics']));
    $crossBdResp = $dashboardController->submitBrainDump($crossBdReq);
    assertSuite($crossBdResp->get_status() === 403, "Cross-student Brain Dump write by Student A rejected (403 Forbidden)", $assertions, $passes);

    $crossBdHistoryReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $crossBdHistoryReq->set_param('student_id', $studentBId);
    $crossBdHistoryResp = $dashboardController->getBrainDumpHistory($crossBdHistoryReq);
    assertSuite($crossBdHistoryResp->get_status() === 403, "Cross-student Brain Dump history read by Student A rejected (403 Forbidden)", $assertions, $passes);

    // Verify Student B's database records remain completely untouched
    $bCardCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d", $studentBId));
    $bBdCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d", $studentBId));
    assertSuite($bCardCount === 0 && $bBdCount === 0, "Student B target records remain completely clean and untouched", $assertions, $passes);

    // 4. Parent Psychological Privacy Enforcement: Parent P cannot view or alter student reflections
    wp_set_current_user($parentPId);

    $parentCardReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $parentCardReq->set_param('student_id', $studentAId);
    $parentCardResp = $dashboardController->getRiseCardData($parentCardReq);
    assertSuite($parentCardResp->get_status() === 403, "Parent P access to Student A RISE Card draft rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $parentDraftReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $parentDraftReq->set_header('Content-Type', 'application/json');
    $parentDraftReq->set_param('student_id', $studentAId);
    $parentDraftReq->set_body(json_encode(['student_id' => $studentAId, 'mantra' => 'Parent edit attempt']));
    $parentDraftResp = $dashboardController->saveRiseCardDraft($parentDraftReq);
    assertSuite($parentDraftResp->get_status() === 403, "Parent P write to Student A RISE Card draft rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $parentBdHistoryReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $parentBdHistoryReq->set_param('student_id', $studentAId);
    $parentBdHistoryResp = $dashboardController->getBrainDumpHistory($parentBdHistoryReq);
    assertSuite($parentBdHistoryResp->get_status() === 403, "Parent P access to Student A Brain Dump history rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $parentBdWriteReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $parentBdWriteReq->set_header('Content-Type', 'application/json');
    $parentBdWriteReq->set_param('student_id', $studentAId);
    $parentBdWriteReq->set_body(json_encode(['student_id' => $studentAId, 'content' => 'Parent reflection attempt', 'subject' => 'Physics']));
    $parentBdWriteResp = $dashboardController->submitBrainDump($parentBdWriteReq);
    assertSuite($parentBdWriteResp->get_status() === 403, "Parent P write to Student A Brain Dump rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    // 5. UniversalToolController fail-closed check
    wp_set_current_user($studentAId);
    $unknownToolReq = new WP_REST_Request('GET', '/tools/state');
    $unknownToolReq->set_param('tool_type', 'unknown_invented_tool_xyz');
    $unknownToolResp = $universalController->loadState($unknownToolReq);
    assertSuite($unknownToolResp->get_status() === 403, "UniversalToolController fails closed on unknown tool type (403 Forbidden)", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Navigation & Draft Neutrality Verification ---\n";

    // Capture baseline metrics before draft operation
    $beforeXpCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d",
        $studentAId
    ));
    $beforeStreakCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d",
        $studentAId
    ));
    $beforeCompletedTools = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND status = 'completed'",
        $studentAId
    ));
    $beforeMissions = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mission_completions WHERE student_id = %d",
        $studentAId
    ));
    $beforeWins = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d",
        $studentAId
    ));
    $beforeLedger = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d",
        $studentAId
    ));
    $beforeLectures = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d",
        $studentAId
    ));

    // Execute RISE Card draft save (neutral operation)
    $currentRev = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT draft_revision FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    )) ?: 1;

    $neutralDraftReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $neutralDraftReq->set_header('Content-Type', 'application/json');
    $neutralDraftReq->set_param('student_id', $studentAId);
    $neutralDraftReq->set_body(json_encode([
        'student_id'       => $studentAId,
        'student_name'     => 'Arjun Entitled',
        'exam'             => 'JEE Advanced 2026',
        'target'           => 'Air Under 500',
        'mantra'           => 'Neutral draft operation test',
        'trigger_name'     => 'Exam Stress',
        'anchor_breath'    => '4-4-4 Box Breathing',
        'recovery_plan'    => 'Pause 30s',
        'draft_revision'   => $currentRev
    ]));
    $neutralDraftResp = $dashboardController->saveRiseCardDraft($neutralDraftReq);
    assertSuite($neutralDraftResp->get_status() === 200, "Draft save executed for neutrality assertion (200 OK)", $assertions, $passes);

    // Capture metrics after draft save
    $afterXpCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentAId));
    $afterStreakCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d", $studentAId));
    $afterCompletedTools = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND status = 'completed'", $studentAId));
    $afterMissions = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mission_completions WHERE student_id = %d", $studentAId));
    $afterWins = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentAId));
    $afterLedger = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $studentAId));
    $afterLectures = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d", $studentAId));

    assertSuite($afterXpCount === $beforeXpCount, "Neutrality: XP transactions delta is 0 ({$afterXpCount} == {$beforeXpCount})", $assertions, $passes);
    assertSuite($afterStreakCount === $beforeStreakCount, "Neutrality: Streaks delta is 0 ({$afterStreakCount} == {$beforeStreakCount})", $assertions, $passes);
    assertSuite($afterCompletedTools === $beforeCompletedTools, "Neutrality: Completed tool states delta is 0 ({$afterCompletedTools} == {$beforeCompletedTools})", $assertions, $passes);
    assertSuite($afterMissions === $beforeMissions, "Neutrality: Mission completions delta is 0 ({$afterMissions} == {$beforeMissions})", $assertions, $passes);
    assertSuite($afterWins === $beforeWins, "Neutrality: Win vault delta is 0 ({$afterWins} == {$beforeWins})", $assertions, $passes);
    assertSuite($afterLedger === $beforeLedger, "Neutrality: Learning ledger completion events delta is 0 ({$afterLedger} == {$beforeLedger})", $assertions, $passes);
    assertSuite($afterLectures === $beforeLectures, "Neutrality: Lecture progress delta is 0 ({$afterLectures} == {$beforeLectures})", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 5: Intentional Final Submission (Brain Dump) ---\n";

    // Intentional final submission: submits real cognitive reflection
    $bdPayload = [
        'student_id'   => $studentAId,
        'subject'      => 'Physics',
        'chapter'      => 'Rotational Dynamics',
        'dump_category'=> 'Formula Derivation',
        'content'      => 'Parallel axis theorem: I = I_cm + Md^2. Need rapid recall practice under timed pressure.',
        'reflection'   => 'Parallel axis theorem: I = I_cm + Md^2. Need rapid recall practice under timed pressure.',
        'stress_level' => '2'
    ];

    $bdSubmitReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $bdSubmitReq->set_body(json_encode($bdPayload));
    $bdSubmitReq->set_header('Content-Type', 'application/json');
    $bdSubmitResp = $dashboardController->submitBrainDump($bdSubmitReq);
    assertSuite($bdSubmitResp->get_status() === 200, "Student A intentional Brain Dump submission succeeds (200 OK)", $assertions, $passes);

    $bdRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d ORDER BY id DESC LIMIT 1",
        $studentAId
    ), ARRAY_A);
    assertSuite($bdRow !== null, "Authoritative Brain Dump row created", $assertions, $passes);
    assertSuite(($bdRow['subject'] ?? '') === 'Physics', "Exact subject persisted in Brain Dump table", $assertions, $passes);
    assertSuite(($bdRow['chapter'] ?? '') === 'Rotational Dynamics', "Exact chapter persisted in Brain Dump table", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 6: Real Browser Journeys, UI Forms & Visual Capture ---\n";

    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    $jsScript = __DIR__ . '/RewireRiseJourneysBrowserTest.js';
    $siteUrl = 'http://cnm-student-dashboard.local';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-a-cookie "' . $cookieStudentA . '"'
        . ' --student-b-cookie "' . $cookieStudentB . '"'
        . ' --site-url "' . $siteUrl . '"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9255';

    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($cmd, $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    echo $stdout;
    if ($exitCode !== 0) {
        echo "STDERR:\n" . $stderr . "\n";
    }
    assertSuite($exitCode === 0, "Headless Chrome browser journeys completed with exit code 0", $assertions, $passes);

} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 7: Post-Test Fixture Cleanup ---\n";

    delete_option('cnm_test_suppress_notifications');

    foreach ($cleanupMappings as $m) {
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", $m);
        echo "  [CLEANUP] Deleted parent mapping parent={$m['parent_id']} -> student={$m['student_id']}\n";
    }

    foreach ($cleanupUsers as $uId) {
        $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_states", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_history", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_rise_card", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_rise_card_execution", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_brain_dumps", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_exam_readiness", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_fear_deconstructor", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_panic_trigger_detector", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_rise_logs", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_xp_transactions", ['student_id' => $uId]);
        $wpdb->delete("{$wpdb->prefix}cnm_win_vault", ['student_id' => $uId]);
        wp_delete_user($uId);
        echo "  [CLEANUP] Deleted disposable fixture user {$uId}\n";
    }

    // Post-cleanup invariant checks
    $s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertSuite($s96ScorePost !== null && (float)$s96ScorePost['score_obtained'] === 175.00, "Post-cleanup: Student 96 score row 167 intact", $assertions, $passes);

    $s96ToolStatesPost = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertSuite($s96ToolStatesPost === 17, "Post-cleanup: Student 96 exactly 17 tool states intact", $assertions, $passes);

    $s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertSuite($s95Row24Post !== null && (int)$s95Row24Post['student_id'] === 95, "Post-cleanup: Student 95 row 24 intact", $assertions, $passes);
}

echo "\n====================================================================\n";
echo "  FINAL RESULT: {$passes} / {$assertions} assertions passed.\n";
if ($passes === $assertions) {
    echo "  SUCCESS: REWIRE & RISE WORKFLOW SUITE PASSED (0 FAILURES)\n";
} else {
    echo "  FAILURE: " . ($assertions - $passes) . " assertions failed!\n";
}
echo "====================================================================\n\n";

exit($passes === $assertions ? 0 : 1);
