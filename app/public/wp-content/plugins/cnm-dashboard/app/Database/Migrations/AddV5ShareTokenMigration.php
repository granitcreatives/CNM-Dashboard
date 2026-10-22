<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration V5: Add secure share_token to cnm_parent_student_mappings.
 *
 * Replaces the sequential-ID-based monitoring_code URL pattern (ISSUE-27)
 * with a cryptographically random opaque token stored per parent-student mapping.
 */
class AddV5ShareTokenMigration extends AbstractMigration {
    protected array $requiredColumns = [
        'cnm_parent_student_mappings' => [
            'share_token'
        ]
    ];

    protected array $requiredIndexes = [
        'cnm_parent_student_mappings' => [
            'uq_share_token'
        ]
    ];

    public function getVersion(): string {
        return '4.0.0';
    }

    public function up(): void {
        $table = $this->prefix('cnm_parent_student_mappings');

        // 1. Add share_token column and unique index
        $this->addColumnIfNotExists('cnm_parent_student_mappings', 'share_token', 'varchar(64) DEFAULT NULL AFTER relationship_type');
        $this->addIndexIfNotExists('cnm_parent_student_mappings', 'uq_share_token', 'UNIQUE', 'share_token');

        // 2. Backfill existing rows that have no token yet
        $rows = $this->wpdb->get_results("SELECT mapping_id FROM {$table} WHERE share_token IS NULL");
        if ($rows) {
            foreach ($rows as $r) {
                $token = bin2hex(random_bytes(24));
                $this->wpdb->update(
                    $table,
                    ['share_token' => $token],
                    ['mapping_id'  => (int) $r->mapping_id],
                    ['%s'],
                    ['%d']
                );
            }
        }
    }

    public function down(): void {
        $this->dropIndexIfExists('cnm_parent_student_mappings', 'uq_share_token');
        $this->dropColumnIfExists('cnm_parent_student_mappings', 'share_token');
    }
}
