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
        
        $wpdb->query("ALTER TABLE {$table_ranks} 
            ADD COLUMN IF NOT EXISTS strongest_driver varchar(255) DEFAULT '' NOT NULL,
            ADD COLUMN IF NOT EXISTS biggest_rank_risk varchar(255) DEFAULT '' NOT NULL,
            ADD COLUMN IF NOT EXISTS prediction_explanation text DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS rank_score int DEFAULT 0 NOT NULL,
            ADD COLUMN IF NOT EXISTS prediction_confidence varchar(50) DEFAULT 'Low' NOT NULL;");

        $wpdb->query("ALTER TABLE {$table_history} 
            ADD COLUMN IF NOT EXISTS prediction_confidence varchar(50) DEFAULT 'Low' NOT NULL;");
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
