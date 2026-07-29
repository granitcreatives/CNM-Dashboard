<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration creating cnm_behaviour_history table to store
 * historical weekly behavioral logs.
 */
class AddBehaviourHistoryTableMigration implements MigrationInterface {
    public function getVersion(): string {
        return '7.0.0';
    }

    public function up(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_behaviour_history';

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT NOT NULL,
            week_number INT NOT NULL,
            year_number INT NOT NULL,
            behaviour_stability INT NOT NULL,
            identity VARCHAR(100) NOT NULL,
            focus_quality DECIMAL(5,2) NOT NULL,
            discipline_score INT NOT NULL,
            confidence INT NOT NULL,
            readiness INT NOT NULL,
            generated_at DATETIME NOT NULL,
            UNIQUE KEY student_week_year (student_id, week_number, year_number)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public function down(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_behaviour_history';
        $wpdb->query("DROP TABLE IF EXISTS {$table};");
    }
}
