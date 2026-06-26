<?php
namespace CNM\Dashboard\Contracts;

use CNM\Dashboard\DTOs\NotificationsSummaryDTO;

/**
 * Service contract for notifications delivery.
 */
interface NotificationServiceInterface {
    /**
     * Retrieve a summary of recent unread notifications.
     *
     * @param int $userId
     * @return NotificationsSummaryDTO
     */
    public function getNotifications(int $userId): NotificationsSummaryDTO;
}
