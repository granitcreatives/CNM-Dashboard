<?php
namespace CNM\Dashboard\Services\Temp;

use CNM\Dashboard\Contracts\BrainDumpServiceInterface;
use CNM\Dashboard\DTOs\BrainDumpDTO;

/**
 * Temporary implementation for Brain Dump Service.
 */
class TempBrainDumpService implements BrainDumpServiceInterface {
    public function getDumpSummary(int $userId): BrainDumpDTO {
        return new BrainDumpDTO(date('Y-m-d H:i:s', strtotime('-2 hours')), 1);
    }
}
