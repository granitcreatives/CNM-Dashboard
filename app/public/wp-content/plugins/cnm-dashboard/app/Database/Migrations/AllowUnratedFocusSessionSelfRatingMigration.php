<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.21.1 (additive & repeat-safe):
 * Allows explicit unrated (`NULL`) representation on `wp_cnm_focus_sessions.self_rating`
 * (`INT(11) NULL DEFAULT NULL`) so Focus Blocks v1 sessions without a self-rating
 * store SQL `NULL` rather than fabricating `5` or substituting `0`.
 *
 * Historical records are preserved untouched (zero row updates).
 */
class AllowUnratedFocusSessionSelfRatingMigration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.21.1';
    }

    protected array $requiredTables = [
        'cnm_focus_sessions',
    ];

    protected array $requiredColumns = [
        'cnm_focus_sessions' => [
            'session_id',
            'self_rating',
        ],
    ];

    public function up(): void
    {
        if (!$this->schemaInspector->tableExists('cnm_focus_sessions')) {
            return;
        }

        $tableSessions = $this->prefix('cnm_focus_sessions');
        $col = $this->wpdb->get_row("SHOW COLUMNS FROM {$tableSessions} LIKE 'self_rating'");
        if (!$col) {
            $this->executeSql("ALTER TABLE {$tableSessions} ADD COLUMN self_rating INT(11) NULL DEFAULT NULL");
            return;
        }

        $isNullable = strtoupper((string) ($col->Null ?? '')) === 'YES';
        $hasNonNullDefault = ($col->Default ?? null) !== null;
        if (!$isNullable || $hasNonNullDefault) {
            $this->executeSql("ALTER TABLE {$tableSessions} MODIFY COLUMN self_rating INT(11) NULL DEFAULT NULL");
        }
    }

    public function down(): void
    {
        // Forward-only schema policy: retain nullable column definition to preserve unrated and historical records.
    }
}
