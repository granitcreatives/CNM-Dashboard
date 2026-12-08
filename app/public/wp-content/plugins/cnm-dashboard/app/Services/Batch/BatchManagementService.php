<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Batch;

use InvalidArgumentException;
use wpdb;

/**
 * Cohort / Batch Management, Faculty Allocation & Timetable Slots Service (A04).
 */
class BatchManagementService
{
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public function isSchemaReady(): bool
    {
        $t = $this->wpdb->prefix . 'cnm_batches';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
    }

    public function listBatches(array $filters = []): array
    {
        if (!$this->isSchemaReady()) {
            return [];
        }
        $tBatches = $this->wpdb->prefix . 'cnm_batches';
        $tEnroll = $this->wpdb->prefix . 'cnm_batch_enrollments';
        $tSlots = $this->wpdb->prefix . 'cnm_batch_timetable_slots';

        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = 'b.status = %s';
            $params[] = sanitize_key((string) $filters['status']);
        }
        if (!empty($filters['program_slug']) && $filters['program_slug'] !== 'all') {
            $where[] = 'b.program_slug = %s';
            $params[] = sanitize_key((string) $filters['program_slug']);
        }
        $whereSql = implode(' AND ', $where);

        $sql = "SELECT b.*,
                    (SELECT COUNT(*) FROM `{$tEnroll}` e WHERE e.batch_id = b.id AND e.status = 'active') AS enrolled_count,
                    (SELECT COUNT(*) FROM `{$tSlots}` s WHERE s.batch_id = b.id AND s.is_active = 1) AS slot_count
                FROM `{$tBatches}` b
                WHERE {$whereSql}
                ORDER BY b.id DESC
                LIMIT 100";

        $rows = empty($params)
            ? $this->wpdb->get_results($sql, ARRAY_A)
            : $this->wpdb->get_results($this->wpdb->prepare($sql, ...$params), ARRAY_A);
        $rows = $rows ?: [];

        foreach ($rows as &$r) {
            $fid = (int) ($r['lead_faculty_id'] ?? 0);
            $r['lead_faculty_name'] = $fid > 0 ? ((get_userdata($fid)->display_name ?? null) ?: ('Faculty #' . $fid)) : 'Unassigned';
        }
        unset($r);

        return $rows;
    }

    public function saveBatch(array $data, int $actorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $batchCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '_', trim((string) ($data['batch_code'] ?? ''))));
        $title = sanitize_text_field(trim((string) ($data['title'] ?? '')));
        if ($batchCode === '' || $title === '') {
            throw new InvalidArgumentException('batch_code and title are required.');
        }

        $programSlug = sanitize_key((string) ($data['program_slug'] ?? 'all')) ?: 'all';
        $targetExam = strtoupper(sanitize_text_field((string) ($data['target_exam'] ?? 'JEE_MAIN')));
        $capacity = max(1, (int) ($data['capacity'] ?? 100));
        $leadFacultyId = !empty($data['lead_faculty_id']) ? (int) $data['lead_faculty_id'] : null;
        $rawStatus = strtolower((string) ($data['status'] ?? 'active'));
        $status = in_array($rawStatus, ['active', 'upcoming', 'archived'], true) ? $rawStatus : 'active';
        $startDate = !empty($data['start_date']) ? sanitize_text_field((string) $data['start_date']) : null;
        $endDate = !empty($data['end_date']) ? sanitize_text_field((string) $data['end_date']) : null;

        $tBatches = $this->wpdb->prefix . 'cnm_batches';
        $now = current_time('mysql');

        if ($id <= 0) {
            $id = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT id FROM `{$tBatches}` WHERE batch_code = %s LIMIT 1", $batchCode));
        }

        $row = [
            'batch_code'      => $batchCode,
            'title'           => $title,
            'program_slug'    => $programSlug,
            'target_exam'     => $targetExam,
            'start_date'      => $startDate,
            'end_date'        => $endDate,
            'capacity'        => $capacity,
            'lead_faculty_id' => $leadFacultyId,
            'status'          => $status,
            'updated_at'      => $now,
        ];

        if ($id > 0) {
            $this->wpdb->update($tBatches, $row, ['id' => $id]);
        } else {
            $row['created_by'] = $actorId;
            $row['created_at'] = $now;
            $this->wpdb->insert($tBatches, $row);
            $id = (int) $this->wpdb->insert_id;
        }

        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tBatches}` WHERE id = %d LIMIT 1", $id), ARRAY_A) ?: [];
    }

    public function enrollStudent(int $batchId, int $studentId, int $actorId): array
    {
        if ($batchId <= 0 || $studentId <= 0 || !get_userdata($studentId)) {
            throw new InvalidArgumentException('Valid batch_id and student_id are required.');
        }

        $tBatches = $this->wpdb->prefix . 'cnm_batches';
        $batch = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tBatches}` WHERE id = %d LIMIT 1", $batchId), ARRAY_A);
        if (!$batch) {
            throw new InvalidArgumentException("Batch #{$batchId} not found.");
        }

        $tEnroll = $this->wpdb->prefix . 'cnm_batch_enrollments';
        $now = current_time('mysql');
        $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM `{$tEnroll}` WHERE batch_id = %d AND student_id = %d LIMIT 1",
            $batchId,
            $studentId
        ));

        if ($existingId > 0) {
            $this->wpdb->update($tEnroll, [
                'status'      => 'active',
                'assigned_by' => $actorId,
                'updated_at'  => $now,
            ], ['id' => $existingId]);
        } else {
            $activeCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$tEnroll}` WHERE batch_id = %d AND status = 'active'",
                $batchId
            ));
            if ($activeCount >= (int) ($batch['capacity'] ?? 100)) {
                throw new InvalidArgumentException('Batch capacity reached.');
            }
            $this->wpdb->insert($tEnroll, [
                'batch_id'    => $batchId,
                'student_id'  => $studentId,
                'assigned_by' => $actorId,
                'status'      => 'active',
                'enrolled_at' => $now,
                'updated_at'  => $now,
            ]);
        }

        return ['success' => true, 'batch_id' => $batchId, 'student_id' => $studentId];
    }

    public function listEnrollments(int $batchId): array
    {
        if ($batchId <= 0 || !$this->isSchemaReady()) {
            return [];
        }
        $tEnroll = $this->wpdb->prefix . 'cnm_batch_enrollments';
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT e.*, u.display_name, u.user_email
             FROM `{$tEnroll}` e
             LEFT JOIN {$this->wpdb->users} u ON u.ID = e.student_id
             WHERE e.batch_id = %d AND e.status = 'active'
             ORDER BY e.id DESC LIMIT 200",
            $batchId
        ), ARRAY_A) ?: [];
    }

    public function listTimetableSlots(int $batchId): array
    {
        if ($batchId <= 0 || !$this->isSchemaReady()) {
            return [];
        }
        $tSlots = $this->wpdb->prefix . 'cnm_batch_timetable_slots';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM `{$tSlots}` WHERE batch_id = %d AND is_active = 1 ORDER BY day_of_week ASC, start_time ASC",
            $batchId
        ), ARRAY_A) ?: [];

        foreach ($rows as &$r) {
            $fid = (int) ($r['faculty_id'] ?? 0);
            $r['faculty_name'] = $fid > 0 ? ((get_userdata($fid)->display_name ?? null) ?: ('Faculty #' . $fid)) : 'TBA';
        }
        unset($r);
        return $rows;
    }

    public function saveTimetableSlot(array $data): array
    {
        $batchId = (int) ($data['batch_id'] ?? 0);
        if ($batchId <= 0) {
            throw new InvalidArgumentException('batch_id is required.');
        }

        $dayOfWeek = max(1, min(7, (int) ($data['day_of_week'] ?? 1)));
        $startTime = sanitize_text_field(trim((string) ($data['start_time'] ?? '16:00')));
        $endTime = sanitize_text_field(trim((string) ($data['end_time'] ?? '17:30')));
        $subjectName = sanitize_text_field(trim((string) ($data['subject_name'] ?? 'General')));
        $topicTitle = sanitize_text_field(trim((string) ($data['topic_title'] ?? '')));
        $facultyId = !empty($data['faculty_id']) ? (int) $data['faculty_id'] : null;
        $roomOrLink = sanitize_text_field(trim((string) ($data['room_or_link'] ?? '')));
        $now = current_time('mysql');

        $tSlots = $this->wpdb->prefix . 'cnm_batch_timetable_slots';
        $this->wpdb->insert($tSlots, [
            'batch_id'     => $batchId,
            'day_of_week'  => $dayOfWeek,
            'start_time'   => $startTime,
            'end_time'     => $endTime,
            'subject_name' => $subjectName,
            'topic_title'  => $topicTitle,
            'faculty_id'   => $facultyId,
            'room_or_link' => $roomOrLink,
            'is_active'    => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        $id = (int) $this->wpdb->insert_id;
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tSlots}` WHERE id = %d LIMIT 1", $id), ARRAY_A) ?: [];
    }

    public function deleteTimetableSlot(int $slotId): bool
    {
        if ($slotId <= 0 || !$this->isSchemaReady()) {
            return false;
        }
        $tSlots = $this->wpdb->prefix . 'cnm_batch_timetable_slots';
        return $this->wpdb->delete($tSlots, ['id' => $slotId]) !== false;
    }

    public function getFacultyList(): array
    {
        $users = get_users(['role__in' => ['administrator', 'tutor', 'cnm_tutor', 'mentor', 'instructor', 'editor']]);
        $out = [];
        foreach ($users as $u) {
            $out[] = [
                'id'    => (int) $u->ID,
                'name'  => (string) ($u->display_name ?: $u->user_login),
                'email' => (string) ($u->user_email ?? ''),
            ];
        }
        return $out;
    }
}
