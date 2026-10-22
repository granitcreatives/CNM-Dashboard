<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Exceptions;

/**
 * Exception thrown when schema postconditions (tables, columns, indexes, constraints)
 * fail to verify after migration execution.
 */
class MigrationPostconditionException extends MigrationException {
    protected ?string $missingElement;
    protected ?string $elementType;

    public function __construct(
        string $message,
        string $migrationVersion = '',
        string $migrationClass = '',
        ?string $elementType = null,
        ?string $missingElement = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        $this->elementType = $elementType;
        $this->missingElement = $missingElement;

        parent::__construct(
            $message,
            $migrationVersion,
            $migrationClass,
            null,
            null,
            $code,
            $previous
        );
    }

    public function getElementType(): ?string {
        return $this->elementType;
    }

    public function getMissingElement(): ?string {
        return $this->missingElement;
    }

    public function getDetailedReport(): array {
        $report = parent::getDetailedReport();
        $report['element_type'] = $this->elementType;
        $report['missing_element'] = $this->missingElement;
        return $report;
    }
}
