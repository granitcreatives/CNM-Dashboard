<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration V7: Phase 6B Study Session Notes and Hierarchy Extension
 */
class AddPhase6BStudySessionNotesMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.1.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';

        $columns_to_add = [
            'subject_id' => "INT(11) DEFAULT 0 NOT NULL",
            'topic_id'   => "INT(11) DEFAULT 0 NOT NULL",
            'notes'      => "TEXT DEFAULT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_focus} LIKE '{$colName}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_focus} ADD COLUMN {$colName} {$colDef};");
            }
        }
    }

    /**
     * Reverse migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';

        $columns_to_remove = ['subject_id', 'topic_id', 'notes'];

        foreach ($columns_to_remove as $colName) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_focus} LIKE '{$colName}'");
            if ($row) {
                $wpdb->query("ALTER TABLE {$table_focus} DROP COLUMN {$colName};");
            }
        }
    }
}
