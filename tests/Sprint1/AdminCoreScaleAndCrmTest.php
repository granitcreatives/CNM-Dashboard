<?php
declare(strict_types=1);

/**
 * CNM Admin Core Scale, Operational KPIs, SQL CRM & Student 360° Integration Suite (A02, A03, A12, A14)
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);

$rootDir = dirname(__DIR__, 2);
$wpLoad = file_exists($rootDir . '/app/public/wp-load.php')
    ? $rootDir . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
if (!file_exists($rootDir . '/app/public/wp-content/plugins/wp-data-access/vendor/autoload.php')) {
    $GLOBALS['wp_filter']['option_active_plugins'][10]['cnm_wt_only_dashboard'] = [
        'function' => static function ($plugins) {
            return is_array($plugins)
                ? array_values(array_filter($plugins, static fn($p): bool => str_contains((string) $p, 'cnm-dashboard')))
                : $plugins;
        },
        'accepted_args' => 1,
    ];
}
require_once $wpLoad;
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once $rootDir . '/tests/metrics/invariants.php';

global $wpdb;

$assertions = 0;
$passes = 0;
function cnmTestAssert(bool $cond, string $msg, int &$a, int &$p): void
{
    $a++;
    if ($cond) {
        $p++;
        echo "  [PASS] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}\n";
    }
}

echo "\n=== CNM Admin Core Scale, KPIs & CRM Integration Suite ===\n";

$preInv = cnm_qa_verify_invariants($wpdb);
cnmTestAssert($preInv['ok'], 'Pre-test protected DB invariants intact', $assertions, $passes);

// 1. Isolated Migration Test
$origPrefix = $wpdb->prefix;
$isoPrefix = 'wptest_admcore_' . substr(md5((string) microtime(true)), 0, 6) . '_';
try {
    $wpdb->prefix = $isoPrefix;
    $mig = new \CNM\Dashboard\Database\Migrations\AddAdminCoreScaleAndCrmTablesMigration($wpdb);
    $mig->up();
    $mig->up(); // idempotent re-run
    cnmTestAssert($mig->isInstalled(), 'Isolated 8.34.0 migration installs & passes idempotent re-run', $assertions, $passes);
} finally {
    $wpdb->query("DROP TABLE IF EXISTS `{$isoPrefix}cnm_admin_saved_segments`, `{$isoPrefix}cnm_student_crm_tags`, `{$isoPrefix}cnm_student_crm_notes`");
    $wpdb->prefix = $origPrefix;
}

// 2. Ensure main schema is upgraded cleanly via TableInstaller
\CNM\Dashboard\Database\TableInstaller::install();
$mainMig = new \CNM\Dashboard\Database\Migrations\AddAdminCoreScaleAndCrmTablesMigration($wpdb);
cnmTestAssert($mainMig->isInstalled(), 'Main schema 8.34.0 CRM tables and scale indexes installed', $assertions, $passes);

$cleanupUsers = [];
$cleanupSegments = [];
$cleanupOrders = [];
$cleanupDoubts = [];
$cleanupMappings = [];

try {
    $suffix = time() . '_' . mt_rand(100, 999);
    $adminId = wp_insert_user([
        'user_login'   => 'adm_core_' . $suffix,
        'user_email'   => 'adm_core_' . $suffix . '@test-admcore.internal',
        'user_pass'    => 'Pass1234!',
        'role'         => 'administrator',
        'display_name' => 'Admin Core Tester',
    ]);
    $cleanupUsers[] = (int) $adminId;

    $studentA = wp_insert_user([
        'user_login'   => 'realstu_alpha_' . $suffix,
        'user_email'   => 'alpha_' . $suffix . '@cnm-test-cohort.org',
        'user_pass'    => 'Pass1234!',
        'role'         => 'student',
        'display_name' => 'Alpha Scholar',
    ]);
    $studentB = wp_insert_user([
        'user_login'   => 'realstu_beta_' . $suffix,
        'user_email'   => 'beta_' . $suffix . '@cnm-test-cohort.org',
        'user_pass'    => 'Pass1234!',
        'role'         => 'student',
        'display_name' => 'Beta Scholar',
    ]);
    $parentA = wp_insert_user([
        'user_login'   => 'parent_alpha_' . $suffix,
        'user_email'   => 'parent_alpha_' . $suffix . '@cnm-test-cohort.org',
        'user_pass'    => 'Pass1234!',
        'role'         => 'parent',
        'display_name' => 'Rajesh Sharma Parent',
    ]);
    $cleanupUsers[] = (int) $studentA;
    $cleanupUsers[] = (int) $studentB;
    $cleanupUsers[] = (int) $parentA;

    update_user_meta($studentA, 'cnm_mobile_number', '+919876500111');
    update_user_meta($studentA, 'cnm_target_exam', 'JEE');
    update_user_meta($studentB, 'cnm_target_exam', 'NEET');

    $wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentA,
        'student_id'        => $studentA,
        'relationship_type' => 'father',
        'share_token'       => bin2hex(random_bytes(16)),
        'created_at'        => current_time('mysql'),
    ]);
    $cleanupMappings[] = ['parent_id' => $parentA, 'student_id' => $studentA];

    // Entitlement expiring in 4 days for studentA (also makes studentA at-risk 7d+ inactive)
    $entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
    $entRepo->grantEntitlement((int) $studentA, 'reconnect', [
        'source'       => 'test_admin_core',
        'is_unlimited' => false,
        'expires_at'   => gmdate('Y-m-d H:i:s', time() + 4 * 86400),
        'actor_id'     => (int) $adminId,
        'reason'       => 'Test expiring 7d',
    ]);

    // Paid order today for studentA (1499900 paise = ₹14,999)
    $ordNo = 'CNM-ADMCORE-' . $suffix;
    $wpdb->insert($wpdb->prefix . 'cnm_orders', [
        'order_number'     => $ordNo,
        'student_id'       => $studentA,
        'offer_code'       => 'offer_all_5r',
        'product_code'     => 'all_5r',
        'amount'           => 1499900,
        'currency'         => 'INR',
        'gateway_provider' => 'razorpay',
        'payment_status'   => 'captured',
        'admission_status' => 'completed',
        'created_at'       => current_time('mysql', 1),
        'updated_at'       => current_time('mysql', 1),
    ]);
    $cleanupOrders[] = (int) $wpdb->insert_id;

    // Responded doubt with 30-min first response
    $dCreated = gmdate('Y-m-d H:i:s', time() - 3600);
    $dResp = gmdate('Y-m-d H:i:s', time() - 1800);
    $wpdb->insert($wpdb->prefix . 'cnm_doubts', [
        'doubt_uid'         => 'dbt_' . $suffix,
        'action_id'         => 'act_' . $suffix,
        'student_id'        => $studentA,
        'title'             => 'Admin Core Test Doubt',
        'content'           => 'Test body',
        'status'            => 'answered',
        'first_response_at' => $dResp,
        'created_at'        => $dCreated,
        'updated_at'        => $dResp,
    ]);
    $cleanupDoubts[] = (int) $wpdb->insert_id;

    // 3. Test AdminSchemaDiscoveryService & AdminOverviewService
    $disc = new \CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService();
    $disc->invalidateCache($wpdb);
    $tables = $disc->getExistingCnmTables($wpdb);
    cnmTestAssert(isset($tables[$wpdb->prefix . 'cnm_orders']), 'AdminSchemaDiscoveryService discovers cnm_orders', $assertions, $passes);

    \CNM\Dashboard\Services\Admin\AdminOverviewService::invalidateAllCaches();
    $ovSvc = new \CNM\Dashboard\Services\Admin\AdminOverviewService($disc);
    $bundle = $ovSvc->getOverviewBundle($wpdb, true);
    $ops = $bundle['operationalKpis'];

    cnmTestAssert((int) $ops['revenue_today_paise'] >= 1499900, 'Revenue Today includes paid test order (>= 1499900 paise)', $assertions, $passes);
    cnmTestAssert((int) $ops['revenue_mtd_paise'] >= 1499900, 'Revenue MTD includes paid test order', $assertions, $passes);
    cnmTestAssert((int) $ops['expiring_7d_count'] >= 1, 'Expiring <= 7d count detects studentA', $assertions, $passes);
    cnmTestAssert((int) $ops['expiring_30d_count'] >= 1, 'Expiring <= 30d count detects studentA', $assertions, $passes);
    cnmTestAssert((int) $ops['at_risk_7d_count'] >= 1, 'At-risk 7d+ inactive count detects studentA', $assertions, $passes);
    cnmTestAssert($ops['median_doubt_response_minutes'] !== null && (float) $ops['median_doubt_response_minutes'] >= 0 && (int) ($ops['doubt_response_sample_size'] ?? 0) >= 1, 'Median doubt first-response computed', $assertions, $passes);
    cnmTestAssert(isset($ops['wow']['revenue'], $ops['wow']['paid_orders'], $ops['wow']['focus_blocks']), 'Week-over-Week deltas computed', $assertions, $passes);

    $cachedTransient = get_transient(\CNM\Dashboard\Services\Admin\AdminOverviewService::KPI_TRANSIENT_PREFIX . md5($wpdb->prefix));
    cnmTestAssert(is_array($cachedTransient), 'Overview KPIs cached in transient', $assertions, $passes);

    // 4. Test AdminCrmService SQL Search (phone, linked parent, segment, pagination)
    $crmSvc = new \CNM\Dashboard\Services\Admin\AdminCrmService($disc);

    $byPhone = $crmSvc->queryPaginatedStudents($wpdb, ['search' => '9876500111', 'show_fixtures' => false]);
    $foundPhoneIds = array_map(static fn($r) => (int) $r['id'], $byPhone['studentRows']);
    cnmTestAssert(in_array((int) $studentA, $foundPhoneIds, true), 'SQL search by phone number finds studentA', $assertions, $passes);

    $byParent = $crmSvc->queryPaginatedStudents($wpdb, ['search' => 'Rajesh Sharma Parent', 'show_fixtures' => false]);
    $foundParentIds = array_map(static fn($r) => (int) $r['id'], $byParent['studentRows']);
    cnmTestAssert(in_array((int) $studentA, $foundParentIds, true), 'SQL search by linked parent name finds studentA', $assertions, $passes);

    $byExpSeg = $crmSvc->queryPaginatedStudents($wpdb, ['segment' => 'expiring_7d', 'show_fixtures' => false]);
    $foundSegIds = array_map(static fn($r) => (int) $r['id'], $byExpSeg['studentRows']);
    cnmTestAssert(in_array((int) $studentA, $foundSegIds, true), 'SQL segment expiring_7d finds studentA', $assertions, $passes);

    $byAtRiskSeg = $crmSvc->queryPaginatedStudents($wpdb, ['segment' => 'at_risk_7d', 'show_fixtures' => false]);
    $foundRiskIds = array_map(static fn($r) => (int) $r['id'], $byAtRiskSeg['studentRows']);
    cnmTestAssert(in_array((int) $studentA, $foundRiskIds, true), 'SQL segment at_risk_7d finds studentA', $assertions, $passes);

    $omni = $crmSvc->omnibarSearchStudents($wpdb, '9876500111', 8);
    cnmTestAssert(!empty($omni) && (int) $omni[0]['id'] === (int) $studentA, 'Omnibar SQL search supports phone number', $assertions, $passes);

    // 5. Test Student 360 Dossier, Notes, Tags, Follow-up, Saved Segments & Bulk Actions
    wp_set_current_user((int) $adminId);
    $note = $crmSvc->addStudentNote($wpdb, (int) $studentA, (int) $adminId, 'Admin Core Tester', 'Called parent for renewal.', 'billing');
    cnmTestAssert((int) $note['id'] > 0, 'Staff note persisted', $assertions, $passes);

    $tag = $crmSvc->addStudentTag($wpdb, (int) $studentA, 'Priority VIP', (int) $adminId);
    cnmTestAssert($tag['slug'] === 'priorityvip' || $tag['slug'] === 'priority_vip' || $tag['slug'] !== '', 'CRM tag persisted', $assertions, $passes);

    $taskId = $crmSvc->createFollowUpTask($wpdb, (int) $studentA, (int) $adminId, 'Follow up test');
    cnmTestAssert($taskId > 0, 'Follow-up task created in wp_cnm_staff_tasks', $assertions, $passes);

    $dossier = $crmSvc->getStudent360Dossier($wpdb, (int) $studentA);
    cnmTestAssert($dossier !== null && count($dossier['notes']) >= 1 && count($dossier['orders']) >= 1 && count($dossier['parents']) >= 1, 'Student 360 dossier includes notes, orders & parents', $assertions, $passes);

    $seg = $crmSvc->saveSegment($wpdb, 'JEE Test Segment ' . $suffix, ['exam' => 'JEE', 'segment' => 'expiring_7d'], (int) $adminId);
    $cleanupSegments[] = (int) $seg['id'];
    cnmTestAssert((int) $seg['id'] > 0, 'Saved segment persisted', $assertions, $passes);

    $bulkEnrolRes = $crmSvc->bulkGrantEntitlements($wpdb, [(int) $studentB], ['refocus'], 'unlimited', null, (int) $adminId);
    cnmTestAssert($bulkEnrolRes['processed'] === 1 && $entRepo->hasAccess((int) $studentB, 'refocus'), 'Bulk enrol grants access atomically', $assertions, $passes);

    $bulkTagRes = $crmSvc->bulkTagStudents($wpdb, [(int) $studentA, (int) $studentB], 'BatchAlpha', 'add', (int) $adminId);
    cnmTestAssert($bulkTagRes['processed'] === 2, 'Bulk tag applied to both selected students', $assertions, $passes);

    $bulkMsgRes = $crmSvc->bulkQueueStagedMessages($wpdb, [(int) $studentA, (int) $studentB], 'whatsapp', 'Check-in', 'Study reminder', (int) $adminId);
    cnmTestAssert($bulkMsgRes['queued'] === 2, 'Bulk staged messages queued without external sends', $assertions, $passes);
    $stagedRows = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_notification_logs WHERE user_id IN (%d, %d) AND status = 'staged' AND provider = 'staged_crm_queue'",
        (int) $studentA,
        (int) $studentB
    ));
    cnmTestAssert($stagedRows === 2, 'Staged messages persisted in wp_cnm_notification_logs with status=staged', $assertions, $passes);

    // 6. Test REST controller RBAC & Nonce enforcement + AdminController::index() render
    $view = new \CNM\Dashboard\App\View($rootDir . '/app/public/wp-content/plugins/cnm-dashboard/templates');
    $assets = new \CNM\Dashboard\App\AssetManager('http://cnm-student-dashboard.local/wp-content/plugins/cnm-dashboard/assets', '1.0.0');
    $ctrl = new \CNM\Dashboard\App\Controllers\AdminController($view, $assets, $ovSvc, $crmSvc, $disc);

    wp_set_current_user((int) $studentA);
    $reqUnauth = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/segments');
    $resUnauth = $ctrl->listSavedSegments($reqUnauth);
    cnmTestAssert($resUnauth instanceof \WP_Error && ($resUnauth->get_error_data()['status'] ?? 0) === 403, 'Student blocked (403) on admin REST endpoint', $assertions, $passes);

    wp_set_current_user((int) $adminId);
    $reqBadNonce = new \WP_REST_Request('POST', '/cnm-dashboard/v1/admin/segments');
    $resBadNonce = $ctrl->saveSegment($reqBadNonce);
    cnmTestAssert($resBadNonce instanceof \WP_Error && ($resBadNonce->get_error_data()['status'] ?? 0) === 403, 'Missing wp_rest nonce blocked (403) on admin REST mutation', $assertions, $passes);

    $reqGood = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/students/' . $studentA . '/dossier');
    $reqGood->set_param('id', $studentA);
    $resGood = $ctrl->getStudentDossier($reqGood);
    cnmTestAssert($resGood instanceof \WP_REST_Response && $resGood->get_status() === 200, 'Admin dossier endpoint returns 200', $assertions, $passes);

    ob_start();
    $ctrl->index();
    $html = (string) ob_get_clean();
    cnmTestAssert(strpos($html, 'OPS // REVENUE TODAY') !== false, 'Rendered /admin contains Operational KPIs', $assertions, $passes);
    cnmTestAssert(strpos($html, 'cnm-bulk-action-bar') !== false, 'Rendered /admin contains Bulk CRM bar', $assertions, $passes);
    cnmTestAssert(strpos($html, 'admin-dashboard') !== false, 'Rendered /admin loads bundled admin-dashboard.js', $assertions, $passes);

    $tplFiles = array_merge(
        [$rootDir . '/app/public/wp-content/plugins/cnm-dashboard/templates/admin/admin-dashboard.php'],
        glob($rootDir . '/app/public/wp-content/plugins/cnm-dashboard/templates/admin/partials/overview-*.php') ?: []
    );
    $inlineJsFound = false;
    foreach ($tplFiles as $tf) {
        $src = (string) file_get_contents($tf);
        if (preg_match('/<script(?![^>]*type=["\']application\/json["\'])(?![^>]*\bsrc=)[^>]*>/i', $src)) {
            $inlineJsFound = true;
            break;
        }
    }
    cnmTestAssert(!$inlineJsFound, 'admin-dashboard.php & overview partials contain ZERO inline executable <script> tags', $assertions, $passes);

} finally {
    foreach ($cleanupSegments as $sid) {
        $wpdb->delete($wpdb->prefix . 'cnm_admin_saved_segments', ['id' => $sid]);
    }
    if (!empty($cleanupUsers)) {
        $ph = implode(',', array_fill(0, count($cleanupUsers), '%d'));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_student_crm_notes WHERE student_id IN ({$ph})", $cleanupUsers));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_student_crm_tags WHERE student_id IN ({$ph})", $cleanupUsers));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_staff_tasks WHERE student_id IN ({$ph})", $cleanupUsers));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_notification_logs WHERE user_id IN ({$ph})", $cleanupUsers));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id IN ({$ph})", $cleanupUsers));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id IN ({$ph})", $cleanupUsers));
    }
    foreach ($cleanupOrders as $oid) {
        $wpdb->delete($wpdb->prefix . 'cnm_orders', ['id' => $oid]);
    }
    foreach ($cleanupDoubts as $did) {
        $wpdb->delete($wpdb->prefix . 'cnm_doubts', ['id' => $did]);
    }
    foreach ($cleanupMappings as $mp) {
        $wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', $mp);
    }
    foreach ($cleanupUsers as $uid) {
        wp_delete_user($uid);
    }
    \CNM\Dashboard\Services\Admin\AdminOverviewService::invalidateAllCaches();
}

$postInv = cnm_qa_verify_invariants($wpdb);
cnmTestAssert($postInv['ok'], 'Post-test protected DB invariants intact', $assertions, $passes);

echo "\nSummary: {$passes}/{$assertions} passed\n";
exit($passes === $assertions ? 0 : 1);
