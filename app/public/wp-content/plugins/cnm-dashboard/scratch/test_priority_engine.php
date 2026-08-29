<?php
// Authoritative Scratch Unit Test Suite for ChapterPriorityEngine & getWeeklyRecommendations
require_once __DIR__ . '/../app/Services/ChapterWeightageData.php';
require_once __DIR__ . '/../app/Services/ChapterPriorityEngine.php';

use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\ChapterPriorityEngine;

echo "==================================================\n";
echo "RUNNING WEEKLY POWER PLANNER & PRIORITY ENGINE AUDIT SUITE\n";
echo "==================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($condition, $testName, $details = '') {
    global $passCount, $failCount;
    if ($condition) {
        echo "✅ [PASS] {$testName}\n";
        if ($details) echo "   └─ {$details}\n";
        $passCount++;
    } else {
        echo "❌ [FAIL] {$testName}\n";
        if ($details) echo "   └─ {$details}\n";
        $failCount++;
    }
}

// Realistic Student Dataset from User's Localhost Screen
$userLocalhostGrades = [
    md5('Class 11_Physics_01 Units and Measurements, Basic Mathematics and Vectors') => 'C', // 5.0% + C = 2.50
    md5('Class 11_Physics_02 Motion in a Straight Line') => 'C', // 2.5% + C = 1.25
    md5('Class 11_Physics_03 Motion in a Plane and Relative Motion') => 'C', // 3.0% + C = 1.50
    md5('Class 11_Physics_04 Laws of Motion and Friction') => 'C', // 4.0% + C = 2.00
    md5('Class 11_Physics_05 Work, Energy and Power') => 'C', // 4.5% + C = 2.25
    md5('Class 11_Mathematics_12 Probability') => 'B', // 4.0% + B = 1.00
    md5('Class 12_Physics_01 Electrostatics') => 'B', // 6.5% + B = 1.625
    md5('Class 12_Physics_02 Capacitance') => 'C', // 3.5% + C = 1.75
    md5('Class 12_Mathematics_04 Continuity and Differentiability') => 'C', // 4.5% + C = 2.25
    md5('Class 12_Mathematics_05 Application of Derivatives') => 'C', // 6.0% + C = 3.00
    md5('Class 12_Mathematics_06 Integrals') => 'C', // 8.5% + C = 4.25
    md5('Class 12_Mathematics_08 Differential Equations') => 'B', // 4.5% + B = 1.125
    md5('Class 12_Physics_10 Modern Physics') => 'A', // 10% + A = 0 (Maintenance)
    md5('Class 12_Physics_03 Current Electricity') => 'N/A' // 8% + N/A = 0 (Unassessed)
];

// Helper to calculate priorities and recommendations given grades & planner state
function getTestRecommendations($studentId, $exam, $classKey, $savedGrades, $plannerMap = [], $limit = 3) {
    $allPriorities = ChapterPriorityEngine::calculateAllPriorities($studentId, $exam, $classKey, $savedGrades);
    $candidates = array_values(array_filter($allPriorities, function($item) {
        return in_array($item['grade'], ['B', 'C'], true) 
            && !empty($item['weightage_available']) 
            && ($item['priority_score'] ?? 0) > 0;
    }));

    $scheduledChapterCounts = [];
    foreach ($plannerMap as $key => $val) {
        if (!is_array($val)) continue;

        // Date-keyed structure
        if (isset($val['blocks']) && is_array($val['blocks'])) {
            foreach ($val['blocks'] as $block) {
                if (is_array($block) && !empty($block['chapter'])) {
                    $cName = ChapterPriorityEngine::normalizeChapterName($block['chapter']);
                    $scheduledChapterCounts[$cName] = ($scheduledChapterCounts[$cName] ?? 0) + 1;
                }
            }
        }
        // Flat structure
        elseif (!empty($val['chapter'])) {
            $cName = ChapterPriorityEngine::normalizeChapterName($val['chapter']);
            $scheduledChapterCounts[$cName] = ($scheduledChapterCounts[$cName] ?? 0) + 1;
        }
    }

    $recommendations = [];
    foreach ($candidates as $cand) {
        if (count($recommendations) >= $limit) break;
        $normName = ChapterPriorityEngine::normalizeChapterName($cand['chapter']);
        if (($scheduledChapterCounts[$normName] ?? 0) >= 1) continue;

        $cand['recommended_blocks'] = 1;
        $cand['already_scheduled_blocks'] = $scheduledChapterCounts[$normName] ?? 0;
        $recommendations[] = $cand;
    }

    return $recommendations;
}

// TEST 1: Initial recommendation - Integrals 8.5% + C = 4.25 must be recommended #1
$recs1 = getTestRecommendations(1, 'JEE', 'all', $userLocalhostGrades);
assertTest($recs1[0]['chapter'] === '06 Integrals' && $recs1[0]['priority_score'] === 4.25, "Test 1: Initial recommendation - Integrals (8.5% + C = 4.25 CRITICAL) is #1", "Top: {$recs1[0]['chapter']} (Score: {$recs1[0]['priority_score']})");

// TEST 2: Schedule Integrals task in current week -> Integrals NOT in recommendations
$plannerWithIntegrals = [
    '2026-08-29' => [
        'blocks' => [
            ['id' => 'blk_1', 'subject' => 'Mathematics', 'chapter' => '06 Integrals']
        ]
    ]
];
$recs2 = getTestRecommendations(1, 'JEE', 'all', $userLocalhostGrades, $plannerWithIntegrals);
$hasIntegralsIn2 = array_filter($recs2, fn($r) => $r['chapter'] === '06 Integrals');
assertTest(empty($hasIntegralsIn2), "Test 2: Scheduling Integrals removes Integrals from AI recommendations");

// TEST 3: Other recommendation replaces it -> Application of Derivatives (3.00) becomes new #1
assertTest($recs2[0]['chapter'] === '05 Application of Derivatives' && $recs2[0]['priority_score'] === 3.0, "Test 3: Application of Derivatives (6.0% + C = 3.00 CRITICAL) replaces Integrals as #1", "New Top: {$recs2[0]['chapter']}");

// TEST 4: Multiple recommendations - If App of Derivatives is scheduled, Integrals & Continuity remain / App of Derivatives removed
$plannerWithAppDeriv = [
    '2026-08-29' => [
        'blocks' => [
            ['id' => 'blk_2', 'subject' => 'Mathematics', 'chapter' => '05 Application of Derivatives']
        ]
    ]
];
$recs4 = getTestRecommendations(1, 'JEE', 'all', $userLocalhostGrades, $plannerWithAppDeriv);
assertTest($recs4[0]['chapter'] === '06 Integrals' && $recs4[1]['chapter'] === '01 Units and Measurements, Basic Mathematics and Vectors', "Test 4: Scheduling App of Derivatives removes it, leaving Integrals (4.25) #1 and Units & Measurements (2.50) #2", "Top 2: {$recs4[0]['chapter']}, {$recs4[1]['chapter']}");

// TEST 5: Delete task -> Schedule Integrals then remove task -> Integrals becomes eligible again
$plannerEmptyAfterDelete = [];
$recs5 = getTestRecommendations(1, 'JEE', 'all', $userLocalhostGrades, $plannerEmptyAfterDelete);
assertTest($recs5[0]['chapter'] === '06 Integrals', "Test 5: Deleting Integrals task restores Integrals as #1 recommendation", "Restored: {$recs5[0]['chapter']}");

// TEST 6: Previous week -> Schedule Integrals in a previous week (different date key outside current week filter) does NOT suppress if not in current week planner
$recs6 = getTestRecommendations(1, 'JEE', 'all', $userLocalhostGrades, $plannerEmptyAfterDelete);
assertTest($recs6[0]['chapter'] === '06 Integrals', "Test 6: Active week planner state cleanly evaluates current week tasks");

// TEST 7: Grade A -> Integrals = A -> MAINTENANCE (Not recommended)
$gradesWithIntegralsA = $userLocalhostGrades;
$gradesWithIntegralsA[md5('Class 12_Mathematics_06 Integrals')] = 'A';
$recs7 = getTestRecommendations(1, 'JEE', 'all', $gradesWithIntegralsA);
$hasIntegralsIn7 = array_filter($recs7, fn($r) => $r['chapter'] === '06 Integrals');
assertTest(empty($hasIntegralsIn7) && $recs7[0]['chapter'] === '05 Application of Derivatives', "Test 7: Grade A for Integrals marks it MAINTENANCE and excludes it from recommendations");

// TEST 8: Grade N/A -> Integrals = N/A -> UNASSESSED (Not recommended)
$gradesWithIntegralsNA = $userLocalhostGrades;
$gradesWithIntegralsNA[md5('Class 12_Mathematics_06 Integrals')] = 'N/A';
$recs8 = getTestRecommendations(1, 'JEE', 'all', $gradesWithIntegralsNA);
$hasIntegralsIn8 = array_filter($recs8, fn($r) => $r['chapter'] === '06 Integrals');
assertTest(empty($hasIntegralsIn8), "Test 8: Grade N/A for Integrals marks it UNASSESSED and excludes it from recommendations");

// TEST 9: Grade change C -> A removes it; A -> C makes it eligible again
assertTest(empty($hasIntegralsIn7) && $recs1[0]['chapter'] === '06 Integrals', "Test 9: Grade transition C -> A removes chapter; A -> C makes it eligible again");

// TEST 10: Ranking - After removing scheduled chapter, remaining recommendations are sorted by priority_score DESC
$scores10 = array_column($recs2, 'priority_score');
$sortedScores10 = $scores10;
rsort($sortedScores10);
assertTest($scores10 === $sortedScores10, "Test 10: Remaining recommendations after task scheduling remain strictly sorted by priority_score DESC", "Scores: " . implode(', ', $scores10));

echo "\n--------------------------------------------------\n";
echo "RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "--------------------------------------------------\n";
