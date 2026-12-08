<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Parent;

use CNM\Dashboard\Database\StaffTaskRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Notification\LiveNotificationDispatcher;
use wpdb;

/**
 * Parent Actionability Service (P04):
 * - "Request Mentor Callback" creating a real urgent task in `wp_cnm_staff_tasks`
 * - PTM / Mentor Meeting Booking persistence in `wp_cnm_parent_ptm_bookings` + `wp_cnm_staff_tasks`
 * - Confirmation alerts via LiveNotificationDispatcher (staged adapters locally)
 */
class ParentActionService
{
    protected wpdb $wpdb;
    protected StaffTaskRepository $staffTaskRepo;
    protected LiveNotificationDispatcher $notifier;

    public function __construct(
        ?wpdb $wpdb = null,
        ?StaffTaskRepository $staffTaskRepo = null,
        ?LiveNotificationDispatcher $notifier = null
    ) {
        $this->wpdb          = $wpdb ?? $GLOBALS['wpdb'];
        $this->staffTaskRepo = $staffTaskRepo ?? new StaffTaskRepository($this->wpdb);
        $this->notifier      = $notifier ?? new LiveNotificationDispatcher([], $this->wpdb);
    }

    /**
     * Request an urgent mentor callback for a linked child.
     * Creates/updates an urgent task in `wp_cnm_staff_tasks` and logs booking history.
     *
     * @return array<string, mixed>
     */
    public function requestMentorCallback(int $parentId, int $studentId, array $input, bool $isAdmin = false): array
    {
        if ($parentId <= 0 || $studentId <= 0) {
            return ['status' => 400, 'success' => false, 'error' => 'invalid_request', 'message' => 'Valid parent and student ID required.'];
        }
        if (!$isAdmin && !AuthorizationService::checkParentMapping($parentId, $studentId)) {
            return ['status' => 403, 'success' => false, 'error' => 'forbidden', 'message' => 'Unauthorized: child is not linked to your account.'];
        }

        $reason = substr(sanitize_text_field((string) ($input['reason'] ?? $input['topic'] ?? 'Parent requested mentor callback')), 0, 190);
        if ($reason === '') {
            $reason = 'Parent requested mentor callback';
        }
        $preferredSlot = substr(sanitize_text_field((string) ($input['preferred_slot'] ?? 'Urgent (Today / Next 4h)')), 0, 64);
        $notes = substr(sanitize_textarea_field((string) ($input['notes'] ?? '')), 0, 1000);

        $mentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        $ownerId = $mentorId > 0 ? $mentorId : null;
        $urgentDue = gmdate('Y-m-d H:i:s', time() + (4 * 3600));

        $evidence = [
            'priority'       => 'urgent',
            'source'         => 'parent_portal',
            'parent_id'      => $parentId,
            'preferred_slot' => $preferredSlot,
            'reason'         => $reason,
            'requested_at'   => gmdate('Y-m-d H:i:s'),
        ];

        $taskId = $this->upsertUrgentStaffTask($studentId, 'parent_mentor_callback', $ownerId, $urgentDue, $evidence, $notes !== '' ? $notes : $reason);

        $tBookings = $this->wpdb->prefix . 'cnm_parent_ptm_bookings';
        $bookingId = 0;
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tBookings)) === $tBookings) {
            $now = current_time('mysql');
            $this->wpdb->insert($tBookings, [
                'parent_id'      => $parentId,
                'student_id'     => $studentId,
                'mentor_id'      => $ownerId,
                'booking_type'   => 'callback',
                'preferred_date' => current_time('Y-m-d'),
                'slot_label'     => $preferredSlot,
                'topic'          => $reason,
                'notes'          => $notes !== '' ? $notes : null,
                'staff_task_id'  => $taskId,
                'status'         => 'requested',
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $bookingId = (int) $this->wpdb->insert_id;
        }

        $this->dispatchBookingNotifications($parentId, $studentId, $ownerId, 'callback', $reason, $preferredSlot);

        return [
            'status'        => 201,
            'success'       => true,
            'booking_id'    => $bookingId,
            'staff_task_id' => $taskId,
            'task_type'     => 'parent_mentor_callback',
            'priority'      => 'urgent',
            'message'       => 'Urgent mentor callback request logged! Our mentoring desk will follow up shortly.',
        ];
    }

    /**
     * Book a PTM / Mentor Review Meeting slot.
     *
     * @return array<string, mixed>
     */
    public function bookPtmMeeting(int $parentId, int $studentId, array $input, bool $isAdmin = false): array
    {
        if ($parentId <= 0 || $studentId <= 0) {
            return ['status' => 400, 'success' => false, 'error' => 'invalid_request', 'message' => 'Valid parent and student ID required.'];
        }
        if (!$isAdmin && !AuthorizationService::checkParentMapping($parentId, $studentId)) {
            return ['status' => 403, 'success' => false, 'error' => 'forbidden', 'message' => 'Unauthorized: child is not linked to your account.'];
        }

        $preferredDate = trim(sanitize_text_field((string) ($input['preferred_date'] ?? '')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $preferredDate)) {
            return ['status' => 422, 'success' => false, 'error' => 'invalid_date', 'message' => 'Please select a valid meeting date (YYYY-MM-DD).'];
        }
        if ($preferredDate < gmdate('Y-m-d')) {
            return ['status' => 422, 'success' => false, 'error' => 'past_date', 'message' => 'Meeting date cannot be in the past.'];
        }

        $slotLabel = substr(sanitize_text_field((string) ($input['slot_label'] ?? '18:00 - 18:30 IST')), 0, 64);
        if ($slotLabel === '') {
            $slotLabel = '18:00 - 18:30 IST';
        }
        $topic = substr(sanitize_text_field((string) ($input['topic'] ?? 'Monthly Academic & Strategy Review')), 0, 190);
        if ($topic === '') {
            $topic = 'Monthly Academic & Strategy Review';
        }
        $notes = substr(sanitize_textarea_field((string) ($input['notes'] ?? '')), 0, 1000);

        $mentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        $ownerId  = $mentorId > 0 ? $mentorId : null;
        $dueDate  = $preferredDate . ' 18:00:00';

        $evidence = [
            'priority'       => 'high',
            'source'         => 'parent_portal_ptm',
            'parent_id'      => $parentId,
            'preferred_date' => $preferredDate,
            'slot_label'     => $slotLabel,
            'topic'          => $topic,
        ];

        $taskId = $this->upsertUrgentStaffTask($studentId, 'parent_ptm_booking', $ownerId, $dueDate, $evidence, $topic);

        $tBookings = $this->wpdb->prefix . 'cnm_parent_ptm_bookings';
        $bookingId = 0;
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tBookings)) === $tBookings) {
            $now = current_time('mysql');
            $this->wpdb->insert($tBookings, [
                'parent_id'      => $parentId,
                'student_id'     => $studentId,
                'mentor_id'      => $ownerId,
                'booking_type'   => 'ptm',
                'preferred_date' => $preferredDate,
                'slot_label'     => $slotLabel,
                'topic'          => $topic,
                'notes'          => $notes !== '' ? $notes : null,
                'staff_task_id'  => $taskId,
                'status'         => 'requested',
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $bookingId = (int) $this->wpdb->insert_id;
        }

        $this->dispatchBookingNotifications($parentId, $studentId, $ownerId, 'ptm', $topic, $preferredDate . ' · ' . $slotLabel);

        return [
            'status'        => 201,
            'success'       => true,
            'booking_id'    => $bookingId,
            'staff_task_id' => $taskId,
            'preferred_date'=> $preferredDate,
            'slot_label'    => $slotLabel,
            'topic'         => $topic,
            'message'       => sprintf('PTM meeting requested for %s (%s). Confirmation logged in your notifications.', $preferredDate, $slotLabel),
        ];
    }

    /**
     * List recent PTM & callback bookings for a parent + linked student.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBookings(int $parentId, int $studentId, bool $isAdmin = false): array
    {
        if (!$isAdmin && !AuthorizationService::checkParentMapping($parentId, $studentId)) {
            return [];
        }
        $tBookings = $this->wpdb->prefix . 'cnm_parent_ptm_bookings';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tBookings)) !== $tBookings) {
            return [];
        }

        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, booking_type, preferred_date, slot_label, topic, status, staff_task_id, created_at
             FROM {$tBookings}
             WHERE parent_id = %d AND student_id = %d
             ORDER BY id DESC
             LIMIT 15",
            $parentId,
            $studentId
        ), ARRAY_A) ?: [];
    }

    /**
     * Create or refresh an urgent task in `wp_cnm_staff_tasks` respecting `(student_id, task_type)` uniqueness.
     */
    protected function upsertUrgentStaffTask(
        int $studentId,
        string $taskType,
        ?int $ownerId,
        string $dueDate,
        array $evidence,
        string $notes
    ): int {
        $existing = $this->staffTaskRepo->findByStudentAndType($studentId, $taskType);
        if (!$existing) {
            return $this->staffTaskRepo->createTask([
                'student_id'    => $studentId,
                'task_type'     => $taskType,
                'owner_id'      => $ownerId,
                'due_date'      => $dueDate,
                'status'        => 'pending',
                'evidence_json' => $evidence,
                'notes'         => $notes,
            ]);
        }

        $taskId = (int) $existing['id'];
        $tTasks = $this->staffTaskRepo->getTableName();
        $this->wpdb->update(
            $tTasks,
            [
                'owner_id'      => $ownerId,
                'due_date'      => $dueDate,
                'status'        => 'pending',
                'evidence_json' => wp_json_encode($evidence),
                'notes'         => $notes,
                'completed_by'  => null,
                'completed_at'  => null,
                'updated_at'    => current_time('mysql'),
            ],
            ['id' => $taskId]
        );
        return $taskId;
    }

    protected function dispatchBookingNotifications(
        int $parentId,
        int $studentId,
        ?int $mentorId,
        string $type,
        string $topic,
        string $slot
    ): void {
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? (string) $studentUser->display_name : ('Student #' . $studentId);
        $title = $type === 'callback' ? 'Mentor Callback Requested' : 'PTM Slot Requested';

        try {
            $this->notifier->dispatch($parentId, 'parent_' . $type . '_requested', [
                'title'      => $title,
                'message'    => sprintf('Your %s request for %s (%s: %s) is queued with the mentoring team.', strtoupper($type), $studentName, $slot, $topic),
                'type'       => 'parent_portal',
                'action_url' => home_url('/parent?child_id=' . $studentId),
            ], [LiveNotificationDispatcher::CHANNEL_IN_APP, LiveNotificationDispatcher::CHANNEL_EMAIL, LiveNotificationDispatcher::CHANNEL_WHATSAPP]);

            if ($mentorId !== null && $mentorId > 0) {
                $this->notifier->dispatchInApp($mentorId, 'parent_' . $type . '_assigned', [
                    'title'      => 'Urgent Parent ' . ($type === 'callback' ? 'Callback' : 'PTM') . ' Request',
                    'message'    => sprintf('Parent of %s requested %s (%s).', $studentName, $topic, $slot),
                    'type'       => 'mentoring',
                    'action_url' => home_url('/admin/mentoring'),
                ]);
            }
        } catch (\Throwable $e) {
            error_log('CNM Parent Booking Notify Warning: ' . $e->getMessage());
        }
    }
}
