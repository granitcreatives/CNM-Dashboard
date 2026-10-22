<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$username = 'test_student_brw_' . substr(md5(uniqid('brw', true)), 0, 8);
$userId = wp_create_user($username, 'Password123!', $username . '@example.test');
$user = new WP_User($userId);
$user->set_role('student');
update_user_meta($userId, 'cnm_onboarding_completed', 1);

// Grant entitlements
$entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
$entRepo->grantEntitlement($userId, 'rise', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($userId, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);

$cookie = wp_generate_auth_cookie($userId, time() + 3600, 'logged_in');
$cookieHeader = LOGGED_IN_COOKIE . '=' . $cookie;

$url = 'http://cnm-student-dashboard.local/tests/add';
$opts = ['http' => ['header' => "Cookie: {$cookieHeader}\r\n", 'ignore_errors' => true]];
$ctx = stream_context_create($opts);
$html = file_get_contents($url, false, $ctx);
echo "Status / Length: " . strlen($html) . "\n";
echo "Contains add-offline-test-form: " . (strpos($html, 'add-offline-test-form') !== false ? 'YES' : 'NO') . "\n";
if (strpos($html, 'add-offline-test-form') === false) {
    echo "First 500 chars:\n" . substr($html, 0, 500) . "\n";
} else {
    echo "Success rendering form page!\n";
}

// Cleanup
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $userId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $userId]);
wp_delete_user($userId);
