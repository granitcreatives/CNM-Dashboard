<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.34.0 — Admin Core Scale Indexes & CRM Notes / Tags / Saved Segments Tables.
 *
 * Strictly additive and 100% repeat-safe:
 * 1. Creates `wp_cnm_student_crm_notes`, `wp_cnm_student_crm_tags`, and `wp_cnm_admin_saved_segments`
 *    (InnoDB, utf8mb4) to power Student 360° staff dossiers, CRM tags, and saved audience segments.
 * 2. Idempotently adds missing composite & date-range secondary indexes on `wp_cnm_orders`,
 *    `wp_cnm_streaks`, `wp_cnm_test_scores`, `wp_cnm_lecture_progress`, `wp_cnm_checkpoint_attempts`,
 *    `wp_cnm_focus_sessions`, and `wp_cnm_parent_student_mappings` so `/admin` KPIs and SQL
 *    filtering stay < 500ms at 10,000+ students and 50,000+ orders.
 */
class AddAdminCoreScaleAndCrmTablesMigration extends AbstractMigration implements VerifiedMigrationInterface
{
    public function getVersion(): string
    {
        return '8.34.0';
    }

    public function getDescription(): string
    {
        return 'Add Student CRM notes, tags, saved segments tables and scale indexes on orders, mappings, and study activity tables.';
    }

    protected array $requiredTables = [
        'cnm_student_crm_notes',
        'cnm_student_crm_tags',
        'cnm_admin_saved_segments',
    ];

    protected array $requiredColumns = [
        'cnm_student_crm_notes' => [
            'id',
            'student_id',
            'author_id',
            'author_name',
            'note_text',
            'category',
            'is_pinned',
            'created_at',
        ],
        'cnm_student_crm_tags' => [
            'id',
            'student_id',
            'tag_slug',
            'tag_label',
            'created_by',
            'created_at',
        ],
        'cnm_admin_saved_segments' => [
            'id',
            'segment_key',
            'name',
            'filters_json',
            'created_by',
            'is_shared',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_student_crm_notes' => [
            'idx_student_created',
        ],
        'cnm_student_crm_tags' => [
            'uq_student_tag',
            'idx_tag_slug',
        ],
        'cnm_admin_saved_segments' => [
            'uq_segment_key',
            'idx_created_by',
        ],
    ];

    /**
     * Secondary scale indexes added idempotently when the target table exists.
     *
     * @var array<int, array{table: string, index: string, columns: string}>
     */
    protected const SCALE_INDEXES = [
        ['table' => 'cnm_orders',                  'index' => 'idx_payment_created',   'columns' => 'payment_status, created_at'],
        ['table' => 'cnm_orders',                  'index' => 'idx_created_at',        'columns' => 'created_at'],
        ['table' => 'cnm_streaks',                 'index' => 'idx_last_active_date',  'columns' => 'last_active_date'],
        ['table' => 'cnm_test_scores',             'index' => 'idx_student_submitted', 'columns' => 'student_id, submitted_at'],
        ['table' => 'cnm_lecture_progress',        'index' => 'idx_last_played_at',    'columns' => 'last_played_at'],
        ['table' => 'cnm_checkpoint_attempts',     'index' => 'idx_updated_at',        'columns' => 'updated_at'],
        ['table' => 'cnm_focus_sessions',          'index' => 'idx_completed_at',      'columns' => 'completed_at'],
        ['table' => 'cnm_parent_student_mappings', 'index' => 'idx_student_id',        'columns' => 'student_id'],
    ];

    public function isInstalled(): bool
    {
        $tablesOk = $this->hasTable('cnm_student_crm_notes')
            && $this->hasTable('cnm_student_crm_tags')
            && $this->hasTable('cnm_admin_saved_segments');

        if (!$tablesOk) {
            return false;
        }

        if ($this->hasTable('cnm_orders') && !$this->hasIndex('cnm_orders', 'idx_payment_created')) {
            return false;
        }
        if ($this->hasTable('cnm_parent_student_mappings') && !$this->hasIndex('cnm_parent_student_mappings', 'idx_student_id')) {
            return false;
        }

        return true;
    }

    public function up(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charsetCollate = 'ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $tNotes    = $this->prefix('cnm_student_crm_notes');
        $tTags     = $this->prefix('cnm_student_crm_tags');
        $tSegments = $this->prefix('cnm_admin_saved_segments');

        $sqlNotes = "CREATE TABLE {$tNotes} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            author_name VARCHAR(128) NOT NULL DEFAULT '',
            note_text TEXT NOT NULL,
            category VARCHAR(32) NOT NULL DEFAULT 'general',
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_created (student_id, created_at)
        ) {$charsetCollate};";

        $sqlTags = "CREATE TABLE {$tTags} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            tag_slug VARCHAR(48) NOT NULL,
            tag_label VARCHAR(64) NOT NULL,
            created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_tag (student_id, tag_slug),
            KEY idx_tag_slug (tag_slug)
        ) {$charsetCollate};";

        $sqlSegments = "CREATE TABLE {$tSegments} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            segment_key VARCHAR(64) NOT NULL,
            name VARCHAR(120) NOT NULL,
            filters_json LONGTEXT NOT NULL,
            created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            is_shared TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_segment_key (segment_key),
            KEY idx_created_by (created_by)
        ) {$charsetCollate};";

        $this->executeDelta($sqlNotes);
        $this->executeDelta($sqlTags);
        $this->executeDelta($sqlSegments);

        foreach (self::SCALE_INDEXES as $idxSpec) {
            $baseTable = $idxSpec['table'];
            if (!$this->hasTable($baseTable)) {
                continue;
            }
            if ($this->hasIndex($baseTable, $idxSpec['index'])) {
                continue;
            }
            $fullTable = $this->prefix($baseTable);
            $this->executeSql("ALTER TABLE `{$fullTable}` ADD INDEX `{$idxSpec['index']}` ({$idxSpec['columns']});");
        }
    }

    public function down(): void
    {
        foreach (self::SCALE_INDEXES as $idxSpec) {
            if ($this->hasTable($idxSpec['table']) && $this->hasIndex($idxSpec['table'], $idxSpec['index'])) {
                $fullTable = $this->prefix($idxSpec['table']);
                $this->wpdb->query("ALTER TABLE `{$fullTable}` DROP INDEX `{$idxSpec['index']}`;");
            }
        }
        $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix('cnm_admin_saved_segments') . '`');
        $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix('cnm_student_crm_tags') . '`');
        $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix('cnm_student_crm_notes') . '`');
    }
}
