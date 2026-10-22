<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$row = $wpdb->get_row("SELECT id, student_id, tool_type, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
echo "Final Invariant Check:\n";
print_r($row);
assert((int)$row['student_id'] === 95);
assert($row['tool_type'] === 'power_planner');
assert($row['updated_at'] === '2026-10-16 13:44:05');
echo "INVARIANT 100% INTACT!\n";
