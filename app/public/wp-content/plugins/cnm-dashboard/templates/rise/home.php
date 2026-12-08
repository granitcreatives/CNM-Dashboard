<?php
/**
 * RISE Performance Home & Rehearsal Setup Template
 *
 * @var array $payload
 * @var int $studentId
 * @var bool $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$active     = $payload['active_rehearsal'] ?? null;
$history    = $payload['history'] ?? [];
$templates  = $payload['available_templates'] ?? [];
$summary    = $payload['evidence_summary'] ?? [];
$isParent   = !empty($is_parent_view);

// Hydrate Rank-Jump Simulator from completed RISE rehearsals, wp_cnm_test_scores, and autopsy error buckets
$rawExamMeta = strtoupper((string)(get_user_meta((int)$studentId, 'cnm_target_exam', true) ?: ($history[0]['exam_type'] ?? 'JEE')));
$simExamType = (strpos($rawExamMeta, 'NEET') !== false) ? 'NEET' : 'JEE';
$defaultTemplateIdx = 0;
foreach ($templates as $tIdx => $tItem) {
    if (strtoupper((string)($tItem['exam_type'] ?? '')) === $simExamType) {
        $defaultTemplateIdx = (int)$tIdx;
        break;
    }
}
$defaultDurationSec = (int)($templates[$defaultTemplateIdx]['duration_seconds'] ?? 1800);
if (!in_array($defaultDurationSec, [900, 1200, 1800, 2700, 3600], true)) {
    $defaultDurationSec = 1800;
}
$simDefaultMax = ($simExamType === 'NEET') ? 720.0 : 300.0;
$simCompletedCount = (int)($summary['total_completed_rehearsals'] ?? 0);
$simBaseScore = (float)($summary['total_score_obtained'] ?? 0);
$simMaxScore  = (float)($summary['total_max_score'] ?? 0);
$simIncorrectCount = 0;
$simUnattemptedCount = 0;
foreach ($history as $hItem) {
    if (in_array($hItem['status'] ?? '', ['submitted', 'expired'], true)) {
        $scSum = $hItem['score_summary'] ?? [];
        $simIncorrectCount += (int)($scSum['incorrect_count'] ?? 0);
        $simUnattemptedCount += (int)($scSum['unattempted_count'] ?? 0);
    }
}

$simTestScoreCount = 0;
$simAutopsySlipMarks = 0.0;
$simAutopsySlipCount = 0;
$latestScore = is_array($external_latest_score ?? null) ? $external_latest_score : null;
if ($latestScore && (float)($latestScore['max_marks'] ?? 0) > 0) {
    $simTestScoreCount = 1;
    if ($simCompletedCount === 0 || (float)$latestScore['max_marks'] >= $simMaxScore) {
        $simBaseScore = (float)($latestScore['score_obtained'] ?? 0);
        $simMaxScore  = (float)$latestScore['max_marks'];
        $simIncorrectCount = max($simIncorrectCount, (int)($latestScore['incorrect_count'] ?? 0));
        $simUnattemptedCount = max($simUnattemptedCount, (int)($latestScore['unattempted_count'] ?? 0));
    }
}
$slipRow = is_array($external_slip_summary ?? null) ? $external_slip_summary : null;
if ($slipRow && (int)($slipRow['cnt'] ?? 0) > 0) {
    $simAutopsySlipCount = (int)$slipRow['cnt'];
    $simAutopsySlipMarks = (float)($slipRow['total_loss'] ?? 0);
}

$simIsCalibration = ($simCompletedCount === 0 && $simTestScoreCount === 0 && $simAutopsySlipCount === 0);
$simSampleSize = $simCompletedCount > 0 ? $simCompletedCount : $simTestScoreCount;
$simConfidenceLabel = $simSampleSize >= 5 ? 'Moderate Confidence' : ($simSampleSize >= 2 ? 'Low-Moderate Confidence' : 'Low Confidence');
if ($simMaxScore <= 0) {
    $simMaxScore = $simDefaultMax;
}
if ($simIsCalibration) {
    $simBaseScore = 0.0;
    $simIncorrectCount = 0;
    $simUnattemptedCount = 0;
    $simSlipPoolMarks = 0;
    $simBasePct = 0.0;
} else {
    $simBaseScore = max(0.0, min($simMaxScore, $simBaseScore));
    $simSlipPoolMarks = $simAutopsySlipMarks > 0 ? (int)round($simAutopsySlipMarks) : max(0, (int)($simIncorrectCount * 5));
    $simSlipPoolMarks = (int)min(max(0, $simMaxScore - $simBaseScore), max(0, $simSlipPoolMarks));
    $simBasePct = $simMaxScore > 0 ? round(($simBaseScore / $simMaxScore) * 100, 1) : 0.0;
}

// Hydrate chronological score trajectory from completed rehearsals + wp_cnm_test_scores
$trajPoints = [];
foreach ($history as $hItem) {
    if (in_array($hItem['status'] ?? '', ['submitted', 'expired'], true) && (float)($hItem['max_score'] ?? 0) > 0) {
        $obt = (float)($hItem['score_obtained'] ?? 0);
        $mx  = (float)$hItem['max_score'];
        $rawDt = (string)($hItem['submitted_at'] ?? ($hItem['started_at'] ?? ''));
        $trajPoints[] = [
            'ts'       => $rawDt !== '' ? (strtotime($rawDt) ?: 0) : 0,
            'label'    => (string)($hItem['title'] ?? 'Timed Rehearsal'),
            'date'     => $rawDt !== '' ? substr($rawDt, 0, 10) : 'Rehearsal',
            'obtained' => $obt,
            'max'      => $mx,
            'pct'      => round(max(0.0, min(100.0, ($obt / $mx) * 100.0)), 1),
        ];
    }
}
$scoreRows = is_array($score_trend_rows ?? null) ? $score_trend_rows : [];
foreach ($scoreRows as $sr) {
    $obt = (float)($sr['score_obtained'] ?? 0);
    $mx  = (float)($sr['max_marks'] ?? 0);
    if ($mx > 0) {
        $dt = (string)($sr['attempt_date'] ?? '');
        $trajPoints[] = [
            'ts'       => $dt !== '' ? (strtotime($dt) ?: 0) : 0,
            'label'    => (!empty($sr['test_name_custom']) ? (string)$sr['test_name_custom'] : ('Test Attempt #' . (int)($sr['score_id'] ?? 0))),
            'date'     => $dt !== '' ? substr($dt, 0, 10) : 'Mock',
            'obtained' => $obt,
            'max'      => $mx,
            'pct'      => round(max(0.0, min(100.0, ($obt / $mx) * 100.0)), 1),
        ];
    }
}
usort($trajPoints, static function ($a, $b) {
    return ($a['ts'] <=> $b['ts']);
});
$trajPoints = array_slice($trajPoints, -10);
$trajCount  = count($trajPoints);
$trajBestPt = null;
foreach ($trajPoints as $pt) {
    if ($trajBestPt === null || $pt['pct'] > $trajBestPt['pct']) {
        $trajBestPt = $pt;
    }
}
$trajDelta = ($trajCount >= 2) ? round($trajPoints[$trajCount - 1]['pct'] - $trajPoints[$trajCount - 2]['pct'], 1) : null;
?>

<div class="cnm-rise-container" id="cnm-rise-home-root" data-student-id="<?php echo esc_attr((string)$studentId); ?>">

    <!-- Programme Navigation Strip (1:1 Order & Labels with Left Sidebar) -->
    <nav class="cnm-rise-nav-strip" aria-label="RISE Programme Navigation">
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-nav-tab active" aria-current="page">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
            <span data-cnm-lex="rise.nav.home"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.home', (int) $studentId, 'Mock Tests') : 'Exam Cockpit'); ?></span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
            <span data-cnm-lex="rise.nav.analytics"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.analytics', (int) $studentId, 'Score & Accuracy Report') : 'Debrief & Analytics'); ?></span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span data-cnm-lex="rise.nav.autopsy"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.autopsy', (int) $studentId, 'Test Error Analysis') : 'Autopsy & Synthesis'); ?></span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span data-cnm-lex="rise.nav.exam_plan"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.exam_plan', (int) $studentId, 'Exam-Day Checklist') : 'Exam-Day Plan'); ?></span>
        </a>
    </nav>

    <!-- Top Hero / Honest Orientation -->
    <div class="cnm-rise-hero" style="margin-top: 20px;">
        <div class="cnm-rise-badge">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'rise', 'is_readonly_banner' => true]); } } ?><span data-cnm-lex="shell.rise_label"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('shell.rise_label', (int) $studentId, 'MOCK TESTS') : 'RISE · Exam Performance Lab'); ?></span></div>
        <h1 class="cnm-rise-title" data-cnm-lex="rise.hero.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.hero.title', (int) $studentId, 'Mock Tests') : 'Timed Exam Rehearsals'); ?></h1>
        <p class="cnm-rise-lead" data-cnm-lex="rise.hero.sub">
            <?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.hero.sub', (int) $studentId, 'Practice timed exam papers in a calm, real-exam layout.') : 'Server-timed sectional and full-length exam rehearsals with authentic JEE/NEET marking.'); ?>
        </p>

        <div class="cnm-rise-notice-strip" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span><strong>Exam Practice:</strong> Rehearsals provide simulated exam practice with an exam-standard timer. All metrics reflect actual completed attempts with explicit denominators.</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-notice-strip cnm-rise-notice-parent" role="note" style="margin-top: 12px; background: rgba(78, 205, 196, 0.1); border-color: rgba(78, 205, 196, 0.3);">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
                <span><strong>Parent / Observer Mode:</strong> You are viewing historical scores and debrief summaries in read-only mode. Live exam taking is reserved strictly for the student.</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Prominent NTA 3-Hr CBT Mock Series Launcher Card -->
    <section class="cnm-rise-card" id="cnmNtaCbtLauncherCard" aria-label="NTA 3-Hr CBT Mock Series"
             style="margin-top: 18px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; border: 1px solid rgba(56, 189, 248, 0.42); background: linear-gradient(135deg, rgba(37, 99, 235, 0.16) 0%, rgba(17, 26, 43, 0.92) 100%);">
        <div style="flex: 1; min-width: 260px;">
            <span class="cnm-rise-badge" style="background: rgba(56, 189, 248, 0.18); color: #38BDF8; border-color: rgba(56, 189, 248, 0.4);">NEW · OFFICIAL NTA PATTERN SIMULATOR</span>
            <h2 class="cnm-rise-section-title" style="margin: 8px 0 6px; font-size: 1.2rem;">NTA 3-Hr CBT Mock Series (JEE Main · JEE Advanced · NEET UG)</h2>
            <p class="cnm-rise-lead" style="margin: 0; font-size: 0.92rem;">
                Full-pattern subject tabs, 5-state NTA palette, Section B on-screen numeric keypad, JEE Advanced +4/+3/+2/+1/-2 partial marking, and exam-calibrated percentile curves.
            </p>
        </div>
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt')); ?>"
               class="cnm-rise-btn cnm-rise-btn-primary"
               id="cnmLaunchNtaCbtBtn"
               style="min-height: 44px; padding: 0 22px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; font-weight: 800;">
                Open NTA 3-Hr CBT Mock Series &rarr;
            </a>
        </div>
    </section>

    <?php
    // Gamified Mode Only: Boss Arena Telemetry Deck data preparation
    $bossCorrectCount = 0;
    foreach ($history as $hItem) {
        if (in_array($hItem['status'] ?? '', ['submitted', 'expired'], true)) {
            $scSum = $hItem['score_summary'] ?? [];
            $bossCorrectCount += (int) ($scSum['correct_count'] ?? 0);
        }
    }
    if ($latestScore && (float) ($latestScore['max_marks'] ?? 0) > 0 && ($simCompletedCount === 0 || (float) $latestScore['max_marks'] >= $simMaxScore)) {
        if (isset($latestScore['correct_count'])) {
            $bossCorrectCount = max($bossCorrectCount, (int) $latestScore['correct_count']);
        }
    }
    if ($bossCorrectCount <= 0 && $simBaseScore > 0) {
        $bossCorrectCount = max(1, (int) round(($simBaseScore + $simIncorrectCount) / 4));
    }
    $bossAttemptedTotal = $bossCorrectCount + $simIncorrectCount;
    $bossAccuracyPct    = $bossAttemptedTotal > 0 ? (int) round(($bossCorrectCount / $bossAttemptedTotal) * 100) : 0;

    $bossAscensionPoints = [];
    if ($trajCount >= 2) {
        foreach ($trajPoints as $tIdx => $pt) {
            $rawDateStr = (string) ($pt['date'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateStr) && strtotime($rawDateStr)) {
                $ptLbl = date('M j', strtotime($rawDateStr));
            } else {
                $ptLbl = 'Run ' . ($tIdx + 1);
            }
            $bossAscensionPoints[] = [
                'label' => $ptLbl,
                'value' => round((float) ($pt['pct'] ?? 0), 1),
            ];
        }
        $bossAscensionBadge = $trajBestPt !== null
            ? sprintf('Best: %.1f%%', (float) $trajBestPt['pct'])
            : ($trajCount . ' Runs');
    } elseif ($trajCount === 1) {
        $firstDateStr = (string) ($trajPoints[0]['date'] ?? '');
        $firstLbl = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $firstDateStr) && strtotime($firstDateStr))
            ? date('M j', strtotime($firstDateStr))
            : 'Run 1';
        $bossAscensionPoints = [
            ['label' => 'Start',   'value' => 0],
            ['label' => $firstLbl, 'value' => round((float) ($trajPoints[0]['pct'] ?? 0), 1)],
        ];
        $bossAscensionBadge = sprintf('1 Run · %.1f%%', (float) ($trajPoints[0]['pct'] ?? 0));
    } else {
        $calBase = round(max(0.0, min(100.0, $simBasePct)), 1);
        $bossAscensionPoints = [
            ['label' => 'Ref Base', 'value' => $calBase],
            ['label' => 'Run 1',    'value' => round(min(95.0, $calBase + 6.0), 1)],
            ['label' => 'Run 2',    'value' => round(min(97.0, $calBase + 12.0), 1)],
            ['label' => 'Target',   'value' => round(min(99.0, $calBase + 18.0), 1)],
        ];
        $bossAscensionBadge = 'Calibration Model';
    }

    $bossAscensionChartData = [
        'points' => $bossAscensionPoints,
        'unit'   => '%',
        'accent' => 'gold',
    ];

    $bossReadinessVal = (int) round(max(0.0, min(100.0, $simBasePct)));
    $bossReadinessSub = $simIsCalibration
        ? ('Ref · ' . $simExamType)
        : ($bossReadinessVal >= 75 ? 'Exam Ready' : ($bossReadinessVal >= 50 ? 'Building Pace' : 'Calibration Phase'));
    $bossReadinessChartData = [
        'value'    => $bossReadinessVal,
        'max'      => 100,
        'label'    => 'Readiness',
        'sublabel' => $bossReadinessSub,
        'unit'     => '%',
        'accent'   => 'cyan',
    ];

    $bossAccuracyChartData = [
        'centerValue' => $bossAccuracyPct . '%',
        'centerLabel' => $simIsCalibration ? 'Ref Hit Rate' : 'Hit Rate',
        'slices'      => [
            ['label' => 'Est. Correct', 'value' => $bossCorrectCount,    'color' => '#10B981'],
            ['label' => 'Incorrect',    'value' => $simIncorrectCount,   'color' => '#F43F5E'],
            ['label' => 'Unattempted',  'value' => $simUnattemptedCount, 'color' => '#F59E0B'],
        ],
    ];
    ?>
    <!-- Gamified Mode Only: Boss Arena Telemetry Deck -->
    <section class="cnm-gchart-grid cnm-gchart-grid--3 cnm-gamified-only" id="cnmBossArenaCharts" aria-label="Boss Arena Telemetry Deck" style="margin-top: 20px; margin-bottom: 20px;">
        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">BOSS SCORE ASCENSION</span>
                <span class="cnm-gchart-badge"><?php echo esc_html($bossAscensionBadge); ?></span>
            </div>
            <div class="cnm-gchart-mount"
                 id="cnmBossAscensionChart"
                 data-cnm-chart="area-sparkline"
                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($bossAscensionChartData, JSON_UNESCAPED_SLASHES)); ?>">
            </div>
        </div>

        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">EXAM READINESS SPEEDOMETER</span>
                <span class="cnm-gchart-badge"><?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?></span>
            </div>
            <div class="cnm-gchart-mount"
                 id="cnmBossReadinessChart"
                 data-cnm-chart="radial-gauge"
                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($bossReadinessChartData, JSON_UNESCAPED_SLASHES)); ?>">
            </div>
        </div>

        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">COMBAT ACCURACY SPLIT</span>
                <span class="cnm-gchart-badge"><?php echo $simIsCalibration ? esc_html('Ref · ' . $simExamType) : esc_html($bossAccuracyPct . '% Accuracy'); ?></span>
            </div>
            <div class="cnm-gchart-mount"
                 id="cnmBossAccuracyChart"
                 data-cnm-chart="donut-ring"
                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($bossAccuracyChartData, JSON_UNESCAPED_SLASHES)); ?>">
            </div>
        </div>
    </section>

    <!-- Active Rehearsal Alert (if in progress) -->
    <?php if ($active && in_array($active['status'], ['setup', 'in_progress'], true)): ?>
        <div class="cnm-rise-card cnm-rise-active-card" id="cnmActiveRehearsalBanner">
            <div class="cnm-rise-active-header">
                <div class="cnm-rise-pulsing-dot" aria-hidden="true"></div>
                <div>
                    <span class="cnm-rise-active-tag">Rehearsal In Progress</span>
                    <h2 class="cnm-rise-active-title"><?php echo esc_html($active['title']); ?></h2>
                </div>
            </div>
            <div class="cnm-rise-active-meta">
                <div class="cnm-rise-meta-item">
                    <span class="cnm-rise-meta-label">Exam Type</span>
                    <span class="cnm-rise-meta-val"><?php echo esc_html($active['exam_type']); ?></span>
                </div>
                <div class="cnm-rise-meta-item">
                    <span class="cnm-rise-meta-label">Questions</span>
                    <span class="cnm-rise-meta-val"><?php echo (int)$active['question_count']; ?> questions</span>
                </div>
                <div class="cnm-rise-meta-item">
                    <span class="cnm-rise-meta-label">Time Remaining</span>
                    <span class="cnm-rise-meta-val cnm-rise-timer-display" id="cnmHomeActiveTimer" data-remaining="<?php echo (int)$active['remaining_seconds']; ?>">
                        <?php
                        $m = (int)floor($active['remaining_seconds'] / 60);
                        $s = (int)($active['remaining_seconds'] % 60);
                        echo sprintf('%02d:%02d', $m, $s);
                        ?>
                    </span>
                </div>
            </div>

            <p class="cnm-next-step-guidance" style="font-size: 13.5px; color: #94A3B8; margin-top: 8px;">
                Timed practice builds authentic pacing and helps you practice skipping traps without pressure.
            </p>

            <?php if (!$isParent): ?>
                <div class="cnm-rise-active-actions">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($active['attempt_uid']))); ?>" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmResumeRehearsalBtn">
                        Resume Examination Cockpit &rarr;
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Rehearsal Setup / Launchpad (Students only) -->
    <?php if (!$isParent): ?>
        <div class="cnm-rise-card cnm-rise-setup-card" id="cnmRehearsalSetupCard">
            <div class="cnm-rise-card-header">
                <div>
                    <span class="cnm-rise-badge" style="margin-bottom: 6px;">🎯 YOUR #1 EXAM REHEARSAL STEP RIGHT NOW</span>
                    <h2 class="cnm-rise-section-title">Configure New Timed Rehearsal</h2>
                </div>
                <span class="cnm-rise-subtle-hint">Choose a sectional syllabus or rapid sprint to begin</span>
            </div>

            <p class="cnm-next-step-guidance" style="font-size: 13.5px; color: #94A3B8; margin-top: 8px;">
                Timed practice builds authentic pacing and helps you practice skipping traps without pressure.
            </p>

            <form id="cnmRehearsalSetupForm" class="cnm-rise-setup-form" onsubmit="return false;">
                <!-- Selected Blueprint Summary Pill -->
                <div class="cnm-rise-selected-blueprint-summary" id="cnmRiseSelectedBlueprintSummary">
                    <div>
                        <span style="font-size: 11.5px; font-weight: 700; color: #4ECDC4; text-transform: uppercase;">Active Rehearsal Target</span>
                        <div class="cnm-rise-selected-blueprint-title" id="cnmSelectedBlueprintTitle"><?php echo esc_html($templates[$defaultTemplateIdx]['title'] ?? 'Sectional Rehearsal'); ?></div>
                    </div>
                    <div class="cnm-rise-selected-blueprint-meta" id="cnmSelectedBlueprintMeta">
                        <span><?php echo esc_html($simExamType); ?></span> ·
                        <span><?php echo (int)($defaultDurationSec / 60); ?> mins</span> ·
                        <span>+4 / -1 Marking</span>
                    </div>
                </div>

                <!-- Action Button (Promoted for instant one-click launch) -->
                <div class="cnm-rise-form-actions" style="margin-bottom: 20px;">
                    <button type="button" id="cnmStartRehearsalBtn" class="cnm-rise-btn cnm-rise-btn-primary" style="font-size: 15px; padding: 12px 28px; min-height: 44px; min-width: 44px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <polygon points="5 3 19 12 5 21 5 3"></polygon>
                        </svg>
                        <span>Start Timed Rehearsal</span>
                    </button>
                    <span id="cnmStartFeedback" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>

                <!-- Progressive Disclosure Drawer: Customize Blueprint, Duration & Checklist -->
                <div class="cnm-progressive-drawer" id="cnmRiseCustomizeBlueprintDrawer" data-drawer-id="cnmRiseCustomizeBlueprintDrawer">
                    <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmRiseCustomizeBlueprintDrawer">
                        <span class="cnm-progressive-drawer__toggle-label">⚙️ Customize Rehearsal Blueprint, Duration &amp; Environment Checklist</span>
                        <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
                    </button>
                    <div class="cnm-progressive-drawer__body">
                        <!-- Template Selection Grid -->
                        <div class="cnm-rise-form-group">
                            <div class="cnm-rise-template-filter-bar">
                                <label class="cnm-rise-label" style="margin: 0;">Select Rehearsal Blueprint</label>
                                <div class="cnm-rise-stream-pills" role="group" aria-label="Filter rehearsal blueprints by stream">
                                    <button type="button" class="cnm-rise-quad-pill-btn is-selected" data-tmpl-filter="ALL">All Blueprints</button>
                                    <button type="button" class="cnm-rise-quad-pill-btn" data-tmpl-filter="NEET">NEET UG</button>
                                    <button type="button" class="cnm-rise-quad-pill-btn" data-tmpl-filter="JEE">JEE Main &amp; Adv</button>
                                </div>
                            </div>
                            <div class="cnm-rise-template-grid" role="radiogroup" aria-label="Rehearsal blueprint templates">
                                <?php foreach ($templates as $idx => $t):
                                    $tExam = strtoupper((string)($t['exam_type'] ?? 'JEE'));
                                    $tDur  = (int)($t['duration_seconds'] ?? 1800);
                                    $isSel = ($idx === $defaultTemplateIdx);
                                ?>
                                    <label class="cnm-rise-template-option <?php echo $isSel ? 'selected' : ''; ?>"
                                           for="tmpl_<?php echo esc_attr($t['template_id']); ?>"
                                           data-template-exam="<?php echo esc_attr($tExam); ?>"
                                           data-template-duration="<?php echo esc_attr((string)$tDur); ?>">
                                        <input type="radio"
                                               name="rehearsal_template"
                                               id="tmpl_<?php echo esc_attr($t['template_id']); ?>"
                                               value="<?php echo esc_attr($t['template_id']); ?>"
                                               data-exam-type="<?php echo esc_attr($tExam); ?>"
                                               data-duration-seconds="<?php echo esc_attr((string)$tDur); ?>"
                                               <?php checked($isSel, true); ?>
                                               class="cnm-rise-template-radio">
                                        <div class="cnm-rise-template-body">
                                            <div class="cnm-rise-template-top">
                                                <span class="cnm-rise-exam-pill"><?php echo esc_html($t['exam_type']); ?></span>
                                                <span class="cnm-rise-subject-pill"><?php echo esc_html($t['subject']); ?></span>
                                                <span class="cnm-rise-duration-pill"><?php echo (int)($t['duration_seconds'] / 60); ?>m</span>
                                            </div>
                                            <h3 class="cnm-rise-template-heading"><?php echo esc_html($t['title']); ?></h3>
                                            <div class="cnm-rise-template-syllabus">
                                                <strong>Syllabus Coverage:</strong>
                                                <ul class="cnm-rise-syllabus-list">
                                                    <?php foreach ($t['syllabus_topics'] as $topic): ?>
                                                        <li><?php echo esc_html($topic); ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </div>
                                            <div class="cnm-rise-template-marking">
                                                Marking: <strong>+<?php echo (int)$t['marking_rules']['correct']; ?></strong> correct / <strong><?php echo (int)$t['marking_rules']['incorrect']; ?></strong> incorrect / <strong>0</strong> unattempted
                                            </div>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Duration Adjustment Option -->
                        <div class="cnm-rise-form-row">
                            <div class="cnm-rise-form-group cnm-rise-col-half">
                                <label for="cnmRehearsalDurationSelect" class="cnm-rise-label">Rehearsal Duration</label>
                                <select id="cnmRehearsalDurationSelect" name="duration_seconds" class="cnm-rise-select">
                                    <option value="900" <?php selected($defaultDurationSec, 900); ?>>15 minutes (Rapid Drill)</option>
                                    <option value="1200" <?php selected($defaultDurationSec, 1200); ?>>20 minutes (Speed Sprint)</option>
                                    <option value="1800" <?php selected($defaultDurationSec, 1800); ?>>30 minutes (Standard Sectional)</option>
                                    <option value="2700" <?php selected($defaultDurationSec, 2700); ?>>45 minutes (In-Depth Sectional)</option>
                                    <option value="3600" <?php selected($defaultDurationSec, 3600); ?>>60 minutes (Comprehensive Mock)</option>
                                </select>
                            </div>
                            <div class="cnm-rise-form-group cnm-rise-col-half">
                                <label for="cnmRehearsalExamTypeSelect" class="cnm-rise-label">Target Examination</label>
                                <select id="cnmRehearsalExamTypeSelect" name="exam_type" class="cnm-rise-select">
                                    <option value="JEE" <?php selected($simExamType, 'JEE'); ?>>JEE (Main &amp; Advanced)</option>
                                    <option value="NEET" <?php selected($simExamType, 'NEET'); ?>>NEET (UG)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Pre-Exam Readiness Environment Checklist -->
                        <div class="cnm-rise-form-group">
                            <label class="cnm-rise-label">Pre-Rehearsal Environment &amp; Focus Checklist</label>
                            <div class="cnm-rise-checklist-group">
                                <label class="cnm-rise-checkbox-label">
                                    <input type="checkbox" id="chk_desk" name="setup_checklist[]" value="desk_cleared" checked class="cnm-rise-checkbox">
                                    <span>Desk cleared of reference textbooks, notes, and secondary devices</span>
                                </label>
                                <label class="cnm-rise-checkbox-label">
                                    <input type="checkbox" id="chk_phone" name="setup_checklist[]" value="phone_silenced" checked class="cnm-rise-checkbox">
                                    <span>Phone silenced and browser notifications muted</span>
                                </label>
                                <label class="cnm-rise-checkbox-label">
                                    <input type="checkbox" id="chk_scratchpad" name="setup_checklist[]" value="scratchpad_ready" checked class="cnm-rise-checkbox">
                                    <span>Rough work scratchpad and working pen ready</span>
                                </label>
                                <label class="cnm-rise-checkbox-label">
                                    <input type="checkbox" id="chk_timer" name="setup_checklist[]" value="timer_acknowledged" checked class="cnm-rise-checkbox">
                                    <span>I acknowledge exam-standard timer countdown cannot be paused</span>
                                </label>
                            </div>
                        </div>

                        <!-- Wave 3: Pre-Exam 60s Calm Breathing Prompt (Configurable via Student Settings) -->
                        <div id="cnmRisePreExamBreathPrompt" style="display: none; background: rgba(78, 205, 196, 0.08); border: 1px solid rgba(78, 205, 196, 0.28); border-radius: 12px; padding: 16px; margin-top: 16px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                                <div>
                                    <div style="font-weight: 700; color: #4ECDC4; font-size: 14px; margin-bottom: 4px;">🧘 Pre-Exam Reset: Calm 60s Breathing Cue</div>
                                    <div style="font-size: 12px; color: #94A3B8;">Lower pre-mock cortisol before the timer begins. Deep belly breaths steady adrenaline.</div>
                                </div>
                                <div style="display: flex; gap: 8px;">
                                    <button type="button" class="btn sm" id="cnmBtnRiseStartBreath" style="background: rgba(78, 205, 196, 0.16); border: 1px solid #4ECDC4; color: #4ECDC4; min-height: 44px; padding: 0 14px; font-weight: 600;">60s Calm Breath</button>
                                    <button type="button" class="btn sm" id="cnmBtnRiseSkipBreath" style="background: transparent; border: 1px solid #223249; color: #94A3B8; min-height: 44px; padding: 0 14px;">Start Rehearsal Now &rarr;</button>
                                </div>
                            </div>
                            <div id="cnmRiseBreathCountdown" style="display: none; margin-top: 12px; text-align: center; font-size: 14px; color: #F8FAFC;">
                                Breathe smoothly: Inhale (4s) &middot; Hold (4s) &middot; Exhale (4s) &middot; <strong id="cnmRiseBreathSecs" style="color: #4ECDC4;">60s</strong> remaining
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Progressive Disclosure Drawer: Telemetry, What-If Simulator & History -->
    <div class="cnm-progressive-drawer" id="cnmRiseTelemetryHistoryDrawer" data-drawer-id="cnmRiseTelemetryHistoryDrawer" style="margin-top: 24px;">
        <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmRiseTelemetryHistoryDrawer">
            <span class="cnm-progressive-drawer__toggle-label">📊 Explore What-If Rank Simulator, Score Trajectory &amp; Past Rehearsal History</span>
            <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
        </button>
        <div class="cnm-progressive-drawer__body">

            <!-- Section 2.5: Interactive "Marks Left on the Table" & What-If Rank-Jump Simulator -->
    <div class="cnm-rise-card cnm-rise-sim-card" id="cnmRiseRankSimulator"
         data-base-score="<?php echo esc_attr((string)$simBaseScore); ?>"
         data-max-score="<?php echo esc_attr((string)$simMaxScore); ?>"
         data-slip-pool="<?php echo esc_attr((string)$simSlipPoolMarks); ?>"
         data-exam-type="<?php echo esc_attr($simExamType); ?>"
         data-sample-size="<?php echo esc_attr((string)$simSampleSize); ?>"
         data-confidence="<?php echo esc_attr($simConfidenceLabel); ?>">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Projected Rehearsal Impact · What-If Simulator</div>
                <h2 class="cnm-rise-section-title">Marks Left on the Table &amp; Rank-Jump Simulator</h2>
                <span class="cnm-rise-subtle-hint">Model how cutting avoidable errors and converting skipped mediums shifts your heuristic rank band.</span>
            </div>
            <span class="cnm-rise-telemetry-pill <?php echo $simIsCalibration ? 'is-calibration' : ''; ?>">
                <?php if ($simIsCalibration): ?>
                    <?php echo esc_html('Awaiting First Mock · ' . $simExamType); ?>
                <?php else: ?>
                    <?php echo esc_html(sprintf('Estimate · based on %d %s · %s (%s)', $simSampleSize, $simSampleSize === 1 ? 'mock' : 'mocks', $simConfidenceLabel, $simExamType)); ?>
                <?php endif; ?>
            </span>
        </div>

        <?php if ($simIsCalibration): ?>
            <div class="cnm-rise-empty-state" style="padding: 20px; border: 1px dashed rgba(148,163,184,0.28); border-radius: 12px; text-align: center;">
                <div style="font-size: 14px; font-weight: 700; color: #F4F7FC; margin-bottom: 6px;">No recorded mock score yet</div>
                <p style="margin: 0 auto 14px; max-width: 520px; font-size: 13px; color: #94A3B8; line-height: 1.5;">
                    Complete your first timed CBT rehearsal or log a mock test score to unlock a real baseline, avoidable slip pool, and heuristic rank-band estimate.
                </p>
                <div class="cnm-rise-sim-ctas" style="justify-content: center;">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                        Launch First Timed CBT Mock &rarr;
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                        Log a Mock Test Score &rarr;
                    </a>
                </div>
            </div>
        <?php else: ?>
        <div class="cnm-rise-sim-kpis">
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Current Baseline</span>
                <span class="cnm-rise-sim-kpi-val"><?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?> <small style="font-size:12px;color:#4ECDC4;">(<?php echo esc_html((string)$simBasePct); ?>%)</small></span>
            </div>
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Avoidable Slip Pool</span>
                <span class="cnm-rise-sim-kpi-val" style="color: #F43F5E;">-<?php echo (int)$simSlipPoolMarks; ?> Marks <small style="font-size:12px;color:#8E9CAE;">(<?php echo (int)$simIncorrectCount; ?> err)</small></span>
            </div>
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Skipped Candidates</span>
                <span class="cnm-rise-sim-kpi-val" style="color: #F2B84B;"><?php echo (int)$simUnattemptedCount; ?> Qs <small style="font-size:12px;color:#8E9CAE;">(+4/Q upside)</small></span>
            </div>
        </div>

        <div class="cnm-rise-sim-grid">
            <div class="cnm-rise-sim-controls">
                <div class="cnm-rise-slider-block">
                    <div class="cnm-rise-slider-head">
                        <label for="cnmSimSlipSlider" class="cnm-rise-slider-title">Cut Avoidable / Silly Slips (0%–100%)</label>
                        <span class="cnm-rise-slider-readout" id="cnmSimSlipReadout">50% (+0)</span>
                    </div>
                    <input type="range" id="cnmSimSlipSlider" class="cnm-rise-range" min="0" max="100" step="5" value="50" aria-label="Cut Avoidable Slips Percentage">
                    <span class="cnm-rise-subtle-hint">Eliminating calculation slips &amp; misreads prevents negative marks and recovers +4 per question.</span>
                </div>

                <div class="cnm-rise-slider-block">
                    <div class="cnm-rise-slider-head">
                        <label for="cnmSimSkipSlider" class="cnm-rise-slider-title">Convert Skipped Medium Questions (0–10 Qs)</label>
                        <span class="cnm-rise-slider-readout" id="cnmSimSkipReadout">4 Qs (+16)</span>
                    </div>
                    <input type="range" id="cnmSimSkipSlider" class="cnm-rise-range" min="0" max="10" step="1" value="4" aria-label="Convert Skipped Medium Questions">
                    <span class="cnm-rise-subtle-hint">Speeding up easy passes unlocks extra Round-2 buffer for solvable medium problems.</span>
                </div>
            </div>

            <div class="cnm-rise-sim-output">
                <div class="cnm-rise-sim-score-hero">
                    <div>
                        <span class="cnm-rise-sim-kpi-label">Simulated Rehearsal Score</span>
                        <div style="font-size: 30px; font-weight: 900; color: #F4F7FC; line-height: 1.1; margin-top: 4px;" id="cnmSimProjectedScore">
                            <?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?>
                        </div>
                    </div>
                    <span class="cnm-rise-sim-gain-badge" id="cnmSimGainBadge">+0 Marks</span>
                </div>

                <div class="cnm-rise-dual-bar-wrap">
                    <div class="cnm-rise-dual-bar-track" aria-label="Baseline versus Unlocked Potential progress bar">
                        <div class="cnm-rise-dual-bar-potential" id="cnmSimBarPotential" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                        <div class="cnm-rise-dual-bar-base" id="cnmSimBarBase" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                    </div>
                    <div class="cnm-rise-dual-bar-legend">
                        <span><strong style="color:#4ECDC4;">&#9632;</strong> Current Baseline (<span id="cnmSimBasePctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                        <span><strong style="color:#F2B84B;">&#9632;</strong> Unlocked Potential (<span id="cnmSimPotPctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                    </div>
                </div>

                <div class="cnm-rise-rank-shift-box">
                    <div class="cnm-rise-sim-kpi-label">Heuristic Percentile &amp; Rank Band Shift</div>
                    <div style="font-size: 15px; font-weight: 800; color: #F4F7FC; margin-top: 4px;" id="cnmSimRankShiftText">
                        Calibrating shift...
                    </div>
                    <div class="cnm-rise-subtle-hint" style="font-size: 11.5px; margin-top: 4px;">
                        <?php echo esc_html(sprintf('Estimate · based on %d %s · %s — uncalibrated heuristic bracket model, not an official NTA rank guarantee.', $simSampleSize, $simSampleSize === 1 ? 'mock' : 'mocks', $simConfidenceLabel)); ?>
                    </div>
                </div>

                <div class="cnm-rise-sim-ctas">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                        Fix Top Leak in Mock Autopsy &rarr;
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                        Launch Timed Speed Drill &rarr;
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Section 2.8: RISE Rehearsal Score Trajectory Sparkline -->
    <div class="cnm-rise-card cnm-rise-traj-card" id="cnmRiseTrajectoryCard">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Score Trend</div>
                <h2 class="cnm-rise-section-title">Rehearsal Score Trajectory &amp; Personal Best</h2>
                <span class="cnm-rise-subtle-hint">Chronological score rate (%) across completed RISE rehearsals &amp; logged mock tests</span>
            </div>
            <div class="cnm-rise-traj-head-badges">
                <?php if ($trajBestPt !== null): ?>
                    <span class="cnm-rise-traj-pill is-best" id="cnmRisePersonalBestBadge">
                        Personal Best: <?php echo esc_html(sprintf('%.1f%%', $trajBestPt['pct'])); ?>
                        (<?php echo esc_html(sprintf('%.0f/%.0f', $trajBestPt['obtained'], $trajBestPt['max'])); ?>)
                    </span>
                <?php endif; ?>
                <?php if ($trajDelta !== null): ?>
                    <?php
                    $deltaCls = $trajDelta > 0 ? 'is-up' : ($trajDelta < 0 ? 'is-down' : '');
                    $deltaTxt = ($trajDelta >= 0 ? '+' : '') . sprintf('%.1f%% vs prior', $trajDelta);
                    ?>
                    <span class="cnm-rise-traj-pill <?php echo esc_attr($deltaCls); ?>" id="cnmRiseTrendDeltaBadge">
                        <?php echo esc_html($deltaTxt); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($trajCount < 2): ?>
            <div class="cnm-rise-traj-empty" id="cnmRiseTrajectoryEmpty">
                <p class="cnm-rise-traj-empty-msg">
                    Complete 2+ rehearsals to unlock your live trajectory curve
                </p>
                <span class="cnm-rise-subtle-hint">
                    <?php echo $trajCount === 1
                        ? esc_html(sprintf('1 baseline logged (%s: %.1f%%). Complete 1 more timed rehearsal or mock log to plot your trend.', $trajPoints[0]['label'], $trajPoints[0]['pct']))
                        : 'Your personal-best badge and trend slope will activate automatically once two verified attempts are recorded.'; ?>
                </span>
            </div>
        <?php else:
            $svgW = 640;
            $svgH = 156;
            $padX = 28;
            $padTop = 18;
            $padBot = 24;
            $usableW = $svgW - (2 * $padX);
            $usableH = $svgH - $padTop - $padBot;
            $coords = [];
            foreach ($trajPoints as $idx => $pt) {
                $x = round($padX + ($idx / max(1, $trajCount - 1)) * $usableW, 1);
                $y = round($padTop + (1.0 - ($pt['pct'] / 100.0)) * $usableH, 1);
                $coords[] = ['x' => $x, 'y' => $y, 'pt' => $pt];
            }
            $linePts = implode(' ', array_map(static function ($c) {
                return $c['x'] . ',' . $c['y'];
            }, $coords));
            $baseY = $svgH - $padBot;
            $areaPts = $coords[0]['x'] . ',' . $baseY . ' ' . $linePts . ' ' . $coords[$trajCount - 1]['x'] . ',' . $baseY;
            ?>
            <div class="cnm-rise-spark-wrap">
                <svg viewBox="0 0 640 156" class="cnm-rise-spark-svg" role="img" aria-label="Rehearsal score percentage trajectory chart">
                    <defs>
                        <linearGradient id="cnmRiseSparkGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#F2B84B" stop-opacity="0.34"></stop>
                            <stop offset="100%" stop-color="#F2B84B" stop-opacity="0.02"></stop>
                        </linearGradient>
                    </defs>
                    <line x1="28" y1="18" x2="612" y2="18" stroke="rgba(148,163,184,0.14)" stroke-dasharray="4 4"></line>
                    <line x1="28" y1="75" x2="612" y2="75" stroke="rgba(148,163,184,0.14)" stroke-dasharray="4 4"></line>
                    <line x1="28" y1="132" x2="612" y2="132" stroke="rgba(148,163,184,0.22)"></line>
                    <polygon points="<?php echo esc_attr($areaPts); ?>" fill="url(#cnmRiseSparkGrad)"></polygon>
                    <polyline points="<?php echo esc_attr($linePts); ?>" fill="none" stroke="#F2B84B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></polyline>
                    <?php foreach ($coords as $idx => $c):
                        $pt = $c['pt'];
                        $isBest = ($trajBestPt !== null && $pt['pct'] === $trajBestPt['pct']);
                        $tip = sprintf('%s (%s): %.1f%% (%.1f/%.1f)', $pt['label'], $pt['date'], $pt['pct'], $pt['obtained'], $pt['max']);
                        ?>
                        <circle cx="<?php echo esc_attr((string)$c['x']); ?>"
                                cy="<?php echo esc_attr((string)$c['y']); ?>"
                                r="<?php echo $isBest ? '5.5' : '4'; ?>"
                                fill="<?php echo $isBest ? '#4ECDC4' : '#F2B84B'; ?>"
                                stroke="#080F1D"
                                stroke-width="2">
                            <title><?php echo esc_html($tip); ?></title>
                        </circle>
                    <?php endforeach; ?>
                </svg>
                <div class="cnm-rise-spark-axis">
                    <span>Earliest: <?php echo esc_html($trajPoints[0]['date'] . ' · ' . sprintf('%.1f%%', $trajPoints[0]['pct'])); ?></span>
                    <span><?php echo (int)$trajCount; ?> recorded checkpoints</span>
                    <span>Latest: <?php echo esc_html($trajPoints[$trajCount - 1]['date'] . ' · ' . sprintf('%.1f%%', $trajPoints[$trajCount - 1]['pct'])); ?></span>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Section 3: Performance Evidence Summary & Past Rehearsal History -->
    <div class="cnm-rise-card cnm-rise-history-card">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Rehearsal History &amp; Evidence</h2>
            <span class="cnm-rise-subtle-hint">Recorded performance evidence from server-timed attempts</span>
        </div>

        <!-- Evidence Summary Metrics Strip -->
        <div class="cnm-rise-metrics-grid">
            <div class="cnm-rise-metric-box">
                <span class="cnm-rise-metric-num"><?php echo (int)($summary['total_completed_rehearsals'] ?? 0); ?></span>
                <span class="cnm-rise-metric-title">Completed Rehearsals</span>
                <span class="cnm-rise-metric-desc">Validated submitted exams</span>
            </div>
            <div class="cnm-rise-metric-box">
                <span class="cnm-rise-metric-num"><?php echo esc_html($summary['total_time_formatted'] ?? '0m'); ?></span>
                <span class="cnm-rise-metric-title">Total Timed Practice</span>
                <span class="cnm-rise-metric-desc">Actual elapsed exam time</span>
            </div>
            <div class="cnm-rise-metric-box">
                <span class="cnm-rise-metric-num"><?php echo esc_html((string)($summary['overall_score_percentage'] ?? 0)); ?>%</span>
                <span class="cnm-rise-metric-title">Overall Score Rate</span>
                <span class="cnm-rise-metric-desc">
                    <?php echo sprintf('%.1f / %.1f pts', (float)($summary['total_score_obtained'] ?? 0), (float)($summary['total_max_score'] ?? 0)); ?>
                </span>
            </div>
        </div>

        <!-- History Table / Feed -->
        <?php if (!empty($history)): ?>
            <div class="cnm-rise-table-container">
                <table class="cnm-rise-history-table">
                    <thead>
                        <tr>
                            <th>Date / Rehearsal</th>
                            <th>Exam / Type</th>
                            <th>Score Obtained</th>
                            <th>Accuracy</th>
                            <th>Time Elapsed</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td>
                                    <div class="cnm-rise-row-title"><?php echo esc_html($h['title']); ?></div>
                                    <div class="cnm-rise-row-date"><?php echo esc_html($h['started_at'] ?? '—'); ?></div>
                                </td>
                                <td>
                                    <span class="cnm-rise-exam-pill"><?php echo esc_html($h['exam_type']); ?></span>
                                    <span class="cnm-rise-type-pill"><?php echo esc_html($h['rehearsal_type']); ?></span>
                                </td>
                                <td>
                                    <?php if ($h['status'] === 'submitted' || $h['status'] === 'expired'): ?>
                                        <strong><?php echo sprintf('%.2f / %.2f', (float)$h['score_obtained'], (float)$h['max_score']); ?></strong>
                                    <?php else: ?>
                                        <span class="cnm-rise-dim">In Progress</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $sc = $h['score_summary'];
                                    if ($sc && isset($sc['accuracy_pct'])) {
                                        echo sprintf('%.1f%% (%d of %d)', (float)$sc['accuracy_pct'], (int)$sc['correct_count'], (int)$sc['attempted_count']);
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $el = (int)$h['elapsed_seconds'];
                                    echo sprintf('%dm %02ds', (int)floor($el / 60), $el % 60);
                                    ?>
                                </td>
                                <td>
                                    <span class="cnm-rise-status-badge cnm-rise-status-<?php echo esc_attr($h['status']); ?>">
                                        <?php echo esc_html(ucfirst(str_replace('_', ' ', $h['status']))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($h['status'] === 'submitted' || $h['status'] === 'expired'): ?>
                                        <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($h['attempt_uid']) . '/results')); ?>" class="cnm-rise-btn cnm-rise-btn-sm">
                                            View Results &amp; Debrief
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($h['attempt_uid']))); ?>" class="cnm-rise-btn cnm-rise-btn-sm cnm-rise-btn-primary">
                                            Resume Cockpit
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="cnm-rise-empty-state">
                <div class="cnm-rise-empty-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                </div>
                <h3>No Rehearsals Recorded Yet</h3>
                <p>Complete your first timed rehearsal above to establish baseline exam performance metrics and pacing evidence.</p>
            </div>
        <?php endif; ?>
    </div>

        </div><!-- /.cnm-progressive-drawer__body -->
    </div><!-- /#cnmRiseTelemetryHistoryDrawer -->

</div>

<!-- Client Controller Script -->
<script>
(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-home-root');
    if (!root) return;

    const studentId = parseInt(root.dataset.studentId || '0', 10);
    const startBtn = document.getElementById('cnmStartRehearsalBtn');
    const feedback = document.getElementById('cnmStartFeedback');
    const form = document.getElementById('cnmRehearsalSetupForm');
    const durSelect = document.getElementById('cnmRehearsalDurationSelect');
    const examSelect = document.getElementById('cnmRehearsalExamTypeSelect');

    function updateSelectedSummary() {
        const selCard = document.querySelector('.cnm-rise-template-option.selected');
        const titleEl = document.getElementById('cnmSelectedBlueprintTitle');
        const metaEl  = document.getElementById('cnmSelectedBlueprintMeta');
        if (selCard && titleEl) {
            const h = selCard.querySelector('.cnm-rise-template-heading');
            if (h) titleEl.textContent = h.textContent.trim();
        }
        if (metaEl && examSelect && durSelect) {
            const durMin = Math.round(parseInt(durSelect.value, 10) / 60);
            metaEl.textContent = examSelect.value + ' · ' + durMin + ' mins · +4 / -1 Marking';
        }
    }

    if (durSelect) durSelect.addEventListener('change', updateSelectedSummary);
    if (examSelect) examSelect.addEventListener('change', updateSelectedSummary);

    // Handle template card selection highlight + auto-sync duration & exam type
    const templateCards = document.querySelectorAll('.cnm-rise-template-option');
    function syncFromCard(card) {
        if (!card) return;
        const tExam = card.getAttribute('data-template-exam');
        const tDur  = card.getAttribute('data-template-duration');
        if (examSelect && tExam && (tExam === 'JEE' || tExam === 'NEET')) {
            examSelect.value = tExam;
        }
        if (durSelect && tDur) {
            const matchingOpt = durSelect.querySelector('option[value="' + tDur + '"]');
            if (matchingOpt) {
                durSelect.value = tDur;
            }
        }
        updateSelectedSummary();
    }

    templateCards.forEach(card => {
        card.addEventListener('click', function() {
            templateCards.forEach(c => c.classList.remove('selected'));
            this.classList.add('selected');
            syncFromCard(this);
        });
    });

    // Blueprint stream filter pills (All / NEET UG / JEE Main & Adv)
    const filterPills = document.querySelectorAll('[data-tmpl-filter]');
    filterPills.forEach(pill => {
        pill.addEventListener('click', function() {
            const filter = (this.getAttribute('data-tmpl-filter') || 'ALL').toUpperCase();
            filterPills.forEach(p => p.classList.toggle('is-selected', p === this));
            let firstVisible = null;
            templateCards.forEach(card => {
                const cExam = (card.getAttribute('data-template-exam') || '').toUpperCase();
                const show = (filter === 'ALL' || cExam === filter);
                card.style.display = show ? '' : 'none';
                if (show && !firstVisible) firstVisible = card;
            });
            const curSel = document.querySelector('.cnm-rise-template-option.selected');
            if (firstVisible && (!curSel || curSel.style.display === 'none')) {
                templateCards.forEach(c => c.classList.remove('selected'));
                firstVisible.classList.add('selected');
                const r = firstVisible.querySelector('input[type="radio"]');
                if (r) r.checked = true;
                syncFromCard(firstVisible);
            }
        });
    });

    if (startBtn && form) {
        startBtn.addEventListener('click', async function() {
            startBtn.disabled = true;
            feedback.textContent = 'Initializing server exam clock...';
            feedback.style.color = '#F2B84B';

            const selectedTemplateInput = form.querySelector('input[name="rehearsal_template"]:checked');
            const templateId = selectedTemplateInput ? selectedTemplateInput.value : '';
            const duration = parseInt(document.getElementById('cnmRehearsalDurationSelect').value, 10);
            const examType = document.getElementById('cnmRehearsalExamTypeSelect').value;

            const checklist = [];
            form.querySelectorAll('input[name="setup_checklist[]"]:checked').forEach(cb => {
                checklist.push(cb.value);
            });

            const actionId = 'act_start_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            const payload = {
                template_id: templateId,
                duration_seconds: duration,
                exam_type: examType,
                setup_checklist: checklist,
                action_id: actionId
            };

            try {
                const restUrl = (window.wpApiSettings && window.wpApiSettings.root) ?
                    window.wpApiSettings.root + 'cnm-dashboard/v1/rise/rehearsal/start' :
                    '/wp-json/cnm-dashboard/v1/rise/rehearsal/start';

                const headers = {
                    'Content-Type': 'application/json',
                    'X-Action-ID': actionId
                };
                if (window.wpApiSettings && window.wpApiSettings.nonce) {
                    headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
                }

                const res = await fetch(restUrl, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify(payload)
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Failed to start rehearsal.');
                }

                const rehearsal = data.data && data.data.rehearsal ? data.data.rehearsal : data.data;
                const uid = rehearsal.attempt_uid;
                const targetUrl = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid);

                const hasBreathing = !window.CNM_STUDENT_PREFS || !window.CNM_STUDENT_PREFS.prefs || !window.CNM_STUDENT_PREFS.prefs.tools || window.CNM_STUDENT_PREFS.prefs.tools.rise_pre_exam_breathing !== false;
                const breathPrompt = document.getElementById('cnmRisePreExamBreathPrompt');

                if (hasBreathing && breathPrompt) {
                    feedback.textContent = 'Rehearsal generated! Take a calm 60s breath or proceed immediately.';
                    feedback.style.color = '#4ECDC4';
                    breathPrompt.style.display = 'block';
                    breathPrompt.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

                    const skipBtn = document.getElementById('cnmBtnRiseSkipBreath');
                    const breathBtn = document.getElementById('cnmBtnRiseStartBreath');
                    const countdownEl = document.getElementById('cnmRiseBreathCountdown');
                    const secsEl = document.getElementById('cnmRiseBreathSecs');

                    if (skipBtn) {
                        skipBtn.onclick = function() {
                            window.location.href = targetUrl;
                        };
                    }
                    if (breathBtn) {
                        breathBtn.onclick = function() {
                            breathBtn.disabled = true;
                            if (countdownEl) countdownEl.style.display = 'block';
                            let bSec = 60;
                            const bTimer = setInterval(() => {
                                bSec--;
                                if (secsEl) secsEl.textContent = bSec + 's';
                                if (bSec <= 0) {
                                    clearInterval(bTimer);
                                    window.location.href = targetUrl;
                                }
                            }, 1000);
                        };
                    }
                } else {
                    feedback.textContent = 'Rehearsal started! Navigating to examination cockpit...';
                    feedback.style.color = '#10B981';
                    setTimeout(() => {
                        window.location.href = targetUrl;
                    }, 300);
                }
            } catch (err) {
                feedback.textContent = err.message || 'Error starting rehearsal.';
                feedback.style.color = '#F43F5E';
                startBtn.disabled = false;
            }
        });
    }

    // Live countdown timer for active rehearsal banner
    const activeTimer = document.getElementById('cnmHomeActiveTimer');
    if (activeTimer) {
        let remaining = parseInt(activeTimer.dataset.remaining || '0', 10);
        setInterval(() => {
            if (remaining > 0) {
                remaining--;
                const m = Math.floor(remaining / 60);
                const s = remaining % 60;
                activeTimer.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            } else {
                activeTimer.textContent = '00:00';
            }
        }, 1000);
    }

    // What-If Rank-Jump Simulator controller
    const simRoot = document.getElementById('cnmRiseRankSimulator');
    const slipSlider = document.getElementById('cnmSimSlipSlider');
    const skipSlider = document.getElementById('cnmSimSkipSlider');
    if (simRoot && slipSlider && skipSlider) {
        const baseScore  = parseFloat(simRoot.dataset.baseScore || '0');
        const maxScore   = Math.max(1, parseFloat(simRoot.dataset.maxScore || '300'));
        const slipPool   = parseFloat(simRoot.dataset.slipPool || '0');
        const examType   = (simRoot.dataset.examType || 'JEE').toUpperCase();
        const sampleSize = parseInt(simRoot.dataset.sampleSize || '0', 10) || 0;
        const confLabel  = simRoot.dataset.confidence || 'Low Confidence';

        const slipReadout = document.getElementById('cnmSimSlipReadout');
        const skipReadout = document.getElementById('cnmSimSkipReadout');
        const projScoreEl = document.getElementById('cnmSimProjectedScore');
        const gainBadgeEl = document.getElementById('cnmSimGainBadge');
        const barBaseEl   = document.getElementById('cnmSimBarBase');
        const barPotEl    = document.getElementById('cnmSimBarPotential');
        const basePctTxt  = document.getElementById('cnmSimBasePctText');
        const potPctTxt   = document.getElementById('cnmSimPotPctText');
        const rankShiftEl = document.getElementById('cnmSimRankShiftText');

        function estimateBracket(pct, ex) {
            const p = Math.max(0, Math.min(100, pct));
            let percentile = 50.0;
            if (p >= 85) percentile = 99.85;
            else if (p >= 70) percentile = 99.1 + ((p - 70) / 15) * 0.75;
            else if (p >= 50) percentile = 96.2 + ((p - 50) / 20) * 2.9;
            else if (p >= 33) percentile = 90.0 + ((p - 33) / 17) * 6.2;
            else percentile = Math.max(25, (p / 33) * 90.0);

            const poolSize = ex === 'NEET' ? 2200000 : 1200000;
            const estRank = Math.max(10, Math.round(((100 - percentile) / 100) * poolSize));
            let bandTxt;
            if (estRank < 1000) bandTxt = 'AIR < 1K Band';
            else if (estRank < 5000) bandTxt = 'AIR 1K–5K Band';
            else if (estRank < 15000) bandTxt = 'AIR 5K–15K Band';
            else if (estRank < 40000) bandTxt = 'AIR 15K–40K Band';
            else {
                const lowK = Math.max(40, Math.floor((estRank * 0.75) / 5000) * 5);
                const highK = Math.max(lowK + 10, Math.ceil((estRank * 1.25) / 5000) * 5);
                bandTxt = 'AIR ' + lowK + 'K–' + highK + 'K Band';
            }
            return { percentile: percentile.toFixed(1), band: bandTxt };
        }

        function recalcSim() {
            const slipPct = parseInt(slipSlider.value, 10) || 0;
            const skipQs  = parseInt(skipSlider.value, 10) || 0;
            const slipGain = Math.round((slipPool * slipPct) / 100);
            const skipGain = skipQs * 4;
            const rawGain = slipGain + skipGain;
            const simScore = Math.min(maxScore, baseScore + rawGain);
            const actualGain = Math.max(0, Math.round(simScore - baseScore));

            if (slipReadout) slipReadout.textContent = slipPct + '% (+' + slipGain + ')';
            if (skipReadout) skipReadout.textContent = skipQs + ' Qs (+' + skipGain + ')';
            if (projScoreEl) projScoreEl.textContent = Math.round(simScore) + ' / ' + Math.round(maxScore);
            if (gainBadgeEl) gainBadgeEl.textContent = '+' + actualGain + ' Marks';

            const basePct = Math.min(100, (baseScore / maxScore) * 100);
            const potPct  = Math.min(100, (simScore / maxScore) * 100);
            if (barBaseEl) barBaseEl.style.width = basePct.toFixed(1) + '%';
            if (barPotEl)  barPotEl.style.width = potPct.toFixed(1) + '%';
            if (basePctTxt) basePctTxt.textContent = basePct.toFixed(1) + '%';
            if (potPctTxt)  potPctTxt.textContent = potPct.toFixed(1) + '%';

            if (rankShiftEl) {
                const curB = estimateBracket(basePct, examType);
                const newB = estimateBracket(potPct, examType);
                const mockWord = sampleSize === 1 ? 'mock' : 'mocks';
                rankShiftEl.textContent = curB.percentile + '%ile (' + curB.band + ') → ' + newB.percentile + '%ile (' + newB.band + ') · Estimate (' + confLabel + ', based on ' + sampleSize + ' ' + mockWord + ')';
            }
        }

        slipSlider.addEventListener('input', recalcSim);
        skipSlider.addEventListener('input', recalcSim);
        recalcSim();
    }

    // Progressive Disclosure Drawers Toggle Handler
    document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(btn => {
        btn.addEventListener('click', function() {
            const drawer = this.closest('.cnm-progressive-drawer');
            if (!drawer) return;
            const isOpen = drawer.classList.toggle('is-open');
            this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const icon = this.querySelector('.cnm-progressive-drawer__toggle-icon');
            if (icon) {
                icon.textContent = isOpen ? '▴' : '▾';
            }
        });
    });
})();
</script>
