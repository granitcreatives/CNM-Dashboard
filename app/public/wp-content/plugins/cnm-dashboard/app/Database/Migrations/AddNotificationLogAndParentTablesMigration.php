<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.30.0 — Notification Logs, Parent Weekly Digests & Secondary Index Hardening.
 *
 * Strictly additive and 100% repeat-safe:
 * 1. Creates `wp_cnm_notification_logs` (InnoDB, utf8mb4) for multi-channel delivery tracking
 *    (in_app, email, whatsapp) with composite indexes on (user_id, created_at) and (channel, status).
 * 2. Creates `wp_cnm_parent_digests` (InnoDB, utf8mb4) for weekly parent digest snapshots
 *    with UNIQUE (parent_id, student_id, week_start_date).
 * 3. Adds additive optional metadata columns (`type`, `action_url`) to `wp_cnm_notifications`
 *    without altering existing columns (`notification_id`, `recipient_id`, `title`, `content`, `status`, `created_at`).
 * 4. Idempotently adds the 6 missing secondary indexes identified in M2 by checking
 *    `information_schema.STATISTICS` before `ALTER TABLE ... ADD INDEX`.
 */
class AddNotificationLogAndParentTablesMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.30.0';
    }

    public function getDescription(): string
    {
        return 'Create notification logs and parent weekly digests tables, plus add 6 missing secondary indexes on core student/notification tables.';
    }

    protected array $requiredTables = [
        'cnm_notification_logs',
        'cnm_parent_digests',
    ];

    protected array $requiredColumns = [
        'cnm_notification_logs' => [
            'id',
            'user_id',
            'channel',
            'event_type',
            'recipient_target',
            'template_code',
            'status',
            'provider',
            'provider_message_id',
            'payload_json',
            'error_message',
            'created_at',
        ],
        'cnm_parent_digests' => [
            'id',
            'parent_id',
            'student_id',
            'week_start_date',
            'summary_json',
            'delivered_channel',
            'delivered_at',
            'created_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_notification_logs' => [
            'idx_user_created',
            'idx_channel_status',
        ],
        'cnm_parent_digests' => [
            'uq_parent_student_week',
        ],
        'cnm_notifications' => [
            'idx_recipient_id',
        ],
        'cnm_goals' => [
            'idx_student_id',
        ],
        'cnm_brain_dump_logs' => [
            'idx_student_id',
        ],
        'cnm_brain_dump_aggregates' => [
            'idx_student_id',
        ],
        'cnm_daily_missions_history' => [
            'idx_student_id',
        ],
        'cnm_weakness_history' => [
            'idx_student_id',
        ],
    ];

    /**
     * Secondary indexes to add idempotently across core tables.
     *
     * @var array<int, array{table: string, index: string, column: string}>
     */
    protected const SECONDARY_INDEXES = [
        ['table' => 'cnm_notifications',          'index' => 'idx_recipient_id', 'column' => 'recipient_id'],
        ['table' => 'cnm_goals',                  'index' => 'idx_student_id',   'column' => 'student_id'],
        ['table' => 'cnm_brain_dump_logs',        'index' => 'idx_student_id',   'column' => 'student_id'],
        ['table' => 'cnm_brain_dump_aggregates',  'index' => 'idx_student_id',   'column' => 'student_id'],
        ['table' => 'cnm_daily_missions_history', 'index' => 'idx_student_id',   'column' => 'student_id'],
        ['table' => 'cnm_weakness_history',       'index' => 'idx_student_id',   'column' => 'student_id'],
    ];

    public function up(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $tLogs    = $this->prefix('cnm_notification_logs');
        $tDigests = $this->prefix('cnm_parent_digests');

        // 1. Create wp_cnm_notification_logs
        $sqlLogs = "CREATE TABLE {$tLogs} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            channel VARCHAR(24) NOT NULL DEFAULT 'in_app',
            event_type VARCHAR(100) NOT NULL DEFAULT 'general',
            recipient_target VARCHAR(255) NOT NULL DEFAULT '',
            template_code VARCHAR(100) NOT NULL DEFAULT '',
            status VARCHAR(24) NOT NULL DEFAULT 'queued',
            provider VARCHAR(64) NOT NULL DEFAULT 'local',
            provider_message_id VARCHAR(191) DEFAULT NULL,
            payload_json LONGTEXT DEFAULT NULL,
            error_message TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_user_created (user_id, created_at),
            KEY idx_channel_status (channel, status)
        ) {$charsetCollate};";

        // 2. Create wp_cnm_parent_digests
        $sqlDigests = "CREATE TABLE {$tDigests} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            parent_id BIGINT(20) UNSIGNED NOT NULL,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            week_start_date DATE NOT NULL,
            summary_json LONGTEXT DEFAULT NULL,
            delivered_channel VARCHAR(32) NOT NULL DEFAULT 'in_app',
            delivered_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_parent_student_week (parent_id, student_id, week_start_date)
        ) {$charsetCollate};";

        dbDelta($sqlLogs);
        dbDelta($sqlDigests);

        // Ensure table indexes exist if tables pre-existed with partial definitions
        $this->ensureIndexViaInformationSchema('cnm_notification_logs', 'idx_user_created', '(user_id, created_at)');
        $this->ensureIndexViaInformationSchema('cnm_notification_logs', 'idx_channel_status', '(channel, status)');
        $this->ensureIndexViaInformationSchema('cnm_parent_digests', 'uq_parent_student_week', '(parent_id, student_id, week_start_date)', true);

        // 3. Add optional additive columns on wp_cnm_notifications (keeps legacy columns intact)
        if ($this->schemaInspector->tableExists('cnm_notifications')) {
            $this->addColumnIfNotExists('cnm_notifications', 'type', "VARCHAR(64) NOT NULL DEFAULT 'info' AFTER `recipient_id`");
            $this->addColumnIfNotExists('cnm_notifications', 'action_url', "VARCHAR(500) NULL DEFAULT NULL AFTER `content`");
        }

        // 4. Idempotently add the 6 missing M2 secondary indexes
        foreach (self::SECONDARY_INDEXES as $spec) {
            if (!$this->schemaInspector->tableExists($spec['table'])) {
                continue;
            }
            $this->ensureIndexViaInformationSchema(
                $spec['table'],
                $spec['index'],
                "(`{$spec['column']}`)",
                false
            );
        }
    }

    /**
     * Check information_schema.STATISTICS before executing ALTER TABLE ADD [UNIQUE] INDEX.
     * Guarantees 100% idempotency on repeat runs.
     */
    protected function ensureIndexViaInformationSchema(
        string $tableBaseName,
        string $indexName,
        string $columnsSql,
        bool $isUnique = false
    ): bool {
        $fullTable = $this->prefix($tableBaseName);
        if (!$this->schemaInspector->tableExists($fullTable)) {
            return false;
        }

        $existsCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(1) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = %s
               AND INDEX_NAME = %s",
            $fullTable,
            $indexName
        ));

        if ($existsCount > 0) {
            return false;
        }

        $indexKeyword = $isUnique ? 'UNIQUE INDEX' : 'INDEX';
        $this->executeSql("ALTER TABLE `{$fullTable}` ADD {$indexKeyword} `{$indexName}` {$columnsSql};");
        return true;
    }

    public function down(): void
    {
        // Additive schema migration; preserve notification history, parent digests, and secondary indexes on rollback.
    }
}
