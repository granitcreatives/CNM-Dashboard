<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.13.0:
 * Adds a deduplicated watched-coverage model to wp_cnm_lecture_progress.
 *
 * Resume position (last_position_seconds) stays separate from coverage. Coverage is the
 * union of server-validated played intervals, so skipped gaps, paused time and repeated
 * viewing are never counted:
 * - watched_intervals        LONGTEXT NULL          JSON array of merged [start, end] seconds
 * - watched_seconds          DECIMAL(10,2)          total length of the merged intervals
 * - coverage_session_id      VARCHAR(64) NULL       client playback session the anchor belongs to
 * - coverage_seq             INT UNSIGNED NULL      last accepted heartbeat sequence in that session
 * - coverage_anchor_position DECIMAL(10,2) NULL     media position at the last accepted heartbeat
 * - coverage_anchor_at_ms    BIGINT UNSIGNED NULL   server receipt time (ms) of that heartbeat
 *
 * Existing rows are not rewritten. Rows without watched_intervals start with zero validated coverage.
 */
class AddLectureWatchedCoverageMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.13.0';
    }

    protected array $requiredColumns = [
        'cnm_lecture_progress' => [
            'watched_intervals',
            'watched_seconds',
            'coverage_session_id',
            'coverage_seq',
            'coverage_anchor_position',
            'coverage_anchor_at_ms',
        ],
    ];

    public function up(): void {
        $this->addColumnIfNotExists('cnm_lecture_progress', 'watched_intervals', 'longtext NULL');
        $this->addColumnIfNotExists('cnm_lecture_progress', 'watched_seconds', 'decimal(10,2) NOT NULL DEFAULT 0.00');
        $this->addColumnIfNotExists('cnm_lecture_progress', 'coverage_session_id', 'varchar(64) NULL');
        $this->addColumnIfNotExists('cnm_lecture_progress', 'coverage_seq', 'int(10) unsigned NULL');
        $this->addColumnIfNotExists('cnm_lecture_progress', 'coverage_anchor_position', 'decimal(10,2) NULL');
        $this->addColumnIfNotExists('cnm_lecture_progress', 'coverage_anchor_at_ms', 'bigint(20) unsigned NULL');
    }

    public function down(): void {
        $this->dropColumnIfExists('cnm_lecture_progress', 'coverage_anchor_at_ms');
        $this->dropColumnIfExists('cnm_lecture_progress', 'coverage_anchor_position');
        $this->dropColumnIfExists('cnm_lecture_progress', 'coverage_seq');
        $this->dropColumnIfExists('cnm_lecture_progress', 'coverage_session_id');
        $this->dropColumnIfExists('cnm_lecture_progress', 'watched_seconds');
        $this->dropColumnIfExists('cnm_lecture_progress', 'watched_intervals');
    }
}
