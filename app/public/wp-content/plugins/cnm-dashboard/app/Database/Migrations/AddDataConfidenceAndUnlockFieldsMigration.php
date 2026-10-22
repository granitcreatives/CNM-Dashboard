<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration V6: Add Data Confidence and Unlock fields.
 */
class AddDataConfidenceAndUnlockFieldsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_readiness_states' => [
            'rise_habits_component',
            'confidence_score',
            'confidence_status',
            'is_unlocked'
        ],
        'cnm_rank_states' => [
            'predicted_rank_unlocked',
            'potential_rank_unlocked'
        ]
    ];

    public function getVersion(): string {
        return '5.3.0';
    }

    public function up(): void {
        $cols = [
            'rise_habits_component' => 'INT DEFAULT 0 AFTER consistency_component',
            'confidence_score'      => 'INT DEFAULT 0 AFTER rise_habits_component',
            'confidence_status'     => "VARCHAR(32) DEFAULT 'Collecting Data' AFTER confidence_score",
            'is_unlocked'           => 'TINYINT DEFAULT 0 AFTER confidence_status',
        ];
        foreach ($cols as $col => $definition) {
            $this->addColumnIfNotExists('cnm_readiness_states', $col, $definition);
        }

        $rank_cols = [
            'predicted_rank_unlocked' => 'TINYINT DEFAULT 0 AFTER trajectory',
            'potential_rank_unlocked' => 'TINYINT DEFAULT 0 AFTER potential_tier',
        ];
        foreach ($rank_cols as $col => $definition) {
            $this->addColumnIfNotExists('cnm_rank_states', $col, $definition);
        }
    }

    public function down(): void {
        $cols = ['rise_habits_component', 'confidence_score', 'confidence_status', 'is_unlocked'];
        foreach ($cols as $col) {
            $this->dropColumnIfExists('cnm_readiness_states', $col);
        }

        $rank_cols = ['predicted_rank_unlocked', 'potential_rank_unlocked'];
        foreach ($rank_cols as $col) {
            $this->dropColumnIfExists('cnm_rank_states', $col);
        }
    }
}
