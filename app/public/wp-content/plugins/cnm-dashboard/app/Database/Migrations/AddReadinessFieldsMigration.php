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
        
        $columns = [
            'test_score_component' => 'int DEFAULT 0 NOT NULL',
            'mission_component' => 'int DEFAULT 0 NOT NULL',
            'weakness_component' => 'int DEFAULT 0 NOT NULL',
            'focus_component' => 'int DEFAULT 0 NOT NULL',
            'consistency_component' => 'int DEFAULT 0 NOT NULL',
            'stress_level' => "varchar(50) DEFAULT 'Unknown' NOT NULL"
        ];
        foreach ($columns as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_readiness} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_readiness} ADD COLUMN {$col} {$def};");
            }
        }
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
