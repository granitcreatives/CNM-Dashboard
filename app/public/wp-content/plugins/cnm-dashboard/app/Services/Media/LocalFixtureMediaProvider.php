<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Media;

use CNM\Dashboard\Contracts\MediaProviderInterface;
use InvalidArgumentException;

/**
 * Local Fixture Media Provider
 *
 * Implements local test fixture playback delivery using cryptographically signed,
 * time-limited HMAC playback session tokens bound explicitly to student ID and lesson ID.
 * Prevents naked public URLs, unverified links, or parameter tampering.
 */
class LocalFixtureMediaProvider implements MediaProviderInterface {
    public const PROVIDER_KEY = 'local_fixture';

    /**
     * Secret key used for signing session tokens.
     */
    protected ?string $secretKey = null;

    /**
     * Constructor.
     *
     * @param string|null $secretKey Optional custom secret key. Defaults to WordPress auth salt.
     */
    public function __construct(?string $secretKey = null) {
        $this->secretKey = $secretKey;
    }

    /**
     * Resolve the signing secret.
     * Fails closed without configuration; does not use hardcoded secret fallbacks.
     */
    protected function getSecretKey(): string {
        if (!empty($this->secretKey)) {
            return $this->secretKey;
        }

        if (function_exists('wp_salt')) {
            $salt = wp_salt('auth');
            if (!empty($salt)) {
                return $salt;
            }
        }

        if (defined('AUTH_KEY') && !empty(AUTH_KEY)) {
            return AUTH_KEY;
        }

        throw new \RuntimeException('Media playback signing secret is not configured. Failing closed.');
    }

    /**
     * Generate a signed, time-limited playback session token for an authorized student and lesson.
     *
     * @param int    $studentId
     * @param int    $lessonId
     * @param string $mediaReference
     * @param int    $expiresInSeconds
     * @return array{token: string, expires_at: int, stream_url: string, provider: string}
     */
    public function generatePlaybackSession(int $studentId, int $lessonId, string $mediaReference, int $expiresInSeconds = 3600): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException("Playback session requires positive student ID and lesson ID.");
        }

        $now = time();
        $expiresAt = $now + max(60, $expiresInSeconds);
        $nonce = bin2hex(random_bytes(16));

        $payload = [
            'sub'       => $studentId,
            'lesson_id' => $lessonId,
            'media_ref' => $mediaReference,
            'iat'       => $now,
            'exp'       => $expiresAt,
            'nonce'     => $nonce,
            'prov'      => self::PROVIDER_KEY,
        ];

        $encodedPayload = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $encodedPayload, $this->getSecretKey());
        $token = $encodedPayload . '.' . $signature;

        $streamUrl = $this->getStreamUrl($token, $studentId, $lessonId);

        return [
            'token'      => $token,
            'expires_at' => $expiresAt,
            'stream_url' => $streamUrl,
            'provider'   => self::PROVIDER_KEY,
        ];
    }

    /**
     * Validate a playback session token against the student and lesson.
     *
     * @param string $token
     * @param int    $studentId
     * @param int    $lessonId
     * @return bool
     */
    public function validatePlaybackSession(string $token, int $studentId, int $lessonId): bool {
        if ($studentId <= 0 || $lessonId <= 0 || empty($token)) {
            return false;
        }

        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return false;
        }

        [$encodedPayload, $providedSignature] = $parts;

        // Verify HMAC signature using timing-safe comparison
        $expectedSignature = hash_hmac('sha256', $encodedPayload, $this->getSecretKey());
        if (!hash_equals($expectedSignature, $providedSignature)) {
            return false;
        }

        // Decode payload
        $padded = str_pad($encodedPayload, strlen($encodedPayload) % 4 === 0 ? strlen($encodedPayload) : strlen($encodedPayload) + 4 - (strlen($encodedPayload) % 4), '=');
        $decodedJson = base64_decode(strtr($padded, '-_', '+/'));
        if ($decodedJson === false) {
            return false;
        }

        $payload = json_decode($decodedJson, true);
        if (!is_array($payload)) {
            return false;
        }

        // Check expiration
        if (empty($payload['exp']) || (int) $payload['exp'] < time()) {
            return false; // Token expired
        }

        // Verify bound student and lesson identities
        if ((int) ($payload['sub'] ?? 0) !== $studentId) {
            return false; // Subject mismatch (cross-student tampering)
        }

        if ((int) ($payload['lesson_id'] ?? 0) !== $lessonId) {
            return false; // Lesson mismatch
        }

        return true;
    }

    /**
     * Resolve the absolute path to a protected media fixture stored outside the public web root.
     * Enforces explicit file resolution: unknown or missing references return null (leading to 404),
     * and will NOT silently fall back to sample_lecture.mp4.
     * Contains zero hardcoded OS-specific paths.
     *
     * @param string $mediaReference
     * @return string|null
     */
    public function resolveFixturePath(string $mediaReference = 'sample_lecture.mp4'): ?string {
        $filename = basename(trim($mediaReference));
        if (empty($filename)) {
            return null;
        }

        // Base directories strictly outside public web root:
        // 1. protected_resources/videos (author-uploaded lecture videos)
        // 2. protected_fixtures (test fixture videos)
        $baseAppDir = defined('ABSPATH')
            ? dirname(untrailingslashit(ABSPATH))
            : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app';

        $protectedVideosDir   = $baseAppDir . '/protected_resources/videos';
        $protectedFixturesDir = $baseAppDir . '/protected_fixtures';

        // Explicit candidates for the explicit reference only
        $candidates = [
            $protectedVideosDir . '/' . $filename,
            $protectedFixturesDir . '/' . $filename,
        ];
        if (pathinfo($filename, PATHINFO_EXTENSION) === '') {
            $candidates[] = $protectedVideosDir . '/' . $filename . '.mp4';
            $candidates[] = $protectedFixturesDir . '/' . $filename . '.mp4';
        }

        foreach ($candidates as $candidate) {
            if (file_exists($candidate) && is_file($candidate)) {
                return $candidate;
            }
        }

        // Unknown or missing reference returns null (no silent fallbacks)
        return null;
    }

    /**
     * Get the stream delivery URL for the validated playback session.
     *
     * @param string $token
     * @param int    $studentId
     * @param int    $lessonId
     * @return string
     */
    public function getStreamUrl(string $token, int $studentId, int $lessonId): string {
        $baseUrl = function_exists('rest_url')
            ? rest_url("cnm-dashboard/v1/courses/lessons/{$lessonId}/media")
            : "/wp-json/cnm-dashboard/v1/courses/lessons/{$lessonId}/media";

        return add_query_arg([
            'session_token' => $token,
            'student_id'    => $studentId,
        ], $baseUrl);
    }
}
