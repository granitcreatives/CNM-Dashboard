<?php
declare(strict_types=1);

namespace CNM\Dashboard\Contracts;

/**
 * Replaceable Interface for WhatsApp Event Notification Services.
 *
 * Distinguishes prepared event contracts from actual working message delivery.
 * In development and local validation environments, contracts are staged without external dispatch.
 */
interface WhatsAppNotificationServiceInterface {
    /**
     * Stage an event notification contract into persistent storage.
     *
     * @param string $eventType   The domain event trigger (e.g. 'lecture_completed').
     * @param int    $recipientId The student or parent WP user ID.
     * @param array  $parameters  Contextual template payload parameters.
     * @return array The prepared notification contract representation.
     */
    public function stageNotificationContract(string $eventType, int $recipientId, array $parameters): array;

    /**
     * Check if live external message delivery is currently enabled.
     *
     * @return bool False in staging/local environments.
     */
    public function isLiveDeliveryEnabled(): bool;

    /**
     * Get the delivery status label (e.g. 'staged_contract_only' vs 'dispatched').
     *
     * @return string
     */
    public function getDeliveryStatus(): string;

    /**
     * Retrieve all staged notification contracts for a recipient.
     *
     * @param int $recipientId
     * @return array
     */
    public function getStagedContracts(int $recipientId): array;
}
