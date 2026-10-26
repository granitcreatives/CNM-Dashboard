<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.12.0:
 * Introduces durable session revisions and registration generations:
 * - cnm_live_sessions: adds revision bigint(20) unsigned NOT NULL DEFAULT 1
 * - cnm_live_session_registrations: adds generation bigint(20) unsigned NOT NULL DEFAULT 1
 */
class AddLiveSessionRevisionsAndGenerationsMigration extends AbstractMigration {
    /**
     * Target database schema version.
     */
    public function getVersion(): string {
        return '8.12.0';
    }

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_live_sessions' => [
            'revision',
        ],
        'cnm_live_session_registrations' => [
            'generation',
        ],
    ];

    /**
     * Run migration: safely add columns if not already present.
     */
    public function up(): void {
        $this->addColumnIfNotExists('cnm_live_sessions', 'revision', 'bigint(20) unsigned NOT NULL DEFAULT 1');
        $this->addColumnIfNotExists('cnm_live_session_registrations', 'generation', 'bigint(20) unsigned NOT NULL DEFAULT 1');
    }

    /**
     * Rollback migration.
     */
    public function down(): void {
        $this->dropColumnIfExists('cnm_live_sessions', 'revision');
        $this->dropColumnIfExists('cnm_live_session_registrations', 'generation');
    }
}
