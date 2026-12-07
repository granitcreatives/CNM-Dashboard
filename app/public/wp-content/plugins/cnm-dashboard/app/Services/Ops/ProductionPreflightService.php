<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Ops;

use CNM\Dashboard\Commerce\GstInvoiceService;
use CNM\Dashboard\Database\TableInstaller;
use Throwable;

/**
 * Production Readiness & Preflight Verification Service.
 *
 * Inspects production credentials, database connectivity, schema parity,
 * transactional outbox failures, commerce reconciliation queues, required PHP
 * extensions, and WordPress hardening flags without EVER returning or logging
 * raw secret values.
 *
 * Supports optional config/runtime overrides so pure PHPUnit tests can validate
 * every readiness state (`ready`, `degraded`, `local_dev_incomplete`) without
 * requiring a live database connection.
 */
class ProductionPreflightService
{
    public const STATUS_READY                = 'ready';
    public const STATUS_DEGRADED             = 'degraded';
    public const STATUS_LOCAL_DEV_INCOMPLETE = 'local_dev_incomplete';

    public const REQUIRED_PHP_EXTENSIONS = ['openssl', 'curl', 'zip', 'mbstring'];

    /** @var array<string, mixed>|null */
    protected ?array $configOverrides;

    /** @var array<string, mixed>|null */
    protected ?array $runtimeOverrides;

    /** @var object|null */
    protected $wpdb;

    /**
     * @param array<string, mixed>|null $configOverrides  Optional key => value config map (for isolated tests)
     * @param array<string, mixed>|null $runtimeOverrides Optional runtime probes map (db_connected, schema_version, failed_outbox_count, reconciliation_required_count, extensions, is_ssl, wp_environment_type, wp_debug_display, disable_wp_cron)
     * @param object|null               $wpdb             Optional wpdb instance
     */
    public function __construct(
        ?array $configOverrides = null,
        ?array $runtimeOverrides = null,
        $wpdb = null
    ) {
        $this->configOverrides  = $configOverrides;
        $this->runtimeOverrides = $runtimeOverrides;
        $this->wpdb             = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
    }

    /**
     * Lightweight readiness probe for `/readyz`.
     * Only verifies database ping and schema version parity. Zero secrets or PII.
     *
     * @return array{
     *   ready: bool,
     *   status: string,
     *   database: string,
     *   schema: string,
     *   schema_in_sync: bool,
     *   timestamp: string
     * }
     */
    public function checkReadinessProbe(): array
    {
        $dbConnected = $this->probeDatabaseConnectivity();
        $targetSchema = $this->getTargetSchemaVersion();
        $currentSchema = $dbConnected ? $this->probeCurrentSchemaVersion() : null;
        $schemaInSync = $dbConnected && $currentSchema !== null && $currentSchema === $targetSchema;
        $ready = $dbConnected && $schemaInSync;

        return [
            'ready'          => $ready,
            'status'         => $ready ? 'ready' : 'unhealthy',
            'database'       => $dbConnected ? 'ok' : 'fail',
            'schema'         => $schemaInSync ? 'ok' : 'fail',
            'schema_in_sync' => $schemaInSync,
            'timestamp'      => gmdate('c'),
        ];
    }

    /**
     * Evaluate full production readiness scorecard.
     * NEVER includes raw secret values in any returned field.
     *
     * @return array<string, mixed>
     */
    public function evaluatePreflight(): array
    {
        $environment = $this->resolveEnvironmentType();
        $targetSchema = $this->getTargetSchemaVersion();
        $dbConnected = $this->probeDatabaseConnectivity();
        $currentSchema = $dbConnected ? $this->probeCurrentSchemaVersion() : null;
        $schemaInSync = $dbConnected && $currentSchema !== null && $currentSchema === $targetSchema;
        $failedOutboxCount = $dbConnected ? $this->probeFailedOutboxCount() : -1;
        $reconciliationCount = $dbConnected ? $this->probeReconciliationOrdersCount() : -1;

        $checks = [];

        // ------------------------------------------------------------------
        // 1. Database & Schema Parity
        // ------------------------------------------------------------------
        $checks[] = $this->makeCheck(
            'db_connectivity',
            'database',
            'Database Connectivity',
            $dbConnected ? 'ok' : 'fail',
            'critical',
            $dbConnected,
            $dbConnected ? 'Database responded to SELECT 1 ping.' : 'Database ping failed or connection unavailable.',
            $dbConnected ? 'No action required.' : 'Verify MySQL service availability and DB_* credentials in wp-config.php.'
        );

        $checks[] = $this->makeCheck(
            'db_schema_parity',
            'database',
            'Database Schema Parity',
            $schemaInSync ? 'ok' : 'fail',
            'critical',
            $schemaInSync,
            $schemaInSync
                ? sprintf('Installed schema matches target (%s).', $targetSchema)
                : sprintf('Installed schema (%s) does not match target (%s).', $currentSchema ?? 'unavailable', $targetSchema),
            $schemaInSync ? 'No action required.' : 'Run `wp cnm migrate` to upgrade schema to target version.'
        );

        // ------------------------------------------------------------------
        // 2. Commerce & Razorpay Credentials
        // ------------------------------------------------------------------
        $gwMode = $this->inspectConfig(['CNM_COMMERCE_GATEWAY_MODE']);
        $gwModeVal = strtolower(trim($gwMode['raw_non_secret'] ?? ''));
        $gwModeValid = $gwMode['configured'] && in_array($gwModeVal, ['live', 'test'], true);
        $gwModeProdOk = $environment !== 'production' ? $gwModeValid : ($gwModeVal === 'live');
        $checks[] = $this->makeCheck(
            'commerce_gateway_mode',
            'commerce',
            'CNM_COMMERCE_GATEWAY_MODE',
            $gwModeProdOk ? 'configured' : ($gwMode['configured'] ? 'warn' : $gwMode['status']),
            'critical',
            $gwModeProdOk,
            $gwModeProdOk
                ? sprintf('Gateway mode configured (%s).', $gwModeVal)
                : ($gwModeValid
                    ? sprintf('Gateway mode is "%s" while environment is production.', $gwModeVal)
                    : 'Gateway mode is missing or invalid (expected "live" or "test").'),
            $gwModeProdOk ? 'No action required.' : 'Set CNM_COMMERCE_GATEWAY_MODE to "live" in production (or "test" in staging).'
        );

        $checks[] = $this->buildSecretCheck('commerce_key_id', 'commerce', 'CNM_COMMERCE_KEY_ID', ['CNM_COMMERCE_KEY_ID'], 'critical', 'Define CNM_COMMERCE_KEY_ID with your Razorpay Key ID.');
        $checks[] = $this->buildSecretCheck('commerce_key_secret', 'commerce', 'CNM_COMMERCE_KEY_SECRET', ['CNM_COMMERCE_KEY_SECRET', 'CNM_COMMERCE_GATEWAY_SECRET'], 'critical', 'Define CNM_COMMERCE_KEY_SECRET with your Razorpay API secret.');
        $checks[] = $this->buildSecretCheck('commerce_webhook_secret', 'commerce', 'CNM_COMMERCE_WEBHOOK_SECRET', ['CNM_COMMERCE_WEBHOOK_SECRET'], 'critical', 'Define CNM_COMMERCE_WEBHOOK_SECRET with your Razorpay Webhook HMAC secret.');

        // ------------------------------------------------------------------
        // 3. Indian 18% GST & Legal Entity Configuration
        // ------------------------------------------------------------------
        $checks[] = $this->buildConfigPresenceCheck('gst_supplier_state', 'legal_gst', 'CNM_SUPPLIER_STATE', ['CNM_SUPPLIER_STATE'], 'critical', 'Define CNM_SUPPLIER_STATE (e.g., Maharashtra) for CGST/SGST vs IGST calculation.');

        $gstinInspect = $this->inspectConfig(['CNM_SUPPLIER_GSTIN'], true);
        $gstinValidFormat = $gstinInspect['configured'] && $this->isValidGstinFormat($gstinInspect['length_and_format_value'] ?? '');
        $checks[] = $this->makeCheck(
            'gst_supplier_gstin',
            'legal_gst',
            'CNM_SUPPLIER_GSTIN',
            $gstinValidFormat ? 'configured' : ($gstinInspect['configured'] ? 'fail' : $gstinInspect['status']),
            'critical',
            $gstinValidFormat,
            $gstinValidFormat
                ? 'Valid 15-character Indian GSTIN configured (value redacted).'
                : ($gstinInspect['status'] === 'placeholder'
                    ? 'CNM_SUPPLIER_GSTIN still contains a placeholder value.'
                    : ($gstinInspect['configured'] ? 'CNM_SUPPLIER_GSTIN does not match the 15-character Indian GSTIN format.' : 'CNM_SUPPLIER_GSTIN is missing.')),
            $gstinValidFormat ? 'No action required.' : 'Define CNM_SUPPLIER_GSTIN with your registered 15-character GSTIN.'
        );

        $checks[] = $this->buildConfigPresenceCheck('gst_supplier_legal_name', 'legal_gst', 'CNM_SUPPLIER_LEGAL_NAME', ['CNM_SUPPLIER_LEGAL_NAME'], 'critical', 'Define CNM_SUPPLIER_LEGAL_NAME with your registered legal entity name.');

        // ------------------------------------------------------------------
        // 4. Media CDN / Signed HLS Streaming
        // ------------------------------------------------------------------
        $mediaProviderInspect = $this->inspectConfig(['CNM_MEDIA_PROVIDER']);
        $mediaDriver = strtolower(trim($mediaProviderInspect['raw_non_secret'] ?? ''));
        $validMediaDrivers = ['cloudflare_stream', 'bunny_stream', 's3_hls'];
        $mediaDriverOk = $mediaProviderInspect['configured'] && in_array($mediaDriver, $validMediaDrivers, true);
        $checks[] = $this->makeCheck(
            'media_provider',
            'media',
            'CNM_MEDIA_PROVIDER',
            $mediaDriverOk ? 'configured' : ($mediaProviderInspect['configured'] ? 'warn' : $mediaProviderInspect['status']),
            'critical',
            $mediaDriverOk,
            $mediaDriverOk
                ? sprintf('Cloud HLS provider configured (%s).', $mediaDriver)
                : 'CNM_MEDIA_PROVIDER is missing or using local_fixture fallback.',
            $mediaDriverOk ? 'No action required.' : 'Set CNM_MEDIA_PROVIDER to cloudflare_stream, bunny_stream, or s3_hls.'
        );

        $checks[] = $this->buildMediaCredentialsCheck($mediaDriver);

        // ------------------------------------------------------------------
        // 5. Messaging (WhatsApp) & OTP Providers
        // ------------------------------------------------------------------
        $waProviderInspect = $this->inspectConfig(['CNM_WHATSAPP_PROVIDER']);
        $waDriver = strtolower(trim($waProviderInspect['raw_non_secret'] ?? ''));
        $waDriverOk = $waProviderInspect['configured'] && in_array($waDriver, ['meta_cloud', 'interakt', 'wati'], true);
        $checks[] = $this->makeCheck(
            'whatsapp_provider',
            'messaging',
            'CNM_WHATSAPP_PROVIDER',
            $waDriverOk ? 'configured' : $waProviderInspect['status'],
            'warning',
            $waDriverOk,
            $waDriverOk
                ? sprintf('WhatsApp provider configured (%s).', $waDriver)
                : 'CNM_WHATSAPP_PROVIDER is missing or staged (expected meta_cloud, interakt, or wati).',
            $waDriverOk ? 'No action required.' : 'Set CNM_WHATSAPP_PROVIDER to meta_cloud, interakt, or wati.'
        );

        $checks[] = $this->buildSecretCheck('whatsapp_api_key', 'messaging', 'CNM_WHATSAPP_API_KEY', ['CNM_WHATSAPP_API_KEY'], 'warning', 'Define CNM_WHATSAPP_API_KEY for live WhatsApp delivery.');
        $checks[] = $this->buildSecretCheck('whatsapp_phone_id', 'messaging', 'CNM_WHATSAPP_PHONE_ID', ['CNM_WHATSAPP_PHONE_ID'], 'warning', 'Define CNM_WHATSAPP_PHONE_ID for live WhatsApp sender identity.');

        $otpProviderInspect = $this->inspectConfig(['CNM_OTP_PROVIDER']);
        $otpDriver = strtolower(trim($otpProviderInspect['raw_non_secret'] ?? ''));
        $otpDriverOk = $otpProviderInspect['configured'] && in_array($otpDriver, ['msg91', 'twilio', 'whatsapp'], true);
        $checks[] = $this->makeCheck(
            'otp_provider',
            'messaging',
            'CNM_OTP_PROVIDER',
            $otpDriverOk ? 'configured' : $otpProviderInspect['status'],
            'warning',
            $otpDriverOk,
            $otpDriverOk
                ? sprintf('OTP provider configured (%s).', $otpDriver)
                : 'CNM_OTP_PROVIDER is missing or invalid (expected msg91, twilio, or whatsapp).',
            $otpDriverOk ? 'No action required.' : 'Set CNM_OTP_PROVIDER to msg91, twilio, or whatsapp.'
        );

        $checks[] = $this->buildSecretCheck('otp_api_key', 'messaging', 'CNM_OTP_API_KEY', ['CNM_OTP_API_KEY'], 'warning', 'Define CNM_OTP_API_KEY for production OTP verification.');

        // ------------------------------------------------------------------
        // 6. Auth & Authenticated Cryptography (AES-256-GCM + Google OAuth)
        // ------------------------------------------------------------------
        $encInspect = $this->inspectConfig(['CNM_ENCRYPTION_KEY'], true);
        $encStrong = $encInspect['configured'] && ($encInspect['byte_length'] >= 32);
        $checks[] = $this->makeCheck(
            'crypto_encryption_key',
            'auth_crypto',
            'CNM_ENCRYPTION_KEY',
            $encStrong ? 'configured' : ($encInspect['configured'] ? 'fail' : $encInspect['status']),
            'critical',
            $encStrong,
            $encStrong
                ? sprintf('Dedicated AES-256-GCM key configured (%d bytes; value redacted).', $encInspect['byte_length'])
                : ($encInspect['status'] === 'placeholder'
                    ? 'CNM_ENCRYPTION_KEY still holds a placeholder string.'
                    : ($encInspect['configured']
                        ? sprintf('CNM_ENCRYPTION_KEY is too short (%d bytes; require >= 32 bytes).', $encInspect['byte_length'])
                        : 'CNM_ENCRYPTION_KEY is missing.')),
            $encStrong ? 'No action required.' : 'Generate 32+ random bytes (`openssl rand -base64 32`) and define CNM_ENCRYPTION_KEY.'
        );

        $checks[] = $this->buildSecretCheck('oauth_google_client_id', 'auth_crypto', 'CNM_GOOGLE_OAUTH_CLIENT_ID', ['CNM_GOOGLE_OAUTH_CLIENT_ID'], 'warning', 'Define CNM_GOOGLE_OAUTH_CLIENT_ID for Google Sign-In.');
        $checks[] = $this->buildSecretCheck('oauth_google_client_secret', 'auth_crypto', 'CNM_GOOGLE_OAUTH_CLIENT_SECRET', ['CNM_GOOGLE_OAUTH_CLIENT_SECRET'], 'warning', 'Define CNM_GOOGLE_OAUTH_CLIENT_SECRET for Google Sign-In.');

        // ------------------------------------------------------------------
        // 7. Operational Queues (Failed Outbox & Reconciliation Orders)
        // ------------------------------------------------------------------
        $outboxOk = $dbConnected && $failedOutboxCount === 0;
        $checks[] = $this->makeCheck(
            'ops_outbox_failed',
            'operations',
            'Failed Outbox Events Queue',
            $outboxOk ? 'ok' : ($dbConnected ? 'warn' : 'fail'),
            $dbConnected ? 'warning' : 'critical',
            $outboxOk,
            $dbConnected
                ? sprintf('Found %d failed event(s) in wp_cnm_outbox_events.', $failedOutboxCount)
                : 'Unable to inspect wp_cnm_outbox_events while database is unavailable.',
            $outboxOk ? 'No action required.' : 'Inspect and replay stuck jobs via `wp cnm outbox replay-failed --dry-run`.'
        );

        $reconcileOk = $dbConnected && $reconciliationCount === 0;
        $checks[] = $this->makeCheck(
            'ops_orders_reconciliation',
            'operations',
            'Commerce Reconciliation Queue',
            $reconcileOk ? 'ok' : ($dbConnected ? 'warn' : 'fail'),
            $dbConnected ? 'warning' : 'critical',
            $reconcileOk,
            $dbConnected
                ? sprintf('Found %d order(s) in reconciliation_required state.', $reconciliationCount)
                : 'Unable to inspect wp_cnm_orders while database is unavailable.',
            $reconcileOk ? 'No action required.' : 'Audit pending orders via `wp cnm commerce reconcile --dry-run`.'
        );

        // ------------------------------------------------------------------
        // 8. Runtime: PHP Extensions, Debug Flags, Cron & TLS
        // ------------------------------------------------------------------
        foreach (self::REQUIRED_PHP_EXTENSIONS as $ext) {
            $loaded = $this->isExtensionLoaded($ext);
            $checks[] = $this->makeCheck(
                'php_ext_' . $ext,
                'runtime',
                sprintf('PHP Extension: %s', $ext),
                $loaded ? 'ok' : 'fail',
                'critical',
                $loaded,
                $loaded ? sprintf('PHP extension "%s" is loaded.', $ext) : sprintf('Required PHP extension "%s" is missing.', $ext),
                $loaded ? 'No action required.' : sprintf('Install and enable the PHP %s extension.', $ext)
            );
        }

        $debugDisplayOn = $this->probeWpDebugDisplay();
        $checks[] = $this->makeCheck(
            'wp_debug_display',
            'runtime',
            'WP_DEBUG_DISPLAY Disabled',
            !$debugDisplayOn ? 'ok' : 'fail',
            'critical',
            !$debugDisplayOn,
            !$debugDisplayOn ? 'WP_DEBUG_DISPLAY is disabled.' : 'WP_DEBUG_DISPLAY is enabled and may leak PHP warnings/paths to users.',
            !$debugDisplayOn ? 'No action required.' : 'Set define(\'WP_DEBUG_DISPLAY\', false) in wp-config.php.'
        );

        $wpCronDisabled = $this->probeDisableWpCron();
        $checks[] = $this->makeCheck(
            'wp_disable_cron',
            'runtime',
            'DISABLE_WP_CRON Enabled (OS Cron)',
            $wpCronDisabled ? 'ok' : 'warn',
            'warning',
            $wpCronDisabled,
            $wpCronDisabled
                ? 'DISABLE_WP_CRON is true (external OS cron/systemd runner expected).'
                : 'DISABLE_WP_CRON is not true; web traffic is triggering wp-cron.',
            $wpCronDisabled ? 'Ensure OS crontab/systemd timer runs `wp cnm outbox run`.' : 'Set define(\'DISABLE_WP_CRON\', true) and schedule `wp cnm outbox run` via crontab/systemd.'
        );

        $sslActive = $this->probeIsSsl();
        $checks[] = $this->makeCheck(
            'https_tls',
            'runtime',
            'HTTPS / TLS Transport (is_ssl)',
            $sslActive ? 'ok' : 'fail',
            'critical',
            $sslActive,
            $sslActive ? 'Request/site is running over HTTPS.' : 'HTTPS (is_ssl()) is not active.',
            $sslActive ? 'No action required.' : 'Terminate TLS at Nginx/CDN and set HTTPS/X-Forwarded-Proto headers.'
        );

        // ------------------------------------------------------------------
        // Aggregate Summary & Readiness Classification
        // ------------------------------------------------------------------
        $total = count($checks);
        $passed = 0;
        $failedCritical = 0;
        $failedWarning = 0;
        $groups = [];

        foreach ($checks as $c) {
            $g = $c['group'];
            if (!isset($groups[$g])) {
                $groups[$g] = ['total' => 0, 'passed' => 0, 'failed' => 0];
            }
            $groups[$g]['total']++;
            if ($c['passed']) {
                $passed++;
                $groups[$g]['passed']++;
            } else {
                $groups[$g]['failed']++;
                if ($c['severity'] === 'critical') {
                    $failedCritical++;
                } elseif ($c['severity'] === 'warning') {
                    $failedWarning++;
                }
            }
        }

        $coreInfraOk = $dbConnected && $schemaInSync && $this->areAllRequiredExtensionsLoaded();
        $isLocalOrDev = in_array($environment, ['local', 'development'], true);

        if ($failedCritical === 0 && $failedWarning === 0) {
            $overallStatus = self::STATUS_READY;
        } elseif ($isLocalOrDev && $coreInfraOk) {
            $overallStatus = self::STATUS_LOCAL_DEV_INCOMPLETE;
        } else {
            $overallStatus = self::STATUS_DEGRADED;
        }

        return [
            'status'         => $overallStatus,
            'environment'    => $environment,
            'checked_at'     => gmdate('c'),
            'schema_target'  => $targetSchema,
            'schema_current' => $currentSchema,
            'summary'        => [
                'total'           => $total,
                'passed'          => $passed,
                'failed_critical' => $failedCritical,
                'failed_warning'  => $failedWarning,
                'score_percent'   => $total > 0 ? round(($passed / $total) * 100, 1) : 0.0,
            ],
            'metrics'        => [
                'db_connected'                  => $dbConnected,
                'schema_in_sync'                => $schemaInSync,
                'failed_outbox_count'           => $failedOutboxCount,
                'reconciliation_required_count' => $reconciliationCount,
            ],
            'groups'         => $groups,
            'checks'         => $checks,
        ];
    }

    /**
     * Build a structured check item.
     *
     * @return array<string, mixed>
     */
    protected function makeCheck(
        string $id,
        string $group,
        string $label,
        string $status,
        string $severity,
        bool $passed,
        string $detail,
        string $action
    ): array {
        return [
            'id'       => $id,
            'group'    => $group,
            'label'    => $label,
            'status'   => $status,
            'severity' => $severity,
            'passed'   => $passed,
            'detail'   => $detail,
            'action'   => $action,
        ];
    }

    /**
     * Build a secret credential presence check (NEVER outputs the secret value).
     *
     * @param array<int, string> $keys
     * @return array<string, mixed>
     */
    protected function buildSecretCheck(
        string $id,
        string $group,
        string $label,
        array $keys,
        string $severity,
        string $action
    ): array {
        $info = $this->inspectConfig($keys, true);
        $passed = $info['configured'];

        if ($passed) {
            $detail = sprintf('%s is configured via %s (value redacted).', $label, $info['source']);
        } elseif ($info['status'] === 'placeholder') {
            $detail = sprintf('%s is still set to a placeholder template value.', $label);
        } else {
            $detail = sprintf('%s is missing.', $label);
        }

        return $this->makeCheck(
            $id,
            $group,
            $label,
            $info['status'],
            $severity,
            $passed,
            $detail,
            $passed ? 'No action required.' : $action
        );
    }

    /**
     * Build a non-secret configuration presence check.
     *
     * @param array<int, string> $keys
     * @return array<string, mixed>
     */
    protected function buildConfigPresenceCheck(
        string $id,
        string $group,
        string $label,
        array $keys,
        string $severity,
        string $action
    ): array {
        $info = $this->inspectConfig($keys, true);
        $passed = $info['configured'];

        if ($passed) {
            $detail = sprintf('%s is configured via %s.', $label, $info['source']);
        } elseif ($info['status'] === 'placeholder') {
            $detail = sprintf('%s still contains a placeholder value.', $label);
        } else {
            $detail = sprintf('%s is missing.', $label);
        }

        return $this->makeCheck(
            $id,
            $group,
            $label,
            $info['status'],
            $severity,
            $passed,
            $detail,
            $passed ? 'No action required.' : $action
        );
    }

    /**
     * Validate provider-specific Cloud HLS signing credentials without leaking keys.
     *
     * @return array<string, mixed>
     */
    protected function buildMediaCredentialsCheck(string $driver): array
    {
        if ($driver === 'cloudflare_stream') {
            $key = $this->inspectConfig(['CNM_CLOUDFLARE_SIGNING_KEY', 'CNM_CF_STREAM_SIGNING_KEY'], true);
            $host = $this->inspectConfig(['CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN', 'CNM_CF_STREAM_CUSTOMER_SUBDOMAIN'], true);
            $ok = $key['configured'] && $host['configured'];
            return $this->makeCheck(
                'media_provider_credentials',
                'media',
                'Cloudflare Stream Signing Credentials',
                $ok ? 'configured' : 'missing',
                'critical',
                $ok,
                $ok
                    ? 'Cloudflare Stream customer subdomain and signing key are configured (values redacted).'
                    : 'Missing CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN / CNM_CLOUDFLARE_SIGNING_KEY (or CNM_CF_STREAM_* aliases).',
                $ok ? 'No action required.' : 'Define Cloudflare Stream subdomain and signing key in wp-config.php.'
            );
        }

        if ($driver === 'bunny_stream') {
            $key = $this->inspectConfig(['CNM_BUNNY_TOKEN_KEY', 'CNM_BUNNY_STREAM_TOKEN_KEY'], true);
            $host = $this->inspectConfig(['CNM_BUNNY_CDN_HOST', 'CNM_BUNNY_STREAM_CDN_HOST'], true);
            $ok = $key['configured'] && $host['configured'];
            return $this->makeCheck(
                'media_provider_credentials',
                'media',
                'Bunny Stream Signing Credentials',
                $ok ? 'configured' : 'missing',
                'critical',
                $ok,
                $ok
                    ? 'Bunny Stream CDN host and token key are configured (values redacted).'
                    : 'Missing CNM_BUNNY_CDN_HOST / CNM_BUNNY_TOKEN_KEY (or CNM_BUNNY_STREAM_* aliases).',
                $ok ? 'No action required.' : 'Define Bunny Stream CDN host and token key in wp-config.php.'
            );
        }

        if ($driver === 's3_hls') {
            $domain = $this->inspectConfig(['CNM_CLOUDFRONT_DOMAIN', 'CNM_S3_HLS_CLOUDFRONT_DOMAIN'], true);
            $key = $this->inspectConfig(['CNM_CLOUDFRONT_PRIVATE_KEY', 'CNM_S3_HLS_CLOUDFRONT_PRIVATE_KEY'], true);
            $bucket = $this->inspectConfig(['CNM_S3_HLS_BUCKET'], true);
            $ok = $domain['configured'] && $key['configured'] && $bucket['configured'];
            return $this->makeCheck(
                'media_provider_credentials',
                'media',
                'AWS S3 / CloudFront HLS Credentials',
                $ok ? 'configured' : 'missing',
                'critical',
                $ok,
                $ok
                    ? 'S3 HLS bucket, CloudFront domain, and signing key are configured (values redacted).'
                    : 'Missing CNM_S3_HLS_BUCKET, CNM_CLOUDFRONT_DOMAIN, or CNM_CLOUDFRONT_PRIVATE_KEY.',
                $ok ? 'No action required.' : 'Define S3 HLS bucket and CloudFront signing constants in wp-config.php.'
            );
        }

        return $this->makeCheck(
            'media_provider_credentials',
            'media',
            'Cloud HLS Signing Credentials',
            'missing',
            'critical',
            false,
            'No cloud HLS provider selected; signed cloud streaming credentials are unconfigured.',
            'Configure CNM_MEDIA_PROVIDER and its matching signing credentials (see production-config.example.php).'
        );
    }

    /**
     * Inspect one or more config keys (override -> PHP constant -> env var).
     * Never exposes secret values in external output.
     *
     * @param array<int, string> $keys
     * @param bool               $isSecret
     * @return array{configured: bool, status: string, source: string, byte_length: int, raw_non_secret: ?string, length_and_format_value: ?string}
     */
    protected function inspectConfig(array $keys, bool $isSecret = false): array
    {
        foreach ($keys as $key) {
            $source = 'none';
            $val = null;

            if ($this->configOverrides !== null) {
                if (array_key_exists($key, $this->configOverrides)) {
                    $val = $this->configOverrides[$key];
                    $source = 'override';
                }
            } else {
                if (defined($key)) {
                    $val = constant($key);
                    $source = 'constant';
                } else {
                    $env = getenv($key);
                    if ($env !== false) {
                        $val = $env;
                        $source = 'env';
                    } elseif (isset($_ENV[$key])) {
                        $val = $_ENV[$key];
                        $source = 'env';
                    }
                }
            }

            if ($val === null || !is_scalar($val)) {
                continue;
            }

            $str = trim((string) $val);
            if ($str === '') {
                continue;
            }

            if ($this->isPlaceholderValue($str)) {
                return [
                    'configured'              => false,
                    'status'                  => 'placeholder',
                    'source'                  => $source,
                    'byte_length'             => strlen($str),
                    'raw_non_secret'          => null,
                    'length_and_format_value' => null,
                ];
            }

            return [
                'configured'              => true,
                'status'                  => 'configured',
                'source'                  => $source,
                'byte_length'             => strlen($str),
                'raw_non_secret'          => $isSecret ? null : $str,
                'length_and_format_value' => $str,
            ];
        }

        return [
            'configured'              => false,
            'status'                  => 'missing',
            'source'                  => 'none',
            'byte_length'             => 0,
            'raw_non_secret'          => null,
            'length_and_format_value' => null,
        ];
    }

    /**
     * Detect unreplaced example/placeholder tokens so copy-pasted templates fail preflight safely.
     */
    protected function isPlaceholderValue(string $value): bool
    {
        $upper = strtoupper($value);
        $markers = [
            'REPLACE_WITH_',
            'REPLACE_ME',
            'CHANGE_ME',
            'YOUR_SECRET',
            'YOUR_API_KEY',
            'EXAMPLE_KEY',
            'TODO_',
        ];
        foreach ($markers as $marker) {
            if (str_contains($upper, $marker)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Validate 15-character Indian GSTIN format.
     */
    protected function isValidGstinFormat(string $gstin): bool
    {
        if (class_exists(GstInvoiceService::class)) {
            return GstInvoiceService::isValidGstin($gstin);
        }
        $clean = strtoupper(trim($gstin));
        return preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $clean) === 1;
    }

    protected function getTargetSchemaVersion(): string
    {
        if ($this->runtimeOverrides !== null && isset($this->runtimeOverrides['target_schema_version'])) {
            return (string) $this->runtimeOverrides['target_schema_version'];
        }
        if (class_exists(TableInstaller::class)) {
            return TableInstaller::TARGET_SCHEMA_VERSION;
        }
        return '8.30.0';
    }

    protected function resolveEnvironmentType(): string
    {
        if ($this->runtimeOverrides !== null && isset($this->runtimeOverrides['wp_environment_type'])) {
            return strtolower(trim((string) $this->runtimeOverrides['wp_environment_type']));
        }
        if (function_exists('wp_get_environment_type')) {
            return strtolower(trim((string) wp_get_environment_type()));
        }
        if (defined('WP_ENVIRONMENT_TYPE') && is_string(constant('WP_ENVIRONMENT_TYPE'))) {
            return strtolower(trim((string) constant('WP_ENVIRONMENT_TYPE')));
        }
        $env = getenv('WP_ENVIRONMENT_TYPE');
        if (is_string($env) && trim($env) !== '') {
            return strtolower(trim($env));
        }
        return 'local';
    }

    protected function probeDatabaseConnectivity(): bool
    {
        if ($this->runtimeOverrides !== null && array_key_exists('db_connected', $this->runtimeOverrides)) {
            return (bool) $this->runtimeOverrides['db_connected'];
        }
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return false;
        }
        try {
            $res = $this->wpdb->get_var('SELECT 1');
            return (string) $res === '1';
        } catch (Throwable $e) {
            return false;
        }
    }

    protected function probeCurrentSchemaVersion(): ?string
    {
        if ($this->runtimeOverrides !== null && array_key_exists('schema_version', $this->runtimeOverrides)) {
            $v = $this->runtimeOverrides['schema_version'];
            return $v === null ? null : (string) $v;
        }
        if (function_exists('get_option')) {
            $val = get_option('_cnm_db_version', null);
            return is_string($val) && $val !== '' ? $val : null;
        }
        return null;
    }

    protected function probeFailedOutboxCount(): int
    {
        if ($this->runtimeOverrides !== null && array_key_exists('failed_outbox_count', $this->runtimeOverrides)) {
            return (int) $this->runtimeOverrides['failed_outbox_count'];
        }
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return -1;
        }
        try {
            $table = $this->wpdb->prefix . 'cnm_outbox_events';
            $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                return 0;
            }
            return (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE status = %s",
                'failed'
            ));
        } catch (Throwable $e) {
            return -1;
        }
    }

    protected function probeReconciliationOrdersCount(): int
    {
        if ($this->runtimeOverrides !== null && array_key_exists('reconciliation_required_count', $this->runtimeOverrides)) {
            return (int) $this->runtimeOverrides['reconciliation_required_count'];
        }
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return -1;
        }
        try {
            $table = $this->wpdb->prefix . 'cnm_orders';
            $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                return 0;
            }
            return (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE admission_status = %s OR payment_status = %s",
                'reconciliation_required',
                'reconciliation_required'
            ));
        } catch (Throwable $e) {
            return -1;
        }
    }

    protected function isExtensionLoaded(string $extension): bool
    {
        if ($this->runtimeOverrides !== null && isset($this->runtimeOverrides['extensions']) && is_array($this->runtimeOverrides['extensions'])) {
            return !empty($this->runtimeOverrides['extensions'][$extension]);
        }
        return extension_loaded($extension);
    }

    protected function areAllRequiredExtensionsLoaded(): bool
    {
        foreach (self::REQUIRED_PHP_EXTENSIONS as $ext) {
            if (!$this->isExtensionLoaded($ext)) {
                return false;
            }
        }
        return true;
    }

    protected function probeWpDebugDisplay(): bool
    {
        if ($this->runtimeOverrides !== null && array_key_exists('wp_debug_display', $this->runtimeOverrides)) {
            return (bool) $this->runtimeOverrides['wp_debug_display'];
        }
        if (defined('WP_DEBUG_DISPLAY')) {
            return (bool) constant('WP_DEBUG_DISPLAY');
        }
        if (defined('WP_DEBUG') && (bool) constant('WP_DEBUG') === true) {
            return true;
        }
        return false;
    }

    protected function probeDisableWpCron(): bool
    {
        if ($this->runtimeOverrides !== null && array_key_exists('disable_wp_cron', $this->runtimeOverrides)) {
            return (bool) $this->runtimeOverrides['disable_wp_cron'];
        }
        return defined('DISABLE_WP_CRON') && (bool) constant('DISABLE_WP_CRON') === true;
    }

    protected function probeIsSsl(): bool
    {
        if ($this->runtimeOverrides !== null && array_key_exists('is_ssl', $this->runtimeOverrides)) {
            return (bool) $this->runtimeOverrides['is_ssl'];
        }
        if (function_exists('is_ssl')) {
            return (bool) is_ssl();
        }
        return false;
    }
}
