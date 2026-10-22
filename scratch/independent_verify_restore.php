<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

echo "======================================================\n";
echo "INDEPENDENT VERIFICATION OF WORKING DATABASE RESTORATION\n";
echo "======================================================\n";

// 1. Load backup JSON
$backupPath = __DIR__ . '/backup_readiness_rank_345.json';
$rawJson = file_get_contents($backupPath);
$backupData = json_decode($rawJson, true);

// 2. Query readiness rows
$readinessRows = $wpdb->get_results(
    "SELECT * FROM `{$wpdb->prefix}cnm_readiness_states` WHERE student_id IN (3, 4, 5) ORDER BY student_id ASC",
    ARRAY_A
);
echo "Readiness rows found: " . count($readinessRows) . "\n";
if (count($readinessRows) !== 3) {
    echo "ERROR: Expected 3 readiness rows, found " . count($readinessRows) . "\n";
    exit(1);
}

// 3. Query rank rows
$rankRows = $wpdb->get_results(
    "SELECT * FROM `{$wpdb->prefix}cnm_rank_states` WHERE student_id IN (3, 4, 5) ORDER BY student_id ASC",
    ARRAY_A
);
echo "Rank rows found: " . count($rankRows) . "\n";
if (count($rankRows) !== 3) {
    echo "ERROR: Expected 3 rank rows, found " . count($rankRows) . "\n";
    exit(1);
}

// 4. Verify readiness columns with strict NULL vs empty string preservation
$readinessByStudent = [];
foreach ($readinessRows as $r) {
    $readinessByStudent[(int)$r['student_id']] = $r;
}

$readinessMismatches = 0;
foreach ($backupData['readiness'] as $expected) {
    $sid = (int)$expected['student_id'];
    $actual = $readinessByStudent[$sid];
    foreach ($expected as $col => $expVal) {
        $actVal = $actual[$col];
        if ($expVal === null && $actVal !== null) {
            echo "MISMATCH on readiness student {$sid} col {$col}: expected strict NULL, got " . var_export($actVal, true) . "\n";
            $readinessMismatches++;
        } elseif ($expVal !== null && $actVal === null) {
            echo "MISMATCH on readiness student {$sid} col {$col}: expected " . var_export($expVal, true) . ", got strict NULL\n";
            $readinessMismatches++;
        } elseif ($expVal !== null && (string)$actVal !== (string)$expVal) {
            echo "MISMATCH on readiness student {$sid} col {$col}: expected '{$expVal}', got '{$actVal}'\n";
            $readinessMismatches++;
        }
    }
}

if ($readinessMismatches === 0) {
    echo "[OK] All readiness columns match backup with 100% strict NULL/value fidelity.\n";
} else {
    echo "ERROR: Found {$readinessMismatches} readiness column mismatches!\n";
    exit(1);
}

// 5. Verify rank columns with strict NULL vs empty string preservation
$rankByStudent = [];
foreach ($rankRows as $r) {
    $rankByStudent[(int)$r['student_id']] = $r;
}

$rankMismatches = 0;
foreach ($backupData['rank'] as $expected) {
    $sid = (int)$expected['student_id'];
    $actual = $rankByStudent[$sid];
    foreach ($expected as $col => $expVal) {
        $actVal = $actual[$col];
        if ($expVal === null && $actVal !== null) {
            echo "MISMATCH on rank student {$sid} col {$col}: expected strict NULL, got " . var_export($actVal, true) . "\n";
            $rankMismatches++;
        } elseif ($expVal !== null && $actVal === null) {
            echo "MISMATCH on rank student {$sid} col {$col}: expected " . var_export($expVal, true) . ", got strict NULL\n";
            $rankMismatches++;
        } elseif ($expVal !== null && (string)$actVal !== (string)$expVal) {
            echo "MISMATCH on rank student {$sid} col {$col}: expected '{$expVal}', got '{$actVal}'\n";
            $rankMismatches++;
        }
    }
}

if ($rankMismatches === 0) {
    echo "[OK] All rank columns match backup with 100% strict NULL/value fidelity.\n";
} else {
    echo "ERROR: Found {$rankMismatches} rank column mismatches!\n";
    exit(1);
}

// 6. Verify Student 95 Row 24 invariant
$s95Row = $wpdb->get_row(
    "SELECT id, student_id, tool_type, updated_at FROM `{$wpdb->prefix}cnm_universal_tool_states` WHERE id = 24",
    ARRAY_A
);
echo "Student 95 Row 24: " . json_encode($s95Row) . "\n";
if ($s95Row && (int)$s95Row['student_id'] === 95 && $s95Row['tool_type'] === 'power_planner' && $s95Row['updated_at'] === '2026-10-16 13:44:05') {
    echo "[OK] Student 95 Row 24 invariant remained 100% unchanged.\n";
} else {
    echo "ERROR: Student 95 Row 24 invariant was violated!\n";
    exit(1);
}

echo "======================================================\n";
echo "ALL INDEPENDENT VERIFICATION CHECKS PASSED PERFECTLY!\n";
echo "======================================================\n";
