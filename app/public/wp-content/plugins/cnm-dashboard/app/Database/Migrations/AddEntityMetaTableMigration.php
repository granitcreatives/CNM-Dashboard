<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.31.0 — Normalized Entity Metadata Table (`wp_cnm_entity_meta`).
 *
 * Strictly additive and 100% repeat-safe:
 * Creates `{$wpdb->prefix}cnm_entity_meta` (InnoDB, utf8mb4) to replace legacy
 * `wp_options` entity metadata blobs (`cnm_{course|section|lesson|checkpoint}_meta_{id}`)
 * with a properly indexed relational table supporting batched `IN (...)` reads.
 */
class AddEntityMetaTableMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.31.0';
    }

    public function getDescription(): string
    {
        return 'Create normalized wp_cnm_entity_meta table for course, section, lesson, and checkpoint metadata.';
    }

    protected array $requiredTables = [
        'cnm_entity_meta',
    ];

    protected array $requiredColumns = [
        'cnm_entity_meta' => [
            'id',
            'entity_type',
            'entity_id',
            'meta_key',
            'meta_value',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_entity_meta' => [
            'uq_entity_meta',
            'idx_entity_lookup',
        ],
    ];

    protected array $requiredIndexDefinitions = [
        'cnm_entity_meta' => [
            'uq_entity_meta' => [
                'unique'  => true,
                'columns' => ['entity_type', 'entity_id', 'meta_key'],
            ],
            'idx_entity_lookup' => [
                'unique'  => false,
                'columns' => ['entity_type', 'entity_id'],
            ],
        ],
    ];

    /**
     * Quick installation check used by TableInstaller safety guards.
     */
    public function isInstalled(): bool
    {
        return $this->hasTable('cnm_entity_meta')
            && $this->hasIndex('cnm_entity_meta', 'uq_entity_meta')
            && $this->hasIndex('cnm_entity_meta', 'idx_entity_lookup');
    }

    public function up(): void
    {
        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $table = $this->prefix('cnm_entity_meta');

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            entity_type VARCHAR(32) NOT NULL,
            entity_id BIGINT(20) UNSIGNED NOT NULL,
            meta_key VARCHAR(64) NOT NULL DEFAULT 'meta',
            meta_value LONGTEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_entity_meta (entity_type, entity_id, meta_key),
            KEY idx_entity_lookup (entity_type, entity_id)
        ) {$charsetCollate};";

        $this->executeDelta($sql);

        // Idempotently ensure both required indexes exist if table pre-existed with partial indexes
        $this->ensureIndexViaInformationSchema('cnm_entity_meta', 'uq_entity_meta', '(entity_type, entity_id, meta_key)', true);
        $this->ensureIndexViaInformationSchema('cnm_entity_meta', 'idx_entity_lookup', '(entity_type, entity_id)', false);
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
        // Additive schema migration; preserve normalized entity metadata on rollback.
    }
}
