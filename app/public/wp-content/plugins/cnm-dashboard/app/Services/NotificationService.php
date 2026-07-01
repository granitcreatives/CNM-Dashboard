<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\NotificationServiceInterface;
use CNM\Dashboard\DTOs\NotificationsSummaryDTO;

/**
 * Real database-driven implementation for Notification Service.
 */
class NotificationService implements NotificationServiceInterface {
    /**
     * Retrieve recent active alerts for the user.
     *
     * @param int $userId
     * @return NotificationsSummaryDTO
     */
    public function getNotifications(int $userId): NotificationsSummaryDTO {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_notifications';

        // Count unread notifications
        $unreadCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE recipient_id = %d AND status = 'Unread'",
            $userId
        ));

        // Retrieve recent 5 notifications
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE recipient_id = %d ORDER BY created_at DESC LIMIT 5",
            $userId
        ));

        $notificationsList = [];
        foreach ($rows as $row) {
            $notificationsList[] = [
                'id' => (int) $row->notification_id,
                'content' => $row->content ?: $row->title,
                'level' => 'info', // Default standard level
                'is_read' => $row->status === 'Read',
                'created_at' => $row->created_at
            ];
        }

        return new NotificationsSummaryDTO($unreadCount, $notificationsList);
    }
}
