<?php
require_once __DIR__ . '/../../../../wp-load.php';
global $wpdb;

echo "=== wp_cnm_universal_tool_states COLUMNS ===\n";
$cols = $wpdb->get_results("DESCRIBE {$wpdb->prefix}cnm_universal_tool_states");
foreach ($cols as $c) {
    echo "{$c->Field} | {$c->Type} | {$c->Null} | {$c->Key} | {$c->Default}\n";
}

echo "\n=== ROW 24 (STUDENT 95) INVARIANT CHECK ===\n";
$row24 = $wpdb->get_row("SELECT id, student_id, tool_type, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
if ($row24) {
    echo "ID: {$row24->id}, Student: {$row24->student_id}, Tool: {$row24->tool_type}, Updated At: {$row24->updated_at}\n";
} else {
    echo "Row 24 not found!\n";
}

echo "\n=== STUDENT 96 STATES ===\n";
$st96 = $wpdb->get_results("SELECT id, student_id, tool_type, tool_key, status, updated_at, data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
foreach ($st96 as $s) {
    echo "ID: {$s->id}, Tool: {$s->tool_type}, Key: {$s->tool_key}, Updated At: {$s->updated_at}\n";
    if ($s->tool_type === 'power_planner') {
        $d = json_decode($s->data, true);
        echo "Planner Revision: " . ($d['revision'] ?? 'none') . "\n";
        echo "Planner Keys: " . implode(',', array_keys($d)) . "\n";
        if (isset($d['planner'])) {
            echo "Planner Dates: " . implode(', ', array_keys($d['planner'])) . "\n";
        }
    }
}
