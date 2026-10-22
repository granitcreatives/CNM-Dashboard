<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding REWIRE Sprint 1 dashboard snapshot intelligence columns
 * for tracking student intent, bugs, behavior stability, and recovery pathways.
 */
class AddSprint1DashboardSnapshotColumnsMigration extends AbstractMigration {
    public function getVersion(): string {
        return '6.7.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_dashboard_snapshot' => [
            'todays_intent',
            'current_mission',
            'current_challenge',
            'latest_bug',
            'risk_level',
            'behaviour_trend',
            'suggested_recovery',
            'behaviour_stability',
        ],
    ];

    public function up(): void {
        $table = 'cnm_dashboard_snapshot';

        $columns = [
            'todays_intent' => "TEXT DEFAULT NULL",
            'current_mission' => "TEXT DEFAULT NULL",
            'current_challenge' => "TEXT DEFAULT NULL",
            'latest_bug' => "TEXT DEFAULT NULL",
            'risk_level' => "VARCHAR(50) DEFAULT 'Low' NOT NULL",
            'behaviour_trend' => "TEXT DEFAULT NULL",
            'suggested_recovery' => "TEXT DEFAULT NULL",
            'behaviour_stability' => "INT DEFAULT 100 NOT NULL",
        ];

        foreach ($columns as $name => $definition) {
            $this->addColumnIfNotExists($table, $name, $definition);
        }
    }

    public function down(): void {
        $table = 'cnm_dashboard_snapshot';

        $columns = [
            'todays_intent',
            'current_mission',
            'current_challenge',
            'latest_bug',
            'risk_level',
            'behaviour_trend',
            'suggested_recovery',
            'behaviour_stability',
        ];

        foreach ($columns as $name) {
            $this->dropColumnIfExists($table, $name);
        }
    }
}
