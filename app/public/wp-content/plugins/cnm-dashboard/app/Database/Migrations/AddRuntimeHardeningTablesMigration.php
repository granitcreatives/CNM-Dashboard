<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration hardening the runtime database schema.
 * Adds versioning and correlation columns to cnm_events, updates cnm_dashboard_snapshot with
 * intelligence metrics, and introduces tool usage analytics and AI context layers.
 */
class AddRuntimeHardeningTablesMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_tool_analytics',
        'cnm_ai_context',
        'cnm_runtime_metrics'
    ];

    protected array $requiredColumns = [
        'cnm_events' => [
            'event_version',
            'correlation_id',
            'event_name'
        ],
        'cnm_dashboard_snapshot' => [
            'last_activity',
            'active_tool',
            'daily_focus_time',
            'today_xp',
            'weekly_xp',
            'consistency_score',
            'next_recommended_action',
            'last_sync'
        ]
    ];

    public function getVersion(): string {
        return '6.6.0';
    }

    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. Upgrade cnm_events
        $this->addColumnIfNotExists('cnm_events', 'event_version', 'INT DEFAULT 1 NOT NULL AFTER event_uuid');
        $this->addColumnIfNotExists('cnm_events', 'correlation_id', 'CHAR(36) DEFAULT NULL AFTER event_version');
        $this->addColumnIfNotExists('cnm_events', 'event_name', 'VARCHAR(100) DEFAULT NULL AFTER correlation_id');

        // 2. Upgrade cnm_dashboard_snapshot
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'last_activity', 'DATETIME DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'active_tool', 'VARCHAR(50) DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'daily_focus_time', 'INT DEFAULT 0 NOT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'today_xp', 'INT DEFAULT 0 NOT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'weekly_xp', 'INT DEFAULT 0 NOT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'consistency_score', 'INT DEFAULT 0 NOT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'next_recommended_action', 'TEXT DEFAULT NULL');
        $this->addColumnIfNotExists('cnm_dashboard_snapshot', 'last_sync', 'DATETIME DEFAULT NULL');

        // 3. Create Tool Analytics
        $table_analytics = $this->prefix('cnm_tool_analytics');
        $sql_analytics = "CREATE TABLE IF NOT EXISTS {$table_analytics} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            tool_name VARCHAR(50) NOT NULL,
            opens INT DEFAULT 0 NOT NULL,
            completions INT DEFAULT 0 NOT NULL,
            drafts INT DEFAULT 0 NOT NULL,
            avg_duration INT DEFAULT 0 NOT NULL,
            completion_rate DECIMAL(5,2) DEFAULT 0.00 NOT NULL,
            abandonment_rate DECIMAL(5,2) DEFAULT 0.00 NOT NULL,
            daily_usage INT DEFAULT 0 NOT NULL,
            weekly_usage INT DEFAULT 0 NOT NULL,
            PRIMARY KEY (student_id, tool_name)
        ) {$charset_collate};";

        // 4. Create AI Context
        $table_ai_context = $this->prefix('cnm_ai_context');
        $sql_ai = "CREATE TABLE IF NOT EXISTS {$table_ai_context} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            mood_trend TEXT DEFAULT NULL,
            confidence_trend TEXT DEFAULT NULL,
            focus_trend TEXT DEFAULT NULL,
            consistency_trend TEXT DEFAULT NULL,
            weak_subjects TEXT DEFAULT NULL,
            strongest_subjects TEXT DEFAULT NULL,
            behavioural_changes TEXT DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (student_id)
        ) {$charset_collate};";

        // 5. Create Runtime Metrics table
        $table_metrics = $this->prefix('cnm_runtime_metrics');
        $sql_metrics = "CREATE TABLE IF NOT EXISTS {$table_metrics} (
            metric_key VARCHAR(100) NOT NULL,
            metric_value VARCHAR(255) NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (metric_key)
        ) {$charset_collate};";

        $this->executeDelta($sql_analytics);
        $this->executeDelta($sql_ai);
        $this->executeDelta($sql_metrics);
    }

    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_tool_analytics')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_ai_context')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_runtime_metrics')};");

        $eventCols = ['event_version', 'correlation_id', 'event_name'];
        foreach ($eventCols as $col) {
            $this->dropColumnIfExists('cnm_events', $col);
        }

        $snapshotCols = [
            'last_activity',
            'active_tool',
            'daily_focus_time',
            'today_xp',
            'weekly_xp',
            'consistency_score',
            'next_recommended_action',
            'last_sync'
        ];
        foreach ($snapshotCols as $col) {
            $this->dropColumnIfExists('cnm_dashboard_snapshot', $col);
        }
    }
}
