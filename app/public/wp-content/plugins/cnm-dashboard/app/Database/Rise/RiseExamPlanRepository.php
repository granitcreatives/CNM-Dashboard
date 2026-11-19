<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Rise;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * RISE Exam Plan Repository (Slice 9: Debrief, Pacing Strategy, Calm Protocol & Exam Plan)
 *
 * Persists student exam-day tactical plans, section pacing strategies, non-clinical
 * calm protocols, authored recall exercises, and REFOCUS planner handoffs in `wp_cnm_rise_exam_plans`.
 *
 * Principles:
 * 1. Fails closed (503) if canonical schema is not installed.
 * 2. Idempotent action_id replay with payload hash ledger evaluated before any mutation.
 * 3. Monotonic optimistic concurrency with `expected_revision` preventing stale writes (409).
 * 4. Strict student privacy: private reflections & calm entries are student-only; parent views redacted.
 * 5. Clean teardown in finally blocks and historical DB invariant preservation.
 */
class RiseExamPlanRepository
{
    protected wpdb $wpdb;
    protected string $table;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->table = $this->wpdb->prefix . 'cnm_rise_exam_plans';
    }

    public function assertSchema(): void
    {
        $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $this->table));
        if ($found !== $this->table) {
            throw new RuntimeException('RISE exam plan engine is unavailable: schema is not installed.', 503);
        }
    }

    public function getTableName(): string
    {
        return $this->table;
    }

    protected function withLock(string $key, callable $cb, int $timeout = 5)
    {
        $got = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        if ((int)$got !== 1) {
            throw new RuntimeException('Exam plan repository is busy. Please retry.', 409);
        }
        try {
            return $cb();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    protected function now(): int
    {
        return time();
    }

    protected function utc(int $ts): string
    {
        return gmdate('Y-m-d H:i:s', $ts);
    }

    public static function canonical($value)
    {
        if (is_array($value)) {
            $isList = array_keys($value) === range(0, count($value) - 1);
            if (!$isList) {
                ksort($value);
            }
            foreach ($value as $k => $v) {
                $value[$k] = self::canonical($v);
            }
        }
        return $value;
    }

    public static function payloadHash(string $op, array $payload): string
    {
        return hash('sha256', $op . '|' . wp_json_encode(self::canonical($payload)));
    }

    protected function ledger(array $row): array
    {
        $l = json_decode((string)($row['action_ledger_json'] ?? ''), true);
        return is_array($l) ? $l : [];
    }

    protected function findLedger(array $row, string $actionId): ?array
    {
        foreach ($this->ledger($row) as $entry) {
            if (($entry['action_id'] ?? '') === $actionId) {
                return $entry;
            }
        }
        return null;
    }

    public function validateActionId(string $actionId): string
    {
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }
        return $actionId;
    }

    // -------------------------------------------------------------------------
    // Default Plan Blueprint
    // -------------------------------------------------------------------------

    public function getDefaultLogistics(string $examType): array
    {
        return [
            ['id' => 'doc_admit_card', 'label' => 'Printed admit card with passport photograph affixed', 'checked' => false, 'category' => 'documents'],
            ['id' => 'doc_photo_id', 'label' => 'Original valid Government Photo ID (Aadhaar / Passport / School ID)', 'checked' => false, 'category' => 'documents'],
            ['id' => 'doc_photos', 'label' => 'Two passport size photographs (same as application form)', 'checked' => false, 'category' => 'documents'],
            ['id' => 'kit_pens', 'label' => 'Simple transparent ballpoint pens (blue/black)', 'checked' => false, 'category' => 'equipment'],
            ['id' => 'kit_bottle', 'label' => 'Transparent water bottle (without labels)', 'checked' => false, 'category' => 'equipment'],
            ['id' => 'travel_route', 'label' => 'Exam center route verified; arrival scheduled 90 mins prior to gate closure', 'checked' => false, 'category' => 'logistics'],
            ['id' => 'dress_code', 'label' => 'Compliant examination attire (light clothing, slippers/sandals, no metallic items)', 'checked' => false, 'category' => 'logistics'],
        ];
    }

    public function getDefaultStrategy(string $examType): array
    {
        if ($examType === 'NEET') {
            return [
                'section_order'   => ['Biology', 'Chemistry', 'Physics'],
                'time_budgets'    => [
                    'Biology'   => 45, // mins
                    'Chemistry' => 50,
                    'Physics'   => 65,
                    'Buffer'    => 20,
                ],
                'skip_threshold_seconds' => 60,
                'rules' => [
                    'Answer all direct biology memory questions first',
                    'Skip calculation-heavy physics items on first pass if no clear path after 60s',
                    'Reserve 20 minutes buffer for OMR double-check',
                ],
            ];
        }

        return [
            'section_order'   => ['Chemistry', 'Physics', 'Mathematics'],
            'time_budgets'    => [
                'Chemistry'   => 45, // mins
                'Physics'     => 60,
                'Mathematics' => 60,
                'Buffer'      => 15,
            ],
            'skip_threshold_seconds' => 90,
            'rules' => [
                'Start with Chemistry for early momentum and time banked',
                'If no clear solution formula after 90 seconds, flag and move forward',
                'Keep 15 minutes at the end strictly for flagged review questions',
            ],
        ];
    }

    public function getDefaultCalmProtocol(): array
    {
        return [
            'box_breathing' => [
                'name'         => '4-4-4-4 Box Breathing Sequence',
                'steps'        => ['Inhale slowly through nose (4s)', 'Hold lungs full (4s)', 'Exhale steadily through mouth (4s)', 'Hold empty (4s)'],
                'cycle_count'  => 4,
                'instructions' => 'Use before entering the examination center or between sections when tension rises.',
            ],
            'sensory_grounding' => [
                'name'         => '5-4-3-2-1 Sensory Grounding',
                'steps'        => [
                    '5 things you can visually see (desk, screen, scratchpad, clock, pen)',
                    '4 physical sensations you feel (feet on ground, chair support, pen grip, breath)',
                    '3 distant sounds you hear (fan, paper rustle, quiet room)',
                    '2 slow rhythmic breaths',
                    '1 deliberate intention: "One problem at a time"',
                ],
            ],
            'panic_reset' => [
                'name'         => '3-Breath Panic Trigger Protocol',
                'action'       => 'Put pen down on desk. Sit back completely against the chair. Take 3 slow diaphragmatic breaths. Re-read question text with target givens only.',
            ],
        ];
    }

    public function getDefaultRecallExercises(string $examType): array
    {
        return [
            [
                'id'          => 'rec_01',
                'subject'     => 'Physics',
                'prompt'      => 'State the Work-Energy Theorem and write the formula for kinetic energy of a rolling body.',
                'solution'    => 'Net Work Done W_net = Delta K. For rolling body: K_total = 0.5 * m * v^2 * (1 + k^2 / R^2).',
                'status'      => 'untested',
            ],
            [
                'id'          => 'rec_02',
                'subject'     => 'Chemistry',
                'prompt'      => 'What is the relation between delta G_standard and equilibrium constant K_eq?',
                'solution'    => 'delta G_standard = -2.303 * R * T * log10(K_eq).',
                'status'      => 'untested',
            ],
            [
                'id'          => 'rec_03',
                'subject'     => 'Mathematics',
                'prompt'      => 'Write the formula for integration by parts and the condition for L\'Hopital\'s rule.',
                'solution'    => 'integral u * v dx = u * integral v dx - integral (u\' * (integral v dx)) dx. L\'Hopital applies only to indeterminate forms 0/0 or infinity/infinity.',
                'status'      => 'untested',
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Reads
    // -------------------------------------------------------------------------

    public function getPlanRow(int $studentId, string $examType = 'JEE'): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE student_id = %d AND exam_type = %s LIMIT 1",
            $studentId,
            $examType
        ), ARRAY_A);
        return $row ?: null;
    }

    public function getPlanByUid(string $planUid, int $studentId): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE plan_uid = %s AND student_id = %d LIMIT 1",
            $planUid,
            $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    public function getPlanByUidAnyStudent(string $planUid): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE plan_uid = %s LIMIT 1",
            $planUid
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * In-memory default exam plan projection without performing any database insert.
     * Enforces strictly read-only behaviour on GET requests (version => 0).
     */
    public function buildDefaultPlanInMemory(int $studentId, string $examType = 'JEE'): array
    {
        $uid = 'pln_' . substr(hash('sha256', $studentId . '|' . $examType . '|default'), 0, 32);
        return [
            'id'                       => 0,
            'plan_uid'                 => $uid,
            'student_id'               => $studentId,
            'exam_type'                => $examType,
            'logistics_checklist_json' => wp_json_encode($this->getDefaultLogistics($examType)),
            'section_strategy_json'    => wp_json_encode($this->getDefaultStrategy($examType)),
            'calm_protocol_json'       => wp_json_encode($this->getDefaultCalmProtocol()),
            'recall_exercises_json'    => wp_json_encode($this->getDefaultRecallExercises($examType)),
            'linked_planner_tasks_json'=> wp_json_encode([]),
            'version'                  => 0,
            'action_id'                => 'init_' . $uid,
            'action_ledger_json'       => wp_json_encode([]),
            'is_test_fixture'          => 0,
            'created_at'               => null,
            'updated_at'               => null,
        ];
    }

    /**
     * Get or initialize the student's exam plan for the given exam type.
     */
    public function getOrCreatePlan(int $studentId, string $examType = 'JEE', bool $isFixture = false): array
    {
        $this->assertSchema();
        $row = $this->getPlanRow($studentId, $examType);
        if ($row) {
            return $row;
        }

        $uid = 'pln_' . substr(hash('sha256', $studentId . '|' . $examType . '|' . time()), 0, 32);
        $insert = [
            'plan_uid'                 => $uid,
            'student_id'              => $studentId,
            'exam_type'               => $examType,
            'logistics_checklist_json'=> wp_json_encode($this->getDefaultLogistics($examType)),
            'section_strategy_json'   => wp_json_encode($this->getDefaultStrategy($examType)),
            'calm_protocol_json'      => wp_json_encode($this->getDefaultCalmProtocol()),
            'recall_exercises_json'   => wp_json_encode($this->getDefaultRecallExercises($examType)),
            'linked_planner_tasks_json'=> wp_json_encode([]),
            'version'                 => 1,
            'action_id'               => 'init_' . $uid,
            'action_ledger_json'      => wp_json_encode([]),
            'is_test_fixture'         => $isFixture ? 1 : 0,
        ];

        $this->wpdb->insert($this->table, $insert);
        return $this->getPlanRow($studentId, $examType) ?: $insert;
    }

    /**
     * Student-safe projection with parent privacy redaction.
     * Private calm journals and student notes are withheld from parent observer views.
     */
    public function present(array $row, bool $isParentView = false): array
    {
        $rawLogistics = json_decode((string)($row['logistics_checklist_json'] ?? ''), true) ?: [];
        $rawStrategy  = json_decode((string)($row['section_strategy_json'] ?? ''), true) ?: [];

        $logisticsChecklist = [];
        $readinessChecklist = [];
        $threeRoundBudget   = ['r1' => 55, 'r2' => 85, 'r3' => 40];
        $guardrails         = ['max_guess_risk' => 'low', 'unflag_limit' => 5, 'notes' => ''];

        if (is_array($rawLogistics)) {
            if (isset($rawLogistics['checklist']) && is_array($rawLogistics['checklist'])) {
                $logisticsChecklist = $rawLogistics['checklist'];
                if (isset($rawLogistics['readiness_checklist'])) {
                    $readinessChecklist = (array) $rawLogistics['readiness_checklist'];
                }
                if (isset($rawLogistics['three_round_budget'])) {
                    $threeRoundBudget = (array) $rawLogistics['three_round_budget'];
                }
                if (isset($rawLogistics['guardrails'])) {
                    $guardrails = (array) $rawLogistics['guardrails'];
                }
            } elseif (array_is_list($rawLogistics)) {
                $logisticsChecklist = $rawLogistics;
            } else {
                $logisticsChecklist = $rawLogistics['checklist'] ?? $rawLogistics;
            }
        }

        if (is_array($rawStrategy)) {
            if (isset($rawStrategy['three_round_budget'])) {
                $threeRoundBudget = (array) $rawStrategy['three_round_budget'];
            }
            if (isset($rawStrategy['guardrails'])) {
                $guardrails = (array) $rawStrategy['guardrails'];
            }
            if (isset($rawStrategy['readiness_checklist'])) {
                $readinessChecklist = (array) $rawStrategy['readiness_checklist'];
            }
        }

        $data = [
            'plan_uid'            => (string)$row['plan_uid'],
            'student_id'          => (int)$row['student_id'],
            'exam_type'           => (string)$row['exam_type'],
            'version'             => (int)$row['version'],
            'logistics_checklist' => $logisticsChecklist,
            'readiness_checklist' => $readinessChecklist,
            'three_round_budget'  => $threeRoundBudget,
            'guardrails'          => $guardrails,
            'section_strategy'    => $rawStrategy,
            'linked_planner_tasks'=> json_decode((string)($row['linked_planner_tasks_json'] ?? ''), true) ?: [],
            'created_at'          => $row['created_at'],
            'updated_at'          => $row['updated_at'],
            'is_parent_view'      => $isParentView,
            'read_only'           => $isParentView,
        ];

        if ($isParentView) {
            // Parent view: logistics checklist & section strategy are visible as summary,
            // but calm protocol reflections and recall notes are redacted.
            $data['calm_protocol'] = [
                'name' => 'Calm & Grounding Routine (Private to Student)',
                'steps' => ['[Private to student]'],
            ];
            $data['recall_exercises'] = [];
            return $data;
        }

        $data['calm_protocol'] = json_decode((string)($row['calm_protocol_json'] ?? ''), true) ?: [];
        $data['recall_exercises'] = json_decode((string)($row['recall_exercises_json'] ?? ''), true) ?: [];

        return $data;
    }

    // -------------------------------------------------------------------------
    // Writes
    // -------------------------------------------------------------------------

    public function saveLogistics(
        int $studentId,
        string $examType,
        array $checklist,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('logistics', $checklist);

        return $this->withLock("cnm_rise_plan_{$studentId}_{$examType}", function () use (
            $studentId, $examType, $checklist, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getPlanRow($studentId, $examType);
            $isInitialCreate = false;
            if (!$row) {
                $this->getOrCreatePlan($studentId, $examType);
                $row = $this->getPlanRow($studentId, $examType);
                $isInitialCreate = true;
            }

            // Replay check
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different logistics payload.', 409);
                }
                return ['plan' => $row, 'idempotent_replay' => true];
            }

            // Revision check
            if ($expectedRevision !== null) {
                if ($isInitialCreate) {
                    if ($expectedRevision !== 0 && $expectedRevision !== (int)$row['version']) {
                        throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
                    }
                } else {
                    if ($expectedRevision !== (int)$row['version']) {
                        throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
                    }
                }
            }

            $now = $this->now();
            $newVersion = ($isInitialCreate && $expectedRevision === 0) ? 1 : ((int)$row['version'] + 1);
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'logistics', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'logistics_checklist_json' => wp_json_encode($checklist),
                'version'                  => $newVersion,
                'action_id'                => $actionId,
                'action_ledger_json'       => wp_json_encode($ledger),
            ], [
                'id' => (int)$row['id'],
            ]);

            return [
                'plan'              => $this->getPlanRow($studentId, $examType),
                'idempotent_replay' => false,
            ];
        });
    }

    public function saveTacticalState(
        int $studentId,
        string $examType,
        array $tacticalData,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('tactical_state', $tacticalData);

        return $this->withLock("cnm_rise_plan_{$studentId}_{$examType}", function () use (
            $studentId, $examType, $tacticalData, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getPlanRow($studentId, $examType);
            $isInitialCreate = false;
            if (!$row) {
                $this->getOrCreatePlan($studentId, $examType);
                $row = $this->getPlanRow($studentId, $examType);
                $isInitialCreate = true;
            }

            // Replay check
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different tactical payload.', 409);
                }
                return ['plan' => $row, 'idempotent_replay' => true];
            }

            // Revision check
            if ($expectedRevision !== null) {
                if ($isInitialCreate) {
                    if ($expectedRevision !== 0 && $expectedRevision !== (int)$row['version']) {
                        throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
                    }
                } else {
                    if ($expectedRevision !== (int)$row['version']) {
                        throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
                    }
                }
            }

            $rawStrategy = json_decode((string)($row['section_strategy_json'] ?? ''), true) ?: [];

            if (isset($tacticalData['three_round_budget'])) {
                $rawStrategy['three_round_budget'] = $tacticalData['three_round_budget'];
            }
            if (isset($tacticalData['guardrails'])) {
                $rawStrategy['guardrails'] = $tacticalData['guardrails'];
            }
            if (isset($tacticalData['readiness_checklist'])) {
                $rawStrategy['readiness_checklist'] = $tacticalData['readiness_checklist'];
            }

            $now = $this->now();
            $newVersion = ($isInitialCreate && $expectedRevision === 0) ? 1 : ((int)$row['version'] + 1);
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'tactical_state', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'section_strategy_json'    => wp_json_encode($rawStrategy),
                'version'                  => $newVersion,
                'action_id'                => $actionId,
                'action_ledger_json'       => wp_json_encode($ledger),
            ], [
                'id' => (int)$row['id'],
            ]);

            return [
                'plan'              => $this->getPlanRow($studentId, $examType),
                'idempotent_replay' => false,
            ];
        });
    }

    public function saveSectionStrategy(
        int $studentId,
        string $examType,
        array $strategy,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('strategy', $strategy);

        return $this->withLock("cnm_rise_plan_{$studentId}_{$examType}", function () use (
            $studentId, $examType, $strategy, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getOrCreatePlan($studentId, $examType);

            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different strategy payload.', 409);
                }
                return ['plan' => $row, 'idempotent_replay' => true];
            }

            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
            }

            $now = $this->now();
            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'strategy', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'section_strategy_json' => wp_json_encode($strategy),
                'version'               => $newVersion,
                'action_id'             => $actionId,
                'action_ledger_json'    => wp_json_encode($ledger),
            ], [
                'id' => (int)$row['id'],
            ]);

            return [
                'plan'              => $this->getPlanRow($studentId, $examType),
                'idempotent_replay' => false,
            ];
        });
    }

    public function saveCalmProtocol(
        int $studentId,
        string $examType,
        array $calm,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('calm', $calm);

        return $this->withLock("cnm_rise_plan_{$studentId}_{$examType}", function () use (
            $studentId, $examType, $calm, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getOrCreatePlan($studentId, $examType);

            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different calm payload.', 409);
                }
                return ['plan' => $row, 'idempotent_replay' => true];
            }

            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
            }

            $now = $this->now();
            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'calm', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'calm_protocol_json' => wp_json_encode($calm),
                'version'            => $newVersion,
                'action_id'          => $actionId,
                'action_ledger_json' => wp_json_encode($ledger),
            ], [
                'id' => (int)$row['id'],
            ]);

            return [
                'plan'              => $this->getPlanRow($studentId, $examType),
                'idempotent_replay' => false,
            ];
        });
    }

    public function saveRecallExercises(
        int $studentId,
        string $examType,
        array $exercises,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('recall', $exercises);

        return $this->withLock("cnm_rise_plan_{$studentId}_{$examType}", function () use (
            $studentId, $examType, $exercises, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getOrCreatePlan($studentId, $examType);

            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different recall payload.', 409);
                }
                return ['plan' => $row, 'idempotent_replay' => true];
            }

            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
            }

            $now = $this->now();
            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'recall', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'recall_exercises_json' => wp_json_encode($exercises),
                'version'               => $newVersion,
                'action_id'             => $actionId,
                'action_ledger_json'    => wp_json_encode($ledger),
            ], [
                'id' => (int)$row['id'],
            ]);

            return [
                'plan'              => $this->getPlanRow($studentId, $examType),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Link an action or follow-up task into REFOCUS planner.
     */
    public function handoffToPlanner(
        int $studentId,
        string $examType,
        array $task,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('planner_handoff', $task);

        return $this->withLock("cnm_rise_plan_{$studentId}_{$examType}", function () use (
            $studentId, $examType, $task, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getOrCreatePlan($studentId, $examType);

            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different planner task.', 409);
                }
                return ['plan' => $row, 'idempotent_replay' => true];
            }

            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale exam plan revision. Please reload.', 409);
            }

            $tasks = json_decode((string)($row['linked_planner_tasks_json'] ?? ''), true) ?: [];
            $taskItem = [
                'task_id'      => 'tsk_' . substr(hash('sha256', $actionId . '_' . time()), 0, 16),
                'title'        => sanitize_text_field((string)($task['title'] ?? 'Exam Rehearsal Action Item')),
                'target_date'  => sanitize_text_field((string)($task['target_date'] ?? date('Y-m-d'))),
                'focus_area'   => sanitize_text_field((string)($task['focus_area'] ?? 'General Exam Prep')),
                'created_at'   => $this->utc($this->now()),
            ];
            $tasks[] = $taskItem;

            $now = $this->now();
            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'planner_handoff', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'linked_planner_tasks_json' => wp_json_encode($tasks),
                'version'                   => $newVersion,
                'action_id'                 => $actionId,
                'action_ledger_json'        => wp_json_encode($ledger),
            ], [
                'id' => (int)$row['id'],
            ]);

            return [
                'plan'              => $this->getPlanRow($studentId, $examType),
                'task'              => $taskItem,
                'idempotent_replay' => false,
            ];
        });
    }

    public function deletePlansForStudent(int $studentId): int
    {
        return (int)$this->wpdb->query($this->wpdb->prepare(
            "DELETE FROM {$this->table} WHERE student_id = %d",
            $studentId
        ));
    }
}
