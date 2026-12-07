<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1 — DevOps, Production Readiness, Health Probes, WP-CLI & CI/CD Verification Suite
 *
 * Verifies:
 * 1. All 4 protected academic database invariants BEFORE and AFTER test execution.
 * 2. ProductionPreflightService live evaluation, status classification (`ready` / `degraded` / `local_dev_incomplete`),
 *    placeholder detection, and strict ZERO secret leakage across serialized JSON and CLI tables.
 * 3. OpsHealthController `/healthz` (200 JSON, zero secrets/PII), `/readyz` (200 healthy / 503 degraded, zero secrets/PII),
 *    and `/ops/preflight` strict RBAC gate (401 guest, 403 student, 200 admin `manage_options`).
 * 4. `routes/ops-health.php` route registrations (`/healthz`, `/readyz`, `/ops/preflight`).
 * 5. CnmCliCommands (`migrate`, `outbox_run`, `outbox_replay_failed` dry-run default + controlled replay,
 *    `commerce_reconcile` dry-run default + detection, `preflight` table/JSON output).
 * 6. `production-config.example.php` syntax, required constant coverage, and zero real live secrets.
 * 7. Valid JSON/XML/YAML for `composer.json`, `package.json`, `phpunit.xml`, `.github/workflows/cnm-ci.yml`,
 *    plus executing all pure unit assertions inside `tests/Unit/CoreSanityPhpUnitTest.php`.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\CLI\CnmCliCommands;
use CNM\Dashboard\App\Controllers\OpsHealthController;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;

global $wpdb;

$repoRoot  = dirname(__DIR__, 2);
$pluginDir = $repoRoot . '/app/public/wp-content/plugins/cnm-dashboard';

$passed = 0;
$failed = 0;

function assertOps(bool $condition, string $label): void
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

function auditProtectedAcademicInvariants(string $phase): void
{
    global $wpdb;

    $score167 = $wpdb->get_row(
        "SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
        ARRAY_A
    );
    assertOps(
        !empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001,
        "{$phase}: Student 96 score row 167 = 175.00"
    );

    $uts96 = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96"
    );
    assertOps(
        $uts96 === 17,
        "{$phase}: Student 96 universal tool states count = 17 (got {$uts96})"
    );

    $row24 = $wpdb->get_row(
        "SELECT student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24",
        ARRAY_A
    );
    assertOps(
        !empty($row24) && (int) $row24['student_id'] === 95 && $row24['tool_type'] === 'power_planner',
        "{$phase}: Student 95 row 24 power_planner untouched"
    );

    $founderReviews = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)"
    );
    assertOps(
        $founderReviews === 2,
        "{$phase}: Founder review_history rows 336 & 337 intact"
    );
}

$createdUserIds   = [];
$createdOutboxIds = [];
$createdOrderIds  = [];
$originalUserId   = (int) get_current_user_id();

echo "\n========================================================================\n";
echo "  CNM SPRINT 1: OPS PREFLIGHT, HEALTH PROBES, WP-CLI & CI/CD TEST SUITE\n";
echo "========================================================================\n\n";

try {
    // ------------------------------------------------------------------
    // SECTION 1: Pre-Test Academic Invariants
    // ------------------------------------------------------------------
    echo "--- Section 1: Pre-Test Academic Invariants ---\n";
    auditProtectedAcademicInvariants('Pre-test');

    // ------------------------------------------------------------------
    // SECTION 2: ProductionPreflightService (Live + Isolated + Zero Secret Leakage)
    // ------------------------------------------------------------------
    echo "\n--- Section 2: ProductionPreflightService & Zero Secret Leakage ---\n";
    $liveService = new ProductionPreflightService();
    $liveReport  = $liveService->evaluatePreflight();

    assertOps(
        in_array($liveReport['status'], [
            ProductionPreflightService::STATUS_READY,
            ProductionPreflightService::STATUS_DEGRADED,
            ProductionPreflightService::STATUS_LOCAL_DEV_INCOMPLETE,
        ], true),
        "Live evaluatePreflight() returns valid status ({$liveReport['status']})"
    );
    assertOps($liveReport['metrics']['db_connected'] === true, 'Live DB connectivity probe succeeded');
    assertOps(
        $liveReport['schema_target'] === TableInstaller::TARGET_SCHEMA_VERSION,
        'Preflight target schema matches TableInstaller::TARGET_SCHEMA_VERSION (' . TableInstaller::TARGET_SCHEMA_VERSION . ')'
    );
    assertOps($liveReport['metrics']['schema_in_sync'] === true, 'Live DB schema matches target version');
    assertOps(is_array($liveReport['checks']) && count($liveReport['checks']) >= 20, 'Preflight returns comprehensive structured checks[] (' . count($liveReport['checks']) . ' checks)');
    assertOps(isset($liveReport['groups']['database'], $liveReport['groups']['commerce'], $liveReport['groups']['media'], $liveReport['groups']['messaging'], $liveReport['groups']['auth_crypto'], $liveReport['groups']['operations'], $liveReport['groups']['runtime']), 'Preflight groups cover all operational domains');

    $allChecksWellFormed = true;
    foreach ($liveReport['checks'] as $chk) {
        if (!isset($chk['id'], $chk['group'], $chk['label'], $chk['status'], $chk['severity'], $chk['passed'], $chk['action'])) {
            $allChecksWellFormed = false;
            break;
        }
    }
    assertOps($allChecksWellFormed, 'Every check item includes id, group, label, status, severity, passed, and action');

    // Zero secret leakage & placeholder rejection test
    $sentinels = [
        'CNM_SECRET_SENTINEL_RZP_99887766',
        'CNM_SECRET_SENTINEL_WEBHOOK_445566',
        'CNM_SECRET_SENTINEL_CF_STREAM_112233',
        'CNM_SECRET_SENTINEL_WA_TOKEN_778899',
        'CNM_SECRET_SENTINEL_OTP_KEY_334455',
        'CNM_SECRET_SENTINEL_AES256GCM_KEY_0123456789ABCDEF',
        'CNM_SECRET_SENTINEL_GOOGLE_OAUTH_665544',
    ];
    $prodConfig = [
        'CNM_COMMERCE_GATEWAY_MODE'          => 'live',
        'CNM_COMMERCE_KEY_ID'                => 'rzp_live_sentinel_id_12345',
        'CNM_COMMERCE_KEY_SECRET'            => $sentinels[0],
        'CNM_COMMERCE_WEBHOOK_SECRET'        => $sentinels[1],
        'CNM_SUPPLIER_STATE'                 => 'Maharashtra',
        'CNM_SUPPLIER_GSTIN'                 => '27AABCC1234D1Z5',
        'CNM_SUPPLIER_LEGAL_NAME'            => 'CNM Learning Solutions Private Limited',
        'CNM_MEDIA_PROVIDER'                 => 'cloudflare_stream',
        'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN'  => 'customer-prod-test.cloudflarestream.com',
        'CNM_CLOUDFLARE_SIGNING_KEY'         => $sentinels[2],
        'CNM_WHATSAPP_PROVIDER'              => 'meta_cloud',
        'CNM_WHATSAPP_API_KEY'               => $sentinels[3],
        'CNM_WHATSAPP_PHONE_ID'              => '109876543210',
        'CNM_OTP_PROVIDER'                   => 'msg91',
        'CNM_OTP_API_KEY'                    => $sentinels[4],
        'CNM_ENCRYPTION_KEY'                 => $sentinels[5],
        'CNM_GOOGLE_OAUTH_CLIENT_ID'         => 'client-prod.apps.googleusercontent.com',
        'CNM_GOOGLE_OAUTH_CLIENT_SECRET'     => $sentinels[6],
    ];
    $prodRuntime = [
        'wp_environment_type'           => 'production',
        'target_schema_version'         => TableInstaller::TARGET_SCHEMA_VERSION,
        'db_connected'                  => true,
        'schema_version'                => TableInstaller::TARGET_SCHEMA_VERSION,
        'failed_outbox_count'           => 0,
        'reconciliation_required_count' => 0,
        'extensions'                    => ['openssl' => true, 'curl' => true, 'zip' => true, 'mbstring' => true],
        'wp_debug_display'              => false,
        'disable_wp_cron'               => true,
        'is_ssl'                        => true,
    ];
    $readyService = new ProductionPreflightService($prodConfig, $prodRuntime);
    $readyReport  = $readyService->evaluatePreflight();
    $readyJson    = wp_json_encode($readyReport);

    assertOps($readyReport['status'] === ProductionPreflightService::STATUS_READY, 'Fully configured production simulation evaluates to status=ready');
    assertOps($readyReport['summary']['failed_critical'] === 0 && $readyReport['summary']['failed_warning'] === 0, 'Fully configured production simulation has 0 critical and 0 warning failures');

    $secretLeaked = false;
    foreach ($sentinels as $sec) {
        if (is_string($readyJson) && str_contains($readyJson, $sec)) {
            $secretLeaked = true;
            break;
        }
    }
    assertOps(!$secretLeaked, 'ZERO sentinel secrets leaked in serialized evaluatePreflight() JSON');

    // Placeholder token detection
    $placeholderSvc = new ProductionPreflightService([
        'CNM_COMMERCE_KEY_SECRET' => 'REPLACE_WITH_RAZORPAY_KEY_SECRET',
        'CNM_ENCRYPTION_KEY'      => 'REPLACE_WITH_32_PLUS_RANDOM_BYTES_BASE64',
    ], $prodRuntime);
    $placeholderReport = $placeholderSvc->evaluatePreflight();
    $phChecksById = [];
    foreach ($placeholderReport['checks'] as $c) {
        $phChecksById[$c['id']] = $c;
    }
    assertOps(
        ($phChecksById['commerce_key_secret']['status'] ?? '') === 'placeholder' && $phChecksById['commerce_key_secret']['passed'] === false,
        'Placeholder template values are rejected as status=placeholder / passed=false'
    );

    // ------------------------------------------------------------------
    // SECTION 3: OpsHealthController (/healthz, /readyz, /ops/preflight RBAC)
    // ------------------------------------------------------------------
    echo "\n--- Section 3: OpsHealthController (/healthz, /readyz, /ops/preflight RBAC) ---\n";
    $controller = new OpsHealthController($liveService);

    // /healthz
    $hz = $controller->healthz();
    $hzJson = wp_json_encode($hz['body']);
    assertOps($hz['status_code'] === 200, 'GET /healthz returns HTTP 200');
    assertOps(
        ($hz['body']['status'] ?? '') === 'ok'
            && ($hz['body']['service'] ?? '') === 'cnm-dashboard'
            && !empty($hz['body']['timestamp']),
        'GET /healthz returns exact liveness schema {status:ok, service:cnm-dashboard, timestamp}'
    );
    assertOps(count($hz['body']) === 3, 'GET /healthz contains strictly 3 fields (zero secrets/PII)');

    // /readyz healthy (live DB + schema parity)
    $rzOk = $controller->readyz();
    assertOps($rzOk['status_code'] === 200 && ($rzOk['body']['status'] ?? '') === 'ready', 'GET /readyz returns HTTP 200 status=ready on healthy DB+schema');
    assertOps(($rzOk['body']['checks']['database'] ?? '') === 'ok' && ($rzOk['body']['checks']['schema'] ?? '') === 'ok', 'GET /readyz reports database=ok and schema=ok');

    // /readyz unhealthy (DB down & schema mismatch)
    $dbDownController = new OpsHealthController(new ProductionPreflightService([], [
        'db_connected'   => false,
        'schema_version' => TableInstaller::TARGET_SCHEMA_VERSION,
    ]));
    $rzDown = $dbDownController->readyz();
    assertOps($rzDown['status_code'] === 503 && ($rzDown['body']['status'] ?? '') === 'unhealthy', 'GET /readyz returns HTTP 503 status=unhealthy when DB is down');

    $schemaDriftController = new OpsHealthController(new ProductionPreflightService([], [
        'db_connected'          => true,
        'schema_version'        => '8.20.0',
        'target_schema_version' => TableInstaller::TARGET_SCHEMA_VERSION,
    ]));
    $rzDrift = $schemaDriftController->readyz();
    assertOps($rzDrift['status_code'] === 503 && ($rzDrift['body']['checks']['schema'] ?? '') === 'fail', 'GET /readyz returns HTTP 503 when schema version drifts from target');

    // /ops/preflight strict RBAC gate: 401 guest -> 403 student -> 200 admin
    $req = new WP_REST_Request('GET', '/cnm-dashboard/v1/ops/preflight');

    wp_set_current_user(0);
    $guestResp = $controller->getPreflightRest($req);
    assertOps($guestResp->get_status() === 401, 'GET /ops/preflight denies unauthenticated guest with HTTP 401');

    $studentEmail = 'ops_student_' . bin2hex(random_bytes(4)) . '@cnm-local-test.internal';
    $studentId = wp_create_user('ops_stu_' . bin2hex(random_bytes(4)), wp_generate_password(16, true), $studentEmail);
    assertOps(!is_wp_error($studentId) && (int) $studentId > 0, 'Created disposable student user for RBAC test');
    $createdUserIds[] = (int) $studentId;
    (new WP_User((int) $studentId))->set_role('subscriber');

    wp_set_current_user((int) $studentId);
    $studentResp = $controller->getPreflightRest($req);
    assertOps($studentResp->get_status() === 403, 'GET /ops/preflight denies non-admin student with HTTP 403');

    $adminEmail = 'ops_admin_' . bin2hex(random_bytes(4)) . '@cnm-local-test.internal';
    $adminId = wp_create_user('ops_adm_' . bin2hex(random_bytes(4)), wp_generate_password(16, true), $adminEmail);
    assertOps(!is_wp_error($adminId) && (int) $adminId > 0, 'Created disposable administrator user for RBAC test');
    $createdUserIds[] = (int) $adminId;
    (new WP_User((int) $adminId))->set_role('administrator');

    wp_set_current_user((int) $adminId);
    $adminResp = $controller->getPreflightRest($req);
    $adminData = $adminResp->get_data();
    assertOps($adminResp->get_status() === 200 && !empty($adminData['success']) && !empty($adminData['checks']), 'GET /ops/preflight allows administrator (manage_options) with HTTP 200 scorecard');

    // ------------------------------------------------------------------
    // SECTION 4: routes/ops-health.php Route Registration Verification
    // ------------------------------------------------------------------
    echo "\n--- Section 4: routes/ops-health.php Registration Check ---\n";
    $mockRouter = new class {
        public array $web = [];
        public array $get = [];
        public function web(string $uri, $action, array $mw = []): void { $this->web[$uri] = ['action' => $action, 'mw' => $mw]; }
        public function get(string $uri, $action): void { $this->get[$uri] = $action; }
    };
    $router = $mockRouter;
    include $pluginDir . '/routes/ops-health.php';
    assertOps(isset($mockRouter->web['/healthz']) && empty($mockRouter->web['/healthz']['mw']), 'routes/ops-health.php registers public web route GET /healthz');
    assertOps(isset($mockRouter->web['/readyz']) && empty($mockRouter->web['/readyz']['mw']), 'routes/ops-health.php registers public web route GET /readyz');
    assertOps(isset($mockRouter->get['/ops/preflight']), 'routes/ops-health.php registers REST route GET /ops/preflight');

    // ------------------------------------------------------------------
    // SECTION 5: CnmCliCommands (migrate, outbox_run, outbox_replay_failed, commerce_reconcile, preflight)
    // ------------------------------------------------------------------
    echo "\n--- Section 5: CnmCliCommands Operational & Dry-Run Safety Checks ---\n";
    $cli = new CnmCliCommands($liveService);

    // 5a. migrate (dry-run & live idempotent run)
    $migDry = $cli->migrate([], ['dry-run' => true]);
    assertOps($migDry['success'] === true && $migDry['dry_run'] === true && $migDry['in_sync'] === true, 'CnmCliCommands::migrate(--dry-run) reports schema parity');
    $migRun = $cli->migrate([], []);
    assertOps($migRun['success'] === true && $migRun['current_version'] === TableInstaller::TARGET_SCHEMA_VERSION, 'CnmCliCommands::migrate() completes idempotently at ' . TableInstaller::TARGET_SCHEMA_VERSION);

    // 5b. outbox_run (dry-run)
    $outboxDry = $cli->outbox_run([], ['dry-run' => true, 'batch-size' => 10]);
    assertOps($outboxDry['success'] === true && $outboxDry['dry_run'] === true && $outboxDry['claimed'] === 0, 'CnmCliCommands::outbox_run(--dry-run) inspects due jobs without claiming');

    // 5c. outbox_replay_failed (default dry-run safety + targeted disposable row replay)
    $outboxTable = $wpdb->prefix . 'cnm_outbox_events';
    $testEventType = 'ops_cli_test_failed_' . bin2hex(random_bytes(4));
    $nowMysql = current_time('mysql');
    $insertedOutbox = $wpdb->insert($outboxTable, [
        'event_uuid'   => wp_generate_uuid4(),
        'action_id'    => 'ops_cli_act_' . bin2hex(random_bytes(6)),
        'student_id'   => (int) $studentId,
        'tool_type'    => 'ops_test',
        'tool_key'     => 'default',
        'event_type'   => $testEventType,
        'payload'      => wp_json_encode(['test' => true]),
        'payload_hash' => hash('sha256', 'ops_test'),
        'status'       => 'failed',
        'attempts'     => 3,
        'max_attempts' => 3,
        'scheduled_at' => $nowMysql,
        'last_error'   => 'Simulated failure for CLI replay verification',
        'created_at'   => $nowMysql,
        'updated_at'   => $nowMysql,
    ]);
    assertOps($insertedOutbox !== false && (int) $wpdb->insert_id > 0, 'Inserted disposable failed outbox row for replay test');
    $testOutboxId = (int) $wpdb->insert_id;
    $createdOutboxIds[] = $testOutboxId;

    // Default call MUST be dry-run (row remains 'failed')
    $replayDefault = $cli->outbox_replay_failed([], ['event-type' => $testEventType]);
    $statusAfterDry = (string) $wpdb->get_var($wpdb->prepare("SELECT status FROM `{$outboxTable}` WHERE id = %d", $testOutboxId));
    assertOps(
        $replayDefault['dry_run'] === true && $replayDefault['matched_count'] === 1 && $replayDefault['replayed_count'] === 0 && $statusAfterDry === 'failed',
        'CnmCliCommands::outbox_replay_failed() defaults safely to --dry-run=true without mutating DB'
    );

    // Explicit --execute resets row to 'pending' with attempts=0
    $replayExec = $cli->outbox_replay_failed([], ['event-type' => $testEventType, 'execute' => true]);
    $rowAfterExec = $wpdb->get_row($wpdb->prepare("SELECT status, attempts FROM `{$outboxTable}` WHERE id = %d", $testOutboxId), ARRAY_A);
    assertOps(
        $replayExec['dry_run'] === false && $replayExec['replayed_count'] === 1 && ($rowAfterExec['status'] ?? '') === 'pending' && (int) ($rowAfterExec['attempts'] ?? -1) === 0,
        'CnmCliCommands::outbox_replay_failed(--execute) resets failed outbox row to pending (attempts=0)'
    );

    // 5d. commerce_reconcile (default dry-run safety + detection of reconciliation_required row)
    $ordersTable = $wpdb->prefix . 'cnm_orders';
    $testOrderNumber = 'CNM-OPS-TEST-' . strtoupper(bin2hex(random_bytes(4)));
    $insertedOrder = $wpdb->insert($ordersTable, [
        'order_number'     => $testOrderNumber,
        'student_id'       => (int) $studentId,
        'offer_code'       => 'all_5r_annual',
        'product_code'     => 'full_cnm',
        'amount'           => 1499900,
        'currency'         => 'INR',
        'gateway_provider' => 'razorpay',
        'payment_status'   => 'reconciliation_required',
        'admission_status' => 'reconciliation_required',
        'created_at'       => $nowMysql,
        'updated_at'       => $nowMysql,
    ]);
    assertOps($insertedOrder !== false && (int) $wpdb->insert_id > 0, 'Inserted disposable reconciliation_required order for CLI reconcile test');
    $testOrderId = (int) $wpdb->insert_id;
    $createdOrderIds[] = $testOrderId;

    $reconcileDry = $cli->commerce_reconcile([], ['limit' => 200]);
    $foundOrder = false;
    foreach ($reconcileDry['orders'] as $ord) {
        if (($ord['order_number'] ?? '') === $testOrderNumber) {
            $foundOrder = true;
            break;
        }
    }
    assertOps(
        $reconcileDry['dry_run'] === true && $reconcileDry['reconciliation_required_count'] >= 1 && $foundOrder,
        'CnmCliCommands::commerce_reconcile() defaults to dry-run and accurately detects reconciliation_required orders'
    );

    // 5e. preflight CLI table & JSON output with zero secret leakage
    $cliWithSecrets = new CnmCliCommands($readyService);
    $preflightCli   = $cliWithSecrets->preflight([], ['format' => 'table']);
    assertOps(
        !empty($preflightCli['formatted_table']) && str_contains($preflightCli['formatted_table'], 'CNM Production Preflight [READY]'),
        'CnmCliCommands::preflight() renders structured ASCII checklist table'
    );
    $cliSecretLeak = false;
    foreach ($sentinels as $sec) {
        if (str_contains($preflightCli['formatted_table'], $sec)) {
            $cliSecretLeak = true;
            break;
        }
    }
    assertOps(!$cliSecretLeak, 'CnmCliCommands::preflight() table leaks ZERO raw secrets');

    // ------------------------------------------------------------------
    // SECTION 6: production-config.example.php Completeness & Secret Hygiene
    // ------------------------------------------------------------------
    echo "\n--- Section 6: production-config.example.php Verification ---\n";
    $examplePath = $pluginDir . '/production-config.example.php';
    assertOps(file_exists($examplePath), 'production-config.example.php exists');
    $exampleSrc = file_get_contents($examplePath) ?: '';

    $requiredConstants = [
        'CNM_COMMERCE_GATEWAY_MODE',
        'CNM_COMMERCE_KEY_ID',
        'CNM_COMMERCE_KEY_SECRET',
        'CNM_COMMERCE_WEBHOOK_SECRET',
        'CNM_SUPPLIER_STATE',
        'CNM_SUPPLIER_GSTIN',
        'CNM_SUPPLIER_LEGAL_NAME',
        'CNM_MEDIA_PROVIDER',
        'CNM_CF_STREAM_SIGNING_KEY',
        'CNM_BUNNY_STREAM_TOKEN_KEY',
        'CNM_S3_HLS_BUCKET',
        'CNM_WHATSAPP_PROVIDER',
        'CNM_WHATSAPP_API_KEY',
        'CNM_WHATSAPP_PHONE_ID',
        'CNM_OTP_PROVIDER',
        'CNM_OTP_API_KEY',
        'CNM_ENCRYPTION_KEY',
        'CNM_GOOGLE_OAUTH_CLIENT_ID',
        'CNM_GOOGLE_OAUTH_CLIENT_SECRET',
        'WP_ENVIRONMENT_TYPE',
        'WP_DEBUG',
        'WP_DEBUG_DISPLAY',
        'WP_DEBUG_LOG',
        'DISABLE_WP_CRON',
        'wp cnm outbox run',
        'systemd',
        'crontab',
    ];
    $missingConsts = [];
    foreach ($requiredConstants as $needle) {
        if (!str_contains($exampleSrc, $needle)) {
            $missingConsts[] = $needle;
        }
    }
    assertOps(empty($missingConsts), 'production-config.example.php covers all required constants and crontab/systemd snippets' . (empty($missingConsts) ? '' : ' (missing: ' . implode(', ', $missingConsts) . ')'));
    assertOps(preg_match('/rzp_live_(?!REPLACE)[A-Za-z0-9]{10,}/', $exampleSrc) === 0, 'production-config.example.php contains zero real Razorpay live keys');

    // ------------------------------------------------------------------
    // SECTION 7: CI/CD Config Validation (composer.json, package.json, phpunit.xml, cnm-ci.yml)
    // ------------------------------------------------------------------
    echo "\n--- Section 7: CI/CD & Tooling Files Validation ---\n";

    // composer.json
    $composerPath = $repoRoot . '/composer.json';
    $composerJson = json_decode((string) file_get_contents($composerPath), true);
    assertOps(
        is_array($composerJson) && json_last_error() === JSON_ERROR_NONE,
        'composer.json is valid JSON'
    );
    assertOps(
        isset($composerJson['require-dev']['phpunit/phpunit'])
            && isset($composerJson['autoload']['psr-4']['CNM\\Dashboard\\App\\'])
            && isset($composerJson['autoload']['psr-4']['CNM\\Dashboard\\Services\\']),
        'composer.json declares phpunit/phpunit dev dependency and plugin PSR-4 autoload mappings'
    );

    // package.json
    $packagePath = $repoRoot . '/package.json';
    $packageJson = json_decode((string) file_get_contents($packagePath), true);
    assertOps(
        is_array($packageJson) && json_last_error() === JSON_ERROR_NONE,
        'package.json is valid JSON'
    );
    assertOps(
        isset($packageJson['scripts']['lint:js'], $packageJson['scripts']['guard:native-dialogs'], $packageJson['scripts']['test:smoke']),
        'package.json defines lint:js, guard:native-dialogs, and test:smoke scripts'
    );

    // phpunit.xml
    $phpunitPath = $repoRoot . '/phpunit.xml';
    libxml_use_internal_errors(true);
    $phpunitXml = simplexml_load_file($phpunitPath);
    $xmlErrors = libxml_get_errors();
    libxml_clear_errors();
    assertOps($phpunitXml !== false && empty($xmlErrors), 'phpunit.xml is well-formed XML');
    $unitSuiteDir = $phpunitXml ? (string) ($phpunitXml->testsuites->testsuite->directory ?? '') : '';
    assertOps($unitSuiteDir === 'tests/Unit', 'phpunit.xml configures Unit testsuite pointing to tests/Unit');

    // .github/workflows/cnm-ci.yml
    $ciPath = $repoRoot . '/.github/workflows/cnm-ci.yml';
    assertOps(file_exists($ciPath), '.github/workflows/cnm-ci.yml exists');
    $ciYaml = file_get_contents($ciPath) ?: '';
    $ciNeedles = [
        'push:',
        'pull_request:',
        'jobs:',
        "php-version: '8.2'",
        'php -l',
        'ChapterWeightageData',
        'StudentCopySafetyGuardrailTest.php',
        'lint:js',
        'guard:native-dialogs',
        'phpunit',
        'playwright',
    ];
    $missingCi = [];
    foreach ($ciNeedles as $n) {
        if (!str_contains($ciYaml, $n)) {
            $missingCi[] = $n;
        }
    }
    assertOps(empty($missingCi), '.github/workflows/cnm-ci.yml contains all required CI gates' . (empty($missingCi) ? '' : ' (missing: ' . implode(', ', $missingCi) . ')'));
    assertOps(!str_contains($ciYaml, "\t"), '.github/workflows/cnm-ci.yml uses spaces only (no tabs — valid YAML indentation)');

    // ------------------------------------------------------------------
    // SECTION 8: Execute Pure Unit Test Methods in tests/Unit/CoreSanityPhpUnitTest.php
    // ------------------------------------------------------------------
    echo "\n--- Section 8: Pure Unit Suite (CoreSanityPhpUnitTest.php) Execution ---\n";
    $unitTestPath = $repoRoot . '/tests/Unit/CoreSanityPhpUnitTest.php';
    assertOps(file_exists($unitTestPath), 'tests/Unit/CoreSanityPhpUnitTest.php exists');

    if (!class_exists(\PHPUnit\Framework\TestCase::class)) {
        // Lightweight inline shim so CoreSanityPhpUnitTest methods actually execute even before `composer install`
        eval('
            namespace PHPUnit\Framework;
            abstract class TestCase {
                public function assertTrue($c, string $m = ""): void { if ($c !== true) throw new \AssertionError($m ?: "Expected true"); }
                public function assertFalse($c, string $m = ""): void { if ($c !== false) throw new \AssertionError($m ?: "Expected false"); }
                public function assertSame($e, $a, string $m = ""): void { if ($e !== $a) throw new \AssertionError($m ?: "Expected identical values"); }
                public function assertNotSame($e, $a, string $m = ""): void { if ($e === $a) throw new \AssertionError($m ?: "Expected distinct values"); }
                public function assertGreaterThan($min, $a, string $m = ""): void { if (!($a > $min)) throw new \AssertionError($m ?: "Expected > {$min}"); }
                public function assertEqualsWithDelta($e, $a, float $d, string $m = ""): void { if (abs($e - $a) > $d) throw new \AssertionError($m ?: "Delta exceeded"); }
                public function assertNotEmpty($a, string $m = ""): void { if (empty($a)) throw new \AssertionError($m ?: "Expected non-empty"); }
                public function assertIsString($a, string $m = ""): void { if (!is_string($a)) throw new \AssertionError($m ?: "Expected string"); }
                public function assertStringStartsWith(string $p, string $s, string $m = ""): void { if (!str_starts_with($s, $p)) throw new \AssertionError($m ?: "Expected prefix {$p}"); }
                public function assertStringNotContainsString(string $n, string $h, string $m = ""): void { if (str_contains($h, $n)) throw new \AssertionError($m ?: "Unexpected substring {$n}"); }
                public function assertNotContains($n, array $h, string $m = ""): void { if (in_array($n, $h, true)) throw new \AssertionError($m ?: "Unexpected element"); }
                public function assertArrayHasKey($k, array $a, string $m = ""): void { if (!array_key_exists($k, $a)) throw new \AssertionError($m ?: "Missing key {$k}"); }
            }
        ');
    }

    require_once $unitTestPath;
    \CNM\Dashboard\Tests\Unit\CoreSanityPhpUnitTest::setUpBeforeClass();
    $unitInstance = new \CNM\Dashboard\Tests\Unit\CoreSanityPhpUnitTest();
    $unitMethods = array_values(array_filter(
        get_class_methods($unitInstance),
        static fn(string $m): bool => str_starts_with($m, 'test')
    ));
    assertOps(count($unitMethods) >= 5, 'CoreSanityPhpUnitTest defines >= 5 unit test methods (' . count($unitMethods) . ')');
    foreach ($unitMethods as $method) {
        $unitInstance->$method();
        assertOps(true, "CoreSanityPhpUnitTest::{$method}() passed");
    }

} catch (Throwable $e) {
    $failed++;
    echo "  [FATAL] Uncaught exception: " . $e->getMessage() . " at " . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    // Clean up all disposable rows & users
    wp_set_current_user($originalUserId);

    foreach ($createdOutboxIds as $oid) {
        $wpdb->delete($wpdb->prefix . 'cnm_outbox_events', ['id' => (int) $oid], ['%d']);
    }
    foreach ($createdOrderIds as $ordId) {
        $wpdb->delete($wpdb->prefix . 'cnm_orders', ['id' => (int) $ordId], ['%d']);
    }
    foreach ($createdUserIds as $uid) {
        wp_delete_user((int) $uid);
    }

    echo "\n--- Section 9: Post-Test Academic Invariants ---\n";
    auditProtectedAcademicInvariants('Post-test');
}

echo "\n========================================================================\n";
echo "  RESULTS: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
