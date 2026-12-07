<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Notification;

use InvalidArgumentException;
use wpdb;

/**
 * Live Multi-Channel Notification Dispatcher
 *
 * Dispatches transactional student, mentor, and parent notifications across:
 * 1. `in_app`: Real rows in `wp_cnm_notifications` + delivery audit row in `wp_cnm_notification_logs`.
 * 2. `email`: Branded HTML transactional email via `wp_mail()` with `@cnm-local-test.internal` suppression.
 * 3. `whatsapp`: Adapter supporting `meta_cloud`, `interakt`, `wati`, and fail-closed `staged` modes
 *    configured via `CNM_WHATSAPP_PROVIDER` / `CNM_WHATSAPP_API_KEY` / `CNM_WHATSAPP_PHONE_ID`,
 *    persisting delivery state into indexed `wp_cnm_notification_logs` (zero unbounded `wp_usermeta`).
 */
class LiveNotificationDispatcher
{
    public const CHANNEL_IN_APP   = 'in_app';
    public const CHANNEL_EMAIL    = 'email';
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const WA_MODE_STAGED     = 'staged';
    public const WA_MODE_META_CLOUD = 'meta_cloud';
    public const WA_MODE_INTERAKT   = 'interakt';
    public const WA_MODE_WATI       = 'wati';

    /**
     * Ordered usermeta keys checked consistently for phone numbers.
     */
    public const PHONE_META_KEYS = [
        'cnm_mobile',
        'cnm_student_mobile',
        'mobile',
        'phone',
        'phone_number',
    ];

    protected const TEMPLATE_MAP = [
        'mentor_feedback_submitted' => 'CNM_MENTOR_FEEDBACK_V1',
        'weekly_review_shared'      => 'CNM_WEEKLY_REVIEW_SHARED_V1',
        'parent_weekly_digest'      => 'CNM_PARENT_WEEKLY_DIGEST_V1',
        'doubt_answered'            => 'CNM_DOUBT_LIFECYCLE_V1',
        'admission_confirmed'       => 'CNM_ADMISSION_CONFIRMATION_V1',
        'test_attempt_submitted'    => 'CNM_TEST_RESULT_MILESTONE_V1',
        'streak_milestone'          => 'CNM_STREAK_MILESTONE_V1',
    ];

    protected wpdb $wpdb;

    /** @var array<string, mixed> */
    protected array $config;

    protected ?bool $hasNotificationMetaCols = null;
    protected ?bool $hasLogsTable = null;

    /**
     * @param array<string, mixed> $config Optional runtime config overrides for testing/provider selection.
     * @param wpdb|null            $wpdb
     */
    public function __construct(array $config = [], ?wpdb $wpdb = null)
    {
        $this->config = $config;
        $this->wpdb   = $wpdb ?? $GLOBALS['wpdb'];
    }

    /**
     * Resolve a user's mobile/phone number consistently across all known CNM usermeta keys.
     */
    public static function resolveUserPhone(int $userId): string
    {
        if ($userId <= 0 || !function_exists('get_user_meta')) {
            return '';
        }

        foreach (self::PHONE_META_KEYS as $metaKey) {
            $raw = get_user_meta($userId, $metaKey, true);
            if (is_scalar($raw)) {
                $val = trim((string) $raw);
                if ($val !== '') {
                    return $val;
                }
            }
        }

        return '';
    }

    /**
     * Check whether an email belongs to a suppressed local-only test domain.
     */
    public static function isSuppressedTestEmail(string $email): bool
    {
        $lower = strtolower(trim($email));
        if ($lower === '') {
            return true;
        }
        return str_ends_with($lower, '@cnm-local-test.internal')
            || str_ends_with($lower, '@example.invalid')
            || str_ends_with($lower, '.local.invalid');
    }

    /**
     * Dispatch a notification across one or more channels.
     *
     * @param int                  $userId
     * @param string               $eventType
     * @param array<string, mixed> $payload  Supported keys: title, message, type, action_url, template_code, recipient_email, recipient_phone, template_parameters
     * @param array<int, string>   $channels e.g. ['in_app', 'email', 'whatsapp']
     * @return array<string, mixed>
     */
    public function dispatch(int $userId, string $eventType, array $payload = [], array $channels = [self::CHANNEL_IN_APP]): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Recipient user_id must be a positive integer.');
        }

        $cleanEvent = sanitize_key($eventType) ?: 'general';
        $results = [];

        foreach (array_unique($channels) as $channel) {
            $ch = strtolower(trim((string) $channel));
            if ($ch === self::CHANNEL_IN_APP) {
                $results[self::CHANNEL_IN_APP] = $this->dispatchInApp($userId, $cleanEvent, $payload);
            } elseif ($ch === self::CHANNEL_EMAIL) {
                $results[self::CHANNEL_EMAIL] = $this->dispatchEmail($userId, $cleanEvent, $payload);
            } elseif ($ch === self::CHANNEL_WHATSAPP) {
                $results[self::CHANNEL_WHATSAPP] = $this->dispatchWhatsApp($userId, $cleanEvent, $payload);
            }
        }

        return [
            'success'    => true,
            'user_id'    => $userId,
            'event_type' => $cleanEvent,
            'channels'   => $results,
        ];
    }

    /**
     * Channel 1: In-App Database Notification (`wp_cnm_notifications` + `wp_cnm_notification_logs`).
     */
    public function dispatchInApp(int $userId, string $eventType, array $payload = []): array
    {
        $tNotif = $this->wpdb->prefix . 'cnm_notifications';
        $now    = current_time('mysql');

        $title     = sanitize_text_field((string) ($payload['title'] ?? 'New CNM Update'));
        $message   = sanitize_textarea_field((string) ($payload['message'] ?? ($payload['content'] ?? '')));
        $type      = sanitize_key((string) ($payload['type'] ?? $eventType)) ?: 'info';
        $actionUrl = !empty($payload['action_url']) ? esc_url_raw((string) $payload['action_url']) : '';

        $insertData = [
            'recipient_id' => $userId,
            'title'        => substr($title, 0, 255),
            'content'      => $message !== '' ? $message : $title,
            'status'       => 'Unread',
            'created_at'   => $now,
        ];
        $formats = ['%d', '%s', '%s', '%s', '%s'];

        if ($this->hasNotificationMetaColumns()) {
            $insertData['type']       = substr($type, 0, 64);
            $insertData['action_url'] = $actionUrl !== '' ? substr($actionUrl, 0, 500) : null;
            $formats[] = '%s';
            $formats[] = '%s';
        }

        $ok = $this->wpdb->insert($tNotif, $insertData, $formats);
        $notificationId = $ok ? (int) $this->wpdb->insert_id : 0;
        $status = $notificationId > 0 ? 'sent' : 'failed';
        $errMsg = $notificationId > 0 ? null : ($this->wpdb->last_error ?: 'Failed to insert in-app notification.');

        $logId = $this->logDelivery([
            'user_id'             => $userId,
            'channel'             => self::CHANNEL_IN_APP,
            'event_type'          => $eventType,
            'recipient_target'    => 'user:' . $userId,
            'template_code'       => (string) ($payload['template_code'] ?? $type),
            'status'              => $status,
            'provider'            => 'wp_db',
            'provider_message_id' => $notificationId > 0 ? (string) $notificationId : null,
            'payload_json'        => wp_json_encode([
                'title'      => $title,
                'message'    => $message,
                'type'       => $type,
                'action_url' => $actionUrl,
            ], JSON_UNESCAPED_UNICODE),
            'error_message'       => $errMsg,
            'created_at'          => $now,
        ]);

        return [
            'channel'         => self::CHANNEL_IN_APP,
            'status'          => $status,
            'notification_id' => $notificationId,
            'log_id'          => $logId,
            'error'           => $errMsg,
        ];
    }

    /**
     * Channel 2: Branded HTML Transactional Email via `wp_mail()` (suppressing `@cnm-local-test.internal`).
     */
    public function dispatchEmail(int $userId, string $eventType, array $payload = []): array
    {
        $user = get_userdata($userId);
        $email = sanitize_email((string) ($payload['recipient_email'] ?? ($user ? $user->user_email : '')));
        $displayName = $user ? (string) $user->display_name : "Student #{$userId}";
        $title = sanitize_text_field((string) ($payload['title'] ?? 'CNM Academic Update'));
        $message = sanitize_textarea_field((string) ($payload['message'] ?? ($payload['content'] ?? '')));
        $actionUrl = !empty($payload['action_url']) ? esc_url_raw((string) $payload['action_url']) : '';
        $actionLabel = sanitize_text_field((string) ($payload['action_label'] ?? 'Open in CNM Dashboard'));
        $templateCode = sanitize_text_field((string) ($payload['template_code'] ?? (self::TEMPLATE_MAP[$eventType] ?? 'CNM_EMAIL_V1')));
        $now = current_time('mysql');

        if ($email === '' || self::isSuppressedTestEmail($email)) {
            $reason = $email === ''
                ? 'Recipient email address missing.'
                : 'Suppressed local test recipient domain (@cnm-local-test.internal).';

            $logId = $this->logDelivery([
                'user_id'             => $userId,
                'channel'             => self::CHANNEL_EMAIL,
                'event_type'          => $eventType,
                'recipient_target'    => $email,
                'template_code'       => $templateCode,
                'status'              => 'suppressed',
                'provider'            => 'wp_mail',
                'provider_message_id' => null,
                'payload_json'        => wp_json_encode(['subject' => $title, 'message' => $message], JSON_UNESCAPED_UNICODE),
                'error_message'       => $reason,
                'created_at'          => $now,
            ]);

            return [
                'channel'    => self::CHANNEL_EMAIL,
                'status'     => 'suppressed',
                'suppressed' => true,
                'recipient'  => $email,
                'log_id'     => $logId,
                'reason'     => $reason,
            ];
        }

        $subject = '[CNM System Labs] ' . $title;
        $htmlBody = $this->renderBrandedEmailHtml($displayName, $title, $message, $actionUrl, $actionLabel);
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $sent = false;
        $errMsg = null;
        if (function_exists('wp_mail')) {
            try {
                $sent = (bool) wp_mail($email, $subject, $htmlBody, $headers);
                if (!$sent) {
                    $errMsg = 'wp_mail() returned false.';
                }
            } catch (\Throwable $e) {
                $sent = false;
                $errMsg = $e->getMessage();
            }
        } else {
            $errMsg = 'wp_mail() is unavailable.';
        }

        $status = $sent ? 'sent' : 'failed';
        $logId = $this->logDelivery([
            'user_id'             => $userId,
            'channel'             => self::CHANNEL_EMAIL,
            'event_type'          => $eventType,
            'recipient_target'    => $email,
            'template_code'       => $templateCode,
            'status'              => $status,
            'provider'            => 'wp_mail',
            'provider_message_id' => $sent ? ('mail_' . substr(md5($email . $now . $title), 0, 12)) : null,
            'payload_json'        => wp_json_encode(['subject' => $subject, 'action_url' => $actionUrl], JSON_UNESCAPED_UNICODE),
            'error_message'       => $errMsg,
            'created_at'          => $now,
        ]);

        return [
            'channel'   => self::CHANNEL_EMAIL,
            'status'    => $status,
            'recipient' => $email,
            'log_id'    => $logId,
            'error'     => $errMsg,
        ];
    }

    /**
     * Channel 3: WhatsApp Business API Adapter (`meta_cloud`, `interakt`, `wati`, or fail-closed `staged`).
     * Persists every attempt/staged payload to indexed `wp_cnm_notification_logs`.
     */
    public function dispatchWhatsApp(int $userId, string $eventType, array $payload = []): array
    {
        $user = get_userdata($userId);
        $email = $user ? (string) $user->user_email : '';
        $phone = !empty($payload['recipient_phone'])
            ? sanitize_text_field(trim((string) $payload['recipient_phone']))
            : self::resolveUserPhone($userId);

        $templateCode = sanitize_text_field((string) ($payload['template_code'] ?? (self::TEMPLATE_MAP[$eventType] ?? 'CNM_GENERIC_NOTIFICATION_V1')));
        $title = sanitize_text_field((string) ($payload['title'] ?? 'CNM Update'));
        $message = sanitize_textarea_field((string) ($payload['message'] ?? ($payload['content'] ?? '')));
        $templateParams = is_array($payload['template_parameters'] ?? null)
            ? $payload['template_parameters']
            : [
                'student_name' => $user ? (string) $user->display_name : "Student #{$userId}",
                'title'        => $title,
                'summary'      => $message,
            ];

        $provider = strtolower($this->getConfig('whatsapp_provider', 'CNM_WHATSAPP_PROVIDER', self::WA_MODE_STAGED));
        if (!in_array($provider, [self::WA_MODE_STAGED, self::WA_MODE_META_CLOUD, self::WA_MODE_INTERAKT, self::WA_MODE_WATI], true)) {
            $provider = self::WA_MODE_STAGED;
        }

        $apiKey  = $this->getConfig('whatsapp_api_key', 'CNM_WHATSAPP_API_KEY');
        $phoneId = $this->getConfig('whatsapp_phone_id', 'CNM_WHATSAPP_PHONE_ID');
        $now     = current_time('mysql');

        $isLiveConfigured = ($provider !== self::WA_MODE_STAGED && $apiKey !== '')
            && ($provider !== self::WA_MODE_META_CLOUD || $phoneId !== '');

        // Fail-closed to staged mode locally, when keys are missing, or when recipient is a test account
        if (!$isLiveConfigured || $phone === '' || self::isSuppressedTestEmail($email)) {
            $reason = !$isLiveConfigured
                ? 'WhatsApp live credentials not configured; staged safely.'
                : ($phone === '' ? 'Recipient phone number missing; staged safely.' : 'Suppressed live WhatsApp for test account; staged safely.');

            $logId = $this->logDelivery([
                'user_id'             => $userId,
                'channel'             => self::CHANNEL_WHATSAPP,
                'event_type'          => $eventType,
                'recipient_target'    => $phone,
                'template_code'       => $templateCode,
                'status'              => 'staged',
                'provider'            => $provider,
                'provider_message_id' => null,
                'payload_json'        => wp_json_encode([
                    'template_code'       => $templateCode,
                    'template_parameters' => $templateParams,
                    'recipient_phone'     => $phone,
                ], JSON_UNESCAPED_UNICODE),
                'error_message'       => $reason,
                'created_at'          => $now,
            ]);

            return [
                'channel'       => self::CHANNEL_WHATSAPP,
                'status'        => 'staged',
                'provider'      => $provider,
                'recipient'     => $phone,
                'template_code' => $templateCode,
                'log_id'        => $logId,
                'reason'        => $reason,
            ];
        }

        // Live external provider adapter dispatch
        $cleanDigits = preg_replace('/[^\d]/', '', $phone) ?: $phone;
        $httpResult = $this->sendLiveWhatsAppRequest($provider, $apiKey, $phoneId, $cleanDigits, $templateCode, $templateParams);

        $status = !empty($httpResult['ok']) ? 'sent' : 'failed';
        $logId = $this->logDelivery([
            'user_id'             => $userId,
            'channel'             => self::CHANNEL_WHATSAPP,
            'event_type'          => $eventType,
            'recipient_target'    => $cleanDigits,
            'template_code'       => $templateCode,
            'status'              => $status,
            'provider'            => $provider,
            'provider_message_id' => $httpResult['provider_message_id'] ?? null,
            'payload_json'        => wp_json_encode([
                'template_code'       => $templateCode,
                'template_parameters' => $templateParams,
            ], JSON_UNESCAPED_UNICODE),
            'error_message'       => $httpResult['error'] ?? null,
            'created_at'          => $now,
        ]);

        return [
            'channel'             => self::CHANNEL_WHATSAPP,
            'status'              => $status,
            'provider'            => $provider,
            'recipient'           => $cleanDigits,
            'template_code'       => $templateCode,
            'provider_message_id' => $httpResult['provider_message_id'] ?? null,
            'log_id'              => $logId,
            'error'               => $httpResult['error'] ?? null,
        ];
    }

    /**
     * Send live HTTP call for Meta Cloud API, Interakt, or WATI.
     */
    protected function sendLiveWhatsAppRequest(
        string $provider,
        string $apiKey,
        string $phoneId,
        string $recipientDigits,
        string $templateCode,
        array $templateParams
    ): array {
        if (!function_exists('wp_remote_post')) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'wp_remote_post unavailable.'];
        }

        $bodyValues = array_values(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $templateParams));

        if ($provider === self::WA_MODE_META_CLOUD) {
            $endpoint = sprintf('https://graph.facebook.com/v19.0/%s/messages', rawurlencode($phoneId));
            $headers  = [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
            ];
            $body = [
                'messaging_product' => 'whatsapp',
                'to'                => $recipientDigits,
                'type'              => 'template',
                'template'          => [
                    'name'       => strtolower($templateCode),
                    'language'   => ['code' => 'en'],
                    'components' => [[
                        'type'       => 'body',
                        'parameters' => array_map(static fn($txt) => ['type' => 'text', 'text' => $txt], $bodyValues),
                    ]],
                ],
            ];
        } elseif ($provider === self::WA_MODE_INTERAKT) {
            $endpoint = 'https://api.interakt.ai/v1/public/message/';
            $headers  = [
                'Authorization' => 'Basic ' . $apiKey,
                'Content-Type'  => 'application/json',
            ];
            $body = [
                'fullPhoneNumber' => '+' . ltrim($recipientDigits, '+'),
                'type'            => 'Template',
                'template'        => [
                    'name'         => $templateCode,
                    'languageCode' => 'en',
                    'bodyValues'   => $bodyValues,
                ],
            ];
        } else {
            // WATI
            $baseUrl  = rtrim($this->getConfig('wati_endpoint', 'CNM_WATI_ENDPOINT', 'https://live-server.wati.io'), '/');
            $endpoint = sprintf('%s/api/v1/sendTemplateMessage?whatsappNumber=%s', $baseUrl, rawurlencode($recipientDigits));
            $headers  = [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
            ];
            $watiParams = [];
            foreach ($templateParams as $k => $v) {
                $watiParams[] = ['name' => (string) $k, 'value' => is_scalar($v) ? (string) $v : ''];
            }
            $body = [
                'template_name'  => $templateCode,
                'broadcast_name' => 'cnm_transactional',
                'parameters'     => $watiParams,
            ];
        }

        $response = wp_remote_post($endpoint, [
            'headers' => $headers,
            'body'    => wp_json_encode($body),
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => $response->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $rawBody = (string) wp_remote_retrieve_body($response);
        $decoded = json_decode($rawBody, true);
        $msgId = null;
        if (is_array($decoded)) {
            $msgId = $decoded['messages'][0]['id']
                ?? ($decoded['id'] ?? ($decoded['result']['id'] ?? null));
        }

        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'provider_message_id' => $msgId ? (string) $msgId : null, 'error' => null];
        }

        return [
            'ok'                  => false,
            'provider_message_id' => null,
            'error'               => sprintf('HTTP %d from %s', $code, $provider),
        ];
    }

    /**
     * Persist an audit record into `wp_cnm_notification_logs` when available.
     */
    public function logDelivery(array $entry): int
    {
        if (!$this->hasNotificationLogsTable()) {
            return 0;
        }

        $table = $this->wpdb->prefix . 'cnm_notification_logs';
        $ok = $this->wpdb->insert($table, [
            'user_id'             => (int) ($entry['user_id'] ?? 0),
            'channel'             => substr((string) ($entry['channel'] ?? 'in_app'), 0, 24),
            'event_type'          => substr((string) ($entry['event_type'] ?? 'general'), 0, 100),
            'recipient_target'    => substr((string) ($entry['recipient_target'] ?? ''), 0, 255),
            'template_code'       => substr((string) ($entry['template_code'] ?? ''), 0, 100),
            'status'              => substr((string) ($entry['status'] ?? 'queued'), 0, 24),
            'provider'            => substr((string) ($entry['provider'] ?? 'local'), 0, 64),
            'provider_message_id' => isset($entry['provider_message_id']) ? substr((string) $entry['provider_message_id'], 0, 191) : null,
            'payload_json'        => isset($entry['payload_json']) ? (string) $entry['payload_json'] : null,
            'error_message'       => isset($entry['error_message']) ? (string) $entry['error_message'] : null,
            'created_at'          => (string) ($entry['created_at'] ?? current_time('mysql')),
        ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);

        return $ok ? (int) $this->wpdb->insert_id : 0;
    }

    /**
     * Build a clean, escaped, branded HTML transactional email body.
     */
    protected function renderBrandedEmailHtml(string $name, string $title, string $message, string $actionUrl, string $actionLabel): string
    {
        $ctaHtml = '';
        if ($actionUrl !== '') {
            $ctaHtml = sprintf(
                '<p style="margin:24px 0 0;"><a href="%s" style="display:inline-block;padding:12px 22px;background:#F2B84B;color:#070E1B;text-decoration:none;font-weight:700;border-radius:8px;font-size:14px;">%s</a></p>',
                esc_url($actionUrl),
                esc_html($actionLabel)
            );
        }

        return sprintf(
            '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#070E1B;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#F4F7FC;">' .
            '<div style="max-width:560px;margin:0 auto;background:#0D1729;border:1px solid #1E2E47;border-radius:14px;padding:28px;">' .
            '<p style="margin:0 0 8px;font-size:11px;letter-spacing:0.12em;text-transform:uppercase;color:#F2B84B;font-weight:700;">CNM SYSTEM LABS · 5R LEARNING OS</p>' .
            '<h1 style="margin:0 0 14px;font-size:20px;line-height:1.35;color:#F4F7FC;">%s</h1>' .
            '<p style="margin:0 0 12px;font-size:14px;color:#BBC7D8;">Hi %s,</p>' .
            '<p style="margin:0;font-size:14px;line-height:1.65;color:#E2E8F0;">%s</p>' .
            '%s' .
            '<hr style="border:none;border-top:1px solid #1E2E47;margin:24px 0 14px;">' .
            '<p style="margin:0;font-size:12px;color:#94A3B8;">This is an automated academic update from CNM Student Dashboard.</p>' .
            '</div></body></html>',
            esc_html($title),
            esc_html($name),
            nl2br(esc_html($message)),
            $ctaHtml
        );
    }

    protected function hasNotificationMetaColumns(): bool
    {
        if ($this->hasNotificationMetaCols !== null) {
            return $this->hasNotificationMetaCols;
        }
        $table = $this->wpdb->prefix . 'cnm_notifications';
        $cols = $this->wpdb->get_col("DESCRIBE `{$table}`", 0);
        $this->hasNotificationMetaCols = is_array($cols) && in_array('type', $cols, true) && in_array('action_url', $cols, true);
        return $this->hasNotificationMetaCols;
    }

    protected function hasNotificationLogsTable(): bool
    {
        if ($this->hasLogsTable !== null) {
            return $this->hasLogsTable;
        }
        $table = $this->wpdb->prefix . 'cnm_notification_logs';
        $this->hasLogsTable = ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        return $this->hasLogsTable;
    }

    protected function getConfig(string $configKey, string $constOrEnv, string $default = ''): string
    {
        if (array_key_exists($configKey, $this->config) && is_scalar($this->config[$configKey])) {
            return trim((string) $this->config[$configKey]);
        }
        if (defined($constOrEnv) && is_scalar(constant($constOrEnv))) {
            $val = trim((string) constant($constOrEnv));
            if ($val !== '') {
                return $val;
            }
        }
        $env = getenv($constOrEnv);
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        return $default;
    }
}
