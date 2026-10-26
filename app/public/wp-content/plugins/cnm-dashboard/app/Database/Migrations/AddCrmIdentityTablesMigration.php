<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.8.0:
 * Introduces CNM Unified Identity Architecture, CRM Lead and Existing Student Mappings,
 * Parent-Student Relationship Mappings, and CRM Import Batch Tracking.
 */
class AddCrmIdentityTablesMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.8.0';
    }

    protected array $requiredTables = [
        'cnm_identities',
        'cnm_identity_relationships',
        'cnm_identity_import_batches',
        'cnm_identity_import_items',
    ];

    protected array $requiredIndexes = [
        'cnm_identities' => [
            'PRIMARY',
            'uq_unified_id',
            'uq_wp_user_id',
            'idx_email',
            'idx_phone',
            'idx_lead_id',
            'idx_type_status',
        ],
        'cnm_identity_relationships' => [
            'PRIMARY',
            'uq_parent_student',
            'idx_student_parent',
        ],
        'cnm_identity_import_batches' => [
            'PRIMARY',
            'uq_batch_uid',
            'idx_file_hash',
            'idx_status',
        ],
        'cnm_identity_import_items' => [
            'PRIMARY',
            'idx_batch_row',
            'idx_match_class',
            'idx_resolution',
        ],
    ];

    public function up(): void {
        $tableIdentities = $this->prefix('cnm_identities');
        $tableRelationships = $this->prefix('cnm_identity_relationships');
        $tableBatches = $this->prefix('cnm_identity_import_batches');
        $tableItems = $this->prefix('cnm_identity_import_items');
        $charsetCollate = $this->wpdb->get_charset_collate();

        // 1. Table wp_cnm_identities
        $sqlIdentities = "CREATE TABLE IF NOT EXISTS `{$tableIdentities}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `unified_id` varchar(64) NOT NULL,
            `wp_user_id` bigint(20) unsigned DEFAULT NULL,
            `identity_type` varchar(32) NOT NULL DEFAULT 'student',
            `status` varchar(32) NOT NULL DEFAULT 'lead',
            `first_name` varchar(128) NOT NULL DEFAULT '',
            `last_name` varchar(128) NOT NULL DEFAULT '',
            `display_name` varchar(255) NOT NULL DEFAULT '',
            `email` varchar(191) DEFAULT NULL,
            `phone` varchar(32) DEFAULT NULL,
            `secondary_phone` varchar(32) DEFAULT NULL,
            `lead_id` varchar(64) DEFAULT NULL,
            `source` varchar(64) NOT NULL DEFAULT 'crm_import',
            `metadata_json` longtext DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_unified_id` (`unified_id`),
            UNIQUE KEY `uq_wp_user_id` (`wp_user_id`),
            KEY `idx_email` (`email`),
            KEY `idx_phone` (`phone`),
            KEY `idx_lead_id` (`lead_id`),
            KEY `idx_type_status` (`identity_type`, `status`)
        ) {$charsetCollate};";

        $res1 = $this->executeSql($sqlIdentities);
        if ($res1 === false) {
            throw new MigrationSqlException("Failed to create `{$tableIdentities}`: " . $this->wpdb->last_error);
        }

        // 2. Table wp_cnm_identity_relationships
        $sqlRelationships = "CREATE TABLE IF NOT EXISTS `{$tableRelationships}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `parent_identity_id` bigint(20) unsigned NOT NULL,
            `student_identity_id` bigint(20) unsigned NOT NULL,
            `relationship_type` varchar(32) NOT NULL DEFAULT 'parent',
            `status` varchar(32) NOT NULL DEFAULT 'active',
            `source` varchar(64) NOT NULL DEFAULT 'crm_import',
            `metadata_json` longtext DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_parent_student` (`parent_identity_id`, `student_identity_id`),
            KEY `idx_student_parent` (`student_identity_id`)
        ) {$charsetCollate};";

        $res2 = $this->executeSql($sqlRelationships);
        if ($res2 === false) {
            throw new MigrationSqlException("Failed to create `{$tableRelationships}`: " . $this->wpdb->last_error);
        }

        // 3. Table wp_cnm_identity_import_batches
        $sqlBatches = "CREATE TABLE IF NOT EXISTS `{$tableBatches}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `batch_uid` varchar(64) NOT NULL,
            `filename` varchar(255) NOT NULL,
            `file_hash` varchar(64) NOT NULL,
            `status` varchar(32) NOT NULL DEFAULT 'preview',
            `total_rows` int(10) unsigned NOT NULL DEFAULT 0,
            `new_leads_count` int(10) unsigned NOT NULL DEFAULT 0,
            `confirmed_matches_count` int(10) unsigned NOT NULL DEFAULT 0,
            `duplicates_count` int(10) unsigned NOT NULL DEFAULT 0,
            `conflicts_count` int(10) unsigned NOT NULL DEFAULT 0,
            `ignored_count` int(10) unsigned NOT NULL DEFAULT 0,
            `imported_count` int(10) unsigned NOT NULL DEFAULT 0,
            `created_by` bigint(20) unsigned NOT NULL,
            `metadata_json` longtext DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_batch_uid` (`batch_uid`),
            KEY `idx_file_hash` (`file_hash`),
            KEY `idx_status` (`status`)
        ) {$charsetCollate};";

        $res3 = $this->executeSql($sqlBatches);
        if ($res3 === false) {
            throw new MigrationSqlException("Failed to create `{$tableBatches}`: " . $this->wpdb->last_error);
        }

        // 4. Table wp_cnm_identity_import_items (Original baseline 8.8.0 schema)
        $sqlItems = "CREATE TABLE IF NOT EXISTS `{$tableItems}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `batch_id` bigint(20) unsigned NOT NULL,
            `row_index` int(10) unsigned NOT NULL,
            `sheet_name` varchar(64) NOT NULL DEFAULT 'CRM',
            `external_lead_id` varchar(64) DEFAULT NULL,
            `student_name` varchar(255) DEFAULT NULL,
            `student_phone` varchar(32) DEFAULT NULL,
            `parent_name` varchar(255) DEFAULT NULL,
            `parent_phone` varchar(32) DEFAULT NULL,
            `raw_data_json` longtext NOT NULL,
            `match_classification` varchar(32) NOT NULL,
            `conflict_reason` varchar(255) DEFAULT NULL,
            `conflict_candidates_json` longtext DEFAULT NULL,
            `resolution_status` varchar(32) NOT NULL DEFAULT 'pending',
            `resolution_action` varchar(32) DEFAULT NULL,
            `resolution_target_identity_id` bigint(20) unsigned DEFAULT NULL,
            `resolution_target_user_id` bigint(20) unsigned DEFAULT NULL,
            `resolution_notes` varchar(255) DEFAULT NULL,
            `resolved_by` bigint(20) unsigned DEFAULT NULL,
            `resolved_at` datetime DEFAULT NULL,
            `created_identity_id` bigint(20) unsigned DEFAULT NULL,
            `created_parent_identity_id` bigint(20) unsigned DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_batch_row` (`batch_id`, `row_index`),
            KEY `idx_match_class` (`match_classification`),
            KEY `idx_resolution` (`resolution_status`)
        ) {$charsetCollate};";

        $res4 = $this->executeSql($sqlItems);
        if ($res4 === false) {
            throw new MigrationSqlException("Failed to create `{$tableItems}`: " . $this->wpdb->last_error);
        }
    }

    public function down(): void {
        $tableItems = $this->prefix('cnm_identity_import_items');
        $tableBatches = $this->prefix('cnm_identity_import_batches');
        $tableRelationships = $this->prefix('cnm_identity_relationships');
        $tableIdentities = $this->prefix('cnm_identities');

        $this->wpdb->query("DROP TABLE IF EXISTS `{$tableItems}`");
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tableBatches}`");
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tableRelationships}`");
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tableIdentities}`");
    }
}
