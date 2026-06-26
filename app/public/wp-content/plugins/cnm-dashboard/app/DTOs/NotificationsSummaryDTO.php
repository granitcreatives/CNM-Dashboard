<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing recent active alerts for the user.
 */
class NotificationsSummaryDTO {
    public int $unreadCount;
    public array $notificationsList;

    public function __construct(int $unreadCount, array $notificationsList = []) {
        $this->unreadCount = $unreadCount;
        $this->notificationsList = $notificationsList;
    }
}
