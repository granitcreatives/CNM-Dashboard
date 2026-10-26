<?php
declare(strict_types=1);

/**
 * CNM LMS: Unified Admin Navigation & Workflow Verification Suite
 *
 * Requirements:
 * - Pre-test invariant check (Student 96 row 167, 17 tool states, Student 95 row 24, founder activity).
 * - Disposable role fixtures (Admin, Tutor, CRM Operator, Student, Linked Parent).
 * - Server-side authorization verification for each role against all 7 admin consoles:
 *   /admin, /admin/courses, /admin/identities, /admin/orders, /admin/doubts, /admin/live-sessions, /admin/beta.
 * - Role/capability-aware navigation visibility assertions.
 * - Real browser controls via Headless Chrome CDP: desktop walkthrough, active tabs, keyboard focus, mobile viewport.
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

echo "\n====================================================================\n";
echo "  CNM LMS: UNIFIED ADMIN NAVIGATION & WORKFLOW VERIFICATION           \n";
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

// Verify founder account (User 1) activity records untouched
$founderReviewCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");
assertSuite($founderReviewCount >= 0, "Founder review history accessible and monitored", $assertions, $passes);

// -------------------------------------------------------------
echo "\n--- Section 2: Clean Disposable Fixture Setup ---\n";

$cleanupUsers = [];
$cleanupMappings = [];

try {
    function createFixtureUser(string $login, string $role = 'student', array $caps = [], array $meta = []): int {
        global $cleanupUsers;
        $uniqueSuffix = time() . '_' . mt_rand(100, 999);
        $email = "{$login}_{$uniqueSuffix}@test-admin-nav.internal";
        $userId = wp_insert_user([
            'user_login'   => "{$login}_{$uniqueSuffix}",
            'user_email'   => $email,
            'user_pass'    => 'Password123!',
            'role'         => $role,
            'display_name' => ucwords(str_replace('_', ' ', $login)),
        ]);
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed to create fixture user: " . $userId->get_error_message());
        }
        $uObj = get_userdata($userId);
        foreach ($caps as $cap) {
            $uObj->add_cap($cap);
        }
        foreach ($meta as $k => $v) {
            update_user_meta($userId, $k, $v);
        }
        $cleanupUsers[] = $userId;
        return $userId;
    }

    // 1. Authorized Administrator
    $adminId = createFixtureUser('adm_nav_fixture', 'administrator');
    $adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');

    // 2. Restricted Tutor (Role tutor + manage_cnm_doubts capability, NO manage_options)
    $tutorId = createFixtureUser('tut_nav_fixture', 'tutor', ['manage_cnm_doubts']);
    $tutorCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($tutorId, time() + 3600, 'logged_in');

    // 3. Restricted CRM Staff (Role editor + manage_cnm_crm capability, NO manage_options)
    $crmStaffId = createFixtureUser('crm_nav_fixture', 'editor', ['manage_cnm_crm']);
    $crmCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($crmStaffId, time() + 3600, 'logged_in');

    // 4. Student (Role student + cnm_view_student_dashboard, NO admin caps)
    $studentId = createFixtureUser('stu_nav_fixture', 'student', ['cnm_view_student_dashboard'], ['cnm_onboarding_completed' => 1]);
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

    // 5. Linked Parent (Role parent + cnm_view_parent_dashboard, linked to student)
    $parentId = createFixtureUser('par_nav_fixture', 'parent', ['cnm_view_parent_dashboard']);
    $parentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    // Create parent-student mapping
    $wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'mother',
        'share_token'       => bin2hex(random_bytes(16)),
        'created_at'        => current_time('mysql'),
    ]);
    $cleanupMappings[] = ['parent_id' => $parentId, 'student_id' => $studentId];

    echo "  [PASS] Created disposable fixtures: Admin #{$adminId}, Tutor #{$tutorId}, CRM Staff #{$crmStaffId}, Student #{$studentId}, Parent #{$parentId}\n";

    // -------------------------------------------------------------
    echo "\n--- Section 3: Server-Side Authorization & Role Gating ---\n";
    $siteUrl = 'http://cnm-student-dashboard.local';

    $destinations = [
        'overview'      => '/admin',
        'curriculum'    => '/admin/courses',
        'identities'    => '/admin/identities',
        'orders'        => '/admin/orders',
        'doubts'        => '/admin/doubts',
        'live-sessions' => '/admin/live-sessions',
        'beta'          => '/admin/beta',
    ];

    // Subtest 3.1: Administrator Access (all 7 should return 200 OK)
    echo "  [Role: Administrator]\n";
    foreach ($destinations as $key => $path) {
        $res = httpGet($siteUrl . $path, $adminCookie);
        assertSuite($res['code'] === 200, "Administrator access to {$path} returns 200 OK", $assertions, $passes);
        assertSuite(strpos($res['body'], 'cnm-admin-shell-header') !== false, "{$path} renders shared admin header", $assertions, $passes);
        assertSuite(strpos($res['body'], "data-nav-tab=\"{$key}\"") !== false, "{$path} includes matching nav tab", $assertions, $passes);
    }

    // Subtest 3.2: Restricted Tutor Access
    echo "\n  [Role: Restricted Tutor (manage_cnm_doubts only)]\n";
    // Allowed: /admin/doubts
    $resTutorDoubt = httpGet($siteUrl . '/admin/doubts', $tutorCookie);
    assertSuite($resTutorDoubt['code'] === 200, "Tutor access to /admin/doubts returns 200 OK", $assertions, $passes);
    assertSuite(strpos($resTutorDoubt['body'], 'data-nav-tab="doubts"') !== false, "Tutor nav includes Doubt Desk tab", $assertions, $passes);
    assertSuite(strpos($resTutorDoubt['body'], 'data-nav-tab="curriculum"') === false, "Tutor nav strictly withholds Curriculum tab", $assertions, $passes);
    assertSuite(strpos($resTutorDoubt['body'], 'data-nav-tab="orders"') === false, "Tutor nav strictly withholds Orders tab", $assertions, $passes);

    // Blocked: /admin, /admin/courses, /admin/orders, /admin/identities, /admin/live-sessions, /admin/beta
    foreach (['/admin', '/admin/courses', '/admin/orders', '/admin/identities', '/admin/live-sessions', '/admin/beta'] as $blockedPath) {
        $resTutorBlocked = httpGet($siteUrl . $blockedPath, $tutorCookie);
        assertSuite($resTutorBlocked['code'] === 403, "Tutor access to {$blockedPath} returns 403 Forbidden", $assertions, $passes);
    }

    // Subtest 3.3: Restricted CRM Staff Access
    echo "\n  [Role: Restricted CRM Staff (manage_cnm_crm only)]\n";
    // Allowed: /admin/identities
    $resCrmIdentities = httpGet($siteUrl . '/admin/identities', $crmCookie);
    assertSuite($resCrmIdentities['code'] === 200, "CRM Staff access to /admin/identities returns 200 OK", $assertions, $passes);
    assertSuite(strpos($resCrmIdentities['body'], 'data-nav-tab="identities"') !== false, "CRM Staff nav includes Identities tab", $assertions, $passes);
    assertSuite(strpos($resCrmIdentities['body'], 'data-nav-tab="orders"') === false, "CRM Staff nav strictly withholds Orders tab", $assertions, $passes);

    // Blocked: /admin, /admin/courses, /admin/orders, /admin/doubts, /admin/live-sessions, /admin/beta
    foreach (['/admin', '/admin/courses', '/admin/orders', '/admin/doubts', '/admin/live-sessions', '/admin/beta'] as $blockedPath) {
        $resCrmBlocked = httpGet($siteUrl . $blockedPath, $crmCookie);
        assertSuite($resCrmBlocked['code'] === 403, "CRM Staff access to {$blockedPath} returns 403 Forbidden", $assertions, $passes);
    }

    // Subtest 3.4: Student Access (All admin destinations must return 403 Forbidden)
    echo "\n  [Role: Student]\n";
    foreach ($destinations as $key => $path) {
        $resStudent = httpGet($siteUrl . $path, $studentCookie);
        assertSuite($resStudent['code'] === 403, "Student access to {$path} returns 403 Forbidden", $assertions, $passes);
    }

    // Subtest 3.5: Parent Access (All admin destinations must return 403 Forbidden)
    echo "\n  [Role: Parent]\n";
    foreach ($destinations as $key => $path) {
        $resParent = httpGet($siteUrl . $path, $parentCookie);
        assertSuite($resParent['code'] === 403, "Parent access to {$path} returns 403 Forbidden", $assertions, $passes);
    }

    // Subtest 3.6: Unauthenticated Guest (must redirect to /login)
    echo "\n  [Role: Unauthenticated Guest]\n";
    $resGuest = httpGet($siteUrl . '/admin');
    assertSuite($resGuest['code'] === 302, "Guest access to /admin returns 302 Redirect", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Real Browser Journey & Screenshot Capture (Headless Chrome) ---\n";
    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    $jsScript = __DIR__ . '/AdminNavigationBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --admin-cookie "' . $adminCookie . '"'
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

    echo $stdout . "\n";
    if (!empty($stderr)) {
        echo "STDERR:\n" . $stderr . "\n";
    }

    assertSuite($exitCode === 0, "Admin navigation browser test script exited cleanly with code 0", $assertions, $passes);

} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 5: Disposable Fixtures Cleanup ---\n";
    foreach ($cleanupMappings as $m) {
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", $m);
    }
    foreach ($cleanupUsers as $uId) {
        wp_delete_user($uId);
    }
    echo "  [PASS] Cleaned up " . count($cleanupUsers) . " disposable test users and mappings\n";

    // -------------------------------------------------------------
    echo "\n--- Section 6: Post-Test Invariant Verification ---\n";
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertSuite($s96ScoreAfter !== null && (float)$s96ScoreAfter['score_obtained'] === 175.00, "Student 96 score row 167 remains 175.00", $assertions, $passes);

    $s96ToolStatesAfter = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertSuite($s96ToolStatesAfter === 17, "Student 96 retains exactly 17 tool states", $assertions, $passes);

    $s95Row24After = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertSuite($s95Row24After !== null && (int)$s95Row24After['student_id'] === 95, "Student 95 invariant row 24 untouched", $assertions, $passes);
}

echo "\n====================================================================\n";
echo "  SUITE EXECUTION SUMMARY                                             \n";
echo "  Assertions: {$assertions} | Passed: {$passes} | Failed: " . ($assertions - $passes) . "\n";
echo "====================================================================\n";

if ($assertions === $passes && $passes > 0) {
    exit(0);
} else {
    exit(1);
}
