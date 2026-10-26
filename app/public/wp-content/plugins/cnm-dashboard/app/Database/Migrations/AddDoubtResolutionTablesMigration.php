<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.6.0:
 * Adds wp_cnm_doubts and wp_cnm_doubt_replies tables for academic doubt-resolution journey.
 */
class AddDoubtResolutionTablesMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.6.0';
    }

    protected array $requiredTables = [
        'cnm_doubts',
        'cnm_doubt_replies',
    ];

    protected array $requiredIndexes = [
        'cnm_doubts' => [
            'PRIMARY',
            'uq_doubt_uid',
            'uq_student_doubt_action',
            'idx_doubt_student',
            'idx_doubt_course',
            'idx_doubt_lesson',
            'idx_doubt_status',
            'idx_doubt_tutor',
            'idx_doubt_activity',
        ],
        'cnm_doubt_replies' => [
            'PRIMARY',
            'uq_reply_uid',
            'uq_author_reply_action',
            'idx_reply_doubt',
            'idx_reply_author',
        ],
    ];

    public function up(): void {
        $tableDoubts = $this->prefix('cnm_doubts');
        $tableReplies = $this->prefix('cnm_doubt_replies');
        $charsetCollate = $this->wpdb->get_charset_collate();

        $sqlDoubts = "CREATE TABLE IF NOT EXISTS `{$tableDoubts}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `doubt_uid` varchar(64) NOT NULL,
            `action_id` varchar(64) DEFAULT NULL,
            `student_id` bigint(20) unsigned NOT NULL,
            `course_id` bigint(20) unsigned NOT NULL,
            `lesson_id` bigint(20) unsigned NOT NULL,
            `subject_id` int(10) unsigned DEFAULT NULL,
            `topic_id` int(10) unsigned DEFAULT NULL,
            `sub_topic_id` int(10) unsigned DEFAULT NULL,
            `subject_name` varchar(100) NOT NULL,
            `topic_name` varchar(255) NOT NULL,
            `reference_type` varchar(32) NOT NULL DEFAULT 'general',
            `video_timestamp_seconds` int(10) unsigned DEFAULT NULL,
            `checkpoint_id` bigint(20) unsigned DEFAULT NULL,
            `question_id` bigint(20) unsigned DEFAULT NULL,
            `title` varchar(255) NOT NULL,
            `content` text NOT NULL,
            `status` varchar(32) NOT NULL DEFAULT 'open',
            `assigned_tutor_id` bigint(20) unsigned DEFAULT NULL,
            `replies_count` int(10) unsigned NOT NULL DEFAULT 0,
            `resolved_at` datetime DEFAULT NULL,
            `resolved_by` bigint(20) unsigned DEFAULT NULL,
            `reopened_at` datetime DEFAULT NULL,
            `reopened_by` bigint(20) unsigned DEFAULT NULL,
            `last_activity_at` datetime NOT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_doubt_uid` (`doubt_uid`),
            UNIQUE KEY `uq_student_doubt_action` (`student_id`, `action_id`),
            KEY `idx_doubt_student` (`student_id`),
            KEY `idx_doubt_course` (`course_id`),
            KEY `idx_doubt_lesson` (`lesson_id`),
            KEY `idx_doubt_status` (`status`),
            KEY `idx_doubt_tutor` (`assigned_tutor_id`),
            KEY `idx_doubt_activity` (`last_activity_at`),
            KEY `idx_doubt_created` (`created_at`)
        ) {$charsetCollate};";

        $res1 = $this->executeSql($sqlDoubts);
        if ($res1 === false) {
            throw new MigrationSqlException("Failed to create `{$tableDoubts}` table: " . $this->wpdb->last_error);
        }

        $sqlReplies = "CREATE TABLE IF NOT EXISTS `{$tableReplies}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `reply_uid` varchar(64) NOT NULL,
            `action_id` varchar(64) DEFAULT NULL,
            `doubt_id` bigint(20) unsigned NOT NULL,
            `author_id` bigint(20) unsigned NOT NULL,
            `author_role` varchar(32) NOT NULL DEFAULT 'student',
            `content` text NOT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_reply_uid` (`reply_uid`),
            UNIQUE KEY `uq_author_reply_action` (`author_id`, `action_id`),
            KEY `idx_reply_doubt` (`doubt_id`),
            KEY `idx_reply_author` (`author_id`),
            KEY `idx_reply_created` (`created_at`)
        ) {$charsetCollate};";

        $res2 = $this->executeSql($sqlReplies);
        if ($res2 === false) {
            throw new MigrationSqlException("Failed to create `{$tableReplies}` table: " . $this->wpdb->last_error);
        }

        $this->flushWpdbColMeta($tableDoubts);
        $this->flushWpdbColMeta($tableReplies);
    }

    public function down(): void {
        $tableReplies = $this->prefix('cnm_doubt_replies');
        $tableDoubts = $this->prefix('cnm_doubts');

        $this->executeSql("DROP TABLE IF EXISTS `{$tableReplies}`");
        $this->executeSql("DROP TABLE IF EXISTS `{$tableDoubts}`");

        $this->flushWpdbColMeta($tableReplies);
        $this->flushWpdbColMeta($tableDoubts);
    }

    protected function flushWpdbColMeta(string $table): void {
        try {
            $ref = new \ReflectionProperty($this->wpdb, 'col_meta');
            $ref->setAccessible(true);
            $colMeta = $ref->getValue($this->wpdb);
            if (is_array($colMeta) && isset($colMeta[$table])) {
                unset($colMeta[$table]);
                $ref->setValue($this->wpdb, $colMeta);
            }
        } catch (\Throwable $e) {
            // Ignore reflection issues on older PHP/WP versions
        }
    }
}
