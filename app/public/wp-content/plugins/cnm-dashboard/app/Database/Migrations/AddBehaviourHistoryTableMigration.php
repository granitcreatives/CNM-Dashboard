<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating cnm_behaviour_history table to store
 * historical weekly behavioral logs.
 */
class AddBehaviourHistoryTableMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_behaviour_history'
    ];

    public function getVersion(): string {
        return '7.0.0';
    }

    public function up(): void {
        global $wpdb;
        $table = $this->prefix('cnm_behaviour_history');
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

        $this->executeDelta($sql);
    }

    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_behaviour_history')};");
    }
}
