<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration V8: Add Phase 8 Refocus Timer fields (planned_duration_seconds, self_rating)
 */
class AddPhase8RefocusTimerFieldsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_focus_sessions' => [
            'planned_duration_seconds',
            'self_rating'
        ]
    ];

    public function getVersion(): string {
        return '5.5.0';
    }

    public function up(): void {
        $columns_to_add = [
            'planned_duration_seconds' => "INT(11) DEFAULT 0 NOT NULL",
            'self_rating'              => "INT(11) DEFAULT 5 NOT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $this->addColumnIfNotExists('cnm_focus_sessions', $colName, $colDef);
        }
    }

    public function down(): void {
        $columns_to_remove = ['planned_duration_seconds', 'self_rating'];
        foreach ($columns_to_remove as $colName) {
            $this->dropColumnIfExists('cnm_focus_sessions', $colName);
        }
    }
}
