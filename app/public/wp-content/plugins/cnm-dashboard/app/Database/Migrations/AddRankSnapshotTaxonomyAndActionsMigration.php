<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.20.0 (additive only):
 * REFOCUS Rank Snapshot subtopic taxonomy authoring fields and idempotent action ledger.
 *
 * - wp_cnm_academic_topics: adds nullable chapter_key (canonical 32-char syllabus chapter hash),
 *   class_level, exam_scope, sort_order, and is_test_fixture so curriculum authoring binds
 *   required subtopics to canonical syllabus chapters by stable ID rather than display text.
 * - wp_cnm_academic_sub_topics: adds is_required, sort_order, and is_test_fixture.
 * - wp_cnm_rank_snapshot_actions: idempotent per-student action ledger for Rank Snapshot
 *   rate / clear / undo mutations so lost-response retries replay deterministically without
 *   creating duplicate universal tool history snapshots or revision bumps.
 *
 * Not for routine rollback: revert application code and keep these additive columns/tables.
 */
class AddRankSnapshotTaxonomyAndActionsMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.20.0';
    }

    protected array $requiredTables = [
        'cnm_academic_topics',
        'cnm_academic_sub_topics',
        'cnm_rank_snapshot_actions',
    ];

    protected array $requiredColumns = [
        'cnm_academic_topics' => [
            'topic_id', 'subject_id', 'topic_name',
            'chapter_key', 'class_level', 'exam_scope', 'sort_order', 'is_test_fixture',
        ],
        'cnm_academic_sub_topics' => [
            'sub_topic_id', 'topic_id', 'sub_topic_name',
            'is_required', 'sort_order', 'is_test_fixture',
        ],
        'cnm_rank_snapshot_actions' => [
            'id', 'student_id', 'action_id', 'operation', 'item_scope', 'item_id',
            'payload_hash', 'resulting_revision', 'resulting_item_revision',
            'response_json', 'is_test_fixture', 'created_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_academic_topics'       => ['idx_topic_chapter_key'],
        'cnm_academic_sub_topics'   => ['idx_subtopic_topic_sort'],
        'cnm_rank_snapshot_actions' => ['uq_rs_student_action', 'idx_rs_student_item'],
    ];

    public function up(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        // 1. Additive columns on wp_cnm_academic_topics
        $this->addColumnIfNotExists('cnm_academic_topics', 'chapter_key', 'varchar(64) NULL DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_academic_topics', 'class_level', 'varchar(32) NULL DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_academic_topics', 'exam_scope', 'varchar(32) NULL DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_academic_topics', 'sort_order', 'int(10) unsigned NOT NULL DEFAULT 0');
        $this->addColumnIfNotExists('cnm_academic_topics', 'is_test_fixture', 'tinyint(1) NOT NULL DEFAULT 0');
        $this->addIndexIfNotExists('cnm_academic_topics', 'idx_topic_chapter_key', 'INDEX', '(chapter_key)');

        // 2. Additive columns on wp_cnm_academic_sub_topics
        $this->addColumnIfNotExists('cnm_academic_sub_topics', 'is_required', 'tinyint(1) NOT NULL DEFAULT 1');
        $this->addColumnIfNotExists('cnm_academic_sub_topics', 'sort_order', 'int(10) unsigned NOT NULL DEFAULT 0');
        $this->addColumnIfNotExists('cnm_academic_sub_topics', 'is_test_fixture', 'tinyint(1) NOT NULL DEFAULT 0');
        $this->addIndexIfNotExists('cnm_academic_sub_topics', 'idx_subtopic_topic_sort', 'INDEX', '(topic_id, sort_order)');

        // 3. Idempotent per-item mutation ledger for Rank Snapshot
        $actions = $this->prefix('cnm_rank_snapshot_actions');
        $this->executeDelta("CREATE TABLE {$actions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            action_id varchar(128) NOT NULL,
            operation varchar(24) NOT NULL,
            item_scope varchar(24) NOT NULL,
            item_id varchar(64) NOT NULL,
            payload_hash varchar(64) NOT NULL,
            resulting_revision int(10) unsigned NOT NULL DEFAULT 1,
            resulting_item_revision int(10) unsigned NOT NULL DEFAULT 1,
            response_json longtext NOT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_rs_student_action (student_id, action_id),
            KEY idx_rs_student_item (student_id, item_scope, item_id)
        ) {$charset};");

        if (class_exists(\CNM\Dashboard\Services\CanonicalSyllabusSeeder::class)) {
            \CNM\Dashboard\Services\CanonicalSyllabusSeeder::ensureSeeded($wpdb);
        }
    }

    public function down(): void {
        // Explicit, non-routine reversal only. Normal rollback retains additive schema and records.
        $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix('cnm_rank_snapshot_actions') . '`');
    }
}
