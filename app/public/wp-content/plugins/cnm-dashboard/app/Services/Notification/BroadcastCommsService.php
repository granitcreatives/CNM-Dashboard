<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Notification;

use InvalidArgumentException;
use wpdb;

/**
 * Admin Broadcast & Comms Centre Service (A07 — Staged Adapters Only).
 *
 * Strictly enforces staged/dry-run delivery adapters (NEVER dispatches live
 * external WhatsApp, SMS, or Email messages). Enforces user opt-outs and logs
 * every staged delivery attempt into `wp_cnm_notification_logs` and
 * summary events into `wp_cnm_outbox_events`.
 */
class BroadcastCommsService
{
    public const SUPPORTED_CHANNELS = ['whatsapp', 'email', 'sms'];

    public const REUSABLE_TEMPLATES = [
        'fee_renewal_7d' => [
            'code'      => 'CNM_FEE_RENEWAL_7D',
            'title'     => '7-Day Renewal & Continuity Reminder',
            'channel'   => 'whatsapp',
            'subject'   => 'Keep your CNM 5R study plan uninterrupted',
            'body'      => 'Hi {{student_name}}, your {{program}} plan expires in 7 days. Renew early to preserve your streak and planner timeline.',
            'variables' => ['student_name', 'program'],
        ],
        'mock_test_sunday' => [
            'code'      => 'CNM_MOCK_TEST_ALERT',
            'title'     => 'Weekly NTA CBT Mock Window Open',
            'channel'   => 'whatsapp',
            'subject'   => 'Sunday NTA CBT Mock Window is Live',
            'body'      => 'Hi {{student_name}}, the timed {{exam_target}} CBT mock is now open inside RISE. Complete your 72h autopsy right after.',
            'variables' => ['student_name', 'exam_target'],
        ],
        'inactive_nudge_7d' => [
            'code'      => 'CNM_INACTIVE_NUDGE_7D',
            'title'     => 'Gentle 7-Day Study Desk Re-entry',
            'channel'   => 'email',
            'subject'   => 'Your 15-minute Today mission is ready',
            'body'      => 'Hi {{student_name}}, you have been away from your study desk. Open Today for one focused 25-minute block to restart momentum.',
            'variables' => ['student_name'],
        ],
        'live_masterclass_sms' => [
            'code'      => 'CNM_LIVE_MASTERCLASS_SMS',
            'title'     => 'Live Session Starting in 30 Minutes',
            'channel'   => 'sms',
            'subject'   => 'Live Class Alert',
            'body'      => 'CNM Alert: Hi {{student_name}}, your live {{program}} masterclass begins in 30 mins. Join via /dashboard/live-sessions.',
            'variables' => ['student_name', 'program'],
        ],
        'parent_weekly_digest_notice' => [
            'code'      => 'CNM_PARENT_WEEKLY_DIGEST_V1',
            'title'     => 'Parent Weekly Progress Summary Ready',
            'channel'   => 'email',
            'subject'   => 'Weekly Study Summary on CNM Parent Portal',
            'body'      => 'Dear {{student_name}}, your weekly study digest (verified scores and focus minutes) is ready on /parent.',
            'variables' => ['student_name'],
        ],
    ];

    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public static function getReusableTemplates(): array
    {
        return array_values(self::REUSABLE_TEMPLATES);
    }

    /**
     * Check if a user has opted out of broadcast communications on the requested channel.
     */
    public function isUserOptedOut(int $userId, string $channel): bool
    {
        if ($userId <= 0 || !function_exists('get_user_meta')) {
            return false;
        }
        $globalOptOut = get_user_meta($userId, 'cnm_comms_opt_out', true);
        if ($globalOptOut === '1' || $globalOptOut === 1 || $globalOptOut === true || $globalOptOut === 'all') {
            return true;
        }

        $chanOptOut = get_user_meta($userId, 'cnm_opt_out_' . sanitize_key($channel), true);
        if ($chanOptOut === '1' || $chanOptOut === 1 || $chanOptOut === true) {
            return true;
        }

        $prefsRaw = get_user_meta($userId, 'cnm_notification_prefs', true);
        if (is_string($prefsRaw) && $prefsRaw !== '') {
            $prefs = json_decode($prefsRaw, true);
            if (is_array($prefs) && array_key_exists($channel, $prefs) && !$prefs[$channel]) {
                return true;
            }
        } elseif (is_array($prefsRaw) && array_key_exists($channel, $prefsRaw) && !$prefsRaw[$channel]) {
            return true;
        }

        return false;
    }

    /**
     * Resolve audience segment targets cleanly with opt-out and contact metadata.
     *
     * @return array{segment_key:string,total:int,eligible:int,opted_out:int,recipients:array<int,array<string,mixed>>}
     */
    public function resolveAudienceSegment(string $segmentKey, array $filters = [], int $limit = 500): array
    {
        $cleanSegment = sanitize_key($segmentKey) ?: 'all_students';
        $limit = max(1, min(1000, $limit));
        $users = [];

        if ($cleanSegment === 'parents') {
            $users = get_users(['role__in' => ['parent', 'cnm_parent'], 'number' => $limit]);
        } elseif ($cleanSegment === 'batch' && !empty($filters['batch_id'])) {
            $batchId = (int) $filters['batch_id'];
            $tEnroll = $this->wpdb->prefix . 'cnm_batch_enrollments';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tEnroll)) === $tEnroll) {
                $ids = $this->wpdb->get_col($this->wpdb->prepare(
                    "SELECT student_id FROM `{$tEnroll}` WHERE batch_id = %d AND status = 'active' LIMIT %d",
                    $batchId,
                    $limit
                )) ?: [];
                if (!empty($ids)) {
                    $users = get_users(['include' => array_map('intval', $ids)]);
                }
            }
        } elseif ($cleanSegment === 'active_paid') {
            $tEnt = $this->wpdb->prefix . 'cnm_entitlements';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tEnt)) === $tEnt) {
                $ids = $this->wpdb->get_col($this->wpdb->prepare(
                    "SELECT DISTINCT student_id FROM `{$tEnt}` WHERE status = 'active' LIMIT %d",
                    $limit
                )) ?: [];
                if (!empty($ids)) {
                    $users = get_users(['include' => array_map('intval', $ids)]);
                }
            }
        } elseif ($cleanSegment === 'program' && !empty($filters['product_code'])) {
            $tEnt = $this->wpdb->prefix . 'cnm_entitlements';
            $pCode = sanitize_key((string) $filters['product_code']);
            if ($pCode !== '' && $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tEnt)) === $tEnt) {
                $ids = $this->wpdb->get_col($this->wpdb->prepare(
                    "SELECT DISTINCT student_id FROM `{$tEnt}` WHERE status = 'active' AND product_code = %s LIMIT %d",
                    $pCode,
                    $limit
                )) ?: [];
                if (!empty($ids)) {
                    $users = get_users(['include' => array_map('intval', $ids)]);
                }
            }
        } elseif ($cleanSegment === 'at_risk_7d') {
            $allStudents = get_users(['role' => 'student', 'number' => $limit]);
            $tFocus = $this->wpdb->prefix . 'cnm_focus_sessions';
            $activeIds = [];
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tFocus)) === $tFocus) {
                $activeIds = array_flip(array_map('intval', $this->wpdb->get_col(
                    "SELECT DISTINCT student_id FROM `{$tFocus}` WHERE COALESCE(completed_at_utc, completed_at, started_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)"
                ) ?: []));
            }
            foreach ($allStudents as $stu) {
                if (!isset($activeIds[(int) $stu->ID])) {
                    $users[] = $stu;
                }
            }
        } else {
            $users = get_users(['role' => 'student', 'number' => $limit]);
        }

        // Optional explicit test-user include/exclude override
        $includeIds = array_filter(array_map('intval', (array) ($filters['user_ids'] ?? [])));
        if (!empty($includeIds)) {
            $users = get_users(['include' => $includeIds]);
        }

        $channel = strtolower(trim((string) ($filters['channel'] ?? 'whatsapp')));
        if (!in_array($channel, self::SUPPORTED_CHANNELS, true)) {
            $channel = 'whatsapp';
        }

        $recipients = [];
        $eligible = 0;
        $optedOut = 0;
        foreach ($users as $u) {
            $uid = (int) ($u->ID ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $isOptedOut = $this->isUserOptedOut($uid, $channel);
            if ($isOptedOut) {
                $optedOut++;
            } else {
                $eligible++;
            }
            $recipients[] = [
                'user_id'    => $uid,
                'name'       => (string) ($u->display_name ?: $u->user_login),
                'email'      => (string) ($u->user_email ?? ''),
                'phone'      => LiveNotificationDispatcher::resolveUserPhone($uid),
                'program'    => sanitize_text_field((string) (get_user_meta($uid, 'cnm_target_exam', true) ?: 'JEE/NEET')),
                'opted_out'  => $isOptedOut,
            ];
        }

        return [
            'segment_key' => $cleanSegment,
            'channel'     => $channel,
            'total'       => count($recipients),
            'eligible'    => $eligible,
            'opted_out'   => $optedOut,
            'recipients'  => $recipients,
        ];
    }

    /**
     * Render a template string safely with recipient placeholders.
     */
    public function renderMessage(string $template, array $recipient): string
    {
        $replacements = [
            '{{student_name}}' => (string) ($recipient['name'] ?? 'Student'),
            '{{program}}'      => (string) ($recipient['program'] ?? 'CNM 5R'),
            '{{exam_target}}'  => (string) ($recipient['program'] ?? 'JEE/NEET'),
        ];
        return strtr($template, $replacements);
    }

    /**
     * Create a broadcast campaign (scheduled or immediate staged dispatch — NEVER live send).
     */
    public function createCampaign(array $data, int $actorId): array
    {
        $title = sanitize_text_field(trim((string) ($data['title'] ?? '')));
        $channel = strtolower(trim((string) ($data['channel'] ?? 'whatsapp')));
        if (!in_array($channel, self::SUPPORTED_CHANNELS, true)) {
            throw new InvalidArgumentException('Unsupported channel. Allowed: whatsapp, email, sms.');
        }

        $bodyTemplate = sanitize_textarea_field(trim((string) ($data['body_template'] ?? '')));
        if ($title === '' || $bodyTemplate === '') {
            throw new InvalidArgumentException('Campaign title and message body are required.');
        }

        $templateCode = sanitize_text_field(trim((string) ($data['template_code'] ?? 'CUSTOM_BROADCAST')));
        $subject = sanitize_text_field(trim((string) ($data['subject'] ?? $title)));
        $segmentKey = sanitize_key((string) ($data['segment_key'] ?? 'all_students')) ?: 'all_students';
        $filters = is_array($data['segment_filters'] ?? null) ? $data['segment_filters'] : [];
        $filters['channel'] = $channel;

        $scheduledAt = !empty($data['scheduled_at']) ? sanitize_text_field((string) $data['scheduled_at']) : null;
        $dispatchNow = !empty($data['dispatch_now']);
        $now = current_time('mysql');

        $isFuture = ($scheduledAt !== null && strtotime($scheduledAt) > strtotime($now));
        $status = $isFuture ? 'scheduled' : 'draft';

        $campaignUid = 'camp_' . wp_generate_uuid4();
        $tCampaigns = $this->wpdb->prefix . 'cnm_broadcast_campaigns';
        $this->wpdb->insert($tCampaigns, [
            'campaign_uid'         => $campaignUid,
            'title'                => $title,
            'channel'              => $channel,
            'template_code'        => $templateCode,
            'subject'              => $subject,
            'body_template'        => $bodyTemplate,
            'segment_key'          => $segmentKey,
            'segment_filters_json' => wp_json_encode($filters),
            'status'               => $status,
            'scheduled_at'         => $scheduledAt,
            'created_by'           => $actorId,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);

        $campaignId = (int) $this->wpdb->insert_id;

        if ($dispatchNow && !$isFuture) {
            return $this->dispatchCampaignStaged($campaignId);
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tCampaigns}` WHERE id = %d LIMIT 1", $campaignId), ARRAY_A);
        return [
            'success'      => true,
            'adapter_mode' => 'staged',
            'campaign'     => $row,
        ];
    }

    /**
     * Dispatch a campaign strictly through STAGED adapters into wp_cnm_notification_logs + wp_cnm_outbox_events.
     * Enforces opt-out rules per recipient. NEVER sends live external WhatsApp/SMS/Email.
     */
    public function dispatchCampaignStaged(int $campaignId): array
    {
        $tCampaigns = $this->wpdb->prefix . 'cnm_broadcast_campaigns';
        $campaign = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tCampaigns}` WHERE id = %d LIMIT 1", $campaignId), ARRAY_A);
        if (!$campaign) {
            throw new InvalidArgumentException("Campaign #{$campaignId} not found.");
        }

        $filters = !empty($campaign['segment_filters_json']) ? json_decode((string) $campaign['segment_filters_json'], true) : [];
        if (!is_array($filters)) {
            $filters = [];
        }
        $channel = (string) ($campaign['channel'] ?? 'whatsapp');
        $filters['channel'] = $channel;

        $audience = $this->resolveAudienceSegment((string) $campaign['segment_key'], $filters);
        $now = current_time('mysql');
        $tLogs = $this->wpdb->prefix . 'cnm_notification_logs';

        $stagedCount = 0;
        $optedOutCount = 0;
        $failedCount = 0;

        foreach ($audience['recipients'] as $rec) {
            $uid = (int) $rec['user_id'];
            $target = $channel === 'email'
                ? (string) ($rec['email'] ?: ('user#' . $uid))
                : (string) ($rec['phone'] ?: ('user#' . $uid));
            $renderedBody = $this->renderMessage((string) $campaign['body_template'], $rec);
            $payloadJson = wp_json_encode([
                'campaign_id'  => $campaignId,
                'campaign_uid' => $campaign['campaign_uid'],
                'adapter_mode' => 'staged',
                'subject'      => (string) $campaign['subject'],
                'message'      => $renderedBody,
            ]);

            if (!empty($rec['opted_out'])) {
                $optedOutCount++;
                $this->wpdb->insert($tLogs, [
                    'user_id'             => $uid,
                    'channel'             => $channel,
                    'event_type'          => 'broadcast_' . $campaign['segment_key'],
                    'recipient_target'    => $target,
                    'template_code'       => (string) $campaign['template_code'],
                    'status'              => 'skipped_opt_out',
                    'provider'            => 'staged_' . $channel,
                    'provider_message_id' => null,
                    'payload_json'        => $payloadJson,
                    'error_message'       => 'Recipient opted out of ' . $channel . ' broadcasts.',
                    'created_at'          => $now,
                ]);
                continue;
            }

            $stagedMsgId = 'staged_' . $channel . '_' . $campaignId . '_' . $uid . '_' . substr(md5($now . $uid), 0, 8);
            $ok = $this->wpdb->insert($tLogs, [
                'user_id'             => $uid,
                'channel'             => $channel,
                'event_type'          => 'broadcast_' . $campaign['segment_key'],
                'recipient_target'    => $target,
                'template_code'       => (string) $campaign['template_code'],
                'status'              => 'staged',
                'provider'            => 'staged_' . $channel,
                'provider_message_id' => $stagedMsgId,
                'payload_json'        => $payloadJson,
                'error_message'       => null,
                'created_at'          => $now,
            ]);

            if ($ok !== false) {
                $stagedCount++;
            } else {
                $failedCount++;
            }
        }

        // Record durable outbox summary event for observability
        $tOutbox = $this->wpdb->prefix . 'cnm_outbox_events';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tOutbox)) === $tOutbox) {
            $outPayload = wp_json_encode([
                'campaign_id'     => $campaignId,
                'campaign_uid'    => $campaign['campaign_uid'],
                'channel'         => $channel,
                'adapter_mode'    => 'staged',
                'target_count'    => $audience['total'],
                'staged_count'    => $stagedCount,
                'opted_out_count' => $optedOutCount,
            ]);
            $this->wpdb->insert($tOutbox, [
                'event_uuid'   => wp_generate_uuid4(),
                'action_id'    => 'bcast_' . $campaign['campaign_uid'],
                'student_id'   => 0,
                'tool_type'    => 'comms',
                'tool_key'     => 'broadcast',
                'event_type'   => 'broadcast_staged',
                'payload'      => $outPayload,
                'payload_hash' => hash('sha256', $outPayload),
                'status'       => 'completed',
                'attempts'     => 1,
                'max_attempts' => 5,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
        }

        $this->wpdb->update($tCampaigns, [
            'status'          => 'completed',
            'dispatched_at'   => $now,
            'target_count'    => $audience['total'],
            'staged_count'    => $stagedCount,
            'opted_out_count' => $optedOutCount,
            'failed_count'    => $failedCount,
            'updated_at'      => $now,
        ], ['id' => $campaignId]);

        $updated = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tCampaigns}` WHERE id = %d LIMIT 1", $campaignId), ARRAY_A);
        return [
            'success'      => true,
            'adapter_mode' => 'staged',
            'campaign'     => $updated,
            'summary'      => [
                'total'     => $audience['total'],
                'staged'    => $stagedCount,
                'opted_out' => $optedOutCount,
                'failed'    => $failedCount,
            ],
        ];
    }

    /**
     * Dispatch all scheduled campaigns whose scheduled_at <= current time.
     */
    public function runScheduledCampaigns(): array
    {
        $tCampaigns = $this->wpdb->prefix . 'cnm_broadcast_campaigns';
        $now = current_time('mysql');
        $due = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT id FROM `{$tCampaigns}` WHERE status = 'scheduled' AND scheduled_at IS NOT NULL AND scheduled_at <= %s ORDER BY scheduled_at ASC LIMIT 20",
            $now
        )) ?: [];

        $dispatched = [];
        foreach ($due as $cid) {
            $dispatched[] = $this->dispatchCampaignStaged((int) $cid);
        }
        return ['ran' => count($dispatched), 'campaigns' => $dispatched];
    }

    public function listCampaigns(int $limit = 30, int $offset = 0): array
    {
        $tCampaigns = $this->wpdb->prefix . 'cnm_broadcast_campaigns';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tCampaigns)) !== $tCampaigns) {
            return ['campaigns' => [], 'total' => 0];
        }
        $total = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$tCampaigns}`");
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM `{$tCampaigns}` ORDER BY id DESC LIMIT %d OFFSET %d",
            max(1, min(100, $limit)),
            max(0, $offset)
        ), ARRAY_A) ?: [];
        return ['campaigns' => $rows, 'total' => $total];
    }

    /**
     * Paginated delivery & failure logs over `wp_cnm_notification_logs` + `wp_cnm_outbox_events`.
     */
    public function getLogsAndOutbox(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $tLogs = $this->wpdb->prefix . 'cnm_notification_logs';
        $tOutbox = $this->wpdb->prefix . 'cnm_outbox_events';
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['channel'])) {
            $where[] = 'channel = %s';
            $params[] = sanitize_key((string) $filters['channel']);
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $params[] = sanitize_key((string) $filters['status']);
        }
        $whereSql = implode(' AND ', $where);

        $logs = [];
        $totalLogs = 0;
        $counts = ['staged' => 0, 'sent' => 0, 'failed' => 0, 'skipped_opt_out' => 0];

        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tLogs)) === $tLogs) {
            $totalLogs = empty($params)
                ? (int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$tLogs}` WHERE {$whereSql}")
                : (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM `{$tLogs}` WHERE {$whereSql}", ...$params));

            $sqlParams = array_merge($params, [max(1, min(200, $limit)), max(0, $offset)]);
            $logs = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM `{$tLogs}` WHERE {$whereSql} ORDER BY id DESC LIMIT %d OFFSET %d",
                ...$sqlParams
            ), ARRAY_A) ?: [];

            $aggRows = $this->wpdb->get_results("SELECT status, COUNT(*) AS cnt FROM `{$tLogs}` GROUP BY status", ARRAY_A) ?: [];
            foreach ($aggRows as $ar) {
                $st = (string) ($ar['status'] ?? '');
                if (isset($counts[$st])) {
                    $counts[$st] = (int) $ar['cnt'];
                }
            }
        }

        $outboxEvents = [];
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tOutbox)) === $tOutbox) {
            $outboxEvents = $this->wpdb->get_results(
                "SELECT id, event_uuid, tool_type, event_type, status, attempts, last_error, created_at
                 FROM `{$tOutbox}`
                 WHERE tool_type IN ('comms', 'commerce', 'notifications')
                 ORDER BY id DESC
                 LIMIT 25",
                ARRAY_A
            ) ?: [];
        }

        return [
            'logs'          => $logs,
            'total_logs'    => $totalLogs,
            'counts'        => $counts,
            'outbox_events' => $outboxEvents,
        ];
    }

    /**
     * Re-stage a failed notification log row safely (no live external dispatch).
     */
    public function retryFailedLogStaged(int $logId): array
    {
        if ($logId <= 0) {
            return ['success' => false, 'error' => 'Invalid log ID'];
        }
        $tLogs = $this->wpdb->prefix . 'cnm_notification_logs';
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tLogs}` WHERE id = %d LIMIT 1", $logId), ARRAY_A);
        if (!$row) {
            return ['success' => false, 'error' => 'Log entry not found'];
        }
        $channel = (string) ($row['channel'] ?? 'whatsapp');
        $this->wpdb->update($tLogs, [
            'status'              => 'staged',
            'provider'            => 'staged_' . $channel,
            'provider_message_id' => 'staged_retry_' . $logId . '_' . time(),
            'error_message'       => null,
        ], ['id' => $logId]);

        return ['success' => true, 'log_id' => $logId, 'status' => 'staged'];
    }
}
