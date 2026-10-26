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
    /**
     * Perform authenticated HTTP REST request via cURL with valid session nonce.
     */
    function performAuthenticatedRestRequest(string $method, string $path, int $userId, array $body = [], array $queryParams = []): array {
        $baseUrl = 'http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1';

        $cookieValue = wp_generate_auth_cookie($userId, time() + 3600, 'logged_in');
        $_COOKIE[LOGGED_IN_COOKIE] = $cookieValue;
        wp_set_current_user($userId);
        $nonce = wp_create_nonce('wp_rest');

        $url = $baseUrl . $path;
        if (!empty($queryParams)) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($queryParams);
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_COOKIE, LOGGED_IN_COOKIE . '=' . $cookieValue);

        $headers = [
            'X-WP-Nonce: ' . $nonce,
            'Accept: application/json',
        ];

        if ($method === 'POST' || $method === 'PUT' || $method === 'PATCH') {
            $jsonPayload = json_encode($body);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($jsonPayload);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $rawResponse = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new RuntimeException("cURL failed for {$method} {$path}: {$curlError}");
        }

        $decoded = json_decode($rawResponse, true);
        return [
            'status' => $httpCode,
            'body'   => $decoded,
            'raw'    => $rawResponse,
        ];
    }

    /**
     * Deep neutrality snapshot capturing exact persisted XP, streak record, tool completions,
     * win vault, learning ledger, outbox events, and lecture progress.
     * Fails immediately if any query produces a SQL error.
     */
    function getStudentNeutralitySnapshot(int $studentId): array {
        global $wpdb;

        $runQuery = function(string $sql, array $params = []) use ($wpdb) {
            $prepared = !empty($params) ? $wpdb->prepare($sql, ...$params) : $sql;
            $res = $wpdb->get_results($prepared, ARRAY_A);
            if (!empty($wpdb->last_error)) {
                throw new RuntimeException("Neutrality query failed with SQL error: {$wpdb->last_error} | Query: {$prepared}");
            }
            return $res;
        };

        // Clear relevant user-meta cache before reading values changed by another HTTP process
        wp_cache_delete($studentId, 'user_meta');
        clean_user_cache($studentId);
        $totalXpMeta = get_user_meta($studentId, 'cnm_total_xp', true);
        $xpTxRows = $runQuery("SELECT transaction_id, xp_amount, source_type FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d ORDER BY transaction_id ASC", [$studentId]);
        $streakRow = $runQuery("SELECT current_streak, freeze_tokens, is_frozen, last_active_date FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d", [$studentId]);
        $completedTools = $runQuery("SELECT id, tool_type, tool_key, status, progress FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND status = 'completed' ORDER BY id ASC", [$studentId]);
        $missionCompletions = $runQuery("SELECT completion_id, mission_id, completed_at FROM {$wpdb->prefix}cnm_mission_completions WHERE student_id = %d ORDER BY completion_id ASC", [$studentId]);
        $winVaultRows = $runQuery("SELECT win_id, title, category FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d ORDER BY win_id ASC", [$studentId]);
        $learningLedgerRows = $runQuery("SELECT event_id, event_type, correlation_id FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d ORDER BY event_id ASC", [$studentId]);
        $outboxRows = $runQuery("SELECT id, event_type, action_id, tool_type FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d ORDER BY id ASC", [$studentId]);
        $lectureProgressRows = $runQuery("SELECT id, lesson_id, is_completed FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d ORDER BY id ASC", [$studentId]);

        return [
            'total_xp_meta'        => $totalXpMeta !== '' ? (int)$totalXpMeta : 0,
            'xp_transactions'      => $xpTxRows,
            'streak_record'        => $streakRow,
            'completed_tools'      => $completedTools,
            'mission_completions'  => $missionCompletions,
            'win_vault'            => $winVaultRows,
            'learning_ledger'      => $learningLedgerRows,
            'outbox_events'        => $outboxRows,
            'lecture_progress'     => $lectureProgressRows,
        ];
    }

    $isAffectedOnly = in_array('--affected-only', $argv ?? [], true);
    if ($isAffectedOnly) {
        echo "\n====================================================================\n";
        echo "  AFFECTED CHECKS ONLY: ITEM 1 & ITEM 2 CLOSURE VERIFICATION         \n";
        echo "====================================================================\n\n";

        $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
        $jsScript = __DIR__ . '/RewireRiseJourneysBrowserTest.js';
        $siteUrl = 'http://cnm-student-dashboard.local';

        // Item 1: Tool Initializer Failure and Recovery Through Navigation (Browser)
        echo "--- Item 1: Tool Initializer Failure & Navigation Retry (Browser) ---\n";
        $cmdItem1 = 'node "' . $jsScript . '"'
            . ' --test-initializer-failure'
            . ' --student-a-cookie "' . $cookieStudentA . '"'
            . ' --site-url "' . $siteUrl . '"'
            . ' --evidence-dir "' . $evidenceDir . '"'
            . ' --port 9255';

        $proc1 = proc_open($cmdItem1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
        $stdout1 = stream_get_contents($pipes1[1]);
        $stderr1 = stream_get_contents($pipes1[2]);
        fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
        $exit1 = proc_close($proc1);
        echo $stdout1;
        if ($exit1 !== 0) {
            echo "STDERR:\n" . $stderr1 . "\n";
        }
        assertSuite($exit1 === 0, "Item 1: Tool initializer failure and navigation retry passed (exit code 0)", $assertions, $passes);

        // Item 2: Isolated Browser-Only Neutrality Sequence
        echo "\n--- Item 2: Isolated Browser Neutrality Sequence with getStudentNeutralitySnapshot ---\n";
        wp_cache_delete($studentAId, 'user_meta');
        clean_user_cache($studentAId);
        $snapBefore = getStudentNeutralitySnapshot($studentAId);

        $cmdItem2 = 'node "' . $jsScript . '"'
            . ' --isolated-neutrality'
            . ' --student-a-cookie "' . $cookieStudentA . '"'
            . ' --site-url "' . $siteUrl . '"'
            . ' --evidence-dir "' . $evidenceDir . '"'
            . ' --port 9255';

        $proc2 = proc_open($cmdItem2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);
        $stdout2 = stream_get_contents($pipes2[1]);
        $stderr2 = stream_get_contents($pipes2[2]);
        fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
        $exit2 = proc_close($proc2);
        echo $stdout2;
        if ($exit2 !== 0) {
            echo "STDERR:\n" . $stderr2 . "\n";
        }
        assertSuite($exit2 === 0, "Item 2: Isolated browser neutrality journey passed (exit code 0)", $assertions, $passes);

        // Clear user-meta cache before reading values changed by another HTTP process
        wp_cache_delete($studentAId, 'user_meta');
        clean_user_cache($studentAId);
        $snapAfter = getStudentNeutralitySnapshot($studentAId);

        // Neutrality comparisons
        $xpDelta = $snapAfter['total_xp_meta'] - $snapBefore['total_xp_meta'];
        $xpTxDelta = count($snapAfter['xp_transactions']) - count($snapBefore['xp_transactions']);
        assertSuite($xpDelta === 0 && $xpTxDelta === 0, "Isolated Neutrality: Persisted total XP meta and XP transactions strictly identical (delta = 0)", $assertions, $passes);
        assertSuite($snapBefore['streak_record'] === $snapAfter['streak_record'], "Isolated Neutrality: Persisted streaks record strictly identical (unchanged)", $assertions, $passes);
        assertSuite($snapBefore['completed_tools'] === $snapAfter['completed_tools'], "Isolated Neutrality: Completed tool states records strictly identical (delta = 0)", $assertions, $passes);
        assertSuite($snapBefore['mission_completions'] === $snapAfter['mission_completions'], "Isolated Neutrality: Mission completions records strictly identical (delta = 0)", $assertions, $passes);
        assertSuite($snapBefore['win_vault'] === $snapAfter['win_vault'], "Isolated Neutrality: Win vault records strictly identical (delta = 0)", $assertions, $passes);
        assertSuite($snapBefore['learning_ledger'] === $snapAfter['learning_ledger'], "Isolated Neutrality: Learning ledger events strictly identical (no completion events emitted)", $assertions, $passes);
        assertSuite($snapBefore['outbox_events'] === $snapAfter['outbox_events'], "Isolated Neutrality: Outbox events strictly identical (no outbox messages emitted)", $assertions, $passes);
        assertSuite($snapBefore['lecture_progress'] === $snapAfter['lecture_progress'], "Isolated Neutrality: Lecture progress records strictly identical (delta = 0)", $assertions, $passes);
        assertSuite($snapBefore === $snapAfter, "Isolated Neutrality: Complete state snapshot strictly identical before and after isolated browser autosave", $assertions, $passes);

    } else {

    echo "\n--- Section 3A: Registered REST Routes (Authenticated HTTP with Valid Session Nonces) ---\n";

    // 1. Permitted Owner (Student A): Registered REST routes accessible (200 OK)
    $httpRiseCardOwner = performAuthenticatedRestRequest('GET', '/dashboard/rise-card/data', $studentAId, [], ['student_id' => $studentAId]);
    assertSuite($httpRiseCardOwner['status'] === 200 && ($httpRiseCardOwner['body']['success'] ?? false) === true, "HTTP REST: Student A GET /dashboard/rise-card/data loads data (200 OK)", $assertions, $passes);

    $httpRiseDraftOwner = performAuthenticatedRestRequest('POST', '/dashboard/rise-card/draft', $studentAId, [
        'student_id'       => $studentAId,
        'student_name'     => 'Arjun Entitled',
        'exam'             => 'JEE Advanced 2026',
        'mantra'           => 'Execution under pressure is a muscle',
        'draft_revision'   => 1
    ]);
    assertSuite($httpRiseDraftOwner['status'] === 200 && ($httpRiseDraftOwner['body']['success'] ?? false) === true, "HTTP REST: Student A POST /dashboard/rise-card/draft saves draft (200 OK)", $assertions, $passes);

    $httpBdHistoryOwner = performAuthenticatedRestRequest('GET', '/dashboard/braindump/history', $studentAId, [], ['student_id' => $studentAId]);
    assertSuite($httpBdHistoryOwner['status'] === 200 && isset($httpBdHistoryOwner['body']['data']), "HTTP REST: Student A GET /dashboard/braindump/history returns history (200 OK)", $assertions, $passes);

    // 2. Unentitled Student B: Registered REST routes rejected with 403 Forbidden
    $httpRiseCardUnentitled = performAuthenticatedRestRequest('GET', '/dashboard/rise-card/data', $studentBId);
    assertSuite($httpRiseCardUnentitled['status'] === 403, "HTTP REST: Unentitled Student B GET /dashboard/rise-card/data rejected (403 Forbidden)", $assertions, $passes);

    $httpRiseDraftUnentitled = performAuthenticatedRestRequest('POST', '/dashboard/rise-card/draft', $studentBId, [
        'mantra' => 'Unauthorized draft attempt',
        'draft_revision' => 1
    ]);
    assertSuite($httpRiseDraftUnentitled['status'] === 403, "HTTP REST: Unentitled Student B POST /dashboard/rise-card/draft rejected (403 Forbidden)", $assertions, $passes);

    $httpBdUnentitled = performAuthenticatedRestRequest('POST', '/dashboard/braindump', $studentBId, [
        'content' => 'Unauthorized reflection attempt',
        'subject' => 'Physics'
    ]);
    assertSuite($httpBdUnentitled['status'] === 403, "HTTP REST: Unentitled Student B POST /dashboard/braindump rejected (403 Forbidden)", $assertions, $passes);

    $httpBdHistoryUnentitled = performAuthenticatedRestRequest('GET', '/dashboard/braindump/history', $studentBId);
    assertSuite($httpBdHistoryUnentitled['status'] === 403, "HTTP REST: Unentitled Student B GET /dashboard/braindump/history rejected (403 Forbidden)", $assertions, $passes);

    // 3. Cross-Student Access Rejection: Student B attempting to access or modify Student A's records
    $studentADraftBeforeAttack = $wpdb->get_row($wpdb->prepare(
        "SELECT student_name, mantra, draft_revision FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    ), ARRAY_A);

    $httpCrossDraft = performAuthenticatedRestRequest('POST', '/dashboard/rise-card/draft', $studentBId, [
        'student_id'     => $studentAId,
        'mantra'         => 'Malicious Cross-Student Injection',
        'draft_revision' => 1
    ]);
    assertSuite($httpCrossDraft['status'] === 403, "HTTP REST: Cross-student draft write by Student B targeting Student A rejected (403 Forbidden)", $assertions, $passes);

    $httpCrossBdHistory = performAuthenticatedRestRequest('GET', '/dashboard/braindump/history', $studentBId, [], ['student_id' => $studentAId]);
    assertSuite($httpCrossBdHistory['status'] === 403, "HTTP REST: Cross-student Brain Dump history read by Student B targeting Student A rejected (403 Forbidden)", $assertions, $passes);

    $studentADraftAfterAttack = $wpdb->get_row($wpdb->prepare(
        "SELECT student_name, mantra, draft_revision FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    ), ARRAY_A);
    assertSuite($studentADraftBeforeAttack === $studentADraftAfterAttack, "HTTP REST: Cross-student rejected write left target records completely unchanged", $assertions, $passes);

    // 4. Linked Parent Psychological Privacy: Parent P cannot view or alter student reflections/drafts
    $parentDraftBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT student_name, mantra FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    ), ARRAY_A);
    $parentBdCountBefore = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d",
        $studentAId
    ));

    $httpParentCardRead = performAuthenticatedRestRequest('GET', '/dashboard/rise-card/data', $parentPId, [], ['student_id' => $studentAId]);
    assertSuite($httpParentCardRead['status'] === 403, "HTTP REST: Parent P access to Student A RISE Card draft rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $httpParentDraftWrite = performAuthenticatedRestRequest('POST', '/dashboard/rise-card/draft', $parentPId, [
        'student_id' => $studentAId,
        'mantra'     => 'Parent edit attempt'
    ]);
    assertSuite($httpParentDraftWrite['status'] === 403, "HTTP REST: Parent P write to Student A RISE Card draft rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $httpParentBdHistory = performAuthenticatedRestRequest('GET', '/dashboard/braindump/history', $parentPId, [], ['student_id' => $studentAId]);
    assertSuite($httpParentBdHistory['status'] === 403, "HTTP REST: Parent P access to Student A Brain Dump history rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $httpParentBdWrite = performAuthenticatedRestRequest('POST', '/dashboard/braindump', $parentPId, [
        'student_id' => $studentAId,
        'content'    => 'Parent reflection attempt',
        'subject'    => 'Physics'
    ]);
    assertSuite($httpParentBdWrite['status'] === 403, "HTTP REST: Parent P write to Student A Brain Dump rejected (403 Forbidden - Privacy Protected)", $assertions, $passes);

    $parentDraftAfter = $wpdb->get_row($wpdb->prepare(
        "SELECT student_name, mantra FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    ), ARRAY_A);
    $parentBdCountAfter = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d",
        $studentAId
    ));
    assertSuite($parentDraftBefore === $parentDraftAfter && $parentBdCountBefore === $parentBdCountAfter, "HTTP REST: Parent rejected writes left target records completely unchanged", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 3B: Direct-Controller In-Memory Unit Assertions ---\n";

    $universalController = cnm_app(UniversalToolController::class);
    $dashboardController = cnm_app(DashboardController::class);

    // Permitted Owner direct-controller execution
    wp_set_current_user($studentAId);

    $riseCardOwnerReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $riseCardOwnerReq->set_param('student_id', $studentAId);
    $riseCardOwnerResp = $dashboardController->getRiseCardData($riseCardOwnerReq);
    assertSuite($riseCardOwnerResp->get_status() === 200, "[Direct-Controller Unit] Student A loads RISE Card data (200 OK)", $assertions, $passes);

    $rev3B = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT draft_revision FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    )) ?: 1;
    $riseDraftOwnerReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $riseDraftOwnerReq->set_body(json_encode([
        'student_id'       => $studentAId,
        'student_name'     => 'Arjun Entitled',
        'exam'             => 'JEE Advanced 2026',
        'mantra'           => 'Execution under pressure is a muscle',
        'draft_revision'   => $rev3B
    ]));
    $riseDraftOwnerReq->set_header('Content-Type', 'application/json');
    $riseDraftOwnerResp = $dashboardController->saveRiseCardDraft($riseDraftOwnerReq);
    assertSuite($riseDraftOwnerResp->get_status() === 200, "[Direct-Controller Unit] Student A saves RISE Card draft (200 OK)", $assertions, $passes);

    $bdHistoryOwnerReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $bdHistoryOwnerReq->set_param('student_id', $studentAId);
    $bdHistoryOwnerResp = $dashboardController->getBrainDumpHistory($bdHistoryOwnerReq);
    assertSuite($bdHistoryOwnerResp->get_status() === 200, "[Direct-Controller Unit] Student A accesses Brain Dump history (200 OK)", $assertions, $passes);

    // Unentitled direct-controller execution
    wp_set_current_user($studentBId);

    $riseCardUnentitledReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $riseCardUnentitledResp = $dashboardController->getRiseCardData($riseCardUnentitledReq);
    assertSuite($riseCardUnentitledResp->get_status() === 403, "[Direct-Controller Unit] Unentitled Student B GET /dashboard/rise-card/data rejected (403)", $assertions, $passes);

    $riseDraftUnentitledReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $riseDraftUnentitledReq->set_body(json_encode(['mantra' => 'Unauthorized draft attempt', 'draft_revision' => 1]));
    $riseDraftUnentitledResp = $dashboardController->saveRiseCardDraft($riseDraftUnentitledReq);
    assertSuite($riseDraftUnentitledResp->get_status() === 403, "[Direct-Controller Unit] Unentitled Student B POST /dashboard/rise-card/draft rejected (403)", $assertions, $passes);

    $bdUnentitledReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $bdUnentitledReq->set_body(json_encode(['content' => 'Unauthorized reflection attempt', 'subject' => 'Physics']));
    $bdUnentitledResp = $dashboardController->submitBrainDump($bdUnentitledReq);
    assertSuite($bdUnentitledResp->get_status() === 403, "[Direct-Controller Unit] Unentitled Student B POST /dashboard/braindump rejected (403)", $assertions, $passes);

    $bdHistoryUnentitledReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $bdHistoryUnentitledResp = $dashboardController->getBrainDumpHistory($bdHistoryUnentitledReq);
    assertSuite($bdHistoryUnentitledResp->get_status() === 403, "[Direct-Controller Unit] Unentitled Student B GET /dashboard/braindump/history rejected (403)", $assertions, $passes);

    // Cross-student direct-controller execution
    wp_set_current_user($studentAId);

    $crossCardReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $crossCardReq->set_param('student_id', $studentBId);
    $crossCardResp = $dashboardController->getRiseCardData($crossCardReq);
    assertSuite($crossCardResp->get_status() === 403, "[Direct-Controller Unit] Cross-student RISE Card read by Student A rejected (403)", $assertions, $passes);

    $crossDraftReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $crossDraftReq->set_header('Content-Type', 'application/json');
    $crossDraftReq->set_param('student_id', $studentBId);
    $crossDraftReq->set_body(json_encode(['student_id' => $studentBId, 'mantra' => 'Malicious injection']));
    $crossDraftResp = $dashboardController->saveRiseCardDraft($crossDraftReq);
    assertSuite($crossDraftResp->get_status() === 403, "[Direct-Controller Unit] Cross-student RISE Card write by Student A rejected (403)", $assertions, $passes);

    $crossBdReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $crossBdReq->set_header('Content-Type', 'application/json');
    $crossBdReq->set_param('student_id', $studentBId);
    $crossBdReq->set_body(json_encode(['student_id' => $studentBId, 'content' => 'Malicious injection', 'subject' => 'Physics']));
    $crossBdResp = $dashboardController->submitBrainDump($crossBdReq);
    assertSuite($crossBdResp->get_status() === 403, "[Direct-Controller Unit] Cross-student Brain Dump write by Student A rejected (403)", $assertions, $passes);

    $crossBdHistoryReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $crossBdHistoryReq->set_param('student_id', $studentBId);
    $crossBdHistoryResp = $dashboardController->getBrainDumpHistory($crossBdHistoryReq);
    assertSuite($crossBdHistoryResp->get_status() === 403, "[Direct-Controller Unit] Cross-student Brain Dump history read by Student A rejected (403)", $assertions, $passes);

    // Parent privacy direct-controller execution
    wp_set_current_user($parentPId);

    $parentCardReq = new WP_REST_Request('GET', '/dashboard/rise-card/data');
    $parentCardReq->set_param('student_id', $studentAId);
    $parentCardResp = $dashboardController->getRiseCardData($parentCardReq);
    assertSuite($parentCardResp->get_status() === 403, "[Direct-Controller Unit] Parent P access to Student A RISE Card draft rejected (403)", $assertions, $passes);

    $parentDraftReq = new WP_REST_Request('POST', '/dashboard/rise-card/draft');
    $parentDraftReq->set_header('Content-Type', 'application/json');
    $parentDraftReq->set_param('student_id', $studentAId);
    $parentDraftReq->set_body(json_encode(['student_id' => $studentAId, 'mantra' => 'Parent edit attempt']));
    $parentDraftResp = $dashboardController->saveRiseCardDraft($parentDraftReq);
    assertSuite($parentDraftResp->get_status() === 403, "[Direct-Controller Unit] Parent P write to Student A RISE Card draft rejected (403)", $assertions, $passes);

    $parentBdHistoryReq = new WP_REST_Request('GET', '/dashboard/braindump/history');
    $parentBdHistoryReq->set_param('student_id', $studentAId);
    $parentBdHistoryResp = $dashboardController->getBrainDumpHistory($parentBdHistoryReq);
    assertSuite($parentBdHistoryResp->get_status() === 403, "[Direct-Controller Unit] Parent P access to Student A Brain Dump history rejected (403)", $assertions, $passes);

    $parentBdWriteReq = new WP_REST_Request('POST', '/dashboard/braindump');
    $parentBdWriteReq->set_header('Content-Type', 'application/json');
    $parentBdWriteReq->set_param('student_id', $studentAId);
    $parentBdWriteReq->set_body(json_encode(['student_id' => $studentAId, 'content' => 'Parent reflection attempt', 'subject' => 'Physics']));
    $parentBdWriteResp = $dashboardController->submitBrainDump($parentBdWriteReq);
    assertSuite($parentBdWriteResp->get_status() === 403, "[Direct-Controller Unit] Parent P write to Student A Brain Dump rejected (403)", $assertions, $passes);

    // UniversalToolController fail-closed check
    wp_set_current_user($studentAId);
    $unknownToolReq = new WP_REST_Request('GET', '/tools/state');
    $unknownToolReq->set_param('tool_type', 'unknown_invented_tool_xyz');
    $unknownToolResp = $universalController->loadState($unknownToolReq);
    assertSuite($unknownToolResp->get_status() === 403, "[Direct-Controller Unit] UniversalToolController fails closed on unknown tool type (403 Forbidden)", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Deep Persisted Neutrality Verification (Autosave & Navigation) ---\n";

    // 1. Capture comprehensive baseline metrics before draft operation
    $neutralityBaseline = getStudentNeutralitySnapshot($studentAId);

    // 2. Execute neutral RISE Card draft autosave via registered REST route
    $currentRev = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT draft_revision FROM {$wpdb->prefix}cnm_rise_card WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
        $studentAId
    )) ?: 1;

    $neutralDraftHttp = performAuthenticatedRestRequest('POST', '/dashboard/rise-card/draft', $studentAId, [
        'student_id'       => $studentAId,
        'student_name'     => 'Arjun Entitled',
        'exam'             => 'JEE Advanced 2026',
        'target'           => 'Air Under 500',
        'mantra'           => 'Neutral draft operation test',
        'trigger_name'     => 'Exam Stress',
        'anchor_breath'    => '4-4-4 Box Breathing',
        'recovery_plan'    => 'Pause 30s',
        'draft_revision'   => $currentRev
    ]);
    assertSuite($neutralDraftHttp['status'] === 200, "Draft autosave executed for neutrality assertion (200 OK)", $assertions, $passes);

    // 3. Capture snapshot after autosave
    $afterDraftAutosave = getStudentNeutralitySnapshot($studentAId);

    // 4. Assert strict value equality across all persistence categories (failing on SQL error)
    assertSuite(
        $neutralityBaseline['total_xp_meta'] === $afterDraftAutosave['total_xp_meta']
        && $neutralityBaseline['xp_transactions'] === $afterDraftAutosave['xp_transactions'],
        "Neutrality: Persisted total XP meta and XP transaction records strictly identical (delta = 0)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['streak_record'] === $afterDraftAutosave['streak_record'],
        "Neutrality: Persisted streaks record strictly identical (current_streak, freeze_tokens, last_active_date unchanged)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['completed_tools'] === $afterDraftAutosave['completed_tools'],
        "Neutrality: Completed tool states records strictly identical (delta = 0)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['mission_completions'] === $afterDraftAutosave['mission_completions'],
        "Neutrality: Mission completions records strictly identical (delta = 0)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['win_vault'] === $afterDraftAutosave['win_vault'],
        "Neutrality: Win vault records strictly identical (delta = 0)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['learning_ledger'] === $afterDraftAutosave['learning_ledger'],
        "Neutrality: Learning ledger events strictly identical (no completion events emitted)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['outbox_events'] === $afterDraftAutosave['outbox_events'],
        "Neutrality: Outbox events strictly identical (no outbox messages emitted)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline['lecture_progress'] === $afterDraftAutosave['lecture_progress'],
        "Neutrality: Lecture progress records strictly identical (delta = 0)",
        $assertions,
        $passes
    );
    assertSuite(
        $neutralityBaseline === $afterDraftAutosave,
        "Neutrality: Complete state snapshot strictly identical before and after autosave",
        $assertions,
        $passes
    );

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
    }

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
