<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationException;
use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;
use wpdb;

/**
 * Migration ShiftSeedData: Historical mock telemetry partition migration.
 *
 * Requirements:
 * 1. Default to empty manifest (DEFAULT_SEED_MANIFEST = []).
 * 2. Default execution is a safe no-op that leaves all student records completely unchanged.
 * 3. Non-empty manifest execution is disabled and fails with MigrationException before any writes.
 * 4. Automatic reversal (down) is disabled and fails with MigrationException before any writes.
 * 5. Requires zero external recovery subsystems or risky option updates.
 */
class ShiftSeedDataMigration extends AbstractMigration {
    /**
     * Default manifest of verified seed student IDs.
     * Default is strictly empty ([]) to prevent unproven data mutation.
     */
    public const DEFAULT_SEED_MANIFEST = [];

    /**
     * Partition offset for historical mock seed records.
     */
    public const SEED_OFFSET = 999000;

    /**
     * Tables associated with this seed data migration.
     */
    public const MODIFIED_TABLES = [
        'cnm_test_scores',
        'cnm_focus_sessions',
        'cnm_daily_missions',
        'cnm_daily_missions_history',
        'cnm_brain_dump_logs',
        'cnm_rewire_logs',
        'cnm_mission_completions',
        'cnm_readiness_states',
        'cnm_rank_states',
        'cnm_readiness_snapshots',
        'cnm_readiness_history',
        'cnm_rank_history',
        'cnm_streaks',
        'cnm_telemetry_logs',
        'cnm_weakness_nodes',
        'cnm_weakness_history',
        'cnm_goals'
    ];

    protected array $requiredTables = [
        'cnm_test_scores',
        'cnm_focus_sessions',
        'cnm_daily_missions'
    ];

    /**
     * Active seed student ID manifest for this instance.
     *
     * @var int[]
     */
    protected array $seedManifest;

    /**
     * Constructor.
     *
     * @param wpdb|null  $wpdb
     * @param int[]|null $seedManifest Explicit manifest of verified seed student IDs. Defaults to empty ([]).
     */
    public function __construct(?wpdb $wpdb = null, ?array $seedManifest = null) {
        parent::__construct($wpdb);
        $this->seedManifest = $seedManifest !== null
            ? array_values(array_map('intval', $seedManifest))
            : self::DEFAULT_SEED_MANIFEST;
    }

    public function getVersion(): string {
        return '5.2.0';
    }

    /**
     * Get the active seed manifest.
     *
     * @return int[]
     */
    public function getSeedManifest(): array {
        return $this->seedManifest;
    }

    /**
     * Set the seed manifest.
     *
     * @param int[] $manifest
     */
    public function setSeedManifest(array $manifest): void {
        $this->seedManifest = array_values(array_map('intval', $manifest));
    }

    public function up(): void {
        // Default execution with empty manifest is a verified safe no-op
        if (empty($this->seedManifest)) {
            return;
        }

        // Non-empty manifest execution is disabled for safety; fail before any writes
        throw new MigrationException(
            "Non-empty seed manifest migration is disabled for safety. Historical seed data shifting is unsupported to prevent unverified student record mutations.",
            $this->getVersion(),
            static::class
        );
    }

    public function down(): void {
        // Automatic reversal is disabled for safety; fail before any writes
        throw new MigrationException(
            "Automatic reversal of ShiftSeedDataMigration is disabled for safety. Partition-shifted records cannot be safely reversed without authoritative individual provenance records.",
            $this->getVersion(),
            static::class
        );
    }

    public function assertPostconditions(): void {
        // 1. Assert core target tables exist
        parent::assertPostconditions();

        // 2. Non-empty manifest validation is unsupported
        if (!empty($this->seedManifest)) {
            throw new MigrationPostconditionException(
                "Postcondition validation for non-empty seed manifest is disabled as seed migration execution is unsupported.",
                $this->getVersion(),
                static::class
            );
        }

        // Default empty manifest passes: core required tables exist and zero unproven mutations occurred
    }
}
