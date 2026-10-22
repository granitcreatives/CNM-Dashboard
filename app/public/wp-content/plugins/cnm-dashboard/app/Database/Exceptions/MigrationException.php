<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base exception for database migration errors.
 */
class MigrationException extends RuntimeException {
    protected string $migrationVersion;
    protected string $migrationClass;
    protected ?string $failedQuery;
    protected ?string $sqlError;

    public function __construct(
        string $message,
        string $migrationVersion = '',
        string $migrationClass = '',
        ?string $failedQuery = null,
        ?string $sqlError = null,
        int $code = 0,
        ?Throwable $previous = null
    ) {
        $this->migrationVersion = $migrationVersion;
        $this->migrationClass = $migrationClass;
        $this->failedQuery = $failedQuery;
        $this->sqlError = $sqlError;

        parent::__construct($message, $code, $previous);
    }

    public function getMigrationVersion(): string {
        return $this->migrationVersion;
    }

    public function getMigrationClass(): string {
        return $this->migrationClass;
    }

    public function getFailedQuery(): ?string {
        return $this->failedQuery;
    }

    public function getSqlError(): ?string {
        return $this->sqlError;
    }

    public function getDetailedReport(): array {
        return [
            'version' => $this->migrationVersion,
            'migration' => $this->migrationClass,
            'message' => $this->getMessage(),
            'query' => $this->failedQuery,
            'sql_error' => $this->sqlError,
        ];
    }
}
