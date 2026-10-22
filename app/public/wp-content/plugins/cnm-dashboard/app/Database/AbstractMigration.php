<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use wpdb;

/**
 * Base AbstractMigration class providing checked SQL execution, safe recovery helpers,
 * and automated schema postcondition assertions (including definitions, uniqueness, and column order).
 */
abstract class AbstractMigration implements VerifiedMigrationInterface {
    protected wpdb $wpdb;
    protected SchemaInspector $schemaInspector;

    /**
     * List of table names required as postconditions.
     * @var array<string>
     */
    protected array $requiredTables = [];

    /**
     * Map of table name => array of required column names.
     * @var array<string, array<string>>
     */
    protected array $requiredColumns = [];

    /**
     * Map of table name => array of required index names.
     * @var array<string, array<string>>
     */
    protected array $requiredIndexes = [];

    /**
     * Map of table name => array of required constraint names.
     * @var array<string, array<string>>
     */
    protected array $requiredConstraints = [];

    /**
     * Map of table name => [ column name => [ 'type' => string, 'nullable' => bool, 'default' => mixed ] ]
     * @var array<string, array<string, array{type?: string, nullable?: bool, default?: mixed}>>
     */
    protected array $requiredColumnDefinitions = [];

    /**
     * Map of table name => [ index name => [ 'unique' => bool, 'columns' => array<string> ] ]
     * @var array<string, array<string, array{unique?: bool, columns?: array<string>}>>
     */
    protected array $requiredIndexDefinitions = [];

    public function __construct(?wpdb $wpdb = null, ?SchemaInspector $schemaInspector = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }

        $this->schemaInspector = $schemaInspector ?? new SchemaInspector($this->wpdb);
    }

    /**
     * Get the target schema version.
     */
    abstract public function getVersion(): string;

    /**
     * Execute migration forward schema updates.
     */
    abstract public function up(): void;

    /**
     * Rollback migration updates.
     */
    abstract public function down(): void;

    /**
     * Get the SchemaInspector instance.
     */
    public function getSchemaInspector(): SchemaInspector {
        return $this->schemaInspector;
    }

    /**
     * Qualify a table name with the WordPress database prefix.
     */
    public function prefix(string $table): string {
        return $this->schemaInspector->qualifyTableName($table);
    }

    /**
     * Execute an SQL statement with strict individual failure checking.
     * Clears wpdb->last_error, executes query, and throws MigrationSqlException on any error.
     *
     * @throws MigrationSqlException
     */
    public function executeSql(string $sql): mixed {
        global $EZSQL_ERROR;
        $ezsqlCountBefore = is_array($EZSQL_ERROR) ? count($EZSQL_ERROR) : 0;

        $this->wpdb->last_error = '';
        $result = $this->wpdb->query($sql);

        $hasEzError = is_array($EZSQL_ERROR) && count($EZSQL_ERROR) > $ezsqlCountBefore;
        if ($result === false || !empty($this->wpdb->last_error) || $hasEzError) {
            $errorMsg = !empty($this->wpdb->last_error)
                ? $this->wpdb->last_error
                : ($hasEzError ? $EZSQL_ERROR[count($EZSQL_ERROR) - 1]['error_str'] : 'Query returned false with unknown error');

            throw new MigrationSqlException(
                "SQL execution failure in migration [{$this->getVersion()}] (" . static::class . "): {$errorMsg}",
                $this->getVersion(),
                static::class,
                $sql,
                $errorMsg
            );
        }

        return $result;
    }

    /**
     * Alias for executeSql.
     */
    public function executeChecked(string $sql): mixed {
        return $this->executeSql($sql);
    }

    /**
     * Execute dbDelta schema definitions with checked execution on every constituent statement.
     * Prevents a subsequent successful query from masking an earlier failed query in the batch.
     *
     * @throws MigrationSqlException
     */
    /**
     * Whether execution is currently within an executeDelta() call.
     */
    protected static bool $isInDeltaScope = false;

    /**
     * Set of queries that were executed during executeDelta() as missing-table discovery probes.
     * @var array<string, bool>
     */
    protected static array $knownDeltaProbeQueries = [];

    /**
     * Check if currently within executeDelta() scope.
     */
    public static function isInDeltaScope(): bool {
        return self::$isInDeltaScope;
    }

    /**
     * Check if an error represents an expected dbDelta table discovery probe (e.g. DESCRIBE table failing because the table does not exist yet).
     *
     * Only exempts DESCRIBE / DESC / SHOW COLUMNS FROM queries failing with "table doesn't exist" within their known scope.
     * Actual CREATE/ALTER, permission, syntax, and constraint failures are strictly rejected.
     */
    public static function isExpectedDeltaProbeError(?string $query, ?string $error): bool {
        if (empty($query) || empty($error)) {
            return false;
        }

        $trimmedQuery = strtoupper(trim($query));
        $lowerError = strtolower($error);

        // Only discovery probes: DESCRIBE <table>, DESC <table>, SHOW COLUMNS FROM <table>
        $isDiscoveryProbe = str_starts_with($trimmedQuery, 'DESCRIBE ')
            || str_starts_with($trimmedQuery, 'DESC ')
            || str_starts_with($trimmedQuery, 'SHOW COLUMNS FROM ');

        if (!$isDiscoveryProbe) {
            return false;
        }

        // Only missing-table errors (e.g. "Table '...' doesn't exist" - MySQL error 1146)
        $isMissingTable = str_contains($lowerError, "doesn't exist")
            || str_contains($lowerError, 'does not exist');

        if (!$isMissingTable) {
            return false;
        }

        // Must be within known dbDelta scope or recorded during dbDelta execution
        return self::$isInDeltaScope || isset(self::$knownDeltaProbeQueries[$query]);
    }

    /**
     * Mark a query as a known delta discovery probe.
     */
    public static function markDeltaProbeQuery(string $query): void {
        self::$knownDeltaProbeQueries[$query] = true;
    }

    /**
     * Reset known delta discovery probes cache.
     */
    public static function resetDeltaProbeScope(): void {
        self::$isInDeltaScope = false;
        self::$knownDeltaProbeQueries = [];
    }

    /**
     * Execute dbDelta schema definitions with checked execution on every constituent statement.
     * Prevents a subsequent successful query from masking an earlier failed query in the batch.
     *
     * @throws MigrationSqlException
     */
    public function executeDelta(string ...$sqls): array {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        global $EZSQL_ERROR;
        $ezsqlCountBefore = is_array($EZSQL_ERROR) ? count($EZSQL_ERROR) : 0;
        $capturedErrors = [];

        self::$isInDeltaScope = true;

        // Intercept query-level failures before subsequent queries reset $wpdb->last_error
        $filter = function($query) use (&$capturedErrors) {
            if (!empty($this->wpdb->last_error)) {
                $lastQuery = $this->wpdb->last_query ?: '';
                $lastError = $this->wpdb->last_error;
                if (self::isExpectedDeltaProbeError($lastQuery, $lastError)) {
                    self::markDeltaProbeQuery($lastQuery);
                } else {
                    $capturedErrors[] = [
                        'query' => $lastQuery,
                        'error' => $lastError,
                    ];
                }
            }
            return $query;
        };

        add_filter('query', $filter);

        try {
            $this->wpdb->last_error = '';
            $results = [];

            foreach ($sqls as $sql) {
                $deltaRes = dbDelta($sql);
                if (is_array($deltaRes)) {
                    $results = array_merge($results, $deltaRes);
                }
            }

            // Check if the final query failed
            if (!empty($this->wpdb->last_error)) {
                $lastQuery = $this->wpdb->last_query ?: '';
                $lastError = $this->wpdb->last_error;
                if (self::isExpectedDeltaProbeError($lastQuery, $lastError)) {
                    self::markDeltaProbeQuery($lastQuery);
                } else {
                    $capturedErrors[] = [
                        'query' => $lastQuery,
                        'error' => $lastError,
                    ];
                }
            }

            // Check if any errors were appended to EZSQL_ERROR
            if (is_array($EZSQL_ERROR) && count($EZSQL_ERROR) > $ezsqlCountBefore) {
                for ($i = $ezsqlCountBefore; $i < count($EZSQL_ERROR); $i++) {
                    $entry = $EZSQL_ERROR[$i];
                    $entryQuery = $entry['query'] ?? 'unknown';
                    $entryError = $entry['error_str'] ?? 'unknown';
                    if (self::isExpectedDeltaProbeError($entryQuery, $entryError)) {
                        self::markDeltaProbeQuery($entryQuery);
                    } else {
                        $capturedErrors[] = [
                            'query' => $entryQuery,
                            'error' => $entryError,
                        ];
                    }
                }
            }

            if (!empty($capturedErrors)) {
                $firstError = $capturedErrors[0];
                throw new MigrationSqlException(
                    "dbDelta constituent statement failure in migration [{$this->getVersion()}] (" . static::class . "): {$firstError['error']} for query: {$firstError['query']}",
                    $this->getVersion(),
                    static::class,
                    $firstError['query'],
                    $firstError['error']
                );
            }

            return $results;
        } finally {
            self::$isInDeltaScope = false;
            remove_filter('query', $filter);
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Schema Inspection & Safe Recovery Helpers (MySQL DDL Implicit Commit Safe)
    // ──────────────────────────────────────────────────────────────────────────

    public function hasTable(string $table): bool {
        return $this->schemaInspector->tableExists($table);
    }

    public function hasColumn(string $table, string $column): bool {
        return $this->schemaInspector->columnExists($table, $column);
    }

    public function hasIndex(string $table, string $indexName): bool {
        return $this->schemaInspector->indexExists($table, $indexName);
    }

    public function hasConstraint(string $table, string $constraintName): bool {
        return $this->schemaInspector->constraintExists($table, $constraintName);
    }

    /**
     * Add a column if it does not already exist.
     * Prevents duplicate column errors during migration retry after partial execution.
     *
     * @return bool True if added, false if already existed (safe no-op).
     */
    public function addColumnIfNotExists(string $table, string $column, string $definition): bool {
        $fullTable = $this->schemaInspector->qualifyTableName($table);
        if ($this->hasColumn($fullTable, $column)) {
            return false;
        }

        $sql = "ALTER TABLE `{$fullTable}` ADD COLUMN `{$column}` {$definition};";
        $this->executeSql($sql);
        return true;
    }

    /**
     * Drop a column if it exists.
     *
     * @return bool True if dropped, false if did not exist.
     */
    public function dropColumnIfExists(string $table, string $column): bool {
        $fullTable = $this->schemaInspector->qualifyTableName($table);
        if (!$this->hasColumn($fullTable, $column)) {
            return false;
        }

        $sql = "ALTER TABLE `{$fullTable}` DROP COLUMN `{$column}`;";
        $this->executeSql($sql);
        return true;
    }

    /**
     * Add an index if it does not already exist.
     * Prevents duplicate key errors during migration retry after partial execution.
     *
     * @return bool True if added, false if already existed.
     */
    public function addIndexIfNotExists(string $table, string $indexName, string $indexType = 'INDEX', string $columns = ''): bool {
        $fullTable = $this->schemaInspector->qualifyTableName($table);
        if ($this->hasIndex($fullTable, $indexName)) {
            return false;
        }

        $trimmedCols = trim($columns);
        if (!empty($trimmedCols)) {
            $colsSql = (str_starts_with($trimmedCols, '(') && str_ends_with($trimmedCols, ')'))
                ? $trimmedCols
                : "({$trimmedCols})";
        } else {
            $colsSql = "(`{$indexName}`)";
        }

        $typeSql = strtoupper(trim($indexType)) === 'UNIQUE' ? 'UNIQUE INDEX' : 'INDEX';
        $sql = "ALTER TABLE `{$fullTable}` ADD {$typeSql} `{$indexName}` {$colsSql};";
        $this->executeSql($sql);
        return true;
    }

    /**
     * Drop an index if it exists.
     *
     * @return bool True if dropped, false if did not exist.
     */
    public function dropIndexIfExists(string $table, string $indexName): bool {
        $fullTable = $this->schemaInspector->qualifyTableName($table);
        if (!$this->hasIndex($fullTable, $indexName)) {
            return false;
        }

        $sql = "ALTER TABLE `{$fullTable}` DROP INDEX `{$indexName}`;";
        $this->executeSql($sql);
        return true;
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Postcondition Verification
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Assert all configured and declared schema postconditions.
     *
     * @throws \CNM\Dashboard\Database\Exceptions\MigrationPostconditionException
     */
    public function assertPostconditions(): void {
        $version = $this->getVersion();
        $class = static::class;

        // 1. Assert required tables
        foreach ($this->requiredTables as $table) {
            $this->schemaInspector->assertTableExists($table, $version, $class);
        }

        // 2. Assert required columns
        foreach ($this->requiredColumns as $table => $columns) {
            foreach ($columns as $column) {
                $this->schemaInspector->assertColumnExists($table, $column, $version, $class);
            }
        }

        // 3. Assert required column definitions (type, nullability, default)
        foreach ($this->requiredColumnDefinitions as $table => $columns) {
            foreach ($columns as $column => $definition) {
                $this->schemaInspector->assertColumnDefinition($table, $column, $definition, $version, $class);
            }
        }

        // 4. Assert required indexes
        foreach ($this->requiredIndexes as $table => $indexes) {
            foreach ($indexes as $index) {
                $this->schemaInspector->assertIndexExists($table, $index, $version, $class);
            }
        }

        // 5. Assert required index definitions (uniqueness, ordered columns)
        foreach ($this->requiredIndexDefinitions as $table => $indexes) {
            foreach ($indexes as $index => $definition) {
                $this->schemaInspector->assertIndexDefinition($table, $index, $definition, $version, $class);
            }
        }

        // 6. Assert required constraints
        foreach ($this->requiredConstraints as $table => $constraints) {
            foreach ($constraints as $constraint) {
                $this->schemaInspector->assertConstraintExists($table, $constraint, $version, $class);
            }
        }
    }
}
