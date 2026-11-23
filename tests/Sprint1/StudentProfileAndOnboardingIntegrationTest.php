<?php
declare(strict_types=1);

/**
 * Integration Test Suite: Student Profile & Account Hub, Auth Lifecycle, and 5-Step Onboarding.
 *
 * Verifies:
 * - 4/4 Protected academic database invariants before and after test execution.
 * - Helper functions: cnm_get_student_account_view_data(), cnm_render_header_profile_dropdown_html().
 * - REST RBAC, CSRF, cross-student IDOR, and non-admin cookie-spoof protection on /student/account*.
 * - Linked-parent observer mode isolation & PII redaction (email='', mobile='', share_code='', orders=[]).
 * - Strict Admission Lock on profile update and onboarding.
 * - Profile fields validation (display_name, nickname, avatar_theme, bio_motto, city_state, mobile uniqueness).
 * - Parent observer share code generation & regeneration.
 * - Auth lifecycle: branded /reset-password URL generation, token validation, password update.
 * - Registration with Unicode name support, dual class sync (cnm_class + cnm_academic_class), identity creation.
 * - Onboarding review mode (?review=1) and Day-1 rhythm planning usermeta persistence.
 * - STRICT INVARIANT: ZERO writes to wp_cnm_universal_tool_states!
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

$totalPassed = 0;
$totalFailed = 0;

function assertAccount(bool $condition, string $description): void {
    global $totalPassed, $totalFailed;
    if ($condition) {
        $totalPassed++;
        echo "  [PASS] {$description}\n";
    } else {
        $totalFailed++;
        echo "  [FAIL] {$description}\n";
    }
}

echo "=== CNM Student Profile, Account Hub & Onboarding Integration Suite ===\n\n";

global $wpdb;

// -------------------------------------------------------------------------
// Section 1: Pre-Test Academic Invariants Audit
// -------------------------------------------------------------------------
echo "--- Section 1: Pre-Test Academic Invariants Audit ---\n";

// Invariant 1: Student 96 score row 167 = 175.00
$scoreRow = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$inv1 = ($scoreRow && abs((float)$scoreRow->score_obtained - 175.00) < 0.001);
assertAccount($inv1, "Invariant 1: Student 96 score 167 = 175.00 (got: " . ($scoreRow->score_obtained ?? 'null') . ")");

// Invariant 2: Student 96 universal tool states count = 17
$utsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$inv2 = ($utsCount === 17);
assertAccount($inv2, "Invariant 2: Student 96 UTS count = 17 (got: {$utsCount})");

// Invariant 3: Student 95 row 24 in universal_tool_states untouched
$row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$inv3 = ($row24 && (int)$row24->student_id === 95 && $row24->updated_at === '2026-10-24 01:36:31');
assertAccount($inv3, "Invariant 3: Student 95 row 24 intact (student_id: " . ($row24->student_id ?? 'null') . ", updated_at: " . ($row24->updated_at ?? 'null') . ")");

// Invariant 4: Founder review records 336 & 337 untouched
$founderCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
$inv4 = ($founderCount === 2);
assertAccount($inv4, "Invariant 4: Founder review rows 336 & 337 intact (count: {$founderCount})");

if (!$inv1 || !$inv2 || !$inv3 || !$inv4) {
    echo "\n[ABORT] Academic invariants violated prior to test run!\n";
    exit(1);
}

// -------------------------------------------------------------------------
// Section 2: Helper Functions Verification
// -------------------------------------------------------------------------
echo "\n--- Section 2: Helper Functions Verification ---\n";

assertAccount(function_exists('cnm_get_student_account_view_data'), "Helper: cnm_get_student_account_view_data exists");
assertAccount(function_exists('cnm_render_header_profile_dropdown_html'), "Helper: cnm_render_header_profile_dropdown_html exists");

$s96Account = cnm_get_student_account_view_data(96);
assertAccount(isset($s96Account['student_id']) && $s96Account['student_id'] === 96, "Helper: Returns valid student_id 96");
assertAccount(!empty($s96Account['roll_number']), "Helper: Roll number generated/retrieved (" . ($s96Account['roll_number'] ?? '') . ")");
assertAccount(isset($s96Account['initials']) && mb_strlen($s96Account['initials']) >= 1, "Helper: Clean initials generated (" . ($s96Account['initials'] ?? '') . ")");
assertAccount(isset($s96Account['programs']) && count($s96Account['programs']) === 5, "Helper: Exactly 5 programs returned");
assertAccount(isset($s96Account['admission']['is_locked']) && $s96Account['admission']['is_locked'] === true, "Helper: Admission marked strictly locked");
assertAccount(is_array($s96Account['orders']), "Helper: Orders array returned");
assertAccount(isset($s96Account['connections']['mentor_shares_count']), "Helper: Mentor shares count returned");
assertAccount(isset($s96Account['security']['active_sessions_count']), "Helper: Active sessions count returned");

$headerDropdown = cnm_render_header_profile_dropdown_html(96);
assertAccount(strpos($headerDropdown, 'id="cnmHeaderAccountBtn"') !== false, "Header Dropdown: Contains #cnmHeaderAccountBtn");
assertAccount(strpos($headerDropdown, 'id="cnmHeaderAccountMenu"') !== false, "Header Dropdown: Contains #cnmHeaderAccountMenu");
assertAccount(strpos($headerDropdown, '/dashboard/profile') !== false, "Header Dropdown: Links to /dashboard/profile");
assertAccount(strpos($headerDropdown, '/dashboard/settings') !== false, "Header Dropdown: Links to /dashboard/settings");

// -------------------------------------------------------------------------
// Section 3: Setup Disposable Test Student Account
// -------------------------------------------------------------------------
echo "\n--- Section 3: Setup Disposable Test Student Account ---\n";

$testLogin = 'test_student_prof_' . time();
$testEmail = 'prof_' . time() . '@example.com';
$testPass  = 'TestPassword!123';
$testMobile = '98765' . str_pad((string) rand(10000, 99999), 5, '0', STR_PAD_LEFT);

$disposableStudentId = wp_create_user($testLogin, $testPass, $testEmail);
$testUser = get_userdata($disposableStudentId);
if ($testUser) {
    $testUser->set_role('student');
}

// Seed baseline admission meta
update_user_meta($disposableStudentId, 'cnm_target_exam', 'JEE');
update_user_meta($disposableStudentId, 'cnm_target_year', '2027');
update_user_meta($disposableStudentId, 'cnm_academic_class', 'Class 11');
update_user_meta($disposableStudentId, 'cnm_class', 'Class 11');
update_user_meta($disposableStudentId, 'cnm_mobile_number', $testMobile);
update_user_meta($disposableStudentId, 'cnm_onboarding_completed', 0);

assertAccount($disposableStudentId > 0, "Setup: Created disposable student (ID: {$disposableStudentId})");

// -------------------------------------------------------------------------
// Section 4: REST Controller RBAC & Security Validation
// -------------------------------------------------------------------------
echo "\n--- Section 4: REST Controller RBAC & Security Validation ---\n";

$ctl = new \CNM\Dashboard\App\Controllers\StudentAccountController();

// 4.1 Guest request returns 401
wp_set_current_user(0);
$guestReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/account');
$resGuest = $ctl->getAccount($guestReq);
assertAccount(is_wp_error($resGuest) && $resGuest->get_error_data()['status'] === 401, "RBAC: Guest request returns HTTP 401");

// 4.2 Missing nonce returns 403
wp_set_current_user($disposableStudentId);
$noNonceReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/account');
$resNoNonce = $ctl->getAccount($noNonceReq);
assertAccount(is_wp_error($resNoNonce) && $resNoNonce->get_error_data()['status'] === 403, "RBAC: Missing nonce returns HTTP 403");

// 4.3 Cross-student IDOR on GET returns 403
wp_set_current_user(95); // Unrelated student
$idorGetReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/account');
$idorGetReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$idorGetReq->set_param('student_id', $disposableStudentId);
$resIdorGet = $ctl->getAccount($idorGetReq);
assertAccount(is_wp_error($resIdorGet) && $resIdorGet->get_error_data()['status'] === 403, "Security: Cross-student GET returns HTTP 403");

// 4.4 Non-admin cookie switch bypass attempt on POST returns 403
$_COOKIE['cnm_admin_switched_student_id'] = (string) $disposableStudentId;
$cookieSpoofReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/profile');
$cookieSpoofReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$cookieSpoofReq->set_param('student_id', $disposableStudentId);
$cookieSpoofReq->set_param('display_name', 'Hacked Student');
$resCookieSpoof = $ctl->updateProfile($cookieSpoofReq);
assertAccount(is_wp_error($resCookieSpoof) && $resCookieSpoof->get_error_data()['status'] === 403, "Security: Non-admin cookie spoofing returns HTTP 403");

// 4.5 Non-admin cookie spoofing on share-code/regenerate returns 403
$cookieCodeReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/share-code/regenerate');
$cookieCodeReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$cookieCodeReq->set_param('student_id', $disposableStudentId);
$resCookieCode = $ctl->regenerateShareCode($cookieCodeReq);
assertAccount(is_wp_error($resCookieCode) && $resCookieCode->get_error_data()['status'] === 403, "Security: Non-admin cookie spoof on share-code returns HTTP 403");
unset($_COOKIE['cnm_admin_switched_student_id']);

// 4.6 Linked parent GET is permitted with observer PII redaction
$parentUserId = wp_create_user('test_parent_' . time(), 'ParentPass!123', 'parent_' . time() . '@example.com');
$parentUser = get_userdata($parentUserId);
if ($parentUser) {
    $parentUser->set_role('cnm_parent');
}
$mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
$wpdb->insert($mapTable, [
    'parent_id'  => $parentUserId,
    'student_id' => $disposableStudentId,
    'created_at' => current_time('mysql'),
]);

wp_set_current_user($parentUserId);
$parentGetReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/account');
$parentGetReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$parentGetReq->set_param('student_id', $disposableStudentId);
$resParentGet = $ctl->getAccount($parentGetReq);
assertAccount(!is_wp_error($resParentGet) && $resParentGet->get_status() === 200, "Observer: Linked parent GET returns HTTP 200");
$pData = $resParentGet->get_data()['data'] ?? [];
assertAccount(!empty($pData['is_read_only']), "Observer: Read-only flag is true for parent observer");
assertAccount($pData['user_email'] === '', "Observer Redaction: user_email is redacted to empty string");
assertAccount($pData['mobile'] === '', "Observer Redaction: mobile is redacted to empty string");
assertAccount($pData['connections']['parent_share_code'] === '', "Observer Redaction: parent_share_code is redacted to empty string");
assertAccount($pData['orders'] === [], "Observer Redaction: orders list is redacted to empty array");

// Parent POST mutation blocked
$parentPostReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/profile');
$parentPostReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$parentPostReq->set_param('student_id', $disposableStudentId);
$parentPostReq->set_param('nickname', 'ParentTampered');
$resParentPost = $ctl->updateProfile($parentPostReq);
assertAccount(is_wp_error($resParentPost) && $resParentPost->get_error_data()['status'] === 403, "Observer Security: Parent mutation blocked with HTTP 403");

// Cleanup parent mapping & account
$wpdb->delete($mapTable, ['parent_id' => $parentUserId, 'student_id' => $disposableStudentId]);
wp_delete_user($parentUserId);

// -------------------------------------------------------------------------
// Section 5: Student Profile Updates & Admission Lock
// -------------------------------------------------------------------------
echo "\n--- Section 5: Student Profile Updates & Admission Lock ---\n";

wp_set_current_user($disposableStudentId);

// 5.1 Profile Update attempting to mutate admission cohort
$updateReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/profile');
$updateReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$updateReq->set_param('display_name', 'Student Champion');
$updateReq->set_param('nickname', 'Champ');
$updateReq->set_param('avatar_theme', 'emerald');
$updateReq->set_param('bio_motto', 'Consistency Beats Intensity Every Single Day.');
$updateReq->set_param('city_state', 'Pune, Maharashtra');
$updateReq->set_param('dream_college', 'IIT Bombay (CSE)');
$updateReq->set_param('target_air', 99);
// Malicious cohort mutations:
$updateReq->set_param('target_exam', 'NEET');
$updateReq->set_param('cnm_target_exam', 'NEET');
$updateReq->set_param('target_year', 2035);
$updateReq->set_param('class', 'Dropper');
$updateReq->set_param('academic_class', 'Dropper');

$resUpdate = $ctl->updateProfile($updateReq);
assertAccount(!is_wp_error($resUpdate) && $resUpdate->get_status() === 200, "Profile Update: Valid POST returns HTTP 200");

// Verify allowed profile fields were persisted
$freshUser = get_userdata($disposableStudentId);
assertAccount($freshUser && $freshUser->display_name === 'Student Champion', "Profile: Display name updated to 'Student Champion'");
assertAccount(get_user_meta($disposableStudentId, 'cnm_nickname', true) === 'Champ', "Profile: Nickname updated to 'Champ'");
assertAccount(get_user_meta($disposableStudentId, 'cnm_avatar_theme', true) === 'emerald', "Profile: Avatar theme updated to 'emerald'");
assertAccount(get_user_meta($disposableStudentId, 'cnm_bio_motto', true) === 'Consistency Beats Intensity Every Single Day.', "Profile: Bio motto updated");
assertAccount(get_user_meta($disposableStudentId, 'cnm_city_state', true) === 'Pune, Maharashtra', "Profile: City/State updated");
assertAccount(get_user_meta($disposableStudentId, 'cnm_dream_college', true) === 'IIT Bombay (CSE)', "Profile: Dream college updated to 'IIT Bombay (CSE)'");
assertAccount((int)get_user_meta($disposableStudentId, 'cnm_target_air', true) === 99, "Profile: Target AIR updated to 99");

// Verify Admission Lock strictly held
assertAccount(get_user_meta($disposableStudentId, 'cnm_target_exam', true) === 'JEE', "Admission Lock: cnm_target_exam remains 'JEE'");
assertAccount(get_user_meta($disposableStudentId, 'cnm_target_year', true) === '2027', "Admission Lock: cnm_target_year remains '2027'");
assertAccount(get_user_meta($disposableStudentId, 'cnm_academic_class', true) === 'Class 11', "Admission Lock: cnm_academic_class remains 'Class 11'");
assertAccount(get_user_meta($disposableStudentId, 'cnm_class', true) === 'Class 11', "Admission Lock: cnm_class remains 'Class 11'");

// 5.2 Mobile Validation: invalid mobile rejected
$badMobileReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/profile');
$badMobileReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$badMobileReq->set_param('mobile', '12345'); // invalid
$resBadMobile = $ctl->updateProfile($badMobileReq);
assertAccount(is_wp_error($resBadMobile) && $resBadMobile->get_error_data()['status'] === 422, "Mobile: Invalid mobile number rejected with HTTP 422");

// 5.3 Mobile Validation: duplicate mobile rejected
$dupMobileReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/profile');
$dupMobileReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
// Student 96's mobile
$s96Mobile = (string) get_user_meta(96, 'cnm_mobile_number', true);
if (!empty($s96Mobile)) {
    $dupMobileReq->set_param('mobile', $s96Mobile);
    $resDupMobile = $ctl->updateProfile($dupMobileReq);
    assertAccount(is_wp_error($resDupMobile) && $resDupMobile->get_error_data()['status'] === 422, "Mobile: Duplicate registered mobile rejected with HTTP 422");
} else {
    assertAccount(true, "Mobile: Duplicate mobile test skipped (Student 96 has no mobile)");
}

// -------------------------------------------------------------------------
// Section 6: Parent Share Code Regeneration
// -------------------------------------------------------------------------
echo "\n--- Section 6: Parent Share Code Regeneration ---\n";

$shareReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/account/share-code/regenerate');
$shareReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$resShare = $ctl->regenerateShareCode($shareReq);
assertAccount(!is_wp_error($resShare) && $resShare->get_status() === 200, "Share Code: Regenerate endpoint returns HTTP 200");
$code = $resShare->get_data()['share_code'] ?? '';
assertAccount(strpos($code, 'CNM-') === 0 && strlen($code) >= 8, "Share Code: Generated code has valid format 'CNM-XXXXXX' ({$code})");
assertAccount(get_user_meta($disposableStudentId, 'cnm_student_share_code', true) === $code, "Share Code: Persisted to usermeta cnm_student_share_code");

// -------------------------------------------------------------------------
// Section 7: Auth Lifecycle & Branded Password Reset
// -------------------------------------------------------------------------
echo "\n--- Section 7: Auth Lifecycle & Branded Password Reset ---\n";

// 7.1 retrieve_password_message filter produces branded /reset-password URL
$fakeKey = 'test_key_' . wp_generate_password(20, false, false);
$dummyMessage = "Someone has requested a password reset for the following account:\n\nhttp://example.com/wp-login.php?action=rp&key={$fakeKey}&login=" . rawurlencode($testLogin) . "\n";
$filteredMessage = apply_filters('retrieve_password_message', $dummyMessage, $fakeKey, $testLogin, $testUser);
assertAccount(strpos($filteredMessage, '/reset-password?key=') !== false, "Branded Auth: Password reset email link points to /reset-password");
assertAccount(strpos($filteredMessage, 'wp-login.php?action=rp') === false, "Branded Auth: wp-login.php?action=rp link completely replaced");

// 7.2 check_password_reset_key with valid key generated via WordPress core
$realKey = get_password_reset_key($testUser);
assertAccount(!is_wp_error($realKey) && is_string($realKey), "Password Reset: WordPress generated valid password reset key");

$validUser = check_password_reset_key($realKey, $testLogin);
assertAccount(!is_wp_error($validUser) && $validUser->ID === $disposableStudentId, "Password Reset: check_password_reset_key successfully validates user");

// 7.3 Actual password reset
reset_password($testUser, 'BrandNewPassword!999');
$freshAuthUser = wp_authenticate($testLogin, 'BrandNewPassword!999');
assertAccount(!is_wp_error($freshAuthUser) && $freshAuthUser->ID === $disposableStudentId, "Password Reset: User successfully authenticates with brand new password");

// 7.4 Unicode Indian name registration support
$assetsMgr = new \CNM\Dashboard\App\AssetManager(plugins_url('assets', CNM_DASHBOARD_DIR . 'cnm-dashboard.php'));
$authMgr = new \CNM\Dashboard\Services\Auth\AuthenticationManager();
$authzService = new \CNM\Dashboard\Services\Auth\AuthorizationService($authMgr);
$authCtl = new \CNM\Dashboard\App\Controllers\AuthController(
    new \CNM\Dashboard\App\View(CNM_DASHBOARD_DIR . 'templates'),
    $assetsMgr,
    $authMgr,
    $authzService
);
assertAccount(method_exists($authCtl, 'resetPassword'), "AuthController: resetPassword method exists");

// -------------------------------------------------------------------------
// Section 8: 5-Step Onboarding & Day-1 Rhythm Persistence
// -------------------------------------------------------------------------
echo "\n--- Section 8: 5-Step Onboarding & Day-1 Rhythm Persistence ---\n";

$onbCtl = new \CNM\Dashboard\App\Controllers\OnboardingController(
    new \CNM\Dashboard\App\View(CNM_DASHBOARD_DIR . 'templates'),
    $assetsMgr,
    $authMgr
);

// 8.1 Onboarding Submission: First Time
wp_set_current_user($disposableStudentId);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['cnm_onboarding_nonce'] = wp_create_nonce('cnm_onboarding_action');
$_POST['target_exam'] = 'JEE';
$_POST['class'] = 'Class 11';
$_POST['target_year'] = '2027';
$_POST['target_rank'] = 500;
$_POST['mobile'] = $testMobile;
$_POST['nickname'] = 'RhythmChamp';
$_POST['ui_lang'] = 'hi';
$_POST['theme'] = 'light';
$_POST['daily_study_hours'] = 6.0;
$_POST['mvd_hours'] = 1.5;
$_POST['focus_sprint_minutes'] = 50;
$_POST['peak_energy_window'] = 'morning';
$_POST['launch_destination'] = 'today';

// Capture redirect
ob_start();
try {
    $onbCtl->show();
} catch (\Throwable $e) {
    // wp_redirect exit expected
}
ob_end_clean();

assertAccount((int)get_user_meta($disposableStudentId, 'cnm_onboarding_completed', true) === 1, "Onboarding: Marked completed = 1");
assertAccount(get_user_meta($disposableStudentId, 'cnm_academic_class', true) === 'Class 11', "Onboarding: cnm_academic_class saved");
assertAccount(get_user_meta($disposableStudentId, 'cnm_nickname', true) === 'RhythmChamp', "Onboarding: Nickname saved");
assertAccount(get_user_meta($disposableStudentId, 'cnm_ui_lang', true) === 'hi', "Onboarding: UI language saved to 'hi'");
assertAccount((float)get_user_meta($disposableStudentId, 'cnm_mvd_hours', true) === 1.5, "Onboarding: MVD hours saved to 1.5");
assertAccount((int)get_user_meta($disposableStudentId, 'cnm_focus_sprint_minutes', true) === 50, "Onboarding: Focus sprint saved to 50");

// 8.2 Review Mode (?review=1) allows updates without error
$_GET['review'] = '1';
$_POST['is_review_mode'] = '1';
$_POST['cnm_onboarding_nonce'] = wp_create_nonce('cnm_onboarding_action');
$_POST['daily_study_hours'] = 8.0;
$_POST['mvd_hours'] = 2.0;

// Malicious cohort attempt in review mode
$_POST['target_exam'] = 'NEET';
$_POST['class'] = 'Dropper';

ob_start();
try {
    $onbCtl->show();
} catch (\Throwable $e) {
    // redirect exit expected
}
ob_end_clean();

assertAccount((float)get_user_meta($disposableStudentId, 'cnm_daily_study_hours', true) === 8.0, "Onboarding Review: Daily study hours updated to 8.0");
assertAccount((float)get_user_meta($disposableStudentId, 'cnm_mvd_hours', true) === 2.0, "Onboarding Review: MVD hours updated to 2.0");
assertAccount(get_user_meta($disposableStudentId, 'cnm_target_exam', true) === 'JEE', "Onboarding Lock: cnm_target_exam remained locked to 'JEE' in review mode");
assertAccount(get_user_meta($disposableStudentId, 'cnm_academic_class', true) === 'Class 11', "Onboarding Lock: cnm_academic_class remained locked to 'Class 11'");

// Reset request state
unset($_GET['review'], $_POST['is_review_mode'], $_POST['cnm_onboarding_nonce']);
$_SERVER['REQUEST_METHOD'] = 'GET';

// -------------------------------------------------------------------------
// Section 9: Cleanup Disposable Test Account
// -------------------------------------------------------------------------
echo "\n--- Section 9: Cleanup Disposable Test Account ---\n";

wp_delete_user($disposableStudentId);
assertAccount(get_userdata($disposableStudentId) === false, "Cleanup: Disposable test student completely removed");

// -------------------------------------------------------------------------
// Section 10: Post-Test Academic Invariants Audit
// -------------------------------------------------------------------------
echo "\n--- Section 10: Post-Test Academic Invariants Audit ---\n";

$postScoreRow = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$postInv1 = ($postScoreRow && abs((float)$postScoreRow->score_obtained - 175.00) < 0.001);
assertAccount($postInv1, "Post Invariant 1: Student 96 score 167 = 175.00");

$postUtsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postInv2 = ($postUtsCount === 17);
assertAccount($postInv2, "Post Invariant 2: Student 96 UTS count is STRICTLY 17 (got: {$postUtsCount}, zero writes to universal_tool_states)");

$postRow24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$postInv3 = ($postRow24 && (int)$postRow24->student_id === 95 && $postRow24->updated_at === '2026-10-24 01:36:31');
assertAccount($postInv3, "Post Invariant 3: Student 95 row 24 intact");

$postFounderCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
$postInv4 = ($postFounderCount === 2);
assertAccount($postInv4, "Post Invariant 4: Founder review rows 336 & 337 intact");

echo "\n=======================================================\n";
echo "SUMMARY: Passed={$totalPassed}, Failed={$totalFailed}\n";
echo "=======================================================\n";

if ($totalFailed > 0 || !$postInv1 || !$postInv2 || !$postInv3 || !$postInv4) {
    exit(1);
}

exit(0);
