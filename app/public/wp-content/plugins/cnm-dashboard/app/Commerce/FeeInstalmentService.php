<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use InvalidArgumentException;
use wpdb;

/**
 * Admin Fee Instalment Tracking Service (A06).
 */
class FeeInstalmentService
{
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public function isTableInstalled(): bool
    {
        $t = $this->wpdb->prefix . 'cnm_fee_instalments';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
    }

    public function listInstalments(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        if (!$this->isTableInstalled()) {
            return ['instalments' => [], 'total' => 0, 'summary' => $this->emptySummary()];
        }

        $t = $this->wpdb->prefix . 'cnm_fee_instalments';
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['student_id'])) {
            $where[] = 'student_id = %d';
            $params[] = (int) $filters['student_id'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'paid', 'overdue', 'waived'], true)) {
            if ($filters['status'] === 'overdue') {
                $where[] = "(status = 'overdue' OR (status = 'pending' AND due_date < CURDATE()))";
            } else {
                $where[] = 'status = %s';
                $params[] = $filters['status'];
            }
        }
        $whereSql = implode(' AND ', $where);

        $total = empty($params)
            ? (int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$t}` WHERE {$whereSql}")
            : (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM `{$t}` WHERE {$whereSql}", ...$params));

        $qParams = array_merge($params, [max(1, min(200, $limit)), max(0, $offset)]);
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM `{$t}` WHERE {$whereSql} ORDER BY due_date ASC, id ASC LIMIT %d OFFSET %d",
            ...$qParams
        ), ARRAY_A) ?: [];

        // Enrich student names in a single batch query
        $sIds = array_values(array_unique(array_filter(array_map('intval', array_column($rows, 'student_id')))));
        $names = [];
        if (!empty($sIds)) {
            $inSql = implode(',', $sIds);
            $uRows = $this->wpdb->get_results("SELECT ID, display_name, user_email FROM {$this->wpdb->users} WHERE ID IN ({$inSql})", ARRAY_A) ?: [];
            foreach ($uRows as $u) {
                $names[(int) $u['ID']] = $u;
            }
        }
        $today = current_time('Y-m-d');
        foreach ($rows as &$r) {
            $sid = (int) ($r['student_id'] ?? 0);
            $r['student_name'] = (string) ($names[$sid]['display_name'] ?? ('Student #' . $sid));
            $r['student_email'] = (string) ($names[$sid]['user_email'] ?? '');
            $r['is_overdue'] = (($r['status'] ?? '') === 'overdue')
                || (($r['status'] ?? '') === 'pending' && (string) ($r['due_date'] ?? '') < $today);
        }
        unset($r);

        return [
            'instalments' => $rows,
            'total'       => $total,
            'summary'     => $this->getSummaryStats(),
        ];
    }

    public function createInstalmentSchedule(array $data, int $actorId): array
    {
        $studentId = (int) ($data['student_id'] ?? 0);
        if ($studentId <= 0 || !get_userdata($studentId)) {
            throw new InvalidArgumentException('Valid student_id is required.');
        }

        $planTitle = sanitize_text_field(trim((string) ($data['plan_title'] ?? 'Fee Instalment Plan')));
        $orderId = !empty($data['order_id']) ? (int) $data['order_id'] : null;
        $totalInstalments = max(1, min(24, (int) ($data['total_instalments'] ?? 1)));
        $amountPaise = max(100, (int) ($data['amount_paise'] ?? 0));
        $firstDueDate = sanitize_text_field((string) ($data['first_due_date'] ?? current_time('Y-m-d')));
        if (strtotime($firstDueDate) === false) {
            throw new InvalidArgumentException('Valid first_due_date (YYYY-MM-DD) is required.');
        }

        $t = $this->wpdb->prefix . 'cnm_fee_instalments';
        $now = current_time('mysql');
        $created = [];

        for ($i = 1; $i <= $totalInstalments; $i++) {
            $dueDate = gmdate('Y-m-d', strtotime('+' . ($i - 1) . ' month', strtotime($firstDueDate)));
            $this->wpdb->insert($t, [
                'student_id'        => $studentId,
                'order_id'          => $orderId,
                'plan_title'        => $planTitle,
                'instalment_no'     => $i,
                'total_instalments' => $totalInstalments,
                'amount_paise'      => $amountPaise,
                'due_date'          => $dueDate,
                'status'            => 'pending',
                'notes'             => sanitize_textarea_field((string) ($data['notes'] ?? '')),
                'recorded_by'       => $actorId,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $id = (int) $this->wpdb->insert_id;
            $created[] = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d LIMIT 1", $id), ARRAY_A);
        }

        return $created;
    }

    public function markInstalmentPaid(int $id, string $paymentRef, int $actorId): ?array
    {
        if ($id <= 0 || !$this->isTableInstalled()) {
            return null;
        }
        $t = $this->wpdb->prefix . 'cnm_fee_instalments';
        $now = current_time('mysql');
        $this->wpdb->update($t, [
            'status'            => 'paid',
            'paid_at'           => $now,
            'payment_reference' => sanitize_text_field(trim($paymentRef)) ?: ('INST-' . $id . '-' . time()),
            'recorded_by'       => $actorId,
            'updated_at'        => $now,
        ], ['id' => $id]);

        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d LIMIT 1", $id), ARRAY_A) ?: null;
    }

    public function getSummaryStats(): array
    {
        if (!$this->isTableInstalled()) {
            return $this->emptySummary();
        }
        $t = $this->wpdb->prefix . 'cnm_fee_instalments';
        $row = $this->wpdb->get_row(
            "SELECT
                COUNT(*) AS total_count,
                COUNT(CASE WHEN status = 'paid' THEN 1 END) AS paid_count,
                COUNT(CASE WHEN status = 'pending' AND due_date >= CURDATE() THEN 1 END) AS upcoming_count,
                COUNT(CASE WHEN status = 'overdue' OR (status = 'pending' AND due_date < CURDATE()) THEN 1 END) AS overdue_count,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_paise ELSE 0 END), 0) AS collected_paise,
                COALESCE(SUM(CASE WHEN status IN ('pending','overdue') THEN amount_paise ELSE 0 END), 0) AS receivable_paise
             FROM `{$t}`",
            ARRAY_A
        ) ?: [];

        return [
            'total_count'      => (int) ($row['total_count'] ?? 0),
            'paid_count'       => (int) ($row['paid_count'] ?? 0),
            'upcoming_count'   => (int) ($row['upcoming_count'] ?? 0),
            'overdue_count'    => (int) ($row['overdue_count'] ?? 0),
            'collected_paise'  => (int) ($row['collected_paise'] ?? 0),
            'receivable_paise' => (int) ($row['receivable_paise'] ?? 0),
        ];
    }

    protected function emptySummary(): array
    {
        return [
            'total_count'      => 0,
            'paid_count'       => 0,
            'upcoming_count'   => 0,
            'overdue_count'    => 0,
            'collected_paise'  => 0,
            'receivable_paise' => 0,
        ];
    }
}
