<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding REWIRE Sprint 2 dashboard snapshot columns
 * for tracking power zone focus recommendations and recovery reset metrics.
 */
class AddSprint2DashboardSnapshotColumnsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_dashboard_snapshot' => [
            'active_study_recommendation',
            'todays_priority',
            'recovery_status',
            'emergency_recovery_score'
        ]
    ];

    public function getVersion(): string {
        return '6.8.0';
    }

    public function up(): void {
        $columns = [
            'active_study_recommendation' => "TEXT DEFAULT NULL",
            'todays_priority'             => "VARCHAR(255) DEFAULT NULL",
            'recovery_status'             => "VARCHAR(100) DEFAULT 'Normal' NOT NULL",
            'emergency_recovery_score'    => "INT DEFAULT 100 NOT NULL"
        ];

        foreach ($columns as $name => $definition) {
            $this->addColumnIfNotExists('cnm_dashboard_snapshot', $name, $definition);
        }
    }

    public function down(): void {
        $columns = [
            'active_study_recommendation',
            'todays_priority',
            'recovery_status',
            'emergency_recovery_score'
        ];

        foreach ($columns as $name) {
            $this->dropColumnIfExists('cnm_dashboard_snapshot', $name);
        }
    }
}
