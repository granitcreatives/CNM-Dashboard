<?php
namespace CNM\Dashboard\Database;

use CNM\Dashboard\Contracts\RepositoryInterface;

/**
 * Base Abstract Repository wrapping WordPress $wpdb operations.
 */
abstract class BaseRepository implements RepositoryInterface {
    /**
     * The wpdb database instance.
     *
     * @var \wpdb
     */
    protected $db;

    /**
     * The base table name (without global prefix).
     *
     * @var string
     */
    protected string $tableName;

    /**
     * Constructor.
     */
    public function __construct() {
        global $wpdb;
        $this->db = $wpdb;
    }

    /**
     * Get the fully qualified (prefixed) table name.
     *
     * @return string
     */
    public function getTableName(): string {
        return $this->db->prefix . $this->tableName;
    }

    /**
     * Find a record by ID.
     *
     * @param int $id
     * @return object|null
     */
    public function find(int $id): ?object {
        $table = $this->getTableName();
        $primaryKey = $this->getPrimaryKey();
        
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE {$primaryKey} = %d LIMIT 1",
            $id
        );

        $result = $this->db->get_row($query);
        return $result ?: null;
    }

    /**
     * Get all records with simple criteria filters.
     *
     * @param array $criteria Key-value pairs for WHERE filters.
     * @return array
     */
    public function get(array $criteria = []): array {
        $table = $this->getTableName();
        if (empty($criteria)) {
            return $this->db->get_results("SELECT * FROM {$table}") ?: [];
        }

        $where = [];
        $values = [];
        foreach ($criteria as $column => $value) {
            $column = sanitize_key($column);
            if (is_int($value)) {
                $where[] = "{$column} = %d";
            } elseif (is_float($value)) {
                $where[] = "{$column} = %f";
            } else {
                $where[] = "{$column} = %s";
            }
            $values[] = $value;
        }

        $whereClause = implode(' AND ', $where);
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE {$whereClause}",
            ...$values
        );

        return $this->db->get_results($query) ?: [];
    }

    /**
     * Insert a new record.
     *
     * @param array $data
     * @return int|bool The insert ID on success, false on failure.
     */
    public function insert(array $data): int|bool {
        $format = $this->getFormats($data);
        $result = $this->db->insert($this->getTableName(), $data, $format);
        
        if ($result === false) {
            return false;
        }

        return $this->db->insert_id ?: true;
    }

    /**
     * Update an existing record.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function update(int $id, array $data): bool {
        $format = $this->getFormats($data);
        $primaryKey = $this->getPrimaryKey();

        $result = $this->db->update(
            $this->getTableName(),
            $data,
            [$primaryKey => $id],
            $format,
            ['%d']
        );

        return $result !== false;
    }

    /**
     * Delete a record by ID.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool {
        $primaryKey = $this->getPrimaryKey();
        $result = $this->db->delete(
            $this->getTableName(),
            [$primaryKey => $id],
            ['%d']
        );

        return $result !== false;
    }

    /**
     * Get primary key column name (defaults to 'id').
     *
     * @return string
     */
    protected function getPrimaryKey(): string {
        return 'id';
    }

    /**
     * Determine formats for $wpdb queries based on value types.
     *
     * @param array $data
     * @return array
     */
    protected function getFormats(array $data): array {
        $formats = [];
        foreach ($data as $value) {
            if (is_int($value)) {
                $formats[] = '%d';
            } elseif (is_float($value)) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }
        return $formats;
    }
}
