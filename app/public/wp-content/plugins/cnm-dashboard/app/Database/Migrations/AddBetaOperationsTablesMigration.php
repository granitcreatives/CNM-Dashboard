<?php
namespace CNM\Dashboard\Database\Migrations;

/**
 * AddBetaOperationsTablesMigration — Database migration creating table schemas for
 * Beta Operations, Feedback collection, Error logging, and Cohort management.
 */
class AddBetaOperationsTablesMigration {
    protected \wpdb $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Run the database migration.
     *
     * @return void
     */
    public function up(): void {
        $charsetCollate = $this->wpdb->get_charset_collate();

        // 1. Beta Student Feedback Table
        $feedbackTable = $this->wpdb->prefix . 'cnm_beta_feedback';
        $sqlFeedback = "CREATE TABLE IF NOT EXISTS {$feedbackTable} (
            feedback_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED NOT NULL,
            feedback_type VARCHAR(32) NOT NULL DEFAULT 'suggestion',
            page_context VARCHAR(128) NOT NULL DEFAULT 'dashboard',
            comment TEXT NOT NULL,
            user_agent VARCHAR(255) NULL,
            app_version VARCHAR(32) NOT NULL DEFAULT '2.0.0-beta',
            created_at DATETIME NOT NULL,
            KEY idx_student (student_id),
            KEY idx_type (feedback_type)
        ) {$charsetCollate};";

        // 2. Beta System Diagnostics & Error Log Table
        $errorTable = $this->wpdb->prefix . 'cnm_error_logs';
        $sqlErrors = "CREATE TABLE IF NOT EXISTS {$errorTable} (
            error_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            error_type VARCHAR(64) NOT NULL DEFAULT 'PHP_EXCEPTION',
            message TEXT NOT NULL,
            stack_trace TEXT NULL,
            page_url VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_student (student_id),
            KEY idx_error_type (error_type)
        ) {$charsetCollate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sqlFeedback);
        dbDelta($sqlErrors);
    }
}
