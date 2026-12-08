<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Doubt;

use wpdb;

/**
 * Doubt SLA, Priority, Subject Auto-Routing, Ageing Buckets & Escalation Service (A05).
 */
class DoubtSlaService
{
    public const PRIORITY_SLA_HOURS = [
        'urgent' => 4,
        'high'   => 8,
        'normal' => 24,
        'low'    => 48,
    ];

    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public function isSchemaReady(): bool
    {
        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $col = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM `{$tDoubts}` LIKE %s", 'sla_due_at'));
        return $col === 'sla_due_at';
    }

    /**
     * Resolve SLA target hours based on priority and optional subject routing rule.
     */
    public function resolveSlaHours(string $priority, string $subjectName = ''): int
    {
        $normPriority = strtolower(trim($priority));
        $baseHours = self::PRIORITY_SLA_HOURS[$normPriority] ?? 24;

        if ($subjectName !== '' && $this->hasRoutingTable()) {
            $tRules = $this->wpdb->prefix . 'cnm_doubt_routing_rules';
            $ruleHours = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT sla_target_hours FROM `{$tRules}` WHERE subject_name = %s AND is_active = 1 LIMIT 1",
                $subjectName
            ));
            if ($ruleHours > 0 && $normPriority === 'normal') {
                return $ruleHours;
            }
        }

        return $baseHours;
    }

    /**
     * Apply SLA target, priority, and subject-based auto-routing immediately after doubt creation.
     */
    public function onDoubtSubmitted(int $doubtId, string $subjectName, string $priority = 'normal'): array
    {
        if ($doubtId <= 0 || !$this->isSchemaReady()) {
            return ['applied' => false];
        }

        $cleanPriority = array_key_exists(strtolower($priority), self::PRIORITY_SLA_HOURS)
            ? strtolower($priority)
            : 'normal';
        $slaHours = $this->resolveSlaHours($cleanPriority, $subjectName);
        $now = current_time('mysql');
        $dueAt = gmdate('Y-m-d H:i:s', strtotime($now) + ($slaHours * 3600));

        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $updateData = [
            'priority'         => $cleanPriority,
            'sla_target_hours' => $slaHours,
            'sla_due_at'       => $dueAt,
            'sla_breached'     => 0,
            'escalation_level' => 0,
            'updated_at'       => $now,
        ];

        $routedTutorId = $this->findAutoRouteTutor($subjectName);
        if ($routedTutorId > 0) {
            $updateData['assigned_tutor_id'] = $routedTutorId;
            $updateData['assigned_by'] = 0; // system auto-route
            $updateData['assigned_at'] = $now;
        }

        $this->wpdb->update($tDoubts, $updateData, ['id' => $doubtId]);

        if ($routedTutorId > 0) {
            $this->recordAudit($doubtId, null, $routedTutorId, 0, 'auto_route', 'Subject auto-route: ' . $subjectName);
        }

        return [
            'applied'          => true,
            'priority'         => $cleanPriority,
            'sla_target_hours' => $slaHours,
            'sla_due_at'       => $dueAt,
            'assigned_tutor_id'=> $routedTutorId > 0 ? $routedTutorId : null,
        ];
    }

    /**
     * Record first_response_at when staff replies to a doubt for the first time.
     */
    public function recordFirstResponseIfUnset(int $doubtId): void
    {
        if ($doubtId <= 0 || !$this->isSchemaReady()) {
            return;
        }
        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $now = current_time('mysql');
        $this->wpdb->query($this->wpdb->prepare(
            "UPDATE `{$tDoubts}` SET first_response_at = %s WHERE id = %d AND first_response_at IS NULL",
            $now,
            $doubtId
        ));
    }

    /**
     * Assign tutor with immutable assignment audit trail (`assigned_by` + audit table).
     */
    public function assignWithAudit(
        int $doubtId,
        int $newTutorId,
        int $assignedBy,
        string $actionType = 'manual_assign',
        string $reason = ''
    ): bool {
        if ($doubtId <= 0) {
            return false;
        }

        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $prevTutor = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT assigned_tutor_id FROM `{$tDoubts}` WHERE id = %d LIMIT 1",
            $doubtId
        ));
        $prevTutorId = $prevTutor !== null ? (int) $prevTutor : null;

        $now = current_time('mysql');
        $fields = [
            'assigned_tutor_id' => $newTutorId > 0 ? $newTutorId : null,
            'updated_at'        => $now,
        ];
        if ($this->isSchemaReady()) {
            $fields['assigned_by'] = $assignedBy;
            $fields['assigned_at'] = $now;
        }

        $updated = $this->wpdb->update($tDoubts, $fields, ['id' => $doubtId]);
        if ($updated === false) {
            return false;
        }

        $this->recordAudit(
            $doubtId,
            $prevTutorId,
            $newTutorId > 0 ? $newTutorId : null,
            $assignedBy,
            sanitize_key($actionType) ?: 'manual_assign',
            sanitize_text_field($reason ?: 'Staff assignment')
        );

        return true;
    }

    /**
     * Update priority and recalculate SLA deadline cleanly.
     */
    public function updatePriority(int $doubtId, string $priority, int $actorId): ?array
    {
        if ($doubtId <= 0 || !$this->isSchemaReady()) {
            return null;
        }
        $norm = strtolower(trim($priority));
        if (!array_key_exists($norm, self::PRIORITY_SLA_HOURS)) {
            return null;
        }

        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, created_at, subject_name FROM `{$tDoubts}` WHERE id = %d LIMIT 1",
            $doubtId
        ), ARRAY_A);
        if (!$row) {
            return null;
        }

        $hours = $this->resolveSlaHours($norm, (string) ($row['subject_name'] ?? ''));
        $baseTs = strtotime((string) $row['created_at']) ?: time();
        $dueAt = gmdate('Y-m-d H:i:s', $baseTs + ($hours * 3600));
        $now = current_time('mysql');
        $breached = ($dueAt < $now) ? 1 : 0;

        $this->wpdb->update($tDoubts, [
            'priority'         => $norm,
            'sla_target_hours' => $hours,
            'sla_due_at'       => $dueAt,
            'sla_breached'     => $breached,
            'updated_at'       => $now,
        ], ['id' => $doubtId]);

        $this->recordAudit($doubtId, null, null, $actorId, 'priority_change', 'Priority set to ' . $norm);

        return [
            'doubt_id'         => $doubtId,
            'priority'         => $norm,
            'sla_target_hours' => $hours,
            'sla_due_at'       => $dueAt,
            'sla_breached'     => (bool) $breached,
        ];
    }

    /**
     * Escalate a specific doubt (marks SLA breached, bumps escalation level & priority, routes to escalation tutor if configured).
     */
    public function escalateDoubt(int $doubtId, int $actorId = 0, string $reason = 'SLA breach escalation'): ?array
    {
        if ($doubtId <= 0 || !$this->isSchemaReady()) {
            return null;
        }

        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM `{$tDoubts}` WHERE id = %d LIMIT 1",
            $doubtId
        ), ARRAY_A);
        if (!$row) {
            return null;
        }

        $now = current_time('mysql');
        $curLevel = (int) ($row['escalation_level'] ?? 0);
        $newLevel = $curLevel + 1;
        $curPriority = strtolower((string) ($row['priority'] ?? 'normal'));
        $newPriority = match ($curPriority) {
            'low'    => 'normal',
            'normal' => 'high',
            default  => 'urgent',
        };

        $fields = [
            'sla_breached'     => 1,
            'escalated_at'     => $now,
            'escalation_level' => $newLevel,
            'priority'         => $newPriority,
            'updated_at'       => $now,
        ];

        $escTutorId = $this->findEscalationTutor((string) ($row['subject_name'] ?? ''));
        $prevTutorId = !empty($row['assigned_tutor_id']) ? (int) $row['assigned_tutor_id'] : null;
        if ($escTutorId > 0 && $escTutorId !== $prevTutorId) {
            $fields['assigned_tutor_id'] = $escTutorId;
            $fields['assigned_by'] = $actorId;
            $fields['assigned_at'] = $now;
        }

        $this->wpdb->update($tDoubts, $fields, ['id' => $doubtId]);
        $this->recordAudit(
            $doubtId,
            $prevTutorId,
            $escTutorId > 0 ? $escTutorId : $prevTutorId,
            $actorId,
            'escalate',
            sanitize_text_field($reason)
        );

        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tDoubts}` WHERE id = %d LIMIT 1", $doubtId), ARRAY_A);
    }

    /**
     * Auto-escalation sweep: marks overdue open/reopened doubts as SLA breached and escalates once per overdue cycle.
     */
    public function runAutoEscalation(int $actorId = 0): array
    {
        if (!$this->isSchemaReady()) {
            return ['scanned' => 0, 'escalated_count' => 0, 'escalated_ids' => []];
        }

        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $now = current_time('mysql');
        $overdueRows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id FROM `{$tDoubts}`
             WHERE status IN ('open', 'reopened')
               AND (
                   (sla_due_at IS NOT NULL AND sla_due_at < %s)
                   OR (sla_due_at IS NULL AND created_at < DATE_SUB(%s, INTERVAL 24 HOUR))
               )
               AND (sla_breached = 0 OR escalation_level = 0)
             ORDER BY created_at ASC
             LIMIT 200",
            $now,
            $now
        ), ARRAY_A) ?: [];

        $escalatedIds = [];
        foreach ($overdueRows as $r) {
            $did = (int) ($r['id'] ?? 0);
            if ($did > 0 && $this->escalateDoubt($did, $actorId, 'Automated SLA overdue escalation')) {
                $escalatedIds[] = $did;
            }
        }

        return [
            'scanned'         => count($overdueRows),
            'escalated_count' => count($escalatedIds),
            'escalated_ids'   => $escalatedIds,
            'ran_at'          => $now,
        ];
    }

    /**
     * Compute live inbox summary stats including total count, status breakdown, SLA breaches & ageing buckets (<4h, <24h, >24h overdue).
     */
    public function getInboxSummaryStats(array $filters = []): array
    {
        $tDoubts = $this->wpdb->prefix . 'cnm_doubts';
        $now = current_time('mysql');
        $hasSla = $this->isSchemaReady();

        $slaCols = $hasSla
            ? ", COUNT(CASE WHEN sla_breached = 1 AND status IN ('open','reopened') THEN 1 END) AS sla_breached_count,
                 COUNT(CASE WHEN escalation_level > 0 AND status IN ('open','reopened') THEN 1 END) AS escalated_count"
            : ", 0 AS sla_breached_count, 0 AS escalated_count";

        $sql = $this->wpdb->prepare(
            "SELECT
                COUNT(*) AS total_count,
                COUNT(CASE WHEN status = 'open' THEN 1 END) AS open_count,
                COUNT(CASE WHEN status = 'answered' THEN 1 END) AS answered_count,
                COUNT(CASE WHEN status = 'resolved' THEN 1 END) AS resolved_count,
                COUNT(CASE WHEN status = 'reopened' THEN 1 END) AS reopened_count,
                COUNT(CASE WHEN status IN ('open','reopened') AND TIMESTAMPDIFF(HOUR, created_at, %s) < 4 THEN 1 END) AS age_lt_4h,
                COUNT(CASE WHEN status IN ('open','reopened') AND TIMESTAMPDIFF(HOUR, created_at, %s) >= 4 AND TIMESTAMPDIFF(HOUR, created_at, %s) < 24 THEN 1 END) AS age_lt_24h,
                COUNT(CASE WHEN status IN ('open','reopened') AND TIMESTAMPDIFF(HOUR, created_at, %s) >= 24 THEN 1 END) AS age_overdue_24h
                {$slaCols}
             FROM `{$tDoubts}`",
            $now,
            $now,
            $now,
            $now
        );

        $row = $this->wpdb->get_row($sql, ARRAY_A) ?: [];

        return [
            'total'        => (int) ($row['total_count'] ?? 0),
            'open'         => (int) ($row['open_count'] ?? 0),
            'answered'     => (int) ($row['answered_count'] ?? 0),
            'resolved'     => (int) ($row['resolved_count'] ?? 0),
            'reopened'     => (int) ($row['reopened_count'] ?? 0),
            'sla_breached' => (int) ($row['sla_breached_count'] ?? 0),
            'escalated'    => (int) ($row['escalated_count'] ?? 0),
            'ageing'       => [
                'lt_4h'       => (int) ($row['age_lt_4h'] ?? 0),
                'lt_24h'      => (int) ($row['age_lt_24h'] ?? 0),
                'overdue_24h' => (int) ($row['age_overdue_24h'] ?? 0),
            ],
        ];
    }

    public function getAuditTrail(int $doubtId): array
    {
        if ($doubtId <= 0 || !$this->hasAuditTable()) {
            return [];
        }
        $tAudit = $this->wpdb->prefix . 'cnm_doubt_assignment_audit';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM `{$tAudit}` WHERE doubt_id = %d ORDER BY id DESC LIMIT 50",
            $doubtId
        ), ARRAY_A) ?: [];

        foreach ($rows as &$r) {
            $r['assigned_by_name'] = ((int) ($r['assigned_by'] ?? 0)) > 0
                ? ((get_userdata((int) $r['assigned_by'])->display_name ?? null) ?: ('Staff #' . (int) $r['assigned_by']))
                : 'System Auto-Router';
            $r['new_tutor_name'] = !empty($r['new_tutor_id'])
                ? ((get_userdata((int) $r['new_tutor_id'])->display_name ?? null) ?: ('Tutor #' . (int) $r['new_tutor_id']))
                : null;
        }
        unset($r);
        return $rows;
    }

    public function getRoutingRules(): array
    {
        if (!$this->hasRoutingTable()) {
            return [];
        }
        $tRules = $this->wpdb->prefix . 'cnm_doubt_routing_rules';
        return $this->wpdb->get_results("SELECT * FROM `{$tRules}` ORDER BY subject_name ASC", ARRAY_A) ?: [];
    }

    public function saveRoutingRule(string $subjectName, ?int $defaultTutorId, ?int $escalationTutorId, int $slaHours, int $actorId): array
    {
        $cleanSubject = sanitize_text_field(trim($subjectName));
        if ($cleanSubject === '' || !$this->hasRoutingTable()) {
            return ['success' => false];
        }
        $sla = max(1, min(168, $slaHours));
        $tRules = $this->wpdb->prefix . 'cnm_doubt_routing_rules';
        $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM `{$tRules}` WHERE subject_name = %s LIMIT 1",
            $cleanSubject
        ));
        $data = [
            'subject_name'        => $cleanSubject,
            'default_tutor_id'    => ($defaultTutorId && $defaultTutorId > 0) ? $defaultTutorId : null,
            'escalation_tutor_id' => ($escalationTutorId && $escalationTutorId > 0) ? $escalationTutorId : null,
            'sla_target_hours'    => $sla,
            'is_active'           => 1,
            'updated_by'          => $actorId,
            'updated_at'          => current_time('mysql'),
        ];
        if ($existingId > 0) {
            $this->wpdb->update($tRules, $data, ['id' => $existingId]);
        } else {
            $this->wpdb->insert($tRules, $data);
            $existingId = (int) $this->wpdb->insert_id;
        }

        return ['success' => true, 'id' => $existingId, 'rule' => $data];
    }

    protected function findAutoRouteTutor(string $subjectName): int
    {
        if ($subjectName === '' || !$this->hasRoutingTable()) {
            return 0;
        }
        $tRules = $this->wpdb->prefix . 'cnm_doubt_routing_rules';
        return (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(default_tutor_id, 0) FROM `{$tRules}` WHERE LOWER(subject_name) = LOWER(%s) AND is_active = 1 LIMIT 1",
            trim($subjectName)
        ));
    }

    protected function findEscalationTutor(string $subjectName): int
    {
        if ($subjectName === '' || !$this->hasRoutingTable()) {
            return 0;
        }
        $tRules = $this->wpdb->prefix . 'cnm_doubt_routing_rules';
        return (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(escalation_tutor_id, 0) FROM `{$tRules}` WHERE LOWER(subject_name) = LOWER(%s) AND is_active = 1 LIMIT 1",
            trim($subjectName)
        ));
    }

    protected function recordAudit(
        int $doubtId,
        ?int $prevTutorId,
        ?int $newTutorId,
        int $assignedBy,
        string $actionType,
        string $reason
    ): void {
        if (!$this->hasAuditTable()) {
            return;
        }
        $tAudit = $this->wpdb->prefix . 'cnm_doubt_assignment_audit';
        $this->wpdb->insert($tAudit, [
            'doubt_id'          => $doubtId,
            'previous_tutor_id' => $prevTutorId,
            'new_tutor_id'      => $newTutorId,
            'assigned_by'       => $assignedBy,
            'action_type'       => $actionType,
            'reason'            => mb_substr($reason, 0, 250),
            'created_at'        => current_time('mysql'),
        ]);
    }

    protected function hasRoutingTable(): bool
    {
        $t = $this->wpdb->prefix . 'cnm_doubt_routing_rules';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
    }

    protected function hasAuditTable(): bool
    {
        $t = $this->wpdb->prefix . 'cnm_doubt_assignment_audit';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
    }
}
