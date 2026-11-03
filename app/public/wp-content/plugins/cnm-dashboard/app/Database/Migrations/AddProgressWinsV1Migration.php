<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.25.0 (additive & repeat-safe):
 * 1. Extends `wp_cnm_win_vault` with personal-win, favourite, private annotation,
 *    validity/correction status, optimistic concurrency (`version`), and action-ledger
 *    columns required by REFOCUS Progress & Wins v1 without creating a second Win Vault table.
 * 2. Extends `wp_cnm_xp_transactions` with additive reversal traceability columns
 *    (`is_reversed`, `reversed_at`, `reversal_reason`, `reverses_transaction_id`, `is_test_fixture`)
 *    so original awards and reversals remain distinguishable in the authoritative XP ledger.
 * 3. Creates `wp_cnm_progress_wins_state` to store per-student optimistic version counters and
 *    durable action receipts (`action_ledger_json`) across personal-win create/edit/delete,
 *    favourite, and private-note mutations.
 */
class AddProgressWinsV1Migration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.25.0';
    }

    protected array $requiredTables = [
        'cnm_win_vault',
        'cnm_xp_transactions',
        'cnm_progress_wins_state',
    ];

    protected array $requiredColumns = [
        'cnm_win_vault' => [
            'win_id',
            'student_id',
            'source_tool',
            'source_event',
            'event_key',
            'win_type',
            'title',
            'description',
            'category',
            'metric_value',
            'previous_value',
            'improvement_value',
            'xp_earned',
            'badge_id',
            'evidence_reference',
            'metadata_json',
            'is_personal_win',
            'occurrence_date',
            'why_it_mattered',
            'private_note',
            'is_favourite',
            'validity_status',
            'status_note',
            'version',
            'action_ledger_json',
            'is_test_fixture',
            'created_at',
            'updated_at',
            'deleted_at',
        ],
        'cnm_xp_transactions' => [
            'transaction_id',
            'student_id',
            'source_type',
            'source_id',
            'xp_amount',
            'earned_at',
            'is_reversed',
            'reversed_at',
            'reversal_reason',
            'reverses_transaction_id',
            'is_test_fixture',
        ],
        'cnm_progress_wins_state' => [
            'id',
            'student_id',
            'version',
            'action_ledger_json',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_win_vault' => [
            'idx_event_key',
            'idx_student_fav_date',
            'idx_student_personal',
        ],
        'cnm_xp_transactions' => [
            'unique_student_source',
            'idx_reverses_txn',
        ],
        'cnm_progress_wins_state' => [
            'uq_student_id',
        ],
    ];

    public function up(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charsetCollate = $this->wpdb->get_charset_collate();
        $tWins  = $this->prefix('cnm_win_vault');
        $tState = $this->prefix('cnm_progress_wins_state');

        // 1. Ensure base wp_cnm_win_vault table exists
        if (!$this->schemaInspector->tableExists('cnm_win_vault')) {
            $sqlWins = "CREATE TABLE {$tWins} (
                win_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                student_id bigint(20) unsigned NOT NULL,
                source_tool varchar(100) NOT NULL DEFAULT 'general',
                source_event varchar(100) NOT NULL DEFAULT 'action_completed',
                event_key varchar(191) NOT NULL,
                win_type varchar(50) NOT NULL DEFAULT 'standard',
                title varchar(255) NOT NULL,
                description text NULL,
                category varchar(50) NOT NULL DEFAULT 'EXECUTION',
                metric_value varchar(100) NULL DEFAULT NULL,
                previous_value varchar(100) NULL DEFAULT NULL,
                improvement_value varchar(100) NULL DEFAULT NULL,
                xp_earned int(11) NOT NULL DEFAULT 0,
                badge_id varchar(100) NULL DEFAULT NULL,
                evidence_reference text NULL,
                metadata_json longtext NULL,
                is_personal_win tinyint(1) NOT NULL DEFAULT 0,
                occurrence_date date NULL DEFAULT NULL,
                why_it_mattered text NULL,
                private_note text NULL,
                is_favourite tinyint(1) NOT NULL DEFAULT 0,
                validity_status varchar(32) NOT NULL DEFAULT 'valid',
                status_note text NULL,
                version int(10) unsigned NOT NULL DEFAULT 1,
                action_ledger_json longtext NULL,
                is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NULL DEFAULT NULL,
                deleted_at datetime NULL DEFAULT NULL,
                PRIMARY KEY  (win_id),
                UNIQUE KEY idx_event_key (event_key),
                KEY idx_student_id (student_id),
                KEY idx_source_tool (source_tool),
                KEY idx_created_at (created_at),
                KEY idx_student_fav_date (student_id, is_favourite, created_at),
                KEY idx_student_personal (student_id, is_personal_win)
            ) {$charsetCollate};";
            $this->executeDelta($sqlWins);
        }

        // 2. Add additive columns to wp_cnm_win_vault if missing
        $winColumns = [
            'source_tool'        => "varchar(100) NOT NULL DEFAULT 'general'",
            'source_event'       => "varchar(100) NOT NULL DEFAULT 'action_completed'",
            'event_key'          => 'varchar(191) NULL',
            'win_type'           => "varchar(50) NOT NULL DEFAULT 'standard'",
            'title'              => "varchar(255) NOT NULL DEFAULT 'Achievement'",
            'description'        => 'text NULL',
            'category'           => "varchar(50) NOT NULL DEFAULT 'EXECUTION'",
            'metric_value'       => 'varchar(100) NULL DEFAULT NULL',
            'previous_value'     => 'varchar(100) NULL DEFAULT NULL',
            'improvement_value'  => 'varchar(100) NULL DEFAULT NULL',
            'xp_earned'          => 'int(11) NOT NULL DEFAULT 0',
            'badge_id'           => 'varchar(100) NULL DEFAULT NULL',
            'evidence_reference' => 'text NULL',
            'metadata_json'      => 'longtext NULL',
            'is_personal_win'    => 'tinyint(1) NOT NULL DEFAULT 0',
            'occurrence_date'    => 'date NULL DEFAULT NULL',
            'why_it_mattered'    => 'text NULL',
            'private_note'       => 'text NULL',
            'is_favourite'       => 'tinyint(1) NOT NULL DEFAULT 0',
            'validity_status'    => "varchar(32) NOT NULL DEFAULT 'valid'",
            'status_note'        => 'text NULL',
            'version'            => 'int(10) unsigned NOT NULL DEFAULT 1',
            'action_ledger_json' => 'longtext NULL',
            'is_test_fixture'    => 'tinyint(1) NOT NULL DEFAULT 0',
            'created_at'         => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at'         => 'datetime NULL DEFAULT NULL',
            'deleted_at'         => 'datetime NULL DEFAULT NULL',
        ];
        foreach ($winColumns as $col => $def) {
            $this->addColumnIfNotExists('cnm_win_vault', $col, $def);
        }

        $this->addIndexIfNotExists('cnm_win_vault', 'idx_event_key', 'UNIQUE', '(event_key)');
        $this->addIndexIfNotExists('cnm_win_vault', 'idx_student_fav_date', 'INDEX', '(student_id, is_favourite, created_at)');
        $this->addIndexIfNotExists('cnm_win_vault', 'idx_student_personal', 'INDEX', '(student_id, is_personal_win)');

        // 3. Add additive reversal traceability columns to wp_cnm_xp_transactions
        if ($this->schemaInspector->tableExists('cnm_xp_transactions')) {
            $xpColumns = [
                'is_reversed'             => 'tinyint(1) NOT NULL DEFAULT 0',
                'reversed_at'             => 'datetime NULL DEFAULT NULL',
                'reversal_reason'         => 'varchar(255) NULL DEFAULT NULL',
                'reverses_transaction_id' => 'bigint(20) unsigned NULL DEFAULT NULL',
                'is_test_fixture'         => 'tinyint(1) NOT NULL DEFAULT 0',
            ];
            foreach ($xpColumns as $col => $def) {
                $this->addColumnIfNotExists('cnm_xp_transactions', $col, $def);
            }
            $this->addIndexIfNotExists('cnm_xp_transactions', 'unique_student_source', 'UNIQUE', '(student_id, source_type, source_id)');
            $this->addIndexIfNotExists('cnm_xp_transactions', 'idx_reverses_txn', 'INDEX', '(reverses_transaction_id)');
        }

        // 4. Create wp_cnm_progress_wins_state for per-student version & durable action receipts
        $sqlState = "CREATE TABLE {$tState} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_ledger_json longtext NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_id (student_id)
        ) {$charsetCollate};";
        $this->executeDelta($sqlState);

        $stateCols = [
            'version'            => 'int(10) unsigned NOT NULL DEFAULT 1',
            'action_ledger_json' => 'longtext NULL',
            'is_test_fixture'    => 'tinyint(1) NOT NULL DEFAULT 0',
            'created_at'         => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at'         => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ];
        foreach ($stateCols as $col => $def) {
            $this->addColumnIfNotExists('cnm_progress_wins_state', $col, $def);
        }
        $this->addIndexIfNotExists('cnm_progress_wins_state', 'uq_student_id', 'UNIQUE', '(student_id)');
    }

    public function down(): void
    {
        // Forward-only additive migration: preserve student win vault and XP ledger rows.
    }
}
