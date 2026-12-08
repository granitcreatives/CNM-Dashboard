<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.34.5 — Content Workflow/Revisions & Cohort Batches/Timetable Slots (A04).
 *
 * Strictly additive and 100% repeat-safe.
 */
class AddContentRevisionsAndBatchesMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.34.5';
    }

    public function getDescription(): string
    {
        return 'Add draft->review->published workflow columns, revision snapshots table, and cohort batch/timetable tables.';
    }

    protected array $requiredTables = [
        'cnm_content_revisions',
        'cnm_batches',
        'cnm_batch_enrollments',
        'cnm_batch_timetable_slots',
    ];

    protected array $requiredColumns = [
        'cnm_course_lessons' => [
            'workflow_state',
            'scheduled_publish_at',
            'submitted_for_review_by',
            'submitted_for_review_at',
            'approved_by',
            'approved_at',
        ],
        'cnm_courses' => [
            'workflow_state',
            'scheduled_publish_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_content_revisions' => ['PRIMARY', 'idx_entity_ver'],
        'cnm_batches' => ['PRIMARY', 'uq_batch_code', 'idx_batch_status'],
        'cnm_batch_enrollments' => ['PRIMARY', 'uq_batch_student', 'idx_student_batch'],
        'cnm_batch_timetable_slots' => ['PRIMARY', 'idx_batch_day'],
    ];

    public function isInstalled(): bool
    {
        return $this->hasTable('cnm_content_revisions')
            && $this->hasTable('cnm_batches')
            && $this->hasTable('cnm_batch_enrollments')
            && $this->hasTable('cnm_batch_timetable_slots')
            && $this->hasColumn('cnm_course_lessons', 'workflow_state')
            && $this->hasColumn('cnm_course_lessons', 'scheduled_publish_at')
            && $this->hasColumn('cnm_courses', 'workflow_state');
    }

    public function up(): void
    {
        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

        $this->addColumnIfNotExists('cnm_course_lessons', 'workflow_state', "varchar(24) NOT NULL DEFAULT 'draft'");
        $this->addColumnIfNotExists('cnm_course_lessons', 'scheduled_publish_at', 'datetime DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_course_lessons', 'submitted_for_review_by', 'bigint(20) unsigned DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_course_lessons', 'submitted_for_review_at', 'datetime DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_course_lessons', 'approved_by', 'bigint(20) unsigned DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_course_lessons', 'approved_at', 'datetime DEFAULT NULL');

        $this->addColumnIfNotExists('cnm_courses', 'workflow_state', "varchar(24) NOT NULL DEFAULT 'draft'");
        $this->addColumnIfNotExists('cnm_courses', 'scheduled_publish_at', 'datetime DEFAULT NULL');

        $tRevisions = $this->prefix('cnm_content_revisions');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tRevisions}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `entity_type` varchar(24) NOT NULL DEFAULT 'lesson',
            `entity_id` bigint(20) unsigned NOT NULL,
            `version_number` int(10) unsigned NOT NULL DEFAULT 1,
            `workflow_state` varchar(24) NOT NULL DEFAULT 'draft',
            `snapshot_json` longtext NOT NULL,
            `change_summary` varchar(255) NOT NULL DEFAULT '',
            `created_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_entity_ver` (`entity_type`, `entity_id`, `version_number`)
        ) {$charsetCollate};");

        $tBatches = $this->prefix('cnm_batches');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tBatches}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `batch_code` varchar(64) NOT NULL,
            `title` varchar(180) NOT NULL,
            `program_slug` varchar(50) NOT NULL DEFAULT 'all',
            `target_exam` varchar(32) NOT NULL DEFAULT 'JEE_MAIN',
            `start_date` date DEFAULT NULL,
            `end_date` date DEFAULT NULL,
            `capacity` int(10) unsigned NOT NULL DEFAULT 100,
            `lead_faculty_id` bigint(20) unsigned DEFAULT NULL,
            `status` varchar(24) NOT NULL DEFAULT 'active',
            `created_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_batch_code` (`batch_code`),
            KEY `idx_batch_status` (`status`, `program_slug`)
        ) {$charsetCollate};");

        $tEnrollments = $this->prefix('cnm_batch_enrollments');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tEnrollments}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `batch_id` bigint(20) unsigned NOT NULL,
            `student_id` bigint(20) unsigned NOT NULL,
            `assigned_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `status` varchar(24) NOT NULL DEFAULT 'active',
            `enrolled_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_batch_student` (`batch_id`, `student_id`),
            KEY `idx_student_batch` (`student_id`, `status`)
        ) {$charsetCollate};");

        $tSlots = $this->prefix('cnm_batch_timetable_slots');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tSlots}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `batch_id` bigint(20) unsigned NOT NULL,
            `day_of_week` tinyint(3) unsigned NOT NULL DEFAULT 1,
            `start_time` varchar(8) NOT NULL DEFAULT '16:00',
            `end_time` varchar(8) NOT NULL DEFAULT '17:30',
            `subject_name` varchar(100) NOT NULL DEFAULT 'General',
            `topic_title` varchar(200) NOT NULL DEFAULT '',
            `faculty_id` bigint(20) unsigned DEFAULT NULL,
            `room_or_link` varchar(255) NOT NULL DEFAULT '',
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_batch_day` (`batch_id`, `day_of_week`, `start_time`)
        ) {$charsetCollate};");

        // Sync published state for existing rows
        $tLessons = $this->prefix('cnm_course_lessons');
        $tCourses = $this->prefix('cnm_courses');
        $this->executeSql("UPDATE `{$tLessons}` SET `workflow_state` = 'published' WHERE `status` = 'published' AND `workflow_state` = 'draft'");
        $this->executeSql("UPDATE `{$tCourses}` SET `workflow_state` = 'published' WHERE `status` = 'published' AND `workflow_state` = 'draft'");
    }

    public function down(): void
    {
        // Additive migration; preserve content revisions and batches.
    }
}
