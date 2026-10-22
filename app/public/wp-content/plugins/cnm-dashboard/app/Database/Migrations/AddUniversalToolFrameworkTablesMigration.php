<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration adding cnm_universal_tool_states and cnm_universal_tool_history tables.
 */
class AddUniversalToolFrameworkTablesMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_universal_tool_states',
        'cnm_universal_tool_history'
    ];

    public function getVersion(): string {
        return '5.7.0';
    }

    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_states = $this->prefix('cnm_universal_tool_states');
        $table_history = $this->prefix('cnm_universal_tool_history');

        // 1. Create Active Current States Table
        $sql_states = "CREATE TABLE IF NOT EXISTS {$table_states} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            tool_type VARCHAR(50) NOT NULL,
            tool_key VARCHAR(100) NOT NULL,
            status VARCHAR(50) DEFAULT 'active' NOT NULL,
            progress FLOAT DEFAULT 0.0 NOT NULL,
            data LONGTEXT NOT NULL,
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY student_id (student_id),
            KEY tool_type (tool_type),
            KEY tool_key (tool_key)
        ) {$charset_collate};";

        // 2. Create Historical Snapshots Table
        $sql_history = "CREATE TABLE IF NOT EXISTS {$table_history} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            state_id BIGINT(20) UNSIGNED NOT NULL,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            tool_type VARCHAR(50) NOT NULL,
            tool_key VARCHAR(100) NOT NULL,
            status VARCHAR(50) NOT NULL,
            progress FLOAT DEFAULT 0.0 NOT NULL,
            data LONGTEXT NOT NULL,
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY state_id (state_id),
            KEY student_id (student_id),
            KEY tool_type (tool_type),
            KEY tool_key (tool_key)
        ) {$charset_collate};";

        $this->executeDelta($sql_states);
        $this->executeDelta($sql_history);
    }

    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_universal_tool_states')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_universal_tool_history')};");
    }
}
