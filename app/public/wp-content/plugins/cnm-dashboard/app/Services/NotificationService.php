<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\NotificationServiceInterface;
use CNM\Dashboard\DTOs\NotificationsSummaryDTO;
use wpdb;

/**
 * Real database-driven Notification Inbox Service.
 *
 * Enforces strict `recipient_id === $userId` ownership across listing,
 * unread counts, mark-read, and mark-all-read operations.
 */
class NotificationService implements NotificationServiceInterface
{
    protected wpdb $wpdb;
    protected string $table;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb  = $wpdb ?? $GLOBALS['wpdb'];
        $this->table = $this->wpdb->prefix . 'cnm_notifications';
    }

    /**
     * Retrieve recent active alerts summary for dashboard DTOs.
     *
     * @param int $userId
     * @return NotificationsSummaryDTO
     */
    public function getNotifications(int $userId): NotificationsSummaryDTO
    {
        if ($userId <= 0) {
            return new NotificationsSummaryDTO(0, []);
        }

        $unreadCount = $this->getUnreadCount($userId);

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE recipient_id = %d ORDER BY created_at DESC, notification_id DESC LIMIT 5",
            $userId
        )) ?: [];

        $notificationsList = [];
        foreach ($rows as $row) {
            $notificationsList[] = [
                'id'         => (int) $row->notification_id,
                'title'      => (string) ($row->title ?? ''),
                'content'    => (string) ($row->content ?: $row->title),
                'message'    => (string) ($row->content ?: $row->title),
                'type'       => (string) ($row->type ?? 'info'),
                'action_url' => (string) ($row->action_url ?? ''),
                'level'      => 'info',
                'is_read'    => (strcasecmp((string) ($row->status ?? ''), 'Read') === 0),
                'created_at' => (string) ($row->created_at ?? ''),
            ];
        }

        return new NotificationsSummaryDTO($unreadCount, $notificationsList);
    }

    /**
     * List inbox notifications strictly scoped to `$userId`.
     *
     * @return array{items: array<int, array<string, mixed>>, unread_count: int, total: int, limit: int, offset: int}
     */
    public function listNotifications(int $userId, int $limit = 20, int $offset = 0, bool $unreadOnly = false): array
    {
        if ($userId <= 0) {
            return ['items' => [], 'unread_count' => 0, 'total' => 0, 'limit' => $limit, 'offset' => $offset];
        }

        $safeLimit  = max(1, min(100, $limit));
        $safeOffset = max(0, $offset);

        $whereSql = $unreadOnly
            ? "WHERE recipient_id = %d AND status != 'Read'"
            : 'WHERE recipient_id = %d';

        $total = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} {$whereSql}",
            $userId
        ));

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->table} {$whereSql} ORDER BY created_at DESC, notification_id DESC LIMIT %d OFFSET %d",
            $userId,
            $safeLimit,
            $safeOffset
        )) ?: [];

        $items = [];
        foreach ($rows as $row) {
            $isRead = (strcasecmp((string) ($row->status ?? ''), 'Read') === 0);
            $items[] = [
                'id'           => (int) $row->notification_id,
                'recipient_id' => (int) $row->recipient_id,
                'type'         => (string) ($row->type ?? 'info'),
                'title'        => (string) ($row->title ?? ''),
                'message'      => (string) ($row->content ?? ''),
                'content'      => (string) ($row->content ?? ''),
                'action_url'   => (string) ($row->action_url ?? ''),
                'status'       => $isRead ? 'Read' : 'Unread',
                'is_read'      => $isRead,
                'created_at'   => (string) ($row->created_at ?? ''),
            ];
        }

        return [
            'items'        => $items,
            'unread_count' => $this->getUnreadCount($userId),
            'total'        => $total,
            'limit'        => $safeLimit,
            'offset'       => $safeOffset,
        ];
    }

    /**
     * Count unread notifications strictly for `$userId`.
     */
    public function getUnreadCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        return (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE recipient_id = %d AND status != 'Read'",
            $userId
        ));
    }

    /**
     * Mark a single notification as read strictly if owned by `$userId`.
     * Returns false if not found or owned by another user.
     */
    public function markAsRead(int $notificationId, int $userId): bool
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return false;
        }

        $ownerId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT recipient_id FROM {$this->table} WHERE notification_id = %d LIMIT 1",
            $notificationId
        ));

        if ($ownerId !== $userId) {
            return false;
        }

        $updated = $this->wpdb->update(
            $this->table,
            ['status' => 'Read'],
            [
                'notification_id' => $notificationId,
                'recipient_id'    => $userId,
            ],
            ['%s'],
            ['%d', '%d']
        );

        return $updated !== false;
    }

    /**
     * Mark all unread notifications for `$userId` as read.
     */
    public function markAllAsRead(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $affected = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->table} SET status = 'Read' WHERE recipient_id = %d AND status != 'Read'",
            $userId
        ));

        return is_int($affected) ? $affected : 0;
    }
}
