<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;
use wpdb;

/**
 * SchemaInspector provides robust database schema inspection and postcondition verification,
 * asserting not just schema names, but column definitions (types, nullability, defaults)
 * and index definitions (uniqueness, ordered columns).
 */
class SchemaInspector {
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
    }

    /**
     * Qualify table name by applying the WordPress table prefix if not already present.
     */
    public function qualifyTableName(string $table): string {
        $prefix = $this->wpdb->prefix;
        if (!empty($prefix) && str_starts_with($table, $prefix)) {
            return $table;
        }

        // Check if table name exists as-is (e.g. wp_users when prefix was temporarily changed)
        $direct = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $table)
        );
        if (is_string($direct) && strcasecmp($direct, $table) === 0) {
            return $table;
        }

        return $prefix . $table;
    }

    /**
     * Check if a table exists.
     */
    public function tableExists(string $table): bool {
        $fullTable = $this->qualifyTableName($table);
        $result = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $fullTable)
        );
        return is_string($result) && strcasecmp($result, $fullTable) === 0;
    }

    /**
     * Check if a column exists on a table.
     */
    public function columnExists(string $table, string $column): bool {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return false;
        }

        $cols = $this->wpdb->get_col("DESCRIBE `{$fullTable}`", 0);
        if (!is_array($cols)) {
            return false;
        }

        foreach ($cols as $col) {
            if (strcasecmp($col, $column) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get detailed schema attributes for a column.
     *
     * @return array{name: string, type: string, nullable: bool, default: mixed, key: string, extra: string}|null
     */
    public function getColumnDetails(string $table, string $column): ?array {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return null;
        }

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare("SHOW FULL COLUMNS FROM `{$fullTable}` LIKE %s", $column),
            ARRAY_A
        );

        if (empty($rows)) {
            return null;
        }

        $row = $rows[0];
        return [
            'name' => $row['Field'],
            'type' => strtolower($row['Type']),
            'nullable' => (strtoupper($row['Null']) === 'YES'),
            'default' => $row['Default'],
            'key' => $row['Key'],
            'extra' => strtolower($row['Extra']),
        ];
    }

    /**
     * Normalize MySQL type definitions for compatibility across MySQL versions
     * (e.g. MySQL 8.0.17+ omits display widths for int/bigint).
     */
    public function normalizeType(string $type): string {
        $t = strtolower(trim($type));
        // Strip display widths for integer types: int(11) -> int, bigint(20) -> bigint
        $t = (string) preg_replace('/\b(smallint|mediumint|int|integer|bigint)\s*\(\d+\)/i', '$1', $t);
        // Normalize spaces
        $t = (string) preg_replace('/\s+/', ' ', $t);
        return $t;
    }

    /**
     * Check if an index exists on a table.
     */
    public function indexExists(string $table, string $indexName): bool {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return false;
        }

        $indices = $this->wpdb->get_results("SHOW INDEX FROM `{$fullTable}`", ARRAY_A);
        if (!is_array($indices)) {
            return false;
        }

        foreach ($indices as $idx) {
            if (isset($idx['Key_name']) && strcasecmp($idx['Key_name'], $indexName) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get detailed definition of an index including uniqueness and ordered columns.
     *
     * @return array{name: string, unique: bool, columns: array<string>, type: string}|null
     */
    public function getIndexDetails(string $table, string $indexName): ?array {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return null;
        }

        $rows = $this->wpdb->get_results("SHOW INDEX FROM `{$fullTable}`", ARRAY_A);
        if (!is_array($rows)) {
            return null;
        }

        $matching = [];
        foreach ($rows as $row) {
            if (isset($row['Key_name']) && strcasecmp($row['Key_name'], $indexName) === 0) {
                $matching[] = $row;
            }
        }

        if (empty($matching)) {
            return null;
        }

        usort($matching, function($a, $b) {
            return ((int) $a['Seq_in_index']) <=> ((int) $b['Seq_in_index']);
        });

        $columns = [];
        foreach ($matching as $m) {
            $columns[] = $m['Column_name'];
        }

        $isUnique = ((int) $matching[0]['Non_unique'] === 0);

        return [
            'name' => $matching[0]['Key_name'],
            'unique' => $isUnique,
            'columns' => $columns,
            'type' => $matching[0]['Index_type'] ?? 'BTREE',
        ];
    }

    /**
     * Check if a constraint (foreign key, check, or unique) exists on a table.
     */
    public function constraintExists(string $table, string $constraintName): bool {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return false;
        }

        $dbName = defined('DB_NAME') ? DB_NAME : $this->wpdb->dbname;
        $count = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s",
            $dbName,
            $fullTable,
            $constraintName
        ));

        return $count > 0;
    }

    /**
     * Get all column names for a table.
     */
    public function getColumns(string $table): array {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return [];
        }
        $cols = $this->wpdb->get_col("DESCRIBE `{$fullTable}`", 0);
        return is_array($cols) ? $cols : [];
    }

    /**
     * Get all index names for a table.
     */
    public function getIndexes(string $table): array {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            return [];
        }
        $indices = $this->wpdb->get_results("SHOW INDEX FROM `{$fullTable}`", ARRAY_A);
        if (!is_array($indices)) {
            return [];
        }
        $names = [];
        foreach ($indices as $idx) {
            if (isset($idx['Key_name']) && !in_array($idx['Key_name'], $names, true)) {
                $names[] = $idx['Key_name'];
            }
        }
        return $names;
    }

    /**
     * Assert that a table exists; throws MigrationPostconditionException if not.
     */
    public function assertTableExists(string $table, string $migrationVersion = '', string $migrationClass = ''): void {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->tableExists($fullTable)) {
            throw new MigrationPostconditionException(
                "Postcondition verification failed: Required table '{$fullTable}' was not found in the database.",
                $migrationVersion,
                $migrationClass,
                'table',
                $fullTable
            );
        }
    }

    /**
     * Assert that a column exists; throws MigrationPostconditionException if not.
     */
    public function assertColumnExists(string $table, string $column, string $migrationVersion = '', string $migrationClass = ''): void {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->columnExists($fullTable, $column)) {
            throw new MigrationPostconditionException(
                "Postcondition verification failed: Required column '{$column}' missing on table '{$fullTable}'.",
                $migrationVersion,
                $migrationClass,
                'column',
                "{$fullTable}.{$column}"
            );
        }
    }

    /**
     * Assert that a column exists AND matches the expected type, nullability, and default definition.
     *
     * @param string $table
     * @param string $column
     * @param array{type?: string, nullable?: bool, default?: mixed} $expected
     * @param string $migrationVersion
     * @param string $migrationClass
     * @return void
     * @throws MigrationPostconditionException
     */
    public function assertColumnDefinition(
        string $table,
        string $column,
        array $expected,
        string $migrationVersion = '',
        string $migrationClass = ''
    ): void {
        $fullTable = $this->qualifyTableName($table);
        $details = $this->getColumnDetails($fullTable, $column);

        if ($details === null) {
            throw new MigrationPostconditionException(
                "Postcondition verification failed: Required column '{$column}' missing on table '{$fullTable}'.",
                $migrationVersion,
                $migrationClass,
                'column',
                "{$fullTable}.{$column}"
            );
        }

        // 1. Assert Type
        if (isset($expected['type'])) {
            $actualType = $this->normalizeType($details['type']);
            $expectedType = $this->normalizeType($expected['type']);

            if ($actualType !== $expectedType) {
                throw new MigrationPostconditionException(
                    "Postcondition verification failed: Column '{$column}' on '{$fullTable}' has incompatible definition: expected type '{$expected['type']}' (normalized '{$expectedType}'), found '{$details['type']}' (normalized '{$actualType}').",
                    $migrationVersion,
                    $migrationClass,
                    'column_type',
                    "{$fullTable}.{$column}"
                );
            }
        }

        // 2. Assert Nullability
        if (array_key_exists('nullable', $expected)) {
            $expectedNullable = (bool) $expected['nullable'];
            if ($details['nullable'] !== $expectedNullable) {
                throw new MigrationPostconditionException(
                    "Postcondition verification failed: Column '{$column}' on '{$fullTable}' has incompatible nullability: expected " . ($expectedNullable ? 'NULL' : 'NOT NULL') . ", found " . ($details['nullable'] ? 'NULL' : 'NOT NULL') . ".",
                    $migrationVersion,
                    $migrationClass,
                    'column_nullability',
                    "{$fullTable}.{$column}"
                );
            }
        }

        // 3. Assert Default
        if (array_key_exists('default', $expected)) {
            $expectedDefault = $expected['default'];
            $matches = false;

            if ($expectedDefault === null && $details['default'] === null) {
                $matches = true;
            } elseif ($expectedDefault !== null && $details['default'] !== null && (string) $expectedDefault === (string) $details['default']) {
                $matches = true;
            }

            if (!$matches) {
                throw new MigrationPostconditionException(
                    "Postcondition verification failed: Column '{$column}' on '{$fullTable}' has incompatible default: expected " . var_export($expectedDefault, true) . ", found " . var_export($details['default'], true) . ".",
                    $migrationVersion,
                    $migrationClass,
                    'column_default',
                    "{$fullTable}.{$column}"
                );
            }
        }
    }

    /**
     * Assert that an index exists; throws MigrationPostconditionException if not.
     */
    public function assertIndexExists(string $table, string $indexName, string $migrationVersion = '', string $migrationClass = ''): void {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->indexExists($fullTable, $indexName)) {
            throw new MigrationPostconditionException(
                "Postcondition verification failed: Required index '{$indexName}' missing on table '{$fullTable}'.",
                $migrationVersion,
                $migrationClass,
                'index',
                "{$fullTable}.{$indexName}"
            );
        }
    }

    /**
     * Assert that an index exists AND satisfies uniqueness and ordered columns requirements.
     *
     * @param string $table
     * @param string $indexName
     * @param array{unique?: bool, columns?: array<string>} $expected
     * @param string $migrationVersion
     * @param string $migrationClass
     * @return void
     * @throws MigrationPostconditionException
     */
    public function assertIndexDefinition(
        string $table,
        string $indexName,
        array $expected,
        string $migrationVersion = '',
        string $migrationClass = ''
    ): void {
        $fullTable = $this->qualifyTableName($table);
        $details = $this->getIndexDetails($fullTable, $indexName);

        if ($details === null) {
            throw new MigrationPostconditionException(
                "Postcondition verification failed: Required index '{$indexName}' missing on table '{$fullTable}'.",
                $migrationVersion,
                $migrationClass,
                'index',
                "{$fullTable}.{$indexName}"
            );
        }

        // 1. Assert Uniqueness
        if (array_key_exists('unique', $expected)) {
            $expectedUnique = (bool) $expected['unique'];
            if ($details['unique'] !== $expectedUnique) {
                throw new MigrationPostconditionException(
                    "Postcondition verification failed: Index '{$indexName}' on '{$fullTable}' has incompatible uniqueness: expected " . ($expectedUnique ? 'UNIQUE' : 'NON-UNIQUE') . ", found " . ($details['unique'] ? 'UNIQUE' : 'NON-UNIQUE') . ".",
                    $migrationVersion,
                    $migrationClass,
                    'index_uniqueness',
                    "{$fullTable}.{$indexName}"
                );
            }
        }

        // 2. Assert Ordered Columns
        if (isset($expected['columns'])) {
            $expectedColumns = array_values((array) $expected['columns']);
            $actualColumns = array_values($details['columns']);

            if ($actualColumns !== $expectedColumns) {
                throw new MigrationPostconditionException(
                    "Postcondition verification failed: Index '{$indexName}' on '{$fullTable}' has incompatible ordered columns: expected [" . implode(', ', $expectedColumns) . "], found [" . implode(', ', $actualColumns) . "].",
                    $migrationVersion,
                    $migrationClass,
                    'index_columns',
                    "{$fullTable}.{$indexName}"
                );
            }
        }
    }

    /**
     * Assert that a constraint exists; throws MigrationPostconditionException if not.
     */
    public function assertConstraintExists(string $table, string $constraintName, string $migrationVersion = '', string $migrationClass = ''): void {
        $fullTable = $this->qualifyTableName($table);
        if (!$this->constraintExists($fullTable, $constraintName)) {
            throw new MigrationPostconditionException(
                "Postcondition verification failed: Required constraint '{$constraintName}' missing on table '{$fullTable}'.",
                $migrationVersion,
                $migrationClass,
                'constraint',
                "{$fullTable}.{$constraintName}"
            );
        }
    }
}
