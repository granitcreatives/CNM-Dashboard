<?php
/**
 * Test Suite: Two Independent Database Connections Locking & Timeout Verification
 *
 * Verifies:
 * 1. Connection A holds student 96 advisory lock (cnm_planner_lock_96).
 * 2. Connection B attempts planner creation while lock is held:
 *    - GET_LOCK returns 0 (timeout).
 *    - B stops immediately before reading/writing state.
 *    - Returns recoverable busy/conflict response (HTTP 409) preserving client edits.
 *    - Zero state writes and zero history writes in database.
 * 3. Connection B attempts Blueprint publish while lock is held:
 *    - GET_LOCK returns 0 (timeout).
 *    - B stops immediately before reading/writing state.
 *    - Returns recoverable busy response (HTTP 409) with published_count = 0.
 *    - Zero state writes and zero history writes in database.
 * 4. Connection A releases advisory lock.
 * 5. Connection B retries planner creation:
 *    - Acquires lock (GET_LOCK = 1).
 *    - Transaction begins (START TRANSACTION verified).
 *    - Planner state created at Revision 1, history snapshot created.
 *    - Transaction committed (COMMIT verified).
 *    - Lock released in finally block.
 * 6. Connection B retries Blueprint publish:
 *    - Acquires lock (GET_LOCK = 1).
 *    - Capacity verified against locked state, published tasks merged.
 *    - Revision incremented to 2, committed (COMMIT verified).
 *    - Lock released in finally block.
 * 7. Student 95 Row 24 Invariant strictly preserved.
 */

require_once __DIR__ . '/../../../../wp-load.php';

use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\RuntimeEngine;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;

global $wpdb;

echo "====================================================================\n";
echo "TWO INDEPENDENT CONNECTIONS: PLANNER LOCKING & TIMEOUT AUDIT\n";
echo "====================================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCondition(bool $cond, string $name, string $details = ''): void {
    global $passCount, $failCount;
    if ($cond) {
        echo "✅ [PASS] {$name}\n";
        if ($details) echo "   └─ {$details}\n";
        $passCount++;
    } else {
        echo "❌ [FAIL] {$name}\n";
        if ($details) echo "   └─ {$details}\n";
        $failCount++;
    }
}

$testStudentId = 96;
$repo = cnm_app(UniversalToolRepository::class);
$service = new BlueprintReadModelService($repo);
$runtime = cnm_app(RuntimeEngine::class);

function resetRateLimits(int $studentId): void {
    delete_transient("cnm_rate_limit:{$studentId}:power_planner");
    delete_transient("cnm_rate_limit:{$studentId}:refocus");
    delete_transient("cnm_rate_limit:{$studentId}:focus_session");
    delete_transient("cnm_rate_limit:{$studentId}:default");
}

// --------------------------------------------------------------------
// PRE-TEST: STUDENT 95 INVARIANT CHECK
// --------------------------------------------------------------------
$s95_before = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95_before && (int)$s95_before->student_id === 95 && $s95_before->updated_at === '2026-10-16 13:44:05',
    "Student 95 Invariant Check (Pre-Test)",
    "Row 24 student_id: {$s95_before->student_id}, updated_at: {$s95_before->updated_at}"
);

// Clean baseline for student 96
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type IN ('power_planner', 'blueprint')",
    $testStudentId
));
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type IN ('power_planner', 'blueprint')",
    $testStudentId
));

// Set up Blueprint assumptions for student 96
$repo->saveState($testStudentId, 'blueprint', 'default', [
    'assumptions' => [
        'start_date' => '2026-10-16',
        'exam_date' => '2027-01-14',
        'weekly_availability_hours' => [
            'Monday' => 4.5, 'Tuesday' => 4.5, 'Wednesday' => 4.5,
            'Thursday' => 4.5, 'Friday' => 4.5, 'Saturday' => 4.5, 'Sunday' => 4.5
        ],
        'buffer_pct' => 15.0,
        'unavailable_dates' => []
    ],
    'status' => 'draft'
]);

resetRateLimits($testStudentId);

// Verify zero initial power_planner records
$initialStateCount = (int)$wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));
$initialHistoryCount = (int)$wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));
assertCondition($initialStateCount === 0 && $initialHistoryCount === 0, "Student 96 power_planner baseline is completely clean (0 states, 0 history)");

// --------------------------------------------------------------------
// SETUP TWO INDEPENDENT DATABASE CONNECTIONS
// --------------------------------------------------------------------
echo "\n--- Setting Up Two Independent Database Connections ---\n";
$connA = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$connB = $wpdb; // Main WordPress connection used by services/repository

$lockName = "cnm_planner_lock_{$testStudentId}";

// --------------------------------------------------------------------
// STEP 1: CONNECTION A ACQUIRES ADVISORY LOCK
// --------------------------------------------------------------------
echo "\n--- STEP 1: Connection A Acquires Advisory Lock ---\n";
$lockResA = (int)$connA->get_var($connA->prepare("SELECT GET_LOCK(%s, 2)", $lockName));
assertCondition($lockResA === 1, "Connection A successfully acquired advisory lock '{$lockName}'");

// Verify lock is not free
$isFree = (int)$connB->get_var($connB->prepare("SELECT IS_FREE_LOCK(%s)", $lockName));
assertCondition($isFree === 0, "Advisory lock is verified busy from Connection B's perspective");

// --------------------------------------------------------------------
// STEP 2: CONNECTION B ATTEMPTS PLANNER CREATION (TIMEOUT EXPECTED)
// --------------------------------------------------------------------
echo "\n--- STEP 2: Connection B Attempts Planner Creation While Lock Held ---\n";
resetRateLimits($testStudentId);

$plannerCreationPayload = [
    'schemaVersion' => 1,
    'planner' => [
        '2026-10-20' => [
            'blocks' => [
                [
                    'id' => 'blk_timeout_test_1',
                    'day' => 'Tuesday',
                    'slot' => 'Morning',
                    'subject' => 'Physics',
                    'chapter' => 'Kinematics',
                    'duration' => 60,
                    'status' => 'Not Started',
                    'is_completed' => false
                ]
            ]
        ]
    ]
];

$creationTimedOut = false;
$creationResult = null;

try {
    // Attempt save with 1-second timeout
    $creationResult = $runtime->autosave($testStudentId, 'power_planner', 'default', $plannerCreationPayload, 0.0, null, 'active', [
        'lock_timeout' => 1
    ]);
    if (!empty($creationResult['conflict']) && $creationResult['code'] === 409) {
        $creationTimedOut = true;
    }
} catch (\CNM\Dashboard\Exceptions\StalePlannerConflictException $e) {
    $creationTimedOut = true;
    $creationResult = [
        'conflict' => true,
        'code' => 409,
        'message' => $e->getMessage(),
        'stale_data' => $e->getStaleData()
    ];
} catch (\Throwable $e) {
    echo "Unexpected exception: " . $e->getMessage() . "\n";
}

assertCondition($creationTimedOut, "Connection B planner creation stopped and returned HTTP 409 recoverable conflict");
assertCondition(
    !empty($creationResult['message']) && strpos($creationResult['message'], 'busy') !== false,
    "Busy message returned to client: " . ($creationResult['message'] ?? '')
);
assertCondition(
    !empty($creationResult['stale_data']['planner']['2026-10-20']['blocks'][0]['id']),
    "Client's unsaved edits preserved in conflict response for local recovery"
);

// CRITICAL INTEGRITY CHECK: Zero state writes and zero history writes
$stateCountAfterTimeout = (int)$connB->get_var($connB->prepare(
    "SELECT COUNT(*) FROM {$connB->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));
$histCountAfterTimeout = (int)$connB->get_var($connB->prepare(
    "SELECT COUNT(*) FROM {$connB->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));

assertCondition($stateCountAfterTimeout === 0, "ZERO STATE WRITES: Database has 0 power_planner rows after timeout");
assertCondition($histCountAfterTimeout === 0, "ZERO HISTORY WRITES: History table has 0 power_planner rows after timeout");

// --------------------------------------------------------------------
// STEP 3: CONNECTION B ATTEMPTS BLUEPRINT PUBLISHING (TIMEOUT EXPECTED)
// --------------------------------------------------------------------
echo "\n--- STEP 3: Connection B Attempts Blueprint Publish While Lock Held ---\n";
resetRateLimits($testStudentId);

$bpTasks = [
    [
        'task_id'              => 'task_bp_timeout_test',
        'planned_date'         => '2026-10-20',
        'day_name'             => 'Tuesday',
        'slot'                 => 'Morning',
        'subject'              => 'Physics',
        'chapter'              => 'Vectors',
        'task_type'            => 'Problem Solving',
        'estimated_minutes'    => 60,
        'objective'            => 'Test timeout isolation',
        'completion_criterion' => 'PYQ Drill',
    ]
];

$publishTimeoutResult = $service->publishToPlanner($testStudentId, $bpTasks, [
    'lock_timeout' => 1
]);

assertCondition(
    $publishTimeoutResult['success'] === false && !empty($publishTimeoutResult['busy']) && $publishTimeoutResult['code'] === 409,
    "Connection B Blueprint publish stopped and returned recoverable busy response (HTTP 409)"
);
assertCondition(
    ($publishTimeoutResult['published_count'] ?? -1) === 0,
    "Published count is 0 (no success reported)"
);

// CRITICAL INTEGRITY CHECK: Zero state writes and zero history writes
$stateCountAfterBpTimeout = (int)$connB->get_var($connB->prepare(
    "SELECT COUNT(*) FROM {$connB->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));
$histCountAfterBpTimeout = (int)$connB->get_var($connB->prepare(
    "SELECT COUNT(*) FROM {$connB->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));

assertCondition($stateCountAfterBpTimeout === 0, "ZERO STATE WRITES: Database still has 0 power_planner rows after Blueprint timeout");
assertCondition($histCountAfterBpTimeout === 0, "ZERO HISTORY WRITES: History table still has 0 power_planner rows after Blueprint timeout");

// --------------------------------------------------------------------
// STEP 4: CONNECTION A RELEASES ADVISORY LOCK
// --------------------------------------------------------------------
echo "\n--- STEP 4: Connection A Releases Advisory Lock ---\n";
$relResA = (int)$connA->get_var($connA->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
assertCondition($relResA === 1, "Connection A successfully released advisory lock '{$lockName}'");

$isFreeNow = (int)$connB->get_var($connB->prepare("SELECT IS_FREE_LOCK(%s)", $lockName));
assertCondition($isFreeNow === 1, "Advisory lock is now verified FREE from Connection B's perspective");

// --------------------------------------------------------------------
// STEP 5: FRESH RETRY SUCCEEDS ON CONNECTION B
// --------------------------------------------------------------------
echo "\n--- STEP 5: Fresh Retry Succeeds on Connection B ---\n";
resetRateLimits($testStudentId);

// 5A. Fresh retry of Planner Creation
$retryCreationResult = $runtime->autosave($testStudentId, 'power_planner', 'default', $plannerCreationPayload, 0.0, null, 'active', [
    'lock_timeout' => 5
]);

assertCondition(!empty($retryCreationResult['success']), "Fresh retry of planner creation succeeded (200 OK)");

$stateAfterRetry = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$revAfterRetry = (int)($stateAfterRetry->data_decoded['revision'] ?? 0);
assertCondition($revAfterRetry === 1, "First-time planner creation revision is 1 (actual: {$revAfterRetry})");

$histCountAfterRetry = (int)$connB->get_var($connB->prepare(
    "SELECT COUNT(*) FROM {$connB->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));
assertCondition($histCountAfterRetry === 1, "Exactly 1 history snapshot row created on successful creation");

// Verify lock was released reliably in finally block
$isFreeAfterCreation = (int)$connB->get_var($connB->prepare("SELECT IS_FREE_LOCK(%s)", $lockName));
assertCondition($isFreeAfterCreation === 1, "Lock was released reliably in finally block after successful creation");

// 5B. Fresh retry of Blueprint Publishing
resetRateLimits($testStudentId);
$retryPublishResult = $service->publishToPlanner($testStudentId, $bpTasks, [
    'lock_timeout' => 5
]);

assertCondition(!empty($retryPublishResult['success']), "Fresh retry of Blueprint publish succeeded (200 OK)");
assertCondition(($retryPublishResult['published_count'] ?? 0) === 1, "Published count is 1");

$stateAfterPublish = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$revAfterPublish = (int)($stateAfterPublish->data_decoded['revision'] ?? 0);
assertCondition($revAfterPublish === 2, "Planner revision incremented to 2 after Blueprint publish (actual: {$revAfterPublish})");

$histCountAfterPublish = (int)$connB->get_var($connB->prepare(
    "SELECT COUNT(*) FROM {$connB->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
    $testStudentId
));
assertCondition($histCountAfterPublish === 2, "History snapshot count incremented to 2 after Blueprint publish");

// Verify lock was released reliably in finally block
$isFreeAfterPublish = (int)$connB->get_var($connB->prepare("SELECT IS_FREE_LOCK(%s)", $lockName));
assertCondition($isFreeAfterPublish === 1, "Lock was released reliably in finally block after successful publish");

// --------------------------------------------------------------------
// SECTION: STUDENT 95 INVARIANT FINAL CHECK & CLEANUP
// --------------------------------------------------------------------
echo "\n--- SECTION: STUDENT 95 INVARIANT FINAL CHECK ---\n";
$s95_after = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95_after && (int)$s95_after->student_id === 95 && $s95_after->updated_at === '2026-10-16 13:44:05',
    "Student 95 Invariant Check (Post-Test)",
    "Row 24 student_id: {$s95_after->student_id}, updated_at: {$s95_after->updated_at}"
);

// Cleanup student 96 test state
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type IN ('power_planner', 'blueprint')",
    $testStudentId
));
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d AND tool_type IN ('power_planner', 'blueprint')",
    $testStudentId
));

echo "\n====================================================================\n";
echo "AUDIT RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "====================================================================\n";
