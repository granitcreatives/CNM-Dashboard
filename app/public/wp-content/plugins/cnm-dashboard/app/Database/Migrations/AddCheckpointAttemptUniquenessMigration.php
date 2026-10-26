<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.2.0:
 * Enforces database-level attempt uniqueness on wp_cnm_checkpoint_attempts:
 * UNIQUE KEY uq_student_checkpoint_attempt (checkpoint_id, student_id, attempt_number)
 *
 * Explicitly detects existing duplicate attempt groups prior to index application
 * and fails closed without silently deleting any student records.
 */
class AddCheckpointAttemptUniquenessMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '8.2.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_checkpoint_attempts',
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_checkpoint_attempts' => [
            'uq_student_checkpoint_attempt',
        ],
    ];

    /**
     * Required index definitions postcondition.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_checkpoint_attempts' => [
            'uq_student_checkpoint_attempt' => [
                'unique'  => true,
                'columns' => ['checkpoint_id', 'student_id', 'attempt_number'],
            ],
        ],
    ];

    /**
     * Execute forward migration.
     *
     * @throws MigrationSqlException
     */
    public function up(): void {
        $table = $this->prefix('cnm_checkpoint_attempts');

        // 1. Explicitly detect existing duplicates prior to index creation
        // Must fail closed; DO NOT silently delete student records
        $duplicateQuery = "SELECT checkpoint_id, student_id, attempt_number, COUNT(*) as cnt, GROUP_CONCAT(id ORDER BY id ASC) as attempt_ids
                           FROM `{$table}`
                           GROUP BY checkpoint_id, student_id, attempt_number
                           HAVING cnt > 1";
        
        $duplicates = $this->wpdb->get_results($duplicateQuery, ARRAY_A);
        if (!empty($duplicates)) {
            $duplicateDetails = [];
            foreach ($duplicates as $dup) {
                $duplicateDetails[] = "Checkpoint #{$dup['checkpoint_id']}, Student #{$dup['student_id']}, Attempt #{$dup['attempt_number']} ({$dup['cnt']} records: IDs {$dup['attempt_ids']})";
            }
            $errMsg = "Cannot apply unique index 'uq_student_checkpoint_attempt' on `{$table}`: Found " . count($duplicates) . " duplicate attempt group(s):\n"
                    . implode("\n", $duplicateDetails) . "\n"
                    . "Duplicates must be audited and resolved explicitly. Silent deletion of student records is strictly prohibited.";
            throw new MigrationSqlException($errMsg, $duplicateQuery);
        }

        // 2. Add unique key if not already present
        $this->addIndexIfNotExists(
            'cnm_checkpoint_attempts',
            'uq_student_checkpoint_attempt',
            'UNIQUE',
            '(`checkpoint_id`, `student_id`, `attempt_number`)'
        );
    }

    /**
     * Rollback migration.
     */
    public function down(): void {
        $this->dropIndexIfExists('cnm_checkpoint_attempts', 'uq_student_checkpoint_attempt');
    }
}
