<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding the test_source column to cnm_test_scores.
 */
class AddTestSourceColumnMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.2.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_scores = $wpdb->prefix . 'cnm_test_scores';
        
        // Execute ALTER query to append test_source column safely
        $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_scores} LIKE 'test_source'");
        if (!$row) {
            $wpdb->query("ALTER TABLE {$table_scores} ADD COLUMN test_source varchar(50) DEFAULT 'Custom';");
        }
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_scores = $wpdb->prefix . 'cnm_test_scores';
        $wpdb->query("ALTER TABLE {$table_scores} DROP COLUMN IF EXISTS test_source;");
    }
}
