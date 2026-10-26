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
        $sqlFeedback = "CREATE TABLE {$feedbackTable} (
            feedback_id bigint(20) unsigned NOT NULL auto_increment,
            student_id bigint(20) unsigned NOT NULL,
            feedback_type varchar(32) NOT NULL DEFAULT 'suggestion',
            page_context varchar(128) NOT NULL DEFAULT 'dashboard',
            comment text NOT NULL,
            user_agent varchar(255) DEFAULT NULL,
            app_version varchar(32) NOT NULL DEFAULT '2.0.0-beta',
            created_at datetime NOT NULL,
            PRIMARY KEY  (feedback_id),
            KEY idx_student (student_id),
            KEY idx_type (feedback_type)
        ) {$charsetCollate};";

        // 2. Beta System Diagnostics & Error Log Table
        $errorTable = $this->prefix('cnm_error_logs');
        $sqlErrors = "CREATE TABLE {$errorTable} (
            error_id bigint(20) unsigned NOT NULL auto_increment,
            student_id bigint(20) unsigned NOT NULL DEFAULT 0,
            error_type varchar(64) NOT NULL DEFAULT 'PHP_EXCEPTION',
            message text NOT NULL,
            stack_trace text DEFAULT NULL,
            page_url varchar(255) DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (error_id),
            KEY idx_student (student_id),
            KEY idx_error_type (error_type)
        ) {$charsetCollate};";

        $this->executeDelta($sqlFeedback, $sqlErrors);
    }

    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_beta_feedback')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_error_logs')};");
    }
}
