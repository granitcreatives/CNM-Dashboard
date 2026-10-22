<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding component breakdowns and stress level columns to cnm_readiness_states.
 */
class AddReadinessFieldsMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.5.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_readiness_states' => [
            'test_score_component',
            'mission_component',
            'weakness_component',
            'focus_component',
            'consistency_component',
            'stress_level',
        ],
    ];

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        $table = 'cnm_readiness_states';
        $columns = [
            'test_score_component' => 'int DEFAULT 0 NOT NULL',
            'mission_component' => 'int DEFAULT 0 NOT NULL',
            'weakness_component' => 'int DEFAULT 0 NOT NULL',
            'focus_component' => 'int DEFAULT 0 NOT NULL',
            'consistency_component' => 'int DEFAULT 0 NOT NULL',
            'stress_level' => "varchar(50) DEFAULT 'Unknown' NOT NULL",
        ];

        foreach ($columns as $col => $def) {
            $this->addColumnIfNotExists($table, $col, $def);
        }
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        $table = 'cnm_readiness_states';
        $columns = [
            'test_score_component',
            'mission_component',
            'weakness_component',
            'focus_component',
            'consistency_component',
            'stress_level',
        ];

        foreach ($columns as $col) {
            $this->dropColumnIfExists($table, $col);
        }
    }
}
