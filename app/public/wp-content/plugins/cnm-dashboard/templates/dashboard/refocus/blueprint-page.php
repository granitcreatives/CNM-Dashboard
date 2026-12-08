<?php
/**
 * Template: REFOCUS -> 90-Day Blueprint v1
 *
 * Route: /dashboard/refocus/blueprint (SPA alias: /dashboard#refocus-blueprint)
 * Scope: Standalone scoped REFOCUS 90-Day Blueprint page (Navy-and-Gold REFOCUS Theme).
 *
 * Variables injected by RefocusHomeController::renderBlueprintTemplate():
 * @var array<string, mixed> $page
 * @var string               $rest_base_url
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
$bpJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-blueprint.js';
$bpJsVer = is_file($bpJsDiskPath) ? (string) filemtime($bpJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$bpJsUrl = add_query_arg('ver', $bpJsVer, plugins_url('assets/js/refocus-blueprint.js', $pluginMainFile));

$status = (string) ($page['status'] ?? 'ok');
$student = is_array($page['student'] ?? null) ? $page['student'] : [];
$studentId = (int) ($student['id'] ?? get_current_user_id());
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);
$canEdit = ($status === 'ok' && !$isParentView);

$navigation = is_array($page['navigation'] ?? null) ? $page['navigation'] : [];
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

$blueprint = is_array($page['blueprint'] ?? null) ? $page['blueprint'] : [];
$meta = is_array($blueprint['meta'] ?? null) ? $blueprint['meta'] : [];
$goalHorizon = is_array($blueprint['goal_and_horizon'] ?? null) ? $blueprint['goal_and_horizon'] : [];
$planStatus = is_array($blueprint['plan_status'] ?? null) ? $blueprint['plan_status'] : [];
$reviewSchedule = is_array($blueprint['review_schedule'] ?? null) ? $blueprint['review_schedule'] : [];
$phasePlans = is_array($blueprint['phase_plans'] ?? null) ? $blueprint['phase_plans'] : [];
$capacityCard = is_array($blueprint['capacity_card'] ?? null) ? $blueprint['capacity_card'] : [];
$mentorGuidance = is_array($blueprint['mentor_guidance'] ?? null) ? $blueprint['mentor_guidance'] : [];
$upstreamChanges = is_array($blueprint['upstream_changes'] ?? null) ? $blueprint['upstream_changes'] : [];

$refocusHomeUrl = site_url('/dashboard/refocus');
$weeklyPlannerUrl = site_url('/dashboard/refocus/weekly-planner?from=blueprint');
$weeklyReviewUrl = site_url('/dashboard/refocus/weekly-review');
if ($isParentView && $studentId > 0) {
    $refocusHomeUrl = add_query_arg('student_id', $studentId, $refocusHomeUrl);
    $weeklyPlannerUrl = add_query_arg('student_id', $studentId, site_url('/parent'));
    $weeklyReviewUrl = add_query_arg('student_id', $studentId, site_url('/parent'));
}

// Resolve initial active phase (the phase flagged is_current_phase, falling back to Phase 1)
$activePhase = $phasePlans[0] ?? [
    'phase_num' => 1,
    'badge_num' => '01',
    'title' => 'Build foundations',
    'summary' => 'Repair blocking concepts. Start essential topics.',
    'days_label' => 'Days 1 – 30',
    'date_range_short' => '',
    'days_count' => 30,
    'priorities' => [],
    'milestone' => [
        'title' => 'Establish initial topic direction',
        'target_date_label' => '',
        'criteria_note' => 'Milestone criteria distinguish planned work, self-reported study, assisted practice, and independent reassessment.',
        'criteria' => [],
    ],
];
foreach ($phasePlans as $pp) {
    if (!empty($pp['is_current_phase'])) {
        $activePhase = $pp;
        break;
    }
}
$activePhaseNum = (int) ($activePhase['phase_num'] ?? 1);

/**
 * Render inline SVG icon for REFOCUS program navigation items.
 */
$renderNavIcon = static function (string $key): string {
    return match ($key) {
        'overview' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
        'rank_snapshot' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V10"/><path d="M12 20V4"/><path d="M18 20v-6"/></svg>',
        'blueprint' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/><path d="M8 14h4"/></svg>',
        'weekly_planner' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'daily_missions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="10,8 16,12 10,16" fill="currentColor" stroke="none"/></svg>',
        'focus_blocks' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5"/><path d="M9 2h6"/></svg>',
        'mock_autopsy' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 15h6"/></svg>',
        'weekly_review' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/></svg>',
        'strategy_lessons', 'strategy_sessions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'progress_wins' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
        default => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};

/**
 * Render subject SVG icon tile matching approved mockup (Physics atom, Chemistry flask, Mathematics function, Biology leaf).
 */
$renderSubjectIcon = static function (string $subjectKey): string {
    return match ($subjectKey) {
        'physics' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="2"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(30 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(150 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(90 12 12)"/></svg>',
        'chemistry' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 2v6.2L4.8 18.5A2 2 0 0 0 6.6 21h10.8a2 2 0 0 0 1.8-2.5L14 8.2V2"/><path d="M8.5 2h7"/><path d="M6.8 15h10.4"/></svg>',
        'mathematics' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19h16"/><path d="M4 15c3-6 5-9 8-9s5 3 8 9"/><circle cx="12" cy="6" r="1.5"/></svg>',
        'biology' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>',
        default => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12h8"/></svg>',
    };
};

/**
 * Render honest milestone criterion icon:
 * - 'circle_empty': empty circle for "Not attempted", "Pending reassessment", "Assisted practice" (NEVER checked!)
 * - 'document': neutral document icon for "Planned work", "Self-report pending", "Self-reported complete" (NEVER checked!)
 * - 'verified_check': ONLY when independent reassessment passed without hints/solutions.
 */
$renderCriterionIcon = static function (string $iconKind): string {
    return match ($iconKind) {
        'document' => '<svg class="cnm-bp-crit-icon cnm-bp-crit-icon--doc" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-icon-kind="document"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6"/><path d="M9 12h6"/><path d="M9 16h4"/></svg>',
        'verified_check' => '<svg class="cnm-bp-crit-icon cnm-bp-crit-icon--verified" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-icon-kind="verified_check"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.3 2.3 4.7-5"/></svg>',
        default => '<svg class="cnm-bp-crit-icon cnm-bp-crit-icon--empty" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.95" aria-hidden="true" data-icon-kind="circle_empty"><circle cx="12" cy="12" r="8.5"/></svg>',
    };
};
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · 90-Day Blueprint — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
    <?php cnm_enqueue_print_style('css/refocus-pages.css', 'cnm-refocus-pages'); ?>
</head>
<body class="cnm-refocus-theme cnm-rf-standalone">
<a class="cnm-rh-skip-link" href="#cnmBpMainContent">Skip to 90-Day Blueprint</a>

<div class="cnm-rh-shell"
     id="cnmBpShell"
     data-page-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'blueprint';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">

        <!-- Mobile Top Bar (☰ CNM AM) -->
        <header class="cnm-rh-mobile-topbar">
            <div class="cnm-rh-mobile-left">
                <button type="button"
                        class="cnm-rh-menu-btn"
                        id="cnmRhMenuBtn"
                        aria-expanded="false"
                        aria-controls="cnmRhNavDrawer"
                        aria-label="Open REFOCUS program menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                        <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                    </svg>
                </button>
                <a class="cnm-rh-mobile-brand" href="<?php echo esc_url($refocusHomeUrl); ?>">
                    <span class="cnm-rh-mobile-brand-mark">CNM</span>
                    <span class="cnm-rh-mobile-initials"><?php echo esc_html($studentInitials); ?></span>
                </a>
            </div>

            <a class="cnm-rh-mobile-avatar-link"
               href="<?php echo esc_url((string) $backWorkspace['url']); ?>"
               aria-label="<?php echo esc_attr($studentName . ' — Return to student workspace'); ?>">
                Workspace
            </a>
        </header>

        <main class="cnm-bp-main" id="cnmBpMainContent">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } } ?>

            <!-- Breadcrumb -->
            <nav class="cnm-bp-breadcrumb" aria-label="Breadcrumb">
                <a href="<?php echo esc_url($refocusHomeUrl); ?>">REFOCUS</a>
                <span aria-hidden="true">/</span>
                <span>90-Day Blueprint</span>
            </nav>

            <?php if ($status === 'restricted'): ?>
                <section class="cnm-bp-card" id="cnmBpRestrictedCard" aria-labelledby="cnmBpRestrictedTitle">
                    <div class="cnm-bp-eyebrow">REFOCUS · PRO ACCESS</div>
                    <h1 class="cnm-bp-hero-title cnm-fs-4xl cnm-mb-2" id="cnmBpRestrictedTitle">
                        REFOCUS Pro Required for 90-Day Blueprint
                    </h1>
                    <p class="cnm-mb-4 cnm-text-muted cnm-fs-lg">
                        <?php echo esc_html((string) ($page['error_message'] ?? '90-Day Blueprint requires an active REFOCUS program entitlement.')); ?>
                    </p>
                    <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-items-center">
                        <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &mdash; &#8377;4,999/yr</a>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=full_cnm_pro')); ?>" class="cnm-upg-btn-secondary">Unlock All 5 Programs &mdash; &#8377;14,999/yr</a>
                        <a class="cnm-upg-btn-secondary" href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>">Compare All Plans</a>
                    </div>
                </section>

            <?php elseif ($status === 'unavailable'): ?>
                <section class="cnm-bp-card" id="cnmBpUnavailableCard" role="alert" aria-labelledby="cnmBpUnavailableTitle">
                    <div class="cnm-bp-eyebrow cnm-text-error">TEMPORARY SERVICE OUTAGE</div>
                    <h1 class="cnm-bp-hero-title cnm-fs-4xl cnm-mb-2" id="cnmBpUnavailableTitle">
                        90-Day Blueprint is temporarily unavailable.
                    </h1>
                    <p class="cnm-mb-4 cnm-text-muted cnm-fs-lg">
                        <?php echo esc_html((string) ($page['error_message'] ?? 'We could not load your 90-Day Blueprint right now. Your saved plan and ratings are untouched.')); ?>
                    </p>
                    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
                        <a class="cnm-bp-btn cnm-bp-btn--gold" href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>">
                            Retry loading Blueprint
                        </a>
                        <a class="cnm-bp-btn" href="<?php echo esc_url($refocusHomeUrl); ?>">
                            REFOCUS Overview
                        </a>
                    </div>
                </section>

            <?php else: ?>
                <?php
                $headingText = (string) ($goalHorizon['heading'] ?? 'Your next 90 days.');
                $subtitleText = (string) ($goalHorizon['subtitle'] ?? 'A realistic direction. Reviewed every week.');
                $goalStatement = (string) ($goalHorizon['goal_statement'] ?? '');
                $goalShortMob = (string) ($goalHorizon['goal_short_mobile'] ?? $goalStatement);
                $dateRangeLabel = (string) ($goalHorizon['date_range_label'] ?? '');
                $examPrepLabel = (string) ($goalHorizon['exam_preparation_label'] ?? 'JEE preparation');
                $examDateLabel = $goalHorizon['exam_date_label'] ?? null;
                $isShortened = !empty($goalHorizon['is_shortened']);
                $isConcluded = !empty($goalHorizon['is_concluded']);
                $totalDays = (int) ($goalHorizon['total_days'] ?? 90);
                $roadmapHeading = (string) ($goalHorizon['roadmap_heading'] ?? 'Your roadmap');
                $roadmapMobileLabel = (string) ($goalHorizon['roadmap_mobile_label'] ?? 'Full 90-day roadmap');
                $roadmapNote = (string) ($goalHorizon['roadmap_note'] ?? 'Flexible phases: revision and practice continue throughout.');

                $pState = (string) ($planStatus['state'] ?? 'provisional');
                $pillText = (string) ($planStatus['pill_text'] ?? 'Provisional draft');
                $pillKind = $planStatus['pill_action_kind'] ?? null;
                $pillTarget = $planStatus['pill_action_target'] ?? null;
                $statusExplanation = (string) ($planStatus['explanation'] ?? '');
                $statusActions = is_array($planStatus['actions'] ?? null) ? $planStatus['actions'] : [];

                $reviewSummaryLine = (string) ($reviewSchedule['summary_line'] ?? '');

                $activePrios = is_array($activePhase['priorities'] ?? null) ? $activePhase['priorities'] : [];
                $activeMs = is_array($activePhase['milestone'] ?? null) ? $activePhase['milestone'] : [];
                $activeCriteria = is_array($activeMs['criteria'] ?? null) ? $activeMs['criteria'] : [];

                $hasExplicitAvail = !empty($capacityCard['has_explicit_availability']);
                $committedLabel = (string) ($capacityCard['committed_label'] ?? '0h');
                $availableLabel = (string) ($capacityCard['available_label'] ?? 'Not set');
                $bufferLine = (string) ($capacityCard['buffer_line'] ?? '');
                $isOverloaded = !empty($capacityCard['is_overloaded']);
                $committedBarPct = (float) ($capacityCard['committed_bar_pct'] ?? 0.0);
                $bufferBarPct = (float) ($capacityCard['buffer_bar_pct'] ?? 0.0);
                $graphicMeasureLabel = (string) ($capacityCard['graphic_measure_label'] ?? '');
                $completedWork = is_array($capacityCard['completed_work'] ?? null) ? $capacityCard['completed_work'] : [];
                $completedSummaryLine = (string) ($completedWork['summary_line'] ?? '0/0 scheduled tasks self-reported done · 0h Focus Block timer logged (last 7d)');
                $capSourceLine = (string) ($capacityCard['source_line'] ?? 'Based on your saved availability.');
                $mobCapLabel = (string) ($capacityCard['mobile_summary_label'] ?? "{$committedLabel} of {$availableLabel}");

                $mentorVisible = !empty($mentorGuidance['visible']);
                $mentorAssigned = !empty($mentorGuidance['mentor_assigned']);
                $mentorInitials = (string) ($mentorGuidance['mentor_initials'] ?? 'M');
                $mentorBadge = (string) ($mentorGuidance['badge_label'] ?? 'No mentor assigned');
                $mentorBody = (string) ($mentorGuidance['body'] ?? '');
                $mentorActionLabel = $mentorGuidance['action_label'] ?? null;
                $mentorActionUrl = $mentorGuidance['action_url'] ?? null;

                $renderStatusPill = static function (bool $canEditFlag) use ($pState, $pillText, $pillKind, $pillTarget): string {
                    $isEst = ($pState === 'established');
                    $icon = $isEst
                        ? '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.3 2.3 4.7-5"/></svg>'
                        : '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4.5"/><path d="M12 16h.01"/></svg>';
                    $cls = 'cnm-bp-status-pill' . ($isEst ? ' cnm-bp-status-pill--established' : '');
                    if (!$canEditFlag || !$pillKind || $isEst) {
                        return '<span class="' . esc_attr($cls . ' cnm-bp-status-pill--static') . '" data-plan-status-state="' . esc_attr($pState) . '">' . $icon . '<span>' . esc_html($pillText) . '</span></span>';
                    }
                    if ($pillKind === 'link' && !empty($pillTarget)) {
                        return '<a class="' . esc_attr($cls) . '" href="' . esc_url((string) $pillTarget) . '" data-plan-status-state="' . esc_attr($pState) . '">' . $icon . '<span>' . esc_html($pillText) . '</span></a>';
                    }
                    if ($pillKind === 'modal') {
                        return '<button type="button" class="' . esc_attr($cls) . '" data-bp-action="open-adjust-modal" data-plan-status-state="' . esc_attr($pState) . '">' . $icon . '<span>' . esc_html($pillText) . '</span></button>';
                    }
                    if ($pillKind === 'action' && $pillTarget === 'save_blueprint') {
                        return '<button type="button" class="' . esc_attr($cls) . '" data-bp-action="save-provisional-now" data-plan-status-state="' . esc_attr($pState) . '">' . $icon . '<span>' . esc_html($pillText) . '</span></button>';
                    }
                    return '<span class="' . esc_attr($cls) . '" data-plan-status-state="' . esc_attr($pState) . '">' . $icon . '<span>' . esc_html($pillText) . '</span></span>';
                };
                ?>

                <!-- Hero Title & Desktop Adjust Action -->
                <div class="cnm-bp-hero-row">
                    <div>
                        <h1 class="cnm-bp-hero-title" id="cnmBpPageHeading"><?php echo esc_html($headingText); ?></h1>
                        <p class="cnm-bp-hero-subtitle" id="cnmBpPageSubtitle"><?php echo esc_html($subtitleText); ?></p>
                    </div>
                    <div class="cnm-bp-hero-adjust-desktop">
                        <?php if ($canEdit): ?>
                            <button type="button" class="cnm-bp-btn" id="cnmBpDesktopAdjustBtn" data-bp-action="open-adjust-modal">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="12" r="3"/>
                                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                                </svg>
                                <span>Adjust blueprint</span>
                            </button>
                        <?php elseif ($isParentView): ?>
                            <span class="cnm-bp-readonly-badge" id="cnmBpParentReadOnlyBadge">Parent read-only view</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Wave 2: 3-Phase Strategic Horizon Bar & Weekly Capacity Feasibility Gauge -->
                <?php
                $horizonSteps = !empty($phasePlans) ? $phasePlans : [
                    ['phase_num' => 1, 'badge_num' => '01', 'title' => 'Foundation', 'days_label' => 'Days 1–30', 'is_current_phase' => true],
                    ['phase_num' => 2, 'badge_num' => '02', 'title' => 'Acceleration', 'days_label' => 'Days 31–60', 'is_current_phase' => false],
                    ['phase_num' => 3, 'badge_num' => '03', 'title' => 'Peak Rehearsal', 'days_label' => 'Days 61–90', 'is_current_phase' => false],
                ];
                $feasRatio = max(0.0, min(100.0, round($committedBarPct, 1)));
                $feasBadgeClass = $isOverloaded ? 'cnm-w2-pill cnm-w2-pill--rose' : ($hasExplicitAvail ? ($feasRatio > 85 ? 'cnm-w2-pill cnm-w2-pill--gold' : 'cnm-w2-pill cnm-w2-pill--emerald') : 'cnm-w2-pill');
                $feasLabel = $isOverloaded ? 'Overloaded — trim hours' : ($hasExplicitAvail ? ($feasRatio > 85 ? 'High utilization' : 'Sustainable pace') : 'Set study budget');
                ?>
                <section class="cnm-w2-hud-card" id="cnmBpHorizonHud" aria-label="3-phase strategic horizon and capacity feasibility">
                    <div class="cnm-w2-hud-head">
                        <div>
                            <div class="cnm-w2-eyebrow">Strategic Horizon &amp; Weekly Capacity Feasibility</div>
                            <h2 class="cnm-w2-title"><?php echo esc_html((string) ($activePhase['title'] ?? 'Phase 1')); ?> &middot; <?php echo esc_html((string) $totalDays); ?>-day roadmap</h2>
                        </div>
                        <span class="<?php echo esc_attr($feasBadgeClass); ?>" id="cnmBpFeasibilityBadge"><?php echo esc_html($feasLabel); ?></span>
                    </div>
                    <div class="cnm-bp-phases-grid">
                        <?php foreach ($horizonSteps as $hStep): ?>
                            <?php
                            $hNum = (int) ($hStep['phase_num'] ?? 1);
                            $hBadge = (string) ($hStep['badge_num'] ?? ('0' . $hNum));
                            $hTitle = (string) ($hStep['title'] ?? ('Phase ' . $hNum));
                            $hDays = (string) ($hStep['days_label'] ?? '');
                            $hDates = (string) ($hStep['date_range_short'] ?? '');
                            $hCurrent = !empty($hStep['is_current_phase']);
                            ?>
                            <button type="button"
                                    class="cnm-bp-horizon-step <?php echo $hCurrent ? 'is-current' : ''; ?>"
                                    data-bp-horizon-phase="<?php echo esc_attr((string) $hNum); ?>"
                                    aria-pressed="<?php echo $hCurrent ? 'true' : 'false'; ?>">
                                <span class="cnm-bp-horizon-step__top">
                                    <span>Phase <?php echo esc_html($hBadge); ?></span>
                                    <span><?php echo $hCurrent ? 'Active' : esc_html($hDays); ?></span>
                                </span>
                                <span class="cnm-bp-horizon-step__title"><?php echo esc_html($hTitle); ?></span>
                                <span class="cnm-bp-horizon-step__meta"><?php echo esc_html($hDates !== '' ? ($hDays . ' · ' . $hDates) : $hDays); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="cnm-bp-feas-row">
                        <div class="cnm-bp-feas-head">
                            <span>Weekly allocation: <strong><?php echo esc_html($committedLabel); ?></strong> vs sustainable <strong><?php echo esc_html($availableLabel); ?></strong><?php echo $bufferLine !== '' ? (' (' . esc_html($bufferLine) . ')') : ''; ?></span>
                            <span><?php echo esc_html($hasExplicitAvail ? ($feasRatio . '% utilized') : 'Budget unset'); ?></span>
                        </div>
                        <div class="cnm-bp-feas-track" role="progressbar" aria-label="Weekly capacity feasibility" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $feasRatio); ?>">
                            <div class="cnm-bp-feas-fill <?php echo $isOverloaded ? 'is-overloaded' : ''; ?>" style="width: <?php echo esc_attr((string) $feasRatio); ?>%;"></div>
                        </div>
                    </div>
                </section>

                <!-- Live Action Feedback Toast -->
                <div class="cnm-bp-banner cnm-bp-banner--success" id="cnmBpLiveNotice" role="status" aria-live="polite" hidden>
                    <div class="cnm-bp-banner__body">
                        <p class="cnm-bp-banner__title" id="cnmBpLiveNoticeTitle">Saved</p>
                        <p class="cnm-bp-banner__desc" id="cnmBpLiveNoticeDesc"></p>
                    </div>
                    <div class="cnm-bp-banner__actions">
                        <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="dismiss-live-notice">Dismiss</button>
                    </div>
                </div>

                <!-- Unsaved User-Scoped Recovery / Save Failure Banner -->
                <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpRecoveryBanner" role="alert" hidden>
                    <div class="cnm-bp-banner__body">
                        <p class="cnm-bp-banner__title" id="cnmBpRecoveryTitle">Unsaved recovery draft — not yet saved to server</p>
                        <p class="cnm-bp-banner__desc" id="cnmBpRecoveryDesc">Your recent Blueprint edits were preserved locally for your account after a save interruption.</p>
                    </div>
                    <div class="cnm-bp-banner__actions">
                        <button type="button" class="cnm-bp-btn cnm-bp-btn--danger" id="cnmBpRetrySaveBtn" data-bp-action="retry-recovery-save">Retry save</button>
                        <button type="button" class="cnm-bp-btn" id="cnmBpInspectRecoveryBtn" data-bp-action="inspect-recovery-draft">Review unsaved edits</button>
                        <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" id="cnmBpDiscardRecoveryBtn" data-bp-action="discard-recovery-draft">Discard unsaved edits</button>
                    </div>
                </div>

                <!-- Concurrent Modification (HTTP 409) Banner -->
                <div class="cnm-bp-banner cnm-bp-banner--conflict" id="cnmBpConflictBanner" role="alert" hidden>
                    <div class="cnm-bp-banner__body">
                        <p class="cnm-bp-banner__title">Concurrent change detected — overwrite prevented</p>
                        <p class="cnm-bp-banner__desc" id="cnmBpConflictDesc">Your Blueprint was updated in another tab or session. Reload the latest saved plan before applying changes.</p>
                    </div>
                    <div class="cnm-bp-banner__actions">
                        <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpReloadLatestBtn" data-bp-action="reload-latest-state">Reload latest saved plan</button>
                    </div>
                </div>

                <!-- Upstream Assessment / Availability Change Banner (Never Mutates on Load) -->
                <div class="cnm-bp-banner cnm-bp-banner--upstream" id="cnmBpUpstreamBanner" <?php echo ($canEdit && !empty($upstreamChanges['has_changes'])) ? '' : 'hidden'; ?>>
                    <div class="cnm-bp-banner__body">
                        <p class="cnm-bp-banner__title">Assessment or availability updated</p>
                        <p class="cnm-bp-banner__desc" id="cnmBpUpstreamDesc"><?php echo esc_html((string) ($upstreamChanges['summary'] ?? '')); ?></p>
                    </div>
                    <div class="cnm-bp-banner__actions">
                        <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpReviewUpstreamBtn" data-bp-action="open-upstream-preview">
                            Review proposed changes &rarr;
                        </button>
                    </div>
                </div>

                <?php require __DIR__ . '/partials/blueprint-desktop.php'; ?>

                <?php require __DIR__ . '/partials/blueprint-mobile.php'; ?>

                <?php require __DIR__ . '/partials/blueprint-modals.php'; ?>

                <script id="cnmBpInitialStateJson" type="application/json"><?php echo wp_json_encode($blueprint, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?></script>
                <?php cnm_enqueue_print_script('js/refocus-blueprint.js', 'cnm-refocus-blueprint', [], true); ?>
                <?php cnm_enqueue_print_script('js/refocus-pages.js', 'cnm-refocus-pages', [], true); ?>
            <?php endif; ?>

        </main>
    </div>
</div>
</body>
</html>
