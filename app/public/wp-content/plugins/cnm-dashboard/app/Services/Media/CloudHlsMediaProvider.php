<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Media;

use CNM\Dashboard\Contracts\MediaProviderInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Cloud-Ready Signed HLS Media Provider
 *
 * Supports signed, time-limited HLS (.m3u8) streaming across:
 * - Cloudflare Stream (RS256/HS256 signed JWT HLS manifest URL)
 * - Bunny Stream (SHA-256 token-authenticated HLS playlist URL with expiry & optional IP binding)
 * - AWS S3 / CloudFront HLS (signed CloudFront/S3 HLS URL)
 *
 * Includes direct-to-cloud presigned upload target generation (`createDirectUploadTarget`)
 * and automatic fail-safe delegation to `LocalFixtureMediaProvider` whenever the provider is
 * `local_fixture`, the reference is a local fixture file, or cloud signing keys are unconfigured.
 */
class CloudHlsMediaProvider implements MediaProviderInterface
{
    public const DRIVER_CLOUDFLARE = 'cloudflare_stream';
    public const DRIVER_BUNNY      = 'bunny_stream';
    public const DRIVER_S3_HLS     = 's3_hls';
    public const DRIVER_LOCAL      = 'local_fixture';

    public const SUPPORTED_DRIVERS = [
        self::DRIVER_CLOUDFLARE,
        self::DRIVER_BUNNY,
        self::DRIVER_S3_HLS,
        self::DRIVER_LOCAL,
    ];

    protected string $driver;

    /** @var array<string, mixed> */
    protected array $config;

    protected LocalFixtureMediaProvider $fallbackProvider;

    /**
     * @param string|null                   $driver           Active cloud driver or 'local_fixture'
     * @param array<string, mixed>          $config           Optional runtime config overrides (constants/env used otherwise)
     * @param LocalFixtureMediaProvider|null $fallbackProvider Local fallback provider
     */
    public function __construct(
        ?string $driver = null,
        array $config = [],
        ?LocalFixtureMediaProvider $fallbackProvider = null
    ) {
        $resolvedDriver = strtolower(trim((string) ($driver ?? $this->readEnv('CNM_MEDIA_PROVIDER', self::DRIVER_LOCAL))));
        if (!in_array($resolvedDriver, self::SUPPORTED_DRIVERS, true)) {
            $resolvedDriver = self::DRIVER_LOCAL;
        }

        $this->driver = $resolvedDriver;
        $this->config = $config;
        $this->fallbackProvider = $fallbackProvider ?? new LocalFixtureMediaProvider();
    }

    /**
     * Get the configured driver key.
     */
    public function getActiveDriver(): string
    {
        return $this->driver;
    }

    /**
     * Check whether the selected cloud driver has the minimum credentials required to sign streams.
     */
    public function isCloudConfigured(?string $driver = null): bool
    {
        $d = $driver ?? $this->driver;
        if ($d === self::DRIVER_CLOUDFLARE) {
            return $this->getConfig('cloudflare_signing_key', 'CNM_CLOUDFLARE_SIGNING_KEY') !== ''
                && $this->getConfig('cloudflare_customer_host', 'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN') !== '';
        }
        if ($d === self::DRIVER_BUNNY) {
            return $this->getConfig('bunny_token_key', 'CNM_BUNNY_TOKEN_KEY') !== ''
                && $this->getConfig('bunny_cdn_host', 'CNM_BUNNY_CDN_HOST') !== '';
        }
        if ($d === self::DRIVER_S3_HLS) {
            return $this->getConfig('cloudfront_domain', 'CNM_CLOUDFRONT_DOMAIN') !== ''
                && $this->getConfig('cloudfront_signing_key', 'CNM_CLOUDFRONT_PRIVATE_KEY') !== '';
        }
        return false;
    }

    /**
     * Return safe status metadata for Admin Curriculum Studio status pills.
     *
     * @return array{driver: string, label: string, cloud_ready: bool, fallback_active: bool, hls_enabled: bool}
     */
    public function getStatusSummary(): array
    {
        $cloudReady = $this->isCloudConfigured($this->driver);
        $labelMap = [
            self::DRIVER_CLOUDFLARE => 'Cloudflare Stream HLS',
            self::DRIVER_BUNNY      => 'Bunny Stream HLS',
            self::DRIVER_S3_HLS     => 'AWS S3 / CloudFront HLS',
            self::DRIVER_LOCAL      => 'Local Fixture MP4',
        ];
        return [
            'driver'          => $this->driver,
            'label'           => $labelMap[$this->driver] ?? 'Local Fixture MP4',
            'cloud_ready'     => $cloudReady,
            'fallback_active' => ($this->driver === self::DRIVER_LOCAL || !$cloudReady),
            'hls_enabled'     => ($this->driver !== self::DRIVER_LOCAL && $cloudReady),
        ];
    }

    /**
     * Generate a signed, time-limited playback session token + stream URL.
     * Automatically delegates to LocalFixtureMediaProvider when using local_fixture,
     * placeholder local fixtures, or when cloud credentials are not configured.
     *
     * @param int    $studentId
     * @param int    $lessonId
     * @param string $mediaReference
     * @param int    $expiresInSeconds
     * @return array{token: string, expires_at: int, stream_url: string, provider: string, stream_type?: string, mime_type?: string, fallback?: bool}
     */
    public function generatePlaybackSession(int $studentId, int $lessonId, string $mediaReference, int $expiresInSeconds = 3600): array
    {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Playback session requires positive student ID and lesson ID.');
        }

        $ref = trim($mediaReference);
        if ($this->shouldFallbackToLocal($ref)) {
            $session = $this->fallbackProvider->generatePlaybackSession($studentId, $lessonId, $ref !== '' ? $ref : 'sample_lecture.mp4', $expiresInSeconds);
            $session['stream_type'] = 'mp4';
            $session['mime_type']   = 'video/mp4';
            $session['fallback']    = ($this->driver !== self::DRIVER_LOCAL);
            return $session;
        }

        $ttl = max(60, $expiresInSeconds);
        $now = time();
        $expiresAt = $now + $ttl;

        if ($this->driver === self::DRIVER_CLOUDFLARE) {
            return $this->generateCloudflareSession($studentId, $lessonId, $ref, $now, $expiresAt);
        }

        if ($this->driver === self::DRIVER_BUNNY) {
            return $this->generateBunnySession($studentId, $lessonId, $ref, $now, $expiresAt);
        }

        if ($this->driver === self::DRIVER_S3_HLS) {
            return $this->generateS3HlsSession($studentId, $lessonId, $ref, $now, $expiresAt);
        }

        return $this->fallbackProvider->generatePlaybackSession($studentId, $lessonId, $ref, $ttl);
    }

    /**
     * Validate a playback session token against student and lesson identity.
     */
    public function validatePlaybackSession(string $token, int $studentId, int $lessonId): bool
    {
        if ($studentId <= 0 || $lessonId <= 0 || trim($token) === '') {
            return false;
        }

        // 1. Check structured Bunny / S3 signed tokens (prefixed) BEFORE generic 3-part JWT check
        if (str_starts_with($token, 'bunny.')) {
            return $this->validateBunnyToken($token, $studentId, $lessonId);
        }

        if (str_starts_with($token, 's3hls.')) {
            return $this->validateS3HlsToken($token, $studentId, $lessonId);
        }

        // 2. Check Cloudflare JWT (3 dot-separated parts)
        $dotParts = explode('.', $token);
        if (count($dotParts) === 3) {
            return $this->validateCloudflareJwt($token, $studentId, $lessonId);
        }

        // 3. Delegate standard 2-part HMAC tokens to LocalFixtureMediaProvider
        return $this->fallbackProvider->validatePlaybackSession($token, $studentId, $lessonId);
    }

    /**
     * Get the stream delivery URL for a validated playback session token.
     */
    public function getStreamUrl(string $token, int $studentId, int $lessonId): string
    {
        if (str_starts_with($token, 'bunny.') && $this->isCloudConfigured(self::DRIVER_BUNNY)) {
            $decoded = $this->decodePrefixedToken($token, 'bunny.');
            if ($decoded && !empty($decoded['stream_url'])) {
                return (string) $decoded['stream_url'];
            }
        }

        if (str_starts_with($token, 's3hls.') && $this->isCloudConfigured(self::DRIVER_S3_HLS)) {
            $decoded = $this->decodePrefixedToken($token, 's3hls.');
            if ($decoded && !empty($decoded['stream_url'])) {
                return (string) $decoded['stream_url'];
            }
        }

        $dotParts = explode('.', $token);
        if (count($dotParts) === 3 && $this->isCloudConfigured(self::DRIVER_CLOUDFLARE)) {
            $host = $this->normalizeHost($this->getConfig('cloudflare_customer_host', 'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN'));
            return sprintf('https://%s/%s/manifest/video.m3u8', $host, rawurlencode($token));
        }

        return $this->fallbackProvider->getStreamUrl($token, $studentId, $lessonId);
    }

    /**
     * Delegate local fixture path resolution to LocalFixtureMediaProvider so local media streaming
     * keeps working seamlessly when CloudHlsMediaProvider is bound as MediaProviderInterface.
     */
    public function resolveFixturePath(string $mediaReference = 'sample_lecture.mp4'): ?string
    {
        return $this->fallbackProvider->resolveFixturePath($mediaReference);
    }

    /**
     * Create presigned direct-to-cloud multipart/TUS upload target parameters for a lesson.
     * Falls back cleanly to local protected upload endpoint when cloud keys aren't configured.
     *
     * @param int                  $lessonId
     * @param array<string, mixed> $meta Optional metadata (filename, content_type, course_id, section_id, chapter_title, max_duration_seconds)
     * @return array<string, mixed>
     */
    public function createDirectUploadTarget(int $lessonId, array $meta = []): array
    {
        if ($lessonId <= 0) {
            throw new InvalidArgumentException('Lesson ID must be a positive integer.');
        }

        $now = time();
        $expiresAt = $now + max(300, min(7200, (int) ($meta['expires_in'] ?? 1800)));
        $filename = sanitize_file_name((string) ($meta['filename'] ?? ("lesson-{$lessonId}.mp4")));
        if ($filename === '') {
            $filename = "lesson-{$lessonId}.mp4";
        }
        $contentType = sanitize_text_field((string) ($meta['content_type'] ?? 'video/mp4'));
        $maxDuration = max(60, (int) ($meta['max_duration_seconds'] ?? 14400));

        if ($this->driver === self::DRIVER_CLOUDFLARE && $this->isCloudConfigured(self::DRIVER_CLOUDFLARE)) {
            $accountId = $this->getConfig('cloudflare_account_id', 'CNM_CLOUDFLARE_ACCOUNT_ID', 'cf-account');
            $uploadId = 'cf_' . bin2hex(random_bytes(12));
            $uploadUrl = sprintf(
                'https://upload.videodelivery.net/tus/%s?expiry=%d',
                $uploadId,
                $expiresAt
            );

            return [
                'provider'        => self::DRIVER_CLOUDFLARE,
                'mode'            => 'direct_cloud_tus',
                'is_live_cloud'   => true,
                'lesson_id'       => $lessonId,
                'video_reference' => 'cloudflare://' . $uploadId,
                'method'          => 'POST',
                'upload_url'      => $uploadUrl,
                'api_endpoint'    => sprintf('https://api.cloudflare.com/client/v4/accounts/%s/stream/direct_upload', rawurlencode($accountId)),
                'expires_at'      => $expiresAt,
                'headers'         => [
                    'Tus-Resumable' => '1.0.0',
                    'Content-Type'  => $contentType,
                ],
                'fields'          => [
                    'maxDurationSeconds'    => $maxDuration,
                    'requireSignedURLs'     => true,
                    'allowedOrigins'        => [$this->getSiteHost()],
                    'meta_lesson_id'        => (string) $lessonId,
                    'meta_filename'         => $filename,
                ],
                'multipart'       => [
                    'protocol'        => 'tus',
                    'chunk_size_bytes'=> 5242880,
                ],
            ];
        }

        if ($this->driver === self::DRIVER_BUNNY && $this->isCloudConfigured(self::DRIVER_BUNNY)) {
            $libraryId = $this->getConfig('bunny_library_id', 'CNM_BUNNY_LIBRARY_ID', '0');
            $apiKey    = $this->getConfig('bunny_api_key', 'CNM_BUNNY_API_KEY', $this->getConfig('bunny_token_key', 'CNM_BUNNY_TOKEN_KEY'));
            $videoGuid = sprintf(
                '%s-%s-%s-%s-%s',
                bin2hex(random_bytes(4)),
                bin2hex(random_bytes(2)),
                bin2hex(random_bytes(2)),
                bin2hex(random_bytes(2)),
                bin2hex(random_bytes(6))
            );
            $authSig = hash('sha256', $libraryId . $apiKey . $expiresAt . $videoGuid);

            return [
                'provider'        => self::DRIVER_BUNNY,
                'mode'            => 'direct_cloud_tus',
                'is_live_cloud'   => true,
                'lesson_id'       => $lessonId,
                'video_reference' => 'bunny://' . $videoGuid,
                'video_guid'      => $videoGuid,
                'method'          => 'PUT',
                'upload_url'      => sprintf('https://video.bunnycdn.com/library/%s/videos/%s', rawurlencode($libraryId), rawurlencode($videoGuid)),
                'tus_endpoint'    => 'https://video.bunnycdn.com/tusupload',
                'expires_at'      => $expiresAt,
                'headers'         => [
                    'AuthorizationSignature' => $authSig,
                    'AuthorizationExpire'    => (string) $expiresAt,
                    'VideoId'                => $videoGuid,
                    'LibraryId'              => $libraryId,
                    'Content-Type'           => $contentType,
                ],
                'multipart'       => [
                    'protocol'        => 'tus',
                    'chunk_size_bytes'=> 5242880,
                ],
            ];
        }

        if ($this->driver === self::DRIVER_S3_HLS && $this->isCloudConfigured(self::DRIVER_S3_HLS)) {
            $bucket    = $this->getConfig('s3_bucket', 'CNM_S3_HLS_BUCKET', 'cnm-hls-media');
            $region    = $this->getConfig('s3_region', 'CNM_S3_HLS_REGION', 'ap-south-1');
            $accessKey = $this->getConfig('s3_access_key', 'CNM_S3_ACCESS_KEY', $this->getConfig('cloudfront_key_pair_id', 'CNM_CLOUDFRONT_KEY_PAIR_ID', 'CNMKEY'));
            $secretKey = $this->getConfig('s3_secret_key', 'CNM_S3_SECRET_KEY', $this->getConfig('cloudfront_signing_key', 'CNM_CLOUDFRONT_PRIVATE_KEY'));
            $objectKey = sprintf('raw/lesson-%d/%d-%s', $lessonId, $now, $filename);
            $amzDate   = gmdate('Ymd\THis\Z', $now);
            $dateStamp = gmdate('Ymd', $now);
            $credential = "{$accessKey}/{$dateStamp}/{$region}/s3/aws4_request";

            $policyArr = [
                'expiration' => gmdate('Y-m-d\TH:i:s\Z', $expiresAt),
                'conditions' => [
                    ['bucket' => $bucket],
                    ['key' => $objectKey],
                    ['Content-Type' => $contentType],
                    ['x-amz-algorithm' => 'AWS4-HMAC-SHA256'],
                    ['x-amz-credential' => $credential],
                    ['x-amz-date' => $amzDate],
                    ['content-length-range', 1, 2147483648],
                ],
            ];
            $policyB64 = base64_encode((string) json_encode($policyArr));
            $kDate     = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
            $kRegion   = hash_hmac('sha256', $region, $kDate, true);
            $kService  = hash_hmac('sha256', 's3', $kRegion, true);
            $kSigning  = hash_hmac('sha256', 'aws4_request', $kService, true);
            $signature = hash_hmac('sha256', $policyB64, $kSigning);

            return [
                'provider'        => self::DRIVER_S3_HLS,
                'mode'            => 'direct_s3_post',
                'is_live_cloud'   => true,
                'lesson_id'       => $lessonId,
                'video_reference' => 's3://' . $objectKey,
                'object_key'      => $objectKey,
                'method'          => 'POST',
                'upload_url'      => sprintf('https://%s.s3.%s.amazonaws.com/', rawurlencode($bucket), rawurlencode($region)),
                'expires_at'      => $expiresAt,
                'fields'          => [
                    'key'              => $objectKey,
                    'Content-Type'     => $contentType,
                    'Policy'           => $policyB64,
                    'X-Amz-Algorithm'  => 'AWS4-HMAC-SHA256',
                    'X-Amz-Credential' => $credential,
                    'X-Amz-Date'       => $amzDate,
                    'X-Amz-Signature'  => $signature,
                ],
                'multipart'       => [
                    'protocol'        => 's3_multipart',
                    'chunk_size_bytes'=> 10485760,
                ],
            ];
        }

        // Fail-safe local protected media upload target
        $localUploadUrl = function_exists('rest_url')
            ? rest_url("cnm-dashboard/v1/courses/admin/lessons/{$lessonId}/upload-media")
            : "/wp-json/cnm-dashboard/v1/courses/admin/lessons/{$lessonId}/upload-media";

        return [
            'provider'        => self::DRIVER_LOCAL,
            'configured_driver' => $this->driver,
            'mode'            => 'local_protected_upload',
            'is_live_cloud'   => false,
            'fallback'        => true,
            'lesson_id'       => $lessonId,
            'video_reference' => $filename,
            'method'          => 'POST',
            'upload_url'      => $localUploadUrl,
            'expires_at'      => $expiresAt,
            'accepted_types'  => ['video/mp4', 'application/x-mpegURL', 'application/vnd.apple.mpegurl'],
            'max_bytes'       => 536870912,
            'status_notice'   => 'Cloud HLS keys are not configured in this environment; using fail-safe local protected media upload.',
        ];
    }

    /**
     * Determine whether this request should delegate to LocalFixtureMediaProvider.
     */
    protected function shouldFallbackToLocal(string $mediaReference): bool
    {
        if ($this->driver === self::DRIVER_LOCAL) {
            return true;
        }
        if (!$this->isCloudConfigured($this->driver)) {
            return true;
        }
        $lower = strtolower($mediaReference);
        if ($lower === '' || $lower === 'sample_lecture.mp4' || basename($lower) === 'sample_lecture.mp4') {
            return true;
        }
        if (str_ends_with($lower, '.mp4') && !str_contains($lower, '://')) {
            return true;
        }
        return false;
    }

    /**
     * Cloudflare Stream RS256/HS256 signed JWT HLS playback session.
     */
    protected function generateCloudflareSession(int $studentId, int $lessonId, string $mediaRef, int $now, int $expiresAt): array
    {
        $videoUid = $this->stripScheme($mediaRef, 'cloudflare://');
        $keyId    = $this->getConfig('cloudflare_signing_key_id', 'CNM_CLOUDFLARE_SIGNING_KEY_ID', 'cnm-cf-kid');
        $rawKey   = $this->getConfig('cloudflare_signing_key', 'CNM_CLOUDFLARE_SIGNING_KEY');
        $host     = $this->normalizeHost($this->getConfig('cloudflare_customer_host', 'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN'));

        $pemKey = $this->maybeDecodePem($rawKey);
        $useRs256 = ($pemKey !== null && function_exists('openssl_sign'));
        $alg = $useRs256 ? 'RS256' : 'HS256';

        $header = [
            'alg' => $alg,
            'kid' => $keyId,
            'typ' => 'JWT',
        ];
        $claims = [
            'sub'            => $videoUid,
            'kid'            => $keyId,
            'iat'            => $now,
            'nbf'            => $now - 30,
            'exp'            => $expiresAt,
            'downloadable'   => false,
            'cnm_student_id' => $studentId,
            'cnm_lesson_id'  => $lessonId,
            'accessRules'    => [
                ['type' => 'any', 'action' => 'allow'],
            ],
        ];

        $signingInput = $this->base64UrlEncode((string) json_encode($header))
            . '.'
            . $this->base64UrlEncode((string) json_encode($claims));

        if ($useRs256) {
            $sigBin = '';
            $ok = openssl_sign($signingInput, $sigBin, $pemKey, OPENSSL_ALGO_SHA256);
            if (!$ok) {
                throw new RuntimeException('Failed to sign Cloudflare Stream JWT with RSA private key.');
            }
            $signature = $this->base64UrlEncode($sigBin);
        } else {
            $signature = $this->base64UrlEncode(hash_hmac('sha256', $signingInput, $rawKey, true));
        }

        $jwt = $signingInput . '.' . $signature;
        $streamUrl = sprintf('https://%s/%s/manifest/video.m3u8', $host, $jwt);

        return [
            'token'       => $jwt,
            'expires_at'  => $expiresAt,
            'stream_url'  => $streamUrl,
            'provider'    => self::DRIVER_CLOUDFLARE,
            'stream_type' => 'hls',
            'mime_type'   => 'application/vnd.apple.mpegurl',
            'algorithm'   => $alg,
        ];
    }

    /**
     * Validate a Cloudflare Stream JWT (RS256 or HS256).
     */
    protected function validateCloudflareJwt(string $jwt, int $studentId, int $lessonId): bool
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return false;
        }
        [$encHeader, $encPayload, $encSig] = $parts;
        $header  = json_decode($this->base64UrlDecode($encHeader), true);
        $payload = json_decode($this->base64UrlDecode($encPayload), true);
        if (!is_array($header) || !is_array($payload)) {
            return false;
        }

        $rawKey = $this->getConfig('cloudflare_signing_key', 'CNM_CLOUDFLARE_SIGNING_KEY');
        if ($rawKey === '') {
            return false;
        }

        $signingInput = $encHeader . '.' . $encPayload;
        $sigBytes = $this->base64UrlDecode($encSig);
        $alg = (string) ($header['alg'] ?? '');

        if ($alg === 'RS256') {
            $pubKey = $this->getConfig('cloudflare_public_key', 'CNM_CLOUDFLARE_PUBLIC_KEY');
            $verifyKey = $pubKey !== '' ? $this->maybeDecodePem($pubKey) : null;
            if ($verifyKey === null) {
                $privPem = $this->maybeDecodePem($rawKey);
                if ($privPem !== null && function_exists('openssl_pkey_get_private')) {
                    $res = openssl_pkey_get_private($privPem);
                    $details = $res ? openssl_pkey_get_details($res) : false;
                    if (is_array($details) && !empty($details['key'])) {
                        $verifyKey = (string) $details['key'];
                    }
                }
            }
            if ($verifyKey === null || !function_exists('openssl_verify')) {
                return false;
            }
            if (openssl_verify($signingInput, $sigBytes, $verifyKey, OPENSSL_ALGO_SHA256) !== 1) {
                return false;
            }
        } elseif ($alg === 'HS256') {
            $expected = hash_hmac('sha256', $signingInput, $rawKey, true);
            if (!hash_equals($expected, $sigBytes)) {
                return false;
            }
        } else {
            return false;
        }

        if (empty($payload['exp']) || (int) $payload['exp'] < time()) {
            return false;
        }
        if ((int) ($payload['cnm_student_id'] ?? 0) !== $studentId) {
            return false;
        }
        if ((int) ($payload['cnm_lesson_id'] ?? 0) !== $lessonId) {
            return false;
        }

        return true;
    }

    /**
     * Bunny Stream SHA-256 Token-Authenticated HLS playlist URL with expiry and optional IP binding.
     */
    protected function generateBunnySession(int $studentId, int $lessonId, string $mediaRef, int $now, int $expiresAt): array
    {
        $videoGuid = $this->stripScheme($mediaRef, 'bunny://');
        $cdnHost   = $this->normalizeHost($this->getConfig('bunny_cdn_host', 'CNM_BUNNY_CDN_HOST'));
        $tokenKey  = $this->getConfig('bunny_token_key', 'CNM_BUNNY_TOKEN_KEY');
        $bindIp    = (bool) ($this->config['bunny_bind_ip'] ?? ($this->readEnv('CNM_BUNNY_BIND_IP', '0') === '1'));
        $clientIp  = $bindIp ? $this->resolveClientIp() : '';

        $tokenPath = '/' . ltrim($videoGuid, '/') . '/';
        $playlistPath = rtrim($tokenPath, '/') . '/playlist.m3u8';
        $paramData = sprintf('cnm_lid=%d&cnm_sid=%d&token_path=%s', $lessonId, $studentId, $tokenPath);

        $hashableBase = $tokenKey . $tokenPath . $expiresAt . $clientIp . $paramData;
        $rawHash = hash('sha256', $hashableBase, true);
        $urlToken = $this->base64UrlEncode($rawHash);

        $streamUrl = sprintf(
            'https://%s%s?token=%s&token_path=%s&expires=%d&cnm_sid=%d&cnm_lid=%d',
            $cdnHost,
            $playlistPath,
            rawurlencode($urlToken),
            rawurlencode($tokenPath),
            $expiresAt,
            $studentId,
            $lessonId
        );

        $sessionPayload = [
            'prov'       => self::DRIVER_BUNNY,
            'sub'        => $studentId,
            'lesson_id'  => $lessonId,
            'video_guid' => $videoGuid,
            'token_path' => $tokenPath,
            'url_token'  => $urlToken,
            'client_ip'  => $clientIp,
            'iat'        => $now,
            'exp'        => $expiresAt,
            'stream_url' => $streamUrl,
        ];
        $encoded = $this->base64UrlEncode((string) json_encode($sessionPayload));
        $mac = hash_hmac('sha256', $encoded, $tokenKey);
        $wrappedToken = 'bunny.' . $encoded . '.' . $mac;

        return [
            'token'       => $wrappedToken,
            'url_token'   => $urlToken,
            'expires_at'  => $expiresAt,
            'stream_url'  => $streamUrl,
            'provider'    => self::DRIVER_BUNNY,
            'stream_type' => 'hls',
            'mime_type'   => 'application/vnd.apple.mpegurl',
            'ip_bound'    => ($clientIp !== ''),
        ];
    }

    /**
     * Validate a Bunny Stream session token.
     */
    protected function validateBunnyToken(string $token, int $studentId, int $lessonId): bool
    {
        $tokenKey = $this->getConfig('bunny_token_key', 'CNM_BUNNY_TOKEN_KEY');
        if ($tokenKey === '') {
            return false;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== 'bunny') {
            return false;
        }
        [, $encoded, $providedMac] = $parts;
        $expectedMac = hash_hmac('sha256', $encoded, $tokenKey);
        if (!hash_equals($expectedMac, $providedMac)) {
            return false;
        }
        $payload = json_decode($this->base64UrlDecode($encoded), true);
        if (!is_array($payload)) {
            return false;
        }
        if (empty($payload['exp']) || (int) $payload['exp'] < time()) {
            return false;
        }
        if ((int) ($payload['sub'] ?? 0) !== $studentId || (int) ($payload['lesson_id'] ?? 0) !== $lessonId) {
            return false;
        }
        $tokenPath = (string) ($payload['token_path'] ?? '');
        $clientIp  = (string) ($payload['client_ip'] ?? '');
        $paramData = sprintf('cnm_lid=%d&cnm_sid=%d&token_path=%s', $lessonId, $studentId, $tokenPath);
        $expectedUrlToken = $this->base64UrlEncode(hash('sha256', $tokenKey . $tokenPath . (int) $payload['exp'] . $clientIp . $paramData, true));
        return hash_equals($expectedUrlToken, (string) ($payload['url_token'] ?? ''));
    }

    /**
     * AWS S3 / CloudFront signed HLS session.
     */
    protected function generateS3HlsSession(int $studentId, int $lessonId, string $mediaRef, int $now, int $expiresAt): array
    {
        $objectKey  = ltrim($this->stripScheme($mediaRef, 's3://'), '/');
        if (!str_ends_with(strtolower($objectKey), '.m3u8')) {
            $objectKey = rtrim($objectKey, '/') . '/master.m3u8';
        }
        $domain     = $this->normalizeHost($this->getConfig('cloudfront_domain', 'CNM_CLOUDFRONT_DOMAIN'));
        $keyPairId  = $this->getConfig('cloudfront_key_pair_id', 'CNM_CLOUDFRONT_KEY_PAIR_ID', 'CNMCFKEY');
        $rawKey     = $this->getConfig('cloudfront_signing_key', 'CNM_CLOUDFRONT_PRIVATE_KEY');

        $resourceUrl = sprintf('https://%s/%s', $domain, $objectKey);
        $policy = (string) json_encode([
            'Statement' => [[
                'Resource'  => $resourceUrl,
                'Condition' => [
                    'DateLessThan' => ['AWS:EpochTime' => $expiresAt],
                ],
            ]],
        ], JSON_UNESCAPED_SLASHES);

        $pemKey = $this->maybeDecodePem($rawKey);
        if ($pemKey !== null && function_exists('openssl_sign')) {
            $sigBin = '';
            $ok = openssl_sign($policy, $sigBin, $pemKey, OPENSSL_ALGO_SHA1);
            if (!$ok) {
                throw new RuntimeException('Failed to sign CloudFront HLS policy.');
            }
            $cfSig = $this->cfSafeBase64($sigBin);
        } else {
            $cfSig = $this->cfSafeBase64(hash_hmac('sha256', $policy . "|{$studentId}|{$lessonId}", $rawKey, true));
        }

        $streamUrl = sprintf(
            '%s?Expires=%d&Signature=%s&Key-Pair-Id=%s&cnm_sid=%d&cnm_lid=%d',
            $resourceUrl,
            $expiresAt,
            rawurlencode($cfSig),
            rawurlencode($keyPairId),
            $studentId,
            $lessonId
        );

        $sessionPayload = [
            'prov'       => self::DRIVER_S3_HLS,
            'sub'        => $studentId,
            'lesson_id'  => $lessonId,
            'object_key' => $objectKey,
            'iat'        => $now,
            'exp'        => $expiresAt,
            'stream_url' => $streamUrl,
        ];
        $encoded = $this->base64UrlEncode((string) json_encode($sessionPayload));
        $mac = hash_hmac('sha256', $encoded, $rawKey);

        return [
            'token'       => 's3hls.' . $encoded . '.' . $mac,
            'expires_at'  => $expiresAt,
            'stream_url'  => $streamUrl,
            'provider'    => self::DRIVER_S3_HLS,
            'stream_type' => 'hls',
            'mime_type'   => 'application/vnd.apple.mpegurl',
        ];
    }

    /**
     * Validate an S3 / CloudFront HLS session token.
     */
    protected function validateS3HlsToken(string $token, int $studentId, int $lessonId): bool
    {
        $rawKey = $this->getConfig('cloudfront_signing_key', 'CNM_CLOUDFRONT_PRIVATE_KEY');
        if ($rawKey === '') {
            return false;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== 's3hls') {
            return false;
        }
        [, $encoded, $providedMac] = $parts;
        if (!hash_equals(hash_hmac('sha256', $encoded, $rawKey), $providedMac)) {
            return false;
        }
        $payload = json_decode($this->base64UrlDecode($encoded), true);
        if (!is_array($payload)) {
            return false;
        }
        if (empty($payload['exp']) || (int) $payload['exp'] < time()) {
            return false;
        }
        return (int) ($payload['sub'] ?? 0) === $studentId && (int) ($payload['lesson_id'] ?? 0) === $lessonId;
    }

    protected function decodePrefixedToken(string $token, string $prefix): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || ($parts[0] . '.') !== $prefix) {
            return null;
        }
        $decoded = json_decode($this->base64UrlDecode($parts[1]), true);
        return is_array($decoded) ? $decoded : null;
    }

    protected function getConfig(string $configKey, string $constOrEnv, string $default = ''): string
    {
        if (array_key_exists($configKey, $this->config) && is_scalar($this->config[$configKey])) {
            return trim((string) $this->config[$configKey]);
        }
        return trim($this->readEnv($constOrEnv, $default));
    }

    protected function readEnv(string $name, string $default = ''): string
    {
        if (defined($name)) {
            $val = constant($name);
            if (is_scalar($val) && trim((string) $val) !== '') {
                return trim((string) $val);
            }
        }
        $env = getenv($name);
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        return $default;
    }

    protected function normalizeHost(string $host): string
    {
        $clean = preg_replace('#^https?://#i', '', trim($host));
        return rtrim((string) $clean, '/');
    }

    protected function stripScheme(string $ref, string $scheme): string
    {
        $trimmed = trim($ref);
        if (str_starts_with(strtolower($trimmed), strtolower($scheme))) {
            return substr($trimmed, strlen($scheme));
        }
        return $trimmed;
    }

    protected function maybeDecodePem(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        if (str_contains($trimmed, '-----BEGIN ')) {
            return $trimmed;
        }
        $decoded = base64_decode($trimmed, true);
        if (is_string($decoded) && str_contains($decoded, '-----BEGIN ')) {
            return $decoded;
        }
        return null;
    }

    protected function resolveClientIp(): string
    {
        if (!empty($this->config['client_ip']) && is_string($this->config['client_ip'])) {
            return trim($this->config['client_ip']);
        }
        return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '';
    }

    protected function getSiteHost(): string
    {
        if (function_exists('home_url')) {
            $host = parse_url(home_url(), PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                return $host;
            }
        }
        return 'cnm-student-dashboard.local';
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function base64UrlDecode(string $data): string
    {
        $rem = strlen($data) % 4;
        if ($rem > 0) {
            $data .= str_repeat('=', 4 - $rem);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return is_string($decoded) ? $decoded : '';
    }

    protected function cfSafeBase64(string $binary): string
    {
        return str_replace(['+', '=', '/'], ['-', '_', '~'], base64_encode($binary));
    }
}
