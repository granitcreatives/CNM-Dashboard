<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration V7: Phase 6B Study Session Notes and Hierarchy Extension
 */
class AddPhase6BStudySessionNotesMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_focus_sessions' => [
            'subject_id',
            'topic_id',
            'notes'
        ]
    ];

    public function getVersion(): string {
        return '5.1.0';
    }

    public function up(): void {
        $columns_to_add = [
            'subject_id' => "INT(11) DEFAULT 0 NOT NULL",
            'topic_id'   => "INT(11) DEFAULT 0 NOT NULL",
            'notes'      => "TEXT DEFAULT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $this->addColumnIfNotExists('cnm_focus_sessions', $colName, $colDef);
        }
    }

    public function down(): void {
        $columns_to_remove = ['subject_id', 'topic_id', 'notes'];
        foreach ($columns_to_remove as $colName) {
            $this->dropColumnIfExists('cnm_focus_sessions', $colName);
        }
    }
}
