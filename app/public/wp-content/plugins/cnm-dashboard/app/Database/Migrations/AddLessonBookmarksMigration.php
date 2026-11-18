<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.16.0:
 * Adds server-backed, student-owned lesson bookmarks / saved moments table:
 * - wp_cnm_lesson_bookmarks
 *
 * Supports saving, listing, jumping to, and removing moments with timestamp,
 * note/title, and idempotency action deduplication.
 */
class AddLessonBookmarksMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.16.0';
    }

    protected array $requiredTables = [
        'cnm_lesson_bookmarks',
    ];

    protected array $requiredColumns = [
        'cnm_lesson_bookmarks' => [
            'id',
            'student_id',
            'lesson_id',
            'course_id',
            'reference_type',
            'source_id',
            'timestamp_seconds',
            'captured_timestamp_seconds',
            'title',
            'note',
            'action_id',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_lesson_bookmarks' => [
            'uq_student_lesson_ts',
            'uq_student_bookmark_action',
            'uq_student_lesson_resource',
            'idx_student_lesson',
        ],
    ];

    public function up(): void {
        global $wpdb;
        $tableName = $this->prefix('cnm_lesson_bookmarks');
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            lesson_id bigint(20) unsigned NOT NULL,
            course_id bigint(20) unsigned NOT NULL DEFAULT 0,
            reference_type varchar(32) NOT NULL DEFAULT 'video_moment',
            source_id varchar(191) NOT NULL DEFAULT '',
            timestamp_seconds int(10) unsigned NULL DEFAULT NULL,
            captured_timestamp_seconds int(10) unsigned NOT NULL DEFAULT 0,
            title varchar(255) NOT NULL DEFAULT '',
            note text NULL,
            action_id varchar(128) NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_lesson_ts (student_id, lesson_id, timestamp_seconds),
            UNIQUE KEY uq_student_bookmark_action (student_id, action_id),
            UNIQUE KEY uq_student_lesson_resource (student_id, lesson_id, reference_type, source_id),
            KEY idx_student_lesson (student_id, lesson_id)
        ) {$charsetCollate};";

        $this->executeDelta($sql);
    }

    public function down(): void {
        $tableName = $this->prefix('cnm_lesson_bookmarks');
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tableName}`");
    }
}
