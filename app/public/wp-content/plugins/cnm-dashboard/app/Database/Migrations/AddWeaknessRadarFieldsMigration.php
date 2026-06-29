<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding accuracy, severity, confidence, and date fields to cnm_weakness_nodes.
 */
class AddWeaknessRadarFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.3.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_nodes = $wpdb->prefix . 'cnm_weakness_nodes';
        
        $columns = [
            'accuracy' => 'decimal(5,2) DEFAULT 0.00 NOT NULL',
            'severity' => "varchar(50) DEFAULT 'Medium' NOT NULL",
            'confidence_score' => 'decimal(5,2) DEFAULT 0.00 NOT NULL',
            'last_seen_date' => 'date DEFAULT NULL'
        ];
        foreach ($columns as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_nodes} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_nodes} ADD COLUMN {$col} {$def};");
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
        $table_nodes = $wpdb->prefix . 'cnm_weakness_nodes';
        
        $wpdb->query("ALTER TABLE {$table_nodes} 
            DROP COLUMN IF EXISTS accuracy,
            DROP COLUMN IF EXISTS severity,
            DROP COLUMN IF EXISTS confidence_score,
            DROP COLUMN IF EXISTS last_seen_date;");
    }
}
