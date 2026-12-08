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
    <style>
        .cnm-refocus-theme {
            --rh-bg: var(--cnm-refocus-bg);
            --rh-rail-bg: var(--cnm-refocus-sidebar-bg);
            --rh-card: var(--cnm-refocus-card-bg);
            --rh-card-elev: var(--cnm-refocus-surface-raised);
            --rh-inset: var(--cnm-refocus-surface-raised);
            --rh-border: var(--cnm-refocus-border);
            --rh-border-strong: var(--cnm-refocus-border-strong);
            --rh-text: var(--cnm-refocus-text-primary);
            --rh-muted: var(--cnm-refocus-text-secondary);
            --rh-subtle: var(--cnm-refocus-text-subtle);
            --rh-gold: var(--cnm-refocus-gold);
            --rh-gold-hover: var(--cnm-refocus-gold-hover);
            --rh-gold-ink: var(--cnm-refocus-gold-ink);
            --rh-gold-soft: var(--cnm-refocus-gold-soft);
            --rh-gold-border: var(--cnm-refocus-gold-border);
            --rh-font: var(--cnm-refocus-font-sans);
            --rh-radius-lg: var(--cnm-refocus-radius-card, 14px);
            --rh-radius-md: 14px;
            --rh-radius-sm: 8px;
        }

        .cnm-refocus-theme *,
        .cnm-refocus-theme *::before,
        .cnm-refocus-theme *::after {
            box-sizing: border-box;
        }

        .cnm-refocus-theme [hidden] {
            display: none !important;
        }

        html {
            margin: 0;
            padding: 0;
            background: #070E1B;
            overflow-x: clip;
        }

        body.cnm-refocus-theme {
            margin: 0;
            padding: 0;
            background: var(--rh-bg);
            color: var(--rh-text);
            font-family: var(--rh-font);
            font-size: 16px;
            line-height: 1.5;
            overflow-x: clip;
        }

        .cnm-rh-skip-link {
            position: absolute;
            left: -9999px;
            top: 8px;
            z-index: 2000;
            background: var(--rh-gold);
            color: var(--rh-gold-ink);
            padding: 12px 18px;
            border-radius: var(--rh-radius-sm);
            font-weight: 700;
            font-size: 15px;
            text-decoration: none;
            min-height: 44px;
        }
        .cnm-rh-skip-link:focus {
            left: 12px;
        }

        .cnm-refocus-theme :focus-visible {
            outline: 2px solid var(--rh-gold);
            outline-offset: 2px;
        }

        .cnm-rh-shell {
            display: flex;
            min-height: 100vh;
            width: 100%;
            max-width: 100%;
            background: var(--rh-bg);
        }

        /* Program Navigation Rail */
        .cnm-rh-rail {
            width: 248px;
            flex-shrink: 0;
            background: var(--rh-rail-bg);
            border-right: 1px solid var(--rh-border);
            display: flex;
            flex-direction: column;
            padding: 16px 14px 14px;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
        }

        .cnm-rh-rail-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 0 8px 12px;
            margin-bottom: 6px;
            border-bottom: 1px solid var(--rh-border);
        }

        .cnm-rh-brand {
            display: inline-flex;
            flex-direction: column;
            text-decoration: none;
            min-height: 44px;
            justify-content: center;
        }
        .cnm-rh-brand-mark {
            color: var(--rh-gold);
            font-size: 25px;
            font-weight: 800;
            letter-spacing: 0.03em;
            line-height: 1.05;
        }
        .cnm-rh-brand-sub {
            color: var(--rh-muted);
            font-size: 12.5px;
            font-weight: 600;
            letter-spacing: 0.1em;
            margin-top: 4px;
            line-height: 1.2;
        }

        .cnm-rh-drawer-close {
            display: none;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-card);
            color: var(--rh-text);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .cnm-rh-back-workspace {
            display: flex;
            align-items: center;
            gap: 11px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            color: var(--rh-muted);
            text-decoration: none;
            font-size: 14.5px;
            font-weight: 500;
            margin: 2px 0;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .cnm-rh-back-workspace:hover {
            background: var(--rh-card);
            color: var(--rh-text);
        }

        .cnm-rh-overview-wrap {
            padding-bottom: 10px;
            margin-bottom: 10px;
            border-bottom: 1px solid var(--rh-border);
        }

        .cnm-rh-nav-link {
            display: flex;
            align-items: center;
            gap: 11px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid transparent;
            color: var(--rh-text);
            text-decoration: none;
            font-size: 14.5px;
            font-weight: 500;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }
        .cnm-rh-nav-link svg {
            color: var(--rh-muted);
            flex-shrink: 0;
        }
        .cnm-rh-nav-link:hover {
            background: var(--rh-card);
            border-color: var(--rh-border);
        }
        .cnm-rh-nav-link.is-active,
        .cnm-rh-nav-link[aria-current="page"] {
            background: rgba(242, 184, 75, 0.12) !important;
            border-color: rgba(242, 184, 75, 0.25) !important;
            border-left: 3px solid #F2B84B !important;
            box-shadow: none !important;
            color: #F2B84B !important;
            font-weight: 700 !important;
        }
        .cnm-rh-nav-link.is-active svg,
        .cnm-rh-nav-link[aria-current="page"] svg {
            color: #F2B84B !important;
        }

        .cnm-rh-nav-disabled {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            color: var(--rh-subtle);
            font-size: 14px;
        }
        .cnm-rh-nav-disabled-left {
            display: inline-flex;
            align-items: center;
            gap: 11px;
        }

        .cnm-rh-nav-groups {
            display: flex;
            flex-direction: column;
            gap: 12px;
            flex: 1;
        }
        .cnm-rh-nav-group {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .cnm-rh-nav-group + .cnm-rh-nav-group {
            padding-top: 10px;
            border-top: 1px solid rgba(43, 59, 82, 0.65);
        }
        .cnm-rh-nav-heading {
            padding: 0 12px 4px;
            color: var(--rh-muted);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .cnm-rh-rail-footer {
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid var(--rh-border);
        }
        .cnm-rh-workspace-footer-link {
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 44px;
            padding: 6px 10px;
            border-radius: var(--rh-radius-sm);
            color: var(--rh-muted);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
        }
        .cnm-rh-workspace-footer-link:hover {
            background: var(--rh-card);
            color: var(--rh-text);
        }
        .cnm-rh-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: var(--rh-card-elev);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            flex-shrink: 0;
        }
        .cnm-rh-backdrop {
            display: none;
        }

        /* Main Column & Mobile Header */
        .cnm-rh-main-wrap {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }

        .cnm-rh-mobile-topbar {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 14px;
            background: var(--rh-rail-bg);
            border-bottom: 1px solid var(--rh-border);
            position: sticky;
            top: 0;
            z-index: 40;
        }
        .cnm-rh-mobile-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .cnm-rh-menu-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            min-width: 44px;
            padding: 8px 10px;
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-sm);
            color: var(--rh-text);
            cursor: pointer;
        }
        .cnm-rh-mobile-brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            min-height: 44px;
        }
        .cnm-rh-mobile-brand-mark {
            color: var(--rh-gold);
            font-size: 21px;
            font-weight: 800;
            letter-spacing: 0.03em;
        }
        .cnm-rh-mobile-initials {
            color: #38BDF8;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .cnm-rh-mobile-avatar-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 44px;
            padding: 0 10px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            color: var(--rh-muted);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }

        /* Blueprint Main Container */
        .cnm-bp-main {
            width: 100%;
            max-width: 1220px;
            margin: 0 auto;
            padding: 24px 28px 56px;
        }

        .cnm-bp-breadcrumb {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 14px;
            margin-bottom: 6px;
        }
        .cnm-bp-breadcrumb a {
            color: #60A5FA;
            font-weight: 600;
            text-decoration: none;
            letter-spacing: 0.04em;
        }
        .cnm-bp-breadcrumb a:hover {
            text-decoration: underline;
        }
        .cnm-bp-breadcrumb span {
            color: var(--rh-muted);
        }

        .cnm-bp-hero-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 18px;
        }
        .cnm-bp-hero-title {
            margin: 0;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.2;
            color: var(--rh-text);
        }
        .cnm-bp-hero-subtitle {
            margin: 6px 0 0;
            font-size: 18px;
            font-weight: 400;
            color: var(--rh-muted);
        }

        /* Buttons & Interactive Controls (>= 44px touch targets) */
        .cnm-bp-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 18px;
            border-radius: 8px;
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-card);
            color: var(--rh-text);
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .cnm-bp-btn:hover:not(:disabled) {
            background: var(--rh-card-elev);
            border-color: #4F688B;
        }
        .cnm-bp-btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }
        .cnm-bp-btn--gold {
            background: var(--rh-gold);
            border-color: var(--rh-gold);
            color: var(--rh-gold-ink);
            font-weight: 700;
        }
        .cnm-bp-btn--gold:hover:not(:disabled) {
            background: var(--rh-gold-hover);
            border-color: var(--rh-gold-hover);
        }
        .cnm-bp-btn--danger {
            background: #F87171;
            border-color: #FCA5A5;
            color: #140707;
            font-weight: 700;
        }
        .cnm-bp-btn--ghost {
            background: transparent;
            border-color: var(--rh-border);
            color: var(--rh-muted);
        }
        .cnm-bp-btn--full {
            width: 100%;
            min-height: 48px;
        }

        .cnm-bp-link-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 44px;
            padding: 4px 2px;
            background: none;
            border: 0;
            color: #60A5FA;
            font-size: 14.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .cnm-bp-link-action:hover {
            color: #93C5FD;
            text-decoration: underline;
        }
        .cnm-bp-link-action--gold {
            color: var(--rh-gold);
        }
        .cnm-bp-link-action--gold:hover {
            color: var(--rh-gold-hover);
        }

        .cnm-bp-readonly-badge {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 8px 14px;
            border-radius: 10px;
            background: var(--rh-card);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 600;
        }

        /* Alert / Recovery / Upstream / Toast Banners */
        .cnm-bp-banner {
            margin-bottom: 16px;
            padding: 14px 18px;
            border-radius: 12px;
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-card);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .cnm-bp-banner--recovery {
            background: rgba(248, 113, 113, 0.13);
            border-color: rgba(248, 113, 113, 0.55);
        }
        .cnm-bp-banner--conflict {
            background: rgba(242, 184, 75, 0.14);
            border-color: rgba(242, 184, 75, 0.6);
        }
        .cnm-bp-banner--upstream {
            background: rgba(56, 189, 248, 0.11);
            border-color: rgba(56, 189, 248, 0.44);
        }
        .cnm-bp-banner--success {
            background: rgba(74, 222, 128, 0.13);
            border-color: rgba(74, 222, 128, 0.45);
        }
        .cnm-bp-banner__body {
            flex: 1 1 320px;
            min-width: 0;
        }
        .cnm-bp-banner__title {
            font-size: 15px;
            font-weight: 700;
            color: var(--rh-text);
            margin: 0 0 3px;
        }
        .cnm-bp-banner--recovery .cnm-bp-banner__title {
            color: #FECACA;
        }
        .cnm-bp-banner--conflict .cnm-bp-banner__title {
            color: #FDE68A;
        }
        .cnm-bp-banner__desc {
            margin: 0;
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-bp-banner__actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        /* Shared Card Surface */
        .cnm-bp-card {
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-lg);
            padding: 20px 22px;
        }

        /* Goal & Horizon Split Card */
        .cnm-bp-goal-card {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(290px, 1fr);
            gap: 22px;
            align-items: center;
        }
        .cnm-bp-eyebrow {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #7DD3FC;
            margin-bottom: 6px;
        }
        .cnm-bp-goal-text {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            line-height: 1.38;
            color: var(--rh-text);
            overflow-wrap: break-word;
        }
        .cnm-bp-horizon-callout {
            margin-top: 10px;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 11px;
            border-radius: 8px;
            background: rgba(242, 184, 75, 0.13);
            border: 1px solid rgba(242, 184, 75, 0.42);
            color: #FDE68A;
            font-size: 13px;
            font-weight: 600;
        }
        .cnm-bp-goal-meta {
            padding-left: 22px;
            border-left: 1px solid rgba(43, 59, 82, 0.8);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .cnm-bp-dates-line {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 14px;
            font-weight: 500;
            color: var(--rh-text);
        }
        .cnm-bp-dates-line svg {
            color: var(--rh-muted);
            flex-shrink: 0;
        }

        /* Plan Status Pill */
        .cnm-bp-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid rgba(242, 184, 75, 0.55);
            background: rgba(242, 184, 75, 0.11);
            color: var(--rh-gold);
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            align-self: flex-start;
            text-align: left;
        }
        .cnm-bp-status-pill:hover {
            background: rgba(242, 184, 75, 0.18);
        }
        .cnm-bp-status-pill--established {
            border-color: rgba(74, 222, 128, 0.45);
            background: rgba(74, 222, 128, 0.12);
            color: #86EFAC;
            cursor: default;
        }
        .cnm-bp-status-pill--static {
            cursor: default;
        }
        .cnm-bp-status-explain {
            margin: 0;
            font-size: 13px;
            line-height: 1.45;
            color: var(--rh-muted);
        }
        .cnm-bp-status-subactions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .cnm-bp-review-line {
            margin: 8px 2px 14px;
            text-align: right;
            font-size: 13.5px;
            color: var(--rh-muted);
        }

        /* Desktop 2-Column Main Grid */
        .cnm-bp-desktop-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.82fr) minmax(295px, 1fr);
            gap: 20px;
            align-items: start;
        }
        .cnm-bp-col-left,
        .cnm-bp-col-right {
            display: flex;
            flex-direction: column;
            gap: 18px;
            min-width: 0;
        }

        .cnm-bp-section-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }
        .cnm-bp-section-title {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-bp-section-note {
            font-size: 13.5px;
            color: var(--rh-muted);
        }

        /* 3-Phase Horizontal Roadmap */
        .cnm-bp-phases-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) auto minmax(0, 1fr);
            gap: 8px;
            align-items: stretch;
        }
        .cnm-bp-phase-arrow {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #60A5FA;
            font-size: 18px;
            padding: 0 1px;
        }
        .cnm-bp-phase-card {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            border-radius: 12px;
            padding: 15px 15px 12px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-width: 0;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .cnm-bp-phase-card.is-selected {
            border: 1.5px solid var(--rh-gold);
            box-shadow: 0 0 0 1px rgba(242, 184, 75, 0.18);
            background: linear-gradient(180deg, rgba(242, 184, 75, 0.06) 0%, var(--rh-inset) 100%);
        }
        .cnm-bp-phase-top {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding-bottom: 11px;
            border-bottom: 1px solid rgba(43, 59, 82, 0.78);
        }
        .cnm-bp-phase-num {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: rgba(56, 189, 248, 0.14);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: var(--rh-text);
            font-size: 14px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .cnm-bp-phase-card.is-selected .cnm-bp-phase-num,
        .cnm-bp-phase-num--gold {
            background: rgba(242, 184, 75, 0.22);
            border-color: rgba(242, 184, 75, 0.6);
            color: #FDE68A;
        }
        .cnm-bp-phase-title {
            margin: 0;
            font-size: 13.5px;
            font-weight: 800;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: var(--rh-text);
            line-height: 1.28;
        }
        .cnm-bp-phase-days {
            margin-top: 4px;
            font-size: 13px;
            color: var(--rh-muted);
            line-height: 1.35;
        }
        .cnm-bp-phase-summary {
            margin: 11px 0 10px;
            font-size: 13.5px;
            line-height: 1.45;
            color: var(--rh-muted);
            flex: 1;
        }
        .cnm-bp-phase-card.is-selected .cnm-bp-phase-summary {
            color: var(--rh-text);
        }
        .cnm-bp-phase-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        /* Current Priorities List */
        .cnm-bp-prio-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .cnm-bp-prio-row {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            border-radius: 12px;
            padding: 13px 16px;
            display: grid;
            grid-template-columns: auto minmax(0, 1.35fr) minmax(175px, 0.95fr);
            gap: 14px;
            align-items: center;
        }
        .cnm-bp-prio-subj-col {
            display: flex;
            align-items: center;
            gap: 11px;
        }
        .cnm-bp-subj-tile {
            width: 44px;
            height: 44px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border: 1px solid var(--rh-border);
            background: var(--rh-card);
            color: var(--rh-text);
        }
        .cnm-bp-subj-label {
            font-size: 13.5px;
            font-weight: 700;
            min-width: 72px;
        }
        .cnm-bp-subj--physics .cnm-bp-subj-tile {
            background: var(--cnm-refocus-subject-physics-soft);
            border-color: var(--cnm-refocus-subject-physics-border);
            color: var(--cnm-refocus-subject-physics);
        }
        .cnm-bp-subj--physics .cnm-bp-subj-label { color: var(--cnm-refocus-subject-physics); }

        .cnm-bp-subj--chemistry .cnm-bp-subj-tile {
            background: var(--cnm-refocus-subject-chemistry-soft);
            border-color: var(--cnm-refocus-subject-chemistry-border);
            color: var(--cnm-refocus-subject-chemistry);
        }
        .cnm-bp-subj--chemistry .cnm-bp-subj-label { color: var(--cnm-refocus-subject-chemistry); }

        .cnm-bp-subj--mathematics .cnm-bp-subj-tile {
            background: var(--cnm-refocus-subject-mathematics-soft);
            border-color: var(--cnm-refocus-subject-mathematics-border);
            color: var(--cnm-refocus-subject-mathematics);
        }
        .cnm-bp-subj--mathematics .cnm-bp-subj-label { color: var(--cnm-refocus-subject-mathematics); }

        .cnm-bp-subj--biology .cnm-bp-subj-tile {
            background: var(--cnm-refocus-subject-biology-soft);
            border-color: var(--cnm-refocus-subject-biology-border);
            color: var(--cnm-refocus-subject-biology);
        }
        .cnm-bp-subj--biology .cnm-bp-subj-label { color: var(--cnm-refocus-subject-biology); }

        .cnm-bp-prio-main {
            min-width: 0;
        }
        .cnm-bp-prio-topic {
            margin: 0;
            font-size: 16.5px;
            font-weight: 700;
            color: var(--rh-text);
            line-height: 1.3;
            overflow-wrap: break-word;
        }
        .cnm-bp-prio-work {
            margin-top: 3px;
            font-size: 13.5px;
            color: var(--rh-muted);
        }
        .cnm-bp-rating-val {
            font-weight: 800;
            color: var(--rh-gold);
        }
        .cnm-bp-rating-val--c { color: #FBBF24; }
        .cnm-bp-rating-val--b { color: var(--rh-gold); }
        .cnm-bp-rating-val--a { color: #4ADE80; }
        .cnm-bp-rating-val--na { color: #FDE68A; }
        .cnm-bp-rating-val--unrated { color: var(--rh-subtle); }

        .cnm-bp-prio-link-row {
            margin-top: 4px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .cnm-bp-lesson-link {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 4px 0;
            color: #7DD3FC;
            font-size: 13.5px;
            font-weight: 600;
            text-decoration: none;
        }
        .cnm-bp-lesson-link:hover {
            text-decoration: underline;
            color: #BAE6FD;
        }
        .cnm-bp-lesson-gap {
            font-size: 12.5px;
            color: var(--rh-subtle);
        }
        .cnm-bp-prio-reason {
            padding-left: 14px;
            border-left: 1px solid rgba(43, 59, 82, 0.78);
            font-size: 13.5px;
            line-height: 1.45;
            color: var(--rh-muted);
            overflow-wrap: break-word;
        }
        .cnm-bp-assumption-footnote {
            margin: 12px 0 0;
            font-size: 12.5px;
            color: var(--rh-subtle);
            line-height: 1.45;
        }

        /* Next Milestone Card */
        .cnm-bp-ms-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 14px;
        }
        .cnm-bp-ms-head-left {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            min-width: 0;
        }
        .cnm-bp-ms-target-icon {
            color: var(--rh-gold);
            flex-shrink: 0;
            margin-top: 2px;
        }
        .cnm-bp-ms-eyebrow {
            font-size: 14px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-bp-ms-title {
            margin: 2px 0 5px;
            font-size: 19px;
            font-weight: 700;
            color: var(--rh-text);
            line-height: 1.3;
        }
        .cnm-bp-ms-date {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13.5px;
            color: var(--rh-muted);
        }
        .cnm-bp-ms-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: var(--rh-muted);
        }
        .cnm-bp-crit-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .cnm-bp-crit-row {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            border-radius: 10px;
            padding: 12px 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .cnm-bp-crit-left {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            min-width: 0;
            flex: 1;
        }
        .cnm-bp-crit-icon {
            color: var(--rh-muted);
            flex-shrink: 0;
            margin-top: 2px;
        }
        .cnm-bp-crit-icon--verified {
            color: #4ADE80;
        }
        .cnm-bp-crit-text {
            font-size: 15px;
            font-weight: 500;
            color: var(--rh-text);
            line-height: 1.4;
            overflow-wrap: break-word;
        }
        .cnm-bp-crit-source {
            margin-top: 2px;
            font-size: 12.5px;
            color: var(--rh-subtle);
        }
        .cnm-bp-crit-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 14px;
            border-radius: 8px;
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-card);
            color: var(--rh-muted);
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .cnm-bp-crit-pill--verified {
            border-color: rgba(74, 222, 128, 0.45);
            background: rgba(74, 222, 128, 0.13);
            color: #86EFAC;
        }
        .cnm-bp-crit-pill--self {
            border-color: rgba(56, 189, 248, 0.42);
            background: rgba(56, 189, 248, 0.11);
            color: #BAE6FD;
        }
        .cnm-bp-crit-pill--assisted {
            border-color: rgba(242, 184, 75, 0.45);
            background: rgba(242, 184, 75, 0.12);
            color: #FDE68A;
        }

        /* Right Column: Capacity Card, Mentor Guidance & Plan This Week */
        .cnm-bp-cap-numbers {
            margin: 10px 0 6px;
            display: flex;
            align-items: baseline;
            flex-wrap: wrap;
            gap: 6px;
            font-size: 16px;
            color: var(--rh-muted);
        }
        .cnm-bp-cap-committed {
            font-size: 34px;
            font-weight: 800;
            color: var(--rh-gold);
            line-height: 1;
        }
        .cnm-bp-cap-available {
            font-size: 27px;
            font-weight: 800;
            color: var(--rh-text);
            line-height: 1;
        }
        .cnm-bp-cap-buffer {
            margin: 0 0 12px;
            font-size: 14.5px;
            color: var(--rh-text);
        }
        .cnm-bp-cap-buffer strong {
            color: var(--rh-gold);
        }
        .cnm-bp-cap-buffer--over {
            color: #FCA5A5;
        }
        .cnm-bp-meter-track {
            width: 100%;
            height: 10px;
            border-radius: 999px;
            background: #0A1324;
            border: 1px solid var(--rh-border);
            overflow: hidden;
            display: flex;
        }
        .cnm-bp-meter-fill {
            height: 100%;
            background: var(--rh-gold);
            transition: width 0.2s ease;
        }
        .cnm-bp-meter-fill--over {
            background: #F87171;
        }
        .cnm-bp-meter-buffer {
            height: 100%;
            background: rgba(148, 163, 184, 0.28);
        }
        .cnm-bp-meter-caption {
            margin: 7px 0 12px;
            font-size: 12.5px;
            line-height: 1.42;
            color: var(--rh-muted);
        }
        .cnm-bp-recorded-box {
            padding: 10px 12px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            margin-bottom: 10px;
        }
        .cnm-bp-recorded-eyebrow {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--rh-subtle);
            margin-bottom: 3px;
        }
        .cnm-bp-recorded-text {
            margin: 0;
            font-size: 13px;
            line-height: 1.42;
            color: var(--rh-text);
        }
        .cnm-bp-cap-source {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            color: var(--rh-muted);
            margin-bottom: 6px;
        }

        /* Mentor Guidance Card */
        .cnm-bp-mentor-layout {
            display: flex;
            align-items: flex-start;
            gap: 13px;
            margin-top: 10px;
        }
        .cnm-bp-mentor-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #FED7AA;
            color: #17120A;
            font-size: 15px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .cnm-bp-mentor-avatar--unassigned {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-muted);
        }
        .cnm-bp-mentor-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-muted);
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 7px;
        }
        .cnm-bp-mentor-text {
            margin: 0 0 6px;
            font-size: 14px;
            line-height: 1.48;
            color: var(--rh-muted);
        }

        /* Planning Action Card */
        .cnm-bp-plan-cta-title {
            margin: 0 0 12px;
            font-size: 16px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-bp-plan-cta-note {
            margin: 10px 0 4px;
            font-size: 13.5px;
            color: var(--rh-muted);
        }

        /* Mobile Prioritised Flow (Hidden on Desktop >= 860px) */
        .cnm-bp-mobile-view {
            display: none;
            flex-direction: column;
            gap: 14px;
        }
        .cnm-bp-mob-goal-summary {
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: 12px;
            padding: 13px 15px;
        }
        .cnm-bp-mob-goal-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 15px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-bp-mob-goal-expanded {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--rh-border);
            font-size: 14px;
            color: var(--rh-muted);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .cnm-bp-mob-review-line {
            font-size: 13px;
            color: var(--rh-muted);
            margin: 0;
        }
        .cnm-bp-mob-phase-card {
            background: var(--rh-card);
            border: 1.5px solid var(--rh-gold);
            border-radius: 13px;
            padding: 15px;
        }
        .cnm-bp-mob-phase-inner {
            margin-top: 8px;
            padding: 13px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
        }
        /* Mobile Stacked Milestone Criterion Above Status (Verified at 390px) */
        .cnm-bp-mob-crit-card {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            border-radius: 11px;
            padding: 13px 14px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 10px;
        }
        .cnm-bp-mob-crit-top {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            width: 100%;
        }
        .cnm-bp-mob-crit-status-wrap {
            padding-left: 31px;
            width: 100%;
        }

        /* Mobile Collapsible <details> Accordions */
        .cnm-bp-mob-acc {
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: 12px;
            overflow: hidden;
        }
        .cnm-bp-mob-acc > summary {
            list-style: none;
            min-height: 48px;
            padding: 12px 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 15px;
            font-weight: 600;
            color: var(--rh-text);
            cursor: pointer;
        }
        .cnm-bp-mob-acc > summary::-webkit-details-marker {
            display: none;
        }
        .cnm-bp-mob-acc-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .cnm-bp-mob-acc-left svg {
            color: var(--rh-muted);
            flex-shrink: 0;
        }
        .cnm-bp-mob-acc-chev {
            color: var(--rh-muted);
            transition: transform 0.16s ease;
            flex-shrink: 0;
        }
        .cnm-bp-mob-acc[open] .cnm-bp-mob-acc-chev {
            transform: rotate(180deg);
        }
        .cnm-bp-mob-acc-body {
            padding: 0 15px 15px;
            border-top: 1px solid rgba(43, 59, 82, 0.65);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .cnm-bp-mob-prio-card {
            margin-top: 10px;
            padding: 12px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        /* Modals */
        .cnm-bp-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 220;
            background: rgba(3, 8, 18, 0.82);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            overflow-y: auto;
        }
        .cnm-bp-modal {
            width: min(680px, 100%);
            max-height: calc(100vh - 32px);
            overflow-y: auto;
            background: var(--rh-card);
            border: 1px solid var(--rh-border-strong);
            border-radius: var(--rh-radius-lg);
            box-shadow: 0 24px 64px rgba(2, 6, 15, 0.88);
            padding: 22px 24px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .cnm-bp-modal__head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--rh-border);
        }
        .cnm-bp-modal__title {
            margin: 0;
            font-size: 21px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-bp-modal__sub {
            margin: 4px 0 0;
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-bp-modal__close {
            min-width: 44px;
            min-height: 44px;
            border-radius: 9px;
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-inset);
            color: var(--rh-text);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            flex-shrink: 0;
        }
        .cnm-bp-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .cnm-bp-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .cnm-bp-field--full {
            grid-column: 1 / -1;
        }
        .cnm-bp-field label {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--rh-text);
        }
        .cnm-bp-input,
        .cnm-bp-select,
        .cnm-bp-textarea {
            width: 100%;
            min-height: 44px;
            padding: 10px 12px;
            border-radius: 9px;
            border: 1px solid var(--rh-border-strong);
            background: #0A1324;
            color: var(--rh-text);
            font-size: 15px;
        }
        .cnm-bp-textarea {
            min-height: 76px;
            resize: vertical;
        }
        .cnm-bp-modal__foot {
            padding-top: 12px;
            border-top: 1px solid var(--rh-border);
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
        }
        .cnm-bp-edit-item {
            padding: 12px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .cnm-bp-task-check-row {
            padding: 12px 14px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            display: flex;
            align-items: flex-start;
            gap: 12px;
            min-height: 48px;
            cursor: pointer;
        }
        .cnm-bp-task-check-row input[type="checkbox"] {
            width: 20px;
            height: 20px;
            margin-top: 3px;
            accent-color: #F2B84B;
            flex-shrink: 0;
        }
        .cnm-bp-task-scheduled-tag {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 999px;
            background: rgba(74, 222, 128, 0.14);
            border: 1px solid rgba(74, 222, 128, 0.4);
            color: #86EFAC;
            font-size: 12px;
            font-weight: 700;
        }

        /* Responsive Breakpoints */
        @media (max-width: 1080px) {
            .cnm-bp-desktop-grid {
                grid-template-columns: 1fr;
            }
            .cnm-bp-goal-card {
                grid-template-columns: 1fr;
            }
            .cnm-bp-goal-meta {
                padding-left: 0;
                padding-top: 14px;
                border-left: 0;
                border-top: 1px solid var(--rh-border);
            }
        }

        @media (max-width: 959px) {
            .cnm-rh-mobile-topbar {
                display: flex;
            }
            .cnm-rh-rail {
                position: fixed;
                left: 0;
                top: 0;
                bottom: 0;
                height: 100vh;
                width: min(296px, 86vw);
                z-index: 140;
                transform: translateX(-105%);
                transition: transform 0.22s ease;
                box-shadow: 0 18px 48px rgba(2, 6, 15, 0.82);
            }
            .cnm-rh-rail.is-open {
                transform: translateX(0);
            }
            .cnm-rh-drawer-close {
                display: inline-flex;
            }
            .cnm-rh-backdrop.is-open {
                display: block;
                position: fixed;
                inset: 0;
                background: rgba(3, 8, 18, 0.76);
                z-index: 130;
            }
        }

        @media (max-width: 859px) {
            .cnm-bp-main {
                padding: 16px 14px 44px;
            }
            .cnm-bp-hero-title {
                font-size: 24px;
            }
            .cnm-bp-hero-subtitle {
                font-size: 15.5px;
            }
            .cnm-bp-hero-adjust-desktop,
            .cnm-bp-desktop-view {
                display: none !important;
            }
            .cnm-bp-mobile-view {
                display: flex;
            }
            .cnm-bp-form-grid {
                grid-template-columns: 1fr;
            }
            .cnm-bp-modal {
                padding: 18px 16px;
            }
            .cnm-bp-modal__foot .cnm-bp-btn {
                width: 100%;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body class="cnm-refocus-theme">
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
                    <h1 class="cnm-bp-hero-title" id="cnmBpRestrictedTitle" style="font-size: 28px; margin-bottom: 10px;">
                        REFOCUS Pro Required for 90-Day Blueprint
                    </h1>
                    <p style="margin: 0 0 18px; color: var(--rh-muted); font-size: 16px;">
                        <?php echo esc_html((string) ($page['error_message'] ?? '90-Day Blueprint requires an active REFOCUS program entitlement.')); ?>
                    </p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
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
                    <div class="cnm-bp-eyebrow" style="color: #FCA5A5;">TEMPORARY SERVICE OUTAGE</div>
                    <h1 class="cnm-bp-hero-title" id="cnmBpUnavailableTitle" style="font-size: 28px; margin-bottom: 10px;">
                        90-Day Blueprint is temporarily unavailable.
                    </h1>
                    <p style="margin: 0 0 18px; color: var(--rh-muted); font-size: 16px;">
                        <?php echo esc_html((string) ($page['error_message'] ?? 'We could not load your 90-Day Blueprint right now. Your saved plan and ratings are untouched.')); ?>
                    </p>
                    <div style="display: flex; flex-wrap: wrap; gap: 12px;">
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

                <!-- ========================================================= -->
                <!-- DESKTOP WORKSPACE (>= 860px)                              -->
                <!-- ========================================================= -->
                <div class="cnm-bp-desktop-view" id="cnmBpDesktopRoot">

                    <!-- Goal & Horizon + Plan Status Card -->
                    <section class="cnm-bp-card cnm-bp-goal-card" id="cnmBpDesktopGoalCard" aria-label="Blueprint goal and plan status">
                        <div>
                            <div class="cnm-bp-eyebrow">YOUR GOAL</div>
                            <p class="cnm-bp-goal-text"><?php echo esc_html($goalStatement); ?></p>
                            <?php if ($isConcluded): ?>
                                <div class="cnm-bp-horizon-callout">
                                    <span>Concluded <?php echo esc_html((string) $totalDays); ?>-day window &middot; Elapsed dates never mark work complete automatically.</span>
                                </div>
                            <?php elseif ($isShortened): ?>
                                <div class="cnm-bp-horizon-callout">
                                    <span>Shortened <?php echo esc_html((string) $totalDays); ?>-day plan before target exam (fewer than 90 days remain).</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="cnm-bp-goal-meta">
                            <div class="cnm-bp-dates-line">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                </svg>
                                <span>
                                    <?php echo esc_html($dateRangeLabel . ' · ' . $examPrepLabel); ?>
                                    <?php if (!empty($examDateLabel)): ?>
                                        &middot; <strong><?php echo esc_html((string) $examDateLabel); ?></strong>
                                    <?php endif; ?>
                                </span>
                            </div>

                            <?php echo $renderStatusPill($canEdit); ?>

                            <p class="cnm-bp-status-explain"><?php echo esc_html($statusExplanation); ?></p>

                            <?php if ($canEdit && count($statusActions) > 1): ?>
                                <div class="cnm-bp-status-subactions">
                                    <?php foreach ($statusActions as $act): ?>
                                        <?php if (($act['kind'] ?? '') === 'link' && !empty($act['url'])): ?>
                                            <a class="cnm-bp-link-action" href="<?php echo esc_url((string) $act['url']); ?>"><?php echo esc_html((string) $act['label']); ?></a>
                                        <?php elseif (($act['kind'] ?? '') === 'modal'): ?>
                                            <button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="open-adjust-modal"><?php echo esc_html((string) $act['label']); ?></button>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>

                    <!-- Review Date Line -->
                    <div class="cnm-bp-review-line" id="cnmBpDesktopReviewLine">
                        <?php echo esc_html($reviewSummaryLine); ?>
                    </div>

                    <!-- 2-Column Main Grid -->
                    <div class="cnm-bp-desktop-grid">

                        <!-- Left Column: Three Phases -> Current Priorities -> Next Milestone -->
                        <div class="cnm-bp-col-left">

                            <!-- 1. Three Phases Roadmap -->
                            <section class="cnm-bp-card" id="cnmBpDesktopRoadmapCard" aria-labelledby="cnmBpRoadmapHeading">
                                <div class="cnm-bp-section-head">
                                    <h2 class="cnm-bp-section-title" id="cnmBpRoadmapHeading"><?php echo esc_html($roadmapHeading); ?></h2>
                                    <span class="cnm-bp-section-note"><?php echo esc_html($roadmapNote); ?></span>
                                </div>

                                <div class="cnm-bp-phases-row">
                                    <?php foreach ($phasePlans as $idx => $ph): ?>
                                        <?php
                                        $pNum = (int) ($ph['phase_num'] ?? ($idx + 1));
                                        $isSel = ($pNum === $activePhaseNum);
                                        $pDaysCount = (int) ($ph['days_count'] ?? 0);
                                        ?>
                                        <?php if ($idx > 0): ?>
                                            <div class="cnm-bp-phase-arrow" aria-hidden="true">&rarr;</div>
                                        <?php endif; ?>
                                        <article class="cnm-bp-phase-card<?php echo $isSel ? ' is-selected' : ''; ?>"
                                                 data-phase-card="<?php echo esc_attr((string) $pNum); ?>">
                                            <div>
                                                <div class="cnm-bp-phase-top">
                                                    <span class="cnm-bp-phase-num"><?php echo esc_html((string) ($ph['badge_num'] ?? ('0' . $pNum))); ?></span>
                                                    <div>
                                                        <h3 class="cnm-bp-phase-title"><?php echo esc_html((string) ($ph['title'] ?? '')); ?></h3>
                                                        <div class="cnm-bp-phase-days">
                                                            <?php if ($pDaysCount > 0): ?>
                                                                <div><?php echo esc_html((string) ($ph['days_label'] ?? '')); ?></div>
                                                                <div><?php echo esc_html((string) ($ph['date_range_short'] ?? '')); ?></div>
                                                            <?php else: ?>
                                                                <div>Not needed in <?php echo esc_html((string) $totalDays); ?>-day window</div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                <p class="cnm-bp-phase-summary"><?php echo esc_html((string) ($ph['summary'] ?? '')); ?></p>
                                            </div>
                                            <div class="cnm-bp-phase-actions">
                                                <button type="button"
                                                        class="cnm-bp-link-action cnm-bp-link-action--gold"
                                                        data-bp-action="select-phase"
                                                        data-phase-num="<?php echo esc_attr((string) $pNum); ?>"
                                                        aria-pressed="<?php echo $isSel ? 'true' : 'false'; ?>">
                                                    View phase &rarr;
                                                </button>
                                                <?php if ($canEdit && $pDaysCount > 0): ?>
                                                    <button type="button"
                                                            class="cnm-bp-link-action"
                                                            data-bp-action="open-phase-modal"
                                                            data-phase-num="<?php echo esc_attr((string) $pNum); ?>">
                                                        Edit
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                            <!-- 2. Current Phase Priorities -->
                            <section class="cnm-bp-card" id="cnmBpDesktopPrioritiesCard" aria-labelledby="cnmBpPrioritiesHeading">
                                <div class="cnm-bp-section-head">
                                    <h2 class="cnm-bp-section-title" id="cnmBpPrioritiesHeading">This phase&rsquo;s priorities</h2>
                                    <?php if ($canEdit): ?>
                                        <button type="button"
                                                class="cnm-bp-link-action"
                                                data-bp-action="open-phase-modal"
                                                data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>">
                                            Edit priorities &rarr;
                                        </button>
                                    <?php else: ?>
                                        <span class="cnm-bp-section-note">Phase <?php echo esc_html((string) ($activePhase['badge_num'] ?? '01')); ?> &middot; <?php echo esc_html((string) ($activePhase['days_label'] ?? '')); ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-bp-prio-list">
                                    <?php foreach ($activePrios as $prio): ?>
                                        <?php
                                        $sKey = (string) ($prio['subject_key'] ?? 'general');
                                        $rCode = (string) ($prio['rating'] ?? 'Unrated');
                                        $rClass = match ($rCode) {
                                            'C' => 'cnm-bp-rating-val--c',
                                            'B' => 'cnm-bp-rating-val--b',
                                            'A' => 'cnm-bp-rating-val--a',
                                            'N/A' => 'cnm-bp-rating-val--na',
                                            default => 'cnm-bp-rating-val--unrated',
                                        };
                                        $rNote = !empty($prio['rating_note']) ? ' (' . (string) $prio['rating_note'] . ')' : '';
                                        $linkObj = is_array($prio['learning_link'] ?? null) ? $prio['learning_link'] : [];
                                        ?>
                                        <div class="cnm-bp-prio-row">
                                            <div class="cnm-bp-prio-subj-col cnm-bp-subj--<?php echo esc_attr($sKey); ?>">
                                                <span class="cnm-bp-subj-tile"><?php echo $renderSubjectIcon($sKey); ?></span>
                                                <span class="cnm-bp-subj-label"><?php echo esc_html((string) ($prio['subject'] ?? 'Physics')); ?></span>
                                            </div>
                                            <div class="cnm-bp-prio-main">
                                                <h3 class="cnm-bp-prio-topic"><?php echo esc_html((string) ($prio['display_topic'] ?? ($prio['chapter'] ?? ''))); ?></h3>
                                                <div class="cnm-bp-prio-work">
                                                    <?php echo esc_html((string) ($prio['recommended_work'] ?? '')); ?>
                                                    &middot; Your rating:
                                                    <span class="cnm-bp-rating-val <?php echo esc_attr($rClass); ?>">
                                                        <?php echo esc_html($rCode . $rNote); ?>
                                                    </span>
                                                </div>
                                                <div class="cnm-bp-prio-link-row">
                                                    <?php if (!empty($linkObj['available']) && !empty($linkObj['url'])): ?>
                                                        <a class="cnm-bp-lesson-link" href="<?php echo esc_url((string) $linkObj['url']); ?>">
                                                            <?php echo esc_html((string) ($linkObj['label'] ?? 'Open lesson →')); ?>
                                                        </a>
                                                    <?php elseif (!empty($linkObj['gap_label'])): ?>
                                                        <span class="cnm-bp-lesson-gap"><?php echo esc_html((string) $linkObj['gap_label']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="cnm-bp-prio-reason">
                                                <?php echo esc_html((string) ($prio['reason'] ?? '')); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <p class="cnm-bp-assumption-footnote">
                                    Exam weightage percentages (model v2025.1) are internal planning assumptions, not verified historical exam analysis. Missing prerequisite or teaching schedule information remains unknown.
                                </p>
                            </section>

                            <!-- 3. Next Milestone -->
                            <section class="cnm-bp-card" id="cnmBpDesktopMilestoneCard" aria-labelledby="cnmBpMilestoneHeading">
                                <div class="cnm-bp-ms-head">
                                    <div class="cnm-bp-ms-head-left">
                                        <svg class="cnm-bp-ms-target-icon" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>
                                        </svg>
                                        <div>
                                            <div class="cnm-bp-ms-eyebrow">Next milestone</div>
                                            <h2 class="cnm-bp-ms-title" id="cnmBpMilestoneHeading"><?php echo esc_html((string) ($activeMs['title'] ?? '')); ?></h2>
                                            <div class="cnm-bp-ms-date">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                                </svg>
                                                <span><?php echo esc_html((string) ($activeMs['target_date_label'] ?? '')); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 12px;">
                                        <span class="cnm-bp-ms-note">
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                                            <span>Criteria distinguish self-report vs independent reassessment.</span>
                                        </span>
                                        <?php if ($canEdit): ?>
                                            <button type="button"
                                                    class="cnm-bp-link-action"
                                                    data-bp-action="open-phase-modal"
                                                    data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>"
                                                    data-focus-section="milestone">
                                                Edit milestone &rarr;
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="cnm-bp-crit-list">
                                    <?php foreach ($activeCriteria as $crit): ?>
                                        <?php
                                        $sKey = (string) ($crit['status_key'] ?? 'not_attempted');
                                        $pillCls = 'cnm-bp-crit-pill';
                                        if ($sKey === 'independent_verified') {
                                            $pillCls .= ' cnm-bp-crit-pill--verified';
                                        } elseif ($sKey === 'self_reported_complete') {
                                            $pillCls .= ' cnm-bp-crit-pill--self';
                                        } elseif ($sKey === 'assisted_practice') {
                                            $pillCls .= ' cnm-bp-crit-pill--assisted';
                                        }
                                        ?>
                                        <div class="cnm-bp-crit-row" data-criterion-status="<?php echo esc_attr($sKey); ?>">
                                            <div class="cnm-bp-crit-left">
                                                <?php echo $renderCriterionIcon((string) ($crit['icon_kind'] ?? 'circle_empty')); ?>
                                                <div>
                                                    <div class="cnm-bp-crit-text"><?php echo esc_html((string) ($crit['text'] ?? '')); ?></div>
                                                    <div class="cnm-bp-crit-source"><?php echo esc_html((string) ($crit['evidence_source_label'] ?? '')); ?></div>
                                                </div>
                                            </div>
                                            <span class="<?php echo esc_attr($pillCls); ?>">
                                                <?php echo esc_html((string) ($crit['status_label'] ?? 'Not attempted')); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                        </div>

                        <!-- Right Column: Weekly Commitment -> Mentor Guidance -> Independent Planning Action -->
                        <div class="cnm-bp-col-right">

                            <!-- 1. Capacity ("Your weekly commitment") -->
                            <section class="cnm-bp-card" id="cnmBpDesktopCapacityCard" aria-labelledby="cnmBpCapacityHeading">
                                <h2 class="cnm-bp-section-title" id="cnmBpCapacityHeading"><?php echo esc_html((string) ($capacityCard['heading'] ?? 'Your weekly commitment')); ?></h2>

                                <div class="cnm-bp-cap-numbers">
                                    <span class="cnm-bp-cap-committed"><?php echo esc_html($committedLabel); ?></span>
                                    <span>committed /</span>
                                    <span class="cnm-bp-cap-available"><?php echo esc_html($availableLabel); ?></span>
                                    <?php if ($hasExplicitAvail): ?>
                                        <span>available</span>
                                    <?php endif; ?>
                                </div>

                                <p class="cnm-bp-cap-buffer<?php echo $isOverloaded ? ' cnm-bp-cap-buffer--over' : ''; ?>">
                                    <?php echo esc_html($bufferLine); ?>
                                </p>

                                <div class="cnm-bp-meter-track"
                                     role="img"
                                     aria-label="<?php echo esc_attr($graphicMeasureLabel); ?>">
                                    <div class="cnm-bp-meter-fill<?php echo $isOverloaded ? ' cnm-bp-meter-fill--over' : ''; ?>"
                                         data-committed-bar-pct="<?php echo esc_attr((string) $committedBarPct); ?>"
                                         style="width: <?php echo esc_attr((string) $committedBarPct); ?>%;"></div>
                                    <div class="cnm-bp-meter-buffer"
                                         style="width: <?php echo esc_attr((string) $bufferBarPct); ?>%;"></div>
                                </div>
                                <p class="cnm-bp-meter-caption"><?php echo esc_html($graphicMeasureLabel); ?></p>

                                <div class="cnm-bp-recorded-box">
                                    <div class="cnm-bp-recorded-eyebrow">Recorded execution (separate from planned capacity)</div>
                                    <p class="cnm-bp-recorded-text"><?php echo esc_html($completedSummaryLine); ?></p>
                                </div>

                                <div class="cnm-bp-cap-source">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                                    <span><?php echo esc_html($capSourceLine); ?></span>
                                </div>

                                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 14px;">
                                    <a class="cnm-bp-link-action" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                                        Review commitments &rarr;
                                    </a>
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="open-adjust-modal">
                                            <?php echo $hasExplicitAvail ? 'Edit hours' : 'Set weekly hours &rarr;'; ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </section>

                            <!-- 2. Supporting Mentor Guidance (Stripped for Parent Viewers) -->
                            <?php if ($mentorVisible): ?>
                                <section class="cnm-bp-card" id="cnmBpDesktopMentorCard" aria-labelledby="cnmBpMentorHeading">
                                    <h2 class="cnm-bp-section-title" id="cnmBpMentorHeading"><?php echo esc_html((string) ($mentorGuidance['heading'] ?? 'Mentor guidance')); ?></h2>
                                    <div class="cnm-bp-mentor-layout">
                                        <?php if ($mentorAssigned): ?>
                                            <span class="cnm-bp-mentor-avatar" aria-hidden="true"><?php echo esc_html($mentorInitials); ?></span>
                                        <?php else: ?>
                                            <span class="cnm-bp-mentor-avatar cnm-bp-mentor-avatar--unassigned" aria-hidden="true">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                            </span>
                                        <?php endif; ?>
                                        <div>
                                            <span class="cnm-bp-mentor-badge"><?php echo esc_html($mentorBadge); ?></span>
                                            <p class="cnm-bp-mentor-text"><?php echo esc_html($mentorBody); ?></p>
                                            <?php if (!empty($mentorActionLabel) && !empty($mentorActionUrl)): ?>
                                                <a class="cnm-bp-link-action" href="<?php echo esc_url((string) $mentorActionUrl); ?>">
                                                    <?php echo esc_html((string) $mentorActionLabel); ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </section>
                            <?php endif; ?>

                            <!-- 3. Independent Planning Action Area (Available With or Without Mentor) -->
                            <section class="cnm-bp-card" id="cnmBpDesktopPlanningCard" aria-labelledby="cnmBpPlanningHeading">
                                <h2 class="cnm-bp-plan-cta-title" id="cnmBpPlanningHeading">Turn your roadmap into this week&rsquo;s plan</h2>
                                <?php if ($canEdit): ?>
                                    <button type="button"
                                            class="cnm-bp-btn cnm-bp-btn--gold cnm-bp-btn--full"
                                            id="cnmBpDesktopPlanWeekBtn"
                                            data-bp-action="open-plan-week-modal">
                                        <span>Plan this week</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </button>
                                    <p class="cnm-bp-plan-cta-note">Review suggested work before scheduling.</p>
                                <?php else: ?>
                                    <a class="cnm-bp-btn cnm-bp-btn--full" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                                        <span>View Weekly Planner</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </a>
                                    <p class="cnm-bp-plan-cta-note">Parent view is read-only.</p>
                                <?php endif; ?>
                                <?php if ($canEdit): ?>
                                    <a class="cnm-bp-link-action" href="<?php echo esc_url($weeklyReviewUrl); ?>">
                                        View previous reviews &rarr;
                                    </a>
                                <?php endif; ?>
                            </section>

                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- MOBILE PRIORITISED FLOW (< 860px, Verified at 390px)      -->
                <!-- Priority: Current Phase -> Milestone -> Plan this week    -->
                <!-- ========================================================= -->
                <div class="cnm-bp-mobile-view" id="cnmBpMobileRoot">

                    <!-- Compact Goal & Dates Summary -->
                    <div class="cnm-bp-mob-goal-summary">
                        <div class="cnm-bp-mob-goal-top">
                            <span><?php echo esc_html($goalShortMob); ?></span>
                        </div>
                        <button type="button"
                                class="cnm-bp-link-action"
                                data-bp-action="toggle-mobile-goal"
                                aria-expanded="false">
                            View goal &amp; dates &rarr;
                        </button>
                        <div class="cnm-bp-mob-goal-expanded" id="cnmBpMobileGoalDetails" hidden>
                            <p style="margin: 0; color: var(--rh-text); font-weight: 600;"><?php echo esc_html($goalStatement); ?></p>
                            <div>
                                <?php echo esc_html($dateRangeLabel . ' · ' . $examPrepLabel); ?>
                                <?php if (!empty($examDateLabel)): ?>
                                    &middot; <strong><?php echo esc_html((string) $examDateLabel); ?></strong>
                                <?php endif; ?>
                            </div>
                            <?php if ($isShortened): ?>
                                <div style="color: #FDE68A; font-weight: 600;">Shortened <?php echo esc_html((string) $totalDays); ?>-day plan before exam.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Review Date & Plan Status -->
                    <p class="cnm-bp-mob-review-line"><?php echo esc_html($reviewSummaryLine); ?></p>
                    <div>
                        <?php echo $renderStatusPill($canEdit); ?>
                        <p class="cnm-bp-status-explain" style="margin-top: 8px;"><?php echo esc_html($statusExplanation); ?></p>
                    </div>

                    <!-- 1. CURRENT PHASE -->
                    <section class="cnm-bp-mob-phase-card" aria-label="Current phase">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                            <div class="cnm-bp-eyebrow" style="margin: 0; color: var(--rh-muted);">CURRENT PHASE</div>
                            <?php if ($canEdit): ?>
                                <button type="button"
                                        class="cnm-bp-link-action"
                                        style="min-height: 44px; padding: 0;"
                                        data-bp-action="open-phase-modal"
                                        data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>">
                                    Edit phase
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="cnm-bp-mob-phase-inner">
                            <div style="display: flex; align-items: center; gap: 11px;">
                                <span class="cnm-bp-phase-num cnm-bp-phase-num--gold"><?php echo esc_html((string) ($activePhase['badge_num'] ?? '01')); ?></span>
                                <div>
                                    <h2 style="margin: 0; font-size: 18px; font-weight: 700; color: var(--rh-text);">
                                        <?php echo esc_html((string) ($activePhase['title'] ?? '')); ?>
                                    </h2>
                                    <div style="font-size: 13px; color: var(--rh-muted); margin-top: 2px;">
                                        <?php echo esc_html((string) ($activePhase['date_range_short'] ?? '') . ' · ' . (string) ($activePhase['days_label'] ?? '')); ?>
                                    </div>
                                </div>
                            </div>
                            <p style="margin: 10px 0 0; font-size: 14.5px; color: var(--rh-text); line-height: 1.45;">
                                <?php echo esc_html((string) ($activePhase['summary'] ?? '')); ?>
                            </p>
                        </div>
                    </section>

                    <!-- 2. NEXT MILESTONE (Criterion Stacked Above Status Pill at 390px) -->
                    <section class="cnm-bp-card" style="padding: 16px;" aria-label="Next milestone">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px;">
                            <div class="cnm-bp-eyebrow" style="margin: 0; color: var(--rh-muted);">NEXT MILESTONE</div>
                            <?php if ($canEdit): ?>
                                <button type="button"
                                        class="cnm-bp-link-action"
                                        style="min-height: 44px; padding: 0;"
                                        data-bp-action="open-phase-modal"
                                        data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>"
                                        data-focus-section="milestone">
                                    Edit
                                </button>
                            <?php endif; ?>
                        </div>

                        <div style="display: flex; align-items: flex-start; gap: 11px; margin-bottom: 12px;">
                            <svg class="cnm-bp-ms-target-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>
                            </svg>
                            <div>
                                <h2 style="margin: 0 0 4px; font-size: 17.5px; font-weight: 700; color: var(--rh-text); line-height: 1.32;">
                                    <?php echo esc_html((string) ($activeMs['title'] ?? '')); ?>
                                </h2>
                                <div class="cnm-bp-ms-date">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                    </svg>
                                    <span><?php echo esc_html((string) ($activeMs['target_date_label'] ?? '')); ?></span>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; flex-direction: column; gap: 10px;">
                            <?php foreach ($activeCriteria as $crit): ?>
                                <?php
                                $sKey = (string) ($crit['status_key'] ?? 'not_attempted');
                                $pillCls = 'cnm-bp-crit-pill';
                                if ($sKey === 'independent_verified') {
                                    $pillCls .= ' cnm-bp-crit-pill--verified';
                                } elseif ($sKey === 'self_reported_complete') {
                                    $pillCls .= ' cnm-bp-crit-pill--self';
                                } elseif ($sKey === 'assisted_practice') {
                                    $pillCls .= ' cnm-bp-crit-pill--assisted';
                                }
                                ?>
                                <div class="cnm-bp-mob-crit-card" data-mobile-criterion-card="1">
                                    <div class="cnm-bp-mob-crit-top">
                                        <?php echo $renderCriterionIcon((string) ($crit['icon_kind'] ?? 'circle_empty')); ?>
                                        <div>
                                            <div class="cnm-bp-crit-text"><?php echo esc_html((string) ($crit['text'] ?? '')); ?></div>
                                            <div class="cnm-bp-crit-source"><?php echo esc_html((string) ($crit['evidence_source_label'] ?? '')); ?></div>
                                        </div>
                                    </div>
                                    <div class="cnm-bp-mob-crit-status-wrap">
                                        <span class="<?php echo esc_attr($pillCls); ?>">
                                            <?php echo esc_html((string) ($crit['status_label'] ?? 'Not attempted')); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <!-- 3. Primary Plan This Week Action -->
                    <div>
                        <?php if ($canEdit): ?>
                            <button type="button"
                                    class="cnm-bp-btn cnm-bp-btn--gold cnm-bp-btn--full"
                                    id="cnmBpMobilePlanWeekBtn"
                                    data-bp-action="open-plan-week-modal">
                                <span>Plan this week</span>
                                <span aria-hidden="true">&rarr;</span>
                            </button>
                            <p style="margin: 8px 0 0; text-align: center; font-size: 13.5px; color: var(--rh-muted);">
                                Review suggested work before scheduling.
                            </p>
                        <?php else: ?>
                            <a class="cnm-bp-btn cnm-bp-btn--full" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                                View Weekly Planner &rarr;
                            </a>
                        <?php endif; ?>
                    </div>

                    <!-- 4. Collapsed Supporting Detail Accordions -->
                    <details class="cnm-bp-mob-acc">
                        <summary>
                            <span class="cnm-bp-mob-acc-left">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>
                                <span><?php echo esc_html($roadmapMobileLabel); ?></span>
                            </span>
                            <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
                        </summary>
                        <div class="cnm-bp-mob-acc-body">
                            <?php foreach ($phasePlans as $ph): ?>
                                <?php $pNum = (int) ($ph['phase_num'] ?? 1); ?>
                                <div class="cnm-bp-mob-prio-card">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                        <strong><?php echo esc_html((string) ($ph['badge_num'] ?? '') . ' · ' . (string) ($ph['title'] ?? '')); ?></strong>
                                        <span style="font-size: 12.5px; color: var(--rh-muted);"><?php echo esc_html((string) ($ph['days_label'] ?? '')); ?></span>
                                    </div>
                                    <div style="font-size: 13px; color: var(--rh-muted);"><?php echo esc_html((string) ($ph['date_range_short'] ?? '')); ?></div>
                                    <p style="margin: 4px 0; font-size: 13.5px; color: var(--rh-text);"><?php echo esc_html((string) ($ph['summary'] ?? '')); ?></p>
                                    <div style="display: flex; gap: 12px;">
                                        <button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="select-phase" data-phase-num="<?php echo esc_attr((string) $pNum); ?>">View phase &rarr;</button>
                                        <?php if ($canEdit && (int) ($ph['days_count'] ?? 0) > 0): ?>
                                            <button type="button" class="cnm-bp-link-action" data-bp-action="open-phase-modal" data-phase-num="<?php echo esc_attr((string) $pNum); ?>">Edit</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </details>

                    <details class="cnm-bp-mob-acc">
                        <summary>
                            <span class="cnm-bp-mob-acc-left">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>
                                <span>This phase&rsquo;s priorities &middot; <?php echo esc_html((string) count($activePrios)); ?> <?php echo count($activePrios) === 1 ? 'topic' : 'topics'; ?></span>
                            </span>
                            <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
                        </summary>
                        <div class="cnm-bp-mob-acc-body">
                            <?php foreach ($activePrios as $prio): ?>
                                <?php
                                $sKey = (string) ($prio['subject_key'] ?? 'general');
                                $linkObj = is_array($prio['learning_link'] ?? null) ? $prio['learning_link'] : [];
                                $rNote = !empty($prio['rating_note']) ? ' (' . (string) $prio['rating_note'] . ')' : '';
                                ?>
                                <div class="cnm-bp-mob-prio-card">
                                    <div style="font-size: 12.5px; font-weight: 700;" class="cnm-bp-subj--<?php echo esc_attr($sKey); ?>">
                                        <span class="cnm-bp-subj-label"><?php echo esc_html((string) ($prio['subject'] ?? '')); ?></span>
                                    </div>
                                    <strong style="font-size: 15.5px; color: var(--rh-text);"><?php echo esc_html((string) ($prio['display_topic'] ?? ($prio['chapter'] ?? ''))); ?></strong>
                                    <div style="font-size: 13.5px; color: var(--rh-muted);">
                                        <?php echo esc_html((string) ($prio['recommended_work'] ?? '') . ' · Your rating: ' . (string) ($prio['rating'] ?? 'Unrated') . $rNote); ?>
                                    </div>
                                    <div style="font-size: 13px; color: var(--rh-muted);"><?php echo esc_html((string) ($prio['reason'] ?? '')); ?></div>
                                    <?php if (!empty($linkObj['available']) && !empty($linkObj['url'])): ?>
                                        <a class="cnm-bp-lesson-link" href="<?php echo esc_url((string) $linkObj['url']); ?>"><?php echo esc_html((string) ($linkObj['label'] ?? 'Open lesson →')); ?></a>
                                    <?php elseif (!empty($linkObj['gap_label'])): ?>
                                        <span class="cnm-bp-lesson-gap"><?php echo esc_html((string) $linkObj['gap_label']); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </details>

                    <details class="cnm-bp-mob-acc">
                        <summary>
                            <span class="cnm-bp-mob-acc-left">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                <span>Weekly commitment &middot; <?php echo esc_html($mobCapLabel); ?></span>
                            </span>
                            <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
                        </summary>
                        <div class="cnm-bp-mob-acc-body" style="padding-top: 12px;">
                            <p style="margin: 0; font-size: 14px; color: var(--rh-text);"><?php echo esc_html($bufferLine); ?></p>
                            <div class="cnm-bp-meter-track" role="img" aria-label="<?php echo esc_attr($graphicMeasureLabel); ?>">
                                <div class="cnm-bp-meter-fill<?php echo $isOverloaded ? ' cnm-bp-meter-fill--over' : ''; ?>" style="width: <?php echo esc_attr((string) $committedBarPct); ?>%;"></div>
                                <div class="cnm-bp-meter-buffer" style="width: <?php echo esc_attr((string) $bufferBarPct); ?>%;"></div>
                            </div>
                            <p class="cnm-bp-meter-caption" style="margin: 0;"><?php echo esc_html($graphicMeasureLabel); ?></p>
                            <div class="cnm-bp-recorded-box" style="margin: 0;">
                                <div class="cnm-bp-recorded-eyebrow">Recorded execution (separate from planned capacity)</div>
                                <p class="cnm-bp-recorded-text"><?php echo esc_html($completedSummaryLine); ?></p>
                            </div>
                            <a class="cnm-bp-link-action" href="<?php echo esc_url($weeklyPlannerUrl); ?>">Review commitments &rarr;</a>
                        </div>
                    </details>

                    <?php if ($mentorVisible): ?>
                        <details class="cnm-bp-mob-acc">
                            <summary>
                                <span class="cnm-bp-mob-acc-left">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                    <span>Mentor guidance</span>
                                </span>
                                <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
                            </summary>
                            <div class="cnm-bp-mob-acc-body" style="padding-top: 12px;">
                                <span class="cnm-bp-mentor-badge" style="align-self: flex-start;"><?php echo esc_html($mentorBadge); ?></span>
                                <p class="cnm-bp-mentor-text" style="margin: 0;"><?php echo esc_html($mentorBody); ?></p>
                                <?php if (!empty($mentorActionLabel) && !empty($mentorActionUrl)): ?>
                                    <a class="cnm-bp-link-action" href="<?php echo esc_url((string) $mentorActionUrl); ?>"><?php echo esc_html((string) $mentorActionLabel); ?></a>
                                <?php endif; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <!-- 5. Mobile Bottom Adjust Blueprint Button -->
                    <?php if ($canEdit): ?>
                        <button type="button" class="cnm-bp-btn cnm-bp-btn--full" id="cnmBpMobileAdjustBtn" data-bp-action="open-adjust-modal">
                            <span>Adjust blueprint</span>
                        </button>
                    <?php elseif ($isParentView): ?>
                        <div class="cnm-bp-readonly-badge" style="justify-content: center;">Parent read-only view</div>
                    <?php endif; ?>
                </div>

                <!-- ========================================================= -->
                <!-- MODAL 1: ADJUST BLUEPRINT (Goal, Dates, Exam & Hours)     -->
                <!-- ========================================================= -->
                <div class="cnm-bp-modal-backdrop" id="cnmBpAdjustModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpAdjustModalTitle" hidden>
                    <div class="cnm-bp-modal">
                        <div class="cnm-bp-modal__head">
                            <div>
                                <h2 class="cnm-bp-modal__title" id="cnmBpAdjustModalTitle">Adjust 90-Day Blueprint</h2>
                                <p class="cnm-bp-modal__sub">Set your exam goal, start date, realistic weekly study hours, and next review date.</p>
                            </div>
                            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
                        </div>

                        <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpAdjustModalError" role="alert" hidden>
                            <div class="cnm-bp-banner__body">
                                <p class="cnm-bp-banner__title">Save failed — your edits are preserved as an unsaved recovery draft</p>
                                <p class="cnm-bp-banner__desc" id="cnmBpAdjustModalErrorText"></p>
                            </div>
                        </div>

                        <form id="cnmBpAdjustForm" class="cnm-bp-form-grid" novalidate>
                            <div class="cnm-bp-field cnm-bp-field--full">
                                <label for="cnmBpInputGoal">Your 90-day goal</label>
                                <textarea class="cnm-bp-textarea" id="cnmBpInputGoal" maxlength="260" placeholder="e.g. Strengthen priority concepts and independent problem solving across Physics and Chemistry."></textarea>
                            </div>

                            <div class="cnm-bp-field">
                                <label for="cnmBpInputExam">Target exam</label>
                                <select class="cnm-bp-select" id="cnmBpInputExam">
                                    <option value="JEE">JEE</option>
                                    <option value="NEET">NEET</option>
                                </select>
                            </div>

                            <div class="cnm-bp-field">
                                <label for="cnmBpInputWeeklyHours">Weekly available study hours</label>
                                <input class="cnm-bp-input" type="number" id="cnmBpInputWeeklyHours" min="0" max="98" step="0.5" placeholder="e.g. 15">
                            </div>

                            <div class="cnm-bp-field">
                                <label for="cnmBpInputStartDate">Blueprint start date (Day 1)</label>
                                <input class="cnm-bp-input" type="date" id="cnmBpInputStartDate" required>
                            </div>

                            <div class="cnm-bp-field">
                                <label for="cnmBpInputExamDate">Target exam date (optional)</label>
                                <input class="cnm-bp-input" type="date" id="cnmBpInputExamDate">
                            </div>

                            <div class="cnm-bp-field">
                                <label for="cnmBpInputReviewDate">Next review date</label>
                                <input class="cnm-bp-input" type="date" id="cnmBpInputReviewDate">
                            </div>

                            <div class="cnm-bp-field">
                                <label for="cnmBpInputBufferPct">Catch-up &amp; rest buffer (%)</label>
                                <input class="cnm-bp-input" type="number" id="cnmBpInputBufferPct" min="0" max="50" step="5" value="15">
                            </div>

                            <div class="cnm-bp-field cnm-bp-field--full">
                                <div class="cnm-bp-recorded-box" id="cnmBpHorizonLivePreview" style="margin: 0;">
                                    <div class="cnm-bp-recorded-eyebrow">Calculated Horizon</div>
                                    <p class="cnm-bp-recorded-text" id="cnmBpHorizonLivePreviewText">Day 1 to Day 90 calculated from your chosen start date.</p>
                                </div>
                            </div>
                        </form>

                        <div class="cnm-bp-modal__foot">
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="close-modals">Cancel</button>
                            <button type="button" class="cnm-bp-btn" id="cnmBpPreviewAdjustBtn" data-bp-action="preview-adjust-changes">
                                Preview proposed changes
                            </button>
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpSaveAdjustBtn" data-bp-action="save-adjust-form">
                                Save blueprint
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- MODAL 2: EDIT PHASE PRIORITIES & MILESTONE CRITERIA       -->
                <!-- ========================================================= -->
                <div class="cnm-bp-modal-backdrop" id="cnmBpPhaseModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpPhaseModalTitle" hidden>
                    <div class="cnm-bp-modal">
                        <div class="cnm-bp-modal__head">
                            <div>
                                <h2 class="cnm-bp-modal__title" id="cnmBpPhaseModalTitle">Edit Phase &amp; Milestone</h2>
                                <p class="cnm-bp-modal__sub" id="cnmBpPhaseModalSub">Phases are flexible planning windows — editing priorities preserves your Weekly Planner commitments.</p>
                            </div>
                            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
                        </div>

                        <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpPhaseModalError" role="alert" hidden>
                            <div class="cnm-bp-banner__body">
                                <p class="cnm-bp-banner__title">Save failed — your phase &amp; milestone edits are preserved</p>
                                <p class="cnm-bp-banner__desc" id="cnmBpPhaseModalErrorText"></p>
                            </div>
                        </div>

                        <div class="cnm-bp-form-grid">
                            <div class="cnm-bp-field">
                                <label for="cnmBpPhaseTitleInput">Phase title</label>
                                <input class="cnm-bp-input" type="text" id="cnmBpPhaseTitleInput" maxlength="80">
                            </div>
                            <div class="cnm-bp-field">
                                <label for="cnmBpPhaseSummaryInput">Phase focus summary</label>
                                <input class="cnm-bp-input" type="text" id="cnmBpPhaseSummaryInput" maxlength="200">
                            </div>
                        </div>

                        <div>
                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                                <strong style="font-size: 15px;">Phase priorities</strong>
                            </div>
                            <div id="cnmBpPhasePriosEditor" style="display: flex; flex-direction: column; gap: 10px;"></div>

                            <div style="margin-top: 10px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                                <label for="cnmBpCatalogTopicSelect" style="font-size: 13px; color: var(--rh-muted); width: 100%;">Add topic from syllabus:</label>
                                <select class="cnm-bp-select" id="cnmBpCatalogTopicSelect" style="flex: 1 1 240px;"></select>
                                <button type="button" class="cnm-bp-btn" id="cnmBpAddCatalogTopicBtn" data-bp-action="add-catalog-priority">+ Add topic</button>
                            </div>
                        </div>

                        <div style="padding-top: 12px; border-top: 1px solid var(--rh-border);" id="cnmBpMilestoneEditorSection">
                            <strong style="font-size: 15px; display: block; margin-bottom: 10px;">Phase milestone &amp; completion criteria</strong>
                            <div class="cnm-bp-form-grid" style="margin-bottom: 12px;">
                                <div class="cnm-bp-field">
                                    <label for="cnmBpMsTitleInput">Milestone goal</label>
                                    <input class="cnm-bp-input" type="text" id="cnmBpMsTitleInput" maxlength="140">
                                </div>
                                <div class="cnm-bp-field">
                                    <label for="cnmBpMsDateInput">Target date</label>
                                    <input class="cnm-bp-input" type="date" id="cnmBpMsDateInput">
                                </div>
                            </div>

                            <div id="cnmBpMsCriteriaEditor" style="display: flex; flex-direction: column; gap: 10px;"></div>
                            <div style="margin-top: 10px;">
                                <button type="button" class="cnm-bp-btn" id="cnmBpAddCriterionBtn" data-bp-action="add-milestone-criterion">+ Add criterion</button>
                            </div>
                            <p style="margin: 8px 0 0; font-size: 12.5px; color: var(--rh-subtle);">
                                Completion status is evaluated server-side from Weekly Planner self-reports and independent reassessments. Watching lectures or running timers never automatically marks mastery.
                            </p>
                        </div>

                        <div class="cnm-bp-modal__foot">
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="close-modals">Cancel</button>
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpSavePhaseBtn" data-bp-action="save-phase-form">
                                Save phase &amp; milestone
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- MODAL 3: REVIEW PROPOSED CHANGES (Preview Before Saving)  -->
                <!-- ========================================================= -->
                <div class="cnm-bp-modal-backdrop" id="cnmBpPreviewModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpPreviewModalTitle" hidden>
                    <div class="cnm-bp-modal">
                        <div class="cnm-bp-modal__head">
                            <div>
                                <h2 class="cnm-bp-modal__title" id="cnmBpPreviewModalTitle">Review proposed Blueprint changes</h2>
                                <p class="cnm-bp-modal__sub">Your existing Weekly Planner commitments and completed work remain preserved unless you explicitly change them.</p>
                            </div>
                            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
                        </div>

                        <div id="cnmBpPreviewBody" style="display: flex; flex-direction: column; gap: 12px;"></div>

                        <label class="cnm-bp-task-check-row" style="min-height: 44px;">
                            <input type="checkbox" id="cnmBpResetCustomPhasesCheck">
                            <span style="font-size: 14px; color: var(--rh-text);">
                                Replace my customized phase priorities with fresh recommendations from Rank Snapshot (leave unchecked to preserve custom phase edits).
                            </span>
                        </label>

                        <div class="cnm-bp-modal__foot">
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="close-modals">Keep current saved Blueprint</button>
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpApplyPreviewBtn" data-bp-action="apply-previewed-changes">
                                Apply &amp; save updated Blueprint
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- MODAL 4: PLAN THIS WEEK (Explicit Selection -> Planner)   -->
                <!-- ========================================================= -->
                <div class="cnm-bp-modal-backdrop" id="cnmBpPlanWeekModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpPlanWeekModalTitle" hidden>
                    <div class="cnm-bp-modal">
                        <div class="cnm-bp-modal__head">
                            <div>
                                <h2 class="cnm-bp-modal__title" id="cnmBpPlanWeekModalTitle">Plan this week from your Blueprint</h2>
                                <p class="cnm-bp-modal__sub">Opening this planner never schedules work automatically. Choose the specific tasks you want to add to your Weekly Planner.</p>
                            </div>
                            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
                        </div>

                        <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpPlanWeekError" role="alert" hidden>
                            <div class="cnm-bp-banner__body">
                                <p class="cnm-bp-banner__title">Could not apply tasks right now — your selection is preserved</p>
                                <p class="cnm-bp-banner__desc" id="cnmBpPlanWeekErrorText"></p>
                            </div>
                        </div>

                        <div class="cnm-bp-recorded-box" style="margin: 0;">
                            <div class="cnm-bp-recorded-eyebrow" id="cnmBpPlanWeekPhaseContext">Current Phase Context</div>
                            <p class="cnm-bp-recorded-text" id="cnmBpPlanWeekCapContext"></p>
                        </div>

                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                            <strong style="font-size: 14.5px;" id="cnmBpPlanWeekSelectionCount">Suggested tasks for next 7 days</strong>
                            <div style="display: flex; gap: 10px;">
                                <button type="button" class="cnm-bp-link-action" data-bp-action="select-all-week-tasks">Select unscheduled</button>
                                <button type="button" class="cnm-bp-link-action" data-bp-action="clear-all-week-tasks">Clear selection</button>
                            </div>
                        </div>

                        <div id="cnmBpPlanWeekTaskList" style="display: flex; flex-direction: column; gap: 9px;"></div>

                        <div class="cnm-bp-modal__foot">
                            <a class="cnm-bp-btn" id="cnmBpOpenWeeklyPlannerLink" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                                Open Weekly Planner &rarr;
                            </a>
                            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpApplyWeekTasksBtn" data-bp-action="apply-selected-week-tasks">
                                Apply selected to Weekly Planner
                            </button>
                        </div>
                    </div>
                </div>

                <script id="cnmBpInitialStateJson" type="application/json"><?php echo wp_json_encode($blueprint, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?></script>
                <?php cnm_enqueue_print_script('js/refocus-blueprint.js', 'cnm-refocus-blueprint', [], true); ?>
                <script>
                (function () {
                    'use strict';
                    var hud = document.getElementById('cnmBpHorizonHud');
                    if (!hud) return;
                    var steps = hud.querySelectorAll('[data-bp-horizon-phase]');
                    for (var i = 0; i < steps.length; i++) {
                        steps[i].addEventListener('click', function () {
                            var ph = this.getAttribute('data-bp-horizon-phase');
                            for (var j = 0; j < steps.length; j++) {
                                var active = steps[j] === this;
                                steps[j].classList.toggle('is-current', active);
                                steps[j].setAttribute('aria-pressed', active ? 'true' : 'false');
                            }
                            var targetTab = document.querySelector('[data-bp-action="select-phase"][data-phase-num="' + ph + '"]');
                            if (targetTab && typeof targetTab.click === 'function') {
                                targetTab.click();
                            }
                        });
                    }
                })();
                </script>
            <?php endif; ?>

        </main>
    </div>
</div>
</body>
</html>
