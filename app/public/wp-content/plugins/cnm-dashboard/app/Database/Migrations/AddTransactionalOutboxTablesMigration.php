<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Transactional Outbox table:
 * - wp_cnm_outbox_events: Atomic outbox events, stable completion action identities, and durable background jobs
 */
class AddTransactionalOutboxTablesMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '7.5.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_outbox_events',
    ];

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_outbox_events' => [
            'id',
            'event_uuid',
            'action_id',
            'student_id',
            'tool_type',
            'tool_key',
            'event_type',
            'payload',
            'payload_hash',
            'consumer_receipts',
            'status',
            'attempts',
            'max_attempts',
            'claimed_by',
            'claim_token',
            'claimed_at',
            'lease_expires_at',
            'scheduled_at',
            'processed_at',
            'last_error',
            'created_at',
            'updated_at',
        ],
    ];

    /**
     * Explicit column definitions postcondition covering type, nullability, and defaults.
     */
    protected array $requiredColumnDefinitions = [
        'cnm_outbox_events' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'event_uuid' => ['type' => 'char(36)', 'nullable' => false],
            'action_id' => ['type' => 'varchar(100)', 'nullable' => false],
            'student_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'tool_type' => ['type' => 'varchar(50)', 'nullable' => false],
            'tool_key' => ['type' => 'varchar(50)', 'nullable' => false, 'default' => 'default'],
            'event_type' => ['type' => 'varchar(100)', 'nullable' => false],
            'payload' => ['type' => 'longtext', 'nullable' => false],
            'payload_hash' => ['type' => 'char(64)', 'nullable' => false],
            'consumer_receipts' => ['type' => 'longtext', 'nullable' => true],
            'status' => ['type' => 'varchar(30)', 'nullable' => false, 'default' => 'pending'],
            'attempts' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'max_attempts' => ['type' => 'int', 'nullable' => false, 'default' => '3'],
            'claimed_by' => ['type' => 'varchar(100)', 'nullable' => true],
            'claim_token' => ['type' => 'varchar(100)', 'nullable' => true],
            'claimed_at' => ['type' => 'datetime', 'nullable' => true],
            'lease_expires_at' => ['type' => 'datetime', 'nullable' => true],
            'scheduled_at' => ['type' => 'datetime', 'nullable' => false],
            'processed_at' => ['type' => 'datetime', 'nullable' => true],
            'last_error' => ['type' => 'text', 'nullable' => true],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_outbox_events' => [
            'PRIMARY',
            'uq_outbox_event_uuid',
            'uq_outbox_action',
            'idx_student_tool',
            'idx_status_scheduled',
            'idx_lease_recovery',
        ],
    ];

    /**
     * Explicit index definitions postcondition asserting uniqueness and ordered columns.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_outbox_events' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'uq_outbox_event_uuid' => [
                'unique' => true,
                'columns' => ['event_uuid'],
            ],
            'uq_outbox_action' => [
                'unique' => true,
                'columns' => ['action_id'],
            ],
            'idx_student_tool' => [
                'unique' => false,
                'columns' => ['student_id', 'tool_type'],
            ],
            'idx_status_scheduled' => [
                'unique' => false,
                'columns' => ['status', 'scheduled_at'],
            ],
            'idx_lease_recovery' => [
                'unique' => false,
                'columns' => ['status', 'lease_expires_at'],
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

        $table_outbox = $this->wpdb->prefix . 'cnm_outbox_events';
        $sql_outbox = "CREATE TABLE {$table_outbox} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_uuid CHAR(36) NOT NULL,
            action_id VARCHAR(100) NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            tool_type VARCHAR(50) NOT NULL,
            tool_key VARCHAR(50) NOT NULL DEFAULT 'default',
            event_type VARCHAR(100) NOT NULL,
            payload LONGTEXT NOT NULL,
            payload_hash CHAR(64) NOT NULL,
            consumer_receipts LONGTEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            max_attempts INT NOT NULL DEFAULT 3,
            claimed_by VARCHAR(100) NULL,
            claim_token VARCHAR(100) NULL,
            claimed_at DATETIME NULL,
            lease_expires_at DATETIME NULL,
            scheduled_at DATETIME NOT NULL,
            processed_at DATETIME NULL,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_outbox_event_uuid (event_uuid),
            UNIQUE KEY uq_outbox_action (action_id),
            KEY idx_student_tool (student_id, tool_type),
            KEY idx_status_scheduled (status, scheduled_at),
            KEY idx_lease_recovery (status, lease_expires_at)
        ) {$charset_collate};";

        $this->executeDelta($sql_outbox);

        // Ensure columns exist if table was previously created
        $this->addColumnIfNotExists($table_outbox, 'consumer_receipts', 'LONGTEXT NULL AFTER payload_hash');
        $this->addColumnIfNotExists($table_outbox, 'claim_token', 'VARCHAR(100) NULL AFTER claimed_by');
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        $table_outbox = $this->wpdb->prefix . 'cnm_outbox_events';
        $this->executeSql("DROP TABLE IF EXISTS {$table_outbox};");
    }
}
