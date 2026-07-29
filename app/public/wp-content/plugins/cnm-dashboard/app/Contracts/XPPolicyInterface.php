<?php
namespace CNM\Dashboard\Contracts;

/**
 * Interface for scoring and awarding XP dynamically.
 */
interface XPPolicyInterface {
    /**
     * Calculate XP points based on session details.
     *
     * @param array $data
     * @return int
     */
    public function calculateXP(array $data): int;
}
