<?php
require 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
global $wpdb;

echo "=== OUTBOX EVENTS INVENTORY ===\n";
$outboxRows = $wpdb->get_results("SELECT id, student_id, tool_type, action_id, status, attempts, claimed_by, claim_token, processed_at, created_at, updated_at FROM {$wpdb->prefix}cnm_outbox_events ORDER BY id ASC", ARRAY_A);
echo "Total outbox rows: " . count($outboxRows) . "\n";
foreach ($outboxRows as $r) {
    echo "ID: {$r['id']} | Student: {$r['student_id']} | Tool: {$r['tool_type']} | Status: {$r['status']} | Attempts: {$r['attempts']} | Processed: {$r['processed_at']} | Created: {$r['created_at']} | Action: {$r['action_id']}\n";
}

echo "\n=== STUDENT 96 INVENTORY ===\n";
$tables = [
    'cnm_outbox_events',
    'cnm_xp_transactions',
    'cnm_universal_tool_states',
    'cnm_universal_tool_history',
    'cnm_events',
    'cnm_learning_ledger',
    'cnm_ai_context',
    'cnm_dashboard_snapshot',
    'cnm_readiness_states',
    'cnm_readiness_history',
    'cnm_cognitive_bugs',
    'cnm_confidence_logs',
    'cnm_mock_autopsies',
    'cnm_mock_autopsy_items',
    'cnm_mock_autopsy_followups',
    'cnm_review_items',
    'cnm_review_history',
    'cnm_win_vault',
];

foreach ($tables as $t) {
    $tbl = $wpdb->prefix . $t;
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tbl))) {
        $cnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tbl} WHERE student_id = %d", 96));
        $latest = $wpdb->get_var($wpdb->prepare("SELECT MAX(created_at) FROM {$tbl} WHERE student_id = %d", 96));
        if (!$latest) {
            $latest = $wpdb->get_var($wpdb->prepare("SELECT MAX(updated_at) FROM {$tbl} WHERE student_id = %d", 96));
        }
        if (!$latest) {
            $latest = $wpdb->get_var($wpdb->prepare("SELECT MAX(occurred_at) FROM {$tbl} WHERE student_id = %d", 96));
        }
        echo "Table {$t}: count = {$cnt}, latest timestamp = {$latest}\n";
    }
}

echo "\n=== STUDENT 95 ROW 24 ===\n";
$r95 = $wpdb->get_row("SELECT id, student_id, tool_type, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
print_r($r95);
