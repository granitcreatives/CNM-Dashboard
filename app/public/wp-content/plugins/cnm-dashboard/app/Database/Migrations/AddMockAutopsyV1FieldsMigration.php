<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.22.0 (additive & repeat-safe):
 * Extends existing `wp_cnm_mock_autopsies` and `wp_cnm_mock_autopsy_items` tables
 * to support REFOCUS Mock Autopsy v1 across authoritative question-level REINFORCE
 * checkpoint attempts (`checkpoint_attempt_id`) and aggregate/manual `wp_cnm_test_scores`
 * (`score_id`), without creating a second test-results or analysis store.
 *
 * Preserves all historical `score_id` rows and indexes untouched.
 */
class AddMockAutopsyV1FieldsMigration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.22.0';
    }

    protected array $requiredTables = [
        'cnm_mock_autopsies',
        'cnm_mock_autopsy_items',
    ];

    protected array $requiredColumns = [
        'cnm_mock_autopsies' => [
            'id',
            'autopsy_uid',
            'student_id',
            'score_id',
            'source_type',
            'checkpoint_attempt_id',
            'status',
            'current_step',
            'notes',
            'selected_corrections_json',
            'action_ledger_json',
            'reviewed_at',
            'version',
            'is_test_fixture',
        ],
        'cnm_mock_autopsy_items' => [
            'id',
            'entry_uid',
            'autopsy_uid',
            'student_id',
            'score_id',
            'checkpoint_attempt_id',
            'question_id',
            'question_ref',
            'subject',
            'chapter_link',
            'outcome',
            'primary_cause',
            'contributing_causes',
            'what_happened',
            'corrective_action',
            'corrective_action_type',
            'is_flagged_for_review',
            'is_classification_confirmed',
            'suggested_cause',
            'proposed_correction_json',
            'action_task_published',
            'planner_task_id',
            'review_item_uid',
            'reassessment_id',
            'is_test_fixture',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_mock_autopsies' => [
            'uq_student_chk_attempt',
        ],
        'cnm_mock_autopsy_items' => [
            'uq_autopsy_question_id',
            'idx_student_chk_attempt',
        ],
    ];

    public function up(): void
    {
        if (!$this->schemaInspector->tableExists('cnm_mock_autopsies')
            || !$this->schemaInspector->tableExists('cnm_mock_autopsy_items')) {
            return;
        }

        $tableAutopsies = $this->prefix('cnm_mock_autopsies');
        $tableItems     = $this->prefix('cnm_mock_autopsy_items');

        // 1. Allow NULL score_id on wp_cnm_mock_autopsies & wp_cnm_mock_autopsy_items
        // so question-level REINFORCE checkpoint attempts (`score_id = NULL`, `checkpoint_attempt_id > 0`)
        // coexist safely with historical `score_id > 0` rows under `uq_student_score`.
        $autopsyScoreCol = $this->wpdb->get_row("SHOW COLUMNS FROM {$tableAutopsies} LIKE 'score_id'");
        if ($autopsyScoreCol && strtoupper((string) ($autopsyScoreCol->Null ?? '')) !== 'YES') {
            $this->executeSql("ALTER TABLE {$tableAutopsies} MODIFY COLUMN score_id INT(11) NULL DEFAULT NULL");
        }

        $itemScoreCol = $this->wpdb->get_row("SHOW COLUMNS FROM {$tableItems} LIKE 'score_id'");
        if ($itemScoreCol && strtoupper((string) ($itemScoreCol->Null ?? '')) !== 'YES') {
            $this->executeSql("ALTER TABLE {$tableItems} MODIFY COLUMN score_id INT(11) NULL DEFAULT NULL");
        }

        // 2. Additive columns on wp_cnm_mock_autopsies
        $autopsyColumns = [
            'source_type'               => "varchar(32) NOT NULL DEFAULT 'test_score'",
            'checkpoint_attempt_id'     => 'bigint(20) unsigned NULL DEFAULT NULL',
            'current_step'              => 'tinyint(3) unsigned NOT NULL DEFAULT 1',
            'selected_corrections_json' => 'longtext NULL',
            'action_ledger_json'        => 'longtext NULL',
            'reviewed_at'               => 'datetime NULL DEFAULT NULL',
            'is_test_fixture'           => 'tinyint(1) NOT NULL DEFAULT 0',
        ];
        foreach ($autopsyColumns as $col => $def) {
            $this->addColumnIfNotExists('cnm_mock_autopsies', $col, $def);
        }

        $this->addIndexIfNotExists(
            'cnm_mock_autopsies',
            'uq_student_chk_attempt',
            'UNIQUE',
            '(student_id, checkpoint_attempt_id)'
        );

        // 3. Additive columns on wp_cnm_mock_autopsy_items
        $itemColumns = [
            'checkpoint_attempt_id'       => 'bigint(20) unsigned NULL DEFAULT NULL',
            'question_id'                 => 'bigint(20) unsigned NULL DEFAULT NULL',
            'is_flagged_for_review'       => 'tinyint(1) NOT NULL DEFAULT 0',
            'is_classification_confirmed' => 'tinyint(1) NOT NULL DEFAULT 1',
            'suggested_cause'             => 'varchar(64) NULL DEFAULT NULL',
            'proposed_correction_json'    => 'text NULL',
            'reassessment_id'             => 'bigint(20) unsigned NULL DEFAULT NULL',
            'is_test_fixture'             => 'tinyint(1) NOT NULL DEFAULT 0',
        ];
        foreach ($itemColumns as $col => $def) {
            $this->addColumnIfNotExists('cnm_mock_autopsy_items', $col, $def);
        }

        $this->addIndexIfNotExists(
            'cnm_mock_autopsy_items',
            'uq_autopsy_question_id',
            'UNIQUE',
            '(autopsy_uid, question_id)'
        );
        $this->addIndexIfNotExists(
            'cnm_mock_autopsy_items',
            'idx_student_chk_attempt',
            'INDEX',
            '(student_id, checkpoint_attempt_id)'
        );
    }

    public function down(): void
    {
        // Forward-only additive schema retained on rollback to preserve student autopsy history.
    }
}
