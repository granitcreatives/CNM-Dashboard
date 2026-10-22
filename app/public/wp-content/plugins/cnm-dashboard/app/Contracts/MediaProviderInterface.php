<?php
declare(strict_types=1);

namespace CNM\Dashboard\Contracts;

/**
 * Interface for replaceable Media Delivery Providers.
 * Provides signed, time-limited playback session tokens without exposing naked public URLs or unverified links.
 */
interface MediaProviderInterface {
    /**
     * Generate a signed, time-limited playback session token for an authorized student and lesson.
     *
     * @param int    $studentId
     * @param int    $lessonId
     * @param string $mediaReference
     * @param int    $expiresInSeconds
     * @return array{token: string, expires_at: int, stream_url: string, provider: string}
     */
    public function generatePlaybackSession(int $studentId, int $lessonId, string $mediaReference, int $expiresInSeconds = 3600): array;

    /**
     * Validate a playback session token against the student and lesson.
     *
     * @param string $token
     * @param int    $studentId
     * @param int    $lessonId
     * @return bool
     */
    public function validatePlaybackSession(string $token, int $studentId, int $lessonId): bool;

    /**
     * Get the stream delivery URL for the validated playback session.
     *
     * @param string $token
     * @param int    $studentId
     * @param int    $lessonId
     * @return string
     */
    public function getStreamUrl(string $token, int $studentId, int $lessonId): string;
}
