<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing outstanding student academic category weaknesses.
 */
class WeaknessRadarDTO {
    public array $weaknesses;

    public function __construct(array $weaknesses = []) {
        $this->weaknesses = $weaknesses;
    }
}
