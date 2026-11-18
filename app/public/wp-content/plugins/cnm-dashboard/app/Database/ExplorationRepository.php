<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * Exploration Repository
 *
 * Manages the Predict → Explore → Explain → Compare (or explicit Skip) interactive student learning lifecycle:
 * 1. Explicit Content Binding: Resolves only explicitly configured, published lesson explorations
 *    (or admin preview when requested) through CourseRepository lesson metadata.
 * 2. Predict: Records the student's initial prediction choice before unlocking the exploration model
 *    and outcome readouts. Preserves the locked prediction immutably across model adjustments and resets.
 * 3. Explore: Provides interactive physics simulation state (Moment of Inertia I = sum(m * r^2)),
 *    holding authored constant parameters (m1 = m2 = 1.00 kg) strictly server-owned, enforcing
 *    monotonic client sequence ordering, and preventing completion downgrades.
 * 4. Explain & Compare: Saves the student's own explanation, reveals authored key points and comparison
 *    options only after explanation confirmation, and records self-comparison or explicit skip.
 * 5. Idempotency & Concurrency: Coordinates mutations under a student+lesson named lock with operation
 *    receipts (action_id), replaying identical requests safely and rejecting conflicting payloads (409).
 */
class ExplorationRepository {
    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected EntitlementRepository $entRepo;

    protected string $tableToolStates;
    protected string $tableLessons;
    protected string $tableCourses;

    public function __construct(
        ?CourseRepository $courseRepo = null,
        ?EntitlementRepository $entRepo = null,
        ?wpdb $wpdb = null
    ) {
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $container = \CNM\Dashboard\App\Container::getInstance();

        $this->courseRepo = $courseRepo ?? $container->make(CourseRepository::class);
        $this->entRepo = $entRepo ?? $container->make(EntitlementRepository::class);

        $this->tableToolStates = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $this->tableLessons    = $this->wpdb->prefix . 'cnm_course_lessons';
        $this->tableCourses    = $this->wpdb->prefix . 'cnm_courses';
    }

    /**
     * Coordinate exploration mutations under a student-and-lesson scoped named lock.
     *
     * @param int      $studentId
     * @param int      $lessonId
     * @param callable $callback
     * @param int      $timeoutSeconds
     * @return mixed
     */
    protected function withLock(int $studentId, int $lessonId, callable $callback, int $timeoutSeconds = 5) {
        $lockKey = "cnm_exp_lock_{$studentId}_{$lessonId}";
        $acquired = $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockKey, $timeoutSeconds));
        if ($acquired !== '1' && $acquired !== 1) {
            throw new RuntimeException("Exploration lock busy for student #{$studentId} on lesson #{$lessonId}.", 409);
        }
        try {
            return $callback();
        } finally {
            $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        }
    }

    /**
     * Resolve the explicitly bound, published exploration specification for a lesson.
     * Returns null when the lesson/course does not exist, is unpublished (unless $allowAdminPreview),
     * or has no published exploration binding configured in lesson metadata.
     */
    public function getExplorationSpecForLesson(int $lessonId, bool $allowAdminPreview = false): ?array {
        if ($lessonId <= 0) {
            return null;
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson || ($lesson->status !== 'published' && !$allowAdminPreview)) {
            return null;
        }

        $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        if (!$course || ($course->status !== 'published' && !$allowAdminPreview)) {
            return null;
        }

        $config = $this->courseRepo->getValidatedLessonExplorationConfig($lessonId, null, $allowAdminPreview);
        if (!$config) {
            return null;
        }

        $base = $this->getCanonicalMomentOfInertiaSpec($lessonId);
        if (!empty($config['title'])) {
            $base['title'] = (string) $config['title'];
        }
        if (!empty($config['subtitle'])) {
            $base['topic_title'] = (string) $config['subtitle'];
        }
        if (!empty($config['predict_prompt'])) {
            $base['prediction_prompt'] = (string) $config['predict_prompt'];
        }
        if (isset($config['return_timestamp_seconds'])) {
            $base['return_timestamp_seconds'] = (int) $config['return_timestamp_seconds'];
        }
        if (!empty($config['return_timestamp_label'])) {
            $base['return_timestamp_label'] = (string) $config['return_timestamp_label'];
        }
        $base['status'] = (string) ($config['status'] ?? 'published');

        return $base;
    }

    /**
     * Get the authored exploration specification for a lesson if explicitly bound and published.
     *
     * @param int  $lessonId
     * @param bool $allowAdminPreview
     * @return array|null
     */
    public function getAuthoredExplorationSpec(int $lessonId, bool $allowAdminPreview = false): ?array {
        return $this->getExplorationSpecForLesson($lessonId, $allowAdminPreview);
    }

    /**
     * Canonical Moment of Inertia template specification.
     */
    public function getCanonicalMomentOfInertiaSpec(int $lessonId = 0): array {
        return [
            'exploration_id'           => 'moment_of_inertia_point_masses',
            'lesson_id'                => $lessonId,
            'topic_title'              => 'Rotational Dynamics · Moment of Inertia',
            'title'                    => 'Predict & Explore: Moment of Inertia of Point Masses',
            'model_type'               => 'two_point_masses',
            'formula_latex'            => 'I = \sum m_i r_i^2 = 2 m r^2',
            'return_timestamp_seconds' => 120,
            'return_timestamp_label'   => '02:00',
            'quantities_held_constant' => [
                'Point masses: m₁ = m₂ = 1.00 kg (held constant)',
                'Rotation axis: Fixed perpendicularly at the center (x = 0)',
                'Connecting rod: Massless rigid rod',
            ],
            'constant_parameters'      => [
                'm1_kg' => 1.00,
                'm2_kg' => 1.00,
                'axis'  => 'perpendicular_center',
            ],
            'variable_parameter'       => [
                'name'    => 'distance_r',
                'label'   => 'Distance r from rotation axis',
                'unit'    => 'm',
                'min'     => 0.20,
                'max'     => 2.00,
                'step'    => 0.05,
                'default' => 0.50,
            ],
            'prediction_prompt'        => 'If the distance r of two 1 kg point masses from the rotation axis is doubled from 0.50 m to 1.00 m, how will the total moment of inertia I change?',
            'prediction_options'       => [
                [
                    'id'   => 'A',
                    'text' => 'It doubles (2×)',
                ],
                [
                    'id'   => 'B',
                    'text' => 'It quadruples (4×)',
                ],
                [
                    'id'   => 'C',
                    'text' => 'It increases by √2 (≈ 1.41×)',
                ],
                [
                    'id'   => 'D',
                    'text' => 'It remains unchanged (1×)',
                ],
            ],
            'authored_key_points'      => [
                [
                    'point_id' => 1,
                    'title'    => 'Quadratic Distance Dependence',
                    'detail'   => 'The moment of inertia of each point mass is proportional to the square of its perpendicular distance from the axis: I = m · r².',
                ],
                [
                    'point_id' => 2,
                    'title'    => 'Quadrupling Factor (2² = 4)',
                    'detail'   => 'When distance r is doubled (2r), the squared term becomes (2r)² = 4r², quadrupling the contribution of both masses from 0.50 kg·m² to 2.00 kg·m².',
                ],
                [
                    'point_id' => 3,
                    'title'    => 'Physical Significance of Mass Distribution',
                    'detail'   => 'Mass distributed further from the rotation axis has much higher rotational inertia, requiring four times the torque to produce the same angular acceleration.',
                ],
            ],
            'comparison_choices'       => [
                [
                    'id'    => 'captured_core',
                    'label' => 'My explanation captured the quadratic r² relationship (4× increase)',
                ],
                [
                    'id'    => 'partially_captured',
                    'label' => 'I noted that inertia increases with distance, but missed the square factor',
                ],
                [
                    'id'    => 'needed_key_points',
                    'label' => 'I needed the authored explanation to understand why it quadruples',
                ],
            ],
        ];
    }

    /**
     * Calculate moment of inertia for the two point-mass model using the server-authored mass.
     *
     * @param float $r Distance in meters.
     * @param float $m Server-authored mass in kg per point mass (strictly 1.00 kg).
     * @return array
     */
    public static function computeMomentOfInertia(float $r, float $m = 1.00): array {
        $authoredMass = 1.00;
        $clampedR = max(0.20, min(2.00, $r));
        $inertia = round(2.0 * $authoredMass * ($clampedR * $clampedR), 4);
        return [
            'r_m'               => round($clampedR, 2),
            'm_kg'              => round($authoredMass, 2),
            'total_inertia'     => $inertia,
            'unit'              => 'kg·m²',
            'formatted_inertia' => number_format($inertia, 2),
            'breakdown'         => sprintf('I = 2 · (%.2f kg) · (%.2f m)² = %.2f kg·m²', $authoredMass, $clampedR, $inertia),
        ];
    }

    /**
     * Format and normalize exploration state with nested and flattened convenience keys.
     */
    protected function formatState(array $decoded, array $row = []): array {
        $prediction  = $decoded['prediction'] ?? null;
        $model       = $decoded['exploration_model'] ?? $this->getDefaultModelState();
        $explanation = $decoded['explanation'] ?? null;
        $reflection  = $decoded['reflection'] ?? null;
        $step        = $decoded['step'] ?? 'predict';

        // Strip any legacy graded flag from prediction
        if (is_array($prediction) && array_key_exists('is_correct', $prediction)) {
            unset($prediction['is_correct']);
        }

        $isPredLocked = !empty($prediction['is_locked']) || !empty($prediction['choice_id']);
        $predChoice   = $prediction['choice_id'] ?? null;
        $distR        = isset($model['r_m']) ? (float) $model['r_m'] : 0.50;
        $compI        = $isPredLocked ? (isset($model['total_inertia']) ? (float) $model['total_inertia'] : 0.50) : null;
        $studentExp   = $explanation['explanation_text'] ?? ($explanation['text'] ?? null);
        $keyPointsRev = !empty($explanation['key_points_revealed']) || ($studentExp !== null && trim((string) $studentExp) !== '');
        $compChoice   = $reflection['choice_id'] ?? ($reflection['comparison_choice'] ?? null);
        $skipped      = !empty($reflection['is_skipped']) || !empty($reflection['skipped']);
        $isCompleted  = ($step === 'completed');
        $clientSeqVal = (int) ($model['client_seq'] ?? 0);
        $isExplainUnlocked = in_array($step, ['explain', 'completed'], true)
            || !empty($model['explain_unlocked'])
            || !empty($decoded['explain_unlocked'])
            || $keyPointsRev
            || $isCompleted;

        if (!$isPredLocked && is_array($model)) {
            $model['total_inertia'] = null;
            unset($model['breakdown'], $model['formatted_inertia']);
        }

        return [
            'has_state'           => true,
            'prediction'          => $prediction,
            'exploration_model'   => $model,
            'explanation'         => $explanation,
            'reflection'          => $reflection,
            'step'                => $step,
            'status'              => $row['status'] ?? ($isCompleted ? 'completed' : 'in_progress'),
            'version'             => (int) ($decoded['version'] ?? 1),
            'client_seq'          => $clientSeqVal,
            'last_client_seq'     => $clientSeqVal,
            // Flat convenience keys
            'prediction_locked'   => $isPredLocked,
            'prediction_choice'   => $predChoice,
            'model_unlocked'      => $isPredLocked,
            'explain_unlocked'    => $isExplainUnlocked,
            'outcome_withheld'    => !$isPredLocked,
            'distance_r'          => $distR,
            'mass'                => isset($model['constant_m_kg']) ? (float) $model['constant_m_kg'] : 1.00,
            'computed_i'          => $compI,
            'total_inertia'       => $compI,
            'breakdown'           => $isPredLocked ? ($model['breakdown'] ?? null) : null,
            'student_explanation' => $studentExp,
            'key_points_revealed' => $keyPointsRev,
            'comparison_choice'   => $compChoice,
            'reflection_skipped'  => $skipped,
            'is_completed'        => $isCompleted,
            'understanding'       => isset($decoded['understanding']) && is_array($decoded['understanding']) ? $decoded['understanding'] : null,
            'understanding_state' => isset($decoded['understanding']['state']) && is_string($decoded['understanding']['state'])
                ? $decoded['understanding']['state']
                : (($compChoice === 'partially_captured' || $compChoice === 'needed_key_points') ? 'still_unclear' : ($compChoice === 'captured_core' ? 'clear_to_me' : null)),
            'created_at'          => $row['created_at'] ?? null,
            'updated_at'          => $row['updated_at'] ?? null,
        ];
    }

    /**
     * Project a client-safe exploration specification and state payload that:
     * - Withholds computed outcome before prediction is confirmed.
     * - Withholds authored key points and answer-bearing comparison choices before explanation is confirmed.
     * - Redacts private student text when $isParent is true.
     */
    public function getClientSafeExplorationPayload(
        int $studentId,
        int $lessonId,
        bool $isParent = false,
        bool $allowAdminPreview = false,
        ?string $reconcileActionId = null
    ): ?array {
        $spec = $this->getExplorationSpecForLesson($lessonId, $allowAdminPreview);
        if (!$spec) {
            return null;
        }

        $raw = $this->getRawToolStateRow($studentId, $lessonId);
        $decoded = ($raw && !empty($raw['data'])) ? json_decode((string) $raw['data'], true) : null;
        $state = is_array($decoded) ? $this->formatState($decoded, $raw) : $this->getEmptyState();

        if ($isParent) {
            $state = $this->redactForParent($state);
        }

        $safeSpec = $spec;
        if (empty($state['key_points_revealed'])) {
            unset($safeSpec['authored_key_points'], $safeSpec['comparison_choices']);
            $safeSpec['key_points_withheld'] = true;
            $safeSpec['comparison_withheld'] = true;
        } else {
            $safeSpec['key_points_withheld'] = false;
            $safeSpec['comparison_withheld'] = false;
            $state['authored_key_points'] = $spec['authored_key_points'];
            $state['comparison_choices'] = $spec['comparison_choices'];
        }

        $reconciledAction = null;
        if (!$isParent && $reconcileActionId !== null && trim($reconcileActionId) !== '' && is_array($decoded)) {
            $receipts = $decoded['action_receipts'] ?? [];
            $aid = trim($reconcileActionId);
            if (isset($receipts[$aid]) && is_array($receipts[$aid])) {
                $reconciledAction = [
                    'action_id'    => $aid,
                    'reconciled'   => true,
                    'found'        => true,
                    'status'       => 'committed',
                    'operation'    => $receipts[$aid]['operation'] ?? null,
                    'completed_at' => $receipts[$aid]['completed_at'] ?? null,
                ];
            } else {
                $reconciledAction = [
                    'action_id'  => $aid,
                    'reconciled' => false,
                    'found'      => false,
                    'status'     => 'not_found',
                ];
            }
        }

        return [
            'spec'              => $safeSpec,
            'state'             => $state,
            'reconciled_action' => $reconciledAction,
            'reconciled'        => $reconciledAction,
        ];
    }

    /**
     * Read raw tool state row from wp_cnm_universal_tool_states.
     */
    protected function getRawToolStateRow(int $studentId, int $lessonId): ?array {
        if ($studentId <= 0 || $lessonId <= 0) {
            return null;
        }
        $toolType = 'reconnect_explorations';
        $toolKey  = 'lesson_' . $lessonId;
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, student_id, tool_type, tool_key, status, progress, data, created_at, updated_at
             FROM {$this->tableToolStates}
             WHERE student_id = %d AND tool_type = %s AND tool_key = %s
             LIMIT 1",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Database error reading lesson state: ' . $this->wpdb->last_error);
        }
        return $row ?: null;
    }

    /**
     * Read exploration state from wp_cnm_universal_tool_states for a student and lesson.
     *
     * @param int $studentId
     * @param int $lessonId
     * @return array
     */
    public function getExplorationState(int $studentId, int $lessonId): array {
        $row = $this->getRawToolStateRow($studentId, $lessonId);
        if (!$row) {
            return $this->getEmptyState();
        }

        $decoded = json_decode((string) ($row['data'] ?? ''), true);
        if (!is_array($decoded)) {
            return $this->getEmptyState();
        }

        return $this->formatState($decoded, $row);
    }

    /**
     * Validate and check idempotency receipt for an operation action_id.
     * Returns ['replay' => true] if identical operation/payload was already committed,
     * throws RuntimeException(409) if action_id was used with a different operation or payload.
     */
    protected function checkActionReceipt(array $decoded, ?string $actionId, string $operation, array $normalizedPayload): bool {
        if ($actionId === null || trim($actionId) === '') {
            return false;
        }
        $actionId = trim($actionId);
        $receipts = is_array($decoded['action_receipts'] ?? null) ? $decoded['action_receipts'] : [];
        if (!isset($receipts[$actionId])) {
            return false;
        }
        $existing = $receipts[$actionId];
        if (($existing['operation'] ?? '') !== $operation || ($existing['payload'] ?? []) !== $normalizedPayload) {
            throw new RuntimeException("Action conflict: action_id '{$actionId}' was already used with a different payload or operation.", 409);
        }
        return true;
    }

    protected function recordActionReceipt(array &$data, ?string $actionId, string $operation, array $normalizedPayload, string $now): void {
        if ($actionId === null || trim($actionId) === '') {
            return;
        }
        $actionId = trim($actionId);
        if (!isset($data['action_receipts']) || !is_array($data['action_receipts'])) {
            $data['action_receipts'] = [];
        }
        $data['action_receipts'][$actionId] = [
            'operation'    => $operation,
            'payload'      => $normalizedPayload,
            'version'      => (int) ($data['version'] ?? 0),
            'completed_at' => $now,
        ];
    }

    /**
     * Strip all private student free-text fields from a stored receipt payload
     * before returning reconciliation metadata to any client.
     */
    protected function sanitizeReceiptPayloadForClient(string $operation, $payload): array {
        if (!is_array($payload)) {
            return [];
        }
        if ($operation === 'understanding') {
            $st = isset($payload['state']) && is_string($payload['state']) ? strtolower(trim($payload['state'])) : '';
            return in_array($st, ['still_unclear', 'clear_to_me'], true) ? ['state' => $st] : [];
        }
        if ($operation === 'reflect') {
            $choice = isset($payload['choice_id']) && is_string($payload['choice_id']) ? trim($payload['choice_id']) : '';
            $skipped = !empty($payload['is_skipped']);
            $derivedState = null;
            if (!$skipped) {
                if ($choice === 'captured_core') {
                    $derivedState = 'clear_to_me';
                } elseif (in_array($choice, ['partially_captured', 'needed_key_points'], true)) {
                    $derivedState = 'still_unclear';
                }
            }
            return [
                'choice_id'  => $choice,
                'is_skipped' => $skipped,
                'state'      => $derivedState,
            ];
        }
        return [];
    }

    /**
     * Require that the lesson has an explicitly bound, published exploration.
     */
    protected function requirePublishedExplorationSpec(int $lessonId): array {
        $spec = $this->getExplorationSpecForLesson($lessonId, false);
        if (!$spec) {
            throw new RuntimeException("No published exploration is configured for lesson #{$lessonId}.", 404);
        }
        return $spec;
    }

    /**
     * Save student's initial prediction choice.
     * Unlocks the exploration model while preserving the choice immutably.
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param string      $choiceId Prediction choice e.g. 'A', 'B', 'C', 'D'
     * @param string|null $reasoning Optional student note/reasoning
     * @param string|null $actionId Idempotency key
     * @return array
     */
    public function recordPrediction(
        int $studentId,
        int $lessonId,
        string $choiceId,
        ?string $reasoning = null,
        ?string $actionId = null
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Invalid student or lesson ID.');
        }

        $spec = $this->requirePublishedExplorationSpec($lessonId);

        $choiceId = strtoupper(trim($choiceId));
        if (!in_array($choiceId, ['A', 'B', 'C', 'D'], true)) {
            throw new InvalidArgumentException("Invalid prediction choice '{$choiceId}'. Allowed choices are A, B, C, D.");
        }

        $cleanReasoning = trim((string) $reasoning);
        $cleanActionId = ($actionId !== null && trim($actionId) !== '') ? trim($actionId) : null;
        $normPayload = [
            'choice_id' => $choiceId,
            'reasoning' => $cleanReasoning,
        ];

        return $this->withLock($studentId, $lessonId, function () use ($studentId, $lessonId, $spec, $choiceId, $cleanReasoning, $cleanActionId, $normPayload) {
            $rawRow = $this->getRawToolStateRow($studentId, $lessonId);
            $decoded = ($rawRow && !empty($rawRow['data'])) ? (json_decode((string) $rawRow['data'], true) ?: []) : [];
            $currentState = !empty($decoded) ? $this->formatState($decoded, $rawRow ?? []) : $this->getEmptyState();

            if ($this->checkActionReceipt($decoded, $cleanActionId, 'predict', $normPayload)) {
                return array_merge([
                    'success'           => true,
                    'idempotent_replay' => true,
                    'action_id'         => $cleanActionId,
                    'message'           => 'Prediction confirmed (idempotent replay).',
                ], $this->getExplorationState($studentId, $lessonId));
            }

            $existingPrediction = $currentState['prediction'] ?? null;
            if ($existingPrediction && !empty($existingPrediction['choice_id'])) {
                $lockedChoice = strtoupper((string) $existingPrediction['choice_id']);
                if ($lockedChoice !== $choiceId) {
                    throw new RuntimeException("Prediction is already locked to '{$lockedChoice}' and cannot be changed.", 409);
                }
                return array_merge([
                    'success'           => true,
                    'idempotent_replay' => true,
                    'action_id'         => $cleanActionId ?? ($existingPrediction['action_id'] ?? null),
                    'message'           => 'Prediction confirmed (immutable).',
                ], $currentState);
            }

            $choiceMap = [];
            foreach ($spec['prediction_options'] as $opt) {
                $choiceMap[$opt['id']] = $opt['text'];
            }

            $now = current_time('mysql');
            $effectiveActionId = $cleanActionId ?? ('pred_' . wp_generate_uuid4());
            $predictionData = [
                'choice_id'    => $choiceId,
                'choice_text'  => $choiceMap[$choiceId] ?? '',
                'reasoning'    => $cleanReasoning,
                'action_id'    => $effectiveActionId,
                'is_locked'    => true,
                'predicted_at' => $now,
            ];

            $modelState = $decoded['exploration_model'] ?? $this->getDefaultModelState();
            $step = in_array($currentState['step'], ['explain', 'completed'], true) ? $currentState['step'] : 'explore';

            $data = [
                'version'           => ($currentState['version'] ?? 0) + 1,
                'step'              => $step,
                'prediction'        => $predictionData,
                'exploration_model' => $modelState,
                'explanation'       => $decoded['explanation'] ?? null,
                'reflection'        => $decoded['reflection'] ?? null,
                'understanding'     => $decoded['understanding'] ?? null,
                'action_receipts'   => $decoded['action_receipts'] ?? [],
            ];
            $this->recordActionReceipt($data, $effectiveActionId, 'predict', $normPayload, $now);

            $dbStatus = ($step === 'completed') ? 'completed' : 'in_progress';
            $dbProgress = ($step === 'completed') ? 100 : (($step === 'explain') ? 85 : 50);

            $this->persistState($studentId, $lessonId, $data, $dbStatus, $dbProgress);

            return array_merge([
                'success'           => true,
                'idempotent_replay' => false,
                'action_id'         => $effectiveActionId,
                'message'           => 'Prediction saved. Exploration model unlocked.',
            ], $this->getExplorationState($studentId, $lessonId));
        });
    }

    /**
     * Save student exploration model state (distance r, computed I).
     * Modifying or resetting the model preserves the student's prediction, uses strictly server-authored
     * constant mass (1.00 kg), enforces monotonic client_seq, and never downgrades completion.
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param float       $distanceR
     * @param float       $mass Ignored if client-supplied; server strictly uses authored 1.00 kg mass.
     * @param bool        $isReset Whether this is an explicit reset action
     * @param string|null $actionId Optional operation ID for idempotency
     * @param int|null    $clientSeq Optional monotonic client sequence number
     * @param bool        $continueToExplain Whether the student explicitly continued from Explore to Explain
     * @return array
     */
    public function updateExplorationModel(
        int $studentId,
        int $lessonId,
        ?float $distanceR = null,
        float $mass = 1.00,
        bool $isReset = false,
        ?string $actionId = null,
        ?int $clientSeq = null,
        bool $continueToExplain = false
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Invalid student or lesson ID.');
        }

        $spec = $this->requirePublishedExplorationSpec($lessonId);
        $authoredMass = (float) ($spec['constant_parameters']['m1_kg'] ?? 1.00);
        $hasExplicitDistance = ($distanceR !== null) || $isReset;
        $requestedR = $isReset
            ? 0.50
            : ($distanceR !== null ? round(max(0.20, min(2.00, $distanceR)), 2) : null);

        $cleanActionId = ($actionId !== null && trim($actionId) !== '') ? trim($actionId) : null;
        $receiptOp = $continueToExplain ? 'continue_explain' : 'explore';
        $normPayload = [
            'r_m'      => $requestedR,
            'is_reset' => $isReset,
        ];
        if ($continueToExplain) {
            $normPayload['continue_to_explain'] = true;
        }

        return $this->withLock($studentId, $lessonId, function () use (
            $studentId,
            $lessonId,
            $hasExplicitDistance,
            $requestedR,
            $authoredMass,
            $isReset,
            $cleanActionId,
            $clientSeq,
            $continueToExplain,
            $receiptOp,
            $normPayload
        ) {
            $rawRow = $this->getRawToolStateRow($studentId, $lessonId);
            $decoded = ($rawRow && !empty($rawRow['data'])) ? (json_decode((string) $rawRow['data'], true) ?: []) : [];
            $currentState = !empty($decoded) ? $this->formatState($decoded, $rawRow ?? []) : $this->getEmptyState();

            if ($this->checkActionReceipt($decoded, $cleanActionId, $receiptOp, $normPayload)) {
                return array_merge([
                    'success'                  => true,
                    'idempotent_replay'        => true,
                    'applied'                  => true,
                    'stale_ignored'            => false,
                    'ignored_stale'            => false,
                    'stale_adjustment_ignored' => false,
                    'action_id'                => $cleanActionId,
                    'message'                  => $continueToExplain
                        ? 'Explore-to-Explain transition confirmed (idempotent replay).'
                        : ($isReset ? 'Model reset confirmed (idempotent replay).' : 'Exploration updated (idempotent replay).'),
                ], $this->getExplorationState($studentId, $lessonId));
            }

            if (empty($currentState['prediction_locked']) || empty($decoded['prediction']['choice_id'])) {
                throw new RuntimeException('Step order violation: Cannot explore model before locking in an initial prediction.', 409);
            }

            $prevModel = is_array($decoded['exploration_model'] ?? null) ? $decoded['exploration_model'] : [];
            $prevSeq = (int) ($prevModel['client_seq'] ?? 0);
            $savedR = isset($prevModel['r_m']) ? round((float) $prevModel['r_m'], 2) : 0.50;

            // Prevent delayed/out-of-order or stale duplicate-sequence model updates from overwriting newer model state
            if (!$continueToExplain && $clientSeq !== null && ($clientSeq <= 0 || ($prevSeq > 0 && $clientSeq <= $prevSeq))) {
                return array_merge([
                    'success'                  => true,
                    'idempotent_replay'        => false,
                    'applied'                  => false,
                    'stale_ignored'            => true,
                    'ignored_stale'            => true,
                    'stale_adjustment_ignored' => false,
                    'action_id'                => $prevModel['action_id'] ?? null,
                    'ignored_action_id'        => $cleanActionId,
                    'message'                  => 'Ignored stale model update with sequence older than or equal to current authoritative sequence.',
                ], $currentState);
            }

            $staleAdjustmentIgnored = false;
            if ($continueToExplain) {
                if (!$hasExplicitDistance || $requestedR === null) {
                    $effectiveR = $savedR;
                    $nextSeq = $prevSeq;
                } elseif ($clientSeq === null || ($prevSeq > 0 && $clientSeq <= $prevSeq) || $clientSeq <= 0) {
                    // Continue was sent without a newer sequence: preserve authoritative saved model distance
                    $effectiveR = $savedR;
                    $nextSeq = $prevSeq;
                    $staleAdjustmentIgnored = ($requestedR !== $savedR);
                } else {
                    // Continue also includes a valid newer local adjustment (clientSeq > prevSeq)
                    $effectiveR = $requestedR;
                    $nextSeq = $clientSeq;
                }
            } else {
                $effectiveR = $requestedR !== null ? $requestedR : $savedR;
                $nextSeq = ($clientSeq !== null && $clientSeq > $prevSeq) ? $clientSeq : ($prevSeq + 1);
            }

            $computed = self::computeMomentOfInertia($effectiveR, $authoredMass);
            $now = current_time('mysql');
            $resetCount = (int) ($prevModel['reset_count'] ?? 0) + ($isReset ? 1 : 0);
            $effectiveActionId = $cleanActionId ?? (($continueToExplain ? 'exp_cont_' : 'exp_mod_') . wp_generate_uuid4());

            $currentStep = (string) ($currentState['step'] ?? 'explore');
            $wasExplainUnlocked = !empty($currentState['explain_unlocked'])
                || !empty($prevModel['explain_unlocked'])
                || !empty($decoded['explain_unlocked'])
                || in_array($currentStep, ['explain', 'completed'], true);
            $explainUnlocked = $wasExplainUnlocked || $continueToExplain;

            $modelData = [
                'r_m'               => $computed['r_m'],
                'total_inertia'     => $computed['total_inertia'],
                'formatted_inertia' => $computed['formatted_inertia'],
                'breakdown'         => $computed['breakdown'],
                'unit_r'            => 'm',
                'unit_I'            => 'kg·m²',
                'constant_m_kg'     => $authoredMass,
                'reset_count'       => $resetCount,
                'is_reset'          => $continueToExplain ? !empty($prevModel['is_reset']) : $isReset,
                'has_explored'      => true,
                'explain_unlocked'  => $explainUnlocked,
                'client_seq'        => $nextSeq,
                'action_id'         => $effectiveActionId,
                'updated_at'        => $now,
            ];

            // Never downgrade step, status, or progress when student has already reached explain or completed
            if ($currentStep === 'completed') {
                $step = 'completed';
            } elseif ($explainUnlocked) {
                $step = 'explain';
            } else {
                $step = 'explore';
            }
            $existingStatus = (string) ($rawRow['status'] ?? 'in_progress');
            $existingProgress = (int) ($rawRow['progress'] ?? 0);

            $dbStatus = ($existingStatus === 'completed' || $step === 'completed') ? 'completed' : 'in_progress';
            $targetProgress = ($step === 'completed') ? 100 : (($step === 'explain') ? 75 : 65);
            $dbProgress = max($existingProgress, $targetProgress);

            $data = [
                'version'           => ($currentState['version'] ?? 0) + 1,
                'step'              => $step,
                'explain_unlocked'  => $explainUnlocked,
                'prediction'        => $decoded['prediction'], // Preserved immutably
                'exploration_model' => $modelData,
                'explanation'       => $decoded['explanation'] ?? null,
                'reflection'        => $decoded['reflection'] ?? null,
                'understanding'     => $decoded['understanding'] ?? null,
                'action_receipts'   => $decoded['action_receipts'] ?? [],
            ];
            $this->recordActionReceipt($data, $effectiveActionId, $receiptOp, $normPayload, $now);

            $this->persistState($studentId, $lessonId, $data, $dbStatus, $dbProgress);

            return array_merge([
                'success'                  => true,
                'idempotent_replay'        => false,
                'applied'                  => true,
                'stale_ignored'            => false,
                'ignored_stale'            => false,
                'stale_adjustment_ignored' => $staleAdjustmentIgnored,
                'action_id'                => $effectiveActionId,
                'message'                  => $continueToExplain
                    ? ($staleAdjustmentIgnored
                        ? 'Continued from Explore to Explain using authoritative saved model (ignored stale tab distance).'
                        : 'Continued from Explore to Explain.')
                    : ($isReset ? 'Model reset to default (r = 0.50 m). Prediction preserved.' : 'Exploration updated.'),
            ], $this->getExplorationState($studentId, $lessonId));
        });
    }

    /**
     * Explicit transition from Explore to Explain (supports default 0.50 m or any adjusted distance).
     */
    public function continueToExplain(
        int $studentId,
        int $lessonId,
        ?float $distanceR = null,
        ?string $actionId = null,
        ?int $clientSeq = null
    ): array {
        return $this->updateExplorationModel($studentId, $lessonId, $distanceR, 1.00, false, $actionId, $clientSeq, true);
    }

    /**
     * Save student explanation and reveal authored key points for comparison.
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param string      $explanationText
     * @param string|null $actionId
     * @return array
     */
    public function recordExplanation(
        int $studentId,
        int $lessonId,
        string $explanationText,
        ?string $actionId = null
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Invalid student or lesson ID.');
        }

        $spec = $this->requirePublishedExplorationSpec($lessonId);

        $explanationText = trim($explanationText);
        if ($explanationText === '') {
            throw new InvalidArgumentException('Explanation text cannot be empty.');
        }

        $cleanActionId = ($actionId !== null && trim($actionId) !== '') ? trim($actionId) : null;
        $normPayload = [
            'explanation_text' => $explanationText,
        ];

        return $this->withLock($studentId, $lessonId, function () use ($studentId, $lessonId, $spec, $explanationText, $cleanActionId, $normPayload) {
            $rawRow = $this->getRawToolStateRow($studentId, $lessonId);
            $decoded = ($rawRow && !empty($rawRow['data'])) ? (json_decode((string) $rawRow['data'], true) ?: []) : [];
            $currentState = !empty($decoded) ? $this->formatState($decoded, $rawRow ?? []) : $this->getEmptyState();

            if ($this->checkActionReceipt($decoded, $cleanActionId, 'explain', $normPayload)) {
                return array_merge([
                    'success'             => true,
                    'idempotent_replay'   => true,
                    'action_id'           => $cleanActionId,
                    'authored_key_points' => $spec['authored_key_points'],
                    'comparison_choices'  => $spec['comparison_choices'],
                    'message'             => 'Explanation confirmed (idempotent replay).',
                ], $this->getExplorationState($studentId, $lessonId));
            }

            if (empty($currentState['prediction_locked']) || empty($decoded['prediction']['choice_id'])) {
                throw new RuntimeException('Step order violation: Cannot submit explanation before completing prediction and exploration.', 409);
            }

            if (empty($currentState['explain_unlocked']) && !in_array((string) ($currentState['step'] ?? ''), ['explain', 'completed'], true)) {
                throw new RuntimeException('Step order violation: Cannot submit explanation before continuing from the Explore step.', 409);
            }

            $now = current_time('mysql');
            $effectiveActionId = $cleanActionId ?? ('exp_' . wp_generate_uuid4());
            $explanationData = [
                'text'                => $explanationText,
                'explanation_text'    => $explanationText,
                'word_count'          => str_word_count($explanationText),
                'action_id'           => $effectiveActionId,
                'key_points_revealed' => true,
                'submitted_at'        => $now,
            ];

            $currentStep = (string) ($currentState['step'] ?? 'explore');
            $step = ($currentStep === 'completed') ? 'completed' : 'explain';
            $existingStatus = (string) ($rawRow['status'] ?? 'in_progress');
            $existingProgress = (int) ($rawRow['progress'] ?? 0);

            $dbStatus = ($existingStatus === 'completed' || $step === 'completed') ? 'completed' : 'in_progress';
            $dbProgress = max($existingProgress, ($step === 'completed') ? 100 : 85);

            $modelData = $decoded['exploration_model'] ?? $this->getDefaultModelState();
            $modelData['explain_unlocked'] = true;

            $data = [
                'version'           => ($currentState['version'] ?? 0) + 1,
                'step'              => $step,
                'explain_unlocked'  => true,
                'prediction'        => $decoded['prediction'],
                'exploration_model' => $modelData,
                'explanation'       => $explanationData,
                'reflection'        => $decoded['reflection'] ?? null,
                'understanding'     => $decoded['understanding'] ?? null,
                'action_receipts'   => $decoded['action_receipts'] ?? [],
            ];
            $this->recordActionReceipt($data, $effectiveActionId, 'explain', $normPayload, $now);

            $this->persistState($studentId, $lessonId, $data, $dbStatus, $dbProgress);

            return array_merge([
                'success'             => true,
                'idempotent_replay'   => false,
                'action_id'           => $effectiveActionId,
                'authored_key_points' => $spec['authored_key_points'],
                'comparison_choices'  => $spec['comparison_choices'],
                'message'             => 'Explanation saved. Authored key points revealed for comparison.',
            ], $this->getExplorationState($studentId, $lessonId));
        });
    }

    /**
     * Save student self-comparison reflection (or record explicit skip).
     * Requires both prediction and explanation to be confirmed first.
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param string|null $choiceId Comparison choice id or 'skipped'
     * @param bool        $isSkipped
     * @param string|null $reflectionNote Optional note
     * @param string|null $actionId Optional operation ID for idempotency
     * @return array
     */
    public function recordReflection(
        int $studentId,
        int $lessonId,
        ?string $choiceId = null,
        bool $isSkipped = false,
        ?string $reflectionNote = null,
        ?string $actionId = null
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Invalid student or lesson ID.');
        }

        $spec = $this->requirePublishedExplorationSpec($lessonId);

        $choiceId = trim((string) $choiceId);
        $isSkipped = $isSkipped || ($choiceId === 'skipped') || ($choiceId === '');
        if (!$isSkipped) {
            $allowedChoices = ['captured_core', 'partially_captured', 'needed_key_points'];
            if (!in_array($choiceId, $allowedChoices, true)) {
                throw new InvalidArgumentException("Invalid reflection choice '{$choiceId}'.");
            }
        } else {
            $choiceId = 'skipped';
        }

        $cleanNote = trim((string) $reflectionNote);
        $cleanActionId = ($actionId !== null && trim($actionId) !== '') ? trim($actionId) : null;
        $normPayload = [
            'choice_id'  => $choiceId,
            'is_skipped' => $isSkipped,
            'note'       => $cleanNote,
        ];

        return $this->withLock($studentId, $lessonId, function () use ($studentId, $lessonId, $spec, $choiceId, $isSkipped, $cleanNote, $cleanActionId, $normPayload) {
            $rawRow = $this->getRawToolStateRow($studentId, $lessonId);
            $decoded = ($rawRow && !empty($rawRow['data'])) ? (json_decode((string) $rawRow['data'], true) ?: []) : [];
            $currentState = !empty($decoded) ? $this->formatState($decoded, $rawRow ?? []) : $this->getEmptyState();

            if ($this->checkActionReceipt($decoded, $cleanActionId, 'reflect', $normPayload)) {
                return array_merge([
                    'success'             => true,
                    'idempotent_replay'   => true,
                    'action_id'           => $cleanActionId,
                    'authored_key_points' => $spec['authored_key_points'],
                    'comparison_choices'  => $spec['comparison_choices'],
                    'message'             => 'Reflection confirmed (idempotent replay).',
                ], $this->getExplorationState($studentId, $lessonId));
            }

            if (empty($currentState['prediction_locked']) || empty($decoded['prediction']['choice_id'])) {
                throw new RuntimeException('Step order violation: Cannot record reflection before locking in a prediction.', 409);
            }

            $existingExpText = trim((string) ($decoded['explanation']['text'] ?? ($decoded['explanation']['explanation_text'] ?? '')));
            if ($existingExpText === '') {
                throw new RuntimeException('Step order violation: Cannot record self-comparison or skip before submitting your explanation.', 409);
            }

            $now = current_time('mysql');
            $nextVersion = ((int) ($currentState['version'] ?? 0)) + 1;
            $effectiveActionId = $cleanActionId ?? ('ref_' . wp_generate_uuid4());
            $reflectionData = [
                'choice_id'         => $choiceId,
                'comparison_choice' => $choiceId,
                'is_skipped'        => $isSkipped,
                'skipped'           => $isSkipped,
                'note'              => $cleanNote,
                'action_id'         => $effectiveActionId,
                'version'           => $nextVersion,
                'reflected_at'      => $now,
            ];

            $modelData = $decoded['exploration_model'] ?? $this->getDefaultModelState();
            $modelData['explain_unlocked'] = true;

            $understandingSync = $decoded['understanding'] ?? null;
            if (!$isSkipped && in_array($choiceId, ['partially_captured', 'needed_key_points', 'captured_core'], true)) {
                $mappedState = ($choiceId === 'captured_core') ? 'clear_to_me' : 'still_unclear';
                $understandingSync = [
                    'state'             => $mappedState,
                    'source'            => 'exploration_reflection',
                    'comparison_choice' => $choiceId,
                    'note'              => $cleanNote,
                    'action_id'         => $effectiveActionId,
                    'version'           => $nextVersion,
                    'updated_at'        => $now,
                ];
            }

            $data = [
                'version'           => $nextVersion,
                'step'              => 'completed',
                'explain_unlocked'  => true,
                'prediction'        => $decoded['prediction'],
                'exploration_model' => $modelData,
                'explanation'       => $decoded['explanation'] ?? null,
                'reflection'        => $reflectionData,
                'understanding'     => $understandingSync,
                'action_receipts'   => $decoded['action_receipts'] ?? [],
            ];
            $this->recordActionReceipt($data, $effectiveActionId, 'reflect', $normPayload, $now);

            $this->persistState($studentId, $lessonId, $data, 'completed', 100);

            return array_merge([
                'success'             => true,
                'idempotent_replay'   => false,
                'action_id'           => $effectiveActionId,
                'authored_key_points' => $spec['authored_key_points'],
                'comparison_choices'  => $spec['comparison_choices'],
                'message'             => $isSkipped ? 'Reflection skipped. Exploration completed.' : 'Reflection saved. Exploration completed.',
            ], $this->getExplorationState($studentId, $lessonId));
        });
    }

    /**
     * Redact private student text for parent-facing read model.
     *
     * @param array $payload
     * @return array
     */
    public function redactForParent(array $payload): array {
        if (isset($payload['prediction']) && is_array($payload['prediction'])) {
            if (isset($payload['prediction']['reasoning'])) {
                $payload['prediction']['reasoning'] = '[Private to student]';
            }
            $payload['prediction']['action_id'] = null;
        }
        if (isset($payload['explanation']) && is_array($payload['explanation'])) {
            if (isset($payload['explanation']['text'])) {
                $payload['explanation']['text'] = '[Private to student]';
            }
            if (isset($payload['explanation']['explanation_text'])) {
                $payload['explanation']['explanation_text'] = '[Private to student]';
            }
            $payload['explanation']['action_id'] = null;
        }
        if (isset($payload['student_explanation'])) {
            $payload['student_explanation'] = '[Private to student]';
        }
        if (isset($payload['reflection']) && is_array($payload['reflection'])) {
            if (isset($payload['reflection']['note'])) {
                $payload['reflection']['note'] = '[Private to student]';
            }
            $payload['reflection']['action_id'] = null;
        }
        if (isset($payload['understanding']) && is_array($payload['understanding'])) {
            if (isset($payload['understanding']['note'])) {
                $payload['understanding']['note'] = '[Private to student]';
            }
            $payload['understanding']['action_id'] = null;
        }
        $payload['reflection_notes'] = '[Private to student]';
        $payload['reconciled_action'] = null;
        return $payload;
    }

    /**
     * Get the student's self-reported understanding state for a lesson.
     *
     * Never infers understanding from checkpoint scores, test scores, or bookmarks.
     * Reads only explicit student self-reports stored in `wp_cnm_universal_tool_states` (`tool_type = 'reconnect_explorations'`):
     * - Explicit understanding self-report (`understanding.state` in `['still_unclear', 'clear_to_me']`)
     * - Or exploration self-reflection (`reflection.comparison_choice` in `['partially_captured', 'needed_key_points']` -> `'still_unclear'`, `'captured_core'` -> `'clear_to_me'`)
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param bool        $isParentCaller
     * @param string|null $reconcileActionId
     * @return array
     */
    public function getLessonUnderstandingState(
        int $studentId,
        int $lessonId,
        bool $isParentCaller = false,
        ?string $reconcileActionId = null
    ): array {
        $rawRow = $this->getRawToolStateRow($studentId, $lessonId);
        $decoded = ($rawRow && !empty($rawRow['data'])) ? (json_decode((string) $rawRow['data'], true) ?: []) : [];

        $understanding = isset($decoded['understanding']) && is_array($decoded['understanding']) ? $decoded['understanding'] : null;
        $reflection    = isset($decoded['reflection']) && is_array($decoded['reflection']) ? $decoded['reflection'] : null;

        $uCandidate = null;
        if ($understanding && !empty($understanding['state'])) {
            $uState = strtolower(trim((string) $understanding['state']));
            if (in_array($uState, ['still_unclear', 'clear_to_me'], true)) {
                $uCandidate = [
                    'state'        => $uState,
                    'source'       => (string) ($understanding['source'] ?? 'lesson_self_report'),
                    'choice_id'    => isset($understanding['comparison_choice']) ? (string) $understanding['comparison_choice'] : null,
                    'updated_at'   => (string) ($understanding['updated_at'] ?? ($rawRow['updated_at'] ?? '')),
                    'note'         => isset($understanding['note']) && is_string($understanding['note']) ? $understanding['note'] : null,
                    'action_id'    => isset($understanding['action_id']) ? (string) $understanding['action_id'] : null,
                    'version'      => (int) ($understanding['version'] ?? 0),
                    'reason_label' => ($uState === 'still_unclear')
                        ? 'You marked this concept Still unclear'
                        : 'You marked this concept Clear to me',
                ];
            }
        }

        $rCandidate = null;
        if ($reflection && empty($reflection['is_skipped'])) {
            $rChoice = trim((string) ($reflection['choice_id'] ?? ($reflection['comparison_choice'] ?? '')));
            if (in_array($rChoice, ['partially_captured', 'needed_key_points'], true)) {
                $rCandidate = [
                    'state'        => 'still_unclear',
                    'source'       => 'exploration_reflection',
                    'choice_id'    => $rChoice,
                    'updated_at'   => (string) ($reflection['reflected_at'] ?? ($rawRow['updated_at'] ?? '')),
                    'note'         => isset($reflection['note']) && is_string($reflection['note']) ? $reflection['note'] : null,
                    'action_id'    => isset($reflection['action_id']) ? (string) $reflection['action_id'] : null,
                    'version'      => (int) ($reflection['version'] ?? 0),
                    'reason_label' => $rChoice === 'needed_key_points'
                        ? 'You reported needing the key points in Predict & Explore'
                        : 'You reported partial understanding in Predict & Explore',
                ];
            } elseif ($rChoice === 'captured_core') {
                $rCandidate = [
                    'state'        => 'clear_to_me',
                    'source'       => 'exploration_reflection',
                    'choice_id'    => $rChoice,
                    'updated_at'   => (string) ($reflection['reflected_at'] ?? ($rawRow['updated_at'] ?? '')),
                    'note'         => isset($reflection['note']) && is_string($reflection['note']) ? $reflection['note'] : null,
                    'action_id'    => isset($reflection['action_id']) ? (string) $reflection['action_id'] : null,
                    'version'      => (int) ($reflection['version'] ?? 0),
                    'reason_label' => 'You reported capturing the core concept in Predict & Explore',
                ];
            }
        }

        $chosen = $uCandidate;
        if ($uCandidate !== null && $rCandidate !== null) {
            if ($uCandidate['version'] > 0 && $rCandidate['version'] > 0 && $uCandidate['version'] !== $rCandidate['version']) {
                $chosen = ($rCandidate['version'] > $uCandidate['version']) ? $rCandidate : $uCandidate;
            } elseif ($rCandidate['updated_at'] !== '' && $uCandidate['updated_at'] !== '' && strcmp($rCandidate['updated_at'], $uCandidate['updated_at']) > 0) {
                $chosen = $rCandidate;
            }
        } elseif ($chosen === null) {
            $chosen = $rCandidate;
        }

        $state         = $chosen['state'] ?? null;
        $source        = $chosen['source'] ?? null;
        $reasonLabel   = $chosen['reason_label'] ?? null;
        $choiceId      = $chosen['choice_id'] ?? null;
        $updatedAt     = $chosen['updated_at'] ?? null;
        $note          = $chosen['note'] ?? null;
        $actionId      = $chosen['action_id'] ?? null;
        $activeVersion = (int) ($chosen['version'] ?? 0);

        if ($isParentCaller) {
            if ($note !== null && $note !== '') {
                $note = '[Private to student]';
            }
            $actionId = null;
        }

        $reconciledAction = null;
        if (!$isParentCaller && $reconcileActionId !== null && trim($reconcileActionId) !== '') {
            $aid = trim($reconcileActionId);
            $receipts = is_array($decoded['action_receipts'] ?? null) ? $decoded['action_receipts'] : [];
            $receiptEntry = isset($receipts[$aid]) && is_array($receipts[$aid]) ? $receipts[$aid] : null;
            $receiptOp = $receiptEntry ? (string) ($receiptEntry['operation'] ?? '') : '';

            if ($receiptEntry && in_array($receiptOp, ['understanding', 'reflect'], true)) {
                $safePayload = $this->sanitizeReceiptPayloadForClient($receiptOp, $receiptEntry['payload'] ?? []);
                $recordedState = isset($safePayload['state']) && is_string($safePayload['state']) ? $safePayload['state'] : null;
                $receiptVersion = (int) ($receiptEntry['version'] ?? 0);

                $activeActionId = $chosen['action_id'] ?? null;
                if ($activeActionId !== null && $activeActionId !== '') {
                    $isCurrent = ($aid === $activeActionId);
                } elseif ($receiptVersion > 0 && $activeVersion > 0) {
                    $isCurrent = ($receiptVersion >= $activeVersion);
                } else {
                    $isCurrent = ($recordedState !== null && $recordedState === $state);
                }

                if ($recordedState !== null && $state !== null && $recordedState !== $state) {
                    $isCurrent = false;
                }
                $superseded = !$isCurrent;

                $reconciledAction = [
                    'action_id'      => $aid,
                    'reconciled'     => true,
                    'found'          => true,
                    'status'         => $superseded ? 'superseded' : 'committed',
                    'is_current'     => $isCurrent,
                    'superseded'     => $superseded,
                    'recorded_state' => $recordedState,
                    'current_state'  => $state,
                    'operation'      => $receiptOp,
                    'completed_at'   => $receiptEntry['completed_at'] ?? null,
                    'payload'        => $safePayload,
                ];
            } else {
                $reconciledAction = [
                    'action_id'  => $aid,
                    'reconciled' => false,
                    'found'      => false,
                    'status'     => 'not_found',
                ];
            }
        }

        return [
            'lesson_id'          => $lessonId,
            'student_id'         => $studentId,
            'has_report'         => $state !== null,
            'state'              => $state, // 'still_unclear' | 'clear_to_me' | null
            'is_unclear'         => $state === 'still_unclear',
            'is_clear'           => $state === 'clear_to_me',
            'source'             => $source,
            'comparison_choice'  => $choiceId,
            'reason_label'       => $reasonLabel,
            'note'               => $note,
            'action_id'          => $actionId,
            'updated_at'         => $updatedAt,
            'reconciled_action'  => $reconciledAction,
        ];
    }

    /**
     * Record or update a student's personal understanding self-report ('still_unclear' | 'clear_to_me')
     * for a lesson without altering checkpoint results, test scores, topic ratings, XP, or planner state.
     *
     * Preserves any existing Predict -> Explore -> Explain state on the same row.
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param string      $understandingState 'still_unclear' | 'clear_to_me'
     * @param string|null $note Optional private student note
     * @param string|null $actionId Optional operation ID for idempotency
     * @return array
     */
    public function recordLessonUnderstanding(
        int $studentId,
        int $lessonId,
        string $understandingState,
        ?string $note = null,
        ?string $actionId = null
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Invalid student or lesson ID.');
        }

        $normState = strtolower(trim($understandingState));
        if ($normState === 'unclear' || $normState === 'still unclear') {
            $normState = 'still_unclear';
        } elseif ($normState === 'clear' || $normState === 'clear to me') {
            $normState = 'clear_to_me';
        }
        if (!in_array($normState, ['still_unclear', 'clear_to_me'], true)) {
            throw new InvalidArgumentException("Invalid understanding state '{$understandingState}'. Allowed values: 'still_unclear', 'clear_to_me'.");
        }

        $cleanNote = $note !== null ? trim(sanitize_textarea_field($note)) : null;
        $cleanActionId = ($actionId !== null && trim($actionId) !== '') ? sanitize_text_field(trim($actionId)) : null;
        $normPayload = [
            'state' => $normState,
            'note'  => $cleanNote ?? '',
        ];

        return $this->withLock($studentId, $lessonId, function () use ($studentId, $lessonId, $normState, $cleanNote, $cleanActionId, $normPayload) {
            $rawRow = $this->getRawToolStateRow($studentId, $lessonId);
            $decoded = ($rawRow && !empty($rawRow['data'])) ? (json_decode((string) $rawRow['data'], true) ?: []) : [];

            if ($this->checkActionReceipt($decoded, $cleanActionId, 'understanding', $normPayload)) {
                $existing = $this->getLessonUnderstandingState($studentId, $lessonId, false, $cleanActionId);
                $isSuperseded = !empty($existing['reconciled_action']['superseded']);
                return array_merge($existing, [
                    'success'            => true,
                    'idempotent_replay'  => true,
                    'replayed'           => true,
                    'superseded'         => $isSuperseded,
                    'is_current'         => !$isSuperseded,
                    'action_id'          => $existing['action_id'] ?? $cleanActionId,
                    'replayed_action_id' => $cleanActionId,
                ]);
            }

            $now = current_time('mysql');
            $nextVersion = ((int) ($decoded['version'] ?? 0)) + 1;
            $effectiveActionId = $cleanActionId ?? ('und_' . wp_generate_uuid4());

            $prevUnderstanding = isset($decoded['understanding']) && is_array($decoded['understanding']) ? $decoded['understanding'] : [];
            $existingNote = isset($prevUnderstanding['note']) && is_string($prevUnderstanding['note']) ? $prevUnderstanding['note'] : '';
            $finalNote = $cleanNote !== null ? $cleanNote : $existingNote;

            $prevReflection = isset($decoded['reflection']) && is_array($decoded['reflection']) ? $decoded['reflection'] : null;
            $fromExploration = ($prevReflection && !empty($prevReflection['choice_id']) && in_array($prevReflection['choice_id'], ['partially_captured', 'needed_key_points', 'captured_core'], true));

            $understandingData = [
                'state'             => $normState,
                'source'            => $fromExploration ? 'exploration_reflection_updated' : 'lesson_self_report',
                'comparison_choice' => $prevReflection['choice_id'] ?? ($prevUnderstanding['comparison_choice'] ?? null),
                'note'              => $finalNote,
                'action_id'         => $effectiveActionId,
                'version'           => $nextVersion,
                'updated_at'        => $now,
            ];

            $decoded['version'] = $nextVersion;
            $decoded['understanding'] = $understandingData;
            if (!isset($decoded['action_receipts']) || !is_array($decoded['action_receipts'])) {
                $decoded['action_receipts'] = [];
            }
            $this->recordActionReceipt($decoded, $effectiveActionId, 'understanding', $normPayload, $now);

            $existingStatus = (string) ($rawRow['status'] ?? 'in_progress');
            $existingProgress = (int) ($rawRow['progress'] ?? 0);

            $this->persistState($studentId, $lessonId, $decoded, $existingStatus, $existingProgress);

            $updated = $this->getLessonUnderstandingState($studentId, $lessonId, false, $effectiveActionId);
            return array_merge($updated, [
                'success'           => true,
                'idempotent_replay' => false,
                'replayed'          => false,
                'action_id'         => $effectiveActionId,
            ]);
        });
    }

    /**
     * Get all exploration / understanding state rows for a student across lessons.
     *
     * @param int $studentId
     * @return array
     * @throws \RuntimeException
     */
    public function getAllUnderstandingRowsForStudent(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }
        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, student_id, tool_type, tool_key, status, progress, data, created_at, updated_at
             FROM {$this->tableToolStates}
             WHERE student_id = %d
               AND tool_type = 'reconnect_explorations'
               AND status != 'deleted'
             ORDER BY updated_at DESC, id DESC",
            $studentId
        ), ARRAY_A);

        if ($rows === null || !empty($this->wpdb->last_error)) {
            throw new RuntimeException(
                'Database error loading student understanding self-reports: ' . ($this->wpdb->last_error ?: 'Query failed')
            );
        }

        return $rows ?: [];
    }

    /**
     * Persist state in wp_cnm_universal_tool_states atomically.
     */
    protected function persistState(int $studentId, int $lessonId, array $data, string $status, int $progress): void {
        $toolType = 'reconnect_explorations';
        $toolKey  = 'lesson_' . $lessonId;
        $now      = current_time('mysql');
        $jsonData = json_encode($data);

        $existing = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id FROM {$this->tableToolStates} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);

        if ($existing) {
            $updated = $this->wpdb->update($this->tableToolStates, [
                'status'     => $status,
                'progress'   => $progress,
                'data'       => $jsonData,
                'updated_at' => $now,
            ], ['id' => $existing['id']]);

            if ($updated === false) {
                throw new RuntimeException("Failed to update exploration state for lesson #{$lessonId}: " . $this->wpdb->last_error);
            }
        } else {
            $inserted = $this->wpdb->insert($this->tableToolStates, [
                'student_id' => $studentId,
                'tool_type'  => $toolType,
                'tool_key'   => $toolKey,
                'status'     => $status,
                'progress'   => $progress,
                'data'       => $jsonData,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === false || $this->wpdb->insert_id <= 0) {
                throw new RuntimeException("Failed to insert exploration state for lesson #{$lessonId}: " . $this->wpdb->last_error);
            }
        }
    }

    protected function getEmptyState(): array {
        $defaultModel = $this->getDefaultModelState();
        $defaultModel['total_inertia'] = null;
        unset($defaultModel['breakdown'], $defaultModel['formatted_inertia']);

        return [
            'has_state'           => false,
            'prediction'          => null,
            'exploration_model'   => $defaultModel,
            'explanation'         => null,
            'reflection'          => null,
            'step'                => 'predict',
            'status'              => 'not_started',
            'version'             => 0,
            'client_seq'          => 0,
            'last_client_seq'     => 0,
            'prediction_locked'   => false,
            'prediction_choice'   => null,
            'model_unlocked'      => false,
            'explain_unlocked'    => false,
            'outcome_withheld'    => true,
            'distance_r'          => 0.50,
            'mass'                => 1.00,
            'computed_i'          => null,
            'total_inertia'       => null,
            'breakdown'           => null,
            'student_explanation' => null,
            'key_points_revealed' => false,
            'comparison_choice'   => null,
            'reflection_skipped'  => false,
            'is_completed'        => false,
            'created_at'          => null,
            'updated_at'          => null,
        ];
    }

    protected function getDefaultModelState(): array {
        $computed = $this->computeMomentOfInertia(0.50, 1.00);
        return [
            'r_m'               => 0.50,
            'total_inertia'     => $computed['total_inertia'],
            'formatted_inertia' => $computed['formatted_inertia'],
            'breakdown'         => $computed['breakdown'],
            'unit_r'            => 'm',
            'unit_I'            => 'kg·m²',
            'constant_m_kg'     => 1.00,
            'reset_count'       => 0,
            'is_reset'          => false,
            'has_explored'      => false,
            'client_seq'        => 0,
            'updated_at'        => null,
        ];
    }
}
