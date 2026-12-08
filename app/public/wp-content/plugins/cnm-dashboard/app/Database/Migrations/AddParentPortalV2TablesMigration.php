<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration 8.35.0 — Parent Portal v2 Consent-Bound Link Requests & PTM/Callback Bookings.
 *
 * Strictly additive and repeat-safe:
 * 1. `wp_cnm_parent_link_requests`: 2-step consent-bound linking requests, single-use code hashes,
 *    DPDP parental consent verification status, student approval, and bidirectional revocation audit.
 * 2. `wp_cnm_parent_ptm_bookings`: PTM & mentor callback bookings tied to `wp_cnm_staff_tasks`.
 */
class AddParentPortalV2TablesMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.35.0';
    }

    public function getDescription(): string
    {
        return 'Create parent consent-bound link request and PTM/callback booking tables for Wave-2 Parent Portal.';
    }

    protected array $requiredTables = [
        'cnm_parent_link_requests',
        'cnm_parent_ptm_bookings',
    ];

    protected array $requiredColumns = [
        'cnm_parent_link_requests' => [
            'id',
            'parent_id',
            'student_id',
            'share_code_hash',
            'share_code_prefix',
            'relationship_type',
            'status',
            'requires_dpdp_consent',
            'dpdp_consent_verified',
            'requested_at',
            'responded_at',
            'revoked_by',
            'revoked_at',
            'revoke_reason',
            'created_at',
            'updated_at',
        ],
        'cnm_parent_ptm_bookings' => [
            'id',
            'parent_id',
            'student_id',
            'mentor_id',
            'booking_type',
            'preferred_date',
            'slot_label',
            'topic',
            'notes',
            'staff_task_id',
            'status',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_parent_link_requests' => [
            'PRIMARY',
            'idx_parent_status',
            'idx_student_status',
            'idx_code_hash',
        ],
        'cnm_parent_ptm_bookings' => [
            'PRIMARY',
            'idx_parent_student',
            'idx_student_status',
        ],
    ];

    public function isInstalled(): bool
    {
        foreach ($this->requiredTables as $table) {
            $qualified = $this->prefix($table);
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $qualified)) !== $qualified) {
                return false;
            }
        }
        return true;
    }

    public function up(): void
    {
        $charsetCollate = $this->wpdb->get_charset_collate();
        if (stripos($charsetCollate, 'utf8mb4') === false) {
            $charsetCollate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        }

        $tLinks    = $this->prefix('cnm_parent_link_requests');
        $tBookings = $this->prefix('cnm_parent_ptm_bookings');

        $sqlLinks = "CREATE TABLE IF NOT EXISTS `{$tLinks}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `parent_id` bigint(20) unsigned NOT NULL,
            `student_id` bigint(20) unsigned NOT NULL,
            `share_code_hash` varchar(64) NOT NULL,
            `share_code_prefix` varchar(16) NOT NULL DEFAULT '',
            `relationship_type` varchar(50) NOT NULL DEFAULT 'Parent',
            `status` varchar(32) NOT NULL DEFAULT 'pending_student_approval',
            `requires_dpdp_consent` tinyint(1) NOT NULL DEFAULT 0,
            `dpdp_consent_verified` tinyint(1) NOT NULL DEFAULT 0,
            `requested_at` datetime NOT NULL,
            `responded_at` datetime DEFAULT NULL,
            `revoked_by` bigint(20) unsigned DEFAULT NULL,
            `revoked_at` datetime DEFAULT NULL,
            `revoke_reason` varchar(255) DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_parent_status` (`parent_id`, `status`),
            KEY `idx_student_status` (`student_id`, `status`),
            KEY `idx_code_hash` (`share_code_hash`)
        ) ENGINE=InnoDB {$charsetCollate};";

        $sqlBookings = "CREATE TABLE IF NOT EXISTS `{$tBookings}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `parent_id` bigint(20) unsigned NOT NULL,
            `student_id` bigint(20) unsigned NOT NULL,
            `mentor_id` bigint(20) unsigned DEFAULT NULL,
            `booking_type` varchar(32) NOT NULL DEFAULT 'ptm',
            `preferred_date` date DEFAULT NULL,
            `slot_label` varchar(64) NOT NULL DEFAULT '',
            `topic` varchar(190) NOT NULL DEFAULT '',
            `notes` text DEFAULT NULL,
            `staff_task_id` bigint(20) unsigned DEFAULT NULL,
            `status` varchar(32) NOT NULL DEFAULT 'requested',
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_parent_student` (`parent_id`, `student_id`),
            KEY `idx_student_status` (`student_id`, `status`)
        ) ENGINE=InnoDB {$charsetCollate};";

        if ($this->executeSql($sqlLinks) === false) {
            throw new MigrationSqlException("Failed to create {$tLinks}: " . $this->wpdb->last_error);
        }
        if ($this->executeSql($sqlBookings) === false) {
            throw new MigrationSqlException("Failed to create {$tBookings}: " . $this->wpdb->last_error);
        }
    }

    public function down(): void
    {
        $tLinks    = $this->prefix('cnm_parent_link_requests');
        $tBookings = $this->prefix('cnm_parent_ptm_bookings');
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tBookings}`");
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tLinks}`");
    }
}
