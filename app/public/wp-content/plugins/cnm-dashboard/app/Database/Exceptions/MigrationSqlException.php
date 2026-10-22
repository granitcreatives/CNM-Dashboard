<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Exceptions;

/**
 * Exception thrown when an SQL query fails during migration execution.
 */
class MigrationSqlException extends MigrationException {
    // Inherits structured version, class, query, and sqlError tracking
}
