<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.17.0:
 * Enforces composite action uniqueness on wp_cnm_lesson_bookmarks:
 * UNIQUE KEY uq_student_bookmark_action (student_id, action_id)
 *
 * Explicitly detects existing duplicate action groups prior to index application
 * and fails closed without silently deleting any student bookmark records.
 * Replaces the legacy non-unique idx_action_id index.
 */
class AddLessonBookmarkActionUniqueIndexMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '8.17.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_lesson_bookmarks',
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_lesson_bookmarks' => [
            'uq_student_bookmark_action',
        ],
    ];

    /**
     * Required index definitions postcondition.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_lesson_bookmarks' => [
            'uq_student_bookmark_action' => [
                'unique'  => true,
                'columns' => ['student_id', 'action_id'],
            ],
        ],
    ];

    /**
     * Execute forward migration.
     *
     * @throws MigrationSqlException
     */
    public function up(): void {
        $table = $this->prefix('cnm_lesson_bookmarks');

        // 1. Explicitly detect existing duplicate action IDs per student prior to index creation
        // Must fail closed; DO NOT silently delete student bookmark records
        $duplicateQuery = "SELECT student_id, action_id, COUNT(*) as cnt, GROUP_CONCAT(id ORDER BY id ASC) as bookmark_ids
                           FROM `{$table}`
                           WHERE action_id IS NOT NULL AND action_id != ''
                           GROUP BY student_id, action_id
                           HAVING cnt > 1";

        $duplicates = $this->wpdb->get_results($duplicateQuery, ARRAY_A);
        if (!empty($duplicates)) {
            $duplicateDetails = [];
            foreach ($duplicates as $dup) {
                $duplicateDetails[] = "Student #{$dup['student_id']}, Action ID '{$dup['action_id']}' ({$dup['cnt']} records: IDs {$dup['bookmark_ids']})";
            }
            $errMsg = "Cannot apply unique index 'uq_student_bookmark_action' on `{$table}`: Found " . count($duplicates) . " duplicate action group(s):\n"
                    . implode("\n", $duplicateDetails) . "\n"
                    . "Conflicting data must be audited and resolved explicitly. Silent deletion of student records is strictly prohibited.";
            throw new MigrationSqlException($errMsg, $duplicateQuery);
        }

        // 2. Drop obsolete non-unique index if present
        $this->dropIndexIfExists('cnm_lesson_bookmarks', 'idx_action_id');

        // 3. Add unique key on (student_id, action_id) if not already present
        $this->addIndexIfNotExists(
            'cnm_lesson_bookmarks',
            'uq_student_bookmark_action',
            'UNIQUE',
            '(`student_id`, `action_id`)'
        );
    }

    /**
     * Rollback migration.
     */
    public function down(): void {
        $this->dropIndexIfExists('cnm_lesson_bookmarks', 'uq_student_bookmark_action');
        $this->addIndexIfNotExists('cnm_lesson_bookmarks', 'idx_action_id', 'INDEX', '(`action_id`)');
    }
}
