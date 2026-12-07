<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.28.0:
 * Adds India DPDP Act 2023 consent/privacy tables and Indian GST tax invoice/credit-note ledger:
 * - wp_cnm_consent_ledger
 * - wp_cnm_parental_consents
 * - wp_cnm_gst_invoices
 * - wp_cnm_privacy_requests
 *
 * Strictly additive; zero mutations to existing academic tables or protected rows.
 */
class AddLegalDpdpAndGstInvoiceTablesMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.28.0';
    }

    public function getDescription(): string
    {
        return 'Create DPDP consent ledger, verifiable parental consents, Indian GST invoices/credit notes, and privacy request tables.';
    }

    protected array $requiredTables = [
        'cnm_consent_ledger',
        'cnm_parental_consents',
        'cnm_gst_invoices',
        'cnm_privacy_requests',
    ];

    protected array $requiredIndexes = [
        'cnm_consent_ledger' => [
            'PRIMARY',
            'idx_user_consent',
            'idx_created_at',
        ],
        'cnm_parental_consents' => [
            'PRIMARY',
            'uq_token_hash',
            'idx_student_status',
            'idx_expires_at',
        ],
        'cnm_gst_invoices' => [
            'PRIMARY',
            'uq_invoice_number',
            'idx_order_id',
            'idx_order_number',
            'idx_payer_user_id',
            'idx_beneficiary_student_id',
            'idx_document_type',
        ],
        'cnm_privacy_requests' => [
            'PRIMARY',
            'idx_user_type_status',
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

        $tConsent  = $this->prefix('cnm_consent_ledger');
        $tParental = $this->prefix('cnm_parental_consents');
        $tInvoices = $this->prefix('cnm_gst_invoices');
        $tPrivacy  = $this->prefix('cnm_privacy_requests');

        $sqlConsent = "CREATE TABLE IF NOT EXISTS `{$tConsent}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `user_id` bigint(20) unsigned NOT NULL,
            `consent_type` varchar(64) NOT NULL,
            `policy_version` varchar(32) NOT NULL,
            `accepted` tinyint(1) NOT NULL DEFAULT 1,
            `ip_hash` char(64) DEFAULT NULL,
            `user_agent_hash` char(64) DEFAULT NULL,
            `metadata_json` longtext DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_user_consent` (`user_id`, `consent_type`),
            KEY `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB {$charsetCollate};";

        $sqlParental = "CREATE TABLE IF NOT EXISTS `{$tParental}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `student_id` bigint(20) unsigned NOT NULL,
            `student_dob` date NOT NULL,
            `guardian_name` varchar(120) NOT NULL,
            `guardian_email` varchar(190) NOT NULL,
            `guardian_phone` varchar(32) DEFAULT NULL,
            `token_hash` char(64) NOT NULL,
            `status` varchar(24) NOT NULL DEFAULT 'pending',
            `verified_at` datetime DEFAULT NULL,
            `expires_at` datetime NOT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_token_hash` (`token_hash`),
            KEY `idx_student_status` (`student_id`, `status`),
            KEY `idx_expires_at` (`expires_at`)
        ) ENGINE=InnoDB {$charsetCollate};";

        $sqlInvoices = "CREATE TABLE IF NOT EXISTS `{$tInvoices}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `invoice_number` varchar(64) NOT NULL,
            `document_type` varchar(24) NOT NULL DEFAULT 'tax_invoice',
            `order_id` bigint(20) unsigned NOT NULL,
            `order_number` varchar(64) NOT NULL,
            `payer_user_id` bigint(20) unsigned NOT NULL,
            `beneficiary_student_id` bigint(20) unsigned NOT NULL,
            `buyer_name` varchar(190) NOT NULL,
            `buyer_state` varchar(64) NOT NULL DEFAULT 'Maharashtra',
            `buyer_gstin` varchar(20) DEFAULT NULL,
            `sac_code` varchar(16) NOT NULL DEFAULT '999293',
            `taxable_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `cgst_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `sgst_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `igst_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `total_paise` int(10) unsigned NOT NULL DEFAULT 0,
            `currency` char(3) NOT NULL DEFAULT 'INR',
            `gst_rate_bps` int(10) unsigned NOT NULL DEFAULT 1800,
            `issued_at` datetime NOT NULL,
            `reference_invoice_number` varchar(64) DEFAULT NULL,
            `payload_json` longtext DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_invoice_number` (`invoice_number`),
            KEY `idx_order_id` (`order_id`),
            KEY `idx_order_number` (`order_number`),
            KEY `idx_payer_user_id` (`payer_user_id`),
            KEY `idx_beneficiary_student_id` (`beneficiary_student_id`),
            KEY `idx_document_type` (`document_type`)
        ) ENGINE=InnoDB {$charsetCollate};";

        $sqlPrivacy = "CREATE TABLE IF NOT EXISTS `{$tPrivacy}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `user_id` bigint(20) unsigned NOT NULL,
            `request_type` varchar(24) NOT NULL,
            `status` varchar(24) NOT NULL DEFAULT 'pending',
            `notes` text DEFAULT NULL,
            `processed_at` datetime DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_user_type_status` (`user_id`, `request_type`, `status`)
        ) ENGINE=InnoDB {$charsetCollate};";

        $this->executeSql($sqlConsent);
        $this->executeSql($sqlParental);
        $this->executeSql($sqlInvoices);
        $this->executeSql($sqlPrivacy);
    }

    public function down(): void
    {
        // Additive compliance & statutory tax ledger migration; preserve legal/audit tables on rollback.
    }
}
