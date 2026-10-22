<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * AddBetaOperationsTablesMigration — Database migration creating table schemas for
 * Beta Operations, Feedback collection, Error logging, and Cohort management.
 */
class AddBetaOperationsTablesMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_beta_feedback',
        'cnm_error_logs'
    ];

    public function getVersion(): string {
        return '2.1.0-beta';
    }

    public function up(): void {
        global $wpdb;
        $charsetCollate = $wpdb->get_charset_collate();

        // 1. Beta Student Feedback Table
        $feedbackTable = $this->prefix('cnm_beta_feedback');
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
        $errorTable = $this->prefix('cnm_error_logs');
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

        $this->executeDelta($sqlFeedback);
        $this->executeDelta($sqlErrors);
    }

    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_beta_feedback')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_error_logs')};");
    }
}
