<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding dynamic rank scoring, confidence, and explanations to cnm_rank_states and history.
 */
class AddPredictedRankFieldsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_rank_states' => [
            'strongest_driver',
            'biggest_rank_risk',
            'prediction_explanation',
            'rank_score',
            'prediction_confidence'
        ],
        'cnm_rank_history' => [
            'prediction_confidence'
        ]
    ];

    public function getVersion(): string {
        return '1.6.0';
    }

    public function up(): void {
        $columnsRanks = [
            'strongest_driver'       => "varchar(255) DEFAULT '' NOT NULL",
            'biggest_rank_risk'      => "varchar(255) DEFAULT '' NOT NULL",
            'prediction_explanation' => 'text DEFAULT NULL',
            'rank_score'             => 'int DEFAULT 0 NOT NULL',
            'prediction_confidence'  => "varchar(50) DEFAULT 'Low' NOT NULL"
        ];
        foreach ($columnsRanks as $col => $def) {
            $this->addColumnIfNotExists('cnm_rank_states', $col, $def);
        }

        $this->addColumnIfNotExists('cnm_rank_history', 'prediction_confidence', "varchar(50) DEFAULT 'Low' NOT NULL");
    }

    public function down(): void {
        $columnsRanks = ['strongest_driver', 'biggest_rank_risk', 'prediction_explanation', 'rank_score', 'prediction_confidence'];
        foreach ($columnsRanks as $col) {
            $this->dropColumnIfExists('cnm_rank_states', $col);
        }

        $this->dropColumnIfExists('cnm_rank_history', 'prediction_confidence');
    }
}
