<?php
namespace CNM\Dashboard\Contracts;

use CNM\Dashboard\DTOs\BrainDumpDTO;

/**
 * Service contract for brain dump notes mapping.
 */
interface BrainDumpServiceInterface {
    /**
     * Retrieve the user's brain dump logs metadata summary.
     *
     * @param int $userId
     * @return BrainDumpDTO
     */
    public function getDumpSummary(int $userId): BrainDumpDTO;
}
