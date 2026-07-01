<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration V5: Add secure share_token to cnm_parent_student_mappings.
 *
 * Replaces the sequential-ID-based monitoring_code URL pattern (ISSUE-27)
 * with a cryptographically random opaque token stored per parent-student mapping.
 */
class AddV5ShareTokenMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '4.0.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';

        // 1. Add share_token column if it does not already exist
        $row = $wpdb->get_row("SHOW COLUMNS FROM {$table} LIKE 'share_token'");
        if (!$row) {
            $wpdb->query(
                "ALTER TABLE {$table} 
                 ADD COLUMN share_token varchar(64) DEFAULT NULL AFTER relationship_type;"
            );
            $wpdb->query(
                "ALTER TABLE {$table} 
                 ADD UNIQUE KEY uq_share_token (share_token);"
            );
        }

        // 2. Backfill existing rows that have no token yet
        $rows = $wpdb->get_results("SELECT mapping_id FROM {$table} WHERE share_token IS NULL");
        foreach ($rows as $r) {
            // 48-character hex string, cryptographically random (192-bit entropy)
            $token = bin2hex(random_bytes(24));
            $wpdb->update(
                $table,
                ['share_token' => $token],
                ['mapping_id'  => (int) $r->mapping_id],
                ['%s'],
                ['%d']
            );
        }
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $wpdb->query("ALTER TABLE {$table} DROP INDEX IF EXISTS uq_share_token;");
        $wpdb->query("ALTER TABLE {$table} DROP COLUMN IF EXISTS share_token;");
    }
}
