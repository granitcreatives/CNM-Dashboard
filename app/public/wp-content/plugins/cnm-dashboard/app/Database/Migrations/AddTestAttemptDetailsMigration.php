<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration appending attempt details to test records and scoreboards.
 */
class AddTestAttemptDetailsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.1.0';
    }

    /**
     * Run the schema updates.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. Updated cnm_test_records (adds test_type, exam_type, subject_id, topic_id, total_questions)
        $table_records = $wpdb->prefix . 'cnm_test_records';
        $sql_records = "CREATE TABLE {$table_records} (
            test_id int(11) NOT NULL AUTO_INCREMENT,
            test_name varchar(255) NOT NULL,
            test_type varchar(50) NOT NULL,
            exam_type varchar(50) NOT NULL,
            subject_id int(11) NOT NULL,
            topic_id int(11) NOT NULL,
            sub_topic_id int(11) NOT NULL,
            total_questions int(11) NOT NULL,
            total_score int(11) NOT NULL,
            PRIMARY KEY  (test_id)
        ) {$charset_collate};";

        // 2. Updated cnm_test_scores (adds counts, obtained score, duration, date)
        $table_scores = $wpdb->prefix . 'cnm_test_scores';
        $sql_scores = "CREATE TABLE {$table_scores} (
            score_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            test_id int(11) NOT NULL,
            correct_count int(11) NOT NULL,
            incorrect_count int(11) NOT NULL,
            unattempted_count int(11) NOT NULL,
            score_obtained decimal(5,2) NOT NULL,
            score_percentage decimal(5,2) NOT NULL,
            time_taken_seconds int(11) NOT NULL,
            attempt_date date NOT NULL,
            incorrect_sub_topics text DEFAULT NULL,
            submitted_at datetime NOT NULL,
            PRIMARY KEY  (score_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_records);
        dbDelta($sql_scores);
    }

    /**
     * Rollback the schema updates.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        // Restores to v1.0.0 structure by dropping tables and recreating original schemas or running drop columns
        $table_records = $wpdb->prefix . 'cnm_test_records';
        $table_scores = $wpdb->prefix . 'cnm_test_scores';

        // Direct ALTER DROP commands are safer for rollback without purging existing v1.0.0 rows
        $wpdb->query("ALTER TABLE {$table_records} 
            DROP COLUMN IF EXISTS test_type,
            DROP COLUMN IF EXISTS exam_type,
            DROP COLUMN IF EXISTS subject_id,
            DROP COLUMN IF EXISTS topic_id,
            DROP COLUMN IF EXISTS total_questions;");

        $wpdb->query("ALTER TABLE {$table_scores} 
            DROP COLUMN IF EXISTS correct_count,
            DROP COLUMN IF EXISTS incorrect_count,
            DROP COLUMN IF EXISTS unattempted_count,
            DROP COLUMN IF EXISTS score_obtained,
            DROP COLUMN IF EXISTS time_taken_seconds,
            DROP COLUMN IF EXISTS attempt_date;");
    }
}
