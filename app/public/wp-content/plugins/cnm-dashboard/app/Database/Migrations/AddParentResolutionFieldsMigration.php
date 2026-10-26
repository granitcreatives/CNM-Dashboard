<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.9.0:
 * Introduces explicit parent conflict resolution fields, relationship type assignment,
 * and authoritative duplicate source row referencing to cnm_identity_import_items.
 */
class AddParentResolutionFieldsMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.9.0';
    }

    protected array $requiredTables = [
        'cnm_identity_import_items',
    ];

    protected array $requiredColumns = [
        'cnm_identity_import_items' => [
            'parent_match_classification',
            'parent_conflict_reason',
            'parent_conflict_candidates_json',
            'parent_resolution_status',
            'parent_resolution_action',
            'parent_resolution_target_identity_id',
            'parent_resolution_relationship_type',
            'parent_resolution_notes',
            'authoritative_source_row_index',
            'authoritative_item_id',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_identity_import_items' => [
            'PRIMARY',
            'idx_batch_row',
            'idx_match_class',
            'idx_resolution',
            'idx_parent_match_class',
            'idx_parent_resolution',
            'idx_auth_row',
        ],
    ];

    public function up(): void {
        $tableItems = $this->prefix('cnm_identity_import_items');

        // Check table exists
        $tableExists = $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $tableItems));
        if ($tableExists !== $tableItems) {
            throw new MigrationSqlException("Table `{$tableItems}` does not exist to upgrade.");
        }

        $existingCols = $this->wpdb->get_col("SHOW COLUMNS FROM `{$tableItems}`");
        if ($existingCols === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error checking columns on {$tableItems}: " . $this->wpdb->last_error);
        }
        $existingCols = array_map('strtolower', $existingCols ?: []);

        $columnsToAdd = [
            'parent_match_classification' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_match_classification` varchar(32) DEFAULT NULL AFTER `conflict_candidates_json`",
            'parent_conflict_reason' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_conflict_reason` varchar(255) DEFAULT NULL AFTER `parent_match_classification`",
            'parent_conflict_candidates_json' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_conflict_candidates_json` longtext DEFAULT NULL AFTER `parent_conflict_reason`",
            'parent_resolution_status' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_resolution_status` varchar(32) NOT NULL DEFAULT 'pending' AFTER `resolution_notes`",
            'parent_resolution_action' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_resolution_action` varchar(32) DEFAULT NULL AFTER `parent_resolution_status`",
            'parent_resolution_target_identity_id' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_resolution_target_identity_id` bigint(20) unsigned DEFAULT NULL AFTER `parent_resolution_action`",
            'parent_resolution_relationship_type' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_resolution_relationship_type` varchar(32) DEFAULT 'parent' AFTER `parent_resolution_target_identity_id`",
            'parent_resolution_notes' => "ALTER TABLE `{$tableItems}` ADD COLUMN `parent_resolution_notes` varchar(255) DEFAULT NULL AFTER `parent_resolution_relationship_type`",
            'authoritative_source_row_index' => "ALTER TABLE `{$tableItems}` ADD COLUMN `authoritative_source_row_index` int(10) unsigned DEFAULT NULL AFTER `parent_resolution_notes`",
            'authoritative_item_id' => "ALTER TABLE `{$tableItems}` ADD COLUMN `authoritative_item_id` bigint(20) unsigned DEFAULT NULL AFTER `authoritative_source_row_index`",
        ];

        foreach ($columnsToAdd as $colName => $alterSql) {
            if (!in_array(strtolower($colName), $existingCols, true)) {
                $res = $this->executeSql($alterSql);
                if ($res === false) {
                    throw new MigrationSqlException("Failed to add column {$colName} to {$tableItems}: " . $this->wpdb->last_error);
                }
            }
        }

        // Add indexes if missing
        $existingIdxRows = $this->wpdb->get_results("SHOW INDEX FROM `{$tableItems}`", ARRAY_A) ?: [];
        $existingIndexes = array_unique(array_map(function($r) { return strtolower($r['Key_name']); }, $existingIdxRows));

        if (!in_array('idx_parent_match_class', $existingIndexes, true)) {
            $res = $this->executeSql("ALTER TABLE `{$tableItems}` ADD KEY `idx_parent_match_class` (`parent_match_classification`)");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add index idx_parent_match_class on {$tableItems}: " . $this->wpdb->last_error);
            }
        }

        if (!in_array('idx_parent_resolution', $existingIndexes, true)) {
            $res = $this->executeSql("ALTER TABLE `{$tableItems}` ADD KEY `idx_parent_resolution` (`parent_resolution_status`)");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add index idx_parent_resolution on {$tableItems}: " . $this->wpdb->last_error);
            }
        }

        if (!in_array('idx_auth_row', $existingIndexes, true)) {
            $res = $this->executeSql("ALTER TABLE `{$tableItems}` ADD KEY `idx_auth_row` (`batch_id`, `authoritative_source_row_index`)");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add index idx_auth_row on {$tableItems}: " . $this->wpdb->last_error);
            }
        }
    }

    public function down(): void {
        $tableItems = $this->prefix('cnm_identity_import_items');

        $existingIdxRows = $this->wpdb->get_results("SHOW INDEX FROM `{$tableItems}`", ARRAY_A) ?: [];
        $existingIndexes = array_unique(array_map(function($r) { return strtolower($r['Key_name']); }, $existingIdxRows));

        if (in_array('idx_auth_row', $existingIndexes, true)) {
            $this->wpdb->query("ALTER TABLE `{$tableItems}` DROP KEY `idx_auth_row`");
        }
        if (in_array('idx_parent_resolution', $existingIndexes, true)) {
            $this->wpdb->query("ALTER TABLE `{$tableItems}` DROP KEY `idx_parent_resolution`");
        }
        if (in_array('idx_parent_match_class', $existingIndexes, true)) {
            $this->wpdb->query("ALTER TABLE `{$tableItems}` DROP KEY `idx_parent_match_class`");
        }

        $existingCols = array_map('strtolower', $this->wpdb->get_col("SHOW COLUMNS FROM `{$tableItems}`") ?: []);
        $colsToDrop = [
            'authoritative_item_id',
            'authoritative_source_row_index',
            'parent_resolution_notes',
            'parent_resolution_relationship_type',
            'parent_resolution_target_identity_id',
            'parent_resolution_action',
            'parent_resolution_status',
            'parent_conflict_candidates_json',
            'parent_conflict_reason',
            'parent_match_classification',
        ];

        foreach ($colsToDrop as $c) {
            if (in_array($c, $existingCols, true)) {
                $this->wpdb->query("ALTER TABLE `{$tableItems}` DROP COLUMN `{$c}`");
            }
        }
    }
}
