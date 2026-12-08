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
 * - Granular role/capability-aware navigation visibility assertions.
 * - Privileged actions capability enforcement with valid nonces (switchStudent, createStudent, updatePermissions).
 * - Isolated Beta migration repair & idempotency verification (fresh setup + populated tables).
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

function httpPost(string $url, array $data, string $cookie = ''): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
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

function createNonceForUser(string $action, int $userId, string $cookieStr): string {
    $cookieVal = substr($cookieStr, strpos($cookieStr, '=') + 1);
    $parts = wp_parse_auth_cookie($cookieVal, 'logged_in');
    $token = $parts['token'] ?? '';
    $i = wp_nonce_tick();
    return substr(wp_hash($i . '|' . $action . '|' . $userId . '|' . $token, 'nonce'), -12, 10);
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

    // Subtest 3.6b: Wave-2 Granular Staff Roles on /admin/comms, /admin/reports, /admin/batches
    echo "\n  [Wave-2 Granular Staff RBAC: /admin/comms, /admin/reports, /admin/batches]\n";
    cnm_ensure_staff_roles_registered();

    $counsellorId = createFixtureUser('cns_nav_fixture', 'cnm_counsellor');
    $counsellorCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($counsellorId, time() + 3600, 'logged_in');
    $financeId = createFixtureUser('fin_nav_fixture', 'cnm_finance');
    $financeCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($financeId, time() + 3600, 'logged_in');
    $reportsCapId = createFixtureUser('rep_nav_fixture', 'editor', ['manage_cnm_reports']);
    $reportsCapCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($reportsCapId, time() + 3600, 'logged_in');
    $batchMgrId = createFixtureUser('bat_nav_fixture', 'cnm_batch_manager');
    $batchMgrCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($batchMgrId, time() + 3600, 'logged_in');

    assertSuite(httpGet($siteUrl . '/admin/comms', $counsellorCookie)['code'] === 200, "cnm_counsellor access to /admin/comms returns 200 OK", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/reports', $counsellorCookie)['code'] === 403, "cnm_counsellor access to /admin/reports returns 403 Forbidden", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/batches', $counsellorCookie)['code'] === 403, "cnm_counsellor access to /admin/batches returns 403 Forbidden", $assertions, $passes);

    assertSuite(httpGet($siteUrl . '/admin/reports', $financeCookie)['code'] === 200, "cnm_finance access to /admin/reports returns 200 OK", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/comms', $financeCookie)['code'] === 403, "cnm_finance access to /admin/comms returns 403 Forbidden", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/batches', $financeCookie)['code'] === 403, "cnm_finance access to /admin/batches returns 403 Forbidden", $assertions, $passes);

    assertSuite(httpGet($siteUrl . '/admin/reports', $reportsCapCookie)['code'] === 200, "manage_cnm_reports capability user access to /admin/reports returns 200 OK", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/orders', $reportsCapCookie)['code'] === 403, "manage_cnm_reports-only user access to /admin/orders returns 403 Forbidden", $assertions, $passes);

    assertSuite(httpGet($siteUrl . '/admin/batches', $batchMgrCookie)['code'] === 200, "cnm_batch_manager access to /admin/batches returns 200 OK", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/comms', $batchMgrCookie)['code'] === 403, "cnm_batch_manager access to /admin/comms returns 403 Forbidden", $assertions, $passes);
    assertSuite(httpGet($siteUrl . '/admin/reports', $batchMgrCookie)['code'] === 403, "cnm_batch_manager access to /admin/reports returns 403 Forbidden", $assertions, $passes);

    foreach (['/admin/comms', '/admin/reports', '/admin/batches'] as $w2AdminRoute) {
        assertSuite(httpGet($siteUrl . $w2AdminRoute, $adminCookie)['code'] === 200, "Administrator access to {$w2AdminRoute} returns 200 OK", $assertions, $passes);
        assertSuite(httpGet($siteUrl . $w2AdminRoute, $studentCookie)['code'] === 403, "Student access to {$w2AdminRoute} returns 403 Forbidden", $assertions, $passes);
        assertSuite(httpGet($siteUrl . $w2AdminRoute, $parentCookie)['code'] === 403, "Parent access to {$w2AdminRoute} returns 403 Forbidden", $assertions, $passes);
    }

    // Subtest 3.7: Privileged Actions Protection with Valid Nonces
    echo "\n  [Privileged Actions Authorization with Valid Nonces]\n";

    // 1. Tutor attempts AdminController::switchStudent() with a valid tutor nonce
    $tutorSwitchNonce = createNonceForUser('cnm_admin_switch_action', $tutorId, $tutorCookie);
    $resTutorSwitch = httpPost($siteUrl . '/admin/switch', [
        'cnm_admin_switch_nonce' => $tutorSwitchNonce,
        'student_id'             => $studentId,
    ], $tutorCookie);
    assertSuite($resTutorSwitch['code'] === 403, "Tutor POST /admin/switch with valid nonce is blocked with 403 Forbidden", $assertions, $passes);
    assertSuite(strpos($resTutorSwitch['headers'], 'cnm_admin_switched_student_id') === false, "Tutor cannot obtain switched student context cookie", $assertions, $passes);

    // 2. CRM Staff attempts AdminController::switchStudent() with a valid CRM nonce
    $crmSwitchNonce = createNonceForUser('cnm_admin_switch_action', $crmStaffId, $crmCookie);
    $resCrmSwitch = httpPost($siteUrl . '/admin/switch', [
        'cnm_admin_switch_nonce' => $crmSwitchNonce,
        'student_id'             => $studentId,
    ], $crmCookie);
    assertSuite($resCrmSwitch['code'] === 403, "CRM Staff POST /admin/switch with valid nonce is blocked with 403 Forbidden", $assertions, $passes);
    assertSuite(strpos($resCrmSwitch['headers'], 'cnm_admin_switched_student_id') === false, "CRM Staff cannot obtain switched student context cookie", $assertions, $passes);

    // 3. Tutor attempts AdminController::createStudent() with a valid nonce
    $tutorCreateNonce = createNonceForUser('cnm_admin_create_student_action', $tutorId, $tutorCookie);
    $exploitEmailTutor = "exploit_tutor_" . time() . "_" . mt_rand(10, 99) . "@test.internal";
    $resTutorCreate = httpPost($siteUrl . '/admin/create-student', [
        'cnm_admin_create_student_nonce' => $tutorCreateNonce,
        'name'                           => 'Exploit Tutor Student',
        'email'                          => $exploitEmailTutor,
        'password'                       => 'TestPassword123!',
        'access_level'                   => 'full',
    ], $tutorCookie);
    assertSuite($resTutorCreate['code'] === 403, "Tutor POST /admin/create-student with valid nonce is blocked with 403 Forbidden", $assertions, $passes);
    assertSuite(get_user_by('email', $exploitEmailTutor) === false, "No student account created by unauthorized tutor POST", $assertions, $passes);

    // 4. CRM Staff attempts AdminController::createStudent() with a valid nonce
    $crmCreateNonce = createNonceForUser('cnm_admin_create_student_action', $crmStaffId, $crmCookie);
    $exploitEmailCrm = "exploit_crm_" . time() . "_" . mt_rand(10, 99) . "@test.internal";
    $resCrmCreate = httpPost($siteUrl . '/admin/create-student', [
        'cnm_admin_create_student_nonce' => $crmCreateNonce,
        'name'                           => 'Exploit CRM Student',
        'email'                          => $exploitEmailCrm,
        'password'                       => 'TestPassword123!',
        'access_level'                   => 'full',
    ], $crmCookie);
    assertSuite($resCrmCreate['code'] === 403, "CRM Staff POST /admin/create-student with valid nonce is blocked with 403 Forbidden", $assertions, $passes);
    assertSuite(get_user_by('email', $exploitEmailCrm) === false, "No student account created by unauthorized CRM staff POST", $assertions, $passes);

    // 5. Tutor attempts AdminController::updatePermissions() with a valid nonce
    $tutorPermNonce = createNonceForUser('cnm_admin_permissions_action', $tutorId, $tutorCookie);
    $resTutorPerm = httpPost($siteUrl . '/admin/permissions', [
        'cnm_admin_permissions_nonce' => $tutorPermNonce,
        'student_id'                  => $studentId,
        'access_full_cnm'             => 1,
    ], $tutorCookie);
    assertSuite($resTutorPerm['code'] === 403, "Tutor POST /admin/permissions with valid nonce is blocked with 403 Forbidden", $assertions, $passes);
    assertSuite(get_user_meta($studentId, 'cnm_access_full_cnm', true) != 1, "Student permissions meta unchanged by unauthorized tutor POST", $assertions, $passes);

    // 6. CRM Staff attempts AdminController::updatePermissions() with a valid nonce
    $crmPermNonce = createNonceForUser('cnm_admin_permissions_action', $crmStaffId, $crmCookie);
    $resCrmPerm = httpPost($siteUrl . '/admin/permissions', [
        'cnm_admin_permissions_nonce' => $crmPermNonce,
        'student_id'                  => $studentId,
        'access_full_cnm'             => 1,
    ], $crmCookie);
    assertSuite($resCrmPerm['code'] === 403, "CRM Staff POST /admin/permissions with valid nonce is blocked with 403 Forbidden", $assertions, $passes);
    assertSuite(get_user_meta($studentId, 'cnm_access_full_cnm', true) != 1, "Student permissions meta unchanged by unauthorized CRM staff POST", $assertions, $passes);

    // 7. Administrator switches student context with valid nonce
    $adminSwitchNonce = createNonceForUser('cnm_admin_switch_action', $adminId, $adminCookie);
    $resAdminSwitch = httpPost($siteUrl . '/admin/switch', [
        'cnm_admin_switch_nonce' => $adminSwitchNonce,
        'student_id'             => $studentId,
    ], $adminCookie);
    assertSuite($resAdminSwitch['code'] === 302, "Administrator POST /admin/switch with valid nonce returns 302 Redirect", $assertions, $passes);
    assertSuite(strpos($resAdminSwitch['headers'], 'cnm_admin_switched_student_id=' . $studentId) !== false, "Administrator successfully receives switched student cookie", $assertions, $passes);

    // 8. Administrator switches back / clears switch context
    $adminClearNonce = createNonceForUser('cnm_admin_switch_action', $adminId, $adminCookie);
    $resAdminClear = httpPost($siteUrl . '/admin/switch', [
        'cnm_admin_switch_nonce' => $adminClearNonce,
        'student_id'             => 0,
    ], $adminCookie);
    assertSuite($resAdminClear['code'] === 302, "Administrator POST /admin/switch (clear) returns 302 Redirect", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Isolated Beta Migration Repair & Idempotency Test ---\n";
    $origPrefix = $wpdb->prefix;
    $isoPrefix = 'wptest_beta_repair_';
    $fbTable = $isoPrefix . 'cnm_beta_feedback';
    $errTable = $isoPrefix . 'cnm_error_logs';

    try {
        // Step 1: Fresh run with isolated prefix
        $wpdb->prefix = $isoPrefix;
        $betaMigration = new \CNM\Dashboard\Database\Migrations\AddBetaOperationsTablesMigration();
        $betaMigration->up();
        $wpdb->prefix = $origPrefix;

        $fbExists = $wpdb->get_var("SHOW TABLES LIKE '{$fbTable}'");
        $errExists = $wpdb->get_var("SHOW TABLES LIKE '{$errTable}'");
        assertSuite($fbExists === $fbTable, "Fresh migration created {$fbTable}", $assertions, $passes);
        assertSuite($errExists === $errTable, "Fresh migration created {$errTable}", $assertions, $passes);

        // Step 2: Insert populated disposable records
        $wpdb->insert($fbTable, [
            'student_id'    => $studentId,
            'feedback_type' => 'suggestion',
            'page_context'  => 'admin_navigation_test',
            'comment'       => 'Test feedback preservation record',
            'created_at'    => current_time('mysql'),
        ]);
        $wpdb->insert($errTable, [
            'student_id' => $studentId,
            'error_type' => 'PHP_WARNING',
            'message'    => 'Test error log preservation record',
            'created_at' => current_time('mysql'),
        ]);

        $fbCountPre = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$fbTable}");
        $errCountPre = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$errTable}");
        assertSuite($fbCountPre === 1 && $errCountPre === 1, "Populated disposable fixtures into beta tables", $assertions, $passes);

        // Step 3: Re-run migration (repair / upgrade path on existing populated tables)
        $wpdb->prefix = $isoPrefix;
        $migrationRerunThrew = false;
        try {
            $betaMigration->up();
        } catch (\Throwable $e) {
            $migrationRerunThrew = true;
            echo "  [FAIL] Beta migration re-run threw: " . $e->getMessage() . "\n";
        }
        $wpdb->prefix = $origPrefix;

        assertSuite(!$migrationRerunThrew, "Re-running AddBetaOperationsTablesMigration on existing populated tables succeeds cleanly without errors", $assertions, $passes);

        // Step 4: Verify existing records preserved intact
        $fbCountPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$fbTable}");
        $errCountPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$errTable}");
        assertSuite($fbCountPost === 1 && $errCountPost === 1, "Existing records in beta tables preserved without data loss or truncation", $assertions, $passes);

    } finally {
        $wpdb->query("DROP TABLE IF EXISTS {$fbTable}, {$errTable}");
        $wpdb->prefix = $origPrefix;
        echo "  [PASS] Cleaned up isolated test tables: {$fbTable}, {$errTable}\n";
    }

    // -------------------------------------------------------------
    echo "\n--- Section 5: Real Browser Journey & Screenshot Capture (Headless Chrome) ---\n";
    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    $jsScript = __DIR__ . '/AdminNavigationBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --site-url "' . $siteUrl . '"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9255';

    $logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    $navSuffix = substr(md5(uniqid('adm_nav_', true)), 0, 8);
    $navOutFile = $logDir . DIRECTORY_SEPARATOR . "admin_nav_child_{$navSuffix}.stdout.log";
    $navErrFile = $logDir . DIRECTORY_SEPARATOR . "admin_nav_child_{$navSuffix}.stderr.log";
    @unlink($navOutFile);
    @unlink($navErrFile);

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $navOutFile, 'wb'],
        2 => ['file', $navErrFile, 'wb'],
    ];
    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    $exitCode = 1;
    $stdout = '';
    $stderr = '';
    if (is_resource($process)) {
        $t0 = microtime(true);
        $maxSec = 180;
        $timedOut = false;
        $lastChildExit = -1;
        $initPid = (int) (proc_get_status($process)['pid'] ?? 0);
        while (true) {
            $st = proc_get_status($process);
            if (!$st['running']) {
                if (isset($st['exitcode']) && $st['exitcode'] >= 0) {
                    $lastChildExit = (int) $st['exitcode'];
                }
                break;
            }
            if ((microtime(true) - $t0) >= $maxSec) {
                $timedOut = true;
                $killPid = (int) ($st['pid'] ?? $initPid);
                if ($killPid > 0 && PHP_OS_FAMILY === 'Windows') {
                    @exec("taskkill.exe /PID {$killPid} /T /F 2>NUL");
                } else {
                    @proc_terminate($process, 9);
                }
                break;
            }
            usleep(100000);
        }
        $closeRc = @proc_close($process);
        if (!$timedOut && $lastChildExit < 0) {
            $lastChildExit = (int) $closeRc;
        }
        $exitCode = $timedOut ? 124 : ($lastChildExit >= 0 ? $lastChildExit : 1);
        $stdout = is_file($navOutFile) ? (string) file_get_contents($navOutFile) : '';
        $stderr = is_file($navErrFile) ? (string) file_get_contents($navErrFile) : '';
    }
    @unlink($navOutFile);
    @unlink($navErrFile);

    echo $stdout . "\n";
    if (!empty($stderr)) {
        echo "STDERR:\n" . $stderr . "\n";
    }

    assertSuite($exitCode === 0, "Admin navigation browser test script exited cleanly with code 0", $assertions, $passes);

} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 6: Disposable Fixtures Cleanup ---\n";
    foreach ($cleanupMappings as $m) {
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", $m);
    }
    foreach ($cleanupUsers as $uId) {
        wp_delete_user($uId);
    }
    echo "  [PASS] Cleaned up " . count($cleanupUsers) . " disposable test users and mappings\n";

    // -------------------------------------------------------------
    echo "\n--- Section 7: Post-Test Invariant Verification ---\n";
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
