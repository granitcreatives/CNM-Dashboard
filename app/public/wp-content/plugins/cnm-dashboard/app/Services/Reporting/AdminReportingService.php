<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reporting;

use InvalidArgumentException;
use wpdb;

/**
 * Admin Reporting, Formula-Safe CSV Exports, Cohort Analytics & Scheduled Digests (A08).
 */
class AdminReportingService
{
    public const EXPORT_TYPES = [
        'students',
        'attendance_focus',
        'test_performance',
        'doubts',
        'revenue',
    ];

    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    /**
     * Neutralize spreadsheet formula-injection payloads (=, +, -, @, tab, CR)
     * and properly quote RFC-4180 CSV cells.
     */
    public static function escapeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        $str = str_replace(["\r\n", "\r", "\n"], ' ', $str);
        if ($str !== '' && preg_match('/^[=+\-@\t]/', $str) === 1) {
            $str = "'" . $str;
        }
        return '"' . str_replace('"', '""', $str) . '"';
    }

    public static function buildCsvString(array $headers, array $rows): string
    {
        $lines = [];
        $lines[] = implode(',', array_map([self::class, 'escapeCsvCell'], $headers));
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map([self::class, 'escapeCsvCell'], $row));
        }
        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Export server-side dataset with pagination & formula-injection protection.
     */
    public function exportDataset(string $type, array $filters = [], int $limit = 1000, int $offset = 0): array
    {
        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::EXPORT_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported export type: ' . $cleanType);
        }

        $limit = max(1, min(5000, $limit));
        $offset = max(0, $offset);

        return match ($cleanType) {
            'students'         => $this->exportStudents($filters, $limit, $offset),
            'attendance_focus' => $this->exportAttendanceFocus($filters, $limit, $offset),
            'test_performance' => $this->exportTestPerformance($filters, $limit, $offset),
            'doubts'           => $this->exportDoubts($filters, $limit, $offset),
            'revenue'          => $this->exportRevenue($filters, $limit, $offset),
        };
    }

    protected function exportStudents(array $filters, int $limit, int $offset): array
    {
        $p = $this->wpdb->prefix;
        $tEnt = $p . 'cnm_entitlements';
        $tFocus = $p . 'cnm_focus_sessions';

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT u.ID, u.display_name, u.user_email, u.user_registered,
                    MAX(CASE WHEN um_exam.meta_key = 'cnm_target_exam' THEN um_exam.meta_value END) AS target_exam,
                    MAX(CASE WHEN um_dis.meta_key = 'cnm_account_disabled' THEN um_dis.meta_value END) AS disabled_flag
             FROM {$this->wpdb->users} u
             INNER JOIN {$this->wpdb->usermeta} um_cap ON um_cap.user_id = u.ID
                 AND um_cap.meta_key = %s AND um_cap.meta_value LIKE %s
             LEFT JOIN {$this->wpdb->usermeta} um_exam ON um_exam.user_id = u.ID AND um_exam.meta_key = 'cnm_target_exam'
             LEFT JOIN {$this->wpdb->usermeta} um_dis ON um_dis.user_id = u.ID AND um_dis.meta_key = 'cnm_account_disabled'
             GROUP BY u.ID
             ORDER BY u.ID DESC
             LIMIT %d OFFSET %d",
            $p . 'capabilities',
            '%student%',
            $limit,
            $offset
        ), ARRAY_A) ?: [];

        $ids = array_values(array_filter(array_map('intval', array_column($rows, 'ID'))));
        $entMap = [];
        $focusMap = [];
        if (!empty($ids)) {
            $inSql = implode(',', $ids);
            if ($this->tableExists('cnm_entitlements')) {
                $eRows = $this->wpdb->get_results(
                    "SELECT student_id, GROUP_CONCAT(DISTINCT product_code ORDER BY product_code SEPARATOR ',') AS prods
                     FROM `{$tEnt}` WHERE status = 'active' AND student_id IN ({$inSql}) GROUP BY student_id",
                    ARRAY_A
                ) ?: [];
                foreach ($eRows as $er) {
                    $entMap[(int) $er['student_id']] = (string) ($er['prods'] ?? '');
                }
            }
            if ($this->tableExists('cnm_focus_sessions')) {
                $fRows = $this->wpdb->get_results(
                    "SELECT student_id, ROUND(COALESCE(SUM(COALESCE(duration_seconds, 0)), 0) / 60) AS mins_7d, MAX(COALESCE(completed_at_utc, completed_at, started_at)) AS last_focus
                     FROM `{$tFocus}` WHERE student_id IN ({$inSql}) AND COALESCE(completed_at_utc, completed_at, started_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)
                     GROUP BY student_id",
                    ARRAY_A
                ) ?: [];
                foreach ($fRows as $fr) {
                    $focusMap[(int) $fr['student_id']] = $fr;
                }
            }
        }

        $headers = ['Student ID', 'Name', 'Email', 'Target Exam', 'Active Plans', '7d Focus Minutes', 'Last Study At', 'Account Status', 'Registered At'];
        $csvRows = [];
        foreach ($rows as $r) {
            $sid = (int) $r['ID'];
            $f = $focusMap[$sid] ?? [];
            $csvRows[] = [
                $sid,
                (string) ($r['display_name'] ?? ''),
                (string) ($r['user_email'] ?? ''),
                (string) ($r['target_exam'] ?: 'Unset'),
                $entMap[$sid] ?? 'None',
                (int) ($f['mins_7d'] ?? 0),
                (string) ($f['last_focus'] ?? 'Never'),
                !empty($r['disabled_flag']) ? 'Disabled' : 'Active',
                (string) ($r['user_registered'] ?? ''),
            ];
        }

        return [
            'type'     => 'students',
            'filename' => 'cnm-students-export-' . gmdate('Y-m-d') . '.csv',
            'headers'  => $headers,
            'rows'     => $csvRows,
            'csv'      => self::buildCsvString($headers, $csvRows),
            'count'    => count($csvRows),
        ];
    }

    protected function exportAttendanceFocus(array $filters, int $limit, int $offset): array
    {
        $p = $this->wpdb->prefix;
        $tFocus = $p . 'cnm_focus_sessions';
        $tAtt = $p . 'cnm_live_session_attendance';
        $headers = ['Student ID', 'Student Name', 'Focus Sessions (30d)', 'Verified Focus Minutes (30d)', 'Live Classes Attended (30d)', 'Last Activity'];
        $csvRows = [];

        if ($this->tableExists('cnm_focus_sessions')) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT fs.student_id, u.display_name, COUNT(*) AS sessions_30d,
                        ROUND(COALESCE(SUM(COALESCE(fs.duration_seconds, 0)), 0) / 60) AS mins_30d, MAX(COALESCE(fs.completed_at_utc, fs.completed_at, fs.started_at)) AS last_at
                 FROM `{$tFocus}` fs
                 LEFT JOIN {$this->wpdb->users} u ON u.ID = fs.student_id
                 WHERE COALESCE(fs.completed_at_utc, fs.completed_at, fs.started_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)
                 GROUP BY fs.student_id
                 ORDER BY mins_30d DESC
                 LIMIT %d OFFSET %d",
                $limit,
                $offset
            ), ARRAY_A) ?: [];

            $attMap = [];
            if (!empty($rows) && $this->tableExists('cnm_live_session_attendance')) {
                $inSql = implode(',', array_map('intval', array_column($rows, 'student_id')));
                $aRows = $this->wpdb->get_results(
                    "SELECT student_id, COUNT(*) AS cnt FROM `{$tAtt}` WHERE attended = 1 AND student_id IN ({$inSql}) GROUP BY student_id",
                    ARRAY_A
                ) ?: [];
                foreach ($aRows as $ar) {
                    $attMap[(int) $ar['student_id']] = (int) $ar['cnt'];
                }
            }

            foreach ($rows as $r) {
                $sid = (int) $r['student_id'];
                $csvRows[] = [
                    $sid,
                    (string) ($r['display_name'] ?: ('Student #' . $sid)),
                    (int) ($r['sessions_30d'] ?? 0),
                    (int) ($r['mins_30d'] ?? 0),
                    $attMap[$sid] ?? 0,
                    (string) ($r['last_at'] ?? ''),
                ];
            }
        }

        return [
            'type'     => 'attendance_focus',
            'filename' => 'cnm-attendance-focus-' . gmdate('Y-m-d') . '.csv',
            'headers'  => $headers,
            'rows'     => $csvRows,
            'csv'      => self::buildCsvString($headers, $csvRows),
            'count'    => count($csvRows),
        ];
    }

    protected function exportTestPerformance(array $filters, int $limit, int $offset): array
    {
        $p = $this->wpdb->prefix;
        $tScores = $p . 'cnm_test_scores';
        $headers = ['Score ID', 'Student ID', 'Student Name', 'Test Name', 'Exam Type', 'Score Obtained', 'Max Score', 'Source', 'Test Date'];
        $csvRows = [];

        if ($this->tableExists('cnm_test_scores')) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT ts.score_id, ts.student_id, u.display_name, ts.test_name_custom, ts.test_type,
                        ts.score_obtained, ts.max_marks, ts.test_source, ts.attempt_date
                 FROM `{$tScores}` ts
                 LEFT JOIN {$this->wpdb->users} u ON u.ID = ts.student_id
                 ORDER BY ts.score_id DESC
                 LIMIT %d OFFSET %d",
                $limit,
                $offset
            ), ARRAY_A) ?: [];

            foreach ($rows as $r) {
                $csvRows[] = [
                    (int) ($r['score_id'] ?? 0),
                    (int) ($r['student_id'] ?? 0),
                    (string) ($r['display_name'] ?: ('Student #' . (int) ($r['student_id'] ?? 0))),
                    (string) ($r['test_name_custom'] ?: ('Test #' . (int) ($r['score_id'] ?? 0))),
                    (string) ($r['test_type'] ?? ''),
                    (string) ($r['score_obtained'] ?? '0'),
                    (string) ($r['max_marks'] ?? '0'),
                    (string) ($r['test_source'] ?? 'self_reported'),
                    (string) ($r['attempt_date'] ?? ''),
                ];
            }
        }

        return [
            'type'     => 'test_performance',
            'filename' => 'cnm-test-performance-' . gmdate('Y-m-d') . '.csv',
            'headers'  => $headers,
            'rows'     => $csvRows,
            'csv'      => self::buildCsvString($headers, $csvRows),
            'count'    => count($csvRows),
        ];
    }

    protected function exportDoubts(array $filters, int $limit, int $offset): array
    {
        $p = $this->wpdb->prefix;
        $tDoubts = $p . 'cnm_doubts';
        $headers = ['Doubt ID', 'UID', 'Student ID', 'Subject', 'Title', 'Status', 'Priority', 'SLA Target (h)', 'SLA Breached', 'Escalation Level', 'Assigned Tutor ID', 'Created At', 'Resolved At'];
        $csvRows = [];

        if ($this->tableExists('cnm_doubts')) {
            $hasSla = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM `{$tDoubts}` LIKE %s", 'sla_breached')) === 'sla_breached';
            $slaCols = $hasSla ? 'priority, sla_target_hours, sla_breached, escalation_level' : "'normal' AS priority, 24 AS sla_target_hours, 0 AS sla_breached, 0 AS escalation_level";
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, doubt_uid, student_id, subject_name, title, status, {$slaCols}, assigned_tutor_id, created_at, resolved_at
                 FROM `{$tDoubts}`
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d",
                $limit,
                $offset
            ), ARRAY_A) ?: [];

            foreach ($rows as $r) {
                $csvRows[] = [
                    (int) ($r['id'] ?? 0),
                    (string) ($r['doubt_uid'] ?? ''),
                    (int) ($r['student_id'] ?? 0),
                    (string) ($r['subject_name'] ?? ''),
                    (string) ($r['title'] ?? ''),
                    (string) ($r['status'] ?? ''),
                    (string) ($r['priority'] ?? 'normal'),
                    (int) ($r['sla_target_hours'] ?? 24),
                    !empty($r['sla_breached']) ? 'YES' : 'NO',
                    (int) ($r['escalation_level'] ?? 0),
                    (int) ($r['assigned_tutor_id'] ?? 0),
                    (string) ($r['created_at'] ?? ''),
                    (string) ($r['resolved_at'] ?? ''),
                ];
            }
        }

        return [
            'type'     => 'doubts',
            'filename' => 'cnm-doubts-sla-' . gmdate('Y-m-d') . '.csv',
            'headers'  => $headers,
            'rows'     => $csvRows,
            'csv'      => self::buildCsvString($headers, $csvRows),
            'count'    => count($csvRows),
        ];
    }

    protected function exportRevenue(array $filters, int $limit, int $offset): array
    {
        $p = $this->wpdb->prefix;
        $tOrders = $p . 'cnm_orders';
        $headers = ['Order ID', 'Order Number', 'Student ID', 'Offer Code', 'Product', 'Amount (INR)', 'Currency', 'Payment Status', 'Admission Status', 'Gateway', 'Created At'];
        $csvRows = [];

        if ($this->tableExists('cnm_orders')) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, order_number, student_id, offer_code, product_code, amount, currency, payment_status, admission_status, gateway_provider, created_at
                 FROM `{$tOrders}`
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d",
                $limit,
                $offset
            ), ARRAY_A) ?: [];

            foreach ($rows as $r) {
                $csvRows[] = [
                    (int) ($r['id'] ?? 0),
                    (string) ($r['order_number'] ?? ''),
                    (int) ($r['student_id'] ?? 0),
                    (string) ($r['offer_code'] ?? ''),
                    (string) ($r['product_code'] ?? ''),
                    number_format(((int) ($r['amount'] ?? 0)) / 100, 2, '.', ''),
                    (string) ($r['currency'] ?? 'INR'),
                    (string) ($r['payment_status'] ?? ''),
                    (string) ($r['admission_status'] ?? ''),
                    (string) ($r['gateway_provider'] ?? ''),
                    (string) ($r['created_at'] ?? ''),
                ];
            }
        }

        return [
            'type'     => 'revenue',
            'filename' => 'cnm-revenue-orders-' . gmdate('Y-m-d') . '.csv',
            'headers'  => $headers,
            'rows'     => $csvRows,
            'csv'      => self::buildCsvString($headers, $csvRows),
            'count'    => count($csvRows),
        ];
    }

    /**
     * Live Cohort Analytics computed strictly from real DB aggregates.
     */
    public function getCohortAnalytics(): array
    {
        $p = $this->wpdb->prefix;
        $tEnt = $p . 'cnm_entitlements';
        $tBatches = $p . 'cnm_batches';
        $tEnroll = $p . 'cnm_batch_enrollments';
        $tFocus = $p . 'cnm_focus_sessions';
        $tDoubts = $p . 'cnm_doubts';
        $tOrders = $p . 'cnm_orders';

        $activeStudentsByProduct = [];
        if ($this->tableExists('cnm_entitlements')) {
            $activeStudentsByProduct = $this->wpdb->get_results(
                "SELECT product_code, COUNT(DISTINCT student_id) AS active_students
                 FROM `{$tEnt}` WHERE status = 'active'
                 GROUP BY product_code ORDER BY active_students DESC",
                ARRAY_A
            ) ?: [];
        }

        $batchesSummary = [];
        if ($this->tableExists('cnm_batches') && $this->tableExists('cnm_batch_enrollments')) {
            $batchesSummary = $this->wpdb->get_results(
                "SELECT b.id, b.batch_code, b.title, b.program_slug, b.target_exam, b.capacity, b.status,
                        COUNT(e.id) AS enrolled_count
                 FROM `{$tBatches}` b
                 LEFT JOIN `{$tEnroll}` e ON e.batch_id = b.id AND e.status = 'active'
                 GROUP BY b.id
                 ORDER BY b.id DESC LIMIT 50",
                ARRAY_A
            ) ?: [];
        }

        $focus7d = $this->tableExists('cnm_focus_sessions')
            ? $this->wpdb->get_row(
                "SELECT COUNT(DISTINCT student_id) AS active_learners, ROUND(COALESCE(SUM(COALESCE(duration_seconds, 0)), 0) / 60) AS total_minutes
                 FROM `{$tFocus}` WHERE COALESCE(completed_at_utc, completed_at, started_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)",
                ARRAY_A
            )
            : ['active_learners' => 0, 'total_minutes' => 0];

        $doubtsStats = $this->tableExists('cnm_doubts')
            ? $this->wpdb->get_row(
                "SELECT COUNT(*) AS total, COUNT(CASE WHEN status IN ('answered','resolved') THEN 1 END) AS answered_or_resolved
                 FROM `{$tDoubts}`",
                ARRAY_A
            )
            : ['total' => 0, 'answered_or_resolved' => 0];

        $rev30dPaise = $this->tableExists('cnm_orders')
            ? (int) $this->wpdb->get_var(
                "SELECT COALESCE(SUM(amount), 0) FROM `{$tOrders}` WHERE payment_status = 'captured' AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)"
            )
            : 0;

        return [
            'products'            => $activeStudentsByProduct,
            'batches'             => $batchesSummary,
            'focus_7d'            => [
                'active_learners' => (int) ($focus7d['active_learners'] ?? 0),
                'total_minutes'   => (int) ($focus7d['total_minutes'] ?? 0),
            ],
            'doubts_resolution'   => [
                'total'                => (int) ($doubtsStats['total'] ?? 0),
                'answered_or_resolved' => (int) ($doubtsStats['answered_or_resolved'] ?? 0),
            ],
            'revenue_30d_paise'   => $rev30dPaise,
            'min_cohort_notice'   => 'Cohort comparative percentiles require >= 30 active learners.',
        ];
    }

    public function listSchedules(): array
    {
        if (!$this->tableExists('cnm_report_schedules')) {
            return [];
        }
        $t = $this->wpdb->prefix . 'cnm_report_schedules';
        return $this->wpdb->get_results("SELECT * FROM `{$t}` ORDER BY id DESC LIMIT 50", ARRAY_A) ?: [];
    }

    public function saveSchedule(array $data, int $actorId): array
    {
        $reportType = strtolower(trim((string) ($data['report_type'] ?? 'weekly_digest')));
        $allowedTypes = array_merge(self::EXPORT_TYPES, ['weekly_digest', 'gst_summary']);
        if (!in_array($reportType, $allowedTypes, true)) {
            throw new InvalidArgumentException('Invalid scheduled report_type.');
        }

        $title = sanitize_text_field(trim((string) ($data['title'] ?? ucwords(str_replace('_', ' ', $reportType)))));
        $cadence = in_array(strtolower((string) ($data['cadence'] ?? 'weekly')), ['daily', 'weekly', 'monthly'], true)
            ? strtolower((string) $data['cadence'])
            : 'weekly';

        $rawEmails = $data['recipient_emails'] ?? [];
        if (is_string($rawEmails)) {
            $rawEmails = array_map('trim', explode(',', $rawEmails));
        }
        $emails = array_values(array_filter(array_map('sanitize_email', (array) $rawEmails), 'is_email'));
        $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1;

        $nextInterval = match ($cadence) {
            'daily'   => '+1 day',
            'monthly' => '+1 month',
            default   => '+7 days',
        };
        $now = current_time('mysql');
        $nextRun = gmdate('Y-m-d H:i:s', strtotime($nextInterval, strtotime($now)));

        $t = $this->wpdb->prefix . 'cnm_report_schedules';
        $this->wpdb->insert($t, [
            'report_type'           => $reportType,
            'title'                 => $title,
            'cadence'               => $cadence,
            'recipient_emails_json' => wp_json_encode($emails),
            'filters_json'          => wp_json_encode($data['filters'] ?? []),
            'next_run_at'           => $nextRun,
            'is_active'             => $isActive,
            'created_by'            => $actorId,
            'created_at'            => $now,
            'updated_at'            => $now,
        ]);

        $id = (int) $this->wpdb->insert_id;
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d LIMIT 1", $id), ARRAY_A) ?: [];
    }

    public function deleteSchedule(int $id): bool
    {
        if ($id <= 0 || !$this->tableExists('cnm_report_schedules')) {
            return false;
        }
        $t = $this->wpdb->prefix . 'cnm_report_schedules';
        return $this->wpdb->delete($t, ['id' => $id]) !== false;
    }

    public function runSchedule(int $id): array
    {
        $t = $this->wpdb->prefix . 'cnm_report_schedules';
        $sched = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d LIMIT 1", $id), ARRAY_A);
        if (!$sched) {
            throw new InvalidArgumentException("Report schedule #{$id} not found.");
        }

        $type = (string) $sched['report_type'];
        if (in_array($type, self::EXPORT_TYPES, true)) {
            $export = $this->exportDataset($type, [], 50, 0);
            $summary = ['type' => $type, 'row_count' => $export['count'], 'generated_at' => current_time('mysql'), 'adapter_mode' => 'staged'];
        } else {
            $analytics = $this->getCohortAnalytics();
            $summary = ['type' => $type, 'analytics' => $analytics, 'generated_at' => current_time('mysql'), 'adapter_mode' => 'staged'];
        }

        $now = current_time('mysql');
        $this->wpdb->update($t, [
            'last_run_at'       => $now,
            'last_summary_json' => wp_json_encode($summary),
            'updated_at'        => $now,
        ], ['id' => $id]);

        return ['success' => true, 'schedule_id' => $id, 'summary' => $summary];
    }

    protected function tableExists(string $baseName): bool
    {
        $t = $this->wpdb->prefix . $baseName;
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
    }
}
