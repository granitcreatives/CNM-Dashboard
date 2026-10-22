<?php
require 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
global $wpdb;

echo "XP Transactions count for 96: " . $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_xp_transactions WHERE student_id = 96") . PHP_EOL;
echo "Outbox Events count for 96: " . $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_outbox_events WHERE student_id = 96") . PHP_EOL;
echo "Tool States count for 96: " . $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96") . PHP_EOL;
echo "Tool History count for 96: " . $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_history WHERE student_id = 96") . PHP_EOL;
$s95 = $wpdb->get_row("SELECT id, student_id, tool_type, updated_at FROM wp_cnm_universal_tool_states WHERE id = 24");
echo "Student 95 row 24: id={$s95->id}, student_id={$s95->student_id}, tool_type={$s95->tool_type}, updated_at={$s95->updated_at}" . PHP_EOL;


