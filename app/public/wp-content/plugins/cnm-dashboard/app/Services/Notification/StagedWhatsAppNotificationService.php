<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Notification;

use CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface;
use InvalidArgumentException;

/**
 * Staged WhatsApp Notification Service
 *
 * Implements a replaceable boundary that prepares and stages structured WhatsApp notification
 * event contracts into persistent database storage. Strictly isolates contract validation
 * from live network transmission, guaranteeing zero outbound HTTP/network requests in
 * local and staging environments.
 */
class StagedWhatsAppNotificationService implements WhatsAppNotificationServiceInterface {
    public const STATUS_STAGED_ONLY = 'staged_contract_only';

    /**
     * Known event-to-template mappings.
     */
    protected const TEMPLATE_MAP = [
        'lecture_completed'      => 'CNM_LECTURE_COMPLETION_V1',
        'course_completed'       => 'CNM_COURSE_COMPLETION_V1',
        'test_attempt_submitted' => 'CNM_TEST_RESULT_MILESTONE_V1',
        'streak_milestone'       => 'CNM_STREAK_MILESTONE_V1',
    ];

    /**
     * Check if live external message delivery is enabled.
     * Always returns false in this environment to protect against unverified external calls.
     */
    public function isLiveDeliveryEnabled(): bool {
        return false;
    }

    /**
     * Get active delivery status label.
     */
    public function getDeliveryStatus(): string {
        return self::STATUS_STAGED_ONLY;
    }

    /**
     * Stage an event notification contract into persistent user metadata.
     *
     * @param string $eventType
     * @param int    $recipientId
     * @param array  $parameters
     * @return array
     */
    public function stageNotificationContract(string $eventType, int $recipientId, array $parameters): array {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException("Recipient ID must be a positive integer.");
        }

        $user = get_userdata($recipientId);
        $displayName = $user ? $user->display_name : "Student #{$recipientId}";
        $phone = (string) get_user_meta($recipientId, 'phone_number', true);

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

        // Persist into recipient user metadata
        $existing = get_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', true);
        if (!is_array($existing)) {
            $existing = [];
        }
        $existing[] = $contract;
        update_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', $existing);

        return $contract;
    }

    /**
     * Retrieve all staged notification contracts for a recipient.
     */
    public function getStagedContracts(int $recipientId): array {
        if ($recipientId <= 0) {
            return [];
        }

        $contracts = get_user_meta($recipientId, '_cnm_staged_whatsapp_notifications', true);
        return is_array($contracts) ? $contracts : [];
    }
}
