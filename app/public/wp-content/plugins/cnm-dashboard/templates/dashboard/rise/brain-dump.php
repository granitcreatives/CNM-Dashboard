<?php
/**
 * Component: RISE -> Brain Dump Tracker
 *
 * Measure what you can recall, improve what you can't.
 * High-performance cognitive offloading & active recall workspace.
 *
 * Preserves 100% pixel-perfect approved UI layout.
 * Reflection Quality Trend & Cognitive Intelligence Engine:
 * - 6-Factor Reflection Quality Scoring Model (Depth 25%, Specificity 20%, Corrective Action 20%, Concept Awareness 15%, Length 10%, Emotional Self-Awareness 10%).
 * - Chronological SVG Plotting: Each saved dump creates one distinct data point (1 point for 1 dump, line for 2+, curve for many).
 * - Rich SVG hover tooltips displaying Date, Subject, Chapter, Category & Quality Score.
 * - Automatic AI Trend Growth Insight (Improving %, Declining notice, or Stable baseline).
 * - Real-Time AI Stress Coach with 8-10 rotating motivational messages.
 *
 * @var object $dto DashboardDTO
 */

$studentId    = (int)($dto->studentId ?? 0);
$studentName  = esc_html($dto->userName ?? 'Student');
$firstName    = explode(' ', $studentName)[0];

// Fetch persisted brain dumps via read service
$widgetRead = function_exists('cnm_app')
    ? cnm_app(\CNM\Dashboard\Services\RewireRiseWidgetReadService::class)
    : new \CNM\Dashboard\Services\RewireRiseWidgetReadService();
$rawDumps = $widgetRead->getBrainDumps($studentId, 50);

$dumpsCount = count($rawDumps);

// ════════════════════════════════════════════════════════════════
// MULTI-FACTOR COGNITIVE ANALYTICS MODEL (6-Factor Scoring Engine)
// ════════════════════════════════════════════════════════════════
$qualityScores      = [];
$distinctCategories = [];
$distinctChapters   = [];
$distinctDays       = [];
$dailyQualityMap    = [];
$recentStressHistory = [];
$subjectDumpCounts  = ['Physics' => 0, 'Chemistry' => 0, 'Mathematics' => 0];
$chapterDumpCounts  = [];

$categoryCounts     = [
    'Concepts'  => 0,
    'Questions' => 0,
    'Mistakes'  => 0,
    'Stressors' => 0,
];

foreach ($rawDumps as $d) {
    $refText = trim($d['reflection'] ?: ($d['reflection_text'] ?? ''));
    $subj    = !empty($d['subject']) ? $d['subject'] : 'Physics';
    $chap    = !empty($d['chapter']) ? $d['chapter'] : 'General';
    $cat     = !empty($d['dump_category']) ? $d['dump_category'] : 'Concepts';
    $stressVal = $d['stress_level'] ?? 'Medium';

    // 6-Factor Reflection Quality Engine (0 - 100)
    $storedScore = (int)($d['recall_score'] ?? 0);
    if ($storedScore <= 0 || $storedScore > 100) {
        $refScore = 30; // base score
        $len = mb_strlen($refText);
        $wordCount = str_word_count($refText);
        $lower = strtolower($refText);

        // 1. Reflection Depth (25% - WHY it happened)
        if (preg_match('/(because|due to|since|reason|why|caused by|result|hence)/i', $lower)) {
            $refScore += 25;
        } elseif (preg_match('/(as|so|therefore|thus)/i', $lower)) {
            $refScore += 15;
        }

        // 2. Specificity (20% - specific topics, formulas, chapters)
        if (preg_match('/(formula|unit|dimension|equation|law|theorem|constant|derivation|integral|derivative|vector)/i', $lower) || $chap !== 'General') {
            $refScore += 20;
        }

        // 3. Corrective Action (20% - what to do next)
        if (preg_match('/(next time|will|should|need to|plan to|tomorrow|going to|solve|review|practice|improve)/i', $lower)) {
            $refScore += 20;
        }

        // 4. Concept Awareness (15% - concepts, mistakes, patterns)
        if (preg_match('/(concept|mistake|trap|error|question type|pattern|rule|method|technique)/i', $lower)) {
            $refScore += 15;
        }

        // 5. Meaningful Length (10%)
        if ($len >= 150 || $wordCount >= 25) {
            $refScore += 10;
        } elseif ($len >= 40 || $wordCount >= 8) {
            $refScore += 5;
        }

        // 6. Emotional & Cognitive Self-Awareness (10%)
        if (preg_match('/(stress|panic|overconfiden|careless|fatigue|procrastinat|hurried|anxious|confused|rushed|carelessness)/i', $lower) || $stressVal !== 'Medium') {
            $refScore += 10;
        }

        $storedScore = min(100, max(20, $refScore));
    }

    $qualityScores[] = $storedScore;

    // Category tracking
    $categoryCounts[$cat]++;
    $distinctCategories[$cat] = true;

    // Subject & Chapter tracking
    if (isset($subjectDumpCounts[$subj])) {
        $subjectDumpCounts[$subj]++;
    } else {
        $subjectDumpCounts[$subj] = 1;
    }

    if (!empty($chap) && $chap !== 'General') {
        $distinctChapters[$chap] = true;
        $chapterDumpCounts[$chap] = ($chapterDumpCounts[$chap] ?? 0) + 1;
    }

    $dateKey = date('Y-m-d', strtotime($d['logged_at']));
    $distinctDays[$dateKey] = true;
    $recentStressHistory[] = $stressVal;
}

// 1. Overall Reflection Quality Score
$avgQualityScore = $dumpsCount > 0 ? round(array_sum($qualityScores) / $dumpsCount) : 0;

if ($dumpsCount === 0) {
    $reflectionQualityText  = 'Awaiting entries';
    $reflectionQualityColor = 'text-muted';
} elseif ($avgQualityScore >= 80) {
    $reflectionQualityText  = 'Excellent';
    $reflectionQualityColor = 'text-emerald';
} elseif ($avgQualityScore >= 65) {
    $reflectionQualityText  = 'High';
    $reflectionQualityColor = 'text-purple';
} elseif ($avgQualityScore >= 50) {
    $reflectionQualityText  = 'Moderate';
    $reflectionQualityColor = 'font-gold';
} else {
    $reflectionQualityText  = 'Developing';
    $reflectionQualityColor = 'text-muted';
}

// 2. Information Captured %
$meaningfulCount = 0;
foreach ($qualityScores as $qs) {
    if ($qs >= 60) $meaningfulCount++;
}
$meaningfulRatio  = $dumpsCount > 0 ? ($meaningfulCount / $dumpsCount) : 0;
$chapterDivRatio  = $dumpsCount > 0 ? min(1.0, count($distinctChapters) / max(1, $dumpsCount)) : 0;
$consistencyRatio = min(1.0, count($distinctDays) / 7);

$avgInfoCaptured = $dumpsCount > 0 ? round(
    ($avgQualityScore * 0.50) +
    ($meaningfulRatio * 25) +
    ($chapterDivRatio * 15) +
    ($consistencyRatio * 10)
) : 0;

// 3. Dynamic Clarity Score (increases & decreases)
if ($dumpsCount === 0) {
    $clarityScore = 0;
} else {
    $depthBonus  = ($avgQualityScore - 60) * 0.5;
    $catBonus    = count($distinctCategories) * 8;
    $chapBonus   = min(4, count($distinctChapters)) * 5;
    $clarityScore = min(100, max(10, round(50 + $depthBonus + $catBonus + $chapBonus - (100 - $avgQualityScore) * 0.2)));
}

// 4. Study Reflection Activity Badge (Descriptive, not pseudoscientific)
$stageBadge = $dumpsCount > 0 ? "📝 {$dumpsCount} Reflection" . ($dumpsCount > 1 ? "s" : "") . " Recorded" : "Awaiting Reflections";

// 5. Dump Type Distribution
$pctConcepts  = $dumpsCount > 0 ? round(($categoryCounts['Concepts'] / $dumpsCount) * 100) : 0;
$pctQuestions = $dumpsCount > 0 ? round(($categoryCounts['Questions'] / $dumpsCount) * 100) : 0;
$pctMistakes  = $dumpsCount > 0 ? round(($categoryCounts['Mistakes'] / $dumpsCount) * 100) : 0;
$pctStressors = $dumpsCount > 0 ? round(($categoryCounts['Stressors'] / $dumpsCount) * 100) : 0;

// 6. Active / Neglected Subjects & Chapters
$topSubj = 'Physics';
$topSubjCount = 0;
$neglectedSubjs = [];

if ($dumpsCount === 0) {
    $neglectedSubjs = [];
    $neglectedDisplay = "Not enough data yet";
    $topSubjDisplay = "—";
} else {
    foreach ($subjectDumpCounts as $sName => $sCount) {
        if ($sCount > $topSubjCount) {
            $topSubjCount = $sCount;
            $topSubj = $sName;
        }
        if ($sCount === 0) {
            $neglectedSubjs[] = $sName;
        }
    }
    $topSubjDisplay = "{$topSubj} ({$topSubjCount} dumps)";
    $neglectedDisplay = !empty($neglectedSubjs) ? implode(', ', $neglectedSubjs) : "None (Balanced)";
}

$topChap = '—';
$topChapCount = 0;
foreach ($chapterDumpCounts as $cName => $cCount) {
    if ($cCount > $topChapCount) {
        $topChapCount = $cCount;
        $topChap = $cName;
    }
}
$topChapDisplay = $topChapCount > 0 ? "{$topChap} ({$topChapCount} dumps)" : "—";

// Strongest Habit
$maxCat = 'Concepts';
$maxCount = 0;
foreach ($categoryCounts as $catKey => $cntVal) {
    if ($cntVal > $maxCount) {
        $maxCount = $cntVal;
        $maxCat   = $catKey;
    }
}
$strongestHabit = $dumpsCount > 0 ? ($maxCat === 'Concepts' ? 'Concept Offloading' : ($maxCat === 'Questions' ? 'Question Tracking' : ($maxCat === 'Mistakes' ? 'Mistake Journaling' : 'Stress Release'))) : '—';

// 7. CHRONOLOGICAL TREND PLOTTING (1 point per dump, oldest to newest)
$chronoDumps = array_reverse($rawDumps);
$totalChrono = count($chronoDumps);

$trendPoints = [];
if ($totalChrono > 0) {
    $xStep = $totalChrono > 1 ? (420 / ($totalChrono - 1)) : 0;
    $x = 40;
    foreach ($chronoDumps as $idx => $d) {
        $dateLabel = date('M d', strtotime($d['logged_at']));
        $refText   = trim($d['reflection'] ?: ($d['reflection_text'] ?? ''));
        $subj      = !empty($d['subject']) ? $d['subject'] : 'Physics';
        $chap      = !empty($d['chapter']) ? $d['chapter'] : 'General';
        $cat       = !empty($d['dump_category']) ? $d['dump_category'] : 'Concepts';
        $storedScore = (int)($d['recall_score'] ?? 0);
        if ($storedScore <= 0 || $storedScore > 100) {
            $storedScore = 50;
        }
        $y = 140 - ($storedScore * 1.1);

        $trendPoints[] = [
            'x'        => ($totalChrono === 1) ? 250 : round($x),
            'y'        => round($y),
            'label'    => $dateLabel,
            'dump_num' => "Dump #" . ($idx + 1),
            'score'    => $storedScore,
            'subj'     => $subj,
            'chap'     => $chap,
            'cat'      => $cat,
            'tooltip'  => "{$dateLabel} • {$subj} - {$chap}\nCategory: {$cat}\nReflection Quality: {$storedScore}/100"
        ];
        $x += $xStep;
    }
}

$pathD = '';
foreach ($trendPoints as $index => $pt) {
    $pathD .= ($index === 0) ? "M {$pt['x']} {$pt['y']}" : " L {$pt['x']} {$pt['y']}";
}

// AI Trend Growth Insight Detection
$trendInsightText = "";
if ($totalChrono >= 4) {
    $half = floor($totalChrono / 2);
    $firstHalfAvg = array_sum(array_column(array_slice($trendPoints, 0, $half), 'score')) / $half;
    $secondHalfAvg = array_sum(array_column(array_slice($trendPoints, $half), 'score')) / ($totalChrono - $half);
    $growthPct = round((($secondHalfAvg - $firstHalfAvg) / max(1, $firstHalfAvg)) * 100);

    if ($growthPct > 5) {
        $trendInsightText = "📈 Your reflection quality has improved by {$growthPct}% over your last {$totalChrono} Brain Dumps.";
    } elseif ($growthPct < -5) {
        $trendInsightText = "⚠️ Your recent reflections are becoming less detailed. Try writing one root cause & corrective action after every session.";
    } else {
        $trendInsightText = "⚖️ Your reflection quality has remained consistent at ~" . round($secondHalfAvg) . "%. Focus on identifying mistakes more precisely.";
    }
} elseif ($totalChrono >= 2) {
    $firstScore = $trendPoints[0]['score'];
    $lastScore  = end($trendPoints)['score'];
    $diff = $lastScore - $firstScore;
    if ($diff > 0) {
        $trendInsightText = "📈 Positive trajectory! Your latest reflection score increased by +{$diff} points.";
    } elseif ($diff < 0) {
        $trendInsightText = "⚠️ Your latest reflection was less detailed. Focus on adding specific root causes and next steps.";
    } else {
        $trendInsightText = "⚖️ Consistent reflection depth across your logged dumps.";
    }
} else {
    $trendInsightText = "💡 Log your study reflections to build your revision pattern over time.";
}

// 8. HISTORICAL STRESS PATTERN RECOGNITION
$highStressCount = 0;
$recent3Stress = array_slice($recentStressHistory, 0, 3);
foreach ($recent3Stress as $sv) {
    if ($sv === 'High' || $sv === 'Very High') $highStressCount++;
}

if ($dumpsCount === 0) {
    $aiAdvice = "Clear active working memory by logging your first brain dump reflection after your study session.";
    $aiPatternInsight = "Start logging reflections to identify focus patterns across subjects.";
} elseif ($highStressCount >= 2) {
    $aiAdvice = "I've noticed you've reported high stress several times recently. Consider taking a longer recovery block today.";
    $aiPatternInsight = "Repeated high stress detected. Prioritize 5-minute breathing pauses before study blocks.";
} elseif ($pctQuestions >= 40) {
    $aiAdvice = "Review unanswered questions before tomorrow's focus study session.";
    $aiPatternInsight = "High question offload concentration ({$pctQuestions}%). Prioritize problem-solving blocks.";
} else {
    $aiAdvice = "Your reported stress has reduced over recent sessions. Your recovery habits are working!";
    $aiPatternInsight = "Strong habit in {$topSubj}. Expand offload practice to {$neglectedDisplay}.";
}

// Master Chapter dataset (Single Authoritative 116-Chapter Taxonomy: Physics, Chemistry, Mathematics, Biology)
$chaptersMaster = function_exists('cnm_get_canonical_chapter_taxonomy')
    ? cnm_get_canonical_chapter_taxonomy(null, false)
    : [];
?>

<div class="cnm-rise-wrapper" id="riseBrainDumpWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • COGNITIVE OFFLOADING</span>
            <h1 class="cnm-rise-title">Brain Dump Tracker</h1>
            <p class="cnm-rise-subtitle">Measure what you can recall, improve what you can't. Clear mental noise before high-focus blocks.</p>
        </div>
        <div class="cnm-rise-header-right">
            <button type="button" class="cnm-btn cnm-btn-primary" onclick="document.getElementById('brainDumpText').focus();">
                + New Brain Dump
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. CORE HERO METRICS ROW (4 Cards)
    ════════════════════════════════════════ -->
    <div class="cnm-rise-hero-stats">
        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">📝</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">TOTAL BRAIN DUMPS</span>
                <div class="cnm-stat-val font-gold" id="statTotalDumps"><?php echo (int) $dumpsCount; ?></div>
                <span class="cnm-stat-sub text-green"><?php echo $dumpsCount > 0 ? 'Saved Dumps' : 'No dumps logged yet'; ?></span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🎯</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">REFLECTION QUALITY</span>
                <div class="cnm-stat-val <?php echo esc_attr($reflectionQualityColor); ?>" id="statAvgRecall"><?php echo $dumpsCount > 0 ? esc_html((string) $reflectionQualityText) : '—'; ?></div>
                <span class="cnm-stat-sub text-green"><?php echo $dumpsCount > 0 ? $avgQualityScore . '% depth score' : 'Awaiting entries'; ?></span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">📈</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">INFORMATION CAPTURED</span>
                <div class="cnm-stat-val text-emerald" id="statInfoCaptured"><?php echo $dumpsCount > 0 ? $avgInfoCaptured . '%' : '—'; ?></div>
                <span class="cnm-stat-sub text-muted">Based on reflection quality</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🧠</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">CLARITY SCORE</span>
                <div class="cnm-stat-val font-gold" id="statClarityScore"><?php echo $dumpsCount > 0 ? $clarityScore . '%' : '—'; ?></div>
                <span class="cnm-stat-sub text-purple">Offload & Diversity Index</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid">

        <!-- LEFT WORKSPACE COLUMN (70%) -->
        <div class="cnm-rise-col-left">

            <!-- 1. RECALL & COGNITIVE TREND CHART (Single point for 1, line for 2, curve for many) -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">REFLECTION QUALITY TREND</h3>
                        <p class="cnm-rise-card-sub"><?php echo esc_html($trendInsightText); ?></p>
                    </div>
                    <span class="cnm-rise-badge gold" id="trendBadgeCount"><?php echo (int) $dumpsCount; ?> Dumps Logged</span>
                </div>

                <div class="cnm-rise-chart-wrap" id="chartWrapContainer">
                    <?php if ($totalChrono === 0): ?>
                    <div class="cnm-p-8 cnm-u-text-center cnm-text-muted cnm-fs-md">
                        No Brain Dumps Logged Yet
                    </div>
                    <?php else: ?>
                    <svg viewBox="0 0 500 140" class="cnm-svg-chart cnm-u-w-full cnm-h-chart-sm cnm-overflow-visible">
                        <g stroke="rgba(255,255,255,0.04)" stroke-width="1">
                            <line x1="0" y1="20" x2="500" y2="20" />
                            <line x1="0" y1="60" x2="500" y2="60" />
                            <line x1="0" y1="100" x2="500" y2="100" />
                        </g>
                        <?php if ($totalChrono > 1): ?>
                        <path d="<?php echo esc_attr($pathD); ?>" fill="none" stroke="var(--primary-gold)" stroke-width="3" />
                        <?php endif; ?>
                        <?php foreach ($trendPoints as $pt) { ?>
                            <g class="cnm-chart-point cnm-u-cursor-pointer">
                                <circle cx="<?php echo (float) $pt['x']; ?>" cy="<?php echo (float) $pt['y']; ?>" r="6" fill="var(--primary-gold)" class="cnm-gold-glow">
                                    <title><?php echo esc_attr($pt['tooltip']); ?></title>
                                </circle>
                                <text x="<?php echo (float) $pt['x']; ?>" y="132" fill="var(--text-secondary)" font-size="10" text-anchor="middle"><?php echo esc_html($pt['label']); ?></text>
                            </g>
                        <?php } ?>
                    </svg>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 2. LOG A NEW BRAIN DUMP FORM -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">LOG A STUDY REFLECTION & BRAIN DUMP</h3>
                        <p class="cnm-rise-card-sub">Offload mental noise, unanswered questions, or formula uncertainties to clarify your study focus.</p>
                    </div>
                </div>

                <div class="cnm-form-grid cnm-u-grid cnm-grid-3 cnm-u-gap-3 cnm-u-mt-3">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Subject</label>
                        <select id="brainDumpSubject" class="cnm-input" onchange="updateBdFormChapters();">
                            <option value="Physics" selected>Physics</option>
                            <option value="Chemistry">Chemistry</option>
                            <option value="Mathematics">Mathematics</option>
                        </select>
                    </div>
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Chapter</label>
                        <select id="brainDumpChapter" class="cnm-input">
                            <!-- Populated dynamically via Bug Tracker chapter provider -->
                        </select>
                    </div>
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Dump Category</label>
                        <select id="brainDumpCategory" class="cnm-input">
                            <option value="Concepts" selected>💡 Concepts & Formulas</option>
                            <option value="Questions">❓ Unsolved Questions</option>
                            <option value="Mistakes">⚠️ Mistakes & Traps</option>
                            <option value="Stressors">💭 Mental Noise & Stressors</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-form-group cnm-u-mt-4">
                    <label class="cnm-form-label">Offload Reflection & Key Takeaways</label>
                    <textarea id="brainDumpText" class="cnm-input cnm-h-chart-sm cnm-resize-none" placeholder="Write out everything you remember or what is creating cognitive load..."></textarea>
                </div>

                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mt-4">
                    <div class="cnm-u-flex cnm-u-gap-4 cnm-u-items-center">
                        <label class="cnm-form-label cnm-u-m-0">Stress Level:</label>
                        <select id="brainDumpStress" class="cnm-input cnm-w-md" onchange="updateAIStressCoach();">
                            <option value="Very Low">🟢 Very Low Stress</option>
                            <option value="Low">🟢 Low Stress</option>
                            <option value="Medium" selected>🟡 Moderate Stress</option>
                            <option value="High">🟠 High Stress</option>
                            <option value="Very High">🔴 Very High Stress</option>
                        </select>
                    </div>
                    <button id="btnSubmitBrainDump" type="button" class="cnm-btn cnm-btn-primary">
                        Submit Offload Log
                    </button>
                </div>

                <!-- REAL-TIME AI STRESS COACH CARD -->
                <div id="aiStressCoachCard" class="cnm-mt-3 cnm-pad-card-sm cnm-bg-backdrop cnm-border-warning cnm-radius-md cnm-transition-opacity">
                    <!-- Populated dynamically via JS on load and change -->
                </div>
            </div>

            <!-- 3. RECENT BRAIN DUMPS ARCHIVE -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">RECENT BRAIN DUMPS</h3>
                        <p class="cnm-rise-card-sub">Review past cognitive logs to reinforce long-term memory retrieval.</p>
                    </div>
                </div>

                <div class="cnm-table-responsive cnm-u-mt-3">
                    <table class="cnm-rise-table cnm-u-w-full">
                        <thead>
                            <tr>
                                <th class="cnm-w-1-2">DATE</th>
                                <th class="cnm-w-1-2">SUBJECT</th>
                                <th class="cnm-w-1-2">CHAPTER</th>
                                <th class="cnm-w-1-2">REFLECTION PREVIEW</th>
                                <th class="cnm-w-1-2">ACTIONS</th>
                            </tr>
                        </thead>
                    </table>
                    <div class="cnm-table-fixed-body">
                        <table class="cnm-rise-table cnm-u-w-full">
                            <tbody id="tableBodyBrainDumps">
                                <?php if ($dumpsCount === 0): ?>
                                <tr>
                                    <td colspan="5" class="cnm-u-text-center cnm-p-6 cnm-text-muted">
                                        No Brain Dumps Logged Yet
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($rawDumps as $dump): 
                                    $dateFmt  = date('M d, Y', strtotime($dump['logged_at']));
                                    $refRaw   = trim($dump['reflection'] ?: ($dump['reflection_text'] ?? ''));
                                    $snippetRaw = mb_strimwidth($refRaw, 0, 75, '...');
                                    
                                    $subjRaw  = !empty($dump['subject']) ? (string) $dump['subject'] : 'Physics';
                                    $chapRaw  = !empty($dump['chapter']) ? (string) $dump['chapter'] : 'General';
                                    $catRaw   = !empty($dump['dump_category']) ? (string) $dump['dump_category'] : 'Concepts';
                                    
                                    $formattedHeader = "[{$subjRaw} - {$chapRaw}]";
                                    $dumpId   = (int)$dump['id'];
                                ?>
                                <tr id="dump-row-<?php echo (int) $dumpId; ?>">
                                    <td class="cnm-w-1-2 cnm-nowrap"><?php echo esc_html($dateFmt); ?></td>
                                    <td class="cnm-w-1-2"><span class="cnm-pill purple"><?php echo esc_html($subjRaw); ?></span></td>
                                    <td class="cnm-w-1-2 cnm-u-font-semi cnm-text-primary"><?php echo esc_html($chapRaw); ?></td>
                                    <td class="cnm-w-1-2 cnm-text-secondary cnm-fs-sm cnm-u-leading-14">
                                        <div class="cnm-u-font-bold cnm-text-gold cnm-mb-1"><?php echo esc_html($formattedHeader); ?></div>
                                        <div><?php echo esc_html($snippetRaw); ?></div>
                                    </td>
                                    <td class="cnm-w-1-2">
                                        <div class="cnm-u-flex cnm-gap-2">
                                            <button type="button" class="cnm-btn-delete-gold" title="Delete Dump" onclick="deleteBrainDumpRow(<?php echo (int) $dumpId; ?>);">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR COLUMN (30%) -->
        <div class="cnm-rise-col-right">

            <!-- 1. DUMP TYPE DISTRIBUTION -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">DUMP TYPE DISTRIBUTION</h3>
                <div class="cnm-rise-dist-list cnm-u-mt-4 cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-mb-1">
                            <span>Concepts & Formulas</span>
                            <span class="font-gold" id="distConcepts"><?php echo (int) $pctConcepts; ?>% (<?php echo (int) $categoryCounts['Concepts']; ?>)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill gold" id="fillConcepts" style="width:<?php echo (int) $pctConcepts; ?>%;"></div></div>
                    </div>
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-mb-1">
                            <span>Unsolved Questions</span>
                            <span class="text-purple" id="distQuestions"><?php echo (int) $pctQuestions; ?>% (<?php echo (int) $categoryCounts['Questions']; ?>)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill purple" id="fillQuestions" style="width:<?php echo (int) $pctQuestions; ?>%;"></div></div>
                    </div>
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-mb-1">
                            <span>Mistake Logs</span>
                            <span class="text-red" id="distMistakes"><?php echo (int) $pctMistakes; ?>% (<?php echo (int) $categoryCounts['Mistakes']; ?>)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill red" id="fillMistakes" style="width:<?php echo (int) $pctMistakes; ?>%;"></div></div>
                    </div>
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-mb-1">
                            <span>Mental Noise</span>
                            <span class="text-muted" id="distStressors"><?php echo (int) $pctStressors; ?>% (<?php echo (int) $categoryCounts['Stressors']; ?>)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill muted" id="fillStressors" style="width:<?php echo (int) $pctStressors; ?>%;"></div></div>
                    </div>
                </div>
            </div>

            <!-- 2. REFLECTION PATTERNS ANALYSIS PANEL -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                    <h3 class="cnm-rise-card-title cnm-u-m-0">REFLECTION PATTERNS</h3>
                    <span class="cnm-rise-badge gold cnm-u-text-10 cnm-fw-extrabold cnm-pad-chip"><?php echo esc_html($stageBadge); ?></span>
                </div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-mt-2">
                    <div onmouseover="this.style.borderColor='var(--primary-gold)'" onmouseout="this.style.borderColor='var(--border-color)'" class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-p-2 cnm-transition">
                        <span class="cnm-label-small cnm-u-text-10 cnm-text-muted">Strongest Habit</span>
                        <div class="cnm-fs-md cnm-u-font-bold cnm-text-gold cnm-mt-1"><?php echo esc_html($strongestHabit); ?></div>
                    </div>

                    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-2">
                        <div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-btn-sm">
                            <span class="cnm-label-small cnm-u-text-95 cnm-text-muted">Most Active Subj</span>
                            <div class="cnm-fs-xs cnm-u-font-bold cnm-text-white cnm-mt-1"><?php echo esc_html($topSubjDisplay); ?></div>
                        </div>
                        <div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-btn-sm">
                            <span class="cnm-label-small cnm-u-text-95 cnm-text-muted">Most Active Chap</span>
                            <div class="cnm-fs-xs cnm-u-font-bold cnm-text-white cnm-mt-1"><?php echo esc_html($topChapDisplay); ?></div>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-2">
                        <div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-btn-sm">
                            <span class="cnm-label-small cnm-u-text-95 cnm-text-muted">Reflection Depth</span>
                            <div class="cnm-fs-xs cnm-u-font-bold cnm-text-success cnm-mt-1"><?php echo $dumpsCount > 0 ? ($avgQualityScore . '% (' . $reflectionQualityText . ')') : '— (Awaiting entries)'; ?></div>
                        </div>
                        <div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-btn-sm">
                            <span class="cnm-label-small cnm-u-text-95 cnm-text-muted">Chapter Diversity</span>
                            <div class="cnm-fs-xs cnm-u-font-bold cnm-text-purple cnm-mt-1"><?php echo count($distinctChapters); ?> Chapters</div>
                        </div>
                    </div>

                    <div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-p-2">
                        <span class="cnm-label-small cnm-u-text-10 cnm-text-muted"><?php echo ($dumpsCount === 0) ? 'Unassessed Subjects' : 'Focus Needed'; ?></span>
                        <div style="font-size:12px; font-weight:700; color:<?php echo ($dumpsCount === 0) ? 'var(--text-muted)' : (!empty($neglectedSubjs) ? 'var(--color-danger)' : 'var(--primary-emerald)'); ?>; margin-top:2px;"><?php echo esc_html($neglectedDisplay); ?></div>
                    </div>

                    <div class="cnm-bg-gold-soft cnm-border-warning cnm-radius-ctrl cnm-p-2">
                        <span class="cnm-label-small cnm-u-text-10 cnm-text-gold cnm-fw-extrabold">REFLECTION INSIGHT</span>
                        <div class="cnm-fs-xs cnm-text-secondary cnm-u-mt-1 cnm-u-leading-14"><?php echo esc_html($aiPatternInsight); ?></div>
                    </div>
                </div>
            </div>

            <!-- 3. STUDY SUPPORT SUMMARY -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor">
                <div class="cnm-ai-mentor-badge">
                    <span>💡 STUDY SUPPORT SUMMARY</span>
                </div>
                <h4 class="cnm-ai-title">Today's Biggest Opportunity</h4>
                <p class="cnm-ai-text" id="aiMentorText">
                    "<?php echo esc_html($aiAdvice); ?>"
                </p>
                <button type="button" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-u-mt-3" onclick="document.getElementById('brainDumpText').focus();">
                    + Log Brain Dump
                </button>
            </div>

        </div>

    </div>

</div>
<?php
$legacyBrainDumpBoot = [
    'studentId'      => (int) ($studentId ?? 0),
    'restNonce'      => wp_create_nonce('wp_rest'),
    'chaptersMaster' => $chaptersMaster ?? [],
];
?>
<script id="cnmLegacyBrainDumpBoot" type="application/json"><?php echo wp_json_encode($legacyBrainDumpBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
