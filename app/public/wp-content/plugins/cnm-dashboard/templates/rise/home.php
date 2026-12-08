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
    <div class="cnm-rise-hero cnm-u-mt-5">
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
            <div class="cnm-rise-notice-strip cnm-rise-notice-parent cnm-u-mt-3 cnm-bg-inset cnm-bc-strong" role="note">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
                <span><strong>Parent / Observer Mode:</strong> You are viewing historical scores and debrief summaries in read-only mode. Live exam taking is reserved strictly for the student.</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Prominent NTA 3-Hr CBT Mock Series Launcher Card -->
    <section class="cnm-rise-card cnm-mt-4 cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-u-gap-4 cnm-border-info cnm-bg-hero-gradient" id="cnmNtaCbtLauncherCard" aria-label="NTA 3-Hr CBT Mock Series"
            >
        <div class="cnm-flex-1 cnm-min-w-md">
            <span class="cnm-rise-badge cnm-bg-info-soft cnm-u-text-info cnm-bc-info">NEW · OFFICIAL NTA PATTERN SIMULATOR</span>
            <h2 class="cnm-rise-section-title cnm-mt-2 cnm-mb-2 cnm-fs-2xl">NTA 3-Hr CBT Mock Series (JEE Main · JEE Advanced · NEET UG)</h2>
            <p class="cnm-rise-lead cnm-u-m-0 cnm-fs-body">
                Full-pattern subject tabs, 5-state NTA palette, Section B on-screen numeric keypad, JEE Advanced +4/+3/+2/+1/-2 partial marking, and exam-calibrated percentile curves.
            </p>
        </div>
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt')); ?>"
               class="cnm-rise-btn cnm-rise-btn-primary cnm-u-minh-44 cnm-px-6 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-no-underline cnm-fw-extrabold"
               id="cnmLaunchNtaCbtBtn"
              >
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
    <section class="cnm-gchart-grid cnm-gchart-grid--3 cnm-gamified-only cnm-u-mt-5 cnm-u-mb-5" id="cnmBossArenaCharts" aria-label="Boss Arena Telemetry Deck">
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

            <p class="cnm-next-step-guidance cnm-fs-md cnm-u-color-muted cnm-u-mt-2">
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
                    <span class="cnm-rise-badge cnm-mb-2">🎯 YOUR #1 EXAM REHEARSAL STEP RIGHT NOW</span>
                    <h2 class="cnm-rise-section-title">Configure New Timed Rehearsal</h2>
                </div>
                <span class="cnm-rise-subtle-hint">Choose a sectional syllabus or rapid sprint to begin</span>
            </div>

            <p class="cnm-next-step-guidance cnm-fs-md cnm-u-color-muted cnm-u-mt-2">
                Timed practice builds authentic pacing and helps you practice skipping traps without pressure.
            </p>

            <form id="cnmRehearsalSetupForm" class="cnm-rise-setup-form" onsubmit="return false;">
                <!-- Selected Blueprint Summary Pill -->
                <div class="cnm-rise-selected-blueprint-summary" id="cnmRiseSelectedBlueprintSummary">
                    <div>
                        <span class="cnm-fs-xs cnm-u-font-bold cnm-text-teal cnm-uppercase">Active Rehearsal Target</span>
                        <div class="cnm-rise-selected-blueprint-title" id="cnmSelectedBlueprintTitle"><?php echo esc_html($templates[$defaultTemplateIdx]['title'] ?? 'Sectional Rehearsal'); ?></div>
                    </div>
                    <div class="cnm-rise-selected-blueprint-meta" id="cnmSelectedBlueprintMeta">
                        <span><?php echo esc_html($simExamType); ?></span> ·
                        <span><?php echo (int)($defaultDurationSec / 60); ?> mins</span> ·
                        <span>+4 / -1 Marking</span>
                    </div>
                </div>

                <!-- Action Button (Promoted for instant one-click launch) -->
                <div class="cnm-rise-form-actions cnm-u-mb-5">
                    <button type="button" id="cnmStartRehearsalBtn" class="cnm-rise-btn cnm-rise-btn-primary cnm-fs-body cnm-pad-btn-lg cnm-u-minh-44 cnm-min-w-touch">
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
                                <label class="cnm-rise-label cnm-u-m-0">Select Rehearsal Blueprint</label>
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
                        <div id="cnmRisePreExamBreathPrompt" class="cnm-u-hidden cnm-bg-inset cnm-border cnm-radius-md cnm-p-4 cnm-u-mt-4">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-u-flex-wrap">
                                <div>
                                    <div class="cnm-u-font-bold cnm-text-teal cnm-fs-base cnm-u-mb-1">🧘 Pre-Exam Reset: Calm 60s Breathing Cue</div>
                                    <div class="cnm-fs-sm cnm-u-color-muted">Lower pre-mock cortisol before the timer begins. Deep belly breaths steady adrenaline.</div>
                                </div>
                                <div class="cnm-u-flex cnm-u-gap-2">
                                    <button type="button" class="btn sm cnm-bg-inset cnm-border-success cnm-text-teal cnm-u-minh-44 cnm-px-3 cnm-u-font-semi" id="cnmBtnRiseStartBreath">60s Calm Breath</button>
                                    <button type="button" class="btn sm cnm-bg-transparent cnm-border cnm-u-color-muted cnm-u-minh-44 cnm-px-3" id="cnmBtnRiseSkipBreath">Start Rehearsal Now &rarr;</button>
                                </div>
                            </div>
                            <div id="cnmRiseBreathCountdown" class="cnm-u-hidden cnm-u-mt-3 cnm-u-text-center cnm-fs-base cnm-text-bright">
                                Breathe smoothly: Inhale (4s) &middot; Hold (4s) &middot; Exhale (4s) &middot; <strong id="cnmRiseBreathSecs" class="cnm-text-teal">60s</strong> remaining
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <?php require __DIR__ . '/partials/home-telemetry-history.php'; ?>

</div>

<!-- Client Controller Script -->
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rise-widgets.js', 'cnm-rise-widgets');
}
?>
