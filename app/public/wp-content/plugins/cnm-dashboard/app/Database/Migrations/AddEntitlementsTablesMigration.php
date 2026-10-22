<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Authoritative Entitlement tables:
 * - wp_cnm_entitlements: Product & resource entitlements, validity windows, status and sources
 * - wp_cnm_entitlement_audit_log: Immutable audit trail of every grant, revoke, suspension, and modification
 */
class AddEntitlementsTablesMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '7.4.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_entitlements',
        'cnm_entitlement_audit_log',
    ];

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_entitlements' => [
            'id',
            'student_id',
            'product_code',
            'status',
            'starts_at',
            'expires_at',
            'is_unlimited',
            'source',
            'reference_id',
            'granted_by',
            'revoked_by',
            'revoked_at',
            'notes',
            'created_at',
            'updated_at',
        ],
        'cnm_entitlement_audit_log' => [
            'id',
            'entitlement_id',
            'student_id',
            'product_code',
            'action',
            'actor_id',
            'previous_state',
            'new_state',
            'reason',
            'created_at',
        ],
    ];

    /**
     * Explicit column definitions postcondition covering type, nullability, and defaults.
     */
    protected array $requiredColumnDefinitions = [
        'cnm_entitlements' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'student_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'product_code' => ['type' => 'varchar(32)', 'nullable' => false],
            'status' => ['type' => 'varchar(20)', 'nullable' => false, 'default' => 'active'],
            'starts_at' => ['type' => 'datetime', 'nullable' => false],
            'expires_at' => ['type' => 'datetime', 'nullable' => true],
            'is_unlimited' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '0'],
            'source' => ['type' => 'varchar(64)', 'nullable' => false, 'default' => 'admin_grant'],
            'reference_id' => ['type' => 'varchar(128)', 'nullable' => false, 'default' => ''],
            'notes' => ['type' => 'text', 'nullable' => true],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_entitlement_audit_log' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'entitlement_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'student_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'product_code' => ['type' => 'varchar(32)', 'nullable' => false],
            'action' => ['type' => 'varchar(32)', 'nullable' => false],
            'actor_id' => ['type' => 'bigint unsigned', 'nullable' => false, 'default' => '0'],
            'previous_state' => ['type' => 'longtext', 'nullable' => true],
            'new_state' => ['type' => 'longtext', 'nullable' => false],
            'reason' => ['type' => 'varchar(255)', 'nullable' => true],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
        ],
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_entitlements' => [
            'PRIMARY',
            'uq_student_product_source_ref',
            'idx_student_product_status',
            'idx_status_expires',
            'idx_product_code',
        ],
        'cnm_entitlement_audit_log' => [
            'PRIMARY',
            'idx_entitlement_id',
            'idx_student_action',
            'idx_actor_id',
            'idx_created_at',
        ],
    ];

    /**
     * Explicit index definitions postcondition asserting uniqueness and ordered columns.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_entitlements' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'uq_student_product_source_ref' => [
                'unique' => true,
                'columns' => ['student_id', 'product_code', 'source', 'reference_id'],
            ],
            'idx_student_product_status' => [
                'unique' => false,
                'columns' => ['student_id', 'product_code', 'status'],
            ],
            'idx_status_expires' => [
                'unique' => false,
                'columns' => ['status', 'expires_at'],
            ],
            'idx_product_code' => [
                'unique' => false,
                'columns' => ['product_code'],
            ],
        ],
        'cnm_entitlement_audit_log' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'idx_entitlement_id' => [
                'unique' => false,
                'columns' => ['entitlement_id'],
            ],
            'idx_student_action' => [
                'unique' => false,
                'columns' => ['student_id', 'action'],
            ],
            'idx_actor_id' => [
                'unique' => false,
                'columns' => ['actor_id'],
            ],
            'idx_created_at' => [
                'unique' => false,
                'columns' => ['created_at'],
            ],
        ],
    ];

    /**
     * Run migration forward updates with checked execution.
     *
     * @return void
     */
    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        $table_entitlements = $this->wpdb->prefix . 'cnm_entitlements';
        $sql_entitlements = "CREATE TABLE IF NOT EXISTS {$table_entitlements} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT UNSIGNED NOT NULL,
            product_code VARCHAR(32) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            starts_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            is_unlimited TINYINT(1) NOT NULL DEFAULT 0,
            source VARCHAR(64) NOT NULL DEFAULT 'admin_grant',
            reference_id VARCHAR(128) NOT NULL DEFAULT '',
            granted_by BIGINT UNSIGNED NULL,
            revoked_by BIGINT UNSIGNED NULL,
            revoked_at DATETIME NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_student_product_source_ref (student_id, product_code, source, reference_id),
            KEY idx_student_product_status (student_id, product_code, status),
            KEY idx_status_expires (status, expires_at),
            KEY idx_product_code (product_code)
        ) {$charset_collate};";

        $table_audit = $this->wpdb->prefix . 'cnm_entitlement_audit_log';
        $sql_audit = "CREATE TABLE IF NOT EXISTS {$table_audit} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            entitlement_id BIGINT UNSIGNED NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            product_code VARCHAR(32) NOT NULL,
            action VARCHAR(32) NOT NULL,
            actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            previous_state LONGTEXT NULL,
            new_state LONGTEXT NOT NULL,
            reason VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_entitlement_id (entitlement_id),
            KEY idx_student_action (student_id, action),
            KEY idx_actor_id (actor_id),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        $this->executeDelta($sql_entitlements, $sql_audit);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        $table_entitlements = $this->wpdb->prefix . 'cnm_entitlements';
        $table_audit = $this->wpdb->prefix . 'cnm_entitlement_audit_log';
        $this->executeSql("DROP TABLE IF EXISTS {$table_audit};");
        $this->executeSql("DROP TABLE IF EXISTS {$table_entitlements};");
    }
}
