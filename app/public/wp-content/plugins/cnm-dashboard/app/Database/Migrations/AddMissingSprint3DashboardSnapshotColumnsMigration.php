<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Forward migration adding missing Sprint 3 Operator Profile columns
 * to the dashboard snapshot table.
 */
class AddMissingSprint3DashboardSnapshotColumnsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_dashboard_snapshot' => [
            'current_behaviour_focus',
            'identity_confidence',
            'profile_last_updated',
            'profile_version'
        ]
    ];

    public function getVersion(): string {
        return '7.1.0';
    }

    public function up(): void {
        $columns = [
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
