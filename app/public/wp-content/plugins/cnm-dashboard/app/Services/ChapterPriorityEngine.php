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
     * Map explicit Grade to Priority Multiplier:
     * - C   = 0.50 (Concept gap — highest recovery leverage)
     * - N/A = 0.35 (Explicitly not started / untouched content — distinct from UNRATED)
     * - B   = 0.25 (Actual reported application gap)
     * - A   = 0.00 (Strong readiness / maintenance)
     * - UNRATED = 0.00 (Unassessed)
     */
    public static function getWeaknessMultiplier(string $grade): float {
        $g = strtoupper(trim($grade));
        switch ($g) {
            case 'C':   return 0.50;
            case 'N/A': return 0.35;
            case 'B':   return 0.25;
            case 'A':
            case 'UNRATED':
            default:    return 0.00;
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
     * Compute full chapter priority objects for a student.
     *
     * Strictly separates:
     * - Explicit `'N/A'` ("not started" / untouched content) from `'UNRATED'` (no rating selected).
     * - Actual reported ratings (`'C'`, `'B'`, `'N/A'`, `'A'`) from assessment coverage
     *   (`'fully_rated'`, `'partially_rated'`, `'unrated'`), never inventing a `'B'` grade
     *   from partial `'A'` assessments or `'A' + 'N/A'` combinations.
     *
     * @param int                  $studentId
     * @param string               $exam            (JEE or NEET)
     * @param string               $classKey        (Class 11, Class 12, or all)
     * @param array<string, mixed> $savedGrades     Map of chapId or chapName => explicit grade ('A','B','C','N/A')
     * @param array<string, array> $chapterProfiles Optional structured profiles from extractChapterAssessmentProfiles()
     * @return array<int, array<string, mixed>>
     */
    public static function calculateAllPriorities(
        int $studentId,
        string $exam,
        string $classKey = 'all',
        array $savedGrades = [],
        array $chapterProfiles = [],
        ?array $objectiveAccuracyMap = null
    ): array {
        $examNorm = ChapterWeightageData::normalizeExamKey($exam);
        $examDisplay = ($examNorm === 'NEET') ? 'NEET' : ($examNorm === 'JEE_ADVANCED' ? 'JEE_ADVANCED' : 'JEE');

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

        // Optional objective REINFORCE/CBT chapter accuracy telemetry
        $objectiveByNormKey = [];
        $rawObjMap = $objectiveAccuracyMap ?? self::fetchObjectiveChapterAccuracy($studentId);
        foreach ($rawObjMap as $ck => $stats) {
            $normCk = ChapterWeightageData::normalizeChapterName((string) $ck);
            if ($normCk !== '' && is_array($stats)) {
                $objectiveByNormKey[$normCk] = $stats;
            }
        }

        // Get Master Chapters List from Rank Snapshot definition
        $chaptersMaster = self::getMasterChaptersList();

        $processedList = [];

        foreach ($classesToEvaluate as $classNorm) {
            foreach ($activeSubjects as $subject) {
                $chapList = $chaptersMaster[$classNorm][$subject] ?? [];
                foreach ($chapList as $chapName) {
                    $chapId = md5($classNorm . '_' . $subject . '_' . $chapName);
                    $profile = is_array($chapterProfiles[$chapId] ?? null) ? $chapterProfiles[$chapId] : null;

                    // Lookup explicit grade (by profile, chapId, or chapName). Missing entries remain 'UNRATED', NEVER 'N/A'.
                    $rawGrade = $profile['effective_grade'] ?? ($savedGrades[$chapId] ?? ($savedGrades[$chapName] ?? null));
                    $grade = 'UNRATED';
                    if (is_string($rawGrade) || is_numeric($rawGrade)) {
                        $normG = strtoupper(trim((string) $rawGrade));
                        if ($normG === 'NA') {
                            $normG = 'N/A';
                        }
                        if (in_array($normG, ['A', 'B', 'C', 'N/A'], true)) {
                            $grade = $normG;
                        }
                    }

                    $isRated = ($grade !== 'UNRATED');
                    $coverageState = $profile['coverage_state'] ?? ($isRated ? 'fully_rated' : 'unrated');
                    $needsAssessmentCompletion = !empty($profile['needs_assessment_completion']) || ($coverageState === 'partially_rated');
                    $hasUntouchedNa = ($grade === 'N/A') || !empty($profile['has_untouched_na']);

                    // Lookup authoritative weightage
                    $wInfo = ChapterWeightageData::getWeightage($examNorm, $classNorm, $subject, $chapName);

                    $normWeightage = $wInfo['normalized_weightage'];
                    $weaknessMultiplier = self::getWeaknessMultiplier($grade);

                    // Blend objective REINFORCE/CBT accuracy signal when >= 2 questions attempted
                    $normChapLookup = ChapterWeightageData::normalizeChapterName($chapName);
                    $objStat = $objectiveByNormKey[$normChapLookup] ?? null;
                    $objAccuracyPct = null;
                    $objAttempts = 0;
                    $objectiveBlendDelta = 0.0;
                    if (is_array($objStat) && (int) ($objStat['attempted'] ?? 0) >= 2 && isset($objStat['accuracy_pct'])) {
                        $objAttempts = (int) $objStat['attempted'];
                        $objAccuracyPct = round((float) $objStat['accuracy_pct'], 1);
                        $objWeakness = max(0.0, min(0.50, (1.0 - ($objAccuracyPct / 100.0)) * 0.50));
                        if ($isRated) {
                            $blendedMult = round(($weaknessMultiplier * 0.70) + ($objWeakness * 0.30), 4);
                            $objectiveBlendDelta = round($blendedMult - $weaknessMultiplier, 4);
                            $weaknessMultiplier = $blendedMult;
                        }
                    }

                    $priorityScore = ($normWeightage !== null && $normWeightage > 0)
                        ? round($normWeightage * $weaknessMultiplier, 3)
                        : 0.0;

                    $processedList[] = [
                        'chap_id'                     => $chapId,
                        'chapter'                     => $chapName,
                        'subject'                     => $subject,
                        'class_level'                 => $classNorm,
                        'exam'                        => $examDisplay,
                        'exam_stream'                 => $examNorm,
                        'grade'                       => $grade,
                        'is_rated'                    => $isRated,
                        'coverage_state'              => $coverageState,
                        'subtopics_configured'        => !empty($profile['subtopics_configured']),
                        'required_subtopics_count'    => (int) ($profile['required_subtopics_count'] ?? 0),
                        'rated_subtopics_count'       => (int) ($profile['rated_subtopics_count'] ?? 0),
                        'unrated_subtopics_count'     => (int) ($profile['unrated_subtopics_count'] ?? 0),
                        'needs_assessment_completion' => $needsAssessmentCompletion,
                        'has_untouched_na'            => $hasUntouchedNa,
                        'c_subtopics'                 => $profile['c_subtopics'] ?? [],
                        'b_subtopics'                 => $profile['b_subtopics'] ?? [],
                        'na_subtopics'                => $profile['na_subtopics'] ?? [],
                        'a_subtopics'                 => $profile['a_subtopics'] ?? [],
                        'unrated_subtopics'           => $profile['unrated_subtopics'] ?? [],
                        'weakness_multiplier'         => $weaknessMultiplier,
                        'objective_accuracy_pct'      => $objAccuracyPct,
                        'objective_attempts'          => $objAttempts,
                        'objective_blend_delta'       => $objectiveBlendDelta,
                        'weightage_available'         => $wInfo['weightage_available'],
                        'normalized_weightage'        => $normWeightage,
                        'raw_question_count'          => $wInfo['raw_question_count'],
                        'weightage_label'             => $wInfo['weightage_label'],
                        'source_metric'               => $wInfo['source_metric'],
                        'yield_tier'                  => $wInfo['yield_tier'] ?? 'UNAVAILABLE',
                        'yield_label'                 => $wInfo['yield_label'] ?? 'Weightage unavailable',
                        'yield_short'                 => $wInfo['yield_short'] ?? '',
                        'priority_score'              => $priorityScore,
                        'priority_level'              => !$isRated ? 'UNASSESSED' : 'MAINTENANCE',
                        'reason'                      => '',
                    ];
                }
            }
        }

        // Sort by priority_score descending, keeping rated items ahead of unrated items
        usort($processedList, function ($a, $b) {
            if ($a['priority_score'] == $b['priority_score']) {
                if ((bool) $a['is_rated'] !== (bool) $b['is_rated']) {
                    return $b['is_rated'] <=> $a['is_rated'];
                }
                if ((bool) $a['needs_assessment_completion'] !== (bool) $b['needs_assessment_completion']) {
                    return $b['needs_assessment_completion'] <=> $a['needs_assessment_completion'];
                }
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

            if ($g === 'UNRATED') {
                $item['priority_level'] = 'UNASSESSED';
                $item['reason'] = 'This chapter is unrated. Complete readiness ratings in Rank Snapshot to include it in priority ordering.';
                continue;
            }

            if ($g === 'A') {
                if (!empty($item['needs_assessment_completion'])) {
                    $ratedCnt = (int) $item['rated_subtopics_count'];
                    $reqCnt = (int) $item['required_subtopics_count'];
                    $item['priority_level'] = 'INCOMPLETE_ASSESSMENT';
                    $item['reason'] = ($reqCnt > 0)
                        ? "Rated A on assessed subtopics ({$ratedCnt} of {$reqCnt} rated), with remaining subtopics still unrated. Finish rating the remaining subtopics in Rank Snapshot rather than assuming an application gap."
                        : 'Rated A with incomplete subtopic coverage; finish rating remaining subtopics in Rank Snapshot.';
                } else {
                    $item['priority_level'] = 'MAINTENANCE';
                    $item['reason'] = $wAvailable
                        ? "Planning weightage assumption (~{$wLabel}; model " . ChapterWeightageData::DATASET_VERSION . "), and Grade A reflects reported preparation familiarity (not proven exam mastery); chapter is in maintenance mode."
                        : 'Grade A reflects reported preparation familiarity (not proven exam mastery); chapter is in maintenance mode.';
                }
                continue;
            }

            if ($g === 'N/A') {
                $item['priority_level'] = 'NOT_STARTED';
                if (!empty($item['a_subtopics']) && !empty($item['na_subtopics'])) {
                    $naFocus = implode(', ', array_slice($item['na_subtopics'], 0, 3));
                    $item['reason'] = "Assessed subtopics are rated A, while untouched subtopics ({$naFocus}) are explicitly marked N/A (not started) and require first-time foundational study.";
                } elseif (!empty($item['na_subtopics'])) {
                    $naFocus = implode(', ', array_slice($item['na_subtopics'], 0, 3));
                    $item['reason'] = "Explicitly marked N/A (not yet taught, read, or started: {$naFocus}) — requires first-time foundational study.";
                } else {
                    $item['reason'] = $wAvailable
                        ? "Explicitly marked N/A (not yet taught, read, or started; ~{$wLabel} planning weightage assumption, model " . ChapterWeightageData::DATASET_VERSION . ") — requires first-time foundational study."
                        : 'Explicitly marked N/A (not yet taught, read, or started) — requires first-time foundational study.';
                }
                continue;
            }

            if (!$wAvailable || $score <= 0) {
                $item['priority_level'] = 'LOW';
                $item['reason'] = "Grade {$g}, but exam weightage data is unavailable for prioritization.";
                continue;
            }

            // Pure Deterministic Priority Classification for reported C / B gaps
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
        unset($item);

        return $processedList;
    }

    /**
     * Get Weekly Power Planner AI Recommended Focus Items
     */
    public static function getWeeklyRecommendations(int $studentId, string $exam, string $classKey = 'all', int $limit = 3, bool $balanceSubjects = true): array {
        $repo = function_exists('cnm_app') ? \cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class) : null;

        // 1. Fetch Rank Snapshot state
        $savedGrades = [];
        $chapterProfiles = [];
        if ($repo) {
            $rankState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
            $rankData = ($rankState && isset($rankState->data_decoded)) ? $rankState->data_decoded : [];
            $chapterProfiles = self::extractChapterAssessmentProfiles($rankData, $studentId);
            $savedGrades = self::extractEffectiveChapterGrades($rankData, $studentId);
            if (empty($savedGrades) && function_exists('get_user_meta')) {
                $metaGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true);
                if (is_array($metaGrades)) {
                    $chapterProfiles = self::extractChapterAssessmentProfiles($metaGrades, $studentId);
                    $savedGrades = self::extractEffectiveChapterGrades($metaGrades, $studentId);
                }
            }
        } elseif (function_exists('get_user_meta')) {
            $metaGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true);
            if (is_array($metaGrades)) {
                $chapterProfiles = self::extractChapterAssessmentProfiles($metaGrades, $studentId);
                $savedGrades = self::extractEffectiveChapterGrades($metaGrades, $studentId);
            }
        }

        // 2. Compute all priorities
        $allPriorities = self::calculateAllPriorities($studentId, $exam, $classKey, $savedGrades, $chapterProfiles);

        // Filter for eligible candidates: Grade C, Grade B, and explicit N/A (untouched content) with weightage > 0.
        // Excludes UNRATED (unassessed) and Grade A (maintenance / incomplete-only A without reported gaps).
        $candidates = array_filter($allPriorities, function ($item) {
            return in_array($item['grade'], ['C', 'B', 'N/A'], true)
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

        $unscheduledCandidates = [];
        foreach ($candidates as $cand) {
            $normName = self::normalizeChapterName($cand['chapter']);
            $alreadyScheduled = $scheduledChapterCounts[$normName] ?? 0;

            // Direct Action Suppression: If chapter is already scheduled in current week (1+ block), remove from AI box
            if ($alreadyScheduled >= 1) {
                continue;
            }

            $cand['recommended_blocks'] = 1;
            $cand['already_scheduled_blocks'] = $alreadyScheduled;
            $unscheduledCandidates[] = $cand;
        }

        if (!$balanceSubjects || $limit <= 1 || count($unscheduledCandidates) <= $limit) {
            return array_slice($unscheduledCandidates, 0, $limit);
        }

        // 3-Subject Pillar Balance (REFOCUS Session 4.2 & 4.5):
        // First pick the top-priority unscheduled chapter from each distinct subject that has an eligible gap,
        // then fill remaining slots by highest overall priority_score.
        $recommendations = [];
        $pickedChapIds = [];
        $pickedSubjects = [];

        foreach ($unscheduledCandidates as $cand) {
            if (count($recommendations) >= $limit) {
                break;
            }
            $subj = (string) ($cand['subject'] ?? '');
            $cid = (string) ($cand['chap_id'] ?? $cand['chapter']);
            if ($subj !== '' && !isset($pickedSubjects[$subj])) {
                $pickedSubjects[$subj] = true;
                $pickedChapIds[$cid] = true;
                $recommendations[] = $cand;
            }
        }

        foreach ($unscheduledCandidates as $cand) {
            if (count($recommendations) >= $limit) {
                break;
            }
            $cid = (string) ($cand['chap_id'] ?? $cand['chapter']);
            if (isset($pickedChapIds[$cid])) {
                continue;
            }
            $pickedChapIds[$cid] = true;
            $recommendations[] = $cand;
        }

        usort($recommendations, static function (array $a, array $b): int {
            if (($a['priority_score'] ?? 0) == ($b['priority_score'] ?? 0)) {
                return ($b['normalized_weightage'] ?? 0) <=> ($a['normalized_weightage'] ?? 0);
            }
            return ($b['priority_score'] ?? 0) <=> ($a['priority_score'] ?? 0);
        });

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
     * Extract structured per-chapter assessment & separate coverage profiles from the authoritative
     * `rank_snapshot` document without inventing `'B'` ratings from incomplete `'A'` assessments
     * or `'A' + 'N/A'` combinations, and without defaulting unrated chapters to `'N/A'`.
     *
     * Rules:
     * - Unrated chapters are omitted (`!isset($profiles[$chapId])`), strictly distinct from `'N/A'`.
     * - Actual worst reported rating determines `effective_grade`:
     *     1. Any `'C'` subtopic -> `'C'`
     *     2. Else any `'B'` subtopic -> `'B'` (ONLY when `'B'` was actually reported)
     *     3. Else any explicit `'N/A'` subtopic (including `'A' + 'N/A'` or all `'N/A'`) -> `'N/A'`
     *        (retains untouched-content study needs without manufacturing a `'B'` diagnosis)
     *     4. Else (`>= 1` rated subtopic, all `'A'`) -> `'A'` (whether fully or partly rated)
     * - Coverage is tracked separately via `coverage_state` (`'fully_rated' | 'partially_rated'`)
     *   and `needs_assessment_completion`.
     *
     * @param array<string, mixed> $rankData
     * @return array<string, array<string, mixed>>
     */
    public static function extractChapterAssessmentProfiles(
        array $rankData,
        int $studentId = 0,
        bool $throwOnDbError = false
    ): array {
        $rawGrades = is_array($rankData['grades'] ?? null) ? $rankData['grades'] : [];
        $rawSubGrades = is_array($rankData['subtopic_grades'] ?? null) ? $rankData['subtopic_grades'] : [];
        $rawSubRatings = is_array($rankData['subtopic_ratings'] ?? null) ? $rankData['subtopic_ratings'] : [];
        $rawReqSubs = is_array($rankData['required_subtopics'] ?? null) ? $rankData['required_subtopics'] : [];
        $rawChaptersStruct = is_array($rankData['chapters'] ?? null) ? $rankData['chapters'] : [];

        // Guard against legacy untouched bulk-'N/A' initialization dumps (total_assessed === 0, >= 30 'N/A's, no explicit confirmation)
        if (
            !empty($rawGrades)
            && empty($rawSubGrades)
            && empty($rawSubRatings)
            && empty($rawChaptersStruct)
            && empty($rankData['explicit_na_confirmed'])
            && isset($rankData['total_assessed'])
            && (int) $rankData['total_assessed'] === 0
            && count($rawGrades) >= 30
        ) {
            $allNa = true;
            foreach ($rawGrades as $v) {
                $norm = strtoupper(trim((string) (is_array($v) ? ($v['rating'] ?? $v['grade'] ?? '') : $v)));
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

            $prevSuppress = $wpdb->suppress_errors(true);
            try {
                $wpdb->last_error = '';
                $colRes = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'chapter_key'",
                    $tTop
                ));
                if ($wpdb->last_error !== '') {
                    if ($throwOnDbError) {
                        throw new \RuntimeException('Failed inspecting academic taxonomy schema: ' . $wpdb->last_error);
                    }
                    $rows = [];
                } else {
                    $hasChapKeyCol = (bool) $colRes;
                    $wpdb->last_error = '';
                    if ($hasChapKeyCol) {
                        $whereSql = $allowFixture
                            ? 'WHERE COALESCE(st.is_required, 1) = 1'
                            : 'WHERE COALESCE(t.is_test_fixture, 0) = 0 AND COALESCE(st.is_test_fixture, 0) = 0 AND COALESCE(st.is_required, 1) = 1';
                        $qRes = $wpdb->get_results(
                            "SELECT s.subject_name, t.topic_id, t.topic_name, t.chapter_key, st.sub_topic_id, st.sub_topic_name
                             FROM {$tTop} t
                             INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                             INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                             {$whereSql}
                             ORDER BY t.topic_id ASC, st.sort_order ASC, st.sub_topic_id ASC",
                            ARRAY_A
                        );
                    } else {
                        $qRes = $wpdb->get_results(
                            "SELECT s.subject_name, t.topic_id, t.topic_name, NULL AS chapter_key, st.sub_topic_id, st.sub_topic_name
                             FROM {$tTop} t
                             INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                             INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                             ORDER BY t.topic_id ASC, st.sub_topic_id ASC",
                            ARRAY_A
                        );
                    }
                    if (!is_array($qRes) || $wpdb->last_error !== '') {
                        if ($throwOnDbError) {
                            throw new \RuntimeException('Failed loading academic subtopic taxonomy: ' . ($wpdb->last_error ?: 'Database error'));
                        }
                        $rows = [];
                    } else {
                        $rows = $qRes;
                    }
                }
            } finally {
                $wpdb->suppress_errors($prevSuppress);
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

        $profiles = [];
        $matchedDirectKeys = [];

        $master = self::getMasterChaptersList();
        foreach ($master as $classNorm => $subjectsMap) {
            foreach ($subjectsMap as $subject => $chapList) {
                foreach ($chapList as $chapName) {
                    $chapId = md5($classNorm . '_' . $subject . '_' . $chapName);
                    $normChap = self::normalizeChapterName($chapName);

                    $directGrade = $normalizeGrade(
                        $rawGrades[$chapId]
                        ?? ($rawGrades[$chapName]
                            ?? ($rawChaptersStruct[$chapId]['rating']
                                ?? ($rawChaptersStruct[$chapId]['grade'] ?? null)))
                    );
                    if (array_key_exists($chapId, $rawGrades)) {
                        $matchedDirectKeys[$chapId] = true;
                    }
                    if (array_key_exists($chapName, $rawGrades)) {
                        $matchedDirectKeys[$chapName] = true;
                    }

                    $reqSubs = [];
                    $customReq = $rawReqSubs[$chapId]
                        ?? ($rawReqSubs[$chapName]
                            ?? ($rawChaptersStruct[$chapId]['required_subtopics']
                                ?? ($rawChaptersStruct[$chapName]['required_subtopics'] ?? null)));
                    if (is_array($customReq) && !empty($customReq)) {
                        foreach ($customReq as $idx => $si) {
                            $reqSubs[] = is_array($si)
                                ? ['id' => (string) ($si['id'] ?? $si['sub_topic_id'] ?? $idx), 'name' => (string) ($si['name'] ?? $si['sub_topic_name'] ?? ('Subtopic ' . ($idx + 1)))]
                                : ['id' => (string) $si, 'name' => (string) $si];
                        }
                    } elseif (!empty($taxByChapKey[$chapId])) {
                        $reqSubs = $taxByChapKey[$chapId];
                    } elseif (!empty($taxBySubjNorm[$subject][$normChap])) {
                        $reqSubs = $taxBySubjNorm[$subject][$normChap];
                    }

                    if (!empty($reqSubs)) {
                        $reqCount = count($reqSubs);
                        $cSubtopics = [];
                        $bSubtopics = [];
                        $naSubtopics = [];
                        $aSubtopics = [];
                        $unratedSubtopics = [];
                        $chapNested = is_array($rawSubGrades[$chapId] ?? null) ? $rawSubGrades[$chapId] : [];
                        $chapNameNested = is_array($rawSubGrades[$chapName] ?? null) ? $rawSubGrades[$chapName] : [];

                        foreach ($reqSubs as $sub) {
                            $sid = (string) $sub['id'];
                            $sname = (string) $sub['name'];
                            $cand = $rawSubRatings[$sid]['rating']
                                ?? ($rawSubGrades[$sid]
                                    ?? ($chapNested[$sid]
                                        ?? ($chapNested[$sname]
                                            ?? ($chapNameNested[$sid]
                                                ?? ($rawSubGrades[$chapId . ':' . $sid] ?? null)))));
                            $rg = $normalizeGrade($cand);
                            if ($rg === 'C') {
                                $cSubtopics[] = $sname;
                            } elseif ($rg === 'B') {
                                $bSubtopics[] = $sname;
                            } elseif ($rg === 'N/A') {
                                $naSubtopics[] = $sname;
                            } elseif ($rg === 'A') {
                                $aSubtopics[] = $sname;
                            } else {
                                $unratedSubtopics[] = $sname;
                            }
                        }

                        $ratedCount = count($cSubtopics) + count($bSubtopics) + count($naSubtopics) + count($aSubtopics);

                        if ($ratedCount > 0) {
                            // Derive actual reported grade WITHOUT inventing 'B' from partial 'A' or 'A' + 'N/A'!
                            if (!empty($cSubtopics)) {
                                $effectiveGrade = 'C';
                            } elseif (!empty($bSubtopics)) {
                                $effectiveGrade = 'B';
                            } elseif (!empty($naSubtopics)) {
                                $effectiveGrade = 'N/A';
                            } else {
                                $effectiveGrade = 'A';
                            }

                            $coverageState = ($ratedCount === $reqCount) ? 'fully_rated' : 'partially_rated';
                            $profiles[$chapId] = [
                                'chap_id'                     => $chapId,
                                'class_level'                 => $classNorm,
                                'subject'                     => $subject,
                                'chapter'                     => $chapName,
                                'effective_grade'             => $effectiveGrade,
                                'coverage_state'              => $coverageState,
                                'subtopics_configured'        => true,
                                'required_subtopics_count'    => $reqCount,
                                'rated_subtopics_count'       => $ratedCount,
                                'unrated_subtopics_count'     => max(0, $reqCount - $ratedCount),
                                'is_legacy_chapter_only'      => false,
                                'needs_assessment_completion' => ($coverageState === 'partially_rated'),
                                'has_untouched_na'            => !empty($naSubtopics),
                                'c_subtopics'                 => $cSubtopics,
                                'b_subtopics'                 => $bSubtopics,
                                'na_subtopics'                => $naSubtopics,
                                'a_subtopics'                 => $aSubtopics,
                                'unrated_subtopics'           => $unratedSubtopics,
                            ];
                        } elseif ($directGrade !== null) {
                            // Legacy chapter-level rating preserved when 0 required subtopics are rated so far
                            $profiles[$chapId] = [
                                'chap_id'                     => $chapId,
                                'class_level'                 => $classNorm,
                                'subject'                     => $subject,
                                'chapter'                     => $chapName,
                                'effective_grade'             => $directGrade,
                                'coverage_state'              => 'partially_rated',
                                'subtopics_configured'        => true,
                                'required_subtopics_count'    => $reqCount,
                                'rated_subtopics_count'       => 0,
                                'unrated_subtopics_count'     => $reqCount,
                                'is_legacy_chapter_only'      => true,
                                'needs_assessment_completion' => true,
                                'has_untouched_na'            => ($directGrade === 'N/A'),
                                'c_subtopics'                 => [],
                                'b_subtopics'                 => [],
                                'na_subtopics'                => [],
                                'a_subtopics'                 => [],
                                'unrated_subtopics'           => $unratedSubtopics,
                            ];
                        }
                    } elseif ($directGrade !== null) {
                        $profiles[$chapId] = [
                            'chap_id'                     => $chapId,
                            'class_level'                 => $classNorm,
                            'subject'                     => $subject,
                            'chapter'                     => $chapName,
                            'effective_grade'             => $directGrade,
                            'coverage_state'              => 'fully_rated',
                            'subtopics_configured'        => false,
                            'required_subtopics_count'    => 0,
                            'rated_subtopics_count'       => 0,
                            'unrated_subtopics_count'     => 0,
                            'is_legacy_chapter_only'      => false,
                            'needs_assessment_completion' => false,
                            'has_untouched_na'            => ($directGrade === 'N/A'),
                            'c_subtopics'                 => [],
                            'b_subtopics'                 => [],
                            'na_subtopics'                => [],
                            'a_subtopics'                 => [],
                            'unrated_subtopics'           => [],
                        ];
                    }
                }
            }
        }

        // Preserve any extra explicit direct keys present in $rawGrades that did not match master chapters
        foreach ($rawGrades as $k => $v) {
            $kStr = (string) $k;
            if (isset($matchedDirectKeys[$kStr]) || isset($profiles[$kStr])) {
                continue;
            }
            $g = $normalizeGrade($v);
            if ($g !== null) {
                $profiles[$kStr] = [
                    'chap_id'                     => $kStr,
                    'class_level'                 => '',
                    'subject'                     => '',
                    'chapter'                     => $kStr,
                    'effective_grade'             => $g,
                    'coverage_state'              => 'fully_rated',
                    'subtopics_configured'        => false,
                    'required_subtopics_count'    => 0,
                    'rated_subtopics_count'       => 0,
                    'unrated_subtopics_count'     => 0,
                    'is_legacy_chapter_only'      => false,
                    'needs_assessment_completion' => false,
                    'has_untouched_na'            => ($g === 'N/A'),
                    'c_subtopics'                 => [],
                    'b_subtopics'                 => [],
                    'na_subtopics'                => [],
                    'a_subtopics'                 => [],
                    'unrated_subtopics'           => [],
                ];
            }
        }

        return $profiles;
    }

    /**
     * Derive effective chapter grades (`$chapId => 'A'|'B'|'C'|'N/A'`) from the single authoritative
     * `rank_snapshot` document without duplicating chapter ratings onto subtopics, inventing `'B'`
     * from incomplete `'A'` or `'A' + 'N/A'` assessments, or defaulting unrated chapters to `'N/A'`.
     *
     * @param array<string, mixed> $rankData
     * @return array<string, string>
     */
    public static function extractEffectiveChapterGrades(
        array $rankData,
        int $studentId = 0,
        bool $throwOnDbError = false
    ): array {
        $profiles = self::extractChapterAssessmentProfiles($rankData, $studentId, $throwOnDbError);
        $effective = [];
        foreach ($profiles as $chapId => $profile) {
            if (!empty($profile['effective_grade'])) {
                $effective[(string) $chapId] = (string) $profile['effective_grade'];
            }
        }
        return $effective;
    }

    /**
     * Fetch objective chapter accuracy map from CBT attempts (read-only).
     *
     * @return array<string, array{attempted:int, correct:int, accuracy_pct:float}>
     */
    public static function fetchObjectiveChapterAccuracy(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }
        $merged = [];
        try {
            if (class_exists(\CNM\Dashboard\Database\Rise\CbtExamRepository::class)) {
                $cbtRepo = new \CNM\Dashboard\Database\Rise\CbtExamRepository();
                foreach ($cbtRepo->getChapterAccuracyForStudent($studentId) as $chap => $row) {
                    $merged[$chap] = [
                        'attempted' => (int) ($row['attempted'] ?? 0),
                        'correct'   => (int) ($row['correct'] ?? 0),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal read-only telemetry lookup
        }

        $out = [];
        foreach ($merged as $chap => $counts) {
            if ($counts['attempted'] > 0) {
                $out[$chap] = [
                    'attempted'    => $counts['attempted'],
                    'correct'      => $counts['correct'],
                    'accuracy_pct' => round(($counts['correct'] / $counts['attempted']) * 100.0, 1),
                ];
            }
        }
        return $out;
    }

    /**
     * Master Chapter Definition Map matching 2025/2026 NTA/NMC reduced syllabus (15 deleted chapters purged).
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
                    '05 Chemical Thermodynamics',
                    '06 Chemical Equilibrium',
                    '07 Ionic Equilibrium',
                    '08 Redox Reactions',
                    '09 Organic Chemistry: Some Basic Principles and Techniques',
                    '10 Hydrocarbons'
                ],
                'Mathematics' => [
                    '01 Sets, Relations and Functions',
                    '02 Trigonometric Functions',
                    '03 Complex Numbers and Quadratic Equations',
                    '04 Permutations and Combinations',
                    '05 Binomial Theorem',
                    '06 Sequences and Series',
                    '07 Straight Lines',
                    '08 Conic Sections',
                    '09 Introduction to Three Dimensional Geometry',
                    '10 Limit and Derivatives',
                    '11 Statistics',
                    '12 Probability'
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
                    '11 Photosynthesis in Higher Plants',
                    '12 Respiration in Plants',
                    '13 Plant Growth and Development',
                    '14 Breathing and Exchange of Gases',
                    '15 Body Fluids and Circulation',
                    '16 Excretory Products and Their Elimination',
                    '17 Locomotion and Movement',
                    '18 Neural Control and Coordination',
                    '19 Chemical Coordination and Integration'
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
                    '11 Semiconductor Electronics'
                ],
                'Chemistry' => [
                    '01 Solutions',
                    '02 Electrochemistry',
                    '03 Chemical Kinetics',
                    '04 The p-Block Elements',
                    '05 The d and f-Block Elements',
                    '06 Coordination Compounds',
                    '07 Haloalkanes and Haloarenes',
                    '08 Alcohols, Phenols and Ethers',
                    '09 Aldehydes, Ketones and Carboxylic Acids',
                    '10 Amines',
                    '11 Biomolecules'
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
                    '11 Probability'
                ],
                'Biology' => [
                    '01 Sexual Reproduction in Flowering Plants',
                    '02 Human Reproduction',
                    '03 Reproductive Health',
                    '04 Principles of Inheritance and Variation',
                    '05 Molecular Basis of Inheritance',
                    '06 Evolution',
                    '07 Human Health and Disease',
                    '08 Microbes in Human Welfare',
                    '09 Biotechnology: Principles and Processes',
                    '10 Biotechnology and Its Applications',
                    '11 Organisms and Populations',
                    '12 Ecosystem',
                    '13 Biodiversity and Conservation'
                ]
            ]
        ];
    }
}
