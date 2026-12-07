<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Rewire;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rewire\RewireContractsRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service for REWIRE Slice 7: Circle of Control worksheet, pauseable reset protocol,
 * study-pattern bug tracker, and explicit opt-in immutable mentor snapshots.
 *
 * Privacy model:
 * - All private data is student-only (parents 403, mentors 403 on private routes).
 * - Mentors only ever see immutable snapshots the student chose to share with them,
 *   while that mentor is still the student's assigned mentor (`cnm_assigned_mentor_id`).
 * - Deep reflections (inner script, self-definition, critic log) can never be shared.
 */
class RewireContractsService extends RewireWorkspaceService
{
    public const BUCKETS      = ['control', 'influence', 'outside'];
    public const BUG_STATUSES = ['open', 'watching', 'resolved'];
    public const RESET_STATES = ['in_progress', 'paused', 'completed'];

    protected RewireContractsRepository $contracts;

    public function __construct(
        ?RewireContractsRepository $repository = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?AuthorizationService $authService = null
    ) {
        $this->contracts = $repository ?? new RewireContractsRepository();
        parent::__construct($this->contracts, $entitlementRepo, $authService);
    }

    /** Pauseable study-break routine. Calm, optional, non-judgmental. */
    public function getResetProtocol(): array
    {
        return [
            'title'   => 'Reset & Refocus Routine',
            'lead'    => 'A short study-break routine you can pause, skip, or stop whenever you like — optional 1-minute breathing pacer, no grades, no score, and no pressure.',
            'steps'   => [
                ['id' => 'r1', 'title' => 'Put the pen down', 'body' => 'Look away from the page. Let your shoulders drop.'],
                ['id' => 'r2', 'title' => 'Slow breaths', 'body' => 'Breathe in gently, then out a little slower. Do as many rounds as feels comfortable.'],
                ['id' => 'r3', 'title' => 'Water and stretch', 'body' => 'Have a few sips of water and loosen your neck and hands.'],
                ['id' => 'r4', 'title' => 'Name what you control', 'body' => 'Write one thing that is in your hands right now.'],
                ['id' => 'r5', 'title' => 'Pick one small step', 'body' => 'Choose the smallest next action and start with just that.'],
            ],
            'note'    => 'This is a simple study-break routine. Stop whenever you like. If you are feeling unwell, talk to a trusted adult.',
        ];
    }

    public function getContractsPayload(int $currentUserId, int $targetStudentId): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rewire_contracts');

        $state = $this->contracts->getWorkspaceState($targetStudentId);

        $payload = [
            'student_id'        => $targetStudentId,
            'revision'          => (int) ($state['revision'] ?? 1),
            'circle_of_control' => $state['circle_of_control'] ?? null,
            'study_bugs'        => $state['study_bugs'] ?? [],
            'reset_events'      => $state['reset_events'] ?? [],
            'mentor_shares'     => $this->contracts->listSnapshotsForStudent($targetStudentId),
            'assigned_mentor'   => $this->describeAssignedMentor($targetStudentId),
            'reset_protocol'    => $this->getResetProtocol(),
            'shareable_sections' => RewireContractsRepository::SHAREABLE_SECTIONS,
            'privacy_notice'    => 'Strictly private to you. Nothing is shared with a mentor unless you choose to share it.',
        ];

        return $this->redactContractsPayload($payload, $currentUserId, $targetStudentId);
    }

    /** Defense in depth: strip every private key for anyone who is not the owner (or admin). */
    public function redactContractsPayload(array $payload, int $currentUserId, int $targetStudentId): array
    {
        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        if ($isAdmin || $currentUserId === $targetStudentId) {
            return $payload;
        }
        unset(
            $payload['circle_of_control'],
            $payload['study_bugs'],
            $payload['reset_events'],
            $payload['mentor_shares'],
            $payload['assigned_mentor'],
            $payload['action_ledger'],
            $payload['action_receipt'],
            $payload['action_receipts'],
            $payload['receipt'],
            $payload['reconciliation']
        );
        $payload['privacy_status'] = 'redacted_private_student_content';
        return $payload;
    }

    public function describeAssignedMentor(int $studentId): ?array
    {
        $mentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        if ($mentorId <= 0 || !$this->isMentorUser($mentorId)) {
            return null;
        }
        $user = get_userdata($mentorId);
        return $user ? ['mentor_id' => $mentorId, 'display_name' => (string) $user->display_name] : null;
    }

    protected function isMentorUser(int $userId): bool
    {
        $user = get_userdata($userId);
        if (!$user) {
            return false;
        }
        $roles = (array) $user->roles;
        return (bool) array_intersect($roles, ['mentor', 'tutor', 'cnm_mentor']);
    }

    // -------------------------------------------------------------------------
    // Student mutations
    // -------------------------------------------------------------------------

    public function saveCircleOfControl(int $currentUserId, int $targetStudentId, array $data, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_contracts');

        $worries = [];
        foreach ((array) ($data['worries'] ?? []) as $w) {
            if (!is_array($w)) {
                continue;
            }
            $text = sanitize_text_field((string) ($w['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $bucket = (string) ($w['bucket'] ?? 'control');
            $worries[] = [
                'text'      => mb_substr($text, 0, 300),
                'bucket'    => in_array($bucket, self::BUCKETS, true) ? $bucket : 'control',
                'next_step' => mb_substr(sanitize_text_field((string) ($w['next_step'] ?? '')), 0, 300),
            ];
        }

        $clean = [
            'worries'    => $worries,
            'reflection' => mb_substr(sanitize_textarea_field((string) ($data['reflection'] ?? '')), 0, 2000),
        ];

        return $this->contracts->saveCircleOfControl($targetStudentId, $clean, $this->mutationOptions($data, $options));
    }

    public function addStudyBug(int $currentUserId, int $targetStudentId, array $data, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_contracts');

        $pattern = trim(sanitize_text_field((string) ($data['pattern'] ?? '')));
        if ($pattern === '') {
            throw new InvalidArgumentException('Describe the study pattern you noticed.', 400);
        }

        $clean = [
            'pattern'    => mb_substr($pattern, 0, 300),
            'trigger'    => mb_substr(sanitize_text_field((string) ($data['trigger'] ?? '')), 0, 300),
            'workaround' => mb_substr(sanitize_textarea_field((string) ($data['workaround'] ?? '')), 0, 1000),
        ];

        return $this->contracts->addStudyBug($targetStudentId, $clean, $this->mutationOptions($data, $options));
    }

    public function updateStudyBugStatus(int $currentUserId, int $targetStudentId, string $bugId, string $status, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_contracts');

        $bugId = sanitize_text_field($bugId);
        if ($bugId === '') {
            throw new InvalidArgumentException('bug_id is required.', 400);
        }
        $status = in_array($status, self::BUG_STATUSES, true) ? $status : 'open';

        return $this->contracts->updateStudyBugStatus($targetStudentId, $bugId, $status, $options);
    }

    public function saveResetSession(int $currentUserId, int $targetStudentId, array $data, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_reset');

        $validStepIds = array_column($this->getResetProtocol()['steps'], 'id');
        $completed    = [];
        foreach ((array) ($data['completed_steps'] ?? []) as $sid) {
            $sid = sanitize_text_field((string) $sid);
            if (in_array($sid, $validStepIds, true) && !in_array($sid, $completed, true)) {
                $completed[] = $sid;
            }
        }
        $current = sanitize_text_field((string) ($data['current_step'] ?? ''));
        $status  = (string) ($data['status'] ?? 'in_progress');

        $clean = [
            'status'          => in_array($status, self::RESET_STATES, true) ? $status : 'in_progress',
            'current_step'    => in_array($current, $validStepIds, true) ? $current : ($validStepIds[0] ?? ''),
            'completed_steps' => $completed,
            'note'            => mb_substr(sanitize_textarea_field((string) ($data['note'] ?? '')), 0, 500),
        ];
        $sessionId = sanitize_text_field((string) ($data['session_id'] ?? ''));
        if ($sessionId !== '') {
            $clean['session_id'] = $sessionId;
        }

        return $this->contracts->saveResetSession($targetStudentId, $clean, $this->mutationOptions($data, $options));
    }

    // -------------------------------------------------------------------------
    // Mentor sharing
    // -------------------------------------------------------------------------

    public function shareWithMentor(int $currentUserId, int $targetStudentId, array $data, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_contracts');

        $assigned = $this->describeAssignedMentor($targetStudentId);
        if ($assigned === null) {
            throw new RuntimeException('No mentor is assigned to you yet, so there is nobody to share with.', 422);
        }
        $mentorId = (int) $assigned['mentor_id'];
        if (isset($data['mentor_id']) && (int) $data['mentor_id'] !== $mentorId) {
            throw new RuntimeException('You can only share with your assigned mentor.', 403);
        }

        $sections = [];
        foreach ((array) ($data['sections'] ?? []) as $s) {
            $s = sanitize_key((string) $s);
            if (!in_array($s, RewireContractsRepository::SHAREABLE_SECTIONS, true)) {
                throw new InvalidArgumentException("Section '{$s}' cannot be shared with a mentor.", 422);
            }
            if (!in_array($s, $sections, true)) {
                $sections[] = $s;
            }
        }
        if ($sections === []) {
            throw new InvalidArgumentException('Choose at least one section to share.', 422);
        }

        $note = mb_substr(sanitize_textarea_field((string) ($data['student_note'] ?? '')), 0, 1000);

        return $this->contracts->createMentorSnapshot($targetStudentId, $mentorId, $sections, $note, $this->mutationOptions($data, $options));
    }

    public function revokeMentorShare(int $currentUserId, int $targetStudentId, string $snapshotUid, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_contracts');
        $snapshotUid = sanitize_text_field($snapshotUid);
        if ($snapshotUid === '') {
            throw new InvalidArgumentException('snapshot_uid is required.', 400);
        }
        return $this->contracts->revokeMentorSnapshot($targetStudentId, $snapshotUid, $options);
    }

    /**
     * Mentor view: only immutable snapshots shared with this mentor, only while still assigned.
     * Non-mentors fall through to the owner path (which 403s parents/other students).
     */
    public function listMentorShares(int $currentUserId, int $targetStudentId, int $studentFilter = 0, string $context = ''): array
    {
        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isMentor = $this->isMentorUser($currentUserId);
        $isNonSelf = ($currentUserId !== $targetStudentId);

        if ($isMentor || ($isAdmin && ($isNonSelf || $context === 'mentor'))) {
            $mentorId = $isMentor ? $currentUserId : (int) get_user_meta($targetStudentId, 'cnm_assigned_mentor_id', true);
            $effectiveFilter = $studentFilter > 0 ? $studentFilter : ($isNonSelf ? $targetStudentId : 0);
            return [
                'view'   => 'mentor',
                'shares' => $this->mentorSafeShares($mentorId, $effectiveFilter, $isAdmin),
            ];
        }

        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rewire_contracts');
        return [
            'view'   => 'student',
            'shares' => $this->redactContractsPayload(
                ['mentor_shares' => $this->contracts->listSnapshotsForStudent($targetStudentId)],
                $currentUserId,
                $targetStudentId
            )['mentor_shares'] ?? [],
        ];
    }

    protected function mentorSafeShares(int $mentorId, int $studentFilter, bool $isAdmin = false): array
    {
        $out = [];
        $rows = [];
        if ($mentorId > 0) {
            $rows = $this->contracts->listSnapshotRowsForMentor($mentorId, $studentFilter);
        } elseif ($isAdmin && $studentFilter > 0) {
            $rows = $this->contracts->listSnapshotsForStudent($studentFilter);
        }

        foreach ($rows as $row) {
            $studentId = (int) ($row['student_id'] ?? 0);
            if (($row['status'] ?? '') !== 'shared') {
                continue;
            }
            if (!$isAdmin) {
                // Authoritative assignment must still point at this mentor (reassignment revokes access).
                if ((int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true) !== $mentorId) {
                    continue;
                }
            }
            $student = get_userdata($studentId);
            $sections = (array) (is_string($row['included_sections_json'] ?? null) ? json_decode((string) $row['included_sections_json'], true) : ($row['sections'] ?? []));
            $snapshot = is_string($row['snapshot_json'] ?? null) ? json_decode((string) $row['snapshot_json'], true) : ($row['snapshot'] ?? []);

            $out[] = [
                'snapshot_uid'  => (string) ($row['snapshot_uid'] ?? ''),
                'student_id'    => $studentId,
                'student_name'  => $student ? (string) $student->display_name : '',
                'share_version' => (int) ($row['share_version'] ?? 1),
                'shared_at'     => (string) ($row['shared_at'] ?? ''),
                'sections'      => $sections,
                'snapshot'      => $snapshot,
            ];
        }
        return $out;
    }

    protected function mutationOptions(array $data, array $options): array
    {
        if (!isset($options['expected_revision']) && isset($data['expected_revision']) && $data['expected_revision'] !== '' && $data['expected_revision'] !== null) {
            $options['expected_revision'] = (int) $data['expected_revision'];
        }
        return $options;
    }
}
