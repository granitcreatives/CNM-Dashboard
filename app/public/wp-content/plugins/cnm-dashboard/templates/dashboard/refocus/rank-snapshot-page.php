<?php
/**
 * Template: REFOCUS Rank Snapshot ("Topic readiness assessment")
 *
 * Route: /dashboard/refocus/rank-snapshot (alias: /dashboard#refocus-rank-snapshot)
 * Scope: Standalone scoped REFOCUS Rank Snapshot page (Navy-and-Gold REFOCUS Theme).
 *
 * Variables injected by RefocusRankSnapshotController:
 * @var array<string, mixed> $snapshot
 * @var string               $rest_base_url
 * @var string               $rest_plan_url
 * @var string               $rest_nonce
 */

if (!defined('ABSPATH')) {
    exit;
}

$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 3) . '/cnm-dashboard.php');
$themeCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-theme.css';
$themeCssVer = is_file($themeCssDiskPath) ? (string) filemtime($themeCssDiskPath) : '1.1.0';
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$rsJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-rank-snapshot.js';
$rsJsVer = is_file($rsJsDiskPath) ? (string) filemtime($rsJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$rsJsUrl = add_query_arg('ver', $rsJsVer, plugins_url('assets/js/refocus-rank-snapshot.js', $pluginMainFile));

$status = (string) ($snapshot['status'] ?? 'ok');
$canEdit = !empty($snapshot['can_edit']);
$student = is_array($snapshot['student'] ?? null) ? $snapshot['student'] : [];
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($snapshot['navigation'] ?? null) ? $snapshot['navigation'] : [];
$backWorkspace = is_array($navigation['back_to_workspace'] ?? null)
    ? $navigation['back_to_workspace']
    : ['label' => 'My workspace', 'url' => site_url('/dashboard#today')];
$overviewNav = is_array($navigation['overview'] ?? null)
    ? $navigation['overview']
    : ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => true];
$navGroups = is_array($navigation['groups'] ?? null) ? $navigation['groups'] : [];
$footerWorkspace = is_array($navigation['footer_workspace'] ?? null)
    ? $navigation['footer_workspace']
    : ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')];

$mentorHeader = is_array($snapshot['mentor_header'] ?? null) ? $snapshot['mentor_header'] : null;
$header = is_array($snapshot['header'] ?? null) ? $snapshot['header'] : [];
$breadcrumbRoot = (string) ($header['breadcrumb_root'] ?? 'REFOCUS');
$breadcrumbRootUrl = (string) ($header['breadcrumb_root_url'] ?? site_url('/dashboard/refocus'));
$breadcrumbLeaf = (string) ($header['breadcrumb_leaf'] ?? 'Rank Snapshot');
$pageTitle = (string) ($header['title'] ?? 'Rank Snapshot');
$pageSubtitle = (string) ($header['subtitle'] ?? 'Topic readiness assessment');
$helperCopy = (string) ($header['helper_copy'] ?? 'Rate one chapter at a time. Your ratings help shape your plan.');

$ratingGuide = is_array($snapshot['rating_guide'] ?? null) ? $snapshot['rating_guide'] : [];
$guideExpandedDefault = !empty($ratingGuide['expanded_by_default']);
$guideOptions = is_array($ratingGuide['options'] ?? null) ? $ratingGuide['options'] : [
    ['code' => 'N/A', 'tone' => 'na', 'definition' => 'Not yet taught, read or started.'],
    ['code' => 'C',   'tone' => 'c',  'definition' => 'Cannot understand the concepts.'],
    ['code' => 'B',   'tone' => 'b',  'definition' => 'Understands concepts but cannot solve advanced questions.'],
    ['code' => 'A',   'tone' => 'a',  'definition' => 'Understands concepts and can solve the toughest problems.'],
];
$unratedNote = (string) ($ratingGuide['unrated_note'] ?? 'Unrated is different from N/A.');
$selfReportNote = (string) ($ratingGuide['self_report_note'] ?? 'These are student self-assessments, not verified mastery.');

$links = is_array($snapshot['links'] ?? null) ? $snapshot['links'] : [];
$refocusHomeUrl = (string) ($links['refocus_home'] ?? site_url('/dashboard/refocus'));
$weeklyPlannerUrl = (string) ($links['weekly_planner'] ?? site_url('/dashboard/refocus/weekly-planner'));
$blueprintUrl = (string) ($links['blueprint'] ?? site_url('/dashboard/refocus/blueprint'));

$coverageTotals = is_array($snapshot['coverage_totals'] ?? null) ? $snapshot['coverage_totals'] : [];
$initialSaveText = ((int) ($coverageTotals['total_explicit_ratings'] ?? 0) > 0)
    ? 'Saved to your workspace.'
    : 'Ready to save ratings';

/**
 * Render inline SVG icon for program navigation items.
 */
$renderNavIcon = static function (string $key): string {
    return match ($key) {
        'overview' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>',
        'rank_snapshot' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V10"/><path d="M12 20V4"/><path d="M18 20v-6"/></svg>',
        'blueprint' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 12h8"/><path d="M8 17h5"/></svg>',
        'weekly_planner' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'daily_missions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>',
        'focus_blocks' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5"/><path d="M9 2h6"/></svg>',
        'mock_autopsy' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 15h6"/></svg>',
        'weekly_review' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        'strategy_lessons' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'strategy_sessions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'progress_wins' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
        default => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · Rank Snapshot — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
    <?php cnm_enqueue_print_style('css/refocus-pages.css', 'cnm-refocus-pages'); ?>
</head>
<body class="cnm-refocus-theme cnm-rf-standalone">
<a class="cnm-rh-skip-link" href="#cnmRsMainContent">Skip to Rank Snapshot assessment</a>

<div class="cnm-rh-shell"
     id="cnmRsShell"
     data-snapshot-status="<?php echo esc_attr($status); ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-plan-url="<?php echo esc_url($rest_plan_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'rank_snapshot';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">

        <!-- Mobile Top Bar -->
        <header class="cnm-rh-mobile-topbar">
            <button type="button"
                    class="cnm-rh-menu-btn"
                    id="cnmRhMenuBtn"
                    aria-expanded="false"
                    aria-controls="cnmRhNavDrawer"
                    aria-label="Open REFOCUS program menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                    <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                </svg>
                <span>Menu</span>
            </button>

            <a class="cnm-rh-mobile-brand" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>">
                <span class="cnm-rh-mobile-brand-mark">CNM</span>
                <span class="cnm-rh-mobile-brand-sub">REFOCUS</span>
            </a>

            <a class="cnm-rh-mobile-avatar-link"
               href="<?php echo esc_url((string) $backWorkspace['url']); ?>"
               aria-label="<?php echo esc_attr($studentName . ' — Return to student workspace'); ?>">
                <?php echo esc_html($studentInitials); ?>
            </a>
        </header>

        <main class="cnm-rs-main" id="cnmRsMainContent">
<?php if (empty($isParentView) && (!empty($is_trial_expired_readonly) || !empty($snapshot['is_trial_expired_readonly']) || !empty($missions_envelope['is_trial_expired_readonly']) || !empty($missions['is_trial_expired_readonly']) || !empty($focus_envelope['is_trial_expired_readonly']) || !empty($focus['is_trial_expired_readonly']) || !empty($pw_envelope['is_trial_expired_readonly']) || !empty($progress['is_trial_expired_readonly']) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } ?>

            <!-- Top Breadcrumb + Global Save Status Pill -->
            <div class="cnm-rs-top-row">
                <nav class="cnm-rs-breadcrumb" aria-label="Breadcrumb">
                    <a href="<?php echo esc_url($breadcrumbRootUrl); ?>">
                        <?php echo esc_html($breadcrumbRoot); ?>
                    </a>
                    <span aria-hidden="true">/</span>
                    <strong><?php echo esc_html($breadcrumbLeaf); ?></strong>
                </nav>

                <?php if ($status === 'ok'): ?>
                    <div class="cnm-rs-top-right">
                        <div class="cnm-rs-save-pill" id="cnmRsGlobalSavePill" role="status" aria-live="polite">
                            <span class="cnm-rs-save-pill__dot" aria-hidden="true"></span>
                            <span id="cnmRsGlobalSaveText"><?php echo esc_html($initialSaveText); ?></span>
                            <button type="button" class="cnm-rs-pill-retry-btn" id="cnmRsGlobalRetryBtn" hidden>Retry</button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Page Title, Subtitle & Helper -->
            <header class="cnm-rs-hero">
                <h1 id="cnmRsPageTitle" data-cnm-lex="refocus.nav.rank_snapshot"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('refocus.nav.rank_snapshot', (int) ($student['id'] ?? 0), 'Score & Rank Check') : $pageTitle); ?></h1>
                <p class="cnm-rs-subtitle" id="cnmRsPageSubtitle"><?php echo esc_html($pageSubtitle); ?></p>
                <p class="cnm-rs-helper"><?php echo esc_html($helperCopy); ?></p>
                <?php
                $rsStudentId = (int) ($student['id'] ?? get_current_user_id());
                if (!$isParentView && $rsStudentId > 0 && class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)):
                    $rsXpEngine = new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine();
                    $rsMom = $rsXpEngine->computeBalancedMomentum($rsStudentId);
                    $rsExamMeta = (string) ($student['target_exam'] ?? (function_exists('get_user_meta') ? get_user_meta($rsStudentId, 'cnm_target_exam', true) : ''));
                    $rsIsNeet = stripos($rsExamMeta, 'neet') !== false;
                    $rsVisualTel = [];
                    if (method_exists($rsXpEngine, 'getVisualTelemetry')) {
                        try {
                            $telRes = $rsXpEngine->getVisualTelemetry($rsStudentId, $rsIsNeet);
                            if (is_array($telRes)) {
                                $rsVisualTel = $telRes;
                            }
                        } catch (\Throwable $e) {
                            $rsVisualTel = [];
                        }
                    }

                    $rsMomentumScore = max(0, min(100, (int) ($rsMom['xp_momentum_score'] ?? ($rsVisualTel['xp_momentum_score'] ?? 0))));
                    $rsMarksReclaimed = max(0, (int) ($rsMom['marks_reclaimed'] ?? ($rsVisualTel['marks_reclaimed'] ?? 0)));
                    $rsEstLift = max(0, (int) ($rsMom['estimated_rank_lift_spots'] ?? 0));

                    // 1. Projected Rank Weightage Donut (49% Test Mastery / 36% Readiness & Bug Closure / 15% 14-Day XP Momentum)
                    $rsWeightageDonut = [
                        'centerValue' => $rsMomentumScore . '/100',
                        'centerLabel' => 'XP Momentum',
                        'slices'      => [
                            ['label' => 'Test Mastery', 'value' => 49, 'color' => '#F2B84B'],
                            ['label' => 'Readiness & Bug Closure', 'value' => 36, 'color' => '#38BDF8'],
                            ['label' => '14-Day XP Momentum', 'value' => 15, 'color' => '#34D399'],
                        ],
                    ];
                    $rsWeightageJson = wp_json_encode($rsWeightageDonut);
                    if (!is_string($rsWeightageJson) || $rsWeightageJson === '') {
                        $rsWeightageJson = '{"centerValue":"0/100","centerLabel":"XP Momentum","slices":[]}';
                    }

                    // 2. 14-Day XP Momentum Area Sparkline
                    $rsSparkPoints = [];
                    if (!empty($rsVisualTel['daily_xp_14d']) && is_array($rsVisualTel['daily_xp_14d'])) {
                        foreach ($rsVisualTel['daily_xp_14d'] as $xpDay) {
                            if (!is_array($xpDay)) {
                                continue;
                            }
                            $rsSparkPoints[] = [
                                'label' => (string) ($xpDay['label'] ?? ''),
                                'value' => max(0, (int) ($xpDay['value'] ?? 0)),
                            ];
                        }
                    }
                    if (empty($rsSparkPoints)) {
                        $rsNowTs = function_exists('current_time') ? (int) current_time('timestamp') : time();
                        for ($rsDayOff = 13; $rsDayOff >= 0; $rsDayOff--) {
                            $rsSparkPoints[] = [
                                'label' => date('M j', $rsNowTs - ($rsDayOff * 86400)),
                                'value' => 0,
                            ];
                        }
                    }
                    $rsTotal14dXp = max(0, (int) ($rsVisualTel['total_14d_xp'] ?? ($rsMom['total_14d_xp'] ?? 0)));
                    if ($rsTotal14dXp === 0) {
                        foreach ($rsSparkPoints as $sp) {
                            $rsTotal14dXp += (int) ($sp['value'] ?? 0);
                        }
                    }
                    $rsSparklinePayload = [
                        'points' => $rsSparkPoints,
                        'unit'   => 'XP',
                        'accent' => 'gold',
                    ];
                    $rsSparklineJson = wp_json_encode($rsSparklinePayload);
                    if (!is_string($rsSparklineJson) || $rsSparklineJson === '') {
                        $rsSparklineJson = '{"points":[],"unit":"XP","accent":"gold"}';
                    }

                    // 3. 4-Pillar Balance Spider Radar
                    $rsRadarAxes = [];
                    if (!empty($rsVisualTel['pillar_radar']) && is_array($rsVisualTel['pillar_radar'])) {
                        foreach ($rsVisualTel['pillar_radar'] as $axisRow) {
                            if (!is_array($axisRow)) {
                                continue;
                            }
                            $rsRadarAxes[] = [
                                'label'  => (string) ($axisRow['label'] ?? 'Pillar'),
                                'value'  => max(0, min(100, (int) ($axisRow['value'] ?? 0))),
                                'target' => max(1, min(100, (int) ($axisRow['target'] ?? 85))),
                            ];
                        }
                    }
                    if (count($rsRadarAxes) < 4) {
                        $pb = is_array($rsMom['pillars'] ?? null) ? $rsMom['pillars'] : (is_array($rsMom['pillar_breakdown'] ?? null) ? $rsMom['pillar_breakdown'] : []);
                        $pillarMaxXp = 2450;
                        $extractPillarPct = static function (array $map, string $key) use ($pillarMaxXp): int {
                            $raw = $map[$key] ?? 0;
                            if (is_array($raw)) {
                                if (isset($raw['pct'])) {
                                    return max(0, min(100, (int) round((float) $raw['pct'])));
                                }
                                $xpVal = (int) ($raw['capped_xp'] ?? $raw['xp'] ?? 0);
                                return max(0, min(100, (int) round(($xpVal / $pillarMaxXp) * 100)));
                            }
                            $num = (int) $raw;
                            return $num > 100 ? max(0, min(100, (int) round(($num / $pillarMaxXp) * 100))) : max(0, $num);
                        };
                        $rsRadarAxes = [
                            ['label' => 'Learn', 'value' => $extractPillarPct($pb, 'learn'), 'target' => 85],
                            ['label' => 'Practice', 'value' => $extractPillarPct($pb, 'practice'), 'target' => 85],
                            ['label' => 'Focus & Plan', 'value' => $extractPillarPct($pb, 'focus_plan'), 'target' => 85],
                            ['label' => 'Bugs & Mocks', 'value' => $extractPillarPct($pb, 'bugs_mocks'), 'target' => 85],
                        ];
                    }
                    $rsRadarPayload = [
                        'axes'   => $rsRadarAxes,
                        'accent' => 'cyan',
                    ];
                    $rsRadarJson = wp_json_encode($rsRadarPayload);
                    if (!is_string($rsRadarJson) || $rsRadarJson === '') {
                        $rsRadarJson = '{"axes":[],"accent":"cyan"}';
                    }
                ?>
                    <div class="cnm-gamified-only cnm-mt-3 cnm-p-4 cnm-radius-lg cnm-bg-gold-tint cnm-border-gold cnm-text-primary" id="cnmRsXpMomentumCard">
                        <div class="cnm-rs-xp-momentum-head cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
                            <div class="cnm-min-w-0">
                                <div class="cnm-fs-xs cnm-fw-extrabold cnm-tracking-wider cnm-uppercase cnm-text-gold">RANK RADAR TELEMETRY &middot; 14-DAY XP MOMENTUM</div>
                                <div class="cnm-fs-base cnm-u-font-bold cnm-mt-1 cnm-text-primary">
                                    Momentum Index: <strong><?php echo (int) $rsMomentumScore; ?>/100</strong> &middot;
                                    Marks Reclaimed: <strong>+<?php echo (int) $rsMarksReclaimed; ?></strong> &middot;
                                    Estimated Lift: <strong>+<?php echo (int) $rsEstLift; ?> spots</strong>
                                </div>
                            </div>
                            <a href="<?php echo esc_url(site_url('/dashboard/arena')); ?>" class="cnm-rs-btn cnm-rs-btn--gold cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-no-underline">Open Rank Arena &rarr;</a>
                        </div>

                        <!-- Rank Radar 3-Card Telemetry Deck (Strictly inside .cnm-gamified-only) -->
                        <div id="cnmRankRadarCharts" class="cnm-gchart-grid cnm-gchart-grid--3 cnm-mt-3" aria-label="Rank Radar Visual Telemetry">
                            <div class="cnm-gchart-card">
                                <div class="cnm-gchart-head">
                                    <span class="cnm-gchart-eyebrow">PROJECTED RANK WEIGHTAGE</span>
                                    <span class="cnm-gchart-badge">49 / 36 / 15</span>
                                </div>
                                <div class="cnm-gchart-mount"
                                     data-cnm-chart="donut-ring"
                                     data-cnm-chart-data="<?php echo esc_attr($rsWeightageJson); ?>">
                                </div>
                            </div>
                            <div class="cnm-gchart-card">
                                <div class="cnm-gchart-head">
                                    <span class="cnm-gchart-eyebrow">14-DAY XP MOMENTUM CURVE</span>
                                    <span class="cnm-gchart-badge">+<?php echo esc_html((string) $rsTotal14dXp); ?> XP</span>
                                </div>
                                <div class="cnm-gchart-mount"
                                     data-cnm-chart="area-sparkline"
                                     data-cnm-chart-data="<?php echo esc_attr($rsSparklineJson); ?>">
                                </div>
                            </div>
                            <div class="cnm-gchart-card">
                                <div class="cnm-gchart-head">
                                    <span class="cnm-gchart-eyebrow">4-PILLAR STUDY BALANCE</span>
                                    <span class="cnm-gchart-badge">35% Cap Fair-Play</span>
                                </div>
                                <div class="cnm-gchart-mount"
                                     data-cnm-chart="spider-radar"
                                     data-cnm-chart-data="<?php echo esc_attr($rsRadarJson); ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </header>

            <?php if ($status === 'restricted'): ?>
                <section class="cnm-rs-card cnm-p-6" id="cnmRsRestrictedCard" aria-labelledby="cnmRsRestrictedTitle">
                    <h2 id="cnmRsRestrictedTitle" class="cnm-mb-2 cnm-fs-2xl">REFOCUS entitlement required</h2>
                    <p class="cnm-mb-4 cnm-text-muted">
                        <?php echo esc_html((string) ($snapshot['error_message'] ?? 'Active REFOCUS program entitlement is required to access Rank Snapshot.')); ?>
                    </p>
                    <a class="cnm-rs-btn cnm-rs-btn--gold" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                        Return to My workspace &rarr;
                    </a>
                
                <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-mt-3">
                    <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                        <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                </div>
</section>

            <?php elseif ($status === 'unavailable'): ?>
                <section class="cnm-rs-card cnm-p-6" id="cnmRsUnavailableCard" role="alert" aria-labelledby="cnmRsUnavailableTitle">
                    <h2 id="cnmRsUnavailableTitle" class="cnm-mb-2 cnm-fs-2xl">Unable to load Rank Snapshot right now</h2>
                    <p class="cnm-mb-4 cnm-text-muted">
                        <?php echo esc_html((string) ($snapshot['error_message'] ?? 'Your topic readiness assessment is temporarily unavailable. Your saved ratings are untouched.')); ?>
                    </p>
                    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
                        <button type="button" class="cnm-rs-btn cnm-rs-btn--gold" id="cnmRsUnavailableRetryBtn">
                            Retry loading
                        </button>
                        <a class="cnm-rs-btn cnm-rs-btn--secondary" href="<?php echo esc_url($refocusHomeUrl); ?>">
                            Return to REFOCUS Overview
                        </a>
                    </div>
                </section>

            <?php else: ?>
                <?php if (!$isParentView): ?>
                    <!-- Rate Just 3 Chapters Now (90 Seconds) Guided Sprint Bar -->
                    <div class="cnm-sprint3-bar" id="cnmRankSnapshotSprintBar" role="region" aria-label="90-Second Chapter Rating Sprint">
                        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                            <button type="button"
                                    class="cnm-rs-btn cnm-rs-btn--gold cnm-u-minh-44 cnm-nowrap"
                                    id="cnmRankSnapshotSprint3Btn"
                                    aria-pressed="false"
                                   >
                                &#9889; 90-Second Sprint: Focus Next 3 Unrated Chapters
                            </button>
                            <span class="cnm-sprint3-reassurance">Auto-saved</span>
                        </div>
                        <span class="cnm-impact-counter-pill" id="cnmRankImpactCounter" aria-live="polite">High-Yield Priorities Mapped: 0 chapters</span>
                    </div>
                    
                    
                <?php endif; ?>

                <!-- Desktop Subject Tabs -->
                <div class="cnm-rs-subject-tabs" id="cnmRsSubjectTabs" role="tablist" aria-label="Syllabus subjects"></div>

                <!-- Mobile Subject & Chapter Selectors -->
                <div class="cnm-rs-mobile-selectors">
                    <div class="cnm-rs-select-field">
                        <label class="cnm-rs-select-label" for="cnmRsMobileSubjectSelect">Subject</label>
                        <select class="cnm-rs-select" id="cnmRsMobileSubjectSelect"></select>
                    </div>
                    <div class="cnm-rs-select-field">
                        <label class="cnm-rs-select-label" for="cnmRsMobileChapterSelect">Chapter</label>
                        <select class="cnm-rs-select" id="cnmRsMobileChapterSelect"></select>
                    </div>
                </div>

                <!-- Two-Column Workspace: Left Chapter Rail + Right Assessment Panel -->
                <div class="cnm-rs-workspace">

                    <!-- Left Chapter Navigation + Concise Assessment Coverage -->
                    <aside class="cnm-rs-card cnm-rs-chapter-rail" aria-label="Chapter navigation and assessment coverage">
                        <h2 class="cnm-rs-rail-heading" id="cnmRsChapterRailHeading">Chapters</h2>

                        <div class="cnm-rs-search-wrap">
                            <svg class="cnm-rs-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
                            </svg>
                            <input type="search"
                                   class="cnm-rs-search-input"
                                   id="cnmRsChapterSearch"
                                   placeholder="Find a chapter"
                                   aria-label="Find a chapter"
                                   autocomplete="off">
                        </div>

                        <div class="cnm-rs-chapter-list" id="cnmRsChapterList" role="navigation" aria-label="Subject chapters"></div>

                        <div class="cnm-rs-coverage-box" id="cnmRsCoverageBox">
                            <div class="cnm-rs-coverage-eyebrow">ASSESSMENT COVERAGE</div>
                            <div class="cnm-rs-coverage-primary" id="cnmRsCoverageSubjectFully">
                                <?php echo esc_html((string) ($coverageTotals['fully_rated_label'] ?? '0 of 0 chapters fully rated')); ?>
                            </div>
                            <div class="cnm-rs-coverage-secondary" id="cnmRsCoverageSubjectPartly">
                                <?php echo esc_html((string) ($coverageTotals['partly_rated_label'] ?? '0 partly rated')); ?>
                            </div>
                            <div class="cnm-rs-coverage-overall" id="cnmRsCoverageOverallLine"></div>

                            <details class="cnm-rs-coverage-details">
                                <summary>How coverage is counted</summary>
                                <p>
                                    A chapter is counted as fully rated only when every required subtopic has an explicit rating (N/A, C, B, or A).
                                    Chapters with some rated subtopics or a preserved legacy chapter grade appear separately as partly rated.
                                    Coverage reflects assessment completion, never verified mastery.
                                </p>
                            </details>
                        </div>
                    </aside>

                    <!-- Main Subtopic / Chapter Readiness Assessment Card -->
                    <section class="cnm-rs-card cnm-rs-assessment-card" aria-labelledby="cnmRsActiveChapterTitle">

                        <div class="cnm-rs-chapter-header">
                            <div class="cnm-rs-chapter-header__left">
                                <div class="cnm-rs-chapter-badges" id="cnmRsActiveChapterBadges"></div>
                                <h2 class="cnm-rs-chapter-title" id="cnmRsActiveChapterTitle">Chapter</h2>
                                <p class="cnm-rs-chapter-prompt">Rate each subtopic based on what you can do today.</p>
                            </div>

                            <div class="cnm-rs-chapter-header__right">
                                <div class="cnm-rs-progress-count" id="cnmRsActiveChapterProgress"></div>
                                <button type="button" class="cnm-rs-btn cnm-rs-btn--outline cnm-rs-btn--sm" id="cnmRsNextUnratedBtn">
                                    <span id="cnmRsNextUnratedBtnLabel">Next unrated subtopic</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </button>
                                <div class="cnm-rs-next-caption" id="cnmRsNextUnratedCaption"></div>
                            </div>
                        </div>

                        <!-- Compact Collapsible Rating Guide -->
                        <div class="cnm-rs-guide-wrap">
                            <button type="button"
                                    class="cnm-rs-guide-toggle"
                                    id="cnmRsGuideToggle"
                                    aria-expanded="<?php echo $guideExpandedDefault ? 'true' : 'false'; ?>"
                                    aria-controls="cnmRsGuidePanel">
                                <span class="cnm-rs-guide-toggle__left">
                                    <span>&#9432; Rating guide:</span>
                                    <span class="cnm-rs-guide-codes">N/A &middot; C &middot; B &middot; A</span>
                                </span>
                                <svg class="cnm-rs-guide-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <path d="m6 9 6 6 6-6"/>
                                </svg>
                            </button>

                            <div class="cnm-rs-guide-panel" id="cnmRsGuidePanel" <?php echo $guideExpandedDefault ? '' : 'hidden'; ?>>
                                <div class="cnm-rs-guide-grid">
                                    <?php foreach ($guideOptions as $opt): ?>
                                        <?php
                                        $code = (string) ($opt['code'] ?? '');
                                        $tone = (string) ($opt['tone'] ?? 'na');
                                        $def = (string) ($opt['definition'] ?? '');
                                        ?>
                                        <div class="cnm-rs-guide-item">
                                            <span class="cnm-rs-guide-pill cnm-rs-guide-pill--<?php echo esc_attr($tone); ?>">
                                                <?php echo esc_html($code); ?>
                                            </span>
                                            <div class="cnm-rs-guide-def"><?php echo esc_html($def); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cnm-rs-guide-notes">
                                    <span><strong>Unrated:</strong> <?php echo esc_html($unratedNote); ?></span>
                                    <span><?php echo esc_html($selfReportNote); ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Mobile Next-Unrated Button -->
                        <div class="cnm-rs-mobile-next-wrap">
                            <button type="button" class="cnm-rs-btn cnm-rs-btn--outline cnm-u-w-full" id="cnmRsMobileNextUnratedBtn">
                                <span id="cnmRsMobileNextUnratedBtnLabel">Next unrated subtopic</span>
                                <span aria-hidden="true">&rarr;</span>
                            </button>
                            <div class="cnm-rs-next-caption" id="cnmRsMobileNextUnratedCaption"></div>
                        </div>

                        <!-- Contextual Chapter Notices -->
                        <div class="cnm-rs-notices" id="cnmRsChapterNotices"></div>

                        <!-- High-ROI Tactical Filter Chips & Overall Syllabus Confidence Bar -->
                        <div class="cnm-rs-tactical-hud" id="cnmRsTacticalHud" aria-label="Syllabus confidence meter and high-ROI chapter filters">
                            <div class="cnm-rs-conf-row">
                                <span class="cnm-rs-conf-label">Overall Syllabus Confidence</span>
                                <span class="cnm-rs-conf-stat" id="cnmRsConfStat">0% rated</span>
                            </div>
                            <div class="cnm-rs-conf-track" role="progressbar" aria-label="Overall syllabus assessment confidence" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="cnmRsConfTrack">
                                <div class="cnm-rs-conf-fill cnm-w-0" id="cnmRsConfFill"></div>
                            </div>
                            <div class="cnm-rs-filter-pills" id="cnmRsFilterPills" role="group" aria-label="Filter subtopics by rating tier">
                                <button type="button" class="cnm-rs-filter-pill is-active" data-rs-filter="all" aria-pressed="true">
                                    <span>All Chapters</span>
                                    <span class="cnm-rs-filter-count" data-rs-count="all">0</span>
                                </button>
                                <button type="button" class="cnm-rs-filter-pill" data-rs-filter="C" aria-pressed="false">
                                    <span>&#128293; Priority C-Rated</span>
                                    <span class="cnm-rs-filter-count" data-rs-count="C">0</span>
                                </button>
                                <button type="button" class="cnm-rs-filter-pill" data-rs-filter="unrated" aria-pressed="false">
                                    <span>&#9889; Unrated Setup</span>
                                    <span class="cnm-rs-filter-count" data-rs-count="unrated">0</span>
                                </button>
                                <button type="button" class="cnm-rs-filter-pill" data-rs-filter="B" aria-pressed="false">
                                    <span>&#128142; B &rarr; A Jump</span>
                                    <span class="cnm-rs-filter-count" data-rs-count="B">0</span>
                                </button>
                                <button type="button" class="cnm-rs-filter-pill" data-rs-filter="A" aria-pressed="false">
                                    <span>&#127942; A-Mastered</span>
                                    <span class="cnm-rs-filter-count" data-rs-count="A">0</span>
                                </button>
                            </div>
                            <div class="cnm-rs-filter-empty" id="cnmRsFilterEmpty" hidden>
                                No subtopics in this chapter match the selected filter. Switch chapters or choose <strong>All Chapters</strong>.
                            </div>
                        </div>

                        <!-- Desktop Subtopic Assessment Table -->
                        <div class="cnm-rs-table-wrap">
                            <table class="cnm-rs-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="cnm-rs-col-topic">Subtopic</th>
                                        <th scope="col" class="cnm-rs-col-rating">Your rating</th>
                                        <th scope="col" class="cnm-rs-col-evidence">Test evidence</th>
                                    </tr>
                                </thead>
                                <tbody id="cnmRsTableBody"></tbody>
                            </table>
                            <div class="cnm-rs-table-footer">
                                Your ratings are self-reported. Test evidence stays separate.
                            </div>
                        </div>

                        <!-- Mobile Stacked Subtopic Cards -->
                        <div class="cnm-rs-mobile-cards" id="cnmRsMobileCards"></div>
                    </section>
                </div>

                <!-- Bottom Action Bar -->
                <section class="cnm-rs-card cnm-rs-bottom-bar" aria-label="Assessment completion actions">
                    <div class="cnm-rs-bottom-bar__copy">
                        <div class="cnm-rs-bottom-bar__title">Unrated chapters stay unrated until you rate them.</div>
                        <div class="cnm-rs-bottom-bar__sub">
                            Recommendations use assessed topics. Unrated topics remain unassessed.
                        </div>
                        <div class="cnm-rs-bottom-unsaved" id="cnmRsFooterUnsavedNotice" hidden></div>
                    </div>

                    <div class="cnm-rs-bottom-bar__actions">
                        <button type="button" class="cnm-rs-btn cnm-rs-btn--gold" id="cnmRsReviewPrioritiesBtn">
                            <span>Review priorities</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                        <a class="cnm-rs-btn cnm-rs-btn--outline"
                           id="cnmRsContinueLaterBtn"
                           href="<?php echo esc_url($refocusHomeUrl); ?>">
                            Continue later
                        </a>
                    </div>
                </section>
            <?php endif; ?>

        </main>
    </div>
</div>

<!-- Persistent Clear + Undo Bar (Hidden until Clear rating is invoked) -->
<div class="cnm-rs-undo-bar" id="cnmRsUndoBar" role="status" aria-live="polite" hidden>
    <div class="cnm-rs-undo-bar__text" id="cnmRsUndoText">Rating cleared</div>
    <div class="cnm-rs-undo-bar__actions">
        <button type="button" class="cnm-rs-btn cnm-rs-btn--gold cnm-rs-btn--sm" id="cnmRsUndoActionBtn">Undo</button>
        <button type="button" class="cnm-rs-btn cnm-rs-btn--secondary cnm-rs-btn--sm" id="cnmRsUndoDismissBtn" aria-label="Dismiss undo notification">Dismiss</button>
    </div>
</div>

<!-- Accessible Evidence Drawer (Hidden until "View questions" is invoked) -->
<div class="cnm-rs-drawer-backdrop" id="cnmRsEvidenceBackdrop" hidden></div>
<div class="cnm-rs-drawer"
     id="cnmRsEvidenceDrawer"
     role="dialog"
     aria-modal="true"
     aria-labelledby="cnmRsEvidenceTitle"
     hidden>
    <div class="cnm-rs-drawer__header">
        <div>
            <div class="cnm-rs-drawer__eyebrow">SEPARATE TEST EVIDENCE</div>
            <h2 class="cnm-rs-drawer__title" id="cnmRsEvidenceTitle">Test evidence</h2>
        </div>
        <button type="button" class="cnm-rs-drawer__close-icon" id="cnmRsEvidenceCloseTop" aria-label="Close test evidence drawer">
            &#10005;
        </button>
    </div>
    <div class="cnm-rs-drawer__body" id="cnmRsEvidenceBody"></div>
    <div class="cnm-rs-drawer__footer">
        <span class="cnm-fs-base cnm-text-muted">Self-assessments are never overwritten by test scores.</span>
        <button type="button" class="cnm-rs-btn cnm-rs-btn--outline cnm-rs-btn--sm" id="cnmRsEvidenceCloseBottom">
            Close evidence
        </button>
    </div>
</div>

<!-- Accessible Read-Only Review Priorities Drawer (Hidden until "Review priorities" is invoked) -->
<div class="cnm-rs-drawer-backdrop" id="cnmRsPrioritiesBackdrop" hidden></div>
<div class="cnm-rs-drawer"
     id="cnmRsPrioritiesDrawer"
     role="dialog"
     aria-modal="true"
     aria-labelledby="cnmRsPrioritiesTitle"
     hidden>
    <div class="cnm-rs-drawer__header">
        <div>
            <div class="cnm-rs-drawer__eyebrow">SUGGESTED PRIORITIES PREVIEW</div>
            <h2 class="cnm-rs-drawer__title" id="cnmRsPrioritiesTitle">Review priorities</h2>
        </div>
        <button type="button" class="cnm-rs-drawer__close-icon" id="cnmRsPrioritiesCloseTop" aria-label="Close suggested priorities preview">
            &#10005;
        </button>
    </div>
    <div class="cnm-rs-drawer__body" id="cnmRsPrioritiesBody"></div>
    <div class="cnm-rs-drawer__footer">
        <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2">
            <a class="cnm-rs-btn cnm-rs-btn--secondary cnm-rs-btn--sm" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                Weekly Planner &rarr;
            </a>
            <a class="cnm-rs-btn cnm-rs-btn--secondary cnm-rs-btn--sm" href="<?php echo esc_url($blueprintUrl); ?>">
                90-Day Blueprint &rarr;
            </a>
        </div>
        <button type="button" class="cnm-rs-btn cnm-rs-btn--outline cnm-rs-btn--sm" id="cnmRsPrioritiesCloseBottom">
            Close preview
        </button>
    </div>
</div>

<!-- Unsaved-Work Confirmation Dialog on Continue Later (Hidden by Default) -->
<div class="cnm-rs-modal-wrap" id="cnmRsUnsavedLeaveModal" role="dialog" aria-modal="true" aria-labelledby="cnmRsUnsavedLeaveTitle" hidden>
    <div class="cnm-rs-modal">
        <h3 id="cnmRsUnsavedLeaveTitle">Unsaved rating change on this device</h3>
        <p>
            One or more rating changes have not been confirmed by the server yet. Your unsaved draft is preserved on this device for your account so you can retry now or when you return.
        </p>
        <div class="cnm-rs-modal__actions">
            <button type="button" class="cnm-rs-btn cnm-rs-btn--gold" id="cnmRsUnsavedStayBtn">
                Stay &amp; retry saving
            </button>
            <a class="cnm-rs-btn cnm-rs-btn--outline"
               id="cnmRsUnsavedConfirmLeaveBtn"
               href="<?php echo esc_url($refocusHomeUrl); ?>">
                Continue later (keep recovery draft)
            </a>
        </div>
    </div>
</div>

<script type="application/json" id="cnmRsBootPayload"><?php echo wp_json_encode($snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?></script>
<?php cnm_enqueue_print_script('js/refocus-rank-snapshot.js', 'cnm-refocus-rank-snapshot'); ?>
<?php cnm_enqueue_print_script('js/refocus-pages.js', 'cnm-refocus-pages', [], true); ?>
</body>
</html>
