<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding cnm_universal_tool_states and cnm_universal_tool_history tables.
 */
class AddUniversalToolFrameworkTablesMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.7.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_states = $wpdb->prefix . 'cnm_universal_tool_states';
        $table_history = $wpdb->prefix . 'cnm_universal_tool_history';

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

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_states);
        dbDelta($sql_history);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_states = $wpdb->prefix . 'cnm_universal_tool_states';
        $table_history = $wpdb->prefix . 'cnm_universal_tool_history';

        $wpdb->query("DROP TABLE IF EXISTS {$table_states};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_history};");
    }
}
