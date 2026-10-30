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
     * Retrieve the canonical planner data structure from UniversalToolRepository.
     */
    protected function getPlannerState(int $studentId): array {
        $stateObj = $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
        $data = $stateObj ? ($stateObj->data_decoded ?? (json_decode($stateObj->data ?? '', true) ?: [])) : [];
        $revision = $stateObj ? (int)($data['revision'] ?? 0) : 0;

        if (!isset($data['schemaVersion'])) {
            $data['schemaVersion'] = 2;
        }
        if (!isset($data['planner']) || !is_array($data['planner'])) {
            $data['planner'] = [];
        }
        if (!isset($data['assumptions']) || !is_array($data['assumptions'])) {
            $data['assumptions'] = [
                'weekly_availability_hours' => 28.5,
                'daily_availability_hours' => [
                    'Monday'    => 4.5,
                    'Tuesday'   => 4.5,
                    'Wednesday' => 4.5,
                    'Thursday'  => 4.5,
                    'Friday'    => 4.5,
                    'Saturday'  => 6.0,
                    'Sunday'    => 6.0,
                ],
            ];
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
     * Save updated planner data with atomic expected_revision protection.
     */
    protected function savePlannerState(int $studentId, array $data, int $currentRevision): void {
        $data['revision'] = $currentRevision + 1;
        $this->toolRepo->saveState(
            $studentId,
            'power_planner',
            'default',
            $data,
            'active',
            0.0,
            ['expected_revision' => $currentRevision]
        );
    }

    /**
     * Get the complete REFOCUS plan view model for a student.
     */
    public function getFullPlan(int $studentId, ?string $weekKey = null, ?string $selectedDate = null, bool $includeMentoring = true): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $tzKolkata = new DateTimeZone('Asia/Kolkata');
        $todayStr = wp_date('Y-m-d');
        $currentDateDt = new DateTimeImmutable($selectedDate ?: $todayStr, $tzKolkata);

        // Determine target week bounds
        if ($weekKey && preg_match('/^(\d{4})-W(\d{2})$/', $weekKey, $matches)) {
            $year = (int)$matches[1];
            $weekNum = (int)$matches[2];
            $weekDt = (new DateTimeImmutable('now', $tzKolkata))->setISODate($year, $weekNum, 1);
            $monday = $weekDt->format('Y-m-d');
            $sunday = $weekDt->modify('+6 days')->format('Y-m-d');
            $activeWeekKey = $weekKey;
        } else {
            $weekDt = $currentDateDt->modify('this week monday');
            $monday = $weekDt->format('Y-m-d');
            $sunday = $currentDateDt->modify('this week sunday')->format('Y-m-d');
            $activeWeekKey = $weekDt->format('o-\WW');
        }

        $allPlanner = $data['planner'];

        // 1. Today's Tasks
        $todayBlocks = $allPlanner[$todayStr]['blocks'] ?? [];
        $normalizedTodayTasks = [];
        foreach ($todayBlocks as $blk) {
            $normalizedTodayTasks[] = $this->normalizeTaskBlock($blk, $todayStr);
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

        $iterDt = new DateTimeImmutable($monday, $tzKolkata);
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
                $norm = $this->normalizeTaskBlock($blk, $dStr);
                $normBlocks[] = $norm;
                $dayMinutes += (int)$norm['duration'];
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
     * Normalize a task block into a rich, consistent representation.
     */
    protected function normalizeTaskBlock(array $blk, string $scheduledDate): array {
        $isDone = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
        $status = $blk['status'] ?? ($isDone ? 'Completed' : 'Not Started');
        if ($isDone && $status !== 'Completed') {
            $status = 'Completed';
        }

        $isBlueprintBlock = (!empty($blk['origin']) && $blk['origin'] === 'blueprint') || !empty($blk['blueprint_task_id']);
        $source = !empty($blk['source']) ? $blk['source'] : ($isBlueprintBlock ? 'blueprint' : 'planner');
        $sourceId = !empty($blk['source_id']) ? (int)$blk['source_id'] : null;
        $sourceUrl = $blk['source_url'] ?? null;
        if ($source === 'lesson' && $sourceId && empty($sourceUrl)) {
            $sourceUrl = '/dashboard/courses/lesson/' . $sourceId . '?return_to=plan';
        }

        $chapterLabel = !empty($blk['chapter']) ? $blk['chapter'] : '';
        $taskTypeLabel = !empty($blk['task_type']) ? $blk['task_type'] : 'Study';
        $title = !empty($blk['title'])
            ? $blk['title']
            : ($chapterLabel !== '' ? ($isBlueprintBlock ? "{$chapterLabel} — {$taskTypeLabel}" : $chapterLabel) : 'Study block');
        $duration = (int)(!empty($blk['duration']) ? $blk['duration'] : 25);

        $cleanNotes = isset($blk['notes']) ? trim((string) preg_replace('/\s*\[Blueprint:\s*[^\]]+\]\s*/', ' ', (string) $blk['notes'])) : '';

        return [
            'id'                   => $blk['id'] ?? ('tsk_' . uniqid()),
            'title'                => $title,
            'subject'              => !empty($blk['subject']) ? $blk['subject'] : 'General',
            'chapter'              => $chapterLabel !== '' ? $chapterLabel : $title,
            'task_type'            => $taskTypeLabel,
            'scheduled_date'       => $scheduledDate,
            'day'                  => $blk['day'] ?? date('l', strtotime($scheduledDate)),
            'slot'                 => $blk['slot'] ?? 'Flexible',
            'duration'             => $duration,
            'duration_formatted'   => $duration . ' min',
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
            'source_id'            => $sourceId,
            'source_url'           => $sourceUrl,
            'source_title'         => $blk['source_title'] ?? ($source === 'lesson' ? $title : ($source === 'blueprint' ? '90-Day Blueprint' : null)),
            'roadmap_priority_id'  => $blk['roadmap_priority_id'] ?? null,
            'mentor_feedback_id'   => !empty($blk['mentor_feedback_id']) ? (int)$blk['mentor_feedback_id'] : null,
            'mentor_id'            => !empty($blk['mentor_id']) ? (int)$blk['mentor_id'] : null,
            'action_id'            => $blk['action_id'] ?? null,
            'created_at'           => $blk['created_at'] ?? null,
            'updated_at'           => $blk['updated_at'] ?? null,
        ];
    }

    /**
     * Create a task inside power_planner.
     * Enforces deduplication and idempotent retry via action_id.
     */
    public function createTask(int $studentId, array $payload): array {
        $title = trim(sanitize_text_field($payload['title'] ?? ''));
        if (empty($title)) {
            throw new InvalidArgumentException('Task title is required.');
        }

        $date = trim(sanitize_text_field($payload['date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new InvalidArgumentException('Invalid scheduled date. Expected YYYY-MM-DD.');
        }
        $dateParts = explode('-', $date);
        if (!checkdate((int)$dateParts[1], (int)$dateParts[2], (int)$dateParts[0])) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }

        $duration = isset($payload['duration']) ? (int)$payload['duration'] : 25;
        if ($duration < 5 || $duration > 480) {
            throw new InvalidArgumentException('Duration must be between 5 and 480 minutes.');
        }

        $actionId = !empty($payload['action_id']) ? sanitize_text_field((string)$payload['action_id']) : null;
        $source = !empty($payload['source']) ? sanitize_text_field((string)$payload['source']) : 'external';
        $sourceId = !empty($payload['source_id']) ? (int)$payload['source_id'] : null;
        $sourceUrl = !empty($payload['source_url']) ? esc_url_raw($payload['source_url']) : null;
        if ($source === 'lesson' && $sourceId && empty($sourceUrl)) {
            $sourceUrl = '/dashboard/courses/lesson/' . $sourceId . '?return_to=plan';
        }

        $mentorFeedbackId = !empty($payload['mentor_feedback_id']) ? (int)$payload['mentor_feedback_id'] : null;
        $mentorId = !empty($payload['mentor_id']) ? (int)$payload['mentor_id'] : null;

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        // 0. Cross-date deduplication for mentor suggested next actions
        if ($mentorFeedbackId !== null && $mentorFeedbackId > 0) {
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $existingBlock) {
                        if (strtolower((string)($existingBlock['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        if ((int)($existingBlock['mentor_feedback_id'] ?? 0) === $mentorFeedbackId) {
                            return [
                                'success'         => true,
                                'task'            => $this->normalizeTaskBlock($existingBlock, (string)$dStr),
                                'already_existed' => true,
                                'message'         => 'Mentor suggested action is already scheduled.',
                            ];
                        }
                    }
                }
            }
        }

        // 1. Idempotency Check: if a task with the exact action_id already exists on this date, return it
        if (!empty($data['planner'][$date]['blocks']) && is_array($data['planner'][$date]['blocks'])) {
            foreach ($data['planner'][$date]['blocks'] as $existingBlock) {
                if ($actionId && ($existingBlock['action_id'] ?? null) === $actionId) {
                    return [
                        'success'         => true,
                        'task'            => $this->normalizeTaskBlock($existingBlock, $date),
                        'already_existed' => true,
                        'message'         => 'Task already scheduled (idempotent request).',
                    ];
                }
                // Double-click deduplication for identical lesson on identical date
                if ($source === 'lesson' && $sourceId && ($existingBlock['source_id'] ?? null) === $sourceId && ($existingBlock['source'] ?? null) === 'lesson' && $actionId) {
                    return [
                        'success'         => true,
                        'task'            => $this->normalizeTaskBlock($existingBlock, $date),
                        'already_existed' => true,
                        'message'         => 'Lesson is already scheduled for this date.',
                    ];
                }
            }
        }

        // 2. Build the new canonical task block
        $taskId = 'tsk_' . bin2hex(random_bytes(6));
        $now = wp_date('Y-m-d H:i:s');
        $dayName = wp_date('l', strtotime($date));

        $newBlock = [
            'id'                   => $taskId,
            'title'                => $title,
            'subject'              => sanitize_text_field($payload['subject'] ?? 'General'),
            'chapter'              => sanitize_text_field($payload['chapter'] ?? $title),
            'task_type'            => sanitize_text_field($payload['task_type'] ?? ($source === 'lesson' ? 'Theory' : 'Study')),
            'scheduled_date'       => $date,
            'day'                  => $dayName,
            'slot'                 => sanitize_text_field($payload['slot'] ?? 'Flexible'),
            'duration'             => $duration,
            'priority'             => sanitize_text_field($payload['priority'] ?? 'Medium'),
            'status'               => 'Not Started',
            'is_completed'         => false,
            'completion_criterion' => sanitize_textarea_field($payload['completion_criterion'] ?? ''),
            'completion_note'      => '',
            'completed_at'         => null,
            'completion_history'   => [],
            'source'               => $source,
            'source_id'            => $sourceId,
            'source_url'           => $sourceUrl,
            'source_title'         => sanitize_text_field($payload['source_title'] ?? $title),
            'roadmap_priority_id'  => !empty($payload['roadmap_priority_id']) ? sanitize_text_field((string)$payload['roadmap_priority_id']) : null,
            'mentor_feedback_id'   => $mentorFeedbackId,
            'mentor_id'            => $mentorId,
            'action_id'            => $actionId,
            'created_at'           => $now,
            'updated_at'           => $now,
        ];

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

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success'         => true,
            'task'            => $this->normalizeTaskBlock($newBlock, $date),
            'already_existed' => false,
            'message'         => 'Task successfully scheduled.',
        ];
    }

    /**
     * Authoritative completion-reset provenance rule shared across Weekly Planner (`updateTask`)
     * and 90-Day Blueprint handoffs (`BlueprintReadModelService::publishToPlanner`).
     *
     * When a completed task's objective (`title`) or `completion_criterion` changes,
     * the previous self-reported outcome is archived into `completion_history` and the task
     * resets to incomplete (`is_completed = false`, `status = 'Not Started'`), requiring fresh completion.
     *
     * @return array{block:array<string,mixed>,reset_completion:bool}
     */
    public static function applyCriterionChangeReset(
        array $targetBlock,
        string $newTitle,
        string $newCriterion,
        string $now
    ): array {
        $isCompleted = !empty($targetBlock['is_completed'])
            || in_array(strtolower((string) ($targetBlock['status'] ?? '')), ['completed', 'done', 'complete'], true);
        $resetCompletion = false;

        if ($isCompleted) {
            $titleChanged = ($newTitle !== (string) ($targetBlock['title'] ?? ''));
            $criterionChanged = ($newCriterion !== (string) ($targetBlock['completion_criterion'] ?? ''));

            if ($titleChanged || $criterionChanged) {
                if (!isset($targetBlock['completion_history']) || !is_array($targetBlock['completion_history'])) {
                    $targetBlock['completion_history'] = [];
                }
                $targetBlock['completion_history'][] = [
                    'timestamp'          => $targetBlock['completed_at'] ?? $now,
                    'action'             => 'completed',
                    'outcome'            => $targetBlock['completion_note'] ?? '',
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
     * Edit a task. If completed task's title or completion condition changes,
     * retain previous outcome in history and require fresh completion.
     */
    public function updateTask(int $studentId, array $payload): array {
        $taskId = sanitize_text_field($payload['task_id'] ?? '');
        if (empty($taskId)) {
            throw new InvalidArgumentException('Missing task_id.');
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $foundDate = null;
        $foundIndex = null;
        $targetBlock = null;

        foreach ($data['planner'] as $dStr => $dObj) {
            if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                foreach ($dObj['blocks'] as $idx => $blk) {
                    if (($blk['id'] ?? '') === $taskId) {
                        $foundDate = $dStr;
                        $foundIndex = $idx;
                        $targetBlock = $blk;
                        break 2;
                    }
                }
            }
        }

        if ($targetBlock === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        $now = wp_date('Y-m-d H:i:s');
        $newTitle = isset($payload['title']) ? trim(sanitize_text_field($payload['title'])) : ($targetBlock['title'] ?? '');
        $newCriterion = isset($payload['completion_criterion']) ? trim(sanitize_textarea_field($payload['completion_criterion'])) : ($targetBlock['completion_criterion'] ?? '');

        // If completed task's objective or completion criterion changed, reset completion and log history
        $resetOutcome = self::applyCriterionChangeReset($targetBlock, (string) $newTitle, (string) $newCriterion, $now);
        $targetBlock = $resetOutcome['block'];
        $resetCompletion = $resetOutcome['reset_completion'];

        // Apply field updates
        if (isset($payload['title'])) {
            $targetBlock['title'] = $newTitle;
            $targetBlock['chapter'] = $newTitle;
        }
        if (isset($payload['subject'])) {
            $targetBlock['subject'] = sanitize_text_field($payload['subject']);
        }
        if (isset($payload['duration'])) {
            $dur = (int)$payload['duration'];
            if ($dur >= 5 && $dur <= 480) {
                $targetBlock['duration'] = $dur;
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
        if (isset($payload['notes'])) {
            $targetBlock['notes'] = trim(sanitize_textarea_field((string) $payload['notes']));
        }
        if (isset($payload['completion_criterion'])) {
            $targetBlock['completion_criterion'] = $newCriterion;
        }
        if (array_key_exists('roadmap_priority_id', $payload)) {
            $targetBlock['roadmap_priority_id'] = !empty($payload['roadmap_priority_id']) ? sanitize_text_field((string)$payload['roadmap_priority_id']) : null;
        }
        $targetBlock['updated_at'] = $now;

        // Check if date was changed (rescheduled)
        $newDate = !empty($payload['new_date']) ? sanitize_text_field($payload['new_date']) : (!empty($payload['date']) ? sanitize_text_field($payload['date']) : $foundDate);
        if ($newDate !== $foundDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            // Remove from old date
            array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
            // Add to new date
            $targetBlock['scheduled_date'] = $newDate;
            $targetBlock['day'] = wp_date('l', strtotime($newDate));
            if (!isset($data['planner'][$newDate])) {
                $data['planner'][$newDate] = [
                    'day'    => $targetBlock['day'],
                    'blocks' => [],
                ];
            }
            if (!isset($data['planner'][$newDate]['blocks']) || !is_array($data['planner'][$newDate]['blocks'])) {
                $data['planner'][$newDate]['blocks'] = [];
            }
            $data['planner'][$newDate]['blocks'][] = $targetBlock;
            $effectiveDate = $newDate;
        } else {
            $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
            $effectiveDate = $foundDate;
        }

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success'          => true,
            'task'             => $this->normalizeTaskBlock($targetBlock, $effectiveDate),
            'reset_completion' => $resetCompletion,
            'message'          => $resetCompletion ? 'Task updated. Objective changed: fresh completion is required.' : 'Task updated successfully.',
        ];
    }

    /**
     * Record honest self-reported task completion.
     */
    public function recordCompletion(int $studentId, string $taskId, string $date, string $note, bool $confirmedCondition): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $foundDate = null;
        $foundIndex = null;
        $targetBlock = null;

        // Look on provided date first, then across all dates
        if (!empty($data['planner'][$date]['blocks'])) {
            foreach ($data['planner'][$date]['blocks'] as $idx => $blk) {
                if (($blk['id'] ?? '') === $taskId) {
                    $foundDate = $date;
                    $foundIndex = $idx;
                    $targetBlock = $blk;
                    break;
                }
            }
        }
        if ($targetBlock === null) {
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $idx => $blk) {
                        if (($blk['id'] ?? '') === $taskId) {
                            $foundDate = $dStr;
                            $foundIndex = $idx;
                            $targetBlock = $blk;
                            break 2;
                        }
                    }
                }
            }
        }

        if ($targetBlock === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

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

        $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success' => true,
            'task'    => $this->normalizeTaskBlock($targetBlock, $foundDate),
            'message' => 'Self-reported completion recorded successfully.',
        ];
    }

    /**
     * Reopen a completed task.
     */
    public function reopenTask(int $studentId, string $taskId, string $date): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $foundDate = null;
        $foundIndex = null;
        $targetBlock = null;

        if (!empty($data['planner'][$date]['blocks'])) {
            foreach ($data['planner'][$date]['blocks'] as $idx => $blk) {
                if (($blk['id'] ?? '') === $taskId) {
                    $foundDate = $date;
                    $foundIndex = $idx;
                    $targetBlock = $blk;
                    break;
                }
            }
        }
        if ($targetBlock === null) {
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $idx => $blk) {
                        if (($blk['id'] ?? '') === $taskId) {
                            $foundDate = $dStr;
                            $foundIndex = $idx;
                            $targetBlock = $blk;
                            break 2;
                        }
                    }
                }
            }
        }

        if ($targetBlock === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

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

        $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success' => true,
            'task'    => $this->normalizeTaskBlock($targetBlock, $foundDate),
            'message' => 'Task reopened.',
        ];
    }

    /**
     * Reschedule a task to a target date.
     */
    public function rescheduleTask(int $studentId, string $taskId, string $currentDate, string $targetDate): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
            throw new InvalidArgumentException('Invalid target_date.');
        }

        return $this->updateTask($studentId, [
            'task_id'  => $taskId,
            'date'     => $currentDate,
            'new_date' => $targetDate,
        ]);
    }

    /**
     * Cancel or delete a task from the planner.
     */
    public function cancelOrDeleteTask(int $studentId, string $taskId, string $date, string $action = 'cancel'): array {
        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $foundDate = null;
        $foundIndex = null;
        $targetBlock = null;

        if (!empty($data['planner'][$date]['blocks'])) {
            foreach ($data['planner'][$date]['blocks'] as $idx => $blk) {
                if (($blk['id'] ?? '') === $taskId) {
                    $foundDate = $date;
                    $foundIndex = $idx;
                    $targetBlock = $blk;
                    break;
                }
            }
        }
        if ($targetBlock === null) {
            foreach ($data['planner'] as $dStr => $dObj) {
                if (!empty($dObj['blocks']) && is_array($dObj['blocks'])) {
                    foreach ($dObj['blocks'] as $idx => $blk) {
                        if (($blk['id'] ?? '') === $taskId) {
                            $foundDate = $dStr;
                            $foundIndex = $idx;
                            $targetBlock = $blk;
                            break 2;
                        }
                    }
                }
            }
        }

        if ($targetBlock === null) {
            throw new RuntimeException("Task '{$taskId}' not found.");
        }

        if ($action === 'delete') {
            array_splice($data['planner'][$foundDate]['blocks'], $foundIndex, 1);
            $msg = 'Task permanently removed from plan.';
        } else {
            $targetBlock['status'] = 'Cancelled';
            $targetBlock['updated_at'] = wp_date('Y-m-d H:i:s');
            $data['planner'][$foundDate]['blocks'][$foundIndex] = $targetBlock;
            $msg = 'Task cancelled.';
        }

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success' => true,
            'message' => $msg,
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
     * Save declared study availability hours.
     */
    public function saveAvailability(int $studentId, float $weeklyHours, array $dailyHours): array {
        if ($weeklyHours < 1.0 || $weeklyHours > 100.0) {
            throw new InvalidArgumentException('Weekly availability must be between 1 and 100 hours.');
        }

        [$data, $currentRevision] = $this->getPlannerState($studentId);

        $cleanDaily = [];
        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        foreach ($validDays as $d) {
            $h = isset($dailyHours[$d]) ? (float)$dailyHours[$d] : ($d === 'Saturday' || $d === 'Sunday' ? 6.0 : 4.5);
            $cleanDaily[$d] = max(0.5, min(16.0, $h));
        }

        $data['assumptions'] = [
            'weekly_availability_hours' => round($weeklyHours, 1),
            'daily_availability_hours'  => $cleanDaily,
            'updated_at'                => wp_date('Y-m-d H:i:s'),
        ];

        $this->savePlannerState($studentId, $data, $currentRevision);

        return [
            'success'     => true,
            'assumptions' => $data['assumptions'],
            'message'     => 'Study availability updated.',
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

        // 2. Today / Overdue Tasks: exclude student personal completion outcome notes
        if (isset($planData['today_tasks']) && is_array($planData['today_tasks'])) {
            foreach ($planData['today_tasks'] as &$task) {
                if (is_array($task)) {
                    unset($task['completion_note'], $task['completion_history']);
                }
            }
            unset($task);
        }
        if (isset($planData['overdue_tasks']) && is_array($planData['overdue_tasks'])) {
            foreach ($planData['overdue_tasks'] as &$task) {
                if (is_array($task)) {
                    unset($task['completion_note'], $task['completion_history']);
                }
            }
            unset($task);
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
        unset($plannerData['mentoring']);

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
                            unset($blk['completion_note'], $blk['completion_history']);
                        }
                    }
                }
            }
            unset($dayData, $blk);
        }

        return $plannerData;
    }
}
