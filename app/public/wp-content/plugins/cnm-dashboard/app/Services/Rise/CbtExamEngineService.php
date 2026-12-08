<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Rise;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rise\CbtExamRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;

/**
 * NTA CBT Exam Engine Service.
 *
 * Implements:
 *  - Authentic 5-state NTA Question Palette (`not_visited`, `not_answered`, `answered`,
 *    `marked_review`, `answered_and_marked`) where `answered` and `answered_and_marked`
 *    are evaluated per official NTA CBT rules.
 *  - Exact scoring engine (`scoreResponse()`):
 *      * `mcq_single` & `assertion_reason`: +4 / -1 / 0
 *      * `numerical`: float tolerance (`abs($ans - $expected) <= $tol`) -> +4 / 0 (or -1 per scheme)
 *      * `multi_correct` (JEE Advanced): +4 all correct, +1 per chosen correct up to +3 if no wrong, -2 if any wrong, 0 unattempted
 *  - Calibrated empirical NTA Score-to-Percentile curves (`JEE_MAIN /300`, `JEE_ADVANCED /360`, `NEET /720`)
 *    plus real cohort percentile blending when >= 10 submitted attempts exist on the same test.
 *  - Strict RBAC, student privacy, parent read-only, and RISE entitlement gating.
 */
class CbtExamEngineService
{
    protected CbtExamRepository $repo;
    protected ?AuthorizationService $auth;
    protected EntitlementRepository $entRepo;

    public const COHORT_BLEND_MIN_ATTEMPTS = 10;

    /**
     * Canonical exam full-paper max marks for empirical percentile curves.
     */
    public const CANONICAL_MAX_MARKS = [
        'JEE_MAIN'     => 300.0,
        'JEE_ADVANCED' => 360.0,
        'NEET'         => 720.0,
    ];

    /**
     * Empirical Score -> Percentile calibration curves (descending score anchors).
     * Derived from multi-shift NTA JEE Main (2024-2025), IIT JEE Advanced (2024-2025),
     * and NTA NEET UG (2024-2025) official distributions.
     *
     * @var array<string, array<int, array{0: float, 1: float}>>
     */
    public const EMPIRICAL_PERCENTILE_CURVES = [
        'JEE_MAIN' => [
            [300.0, 100.000],
            [285.0,  99.995],
            [250.0,  99.920],
            [220.0,  99.650],
            [200.0,  99.300],
            [180.0,  98.750],
            [160.0,  97.900],
            [140.0,  96.500],
            [120.0,  94.300],
            [100.0,  90.800],
            [ 80.0,  84.500],
            [ 60.0,  74.000],
            [ 40.0,  58.000],
            [ 20.0,  36.000],
            [  0.0,  12.000],
            [-75.0,   0.500],
        ],
        'JEE_ADVANCED' => [
            [360.0, 100.000],
            [300.0,  99.950],
            [240.0,  99.600],
            [200.0,  98.900],
            [165.0,  97.200],
            [135.0,  94.500],
            [110.0,  90.200],
            [ 90.0,  84.000],
            [ 70.0,  74.000],
            [ 50.0,  60.000],
            [ 30.0,  42.000],
            [  0.0,  15.000],
            [-60.0,   0.500],
        ],
        'NEET' => [
            [ 720.0, 100.000],
            [ 705.0,  99.990],
            [ 680.0,  99.920],
            [ 650.0,  99.650],
            [ 620.0,  99.000],
            [ 580.0,  97.600],
            [ 540.0,  95.500],
            [ 500.0,  92.800],
            [ 450.0,  88.500],
            [ 400.0,  83.000],
            [ 350.0,  76.500],
            [ 300.0,  69.000],
            [ 200.0,  52.000],
            [ 137.0,  40.000],
            [  50.0,  18.000],
            [   0.0,   5.000],
            [-180.0,   0.100],
        ],
    ];

    /**
     * Approximate annual candidate pool per exam stream (for honest AIR band estimation).
     */
    public const CANDIDATE_POOL = [
        'JEE_MAIN'     => 1400000,
        'JEE_ADVANCED' =>  180000,
        'NEET'         => 2300000,
    ];

    public function __construct(
        ?CbtExamRepository $repo = null,
        ?AuthorizationService $auth = null,
        ?EntitlementRepository $entRepo = null
    ) {
        $this->repo    = $repo ?? new CbtExamRepository();
        $this->auth    = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->entRepo = $entRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
    }

    public function getRepository(): CbtExamRepository
    {
        return $this->repo;
    }

    public static function normalizeExamStream(string $exam): string
    {
        $u = strtoupper(trim($exam));
        if (str_contains($u, 'NEET')) {
            return 'NEET';
        }
        if (str_contains($u, 'ADV')) {
            return 'JEE_ADVANCED';
        }
        return 'JEE_MAIN';
    }

    public function hasEntitlement(int $studentId): bool
    {
        if ($this->auth !== null && method_exists($this->auth, 'hasStudentProductAccess')) {
            return $this->auth->hasStudentProductAccess($studentId, 'rise');
        }
        return $this->entRepo->hasAccess($studentId, 'rise');
    }

    public function assertAccess(int $currentUserId, int $targetStudentId, string $action = 'read', string $subtoolKey = 'rise_cockpit'): void
    {
        if ($currentUserId <= 0) {
            throw new RuntimeException('Authentication required.', 401);
        }

        $user     = get_userdata($currentUserId);
        $roles    = $user ? (array) $user->roles : [];
        $isAdmin  = \CNM\Dashboard\Services\Auth\AuthorizationService::isAdminUser($user);
        $isParent = \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($user);

        if ($action === 'write' && $isParent && !$isAdmin) {
            throw new RuntimeException('Parent accounts have read-only access.', 403);
        }

        if (!$isAdmin) {
            if ($isParent) {
                if (!\CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($currentUserId, $targetStudentId)) {
                    throw new RuntimeException('Access denied: You are not authorized to view this student.', 403);
                }
            } elseif ($currentUserId !== $targetStudentId) {
                throw new RuntimeException('Access denied: Cross-student access is strictly forbidden.', 403);
            }
        }

        if (!$this->hasEntitlement($targetStudentId) && !$isAdmin) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'rise', $subtoolKey, ($action === 'write'))
                : ['allowed' => false];
            if (empty($subtoolAccess['allowed'])) {
                $errCode = $subtoolAccess['error_code'] ?? 'rise_entitlement_required';
                $errMsg  = ($errCode === 'trial_expired_upgrade_required')
                    ? 'Your 7-day free trial has expired. Upgrade to CNM Pro to continue CBT mock tests.'
                    : 'RISE programme entitlement required to access NTA CBT Mock Tests.';
                throw new RuntimeException($errMsg, 403);
            }
        }
    }

    // =========================================================================
    // Pure Scoring Engine
    // =========================================================================

    /**
     * Grade a single question response per NTA / JEE Advanced rules.
     *
     * @param array<string, mixed> $question       Hydrated question row (`question_type`, `correct_answer`, `marks_correct`, `marks_negative`, `partial_marking`).
     * @param mixed                $response       Student response payload (e.g. `['option' => 'B']`, `['value' => 15.0]`, `['options' => ['A','B']]`, or scalar).
     * @param string               $ntaState       One of the 5 NTA palette states.
     * @param array<string, mixed> $markingScheme  Optional test-level marking scheme overrides.
     * @return array{attempted:bool, is_correct:?int, is_partial:bool, marks_awarded:float, status_label:string}
     */
    public static function scoreResponse(
        array $question,
        mixed $response,
        string $ntaState = CbtExamRepository::STATE_ANSWERED,
        array $markingScheme = []
    ): array {
        // Official NTA rule: ONLY `answered` and `answered_and_marked` are counted for evaluation.
        $evaluatedStates = [
            CbtExamRepository::STATE_ANSWERED,
            CbtExamRepository::STATE_ANSWERED_AND_MARKED,
        ];
        if (!in_array($ntaState, $evaluatedStates, true) || $response === null || $response === '') {
            return [
                'attempted'     => false,
                'is_correct'    => null,
                'is_partial'    => false,
                'marks_awarded' => 0.0,
                'status_label'  => 'unattempted',
            ];
        }

        $qType          = strtolower((string) ($question['question_type'] ?? 'mcq_single'));
        $marksCorrect   = isset($question['marks_correct']) ? (float) $question['marks_correct'] : 4.0;
        $marksNegative  = isset($question['marks_negative']) ? (float) $question['marks_negative'] : -1.0;
        $partialEnabled = !empty($question['partial_marking']);

        $correctDef = $question['correct_answer'] ?? null;
        if (is_string($correctDef)) {
            $decoded = json_decode($correctDef, true);
            $correctDef = is_array($decoded) ? $decoded : ['option' => $correctDef];
        }
        if (!is_array($correctDef)) {
            $correctDef = [];
        }

        // 1. Single-Choice MCQ & Assertion-Reason
        if ($qType === 'mcq_single' || $qType === 'assertion_reason') {
            $chosen = is_array($response)
                ? strtoupper(trim((string) ($response['option'] ?? $response['choice'] ?? '')))
                : strtoupper(trim((string) $response));

            if ($chosen === '') {
                return [
                    'attempted'     => false,
                    'is_correct'    => null,
                    'is_partial'    => false,
                    'marks_awarded' => 0.0,
                    'status_label'  => 'unattempted',
                ];
            }

            $expected = strtoupper(trim((string) ($correctDef['option'] ?? $correctDef['answer'] ?? '')));
            if ($expected !== '' && $chosen === $expected) {
                return [
                    'attempted'     => true,
                    'is_correct'    => 1,
                    'is_partial'    => false,
                    'marks_awarded' => round($marksCorrect, 2),
                    'status_label'  => 'correct',
                ];
            }

            return [
                'attempted'     => true,
                'is_correct'    => 0,
                'is_partial'    => false,
                'marks_awarded' => round($marksNegative, 2),
                'status_label'  => 'incorrect',
            ];
        }

        // 2. Numerical Value Question (tolerance OR min/max bounds)
        if ($qType === 'numerical') {
            $rawVal = is_array($response) ? ($response['value'] ?? $response['numerical'] ?? null) : $response;
            if ($rawVal === null || trim((string) $rawVal) === '' || !is_numeric(trim((string) $rawVal))) {
                return [
                    'attempted'     => false,
                    'is_correct'    => null,
                    'is_partial'    => false,
                    'marks_awarded' => 0.0,
                    'status_label'  => 'unattempted',
                ];
            }

            $ans = (float) trim((string) $rawVal);
            $isMatch = false;
            if (isset($correctDef['min']) && isset($correctDef['max'])) {
                $min = (float) $correctDef['min'];
                $max = (float) $correctDef['max'];
                $isMatch = ($ans >= $min && $ans <= $max);
            } elseif (isset($correctDef['value']) && is_numeric($correctDef['value'])) {
                $expected = (float) $correctDef['value'];
                $tol      = isset($correctDef['tolerance']) ? abs((float) $correctDef['tolerance']) : 0.01;
                $isMatch  = (abs($ans - $expected) <= $tol + 1e-9);
            }

            // Determine negative mark (support explicit scheme override for Section B numerical)
            $numNeg = $marksNegative;
            if (isset($markingScheme['section_b']['negative']) && ($question['section_code'] ?? '') === 'B') {
                $numNeg = (float) $markingScheme['section_b']['negative'];
            } elseif (isset($markingScheme['numerical']['negative'])) {
                $numNeg = (float) $markingScheme['numerical']['negative'];
            }

            if ($isMatch) {
                return [
                    'attempted'     => true,
                    'is_correct'    => 1,
                    'is_partial'    => false,
                    'marks_awarded' => round($marksCorrect, 2),
                    'status_label'  => 'correct',
                ];
            }

            return [
                'attempted'     => true,
                'is_correct'    => 0,
                'is_partial'    => false,
                'marks_awarded' => round($numNeg, 2),
                'status_label'  => 'incorrect',
            ];
        }

        // 3. JEE Advanced Multi-Correct (+4 / +3 / +2 / +1 / -2 / 0)
        if ($qType === 'multi_correct') {
            $rawOpts = is_array($response)
                ? (isset($response['options']) && is_array($response['options']) ? $response['options'] : $response)
                : explode(',', (string) $response);

            $chosenSet = array_values(array_unique(array_filter(array_map(
                static fn($v): string => strtoupper(trim((string) $v)),
                $rawOpts
            ), static fn(string $v): bool => in_array($v, ['A', 'B', 'C', 'D'], true))));
            sort($chosenSet);

            if (empty($chosenSet)) {
                return [
                    'attempted'     => false,
                    'is_correct'    => null,
                    'is_partial'    => false,
                    'marks_awarded' => 0.0,
                    'status_label'  => 'unattempted',
                ];
            }

            $expectedOpts = is_array($correctDef['options'] ?? null) ? $correctDef['options'] : [];
            $expectedSet  = array_values(array_unique(array_filter(array_map(
                static fn($v): string => strtoupper(trim((string) $v)),
                $expectedOpts
            ), static fn(string $v): bool => in_array($v, ['A', 'B', 'C', 'D'], true))));
            sort($expectedSet);

            // Any wrong option chosen -> immediate -2 (or configured negative)
            $wrongChosen = array_diff($chosenSet, $expectedSet);
            if (!empty($wrongChosen)) {
                $neg = isset($markingScheme['multi_correct']['negative'])
                    ? (float) $markingScheme['multi_correct']['negative']
                    : ($marksNegative <= 0 ? $marksNegative : -2.0);
                return [
                    'attempted'     => true,
                    'is_correct'    => 0,
                    'is_partial'    => false,
                    'marks_awarded' => round($neg, 2),
                    'status_label'  => 'incorrect',
                ];
            }

            // Exact match -> full +4
            if ($chosenSet === $expectedSet && !empty($expectedSet)) {
                return [
                    'attempted'     => true,
                    'is_correct'    => 1,
                    'is_partial'    => false,
                    'marks_awarded' => round($marksCorrect, 2),
                    'status_label'  => 'correct',
                ];
            }

            // Proper non-empty subset with ZERO wrong choices
            if ($partialEnabled) {
                $perCorrect   = isset($markingScheme['multi_correct']['partial_per_correct'])
                    ? (float) $markingScheme['multi_correct']['partial_per_correct']
                    : 1.0;
                $partialMarks = min(3.0, count($chosenSet) * $perCorrect);
                return [
                    'attempted'     => true,
                    'is_correct'    => 0,
                    'is_partial'    => true,
                    'marks_awarded' => round($partialMarks, 2),
                    'status_label'  => 'partial',
                ];
            }

            return [
                'attempted'     => true,
                'is_correct'    => 0,
                'is_partial'    => false,
                'marks_awarded' => 0.0,
                'status_label'  => 'incorrect',
            ];
        }

        return [
            'attempted'     => false,
            'is_correct'    => null,
            'is_partial'    => false,
            'marks_awarded' => 0.0,
            'status_label'  => 'unattempted',
        ];
    }

    // =========================================================================
    // Empirical Exam-Calibrated Percentile & Cohort Blending
    // =========================================================================

    /**
     * Map raw marks & max_marks onto the canonical NTA/JEE/NEET empirical percentile curve.
     *
     * @return array{
     *   exam_stream:string,
     *   scaled_score:float,
     *   canonical_max_marks:float,
     *   estimated_percentile:float,
     *   estimated_air_band:string,
     *   tier_label:string,
     *   cohort_blended:bool,
     *   cohort_size:int
     * }
     */
    public static function estimateEmpiricalPercentile(string $examStream, float $marksObtained, float $maxMarks): array
    {
        $stream       = self::normalizeExamStream($examStream);
        $canonicalMax = self::CANONICAL_MAX_MARKS[$stream] ?? 300.0;
        $curve        = self::EMPIRICAL_PERCENTILE_CURVES[$stream] ?? self::EMPIRICAL_PERCENTILE_CURVES['JEE_MAIN'];

        $ratio       = $maxMarks > 0.0 ? ($marksObtained / $maxMarks) : 0.0;
        $scaledScore = round($ratio * $canonicalMax, 2);

        $pct = self::interpolateCurve($curve, $scaledScore);
        $pct = round(max(0.100, min(100.000, $pct)), 3);

        $pool = self::CANDIDATE_POOL[$stream] ?? 1000000;
        $estRank = max(1, (int) round(((100.0 - $pct) / 100.0) * $pool));
        $airBand = self::formatAirBand($estRank, $stream);
        $tier    = self::classifyPercentileTier($pct, $stream);

        return [
            'exam_stream'          => $stream,
            'scaled_score'         => $scaledScore,
            'canonical_max_marks'  => $canonicalMax,
            'estimated_percentile' => $pct,
            'estimated_air'        => $estRank,
            'estimated_air_band'   => $airBand,
            'tier_label'           => $tier,
            'cohort_blended'       => false,
            'cohort_size'          => 0,
        ];
    }

    /**
     * Blend empirical NTA curve with real CNM cohort distribution when >= 10 submitted attempts exist.
     */
    public function estimatePercentileWithCohort(string $examStream, float $marksObtained, float $maxMarks, int $testId): array
    {
        $result = self::estimateEmpiricalPercentile($examStream, $marksObtained, $maxMarks);
        $scores = $this->repo->getSubmittedScoresForTest($testId);
        $n      = count($scores);

        if ($n >= self::COHORT_BLEND_MIN_ATTEMPTS) {
            $leCount = 0;
            foreach ($scores as $s) {
                if ($s <= $marksObtained + 1e-6) {
                    $leCount++;
                }
            }
            $cohortPct = round(($leCount / $n) * 100.0, 3);
            $weight    = min(0.70, 0.30 + (($n - self::COHORT_BLEND_MIN_ATTEMPTS) * 0.01));
            $blended   = round((($result['estimated_percentile'] * (1.0 - $weight)) + ($cohortPct * $weight)), 3);
            $blended   = max(0.100, min(100.000, $blended));

            $pool = self::CANDIDATE_POOL[$result['exam_stream']] ?? 1000000;
            $estRank = max(1, (int) round(((100.0 - $blended) / 100.0) * $pool));

            $result['empirical_percentile'] = $result['estimated_percentile'];
            $result['cohort_percentile']    = $cohortPct;
            $result['estimated_percentile'] = $blended;
            $result['estimated_air']        = $estRank;
            $result['estimated_air_band']   = self::formatAirBand($estRank, $result['exam_stream']);
            $result['tier_label']           = self::classifyPercentileTier($blended, $result['exam_stream']);
            $result['cohort_blended']       = true;
            $result['cohort_size']          = $n;
        }

        return $result;
    }

    protected static function interpolateCurve(array $curve, float $x): float
    {
        if ($x >= $curve[0][0]) {
            return (float) $curve[0][1];
        }
        $lastIdx = count($curve) - 1;
        if ($x <= $curve[$lastIdx][0]) {
            return (float) $curve[$lastIdx][1];
        }

        for ($i = 0; $i < $lastIdx; $i++) {
            [$xHi, $yHi] = $curve[$i];
            [$xLo, $yLo] = $curve[$i + 1];
            if ($x <= $xHi && $x >= $xLo) {
                $span = $xHi - $xLo;
                if ($span <= 0.0) {
                    return (float) $yHi;
                }
                $t = ($x - $xLo) / $span;
                return $yLo + ($t * ($yHi - $yLo));
            }
        }
        return (float) $curve[$lastIdx][1];
    }

    protected static function formatAirBand(int $rank, string $stream): string
    {
        if ($rank <= 500) {
            return 'Projected AIR < 500';
        }
        if ($rank <= 2000) {
            return 'Projected AIR 500 – 2,000';
        }
        if ($rank <= 5000) {
            return 'Projected AIR 2,000 – 5,000';
        }
        if ($rank <= 15000) {
            return 'Projected AIR 5,000 – 15,000';
        }
        if ($rank <= 40000) {
            return 'Projected AIR 15,000 – 40,000';
        }
        if ($rank <= 100000) {
            return 'Projected AIR 40,000 – 1,00,000';
        }
        if ($stream === 'NEET' && $rank <= 250000) {
            return 'Projected AIR 1,00,000 – 2,50,000';
        }
        return 'Projected AIR 1,00,000+ (Foundation Zone)';
    }

    protected static function classifyPercentileTier(float $pct, string $stream): string
    {
        if ($stream === 'JEE_ADVANCED') {
            if ($pct >= 98.5) return 'IIT Top-Branch Zone (Diamond)';
            if ($pct >= 95.0) return 'IIT Selection Zone (Platinum)';
            if ($pct >= 88.0) return 'IIT Qualifying Borderline (Gold)';
            if ($pct >= 75.0) return 'Advancing Core (Silver)';
            return 'Foundation Builder (Bronze)';
        }
        if ($stream === 'NEET') {
            if ($pct >= 99.3) return 'AIIMS / Top Govt MBBS Zone (Diamond)';
            if ($pct >= 97.5) return 'State Govt MBBS Zone (Platinum)';
            if ($pct >= 92.0) return 'Competitive Medical Zone (Gold)';
            if ($pct >= 78.0) return 'Developing Contender (Silver)';
            return 'Foundation Builder (Bronze)';
        }
        // JEE_MAIN
        if ($pct >= 99.0) return 'Top NIT / IIIT CSE Zone (Diamond)';
        if ($pct >= 97.0) return 'NIT Core / JEE Adv Safe (Platinum)';
        if ($pct >= 93.0) return 'JEE Adv Qualifying Zone (Gold)';
        if ($pct >= 82.0) return 'Competitive Developing (Silver)';
        return 'Foundation Builder (Bronze)';
    }

    // =========================================================================
    // Exam Lifecycle Operations
    // =========================================================================

    public function getCatalogPayload(int $currentUserId, int $targetStudentId, bool $isParentView = false, ?string $examStream = null): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_home_preview');
        $this->repo->ensureStarterBankSeeded();

        $tests         = $this->repo->listPublishedTests($examStream);
        $activeAttempt = $this->repo->findActiveAttemptForStudent($targetStudentId);
        $history       = $this->repo->listAttemptsForStudent($targetStudentId, 20);

        return [
            'tests'          => $tests,
            'active_attempt' => $activeAttempt,
            'history'        => $history,
            'is_parent_view' => $isParentView,
        ];
    }

    public function startAttempt(int $studentId, int $testId): array
    {
        $this->repo->ensureStarterBankSeeded();
        $test = $this->repo->getTestById($testId);
        if (!$test) {
            throw new InvalidArgumentException('Requested CBT mock test was not found.');
        }

        // Resume existing in-progress attempt on the same test if not expired
        $existing = $this->repo->findActiveAttemptForStudent($studentId, $testId);
        if ($existing) {
            $rem = $this->computeRemainingSeconds($existing, $test);
            if ($rem > 0) {
                return [
                    'attempt' => $this->presentAttempt($existing, $test, false),
                    'resumed' => true,
                    'created' => false,
                ];
            }
            // Expired — finalize automatically before starting a fresh attempt
            $this->submitAttempt((string) $existing['attempt_uid'], $studentId);
        }

        $questions   = $this->repo->getTestQuestions($testId);
        $questionIds = array_map(static fn(array $q): int => (int) $q['id'], $questions);
        if (empty($questionIds)) {
            throw new RuntimeException('CBT test contains no mapped questions.', 500);
        }

        $maxMarks = (float) $test['max_marks'];
        if ($maxMarks <= 0.0) {
            $maxMarks = array_reduce($questions, static fn(float $acc, array $q): float => $acc + (float) $q['marks_correct'], 0.0);
        }

        $attempt = $this->repo->createAttempt($testId, $studentId, $maxMarks, $questionIds);

        return [
            'attempt' => $this->presentAttempt($attempt, $test, false),
            'resumed' => false,
            'created' => true,
        ];
    }

    public function getAttemptState(string $attemptUid, int $studentId, bool $isParentView = false): array
    {
        $attempt = $this->repo->getAttemptByUid($attemptUid);
        if (!$attempt) {
            throw new RuntimeException('CBT attempt not found.', 404);
        }
        if ((int) $attempt['student_id'] !== $studentId) {
            throw new RuntimeException('Access denied: Cross-student CBT attempt access is forbidden.', 403);
        }

        $test = $this->repo->getTestById((int) $attempt['test_id']);
        if (!$test) {
            throw new RuntimeException('Associated CBT test blueprint not found.', 404);
        }

        // Auto-submit if server timer has elapsed
        if ($attempt['status'] === CbtExamRepository::STATUS_IN_PROGRESS && $this->computeRemainingSeconds($attempt, $test) <= 0) {
            return $this->submitAttempt($attemptUid, $studentId);
        }

        return $this->presentAttempt($attempt, $test, $isParentView);
    }

    /**
     * Save or update a student's question response and 5-state NTA palette state.
     */
    public function saveResponse(string $attemptUid, int $studentId, array $payload): array
    {
        $attempt = $this->repo->getAttemptByUid($attemptUid, $studentId);
        if (!$attempt) {
            throw new RuntimeException('CBT attempt not found.', 404);
        }
        if ($attempt['status'] !== CbtExamRepository::STATUS_IN_PROGRESS) {
            throw new RuntimeException('CBT attempt is already sealed and cannot be modified.', 409);
        }

        $test = $this->repo->getTestById((int) $attempt['test_id']);
        if (!$test) {
            throw new RuntimeException('CBT test not found.', 404);
        }
        if ($this->computeRemainingSeconds($attempt, $test) <= 0) {
            $sealed = $this->submitAttempt($attemptUid, $studentId);
            return [
                'auto_submitted' => true,
                'attempt'        => $sealed,
            ];
        }

        $questionId = (int) ($payload['question_id'] ?? 0);
        if ($questionId <= 0) {
            throw new InvalidArgumentException('Valid question_id is required.');
        }

        $action     = strtolower(trim((string) ($payload['action'] ?? 'save')));
        $response   = $payload['response'] ?? null;
        $timeDelta  = (int) ($payload['time_spent_delta'] ?? $payload['time_spent_seconds'] ?? 0);

        $hasAnswer = $this->hasNonEmptyResponse($response);

        // Determine exact 5-state NTA state from action or explicit nta_state
        $explicitState = isset($payload['nta_state']) ? strtolower(trim((string) $payload['nta_state'])) : '';
        if ($explicitState !== '' && in_array($explicitState, CbtExamRepository::VALID_NTA_STATES, true)) {
            $ntaState = $explicitState;
            if (!$hasAnswer && in_array($ntaState, [CbtExamRepository::STATE_ANSWERED, CbtExamRepository::STATE_ANSWERED_AND_MARKED], true)) {
                $ntaState = ($ntaState === CbtExamRepository::STATE_ANSWERED_AND_MARKED)
                    ? CbtExamRepository::STATE_MARKED_REVIEW
                    : CbtExamRepository::STATE_NOT_ANSWERED;
            }
        } else {
            $ntaState = match ($action) {
                'clear' => CbtExamRepository::STATE_NOT_ANSWERED,
                'mark_review', 'mark_for_review' => $hasAnswer
                    ? CbtExamRepository::STATE_ANSWERED_AND_MARKED
                    : CbtExamRepository::STATE_MARKED_REVIEW,
                'visit' => $hasAnswer ? CbtExamRepository::STATE_ANSWERED : CbtExamRepository::STATE_NOT_ANSWERED,
                default => $hasAnswer ? CbtExamRepository::STATE_ANSWERED : CbtExamRepository::STATE_NOT_ANSWERED,
            };
        }

        if ($action === 'clear') {
            $response = null;
        }

        $savedRow = $this->repo->upsertResponse((int) $attempt['id'], $questionId, $ntaState, $response, $timeDelta);

        return [
            'auto_submitted' => false,
            'saved_response' => $savedRow,
            'palette_counts' => $this->computePaletteCounts((int) $attempt['id']),
            'remaining_seconds' => $this->computeRemainingSeconds($attempt, $test),
        ];
    }

    /**
     * Grade and permanently seal a CBT attempt (idempotent if already submitted).
     */
    public function submitAttempt(string $attemptUid, int $studentId): array
    {
        $attempt = $this->repo->getAttemptByUid($attemptUid, $studentId);
        if (!$attempt) {
            throw new RuntimeException('CBT attempt not found.', 404);
        }

        $test = $this->repo->getTestById((int) $attempt['test_id']);
        if (!$test) {
            throw new RuntimeException('Associated CBT test not found.', 404);
        }

        if ($attempt['status'] === CbtExamRepository::STATUS_SUBMITTED) {
            return $this->presentAttempt($attempt, $test, false);
        }

        $questions     = $this->repo->getTestQuestions((int) $test['id']);
        $responsesMap  = $this->repo->getResponsesForAttempt((int) $attempt['id']);
        $markingScheme = (array) ($test['marking_scheme'] ?? []);

        $gradedResponses   = [];
        $subjectBreakdown  = [];
        $totalMarks        = 0.0;
        $maxMarks          = 0.0;
        $totalAttempted    = 0;
        $totalCorrect      = 0;
        $totalPartial      = 0;
        $totalIncorrect    = 0;
        $totalUnattempted  = 0;

        foreach ($questions as $q) {
            $qid      = (int) $q['id'];
            $subj     = (string) $q['subject'];
            $respRow  = $responsesMap[$qid] ?? null;
            $ntaState = (string) ($respRow['nta_state'] ?? CbtExamRepository::STATE_NOT_VISITED);
            $respData = $respRow['response'] ?? null;

            $grade = self::scoreResponse($q, $respData, $ntaState, $markingScheme);
            $gradedResponses[$qid] = $grade;

            $qMax       = (float) $q['marks_correct'];
            $maxMarks  += $qMax;
            $totalMarks += (float) $grade['marks_awarded'];

            if (!isset($subjectBreakdown[$subj])) {
                $subjectBreakdown[$subj] = [
                    'subject'       => $subj,
                    'total'         => 0,
                    'attempted'     => 0,
                    'correct'       => 0,
                    'partial'       => 0,
                    'incorrect'     => 0,
                    'unattempted'   => 0,
                    'marks'         => 0.0,
                    'max_marks'     => 0.0,
                    'accuracy_pct'  => 0.0,
                ];
            }

            $subjectBreakdown[$subj]['total']++;
            $subjectBreakdown[$subj]['max_marks'] += $qMax;
            $subjectBreakdown[$subj]['marks']     += (float) $grade['marks_awarded'];

            if (!$grade['attempted']) {
                $totalUnattempted++;
                $subjectBreakdown[$subj]['unattempted']++;
            } else {
                $totalAttempted++;
                $subjectBreakdown[$subj]['attempted']++;
                if ($grade['is_correct'] === 1) {
                    $totalCorrect++;
                    $subjectBreakdown[$subj]['correct']++;
                } elseif (!empty($grade['is_partial'])) {
                    $totalPartial++;
                    $subjectBreakdown[$subj]['partial']++;
                } else {
                    $totalIncorrect++;
                    $subjectBreakdown[$subj]['incorrect']++;
                }
            }
        }

        foreach ($subjectBreakdown as &$sb) {
            $sb['marks']        = round($sb['marks'], 2);
            $sb['max_marks']    = round($sb['max_marks'], 2);
            $sb['accuracy_pct'] = $sb['attempted'] > 0
                ? round((($sb['correct'] + ($sb['partial'] * 0.5)) / $sb['attempted']) * 100.0, 1)
                : 0.0;
        }
        unset($sb);

        $accuracyPct = $totalAttempted > 0
            ? round((($totalCorrect + ($totalPartial * 0.5)) / $totalAttempted) * 100.0, 2)
            : 0.0;

        $startedTs      = strtotime((string) $attempt['started_at'] . ' UTC') ?: time();
        $durationLimit  = max(60, (int) $test['duration_minutes'] * 60);
        $elapsedSeconds = max(0, min($durationLimit, time() - $startedTs));

        $percentileInfo = $this->estimatePercentileWithCohort(
            (string) $test['exam_stream'],
            $totalMarks,
            $maxMarks,
            (int) $test['id']
        );

        $sealed = $this->repo->finalizeAttempt((int) $attempt['id'], $gradedResponses, [
            'elapsed_seconds'      => $elapsedSeconds,
            'total_marks'          => round($totalMarks, 2),
            'max_marks'            => round($maxMarks, 2),
            'accuracy_pct'         => $accuracyPct,
            'estimated_percentile' => $percentileInfo['estimated_percentile'],
            'subject_breakdown'    => [
                'subjects'   => array_values($subjectBreakdown),
                'summary'    => [
                    'total_questions' => count($questions),
                    'attempted'       => $totalAttempted,
                    'correct'         => $totalCorrect,
                    'partial'         => $totalPartial,
                    'incorrect'       => $totalIncorrect,
                    'unattempted'     => $totalUnattempted,
                ],
                'percentile' => $percentileInfo,
            ],
        ]);

        return $this->presentAttempt($sealed, $test, false);
    }

    protected function computeRemainingSeconds(array $attempt, array $test): int
    {
        if (($attempt['status'] ?? '') !== CbtExamRepository::STATUS_IN_PROGRESS) {
            return 0;
        }
        $startedTs = strtotime((string) ($attempt['started_at'] ?? '') . ' UTC') ?: time();
        $duration  = max(60, (int) ($test['duration_minutes'] ?? 180) * 60);
        return max(0, $duration - max(0, time() - $startedTs));
    }

    protected function hasNonEmptyResponse(mixed $response): bool
    {
        if ($response === null || $response === '') {
            return false;
        }
        if (is_array($response)) {
            if (isset($response['option'])) {
                return trim((string) $response['option']) !== '';
            }
            if (isset($response['value'])) {
                return trim((string) $response['value']) !== '';
            }
            if (isset($response['options']) && is_array($response['options'])) {
                return count(array_filter($response['options'], static fn($v): bool => trim((string) $v) !== '')) > 0;
            }
            return count(array_filter($response, static fn($v): bool => $v !== null && $v !== '')) > 0;
        }
        return trim((string) $response) !== '';
    }

    protected function computePaletteCounts(int $attemptId): array
    {
        $counts = [
            CbtExamRepository::STATE_NOT_VISITED         => 0,
            CbtExamRepository::STATE_NOT_ANSWERED        => 0,
            CbtExamRepository::STATE_ANSWERED            => 0,
            CbtExamRepository::STATE_MARKED_REVIEW       => 0,
            CbtExamRepository::STATE_ANSWERED_AND_MARKED => 0,
        ];
        foreach ($this->repo->getResponsesForAttempt($attemptId) as $r) {
            $st = (string) ($r['nta_state'] ?? CbtExamRepository::STATE_NOT_VISITED);
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
        }
        return $counts;
    }

    /**
     * Present attempt safely.
     * SECURITY: Never exposes `correct_answer` or `solution_en`/`solution_hi` while `in_progress`!
     */
    protected function presentAttempt(array $attempt, array $test, bool $isParentView): array
    {
        $isSubmitted  = ($attempt['status'] === CbtExamRepository::STATUS_SUBMITTED);
        $questions    = $this->repo->getTestQuestions((int) $test['id']);
        $responsesMap = $this->repo->getResponsesForAttempt((int) $attempt['id']);

        $paletteCounts = [
            CbtExamRepository::STATE_NOT_VISITED         => 0,
            CbtExamRepository::STATE_NOT_ANSWERED        => 0,
            CbtExamRepository::STATE_ANSWERED            => 0,
            CbtExamRepository::STATE_MARKED_REVIEW       => 0,
            CbtExamRepository::STATE_ANSWERED_AND_MARKED => 0,
        ];

        $presentedQuestions = [];
        foreach ($questions as $q) {
            $qid      = (int) $q['id'];
            $r        = $responsesMap[$qid] ?? null;
            $ntaState = (string) ($r['nta_state'] ?? CbtExamRepository::STATE_NOT_VISITED);
            if (isset($paletteCounts[$ntaState])) {
                $paletteCounts[$ntaState]++;
            }

            if ($isParentView) {
                continue;
            }

            $qOut = [
                'id'                 => $qid,
                'question_uid'       => (string) $q['question_uid'],
                'question_order'     => (int) $q['question_order'],
                'subject'            => (string) $q['subject'],
                'chapter_key'        => (string) $q['chapter_key'],
                'question_type'      => (string) $q['question_type'],
                'section_code'       => (string) $q['section_code'],
                'difficulty'         => (string) $q['difficulty'],
                'pyq_year'           => $q['pyq_year'],
                'stem_en'            => (string) $q['stem_en'],
                'stem_hi'            => (string) ($q['stem_hi'] ?? ''),
                'options'            => $q['options'],
                'diagram_url'        => $q['diagram_url'],
                'marks_correct'      => (float) $q['marks_correct'],
                'marks_negative'     => (float) $q['marks_negative'],
                'partial_marking'    => (int) $q['partial_marking'],
                'nta_state'          => $ntaState,
                'response'           => $r['response'] ?? null,
                'time_spent_seconds' => (int) ($r['time_spent_seconds'] ?? 0),
            ];

            if ($isSubmitted) {
                $qOut['correct_answer'] = $q['correct_answer'];
                $qOut['solution_en']    = (string) ($q['solution_en'] ?? '');
                $qOut['solution_hi']    = (string) ($q['solution_hi'] ?? '');
                $qOut['is_correct']     = $r['is_correct'] ?? null;
                $qOut['marks_awarded']  = (float) ($r['marks_awarded'] ?? 0.0);
            }

            $presentedQuestions[] = $qOut;
        }

        return [
            'attempt_uid'          => (string) $attempt['attempt_uid'],
            'test_id'              => (int) $test['id'],
            'test_slug'            => (string) $test['test_slug'],
            'title'                => (string) $test['title'],
            'exam_stream'          => (string) $test['exam_stream'],
            'blueprint_type'       => (string) $test['blueprint_type'],
            'duration_minutes'     => (int) $test['duration_minutes'],
            'remaining_seconds'    => $this->computeRemainingSeconds($attempt, $test),
            'elapsed_seconds'      => (int) $attempt['elapsed_seconds'],
            'status'               => (string) $attempt['status'],
            'started_at'           => $attempt['started_at'],
            'submitted_at'         => $attempt['submitted_at'],
            'total_marks'          => (float) $attempt['total_marks'],
            'max_marks'            => (float) $attempt['max_marks'],
            'accuracy_pct'         => (float) $attempt['accuracy_pct'],
            'estimated_percentile' => $attempt['estimated_percentile'],
            'subject_order'        => (array) ($test['subject_order'] ?? []),
            'marking_scheme'       => (array) ($test['marking_scheme'] ?? []),
            'subject_breakdown'    => $attempt['subject_breakdown'],
            'palette_counts'       => $paletteCounts,
            'speed_accuracy'       => $isSubmitted
                ? self::computeSpeedAccuracyAnalytics(
                    $presentedQuestions,
                    self::deriveTargetSecondsPerQuestion((int) ($test['duration_minutes'] ?? 0), count($questions))
                )
                : self::emptySpeedAccuracyAnalytics(),
            'questions'            => $presentedQuestions,
            'is_parent_view'       => $isParentView,
        ];
    }

    /**
     * Derive a reasonable target pace in seconds per question from test duration (clamped 45-180s).
     */
    public static function deriveTargetSecondsPerQuestion(int $durationMinutes, int $questionCount): int
    {
        if ($durationMinutes <= 0 || $questionCount <= 0) {
            return 90;
        }
        $avg = (int) round(($durationMinutes * 60) / $questionCount);
        return max(45, min(180, $avg));
    }

    /**
     * Return an honest empty Speed-vs-Accuracy structure when 0 timed attempts exist.
     */
    public static function emptySpeedAccuracyAnalytics(int $targetSecPerQuestion = 90): array
    {
        return [
            'has_timing_data'            => false,
            'timed_questions_count'      => 0,
            'target_seconds_per_question'=> $targetSecPerQuestion,
            'avg_seconds_per_question'   => 0.0,
            'total_time_seconds'         => 0,
            'quadrants'                  => [
                'fast_accurate'      => ['label' => 'Fast + Accurate', 'count' => 0, 'pct' => 0.0],
                'fast_silly_mistake' => ['label' => 'Fast + Silly Mistake', 'count' => 0, 'pct' => 0.0],
                'slow_accurate'      => ['label' => 'Slow + Accurate', 'count' => 0, 'pct' => 0.0],
                'slow_wrong'         => ['label' => 'Slow + Wrong', 'count' => 0, 'pct' => 0.0],
            ],
            'questions'                  => [],
        ];
    }

    /**
     * Compute per-question timing & 4-quadrant Speed vs Accuracy breakdown from real response timings.
     */
    public static function computeSpeedAccuracyAnalytics(array $questions, int $targetSecPerQuestion = 90): array
    {
        $threshold = max(30, min(300, $targetSecPerQuestion));
        $quadrants = [
            'fast_accurate'      => ['label' => 'Fast + Accurate', 'count' => 0, 'pct' => 0.0],
            'fast_silly_mistake' => ['label' => 'Fast + Silly Mistake', 'count' => 0, 'pct' => 0.0],
            'slow_accurate'      => ['label' => 'Slow + Accurate', 'count' => 0, 'pct' => 0.0],
            'slow_wrong'         => ['label' => 'Slow + Wrong', 'count' => 0, 'pct' => 0.0],
        ];

        $timedRows = [];
        $totalSec = 0;

        foreach ($questions as $q) {
            $sec = (int) ($q['time_spent_seconds'] ?? 0);
            $ntaState = (string) ($q['nta_state'] ?? '');
            $isAttempted = in_array($ntaState, [CbtExamRepository::STATE_ANSWERED, CbtExamRepository::STATE_ANSWERED_AND_MARKED], true)
                || ($q['is_correct'] ?? null) !== null;

            if ($sec <= 0 || !$isAttempted) {
                continue;
            }

            $isCorrect = !empty($q['is_correct']) && ((int) $q['is_correct'] === 1 || $q['is_correct'] === true);
            $isFast = ($sec <= $threshold);

            if ($isFast && $isCorrect) {
                $quadKey = 'fast_accurate';
            } elseif ($isFast && !$isCorrect) {
                $quadKey = 'fast_silly_mistake';
            } elseif (!$isFast && $isCorrect) {
                $quadKey = 'slow_accurate';
            } else {
                $quadKey = 'slow_wrong';
            }

            $quadrants[$quadKey]['count']++;
            $totalSec += $sec;

            $timedRows[] = [
                'question_id'        => (int) ($q['question_id'] ?? ($q['id'] ?? 0)),
                'question_no'        => (int) ($q['question_no'] ?? 0),
                'subject'            => (string) ($q['subject'] ?? 'General'),
                'chapter_key'        => (string) ($q['chapter_key'] ?? ''),
                'time_spent_seconds' => $sec,
                'is_correct'         => $isCorrect,
                'marks_awarded'      => isset($q['marks_awarded']) ? (float) $q['marks_awarded'] : 0.0,
                'quadrant'           => $quadKey,
                'quadrant_label'     => $quadrants[$quadKey]['label'],
            ];
        }

        $timedCount = count($timedRows);
        if ($timedCount === 0) {
            return self::emptySpeedAccuracyAnalytics($threshold);
        }

        foreach ($quadrants as $k => $quad) {
            $quadrants[$k]['pct'] = round(($quad['count'] / $timedCount) * 100, 1);
        }

        return [
            'has_timing_data'             => true,
            'timed_questions_count'       => $timedCount,
            'target_seconds_per_question' => $threshold,
            'avg_seconds_per_question'    => round($totalSec / $timedCount, 1),
            'total_time_seconds'          => $totalSec,
            'quadrants'                   => $quadrants,
            'questions'                   => $timedRows,
        ];
    }

    /**
     * Load real per-question CBT timing analytics across a student's submitted CBT attempts.
     */
    public function getStudentCbtTimeAnalytics(int $studentId, int $limitAttempts = 10): array
    {
        if ($studentId <= 0 || !$this->repo->isSchemaInstalled()) {
            return self::emptySpeedAccuracyAnalytics();
        }

        global $wpdb;
        $attemptsTable  = $wpdb->prefix . 'cnm_cbt_attempts';
        $responsesTable = $wpdb->prefix . 'cnm_cbt_responses';
        $questionsTable = $wpdb->prefix . 'cnm_cbt_questions';

        $limit = max(1, min(30, $limitAttempts));
        $attemptIds = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM `{$attemptsTable}` WHERE student_id = %d AND status = %s ORDER BY id DESC LIMIT %d",
            $studentId,
            CbtExamRepository::STATUS_SUBMITTED,
            $limit
        ));

        if (!is_array($attemptIds) || empty($attemptIds)) {
            return self::emptySpeedAccuracyAnalytics();
        }

        $placeholders = implode(',', array_fill(0, count($attemptIds), '%d'));
        $params = array_map('intval', $attemptIds);
        $sql = "SELECT r.question_id, r.nta_state, r.time_spent_seconds, r.is_correct, r.marks_awarded,
                       q.subject, q.chapter_key
                FROM `{$responsesTable}` r
                INNER JOIN `{$questionsTable}` q ON q.id = r.question_id
                WHERE r.attempt_id IN ({$placeholders})
                  AND r.time_spent_seconds > 0
                ORDER BY r.id DESC
                LIMIT 250";
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);

        if (!is_array($rows) || empty($rows)) {
            return self::emptySpeedAccuracyAnalytics();
        }

        return self::computeSpeedAccuracyAnalytics($rows, 90);
    }
}
