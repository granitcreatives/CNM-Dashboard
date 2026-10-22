<?php
/**
 * Test Suite: Interleaved Concurrency & Evidence Wording Verification
 * 
 * Verifies:
 * 1. Evidence wording: Chapter grade origin (student-reported, mentor-entered, assessment-derived),
 *    Grade A non-mastery disclosure, and Chapter Weightage planning assumption citations (v2025.1).
 * 2. Deliberately interleaved requests:
 *    - Blueprint publish vs. concurrent manual planner save (Conflict / Capacity exceeded -> rollback & preserved manual change)
 *    - Blueprint publish vs. concurrent manual planner save (Compatible -> safe merge & preserved manual change)
 *    - Two concurrent Blueprint publishes (In-place deduplication, 0 duplicates, identical task ID sets)
 * 3. Complete resulting task ID sets, capacity bounds, and Student 95 database invariant.
 */

require_once __DIR__ . '/../../../../wp-load.php';

use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;

echo "====================================================================\n";
echo "REFOCUS 90-DAY BLUEPRINT: CONCURRENCY & EVIDENCE WORDING AUDIT\n";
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

// Verify Student 95 Invariant BEFORE test
$s95_before = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95_before && (int)$s95_before->student_id === 95 && $s95_before->updated_at === '2026-10-16 13:44:05',
    "Student 95 Invariant Check (Pre-Test)",
    "Row 24 student_id: {$s95_before->student_id}, updated_at: {$s95_before->updated_at}"
);

// ====================================================================
// SECTION 1: EVIDENCE WORDING & DISCLOSURES
// ====================================================================
echo "\n--- SECTION 1: EVIDENCE WORDING & DISCLOSURES ---\n";

// 1.1 Verify Weightage Dataset Constants
assertCondition(
    ChapterWeightageData::DATASET_VERSION === 'v2025.1',
    "Weightage Dataset Version is explicitly defined",
    "Version: " . ChapterWeightageData::DATASET_VERSION
);
assertCondition(
    ChapterWeightageData::IS_VERIFIED_EXAM_FACT === false,
    "Weightage is marked as NOT a verified exam fact",
    "IS_VERIFIED_EXAM_FACT = false"
);
assertCondition(
    strpos(ChapterWeightageData::DATASET_CITATION, 'Planning assumption') !== false,
    "Weightage citation explicitly labels data as planning assumption",
    "Citation: " . ChapterWeightageData::DATASET_CITATION
);

// 1.2 Test Origin Tracking: Student-Reported
$repo->saveState($testStudentId, 'rank_snapshot', 'default', [
    'origin' => 'student-reported',
    'grades' => [
        md5('Class 12_Physics_01 Electrostatics') => 'C',
        md5('Class 12_Physics_10 Modern Physics') => 'A'
    ]
], 'active');

$bpStudent = $service->buildBlueprint($testStudentId);
$chGradesStudent = $bpStudent['evidence_inputs']['chapter_grades'];
assertCondition(
    $chGradesStudent['origin'] === 'student-reported' && $chGradesStudent['origin_label'] === 'Student-Reported',
    "Evidence Wording: Chapter grades origin correctly labeled 'Student-Reported'",
    "Origin: {$chGradesStudent['origin']}, Label: {$chGradesStudent['origin_label']}"
);
assertCondition(
    $chGradesStudent['mastery_notice'] === 'Grade A reflects reported preparation familiarity, not proven exam mastery.',
    "Evidence Wording: Grade A non-mastery notice is present and unambiguous",
    "Notice: {$chGradesStudent['mastery_notice']}"
);

// 1.3 Test Origin Tracking: Mentor-Entered
$repo->saveState($testStudentId, 'rank_snapshot', 'default', [
    'origin' => 'mentor-entered',
    'grades' => [
        md5('Class 12_Physics_01 Electrostatics') => 'B'
    ]
], 'active');

$bpMentor = $service->buildBlueprint($testStudentId);
$chGradesMentor = $bpMentor['evidence_inputs']['chapter_grades'];
assertCondition(
    $chGradesMentor['origin'] === 'mentor-entered' && $chGradesMentor['origin_label'] === 'Mentor-Entered',
    "Evidence Wording: Chapter grades origin correctly labeled 'Mentor-Entered'",
    "Origin: {$chGradesMentor['origin']}, Label: {$chGradesMentor['origin_label']}"
);

// 1.4 Test Origin Tracking: Assessment-Derived
$repo->saveState($testStudentId, 'rank_snapshot', 'default', [
    'origin' => 'assessment-derived',
    'grades' => [
        md5('Class 12_Physics_01 Electrostatics') => 'C'
    ]
], 'active');

$bpAssessment = $service->buildBlueprint($testStudentId);
$chGradesAssessment = $bpAssessment['evidence_inputs']['chapter_grades'];
assertCondition(
    $chGradesAssessment['origin'] === 'assessment-derived' && $chGradesAssessment['origin_label'] === 'Assessment-Derived',
    "Evidence Wording: Chapter grades origin correctly labeled 'Assessment-Derived'",
    "Origin: {$chGradesAssessment['origin']}, Label: {$chGradesAssessment['origin_label']}"
);

// 1.5 Verify Evidence Ledger Disclosures
$ledger = $bpStudent['evidence_ledger'];
$citations = array_column($ledger['source_citations'], 'status', 'name');
assertCondition(
    isset($citations['Chapter Syllabus Weightages']) && $citations['Chapter Syllabus Weightages'] === 'Planning Assumption',
    "Evidence Ledger: Chapter Syllabus Weightages status labeled 'Planning Assumption'",
    "Status: " . ($citations['Chapter Syllabus Weightages'] ?? 'none')
);

$hasMasteryGuarantee = false;
$hasWeightageGuarantee = false;
foreach ($ledger['integrity_guarantees'] as $g) {
    if (strpos($g, 'not proven exam mastery') !== false) $hasMasteryGuarantee = true;
    if (strpos($g, 'planning assumptions') !== false) $hasWeightageGuarantee = true;
}
assertCondition($hasMasteryGuarantee, "Evidence Ledger Integrity: Discloses Grade A does not equate to proven mastery");
assertCondition($hasWeightageGuarantee, "Evidence Ledger Integrity: Discloses chapter weightages are planning assumptions");

// 1.6 Verify Proposed Tasks Reason Wording
$tasks = $bpStudent['proposed_tasks_next_7_days'];
$sampleTask = $tasks[0] ?? null;
assertCondition(
    $sampleTask && strpos($sampleTask['priority_reason'], 'planning weightage assumption') !== false,
    "Proposed Task Reason: Does not present weightage as established exam fact",
    "Reason: " . ($sampleTask['priority_reason'] ?? 'none')
);

// ====================================================================
// SECTION 2: CONCURRENT WRITES & INTERLEAVED SAFETY
// ====================================================================
echo "\n--- SECTION 2: CONCURRENT WRITES & INTERLEAVED EXECUTION ---\n";

$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'blueprint'", $testStudentId));
$repo->saveState($testStudentId, 'blueprint', 'default', [
    'assumptions' => [
        'weekly_availability_hours' => [
            'Monday' => 4.5, 'Tuesday' => 4.5, 'Wednesday' => 4.5,
            'Thursday' => 4.5, 'Friday' => 4.5, 'Saturday' => 4.5, 'Sunday' => 4.5
        ],
        'buffer_pct' => 15.0,
        'unavailable_dates' => []
    ],
    'status' => 'active'
]);

$todayStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

// Helper to reset Student 96 planner state
$resetPlanner = function(array $plannerMap = []) use ($repo, $testStudentId) {
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'", $testStudentId));
    $repo->saveState($testStudentId, 'power_planner', 'default', [
        'revision' => 1,
        'planner'  => $plannerMap
    ], 'active');
};

// 2.1 Interleaved Test 1: Blueprint Publish vs. Concurrent Manual Save (CONFLICT CASE)
// Blueprint proposes two 60m tasks for today (120m total).
// Student availability: 4.5h, 15% buffer -> 3.825h = 229m net capacity.
// While Blueprint is publishing (after capacity check, before write),
// a concurrent manual save commits a 180m block for today.
// Total attempted: 180m + 120m = 300m > 229m -> CAPACITY EXCEEDED!
echo "\n[Test 2.1: Interleaved Publish vs Manual Save - Capacity Conflict]\n";
$resetPlanner();

$proposedTasks = [
    [
        'task_id'           => 'bp_task_math_01',
        'planned_date'      => $todayStr,
        'subject'           => 'Mathematics',
        'chapter'           => 'Sets and Relations',
        'task_type'         => 'Theory',
        'estimated_minutes' => 60,
        'objective'         => 'Complete theory review',
    ],
    [
        'task_id'           => 'bp_task_math_02',
        'planned_date'      => $todayStr,
        'subject'           => 'Mathematics',
        'chapter'           => 'Functions',
        'task_type'         => 'Problem Solving',
        'estimated_minutes' => 60,
        'objective'         => 'Complete 20 practice drills',
    ]
];

// Publish with interleaved hook that executes a concurrent manual save
$interleavedManualTask = [
    'id'       => 'blk_manual_physics_urgent',
    'subject'  => 'Physics',
    'chapter'  => 'Electrostatics',
    'duration' => 180,
    'status'   => 'Not Started',
    'origin'   => 'manual',
    'notes'    => 'Urgent homework block added in Tab B'
];

$resultConflict = $service->publishToPlanner($testStudentId, $proposedTasks, [
    'test_interleave_hook' => function() use ($repo, $testStudentId, $todayStr, $interleavedManualTask) {
        // Interleaved concurrent request: student saves in Tab B
        $repo->saveState($testStudentId, 'power_planner', 'default', [
            'planner'  => [
                $todayStr => [
                    'blocks' => [$interleavedManualTask]
                ]
            ]
        ], 'active', 0.0, ['expected_revision' => 1]);
    }
]);

assertCondition(
    $resultConflict['success'] === false && !empty($resultConflict['conflict']),
    "Interleaved Test 1: Blueprint publish correctly rejected due to concurrent capacity conflict",
    "Message: " . ($resultConflict['message'] ?? 'none')
);
assertCondition(
    !empty($resultConflict['concurrent_race_detected']),
    "Interleaved Test 1: Explicitly flagged as concurrent race detected"
);

// Verify DB: manual task must be 100% PRESERVED, blueprint tasks must NOT overwrite it
$stateAfterConflict = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$blocksInDb = $stateAfterConflict->data_decoded['planner'][$todayStr]['blocks'] ?? [];
$blockIdsInDb = array_column($blocksInDb, 'id');

assertCondition(
    in_array('blk_manual_physics_urgent', $blockIdsInDb, true),
    "Interleaved Test 1: Manual task was 100% preserved in DB (never silently overwritten)",
    "Block IDs in DB: " . implode(', ', $blockIdsInDb)
);
assertCondition(
    !in_array('blk_bp_' . substr(md5('bp_task_math_01'), 0, 12), $blockIdsInDb, true),
    "Interleaved Test 1: Blueprint tasks were NOT written into over-capacity day",
    "Count of blocks in DB: " . count($blocksInDb)
);


// 2.2 Interleaved Test 2: Blueprint Publish vs. Concurrent Manual Save (COMPATIBLE CASE)
// Available capacity: 229m. Proposed task: 60m.
// Concurrent manual save: 60m Chemistry block.
// Total: 60m + 60m = 120m <= 229m -> Fits!
// Expected: Blueprint detects revision change, re-validates capacity (fits),
// merges proposed tasks ON TOP OF fresh manual state without losing manual block.
echo "\n[Test 2.2: Interleaved Publish vs Manual Save - Compatible Merge]\n";
$resetPlanner();

$singleProposedTask = [
    [
        'task_id'           => 'bp_task_math_single',
        'planned_date'      => $todayStr,
        'subject'           => 'Mathematics',
        'chapter'           => 'Quadratic Equations',
        'task_type'         => 'Problem Solving',
        'estimated_minutes' => 60,
        'objective'         => 'Solve 15 problem sets',
    ]
];

$interleavedCompatibleTask = [
    'id'       => 'blk_manual_chem_compat',
    'subject'  => 'Chemistry',
    'chapter'  => 'Chemical Bonding',
    'duration' => 60,
    'status'   => 'Not Started',
    'origin'   => 'manual',
    'notes'    => 'Manual revision block'
];

$resultCompatible = $service->publishToPlanner($testStudentId, $singleProposedTask, [
    'test_interleave_hook' => function() use ($repo, $testStudentId, $todayStr, $interleavedCompatibleTask) {
        $repo->saveState($testStudentId, 'power_planner', 'default', [
            'planner'  => [
                $todayStr => [
                    'blocks' => [$interleavedCompatibleTask]
                ]
            ]
        ], 'active', 0.0, ['expected_revision' => 1]);
    }
]);

assertCondition(
    $resultCompatible['success'] === true,
    "Interleaved Test 2: Compatible publish succeeded after re-validation",
    "Published count: " . ($resultCompatible['published_count'] ?? 0)
);

// Verify DB: BOTH the manual task AND the blueprint task must be present in complete task set!
$stateAfterCompat = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$blocksInDb2 = $stateAfterCompat->data_decoded['planner'][$todayStr]['blocks'] ?? [];
$blockIds2 = array_column($blocksInDb2, 'id');
$bpExpectedId = 'blk_bp_' . substr(md5('bp_task_math_single'), 0, 12);

assertCondition(
    in_array('blk_manual_chem_compat', $blockIds2, true) && in_array($bpExpectedId, $blockIds2, true),
    "Interleaved Test 2: Complete resulting task ID set contains BOTH manual and blueprint tasks",
    "Resulting Block IDs: " . implode(', ', $blockIds2)
);

$totalAllocatedMin = array_sum(array_column($blocksInDb2, 'duration'));
assertCondition(
    $totalAllocatedMin <= 229,
    "Interleaved Test 2: Total duration respects capacity limits (60m + 60m = 120m <= 229m)",
    "Total minutes: {$totalAllocatedMin}m / 229m limit"
);


// 2.3 Interleaved Test 3: Two Concurrent Blueprint Publishes (Idempotency & Duplicate Protection)
// Publish 1 and Publish 2 both publish the exact same 3 proposed tasks.
// Publish 2 executes during Publish 1's interleaving hook.
// Expected: Exactly 3 tasks in DB. 0 duplicates. Complete task ID set identical.
echo "\n[Test 2.3: Two Concurrent Blueprint Publishes - Duplicate Protection]\n";
$resetPlanner();

$threeTasks = [
    [
        'task_id'           => 'bp_task_concurrent_01',
        'planned_date'      => $todayStr,
        'subject'           => 'Physics',
        'chapter'           => 'Vectors',
        'task_type'         => 'Theory',
        'estimated_minutes' => 45,
    ],
    [
        'task_id'           => 'bp_task_concurrent_02',
        'planned_date'      => $todayStr,
        'subject'           => 'Chemistry',
        'chapter'           => 'Atomic Structure',
        'task_type'         => 'Problem Solving',
        'estimated_minutes' => 45,
    ],
    [
        'task_id'           => 'bp_task_concurrent_03',
        'planned_date'      => $todayStr,
        'subject'           => 'Mathematics',
        'chapter'           => 'Functions',
        'task_type'         => 'Mock Test',
        'estimated_minutes' => 60,
    ]
];

$resultPub1 = $service->publishToPlanner($testStudentId, $threeTasks, [
    'test_interleave_hook' => function() use ($service, $testStudentId, $threeTasks) {
        // Concurrent Publish 2 runs and commits
        $resPub2 = $service->publishToPlanner($testStudentId, $threeTasks);
        echo "   [Concurrent Publish 2]: Published {$resPub2['published_count']} tasks.\n";
    }
]);

assertCondition(
    $resultPub1['success'] === true,
    "Interleaved Test 3: Publish 1 completed successfully after Publish 2"
);

$stateAfterConcurrent = $repo->getCurrentState($testStudentId, 'power_planner', 'default');
$finalBlocks = $stateAfterConcurrent->data_decoded['planner'][$todayStr]['blocks'] ?? [];

$finalBpTaskIds = [];
foreach ($finalBlocks as $fb) {
    if (!empty($fb['blueprint_task_id'])) {
        $finalBpTaskIds[] = $fb['blueprint_task_id'];
    }
}

$expectedTaskIds = ['bp_task_concurrent_01', 'bp_task_concurrent_02', 'bp_task_concurrent_03'];
sort($finalBpTaskIds);
sort($expectedTaskIds);

assertCondition(
    count($finalBlocks) === 3,
    "Interleaved Test 3: Duplicate protection verified: Exactly 3 blocks in DB (0 duplicate blocks)",
    "Block count: " . count($finalBlocks)
);
assertCondition(
    $finalBpTaskIds === $expectedTaskIds,
    "Interleaved Test 3: Complete resulting task ID set matches expected IDs exactly",
    "Final IDs: " . implode(', ', $finalBpTaskIds)
);

// ====================================================================
// SECTION 3: STUDENT 95 INVARIANT CHECK (POST-TEST)
// ====================================================================
echo "\n--- SECTION 3: INVARIANT PROTECTION ---\n";
$s95_after = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95_after && (int)$s95_after->student_id === 95 && $s95_after->updated_at === '2026-10-16 13:44:05',
    "Student 95 Invariant Strictly Preserved (Post-Test)",
    "Row 24 student_id: {$s95_after->student_id}, updated_at: {$s95_after->updated_at}"
);

// Cleanup Student 96 test state back to baseline
$resetPlanner();

echo "\n====================================================================\n";
echo "SUMMARY: {$passCount} PASSED, {$failCount} FAILED\n";
echo "====================================================================\n";

exit($failCount > 0 ? 1 : 0);
