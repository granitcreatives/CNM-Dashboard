<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;

/**
 * Migration SeedBiologySubject: Seed Biology subject into cnm_academic_subjects.
 */
class SeedBiologySubjectMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_academic_subjects'
    ];

    public function getVersion(): string {
        return '5.9.0';
    }

    public function up(): void {
        global $wpdb;
        $table = $this->prefix('cnm_academic_subjects');
        
        // Insert 'Biology' if it does not already exist
        $exists = $wpdb->get_var($wpdb->prepare("SELECT subject_id FROM {$table} WHERE subject_name = %s", 'Biology'));
        if (!$exists) {
            $wpdb->insert($table, ['subject_name' => 'Biology']);
            if (!empty($wpdb->last_error)) {
                throw new \RuntimeException("Failed to seed Biology subject: " . $wpdb->last_error);
            }
        }
    }

    public function down(): void {
        global $wpdb;
        $table = $this->prefix('cnm_academic_subjects');
        $wpdb->delete($table, ['subject_name' => 'Biology']);
    }

    public function assertPostconditions(): void {
        parent::assertPostconditions();

        global $wpdb;
        $table = $this->prefix('cnm_academic_subjects');
        $exists = $wpdb->get_var($wpdb->prepare("SELECT subject_id FROM {$table} WHERE subject_name = %s", 'Biology'));
        if (!$exists) {
            throw MigrationPostconditionException::forGeneralFailure(
                "Data postcondition failed: 'Biology' subject record missing in {$table}."
            );
        }
    }
}
