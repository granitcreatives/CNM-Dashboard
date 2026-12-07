<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\NotificationService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * In-App Notification Inbox REST Controller
 *
 * Strictly enforces `recipient_id === get_current_user_id()` ownership on every operation:
 * - GET  /notifications
 * - GET  /notifications/unread-count
 * - POST /notifications/{id}/read
 * - POST /notifications/read-all
 */
class NotificationController
{
    protected NotificationService $notifications;

    public function __construct(?NotificationService $notifications = null)
    {
        $this->notifications = $notifications ?? new NotificationService();
    }

    protected function resolveCurrentUserId(): int
    {
        return function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }

    protected function verifyRestCsrfIfPresent(WP_REST_Request $request): ?WP_REST_Response
    {
        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');

        if (!empty($nonce) && function_exists('wp_verify_nonce') && !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_nonce',
                'message' => 'CSRF nonce verification failed.',
            ], 403);
        }
        return null;
    }

    /**
     * GET /notifications
     */
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $userId = $this->resolveCurrentUserId();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $limit      = max(1, min(100, (int) ($request->get_param('limit') ?: 20)));
        $offset     = max(0, (int) ($request->get_param('offset') ?: 0));
        $unreadOnly = filter_var($request->get_param('unread_only'), FILTER_VALIDATE_BOOLEAN);

        $data = $this->notifications->listNotifications($userId, $limit, $offset, $unreadOnly);

        return new WP_REST_Response(array_merge(['success' => true], $data), 200);
    }

    /**
     * GET /notifications/unread-count
     */
    public function unreadCount(WP_REST_Request $request): WP_REST_Response
    {
        $userId = $this->resolveCurrentUserId();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        return new WP_REST_Response([
            'success'      => true,
            'unread_count' => $this->notifications->getUnreadCount($userId),
        ], 200);
    }

    /**
     * POST /notifications/{id}/read
     */
    public function markRead(WP_REST_Request $request): WP_REST_Response
    {
        $userId = $this->resolveCurrentUserId();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        $notificationId = (int) $request->get_param('id');
        if ($notificationId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid notification ID.'], 400);
        }

        $marked = $this->notifications->markAsRead($notificationId, $userId);
        if (!$marked) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'not_found_or_forbidden',
                'message' => 'Notification not found for current user.',
            ], 404);
        }

        return new WP_REST_Response([
            'success'         => true,
            'notification_id' => $notificationId,
            'is_read'         => true,
            'unread_count'    => $this->notifications->getUnreadCount($userId),
        ], 200);
    }

    /**
     * POST /notifications/read-all
     */
    public function markAllRead(WP_REST_Request $request): WP_REST_Response
    {
        $userId = $this->resolveCurrentUserId();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        $markedCount = $this->notifications->markAllAsRead($userId);

        return new WP_REST_Response([
            'success'      => true,
            'marked_count' => $markedCount,
            'unread_count' => 0,
        ], 200);
    }
}
