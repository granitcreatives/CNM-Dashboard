<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.34.6 — Immutable Admin & Staff Action Audit Log (`wp_cnm_admin_audit_log`).
 *
 * Strictly additive and 100% idempotent.
 */
class AddAdminGovernanceAuditLogMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.34.6';
    }

    public function getDescription(): string
    {
        return 'Create immutable append-only wp_cnm_admin_audit_log table for Wave-2 admin/staff governance.';
    }

    protected array $requiredTables = [
        'cnm_admin_audit_log',
    ];

    protected array $requiredColumns = [
        'cnm_admin_audit_log' => [
            'audit_id',
            'actor_id',
            'actor_role',
            'action',
            'category',
            'target_type',
            'target_id',
            'summary',
            'details_json',
            'ip_address',
            'user_agent',
            'request_uri',
            'created_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_admin_audit_log' => [
            'idx_actor_created',
            'idx_action_created',
            'idx_category_created',
            'idx_target',
            'idx_created_at',
        ],
    ];

    public function isInstalled(): bool
    {
        return $this->hasTable('cnm_admin_audit_log')
            && $this->hasIndex('cnm_admin_audit_log', 'idx_actor_created')
            && $this->hasIndex('cnm_admin_audit_log', 'idx_action_created')
            && $this->hasIndex('cnm_admin_audit_log', 'idx_category_created')
            && $this->hasIndex('cnm_admin_audit_log', 'idx_target')
            && $this->hasIndex('cnm_admin_audit_log', 'idx_created_at');
    }

    public function up(): void
    {
        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $table = $this->prefix('cnm_admin_audit_log');

        $sql = "CREATE TABLE {$table} (
            audit_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            actor_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            actor_role VARCHAR(64) NOT NULL DEFAULT '',
            action VARCHAR(96) NOT NULL,
            category VARCHAR(32) NOT NULL DEFAULT 'general',
            target_type VARCHAR(48) NOT NULL DEFAULT '',
            target_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            summary VARCHAR(255) NOT NULL DEFAULT '',
            details_json LONGTEXT NULL,
            ip_address VARCHAR(64) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            request_uri VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (audit_id),
            KEY idx_actor_created (actor_id, created_at),
            KEY idx_action_created (action, created_at),
            KEY idx_category_created (category, created_at),
            KEY idx_target (target_type, target_id),
            KEY idx_created_at (created_at)
        ) {$charsetCollate};";

        $this->executeDelta($sql);
    }

    public function down(): void
    {
        // Append-only governance audit table; preserved on rollback.
    }
}
