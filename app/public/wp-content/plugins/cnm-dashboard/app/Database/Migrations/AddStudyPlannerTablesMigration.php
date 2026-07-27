<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding cnm_study_planners table to support the Interactive Study Planner.
 */
class AddStudyPlannerTablesMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.8.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_name = $wpdb->prefix . 'cnm_study_planners';

        $sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            task_title VARCHAR(255) NOT NULL,
            task_description TEXT DEFAULT NULL,
            subject_id INT(11) DEFAULT NULL,
            topic_id INT(11) DEFAULT NULL,
            sub_topic_id INT(11) DEFAULT NULL,
            subject_tag VARCHAR(50) NOT NULL,
            due_date DATETIME NOT NULL,
            estimated_minutes INT(11) NOT NULL DEFAULT 0,
            actual_minutes INT(11) NOT NULL DEFAULT 0,
            status VARCHAR(50) DEFAULT 'planned' NOT NULL,
            completion_percent FLOAT DEFAULT 0.0 NOT NULL,
            focus_sessions_count INT(11) NOT NULL DEFAULT 0,
            completed_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY student_id (student_id),
            KEY subject_tag (subject_tag),
            KEY status (status),
            KEY due_date (due_date)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_name = $wpdb->prefix . 'cnm_study_planners';
        $wpdb->query("DROP TABLE IF EXISTS {$table_name};");
    }
}
