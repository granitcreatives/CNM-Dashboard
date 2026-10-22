<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding description and status columns to cnm_daily_missions.
 */
class AddMissionFieldsMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.4.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_daily_missions' => [
            'description',
            'mission_status',
        ],
    ];

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        $table = 'cnm_daily_missions';
        $columns = [
            'description' => 'text DEFAULT NULL',
            'mission_status' => "varchar(50) DEFAULT 'Pending' NOT NULL",
        ];

        foreach ($columns as $col => $def) {
            $this->addColumnIfNotExists($table, $col, $def);
        }
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        $table = 'cnm_daily_missions';
        $this->dropColumnIfExists($table, 'description');
        $this->dropColumnIfExists($table, 'mission_status');
    }
}
