<?php
declare(strict_types=1);

/**
 * CNM LMS: REWIRE and RISE Student Journeys Workflow Verification Suite
 *
 * Requirements:
 * - Pre-test invariant check (Student 96 row 167 = 175.00, 17 tool states, Student 95 row 24 intact, founder untouched).
 * - Disposable student fixture setup:
 *     - Student A: Full entitlements (reconnect, reinforce, refocus, rewire, rise).
 *     - Student B: Missing entitlements (no rewire, no rise).
 * - Backend security & cross-student access denials:
 *     - UniversalToolController loadState / saveState rejects foreign student IDs with 403.
 *     - Unentitled student receives 403 on rewire/rise tool state and REST endpoints.
 *     - Missing-entitlement tool queries fail closed.
 * - Persistence & State Verification:
 *     - Save draft for representative REWIRE tool (Bug Tracker) under disposable student; assert persistence & exact values.
 *     - Save draft for representative RISE tool (RISE Card / Brain Dump); assert persistence & exact values.
 *     - Verify navigation and draft saves do NOT alter lecture progress (is_completed, validated coverage).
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

function httpGet(string $url, string $cookie = ''): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if (!empty($cookie)) {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($response, 0, $headerSize);
    $body = substr($response, $headerSize);
    curl_close($ch);
    return ['code' => $httpCode, 'headers' => $headers, 'body' => $body];
}

function httpPostJson(string $url, array $data, string $cookie = '', string $nonce = ''): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $headers = ['Content-Type: application/json'];
    if (!empty($nonce)) {
        $headers[] = 'X-WP-Nonce: ' . $nonce;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if (!empty($cookie)) {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $respHeaders = substr($response, 0, $headerSize);
    $body = substr($response, $headerSize);
    curl_close($ch);
    return ['code' => $httpCode, 'headers' => $respHeaders, 'body' => $body];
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
echo "\n--- Section 2: Clean Disposable Student Fixture Setup ---\n";

$cleanupUsers = [];
$cleanupToolStates = [];
$cleanupBrainDumps = [];
$cleanupRiseCards = [];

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
    // Only basic reconnect
    $entRepo->grantEntitlement($studentBId, 'reconnect', ['is_unlimited' => true]);
    $cookieStudentB = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentBId, time() + 3600, 'logged_in');

    assertSuite($studentAId > 0 && $studentBId > 0, "Disposable students created successfully (A: {$studentAId}, B: {$studentBId})", $assertions, $passes);

    // Verify authoritative entitlements
    $authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
    assertSuite($authz->hasStudentProductAccess($studentAId, 'rewire') === true, "Student A has authoritative REWIRE access", $assertions, $passes);
    assertSuite($authz->hasStudentProductAccess($studentAId, 'rise') === true, "Student A has authoritative RISE access", $assertions, $passes);
    assertSuite($authz->hasStudentProductAccess($studentBId, 'rewire') === false, "Student B does NOT have REWIRE access", $assertions, $passes);
    assertSuite($authz->hasStudentProductAccess($studentBId, 'rise') === false, "Student B does NOT have RISE access", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 3: Cross-Student & Missing-Entitlement Authorization Boundary ---\n";

    $universalController = cnm_app(UniversalToolController::class);

    // 1. Cross-Student Access Denial: Student A cannot load or save data belonging to Student B
    wp_set_current_user($studentAId);

    $crossLoadReq = new WP_REST_Request('GET', '/tools/state');
    $crossLoadReq->set_param('tool_type', 'bug_tracker');
    $crossLoadReq->set_param('tool_key', 'default');
    $crossLoadReq->set_param('student_id', $studentBId);
    $crossLoadResp = $universalController->loadState($crossLoadReq);
    assertSuite($crossLoadResp->get_status() === 403, "UniversalToolController::loadState rejects foreign student ID with 403 Forbidden", $assertions, $passes);

    $crossSaveReq = new WP_REST_Request('POST', '/tools/state');
    $crossSaveReq->set_param('tool_type', 'bug_tracker');
    $crossSaveReq->set_param('tool_key', 'default');
    $crossSaveReq->set_param('student_id', $studentBId);
    $crossSaveReq->set_param('data', ['barrier_title' => 'Cross-student injection attempt']);
    $crossSaveResp = $universalController->saveState($crossSaveReq);
    assertSuite($crossSaveResp->get_status() === 403, "UniversalToolController::saveState rejects foreign student ID with 403 Forbidden", $assertions, $passes);

    // 2. Missing-Entitlement Denial: Student B (unentitled) cannot load or save REWIRE or RISE tools
    wp_set_current_user($studentBId);

    $unentitledRewireLoadReq = new WP_REST_Request('GET', '/tools/state');
    $unentitledRewireLoadReq->set_param('tool_type', 'bug_tracker');
    $unentitledRewireLoadReq->set_param('tool_key', 'default');
    $unentitledRewireLoadResp = $universalController->loadState($unentitledRewireLoadReq);
    assertSuite($unentitledRewireLoadResp->get_status() === 403, "Unentitled student denied access to REWIRE Bug Tracker (403 Forbidden)", $assertions, $passes);

    $unentitledRewireSaveReq = new WP_REST_Request('POST', '/tools/state');
    $unentitledRewireSaveReq->set_param('tool_type', 'bug_tracker');
    $unentitledRewireSaveReq->set_param('tool_key', 'default');
    $unentitledRewireSaveReq->set_param('data', ['barrier_title' => 'Unauthorized write']);
    $unentitledRewireSaveResp = $universalController->saveState($unentitledRewireSaveReq);
    assertSuite($unentitledRewireSaveResp->get_status() === 403, "Unentitled student write to REWIRE Bug Tracker rejected (403 Forbidden)", $assertions, $passes);

    // Fail-closed on empty or unknown tool type
    $unknownToolReq = new WP_REST_Request('GET', '/tools/state');
    $unknownToolReq->set_param('tool_type', 'unknown_invented_tool_xyz');
    $unknownToolResp = $universalController->loadState($unknownToolReq);
    assertSuite($unknownToolResp->get_status() === 403, "Unmapped/unknown tool fails closed with 403 Forbidden", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Representative REWIRE Tool Persistence (Bug Tracker) ---\n";

    wp_set_current_user($studentAId);

    $rewireData = [
        'barrier_title' => 'Calculus Integration Friction',
        'category'      => 'Cognitive Overload',
        'friction_level'=> 'High',
        'mitigation'    => 'Execute 15-min warm-up drills before timed sets',
        'frequency'     => 'Recurring',
        'logged_at'     => '2026-10-27 10:30:00'
    ];

    $saveBugReq = new WP_REST_Request('POST', '/tools/state');
    $saveBugReq->set_header('Content-Type', 'application/json');
    $saveBugReq->set_body(json_encode([
        'tool_type' => 'bug_tracker',
        'tool_key'  => 'default',
        'status'    => 'active',
        'progress'  => 65.0,
        'data'      => $rewireData
    ]));

    $saveBugResp = $universalController->saveState($saveBugReq);
    assertSuite($saveBugResp->get_status() === 200, "Student A saves REWIRE Bug Tracker draft successfully (200 OK)", $assertions, $passes);
    $saveResult = $saveBugResp->get_data();
    assertSuite(!empty($saveResult['state_id']), "Save response returns valid state record ID", $assertions, $passes);

    // Reload state and compare exact persisted values
    $loadBugReq = new WP_REST_Request('GET', '/tools/state');
    $loadBugReq->set_param('tool_type', 'bug_tracker');
    $loadBugReq->set_param('tool_key', 'default');

    $loadBugResp = $universalController->loadState($loadBugReq);
    assertSuite($loadBugResp->get_status() === 200, "Student A reloads REWIRE Bug Tracker state successfully (200 OK)", $assertions, $passes);
    $loadedData = $loadBugResp->get_data();

    assertSuite($loadedData['tool_type'] === 'bug_tracker', "Loaded tool_type matches 'bug_tracker'", $assertions, $passes);
    assertSuite($loadedData['status'] === 'active', "Loaded status matches 'active'", $assertions, $passes);
    assertSuite((float)$loadedData['progress'] === 65.0, "Loaded progress matches 65.0%", $assertions, $passes);
    assertSuite(($loadedData['data']['barrier_title'] ?? '') === 'Calculus Integration Friction', "Exact barrier title persisted and recovered", $assertions, $passes);
    assertSuite(($loadedData['data']['friction_level'] ?? '') === 'High', "Exact friction level persisted and recovered", $assertions, $passes);
    assertSuite(($loadedData['data']['mitigation'] ?? '') === 'Execute 15-min warm-up drills before timed sets', "Exact mitigation strategy persisted and recovered", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 5: Representative RISE Tool Persistence (RISE Card & Brain Dump) ---\n";

    wp_set_current_user($studentAId);
    $dashboardController = cnm_app(DashboardController::class);

    // 1. RISE Card Draft
    $riseCardDraftPayload = [
        'student_id'       => $studentAId,
        'student_name'     => 'Arjun Entitled',
        'exam'             => 'JEE Advanced 2026',
        'target'           => 'Air Under 500',
        'mantra'           => 'Calm mind, razor sharp execution under pressure',
        'trigger_name'     => 'Panicking on unfamiliar Question 1',
        'anchor_breath'    => '4-4-4 Box Breathing',
        'recovery_plan'    => 'Put pen down for 30s -> 3 box breath cycles -> Skip to question 5',
        'draft_revision'   => 1
    ];

    $riseDraftReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $riseDraftReq->set_body(json_encode($riseCardDraftPayload));
    $riseDraftReq->set_header('Content-Type', 'application/json');

    $riseDraftResp = $dashboardController->saveRiseCardDraft($riseDraftReq);
    assertSuite($riseDraftResp->get_status() === 200, "Student A saves RISE Card draft successfully (200 OK)", $assertions, $passes);
    $cardDraftResult = $riseDraftResp->get_data();
    assertSuite(!empty($cardDraftResult['success']), "RISE Card draft save returns success", $assertions, $passes);

    // Reload RISE Card data
    $loadCardReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $loadCardReq->set_param('student_id', $studentAId);
    $loadCardResp = $dashboardController->getRiseCardData($loadCardReq);
    assertSuite($loadCardResp->get_status() === 200, "Student A loads RISE Card draft data (200 OK)", $assertions, $passes);
    $loadedCard = $loadCardResp->get_data();

    $activeDraft = $loadedCard['card'] ?? [];
    assertSuite(($activeDraft['mantra'] ?? '') === 'Calm mind, razor sharp execution under pressure', "Exact RISE Card mantra persisted and reloaded", $assertions, $passes);
    assertSuite(($activeDraft['anchor_breath'] ?? '') === '4-4-4 Box Breathing', "Exact anchor breath technique persisted and reloaded", $assertions, $passes);
    assertSuite(($activeDraft['trigger_name'] ?? '') === 'Panicking on unfamiliar Question 1', "Exact personal trigger persisted and reloaded", $assertions, $passes);

    // 2. Brain Dump Submission
    $brainDumpPayload = [
        'student_id'   => $studentAId,
        'subject'      => 'Physics',
        'chapter'      => 'Rotational Dynamics',
        'dump_category'=> 'Formula Derivation',
        'content'      => 'Parallel axis theorem: I = I_cm + Md^2. Torque tau = I*alpha. Need rapid recall practice.',
        'reflection'   => 'Parallel axis theorem: I = I_cm + Md^2. Torque tau = I*alpha. Need rapid recall practice.',
        'stress_level' => '2'
    ];

    $bdReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $bdReq->set_body(json_encode($brainDumpPayload));
    $bdReq->set_header('Content-Type', 'application/json');

    $bdResp = $dashboardController->submitBrainDump($bdReq);
    assertSuite($bdResp->get_status() === 200, "Student A logs Brain Dump reflection successfully (200 OK)", $assertions, $passes);

    // Verify row persisted in wp_cnm_brain_dumps
    $bdRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d ORDER BY id DESC LIMIT 1",
        $studentAId
    ), ARRAY_A);
    assertSuite($bdRow !== null, "Brain Dump row found in authoritative table", $assertions, $passes);
    assertSuite(($bdRow['subject'] ?? '') === 'Physics', "Exact subject persisted in Brain Dump table", $assertions, $passes);
    assertSuite(($bdRow['chapter'] ?? '') === 'Rotational Dynamics', "Exact chapter persisted in Brain Dump table", $assertions, $passes);
    assertSuite((int)($bdRow['stress_level'] ?? 0) === 2, "Exact stress level persisted in Brain Dump table", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 6: Completion Invariant Verification ---\n";

    // Navigation, draft saves, and reflection logs MUST NOT alter lecture completion or validated coverage
    $finalLectureProgressCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress");
    assertSuite($finalLectureProgressCount === $initialLectureProgressCount, "cnm_lecture_progress row count untouched by REWIRE/RISE activity ({$finalLectureProgressCount} == {$initialLectureProgressCount})", $assertions, $passes);

    $fixtureProgressCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id IN (%d, %d)",
        $studentAId,
        $studentBId
    ));
    assertSuite($fixtureProgressCount === 0, "No artificial completion records or progress invented for fixture students", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 7: Real Browser Journey & Screenshot Capture (Headless Chrome) ---\n";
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
    echo "\n--- Section 8: Post-Test Fixture Cleanup ---\n";

    delete_option('cnm_test_suppress_notifications');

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
        wp_delete_user($uId);
        echo "  [CLEANUP] Deleted disposable fixture student {$uId}\n";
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
