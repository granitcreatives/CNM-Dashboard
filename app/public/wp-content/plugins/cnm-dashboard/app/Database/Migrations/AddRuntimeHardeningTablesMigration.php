<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration hardening the runtime database schema.
 * Adds versioning and correlation columns to cnm_events, updates cnm_dashboard_snapshot with
 * intelligence metrics, and introduces tool usage analytics and AI context layers.
 */
class AddRuntimeHardeningTablesMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '6.6.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_events = $wpdb->prefix . 'cnm_events';
        $table_snapshot = $wpdb->prefix . 'cnm_dashboard_snapshot';
        $table_analytics = $wpdb->prefix . 'cnm_tool_analytics';
        $table_ai_context = $wpdb->prefix . 'cnm_ai_context';
        $table_metrics = $wpdb->prefix . 'cnm_runtime_metrics';

        // 1. Upgrade cnm_events
        $wpdb->query("ALTER TABLE {$table_events} 
            ADD COLUMN event_version INT DEFAULT 1 NOT NULL AFTER event_uuid,
            ADD COLUMN correlation_id CHAR(36) DEFAULT NULL AFTER event_version,
            ADD COLUMN event_name VARCHAR(100) DEFAULT NULL AFTER correlation_id;");

        // 2. Upgrade cnm_dashboard_snapshot
        $wpdb->query("ALTER TABLE {$table_snapshot} 
            ADD COLUMN last_activity DATETIME DEFAULT NULL,
            ADD COLUMN active_tool VARCHAR(50) DEFAULT NULL,
            ADD COLUMN daily_focus_time INT DEFAULT 0 NOT NULL,
            ADD COLUMN today_xp INT DEFAULT 0 NOT NULL,
            ADD COLUMN weekly_xp INT DEFAULT 0 NOT NULL,
            ADD COLUMN consistency_score INT DEFAULT 0 NOT NULL,
            ADD COLUMN next_recommended_action TEXT DEFAULT NULL,
            ADD COLUMN last_sync DATETIME DEFAULT NULL;");

        // 3. Create Tool Analytics
        $sql_analytics = "CREATE TABLE IF NOT EXISTS {$table_analytics} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            tool_name VARCHAR(50) NOT NULL,
            opens INT DEFAULT 0 NOT NULL,
            completions INT DEFAULT 0 NOT NULL,
            drafts INT DEFAULT 0 NOT NULL,
            avg_duration INT DEFAULT 0 NOT NULL,
            completion_rate DECIMAL(5,2) DEFAULT 0.00 NOT NULL,
            abandonment_rate DECIMAL(5,2) DEFAULT 0.00 NOT NULL,
            daily_usage INT DEFAULT 0 NOT NULL,
            weekly_usage INT DEFAULT 0 NOT NULL,
            PRIMARY KEY (student_id, tool_name)
        ) {$charset_collate};";

        // 4. Create AI Context
        $sql_ai = "CREATE TABLE IF NOT EXISTS {$table_ai_context} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            mood_trend TEXT DEFAULT NULL,
            confidence_trend TEXT DEFAULT NULL,
            focus_trend TEXT DEFAULT NULL,
            consistency_trend TEXT DEFAULT NULL,
            weak_subjects TEXT DEFAULT NULL,
            strongest_subjects TEXT DEFAULT NULL,
            behavioural_changes TEXT DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (student_id)
        ) {$charset_collate};";

        // 5. Create Runtime Metrics table
        $sql_metrics = "CREATE TABLE IF NOT EXISTS {$table_metrics} (
            metric_key VARCHAR(100) NOT NULL,
            metric_value VARCHAR(255) NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (metric_key)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_analytics);
        dbDelta($sql_ai);
        dbDelta($sql_metrics);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_events = $wpdb->prefix . 'cnm_events';
        $table_snapshot = $wpdb->prefix . 'cnm_dashboard_snapshot';
        $table_analytics = $wpdb->prefix . 'cnm_tool_analytics';
        $table_ai_context = $wpdb->prefix . 'cnm_ai_context';
        $table_metrics = $wpdb->prefix . 'cnm_runtime_metrics';

        $wpdb->query("DROP TABLE IF EXISTS {$table_analytics};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_ai_context};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_metrics};");

        $wpdb->query("ALTER TABLE {$table_events} 
            DROP COLUMN event_version,
            DROP COLUMN correlation_id,
            DROP COLUMN event_name;");

        $wpdb->query("ALTER TABLE {$table_snapshot} 
            DROP COLUMN last_activity,
            DROP COLUMN active_tool,
            DROP COLUMN daily_focus_time,
            DROP COLUMN today_xp,
            DROP COLUMN weekly_xp,
            DROP COLUMN consistency_score,
            DROP COLUMN next_recommended_action,
            DROP COLUMN last_sync;");
    }
}
