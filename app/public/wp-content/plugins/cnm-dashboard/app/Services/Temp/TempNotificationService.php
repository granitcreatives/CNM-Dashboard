<?php
namespace CNM\Dashboard\Services\Temp;

use CNM\Dashboard\Contracts\NotificationServiceInterface;
use CNM\Dashboard\DTOs\NotificationsSummaryDTO;

/**
 * Temporary implementation for Notification Service.
 */
class TempNotificationService implements NotificationServiceInterface {
    public function getNotifications(int $userId): NotificationsSummaryDTO {
        $notifications = [
            ['id' => 401, 'content' => 'Streak freezes consumed. 2 freeze cards remaining.', 'level' => 'warning', 'is_read' => false, 'created_at' => date('Y-m-d H:i:s')],
            ['id' => 402, 'content' => 'Your Weekly Revision Report has been compiled and is ready for download.', 'level' => 'info', 'is_read' => false, 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))]
        ];
        return new NotificationsSummaryDTO(2, $notifications);
    }
}
