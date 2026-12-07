<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Commerce;

/**
 * Student Upgrade Persuasion & Honest Momentum Service
 *
 * Centralizes:
 * 1. Read-only personal momentum telemetry (focus minutes, rated chapters, streaks, wins, exam stream).
 * 2. 6-option Student Bottleneck Matcher definitions.
 * 3. Per-program deep-dive persuasion specs (all-5r, reconnect, reinforce, refocus, rewire, rise).
 * 4. Moment-of-intent subtool gate persuasion copy across all 18 Pro subtools.
 * 5. 7-Day Trial proof timeline, Parent-Shareable Summary, and Student & Parent FAQs.
 *
 * Guarantees:
 * - Strictly ZERO database writes on GET.
 * - Strictly ZERO mutations to `wp_cnm_universal_tool_states`.
 * - Strictly ZERO banned or guilt-inducing phrases (`StudentCopySafetyGuardrailTest` compliant).
 */
class StudentUpgradePersuasionService {
    public const VALID_DEEP_DIVE_SLUGS = [
        'all-5r',
        'reconnect',
        'reinforce',
        'refocus',
        'rewire',
        'rise',
    ];

    /**
     * Normalize exam code to 'JEE' or 'NEET'.
     */
    public static function normalizeExam(string $rawExam): string {
        return (stripos($rawExam, 'NEET') !== false) ? 'NEET' : 'JEE';
    }

    /**
     * Read-only student momentum & target summary. Zero DB writes.
     *
     * @param int $studentId
     * @return array{
     *     exam: string,
     *     chapter_total: int,
     *     target_rank: int,
     *     dream_college: string,
     *     focus_minutes: int,
     *     rated_chapters: int,
     *     streak_days: int,
     *     wins_count: int,
     *     has_logged_activity: bool
     * }
     */
    public static function getStudentMomentumSummary(int $studentId): array {
        $exam = 'JEE';
        $targetRank = 1000;
        $dreamCollege = 'IIT Bombay';
        $focusMinutes = 0;
        $ratedChapters = 0;
        $streakDays = 0;
        $winsCount = 0;

        if ($studentId > 0) {
            $rawExam = (string) get_user_meta($studentId, 'cnm_target_exam', true);
            $exam = self::normalizeExam($rawExam);

            $rawRank = (int) get_user_meta($studentId, 'cnm_target_rank', true);
            if ($rawRank > 0) {
                $targetRank = $rawRank;
            }

            $prefs = get_user_meta($studentId, 'cnm_student_preferences', true);
            if (is_array($prefs) && !empty($prefs['dream_college'])) {
                $dreamCollege = sanitize_text_field((string) $prefs['dream_college']);
            } else {
                $dreamCollege = ($exam === 'NEET') ? 'AIIMS New Delhi' : 'IIT Bombay';
            }

            global $wpdb;
            if ($wpdb instanceof \wpdb) {
                $p = $wpdb->prefix;
                try {
                    // 1. Confirmed focus minutes (read-only over duration_seconds)
                    $focusTbl = "{$p}cnm_focus_sessions";
                    $hasFocusTbl = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $focusTbl));
                    if ($hasFocusTbl === $focusTbl) {
                        $secs = (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT COALESCE(SUM(duration_seconds), 0) FROM {$focusTbl} WHERE student_id = %d AND (completion_status IS NULL OR completion_status != 'abandoned')",
                            $studentId
                        ));
                        $focusMinutes = (int) floor($secs / 60);
                    }

                    // 2. Streak days via authoritative StudentPulseService (read-only)
                    $pulseClass = '\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService';
                    if (class_exists($pulseClass)) {
                        $pulseSvc = new $pulseClass();
                        if (method_exists($pulseSvc, 'getPulseSnapshot')) {
                            $pulseSnap = $pulseSvc->getPulseSnapshot($studentId);
                            if (is_array($pulseSnap) && is_array($pulseSnap['xp_boost'] ?? null)) {
                                $streakDays = max(0, (int) ($pulseSnap['xp_boost']['streak_days'] ?? 0));
                            }
                        }
                    }

                    // 3. Win Vault count (read-only)
                    $winTbl = "{$p}cnm_win_vault";
                    $hasWinTbl = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $winTbl));
                    if ($hasWinTbl === $winTbl) {
                        $winsCount = max(0, (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*) FROM {$winTbl} WHERE student_id = %d",
                            $studentId
                        )));
                    }

                    // 4. Rank Snapshot rated chapters count (strictly read-only SELECT)
                    $utsTbl = "{$p}cnm_universal_tool_states";
                    $rsJson = $wpdb->get_var($wpdb->prepare(
                        "SELECT data FROM {$utsTbl} WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
                        $studentId
                    ));
                    if (is_string($rsJson) && $rsJson !== '') {
                        $decoded = json_decode($rsJson, true);
                        if (is_array($decoded)) {
                            $grades = $decoded['grades'] ?? ($decoded['chapters'] ?? []);
                            if (is_array($grades)) {
                                foreach ($grades as $val) {
                                    $g = is_array($val) ? (string) ($val['grade'] ?? '') : (string) $val;
                                    if (in_array(strtoupper($g), ['A', 'B', 'C', 'N/A'], true)) {
                                        $ratedChapters++;
                                    }
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Non-fatal fallback on read-only telemetry
                }
            }
        }

        $chapterTotal = ($exam === 'NEET') ? 88 : 78;

        return [
            'exam'                => $exam,
            'chapter_total'       => $chapterTotal,
            'target_rank'         => $targetRank,
            'dream_college'       => $dreamCollege,
            'focus_minutes'       => $focusMinutes,
            'rated_chapters'      => $ratedChapters,
            'streak_days'         => $streakDays,
            'wins_count'          => $winsCount,
            'has_logged_activity' => ($focusMinutes > 0 || $ratedChapters > 0 || $streakDays > 0 || $winsCount > 0),
        ];
    }

    /**
     * 6-Option Interactive Bottleneck Matcher for `/dashboard/upgrade` & `/plans`.
     *
     * @param string $exam
     * @return array<int, array<string, mixed>>
     */
    public static function getBottleneckMatcherDefinitions(string $exam = 'JEE'): array {
        $normExam = self::normalizeExam($exam);
        $chapters = ($normExam === 'NEET') ? 88 : 78;
        $paceTarget = ($normExam === 'NEET') ? '48s/question' : '90s/question';

        return [
            [
                'key'             => 'all-5r',
                'chip_label'      => 'Want one complete rank system',
                'program_label'   => 'CNM All-5R Pro Pass',
                'offer_code'      => 'full_cnm_pro',
                'deep_dive_slug'  => 'all-5r',
                'price_display'   => '₹14,999 / Year',
                'daily_cost'      => '~₹41 / day · Save ₹9,996 (40%)',
                'headline'        => 'Stop juggling 5 separate apps — connect every lecture, drill, plan, and mock into one calm daily routine.',
                'relief_copy'     => 'When your mock mistakes automatically schedule into your weekly plan, link back to exact concept moments, and adjust on low-energy days, daily prep feels calm and predictable.',
                'proof_bullets'   => [
                    "All {$chapters} canonical {$normExam} chapters across RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE",
                    'Saves ₹9,996/year vs. unlocking each program separately — plus Live Interactive Masterclasses included',
                    'Every chapter rating, focus minute, and mistake log works together in one shared student workspace',
                ],
            ],
            [
                'key'             => 'reconnect',
                'chip_label'      => 'Concepts fade after lectures',
                'program_label'   => 'RECONNECT Pro',
                'offer_code'      => 'reconnect_full',
                'deep_dive_slug'  => 'reconnect',
                'price_display'   => '₹4,999 / Year',
                'daily_cost'      => '~₹14 / day',
                'headline'        => 'Turn long passive lectures into visual intuition that sticks when twisted questions appear.',
                'relief_copy'     => 'Instead of re-watching 2-hour videos before every test, build crystal-clear first-principles understanding with interactive checkpoints and active-recall formula cards.',
                'proof_bullets'   => [
                    "Full animated concept lectures & derivation handbooks across {$chapters} {$normExam} syllabus chapters",
                    'Active-Recall Formula Occlusion cards + timestamped My Revisit List for rapid pre-mock revision',
                    'Direct Faculty Concept Doubts tied to the exact video second where a question arose',
                ],
            ],
            [
                'key'             => 'reinforce',
                'chip_label'      => 'Slow speed or negative marks',
                'program_label'   => 'REINFORCE Pro',
                'offer_code'      => 'reinforce_full',
                'deep_dive_slug'  => 'reinforce',
                'price_display'   => '₹4,999 / Year',
                'daily_cost'      => '~₹14 / day',
                'headline'        => 'Bridge the gap between understanding theory in class and solving unfamiliar problems on time.',
                'relief_copy'     => 'Stop losing marks to repeated calculation slips and trap options. Every wrong or assisted question automatically returns in spaced reassessments until you solve it independently.',
                'proof_bullets'   => [
                    "Timed Speed-Lab Drills calibrated to {$paceTarget} {$normExam} exam pacing",
                    'Stepwise problem-solving walkthroughs with progressive hints that preserve independent thinking',
                    'Automated Spaced Mistake Reassessment Queue + direct Faculty Execution Doubts',
                ],
            ],
            [
                'key'             => 'refocus',
                'chip_label'      => 'Timetables break by mid-week',
                'program_label'   => 'REFOCUS Pro',
                'offer_code'      => 'refocus_full',
                'deep_dive_slug'  => 'refocus',
                'price_display'   => '₹4,999 / Year',
                'daily_cost'      => '~₹14 / day',
                'headline'        => 'Wake up every morning knowing your highest-yield study move — realistic for your real schedule.',
                'relief_copy'     => 'No more rewriting unrealistic Sunday timetables. Your plan adapts to your coaching hours, balances all 3 subjects by exam weightage, and includes structured 1:1 mentor feedback.',
                'proof_bullets'   => [
                    "Capacity-bounded 90-Day Blueprint prioritizing high-weightage {$normExam} chapters first",
                    'Conflict-aware 7-Day Weekly Power Planner + Mock Autopsy marks-recovery scheduling',
                    'Guided Strategy Sessions + Weekly Review with opt-in 1:1 Mentor Feedback proposals',
                ],
            ],
            [
                'key'             => 'rewire',
                'chip_label'      => 'Overthinking & low-energy days',
                'program_label'   => 'REWIRE Pro',
                'offer_code'      => 'rewire_full',
                'deep_dive_slug'  => 'rewire',
                'price_display'   => '₹4,999 / Year',
                'daily_cost'      => '~₹14 / day',
                'headline'        => 'Protect your consistency on tough days so one exhausting afternoon never costs you a full week.',
                'relief_copy'     => 'A 100% private mental-steady workspace built for competitive exam pressure — capture recurring study patterns, quiet comparison stress, and reset calmly in minutes.',
                'proof_bullets'   => [
                    'Persistent Inner Study Script & Self-Definition builder to anchor steady exam confidence',
                    'Hourly Learning Ledger (Type A–D error habits) + 5-second Daily Win Log',
                    'Circle of Control worksheet & Study Pattern Bug Tracker — strictly private unless you share',
                ],
            ],
            [
                'key'             => 'rise',
                'chip_label'      => 'Panic in 3-hour mock exams',
                'program_label'   => 'RISE Pro',
                'offer_code'      => 'rise_full',
                'deep_dive_slug'  => 'rise',
                'price_display'   => '₹4,999 / Year',
                'daily_cost'      => '~₹14 / day',
                'headline'        => 'Walk into your actual 3-hour exam hall feeling calm, practiced, and in complete control of the clock.',
                'relief_copy'     => 'Many students know 80% of the paper at home yet lose 40+ marks to clock pressure in the hall. Rehearse under realistic NTA/CBT conditions until exam-day pacing becomes second nature.',
                'proof_bullets'   => [
                    "Full 180-minute NTA/CBT Timed Exam Rehearsals tailored to {$normExam} marking rules (+4 / -1)",
                    '4-Quadrant Speed-vs-Accuracy Debrief isolating time-traps from genuine concept gaps',
                    '72-Hour Post-Mock Error Autopsy + saved personal Exam-Day Round-1/Round-2 Pacing Plans',
                ],
            ],
        ];
    }

    /**
     * Authoritative Per-Program Deep-Dive Catalog for `/dashboard/upgrade/{program}`.
     *
     * @param string $exam
     * @return array<string, array<string, mixed>>
     */
    public static function getProgramDeepDiveCatalog(string $exam = 'JEE'): array {
        $normExam = self::normalizeExam($exam);
        $chapters = ($normExam === 'NEET') ? 88 : 78;
        $subjectsLabel = ($normExam === 'NEET') ? 'Physics, Chemistry & Biology' : 'Physics, Chemistry & Mathematics';
        $paceTarget = ($normExam === 'NEET') ? '48s/Q' : '90s/Q';

        return [
            'all-5r' => [
                'slug'            => 'all-5r',
                'program_code'    => 'full_cnm',
                'offer_code'      => 'full_cnm_pro',
                'tab_label'       => 'All-5R Pass · Save 40%',
                'badge'           => 'Best Value · Save ₹9,996',
                'eyebrow'         => "COMPLETE {$normExam} 5-PROGRAM OPERATING SYSTEM",
                'title'           => 'CNM All-5R Pro Pass — Every Tool, Every Chapter, One Calm Routine',
                'subtitle'        => "Unlock 100% of RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE across all {$chapters} {$normExam} chapters ({$subjectsLabel}) — plus Live Interactive Masterclasses — for 365 days.",
                'price'           => '₹14,999',
                'price_unit'      => '/ Year',
                'daily_cost'      => '~₹41 / day · Saves ₹9,996 vs. ₹24,995 separate',
                'workspace_url'   => '/dashboard#today',
                'before_after'    => [
                    [
                        'without' => 'Watching lectures in one app, solving random PDFs in another, and losing track of mock mistakes.',
                        'with'    => 'Closed-loop prep: every mock error schedules into your planner, links to targeted drills, and opens the exact concept visual.',
                    ],
                    [
                        'without' => 'Rebuilding ambitious timetables every Sunday that collapse under school or coaching load.',
                        'with'    => 'Capacity-aware 90-Day Blueprint + Light-Day MVD floor keeps your daily streak alive even on exhausting days.',
                    ],
                    [
                        'without' => 'Paying separately for concept courses, DPP banks, mentorship planners, and CBT test series (₹24,995+).',
                        'with'    => 'One transparent ₹14,999 annual pass (~₹41/day) unlocking all 5 programs + Live Faculty Masterclasses.',
                    ],
                ],
                'subtools'        => [
                    ['name' => 'RECONNECT Full Syllabus & Concept Doubts', 'tier' => 'Pro Unlocked', 'desc' => "Animated visual lectures, Formula Occlusion cards, My Revisit List, and Faculty Concept Doubts across {$chapters} chapters."],
                    ['name' => 'REINFORCE Practice Map, Drills & Reassessments', 'tier' => 'Pro Unlocked', 'desc' => "Stepwise DPP workspaces, {$paceTarget} timed Speed Drills, Spaced Mistake Reassessments, and Execution Doubts."],
                    ['name' => 'REFOCUS 90-Day Blueprint, Planner & Mentorship', 'tier' => 'Pro Unlocked', 'desc' => 'High-weightage 90-Day Blueprint, 7-Day Power Planner, Mock Autopsy, Strategy Sessions, and 1:1 Mentor Reviews.'],
                    ['name' => 'REWIRE Mindset Logs, Contracts & Reset Studio', 'tier' => 'Pro Unlocked', 'desc' => 'Private Inner Study Script, Type A–D Learning Ledger, Win Log, Circle of Control, and Study Bio-Reset.'],
                    ['name' => 'RISE 3-Hour NTA Rehearsals & 4-Quadrant Analytics', 'tier' => 'Pro Unlocked', 'desc' => 'Realistic 180-minute CBT mock exams, quadrant pacing analytics, 72-hour error synthesis, and Exam-Day Plans.'],
                    ['name' => 'Live Interactive Masterclasses & Recordings', 'tier' => 'Bundle Bonus', 'desc' => 'Priority seat registration, live faculty strategy/problem sessions, and full replay access.'],
                ],
            ],
            'reconnect' => [
                'slug'            => 'reconnect',
                'program_code'    => 'reconnect',
                'offer_code'      => 'reconnect_full',
                'tab_label'       => 'RECONNECT',
                'badge'           => 'Concept Mastery · 1 Year',
                'eyebrow'         => '01 · RECONNECT PRO — ANIMATED CONCEPT TEACHING',
                'title'           => 'See Every Derivation Visually So Tough Concepts Click Once and Stay',
                'subtitle'        => "Built for {$normExam} students who are tired of memorizing formulas without intuition across {$subjectsLabel}.",
                'price'           => '₹4,999',
                'price_unit'      => '/ Year',
                'daily_cost'      => '~₹14 / day · 365 Days Full Access',
                'workspace_url'   => '/dashboard/courses',
                'before_after'    => [
                    [
                        'without' => 'Sitting through 2.5-hour recordings passively and blanking out when two concepts combine in a question.',
                        'with'    => 'Focused visual animations + mid-lesson Predict & Explore checks verify true understanding as you watch.',
                    ],
                    [
                        'without' => 'Flipping through 12 notebooks before a mock test to find one forgotten formula condition.',
                        'with'    => 'Instant Formula Library with Active-Recall Occlusion cards showing exact validity conditions and SI units.',
                    ],
                    [
                        'without' => 'Getting stuck on a subtle conceptual doubt with nobody to clarify the exact step.',
                        'with'    => 'Timestamped My Revisit List + direct Faculty Concept Doubts anchored to the exact lesson moment.',
                    ],
                ],
                'subtools'        => [
                    ['name' => 'Starter Chapter Sample & Library Preview', 'tier' => '7-Day Trial', 'desc' => 'Experience the 1st starter lesson per course and preview high-yield Concept Library cards free for 7 days.'],
                    ['name' => "Complete {$chapters}-Chapter Animated Syllabus", 'tier' => 'Pro Exclusive', 'desc' => 'Every published concept lecture, downloadable PDF handbook, and checkpoint across Physics, Chemistry & Math/Bio.'],
                    ['name' => 'My Revisit List (Saved Moments & Flagged Checks)', 'tier' => 'Pro Exclusive', 'desc' => 'Jump straight back to saved video timestamps, unclear checkpoints, and bookmarked formula cards before tests.'],
                    ['name' => 'Direct Faculty Concept Doubts Portal', 'tier' => 'Pro Exclusive', 'desc' => 'Ask conceptual questions tied to any chapter or lecture timestamp and receive structured faculty explanations.'],
                ],
            ],
            'reinforce' => [
                'slug'            => 'reinforce',
                'program_code'    => 'reinforce',
                'offer_code'      => 'reinforce_full',
                'tab_label'       => 'REINFORCE',
                'badge'           => 'Problem Dexterity · 1 Year',
                'eyebrow'         => '02 · REINFORCE PRO — PROBLEM SOLVING & TIMED DRILLS',
                'title'           => 'Turn Chapter Theory Into Fast, Accurate +4 Marks Under Time Pressure',
                'subtitle'        => "Close the execution gap between knowing a formula and solving multi-step {$normExam} problems without silly mistakes.",
                'price'           => '₹4,999',
                'price_unit'      => '/ Year',
                'daily_cost'      => '~₹14 / day · 365 Days Full Access',
                'workspace_url'   => '/dashboard/reinforce',
                'before_after'    => [
                    [
                        'without' => 'Peeking at full worked solutions too early, creating an illusion of mastery that vanishes in tests.',
                        'with'    => 'Progressive hint unlocks nudge your thinking step-by-step while tracking independent vs. assisted solves honestly.',
                    ],
                    [
                        'without' => 'Making a mistake once in a DPP and repeating the exact same trap 3 weeks later in a mock.',
                        'with'    => 'Automatic Spaced Mistake Reassessment Queue brings missed questions back until you clear them solo.',
                    ],
                    [
                        'without' => 'Solving accurately when untimed, then rushing and collecting -1 negatives when the clock runs low.',
                        'with'    => "Timed Speed-Lab Drills train calm {$paceTarget} decision-making and smart skip discipline.",
                    ],
                ],
                'subtools'        => [
                    ['name' => 'Starter Practice Workspace & Cheat Sheets', 'tier' => '7-Day Trial', 'desc' => 'Solve the starter practice set end-to-end and browse quick-reference revision sheets during your 7-day trial.'],
                    ['name' => 'Complete Topic & Practice Mastery Map', 'tier' => 'Pro Exclusive', 'desc' => "Full chapter-by-chapter DPP problem workspaces across all {$chapters} {$normExam} chapters."],
                    ['name' => 'Timed Speed-Lab Drills', 'tier' => 'Pro Exclusive', 'desc' => 'Customizable sectional timed sprints with live pace gauges and post-drill decompression review.'],
                    ['name' => 'Mistake Reassessment Queue & Execution Doubts', 'tier' => 'Pro Exclusive', 'desc' => 'Spaced independent re-attempts on missed problems plus direct Faculty Execution Doubts for calculation/approach blocks.'],
                ],
            ],
            'refocus' => [
                'slug'            => 'refocus',
                'program_code'    => 'refocus',
                'offer_code'      => 'refocus_full',
                'tab_label'       => 'REFOCUS',
                'badge'           => 'Strategy & Mentorship · 1 Year',
                'eyebrow'         => '03 · REFOCUS PRO — STRATEGY, PLANNING & MENTORSHIP',
                'title'           => 'Replace Timetable Stress With a Data-Backed 90-Day High-Yield Execution Plan',
                'subtitle'        => "Prioritize the chapters worth the highest {$normExam} marks, schedule around real coaching hours, and adjust weekly with mentor guidance.",
                'price'           => '₹4,999',
                'price_unit'      => '/ Year',
                'daily_cost'      => '~₹14 / day · 365 Days Full Access',
                'workspace_url'   => '/dashboard/refocus',
                'before_after'    => [
                    [
                        'without' => 'Spending equal weeks on 2% low-yield chapters while high-weightage Grade-C chapters stay untouched.',
                        'with'    => '90-Day Blueprint combines your Rank Snapshot grades with exam weightage across all 3 subject pillars.',
                    ],
                    [
                        'without' => 'Checking mock scores, feeling discouraged for two days, and moving on without fixing root errors.',
                        'with'    => '3-Step Mock Autopsy isolates recoverable marks and schedules exact correction tasks into your Weekly Planner in 1 click.',
                    ],
                    [
                        'without' => 'Studying in isolation without knowing whether your weekly hour allocation makes strategic sense.',
                        'with'    => 'Weekly Review + opt-in 1:1 Mentor Sharing delivers structured, actionable schedule adjustments you control.',
                    ],
                ],
                'subtools'        => [
                    ['name' => 'Rank Snapshot, Daily Missions, Focus Blocks & Wins', 'tier' => '7-Day Trial', 'desc' => 'Rate chapter readiness, run distraction-guarded Focus Blocks, and track daily wins (saved read-only even post-trial).'],
                    ['name' => '90-Day Strategic Blueprint & Weekly Power Planner', 'tier' => 'Pro Exclusive', 'desc' => 'Capacity-bounded 13-week roadmap and 7-day conflict-checked calendar synced directly with Today’s Missions.'],
                    ['name' => 'Mock Autopsy Marks-Recovery Engine', 'tier' => 'Pro Exclusive', 'desc' => 'Turn completed test mistakes into scheduled revision blocks and spaced reassessments automatically.'],
                    ['name' => 'Weekly Review, 1:1 Mentor Sharing & Strategy Sessions', 'tier' => 'Pro Exclusive', 'desc' => 'Structured weekly reflection, private mentor feedback proposals, and 16:9 tactical Strategy Sessions.'],
                ],
            ],
            'rewire' => [
                'slug'            => 'rewire',
                'program_code'    => 'rewire',
                'offer_code'      => 'rewire_full',
                'tab_label'       => 'REWIRE',
                'badge'           => 'Mindset & Habits · 1 Year',
                'eyebrow'         => '04 · REWIRE PRO — MINDSET STABILIZATION & STUDY PATTERNS',
                'title'           => 'Build Quiet Mental Armor So Burnout and Self-Doubt Stop Stealing Study Weeks',
                'subtitle'        => 'A calm, 100% student-private space to spot recurring study friction, reframe harsh self-talk, and stay consistent.',
                'price'           => '₹4,999',
                'price_unit'      => '/ Year',
                'daily_cost'      => '~₹14 / day · 365 Days Full Access',
                'workspace_url'   => '/dashboard/rewire',
                'before_after'    => [
                    [
                        'without' => 'One exhausting coaching day or tough test triggering a 4-day spiral of avoidance and overthinking.',
                        'with'    => 'Light-Day MVD floor + 1-Minute Bio-Reset keeps momentum intact on low-battery days with zero guilt.',
                    ],
                    [
                        'without' => 'Repeating behavioral habits like late-night scrolling, skipping rough work, or second-guessing correct answers.',
                        'with'    => 'Study Pattern Bug Tracker & Type A–D Learning Ledger turn vague frustration into small, fixable experiments.',
                    ],
                    [
                        'without' => 'Keeping exam worry bottled up inside with nowhere safe to untangle controllable vs. uncontrollable stress.',
                        'with'    => 'Private Circle of Control worksheet & Inner Critic reframing — visible strictly to you unless you choose to share.',
                    ],
                ],
                'subtools'        => [
                    ['name' => 'Study Bio-Reset & Minimum Viable Day (MVD)', 'tier' => 'Free / 7-Day Trial', 'desc' => 'Study Bio-Reset stays free forever; MVD & Mental Battery HUD unlock for 7 days (and stay readable post-trial).'],
                    ['name' => 'Inner Study Script & Self-Definition Builder', 'tier' => 'Pro Exclusive', 'desc' => 'Craft and save personal study anchors that steady your focus before tough study blocks and mocks.'],
                    ['name' => 'Reflective Logs: Learning Ledger, Win Log & Critic Log', 'tier' => 'Pro Exclusive', 'desc' => '10-second mistake-pattern logging, daily evidence-of-effort tracking, and structured cognitive reframing.'],
                    ['name' => 'Study Contracts, Bug Tracker & Mentor Snapshots', 'tier' => 'Pro Exclusive', 'desc' => 'Circle of Control clarity worksheet, exam habit bug tracker, and revocable mentor summary snapshots.'],
                ],
            ],
            'rise' => [
                'slug'            => 'rise',
                'program_code'    => 'rise',
                'offer_code'      => 'rise_full',
                'tab_label'       => 'RISE',
                'badge'           => 'Exam Rehearsal · 1 Year',
                'eyebrow'         => '05 · RISE PRO — TIMED CBT REHEARSALS & EXAM TEMPERAMENT',
                'title'           => 'Master 180-Minute Exam-Hall Pacing So Nothing Surprises You on Test Day',
                'subtitle'        => "Train realistic {$normExam} paper selection, round-wise time discipline, and calm recovery from bouncer questions.",
                'price'           => '₹4,999',
                'price_unit'      => '/ Year',
                'daily_cost'      => '~₹14 / day · 365 Days Full Access',
                'workspace_url'   => '/dashboard/rise',
                'before_after'    => [
                    [
                        'without' => 'Getting Ego-trapped for 9 minutes on one hard Physics/Math problem and running out of time on 8 easy questions.',
                        'with'    => 'Exam Cockpit & Skip-Rule pacing train Round-1 easy-pick discipline and steady section transitions.',
                    ],
                    [
                        'without' => 'Only seeing a raw total score (e.g., 142/300) without knowing why marks leaked.',
                        'with'    => '4-Quadrant Debrief & Analytics separate Fast-Correct strengths from Slow-Wrong time traps immediately.',
                    ],
                    [
                        'without' => 'Walking into every mock without a clear section order or mid-exam panic protocol.',
                        'with'    => 'Saved Exam-Day Tactical Plan + 72-Hour Post-Mock Autopsy convert every rehearsal into measurable rank composure.',
                    ],
                ],
                'subtools'        => [
                    ['name' => 'Blueprint Explorer & Exam-Day Plan Preview', 'tier' => '7-Day Trial', 'desc' => "Explore {$normExam} rehearsal blueprints and preview structured Round-1/Round-2 exam-day pacing templates."],
                    ['name' => 'Full 3-Hour NTA/CBT Timed Exam Cockpit', 'tier' => 'Pro Exclusive', 'desc' => 'Authentic question palette, mark-for-review states, section timers, and calm mid-test breathing reset cues.'],
                    ['name' => '4-Quadrant Speed & Accuracy Debrief Analytics', 'tier' => 'Pro Exclusive', 'desc' => 'Question-level time-vs-correctness breakdown, score trend tracking, and non-judgmental post-test decompression.'],
                    ['name' => '72-Hour Error Autopsy & Saved Exam-Day Plans', 'tier' => 'Pro Exclusive', 'desc' => '4-archetype error attribution with 1-click Learning Ledger bridges plus persistent custom exam-day protocols.'],
                ],
            ],
        ];
    }

    /**
     * Tailored moment-of-intent persuasion for Pro-gated subtools (`pro-upgrade-card.php`).
     *
     * @param string $programCode
     * @param string $subtoolKey
     * @return array{headline: string, lead: string, bullets: array<int, string>, deep_dive_url: string}
     */
    public static function getSubtoolGatePersuasion(string $programCode, string $subtoolKey = ''): array {
        $normProg = strtolower(trim($programCode));
        $normSub = strtolower(trim($subtoolKey));
        $validProg = in_array($normProg, ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'], true) ? $normProg : 'all-5r';
        $deepDiveUrl = '/dashboard/upgrade/' . $validProg;

        $subtoolMap = [
            'blueprint' => [
                'headline' => 'Turn Your Full Syllabus Into a Calm, Capacity-Matched 90-Day Roadmap',
                'lead'     => '90-Day Blueprint prioritizes high-weightage chapters where your Rank Snapshot shows the biggest marks upside — fitted honestly to your weekly study hours.',
                'bullets'  => [
                    '3-Phase (13-week) strategic roadmap balanced across Physics, Chemistry & Math/Biology',
                    'Live recalculation diff whenever your study availability changes',
                    '1-click atomic publishing directly into your 7-Day Weekly Planner',
                ],
            ],
            'weekly_planner' => [
                'headline' => 'Plan a Realistic 7-Day Study Week That Survives Real Coaching Days',
                'lead'     => 'Weekly Power Planner checks time-window overlaps, tracks allocated capacity vs. real availability, and syncs live with Today’s Missions.',
                'bullets'  => [
                    'Desktop timed 7-day calendar & mobile agenda over one canonical task store',
                    '3-Subject Pillar Balance suggestions powered by chapter exam weightages',
                    'Instant overlap & over-allocation guards so you never overbook your week',
                ],
            ],
            'mock_autopsy' => [
                'headline' => 'Recover 20–40 Lost Mock Marks by Fixing Root Mistake Patterns',
                'lead'     => 'Mock Autopsy turns every completed test from a static score into a concrete 3-step recovery plan scheduled right into your week.',
                'bullets'  => [
                    'Classify errors honestly across Concept, Application, Careless, and Time-Pacing',
                    '1-click idempotent task scheduling into your Weekly Planner',
                    'Direct handoff of missed questions into your Spaced Revision Queue',
                ],
            ],
            'weekly_review' => [
                'headline' => 'Close Every Week Clearly & Get Structured 1:1 Mentor Plan Adjustments',
                'lead'     => 'Review what worked, reflect privately without self-judgment, and optionally share a clean snapshot with your assigned mentor.',
                'bullets'  => [
                    'Automatic aggregation of completed missions, focus minutes, and practice accuracy',
                    'Opt-in immutable mentor sharing (private distraction notes stay excluded by default)',
                    'Accept, edit, or skip structured mentor schedule proposals with 1 click',
                ],
            ],
            'strategy_sessions' => [
                'headline' => 'Learn Battle-Tested JEE & NEET Study Methods — Then Trial Them in Your Week',
                'lead'     => 'Short, practical teaching sessions on retention, mock pacing, and backlog recovery connected directly to your planner.',
                'bullets'  => [
                    'Deterministic "Relevant to your week" session recommendations',
                    'Timestamped notes, bookmarks, and practical study exercises',
                    'Track which methods genuinely helped you in "Methods I’m trying"',
                ],
            ],
            'reinforce_map' => [
                'headline' => 'Unlock the Complete Chapter-by-Chapter Problem-Solving Mastery Map',
                'lead'     => 'Move systematically from foundational application sets to exam-grade multi-concept problems across your entire syllabus.',
                'bullets'  => [
                    'Structured DPP problem sets mapped to every canonical JEE & NEET chapter',
                    'Stepwise animated walkthroughs and progressive hint unlocks',
                    'Automatic mistake capture into your spaced reassessment queue',
                ],
            ],
            'reinforce_drills' => [
                'headline' => 'Train Calm Exam-Speed Accuracy With Timed Speed-Lab Drills',
                'lead'     => 'Build per-question clock instinct (48s/Q NEET · 90s/Q JEE) and smart skip discipline before full-length mocks.',
                'bullets'  => [
                    'Focused sectional timed drills with live pace benchmarks',
                    'Zero-shame post-drill decompression and error review',
                    'Feeds missed concepts directly into spaced reassessments',
                ],
            ],
            'reinforce_reassessments' => [
                'headline' => 'Prove Independent Mastery on Previously Missed Questions',
                'lead'     => 'Mistake Reassessment Queue brings back wrong or hint-assisted problems at spaced intervals until you solve them cleanly solo.',
                'bullets'  => [
                    'Separates assisted solutions from true independent mastery',
                    'Warm-up readiness check before each reassessment round',
                    'Stops the cycle of repeating old DPP mistakes in mock tests',
                ],
            ],
            'reinforce_doubts' => [
                'headline' => 'Unblock Stuck Problem Steps With Direct Faculty Execution Doubts',
                'lead'     => 'When a calculation, sign convention, or multi-step approach doesn’t add up, get clear faculty guidance tied to the exact problem.',
                'bullets'  => [
                    'Attach exact problem context and where your approach diverged',
                    'Structured step-by-step faculty replies',
                    'Searchable personal archive of resolved execution doubts',
                ],
            ],
            'reconnect_full_course' => [
                'headline' => 'Unlock Every Animated Syllabus Chapter, Formula Deck & Concept Check',
                'lead'     => 'Go beyond starter samples with complete year-long access to visual lectures, downloadable notes, and active-recall handbooks.',
                'bullets'  => [
                    'Full Class 11 & Class 12 JEE/NEET animated chapter lectures',
                    'Mid-lesson Predict & Explore intuition checks and Concept Check MCQs',
                    'Active-Recall Formula Occlusion cards + downloadable theory PDFs',
                ],
            ],
            'reconnect_revisit' => [
                'headline' => 'Revise Flagged Lecture Moments & Unclear Checks in Minutes Before Any Test',
                'lead'     => 'My Revisit List gathers every saved video timestamp, bookmarked visual, and missed concept check into one rapid revision queue.',
                'bullets'  => [
                    '1-click jump to the exact saved second inside any lecture',
                    'Filter by Saved Moments, Unclear Sections, or First-Attempt Checks',
                    'Cuts pre-mock revision time from hours down to focused minutes',
                ],
            ],
            'reconnect_doubts' => [
                'headline' => 'Clarify Subtle Theory Questions With Direct Faculty Concept Doubts',
                'lead'     => 'Never let a lingering "why does this law apply here?" doubt weaken an entire chapter.',
                'bullets'  => [
                    'Ask doubts anchored to exact chapters and lecture timestamps',
                    'Clear, first-principles faculty responses',
                    'Keep all resolved concept explanations organized by subject',
                ],
            ],
            'rewire_logs' => [
                'headline' => 'Spot & Fix Recurring Study Traps With Private Reflective Logs',
                'lead'     => 'Capture Type A–D mistake habits in 10 seconds, log daily evidence of effort, and reframe harsh inner self-talk privately.',
                'bullets'  => [
                    'Hourly Learning Ledger with canonical JEE/NEET chapter autocomplete',
                    '5-second Daily Win Log to build steady, earned self-belief',
                    'Inner Critic reframing studio — 100% private to your student account',
                ],
            ],
            'rewire_contracts' => [
                'headline' => 'Untangle Exam Worry & Debug Habits With Study Contracts',
                'lead'     => 'Separate what you can control today from outside noise, and run small behavioral experiments on recurring study friction.',
                'bullets'  => [
                    'Interactive Circle of Control worksheet with 1-small-step action prompts',
                    'Study Pattern Bug Tracker with 1-tap JEE/NEET friction presets',
                    'Optional, revocable Mentor Share Snapshots under your full control',
                ],
            ],
            'rise_cockpit' => [
                'headline' => 'Rehearse Under Full 3-Hour NTA/CBT Conditions Until Exam Day Feels Routine',
                'lead'     => 'Step into the authentic timed Exam Cockpit to practice round-wise question selection, time discipline, and calm mid-paper resets.',
                'bullets'  => [
                    'Realistic 180-minute JEE & NEET mock simulations (+4 / -1 marking)',
                    'Authentic palette states, section pacing cues, and 60s calm breathing reset',
                    'Immediate post-submission 4-Quadrant speed-vs-accuracy debrief',
                ],
            ],
            'rise_analytics' => [
                'headline' => 'See Exactly Where Time and Marks Go With 4-Quadrant Exam Analytics',
                'lead'     => 'Move past raw totals — isolate Fast-Correct strengths, Slow-Correct stamina drains, Fast-Wrong traps, and Slow-Wrong time sinks.',
                'bullets'  => [
                    '4-Quadrant speed-vs-accuracy breakdown across every rehearsal',
                    'Multi-test score & accuracy trend tracking',
                    'Zero-shame post-exam decompression & actionable next steps',
                ],
            ],
            'rise_autopsy' => [
                'headline' => 'Synthesize Mock Errors Within 72 Hours & Bridge Straight to Recovery',
                'lead'     => 'Attribute lost marks cleanly across 4 clear archetypes and bridge recurring patterns into your Learning Ledger in 1 click.',
                'bullets'  => [
                    'Unified 4-Archetype Error Attribution & Recovery Matrix',
                    '1-click handoff into REWIRE Learning Ledger & REFOCUS planning',
                    'Prevents the same exam-hall mistake from costing marks twice',
                ],
            ],
            'live_sessions_join' => [
                'headline' => 'Join Live Interactive Faculty Masterclasses & Strategy Workshops',
                'lead'     => 'Unlock live problem-solving clinics, pre-exam strategy briefings, and full session recordings with the All-5R Pro Pass.',
                'bullets'  => [
                    '1-click seat registration & calendar reminders for live classes',
                    'Live faculty Q&A and high-yield chapter problem clinics',
                    'On-demand replay recordings whenever coaching clashes occur',
                ],
            ],
        ];

        if (isset($subtoolMap[$normSub])) {
            $entry = $subtoolMap[$normSub];
            $entry['deep_dive_url'] = $deepDiveUrl;
            return $entry;
        }

        $catalog = self::getProgramDeepDiveCatalog('JEE');
        $progSpec = $catalog[$validProg] ?? $catalog['all-5r'];
        $bullets = [];
        foreach (array_slice($progSpec['subtools'] ?? [], 0, 3) as $st) {
            $bullets[] = $st['name'] . ' — ' . $st['desc'];
        }

        return [
            'headline'      => $progSpec['title'],
            'lead'          => $progSpec['subtitle'],
            'bullets'       => $bullets,
            'deep_dive_url' => $deepDiveUrl,
        ];
    }

    /**
     * 7-Day Trial Timeline, Parent-Ready Pitch & Student/Parent FAQs.
     *
     * @param string $exam
     * @return array{
     *     timeline: array<int, array{step: string, title: string, desc: string}>,
     *     faqs: array<int, array{q: string, a: string}>,
     *     parent_summary_en: string,
     *     parent_summary_hi: string
     * }
     */
    public static function getTrialTimelineAndFaqs(string $exam = 'JEE'): array {
        $normExam = self::normalizeExam($exam);
        $chapters = ($normExam === 'NEET') ? 88 : 78;

        return [
            'timeline' => [
                [
                    'step'  => 'Day 1 · 15 Minutes',
                    'title' => "Map Your {$normExam} Starting Point & Run 1 Calm Focus Block",
                    'desc'  => "Rate high-weightage chapters in Rank Snapshot and complete one distraction-free 25m sprint — ₹0 required today.",
                ],
                [
                    'step'  => 'Days 2–5 · Daily Habit',
                    'title' => 'Experience Starter Concept Lectures, Timed Practice & Light-Day Floor',
                    'desc'  => 'Test a full starter RECONNECT lesson, solve a starter REINFORCE set, and keep consistency steady with Daily Missions & MVD.',
                ],
                [
                    'step'  => 'Days 6–7 · Zero-Risk Decision',
                    'title' => 'Review Real Progress With Parents — 100% of Your Data Stays Safe',
                    'desc'  => 'Upgrade a single program (₹4,999/yr) or unlock all 5 programs (₹14,999/yr). Even if you wait, your logged trial work remains visible in read-only mode.',
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Do I need a credit card or UPI mandate to start the 7-day free trial?',
                    'a' => 'No. Your 7-day free trial activates in 1 click with ₹0 payment details required. There are zero automatic charges when the 7 days end.',
                ],
                [
                    'q' => 'What happens to my Rank Snapshot ratings, Focus Block hours, and notes if I don’t upgrade on Day 7?',
                    'a' => '100% of your logged study progress stays safely preserved in your account in read-only view, and Today + Study Bio-Reset remain free forever. Whenever you upgrade later, full editing unlocks immediately.',
                ],
                [
                    'q' => 'Should I start with one individual program (₹4,999/yr) or the CNM All-5R Pro Pass (₹14,999/yr)?',
                    'a' => 'If you only need one focused capability right now (for example, REFOCUS planning or RISE timed mocks), a single program Pro pass is ₹4,999/year (~₹14/day). If you want lectures, DPPs, planning, mindset tools, mocks, and Live Masterclasses connected together, the All-5R Pro Pass saves ₹9,996 (40% off ₹24,995 separate).',
                ],
                [
                    'q' => 'How can my parents track my progress if they sponsor my Pro plan?',
                    'a' => 'You can share your Parent Observer Code from your Profile page anytime. Parents get a clean, read-only academic progress view while your personal REWIRE mindset reflections remain strictly private to you.',
                ],
                [
                    'q' => "Does this cover the latest {$normExam} syllabus and chapter weightages?",
                    'a' => "Yes. All {$chapters} canonical {$normExam} chapters across Class 11 and Class 12 are mapped with chapter-wise weightage prioritization and 3-subject balance.",
                ],
                [
                    'q' => 'Is access a recurring monthly subscription or a transparent 1-year academic pass?',
                    'a' => 'Every Pro offer is a transparent, single-payment 365-day academic year pass with a clear UTC expiry date — no hidden auto-renewals.',
                ],
            ],
            'parent_summary_en' => "CNM {$normExam} Study System — Academic Summary for Parents:\n• 7-Day Free Trial: ₹0 upfront, no auto-debit, 100% of logged study progress preserved.\n• Individual Program Pro Pass: ₹4,999 / year (~₹14/day) for 365 days.\n• CNM All-5R Pro Pass (Best Value): ₹14,999 / year (~₹41/day, saves ₹9,996 / 40%) — unlocks all {$chapters} {$normExam} chapters across Concept Lectures (RECONNECT), Timed Problem Practice (REINFORCE), 90-Day Study Planning & Mentor Reviews (REFOCUS), Exam Stress Resilience (REWIRE), 3-Hour CBT Mock Rehearsals (RISE), and Live Faculty Masterclasses.\n• Includes read-only Parent Portal access and single-payment 1-year validity (no recurring auto-charge).",
            'parent_summary_hi' => "सीएनएम {$normExam} स्टडी सिस्टम — अभिभावकों के लिए संक्षिप्त विवरण:\n• 7-दिन का मुफ़्त ट्रायल: आज ₹0 शुल्क, कोई ऑटो-डेबिट नहीं, दर्ज की गई पूरी पढ़ाई की प्रगति सुरक्षित रहती है।\n• सिंगल प्रोग्राम प्रो पास: ₹4,999 / वर्ष (~₹14/दिन, पूरे 365 दिन)।\n• सीएनएम ऑल-5आर प्रो पास (40% बचत): ₹14,999 / वर्ष (~₹41/दिन, अलग-अलग लेने पर ₹24,995 की तुलना में ₹9,996 की बचत) — सभी {$chapters} {$normExam} चैप्टर्स के एनिमेटेड कॉन्सेप्ट लेक्चर (रीकनेक्ट), प्रैक्टिस व स्पीड ड्रिल (रीइनफ़ोर्स), 90-दिन स्टडी प्लानर व मेंटर रिव्यू (रीफ़ोकस), स्टडी अनुशासन (रीवायर), 3-घंटे मॉक टेस्ट (राइज़) और लाइव क्लासेस शामिल।\n• अभिभावकों के लिए रीड-ओनली पेरेंट पोर्टल उपलब्ध और एकमुश्त 1-वर्ष की वैधता (कोई छुपे चार्ज नहीं)।",
        ];
    }
}
