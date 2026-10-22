<?php
declare(strict_types=1);

namespace CNM\Dashboard\Contracts;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Verified Migration Contract.
 *
 * Enforces explicit schema postcondition assertions prior to version advancement.
 */
interface VerifiedMigrationInterface extends MigrationInterface {
    /**
     * Assert that all required schema postconditions (tables, columns, indexes, constraints)
     * exist and are valid after migration execution.
     *
     * @return void
     * @throws \CNM\Dashboard\Database\Exceptions\MigrationPostconditionException If any postcondition fails.
     */
    public function assertPostconditions(): void;
}
