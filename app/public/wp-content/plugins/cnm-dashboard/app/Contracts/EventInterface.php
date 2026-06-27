<?php
namespace CNM\Dashboard\Contracts;

/**
 * Domain Event Contract.
 *
 * Enforces methods to access event details, payloads, and timestamps.
 */
interface EventInterface {
    /**
     * Get the name of the event.
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Get the student ID associated with the event.
     *
     * @return int
     */
    public function getStudentId(): int;

    /**
     * Get the event payload parameters.
     *
     * @return array
     */
    public function getPayload(): array;

    /**
     * Get the timestamp when the event was triggered.
     *
     * @return int
     */
    public function getTimestamp(): int;
}
