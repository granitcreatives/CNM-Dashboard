<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * Authoritative service for REFOCUS Rank Snapshot ("Topic readiness assessment").
 *
 * Upgrades the existing `rank_snapshot` universal tool (`wp_cnm_universal_tool_states`,
 * `tool_type = 'rank_snapshot'`, `tool_key = 'default'`) with backward-compatible
 * subtopic assessment, per-item optimistic concurrency & idempotent retries, Clear + Undo,
 * separate question-level REINFORCE evidence, and read-only priority preview.
 */
class RankSnapshotService
{
    public const VALID_RATINGS = ['N/A', 'C', 'B', 'A'];

    public const SUBJECT_META = [
        'Physics' => [
            'subject_id'  => 2,
            'subject_key' => 'physics',
            'label'       => 'Physics',
        ],
        'Chemistry' => [
            'subject_id'  => 3,
            'subject_key' => 'chemistry',
            'label'       => 'Chemistry',
        ],
        'Mathematics' => [
            'subject_id'  => 1,
            'subject_key' => 'mathematics',
            'label'       => 'Mathematics',
        ],
        'Biology' => [
            'subject_id'  => 4,
            'subject_key' => 'biology',
            'label'       => 'Biology',
        ],
    ];

    protected UniversalToolRepository $toolRepo;
    protected EntitlementRepository $entitlementRepo;
    protected CourseRepository $courseRepo;
    protected PracticeLoopRepository $practiceRepo;
    protected RefocusHomeService $homeService;
    protected MentorWorkflowService $mentorService;
    protected wpdb $wpdb;
    protected DateTimeZone $timezone;

    /**
     * Non-destructive simulated failures for verification (`rank_snapshot`, `evidence`, `priorities`).
     *
     * @var array<string, string>
     */
    protected array $simulatedFailures = [];

    public function __construct(
        ?UniversalToolRepository $toolRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?CourseRepository $courseRepo = null,
        ?PracticeLoopRepository $practiceRepo = null,
        ?RefocusHomeService $homeService = null,
        ?MentorWorkflowService $mentorService = null,
        ?wpdb $wpdb = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->toolRepo = $toolRepo ?? (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : new UniversalToolRepository());
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($this->wpdb));
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : new CourseRepository($this->entitlementRepo, $this->wpdb));
        $this->practiceRepo = $practiceRepo ?? (function_exists('cnm_app') ? cnm_app(PracticeLoopRepository::class) : new PracticeLoopRepository($this->wpdb));
        $this->mentorService = $mentorService ?? (function_exists('cnm_app') ? cnm_app(MentorWorkflowService::class) : new MentorWorkflowService());
        $this->homeService = $homeService ?? (
            function_exists('cnm_app')
                ? (cnm_app(RefocusHomeService::class) ?: new RefocusHomeService($this->toolRepo, $this->entitlementRepo, $this->courseRepo))
                : new RefocusHomeService($this->toolRepo, $this->entitlementRepo, $this->courseRepo)
        );
        $this->timezone = new DateTimeZone('Asia/Kolkata');
    }

    public function setSimulatedFailure(string $sourceKey, string $message): void
    {
        $this->simulatedFailures[$sourceKey] = $message;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    /**
     * Exact Section 4 rating definitions in canonical N/A -> C -> B -> A order.
     *
     * @return array<int, array<string, string>>
     */
    public static function getRatingDefinitions(): array
    {
        return [
            [
                'code'        => 'N/A',
                'tone'        => 'na',
                'short_label' => 'N/A — Not started',
                'definition'  => 'Not yet taught, read or started.',
            ],
            [
                'code'        => 'C',
                'tone'        => 'c',
                'short_label' => 'C — Concept gap',
                'definition'  => 'Cannot understand the concepts.',
            ],
            [
                'code'        => 'B',
                'tone'        => 'b',
                'short_label' => 'B — Application gap',
                'definition'  => 'Understands concepts but cannot solve advanced questions.',
            ],
            [
                'code'        => 'A',
                'tone'        => 'a',
                'short_label' => 'A — Strong readiness',
                'definition'  => 'Understands concepts and can solve the toughest problems.',
            ],
        ];
    }

    /**
     * Build complete authoritative Rank Snapshot view model for initial page render & GET /refocus/rank-snapshot.
     *
     * @return array<string, mixed>
     */
    public function getViewModel(
        int $studentId,
        bool $isParentViewer = false,
        ?string $requestedSubject = null,
        ?string $requestedChapter = null
    ): array {
        $studentUser = get_userdata($studentId);
        $studentName = ($studentUser && !empty($studentUser->display_name))
            ? (string) $studentUser->display_name
            : 'Student';
        $initials = $this->computeInitials($studentName);

        $syllabusMeta = $this->resolveStudentSyllabusMeta($studentId);
        try {
            $navigation = $this->homeService->buildProgramNavigation($studentId, $isParentViewer, 'rank_snapshot');
        } catch (\Throwable $navErr) {
            $navigation = [
                'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#today')],
                'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => true],
                'groups'            => [],
                'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')],
            ];
        }
        try {
            $assignedMentor = !$isParentViewer ? $this->mentorService->getAssignedMentorForStudent($studentId) : null;
        } catch (\Throwable $mentorErr) {
            $assignedMentor = null;
        }
        $mentorHeader = $this->buildMentorHeader($assignedMentor, $isParentViewer);

        if (isset($this->simulatedFailures['rank_snapshot']) || isset($this->simulatedFailures['all'])) {
            $err = $this->simulatedFailures['rank_snapshot'] ?? $this->simulatedFailures['all'];
            return $this->buildUnavailableViewModel(
                $studentId,
                $studentName,
                $initials,
                $isParentViewer,
                $syllabusMeta,
                $navigation,
                $mentorHeader,
                $err
            );
        }

        try {
            $rawState = $this->runCheckedDbCall(
                fn() => $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default'),
                'Failed to read Rank Snapshot state'
            );
            $rankData = $this->decodeRankStateRow($rawState);
            $docRevision = (int) ($rankData['revision'] ?? 0);
        } catch (\Throwable $stateErr) {
            return $this->buildUnavailableViewModel(
                $studentId,
                $studentName,
                $initials,
                $isParentViewer,
                $syllabusMeta,
                $navigation,
                $mentorHeader,
                $stateErr->getMessage()
            );
        }

        $evidenceUnavailable = isset($this->simulatedFailures['evidence']);
        if ($evidenceUnavailable) {
            $evidenceMap = ['by_subtopic' => [], 'by_topic' => [], 'unavailable' => true];
        } else {
            try {
                $evidenceMap = $this->buildEvidenceMapForStudent($studentId);
            } catch (\Throwable $evErr) {
                $evidenceUnavailable = true;
                $evidenceMap = ['by_subtopic' => [], 'by_topic' => [], 'unavailable' => true];
            }
        }

        try {
            $assessment = $this->buildSyllabusAssessmentTree($studentId, $syllabusMeta, $rankData, $evidenceMap);
        } catch (\Throwable $treeErr) {
            return $this->buildUnavailableViewModel(
                $studentId,
                $studentName,
                $initials,
                $isParentViewer,
                $syllabusMeta,
                $navigation,
                $mentorHeader,
                $treeErr->getMessage()
            );
        }

        // Determine active subject & active chapter
        $subjects = $assessment['subjects'];
        $activeSubjectKey = $subjects[0]['subject_key'] ?? 'physics';
        if ($requestedSubject !== null && trim($requestedSubject) !== '') {
            $reqSubClean = strtolower(trim($requestedSubject));
            foreach ($subjects as $sObj) {
                if ($sObj['subject_key'] === $reqSubClean || strtolower($sObj['subject_name']) === $reqSubClean) {
                    $activeSubjectKey = $sObj['subject_key'];
                    break;
                }
            }
        }

        $activeChapId = null;
        if ($requestedChapter !== null && trim($requestedChapter) !== '') {
            $reqChapClean = trim($requestedChapter);
            foreach ($subjects as $sObj) {
                foreach ($sObj['chapters'] as $chObj) {
                    if ($chObj['chap_id'] === $reqChapClean) {
                        $activeSubjectKey = $sObj['subject_key'];
                        $activeChapId = $chObj['chap_id'];
                        break 2;
                    }
                }
            }
        }

        if ($activeChapId === null) {
            foreach ($subjects as $sObj) {
                if ($sObj['subject_key'] !== $activeSubjectKey) {
                    continue;
                }
                // Prefer first partially rated chapter, else first unrated chapter, else first chapter
                foreach ($sObj['chapters'] as $chObj) {
                    if ($chObj['coverage_state'] === 'partially_rated') {
                        $activeChapId = $chObj['chap_id'];
                        break;
                    }
                }
                if ($activeChapId === null) {
                    foreach ($sObj['chapters'] as $chObj) {
                        if ($chObj['coverage_state'] === 'unrated') {
                            $activeChapId = $chObj['chap_id'];
                            break;
                        }
                    }
                }
                if ($activeChapId === null && !empty($sObj['chapters'])) {
                    $activeChapId = $sObj['chapters'][0]['chap_id'];
                }
                break;
            }
        }

        $hasAnySavedRatings = ($assessment['totals']['total_explicit_ratings'] > 0);

        return [
            'status'               => 'ok',
            'document_revision'    => $docRevision,
            'can_edit'             => !$isParentViewer,
            'evidence_unavailable' => $evidenceUnavailable,
            'student'              => [
                'id'             => $studentId,
                'display_name'   => $studentName,
                'initials'       => $initials,
                'is_parent_view' => $isParentViewer,
                'exam'           => $syllabusMeta['exam'],
                'classes'        => $syllabusMeta['classes'],
                'class_label'    => $syllabusMeta['class_label'],
            ],
            'navigation'           => $navigation,
            'mentor_header'        => $mentorHeader,
            'header'               => [
                'breadcrumb_root' => 'REFOCUS',
                'breadcrumb_root_url' => site_url('/dashboard/refocus'),
                'breadcrumb_leaf' => 'Rank Snapshot',
                'title'           => 'Rank Snapshot',
                'subtitle'        => 'Topic readiness assessment',
                'helper_copy'     => 'Rate one chapter at a time. Your ratings help shape your plan.',
            ],
            'rating_guide'         => [
                'expanded_by_default' => !$hasAnySavedRatings,
                'has_saved_ratings'   => $hasAnySavedRatings,
                'options'             => self::getRatingDefinitions(),
                'unrated_note'        => 'Unrated is different from N/A.',
                'self_report_note'    => 'These are student self-assessments, not verified mastery.',
            ],
            'active_subject_key'   => $activeSubjectKey,
            'active_chap_id'       => $activeChapId,
            'subjects'             => $subjects,
            'coverage_totals'      => $assessment['totals'],
            'content_gap_report'   => $assessment['content_gap_report'],
            'links'                => [
                'refocus_home'   => site_url('/dashboard/refocus'),
                'weekly_planner' => site_url('/dashboard?refocus_tab=week#plan'),
                'blueprint'      => site_url('/dashboard#refocus-blueprint'),
            ],
        ];
    }

    /**
     * Per-item atomic rating mutation (N/A, C, B, A).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function rateItem(int $studentId, array $params): array
    {
        $actionId = trim((string) ($params['action_id'] ?? ''));
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $itemScope = strtolower(trim((string) ($params['item_scope'] ?? 'subtopic')));
        if (!in_array($itemScope, ['subtopic', 'chapter'], true)) {
            throw new InvalidArgumentException('Invalid item_scope. Expected subtopic or chapter.');
        }

        $itemId = trim((string) ($params['item_id'] ?? ''));
        if ($itemId === '') {
            throw new InvalidArgumentException('item_id is required.');
        }

        $rawRating = $params['rating'] ?? null;
        if (!is_string($rawRating)) {
            throw new InvalidArgumentException('Invalid rating value. Allowed values: N/A, C, B, A.');
        }
        $rating = strtoupper(trim($rawRating));
        if (!in_array($rating, self::VALID_RATINGS, true)) {
            throw new InvalidArgumentException('Invalid rating value. Allowed values: N/A, C, B, A.');
        }

        $expectedItemRevision = array_key_exists('expected_item_revision', $params) && $params['expected_item_revision'] !== null && $params['expected_item_revision'] !== ''
            ? (int) $params['expected_item_revision']
            : null;
        $forceOverwrite = !empty($params['force_resolve_conflict']);

        $canonicalTarget = $this->validateCanonicalAssessmentItem($studentId, $itemScope, $itemId);

        $payloadForHash = [
            'op'         => 'rate',
            'item_scope' => $itemScope,
            'item_id'    => $itemId,
            'rating'     => $rating,
        ];
        $payloadHash = hash('sha256', wp_json_encode($payloadForHash));

        return $this->withStudentLock($studentId, function () use (
            $studentId,
            $actionId,
            $itemScope,
            $itemId,
            $rating,
            $expectedItemRevision,
            $forceOverwrite,
            $canonicalTarget,
            $payloadHash
        ): array {
            $replay = $this->checkIdempotentActionLedger($studentId, $actionId, $payloadHash);
            if ($replay !== null) {
                return $replay;
            }

            $this->wpdb->query('START TRANSACTION');
            try {
                $replayTx = $this->checkIdempotentActionLedger($studentId, $actionId, $payloadHash, true);
                if ($replayTx !== null) {
                    $this->wpdb->query('COMMIT');
                    return $replayTx;
                }

                $lockedRow = $this->lockCurrentRankStateRow($studentId);
                $rankData = $this->decodeRankStateArray($lockedRow);
                $currentEntry = $this->extractCurrentItemEntry($rankData, $itemScope, $itemId, $canonicalTarget);

                if (
                    !$forceOverwrite
                    && $expectedItemRevision !== null
                    && $expectedItemRevision !== $currentEntry['item_revision']
                ) {
                    $this->wpdb->query('ROLLBACK');
                    return [
                        'conflict'         => true,
                        'http_status'      => 409,
                        'error_code'       => 'item_revision_conflict',
                        'message'          => 'A newer rating was saved in another tab or session. Choose which rating to keep.',
                        'item_scope'       => $itemScope,
                        'item_id'          => $itemId,
                        'chap_id'          => $canonicalTarget['chap_id'],
                        'attempted_rating' => $rating,
                        'server_item'      => $currentEntry,
                    ];
                }

                $nowIso = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                $nextItemRevision = $currentEntry['item_revision'] + 1;
                $nextDocRevision = ((int) ($rankData['revision'] ?? 0)) + 1;

                if ($itemScope === 'subtopic') {
                    if (!isset($rankData['subtopic_grades']) || !is_array($rankData['subtopic_grades'])) {
                        $rankData['subtopic_grades'] = [];
                    }
                    if (!isset($rankData['subtopic_ratings']) || !is_array($rankData['subtopic_ratings'])) {
                        $rankData['subtopic_ratings'] = [];
                    }
                    $rankData['subtopic_grades'][$itemId] = $rating;
                    // Also clean any nested chap_id key if a fixture wrote nested subtopic_grades[$chapId][$itemId]
                    $chapId = $canonicalTarget['chap_id'];
                    if (isset($rankData['subtopic_grades'][$chapId]) && is_array($rankData['subtopic_grades'][$chapId])) {
                        $rankData['subtopic_grades'][$chapId][$itemId] = $rating;
                    }
                    $rankData['subtopic_ratings'][$itemId] = [
                        'sub_topic_id'    => (int) $itemId,
                        'topic_id'        => (int) ($canonicalTarget['topic_id'] ?? 0),
                        'chap_id'         => $chapId,
                        'rating'          => $rating,
                        'rated_at'        => $nowIso,
                        'item_revision'   => $nextItemRevision,
                        'previous_rating' => $currentEntry['rating'],
                    ];
                } else {
                    if (!isset($rankData['grades']) || !is_array($rankData['grades'])) {
                        $rankData['grades'] = [];
                    }
                    if (!isset($rankData['chapter_ratings']) || !is_array($rankData['chapter_ratings'])) {
                        $rankData['chapter_ratings'] = [];
                    }
                    $rankData['grades'][$itemId] = $rating;
                    $rankData['chapter_ratings'][$itemId] = [
                        'chap_id'         => $itemId,
                        'rating'          => $rating,
                        'rated_at'        => $nowIso,
                        'item_revision'   => $nextItemRevision,
                        'previous_rating' => $currentEntry['rating'],
                    ];
                }

                $rankData['revision'] = $nextDocRevision;
                $rankData['explicit_na_confirmed'] = true;
                $rankData['origin'] = !empty($rankData['origin']) ? (string) $rankData['origin'] : 'student-reported';
                $rankData['last_updated'] = $nowIso;
                $rankData['total_assessed'] = $this->countTotalExplicitItemsInDocument($rankData);

                $statusToKeep = ($lockedRow && !empty($lockedRow['status'])) ? (string) $lockedRow['status'] : 'active';
                $saved = $this->toolRepo->saveState($studentId, 'rank_snapshot', 'default', $rankData, $statusToKeep);
                if (!$saved) {
                    throw new RuntimeException('Failed to persist Rank Snapshot rating.');
                }

                $responsePayload = $this->buildMutationSuccessPayload(
                    $studentId,
                    $rankData,
                    $itemScope,
                    $itemId,
                    $canonicalTarget['chap_id'],
                    'saved',
                    'Saved to your workspace.',
                    [
                        'previous_rating' => $currentEntry['rating'],
                    ]
                );

                $this->recordIdempotentAction(
                    $studentId,
                    $actionId,
                    'rate',
                    $itemScope,
                    $itemId,
                    $payloadHash,
                    $nextDocRevision,
                    $nextItemRevision,
                    $responsePayload
                );

                $this->wpdb->query('COMMIT');
                return $responsePayload;
            } catch (\Throwable $e) {
                $this->wpdb->query('ROLLBACK');
                throw $e;
            }
        });
    }

    /**
     * Per-item atomic Clear rating mutation (sets item to Unrated, NOT N/A; preserves test evidence & history).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function clearItem(int $studentId, array $params): array
    {
        $actionId = trim((string) ($params['action_id'] ?? ''));
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $itemScope = strtolower(trim((string) ($params['item_scope'] ?? 'subtopic')));
        if (!in_array($itemScope, ['subtopic', 'chapter'], true)) {
            throw new InvalidArgumentException('Invalid item_scope. Expected subtopic or chapter.');
        }

        $itemId = trim((string) ($params['item_id'] ?? ''));
        if ($itemId === '') {
            throw new InvalidArgumentException('item_id is required.');
        }

        $expectedItemRevision = array_key_exists('expected_item_revision', $params) && $params['expected_item_revision'] !== null && $params['expected_item_revision'] !== ''
            ? (int) $params['expected_item_revision']
            : null;
        $forceOverwrite = !empty($params['force_resolve_conflict']);

        $canonicalTarget = $this->validateCanonicalAssessmentItem($studentId, $itemScope, $itemId);

        $payloadForHash = [
            'op'         => 'clear',
            'item_scope' => $itemScope,
            'item_id'    => $itemId,
        ];
        $payloadHash = hash('sha256', wp_json_encode($payloadForHash));

        return $this->withStudentLock($studentId, function () use (
            $studentId,
            $actionId,
            $itemScope,
            $itemId,
            $expectedItemRevision,
            $forceOverwrite,
            $canonicalTarget,
            $payloadHash
        ): array {
            $replay = $this->checkIdempotentActionLedger($studentId, $actionId, $payloadHash);
            if ($replay !== null) {
                return $replay;
            }

            $this->wpdb->query('START TRANSACTION');
            try {
                $replayTx = $this->checkIdempotentActionLedger($studentId, $actionId, $payloadHash, true);
                if ($replayTx !== null) {
                    $this->wpdb->query('COMMIT');
                    return $replayTx;
                }

                $lockedRow = $this->lockCurrentRankStateRow($studentId);
                $rankData = $this->decodeRankStateArray($lockedRow);
                $currentEntry = $this->extractCurrentItemEntry($rankData, $itemScope, $itemId, $canonicalTarget);

                if (
                    !$forceOverwrite
                    && $expectedItemRevision !== null
                    && $expectedItemRevision !== $currentEntry['item_revision']
                ) {
                    $this->wpdb->query('ROLLBACK');
                    return [
                        'conflict'         => true,
                        'http_status'      => 409,
                        'error_code'       => 'item_revision_conflict',
                        'message'          => 'This item changed in another tab before clearing. Review the current rating.',
                        'item_scope'       => $itemScope,
                        'item_id'          => $itemId,
                        'chap_id'          => $canonicalTarget['chap_id'],
                        'attempted_rating' => null,
                        'server_item'      => $currentEntry,
                    ];
                }

                // If item is already unrated, do not write duplicate universal_tool_history snapshots
                if ($currentEntry['rating'] === null) {
                    $docRev = (int) ($rankData['revision'] ?? 0);
                    $noopResponse = $this->buildMutationSuccessPayload(
                        $studentId,
                        $rankData,
                        $itemScope,
                        $itemId,
                        $canonicalTarget['chap_id'],
                        'cleared',
                        'Rating cleared',
                        [
                            'cleared_rating'         => $currentEntry['previous_rating'],
                            'undo_expected_revision' => $currentEntry['item_revision'],
                            'already_unrated'        => true,
                        ]
                    );
                    $this->recordIdempotentAction(
                        $studentId,
                        $actionId,
                        'clear',
                        $itemScope,
                        $itemId,
                        $payloadHash,
                        $docRev,
                        $currentEntry['item_revision'],
                        $noopResponse
                    );
                    $this->wpdb->query('COMMIT');
                    return $noopResponse;
                }

                $clearedFromRating = $currentEntry['rating'];
                $clearedFromRatedAt = $currentEntry['rated_at'];
                $nowIso = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                $nextItemRevision = $currentEntry['item_revision'] + 1;
                $nextDocRevision = ((int) ($rankData['revision'] ?? 0)) + 1;

                if ($itemScope === 'subtopic') {
                    if (isset($rankData['subtopic_grades']) && is_array($rankData['subtopic_grades'])) {
                        unset($rankData['subtopic_grades'][$itemId]);
                        $chapId = $canonicalTarget['chap_id'];
                        if (isset($rankData['subtopic_grades'][$chapId]) && is_array($rankData['subtopic_grades'][$chapId])) {
                            unset($rankData['subtopic_grades'][$chapId][$itemId]);
                        }
                    }
                    if (!isset($rankData['subtopic_ratings']) || !is_array($rankData['subtopic_ratings'])) {
                        $rankData['subtopic_ratings'] = [];
                    }
                    $rankData['subtopic_ratings'][$itemId] = [
                        'sub_topic_id'            => (int) $itemId,
                        'topic_id'                => (int) ($canonicalTarget['topic_id'] ?? 0),
                        'chap_id'                 => $canonicalTarget['chap_id'],
                        'rating'                  => null,
                        'rated_at'                => null,
                        'item_revision'           => $nextItemRevision,
                        'previous_rating'         => $clearedFromRating,
                        'previous_rated_at'       => $clearedFromRatedAt,
                        'cleared_at'              => $nowIso,
                    ];
                } else {
                    if (isset($rankData['grades']) && is_array($rankData['grades'])) {
                        unset($rankData['grades'][$itemId]);
                    }
                    if (!isset($rankData['chapter_ratings']) || !is_array($rankData['chapter_ratings'])) {
                        $rankData['chapter_ratings'] = [];
                    }
                    $rankData['chapter_ratings'][$itemId] = [
                        'chap_id'                 => $itemId,
                        'rating'                  => null,
                        'rated_at'                => null,
                        'item_revision'           => $nextItemRevision,
                        'previous_rating'         => $clearedFromRating,
                        'previous_rated_at'       => $clearedFromRatedAt,
                        'cleared_at'              => $nowIso,
                    ];
                }

                $rankData['revision'] = $nextDocRevision;
                $rankData['explicit_na_confirmed'] = true;
                $rankData['last_updated'] = $nowIso;
                $rankData['total_assessed'] = $this->countTotalExplicitItemsInDocument($rankData);

                $statusToKeep = ($lockedRow && !empty($lockedRow['status'])) ? (string) $lockedRow['status'] : 'active';
                $saved = $this->toolRepo->saveState($studentId, 'rank_snapshot', 'default', $rankData, $statusToKeep);
                if (!$saved) {
                    throw new RuntimeException('Failed to clear Rank Snapshot rating.');
                }

                $responsePayload = $this->buildMutationSuccessPayload(
                    $studentId,
                    $rankData,
                    $itemScope,
                    $itemId,
                    $canonicalTarget['chap_id'],
                    'cleared',
                    'Rating cleared',
                    [
                        'cleared_rating'         => $clearedFromRating,
                        'cleared_rated_at'       => $clearedFromRatedAt,
                        'undo_expected_revision' => $nextItemRevision,
                    ]
                );

                $this->recordIdempotentAction(
                    $studentId,
                    $actionId,
                    'clear',
                    $itemScope,
                    $itemId,
                    $payloadHash,
                    $nextDocRevision,
                    $nextItemRevision,
                    $responsePayload
                );

                $this->wpdb->query('COMMIT');
                return $responsePayload;
            } catch (\Throwable $e) {
                $this->wpdb->query('ROLLBACK');
                throw $e;
            }
        });
    }

    /**
     * Undo a cleared rating with strict revision precondition so Undo never overwrites
     * a newer rating saved from another action or tab.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function undoClearItem(int $studentId, array $params): array
    {
        $actionId = trim((string) ($params['action_id'] ?? ''));
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $itemScope = strtolower(trim((string) ($params['item_scope'] ?? 'subtopic')));
        if (!in_array($itemScope, ['subtopic', 'chapter'], true)) {
            throw new InvalidArgumentException('Invalid item_scope. Expected subtopic or chapter.');
        }

        $itemId = trim((string) ($params['item_id'] ?? ''));
        if ($itemId === '') {
            throw new InvalidArgumentException('item_id is required.');
        }

        if (!array_key_exists('expected_item_revision', $params) || $params['expected_item_revision'] === null || $params['expected_item_revision'] === '') {
            throw new InvalidArgumentException('expected_item_revision is required for Undo.');
        }
        $expectedItemRevision = (int) $params['expected_item_revision'];

        $requestedRestore = isset($params['restore_rating']) ? strtoupper(trim((string) $params['restore_rating'])) : null;
        if ($requestedRestore !== null && $requestedRestore !== '' && !in_array($requestedRestore, self::VALID_RATINGS, true)) {
            throw new InvalidArgumentException('Invalid restore_rating value.');
        }

        $canonicalTarget = $this->validateCanonicalAssessmentItem($studentId, $itemScope, $itemId);

        $payloadForHash = [
            'op'                     => 'undo',
            'item_scope'             => $itemScope,
            'item_id'                => $itemId,
            'expected_item_revision' => $expectedItemRevision,
            'restore_rating'         => $requestedRestore,
        ];
        $payloadHash = hash('sha256', wp_json_encode($payloadForHash));

        return $this->withStudentLock($studentId, function () use (
            $studentId,
            $actionId,
            $itemScope,
            $itemId,
            $expectedItemRevision,
            $requestedRestore,
            $canonicalTarget,
            $payloadHash
        ): array {
            $replay = $this->checkIdempotentActionLedger($studentId, $actionId, $payloadHash);
            if ($replay !== null) {
                return $replay;
            }

            $this->wpdb->query('START TRANSACTION');
            try {
                $replayTx = $this->checkIdempotentActionLedger($studentId, $actionId, $payloadHash, true);
                if ($replayTx !== null) {
                    $this->wpdb->query('COMMIT');
                    return $replayTx;
                }

                $lockedRow = $this->lockCurrentRankStateRow($studentId);
                $rankData = $this->decodeRankStateArray($lockedRow);
                $currentEntry = $this->extractCurrentItemEntry($rankData, $itemScope, $itemId, $canonicalTarget);

                // Strict precondition: item revision must match the clear revision AND item must still be unrated
                if ($currentEntry['item_revision'] !== $expectedItemRevision || $currentEntry['rating'] !== null) {
                    $this->wpdb->query('ROLLBACK');
                    return [
                        'conflict'    => true,
                        'http_status' => 409,
                        'error_code'  => 'undo_superseded',
                        'message'     => 'Undo was skipped because a newer rating change already occurred on this topic.',
                        'item_scope'  => $itemScope,
                        'item_id'     => $itemId,
                        'chap_id'     => $canonicalTarget['chap_id'],
                        'server_item' => $currentEntry,
                    ];
                }

                $ratingToRestore = $currentEntry['previous_rating'] ?? $requestedRestore;
                if ($ratingToRestore === null || !in_array($ratingToRestore, self::VALID_RATINGS, true)) {
                    throw new InvalidArgumentException('No previous rating available to restore for this item.');
                }

                $restoredRatedAt = !empty($currentEntry['previous_rated_at'])
                    ? (string) $currentEntry['previous_rated_at']
                    : (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                $nowIso = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                $nextItemRevision = $currentEntry['item_revision'] + 1;
                $nextDocRevision = ((int) ($rankData['revision'] ?? 0)) + 1;

                if ($itemScope === 'subtopic') {
                    if (!isset($rankData['subtopic_grades']) || !is_array($rankData['subtopic_grades'])) {
                        $rankData['subtopic_grades'] = [];
                    }
                    if (!isset($rankData['subtopic_ratings']) || !is_array($rankData['subtopic_ratings'])) {
                        $rankData['subtopic_ratings'] = [];
                    }
                    $rankData['subtopic_grades'][$itemId] = $ratingToRestore;
                    $chapId = $canonicalTarget['chap_id'];
                    if (isset($rankData['subtopic_grades'][$chapId]) && is_array($rankData['subtopic_grades'][$chapId])) {
                        $rankData['subtopic_grades'][$chapId][$itemId] = $ratingToRestore;
                    }
                    $rankData['subtopic_ratings'][$itemId] = [
                        'sub_topic_id'    => (int) $itemId,
                        'topic_id'        => (int) ($canonicalTarget['topic_id'] ?? 0),
                        'chap_id'         => $chapId,
                        'rating'          => $ratingToRestore,
                        'rated_at'        => $restoredRatedAt,
                        'item_revision'   => $nextItemRevision,
                        'previous_rating' => null,
                    ];
                } else {
                    if (!isset($rankData['grades']) || !is_array($rankData['grades'])) {
                        $rankData['grades'] = [];
                    }
                    if (!isset($rankData['chapter_ratings']) || !is_array($rankData['chapter_ratings'])) {
                        $rankData['chapter_ratings'] = [];
                    }
                    $rankData['grades'][$itemId] = $ratingToRestore;
                    $rankData['chapter_ratings'][$itemId] = [
                        'chap_id'         => $itemId,
                        'rating'          => $ratingToRestore,
                        'rated_at'        => $restoredRatedAt,
                        'item_revision'   => $nextItemRevision,
                        'previous_rating' => null,
                    ];
                }

                $rankData['revision'] = $nextDocRevision;
                $rankData['explicit_na_confirmed'] = true;
                $rankData['last_updated'] = $nowIso;
                $rankData['total_assessed'] = $this->countTotalExplicitItemsInDocument($rankData);

                $statusToKeep = ($lockedRow && !empty($lockedRow['status'])) ? (string) $lockedRow['status'] : 'active';
                $saved = $this->toolRepo->saveState($studentId, 'rank_snapshot', 'default', $rankData, $statusToKeep);
                if (!$saved) {
                    throw new RuntimeException('Failed to restore cleared Rank Snapshot rating.');
                }

                $responsePayload = $this->buildMutationSuccessPayload(
                    $studentId,
                    $rankData,
                    $itemScope,
                    $itemId,
                    $canonicalTarget['chap_id'],
                    'restored',
                    'Saved to your workspace.',
                    [
                        'restored_rating' => $ratingToRestore,
                    ]
                );

                $this->recordIdempotentAction(
                    $studentId,
                    $actionId,
                    'undo',
                    $itemScope,
                    $itemId,
                    $payloadHash,
                    $nextDocRevision,
                    $nextItemRevision,
                    $responsePayload
                );

                $this->wpdb->query('COMMIT');
                return $responsePayload;
            } catch (\Throwable $e) {
                $this->wpdb->query('ROLLBACK');
                throw $e;
            }
        });
    }

    /**
     * Build detailed question-level REINFORCE evidence drawer payload for one subtopic or chapter.
     *
     * Strictly enforces:
     * - Only student's own REINFORCE attempts with active REINFORCE course entitlement.
     * - Strict separation of independent vs assisted vs solution-viewed questions.
     * - Manual aggregate test_scores without question-level tagging never produce invented subtopic counts.
     * - Unfinished attempts (`status !== 'completed'`) NEVER expose answer keys, correctness, or explanations.
     *
     * @return array<string, mixed>
     */
    public function getItemEvidenceDetail(int $studentId, string $itemScope, string $itemId): array
    {
        if (isset($this->simulatedFailures['evidence'])) {
            throw new RuntimeException($this->simulatedFailures['evidence']);
        }

        $itemScope = strtolower(trim($itemScope));
        if (!in_array($itemScope, ['subtopic', 'chapter'], true)) {
            throw new InvalidArgumentException('Invalid item_scope.');
        }

        $canonical = $this->validateCanonicalAssessmentItem($studentId, $itemScope, $itemId);
        $rawState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default'),
            'Failed to read Rank Snapshot state for evidence detail'
        );
        $rankData = $this->decodeRankStateRow($rawState);
        $currentEntry = $this->extractCurrentItemEntry($rankData, $itemScope, $itemId, $canonical);

        $records = $this->collectAuthorisedReinforceQuestionRecords(
            $studentId,
            $itemScope === 'subtopic' ? (int) $itemId : null,
            $itemScope === 'chapter' ? (!empty($canonical['topic_id']) ? (int) $canonical['topic_id'] : -1) : null
        );

        $indAttempted = 0;
        $indCorrect = 0;
        $assistedCount = 0;
        $assistedCorrect = 0;
        $solutionViewedCount = 0;
        $inProgressCount = 0;

        foreach ($records['questions'] as $qRec) {
            if ($qRec['attempt_status'] !== 'completed') {
                $inProgressCount++;
                continue;
            }
            if ($qRec['mode'] === 'independent') {
                $indAttempted++;
                if (!empty($qRec['is_correct'])) {
                    $indCorrect++;
                }
            } elseif ($qRec['mode'] === 'assisted') {
                $assistedCount++;
                if (!empty($qRec['is_correct'])) {
                    $assistedCorrect++;
                }
            } elseif ($qRec['mode'] === 'solution_viewed') {
                $solutionViewedCount++;
            }
        }

        $hasEvidence = !empty($records['questions']);
        $discrepancyPrompt = $this->evaluateDiscrepancyPrompt(
            $currentEntry['rating'],
            $indCorrect,
            $indAttempted
        );

        return [
            'status'               => 'ok',
            'item_scope'           => $itemScope,
            'item_id'              => $itemId,
            'item_title'           => $canonical['title'],
            'chapter_title'        => $canonical['chapter_display_title'],
            'subject_name'         => $canonical['subject_name'],
            'subject_key'          => $canonical['subject_key'],
            'self_rating'          => $currentEntry['rating'],
            'self_rated_date'      => $currentEntry['rated_date_label'],
            'has_evidence'         => $hasEvidence,
            'empty_message'        => $hasEvidence ? null : 'No recorded evidence yet',
            'latest_practice_name' => $records['latest_practice_name'],
            'latest_attempt_date'  => $records['latest_attempt_date_label'],
            'latest_lesson_url'    => $records['latest_lesson_url'],
            'summary'              => [
                'independent_correct'   => $indCorrect,
                'independent_attempted' => $indAttempted,
                'independent_label'     => $indAttempted > 0
                    ? sprintf('Independent answers: %d of %d correct', $indCorrect, $indAttempted)
                    : ($hasEvidence ? 'Independent answers: 0 attempted independently' : 'No recorded evidence yet'),
                'assisted_count'        => $assistedCount,
                'assisted_correct'      => $assistedCorrect,
                'solution_viewed_count' => $solutionViewedCount,
                'in_progress_count'     => $inProgressCount,
                'assisted_note'         => ($assistedCount > 0 || $solutionViewedCount > 0)
                    ? trim(sprintf(
                        '%s%s',
                        $assistedCount > 0 ? sprintf('%d assisted (hint used)', $assistedCount) : '',
                        $solutionViewedCount > 0 ? sprintf('%s%d worked solution viewed', $assistedCount > 0 ? ' · ' : '', $solutionViewedCount) : ''
                    ))
                    : null,
            ],
            'discrepancy_prompt'   => $discrepancyPrompt,
            'questions'            => $records['questions'],
            'preservation_note'    => 'Keeps your selected chapter, scroll position, and any pending ratings.',
        ];
    }

    /**
     * Build strictly read-only Suggested Priorities Preview (`GET /refocus/rank-snapshot/priorities-preview`).
     *
     * Opening this preview performs ZERO planner or blueprint mutations.
     *
     * Policy alignment & bounded correction over raw `ChapterPriorityEngine`:
     * - Raw `ChapterPriorityEngine::calculateAllPriorities()` defaulted missing ratings to `'N/A'`
     *   and assigned `'N/A'` a `0.00` multiplier (`UNASSESSED`), excluding explicit `'N/A'` from
     *   weekly recommendations.
     * - Here:
     *   1. Unrated topics remain unassessed and excluded (`"Recommendations use assessed topics. Unrated topics remain unassessed."`).
     *   2. Real prerequisites (linked concept lessons on REINFORCE practice lessons) and real upcoming
     *      test/exam deadlines (within 21 days from saved Blueprint/Planner) establish immediate eligibility/urgency.
     *   3. Weakness + `v2025.1` internal planning weightage model order eligible work:
     *      - `C` (`Concept foundation needed`, weakness factor `0.50`) precedes comparable `N/A` items.
     *      - Explicit `N/A` (`Not yet taught, read or started`, untouched factor `0.38`) receives reserved
     *        capacity (at least 1 slot in top recommendations when explicit `N/A` items exist alongside `C`/`B`
     *        gaps) so untouched topics are never indefinitely postponed.
     *      - `B` (`Understands concepts but cannot solve advanced questions`, factor `0.28`) suggests
     *        advanced application practice.
     *      - `A` (`Understands concepts and can solve the toughest problems`) is separated into
     *        maintenance / spaced reassessment.
     *
     * @return array<string, mixed>
     */
    public function getPrioritiesPreview(int $studentId): array
    {
        if (isset($this->simulatedFailures['priorities'])) {
            throw new RuntimeException($this->simulatedFailures['priorities']);
        }

        $syllabusMeta = $this->resolveStudentSyllabusMeta($studentId);
        $rawState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default'),
            'Failed to read Rank Snapshot state for priorities preview'
        );
        $rankData = $this->decodeRankStateRow($rawState);
        try {
            $evidenceMap = $this->buildEvidenceMapForStudent($studentId);
        } catch (\Throwable $evErr) {
            $evidenceMap = ['by_subtopic' => [], 'by_topic' => [], 'unavailable' => true];
        }
        $tree = $this->buildSyllabusAssessmentTree($studentId, $syllabusMeta, $rankData, $evidenceMap);

        // Read existing planner & blueprint strictly read-only to respect scheduled blocks & real deadlines
        $plannerContext = $this->readExistingPlannerAndDeadlinesReadOnly($studentId);
        $lessonLinks = $this->loadPublishedAcademicLessonLinksReadOnly($studentId);

        $eligibleGapCandidates = [];
        $untouchedNaCandidates = [];
        $maintenanceItems = [];
        $incompleteAssessments = [];

        foreach ($tree['subjects'] as $subj) {
            foreach ($subj['chapters'] as $chap) {
                $wInfo = ChapterWeightageData::getWeightage(
                    $syllabusMeta['exam'],
                    $chap['class_level'],
                    $subj['subject_name'],
                    $chap['raw_title']
                );
                $weightageAvailable = !empty($wInfo['weightage_available']);
                $normWeightage = $weightageAvailable && $wInfo['normalized_weightage'] !== null
                    ? (float) $wInfo['normalized_weightage']
                    : null;
                $weightageLabel = $weightageAvailable && !empty($wInfo['weightage_label'])
                    ? sprintf('~%s planning model assumption (%s)', (string) $wInfo['weightage_label'], ChapterWeightageData::DATASET_VERSION)
                    : 'Weightage unavailable';

                $normChap = ChapterWeightageData::normalizeChapterName($chap['raw_title']);
                $alreadyScheduled = !empty($plannerContext['scheduled_chapters'][$normChap]);
                $deadlineInfo = $plannerContext['chapter_deadlines'][$normChap] ?? null;

                $itemsToAssess = [];
                if ($chap['subtopics_configured']) {
                    $unratedSubTitles = [];
                    foreach ($chap['subtopics'] as $sub) {
                        if ($sub['rating'] === null) {
                            $unratedSubTitles[] = (string) $sub['title'];
                            continue; // Unrated remains unassessed — never manufacture a B rating
                        }
                        $itemsToAssess[] = [
                            'item_scope'   => 'subtopic',
                            'item_id'      => (string) $sub['sub_topic_id'],
                            'sub_topic_id' => (int) $sub['sub_topic_id'],
                            'topic_id'     => (int) $sub['topic_id'],
                            'title'        => $sub['title'],
                            'rating'       => $sub['rating'],
                            'rated_date'   => $sub['rated_date_label'],
                        ];
                    }
                    if (!empty($itemsToAssess) && !empty($unratedSubTitles)) {
                        $unratedCount = count($unratedSubTitles);
                        $sampleUnrated = implode(', ', array_slice($unratedSubTitles, 0, 2));
                        $incompleteAssessments[] = [
                            'chap_id'                  => $chap['chap_id'],
                            'subject_name'             => $subj['subject_name'],
                            'subject_key'              => $subj['subject_key'],
                            'chapter_title'            => $chap['display_title'],
                            'coverage_state'           => 'partially_rated',
                            'rated_subtopics_count'    => (int) $chap['rated_subtopics_count'],
                            'required_subtopics_count' => (int) $chap['required_subtopics_count'],
                            'unrated_subtopics_count'  => $unratedCount,
                            'unrated_subtopics'        => $unratedSubTitles,
                            'recommended_action'       => sprintf(
                                'Finish rating %d remaining %s (%s) so chapter readiness is complete.',
                                $unratedCount,
                                $unratedCount === 1 ? 'subtopic' : 'subtopics',
                                $sampleUnrated
                            ),
                        ];
                    }
                    // Legacy chapter rating when 0 subtopics rated so far
                    if (empty($itemsToAssess) && !empty($chap['legacy_chapter_rating'])) {
                        $itemsToAssess[] = [
                            'item_scope'   => 'chapter',
                            'item_id'      => $chap['chap_id'],
                            'sub_topic_id' => null,
                            'topic_id'     => $chap['topic_id'],
                            'title'        => $chap['display_title'] . ' (chapter-level rating)',
                            'rating'       => $chap['legacy_chapter_rating'],
                            'rated_date'   => $chap['legacy_chapter_rated_date'],
                        ];
                    }
                } elseif (!empty($chap['chapter_item']) && $chap['chapter_item']['rating'] !== null) {
                    $itemsToAssess[] = [
                        'item_scope'   => 'chapter',
                        'item_id'      => $chap['chap_id'],
                        'sub_topic_id' => null,
                        'topic_id'     => $chap['topic_id'],
                        'title'        => $chap['display_title'],
                        'rating'       => $chap['chapter_item']['rating'],
                        'rated_date'   => $chap['chapter_item']['rated_date_label'],
                    ];
                }

                foreach ($itemsToAssess as $assessedItem) {
                    $r = (string) $assessedItem['rating'];
                    $subId = $assessedItem['sub_topic_id'];
                    $topId = $assessedItem['topic_id'];

                    $prereqInfo = $this->resolveRealPrerequisiteForItem($lessonLinks, $subId, $topId, $r);
                    $baseRelevance = $normWeightage !== null && $normWeightage > 0 ? $normWeightage : 2.5;
                    $deadlineBoost = $deadlineInfo !== null ? 2.25 : 0.0;
                    $prereqReadyBoost = ($prereqInfo !== null && !empty($prereqInfo['prerequisite_Incomplete'])) ? 0.35 : 0.0;

                    if ($r === 'A') {
                        $maintenanceItems[] = [
                            'item_scope'         => $assessedItem['item_scope'],
                            'item_id'            => $assessedItem['item_id'],
                            'chap_id'            => $chap['chap_id'],
                            'subject_name'       => $subj['subject_name'],
                            'subject_key'        => $subj['subject_key'],
                            'chapter_title'      => $chap['display_title'],
                            'topic_title'        => $assessedItem['title'],
                            'rating'             => 'A',
                            'action_category'    => 'Maintenance & reassessment',
                            'recommended_action' => 'Periodic timed reassessment to maintain sharpness',
                            'task_type'          => 'Revision',
                            'weightage_available'=> $weightageAvailable,
                            'weightage_label'    => $weightageLabel,
                            'deadline_note'      => $deadlineInfo['label'] ?? null,
                            'prerequisite_note'  => null,
                            'already_scheduled'  => $alreadyScheduled,
                            'priority_score'     => round($baseRelevance * 0.10, 3),
                        ];
                        continue;
                    }

                    // C = 0.50 (Concept foundation), N/A = 0.38 (Untouched content), B = 0.28 (Advanced practice)
                    $weaknessFactor = match ($r) {
                        'C'   => 0.50,
                        'N/A' => 0.38,
                        'B'   => 0.28,
                        default => 0.0,
                    };

                    $score = round(($baseRelevance * $weaknessFactor) + $deadlineBoost + $prereqReadyBoost, 3);

                    $actionCategory = match ($r) {
                        'C'   => 'Concept foundation needed',
                        'N/A' => 'Untouched topic · Reserved capacity',
                        'B'   => 'Advanced application practice',
                        default => 'Study focus',
                    };

                    $recommendedAction = match ($r) {
                        'C'   => ($prereqInfo && !empty($prereqInfo['concept_lesson_title']))
                            ? ('Rebuild core concepts via ' . $prereqInfo['concept_lesson_title'])
                            : 'Study core concepts and worked examples before timed drills',
                        'N/A' => ($prereqInfo && !empty($prereqInfo['concept_lesson_title']))
                            ? ('First-time concept study: ' . $prereqInfo['concept_lesson_title'])
                            : 'Begin first-time concept study and foundational notes',
                        'B'   => ($prereqInfo && !empty($prereqInfo['prerequisite_note']))
                            ? $prereqInfo['prerequisite_note']
                            : 'Solve advanced application problems independently without hints',
                        default => 'Focused study block',
                    };

                    $taskType = match ($r) {
                        'B'     => 'Practice',
                        default => 'Concept',
                    };

                    $candidate = [
                        'item_scope'          => $assessedItem['item_scope'],
                        'item_id'             => $assessedItem['item_id'],
                        'chap_id'             => $chap['chap_id'],
                        'subject_name'        => $subj['subject_name'],
                        'subject_key'         => $subj['subject_key'],
                        'chapter_title'       => $chap['display_title'],
                        'raw_chapter'         => $chap['raw_title'],
                        'topic_title'         => $assessedItem['title'],
                        'rating'              => $r,
                        'action_category'     => $actionCategory,
                        'recommended_action'  => $recommendedAction,
                        'task_type'           => $taskType,
                        'weightage_available' => $weightageAvailable,
                        'weightage_label'     => $weightageLabel,
                        'normalized_weightage'=> $normWeightage,
                        'deadline_note'       => $deadlineInfo['label'] ?? null,
                        'has_deadline'        => ($deadlineInfo !== null),
                        'prerequisite_note'   => $prereqInfo['prerequisite_note'] ?? null,
                        'linked_lesson_url'   => $prereqInfo['lesson_url'] ?? null,
                        'already_scheduled'   => $alreadyScheduled,
                        'priority_score'      => $score,
                        'completion_criterion'=> match ($r) {
                            'B' => 'Complete 10 advanced application questions independently and log mistakes.',
                            'C' => 'Complete core concept notes and 5 foundational check questions without hints.',
                            default => 'Complete first-pass concept study and summarise key formulas/principles.',
                        },
                    ];

                    if ($r === 'N/A') {
                        $untouchedNaCandidates[] = $candidate;
                    } else {
                        $eligibleGapCandidates[] = $candidate;
                    }
                }
            }
        }

        $comparator = static function (array $a, array $b): int {
            if ((bool) $a['has_deadline'] !== (bool) $b['has_deadline']) {
                return $b['has_deadline'] <=> $a['has_deadline'];
            }
            if ($a['priority_score'] !== $b['priority_score']) {
                return $b['priority_score'] <=> $a['priority_score'];
            }
            return ($b['normalized_weightage'] ?? 0) <=> ($a['normalized_weightage'] ?? 0);
        };

        usort($eligibleGapCandidates, $comparator);
        usort($untouchedNaCandidates, $comparator);
        usort($maintenanceItems, static function (array $a, array $b): int {
            return ($b['priority_score'] ?? 0) <=> ($a['priority_score'] ?? 0);
        });

        // Assemble balanced top recommendations (up to 6):
        // - C precedes comparable N/A when other factors are equal (0.50 vs 0.38 factor).
        // - Reserve capacity for untouched N/A content (at least 1 slot in top 4 if explicit N/A items exist,
        //   up to 2 slots in top 6) so N/A is never indefinitely postponed behind a long queue of C/B items!
        $maxTop = 6;
        $recommendedFocus = [];
        if (empty($eligibleGapCandidates)) {
            $recommendedFocus = array_slice($untouchedNaCandidates, 0, $maxTop);
        } elseif (empty($untouchedNaCandidates)) {
            $recommendedFocus = array_slice($eligibleGapCandidates, 0, $maxTop);
        } else {
            // Merge by priority_score while guaranteeing at least 1 reserved untouched N/A slot in top 4
            $mergedAll = array_merge($eligibleGapCandidates, $untouchedNaCandidates);
            usort($mergedAll, $comparator);
            $topSlice = array_slice($mergedAll, 0, $maxTop);
            $hasNaInTop4 = false;
            foreach (array_slice($topSlice, 0, 4) as $ts) {
                if ($ts['rating'] === 'N/A') {
                    $hasNaInTop4 = true;
                    break;
                }
            }
            if (!$hasNaInTop4) {
                $reservedNa = $untouchedNaCandidates[0];
                $reservedNa['reserved_untouched_slot'] = true;
                // Insert at slot #3 (index 2) or end if fewer than 3 items, preserving top C priorities ahead of N/A
                $insertPos = min(2, count($eligibleGapCandidates));
                $head = array_slice($eligibleGapCandidates, 0, $insertPos);
                $tail = array_slice($eligibleGapCandidates, $insertPos, $maxTop - $insertPos - 1);
                $recommendedFocus = array_merge($head, [$reservedNa], $tail);
            } else {
                $recommendedFocus = $topSlice;
            }
        }

        $totals = $tree['totals'];
        $isPartialAssessment = ($totals['fully_rated_chapters'] < $totals['total_chapters']);
        $partialNote = !empty($incompleteAssessments)
            ? sprintf(
                'Recommendations use assessed topics. Unrated topics remain unassessed — finish rating remaining subtopics in %d partly assessed %s.',
                count($incompleteAssessments),
                count($incompleteAssessments) === 1 ? 'chapter' : 'chapters'
            )
            : 'Recommendations use assessed topics. Unrated topics remain unassessed.';

        return [
            'status'                   => 'ok',
            'read_only_preview'        => true,
            'mutated_planner'          => false,
            'is_partial_assessment'    => $isPartialAssessment,
            'partial_assessment_note'  => $partialNote,
            'weightage_model_note'     => sprintf(
                'Exam relevance uses internal planning weightage model %s (not verified historical exam analysis). Unknown weightages remain explicitly marked unavailable.',
                ChapterWeightageData::DATASET_VERSION
            ),
            'deadline_context_note'    => $plannerContext['exam_deadline_note'],
            'coverage_summary'         => $totals,
            'recommended_focus'        => array_values($recommendedFocus),
            'maintenance_reassessment' => array_slice($maintenanceItems, 0, 5),
            'incomplete_assessments'   => $incompleteAssessments,
            'total_assessed_items'     => count($eligibleGapCandidates) + count($untouchedNaCandidates) + count($maintenanceItems),
            'scheduled_today_date'     => (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d'),
            'links'                    => [
                'weekly_planner' => site_url('/dashboard?refocus_tab=week#plan'),
                'blueprint'      => site_url('/dashboard#refocus-blueprint'),
                'refocus_home'   => site_url('/dashboard/refocus'),
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Internal Helpers
    // -------------------------------------------------------------------------

    /**
     * @return array{exam:string,classes:array<int,string>,class_label:string,subjects:array<int,string>}
     */
    protected function resolveStudentSyllabusMeta(int $studentId): array
    {
        $rawExam = (string) (get_user_meta($studentId, 'cnm_target_exam', true) ?: '');
        $exam = str_contains(strtoupper(trim($rawExam)), 'NEET') ? 'NEET' : 'JEE';

        $rawClass = (string) (
            get_user_meta($studentId, 'cnm_academic_class', true)
            ?: (get_user_meta($studentId, 'cnm_class', true) ?: (get_user_meta($studentId, 'student_class', true) ?: ''))
        );
        $cleanClass = strtolower(trim($rawClass));
        if ($cleanClass === '11' || str_contains($cleanClass, 'class 11') || str_contains($cleanClass, '11th')) {
            $classes = ['Class 11'];
            $classLabel = 'Class 11';
        } elseif ($cleanClass === '12' || str_contains($cleanClass, 'class 12') || str_contains($cleanClass, '12th')) {
            $classes = ['Class 12'];
            $classLabel = 'Class 12';
        } else {
            $classes = ['Class 11', 'Class 12'];
            $classLabel = 'Class 11 & 12';
        }

        $subjects = ($exam === 'NEET')
            ? ['Physics', 'Chemistry', 'Biology']
            : ['Physics', 'Chemistry', 'Mathematics'];

        return [
            'exam'        => $exam,
            'classes'     => $classes,
            'class_label' => $classLabel,
            'subjects'    => $subjects,
        ];
    }

    /**
     * Build full subject -> chapter -> subtopic assessment tree & coverage totals.
     *
     * @param array<string, mixed> $syllabusMeta
     * @param array<string, mixed> $rankData
     * @param array<string, mixed> $evidenceMap
     * @return array<string, mixed>
     */
    protected function buildSyllabusAssessmentTree(
        int $studentId,
        array $syllabusMeta,
        array $rankData,
        array $evidenceMap
    ): array {
        $taxonomy = $this->loadConfiguredTaxonomyMap($studentId);
        $masterChapters = ChapterPriorityEngine::getMasterChaptersList();

        $rawGrades = $this->extractEffectiveDirectGradesMap($rankData);
        $rawChapterRatings = is_array($rankData['chapter_ratings'] ?? null) ? $rankData['chapter_ratings'] : [];
        $rawSubGrades = is_array($rankData['subtopic_grades'] ?? null) ? $rankData['subtopic_grades'] : [];
        $rawSubRatings = is_array($rankData['subtopic_ratings'] ?? null) ? $rankData['subtopic_ratings'] : [];
        $rawReqSubs = is_array($rankData['required_subtopics'] ?? null) ? $rankData['required_subtopics'] : [];

        $subjectsOut = [];
        $overallTotalChapters = 0;
        $overallFullyRated = 0;
        $overallPartlyRated = 0;
        $overallUnrated = 0;
        $overallLegacyChapterRated = 0;
        $overallConfiguredChapters = 0;
        $overallUnconfiguredChapters = 0;
        $overallExplicitRatings = 0;
        $overallExplicitNa = 0;

        foreach ($syllabusMeta['subjects'] as $subjectName) {
            $sMeta = self::SUBJECT_META[$subjectName];
            $subjChapters = [];
            $subjTotal = 0;
            $subjFully = 0;
            $subjPartly = 0;
            $subjUnrated = 0;
            $subjLegacy = 0;
            $subjConfigured = 0;

            foreach ($syllabusMeta['classes'] as $classNorm) {
                $chapList = $masterChapters[$classNorm][$subjectName] ?? [];
                foreach ($chapList as $chapName) {
                    $subjTotal++;
                    $overallTotalChapters++;

                    $chapId = md5($classNorm . '_' . $subjectName . '_' . $chapName);
                    $displayTitle = $this->cleanChapterDisplayTitle($chapName);
                    $normChap = ChapterWeightageData::normalizeChapterName($chapName);

                    $taxEntry = $taxonomy['by_chapter_key'][$chapId]
                        ?? ($taxonomy['by_subj_norm'][$subjectName][$normChap] ?? null);

                    $topicId = is_array($taxEntry) ? (int) $taxEntry['topic_id'] : null;
                    $requiredSubtopics = is_array($taxEntry) ? $taxEntry['subtopics'] : [];

                    if (empty($requiredSubtopics) && !empty($rawReqSubs[$chapId]) && is_array($rawReqSubs[$chapId])) {
                        foreach ($rawReqSubs[$chapId] as $idx => $sItem) {
                            if (is_array($sItem)) {
                                $sid = (string) ($sItem['sub_topic_id'] ?? $sItem['id'] ?? ($idx + 1));
                                $requiredSubtopics[] = [
                                    'sub_topic_id' => ctype_digit($sid) ? (int) $sid : ($idx + 1),
                                    'id_key'       => $sid,
                                    'topic_id'     => $topicId ?? 0,
                                    'title'        => (string) ($sItem['sub_topic_name'] ?? $sItem['name'] ?? ('Subtopic ' . ($idx + 1))),
                                ];
                            }
                        }
                    }

                    $directRating = $this->normalizeRating($rawGrades[$chapId] ?? ($rawGrades[$chapName] ?? null));
                    $chapMeta = is_array($rawChapterRatings[$chapId] ?? null) ? $rawChapterRatings[$chapId] : [];
                    $chapRatedAt = !empty($chapMeta['rated_at']) ? (string) $chapMeta['rated_at'] : null;
                    $chapItemRev = isset($chapMeta['item_revision']) ? (int) $chapMeta['item_revision'] : ($directRating !== null ? 1 : 0);

                    $subtopicsConfigured = !empty($requiredSubtopics);
                    if ($subtopicsConfigured) {
                        $subjConfigured++;
                        $overallConfiguredChapters++;
                    } else {
                        $overallUnconfiguredChapters++;
                    }

                    $subtopicRows = [];
                    $ratedSubCount = 0;

                    if ($subtopicsConfigured) {
                        $nestedChapSubs = is_array($rawSubGrades[$chapId] ?? null) ? $rawSubGrades[$chapId] : [];
                        foreach ($requiredSubtopics as $subDef) {
                            $idKey = (string) ($subDef['id_key'] ?? $subDef['sub_topic_id']);
                            $subTopicIdInt = (int) $subDef['sub_topic_id'];
                            $subMeta = is_array($rawSubRatings[$idKey] ?? null) ? $rawSubRatings[$idKey] : [];

                            $subRating = $this->normalizeRating(
                                $rawSubGrades[$idKey]
                                ?? ($nestedChapSubs[$idKey]
                                    ?? ($subMeta['rating'] ?? null))
                            );
                            $subRatedAt = ($subRating !== null && !empty($subMeta['rated_at']))
                                ? (string) $subMeta['rated_at']
                                : null;
                            $subItemRev = isset($subMeta['item_revision'])
                                ? (int) $subMeta['item_revision']
                                : ($subRating !== null ? 1 : 0);

                            if ($subRating !== null) {
                                $ratedSubCount++;
                                $overallExplicitRatings++;
                                if ($subRating === 'N/A') {
                                    $overallExplicitNa++;
                                }
                            }

                            $evSummary = $this->formatItemEvidenceSummary(
                                $evidenceMap,
                                'subtopic',
                                $subTopicIdInt,
                                $topicId
                            );
                            $discPrompt = $this->evaluateDiscrepancyPrompt(
                                $subRating,
                                (int) ($evSummary['independent_correct'] ?? 0),
                                (int) ($evSummary['independent_attempted'] ?? 0)
                            );

                            $subtopicRows[] = [
                                'item_scope'         => 'subtopic',
                                'item_id'            => $idKey,
                                'sub_topic_id'       => $subTopicIdInt,
                                'topic_id'           => (int) ($subDef['topic_id'] ?? $topicId ?? 0),
                                'chap_id'            => $chapId,
                                'title'              => (string) $subDef['title'],
                                'rating'             => $subRating,
                                'is_rated'           => ($subRating !== null),
                                'rated_at'           => $subRatedAt,
                                'rated_date_label'   => $this->formatRatedDateLabel($subRatedAt, $subRating !== null),
                                'item_revision'      => $subItemRev,
                                'evidence'           => $evSummary,
                                'discrepancy_prompt' => $discPrompt,
                            ];
                        }

                        $reqCount = count($subtopicRows);
                        $hasLegacyOnly = ($ratedSubCount === 0 && $directRating !== null);
                        $preservedLegacy = ($directRating !== null);

                        if ($ratedSubCount === $reqCount && $reqCount > 0) {
                            $coverageState = 'fully_rated';
                            $statusLabel = sprintf('All %d subtopics rated', $reqCount);
                            $subjFully++;
                            $overallFullyRated++;
                        } elseif ($ratedSubCount > 0 || $directRating !== null) {
                            $coverageState = 'partially_rated';
                            $subjPartly++;
                            $overallPartlyRated++;
                            if ($hasLegacyOnly) {
                                $subjLegacy++;
                                $overallLegacyChapterRated++;
                                $overallExplicitRatings++;
                                if ($directRating === 'N/A') {
                                    $overallExplicitNa++;
                                }
                                $statusLabel = sprintf('Chapter rated %s · 0 of %d subtopics rated', $directRating, $reqCount);
                            } else {
                                $statusLabel = sprintf('%d of %d subtopics rated', $ratedSubCount, $reqCount);
                            }
                        } else {
                            $coverageState = 'unrated';
                            $statusLabel = 'Not rated';
                            $subjUnrated++;
                            $overallUnrated++;
                        }

                        $legacyNotice = ($preservedLegacy && $ratedSubCount < $reqCount)
                            ? sprintf(
                                'Previously rated %s at chapter level. Detailed subtopic assessment remains incomplete (%d of %d required subtopics rated); your original chapter grade is preserved.',
                                $directRating,
                                $ratedSubCount,
                                $reqCount
                            )
                            : null;

                        $subjChapters[] = [
                            'chap_id'                   => $chapId,
                            'topic_id'                  => $topicId,
                            'subject_id'                => $sMeta['subject_id'],
                            'subject_key'               => $sMeta['subject_key'],
                            'subject_name'              => $subjectName,
                            'class_level'               => $classNorm,
                            'raw_title'                 => $chapName,
                            'display_title'             => $displayTitle,
                            'subtopics_configured'      => true,
                            'required_subtopics_count'  => $reqCount,
                            'rated_subtopics_count'     => $ratedSubCount,
                            'coverage_state'            => $coverageState,
                            'status_label'              => $statusLabel,
                            'header_progress_label'     => sprintf('%d of %d subtopics rated', $ratedSubCount, $reqCount),
                            'has_legacy_chapter_rating' => $preservedLegacy,
                            'legacy_chapter_rating'     => $directRating,
                            'legacy_chapter_rated_date' => $this->formatRatedDateLabel($chapRatedAt, $directRating !== null),
                            'legacy_notice'             => $legacyNotice,
                            'subtopics'                 => $subtopicRows,
                            'chapter_item'              => null,
                        ];
                    } else {
                        // Honest "Subtopics not configured" state preserving chapter-level assessment
                        if ($directRating !== null) {
                            $coverageState = 'fully_rated';
                            $statusLabel = sprintf('Rated %s (chapter level)', $directRating);
                            $subjFully++;
                            $overallFullyRated++;
                            $subjLegacy++;
                            $overallLegacyChapterRated++;
                            $overallExplicitRatings++;
                            if ($directRating === 'N/A') {
                                $overallExplicitNa++;
                            }
                        } else {
                            $coverageState = 'unrated';
                            $statusLabel = 'Not rated · Subtopics not configured';
                            $subjUnrated++;
                            $overallUnrated++;
                        }

                        $chapEvSummary = $this->formatItemEvidenceSummary(
                            $evidenceMap,
                            'chapter',
                            0,
                            $topicId
                        );
                        $chapDiscPrompt = $this->evaluateDiscrepancyPrompt(
                            $directRating,
                            (int) ($chapEvSummary['independent_correct'] ?? 0),
                            (int) ($chapEvSummary['independent_attempted'] ?? 0)
                        );

                        $subjChapters[] = [
                            'chap_id'                   => $chapId,
                            'topic_id'                  => $topicId,
                            'subject_id'                => $sMeta['subject_id'],
                            'subject_key'               => $sMeta['subject_key'],
                            'subject_name'              => $subjectName,
                            'class_level'               => $classNorm,
                            'raw_title'                 => $chapName,
                            'display_title'             => $displayTitle,
                            'subtopics_configured'      => false,
                            'required_subtopics_count'  => 0,
                            'rated_subtopics_count'     => 0,
                            'coverage_state'            => $coverageState,
                            'status_label'              => $statusLabel,
                            'header_progress_label'     => 'Subtopics not configured · Chapter-level assessment active',
                            'has_legacy_chapter_rating' => ($directRating !== null),
                            'legacy_chapter_rating'     => $directRating,
                            'legacy_chapter_rated_date' => $this->formatRatedDateLabel($chapRatedAt, $directRating !== null),
                            'legacy_notice'             => null,
                            'subtopics'                 => [],
                            'chapter_item'              => [
                                'item_scope'         => 'chapter',
                                'item_id'            => $chapId,
                                'chap_id'            => $chapId,
                                'title'              => $displayTitle . ' (Chapter readiness)',
                                'rating'             => $directRating,
                                'is_rated'           => ($directRating !== null),
                                'rated_at'           => $chapRatedAt,
                                'rated_date_label'   => $this->formatRatedDateLabel($chapRatedAt, $directRating !== null),
                                'item_revision'      => $chapItemRev,
                                'evidence'           => $chapEvSummary,
                                'discrepancy_prompt' => $chapDiscPrompt,
                            ],
                        ];
                    }
                }
            }

            $subjectsOut[] = [
                'subject_id'               => $sMeta['subject_id'],
                'subject_key'              => $sMeta['subject_key'],
                'subject_name'             => $subjectName,
                'total_chapters'           => $subjTotal,
                'fully_rated_chapters'     => $subjFully,
                'partially_rated_chapters' => $subjPartly,
                'unrated_chapters'         => $subjUnrated,
                'legacy_chapter_rated'     => $subjLegacy,
                'configured_chapters'      => $subjConfigured,
                'fully_rated_label'        => sprintf('%d of %d chapters fully rated', $subjFully, $subjTotal),
                'partly_rated_label'       => sprintf('%d %s partly rated', $subjPartly, $subjPartly === 1 ? 'chapter' : 'chapters'),
                'chapters'                 => $subjChapters,
            ];
        }

        return [
            'subjects' => $subjectsOut,
            'totals'   => [
                'total_chapters'              => $overallTotalChapters,
                'fully_rated_chapters'        => $overallFullyRated,
                'partially_rated_chapters'    => $overallPartlyRated,
                'unrated_chapters'            => $overallUnrated,
                'legacy_chapter_rated'        => $overallLegacyChapterRated,
                'total_explicit_ratings'      => $overallExplicitRatings,
                'total_explicit_na'           => $overallExplicitNa,
                'fully_rated_label'           => sprintf('%d of %d chapters fully rated', $overallFullyRated, $overallTotalChapters),
                'partly_rated_label'          => sprintf('%d partly rated', $overallPartlyRated),
            ],
            'content_gap_report' => [
                'configured_subtopic_chapters'   => $overallConfiguredChapters,
                'unconfigured_subtopic_chapters' => $overallUnconfiguredChapters,
                'has_unconfigured_chapters'      => ($overallUnconfiguredChapters > 0),
            ],
        ];
    }

    /**
     * Load authored subtopic taxonomy from `wp_cnm_academic_topics` / `wp_cnm_academic_sub_topics`.
     *
     * @return array{by_chapter_key:array<string,array<string,mixed>>,by_subj_norm:array<string,array<string,array<string,mixed>>>}
     */
    protected function loadConfiguredTaxonomyMap(int $studentId): array
    {
        $tSubj = $this->wpdb->prefix . 'cnm_academic_subjects';
        $tTop = $this->wpdb->prefix . 'cnm_academic_topics';
        $tSub = $this->wpdb->prefix . 'cnm_academic_sub_topics';

        $allowFixture = $studentId > 0 && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $hasChapKey = (bool) $this->wpdbGetVarChecked(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'chapter_key'",
                $tTop
            ),
            'Failed to inspect academic taxonomy schema'
        );

        if ($hasChapKey) {
            $whereSql = $allowFixture
                ? 'WHERE COALESCE(st.is_required, 1) = 1'
                : 'WHERE COALESCE(t.is_test_fixture, 0) = 0 AND COALESCE(st.is_test_fixture, 0) = 0 AND COALESCE(st.is_required, 1) = 1';
            $rows = $this->wpdbGetResultsChecked(
                "SELECT s.subject_id, s.subject_name, t.topic_id, t.topic_name, t.chapter_key,
                        st.sub_topic_id, st.sub_topic_name, st.sort_order
                 FROM {$tTop} t
                 INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                 INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                 {$whereSql}
                 ORDER BY t.topic_id ASC, st.sort_order ASC, st.sub_topic_id ASC",
                'Failed to load configured subtopic taxonomy'
            );
        } else {
            $rows = $this->wpdbGetResultsChecked(
                "SELECT s.subject_id, s.subject_name, t.topic_id, t.topic_name, NULL AS chapter_key,
                        st.sub_topic_id, st.sub_topic_name, 0 AS sort_order
                 FROM {$tTop} t
                 INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                 INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                 ORDER BY t.topic_id ASC, st.sub_topic_id ASC",
                'Failed to load configured subtopic taxonomy'
            );
        }

        $byChapterKey = [];
        $bySubjNorm = [];

        foreach ($rows as $r) {
            $subj = $this->canonicalSubjectName((string) ($r['subject_name'] ?? ''));
            $ck = trim((string) ($r['chapter_key'] ?? ''));
            $topicId = (int) $r['topic_id'];
            $subItem = [
                'sub_topic_id' => (int) $r['sub_topic_id'],
                'id_key'       => (string) $r['sub_topic_id'],
                'topic_id'     => $topicId,
                'title'        => (string) $r['sub_topic_name'],
            ];

            if ($ck !== '') {
                if (!isset($byChapterKey[$ck])) {
                    $byChapterKey[$ck] = [
                        'topic_id'   => $topicId,
                        'topic_name' => (string) $r['topic_name'],
                        'subtopics'  => [],
                    ];
                }
                $byChapterKey[$ck]['subtopics'][] = $subItem;
            }

            $normTop = ChapterWeightageData::normalizeChapterName((string) ($r['topic_name'] ?? ''));
            if ($normTop !== '') {
                if (!isset($bySubjNorm[$subj][$normTop])) {
                    $bySubjNorm[$subj][$normTop] = [
                        'topic_id'   => $topicId,
                        'topic_name' => (string) $r['topic_name'],
                        'subtopics'  => [],
                    ];
                }
                $bySubjNorm[$subj][$normTop]['subtopics'][] = $subItem;
            }
        }

        return [
            'by_chapter_key' => $byChapterKey,
            'by_subj_norm'   => $bySubjNorm,
        ];
    }

    /**
     * Validate that a targeted `subtopic` or `chapter` belongs to the student's canonical syllabus/taxonomy.
     *
     * @return array<string, mixed>
     */
    protected function validateCanonicalAssessmentItem(int $studentId, string $itemScope, string $itemId): array
    {
        $syllabusMeta = $this->resolveStudentSyllabusMeta($studentId);
        $taxonomy = $this->loadConfiguredTaxonomyMap($studentId);
        $masterChapters = ChapterPriorityEngine::getMasterChaptersList();

        $rawState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default'),
            'Failed to read Rank Snapshot state during item validation'
        );
        $rankData = $this->decodeRankStateRow($rawState);
        $rawReqSubs = is_array($rankData['required_subtopics'] ?? null) ? $rankData['required_subtopics'] : [];

        foreach ($syllabusMeta['subjects'] as $subjectName) {
            $sMeta = self::SUBJECT_META[$subjectName];
            foreach ($syllabusMeta['classes'] as $classNorm) {
                $chapList = $masterChapters[$classNorm][$subjectName] ?? [];
                foreach ($chapList as $chapName) {
                    $chapId = md5($classNorm . '_' . $subjectName . '_' . $chapName);
                    $displayTitle = $this->cleanChapterDisplayTitle($chapName);
                    $normChap = ChapterWeightageData::normalizeChapterName($chapName);
                    $taxEntry = $taxonomy['by_chapter_key'][$chapId]
                        ?? ($taxonomy['by_subj_norm'][$subjectName][$normChap] ?? null);
                    $topicId = is_array($taxEntry) ? (int) $taxEntry['topic_id'] : null;

                    if ($itemScope === 'chapter' && $itemId === $chapId) {
                        return [
                            'item_scope'            => 'chapter',
                            'item_id'               => $chapId,
                            'chap_id'               => $chapId,
                            'topic_id'              => $topicId,
                            'title'                 => $displayTitle,
                            'chapter_display_title' => $displayTitle,
                            'subject_name'          => $subjectName,
                            'subject_key'           => $sMeta['subject_key'],
                            'class_level'           => $classNorm,
                        ];
                    }

                    if ($itemScope === 'subtopic') {
                        $subs = is_array($taxEntry) ? $taxEntry['subtopics'] : [];
                        if (empty($subs) && !empty($rawReqSubs[$chapId]) && is_array($rawReqSubs[$chapId])) {
                            foreach ($rawReqSubs[$chapId] as $idx => $sItem) {
                                if (is_array($sItem)) {
                                    $sid = (string) ($sItem['sub_topic_id'] ?? $sItem['id'] ?? ($idx + 1));
                                    $subs[] = [
                                        'sub_topic_id' => ctype_digit($sid) ? (int) $sid : ($idx + 1),
                                        'id_key'       => $sid,
                                        'topic_id'     => $topicId ?? 0,
                                        'title'        => (string) ($sItem['sub_topic_name'] ?? $sItem['name'] ?? ('Subtopic ' . ($idx + 1))),
                                    ];
                                }
                            }
                        }

                        foreach ($subs as $subDef) {
                            $idKey = (string) ($subDef['id_key'] ?? $subDef['sub_topic_id']);
                            if ($idKey === $itemId) {
                                return [
                                    'item_scope'            => 'subtopic',
                                    'item_id'               => $idKey,
                                    'sub_topic_id'          => (int) $subDef['sub_topic_id'],
                                    'topic_id'              => (int) ($subDef['topic_id'] ?? $topicId ?? 0),
                                    'chap_id'               => $chapId,
                                    'title'                 => (string) $subDef['title'],
                                    'chapter_display_title' => $displayTitle,
                                    'subject_name'          => $subjectName,
                                    'subject_key'           => $sMeta['subject_key'],
                                    'class_level'           => $classNorm,
                                ];
                            }
                        }
                    }
                }
            }
        }

        throw new InvalidArgumentException('Requested assessment item is not part of the applicable syllabus.');
    }

    /**
     * Build question-level REINFORCE evidence summary map across all subtopics/topics for a student.
     *
     * @return array{by_subtopic:array<int,array<string,mixed>>,by_topic:array<int,array<string,mixed>>,unavailable:bool}
     */
    protected function buildEvidenceMapForStudent(int $studentId): array
    {
        $records = $this->collectAuthorisedReinforceQuestionRecords($studentId, null, null);
        $bySubtopic = [];
        $byTopic = [];

        foreach ($records['questions'] as $q) {
            $subId = !empty($q['sub_topic_id']) ? (int) $q['sub_topic_id'] : 0;
            $topId = !empty($q['topic_id']) ? (int) $q['topic_id'] : 0;

            if ($subId > 0) {
                $this->accumulateEvidenceBucket($bySubtopic, $subId, $q);
            }
            if ($topId > 0) {
                $this->accumulateEvidenceBucket($byTopic, $topId, $q);
            }
        }

        return [
            'by_subtopic' => $bySubtopic,
            'by_topic'    => $byTopic,
            'unavailable' => false,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $buckets
     * @param array<string, mixed>              $q
     */
    protected function accumulateEvidenceBucket(array &$buckets, int $keyId, array $q): void
    {
        if (!isset($buckets[$keyId])) {
            $buckets[$keyId] = [
                'has_evidence'          => true,
                'total_questions'       => 0,
                'independent_attempted' => 0,
                'independent_correct'   => 0,
                'assisted_count'        => 0,
                'solution_viewed_count' => 0,
                'in_progress_count'     => 0,
                'practice_name'         => $q['practice_name'],
                'attempt_date_label'    => $q['attempt_date_label'],
                'lesson_url'            => $q['view_url'],
            ];
        }
        $buckets[$keyId]['total_questions']++;
        if ($q['attempt_status'] !== 'completed') {
            $buckets[$keyId]['in_progress_count']++;
            return;
        }
        if ($q['mode'] === 'independent') {
            $buckets[$keyId]['independent_attempted']++;
            if (!empty($q['is_correct'])) {
                $buckets[$keyId]['independent_correct']++;
            }
        } elseif ($q['mode'] === 'assisted') {
            $buckets[$keyId]['assisted_count']++;
        } elseif ($q['mode'] === 'solution_viewed') {
            $buckets[$keyId]['solution_viewed_count']++;
        }
    }

    /**
     * Format evidence summary cell for a subtopic or chapter row.
     * Note: Subtopic rows NEVER inherit chapter-only / topic-only aggregate counts!
     *
     * @param array<string, mixed> $evidenceMap
     * @return array<string, mixed>
     */
    protected function formatItemEvidenceSummary(
        array $evidenceMap,
        string $itemScope,
        int $subTopicId,
        ?int $topicId
    ): array {
        if (!empty($evidenceMap['unavailable'])) {
            return [
                'unavailable'   => true,
                'has_evidence'  => false,
                'error_message' => 'Test evidence unavailable',
            ];
        }

        $bucket = null;
        if ($itemScope === 'subtopic' && $subTopicId > 0) {
            $bucket = $evidenceMap['by_subtopic'][$subTopicId] ?? null;
        } elseif ($itemScope === 'chapter' && $topicId !== null && $topicId > 0) {
            $bucket = $evidenceMap['by_topic'][$topicId] ?? null;
        }

        if (!is_array($bucket) || empty($bucket['has_evidence'])) {
            return [
                'unavailable'           => false,
                'has_evidence'          => false,
                'empty_label'           => 'No recorded evidence yet',
                'independent_correct'   => 0,
                'independent_attempted' => 0,
                'assisted_count'        => 0,
                'solution_viewed_count' => 0,
                'in_progress_count'     => 0,
            ];
        }

        $indAtt = (int) $bucket['independent_attempted'];
        $indCor = (int) $bucket['independent_correct'];
        $assCnt = (int) $bucket['assisted_count'];
        $solCnt = (int) $bucket['solution_viewed_count'];
        $inpCnt = (int) $bucket['in_progress_count'];
        $totQ = (int) $bucket['total_questions'];

        if ($indAtt > 0) {
            $primaryLine = sprintf('Independent answers: %d of %d correct', $indCor, $indAtt);
        } elseif ($assCnt > 0 || $solCnt > 0) {
            $primaryLine = 'Independent answers: 0 independent';
        } else {
            $primaryLine = sprintf('Attempt in progress (%d %s)', $inpCnt, $inpCnt === 1 ? 'question' : 'questions');
        }

        $assistedLine = null;
        if ($assCnt > 0 || $solCnt > 0) {
            $parts = [];
            if ($assCnt > 0) {
                $parts[] = sprintf('%d assisted', $assCnt);
            }
            if ($solCnt > 0) {
                $parts[] = sprintf('%d solution viewed', $solCnt);
            }
            $assistedLine = implode(' · ', $parts);
        }

        return [
            'unavailable'           => false,
            'has_evidence'          => true,
            'primary_line'          => $primaryLine,
            'assisted_line'         => $assistedLine,
            'meta_line'             => trim(sprintf('%s · %s', (string) $bucket['practice_name'], (string) $bucket['attempt_date_label']), ' ·'),
            'practice_name'         => (string) $bucket['practice_name'],
            'attempt_date_label'    => (string) $bucket['attempt_date_label'],
            'total_questions'       => $totQ,
            'view_label'            => $totQ === 1 ? 'View 1 question' : sprintf('View %d questions', $totQ),
            'lesson_url'            => (string) $bucket['lesson_url'],
            'independent_correct'   => $indCor,
            'independent_attempted' => $indAtt,
            'assisted_count'        => $assCnt,
            'solution_viewed_count' => $solCnt,
            'in_progress_count'     => $inpCnt,
        ];
    }

    /**
     * Query authorised REINFORCE checkpoint attempts & practice engagement events for `$studentId`.
     *
     * @return array{questions:array<int,array<string,mixed>>,latest_practice_name:?string,latest_attempt_date_label:?string,latest_lesson_url:?string}
     */
    protected function collectAuthorisedReinforceQuestionRecords(
        int $studentId,
        ?int $filterSubTopicId,
        ?int $filterTopicId
    ): array {
        if ($studentId <= 0) {
            return [
                'questions'                 => [],
                'latest_practice_name'      => null,
                'latest_attempt_date_label' => null,
                'latest_lesson_url'         => null,
            ];
        }

        // Enforce active REINFORCE course entitlement so restricted practice content/keys never leak
        $hasReinforceAccess = (bool) $this->runCheckedDbCall(
            fn() => $this->entitlementRepo->hasAccess($studentId, 'reinforce'),
            'Failed to verify REINFORCE entitlement for practice evidence'
        );
        if (!$hasReinforceAccess) {
            return [
                'questions'                 => [],
                'latest_practice_name'      => null,
                'latest_attempt_date_label' => null,
                'latest_lesson_url'         => null,
            ];
        }

        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $tQuestions = $this->wpdb->prefix . 'cnm_checkpoint_questions';
        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $tCourses = $this->wpdb->prefix . 'cnm_courses';

        $attempts = $this->wpdbGetResultsChecked(
            $this->wpdb->prepare(
                "SELECT a.id AS attempt_id, a.checkpoint_id, a.lesson_id, a.attempt_number, a.status,
                        a.snapshot_data, a.detailed_results, a.saved_answers, a.submitted_at, a.updated_at, a.created_at,
                        chk.title AS checkpoint_title, l.title AS lesson_title
                 FROM {$tAttempts} a
                 INNER JOIN {$tCheckpoints} chk ON chk.id = a.checkpoint_id AND chk.status = 'published'
                 INNER JOIN {$tLessons} l ON l.id = a.lesson_id AND l.status = 'published'
                 INNER JOIN {$tCourses} c ON c.id = l.course_id AND c.status = 'published' AND LOWER(c.product_code) = 'reinforce'
                 WHERE a.student_id = %d
                 ORDER BY COALESCE(a.submitted_at, a.updated_at, a.created_at) DESC, a.attempt_number DESC, a.id DESC",
                $studentId
            ),
            'Failed to query REINFORCE checkpoint attempts'
        );

        if (empty($attempts)) {
            return [
                'questions'                 => [],
                'latest_practice_name'      => null,
                'latest_attempt_date_label' => null,
                'latest_lesson_url'         => null,
            ];
        }

        // Keep latest attempt per checkpoint so superseded earlier retakes don't inflate current evidence counts
        $latestAttemptsByCheckpoint = [];
        foreach ($attempts as $att) {
            $cid = (int) $att['checkpoint_id'];
            if (!isset($latestAttemptsByCheckpoint[$cid])) {
                $latestAttemptsByCheckpoint[$cid] = $att;
            }
        }

        // Preload live question taxonomy tags only as fallback if frozen snapshot omitted sub_topic_id/topic_id
        $checkpointIds = array_keys($latestAttemptsByCheckpoint);
        $placeholders = implode(',', array_fill(0, count($checkpointIds), '%d'));
        $liveTagRows = $this->wpdbGetResultsChecked(
            $this->wpdb->prepare(
                "SELECT id, checkpoint_id, subject_id, topic_id, sub_topic_id, sort_order
                 FROM {$tQuestions}
                 WHERE checkpoint_id IN ({$placeholders})",
                ...$checkpointIds
            ),
            'Failed to query REINFORCE checkpoint question tags'
        );
        $liveTagsByQid = [];
        foreach ($liveTagRows as $ltr) {
            $liveTagsByQid[(int) $ltr['id']] = $ltr;
        }

        $questionsOut = [];
        $latestPracticeName = null;
        $latestDateLabel = null;
        $latestLessonUrl = null;

        foreach ($latestAttemptsByCheckpoint as $att) {
            $chkId = (int) $att['checkpoint_id'];
            $attNum = (int) $att['attempt_number'];
            $lessonId = (int) $att['lesson_id'];
            $attStatus = (string) $att['status'];
            $isCompleted = ($attStatus === 'completed');

            $practiceName = trim((string) ($att['lesson_title'] ?: $att['checkpoint_title']));
            $rawAttemptTs = (string) ($att['submitted_at'] ?: ($att['updated_at'] ?: $att['created_at']));
            $attemptDateLabel = $this->formatShortDayMonth($rawAttemptTs);

            $snapshot = json_decode((string) ($att['snapshot_data'] ?? ''), true);
            $snapQuestions = is_array($snapshot['questions'] ?? null) ? $snapshot['questions'] : [];

            $resultsByQid = [];
            if ($isCompleted) {
                $decodedRes = json_decode((string) ($att['detailed_results'] ?? ''), true);
                if (is_array($decodedRes)) {
                    foreach ($decodedRes as $dr) {
                        $rqid = (int) ($dr['question_id'] ?? 0);
                        if ($rqid > 0) {
                            $resultsByQid[$rqid] = $dr;
                        }
                    }
                }
            }

            $savedAnswers = [];
            if (!$isCompleted) {
                $decodedSaved = json_decode((string) ($att['saved_answers'] ?? ''), true);
                if (is_array($decodedSaved)) {
                    $savedAnswers = $decodedSaved;
                }
            }

            $eventsByQ = $this->practiceRepo->getEventsByQuestion($studentId, $chkId, $attNum);

            foreach ($snapQuestions as $idx => $sq) {
                $qid = (int) ($sq['id'] ?? 0);
                if ($qid <= 0) {
                    continue;
                }

                $fallbackTag = $liveTagsByQid[$qid] ?? [];
                $subTopicId = !empty($sq['sub_topic_id'])
                    ? (int) $sq['sub_topic_id']
                    : (!empty($fallbackTag['sub_topic_id']) ? (int) $fallbackTag['sub_topic_id'] : null);
                $topicId = !empty($sq['topic_id'])
                    ? (int) $sq['topic_id']
                    : (!empty($fallbackTag['topic_id']) ? (int) $fallbackTag['topic_id'] : null);

                // Strict mapping filter: never infer subtopic performance from chapter-only or untagged questions
                if ($filterSubTopicId !== null && $subTopicId !== $filterSubTopicId) {
                    continue;
                }
                if ($filterTopicId !== null && $topicId !== $filterTopicId) {
                    continue;
                }
                if ($filterSubTopicId === null && $filterTopicId === null && $subTopicId === null && $topicId === null) {
                    continue;
                }

                $orderNum = (int) ($sq['sort_order'] ?? ($fallbackTag['sort_order'] ?? ($idx + 1)));
                $promptText = trim(wp_strip_all_tags((string) ($sq['question_text'] ?? $sq['prompt'] ?? '')));
                $promptSnippet = mb_strlen($promptText) > 120 ? (mb_substr($promptText, 0, 117) . '...') : $promptText;

                if ($isCompleted) {
                    $resRow = $resultsByQid[$qid] ?? [];
                    $studentAns = $resRow['student_answer'] ?? ($resRow['user_choice'] ?? null);
                    $hasSubmittedAns = ($studentAns !== null && $studentAns !== '');
                    $derivedMode = PracticeLoopRepository::deriveMode($eventsByQ[$qid] ?? [], $hasSubmittedAns);
                    $mode = (string) ($derivedMode['mode'] ?? 'unanswered');
                    $isCorrect = !empty($resRow['is_correct']);

                    $modeLabel = match ($mode) {
                        'independent'     => 'Independent',
                        'assisted'        => 'Assisted (hint used)',
                        'solution_viewed' => 'Worked solution viewed',
                        default           => 'Unanswered',
                    };
                    $resultLabel = !$hasSubmittedAns
                        ? 'Unanswered'
                        : ($isCorrect ? 'Correct' : 'Incorrect');
                    $anchor = '#checkpoint-q-' . $qid;
                } else {
                    // UNFINISHED ATTEMPT PROTECTION: never expose answer key, correctness, or explanation!
                    $hasDraftAns = isset($savedAnswers[$qid]) && $savedAnswers[$qid] !== '';
                    $derivedMode = PracticeLoopRepository::deriveMode($eventsByQ[$qid] ?? [], $hasDraftAns);
                    $mode = (string) ($derivedMode['mode'] ?? 'unanswered');
                    $isCorrect = null;
                    $modeLabel = 'In progress';
                    $resultLabel = 'In progress (answer key hidden until submitted)';
                    $anchor = '#checkpoint-active-q-' . $qid;
                }

                $viewUrl = site_url('/dashboard/courses/lesson/' . $lessonId . '?return_to=rank_snapshot') . $anchor;

                if ($latestPracticeName === null) {
                    $latestPracticeName = $practiceName;
                    $latestDateLabel = $attemptDateLabel;
                    $latestLessonUrl = site_url('/dashboard/courses/lesson/' . $lessonId . '?return_to=rank_snapshot');
                }

                $questionsOut[] = [
                    'question_id'        => $qid,
                    'question_label'     => 'Q' . $orderNum,
                    'prompt_snippet'     => $promptSnippet,
                    'sub_topic_id'       => $subTopicId,
                    'topic_id'           => $topicId,
                    'attempt_id'         => (int) $att['attempt_id'],
                    'attempt_status'     => $attStatus,
                    'mode'               => $mode,
                    'mode_label'         => $modeLabel,
                    'is_correct'         => $isCorrect,
                    'result_label'       => $resultLabel,
                    'practice_name'      => $practiceName,
                    'attempt_date_label' => $attemptDateLabel,
                    'view_url'           => $viewUrl,
                ];
            }
        }

        return [
            'questions'                 => $questionsOut,
            'latest_practice_name'      => $latestPracticeName,
            'latest_attempt_date_label' => $latestDateLabel,
            'latest_lesson_url'         => $latestLessonUrl,
        ];
    }

    /**
     * Gentle non-destructive reassessment prompt when independent evidence differs substantially from self-rating.
     * Never automatically changes the student's rating.
     */
    protected function evaluateDiscrepancyPrompt(?string $rating, int $independentCorrect, int $independentAttempted): ?string
    {
        if ($rating === null || $independentAttempted < 2) {
            return null;
        }
        $pct = ($independentCorrect / $independentAttempted) * 100.0;
        if ($rating === 'A' && $pct < 50.0) {
            return sprintf(
                'Independent practice (%d of %d correct) is lower than your rating of A. Consider reassessing if needed.',
                $independentCorrect,
                $independentAttempted
            );
        }
        if ($rating === 'C' && $pct >= 85.0) {
            return sprintf(
                'Independent practice (%d of %d correct) is stronger than your rating of C. You can update your rating whenever you feel ready.',
                $independentCorrect,
                $independentAttempted
            );
        }
        return null;
    }

    /**
     * Read existing `power_planner` and `blueprint` strictly read-only for priorities preview context.
     *
     * @return array{scheduled_chapters:array<string,int>,chapter_deadlines:array<string,array<string,string>>,exam_deadline_note:?string}
     */
    protected function readExistingPlannerAndDeadlinesReadOnly(int $studentId): array
    {
        $scheduledChapters = [];
        $chapterDeadlines = [];
        $examDeadlineNote = null;

        $today = new DateTimeImmutable('now', $this->timezone);
        $todayStr = $today->format('Y-m-d');
        $horizon21Str = $today->modify('+21 days')->format('Y-m-d');
        $isoYear = (int) $today->format('o');
        $isoWeek = (int) $today->format('W');
        $mondayStr = $today->setISODate($isoYear, $isoWeek, 1)->format('Y-m-d');
        $sundayStr = $today->setISODate($isoYear, $isoWeek, 7)->format('Y-m-d');

        $pState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default'),
            'Failed to read planner context for priorities preview'
        );
        $pData = $this->decodeRankStateRow($pState);
        $plannerMap = is_array($pData['planner'] ?? null) ? $pData['planner'] : [];

        foreach ($plannerMap as $dateKey => $dayVal) {
            if (!is_array($dayVal)) {
                continue;
            }
            $blocks = is_array($dayVal['blocks'] ?? null) ? $dayVal['blocks'] : [];
            foreach ($blocks as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                $chapRaw = trim((string) ($blk['chapter'] ?? $blk['title'] ?? ''));
                $norm = ChapterWeightageData::normalizeChapterName($chapRaw);
                if ($norm === '') {
                    continue;
                }
                if (is_string($dateKey) && $dateKey >= $mondayStr && $dateKey <= $sundayStr) {
                    $scheduledChapters[$norm] = ($scheduledChapters[$norm] ?? 0) + 1;
                }
                $tType = strtolower(trim((string) ($blk['task_type'] ?? '')));
                if (
                    is_string($dateKey)
                    && $dateKey >= $todayStr
                    && $dateKey <= $horizon21Str
                    && (str_contains($tType, 'test') || str_contains($tType, 'mock') || !empty($blk['deadline_date']))
                ) {
                    $dFmt = $this->formatShortDayMonth($dateKey);
                    $chapterDeadlines[$norm] = [
                        'date'  => $dateKey,
                        'label' => sprintf('Upcoming test/deadline on %s', $dFmt),
                    ];
                }
            }
        }

        $bpState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'blueprint', 'default'),
            'Failed to read blueprint context for priorities preview'
        );
        $bpData = $this->decodeRankStateRow($bpState);
        $examDate = trim((string) (
            $bpData['assumptions']['exam_date']
            ?? ($bpData['assumptions']['target_exam_date']
                ?? ($pData['assumptions']['exam_date']
                    ?? ($pData['assumptions']['target_exam_date'] ?? '')))
        ));
        if ($examDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate)) {
            $examDeadlineNote = sprintf('Target exam date from your plan: %s.', $this->formatShortDayMonth($examDate, true));
        }

        return [
            'scheduled_chapters' => $scheduledChapters,
            'chapter_deadlines'  => $chapterDeadlines,
            'exam_deadline_note' => $examDeadlineNote,
        ];
    }

    /**
     * Load published RECONNECT / REINFORCE lessons & real authored `linked_concept_lesson_id` prerequisites read-only.
     *
     * @return array{by_subtopic:array<int,array<int,array<string,mixed>>>,by_topic:array<int,array<int,array<string,mixed>>>,lessons_by_id:array<int,array<string,mixed>>,completed_lessons:array<int,bool>}
     */
    protected function loadPublishedAcademicLessonLinksReadOnly(int $studentId): array
    {
        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $tCourses = $this->wpdb->prefix . 'cnm_courses';
        $tProgress = $this->wpdb->prefix . 'cnm_lecture_progress';

        $rows = $this->wpdbGetResultsChecked(
            "SELECT l.id, l.course_id, l.title,
                    LOWER(c.product_code) AS product_code
             FROM {$tLessons} l
             INNER JOIN {$tCourses} c ON c.id = l.course_id
             WHERE l.status = 'published' AND c.status = 'published'
               AND LOWER(c.product_code) IN ('reconnect', 'reinforce')
             ORDER BY l.sort_order ASC, l.id ASC",
            'Failed to load published academic lessons'
        );

        $hasReconnect = (bool) $this->runCheckedDbCall(
            fn() => $this->entitlementRepo->hasAccess($studentId, 'reconnect'),
            'Failed to verify RECONNECT entitlement'
        );
        $hasReinforce = (bool) $this->runCheckedDbCall(
            fn() => $this->entitlementRepo->hasAccess($studentId, 'reinforce'),
            'Failed to verify REINFORCE entitlement'
        );

        $completedRows = $this->wpdbGetResultsChecked(
            $this->wpdb->prepare(
                "SELECT lesson_id FROM {$tProgress} WHERE student_id = %d AND is_completed = 1",
                $studentId
            ),
            'Failed to load completed lecture progress'
        );
        $completedMap = [];
        foreach ($completedRows as $cr) {
            $completedMap[(int) $cr['lesson_id']] = true;
        }

        $bySubtopic = [];
        $byTopic = [];
        $byId = [];
        foreach ($rows as $r) {
            $lid = (int) $r['id'];
            $pCode = (string) $r['product_code'];
            $meta = $this->courseRepo->getLessonMeta($lid);
            $r['topic_id'] = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
            $r['sub_topic_id'] = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;
            $r['linked_concept_lesson_id'] = !empty($meta['linked_concept_lesson_id']) ? (int) $meta['linked_concept_lesson_id'] : null;
            $accessible = ($pCode === 'reconnect' && $hasReconnect) || ($pCode === 'reinforce' && $hasReinforce);
            $r['is_accessible'] = $accessible;
            $byId[$lid] = $r;
            if (!empty($r['sub_topic_id'])) {
                $bySubtopic[(int) $r['sub_topic_id']][] = $r;
            }
            if (!empty($r['topic_id'])) {
                $byTopic[(int) $r['topic_id']][] = $r;
            }
        }

        return [
            'by_subtopic'       => $bySubtopic,
            'by_topic'          => $byTopic,
            'lessons_by_id'     => $byId,
            'completed_lessons' => $completedMap,
        ];
    }

    /**
     * Resolve real authored prerequisite / linked lesson info without inventing missing prerequisites.
     *
     * @param array<string, mixed> $lessonLinks
     * @return array<string, mixed>|null
     */
    protected function resolveRealPrerequisiteForItem(
        array $lessonLinks,
        ?int $subTopicId,
        ?int $topicId,
        string $rating
    ): ?array {
        $candidates = [];
        if ($subTopicId !== null && $subTopicId > 0 && !empty($lessonLinks['by_subtopic'][$subTopicId])) {
            $candidates = $lessonLinks['by_subtopic'][$subTopicId];
        } elseif ($topicId !== null && $topicId > 0 && !empty($lessonLinks['by_topic'][$topicId])) {
            $candidates = $lessonLinks['by_topic'][$topicId];
        }
        if (empty($candidates)) {
            return null;
        }

        $conceptLesson = null;
        $practiceLesson = null;
        foreach ($candidates as $c) {
            if ($c['product_code'] === 'reconnect' && $conceptLesson === null) {
                $conceptLesson = $c;
            } elseif ($c['product_code'] === 'reinforce' && $practiceLesson === null) {
                $practiceLesson = $c;
            }
        }

        // Check explicit linked_concept_lesson_id prerequisite on REINFORCE lesson
        if ($practiceLesson !== null && !empty($practiceLesson['linked_concept_lesson_id'])) {
            $linkedId = (int) $practiceLesson['linked_concept_lesson_id'];
            $linkedConcept = $lessonLinks['lessons_by_id'][$linkedId] ?? null;
            if ($linkedConcept !== null) {
                $prereqDone = !empty($lessonLinks['completed_lessons'][$linkedId]);
                if ($rating === 'B' && !$prereqDone) {
                    return [
                        'prerequisite_Incomplete' => true,
                        'concept_lesson_title'    => (string) $linkedConcept['title'],
                        'prerequisite_note'       => sprintf(
                            'Prerequisite concept lesson: %s (complete before or alongside %s)',
                            (string) $linkedConcept['title'],
                            (string) $practiceLesson['title']
                        ),
                        'lesson_url'              => !empty($linkedConcept['is_accessible'])
                            ? site_url('/dashboard/courses/lesson/' . $linkedId . '?return_to=rank_snapshot')
                            : (!empty($practiceLesson['is_accessible']) ? site_url('/dashboard/courses/lesson/' . (int) $practiceLesson['id'] . '?return_to=rank_snapshot') : null),
                    ];
                }
            }
        }

        if (($rating === 'C' || $rating === 'N/A') && $conceptLesson !== null) {
            return [
                'prerequisite_Incomplete' => empty($lessonLinks['completed_lessons'][(int) $conceptLesson['id']]),
                'concept_lesson_title'    => (string) $conceptLesson['title'],
                'prerequisite_note'       => sprintf('Linked concept lesson: %s', (string) $conceptLesson['title']),
                'lesson_url'              => !empty($conceptLesson['is_accessible'])
                    ? site_url('/dashboard/courses/lesson/' . (int) $conceptLesson['id'] . '?return_to=rank_snapshot')
                    : null,
            ];
        }

        if ($rating === 'B' && $practiceLesson !== null) {
            return [
                'prerequisite_Incomplete' => false,
                'concept_lesson_title'    => null,
                'prerequisite_note'       => sprintf('Linked advanced practice: %s', (string) $practiceLesson['title']),
                'lesson_url'              => !empty($practiceLesson['is_accessible'])
                    ? site_url('/dashboard/courses/lesson/' . (int) $practiceLesson['id'] . '?return_to=rank_snapshot')
                    : null,
            ];
        }

        return null;
    }

    /**
     * Build post-mutation response containing updated item, updated chapter, and updated coverage summaries.
     *
     * @param array<string, mixed> $rankData
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function buildMutationSuccessPayload(
        int $studentId,
        array $rankData,
        string $itemScope,
        string $itemId,
        string $chapId,
        string $stateCode,
        string $statusText,
        array $extra = []
    ): array {
        $syllabusMeta = $this->resolveStudentSyllabusMeta($studentId);
        try {
            $evidenceMap = $this->buildEvidenceMapForStudent($studentId);
        } catch (\Throwable $evErr) {
            $evidenceMap = ['by_subtopic' => [], 'by_topic' => [], 'unavailable' => true];
        }
        $tree = $this->buildSyllabusAssessmentTree($studentId, $syllabusMeta, $rankData, $evidenceMap);

        $updatedChapter = null;
        $updatedSubject = null;
        $updatedItem = null;

        foreach ($tree['subjects'] as $sObj) {
            foreach ($sObj['chapters'] as $chObj) {
                if ($chObj['chap_id'] === $chapId) {
                    $updatedChapter = $chObj;
                    $updatedSubject = [
                        'subject_id'               => $sObj['subject_id'],
                        'subject_key'              => $sObj['subject_key'],
                        'subject_name'             => $sObj['subject_name'],
                        'total_chapters'           => $sObj['total_chapters'],
                        'fully_rated_chapters'     => $sObj['fully_rated_chapters'],
                        'partially_rated_chapters' => $sObj['partially_rated_chapters'],
                        'unrated_chapters'         => $sObj['unrated_chapters'],
                        'fully_rated_label'        => $sObj['fully_rated_label'],
                        'partly_rated_label'       => $sObj['partly_rated_label'],
                    ];
                    if ($itemScope === 'chapter') {
                        $updatedItem = $chObj['chapter_item'];
                    } else {
                        foreach ($chObj['subtopics'] as $subRow) {
                            if ($subRow['item_id'] === $itemId) {
                                $updatedItem = $subRow;
                                break;
                            }
                        }
                    }
                    break 2;
                }
            }
        }

        return array_merge([
            'success'           => true,
            'conflict'          => false,
            'replayed'          => false,
            'state'             => $stateCode,
            'message'           => $statusText,
            'document_revision' => (int) ($rankData['revision'] ?? 1),
            'item_scope'        => $itemScope,
            'item_id'           => $itemId,
            'chap_id'           => $chapId,
            'item'              => $updatedItem,
            'chapter'           => $updatedChapter,
            'subject_summary'   => $updatedSubject,
            'coverage_totals'   => $tree['totals'],
        ], $extra);
    }

    /**
     * Extract current item rating, timestamp, and `item_revision` from locked `rank_snapshot` document.
     *
     * @param array<string, mixed> $rankData
     * @param array<string, mixed> $canonicalTarget
     * @return array<string, mixed>
     */
    protected function extractCurrentItemEntry(
        array $rankData,
        string $itemScope,
        string $itemId,
        array $canonicalTarget
    ): array {
        if ($itemScope === 'subtopic') {
            $rawSubGrades = is_array($rankData['subtopic_grades'] ?? null) ? $rankData['subtopic_grades'] : [];
            $rawSubRatings = is_array($rankData['subtopic_ratings'] ?? null) ? $rankData['subtopic_ratings'] : [];
            $chapId = $canonicalTarget['chap_id'];
            $nested = is_array($rawSubGrades[$chapId] ?? null) ? $rawSubGrades[$chapId] : [];
            $meta = is_array($rawSubRatings[$itemId] ?? null) ? $rawSubRatings[$itemId] : [];

            $rating = $this->normalizeRating($rawSubGrades[$itemId] ?? ($nested[$itemId] ?? ($meta['rating'] ?? null)));
            $ratedAt = ($rating !== null && !empty($meta['rated_at'])) ? (string) $meta['rated_at'] : null;
            $itemRev = isset($meta['item_revision']) ? (int) $meta['item_revision'] : ($rating !== null ? 1 : 0);

            return [
                'item_scope'        => 'subtopic',
                'item_id'           => $itemId,
                'rating'            => $rating,
                'rated_at'          => $ratedAt,
                'rated_date_label'  => $this->formatRatedDateLabel($ratedAt, $rating !== null),
                'item_revision'     => $itemRev,
                'previous_rating'   => $this->normalizeRating($meta['previous_rating'] ?? null),
                'previous_rated_at' => !empty($meta['previous_rated_at']) ? (string) $meta['previous_rated_at'] : null,
            ];
        }

        $directGrades = $this->extractEffectiveDirectGradesMap($rankData);
        $rawChapRatings = is_array($rankData['chapter_ratings'] ?? null) ? $rankData['chapter_ratings'] : [];
        $meta = is_array($rawChapRatings[$itemId] ?? null) ? $rawChapRatings[$itemId] : [];
        $rating = $this->normalizeRating($directGrades[$itemId] ?? ($meta['rating'] ?? null));
        $ratedAt = ($rating !== null && !empty($meta['rated_at'])) ? (string) $meta['rated_at'] : null;
        $itemRev = isset($meta['item_revision']) ? (int) $meta['item_revision'] : ($rating !== null ? 1 : 0);

        return [
            'item_scope'        => 'chapter',
            'item_id'           => $itemId,
            'rating'            => $rating,
            'rated_at'          => $ratedAt,
            'rated_date_label'  => $this->formatRatedDateLabel($ratedAt, $rating !== null),
            'item_revision'     => $itemRev,
            'previous_rating'   => $this->normalizeRating($meta['previous_rating'] ?? null),
            'previous_rated_at' => !empty($meta['previous_rated_at']) ? (string) $meta['previous_rated_at'] : null,
        ];
    }

    /**
     * Extract direct chapter grades while guarding against legacy untouched bulk-'N/A' dumps.
     *
     * @param array<string, mixed> $rankData
     * @return array<string, string>
     */
    protected function extractEffectiveDirectGradesMap(array $rankData): array
    {
        $rawGrades = is_array($rankData['grades'] ?? null) ? $rankData['grades'] : [];
        if (empty($rawGrades)) {
            return [];
        }

        if (
            empty($rankData['subtopic_grades'])
            && empty($rankData['subtopic_ratings'])
            && empty($rankData['explicit_na_confirmed'])
            && isset($rankData['total_assessed'])
            && (int) $rankData['total_assessed'] === 0
            && count($rawGrades) >= 30
        ) {
            $allNa = true;
            foreach ($rawGrades as $val) {
                if ($this->normalizeRating($val) !== 'N/A') {
                    $allNa = false;
                    break;
                }
            }
            if ($allNa) {
                return [];
            }
        }

        $clean = [];
        foreach ($rawGrades as $k => $v) {
            $norm = $this->normalizeRating($v);
            if ($norm !== null) {
                $clean[(string) $k] = $norm;
            }
        }
        return $clean;
    }

    /**
     * Count total explicitly rated items (including explicit N/A) in `rank_snapshot` document.
     *
     * @param array<string, mixed> $rankData
     */
    protected function countTotalExplicitItemsInDocument(array $rankData): int
    {
        $count = 0;
        $direct = $this->extractEffectiveDirectGradesMap($rankData);
        $count += count($direct);

        $subGrades = is_array($rankData['subtopic_grades'] ?? null) ? $rankData['subtopic_grades'] : [];
        foreach ($subGrades as $val) {
            if (is_array($val)) {
                continue;
            }
            if ($this->normalizeRating($val) !== null) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Coordinate student-scoped mutations under a MySQL named lock.
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    protected function withStudentLock(int $studentId, callable $callback): mixed
    {
        $lockKey = sprintf('cnm_rank_snapshot_lock_%d', $studentId);
        $acquired = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockKey));
        if ((int) $acquired !== 1) {
            throw new RuntimeException('Could not acquire assessment save lock. Please retry.');
        }

        try {
            return $callback();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockKey));
        }
    }

    /**
     * Lock the student's `rank_snapshot` row (`FOR UPDATE`) inside an active transaction.
     *
     * @return array<string, mixed>|null
     */
    protected function lockCurrentRankStateRow(int $studentId): ?array
    {
        $table = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $row = $this->wpdbGetRowChecked(
            $this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND tool_type = 'rank_snapshot' AND tool_key = 'default' LIMIT 1 FOR UPDATE",
                $studentId
            ),
            'Failed to lock Rank Snapshot state row'
        );

        if (is_array($row)) {
            $decoded = json_decode((string) ($row['data'] ?? ''), true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Stored Rank Snapshot state could not be decoded.');
            }
            // Also guard untouched legacy bulk-'N/A' dump before first per-item mutation so we never persist 78 phantom N/As!
            if (
                !empty($decoded['grades'])
                && empty($decoded['subtopic_grades'])
                && empty($decoded['subtopic_ratings'])
                && empty($decoded['explicit_na_confirmed'])
                && isset($decoded['total_assessed'])
                && (int) $decoded['total_assessed'] === 0
                && count($decoded['grades']) >= 30
            ) {
                $allNa = true;
                foreach ($decoded['grades'] as $gv) {
                    if ($this->normalizeRating($gv) !== 'N/A') {
                        $allNa = false;
                        break;
                    }
                }
                if ($allNa) {
                    $decoded['grades'] = [];
                }
            }
            $row['data_decoded'] = $decoded;
            return $row;
        }

        return null;
    }

    /**
     * Check `wp_cnm_rank_snapshot_actions` for an already-processed `(student_id, action_id)`.
     *
     * @return array<string, mixed>|null
     */
    protected function checkIdempotentActionLedger(
        int $studentId,
        string $actionId,
        string $payloadHash,
        bool $forUpdate = false
    ): ?array {
        $table = $this->wpdb->prefix . 'cnm_rank_snapshot_actions';
        $lockClause = $forUpdate ? ' FOR UPDATE' : '';
        $row = $this->wpdbGetRowChecked(
            $this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND action_id = %s LIMIT 1{$lockClause}",
                $studentId,
                $actionId
            ),
            'Failed to query Rank Snapshot idempotent action ledger'
        );

        if (!is_array($row)) {
            return null;
        }

        if (!hash_equals((string) $row['payload_hash'], $payloadHash)) {
            return [
                'conflict'    => true,
                'http_status' => 409,
                'error_code'  => 'replay_payload_mismatch',
                'message'     => 'This action_id was already used with a different rating payload.',
            ];
        }

        $decoded = json_decode((string) ($row['response_json'] ?? ''), true);
        if (!is_array($decoded)) {
            $decoded = ['success' => true];
        }
        $decoded['replayed'] = true;
        return $decoded;
    }

    /**
     * Record a confirmed mutation in `wp_cnm_rank_snapshot_actions`.
     *
     * @param array<string, mixed> $responsePayload
     */
    protected function recordIdempotentAction(
        int $studentId,
        string $actionId,
        string $operation,
        string $itemScope,
        string $itemId,
        string $payloadHash,
        int $docRevision,
        int $itemRevision,
        array $responsePayload
    ): void {
        $table = $this->wpdb->prefix . 'cnm_rank_snapshot_actions';
        $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true)) ? 1 : 0;

        $inserted = $this->wpdb->insert(
            $table,
            [
                'student_id'              => $studentId,
                'action_id'               => $actionId,
                'operation'               => $operation,
                'item_scope'              => $itemScope,
                'item_id'                 => $itemId,
                'payload_hash'            => $payloadHash,
                'resulting_revision'      => $docRevision,
                'resulting_item_revision' => $itemRevision,
                'response_json'           => wp_json_encode($responsePayload),
                'is_test_fixture'         => $isFixture,
                'created_at'              => (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s'),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s']
        );

        if ($inserted === false) {
            throw new RuntimeException('Failed to record Rank Snapshot action ledger entry: ' . $this->wpdb->last_error);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeRankStateRow(?object $stateObj): array
    {
        if ($stateObj === null) {
            return [];
        }
        if (isset($stateObj->data_decoded) && is_array($stateObj->data_decoded)) {
            return $stateObj->data_decoded;
        }
        $raw = (string) ($stateObj->data ?? '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Stored Rank Snapshot state could not be decoded.');
        }
        return $decoded;
    }

    /**
     * @param array<string, mixed>|null $lockedRow
     * @return array<string, mixed>
     */
    protected function decodeRankStateArray(?array $lockedRow): array
    {
        if ($lockedRow === null) {
            return [];
        }
        if (isset($lockedRow['data_decoded']) && is_array($lockedRow['data_decoded'])) {
            return $lockedRow['data_decoded'];
        }
        return [];
    }

    protected function normalizeRating(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $raw = $raw['rating'] ?? ($raw['grade'] ?? null);
        }
        if (!is_string($raw) && !is_numeric($raw)) {
            return null;
        }
        $norm = strtoupper(trim((string) $raw));
        if ($norm === 'NA') {
            $norm = 'N/A';
        }
        return in_array($norm, self::VALID_RATINGS, true) ? $norm : null;
    }

    protected function cleanChapterDisplayTitle(string $rawChapter): string
    {
        $cleaned = preg_replace('/^\d+\s+/', '', trim($rawChapter));
        return ($cleaned !== null && $cleaned !== '') ? $cleaned : trim($rawChapter);
    }

    protected function formatRatedDateLabel(?string $isoTs, bool $isRated): ?string
    {
        if (!$isRated) {
            return null;
        }
        if ($isoTs === null || trim($isoTs) === '') {
            return 'Rated previously';
        }
        $short = $this->formatShortDayMonth($isoTs);
        return $short !== '' ? ('Rated ' . $short) : 'Rated previously';
    }

    protected function formatShortDayMonth(?string $isoTs, bool $includeYear = false): string
    {
        if ($isoTs === null || trim($isoTs) === '') {
            return '';
        }
        try {
            $dt = new DateTimeImmutable($isoTs, $this->timezone);
            return $dt->format($includeYear ? 'j M Y' : 'j M');
        } catch (\Throwable $e) {
            return '';
        }
    }

    protected function canonicalSubjectName(string $raw): string
    {
        $lower = strtolower(trim($raw));
        if ($lower === 'math' || $lower === 'maths' || str_contains($lower, 'mathemat')) {
            return 'Mathematics';
        }
        if (str_contains($lower, 'phys')) {
            return 'Physics';
        }
        if (str_contains($lower, 'chem')) {
            return 'Chemistry';
        }
        if (str_contains($lower, 'bio')) {
            return 'Biology';
        }
        return trim($raw);
    }

    protected function computeInitials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';
        foreach ($parts as $p) {
            if ($p !== '') {
                $letters .= mb_strtoupper(mb_substr($p, 0, 1));
            }
            if (mb_strlen($letters) >= 2) {
                break;
            }
        }
        return $letters !== '' ? $letters : 'ST';
    }

    /**
     * @param array<string, mixed>|null $assignedMentor
     * @return array<string, mixed>|null
     */
    protected function buildMentorHeader(?array $assignedMentor, bool $isParentViewer): ?array
    {
        if ($isParentViewer) {
            return null;
        }
        if ($assignedMentor !== null) {
            return [
                'assigned'    => true,
                'label'       => 'My mentor',
                'mentor_name' => (string) $assignedMentor['mentor_name'],
                'url'         => site_url('/dashboard?refocus_tab=review#plan'),
            ];
        }
        return [
            'assigned'    => false,
            'label'       => 'My mentor',
            'mentor_name' => null,
            'url'         => '',
        ];
    }

    /**
     * Build consistent unavailable/retry Rank Snapshot view model when a core state or taxonomy query fails.
     *
     * @param array<string, mixed>      $syllabusMeta
     * @param array<string, mixed>      $navigation
     * @param array<string, mixed>|null $mentorHeader
     * @return array<string, mixed>
     */
    protected function buildUnavailableViewModel(
        int $studentId,
        string $studentName,
        string $initials,
        bool $isParentViewer,
        array $syllabusMeta,
        array $navigation,
        ?array $mentorHeader,
        string $errorDetail
    ): array {
        return [
            'status'        => 'unavailable',
            'retryable'     => true,
            'can_edit'      => false,
            'error_code'    => 'rank_snapshot_unavailable',
            'error_message' => 'Your topic readiness assessment is temporarily unavailable. Please retry in a moment.',
            'error_detail'  => $errorDetail,
            'student'       => [
                'id'             => $studentId,
                'display_name'   => $studentName,
                'initials'       => $initials,
                'is_parent_view' => $isParentViewer,
                'exam'           => $syllabusMeta['exam'],
                'class_label'    => $syllabusMeta['class_label'],
            ],
            'navigation'    => $navigation,
            'mentor_header' => $mentorHeader,
            'header'        => [
                'breadcrumb_root'     => 'REFOCUS',
                'breadcrumb_root_url' => site_url('/dashboard/refocus'),
                'breadcrumb_leaf'     => 'Rank Snapshot',
                'title'               => 'Rank Snapshot',
                'subtitle'            => 'Topic readiness assessment',
                'helper_copy'         => 'Rate one chapter at a time. Your ratings help shape your plan.',
            ],
            'rating_guide'  => [
                'options'          => self::getRatingDefinitions(),
                'unrated_note'     => 'Unrated is different from N/A.',
                'self_report_note' => 'These are student self-assessments, not verified mastery.',
            ],
        ];
    }

    /**
     * Execute a database/repository callback while suppressing raw HTML error printing
     * and throwing a RuntimeException on any underlying MySQL query error (`$wpdb->last_error`).
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    protected function runCheckedDbCall(callable $callback, string $contextMessage): mixed
    {
        $prevSuppress = $this->wpdb->suppress_errors(true);
        $this->wpdb->last_error = '';
        try {
            $result = $callback();
            $lastErr = (string) $this->wpdb->last_error;
        } finally {
            $this->wpdb->suppress_errors($prevSuppress);
        }

        if ($lastErr !== '') {
            throw new RuntimeException($contextMessage . ': ' . $lastErr);
        }

        return $result;
    }

    /**
     * Execute `$wpdb->get_results($sql, ARRAY_A)` and distinguish genuine 0-row results (`[]`)
     * from actual MySQL query failures (`null` or non-empty `$wpdb->last_error`).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function wpdbGetResultsChecked(string $sql, string $contextMessage): array
    {
        $rows = $this->runCheckedDbCall(
            fn() => $this->wpdb->get_results($sql, ARRAY_A),
            $contextMessage
        );
        if (!is_array($rows)) {
            throw new RuntimeException($contextMessage . ': query returned non-array result.');
        }
        return $rows;
    }

    /**
     * Execute `$wpdb->get_row($sql, ARRAY_A)` and distinguish `null` (no matching row)
     * from actual MySQL query failures (`$wpdb->last_error !== ''`).
     *
     * @return array<string, mixed>|null
     */
    protected function wpdbGetRowChecked(string $sql, string $contextMessage): ?array
    {
        $row = $this->runCheckedDbCall(
            fn() => $this->wpdb->get_row($sql, ARRAY_A),
            $contextMessage
        );
        return is_array($row) ? $row : null;
    }

    /**
     * Execute `$wpdb->get_var($sql)` and throw on actual MySQL query failure.
     */
    protected function wpdbGetVarChecked(string $sql, string $contextMessage): mixed
    {
        return $this->runCheckedDbCall(
            fn() => $this->wpdb->get_var($sql),
            $contextMessage
        );
    }
}
