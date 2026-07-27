<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration SeedBiologySubject: Seed Biology subject into cnm_academic_subjects.
 */
class SeedBiologySubjectMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.9.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_academic_subjects';
        
        // Insert 'Biology' if it does not already exist
        $exists = $wpdb->get_var($wpdb->prepare("SELECT subject_id FROM {$table} WHERE subject_name = %s", 'Biology'));
        if (!$exists) {
            $wpdb->insert($table, ['subject_name' => 'Biology']);
        }
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_academic_subjects';
        $wpdb->delete($table, ['subject_name' => 'Biology']);
    }
}
