<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Parent;

use CNM\Dashboard\Modules\TestManagement\Services\TestService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Notification\LiveNotificationDispatcher;
use wpdb;

/**
 * Parent Weekly Digest & Milestone/Inactivity Alerts Service (P05).
 *
 * Generates weekly digest snapshots into `wp_cnm_parent_digests`,
 * dispatches via staged Email/WhatsApp/In-App adapters (`LiveNotificationDispatcher`),
 * and emits deduplicated test-result & 3+ day inactivity alerts respecting parent opt-in prefs.
 */
class ParentDigestService
{
    protected wpdb $wpdb;
    protected ParentDashboardService $dashboardSvc;
    protected LiveNotificationDispatcher $notifier;

    public function __construct(
        ?wpdb $wpdb = null,
        ?ParentDashboardService $dashboardSvc = null,
        ?LiveNotificationDispatcher $notifier = null
    ) {
        $this->wpdb         = $wpdb ?? $GLOBALS['wpdb'];
        $this->dashboardSvc = $dashboardSvc ?? new ParentDashboardService($this->wpdb);
        $this->notifier     = $notifier ?? new LiveNotificationDispatcher([], $this->wpdb);
    }

    /**
     * Generate and persist a weekly digest for one `(parent, student)` pair and dispatch per opt-ins.
     *
     * @return array<string, mixed>
     */
    public function generateAndDispatchWeeklyDigest(int $parentId, int $studentId, bool $force = false): array
    {
        if ($parentId <= 0 || $studentId <= 0) {
            return ['success' => false, 'error' => 'invalid_ids'];
        }
        if (!AuthorizationService::checkParentMapping($parentId, $studentId)) {
            return ['success' => false, 'error' => 'not_linked'];
        }

        $testService = function_exists('cnm_app') ? cnm_app(TestService::class) : null;
        $testHistory = $testService ? $testService->getStudentHistory($studentId) : [];
        $summary     = $this->dashboardSvc->buildWeeklySummary($studentId, $testHistory);
        $verdict     = $this->dashboardSvc->buildHeadlineVerdict($studentId, $summary, $testHistory);
        $weekStart   = (string) ($summary['week_start_date'] ?? date('Y-m-d', strtotime('monday this week')));

        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? (string) $studentUser->display_name : ('Student #' . $studentId);

        // Strictly VIS_PARENT safe snapshot (zero REWIRE private notes)
        $snapshot = [
            'student_id'              => $studentId,
            'student_name'            => $studentName,
            'week_start_date'         => $weekStart,
            'verdict_label'           => (string) ($verdict['label'] ?? 'On track'),
            'verdict_reason'          => (string) ($verdict['reason'] ?? ''),
            'weekly_focus_minutes'    => (int) ($summary['weekly_focus_minutes'] ?? 0),
            'focus_wow_delta_min'     => (int) ($summary['focus_wow_delta_min'] ?? 0),
            'completed_missions_week' => (int) ($summary['completed_missions_week'] ?? 0),
            'recent_tests_count'      => (int) ($summary['recent_tests_count'] ?? 0),
            'latest_test'             => $summary['latest_test'] ?? null,
            'plan_tier'               => (string) ($summary['plan_status']['tier_label'] ?? 'Starter'),
        ];

        $tDigests = $this->wpdb->prefix . 'cnm_parent_digests';
        $existing = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, delivered_at FROM {$tDigests} WHERE parent_id = %d AND student_id = %d AND week_start_date = %s LIMIT 1",
            $parentId,
            $studentId,
            $weekStart
        ), ARRAY_A);

        if ($existing && !empty($existing['delivered_at']) && !$force) {
            return [
                'success'     => true,
                'skipped'     => true,
                'digest_id'   => (int) $existing['id'],
                'week_start'  => $weekStart,
                'snapshot'    => $snapshot,
            ];
        }

        $prefs = $this->dashboardSvc->getNotificationPrefs($parentId);
        $channels = [LiveNotificationDispatcher::CHANNEL_IN_APP];
        if (!empty($prefs['weekly_digest_email'])) {
            $channels[] = LiveNotificationDispatcher::CHANNEL_EMAIL;
        }
        if (!empty($prefs['weekly_digest_whatsapp'])) {
            $channels[] = LiveNotificationDispatcher::CHANNEL_WHATSAPP;
        }

        $title = sprintf('Weekly Digest for %s (%s)', $studentName, $weekStart);
        $body  = sprintf(
            '%s: %s. %d min focus, %d missions completed this week.',
            $verdict['label'],
            $verdict['reason'],
            $snapshot['weekly_focus_minutes'],
            $snapshot['completed_missions_week']
        );

        $dispatchRes = $this->notifier->dispatch($parentId, 'parent_weekly_digest', [
            'title'               => $title,
            'message'             => $body,
            'type'                => 'parent_digest',
            'action_url'          => home_url('/parent?child_id=' . $studentId),
            'template_parameters' => [
                'student_name'  => $studentName,
                'focus_minutes' => (string) $snapshot['weekly_focus_minutes'],
                'missions'      => (string) $snapshot['completed_missions_week'],
                'verdict'       => $snapshot['verdict_label'],
            ],
        ], $channels);

        $channelStr = implode(',', $channels);
        $now = current_time('mysql');

        if ($existing) {
            $digestId = (int) $existing['id'];
            $this->wpdb->update($tDigests, [
                'summary_json'      => wp_json_encode($snapshot),
                'delivered_channel' => substr($channelStr, 0, 32),
                'delivered_at'      => $now,
            ], ['id' => $digestId]);
        } else {
            $this->wpdb->insert($tDigests, [
                'parent_id'         => $parentId,
                'student_id'        => $studentId,
                'week_start_date'   => $weekStart,
                'summary_json'      => wp_json_encode($snapshot),
                'delivered_channel' => substr($channelStr, 0, 32),
                'delivered_at'      => $now,
                'created_at'        => $now,
            ]);
            $digestId = (int) $this->wpdb->insert_id;
        }

        // Also check 3+ day inactivity & test milestone alerts
        $alertsSent = $this->checkAndDispatchAlerts($parentId, $studentId, $summary, $prefs);

        return [
            'success'      => true,
            'skipped'      => false,
            'digest_id'    => $digestId,
            'week_start'   => $weekStart,
            'channels'     => $channels,
            'dispatch'     => $dispatchRes,
            'alerts_sent'  => $alertsSent,
            'snapshot'     => $snapshot,
        ];
    }

    /**
     * Cron entry point: iterate all active parent-student mappings and dispatch weekly digests & alerts.
     *
     * @return array{processed: int, dispatched: int, skipped: int}
     */
    public function runScheduledWeeklyDigests(bool $force = false): array
    {
        $tMap = $this->wpdb->prefix . 'cnm_parent_student_mappings';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tMap)) !== $tMap) {
            return ['processed' => 0, 'dispatched' => 0, 'skipped' => 0];
        }

        $mappings = $this->wpdb->get_results(
            "SELECT parent_id, student_id FROM {$tMap} ORDER BY mapping_id ASC LIMIT 500",
            ARRAY_A
        ) ?: [];

        $processed = 0;
        $dispatched = 0;
        $skipped = 0;

        foreach ($mappings as $m) {
            $pid = (int) ($m['parent_id'] ?? 0);
            $sid = (int) ($m['student_id'] ?? 0);
            if ($pid <= 0 || $sid <= 0) {
                continue;
            }
            $processed++;
            $res = $this->generateAndDispatchWeeklyDigest($pid, $sid, $force);
            if (!empty($res['success']) && empty($res['skipped'])) {
                $dispatched++;
            } elseif (!empty($res['skipped'])) {
                $skipped++;
            }
        }

        return [
            'processed'  => $processed,
            'dispatched' => $dispatched,
            'skipped'    => $skipped,
        ];
    }

    /**
     * Evaluate and dispatch deduplicated 3+ day inactivity and test-result alerts.
     *
     * @return array<int, string>
     */
    protected function checkAndDispatchAlerts(int $parentId, int $studentId, array $summary, array $prefs): array
    {
        $sent = [];
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? (string) $studentUser->display_name : ('Student #' . $studentId);
        $todayKey    = gmdate('Y-m-d');

        // 1. 3+ Day Inactivity Alert (deduped daily via transient)
        $inactivityDays = $summary['inactivity_days'] ?? null;
        if (!empty($prefs['inactivity_alerts']) && $inactivityDays !== null && (int) $inactivityDays >= 3) {
            $dedupeKey = "cnm_par_inact_{$parentId}_{$studentId}_{$todayKey}";
            if (!get_transient($dedupeKey)) {
                $this->notifier->dispatch($parentId, 'student_inactivity_alert', [
                    'title'      => sprintf('%s: %d-Day Study Break Detected', $studentName, (int) $inactivityDays),
                    'message'    => sprintf('%s has not logged a focus block or mission for %d days. Consider a supportive check-in or mentor callback.', $studentName, (int) $inactivityDays),
                    'type'       => 'inactivity_alert',
                    'action_url' => home_url('/parent?child_id=' . $studentId),
                ], [LiveNotificationDispatcher::CHANNEL_IN_APP, LiveNotificationDispatcher::CHANNEL_EMAIL]);
                set_transient($dedupeKey, 1, DAY_IN_SECONDS);
                $sent[] = 'inactivity_alert';
            }
        }

        // 2. Recent Test Result Alert (deduped by test date + name)
        $latestTest = $summary['latest_test'] ?? null;
        if (!empty($prefs['test_result_alerts']) && is_array($latestTest) && !empty($latestTest['date'])) {
            $testHash = substr(md5((string) $latestTest['name'] . '|' . (string) $latestTest['date']), 0, 12);
            $testDedupeKey = "cnm_par_test_{$parentId}_{$studentId}_{$testHash}";
            if (!get_transient($testDedupeKey)) {
                $src = !empty($latestTest['is_manual']) ? 'Self-reported' : 'Verified Assessment';
                $this->notifier->dispatch($parentId, 'test_attempt_submitted', [
                    'title'      => sprintf('New Test Score: %s (%.1f%%)', $latestTest['name'], (float) $latestTest['percentage']),
                    'message'    => sprintf('%s scored %s (%.1f%% · %s).', $studentName, $latestTest['score'], (float) $latestTest['percentage'], $src),
                    'type'       => 'test_alert',
                    'action_url' => home_url('/parent?child_id=' . $studentId),
                ], [LiveNotificationDispatcher::CHANNEL_IN_APP, LiveNotificationDispatcher::CHANNEL_EMAIL]);
                set_transient($testDedupeKey, 1, 7 * DAY_IN_SECONDS);
                $sent[] = 'test_result_alert';
            }
        }

        return $sent;
    }
}
