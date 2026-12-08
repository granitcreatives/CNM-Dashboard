<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.34.3 — Doubt SLA, Priority, Auto-Routing, Escalation & Assignment Audit (A05).
 *
 * Strictly additive and 100% repeat-safe.
 */
class AddDoubtSlaAndEscalationMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.34.3';
    }

    public function getDescription(): string
    {
        return 'Add doubt SLA target/breach fields, priority, escalation tracking, routing rules, and assignment audit table.';
    }

    protected array $requiredTables = [
        'cnm_doubts',
        'cnm_doubt_routing_rules',
        'cnm_doubt_assignment_audit',
    ];

    protected array $requiredColumns = [
        'cnm_doubts' => [
            'priority',
            'sla_target_hours',
            'sla_due_at',
            'sla_breached',
            'escalated_at',
            'escalation_level',
            'assigned_by',
            'assigned_at',
            'first_response_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_doubts' => [
            'idx_doubt_sla',
            'idx_doubt_priority',
        ],
        'cnm_doubt_routing_rules' => [
            'PRIMARY',
            'uq_subject_rule',
        ],
        'cnm_doubt_assignment_audit' => [
            'PRIMARY',
            'idx_audit_doubt',
            'idx_audit_created',
        ],
    ];

    public function isInstalled(): bool
    {
        return $this->hasTable('cnm_doubt_routing_rules')
            && $this->hasTable('cnm_doubt_assignment_audit')
            && $this->hasColumn('cnm_doubts', 'sla_due_at')
            && $this->hasColumn('cnm_doubts', 'sla_breached')
            && $this->hasColumn('cnm_doubts', 'assigned_by')
            && $this->hasIndex('cnm_doubts', 'idx_doubt_sla');
    }

    public function up(): void
    {
        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

        $this->addColumnIfNotExists('cnm_doubts', 'priority', "varchar(16) NOT NULL DEFAULT 'normal'");
        $this->addColumnIfNotExists('cnm_doubts', 'sla_target_hours', 'int(10) unsigned NOT NULL DEFAULT 24');
        $this->addColumnIfNotExists('cnm_doubts', 'sla_due_at', 'datetime DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_doubts', 'sla_breached', 'tinyint(1) NOT NULL DEFAULT 0');
        $this->addColumnIfNotExists('cnm_doubts', 'escalated_at', 'datetime DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_doubts', 'escalation_level', 'tinyint(3) unsigned NOT NULL DEFAULT 0');
        $this->addColumnIfNotExists('cnm_doubts', 'assigned_by', 'bigint(20) unsigned DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_doubts', 'assigned_at', 'datetime DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_doubts', 'first_response_at', 'datetime DEFAULT NULL');

        $this->addIndexIfNotExists('cnm_doubts', 'idx_doubt_sla', 'INDEX', '(status, sla_breached, sla_due_at)');
        $this->addIndexIfNotExists('cnm_doubts', 'idx_doubt_priority', 'INDEX', '(priority, status)');

        $tRules = $this->prefix('cnm_doubt_routing_rules');
        $sqlRules = "CREATE TABLE IF NOT EXISTS `{$tRules}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `subject_name` varchar(100) NOT NULL,
            `default_tutor_id` bigint(20) unsigned DEFAULT NULL,
            `escalation_tutor_id` bigint(20) unsigned DEFAULT NULL,
            `sla_target_hours` int(10) unsigned NOT NULL DEFAULT 24,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `updated_by` bigint(20) unsigned DEFAULT NULL,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_subject_rule` (`subject_name`)
        ) {$charsetCollate};";
        $this->executeSql($sqlRules);

        $tAudit = $this->prefix('cnm_doubt_assignment_audit');
        $sqlAudit = "CREATE TABLE IF NOT EXISTS `{$tAudit}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `doubt_id` bigint(20) unsigned NOT NULL,
            `previous_tutor_id` bigint(20) unsigned DEFAULT NULL,
            `new_tutor_id` bigint(20) unsigned DEFAULT NULL,
            `assigned_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `action_type` varchar(32) NOT NULL DEFAULT 'manual_assign',
            `reason` varchar(255) NOT NULL DEFAULT '',
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_audit_doubt` (`doubt_id`),
            KEY `idx_audit_created` (`created_at`)
        ) {$charsetCollate};";
        $this->executeSql($sqlAudit);

        // Backfill sla_due_at once for existing open/reopened doubts lacking it
        $tDoubts = $this->prefix('cnm_doubts');
        $this->executeSql(
            "UPDATE `{$tDoubts}` SET `sla_due_at` = DATE_ADD(`created_at`, INTERVAL `sla_target_hours` HOUR) WHERE `sla_due_at` IS NULL"
        );
    }

    public function down(): void
    {
        // Additive migration; preserve audit and SLA data.
    }
}
