<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Rise;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * RISE Rehearsal Repository (Slice 8: Timed Rehearsal Engine)
 *
 * Persists server-timed rehearsals, setup checklists, frozen questions, student responses,
 * flags, score summaries, and post-exam debrief reflections in `wp_cnm_rise_rehearsal_attempts`.
 *
 * Architectural & Academic Rules:
 * 1. Fails closed (503) if the canonical schema table is missing.
 * 2. Server is the sole authority on time: `started_at` (UTC) + `duration_seconds` decide expiry.
 * 3. Idempotent action_id replay with payload hash ledger checked BEFORE any state mutation.
 * 4. Optimistic concurrency with `expected_revision` preventing stale-tab overwrite (409).
 * 5. Strict student privacy: all student queries scoped by student_id; parent viewers get read-only summaries.
 * 6. Questions snapshot is frozen upon creation; `correct_choice_id` is never exposed in live examination.
 * 7. Immutable original attempt: once submitted/expired, score summary is permanently sealed.
 * 8. Clean separation: scored outcomes and student-reported debrief reflection are kept strictly separated.
 */
class RiseRehearsalRepository
{
    public const STATUS_SETUP       = 'setup';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED   = 'submitted';
    public const STATUS_EXPIRED     = 'expired';
    public const STATUS_ABANDONED   = 'abandoned';

    public const DEFAULT_DURATION   = 1800; // 30 minutes
    public const MIN_DURATION       = 300;  // 5 minutes
    public const MAX_DURATION       = 10800; // 3 hours

    public const MARK_CORRECT     = 4.00;
    public const MARK_INCORRECT   = -1.00;
    public const MARK_UNATTEMPTED = 0.00;

    protected wpdb $wpdb;
    protected string $table;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->table = $this->wpdb->prefix . 'cnm_rise_rehearsal_attempts';
    }

    /**
     * Fail closed if the database table is not present.
     */
    public function assertSchema(): void
    {
        $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $this->table));
        if ($found !== $this->table) {
            throw new RuntimeException('RISE rehearsal engine is unavailable: schema is not installed.', 503);
        }
    }

    public function getTableName(): string
    {
        return $this->table;
    }

    /**
     * Coordinate mutations under a named database lock.
     */
    protected function withLock(string $key, callable $cb, int $timeout = 5)
    {
        $got = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        if ((int)$got !== 1) {
            throw new RuntimeException('Rehearsal engine is busy. Please retry.', 409);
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

    protected function ts(?string $utc): int
    {
        if (empty($utc)) {
            return 0;
        }
        $t = strtotime($utc . ' UTC');
        return $t === false ? 0 : (int)$t;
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
    // Curated Rehearsal Templates Pool
    // -------------------------------------------------------------------------

    /**
     * Authoritative curated templates providing structured rehearsal blueprints.
     */
    public function getCuratedTemplates(): array
    {
        return [
            [
                'template_id'     => 'reh_jee_phy_mechanics',
                'title'           => 'JEE Physics · Mechanics & Kinematics Rehearsal',
                'exam_type'       => 'JEE',
                'rehearsal_type'  => 'sectional',
                'subject'         => 'Physics',
                'duration_seconds'=> 1800, // 30 mins
                'marking_rules'   => ['correct' => 4.00, 'incorrect' => -1.00, 'unattempted' => 0.00],
                'syllabus_topics' => [
                    'Kinematics in 1D & 2D',
                    "Newton's Laws of Motion & Friction",
                    'Work, Power & Energy',
                    'Circular Motion & Centripetal Acceleration',
                ],
                'environment_checklist' => [
                    'Clear desk of notes and mobile devices',
                    'A4 rough work scratchpad and pen ready',
                    'Dedicated timer display visible',
                    '30 minutes uninterrupted environment',
                ],
                'questions'       => [
                    [
                        'id'                => 101,
                        'question_text'     => 'A particle starts from rest with constant acceleration. If it covers distance s1 in the first 10 seconds and s2 in the next 10 seconds, what is the ratio s2 / s1?',
                        'choices'           => [
                            ['id' => 'a', 'text' => '1'],
                            ['id' => 'b', 'text' => '2'],
                            ['id' => 'c', 'text' => '3'],
                            ['id' => 'd', 'text' => '4'],
                        ],
                        'correct_choice_id' => 'c',
                        'explanation'       => 'Distance in first t seconds is s1 = 0.5*a*(10)^2 = 50a. Distance in 20 seconds is 0.5*a*(20)^2 = 200a. Thus s2 = 200a - 50a = 150a. Ratio s2/s1 = 150a/50a = 3.',
                        'subject'           => 'Physics',
                        'topic'             => 'Kinematics',
                    ],
                    [
                        'id'                => 102,
                        'question_text'     => 'A block of mass 2 kg is placed on a rough horizontal surface with coefficient of static friction mu_s = 0.4. A horizontal force of 6 N is applied. What is the frictional force acting on the block? (g = 10 m/s^2)',
                        'choices'           => [
                            ['id' => 'a', 'text' => '6 N'],
                            ['id' => 'b', 'text' => '8 N'],
                            ['id' => 'c', 'text' => '2 N'],
                            ['id' => 'd', 'text' => '0 N'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Maximum limiting static friction f_max = mu_s * N = 0.4 * (2 * 10) = 8 N. Since applied force (6 N) is less than f_max (8 N), static friction self-adjusts to equal the applied force = 6 N.',
                        'subject'           => 'Physics',
                        'topic'             => 'Laws of Motion',
                    ],
                    [
                        'id'                => 103,
                        'question_text'     => 'A force F = (3x^2 + 2x) N acts on a body moving along the x-axis. What is the work done in moving the body from x = 1 m to x = 3 m?',
                        'choices'           => [
                            ['id' => 'a', 'text' => '34 J'],
                            ['id' => 'b', 'text' => '26 J'],
                            ['id' => 'c', 'text' => '18 J'],
                            ['id' => 'd', 'text' => '42 J'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Work W = integral(1 to 3) (3x^2 + 2x) dx = [x^3 + x^2](1 to 3) = (27 + 9) - (1 + 1) = 36 - 2 = 34 Joules.',
                        'subject'           => 'Physics',
                        'topic'             => 'Work, Power & Energy',
                    ],
                    [
                        'id'                => 104,
                        'question_text'     => 'A car travels along a circular track of radius 50 m. If the coefficient of friction is 0.5, what is the maximum speed the car can achieve without skidding? (g = 9.8 m/s^2)',
                        'choices'           => [
                            ['id' => 'a', 'text' => '15.65 m/s'],
                            ['id' => 'b', 'text' => '12.45 m/s'],
                            ['id' => 'c', 'text' => '18.20 m/s'],
                            ['id' => 'd', 'text' => '9.80 m/s'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'v_max = sqrt(mu * g * r) = sqrt(0.5 * 9.8 * 50) = sqrt(245) approx 15.65 m/s.',
                        'subject'           => 'Physics',
                        'topic'             => 'Circular Motion',
                    ],
                    [
                        'id'                => 105,
                        'question_text'     => 'A bullet of mass 10 g leaves a rifle with velocity 400 m/s. If the rifle mass is 4 kg, what is the recoil velocity of the rifle?',
                        'choices'           => [
                            ['id' => 'a', 'text' => '-1.0 m/s'],
                            ['id' => 'b', 'text' => '-2.5 m/s'],
                            ['id' => 'c', 'text' => '-0.5 m/s'],
                            ['id' => 'd', 'text' => '-4.0 m/s'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'By conservation of linear momentum: m_bullet * v_bullet + M_rifle * V_recoil = 0 => (0.010 kg * 400 m/s) + (4 kg * V_recoil) = 0 => 4 + 4*V = 0 => V = -1.0 m/s.',
                        'subject'           => 'Physics',
                        'topic'             => 'Momentum Conservation',
                    ],
                    [
                        'id'                => 106,
                        'question_text'     => 'A spring of force constant k is cut into two equal halves. What is the force constant of each half?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'k / 2'],
                            ['id' => 'b', 'text' => 'k'],
                            ['id' => 'c', 'text' => '2k'],
                            ['id' => 'd', 'text' => '4k'],
                        ],
                        'correct_choice_id' => 'c',
                        'explanation'       => 'Spring constant is inversely proportional to spring length (k * L = constant). When length is halved (L/2), the force constant doubles to 2k.',
                        'subject'           => 'Physics',
                        'topic'             => 'Oscillations & Springs',
                    ],
                ],
            ],
            [
                'template_id'     => 'reh_jee_math_calculus',
                'title'           => 'JEE Mathematics · Differential & Integral Calculus',
                'exam_type'       => 'JEE',
                'rehearsal_type'  => 'sectional',
                'subject'         => 'Mathematics',
                'duration_seconds'=> 2700, // 45 mins
                'marking_rules'   => ['correct' => 4.00, 'incorrect' => -1.00, 'unattempted' => 0.00],
                'syllabus_topics' => [
                    'Limits, Continuity & Differentiability',
                    'Derivatives as Rate Measures & Tangents',
                    'Definite Integrals & Area Under Curves',
                    'First Order Differential Equations',
                ],
                'environment_checklist' => [
                    'Quiet room with zero notifications',
                    'Plain paper for calculation graphs',
                    'No CAS or calculator assistance',
                ],
                'questions'       => [
                    [
                        'id'                => 201,
                        'question_text'     => 'Evaluate lim (x -> 0) of (sin(3x) - 3x) / x^3.',
                        'choices'           => [
                            ['id' => 'a', 'text' => '-9/2'],
                            ['id' => 'b', 'text' => '-9'],
                            ['id' => 'c', 'text' => '-3/2'],
                            ['id' => 'd', 'text' => '0'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Using Taylor expansion: sin(3x) = 3x - (3x)^3/6 + O(x^5) = 3x - 27x^3/6. Then (sin(3x) - 3x)/x^3 = -27/6 = -9/2.',
                        'subject'           => 'Mathematics',
                        'topic'             => 'Limits',
                    ],
                    [
                        'id'                => 202,
                        'question_text'     => 'Find the slope of the tangent to the curve y = x^3 - 3x + 2 at the point where x = 2.',
                        'choices'           => [
                            ['id' => 'a', 'text' => '9'],
                            ['id' => 'b', 'text' => '6'],
                            ['id' => 'c', 'text' => '12'],
                            ['id' => 'd', 'text' => '3'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'dy/dx = 3x^2 - 3. At x = 2, dy/dx = 3(4) - 3 = 12 - 3 = 9.',
                        'subject'           => 'Mathematics',
                        'topic'             => 'Application of Derivatives',
                    ],
                    [
                        'id'                => 203,
                        'question_text'     => 'Evaluate the definite integral: integral from 0 to pi/2 of (sin x) / (sin x + cos x) dx.',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'pi / 4'],
                            ['id' => 'b', 'text' => 'pi / 2'],
                            ['id' => 'c', 'text' => '1'],
                            ['id' => 'd', 'text' => '0'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'By property integral(0 to a) f(x) dx = integral(0 to a) f(a-x) dx: 2I = integral(0 to pi/2) 1 dx = pi/2 => I = pi/4.',
                        'subject'           => 'Mathematics',
                        'topic'             => 'Definite Integrals',
                    ],
                    [
                        'id'                => 204,
                        'question_text'     => 'What is the general solution of the differential equation dy/dx + y = e^(-x)?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'y = (x + C) e^(-x)'],
                            ['id' => 'b', 'text' => 'y = x e^x + C'],
                            ['id' => 'c', 'text' => 'y = e^(-x) + C'],
                            ['id' => 'd', 'text' => 'y = (x^2 / 2 + C) e^(-x)'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Integrating factor IF = e^(integral 1 dx) = e^x. y * e^x = integral (e^(-x) * e^x) dx = integral 1 dx = x + C. Therefore y = (x + C) e^(-x).',
                        'subject'           => 'Mathematics',
                        'topic'             => 'Differential Equations',
                    ],
                    [
                        'id'                => 205,
                        'question_text'     => 'If f(x) = |x - 1| + |x - 2|, at which points is f(x) not differentiable?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'x = 1 and x = 2'],
                            ['id' => 'b', 'text' => 'Only x = 1'],
                            ['id' => 'c', 'text' => 'Only x = 2'],
                            ['id' => 'd', 'text' => 'Differentiable everywhere'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'The function has sharp corner points at x = 1 and x = 2 where the left-hand derivative and right-hand derivative do not match.',
                        'subject'           => 'Mathematics',
                        'topic'             => 'Continuity & Differentiability',
                    ],
                    [
                        'id'                => 206,
                        'question_text'     => 'The area bounded by the parabola y^2 = 4x and the line x = 1 is:',
                        'choices'           => [
                            ['id' => 'a', 'text' => '8 / 3'],
                            ['id' => 'b', 'text' => '4 / 3'],
                            ['id' => 'c', 'text' => '16 / 3'],
                            ['id' => 'd', 'text' => '2 / 3'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Area = 2 * integral(0 to 1) 2*sqrt(x) dx = 4 * [ (2/3) * x^(3/2) ](0 to 1) = 8/3.',
                        'subject'           => 'Mathematics',
                        'topic'             => 'Area Under Curves',
                    ],
                ],
            ],
            [
                'template_id'     => 'reh_jee_chem_sprint',
                'title'           => 'JEE Chemistry · Physical & Organic Speed Sprint',
                'exam_type'       => 'JEE',
                'rehearsal_type'  => 'speed',
                'subject'         => 'Chemistry',
                'duration_seconds'=> 1200, // 20 mins
                'marking_rules'   => ['correct' => 4.00, 'incorrect' => -1.00, 'unattempted' => 0.00],
                'syllabus_topics' => [
                    'Chemical Thermodynamics & Hess Law',
                    'Chemical Kinetics & Rate Constants',
                    'Reaction Mechanisms & Electrophiles',
                ],
                'environment_checklist' => [
                    'Periodic table available for reference',
                    '20 minute speed sprint test mode',
                ],
                'questions'       => [
                    [
                        'id'                => 301,
                        'question_text'     => 'For a first-order reaction with rate constant k = 0.693 min^-1, how much time is required for 75% completion?',
                        'choices'           => [
                            ['id' => 'a', 'text' => '2 minutes'],
                            ['id' => 'b', 'text' => '1 minute'],
                            ['id' => 'c', 'text' => '4 minutes'],
                            ['id' => 'd', 'text' => '0.5 minutes'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Half life t_1/2 = 0.693 / k = 0.693 / 0.693 = 1 min. 75% completion takes two half-lives = 2 * 1 = 2 minutes.',
                        'subject'           => 'Chemistry',
                        'topic'             => 'Chemical Kinetics',
                    ],
                    [
                        'id'                => 302,
                        'question_text'     => 'Which of the following carbocations is most stable?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'Triphenylmethyl carbocation (Ph3C+)'],
                            ['id' => 'b', 'text' => 'tert-Butyl carbocation ((CH3)3C+)'],
                            ['id' => 'c', 'text' => 'Isopropyl carbocation ((CH3)2CH+)'],
                            ['id' => 'd', 'text' => 'Benzyl carbocation (PhCH2+)'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Ph3C+ is stabilized by extensive resonance across three phenyl rings (9 canonical forms) making it extraordinarily stable.',
                        'subject'           => 'Chemistry',
                        'topic'             => 'Organic Mechanisms',
                    ],
                    [
                        'id'                => 303,
                        'question_text'     => 'For an isolated system undergoing a spontaneous process, the change in entropy delta S is always:',
                        'choices'           => [
                            ['id' => 'a', 'text' => '> 0 (positive)'],
                            ['id' => 'b', 'text' => '< 0 (negative)'],
                            ['id' => 'c', 'text' => '= 0 (zero)'],
                            ['id' => 'd', 'text' => 'Undefined'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'By the Second Law of Thermodynamics, in an isolated system any spontaneous process increases total entropy: delta S_univ > 0.',
                        'subject'           => 'Chemistry',
                        'topic'             => 'Thermodynamics',
                    ],
                    [
                        'id'                => 304,
                        'question_text'     => 'Which of the following compounds exhibits optical isomerism?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'Lactic acid (2-hydroxypropanoic acid)'],
                            ['id' => 'b', 'text' => 'Acetic acid'],
                            ['id' => 'c', 'text' => 'Acetone'],
                            ['id' => 'd', 'text' => 'Propanoic acid'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Lactic acid has a chiral carbon bonded to four distinct groups (-H, -CH3, -OH, -COOH), exhibiting non-superimposable mirror images.',
                        'subject'           => 'Chemistry',
                        'topic'             => 'Stereochemistry',
                    ],
                ],
            ],
            [
                'template_id'     => 'reh_neet_bio_physio',
                'title'           => 'NEET Biology · Cell Biology & Physiology Rehearsal',
                'exam_type'       => 'NEET',
                'rehearsal_type'  => 'sectional',
                'subject'         => 'Biology',
                'duration_seconds'=> 1800, // 30 mins
                'marking_rules'   => ['correct' => 4.00, 'incorrect' => -1.00, 'unattempted' => 0.00],
                'syllabus_topics' => [
                    'Cell Membrane Structure & Transport',
                    'Enzymes & Cellular Respiration',
                    'Human Endocrine Coordination',
                ],
                'environment_checklist' => [
                    'NCERT terminology reference',
                    'Standard exam lighting and seating',
                ],
                'questions'       => [
                    [
                        'id'                => 401,
                        'question_text'     => 'Which organelle is known as the site of oxidative phosphorylation in eukaryotic cells?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'Inner mitochondrial membrane'],
                            ['id' => 'b', 'text' => 'Ribosome'],
                            ['id' => 'c', 'text' => 'Endoplasmic reticulum'],
                            ['id' => 'd', 'text' => 'Golgi apparatus'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'The inner mitochondrial membrane contains the electron transport chain and ATP synthase complexes for oxidative phosphorylation.',
                        'subject'           => 'Biology',
                        'topic'             => 'Cellular Respiration',
                    ],
                    [
                        'id'                => 402,
                        'question_text'     => 'Which hormone is secreted by the alpha cells of the Islets of Langerhans?',
                        'choices'           => [
                            ['id' => 'a', 'text' => 'Glucagon'],
                            ['id' => 'b', 'text' => 'Insulin'],
                            ['id' => 'c', 'text' => 'Somatostatin'],
                            ['id' => 'd', 'text' => 'Thyroxine'],
                        ],
                        'correct_choice_id' => 'a',
                        'explanation'       => 'Alpha cells produce glucagon to increase blood glucose; beta cells secrete insulin.',
                        'subject'           => 'Biology',
                        'topic'             => 'Endocrine System',
                    ],
                ],
            ],
        ];
    }

    public function findTemplateById(string $templateId): ?array
    {
        foreach ($this->getCuratedTemplates() as $t) {
            if ($t['template_id'] === $templateId) {
                return $t;
            }
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Reads
    // -------------------------------------------------------------------------

    public function getRowByUid(string $uid, int $studentId): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE attempt_uid = %s AND student_id = %d LIMIT 1",
            $uid,
            $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    public function getRowByUidAnyStudent(string $uid): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE attempt_uid = %s LIMIT 1",
            $uid
        ), ARRAY_A);
        return $row ?: null;
    }

    public function findActiveForStudent(int $studentId): ?array
    {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->table}
             WHERE student_id = %d AND status IN (%s, %s)
             ORDER BY id DESC LIMIT 1",
            $studentId,
            self::STATUS_SETUP,
            self::STATUS_IN_PROGRESS
        ), ARRAY_A);

        if (!empty($rows)) {
            $row = $rows[0];
            return $this->settleTimeoutIfExpired($row);
        }
        return null;
    }

    public function listForStudent(int $studentId, int $limit = 20): array
    {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE student_id = %d ORDER BY id DESC LIMIT %d",
            $studentId,
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    public function remainingSeconds(array $row): int
    {
        if (($row['status'] ?? '') !== self::STATUS_IN_PROGRESS) {
            return 0;
        }
        $elapsed = max(0, $this->now() - $this->ts($row['started_at'] ?? null));
        return max(0, (int)$row['duration_seconds'] - $elapsed);
    }

    /**
     * If an in_progress rehearsal has run out of time on the server, auto-expire it.
     */
    public function settleTimeoutIfExpired(array $row): array
    {
        if (($row['status'] ?? '') !== self::STATUS_IN_PROGRESS) {
            return $row;
        }
        $rem = $this->remainingSeconds($row);
        if ($rem <= 0) {
            // Auto finalize as expired with grading of current responses
            return $this->finalizeAttempt($row, self::STATUS_EXPIRED);
        }
        return $row;
    }

    /**
     * Student-safe projection.
     * Crucial Security Rule:
     * While attempt is 'setup' or 'in_progress', questions NEVER expose 'correct_choice_id' or 'explanation'!
     */
    public function present(array $row, bool $isParentView = false): array
    {
        $status = (string)$row['status'];
        $isInProgress = ($status === self::STATUS_IN_PROGRESS || $status === self::STATUS_SETUP);

        $summary = [
            'attempt_uid'       => (string)$row['attempt_uid'],
            'student_id'        => (int)$row['student_id'],
            'rehearsal_id'      => (int)$row['rehearsal_id'],
            'title'             => (string)$row['title'],
            'exam_type'         => (string)$row['exam_type'],
            'rehearsal_type'    => (string)$row['rehearsal_type'],
            'status'            => $status,
            'duration_seconds'  => (int)$row['duration_seconds'],
            'remaining_seconds' => $this->remainingSeconds($row),
            'elapsed_seconds'   => (int)$row['elapsed_seconds'],
            'version'           => (int)$row['version'],
            'started_at'        => $row['started_at'],
            'submitted_at'      => $row['submitted_at'],
            'setup_checklist'   => json_decode((string)($row['setup_checklist_json'] ?? ''), true) ?: [],
            'marking_rules'     => json_decode((string)($row['marking_rules_json'] ?? ''), true) ?: [],
            'score_summary'     => json_decode((string)($row['score_summary_json'] ?? ''), true) ?: null,
            'debrief_reflection'=> json_decode((string)($row['debrief_reflection_json'] ?? ''), true) ?: null,
            'score_obtained'    => (float)$row['score_obtained'],
            'max_score'         => (float)$row['max_score'],
        ];

        // Question count
        $snapshot = json_decode((string)($row['questions_snapshot_json'] ?? ''), true) ?: [];
        $summary['question_count'] = count($snapshot);

        if ($isParentView) {
            $summary['read_only'] = true;
            $summary['is_parent_view'] = true;
            // Parents get scores & completed debrief, but not live question details
            return $summary;
        }

        $responses = json_decode((string)($row['responses_json'] ?? ''), true) ?: [];
        $flags     = json_decode((string)($row['flags_json'] ?? ''), true) ?: [];

        $questions = [];
        foreach ($snapshot as $q) {
            $qid = (int)$q['id'];
            $qData = [
                'id'            => $qid,
                'question_text' => (string)$q['question_text'],
                'choices'       => array_map(fn($c) => ['id' => (string)$c['id'], 'text' => (string)$c['text']], (array)($q['choices'] ?? [])),
                'subject'       => (string)($q['subject'] ?? ''),
                'topic'         => (string)($q['topic'] ?? ''),
                'selected_choice_id' => isset($responses[(string)$qid]['choice_id']) ? (string)$responses[(string)$qid]['choice_id'] : null,
                'is_flagged'    => in_array($qid, $flags, true),
            ];

            // If exam is completed, show correct choices and explanations for review
            if (!$isInProgress) {
                $qData['correct_choice_id'] = (string)($q['correct_choice_id'] ?? '');
                $qData['explanation']       = (string)($q['explanation'] ?? '');
                $qData['is_correct']        = ($qData['selected_choice_id'] !== null && $qData['selected_choice_id'] === $qData['correct_choice_id']);
            }

            $questions[] = $qData;
        }

        $summary['questions'] = $questions;
        $summary['flags']     = $flags;
        $summary['answered_count'] = count(array_filter($responses, fn($r) => !empty($r['choice_id'])));

        return $summary;
    }

    // -------------------------------------------------------------------------
    // Writes
    // -------------------------------------------------------------------------

    /**
     * Start a new rehearsal or resume existing active attempt.
     */
    public function start(
        int $studentId,
        array $params,
        string $actionId,
        ?int $expectedRevision = null,
        bool $isFixture = false
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);

        $templateId = sanitize_text_field((string)($params['template_id'] ?? ''));
        $title      = sanitize_text_field((string)($params['title'] ?? ''));
        $examType   = sanitize_text_field((string)($params['exam_type'] ?? 'JEE'));
        $rehearsalType = sanitize_text_field((string)($params['rehearsal_type'] ?? 'sectional'));
        $duration   = (int)($params['duration_seconds'] ?? self::DEFAULT_DURATION);
        $duration   = max(self::MIN_DURATION, min(self::MAX_DURATION, $duration));

        $checklist  = (array)($params['setup_checklist'] ?? []);

        // Resolve blueprint / questions
        $template = null;
        if (!empty($templateId)) {
            $template = $this->findTemplateById($templateId);
        }
        if (!$template && empty($params['questions'])) {
            // Default to JEE Physics mechanics
            $template = $this->getCuratedTemplates()[0];
        }

        if ($template) {
            if ($title === '') {
                $title = (string)$template['title'];
            }
            if (!isset($params['exam_type'])) {
                $examType = (string)$template['exam_type'];
            }
            if (!isset($params['rehearsal_type'])) {
                $rehearsalType = (string)$template['rehearsal_type'];
            }
            if (!isset($params['duration_seconds'])) {
                $duration = (int)$template['duration_seconds'];
            }
            $markingRules = $template['marking_rules'];
            $snapshot = $template['questions'];
        } else {
            $markingRules = (array)($params['marking_rules'] ?? [
                'correct' => self::MARK_CORRECT,
                'incorrect' => self::MARK_INCORRECT,
                'unattempted' => self::MARK_UNATTEMPTED,
            ]);
            $snapshot = (array)($params['questions'] ?? []);
        }

        if (empty($snapshot)) {
            throw new InvalidArgumentException('Rehearsal must contain at least one question.');
        }

        $hash = self::payloadHash('start', [
            'template_id'     => $templateId,
            'title'           => $title,
            'exam_type'       => $examType,
            'rehearsal_type'  => $rehearsalType,
            'duration_seconds'=> $duration,
        ]);

        $uid = 'reh_' . substr(hash('sha256', $studentId . '|' . $actionId), 0, 32);

        return $this->withLock("cnm_rise_start_{$studentId}", function () use (
            $studentId, $actionId, $hash, $uid, $title, $examType, $rehearsalType, $duration,
            $checklist, $markingRules, $snapshot, $isFixture, $expectedRevision
        ) {
            // 1. Replay check BEFORE mutation
            $byUid = $this->getRowByUid($uid, $studentId);
            if ($byUid) {
                $entry = $this->findLedger($byUid, $actionId);
                if ($entry && ($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different payload.', 409);
                }
                $byUid = $this->settleTimeoutIfExpired($byUid);
                return [
                    'rehearsal'         => $byUid,
                    'created'           => false,
                    'resumed'           => false,
                    'idempotent_replay' => true,
                ];
            }

            // 2. Active attempt check (resume single server clock)
            $active = $this->findActiveForStudent($studentId);
            if ($active && in_array($active['status'], [self::STATUS_SETUP, self::STATUS_IN_PROGRESS], true)) {
                return [
                    'rehearsal'         => $active,
                    'created'           => false,
                    'resumed'           => true,
                    'idempotent_replay' => false,
                ];
            }

            // 3. Insert new attempt in 'in_progress' with active server clock
            $now = $this->now();
            $maxScore = count($snapshot) * ($markingRules['correct'] ?? self::MARK_CORRECT);
            $ledger = [
                ['action_id' => $actionId, 'op' => 'start', 'hash' => $hash, 'at' => $this->utc($now)],
            ];

            $insertData = [
                'attempt_uid'             => $uid,
                'student_id'              => $studentId,
                'rehearsal_id'            => 0,
                'rehearsal_type'          => $rehearsalType,
                'title'                   => $title,
                'exam_type'               => $examType,
                'duration_seconds'        => $duration,
                'elapsed_seconds'         => 0,
                'status'                  => self::STATUS_IN_PROGRESS,
                'setup_checklist_json'    => wp_json_encode($checklist),
                'marking_rules_json'      => wp_json_encode($markingRules),
                'questions_snapshot_json' => wp_json_encode($snapshot),
                'responses_json'          => wp_json_encode(new \stdClass()),
                'flags_json'              => wp_json_encode([]),
                'score_obtained'          => 0.00,
                'max_score'               => $maxScore,
                'version'                 => 1,
                'action_id'               => $actionId,
                'action_ledger_json'      => wp_json_encode($ledger),
                'started_at'              => $this->utc($now),
                'is_test_fixture'         => $isFixture ? 1 : 0,
            ];

            $ok = $this->wpdb->insert($this->table, $insertData);
            if ($ok === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to start rehearsal: ' . $this->wpdb->last_error, 500);
            }

            return [
                'rehearsal'         => $this->getRowByUid($uid, $studentId),
                'created'           => true,
                'resumed'           => false,
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Record a student choice response for a question.
     */
    public function recordAnswer(
        int $studentId,
        string $uid,
        int $questionId,
        string $choiceId,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $choiceId = sanitize_key($choiceId);

        $hash = self::payloadHash('answer', ['question_id' => $questionId, 'choice_id' => $choiceId]);

        return $this->withLock("cnm_rise_att_{$studentId}_{$uid}", function () use (
            $studentId, $uid, $questionId, $choiceId, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Rehearsal attempt not found.', 404);
            }

            // 1. Replay check
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different answer payload.', 409);
                }
                return [
                    'rehearsal'         => $row,
                    'idempotent_replay' => true,
                ];
            }

            // 2. Concurrency revision check
            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale rehearsal revision. Please reload.', 409);
            }

            // 3. Expiry / status check
            $row = $this->settleTimeoutIfExpired($row);
            if ($row['status'] !== self::STATUS_IN_PROGRESS) {
                throw new RuntimeException('Rehearsal is not in progress (status: ' . $row['status'] . '). Answers cannot be modified.', 409);
            }

            // 4. Update responses
            $responses = json_decode((string)($row['responses_json'] ?? ''), true) ?: [];
            $now = $this->now();
            $responses[(string)$questionId] = [
                'choice_id'   => $choiceId,
                'answered_at' => $this->utc($now),
            ];

            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'answer', 'hash' => $hash, 'at' => $this->utc($now)];

            $elapsed = max(0, $now - $this->ts($row['started_at'] ?? null));

            $updated = $this->wpdb->update($this->table, [
                'responses_json'    => wp_json_encode($responses),
                'elapsed_seconds'   => $elapsed,
                'version'           => $newVersion,
                'action_id'         => $actionId,
                'action_ledger_json'=> wp_json_encode($ledger),
            ], [
                'attempt_uid'       => $uid,
                'student_id'        => $studentId,
                'version'           => (int)$row['version'],
            ]);

            if ($updated === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to save answer.', 500);
            }

            return [
                'rehearsal'         => $this->getRowByUid($uid, $studentId),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Toggle flag on a question for review.
     */
    public function toggleFlag(
        int $studentId,
        string $uid,
        int $questionId,
        bool $flagged,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('flag', ['question_id' => $questionId, 'flagged' => $flagged]);

        return $this->withLock("cnm_rise_att_{$studentId}_{$uid}", function () use (
            $studentId, $uid, $questionId, $flagged, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Rehearsal attempt not found.', 404);
            }

            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different flag payload.', 409);
                }
                return ['rehearsal' => $row, 'idempotent_replay' => true];
            }

            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale rehearsal revision. Please reload.', 409);
            }

            $row = $this->settleTimeoutIfExpired($row);
            if ($row['status'] !== self::STATUS_IN_PROGRESS) {
                throw new RuntimeException('Rehearsal is not in progress. Flags cannot be modified.', 409);
            }

            $flags = json_decode((string)($row['flags_json'] ?? ''), true) ?: [];
            if ($flagged) {
                if (!in_array($questionId, $flags, true)) {
                    $flags[] = $questionId;
                }
            } else {
                $flags = array_values(array_filter($flags, fn($id) => (int)$id !== $questionId));
            }

            $now = $this->now();
            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'flag', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'flags_json'        => wp_json_encode($flags),
                'version'           => $newVersion,
                'action_id'         => $actionId,
                'action_ledger_json'=> wp_json_encode($ledger),
            ], [
                'attempt_uid'       => $uid,
                'student_id'        => $studentId,
                'version'           => (int)$row['version'],
            ]);

            return [
                'rehearsal'         => $this->getRowByUid($uid, $studentId),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Submit and finalize attempt with authoritative scoring.
     */
    public function submit(
        int $studentId,
        string $uid,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('submit', ['uid' => $uid]);

        return $this->withLock("cnm_rise_att_{$studentId}_{$uid}", function () use (
            $studentId, $uid, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Rehearsal attempt not found.', 404);
            }

            // Replay check
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different submit payload.', 409);
                }
                return ['rehearsal' => $row, 'idempotent_replay' => true];
            }

            // Revision check
            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale rehearsal revision. Please reload.', 409);
            }

            // Immutable original attempt check: if already submitted, return it
            if ($row['status'] === self::STATUS_SUBMITTED || $row['status'] === self::STATUS_EXPIRED) {
                return ['rehearsal' => $row, 'idempotent_replay' => false];
            }

            return [
                'rehearsal'         => $this->finalizeAttempt($row, self::STATUS_SUBMITTED, $actionId, $hash),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Grade questions against frozen snapshot and record final scores.
     */
    protected function finalizeAttempt(
        array $row,
        string $finalStatus,
        string $actionId = '',
        string $hash = ''
    ): array {
        $snapshot = json_decode((string)($row['questions_snapshot_json'] ?? ''), true) ?: [];
        $responses = json_decode((string)($row['responses_json'] ?? ''), true) ?: [];
        $rules = json_decode((string)($row['marking_rules_json'] ?? ''), true) ?: [];

        $markCorrect = (float)($rules['correct'] ?? self::MARK_CORRECT);
        $markIncorrect = (float)($rules['incorrect'] ?? self::MARK_INCORRECT);
        $markUnattempted = (float)($rules['unattempted'] ?? self::MARK_UNATTEMPTED);

        $correctCount = 0;
        $incorrectCount = 0;
        $unattemptedCount = 0;
        $scoreObtained = 0.00;

        foreach ($snapshot as $q) {
            $qid = (string)$q['id'];
            $correctChoice = (string)($q['correct_choice_id'] ?? '');

            if (isset($responses[$qid]) && !empty($responses[$qid]['choice_id'])) {
                $chosen = (string)$responses[$qid]['choice_id'];
                if ($chosen === $correctChoice) {
                    $correctCount++;
                    $scoreObtained += $markCorrect;
                } else {
                    $incorrectCount++;
                    $scoreObtained += $markIncorrect;
                }
            } else {
                $unattemptedCount++;
                $scoreObtained += $markUnattempted;
            }
        }

        $maxScore = count($snapshot) * $markCorrect;
        $attempted = $correctCount + $incorrectCount;
        $accuracyPct = $attempted > 0 ? round(($correctCount / $attempted) * 100, 1) : 0.0;
        $pct = $maxScore > 0 ? round(($scoreObtained / $maxScore) * 100, 1) : 0.0;

        $summary = [
            'correct_count'     => $correctCount,
            'incorrect_count'   => $incorrectCount,
            'unattempted_count' => $unattemptedCount,
            'attempted_count'   => $attempted,
            'accuracy_pct'      => $accuracyPct,
            'score_obtained'    => $scoreObtained,
            'max_score'         => $maxScore,
            'percentage'        => $pct,
        ];

        $now = $this->now();
        $elapsed = min((int)$row['duration_seconds'], max(0, $now - $this->ts($row['started_at'] ?? null)));
        $newVersion = (int)$row['version'] + 1;

        $ledger = $this->ledger($row);
        if ($actionId !== '') {
            $ledger[] = ['action_id' => $actionId, 'op' => 'submit', 'hash' => $hash, 'at' => $this->utc($now)];
        }

        $this->wpdb->update($this->table, [
            'status'              => $finalStatus,
            'score_obtained'      => $scoreObtained,
            'max_score'           => $maxScore,
            'elapsed_seconds'     => $elapsed,
            'score_summary_json'  => wp_json_encode($summary),
            'submitted_at'        => $this->utc($now),
            'version'             => $newVersion,
            'action_id'           => $actionId ?: (string)$row['action_id'],
            'action_ledger_json'  => wp_json_encode($ledger),
        ], [
            'id' => (int)$row['id'],
        ]);

        return $this->getRowByUid((string)$row['attempt_uid'], (int)$row['student_id']);
    }

    /**
     * Save student post-exam debrief self-reflection.
     * Cleanly separated from scored performance outcomes!
     */
    public function recordDebrief(
        int $studentId,
        string $uid,
        array $reflection,
        string $actionId,
        ?int $expectedRevision = null
    ): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('debrief', $reflection);

        return $this->withLock("cnm_rise_att_{$studentId}_{$uid}", function () use (
            $studentId, $uid, $reflection, $actionId, $hash, $expectedRevision
        ) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Rehearsal attempt not found.', 404);
            }

            // Replay check
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id already used with different debrief payload.', 409);
                }
                return ['rehearsal' => $row, 'idempotent_replay' => true];
            }

            // Revision check
            if ($expectedRevision !== null && $expectedRevision !== (int)$row['version']) {
                throw new RuntimeException('Stale rehearsal revision. Please reload.', 409);
            }

            if (!in_array($row['status'], [self::STATUS_SUBMITTED, self::STATUS_EXPIRED], true)) {
                throw new RuntimeException('Debrief reflection can only be submitted after exam completion.', 409);
            }

            $sanitized = [
                'pressure_rating'   => max(1, min(5, (int)($reflection['pressure_rating'] ?? 3))),
                'focus_rating'      => max(1, min(5, (int)($reflection['focus_rating'] ?? 3))),
                'pacing_reflection' => in_array($reflection['pacing_reflection'] ?? '', ['too_slow', 'balanced', 'rushed'], true)
                    ? $reflection['pacing_reflection']
                    : 'balanced',
                'worked_notes'      => sanitize_textarea_field((string)($reflection['worked_notes'] ?? '')),
                'blocker_notes'     => sanitize_textarea_field((string)($reflection['blocker_notes'] ?? '')),
                'recorded_at'       => $this->utc($this->now()),
            ];

            $now = $this->now();
            $newVersion = (int)$row['version'] + 1;
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'op' => 'debrief', 'hash' => $hash, 'at' => $this->utc($now)];

            $this->wpdb->update($this->table, [
                'debrief_reflection_json' => wp_json_encode($sanitized),
                'version'                 => $newVersion,
                'action_id'               => $actionId,
                'action_ledger_json'      => wp_json_encode($ledger),
            ], [
                'attempt_uid' => $uid,
                'student_id'  => $studentId,
                'version'     => (int)$row['version'],
            ]);

            return [
                'rehearsal'         => $this->getRowByUid($uid, $studentId),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Compute aggregated performance debrief & pacing analytics.
     * All metrics include explicit denominators and honest statistics.
     * For parent views, private reflective notes are redacted.
     */
    public function getDebriefAnalytics(int $studentId, bool $isParentView = false): array
    {
        $this->assertSchema();
        $rows = $this->listForStudent($studentId, 50);

        $completed = array_filter($rows, fn($r) => in_array($r['status'], [
            self::STATUS_SUBMITTED,
            self::STATUS_EXPIRED,
        ], true));

        $totalCompleted = count($completed);
        $totalQuestionsAttempted = 0;
        $totalQuestionsSnapshot = 0;
        $totalCorrect = 0;
        $totalIncorrect = 0;
        $totalUnattempted = 0;
        $totalScoreObtained = 0.00;
        $totalMaxScore = 0.00;
        $totalElapsedSeconds = 0;

        $pacingCounts = ['too_slow' => 0, 'balanced' => 0, 'rushed' => 0];
        $pressureSum = 0;
        $focusSum = 0;
        $ratedCount = 0;

        $recentDebriefs = [];

        foreach ($completed as $r) {
            $totalElapsedSeconds += (int)$r['elapsed_seconds'];
            $totalScoreObtained += (float)$r['score_obtained'];
            $totalMaxScore += (float)$r['max_score'];

            $summary = json_decode((string)($r['score_summary_json'] ?? ''), true) ?: [];
            $snapshot = json_decode((string)($r['questions_snapshot_json'] ?? ''), true) ?: [];
            $debrief = json_decode((string)($r['debrief_reflection_json'] ?? ''), true) ?: null;

            $qCount = count($snapshot);
            $totalQuestionsSnapshot += $qCount;

            $corr = (int)($summary['correct_count'] ?? 0);
            $inc = (int)($summary['incorrect_count'] ?? 0);
            $unatt = (int)($summary['unattempted_count'] ?? ($qCount - $corr - $inc));
            $att = (int)($summary['attempted_count'] ?? ($corr + $inc));

            $totalCorrect += $corr;
            $totalIncorrect += $inc;
            $totalUnattempted += $unatt;
            $totalQuestionsAttempted += $att;

            if ($debrief) {
                $pacing = $debrief['pacing_reflection'] ?? 'balanced';
                if (isset($pacingCounts[$pacing])) {
                    $pacingCounts[$pacing]++;
                }
                $pressureSum += (int)($debrief['pressure_rating'] ?? 3);
                $focusSum += (int)($debrief['focus_rating'] ?? 3);
                $ratedCount++;
            }

            $debriefEntry = [
                'attempt_uid'       => (string)$r['attempt_uid'],
                'title'             => (string)$r['title'],
                'exam_type'         => (string)$r['exam_type'],
                'rehearsal_type'    => (string)$r['rehearsal_type'],
                'submitted_at'      => $r['submitted_at'] ?? $r['created_at'],
                'elapsed_seconds'   => (int)$r['elapsed_seconds'],
                'score_obtained'    => (float)$r['score_obtained'],
                'max_score'         => (float)$r['max_score'],
                'correct_count'     => $corr,
                'incorrect_count'   => $inc,
                'unattempted_count' => $unatt,
                'accuracy_pct'      => (float)($summary['accuracy_pct'] ?? ($att > 0 ? round(($corr / $att) * 100, 1) : 0.0)),
            ];

            if ($isParentView) {
                $debriefEntry['debrief'] = $debrief ? [
                    'pressure_rating'   => (int)($debrief['pressure_rating'] ?? 3),
                    'focus_rating'      => (int)($debrief['focus_rating'] ?? 3),
                    'pacing_reflection' => (string)($debrief['pacing_reflection'] ?? 'balanced'),
                    'worked_notes'      => '[Private to student]',
                    'blocker_notes'     => '[Private to student]',
                ] : null;
            } else {
                $debriefEntry['debrief'] = $debrief;
            }

            $recentDebriefs[] = $debriefEntry;
        }

        $overallAccuracy = $totalQuestionsAttempted > 0 ? round(($totalCorrect / $totalQuestionsAttempted) * 100, 1) : 0.0;
        $overallScorePct = $totalMaxScore > 0 ? round(($totalScoreObtained / $totalMaxScore) * 100, 1) : 0.0;
        $avgTimePerQ = $totalQuestionsAttempted > 0 ? (int)round($totalElapsedSeconds / $totalQuestionsAttempted) : 0;
        $avgPressure = $ratedCount > 0 ? round($pressureSum / $ratedCount, 1) : 0.0;
        $avgFocus = $ratedCount > 0 ? round($focusSum / $ratedCount, 1) : 0.0;

        return [
            'total_completed_rehearsals' => $totalCompleted,
            'total_questions_attempted'  => $totalQuestionsAttempted,
            'total_questions_available'  => $totalQuestionsSnapshot,
            'total_correct'              => $totalCorrect,
            'total_incorrect'            => $totalIncorrect,
            'total_unattempted'          => $totalUnattempted,
            'accuracy_percentage'        => $overallAccuracy,
            'accuracy_display'           => sprintf('%d of %d attempted correct (%.1f%%)', $totalCorrect, $totalQuestionsAttempted, $overallAccuracy),
            'total_score_obtained'       => $totalScoreObtained,
            'total_max_score'            => $totalMaxScore,
            'score_percentage'           => $overallScorePct,
            'score_display'              => sprintf('%.2f / %.2f total points (%.1f%%)', $totalScoreObtained, $totalMaxScore, $overallScorePct),
            'time_allocation'            => [
                'total_seconds'         => $totalElapsedSeconds,
                'total_formatted'       => $this->formatSeconds($totalElapsedSeconds),
                'avg_seconds_per_q'     => $avgTimePerQ,
            ],
            'pacing_distribution'        => $pacingCounts,
            'pressure_markers'           => [
                'rated_rehearsals_count' => $ratedCount,
                'avg_pressure_rating'    => $avgPressure,
                'avg_focus_rating'       => $avgFocus,
            ],
            'recent_debriefs'            => array_slice($recentDebriefs, 0, 15),
            'is_parent_view'             => $isParentView,
            'notice'                     => 'All debrief metrics derived strictly from actual completed attempts with explicit denominators.',
        ];
    }

    public function formatSeconds(int $seconds): string
    {
        $h = (int)floor($seconds / 3600);
        $m = (int)floor(($seconds % 3600) / 60);
        $s = $seconds % 60;
        if ($h > 0) {
            return sprintf('%dh %02dm', $h, $m);
        }
        return sprintf('%dm %02ds', $m, $s);
    }

    /**
     * Purge attempts for a student (for test fixture cleanup).
     */
    public function deleteAttemptsForStudent(int $studentId): int
    {
        return (int)$this->wpdb->query($this->wpdb->prepare(
            "DELETE FROM {$this->table} WHERE student_id = %d",
            $studentId
        ));
    }
}
