<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding dynamic rank scoring, confidence, and explanations to cnm_rank_states and history.
 */
class AddPredictedRankFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.6.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_ranks = $wpdb->prefix . 'cnm_rank_states';
        $table_history = $wpdb->prefix . 'cnm_rank_history';
        
        $columnsRanks = [
            'strongest_driver' => "varchar(255) DEFAULT '' NOT NULL",
            'biggest_rank_risk' => "varchar(255) DEFAULT '' NOT NULL",
            'prediction_explanation' => 'text DEFAULT NULL',
            'rank_score' => 'int DEFAULT 0 NOT NULL',
            'prediction_confidence' => "varchar(50) DEFAULT 'Low' NOT NULL"
        ];
        foreach ($columnsRanks as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_ranks} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_ranks} ADD COLUMN {$col} {$def};");
            }
        }

        $rowHist = $wpdb->get_row("SHOW COLUMNS FROM {$table_history} LIKE 'prediction_confidence'");
        if (!$rowHist) {
            $wpdb->query("ALTER TABLE {$table_history} ADD COLUMN prediction_confidence varchar(50) DEFAULT 'Low' NOT NULL;");
        }
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_ranks = $wpdb->prefix . 'cnm_rank_states';
        $table_history = $wpdb->prefix . 'cnm_rank_history';
        
        $wpdb->query("ALTER TABLE {$table_ranks} 
            DROP COLUMN IF EXISTS strongest_driver,
            DROP COLUMN IF EXISTS biggest_rank_risk,
            DROP COLUMN IF EXISTS prediction_explanation,
            DROP COLUMN IF EXISTS rank_score,
            DROP COLUMN IF EXISTS prediction_confidence;");

        $wpdb->query("ALTER TABLE {$table_history} 
            DROP COLUMN IF EXISTS prediction_confidence;");
    }
}
