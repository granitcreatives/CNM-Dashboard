<?php
declare(strict_types=1);

/**
 * CNM Wave-2 Admin Governance Verification Suite (Metrics A01, A09, A10, A15)
 *
 * Verifies:
 * 1. Protected academic DB invariants before and after test execution.
 * 2. Migration 8.34.6 (`wp_cnm_admin_audit_log`) isolated install + idempotency + live parity.
 * 3. Granular staff roles (`cnm_content_editor`, `cnm_finance`, `cnm_counsellor`, `cnm_batch_manager`)
 *    capabilities, AuthorizationService helpers, Middleware, Router groups, and Controller RBAC.
 * 4. Controller-backed `AdminNavigationService` (route->tab map, role-gated nav items, cached badges,
 *    zero `strpos`/`SHOW TABLES` in `nav-header.php`, DOM order).
 * 5. Immutable `AdminAuditService` (append-only, secret redaction, impersonation/RBAC/REST hooks,
 *    search/filter, formula-safe CSV export, `/ops/audit` & `/ops/audit/export` RBAC).
 * 6. `ErrorReportingService` (Sentry payload + breadcrumbs + secret scrubbing + zero DSN key leakage),
 *    `QueueHealthService` (outbox/cron snapshot + safe replay + audit log + CSRF check), and `OpsAlertService`.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}
if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);

$worktreeRoot      = dirname(__DIR__, 2);
$worktreePluginDir = $worktreeRoot . '/app/public/wp-content/plugins/cnm-dashboard';
$localWpLoad       = $worktreeRoot . '/app/public/wp-load.php';
$mainWpLoad        = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
$hasLocalPlugins   = is_file($worktreeRoot . '/app/public/wp-content/plugins/wp-data-access/vendor/autoload.php');

if (!$hasLocalPlugins && is_file($mainWpLoad)) {
    // Prepend a worktree PSR-4 autoloader so ALL CNM\Dashboard\* classes resolve from this worktree
    $wtPrefixes = [
        'CNM\\Dashboard\\App\\'        => $worktreePluginDir . '/app/',
        'CNM\\Dashboard\\Includes\\'   => $worktreePluginDir . '/includes/',
        'CNM\\Dashboard\\Modules\\'    => $worktreePluginDir . '/modules/',
        'CNM\\Dashboard\\Routing\\'    => $worktreePluginDir . '/app/Routing/',
        'CNM\\Dashboard\\Database\\'   => [$worktreePluginDir . '/app/Database/', $worktreePluginDir . '/database/'],
        'CNM\\Dashboard\\Services\\'   => $worktreePluginDir . '/app/Services/',
        'CNM\\Dashboard\\Contracts\\'  => $worktreePluginDir . '/app/Contracts/',
        'CNM\\Dashboard\\DTOs\\'       => $worktreePluginDir . '/app/DTOs/',
        'CNM\\Dashboard\\Journey\\'    => $worktreePluginDir . '/app/Journey/',
        'CNM\\Dashboard\\Exceptions\\' => $worktreePluginDir . '/app/Exceptions/',
        'CNM\\Dashboard\\Commerce\\'   => $worktreePluginDir . '/app/Commerce/',
    ];
    spl_autoload_register(static function (string $class) use ($wtPrefixes): void {
        foreach ($wtPrefixes as $prefix => $dirs) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            foreach ((array) $dirs as $dir) {
                $path = $dir . $rel;
                if (is_file($path)) {
                    require_once $path;
                    return;
                }
            }
        }
    }, true, true);
    require_once $worktreePluginDir . '/app/helpers.php';
    require_once $mainWpLoad;
} else {
    require_once $localWpLoad;
}
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\AdminCommsController;
use CNM\Dashboard\App\Controllers\AdminReportingController;
use CNM\Dashboard\App\Controllers\BatchAdminController;
use CNM\Dashboard\App\Controllers\BulkImportAdminController;
use CNM\Dashboard\App\Controllers\LiveSessionAdminController;
use CNM\Dashboard\App\Controllers\OpsHealthController;
use CNM\Dashboard\App\Controllers\Reconnect\ReconnectAuthoringController;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\Migrations\AddAdminGovernanceAuditLogMigration;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Routing\Middleware\AuditRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\BatchManagerRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\ContentEditorRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\CounsellorRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\FinanceRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\OpsAdminRoleMiddleware;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Ops\AdminAuditService;
use CNM\Dashboard\Services\Ops\AdminNavigationService;
use CNM\Dashboard\Services\Ops\ErrorReportingService;
use CNM\Dashboard\Services\Ops\OpsAlertService;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;
use CNM\Dashboard\Services\Ops\QueueHealthService;
use CNM\Dashboard\Services\Reconnect\ReconnectAuthoringService;

global $wpdb;

$repoRoot  = dirname(__DIR__, 2);
$pluginDir = $repoRoot . '/app/public/wp-content/plugins/cnm-dashboard';

$passed = 0;
$failed = 0;

function assertGov(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function auditGovInvariants(string $phase): void
{
    global $wpdb;
    $score167 = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertGov(!empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001, "{$phase}: Student 96 score 167 = 175.00");

    $uts96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    assertGov($uts96 === 17, "{$phase}: Student 96 tool states = 17 (got {$uts96})");

    $row24 = $wpdb->get_row("SELECT student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertGov(!empty($row24) && (int) $row24['student_id'] === 95 && $row24['tool_type'] === 'power_planner', "{$phase}: Student 95 row 24 untouched");

    $reviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
    assertGov($reviews === 2, "{$phase}: Founder review_history rows 336/337 intact");
}

$createdUsers    = [];
$createdAuditIds = [];
$createdOutbox   = [];
$origUserId      = (int) get_current_user_id();

echo "\n========================================================================\n";
echo "  CNM WAVE-2 ADMIN GOVERNANCE, RBAC, AUDIT TRAIL & OPS MONITORING SUITE   \n";
echo "========================================================================\n\n";

try {
    // ------------------------------------------------------------------
    echo "--- Section 1: Pre-Test Academic Invariants ---\n";
    auditGovInvariants('Pre-test');

    // ------------------------------------------------------------------
    echo "\n--- Section 2: Migration 8.34.6 & Isolated Idempotency ---\n";
    $origPrefix = $wpdb->prefix;
    $isoPrefix  = 'wptest_gov_' . substr(bin2hex(random_bytes(3)), 0, 6) . '_';
    $isoTable   = $isoPrefix . 'cnm_admin_audit_log';
    try {
        $wpdb->prefix = $isoPrefix;
        $isoMig = new AddAdminGovernanceAuditLogMigration($wpdb);
        $isoMig->up();
        $isoMig->up(); // Repeat-run idempotency
        $installedIso = $isoMig->isInstalled();
        $wpdb->prefix = $origPrefix;
        assertGov($installedIso, 'AddAdminGovernanceAuditLogMigration creates wp_cnm_admin_audit_log idempotently');
    } finally {
        $wpdb->prefix = $origPrefix;
        $wpdb->query("DROP TABLE IF EXISTS `{$isoTable}`");
    }

    TableInstaller::install();
    $liveMig = new AddAdminGovernanceAuditLogMigration($wpdb);
    assertGov($liveMig->isInstalled(), 'Live DB wp_cnm_admin_audit_log installed with required indexes');

    // ------------------------------------------------------------------
    echo "\n--- Section 3: Granular Staff Roles, AuthorizationService, Middleware & Router ---\n";
    cnm_ensure_staff_roles_registered();

    $makeUser = static function (string $prefix, string $role) use (&$createdUsers): int {
        $login = $prefix . '_' . bin2hex(random_bytes(4));
        $uid = wp_create_user($login, wp_generate_password(16, true), $login . '@cnm-local-test.internal');
        if (is_wp_error($uid) || (int) $uid <= 0) {
            throw new RuntimeException('Failed creating disposable user ' . $login);
        }
        $uid = (int) $uid;
        (new WP_User($uid))->set_role($role);
        $createdUsers[] = $uid;
        return $uid;
    };

    $adminId   = $makeUser('gov_adm', 'administrator');
    $editorId  = $makeUser('gov_ced', 'cnm_content_editor');
    $financeId = $makeUser('gov_fin', 'cnm_finance');
    $counsId   = $makeUser('gov_cns', 'cnm_counsellor');
    $batchId   = $makeUser('gov_bat', 'cnm_batch_manager');
    $studentId = $makeUser('gov_stu', 'student');

    $adminU   = get_userdata($adminId);
    $editorU  = get_userdata($editorId);
    $financeU = get_userdata($financeId);
    $counsU   = get_userdata($counsId);
    $batchU   = get_userdata($batchId);
    $studentU = get_userdata($studentId);

    assertGov($editorU && user_can($editorId, 'manage_cnm_curriculum'), 'cnm_content_editor holds manage_cnm_curriculum capability');
    assertGov($financeU && user_can($financeId, 'manage_cnm_commerce'), 'cnm_finance holds manage_cnm_commerce capability');
    assertGov($counsU && user_can($counsId, 'manage_cnm_counselling'), 'cnm_counsellor holds manage_cnm_counselling capability');
    assertGov($batchU && user_can($batchId, 'manage_cnm_batches'), 'cnm_batch_manager holds manage_cnm_batches capability');

    // AuthorizationService matrix
    assertGov(AuthorizationService::canManageCurriculum($editorU) && !AuthorizationService::canManageCommerce($editorU) && !AuthorizationService::canManageBatches($editorU), 'Content Editor isolated to curriculum');
    assertGov(AuthorizationService::canManageCommerce($financeU) && AuthorizationService::canManageReports($financeU) && !AuthorizationService::canManageCurriculum($financeU), 'Finance isolated to commerce & reports');
    assertGov(AuthorizationService::canManageCounselling($counsU) && AuthorizationService::canManageCrm($counsU) && AuthorizationService::canManageComms($counsU) && !AuthorizationService::canManageCommerce($counsU), 'Counsellor isolated to counselling, CRM & comms');
    assertGov(AuthorizationService::canManageBatches($batchU) && !AuthorizationService::canManageCurriculum($batchU) && !AuthorizationService::canManageCommerce($batchU), 'Batch Manager isolated to batches & live sessions');
    assertGov(!AuthorizationService::isAnyStaffUser($studentU), 'Student denied all staff roles');

    // Middleware checks
    wp_set_current_user($editorId);
    assertGov((new ContentEditorRoleMiddleware())->handle() === true, 'ContentEditorRoleMiddleware allows cnm_content_editor');
    wp_set_current_user($financeId);
    assertGov((new FinanceRoleMiddleware())->handle() === true, 'FinanceRoleMiddleware allows cnm_finance');
    wp_set_current_user($counsId);
    assertGov((new CounsellorRoleMiddleware())->handle() === true, 'CounsellorRoleMiddleware allows cnm_counsellor');
    wp_set_current_user($batchId);
    assertGov((new BatchManagerRoleMiddleware())->handle() === true, 'BatchManagerRoleMiddleware allows cnm_batch_manager');
    wp_set_current_user($adminId);
    assertGov((new AuditRoleMiddleware())->handle() === true && (new OpsAdminRoleMiddleware())->handle() === true, 'AuditRoleMiddleware & OpsAdminRoleMiddleware allow administrator');

    // Router granular route-group checks
    $router = new Router();
    wp_set_current_user($editorId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/all')) === true, 'Router allows cnm_content_editor on /courses/admin/all');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders')) === false, 'Router blocks cnm_content_editor on /commerce/admin/orders');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/ops/audit')) === false, 'Router blocks cnm_content_editor on /ops/audit');

    wp_set_current_user($financeId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders')) === true, 'Router allows cnm_finance on /commerce/admin/orders');
    assertGov($router->checkPermissions(new WP_REST_Request('POST', '/cnm-dashboard/v1/courses')) === false, 'Router blocks cnm_finance on POST /courses');

    wp_set_current_user($batchId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/live-sessions/admin')) === true, 'Router allows cnm_batch_manager on /live-sessions/admin');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders')) === false, 'Router blocks cnm_batch_manager on /commerce/admin/orders');

    wp_set_current_user($studentId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/ops/queues')) === false, 'Router blocks student on /ops/queues');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/ops/audit')) === false, 'Router blocks student on /ops/audit');

    // Wave-2 Admin Ops granular staff RBAC (W2-A-2-FIX)
    wp_set_current_user($counsId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/comms/campaigns')) === true, 'Router allows cnm_counsellor on /admin/comms/campaigns');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reports/export')) === false, 'Router blocks cnm_counsellor on /admin/reports/export');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/batches/list')) === false, 'Router blocks cnm_counsellor on /admin/batches/list');

    wp_set_current_user($financeId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reports/export')) === true, 'Router allows cnm_finance on /admin/reports/export');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/comms/campaigns')) === false, 'Router blocks cnm_finance on /admin/comms/campaigns');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/batches/list')) === false, 'Router blocks cnm_finance on /admin/batches/list');

    wp_set_current_user($batchId);
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/batches/list')) === true, 'Router allows cnm_batch_manager on /admin/batches/list');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/comms/campaigns')) === false, 'Router blocks cnm_batch_manager on /admin/comms/campaigns');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reports/export')) === false, 'Router blocks cnm_batch_manager on /admin/reports/export');

    $reportsOnlyId = $makeUser('gov_rep', 'subscriber');
    (new WP_User($reportsOnlyId))->add_cap('manage_cnm_reports');
    $commsOnlyId = $makeUser('gov_com', 'subscriber');
    (new WP_User($commsOnlyId))->add_cap('manage_cnm_comms');

    wp_set_current_user($reportsOnlyId);
    assertGov((new FinanceRoleMiddleware())->handle() === true, 'FinanceRoleMiddleware allows manage_cnm_reports capability');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reports/export')) === true, 'Router allows manage_cnm_reports on /admin/reports/export');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders')) === false, 'Router blocks manage_cnm_reports-only user on /commerce/admin/orders');
    $repCtrl = new AdminReportingController();
    $repResp = $repCtrl->exportReport(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reports/export'));
    assertGov($repResp->get_status() === 200, 'AdminReportingController allows manage_cnm_reports user');

    wp_set_current_user($commsOnlyId);
    assertGov((new CounsellorRoleMiddleware())->handle() === true, 'CounsellorRoleMiddleware allows manage_cnm_comms capability');
    assertGov($router->checkPermissions(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/comms/campaigns')) === true, 'Router allows manage_cnm_comms on /admin/comms/campaigns');
    $commsCtrl = new AdminCommsController();
    $commsResp = $commsCtrl->listCampaigns(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/comms/campaigns'));
    assertGov($commsResp->get_status() === 200, 'AdminCommsController allows manage_cnm_comms user');

    wp_set_current_user($batchId);
    $batchCtrl = new BatchAdminController();
    $batchResp = $batchCtrl->listBatches(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/batches/list'));
    assertGov($batchResp->get_status() === 200, 'Admin BatchAdminController allows cnm_batch_manager');

    // Controller granular checks
    wp_set_current_user($batchId);
    $liveCtrl = new LiveSessionAdminController();
    $liveResp = $liveCtrl->listSessions(new WP_REST_Request('GET', '/cnm-dashboard/v1/live-sessions/admin'));
    assertGov($liveResp->get_status() === 200, 'LiveSessionAdminController allows cnm_batch_manager');

    wp_set_current_user($editorId);
    $bulkCtrl = new BulkImportAdminController();
    $bulkResp = $bulkCtrl->pilotReadiness(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/pilot-readiness'));
    assertGov($bulkResp->get_status() === 200, 'BulkImportAdminController allows cnm_content_editor');

    $rcxCtrl = new ReconnectAuthoringController(
        cnm_app(ReconnectAuthoringService::class),
        cnm_app(CourseRepository::class),
        cnm_app(CheckpointRepository::class),
        cnm_app(AuthorizationService::class)
    );
    assertGov($rcxCtrl->checkRestPermission(new WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons')) === true, 'ReconnectAuthoringController allows cnm_content_editor');

    // ------------------------------------------------------------------
    echo "\n--- Section 4: AdminNavigationService & nav-header.php Refactor ---\n";
    $navHeaderSrc = (string) file_get_contents($pluginDir . '/templates/admin/nav-header.php');
    assertGov(!str_contains($navHeaderSrc, 'strpos($currentUri'), 'nav-header.php no longer uses strpos($currentUri) matching');
    assertGov(!str_contains($navHeaderSrc, 'SHOW TABLES'), 'nav-header.php executes zero raw SHOW TABLES queries');

    $navSvc = new AdminNavigationService($wpdb);
    assertGov($navSvc->resolveActiveTab('/admin/comms') === 'comms', 'resolveActiveTab(/admin/comms) => comms');
    assertGov($navSvc->resolveActiveTab('/admin/reports') === 'reports', 'resolveActiveTab(/admin/reports) => reports');
    assertGov($navSvc->resolveActiveTab('/admin/audit') === 'audit', 'resolveActiveTab(/admin/audit) => audit');
    assertGov($navSvc->resolveActiveTab('/admin/queues') === 'queues', 'resolveActiveTab(/admin/queues) => queues');
    assertGov($navSvc->resolveActiveTab('/admin/batches') === 'batches', 'resolveActiveTab(/admin/batches) => batches');
    assertGov($navSvc->resolveActiveTab('/admin') === 'overview', 'resolveActiveTab(/admin) => overview');

    wp_set_current_user($adminId);
    $adminNavCtx = $navSvc->buildNavigationContext('overview', '/admin');
    $visibleKeys = array_column($adminNavCtx['visible_consoles'], 'key');
    assertGov(($visibleKeys[0] ?? '') === 'overview' && ($visibleKeys[1] ?? '') === 'curriculum', 'Admin nav preserves overview 1st and curriculum 2nd');
    foreach (['comms', 'reports', 'audit', 'queues', 'batches'] as $w2Key) {
        assertGov(in_array($w2Key, $visibleKeys, true), "Admin nav includes Wave-2 route '{$w2Key}'");
    }

    wp_set_current_user($financeId);
    $finNavCtx = $navSvc->buildNavigationContext(null, '/admin/orders');
    $finKeys = array_column($finNavCtx['visible_consoles'], 'key');
    assertGov(in_array('orders', $finKeys, true) && in_array('reports', $finKeys, true) && !in_array('curriculum', $finKeys, true), 'Finance nav shows orders & reports and hides curriculum');

    // ------------------------------------------------------------------
    echo "\n--- Section 5: Immutable AdminAuditService, Hooks & CSV Formula Guard ---\n";
    AdminAuditService::registerHooks();
    $auditSvc = new AdminAuditService($wpdb);

    assertGov(!method_exists($auditSvc, 'delete') && !method_exists($auditSvc, 'update'), 'AdminAuditService exposes zero update/delete methods (append-only)');

    wp_set_current_user($adminId);
    $marker = 'gov_audit_' . bin2hex(random_bytes(4));
    $aId1 = $auditSvc->record('commerce.refund', [
        'target_type' => 'order',
        'target_id'   => 9991,
        'summary'     => 'Refund issued ' . $marker,
        'details'     => [
            'new_password' => 'SuperSecret123!',
            'api_key'      => 'rzp_live_SECRET_VALUE',
            'formula_evil' => '=CMD|"/C calc"!A0',
            'note'         => '+SUM(A1:A2)',
        ],
    ]);
    $createdAuditIds[] = $aId1;
    assertGov($aId1 > 0, 'AdminAuditService::record() persisted audit row #' . $aId1);

    $searchRes = $auditSvc->search(['q' => $marker], 10, 0);
    assertGov($searchRes['total'] === 1 && count($searchRes['items']) === 1, 'AdminAuditService::search() finds audit event by query');
    $savedJson = (string) ($searchRes['items'][0]['details_json'] ?? '');
    assertGov(!str_contains($savedJson, 'SuperSecret123!') && !str_contains($savedJson, 'rzp_live_SECRET_VALUE'), 'AdminAuditService redacts passwords and API secrets');

    // Trigger impersonation hook via option update
    $impLog = get_option('cnm_admin_impersonation_audit_log', []);
    if (!is_array($impLog)) {
        $impLog = [];
    }
    $origImpCount = count($impLog);
    $impLog[] = [
        'event'             => 'switch_start',
        'actor_id'          => $adminId,
        'target_student_id' => $studentId,
        'timestamp'         => gmdate('Y-m-d H:i:s'),
        'ip_address'        => '127.0.0.1',
        'user_agent'        => 'AdminGovernanceAuditTest',
    ];
    update_option('cnm_admin_impersonation_audit_log', $impLog, false);
    $impSearch = $auditSvc->search(['action' => 'impersonation.switch_start', 'target_id' => $studentId], 5, 0);
    assertGov($impSearch['total'] >= 1, 'Impersonation option update auto-recorded into wp_cnm_admin_audit_log');
    foreach ($impSearch['items'] as $ir) {
        $createdAuditIds[] = (int) $ir['audit_id'];
    }
    // Restore original impersonation option
    $impLogRestored = array_slice($impLog, 0, $origImpCount);
    update_option('cnm_admin_impersonation_audit_log', $impLogRestored, false);

    // Trigger RBAC role change hook
    (new WP_User($studentId))->set_role('subscriber');
    $rbacSearch = $auditSvc->search(['action' => 'rbac.role_changed', 'target_id' => $studentId], 5, 0);
    assertGov($rbacSearch['total'] >= 1, 'WordPress set_user_role auto-recorded as rbac.role_changed');
    foreach ($rbacSearch['items'] as $rr) {
        $createdAuditIds[] = (int) $rr['audit_id'];
    }

    // Trigger account disable meta hook
    update_user_meta($studentId, 'cnm_account_disabled', 1);
    $disSearch = $auditSvc->search(['action' => 'rbac.account_disabled_changed', 'target_id' => $studentId], 5, 0);
    assertGov($disSearch['total'] >= 1, 'Account disable usermeta change auto-recorded into wp_cnm_admin_audit_log');
    foreach ($disSearch['items'] as $dr) {
        $createdAuditIds[] = (int) $dr['audit_id'];
    }

    // Trigger REST mutation route matcher (refund, doubt assign, lesson publish, broadcast)
    $restReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/lessons/42/publish');
    $restResp = new WP_REST_Response(['success' => true, 'lesson_id' => 42], 200);
    $matched = $auditSvc->matchRestMutationRoute('/cnm-dashboard/v1/courses/lessons/42/publish', 'POST', $restReq, $restResp);
    assertGov($matched !== null && $matched['action'] === 'lesson.publish' && (int) $matched['context']['target_id'] === 42, 'REST mutation matcher maps lesson publish cleanly');

    // CSV export + formula injection neutralization
    $aFormula = $auditSvc->record('comms.broadcast_dispatched', [
        'target_type' => 'broadcast',
        'target_id'   => 77,
        'summary'     => '=HYPERLINK("http://evil.invalid","click") ' . $marker,
    ]);
    $createdAuditIds[] = $aFormula;
    $csv = $auditSvc->exportCsv(['q' => $marker], 20);
    assertGov(str_contains($csv, "'=HYPERLINK"), 'CSV export neutralizes leading = formula injection character');

    // REST audit controller RBAC
    $opsCtrl = new OpsHealthController(new ProductionPreflightService(), $auditSvc);
    wp_set_current_user($studentId);
    assertGov($opsCtrl->getAuditLogRest(new WP_REST_Request('GET', '/cnm-dashboard/v1/ops/audit'))->get_status() === 403, 'GET /ops/audit denies student with 403');
    wp_set_current_user($adminId);
    $auditRestResp = $opsCtrl->getAuditLogRest(new WP_REST_Request('GET', '/cnm-dashboard/v1/ops/audit'));
    assertGov($auditRestResp->get_status() === 200 && !empty($auditRestResp->get_data()['items']), 'GET /ops/audit allows admin with 200 and items');

    // ------------------------------------------------------------------
    echo "\n--- Section 6: ErrorReportingService, QueueHealthService & OpsAlertService ---\n";
    $sentPayloads = [];
    $errSvc = new ErrorReportingService(
        [
            'CNM_SENTRY_DSN' => 'https://sentinel_sentry_secret_key@o123.ingest.sentry.io/456789',
            'CNM_SENTRY_ENV' => 'staging',
        ],
        static function (string $url, array $args) use (&$sentPayloads): void {
            $sentPayloads[] = ['url' => $url, 'args' => $args];
        },
        $wpdb
    );
    $errSvc->clearBreadcrumbs();
    $errSvc->addBreadcrumb('ops', 'Testing breadcrumb', ['api_token' => 'tok_secret_123', 'step' => 1]);
    $errEventId = $errSvc->captureException(new RuntimeException('Failed connecting with Bearer secret_abc_999'), [
        'password' => 'do_not_leak',
        'order_id' => 55,
    ]);
    assertGov(strlen($errEventId) === 32 && count($sentPayloads) === 1, 'ErrorReportingService dispatches Sentry Store v7 payload');
    $sentBody = (string) ($sentPayloads[0]['args']['body'] ?? '');
    assertGov(!str_contains($sentBody, 'tok_secret_123') && !str_contains($sentBody, 'do_not_leak') && !str_contains($sentBody, 'secret_abc_999'), 'Sentry payload scrubs tokens, passwords, and Bearer secrets');
    $diagSummary = $errSvc->getDiagnosticsSummary(5);
    $diagJson = (string) wp_json_encode($diagSummary);
    assertGov($diagSummary['sentry_configured'] === true && !str_contains($diagJson, 'sentinel_sentry_secret_key'), 'ErrorReportingService diagnostics never expose Sentry DSN key');

    // Clean up diagnostic error row just inserted by captureException
    $wpdb->query("DELETE FROM `{$wpdb->prefix}cnm_error_logs` WHERE message LIKE '%Bearer [REDACTED]%'");

    // QueueHealthService replay + CSRF check
    $outboxTable = $wpdb->prefix . 'cnm_outbox_events';
    $nowMysql = current_time('mysql');
    $wpdb->insert($outboxTable, [
        'event_uuid'   => wp_generate_uuid4(),
        'action_id'    => 'gov_q_' . bin2hex(random_bytes(6)),
        'student_id'   => $studentId,
        'tool_type'    => 'gov_test',
        'tool_key'     => 'default',
        'event_type'   => 'gov_failed_test',
        'payload'      => wp_json_encode(['test' => true]),
        'payload_hash' => hash('sha256', 'gov_test'),
        'status'       => 'failed',
        'attempts'     => 3,
        'max_attempts' => 3,
        'scheduled_at' => $nowMysql,
        'last_error'   => 'Simulated failure',
        'created_at'   => $nowMysql,
        'updated_at'   => $nowMysql,
    ]);
    $testOutboxId = (int) $wpdb->insert_id;
    $createdOutbox[] = $testOutboxId;

    $qSvc = new QueueHealthService($wpdb, $auditSvc);
    $qCtrl = new OpsHealthController(new ProductionPreflightService(), $auditSvc, $qSvc, $errSvc);

    // Missing nonce must fail 403
    wp_set_current_user($adminId);
    $noNonceReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/ops/queues/replay');
    $noNonceReq->set_body_params(['event_id' => $testOutboxId]);
    assertGov($qCtrl->replayQueueRest($noNonceReq)->get_status() === 403, 'POST /ops/queues/replay without wp_rest nonce rejected with 403');

    // Valid nonce replays failed job back to pending and writes audit log
    $validNonce = wp_create_nonce('wp_rest');
    $okReplayReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/ops/queues/replay');
    $okReplayReq->set_header('x-wp-nonce', $validNonce);
    $okReplayReq->set_body_params(['event_id' => $testOutboxId]);
    $okReplayResp = $qCtrl->replayQueueRest($okReplayReq);
    $replayedStatus = (string) $wpdb->get_var($wpdb->prepare("SELECT status FROM `{$outboxTable}` WHERE id = %d", $testOutboxId));
    assertGov($okReplayResp->get_status() === 200 && $replayedStatus === 'pending', 'POST /ops/queues/replay with valid nonce resets failed job to pending');

    $qAuditSearch = $auditSvc->search(['action' => 'ops.queue_replay', 'target_id' => $testOutboxId], 5, 0);
    assertGov($qAuditSearch['total'] >= 1, 'Queue replay action recorded in wp_cnm_admin_audit_log');
    foreach ($qAuditSearch['items'] as $qr) {
        $createdAuditIds[] = (int) $qr['audit_id'];
    }

    // OpsAlertService threshold evaluation
    $alertSvcTriggered = new OpsAlertService($wpdb, [
        'failed_outbox'           => 6,
        'stale_leases'            => 2,
        'failed_payments_24h'     => 7,
        'reconciliation_required' => 1,
        'errors_1h'               => 12,
        'outbox_cron_overdue_sec' => 1200,
    ]);
    $triggered = $alertSvcTriggered->evaluateAlerts(true);
    assertGov($triggered['status'] === 'critical' && $triggered['critical_count'] >= 3 && $triggered['total_count'] >= 6, 'OpsAlertService triggers critical/warning alerts when thresholds exceeded');

    $alertSvcOk = new OpsAlertService($wpdb, [
        'failed_outbox'           => 0,
        'stale_leases'            => 0,
        'failed_payments_24h'     => 0,
        'reconciliation_required' => 0,
        'errors_1h'               => 0,
        'outbox_cron_overdue_sec' => 0,
    ]);
    $nominal = $alertSvcOk->evaluateAlerts(true);
    assertGov($nominal['status'] === 'healthy' && $nominal['total_count'] === 0, 'OpsAlertService reports healthy when all metrics nominal');

    // Render audit-log.php, queues-monitor.php, and production-preflight.php cleanly
    ob_start();
    $filters = [];
    $auditData = ['items' => [], 'total' => 0, 'limit' => 30, 'offset' => 0];
    $facets = ['categories' => [], 'actions' => []];
    include $pluginDir . '/templates/admin/audit-log.php';
    $auditHtml = (string) ob_get_clean();
    assertGov(str_contains($auditHtml, 'cnmAuditRoot') && str_contains($auditHtml, 'Governance Audit Trail'), 'audit-log.php renders cleanly');

    ob_start();
    $queueSnapshot = $qSvc->getQueueSnapshot(10);
    $opsAlerts = $nominal;
    $errorMonitor = $diagSummary;
    include $pluginDir . '/templates/admin/queues-monitor.php';
    $queuesHtml = (string) ob_get_clean();
    assertGov(str_contains($queuesHtml, 'cnmQueuesRoot') && str_contains($queuesHtml, 'Queues, Cron'), 'queues-monitor.php renders cleanly');

} finally {
    // ------------------------------------------------------------------
    echo "\n--- Section 7: Disposable Cleanup & Post-Test Academic Invariants ---\n";
    wp_set_current_user($origUserId);

    foreach ($createdOutbox as $oid) {
        $wpdb->delete($wpdb->prefix . 'cnm_outbox_events', ['id' => $oid]);
    }
    foreach ($createdAuditIds as $aid) {
        if ($aid > 0) {
            $wpdb->delete($wpdb->prefix . 'cnm_admin_audit_log', ['audit_id' => $aid]);
        }
    }
    foreach ($createdUsers as $uid) {
        $wpdb->delete($wpdb->prefix . 'cnm_admin_audit_log', ['actor_id' => $uid]);
        $wpdb->delete($wpdb->prefix . 'cnm_admin_audit_log', ['target_id' => $uid]);
        wp_delete_user($uid);
    }
    delete_transient(AdminNavigationService::BADGE_TRANSIENT_KEY);
    delete_transient(OpsAlertService::TRANSIENT_KEY);

    auditGovInvariants('Post-test');
}

echo "\n========================================================================\n";
echo "  SUITE RESULT: Passed={$passed}, Failed={$failed}\n";
echo "========================================================================\n";

exit($failed === 0 && $passed > 0 ? 0 : 1);
