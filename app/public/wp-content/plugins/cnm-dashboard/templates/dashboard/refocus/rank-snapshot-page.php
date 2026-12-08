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
            --rh-gold-text: var(--cnm-refocus-gold);
            --rh-gold-ink: var(--cnm-refocus-gold-ink);
            --rh-gold-soft: var(--cnm-refocus-gold-soft);
            --rh-gold-border: var(--cnm-refocus-gold-border);
            --rh-emerald: var(--cnm-refocus-success);
            --rh-emerald-soft: var(--cnm-refocus-success-soft);
            --rh-emerald-border: var(--cnm-refocus-success-border);
            --rh-attention: var(--cnm-refocus-attention);
            --rh-attention-text: var(--cnm-refocus-attention-text);
            --rh-attention-soft: var(--cnm-refocus-attention-soft);
            --rh-attention-border: var(--cnm-refocus-attention-border);
            --rh-danger: var(--cnm-refocus-danger);
            --rh-danger-text: var(--cnm-refocus-danger-text);
            --rh-danger-soft: var(--cnm-refocus-danger-soft);
            --rh-danger-border: var(--cnm-refocus-danger-border);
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
            background: var(--rh-bg);
            overflow-x: clip;
        }

        body.cnm-refocus-theme {
            margin: 0;
            padding: 0;
            background: var(--rh-bg);
            color: var(--rh-text);
            font-family: var(--rh-font);
            font-size: 16px;
            line-height: 1.55;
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
            padding: 0 8px 11px;
            margin-bottom: 4px;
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
            color: var(--rh-gold-text);
            font-size: 25px;
            font-weight: 800;
            letter-spacing: 0.03em;
            line-height: 1.05;
        }
        .cnm-rh-brand-sub {
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 600;
            letter-spacing: 0.08em;
            margin-top: 4px;
            line-height: 1.25;
        }
        .cnm-rh-brand-prog {
            color: var(--rh-text);
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.12em;
            margin-top: 1px;
            line-height: 1.25;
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
            font-family: var(--rh-font);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .cnm-rh-back-workspace {
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            color: var(--rh-muted);
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
            margin: 2px 0 4px;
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
            gap: 12px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid transparent;
            color: var(--rh-text);
            text-decoration: none;
            font-size: 15px;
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
        .cnm-rh-nav-link:hover svg {
            color: var(--rh-text);
        }
        .cnm-rh-nav-link.is-active,
        .cnm-rh-nav-link[aria-current="page"] {
            background: rgba(242, 184, 75, 0.12) !important;
            border-color: rgba(242, 184, 75, 0.25) !important;
            border-left: 3px solid var(--rh-gold) !important;
            box-shadow: none !important;
            color: var(--rh-gold) !important;
            font-weight: 700 !important;
        }
        .cnm-rh-nav-link.is-active svg,
        .cnm-rh-nav-link[aria-current="page"] svg {
            color: var(--rh-gold) !important;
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
            gap: 12px;
        }

        .cnm-rh-nav-groups {
            display: flex;
            flex-direction: column;
            gap: 10px;
            flex: 1;
        }
        .cnm-rh-nav-group {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .cnm-rh-nav-group + .cnm-rh-nav-group {
            padding-top: 10px;
            border-top: 1px solid rgba(43, 59, 82, 0.72);
        }
        .cnm-rh-nav-heading {
            padding: 0 12px 4px;
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .cnm-rh-rail-footer {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--rh-border);
        }
        .cnm-rh-workspace-footer-link {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 46px;
            padding: 6px 10px;
            border-radius: var(--rh-radius-sm);
            color: var(--rh-muted);
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
        }
        .cnm-rh-workspace-footer-link:hover {
            background: var(--rh-card);
            color: var(--rh-text);
        }
        .cnm-rh-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--rh-card-elev);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 700;
            flex-shrink: 0;
        }

        .cnm-rh-backdrop {
            display: none;
        }

        /* Main Column */
        .cnm-rh-main-wrap {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }

        /* Mobile Top Bar */
        .cnm-rh-mobile-topbar {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px;
            background: var(--rh-rail-bg);
            border-bottom: 1px solid var(--rh-border);
            position: sticky;
            top: 0;
            z-index: 40;
        }
        .cnm-rh-menu-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            min-width: 44px;
            padding: 10px 14px;
            background: var(--rh-card);
            border: 1px solid var(--rh-border-strong);
            border-radius: var(--rh-radius-sm);
            color: var(--rh-text);
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
        .cnm-rh-mobile-brand {
            display: inline-flex;
            align-items: baseline;
            gap: 8px;
            text-decoration: none;
            min-height: 44px;
            align-content: center;
            padding: 8px 4px;
        }
        .cnm-rh-mobile-brand-mark {
            color: var(--rh-gold-text);
            font-size: 20px;
            font-weight: 800;
            line-height: 1.1;
        }
        .cnm-rh-mobile-brand-sub {
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
        }
        .cnm-rh-mobile-avatar-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--rh-card-elev);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-text);
            text-decoration: none;
            font-size: 14px;
            font-weight: 700;
            flex-shrink: 0;
        }

        /* Rank Snapshot Main Container */
        .cnm-rs-main {
            max-width: 1280px;
            width: 100%;
            margin: 0 auto;
            padding: 18px 28px 48px;
        }

        /* Top Breadcrumb + Save Status Row */
        .cnm-rs-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 8px;
        }
        .cnm-rs-breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rs-breadcrumb a {
            color: var(--rh-muted);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            min-width: 44px;
            padding: 6px 8px;
            margin-left: -8px;
            border-radius: 6px;
        }
        .cnm-rs-breadcrumb a:hover {
            color: var(--rh-text);
            text-decoration: underline;
        }
        .cnm-rs-breadcrumb strong {
            color: var(--rh-text);
            font-weight: 600;
        }

        .cnm-rs-top-right {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        /* Global Save Status Pill */
        .cnm-rs-save-pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-height: 44px;
            padding: 6px 14px;
            border-radius: 999px;
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 600;
        }
        .cnm-rs-save-pill__dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: var(--rh-muted);
            flex-shrink: 0;
        }
        .cnm-rs-save-pill--saved {
            background: rgba(74, 222, 128, 0.12);
            border-color: rgba(74, 222, 128, 0.42);
            color: var(--cnm-emerald-text);
        }
        .cnm-rs-save-pill--saved .cnm-rs-save-pill__dot {
            background: var(--cnm-status-success);
        }
        .cnm-rs-save-pill--saving {
            background: var(--rh-gold-soft);
            border-color: var(--rh-gold-border);
            color: var(--cnm-gold-text-strong);
        }
        .cnm-rs-save-pill--saving .cnm-rs-save-pill__dot {
            background: var(--rh-gold);
        }
        .cnm-rs-save-pill--error {
            background: rgba(248, 113, 113, 0.15);
            border-color: rgba(248, 113, 113, 0.55);
            color: var(--cnm-error-soft-text);
        }
        .cnm-rs-save-pill--error .cnm-rs-save-pill__dot {
            background: #F87171;
        }

        .cnm-rs-pill-retry-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            min-width: 68px;
            padding: 6px 14px;
            margin: -4px -8px -4px 4px;
            border-radius: 999px;
            border: 1.5px solid #FCA5A5;
            background: #F87171;
            color: #140707;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        .cnm-rs-pill-retry-btn:hover {
            background: #FCA5A5;
        }

        /* Hero Header */
        .cnm-rs-hero {
            margin-bottom: 18px;
        }
        .cnm-rs-hero h1 {
            margin: 0 0 4px;
            font-size: 28px;
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -0.02em;
            color: var(--rh-gold);
        }
        .cnm-rs-subtitle {
            margin: 0 0 6px;
            font-size: 19px;
            font-weight: 600;
            color: var(--rh-text);
            line-height: 1.35;
        }
        .cnm-rs-helper {
            margin: 0;
            font-size: 16px;
            color: var(--rh-muted);
        }

        /* Buttons */
        .cnm-rs-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 46px;
            min-width: 44px;
            padding: 10px 20px;
            border-radius: var(--rh-radius-sm);
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .cnm-rs-btn--gold {
            background: var(--cnm-gold);
            border: 1.5px solid var(--cnm-gold);
            color: var(--cnm-gold-ink);
        }
        .cnm-rs-btn--gold:hover {
            background: var(--cnm-gold-hover);
            border-color: var(--cnm-gold-hover);
        }
        .cnm-rs-btn--outline {
            background: var(--rh-card-elev);
            border: 1.5px solid var(--rh-gold-border);
            color: var(--rh-gold);
        }
        .cnm-rs-btn--outline:hover {
            background: var(--rh-gold-soft);
            border-color: var(--rh-gold);
        }
        .cnm-rs-btn--secondary {
            background: var(--rh-card-elev);
            border: 1.5px solid var(--rh-border-strong);
            color: var(--rh-text);
        }
        .cnm-rs-btn--secondary:hover {
            background: var(--rh-card-hover);
        }
        .cnm-rs-btn--sm {
            min-height: 44px;
            padding: 8px 16px;
            font-size: 14px;
        }

        /* Desktop Subject Tabs */
        .cnm-rs-subject-tabs {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
            border-bottom: 1px solid var(--rh-border);
            padding-bottom: 10px;
        }
        .cnm-rs-subject-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 46px;
            min-width: 44px;
            padding: 10px 16px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-card);
            border: 1.5px solid var(--rh-border);
            color: var(--rh-muted);
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .cnm-rs-subject-tab:hover {
            background: var(--rh-card-elev);
            color: var(--rh-text);
        }
        .cnm-rs-subject-tab__icon {
            display: inline-flex;
            align-items: center;
        }
        .cnm-rs-subject-tab__count {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            background: var(--rh-inset);
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 700;
        }
        .cnm-rs-subject-tab--physics .cnm-rs-subject-tab__icon { color: var(--cnm-refocus-subject-physics); }
        .cnm-rs-subject-tab--chemistry .cnm-rs-subject-tab__icon { color: var(--cnm-refocus-subject-chemistry); }
        .cnm-rs-subject-tab--mathematics .cnm-rs-subject-tab__icon { color: var(--cnm-refocus-subject-mathematics); }
        .cnm-rs-subject-tab--biology .cnm-rs-subject-tab__icon { color: var(--cnm-refocus-subject-biology); }

        .cnm-rs-subject-tab--physics.is-active {
            background: rgba(56, 189, 248, 0.15);
            border-color: var(--cnm-subject-physics);
            color: var(--rh-text);
            box-shadow: inset 0 -2px 0 var(--cnm-subject-physics);
        }
        .cnm-rs-subject-tab--chemistry.is-active {
            background: rgba(74, 222, 128, 0.15);
            border-color: var(--cnm-subject-chemistry);
            color: var(--rh-text);
            box-shadow: inset 0 -2px 0 var(--cnm-subject-chemistry);
        }
        .cnm-rs-subject-tab--mathematics.is-active {
            background: rgba(192, 132, 252, 0.16);
            border-color: var(--cnm-subject-mathematics);
            color: var(--rh-text);
            box-shadow: inset 0 -2px 0 var(--cnm-subject-mathematics);
        }
        .cnm-rs-subject-tab--biology.is-active {
            background: rgba(52, 211, 153, 0.15);
            border-color: var(--cnm-subject-biology);
            color: var(--rh-text);
            box-shadow: inset 0 -2px 0 var(--cnm-subject-biology);
        }
        .cnm-rs-subject-tab.is-active .cnm-rs-subject-tab__count {
            color: var(--rh-text);
        }

        /* Mobile Subject & Chapter Selectors (Hidden on Desktop) */
        .cnm-rs-mobile-selectors {
            display: none;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 16px;
        }
        .cnm-rs-select-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .cnm-rs-select-label {
            font-size: 14px;
            font-weight: 700;
            color: var(--rh-muted);
        }
        .cnm-rs-select {
            width: 100%;
            min-height: 48px;
            padding: 10px 14px;
            border-radius: var(--rh-radius-sm);
            border: 1.5px solid var(--rh-border-strong);
            background: var(--rh-card);
            color: var(--rh-text);
            font-size: 16px;
            font-weight: 600;
        }

        /* Two-Column Workspace Grid */
        .cnm-rs-workspace {
            display: grid;
            grid-template-columns: 300px minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }

        .cnm-rs-card {
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-lg);
            box-shadow: var(--cnm-refocus-shadow-card);
        }

        /* Left Chapter Rail */
        .cnm-rs-chapter-rail {
            padding: 18px 14px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .cnm-rs-rail-heading {
            margin: 0;
            padding: 0 4px;
            font-size: 18px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-search-wrap {
            position: relative;
        }
        .cnm-rs-search-input {
            width: 100%;
            min-height: 44px;
            padding: 10px 14px 10px 38px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-inset);
            color: var(--rh-text);
            font-size: 15px;
        }
        .cnm-rs-search-input::placeholder {
            color: var(--rh-muted);
        }
        .cnm-rs-search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--rh-muted);
            pointer-events: none;
        }

        .cnm-rs-chapter-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
            max-height: 520px;
            overflow-y: auto;
            padding-right: 4px;
        }
        .cnm-rs-chapter-empty {
            padding: 16px 10px;
            color: var(--rh-muted);
            font-size: 15px;
        }
        .cnm-rs-chapter-item {
            width: 100%;
            flex-shrink: 0;
            min-height: 58px;
            padding: 10px 12px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid transparent;
            background: transparent;
            color: var(--rh-text);
            text-align: left;
            display: flex;
            align-items: center;
            gap: 11px;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .cnm-rs-chapter-item:hover {
            background: var(--rh-inset);
            border-color: var(--rh-border);
        }
        .cnm-rs-chapter-item.is-active {
            background: var(--rh-gold-soft);
            border-color: var(--rh-gold-border);
            box-shadow: inset 3px 0 0 var(--rh-gold);
        }
        .cnm-rs-chapter-item__status-icon {
            display: inline-flex;
            flex-shrink: 0;
        }
        .cnm-rs-chapter-item__body {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .cnm-rs-chapter-item__title {
            font-size: 15px;
            font-weight: 600;
            color: var(--rh-text);
            line-height: 1.35;
            overflow-wrap: break-word;
        }
        .cnm-rs-chapter-item__meta {
            font-size: 14px;
            color: var(--rh-muted);
            line-height: 1.3;
        }
        .cnm-rs-chapter-item--fully_rated .cnm-rs-chapter-item__meta {
            color: var(--cnm-emerald-text);
            font-weight: 600;
        }
        .cnm-rs-chapter-item--partially_rated .cnm-rs-chapter-item__meta {
            color: var(--rh-gold);
            font-weight: 600;
        }
        .cnm-rs-chapter-item__chevron {
            color: var(--rh-muted);
            font-size: 18px;
            font-weight: 700;
            flex-shrink: 0;
        }
        .cnm-rs-chapter-item.is-active .cnm-rs-chapter-item__chevron {
            color: var(--rh-gold);
        }

        /* Assessment Coverage Box (Strictly Concise Counts — No Percentage Graphic) */
        .cnm-rs-coverage-box {
            padding: 14px 12px 12px;
            border-top: 1px solid var(--rh-border);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .cnm-rs-coverage-eyebrow {
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--rh-muted);
        }
        .cnm-rs-coverage-primary {
            font-size: 16px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-coverage-secondary {
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rs-coverage-overall {
            font-size: 14px;
            color: var(--rh-muted);
            padding-top: 4px;
            border-top: 1px dashed rgba(59, 79, 107, 0.6);
        }
        .cnm-rs-coverage-details {
            margin-top: 4px;
        }
        .cnm-rs-coverage-details summary {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            min-width: 44px;
            padding: 6px 4px;
            color: var(--rh-gold);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .cnm-rs-coverage-details p {
            margin: 6px 0 0;
            font-size: 14px;
            color: var(--rh-muted);
            line-height: 1.5;
        }

        /* Main Chapter Assessment Card */
        .cnm-rs-assessment-card {
            padding: 22px 24px 20px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .cnm-rs-chapter-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .cnm-rs-chapter-header__left {
            flex: 1 1 320px;
            min-width: 0;
        }
        .cnm-rs-chapter-badges {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 8px;
        }
        .cnm-rs-class-pill {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 600;
        }
        .cnm-rs-chapter-title {
            margin: 0 0 6px;
            font-size: clamp(22px, 2.3vw, 27px);
            font-weight: 800;
            color: var(--rh-text);
            line-height: 1.24;
            overflow-wrap: break-word;
        }
        .cnm-rs-chapter-prompt {
            margin: 0;
            font-size: 15px;
            color: var(--rh-muted);
        }

        .cnm-rs-chapter-header__right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 6px;
        }
        .cnm-rs-progress-count {
            font-size: 15px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-next-caption {
            font-size: 14px;
            color: var(--rh-muted);
            max-width: 280px;
            text-align: right;
            overflow-wrap: break-word;
        }

        .cnm-rs-mobile-next-wrap {
            display: none;
            flex-direction: column;
            gap: 6px;
        }
        .cnm-rs-mobile-next-wrap .cnm-rs-next-caption {
            text-align: center;
            max-width: none;
        }

        /* Notices (Legacy Chapter Rating / Subtopics Not Configured / Read-Only) */
        .cnm-rs-notices {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .cnm-rs-notices:empty {
            display: none;
        }
        .cnm-rs-notice {
            padding: 12px 16px;
            border-radius: var(--rh-radius-md);
            font-size: 15px;
            line-height: 1.5;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-text);
        }
        .cnm-rs-notice--legacy {
            background: var(--rh-gold-soft);
            border-color: var(--rh-gold-border);
        }
        .cnm-rs-notice--taxonomy-gap {
            background: rgba(56, 189, 248, 0.10);
            border-color: rgba(56, 189, 248, 0.38);
        }

        /* Compact Collapsible Rating Guide */
        .cnm-rs-guide-wrap {
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-md);
            background: var(--rh-inset);
            overflow: hidden;
        }
        .cnm-rs-guide-toggle {
            width: 100%;
            min-height: 48px;
            padding: 10px 16px;
            border: 0;
            background: transparent;
            color: var(--rh-text);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            text-align: left;
        }
        .cnm-rs-guide-toggle:hover {
            background: var(--rh-card-hover);
        }
        .cnm-rs-guide-toggle__left {
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .cnm-rs-guide-codes {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-guide-chevron {
            transition: transform 0.18s ease;
            color: var(--rh-muted);
            flex-shrink: 0;
        }
        .cnm-rs-guide-toggle[aria-expanded="true"] .cnm-rs-guide-chevron {
            transform: rotate(180deg);
        }
        .cnm-rs-guide-panel {
            padding: 14px 16px 16px;
            border-top: 1px solid var(--rh-border);
            background: var(--rh-card);
        }
        .cnm-rs-guide-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .cnm-rs-guide-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 10px 12px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
        }
        .cnm-rs-guide-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 48px;
            height: 34px;
            padding: 0 10px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 800;
            flex-shrink: 0;
        }
        .cnm-rs-guide-pill--na { background: #CBD5E1; color: #0F172A; }
        .cnm-rs-guide-pill--c  { background: #F87171; color: #140707; }
        .cnm-rs-guide-pill--b  { background: #F2B84B; color: #17120A; }
        .cnm-rs-guide-pill--a  { background: var(--cnm-status-success); color: #061A0E; }
        .cnm-rs-guide-def {
            font-size: 15px;
            color: var(--rh-text);
            line-height: 1.45;
        }
        .cnm-rs-guide-notes {
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid var(--rh-border);
            display: flex;
            flex-wrap: wrap;
            gap: 8px 18px;
            font-size: 14px;
            color: var(--rh-muted);
        }

        /* Desktop Assessment Table */
        .cnm-rs-table-wrap {
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-md);
            overflow: hidden;
            background: var(--rh-card);
        }
        .cnm-rs-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .cnm-rs-table th {
            padding: 14px 18px;
            background: var(--rh-inset);
            border-bottom: 1px solid var(--rh-border);
            text-align: left;
            font-size: 14px;
            font-weight: 700;
            color: var(--rh-muted);
            letter-spacing: 0.02em;
        }
        .cnm-rs-table th.cnm-rs-col-topic    { width: 29%; }
        .cnm-rs-table th.cnm-rs-col-rating   { width: 41%; }
        .cnm-rs-table th.cnm-rs-col-evidence { width: 30%; }

        .cnm-rs-row {
            border-bottom: 1px solid var(--rh-border);
            transition: background-color 0.2s ease;
        }
        .cnm-rs-row:last-child {
            border-bottom: 0;
        }
        .cnm-rs-row.is-focus-highlighted,
        .cnm-rs-mobile-card.is-focus-highlighted {
            background: rgba(242, 184, 75, 0.12);
            box-shadow: inset 3px 0 0 var(--rh-gold);
        }
        .cnm-rs-cell {
            padding: 22px 18px;
            vertical-align: top;
        }
        .cnm-rs-topic-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--rh-text);
            line-height: 1.45;
            overflow-wrap: break-word;
        }

        .cnm-rs-table-footer {
            padding: 14px 18px;
            border-top: 1px solid var(--rh-border);
            background: var(--rh-inset);
            font-size: 14px;
            color: var(--rh-muted);
        }

        /* Rating Control Group (N/A -> C -> B -> A) — High-Contrast Selected Fills & >= 44x44px */
        .cnm-rs-rating-group {
            display: grid;
            grid-template-columns: repeat(4, minmax(54px, 68px));
            gap: 8px;
        }
        .cnm-rs-rate-btn {
            min-height: 46px;
            min-width: 54px;
            padding: 8px 10px;
            border-radius: 9px;
            border: 1.5px solid var(--rh-border-strong);
            background: var(--rh-inset);
            color: var(--rh-text);
            font-size: 15px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            cursor: pointer;
            transition: background-color 0.14s ease, border-color 0.14s ease, transform 0.08s ease;
        }
        .cnm-rs-rate-btn:hover:not(:disabled):not(.is-selected) {
            background: var(--rh-card-hover);
            border-color: var(--rh-border-strong);
        }
        .cnm-rs-rate-btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        /* High-Contrast WCAG AAA Selected Rating Pills (Never Faint Outlines!) */
        .cnm-rs-rate-btn--na.is-selected {
            background: #CBD5E1;
            border: 2px solid #F8FAFC;
            color: #0F172A;
            font-weight: 800;
        }
        .cnm-rs-rate-btn--c.is-selected {
            background: #F87171;
            border: 2px solid #FECACA;
            color: #140707;
            font-weight: 800;
        }
        .cnm-rs-rate-btn--b.is-selected {
            background: #F2B84B;
            border: 2px solid #FEF08A;
            color: #17120A;
            font-weight: 800;
        }
        .cnm-rs-rate-btn--a.is-selected {
            background: var(--cnm-status-success);
            border: 2px solid #DCFCE7;
            color: #061A0E;
            font-weight: 800;
        }

        .cnm-rs-rate-btn.is-saving-target {
            border-color: var(--rh-gold);
            background: var(--rh-gold-soft);
            color: var(--rh-text);
        }
        .cnm-rs-rate-btn.is-unsaved-intended {
            border: 2px dashed #FCA5A5;
            background: rgba(248, 113, 113, 0.18);
            color: var(--cnm-error-soft-text);
        }
        .cnm-rs-rate-btn__check {
            font-weight: 900;
            font-size: 14px;
        }
        .cnm-rs-rate-btn__unsaved-dot {
            font-weight: 900;
            color: var(--cnm-error-text);
        }

        /* Row Status, Confirmed Tag, Date & >= 44x44px Clear / Retry Actions */
        .cnm-rs-row-status {
            margin-top: 10px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .cnm-rs-confirmed-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .cnm-rs-confirmed-tag {
            display: inline-flex;
            align-items: center;
            font-size: 14px;
            font-weight: 700;
        }
        .cnm-rs-confirmed-tag--na { color: var(--rh-text); }
        .cnm-rs-confirmed-tag--c  { color: var(--cnm-error-text); }
        .cnm-rs-confirmed-tag--b  { color: var(--cnm-gold-text); }
        .cnm-rs-confirmed-tag--a  { color: var(--cnm-emerald-text); }

        .cnm-rs-confirmed-date-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .cnm-rs-rated-date,
        .cnm-rs-unrated-label {
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rs-status-saving {
            font-size: 14px;
            font-weight: 600;
            color: var(--cnm-gold-text-strong);
        }

        .cnm-rs-clear-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            min-width: 44px;
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-card-elev);
            color: var(--cnm-status-info-text);
            font-size: 14px;
            font-weight: 600;
            text-decoration: underline;
            cursor: pointer;
        }
        .cnm-rs-clear-btn:hover {
            background: var(--rh-inset);
            color: var(--rh-text);
        }

        /* Unsaved / Failure Recovery & 409 Conflict Boxes */
        .cnm-rs-unsaved-box,
        .cnm-rs-conflict-box {
            margin-top: 4px;
            padding: 12px 14px;
            border-radius: var(--rh-radius-sm);
            background: rgba(248, 113, 113, 0.13);
            border: 1px solid rgba(248, 113, 113, 0.5);
            color: var(--rh-text);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .cnm-rs-conflict-box {
            background: rgba(242, 184, 75, 0.13);
            border-color: rgba(242, 184, 75, 0.55);
        }
        .cnm-rs-unsaved-badge {
            font-size: 14px;
            font-weight: 700;
            color: var(--cnm-error-soft-text);
        }
        .cnm-rs-confirmed-prev {
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rs-unsaved-err {
            margin-top: 2px;
            font-size: 14px;
            font-weight: 600;
            color: var(--cnm-error-soft-text);
        }
        .cnm-rs-conflict-box__title {
            font-size: 14px;
            font-weight: 700;
            color: var(--cnm-gold-text-strong);
        }
        .cnm-rs-conflict-box__detail {
            font-size: 14px;
            color: var(--rh-text);
        }
        .cnm-rs-unsaved-box__actions,
        .cnm-rs-conflict-box__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .cnm-rs-inline-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            min-width: 78px;
            padding: 8px 14px;
            border-radius: 8px;
            border: 1.5px solid var(--rh-border-strong);
            background: var(--rh-card);
            color: var(--rh-text);
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        .cnm-rs-inline-action--retry {
            background: #F87171;
            border-color: var(--cnm-error-text);
            color: #140707;
        }
        .cnm-rs-inline-action--apply {
            background: var(--rh-gold);
            border-color: var(--rh-gold);
            color: var(--rh-gold-ink);
        }

        .cnm-rs-discrepancy-note {
            margin-top: 4px;
            padding: 8px 12px;
            border-radius: 8px;
            background: rgba(242, 184, 75, 0.11);
            border: 1px solid rgba(242, 184, 75, 0.35);
            color: var(--rh-muted);
            font-size: 14px;
            line-height: 1.45;
        }

        /* Test Evidence Column */
        .cnm-rs-ev-empty {
            font-size: 14px;
            color: var(--rh-muted);
            padding-top: 10px;
        }
        .cnm-rs-ev-summary {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .cnm-rs-ev-primary {
            font-size: 15px;
            font-weight: 600;
            color: var(--rh-text);
        }
        .cnm-rs-ev-assisted,
        .cnm-rs-ev-meta {
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rs-ev-open-btn,
        .cnm-rs-ev-retry-btn {
            align-self: flex-start;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 44px;
            min-width: 44px;
            padding: 6px 12px;
            margin-top: 4px;
            border-radius: 8px;
            border: 1px solid rgba(56, 189, 248, 0.4);
            background: rgba(56, 189, 248, 0.11);
            color: var(--cnm-status-info-text);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .cnm-rs-ev-open-btn:hover,
        .cnm-rs-ev-retry-btn:hover {
            background: rgba(56, 189, 248, 0.2);
            color: var(--rh-text);
        }
        .cnm-rs-ev-unavailable {
            display: flex;
            flex-direction: column;
            gap: 6px;
            font-size: 14px;
            color: var(--cnm-error-soft-text);
        }

        /* Mobile Stacked Subtopic Cards (Hidden on Desktop) */
        .cnm-rs-mobile-cards {
            display: none;
            flex-direction: column;
            gap: 14px;
        }
        .cnm-rs-mobile-card {
            padding: 16px;
            border-radius: var(--rh-radius-md);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .cnm-rs-mobile-card__title {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: var(--rh-text);
            line-height: 1.35;
            overflow-wrap: break-word;
        }
        .cnm-rs-mobile-card__evidence {
            padding-top: 10px;
            border-top: 1px solid var(--rh-border);
        }
        .cnm-rs-mobile-card .cnm-rs-ev-empty {
            padding-top: 0;
        }

        /* Bottom Action Bar */
        .cnm-rs-bottom-bar {
            margin-top: 20px;
            padding: 18px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }
        .cnm-rs-bottom-bar__copy {
            flex: 1 1 340px;
            min-width: 0;
        }
        .cnm-rs-bottom-bar__title {
            font-size: 16px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-bottom-bar__sub {
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rs-bottom-unsaved {
            margin-top: 6px;
            font-size: 14px;
            font-weight: 600;
            color: var(--cnm-error-soft-text);
        }
        .cnm-rs-bottom-bar__actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        /* Persistent Clear + Undo Bar (Hidden by Default) */
        .cnm-rs-undo-bar {
            position: fixed;
            left: 50%;
            bottom: 22px;
            transform: translateX(-50%);
            z-index: 120;
            width: min(560px, calc(100vw - 28px));
            padding: 12px 16px;
            border-radius: var(--rh-radius-md);
            background: var(--rh-card-elev);
            border: 1.5px solid var(--rh-gold);
            box-shadow: var(--cnm-shadow-lg);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .cnm-rs-undo-bar__text {
            font-size: 15px;
            font-weight: 600;
            color: var(--rh-text);
            flex: 1 1 200px;
        }
        .cnm-rs-undo-bar__actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Accessible Slide-Over Drawers (Evidence & Read-Only Priorities Preview — Hidden by Default) */
        .cnm-rs-drawer-backdrop {
            position: fixed;
            inset: 0;
            z-index: 140;
            background: rgba(3, 8, 18, 0.76);
        }
        .cnm-rs-drawer {
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 150;
            width: min(640px, 100vw);
            background: var(--rh-card);
            border-left: 1px solid var(--rh-border-strong);
            box-shadow: -18px 0 48px rgba(2, 6, 15, 0.82);
            display: flex;
            flex-direction: column;
        }
        .cnm-rs-drawer__header {
            padding: 18px 22px;
            border-bottom: 1px solid var(--rh-border);
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            background: var(--rh-rail-bg);
        }
        .cnm-rs-drawer__eyebrow {
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--rh-gold);
            margin-bottom: 2px;
        }
        .cnm-rs-drawer__title {
            margin: 0;
            font-size: 21px;
            font-weight: 800;
            color: var(--rh-text);
            line-height: 1.25;
        }
        .cnm-rs-drawer__close-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid var(--rh-border-strong);
            background: var(--rh-card);
            color: var(--rh-text);
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            flex-shrink: 0;
        }
        .cnm-rs-drawer__body {
            flex: 1;
            overflow-y: auto;
            padding: 20px 22px;
        }
        .cnm-rs-drawer__footer {
            padding: 14px 22px;
            border-top: 1px solid var(--rh-border);
            background: var(--rh-rail-bg);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        /* Evidence Drawer Table & Badges */
        .cnm-rs-ev-drawer-meta {
            padding: 14px 16px;
            border-radius: var(--rh-radius-md);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            margin-bottom: 16px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .cnm-rs-ev-drawer-practice {
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rs-ev-drawer-ind {
            font-size: 16px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-ev-drawer-ass,
        .cnm-rs-ev-drawer-self {
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rs-ev-qtable-wrap {
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-md);
            overflow-x: auto;
        }
        .cnm-rs-ev-qtable {
            width: 100%;
            border-collapse: collapse;
        }
        .cnm-rs-ev-qtable th,
        .cnm-rs-ev-qtable td {
            padding: 12px 14px;
            text-align: left;
            border-bottom: 1px solid var(--rh-border);
            font-size: 14px;
            vertical-align: middle;
        }
        .cnm-rs-ev-qtable th {
            background: var(--rh-inset);
            color: var(--rh-muted);
            font-weight: 700;
        }
        .cnm-rs-qsnippet {
            margin-top: 3px;
            color: var(--rh-muted);
            font-size: 14px;
        }
        .cnm-rs-qmode {
            display: inline-flex;
            padding: 3px 8px;
            border-radius: 6px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            color: var(--rh-text);
            font-size: 14px;
            font-weight: 600;
        }
        .cnm-rs-qres {
            font-weight: 700;
            font-size: 14px;
        }
        .cnm-rs-qres--correct   { color: var(--cnm-emerald-text); }
        .cnm-rs-qres--incorrect { color: var(--cnm-error-text); }
        .cnm-rs-qres--pending   { color: var(--cnm-gold-text-strong); }

        .cnm-rs-qlink {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            min-width: 44px;
            padding: 6px 10px;
            border-radius: 8px;
            color: var(--cnm-status-info-text);
            font-size: 14px;
            font-weight: 600;
            text-decoration: underline;
        }
        .cnm-rs-qlink:hover {
            color: var(--rh-text);
        }
        .cnm-rs-ev-preserve-note {
            margin-top: 16px;
            padding: 12px 14px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            font-size: 14px;
            color: var(--rh-muted);
        }

        /* Priorities Preview Drawer Cards */
        .cnm-rs-prio-banners {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 18px;
        }
        .cnm-rs-prio-note,
        .cnm-rs-prio-weightage-note,
        .cnm-rs-prio-deadline-note {
            padding: 11px 14px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rs-prio-deadline-note {
            border-color: var(--rh-gold-border);
            color: var(--rh-text);
        }
        .cnm-rs-prio-section-title {
            margin: 0 0 12px;
            font-size: 17px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-prio-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .cnm-rs-prio-card {
            padding: 16px;
            border-radius: var(--rh-radius-md);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .cnm-rs-prio-card__top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        .cnm-rs-prio-card__badges {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .cnm-rs-prio-cat,
        .cnm-rs-prio-weight {
            font-size: 14px;
            color: var(--rh-muted);
            font-weight: 600;
        }
        .cnm-rs-prio-card__title {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rs-prio-card__chap {
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rs-prio-card__action {
            margin: 0;
            font-size: 15px;
            color: var(--rh-text);
        }
        .cnm-rs-prio-card__extra {
            font-size: 14px;
            color: var(--cnm-gold-text-strong);
        }
        .cnm-rs-prio-card__footer {
            margin-top: 4px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .cnm-rs-prio-scheduled-pill {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(74, 222, 128, 0.14);
            border: 1px solid rgba(74, 222, 128, 0.42);
            color: var(--cnm-emerald-text);
            font-size: 14px;
            font-weight: 700;
        }
        .cnm-rs-prio-maint-row {
            padding: 12px 14px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            font-size: 15px;
        }
        .cnm-rs-prio-maint-sub,
        .cnm-rs-prio-maint-note {
            font-size: 14px;
            color: var(--rh-muted);
        }

        .cnm-rs-drawer-loading,
        .cnm-rs-drawer-empty,
        .cnm-rs-drawer-error {
            padding: 20px 16px;
            border-radius: var(--rh-radius-md);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rs-drawer-error {
            border-color: rgba(248, 113, 113, 0.5);
            color: var(--cnm-error-soft-text);
        }

        /* Unsaved Leave Modal */
        .cnm-rs-modal-wrap {
            position: fixed;
            inset: 0;
            z-index: 180;
            background: rgba(3, 8, 18, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }
        .cnm-rs-modal {
            width: min(480px, 100%);
            padding: 22px;
            border-radius: var(--rh-radius-lg);
            background: var(--rh-card);
            border: 1px solid var(--rh-gold-border);
            box-shadow: 0 20px 48px rgba(2, 6, 15, 0.86);
        }
        .cnm-rs-modal h3 {
            margin: 0 0 8px;
            font-size: 20px;
            color: var(--rh-text);
        }
        .cnm-rs-modal p {
            margin: 0 0 18px;
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rs-modal__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        /* Responsive Mobile & Tablet Layout */
        @media (max-width: 959px) {
            .cnm-rs-hero h1 {
                font-size: 24px;
            }
            .cnm-rh-mobile-topbar {
                display: flex;
            }
            .cnm-rh-rail {
                position: fixed;
                left: 0;
                top: 0;
                bottom: 0;
                height: 100vh;
                width: min(300px, 86vw);
                z-index: 100;
                transform: translateX(-105%);
                transition: transform 0.22s ease;
                box-shadow: 0 18px 48px rgba(2, 6, 15, 0.78);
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
                z-index: 90;
            }
            .cnm-rs-main {
                padding: 16px 16px 40px;
            }
            .cnm-rs-subject-tabs {
                display: none;
            }
            .cnm-rs-mobile-selectors {
                display: flex;
            }
            .cnm-rs-workspace {
                grid-template-columns: 1fr;
            }
            .cnm-rs-chapter-rail {
                order: 2;
            }
            .cnm-rs-chapter-rail .cnm-rs-rail-heading,
            .cnm-rs-chapter-rail .cnm-rs-search-wrap,
            .cnm-rs-chapter-rail .cnm-rs-chapter-list {
                display: none;
            }
            .cnm-rs-coverage-box {
                border-top: 0;
                padding: 4px;
            }
            .cnm-rs-assessment-card {
                order: 1;
                padding: 18px 16px;
            }
            .cnm-rs-chapter-header__right {
                display: none;
            }
            .cnm-rs-mobile-next-wrap {
                display: flex;
            }
            .cnm-rs-guide-grid {
                grid-template-columns: 1fr;
            }
            .cnm-rs-table-wrap {
                display: none;
            }
            .cnm-rs-mobile-cards {
                display: flex;
            }
            .cnm-rs-rating-group {
                grid-template-columns: repeat(4, minmax(0, 1fr));
                width: 100%;
            }
            .cnm-rs-rate-btn {
                min-width: 48px;
                width: 100%;
            }
            .cnm-rs-bottom-bar {
                flex-direction: column;
                align-items: stretch;
                padding: 18px 16px;
            }
            .cnm-rs-bottom-bar__copy {
                flex: 1 1 auto;
            }
            .cnm-rs-bottom-bar__actions {
                flex-direction: column;
                width: 100%;
            }
            .cnm-rs-bottom-bar__actions .cnm-rs-btn {
                width: 100%;
            }
            .cnm-rs-drawer__footer .cnm-rs-btn {
                width: 100%;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>
<body class="cnm-refocus-theme">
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
                    <div class="cnm-gamified-only cnm-s-mt-14px cnm-s-p-16px cnm-s-rad-14px cnm-s-bg-rh-gold-soft-rgba-242-184-75-0p09 cnm-s-b-1px-solid-rh-gold-border-rgba-242-184-75 cnm-s-c-rh-text" id="cnmRsXpMomentumCard">
                        <div class="cnm-rs-xp-momentum-head cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
                            <div class="cnm-s-minw-0">
                                <div class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-ls-0p06em cnm-s-tt-uppercase cnm-s-c-rh-gold-text-gold-text">RANK RADAR TELEMETRY &middot; 14-DAY XP MOMENTUM</div>
                                <div class="cnm-s-fs-14px cnm-u-font-bold cnm-s-mt-2px cnm-s-c-rh-text">
                                    Momentum Index: <strong><?php echo (int) $rsMomentumScore; ?>/100</strong> &middot;
                                    Marks Reclaimed: <strong>+<?php echo (int) $rsMarksReclaimed; ?></strong> &middot;
                                    Estimated Lift: <strong>+<?php echo (int) $rsEstLift; ?> spots</strong>
                                </div>
                            </div>
                            <a href="<?php echo esc_url(site_url('/dashboard/arena')); ?>" class="cnm-rs-btn cnm-rs-btn--gold cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-s-td-none">Open Rank Arena &rarr;</a>
                        </div>

                        <!-- Rank Radar 3-Card Telemetry Deck (Strictly inside .cnm-gamified-only) -->
                        <div id="cnmRankRadarCharts" class="cnm-gchart-grid cnm-gchart-grid--3 cnm-s-mt-14px" aria-label="Rank Radar Visual Telemetry">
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
                <section class="cnm-rs-card cnm-s-p-24px" id="cnmRsRestrictedCard" aria-labelledby="cnmRsRestrictedTitle">
                    <h2 id="cnmRsRestrictedTitle" class="cnm-s-m-0-0-10px cnm-s-fs-22px">REFOCUS entitlement required</h2>
                    <p class="cnm-s-m-0-0-18px cnm-s-c-rh-muted">
                        <?php echo esc_html((string) ($snapshot['error_message'] ?? 'Active REFOCUS program entitlement is required to access Rank Snapshot.')); ?>
                    </p>
                    <a class="cnm-rs-btn cnm-rs-btn--gold" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                        Return to My workspace &rarr;
                    </a>
                
                <div class="cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap cnm-s-mt-14px">
                    <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                        <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                </div>
</section>

            <?php elseif ($status === 'unavailable'): ?>
                <section class="cnm-rs-card cnm-s-p-24px" id="cnmRsUnavailableCard" role="alert" aria-labelledby="cnmRsUnavailableTitle">
                    <h2 id="cnmRsUnavailableTitle" class="cnm-s-m-0-0-10px cnm-s-fs-22px">Unable to load Rank Snapshot right now</h2>
                    <p class="cnm-s-m-0-0-18px cnm-s-c-rh-muted">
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
                        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-u-flex-wrap">
                            <button type="button"
                                    class="cnm-rs-btn cnm-rs-btn--gold cnm-u-minh-44 cnm-s-ws-nowrap"
                                    id="cnmRankSnapshotSprint3Btn"
                                    aria-pressed="false"
                                   >
                                &#9889; 90-Second Sprint: Focus Next 3 Unrated Chapters
                            </button>
                            <span class="cnm-sprint3-reassurance">Auto-saved</span>
                        </div>
                        <span class="cnm-impact-counter-pill" id="cnmRankImpactCounter" aria-live="polite">High-Yield Priorities Mapped: 0 chapters</span>
                    </div>
                    <script>
                    (function() {
                        'use strict';
                        var impactEl = document.getElementById('cnmRankImpactCounter');
                        function refreshImpactCounter() {
                            if (!impactEl) return;
                            var list = document.getElementById('cnmRsChapterList');
                            var rated = list ? list.querySelectorAll('.cnm-rs-chapter-item.is-complete, .cnm-rs-chapter-item.is-rated, .cnm-rs-chapter-item[data-status="complete"], .cnm-rs-chapter-item[data-status="partial"]').length : 0;
                            impactEl.textContent = 'High-Yield Priorities Mapped: ' + String(rated) + ' ' + (rated === 1 ? 'chapter' : 'chapters');
                        }
                        var mainEl = document.getElementById('cnmRsMainContent');
                        if (mainEl) {
                            mainEl.addEventListener('click', function() { setTimeout(refreshImpactCounter, 120); });
                        }
                        var chList = document.getElementById('cnmRsChapterList');
                        if (chList && typeof MutationObserver === 'function') {
                            new MutationObserver(refreshImpactCounter).observe(chList, { childList: true, subtree: true, attributes: true });
                        }
                        setTimeout(refreshImpactCounter, 250);
                    })();
                    </script>
                    <script>
                    (function() {
                        'use strict';
                        var sprintBtn = document.getElementById('cnmRankSnapshotSprint3Btn');
                        if (!sprintBtn) return;
                        var active = false;
                        function applySprint3Filter() {
                            var list = document.getElementById('cnmRsChapterList');
                            if (!list) return;
                            var items = Array.prototype.slice.call(list.querySelectorAll('.cnm-rs-chapter-item'));
                            if (!active) {
                                items.forEach(function(it) { it.style.display = ''; });
                                return;
                            }
                            var shown = 0;
                            var firstUnrated = null;
                            items.forEach(function(it) {
                                var isRated = it.classList.contains('is-complete') || it.classList.contains('is-rated') || it.getAttribute('data-status') === 'complete';
                                if (!isRated && shown < 3) {
                                    it.style.display = '';
                                    if (!firstUnrated) { firstUnrated = it; }
                                    shown++;
                                } else {
                                    it.style.display = 'none';
                                }
                            });
                            if (shown === 0) {
                                items.slice(0, 3).forEach(function(it) { it.style.display = ''; });
                            } else if (firstUnrated && typeof firstUnrated.click === 'function') {
                                firstUnrated.click();
                            }
                        }
                        sprintBtn.addEventListener('click', function() {
                            active = !active;
                            sprintBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
                            sprintBtn.textContent = active ? 'Show All Chapters' : '\u26A1 90-Second Sprint: Focus Next 3 Unrated Chapters';
                            applySprint3Filter();
                        });
                    })();
                    </script>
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
                                <div class="cnm-rs-conf-fill cnm-s-w-0pct" id="cnmRsConfFill"></div>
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
        <span class="cnm-s-fs-14px cnm-s-c-rh-muted">Self-assessments are never overwritten by test scores.</span>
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
<script>
(function () {
    'use strict';

    var hud = document.getElementById('cnmRsTacticalHud');
    if (!hud) return;

    var filterBtns = document.querySelectorAll('[data-rs-filter]');
    var emptyNotice = document.getElementById('cnmRsFilterEmpty');
    var confFill = document.getElementById('cnmRsConfFill');
    var confTrack = document.getElementById('cnmRsConfTrack');
    var confStat = document.getElementById('cnmRsConfStat');
    var activeFilter = 'all';

    function detectRowTier(el) {
        var sel = el.querySelector('.cnm-rs-rate-btn.is-selected[data-rs-rate-btn]');
        if (!sel) {
            sel = el.querySelector('.cnm-rs-rate-btn[aria-pressed="true"][data-rs-rate-btn]');
        }
        if (!sel) return 'unrated';
        return sel.getAttribute('data-rs-rate-btn') || 'unrated';
    }

    var tbodyEl = document.getElementById('cnmRsTableBody');
    var mobileEl = document.getElementById('cnmRsMobileCards');
    var coverageEl = document.getElementById('cnmRsCoverageBox');
    var isFiltering = false;
    var obs = null;

    function observeRsSources() {
        if (!obs) return;
        if (tbodyEl) obs.observe(tbodyEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-pressed'] });
        if (mobileEl) obs.observe(mobileEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-pressed'] });
        if (coverageEl) obs.observe(coverageEl, { childList: true, subtree: true, characterData: true });
    }

    function applyFiltersAndMeter() {
        if (isFiltering) return;
        isFiltering = true;
        if (obs) obs.disconnect();
        try {
            var rows = tbodyEl ? tbodyEl.querySelectorAll('tr') : [];
            var cards = mobileEl ? mobileEl.children : [];

            var counts = { all: 0, C: 0, unrated: 0, B: 0, A: 0 };
            var visibleCount = 0;

            for (var i = 0; i < rows.length; i++) {
                var r = rows[i];
                var tier = detectRowTier(r);
                counts.all++;
                if (counts.hasOwnProperty(tier)) counts[tier]++;
                var match = (activeFilter === 'all') || (tier === activeFilter);
                if (r.classList.contains('cnm-rs-row-filtered-out') !== !match) {
                    r.classList.toggle('cnm-rs-row-filtered-out', !match);
                }
                if (match) visibleCount++;
            }

            if (!rows.length && cards.length) {
                for (var m0 = 0; m0 < cards.length; m0++) {
                    var c0 = cards[m0];
                    var tierM0 = detectRowTier(c0);
                    counts.all++;
                    if (counts.hasOwnProperty(tierM0)) counts[tierM0]++;
                }
            }

            for (var j = 0; j < cards.length; j++) {
                var card = cards[j];
                var cTier = detectRowTier(card);
                var cMatch = (activeFilter === 'all') || (cTier === activeFilter);
                if (card.classList.contains('cnm-rs-row-filtered-out') !== !cMatch) {
                    card.classList.toggle('cnm-rs-row-filtered-out', !cMatch);
                }
                if (!rows.length && cMatch) visibleCount++;
            }

            ['all', 'C', 'unrated', 'B', 'A'].forEach(function (key) {
                var cEl = hud.querySelector('[data-rs-count="' + key + '"]');
                var cntStr = String(counts[key] || 0);
                if (cEl && cEl.textContent !== cntStr) cEl.textContent = cntStr;
            });

            if (emptyNotice) {
                var shouldHide = !(counts.all > 0 && visibleCount === 0 && activeFilter !== 'all');
                if (emptyNotice.hidden !== shouldHide) emptyNotice.hidden = shouldHide;
            }

            // Update Overall Syllabus Confidence Bar from authoritative syllabus coverage line + chapter ratings
            var overallLine = document.getElementById('cnmRsCoverageOverallLine');
            var subjLine = document.getElementById('cnmRsCoverageSubjectFully');
            var srcText = (overallLine && overallLine.textContent.trim()) ? overallLine.textContent : (subjLine ? subjLine.textContent : '');
            var m = String(srcText || '').match(/(\d+)\s+of\s+(\d+)/i);
            var pct = 0;
            var label = 'Self-assessed readiness';
            if (m) {
                var doneCh = parseInt(m[1], 10);
                var totalCh = Math.max(1, parseInt(m[2], 10));
                pct = Math.max(0, Math.min(100, Math.round((doneCh / totalCh) * 100)));
                label = pct + '% syllabus rated (' + doneCh + '/' + totalCh + ' chapters)';
            } else if (counts.all > 0) {
                var ratedHere = counts.all - counts.unrated;
                pct = Math.round((ratedHere / counts.all) * 100);
                label = pct + '% of active chapter rated (' + ratedHere + '/' + counts.all + ')';
            }

            if (confFill && confFill.style.width !== pct + '%') confFill.style.width = pct + '%';
            if (confTrack && confTrack.getAttribute('aria-valuenow') !== String(pct)) confTrack.setAttribute('aria-valuenow', String(pct));
            if (confStat && confStat.textContent !== label) confStat.textContent = label;
        } finally {
            observeRsSources();
            isFiltering = false;
        }
    }

    for (var k = 0; k < filterBtns.length; k++) {
        filterBtns[k].addEventListener('click', function () {
            activeFilter = this.getAttribute('data-rs-filter') || 'all';
            for (var b = 0; b < filterBtns.length; b++) {
                var isMatch = filterBtns[b] === this;
                filterBtns[b].classList.toggle('is-active', isMatch);
                filterBtns[b].setAttribute('aria-pressed', isMatch ? 'true' : 'false');
            }
            applyFiltersAndMeter();
        });
    }

    obs = new MutationObserver(applyFiltersAndMeter);
    observeRsSources();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyFiltersAndMeter);
    }
    setTimeout(applyFiltersAndMeter, 60);
    setTimeout(applyFiltersAndMeter, 350);
})();
</script>
</body>
</html>
