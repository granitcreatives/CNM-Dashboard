<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding accuracy, severity, confidence, and date fields to cnm_weakness_nodes.
 */
class AddWeaknessRadarFieldsMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.3.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_weakness_nodes' => [
            'accuracy',
            'severity',
            'confidence_score',
            'last_seen_date',
        ],
    ];

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        $table = 'cnm_weakness_nodes';
        $columns = [
            'accuracy' => 'decimal(5,2) DEFAULT 0.00 NOT NULL',
            'severity' => "varchar(50) DEFAULT 'Medium' NOT NULL",
            'confidence_score' => 'decimal(5,2) DEFAULT 0.00 NOT NULL',
            'last_seen_date' => 'date DEFAULT NULL',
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
        $table = 'cnm_weakness_nodes';
        $columns = ['accuracy', 'severity', 'confidence_score', 'last_seen_date'];

        foreach ($columns as $col) {
            $this->dropColumnIfExists($table, $col);
        }
    }
}
