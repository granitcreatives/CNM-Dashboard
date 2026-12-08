<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.34.4 — Coupons, Fee Instalments, Staged Broadcast Campaigns & Report Schedules (A06, A07, A08).
 *
 * Strictly additive and 100% repeat-safe.
 */
class AddCommerceCouponsInstalmentsAndCommsMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.34.4';
    }

    public function getDescription(): string
    {
        return 'Create coupons, fee instalments, broadcast campaigns, and scheduled report configurations tables.';
    }

    protected array $requiredTables = [
        'cnm_coupons',
        'cnm_fee_instalments',
        'cnm_broadcast_campaigns',
        'cnm_report_schedules',
    ];

    protected array $requiredIndexes = [
        'cnm_coupons' => ['PRIMARY', 'uq_coupon_code'],
        'cnm_fee_instalments' => ['PRIMARY', 'idx_student_due', 'idx_status_due'],
        'cnm_broadcast_campaigns' => ['PRIMARY', 'uq_campaign_uid', 'idx_status_sched'],
        'cnm_report_schedules' => ['PRIMARY', 'idx_report_active'],
    ];

    public function isInstalled(): bool
    {
        return $this->hasTable('cnm_coupons')
            && $this->hasTable('cnm_fee_instalments')
            && $this->hasTable('cnm_broadcast_campaigns')
            && $this->hasTable('cnm_report_schedules');
    }

    public function up(): void
    {
        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

        $tCoupons = $this->prefix('cnm_coupons');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tCoupons}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `code` varchar(40) NOT NULL,
            `title` varchar(160) NOT NULL,
            `discount_type` varchar(20) NOT NULL DEFAULT 'percent',
            `discount_value` int(10) unsigned NOT NULL DEFAULT 0,
            `max_discount_paise` int(10) unsigned DEFAULT NULL,
            `min_order_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `applicable_products_json` text DEFAULT NULL,
            `max_redemptions` int(10) unsigned DEFAULT NULL,
            `redeemed_count` int(10) unsigned NOT NULL DEFAULT 0,
            `valid_from` datetime DEFAULT NULL,
            `valid_until` datetime DEFAULT NULL,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `created_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_coupon_code` (`code`)
        ) {$charsetCollate};");

        $tInstalments = $this->prefix('cnm_fee_instalments');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tInstalments}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `student_id` bigint(20) unsigned NOT NULL,
            `order_id` bigint(20) unsigned DEFAULT NULL,
            `plan_title` varchar(180) NOT NULL,
            `instalment_no` int(10) unsigned NOT NULL DEFAULT 1,
            `total_instalments` int(10) unsigned NOT NULL DEFAULT 1,
            `amount_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `due_date` date NOT NULL,
            `status` varchar(24) NOT NULL DEFAULT 'pending',
            `paid_at` datetime DEFAULT NULL,
            `payment_reference` varchar(120) DEFAULT NULL,
            `notes` text DEFAULT NULL,
            `recorded_by` bigint(20) unsigned DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_student_due` (`student_id`, `due_date`),
            KEY `idx_status_due` (`status`, `due_date`)
        ) {$charsetCollate};");

        $tCampaigns = $this->prefix('cnm_broadcast_campaigns');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tCampaigns}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `campaign_uid` varchar(64) NOT NULL,
            `title` varchar(180) NOT NULL,
            `channel` varchar(24) NOT NULL DEFAULT 'whatsapp',
            `template_code` varchar(100) NOT NULL DEFAULT '',
            `subject` varchar(255) NOT NULL DEFAULT '',
            `body_template` text NOT NULL,
            `segment_key` varchar(64) NOT NULL DEFAULT 'all_students',
            `segment_filters_json` longtext DEFAULT NULL,
            `status` varchar(24) NOT NULL DEFAULT 'draft',
            `scheduled_at` datetime DEFAULT NULL,
            `dispatched_at` datetime DEFAULT NULL,
            `target_count` int(10) unsigned NOT NULL DEFAULT 0,
            `staged_count` int(10) unsigned NOT NULL DEFAULT 0,
            `opted_out_count` int(10) unsigned NOT NULL DEFAULT 0,
            `failed_count` int(10) unsigned NOT NULL DEFAULT 0,
            `created_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_campaign_uid` (`campaign_uid`),
            KEY `idx_status_sched` (`status`, `scheduled_at`)
        ) {$charsetCollate};");

        $tSchedules = $this->prefix('cnm_report_schedules');
        $this->executeSql("CREATE TABLE IF NOT EXISTS `{$tSchedules}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `report_type` varchar(48) NOT NULL,
            `title` varchar(160) NOT NULL,
            `cadence` varchar(24) NOT NULL DEFAULT 'weekly',
            `recipient_emails_json` text DEFAULT NULL,
            `filters_json` text DEFAULT NULL,
            `last_run_at` datetime DEFAULT NULL,
            `next_run_at` datetime DEFAULT NULL,
            `last_summary_json` longtext DEFAULT NULL,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `created_by` bigint(20) unsigned NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_report_active` (`is_active`, `next_run_at`)
        ) {$charsetCollate};");
    }

    public function down(): void
    {
        // Additive migration; preserve commerce and comms history.
    }
}
