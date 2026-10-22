<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration V7: Add Phase 7 Manual Test Fields.
 * Appends subject_id, topic_id, sub_topic_id, test_scope, and test_source to cnm_test_scores.
 */
class AddPhase7ManualTestFieldsMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_test_scores' => [
            'subject_id',
            'topic_id',
            'sub_topic_id',
            'test_scope',
            'test_source'
        ]
    ];

    public function getVersion(): string {
        return '5.4.0';
    }

    public function up(): void {
        $columns_to_add = [
            'subject_id'   => "INT DEFAULT NULL",
            'topic_id'     => "INT DEFAULT NULL",
            'sub_topic_id' => "INT DEFAULT NULL",
            'test_scope'   => "VARCHAR(30) DEFAULT NULL",
            'test_source'  => "VARCHAR(50) DEFAULT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $this->addColumnIfNotExists('cnm_test_scores', $colName, $colDef);
        }
    }

    public function down(): void {
        $columns = ['subject_id', 'topic_id', 'sub_topic_id', 'test_scope', 'test_source'];
        foreach ($columns as $col) {
            $this->dropColumnIfExists('cnm_test_scores', $col);
        }
    }
}
