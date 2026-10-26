<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.10.0:
 * Introduces the Staff Action Queue table (cnm_staff_tasks) for tracking operational
 * tasks during student onboarding, mentor handoff, diagnostic review, and mission onboarding.
 */
class AddStaffActionQueueMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.10.0';
    }

    protected array $requiredTables = [
        'cnm_staff_tasks',
    ];

    protected array $requiredColumns = [
        'cnm_staff_tasks' => [
            'id',
            'student_id',
            'task_type',
            'owner_id',
            'due_date',
            'status',
            'evidence_json',
            'completed_by',
            'completed_at',
            'notes',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_staff_tasks' => [
            'PRIMARY',
            'idx_student_status',
            'idx_task_type',
            'idx_owner_status',
            'idx_due_date',
            'idx_student_task_unique',
        ],
    ];

    public function up(): void {
        global $wpdb;
        $charsetCollate = $wpdb->get_charset_collate();
        $tableName = $this->prefix('cnm_staff_tasks');

        $sql = "CREATE TABLE IF NOT EXISTS {$tableName} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            task_type varchar(50) NOT NULL,
            owner_id bigint(20) unsigned DEFAULT NULL,
            due_date datetime DEFAULT NULL,
            status varchar(30) NOT NULL DEFAULT 'pending',
            evidence_json longtext DEFAULT NULL,
            completed_by bigint(20) unsigned DEFAULT NULL,
            completed_at datetime DEFAULT NULL,
            notes text DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_student_status (student_id, status),
            KEY idx_task_type (task_type),
            KEY idx_owner_status (owner_id, status),
            KEY idx_due_date (due_date),
            UNIQUE KEY idx_student_task_unique (student_id, task_type)
        ) {$charsetCollate};";

        $res = $this->executeSql($sql);
        if ($res === false) {
            throw new MigrationSqlException("Failed to create `{$tableName}`: " . $this->wpdb->last_error);
        }
    }

    public function down(): void {
        global $wpdb;
        $tableName = $this->prefix('cnm_staff_tasks');
        $wpdb->query("DROP TABLE IF EXISTS {$tableName}");
    }
}
