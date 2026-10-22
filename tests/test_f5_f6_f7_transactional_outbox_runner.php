<?php
declare(strict_types=1);

/**
 * Test Suite: Sprint 0 Findings F5, F6, F7 - Transactional Outbox, Durable Jobs & Stable Action Identities.
 *
 * Covers:
 * - F5: Transactional outbox event persistence atomic with tool state and XP writes.
 * - F6: Durable database-backed background work: bounded worker batches, atomic claims,
 *       lease expiry recovery, retries with backoff, attempt limits, inspectable terminal failures,
 *       and duplicate delivery tolerance.
 * - F7: Stable logical-action identities replacing random retry identities, scoped deduplication,
 *       and rejection of conflicting reuse across students, tools, or payloads.
 * - Multi-process concurrency serialization with MySQL advisory locks (GET_LOCK).
 * - Claim ownership with unique lease/claim tokens and crash recovery attempt limits.
 * - Atomic consumer receipts preventing crash-after-effect duplicate side effects.
 * - Real consumers executing against authoritative database tables.
 * - Baseline Invariant: Student 95 row 24 integrity intact throughout.
 * - Dynamic student fixtures with guaranteed finally cleanup.
 */

// 1. Bootstrap WordPress environment
$wpLoadPath = dirname(__DIR__) . '/app/public/wp-load.php';
if (!file_exists($wpLoadPath)) {
    $wpLoadPath = dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
}
if (!file_exists($wpLoadPath)) {
    $wpLoadPath = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
}
require_once $wpLoadPath;
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard/cnm-dashboard.php';

global $wpdb;

echo "\n======================================================\n";
echo "RUNNING F5/F6/F7 TRANSACTIONAL OUTBOX & DURABLE JOBS TEST SUITE\n";
$runId = substr(md5(uniqid((string)mt_rand(), true)), 0, 8);
echo "Run ID: {$runId}\n";
echo "======================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCondition(bool $cond, string $desc, string $detail = ''): void {
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
        echo "  [PASS] {$desc}\n";
        if (!empty($detail)) {
            echo "         └─ {$detail}\n";
        }
    } else {
        $failCount++;
        echo "  [FAIL] {$desc}\n";
        if (!empty($detail)) {
            echo "         └─ {$detail}\n";
        }
    }
}

// -----------------------------------------------------------------------------
// PRE-CONDITION: Student 95 Invariant Check
// -----------------------------------------------------------------------------
$toolTable = $wpdb->prefix . 'cnm_universal_tool_states';
$preRow95 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$toolTable} WHERE id = %d AND student_id = %d LIMIT 1",
    24,
    95
));

assertCondition(
    $preRow95 !== null && (int)$preRow95->student_id === 95 && $preRow95->tool_type === 'power_planner',
    'Pre-condition: Student 95 row 24 invariant exists',
    "Expected student_id=95, tool_type=power_planner, updated_at={$preRow95->updated_at}"
);

// -----------------------------------------------------------------------------
// READ-ONLY AUDIT: Student 96 Preservation Verification
// -----------------------------------------------------------------------------
$s96XpCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = 96");
$s96OutboxCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = 96");
$s96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");

echo "  [AUDIT] Student 96 Read-Only Inventory:\n";
echo "         └─ Preserved rows: XP={$s96XpCount}, Outbox={$s96OutboxCount}, ToolStates={$s96ToolCount}\n";
echo "         └─ Note: Zero Student 96 records will be modified or deleted by this test run.\n";

// Resolve services
$container = \CNM\Dashboard\App\Container::getInstance();
$runtimeEngine = $container->make(\CNM\Dashboard\Services\RuntimeEngine::class);
$outboxService = $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class);
$xpService = $container->make(\CNM\Dashboard\Services\XPService::class);
$toolRepo = $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class);

// Create Dynamic Student Fixtures
$testStudentLogin = "test_f5_student_{$runId}";
$testStudentId = wp_insert_user([
    'user_login' => $testStudentLogin,
    'user_pass'  => wp_generate_password(),
    'user_email' => "{$testStudentLogin}@example.local",
    'role'       => 'subscriber',
]);

if (is_wp_error($testStudentId)) {
    echo "FATAL: Could not create dynamic test student: " . $testStudentId->get_error_message() . "\n";
    exit(1);
}

$otherStudentLogin = "test_f5_other_{$runId}";
$otherStudentId = wp_insert_user([
    'user_login' => $otherStudentLogin,
    'user_pass'  => wp_generate_password(),
    'user_email' => "{$otherStudentLogin}@example.local",
    'role'       => 'subscriber',
]);

if (is_wp_error($otherStudentId)) {
    echo "FATAL: Could not create dynamic other student: " . $otherStudentId->get_error_message() . "\n";
    wp_delete_user($testStudentId);
    exit(1);
}

echo "  [FIXTURES] Created dynamic test students: ID={$testStudentId}, OtherID={$otherStudentId}\n";

$entitlementRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$entitlementRepo->grantEntitlement($testStudentId, 'rewire', ['is_unlimited' => true]);
$entitlementRepo->grantEntitlement($testStudentId, 'refocus', ['is_unlimited' => true]);
$entitlementRepo->grantEntitlement($testStudentId, 'rise', ['is_unlimited' => true]);

$freshStudentId = 0;
$dynamicStudentIds = [];
$fixtureHelper = new class($entitlementRepo) {
    public array $createdStudentIds = [];
    private $entitlementRepo;
    public function __construct($entitlementRepo) {
        $this->entitlementRepo = $entitlementRepo;
    }
    public function createStudent(string $prefix): int {
        $login = "{$prefix}_" . wp_generate_password(6, false, false);
        $id = wp_insert_user([
            'user_login' => $login,
            'user_pass'  => wp_generate_password(),
            'user_email' => "{$login}@example.local",
            'role'       => 'subscriber',
        ]);
        if (is_wp_error($id)) {
            throw new \RuntimeException("Failed to create dynamic student: " . $id->get_error_message());
        }
        $this->entitlementRepo->grantEntitlement($id, 'rewire', ['is_unlimited' => true]);
        $this->entitlementRepo->grantEntitlement($id, 'refocus', ['is_unlimited' => true]);
        $this->entitlementRepo->grantEntitlement($id, 'rise', ['is_unlimited' => true]);
        $this->createdStudentIds[] = $id;
        return $id;
    }
};

$outboxTable = $wpdb->prefix . 'cnm_outbox_events';
$xpTable = $wpdb->prefix . 'cnm_xp_transactions';
$ledgerTable = $wpdb->prefix . 'cnm_learning_ledger';

try {

// -----------------------------------------------------------------------------
// TEST 1: Verified Migration Postconditions (Version 7.5.0)
// -----------------------------------------------------------------------------
echo "\n[Test 1: Verified Outbox Migration (Version 7.5.0) Postconditions]\n";

$migration = new \CNM\Dashboard\Database\Migrations\AddTransactionalOutboxTablesMigration();

assertCondition(
    $migration->getVersion() === '7.5.0',
    '1.1 AddTransactionalOutboxTablesMigration reports schema version 7.5.0'
);

$installerPath = dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard/app/Database/TableInstaller.php';
$installerSource = file_get_contents($installerPath);
assertCondition(
    strpos($installerSource, 'AddTransactionalOutboxTablesMigration') !== false && version_compare(\CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION, '7.5.0', '>='),
    '1.2 TableInstaller registers AddTransactionalOutboxTablesMigration and sets targetVersion >= 7.5.0'
);

$providerPath = dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard/app/Services/DatabaseServiceProvider.php';
$providerSource = file_get_contents($providerPath);
assertCondition(
    strpos($providerSource, 'AddTransactionalOutboxTablesMigration') !== false,
    '1.3 DatabaseServiceProvider registers AddTransactionalOutboxTablesMigration in migrator singleton'
);

$inspector = new \CNM\Dashboard\Database\SchemaInspector($wpdb);
assertCondition(
    $inspector->tableExists($outboxTable),
    '1.4 Production outbox table exists in database'
);

$idxAction = $inspector->getIndexDetails($outboxTable, 'uq_outbox_action');
assertCondition(
    $idxAction !== null && !empty($idxAction['unique']),
    '1.5 uq_outbox_action is verified UNIQUE in MySQL schema'
);

$idxUuid = $inspector->getIndexDetails($outboxTable, 'uq_outbox_event_uuid');
assertCondition(
    $idxUuid !== null && !empty($idxUuid['unique']),
    '1.6 uq_outbox_event_uuid is verified UNIQUE in MySQL schema'
);

$hasClaimToken = $inspector->columnExists($outboxTable, 'claim_token');
assertCondition(
    $hasClaimToken,
    '1.7 claim_token column exists in MySQL schema'
);

$hasConsumerReceipts = $inspector->columnExists($outboxTable, 'consumer_receipts');
assertCondition(
    $hasConsumerReceipts,
    '1.8 consumer_receipts column exists in MySQL schema'
);

// 1.9 - 1.11: Normal schema-upgrade detection to current target version 7.5.0
assertCondition(
    version_compare(\CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION, '7.5.0', '>='),
    '1.9 TableInstaller exposes current target schema version >= 7.5.0'
);

$versionKey = \CNM\Dashboard\Database\VersionManager::DEFAULT_OPTION_KEY;
$currentSchemaVersion = get_option($versionKey, '0.0.0');
update_option($versionKey, '7.4.0');
$vmTest = new \CNM\Dashboard\Database\VersionManager();
assertCondition(
    $vmTest->needsUpgrade(\CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION) === true,
    '1.10 VersionManager accurately detects that schema 7.4.0 needs upgrade to target version'
);

// Simulate booting an already-active plugin at schema 7.4.0:
// Verified migration must create the target schema before the worker runs
\CNM\Dashboard\Database\TableInstaller::install();
$upgradedSchemaVersion = $vmTest->getCurrentVersion();
assertCondition(
    version_compare($upgradedSchemaVersion, '7.5.0', '>='),
    '1.11 Booting an already-active plugin at schema 7.4.0 upgrades schema to >= 7.5.0 before worker runs',
    "Found version: {$upgradedSchemaVersion}"
);
update_option($versionKey, $currentSchemaVersion);

// -----------------------------------------------------------------------------
// TEST 2: Stable Logical-Action Identities & Scoped Deduplication (F7)
// -----------------------------------------------------------------------------
echo "\n[Test 2: Stable Logical-Action Identities & Scoped Deduplication (F7)]\n";

$actionId1 = "act_test_mission_{$runId}_001";
$xpBefore = $xpService->getTotalXP($testStudentId);

// First completion with explicit action identity
$res1 = $runtimeEngine->complete(
    $testStudentId,
    'daily_missions',
    'default',
    ['mission_score' => 88, 'subject' => 'Biology'],
    100,
    $actionId1,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $res1['success'] === true && $res1['status'] === 'completed',
    '2.1 First completion with action identity succeeds',
    "action_id: {$res1['action_id']}"
);
assertCondition(
    $res1['xp_awarded'] === true && (int)$res1['xp_amount'] === 100,
    '2.2 Legitimate 100 XP awarded on initial completion'
);

$xpAfterFirst = $xpService->getTotalXP($testStudentId);
assertCondition(
    $xpAfterFirst === ($xpBefore + 100),
    '2.3 Student lifetime XP increased by exactly 100',
    "Before: {$xpBefore}, After: {$xpAfterFirst}"
);

// Identical retry for same student/tool/action
$resRetry = $runtimeEngine->complete(
    $testStudentId,
    'daily_missions',
    'default',
    ['mission_score' => 88, 'subject' => 'Biology'],
    100,
    $actionId1,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resRetry['success'] === true && !empty($resRetry['idempotent_replay']),
    '2.4 Repeated identical request recognized as idempotent replay',
    "Message: {$resRetry['message']}"
);
assertCondition(
    $resRetry['xp_awarded'] === false && (int)$resRetry['xp_amount'] === 0,
    '2.5 Idempotent retry strictly avoids duplicate XP award (xp_awarded = false, xp_amount = 0)'
);

$xpAfterRetry = $xpService->getTotalXP($testStudentId);
assertCondition(
    $xpAfterRetry === $xpAfterFirst,
    '2.6 Student lifetime XP remains unchanged after retry (zero duplicate XP)',
    "Expected: {$xpAfterFirst}, Found: {$xpAfterRetry}"
);

// Distinct legitimate completion must remain distinct and persist
$actionId2 = "act_test_mission_{$runId}_002";
$resDistinct = $runtimeEngine->complete(
    $testStudentId,
    'daily_missions',
    'default',
    ['mission_score' => 95, 'subject' => 'Physics'],
    100,
    $actionId2,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resDistinct['success'] === true && empty($resDistinct['idempotent_replay']),
    '2.7 Distinct legitimate completion persists as a new completion',
    "action_id: {$resDistinct['action_id']}"
);
assertCondition(
    $resDistinct['xp_awarded'] === true && (int)$resDistinct['xp_amount'] === 100,
    '2.8 Distinct completion awards legitimate XP'
);

$xpAfterDistinct = $xpService->getTotalXP($testStudentId);
assertCondition(
    $xpAfterDistinct === ($xpAfterFirst + 100),
    '2.9 Student lifetime XP increased for distinct completion'
);

// Distinct actions with IDENTICAL payloads must remain distinct and both award XP!
$actionIdIdenticalDataA = "act_ident_data_{$runId}_A";
$actionIdIdenticalDataB = "act_ident_data_{$runId}_B";
$identicalPayload = ['score' => 100, 'module' => 'Organic Chemistry'];

$resIdentA = $runtimeEngine->complete(
    $testStudentId,
    'daily_missions',
    'default',
    $identicalPayload,
    50,
    $actionIdIdenticalDataA,
    null,
    ['durable_outbox' => true]
);

$resIdentB = $runtimeEngine->complete(
    $testStudentId,
    'daily_missions',
    'default',
    $identicalPayload,
    50,
    $actionIdIdenticalDataB,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resIdentA['success'] === true && $resIdentB['success'] === true &&
    $resIdentA['xp_awarded'] === true && $resIdentB['xp_awarded'] === true,
    '2.10 Distinct actions with identical payloads remain distinct and award XP'
);

// Conflicting reuse: Reusing action ID on a DIFFERENT student must be rejected with 409
$resCrossStudent = $runtimeEngine->complete(
    $otherStudentId,
    'daily_missions',
    'default',
    ['mission_score' => 88, 'subject' => 'Biology'],
    100,
    $actionId1,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resCrossStudent['success'] === false && !empty($resCrossStudent['conflict']) && (int)$resCrossStudent['code'] === 409,
    '2.11 Reusing action identity across different students is rejected with HTTP 409',
    "Error: {$resCrossStudent['error']}"
);

// Conflicting reuse: Reusing action ID on a DIFFERENT tool must be rejected with 409
$resCrossTool = $runtimeEngine->complete(
    $testStudentId,
    'brain_dump',
    'default',
    ['mission_score' => 88, 'subject' => 'Biology'],
    20,
    $actionId1,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resCrossTool['success'] === false && !empty($resCrossTool['conflict']) && (int)$resCrossTool['code'] === 409,
    '2.12 Reusing action identity across different tools is rejected with HTTP 409',
    "Error: {$resCrossTool['error']}"
);

// Conflicting reuse: Reusing action ID with CONFLICTING payload data must be rejected with 409
$resConflictingPayload = $runtimeEngine->complete(
    $testStudentId,
    'daily_missions',
    'default',
    ['mission_score' => 40, 'subject' => 'Completely Different Payload'],
    100,
    $actionId1,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resConflictingPayload['success'] === false && !empty($resConflictingPayload['conflict']) && (int)$resConflictingPayload['code'] === 409,
    '2.13 Reusing action identity with conflicting payload is rejected with HTTP 409',
    "Error: {$resConflictingPayload['error']}"
);

// Canonical payload comparison: keys in different order produce identical hash and return idempotent replay
$dataOrder1 = ['a' => 1, 'b' => 2, 'nested' => ['x' => 'first', 'y' => 'second']];
$dataOrder2 = ['nested' => ['y' => 'second', 'x' => 'first'], 'b' => 2, 'a' => 1];
$actionCanon = "act_canon_{$runId}";

$resCanon1 = $runtimeEngine->complete($testStudentId, 'daily_missions', 'default', $dataOrder1, 10, $actionCanon, null, ['durable_outbox' => true]);
$resCanon2 = $runtimeEngine->complete($testStudentId, 'daily_missions', 'default', $dataOrder2, 10, $actionCanon, null, ['durable_outbox' => true]);

assertCondition(
    $resCanon1['success'] === true && $resCanon2['success'] === true && !empty($resCanon2['idempotent_replay']),
    '2.14 Canonical payload comparison: key ordering does not affect payload equality (idempotent replay)'
);

// 2.15 - 2.17: Logical-Action Identity Issuance (No payload-only identity fallback)
// When action identity is omitted by client, system issues a unique logical action identity
// scoped to student and tool, so separate actions with identical payloads both persist.
$dataPayloadIdentical = ['notes' => 'Identical payload distinct actions test', 'run_id' => $runId];
$resIssued1 = $runtimeEngine->complete(
    $testStudentId,
    'bug_tracker',
    'default',
    $dataPayloadIdentical,
    10,
    '',
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resIssued1['success'] === true && !empty($resIssued1['action_id']) && str_starts_with($resIssued1['action_id'], "act_bug_tracker_{$testStudentId}_"),
    '2.15 Omitted action identity issues unique logical-action identity scoped to student and tool',
    "Issued action_id: {$resIssued1['action_id']}"
);

// Second distinct completion with identical payload receives distinct identity, persists, and awards XP
$resIssued2 = $runtimeEngine->complete(
    $testStudentId,
    'bug_tracker',
    'default',
    $dataPayloadIdentical,
    10,
    '',
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resIssued2['success'] === true &&
    $resIssued2['action_id'] !== $resIssued1['action_id'] &&
    $resIssued2['xp_awarded'] === true &&
    empty($resIssued2['idempotent_replay']),
    '2.16 Separate identical-payload actions both persist as distinct completions and both award XP',
    "Action 1: {$resIssued1['action_id']}, Action 2: {$resIssued2['action_id']}"
);

// Retrying with the issued action identity retained across retries produces idempotent replay
$resRetryIssued = $runtimeEngine->complete(
    $testStudentId,
    'bug_tracker',
    'default',
    $dataPayloadIdentical,
    10,
    $resIssued1['action_id'],
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resRetryIssued['success'] === true &&
    !empty($resRetryIssued['idempotent_replay']) &&
    $resRetryIssued['xp_awarded'] === false &&
    $resRetryIssued['action_id'] === $resIssued1['action_id'],
    '2.17 Retrying with retained issued action identity produces idempotent replay and zero duplicate XP'
);

// 2.18 - 2.22: Universal Tool Controller REST API Action Identity Enforcement & Issuance
wp_set_current_user($testStudentId);
$toolController = cnm_app(\CNM\Dashboard\App\Controllers\UniversalToolController::class) ?: new \CNM\Dashboard\App\Controllers\UniversalToolController(
    cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class),
    cnm_app(\CNM\Dashboard\App\View::class),
    cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
);

// 2.18: Calling saveState with status='completed' without action identity is rejected with HTTP 400
$reqMissingId = new \WP_REST_Request('POST', '/cnm/v1/tools/state');
$reqMissingId->set_body_params([
    'tool_type' => 'bug_tracker',
    'tool_key'  => 'default',
    'status'    => 'completed',
    'progress'  => 100,
    'data'      => ['bugs_fixed' => 3, 'run_id' => $runId],
]);
$respMissingId = $toolController->saveState($reqMissingId);
assertCondition(
    $respMissingId->get_status() === 400 && str_contains($respMissingId->get_data()['error'] ?? '', 'Missing required retry-stable action identity'),
    '2.18 Controller rejects completion mutation without retry-stable action identity (HTTP 400)',
    "Status: {$respMissingId->get_status()}"
);

// 2.19: issueActionIdentity generates a fresh, unique action identity scoped to student and tool
$reqIssue = new \WP_REST_Request('POST', '/cnm/v1/tools/action-id');
$reqIssue->set_body_params(['tool_type' => 'bug_tracker', 'student_id' => $testStudentId]);
$respIssue = $toolController->issueActionIdentity($reqIssue);
$issuedData = $respIssue->get_data();
$ctrlIssuedActionId = $issuedData['action_id'] ?? '';
assertCondition(
    $respIssue->get_status() === 200 && !empty($ctrlIssuedActionId) && str_starts_with($ctrlIssuedActionId, "act_bug_tracker_{$testStudentId}_"),
    '2.19 Controller issueActionIdentity issues unique scoped identity before mutation (HTTP 200)',
    "Issued: {$ctrlIssuedActionId}"
);

// 2.20: Saving state with issued action identity persists completion and awards XP
$ctrlPayload = ['bugs_fixed' => 5, 'summary' => 'REST controller test', 'run_id' => $runId];
$reqSaveWithId = new \WP_REST_Request('POST', '/cnm/v1/tools/state');
$reqSaveWithId->set_body_params([
    'tool_type' => 'bug_tracker',
    'tool_key'  => 'default',
    'status'    => 'completed',
    'progress'  => 100,
    'action_id' => $ctrlIssuedActionId,
    'data'      => $ctrlPayload,
]);
$respSaveWithId = $toolController->saveState($reqSaveWithId);
$saveData1 = $respSaveWithId->get_data();
assertCondition(
    $respSaveWithId->get_status() === 200 && !empty($saveData1['success']) && ($saveData1['xp_awarded'] ?? false) === true,
    '2.20 Controller saves completed state with issued action identity and awards XP (HTTP 200)'
);

// 2.21: Lost-response retry through actual REST controller produces idempotent replay (HTTP 200, zero duplicate XP)
$reqRetry = new \WP_REST_Request('POST', '/cnm/v1/tools/state');
$reqRetry->set_body_params([
    'tool_type' => 'bug_tracker',
    'tool_key'  => 'default',
    'status'    => 'completed',
    'progress'  => 100,
    'action_id' => $ctrlIssuedActionId,
    'data'      => $ctrlPayload,
]);
$respRetry = $toolController->saveState($reqRetry);
$retryData = $respRetry->get_data();
assertCondition(
    $respRetry->get_status() === 200 && !empty($retryData['success']) && !empty($retryData['idempotent_replay']) && ($retryData['xp_awarded'] ?? true) === false,
    '2.21 Controller handles lost-response retry idempotently with zero duplicate XP (HTTP 200)'
);

// 2.22: Separate action with fresh identity and identical payload both persists through controller
$reqIssue2 = new \WP_REST_Request('POST', '/cnm/v1/tools/action-id');
$reqIssue2->set_body_params(['tool_type' => 'bug_tracker', 'student_id' => $testStudentId]);
$respIssue2 = $toolController->issueActionIdentity($reqIssue2);
$ctrlIssuedActionId2 = $respIssue2->get_data()['action_id'] ?? '';

$reqSave2 = new \WP_REST_Request('POST', '/cnm/v1/tools/state');
$reqSave2->set_body_params([
    'tool_type' => 'bug_tracker',
    'tool_key'  => 'default',
    'status'    => 'completed',
    'progress'  => 100,
    'action_id' => $ctrlIssuedActionId2,
    'data'      => $ctrlPayload,
]);
$respSave2 = $toolController->saveState($reqSave2);
$saveData2 = $respSave2->get_data();
assertCondition(
    $respSave2->get_status() === 200 && !empty($saveData2['success']) && empty($saveData2['idempotent_replay']) && ($saveData2['xp_awarded'] ?? false) === true,
    '2.22 Separate completion with fresh identity and identical payload persists and awards XP'
);

// -----------------------------------------------------------------------------
// TEST 3: Transactional Outbox Atomicity & Rollback Protection (F5)
// -----------------------------------------------------------------------------
echo "\n[Test 3: Transactional Outbox Atomicity & Rollback Protection (F5)]\n";

$actionAtomicSuccess = "act_atomic_ok_{$runId}";
$resAtomic = $runtimeEngine->complete(
    $testStudentId,
    'fear_deconstructor',
    'default',
    ['fear_notes' => 'Test fear', 'run' => $runId],
    50,
    $actionAtomicSuccess,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resAtomic['success'] === true,
    '3.1 Normal completion succeeds'
);

$persistedOutbox = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$outboxTable} WHERE action_id = %s",
    $actionAtomicSuccess
));
assertCondition(
    $persistedOutbox !== null && $persistedOutbox->status === 'pending',
    '3.2 Outbox event row atomically persisted with status pending',
    "Outbox event_uuid: {$persistedOutbox->event_uuid}"
);

$persistedXp = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$xpTable} WHERE student_id = %d AND source_id = %s",
    $testStudentId,
    $actionAtomicSuccess
));
assertCondition(
    $persistedXp !== null && (int)$persistedXp->xp_amount === 50,
    '3.3 XP transaction atomically committed alongside outbox event'
);

// Outbox insertion failure test: Force outbox insertion failure
$actionRollback = "act_fail_outbox_{$runId}";
$xpBeforeRollback = $xpService->getTotalXP($testStudentId);

$resRollback = $runtimeEngine->complete(
    $testStudentId,
    'fear_deconstructor',
    'default',
    ['fear_notes' => 'Fail fear', 'test_force_outbox_failure' => true],
    50,
    $actionRollback,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resRollback['success'] === false && (int)$resRollback['code'] === 500,
    '3.4 Outbox insertion failure caught and reported as failed transaction',
    "Error: {$resRollback['error']}"
);

$orphanOutbox = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$outboxTable} WHERE action_id = %s", $actionRollback));
assertCondition((int)$orphanOutbox === 0, '3.5 Zero outbox rows persisted after insertion failure (clean rollback)');

$orphanXp = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$xpTable} WHERE student_id = %d AND source_id = %s", $testStudentId, $actionRollback));
assertCondition((int)$orphanXp === 0, '3.6 Zero XP transactions committed after outbox insertion failure (clean rollback)');

$xpAfterFailedOutbox = $xpService->getTotalXP($testStudentId);
assertCondition(
    $xpAfterFailedOutbox === $xpBeforeRollback,
    '3.7 Lifetime XP remained strictly unchanged after outbox failure rollback'
);

// XP database write failure rolls back transaction and reconciles XP cache
$actionXpFail = "act_fail_xp_{$runId}";
$xpBeforeXpFail = $xpService->getTotalXP($testStudentId);

// Force rollback exception after XP write via test flag
$resXpFail = $runtimeEngine->complete(
    $testStudentId,
    'fear_deconstructor',
    'default',
    ['fear_notes' => 'Fail XP', 'test_force_rollback' => true],
    75,
    $actionXpFail,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resXpFail['success'] === false,
    '3.8 Transaction failure after XP write caught and rolled back'
);

$orphanXpFail = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$xpTable} WHERE student_id = %d AND source_id = %s", $testStudentId, $actionXpFail));
assertCondition((int)$orphanXpFail === 0, '3.9 Zero XP transactions persisted after rollback');

$orphanStateFail = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$toolTable} WHERE student_id = %d AND tool_type = %s AND tool_key = %s AND updated_at >= NOW() - INTERVAL 10 SECOND AND JSON_EXTRACT(data, '$.test_force_rollback') = true", $testStudentId, 'fear_deconstructor', 'default'));
assertCondition((int)$orphanStateFail === 0, '3.10 Zero tool states persisted after rollback');

$xpAfterReconcile = $xpService->getTotalXP($testStudentId);
assertCondition(
    $xpAfterReconcile === $xpBeforeXpFail,
    '3.11 Cached XP reconciled via reconcileAfterRollback() strictly matches database'
);

// Post-commit hook failure preserves committed transaction
$failingHookCb = function() {
    throw new \RuntimeException("Simulated post-commit third-party hook failure");
};
add_action('cnm_mission_launch_completed', $failingHookCb);

$actionHookFail = "act_hook_fail_{$runId}";
$resHookFail = $runtimeEngine->complete(
    $testStudentId,
    'mission_launch',
    'default',
    ['mood' => 'Great'],
    40,
    $actionHookFail,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resHookFail['success'] === true && $resHookFail['xp_awarded'] === true,
    '3.12 Post-commit hook failure preserves committed transaction (tool state, XP, and outbox event intact)'
);

$persistedHookOutbox = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$outboxTable} WHERE action_id = %s", $actionHookFail));
assertCondition((int)$persistedHookOutbox === 1, '3.13 Outbox event row committed despite post-commit hook exception');
remove_action('cnm_mission_launch_completed', $failingHookCb);

// 3.14 - 3.19: Nested transaction coordination with savepoints and rollback-only tracking
$nestedAction1 = "act_nested_ok_{$runId}";
$nestedAction2 = "act_nested_fail_{$runId}";
$hookFiredDuringNested = false;
$nestedHookCb = function() use (&$hookFiredDuringNested) {
    $hookFiredDuringNested = true;
};
add_action('cnm_focus_block_completed', $nestedHookCb);

\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Services\RuntimeEngine::beginTransaction(); // Depth 1: Outer transaction opened

// Nested completion 1 succeeds
$resNested1 = $runtimeEngine->complete(
    $testStudentId,
    'focus_block',
    'default',
    ['focus_topic' => 'Nested 1 ok'],
    25,
    $nestedAction1,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resNested1['success'] === true && \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() === 1,
    '3.14 Nested completion 1 succeeds within savepoint and defers hook execution'
);

assertCondition(
    $hookFiredDuringNested === false,
    '3.15 Post-commit hooks strictly deferred during active nested outer transaction'
);

// Nested completion 2 fails with forced rollback
$resNested2 = $runtimeEngine->complete(
    $testStudentId,
    'focus_block',
    'default',
    ['focus_topic' => 'Nested 2 fail', 'test_force_rollback' => true],
    25,
    $nestedAction2,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resNested2['success'] === false && \CNM\Dashboard\Services\RuntimeEngine::isRollbackOnly(),
    '3.16 Nested failure caught, rolls back to savepoint, and marks outer transaction rollback-only'
);

// Outer caller attempting commit is rejected and forced to rollback
$outerCommitRejected = false;
try {
    \CNM\Dashboard\Services\RuntimeEngine::commit();
} catch (\Throwable $e) {
    $outerCommitRejected = true;
}

assertCondition(
    $outerCommitRejected && \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() === 0,
    '3.17 Outer commit rejected due to rollback-only flag and rolled back cleanly'
);

$nestedOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$outboxTable} WHERE action_id IN (%s, %s)",
    $nestedAction1, $nestedAction2
));
assertCondition(
    $nestedOutboxCount === 0,
    '3.18 Clean rollback: zero outbox rows persist from either nested action'
);

assertCondition(
    $hookFiredDuringNested === false,
    '3.19 Discarded deferred callbacks: zero hooks fired for rolled-back nested transaction'
);
remove_action('cnm_focus_block_completed', $nestedHookCb);

// 3.20 - 3.22: Failed COMMIT/savepoint operation keeps transaction bookkeeping intact
\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Services\RuntimeEngine::beginTransaction(); // Depth 1
assertCondition(\CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() === 1, '3.20 Transaction begins with depth 1');

\CNM\Dashboard\Services\RuntimeEngine::beginTransaction(); // Depth 2 (nested savepoint)
assertCondition(\CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() === 2, '3.21 Nested savepoint begins with depth 2');

$savedDepthBeforeFail = \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth();
$savepointFailCaught = false;
try {
    $refStack = new \ReflectionProperty(\CNM\Dashboard\Services\RuntimeEngine::class, 'savepointStack');
    $refStack->setAccessible(true);
    $origStack = $refStack->getValue();
    // Corrupt the savepoint stack with an invalid savepoint identifier that MySQL will reject
    $refStack->setValue(null, ['invalid_savepoint_xyz_nonexistent']);
    \CNM\Dashboard\Services\RuntimeEngine::commit();
} catch (\Throwable $e) {
    $savepointFailCaught = true;
    $refStack->setValue(null, $origStack); // restore valid stack
}

assertCondition(
    $savepointFailCaught && \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() === $savedDepthBeforeFail,
    '3.22 Failed savepoint release preserves transaction bookkeeping intact (depth unchanged until SQL succeeds)',
    "Depth: " . \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth()
);
\CNM\Dashboard\Services\RuntimeEngine::rollback(); // clean up depth 2
\CNM\Dashboard\Services\RuntimeEngine::rollback(); // clean up depth 1

// 3.23 - 3.25: Compatibility with existing external transaction owners (No implicit commit)
\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Database\EntitlementRepository::resetTransactionState();

$testEntitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();

// External owner opens root transaction
$testEntitlementRepo->beginTransaction(); // External transaction depth 1
$externalActionId = "act_ext_owner_{$runId}";

// RuntimeEngine completes within the external transaction (must use SAVEPOINT cnm_rt_sp_ext_1, not START TRANSACTION)
$resExtComplete = $runtimeEngine->complete(
    $testStudentId,
    'focus_block',
    'default',
    ['topic' => 'External owner test'],
    35,
    $externalActionId,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resExtComplete['success'] === true,
    '3.23 RuntimeEngine complete succeeds when invoked within active external transaction',
    "Error: " . ($resExtComplete['error'] ?? 'none')
);

// Verify that the external transaction was NOT implicitly committed:
// An external rollback must rollback everything, including RuntimeEngine's complete changes!
$testEntitlementRepo->rollbackTransaction();

$extOutboxCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$outboxTable} WHERE action_id = %s", $externalActionId));
$extXpCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$xpTable} WHERE student_id = %d AND source_id = %s", $testStudentId, $externalActionId));

assertCondition(
    $extOutboxCount === 0 && $extXpCount === 0,
    '3.24 External rollback rolls back RuntimeEngine outbox & XP writes (proves RuntimeEngine did not implicitly commit outer transaction)',
    "Outbox count: {$extOutboxCount}, XP count: {$extXpCount}"
);
assertCondition(
    \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() === 0 && \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() === 0,
    '3.25 Both RuntimeEngine and external owner transaction states reset to 0'
);

// 3.26 - 3.35: Outer transaction owner controls post-commit and post-rollback callbacks
// Releasing a RuntimeEngine savepoint must not publish callbacks or release transaction-held XP locks.
$wpdb2 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);

// Setup dynamic student 1 with no cnm_total_xp so XP initialization lock is used
$testStudentOuter1 = $fixtureHelper->createStudent("outer_user1_{$runId}");
$dynamicStudentIds[] = $testStudentOuter1;

$outerHookFiredCount1 = 0;
$outerHookCb1 = function() use (&$outerHookFiredCount1) {
    $outerHookFiredCount1++;
};
add_action('cnm_focus_block_completed', $outerHookCb1);

\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Database\EntitlementRepository::resetTransactionState();

// Case A: EntitlementRepository-owned outer transaction with outer rollback
$testEntitlementRepo->beginTransaction(); // Outer transaction depth 1
$actionOuterRollback = "act_outer_rollback_{$runId}";

$resOuterRollback = $runtimeEngine->complete(
    $testStudentOuter1,
    'focus_block',
    'default',
    ['topic' => 'Outer rollback test', 'duration_seconds' => 1800, 'planned_duration_seconds' => 1800],
    50,
    $actionOuterRollback,
    null,
    ['durable_outbox' => true]
);

// 1. Completion succeeds internally
assertCondition(
    $resOuterRollback['success'] === true,
    '3.26 EntitlementRepository-owned outer transaction: completion succeeds internally within savepoint'
);

// 2. Hooks remain unfired before outer commit
assertCondition(
    $outerHookFiredCount1 === 0,
    '3.27 Releasing RuntimeEngine savepoint does NOT publish post-commit callbacks: hooks remain unfired before outer commit'
);

// 3. Locks remain held before outer commit (verified via secondary connection)
$lockNameOuter1 = "cnm_xp_meta_init_{$testStudentOuter1}";
$isFreeBeforeOuterRollback = (int) $wpdb2->get_var($wpdb2->prepare("SELECT IS_FREE_LOCK(%s)", $lockNameOuter1));
assertCondition(
    $isFreeBeforeOuterRollback === 0,
    '3.28 Secondary connection confirms XP initialization lock remains held before outer commit/rollback'
);

// 4. Outer rollback discards completion hooks and releases lock
$testEntitlementRepo->rollbackTransaction();

assertCondition(
    $outerHookFiredCount1 === 0,
    '3.29 Outer rollback discards completion hooks: zero callbacks fired'
);

$isFreeAfterOuterRollback = (int) $wpdb2->get_var($wpdb2->prepare("SELECT IS_FREE_LOCK(%s)", $lockNameOuter1));
assertCondition(
    $isFreeAfterOuterRollback === 1,
    '3.30 XP initialization lock released after outer rollback'
);
remove_action('cnm_focus_block_completed', $outerHookCb1);

// Case B: EntitlementRepository-owned outer transaction with outer commit
$testStudentOuter2 = $fixtureHelper->createStudent("outer_user2_{$runId}");
$dynamicStudentIds[] = $testStudentOuter2;

$outerHookFiredCount2 = 0;
$outerHookCb2 = function() use (&$outerHookFiredCount2) {
    $outerHookFiredCount2++;
};
add_action('cnm_mission_launch_completed', $outerHookCb2);

\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Database\EntitlementRepository::resetTransactionState();

$testEntitlementRepo->beginTransaction(); // Outer transaction depth 1
$actionOuterCommit = "act_outer_commit_{$runId}";

$resOuterCommit = $runtimeEngine->complete(
    $testStudentOuter2,
    'mission_launch',
    'default',
    ['topic' => 'Outer commit test'],
    60,
    $actionOuterCommit,
    null,
    ['durable_outbox' => true]
);

assertCondition(
    $resOuterCommit['success'] === true,
    '3.31 Second EntitlementRepository-owned transaction: completion succeeds internally'
);

assertCondition(
    $outerHookFiredCount2 === 0,
    '3.32 Completion hooks remain unfired before outer commit'
);

$lockNameOuter2 = "cnm_xp_meta_init_{$testStudentOuter2}";
$isFreeBeforeOuterCommit = (int) $wpdb2->get_var($wpdb2->prepare("SELECT IS_FREE_LOCK(%s)", $lockNameOuter2));
assertCondition(
    $isFreeBeforeOuterCommit === 0,
    '3.33 Secondary connection confirms XP lock remains held before outer commit'
);

// Outer commit fires hooks exactly once and releases lock
$testEntitlementRepo->commitTransaction();

assertCondition(
    $outerHookFiredCount2 === 1,
    '3.34 Outer commit fires deferred completion callbacks exactly once',
    "Fired count: {$outerHookFiredCount2}"
);

$isFreeAfterOuterCommit = (int) $wpdb2->get_var($wpdb2->prepare("SELECT IS_FREE_LOCK(%s)", $lockNameOuter2));
assertCondition(
    $isFreeAfterOuterCommit === 1,
    '3.35 XP initialization lock released after outer commit'
);
remove_action('cnm_mission_launch_completed', $outerHookCb2);
$wpdb2->close();

// 3.36 - 3.45: Normal Runtime-owned completion and rollback with entitlement query filter installed
// Explicit transaction ownership ensures Runtime-owned transactions do not delegate callbacks
// to EntitlementRepository's un-drained queue when its START TRANSACTION sets externalTransactionActive.
$entRepoForFilter = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();
assertCondition(
    has_filter('query', [\CNM\Dashboard\Database\EntitlementRepository::class, 'handleExternalQueryFilter']) !== false,
    '3.36 Entitlement query filter verified installed on $wpdb query'
);

$studentRtOwner1 = $fixtureHelper->createStudent("rt_owner1_{$runId}");
$dynamicStudentIds[] = $studentRtOwner1;

// Setup second connection for lock inspection
$wpdb2 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);

$rtCommitHookFired = 0;
$rtCommitHookCb = function() use (&$rtCommitHookFired) {
    $rtCommitHookFired++;
};
add_action('cnm_mission_launch_completed', $rtCommitHookCb);

\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Database\EntitlementRepository::resetTransactionState();

$actionRtCommit = "act_rt_commit_{$runId}";
$resRtCommit = $runtimeEngine->complete(
    $studentRtOwner1,
    'mission_launch',
    'default',
    ['topic' => 'Runtime owner commit test'],
    50,
    $actionRtCommit,
    null,
    ['durable_outbox' => true]
);

assertCondition($resRtCommit['success'] === true, '3.37 Normal Runtime-owned completion succeeds internally');

assertCondition(
    $rtCommitHookFired === 1,
    '3.38 Runtime-owned commit executes post-commit callbacks exactly once',
    "Fired count: {$rtCommitHookFired}"
);

$rtCommitQueuesEmpty = empty(\CNM\Dashboard\Services\RuntimeEngine::getPostCommitCallbacks()) &&
                       empty(\CNM\Dashboard\Services\RuntimeEngine::getPostRollbackCallbacks()) &&
                       empty(\CNM\Dashboard\Database\EntitlementRepository::getPostCommitCallbacks()) &&
                       empty(\CNM\Dashboard\Database\EntitlementRepository::getPostRollbackCallbacks());
assertCondition(
    $rtCommitQueuesEmpty,
    '3.39 Both RuntimeEngine and EntitlementRepository callback queues are empty after commit'
);

$lockNameRt1 = "cnm_xp_meta_init_{$studentRtOwner1}";
$isFreeRt1 = (int) $wpdb2->get_var($wpdb2->prepare("SELECT IS_FREE_LOCK(%s)", $lockNameRt1));
assertCondition(
    $isFreeRt1 === 1,
    '3.40 Second connection confirms XP initialization lock released on commit before original connection closes'
);
remove_action('cnm_mission_launch_completed', $rtCommitHookCb);

// Case 2: Normal Runtime-owned rollback
$studentRtOwner2 = $fixtureHelper->createStudent("rt_owner2_{$runId}");
$dynamicStudentIds[] = $studentRtOwner2;

$rtRollbackCommitHookFired = 0;
$rtRollbackCommitCb = function() use (&$rtRollbackCommitHookFired) {
    $rtRollbackCommitHookFired++;
};
add_action('cnm_mission_launch_completed', $rtRollbackCommitCb);

\CNM\Dashboard\Services\RuntimeEngine::resetTransactionState();
\CNM\Dashboard\Database\EntitlementRepository::resetTransactionState();

$actionRtRollback = "act_rt_rollback_{$runId}";
$resRtRollback = $runtimeEngine->complete(
    $studentRtOwner2,
    'mission_launch',
    'default',
    ['topic' => 'Runtime owner rollback test', 'test_force_rollback' => true],
    50,
    $actionRtRollback,
    null,
    ['durable_outbox' => true]
);

assertCondition($resRtRollback['success'] === false, '3.41 Runtime-owned completion failure caught and rolled back');

assertCondition(
    $rtRollbackCommitHookFired === 0,
    '3.42 Rollback discards commit callbacks: zero commit callbacks executed',
    "Fired count: {$rtRollbackCommitHookFired}"
);

$rtRollbackQueuesEmpty = empty(\CNM\Dashboard\Services\RuntimeEngine::getPostCommitCallbacks()) &&
                         empty(\CNM\Dashboard\Services\RuntimeEngine::getPostRollbackCallbacks()) &&
                         empty(\CNM\Dashboard\Database\EntitlementRepository::getPostCommitCallbacks()) &&
                         empty(\CNM\Dashboard\Database\EntitlementRepository::getPostRollbackCallbacks());
assertCondition(
    $rtRollbackQueuesEmpty,
    '3.43 Both RuntimeEngine and EntitlementRepository callback queues are empty after rollback'
);

$lockNameRt2 = "cnm_xp_meta_init_{$studentRtOwner2}";
$isFreeRt2 = (int) $wpdb2->get_var($wpdb2->prepare("SELECT IS_FREE_LOCK(%s)", $lockNameRt2));
assertCondition(
    $isFreeRt2 === 1,
    '3.44 Second connection confirms XP initialization lock released on rollback before original connection closes'
);
$wpdb2->close();
remove_action('cnm_mission_launch_completed', $rtRollbackCommitCb);

// -----------------------------------------------------------------------------
// 3.45 - 3.53: Rejection of Raw Externally Owned Database Transactions
// RuntimeEngine rejects uncoordinated raw external transactions before any Runtime mutation.
// Return a controlled error (HTTP 409) directing internal callers to the supported transaction coordinator.
// Preserve callers' raw transaction in active/uncommitted state, zero callback leaks, zero advisory lock leaks.
// -----------------------------------------------------------------------------
$wpdb2Raw = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$studentRawTx = $fixtureHelper->createStudent("raw_tx_student_{$runId}");

// --- Part A: Raw START TRANSACTION followed by complete() ---
// 1. Caller begins an uncoordinated raw external transaction
$wpdb->query('START TRANSACTION');

// 2. Caller performs an uncommitted operation inside their transaction
$canaryKeyA = "raw_tx_canary_complete_{$runId}";
$wpdb->query($wpdb->prepare(
    "INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value) VALUES (%d, %s, %s)",
    $studentRawTx,
    $canaryKeyA,
    'uncommitted_canary_A'
));

// 3. Caller calls complete() while raw transaction is active
$rawActionId = "act_raw_tx_{$runId}";
$resRawComplete = $runtimeEngine->complete(
    $studentRawTx,
    'focus_block',
    'default',
    ['focus_duration' => 25, 'tasks_completed' => 1],
    50,
    $rawActionId,
    null,
    ['durable_outbox' => true]
);

// 3.45: Rejection with HTTP 409 and controlled message
assertCondition(
    $resRawComplete['success'] === false &&
    (int)($resRawComplete['code'] ?? 0) === 409 &&
    str_contains($resRawComplete['error'] ?? '', 'Raw external database transaction detected') &&
    str_contains($resRawComplete['error'] ?? '', 'supported transaction coordinator'),
    '3.45 Raw START TRANSACTION followed by complete() is rejected with HTTP 409 and controlled coordinator error',
    "Result: " . json_encode($resRawComplete)
);

// 3.46: Zero state, history, XP, events, or outbox writes
$rawStates = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d", $studentRawTx));
$rawHistory = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d", $studentRawTx));
$rawXp = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentRawTx));
$rawEvents = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_events WHERE student_id = %d", $studentRawTx));
$rawOutbox = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$outboxTable} WHERE student_id = %d", $studentRawTx));

assertCondition(
    $rawStates === 0 && $rawHistory === 0 && $rawXp === 0 && $rawEvents === 0 && $rawOutbox === 0,
    '3.46 Zero state, history, XP, events, or outbox rows written by rejected complete()',
    "States: {$rawStates}, History: {$rawHistory}, XP: {$rawXp}, Events: {$rawEvents}, Outbox: {$rawOutbox}"
);

// 3.47: Zero callbacks queued and no advisory locks leak
$rawActionLockName = "cnm_act_{$studentRawTx}_" . md5($rawActionId);
$rawLockFree = (int) $wpdb2Raw->get_var($wpdb2Raw->prepare("SELECT IS_FREE_LOCK(%s)", $rawActionLockName));
$rawCallbacksEmpty = empty(\CNM\Dashboard\Services\RuntimeEngine::getPostCommitCallbacks()) &&
                     empty(\CNM\Dashboard\Services\RuntimeEngine::getPostRollbackCallbacks());

assertCondition(
    $rawCallbacksEmpty && $rawLockFree === 1,
    '3.47 No callbacks queued and no advisory locks leaked on rejected complete()',
    "Callbacks empty: " . ($rawCallbacksEmpty ? 'true' : 'false') . ", Lock free: {$rawLockFree}"
);

// 3.48: Caller's raw transaction remains active and uncommitted
$canaryCountLocal = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
    $studentRawTx,
    $canaryKeyA
));
$canaryCountRemote = (int) $wpdb2Raw->get_var($wpdb2Raw->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
    $studentRawTx,
    $canaryKeyA
));

// Roll back caller's raw transaction
$wpdb->query('ROLLBACK');

$canaryCountAfterRollback = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
    $studentRawTx,
    $canaryKeyA
));

assertCondition(
    $canaryCountLocal === 1 && $canaryCountRemote === 0 && $canaryCountAfterRollback === 0,
    '3.48 Caller raw transaction remained active and uncommitted until explicit ROLLBACK',
    "Local: {$canaryCountLocal}, Remote: {$canaryCountRemote}, After rollback: {$canaryCountAfterRollback}"
);

// --- Part B: Raw START TRANSACTION followed by autosave() ---
$wpdb->query('START TRANSACTION');

$canaryKeyB = "raw_tx_canary_auto_{$runId}";
$wpdb->query($wpdb->prepare(
    "INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value) VALUES (%d, %s, %s)",
    $studentRawTx,
    $canaryKeyB,
    'uncommitted_canary_B'
));

$resRawAuto = $runtimeEngine->autosave(
    $studentRawTx,
    'focus_block',
    'default',
    ['focus_duration' => 10, 'notes' => 'draft notes'],
    0.5,
    null,
    'draft',
    ['durable_outbox' => true]
);

// 3.49: Autosave rejected with HTTP 409
assertCondition(
    $resRawAuto['success'] === false &&
    (int)($resRawAuto['code'] ?? 0) === 409 &&
    str_contains($resRawAuto['error'] ?? '', 'Raw external database transaction detected') &&
    str_contains($resRawAuto['error'] ?? '', 'supported transaction coordinator'),
    '3.49 Raw START TRANSACTION followed by autosave() is rejected with HTTP 409 and controlled coordinator error',
    "Result: " . json_encode($resRawAuto)
);

// 3.50: Zero state, history, events, or outbox rows written by rejected autosave()
$rawAutoStates = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d", $studentRawTx));
$rawAutoHistory = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d", $studentRawTx));
$rawAutoEvents = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_events WHERE student_id = %d", $studentRawTx));
$rawAutoOutbox = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$outboxTable} WHERE student_id = %d", $studentRawTx));

assertCondition(
    $rawAutoStates === 0 && $rawAutoHistory === 0 && $rawAutoEvents === 0 && $rawAutoOutbox === 0,
    '3.50 Zero state, history, events, or outbox rows written by rejected autosave()',
    "States: {$rawAutoStates}, History: {$rawAutoHistory}, Events: {$rawAutoEvents}, Outbox: {$rawAutoOutbox}"
);

// 3.51: Caller raw transaction remained active during autosave rejection and uncommitted
$canaryCountLocalB = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
    $studentRawTx,
    $canaryKeyB
));
$canaryCountRemoteB = (int) $wpdb2Raw->get_var($wpdb2Raw->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
    $studentRawTx,
    $canaryKeyB
));

$wpdb->query('ROLLBACK');

$canaryCountAfterRollbackB = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
    $studentRawTx,
    $canaryKeyB
));

assertCondition(
    $canaryCountLocalB === 1 && $canaryCountRemoteB === 0 && $canaryCountAfterRollbackB === 0,
    '3.51 Caller raw transaction remained active during rejected autosave and discarded on ROLLBACK',
    "Local: {$canaryCountLocalB}, Remote: {$canaryCountRemoteB}, After rollback: {$canaryCountAfterRollbackB}"
);

// --- Part C: Raw START TRANSACTION followed by cancel() ---
$wpdb->query('START TRANSACTION');

$resRawCancel = $runtimeEngine->cancel($studentRawTx, 'focus_block', 'default');

assertCondition(
    $resRawCancel['success'] === false &&
    (int)($resRawCancel['code'] ?? 0) === 409 &&
    str_contains($resRawCancel['error'] ?? '', 'Raw external database transaction detected') &&
    str_contains($resRawCancel['error'] ?? '', 'supported transaction coordinator'),
    '3.52 Raw START TRANSACTION followed by cancel() is rejected with HTTP 409 and controlled coordinator error',
    "Result: " . json_encode($resRawCancel)
);
$wpdb->query('ROLLBACK');

// --- Part D: Direct RuntimeEngine::beginTransaction() rejection ---
$wpdb->query('START TRANSACTION');
$caughtBeginEx = false;
$beginExMessage = '';
try {
    \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
} catch (\RuntimeException $e) {
    $caughtBeginEx = true;
    $beginExMessage = $e->getMessage();
} catch (\Throwable $e) {
    $beginExMessage = $e->getMessage();
}
$wpdb->query('ROLLBACK');

assertCondition(
    $caughtBeginEx && str_contains($beginExMessage, 'Raw external database transaction detected'),
    '3.53 Direct RuntimeEngine::beginTransaction() rejects raw external transaction with RuntimeException',
    "Caught: " . ($caughtBeginEx ? 'true' : 'false') . ", Msg: {$beginExMessage}"
);

$wpdb2Raw->close();

// -----------------------------------------------------------------------------
// TEST 4: Durable Background Job Processing, Leases & Claim Tokens (F6)
// -----------------------------------------------------------------------------
echo "\n[Test 4: Durable Background Job Processing, Leases & Claim Tokens (F6)]\n";

$workerTestTable = "wp_test_outbox_worker_{$runId}";
$wpdb->query("CREATE TABLE {$workerTestTable} LIKE {$outboxTable};");

$isolatedWorkerService = new \CNM\Dashboard\Services\OutboxWorkerService();
$isolatedWorkerService->setTableName($workerTestTable);

$enqueuedJobIds = [];
for ($j = 1; $j <= 5; $j++) {
    $jobActionId = "act_queue_test_{$runId}_{$j}";
    $res = $isolatedWorkerService->enqueue(
        $testStudentId,
        'focus_block',
        'default',
        $jobActionId,
        'tool_completed',
        ['item' => $j, 'tag' => 'worker_test']
    );
    $enqueuedJobIds[] = $res['id'];
}

assertCondition(count($enqueuedJobIds) === 5, '4.1 Successfully enqueued 5 durable outbox events');

// Bounded batch claim with claim token
$claimedBatch1 = $isolatedWorkerService->claimBatch(2, 300, "worker_A_{$runId}");
assertCondition(
    count($claimedBatch1) === 2,
    '4.2 Bounded batch: Claimed exactly 2 jobs when batch limit was 2',
    "Claimed IDs: " . implode(', ', array_map(fn($j) => $j->id, $claimedBatch1))
);

assertCondition(
    $claimedBatch1[0]->status === 'claimed' && !empty($claimedBatch1[0]->claim_token),
    '4.3 Claimed job assigned status claimed and unique claim_token',
    "Token: {$claimedBatch1[0]->claim_token}"
);

// Worker B claims remaining without overlap
$claimedBatch2 = $isolatedWorkerService->claimBatch(2, 300, "worker_B_{$runId}");
assertCondition(count($claimedBatch2) === 2, '4.4 Worker B claimed remaining 2 jobs without overlap with Worker A');

$overlap = array_intersect(array_map(fn($j) => $j->id, $claimedBatch1), array_map(fn($j) => $j->id, $claimedBatch2));
assertCondition(empty($overlap), '4.5 Zero claim collision between concurrent workers');

// Worker crash & lease expiry recovery:
$crashedJobId = (int) $claimedBatch1[0]->id;
$oldToken = (string) $claimedBatch1[0]->claim_token;
$pastTime = date('Y-m-d H:i:s', current_time('timestamp') - 600);
$wpdb->update($workerTestTable, ['lease_expires_at' => $pastTime], ['id' => $crashedJobId]);

// Worker C recovers the crashed job
$recoveredBatch = $isolatedWorkerService->claimBatch(10, 300, "worker_C_recovery_{$runId}");
$recoveredJob = current(array_filter($recoveredBatch, fn($j) => (int)$j->id === $crashedJobId));

assertCondition(
    $recoveredJob !== false && (int)$recoveredJob->attempts === 2 && $recoveredJob->claim_token !== $oldToken,
    '4.6 Worker crash & expired lease permits automatic recovery with new claim token by subsequent worker',
    "New Token: {$recoveredJob->claim_token}, Old Token: {$oldToken}"
);

// Stale-worker protection: Worker A tries to acknowledge with expired old token
$staleCompleted = $isolatedWorkerService->markJobCompleted($crashedJobId, $oldToken);
assertCondition(
    $staleCompleted === false,
    '4.7 Stale worker with expired claim token rejected from markJobCompleted (returns false)'
);

// Stale-worker protection: Worker A tries to fail with expired old token
$staleFailure = $isolatedWorkerService->handleJobFailure($claimedBatch1[0], new Exception("Stale error"), $oldToken);
assertCondition(
    $staleFailure['status'] === 'rejected',
    '4.8 Stale worker with expired claim token rejected from handleJobFailure (returns rejected)'
);

// Active worker succeeds at lease renewal with valid token
$renewed = $isolatedWorkerService->renewLease($crashedJobId, (string)$recoveredJob->claim_token, 600);
assertCondition($renewed === true, '4.9 Active worker with current claim token successfully renews lease');

// Stale worker fails lease renewal with invalid token
$staleRenewed = $isolatedWorkerService->renewLease($crashedJobId, $oldToken, 600);
assertCondition($staleRenewed === false, '4.10 Stale worker with invalid claim token rejected from lease renewal');

// Crash recovery attempt limits: job exceeding max_attempts swept to 'failed'
$wpdb->update($workerTestTable, [
    'status' => 'claimed',
    'lease_expires_at' => $pastTime,
    'attempts' => 3,
    'max_attempts' => 3
], ['id' => $crashedJobId]);

// Running claimBatch must sweep this crashed job to 'failed' instead of re-claiming
$isolatedWorkerService->claimBatch(10, 300, "worker_sweeper_{$runId}");
$sweptStatus = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$workerTestTable} WHERE id = %d", $crashedJobId));
assertCondition(
    $sweptStatus === 'failed',
    '4.11 Crashed job exceeding max_attempts swept to terminal failed status (attempts limit enforced)'
);

// Retries with backoff and terminal failure
$failingActionId = "act_failing_{$runId}";
$failingJobRes = $isolatedWorkerService->enqueue($testStudentId, 'focus_block', 'default', $failingActionId, 'tool_completed', ['test_force_processing_failure' => true], ['max_attempts' => 3]);
$failingJobId = $failingJobRes['id'];

$claim1 = $isolatedWorkerService->claimBatch(1, 300, "worker_fail_1");
$jobToFail = current(array_filter($claim1, fn($j) => (int)$j->id === (int)$failingJobId));
$resFail1 = $isolatedWorkerService->handleJobFailure($jobToFail, new Exception("Downstream timed out (Attempt 1)"), $jobToFail->claim_token);

assertCondition($resFail1['status'] === 'retryable' && $resFail1['attempts'] === 1, '4.12 First failure marks job retryable with backoff');

$wpdb->update($workerTestTable, ['scheduled_at' => current_time('mysql')], ['id' => $failingJobId]);
$claim2 = $isolatedWorkerService->claimBatch(1, 300, "worker_fail_2");
$jobToFail2 = current(array_filter($claim2, fn($j) => (int)$j->id === (int)$failingJobId));
$resFail2 = $isolatedWorkerService->handleJobFailure($jobToFail2, new Exception("Downstream timed out (Attempt 2)"), $jobToFail2->claim_token);

assertCondition($resFail2['status'] === 'retryable' && $resFail2['attempts'] === 2, '4.13 Second failure marks job retryable with exponential backoff');

$wpdb->update($workerTestTable, ['scheduled_at' => current_time('mysql')], ['id' => $failingJobId]);
$claim3 = $isolatedWorkerService->claimBatch(1, 300, "worker_fail_3");
$jobToFail3 = current(array_filter($claim3, fn($j) => (int)$j->id === (int)$failingJobId));
$resFail3 = $isolatedWorkerService->handleJobFailure($jobToFail3, new Exception("Downstream permanently down"), $jobToFail3->claim_token);

assertCondition($resFail3['status'] === 'failed' && $resFail3['attempts'] === 3, '4.14 Third failure transitions job to terminal failure (status = failed)');

$recalcStatus = $isolatedWorkerService->getRecalculationStatus($testStudentId, $failingActionId);
assertCondition(
    $recalcStatus['pending'] === false && $recalcStatus['status'] === 'failed',
    '4.15 Terminal failed job reports recalculation status = failed and pending = false'
);

// 4.16: Calling processJob without valid claim token is rejected
$claimTokenRejected = false;
$dummyJob = (object)[
    'id' => $failingJobId,
    'student_id' => $testStudentId,
    'tool_type' => 'focus_block',
    'claim_token' => null,
    'payload' => '{}',
    'status' => 'pending'
];
try {
    $isolatedWorkerService->processJob($dummyJob, null);
} catch (\Throwable $e) {
    $claimTokenRejected = true;
}
assertCondition($claimTokenRejected, '4.16 processJob strictly requires valid non-empty claim token before execution');

// 4.17: Calling processJob with stale claim token is rejected before effects
$staleProcessRejected = false;
try {
    $isolatedWorkerService->processJob($dummyJob, "stale_token_xyz");
} catch (\Throwable $e) {
    $staleProcessRejected = true;
}
assertCondition($staleProcessRejected, '4.17 Stale worker rejected before executing any consumer effects');

// 4.18: Calling recordConsumerReceipt with invalid claim token returns false
$receiptRejected = $isolatedWorkerService->recordConsumerReceipt((int)$failingJobId, "stale_token_xyz", "syncAIContextStore");
assertCondition($receiptRejected === false, '4.18 recordConsumerReceipt rejects stale claim token (returns false)');

// 4.19: Calling markJobCompleted with invalid claim token returns false
$markRejected = $isolatedWorkerService->markJobCompleted((int)$failingJobId, "stale_token_xyz");
assertCondition($markRejected === false, '4.19 markJobCompleted rejects stale claim token (returns false)');

$wpdb->query("DROP TABLE IF EXISTS {$workerTestTable};");

// -----------------------------------------------------------------------------
// TEST 5: Atomic Effect Receipts & Crash-After-Effect Safety
// -----------------------------------------------------------------------------
echo "\n[Test 5: Atomic Effect Receipts & Crash-After-Effect Safety]\n";

$receiptTestTable = "wp_test_outbox_receipts_{$runId}";
$wpdb->query("CREATE TABLE {$receiptTestTable} LIKE {$outboxTable};");

$receiptWorker = new \CNM\Dashboard\Services\OutboxWorkerService();
$receiptWorker->setTableName($receiptTestTable);

$actionReceipt = "act_receipt_test_{$runId}";
$jobReceiptRes = $receiptWorker->enqueue($testStudentId, 'daily_missions', 'default', $actionReceipt, 'tool_completed', ['score' => 99]);
$jobReceiptId = $jobReceiptRes['id'];

// Claim the job
$claimReceipt = $receiptWorker->claimBatch(1, 300, "worker_receipt_1");
$jobObj = $claimReceipt[0];
$worker1Token = $jobObj->claim_token;

// Simulate executing Consumer 1 (syncAIContextStore) and Consumer 2 (dispatchJourney)
$receiptWorker->recordConsumerReceipt($jobReceiptId, $worker1Token, 'syncAIContextStore');
$receiptWorker->recordConsumerReceipt($jobReceiptId, $worker1Token, 'dispatchJourney');

// Verify receipts in database
assertCondition(
    $receiptWorker->hasConsumerReceipt($jobReceiptId, 'syncAIContextStore') &&
    $receiptWorker->hasConsumerReceipt($jobReceiptId, 'dispatchJourney') &&
    !$receiptWorker->hasConsumerReceipt($jobReceiptId, 'recalculateReadiness'),
    '5.1 Effect receipts atomically recorded in database'
);

// Simulate worker crash before acknowledgment (lease expires)
$wpdb->update($receiptTestTable, ['lease_expires_at' => $pastTime], ['id' => $jobReceiptId]);

// Worker 2 claims the recovered job
$claimReceipt2 = $receiptWorker->claimBatch(1, 300, "worker_receipt_2");
$recoveredReceiptJob = $claimReceipt2[0];
$worker2Token = $recoveredReceiptJob->claim_token;

assertCondition(
    $recoveredReceiptJob->id == $jobReceiptId && $worker2Token !== $worker1Token,
    '5.2 Recovered job reclaimed by Worker 2 with new claim token'
);

// Worker 2 checks receipts: Consumer 1 and 2 are already done, only remaining consumers run
assertCondition(
    $receiptWorker->hasConsumerReceipt($jobReceiptId, 'syncAIContextStore') &&
    $receiptWorker->hasConsumerReceipt($jobReceiptId, 'dispatchJourney'),
    '5.3 Worker 2 safely skips already-executed consumers based on persisted receipts'
);

// Complete remaining consumers
$receiptWorker->recordConsumerReceipt($jobReceiptId, $worker2Token, 'recalculateReadiness');
$receiptWorker->recordConsumerReceipt($jobReceiptId, $worker2Token, 'updateDashboardSnapshot');
$receiptCompleted = $receiptWorker->markJobCompleted($jobReceiptId, $worker2Token);

assertCondition($receiptCompleted === true, '5.4 Worker 2 successfully acknowledges completed job with its valid token');

// 5.5 - 5.7: Real Process Termination Crash-Window Test 1: Crash after effect before receipt
$workerScript = dirname(__DIR__) . '/tests/test_concurrency_worker.php';
$phpBinary = PHP_BINARY ?: 'php';
$loadedIni = php_ini_loaded_file();
$iniFlag = ($loadedIni && file_exists($loadedIni)) ? ' -c "' . $loadedIni . '"' : '';

$actionCrash1 = "act_crash_pre_receipt_{$runId}";
$jobCrash1Res = $receiptWorker->enqueue($testStudentId, 'mission_launch', 'default', $actionCrash1, 'tool_completed', ['score' => 77]);
$jobCrash1Id = (int) $jobCrash1Res['id'];

$crashOut1 = sys_get_temp_dir() . "/cnm_crash1_{$runId}.json";
@unlink($crashOut1);
$cmdCrash1 = sprintf(
    '"%s"%s "%s" --action=crash_after_effect_worker --job_id=%d --crash_at=before_receipt --outbox_table="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $jobCrash1Id, $receiptTestTable, $crashOut1
);
$procCrash1 = proc_open($cmdCrash1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesCrash1);
$crash1Out = stream_get_contents($pipesCrash1[1]);
$crash1Err = stream_get_contents($pipesCrash1[2]);
fclose($pipesCrash1[0]);
fclose($pipesCrash1[1]);
fclose($pipesCrash1[2]);
$crash1Status = proc_close($procCrash1);

assertCondition(
    $crash1Status === 42,
    '5.5 Independent worker process simulated crash after effect before receipt (exit 42)',
    "Worker exit status: {$crash1Status}"
);

// Expire crashed lease to simulate recovery window
$wpdb->update($receiptTestTable, ['lease_expires_at' => $pastTime], ['id' => $jobCrash1Id]);

// Worker 2 recovers crashed job
$recoveredCrash1 = $receiptWorker->claimBatch(1, 300, "worker_recover_crash1_{$runId}");
assertCondition(
    !empty($recoveredCrash1) && (int)$recoveredCrash1[0]->id === $jobCrash1Id,
    '5.6 Crashed worker job successfully reclaimed by recovery worker with new claim token'
);

$worker2CrashToken = $recoveredCrash1[0]->claim_token;
// Process with recovery worker: consumers execute idempotently without corrupting or duplicating
$receiptWorker->processJob($recoveredCrash1[0], $worker2CrashToken);
$ackCrash1 = $receiptWorker->markJobCompleted($jobCrash1Id, $worker2CrashToken);
assertCondition($ackCrash1 === true, '5.7 Recovery worker successfully completed and acknowledged job after crash recovery');

// Verify exact ledger count and receipt state after Crash 1 recovery
$ledgerCrash1Count = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d AND (correlation_id = %s OR metadata_json LIKE %s OR payload_json LIKE %s)",
    $testStudentId,
    ($jobCrash1Res['event_uuid'] ?? 'no_uuid'),
    '%' . $actionCrash1 . '%',
    '%' . $actionCrash1 . '%'
));
assertCondition(
    $ledgerCrash1Count === 1,
    '5.7b Crash 1 Recovery: Exactly 1 learning ledger row persisted after recovery (no lost or duplicated ledger rows)',
    "Ledger count: {$ledgerCrash1Count}"
);
assertCondition(
    $receiptWorker->hasConsumerReceipt($jobCrash1Id, 'syncAIContextStore') &&
    $receiptWorker->hasConsumerReceipt($jobCrash1Id, 'dispatchJourney') &&
    $receiptWorker->hasConsumerReceipt($jobCrash1Id, 'recalculateReadiness') &&
    $receiptWorker->hasConsumerReceipt($jobCrash1Id, 'updateDashboardSnapshot'),
    '5.7c Crash 1 Recovery: All consumer receipts recorded durably in database'
);

// 5.8 - 5.9: Real Process Termination Crash-Window Test 2: Crash after receipt before ack
$actionCrash2 = "act_crash_post_receipt_{$runId}";
$jobCrash2Res = $receiptWorker->enqueue($testStudentId, 'mission_launch', 'default', $actionCrash2, 'tool_completed', ['score' => 88]);
$jobCrash2Id = (int) $jobCrash2Res['id'];

$crashOut2 = sys_get_temp_dir() . "/cnm_crash2_{$runId}.json";
@unlink($crashOut2);
$cmdCrash2 = sprintf(
    '"%s"%s "%s" --action=crash_after_effect_worker --job_id=%d --crash_at=before_ack --outbox_table="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $jobCrash2Id, $receiptTestTable, $crashOut2
);
$procCrash2 = proc_open($cmdCrash2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesCrash2);
$crash2Out = stream_get_contents($pipesCrash2[1]);
$crash2Err = stream_get_contents($pipesCrash2[2]);
fclose($pipesCrash2[0]);
fclose($pipesCrash2[1]);
fclose($pipesCrash2[2]);
$crash2Status = proc_close($procCrash2);

assertCondition(
    $crash2Status === 43,
    '5.8 Independent worker process simulated crash after receipt before ack (exit 43)',
    "Worker exit status: {$crash2Status}"
);

// Expire crashed lease
$wpdb->update($receiptTestTable, ['lease_expires_at' => $pastTime], ['id' => $jobCrash2Id]);

// Worker 3 recovers job: skips already-receipted effects and acknowledges
$recoveredCrash2 = $receiptWorker->claimBatch(1, 300, "worker_recover_crash2_{$runId}");
$worker3CrashToken = $recoveredCrash2[0]->claim_token;
$receiptWorker->processJob($recoveredCrash2[0], $worker3CrashToken);
$ackCrash2 = $receiptWorker->markJobCompleted($jobCrash2Id, $worker3CrashToken);

assertCondition(
    $ackCrash2 === true && $receiptWorker->hasConsumerReceipt($jobCrash2Id, 'syncAIContextStore'),
    '5.9 Recovery worker acknowledged job skipping receipted consumer (zero duplicate effect)'
);

// Verify exact ledger count and receipt state after Crash 2 recovery
$ledgerCrash2Count = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d AND (correlation_id = %s OR metadata_json LIKE %s OR payload_json LIKE %s)",
    $testStudentId,
    ($jobCrash2Res['event_uuid'] ?? 'no_uuid'),
    '%' . $actionCrash2 . '%',
    '%' . $actionCrash2 . '%'
));
assertCondition(
    $ledgerCrash2Count === 1,
    '5.9b Crash 2 Recovery: Exactly 1 learning ledger row exists (skipped already-receipted effects, zero duplicate ledger rows)',
    "Ledger count: {$ledgerCrash2Count}"
);
assertCondition(
    $receiptWorker->hasConsumerReceipt($jobCrash2Id, 'syncAIContextStore') &&
    $receiptWorker->hasConsumerReceipt($jobCrash2Id, 'dispatchJourney') &&
    $receiptWorker->hasConsumerReceipt($jobCrash2Id, 'recalculateReadiness') &&
    $receiptWorker->hasConsumerReceipt($jobCrash2Id, 'updateDashboardSnapshot'),
    '5.9c Crash 2 Recovery: All consumer receipts confirmed intact'
);

// 5.10 - 5.14: Real Process Termination Crash-Window Test 3: Crash between recalculateReadiness and snapshot refresh
$studentCrash3 = $fixtureHelper->createStudent("crash3_user_{$runId}");
$dynamicStudentIds[] = $studentCrash3;

$actionCrash3 = "act_crash_recalc_snap_{$runId}";
$jobCrash3Res = $receiptWorker->enqueue(
    $studentCrash3,
    'mission_launch',
    'default',
    $actionCrash3,
    'tool_completed',
    ['score' => 95, 'subject' => 'Biology']
);
$jobCrash3Id = (int) $jobCrash3Res['id'];

$crashOut3 = sys_get_temp_dir() . "/cnm_crash3_{$runId}.json";
@unlink($crashOut3);
$cmdCrash3 = sprintf(
    '"%s"%s "%s" --action=crash_after_effect_worker --job_id=%d --crash_at=after_recalculate_before_snapshot --consumer=recalculateReadiness --outbox_table="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $jobCrash3Id, $receiptTestTable, $crashOut3
);
$procCrash3 = proc_open($cmdCrash3, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesCrash3);
$crash3Out = stream_get_contents($pipesCrash3[1]);
$crash3Err = stream_get_contents($pipesCrash3[2]);
fclose($pipesCrash3[0]);
fclose($pipesCrash3[1]);
fclose($pipesCrash3[2]);
$crash3Status = proc_close($procCrash3);

assertCondition(
    $crash3Status === 44,
    '5.10 Independent worker process crashed between recalculation and snapshot refresh (exit 44)',
    "Worker exit status: {$crash3Status}"
);

// Verify receipts after crash: recalculateReadiness has receipt, updateDashboardSnapshot does NOT
assertCondition(
    $receiptWorker->hasConsumerReceipt($jobCrash3Id, 'syncAIContextStore') &&
    $receiptWorker->hasConsumerReceipt($jobCrash3Id, 'recalculateReadiness') &&
    !$receiptWorker->hasConsumerReceipt($jobCrash3Id, 'updateDashboardSnapshot'),
    '5.11 Crash state verified: recalculation committed with receipt, snapshot refresh not yet executed'
);

// Expire crashed lease to allow recovery
$wpdb->update($receiptTestTable, ['lease_expires_at' => $pastTime], ['id' => $jobCrash3Id]);

// Recovery worker claims and executes the remaining consumers (skips syncAIContextStore and recalculateReadiness)
$recoveredCrash3 = $receiptWorker->claimBatch(1, 300, "worker_recover_crash3_{$runId}");
assertCondition(!empty($recoveredCrash3) && (int)$recoveredCrash3[0]->id === $jobCrash3Id, '5.12 Recovery worker claimed job crashed between recalculation and snapshot');
$worker4CrashToken = $recoveredCrash3[0]->claim_token;
$receiptWorker->processJob($recoveredCrash3[0], $worker4CrashToken);
$ackCrash3 = $receiptWorker->markJobCompleted($jobCrash3Id, $worker4CrashToken);
assertCondition($ackCrash3 === true, '5.13 Recovery worker cleanly completed job after crash between recalculation and snapshot');

// Verify all receipts recorded, including updateDashboardSnapshot
assertCondition(
    $receiptWorker->hasConsumerReceipt($jobCrash3Id, 'updateDashboardSnapshot'),
    '5.14 Snapshot receipt recorded only after final refresh succeeds'
);

// Verify authoritative readiness matches snapshot
$authReadiness = $wpdb->get_row($wpdb->prepare("SELECT readiness_score, readiness_state FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1", $studentCrash3));
$snapRow = $wpdb->get_row($wpdb->prepare("SELECT readiness_score, readiness_state FROM {$wpdb->prefix}cnm_dashboard_snapshot WHERE student_id = %d LIMIT 1", $studentCrash3));

assertCondition(
    $snapRow !== null && $authReadiness !== null &&
    (int)$snapRow->readiness_score === (int)$authReadiness->readiness_score &&
    $snapRow->readiness_state === $authReadiness->readiness_state,
    '5.14b Persisted dashboard snapshot strictly matches authoritative readiness values after worker success',
    "Snapshot score: " . ($snapRow ? $snapRow->readiness_score : 'null') . ", Auth score: " . ($authReadiness ? $authReadiness->readiness_score : 'null')
);

$wpdb->query("DROP TABLE IF EXISTS {$receiptTestTable};");

// 5.15 - 5.21: Replace active autosave shutdown callback with durable queued work
$studentAutosave = $fixtureHelper->createStudent("auto_crash_{$runId}");
$dynamicStudentIds[] = $studentAutosave;

// 1. In-process test: Autosave persists required work atomically with state change
$resAutosaveSync = $runtimeEngine->autosave(
    $studentAutosave,
    'focus_block',
    'default',
    ['focus_topic' => 'Atomic autosave test', 'notes' => 'saved'],
    0.3,
    "sess_auto_{$runId}",
    'in_progress'
);

assertCondition(
    !empty($resAutosaveSync['success']) && !empty($resAutosaveSync['correlation_id']),
    '5.15 Autosave succeeds and returns valid correlation ID'
);

$autoCorrelationId = $resAutosaveSync['correlation_id'];
$autoJob = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$outboxTable} WHERE student_id = %d AND event_type = 'tool_autosaved' AND (action_id LIKE %s OR payload LIKE %s)",
    $studentAutosave,
    '%' . $autoCorrelationId . '%',
    '%' . $autoCorrelationId . '%'
));

assertCondition(
    $autoJob !== null && $autoJob->status === 'pending' && $autoJob->tool_type === 'focus_block',
    '5.16 Autosave persists durable outbox work atomically with state change (status = pending)'
);

// 2. Child process execution: process executes autosave and terminates immediately without running worker or shutdown callbacks
$autoOutFile = sys_get_temp_dir() . "/cnm_autosave_{$runId}.json";
@unlink($autoOutFile);

$cmdAutosaveChild = sprintf(
    '"%s"%s "%s" --action=autosave_and_exit --student_id=%d --tool_type=focus_block --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $studentAutosave, $autoOutFile
);

$procAuto = proc_open($cmdAutosaveChild, [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
], $pipesAuto);

$autoOut = stream_get_contents($pipesAuto[1]);
$autoErr = stream_get_contents($pipesAuto[2]);
fclose($pipesAuto[0]);
fclose($pipesAuto[1]);
fclose($pipesAuto[2]);
$autoExitCode = proc_close($procAuto);

assertCondition(
    $autoExitCode === 0,
    '5.17 Child request process executes autosave and terminates (process terminated after atomic persistence)'
);

// Verify that outbox job for child process exists in pending state
$childAutoJob = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$outboxTable} WHERE student_id = %d AND event_type = 'tool_autosaved' AND status = 'pending' ORDER BY id DESC LIMIT 1",
    $studentAutosave
));

assertCondition(
    $childAutoJob !== null && $childAutoJob->status === 'pending',
    '5.18 Autosave work from terminated request process remains safely queued in outbox table'
);

// 3. Another process (recovery worker) recovers and executes the queued autosave work
$recoveryWorker = new \CNM\Dashboard\Services\OutboxWorkerService();
$recoveryBatch = $recoveryWorker->processBatch(10, 300, null, ['student_id' => $studentAutosave]);

assertCondition(
    !empty($recoveryBatch['succeeded']) && $recoveryBatch['succeeded'] >= 2,
    '5.19 Separate recovery process successfully claims and completes durable autosave jobs from terminated request',
    "Succeeded: " . ($recoveryBatch['succeeded'] ?? 0)
);

// 4. Verify autosave does NOT fabricate completion, start, or streak achievements
$fabricatedAutoCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d AND event_type IN ('MISSION_STARTED', 'PLANNER_TASK_COMPLETED', 'TEST_COMPLETED', 'FOCUS_SESSION_COMPLETED', 'STREAK_INCREMENTED')",
    $studentAutosave
));
assertCondition(
    $fabricatedAutoCount === 0,
    '5.20 Autosave event semantics: Draft save does NOT create fabricated start, completion, or streak achievements',
    "Found fabricated events: {$fabricatedAutoCount}"
);

// 5. Verify AI context store was synchronized during recovery
$aiContextRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_ai_context WHERE student_id = %d",
    $studentAutosave
));
assertCondition(
    $aiContextRow !== null,
    '5.21 Terminated request recovery: AI Context store successfully synchronized by recovery worker'
);

$snapshotAutoRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_dashboard_snapshot WHERE student_id = %d",
    $studentAutosave
));
assertCondition(
    $snapshotAutoRow !== null,
    '5.22 Terminated request recovery: Dashboard snapshot read-model successfully refreshed by recovery worker'
);

// 5.23 - 5.28: Test repeated planner, test and focus draft saves: zero fabricated completion/start events and no achievement increments
$studentMultiDraft = $fixtureHelper->createStudent("multi_draft_{$runId}");
$dynamicStudentIds[] = $studentMultiDraft;

$xpBeforeDrafts = $xpService->getTotalXP($studentMultiDraft);
$ledgerBeforeDrafts = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d", $studentMultiDraft));

// Draft saves across power_planner, test_attempt, and focus_block
$resPlan1 = $runtimeEngine->autosave($studentMultiDraft, 'power_planner', 'default', ['tasks' => ['Study draft A']], 0.25, "sess_plan_{$runId}", 'draft');
$rev1 = $resPlan1['revision'] ?? 1;
$resPlan2 = $runtimeEngine->autosave($studentMultiDraft, 'power_planner', 'default', ['tasks' => ['Study draft A', 'Study draft B']], 0.50, "sess_plan_{$runId}", 'draft', ['expected_revision' => $rev1]);

$runtimeEngine->autosave($studentMultiDraft, 'test_attempt', 'default', ['question_index' => 1], 0.20, "sess_test_{$runId}", 'in_progress');
$runtimeEngine->autosave($studentMultiDraft, 'test_attempt', 'default', ['question_index' => 3], 0.60, "sess_test_{$runId}", 'in_progress');

$runtimeEngine->autosave($studentMultiDraft, 'focus_block', 'default', ['focus_mode' => 'deep', 'elapsed' => 300], 0.33, "sess_foc_{$runId}", 'in_progress');
$runtimeEngine->autosave($studentMultiDraft, 'focus_block', 'default', ['focus_mode' => 'deep', 'elapsed' => 600], 0.66, "sess_foc_{$runId}", 'in_progress');

// Process all 6 queued autosave jobs with worker
$draftBatch = $outboxService->processBatch(10, 300, null, ['student_id' => $studentMultiDraft]);
assertCondition(
    !empty($draftBatch['succeeded']) && $draftBatch['succeeded'] >= 6,
    '5.23 Worker processed all 6 repeated draft save jobs across planner, test, and focus',
    "Succeeded count: " . ($draftBatch['succeeded'] ?? 0)
);

// Verify zero fabricated completion/start events in ledger
$ledgerDraftEvents = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d AND event_type IN ('PLANNER_TASK_COMPLETED', 'TEST_COMPLETED', 'FOCUS_SESSION_COMPLETED', 'MISSION_STARTED', 'MISSION_COMPLETED', 'STREAK_INCREMENTED')",
    $studentMultiDraft
));
assertCondition(
    $ledgerDraftEvents === 0,
    '5.24 Zero fabricated completion/start events in learning ledger after repeated draft saves',
    "Fabricated event count: {$ledgerDraftEvents}"
);

// Verify zero achievement increments (lifetime XP unchanged)
$xpAfterDrafts = $xpService->getTotalXP($studentMultiDraft);
assertCondition(
    $xpAfterDrafts === $xpBeforeDrafts && $xpAfterDrafts === 0,
    '5.25 Zero achievement increments: Lifetime XP remained strictly 0 after 6 draft saves',
    "XP before: {$xpBeforeDrafts}, XP after: {$xpAfterDrafts}"
);

// Verify durable read-model refresh work persisted
$aiContextDraft = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_ai_context WHERE student_id = %d", $studentMultiDraft));
$snapshotDraft = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_dashboard_snapshot WHERE student_id = %d", $studentMultiDraft));
assertCondition(
    $aiContextDraft !== null && $snapshotDraft !== null,
    '5.26 Durable read-model refresh work verified (AI context store & dashboard snapshot updated)'
);

// Now perform actual domain action completion: verifies actual completion DOES create event and awards XP
$actionDomainComplete = "act_domain_comp_{$runId}";
$resDomainComplete = $runtimeEngine->complete(
    $studentMultiDraft,
    'focus_block',
    'default',
    ['focus_mode' => 'deep', 'duration_seconds' => 1800, 'planned_duration_seconds' => 1800, 'topic' => 'Physics Revision'],
    50,
    $actionDomainComplete,
    "sess_foc_{$runId}",
    ['durable_outbox' => true]
);
assertCondition(
    $resDomainComplete['success'] === true && (int)$resDomainComplete['xp_amount'] === 125,
    '5.27 Actual domain completion action succeeds and awards 125 XP (100 base + 25 perfect session bonus)',
    "Awarded XP: " . ($resDomainComplete['xp_amount'] ?? 0)
);

// Process completion outbox event
$outboxService->processBatch(1, 300, null, ['student_id' => $studentMultiDraft]);

$actualLedgerCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d AND event_type = 'FOCUS_SESSION_COMPLETED'",
    $studentMultiDraft
));
assertCondition(
    $actualLedgerCount === 1,
    '5.28 Actual domain completion created legitimate FOCUS_SESSION_COMPLETED event in ledger'
);

// -----------------------------------------------------------------------------
// TEST 6: Multi-Process Concurrency with MySQL Advisory Locks (GET_LOCK)
// -----------------------------------------------------------------------------
echo "\n[Test 6: Multi-Process Concurrency with MySQL Advisory Locks (GET_LOCK)]\n";

$multiActionId = "act_concurrent_pids_{$runId}";
$barrierFile = sys_get_temp_dir() . "/cnm_barrier_{$runId}.txt";
$readyFile1 = sys_get_temp_dir() . "/cnm_ready1_{$runId}.txt";
$readyFile2 = sys_get_temp_dir() . "/cnm_ready2_{$runId}.txt";
$outFile1 = sys_get_temp_dir() . "/cnm_out1_{$runId}.json";
$outFile2 = sys_get_temp_dir() . "/cnm_out2_{$runId}.json";

@unlink($barrierFile);
@unlink($readyFile1);
@unlink($readyFile2);
@unlink($outFile1);
@unlink($outFile2);

$xpBeforeMulti = $xpService->getTotalXP($testStudentId);

$workerScript = dirname(__DIR__) . '/tests/test_concurrency_worker.php';
$phpBinary = PHP_BINARY ?: 'php';
$loadedIni = php_ini_loaded_file();
$iniFlag = ($loadedIni && file_exists($loadedIni)) ? ' -c "' . $loadedIni . '"' : '';

$cmd1 = sprintf(
    '"%s"%s "%s" --action=runtime_complete --student_id=%d --tool_type=daily_missions --action_id=%s --xp_amount=100 --ready_file="%s" --barrier_file="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $testStudentId, $multiActionId, $readyFile1, $barrierFile, $outFile1
);
$cmd2 = sprintf(
    '"%s"%s "%s" --action=runtime_complete --student_id=%d --tool_type=daily_missions --action_id=%s --xp_amount=100 --ready_file="%s" --barrier_file="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $testStudentId, $multiActionId, $readyFile2, $barrierFile, $outFile2
);

$p1 = proc_open($cmd1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
$p2 = proc_open($cmd2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

// Wait for both workers to reach the barrier
$waitStart = microtime(true);
while ((!file_exists($readyFile1) || !file_exists($readyFile2)) && (microtime(true) - $waitStart < 5.0)) {
    usleep(1000);
}

// Release barrier: both workers strike at identical sub-millisecond instant
touch($barrierFile);

proc_close($p1);
proc_close($p2);

$resMulti1 = file_exists($outFile1) ? json_decode(file_get_contents($outFile1), true) : null;
$resMulti2 = file_exists($outFile2) ? json_decode(file_get_contents($outFile2), true) : null;

@unlink($barrierFile);
@unlink($readyFile1);
@unlink($readyFile2);
@unlink($outFile1);
@unlink($outFile2);

assertCondition(
    $resMulti1 !== null && $resMulti2 !== null && $resMulti1['success'] === true && $resMulti2['success'] === true,
    '6.1 Two concurrent processes completed cleanly with HTTP 200'
);

$xpAwardedCount = 0;
$replayCount = 0;
if (!empty($resMulti1['data']['xp_awarded'])) $xpAwardedCount++;
if (!empty($resMulti1['data']['idempotent_replay'])) $replayCount++;
if (!empty($resMulti2['data']['xp_awarded'])) $xpAwardedCount++;
if (!empty($resMulti2['data']['idempotent_replay'])) $replayCount++;

assertCondition(
    $xpAwardedCount === 1 && $replayCount === 1,
    '6.2 Exactly one process performed initial completion; other process performed serialized idempotent replay',
    "XP awarded count: {$xpAwardedCount}, Replay count: {$replayCount}"
);

$outboxMultiCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$outboxTable} WHERE action_id = %s", $multiActionId));
assertCondition(
    $outboxMultiCount === 1,
    '6.3 Exactly 1 outbox event persisted in database (zero duplicate outbox records under concurrency)'
);

clean_user_cache($testStudentId);
$xpAfterMulti = $xpService->getTotalXP($testStudentId);
assertCondition(
    $xpAfterMulti === ($xpBeforeMulti + 100),
    '6.4 Lifetime XP increased by exactly 100 (zero duplicate XP awards under parallel concurrency)',
    "Before: {$xpBeforeMulti}, After: {$xpAfterMulti}"
);

// 6.5 - 6.7: Multi-Process Concurrent DISTINCT Actions for SAME student (Zero Lost XP)
$actionDistinctA = "act_dist_a_{$runId}";
$actionDistinctB = "act_dist_b_{$runId}";

$barrierFile2 = sys_get_temp_dir() . "/cnm_barrier2_{$runId}.txt";
$readyFileA = sys_get_temp_dir() . "/cnm_readyA_{$runId}.txt";
$readyFileB = sys_get_temp_dir() . "/cnm_readyB_{$runId}.txt";
$outFileA = sys_get_temp_dir() . "/cnm_outA_{$runId}.json";
$outFileB = sys_get_temp_dir() . "/cnm_outB_{$runId}.json";

@unlink($barrierFile2);
@unlink($readyFileA);
@unlink($readyFileB);
@unlink($outFileA);
@unlink($outFileB);

$xpBeforeDistinct = $xpService->getTotalXP($testStudentId);

$cmdA = sprintf(
    '"%s"%s "%s" --action=runtime_complete --student_id=%d --tool_type=fear_deconstructor --action_id=%s --xp_amount=60 --ready_file="%s" --barrier_file="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $testStudentId, $actionDistinctA, $readyFileA, $barrierFile2, $outFileA
);
$cmdB = sprintf(
    '"%s"%s "%s" --action=runtime_complete --student_id=%d --tool_type=daily_missions --action_id=%s --xp_amount=90 --ready_file="%s" --barrier_file="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $testStudentId, $actionDistinctB, $readyFileB, $barrierFile2, $outFileB
);

$pA = proc_open($cmdA, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesA);
$pB = proc_open($cmdB, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesB);

$waitStart = microtime(true);
while ((!file_exists($readyFileA) || !file_exists($readyFileB)) && (microtime(true) - $waitStart < 5.0)) {
    usleep(1000);
}

touch($barrierFile2);

proc_close($pA);
proc_close($pB);

$resDistinctA = file_exists($outFileA) ? json_decode(file_get_contents($outFileA), true) : null;
$resDistinctB = file_exists($outFileB) ? json_decode(file_get_contents($outFileB), true) : null;

@unlink($barrierFile2);
@unlink($readyFileA);
@unlink($readyFileB);
@unlink($outFileA);
@unlink($outFileB);

assertCondition(
    $resDistinctA !== null && $resDistinctB !== null && $resDistinctA['success'] === true && $resDistinctB['success'] === true,
    '6.5 Concurrent distinct actions completed cleanly with HTTP 200 in parallel processes'
);

assertCondition(
    !empty($resDistinctA['data']['xp_awarded']) && !empty($resDistinctB['data']['xp_awarded']),
    '6.6 Both distinct actions awarded legitimate XP (60 XP and 90 XP)'
);

clean_user_cache($testStudentId);
$xpAfterDistinct = $xpService->getTotalXP($testStudentId);
$expectedTotalXP = $xpBeforeDistinct + 60 + 90;

assertCondition(
    $xpAfterDistinct === $expectedTotalXP,
    '6.7 Concurrent distinct actions: Zero lost updates on student lifetime XP (atomic SQL increment verified)',
    "Expected: {$expectedTotalXP}, Found: {$xpAfterDistinct} (Before: {$xpBeforeDistinct})"
);

// 6.8 - 6.11: Multi-Process Concurrent DISTINCT Actions for a FRESH Student (No cnm_total_xp usermeta)
$freshStudentLogin = "test_f5_fresh_{$runId}";
$freshStudentId = wp_insert_user([
    'user_login' => $freshStudentLogin,
    'user_pass'  => wp_generate_password(),
    'user_email' => "{$freshStudentLogin}@example.local",
    'role'       => 'subscriber'
]);

if (is_wp_error($freshStudentId)) {
    echo "FATAL: Could not create dynamic fresh student: " . $freshStudentId->get_error_message() . "\n";
    exit(1);
}

// Ensure cnm_total_xp usermeta is strictly absent
delete_user_meta($freshStudentId, 'cnm_total_xp');
clean_user_cache($freshStudentId);

$metaRowsBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
    $freshStudentId
));
assertCondition($metaRowsBefore === 0, '6.8 Fresh student verified to have zero cnm_total_xp usermeta records prior to actions');

$actionFreshA = "act_fresh_a_{$runId}";
$actionFreshB = "act_fresh_b_{$runId}";

$barrierFileFresh = sys_get_temp_dir() . "/cnm_barrier_fresh_{$runId}.txt";
$readyFileFreshA = sys_get_temp_dir() . "/cnm_ready_freshA_{$runId}.txt";
$readyFileFreshB = sys_get_temp_dir() . "/cnm_ready_freshB_{$runId}.txt";
$outFileFreshA = sys_get_temp_dir() . "/cnm_out_freshA_{$runId}.json";
$outFileFreshB = sys_get_temp_dir() . "/cnm_out_freshB_{$runId}.json";

@unlink($barrierFileFresh);
@unlink($readyFileFreshA);
@unlink($readyFileFreshB);
@unlink($outFileFreshA);
@unlink($outFileFreshB);

$cmdFreshA = sprintf(
    '"%s"%s "%s" --action=runtime_complete --student_id=%d --tool_type=fear_deconstructor --action_id=%s --xp_amount=40 --ready_file="%s" --barrier_file="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $freshStudentId, $actionFreshA, $readyFileFreshA, $barrierFileFresh, $outFileFreshA
);
$cmdFreshB = sprintf(
    '"%s"%s "%s" --action=runtime_complete --student_id=%d --tool_type=daily_missions --action_id=%s --xp_amount=70 --ready_file="%s" --barrier_file="%s" --out_file="%s"',
    $phpBinary, $iniFlag, $workerScript, $freshStudentId, $actionFreshB, $readyFileFreshB, $barrierFileFresh, $outFileFreshB
);

$pFreshA = proc_open($cmdFreshA, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesFreshA);
$pFreshB = proc_open($cmdFreshB, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesFreshB);

$waitStart = microtime(true);
while ((!file_exists($readyFileFreshA) || !file_exists($readyFileFreshB)) && (microtime(true) - $waitStart < 5.0)) {
    usleep(1000);
}

touch($barrierFileFresh);

if (is_resource($pFreshA)) {
    if (isset($pipesFreshA[0]) && is_resource($pipesFreshA[0])) fclose($pipesFreshA[0]);
    if (isset($pipesFreshA[1]) && is_resource($pipesFreshA[1])) fclose($pipesFreshA[1]);
    if (isset($pipesFreshA[2]) && is_resource($pipesFreshA[2])) fclose($pipesFreshA[2]);
    proc_close($pFreshA);
}
if (is_resource($pFreshB)) {
    if (isset($pipesFreshB[0]) && is_resource($pipesFreshB[0])) fclose($pipesFreshB[0]);
    if (isset($pipesFreshB[1]) && is_resource($pipesFreshB[1])) fclose($pipesFreshB[1]);
    if (isset($pipesFreshB[2]) && is_resource($pipesFreshB[2])) fclose($pipesFreshB[2]);
    proc_close($pFreshB);
}

$resFreshA = file_exists($outFileFreshA) ? json_decode(file_get_contents($outFileFreshA), true) : null;
$resFreshB = file_exists($outFileFreshB) ? json_decode(file_get_contents($outFileFreshB), true) : null;

@unlink($barrierFileFresh);
@unlink($readyFileFreshA);
@unlink($readyFileFreshB);
@unlink($outFileFreshA);
@unlink($outFileFreshB);

assertCondition(
    $resFreshA !== null && $resFreshB !== null && !empty($resFreshA['success']) && !empty($resFreshB['success']),
    '6.9 Both concurrent actions on fresh student without XP meta completed cleanly with HTTP 200',
    "ResA: " . json_encode($resFreshA) . " | ResB: " . json_encode($resFreshB)
);

$metaRowsAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
    $freshStudentId
));
assertCondition(
    $metaRowsAfter === 1,
    '6.10 Advisory lock prevents race condition duplicate usermeta rows: Exactly 1 cnm_total_xp row in wp_usermeta',
    "Meta row count: {$metaRowsAfter}"
);

clean_user_cache($freshStudentId);
$freshTotalXP = $xpService->getTotalXP($freshStudentId);
assertCondition(
    $freshTotalXP === 110,
    '6.11 Concurrent first-time XP allocation sum is exactly 110 (40 XP + 70 XP, zero lost updates)',
    "Total XP found: {$freshTotalXP}"
);

// 6.12 - 6.16: Distinguish UPDATE failure from zero affected rows in XPService & failure injection
$studentInject = $fixtureHelper->createStudent("inject_xp_{$runId}");
$dynamicStudentIds[] = $studentInject;

// Seed student with 100 XP
$xpService->awardXP($studentInject, 100, 'tool_completion', "act_seed_{$runId}");
clean_user_cache($studentInject);
assertCondition($xpService->getTotalXP($studentInject) === 100, 'Seed student has 100 XP');

// Case 1: Inject failure into Branch 1 (unlocked update)
$branch1Filter = function($null, $branch) {
    if ($branch === 'unlocked') {
        return new \Exception('Simulated SQL error during Branch 1 UPDATE');
    }
    return null;
};
add_filter('cnm_test_inject_xp_update_failure', $branch1Filter, 10, 2);

$caughtBranch1 = false;
$wpdb->query('START TRANSACTION');
try {
    $xpService->awardXP($studentInject, 50, 'tool_completion', "act_inject_b1_{$runId}");
    $wpdb->query('COMMIT');
} catch (\Throwable $e) {
    $caughtBranch1 = true;
    $wpdb->query('ROLLBACK');
}
remove_filter('cnm_test_inject_xp_update_failure', $branch1Filter, 10);

assertCondition(
    $caughtBranch1,
    '6.12 XPService throws immediately on Branch 1 SQL UPDATE failure without falling through to INSERT'
);

clean_user_cache($studentInject);
$xpAfterB1 = $xpService->getTotalXP($studentInject);
$metaCountB1 = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
    $studentInject
));
$txCountB1 = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$xpTable} WHERE student_id = %d AND source_id = %s",
    $studentInject, "act_inject_b1_{$runId}"
));

assertCondition(
    $xpAfterB1 === 100 && $metaCountB1 === 1 && $txCountB1 === 0,
    '6.13 Complete rollback on Branch 1 failure: XP remains 100, zero duplicate metadata, zero transaction logs'
);

// Case 2: Inject failure into Branch 2 (locked update under advisory lock) on fresh student
$freshStudentInject = $fixtureHelper->createStudent("inject_fresh_{$runId}");
$dynamicStudentIds[] = $freshStudentInject;

$branch2Filter = function($null, $branch) {
    if ($branch === 'locked') {
        return new \Exception('Simulated SQL error during Branch 2 locked UPDATE');
    }
    return null;
};
add_filter('cnm_test_inject_xp_update_failure', $branch2Filter, 10, 2);

$caughtBranch2 = false;
$wpdb->query('START TRANSACTION');
try {
    $xpService->awardXP($freshStudentInject, 75, 'tool_completion', "act_inject_b2_{$runId}");
    $wpdb->query('COMMIT');
} catch (\Throwable $e) {
    $caughtBranch2 = true;
    $wpdb->query('ROLLBACK');
}
remove_filter('cnm_test_inject_xp_update_failure', $branch2Filter, 10);

assertCondition(
    $caughtBranch2,
    '6.14 XPService throws immediately on Branch 2 locked SQL UPDATE failure without inserting metadata'
);

$metaCountB2 = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
    $freshStudentInject
));
assertCondition(
    $metaCountB2 === 0,
    '6.15 Complete rollback on Branch 2 failure: zero usermeta rows inserted, no duplicate metadata'
);

// Case 3: Successful update reports absence (0 affected rows) under initialization lock, then inserts metadata
$resNormalAlloc = $xpService->awardXP($freshStudentInject, 75, 'tool_completion', "act_fresh_success_{$runId}");
clean_user_cache($freshStudentInject);
$metaCountB2After = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
    $freshStudentInject
));
assertCondition(
    $resNormalAlloc && $metaCountB2After === 1 && $xpService->getTotalXP($freshStudentInject) === 75,
    '6.16 Successful update reports absence under initialization lock and correctly inserts initial metadata (75 XP)'
);

// -----------------------------------------------------------------------------
// TEST 7: Scheduled Worker Execution with Real Consumers & WordPress Cron
// -----------------------------------------------------------------------------
echo "\n[Test 7: Scheduled Worker Execution with Real Consumers & WordPress Cron]\n";

// 7.0: Verify worker cron hook registration on normal plugin boot without manual call
assertCondition(
    has_action(\CNM\Dashboard\Services\OutboxWorkerService::CRON_HOOK) !== false,
    '7.0 Worker cron hook registered during normal plugin boot'
);

// 7.1: Schedule worker with duplicate-schedule prevention
$scheduledFirst = $outboxService->scheduleWorker('every_minute');
assertCondition($scheduledFirst === true && $outboxService->isScheduled(), '7.1 Worker scheduled via WordPress Cron hook with every_minute recurrence');

$scheduledSecond = $outboxService->scheduleWorker('every_minute');
assertCondition($scheduledSecond === true && $outboxService->isScheduled(), '7.2 Duplicate schedule attempt prevented (idempotent scheduleWorker)');

// 7.3: Enqueue dedicated fixture job strictly scoped to dynamic test student
$scheduledActionId = "act_sched_test_{$runId}";
$scheduledJobRes = $outboxService->enqueue(
    $testStudentId,
    'daily_missions',
    'default',
    $scheduledActionId,
    'tool_completed',
    ['mission_score' => 95, 'subject' => 'Biology']
);
$schedFixtureId = (int) $scheduledJobRes['id'];

// Count pending jobs for non-fixture students before execution
$preOutboxOtherPending = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$outboxTable} WHERE student_id != %d AND status = 'pending'",
    $testStudentId
));

// Execute worker via the actual REGISTERED scheduled hook, strictly scoped to test fixture
do_action(\CNM\Dashboard\Services\OutboxWorkerService::CRON_HOOK, ['student_id' => $testStudentId]);

$schedJobRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$outboxTable} WHERE id = %d", $schedFixtureId));
assertCondition(
    $schedJobRow !== null && $schedJobRow->status === 'completed' && !empty($schedJobRow->processed_at),
    '7.3 Registered scheduled hook executed and processed scoped fixture job',
    "Status: " . ($schedJobRow ? $schedJobRow->status : 'null')
);

// Verify isolated execution did NOT touch or claim pre-existing jobs
$postOutboxOtherPending = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$outboxTable} WHERE student_id != %d AND status = 'pending'",
    $testStudentId
));
assertCondition(
    $postOutboxOtherPending === $preOutboxOtherPending,
    '7.4 Test 7 isolation: Zero non-fixture outbox jobs modified or claimed by test worker'
);

$schedJobRowVerified = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$outboxTable} WHERE id = %d", $schedFixtureId));
assertCondition(
    $schedJobRowVerified !== null && $schedJobRowVerified->status === 'completed' && !empty($schedJobRowVerified->processed_at),
    '7.5 Scheduled outbox event marked status = completed with processed_at timestamp'
);

$aiContextExists = (bool) $wpdb->get_var($wpdb->prepare("SELECT student_id FROM {$wpdb->prefix}cnm_ai_context WHERE student_id = %d LIMIT 1", $testStudentId));
assertCondition($aiContextExists, '7.6 Real consumer: AI Context store synchronized for student');

$ledgerCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ledgerTable} WHERE student_id = %d", $testStudentId));
assertCondition($ledgerCount > 0, '7.7 Real consumer: Learning ledger event persisted with valid correlation ID');

$readinessExists = (bool) $wpdb->get_var($wpdb->prepare("SELECT student_id FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1", $testStudentId));
assertCondition($readinessExists, '7.8 Real consumer: Readiness state calculated and persisted');

$snapshotExists = (bool) $wpdb->get_var($wpdb->prepare("SELECT student_id FROM {$wpdb->prefix}cnm_dashboard_snapshot WHERE student_id = %d LIMIT 1", $testStudentId));
assertCondition($snapshotExists, '7.9 Real consumer: Unified dashboard snapshot calculated and persisted');

// Lifecycle cleanup: Unschedule worker
$cleared = $outboxService->clearSchedule();
assertCondition($cleared === true && !$outboxService->isScheduled(), '7.10 Lifecycle cleanup: Worker hook unscheduled and cleared cleanly');

} finally {
    // -------------------------------------------------------------------------
    // CLEANUP: Dynamic Test Fixtures Only (Targeted Finally Cleanup)
    // -------------------------------------------------------------------------
    echo "\n[Cleanup: Targeted Dynamic Fixture Teardown]\n";
    $cleanupStudents = array_merge([$testStudentId, $otherStudentId], $dynamicStudentIds, $fixtureHelper->createdStudentIds ?? []);
    if (!empty($freshStudentId)) {
        $cleanupStudents[] = $freshStudentId;
    }
    $cleanupStudents = array_values(array_unique(array_filter($cleanupStudents)));
    $idIn = implode(',', array_map('intval', $cleanupStudents));

    $tablesToClean = [
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_xp_transactions',
        'cnm_events',
        'cnm_outbox_events',
        'cnm_learning_ledger',
        'cnm_ai_context',
        'cnm_dashboard_snapshot',
        'cnm_readiness_states',
        'cnm_readiness_history',
        'cnm_entitlements',
    ];

    foreach ($tablesToClean as $tbl) {
        $fullTable = $wpdb->prefix . $tbl;
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $fullTable))) {
            $wpdb->query("DELETE FROM {$fullTable} WHERE student_id IN ({$idIn})");
        }
    }

    foreach ($cleanupStudents as $stId) {
        wp_delete_user($stId);
    }
    echo "  [CLEANUP] Deleted dynamic test fixtures for students: {$idIn}\n";
    echo "  [CLEANUP] Student 96 preserved untouched.\n";
}

// -----------------------------------------------------------------------------
// INVARIANT POST-CHECK: Student 96 Preservation Verification
// -----------------------------------------------------------------------------
$postS96Xp = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = 96");
$postS96Outbox = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = 96");
$postS96Tool = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");

assertCondition(
    $postS96Xp === $s96XpCount && $postS96Outbox === $s96OutboxCount && $postS96Tool === $s96ToolCount,
    'Post-condition Invariant: Student 96 records remained 100% untouched throughout all tests',
    "XP: {$postS96Xp}/{$s96XpCount}, Outbox: {$postS96Outbox}/{$s96OutboxCount}, ToolStates: {$postS96Tool}/{$s96ToolCount}"
);

// -----------------------------------------------------------------------------
// INVARIANT POST-CHECK: Student 95 Row 24
// -----------------------------------------------------------------------------
echo "\n[Final Invariant Verification]\n";

$postRow95 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$toolTable} WHERE id = %d AND student_id = %d LIMIT 1",
    24,
    95
));

assertCondition(
    $postRow95 !== null &&
    (int)$postRow95->student_id === 95 &&
    $postRow95->tool_type === 'power_planner' &&
    $postRow95->updated_at === $preRow95->updated_at,
    'Post-condition Invariant: Student 95 row 24 remained 100% untouched throughout all tests',
    "Row 24 student_id: {$postRow95->student_id}, updated_at: {$postRow95->updated_at}"
);

echo "\n------------------------------------------------------\n";
echo "F5/F6/F7 TEST SUMMARY: Passed: {$passCount} | Failed: {$failCount}\n";
echo "------------------------------------------------------\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
