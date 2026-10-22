<?php
/**
 * Test Suite: F1/F9 Implementation Gaps & Resilience Audit
 *
 * Requirements Verified:
 * 1. Concurrency: Two independent PHP processes granting the same identity concurrently.
 * 2. Lock Held Elsewhere: Actual grant method times out with zero writes.
 * 3. Controlled Entitlement Insert Failure: Rollback, 0 rows, lock released.
 * 4. Controlled Audit Log Failure: Rollback, 0 entitlement rows survive.
 * 5. Outer Transaction: Inner grant does not commit outer transaction; outer rollback undoes grant.
 * 6. Rollback-Only Protection: Inner failure caught by outer caller; commit throws and aborts writes.
 * 7. Admin Reinstatement: Admin revoke -> re-enable uses reinstateEntitlement and audits correctly.
 * 8. Term Preservation: Admin save with unchanged permissions preserves finite terms.
 * 9. Null vs Measured Zero: Redacted/unavailable metrics are null and template renders 'Unavailable'/'Private'.
 * 10. Student 95 Row 24 Invariant: Verified intact before and after run.
 */

require_once __DIR__ . '/../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\App\Controllers\AdminController;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\Modules\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository;
use CNM\Dashboard\Modules\TestManagement\Database\TestRepository;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionService;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;

class ArrayCache implements CacheInterface {
    protected array $store = [];
    public function get(string $key, mixed $default = null): mixed { return array_key_exists($key, $this->store) ? $this->store[$key] : $default; }
    public function set(string $key, mixed $value, ?int $ttl = null): bool { $this->store[$key] = $value; return true; }
    public function delete(string $key): bool { unset($this->store[$key]); return true; }
    public function clear(): bool { $this->store = []; return true; }
}

echo "====================================================================" . PHP_EOL;
echo "F1/F9 IMPLEMENTATION GAPS & RESILIENCE AUDIT SUITE" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertGap(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "✅ [PASS] {$title}" . PHP_EOL;
        if (!empty($details)) {
            echo "   └─ {$details}" . PHP_EOL;
        }
    } else {
        $failCount++;
        echo "❌ [FAIL] {$title}" . PHP_EOL;
        if (!empty($details)) {
            echo "   └─ {$details}" . PHP_EOL;
        }
    }
}

global $wpdb;
$phpBinary = 'C:\Users\Preoator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe';
$phpIni = 'C:\Users\Preoator\AppData\Roaming\Local\run\uLJpiaxW1\conf\php\php.ini';
$workerScript = __DIR__ . '/test_concurrency_worker.php';

// Invariant Pre-Check
$row24Pre = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertGap(
    $row24Pre && (int) $row24Pre->student_id === 95 && $row24Pre->updated_at === '2026-10-16 13:44:05',
    'Invariant Pre-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$row24Pre->student_id}, updated_at: {$row24Pre->updated_at}"
);

// Fixture tracking
$runId = substr(md5(uniqid('f1gaps_', true)), 0, 8);
$createdUserIds = [];
$createdEntitlementIds = [];
$createdGenericFixtures = [];

function createTestStudent(string $prefix, string $runId, array &$createdUserIds): int {
    $uname = "{$prefix}_{$runId}_" . wp_rand(100, 999);
    $pwd = wp_generate_password(24, true, true);
    $email = "{$uname}@test.local";
    $uid = wp_create_user($uname, $pwd, $email);
    if (!is_wp_error($uid)) {
        $createdUserIds[] = (int) $uid;
        return (int) $uid;
    }
    throw new \RuntimeException("Failed to create test user: " . $uid->get_error_message());
}

function createTestAdmin(string $runId, array &$createdUserIds): int {
    $uname = "admin_{$runId}_" . wp_rand(100, 999);
    $pwd = wp_generate_password(24, true, true);
    $email = "{$uname}@test.local";
    $uid = wp_create_user($uname, $pwd, $email);
    if (!is_wp_error($uid)) {
        $user = new WP_User($uid);
        $user->set_role('administrator');
        $createdUserIds[] = (int) $uid;
        return (int) $uid;
    }
    throw new \RuntimeException("Failed to create test admin: " . $uid->get_error_message());
}

register_shutdown_function(function() use (&$createdUserIds, &$createdEntitlementIds, &$createdGenericFixtures, $wpdb) {
    echo PHP_EOL . "[Cleaning up isolated test fixtures...]" . PHP_EOL;
    if (!empty($createdEntitlementIds)) {
        $tableE = $wpdb->prefix . 'cnm_entitlements';
        $tableA = $wpdb->prefix . 'cnm_entitlement_audit_log';
        foreach ($createdEntitlementIds as $eId) {
            $wpdb->delete($tableE, ['id' => $eId]);
            $wpdb->delete($tableA, ['entitlement_id' => $eId]);
        }
    }
    if (!empty($createdGenericFixtures)) {
        foreach ($createdGenericFixtures as $f) {
            $wpdb->delete($f['table'], [$f['id_col'] => $f['id']]);
        }
    }
    if (!empty($createdUserIds)) {
        remove_all_actions('delete_user');
        remove_all_actions('deleted_user');
        foreach ($createdUserIds as $uId) {
            wp_delete_user($uId);
        }
    }

    $row24Post = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
    assertGap(
        $row24Post && (int) $row24Post->student_id === 95 && $row24Post->updated_at === '2026-10-16 13:44:05',
        'Invariant Post-Check: Student 95 row 24 remained 100% intact',
        "Row 24 student_id: {$row24Post->student_id}, updated_at: {$row24Post->updated_at}"
    );

    global $passCount, $failCount;
    echo PHP_EOL . "------------------------------------------------------" . PHP_EOL;
    echo "TEST SUMMARY: Passed: {$passCount} | Failed: {$failCount}" . PHP_EOL;
    echo "------------------------------------------------------" . PHP_EOL;
});

$repo = new EntitlementRepository();
$view = cnm_app(View::class) ?: new View();
$assets = cnm_app(AssetManager::class) ?: new AssetManager();
$adminCtrl = new AdminController($view, $assets);

// =========================================================================
// TEST 1: TWO INDEPENDENT PROCESSES GRANTING SAME IDENTITY CONCURRENTLY
// =========================================================================
echo PHP_EOL . "--- [TEST 1: TWO INDEPENDENT PROCESSES CONCURRENT GRANT] ---" . PHP_EOL;

$student1 = createTestStudent('student_conc', $runId, $createdUserIds);
$ready1A = sys_get_temp_dir() . '/ready_grant_a_' . wp_generate_uuid4() . '.flag';
$ready1B = sys_get_temp_dir() . '/ready_grant_b_' . wp_generate_uuid4() . '.flag';
$barrier1 = sys_get_temp_dir() . '/barrier_grant_' . wp_generate_uuid4() . '.flag';
$out1A = sys_get_temp_dir() . '/out_grant_a_' . wp_generate_uuid4() . '.json';
$out1B = sys_get_temp_dir() . '/out_grant_b_' . wp_generate_uuid4() . '.json';

@unlink($ready1A); @unlink($ready1B); @unlink($barrier1); @unlink($out1A); @unlink($out1B);

$cmdBase = "\"{$phpBinary}\" -c \"{$phpIni}\" \"{$workerScript}\" --action=grant_entitlement --student_id={$student1} --product=refocus --source=order_purchase --reference_id=concurrent_order_99 --barrier_file=\"{$barrier1}\"";
$cmd1A = $cmdBase . " --ready_file=\"{$ready1A}\" --out_file=\"{$out1A}\"";
$cmd1B = $cmdBase . " --ready_file=\"{$ready1B}\" --out_file=\"{$out1B}\"";

$desc = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
$p1A = proc_open($cmd1A, $desc, $pipes1A);
$p1B = proc_open($cmd1B, $desc, $pipes1B);

// Wait for both workers to reach readiness barrier
$waitStart = microtime(true);
$bothReady = false;
while (microtime(true) - $waitStart < 6.0) {
    if (file_exists($ready1A) && file_exists($ready1B)) {
        $bothReady = true;
        break;
    }
    usleep(1000);
}
assertGap($bothReady, 'Both independent grant workers reached readiness barrier');

// Release barrier so both workers fire grantEntitlement simultaneously
touch($barrier1);

$stdout1A = stream_get_contents($pipes1A[1]); fclose($pipes1A[0]); fclose($pipes1A[1]); fclose($pipes1A[2]);
$stdout1B = stream_get_contents($pipes1B[1]); fclose($pipes1B[0]); fclose($pipes1B[1]); fclose($pipes1B[2]);

$exit1A = proc_close($p1A);
$exit1B = proc_close($p1B);

$res1A = json_decode(@file_get_contents($out1A), true);
$res1B = json_decode(@file_get_contents($out1B), true);

assertGap($exit1A === 0 && $exit1B === 0, 'Both concurrent grant workers exited with code 0', "Exit 1A: {$exit1A}, Exit 1B: {$exit1B}, Err 1A: " . ($res1A['error'] ?? '') . ", Err 1B: " . ($res1B['error'] ?? ''));
assertGap(!empty($res1A['success']) && !empty($res1B['success']), 'Both worker outputs report success: true');

$entRows1 = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
    $student1
), ARRAY_A);
assertGap(count($entRows1) === 1, 'Database contains EXACTLY 1 unique entitlement row (no duplicate creation)');
$createdEntitlementIds[] = (int) $entRows1[0]['id'];

$auditRows1 = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d AND product_code = 'refocus'",
    $student1
), ARRAY_A);
assertGap(count($auditRows1) === 1, 'Audit log contains EXACTLY 1 grant entry for the unique record');

@unlink($ready1A); @unlink($ready1B); @unlink($barrier1); @unlink($out1A); @unlink($out1B);

// =========================================================================
// TEST 2: LOCK HELD ELSEWHERE - ACTUAL GRANT TIMES OUT WITHOUT WRITES
// =========================================================================
echo PHP_EOL . "--- [TEST 2: LOCK HELD ELSEWHERE - TIMEOUT WITH ZERO WRITES] ---" . PHP_EOL;

$student2 = createTestStudent('student_lock', $runId, $createdUserIds);
$ready2 = sys_get_temp_dir() . '/ready_lock_' . wp_generate_uuid4() . '.flag';
$barrier2 = sys_get_temp_dir() . '/barrier_lock_' . wp_generate_uuid4() . '.flag';
$out2 = sys_get_temp_dir() . '/out_lock_' . wp_generate_uuid4() . '.json';
@unlink($ready2); @unlink($barrier2); @unlink($out2);

// Launch background worker that acquires and holds student lock until barrier is released
$cmdLock = "\"{$phpBinary}\" -c \"{$phpIni}\" \"{$workerScript}\" --action=hold_lock --student_id={$student2} --ready_file=\"{$ready2}\" --barrier_file=\"{$barrier2}\" --out_file=\"{$out2}\"";
$pLock = proc_open($cmdLock, $desc, $pipesLock);

// Wait for worker to acquire lock
$waitStart = microtime(true);
$lockHeld = false;
while (microtime(true) - $waitStart < 5.0) {
    if (file_exists($ready2)) {
        $lockHeld = true;
        break;
    }
    usleep(1000);
}
assertGap($lockHeld, "Background worker successfully acquired advisory lock for student {$student2}");

// In this process, attempt grant with 1 second timeout while lock is held
$timedOut = false;
$timeoutEx = null;
try {
    $repo->grantEntitlement($student2, 'rise', [
        'source'       => 'test_timeout',
        'is_unlimited' => true,
        'lock_timeout' => 1
    ]);
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'lock busy') !== false || strpos($e->getMessage(), 'Could not acquire') !== false) {
        $timedOut = true;
        $timeoutEx = $e->getMessage();
    }
}

assertGap($timedOut, "grantEntitlement timed out throwing RuntimeException on busy lock", "Exception: {$timeoutEx}");

// Assert zero rows were written to DB
$entRows2 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $student2), ARRAY_A);
assertGap(count($entRows2) === 0, 'Zero entitlement rows written during lock timeout');

$auditRows2 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d", $student2), ARRAY_A);
assertGap(count($auditRows2) === 0, 'Zero audit log rows written during lock timeout');

// Release worker: touch barrier file
touch($barrier2);

// Wait for worker to finish and release lock
fclose($pipesLock[0]); fclose($pipesLock[1]); fclose($pipesLock[2]);
$exitLock = proc_close($pLock);
assertGap($exitLock === 0, "Lock worker exited cleanly with code 0");

// Subsequent grant must succeed cleanly now that lock is released
$legitGrant2 = $repo->grantEntitlement($student2, 'rise', [
    'source'       => 'test_timeout',
    'is_unlimited' => true,
    'lock_timeout' => 5
]);
assertGap(!empty($legitGrant2['id']), "Subsequent legitimate grant succeeds immediately after lock released (ID: {$legitGrant2['id']})");
$createdEntitlementIds[] = (int) $legitGrant2['id'];
@unlink($ready2); @unlink($out2);

// =========================================================================
// TEST 3: CONTROLLED ENTITLEMENT-INSERT FAILURE (ROLLBACK, 0 ROWS, LOCK RELEASED)
// =========================================================================
echo PHP_EOL . "--- [TEST 3: CONTROLLED ENTITLEMENT INSERT FAILURE & LOCK RELEASE] ---" . PHP_EOL;

$student3 = createTestStudent('student_fail_ins', $runId, $createdUserIds);

// Hook query filter to force INSERT into cnm_entitlements to fail
$filterFailInsert = function(string $query) {
    if (strpos($query, 'INSERT INTO') !== false && strpos($query, 'cnm_entitlements') !== false) {
        return "SELECT BogusSyntaxError_ForcedInsertFailure";
    }
    return $query;
};

add_filter('query', $filterFailInsert);

$insertFailed = false;
try {
    $repo->grantEntitlement($student3, 'rewire', [
        'source'       => 'insert_fail_test',
        'is_unlimited' => true
    ]);
} catch (\Throwable $e) {
    $insertFailed = true;
} finally {
    remove_filter('query', $filterFailInsert);
}

assertGap($insertFailed, 'grantEntitlement failed under controlled database insert error');

$entRows3 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $student3), ARRAY_A);
assertGap(count($entRows3) === 0, 'Zero entitlement rows exist after forced insert failure (clean rollback)');

$auditRows3 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d", $student3), ARRAY_A);
assertGap(count($auditRows3) === 0, 'Zero audit log rows exist after forced insert failure');

assertGap($repo->getTransactionDepth() === 0, 'Transaction depth returned to 0 after failure rollback');

// Assert lock was cleanly released: IS_FREE_LOCK returns 1
$isLockFree = (int) $wpdb->get_var($wpdb->prepare("SELECT IS_FREE_LOCK(%s)", "cnm_ent_u{$student3}"));
assertGap($isLockFree === 1, "Advisory lock cnm_ent_u{$student3} was cleanly released in finally block");

// =========================================================================
// TEST 4: CONTROLLED AUDIT-LOG FAILURE (ROLLBACK, 0 ENTITLEMENT ROWS SURVIVE)
// =========================================================================
echo PHP_EOL . "--- [TEST 4: CONTROLLED AUDIT LOG FAILURE & ATOMIC ROLLBACK] ---" . PHP_EOL;

$student4 = createTestStudent('student_fail_aud', $runId, $createdUserIds);

// Hook query filter to force INSERT into cnm_entitlement_audit_log to fail
$filterFailAudit = function(string $query) {
    if (strpos($query, 'INSERT INTO') !== false && strpos($query, 'cnm_entitlement_audit_log') !== false) {
        return "SELECT BogusSyntaxError_ForcedAuditFailure";
    }
    return $query;
};

add_filter('query', $filterFailAudit);

$auditFailed = false;
try {
    $repo->grantEntitlement($student4, 'refocus', [
        'source'       => 'audit_fail_test',
        'is_unlimited' => true
    ]);
} catch (\Throwable $e) {
    $auditFailed = true;
} finally {
    remove_filter('query', $filterFailAudit);
}

assertGap($auditFailed, 'grantEntitlement failed under controlled audit log insert error');

$entRows4 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $student4), ARRAY_A);
assertGap(count($entRows4) === 0, 'Zero entitlement rows survived audit log failure (atomic transaction rolled back entitlement insert)');

$auditRows4 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d", $student4), ARRAY_A);
assertGap(count($auditRows4) === 0, 'Zero audit log rows exist after forced audit failure');

$isLockFree4 = (int) $wpdb->get_var($wpdb->prepare("SELECT IS_FREE_LOCK(%s)", "cnm_ent_u{$student4}"));
assertGap($isLockFree4 === 1, "Advisory lock cnm_ent_u{$student4} was cleanly released");

// =========================================================================
// TEST 5: UNSUPPORTED UNCOORDINATED RAW EXTERNAL TRANSACTION REJECTED BEFORE MUTATION
// =========================================================================
echo PHP_EOL . "--- [TEST 5: UNSUPPORTED RAW EXTERNAL TRANSACTION REJECTED BEFORE MUTATION] ---" . PHP_EOL;

$student5 = createTestStudent('student_outer_tx', $runId, $createdUserIds);

// External caller starts transaction directly on MySQL without using coordinator
$wpdb->query('START TRANSACTION');

$rawTxRejected = false;
try {
    // Attempting mutation inside an uncoordinated raw external transaction must be rejected before mutation
    $repo->grantEntitlement($student5, 'rise', [
        'source'       => 'outer_tx_test',
        'is_unlimited' => true
    ]);
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Unsupported transaction state') !== false) {
        $rawTxRejected = true;
    }
} finally {
    $wpdb->query('ROLLBACK');
}

assertGap($rawTxRejected, 'Uncoordinated raw external transaction strictly rejected before mutation');

// Now demonstrate proper coordinated outer transaction usage
$repo->beginTransaction();
$grant5 = $repo->grantEntitlement($student5, 'rise', [
    'source'       => 'outer_tx_test',
    'is_unlimited' => true
]);
assertGap(!empty($grant5['id']), "Inner grant succeeded inside coordinated outer transaction (ID: {$grant5['id']})");

// Outer rollback completely undid inner grant
$repo->rollbackTransaction();

$entRows5 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $student5), ARRAY_A);
assertGap(count($entRows5) === 0, 'Outer rollback completely undid inner grant (zero entitlement rows survived)');

$auditRows5 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d", $student5), ARRAY_A);
assertGap(count($auditRows5) === 0, 'Outer rollback completely undid inner audit record');

// =========================================================================
// TEST 6: INNER FAILURE CAUGHT BY CALLER FOLLOWED BY ATTEMPTED COMMIT
// =========================================================================
echo PHP_EOL . "--- [TEST 6: ROLLBACK-ONLY COORDINATOR PREVENTS PARTIAL COMMIT] ---" . PHP_EOL;

$student6 = createTestStudent('student_rb_only', $runId, $createdUserIds);

$repo->beginTransaction(); // Depth 1 (outer)

// Outer caller does a valid grant first
$grant6A = $repo->grantEntitlement($student6, 'refocus', [
    'source'       => 'partial_test_valid',
    'is_unlimited' => true
]);
assertGap(!empty($grant6A['id']), "Outer transaction successfully performed initial valid grant (ID: {$grant6A['id']})");

// Next, outer caller attempts a second mutation where an actual database/audit failure occurs in a nested transaction
$failNextAudit6 = false;
$auditFilter6 = function($query) use (&$failNextAudit6, $student6) {
    if ($failNextAudit6 && strpos($query, 'cnm_entitlement_audit_log') !== false && strpos($query, (string)$student6) !== false) {
        return "SELECT BogusColumn_ForcedAuditFailure_Test6";
    }
    return $query;
};
add_filter('query', $auditFilter6, 1);

$failNextAudit6 = true;
$innerErrorCaught = false;
try {
    $repo->grantEntitlement($student6, 'rise', [
        'source'       => 'partial_test_fail',
        'is_unlimited' => true
    ]);
} catch (\Throwable $e) {
    $innerErrorCaught = true;
    // Outer caller intentionally or negligently attempts to catch and swallow the error
} finally {
    $failNextAudit6 = false;
    remove_filter('query', $auditFilter6, 1);
}

assertGap($innerErrorCaught, 'Nested grant threw exception due to controlled audit database failure');
assertGap($repo->getTransactionDepth() === 1, 'Depth is strictly 1 immediately after nested failure (retains outer transaction ownership)');
assertGap(EntitlementRepository::isRollbackOnly(), 'Coordinator marked transaction as rollback-only after inner failure');

// Verify student lock remains owned immediately after nested failure
$lockName6 = "cnm_ent_u{$student6}";
$connId = (int)$wpdb->get_var('SELECT CONNECTION_ID()');
$lockHolder = (int)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)', $lockName6));
assertGap($lockHolder === $connId, "Student lock cnm_ent_u{$student6} remains owned by current connection immediately after nested failure");
$isFree6 = (int)$wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lockName6));
assertGap($isFree6 === 0, "Student lock is not free (IS_FREE_LOCK returns 0)");

// Another connection cannot acquire that lock until full rollback
$separateDb6 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb6->set_prefix($wpdb->prefix);
$sepLockAcquire = (int)$separateDb6->get_var($separateDb6->prepare('SELECT GET_LOCK(%s, 0)', $lockName6));
assertGap($sepLockAcquire === 0, 'Another database connection CANNOT acquire the student lock until full rollback');

// Now caller attempts to commit the outer transaction: must be strictly rejected!
$commitRejected = false;
try {
    $repo->commitTransaction();
} catch (\Throwable $e) {
    $commitRejected = true;
}

assertGap($commitRejected, 'Outer commitTransaction was strictly rejected due to rollback-only state');

// Verify from a SEPARATE database connection that neither mutation nor audit records persisted!
$sepEntRows6 = $separateDb6->get_results($separateDb6->prepare(
    "SELECT * FROM {$separateDb6->prefix}cnm_entitlements WHERE student_id = %d",
    $student6
), ARRAY_A);
assertGap(count($sepEntRows6) === 0, 'Separate DB connection confirms ZERO entitlement rows survived (neither first nor second mutation persisted)');

$sepAuditRows6 = $separateDb6->get_results($separateDb6->prepare(
    "SELECT * FROM {$separateDb6->prefix}cnm_entitlement_audit_log WHERE student_id = %d",
    $student6
), ARRAY_A);
assertGap(count($sepAuditRows6) === 0, 'Separate DB connection confirms ZERO audit log rows survived (complete rollback)');

// Verify that another connection CAN acquire the lock after full rollback
$sepLockAfter = (int)$separateDb6->get_var($separateDb6->prepare('SELECT GET_LOCK(%s, 1)', $lockName6));
assertGap($sepLockAfter === 1, 'Another database connection CAN acquire the student lock immediately after full rollback');
$separateDb6->get_var($separateDb6->prepare('SELECT RELEASE_LOCK(%s)', $lockName6));
$separateDb6->close();

// =========================================================================
// TEST 7: ADMIN WORKFLOW: REVOKE -> RE-ENABLE USES REINSTATEENTITLEMENT
// =========================================================================
echo PHP_EOL . "--- [TEST 7: ADMIN REVOKE -> RE-ENABLE USES REINSTATEMENT] ---" . PHP_EOL;

$student7 = createTestStudent('student_reinstate', $runId, $createdUserIds);
$adminId = createTestAdmin($runId, $createdUserIds);

// Step 1: Admin grants rise with explicit unlimited duration
$adminCtrl->syncStudentPermissions($student7, [
    'rise'     => 1,
    'rewire'   => 0,
    'refocus'  => 0,
    'full_cnm' => 0
], $adminId, ['is_unlimited' => true]);

assertGap($repo->hasAccess($student7, 'rise'), "Step 1: Student has active access to 'rise'");

// Step 2: Admin revokes rise
$adminCtrl->syncStudentPermissions($student7, [
    'rise'     => 0,
    'rewire'   => 0,
    'refocus'  => 0,
    'full_cnm' => 0
], $adminId);

assertGap(!$repo->hasAccess($student7, 'rise'), "Step 2: Student access revoked");

// Step 3: Admin re-enables rise (toggles 0 -> 1)
// syncStudentPermissions must detect the revoked record and call reinstateEntitlement!
$adminCtrl->syncStudentPermissions($student7, [
    'rise'     => 1,
    'rewire'   => 0,
    'refocus'  => 0,
    'full_cnm' => 0
], $adminId);

assertGap($repo->hasAccess($student7, 'rise'), "Step 3: Student has active access after admin re-enables permission");

// Verify audit log has 'reinstate' action authored by $adminId
$reinstateAudit = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d AND product_code = 'rise' AND action = 'reinstate' ORDER BY id DESC LIMIT 1",
    $student7
), ARRAY_A);
assertGap(!empty($reinstateAudit), "Audit log recorded action='reinstate'");
assertGap((int)($reinstateAudit['actor_id'] ?? 0) === $adminId, "Reinstatement audit recorded admin actor ID ({$adminId})");

// Verify unauthorized actor capability check
$nonAdminId = createTestStudent('non_admin', $runId, $createdUserIds);
$unauthBlocked = false;
try {
    $adminCtrl->syncStudentPermissions($student7, ['rise' => 0], $nonAdminId);
} catch (\InvalidArgumentException $e) {
    if (strpos($e->getMessage(), 'manage_options') !== false) {
        $unauthBlocked = true;
    }
}
assertGap($unauthBlocked, "Non-admin actor without manage_options strictly rejected by syncStudentPermissions");

// =========================================================================
// TEST 8: EXPLICIT FINITE GRANT AND UNCHANGED SAVE PRESERVING EXPIRY
// =========================================================================
echo PHP_EOL . "--- [TEST 8: FINITE EXPIRY & UNCHANGED SAVE TERM PRESERVATION] ---" . PHP_EOL;

$student8 = createTestStudent('student_finite', $runId, $createdUserIds);
$finiteExpiry = date('Y-m-d H:i:s', strtotime('+60 days'));

// Admin provisions student with explicit finite expiry for refocus
$adminCtrl->syncStudentPermissions($student8, [
    'refocus'  => 1,
    'rewire'   => 0,
    'rise'     => 0,
    'full_cnm' => 0
], $adminId, [
    'refocus' => [
        'is_unlimited' => false,
        'expires_at'   => $finiteExpiry
    ]
]);

$finiteRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
    $student8
), ARRAY_A);
assertGap(!empty($finiteRow), "Explicit finite grant created successfully");
assertGap((int)$finiteRow['is_unlimited'] === 0, "is_unlimited is explicitly 0");
assertGap($finiteRow['expires_at'] === $finiteExpiry, "expires_at set to explicit target date ({$finiteExpiry})");

// Admin performs unchanged save (e.g. toggles disabled or resets password)
$adminCtrl->syncStudentPermissions($student8, [
    'refocus'  => 1, // unchanged!
    'rewire'   => 0,
    'rise'     => 0,
    'full_cnm' => 0
], $adminId);

$finiteRowAfter = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
    $student8
), ARRAY_A);
assertGap(count($finiteRowAfter) === 1, "Unchanged save did NOT create additional grant (count remains 1)");
assertGap((int)$finiteRowAfter[0]['is_unlimited'] === 0, "Finite status (is_unlimited=0) perfectly preserved");
assertGap($finiteRowAfter[0]['expires_at'] === $finiteExpiry, "Original expiry date preserved untouched");

// =========================================================================
// TEST 9: NULL VS MEASURED ZERO IN DTO AND TEMPLATE OUTPUT
// =========================================================================
echo PHP_EOL . "--- [TEST 9: NULL VS MEASURED ZERO REDACTION DISTINCTION] ---" . PHP_EOL;

$dashRepo = cnm_app(DashboardRepository::class) ?: new DashboardRepository();
$brainDumpRepo = cnm_app(BrainDumpRepository::class) ?: new BrainDumpRepository();
$testRepo = cnm_app(TestRepository::class) ?: new TestRepository();
$missionService = cnm_app(MissionService::class) ?: new MissionService(new \CNM\Dashboard\Modules\MissionEngine\Database\MissionRepository(), new ArrayCache());
$aggregator = new DashboardAggregatorService($dashRepo, new ArrayCache(), $brainDumpRepo, $testRepo, $missionService);

// 9A: Unentitled Student
$student9Unentitled = createTestStudent('student_unent', $runId, $createdUserIds);
$dtoUnent = $aggregator->getDashboardData($student9Unentitled, $student9Unentitled);

assertGap($dtoUnent->panicScore === null, "Unentitled student: panicScore is NULL (not 0)");
assertGap($dtoUnent->fearCount === null, "Unentitled student: fearCount is NULL (not 0)");
assertGap($dtoUnent->cognitiveBugsCount === null, "Unentitled student: cognitiveBugsCount is NULL (not 0)");
assertGap($dtoUnent->readinessScore === null, "Unentitled student: readinessScore is NULL (not 0)");
assertGap(($dtoUnent->availability['panic_score'] ?? '') === 'unavailable', "Availability metadata indicates 'unavailable'");

// 9B: Parent Caller (Redacted Private Behavioral Data)
$student9WithData = createTestStudent('student_data', $runId, $createdUserIds);
$parentId9 = createTestStudent('parent_actor', $runId, $createdUserIds);
$uParent9 = new WP_User($parentId9);
$uParent9->set_role('parent');

// Link parent to student in cnm_parent_student_mappings
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'         => $parentId9,
    'student_id'        => $student9WithData,
    'relationship_type' => 'parent',
    'share_token'       => wp_generate_password(32, false),
    'created_at'        => current_time('mysql'),
]);
$createdGenericFixtures[] = ['table' => "{$wpdb->prefix}cnm_parent_student_mappings", 'id_col' => 'mapping_id', 'id' => (int)$wpdb->insert_id];

// Entitle student to RISE and REWIRE
$repo->grantEntitlement($student9WithData, 'rise', ['source' => 'admin_grant', 'is_unlimited' => true]);
$repo->grantEntitlement($student9WithData, 'rewire', ['source' => 'admin_grant', 'is_unlimited' => true]);

// Insert legitimate assessment scores
$wpdb->insert("{$wpdb->prefix}cnm_panic_trigger_detector", [
    'student_id'      => $student9WithData,
    'panic_score'     => 42,
    'primary_trigger' => 'Time constraint fear',
    'created_at'      => current_time('mysql', 1)
]);
$createdGenericFixtures[] = ['table' => "{$wpdb->prefix}cnm_panic_trigger_detector", 'id_col' => 'id', 'id' => (int)$wpdb->insert_id];

// Parent view of student
$dtoParent = $aggregator->getDashboardData($student9WithData, $parentId9);
assertGap($dtoParent->panicScore === null, "Parent view: private panicScore is NULL (redacted)");
assertGap(($dtoParent->availability['panic_score'] ?? '') === 'redacted', "Availability metadata indicates 'redacted'");

// 9C: Entitled Student with REAL MEASURED ZERO SCORE
$student9Zero = createTestStudent('student_zero', $runId, $createdUserIds);
$repo->grantEntitlement($student9Zero, 'rise', ['source' => 'admin_grant', 'is_unlimited' => true]);

// Student legitimately tested and scored a measured 0 panic score
$wpdb->insert("{$wpdb->prefix}cnm_panic_trigger_detector", [
    'student_id'      => $student9Zero,
    'panic_score'     => 0, // Legitimate measured ZERO
    'primary_trigger' => 'None',
    'created_at'      => current_time('mysql', 1)
]);
$createdGenericFixtures[] = ['table' => "{$wpdb->prefix}cnm_panic_trigger_detector", 'id_col' => 'id', 'id' => (int)$wpdb->insert_id];

$dtoZero = $aggregator->getDashboardData($student9Zero, $student9Zero);
assertGap($dtoZero->panicScore === 0, "Entitled student with measured 0 score: panicScore is INTEGER 0 (strictly === 0, not null)");
assertGap(($dtoZero->availability['panic_score'] ?? '') === 'available', "Availability metadata indicates 'available'");

// 9D: Template Rendering Output Verification
// Simulate template logic from overview.php:
$renderMetric = function(?int $val, string $avail, string $unit) {
    if ($val === null) {
        return $avail === 'redacted' ? 'Private' : 'Unavailable';
    }
    return $val . $unit;
};

$renderedUnent = $renderMetric($dtoUnent->panicScore, $dtoUnent->availability['panic_score'] ?? '', '/100');
$renderedParent = $renderMetric($dtoParent->panicScore, $dtoParent->availability['panic_score'] ?? '', '/100');
$renderedZero = $renderMetric($dtoZero->panicScore, $dtoZero->availability['panic_score'] ?? '', '/100');

assertGap($renderedUnent === 'Unavailable', "Template renders 'Unavailable' for unentitled student (NOT '0/100')");
assertGap($renderedParent === 'Private', "Template renders 'Private' for parent caller viewing private metric (NOT '0/100')");
assertGap($renderedZero === '0/100', "Template renders '0/100' for legitimate measured zero score");

// =========================================================================
// TEST 10: CACHED ACCESS AFTER AN OUTER ROLLBACK
// =========================================================================
echo PHP_EOL . "--- [TEST 10: CACHED ACCESS AFTER AN OUTER ROLLBACK] ---" . PHP_EOL;

$student10 = createTestStudent('student_cache_rb', $runId, $createdUserIds);

$repo->beginTransaction();
$grant10 = $repo->grantEntitlement($student10, 'refocus', [
    'source'       => 'test_cache_grant',
    'is_unlimited' => true
]);
assertGap(!empty($grant10['id']), "Grant succeeded inside uncommitted outer transaction");

// Evaluate and prime cache while transaction is open
$cachedDuringTx = $repo->hasAccess($student10, 'refocus');
assertGap($cachedDuringTx === true, "hasAccess evaluates as true and primes in-memory cache during active transaction");

// Outermost rollback is executed
$repo->rollbackTransaction();

// Query access immediately after rollback: cache MUST be evicted!
$accessAfterRollback = $repo->hasAccess($student10, 'refocus');
assertGap($accessAfterRollback === false, "Cached access strictly evicted after outer rollback (hasAccess returns false)");

// Verify from separate connection that zero rows exist in DB
$separateDb10 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb10->set_prefix($wpdb->prefix);
$sepEnt10 = $separateDb10->get_results($separateDb10->prepare(
    "SELECT * FROM {$separateDb10->prefix}cnm_entitlements WHERE student_id = %d",
    $student10
), ARRAY_A);
assertGap(count($sepEnt10) === 0, "Separate DB connection confirms zero rows exist after outer rollback");
$separateDb10->close();

// =========================================================================
// TEST 11: RAW EXTERNAL COMMIT AFTER AN INNER FAILURE
// =========================================================================
echo PHP_EOL . "--- [TEST 11: RAW EXTERNAL COMMIT AFTER AN INNER FAILURE] ---" . PHP_EOL;

$student11 = createTestStudent('student_raw_commit', $runId, $createdUserIds);

// Coordinated transaction begins
$repo->beginTransaction();

// First grant succeeds
$grant11A = $repo->grantEntitlement($student11, 'rewire', [
    'source'       => 'raw_commit_valid',
    'is_unlimited' => true
]);
assertGap(!empty($grant11A['id']), "First grant succeeded inside coordinated transaction (ID: {$grant11A['id']})");

// Inner failure occurs on second grant
$failAuditRaw11 = false;
$auditFilterRaw11 = function($query) use (&$failAuditRaw11, $student11) {
    if ($failAuditRaw11 && strpos($query, 'cnm_entitlement_audit_log') !== false && strpos($query, (string)$student11) !== false) {
        return "SELECT BogusColumn_ForcedAuditFailure_RawCommit";
    }
    return $query;
};
add_filter('query', $auditFilterRaw11, 1);
$failAuditRaw11 = true;
try {
    $repo->grantEntitlement($student11, 'rise', [
        'source'       => 'raw_commit_fail',
        'is_unlimited' => true
    ]);
} catch (\Throwable $e) {
    // Swallowed inner error
} finally {
    $failAuditRaw11 = false;
    remove_filter('query', $auditFilterRaw11, 1);
}

assertGap(EntitlementRepository::isRollbackOnly(), "Coordinator flagged transaction as rollback-only after inner failure");

// External code attempts raw COMMIT query
$rawCommitBlocked = false;
try {
    $wpdb->query('COMMIT');
} catch (\Throwable $e) {
    $rawCommitBlocked = true;
}

assertGap($rawCommitBlocked, "Raw external COMMIT was intercepted and blocked due to rollback-only state");

// Coordinator performs rollback
$repo->rollbackTransaction();

// Verify from separate connection that zero rows survived
$separateDb11 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb11->set_prefix($wpdb->prefix);
$sepEnt11 = $separateDb11->get_results($separateDb11->prepare(
    "SELECT * FROM {$separateDb11->prefix}cnm_entitlements WHERE student_id = %d",
    $student11
), ARRAY_A);
assertGap(count($sepEnt11) === 0, "Separate DB connection confirms zero rows persisted after raw commit rejection and rollback");
$separateDb11->close();

assertGap($repo->hasAccess($student11, 'rewire') === false, "Student does not have cached access after rollback");

// =========================================================================
// TEST 12: SECOND WORKER ATTEMPTING MUTATION BEFORE FIRST OUTER TRANSACTION ENDS
// =========================================================================
echo PHP_EOL . "--- [TEST 12: SECOND WORKER MUTATION LOCK CONTENTION DURING OUTER TRANSACTION] ---" . PHP_EOL;

$student12 = createTestStudent('student_lock_tx', $runId, $createdUserIds);

// Process 1 starts outer transaction
$repo->beginTransaction();
$grant12A = $repo->grantEntitlement($student12, 'refocus', [
    'source'       => 'proc1_grant',
    'is_unlimited' => true
]);
assertGap(!empty($grant12A['id']), "Process 1 successfully performed grant inside outer transaction (ID: {$grant12A['id']})");

// Process 1 has finished grantEntitlement, but transactionDepth is 1: lock is STILL HELD!
$worker12OutFile = sys_get_temp_dir() . '/worker12_out_' . wp_rand(1000, 9999) . '.json';
$worker12Cmd = "\"{$phpBinary}\" -c \"{$phpIni}\" \"{$workerScript}\" --action=grant_entitlement --student_id={$student12} --product=rise --source=worker2_grant --reference_id=w2 --lock_timeout=1 --out_file=\"{$worker12OutFile}\"";

$desc = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
];
$proc12 = proc_open($worker12Cmd, $desc, $pipes);
if (is_resource($proc12)) {
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode12 = proc_close($proc12);
} else {
    $exitCode12 = -1;
}

assertGap($exitCode12 !== 0, "Second worker failed to acquire lock while outer transaction was uncommitted (exit code: {$exitCode12})");

$worker12Result = file_exists($worker12OutFile) ? json_decode(file_get_contents($worker12OutFile), true) : null;
if (file_exists($worker12OutFile)) @unlink($worker12OutFile);

assertGap(!empty($worker12Result) && $worker12Result['success'] === false, "Second worker reported failure during uncommitted outer transaction");
assertGap(strpos($worker12Result['error'] ?? '', 'lock busy') !== false, "Second worker error confirmed lock busy: " . ($worker12Result['error'] ?? ''));

// Verify from separate DB connection that Worker 2 wrote 0 rows
$separateDb12 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb12->set_prefix($wpdb->prefix);
$sepEnt12 = $separateDb12->get_results($separateDb12->prepare(
    "SELECT * FROM {$separateDb12->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'rise'",
    $student12
), ARRAY_A);
assertGap(count($sepEnt12) === 0, "Separate DB connection confirms zero rows written by Worker 2 during lock contention");
$separateDb12->close();

// Process 1 commits outer transaction, releasing lock
$repo->commitTransaction();

// Subsequent grant succeeds now that lock was released on outer commit
$grant12B = $repo->grantEntitlement($student12, 'rise', [
    'source'       => 'subsequent_legit_grant',
    'is_unlimited' => true
]);
assertGap(!empty($grant12B['id']), "Subsequent grant succeeded immediately after outer transaction committed and released lock (ID: {$grant12B['id']})");

// =========================================================================
// TEST 13: REAL ADMIN FORM SUBMISSION WORKFLOW
// =========================================================================
echo PHP_EOL . "--- [TEST 13: REAL ADMIN FORM SUBMISSION WORKFLOW] ---" . PHP_EOL;

$admin13 = createTestAdmin($runId, $createdUserIds);
wp_set_current_user($admin13);

$capturedRedirect = null;
$redirectHook = function($location) use (&$capturedRedirect) {
    $capturedRedirect = $location;
    throw new \Exception("REDIRECT:" . $location);
};
add_filter('wp_redirect', $redirectHook, 10, 1);

// 13A: Provision New Student with EXPLICIT UNLIMITED
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'cnm_admin_create_student_nonce' => wp_create_nonce('cnm_admin_create_student_action'),
    'name'          => 'Admin Form Unlimited Student',
    'email'         => "prov_unlimited_{$runId}@example.com",
    'password'      => 'StrongPass123!@#',
    'access_level'  => 'full',
    'duration_type' => 'unlimited',
];

$capturedRedirect = null;
try {
    $adminCtrl->createStudent();
} catch (\Throwable $e) {
    // caught redirect
}

assertGap($capturedRedirect !== null && strpos($capturedRedirect, 'success_msg') !== false, "13A: Admin provision with explicit unlimited redirected with success_msg");
$user13A = get_user_by('email', "prov_unlimited_{$runId}@example.com");
assertGap($user13A !== false, "13A: Student user account created successfully in database");
if ($user13A) {
    $createdUserIds[] = (int)$user13A->ID;
    $ents13A = $repo->getStudentEntitlements((int)$user13A->ID);
    assertGap(count($ents13A) >= 3, "13A: Entitlements granted across pillars (count: " . count($ents13A) . ")");
    assertGap((int)$ents13A[0]['is_unlimited'] === 1 && $ents13A[0]['expires_at'] === null, "13A: Entitlement term is explicitly unlimited (is_unlimited=1, expires_at=null)");
}

// 13B: Provision New Student with EXPLICIT FINITE
$_POST = [
    'cnm_admin_create_student_nonce' => wp_create_nonce('cnm_admin_create_student_action'),
    'name'          => 'Admin Form Finite Student',
    'email'         => "prov_finite_{$runId}@example.com",
    'password'      => 'StrongPass123!@#',
    'access_level'  => 'rise',
    'duration_type' => 'finite',
    'expires_at'    => '2027-04-30',
];

$capturedRedirect = null;
try {
    $adminCtrl->createStudent();
} catch (\Throwable $e) {
    // caught redirect
}

assertGap($capturedRedirect !== null && strpos($capturedRedirect, 'success_msg') !== false, "13B: Admin provision with explicit finite redirected with success_msg");
$user13B = get_user_by('email', "prov_finite_{$runId}@example.com");
assertGap($user13B !== false, "13B: Finite student user account created successfully in database");
if ($user13B) {
    $createdUserIds[] = (int)$user13B->ID;
    $ents13B = $repo->getStudentEntitlements((int)$user13B->ID);
    assertGap(count($ents13B) === 1, "13B: Exactly 1 entitlement granted (rise)");
    assertGap((int)$ents13B[0]['is_unlimited'] === 0, "13B: Entitlement is_unlimited is explicitly 0");
    assertGap(strpos($ents13B[0]['expires_at'], '2027-04-30') === 0, "13B: Expiration date matches target (2027-04-30)");
}

// 13C: Provision New Student with OMITTED DURATION (Strictly Rejected)
$_POST = [
    'cnm_admin_create_student_nonce' => wp_create_nonce('cnm_admin_create_student_action'),
    'name'          => 'Admin Form Omitted Student',
    'email'         => "prov_omitted_{$runId}@example.com",
    'password'      => 'StrongPass123!@#',
    'access_level'  => 'rise',
    // duration_type omitted!
];

$capturedRedirect = null;
try {
    $adminCtrl->createStudent();
} catch (\Throwable $e) {
    // caught redirect
}

assertGap($capturedRedirect !== null && strpos($capturedRedirect, 'error_msg') !== false, "13C: Admin provision with omitted duration strictly redirected with error_msg");
assertGap(strpos($capturedRedirect, 'duration+choice') !== false || strpos($capturedRedirect, 'duration') !== false, "13C: Error message explicitly mentions duration choice required");
$user13C = get_user_by('email', "prov_omitted_{$runId}@example.com");
assertGap($user13C === false, "13C: Student account was NOT created when duration choice was omitted");

// 13D: Update Permissions Form with EXPLICIT FINITE GRANT
$student13D = createTestStudent('student_perm_form', $runId, $createdUserIds);
$_POST = [
    'cnm_admin_permissions_nonce' => wp_create_nonce('cnm_admin_permissions_action'),
    'student_id'                  => $student13D,
    'access_rise'                 => '1',
    'access_rise_duration_type'   => 'finite',
    'access_rise_expires_at'      => '2027-08-20',
];

$capturedRedirect = null;
try {
    $adminCtrl->updatePermissions();
} catch (\Throwable $e) {
    // caught redirect
}

assertGap($capturedRedirect !== null && strpos($capturedRedirect, 'success_msg') !== false, "13D: Update permissions redirected with success_msg");
$ents13D = $repo->getStudentEntitlements($student13D);
assertGap(count($ents13D) === 1, "13D: Exactly 1 entitlement granted via permissions update form");
assertGap((int)$ents13D[0]['is_unlimited'] === 0 && strpos($ents13D[0]['expires_at'], '2027-08-20') === 0, "13D: Finite terms preserved (is_unlimited=0, expires_at=2027-08-20)");

// 13E: Unchanged Save Preserves Finite Terms Untouched
$_POST = [
    'cnm_admin_permissions_nonce' => wp_create_nonce('cnm_admin_permissions_action'),
    'student_id'                  => $student13D,
    'access_rise'                 => '1', // unchanged!
    // omitted duration options on unchanged save
];

$capturedRedirect = null;
try {
    $adminCtrl->updatePermissions();
} catch (\Throwable $e) {
    // caught redirect
}

assertGap($capturedRedirect !== null && strpos($capturedRedirect, 'success_msg') !== false, "13E: Unchanged save redirected with success_msg");
$ents13E = $repo->getStudentEntitlements($student13D);
assertGap(count($ents13E) === 1, "13E: Entitlement count unchanged (remains 1)");
assertGap((int)$ents13E[0]['is_unlimited'] === 0, "13E: Finite status is_unlimited=0 preserved untouched");
assertGap(strpos($ents13E[0]['expires_at'], '2027-08-20') === 0, "13E: Original expiration date preserved untouched");

remove_filter('wp_redirect', $redirectHook, 10);

// =========================================================================
// TEST 14: PROVE RELEASE_LOCK OCCURS STRICTLY AFTER SUCCESSFUL COMMIT/ROLLBACK EXECUTION
// =========================================================================
echo PHP_EOL . "--- [TEST 14: PROVE RELEASE_LOCK OCCURS STRICTLY AFTER DB EXECUTION] ---" . PHP_EOL;

$separateDb14 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb14->set_prefix($wpdb->prefix);

// 14A: Verify during COMMIT execution
$student14A = createTestStudent('student_rel_c', $runId, $createdUserIds);
$lockName14A = "cnm_ent_u{$student14A}";

$repo->beginTransaction();
$repo->grantEntitlement($student14A, 'rise', [
    'source'       => 'test_rel_c',
    'is_unlimited' => true
]);

$lockFreeDuringPreCommit = null;
$preCommitFilter = function($query) use (&$lockFreeDuringPreCommit, $lockName14A, $separateDb14) {
    if (preg_match('/^\s*COMMIT\b/i', $query)) {
        // Query lock status from separate DB connection during the pre-execution query filter
        $lockFreeDuringPreCommit = (int) $separateDb14->get_var($separateDb14->prepare('SELECT IS_FREE_LOCK(%s)', $lockName14A));
    }
    return $query;
};
add_filter('query', $preCommitFilter, 1);

$repo->commitTransaction();

remove_filter('query', $preCommitFilter, 1);

assertGap($lockFreeDuringPreCommit === 0, "14A: Advisory lock was STILL HELD during pre-execution COMMIT filter (IS_FREE_LOCK === 0)");
$lockFreePostCommit = (int) $separateDb14->get_var($separateDb14->prepare('SELECT IS_FREE_LOCK(%s)', $lockName14A));
assertGap($lockFreePostCommit === 1, "14A: Advisory lock released strictly AFTER successful COMMIT execution (IS_FREE_LOCK === 1)");

// 14B: Verify during ROLLBACK execution
$student14B = createTestStudent('student_rel_r', $runId, $createdUserIds);
$lockName14B = "cnm_ent_u{$student14B}";

$repo->beginTransaction();
$repo->grantEntitlement($student14B, 'refocus', [
    'source'       => 'test_rel_r',
    'is_unlimited' => true
]);

$lockFreeDuringPreRollback = null;
$preRollbackFilter = function($query) use (&$lockFreeDuringPreRollback, $lockName14B, $separateDb14) {
    if (preg_match('/^\s*ROLLBACK\b/i', $query) && !preg_match('/SAVEPOINT/i', $query)) {
        $lockFreeDuringPreRollback = (int) $separateDb14->get_var($separateDb14->prepare('SELECT IS_FREE_LOCK(%s)', $lockName14B));
    }
    return $query;
};
add_filter('query', $preRollbackFilter, 1);

$repo->rollbackTransaction();

remove_filter('query', $preRollbackFilter, 1);

assertGap($lockFreeDuringPreRollback === 0, "14B: Advisory lock was STILL HELD during pre-execution ROLLBACK filter (IS_FREE_LOCK === 0)");
$lockFreePostRollback = (int) $separateDb14->get_var($separateDb14->prepare('SELECT IS_FREE_LOCK(%s)', $lockName14B));
assertGap($lockFreePostRollback === 1, "14B: Advisory lock released strictly AFTER successful ROLLBACK execution (IS_FREE_LOCK === 1)");

$separateDb14->close();

// =========================================================================
// TEST 15: FAILED TRANSACTION STATEMENTS DO NOT FALSELY MARK COMPLETION
// =========================================================================
echo PHP_EOL . "--- [TEST 15: FAILED TRANSACTION STATEMENTS DO NOT FALSELY RESET STATE] ---" . PHP_EOL;

// 15A: Failed START TRANSACTION does not increment depth
$failStartFilter = function($query) {
    if (preg_match('/^\s*START TRANSACTION/i', $query)) {
        return "SELECT BogusSyntaxError_StartTx";
    }
    return $query;
};
add_filter('query', $failStartFilter, 1);

$startFailed = false;
try {
    $repo->beginTransaction();
} catch (\Throwable $e) {
    $startFailed = true;
} finally {
    remove_filter('query', $failStartFilter, 1);
}
assertGap($startFailed, "15A: beginTransaction threw exception when START TRANSACTION query failed");
assertGap($repo->getTransactionDepth() === 0, "15A: Transaction depth remains 0 after failed START TRANSACTION");

// 15B: Failed nested SAVEPOINT does not increment depth
$repo->beginTransaction(); // Outer depth 1
assertGap($repo->getTransactionDepth() === 1, "15B: Outer transaction started at depth 1");

$failSavepointFilter = function($query) {
    if (preg_match('/^\s*SAVEPOINT/i', $query)) {
        return "SELECT BogusSyntaxError_Savepoint";
    }
    return $query;
};
add_filter('query', $failSavepointFilter, 1);

$savepointFailed = false;
try {
    $repo->beginTransaction(); // Attempt nested depth 2
} catch (\Throwable $e) {
    $savepointFailed = true;
} finally {
    remove_filter('query', $failSavepointFilter, 1);
}
assertGap($savepointFailed, "15B: Nested beginTransaction threw exception when SAVEPOINT query failed");
assertGap($repo->getTransactionDepth() === 1, "15B: Transaction depth remains 1 (did not increment on failed savepoint)");

$repo->rollbackTransaction(); // Clean up outer tx
assertGap($repo->getTransactionDepth() === 0, "15B: Outer transaction cleaned up to depth 0");

// 15C: Failed COMMIT does not falsely reset depth or release locks
$student15 = createTestStudent('student_fail_c', $runId, $createdUserIds);
$lockName15 = "cnm_ent_u{$student15}";

$repo->beginTransaction();
$repo->grantEntitlement($student15, 'rewire', [
    'source'       => 'test_fail_c',
    'is_unlimited' => true
]);
assertGap($repo->getTransactionDepth() === 1, "15C: Transaction active at depth 1");

$failCommitFilter = function($query) {
    if (preg_match('/^\s*COMMIT\b/i', $query)) {
        return "SELECT BogusSyntaxError_Commit";
    }
    return $query;
};
add_filter('query', $failCommitFilter, 1);

$commitFailed = false;
try {
    $repo->commitTransaction();
} catch (\Throwable $e) {
    $commitFailed = true;
} finally {
    remove_filter('query', $failCommitFilter, 1);
}
assertGap($commitFailed, "15C: commitTransaction threw exception when COMMIT query failed");
assertGap($repo->getTransactionDepth() === 1, "15C: Depth remains 1 after failed COMMIT (not falsely reset to 0)");

$lockHeldAfterFailedCommit = (int) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lockName15));
assertGap($lockHeldAfterFailedCommit === 0, "15C: Lock remains held after failed COMMIT (not falsely released)");

// Proper rollback cleans up
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 0, "15C: Full rollback cleanly resets depth to 0");
$lockFreeAfterRb = (int) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lockName15));
assertGap($lockFreeAfterRb === 1, "15C: Lock cleanly released after actual rollback");

// =========================================================================
// TEST 16: SAVEPOINT ROLLBACK VS FULL ROLLBACK DISTINCTION
// =========================================================================
echo PHP_EOL . "--- [TEST 16: SAVEPOINT ROLLBACK VS FULL ROLLBACK DISTINCTION] ---" . PHP_EOL;

$student16 = createTestStudent('student_sp_dist', $runId, $createdUserIds);
$lockName16 = $repo->acquireLock($student16, 5);

$repo->beginTransaction(); // Level 1 (outer)
$repo->beginTransaction(); // Level 2 (savepoint 1)
$repo->beginTransaction(); // Level 3 (savepoint 2)

assertGap($repo->getTransactionDepth() === 3, "16: Transaction successfully nested to depth 3");

// Rollback Level 3 -> savepoint 2
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 2, "16: Depth decremented to 2 after savepoint rollback (retains outer transaction ownership)");
assertGap(EntitlementRepository::isRollbackOnly() === true, "16: Rollback-only enforcement set and preserved");
$lockHeldSp3 = (int) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lockName16));
assertGap($lockHeldSp3 === 0, "16: Student lock remains held after nested savepoint rollback");

// Rollback Level 2 -> savepoint 1
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 1, "16: Depth decremented to 1 after second savepoint rollback");
assertGap(EntitlementRepository::isRollbackOnly() === true, "16: Rollback-only enforcement strictly retained");
$lockHeldSp2 = (int) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lockName16));
assertGap($lockHeldSp2 === 0, "16: Student lock still held at outer depth 1");

// Full rollback of outer transaction (Level 1 -> 0)
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 0, "16: Outermost full rollback reset depth to 0");
assertGap(EntitlementRepository::isRollbackOnly() === false, "16: Rollback-only flag reset on full rollback");
$lockHeldPostFull = (int) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lockName16));
assertGap($lockHeldPostFull === 1, "16: Student lock cleanly released on full rollback");

// Depth must never become negative
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 0, "16: Redundant rollback on depth 0 does not make depth negative (remains 0)");

// =========================================================================
// TEST 17: PERMISSIONS FORM DEFAULTS PRESERVE REVOKED FINITE TERMS
// =========================================================================
echo PHP_EOL . "--- [TEST 17: FORM DEFAULTS PRESERVE REVOKED FINITE TERMS] ---" . PHP_EOL;

$student17 = createTestStudent('student_form_reinst', $runId, $createdUserIds);
$admin17 = createTestAdmin($runId, $createdUserIds);
wp_set_current_user($admin17);

$finiteExpiry17 = '2027-11-20 18:30:00';

// Step 1: Admin provisions student with finite access for refocus
$adminCtrl->syncStudentPermissions($student17, [
    'refocus'  => 1,
    'rise'     => 0,
    'rewire'   => 0,
    'full_cnm' => 0,
], $admin17, [
    'refocus' => [
        'is_unlimited' => false,
        'expires_at'   => $finiteExpiry17,
    ]
]);

$preRevokeRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
    $student17
), ARRAY_A);
assertGap(!empty($preRevokeRow) && $preRevokeRow['status'] === 'active', "17: Refocus entitlement active before revocation");
assertGap((int)$preRevokeRow['is_unlimited'] === 0, "17: Pre-revoke is_unlimited is 0");
assertGap($preRevokeRow['expires_at'] === $finiteExpiry17, "17: Pre-revoke expires_at matches target ({$finiteExpiry17})");

// Step 2: Admin revokes refocus
$adminCtrl->syncStudentPermissions($student17, [
    'refocus'  => 0,
    'rise'     => 0,
    'rewire'   => 0,
    'full_cnm' => 0,
], $admin17);

$revokedRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
    $student17
), ARRAY_A);
assertGap($revokedRow['status'] === 'revoked', "17: Entitlement successfully marked 'revoked'");
assertGap($repo->hasAccess($student17, 'refocus') === false, "17: hasAccess returns false for revoked student");

// Step 3: Admin submits the ACTUAL permissions form defaults from admin-dashboard.php:
// default_duration_type is "" ('Preserve existing terms / choose for new access')
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'cnm_admin_permissions_nonce' => wp_create_nonce('cnm_admin_permissions_action'),
    'student_id'                  => $student17,
    'access_refocus'              => '1', // Toggle back ON!
    'default_duration_type'       => '',  // Form default: Preserve existing terms
    'default_expires_at'          => '',
];

$capturedRedirect17 = null;
$redirectHook17 = function($location) use (&$capturedRedirect17) {
    $capturedRedirect17 = $location;
    throw new \Exception("REDIRECT:" . $location);
};
add_filter('wp_redirect', $redirectHook17, 10, 1);

try {
    $adminCtrl->updatePermissions();
} catch (\Throwable $e) {
    // caught redirect
} finally {
    remove_filter('wp_redirect', $redirectHook17, 10);
}

assertGap($capturedRedirect17 !== null && strpos($capturedRedirect17, 'success_msg') !== false, "17: updatePermissions redirected with success_msg");
assertGap($repo->hasAccess($student17, 'refocus') === true, "17: Student has access restored after form submission");

$reinstatedRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
    $student17
), ARRAY_A);
assertGap($reinstatedRow['status'] === 'active', "17: Entitlement status is 'active'");
assertGap((int)$reinstatedRow['is_unlimited'] === 0, "17: is_unlimited remains 0 (NOT converted to unlimited/lifetime)");
assertGap($reinstatedRow['expires_at'] === $finiteExpiry17, "17: Original finite expiration date preserved 100% untouched ({$finiteExpiry17})");

// Verify audit log has 'reinstate' action
$auditReinst = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d AND product_code = 'refocus' AND action = 'reinstate' ORDER BY id DESC LIMIT 1",
    $student17
), ARRAY_A);
assertGap(!empty($auditReinst), "17: Audit log recorded audited 'reinstate' action");
assertGap((int)$auditReinst['actor_id'] === $admin17, "17: Reinstatement audit logged admin actor ID ({$admin17})");

// =========================================================================
// TEST 18: ATTEMPTED RAW ROLLBACK DURING ACTIVE COORDINATED TRANSACTION REJECTED
// =========================================================================
echo PHP_EOL . "--- [TEST 18: ATTEMPTED RAW ROLLBACK DURING ACTIVE COORDINATED TRANSACTION REJECTED] ---" . PHP_EOL;

$student18 = createTestStudent('student_raw_rb', $runId, $createdUserIds);
$lockName18 = "cnm_ent_u{$student18}";

$repo->beginTransaction(); // Coordinated transaction begins

// Successful grant
$grant18 = $repo->grantEntitlement($student18, 'rewire', [
    'source'       => 'test_raw_rb',
    'is_unlimited' => true
]);
assertGap(!empty($grant18['id']), "18: Successful grant within coordinated transaction (ID: {$grant18['id']})");

// Evaluates and caches true access
$cachedDuringTx18 = $repo->hasAccess($student18, 'rewire');
assertGap($cachedDuringTx18 === true, "18: hasAccess evaluates to true and primes cache during active transaction");

// Attempt uncoordinated raw ROLLBACK
$rawRollbackRejected = false;
$rawRbErrorMsg = '';
try {
    $wpdb->query('ROLLBACK');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw ROLLBACK rejected') !== false) {
        $rawRollbackRejected = true;
        $rawRbErrorMsg = $e->getMessage();
    }
}
assertGap($rawRollbackRejected, "18: Raw ROLLBACK during active coordinated transaction was strictly rejected before execution", "Error: {$rawRbErrorMsg}");

// Transaction depth remains 1 (raw rollback was rejected before executing)
assertGap($repo->getTransactionDepth() === 1, "18: Transaction depth remains 1 after rejected raw rollback");

// Now coordinator rollback is performed
$repo->rollbackTransaction();

// Assert coordinator rollback:
// 1. Removes grant and audit records
$entRows18 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $student18), ARRAY_A);
assertGap(count($entRows18) === 0, "18: Coordinator rollback removed all entitlement rows");
$auditRows18 = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d", $student18), ARRAY_A);
assertGap(count($auditRows18) === 0, "18: Coordinator rollback removed all audit log rows");

// 2. Clears access cache
$cachedAfterCoordinatorRb18 = $repo->hasAccess($student18, 'rewire');
assertGap($cachedAfterCoordinatorRb18 === false, "18: Coordinator rollback cleared access cache (hasAccess returns false)");

// 3. Resets depth
assertGap($repo->getTransactionDepth() === 0, "18: Coordinator rollback reset transaction depth to 0");

// 4. Releases the lock
$isLockFree18 = (int) $wpdb->get_var($wpdb->prepare("SELECT IS_FREE_LOCK(%s)", $lockName18));
assertGap($isLockFree18 === 1, "18: Coordinator rollback cleanly released student advisory lock");

// =========================================================================
// TEST 19: ATTEMPTED RAW COMMIT DURING HEALTHY COORDINATED TRANSACTION REJECTED
// =========================================================================
echo PHP_EOL . "--- [TEST 19: ATTEMPTED RAW COMMIT DURING HEALTHY COORDINATED TRANSACTION REJECTED] ---" . PHP_EOL;

$student19 = createTestStudent('student_raw_c_h', $runId, $createdUserIds);

$repo->beginTransaction(); // Coordinated transaction begins (depth 1, rollbackOnly = false)

$grant19 = $repo->grantEntitlement($student19, 'refocus', [
    'source'       => 'test_raw_commit_healthy',
    'is_unlimited' => true
]);
assertGap(!empty($grant19['id']), "19: Successful grant in healthy coordinated transaction (ID: {$grant19['id']})");
assertGap(!EntitlementRepository::isRollbackOnly(), "19: Transaction is currently healthy (rollbackOnly === false)");

// Attempt uncoordinated raw COMMIT
$rawCommitHealthyRejected = false;
$rawCommitMsg = '';
try {
    $wpdb->query('COMMIT');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw COMMIT rejected') !== false) {
        $rawCommitHealthyRejected = true;
        $rawCommitMsg = $e->getMessage();
    }
}
assertGap($rawCommitHealthyRejected, "19: Raw COMMIT during healthy coordinated transaction strictly rejected before execution", "Error: {$rawCommitMsg}");

// Assert a separate connection sees NO committed grant
$separateDb19 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb19->set_prefix($wpdb->prefix);
$sepEntRows19 = $separateDb19->get_results($separateDb19->prepare(
    "SELECT * FROM {$separateDb19->prefix}cnm_entitlements WHERE student_id = %d",
    $student19
), ARRAY_A);
assertGap(count($sepEntRows19) === 0, "19: Separate connection confirms zero committed entitlement rows exist");
$separateDb19->close();

// Clean up transaction via coordinator rollback
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 0, "19: Coordinator rollback cleaned up transaction to depth 0");

// =========================================================================
// TEST 20: ATTEMPTED RAW START/BEGIN DURING ACTIVE COORDINATED TRANSACTION REJECTED
// =========================================================================
echo PHP_EOL . "--- [TEST 20: ATTEMPTED RAW START/BEGIN DURING ACTIVE COORDINATED TRANSACTION REJECTED] ---" . PHP_EOL;

$student20 = createTestStudent('student_raw_start', $runId, $createdUserIds);

$repo->beginTransaction(); // Coordinated transaction begins

$grant20 = $repo->grantEntitlement($student20, 'rise', [
    'source'       => 'test_raw_start',
    'is_unlimited' => true
]);
assertGap(!empty($grant20['id']), "20: First grant succeeded in coordinated transaction (ID: {$grant20['id']})");

// Attempt uncoordinated raw START TRANSACTION / BEGIN
$rawStartRejected = false;
$rawStartMsg = '';
try {
    $wpdb->query('START TRANSACTION');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw transaction statement rejected') !== false) {
        $rawStartRejected = true;
        $rawStartMsg = $e->getMessage();
    }
}
assertGap($rawStartRejected, "20: Raw START TRANSACTION strictly rejected before execution", "Error: {$rawStartMsg}");

$rawBeginRejected = false;
try {
    $wpdb->query('BEGIN');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw transaction statement rejected') !== false) {
        $rawBeginRejected = true;
    }
}
assertGap($rawBeginRejected, "20: Raw BEGIN strictly rejected before execution");

// Verify rejection occurred WITHOUT implicitly committing earlier writes!
// In MySQL, executing raw START TRANSACTION would have implicitly committed the active transaction.
// A separate DB connection proves earlier writes remain uncommitted!
$separateDb20 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$separateDb20->set_prefix($wpdb->prefix);
$sepEntRows20 = $separateDb20->get_results($separateDb20->prepare(
    "SELECT * FROM {$separateDb20->prefix}cnm_entitlements WHERE student_id = %d",
    $student20
), ARRAY_A);
assertGap(count($sepEntRows20) === 0, "20: Separate connection confirms earlier writes were NOT implicitly committed");
$separateDb20->close();

// Coordinator rollback cleans up
$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 0, "20: Coordinator rollback successfully reverted uncommitted grant");

// =========================================================================
// TEST 21: THROWN QUERY FILTER CANNOT LEAVE INTERNAL COORDINATOR FLAG ENABLED
// =========================================================================
echo PHP_EOL . "--- [TEST 21: THROWN QUERY FILTER CANNOT LEAVE INTERNAL FLAG ENABLED] ---" . PHP_EOL;

// Ensure initial state
assertGap(EntitlementRepository::isCoordinatedTransaction() === false, "21: Initial isCoordinatedTransaction flag is false");

// Hook a temporary filter that throws an exception when START TRANSACTION is observed
$throwFilter = function(string $query) {
    if (preg_match('/^\s*START\s+TRANSACTION/i', $query)) {
        throw new \RuntimeException("Forced filter exception during coordinator transaction execution");
    }
    return $query;
};
add_filter('query', $throwFilter, 1);

$filterThrew = false;
try {
    $repo->beginTransaction();
} catch (\Throwable $e) {
    if (strpos($e->getMessage(), 'Forced filter exception') !== false) {
        $filterThrew = true;
    }
} finally {
    remove_filter('query', $throwFilter, 1);
}

assertGap($filterThrew, "21: beginTransaction threw when query filter threw exception");
// Crucial invariant: try/finally in executeCoordinatedQuery guarantees flag was reset!
assertGap(EntitlementRepository::isCoordinatedTransaction() === false, "21: isCoordinatedTransaction is strictly false after thrown filter (try/finally reset)");
assertGap($repo->getTransactionDepth() === 0, "21: Depth remains 0");

// =========================================================================
// TEST 22: RAW SAVEPOINT OPERATIONS DURING ACTIVE COORDINATED TRANSACTION REJECTED
// =========================================================================
echo PHP_EOL . "--- [TEST 22: RAW SAVEPOINT OPERATIONS DURING ACTIVE TRANSACTION REJECTED] ---" . PHP_EOL;

$repo->beginTransaction(); // Active coordinated transaction (depth 1)

$rawSpRejected = false;
try {
    $wpdb->query('SAVEPOINT external_sp_test');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw savepoint operation rejected') !== false) {
        $rawSpRejected = true;
    }
}
assertGap($rawSpRejected, "22: Raw SAVEPOINT during coordinated transaction strictly rejected before execution");

$rawRelSpRejected = false;
try {
    $wpdb->query('RELEASE SAVEPOINT external_sp_test');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw savepoint operation rejected') !== false) {
        $rawRelSpRejected = true;
    }
}
assertGap($rawRelSpRejected, "22: Raw RELEASE SAVEPOINT during coordinated transaction strictly rejected before execution");

$rawRbSpRejected = false;
try {
    $wpdb->query('ROLLBACK TO SAVEPOINT external_sp_test');
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Raw savepoint operation rejected') !== false) {
        $rawRbSpRejected = true;
    }
}
assertGap($rawRbSpRejected, "22: Raw ROLLBACK TO SAVEPOINT during coordinated transaction strictly rejected before execution");

$repo->rollbackTransaction();
assertGap($repo->getTransactionDepth() === 0, "22: Coordinator rollback cleanly reset transaction to depth 0");
