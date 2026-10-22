<?php
require_once dirname(__DIR__) . '/app/public/wp-load.php';
global $wpdb;
$r = $wpdb->get_row("SELECT id, student_id, tool_type, tool_key, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
echo "INVARIANT: " . json_encode($r) . PHP_EOL;
