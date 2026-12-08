<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.33.0 — Student Learning Enhancements (Flashcard SM-2/FSRS fields,
 * Student Notes Vault table, and per-question practice time telemetry).
 *
 * Strictly additive and idempotent across repeat runs.
 */
class AddStudentLearningEnhancementsMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.33.0';
    }

    public function getDescription(): string
    {
        return 'Add SM-2/FSRS flashcard columns to wp_cnm_review_items, create wp_cnm_student_notes, and add time_spent_seconds to wp_cnm_practice_events.';
    }

    protected array $requiredTables = [
        'cnm_student_notes',
    ];

    protected array $requiredColumns = [
        'cnm_student_notes' => [
            'id',
            'note_uid',
            'student_id',
            'subject',
            'topic',
            'content',
            'course_id',
            'lesson_id',
            'tags',
            'is_pinned',
            'is_archived',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_student_notes' => [
            'uq_note_uid',
            'idx_student_notes',
        ],
    ];

    public function isInstalled(): bool
    {
        if (!$this->hasTable('cnm_student_notes')) {
            return false;
        }
        if ($this->hasTable('cnm_review_items')) {
            foreach (['card_type', 'source_key', 'ease_factor', 'stability_days', 'lapse_count', 'consecutive_recalls'] as $col) {
                if (!$this->hasColumn($this->prefix('cnm_review_items'), $col)) {
                    return false;
                }
            }
        }
        if ($this->hasTable('cnm_practice_events') && !$this->hasColumn($this->prefix('cnm_practice_events'), 'time_spent_seconds')) {
            return false;
        }
        return true;
    }

    public function up(): void
    {
        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $notesTable = $this->prefix('cnm_student_notes');

        $notesSql = "CREATE TABLE {$notesTable} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            note_uid VARCHAR(64) NOT NULL,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            subject VARCHAR(64) NOT NULL DEFAULT 'General',
            topic VARCHAR(255) NOT NULL,
            content LONGTEXT NOT NULL,
            course_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            lesson_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            tags VARCHAR(255) NOT NULL DEFAULT '',
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            is_archived TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_note_uid (note_uid),
            KEY idx_student_notes (student_id, is_archived, updated_at)
        ) {$charsetCollate};";

        $this->executeDelta($notesSql);

        if ($this->hasTable('cnm_review_items')) {
            $this->addColumnIfNotExists('cnm_review_items', 'card_type', "VARCHAR(32) NOT NULL DEFAULT 'revision'");
            $this->addColumnIfNotExists('cnm_review_items', 'source_key', 'VARCHAR(128) NULL DEFAULT NULL');
            $this->addColumnIfNotExists('cnm_review_items', 'ease_factor', 'DECIMAL(4,2) NOT NULL DEFAULT 2.50');
            $this->addColumnIfNotExists('cnm_review_items', 'stability_days', 'DECIMAL(6,2) NOT NULL DEFAULT 1.00');
            $this->addColumnIfNotExists('cnm_review_items', 'lapse_count', 'INT UNSIGNED NOT NULL DEFAULT 0');
            $this->addColumnIfNotExists('cnm_review_items', 'consecutive_recalls', 'INT UNSIGNED NOT NULL DEFAULT 0');
            $this->ensureIndex('cnm_review_items', 'idx_review_student_source', '(student_id, source_key)');
        }

        if ($this->hasTable('cnm_practice_events')) {
            $this->addColumnIfNotExists('cnm_practice_events', 'time_spent_seconds', 'INT UNSIGNED NOT NULL DEFAULT 0');
        }
    }

    protected function ensureIndex(string $tableBaseName, string $indexName, string $columnsSql): void
    {
        $fullTable = $this->prefix($tableBaseName);
        if (!$this->hasTable($fullTable)) {
            return;
        }
        $existsCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(1) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = %s
               AND INDEX_NAME = %s",
            $fullTable,
            $indexName
        ));
        if ($existsCount === 0) {
            $this->executeSql("ALTER TABLE `{$fullTable}` ADD INDEX `{$indexName}` {$columnsSql};");
        }
    }

    public function down(): void
    {
        // Additive schema migration; preserve student learning records on rollback.
    }
}
