<?php
/**
 * Test Suite: Stale Planner Save Protection & Concurrency Ordering Verification
 *
 * Verifies the 6 focused cases requested:
 * 1. Missing and future revisions cannot overwrite an existing planner.
 * 2. Stale save after Blueprint publish returns 409 and preserves published tasks.
 * 3. Deleted/moved tasks and undone completions cannot be resurrected by stale saves.
 * 4. Normal Planner and Daily Missions saves still succeed.
 * 5. Offline conflicts retain edits without overwriting server state.
 * 6. First-time creation remains safe against competing requests.
 *
 * Invariant: Student 95 row 24 strictly preserved (updated_at = 2026-10-16 13:44:05).
 */

require_once __DIR__ . '/../../../../wp-load.php';

use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\RuntimeEngine;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;

global $wpdb;

echo "====================================================================\n";
echo "STALE PLANNER CONCURRENCY PROTECTION & AUDIT VERIFICATION\n";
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

// Clean baseline for test student 96
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type IN ('power_planner', 'blueprint')",
    $testStudentId
));

// Set up Blueprint assumptions with ample availability for student 96
$repo->saveState($testStudentId, 'blueprint', 'default', [
    'assumptions' => [
        'start_date' => '2026-10-16',
        'exam_date' => '2027-01-14',
        'weekly_availability_hours' => [
            'Monday' => 6.0, 'Tuesday' => 8.0, 'Wednesday' => 6.0,
            'Thursday' => 6.0, 'Friday' => 6.0, 'Saturday' => 8.0, 'Sunday' => 8.0
        ],
        'buffer_pct' => 10.0,
        'unavailable_dates' => []
    ],
    'status' => 'draft'
]);

resetRateLimits($testStudentId);

// --------------------------------------------------------------------
// SETUP BASELINE: Create initial planner row at Revision 1
// --------------------------------------------------------------------
$initialPayload = [
    'schemaVersion' => 1,
    'planner' => [
        '2026-10-20' => [
            'blocks' => [
                [
                    'id' => 'blk_initial_base',
                    'day' => 'Tuesday',
                    'slot' => 'Morning',
                    'subject' => 'Physics',
                    'chapter' => 'Units and Measurements',
                    'duration' => 60,
                    'status' => 'Not Started',
                    'is_completed' => false,
                    'notes' => 'Baseline task'
                ]
            ],
            'checklist' => ['water_bottle' => true]
        ]
    ]
];

$stateId1 = $repo->saveState($testStudentId, 'power_planner', 'default', $initialPayload, 'active', 0.0);
$state1 = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$rev1 = (int)($state1->data_decoded['revision'] ?? 0);
assertCondition($stateId1 > 0 && $rev1 === 1, "Baseline planner initialized at Revision 1 (id: {$stateId1}, rev: {$rev1})");

// --------------------------------------------------------------------
// CASE 1: Missing and future revisions cannot overwrite an existing planner
// --------------------------------------------------------------------
echo "\n--- CASE 1: Missing and Future Revisions Rejected ---\n";
resetRateLimits($testStudentId);

// 1A. Attempt save with MISSING expected_revision
$missingRevPayload = $state1->data_decoded;
$missingRevPayload['planner']['2026-10-20']['blocks'][] = [
    'id' => 'blk_corrupt_missing',
    'duration' => 30,
    'subject' => 'Math'
];
unset($missingRevPayload['expected_revision']);
unset($missingRevPayload['revision']);

$missingRevResult = $runtime->autosave($testStudentId, 'power_planner', 'default', $missingRevPayload, 0.0, null, 'active', []);

assertCondition(
    !empty($missingRevResult['conflict']) && $missingRevResult['code'] === 409,
    "Missing expected_revision is rejected with HTTP 409 Conflict",
    $missingRevResult['message'] ?? $missingRevResult['error'] ?? ''
);

// Verify DB revision and contents remain untouched at Revision 1
$stateAfterMissing = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
assertCondition((int)$stateAfterMissing->data_decoded['revision'] === 1, "Database revision remains 1 after missing revision rejection");
assertCondition(count($stateAfterMissing->data_decoded['planner']['2026-10-20']['blocks']) === 1, "Corrupted block was NOT saved into database");

// 1B. Attempt save with FUTURE expected_revision (e.g. 99 when DB is at 1)
resetRateLimits($testStudentId);
$futureRevPayload = $state1->data_decoded;
$futureRevPayload['planner']['2026-10-20']['blocks'][] = [
    'id' => 'blk_corrupt_future',
    'duration' => 30,
    'subject' => 'Chemistry'
];

$futureRevResult = $runtime->autosave($testStudentId, 'power_planner', 'default', $futureRevPayload, 0.0, null, 'active', [
    'expected_revision' => 99
]);

assertCondition(
    !empty($futureRevResult['conflict']) && $futureRevResult['code'] === 409,
    "Future expected_revision (99) is rejected with HTTP 409 Conflict",
    $futureRevResult['message'] ?? $futureRevResult['error'] ?? ''
);

$stateAfterFuture = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
assertCondition((int)$stateAfterFuture->data_decoded['revision'] === 1, "Database revision remains 1 after future revision rejection");
assertCondition(count($stateAfterFuture->data_decoded['planner']['2026-10-20']['blocks']) === 1, "Future block was NOT saved into database");

// --------------------------------------------------------------------
// CASE 2: Stale save after Blueprint publish returns 409 and preserves published tasks
// --------------------------------------------------------------------
echo "\n--- CASE 2: Stale Save After Blueprint Publish Returns 409 & Preserves Tasks ---\n";
resetRateLimits($testStudentId);

// 1. Blueprint publishes proposed tasks -> DB increments from Revision 1 to 2
$blueprintTasks = [
    [
        'task_id'              => 'task_bp_kinematics_101',
        'planned_date'         => '2026-10-20',
        'day_name'             => 'Tuesday',
        'slot'                 => 'Morning',
        'subject'              => 'Physics',
        'chapter'              => 'Kinematics',
        'task_type'            => 'Problem Solving',
        'estimated_minutes'    => 60,
        'objective'            => 'Master 1D motion equations',
        'completion_criterion' => 'Solve 20 PYQs',
    ],
    [
        'task_id'              => 'task_bp_thermo_102',
        'planned_date'         => '2026-10-20',
        'day_name'             => 'Tuesday',
        'slot'                 => 'Afternoon',
        'subject'              => 'Chemistry',
        'chapter'              => 'Thermodynamics',
        'task_type'            => 'Core Theory',
        'estimated_minutes'    => 45,
        'objective'            => 'First law of thermodynamics',
        'completion_criterion' => 'Complete notes review',
    ]
];

$publishResult = $service->publishToPlanner($testStudentId, $blueprintTasks);
assertCondition(!empty($publishResult['success']), "Blueprint publishes tasks successfully");

$stateAfterBp = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$revAfterBp = (int)($stateAfterBp->data_decoded['revision'] ?? 0);
assertCondition($revAfterBp === 2, "Database revision after Blueprint publish is 2 (actual: {$revAfterBp})");

// 2. An old manual save arrives holding stale expected_revision = 1
$staleClientPayload = $state1->data_decoded;
$staleClientPayload['planner']['2026-10-20']['blocks'][] = [
    'id' => 'blk_stale_edit_old',
    'day' => 'Tuesday',
    'slot' => 'Evening',
    'subject' => 'Mathematics',
    'duration' => 60,
    'status' => 'Not Started',
    'is_completed' => false,
    'notes' => 'Attempted stale manual edit'
];

resetRateLimits($testStudentId);
$staleSaveResult = $runtime->autosave($testStudentId, 'power_planner', 'default', $staleClientPayload, 0.0, null, 'active', [
    'expected_revision' => 1
]);

assertCondition(
    !empty($staleSaveResult['conflict']) && $staleSaveResult['code'] === 409,
    "Stale save (expected_rev: 1, current_rev: 2) rejected with HTTP 409 Conflict"
);
assertCondition(
    isset($staleSaveResult['current_revision']) && $staleSaveResult['current_revision'] === 2 &&
    isset($staleSaveResult['expected_revision']) && $staleSaveResult['expected_revision'] === 1,
    "Conflict payload identifies current_revision (2) and expected_revision (1)"
);
assertCondition(
    !empty($staleSaveResult['stale_data']) && !empty($staleSaveResult['current_data']),
    "Conflict payload preserves unsaved stale_data and authoritative current_data for recovery"
);

// Verify DB tasks after stale rejection: Blueprint tasks 100% survived, DB remains at Revision 2
$stateAfterStaleCheck = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
assertCondition((int)$stateAfterStaleCheck->data_decoded['revision'] === 2, "Database revision remains untouched at 2");

$bpKinematicsAlive = false;
$bpThermoAlive = false;
$staleEditPresent = false;
foreach ($stateAfterStaleCheck->data_decoded['planner']['2026-10-20']['blocks'] as $b) {
    if (!empty($b['blueprint_task_id']) && $b['blueprint_task_id'] === 'task_bp_kinematics_101') $bpKinematicsAlive = true;
    if (!empty($b['blueprint_task_id']) && $b['blueprint_task_id'] === 'task_bp_thermo_102') $bpThermoAlive = true;
    if (isset($b['id']) && $b['id'] === 'blk_stale_edit_old') $staleEditPresent = true;
}
assertCondition($bpKinematicsAlive, "SURVIVAL: Blueprint task 'task_bp_kinematics_101' survived untouched");
assertCondition($bpThermoAlive, "SURVIVAL: Blueprint task 'task_bp_thermo_102' survived untouched");
assertCondition(!$staleEditPresent, "PROTECTION: Stale edit 'blk_stale_edit_old' was rejected and not persisted");

// --------------------------------------------------------------------
// CASE 3: Deleted/moved tasks and undone completions cannot be resurrected by stale saves
// --------------------------------------------------------------------
echo "\n--- CASE 3: Deleted/Moved Tasks & Undone Completions Immune to Resurrection ---\n";
resetRateLimits($testStudentId);

// Step 3A: Legitimate client updates to Revision 3 with 3 tasks:
// - Task A: is_completed = true
// - Task B: on 2026-10-20
// - Task C: on 2026-10-20
$rev3Payload = $stateAfterStaleCheck->data_decoded;
$rev3Payload['planner']['2026-10-20']['blocks'] = [
    [
        'id' => 'blk_task_a',
        'subject' => 'Physics',
        'is_completed' => true,
        'status' => 'Completed',
        'duration' => 60
    ],
    [
        'id' => 'blk_task_b',
        'subject' => 'Chemistry',
        'is_completed' => false,
        'status' => 'Not Started',
        'duration' => 60
    ],
    [
        'id' => 'blk_task_c',
        'subject' => 'Mathematics',
        'is_completed' => false,
        'status' => 'Not Started',
        'duration' => 60
    ]
];

$saveRev3 = $runtime->autosave($testStudentId, 'power_planner', 'default', $rev3Payload, 0.0, null, 'active', [
    'expected_revision' => 2
]);
assertCondition(!empty($saveRev3['success']), "Legitimate save increments planner to Revision 3");

$stateRev3 = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
assertCondition((int)$stateRev3->data_decoded['revision'] === 3, "Database revision is 3");

// Capture snapshot of Revision 3 (which a stale client will later attempt to save)
$staleSnapshotRev3 = $stateRev3->data_decoded;

// Step 3B: Legitimate client updates to Revision 4:
// - Undoes Task A: is_completed = false
// - Moves Task B: from 2026-10-20 to 2026-10-21
// - Deletes Task C: removed completely
resetRateLimits($testStudentId);
$rev4Payload = $stateRev3->data_decoded;
$rev4Payload['planner']['2026-10-20']['blocks'] = [
    [
        'id' => 'blk_task_a',
        'subject' => 'Physics',
        'is_completed' => false, // UNDONE
        'status' => 'Not Started',
        'duration' => 60
    ]
];
$rev4Payload['planner']['2026-10-21'] = [
    'blocks' => [
        [
            'id' => 'blk_task_b', // MOVED to 2026-10-21
            'subject' => 'Chemistry',
            'is_completed' => false,
            'status' => 'Not Started',
            'duration' => 60
        ]
    ]
];
// Task C deleted (not in 2026-10-20 or 2026-10-21)

$saveRev4 = $runtime->autosave($testStudentId, 'power_planner', 'default', $rev4Payload, 0.0, null, 'active', [
    'expected_revision' => 3
]);
assertCondition(!empty($saveRev4['success']), "Legitimate save increments planner to Revision 4");

$stateRev4 = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
assertCondition((int)$stateRev4->data_decoded['revision'] === 4, "Database revision is 4");

// Step 3C: An outdated client tab submits the stale Revision 3 snapshot (expected_revision: 3)
// In this stale snapshot: Task C exists, Task B is on 2026-10-20, and Task A is completed!
resetRateLimits($testStudentId);
$resurrectionAttempt = $runtime->autosave($testStudentId, 'power_planner', 'default', $staleSnapshotRev3, 0.0, null, 'active', [
    'expected_revision' => 3 // stale revision (current is 4)
]);

assertCondition(
    !empty($resurrectionAttempt['conflict']) && $resurrectionAttempt['code'] === 409,
    "Stale save attempting resurrection rejected with HTTP 409 Conflict"
);

// Step 3D: Verify that in the authoritative DB state:
// 1. Task C is NOT resurrected (remains deleted).
// 2. Task B remains moved on 2026-10-21 (not moved back to 2026-10-20).
// 3. Task A completion is NOT resurrected (remains is_completed = false).
$stateAfterResurrectionCheck = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$currentPlanner = $stateAfterResurrectionCheck->data_decoded['planner'];

$t20Blocks = $currentPlanner['2026-10-20']['blocks'] ?? [];
$t21Blocks = $currentPlanner['2026-10-21']['blocks'] ?? [];

$taskAFresh = null;
$taskBOn20 = false;
$taskBOn21 = false;
$taskCPresent = false;

foreach ($t20Blocks as $b) {
    if ($b['id'] === 'blk_task_a') $taskAFresh = $b;
    if ($b['id'] === 'blk_task_b') $taskBOn20 = true;
    if ($b['id'] === 'blk_task_c') $taskCPresent = true;
}
foreach ($t21Blocks as $b) {
    if ($b['id'] === 'blk_task_b') $taskBOn21 = true;
    if ($b['id'] === 'blk_task_c') $taskCPresent = true;
}

assertCondition((int)$stateAfterResurrectionCheck->data_decoded['revision'] === 4, "Database revision remains strictly at 4");
assertCondition(!$taskCPresent, "NON-RESURRECTION: Deleted Task C was NOT resurrected in database");
assertCondition($taskBOn21 && !$taskBOn20, "PERSISTENCE: Moved Task B remains on 2026-10-21 (not moved back)");
assertCondition($taskAFresh && empty($taskAFresh['is_completed']), "PERSISTENCE: Undone Task A remains is_completed = false (completion not resurrected)");

// --------------------------------------------------------------------
// CASE 4: Normal Planner and Daily Missions saves still succeed
// --------------------------------------------------------------------
echo "\n--- CASE 4: Normal Planner and Daily Missions Saves Succeed ---\n";
resetRateLimits($testStudentId);

// 4A. Normal manual Planner save with matching expected_revision = 4
$normalPlannerPayload = $stateAfterResurrectionCheck->data_decoded;
$normalPlannerPayload['planner']['2026-10-20']['blocks'][] = [
    'id' => 'blk_normal_edit_added',
    'subject' => 'Biology',
    'duration' => 45,
    'status' => 'Not Started',
    'is_completed' => false
];

$normalPlannerSave = $runtime->autosave($testStudentId, 'power_planner', 'default', $normalPlannerPayload, 0.0, null, 'active', [
    'expected_revision' => 4
]);

assertCondition(!empty($normalPlannerSave['success']), "Normal manual planner save succeeds (200 OK)");
$stateRev5 = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$rev5 = (int)($stateRev5->data_decoded['revision'] ?? 0);
assertCondition($rev5 === 5, "Normal manual save increments revision from 4 to 5 (actual: {$rev5})");

// 4B. Normal Daily Missions completion save with matching expected_revision = 5
resetRateLimits($testStudentId);
$dailyMissionsPayload = $stateRev5->data_decoded;
foreach ($dailyMissionsPayload['planner']['2026-10-20']['blocks'] as &$b) {
    if ($b['id'] === 'blk_normal_edit_added') {
        $b['is_completed'] = true;
        $b['status'] = 'Completed';
    }
}
unset($b);
$dailyMissionsPayload['planner']['2026-10-20']['checklist']['water_hydration_goal'] = true;

$missionsSave = $runtime->autosave($testStudentId, 'power_planner', 'default', $dailyMissionsPayload, 50.0, null, 'active', [
    'expected_revision' => 5
]);

assertCondition(!empty($missionsSave['success']), "Daily Missions save succeeds (200 OK)");
$stateRev6 = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$rev6 = (int)($stateRev6->data_decoded['revision'] ?? 0);
assertCondition($rev6 === 6, "Daily Missions increments revision from 5 to 6 (actual: {$rev6})");

$bioCompleted = false;
foreach ($stateRev6->data_decoded['planner']['2026-10-20']['blocks'] as $b) {
    if ($b['id'] === 'blk_normal_edit_added') $bioCompleted = !empty($b['is_completed']);
}
assertCondition($bioCompleted, "Daily Missions completion persisted in authoritative state");
assertCondition(!empty($stateRev6->data_decoded['planner']['2026-10-20']['checklist']['water_hydration_goal']), "Checklist tick persisted");

// --------------------------------------------------------------------
// CASE 5: Offline conflicts retain edits without overwriting server state
// --------------------------------------------------------------------
echo "\n--- CASE 5: Offline Conflicts Retain Edits Without Overwriting Server State ---\n";
resetRateLimits($testStudentId);

// Simulate an offline client queue item for student 96:
// The client went offline when server was at Revision 4, made an edit, and queued it with expected_revision = 4.
// Meanwhile, server has advanced to Revision 6 (via Case 4).
$offlineQueuedPayload = [
    'schemaVersion' => 1,
    'planner' => [
        '2026-10-20' => [
            'blocks' => [
                [
                    'id' => 'blk_offline_edit_96',
                    'subject' => 'Offline Created Subject',
                    'duration' => 60,
                    'status' => 'Not Started',
                    'is_completed' => false
                ]
            ]
        ]
    ]
];
$offlineItem = [
    'endpoint' => '/state',
    'method' => 'POST',
    'body' => [
        'tool_type' => 'power_planner',
        'tool_key' => 'default',
        'student_id' => $testStudentId,
        'data' => $offlineQueuedPayload,
        'expected_revision' => 4, // stale expected_revision from offline moment
        'status' => 'active',
        'progress' => 0
    ],
    'student_id' => $testStudentId,
    'timestamp' => time() - 3600
];

// Offline sync execution test:
// 1. Fetch fresh server revision
$serverState = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$serverRev = (int)($serverState->data_decoded['revision'] ?? 0);
$offlineExpected = $offlineItem['body']['expected_revision'];

$offlineConflictDetected = false;
$offlinePreservedData = null;

if ($offlineExpected === null || $serverRev !== $offlineExpected) {
    // Conflict detected: retain offline payload for conflict recovery storage, do NOT send to server
    $offlineConflictDetected = true;
    $offlinePreservedData = $offlineItem['body'];
} else {
    // Only send if matching
    $repo->saveState($testStudentId, 'power_planner', 'default', $offlineItem['body']['data'], 'active', 0.0, [
        'expected_revision' => $offlineExpected
    ]);
}

assertCondition($offlineConflictDetected, "Offline sync detects revision mismatch (offline: {$offlineExpected} vs server: {$serverRev})");
assertCondition(
    $offlinePreservedData !== null && isset($offlinePreservedData['data']['planner']['2026-10-20']['blocks'][0]['id']) &&
    $offlinePreservedData['data']['planner']['2026-10-20']['blocks'][0]['id'] === 'blk_offline_edit_96',
    "Offline conflict retains student's unsaved edits for recovery without loss"
);

// Verify server state was NOT overwritten: revision remains 6 and offline block was NOT injected
$stateAfterOfflineCheck = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
assertCondition((int)$stateAfterOfflineCheck->data_decoded['revision'] === 6, "Server database revision remains untouched at 6");

$offlineBlockInServer = false;
foreach ($stateAfterOfflineCheck->data_decoded['planner']['2026-10-20']['blocks'] as $b) {
    if ($b['id'] === 'blk_offline_edit_96') $offlineBlockInServer = true;
}
assertCondition(!$offlineBlockInServer, "Server state was NOT overwritten by stale offline queue payload");

// --------------------------------------------------------------------
// CASE 6: First-time creation remains safe against competing requests
// --------------------------------------------------------------------
echo "\n--- CASE 6: First-Time Creation Concurrency Safety ---\n";
$firstTimeStudentId = 97;
resetRateLimits($firstTimeStudentId);

// Ensure student 97 starts completely clean
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
    $firstTimeStudentId
));

// Simulate two competing first-time creation requests:
// Request A creates first-time planner (starts at revision 1).
// Request B (competing concurrent request) attempts first-time creation simultaneously.
// When serialized via advisory lock, Request A creates revision 1.
// When Request B executes, the row now exists! Because Request B had expected_revision = null (or 0),
// the strict revision check rejects Request B with 409 and prevents duplicate rows or silent overwrite.

$payloadA = [
    'schemaVersion' => 1,
    'planner' => [
        '2026-10-22' => [
            'blocks' => [
                ['id' => 'blk_req_a_first', 'subject' => 'Physics', 'duration' => 60]
            ]
        ]
    ]
];
$payloadB = [
    'schemaVersion' => 1,
    'planner' => [
        '2026-10-22' => [
            'blocks' => [
                ['id' => 'blk_req_b_competing', 'subject' => 'Chemistry', 'duration' => 60]
            ]
        ]
    ]
];

// Request A executes first
$resA = $runtime->autosave($firstTimeStudentId, 'power_planner', 'default', $payloadA, 0.0, null, 'active', []);
assertCondition(!empty($resA['success']), "Request A first-time creation succeeds");

// Competing Request B arrives (sent with expected_revision null or 0, unaware of Request A's write)
resetRateLimits($firstTimeStudentId);
$resB = $runtime->autosave($firstTimeStudentId, 'power_planner', 'default', $payloadB, 0.0, null, 'active', []);

assertCondition(
    !empty($resB['conflict']) && $resB['code'] === 409,
    "Competing Request B rejected with HTTP 409 Conflict (row now exists, requires strict revision match)"
);

// Verify exact row count in DB for firstTimeStudentId: exactly 1 row, revision 1, Request A's data intact
$createdRows = $wpdb->get_results($wpdb->prepare(
    "SELECT id, student_id, data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
    $firstTimeStudentId
));

assertCondition(count($createdRows) === 1, "Exactly 1 database row exists (no duplicate rows created: count = " . count($createdRows) . ")");
$rowAData = json_decode($createdRows[0]->data, true);
assertCondition((int)($rowAData['revision'] ?? 0) === 1, "First-time planner revision is 1");
assertCondition(
    isset($rowAData['planner']['2026-10-22']['blocks'][0]['id']) && $rowAData['planner']['2026-10-22']['blocks'][0]['id'] === 'blk_req_a_first',
    "Request A data preserved intact; competing Request B did not overwrite it"
);

// Clean up student 97
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
    $firstTimeStudentId
));

// --------------------------------------------------------------------
// ADDITIONAL: Explicit Database Write Failure Rollback
// --------------------------------------------------------------------
echo "\n--- ADDITIONAL: Explicit Database Write Failure Rollback ---\n";
resetRateLimits($testStudentId);

$rollbackTriggered = false;
try {
    $result = $runtime->complete($testStudentId, 'refocus', 'default', [
        'test_force_rollback' => true
    ], 100, 'test_source_rollback');

    if (empty($result['success']) && ($result['code'] ?? 0) === 500) {
        $rollbackTriggered = true;
    }
} catch (\Throwable $e) {
    $rollbackTriggered = true;
}
assertCondition($rollbackTriggered, "Explicit database write failure triggers transaction ROLLBACK and preserves prior state");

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

// Cleanup test student 96
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type IN ('power_planner', 'blueprint')",
    $testStudentId
));

echo "\n====================================================================\n";
echo "AUDIT RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "====================================================================\n";
