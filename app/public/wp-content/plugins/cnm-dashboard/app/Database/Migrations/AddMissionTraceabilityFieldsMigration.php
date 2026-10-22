<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding mission_source, source_reference_type, source_reference_id, and mission_set_number to daily missions tables.
 */
class AddMissionTraceabilityFieldsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_daily_missions' => [
            'mission_source',
            'source_reference_type',
            'source_reference_id',
            'mission_set_number'
        ],
        'cnm_daily_missions_history' => [
            'mission_source',
            'source_reference_type',
            'source_reference_id',
            'mission_set_number'
        ]
    ];

    public function getVersion(): string {
        return '5.6.0';
    }

    public function up(): void {
        $columns = [
            'mission_source'        => 'varchar(100) DEFAULT NULL',
            'source_reference_type' => 'varchar(100) DEFAULT NULL',
            'source_reference_id'   => 'varchar(100) DEFAULT NULL',
            'mission_set_number'    => 'tinyint(4) DEFAULT 1 NOT NULL'
        ];

        // Alter active daily missions table
        foreach ($columns as $col => $def) {
            $this->addColumnIfNotExists('cnm_daily_missions', $col, $def);
        }

        // Alter historical daily missions archive table
        foreach ($columns as $col => $def) {
            $this->addColumnIfNotExists('cnm_daily_missions_history', $col, $def);
        }
    }

    public function down(): void {
        $cols = ['mission_source', 'source_reference_type', 'source_reference_id', 'mission_set_number'];
        foreach ($cols as $col) {
            $this->dropColumnIfExists('cnm_daily_missions', $col);
            $this->dropColumnIfExists('cnm_daily_missions_history', $col);
        }
    }
}
