<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration appending attempt details to test records and scoreboards.
 */
class AddTestAttemptDetailsMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.1.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_test_records' => [
            'test_type',
            'exam_type',
            'subject_id',
            'topic_id',
            'total_questions',
        ],
        'cnm_test_scores' => [
            'correct_count',
            'incorrect_count',
            'unattempted_count',
            'score_obtained',
            'score_percentage',
            'time_taken_seconds',
            'attempt_date',
        ],
    ];

    /**
     * Run the schema updates.
     *
     * @return void
     */
    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        // 1. Updated cnm_test_records (adds test_type, exam_type, subject_id, topic_id, total_questions)
        $table_records = $this->wpdb->prefix . 'cnm_test_records';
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
        $table_scores = $this->wpdb->prefix . 'cnm_test_scores';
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

        $this->executeDelta($sql_records, $sql_scores);
    }

    /**
     * Rollback the schema updates.
     *
     * @return void
     */
    public function down(): void {
        $table_records = $this->wpdb->prefix . 'cnm_test_records';
        $table_scores = $this->wpdb->prefix . 'cnm_test_scores';

        $this->executeSql("ALTER TABLE `{$table_records}` 
            DROP COLUMN IF EXISTS `test_type`,
            DROP COLUMN IF EXISTS `exam_type`,
            DROP COLUMN IF EXISTS `subject_id`,
            DROP COLUMN IF EXISTS `topic_id`,
            DROP COLUMN IF EXISTS `total_questions`;");

        $this->executeSql("ALTER TABLE `{$table_scores}` 
            DROP COLUMN IF EXISTS `correct_count`,
            DROP COLUMN IF EXISTS `incorrect_count`,
            DROP COLUMN IF EXISTS `unattempted_count`,
            DROP COLUMN IF EXISTS `score_obtained`,
            DROP COLUMN IF EXISTS `time_taken_seconds`,
            DROP COLUMN IF EXISTS `attempt_date`;");
    }
}
