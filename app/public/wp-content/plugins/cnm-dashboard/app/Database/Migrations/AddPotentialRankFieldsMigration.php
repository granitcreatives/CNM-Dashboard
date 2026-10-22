<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding potential rank fields and establishing cnm_potential_rank_history table.
 */
class AddPotentialRankFieldsMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_potential_rank_history'
    ];

    protected array $requiredColumns = [
        'cnm_rank_states' => [
            'potential_rank_score',
            'biggest_unlock_factor',
            'potential_explanation'
        ]
    ];

    public function getVersion(): string {
        return '1.7.0';
    }

    public function up(): void {
        global $wpdb;

        $columns = [
            'potential_rank_score'  => 'int DEFAULT 0 NOT NULL',
            'biggest_unlock_factor' => "varchar(255) DEFAULT '' NOT NULL",
            'potential_explanation' => 'text DEFAULT NULL'
        ];
        foreach ($columns as $col => $def) {
            $this->addColumnIfNotExists('cnm_rank_states', $col, $def);
        }

        // Create cnm_potential_rank_history table
        $charset_collate = $wpdb->get_charset_collate();
        $table_potential_history = $wpdb->prefix . 'cnm_potential_rank_history';
        $sql = "CREATE TABLE IF NOT EXISTS {$table_potential_history} (
            history_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            potential_rank varchar(50) NOT NULL,
            potential_tier varchar(50) NOT NULL,
            potential_score int NOT NULL,
            biggest_unlock_factor varchar(255) NOT NULL,
            logged_at datetime NOT NULL,
            PRIMARY KEY  (history_id),
            KEY student_id (student_id),
            KEY logged_at (logged_at)
        ) {$charset_collate};";

        $this->executeDelta($sql);
    }

    public function down(): void {
        $columns = ['potential_rank_score', 'biggest_unlock_factor', 'potential_explanation'];
        foreach ($columns as $col) {
            $this->dropColumnIfExists('cnm_rank_states', $col);
        }

        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_potential_rank_history')};");
    }
}
