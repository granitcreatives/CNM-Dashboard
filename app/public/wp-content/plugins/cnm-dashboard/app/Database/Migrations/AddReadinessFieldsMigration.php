<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding component breakdowns and stress level columns to cnm_readiness_states.
 */
class AddReadinessFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.5.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_readiness = $wpdb->prefix . 'cnm_readiness_states';
        
        $wpdb->query("ALTER TABLE {$table_readiness} 
            ADD COLUMN IF NOT EXISTS test_score_component int DEFAULT 0 NOT NULL,
            ADD COLUMN IF NOT EXISTS mission_component int DEFAULT 0 NOT NULL,
            ADD COLUMN IF NOT EXISTS weakness_component int DEFAULT 0 NOT NULL,
            ADD COLUMN IF NOT EXISTS focus_component int DEFAULT 0 NOT NULL,
            ADD COLUMN IF NOT EXISTS consistency_component int DEFAULT 0 NOT NULL,
            ADD COLUMN IF NOT EXISTS stress_level varchar(50) DEFAULT 'Unknown' NOT NULL;");
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_readiness = $wpdb->prefix . 'cnm_readiness_states';
        
        $wpdb->query("ALTER TABLE {$table_readiness} 
            DROP COLUMN IF EXISTS test_score_component,
            DROP COLUMN IF EXISTS mission_component,
            DROP COLUMN IF EXISTS weakness_component,
            DROP COLUMN IF EXISTS focus_component,
            DROP COLUMN IF EXISTS consistency_component,
            DROP COLUMN IF EXISTS stress_level;");
    }
}
