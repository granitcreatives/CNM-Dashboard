<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding REWIRE Sprint 3.1 Operator Profile columns
 * to the dashboard snapshot table.
 */
class AddSprint3DashboardSnapshotColumnsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_dashboard_snapshot' => [
            'operator_identity',
            'primary_strength',
            'primary_limitation',
            'behaviour_summary',
            'current_behaviour_focus',
            'identity_confidence',
            'profile_last_updated',
            'profile_version'
        ]
    ];

    public function getVersion(): string {
        return '6.9.0';
    }

    public function up(): void {
        $columns = [
            'operator_identity'       => "VARCHAR(100) DEFAULT NULL",
            'primary_strength'        => "TEXT DEFAULT NULL",
            'primary_limitation'      => "TEXT DEFAULT NULL",
            'behaviour_summary'       => "TEXT DEFAULT NULL",
            'current_behaviour_focus' => "TEXT DEFAULT NULL",
            'identity_confidence'     => "INT DEFAULT 100 NOT NULL",
            'profile_last_updated'    => "DATETIME DEFAULT NULL",
            'profile_version'         => "INT DEFAULT 1 NOT NULL"
        ];

        foreach ($columns as $name => $definition) {
            $this->addColumnIfNotExists('cnm_dashboard_snapshot', $name, $definition);
        }
    }

    public function down(): void {
        $columns = [
            'operator_identity',
            'primary_strength',
            'primary_limitation',
            'behaviour_summary',
            'current_behaviour_focus',
            'identity_confidence',
            'profile_last_updated',
            'profile_version'
        ];

        foreach ($columns as $name) {
            $this->dropColumnIfExists('cnm_dashboard_snapshot', $name);
        }
    }
}
