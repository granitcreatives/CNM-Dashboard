<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use wpdb;

/**
 * Normalized Entity Metadata Repository (`wp_cnm_entity_meta`, Schema 8.31.0).
 *
 * Replaces legacy per-entity `wp_options` rows (`cnm_{course|section|lesson|checkpoint}_meta_{id}`)
 * with a relational InnoDB JSON store featuring:
 * - Clean static + instance API (`get`, `set`, `delete`, `getMany`, `migrateLegacyWpOptions`)
 * - Batched `IN (...)` lookups (`getMany`) to eliminate N+1 queries in curriculum loops
 * - Transparent read-through fallback to legacy `wp_options` when a row is not yet migrated
 * - Idempotent migration + cleanup of legacy `wp_options` rows and leaked test fail-injection flags
 */
class EntityMetaRepository
{
    public const TABLE_SHORT = 'cnm_entity_meta';
    public const DEFAULT_META_KEY = 'meta';

    /**
     * Supported entity types migrated from legacy `wp_options`.
     *
     * @var array<int, string>
     */
    public const LEGACY_ENTITY_TYPES = ['course', 'section', 'lesson', 'checkpoint'];

    /**
     * Sentinel value used to distinguish a missing `wp_options` entry from an empty stored value.
     */
    protected const OPTION_MISS_SENTINEL = '__CNM_ENTITY_META_OPTION_MISS__';

    /**
     * Per-table existence memoization (only caches positive true hits so newly created tables are detected immediately).
     *
     * @var array<string, bool>
     */
    protected static array $tableExistsCache = [];

    /**
     * Optional override wpdb for isolated testing.
     */
    protected static ?wpdb $overrideWpdb = null;

    /**
     * Instance wpdb reference (matches global $wpdb by default).
     */
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
    }

    /**
     * Optionally override wpdb for static calls (pass null to restore global $wpdb).
     */
    public static function setWpdb(?wpdb $wpdb): void
    {
        self::$overrideWpdb = $wpdb;
        self::$tableExistsCache = [];
    }

    /**
     * Reset cached table existence flags (useful after DDL changes in tests).
     */
    public static function resetTableExistsCache(): void
    {
        self::$tableExistsCache = [];
    }

    /**
     * Resolve the active wpdb instance.
     */
    protected static function db(): wpdb
    {
        if (self::$overrideWpdb !== null) {
            return self::$overrideWpdb;
        }
        global $wpdb;
        return $wpdb;
    }

    /**
     * Get the fully qualified `wp_cnm_entity_meta` table name.
     */
    public static function tableName(?wpdb $db = null): string
    {
        $db = $db ?? self::db();
        return $db->prefix . self::TABLE_SHORT;
    }

    /**
     * Normalize entity type to lowercase slug (max 32 chars).
     */
    protected static function normalizeEntityType(string $entityType): string
    {
        $clean = strtolower(trim($entityType));
        $clean = (string) preg_replace('/[^a-z0-9_]/', '', $clean);
        return substr($clean, 0, 32);
    }

    /**
     * Normalize meta key (defaults to 'meta', max 64 chars).
     */
    protected static function normalizeMetaKey(string $metaKey): string
    {
        $clean = trim($metaKey);
        if ($clean === '') {
            return self::DEFAULT_META_KEY;
        }
        return substr($clean, 0, 64);
    }

    /**
     * Build the legacy `wp_options` key name for an entity.
     */
    public static function legacyOptionName(string $entityType, int $entityId): string
    {
        return "cnm_{$entityType}_meta_{$entityId}";
    }

    /**
     * Check whether `wp_cnm_entity_meta` exists in the current database.
     */
    protected static function tableExists(wpdb $db): bool
    {
        $table = self::tableName($db);
        if (!empty(self::$tableExistsCache[$table])) {
            return true;
        }

        $prevError = $db->last_error;
        $db->last_error = '';
        $found = $db->get_var($db->prepare('SHOW TABLES LIKE %s', $table));
        $exists = ($found === $table) && empty($db->last_error);
        $db->last_error = $prevError;

        if ($exists) {
            self::$tableExistsCache[$table] = true;
        }
        return $exists;
    }

    /**
     * Normalize a legacy deserialized option payload into an associative array.
     *
     * @param mixed $rawValue
     * @return array<string, mixed>|null
     */
    protected static function decodeLegacyPayload(mixed $rawValue): ?array
    {
        $unserialized = function_exists('maybe_unserialize') ? maybe_unserialize($rawValue) : $rawValue;

        if (is_array($unserialized)) {
            return $unserialized;
        }
        if (is_object($unserialized)) {
            return (array) $unserialized;
        }
        if (is_string($unserialized) && $unserialized !== '') {
            $decoded = json_decode($unserialized, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        if ($unserialized === null || $unserialized === false || $unserialized === '') {
            return null;
        }

        return ['_legacy_scalar' => $unserialized];
    }

    /**
     * Retrieve structured metadata for a single entity.
     *
     * Performs a transparent read-through fallback to legacy `wp_options`
     * (`cnm_{$entityType}_meta_{$entityId}`) if no relational row exists yet
     * and `$metaKey === 'meta'`.
     *
     * @param string               $entityType One of course|section|lesson|checkpoint
     * @param int                  $entityId   Positive entity ID
     * @param array<string, mixed> $default    Default payload when no record exists
     * @param string               $metaKey    Meta key (default: 'meta')
     * @return array<string, mixed>
     */
    public static function get(
        string $entityType,
        int $entityId,
        array $default = [],
        string $metaKey = self::DEFAULT_META_KEY
    ): array {
        $type = self::normalizeEntityType($entityType);
        if ($type === '' || $entityId <= 0) {
            return $default;
        }
        $key = self::normalizeMetaKey($metaKey);
        $db = self::db();

        if (self::tableExists($db)) {
            $table = self::tableName($db);
            $db->last_error = '';
            $row = $db->get_row($db->prepare(
                "SELECT meta_value FROM {$table} WHERE entity_type = %s AND entity_id = %d AND meta_key = %s LIMIT 1",
                $type,
                $entityId,
                $key
            ), ARRAY_A);

            if (empty($db->last_error) && is_array($row)) {
                $rawJson = $row['meta_value'] ?? null;
                if ($rawJson === null || $rawJson === '') {
                    return $default;
                }
                $decoded = json_decode((string) $rawJson, true);
                return is_array($decoded) ? $decoded : $default;
            }
        }

        // Transparent read-through fallback to legacy wp_options
        if ($key === self::DEFAULT_META_KEY && function_exists('get_option')) {
            $legacy = get_option(self::legacyOptionName($type, $entityId), self::OPTION_MISS_SENTINEL);
            if ($legacy !== self::OPTION_MISS_SENTINEL) {
                $decodedLegacy = self::decodeLegacyPayload($legacy);
                if (is_array($decodedLegacy)) {
                    return $decodedLegacy;
                }
            }
        }

        return $default;
    }

    /**
     * Batch-fetch metadata for multiple entities of the same type using a single `IN (...)` query.
     * Eliminates N+1 option/DB lookups inside curriculum loops, with batched legacy read-through fallback.
     *
     * @param string         $entityType One of course|section|lesson|checkpoint
     * @param array<int|string> $entityIds List of entity IDs
     * @param string         $metaKey    Meta key (default: 'meta')
     * @return array<int, array<string, mixed>> Map of [entity_id => meta_array]
     */
    public static function getMany(
        string $entityType,
        array $entityIds,
        string $metaKey = self::DEFAULT_META_KEY
    ): array {
        $type = self::normalizeEntityType($entityType);
        if ($type === '' || empty($entityIds)) {
            return [];
        }

        $ids = [];
        foreach ($entityIds as $rawId) {
            $intId = (int) $rawId;
            if ($intId > 0) {
                $ids[$intId] = $intId;
            }
        }
        $ids = array_values($ids);
        if (empty($ids)) {
            return [];
        }

        $key = self::normalizeMetaKey($metaKey);
        $db = self::db();
        $found = [];

        if (self::tableExists($db)) {
            $table = self::tableName($db);
            foreach (array_chunk($ids, 500) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
                $params = array_merge([$type, $key], $chunk);
                $db->last_error = '';
                $rows = $db->get_results($db->prepare(
                    "SELECT entity_id, meta_value
                     FROM {$table}
                     WHERE entity_type = %s
                       AND meta_key = %s
                       AND entity_id IN ({$placeholders})",
                    ...$params
                ), ARRAY_A);

                if (empty($db->last_error) && is_array($rows)) {
                    foreach ($rows as $row) {
                        $eid = (int) ($row['entity_id'] ?? 0);
                        if ($eid <= 0) {
                            continue;
                        }
                        $rawJson = $row['meta_value'] ?? null;
                        $decoded = ($rawJson !== null && $rawJson !== '') ? json_decode((string) $rawJson, true) : [];
                        $found[$eid] = is_array($decoded) ? $decoded : [];
                    }
                }
            }
        }

        // Batched transparent read-through fallback for any IDs not yet in wp_cnm_entity_meta
        $missingIds = array_values(array_diff($ids, array_keys($found)));
        if (!empty($missingIds) && $key === self::DEFAULT_META_KEY) {
            $legacyMap = [];
            foreach ($missingIds as $mid) {
                $legacyMap[self::legacyOptionName($type, $mid)] = $mid;
            }

            foreach (array_chunk(array_keys($legacyMap), 500) as $optChunk) {
                $placeholders = implode(',', array_fill(0, count($optChunk), '%s'));
                $db->last_error = '';
                $optRows = $db->get_results($db->prepare(
                    "SELECT option_name, option_value
                     FROM {$db->options}
                     WHERE option_name IN ({$placeholders})",
                    ...$optChunk
                ), ARRAY_A);

                if (empty($db->last_error) && is_array($optRows)) {
                    foreach ($optRows as $optRow) {
                        $optName = (string) ($optRow['option_name'] ?? '');
                        if (!isset($legacyMap[$optName])) {
                            continue;
                        }
                        $eid = $legacyMap[$optName];
                        $decodedLegacy = self::decodeLegacyPayload($optRow['option_value'] ?? null);
                        if (is_array($decodedLegacy)) {
                            $found[$eid] = $decodedLegacy;
                        }
                    }
                }
            }
        }

        // Ensure every requested ID has a deterministic array entry
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $found[$id] ?? [];
        }

        return $result;
    }

    /**
     * Upsert structured metadata for an entity into `wp_cnm_entity_meta`.
     *
     * @param string               $entityType One of course|section|lesson|checkpoint
     * @param int                  $entityId   Positive entity ID
     * @param array<string, mixed> $value      Structured payload (stored as JSON)
     * @param string               $metaKey    Meta key (default: 'meta')
     * @return bool True on successful persistence
     */
    public static function set(
        string $entityType,
        int $entityId,
        array $value,
        string $metaKey = self::DEFAULT_META_KEY
    ): bool {
        $type = self::normalizeEntityType($entityType);
        if ($type === '' || $entityId <= 0) {
            return false;
        }
        $key = self::normalizeMetaKey($metaKey);
        $db = self::db();

        if (!self::tableExists($db)) {
            // Emergency pre-migration fallback so writes before schema upgrade do not crash
            if ($key === self::DEFAULT_META_KEY && function_exists('update_option')) {
                update_option(self::legacyOptionName($type, $entityId), $value, false);
                return true;
            }
            return false;
        }

        $encoded = function_exists('wp_json_encode')
            ? wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($encoded)) {
            return false;
        }

        $now = function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
        $table = self::tableName($db);

        $db->last_error = '';
        $affected = $db->query($db->prepare(
            "INSERT INTO {$table} (entity_type, entity_id, meta_key, meta_value, updated_at)
             VALUES (%s, %d, %s, %s, %s)
             ON DUPLICATE KEY UPDATE
                 meta_value = VALUES(meta_value),
                 updated_at = VALUES(updated_at)",
            $type,
            $entityId,
            $key,
            $encoded,
            $now
        ));

        return $affected !== false && empty($db->last_error);
    }

    /**
     * Delete metadata for an entity (either a specific `meta_key` or all keys when `$metaKey === null`).
     * Also deletes any matching legacy `wp_options` row so read-through fallback cannot resurrect deleted state.
     *
     * @param string      $entityType One of course|section|lesson|checkpoint
     * @param int         $entityId   Positive entity ID
     * @param string|null $metaKey    Specific meta key, or null to delete all keys for the entity
     * @return bool
     */
    public static function delete(
        string $entityType,
        int $entityId,
        ?string $metaKey = null
    ): bool {
        $type = self::normalizeEntityType($entityType);
        if ($type === '' || $entityId <= 0) {
            return false;
        }

        $db = self::db();
        $ok = true;

        if (self::tableExists($db)) {
            $table = self::tableName($db);
            $db->last_error = '';
            if ($metaKey === null) {
                $deleted = $db->delete(
                    $table,
                    [
                        'entity_type' => $type,
                        'entity_id'   => $entityId,
                    ],
                    ['%s', '%d']
                );
            } else {
                $deleted = $db->delete(
                    $table,
                    [
                        'entity_type' => $type,
                        'entity_id'   => $entityId,
                        'meta_key'    => self::normalizeMetaKey($metaKey),
                    ],
                    ['%s', '%d', '%s']
                );
            }
            $ok = ($deleted !== false && empty($db->last_error));
        }

        if ($metaKey === null || self::normalizeMetaKey($metaKey) === self::DEFAULT_META_KEY) {
            $legacyName = self::legacyOptionName($type, $entityId);
            if (function_exists('delete_option')) {
                delete_option($legacyName);
            } else {
                $db->delete($db->options, ['option_name' => $legacyName], ['%s']);
            }
        }

        return $ok;
    }

    /**
     * Idempotently migrate all legacy entity metadata blobs from `wp_options`
     * (`cnm_lesson_meta_%`, `cnm_checkpoint_meta_%`, `cnm_section_meta_%`, `cnm_course_meta_%`)
     * into `wp_cnm_entity_meta`, optionally delete ONLY those migrated legacy `wp_options` rows,
     * and purge leaked fail-injection test option flags (`cnm_*_fail_checkpoint_%`,
     * `cnm_fail_checkpoint_%`, `cnm_test_fail_%`).
     *
     * Safe to invoke repeatedly: re-running after completion migrates 0 rows, deletes 0 rows,
     * and preserves all relational data cleanly.
     *
     * @param bool $deleteLegacy Whether to remove each migrated legacy row from `wp_options`
     * @return array{
     *     migrated: int,
     *     deleted_options: int,
     *     purged_test_flags: int,
     *     purged_flag_names: array<int, string>,
     *     remaining_legacy_options: int,
     *     by_type: array<string, int>,
     *     errors: array<int, string>
     * }
     */
    public static function migrateLegacyWpOptions(bool $deleteLegacy = true): array
    {
        $db = self::db();
        $migrated = 0;
        $deletedOptions = 0;
        $purgedTestFlags = 0;
        $purgedFlagNames = [];
        $errors = [];
        $byType = [
            'course'     => 0,
            'section'    => 0,
            'lesson'     => 0,
            'checkpoint' => 0,
        ];

        if (!self::tableExists($db)) {
            $errors[] = 'Target table ' . self::tableName($db) . ' does not exist. Run migration 8.31.0 first.';
            return [
                'migrated'                 => 0,
                'deleted_options'          => 0,
                'purged_test_flags'        => 0,
                'purged_flag_names'        => [],
                'remaining_legacy_options' => self::countLegacyEntityMetaOptions($db),
                'by_type'                  => $byType,
                'errors'                   => $errors,
            ];
        }

        // 1. Scan wp_options strictly for the 4 legacy entity meta prefixes
        $rows = $db->get_results(
            "SELECT option_name, option_value
             FROM {$db->options}
             WHERE option_name LIKE 'cnm\\_lesson\\_meta\\_%'
                OR option_name LIKE 'cnm\\_checkpoint\\_meta\\_%'
                OR option_name LIKE 'cnm\\_section\\_meta\\_%'
                OR option_name LIKE 'cnm\\_course\\_meta\\_%'
             ORDER BY option_id ASC",
            ARRAY_A
        ) ?: [];

        foreach ($rows as $row) {
            $optionName = (string) ($row['option_name'] ?? '');
            if (!preg_match('/^cnm_(course|section|lesson|checkpoint)_meta_(\d+)$/', $optionName, $m)) {
                continue;
            }

            $entityType = $m[1];
            $entityId = (int) $m[2];
            if ($entityId <= 0) {
                continue;
            }

            $payload = self::decodeLegacyPayload($row['option_value'] ?? null);
            if ($payload === null) {
                $payload = [];
            }

            $saved = self::set($entityType, $entityId, $payload, self::DEFAULT_META_KEY);
            if (!$saved) {
                $errors[] = "Failed to upsert {$entityType}#{$entityId} from option {$optionName}.";
                continue;
            }

            $migrated++;
            $byType[$entityType] = ($byType[$entityType] ?? 0) + 1;

            if ($deleteLegacy) {
                if (self::deleteWpOptionRow($db, $optionName)) {
                    $deletedOptions++;
                } else {
                    $errors[] = "Migrated {$optionName} but failed to delete legacy wp_options row.";
                }
            }
        }

        // 2. Purge leaked fail-injection test option flags (e.g. cnm_pw_fail_checkpoint_*, cnm_ss_fail_checkpoint_*, cnm_fail_checkpoint_*, cnm_test_fail_*)
        $flagRows = $db->get_col(
            "SELECT option_name
             FROM {$db->options}
             WHERE option_name LIKE 'cnm\\_%\\_fail\\_checkpoint\\_%'
                OR option_name LIKE 'cnm\\_fail\\_checkpoint\\_%'
                OR option_name LIKE 'cnm\\_test\\_fail\\_%'
             ORDER BY option_name ASC"
        ) ?: [];

        foreach ($flagRows as $flagName) {
            $flagName = (string) $flagName;
            if ($flagName === '') {
                continue;
            }
            if (self::deleteWpOptionRow($db, $flagName)) {
                $purgedTestFlags++;
                $purgedFlagNames[] = $flagName;
            } else {
                $errors[] = "Failed to purge leaked test flag option {$flagName}.";
            }
        }

        if (($deletedOptions > 0 || $purgedTestFlags > 0) && function_exists('wp_cache_delete')) {
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
        }

        return [
            'migrated'                 => $migrated,
            'deleted_options'          => $deletedOptions,
            'purged_test_flags'        => $purgedTestFlags,
            'purged_flag_names'        => $purgedFlagNames,
            'remaining_legacy_options' => self::countLegacyEntityMetaOptions($db),
            'by_type'                  => $byType,
            'errors'                   => $errors,
        ];
    }

    /**
     * Count remaining legacy entity metadata rows in `wp_options`.
     */
    public static function countLegacyEntityMetaOptions(?wpdb $db = null): int
    {
        $db = $db ?? self::db();
        return (int) $db->get_var(
            "SELECT COUNT(*)
             FROM {$db->options}
             WHERE option_name LIKE 'cnm\\_lesson\\_meta\\_%'
                OR option_name LIKE 'cnm\\_checkpoint\\_meta\\_%'
                OR option_name LIKE 'cnm\\_section\\_meta\\_%'
                OR option_name LIKE 'cnm\\_course\\_meta\\_%'"
        );
    }

    /**
     * Count remaining leaked fail-injection test option flags in `wp_options`.
     */
    public static function countLeakedTestFailOptions(?wpdb $db = null): int
    {
        $db = $db ?? self::db();
        return (int) $db->get_var(
            "SELECT COUNT(*)
             FROM {$db->options}
             WHERE option_name LIKE 'cnm\\_%\\_fail\\_checkpoint\\_%'
                OR option_name LIKE 'cnm\\_fail\\_checkpoint\\_%'
                OR option_name LIKE 'cnm\\_test\\_fail\\_%'"
        );
    }

    /**
     * Reliably delete a single `wp_options` row and clear its WordPress object cache entry.
     */
    protected static function deleteWpOptionRow(wpdb $db, string $optionName): bool
    {
        $removed = false;
        if (function_exists('delete_option')) {
            $removed = (bool) delete_option($optionName);
        }

        if (!$removed) {
            $db->last_error = '';
            $delRes = $db->delete($db->options, ['option_name' => $optionName], ['%s']);
            $removed = ($delRes !== false && empty($db->last_error));
        }

        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($optionName, 'options');
        }

        return $removed;
    }
}
