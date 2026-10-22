<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
global $wpdb;

$username = 'test_student_brw_' . substr(md5(uniqid('brw', true)), 0, 8);
$userId = wp_create_user($username, 'Password123!', $username . '@example.test');
if (is_wp_error($userId)) {
    echo "Failed to create user: " . $userId->get_error_message() . PHP_EOL;
    exit(1);
}

$user = new WP_User($userId);
$user->set_role('student');
update_user_meta($userId, 'cnm_onboarding_completed', 1);

// Grant entitlements
$entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
$entRepo->grantEntitlement($userId, 'rise', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($userId, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);

$cookie = wp_generate_auth_cookie($userId, time() + 3600, 'logged_in');
$cookieHeader = LOGGED_IN_COOKIE . '=' . $cookie;

echo "User created: {$userId}, Cookie: {$cookieHeader}" . PHP_EOL;

$cmd = 'node "C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\scratch\\test_browser_form.js" --cookie "' . $cookieHeader . '" --student-id ' . $userId;
$output = shell_exec($cmd);
echo "Node Output:" . PHP_EOL . $output . PHP_EOL;

// Database verifications
$scores = $wpdb->get_results($wpdb->prepare(
    "SELECT score_id, test_name_custom, score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d ORDER BY score_id ASC",
    $userId
), ARRAY_A);
echo "Scores in DB: " . json_encode($scores) . PHP_EOL;

$outbox = $wpdb->get_results($wpdb->prepare(
    "SELECT id, status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d ORDER BY id ASC",
    $userId
), ARRAY_A);
echo "Outbox in DB: " . json_encode($outbox) . PHP_EOL;

$xpCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'",
    $userId
));
echo "XP transactions count in DB: {$xpCount}" . PHP_EOL;

// Assertions:
// 1. Exactly 3 attempts created: Zero, Negative, Retry (retry MUST NOT create a 4th attempt!)
$scoreCount = count($scores);
$outboxCount = count($outbox);
echo "Total score rows: {$scoreCount} (Expected: 3)\n";
echo "Total outbox rows: {$outboxCount} (Expected: 3)\n";

$allOutboxCompleted = true;
foreach ($outbox as $job) {
    if ($job['status'] !== 'completed') {
        $allOutboxCompleted = false;
    }
}
echo "All outbox jobs completed: " . ($allOutboxCompleted ? 'YES' : 'NO') . "\n";

// Cleanup
$wpdb->delete("{$wpdb->prefix}cnm_test_scores", ['student_id' => $userId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $userId]);
$wpdb->delete("{$wpdb->prefix}cnm_xp_transactions", ['student_id' => $userId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $userId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $userId]);
wp_delete_user($userId);
echo "Cleaned up test student {$userId}" . PHP_EOL;

if ($scoreCount === 3 && $allOutboxCompleted && $xpCount === 3) {
    echo "BROWSER_VERIFICATION_SUCCESS\n";
    exit(0);
} else {
    echo "BROWSER_VERIFICATION_FAILED\n";
    exit(1);
}
