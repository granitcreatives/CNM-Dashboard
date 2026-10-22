<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$d1 = $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id IN (3, 4, 5)");
$d2 = $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_rank_states WHERE student_id IN (3, 4, 5)");
echo "Deleted from readiness_states: {$d1}, rank_states: {$d2}\n";
