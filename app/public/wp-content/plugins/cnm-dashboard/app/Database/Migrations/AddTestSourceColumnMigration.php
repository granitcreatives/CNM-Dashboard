<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding the test_source column to cnm_test_scores.
 */
class AddTestSourceColumnMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.2.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_test_scores' => [
            'test_source',
        ],
    ];

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        $this->addColumnIfNotExists('cnm_test_scores', 'test_source', "varchar(50) DEFAULT 'Custom'");
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        $this->dropColumnIfExists('cnm_test_scores', 'test_source');
    }
}
