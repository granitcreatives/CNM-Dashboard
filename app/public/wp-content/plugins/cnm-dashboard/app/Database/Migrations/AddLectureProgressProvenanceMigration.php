<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.14.0:
 * Adds persistent progress provenance and immutable legacy baseline fields
 * to wp_cnm_lecture_progress:
 * - legacy_progress_percent  DECIMAL(5,2) NULL DEFAULT NULL  Immutable baseline for pre-8.13.0 progress
 * - completion_origin        VARCHAR(32) NULL DEFAULT NULL   Immutable origin of completion ('legacy' or 'server_validated')
 *
 * Backfills immutable baselines for unmigrated legacy rows without rewriting
 * previously applied migration history.
 */
class AddLectureProgressProvenanceMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.14.0';
    }

    protected array $requiredColumns = [
        'cnm_lecture_progress' => [
            'legacy_progress_percent',
            'completion_origin',
        ],
    ];

    public function up(): void {
        $this->addColumnIfNotExists('cnm_lecture_progress', 'legacy_progress_percent', 'decimal(5,2) NULL DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_lecture_progress', 'completion_origin', 'varchar(32) NULL DEFAULT NULL');

        // Backfill immutable baselines for legacy rows that have not recorded new validated coverage
        $fullTable = $this->prefix('cnm_lecture_progress');
        $this->executeSql("UPDATE `{$fullTable}` SET `legacy_progress_percent` = `progress_percent` WHERE `legacy_progress_percent` IS NULL AND `watched_intervals` IS NULL AND `progress_percent` > 0");
        $this->executeSql("UPDATE `{$fullTable}` SET `completion_origin` = 'legacy' WHERE `completion_origin` IS NULL AND `is_completed` = 1 AND `watched_intervals` IS NULL");
    }

    public function down(): void {
        $this->dropColumnIfExists('cnm_lecture_progress', 'completion_origin');
        $this->dropColumnIfExists('cnm_lecture_progress', 'legacy_progress_percent');
    }
}
