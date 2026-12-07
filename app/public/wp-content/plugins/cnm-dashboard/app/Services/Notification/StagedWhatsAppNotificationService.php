<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Notification;

use CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Staged WhatsApp Notification Service
 *
 * Implements a replaceable boundary that prepares and stages structured WhatsApp notification
 * event contracts into persistent database storage (`wp_cnm_notification_logs` when available,
 * with backwards-compatible usermeta mirror). Consistently resolves recipient phone numbers
 * across `cnm_mobile`, `cnm_student_mobile`, `mobile`, `phone`, and `phone_number`.
 */
class StagedWhatsAppNotificationService implements WhatsAppNotificationServiceInterface
{
    public const STATUS_STAGED_ONLY = 'staged_contract_only';

    /**
     * Known event-to-template mappings.
     */
    protected const TEMPLATE_MAP = [
        'lecture_completed'         => 'CNM_LECTURE_COMPLETION_V1',
        'course_completed'          => 'CNM_COURSE_COMPLETION_V1',
        'admission_confirmed'       => 'CNM_ADMISSION_CONFIRMATION_V1',
        'test_attempt_submitted'    => 'CNM_TEST_RESULT_MILESTONE_V1',
        'streak_milestone'          => 'CNM_STREAK_MILESTONE_V1',
        'doubt_submitted'           => 'CNM_DOUBT_LIFECYCLE_V1',
        'doubt_answered'            => 'CNM_DOUBT_LIFECYCLE_V1',
        'doubt_resolved'            => 'CNM_DOUBT_LIFECYCLE_V1',
        'doubt_reopened'            => 'CNM_DOUBT_LIFECYCLE_V1',
        'onboarding_completed'      => 'CNM_ONBOARDING_COMPLETION_V1',
        'diagnostic_completed'      => 'CNM_DIAGNOSTIC_COMPLETION_V1',
        'mentor_assigned'           => 'CNM_MENTOR_ASSIGNMENT_V1',
        'mentor_feedback_submitted' => 'CNM_MENTOR_FEEDBACK_V1',
        'weekly_review_shared'      => 'CNM_WEEKLY_REVIEW_SHARED_V1',
        'first_mission_completed'   => 'CNM_FIRST_MISSION_COMPLETION_V1',
        'live_session_registered'   => 'CNM_LIVE_SESSION_REGISTRATION_V1',
        'live_session_reminder'     => 'CNM_LIVE_SESSION_REMINDER_V1',
        'live_session_rescheduled'  => 'CNM_LIVE_SESSION_RESCHEDULED_V1',
        'live_session_cancelled'    => 'CNM_LIVE_SESSION_CANCELLED_V1',
    ];

    /**
     * Check if live external message delivery is enabled.
     * Always returns false in this staged service to protect against unverified external calls.
     */
    public function isLiveDeliveryEnabled(): bool
    {
        return false;
    }

    /**
     * Get active delivery status label.
     */
    public function getDeliveryStatus(): string
    {
        return self::STATUS_STAGED_ONLY;
    }

    /**
     * Resolve recipient phone consistently across CNM usermeta keys.
     */
    public function resolveRecipientPhone(int $recipientId): string
    {
        return LiveNotificationDispatcher::resolveUserPhone($recipientId);
    }

    /**
     * Stage an event notification contract into `wp_cnm_notification_logs` (when available)
     * and persistent recipient metadata.
     *
     * @param string $eventType
     * @param int    $recipientId
     * @param array  $parameters
     * @return array
     */
    public function stageNotificationContract(string $eventType, int $recipientId, array $parameters): array
    {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException('Recipient ID must be a positive integer.');
        }

        $user = get_userdata($recipientId);
        $displayName = $user ? $user->display_name : "Student #{$recipientId}";
        $phone = !empty($parameters['recipient_phone'])
            ? sanitize_text_field(trim((string) $parameters['recipient_phone']))
            : $this->resolveRecipientPhone($recipientId);

        $templateCode = self::TEMPLATE_MAP[$eventType] ?? 'CNM_GENERIC_NOTIFICATION_V1';
        $now = current_time('mysql');

        $contract = [
            'event'               => $eventType,
            'recipient_id'        => $recipientId,
            'recipient_name'      => $displayName,
            'recipient_phone'     => $phone,
            'template_code'       => $templateCode,
            'template_parameters' => array_merge([
                'student_name' => $displayName,
                'timestamp'    => $now,
            ], $parameters),
            'status'              => self::STATUS_STAGED_ONLY,
            'dispatched'          => false,
            'dispatched_at'       => null,
            'created_at'          => $now,
        ];

        // Deduplicate admission and order notifications by stable order/event identity
        $orderNumber = (string) ($parameters['order_number'] ?? '');
        $existing = get_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', true);
        if (!is_array($existing)) {
            $existing = [];
        }

        if ($orderNumber !== '') {
            foreach ($existing as $item) {
                if (($item['event'] ?? '') === $eventType &&
                    (($item['template_parameters']['order_number'] ?? '') === $orderNumber || ($item['order_number'] ?? '') === $orderNumber)) {
                    return $item; // Deduplicated return of existing contract
                }
            }
        }

        $contract['order_number'] = $orderNumber;

        // Write indexed record into wp_cnm_notification_logs when table exists
        $logId = $this->writeToNotificationLogsTable($recipientId, $eventType, $phone, $templateCode, $contract, $now);
        if ($logId > 0) {
            $contract['log_id'] = $logId;
        }

        // Maintain bounded usermeta mirror (capped at latest 50 contracts to avoid unbounded growth)
        $existing[] = $contract;
        if (count($existing) > 50) {
            $existing = array_slice($existing, -50);
        }

        $updated = update_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', $existing);
        if ($updated === false && get_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', true) !== $existing) {
            throw new RuntimeException('Failed to persist staged WhatsApp notification in recipient metadata.');
        }

        return $contract;
    }

    /**
     * Write staged contract into `wp_cnm_notification_logs` if the table is installed.
     */
    protected function writeToNotificationLogsTable(
        int $recipientId,
        string $eventType,
        string $phone,
        string $templateCode,
        array $contract,
        string $now
    ): int {
        global $wpdb;
        if (!isset($wpdb)) {
            return 0;
        }
        $table = $wpdb->prefix . 'cnm_notification_logs';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return 0;
        }

        $ok = $wpdb->insert($table, [
            'user_id'             => $recipientId,
            'channel'             => 'whatsapp',
            'event_type'          => substr($eventType, 0, 100),
            'recipient_target'    => substr($phone, 0, 255),
            'template_code'       => substr($templateCode, 0, 100),
            'status'              => 'staged',
            'provider'            => 'staged',
            'provider_message_id' => null,
            'payload_json'        => wp_json_encode($contract, JSON_UNESCAPED_UNICODE),
            'error_message'       => null,
            'created_at'          => $now,
        ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);

        return $ok ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Retrieve all staged notification contracts for a recipient.
     */
    public function getStagedContracts(int $recipientId): array
    {
        if ($recipientId <= 0) {
            return [];
        }

        $contracts = get_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', true);
        return is_array($contracts) ? $contracts : [];
    }
}
