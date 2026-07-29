<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration creating events (global event store), dashboard snapshot, confidence logs,
 * cognitive bugs, and operator profiles tables.
 */
class AddRuntimeAndSnapshotTablesMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '6.5.0';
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
        $table_confidence = $wpdb->prefix . 'cnm_confidence_logs';
        $table_bugs = $wpdb->prefix . 'cnm_cognitive_bugs';
        $table_profiles = $wpdb->prefix . 'cnm_operator_profiles';

        // 1. Create Global Event Store
        $sql_events = "CREATE TABLE IF NOT EXISTS {$table_events} (
            event_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_uuid CHAR(36) NOT NULL,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            tool_name VARCHAR(50) NOT NULL,
            event_type VARCHAR(100) NOT NULL,
            payload_json LONGTEXT NOT NULL,
            occurred_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            session_id VARCHAR(100) DEFAULT NULL,
            device_type VARCHAR(50) DEFAULT NULL,
            browser VARCHAR(100) DEFAULT NULL,
            application_version VARCHAR(20) DEFAULT NULL,
            PRIMARY KEY (event_id),
            UNIQUE KEY uq_event_uuid (event_uuid),
            KEY student_id (student_id),
            KEY tool_name (tool_name),
            KEY event_type (event_type),
            KEY occurred_at (occurred_at)
        ) {$charset_collate};";

        // 2. Create Dashboard Snapshot
        $sql_snapshot = "CREATE TABLE IF NOT EXISTS {$table_snapshot} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            readiness_score INT DEFAULT 0 NOT NULL,
            readiness_state VARCHAR(50) DEFAULT 'Getting Started' NOT NULL,
            predicted_rank VARCHAR(50) DEFAULT 'Foundation Band' NOT NULL,
            potential_rank VARCHAR(50) DEFAULT 'Foundation Band' NOT NULL,
            xp_total INT DEFAULT 0 NOT NULL,
            level INT DEFAULT 1 NOT NULL,
            streak INT DEFAULT 0 NOT NULL,
            todays_missions LONGTEXT DEFAULT NULL,
            active_focus_session LONGTEXT DEFAULT NULL,
            confidence_average DECIMAL(5,2) DEFAULT 0.00 NOT NULL,
            weakness_count INT DEFAULT 0 NOT NULL,
            latest_brain_dump LONGTEXT DEFAULT NULL,
            notifications LONGTEXT DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (student_id)
        ) {$charset_collate};";

        // 3. Create Confidence Logs
        $sql_confidence = "CREATE TABLE IF NOT EXISTS {$table_confidence} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            subject_id INT NOT NULL,
            confidence_score TINYINT NOT NULL,
            logged_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_student_subject (student_id, subject_id)
        ) {$charset_collate};";

        // 4. Create Cognitive Bug Tracker
        $sql_bugs = "CREATE TABLE IF NOT EXISTS {$table_bugs} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            bug_title VARCHAR(255) NOT NULL,
            category VARCHAR(50) NOT NULL,
            status VARCHAR(20) DEFAULT 'open' NOT NULL,
            logged_at DATETIME NOT NULL,
            resolved_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_student_status (student_id, status)
        ) {$charset_collate};";

        // 5. Create Operator Profile
        $sql_profiles = "CREATE TABLE IF NOT EXISTS {$table_profiles} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            exam_target VARCHAR(100) DEFAULT NULL,
            learning_style VARCHAR(50) DEFAULT NULL,
            strengths_json TEXT DEFAULT NULL,
            personal_mission_statement TEXT DEFAULT NULL,
            avatar_color VARCHAR(20) DEFAULT '#6C63FF' NOT NULL,
            exam_date DATE DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (student_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_events);
        dbDelta($sql_snapshot);
        dbDelta($sql_confidence);
        dbDelta($sql_bugs);
        dbDelta($sql_profiles);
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
        $table_confidence = $wpdb->prefix . 'cnm_confidence_logs';
        $table_bugs = $wpdb->prefix . 'cnm_cognitive_bugs';
        $table_profiles = $wpdb->prefix . 'cnm_operator_profiles';

        $wpdb->query("DROP TABLE IF EXISTS {$table_events};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_snapshot};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_confidence};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_bugs};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_profiles};");
    }
}
