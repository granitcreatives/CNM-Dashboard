<?php
namespace CNM\Dashboard\Contracts;

/**
 * Migration Contract.
 *
 * Enforces methods to run and rollback custom table schema updates.
 */
interface MigrationInterface {
    /**
     * Get the target schema version this migration resolves.
     *
     * @return string
     */
    public function getVersion(): string;

    /**
     * Run the migration schema modifications.
     *
     * @return void
     */
    public function up(): void;

    /**
     * Rollback the migration schema modifications.
     *
     * @return void
     */
    public function down(): void;
}
