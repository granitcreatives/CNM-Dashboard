<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;

$u = get_user_by('id', 96);
echo "User 96: " . ($u ? $u->user_login : 'none') . PHP_EOL;

$rows = $wpdb->get_results("SELECT id, tool_type, tool_key, status, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
echo "Universal Tool States count for 96: " . count($rows) . PHP_EOL;
foreach ($rows as $r) {
    echo "  id: {$r->id}, tool_type: {$r->tool_type}, tool_key: {$r->tool_key}, status: {$r->status}, updated_at: {$r->updated_at}" . PHP_EOL;
}

$u95 = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
echo "Student 95 row 24: id={$u95->id}, student_id={$u95->student_id}, updated_at={$u95->updated_at}" . PHP_EOL;
