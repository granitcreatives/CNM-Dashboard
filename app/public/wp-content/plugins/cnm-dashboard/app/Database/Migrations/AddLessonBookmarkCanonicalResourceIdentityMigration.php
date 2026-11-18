<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use CNM\Dashboard\Database\LessonBookmarkRepository;

/**
 * Migration upgrading schema to 8.26.0 (additive & repeat-safe):
 * Adds canonical resource identity columns and uniqueness guarantees to `wp_cnm_lesson_bookmarks`:
 * - `reference_type`             VARCHAR(32) NOT NULL DEFAULT 'video_moment'
 * - `source_id`                  VARCHAR(191) NOT NULL DEFAULT ''
 * - `timestamp_seconds`          INT(10) UNSIGNED NULL DEFAULT NULL (nullable for non-video resources)
 * - `captured_timestamp_seconds` INT(10) UNSIGNED NOT NULL DEFAULT 0
 * - `UNIQUE KEY uq_student_lesson_resource (student_id, lesson_id, reference_type, source_id)`
 *
 * Performs a checked, repeat-safe backfill of legacy video and packed-resource rows without
 * silently deleting, merging, relabeling, or reinterpreting student bookmarks.
 * Explicitly detects any duplicate `(student_id, lesson_id, reference_type, source_id)` groups
 * prior to index creation and fails closed (`MigrationSqlException`) with conflict details.
 */
class AddLessonBookmarkCanonicalResourceIdentityMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.26.0';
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

    protected array $requiredColumnDefinitions = [
        'cnm_lesson_bookmarks' => [
            'reference_type' => [
                'type'     => 'varchar(32)',
                'nullable' => false,
                'default'  => 'video_moment',
            ],
            'source_id' => [
                'type'     => 'varchar(191)',
                'nullable' => false,
                'default'  => '',
            ],
            'timestamp_seconds' => [
                'type'     => 'int(10) unsigned',
                'nullable' => true,
                'default'  => null,
            ],
            'captured_timestamp_seconds' => [
                'type'     => 'int(10) unsigned',
                'nullable' => false,
                'default'  => '0',
            ],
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

    protected array $requiredIndexDefinitions = [
        'cnm_lesson_bookmarks' => [
            'uq_student_lesson_ts' => [
                'unique'  => true,
                'columns' => ['student_id', 'lesson_id', 'timestamp_seconds'],
            ],
            'uq_student_bookmark_action' => [
                'unique'  => true,
                'columns' => ['student_id', 'action_id'],
            ],
            'uq_student_lesson_resource' => [
                'unique'  => true,
                'columns' => ['student_id', 'lesson_id', 'reference_type', 'source_id'],
            ],
        ],
    ];

    /**
     * Execute forward schema upgrade and checked backfill.
     *
     * @throws MigrationSqlException
     */
    public function up(): void {
        $table = $this->prefix('cnm_lesson_bookmarks');

        // 1. Ensure canonical columns exist (repeat-safe across partial upgrades)
        if (!$this->hasColumn($table, 'reference_type')) {
            $this->executeSql(
                "ALTER TABLE `{$table}` ADD COLUMN `reference_type` varchar(32) NOT NULL DEFAULT 'video_moment' AFTER `course_id`;"
            );
        } else {
            $refDetails = $this->schemaInspector->getColumnDetails($table, 'reference_type');
            if (
                $refDetails === null ||
                $refDetails['nullable'] !== false ||
                $this->schemaInspector->normalizeType($refDetails['type']) !== 'varchar(32)' ||
                (string) ($refDetails['default'] ?? '') !== 'video_moment'
            ) {
                $this->executeSql(
                    "ALTER TABLE `{$table}` MODIFY COLUMN `reference_type` varchar(32) NOT NULL DEFAULT 'video_moment';"
                );
            }
        }

        if (!$this->hasColumn($table, 'source_id')) {
            $this->executeSql(
                "ALTER TABLE `{$table}` ADD COLUMN `source_id` varchar(191) NOT NULL DEFAULT '' AFTER `reference_type`;"
            );
        } else {
            $srcDetails = $this->schemaInspector->getColumnDetails($table, 'source_id');
            if (
                $srcDetails === null ||
                $srcDetails['nullable'] !== false ||
                $this->schemaInspector->normalizeType($srcDetails['type']) !== 'varchar(191)' ||
                (string) ($srcDetails['default'] ?? '') !== ''
            ) {
                $this->executeSql(
                    "ALTER TABLE `{$table}` MODIFY COLUMN `source_id` varchar(191) NOT NULL DEFAULT '';"
                );
            }
        }

        if (!$this->hasColumn($table, 'captured_timestamp_seconds')) {
            $this->executeSql(
                "ALTER TABLE `{$table}` ADD COLUMN `captured_timestamp_seconds` int(10) unsigned NOT NULL DEFAULT 0 AFTER `timestamp_seconds`;"
            );
        } else {
            $capDetails = $this->schemaInspector->getColumnDetails($table, 'captured_timestamp_seconds');
            if (
                $capDetails === null ||
                $capDetails['nullable'] !== false ||
                $this->schemaInspector->normalizeType($capDetails['type']) !== 'int unsigned' ||
                (string) ($capDetails['default'] ?? '') !== '0'
            ) {
                $this->executeSql(
                    "ALTER TABLE `{$table}` MODIFY COLUMN `captured_timestamp_seconds` int(10) unsigned NOT NULL DEFAULT 0;"
                );
            }
        }

        // 2. Make timestamp_seconds nullable so non-video resources store NULL without synthetic slot collisions
        $tsDetails = $this->schemaInspector->getColumnDetails($table, 'timestamp_seconds');
        if (
            $tsDetails === null ||
            $tsDetails['nullable'] !== true ||
            $this->schemaInspector->normalizeType($tsDetails['type']) !== 'int unsigned' ||
            $tsDetails['default'] !== null
        ) {
            $this->executeSql(
                "ALTER TABLE `{$table}` MODIFY COLUMN `timestamp_seconds` int(10) unsigned NULL DEFAULT NULL;"
            );
        }

        // 3. Checked, repeat-safe backfill of legacy video and packed-resource rows
        $selectSql = "SELECT id, student_id, lesson_id, timestamp_seconds, captured_timestamp_seconds, reference_type, source_id, note
                      FROM `{$table}`
                      ORDER BY id ASC";
        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($selectSql, ARRAY_A);
        if ($rows === null || !is_array($rows) || !empty($this->wpdb->last_error)) {
            $errMsg = !empty($this->wpdb->last_error) ? $this->wpdb->last_error : 'Failed to read bookmark rows for backfill.';
            throw new MigrationSqlException(
                "SQL execution failure in migration [{$this->getVersion()}] (" . static::class . "): {$errMsg}",
                $this->getVersion(),
                static::class,
                $selectSql,
                $errMsg
            );
        }

        foreach ($rows as $row) {
            $rowId = (int) ($row['id'] ?? 0);
            if ($rowId <= 0) {
                continue;
            }

            $rawDbTs = ($row['timestamp_seconds'] !== null && $row['timestamp_seconds'] !== '')
                ? (int) $row['timestamp_seconds']
                : null;
            $rawCapTs = (int) ($row['captured_timestamp_seconds'] ?? 0);
            $effectiveRawTs = $rawDbTs !== null ? $rawDbTs : $rawCapTs;
            $rawNote = isset($row['note']) && is_string($row['note']) ? $row['note'] : null;

            $unpacked = LessonBookmarkRepository::unpackReferenceNote($rawNote, $effectiveRawTs);
            $currentRefType = trim((string) ($row['reference_type'] ?? ''));
            $currentSourceId = trim((string) ($row['source_id'] ?? ''));

            if (!empty($unpacked['is_packed'])) {
                $targetRefType = LessonBookmarkRepository::normalizeReferenceType((string) $unpacked['reference_type']);
                $targetCapTs = max(0, (int) ($unpacked['captured_timestamp_seconds'] ?? 0));
                $targetSourceId = LessonBookmarkRepository::normalizeSourceId(
                    $targetRefType,
                    (string) ($unpacked['source_id'] ?? ''),
                    $targetCapTs
                );
                if ($targetRefType !== LessonBookmarkRepository::REF_VIDEO_MOMENT) {
                    $targetDbTs = null;
                } else {
                    $targetDbTs = $targetCapTs;
                }
            } else {
                // Plain legacy bookmark or already-canonical non-packed row
                if (
                    $currentRefType !== '' &&
                    $currentRefType !== LessonBookmarkRepository::REF_VIDEO_MOMENT &&
                    $currentSourceId !== ''
                ) {
                    $targetRefType = LessonBookmarkRepository::normalizeReferenceType($currentRefType);
                    $targetCapTs = $rawCapTs > 0
                        ? $rawCapTs
                        : (($rawDbTs !== null && $rawDbTs < LessonBookmarkRepository::SYNTHETIC_TS_BASE) ? max(0, $rawDbTs) : 0);
                    $targetSourceId = LessonBookmarkRepository::normalizeSourceId($targetRefType, $currentSourceId, $targetCapTs);
                    $targetDbTs = null;
                } else {
                    $targetRefType = LessonBookmarkRepository::REF_VIDEO_MOMENT;
                    $targetCapTs = ($rawDbTs !== null && $rawDbTs < LessonBookmarkRepository::SYNTHETIC_TS_BASE)
                        ? max(0, $rawDbTs)
                        : max(0, $rawCapTs);
                    $targetSourceId = ($currentSourceId !== '' && $currentRefType === LessonBookmarkRepository::REF_VIDEO_MOMENT)
                        ? $currentSourceId
                        : ('video_' . $targetCapTs);
                    $targetDbTs = $targetCapTs;
                }
            }

            $needsUpdate = (
                $currentRefType !== $targetRefType ||
                $currentSourceId !== $targetSourceId ||
                $rawCapTs !== $targetCapTs ||
                $rawDbTs !== $targetDbTs
            );

            if ($needsUpdate) {
                if ($targetDbTs === null) {
                    $updateSql = $this->wpdb->prepare(
                        "UPDATE `{$table}`
                         SET `reference_type` = %s,
                             `source_id` = %s,
                             `captured_timestamp_seconds` = %d,
                             `timestamp_seconds` = NULL
                         WHERE `id` = %d",
                        $targetRefType,
                        $targetSourceId,
                        $targetCapTs,
                        $rowId
                    );
                } else {
                    $updateSql = $this->wpdb->prepare(
                        "UPDATE `{$table}`
                         SET `reference_type` = %s,
                             `source_id` = %s,
                             `captured_timestamp_seconds` = %d,
                             `timestamp_seconds` = %d
                         WHERE `id` = %d",
                        $targetRefType,
                        $targetSourceId,
                        $targetCapTs,
                        $targetDbTs,
                        $rowId
                    );
                }
                $this->executeSql((string) $updateSql);
            }
        }

        // 4. Explicitly detect conflicting duplicate canonical resource rows prior to unique index creation.
        // Fail closed without silently deleting, merging, relabeling, or reinterpreting student bookmarks.
        $duplicateQuery = "SELECT student_id, lesson_id, reference_type, source_id,
                                  COUNT(*) AS cnt,
                                  GROUP_CONCAT(id ORDER BY id ASC) AS bookmark_ids
                           FROM `{$table}`
                           GROUP BY student_id, lesson_id, reference_type, source_id
                           HAVING cnt > 1";
        $this->wpdb->last_error = '';
        $duplicates = $this->wpdb->get_results($duplicateQuery, ARRAY_A);
        if ($duplicates === null || !is_array($duplicates) || !empty($this->wpdb->last_error)) {
            $errMsg = !empty($this->wpdb->last_error) ? $this->wpdb->last_error : 'Failed to inspect duplicate bookmark resource groups.';
            throw new MigrationSqlException(
                "SQL execution failure in migration [{$this->getVersion()}] (" . static::class . "): {$errMsg}",
                $this->getVersion(),
                static::class,
                $duplicateQuery,
                $errMsg
            );
        }

        if (!empty($duplicates)) {
            $duplicateDetails = [];
            foreach ($duplicates as $dup) {
                $duplicateDetails[] = sprintf(
                    "Student #%s, Lesson #%s, Reference '%s:%s' (%s records: IDs %s)",
                    (string) ($dup['student_id'] ?? ''),
                    (string) ($dup['lesson_id'] ?? ''),
                    (string) ($dup['reference_type'] ?? ''),
                    (string) ($dup['source_id'] ?? ''),
                    (string) ($dup['cnt'] ?? ''),
                    (string) ($dup['bookmark_ids'] ?? '')
                );
            }
            $errMsg = "Cannot apply unique index 'uq_student_lesson_resource' on `{$table}`: Found "
                . count($duplicates) . " conflicting canonical bookmark group(s):\n"
                . implode("\n", $duplicateDetails) . "\n"
                . "Conflicting bookmark rows must be audited and resolved explicitly. Silent deletion, merging, or relabeling of student bookmarks is strictly prohibited.";
            throw new MigrationSqlException(
                $errMsg,
                $this->getVersion(),
                static::class,
                $duplicateQuery,
                $errMsg
            );
        }

        // 5. Ensure uq_student_lesson_resource exists with the exact unique definition.
        if (!$this->hasIndex($table, 'uq_student_lesson_resource')) {
            $this->addIndexIfNotExists(
                'cnm_lesson_bookmarks',
                'uq_student_lesson_resource',
                'UNIQUE',
                '(`student_id`, `lesson_id`, `reference_type`, `source_id`)'
            );
        }
    }

    /**
     * Rollback migration.
     */
    public function down(): void {
        $this->dropIndexIfExists('cnm_lesson_bookmarks', 'uq_student_lesson_resource');
    }
}
