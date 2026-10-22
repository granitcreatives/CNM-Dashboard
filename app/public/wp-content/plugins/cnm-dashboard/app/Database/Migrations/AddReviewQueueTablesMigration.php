<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Review Queue items and history tables.
 */
class AddReviewQueueTablesMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '7.2.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_review_items',
        'cnm_review_history',
    ];

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_review_items' => [
            'id',
            'item_uid',
            'student_id',
            'concept_title',
            'subject',
            'next_review_date',
            'latest_recall_result',
            'total_reviews_count',
            'is_archived',
            'created_at',
            'updated_at',
        ],
        'cnm_review_history' => [
            'id',
            'submission_id',
            'item_uid',
            'student_id',
            'recall_result',
            'interval_index',
            'scheduled_next_date',
            'actual_review_date',
            'reviewed_at',
            'created_at',
        ],
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_review_items' => [
            'PRIMARY',
            'uq_item_uid',
            'idx_student_status_date',
            'idx_student_subject',
        ],
        'cnm_review_history' => [
            'PRIMARY',
            'uq_submission_id',
            'idx_item_history',
            'idx_student_history',
        ],
    ];

    /**
     * Explicit column definitions postcondition covering type, nullability, and defaults for repository writes.
     */
    protected array $requiredColumnDefinitions = [
        'cnm_review_items' => [
            'id'                  => ['type' => 'bigint unsigned', 'nullable' => false],
            'item_uid'            => ['type' => 'varchar(64)', 'nullable' => false],
            'student_id'          => ['type' => 'bigint unsigned', 'nullable' => false],
            'concept_title'       => ['type' => 'varchar(255)', 'nullable' => false],
            'subject'             => ['type' => 'varchar(64)', 'nullable' => false],
            'interval_index'      => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'next_review_date'    => ['type' => 'date', 'nullable' => false],
            'total_reviews_count' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'is_archived'         => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '0'],
            'version'             => ['type' => 'int', 'nullable' => false, 'default' => '1'],
            'created_at'          => ['type' => 'datetime', 'nullable' => false],
            'updated_at'          => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_review_history' => [
            'id'                  => ['type' => 'bigint unsigned', 'nullable' => false],
            'submission_id'       => ['type' => 'varchar(64)', 'nullable' => false],
            'item_uid'            => ['type' => 'varchar(64)', 'nullable' => false],
            'student_id'          => ['type' => 'bigint unsigned', 'nullable' => false],
            'recall_result'       => ['type' => 'varchar(32)', 'nullable' => false],
            'interval_index'      => ['type' => 'int', 'nullable' => false],
            'interval_days'       => ['type' => 'int', 'nullable' => false],
            'scheduled_next_date' => ['type' => 'date', 'nullable' => false],
            'actual_review_date'  => ['type' => 'date', 'nullable' => false],
            'reviewed_at'         => ['type' => 'datetime', 'nullable' => false],
            'created_at'          => ['type' => 'datetime', 'nullable' => false],
        ],
    ];

    /**
     * Explicit index definitions postcondition asserting uniqueness and ordered column sequences.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_review_items' => [
            'PRIMARY' => [
                'unique'  => true,
                'columns' => ['id'],
            ],
            'uq_item_uid' => [
                'unique'  => true,
                'columns' => ['item_uid'],
            ],
            'idx_student_status_date' => [
                'unique'  => false,
                'columns' => ['student_id', 'is_archived', 'next_review_date'],
            ],
            'idx_student_subject' => [
                'unique'  => false,
                'columns' => ['student_id', 'subject'],
            ],
        ],
        'cnm_review_history' => [
            'PRIMARY' => [
                'unique'  => true,
                'columns' => ['id'],
            ],
            'uq_submission_id' => [
                'unique'  => true,
                'columns' => ['submission_id'],
            ],
            'idx_item_history' => [
                'unique'  => false,
                'columns' => ['item_uid', 'reviewed_at'],
            ],
            'idx_student_history' => [
                'unique'  => false,
                'columns' => ['student_id', 'reviewed_at'],
            ],
        ],
    ];

    /**
     * Run migration forward updates with checked execution.
     *
     * @return void
     */
    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        $table_items = $this->wpdb->prefix . 'cnm_review_items';
        $sql_items = "CREATE TABLE IF NOT EXISTS {$table_items} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            item_uid VARCHAR(64) NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            concept_title VARCHAR(255) NOT NULL,
            subject VARCHAR(64) NOT NULL,
            curriculum_topic_id BIGINT UNSIGNED NULL,
            chapter_link VARCHAR(255) NULL,
            recall_prompt TEXT NULL,
            short_note TEXT NULL,
            interval_index INT NOT NULL DEFAULT 0,
            next_review_date DATE NOT NULL,
            latest_recall_result VARCHAR(32) NULL,
            latest_reviewed_at DATETIME NULL,
            total_reviews_count INT NOT NULL DEFAULT 0,
            is_archived TINYINT(1) NOT NULL DEFAULT 0,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_item_uid (item_uid),
            KEY idx_student_status_date (student_id, is_archived, next_review_date),
            KEY idx_student_subject (student_id, subject)
        ) {$charset_collate};";

        $table_history = $this->wpdb->prefix . 'cnm_review_history';
        $sql_history = "CREATE TABLE IF NOT EXISTS {$table_history} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            submission_id VARCHAR(64) NOT NULL,
            item_uid VARCHAR(64) NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            recall_result VARCHAR(32) NOT NULL,
            interval_index INT NOT NULL,
            interval_days INT NOT NULL,
            scheduled_next_date DATE NOT NULL,
            actual_review_date DATE NOT NULL,
            reviewed_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_submission_id (submission_id),
            KEY idx_item_history (item_uid, reviewed_at),
            KEY idx_student_history (student_id, reviewed_at)
        ) {$charset_collate};";

        $this->executeDelta($sql_items, $sql_history);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        $table_history = $this->wpdb->prefix . 'cnm_review_history';
        $table_items = $this->wpdb->prefix . 'cnm_review_items';
        $this->executeSql("DROP TABLE IF EXISTS {$table_history};");
        $this->executeSql("DROP TABLE IF EXISTS {$table_items};");
    }
}
