<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\UniversalToolRepository;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class PlanJourneyService {
    protected UniversalToolRepository $toolRepo;

    public function __construct(?UniversalToolRepository $toolRepo = null) {
        $this->toolRepo = $toolRepo ?: cnm_app(UniversalToolRepository::class);
    }

    /**
     * Resolve the student's configured timezone (falling back to WordPress timezone or Asia/Kolkata).
     */
    public function resolveStudentTimezone(int $studentId): DateTimeZone {
        $candidates = [];
        if ($studentId > 0 && function_exists('get_user_meta')) {
            foreach (['cnm_timezone', 'cnm_student_timezone', 'timezone_string'] as $metaKey) {
                $val = trim((string) get_user_meta($studentId, $metaKey, true));
                if ($val !== '') {
                    $candidates[] = $val;
                }
            }
        }
        if (function_exists('wp_timezone_string')) {
            $wpTz = trim((string) wp_timezone_string());
            if ($wpTz !== '' && !preg_match('/^[+-]\d{2}:\d{2}$/', $wpTz)) {
                $candidates[] = $wpTz;
            }
        }
        $candidates[] = 'Asia/Kolkata';

        foreach ($candidates as $tzName) {
            try {
                return new DateTimeZone($tzName);
            } catch (\Throwable $e) {
                continue;
            }
        }
        return new DateTimeZone('Asia/Kolkata');
    }

    /**
     * Resolve the current DateTimeImmutable in the student's timezone.
     * Supports deterministic midnight/timezone testing on disposable fixtures only (`cnm_is_test_fixture`).
     */
    public function resolveStudentNow(int $studentId, ?DateTimeZone $tz = null): DateTimeImmutable {
        $tz = $tz ?: $this->resolveStudentTimezone($studentId);
        if ($studentId > 0 && function_exists('get_user_meta') && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            $simIso = trim((string) get_user_meta($studentId, 'cnm_test_simulated_now_iso', true));
            if ($simIso !== '') {
                try {
                    return (new DateTimeImmutable($simIso))->setTimezone($tz);
                } catch (\Throwable $e) {
                    // Fall back to real clock
                }
            }
        }
        return new DateTimeImmutable('now', $tz);
    }

    /**
     * Retrieve raw canonical planner data and current revision without injecting default availability.
     *
     * @return array{0:array<string,mixed>,1:int,2:bool} [$rawData, $revision, $rowExists]
     */
    public function getRawPlannerState(int $studentId): array {
        $stateObj = $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
        $rowExists = ($stateObj !== null);
        $data = $stateObj ? ($stateObj->data_decoded ?? (json_decode($stateObj->data ?? '', true) ?: [])) : [];
        $revision = $stateObj ? (int) ($data['revision'] ?? 0) : 0;
        if (!is_array($data)) {
            $data = [];
        }
        return [$data, $revision, $rowExists];
    }

    /**
     * Retrieve the canonical planner data structure from UniversalToolRepository.
     */
    protected function getPlannerState(int $studentId): array {
        [$data, $revision] = $this->getRawPlannerState($studentId);

        if (!isset($data['schemaVersion'])) {
            $data['schemaVersion'] = 2;
        }
        if (!isset($data['planner']) || !is_array($data['planner'])) {
            $data['planner'] = [];
        }
        if (!isset($data['unscheduled']) || !is_array($data['unscheduled'])) {
            $data['unscheduled'] = [];
        }
        if (!isset($data['assumptions']) || !is_array($data['assumptions'])) {
            $data['assumptions'] = [];
        }
        if (!isset($data['roadmap']) || !is_array($data['roadmap'])) {
            $data['roadmap'] = [
                'goal'       => 'Build stronger foundations and consistent daily study habits.',
                'horizon'    => 'JEE Main & Advanced 2027',
                'priorities' => [],
            ];
        }
        if (!isset($data['reviews']) || !is_array($data['reviews'])) {
            $data['reviews'] = [];
        }

        return [$data, $revision];
    }

    /**
     * Parse optional expected_revision from request payload.
     */
    protected function extractExpectedRevision(array $payload): ?int {
        if (!array_key_exists('expected_revision', $payload)) {
            return null;
        }
        $raw = $payload['expected_revision'];
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException('Invalid expected_revision.');
        }
        return (int) $raw;
    }

    /**
     * Save updated planner data with atomic expected_revision protection.
     */
    protected function savePlannerState(int $studentId, array $data, int $currentRevision, ?int $expectedRevision = null): int {
        if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                "Conflict: Stale planner revision. Client expected revision {$expectedRevision}, but current database revision is {$currentRevision}.",
                409,
                $currentRevision,
                $expectedRevision,
                $data,
                []
            );
        }

        $nextRevision = $currentRevision + 1;
        $data['revision'] = $nextRevision;
        $this->toolRepo->saveState(
            $studentId,
            'power_planner',
            'default',
            $data,
            'active',
            0.0,
            ['expected_revision' => ($expectedRevision !== null ? $expectedRevision : $currentRevision)]
        );
        return $nextRevision;
    }

    /**
     * Get the complete REFOCUS plan view model for a student.
     */
    public function getFullPlan(int $studentId, ?string $weekKey = null, ?string $selectedDate = null, bool $includeMentoring = true): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $tzStudent = $this->resolveStudentTimezone($studentId);
        $nowStudent = $this->resolveStudentNow($studentId, $tzStudent);
        $todayStr = $nowStudent->format('Y-m-d');
        $currentDateDt = new DateTimeImmutable($selectedDate ?: $todayStr, $tzStudent);

        // Determine target week bounds
        if ($weekKey && preg_match('/^(\d{4})-W(\d{2})$/', $weekKey, $matches)) {
            $year = (int)$matches[1];
            $weekNum = (int)$matches[2];
            $weekDt = $nowStudent->setISODate($year, $weekNum, 1);
            $monday = $weekDt->format('Y-m-d');
            $sunday = $weekDt->modify('+6 days')->format('Y-m-d');
            $activeWeekKey = $weekKey;
        } else {
            $weekDt = $currentDateDt->modify('monday this week');
            $monday = $weekDt->format('Y-m-d');
            $sunday = $weekDt->modify('+6 days')->format('Y-m-d');
            $activeWeekKey = $weekDt->format('o-\WW');
        }

        $allPlanner = $data['planner'];

        // 1. Today's Tasks
        $todayBlocks = $allPlanner[$todayStr]['blocks'] ?? [];
        $normalizedTodayTasks = [];
        foreach ($todayBlocks as $blk) {
            if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                continue;
            }
            $normalizedTodayTasks[] = $this->normalizeTaskBlock($blk, $todayStr);
        }

        // 1b. Unscheduled Tasks (excluded from allocated time and daily queues)
        $unscheduledTasks = [];
        if (!empty($data['unscheduled']) && is_array($data['unscheduled'])) {
            foreach ($data['unscheduled'] as $uBlk) {
                if (!is_array($uBlk) || strtolower((string) ($uBlk['status'] ?? '')) === 'cancelled') {
                    continue;
                }
                $unscheduledTasks[] = $this->normalizeTaskBlock($uBlk, null);
            }
        }

        // 2. Overdue Unfinished Tasks (strictly before today, not completed/cancelled)
        $overdueTasks = [];
        foreach ($allPlanner as $dateStr => $dayObj) {
            if ($dateStr < $todayStr && !empty($dayObj['blocks']) && is_array($dayObj['blocks'])) {
                foreach ($dayObj['blocks'] as $blk) {
                    $isDone = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                    $isCancelled = strtolower($blk['status'] ?? '') === 'cancelled';
                    if (!$isDone && !$isCancelled) {
                        $overdueTasks[] = $this->normalizeTaskBlock($blk, $dateStr);
                    }
                }
            }
        }

        // 3. 7-Day Week Schedule (Monday to Sunday)
        $assumptions = $data['assumptions'];
        $dailyAvailability = $assumptions['daily_availability_hours'] ?? [
            'Monday' => 4.5, 'Tuesday' => 4.5, 'Wednesday' => 4.5, 'Thursday' => 4.5, 'Friday' => 4.5, 'Saturday' => 6.0, 'Sunday' => 6.0
        ];
        $weeklyAvailability = (float)($assumptions['weekly_availability_hours'] ?? 28.5);

        $weekDays = [];
        $weekTotalMinutes = 0;
        $weekTotalScheduled = 0;
        $weekTotalCompleted = 0;
        $weekTotalUnfinished = 0;
        $coveredSources = [];

        $iterDt = new DateTimeImmutable($monday, $tzStudent);
        for ($i = 0; $i < 7; $i++) {
            $dStr = $iterDt->format('Y-m-d');
            $dayName = $iterDt->format('l');
            $dayShort = $iterDt->format('D');
            $dayNumber = $iterDt->format('j');
            $dayMonthShort = $iterDt->format('M');

            $dayBlocks = $allPlanner[$dStr]['blocks'] ?? [];
            $normBlocks = [];
            $dayMinutes = 0;

            foreach ($dayBlocks as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                if (strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                    continue;
                }
                $norm = $this->normalizeTaskBlock($blk, $dStr);
                $normBlocks[] = $norm;
                $dayMinutes += (int) ($norm['duration'] ?? 0);
                $weekTotalScheduled++;

                if (!empty($norm['is_completed'])) {
                    $weekTotalCompleted++;
                    if (!empty($norm['source_title'])) {
                        $coveredSources[] = [
                            'title' => $norm['source_title'],
                            'source' => $norm['source'],
                            'date' => $dStr,
                        ];
                    }
                } elseif ($norm['status'] !== 'Cancelled') {
                    $weekTotalUnfinished++;
                }
            }

            $availHours = (float)($dailyAvailability[$dayName] ?? 4.5);
            $availMinutes = (int)round($availHours * 60);
            $isOverloaded = ($dayMinutes > $availMinutes);

            $weekDays[] = [
                'date'              => $dStr,
                'day_name'          => $dayName,
                'day_short'         => $dayShort,
                'day_number'        => $dayNumber,
                'month_short'       => $dayMonthShort,
                'is_today'          => ($dStr === $todayStr),
                'blocks'            => $normBlocks,
                'total_minutes'     => $dayMinutes,
                'total_hours'       => round($dayMinutes / 60, 1),
                'available_hours'   => $availHours,
                'available_minutes' => $availMinutes,
                'is_overloaded'     => $isOverloaded,
            ];

            $weekTotalMinutes += $dayMinutes;
            $iterDt = $iterDt->modify('+1 day');
        }

        // 4. Roadmap & Priority Task Counts
        $roadmap = $data['roadmap'];
        $priorities = $roadmap['priorities'] ?? [];
        $priorityCounts = [];
        foreach ($allPlanner as $dayObj) {
            if (!empty($dayObj['blocks']) && is_array($dayObj['blocks'])) {
                foreach ($dayObj['blocks'] as $blk) {
                    $pId = $blk['roadmap_priority_id'] ?? null;
                    if ($pId) {
                        $priorityCounts[$pId] = ($priorityCounts[$pId] ?? 0) + 1;
                    }
                }
            }
        }
        foreach ($priorities as &$p) {
            $p['linked_task_count'] = $priorityCounts[$p['id'] ?? ''] ?? 0;
        }
        unset($p);
        $roadmap['priorities'] = $priorities;

        // 5. Weekly Review for Active Week Key
        $reviewObj = $data['reviews'][$activeWeekKey] ?? [
            'week_key'        => $activeWeekKey,
            'what_worked'     => '',
            'what_got_in_way' => '',
            'adjustments'     => ['', '', ''],
            'mentor_question' => '',
            'status'          => 'draft',
            'shared_at'       => null,
            'saved_at'        => null,
        ];
        // Ensure adjustments array has 3 elements
        if (!isset($reviewObj['adjustments']) || !is_array($reviewObj['adjustments'])) {
            $reviewObj['adjustments'] = ['', '', ''];
        }
        while (count($reviewObj['adjustments']) < 3) {
            $reviewObj['adjustments'][] = '';
        }

        $reviewObj['auto_summary'] = [
            'total_scheduled' => $weekTotalScheduled,
            'total_completed' => $weekTotalCompleted,
            'total_unfinished'=> $weekTotalUnfinished,
            'total_minutes'   => $weekTotalMinutes,
            'total_hours'     => round($weekTotalMinutes / 60, 1),
            'covered_sources' => array_values(array_unique($coveredSources, SORT_REGULAR)),
        ];

        // 6. Contextual REFOCUS Live Sessions
        $refocusSessions = $this->getRefocusSessionsForStudent($studentId);

        // 7. Connected Mentoring State (assigned mentor, immutable shared snapshot status, mentor feedback)
        $mentoringState = null;
        if ($includeMentoring) {
            $mentorSvc = (function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Mentoring\MentorWorkflowService::class) : null)
                ?: new \CNM\Dashboard\Services\Mentoring\MentorWorkflowService(null, $this);
            $mentoringState = $mentorSvc->buildStudentPlanMentoringState($studentId, $activeWeekKey, $reviewObj, $allPlanner);
        }

        $result = [
            'success'           => true,
            'student_id'        => $studentId,
            'current_date'      => $todayStr,
            'active_week_key'   => $activeWeekKey,
            'week_bounds'       => [
                'monday' => $monday,
                'sunday' => $sunday,
                'label'  => date('j M', strtotime($monday)) . ' – ' . date('j M Y', strtotime($sunday)),
            ],
            'today_tasks'       => $normalizedTodayTasks,
            'unscheduled_tasks' => $unscheduledTasks,
            'overdue_tasks'     => $overdueTasks,
            'week_schedule'     => $weekDays,
            'weekly_capacity'   => [
                'weekly_availability_hours' => $weeklyAvailability,
                'total_scheduled_minutes'   => $weekTotalMinutes,
                'total_scheduled_hours'     => round($weekTotalMinutes / 60, 1),
                'is_overloaded'             => ($weekTotalMinutes > ($weeklyAvailability * 60)),
                'daily_availability'        => $dailyAvailability,
            ],
            'roadmap'           => $roadmap,
            'weekly_review'     => $reviewObj,
            'refocus_sessions'  => $refocusSessions,
            'revision'          => $currentRevision,
        ];
        if ($mentoringState !== null) {
            $result['mentoring'] = $mentoringState;
        }
        return $result;
    }

    /**
     * Resolve canonical subject accent key for UI badges/cards.
     */
    public static function resolveSubjectKey(string $subject): string {
        $norm = strtolower(trim($subject));
        if (str_contains($norm, 'physic')) {
            return 'physics';
        }
        if (str_contains($norm, 'chem')) {
            return 'chemistry';
        }
        if (str_contains($norm, 'math')) {
            return 'mathematics';
        }
        if (str_contains($norm, 'bio')) {
            return 'biology';
        }
        return 'general';
    }

    /**
     * Validate and normalize 24-hour 'HH:MM' time string, or return null if invalid/empty.
     */
    public static function normalizeTimeHm(?string $rawTime): ?string {
        if ($rawTime === null) {
            return null;
        }
        $clean = trim($rawTime);
        if ($clean === '' || strtolower($clean) === 'flexible') {
            return null;
        }
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $clean, $m)) {
            return null;
        }
        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    /**
     * Convert 'HH:MM' to minutes since 00:00.
     */
    public static function timeHmToMinutes(string $hm): int {
        $parts = explode(':', $hm);
        return ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
    }

    /**
     * Convert minutes since 00:00 to 'HH:MM' (clamped or wrapped within 24h for display).
     */
    public static function minutesToTimeHm(int $minutes): string {
        $clamped = max(0, min(1440, $minutes));
        if ($clamped === 1440) {
            return '24:00';
        }
        $h = intdiv($clamped, 60);
        $m = $clamped % 60;
        return sprintf('%02d:%02d', $h, $m);
    }

    /**
     * Enforce single-day boundary for timed study blocks before saving.
     * Blocks ending at 24:00 (e.g., 23:00 for 60m or 23:30 for 30m -> 1440m) are valid;
     * blocks crossing past midnight (> 1440m, e.g., 23:30 for 60m) are clearly rejected before saving.
     */
    public static function assertTimedBlockFitsWithinDay(
        ?string $startTime,
        ?int $duration,
        bool $isUnscheduled,
        bool $isUntimed
    ): void {
        if ($isUnscheduled || $isUntimed || $startTime === null || $duration === null || $duration <= 0) {
            return;
        }
        $normStart = self::normalizeTimeHm($startTime);
        if ($normStart === null) {
            return;
        }
        $startMinutes = self::timeHmToMinutes($normStart);
        $endMinutes = $startMinutes + $duration;
        if ($endMinutes > 1440) {
            $maxDuration = max(0, 1440 - $startMinutes);
            $latestStartMinutes = max(0, 1440 - $duration);
            $latestStartHm = self::minutesToTimeHm($latestStartMinutes);
            $overflowHm = self::minutesToTimeHm($endMinutes - 1440);
            throw new InvalidArgumentException(
                "Study blocks cannot cross midnight ({$normStart} for {$duration} min would end at {$overflowHm} the next day). "
                . "Choose an earlier start time (up to {$latestStartHm}), shorten the duration to {$maxDuration} min or less, or split the block across two days."
            );
        }
    }

    /**
     * Compute a deterministic SHA-256 fingerprint of a create request's canonical task fields
     * (excluding transport/concurrency metadata such as expected_revision and view_* options).
     */
    protected static function computeCreateFingerprintFromBlock(array $blk, ?string $scheduledDate): string {
        $isUnscheduled = ($scheduledDate === null || $scheduledDate === '');
        $effectiveDate = $isUnscheduled ? null : (string) $scheduledDate;
        $isUntimed = !empty($blk['is_untimed'])
            || !isset($blk['duration'])
            || $blk['duration'] === null
            || $blk['duration'] === ''
            || (is_numeric($blk['duration']) && (int) $blk['duration'] <= 0);
        $duration = $isUntimed ? null : (int) $blk['duration'];
        $startTime = $isUnscheduled
            ? null
            : self::normalizeTimeHm(isset($blk['start_time']) ? (string) $blk['start_time'] : null);

        $canonical = [
            'title'                => (string) ($blk['title'] ?? ''),
            'subject'              => (string) ($blk['subject'] ?? 'General'),
            'chapter'              => (string) ($blk['chapter'] ?? ''),
            'subtopic'             => (string) ($blk['subtopic'] ?? ''),
            'sub_topic_id'         => (!empty($blk['sub_topic_id']) && is_numeric($blk['sub_topic_id'])) ? (int) $blk['sub_topic_id'] : null,
            'objective'            => (string) ($blk['objective'] ?? ''),
            'task_type'            => (string) ($blk['task_type'] ?? 'Study'),
            'is_unscheduled'       => $isUnscheduled,
            'scheduled_date'       => $effectiveDate,
            'slot'                 => (string) ($blk['slot'] ?? ($startTime ?? 'Flexible')),
            'start_time'           => $startTime,
            'duration'             => $duration,
            'is_untimed'           => $isUntimed,
            'priority'             => (string) ($blk['priority'] ?? 'Medium'),
            'priority_reason'      => (isset($blk['priority_reason']) && $blk['priority_reason'] !== '') ? (string) $blk['priority_reason'] : null,
            'completion_criterion' => (string) ($blk['completion_criterion'] ?? ''),
            'notes'                => (string) ($blk['notes'] ?? ''),
            'source'               => (string) ($blk['source'] ?? 'external'),
            'source_id'            => !empty($blk['source_id']) ? (int) $blk['source_id'] : null,
            'source_url'           => !empty($blk['source_url']) ? (string) $blk['source_url'] : null,
            'source_title'         => (string) ($blk['source_title'] ?? ($blk['title'] ?? '')),
            'roadmap_priority_id'  => !empty($blk['roadmap_priority_id']) ? (string) $blk['roadmap_priority_id'] : null,
            'review_item_uid'      => !empty($blk['review_item_uid']) ? (string) $blk['review_item_uid'] : null,
            'autopsy_entry_uid'    => !empty($blk['autopsy_entry_uid']) ? (string) $blk['autopsy_entry_uid'] : null,
            'is_autopsy_task'      => (bool) (!empty($blk['is_autopsy_task']) || !empty($blk['autopsy_entry_uid'])),
            'mentor_feedback_id'   => !empty($blk['mentor_feedback_id']) ? (int) $blk['mentor_feedback_id'] : null,
            'mentor_id'            => !empty($blk['mentor_id']) ? (int) $blk['mentor_id'] : null,
        ];

        return hash('sha256', (string) wp_json_encode($canonical));
    }

    /**
     * Resolve an existing create action_id across all planner dates, unscheduled blocks, and action_ledger.
     * - Identical payload fingerprint -> returns idempotent response (already_existed = true, 1 task).
     * - Modified draft fingerprint -> throws HTTP 409 StalePlannerConflictException so a lost-response retry
     *   with edited draft fields can never silently return the original task as though edits were saved.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveExistingActionIdCreate(
        array $data,
        int $currentRevision,
        ?int $expectedRevision,
        ?string $actionId,
        string $requestFingerprint
    ): ?array {
        if ($actionId === null || $actionId === '') {
            return null;
        }

        $matchedBlock = null;
        $matchedDate = null;

        if (!empty($data['planner']) && is_array($data['planner'])) {
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $existingBlock) {
                        if (is_array($existingBlock) && ($existingBlock['action_id'] ?? null) === $actionId) {
                            $matchedBlock = $existingBlock;
                            $matchedDate = (string) $dStr;
                            break 2;
                        }
                    }
                }
            }
        }

        if ($matchedBlock === null && !empty($data['unscheduled']) && is_array($data['unscheduled'])) {
            foreach ($data['unscheduled'] as $existingBlock) {
                if (is_array($existingBlock) && ($existingBlock['action_id'] ?? null) === $actionId) {
                    $matchedBlock = $existingBlock;
                    $matchedDate = null;
                    break;
                }
            }
        }

        $ledgerEntry = (!empty($data['action_ledger'][$actionId]) && is_array($data['action_ledger'][$actionId]))
            ? $data['action_ledger'][$actionId]
            : null;

        if ($matchedBlock !== null) {
            $committedHash = !empty($matchedBlock['action_payload_hash'])
                ? (string) $matchedBlock['action_payload_hash']
                : (!empty($ledgerEntry['payload_hash'])
                    ? (string) $ledgerEntry['payload_hash']
                    : self::computeCreateFingerprintFromBlock($matchedBlock, $matchedDate));

            if (hash_equals($committedHash, $requestFingerprint)) {
                return [
                    'success'         => true,
                    'task'            => $this->normalizeTaskBlock($matchedBlock, $matchedDate),
                    'already_existed' => true,
                    'revision'        => $currentRevision,
                    'message'         => $matchedDate === null
                        ? 'Task already added to unscheduled (idempotent request).'
                        : 'Task already scheduled (idempotent request).',
                ];
            }

            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                "Conflict: Create action '{$actionId}' already committed an earlier version of this study block before the response was lost. Your newer draft edits were not saved yet—review and apply them as an update.",
                409,
                $currentRevision,
                $expectedRevision ?? $currentRevision,
                [
                    'conflict_reason' => 'action_payload_mismatch',
                    'action_id'       => $actionId,
                    'committed_task'  => $this->normalizeTaskBlock($matchedBlock, $matchedDate),
                ],
                []
            );
        }

        if ($ledgerEntry !== null) {
            $committedHash = !empty($ledgerEntry['payload_hash']) ? (string) $ledgerEntry['payload_hash'] : '';
            if ($committedHash !== '' && hash_equals($committedHash, $requestFingerprint) && !empty($ledgerEntry['snapshot_after']) && is_array($ledgerEntry['snapshot_after'])) {
                return [
                    'success'         => true,
                    'task'            => $ledgerEntry['snapshot_after'],
                    'already_existed' => true,
                    'revision'        => $currentRevision,
                    'message'         => 'Task already created (idempotent request).',
                ];
            }

            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                "Conflict: Create action '{$actionId}' was already processed in an earlier request.",
                409,
                $currentRevision,
                $expectedRevision ?? $currentRevision,
                [
                    'conflict_reason' => 'action_payload_mismatch',
                    'action_id'       => $actionId,
                    'committed_task'  => $ledgerEntry['snapshot_after'] ?? null,
                ],
                []
            );
        }

        return null;
    }

    /**
     * Compute a deterministic SHA-256 fingerprint of an updateTask request's canonical fields.
     */
    protected static function computeUpdateFingerprintFromPayload(string $taskId, array $payload): string {
        $canonical = [
            'op'                   => 'update_task',
            'task_id'              => $taskId,
            'title'                => array_key_exists('title', $payload) ? trim(sanitize_text_field((string) $payload['title'])) : null,
            'subject'              => array_key_exists('subject', $payload) ? sanitize_text_field((string) $payload['subject']) : null,
            'chapter'              => array_key_exists('chapter', $payload) ? trim(sanitize_text_field((string) ($payload['chapter'] ?? ''))) : null,
            'subtopic'             => array_key_exists('subtopic', $payload) ? trim(sanitize_text_field((string) ($payload['subtopic'] ?? ''))) : null,
            'sub_topic_id'         => array_key_exists('sub_topic_id', $payload) && !empty($payload['sub_topic_id']) && is_numeric($payload['sub_topic_id']) ? (int) $payload['sub_topic_id'] : null,
            'objective'            => array_key_exists('objective', $payload) ? trim(sanitize_textarea_field((string) ($payload['objective'] ?? ''))) : null,
            'task_type'            => array_key_exists('task_type', $payload) ? trim(sanitize_text_field((string) $payload['task_type'])) : null,
            'duration'             => array_key_exists('duration', $payload) && $payload['duration'] !== null && $payload['duration'] !== '' ? (int) $payload['duration'] : null,
            'is_untimed'           => !empty($payload['is_untimed']),
            'start_time'           => array_key_exists('start_time', $payload) ? self::normalizeTimeHm((string) ($payload['start_time'] ?? '')) : null,
            'slot'                 => array_key_exists('slot', $payload) ? trim(sanitize_text_field((string) $payload['slot'])) : null,
            'priority'             => array_key_exists('priority', $payload) ? trim(sanitize_text_field((string) $payload['priority'])) : null,
            'priority_reason'      => array_key_exists('priority_reason', $payload) ? trim(sanitize_textarea_field((string) ($payload['priority_reason'] ?? ''))) : null,
            'notes'                => array_key_exists('notes', $payload) ? sanitize_textarea_field((string) $payload['notes']) : null,
            'completion_criterion' => array_key_exists('completion_criterion', $payload) ? trim(sanitize_textarea_field((string) $payload['completion_criterion'])) : null,
            'new_date'             => !empty($payload['new_date']) ? trim(sanitize_text_field((string) $payload['new_date'])) : (!empty($payload['target_date']) ? trim(sanitize_text_field((string) $payload['target_date'])) : (!empty($payload['date']) ? trim(sanitize_text_field((string) $payload['date'])) : null)),
            'move_to_unscheduled'  => !empty($payload['move_to_unscheduled']) || !empty($payload['is_unscheduled']) || (($payload['schedule_mode'] ?? '') === 'unscheduled'),
        ];

        return hash('sha256', (string) wp_json_encode($canonical));
    }

    /**
     * Resolve an existing update action_id from power_planner action_ledger.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveExistingActionIdUpdate(
        array $data,
        int $currentRevision,
        ?int $expectedRevision,
        ?string $actionId,
        string $taskId,
        string $requestFingerprint,
        ?string $customPayloadHash = null
    ): ?array {
        if ($actionId === null || $actionId === '') {
            return null;
        }
        $ledgerEntry = (!empty($data['action_ledger'][$actionId]) && is_array($data['action_ledger'][$actionId]))
            ? $data['action_ledger'][$actionId]
            : null;
        if ($ledgerEntry === null) {
            return null;
        }

        $committedTaskId = (string) ($ledgerEntry['task_id'] ?? $taskId);
        $locatedNow = $committedTaskId !== '' ? $this->locateTaskInPlannerData($data, $committedTaskId, null) : null;
        $liveNormalizedTask = $locatedNow !== null
            ? $this->normalizeTaskBlock($locatedNow['block'], $locatedNow['date'])
            : ($ledgerEntry['snapshot_after'] ?? null);

        $committedHash = (string) ($ledgerEntry['payload_hash'] ?? '');
        $committedCustomHash = !empty($ledgerEntry['custom_payload_hash']) ? (string) $ledgerEntry['custom_payload_hash'] : null;

        $hashMatches = ($committedHash !== '' && hash_equals($committedHash, $requestFingerprint))
            || ($customPayloadHash !== null && $committedCustomHash !== null && hash_equals($committedCustomHash, $customPayloadHash));

        if ($hashMatches && $committedTaskId === $taskId) {
            return [
                'success'          => true,
                'task'             => $liveNormalizedTask,
                'snapshot_after'   => $ledgerEntry['snapshot_after'] ?? $liveNormalizedTask,
                'already_updated'  => true,
                'reset_completion' => !empty($ledgerEntry['reset_completion']),
                'revision'         => $currentRevision,
                'message'          => 'Task update already applied (idempotent request).',
            ];
        }

        throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
            "Conflict: Update action '{$actionId}' already committed an earlier version of this study block before the response was lost. Your newer draft edits were not saved yet—reconcile and apply them explicitly.",
            409,
            $currentRevision,
            $expectedRevision ?? $currentRevision,
            [
                'conflict_reason' => 'action_payload_mismatch',
                'action_id'       => $actionId,
                'committed_task'  => $liveNormalizedTask,
                'snapshot_after'  => $ledgerEntry['snapshot_after'] ?? null,
            ],
            []
        );
    }

    /**
     * Inspect a committed planner action_id in power_planner's action_ledger.
     * Used by StrategySessionsService to close the planner-commit recovery gap without matching by task title.
     *
     * @return array<string, mixed>|null
     */
    public function getPlannerActionLedgerEntry(int $studentId, string $actionId): ?array {
        if ($actionId === '') {
            return null;
        }
        [$data, $currentRevision] = $this->getPlannerState($studentId);
        $entry = (!empty($data['action_ledger'][$actionId]) && is_array($data['action_ledger'][$actionId]))
            ? $data['action_ledger'][$actionId]
            : null;

        if ($entry === null) {
            // Also check blocks in case an older create block recorded action_id directly
            if (!empty($data['planner']) && is_array($data['planner'])) {
                foreach ($data['planner'] as $dStr => $dObj) {
                    if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                        foreach ($dObj['blocks'] as $blk) {
                            if (is_array($blk) && ($blk['action_id'] ?? null) === $actionId) {
                                $norm = $this->normalizeTaskBlock($blk, (string) $dStr);
                                return [
                                    'action_id'           => $actionId,
                                    'op'                  => 'create_task',
                                    'task_id'             => (string) ($blk['id'] ?? ''),
                                    'payload_hash'        => (string) ($blk['action_payload_hash'] ?? ''),
                                    'custom_payload_hash' => null,
                                    'snapshot_after'      => $norm,
                                    'current_task'        => $norm,
                                    'revision'            => $currentRevision,
                                ];
                            }
                        }
                    }
                }
            }
            return null;
        }

        $taskId = (string) ($entry['task_id'] ?? '');
        $located = $taskId !== '' ? $this->locateTaskInPlannerData($data, $taskId, null) : null;
        $currentTask = $located !== null
            ? $this->normalizeTaskBlock($located['block'], $located['date'])
            : ($entry['snapshot_after'] ?? null);

        return [
            'action_id'           => $actionId,
            'op'                  => (string) ($entry['op'] ?? 'create_task'),
            'task_id'             => $taskId,
            'payload_hash'        => (string) ($entry['payload_hash'] ?? ''),
            'custom_payload_hash' => !empty($entry['custom_payload_hash']) ? (string) $entry['custom_payload_hash'] : null,
            'reset_completion'    => !empty($entry['reset_completion']),
            'snapshot_after'      => $entry['snapshot_after'] ?? $currentTask,
            'current_task'        => $currentTask,
            'revision'            => $currentRevision,
        ];
    }

    /**
     * Human-readable source label for provenance display.
     */
    public static function resolveSourceLabel(string $source, array $blk = []): string {
        $src = strtolower(trim($source));
        if (!empty($blk['origin']) && $blk['origin'] === 'blueprint' || !empty($blk['blueprint_task_id']) || $src === 'blueprint') {
            return '90-Day Blueprint';
        }
        if (!empty($blk['is_autopsy_task']) || !empty($blk['autopsy_entry_uid']) || $src === 'mock_autopsy' || $src === 'autopsy') {
            return 'Mock Autopsy';
        }
        if (!empty($blk['review_item_uid']) || $src === 'review_queue' || $src === 'due_revision') {
            return 'Due revision';
        }
        if (!empty($blk['mentor_feedback_id']) || $src === 'mentor') {
            return 'Mentor guidance';
        }
        if ($src === 'rank_snapshot') {
            return 'Rank Snapshot';
        }
        if ($src === 'lesson') {
            return 'Course lesson';
        }
        if ($src === 'practice') {
            return 'Practice set';
        }
        if ($src === 'external') {
            return 'Self-study';
        }
        return 'Weekly Planner';
    }

    /**
     * Aggregate manually reported study minutes from dated outcome records (`study_date`),
     * deduplicated by `entry_id` / `action_id` so retries never double-count and moving
     * remaining work never moves previously recorded study time across calendar days.
     *
     * @param array<string, mixed> $blk
     * @return array{by_date:array<string,int>,total:int,has_dated_entries:bool}
     */
    public static function aggregateDatedManualMinutesForBlock(array $blk): array {
        $byDate = [];
        $total = 0;
        $hasDatedEntries = false;
        $seenEntryKeys = [];

        $history = is_array($blk['completion_history'] ?? null) ? $blk['completion_history'] : [];
        foreach ($history as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (!isset($entry['manual_reported_minutes']) || $entry['manual_reported_minutes'] === null || $entry['manual_reported_minutes'] === '' || !is_numeric($entry['manual_reported_minutes'])) {
                continue;
            }

            $dedupKey = !empty($entry['action_id'])
                ? ('act:' . (string) $entry['action_id'])
                : (!empty($entry['entry_id']) ? ('ent:' . (string) $entry['entry_id']) : null);
            if ($dedupKey !== null) {
                if (isset($seenEntryKeys[$dedupKey])) {
                    continue;
                }
                $seenEntryKeys[$dedupKey] = true;
            }

            $studyDate = trim((string) ($entry['study_date'] ?? ($entry['recorded_on_date'] ?? '')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $studyDate)) {
                continue;
            }

            $hasDatedEntries = true;
            $mins = max(0, (int) $entry['manual_reported_minutes']);
            if ($mins > 0) {
                $byDate[$studyDate] = ($byDate[$studyDate] ?? 0) + $mins;
                $total += $mins;
            }
        }

        if (!$hasDatedEntries && !empty($blk['manual_reported_minutes']) && is_numeric($blk['manual_reported_minutes']) && (int) $blk['manual_reported_minutes'] > 0) {
            $legacyMins = (int) $blk['manual_reported_minutes'];
            $total = $legacyMins;
            $legacyDate = trim((string) ($blk['completed_study_date'] ?? ($blk['last_outcome_date'] ?? '')));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $legacyDate)) {
                $byDate[$legacyDate] = $legacyMins;
            }
        }

        return [
            'by_date'           => $byDate,
            'total'             => $total,
            'has_dated_entries' => $hasDatedEntries,
        ];
    }

    /**
     * Recompute and persist `wp_cnm_streaks` safely when a mission completion is reopened, reset, or removed.
     */
    protected function refreshPersistedStreakSafe(int $studentId): void {
        if ($studentId <= 0) {
            return;
        }
        try {
            $missionService = function_exists('cnm_app')
                ? cnm_app(\CNM\Dashboard\Services\MissionService::class)
                : new \CNM\Dashboard\Services\MissionService();
            $missionService->getStreakSummary($studentId);
        } catch (\Throwable $e) {
            // Do not fail canonical planner mutation if secondary streak table update is unavailable
        }
    }

    /**
     * Normalize a task block into a rich, consistent representation.
     * Supports both dated scheduled tasks and unscheduled tasks ($scheduledDate === null).
     */
    public function normalizeTaskBlock(array $blk, ?string $scheduledDate = null): array {
        $isDone = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
        $status = $blk['status'] ?? ($isDone ? 'Completed' : 'Not Started');
        if ($isDone && $status !== 'Completed') {
            $status = 'Completed';
        }

        $rawOutcomeState = isset($blk['outcome_state']) && is_string($blk['outcome_state']) ? strtolower(trim($blk['outcome_state'])) : '';
        if ($isDone) {
            $outcomeState = 'completed';
        } elseif (in_array($rawOutcomeState, ['partial', 'blocked', 'could_not_start'], true)) {
            $outcomeState = $rawOutcomeState;
        } else {
            $statusNorm = strtolower(trim((string) $status));
            if ($statusNorm === 'partially completed' || $statusNorm === 'partial') {
                $outcomeState = 'partial';
            } elseif ($statusNorm === 'blocked') {
                $outcomeState = 'blocked';
            } elseif ($statusNorm === "couldn't start" || $statusNorm === 'could not start' || $statusNorm === 'could_not_start') {
                $outcomeState = 'could_not_start';
            } else {
                $outcomeState = null;
            }
        }

        $isUnscheduled = ($scheduledDate === null || $scheduledDate === '');
        $effectiveDate = $isUnscheduled ? null : $scheduledDate;

        $isBlueprintBlock = (!empty($blk['origin']) && $blk['origin'] === 'blueprint') || !empty($blk['blueprint_task_id']);
        $source = !empty($blk['source']) ? (string) $blk['source'] : ($isBlueprintBlock ? 'blueprint' : 'planner');
        $sourceId = !empty($blk['source_id']) ? (int) $blk['source_id'] : null;
        $sourceUrl = $blk['source_url'] ?? null;
        if ($source === 'lesson' && $sourceId && empty($sourceUrl)) {
            $sourceUrl = '/dashboard/courses/lesson/' . $sourceId . '?return_to=weekly_planner';
        }

        $chapterLabel = !empty($blk['chapter']) ? (string) $blk['chapter'] : '';
        $subtopicLabel = !empty($blk['subtopic']) ? (string) $blk['subtopic'] : '';
        $subTopicId = (!empty($blk['sub_topic_id']) && is_numeric($blk['sub_topic_id'])) ? (int) $blk['sub_topic_id'] : null;
        $taskTypeLabel = !empty($blk['task_type']) ? (string) $blk['task_type'] : 'Study';
        $title = !empty($blk['title'])
            ? (string) $blk['title']
            : ($chapterLabel !== '' ? ($isBlueprintBlock ? "{$chapterLabel} — {$taskTypeLabel}" : $chapterLabel) : 'Study block');

        // Honest duration: never invent 25 min for untimed blocks
        $hasExplicitDuration = empty($blk['is_untimed'])
            && isset($blk['duration'])
            && $blk['duration'] !== ''
            && $blk['duration'] !== null
            && is_numeric($blk['duration'])
            && (int) $blk['duration'] > 0;
        $duration = $hasExplicitDuration ? (int) $blk['duration'] : null;
        $durationFormatted = $hasExplicitDuration ? ($duration . ' min') : 'Duration needed';

        // Timing: explicit start_time ('HH:MM') or HH:MM stored in slot
        $startTime = self::normalizeTimeHm(isset($blk['start_time']) ? (string) $blk['start_time'] : null);
        if ($startTime === null && isset($blk['slot'])) {
            $startTime = self::normalizeTimeHm((string) $blk['slot']);
        }
        $startMinutes = $startTime !== null ? self::timeHmToMinutes($startTime) : null;
        $endMinutes = ($startMinutes !== null && $duration !== null) ? min(1440, $startMinutes + $duration) : null;
        $endTime = $endMinutes !== null ? self::minutesToTimeHm($endMinutes) : null;
        $isTimed = (!$isUnscheduled && $startTime !== null && $hasExplicitDuration);

        $cleanNotes = isset($blk['notes']) ? trim((string) preg_replace('/\s*\[Blueprint:\s*[^\]]+\]\s*/', ' ', (string) $blk['notes'])) : '';
        $objective = isset($blk['objective']) && trim((string) $blk['objective']) !== ''
            ? trim((string) $blk['objective'])
            : ($isBlueprintBlock && $cleanNotes !== '' ? $cleanNotes : '');

        $subject = !empty($blk['subject']) ? (string) $blk['subject'] : 'General';
        $subjectKey = self::resolveSubjectKey($subject);
        $sourceLabel = self::resolveSourceLabel($source, $blk);

        $originalDuration = (!empty($blk['original_duration']) && is_numeric($blk['original_duration']) && (int) $blk['original_duration'] > 0)
            ? (int) $blk['original_duration']
            : $duration;
        $completedEffortMinutes = (!empty($blk['completed_effort_minutes']) && is_numeric($blk['completed_effort_minutes']) && (int) $blk['completed_effort_minutes'] > 0)
            ? (int) $blk['completed_effort_minutes']
            : 0;
        $remainingEffortMinutes = (isset($blk['remaining_effort_minutes']) && $blk['remaining_effort_minutes'] !== null && $blk['remaining_effort_minutes'] !== '' && is_numeric($blk['remaining_effort_minutes']))
            ? max(0, (int) $blk['remaining_effort_minutes'])
            : ($isDone ? 0 : $duration);
        $manualAgg = self::aggregateDatedManualMinutesForBlock($blk);
        $manualReportedMinutes = $manualAgg['total'];
        $manualMinutesByDate = $manualAgg['by_date'];
        $completedStudyDate = ($isDone && !empty($blk['completed_study_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $blk['completed_study_date']))
            ? (string) $blk['completed_study_date']
            : null;
        $objectiveVersion = max(1, (int) ($blk['objective_version'] ?? 1));

        return [
            'id'                       => $blk['id'] ?? ('tsk_' . uniqid()),
            'title'                    => $title,
            'subject'                  => $subject,
            'subject_key'              => $subjectKey,
            'chapter'                  => $chapterLabel !== '' ? $chapterLabel : $title,
            'chapter_key'              => !empty($blk['chapter_key']) ? (string) $blk['chapter_key'] : null,
            'topic_id'                 => (!empty($blk['topic_id']) && is_numeric($blk['topic_id'])) ? (int) $blk['topic_id'] : null,
            'subtopic'                 => $subtopicLabel,
            'sub_topic_id'             => $subTopicId,
            'objective'                => $objective,
            'objective_version'        => $objectiveVersion,
            'task_type'                => $taskTypeLabel,
            'is_unscheduled'           => $isUnscheduled,
            'scheduled_date'           => $effectiveDate,
            'day'                      => $isUnscheduled ? null : ($blk['day'] ?? date('l', strtotime((string) $effectiveDate))),
            'slot'                     => $blk['slot'] ?? ($startTime !== null ? $startTime : 'Flexible'),
            'start_time'               => $startTime,
            'end_time'                 => $endTime,
            'start_minutes'            => $startMinutes,
            'end_minutes'              => $endMinutes,
            'is_timed'                 => $isTimed,
            'has_duration'             => $hasExplicitDuration,
            'is_untimed'               => !$hasExplicitDuration,
            'duration'                 => $duration,
            'original_duration'        => $originalDuration,
            'completed_effort_minutes' => $completedEffortMinutes,
            'remaining_effort_minutes' => $remainingEffortMinutes,
            'manual_reported_minutes'  => $manualReportedMinutes,
            'manual_minutes_by_date'   => $manualMinutesByDate,
            'duration_formatted'       => $durationFormatted,
            'priority'                 => $blk['priority'] ?? 'Medium',
            'status'                   => $status,
            'outcome_state'            => $outcomeState,
            'is_completed'             => $isDone,
            'completion_criterion'     => $blk['completion_criterion'] ?? '',
            'completion_note'          => $blk['completion_note'] ?? '',
            'blocked_reason'           => isset($blk['blocked_reason']) ? (string) $blk['blocked_reason'] : '',
            'next_step'                => isset($blk['next_step']) ? (string) $blk['next_step'] : '',
            'completed_at'             => $blk['completed_at'] ?? null,
            'completed_study_date'     => $completedStudyDate,
            'recorded_at'              => $blk['recorded_at'] ?? null,
            'last_outcome_at'          => $blk['last_outcome_at'] ?? ($blk['completed_at'] ?? null),
            'last_outcome_date'        => $blk['last_outcome_date'] ?? null,
            'completion_history'       => $blk['completion_history'] ?? [],
            'notes'                    => $cleanNotes,
            'origin'                   => $blk['origin'] ?? ($isBlueprintBlock ? 'blueprint' : null),
            'blueprint_task_id'        => $blk['blueprint_task_id'] ?? null,
            'blueprint_phase'          => !empty($blk['blueprint_phase']) ? (string) $blk['blueprint_phase'] : null,
            'priority_reason'          => $blk['priority_reason'] ?? null,
            'source'                   => $source,
            'source_label'             => $sourceLabel,
            'source_id'                => $sourceId,
            'source_url'               => $sourceUrl,
            'source_title'             => $blk['source_title'] ?? ($source === 'lesson' ? $title : $sourceLabel),
            'roadmap_priority_id'      => $blk['roadmap_priority_id'] ?? null,
            'review_item_uid'          => $blk['review_item_uid'] ?? null,
            'autopsy_entry_uid'        => $blk['autopsy_entry_uid'] ?? null,
            'is_autopsy_task'          => !empty($blk['is_autopsy_task']) || !empty($blk['autopsy_entry_uid']),
            'mentor_feedback_id'       => !empty($blk['mentor_feedback_id']) ? (int) $blk['mentor_feedback_id'] : null,
            'mentor_feedback_version'  => !empty($blk['mentor_feedback_version']) ? (int) $blk['mentor_feedback_version'] : null,
            'mentor_proposal_id'       => !empty($blk['mentor_proposal_id']) ? (string) $blk['mentor_proposal_id'] : null,
            'mentor_proposal_key'      => !empty($blk['mentor_proposal_key']) ? (string) $blk['mentor_proposal_key'] : null,
            'mentor_id'                => !empty($blk['mentor_id']) ? (int) $blk['mentor_id'] : null,
            'action_id'                => $blk['action_id'] ?? null,
            'created_at'               => $blk['created_at'] ?? null,
            'updated_at'               => $blk['updated_at'] ?? null,
        ];
    }

    /**
     * Locate a task block by ID across dated `planner` blocks and `unscheduled` blocks.
     *
     * @return array{bucket:string,date:?string,index:int,block:array<string,mixed>}|null
     */
    protected function locateTaskInPlannerData(array $data, string $taskId, ?string $preferredDate = null): ?array {
        if ($preferredDate !== null && $preferredDate !== '' && !empty($data['planner'][$preferredDate]['blocks']) && is_array($data['planner'][$preferredDate]['blocks'])) {
            foreach ($data['planner'][$preferredDate]['blocks'] as $idx => $blk) {
                if (is_array($blk) && (string) ($blk['id'] ?? '') === $taskId) {
                    return [
                        'bucket' => 'planner',
                        'date'   => $preferredDate,
                        'index'  => (int) $idx,
                        'block'  => $blk,
                    ];
                }
            }
        }

        if (!empty($data['planner']) && is_array($data['planner'])) {
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $idx => $blk) {
                        if (is_array($blk) && (string) ($blk['id'] ?? '') === $taskId) {
                            return [
                                'bucket' => 'planner',
                                'date'   => (string) $dStr,
                                'index'  => (int) $idx,
                                'block'  => $blk,
                            ];
                        }
                    }
                }
            }
        }

        if (!empty($data['unscheduled']) && is_array($data['unscheduled'])) {
            foreach ($data['unscheduled'] as $idx => $blk) {
                if (is_array($blk) && (string) ($blk['id'] ?? '') === $taskId) {
                    return [
                        'bucket' => 'unscheduled',
                        'date'   => null,
                        'index'  => (int) $idx,
                        'block'  => $blk,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Create a task inside power_planner (scheduled on a date OR unscheduled).
     * Enforces deduplication, idempotent retry via action_id, and optional expected_revision check.
     */
    public function createTask(int $studentId, array $payload): array {
        $title = trim(sanitize_text_field($payload['title'] ?? ''));
        if (empty($title)) {
            throw new InvalidArgumentException('Task title is required.');
        }

        $expectedRevision = $this->extractExpectedRevision($payload);

        $isUnscheduled = !empty($payload['is_unscheduled'])
            || (($payload['schedule_mode'] ?? '') === 'unscheduled')
            || (array_key_exists('date', $payload) && $payload['date'] === null);
        $date = trim(sanitize_text_field((string) ($payload['date'] ?? '')));

        if (!$isUnscheduled) {
            if ($date === '') {
                $date = self::resolveStudentNow($studentId)->format('Y-m-d');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new InvalidArgumentException('Invalid scheduled date. Expected YYYY-MM-DD.');
            }
            $dateParts = explode('-', $date);
            if (!checkdate((int) $dateParts[1], (int) $dateParts[2], (int) $dateParts[0])) {
                throw new InvalidArgumentException('Invalid calendar date.');
            }
        } else {
            $date = '';
        }

        // Honest duration: support explicit untimed ("Duration needed") tasks without inventing workload
        $isUntimed = !empty($payload['is_untimed'])
            || (array_key_exists('duration', $payload) && ($payload['duration'] === null || $payload['duration'] === '' || (is_numeric($payload['duration']) && (int) $payload['duration'] === 0)));

        $duration = null;
        if (!$isUntimed) {
            $duration = array_key_exists('duration', $payload) ? (int) $payload['duration'] : 25;
            if ($duration < 5 || $duration > 480) {
                throw new InvalidArgumentException('Duration must be between 5 and 480 minutes.');
            }
        }

        $rawStartTime = isset($payload['start_time']) ? trim((string) $payload['start_time']) : '';
        $startTime = null;
        if ($rawStartTime !== '' && strtolower($rawStartTime) !== 'flexible') {
            $startTime = self::normalizeTimeHm($rawStartTime);
            if ($startTime === null) {
                throw new InvalidArgumentException('Invalid start_time. Expected HH:MM (24-hour).');
            }
        }
        if ($isUnscheduled) {
            $startTime = null;
        }

        $effectiveSlotTime = $startTime;
        if ($effectiveSlotTime === null && !$isUnscheduled && isset($payload['slot'])) {
            $effectiveSlotTime = self::normalizeTimeHm((string) $payload['slot']);
        }
        self::assertTimedBlockFitsWithinDay($effectiveSlotTime, $duration, $isUnscheduled, $isUntimed);

        $actionId = !empty($payload['action_id']) ? sanitize_text_field((string) $payload['action_id']) : null;
        $source = !empty($payload['source']) ? sanitize_text_field((string) $payload['source']) : 'external';
        $sourceId = !empty($payload['source_id']) ? (int) $payload['source_id'] : null;
        $sourceUrl = !empty($payload['source_url']) ? esc_url_raw($payload['source_url']) : null;
        if ($source === 'lesson' && $sourceId && empty($sourceUrl)) {
            $sourceUrl = '/dashboard/courses/lesson/' . $sourceId . '?return_to=plan';
        }

        $mentorFeedbackId = !empty($payload['mentor_feedback_id']) ? (int) $payload['mentor_feedback_id'] : null;
        $mentorFeedbackVersion = !empty($payload['mentor_feedback_version']) ? (int) $payload['mentor_feedback_version'] : null;
        $mentorProposalId = !empty($payload['mentor_proposal_id']) ? sanitize_text_field((string) $payload['mentor_proposal_id']) : null;
        $mentorProposalKey = !empty($payload['mentor_proposal_key']) ? sanitize_text_field((string) $payload['mentor_proposal_key']) : null;
        $mentorId = !empty($payload['mentor_id']) ? (int) $payload['mentor_id'] : null;

        // Build canonical task block & deterministic payload fingerprint before checking action_id idempotency
        $taskId = 'tsk_' . bin2hex(random_bytes(6));
        $now = wp_date('Y-m-d H:i:s');
        $dayName = $isUnscheduled ? null : date('l', strtotime($date));
        $chapter = trim(sanitize_text_field($payload['chapter'] ?? '')) ?: $title;
        $subtopic = trim(sanitize_text_field($payload['subtopic'] ?? ''));
        $subTopicId = (!empty($payload['sub_topic_id']) && is_numeric($payload['sub_topic_id'])) ? (int) $payload['sub_topic_id'] : null;
        $objective = trim(sanitize_textarea_field($payload['objective'] ?? ''));
        $priorityReason = trim(sanitize_textarea_field($payload['priority_reason'] ?? ''));
        $notes = trim(sanitize_textarea_field($payload['notes'] ?? ''));
        $scheduledDate = $isUnscheduled ? null : $date;

        $newBlock = [
            'id'                      => $taskId,
            'title'                   => $title,
            'subject'                 => sanitize_text_field($payload['subject'] ?? 'General'),
            'chapter'                 => $chapter,
            'chapter_key'             => !empty($payload['chapter_key']) ? sanitize_text_field((string) $payload['chapter_key']) : null,
            'topic_id'                => (!empty($payload['topic_id']) && is_numeric($payload['topic_id'])) ? (int) $payload['topic_id'] : null,
            'subtopic'                => $subtopic,
            'sub_topic_id'            => $subTopicId,
            'objective'               => $objective,
            'objective_version'       => 1,
            'task_type'               => sanitize_text_field($payload['task_type'] ?? ($source === 'lesson' ? 'Theory' : 'Study')),
            'scheduled_date'          => $scheduledDate,
            'day'                     => $dayName,
            'slot'                    => sanitize_text_field($payload['slot'] ?? ($startTime ?? 'Flexible')),
            'start_time'              => $startTime,
            'duration'                => $duration,
            'original_duration'       => $duration,
            'is_untimed'              => $isUntimed,
            'priority'                => sanitize_text_field($payload['priority'] ?? 'Medium'),
            'priority_reason'         => $priorityReason !== '' ? $priorityReason : null,
            'status'                  => 'Not Started',
            'outcome_state'           => null,
            'is_completed'            => false,
            'completion_criterion'    => sanitize_textarea_field($payload['completion_criterion'] ?? ''),
            'completion_note'         => '',
            'blocked_reason'          => '',
            'next_step'               => '',
            'completed_at'            => null,
            'completion_history'      => [],
            'notes'                   => $notes,
            'origin'                  => !empty($payload['origin']) ? sanitize_text_field((string) $payload['origin']) : null,
            'blueprint_task_id'       => !empty($payload['blueprint_task_id']) ? sanitize_text_field((string) $payload['blueprint_task_id']) : null,
            'blueprint_phase'         => !empty($payload['blueprint_phase']) ? sanitize_text_field((string) $payload['blueprint_phase']) : null,
            'source'                  => $source,
            'source_id'               => $sourceId,
            'source_url'              => $sourceUrl,
            'source_title'            => sanitize_text_field($payload['source_title'] ?? $title),
            'roadmap_priority_id'     => !empty($payload['roadmap_priority_id']) ? sanitize_text_field((string) $payload['roadmap_priority_id']) : null,
            'review_item_uid'         => !empty($payload['review_item_uid']) ? sanitize_text_field((string) $payload['review_item_uid']) : null,
            'weekly_review_proposal_id' => !empty($payload['weekly_review_proposal_id'])
                ? sanitize_text_field((string) $payload['weekly_review_proposal_id'])
                : (!empty($payload['review_item_uid']) ? sanitize_text_field((string) $payload['review_item_uid']) : null),
            'weekly_review_week_key'  => !empty($payload['weekly_review_week_key']) ? sanitize_text_field((string) $payload['weekly_review_week_key']) : null,
            'autopsy_entry_uid'       => !empty($payload['autopsy_entry_uid']) ? sanitize_text_field((string) $payload['autopsy_entry_uid']) : null,
            'is_autopsy_task'         => !empty($payload['is_autopsy_task']) || !empty($payload['autopsy_entry_uid']),
            'mentor_feedback_id'      => $mentorFeedbackId,
            'mentor_feedback_version' => $mentorFeedbackVersion,
            'mentor_proposal_id'      => $mentorProposalId,
            'mentor_proposal_key'     => $mentorProposalKey,
            'mentor_id'               => $mentorId,
            'action_id'               => $actionId,
            'created_at'              => $now,
            'updated_at'              => $now,
        ];
        $requestFingerprint = self::computeCreateFingerprintFromBlock($newBlock, $scheduledDate);
        if ($actionId !== null && $actionId !== '') {
            $newBlock['action_payload_hash'] = $requestFingerprint;
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        // 0. Global action_id idempotency & modified-draft lost-response detection across ALL dates and unscheduled tasks
        $existingActionOutcome = $this->resolveExistingActionIdCreate(
            $data,
            $currentRevision,
            $expectedRevision,
            $actionId,
            $requestFingerprint
        );
        if ($existingActionOutcome !== null) {
            return $existingActionOutcome;
        }

        // 1. Cross-date & unscheduled deduplication for mentor suggested next actions
        if ($mentorFeedbackId !== null && $mentorFeedbackId > 0) {
            $matchesMentorProposal = static function (array $existingBlock) use ($mentorFeedbackId, $mentorFeedbackVersion, $mentorProposalId): bool {
                if ((int) ($existingBlock['mentor_feedback_id'] ?? 0) !== $mentorFeedbackId) {
                    return false;
                }
                if ($mentorProposalId !== null && $mentorProposalId !== '') {
                    if ((string) ($existingBlock['mentor_proposal_id'] ?? '') !== $mentorProposalId) {
                        return false;
                    }
                    if ($mentorFeedbackVersion !== null && $mentorFeedbackVersion > 0 && !empty($existingBlock['mentor_feedback_version'])) {
                        return (int) $existingBlock['mentor_feedback_version'] === $mentorFeedbackVersion;
                    }
                    return true;
                }
                return empty($existingBlock['mentor_proposal_id']);
            };

            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $existingBlock) {
                        if (strtolower((string) ($existingBlock['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        if ($matchesMentorProposal($existingBlock)) {
                            return [
                                'success'         => true,
                                'task'            => $this->normalizeTaskBlock($existingBlock, (string) $dStr),
                                'already_existed' => true,
                                'revision'        => $currentRevision,
                                'message'         => 'Mentor suggested action is already scheduled.',
                            ];
                        }
                    }
                }
            }
            foreach ($data['unscheduled'] as $existingBlock) {
                if (is_array($existingBlock) && strtolower((string) ($existingBlock['status'] ?? '')) !== 'cancelled') {
                    if ($matchesMentorProposal($existingBlock)) {
                        return [
                            'success'         => true,
                            'task'            => $this->normalizeTaskBlock($existingBlock, null),
                            'already_existed' => true,
                            'revision'        => $currentRevision,
                            'message'         => 'Mentor suggested action is already in your unscheduled list.',
                        ];
                    }
                }
            }
        }

        // 1b. Double-click deduplication for identical lesson on identical date
        if (!$isUnscheduled && !empty($data['planner'][$date]['blocks']) && is_array($data['planner'][$date]['blocks'])) {
            foreach ($data['planner'][$date]['blocks'] as $existingBlock) {
                if ($source === 'lesson' && $sourceId && ($existingBlock['source_id'] ?? null) === $sourceId && ($existingBlock['source'] ?? null) === 'lesson' && $actionId) {
                    return [
                        'success'         => true,
                        'task'            => $this->normalizeTaskBlock($existingBlock, $date),
                        'already_existed' => true,
                        'revision'        => $currentRevision,
                        'message'         => 'Lesson is already scheduled for this date.',
                    ];
                }
            }
        }

        if ($isUnscheduled) {
            $data['unscheduled'][] = $newBlock;
        } else {
            if (!isset($data['planner'][$date])) {
                $data['planner'][$date] = [
                    'day'    => $dayName,
                    'blocks' => [],
                ];
            }
            if (!isset($data['planner'][$date]['blocks']) || !is_array($data['planner'][$date]['blocks'])) {
                $data['planner'][$date]['blocks'] = [];
            }
            $data['planner'][$date]['blocks'][] = $newBlock;
        }

        $normalizedCreated = $this->normalizeTaskBlock($newBlock, $isUnscheduled ? null : $date);
        if ($actionId !== null && $actionId !== '') {
            if (!isset($data['action_ledger']) || !is_array($data['action_ledger'])) {
                $data['action_ledger'] = [];
            }
            $data['action_ledger'][$actionId] = [
                'op'                  => 'create_task',
                'task_id'             => $taskId,
                'payload_hash'        => $requestFingerprint,
                'custom_payload_hash' => !empty($payload['action_payload_hash']) ? (string) $payload['action_payload_hash'] : null,
                'snapshot_after'      => $normalizedCreated,
                'created_at'          => $now,
            ];
            if (count($data['action_ledger']) > 200) {
                $data['action_ledger'] = array_slice($data['action_ledger'], -200, 200, true);
            }
        }

        try {
            $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        } catch (\CNM\Dashboard\Exceptions\StalePlannerConflictException $raceEx) {
            if ($actionId !== null && $actionId !== '') {
                [$freshData, $freshRevision] = $this->getPlannerState($studentId);
                $racedMatch = $this->resolveExistingActionIdCreate(
                    $freshData,
                    $freshRevision,
                    $expectedRevision,
                    $actionId,
                    $requestFingerprint
                );
                if ($racedMatch !== null) {
                    return $racedMatch;
                }
            }
            throw $raceEx;
        }

        return [
            'success'         => true,
            'task'            => $normalizedCreated,
            'already_existed' => false,
            'revision'        => $nextRevision,
            'message'         => $isUnscheduled ? 'Task added to unscheduled work.' : 'Task successfully scheduled.',
        ];
    }

    /**
     * Authoritative completion-reset provenance rule shared across Weekly Planner (`updateTask`)
     * and 90-Day Blueprint handoffs (`BlueprintReadModelService::publishToPlanner`).
     *
     * When a completed task's objective (`title` or `objective`) or `completion_criterion` changes,
     * the previous self-reported outcome is archived into `completion_history` and the task
     * resets to incomplete (`is_completed = false`, `status = 'Not Started'`), requiring fresh completion.
     *
     * @return array{block:array<string,mixed>,reset_completion:bool}
     */
    public static function applyCriterionChangeReset(
        array $targetBlock,
        string $newTitle,
        string $newCriterion,
        string $now,
        ?string $newObjective = null
    ): array {
        $isCompleted = !empty($targetBlock['is_completed'])
            || in_array(strtolower((string) ($targetBlock['status'] ?? '')), ['completed', 'done', 'complete'], true);
        $rawPriorOutcome = isset($targetBlock['outcome_state']) && is_string($targetBlock['outcome_state'])
            ? strtolower(trim($targetBlock['outcome_state']))
            : '';
        $hasPriorNonCompleteOutcome = !$isCompleted && in_array($rawPriorOutcome, ['partial', 'blocked', 'could_not_start'], true);
        $resetCompletion = false;

        $titleChanged = ($newTitle !== (string) ($targetBlock['title'] ?? ''));
        $criterionChanged = ($newCriterion !== (string) ($targetBlock['completion_criterion'] ?? ''));
        $objectiveChanged = ($newObjective !== null && $newObjective !== (string) ($targetBlock['objective'] ?? ''));

        if ($titleChanged || $criterionChanged || $objectiveChanged) {
            if ($isCompleted) {
                if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
                    $targetBlock['completion_history'] = [];
                }
                $targetBlock['completion_history'][] = [
                    'timestamp'                     => $targetBlock['completed_at'] ?? $now,
                    'recorded_at'                   => $targetBlock['recorded_at'] ?? ($targetBlock['completed_at'] ?? $now),
                    'study_date'                    => $targetBlock['completed_study_date'] ?? null,
                    'recorded_on_date'              => $targetBlock['completed_study_date'] ?? ($targetBlock['last_outcome_date'] ?? null),
                    'scheduled_date'                => $targetBlock['scheduled_date'] ?? null,
                    'action'                        => 'completed',
                    'outcome'                       => $targetBlock['completion_note'] ?? '',
                    'previous_title'                => $targetBlock['title'] ?? '',
                    'previous_objective'            => $targetBlock['objective'] ?? '',
                    'previous_criterion'            => $targetBlock['completion_criterion'] ?? '',
                    'confirmed'                     => true,
                    'self_reported'                 => true,
                ];
                $targetBlock['completion_history'][] = [
                    'timestamp'                     => $now,
                    'action'                        => 'criterion_modified_reopened',
                    'previous_completed_study_date' => $targetBlock['completed_study_date'] ?? null,
                    'note'                          => 'Objective or completion condition updated; fresh completion required.',
                ];

                $targetBlock['is_completed'] = false;
                $targetBlock['status'] = 'Not Started';
                $targetBlock['outcome_state'] = null;
                $targetBlock['completed_at'] = null;
                $targetBlock['completed_study_date'] = null;
                $targetBlock['completion_note'] = '';
                $targetBlock['blocked_reason'] = '';
                $targetBlock['next_step'] = '';
                $targetBlock['objective_version'] = max(1, (int) ($targetBlock['objective_version'] ?? 1)) + 1;
                $resetCompletion = true;
            } elseif ($hasPriorNonCompleteOutcome) {
                if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
                    $targetBlock['completion_history'] = [];
                }
                $targetBlock['completion_history'][] = [
                    'timestamp'                 => $now,
                    'action'                    => 'criterion_modified_reopened',
                    'previous_outcome_state'    => $rawPriorOutcome,
                    'outcome'                   => $targetBlock['completion_note'] ?? '',
                    'previous_title'            => $targetBlock['title'] ?? '',
                    'previous_objective'        => $targetBlock['objective'] ?? '',
                    'previous_criterion'        => $targetBlock['completion_criterion'] ?? '',
                    'previous_blocked_reason'   => $targetBlock['blocked_reason'] ?? '',
                    'previous_next_step'        => $targetBlock['next_step'] ?? '',
                    'completed_effort_minutes'  => (int) ($targetBlock['completed_effort_minutes'] ?? 0),
                    'note'                      => 'Objective or completion condition updated; earlier outcome preserved in history.',
                    'self_reported'             => true,
                ];

                $targetBlock['status'] = 'Not Started';
                $targetBlock['outcome_state'] = null;
                $targetBlock['completion_note'] = '';
                $targetBlock['blocked_reason'] = '';
                $targetBlock['next_step'] = '';
                $targetBlock['objective_version'] = max(1, (int) ($targetBlock['objective_version'] ?? 1)) + 1;
                $resetCompletion = true;
            }
        }

        return [
            'block'            => $targetBlock,
            'reset_completion' => $resetCompletion,
        ];
    }

    /**
     * Edit, reschedule, or move a task (including between dated slots and unscheduled tray).
     * If a completed task's title, objective, or completion criterion changes,
     * retains previous outcome in history and requires fresh completion.
     */
    public function updateTask(int $studentId, array $payload): array {
        $taskId = sanitize_text_field($payload['task_id'] ?? '');
        if (empty($taskId)) {
            throw new InvalidArgumentException('Missing task_id.');
        }

        $expectedRevision = $this->extractExpectedRevision($payload);
        $actionId = !empty($payload['action_id']) ? sanitize_text_field((string) $payload['action_id']) : null;
        $customPayloadHash = !empty($payload['action_payload_hash']) ? sanitize_text_field((string) $payload['action_payload_hash']) : null;
        $requestFingerprint = self::computeUpdateFingerprintFromPayload($taskId, $payload);

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        if ($actionId !== null && $actionId !== '') {
            $existingUpdateOutcome = $this->resolveExistingActionIdUpdate(
                $data,
                $currentRevision,
                $expectedRevision,
                $actionId,
                $taskId,
                $requestFingerprint,
                $customPayloadHash
            );
            if ($existingUpdateOutcome !== null) {
                return $existingUpdateOutcome;
            }
        }

        $preferredDate = !empty($payload['current_date'])
            ? sanitize_text_field((string) $payload['current_date'])
            : (!empty($payload['date']) ? sanitize_text_field((string) $payload['date']) : null);

        $located = $this->locateTaskInPlannerData($data, $taskId, $preferredDate);
        if ($located === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        $foundBucket = $located['bucket']; // 'planner' | 'unscheduled'
        $foundDate = $located['date'];
        $foundIndex = $located['index'];
        $targetBlock = $located['block'];

        $now = wp_date('Y-m-d H:i:s');
        $newTitle = isset($payload['title']) ? trim(sanitize_text_field((string) $payload['title'])) : (string) ($targetBlock['title'] ?? '');
        if ($newTitle === '') {
            throw new InvalidArgumentException('Task title cannot be empty.');
        }
        $newCriterion = isset($payload['completion_criterion'])
            ? trim(sanitize_textarea_field((string) $payload['completion_criterion']))
            : (string) ($targetBlock['completion_criterion'] ?? '');
        $newObjective = array_key_exists('objective', $payload)
            ? trim(sanitize_textarea_field((string) ($payload['objective'] ?? '')))
            : null;

        // If completed task's title, objective, or completion criterion changed, reset completion and log history
        $resetOutcome = self::applyCriterionChangeReset($targetBlock, $newTitle, $newCriterion, $now, $newObjective);
        $targetBlock = $resetOutcome['block'];
        $resetCompletion = $resetOutcome['reset_completion'];

        $isBlueprintBlock = (!empty($targetBlock['origin']) && $targetBlock['origin'] === 'blueprint')
            || !empty($targetBlock['blueprint_task_id']);

        // Apply field updates while preserving canonical ID, Blueprint provenance, and history
        if (isset($payload['title'])) {
            $prevTitle = (string) ($targetBlock['title'] ?? '');
            $targetBlock['title'] = $newTitle;
            if (!array_key_exists('chapter', $payload) && !$isBlueprintBlock && ((string) ($targetBlock['chapter'] ?? '') === '' || (string) ($targetBlock['chapter'] ?? '') === $prevTitle)) {
                $targetBlock['chapter'] = $newTitle;
            }
        }
        if (array_key_exists('chapter', $payload)) {
            $chapVal = trim(sanitize_text_field((string) ($payload['chapter'] ?? '')));
            if ($chapVal !== '') {
                $targetBlock['chapter'] = $chapVal;
            }
        }
        if (array_key_exists('subtopic', $payload)) {
            $targetBlock['subtopic'] = trim(sanitize_text_field((string) ($payload['subtopic'] ?? '')));
        }
        if (array_key_exists('sub_topic_id', $payload)) {
            $targetBlock['sub_topic_id'] = (!empty($payload['sub_topic_id']) && is_numeric($payload['sub_topic_id'])) ? (int) $payload['sub_topic_id'] : null;
        }
        if ($newObjective !== null) {
            $targetBlock['objective'] = $newObjective;
        }
        if (isset($payload['subject'])) {
            $targetBlock['subject'] = sanitize_text_field((string) $payload['subject']);
        }
        if (isset($payload['task_type'])) {
            $ttVal = trim(sanitize_text_field((string) $payload['task_type']));
            if ($ttVal !== '') {
                $targetBlock['task_type'] = $ttVal;
            }
        }

        // Duration / untimed handling
        if (array_key_exists('is_untimed', $payload) && !empty($payload['is_untimed'])) {
            $targetBlock['duration'] = null;
            $targetBlock['is_untimed'] = true;
            if (($targetBlock['outcome_state'] ?? null) !== 'partial' || $resetCompletion) {
                $targetBlock['original_duration'] = null;
            }
            $targetBlock['remaining_effort_minutes'] = null;
        } elseif (array_key_exists('duration', $payload)) {
            $rawDur = $payload['duration'];
            if ($rawDur === null || $rawDur === '' || (is_numeric($rawDur) && (int) $rawDur === 0)) {
                $targetBlock['duration'] = null;
                $targetBlock['is_untimed'] = true;
                if (($targetBlock['outcome_state'] ?? null) !== 'partial' || $resetCompletion) {
                    $targetBlock['original_duration'] = null;
                }
                $targetBlock['remaining_effort_minutes'] = null;
            } else {
                $dur = (int) $rawDur;
                if ($dur < 5 || $dur > 480) {
                    throw new InvalidArgumentException('Duration must be between 5 and 480 minutes.');
                }
                $targetBlock['duration'] = $dur;
                $targetBlock['is_untimed'] = false;
                if (($targetBlock['outcome_state'] ?? null) !== 'partial' || $resetCompletion) {
                    $targetBlock['original_duration'] = $dur;
                } else {
                    $targetBlock['remaining_effort_minutes'] = $dur;
                }
            }
        }

        // Start time / flexible timing handling
        if (array_key_exists('start_time', $payload)) {
            $rawSt = $payload['start_time'];
            if ($rawSt === null || trim((string) $rawSt) === '' || strtolower(trim((string) $rawSt)) === 'flexible') {
                $targetBlock['start_time'] = null;
                if (!isset($payload['slot']) && self::normalizeTimeHm((string) ($targetBlock['slot'] ?? '')) !== null) {
                    $targetBlock['slot'] = 'Flexible';
                }
            } else {
                $normSt = self::normalizeTimeHm((string) $rawSt);
                if ($normSt === null) {
                    throw new InvalidArgumentException('Invalid start_time. Expected HH:MM (24-hour).');
                }
                $targetBlock['start_time'] = $normSt;
                if (!isset($payload['slot'])) {
                    $targetBlock['slot'] = $normSt;
                }
            }
        }
        if (isset($payload['slot'])) {
            $slotVal = trim(sanitize_text_field((string) $payload['slot']));
            if ($slotVal !== '') {
                $targetBlock['slot'] = $slotVal;
            }
        }
        if (isset($payload['priority'])) {
            $prioVal = trim(sanitize_text_field((string) $payload['priority']));
            if ($prioVal !== '') {
                $targetBlock['priority'] = $prioVal;
            }
        }
        if (array_key_exists('priority_reason', $payload)) {
            $prVal = trim(sanitize_textarea_field((string) ($payload['priority_reason'] ?? '')));
            $targetBlock['priority_reason'] = $prVal !== '' ? $prVal : null;
        }
        if (isset($payload['notes'])) {
            $targetBlock['notes'] = sanitize_textarea_field((string) $payload['notes']);
        }
        if (isset($payload['completion_criterion'])) {
            $targetBlock['completion_criterion'] = $newCriterion;
        }
        if (array_key_exists('roadmap_priority_id', $payload)) {
            $targetBlock['roadmap_priority_id'] = !empty($payload['roadmap_priority_id']) ? sanitize_text_field((string) $payload['roadmap_priority_id']) : null;
        }
        if (array_key_exists('source_id', $payload) && !empty($payload['source_id'])) {
            $targetBlock['source_id'] = (int) $payload['source_id'];
        }
        if (array_key_exists('source_url', $payload) && !empty($payload['source_url'])) {
            $targetBlock['source_url'] = esc_url_raw((string) $payload['source_url']);
        }
        $targetBlock['updated_at'] = $now;

        // Destination placement: unscheduled vs dated
        $moveToUnscheduled = !empty($payload['move_to_unscheduled'])
            || !empty($payload['is_unscheduled'])
            || (($payload['schedule_mode'] ?? '') === 'unscheduled');

        $requestedNewDate = !empty($payload['new_date'])
            ? trim(sanitize_text_field((string) $payload['new_date']))
            : (!empty($payload['target_date'])
                ? trim(sanitize_text_field((string) $payload['target_date']))
                : (!empty($payload['date']) && $foundBucket === 'unscheduled'
                    ? trim(sanitize_text_field((string) $payload['date']))
                    : ($foundDate ?? '')));

        if ($moveToUnscheduled) {
            // Remove from old bucket and place in unscheduled without duplicating
            if ($foundBucket === 'planner' && $foundDate !== null) {
                array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
            } else {
                array_splice($data['unscheduled'], $foundIndex, 1);
            }
            $targetBlock['scheduled_date'] = null;
            $targetBlock['day'] = null;
            $targetBlock['start_time'] = null;
            if (self::normalizeTimeHm((string) ($targetBlock['slot'] ?? '')) !== null) {
                $targetBlock['slot'] = 'Flexible';
            }
            // Deduplicate by id in unscheduled just in case
            $data['unscheduled'] = array_values(array_filter(
                $data['unscheduled'],
                static fn($b) => !is_array($b) || (string) ($b['id'] ?? '') !== $taskId
            ));
            $data['unscheduled'][] = $targetBlock;
            $effectiveDate = null;
        } else {
            if ($requestedNewDate === '' && $foundBucket === 'unscheduled') {
                // Staying unscheduled while editing metadata
                $targetBlock['scheduled_date'] = null;
                $targetBlock['day'] = null;
                $data['unscheduled'][$foundIndex] = $targetBlock;
                $effectiveDate = null;
            } else {
                $targetDate = ($requestedNewDate !== '') ? $requestedNewDate : (string) $foundDate;
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
                    throw new InvalidArgumentException('Invalid scheduled date. Expected YYYY-MM-DD.');
                }
                $dp = explode('-', $targetDate);
                if (!checkdate((int) $dp[1], (int) $dp[2], (int) $dp[0])) {
                    throw new InvalidArgumentException('Invalid calendar date.');
                }

                $effectiveIsUntimed = !empty($targetBlock['is_untimed'])
                    || !isset($targetBlock['duration'])
                    || $targetBlock['duration'] === ''
                    || $targetBlock['duration'] === null
                    || !is_numeric($targetBlock['duration'])
                    || (int) $targetBlock['duration'] <= 0;
                $effectiveDuration = $effectiveIsUntimed ? null : (int) $targetBlock['duration'];
                $effectiveStartTime = self::normalizeTimeHm(isset($targetBlock['start_time']) ? (string) $targetBlock['start_time'] : null);
                if ($effectiveStartTime === null && isset($targetBlock['slot'])) {
                    $effectiveStartTime = self::normalizeTimeHm((string) $targetBlock['slot']);
                }
                self::assertTimedBlockFitsWithinDay($effectiveStartTime, $effectiveDuration, false, $effectiveIsUntimed);

                $targetBlock['scheduled_date'] = $targetDate;
                $targetBlock['day'] = date('l', strtotime($targetDate));

                if ($foundBucket === 'unscheduled') {
                    array_splice($data['unscheduled'], $foundIndex, 1);
                    if (!isset($data['planner'][$targetDate]) || !is_array($data['planner'][$targetDate])) {
                        $data['planner'][$targetDate] = ['day' => $targetBlock['day'], 'blocks' => []];
                    }
                    if (!isset($data['planner'][$targetDate]['blocks']) || !is_array($data['planner'][$targetDate]['blocks'])) {
                        $data['planner'][$targetDate]['blocks'] = [];
                    }
                    $data['planner'][$targetDate]['blocks'] = array_values(array_filter(
                        $data['planner'][$targetDate]['blocks'],
                        static fn($b) => !is_array($b) || (string) ($b['id'] ?? '') !== $taskId
                    ));
                    $data['planner'][$targetDate]['blocks'][] = $targetBlock;
                } elseif ($targetDate !== $foundDate) {
                    array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
                    if (!isset($data['planner'][$targetDate]) || !is_array($data['planner'][$targetDate])) {
                        $data['planner'][$targetDate] = ['day' => $targetBlock['day'], 'blocks' => []];
                    }
                    if (!isset($data['planner'][$targetDate]['blocks']) || !is_array($data['planner'][$targetDate]['blocks'])) {
                        $data['planner'][$targetDate]['blocks'] = [];
                    }
                    $data['planner'][$targetDate]['blocks'] = array_values(array_filter(
                        $data['planner'][$targetDate]['blocks'],
                        static fn($b) => !is_array($b) || (string) ($b['id'] ?? '') !== $taskId
                    ));
                    $data['planner'][$targetDate]['blocks'][] = $targetBlock;
                } else {
                    $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
                }
                $effectiveDate = $targetDate;
            }
        }

        $normalizedUpdated = $this->normalizeTaskBlock($targetBlock, $effectiveDate);
        if ($actionId !== null && $actionId !== '') {
            if (!isset($data['action_ledger']) || !is_array($data['action_ledger'])) {
                $data['action_ledger'] = [];
            }
            $data['action_ledger'][$actionId] = [
                'op'                  => 'update_task',
                'task_id'             => $taskId,
                'payload_hash'        => $requestFingerprint,
                'custom_payload_hash' => $customPayloadHash,
                'reset_completion'    => $resetCompletion,
                'snapshot_after'      => $normalizedUpdated,
                'updated_at'          => $now,
            ];
            if (count($data['action_ledger']) > 200) {
                $data['action_ledger'] = array_slice($data['action_ledger'], -200, 200, true);
            }
        }

        try {
            $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        } catch (\CNM\Dashboard\Exceptions\StalePlannerConflictException $raceEx) {
            if ($actionId !== null && $actionId !== '') {
                [$freshData, $freshRevision] = $this->getPlannerState($studentId);
                $racedMatch = $this->resolveExistingActionIdUpdate(
                    $freshData,
                    $freshRevision,
                    $expectedRevision,
                    $actionId,
                    $taskId,
                    $requestFingerprint,
                    $customPayloadHash
                );
                if ($racedMatch !== null) {
                    return $racedMatch;
                }
            }
            throw $raceEx;
        }

        if ($resetCompletion) {
            $this->refreshPersistedStreakSafe($studentId);
        }

        return [
            'success'          => true,
            'task'             => $normalizedUpdated,
            'already_updated'  => false,
            'reset_completion' => $resetCompletion,
            'revision'         => $nextRevision,
            'message'          => $resetCompletion
                ? 'Task updated. Objective or completion criterion changed: fresh completion is required.'
                : ($moveToUnscheduled ? 'Task returned to unscheduled work.' : 'Task updated successfully.'),
        ];
    }

    /**
     * Record honest self-reported task completion.
     * Separates scheduled date (`$foundDate`), actual recording timestamp (`recorded_at`),
     * and actual study/completion date (`study_date` / `completed_study_date` in student timezone).
     */
    public function recordCompletion(int $studentId, string $taskId, string $date, string $note, bool $confirmedCondition, ?int $expectedRevision = null): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $located = $this->locateTaskInPlannerData($data, $taskId, $date !== '' ? $date : null);
        if ($located === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        $foundBucket = $located['bucket'];
        $foundDate = $located['date'];
        $foundIndex = $located['index'];
        $targetBlock = $located['block'];

        $studentNow = $this->resolveStudentNow($studentId);
        $todayStr = $studentNow->format('Y-m-d');
        $recordedAtIso = $studentNow->format(DATE_ATOM);
        $now = $studentNow->format('Y-m-d H:i:s');
        $cleanNote = sanitize_textarea_field($note);

        $targetBlock['is_completed'] = true;
        $targetBlock['status'] = 'Completed';
        $targetBlock['outcome_state'] = 'completed';
        $targetBlock['completed_at'] = $now;
        $targetBlock['completed_study_date'] = $todayStr;
        $targetBlock['recorded_at'] = $recordedAtIso;
        $targetBlock['last_outcome_at'] = $now;
        $targetBlock['last_outcome_date'] = $todayStr;
        $targetBlock['completion_note'] = $cleanNote;
        $targetBlock['remaining_effort_minutes'] = 0;
        $targetBlock['blocked_reason'] = '';
        $targetBlock['updated_at'] = $now;

        if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
            $targetBlock['completion_history'] = [];
        }
        $targetBlock['completion_history'][] = [
            'entry_id'            => 'cmp_' . bin2hex(random_bytes(6)),
            'timestamp'           => $now,
            'recorded_at'         => $recordedAtIso,
            'scheduled_date'      => $foundDate,
            'study_date'          => $todayStr,
            'recorded_on_date'    => $todayStr,
            'action'              => 'completed',
            'outcome'             => $cleanNote,
            'confirmed_condition' => $confirmedCondition,
            'criterion'           => $targetBlock['completion_criterion'] ?? '',
            'self_reported'       => true,
        ];

        if ($foundBucket === 'planner' && $foundDate !== null) {
            $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
        } else {
            $data['unscheduled'][$foundIndex] = $targetBlock;
        }

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        $this->refreshPersistedStreakSafe($studentId);

        return [
            'success'  => true,
            'task'     => $this->normalizeTaskBlock($targetBlock, $foundDate),
            'revision' => $nextRevision,
            'message'  => 'Self-reported completion recorded successfully.',
        ];
    }

    /**
     * Resolve and validate the explicit study/completion date (`study_date`) for an outcome report.
     * Never derives `study_date` from task scheduled placement (`$foundDate`) or implicit `view_date`.
     * Defaults strictly to the student's current calendar date (`$todayStr`) when omitted.
     *
     * @param array<string, mixed> $payload
     * @return array{explicit:?string,resolved:string}
     */
    protected function resolveExplicitOutcomeStudyDate(array $payload, string $todayStr): array {
        $rawExplicit = '';
        if (array_key_exists('study_date', $payload) && $payload['study_date'] !== null) {
            $rawExplicit = trim(sanitize_text_field((string) $payload['study_date']));
        } elseif (array_key_exists('recorded_on_date', $payload) && $payload['recorded_on_date'] !== null) {
            $rawExplicit = trim(sanitize_text_field((string) $payload['recorded_on_date']));
        }

        if ($rawExplicit === '') {
            return [
                'explicit' => null,
                'resolved' => $todayStr,
            ];
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawExplicit)) {
            throw new InvalidArgumentException('Invalid study_date. Expected YYYY-MM-DD.');
        }
        $parts = explode('-', $rawExplicit);
        if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            throw new InvalidArgumentException('Invalid calendar date for study_date.');
        }
        if ($rawExplicit > $todayStr) {
            throw new InvalidArgumentException("Study date ({$rawExplicit}) cannot be in the future relative to student today ({$todayStr}).");
        }

        return [
            'explicit' => $rawExplicit,
            'resolved' => $rawExplicit,
        ];
    }

    /**
     * Compute a deterministic SHA-256 fingerprint for a `recordMissionOutcome` mutation
     * so unchanged lost-response retries replay idempotently while modified drafts trigger HTTP 409 reconciliation.
     *
     * @param array<string, mixed> $normalizedOutcomePayload
     */
    public static function computeOutcomeActionFingerprint(array $normalizedOutcomePayload): string {
        return hash('sha256', (string) wp_json_encode($normalizedOutcomePayload));
    }

    /**
     * Capture an immutable snapshot of a mission's objective version and completion evidence
     * at the exact moment a completion action is committed.
     *
     * @param array<string, mixed> $taskSnapshot
     * @return array<string, mixed>
     */
    protected function buildImmutableCompletionEvidence(
        array $taskSnapshot,
        string $taskId,
        int $objectiveVersion,
        ?string $scheduledDate,
        string $studyDate,
        string $completedAtSql,
        string $recordedAtIso,
        string $completionNote,
        bool $confirmedCondition,
        ?int $manualReportedMinutes
    ): array {
        return [
            'id'                      => $taskId,
            'task_id'                 => $taskId,
            'objective_version'       => max(1, $objectiveVersion),
            'title'                   => (string) ($taskSnapshot['title'] ?? 'Study Mission'),
            'subject'                 => (string) ($taskSnapshot['subject'] ?? 'General'),
            'chapter'                 => (string) ($taskSnapshot['chapter'] ?? ''),
            'subtopic'                => (string) ($taskSnapshot['subtopic'] ?? ''),
            'objective'               => (string) ($taskSnapshot['objective'] ?? ''),
            'completion_criterion'    => trim((string) ($taskSnapshot['completion_criterion'] ?? '')),
            'confirmed_condition'     => $confirmedCondition,
            'completion_note'         => $completionNote,
            'scheduled_date'          => $scheduledDate,
            'study_date'              => $studyDate,
            'completed_at'            => $completedAtSql,
            'recorded_at'             => $recordedAtIso,
            'manual_reported_minutes' => $manualReportedMinutes,
        ];
    }

    /**
     * Mark committed completion actions for a specific `(task_id, objective_version)` as retracted
     * when that same objective version is reopened or overwritten by a non-complete outcome.
     * Advancing to a new `objective_version` via objective/criterion edit deliberately does NOT
     * invalidate prior versions so genuinely missing rewards for an archived valid completion remain recoverable.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $targetBlock
     */
    protected function invalidateCompletionActionsForTaskVersion(
        array &$data,
        array &$targetBlock,
        string $taskId,
        int $objectiveVersion,
        string $reason
    ): void {
        if (isset($data['action_ledger']) && is_array($data['action_ledger'])) {
            foreach ($data['action_ledger'] as &$entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if (
                    ($entry['kind'] ?? 'create') === 'outcome'
                    && (string) ($entry['task_id'] ?? '') === $taskId
                    && (($entry['outcome'] ?? 'completed') === 'completed')
                    && max(1, (int) ($entry['objective_version'] ?? 1)) === $objectiveVersion
                ) {
                    $entry['completion_valid'] = false;
                    $entry['retracted_reason'] = $reason;
                }
            }
            unset($entry);
        }

        if (isset($targetBlock['completion_history']) && is_array($targetBlock['completion_history'])) {
            foreach ($targetBlock['completion_history'] as &$hEntry) {
                if (!is_array($hEntry)) {
                    continue;
                }
                if (
                    (($hEntry['action'] ?? '') === 'completed')
                    && max(1, (int) ($hEntry['objective_version'] ?? 1)) === $objectiveVersion
                ) {
                    $hEntry['completion_valid'] = false;
                    $hEntry['retracted_reason'] = $reason;
                }
            }
            unset($hEntry);
        }
    }

    /**
     * Locate a previously committed outcome action record in `action_ledger`, falling back to
     * `completion_history` if the 200-entry `action_ledger` ring buffer rotated past `$actionId`.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $located
     * @return array<string, mixed>|null
     */
    protected function findCommittedOutcomeActionRecord(
        array $data,
        ?array $located,
        string $taskId,
        string $actionId
    ): ?array {
        if ($actionId === '') {
            return null;
        }

        $matchedHistoryRow = null;
        if ($located !== null && is_array($located['block']['completion_history'] ?? null)) {
            $history = $located['block']['completion_history'];
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hRow = $history[$i];
                if (is_array($hRow) && (string) ($hRow['action_id'] ?? '') === $actionId) {
                    $matchedHistoryRow = $hRow;
                    break;
                }
            }
        }

        if (!empty($data['action_ledger'][$actionId]) && is_array($data['action_ledger'][$actionId])) {
            $ledgerEntry = $data['action_ledger'][$actionId];
            if (($ledgerEntry['kind'] ?? 'create') === 'outcome' && (string) ($ledgerEntry['task_id'] ?? '') === $taskId) {
                if ($matchedHistoryRow !== null) {
                    if (($matchedHistoryRow['completion_valid'] ?? true) === false) {
                        $ledgerEntry['completion_valid'] = false;
                    }
                    if (empty($ledgerEntry['outcome']) && !empty($matchedHistoryRow['action'])) {
                        $ledgerEntry['outcome'] = (string) $matchedHistoryRow['action'];
                    }
                    if (empty($ledgerEntry['objective_version']) && !empty($matchedHistoryRow['objective_version'])) {
                        $ledgerEntry['objective_version'] = max(1, (int) $matchedHistoryRow['objective_version']);
                    }
                    if (empty($ledgerEntry['completion_evidence']) && is_array($matchedHistoryRow['completion_evidence'] ?? null)) {
                        $ledgerEntry['completion_evidence'] = $matchedHistoryRow['completion_evidence'];
                    }
                }
                return $ledgerEntry;
            }
        }

        if ($matchedHistoryRow !== null && !empty($matchedHistoryRow['payload_hash'])) {
            return [
                'kind'                => 'outcome',
                'outcome'             => (string) ($matchedHistoryRow['action'] ?? ''),
                'task_id'             => $taskId,
                'objective_version'   => isset($matchedHistoryRow['objective_version'])
                    ? max(1, (int) $matchedHistoryRow['objective_version'])
                    : null,
                'payload_hash'        => (string) $matchedHistoryRow['payload_hash'],
                'study_date'          => (string) ($matchedHistoryRow['study_date'] ?? ($matchedHistoryRow['recorded_on_date'] ?? '')),
                'recorded_at'         => (string) ($matchedHistoryRow['recorded_at'] ?? ($matchedHistoryRow['timestamp'] ?? '')),
                'created_at'          => (string) ($matchedHistoryRow['timestamp'] ?? ''),
                'completion_valid'    => ($matchedHistoryRow['completion_valid'] ?? true) !== false,
                'completion_evidence' => is_array($matchedHistoryRow['completion_evidence'] ?? null)
                    ? $matchedHistoryRow['completion_evidence']
                    : null,
            ];
        }

        return null;
    }

    /**
     * Resolve the immutable completion evidence strictly bound to a committed completion action.
     * Never derives objective version, title, objective, or criterion from a subsequently modified task block.
     *
     * @param array<string, mixed> $replayRecord
     * @param array<string, mixed>|null $located
     * @return array<string, mixed>|null
     */
    protected function extractBoundCompletionEvidenceForReplay(
        array $replayRecord,
        ?array $located,
        string $taskId,
        string $actionId
    ): ?array {
        if (is_array($replayRecord['completion_evidence'] ?? null) && !empty($replayRecord['completion_evidence'])) {
            $ev = $replayRecord['completion_evidence'];
            $ev['id'] = $taskId;
            $ev['task_id'] = $taskId;
            $ev['objective_version'] = max(1, (int) ($ev['objective_version'] ?? ($replayRecord['objective_version'] ?? 1)));
            return $ev;
        }

        // Defensive legacy fallback for pre-repair ledger rows that lacked `completion_evidence`:
        // reconstruct strictly from historical entries without ever reading changed live fields.
        if ($located === null || !is_array($located['block']['completion_history'] ?? null)) {
            return null;
        }

        $block = $located['block'];
        $history = array_values($block['completion_history']);
        $hitIdx = null;
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $hRow = $history[$i];
            if (is_array($hRow) && (string) ($hRow['action_id'] ?? '') === $actionId && (($hRow['action'] ?? '') === 'completed')) {
                $hitIdx = $i;
                break;
            }
        }
        if ($hitIdx === null) {
            return null;
        }

        $matchedRow = $history[$hitIdx];
        if (is_array($matchedRow['completion_evidence'] ?? null) && !empty($matchedRow['completion_evidence'])) {
            $ev = $matchedRow['completion_evidence'];
            $ev['id'] = $taskId;
            $ev['task_id'] = $taskId;
            $ev['objective_version'] = max(1, (int) ($ev['objective_version'] ?? ($replayRecord['objective_version'] ?? 1)));
            return $ev;
        }

        $subsequentResets = 0;
        $firstResetArchiveRow = null;
        $retractedBeforeFirstReset = false;
        for ($j = $hitIdx + 1, $total = count($history); $j < $total; $j++) {
            $afterRow = $history[$j];
            if (!is_array($afterRow)) {
                continue;
            }
            $afterAction = (string) ($afterRow['action'] ?? '');
            if ($afterAction === 'criterion_modified_reopened') {
                if ($subsequentResets === 0 && $j > $hitIdx && is_array($history[$j - 1] ?? null) && array_key_exists('previous_title', $history[$j - 1])) {
                    $firstResetArchiveRow = $history[$j - 1];
                }
                $subsequentResets++;
            } elseif ($subsequentResets === 0 && in_array($afterAction, ['reopened', 'partial', 'blocked', 'could_not_start'], true)) {
                $retractedBeforeFirstReset = true;
            }
        }

        if ($retractedBeforeFirstReset) {
            return null;
        }

        $liveObjVer = max(1, (int) ($block['objective_version'] ?? 1));
        $inferredObjVer = isset($replayRecord['objective_version'])
            ? max(1, (int) $replayRecord['objective_version'])
            : max(1, $liveObjVer - $subsequentResets);

        $studyDate = (string) ($matchedRow['study_date'] ?? ($matchedRow['recorded_on_date'] ?? ($replayRecord['study_date'] ?? '')));
        $completedAt = (string) ($matchedRow['timestamp'] ?? ($replayRecord['created_at'] ?? ''));
        $recordedAt = (string) ($matchedRow['recorded_at'] ?? ($replayRecord['recorded_at'] ?? $completedAt));
        $schedDate = isset($matchedRow['scheduled_date']) ? (string) $matchedRow['scheduled_date'] : ($located['date'] ?? null);
        $note = (string) ($matchedRow['outcome'] ?? '');
        $confirmed = array_key_exists('confirmed_condition', $matchedRow) ? (bool) $matchedRow['confirmed_condition'] : true;
        $manualMins = (isset($matchedRow['manual_reported_minutes']) && is_numeric($matchedRow['manual_reported_minutes']))
            ? (int) $matchedRow['manual_reported_minutes']
            : null;

        if ($subsequentResets > 0 || $inferredObjVer !== $liveObjVer) {
            if ($firstResetArchiveRow === null) {
                return null;
            }
            return $this->buildImmutableCompletionEvidence(
                [
                    'title'                => (string) ($firstResetArchiveRow['previous_title'] ?? 'Study Mission'),
                    'subject'              => (string) ($block['subject'] ?? 'General'),
                    'chapter'              => '',
                    'subtopic'             => '',
                    'objective'            => (string) ($firstResetArchiveRow['previous_objective'] ?? ''),
                    'completion_criterion' => (string) ($matchedRow['criterion'] ?? ($firstResetArchiveRow['previous_criterion'] ?? '')),
                ],
                $taskId,
                $inferredObjVer,
                $schedDate,
                $studyDate,
                $completedAt,
                $recordedAt,
                $note,
                $confirmed,
                $manualMins
            );
        }

        $isStillCompleted = !empty($block['is_completed'])
            || in_array(strtolower((string) ($block['status'] ?? '')), ['completed', 'done', 'complete'], true);
        if (!$isStillCompleted) {
            return null;
        }

        $normLive = $this->normalizeTaskBlock($block, $located['date']);
        $normLive['completion_criterion'] = (string) ($matchedRow['criterion'] ?? ($normLive['completion_criterion'] ?? ''));
        return $this->buildImmutableCompletionEvidence(
            $normLive,
            $taskId,
            $inferredObjVer,
            $schedDate,
            $studyDate,
            $completedAt,
            $recordedAt,
            $note,
            $confirmed,
            $manualMins
        );
    }

    /**
     * Determine whether a replayed completion action remains eligible to recover genuinely missing rewards
     * for its bound `(task_id, objective_version)`.
     *
     * Eligible when:
     * - Bound immutable completion evidence is present and was not retracted (`completion_valid !== false`);
     * - The canonical task exists and is not `Cancelled`; and
     * - Either the task is still completed on that exact bound `objective_version`, OR the task later advanced
     *   to a newer `objective_version` via objective/criterion edit (leaving the bound version as a valid
     *   historical completion in `completion_history`).
     *
     * @param array<string, mixed> $replayRecord
     * @param array<string, mixed>|null $located
     * @param array<string, mixed>|null $boundEvidence
     */
    protected function isCommittedCompletionEligibleForRewardRecovery(
        array $replayRecord,
        ?array $located,
        ?array $boundEvidence
    ): bool {
        if ($boundEvidence === null || $located === null || !is_array($located['block'] ?? null)) {
            return false;
        }
        if (($replayRecord['completion_valid'] ?? true) === false) {
            return false;
        }

        $block = $located['block'];
        if (strtolower(trim((string) ($block['status'] ?? ''))) === 'cancelled') {
            return false;
        }

        $boundObjVer = max(1, (int) ($boundEvidence['objective_version'] ?? 1));
        $liveObjVer = max(1, (int) ($block['objective_version'] ?? 1));
        if ($liveObjVer === $boundObjVer) {
            return !empty($block['is_completed'])
                || in_array(strtolower((string) ($block['status'] ?? '')), ['completed', 'done', 'complete'], true);
        }

        return $liveObjVer > $boundObjVer;
    }

    /**
     * Handle idempotent replay (or modified-payload 409 conflict) for an already-committed outcome `action_id`.
     * Never mutates the current task and never awards rewards against a changed objective version.
     *
     * @param array<string, mixed> $replayRecord
     * @param array<string, mixed>|null $located
     * @return array<string, mixed>
     */
    protected function handleCommittedOutcomeActionReplay(
        int $studentId,
        array $replayRecord,
        ?array $located,
        string $taskId,
        string $actionId,
        string $requestedOutcome,
        string $outcomeFingerprint,
        int $currentRevision,
        ?int $expectedRevision
    ): array {
        $currentTaskNorm = $located !== null ? $this->normalizeTaskBlock($located['block'], $located['date']) : null;
        if (!hash_equals((string) ($replayRecord['payload_hash'] ?? ''), $outcomeFingerprint)) {
            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                "Conflict: Outcome action '{$actionId}' already committed an earlier version of this outcome before the response was lost. Review the saved state before applying new edits.",
                409,
                $currentRevision,
                $expectedRevision ?? $currentRevision,
                [
                    'conflict_reason' => 'action_payload_mismatch',
                    'action_id'       => $actionId,
                    'committed_task'  => $currentTaskNorm,
                ],
                []
            );
        }

        $committedOutcome = !empty($replayRecord['outcome']) ? (string) $replayRecord['outcome'] : $requestedOutcome;
        $boundObjVer = isset($replayRecord['objective_version']) ? max(1, (int) $replayRecord['objective_version']) : null;
        $rewards = null;

        if ($committedOutcome === 'completed') {
            $boundEvidence = $this->extractBoundCompletionEvidenceForReplay($replayRecord, $located, $taskId, $actionId);
            if ($boundEvidence !== null) {
                $boundObjVer = max(1, (int) ($boundEvidence['objective_version'] ?? 1));
            }
            if ($this->isCommittedCompletionEligibleForRewardRecovery($replayRecord, $located, $boundEvidence)) {
                $rewards = $this->awardMissionCompletionRewards($studentId, $boundEvidence);
            } else {
                $rewards = [
                    'xp_awarded'   => false,
                    'xp_amount'    => 0,
                    'win_recorded' => false,
                    'duplicate'    => false,
                    'streak_days'  => 0,
                ];
            }
        }

        return [
            'success'                     => true,
            'already_recorded'            => true,
            'already_applied'             => true,
            'outcome_state'               => $currentTaskNorm !== null ? ($currentTaskNorm['outcome_state'] ?? null) : $committedOutcome,
            'committed_outcome'           => $committedOutcome,
            'committed_objective_version' => $boundObjVer,
            'task'                        => $currentTaskNorm,
            'revision'                    => $currentRevision,
            'rewards'                     => $rewards,
            'message'                     => 'Outcome already recorded (idempotent request).',
        ];
    }

    /**
     * Idempotently feed eligible Daily Missions completions into the shared XPService, Win Vault, and Streak engine
     * using strictly the committed action's immutable completion evidence and original `objective_version`.
     * Never manufactures verified academic results (classified strictly as `execution` / `self_reported`).
     *
     * @param array<string, mixed> $completionEvidence
     * @return array<string, mixed>
     */
    protected function awardMissionCompletionRewards(int $studentId, array $completionEvidence): array {
        $taskId = (string) ($completionEvidence['task_id'] ?? ($completionEvidence['id'] ?? ''));
        if ($studentId <= 0 || $taskId === '') {
            return [
                'xp_awarded'   => false,
                'xp_amount'    => 0,
                'win_recorded' => false,
                'duplicate'    => false,
                'streak_days'  => 0,
            ];
        }

        $objectiveVersion = max(1, (int) ($completionEvidence['objective_version'] ?? 1));
        $xpAmount = \CNM\Dashboard\Services\XPPolicy::DAILY_MISSION;
        $xpSourceId = "mission_complete_{$taskId}_v{$objectiveVersion}";
        $xpAwarded = false;

        try {
            $xpService = function_exists('cnm_app')
                ? cnm_app(\CNM\Dashboard\Services\XPService::class)
                : new \CNM\Dashboard\Services\XPService();
            $xpAwarded = $xpService->awardXP($studentId, $xpAmount, 'daily_missions', $xpSourceId);
        } catch (\Throwable $e) {
            $xpAwarded = false;
        }

        $winRecorded = false;
        $isDuplicateWin = false;
        try {
            $title = (string) ($completionEvidence['title'] ?? 'Study Mission');
            $subject = (string) ($completionEvidence['subject'] ?? 'General');
            $objectiveText = trim((string) ($completionEvidence['objective'] ?? ''));
            $criterion = trim((string) ($completionEvidence['completion_criterion'] ?? ''));
            $studyDateMeta = trim((string) ($completionEvidence['study_date'] ?? ''));
            $boundCompletedAt = trim((string) ($completionEvidence['completed_at'] ?? ''));
            $createdAtSql = $boundCompletedAt !== ''
                ? $boundCompletedAt
                : $this->resolveStudentNow($studentId)->format('Y-m-d H:i:s');
            $winMetadata = [
                'task_id'           => $taskId,
                'objective_version' => $objectiveVersion,
                'subject'           => $subject,
                'evidence_type'     => 'self_reported',
            ];
            if ($objectiveText !== '') {
                $winMetadata['objective'] = $objectiveText;
            }
            if ($studyDateMeta !== '') {
                $winMetadata['study_date'] = $studyDateMeta;
            }
            $winRes = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                'source_tool'        => 'daily_missions',
                'source_event'       => 'mission_completed',
                'event_key'          => "mission_{$studentId}_{$taskId}_v{$objectiveVersion}",
                'legacy_keys'        => $objectiveVersion === 1 ? ["mission_{$studentId}_{$taskId}", "mission_{$taskId}"] : [],
                'win_type'           => 'execution',
                'category'           => 'EXECUTION',
                'title'              => 'Mission Completed: ' . $title,
                'description'        => sprintf('Reported mission completion for %s (%s).', $title, $subject),
                'xp_earned'          => $xpAmount,
                'created_at'         => $createdAtSql,
                'evidence_reference' => $criterion !== ''
                    ? ('Self-reported criterion met: ' . $criterion)
                    : 'Self-reported mission completion',
                'metadata'           => $winMetadata,
            ]);
            $isDuplicateWin = !empty($winRes['duplicate']);
            $winRecorded = !empty($winRes['success']) && !$isDuplicateWin;
        } catch (\Throwable $e) {
            $winRecorded = false;
        }

        $streakDays = 0;
        try {
            $missionService = function_exists('cnm_app')
                ? cnm_app(\CNM\Dashboard\Services\MissionService::class)
                : new \CNM\Dashboard\Services\MissionService();
            $streakDto = $missionService->getStreakSummary($studentId);
            $streakDays = (int) ($streakDto->streakCount ?? ($streakDto->currentStreak ?? 0));
        } catch (\Throwable $e) {
            $streakDays = 0;
        }

        return [
            'xp_awarded'   => $xpAwarded,
            'xp_amount'    => $xpAwarded ? $xpAmount : 0,
            'win_recorded' => $winRecorded,
            'duplicate'    => (!$xpAwarded && $isDuplicateWin),
            'streak_days'  => $streakDays,
        ];
    }

    /**
     * Record a Daily Missions outcome (`completed`, `partial`, `blocked`, `could_not_start`) on the single
     * canonical `power_planner/default` task record.
     *
     * Preserves task identity, provenance, Focus Block linkage, and history; supports remaining-work
     * adjustment & rescheduling without workload duplication; enforces `expected_revision` concurrency
     * and `action_id` + SHA-256 payload fingerprint protection.
     */
    public function recordMissionOutcome(int $studentId, array $payload): array {
        $taskId = trim(sanitize_text_field((string) ($payload['task_id'] ?? '')));
        if ($taskId === '') {
            throw new InvalidArgumentException('Missing task_id.');
        }

        $rawOutcome = strtolower(trim(sanitize_text_field((string) ($payload['outcome'] ?? ''))));
        $outcomeMap = [
            'completed'           => 'completed',
            'complete'            => 'completed',
            'partial'             => 'partial',
            'partially_completed' => 'partial',
            'partially completed' => 'partial',
            'blocked'             => 'blocked',
            'could_not_start'     => 'could_not_start',
            'couldnt_start'       => 'could_not_start',
            "couldn't start"      => 'could_not_start',
            'could not start'     => 'could_not_start',
        ];
        if (!isset($outcomeMap[$rawOutcome])) {
            throw new InvalidArgumentException('Invalid outcome. Expected completed, partial, blocked, or could_not_start.');
        }
        $outcome = $outcomeMap[$rawOutcome];

        $expectedRevision = $this->extractExpectedRevision($payload);
        $actionId = !empty($payload['action_id']) ? trim(sanitize_text_field((string) $payload['action_id'])) : null;

        $cleanNote = trim(sanitize_textarea_field((string) (
            $payload['note']
            ?? ($payload['completion_note']
                ?? ($payload['reflection_note'] ?? ''))
        )));
        $confirmedCondition = array_key_exists('confirmed_condition', $payload)
            ? (bool) $payload['confirmed_condition']
            : true;
        $cleanNextStep = trim(sanitize_textarea_field((string) ($payload['next_step'] ?? ($payload['next_action'] ?? ''))));
        $cleanBlockedReason = trim(sanitize_textarea_field((string) ($payload['blocked_reason'] ?? '')));

        $manualMinutes = null;
        if (isset($payload['manual_reported_minutes']) && $payload['manual_reported_minutes'] !== '' && $payload['manual_reported_minutes'] !== null) {
            if (!is_numeric($payload['manual_reported_minutes'])) {
                throw new InvalidArgumentException('manual_reported_minutes must be numeric.');
            }
            $manualMinutes = (int) $payload['manual_reported_minutes'];
            if ($manualMinutes < 0 || $manualMinutes > 480) {
                throw new InvalidArgumentException('Manually reported study time must be between 0 and 480 minutes.');
            }
        }

        $completedEffortInput = null;
        if (isset($payload['completed_effort_minutes']) && $payload['completed_effort_minutes'] !== '' && $payload['completed_effort_minutes'] !== null) {
            if (!is_numeric($payload['completed_effort_minutes'])) {
                throw new InvalidArgumentException('completed_effort_minutes must be numeric.');
            }
            $completedEffortInput = (int) $payload['completed_effort_minutes'];
            if ($completedEffortInput < 0 || $completedEffortInput > 480) {
                throw new InvalidArgumentException('Completed effort must be between 0 and 480 minutes.');
            }
        }

        $isRemainingUntimed = !empty($payload['is_remaining_untimed']) || !empty($payload['leave_remaining_untimed']);
        $rawRemainingEffort = $payload['remaining_effort_minutes'] ?? ($payload['remaining_duration_minutes'] ?? null);
        $remainingEffortInput = null;
        if (!$isRemainingUntimed && $rawRemainingEffort !== '' && $rawRemainingEffort !== null) {
            if (!is_numeric($rawRemainingEffort)) {
                throw new InvalidArgumentException('remaining_effort_minutes must be numeric.');
            }
            $remainingEffortInput = (int) $rawRemainingEffort;
            if ($remainingEffortInput < 5 || $remainingEffortInput > 480) {
                throw new InvalidArgumentException('Remaining effort must be between 5 and 480 minutes, or marked untimed.');
            }
        }

        $rawSchedMode = strtolower(trim((string) ($payload['remaining_schedule_mode'] ?? ($payload['reschedule_mode'] ?? 'keep'))));
        if (in_array($rawSchedMode, ['unscheduled', 'leave_unscheduled'], true)) {
            $scheduleMode = 'unscheduled';
        } elseif (in_array($rawSchedMode, ['date', 'move_to_date', 'move_to_today', 'choose_day'], true)) {
            $scheduleMode = 'date';
        } else {
            $scheduleMode = 'keep';
        }

        $remainingTargetDate = trim(sanitize_text_field((string) ($payload['remaining_target_date'] ?? ($payload['target_date'] ?? ''))));
        if ($scheduleMode === 'date') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $remainingTargetDate)) {
                throw new InvalidArgumentException('Invalid target date for remaining work. Expected YYYY-MM-DD.');
            }
            $dp = explode('-', $remainingTargetDate);
            if (!checkdate((int) $dp[1], (int) $dp[2], (int) $dp[0])) {
                throw new InvalidArgumentException('Invalid calendar date for remaining work.');
            }
        } else {
            $remainingTargetDate = '';
        }

        $hasExplicitRemainingStart = array_key_exists('remaining_start_time', $payload);
        $remainingStartTime = null;
        $clearRemainingStartTime = false;
        if ($hasExplicitRemainingStart) {
            $rawRemSt = trim((string) ($payload['remaining_start_time'] ?? ''));
            if ($rawRemSt === '' || strtolower($rawRemSt) === 'flexible') {
                $clearRemainingStartTime = true;
            } else {
                $remainingStartTime = self::normalizeTimeHm($rawRemSt);
                if ($remainingStartTime === null) {
                    throw new InvalidArgumentException('Invalid remaining_start_time. Expected HH:MM (24-hour).');
                }
            }
        }

        $studentNow = $this->resolveStudentNow($studentId);
        $todayStr = $studentNow->format('Y-m-d');
        $recordedAtIso = $studentNow->format(DATE_ATOM);
        $now = $studentNow->format('Y-m-d H:i:s');
        $studyDateInfo = $this->resolveExplicitOutcomeStudyDate($payload, $todayStr);
        $explicitStudyDate = $studyDateInfo['explicit'];
        $studyDate = $studyDateInfo['resolved'];

        $outcomeFingerprint = self::computeOutcomeActionFingerprint([
            'task_id'                  => $taskId,
            'outcome'                  => $outcome,
            'explicit_study_date'      => $explicitStudyDate,
            'note'                     => $cleanNote,
            'confirmed_condition'      => $confirmedCondition,
            'next_step'                => $cleanNextStep,
            'blocked_reason'           => $cleanBlockedReason,
            'manual_reported_minutes'  => $manualMinutes,
            'completed_effort_minutes' => $completedEffortInput,
            'is_remaining_untimed'     => $isRemainingUntimed,
            'remaining_effort_minutes' => $remainingEffortInput,
            'schedule_mode'            => $scheduleMode,
            'remaining_target_date'    => $remainingTargetDate,
            'remaining_start_time'     => $clearRemainingStartTime ? 'Flexible' : $remainingStartTime,
        ]);

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $preferredDate = !empty($payload['current_date'])
            ? sanitize_text_field((string) $payload['current_date'])
            : (!empty($payload['date']) ? sanitize_text_field((string) $payload['date']) : null);

        $located = $this->locateTaskInPlannerData($data, $taskId, $preferredDate);

        // 0. Check action_id ledger (and completion_history fallback) for lost-response replay vs modified-payload conflict
        if ($actionId !== null && $actionId !== '') {
            $replayRecord = $this->findCommittedOutcomeActionRecord($data, $located, $taskId, $actionId);
            if ($replayRecord !== null) {
                return $this->handleCommittedOutcomeActionReplay(
                    $studentId,
                    $replayRecord,
                    $located,
                    $taskId,
                    $actionId,
                    $outcome,
                    $outcomeFingerprint,
                    $currentRevision,
                    $expectedRevision
                );
            }
        }

        if ($located === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        $foundBucket = $located['bucket'];
        $foundDate = $located['date'];
        $foundIndex = $located['index'];
        $targetBlock = $located['block'];

        // Validate completion criterion confirmation before checking idempotent completion
        if ($outcome === 'completed' && trim((string) ($targetBlock['completion_criterion'] ?? '')) !== '' && !$confirmedCondition) {
            throw new InvalidArgumentException('Please confirm the mission completion criterion, or record Partially completed instead.');
        }

        // Idempotent repeat of `completed` without action_id when note, study_date, and manual time match last completed entry
        $alreadyCompleted = !empty($targetBlock['is_completed'])
            || in_array(strtolower((string) ($targetBlock['status'] ?? '')), ['completed', 'done', 'complete'], true);
        if (($actionId === null || $actionId === '') && $outcome === 'completed' && $alreadyCompleted && $scheduleMode === 'keep') {
            $lastCompletedManualMins = null;
            $lastCompletedStudyDate = trim((string) ($targetBlock['completed_study_date'] ?? ''));
            $lastCompletedHistoryRow = null;
            $existingHistory = is_array($targetBlock['completion_history'] ?? null) ? $targetBlock['completion_history'] : [];
            for ($hi = count($existingHistory) - 1; $hi >= 0; $hi--) {
                $hRow = $existingHistory[$hi];
                if (!is_array($hRow)) {
                    continue;
                }
                if (($hRow['action'] ?? '') === 'completed') {
                    $lastCompletedHistoryRow = $hRow;
                    if (array_key_exists('manual_reported_minutes', $hRow) && $hRow['manual_reported_minutes'] !== null && $hRow['manual_reported_minutes'] !== '' && is_numeric($hRow['manual_reported_minutes'])) {
                        $lastCompletedManualMins = (int) $hRow['manual_reported_minutes'];
                    }
                    if ($lastCompletedStudyDate === '') {
                        $lastCompletedStudyDate = trim((string) ($hRow['study_date'] ?? ($hRow['recorded_on_date'] ?? '')));
                    }
                    break;
                }
            }
            if (
                ($cleanNote === '' || $cleanNote === (string) ($targetBlock['completion_note'] ?? ''))
                && $manualMinutes === $lastCompletedManualMins
                && ($lastCompletedStudyDate === '' || $studyDate === $lastCompletedStudyDate)
            ) {
                if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                    throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                        "Conflict: Stale planner revision. Client expected revision {$expectedRevision}, but current database revision is {$currentRevision}.",
                        409,
                        $currentRevision,
                        $expectedRevision,
                        $data,
                        []
                    );
                }
                $normExisting = $this->normalizeTaskBlock($targetBlock, $foundDate);
                $activeObjVer = max(1, (int) ($targetBlock['objective_version'] ?? 1));
                $existingBoundEvidence = (is_array($lastCompletedHistoryRow['completion_evidence'] ?? null) && !empty($lastCompletedHistoryRow['completion_evidence']))
                    ? $lastCompletedHistoryRow['completion_evidence']
                    : $this->buildImmutableCompletionEvidence(
                        $normExisting,
                        $taskId,
                        $activeObjVer,
                        $foundDate,
                        $lastCompletedStudyDate !== '' ? $lastCompletedStudyDate : $studyDate,
                        (string) ($targetBlock['completed_at'] ?? $now),
                        (string) ($targetBlock['recorded_at'] ?? $recordedAtIso),
                        (string) ($targetBlock['completion_note'] ?? ''),
                        $confirmedCondition,
                        $lastCompletedManualMins
                    );
                $rewards = $this->awardMissionCompletionRewards($studentId, $existingBoundEvidence);
                return [
                    'success'          => true,
                    'already_recorded' => true,
                    'already_applied'  => true,
                    'outcome_state'    => 'completed',
                    'task'             => $normExisting,
                    'revision'         => $currentRevision,
                    'rewards'          => $rewards,
                    'message'          => 'Mission completion is already recorded.',
                ];
            }
        }

        if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
            $targetBlock['completion_history'] = [];
        }

        $committedObjectiveVersion = max(1, (int) ($targetBlock['objective_version'] ?? 1));
        $preOutcomeTaskSnapshot = $this->normalizeTaskBlock($targetBlock, $foundDate);
        if ($outcome !== 'completed' && $alreadyCompleted) {
            $this->invalidateCompletionActionsForTaskVersion($data, $targetBlock, $taskId, $committedObjectiveVersion, 'outcome_changed');
        }

        $entryId = ($actionId !== null && $actionId !== '')
            ? $actionId
            : ('out_' . bin2hex(random_bytes(6)));

        if ($outcome === 'completed') {
            $targetBlock['is_completed'] = true;
            $targetBlock['status'] = 'Completed';
            $targetBlock['outcome_state'] = 'completed';
            $targetBlock['completed_at'] = $now;
            $targetBlock['completed_study_date'] = $studyDate;
            $targetBlock['recorded_at'] = $recordedAtIso;
            $targetBlock['last_outcome_at'] = $now;
            $targetBlock['last_outcome_date'] = $studyDate;
            if ($cleanNote !== '' || array_key_exists('note', $payload) || array_key_exists('completion_note', $payload)) {
                $targetBlock['completion_note'] = $cleanNote;
            }
            $targetBlock['remaining_effort_minutes'] = 0;
            $targetBlock['blocked_reason'] = '';
            $targetBlock['updated_at'] = $now;
            $outcomeMessage = 'Mission marked completed.';
        } elseif ($outcome === 'partial') {
            $origDur = (!empty($targetBlock['original_duration']) && is_numeric($targetBlock['original_duration']) && (int) $targetBlock['original_duration'] > 0)
                ? (int) $targetBlock['original_duration']
                : ((!empty($targetBlock['duration']) && empty($targetBlock['is_untimed']) && is_numeric($targetBlock['duration']) && (int) $targetBlock['duration'] > 0)
                    ? (int) $targetBlock['duration']
                    : null);
            if ($origDur !== null) {
                $targetBlock['original_duration'] = $origDur;
            }

            $prevDoneEffort = (!empty($targetBlock['completed_effort_minutes']) && is_numeric($targetBlock['completed_effort_minutes']))
                ? max(0, (int) $targetBlock['completed_effort_minutes'])
                : 0;
            if ($completedEffortInput !== null) {
                $targetBlock['completed_effort_minutes'] = $prevDoneEffort + $completedEffortInput;
            }

            if ($isRemainingUntimed) {
                $targetBlock['remaining_effort_minutes'] = null;
                $targetBlock['duration'] = null;
                $targetBlock['is_untimed'] = true;
            } elseif ($remainingEffortInput !== null) {
                $targetBlock['remaining_effort_minutes'] = $remainingEffortInput;
                $targetBlock['duration'] = $remainingEffortInput;
                $targetBlock['is_untimed'] = false;
            } elseif ($completedEffortInput !== null && $completedEffortInput > 0 && !empty($targetBlock['duration']) && empty($targetBlock['is_untimed'])) {
                $curDur = (int) $targetBlock['duration'];
                $inferredRem = max(5, $curDur - $completedEffortInput);
                $targetBlock['remaining_effort_minutes'] = $inferredRem;
                $targetBlock['duration'] = $inferredRem;
                $targetBlock['is_untimed'] = false;
            }

            $targetBlock['is_completed'] = false;
            $targetBlock['status'] = 'Partially Completed';
            $targetBlock['outcome_state'] = 'partial';
            $targetBlock['completed_at'] = null;
            $targetBlock['completed_study_date'] = null;
            $targetBlock['recorded_at'] = $recordedAtIso;
            $targetBlock['completion_note'] = $cleanNote;
            $targetBlock['next_step'] = $cleanNextStep;
            $targetBlock['blocked_reason'] = '';
            $targetBlock['last_outcome_at'] = $now;
            $targetBlock['last_outcome_date'] = $studyDate;
            $targetBlock['updated_at'] = $now;
            $outcomeMessage = 'Partial progress saved on this mission.';
        } elseif ($outcome === 'blocked') {
            $targetBlock['is_completed'] = false;
            $targetBlock['status'] = 'Blocked';
            $targetBlock['outcome_state'] = 'blocked';
            $targetBlock['completed_at'] = null;
            $targetBlock['completed_study_date'] = null;
            $targetBlock['recorded_at'] = $recordedAtIso;
            $targetBlock['blocked_reason'] = $cleanBlockedReason;
            $targetBlock['next_step'] = $cleanNextStep;
            $targetBlock['completion_note'] = $cleanNote;
            $targetBlock['last_outcome_at'] = $now;
            $targetBlock['last_outcome_date'] = $studyDate;
            $targetBlock['updated_at'] = $now;
            $outcomeMessage = 'Blocker and next action recorded.';
        } else {
            // could_not_start
            $targetBlock['is_completed'] = false;
            $targetBlock['status'] = "Couldn't Start";
            $targetBlock['outcome_state'] = 'could_not_start';
            $targetBlock['completed_at'] = null;
            $targetBlock['completed_study_date'] = null;
            $targetBlock['recorded_at'] = $recordedAtIso;
            $targetBlock['blocked_reason'] = '';
            $targetBlock['next_step'] = $cleanNextStep;
            $targetBlock['completion_note'] = $cleanNote;
            $targetBlock['last_outcome_at'] = $now;
            $targetBlock['last_outcome_date'] = $studyDate;
            $targetBlock['updated_at'] = $now;
            $outcomeMessage = "Recorded as couldn't start.";
        }

        // Apply optional placement adjustment (`keep`, `unscheduled`, or `date`) without duplicating the task
        $effectiveDate = $foundDate;
        if ($outcome !== 'completed' && $scheduleMode === 'unscheduled') {
            if ($foundBucket === 'planner' && $foundDate !== null) {
                array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
            } else {
                array_splice($data['unscheduled'], $foundIndex, 1);
            }
            $targetBlock['scheduled_date'] = null;
            $targetBlock['day'] = null;
            $targetBlock['start_time'] = null;
            if (self::normalizeTimeHm((string) ($targetBlock['slot'] ?? '')) !== null) {
                $targetBlock['slot'] = 'Flexible';
            }
            $data['unscheduled'] = array_values(array_filter(
                $data['unscheduled'],
                static fn($b) => !is_array($b) || (string) ($b['id'] ?? '') !== $taskId
            ));
            $effectiveDate = null;
            $destinationSummary = 'unscheduled';
        } elseif ($scheduleMode === 'date' && $remainingTargetDate !== '') {
            if ($clearRemainingStartTime) {
                $targetBlock['start_time'] = null;
                if (self::normalizeTimeHm((string) ($targetBlock['slot'] ?? '')) !== null) {
                    $targetBlock['slot'] = 'Flexible';
                }
            } elseif ($remainingStartTime !== null) {
                $targetBlock['start_time'] = $remainingStartTime;
                $targetBlock['slot'] = $remainingStartTime;
            }

            $effUntimed = !empty($targetBlock['is_untimed'])
                || !isset($targetBlock['duration'])
                || $targetBlock['duration'] === ''
                || $targetBlock['duration'] === null
                || !is_numeric($targetBlock['duration'])
                || (int) $targetBlock['duration'] <= 0;
            $effDuration = $effUntimed ? null : (int) $targetBlock['duration'];
            $effStartTime = self::normalizeTimeHm(isset($targetBlock['start_time']) ? (string) $targetBlock['start_time'] : null);
            if ($effStartTime === null && isset($targetBlock['slot'])) {
                $effStartTime = self::normalizeTimeHm((string) $targetBlock['slot']);
            }
            self::assertTimedBlockFitsWithinDay($effStartTime, $effDuration, false, $effUntimed);

            $targetBlock['scheduled_date'] = $remainingTargetDate;
            $targetBlock['day'] = date('l', strtotime($remainingTargetDate));
            $effectiveDate = $remainingTargetDate;
            $destinationSummary = $remainingTargetDate;
        } else {
            // Keep current bucket/date; still verify cross-midnight if duration changed on a timed task
            if ($foundBucket === 'planner' && $foundDate !== null) {
                if ($clearRemainingStartTime) {
                    $targetBlock['start_time'] = null;
                    if (self::normalizeTimeHm((string) ($targetBlock['slot'] ?? '')) !== null) {
                        $targetBlock['slot'] = 'Flexible';
                    }
                } elseif ($remainingStartTime !== null) {
                    $targetBlock['start_time'] = $remainingStartTime;
                    $targetBlock['slot'] = $remainingStartTime;
                }
                $effUntimed = !empty($targetBlock['is_untimed'])
                    || !isset($targetBlock['duration'])
                    || $targetBlock['duration'] === ''
                    || $targetBlock['duration'] === null
                    || !is_numeric($targetBlock['duration'])
                    || (int) $targetBlock['duration'] <= 0;
                $effDuration = $effUntimed ? null : (int) $targetBlock['duration'];
                $effStartTime = self::normalizeTimeHm(isset($targetBlock['start_time']) ? (string) $targetBlock['start_time'] : null);
                if ($effStartTime === null && isset($targetBlock['slot'])) {
                    $effStartTime = self::normalizeTimeHm((string) $targetBlock['slot']);
                }
                self::assertTimedBlockFitsWithinDay($effStartTime, $effDuration, false, $effUntimed);
            }
            $destinationSummary = $foundDate ?? 'unscheduled';
        }

        $completionEvidence = null;
        if ($outcome === 'completed') {
            $completionEvidence = $this->buildImmutableCompletionEvidence(
                $preOutcomeTaskSnapshot,
                $taskId,
                $committedObjectiveVersion,
                $effectiveDate,
                $studyDate,
                $now,
                $recordedAtIso,
                (string) ($targetBlock['completion_note'] ?? $cleanNote),
                $confirmedCondition,
                $manualMinutes
            );
            $targetBlock['completion_history'][] = [
                'entry_id'                => $entryId,
                'action_id'               => $actionId,
                'payload_hash'            => $outcomeFingerprint,
                'objective_version'       => $committedObjectiveVersion,
                'completion_valid'        => true,
                'completion_evidence'     => $completionEvidence,
                'timestamp'               => $now,
                'recorded_at'             => $recordedAtIso,
                'scheduled_date'          => $foundDate,
                'study_date'              => $studyDate,
                'recorded_on_date'        => $studyDate,
                'action'                  => 'completed',
                'outcome'                 => $cleanNote,
                'confirmed_condition'     => $confirmedCondition,
                'criterion'               => $targetBlock['completion_criterion'] ?? '',
                'manual_reported_minutes' => $manualMinutes,
                'self_reported'           => true,
            ];
        } else {
            $historyEntry = [
                'entry_id'                => $entryId,
                'action_id'               => $actionId,
                'payload_hash'            => $outcomeFingerprint,
                'objective_version'       => $committedObjectiveVersion,
                'timestamp'               => $now,
                'recorded_at'             => $recordedAtIso,
                'scheduled_date'          => $foundDate,
                'study_date'              => $studyDate,
                'recorded_on_date'        => $studyDate,
                'action'                  => $outcome,
                'outcome'                 => $cleanNote,
                'next_step'               => $cleanNextStep,
                'remaining_destination'   => $destinationSummary,
                'manual_reported_minutes' => $manualMinutes,
                'self_reported'           => true,
            ];
            if ($outcome === 'partial') {
                $historyEntry['completed_effort_minutes'] = $completedEffortInput;
                $historyEntry['remaining_effort_minutes'] = $targetBlock['duration'] ?? null;
                $historyEntry['original_duration'] = $targetBlock['original_duration'] ?? null;
            } elseif ($outcome === 'blocked') {
                $historyEntry['blocked_reason'] = $cleanBlockedReason;
            }
            $targetBlock['completion_history'][] = $historyEntry;
        }

        // Sync aggregated dated manual minutes so moving remaining work never overwrites or moves prior days' study time
        $manualAgg = self::aggregateDatedManualMinutesForBlock($targetBlock);
        $targetBlock['manual_minutes_by_date'] = $manualAgg['by_date'];
        $targetBlock['manual_reported_minutes'] = $manualAgg['total'];

        // Write updated single block into its target placement
        if ($effectiveDate === null) {
            if ($outcome !== 'completed' && $scheduleMode === 'unscheduled') {
                $data['unscheduled'][] = $targetBlock;
            } else {
                $data['unscheduled'][$foundIndex] = $targetBlock;
            }
        } else {
            if ($foundBucket === 'unscheduled') {
                array_splice($data['unscheduled'], $foundIndex, 1);
                if (!isset($data['planner'][$effectiveDate]) || !is_array($data['planner'][$effectiveDate])) {
                    $data['planner'][$effectiveDate] = ['day' => date('l', strtotime($effectiveDate)), 'blocks' => []];
                }
                if (!isset($data['planner'][$effectiveDate]['blocks']) || !is_array($data['planner'][$effectiveDate]['blocks'])) {
                    $data['planner'][$effectiveDate]['blocks'] = [];
                }
                $data['planner'][$effectiveDate]['blocks'] = array_values(array_filter(
                    $data['planner'][$effectiveDate]['blocks'],
                    static fn($b) => !is_array($b) || (string) ($b['id'] ?? '') !== $taskId
                ));
                $data['planner'][$effectiveDate]['blocks'][] = $targetBlock;
            } elseif ($effectiveDate !== $foundDate) {
                array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
                if (!isset($data['planner'][$effectiveDate]) || !is_array($data['planner'][$effectiveDate])) {
                    $data['planner'][$effectiveDate] = ['day' => date('l', strtotime($effectiveDate)), 'blocks' => []];
                }
                if (!isset($data['planner'][$effectiveDate]['blocks']) || !is_array($data['planner'][$effectiveDate]['blocks'])) {
                    $data['planner'][$effectiveDate]['blocks'] = [];
                }
                $data['planner'][$effectiveDate]['blocks'] = array_values(array_filter(
                    $data['planner'][$effectiveDate]['blocks'],
                    static fn($b) => !is_array($b) || (string) ($b['id'] ?? '') !== $taskId
                ));
                $data['planner'][$effectiveDate]['blocks'][] = $targetBlock;
            } else {
                $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
            }
        }

        if ($actionId !== null && $actionId !== '') {
            if (!isset($data['action_ledger']) || !is_array($data['action_ledger'])) {
                $data['action_ledger'] = [];
            }
            $data['action_ledger'][$actionId] = [
                'kind'                => 'outcome',
                'outcome'             => $outcome,
                'task_id'             => $taskId,
                'objective_version'   => $committedObjectiveVersion,
                'payload_hash'        => $outcomeFingerprint,
                'study_date'          => $studyDate,
                'recorded_at'         => $recordedAtIso,
                'created_at'          => $now,
                'completion_valid'    => $outcome === 'completed',
                'completion_evidence' => $completionEvidence,
            ];
            if (count($data['action_ledger']) > 200) {
                $data['action_ledger'] = array_slice($data['action_ledger'], -200, 200, true);
            }
        }

        try {
            $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        } catch (\CNM\Dashboard\Exceptions\StalePlannerConflictException $raceEx) {
            if ($actionId !== null && $actionId !== '') {
                [$freshData, $freshRevision] = $this->getPlannerState($studentId);
                $freshLocated = $this->locateTaskInPlannerData($freshData, $taskId, $preferredDate);
                $racedReplay = $this->findCommittedOutcomeActionRecord($freshData, $freshLocated, $taskId, $actionId);
                if ($racedReplay !== null) {
                    return $this->handleCommittedOutcomeActionReplay(
                        $studentId,
                        $racedReplay,
                        $freshLocated,
                        $taskId,
                        $actionId,
                        $outcome,
                        $outcomeFingerprint,
                        $freshRevision,
                        $expectedRevision
                    );
                }
            }
            throw $raceEx;
        }

        $normalizedTask = $this->normalizeTaskBlock($targetBlock, $effectiveDate);
        if ($outcome === 'completed' && $completionEvidence !== null) {
            $rewards = $this->awardMissionCompletionRewards($studentId, $completionEvidence);
        } else {
            $rewards = null;
            if ($alreadyCompleted) {
                $this->refreshPersistedStreakSafe($studentId);
            }
        }

        return [
            'success'          => true,
            'already_recorded' => false,
            'already_applied'  => false,
            'outcome_state'    => $outcome,
            'task'             => $normalizedTask,
            'revision'         => $nextRevision,
            'rewards'          => $rewards,
            'message'          => $outcomeMessage,
        ];
    }

    /**
     * Reopen a completed (or previously recorded) task idempotently.
     * Preserves `objective_version` so reopening and re-completing an unchanged objective never double-awards rewards,
     * while clearing active completion state, marking retracted completion actions ineligible for missing-reward replay,
     * and recomputing persisted streak consistency.
     */
    public function reopenTask(int $studentId, string $taskId, string $date, ?int $expectedRevision = null): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $located = $this->locateTaskInPlannerData($data, $taskId, $date !== '' ? $date : null);
        if ($located === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        $foundBucket = $located['bucket'];
        $foundDate = $located['date'];
        $foundIndex = $located['index'];
        $targetBlock = $located['block'];

        $isAlreadyOpen = empty($targetBlock['is_completed'])
            && empty($targetBlock['outcome_state'])
            && strtolower(trim((string) ($targetBlock['status'] ?? 'not started'))) === 'not started';
        if ($isAlreadyOpen) {
            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                    "Conflict: Stale planner revision. Client expected revision {$expectedRevision}, but current database revision is {$currentRevision}.",
                    409,
                    $currentRevision,
                    $expectedRevision,
                    $data,
                    []
                );
            }
            return [
                'success'          => true,
                'already_reopened' => true,
                'task'             => $this->normalizeTaskBlock($targetBlock, $foundDate),
                'revision'         => $currentRevision,
                'message'          => 'Task is already open.',
            ];
        }

        $reopenedObjectiveVersion = max(1, (int) ($targetBlock['objective_version'] ?? 1));
        $wasCompletedBeforeReopen = !empty($targetBlock['is_completed'])
            || in_array(strtolower((string) ($targetBlock['status'] ?? '')), ['completed', 'done', 'complete'], true)
            || (($targetBlock['outcome_state'] ?? null) === 'completed');
        if ($wasCompletedBeforeReopen) {
            $this->invalidateCompletionActionsForTaskVersion($data, $targetBlock, $taskId, $reopenedObjectiveVersion, 'reopened');
        }

        $studentNow = $this->resolveStudentNow($studentId);
        $now = $studentNow->format('Y-m-d H:i:s');
        $recordedAtIso = $studentNow->format(DATE_ATOM);
        $prevOutcome = $targetBlock['outcome_state'] ?? (!empty($targetBlock['is_completed']) ? 'completed' : null);
        $prevCompletedStudyDate = $targetBlock['completed_study_date'] ?? null;
        $targetBlock['is_completed'] = false;
        $targetBlock['status'] = 'Not Started';
        $targetBlock['outcome_state'] = null;
        $targetBlock['completed_at'] = null;
        $targetBlock['completed_study_date'] = null;
        $targetBlock['blocked_reason'] = '';
        $targetBlock['updated_at'] = $now;

        if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
            $targetBlock['completion_history'] = [];
        }
        $targetBlock['completion_history'][] = [
            'timestamp'                     => $now,
            'recorded_at'                   => $recordedAtIso,
            'action'                        => 'reopened',
            'objective_version'             => $reopenedObjectiveVersion,
            'previous_outcome'              => $prevOutcome,
            'previous_completed_at'         => $targetBlock['last_outcome_at'] ?? null,
            'previous_completed_study_date' => $prevCompletedStudyDate,
        ];

        if ($foundBucket === 'planner' && $foundDate !== null) {
            $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
        } else {
            $data['unscheduled'][$foundIndex] = $targetBlock;
        }

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        $this->refreshPersistedStreakSafe($studentId);

        return [
            'success'  => true,
            'task'     => $this->normalizeTaskBlock($targetBlock, $foundDate),
            'revision' => $nextRevision,
            'message'  => 'Task reopened.',
        ];
    }

    /**
     * Reschedule a task to a target date (and optional start_time).
     */
    public function rescheduleTask(int $studentId, string $taskId, string $currentDate, string $targetDate, ?string $startTime = null, ?int $expectedRevision = null): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
            throw new InvalidArgumentException('Invalid target_date.');
        }

        $updatePayload = [
            'task_id'      => $taskId,
            'current_date' => $currentDate,
            'new_date'     => $targetDate,
        ];
        if ($startTime !== null) {
            $updatePayload['start_time'] = $startTime;
        }
        if ($expectedRevision !== null) {
            $updatePayload['expected_revision'] = $expectedRevision;
        }

        return $this->updateTask($studentId, $updatePayload);
    }

    /**
     * Cancel or delete a task from the planner (dated or unscheduled), returning a snapshot for Undo.
     */
    public function cancelOrDeleteTask(int $studentId, string $taskId, string $date, string $action = 'cancel', ?int $expectedRevision = null): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $located = $this->locateTaskInPlannerData($data, $taskId, $date !== '' ? $date : null);
        if ($located === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        $foundBucket = $located['bucket'];
        $foundDate = $located['date'];
        $foundIndex = $located['index'];
        $targetBlock = $located['block'];
        $originalSnapshot = [
            'bucket'         => $foundBucket,
            'scheduled_date' => $foundDate,
            'block'          => $targetBlock,
        ];

        if ($action === 'delete') {
            if ($foundBucket === 'planner' && $foundDate !== null) {
                array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
            } else {
                array_splice($data['unscheduled'], $foundIndex, 1);
            }
            $msg = 'Task removed from plan.';
        } else {
            $targetBlock['previous_status_before_cancel'] = $targetBlock['status'] ?? 'Not Started';
            $targetBlock['status'] = 'Cancelled';
            $targetBlock['updated_at'] = wp_date('Y-m-d H:i:s');
            if ($foundBucket === 'planner' && $foundDate !== null) {
                $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
            } else {
                $data['unscheduled'][$foundIndex] = $targetBlock;
            }
            $msg = 'Task cancelled.';
        }

        $wasCompleted = !empty($targetBlock['is_completed'])
            || in_array(strtolower((string) ($targetBlock['status'] ?? '')), ['completed', 'done', 'complete'], true);
        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        if ($wasCompleted) {
            $this->refreshPersistedStreakSafe($studentId);
        }

        return [
            'success'               => true,
            'revision'              => $nextRevision,
            'removed_task_snapshot' => $originalSnapshot,
            'message'               => $msg,
        ];
    }

    /**
     * Undo a recent cancel or remove operation, restoring the exact canonical task ID, provenance, and history.
     */
    public function restoreTask(int $studentId, array $payload): array {
        $expectedRevision = $this->extractExpectedRevision($payload);
        $taskId = trim(sanitize_text_field((string) ($payload['task_id'] ?? '')));
        $snapshot = is_array($payload['snapshot'] ?? null)
            ? $payload['snapshot']
            : (is_array($payload['removed_task_snapshot'] ?? null)
                ? $payload['removed_task_snapshot']
                : (is_array($payload['task_snapshot'] ?? null)
                    ? $payload['task_snapshot']
                    : (is_array($payload['removed_task'] ?? null) ? $payload['removed_task'] : null)));

        if ($taskId === '' && is_array($snapshot['block'] ?? null)) {
            $taskId = trim(sanitize_text_field((string) ($snapshot['block']['id'] ?? '')));
        }
        if ($taskId === '') {
            throw new InvalidArgumentException('Missing task_id for restore.');
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        // Case 1: Task still exists in planner/unscheduled (e.g., cancelled or already restored)
        $located = $this->locateTaskInPlannerData($data, $taskId, null);
        if ($located !== null) {
            $blk = $located['block'];
            if (strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                $restoredStatus = !empty($blk['is_completed'])
                    ? 'Completed'
                    : (string) ($blk['previous_status_before_cancel'] ?? 'Not Started');
                if (strtolower($restoredStatus) === 'cancelled') {
                    $restoredStatus = 'Not Started';
                }
                unset($blk['previous_status_before_cancel']);
                $blk['status'] = $restoredStatus;
                $blk['updated_at'] = wp_date('Y-m-d H:i:s');

                if ($located['bucket'] === 'planner' && $located['date'] !== null) {
                    $data['planner'][$located['date']]['blocks'][$located['index']] = $blk;
                } else {
                    $data['unscheduled'][$located['index']] = $blk;
                }
                $nextRev = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
                if (!empty($blk['is_completed']) || strtolower($restoredStatus) === 'completed') {
                    $this->refreshPersistedStreakSafe($studentId);
                }
                return [
                    'success'  => true,
                    'task'     => $this->normalizeTaskBlock($blk, $located['date']),
                    'revision' => $nextRev,
                    'message'  => 'Task restored.',
                ];
            }

            // Already active -> idempotent restore
            return [
                'success'  => true,
                'task'     => $this->normalizeTaskBlock($blk, $located['date']),
                'revision' => $currentRevision,
                'message'  => 'Task is already active in your plan.',
            ];
        }

        // Case 2: Task was deleted (`action === 'delete'`) -> restore from snapshot preserving exact ID & history
        if ($snapshot === null || !is_array($snapshot['block'] ?? null)) {
            throw new RuntimeException("Task '{$taskId}' snapshot unavailable for restore.");
        }

        $rawBlock = $snapshot['block'];
        $rawBlock['id'] = $taskId;
        if (strtolower((string) ($rawBlock['status'] ?? '')) === 'cancelled') {
            $rawBlock['status'] = !empty($rawBlock['is_completed']) ? 'Completed' : 'Not Started';
        }
        $rawBlock['updated_at'] = wp_date('Y-m-d H:i:s');

        $bucket = (string) ($snapshot['bucket'] ?? 'planner');
        $explicitTargetDate = isset($payload['target_date']) && is_string($payload['target_date']) ? trim($payload['target_date']) : '';
        $schedDate = $explicitTargetDate !== ''
            ? $explicitTargetDate
            : (isset($snapshot['scheduled_date']) && is_string($snapshot['scheduled_date']) ? trim($snapshot['scheduled_date']) : '');
        if ($explicitTargetDate !== '') {
            $bucket = 'planner';
        }

        if ($bucket === 'unscheduled' || $schedDate === '') {
            $rawBlock['scheduled_date'] = null;
            $rawBlock['day'] = null;
            $data['unscheduled'][] = $rawBlock;
            $effectiveDate = null;
        } else {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $schedDate)) {
                throw new InvalidArgumentException('Invalid snapshot scheduled_date.');
            }
            $dayName = date('l', strtotime($schedDate));
            $rawBlock['scheduled_date'] = $schedDate;
            $rawBlock['day'] = $dayName;
            if (!isset($data['planner'][$schedDate]) || !is_array($data['planner'][$schedDate])) {
                $data['planner'][$schedDate] = ['day' => $dayName, 'blocks' => []];
            }
            if (!isset($data['planner'][$schedDate]['blocks']) || !is_array($data['planner'][$schedDate]['blocks'])) {
                $data['planner'][$schedDate]['blocks'] = [];
            }
            $data['planner'][$schedDate]['blocks'][] = $rawBlock;
            $effectiveDate = $schedDate;
        }

        $nextRev = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);
        if (!empty($rawBlock['is_completed']) || strtolower((string) ($rawBlock['status'] ?? '')) === 'completed') {
            $this->refreshPersistedStreakSafe($studentId);
        }

        return [
            'success'  => true,
            'task'     => $this->normalizeTaskBlock($rawBlock, $effectiveDate),
            'revision' => $nextRev,
            'message'  => 'Task restored.',
        ];
    }

    /**
     * Save student roadmap: goal, horizon, and up to 3 priorities.
     */
    public function saveRoadmap(int $studentId, array $roadmapData): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $goal = trim(sanitize_text_field($roadmapData['goal'] ?? ''));
        $horizon = trim(sanitize_text_field($roadmapData['horizon'] ?? ''));
        $rawPriorities = is_array($roadmapData['priorities'] ?? null) ? $roadmapData['priorities'] : [];

        if (count($rawPriorities) > 3) {
            throw new InvalidArgumentException('You may have up to 3 current roadmap priorities.');
        }

        $cleanPriorities = [];
        $now = wp_date('Y-m-d H:i:s');

        foreach ($rawPriorities as $idx => $p) {
            $pTitle = trim(sanitize_text_field($p['title'] ?? ''));
            $pOutcome = trim(sanitize_textarea_field($p['outcome'] ?? ''));
            $pTargetDate = trim(sanitize_text_field($p['target_date'] ?? ''));

            if (empty($pTitle)) {
                continue;
            }

            $cleanPriorities[] = [
                'id'          => !empty($p['id']) ? sanitize_text_field((string)$p['id']) : ('prio_' . ($idx + 1) . '_' . substr(md5(uniqid()), 0, 6)),
                'title'       => $pTitle,
                'outcome'     => $pOutcome,
                'target_date' => $pTargetDate,
                'created_at'  => $p['created_at'] ?? $now,
                'updated_at'  => $now,
            ];
        }

        $data['roadmap'] = [
            'goal'       => $goal ?: ($data['roadmap']['goal'] ?? 'Build strong foundations.'),
            'horizon'    => $horizon ?: ($data['roadmap']['horizon'] ?? 'Target Exam 2027'),
            'priorities' => $cleanPriorities,
            'updated_at' => $now,
        ];

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success' => true,
            'roadmap' => $data['roadmap'],
            'message' => 'Roadmap updated successfully.',
        ];
    }

    /**
     * Save weekly review: honest draft saved in student workspace.
     * Mentor delivery is deferred to the planned mentor/tutor phase.
     */
    public function saveWeeklyReview(int $studentId, string $weekKey, array $reviewData, bool $isShared = false): array {
        if (!preg_match('/^\d{4}-W\d{2}$/', $weekKey)) {
            throw new InvalidArgumentException('Invalid week_key. Expected format YYYY-Www.');
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $now = wp_date('Y-m-d H:i:s');
        $rawAdjustments = is_array($reviewData['adjustments'] ?? null) ? $reviewData['adjustments'] : [];
        $cleanAdjustments = [];
        foreach ($rawAdjustments as $adj) {
            $cleanAdj = trim(sanitize_text_field((string)$adj));
            if (!empty($cleanAdj)) {
                $cleanAdjustments[] = $cleanAdj;
            }
        }
        if (count($cleanAdjustments) > 3) {
            $cleanAdjustments = array_slice($cleanAdjustments, 0, 3);
        }

        $whatWorked = trim(sanitize_textarea_field($reviewData['what_worked'] ?? ''));
        $whatGotInWay = trim(sanitize_textarea_field($reviewData['what_got_in_way'] ?? ''));
        $mentorQuestion = trim(sanitize_textarea_field($reviewData['mentor_question'] ?? ''));

        $existingReview = $data['reviews'][$weekKey] ?? [];

        // Preserve existing review content if fields were not provided in payload
        if (!isset($reviewData['what_worked']) && isset($existingReview['what_worked'])) {
            $whatWorked = (string)$existingReview['what_worked'];
        }
        if (!isset($reviewData['what_got_in_way']) && isset($existingReview['what_got_in_way'])) {
            $whatGotInWay = (string)$existingReview['what_got_in_way'];
        }
        if (!isset($reviewData['adjustments']) && isset($existingReview['adjustments']) && is_array($existingReview['adjustments'])) {
            $cleanAdjustments = $existingReview['adjustments'];
        }
        if (!isset($reviewData['mentor_question']) && isset($existingReview['mentor_question'])) {
            $mentorQuestion = (string)$existingReview['mentor_question'];
        }

        // Mentor delivery is deferred to the planned mentor/tutor phase.
        // Maintain honest draft-saved status without misleading external transmission claims.
        $reviewRecord = [
            'week_key'        => $weekKey,
            'what_worked'     => $whatWorked,
            'what_got_in_way' => $whatGotInWay,
            'adjustments'     => $cleanAdjustments,
            'mentor_question' => $mentorQuestion,
            'status'          => 'draft',
            'shared_at'       => $existingReview['shared_at'] ?? null,
            'saved_at'        => $now,
        ];

        $data['reviews'][$weekKey] = $reviewRecord;

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success' => true,
            'review'  => $reviewRecord,
            'message' => 'Weekly review draft saved.',
        ];
    }

    /**
     * Save declared study availability hours (preserving extended Weekly Planner v1 commitments/buffer/windows).
     */
    public function saveAvailability(int $studentId, float $weeklyHours, array $dailyHours, ?int $expectedRevision = null): array {
        if ($weeklyHours < 1.0 || $weeklyHours > 100.0) {
            throw new InvalidArgumentException('Weekly availability must be between 1 and 100 hours.');
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);
        $existingAssumptions = is_array($data['assumptions'] ?? null) ? $data['assumptions'] : [];

        $cleanDaily = [];
        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        foreach ($validDays as $d) {
            $h = isset($dailyHours[$d]) ? (float)$dailyHours[$d] : ($d === 'Saturday' || $d === 'Sunday' ? 6.0 : 4.5);
            $cleanDaily[$d] = max(0.5, min(16.0, $h));
        }

        $data['assumptions'] = array_merge($existingAssumptions, [
            'weekly_availability_hours' => round($weeklyHours, 1),
            'daily_availability_hours'  => $cleanDaily,
            'updated_at'                => wp_date('Y-m-d H:i:s'),
        ]);

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);

        return [
            'success'     => true,
            'assumptions' => $data['assumptions'],
            'revision'    => $nextRevision,
            'message'     => 'Study availability updated.',
        ];
    }

    /**
     * Save Weekly Planner v1 availability, reserve buffer, open scheduling windows, and fixed commitments.
     *
     * Keeps weekly self-study budget separate from open scheduling windows and explicitly records
     * whether fixed commitments are already excluded from the self-study budget so they are never deducted twice.
     */
    public function saveAvailabilityAndCommitments(int $studentId, array $payload): array {
        $expectedRevision = $this->extractExpectedRevision($payload);

        $rawWeeklyInput = $payload['weekly_availability_hours'] ?? null;
        $hasWeeklyHours = ($rawWeeklyInput !== null && trim((string) $rawWeeklyInput) !== '');
        $weeklyHours = null;
        if ($hasWeeklyHours) {
            if (!is_numeric($rawWeeklyInput)) {
                throw new InvalidArgumentException('Weekly self-study budget must be between 0.5 and 100 hours.');
            }
            $weeklyHours = (float) $rawWeeklyInput;
            if ($weeklyHours < 0.5 || $weeklyHours > 100.0) {
                throw new InvalidArgumentException('Weekly self-study budget must be between 0.5 and 100 hours.');
            }
        }

        $bufferMinutes = isset($payload['buffer_minutes']) ? (int) $payload['buffer_minutes'] : 0;
        if ($bufferMinutes < 0 || ($weeklyHours !== null && $bufferMinutes > (int) round($weeklyHours * 60))) {
            throw new InvalidArgumentException('Reserved buffer cannot be negative or exceed your weekly study budget.');
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);
        $existingAssumptions = is_array($data['assumptions'] ?? null) ? $data['assumptions'] : [];

        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        // 1. Daily study limits (only populated when a weekly self-study budget is set)
        $cleanDaily = [];
        if ($weeklyHours !== null) {
            $rawDaily = is_array($payload['daily_availability_hours'] ?? null)
                ? $payload['daily_availability_hours']
                : ($existingAssumptions['daily_availability_hours'] ?? []);
            foreach ($validDays as $d) {
                $fallback = round($weeklyHours / 7, 1);
                $h = isset($rawDaily[$d]) && is_numeric($rawDaily[$d]) ? (float) $rawDaily[$d] : $fallback;
                $cleanDaily[$d] = max(0.0, min(16.0, round($h, 2)));
            }
        }

        // 2. Open scheduling windows (describe WHEN study can fit, NOT the weekly study budget)
        $cleanWindows = is_array($existingAssumptions['open_windows'] ?? null) ? $existingAssumptions['open_windows'] : [];
        if (array_key_exists('open_windows', $payload) && is_array($payload['open_windows'])) {
            $rawOpenWins = $payload['open_windows'];
            // Normalize flat list [['day' => 'Monday', 'start' => '16:00', 'end' => '20:00'], ...] into day-keyed map if provided
            $isFlatWinList = array_is_list($rawOpenWins) && !empty($rawOpenWins) && is_array($rawOpenWins[0] ?? null) && isset($rawOpenWins[0]['day']);
            if ($isFlatWinList) {
                $groupedWins = [];
                foreach ($rawOpenWins as $fw) {
                    if (!is_array($fw) || empty($fw['day'])) {
                        continue;
                    }
                    $dKey = ucfirst(strtolower(trim((string) $fw['day'])));
                    $groupedWins[$dKey][] = $fw;
                }
                $rawOpenWins = $groupedWins;
            }

            $cleanWindows = [];
            foreach ($validDays as $d) {
                $dayWins = is_array($rawOpenWins[$d] ?? null) ? $rawOpenWins[$d] : [];
                $normWins = [];
                foreach (array_slice($dayWins, 0, 4) as $win) {
                    if (!is_array($win)) {
                        continue;
                    }
                    $st = self::normalizeTimeHm(isset($win['start']) ? (string) $win['start'] : (isset($win['start_time']) ? (string) $win['start_time'] : null));
                    $en = self::normalizeTimeHm(isset($win['end']) ? (string) $win['end'] : (isset($win['end_time']) ? (string) $win['end_time'] : null));
                    if ($st === null || $en === null) {
                        continue;
                    }
                    if (self::timeHmToMinutes($en) <= self::timeHmToMinutes($st)) {
                        throw new InvalidArgumentException("Open window end time must be after start time on {$d} ({$st}–{$en}).");
                    }
                    $normWins[] = ['start' => $st, 'end' => $en];
                }
                usort($normWins, static fn(array $a, array $b): int => strcmp($a['start'], $b['start']));
                $cleanWindows[$d] = $normWins;
            }
        }

        // 3. Fixed commitments (visibly block windows; explicit exclusion flag prevents double deduction)
        $cleanCommitments = is_array($existingAssumptions['fixed_commitments'] ?? null) ? $existingAssumptions['fixed_commitments'] : [];
        if (array_key_exists('fixed_commitments', $payload) && is_array($payload['fixed_commitments'])) {
            $cleanCommitments = [];
            foreach (array_slice($payload['fixed_commitments'], 0, 40) as $idx => $fc) {
                if (!is_array($fc)) {
                    continue;
                }
                $fcTitle = trim(sanitize_text_field((string) ($fc['title'] ?? '')));
                if ($fcTitle === '') {
                    continue;
                }
                $rawFcStart = $fc['start_time'] ?? ($fc['start'] ?? null);
                $rawFcEnd = $fc['end_time'] ?? ($fc['end'] ?? null);
                $st = self::normalizeTimeHm($rawFcStart !== null ? (string) $rawFcStart : null);
                $en = self::normalizeTimeHm($rawFcEnd !== null ? (string) $rawFcEnd : null);
                if ($st === null || $en === null || self::timeHmToMinutes($en) <= self::timeHmToMinutes($st)) {
                    throw new InvalidArgumentException("Fixed commitment '{$fcTitle}' requires valid start and end times (end after start).");
                }
                $recurrence = (($fc['recurrence'] ?? 'weekly') === 'date') ? 'date' : 'weekly';
                $fcDate = null;
                $fcDays = [];
                if ($recurrence === 'date') {
                    $rawDate = trim(sanitize_text_field((string) ($fc['date'] ?? '')));
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
                        throw new InvalidArgumentException("Fixed commitment '{$fcTitle}' requires a valid YYYY-MM-DD date.");
                    }
                    $fcDate = $rawDate;
                } else {
                    $rawDays = is_array($fc['days'] ?? null)
                        ? $fc['days']
                        : (!empty($fc['day']) ? [(string) $fc['day']] : []);
                    foreach ($rawDays as $rd) {
                        $rdClean = ucfirst(strtolower(trim((string) $rd)));
                        if (in_array($rdClean, $validDays, true) && !in_array($rdClean, $fcDays, true)) {
                            $fcDays[] = $rdClean;
                        }
                    }
                    if (empty($fcDays)) {
                        throw new InvalidArgumentException("Fixed commitment '{$fcTitle}' must select at least one day of the week.");
                    }
                }

                $fcId = !empty($fc['id']) ? sanitize_text_field((string) $fc['id']) : ('fc_' . ($idx + 1) . '_' . substr(md5($fcTitle . $st . $en), 0, 6));
                $cleanCommitments[] = [
                    'id'         => $fcId,
                    'title'      => $fcTitle,
                    'recurrence' => $recurrence,
                    'days'       => $fcDays,
                    'date'       => $fcDate,
                    'start_time' => $st,
                    'end_time'   => $en,
                ];
            }
        }

        $commitmentsExcluded = array_key_exists('commitments_excluded_from_budget', $payload)
            ? (bool) $payload['commitments_excluded_from_budget']
            : (isset($existingAssumptions['commitments_excluded_from_budget'])
                ? (bool) $existingAssumptions['commitments_excluded_from_budget']
                : true);

        $data['assumptions'] = array_merge($existingAssumptions, [
            'weekly_availability_hours'        => $weeklyHours !== null ? round($weeklyHours, 2) : null,
            'daily_availability_hours'         => $cleanDaily,
            'buffer_minutes'                   => $bufferMinutes,
            'open_windows'                     => $cleanWindows,
            'fixed_commitments'                => $cleanCommitments,
            'commitments_excluded_from_budget' => $commitmentsExcluded,
            'updated_at'                       => wp_date('Y-m-d H:i:s'),
        ]);

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);

        return [
            'success'     => true,
            'assumptions' => $data['assumptions'],
            'revision'    => $nextRevision,
            'message'     => 'Availability, buffer, and fixed commitments saved.',
        ];
    }

    /**
     * Find REFOCUS live sessions or mentorship webinars.
     */
    protected function getRefocusSessionsForStudent(int $studentId): array {
        global $wpdb;
        $tableSessions = $wpdb->prefix . 'cnm_live_sessions';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$tableSessions}'") !== $tableSessions) {
            return [];
        }

        $now = current_time('mysql');
        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT id, title, description, program_slug, start_time, end_time, status
            FROM {$tableSessions}
            WHERE (program_slug = 'refocus' OR title LIKE '%REFOCUS%' OR title LIKE '%Mentorship%')
              AND status != 'cancelled'
            ORDER BY start_time ASC
            LIMIT 5
        "), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Filter plan view model to restrict parent visibility to permitted planning information.
     * Excludes private review drafts, personal reflections, and mentor questions by default.
     *
     * @param array $planData
     * @return array
     */
    public static function filterPlanForParent(array $planData): array {
        // 0. Mentoring channel: exclude shared review snapshots and mentor feedback from parent API responses
        unset($planData['mentoring']);

        // 1. Weekly review: sanitize personal reflections and mentor questions
        if (isset($planData['weekly_review']) && is_array($planData['weekly_review'])) {
            unset(
                $planData['weekly_review']['what_worked'],
                $planData['weekly_review']['what_got_in_way'],
                $planData['weekly_review']['mentor_question'],
                $planData['weekly_review']['adjustments'],
                $planData['weekly_review']['shared_review'],
                $planData['weekly_review']['mentor_feedback']
            );
            $planData['weekly_review']['is_private'] = true;
        }

        // 2. Today / Overdue / Unscheduled Tasks: exclude student personal completion outcome notes & blocker notes
        foreach (['today_tasks', 'overdue_tasks', 'unscheduled_tasks'] as $taskListKey) {
            if (isset($planData[$taskListKey]) && is_array($planData[$taskListKey])) {
                foreach ($planData[$taskListKey] as &$task) {
                    if (is_array($task)) {
                        unset($task['completion_note'], $task['completion_history'], $task['blocked_reason']);
                    }
                }
                unset($task);
            }
        }
        if (isset($planData['today_queue']) && is_array($planData['today_queue'])) {
            foreach ($planData['today_queue'] as $cat => &$items) {
                if (is_array($items)) {
                    foreach ($items as &$task) {
                        if (is_array($task)) {
                            unset($task['completion_note'], $task['completion_history'], $task['blocked_reason']);
                        }
                    }
                }
            }
            unset($items, $task);
        }

        // 3. Week Schedule / Week Days: exclude student personal completion outcome notes & blocker notes
        if (isset($planData['week_schedule']) && is_array($planData['week_schedule'])) {
            foreach ($planData['week_schedule'] as &$day) {
                if (isset($day['blocks']) && is_array($day['blocks'])) {
                    foreach ($day['blocks'] as &$task) {
                        if (is_array($task)) {
                            unset($task['completion_note'], $task['completion_history'], $task['blocked_reason']);
                        }
                    }
                }
            }
            unset($day, $task);
        }
        if (isset($planData['week_days']) && is_array($planData['week_days'])) {
            foreach ($planData['week_days'] as &$day) {
                if (isset($day['blocks']) && is_array($day['blocks'])) {
                    foreach ($day['blocks'] as &$task) {
                        if (is_array($task)) {
                            unset($task['completion_note'], $task['completion_history'], $task['blocked_reason']);
                        }
                    }
                }
            }
            unset($day, $task);
        }

        return $planData;
    }

    /**
     * Filter raw power_planner data for parent callers.
     * Used by loadState and getToolHistory to protect private drafts.
     *
     * @param array $plannerData
     * @return array
     */
    public static function filterPlannerDataForParent(array $plannerData): array {
        unset($plannerData['mentoring'], $plannerData['action_ledger']);

        // Exclude private review drafts, personal reflections, and mentor questions
        if (isset($plannerData['reviews']) && is_array($plannerData['reviews'])) {
            foreach ($plannerData['reviews'] as $wk => &$rev) {
                if (is_array($rev)) {
                    unset(
                        $rev['what_worked'],
                        $rev['what_got_in_way'],
                        $rev['mentor_question'],
                        $rev['adjustments']
                    );
                    $rev['is_private'] = true;
                }
            }
            unset($rev);
        }

        // Exclude personal completion notes & blocker notes from planner task blocks
        if (isset($plannerData['planner']) && is_array($plannerData['planner'])) {
            foreach ($plannerData['planner'] as $dt => &$dayData) {
                if (isset($dayData['blocks']) && is_array($dayData['blocks'])) {
                    foreach ($dayData['blocks'] as &$blk) {
                        if (is_array($blk)) {
                            unset($blk['completion_note'], $blk['completion_history'], $blk['blocked_reason'], $blk['action_payload_hash']);
                        }
                    }
                }
            }
            unset($dayData, $blk);
        }

        if (isset($plannerData['unscheduled']) && is_array($plannerData['unscheduled'])) {
            foreach ($plannerData['unscheduled'] as &$uBlk) {
                if (is_array($uBlk)) {
                    unset($uBlk['completion_note'], $uBlk['completion_history'], $uBlk['blocked_reason'], $uBlk['action_payload_hash']);
                }
            }
            unset($uBlk);
        }

        return $plannerData;
    }
}
