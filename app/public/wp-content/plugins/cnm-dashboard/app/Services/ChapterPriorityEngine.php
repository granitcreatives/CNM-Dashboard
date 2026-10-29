<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\UniversalToolRepository;

/**
 * ChapterPriorityEngine
 *
 * AUTHORITATIVE DECISION ENGINE combining:
 * Student Chapter Grade + Exam/Class/Subject Weightage + Study Activity + Weekly Capacity
 *
 * Drives Priority ranking for:
 * 1. Rank Snapshot Chapter Master Map Table
 * 2. Weekly Power Planner "AI RECOMMENDED FOCUS" Cards
 * 3. Power Zone Priority Targets
 */
class ChapterPriorityEngine {

    /**
     * Map Grade to Weakness Multiplier (Strictly A=0.00, B=0.25, C=0.50, N/A=0.00)
     */
    public static function getWeaknessMultiplier(string $grade): float {
        $g = strtoupper(trim($grade));
        switch ($g) {
            case 'A': return 0.00;
            case 'B': return 0.25;
            case 'C': return 0.50;
            case 'N/A':
            default:  return 0.00;
        }
    }

    /**
     * Calculate Base Priority Score
     */
    public static function calculateScore(?float $normalizedWeightage, string $grade): float {
        if ($normalizedWeightage === null || $normalizedWeightage <= 0) {
            return 0.0;
        }
        $multiplier = self::getWeaknessMultiplier($grade);
        return round($normalizedWeightage * $multiplier, 3);
    }

    /**
     * Compute full chapter priority objects for a student
     *
     * @param int $studentId
     * @param string $exam (JEE or NEET)
     * @param string $classKey (Class 11 or Class 12)
     * @param array $savedGrades Map of chapId or chapName => grade ('A','B','C','N/A')
     * @return array
     */
    public static function calculateAllPriorities(int $studentId, string $exam, string $classKey = 'all', array $savedGrades = []): array {
        $examNorm = strtoupper(trim($exam));
        
        $classesToEvaluate = [];
        if ($classKey === '11' || $classKey === 'Class 11') {
            $classesToEvaluate[] = 'Class 11';
        } elseif ($classKey === '12' || $classKey === 'Class 12') {
            $classesToEvaluate[] = 'Class 12';
        } else {
            // Default ('all' / 'both' / empty): evaluate both Class 11 and Class 12 chapters
            $classesToEvaluate = ['Class 11', 'Class 12'];
        }

        $showBio = ($examNorm === 'NEET');
        $activeSubjects = $showBio 
            ? ['Physics', 'Chemistry', 'Biology'] 
            : ['Physics', 'Chemistry', 'Mathematics'];

        // Get Master Chapters List from Rank Snapshot definition
        $chaptersMaster = self::getMasterChaptersList();

        $processedList = [];

        foreach ($classesToEvaluate as $classNorm) {
            foreach ($activeSubjects as $subject) {
                $chapList = $chaptersMaster[$classNorm][$subject] ?? [];
                foreach ($chapList as $chapName) {
                    $chapId = md5($classNorm . '_' . $subject . '_' . $chapName);
                    
                    // Lookup grade (by chapId or chapName fallback). Default is N/A (Unassessed)
                    $grade = $savedGrades[$chapId] ?? ($savedGrades[$chapName] ?? 'N/A');
                    if (!in_array($grade, ['A', 'B', 'C', 'N/A'], true)) {
                        $grade = 'N/A';
                    }

                    // Lookup authoritative weightage
                    $wInfo = ChapterWeightageData::getWeightage($examNorm, $classNorm, $subject, $chapName);

                    $normWeightage = $wInfo['normalized_weightage'];
                    $weaknessMultiplier = self::getWeaknessMultiplier($grade);
                    $priorityScore = self::calculateScore($normWeightage, $grade);

                    $processedList[] = [
                        'chap_id'              => $chapId,
                        'chapter'              => $chapName,
                        'subject'              => $subject,
                        'class_level'          => $classNorm,
                        'exam'                 => $examNorm,
                        'grade'                => $grade,
                        'weakness_multiplier'  => $weaknessMultiplier,
                        'weightage_available'  => $wInfo['weightage_available'],
                        'normalized_weightage' => $normWeightage,
                        'raw_question_count'   => $wInfo['raw_question_count'],
                        'weightage_label'      => $wInfo['weightage_label'],
                        'source_metric'        => $wInfo['source_metric'],
                        'priority_score'       => $priorityScore,
                        'priority_level'       => ($grade === 'N/A') ? 'UNASSESSED' : 'MAINTENANCE',
                        'reason'               => ''
                    ];
                }
            }
        }

        // Sort by priority_score descending
        usort($processedList, function($a, $b) {
            if ($a['priority_score'] == $b['priority_score']) {
                // Secondary sort: higher weightage first
                return ($b['normalized_weightage'] ?? 0) <=> ($a['normalized_weightage'] ?? 0);
            }
            return $b['priority_score'] <=> $a['priority_score'];
        });

        foreach ($processedList as &$item) {
            $g = $item['grade'];
            $score = $item['priority_score'];
            $wLabel = $item['weightage_label'];
            $wAvailable = $item['weightage_available'];

            if ($g === 'N/A') {
                $item['priority_level'] = 'UNASSESSED';
                $item['reason'] = 'This chapter has not been assessed yet, so it is not assigned an intervention priority.';
                continue;
            }

            if ($g === 'A') {
                $item['priority_level'] = 'MAINTENANCE';
                $item['reason'] = $wAvailable 
                    ? "Planning weightage assumption (~{$wLabel}; model " . ChapterWeightageData::DATASET_VERSION . "), and Grade A reflects reported preparation familiarity (not proven exam mastery); chapter is in maintenance mode."
                    : 'Grade A reflects reported preparation familiarity (not proven exam mastery); chapter is in maintenance mode.';
                continue;
            }

            if (!$wAvailable || $score <= 0) {
                $item['priority_level'] = 'LOW';
                $item['reason'] = "Grade {$g}, but exam weightage data is unavailable for prioritization.";
                continue;
            }

            // Pure Deterministic Priority Classification based on Priority Score
            if ($score >= 3.0) {
                $item['priority_level'] = 'CRITICAL';
                $item['reason'] = "~{$wLabel} planning weightage assumption (model " . ChapterWeightageData::DATASET_VERSION . ") + Grade {$g} makes this one of your highest-leverage gaps.";
            } elseif ($score >= 1.5) {
                $item['priority_level'] = 'HIGH';
                $item['reason'] = "~{$wLabel} planning weightage assumption (model " . ChapterWeightageData::DATASET_VERSION . ") + Grade {$g} makes this a high-leverage revision target.";
            } elseif ($score >= 0.75) {
                $item['priority_level'] = 'MEDIUM';
                $item['reason'] = "~{$wLabel} planning weightage assumption (model " . ChapterWeightageData::DATASET_VERSION . ") + Grade {$g} makes this a moderate-priority revision target.";
            } else {
                $item['priority_level'] = 'LOW';
                $item['reason'] = "~{$wLabel} planning weightage assumption (model " . ChapterWeightageData::DATASET_VERSION . ") + Grade {$g} is lower priority relative to core gaps.";
            }
        }

        return $processedList;
    }

    /**
     * Get Weekly Power Planner AI Recommended Focus Items
     */
    public static function getWeeklyRecommendations(int $studentId, string $exam, string $classKey = 'all', int $limit = 3): array {
        $repo = function_exists('cnm_app') ? \cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class) : null;
        
        // 1. Fetch Rank Snapshot state
        $savedGrades = [];
        if ($repo) {
            $rankState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
            $rankData = ($rankState && isset($rankState->data_decoded)) ? $rankState->data_decoded : [];
            $savedGrades = self::extractEffectiveChapterGrades($rankData, $studentId);
            if (empty($savedGrades) && function_exists('get_user_meta')) {
                $savedGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true)['grades'] ?? [];
            }
        } elseif (function_exists('get_user_meta')) {
            $savedGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true)['grades'] ?? [];
        }

        // 2. Compute all priorities
        $allPriorities = self::calculateAllPriorities($studentId, $exam, $classKey, $savedGrades);

        // Filter for eligible candidates: ONLY Grade B and C with verified exam weightage and priority_score > 0
        // Excludes Grade A (Maintenance), Grade N/A (Unassessed), and Weightage unavailable
        $candidates = array_filter($allPriorities, function($item) {
            return in_array($item['grade'], ['B', 'C'], true) 
                && !empty($item['weightage_available']) 
                && ($item['priority_score'] ?? 0) > 0;
        });

        // 3. Inspect Weekly Planner current allocation to filter out already scheduled chapters (1+ block this week)
        $plannerState = $repo ? $repo->getCurrentState($studentId, 'power_planner', 'default') : null;
        $plannerData = ($plannerState && isset($plannerState->data_decoded)) ? $plannerState->data_decoded : [];
        $plannerMap = $plannerData['planner'] ?? [];

        $scheduledChapterCounts = [];
        foreach ($plannerMap as $key => $val) {
            if (!is_array($val)) continue;

            // Date-keyed structure: '2026-08-29' => ['blocks' => [ ... ]]
            if (isset($val['blocks']) && is_array($val['blocks'])) {
                foreach ($val['blocks'] as $block) {
                    if (is_array($block) && !empty($block['chapter'])) {
                        $cName = self::normalizeChapterName($block['chapter']);
                        $scheduledChapterCounts[$cName] = ($scheduledChapterCounts[$cName] ?? 0) + 1;
                    }
                }
            }
            // Flat structure: 'blk_123' => [ 'chapter' => '...' ]
            elseif (!empty($val['chapter'])) {
                $cName = self::normalizeChapterName($val['chapter']);
                $scheduledChapterCounts[$cName] = ($scheduledChapterCounts[$cName] ?? 0) + 1;
            }
        }

        $recommendations = [];

        foreach ($candidates as $cand) {
            if (count($recommendations) >= $limit) {
                break;
            }

            $normName = self::normalizeChapterName($cand['chapter']);
            $alreadyScheduled = $scheduledChapterCounts[$normName] ?? 0;

            // Direct Action Suppression: If chapter is already scheduled in current week (1+ block), remove from AI box
            if ($alreadyScheduled >= 1) {
                continue;
            }

            $cand['recommended_blocks'] = 1;
            $cand['already_scheduled_blocks'] = $alreadyScheduled;

            $recommendations[] = $cand;
        }

        return array_values($recommendations);
    }

    /**
     * Normalize chapter name for fuzzy matching and deduplication
     */
    public static function normalizeChapterName(string $name): string {
        $clean = preg_replace('/^\d+\s*/', '', trim($name));
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $clean));
    }

    /**
     * Derive effective chapter grades (`$chapId => 'A'|'B'|'C'|'N/A'`) from the single authoritative
     * `rank_snapshot` document without duplicating chapter ratings onto subtopics or defaulting
     * unrated chapters to `'N/A'`.
     *
     * @param array<string, mixed> $rankData
     * @return array<string, string>
     */
    public static function extractEffectiveChapterGrades(array $rankData, int $studentId = 0): array {
        $rawGrades = is_array($rankData['grades'] ?? null) ? $rankData['grades'] : [];
        $rawSubGrades = is_array($rankData['subtopic_grades'] ?? null) ? $rankData['subtopic_grades'] : [];
        $rawSubRatings = is_array($rankData['subtopic_ratings'] ?? null) ? $rankData['subtopic_ratings'] : [];
        $rawReqSubs = is_array($rankData['required_subtopics'] ?? null) ? $rankData['required_subtopics'] : [];

        // Guard against legacy untouched bulk-'N/A' initialization dumps (total_assessed === 0, >= 30 'N/A's, no explicit confirmation)
        if (
            !empty($rawGrades)
            && empty($rawSubGrades)
            && empty($rawSubRatings)
            && empty($rankData['explicit_na_confirmed'])
            && isset($rankData['total_assessed'])
            && (int) $rankData['total_assessed'] === 0
            && count($rawGrades) >= 30
        ) {
            $allNa = true;
            foreach ($rawGrades as $v) {
                $norm = strtoupper(trim((string) $v));
                if ($norm !== 'N/A' && $norm !== 'NA') {
                    $allNa = false;
                    break;
                }
            }
            if ($allNa) {
                return [];
            }
        }

        // Load configured required subtopics from wp_cnm_academic_topics / wp_cnm_academic_sub_topics
        $taxByChapKey = [];
        $taxBySubjNorm = [];
        global $wpdb;
        if (isset($wpdb) && $wpdb instanceof \wpdb) {
            $tSubj = $wpdb->prefix . 'cnm_academic_subjects';
            $tTop = $wpdb->prefix . 'cnm_academic_topics';
            $tSub = $wpdb->prefix . 'cnm_academic_sub_topics';
            $allowFixture = $studentId > 0 && function_exists('get_user_meta') && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
            $hasChapKeyCol = (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'chapter_key'",
                $tTop
            ));
            if ($hasChapKeyCol) {
                $whereSql = $allowFixture
                    ? 'WHERE COALESCE(st.is_required, 1) = 1'
                    : 'WHERE COALESCE(t.is_test_fixture, 0) = 0 AND COALESCE(st.is_test_fixture, 0) = 0 AND COALESCE(st.is_required, 1) = 1';
                $rows = $wpdb->get_results(
                    "SELECT s.subject_name, t.topic_id, t.topic_name, t.chapter_key, st.sub_topic_id, st.sub_topic_name
                     FROM {$tTop} t
                     INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                     INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                     {$whereSql}
                     ORDER BY t.topic_id ASC, st.sort_order ASC, st.sub_topic_id ASC",
                    ARRAY_A
                ) ?: [];
            } else {
                $rows = $wpdb->get_results(
                    "SELECT s.subject_name, t.topic_id, t.topic_name, NULL AS chapter_key, st.sub_topic_id, st.sub_topic_name
                     FROM {$tTop} t
                     INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                     INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                     ORDER BY t.topic_id ASC, st.sub_topic_id ASC",
                    ARRAY_A
                ) ?: [];
            }

            foreach ($rows as $r) {
                $sRaw = strtolower(trim((string) ($r['subject_name'] ?? '')));
                $subj = ($sRaw === 'math' || $sRaw === 'maths' || str_contains($sRaw, 'mathemat'))
                    ? 'Mathematics'
                    : (str_contains($sRaw, 'phys') ? 'Physics' : (str_contains($sRaw, 'chem') ? 'Chemistry' : (str_contains($sRaw, 'bio') ? 'Biology' : (string) $r['subject_name'])));
                $ck = trim((string) ($r['chapter_key'] ?? ''));
                $subEntry = [
                    'id'   => (string) $r['sub_topic_id'],
                    'name' => (string) $r['sub_topic_name'],
                ];
                if ($ck !== '') {
                    $taxByChapKey[$ck][] = $subEntry;
                }
                $normTop = self::normalizeChapterName((string) ($r['topic_name'] ?? ''));
                if ($normTop !== '') {
                    $taxBySubjNorm[$subj][$normTop][] = $subEntry;
                }
            }
        }

        $normalizeGrade = static function (mixed $val): ?string {
            if (is_array($val)) {
                $val = $val['rating'] ?? ($val['grade'] ?? null);
            }
            if (!is_string($val) && !is_numeric($val)) {
                return null;
            }
            $u = strtoupper(trim((string) $val));
            if ($u === 'NA') {
                $u = 'N/A';
            }
            return in_array($u, ['A', 'B', 'C', 'N/A'], true) ? $u : null;
        };

        $effective = [];
        // Preserve any explicit direct keys already present in $rawGrades first
        foreach ($rawGrades as $k => $v) {
            $g = $normalizeGrade($v);
            if ($g !== null) {
                $effective[(string) $k] = $g;
            }
        }

        $master = self::getMasterChaptersList();
        foreach ($master as $classNorm => $subjectsMap) {
            foreach ($subjectsMap as $subject => $chapList) {
                foreach ($chapList as $chapName) {
                    $chapId = md5($classNorm . '_' . $subject . '_' . $chapName);
                    $normChap = self::normalizeChapterName($chapName);
                    $reqSubs = [];
                    if (!empty($rawReqSubs[$chapId]) && is_array($rawReqSubs[$chapId])) {
                        foreach ($rawReqSubs[$chapId] as $idx => $si) {
                            $reqSubs[] = is_array($si)
                                ? ['id' => (string) ($si['id'] ?? $si['sub_topic_id'] ?? $idx), 'name' => (string) ($si['name'] ?? $si['sub_topic_name'] ?? '')]
                                : ['id' => (string) $si, 'name' => (string) $si];
                        }
                    } elseif (!empty($taxByChapKey[$chapId])) {
                        $reqSubs = $taxByChapKey[$chapId];
                    } elseif (!empty($taxBySubjNorm[$subject][$normChap])) {
                        $reqSubs = $taxBySubjNorm[$subject][$normChap];
                    }

                    if (!empty($reqSubs)) {
                        $subRatings = [];
                        $chapNested = is_array($rawSubGrades[$chapId] ?? null) ? $rawSubGrades[$chapId] : [];
                        foreach ($reqSubs as $sub) {
                            $sid = (string) $sub['id'];
                            $cand = $rawSubRatings[$sid]['rating']
                                ?? ($rawSubGrades[$sid]
                                    ?? ($chapNested[$sid]
                                        ?? ($rawSubGrades[$chapId . ':' . $sid] ?? null)));
                            $rg = $normalizeGrade($cand);
                            if ($rg !== null) {
                                $subRatings[] = $rg;
                            }
                        }
                        if (!empty($subRatings)) {
                            $allRated = (count($subRatings) === count($reqSubs));
                            $allNa = true;
                            $hasC = false;
                            $hasBOrNa = false;
                            foreach ($subRatings as $sr) {
                                if ($sr !== 'N/A') {
                                    $allNa = false;
                                }
                                if ($sr === 'C') {
                                    $hasC = true;
                                } elseif ($sr === 'B' || $sr === 'N/A') {
                                    $hasBOrNa = true;
                                }
                            }
                            if ($allNa) {
                                $effective[$chapId] = 'N/A';
                            } elseif ($hasC) {
                                $effective[$chapId] = 'C';
                            } elseif ($hasBOrNa || !$allRated) {
                                // Partial subtopic coverage where rated subtopics are 'A' remains 'B' (not chapter-complete maintenance)
                                $effective[$chapId] = 'B';
                            } else {
                                $effective[$chapId] = 'A';
                            }
                        }
                    }
                }
            }
        }

        return $effective;
    }

    /**
     * Master Chapter Definition Map matching Rank Snapshot
     */
    public static function getMasterChaptersList(): array {
        return [
            'Class 11' => [
                'Physics' => [
                    '01 Units and Measurements, Basic Mathematics and Vectors',
                    '02 Motion in a Straight Line',
                    '03 Motion in a Plane and Relative Motion',
                    '04 Laws of Motion and Friction',
                    '05 Work, Energy and Power',
                    '06 Circular Motion',
                    '07 Centre of Mass, Collisions and Momentum',
                    '08 Rotational Motion',
                    '09 Gravitation',
                    '10 Mechanical Properties of Solids',
                    '11 Fluid Mechanics',
                    '12 Simple Harmonic Motion',
                    '13 Waves',
                    '14 Thermal Physics',
                    '15 Kinetic Theory of Gases and Thermodynamics'
                ],
                'Chemistry' => [
                    '01 Some Basic Concepts of Chemistry',
                    '02 Structure of Atom',
                    '03 Classification of Elements and Periodicity in Properties',
                    '04 Chemical Bonding and Molecular Structure',
                    '05 Chemical Equillibrium',
                    '06 Ionic Equillibrium',
                    '07 Redox Reactions',
                    '08 Organic Chemistry -Some Basic Principles and Techniques',
                    '09 Hydrocarbons'
                ],
                'Mathematics' => [
                    '01 Sets, Relations and Functions',
                    '02 Trigonometric Functions',
                    '03 Complex Numbers and Quadratic Equations',
                    '04 Linear Inequalities',
                    '05 Permutations and Combinations',
                    '06 Binomial Theorem',
                    '07 Sequences and Series',
                    '08 Straight Lines',
                    '09 Conic Sections',
                    '10 Introduction to Three Dimensional Geometry',
                    '11 Limit and Derivatives',
                    '12 Statistics',
                    '13 Probability',
                    '14 Principle of Mathematical Induction',
                    '15 Mathematical Reasoning',
                    '16 Properties of Triangles'
                ],
                'Biology' => [
                    '01 The Living World',
                    '02 Biological Classification',
                    '03 Plant Kingdom',
                    '04 Animal Kingdom',
                    '05 Morphology of Flowering Plants',
                    '06 Anatomy of Flowering Plants',
                    '07 Structural Organisation in Animals',
                    '08 Cell: The Unit of Life',
                    '09 Biomolecules',
                    '10 Cell Cycle and Cell Division',
                    '11 Transport in Plants',
                    '12 Mineral Nutrition',
                    '13 Photosynthesis in Higher Plants',
                    '14 Respiration in Plants',
                    '15 Plant Growth and Development',
                    '16 Digestion and Absorption',
                    '17 Breathing and Exchange of Gases',
                    '18 Body Fluids and Circulation',
                    '19 Excretory Products and Their Elimination',
                    '20 Locomotion and Movement',
                    '21 Neural Control and Coordination',
                    '22 Chemical Coordination and Integration'
                ]
            ],
            'Class 12' => [
                'Physics' => [
                    '01 Electrostatics',
                    '02 Capacitance',
                    '03 Current Electricity',
                    '04 Magnetic Effect of Current',
                    '05 Magnetism and Matter',
                    '06 Electromagnetic Induction',
                    '07 Alternating Current and Electromagnetic Waves',
                    '08 Ray Optics and Optical Instruments',
                    '09 Wave Optics',
                    '10 Modern Physics',
                    '11 Semiconductor and Communication Systems'
                ],
                'Chemistry' => [
                    '01 Solutions',
                    '02 Electrochemistry',
                    '03 Chemical Kinetics',
                    '04 The s-Block Elements',
                    '05 The p-Block Elements',
                    '06 The d and f-Block Elements',
                    '07 Coordination Compounds',
                    '08 Haloalkanes and Haloarenes',
                    '09 Alcohols, Phenols and Ethers',
                    '10 Aldehydes, Ketones and Carboxylic Acids',
                    '11 Amines',
                    '12 Biomolecules',
                    '13 Surface Chemistry',
                    '14 Polymers',
                    '15 Chemistry in Everyday Life'
                ],
                'Mathematics' => [
                    '01 Relations and Functions',
                    '02 Inverse Trigonometric Functions',
                    '03 Determinants and Matrices',
                    '04 Continuity and Differentiability',
                    '05 Application of Derivatives',
                    '06 Integrals',
                    '07 Application of Integrals',
                    '08 Differential Equations',
                    '09 Vector Algebra',
                    '10 Three Dimensional Geometry',
                    '11 Linear Programming',
                    '12 Probability'
                ],
                'Biology' => [
                    '01 Reproduction in Organisms',
                    '02 Sexual Reproduction in Flowering Plants',
                    '03 Human Reproduction',
                    '04 Reproductive Health',
                    '05 Principles of Inheritance and Variation',
                    '06 Molecular Basis of Inheritance',
                    '07 Evolution',
                    '08 Human Health and Disease',
                    '09 Strategies for Enhancement in Food Production',
                    '10 Microbes in Human Welfare',
                    '11 Biotechnology: Principles and Processes',
                    '12 Biotechnology and Its Applications',
                    '13 Organisms and Populations',
                    '14 Ecosystem',
                    '15 Biodiversity and Conservation',
                    '16 Environmental Issues'
                ]
            ]
        ];
    }
}
