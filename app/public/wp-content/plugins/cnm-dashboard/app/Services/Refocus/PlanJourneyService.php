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
            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                "Conflict: Create action '{$actionId}' was already processed in an earlier request.",
                409,
                $currentRevision,
                $expectedRevision ?? $currentRevision,
                [
                    'conflict_reason' => 'action_payload_mismatch',
                    'action_id'       => $actionId,
                    'committed_task'  => null,
                ],
                []
            );
        }

        return null;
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
     * Normalize a task block into a rich, consistent representation.
     * Supports both dated scheduled tasks and unscheduled tasks ($scheduledDate === null).
     */
    public function normalizeTaskBlock(array $blk, ?string $scheduledDate = null): array {
        $isDone = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
        $status = $blk['status'] ?? ($isDone ? 'Completed' : 'Not Started');
        if ($isDone && $status !== 'Completed') {
            $status = 'Completed';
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

        return [
            'id'                   => $blk['id'] ?? ('tsk_' . uniqid()),
            'title'                => $title,
            'subject'              => $subject,
            'subject_key'          => $subjectKey,
            'chapter'              => $chapterLabel !== '' ? $chapterLabel : $title,
            'subtopic'             => $subtopicLabel,
            'sub_topic_id'         => $subTopicId,
            'objective'            => $objective,
            'task_type'            => $taskTypeLabel,
            'is_unscheduled'       => $isUnscheduled,
            'scheduled_date'       => $effectiveDate,
            'day'                  => $isUnscheduled ? null : ($blk['day'] ?? date('l', strtotime((string) $effectiveDate))),
            'slot'                 => $blk['slot'] ?? ($startTime !== null ? $startTime : 'Flexible'),
            'start_time'           => $startTime,
            'end_time'             => $endTime,
            'start_minutes'        => $startMinutes,
            'end_minutes'          => $endMinutes,
            'is_timed'             => $isTimed,
            'has_duration'         => $hasExplicitDuration,
            'is_untimed'           => !$hasExplicitDuration,
            'duration'             => $duration,
            'duration_formatted'   => $durationFormatted,
            'priority'             => $blk['priority'] ?? 'Medium',
            'status'               => $status,
            'is_completed'         => $isDone,
            'completion_criterion' => $blk['completion_criterion'] ?? '',
            'completion_note'      => $blk['completion_note'] ?? '',
            'completed_at'         => $blk['completed_at'] ?? null,
            'completion_history'   => $blk['completion_history'] ?? [],
            'notes'                => $cleanNotes,
            'origin'               => $blk['origin'] ?? ($isBlueprintBlock ? 'blueprint' : null),
            'blueprint_task_id'    => $blk['blueprint_task_id'] ?? null,
            'priority_reason'      => $blk['priority_reason'] ?? null,
            'source'               => $source,
            'source_label'         => $sourceLabel,
            'source_id'            => $sourceId,
            'source_url'           => $sourceUrl,
            'source_title'         => $blk['source_title'] ?? ($source === 'lesson' ? $title : $sourceLabel),
            'roadmap_priority_id'  => $blk['roadmap_priority_id'] ?? null,
            'review_item_uid'      => $blk['review_item_uid'] ?? null,
            'autopsy_entry_uid'    => $blk['autopsy_entry_uid'] ?? null,
            'is_autopsy_task'      => !empty($blk['is_autopsy_task']) || !empty($blk['autopsy_entry_uid']),
            'mentor_feedback_id'   => !empty($blk['mentor_feedback_id']) ? (int) $blk['mentor_feedback_id'] : null,
            'mentor_id'            => !empty($blk['mentor_id']) ? (int) $blk['mentor_id'] : null,
            'action_id'            => $blk['action_id'] ?? null,
            'created_at'           => $blk['created_at'] ?? null,
            'updated_at'           => $blk['updated_at'] ?? null,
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
            || (($payload['schedule_mode'] ?? '') === 'unscheduled');
        $date = trim(sanitize_text_field($payload['date'] ?? ''));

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
            'id'                   => $taskId,
            'title'                => $title,
            'subject'              => sanitize_text_field($payload['subject'] ?? 'General'),
            'chapter'              => $chapter,
            'subtopic'             => $subtopic,
            'sub_topic_id'         => $subTopicId,
            'objective'            => $objective,
            'task_type'            => sanitize_text_field($payload['task_type'] ?? ($source === 'lesson' ? 'Theory' : 'Study')),
            'scheduled_date'       => $scheduledDate,
            'day'                  => $dayName,
            'slot'                 => sanitize_text_field($payload['slot'] ?? ($startTime ?? 'Flexible')),
            'start_time'           => $startTime,
            'duration'             => $duration,
            'is_untimed'           => $isUntimed,
            'priority'             => sanitize_text_field($payload['priority'] ?? 'Medium'),
            'priority_reason'      => $priorityReason !== '' ? $priorityReason : null,
            'status'               => 'Not Started',
            'is_completed'         => false,
            'completion_criterion' => sanitize_textarea_field($payload['completion_criterion'] ?? ''),
            'completion_note'      => '',
            'completed_at'         => null,
            'completion_history'   => [],
            'notes'                => $notes,
            'source'               => $source,
            'source_id'            => $sourceId,
            'source_url'           => $sourceUrl,
            'source_title'         => sanitize_text_field($payload['source_title'] ?? $title),
            'roadmap_priority_id'  => !empty($payload['roadmap_priority_id']) ? sanitize_text_field((string) $payload['roadmap_priority_id']) : null,
            'review_item_uid'      => !empty($payload['review_item_uid']) ? sanitize_text_field((string) $payload['review_item_uid']) : null,
            'autopsy_entry_uid'    => !empty($payload['autopsy_entry_uid']) ? sanitize_text_field((string) $payload['autopsy_entry_uid']) : null,
            'is_autopsy_task'      => !empty($payload['is_autopsy_task']) || !empty($payload['autopsy_entry_uid']),
            'mentor_feedback_id'   => $mentorFeedbackId,
            'mentor_id'            => $mentorId,
            'action_id'            => $actionId,
            'created_at'           => $now,
            'updated_at'           => $now,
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
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $existingBlock) {
                        if (strtolower((string) ($existingBlock['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        if ((int) ($existingBlock['mentor_feedback_id'] ?? 0) === $mentorFeedbackId) {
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
                    if ((int) ($existingBlock['mentor_feedback_id'] ?? 0) === $mentorFeedbackId) {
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

        if ($actionId !== null && $actionId !== '') {
            if (!isset($data['action_ledger']) || !is_array($data['action_ledger'])) {
                $data['action_ledger'] = [];
            }
            $data['action_ledger'][$actionId] = [
                'task_id'      => $taskId,
                'payload_hash' => $requestFingerprint,
                'created_at'   => $now,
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
            'task'            => $this->normalizeTaskBlock($newBlock, $isUnscheduled ? null : $date),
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
        $resetCompletion = false;

        if ($isCompleted) {
            $titleChanged = ($newTitle !== (string) ($targetBlock['title'] ?? ''));
            $criterionChanged = ($newCriterion !== (string) ($targetBlock['completion_criterion'] ?? ''));
            $objectiveChanged = ($newObjective !== null && $newObjective !== (string) ($targetBlock['objective'] ?? ''));

            if ($titleChanged || $criterionChanged || $objectiveChanged) {
                if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
                    $targetBlock['completion_history'] = [];
                }
                $targetBlock['completion_history'][] = [
                    'timestamp'          => $targetBlock['completed_at'] ?? $now,
                    'action'             => 'completed',
                    'outcome'            => $targetBlock['completion_note'] ?? '',
                    'previous_title'     => $targetBlock['title'] ?? '',
                    'previous_objective' => $targetBlock['objective'] ?? '',
                    'previous_criterion' => $targetBlock['completion_criterion'] ?? '',
                    'confirmed'          => true,
                    'self_reported'      => true,
                ];
                $targetBlock['completion_history'][] = [
                    'timestamp' => $now,
                    'action'    => 'criterion_modified_reopened',
                    'note'      => 'Objective or completion condition updated; fresh completion required.',
                ];

                $targetBlock['is_completed'] = false;
                $targetBlock['status'] = 'Not Started';
                $targetBlock['completed_at'] = null;
                $targetBlock['completion_note'] = '';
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

        [$data, $currentRevision] = $this->getPlannerState($studentId);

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
        } elseif (array_key_exists('duration', $payload)) {
            $rawDur = $payload['duration'];
            if ($rawDur === null || $rawDur === '' || (is_numeric($rawDur) && (int) $rawDur === 0)) {
                $targetBlock['duration'] = null;
                $targetBlock['is_untimed'] = true;
            } else {
                $dur = (int) $rawDur;
                if ($dur < 5 || $dur > 480) {
                    throw new InvalidArgumentException('Duration must be between 5 and 480 minutes.');
                }
                $targetBlock['duration'] = $dur;
                $targetBlock['is_untimed'] = false;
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

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);

        return [
            'success'          => true,
            'task'             => $this->normalizeTaskBlock($targetBlock, $effectiveDate),
            'reset_completion' => $resetCompletion,
            'revision'         => $nextRevision,
            'message'          => $resetCompletion
                ? 'Task updated. Objective or completion criterion changed: fresh completion is required.'
                : ($moveToUnscheduled ? 'Task returned to unscheduled work.' : 'Task updated successfully.'),
        ];
    }

    /**
     * Record honest self-reported task completion.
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

        $now = wp_date('Y-m-d H:i:s');
        $cleanNote = sanitize_textarea_field($note);

        $targetBlock['is_completed'] = true;
        $targetBlock['status'] = 'Completed';
        $targetBlock['completed_at'] = $now;
        $targetBlock['completion_note'] = $cleanNote;
        $targetBlock['updated_at'] = $now;

        if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
            $targetBlock['completion_history'] = [];
        }
        $targetBlock['completion_history'][] = [
            'timestamp'           => $now,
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

        return [
            'success'  => true,
            'task'     => $this->normalizeTaskBlock($targetBlock, $foundDate),
            'revision' => $nextRevision,
            'message'  => 'Self-reported completion recorded successfully.',
        ];
    }

    /**
     * Reopen a completed task.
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

        $now = wp_date('Y-m-d H:i:s');
        $targetBlock['is_completed'] = false;
        $targetBlock['status'] = 'Not Started';
        $targetBlock['updated_at'] = $now;

        if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
            $targetBlock['completion_history'] = [];
        }
        $targetBlock['completion_history'][] = [
            'timestamp'             => $now,
            'action'                => 'reopened',
            'previous_completed_at' => $targetBlock['completed_at'] ?? null,
        ];

        if ($foundBucket === 'planner' && $foundDate !== null) {
            $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
        } else {
            $data['unscheduled'][$foundIndex] = $targetBlock;
        }

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);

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

        $nextRevision = $this->savePlannerState($studentId, $data, $currentRevision, $expectedRevision);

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
                : (is_array($payload['removed_task'] ?? null) ? $payload['removed_task'] : null));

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
        $schedDate = isset($snapshot['scheduled_date']) && is_string($snapshot['scheduled_date']) ? trim($snapshot['scheduled_date']) : '';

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

        // 2. Today / Overdue / Unscheduled Tasks: exclude student personal completion outcome notes
        foreach (['today_tasks', 'overdue_tasks', 'unscheduled_tasks'] as $taskListKey) {
            if (isset($planData[$taskListKey]) && is_array($planData[$taskListKey])) {
                foreach ($planData[$taskListKey] as &$task) {
                    if (is_array($task)) {
                        unset($task['completion_note'], $task['completion_history']);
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
                            unset($task['completion_note'], $task['completion_history']);
                        }
                    }
                }
            }
            unset($items, $task);
        }

        // 3. Week Schedule / Week Days: exclude student personal completion outcome notes
        if (isset($planData['week_schedule']) && is_array($planData['week_schedule'])) {
            foreach ($planData['week_schedule'] as &$day) {
                if (isset($day['blocks']) && is_array($day['blocks'])) {
                    foreach ($day['blocks'] as &$task) {
                        if (is_array($task)) {
                            unset($task['completion_note'], $task['completion_history']);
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
                            unset($task['completion_note'], $task['completion_history']);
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

        // Exclude personal completion notes from planner task blocks
        if (isset($plannerData['planner']) && is_array($plannerData['planner'])) {
            foreach ($plannerData['planner'] as $dt => &$dayData) {
                if (isset($dayData['blocks']) && is_array($dayData['blocks'])) {
                    foreach ($dayData['blocks'] as &$blk) {
                        if (is_array($blk)) {
                            unset($blk['completion_note'], $blk['completion_history'], $blk['action_payload_hash']);
                        }
                    }
                }
            }
            unset($dayData, $blk);
        }

        if (isset($plannerData['unscheduled']) && is_array($plannerData['unscheduled'])) {
            foreach ($plannerData['unscheduled'] as &$uBlk) {
                if (is_array($uBlk)) {
                    unset($uBlk['completion_note'], $uBlk['completion_history'], $uBlk['action_payload_hash']);
                }
            }
            unset($uBlk);
        }

        return $plannerData;
    }
}
