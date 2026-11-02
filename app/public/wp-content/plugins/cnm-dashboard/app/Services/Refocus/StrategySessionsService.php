<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Contracts\MediaProviderInterface;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\LessonBookmarkRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\ActionConflictException;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;
use CNM\Dashboard\Exceptions\StrategySessionsConflictException;
use CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;
use CNM\Dashboard\Services\OutboxWorkerService;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Domain Service for REFOCUS Strategy Sessions v1.
 *
 * Implements the connected teaching-to-application student journey:
 * Find relevant guidance -> Watch -> Save an exercise -> Apply the method
 * through an existing tool -> Record a trial -> Revisit the outcome.
 *
 * Reuses existing stores and services without creating duplicate engines:
 * - Course & lesson storage: `CourseRepository` (`wp_cnm_courses.product_code = 'refocus'`, `wp_cnm_course_lessons`)
 * - Strategy session specs: `wp_cnm_strategy_session_specs`
 * - Playback & separated resume/coverage: `LectureProgressRepository` (`wp_cnm_lecture_progress`)
 * - Timestamped bookmarks: `LessonBookmarkRepository` (`wp_cnm_lesson_bookmarks`)
 * - Timestamped doubts: `DoubtRepository` (`wp_cnm_doubts` + `OutboxWorkerService`)
 * - Canonical planner: `PlanJourneyService` (`wp_cnm_universal_tool_states`, `tool_type = 'power_planner'`, `instance_key = 'default'`)
 * - Strategy applications & follow-ups: `wp_cnm_strategy_applications`
 */
class StrategySessionsService
{
    public const SUPPORTED_TOOLS = [
        'weekly_planner' => 'Weekly Planner',
        'daily_missions' => 'Daily Missions',
        'focus_blocks'   => 'Focus Blocks',
        'none'           => 'Standalone study method',
    ];

    public const APPLICATION_MODES = [
        'edit_or_create_task' => 'Edit existing task or add task',
        'edit_existing_task'  => 'Edit existing task',
        'create_task'         => 'Create new task',
        'standalone_method'   => 'Apply in study without task change',
    ];

    public const EXERCISE_STATUSES = [
        'draft' => 'Draft',
        'saved' => 'Saved',
    ];

    public const APPLICATION_STATUSES = [
        'chosen'             => 'Chosen · Not tried yet',
        'planned'            => 'Planned · Not tried yet',
        'tried'              => 'Tried · Student-reported',
        'follow_up_recorded' => 'Follow-up recorded · Student-reported',
        'stopped'            => 'Stopped',
    ];

    public const FEEDBACK_OUTCOMES = [
        'helped'        => 'Helped',
        'partly_helped' => 'Partly helped',
        'did_not_help'  => 'Did not help',
        'unsure'        => 'Unsure',
    ];

    public const VALID_FEEDBACK_OUTCOMES = [
        'helped',
        'partly_helped',
        'did_not_help',
        'unsure',
    ];

    public const HONESTY_FOOTER_TEXT = 'Methods are tracked from your saved exercises and follow-ups, not from watching alone.';

    protected wpdb $wpdb;
    protected UniversalToolRepository $toolRepo;
    protected EntitlementRepository $entitlementRepo;
    protected CourseRepository $courseRepo;
    protected LectureProgressRepository $progressRepo;
    protected LessonBookmarkRepository $bookmarkRepo;
    protected DoubtRepository $doubtRepo;
    protected MediaProviderInterface $mediaProvider;
    protected OutboxWorkerService $outboxService;
    protected PlanJourneyService $planService;

    /** @var array<string, string> */
    protected array $simulatedFailures = [];

    /** @var callable|null */
    protected $failureInjectionHook = null;

    public function __construct(
        ?wpdb $wpdb = null,
        ?UniversalToolRepository $toolRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?CourseRepository $courseRepo = null,
        ?LectureProgressRepository $progressRepo = null,
        ?LessonBookmarkRepository $bookmarkRepo = null,
        ?DoubtRepository $doubtRepo = null,
        ?MediaProviderInterface $mediaProvider = null,
        ?OutboxWorkerService $outboxService = null,
        ?PlanJourneyService $planService = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->toolRepo = $toolRepo ?? (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : new UniversalToolRepository());
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($this->wpdb));
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : new CourseRepository($this->entitlementRepo, $this->wpdb));
        $this->outboxService = $outboxService ?? (function_exists('cnm_app') ? cnm_app(OutboxWorkerService::class) : new OutboxWorkerService());
        $this->progressRepo = $progressRepo ?? (function_exists('cnm_app') ? cnm_app(LectureProgressRepository::class) : new LectureProgressRepository($this->courseRepo, $this->outboxService, $this->wpdb));
        $this->bookmarkRepo = $bookmarkRepo ?? (function_exists('cnm_app') ? cnm_app(LessonBookmarkRepository::class) : new LessonBookmarkRepository($this->wpdb));
        $this->doubtRepo = $doubtRepo ?? (function_exists('cnm_app') ? cnm_app(DoubtRepository::class) : new DoubtRepository($this->wpdb));
        $this->mediaProvider = $mediaProvider ?? (function_exists('cnm_app') ? cnm_app(MediaProviderInterface::class) : new LocalFixtureMediaProvider());
        $this->planService = $planService ?? new PlanJourneyService($this->toolRepo);
    }

    public function getPlanJourneyService(): PlanJourneyService
    {
        return $this->planService;
    }

    public function getLectureProgressRepository(): LectureProgressRepository
    {
        return $this->progressRepo;
    }

    public function setSimulatedFailure(string $checkpoint, string $message): void
    {
        $this->simulatedFailures[$checkpoint] = $message;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    public function setFailureInjectionHook(?callable $hook): void
    {
        $this->failureInjectionHook = $hook;
    }

    public function clearFailureInjectionHook(): void
    {
        $this->failureInjectionHook = null;
    }

    /**
     * Trigger deterministic failure checkpoints for tests & disposable browser fixtures:
     * - `read_workspace`
     * - `save_exercise`
     * - `after_planner_mutation`
     * - `before_final_application_save`
     * - `mark_tried`
     * - `save_follow_up`
     * - `stop_application`
     *
     * @param array<string, mixed> $context
     */
    protected function triggerFailureCheckpointIfArmed(int $studentId, string $checkpoint, array $context = []): void
    {
        if ($this->failureInjectionHook !== null) {
            ($this->failureInjectionHook)($checkpoint, $studentId, $context);
        }

        if (isset($this->simulatedFailures[$checkpoint])) {
            $msg = $this->simulatedFailures[$checkpoint];
            unset($this->simulatedFailures[$checkpoint]);
            throw new StrategySessionsConflictException($msg, 'simulated_checkpoint_failure', 503, [
                'checkpoint' => $checkpoint,
            ]);
        }

        if ($studentId > 0) {
            $optKey = 'cnm_ss_fail_checkpoint_' . $studentId;
            $armed = get_option($optKey, null);
            if (is_array($armed) && ($armed['checkpoint'] ?? '') === $checkpoint) {
                $remaining = (int) ($armed['remaining'] ?? 1);
                if ($remaining <= 1) {
                    delete_option($optKey);
                } else {
                    $armed['remaining'] = $remaining - 1;
                    update_option($optKey, $armed, false);
                }
                $errorCode = (string) ($armed['error_code'] ?? 'simulated_checkpoint_failure');
                $httpStatus = (int) ($armed['http_status'] ?? 503);
                $message = (string) ($armed['message'] ?? "Simulated failure at checkpoint '{$checkpoint}'.");
                throw new StrategySessionsConflictException($message, $errorCode, $httpStatus, [
                    'checkpoint' => $checkpoint,
                ]);
            }
        }

        if ($studentId > 0 && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            $transientKey = 'cnm_test_ss_fail_' . $studentId;
            $cfg = get_transient($transientKey);
            if (is_array($cfg) && (int) ($cfg['remaining'] ?? 0) > 0) {
                $armedOp = strtolower(trim((string) ($cfg['operation'] ?? ($cfg['source'] ?? ''))));
                if ($armedOp === $checkpoint || $armedOp === 'all') {
                    $cfg['remaining'] = (int) $cfg['remaining'] - 1;
                    if ($cfg['remaining'] <= 0) {
                        delete_transient($transientKey);
                    } else {
                        set_transient($transientKey, $cfg, 300);
                    }
                    throw new RuntimeException(
                        (string) ($cfg['message'] ?? 'Simulated Strategy Sessions temporary service interruption.'),
                        503
                    );
                }
            }
        }
    }

    protected function specsTable(): string
    {
        return $this->wpdb->prefix . 'cnm_strategy_session_specs';
    }

    protected function applicationsTable(): string
    {
        return $this->wpdb->prefix . 'cnm_strategy_applications';
    }

    protected function coursesTable(): string
    {
        return $this->wpdb->prefix . 'cnm_courses';
    }

    protected function lessonsTable(): string
    {
        return $this->wpdb->prefix . 'cnm_course_lessons';
    }

    protected function progressTable(): string
    {
        return $this->wpdb->prefix . 'cnm_lecture_progress';
    }

    protected function tableExists(string $fullTableName): bool
    {
        $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $fullTableName));
        return $found === $fullTableName;
    }

    /**
     * Build the Strategy Sessions program navigation (Section 2).
     * Strictly marks ONLY `strategy_sessions` as active without changing other pages' navigation.
     *
     * @return array<string, mixed>
     */
    public function buildNavigation(int $studentId, bool $isParentViewer): array
    {
        $isScopedParent = ($isParentViewer && $studentId > 0);
        $urlFor = static function (string $path) use ($isScopedParent, $studentId): string {
            $base = site_url($path);
            return $isScopedParent ? add_query_arg('student_id', $studentId, $base) : $base;
        };

        $workspaceUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/parent'))
            : site_url('/dashboard#today');
        $workspaceLabel = $isScopedParent ? 'Parent portal' : 'My workspace';
        $footerLabel = $isScopedParent ? 'Parent portal' : 'Student workspace';

        return [
            'back_to_workspace' => [
                'label' => $workspaceLabel,
                'url'   => $workspaceUrl,
            ],
            'overview' => [
                'key'        => 'overview',
                'label'      => 'Overview',
                'url'        => $urlFor('/dashboard/refocus'),
                'active'     => false,
                'accessible' => true,
            ],
            'groups' => [
                [
                    'heading' => 'ASSESS & PLAN',
                    'items'   => [
                        [
                            'key'        => 'rank_snapshot',
                            'label'      => 'Rank Snapshot',
                            'url'        => $urlFor('/dashboard/refocus/rank-snapshot'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'blueprint',
                            'label'      => '90-Day Blueprint',
                            'url'        => $urlFor('/dashboard/refocus/blueprint'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'weekly_planner',
                            'label'      => 'Weekly Planner',
                            'url'        => $urlFor('/dashboard/refocus/weekly-planner'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                    ],
                ],
                [
                    'heading' => 'EXECUTE',
                    'items'   => [
                        [
                            'key'        => 'daily_missions',
                            'label'      => 'Daily Missions',
                            'url'        => $urlFor('/dashboard/refocus/daily-missions'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'focus_blocks',
                            'label'      => 'Focus Blocks',
                            'url'        => $urlFor('/dashboard/refocus/focus-blocks'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                    ],
                ],
                [
                    'heading' => 'REVIEW & IMPROVE',
                    'items'   => [
                        [
                            'key'        => 'mock_autopsy',
                            'label'      => 'Mock Autopsy',
                            'url'        => $urlFor('/dashboard/refocus/mock-autopsy'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'weekly_review',
                            'label'      => 'Weekly Review',
                            'url'        => $urlFor('/dashboard/refocus/weekly-review'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'strategy_sessions',
                            'label'      => 'Strategy Sessions',
                            'url'        => $urlFor('/dashboard/refocus/strategy-sessions'),
                            'active'     => true,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'progress_wins',
                            'label'      => 'Progress & Wins',
                            'url'        => site_url('/dashboard#refocus-win-vault'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                    ],
                ],
            ],
            'footer_workspace' => [
                'label' => $footerLabel,
                'url'   => $workspaceUrl,
            ],
        ];
    }

    /**
     * Format seconds as `mm:ss` (or `h:mm:ss` if >= 1 hour).
     */
    public static function formatTimestampMmSs(int $seconds): string
    {
        $secs = max(0, $seconds);
        $mins = intdiv($secs, 60);
        $rem = $secs % 60;
        return sprintf('%02d:%02d', $mins, $rem);
    }

    /**
     * Format duration seconds as human label (`14 min`) or null if unavailable.
     */
    public static function formatDurationLabel(int $durationSeconds): ?string
    {
        if ($durationSeconds <= 0) {
            return null;
        }
        $mins = max(1, (int) round($durationSeconds / 60));
        return $mins . ' min';
    }

    /* =========================================================================
     * 1. CONTENT MODEL & AUTHORING (Section 3)
     * ========================================================================= */

    /**
     * Create or update a REFOCUS Strategy Session using the existing `CourseRepository`
     * plus explicit strategy session specification in `wp_cnm_strategy_session_specs`.
     *
     * Never infers tool mappings from title similarity or arbitrary text.
     *
     * @param int|array<string, mixed> $actorIdOrPayload
     * @param array<string, mixed>|int $payloadOrActorId
     * @return array<string, mixed>
     */
    public function upsertStrategySession(int|array $actorIdOrPayload, array|int $payloadOrActorId = 0): array
    {
        if (is_array($actorIdOrPayload)) {
            $payload = $actorIdOrPayload;
            $actorId = is_int($payloadOrActorId) ? $payloadOrActorId : 0;
        } else {
            $actorId = $actorIdOrPayload;
            $payload = is_array($payloadOrActorId) ? $payloadOrActorId : [];
        }

        $title = trim(sanitize_text_field((string) ($payload['title'] ?? '')));
        if ($title === '') {
            throw new InvalidArgumentException('Strategy Session title is required.');
        }

        $category = trim(sanitize_text_field((string) ($payload['category'] ?? 'Planning')));
        if ($category === '') {
            $category = 'Planning';
        }
        $learningOutcome = trim(sanitize_textarea_field((string) ($payload['learning_outcome'] ?? '')));
        $description = trim(wp_kses_post((string) ($payload['description'] ?? '')));
        $sessionVersion = isset($payload['session_version'])
            ? max(1, (int) $payload['session_version'])
            : (isset($payload['content_version']) ? max(1, (int) $payload['content_version']) : 1);
        $exerciseVersion = isset($payload['exercise_version'])
            ? max(1, (int) $payload['exercise_version'])
            : $sessionVersion;
        $isIntroductory = !empty($payload['is_introductory']) ? 1 : 0;
        $isTestFixture = !empty($payload['is_test_fixture']) ? 1 : 0;

        $status = isset($payload['status']) && in_array($payload['status'], ['draft', 'published', 'archived'], true)
            ? (string) $payload['status']
            : 'draft';
        $courseStatus = isset($payload['course_status']) && in_array($payload['course_status'], ['draft', 'published', 'archived'], true)
            ? (string) $payload['course_status']
            : $status;

        $mediaProvider = trim(sanitize_text_field((string) ($payload['media_provider'] ?? 'local_fixture')));
        $mediaReference = trim(sanitize_text_field((string) ($payload['media_reference'] ?? 'sample-lecture.mp4')));
        if ($mediaReference === '') {
            throw new InvalidArgumentException('Strategy Session requires a valid media_reference.');
        }
        $durationSeconds = isset($payload['duration_seconds']) ? max(0, (int) $payload['duration_seconds']) : 0;
        $sortOrder = isset($payload['sort_order']) ? (int) $payload['sort_order'] : 0;

        // Validate explicit exercise & tool mapping (NEVER inferred from title)
        $rawExercise = is_array($payload['exercise'] ?? null)
            ? $payload['exercise']
            : (is_array($payload['exercise_spec'] ?? null) ? $payload['exercise_spec'] : []);
        $supportedTool = strtolower(trim((string) ($rawExercise['supported_tool'] ?? ($payload['supported_tool'] ?? 'none'))));
        if (!array_key_exists($supportedTool, self::SUPPORTED_TOOLS)) {
            throw new InvalidArgumentException("Unsupported Strategy Session tool mapping: '{$supportedTool}'.");
        }

        $applicationMode = strtolower(trim((string) ($rawExercise['application_mode'] ?? ($payload['application_mode'] ?? 'standalone_method'))));
        if (!array_key_exists($applicationMode, self::APPLICATION_MODES)) {
            throw new InvalidArgumentException("Unsupported Strategy Session application_mode: '{$applicationMode}'.");
        }

        // If supportedTool is 'none', applicationMode must be standalone_method
        if ($supportedTool === 'none') {
            $applicationMode = 'standalone_method';
        }

        $exerciseTitle = trim(sanitize_text_field((string) ($rawExercise['title'] ?? ($payload['exercise_title'] ?? ''))));
        if ($exerciseTitle === '') {
            $exerciseTitle = 'Apply this method';
        }
        $exercisePrompt = trim(sanitize_textarea_field((string) ($rawExercise['prompt'] ?? ($payload['exercise_prompt'] ?? ''))));
        if ($exercisePrompt === '') {
            $exercisePrompt = 'Write the specific next action you will try in your study.';
        }

        $supportsTaskSelector = array_key_exists('supports_task_selector', $rawExercise)
            ? (bool) $rawExercise['supports_task_selector']
            : (($supportedTool === 'weekly_planner' || $supportedTool === 'daily_missions')
                && in_array($applicationMode, ['edit_or_create_task', 'edit_existing_task', 'create_task'], true));
        $supportsNewTask = array_key_exists('supports_new_task', $rawExercise)
            ? (bool) $rawExercise['supports_new_task']
            : (($supportedTool === 'weekly_planner' || $supportedTool === 'daily_missions')
                && in_array($applicationMode, ['edit_or_create_task', 'create_task'], true));

        $exerciseSpec = [
            'exercise_id'               => sanitize_key((string) ($rawExercise['exercise_id'] ?? ('ex_' . $exerciseVersion))),
            'version'                   => $exerciseVersion,
            'title'                     => $exerciseTitle,
            'prompt'                    => $exercisePrompt,
            'short_summary'             => trim(sanitize_text_field((string) ($rawExercise['short_summary'] ?? $exerciseTitle))),
            'supported_tool'            => $supportedTool,
            'supported_tool_label'      => self::SUPPORTED_TOOLS[$supportedTool],
            'application_mode'          => $applicationMode,
            'supports_task_selector'    => $supportsTaskSelector,
            'supports_new_task'         => $supportsNewTask,
            'default_proposed_duration' => isset($rawExercise['default_proposed_duration']) && is_numeric($rawExercise['default_proposed_duration'])
                ? max(5, min(480, (int) $rawExercise['default_proposed_duration']))
                : null,
            'action_placeholder'        => trim(sanitize_text_field((string) ($rawExercise['action_placeholder'] ?? 'Write the concrete step you will take...'))),
        ];

        // Normalize authored chapters
        $chapters = [];
        $rawChapters = is_array($payload['chapters'] ?? null) ? $payload['chapters'] : [];
        foreach ($rawChapters as $idx => $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $chTitle = trim(sanitize_text_field((string) ($ch['title'] ?? '')));
            if ($chTitle === '') {
                continue;
            }
            $ts = max(0, (int) ($ch['timestamp_seconds'] ?? ($ch['start_seconds'] ?? 0)));
            $chapters[] = [
                'chapter_id'        => sanitize_key((string) ($ch['chapter_id'] ?? ('ch_' . ($idx + 1)))),
                'order'             => $idx + 1,
                'title'             => $chTitle,
                'timestamp_seconds' => $ts,
                'formatted_time'    => self::formatTimestampMmSs($ts),
            ];
        }

        // Normalize optional captions (only present when explicitly supplied)
        $captions = [];
        $rawCaptions = is_array($payload['captions'] ?? null) ? $payload['captions'] : [];
        if (empty($rawCaptions) && !empty($payload['captions_available'])) {
            $captions = [
                'available' => true,
                'language'  => 'en',
                'label'     => 'English',
                'vtt_url'   => null,
                'cues'      => [
                    [
                        'start_seconds' => 0,
                        'end_seconds'   => max(10, $durationSeconds),
                        'text'          => $learningOutcome !== '' ? $learningOutcome : $title,
                    ],
                ],
            ];
        } elseif (!empty($rawCaptions['cues']) && is_array($rawCaptions['cues'])) {
            $cues = [];
            foreach ($rawCaptions['cues'] as $cue) {
                if (!is_array($cue)) {
                    continue;
                }
                $text = trim(sanitize_text_field((string) ($cue['text'] ?? '')));
                if ($text === '') {
                    continue;
                }
                $cues[] = [
                    'start_seconds' => max(0, (int) ($cue['start_seconds'] ?? 0)),
                    'end_seconds'   => max(1, (int) ($cue['end_seconds'] ?? 10)),
                    'text'          => $text,
                ];
            }
            if (!empty($cues)) {
                $captions = [
                    'available' => true,
                    'language'  => sanitize_text_field((string) ($rawCaptions['language'] ?? 'en')),
                    'label'     => sanitize_text_field((string) ($rawCaptions['label'] ?? 'English')),
                    'vtt_url'   => !empty($rawCaptions['vtt_url']) ? esc_url_raw((string) $rawCaptions['vtt_url']) : null,
                    'cues'      => $cues,
                ];
            }
        } elseif (!empty($rawCaptions['vtt_url'])) {
            $captions = [
                'available' => true,
                'language'  => sanitize_text_field((string) ($rawCaptions['language'] ?? 'en')),
                'label'     => sanitize_text_field((string) ($rawCaptions['label'] ?? 'English')),
                'vtt_url'   => esc_url_raw((string) $rawCaptions['vtt_url']),
                'cues'      => [],
            ];
        } elseif (isset($rawCaptions[0]) && is_array($rawCaptions[0])) {
            // Array of cues directly passed under 'captions'
            $cues = [];
            foreach ($rawCaptions as $cue) {
                if (!is_array($cue)) {
                    continue;
                }
                $text = trim(sanitize_text_field((string) ($cue['text'] ?? '')));
                if ($text === '') {
                    continue;
                }
                $cues[] = [
                    'start_seconds' => max(0, (int) ($cue['start_seconds'] ?? 0)),
                    'end_seconds'   => max(1, (int) ($cue['end_seconds'] ?? 10)),
                    'text'          => $text,
                ];
            }
            if (!empty($cues)) {
                $captions = [
                    'available' => true,
                    'language'  => 'en',
                    'label'     => 'English',
                    'vtt_url'   => null,
                    'cues'      => $cues,
                ];
            }
        }

        // Normalize optional supplemental materials / notes
        $materials = [];
        $rawMaterials = is_array($payload['materials'] ?? null)
            ? $payload['materials']
            : (is_array($payload['supplements'] ?? null) ? $payload['supplements'] : []);
        foreach ($rawMaterials as $idx => $mat) {
            if (!is_array($mat)) {
                continue;
            }
            $mTitle = trim(sanitize_text_field((string) ($mat['title'] ?? '')));
            if ($mTitle === '') {
                continue;
            }
            $urlCandidate = $mat['url'] ?? ($mat['url_or_ref'] ?? null);
            $materials[] = [
                'material_id' => sanitize_key((string) ($mat['material_id'] ?? ('mat_' . ($idx + 1)))),
                'title'       => $mTitle,
                'kind'        => sanitize_key((string) ($mat['kind'] ?? ($mat['type'] ?? 'note'))),
                'type'        => sanitize_key((string) ($mat['type'] ?? ($mat['kind'] ?? 'note'))),
                'summary'     => trim(sanitize_textarea_field((string) ($mat['summary'] ?? ''))),
                'url'         => !empty($urlCandidate) ? esc_url_raw((string) $urlCandidate) : null,
                'url_or_ref'  => !empty($urlCandidate) ? sanitize_text_field((string) $urlCandidate) : null,
            ];
        }

        // Normalize explicit deterministic recommendation rules
        $recommendationRules = [];
        $rawRules = is_array($payload['recommendation_rules'] ?? null) ? $payload['recommendation_rules'] : [];
        foreach ($rawRules as $rule) {
            if (!is_array($rule) || empty($rule['type'])) {
                continue;
            }
            $ruleType = sanitize_key((string) $rule['type']);
            if (!in_array($ruleType, [
                'weekly_review_blocker',
                'focus_block_interruptions',
                'planner_task_outcome',
                'planner_overload',
                'mock_autopsy_gap',
            ], true)) {
                continue;
            }
            $recommendationRules[] = [
                'type'             => $ruleType,
                'blockers'         => isset($rule['blockers']) && is_array($rule['blockers'])
                    ? array_values(array_map('sanitize_key', $rule['blockers']))
                    : [],
                'outcomes'         => isset($rule['outcomes']) && is_array($rule['outcomes'])
                    ? array_values(array_map('sanitize_key', $rule['outcomes']))
                    : [],
                'categories'       => isset($rule['categories']) && is_array($rule['categories'])
                    ? array_values(array_map('sanitize_key', $rule['categories']))
                    : [],
                'min_distractions' => isset($rule['min_distractions']) ? max(1, (int) $rule['min_distractions']) : 1,
                'custom_reason'    => !empty($rule['custom_reason']) ? sanitize_text_field((string) $rule['custom_reason']) : null,
            ];
        }

        // Resolve or create the parent REFOCUS course
        $courseId = isset($payload['course_id']) ? (int) $payload['course_id'] : 0;
        if ($courseId > 0) {
            $courseObj = $this->courseRepo->getCourseById($courseId);
            if (!$courseObj || strtolower((string) ($courseObj->product_code ?? '')) !== 'refocus') {
                throw new InvalidArgumentException("Course #{$courseId} is not a valid REFOCUS course.");
            }
            if (!array_key_exists('is_test_fixture', $payload)) {
                $isTestFixture = !empty($courseObj->is_test_fixture) ? 1 : 0;
            }
            $courseUpdate = [];
            if (isset($payload['course_status']) && in_array($payload['course_status'], ['draft', 'published', 'archived'], true)) {
                $courseUpdate['status'] = (string) $payload['course_status'];
            }
            if (array_key_exists('is_test_fixture', $payload)) {
                $courseUpdate['is_test_fixture'] = $isTestFixture;
            }
            if (!empty($courseUpdate)) {
                $this->courseRepo->updateCourse($courseId, $courseUpdate);
            }
        } else {
            $courseTitle = trim(sanitize_text_field((string) ($payload['course_title'] ?? 'REFOCUS Strategy Sessions')));
            $courseId = $this->courseRepo->createCourse([
                'title'           => $courseTitle,
                'description'     => 'REFOCUS teaching layer for study methods, planning, execution, and adjustment.',
                'product_code'    => 'refocus',
                'status'          => $courseStatus,
                'is_test_fixture' => $isTestFixture,
                'created_by'      => $actorId,
            ]);
        }

        // Create or update lesson
        $lessonId = isset($payload['lesson_id']) ? (int) $payload['lesson_id'] : (isset($payload['session_id']) ? (int) $payload['session_id'] : 0);
        if ($lessonId > 0) {
            $existingLesson = $this->courseRepo->getLessonById($lessonId);
            if (!$existingLesson) {
                throw new InvalidArgumentException("Strategy Session lesson #{$lessonId} does not exist.");
            }
            $this->courseRepo->updateLesson($lessonId, [
                'course_id'        => $courseId,
                'title'            => $title,
                'description'      => $description,
                'media_provider'   => $mediaProvider,
                'media_reference'  => $mediaReference,
                'duration_seconds' => $durationSeconds,
                'sort_order'       => $sortOrder,
                'status'           => $status,
            ]);
        } else {
            $lessonSlugBase = substr(sanitize_title($title), 0, 72) ?: 'strategy-session';
            $lessonSlug = rtrim($lessonSlugBase, '-') . '-' . substr(md5($title . '_' . microtime(true)), 0, 8);
            $lessonId = $this->courseRepo->createLesson([
                'course_id'        => $courseId,
                'slug'             => $lessonSlug,
                'title'            => $title,
                'description'      => $description,
                'media_provider'   => $mediaProvider,
                'media_reference'  => $mediaReference,
                'duration_seconds' => $durationSeconds,
                'sort_order'       => $sortOrder,
                'status'           => $status,
            ]);
        }

        $now = current_time('mysql');
        $specRow = [
            'lesson_id'                 => $lessonId,
            'course_id'                 => $courseId,
            'session_version'           => $sessionVersion,
            'category'                  => $category,
            'learning_outcome'          => $learningOutcome !== '' ? $learningOutcome : null,
            'is_introductory'           => $isIntroductory,
            'chapters_json'             => wp_json_encode($chapters),
            'captions_json'             => !empty($captions) ? wp_json_encode($captions) : null,
            'materials_json'            => wp_json_encode($materials),
            'exercise_spec_json'        => wp_json_encode($exerciseSpec),
            'recommendation_rules_json' => wp_json_encode($recommendationRules),
            'is_test_fixture'           => $isTestFixture,
            'updated_at'                => $now,
        ];

        $existingSpecId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$this->specsTable()} WHERE lesson_id = %d LIMIT 1",
            $lessonId
        ));

        if ($existingSpecId > 0) {
            $this->wpdb->update($this->specsTable(), $specRow, ['id' => $existingSpecId]);
        } else {
            $specRow['created_at'] = $now;
            $this->wpdb->insert($this->specsTable(), $specRow);
        }

        $lessonRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT l.*, c.product_code, c.status AS course_status, c.is_test_fixture AS course_is_fixture
             FROM {$this->lessonsTable()} l
             INNER JOIN {$this->coursesTable()} c ON c.id = l.course_id
             WHERE l.id = %d LIMIT 1",
            $lessonId
        ), ARRAY_A);

        $specDbRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->specsTable()} WHERE lesson_id = %d LIMIT 1",
            $lessonId
        ), ARRAY_A);

        return $this->hydrateSessionSummary($lessonRow ?: [], $specDbRow ?: [], null, null);
    }

    /**
     * Load all accessible published REFOCUS Strategy Sessions for the target student.
     * Enforces:
     * - `course.product_code = 'refocus'`
     * - `course.status = 'published'` AND `lesson.status = 'published'`
     * - Active `refocus` entitlement on `$studentId`
     * - Fixture isolation: non-fixture students never see `is_test_fixture = 1` courses or specs.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadAccessiblePublishedSessions(int $studentId): array
    {
        if ($studentId <= 0 || !$this->entitlementRepo->hasAccess($studentId, 'refocus')) {
            return [];
        }

        if (!empty(get_user_meta($studentId, 'cnm_ss_test_empty_catalogue', true))) {
            return [];
        }

        if (!$this->tableExists($this->coursesTable()) || !$this->tableExists($this->lessonsTable()) || !$this->tableExists($this->specsTable())) {
            throw new RuntimeException('Course catalogue tables are unavailable.', 503);
        }

        $includeFixtures = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $fixtureCourseSql = $includeFixtures
            ? ''
            : ' AND COALESCE(c.is_test_fixture, 0) = 0 AND COALESCE(s.is_test_fixture, 0) = 0';

        $testOnlyCourseId = (int) get_user_meta($studentId, 'cnm_ss_test_only_course_id', true);
        if ($testOnlyCourseId > 0) {
            $fixtureCourseSql .= sprintf(' AND c.id = %d', $testOnlyCourseId);
        }

        // INNER JOIN cnm_strategy_session_specs so unrelated subject courses/lessons in wp_cnm_courses are never substituted as Strategy Sessions
        $lessons = $this->wpdb->get_results(
            "SELECT l.*, c.title AS course_title, c.product_code, c.status AS course_status, c.is_test_fixture AS course_is_fixture
             FROM {$this->lessonsTable()} l
             INNER JOIN {$this->coursesTable()} c ON c.id = l.course_id
             INNER JOIN {$this->specsTable()} s ON s.lesson_id = l.id
             WHERE LOWER(c.product_code) = 'refocus'
               AND c.status = 'published'
               AND l.status = 'published'
               {$fixtureCourseSql}
             ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC",
            ARRAY_A
        );

        if ($this->wpdb->last_error !== '') {
            throw new RuntimeException('Database error while loading Strategy Sessions: ' . $this->wpdb->last_error, 503);
        }

        if (empty($lessons)) {
            return [];
        }

        $lessonIds = array_map(static fn(array $r): int => (int) $r['id'], $lessons);
        $placeholders = implode(',', array_fill(0, count($lessonIds), '%d'));

        // Load specs
        $specsByLesson = [];
        if ($this->tableExists($this->specsTable())) {
            $specRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$this->specsTable()} WHERE lesson_id IN ({$placeholders})",
                ...$lessonIds
            ), ARRAY_A) ?: [];
            foreach ($specRows as $sr) {
                if (!$includeFixtures && !empty($sr['is_test_fixture'])) {
                    continue;
                }
                $specsByLesson[(int) $sr['lesson_id']] = $sr;
            }
        }

        // Load student progress rows
        $progressByLesson = [];
        if ($this->tableExists($this->progressTable())) {
            $progRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$this->progressTable()} WHERE student_id = %d AND lesson_id IN ({$placeholders})",
                $studentId,
                ...$lessonIds
            ), ARRAY_A) ?: [];
            foreach ($progRows as $pr) {
                $progressByLesson[(int) $pr['lesson_id']] = $pr;
            }
        }

        // Load student applications
        $appsByLesson = [];
        if ($this->tableExists($this->applicationsTable())) {
            $appRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$this->applicationsTable()}
                 WHERE student_id = %d AND (session_id IN ({$placeholders}) OR lesson_id IN ({$placeholders}))
                 ORDER BY id DESC",
                $studentId,
                ...array_merge($lessonIds, $lessonIds)
            ), ARRAY_A) ?: [];
            foreach ($appRows as $ar) {
                $lid = (int) (!empty($ar['session_id']) ? $ar['session_id'] : ($ar['lesson_id'] ?? 0));
                if ($lid > 0 && !isset($appsByLesson[$lid])) {
                    $appsByLesson[$lid] = $ar;
                }
            }
        }

        $sessions = [];
        foreach ($lessons as $lesson) {
            $lid = (int) $lesson['id'];
            $spec = $specsByLesson[$lid] ?? null;
            if ($spec === null) {
                continue;
            }
            if (!$includeFixtures && !empty($spec['is_test_fixture'])) {
                continue;
            }
            $sessions[] = $this->hydrateSessionSummary(
                $lesson,
                $spec,
                $progressByLesson[$lid] ?? null,
                $appsByLesson[$lid] ?? null
            );
        }

        return $sessions;
    }

    /**
     * Hydrate a normalized Strategy Session summary object.
     *
     * @param array<string, mixed>      $lesson
     * @param array<string, mixed>|null $spec
     * @param array<string, mixed>|null $progress
     * @param array<string, mixed>|null $application
     * @return array<string, mixed>
     */
    protected function hydrateSessionSummary(
        array $lesson,
        ?array $spec,
        ?array $progress,
        ?array $application
    ): array {
        $lessonId = (int) ($lesson['id'] ?? 0);
        $courseId = (int) ($lesson['course_id'] ?? 0);
        $durationSeconds = isset($lesson['duration_seconds']) ? max(0, (int) $lesson['duration_seconds']) : 0;
        $durationLabel = self::formatDurationLabel($durationSeconds);

        $sessionVersion = $spec !== null && isset($spec['session_version'])
            ? max(1, (int) $spec['session_version'])
            : 1;
        $category = $spec !== null && !empty($spec['category'])
            ? (string) $spec['category']
            : 'General Strategy';
        $learningOutcome = $spec !== null && !empty($spec['learning_outcome'])
            ? (string) $spec['learning_outcome']
            : (!empty($lesson['description']) ? wp_strip_all_tags((string) $lesson['description']) : '');
        $isIntroductory = $spec !== null && !empty($spec['is_introductory']);

        $chapters = [];
        if ($spec !== null && !empty($spec['chapters_json'])) {
            $decodedCh = json_decode((string) $spec['chapters_json'], true);
            if (is_array($decodedCh)) {
                $chapters = $decodedCh;
            }
        }

        $captions = ['available' => false, 'cues' => []];
        if ($spec !== null && !empty($spec['captions_json'])) {
            $decodedCap = json_decode((string) $spec['captions_json'], true);
            if (is_array($decodedCap) && !empty($decodedCap['available'])) {
                $captions = $decodedCap;
            }
        }

        $materials = [];
        if ($spec !== null && !empty($spec['materials_json'])) {
            $decodedMat = json_decode((string) $spec['materials_json'], true);
            if (is_array($decodedMat)) {
                $materials = $decodedMat;
            }
        }

        // Exercise spec: NEVER infer supported_tool from title
        $exerciseSpec = [
            'exercise_id'               => 'ex_' . $sessionVersion,
            'version'                   => $sessionVersion,
            'title'                     => 'Apply this method',
            'prompt'                    => 'Write the concrete step you will try in your study.',
            'short_summary'             => 'Apply this method in your study.',
            'supported_tool'            => 'none',
            'supported_tool_label'      => self::SUPPORTED_TOOLS['none'],
            'application_mode'          => 'standalone_method',
            'supports_task_selector'    => false,
            'supports_new_task'         => false,
            'default_proposed_duration' => null,
            'action_placeholder'        => 'Write the concrete step you will take...',
        ];
        if ($spec !== null && !empty($spec['exercise_spec_json'])) {
            $decodedEx = json_decode((string) $spec['exercise_spec_json'], true);
            if (is_array($decodedEx)) {
                $exerciseSpec = array_merge($exerciseSpec, $decodedEx);
            }
        }

        $recommendationRules = [];
        if ($spec !== null && !empty($spec['recommendation_rules_json'])) {
            $decodedRules = json_decode((string) $spec['recommendation_rules_json'], true);
            if (is_array($decodedRules)) {
                $recommendationRules = $decodedRules;
            }
        }

        // Playback state: strictly separate resume_position_seconds from watched_seconds (coverage)
        $resumePositionSeconds = $progress !== null ? max(0, (int) ($progress['last_position_seconds'] ?? 0)) : 0;
        $watchedSeconds = $progress !== null ? round(max(0.0, (float) ($progress['watched_seconds'] ?? 0.0)), 2) : 0.0;
        $watchedIntervals = $progress !== null ? $this->progressRepo->decodeIntervals($progress['watched_intervals'] ?? null) : [];
        $lastPlayedAt = $progress !== null && !empty($progress['last_played_at']) ? (string) $progress['last_played_at'] : null;
        $hasResume = ($resumePositionSeconds > 0);

        $metaParts = [];
        if ($durationLabel !== null) {
            $metaParts[] = $durationLabel;
        }
        if ($category !== '') {
            $metaParts[] = $category;
        }

        $exerciseVersion = (int) ($exerciseSpec['version'] ?? $sessionVersion);

        return [
            'session_id'                => $lessonId,
            'lesson_id'                 => $lessonId,
            'course_id'                 => $courseId,
            'slug'                      => (string) ($lesson['slug'] ?? ('session-' . $lessonId)),
            'title'                     => (string) ($lesson['title'] ?? ''),
            'description'               => !empty($lesson['description']) ? wp_strip_all_tags((string) $lesson['description']) : '',
            'category'                  => $category,
            'learning_outcome'          => $learningOutcome,
            'session_version'           => $sessionVersion,
            'content_version'           => $sessionVersion,
            'exercise_version'          => $exerciseVersion,
            'version_label'             => 'v' . $sessionVersion,
            'is_introductory'           => $isIntroductory,
            'duration_seconds'          => $durationSeconds,
            'duration_label'            => $durationLabel,
            'duration_formatted'        => $durationSeconds > 0 ? self::formatTimestampMmSs($durationSeconds) : null,
            'meta_line'                 => implode(' · ', $metaParts),
            'media_provider'            => (string) ($lesson['media_provider'] ?? 'local_fixture'),
            'has_chapters'              => !empty($chapters),
            'chapters'                  => $chapters,
            'has_captions'              => !empty($captions['available']),
            'captions_available'        => !empty($captions['available']),
            'captions'                  => $captions,
            'has_materials'             => !empty($materials),
            'materials'                 => $materials,
            'supplements'               => $materials,
            'exercise_spec'             => $exerciseSpec,
            'recommendation_rules'      => $recommendationRules,
            'playback'                  => [
                'has_started'             => ($progress !== null),
                'has_resume'              => $hasResume,
                'resume_position_seconds' => $resumePositionSeconds,
                'resume_formatted'        => self::formatTimestampMmSs($resumePositionSeconds),
                'resume_label'            => $hasResume ? ('Resume at ' . self::formatTimestampMmSs($resumePositionSeconds)) : null,
                'covered_seconds'         => $watchedSeconds,
                'watched_intervals'       => $watchedIntervals,
                'last_played_at'          => $lastPlayedAt,
            ],
            'has_saved_application'     => ($application !== null && ($application['exercise_status'] ?? '') === 'saved'),
            'latest_application_uid'    => $application !== null ? (string) ($application['application_uid'] ?? '') : null,
            'latest_application_status' => $application !== null ? (string) ($application['application_status'] ?? '') : null,
            'url'                       => add_query_arg('session_id', $lessonId, site_url('/dashboard/refocus/strategy-sessions')),
        ];
    }

    /* =========================================================================
     * 2. STRATEGY SESSIONS HOME & WORKSPACE READ MODEL (Sections 4, 5, 7)
     * ========================================================================= */

    /**
     * Pure read-only workspace endpoint: zero database mutations on GET.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getWorkspace(int $studentId, array $params = [], array $options = []): array
    {
        $this->triggerFailureCheckpointIfArmed($studentId, 'read_workspace', $params);

        $isParentViewer = !empty($options['is_parent_viewer']);
        $sessions = $this->loadAccessiblePublishedSessions($studentId);

        $searchQuery = trim(sanitize_text_field((string) ($params['q'] ?? ($params['search'] ?? ''))));
        $selectedCategory = trim(sanitize_text_field((string) ($params['category'] ?? 'All')));
        if ($selectedCategory === '') {
            $selectedCategory = 'All';
        }
        $activeTab = strtolower(trim((string) ($params['tab'] ?? 'sessions')));
        if (!in_array($activeTab, ['sessions', 'methods'], true)) {
            $activeTab = 'sessions';
        }
        $activeSubtab = strtolower(trim((string) ($params['subtab'] ?? 'active')));
        if (!in_array($activeSubtab, ['active', 'history'], true)) {
            $activeSubtab = 'active';
        }

        // Load student's strategy applications
        $allApplications = $this->loadStudentApplications($studentId, $sessions, $isParentViewer);
        $activeApps = [];
        $historyApps = [];
        foreach ($allApplications as $app) {
            // Only saved applications or active drafts appear; stopped and follow_up_recorded go to History
            if (in_array($app['application_status'], ['follow_up_recorded', 'stopped'], true)) {
                $historyApps[] = $app;
            } elseif ($app['exercise_status'] === 'saved') {
                $activeApps[] = $app;
            }
        }

        // Determine if student has any prior playback on accessible sessions
        $hasAnyPlayback = false;
        $continueLearning = null;
        $latestPlayedTs = 0;

        foreach ($sessions as $sess) {
            if (!empty($sess['playback']['has_started'])) {
                $hasAnyPlayback = true;
            }
            if (!empty($sess['playback']['has_resume']) && (int) $sess['playback']['resume_position_seconds'] > 0) {
                $playedTs = !empty($sess['playback']['last_played_at'])
                    ? (int) strtotime((string) $sess['playback']['last_played_at'])
                    : 1;
                if ($continueLearning === null || $playedTs >= $latestPlayedTs) {
                    $latestPlayedTs = $playedTs;
                    $continueLearning = [
                        'session_id'              => $sess['session_id'],
                        'title'                   => $sess['title'],
                        'category'                => $sess['category'],
                        'duration_seconds'        => $sess['duration_seconds'],
                        'duration_label'          => $sess['duration_label'],
                        'meta_line'               => $sess['meta_line'],
                        'learning_outcome'        => $sess['learning_outcome'],
                        'resume_position_seconds' => (int) $sess['playback']['resume_position_seconds'],
                        'resume_formatted'        => (string) $sess['playback']['resume_formatted'],
                        'resume_label'            => 'Resume at ' . (string) $sess['playback']['resume_formatted'],
                        'action_label'            => 'Continue session',
                        'url'                     => $sess['url'],
                    ];
                }
            }
        }

        $isFirstVisit = !$hasAnyPlayback && empty($allApplications);

        // Introductory starting-point session (Section 4 First visit)
        $introSession = null;
        foreach ($sessions as $sess) {
            if (!empty($sess['is_introductory'])) {
                $introSession = [
                    'session_id'       => $sess['session_id'],
                    'title'            => $sess['title'],
                    'category'         => $sess['category'],
                    'duration_label'   => $sess['duration_label'],
                    'meta_line'        => $sess['meta_line'],
                    'learning_outcome' => $sess['learning_outcome'],
                    'action_label'     => 'Start session',
                    'url'              => $sess['url'],
                ];
                break;
            }
        }
        if ($introSession === null && !empty($sessions)) {
            $firstSess = $sessions[0];
            $introSession = [
                'session_id'       => $firstSess['session_id'],
                'title'            => $firstSess['title'],
                'category'         => $firstSess['category'],
                'duration_label'   => $firstSess['duration_label'],
                'meta_line'        => $firstSess['meta_line'],
                'learning_outcome' => $firstSess['learning_outcome'],
                'action_label'     => 'Start session',
                'url'              => $firstSess['url'],
            ];
        }

        // Relevant to your week: deterministic evidence-backed recommendations (omitted on first visit or when no evidence)
        $relevantToWeek = (!$isFirstVisit && !$isParentViewer && !empty($sessions))
            ? $this->buildRelevantToWeekRecommendations($studentId, $sessions)
            : [];

        // Categories derived from actual available published content
        $categorySet = ['All' => true];
        foreach ($sessions as $sess) {
            $cat = trim((string) ($sess['category'] ?? ''));
            if ($cat !== '') {
                $categorySet[$cat] = true;
            }
        }
        $categories = array_keys($categorySet);

        // Filter browse sessions by search query and category
        $filteredSessions = [];
        foreach ($sessions as $sess) {
            if ($selectedCategory !== 'All' && strcasecmp((string) $sess['category'], $selectedCategory) !== 0) {
                continue;
            }
            if ($searchQuery !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) $sess['title'],
                    (string) $sess['description'],
                    (string) $sess['category'],
                    (string) $sess['learning_outcome'],
                    (string) ($sess['exercise_spec']['title'] ?? ''),
                    (string) ($sess['exercise_spec']['prompt'] ?? ''),
                ]));
                if (!str_contains($haystack, strtolower($searchQuery))) {
                    continue;
                }
            }
            $filteredSessions[] = $sess;
        }

        // Optional requested session workspace
        $requestedSessionId = isset($params['session_id']) ? (int) $params['session_id'] : 0;
        $sessionWorkspace = null;
        $sessionError = null;
        if ($requestedSessionId > 0) {
            try {
                $sessionWorkspace = $this->buildSessionWorkspace(
                    $studentId,
                    $requestedSessionId,
                    $sessions,
                    $isParentViewer,
                    isset($params['application_uid']) ? sanitize_text_field((string) $params['application_uid']) : null
                );
            } catch (StrategySessionsConflictException $se) {
                $sessionError = [
                    'error_code'  => $se->getErrorCode(),
                    'message'     => $se->getMessage(),
                    'http_status' => $se->getHttpStatus(),
                ];
            }
        }

        // Optional requested follow-up application
        $requestedFollowUpUid = isset($params['followup_uid'])
            ? sanitize_text_field((string) $params['followup_uid'])
            : (!empty($params['followup']) && !empty($params['application_uid'])
                ? sanitize_text_field((string) $params['application_uid'])
                : null);

        return [
            'student_id'             => $studentId,
            'is_parent_view'         => $isParentViewer,
            'can_edit'               => !$isParentViewer,
            'active_tab'             => $activeTab,
            'active_subtab'          => $activeSubtab,
            'requested_session_id'   => $requestedSessionId > 0 ? $requestedSessionId : null,
            'requested_followup_uid' => $requestedFollowUpUid,
            'home_view'              => [
                'has_published_sessions' => !empty($sessions),
                'total_sessions_count'   => count($sessions),
                'is_first_visit'         => $isFirstVisit,
                'starting_point'         => [
                    'heading'              => 'Start with your starting point',
                    'copy'                 => !empty($sessions)
                        ? 'Begin with one practical study method, or browse all sessions below whenever you need.'
                        : 'Strategy sessions will appear here once published for your REFOCUS program.',
                    'introductory_session' => $introSession,
                    'has_start_action'     => ($introSession !== null),
                ],
                'continue_learning'      => $continueLearning,
                'relevant_to_week'       => $relevantToWeek,
                'categories'             => $categories,
                'selected_category'      => $selectedCategory,
                'search_query'           => $searchQuery,
                'browse_sessions'        => $filteredSessions,
                'no_search_results'      => (!empty($sessions) && empty($filteredSessions)),
                'empty_catalogue_state'  => empty($sessions) ? [
                    'heading' => 'No strategy sessions are published yet',
                    'copy'    => 'Your REFOCUS strategy lessons are being prepared. Your planner, focus blocks, and saved study records remain available.',
                ] : null,
            ],
            'methods_view'           => [
                'subtitle'             => 'Keep track of what you try and what helps.',
                'active_count'         => count($activeApps),
                'history_count'        => count($historyApps),
                'active_applications'  => $activeApps,
                'history_applications' => $historyApps,
                'is_empty'             => (empty($activeApps) && empty($historyApps)),
                'empty_state'          => [
                    'label'        => 'First visit: No methods chosen yet',
                    'action_label' => 'Browse sessions',
                ],
                'honesty_footer'       => self::HONESTY_FOOTER_TEXT,
                'privacy_notice'       => $isParentViewer
                    ? 'Parent summary view: private exercise drafts, student reflections, and follow-up notes are hidden.'
                    : 'Private unless you choose to share.',
            ],
            'session_workspace'      => $sessionWorkspace,
            'session_error'          => $sessionError,
        ];
    }

    /**
     * Read-only endpoint for an individual Strategy Session workspace.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getSessionWorkspaceData(int $studentId, array $params, array $options = []): array
    {
        $this->triggerFailureCheckpointIfArmed($studentId, 'read_workspace', $params);

        $sessionId = (int) ($params['session_id'] ?? ($params['lesson_id'] ?? ($params['id'] ?? 0)));
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('Valid session_id is required.');
        }

        $isParentViewer = !empty($options['is_parent_viewer']);
        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $appUid = !empty($params['application_uid']) ? sanitize_text_field((string) $params['application_uid']) : null;

        return $this->buildSessionWorkspace($studentId, $sessionId, $sessions, $isParentViewer, $appUid);
    }

    /**
     * Build the full individual Session Workspace payload (Section 5 & Section 6).
     *
     * @param array<int, array<string, mixed>> $accessibleSessions
     * @return array<string, mixed>
     */
    protected function buildSessionWorkspace(
        int $studentId,
        int $sessionId,
        array $accessibleSessions,
        bool $isParentViewer,
        ?string $requestedApplicationUid = null
    ): array {
        $matchedSession = null;
        foreach ($accessibleSessions as $sess) {
            if ((int) $sess['session_id'] === $sessionId) {
                $matchedSession = $sess;
                break;
            }
        }

        if ($matchedSession === null) {
            // Check whether lesson exists in draft or unentitled
            $rawLesson = $this->courseRepo->getLessonById($sessionId);
            if (!$rawLesson || ($rawLesson->status ?? '') !== 'published') {
                throw new StrategySessionsConflictException(
                    'This strategy session is not published or could not be found.',
                    'session_unavailable',
                    404
                );
            }
            throw new StrategySessionsConflictException(
                'You do not have access to this strategy session.',
                'session_access_denied',
                403
            );
        }

        // Check media availability & generate playback session token for interactive student viewer
        $rawLessonObj = $this->courseRepo->getLessonById($sessionId);
        $mediaRef = $rawLessonObj && !empty($rawLessonObj->media_reference) ? trim((string) $rawLessonObj->media_reference) : '';
        $mediaAvailable = false;
        $playbackSession = null;

        if ($mediaRef !== '') {
            $fixturePath = null;
            if (method_exists($this->mediaProvider, 'resolveFixturePath')) {
                $fixturePath = $this->mediaProvider->resolveFixturePath($mediaRef);
            }
            if (!$fixturePath || !file_exists($fixturePath)) {
                $outsideRoot = defined('ABSPATH')
                    ? dirname(untrailingslashit(ABSPATH)) . '/protected_fixtures'
                    : dirname(__DIR__, 5) . '/protected_fixtures';
                $refName = basename($mediaRef);
                if (file_exists($outsideRoot . '/' . $refName)) {
                    $fixturePath = $outsideRoot . '/' . $refName;
                }
            }
            if ($fixturePath && file_exists($fixturePath)) {
                $mediaAvailable = true;
                if (!$isParentViewer) {
                    try {
                        $tokenData = $this->mediaProvider->generatePlaybackSession($studentId, $sessionId, $mediaRef);
                        $playbackSession = [
                            'session_token' => $tokenData['token'],
                            'expires_at'    => $tokenData['expires_at'],
                            'stream_url'    => $tokenData['stream_url'],
                            'provider'      => $tokenData['provider'],
                        ];
                    } catch (Throwable $e) {
                        $mediaAvailable = false;
                    }
                }
            }
        }

        // Load student-owned bookmarks & doubts for this lesson (excluded for parent viewer)
        $bookmarks = [];
        $doubts = [];
        if (!$isParentViewer) {
            $rawBookmarks = $this->bookmarkRepo->getBookmarksForLesson($studentId, $sessionId);
            foreach ($rawBookmarks as $bm) {
                $ts = max(0, (int) ($bm['timestamp_seconds'] ?? 0));
                $bookmarks[] = [
                    'id'                => (int) $bm['id'],
                    'timestamp_seconds' => $ts,
                    'formatted_time'    => self::formatTimestampMmSs($ts),
                    'title'             => (string) ($bm['title'] ?? ''),
                    'note'              => $bm['note'] ?? null,
                    'created_at'        => (string) ($bm['created_at'] ?? ''),
                ];
            }

            if (method_exists($this->doubtRepo, 'getDoubtsForLesson')) {
                $rawDoubts = $this->doubtRepo->getDoubtsForLesson($sessionId, $studentId);
                foreach ($rawDoubts as $dt) {
                    $ts = isset($dt['video_timestamp_seconds']) && $dt['video_timestamp_seconds'] !== null
                        ? max(0, (int) $dt['video_timestamp_seconds'])
                        : null;
                    $doubts[] = [
                        'id'                      => (int) ($dt['id'] ?? 0),
                        'doubt_uid'               => (string) ($dt['doubt_uid'] ?? ''),
                        'title'                   => (string) ($dt['title'] ?? ''),
                        'content'                 => (string) ($dt['content'] ?? ''),
                        'video_timestamp_seconds' => $ts,
                        'formatted_time'          => $ts !== null ? self::formatTimestampMmSs($ts) : null,
                        'status'                  => (string) ($dt['status'] ?? 'open'),
                        'created_at'              => (string) ($dt['created_at'] ?? ''),
                    ];
                }
            }
        }

        // Load canonical planner tasks & capacity for task selector & handoff preview
        [$rawPlannerData, $plannerRevision] = $this->planService->getRawPlannerState($studentId);
        $availableTasks = $this->extractSelectablePlannerTasks($studentId, $rawPlannerData, $isParentViewer);
        $capacitySummary = $this->computePlannerCapacitySummary($studentId, $rawPlannerData);

        // Load current or requested application for this session
        $currentApplication = $this->loadCurrentApplicationForSession(
            $studentId,
            $sessionId,
            $matchedSession,
            $rawPlannerData,
            $isParentViewer,
            $requestedApplicationUid
        );

        // Build Before -> Proposed preview if a task or proposed action is present
        $taskComparison = null;
        if (!$isParentViewer && $currentApplication !== null) {
            $taskComparison = $this->buildTaskComparisonPreview(
                $studentId,
                $rawPlannerData,
                $plannerRevision,
                $currentApplication['linked_task_id'] ?? null,
                $currentApplication['proposed_task_change'] ?? [],
                $currentApplication['chosen_action_text'] ?? '',
                $currentApplication['linked_task_baseline'] ?? null
            );
        }

        return [
            'session'             => $matchedSession,
            'media_available'     => $mediaAvailable,
            'media_unavailable_notice' => !$mediaAvailable
                ? 'Video stream is currently unavailable for this session. You can still read the lesson outline, review notes, and complete the practical exercise below.'
                : null,
            'playback_session'    => $playbackSession,
            'bookmarks'           => $bookmarks,
            'doubts'              => $doubts,
            'application'         => $currentApplication,
            'available_tasks'     => $availableTasks,
            'planner_revision'    => $plannerRevision,
            'capacity_summary'    => $capacitySummary,
            'task_comparison'     => $taskComparison,
            'watching_honesty_note' => 'Watching does not mark the method as tried.',
            'plan_confirm_note'   => 'Your plan changes only after you confirm.',
            'privacy_notice'      => 'Private unless you choose to share.',
        ];
    }

    /**
     * Build deterministic "Relevant to your week" recommendations (Section 4B).
     *
     * Rules:
     * - Up to 3 accessible published sessions.
     * - Only recommends sessions whose explicit `recommendation_rules` match actual student evidence.
     * - Distinguishes student-reported inputs from recorded tool outcomes.
     * - Missing timer data never implies no study.
     * - Never recommends the first available lesson as a fallback.
     *
     * @param array<int, array<string, mixed>> $sessions
     * @return array<int, array<string, mixed>>
     */
    protected function buildRelevantToWeekRecommendations(int $studentId, array $sessions): array
    {
        if (empty($sessions)) {
            return [];
        }

        // Gather actual student evidence read-only
        // 1. Latest Weekly Review blockers (student-reported)
        $latestReviewBlockers = [];
        $weeklyReviewsTable = $this->wpdb->prefix . 'cnm_weekly_reviews';
        if ($this->tableExists($weeklyReviewsTable)) {
            $latestReview = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT week_key, reflection_json, review_status FROM {$weeklyReviewsTable}
                 WHERE student_id = %d AND review_status IN ('draft', 'completed')
                 ORDER BY week_start_date DESC, id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);
            if ($latestReview && !empty($latestReview['reflection_json'])) {
                $refl = json_decode((string) $latestReview['reflection_json'], true);
                if (is_array($refl) && !empty($refl['blockers']) && is_array($refl['blockers'])) {
                    foreach ($refl['blockers'] as $bKey) {
                        $latestReviewBlockers[] = sanitize_key((string) $bKey);
                    }
                }
            }
        }

        // 2. Focus Block interruptions (only when focus sessions actually exist; missing timer data never implies no study)
        $recentFocusDistractions = 0;
        $focusSessionsTable = $this->wpdb->prefix . 'cnm_focus_sessions';
        if ($this->tableExists($focusSessionsTable)) {
            $focusRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT distraction_count, completion_status FROM {$focusSessionsTable}
                 WHERE student_id = %d ORDER BY session_id DESC LIMIT 10",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($focusRows as $fr) {
                $recentFocusDistractions += max(0, (int) ($fr['distraction_count'] ?? 0));
            }
        }

        // 3. Planner task outcomes & capacity overload
        [$rawPlannerData] = $this->planService->getRawPlannerState($studentId);
        $reportedTaskOutcomes = [];
        if (!empty($rawPlannerData['planner']) && is_array($rawPlannerData['planner'])) {
            foreach ($rawPlannerData['planner'] as $dStr => $dayObj) {
                foreach (($dayObj['blocks'] ?? []) as $blk) {
                    if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                        continue;
                    }
                    $outState = isset($blk['outcome_state']) ? strtolower(trim((string) $blk['outcome_state'])) : '';
                    if (in_array($outState, ['blocked', 'partial', 'could_not_start'], true)) {
                        $reportedTaskOutcomes[$outState] = (string) ($blk['title'] ?? ($blk['chapter'] ?? 'a study task'));
                    }
                }
            }
        }
        $capacitySummary = $this->computePlannerCapacitySummary($studentId, $rawPlannerData);

        // 4. Mock Autopsy gap classifications
        $autopsyCategories = [];
        $autopsyItemsTable = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
        if ($this->tableExists($autopsyItemsTable)) {
            $itemRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT primary_cause
                 FROM {$autopsyItemsTable}
                 WHERE student_id = %d AND primary_cause IS NOT NULL AND primary_cause != ''
                 ORDER BY id DESC LIMIT 20",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($itemRows as $ir) {
                $catKey = sanitize_key((string) $ir['primary_cause']);
                if ($catKey !== '') {
                    $autopsyCategories[$catKey] = true;
                }
            }
        }

        $blockerLabels = [
            'workload'                   => 'unrealistic workload',
            'unrealistic_workload'       => 'unrealistic workload',
            'concept_difficulty'         => 'concept difficulty',
            'practice_gap'               => 'practice gap',
            'distractions_interruptions' => 'distractions/interruptions',
            'tiredness'                  => 'tiredness',
            'schedule_changes'           => 'schedule changes',
        ];

        $recommendations = [];
        foreach ($sessions as $sess) {
            if (count($recommendations) >= 3) {
                break;
            }
            $rules = is_array($sess['recommendation_rules'] ?? null) ? $sess['recommendation_rules'] : [];
            if (empty($rules)) {
                continue;
            }

            $matchedEvidence = null;
            foreach ($rules as $rule) {
                $rType = (string) ($rule['type'] ?? '');
                if ($rType === 'weekly_review_blocker' && !empty($latestReviewBlockers)) {
                    $targetBlockers = !empty($rule['blockers']) ? (array) $rule['blockers'] : ['workload', 'unrealistic_workload'];
                    foreach ($latestReviewBlockers as $studentBlocker) {
                        if (in_array($studentBlocker, $targetBlockers, true) || ($studentBlocker === 'workload' && in_array('unrealistic_workload', $targetBlockers, true))) {
                            $label = $blockerLabels[$studentBlocker] ?? str_replace('_', ' ', $studentBlocker);
                            $matchedEvidence = [
                                'evidence_source' => 'weekly_review',
                                'evidence_kind'   => 'student_reported',
                                'evidence_badge'  => 'Student-reported · Weekly Review',
                                'reason_text'     => !empty($rule['custom_reason'])
                                    ? (string) $rule['custom_reason']
                                    : sprintf('You selected %s in your latest Weekly Review.', $label),
                            ];
                            break 2;
                        }
                    }
                } elseif ($rType === 'focus_block_interruptions' && $recentFocusDistractions >= max(1, (int) ($rule['min_distractions'] ?? 1))) {
                    $matchedEvidence = [
                        'evidence_source' => 'focus_blocks',
                        'evidence_kind'   => 'student_reported',
                        'evidence_badge'  => 'Student-reported · Focus Blocks',
                        'reason_text'     => !empty($rule['custom_reason'])
                            ? (string) $rule['custom_reason']
                            : sprintf(
                                'You logged %d %s in your recent Focus Blocks.',
                                $recentFocusDistractions,
                                $recentFocusDistractions === 1 ? 'interruption' : 'interruptions'
                            ),
                    ];
                    break;
                } elseif ($rType === 'planner_task_outcome' && !empty($reportedTaskOutcomes)) {
                    $targetOutcomes = !empty($rule['outcomes']) ? (array) $rule['outcomes'] : ['blocked', 'partial', 'could_not_start'];
                    foreach ($targetOutcomes as $outKey) {
                        if (isset($reportedTaskOutcomes[$outKey])) {
                            $outHuman = match ($outKey) {
                                'blocked'         => 'blocked',
                                'partial'         => 'partially completed',
                                'could_not_start' => 'could not start',
                                default           => $outKey,
                            };
                            $matchedEvidence = [
                                'evidence_source' => 'daily_missions',
                                'evidence_kind'   => 'student_reported',
                                'evidence_badge'  => 'Student-reported · Daily Missions',
                                'reason_text'     => !empty($rule['custom_reason'])
                                    ? (string) $rule['custom_reason']
                                    : sprintf('You reported "%s" as %s in your study plan.', $reportedTaskOutcomes[$outKey], $outHuman),
                            ];
                            break 2;
                        }
                    }
                } elseif ($rType === 'planner_overload' && !empty($capacitySummary['is_availability_set']) && !empty($capacitySummary['is_overloaded'])) {
                    $matchedEvidence = [
                        'evidence_source' => 'weekly_planner',
                        'evidence_kind'   => 'recorded_plan',
                        'evidence_badge'  => 'Recorded · Weekly Planner',
                        'reason_text'     => !empty($rule['custom_reason'])
                            ? (string) $rule['custom_reason']
                            : sprintf(
                                'Your weekly plan allocates %sh out of %sh available.',
                                $capacitySummary['allocated_hours_formatted'],
                                $capacitySummary['available_hours_formatted']
                            ),
                    ];
                    break;
                } elseif ($rType === 'mock_autopsy_gap' && !empty($autopsyCategories)) {
                    $targetCats = !empty($rule['categories']) ? (array) $rule['categories'] : array_keys($autopsyCategories);
                    foreach ($targetCats as $catKey) {
                        if (isset($autopsyCategories[$catKey])) {
                            $matchedEvidence = [
                                'evidence_source' => 'mock_autopsy',
                                'evidence_kind'   => 'student_reported',
                                'evidence_badge'  => 'Student-reported · Mock Autopsy',
                                'reason_text'     => !empty($rule['custom_reason'])
                                    ? (string) $rule['custom_reason']
                                    : sprintf('You classified questions under %s in your Mock Autopsy.', str_replace('_', ' ', $catKey)),
                            ];
                            break 2;
                        }
                    }
                }
            }

            if ($matchedEvidence !== null) {
                $recommendations[] = [
                    'session_id'       => $sess['session_id'],
                    'title'            => $sess['title'],
                    'category'         => $sess['category'],
                    'duration_seconds' => $sess['duration_seconds'],
                    'duration_label'   => $sess['duration_label'],
                    'meta_line'        => $sess['meta_line'],
                    'learning_outcome' => $sess['learning_outcome'],
                    'evidence_source'  => $matchedEvidence['evidence_source'],
                    'evidence_kind'    => $matchedEvidence['evidence_kind'],
                    'evidence_badge'   => $matchedEvidence['evidence_badge'],
                    'reason_text'      => $matchedEvidence['reason_text'],
                    'action_label'     => !empty($sess['playback']['has_resume'])
                        ? ('Resume at ' . $sess['playback']['resume_formatted'])
                        : 'Open session',
                    'url'              => $sess['url'],
                ];
            }
        }

        return $recommendations;
    }

    /* =========================================================================
     * 3. PLAYBACK, BOOKMARKS & DOUBTS (Section 5)
     * ========================================================================= */

    /**
     * Record playback position or seek event via `LectureProgressRepository::recordHeartbeat()`.
     *
     * Strictly separates `resume_position_seconds` (`last_position_seconds`) from
     * `covered_seconds` (`watched_seconds` / `watched_intervals`).
     * Seeking ahead updates `resume_position_seconds` without manufacturing watched coverage.
     * Watching a session never completes a mission, marks a strategy as tried,
     * changes a rating, modifies a plan, or awards XP.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function recordPlayback(int $studentId, array $payload): array
    {
        $sessionId = (int) ($payload['session_id'] ?? ($payload['lesson_id'] ?? 0));
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('Valid session_id is required.');
        }

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matched = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === $sessionId) {
                $matched = $s;
                break;
            }
        }
        if ($matched === null) {
            throw new StrategySessionsConflictException(
                'This strategy session is not published or accessible.',
                'session_access_denied',
                403
            );
        }

        $positionSeconds = isset($payload['position_seconds']) ? max(0.0, (float) $payload['position_seconds']) : 0.0;
        $durationSeconds = (int) ($matched['duration_seconds'] ?? 0);
        $event = strtolower(trim((string) ($payload['event'] ?? 'playback')));
        $isSeeking = !empty($payload['is_seeking']) || $event === 'seek';

        $playSessionId = isset($payload['playback_session_id'])
            ? (string) $payload['playback_session_id']
            : (isset($payload['client_session_id'])
                ? (string) $payload['client_session_id']
                : ('ss_play_' . $studentId . '_' . $sessionId));

        $existingProg = $this->progressRepo->getProgress($studentId, $sessionId);

        // If this is the first non-seek playback heartbeat for a session (e.g. watched 0s -> 30s),
        // establish the 0s start anchor first so [0, positionSeconds] is credited without crediting seeks.
        if ($existingProg === null && !$isSeeking && $positionSeconds > 0.0 && $positionSeconds <= 60.0) {
            $nowMs = (int) round(microtime(true) * 1000);
            $startMs = $nowMs - (int) round($positionSeconds * 1000);
            try {
                $this->progressRepo->setClockForTesting(static fn(): int => $startMs);
                $this->progressRepo->recordHeartbeat(
                    $studentId,
                    $sessionId,
                    0.0,
                    $durationSeconds,
                    [
                        'event'         => 'play',
                        'is_seeking'    => false,
                        'session_id'    => $playSessionId,
                        'seq'           => 1,
                        'playback_rate' => 1.0,
                    ]
                );
                $this->progressRepo->setClockForTesting(static fn(): int => $nowMs);
                $existingProg = $this->progressRepo->getProgress($studentId, $sessionId);
            } finally {
                $this->progressRepo->setClockForTesting(null);
            }
        }

        $nextSeq = isset($payload['seq']) && is_numeric($payload['seq'])
            ? (int) $payload['seq']
            : ($existingProg !== null && isset($existingProg->coverage_seq) ? ((int) $existingProg->coverage_seq + 1) : 1);

        $telemetry = [
            'event'         => $isSeeking ? 'seek' : $event,
            'is_seeking'    => $isSeeking,
            'session_id'    => $playSessionId,
            'seq'           => $nextSeq,
            'playback_rate' => isset($payload['playback_rate']) && is_numeric($payload['playback_rate']) ? (float) $payload['playback_rate'] : 1.0,
        ];

        $progress = $this->progressRepo->recordHeartbeat(
            $studentId,
            $sessionId,
            $positionSeconds,
            $durationSeconds,
            $telemetry
        );

        $resumeSec = (int) ($progress['last_position_seconds'] ?? (int) floor($positionSeconds));
        $coveredSec = round((float) ($progress['watched_seconds'] ?? 0.0), 2);

        return [
            'session_id'              => $sessionId,
            'resume_position_seconds' => $resumeSec,
            'resume_formatted'        => self::formatTimestampMmSs($resumeSec),
            'resume_label'            => $resumeSec > 0 ? ('Resume at ' . self::formatTimestampMmSs($resumeSec)) : null,
            'covered_seconds'         => $coveredSec,
            'watched_intervals'       => $progress['watched_intervals'] ?? [],
            'credited_segment'        => $progress['coverage']['credited_segment'] ?? null,
            'rejected_reason'         => $progress['coverage']['rejected_reason'] ?? null,
        ];
    }

    /**
     * Save a timestamped moment (bookmark) for a Strategy Session (Section 5).
     * Captures the timestamp when the interaction opens and preserves it during retry.
     * Enforces `action_id` idempotency and throws HTTP 409 on changed-payload reuse.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveBookmark(int $studentId, array $payload): array
    {
        $sessionId = (int) ($payload['session_id'] ?? ($payload['lesson_id'] ?? 0));
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('Valid session_id is required.');
        }

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matched = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === $sessionId) {
                $matched = $s;
                break;
            }
        }
        if ($matched === null) {
            throw new StrategySessionsConflictException(
                'This strategy session is not published or accessible.',
                'session_access_denied',
                403
            );
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent bookmark saving.');
        }

        $capturedTs = isset($payload['captured_timestamp_seconds'])
            ? max(0, (int) $payload['captured_timestamp_seconds'])
            : (isset($payload['timestamp_seconds']) ? max(0, (int) $payload['timestamp_seconds']) : 0);
        if ((int) $matched['duration_seconds'] > 0) {
            $capturedTs = min($capturedTs, (int) $matched['duration_seconds']);
        }

        $title = trim(sanitize_text_field((string) ($payload['title'] ?? '')));
        if ($title === '') {
            $title = 'Moment at ' . self::formatTimestampMmSs($capturedTs);
        }
        $note = isset($payload['note']) && trim((string) $payload['note']) !== ''
            ? trim(sanitize_textarea_field((string) $payload['note']))
            : null;

        // Check if action_id already exists for this student to enforce payload binding
        $bmTable = $this->wpdb->prefix . 'cnm_lesson_bookmarks';
        $existingByAction = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$bmTable} WHERE student_id = %d AND action_id = %s LIMIT 1",
            $studentId,
            $actionId
        ), ARRAY_A);

        if ($existingByAction) {
            $existingLessonId = (int) ($existingByAction['lesson_id'] ?? 0);
            $existingTs = (int) ($existingByAction['timestamp_seconds'] ?? 0);
            $existingTitle = trim((string) ($existingByAction['title'] ?? ''));
            $existingNote = $existingByAction['note'] !== null ? trim((string) $existingByAction['note']) : null;

            if ($existingLessonId !== $sessionId || $existingTs !== $capturedTs || $existingTitle !== $title || $existingNote !== $note) {
                throw new StrategySessionsConflictException(
                    "Action identity '{$actionId}' was already committed with different bookmark details.",
                    'action_payload_conflict',
                    409,
                    [
                        'action_id'          => $actionId,
                        'committed_bookmark' => [
                            'id'                => (int) $existingByAction['id'],
                            'timestamp_seconds' => $existingTs,
                            'formatted_time'    => self::formatTimestampMmSs($existingTs),
                            'title'             => $existingTitle,
                            'note'              => $existingNote,
                        ],
                    ]
                );
            }

            return [
                'bookmark'  => [
                    'id'                => (int) $existingByAction['id'],
                    'timestamp_seconds' => $existingTs,
                    'formatted_time'    => self::formatTimestampMmSs($existingTs),
                    'title'             => $existingTitle,
                    'note'              => $existingNote,
                ],
                'is_replay' => true,
            ];
        }

        $saved = $this->bookmarkRepo->createBookmark(
            $studentId,
            $sessionId,
            $capturedTs,
            $title,
            $note,
            $actionId,
            (int) $matched['course_id']
        );

        $ts = max(0, (int) ($saved['timestamp_seconds'] ?? $capturedTs));
        return [
            'bookmark'  => [
                'id'                => (int) ($saved['id'] ?? 0),
                'timestamp_seconds' => $ts,
                'formatted_time'    => self::formatTimestampMmSs($ts),
                'title'             => (string) ($saved['title'] ?? $title),
                'note'              => $saved['note'] ?? $note,
            ],
            'is_replay' => !empty($saved['already_saved']),
        ];
    }

    /**
     * Submit a timestamped doubt from a Strategy Session (Section 5).
     * Captures the video timestamp when the interaction opens and preserves it during retry.
     * Reuses `DoubtRepository` and `OutboxWorkerService` for atomic persistence and idempotency.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function submitDoubt(int $studentId, array $payload): array
    {
        $sessionId = (int) ($payload['session_id'] ?? ($payload['lesson_id'] ?? 0));
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('Valid session_id is required.');
        }

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matched = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === $sessionId) {
                $matched = $s;
                break;
            }
        }
        if ($matched === null) {
            throw new StrategySessionsConflictException(
                'This strategy session is not published or accessible.',
                'session_access_denied',
                403
            );
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent doubt submission.');
        }

        $capturedTs = isset($payload['captured_timestamp_seconds'])
            ? max(0, (int) $payload['captured_timestamp_seconds'])
            : (isset($payload['video_timestamp_seconds'])
                ? max(0, (int) $payload['video_timestamp_seconds'])
                : (isset($payload['timestamp_seconds']) ? max(0, (int) $payload['timestamp_seconds']) : 0));
        if ((int) $matched['duration_seconds'] > 0) {
            $capturedTs = min($capturedTs, (int) $matched['duration_seconds']);
        }

        $content = trim(wp_kses_post((string) ($payload['content'] ?? ($payload['question'] ?? ''))));
        if ($content === '') {
            throw new InvalidArgumentException('Please enter your question about this moment.');
        }

        $title = trim(sanitize_text_field((string) ($payload['title'] ?? '')));
        if ($title === '') {
            $title = sprintf('Question at %s — %s', self::formatTimestampMmSs($capturedTs), $matched['title']);
        }

        $courseId = (int) $matched['course_id'];

        $this->entitlementRepo->beginTransaction();
        try {
            $doubt = $this->doubtRepo->createDoubt([
                'student_id'              => $studentId,
                'course_id'               => $courseId,
                'lesson_id'               => $sessionId,
                'subject_id'              => null,
                'topic_id'                => null,
                'sub_topic_id'            => null,
                'subject_name'            => 'REFOCUS Strategy',
                'topic_name'              => (string) $matched['category'],
                'reference_type'          => 'video_timestamp',
                'video_timestamp_seconds' => $capturedTs,
                'checkpoint_id'           => null,
                'question_id'             => null,
                'title'                   => $title,
                'content'                 => $content,
                'action_id'               => $actionId,
            ]);

            if (!empty($doubt['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return [
                    'doubt'     => [
                        'id'                      => (int) $doubt['id'],
                        'doubt_uid'               => (string) ($doubt['doubt_uid'] ?? ''),
                        'title'                   => (string) $doubt['title'],
                        'content'                 => (string) $doubt['content'],
                        'video_timestamp_seconds' => (int) ($doubt['video_timestamp_seconds'] ?? $capturedTs),
                        'formatted_time'          => self::formatTimestampMmSs((int) ($doubt['video_timestamp_seconds'] ?? $capturedTs)),
                        'status'                  => (string) ($doubt['status'] ?? 'open'),
                    ],
                    'is_replay' => true,
                ];
            }

            $this->outboxService->enqueue(
                $studentId,
                'course_doubt',
                'doubt_' . $doubt['doubt_uid'],
                $actionId,
                'doubt_submitted',
                [
                    'doubt_uid'    => $doubt['doubt_uid'],
                    'doubt_id'     => (int) $doubt['id'],
                    'student_id'   => $studentId,
                    'course_id'    => $courseId,
                    'lesson_id'    => $sessionId,
                    'subject_name' => 'REFOCUS Strategy',
                    'topic_name'   => (string) $matched['category'],
                    'lesson_title' => (string) $matched['title'],
                    'status'       => 'open',
                    'timestamp'    => current_time('mysql'),
                ]
            );

            $this->entitlementRepo->commitTransaction();

            return [
                'doubt'     => [
                    'id'                      => (int) $doubt['id'],
                    'doubt_uid'               => (string) ($doubt['doubt_uid'] ?? ''),
                    'title'                   => (string) $doubt['title'],
                    'content'                 => (string) $doubt['content'],
                    'video_timestamp_seconds' => $capturedTs,
                    'formatted_time'          => self::formatTimestampMmSs($capturedTs),
                    'status'                  => (string) ($doubt['status'] ?? 'open'),
                ],
                'is_replay' => false,
            ];
        } catch (ActionConflictException $ace) {
            $this->entitlementRepo->rollbackTransaction();
            throw new StrategySessionsConflictException(
                $ace->getMessage(),
                'action_payload_conflict',
                409,
                $ace->getConflictDetails()
            );
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            throw $e;
        }
    }


    /* =========================================================================
     * 4. APPLICATIONS, PLANNER HANDOFF, METHODS I'M TRYING & FOLLOW-UP
     * ========================================================================= */

    /**
     * Load all strategy applications for a student, hydrated for client display.
     *
     * @param array<int, array<string, mixed>> $accessibleSessions
     * @return array<int, array<string, mixed>>
     */
    protected function loadStudentApplications(
        int $studentId,
        array $accessibleSessions,
        bool $isParentViewer = false
    ): array {
        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        if (!$this->tableExists($appsTable)) {
            return [];
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$appsTable}
             WHERE student_id = %d
             ORDER BY updated_at DESC, id DESC",
            $studentId
        ), ARRAY_A) ?: [];

        if (empty($rows)) {
            return [];
        }

        $sessionMap = [];
        foreach ($accessibleSessions as $s) {
            $sessionMap[(int) $s['session_id']] = $s;
        }

        [$rawPlannerData] = $this->planService->getRawPlannerState($studentId);

        $hydrated = [];
        foreach ($rows as $row) {
            $sessionId = (int) ($row['session_id'] ?? 0);
            $sessionSummary = $sessionMap[$sessionId] ?? null;

            // If session is no longer accessible/published, still allow student to see their own saved history
            // with the stored method title and version, without leaking unpublished lesson content.
            $hydrated[] = $this->hydrateApplicationForClient(
                $studentId,
                $row,
                $sessionSummary,
                $rawPlannerData,
                $isParentViewer
            );
        }

        return $hydrated;
    }

    /**
     * Load the active/latest application for a specific Strategy Session.
     *
     * @param array<string, mixed> $sessionSummary
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>|null
     */
    protected function loadCurrentApplicationForSession(
        int $studentId,
        int $sessionId,
        array $sessionSummary,
        array $rawPlannerData,
        bool $isParentViewer = false,
        ?string $requestedApplicationUid = null
    ): ?array {
        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        if (!$this->tableExists($appsTable)) {
            return null;
        }

        if ($requestedApplicationUid !== null && $requestedApplicationUid !== '') {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable}
                 WHERE student_id = %d AND session_id = %d AND application_uid = %s
                 LIMIT 1",
                $studentId,
                $sessionId,
                $requestedApplicationUid
            ), ARRAY_A);
        } else {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable}
                 WHERE student_id = %d AND session_id = %d
                 ORDER BY CASE WHEN application_status IN ('chosen', 'planned', 'tried') THEN 0 ELSE 1 END ASC,
                          updated_at DESC, id DESC
                 LIMIT 1",
                $studentId,
                $sessionId
            ), ARRAY_A);
        }

        if (!$row) {
            return null;
        }

        return $this->hydrateApplicationForClient(
            $studentId,
            $row,
            $sessionSummary,
            $rawPlannerData,
            $isParentViewer
        );
    }

    /**
     * Hydrate a raw `wp_cnm_strategy_applications` row into a structured client payload.
     *
     * Enforces:
     * - Separate fields for `exercise_status`, `application_status`, `feedback_outcome`, and `linked_evidence`.
     * - Parent privacy scoping (excludes private `chosen_action_text`, `follow_up_change_note`, `stopped_reason`).
     * - Live verification of linked planner task status (active, completed, modified_externally, deleted_or_unavailable).
     * - Live ownership and availability verification of linked evidence references.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed>|null $sessionSummary
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function hydrateApplicationForClient(
        int $studentId,
        array $row,
        ?array $sessionSummary,
        array $rawPlannerData,
        bool $isParentViewer = false
    ): array {
        $appUid = (string) ($row['application_uid'] ?? '');
        $sessionId = (int) ($row['session_id'] ?? 0);
        $exerciseStatus = (string) ($row['exercise_status'] ?? 'draft');
        $appStatus = (string) ($row['application_status'] ?? 'chosen');
        $feedbackOutcome = !empty($row['feedback_outcome']) ? (string) $row['feedback_outcome'] : null;

        $proposedChange = [];
        if (!empty($row['proposed_task_change_json'])) {
            $decoded = json_decode((string) $row['proposed_task_change_json'], true);
            if (is_array($decoded)) {
                $proposedChange = $decoded;
            }
        }

        $linkedTaskBaseline = null;
        if (!empty($row['linked_task_snapshot_json'])) {
            $decodedSnap = json_decode((string) $row['linked_task_snapshot_json'], true);
            if (is_array($decodedSnap)) {
                $linkedTaskBaseline = $decodedSnap;
            }
        }

        // Resolve linked planner task live state
        $linkedTaskId = !empty($row['linked_task_id']) ? trim((string) $row['linked_task_id']) : null;
        $linkedTaskInfo = null;
        if ($linkedTaskId !== null && $linkedTaskId !== '') {
            $linkedTaskInfo = $this->resolveLinkedPlannerTaskStatus(
                $studentId,
                $linkedTaskId,
                $rawPlannerData,
                $linkedTaskBaseline,
                $isParentViewer
            );
        }

        // Resolve authorised linked evidence items
        $rawEvidenceRefs = [];
        if (!empty($row['linked_evidence_json'])) {
            $decodedEv = json_decode((string) $row['linked_evidence_json'], true);
            if (is_array($decodedEv)) {
                $rawEvidenceRefs = $decodedEv;
            }
        }
        // Also include auto-discovered candidate evidence for follow-up form when student is viewing
        $verifiedEvidence = $this->resolveVerifiedEvidenceList(
            $studentId,
            $rawEvidenceRefs,
            $linkedTaskId,
            $rawPlannerData,
            $isParentViewer
        );

        $sessionTitle = $sessionSummary['title']
            ?? (!empty($proposedChange['session_title']) ? (string) $proposedChange['session_title'] : 'Strategy Session #' . $sessionId);
        $sessionCategory = $sessionSummary['category'] ?? 'Strategy';
        $sessionDurationLabel = $sessionSummary['duration_label'] ?? null;
        $sessionMetaLine = $sessionSummary['meta_line'] ?? $sessionCategory;
        $sessionAccessible = ($sessionSummary !== null);

        // Status presentation badges (never a single ambiguous "Completed" flag)
        $statusBadge = match ($appStatus) {
            'chosen'             => 'Not tried yet',
            'planned'            => 'Planned · Not tried yet',
            'tried'              => 'Tried · Student-reported',
            'follow_up_recorded' => 'Follow-up recorded · Student-reported',
            'stopped'            => 'Stopped',
            default              => 'Not tried yet',
        };

        $feedbackLabel = match ($feedbackOutcome) {
            'helped'         => 'Helped',
            'partly_helped'  => 'Partly helped',
            'did_not_help'   => 'Did not help',
            'unsure'         => 'Unsure',
            default          => null,
        };

        // Contextual next action (Section 7)
        $nextAction = $this->determineContextualNextAction(
            $appUid,
            $sessionId,
            $exerciseStatus,
            $appStatus,
            $linkedTaskInfo,
            $sessionAccessible,
            $isParentViewer
        );

        $explicitDate = !empty($row['explicit_target_date']) ? (string) $row['explicit_target_date'] : null;
        $explicitDateFormatted = $explicitDate ? date('D, j M Y', strtotime($explicitDate)) : null;

        return [
            'id'                        => (int) ($row['id'] ?? 0),
            'application_uid'           => $appUid,
            'session_id'                => $sessionId,
            'course_id'                 => (int) ($row['course_id'] ?? 0),
            'session_title'             => $sessionTitle,
            'session_category'          => $sessionCategory,
            'session_duration_label'    => $sessionDurationLabel,
            'session_meta_line'         => $sessionMetaLine,
            'session_accessible'        => $sessionAccessible,
            'session_url'               => $sessionAccessible
                ? home_url('/dashboard/refocus/strategy-sessions/' . $sessionId . '?application_uid=' . rawurlencode($appUid))
                : null,
            'content_version'           => (int) ($row['content_version'] ?? 1),
            'exercise_version'          => (int) ($row['exercise_version'] ?? 1),
            'version_label'             => sprintf('v%d.%d', (int) ($row['content_version'] ?? 1), (int) ($row['exercise_version'] ?? 1)),
            'method_title'              => (string) ($row['method_title'] ?? $sessionTitle),
            'exercise_status'           => $exerciseStatus, // 'draft' | 'saved'
            'application_status'        => $appStatus,      // 'chosen' | 'planned' | 'tried' | 'follow_up_recorded' | 'stopped'
            'status_badge'              => $statusBadge,
            'chosen_action_text'        => $isParentViewer
                ? null
                : (string) ($row['chosen_action_text'] ?? ''),
            'private_content_redacted'  => $isParentViewer,
            'linked_task_id'            => $linkedTaskId,
            'linked_task'               => $linkedTaskInfo,
            'linked_task_baseline'      => $isParentViewer ? null : $linkedTaskBaseline,
            'proposed_task_change'      => $isParentViewer ? [] : $proposedChange,
            'planner_handoff_status'    => (string) ($row['planner_handoff_status'] ?? 'none'),
            'applied_planner_revision'  => isset($row['applied_planner_revision']) && $row['applied_planner_revision'] !== null
                ? (int) $row['applied_planner_revision']
                : null,
            'explicit_target_date'      => $explicitDate,
            'explicit_date_formatted'   => $explicitDateFormatted,
            'is_student_reported_trial' => !empty($row['is_student_reported_trial']),
            'tried_reported_at'         => $row['tried_reported_at'] ?? null,
            'tried_badge_label'         => !empty($row['is_student_reported_trial']) ? 'Tried · Student-reported' : null,
            'feedback_outcome'          => $feedbackOutcome,
            'feedback_label'            => $feedbackLabel,
            'follow_up_change_note'     => $isParentViewer
                ? null
                : ($row['follow_up_change_note'] ?? null),
            'follow_up_recorded_at'     => $row['follow_up_recorded_at'] ?? null,
            'stopped_reason'            => $isParentViewer
                ? null
                : ($row['stopped_reason'] ?? null),
            'stopped_at'                => $row['stopped_at'] ?? null,
            'linked_evidence'           => $verifiedEvidence['saved_evidence'],
            'candidate_evidence'        => $isParentViewer ? [] : $verifiedEvidence['candidate_evidence'],
            'next_action'               => $nextAction,
            'version'                   => (int) ($row['version'] ?? 1),
            'created_at'                => (string) ($row['created_at'] ?? ''),
            'updated_at'                => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * Determine contextual next action for an application card in "Methods I'm trying" (Section 7).
     *
     * @param array<string, mixed>|null $linkedTaskInfo
     * @return array<string, mixed>
     */
    protected function determineContextualNextAction(
        string $appUid,
        int $sessionId,
        string $exerciseStatus,
        string $appStatus,
        ?array $linkedTaskInfo,
        bool $sessionAccessible,
        bool $isParentViewer
    ): array {
        if ($isParentViewer) {
            return [
                'primary_type'   => 'view_only',
                'primary_label'  => 'Read-only summary',
                'can_mark_tried' => false,
                'can_follow_up'  => false,
                'can_stop'       => false,
            ];
        }

        $hasAccessibleTask = $linkedTaskInfo !== null && ($linkedTaskInfo['availability'] ?? '') === 'available';

        if (in_array($appStatus, ['chosen', 'planned'], true)) {
            return [
                'primary_type'       => 'mark_tried',
                'primary_label'      => 'I tried this method',
                'primary_note'       => 'Student-reported',
                'can_mark_tried'     => ($exerciseStatus === 'saved'),
                'can_open_task'      => $hasAccessibleTask,
                'open_task_label'    => $hasAccessibleTask ? 'Open linked task' : null,
                'open_task_url'      => $hasAccessibleTask ? ($linkedTaskInfo['planner_url'] ?? home_url('/dashboard/refocus/plan')) : null,
                'can_follow_up'      => false,
                'can_edit_follow_up' => false,
                'can_stop'           => true,
                'can_view_session'   => $sessionAccessible,
            ];
        }

        if ($appStatus === 'tried') {
            return [
                'primary_type'       => 'record_follow_up',
                'primary_label'      => 'Record follow-up',
                'can_mark_tried'     => false,
                'can_open_task'      => $hasAccessibleTask,
                'open_task_label'    => $hasAccessibleTask ? 'Open linked task' : null,
                'open_task_url'      => $hasAccessibleTask ? ($linkedTaskInfo['planner_url'] ?? home_url('/dashboard/refocus/plan')) : null,
                'can_follow_up'      => true,
                'can_edit_follow_up' => false,
                'can_stop'           => true,
                'can_view_session'   => $sessionAccessible,
            ];
        }

        if ($appStatus === 'follow_up_recorded') {
            return [
                'primary_type'       => 'edit_follow_up',
                'primary_label'      => 'Update follow-up',
                'can_mark_tried'     => false,
                'can_open_task'      => $hasAccessibleTask,
                'open_task_label'    => $hasAccessibleTask ? 'Open linked task' : null,
                'open_task_url'      => $hasAccessibleTask ? ($linkedTaskInfo['planner_url'] ?? home_url('/dashboard/refocus/plan')) : null,
                'can_follow_up'      => true,
                'can_edit_follow_up' => true,
                'can_stop'           => false,
                'can_view_session'   => $sessionAccessible,
            ];
        }

        // stopped
        return [
            'primary_type'       => 'view_history',
            'primary_label'      => $sessionAccessible ? 'View session' : 'Archived in history',
            'can_mark_tried'     => false,
            'can_open_task'      => $hasAccessibleTask,
            'open_task_label'    => $hasAccessibleTask ? 'Open linked task' : null,
            'open_task_url'      => $hasAccessibleTask ? ($linkedTaskInfo['planner_url'] ?? home_url('/dashboard/refocus/plan')) : null,
            'can_follow_up'      => false,
            'can_edit_follow_up' => false,
            'can_stop'           => false,
            'can_view_session'   => $sessionAccessible,
        ];
    }

    /**
     * Resolve the live status of a linked planner task from `power_planner/default`.
     * Handles deleted, cancelled, or externally modified tasks gracefully without crashing or inferring method efficacy.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, mixed>|null $baselineSnapshot
     * @return array<string, mixed>
     */
    protected function resolveLinkedPlannerTaskStatus(
        int $studentId,
        string $taskId,
        array $rawPlannerData,
        ?array $baselineSnapshot = null,
        bool $isParentViewer = false
    ): array {
        $foundBlock = null;
        $foundDate = null;
        $foundBucket = null;

        if (!empty($rawPlannerData['planner']) && is_array($rawPlannerData['planner'])) {
            foreach ($rawPlannerData['planner'] as $dStr => $dayObj) {
                foreach (($dayObj['blocks'] ?? []) as $blk) {
                    if (is_array($blk) && (string) ($blk['id'] ?? '') === $taskId) {
                        $foundBlock = $blk;
                        $foundDate = (string) $dStr;
                        $foundBucket = 'planner';
                        break 2;
                    }
                }
            }
        }

        if ($foundBlock === null && !empty($rawPlannerData['unscheduled']) && is_array($rawPlannerData['unscheduled'])) {
            foreach ($rawPlannerData['unscheduled'] as $uBlk) {
                if (is_array($uBlk) && (string) ($uBlk['id'] ?? '') === $taskId) {
                    $foundBlock = $uBlk;
                    $foundDate = null;
                    $foundBucket = 'unscheduled';
                    break;
                }
            }
        }

        if ($foundBlock === null || strtolower((string) ($foundBlock['status'] ?? '')) === 'cancelled') {
            $fallbackTitle = $baselineSnapshot['title'] ?? 'Linked planner task';
            $fallbackSubject = $baselineSnapshot['subject'] ?? '';
            return [
                'task_id'         => $taskId,
                'availability'    => 'deleted_or_unavailable',
                'status_label'    => 'Linked task was removed from your planner',
                'title'           => (string) $fallbackTitle,
                'subject'         => (string) $fallbackSubject,
                'display_label'   => $fallbackSubject !== '' ? "{$fallbackSubject} — {$fallbackTitle}" : (string) $fallbackTitle,
                'date'            => $baselineSnapshot['date'] ?? null,
                'duration_minutes'=> isset($baselineSnapshot['duration_minutes']) ? (int) $baselineSnapshot['duration_minutes'] : null,
                'is_completed'    => false,
                'changed_since_baseline' => true,
                'planner_url'     => home_url('/dashboard/refocus/plan'),
            ];
        }

        $title = trim((string) ($foundBlock['title'] ?? ($foundBlock['chapter'] ?? 'Study Task')));
        $subject = trim((string) ($foundBlock['subject'] ?? 'General'));
        $dur = isset($foundBlock['duration']) && is_numeric($foundBlock['duration']) && (int) $foundBlock['duration'] > 0
            ? (int) $foundBlock['duration']
            : null;
        $durLabel = $dur !== null ? ($dur . ' min') : 'Untimed';
        $startTime = !empty($foundBlock['start_time']) ? (string) $foundBlock['start_time'] : null;
        $isCompleted = !empty($foundBlock['is_completed']) || in_array(strtolower((string) ($foundBlock['status'] ?? '')), ['completed', 'done', 'complete'], true);

        $changedSinceBaseline = false;
        if (is_array($baselineSnapshot)) {
            $baseTitle = trim((string) ($baselineSnapshot['title'] ?? ''));
            $baseDur = isset($baselineSnapshot['duration_minutes']) && $baselineSnapshot['duration_minutes'] !== null
                ? (int) $baselineSnapshot['duration_minutes']
                : null;
            $baseDate = $baselineSnapshot['date'] ?? null;
            if (($baseTitle !== '' && $baseTitle !== $title) || $baseDur !== $dur || $baseDate !== $foundDate) {
                $changedSinceBaseline = true;
            }
        }

        $displayLabel = $subject !== '' && !str_starts_with(strtolower($title), strtolower($subject))
            ? "{$subject} — {$title} · {$durLabel}"
            : "{$title} · {$durLabel}";

        $plannerUrl = $foundDate !== null
            ? home_url('/dashboard/refocus/plan?date=' . rawurlencode($foundDate) . '&task_id=' . rawurlencode($taskId))
            : home_url('/dashboard/refocus/plan?task_id=' . rawurlencode($taskId));

        return [
            'task_id'                => $taskId,
            'availability'           => 'available',
            'bucket'                 => $foundBucket,
            'title'                  => $title,
            'subject'                => $subject,
            'display_label'          => $displayLabel,
            'date'                   => $foundDate,
            'date_formatted'         => $foundDate !== null ? date('D, j M', strtotime($foundDate)) : 'Unscheduled',
            'start_time'             => $startTime,
            'duration_minutes'       => $dur,
            'duration_label'         => $durLabel,
            'is_completed'           => $isCompleted,
            'task_status_note'       => $isCompleted
                ? 'Task marked completed in planner (does not automatically mean the method helped)'
                : ($foundDate !== null ? 'Scheduled on ' . date('D, j M', strtotime($foundDate)) : 'Saved in unscheduled queue'),
            'changed_since_baseline' => $changedSinceBaseline,
            'notes'                  => $isParentViewer ? null : (string) ($foundBlock['notes'] ?? ''),
            'planner_url'            => $plannerUrl,
        ];
    }

    /**
     * Resolve and verify ownership & availability of linked evidence references (Section 7, 8, 9, 11).
     * Never trusts client-supplied student IDs or foreign evidence records.
     * If an evidence item was deleted or belongs to another student, marks it unavailable or rejects it.
     *
     * @param array<int, mixed> $savedRefs
     * @param array<string, mixed> $rawPlannerData
     * @return array{saved_evidence: array<int, array<string, mixed>>, candidate_evidence: array<int, array<string, mixed>>}
     */
    protected function resolveVerifiedEvidenceList(
        int $studentId,
        array $savedRefs,
        ?string $linkedTaskId,
        array $rawPlannerData,
        bool $isParentViewer = false
    ): array {
        $savedEvidence = [];
        $seenKeys = [];

        foreach ($savedRefs as $ref) {
            if (!is_array($ref)) {
                continue;
            }
            $type = sanitize_key((string) ($ref['type'] ?? ''));
            $refId = trim(sanitize_text_field((string) ($ref['id'] ?? '')));
            if ($type === '' || $refId === '') {
                continue;
            }
            $key = $type . ':' . $refId;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;

            $resolved = $this->verifySingleEvidenceItem($studentId, $type, $refId, $rawPlannerData, false);
            $savedEvidence[] = $resolved;
        }

        // Build candidate authorised evidence for the student's follow-up form
        $candidates = [];
        if (!$isParentViewer) {
            // 1. Linked planner task if present
            if ($linkedTaskId !== null && $linkedTaskId !== '') {
                $candTask = $this->verifySingleEvidenceItem($studentId, 'planner_task', $linkedTaskId, $rawPlannerData, false);
                if ($candTask['available']) {
                    $candidates[] = $candTask;
                }
            }

            // 2. Recent student-owned Focus Block sessions
            $focusTable = $this->wpdb->prefix . 'cnm_focus_sessions';
            if ($this->tableExists($focusTable)) {
                $fRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT session_id, session_uuid, planned_duration_seconds, duration_seconds, distraction_count, completion_status, started_at, completed_at
                     FROM {$focusTable}
                     WHERE student_id = %d
                     ORDER BY session_id DESC LIMIT 5",
                    $studentId
                ), ARRAY_A) ?: [];
                foreach ($fRows as $fr) {
                    $fId = (string) ($fr['session_id'] ?? '');
                    if ($fId !== '') {
                        $candidates[] = $this->verifySingleEvidenceItem($studentId, 'focus_session', $fId, $rawPlannerData, false);
                    }
                }
            }

            // 3. Recent student-owned Mock Autopsies
            $autopsyTable = $this->wpdb->prefix . 'cnm_mock_autopsies';
            if ($this->tableExists($autopsyTable)) {
                $aRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT id, autopsy_uid, score_id, status, created_at
                     FROM {$autopsyTable}
                     WHERE student_id = %d
                     ORDER BY id DESC LIMIT 3",
                    $studentId
                ), ARRAY_A) ?: [];
                foreach ($aRows as $ar) {
                    $aId = (string) $ar['id'];
                    $candidates[] = $this->verifySingleEvidenceItem($studentId, 'mock_autopsy', $aId, $rawPlannerData, false);
                }
            }
        }

        return [
            'saved_evidence'     => $savedEvidence,
            'candidate_evidence' => $candidates,
        ];
    }

    /**
     * Verify a single evidence reference against student-scoped authoritative tables.
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function verifySingleEvidenceItem(
        int $studentId,
        string $type,
        string $refId,
        array $rawPlannerData,
        bool $strictThrowOnUnauthorized = false
    ): array {
        if ($type === 'planner_task') {
            $taskStatus = $this->resolveLinkedPlannerTaskStatus($studentId, $refId, $rawPlannerData, null, false);
            if (($taskStatus['availability'] ?? '') !== 'available') {
                if ($strictThrowOnUnauthorized) {
                    throw new StrategySessionsConflictException(
                        "Linked planner task '{$refId}' is not available or does not belong to this student.",
                        'evidence_unavailable',
                        403
                    );
                }
                return [
                    'type'         => 'planner_task',
                    'id'           => $refId,
                    'available'    => false,
                    'label'        => 'Planner task (no longer available)',
                    'detail'       => 'This task was removed or is no longer accessible.',
                    'url'          => null,
                ];
            }
            return [
                'type'         => 'planner_task',
                'id'           => $refId,
                'available'    => true,
                'label'        => 'Planner task: ' . $taskStatus['display_label'],
                'detail'       => (string) ($taskStatus['task_status_note'] ?? ''),
                'url'          => $taskStatus['planner_url'],
            ];
        }

        if ($type === 'focus_session') {
            $focusTable = $this->wpdb->prefix . 'cnm_focus_sessions';
            $row = null;
            if ($this->tableExists($focusTable)) {
                if (ctype_digit($refId)) {
                    $row = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT * FROM {$focusTable} WHERE session_id = %d AND student_id = %d LIMIT 1",
                        (int) $refId,
                        $studentId
                    ), ARRAY_A);
                } else {
                    $row = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT * FROM {$focusTable} WHERE session_uuid = %s AND student_id = %d LIMIT 1",
                        $refId,
                        $studentId
                    ), ARRAY_A);
                }
            }
            if (!$row) {
                if ($strictThrowOnUnauthorized) {
                    throw new StrategySessionsConflictException(
                        "Focus Block session '{$refId}' does not belong to this student or is unavailable.",
                        'evidence_access_denied',
                        403
                    );
                }
                return [
                    'type'      => 'focus_session',
                    'id'        => $refId,
                    'available' => false,
                    'label'     => 'Focus Block session (unavailable)',
                    'detail'    => 'This Focus Block record is no longer accessible.',
                    'url'       => null,
                ];
            }
            $mins = max(1, (int) round(((int) ($row['duration_seconds'] ?? 1500)) / 60));
            $plannedMins = !empty($row['planned_duration_seconds'])
                ? max(1, (int) round(((int) $row['planned_duration_seconds']) / 60))
                : $mins;
            $dist = (int) ($row['distraction_count'] ?? 0);
            $recordedAt = !empty($row['started_at']) ? (string) $row['started_at'] : (!empty($row['completed_at']) ? (string) $row['completed_at'] : '');
            return [
                'type'      => 'focus_session',
                'id'        => (string) ($row['session_id'] ?? $refId),
                'available' => true,
                'label'     => sprintf('Focus Block · %d min planned (%d interruptions logged)', $plannedMins, $dist),
                'detail'    => $recordedAt !== '' ? ('Recorded ' . date('j M Y', strtotime($recordedAt))) : 'Recorded Focus Block',
                'url'       => home_url('/dashboard/refocus/focus-blocks'),
            ];
        }

        if ($type === 'mock_autopsy') {
            $autopsyTable = $this->wpdb->prefix . 'cnm_mock_autopsies';
            $row = null;
            if ($this->tableExists($autopsyTable) && ctype_digit($refId)) {
                $row = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT id, autopsy_uid, score_id, status, created_at FROM {$autopsyTable} WHERE id = %d AND student_id = %d LIMIT 1",
                    (int) $refId,
                    $studentId
                ), ARRAY_A);
            }
            if (!$row) {
                if ($strictThrowOnUnauthorized) {
                    throw new StrategySessionsConflictException(
                        "Mock Autopsy '{$refId}' does not belong to this student or is unavailable.",
                        'evidence_access_denied',
                        403
                    );
                }
                return [
                    'type'      => 'mock_autopsy',
                    'id'        => $refId,
                    'available' => false,
                    'label'     => 'Mock Autopsy (unavailable)',
                    'detail'    => 'This Mock Autopsy record is no longer accessible.',
                    'url'       => null,
                ];
            }
            return [
                'type'      => 'mock_autopsy',
                'id'        => (string) $row['id'],
                'available' => true,
                'label'     => 'Mock Autopsy #' . $row['id'],
                'detail'    => !empty($row['created_at']) ? ('Recorded ' . date('j M Y', strtotime((string) $row['created_at']))) : 'Saved Mock Autopsy',
                'url'       => home_url('/dashboard/refocus/mock-autopsy?autopsy_id=' . (int) $row['id']),
            ];
        }

        if ($strictThrowOnUnauthorized) {
            throw new StrategySessionsConflictException(
                "Unsupported or unauthorized evidence reference '{$type}:{$refId}'.",
                'evidence_access_denied',
                403
            );
        }

        return [
            'type'      => $type,
            'id'        => $refId,
            'available' => false,
            'label'     => 'Linked record (unavailable)',
            'detail'    => 'Evidence reference is no longer accessible.',
            'url'       => null,
        ];
    }

    /**
     * Extract selectable tasks from the canonical `power_planner/default` state for the Session Workspace selector.
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array<int, array<string, mixed>>
     */
    protected function extractSelectablePlannerTasks(
        int $studentId,
        array $rawPlannerData,
        bool $isParentViewer = false
    ): array {
        if ($isParentViewer) {
            return [];
        }

        $tasks = [];
        if (!empty($rawPlannerData['planner']) && is_array($rawPlannerData['planner'])) {
            ksort($rawPlannerData['planner']);
            foreach ($rawPlannerData['planner'] as $dateStr => $dayObj) {
                foreach (($dayObj['blocks'] ?? []) as $blk) {
                    if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                        continue;
                    }
                    $taskId = trim((string) ($blk['id'] ?? ''));
                    if ($taskId === '') {
                        continue;
                    }
                    $title = trim((string) ($blk['title'] ?? ($blk['chapter'] ?? 'Study Task')));
                    $subject = trim((string) ($blk['subject'] ?? 'General'));
                    $dur = isset($blk['duration']) && is_numeric($blk['duration']) && (int) $blk['duration'] > 0
                        ? (int) $blk['duration']
                        : null;
                    $durLabel = $dur !== null ? ($dur . ' min') : 'Untimed';
                    $displayLabel = $subject !== '' && !str_starts_with(strtolower($title), strtolower($subject))
                        ? "{$subject} — {$title} · {$durLabel}"
                        : "{$title} · {$durLabel}";

                    $tasks[] = [
                        'task_id'              => $taskId,
                        'bucket'               => 'planner',
                        'title'                => $title,
                        'subject'              => $subject,
                        'chapter'              => (string) ($blk['chapter'] ?? $title),
                        'date'                 => (string) $dateStr,
                        'date_formatted'       => date('D, j M', strtotime((string) $dateStr)),
                        'start_time'           => !empty($blk['start_time']) ? (string) $blk['start_time'] : null,
                        'duration_minutes'     => $dur,
                        'duration_label'       => $durLabel,
                        'display_label'        => $displayLabel,
                        'is_completed'         => !empty($blk['is_completed']) || in_array(strtolower((string) ($blk['status'] ?? '')), ['completed', 'done', 'complete'], true),
                        'objective'            => (string) ($blk['objective'] ?? ''),
                        'completion_criterion' => (string) ($blk['completion_criterion'] ?? ''),
                        'notes'                => (string) ($blk['notes'] ?? ''),
                    ];
                }
            }
        }

        if (!empty($rawPlannerData['unscheduled']) && is_array($rawPlannerData['unscheduled'])) {
            foreach ($rawPlannerData['unscheduled'] as $uBlk) {
                if (!is_array($uBlk) || strtolower((string) ($uBlk['status'] ?? '')) === 'cancelled') {
                    continue;
                }
                $taskId = trim((string) ($uBlk['id'] ?? ''));
                if ($taskId === '') {
                    continue;
                }
                $title = trim((string) ($uBlk['title'] ?? ($uBlk['chapter'] ?? 'Study Task')));
                $subject = trim((string) ($uBlk['subject'] ?? 'General'));
                $dur = isset($uBlk['duration']) && is_numeric($uBlk['duration']) && (int) $uBlk['duration'] > 0
                    ? (int) $uBlk['duration']
                    : null;
                $durLabel = $dur !== null ? ($dur . ' min') : 'Untimed';
                $displayLabel = $subject !== '' && !str_starts_with(strtolower($title), strtolower($subject))
                    ? "{$subject} — {$title} · {$durLabel} (Unscheduled)"
                    : "{$title} · {$durLabel} (Unscheduled)";

                $tasks[] = [
                    'task_id'              => $taskId,
                    'bucket'               => 'unscheduled',
                    'title'                => $title,
                    'subject'              => $subject,
                    'chapter'              => (string) ($uBlk['chapter'] ?? $title),
                    'date'                 => null,
                    'date_formatted'       => 'Unscheduled',
                    'start_time'           => null,
                    'duration_minutes'     => $dur,
                    'duration_label'       => $durLabel,
                    'display_label'        => $displayLabel,
                    'is_completed'         => !empty($uBlk['is_completed']),
                    'objective'            => (string) ($uBlk['objective'] ?? ''),
                    'completion_criterion' => (string) ($uBlk['completion_criterion'] ?? ''),
                    'notes'                => (string) ($uBlk['notes'] ?? ''),
                ];
            }
        }

        return $tasks;
    }

    /**
     * Compute proportional capacity summary for a target date or current week (Section 5 & Section 6).
     *
     * Guarantee: If depicting "6h allocated out of 8h available", renders `percent_allocated = 75` (exact 75%).
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    public function computePlannerCapacitySummary(
        int $studentId,
        array $rawPlannerData,
        ?string $targetDate = null,
        ?int $proposedDeltaMinutes = null
    ): array {
        $assumptions = is_array($rawPlannerData['assumptions'] ?? null) ? $rawPlannerData['assumptions'] : [];
        $dailyAvailMap = is_array($assumptions['daily_availability_hours'] ?? null)
            ? $assumptions['daily_availability_hours']
            : [
                'Monday' => 4.5, 'Tuesday' => 4.5, 'Wednesday' => 4.5,
                'Thursday' => 4.5, 'Friday' => 4.5, 'Saturday' => 6.0, 'Sunday' => 6.0,
            ];

        // Determine reference date (target date if provided, else today in student TZ or first scheduled date in planner)
        $refDate = $targetDate;
        if ($refDate === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $refDate)) {
            $refDate = wp_date('Y-m-d');
            if (!empty($rawPlannerData['planner']) && is_array($rawPlannerData['planner']) && !isset($rawPlannerData['planner'][$refDate])) {
                $dates = array_keys($rawPlannerData['planner']);
                sort($dates);
                if (!empty($dates)) {
                    $refDate = (string) $dates[0];
                }
            }
        }

        $dayName = date('l', strtotime($refDate));
        $availableHours = isset($dailyAvailMap[$dayName]) && is_numeric($dailyAvailMap[$dayName])
            ? (float) $dailyAvailMap[$dayName]
            : (isset($assumptions['daily_capacity_hours']) && is_numeric($assumptions['daily_capacity_hours'])
                ? (float) $assumptions['daily_capacity_hours']
                : 8.0);
        if ($availableHours <= 0) {
            $availableHours = 8.0;
        }
        $availableMinutes = (int) round($availableHours * 60);

        $allocatedMinutes = 0;
        $dayBlocks = $rawPlannerData['planner'][$refDate]['blocks'] ?? [];
        if (is_array($dayBlocks)) {
            foreach ($dayBlocks as $blk) {
                if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                    continue;
                }
                if (isset($blk['duration']) && is_numeric($blk['duration']) && (int) $blk['duration'] > 0) {
                    $allocatedMinutes += (int) $blk['duration'];
                }
            }
        }

        $effectiveAllocatedMinutes = $proposedDeltaMinutes !== null
            ? max(0, $allocatedMinutes + $proposedDeltaMinutes)
            : $allocatedMinutes;

        $allocatedHours = round($effectiveAllocatedMinutes / 60, 2);
        $percentAllocated = $availableMinutes > 0
            ? (int) round(($effectiveAllocatedMinutes / $availableMinutes) * 100)
            : 0;
        $barWidthPercent = max(0, min(100, $percentAllocated));

        // Segment count for proportional segment bar (e.g. 8 segments for 8h available, 6 filled = 75%)
        $totalSegments = ($availableHours >= 1.0 && $availableHours <= 12.0 && fmod($availableHours, 1.0) === 0.0)
            ? (int) $availableHours
            : 8;
        $filledSegments = (int) round(($barWidthPercent / 100) * $totalSegments);

        $allocFormatted = fmod($allocatedHours, 1.0) === 0.0
            ? (string) (int) $allocatedHours
            : rtrim(rtrim(number_format($allocatedHours, 1, '.', ''), '0'), '.');
        $availFormatted = fmod($availableHours, 1.0) === 0.0
            ? (string) (int) $availableHours
            : rtrim(rtrim(number_format($availableHours, 1, '.', ''), '0'), '.');

        return [
            'date'                      => $refDate,
            'day_name'                  => $dayName,
            'is_availability_set'       => !empty($assumptions),
            'allocated_minutes'         => $allocatedMinutes,
            'effective_minutes'         => $effectiveAllocatedMinutes,
            'available_minutes'         => $availableMinutes,
            'allocated_hours'           => $allocatedHours,
            'available_hours'           => $availableHours,
            'allocated_hours_formatted' => $allocFormatted,
            'available_hours_formatted' => $availFormatted,
            'percent_allocated'         => $percentAllocated,
            'bar_width_percent'         => $barWidthPercent,
            'total_segments'            => $totalSegments,
            'filled_segments'           => $filledSegments,
            'is_overloaded'             => ($effectiveAllocatedMinutes > $availableMinutes),
            'label'                     => sprintf(
                '%sh allocated out of %sh available (%d%%)',
                $allocFormatted,
                $availFormatted,
                $percentAllocated
            ),
        ];
    }

    /**
     * Build a neutral Before vs Proposed task change comparison preview (Section 6).
     * Does not mutate the planner.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, mixed> $proposedChange
     * @param array<string, mixed>|null $baselineSnapshot
     * @return array<string, mixed>|null
     */
    protected function buildTaskComparisonPreview(
        int $studentId,
        array $rawPlannerData,
        int $plannerRevision,
        ?string $linkedTaskId,
        array $proposedChange,
        string $chosenActionText = '',
        ?array $baselineSnapshot = null
    ): ?array {
        $mode = !empty($proposedChange['mode'])
            ? (string) $proposedChange['mode']
            : (($linkedTaskId !== null && $linkedTaskId !== '') ? 'edit_task' : (!empty($proposedChange['create_new_task']) ? 'create_task' : 'none'));

        if ($mode === 'none' && ($linkedTaskId === null || $linkedTaskId === '')) {
            return null;
        }

        if ($linkedTaskId !== null && $linkedTaskId !== '') {
            $liveTask = $this->resolveLinkedPlannerTaskStatus($studentId, $linkedTaskId, $rawPlannerData, $baselineSnapshot, false);
            if (($liveTask['availability'] ?? '') !== 'available') {
                return [
                    'mode'             => 'edit_task',
                    'task_id'          => $linkedTaskId,
                    'task_available'   => false,
                    'unavailable_note' => 'The linked task was removed or cancelled in your planner. You can choose another task or save your exercise without a task change.',
                    'planner_revision' => $plannerRevision,
                ];
            }

            $currentDuration = $liveTask['duration_minutes'] ?? 45;
            $proposedDuration = isset($proposedChange['proposed_duration_minutes']) && is_numeric($proposedChange['proposed_duration_minutes']) && (int) $proposedChange['proposed_duration_minutes'] > 0
                ? (int) $proposedChange['proposed_duration_minutes']
                : $this->extractMinutesFromActionText($chosenActionText, $currentDuration);

            $currentDate = $liveTask['date'];
            $proposedDate = !empty($proposedChange['proposed_date'])
                ? (string) $proposedChange['proposed_date']
                : $currentDate;

            $currentStartTime = $liveTask['start_time'];
            $proposedStartTime = array_key_exists('proposed_start_time', $proposedChange)
                ? ($proposedChange['proposed_start_time'] !== null && $proposedChange['proposed_start_time'] !== '' ? (string) $proposedChange['proposed_start_time'] : null)
                : $currentStartTime;

            $proposedTitle = !empty($proposedChange['proposed_title'])
                ? trim((string) $proposedChange['proposed_title'])
                : ($chosenActionText !== '' ? $chosenActionText : $liveTask['title']);

            $deltaMinutes = ($proposedDuration !== null && $currentDuration !== null)
                ? ($proposedDuration - $currentDuration)
                : 0;

            $capacityBefore = $this->computePlannerCapacitySummary($studentId, $rawPlannerData, $currentDate, 0);
            $capacityAfter = $this->computePlannerCapacitySummary(
                $studentId,
                $rawPlannerData,
                $proposedDate,
                ($proposedDate === $currentDate) ? $deltaMinutes : ($proposedDuration ?? 0)
            );

            return [
                'mode'                   => 'edit_task',
                'task_id'                => $linkedTaskId,
                'task_available'         => true,
                'changed_since_baseline' => !empty($liveTask['changed_since_baseline']),
                'planner_revision'       => $plannerRevision,
                'current'                => [
                    'task_id'          => $linkedTaskId,
                    'subject'          => $liveTask['subject'],
                    'title'            => $liveTask['title'],
                    'display_label'    => $liveTask['display_label'],
                    'duration_minutes' => $currentDuration,
                    'duration_label'   => $liveTask['duration_label'],
                    'date'             => $currentDate,
                    'date_formatted'   => $liveTask['date_formatted'],
                    'start_time'       => $currentStartTime,
                    'is_completed'     => $liveTask['is_completed'],
                ],
                'proposed'               => [
                    'task_id'          => $linkedTaskId,
                    'subject'          => $liveTask['subject'],
                    'title'            => $proposedTitle,
                    'action_step'      => $chosenActionText !== '' ? $chosenActionText : $proposedTitle,
                    'duration_minutes' => $proposedDuration,
                    'duration_label'   => $proposedDuration !== null ? ($proposedDuration . ' min') : 'Untimed',
                    'date'             => $proposedDate,
                    'date_formatted'   => $proposedDate !== null ? date('D, j M', strtotime($proposedDate)) : 'Unscheduled',
                    'start_time'       => $proposedStartTime,
                    'preserves_id'     => true,
                ],
                'delta_minutes'          => $deltaMinutes,
                'delta_label'            => $deltaMinutes === 0
                    ? 'No change to total scheduled time'
                    : ($deltaMinutes < 0
                        ? sprintf('Frees %d min in your plan', abs($deltaMinutes))
                        : sprintf('Adds %d min to your plan', $deltaMinutes)),
                'capacity_before'        => $capacityBefore,
                'capacity_after'         => $capacityAfter,
            ];
        }

        // Mode: create_task
        $proposedTitle = !empty($proposedChange['proposed_title'])
            ? trim((string) $proposedChange['proposed_title'])
            : ($chosenActionText !== '' ? $chosenActionText : 'Focused Strategy Step');
        $proposedSubject = !empty($proposedChange['proposed_subject'])
            ? trim((string) $proposedChange['proposed_subject'])
            : 'General';
        $proposedDuration = isset($proposedChange['proposed_duration_minutes']) && is_numeric($proposedChange['proposed_duration_minutes']) && (int) $proposedChange['proposed_duration_minutes'] > 0
            ? (int) $proposedChange['proposed_duration_minutes']
            : ($this->extractMinutesFromActionText($chosenActionText, 25) ?? 25);
        $proposedDate = !empty($proposedChange['proposed_date'])
            ? (string) $proposedChange['proposed_date']
            : null;
        $proposedStartTime = !empty($proposedChange['proposed_start_time'])
            ? (string) $proposedChange['proposed_start_time']
            : null;

        $capacityBefore = $this->computePlannerCapacitySummary($studentId, $rawPlannerData, $proposedDate, 0);
        $capacityAfter = $this->computePlannerCapacitySummary(
            $studentId,
            $rawPlannerData,
            $proposedDate,
            $proposedDate !== null ? $proposedDuration : 0
        );

        return [
            'mode'             => 'create_task',
            'task_id'          => null,
            'task_available'   => true,
            'planner_revision' => $plannerRevision,
            'current'          => null,
            'proposed'         => [
                'subject'          => $proposedSubject,
                'title'            => $proposedTitle,
                'action_step'      => $chosenActionText !== '' ? $chosenActionText : $proposedTitle,
                'duration_minutes' => $proposedDuration,
                'duration_label'   => $proposedDuration . ' min',
                'date'             => $proposedDate,
                'date_formatted'   => $proposedDate !== null ? date('D, j M', strtotime($proposedDate)) : 'Unscheduled',
                'start_time'       => $proposedStartTime,
            ],
            'delta_minutes'    => $proposedDate !== null ? $proposedDuration : 0,
            'delta_label'      => $proposedDate !== null
                ? sprintf('Adds %d min on %s', $proposedDuration, date('D, j M', strtotime($proposedDate)))
                : 'Saved as unscheduled task (0 min added to daily schedule)',
            'capacity_before'  => $capacityBefore,
            'capacity_after'   => $capacityAfter,
        ];
    }

    /**
     * Extract a leading or embedded minute duration (e.g. "25 min · Torque...") if present,
     * falling back to `$defaultMinutes`.
     */
    protected function extractMinutesFromActionText(string $text, ?int $defaultMinutes = null): ?int
    {
        if (preg_match('/\b(\d{1,3})(?:\s*|-)(?:min|mins|minute|minutes)\b/i', $text, $m)) {
            $val = (int) $m[1];
            if ($val >= 5 && $val <= 480) {
                return $val;
            }
        }
        return $defaultMinutes;
    }

    /**
     * Save an exercise draft or saved application for a Strategy Session (Section 5, 6, 9).
     *
     * Rules:
     * - Does NOT mutate the student's planner (`power_planner/default`) until `applyTaskChange()` is explicitly confirmed.
     * - Enforces `action_id` idempotency and payload binding (HTTP 409 `action_payload_conflict` on changed payload under same `action_id`).
     * - Enforces `expected_version` optimistic concurrency (HTTP 409 `stale_application_version` on concurrent tab conflict).
     * - Supports saving an application with or without a linked planner task or schedule.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveExercise(int $studentId, array $payload): array
    {
        $sessionId = (int) ($payload['session_id'] ?? ($payload['lesson_id'] ?? 0));
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('Valid session_id is required.');
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent exercise saving.');
        }

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matchedSession = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === $sessionId) {
                $matchedSession = $s;
                break;
            }
        }
        if ($matchedSession === null) {
            throw new StrategySessionsConflictException(
                'This strategy session is not published or accessible.',
                'session_access_denied',
                403
            );
        }

        $saveMode = strtolower(trim((string) ($payload['save_mode'] ?? ($payload['exercise_status'] ?? 'draft'))));
        $exerciseStatus = in_array($saveMode, ['saved', 'save', 'application'], true) ? 'saved' : 'draft';

        $chosenActionText = trim(sanitize_textarea_field((string) ($payload['chosen_action_text'] ?? ($payload['proposed_action'] ?? ''))));
        if ($exerciseStatus === 'saved' && $chosenActionText === '') {
            throw new InvalidArgumentException('Please enter your proposed action before saving the exercise.');
        }

        $linkedTaskId = isset($payload['linked_task_id']) && trim((string) $payload['linked_task_id']) !== ''
            ? trim(sanitize_text_field((string) $payload['linked_task_id']))
            : null;

        $explicitTargetDate = isset($payload['explicit_target_date']) && trim((string) $payload['explicit_target_date']) !== ''
            ? trim(sanitize_text_field((string) $payload['explicit_target_date']))
            : null;
        if ($explicitTargetDate !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $explicitTargetDate)) {
            throw new InvalidArgumentException('Invalid explicit_target_date format. Expected YYYY-MM-DD.');
        }

        $rawProposedChange = is_array($payload['proposed_task_change'] ?? null) ? $payload['proposed_task_change'] : [];
        $proposedChange = [
            'mode'                      => isset($rawProposedChange['mode']) ? sanitize_key((string) $rawProposedChange['mode']) : ($linkedTaskId !== null ? 'edit_task' : 'none'),
            'proposed_title'            => isset($rawProposedChange['proposed_title']) ? trim(sanitize_text_field((string) $rawProposedChange['proposed_title'])) : null,
            'proposed_subject'          => isset($rawProposedChange['proposed_subject']) ? trim(sanitize_text_field((string) $rawProposedChange['proposed_subject'])) : null,
            'proposed_duration_minutes' => isset($rawProposedChange['proposed_duration_minutes']) && is_numeric($rawProposedChange['proposed_duration_minutes'])
                ? (int) $rawProposedChange['proposed_duration_minutes']
                : $this->extractMinutesFromActionText($chosenActionText, null),
            'proposed_date'             => isset($rawProposedChange['proposed_date']) && trim((string) $rawProposedChange['proposed_date']) !== ''
                ? trim(sanitize_text_field((string) $rawProposedChange['proposed_date']))
                : $explicitTargetDate,
            'proposed_start_time'       => isset($rawProposedChange['proposed_start_time']) && trim((string) $rawProposedChange['proposed_start_time']) !== ''
                ? trim(sanitize_text_field((string) $rawProposedChange['proposed_start_time']))
                : null,
            'create_new_task'           => !empty($rawProposedChange['create_new_task']),
            'session_title'             => (string) $matchedSession['title'],
        ];

        // Verify ownership if a linked task ID is supplied
        [$rawPlannerData, $plannerRevision] = $this->planService->getRawPlannerState($studentId);
        $linkedTaskBaseline = null;
        if ($linkedTaskId !== null) {
            $taskCheck = $this->resolveLinkedPlannerTaskStatus($studentId, $linkedTaskId, $rawPlannerData, null, false);
            if (($taskCheck['availability'] ?? '') !== 'available') {
                throw new StrategySessionsConflictException(
                    "Selected planner task '{$linkedTaskId}' is not available in your study plan.",
                    'linked_task_unavailable',
                    409,
                    [
                        'linked_task_id'   => $linkedTaskId,
                        'available_tasks'  => $this->extractSelectablePlannerTasks($studentId, $rawPlannerData, false),
                        'planner_revision' => $plannerRevision,
                    ]
                );
            }
            $linkedTaskBaseline = [
                'task_id'          => $linkedTaskId,
                'title'            => $taskCheck['title'],
                'subject'          => $taskCheck['subject'],
                'duration_minutes' => $taskCheck['duration_minutes'],
                'date'             => $taskCheck['date'],
                'start_time'       => $taskCheck['start_time'],
                'planner_revision' => $plannerRevision,
            ];
        }

        $fingerprint = hash('sha256', (string) wp_json_encode([
            'op'                   => 'save_exercise',
            'session_id'           => $sessionId,
            'exercise_status'      => $exerciseStatus,
            'chosen_action_text'   => $chosenActionText,
            'linked_task_id'       => $linkedTaskId,
            'explicit_target_date' => $explicitTargetDate,
            'proposed_change'      => $proposedChange,
        ]));

        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        $requestedUid = isset($payload['application_uid']) && trim((string) $payload['application_uid']) !== ''
            ? trim(sanitize_text_field((string) $payload['application_uid']))
            : null;

        // Locate existing application row for this student & session (or by application_uid)
        $existingRow = null;
        if ($requestedUid !== null) {
            $existingRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
                $studentId,
                $requestedUid
            ), ARRAY_A);
            if (!$existingRow) {
                // Check if student tried to reference another student's application_uid
                $foreignCheck = $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT id FROM {$appsTable} WHERE application_uid = %s LIMIT 1",
                    $requestedUid
                ));
                if ($foreignCheck) {
                    throw new StrategySessionsConflictException(
                        'You do not have permission to modify this strategy application.',
                        'application_access_denied',
                        403
                    );
                }
            }
        }
        if (!$existingRow) {
            // Check if action_id was already committed on any application for this student
            $byActionRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE student_id = %d AND session_id = %d ORDER BY id DESC",
                $studentId,
                $sessionId
            ), ARRAY_A) ?: [];
            foreach ($byActionRows as $candRow) {
                $ledger = !empty($candRow['action_ledger_json']) ? json_decode((string) $candRow['action_ledger_json'], true) : [];
                if (is_array($ledger) && isset($ledger[$actionId])) {
                    $existingRow = $candRow;
                    break;
                }
            }
            if (!$existingRow && !empty($byActionRows)) {
                // Reuse the active draft/chosen/planned application for this session unless it is already in history
                foreach ($byActionRows as $candRow) {
                    if (in_array((string) ($candRow['application_status'] ?? ''), ['chosen', 'planned', 'tried'], true)) {
                        $existingRow = $candRow;
                        break;
                    }
                }
            }
        }

        // Check action_id idempotency & payload binding
        if ($existingRow) {
            $ledger = !empty($existingRow['action_ledger_json']) ? json_decode((string) $existingRow['action_ledger_json'], true) : [];
            if (!is_array($ledger)) {
                $ledger = [];
            }
            if (isset($ledger[$actionId])) {
                $entry = $ledger[$actionId];
                if (($entry['fingerprint'] ?? '') !== $fingerprint) {
                    throw new StrategySessionsConflictException(
                        "Action identity '{$actionId}' was already committed with a different exercise payload.",
                        'action_payload_conflict',
                        409,
                        [
                            'action_id'   => $actionId,
                            'application' => $this->hydrateApplicationForClient($studentId, $existingRow, $matchedSession, $rawPlannerData, false),
                        ]
                    );
                }
                // Identical replay
                $hydratedReplay = $this->hydrateApplicationForClient($studentId, $existingRow, $matchedSession, $rawPlannerData, false);
                return [
                    'application'     => $hydratedReplay,
                    'task_comparison' => $this->buildTaskComparisonPreview(
                        $studentId,
                        $rawPlannerData,
                        $plannerRevision,
                        $hydratedReplay['linked_task_id'],
                        $hydratedReplay['proposed_task_change'],
                        $hydratedReplay['chosen_action_text'],
                        $hydratedReplay['linked_task_baseline']
                    ),
                    'is_replay'       => true,
                ];
            }

            // Check expected_version concurrency guard if provided
            if (array_key_exists('expected_version', $payload) && $payload['expected_version'] !== null && $payload['expected_version'] !== '') {
                $expectedVersion = (int) $payload['expected_version'];
                $currentVersion = (int) ($existingRow['version'] ?? 1);
                if ($expectedVersion !== $currentVersion) {
                    throw new StrategySessionsConflictException(
                        'This exercise was updated in another tab or window. Reloading the latest saved version so your work is not overwritten.',
                        'stale_application_version',
                        409,
                        [
                            'expected_version' => $expectedVersion,
                            'current_version'  => $currentVersion,
                            'application'      => $this->hydrateApplicationForClient($studentId, $existingRow, $matchedSession, $rawPlannerData, false),
                        ]
                    );
                }
            }
        }

        $this->triggerFailureCheckpointIfArmed($studentId, 'before_save_exercise', $payload);

        $now = current_time('mysql');
        $methodTitle = !empty($matchedSession['exercise_spec']['title'])
            ? (string) $matchedSession['exercise_spec']['title']
            : (string) $matchedSession['title'];

        if ($existingRow) {
            $newVersion = ((int) ($existingRow['version'] ?? 1)) + 1;
            $currentAppStatus = (string) ($existingRow['application_status'] ?? 'chosen');
            $currentExerciseStatus = (string) ($existingRow['exercise_status'] ?? 'draft');
            // Once an exercise has been saved, editing it keeps it saved unless it was still a draft
            $effectiveExerciseStatus = ($currentExerciseStatus === 'saved' || $exerciseStatus === 'saved') ? 'saved' : 'draft';

            $ledger = !empty($existingRow['action_ledger_json']) ? json_decode((string) $existingRow['action_ledger_json'], true) : [];
            if (!is_array($ledger)) {
                $ledger = [];
            }
            $ledger[$actionId] = [
                'op'           => 'save_exercise',
                'fingerprint'  => $fingerprint,
                'status'       => 'committed',
                'committed_at' => $now,
                'version'      => $newVersion,
            ];

            $updateData = [
                'session_id'                => $sessionId,
                'lesson_id'                 => $sessionId,
                'session_version'           => (int) $matchedSession['session_version'],
                'content_version'           => (int) $matchedSession['content_version'],
                'exercise_version'          => (int) $matchedSession['exercise_version'],
                'method_title'              => $methodTitle,
                'session_title_snapshot'    => (string) $matchedSession['title'],
                'session_category_snapshot' => (string) $matchedSession['category'],
                'supported_tool'            => (string) ($matchedSession['exercise_spec']['supported_tool'] ?? 'none'),
                'application_mode'          => (string) ($matchedSession['exercise_spec']['application_mode'] ?? 'standalone_method'),
                'exercise_status'           => $effectiveExerciseStatus,
                'application_status'        => $currentAppStatus,
                'chosen_action_text'        => $chosenActionText,
                'linked_task_id'            => $linkedTaskId,
                'linked_task_baseline_json' => $linkedTaskBaseline !== null ? wp_json_encode($linkedTaskBaseline) : $existingRow['linked_task_snapshot_json'],
                'linked_task_snapshot_json' => $linkedTaskBaseline !== null ? wp_json_encode($linkedTaskBaseline) : $existingRow['linked_task_snapshot_json'],
                'proposed_task_change_json' => wp_json_encode($proposedChange),
                'target_date'               => $explicitTargetDate,
                'explicit_target_date'      => $explicitTargetDate,
                'last_action_id'            => $actionId,
                'last_action_hash'          => $fingerprint,
                'action_ledger_json'        => wp_json_encode($ledger),
                'version'                   => $newVersion,
                'updated_at'                => $now,
            ];

            $this->wpdb->update(
                $appsTable,
                $updateData,
                ['id' => (int) $existingRow['id'], 'student_id' => $studentId]
            );

            $freshRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
                (int) $existingRow['id'],
                $studentId
            ), ARRAY_A);
        } else {
            $appUid = 'stapp_' . bin2hex(random_bytes(8));
            $ledger = [
                $actionId => [
                    'op'           => 'save_exercise',
                    'fingerprint'  => $fingerprint,
                    'status'       => 'committed',
                    'committed_at' => $now,
                    'version'      => 1,
                ],
            ];

            $insertData = [
                'application_uid'           => $appUid,
                'student_id'                => $studentId,
                'session_id'                => $sessionId,
                'lesson_id'                 => $sessionId,
                'course_id'                 => (int) $matchedSession['course_id'],
                'session_version'           => (int) $matchedSession['session_version'],
                'content_version'           => (int) $matchedSession['content_version'],
                'exercise_version'          => (int) $matchedSession['exercise_version'],
                'method_title'              => $methodTitle,
                'session_title_snapshot'    => (string) $matchedSession['title'],
                'session_category_snapshot' => (string) $matchedSession['category'],
                'supported_tool'            => (string) ($matchedSession['exercise_spec']['supported_tool'] ?? 'none'),
                'application_mode'          => (string) ($matchedSession['exercise_spec']['application_mode'] ?? 'standalone_method'),
                'exercise_status'           => $exerciseStatus,
                'application_status'        => 'chosen',
                'chosen_action_text'        => $chosenActionText,
                'linked_task_id'            => $linkedTaskId,
                'linked_task_baseline_json' => $linkedTaskBaseline !== null ? wp_json_encode($linkedTaskBaseline) : null,
                'linked_task_snapshot_json' => $linkedTaskBaseline !== null ? wp_json_encode($linkedTaskBaseline) : null,
                'proposed_task_change_json' => wp_json_encode($proposedChange),
                'planner_handoff_status'    => ($linkedTaskId !== null || !empty($proposedChange['create_new_task'])) ? 'pending_confirmation' : 'none',
                'target_date'               => $explicitTargetDate,
                'explicit_target_date'      => $explicitTargetDate,
                'is_student_reported_trial' => 0,
                'last_action_id'            => $actionId,
                'last_action_hash'          => $fingerprint,
                'action_ledger_json'        => wp_json_encode($ledger),
                'version'                   => 1,
                'created_at'                => $now,
                'updated_at'                => $now,
            ];

            $this->wpdb->insert($appsTable, $insertData);
            $newId = (int) $this->wpdb->insert_id;
            $freshRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
                $newId,
                $studentId
            ), ARRAY_A);
        }

        // Support simulated lost-response after commit for bounded verification
        $this->triggerFailureCheckpointIfArmed($studentId, 'after_save_exercise_commit', $payload);

        $hydrated = $this->hydrateApplicationForClient($studentId, $freshRow ?: [], $matchedSession, $rawPlannerData, false);

        return [
            'application'     => $hydrated,
            'task_comparison' => $this->buildTaskComparisonPreview(
                $studentId,
                $rawPlannerData,
                $plannerRevision,
                $hydrated['linked_task_id'],
                $hydrated['proposed_task_change'],
                $hydrated['chosen_action_text'],
                $hydrated['linked_task_baseline']
            ),
            'is_replay'       => false,
        ];
    }

    /**
     * Build a non-mutating task comparison preview for the "Review task change" modal (Section 6).
     * Also persists the latest exercise input first if `action_id` is provided, so the student's work
     * is durable before reviewing or leaving the workspace.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function previewTaskChange(int $studentId, array $payload): array
    {
        $sessionId = (int) ($payload['session_id'] ?? ($payload['lesson_id'] ?? 0));
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('Valid session_id is required.');
        }

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matchedSession = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === $sessionId) {
                $matchedSession = $s;
                break;
            }
        }
        if ($matchedSession === null) {
            throw new StrategySessionsConflictException(
                'This strategy session is not published or accessible.',
                'session_access_denied',
                403
            );
        }

        [$rawPlannerData, $plannerRevision] = $this->planService->getRawPlannerState($studentId);

        $linkedTaskId = isset($payload['linked_task_id']) && trim((string) $payload['linked_task_id']) !== ''
            ? trim(sanitize_text_field((string) $payload['linked_task_id']))
            : null;
        $chosenActionText = trim(sanitize_textarea_field((string) ($payload['chosen_action_text'] ?? ($payload['proposed_action'] ?? ''))));
        $proposedChange = is_array($payload['proposed_task_change'] ?? null) ? $payload['proposed_task_change'] : [];

        $baseline = null;
        if (!empty($payload['application_uid'])) {
            $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
            $appRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT linked_task_snapshot_json FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
                $studentId,
                sanitize_text_field((string) $payload['application_uid'])
            ), ARRAY_A);
            if ($appRow && !empty($appRow['linked_task_snapshot_json'])) {
                $baseline = json_decode((string) $appRow['linked_task_snapshot_json'], true);
            }
        }

        $comparison = $this->buildTaskComparisonPreview(
            $studentId,
            $rawPlannerData,
            $plannerRevision,
            $linkedTaskId,
            $proposedChange,
            $chosenActionText,
            is_array($baseline) ? $baseline : null
        );

        return [
            'session_id'       => $sessionId,
            'planner_revision' => $plannerRevision,
            'task_comparison'  => $comparison,
            'confirm_note'     => 'Your plan changes only after you confirm.',
        ];
    }

    /**
     * Apply a confirmed task change to the canonical `power_planner/default` store (Section 6 & Section 9).
     *
     * Enforces:
     * - Explicit confirmation (`confirmed = true` required).
     * - Exercise/application persisted before planner mutation (`in_progress` receipt in `action_ledger_json`),
     *   enabling clean recovery without duplicate planner tasks if a crash/failure happens between planner commit and final row update.
     * - Preserves existing `task_id` when editing a task.
     * - Preserves unrelated planner commitments and academic history.
     * - Does not reset objective/completion evidence when applying a strategy step/duration/schedule adjustment.
     * - Detects stale planner revision or externally modified/deleted linked task and returns HTTP 409 with `refreshed_comparison`.
     * - Does NOT mark the method as tried or award XP.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function applyTaskChange(int $studentId, array $payload): array
    {
        if (empty($payload['confirmed'])) {
            throw new InvalidArgumentException('Explicit student confirmation (confirmed=true) is required before modifying your study plan.');
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent planner handoff.');
        }

        $appUid = trim(sanitize_text_field((string) ($payload['application_uid'] ?? '')));
        $sessionId = (int) ($payload['session_id'] ?? ($payload['lesson_id'] ?? 0));

        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        $appRow = null;
        if ($appUid !== '') {
            $appRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
                $studentId,
                $appUid
            ), ARRAY_A);
        } elseif ($sessionId > 0) {
            $appRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE student_id = %d AND session_id = %d ORDER BY id DESC LIMIT 1",
                $studentId,
                $sessionId
            ), ARRAY_A);
        }

        // If application wasn't saved yet, persist it first as 'saved'
        if (!$appRow && $sessionId > 0) {
            $saveRes = $this->saveExercise($studentId, array_merge($payload, [
                'action_id'  => $actionId . '_init_save',
                'save_mode'  => 'saved',
            ]));
            $appUid = (string) ($saveRes['application']['application_uid'] ?? '');
            $appRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
                $studentId,
                $appUid
            ), ARRAY_A);
        }

        if (!$appRow) {
            throw new StrategySessionsConflictException(
                'Strategy application record not found or not accessible.',
                'application_not_found',
                404
            );
        }

        $sessionId = (int) $appRow['session_id'];
        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matchedSession = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === $sessionId) {
                $matchedSession = $s;
                break;
            }
        }
        if ($matchedSession === null) {
            throw new StrategySessionsConflictException(
                'This strategy session is not published or accessible.',
                'session_access_denied',
                403
            );
        }

        $linkedTaskId = array_key_exists('linked_task_id', $payload)
            ? (trim((string) $payload['linked_task_id']) !== '' ? trim(sanitize_text_field((string) $payload['linked_task_id'])) : null)
            : (!empty($appRow['linked_task_id']) ? (string) $appRow['linked_task_id'] : null);

        $chosenActionText = array_key_exists('chosen_action_text', $payload) || array_key_exists('proposed_action', $payload)
            ? trim(sanitize_textarea_field((string) ($payload['chosen_action_text'] ?? ($payload['proposed_action'] ?? ''))))
            : (string) ($appRow['chosen_action_text'] ?? '');

        $storedProposed = !empty($appRow['proposed_task_change_json'])
            ? (json_decode((string) $appRow['proposed_task_change_json'], true) ?: [])
            : [];
        $incomingProposed = is_array($payload['proposed_task_change'] ?? null) ? $payload['proposed_task_change'] : [];
        $proposedChange = array_merge($storedProposed, $incomingProposed);

        $mode = !empty($incomingProposed['mode'])
            ? (string) $incomingProposed['mode']
            : (($linkedTaskId !== null && $linkedTaskId !== '')
                ? 'edit_task'
                : (!empty($proposedChange['mode']) ? (string) $proposedChange['mode'] : 'create_task'));

        // Verify supported tool/application mode from authored exercise spec
        $allowedMode = (string) ($matchedSession['exercise_spec']['application_mode'] ?? 'edit_or_create_task');
        if ($mode === 'create_task' && !in_array($allowedMode, ['edit_or_create_task', 'create_task'], true)) {
            throw new StrategySessionsConflictException(
                'This exercise does not support creating a new planner task.',
                'unsupported_application_mode',
                422
            );
        }

        $fingerprint = hash('sha256', (string) wp_json_encode([
            'op'                 => 'apply_task_change',
            'application_uid'    => (string) $appRow['application_uid'],
            'mode'               => $mode,
            'linked_task_id'     => $linkedTaskId,
            'chosen_action_text' => $chosenActionText,
            'proposed_change'    => [
                'proposed_title'            => $proposedChange['proposed_title'] ?? null,
                'proposed_subject'          => $proposedChange['proposed_subject'] ?? null,
                'proposed_duration_minutes' => isset($proposedChange['proposed_duration_minutes']) ? (int) $proposedChange['proposed_duration_minutes'] : null,
                'proposed_date'             => $proposedChange['proposed_date'] ?? null,
                'proposed_start_time'       => $proposedChange['proposed_start_time'] ?? null,
            ],
        ]));

        [$rawPlannerData, $currentPlannerRevision] = $this->planService->getRawPlannerState($studentId);

        // Check action ledger for replay, changed-payload conflict, or partial in-progress recovery
        $ledger = !empty($appRow['action_ledger_json']) ? json_decode((string) $appRow['action_ledger_json'], true) : [];
        if (!is_array($ledger)) {
            $ledger = [];
        }

        if (isset($ledger[$actionId])) {
            $entry = $ledger[$actionId];
            if (($entry['fingerprint'] ?? '') !== $fingerprint) {
                throw new StrategySessionsConflictException(
                    "Action identity '{$actionId}' was already used with different task change parameters.",
                    'action_payload_conflict',
                    409,
                    [
                        'action_id'   => $actionId,
                        'application' => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                    ]
                );
            }

            if (($entry['status'] ?? '') === 'committed') {
                $hydratedReplay = $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false);
                return [
                    'application'      => $hydratedReplay,
                    'planner_revision' => $currentPlannerRevision,
                    'capacity_summary' => $this->computePlannerCapacitySummary($studentId, $rawPlannerData),
                    'is_replay'        => true,
                ];
            }

            // If status === 'in_progress', check if the planner mutation already succeeded before an interrupted response!
            if (($entry['status'] ?? '') === 'in_progress' && !empty($entry['target_task_id'])) {
                $checkTask = $this->resolveLinkedPlannerTaskStatus($studentId, (string) $entry['target_task_id'], $rawPlannerData, null, false);
                if (($checkTask['availability'] ?? '') === 'available' && !empty($entry['planner_committed'])) {
                    // Recover final application update without re-running planner mutation!
                    $nowRec = current_time('mysql');
                    $newVer = ((int) ($appRow['version'] ?? 1)) + 1;
                    $ledger[$actionId]['status'] = 'committed';
                    $ledger[$actionId]['recovered_at'] = $nowRec;

                    $snapAfter = [
                        'task_id'          => $checkTask['task_id'],
                        'title'            => $checkTask['title'],
                        'subject'          => $checkTask['subject'],
                        'duration_minutes' => $checkTask['duration_minutes'],
                        'date'             => $checkTask['date'],
                        'start_time'       => $checkTask['start_time'],
                        'planner_revision' => $currentPlannerRevision,
                    ];

                    $this->wpdb->update(
                        $appsTable,
                        [
                            'exercise_status'           => 'saved',
                            'application_status'        => in_array((string) $appRow['application_status'], ['tried', 'follow_up_recorded', 'stopped'], true)
                                ? (string) $appRow['application_status']
                                : 'planned',
                            'chosen_action_text'        => $chosenActionText,
                            'linked_task_id'            => (string) $entry['target_task_id'],
                            'linked_task_snapshot_json' => wp_json_encode($snapAfter),
                            'proposed_task_change_json' => wp_json_encode($proposedChange),
                            'planner_handoff_status'    => 'confirmed_applied',
                            'applied_planner_revision'  => $currentPlannerRevision,
                            'explicit_target_date'      => $checkTask['date'] ?? ($appRow['explicit_target_date'] ?? null),
                            'last_action_id'            => $actionId,
                            'last_action_hash'          => $fingerprint,
                            'action_ledger_json'        => wp_json_encode($ledger),
                            'version'                   => $newVer,
                            'updated_at'                => $nowRec,
                        ],
                        ['id' => (int) $appRow['id'], 'student_id' => $studentId]
                    );

                    $recoveredRow = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
                        (int) $appRow['id'],
                        $studentId
                    ), ARRAY_A);
                    $hydratedRec = $this->hydrateApplicationForClient($studentId, $recoveredRow ?: $appRow, $matchedSession, $rawPlannerData, false);
                    return [
                        'application'      => $hydratedRec,
                        'planner_revision' => $currentPlannerRevision,
                        'capacity_summary' => $this->computePlannerCapacitySummary($studentId, $rawPlannerData, $checkTask['date']),
                        'is_replay'        => true,
                        'recovered'        => true,
                    ];
                }
            }
        }

        // Optimistic concurrency check on application version
        if (array_key_exists('expected_version', $payload) && $payload['expected_version'] !== null && $payload['expected_version'] !== '') {
            $expectedVer = (int) $payload['expected_version'];
            $currentVer = (int) ($appRow['version'] ?? 1);
            if ($expectedVer !== $currentVer) {
                throw new StrategySessionsConflictException(
                    'This exercise was modified in another tab. Please review the latest version before applying changes to your plan.',
                    'stale_application_version',
                    409,
                    [
                        'expected_version' => $expectedVer,
                        'current_version'  => $currentVer,
                        'application'      => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                    ]
                );
            }
        }

        // Check expected_planner_revision & linked task baseline integrity (Section 6 & Section 9)
        $baselineSnap = !empty($appRow['linked_task_snapshot_json'])
            ? (json_decode((string) $appRow['linked_task_snapshot_json'], true) ?: null)
            : null;

        if (array_key_exists('expected_planner_revision', $payload) && $payload['expected_planner_revision'] !== null && $payload['expected_planner_revision'] !== '') {
            $expectedPlanRev = (int) $payload['expected_planner_revision'];
            if ($expectedPlanRev !== $currentPlannerRevision) {
                $refreshedComparison = $this->buildTaskComparisonPreview(
                    $studentId,
                    $rawPlannerData,
                    $currentPlannerRevision,
                    $linkedTaskId,
                    $proposedChange,
                    $chosenActionText,
                    null
                );
                throw new StrategySessionsConflictException(
                    'Your study plan was updated since this preview was generated. Please review the refreshed comparison before confirming.',
                    'stale_planner_revision',
                    409,
                    [
                        'expected_planner_revision' => $expectedPlanRev,
                        'current_planner_revision'  => $currentPlannerRevision,
                        'refreshed_comparison'      => $refreshedComparison,
                        'available_tasks'           => $this->extractSelectablePlannerTasks($studentId, $rawPlannerData, false),
                    ]
                );
            }
        }

        // Write durable in_progress entry before mutating the planner
        $now = current_time('mysql');
        $ledger[$actionId] = [
            'op'                => 'apply_task_change',
            'fingerprint'       => $fingerprint,
            'status'            => 'in_progress',
            'started_at'        => $now,
            'target_task_id'    => $linkedTaskId,
            'planner_committed' => false,
        ];
        $this->wpdb->update(
            $appsTable,
            [
                'chosen_action_text'        => $chosenActionText,
                'proposed_task_change_json' => wp_json_encode($proposedChange),
                'action_ledger_json'        => wp_json_encode($ledger),
                'updated_at'                => $now,
            ],
            ['id' => (int) $appRow['id'], 'student_id' => $studentId]
        );

        $finalTaskId = $linkedTaskId;
        $newPlannerRevision = $currentPlannerRevision;
        $targetDateAfter = null;

        if ($mode === 'edit_task' && $linkedTaskId !== null && $linkedTaskId !== '') {
            $liveTask = $this->resolveLinkedPlannerTaskStatus($studentId, $linkedTaskId, $rawPlannerData, $baselineSnap, false);
            if (($liveTask['availability'] ?? '') !== 'available') {
                throw new StrategySessionsConflictException(
                    'The linked task was removed or cancelled in your planner. Choose another task or save the application without a task.',
                    'linked_task_unavailable',
                    409,
                    [
                        'linked_task_id'       => $linkedTaskId,
                        'refreshed_comparison' => $this->buildTaskComparisonPreview($studentId, $rawPlannerData, $currentPlannerRevision, $linkedTaskId, $proposedChange, $chosenActionText, null),
                        'available_tasks'      => $this->extractSelectablePlannerTasks($studentId, $rawPlannerData, false),
                        'planner_revision'     => $currentPlannerRevision,
                    ]
                );
            }

            if (!empty($liveTask['changed_since_baseline']) && empty($payload['acknowledge_refreshed_task'])) {
                // Update baseline snapshot so subsequent confirmation after review succeeds cleanly
                $newBaseline = [
                    'task_id'          => $linkedTaskId,
                    'title'            => $liveTask['title'],
                    'subject'          => $liveTask['subject'],
                    'duration_minutes' => $liveTask['duration_minutes'],
                    'date'             => $liveTask['date'],
                    'start_time'       => $liveTask['start_time'],
                    'planner_revision' => $currentPlannerRevision,
                ];
                $this->wpdb->update(
                    $appsTable,
                    ['linked_task_snapshot_json' => wp_json_encode($newBaseline)],
                    ['id' => (int) $appRow['id'], 'student_id' => $studentId]
                );

                throw new StrategySessionsConflictException(
                    'The selected task changed in your planner since you started this exercise. Review the updated task details before confirming.',
                    'linked_task_modified_externally',
                    409,
                    [
                        'linked_task_id'       => $linkedTaskId,
                        'refreshed_comparison' => $this->buildTaskComparisonPreview($studentId, $rawPlannerData, $currentPlannerRevision, $linkedTaskId, $proposedChange, $chosenActionText, $newBaseline),
                        'planner_revision'     => $currentPlannerRevision,
                    ]
                );
            }

            $proposedDuration = isset($proposedChange['proposed_duration_minutes']) && is_numeric($proposedChange['proposed_duration_minutes']) && (int) $proposedChange['proposed_duration_minutes'] > 0
                ? (int) $proposedChange['proposed_duration_minutes']
                : $this->extractMinutesFromActionText($chosenActionText, $liveTask['duration_minutes']);

            $proposedDate = !empty($proposedChange['proposed_date'])
                ? trim(sanitize_text_field((string) $proposedChange['proposed_date']))
                : $liveTask['date'];

            $existingNotes = trim((string) ($liveTask['notes'] ?? ''));
            $strategyNoteLine = $chosenActionText !== ''
                ? sprintf('[Strategy Method: %s] %s', $matchedSession['title'], $chosenActionText)
                : sprintf('[Strategy Method: %s]', $matchedSession['title']);
            $mergedNotes = $existingNotes !== '' && !str_contains($existingNotes, $strategyNoteLine)
                ? ($existingNotes . "\n" . $strategyNoteLine)
                : ($existingNotes !== '' ? $existingNotes : $strategyNoteLine);

            // Build updateTask payload:
            // Preserve existing task ID, and preserve objective/completion evidence (do not pass changed title/objective/criterion on a completed task).
            $updatePayload = [
                'task_id'           => $linkedTaskId,
                'expected_revision' => $currentPlannerRevision,
                'notes'             => $mergedNotes,
            ];
            if ($proposedDuration !== null && $proposedDuration >= 5 && $proposedDuration <= 480) {
                $updatePayload['duration'] = $proposedDuration;
            }
            if ($proposedDate !== null && $proposedDate !== '') {
                $updatePayload['new_date'] = $proposedDate;
            }
            if (array_key_exists('proposed_start_time', $proposedChange) && $proposedChange['proposed_start_time'] !== null && $proposedChange['proposed_start_time'] !== '') {
                $updatePayload['start_time'] = (string) $proposedChange['proposed_start_time'];
            }
            // Only update task title if task is NOT already completed AND a new title/action was explicitly proposed
            if (empty($liveTask['is_completed'])) {
                $newTitleCandidate = !empty($proposedChange['proposed_title'])
                    ? trim(sanitize_text_field((string) $proposedChange['proposed_title']))
                    : ($chosenActionText !== '' ? $chosenActionText : '');
                if ($newTitleCandidate !== '') {
                    $updatePayload['title'] = $newTitleCandidate;
                }
            }

            $updateRes = $this->planService->updateTask($studentId, $updatePayload);
            $finalTaskId = $linkedTaskId;
            $newPlannerRevision = (int) ($updateRes['revision'] ?? ($currentPlannerRevision + 1));
            $targetDateAfter = $proposedDate;
        } else {
            // Create new task explicitly confirmed by student
            $newTitle = !empty($proposedChange['proposed_title'])
                ? trim(sanitize_text_field((string) $proposedChange['proposed_title']))
                : ($chosenActionText !== '' ? $chosenActionText : ('Strategy Step: ' . $matchedSession['title']));
            $newSubject = !empty($proposedChange['proposed_subject'])
                ? trim(sanitize_text_field((string) $proposedChange['proposed_subject']))
                : 'General';
            $newDuration = isset($proposedChange['proposed_duration_minutes']) && is_numeric($proposedChange['proposed_duration_minutes']) && (int) $proposedChange['proposed_duration_minutes'] > 0
                ? (int) $proposedChange['proposed_duration_minutes']
                : ($this->extractMinutesFromActionText($chosenActionText, 25) ?? 25);
            $newDate = !empty($proposedChange['proposed_date'])
                ? trim(sanitize_text_field((string) $proposedChange['proposed_date']))
                : (!empty($appRow['explicit_target_date']) ? (string) $appRow['explicit_target_date'] : null);

            $createPayload = [
                'title'             => $newTitle,
                'chapter'           => $newTitle,
                'subject'           => $newSubject,
                'duration'          => $newDuration,
                'task_type'         => 'Revision',
                'priority'          => 'Medium',
                'source'            => 'strategy_session',
                'source_id'         => $sessionId,
                'source_title'      => (string) $matchedSession['title'],
                'source_url'        => (string) $matchedSession['url'],
                'notes'             => sprintf('[Strategy Session: %s] %s', $matchedSession['title'], $chosenActionText),
                'expected_revision' => $currentPlannerRevision,
            ];
            if ($newDate !== null && $newDate !== '') {
                $createPayload['date'] = $newDate;
            } else {
                $createPayload['is_unscheduled'] = true;
            }
            if (!empty($proposedChange['proposed_start_time'])) {
                $createPayload['start_time'] = (string) $proposedChange['proposed_start_time'];
            }

            $createRes = $this->planService->createTask($studentId, $createPayload);
            $finalTaskId = (string) ($createRes['task']['id'] ?? '');
            $newPlannerRevision = (int) ($createRes['revision'] ?? ($currentPlannerRevision + 1));
            $targetDateAfter = $newDate;
        }

        // Record durable progress right after planner commit (so post-planner-commit failure can recover cleanly)
        $ledger[$actionId]['target_task_id'] = $finalTaskId;
        $ledger[$actionId]['planner_committed'] = true;
        $ledger[$actionId]['planner_revision'] = $newPlannerRevision;
        $this->wpdb->update(
            $appsTable,
            [
                'linked_task_id'     => $finalTaskId,
                'action_ledger_json' => wp_json_encode($ledger),
            ],
            ['id' => (int) $appRow['id'], 'student_id' => $studentId]
        );

        // Simulated failure checkpoint between planner commit and final application update
        $this->triggerFailureCheckpointIfArmed($studentId, 'after_planner_commit_before_app_finalize', $payload);

        // Reload fresh planner state to snapshot the updated task
        [$updatedPlannerData, $verifiedRevision] = $this->planService->getRawPlannerState($studentId);
        $updatedTaskInfo = $finalTaskId !== null && $finalTaskId !== ''
            ? $this->resolveLinkedPlannerTaskStatus($studentId, $finalTaskId, $updatedPlannerData, null, false)
            : null;

        $snapAfter = ($updatedTaskInfo && ($updatedTaskInfo['availability'] ?? '') === 'available')
            ? [
                'task_id'          => $finalTaskId,
                'title'            => $updatedTaskInfo['title'],
                'subject'          => $updatedTaskInfo['subject'],
                'duration_minutes' => $updatedTaskInfo['duration_minutes'],
                'date'             => $updatedTaskInfo['date'],
                'start_time'       => $updatedTaskInfo['start_time'],
                'planner_revision' => $verifiedRevision,
            ]
            : null;

        $newVersion = ((int) ($appRow['version'] ?? 1)) + 1;
        $ledger[$actionId]['status'] = 'committed';
        $ledger[$actionId]['committed_at'] = current_time('mysql');
        $ledger[$actionId]['version'] = $newVersion;

        // Planner mutation moves a 'chosen' application to 'planned' (never 'tried' automatically!)
        $nextAppStatus = in_array((string) $appRow['application_status'], ['tried', 'follow_up_recorded', 'stopped'], true)
            ? (string) $appRow['application_status']
            : 'planned';

        $this->wpdb->update(
            $appsTable,
            [
                'exercise_status'           => 'saved',
                'application_status'        => $nextAppStatus,
                'chosen_action_text'        => $chosenActionText,
                'linked_task_id'            => $finalTaskId,
                'linked_task_snapshot_json' => $snapAfter !== null ? wp_json_encode($snapAfter) : $appRow['linked_task_snapshot_json'],
                'proposed_task_change_json' => wp_json_encode($proposedChange),
                'planner_handoff_status'    => 'confirmed_applied',
                'applied_planner_revision'  => $verifiedRevision,
                'explicit_target_date'      => $targetDateAfter ?? ($appRow['explicit_target_date'] ?? null),
                'last_action_id'            => $actionId,
                'last_action_hash'          => $fingerprint,
                'action_ledger_json'        => wp_json_encode($ledger),
                'version'                   => $newVersion,
                'updated_at'                => current_time('mysql'),
            ],
            ['id' => (int) $appRow['id'], 'student_id' => $studentId]
        );

        $this->triggerFailureCheckpointIfArmed($studentId, 'after_apply_task_change_commit', $payload);

        $finalRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
            (int) $appRow['id'],
            $studentId
        ), ARRAY_A);

        $hydrated = $this->hydrateApplicationForClient($studentId, $finalRow ?: $appRow, $matchedSession, $updatedPlannerData, false);

        return [
            'application'      => $hydrated,
            'planner_revision' => $verifiedRevision,
            'capacity_summary' => $this->computePlannerCapacitySummary($studentId, $updatedPlannerData, $targetDateAfter),
            'is_replay'        => false,
        ];
    }

    /**
     * Mark a saved strategy application as tried ("I tried this method", student-reported) (Section 7).
     *
     * Rules:
     * - Requires `exercise_status = 'saved'`.
     * - Does NOT require a linked planner task to report a real trial.
     * - Explicitly marks `is_student_reported_trial = 1` and `application_status = 'tried'`.
     * - Does NOT award XP or change academic scores.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function markMethodTried(int $studentId, array $payload): array
    {
        $appUid = trim(sanitize_text_field((string) ($payload['application_uid'] ?? '')));
        if ($appUid === '') {
            throw new InvalidArgumentException('application_uid is required.');
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent trial reporting.');
        }

        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        $appRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
            $studentId,
            $appUid
        ), ARRAY_A);

        if (!$appRow) {
            throw new StrategySessionsConflictException(
                'Strategy application not found or not accessible.',
                'application_not_found',
                404
            );
        }

        if ((string) ($appRow['exercise_status'] ?? 'draft') !== 'saved') {
            throw new StrategySessionsConflictException(
                'Save your exercise application before marking this method as tried.',
                'exercise_not_saved',
                422
            );
        }

        $fingerprint = hash('sha256', (string) wp_json_encode([
            'op'              => 'mark_tried',
            'application_uid' => $appUid,
        ]));

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matchedSession = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === (int) $appRow['session_id']) {
                $matchedSession = $s;
                break;
            }
        }
        [$rawPlannerData] = $this->planService->getRawPlannerState($studentId);

        $ledger = !empty($appRow['action_ledger_json']) ? json_decode((string) $appRow['action_ledger_json'], true) : [];
        if (!is_array($ledger)) {
            $ledger = [];
        }

        if (isset($ledger[$actionId])) {
            if (($ledger[$actionId]['fingerprint'] ?? '') !== $fingerprint) {
                throw new StrategySessionsConflictException(
                    "Action identity '{$actionId}' was already committed with different parameters.",
                    'action_payload_conflict',
                    409,
                    ['action_id' => $actionId]
                );
            }
            return [
                'application' => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                'is_replay'   => true,
            ];
        }

        if (array_key_exists('expected_version', $payload) && $payload['expected_version'] !== null && $payload['expected_version'] !== '') {
            $expectedVer = (int) $payload['expected_version'];
            $currentVer = (int) ($appRow['version'] ?? 1);
            if ($expectedVer !== $currentVer) {
                throw new StrategySessionsConflictException(
                    'This method record was updated in another tab.',
                    'stale_application_version',
                    409,
                    [
                        'expected_version' => $expectedVer,
                        'current_version'  => $currentVer,
                        'application'      => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                    ]
                );
            }
        }

        $now = current_time('mysql');
        $newVersion = ((int) ($appRow['version'] ?? 1)) + 1;
        $nextStatus = ((string) $appRow['application_status'] === 'follow_up_recorded')
            ? 'follow_up_recorded'
            : 'tried';

        $ledger[$actionId] = [
            'op'           => 'mark_tried',
            'fingerprint'  => $fingerprint,
            'status'       => 'committed',
            'committed_at' => $now,
            'version'      => $newVersion,
        ];

        $this->wpdb->update(
            $appsTable,
            [
                'application_status'        => $nextStatus,
                'is_student_reported_trial' => 1,
                'tried_reported_at'         => $appRow['tried_reported_at'] ?: $now,
                'last_action_id'            => $actionId,
                'last_action_hash'          => $fingerprint,
                'action_ledger_json'        => wp_json_encode($ledger),
                'version'                   => $newVersion,
                'updated_at'                => $now,
            ],
            ['id' => (int) $appRow['id'], 'student_id' => $studentId]
        );

        $freshRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
            (int) $appRow['id'],
            $studentId
        ), ARRAY_A);

        return [
            'application' => $this->hydrateApplicationForClient($studentId, $freshRow ?: $appRow, $matchedSession, $rawPlannerData, false),
            'is_replay'   => false,
        ];
    }

    /**
     * Record or update a student follow-up for a tried method (Section 8).
     *
     * Rules:
     * - Requires `feedback_outcome` in `['helped', 'partly_helped', 'did_not_help', 'unsure']`.
     * - Optional `follow_up_change_note` ("What would you change?").
     * - Verifies ownership of any `linked_evidence` references before persisting.
     * - Revisiting/editing a follow-up updates the student's application record and preserves history in `action_ledger_json`
     *   without rewriting or touching any shared mentor snapshot (`wp_cnm_mentor_shared_reviews`).
     * - Does not automatically send reflections, notes, or follow-ups to mentors or parents.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveFollowUp(int $studentId, array $payload): array
    {
        $appUid = trim(sanitize_text_field((string) ($payload['application_uid'] ?? '')));
        if ($appUid === '') {
            throw new InvalidArgumentException('application_uid is required.');
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent follow-up saving.');
        }

        $outcome = strtolower(trim(sanitize_key((string) ($payload['feedback_outcome'] ?? ''))));
        if (!in_array($outcome, self::VALID_FEEDBACK_OUTCOMES, true)) {
            throw new InvalidArgumentException('Please select whether this method helped (helped, partly_helped, did_not_help, or unsure).');
        }

        $changeNote = array_key_exists('follow_up_change_note', $payload) && $payload['follow_up_change_note'] !== null
            ? trim(sanitize_textarea_field((string) $payload['follow_up_change_note']))
            : null;
        if ($changeNote === '') {
            $changeNote = null;
        }

        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        $appRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
            $studentId,
            $appUid
        ), ARRAY_A);

        if (!$appRow) {
            throw new StrategySessionsConflictException(
                'Strategy application not found or not accessible.',
                'application_not_found',
                404
            );
        }

        [$rawPlannerData] = $this->planService->getRawPlannerState($studentId);

        // Validate and normalize student-owned evidence references
        $rawEvidence = is_array($payload['linked_evidence'] ?? null) ? $payload['linked_evidence'] : null;
        $normalizedEvidenceRefs = [];
        if ($rawEvidence !== null) {
            $seenEv = [];
            foreach ($rawEvidence as $evItem) {
                if (!is_array($evItem)) {
                    continue;
                }
                $evType = sanitize_key((string) ($evItem['type'] ?? ''));
                $evId = trim(sanitize_text_field((string) ($evItem['id'] ?? '')));
                if ($evType === '' || $evId === '') {
                    continue;
                }
                $evKey = $evType . ':' . $evId;
                if (isset($seenEv[$evKey])) {
                    continue;
                }
                $seenEv[$evKey] = true;
                // Strictly verify ownership of newly attached evidence
                $this->verifySingleEvidenceItem($studentId, $evType, $evId, $rawPlannerData, true);
                $normalizedEvidenceRefs[] = [
                    'type' => $evType,
                    'id'   => $evId,
                ];
            }
        } else {
            // Preserve existing linked_evidence_json if not supplied in payload
            if (!empty($appRow['linked_evidence_json'])) {
                $existingEv = json_decode((string) $appRow['linked_evidence_json'], true);
                if (is_array($existingEv)) {
                    $normalizedEvidenceRefs = $existingEv;
                }
            }
        }

        $fingerprint = hash('sha256', (string) wp_json_encode([
            'op'                    => 'save_follow_up',
            'application_uid'       => $appUid,
            'feedback_outcome'      => $outcome,
            'follow_up_change_note' => $changeNote,
            'linked_evidence'       => $normalizedEvidenceRefs,
        ]));

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matchedSession = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === (int) $appRow['session_id']) {
                $matchedSession = $s;
                break;
            }
        }

        $ledger = !empty($appRow['action_ledger_json']) ? json_decode((string) $appRow['action_ledger_json'], true) : [];
        if (!is_array($ledger)) {
            $ledger = [];
        }

        if (isset($ledger[$actionId])) {
            if (($ledger[$actionId]['fingerprint'] ?? '') !== $fingerprint) {
                throw new StrategySessionsConflictException(
                    "Action identity '{$actionId}' was already committed with different follow-up details.",
                    'action_payload_conflict',
                    409,
                    [
                        'action_id'   => $actionId,
                        'application' => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                    ]
                );
            }
            return [
                'application' => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                'is_replay'   => true,
            ];
        }

        if (array_key_exists('expected_version', $payload) && $payload['expected_version'] !== null && $payload['expected_version'] !== '') {
            $expectedVer = (int) $payload['expected_version'];
            $currentVer = (int) ($appRow['version'] ?? 1);
            if ($expectedVer !== $currentVer) {
                throw new StrategySessionsConflictException(
                    'This follow-up was updated in another tab. Please review the latest saved state.',
                    'stale_application_version',
                    409,
                    [
                        'expected_version' => $expectedVer,
                        'current_version'  => $currentVer,
                        'application'      => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                    ]
                );
            }
        }

        $this->triggerFailureCheckpointIfArmed($studentId, 'before_save_follow_up', $payload);

        $now = current_time('mysql');
        $newVersion = ((int) ($appRow['version'] ?? 1)) + 1;

        $ledger[$actionId] = [
            'op'                    => 'save_follow_up',
            'fingerprint'           => $fingerprint,
            'status'                => 'committed',
            'committed_at'          => $now,
            'version'               => $newVersion,
            'feedback_outcome'      => $outcome,
            'previous_outcome'      => $appRow['feedback_outcome'] ?? null,
        ];

        $this->wpdb->update(
            $appsTable,
            [
                'exercise_status'           => 'saved',
                'application_status'        => 'follow_up_recorded',
                'is_student_reported_trial' => 1,
                'tried_reported_at'         => $appRow['tried_reported_at'] ?: $now,
                'feedback_outcome'          => $outcome,
                'follow_up_change_note'     => $changeNote,
                'follow_up_recorded_at'     => $now,
                'linked_evidence_json'      => wp_json_encode($normalizedEvidenceRefs),
                'last_action_id'            => $actionId,
                'last_action_hash'          => $fingerprint,
                'action_ledger_json'        => wp_json_encode($ledger),
                'version'                   => $newVersion,
                'updated_at'                => $now,
            ],
            ['id' => (int) $appRow['id'], 'student_id' => $studentId]
        );

        $this->triggerFailureCheckpointIfArmed($studentId, 'after_save_follow_up_commit', $payload);

        $freshRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
            (int) $appRow['id'],
            $studentId
        ), ARRAY_A);

        return [
            'application' => $this->hydrateApplicationForClient($studentId, $freshRow ?: $appRow, $matchedSession, $rawPlannerData, false),
            'is_replay'   => false,
        ];
    }

    /**
     * Stop an active strategy application with an optional reason (Section 7).
     *
     * Rules:
     * - Moves the application to `application_status = 'stopped'` (visible in History).
     * - Never deletes linked planner tasks or erases history.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function stopApplication(int $studentId, array $payload): array
    {
        $appUid = trim(sanitize_text_field((string) ($payload['application_uid'] ?? '')));
        if ($appUid === '') {
            throw new InvalidArgumentException('application_uid is required.');
        }

        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required for idempotent stop action.');
        }

        $stoppedReason = array_key_exists('stopped_reason', $payload) && $payload['stopped_reason'] !== null
            ? trim(sanitize_textarea_field((string) $payload['stopped_reason']))
            : null;
        if ($stoppedReason === '') {
            $stoppedReason = null;
        }

        $appsTable = $this->wpdb->prefix . 'cnm_strategy_applications';
        $appRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE student_id = %d AND application_uid = %s LIMIT 1",
            $studentId,
            $appUid
        ), ARRAY_A);

        if (!$appRow) {
            throw new StrategySessionsConflictException(
                'Strategy application not found or not accessible.',
                'application_not_found',
                404
            );
        }

        $fingerprint = hash('sha256', (string) wp_json_encode([
            'op'              => 'stop_application',
            'application_uid' => $appUid,
            'stopped_reason'  => $stoppedReason,
        ]));

        $sessions = $this->loadAccessiblePublishedSessions($studentId);
        $matchedSession = null;
        foreach ($sessions as $s) {
            if ((int) $s['session_id'] === (int) $appRow['session_id']) {
                $matchedSession = $s;
                break;
            }
        }
        [$rawPlannerData] = $this->planService->getRawPlannerState($studentId);

        $ledger = !empty($appRow['action_ledger_json']) ? json_decode((string) $appRow['action_ledger_json'], true) : [];
        if (!is_array($ledger)) {
            $ledger = [];
        }

        if (isset($ledger[$actionId])) {
            if (($ledger[$actionId]['fingerprint'] ?? '') !== $fingerprint) {
                throw new StrategySessionsConflictException(
                    "Action identity '{$actionId}' was already committed with different stop details.",
                    'action_payload_conflict',
                    409,
                    ['action_id' => $actionId]
                );
            }
            return [
                'application' => $this->hydrateApplicationForClient($studentId, $appRow, $matchedSession, $rawPlannerData, false),
                'is_replay'   => true,
            ];
        }

        $now = current_time('mysql');
        $newVersion = ((int) ($appRow['version'] ?? 1)) + 1;
        $ledger[$actionId] = [
            'op'             => 'stop_application',
            'fingerprint'    => $fingerprint,
            'status'         => 'committed',
            'committed_at'   => $now,
            'version'        => $newVersion,
            'stopped_reason' => $stoppedReason,
        ];

        $this->wpdb->update(
            $appsTable,
            [
                'application_status' => 'stopped',
                'stopped_reason'     => $stoppedReason,
                'stopped_at'         => $now,
                'last_action_id'     => $actionId,
                'last_action_hash'   => $fingerprint,
                'action_ledger_json' => wp_json_encode($ledger),
                'version'            => $newVersion,
                'updated_at'         => $now,
            ],
            ['id' => (int) $appRow['id'], 'student_id' => $studentId]
        );

        $freshRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$appsTable} WHERE id = %d AND student_id = %d LIMIT 1",
            (int) $appRow['id'],
            $studentId
        ), ARRAY_A);

        return [
            'application' => $this->hydrateApplicationForClient($studentId, $freshRow ?: $appRow, $matchedSession, $rawPlannerData, false),
            'is_replay'   => false,
        ];
    }
}
