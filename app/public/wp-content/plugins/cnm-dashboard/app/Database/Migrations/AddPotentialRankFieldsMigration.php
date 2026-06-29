<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding potential rank fields and establishing cnm_potential_rank_history table.
 */
class AddPotentialRankFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.7.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_ranks = $wpdb->prefix . 'cnm_rank_states';
        $table_potential_history = $wpdb->prefix . 'cnm_potential_rank_history';

        $columns = [
            'potential_rank_score' => 'int DEFAULT 0 NOT NULL',
            'biggest_unlock_factor' => "varchar(255) DEFAULT '' NOT NULL",
            'potential_explanation' => 'text DEFAULT NULL'
        ];
        foreach ($columns as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_ranks} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_ranks} ADD COLUMN {$col} {$def};");
            }
        }

        // 2. Create cnm_potential_rank_history table
        $charset_collate = $wpdb->get_charset_collate();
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

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_ranks = $wpdb->prefix . 'cnm_rank_states';
        $table_potential_history = $wpdb->prefix . 'cnm_potential_rank_history';

        $wpdb->query("ALTER TABLE {$table_ranks} 
            DROP COLUMN IF EXISTS potential_rank_score,
            DROP COLUMN IF EXISTS biggest_unlock_factor,
            DROP COLUMN IF EXISTS potential_explanation;");

        $wpdb->query("DROP TABLE IF EXISTS {$table_potential_history};");
    }
}
