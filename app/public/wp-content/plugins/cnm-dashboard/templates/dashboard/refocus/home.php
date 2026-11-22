<?php
/**
 * Template: REFOCUS Home (Overview)
 *
 * Route: /dashboard/refocus
 * Scope: Standalone scoped REFOCUS Overview page (Navy-and-Gold REFOCUS Theme).
 *
 * Variables injected by RefocusHomeController:
 * @var array<string, mixed> $home
 * @var string               $rest_home_url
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
$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));

$status = (string) ($home['status'] ?? 'ok');
$homeState = (string) ($home['home_state'] ?? '');
$student = is_array($home['student'] ?? null) ? $home['student'] : [];
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($home['navigation'] ?? null) ? $home['navigation'] : [];
$backWorkspace = is_array($navigation['back_to_workspace'] ?? null)
    ? $navigation['back_to_workspace']
    : ['label' => 'My workspace', 'url' => site_url('/dashboard#today')];
$overviewNav = is_array($navigation['overview'] ?? null)
    ? $navigation['overview']
    : ['label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => true, 'accessible' => true];
$navGroups = is_array($navigation['groups'] ?? null) ? $navigation['groups'] : [];
$footerWorkspace = is_array($navigation['footer_workspace'] ?? null)
    ? $navigation['footer_workspace']
    : ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')];

$mentorHeader = is_array($home['mentor_header'] ?? null) ? $home['mentor_header'] : null;
$hero = is_array($home['hero'] ?? null) ? $home['hero'] : [
    'eyebrow'  => 'REFOCUS · OVERVIEW',
    'heading'  => 'Make today count.',
    'subtitle' => 'One clear priority. A realistic plan. Your next step.',
];

$nextMission = is_array($home['next_mission'] ?? null) ? $home['next_mission'] : null;
$stateCard = is_array($home['state_card'] ?? null) ? $home['state_card'] : null;
$priorityExp = is_array($home['priority_explanation'] ?? null) ? $home['priority_explanation'] : null;
$weeklySummary = is_array($home['weekly_summary'] ?? null) ? $home['weekly_summary'] : null;
$guidance = is_array($home['guidance'] ?? null) ? $home['guidance'] : null;
$momentum = is_array($home['momentum'] ?? null) ? $home['momentum'] : null;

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

/**
 * Render small subject accent badge only when subject_key is known.
 */
$renderSubjectBadge = static function (?string $subjectName, ?string $subjectKey, string $extraId = ''): string {
    $validKeys = ['physics', 'chemistry', 'mathematics', 'biology'];
    if ($subjectKey === null || !in_array($subjectKey, $validKeys, true) || trim((string) $subjectName) === '') {
        return '';
    }
    $idAttr = $extraId !== '' ? (' id="' . esc_attr($extraId) . '"') : '';
    return sprintf(
        '<span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--%s"%s data-subject-key="%s"><span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span><span>%s</span></span>',
        esc_attr($subjectKey),
        $idAttr,
        esc_attr($subjectKey),
        esc_html((string) $subjectName)
    );
};
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · Overview — CNM Student Workspace</title>
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($zenCssUrl); ?>">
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
            --rh-overload: var(--cnm-refocus-danger);
            --rh-overload-text: var(--cnm-refocus-danger-text);
            --rh-overload-bg: var(--cnm-refocus-danger-soft);
            --rh-overload-border: var(--cnm-refocus-danger-border);
            --rh-font: var(--cnm-refocus-font-sans);
            --rh-radius-lg: var(--cnm-refocus-radius-card);
            --rh-radius-md: 11px;
            --rh-radius-sm: 9px;
        }

        .cnm-refocus-theme *,
        .cnm-refocus-theme *::before,
        .cnm-refocus-theme *::after {
            box-sizing: border-box;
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

        /* Standalone Overview Item — Visibly Separated Above Groups */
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
            transition: background-color 0.15s ease, color 0.15s ease;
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

        /* Main Area */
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
            font-family: var(--rh-font);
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

        /* Desktop Utility Header */
        .cnm-rh-desktop-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 18px 36px 0;
            max-width: 1220px;
            width: 100%;
            margin: 0 auto;
        }
        .cnm-rh-breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rh-breadcrumb a {
            color: var(--rh-muted);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 4px 6px;
            border-radius: 6px;
        }
        .cnm-rh-breadcrumb a:hover {
            color: var(--rh-text);
            text-decoration: underline;
        }
        .cnm-rh-breadcrumb strong {
            color: var(--rh-text);
            font-weight: 600;
        }
        .cnm-rh-topbar-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .cnm-rh-mentor-link,
        .cnm-rh-refresh-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            padding: 8px 14px;
            border-radius: var(--rh-radius-sm);
            border: 1px solid var(--rh-border);
            background: var(--rh-card);
            color: var(--rh-text);
            text-decoration: none;
            font-family: var(--rh-font);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .cnm-rh-mentor-link:hover,
        .cnm-rh-refresh-btn:hover {
            border-color: var(--rh-border-strong);
            background: var(--rh-card-elev);
        }
        .cnm-rh-top-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--rh-card-elev);
            border: 1px solid var(--rh-border-strong);
            color: var(--rh-text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
        }

        /* Content Container */
        .cnm-rh-main {
            max-width: 1220px;
            width: 100%;
            margin: 0 auto;
            padding: 18px 36px 44px;
        }

        /* Hero Heading */
        .cnm-rh-hero {
            margin-bottom: 22px;
        }
        .cnm-rh-eyebrow {
            color: var(--rh-gold-text);
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        .cnm-rh-hero h1 {
            margin: 0 0 6px;
            font-size: 28px;
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -0.02em;
            color: var(--rh-text);
            overflow-wrap: anywhere;
        }
        .cnm-rh-hero p {
            margin: 0;
            font-size: 16px;
            color: var(--rh-muted);
            max-width: 640px;
        }

        /* Live Recovery / Loading Status Banner */
        .cnm-rh-status-banner {
            display: none;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            padding: 14px 18px;
            border-radius: var(--rh-radius-md);
            margin-bottom: 20px;
            font-size: 15px;
        }
        .cnm-rh-status-banner.is-visible {
            display: flex;
        }
        .cnm-rh-status-banner.is-loading {
            background: var(--rh-card-elev);
            border: 1px solid var(--rh-gold-border);
            color: var(--rh-text);
        }
        .cnm-rh-status-banner.is-error {
            background: var(--rh-overload-bg);
            border: 1px solid var(--rh-overload-border);
            color: var(--rh-text);
        }

        /* Two-Column Desktop Grid */
        .cnm-rh-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.32fr) minmax(0, 1fr);
            gap: 22px;
            align-items: start;
        }
        .cnm-rh-col {
            display: flex;
            flex-direction: column;
            gap: 18px;
            min-width: 0;
        }

        /* Cards */
        .cnm-rh-card {
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-lg);
            padding: 22px 24px;
            min-width: 0;
            box-shadow: var(--cnm-refocus-shadow-card);
        }
        .cnm-rh-card-eyebrow {
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 8px;
        }
        .cnm-rh-card-title {
            margin: 0 0 10px;
            font-size: 22px;
            font-weight: 700;
            line-height: 1.28;
            letter-spacing: -0.01em;
            color: var(--rh-text);
            overflow-wrap: anywhere;
        }
        .cnm-rh-card-title-sm {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            line-height: 1.32;
            letter-spacing: -0.01em;
            color: var(--rh-text);
            overflow-wrap: anywhere;
        }

        /* Next Mission Specifics */
        .cnm-rh-mission-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 8px;
        }
        .cnm-rh-mission-top-row .cnm-rh-card-eyebrow {
            margin-bottom: 0;
        }
        .cnm-rh-program-line {
            margin: 0 0 12px;
            font-size: 16px;
            color: var(--rh-muted);
            overflow-wrap: anywhere;
        }
        .cnm-rh-program-line strong {
            color: var(--rh-text);
            font-weight: 600;
        }
        .cnm-rh-meta-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 15px;
            color: var(--rh-muted);
            margin-bottom: 14px;
        }
        .cnm-rh-done-box {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-md);
            padding: 13px 16px;
            margin-bottom: 16px;
        }
        .cnm-rh-done-label {
            display: block;
            font-size: 14px;
            font-weight: 700;
            color: var(--rh-text);
            margin-bottom: 3px;
        }
        .cnm-rh-done-text {
            margin: 0;
            font-size: 15px;
            color: var(--rh-muted);
            overflow-wrap: anywhere;
        }
        .cnm-rh-access-notice {
            background: var(--rh-overload-bg);
            border: 1px solid var(--rh-overload-border);
            border-radius: var(--rh-radius-md);
            padding: 12px 14px;
            margin-bottom: 16px;
            font-size: 14px;
            color: var(--rh-overload-text);
        }

        /* Buttons & Action Rows (>= 44x44 CSS px) */
        .cnm-rh-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 16px;
        }
        .cnm-rh-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 46px;
            min-width: 44px;
            padding: 11px 20px;
            border-radius: var(--cnm-refocus-radius-control);
            font-family: var(--rh-font);
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            text-align: center;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .cnm-rh-btn-primary {
            background: var(--rh-gold);
            color: var(--rh-gold-ink);
            border-color: var(--rh-gold);
            flex: 1 1 190px;
        }
        .cnm-rh-btn-primary:hover {
            background: var(--rh-gold-hover);
            border-color: var(--rh-gold-hover);
        }
        .cnm-rh-btn-secondary {
            background: var(--rh-inset);
            color: var(--rh-text);
            border-color: var(--rh-border-strong);
            flex: 1 1 190px;
        }
        .cnm-rh-btn-secondary:hover {
            background: var(--cnm-refocus-surface-hover);
            border-color: var(--rh-muted);
        }
        .cnm-rh-btn-outline-gold {
            background: transparent;
            color: var(--rh-gold-text);
            border-color: var(--rh-gold-border);
            width: 100%;
        }
        .cnm-rh-btn-outline-gold:hover {
            background: var(--rh-gold-soft);
            border-color: var(--rh-gold);
        }
        .cnm-rh-btn-full {
            width: 100%;
            flex: 1 1 100%;
        }

        .cnm-rh-quiet-link-wrap {
            margin-top: 10px;
        }
        .cnm-rh-quiet-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 44px;
            color: var(--rh-muted);
            font-size: 15px;
            font-weight: 500;
            text-decoration: underline;
            text-underline-offset: 4px;
        }
        .cnm-rh-quiet-link:hover {
            color: var(--rh-text);
        }

        /* Setup Steps (State B & State C) */
        .cnm-rh-saved-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 600;
            color: var(--rh-emerald);
            margin-bottom: 14px;
        }
        .cnm-rh-saved-dot {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--rh-emerald-soft);
            border: 1px solid var(--rh-emerald-border);
            color: var(--rh-emerald);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 800;
            flex-shrink: 0;
        }
        .cnm-rh-progress-block {
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-md);
            padding: 14px 16px;
            margin-bottom: 18px;
        }
        .cnm-rh-progress-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 10px;
        }
        .cnm-rh-coverage-text {
            font-size: 16px;
            font-weight: 700;
            color: var(--rh-text);
        }
        .cnm-rh-track {
            width: 100%;
            height: 11px;
            border-radius: 999px;
            background: var(--rh-bg);
            border: 1px solid var(--rh-border);
            overflow: hidden;
            display: flex;
        }
        .cnm-rh-track-fill {
            height: 100%;
            background: var(--rh-gold);
            border-radius: 999px;
        }
        .cnm-rh-track-overflow {
            height: 100%;
            background: var(--rh-overload);
        }
        .cnm-rh-partial-note {
            margin: 8px 0 0;
            font-size: 14px;
            color: var(--rh-muted);
        }

        .cnm-rh-steps {
            list-style: none;
            padding: 0;
            margin: 14px 0 18px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .cnm-rh-step {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .cnm-rh-step-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .cnm-rh-step-num {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: 1.5px solid var(--rh-gold);
            color: var(--rh-gold-text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 700;
            flex-shrink: 0;
        }
        .cnm-rh-step.is-active .cnm-rh-step-num {
            background: var(--rh-gold);
            color: var(--rh-gold-ink);
        }
        .cnm-rh-step.is-done .cnm-rh-step-num {
            background: var(--rh-emerald-soft);
            border-color: var(--rh-emerald);
            color: var(--rh-emerald);
        }
        .cnm-rh-step.is-pending-muted .cnm-rh-step-num {
            border-color: var(--rh-border-strong);
            color: var(--rh-muted);
        }
        .cnm-rh-step-label {
            font-size: 16px;
            color: var(--rh-text);
            overflow-wrap: anywhere;
        }
        .cnm-rh-step-badge {
            padding: 3px 10px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            border: 1px solid var(--rh-border);
            background: var(--rh-inset);
            color: var(--rh-muted);
            white-space: nowrap;
            flex-shrink: 0;
        }
        .cnm-rh-step.is-active .cnm-rh-step-badge {
            border-color: var(--rh-gold-border);
            background: var(--rh-gold-soft);
            color: var(--rh-gold-text);
        }
        .cnm-rh-step.is-done .cnm-rh-step-badge {
            border-color: var(--rh-emerald-border);
            background: var(--rh-emerald-soft);
            color: var(--rh-emerald);
        }

        .cnm-rh-secondary-copy {
            margin: 12px 0 0;
            font-size: 15px;
            color: var(--rh-muted);
            text-align: center;
        }
        .cnm-rh-helper-note {
            margin: 14px 0 0;
            padding-top: 12px;
            border-top: 1px solid var(--rh-border);
            font-size: 14px;
            color: var(--rh-muted);
        }

        /* Accessible Disclosures (Priority Evidence/Model & Setup Rating Rules) */
        .cnm-rh-disclosure {
            margin-top: 10px;
        }
        .cnm-rh-disclosure summary {
            list-style: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            min-width: 44px;
            padding: 6px 4px;
            border-radius: 6px;
            color: var(--rh-gold-text);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            user-select: none;
        }
        .cnm-rh-disclosure summary::-webkit-details-marker {
            display: none;
        }
        .cnm-rh-disclosure summary:hover {
            color: var(--rh-gold-hover);
            text-decoration: underline;
            text-underline-offset: 3px;
        }
        .cnm-rh-disclosure-chevron {
            display: inline-flex;
            transition: transform 0.16s ease;
            flex-shrink: 0;
        }
        .cnm-rh-disclosure[open] .cnm-rh-disclosure-chevron {
            transform: rotate(90deg);
        }
        .cnm-rh-disclosure-panel {
            margin-top: 6px;
            padding: 12px 14px;
            border-radius: var(--rh-radius-sm);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            font-size: 14px;
            color: var(--rh-muted);
        }
        .cnm-rh-disclosure-list {
            margin: 0;
            padding-left: 18px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .cnm-rh-disclosure-item--attention {
            list-style: none;
            margin-left: -18px;
            padding: 8px 10px;
            border-radius: 8px;
            background: var(--rh-attention-soft);
            border: 1px solid var(--rh-attention-border);
            color: var(--rh-attention-text);
            font-weight: 500;
        }

        /* Priority Explanation Card */
        .cnm-rh-priority-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 10px;
        }
        .cnm-rh-priority-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .cnm-rh-bulb {
            color: var(--rh-gold-text);
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
        }
        .cnm-rh-pill {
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
        .cnm-rh-priority-headline {
            margin: 0;
            font-size: 16px;
            font-weight: 600;
            color: var(--rh-text);
            overflow-wrap: anywhere;
        }
        .cnm-rh-priority-line {
            margin: 6px 0 0;
            font-size: 15px;
            color: var(--rh-muted);
            overflow-wrap: anywhere;
        }
        .cnm-rh-priority-line--attention {
            color: var(--rh-attention-text);
        }

        /* Weekly Summary Card */
        .cnm-rh-week-bar-label {
            margin: 12px 0 4px;
            font-size: 14px;
            font-weight: 600;
            color: var(--rh-muted);
        }
        .cnm-rh-week-hours {
            margin: 0 0 12px;
            font-size: 20px;
            color: var(--rh-muted);
            line-height: 1.25;
        }
        .cnm-rh-week-hours strong {
            font-size: 24px;
            font-weight: 800;
            color: var(--rh-text);
        }
        .cnm-rh-overload-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 10px;
            padding: 5px 12px;
            border-radius: 8px;
            background: var(--rh-overload-bg);
            border: 1px solid var(--rh-overload-border);
            color: var(--rh-overload-text);
            font-size: 14px;
            font-weight: 700;
        }
        .cnm-rh-week-subcopy {
            margin: 10px 0 0;
            font-size: 15px;
            color: var(--rh-muted);
        }
        .cnm-rh-today-summary {
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid var(--rh-border);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 15px;
            color: var(--rh-text);
        }
        .cnm-rh-no-plan-box {
            padding: 12px 0 2px;
            text-align: left;
        }
        .cnm-rh-no-plan-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 6px;
        }
        .cnm-rh-no-plan-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            color: var(--rh-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .cnm-rh-no-plan-headline {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: var(--rh-text);
        }

        /* Guidance Card */
        .cnm-rh-guidance-visual {
            width: 100%;
            height: 132px;
            border-radius: var(--rh-radius-md);
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
        }
        .cnm-rh-guidance-visual img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .cnm-rh-guidance-header {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        .cnm-rh-guidance-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            color: var(--rh-gold-text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .cnm-rh-guidance-icon--unavailable {
            color: var(--rh-muted);
        }
        .cnm-rh-guidance-body {
            flex: 1;
            min-width: 0;
        }
        .cnm-rh-guidance-meta {
            margin: 5px 0 0;
            font-size: 14px;
            font-weight: 500;
            color: var(--rh-muted);
        }
        .cnm-rh-guidance-desc {
            margin: 6px 0 0;
            font-size: 15px;
            color: var(--rh-muted);
            overflow-wrap: anywhere;
        }
        .cnm-rh-gold-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 44px;
            margin-top: 8px;
            color: var(--rh-gold-text);
            font-size: 15px;
            font-weight: 700;
            text-decoration: underline;
            text-underline-offset: 4px;
        }
        .cnm-rh-gold-link:hover {
            color: var(--rh-gold-hover);
        }

        /* Momentum Strip */
        .cnm-rh-momentum {
            margin-top: 22px;
            background: var(--rh-card);
            border: 1px solid var(--rh-border);
            border-radius: var(--rh-radius-lg);
            padding: 14px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            box-shadow: var(--cnm-refocus-shadow-card);
        }
        .cnm-rh-momentum-items {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 18px;
            min-width: 0;
        }
        .cnm-rh-momentum-item {
            display: flex;
            align-items: flex-start;
            flex-wrap: nowrap;
            gap: 10px;
            font-size: 15px;
            color: var(--rh-text);
            min-width: 0;
            overflow-wrap: anywhere;
        }
        .cnm-rh-momentum-icon {
            display: inline-flex;
            flex-shrink: 0;
            margin-top: 2px;
        }
        .cnm-rh-momentum-body {
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            min-width: 0;
            flex: 1 1 auto;
        }
        .cnm-rh-momentum-divider {
            width: 1px;
            height: 20px;
            background: var(--rh-border);
        }
        .cnm-rh-provenance-tag {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            flex-shrink: 0;
            padding: 2px 9px;
            border-radius: 6px;
            background: var(--rh-inset);
            border: 1px solid var(--rh-border);
            color: var(--rh-muted);
            font-size: 14px;
            font-weight: 600;
        }

        /* Responsive Mobile & Tablet Layout */
        @media (max-width: 959px) {
            .cnm-rh-mobile-topbar {
                display: flex;
            }
            .cnm-rh-desktop-topbar {
                display: none;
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
            .cnm-rh-main {
                padding: 18px 16px 36px;
            }
            .cnm-rh-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            .cnm-rh-col {
                gap: 16px;
            }
            .cnm-rh-card {
                padding: 20px 18px;
            }
            .cnm-rh-actions {
                flex-direction: column;
            }
            .cnm-rh-actions .cnm-rh-btn {
                width: 100%;
                flex: 1 1 auto;
            }
            .cnm-rh-momentum-divider {
                display: none;
            }
        }

        @media (max-width: 768px) {
            .cnm-rh-hero h1 {
                font-size: 24px;
            }
            .cnm-rh-card-title {
                font-size: 20px;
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
<a class="cnm-rh-skip-link" href="#cnmRhMainContent">Skip to REFOCUS Overview content</a>

<div class="cnm-rh-shell"
     id="cnmRhShell"
     data-home-status="<?php echo esc_attr($status); ?>"
     data-home-state="<?php echo esc_attr($homeState); ?>"
     data-rest-url="<?php echo esc_url($rest_home_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail / Accessible Mobile Drawer -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'overview';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">

        <!-- Mobile Header Bar -->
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

        <!-- Desktop Utility Bar -->
        <header class="cnm-rh-desktop-topbar">
            <nav class="cnm-rh-breadcrumb" aria-label="Breadcrumb">
                <a href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                    <?php echo esc_html((string) $backWorkspace['label']); ?>
                </a>
                <span aria-hidden="true">/</span>
                <strong>REFOCUS</strong>
            </nav>

            <div class="cnm-rh-topbar-actions">
                <?php if ($status === 'ok' || $status === 'unavailable'): ?>
                    <button type="button" class="cnm-rh-refresh-btn" id="cnmRhRefreshBtn" aria-label="Refresh REFOCUS Overview">
                        <span>&#8635;</span>
                        <span>Refresh</span>
                    </button>
                <?php endif; ?>

                <?php if ($mentorHeader !== null): ?>
                    <a class="cnm-rh-mentor-link" href="<?php echo esc_url((string) $mentorHeader['url']); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                        </svg>
                        <span><?php echo esc_html((string) $mentorHeader['label']); ?></span>
                    </a>
                <?php endif; ?>

                <a class="cnm-rh-top-avatar"
                   href="<?php echo esc_url((string) $backWorkspace['url']); ?>"
                   aria-label="<?php echo esc_attr($studentName . ' — Student workspace'); ?>">
                    <?php echo esc_html($studentInitials); ?>
                </a>
            </div>
        </header>

        <main class="cnm-rh-main" id="cnmRhMainContent">

            <!-- Hero Heading -->
            <div class="cnm-rh-hero">
                <div class="cnm-rh-eyebrow"><?php echo esc_html((string) ($hero['eyebrow'] ?? 'REFOCUS · OVERVIEW')); ?></div>
                <h1 id="cnmRhHeroHeading"><?php echo esc_html((string) ($hero['heading'] ?? 'Make today count.')); ?></h1>
                <?php if (!empty($hero['subtitle'])): ?>
                    <p id="cnmRhHeroSubtitle"><?php echo esc_html((string) $hero['subtitle']); ?></p>
                <?php endif; ?>
            </div>

            <!-- Distinct Loading & Non-Destructive Error Recovery Banner -->
            <div class="cnm-rh-status-banner" id="cnmRhStatusBanner" role="status" aria-live="polite">
                <span id="cnmRhStatusText"></span>
                <button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmRhBannerRetryBtn" style="flex: 0 0 auto; display: none;">
                    Try again
                </button>
            </div>

            <?php if ($status === 'restricted'): ?>
                <!-- Restricted / Entitlement Required State -->
                <section class="cnm-rh-card" id="cnmRhRestrictedCard" aria-labelledby="cnmRhRestrictedTitle">
                    <div class="cnm-rh-card-eyebrow">PROGRAM ACCESS</div>
                    <h2 class="cnm-rh-card-title" id="cnmRhRestrictedTitle">REFOCUS entitlement required</h2>
                    <p style="margin: 0 0 16px; color: var(--rh-muted);">
                        <?php echo esc_html((string) ($home['error_message'] ?? 'Active REFOCUS program entitlement is required.')); ?>
                    </p>
                    <div class="cnm-rh-actions">
                        <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            Return to My workspace &rarr;
                        </a>
                    </div>
                </section>

            <?php elseif ($status === 'unavailable'): ?>
                <!-- Distinct Data Unavailable / Error Recovery State (Never mimics empty / first visit) -->
                <section class="cnm-rh-card" id="cnmRhUnavailableCard" role="alert" aria-labelledby="cnmRhUnavailableTitle">
                    <div class="cnm-rh-card-eyebrow">DATA TEMPORARILY UNAVAILABLE</div>
                    <h2 class="cnm-rh-card-title" id="cnmRhUnavailableTitle">Unable to load your REFOCUS plan right now</h2>
                    <p style="margin: 0 0 16px; color: var(--rh-muted);" id="cnmRhUnavailableMessage">
                        <?php echo esc_html((string) ($home['error_message'] ?? 'Your saved plan, ratings, and study records are preserved. Try reloading in a moment.')); ?>
                    </p>
                    <div class="cnm-rh-actions">
                        <button type="button" class="cnm-rh-btn cnm-rh-btn-primary" id="cnmRhRetryBtn">
                            Try again
                        </button>
                        <a class="cnm-rh-btn cnm-rh-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            Return to My workspace
                        </a>
                    </div>
                </section>

            <?php else: ?>
                <?php
                $cmdNavUrls = [];
                foreach ($navGroups as $grp) {
                    if (!is_array($grp) || empty($grp['items']) || !is_array($grp['items'])) {
                        continue;
                    }
                    foreach ($grp['items'] as $navItem) {
                        if (!is_array($navItem)) {
                            continue;
                        }
                        $k = (string) ($navItem['key'] ?? '');
                        $u = (string) ($navItem['url'] ?? '');
                        $acc = array_key_exists('accessible', $navItem) ? !empty($navItem['accessible']) : true;
                        if ($k !== '' && $u !== '' && $acc) {
                            $cmdNavUrls[$k] = $u;
                        }
                    }
                }
                $studentArgId = isset($studentId) ? (int) $studentId : (int) get_current_user_id();
                $mkCmdUrl = static function (string $key, string $fallbackSlug) use ($cmdNavUrls, $isParentView, $studentArgId): string {
                    if (!empty($cmdNavUrls[$key])) {
                        return $cmdNavUrls[$key];
                    }
                    $base = site_url('/dashboard/refocus/' . $fallbackSlug);
                    return $isParentView ? add_query_arg('student_id', $studentArgId, $base) : $base;
                };
                $cmdFocusUrl = add_query_arg('return_to', 'overview', $mkCmdUrl('focus_blocks', 'focus-blocks'));
                $cmdMissionsUrl = $mkCmdUrl('daily_missions', 'daily-missions');
                $cmdPlannerUrl = $mkCmdUrl('weekly_planner', 'weekly-planner');
                $cmdAutopsyUrl = $mkCmdUrl('mock_autopsy', 'mock-autopsy');

                $hasPlanSummary = is_array($weeklySummary) && (($weeklySummary['mode'] ?? '') !== 'no_plan');
                $velHeadline = $hasPlanSummary && !empty($weeklySummary['planned_label']) && !empty($weeklySummary['available_label'])
                    ? sprintf('%s / %s planned this week', (string) $weeklySummary['planned_label'], (string) $weeklySummary['available_label'])
                    : 'Protect 1 clear deep-work block today';
                $velTodayBadge = $hasPlanSummary && !empty($weeklySummary['today_line'])
                    ? (string) $weeklySummary['today_line']
                    : (!empty($nextMission['title']) ? ('Next: ' . (string) $nextMission['title']) : 'Ready to launch');
                $velStreakBadge = is_array($momentum) && !empty($momentum['streak_label'])
                    ? (string) $momentum['streak_label']
                    : '';
                ?>
                <!-- Main Two-Column Grid (Mobile stacks: mission/setup -> priority -> weekly summary -> guidance -> momentum) -->
                <div class="cnm-rh-grid" id="cnmRhContentGrid">

                    <!-- LEFT COLUMN: Next Mission / Setup State + Priority Explanation -->
                    <div class="cnm-rh-col cnm-rh-col-left">

                        <?php if ($homeState === 'state_a_today_active' && $nextMission !== null): ?>
                            <!-- STATE A: Existing plan with incomplete work for today -->
                            <?php
                            $missionSubjKey = isset($nextMission['subject_key']) && is_string($nextMission['subject_key'])
                                ? $nextMission['subject_key']
                                : null;
                            $missionSubjName = isset($nextMission['subject']) ? (string) $nextMission['subject'] : '';
                            $missionDesc = (string) ($nextMission['source_descriptor'] ?? '');
                            if ($missionSubjKey !== null && $missionSubjName !== '' && stripos($missionDesc, $missionSubjName . ' · ') === 0) {
                                $missionDesc = trim(substr($missionDesc, strlen($missionSubjName . ' · ')));
                            }
                            ?>
                            <section class="cnm-rh-card"
                                     id="cnmRhNextMissionCard"
                                     data-canonical-task-id="<?php echo esc_attr((string) $nextMission['task_id']); ?>"
                                     data-task-source="<?php echo esc_attr((string) $nextMission['source']); ?>"
                                     aria-labelledby="cnmRhMissionTitle">
                                <div class="cnm-rh-mission-top-row">
                                    <div class="cnm-rh-card-eyebrow">YOUR NEXT MISSION</div>
                                    <?php echo $renderSubjectBadge($missionSubjName, $missionSubjKey, 'cnmRhMissionSubjectBadge'); ?>
                                </div>
                                <h2 class="cnm-rh-card-title" id="cnmRhMissionTitle"><?php echo esc_html((string) $nextMission['title']); ?></h2>
                                <p class="cnm-rh-program-line">
                                    <strong><?php echo esc_html((string) $nextMission['program_label']); ?></strong>
                                    <?php if ($missionDesc !== ''): ?>
                                        &middot;
                                        <?php echo esc_html($missionDesc); ?>
                                    <?php endif; ?>
                                </p>

                                <?php if (!empty($nextMission['has_duration']) && !empty($nextMission['duration_label'])): ?>
                                    <div class="cnm-rh-meta-row" id="cnmRhMissionDuration">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                                        </svg>
                                        <span><?php echo esc_html((string) $nextMission['duration_label']); ?></span>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($nextMission['has_completion_cond'])): ?>
                                    <div class="cnm-rh-done-box" id="cnmRhDoneMeansBox">
                                        <span class="cnm-rh-done-label">Done means:</span>
                                        <p class="cnm-rh-done-text"><?php echo esc_html((string) $nextMission['completion_criterion']); ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($nextMission['access_notice'])): ?>
                                    <div class="cnm-rh-access-notice" id="cnmRhAccessNotice">
                                        <?php echo esc_html((string) $nextMission['access_notice']); ?>
                                    </div>
                                <?php endif; ?>

                                <?php
                                $rhLogicalWhy = is_array($priorityExp ?? null) && !empty($priorityExp['headline'])
                                    ? (string) $priorityExp['headline']
                                    : 'Highest-priority task in your canonical study plan today.';
                                $rhEmotionalWhy = 'One bounded mission at a time — finish this single block and your plan moves forward.';
                                ?>
                                <div class="cnm-next-step-why-grid" aria-label="Why this mission is next">
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Logical Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html($rhLogicalWhy); ?></p>
                                    </div>
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Emotional Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html($rhEmotionalWhy); ?></p>
                                    </div>
                                </div>

                                <?php if (!$isParentView): ?>
                                    <div class="cnm-rh-actions">
                                        <?php if (!empty($nextMission['primary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-primary"
                                               id="cnmRhPrimaryMissionBtn"
                                               data-action-kind="<?php echo esc_attr((string) ($nextMission['primary_action']['kind'] ?? '')); ?>"
                                               href="<?php echo esc_url((string) $nextMission['primary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $nextMission['primary_action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($nextMission['secondary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-secondary"
                                               id="cnmRhSecondaryMissionBtn"
                                               data-action-kind="<?php echo esc_attr((string) ($nextMission['secondary_action']['kind'] ?? '')); ?>"
                                               href="<?php echo esc_url((string) $nextMission['secondary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $nextMission['secondary_action']['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($nextMission['view_today_missions'])): ?>
                                        <div class="cnm-rh-quiet-link-wrap">
                                            <a class="cnm-rh-quiet-link"
                                               id="cnmRhViewTodayMissionsLink"
                                               href="<?php echo esc_url((string) $nextMission['view_today_missions']['url']); ?>">
                                                <?php echo esc_html((string) $nextMission['view_today_missions']['label']); ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </section>

                        <?php elseif ($homeState === 'state_b_first_visit' && $stateCard !== null): ?>
                            <!-- STATE B: First visit, no ratings and no plan -->
                            <section class="cnm-rh-card" id="cnmRhFirstVisitCard" aria-labelledby="cnmRhFirstVisitTitle">
                                <h2 class="cnm-rh-card-title" id="cnmRhFirstVisitTitle"><?php echo esc_html((string) $stateCard['heading']); ?></h2>
                                <p style="margin: 0 0 16px; color: var(--rh-muted);">
                                    <?php echo esc_html((string) $stateCard['copy']); ?>
                                </p>

                                <ol class="cnm-rh-steps">
                                    <?php foreach (($stateCard['steps'] ?? []) as $step): ?>
                                        <li class="cnm-rh-step">
                                            <div class="cnm-rh-step-left">
                                                <span class="cnm-rh-step-num"><?php echo esc_html((string) $step['number']); ?></span>
                                                <span class="cnm-rh-step-label"><?php echo esc_html((string) $step['label']); ?></span>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>

                                <div class="cnm-next-step-why-grid" aria-label="Why start your calibration">
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Logical Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html('Rating your chapter confidence builds a personalized daily plan targeted at your highest-ROI weak topics.'); ?></p>
                                    </div>
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Emotional Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html('Takes just a few calm minutes — honest self-rating replaces syllabus guesswork with one clear next step.'); ?></p>
                                    </div>
                                </div>

                                <?php if (!$isParentView && !empty($stateCard['primary_action'])): ?>
                                    <div class="cnm-rh-actions">
                                        <a class="cnm-rh-btn cnm-rh-btn-primary cnm-rh-btn-full"
                                           id="cnmRhFirstVisitCta"
                                           href="<?php echo esc_url((string) $stateCard['primary_action']['url']); ?>">
                                            <span><?php echo esc_html((string) $stateCard['primary_action']['label']); ?></span>
                                            <span aria-hidden="true">&rarr;</span>
                                        </a>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['secondary_copy'])): ?>
                                    <p class="cnm-rh-secondary-copy"><?php echo esc_html((string) $stateCard['secondary_copy']); ?></p>
                                <?php endif; ?>
                            </section>

                        <?php elseif ($homeState === 'state_c_setup_in_progress' && $stateCard !== null): ?>
                            <!-- STATE C: Setup in progress (Concise coverage + accessible counting disclosure) -->
                            <?php
                            $setupSubjName = (string) ($stateCard['focus_subject'] ?? 'Physics');
                            $setupSubjKey = isset($stateCard['focus_subject_key']) && is_string($stateCard['focus_subject_key'])
                                ? $stateCard['focus_subject_key']
                                : null;
                            $coverageText = !empty($stateCard['coverage_summary_text'])
                                ? (string) $stateCard['coverage_summary_text']
                                : ((int) ($stateCard['focus_fully_rated'] ?? 0) . ' of ' . (int) ($stateCard['focus_total_chapters'] ?? 0) . ' chapters fully rated');
                            $partFocus = (int) ($stateCard['focus_partially_rated'] ?? 0);
                            $partTotal = (int) ($stateCard['total_partially_rated'] ?? 0);
                            $shownPart = $partFocus > 0 ? $partFocus : $partTotal;
                            $partialText = !empty($stateCard['partial_summary_text'])
                                ? (string) $stateCard['partial_summary_text']
                                : ($shownPart > 0 ? sprintf('%d %s partially rated', $shownPart, $shownPart === 1 ? 'chapter' : 'chapters') : '');
                            ?>
                            <section class="cnm-rh-card" id="cnmRhSetupInProgressCard" aria-labelledby="cnmRhSetupTitle">
                                <h2 class="cnm-rh-card-title" id="cnmRhSetupTitle"><?php echo esc_html((string) $stateCard['heading']); ?></h2>

                                <div class="cnm-rh-saved-pill">
                                    <span class="cnm-rh-saved-dot" aria-hidden="true">&#10003;</span>
                                    <span><?php echo esc_html((string) $stateCard['saved_badge']); ?></span>
                                </div>

                                <div class="cnm-rh-progress-block">
                                    <div class="cnm-rh-progress-head">
                                        <?php echo $renderSubjectBadge($setupSubjName, $setupSubjKey, 'cnmRhSetupSubjectBadge'); ?>
                                        <span class="cnm-rh-coverage-text" id="cnmRhSetupRatedCount"><?php echo esc_html($coverageText); ?></span>
                                    </div>
                                    <div class="cnm-rh-track"
                                         role="progressbar"
                                         aria-label="<?php echo esc_attr($setupSubjName . ': ' . $coverageText); ?>"
                                         aria-valuemin="0"
                                         aria-valuemax="<?php echo esc_attr((string) ((int) $stateCard['focus_total_chapters'])); ?>"
                                         aria-valuenow="<?php echo esc_attr((string) ((int) $stateCard['focus_fully_rated'])); ?>">
                                        <div class="cnm-rh-track-fill" style="width: <?php echo esc_attr((string) $stateCard['focus_progress_pct']); ?>%;"></div>
                                    </div>
                                    <?php if ($partialText !== ''): ?>
                                        <p class="cnm-rh-partial-note" id="cnmRhPartiallyRatedNote">
                                            <?php echo esc_html($partialText); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <ol class="cnm-rh-steps">
                                    <?php foreach (($stateCard['steps'] ?? []) as $step):
                                        $stepState = (string) ($step['state'] ?? 'pending');
                                        $stepClass = $stepState === 'active'
                                            ? 'is-active'
                                            : ($stepState === 'done' ? 'is-done' : 'is-pending-muted');
                                    ?>
                                        <li class="cnm-rh-step <?php echo esc_attr($stepClass); ?>">
                                            <div class="cnm-rh-step-left">
                                                <span class="cnm-rh-step-num"><?php echo $stepState === 'done' ? '&#10003;' : esc_html((string) $step['number']); ?></span>
                                                <span class="cnm-rh-step-label"><?php echo esc_html((string) $step['label']); ?></span>
                                            </div>
                                            <?php if (!empty($step['status_label'])): ?>
                                                <span class="cnm-rh-step-badge"><?php echo esc_html((string) $step['status_label']); ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>

                                <div class="cnm-next-step-why-grid" aria-label="Why finish your calibration">
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Logical Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html('Finishing ' . $setupSubjName . ' calibration unlocks your daily prioritized mission queue without missing weak chapters.'); ?></p>
                                    </div>
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Emotional Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html('Your progress is already saved — pick up right where you paused and finish at your own calm pace.'); ?></p>
                                    </div>
                                </div>

                                <?php if (!$isParentView): ?>
                                    <div class="cnm-rh-actions">
                                        <?php if (!empty($stateCard['primary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-primary cnm-rh-btn-full"
                                               id="cnmRhSetupResumePrimary"
                                               href="<?php echo esc_url((string) $stateCard['primary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['primary_action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($stateCard['secondary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-secondary cnm-rh-btn-full"
                                               id="cnmRhSetupResumeSecondary"
                                               href="<?php echo esc_url((string) $stateCard['secondary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['secondary_action']['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['helper_note'])): ?>
                                    <p class="cnm-rh-helper-note" id="cnmRhSetupHelperNote"><?php echo esc_html((string) $stateCard['helper_note']); ?></p>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['rating_disclosure']) && is_array($stateCard['rating_disclosure'])): ?>
                                    <details class="cnm-rh-disclosure" id="cnmRhHowRatingsCounted">
                                        <summary>
                                            <span class="cnm-rh-disclosure-chevron" aria-hidden="true">&#9656;</span>
                                            <span><?php echo esc_html((string) ($stateCard['rating_disclosure']['summary_label'] ?? 'How ratings are counted')); ?></span>
                                        </summary>
                                        <div class="cnm-rh-disclosure-panel">
                                            <ul class="cnm-rh-disclosure-list">
                                                <?php foreach (($stateCard['rating_disclosure']['items'] ?? []) as $ruleLine): ?>
                                                    <li><?php echo esc_html((string) $ruleLine); ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </section>

                        <?php elseif (($homeState === 'state_d_no_mission_today' || $homeState === 'state_e_today_completed') && $stateCard !== null): ?>
                            <!-- STATE D (No mission scheduled today) or STATE E (All today's missions completed) -->
                            <section class="cnm-rh-card"
                                     id="<?php echo $homeState === 'state_e_today_completed' ? 'cnmRhTodayCompletedCard' : 'cnmRhNoMissionTodayCard'; ?>"
                                     aria-labelledby="cnmRhDayStatusTitle">
                                <div class="cnm-rh-card-eyebrow"><?php echo esc_html((string) ($stateCard['eyebrow'] ?? 'TODAY\'S SCHEDULE')); ?></div>
                                <h2 class="cnm-rh-card-title" id="cnmRhDayStatusTitle"><?php echo esc_html((string) $stateCard['heading']); ?></h2>
                                <p style="margin: 0 0 12px; color: var(--rh-muted);">
                                    <?php echo esc_html((string) $stateCard['copy']); ?>
                                </p>

                                <?php if (!empty($stateCard['overdue_notice'])): ?>
                                    <div class="cnm-rh-done-box" id="cnmRhOverdueNotice">
                                        <span class="cnm-rh-done-label">Earlier unfinished tasks</span>
                                        <p class="cnm-rh-done-text"><?php echo esc_html((string) $stateCard['overdue_notice']); ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['self_reported_note'])): ?>
                                    <p style="margin: 0 0 12px; font-size: 14px; color: var(--rh-subtle);">
                                        <?php echo esc_html((string) $stateCard['self_reported_note']); ?>
                                    </p>
                                <?php endif; ?>

                                <?php
                                $dayStatusLogical = ($homeState === 'state_e_today_completed')
                                    ? 'All scheduled blocks for today are logged — a brief review or tomorrow preview protects long-term retention.'
                                    : 'Scheduling one focused block today keeps your weekly syllabus trajectory steady without cramming.';
                                $dayStatusEmotional = ($homeState === 'state_e_today_completed')
                                    ? 'Today is already a verified win — rest guilt-free or pick an optional light touch only if you feel energized.'
                                    : 'You only need one small, clear mission to turn an open day into calm forward progress.';
                                ?>
                                <div class="cnm-next-step-why-grid" aria-label="Why this is your next step">
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Logical Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html($dayStatusLogical); ?></p>
                                    </div>
                                    <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                        <span class="cnm-next-step-why-kicker" style="font-size: 14px;">Emotional Why</span>
                                        <p class="cnm-next-step-why-text" style="font-size: 14px;"><?php echo esc_html($dayStatusEmotional); ?></p>
                                    </div>
                                </div>

                                <?php if (!$isParentView): ?>
                                    <div class="cnm-rh-actions">
                                        <?php if (!empty($stateCard['primary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-primary"
                                               id="cnmRhStatePrimaryAction"
                                               href="<?php echo esc_url((string) $stateCard['primary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['primary_action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($stateCard['secondary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-secondary"
                                               id="cnmRhStateSecondaryAction"
                                               href="<?php echo esc_url((string) $stateCard['secondary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['secondary_action']['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>

                        <?php if ($priorityExp !== null): ?>
                            <!-- B. PRIORITY EXPLANATION ("Why this comes first", concise summary + accessible disclosure) -->
                            <?php
                            $supportingFirst = !empty($priorityExp['supporting_lines'][0])
                                ? (string) $priorityExp['supporting_lines'][0]
                                : null;
                            $hasDisagreement = !empty($priorityExp['disagreement_notice']);
                            $priorityDisclosure = is_array($priorityExp['disclosure'] ?? null)
                                ? $priorityExp['disclosure']
                                : null;
                            ?>
                            <section class="cnm-rh-card" id="cnmRhPriorityCard" aria-labelledby="cnmRhPriorityTitle">
                                <div class="cnm-rh-priority-head">
                                    <div class="cnm-rh-priority-title-group">
                                        <span class="cnm-rh-bulb" aria-hidden="true">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M9 18h6"/><path d="M10 22h4"/>
                                                <path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/>
                                            </svg>
                                        </span>
                                        <h2 class="cnm-rh-card-title-sm" id="cnmRhPriorityTitle"><?php echo esc_html((string) $priorityExp['heading']); ?></h2>
                                    </div>
                                    <?php if (!empty($priorityExp['tag'])): ?>
                                        <span class="cnm-rh-pill"><?php echo esc_html((string) $priorityExp['tag']); ?></span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($priorityExp['headline'])): ?>
                                    <p class="cnm-rh-priority-headline" id="cnmRhPriorityHeadline"><?php echo esc_html((string) $priorityExp['headline']); ?></p>
                                <?php endif; ?>

                                <?php if ($supportingFirst !== null): ?>
                                    <p class="cnm-rh-priority-line<?php echo ($hasDisagreement && str_contains($supportingFirst, 'test evidence')) ? ' cnm-rh-priority-line--attention' : ''; ?>"
                                       id="cnmRhPrioritySupport">
                                        <?php echo esc_html($supportingFirst); ?>
                                    </p>
                                <?php endif; ?>

                                <?php if ($priorityDisclosure !== null && !empty($priorityDisclosure['items'])): ?>
                                    <details class="cnm-rh-disclosure" id="cnmRhWeightageDisclosure">
                                        <summary>
                                            <span class="cnm-rh-disclosure-chevron" aria-hidden="true">&#9656;</span>
                                            <span><?php echo esc_html((string) ($priorityDisclosure['summary_label'] ?? 'Source & planning model details')); ?></span>
                                        </summary>
                                        <div class="cnm-rh-disclosure-panel">
                                            <ul class="cnm-rh-disclosure-list">
                                                <?php foreach ($priorityDisclosure['items'] as $dItem):
                                                    $dTone = (string) ($dItem['tone'] ?? 'neutral');
                                                    $dText = (string) ($dItem['text'] ?? '');
                                                    if ($dText === '') {
                                                        continue;
                                                    }
                                                ?>
                                                    <li<?php echo $dTone === 'attention' ? ' class="cnm-rh-disclosure-item--attention" id="cnmRhRatingDisagreement"' : ''; ?>>
                                                        <?php if ($dTone === 'attention'): ?>
                                                            <strong aria-hidden="true">&#9888; </strong>
                                                        <?php endif; ?>
                                                        <?php echo esc_html($dText); ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>

                    </div>

                    <!-- RIGHT COLUMN: Weekly Summary + Guidance -->
                    <div class="cnm-rh-col cnm-rh-col-right">

                        <?php if ($weeklySummary !== null): ?>
                            <!-- C. WEEKLY CAPACITY & TODAY'S MISSION SUMMARY -->
                            <section class="cnm-rh-card" id="cnmRhWeeklyCard" aria-labelledby="cnmRhWeeklyTitle">
                                <h2 class="cnm-rh-card-title-sm" id="cnmRhWeeklyTitle"><?php echo esc_html((string) $weeklySummary['heading']); ?></h2>

                                <?php if (($weeklySummary['mode'] ?? '') === 'no_plan'): ?>
                                    <div class="cnm-rh-no-plan-box">
                                        <div class="cnm-rh-no-plan-row">
                                            <div class="cnm-rh-no-plan-icon" aria-hidden="true">
                                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                                </svg>
                                            </div>
                                            <p class="cnm-rh-no-plan-headline" id="cnmRhNoPlanText"><?php echo esc_html((string) $weeklySummary['status_headline']); ?></p>
                                        </div>
                                        <p class="cnm-rh-week-subcopy"><?php echo esc_html((string) $weeklySummary['status_subcopy']); ?></p>
                                    </div>
                                <?php else: ?>
                                    <div class="cnm-rh-week-bar-label" id="cnmRhTimeAllocatedLabel"><?php echo esc_html((string) $weeklySummary['bar_label']); ?></div>
                                    <p class="cnm-rh-week-hours">
                                        <strong><?php echo esc_html((string) $weeklySummary['planned_label']); ?></strong>
                                        <span> / <?php echo esc_html((string) $weeklySummary['available_label']); ?></span>
                                    </p>

                                    <div class="cnm-rh-track"
                                         role="img"
                                         aria-label="<?php echo esc_attr((string) $weeklySummary['bar_label'] . ': ' . (string) $weeklySummary['planned_label'] . ' of ' . (string) $weeklySummary['available_label']); ?>">
                                        <div class="cnm-rh-track-fill" style="width: <?php echo esc_attr((string) ($weeklySummary['within_capacity_bar_pct'] ?? 0)); ?>%;"></div>
                                        <?php if (!empty($weeklySummary['is_overloaded']) && (float) ($weeklySummary['overflow_bar_pct'] ?? 0) > 0): ?>
                                            <div class="cnm-rh-track-overflow"
                                                 id="cnmRhOverloadBarSegment"
                                                 style="width: <?php echo esc_attr((string) $weeklySummary['overflow_bar_pct']); ?>%;"></div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($weeklySummary['is_overloaded']) && !empty($weeklySummary['excess_label'])): ?>
                                        <div class="cnm-rh-overload-badge" id="cnmRhOverloadBadge">
                                            <span aria-hidden="true">&#9888;</span>
                                            <span><?php echo esc_html((string) $weeklySummary['excess_label']); ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <p class="cnm-rh-week-subcopy"><?php echo esc_html((string) $weeklySummary['status_subcopy']); ?></p>

                                    <?php if (!empty($weeklySummary['missing_duration_note'])): ?>
                                        <p class="cnm-rh-partial-note" id="cnmRhMissingDurationNote">
                                            <?php echo esc_html((string) $weeklySummary['missing_duration_note']); ?>
                                        </p>
                                    <?php endif; ?>

                                    <?php if (!empty($weeklySummary['today_line'])): ?>
                                        <div class="cnm-rh-today-summary" id="cnmRhTodaySummaryLine">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                            </svg>
                                            <span><?php echo esc_html((string) $weeklySummary['today_line']); ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!$isParentView): ?>
                                        <div class="cnm-rh-actions">
                                            <?php if (!empty($weeklySummary['primary_link'])): ?>
                                                <a class="cnm-rh-btn cnm-rh-btn-outline-gold"
                                                   id="cnmRhOpenWeeklyPlannerBtn"
                                                   href="<?php echo esc_url((string) $weeklySummary['primary_link']['url']); ?>">
                                                    <span><?php echo esc_html((string) $weeklySummary['primary_link']['label']); ?></span>
                                                    <span aria-hidden="true">&rarr;</span>
                                                </a>
                                            <?php endif; ?>

                                            <?php if (!empty($weeklySummary['availability_action'])): ?>
                                                <a class="cnm-rh-btn cnm-rh-btn-secondary cnm-rh-btn-full"
                                                   id="cnmRhSetAvailabilityBtn"
                                                   href="<?php echo esc_url((string) $weeklySummary['availability_action']['url']); ?>">
                                                    <span><?php echo esc_html((string) $weeklySummary['availability_action']['label']); ?></span>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>

                        <?php if ($guidance !== null): ?>
                            <!-- D. GUIDANCE CARD (Immediately below Weekly Summary on mobile; compact unavailable state, zero fake play controls) -->
                            <?php
                            $guidanceKind = (string) ($guidance['kind'] ?? 'strategy_unavailable');
                            $isGuidanceUnavailable = in_array($guidanceKind, ['strategy_unavailable', 'unavailable'], true);
                            $hasPlayableMedia = !empty($guidance['has_playable_media']);
                            ?>
                            <section class="cnm-rh-card"
                                     id="cnmRhGuidanceCard"
                                     data-guidance-kind="<?php echo esc_attr($guidanceKind); ?>"
                                     data-has-playable-media="<?php echo $hasPlayableMedia ? '1' : '0'; ?>"
                                     aria-labelledby="cnmRhGuidanceTitle">
                                <?php if (!empty($guidance['eyebrow'])): ?>
                                    <div class="cnm-rh-card-eyebrow" id="cnmRhGuidanceEyebrow"><?php echo esc_html((string) $guidance['eyebrow']); ?></div>
                                <?php endif; ?>

                                <?php if (!$isGuidanceUnavailable && !empty($guidance['has_media']) && !empty($guidance['thumbnail_url'])): ?>
                                    <div class="cnm-rh-guidance-visual" aria-hidden="true">
                                        <img src="<?php echo esc_url((string) $guidance['thumbnail_url']); ?>" alt="">
                                    </div>
                                <?php endif; ?>

                                <div class="cnm-rh-guidance-header">
                                    <span class="cnm-rh-guidance-icon<?php echo $isGuidanceUnavailable ? ' cnm-rh-guidance-icon--unavailable' : ''; ?>" aria-hidden="true">
                                        <?php if ($isGuidanceUnavailable): ?>
                                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="9"/><path d="M12 8h.01"/><path d="M11 12h1v4h1"/>
                                            </svg>
                                        <?php elseif ($guidanceKind === 'mentor_feedback' || $guidanceKind === 'mentor_available'): ?>
                                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                            </svg>
                                        <?php elseif ($guidanceKind === 'live_strategy_session'): ?>
                                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                            </svg>
                                        <?php elseif ($hasPlayableMedia): ?>
                                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <polygon points="6 4 20 12 6 20 6 4"/>
                                            </svg>
                                        <?php else: ?>
                                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                                            </svg>
                                        <?php endif; ?>
                                    </span>

                                    <div class="cnm-rh-guidance-body">
                                        <h2 class="cnm-rh-card-title-sm" id="cnmRhGuidanceTitle"><?php echo esc_html((string) $guidance['title']); ?></h2>
                                        <?php if (!empty($guidance['meta_line'])): ?>
                                            <p class="cnm-rh-guidance-meta" id="cnmRhGuidanceMeta"><?php echo esc_html((string) $guidance['meta_line']); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($guidance['description'])): ?>
                                            <p class="cnm-rh-guidance-desc" id="cnmRhGuidanceDesc"><?php echo esc_html((string) $guidance['description']); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($guidance['action'])): ?>
                                            <a class="cnm-rh-gold-link"
                                               id="cnmRhGuidanceLink"
                                               href="<?php echo esc_url((string) $guidance['action']['url']); ?>">
                                                <span><?php echo esc_html((string) $guidance['action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </section>
                        <?php endif; ?>

                    </div>
                </div>

                <?php if ($momentum !== null): ?>
                    <!-- E. MOMENTUM STRIP (Consistency & Recent Win) -->
                    <section class="cnm-rh-momentum" id="cnmRhMomentumStrip" aria-label="Consistency and recent wins">
                        <div class="cnm-rh-momentum-items">
                            <?php if (!empty($momentum['has_evidence'])): ?>
                                <?php if (!empty($momentum['streak_label'])): ?>
                                    <div class="cnm-rh-momentum-item" id="cnmRhStreakText">
                                        <span class="cnm-rh-momentum-icon" style="color: var(--rh-gold-text);" aria-hidden="true">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                                            </svg>
                                        </span>
                                        <span class="cnm-rh-momentum-body">
                                            <span><?php echo esc_html((string) $momentum['streak_label']); ?></span>
                                        </span>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($momentum['streak_label']) && !empty($momentum['recent_win'])): ?>
                                    <span class="cnm-rh-momentum-divider" aria-hidden="true"></span>
                                <?php endif; ?>

                                <?php if (!empty($momentum['recent_win']) && is_array($momentum['recent_win'])): ?>
                                    <div class="cnm-rh-momentum-item" id="cnmRhRecentWinText">
                                        <span class="cnm-rh-momentum-icon" style="color: var(--rh-emerald);" aria-hidden="true">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>
                                            </svg>
                                        </span>
                                        <span class="cnm-rh-momentum-body">
                                            <span>Recent win: <?php echo esc_html((string) $momentum['recent_win']['title']); ?></span>
                                            <?php if (!empty($momentum['recent_win']['evidence_label'])): ?>
                                                <span class="cnm-rh-provenance-tag"><?php echo esc_html((string) $momentum['recent_win']['evidence_label']); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="cnm-rh-momentum-item" id="cnmRhMomentumEmptyText">
                                    <span class="cnm-rh-momentum-icon" style="color: var(--rh-gold-text);" aria-hidden="true">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                                        </svg>
                                    </span>
                                    <span class="cnm-rh-momentum-body">
                                        <span><?php echo esc_html((string) ($momentum['empty_copy'] ?? 'Your wins and consistency will appear as you begin.')); ?></span>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($momentum['wins_link'])): ?>
                            <a class="cnm-rh-gold-link"
                               id="cnmRhViewWinsLink"
                               style="margin-top: 0;"
                               href="<?php echo esc_url((string) $momentum['wins_link']['url']); ?>">
                                <span><?php echo esc_html((string) $momentum['wins_link']['label']); ?></span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <!-- Progressively Disclosed Execution Velocity & Quick Launch Tools -->
                <div class="cnm-progressive-drawer" id="cnmRhQuickToolsDrawer" data-drawer-id="refocus-quick-tools">
                    <button type="button"
                            class="cnm-progressive-drawer__toggle"
                            aria-expanded="false"
                            aria-controls="cnmRhQuickToolsDrawerBody"
                            style="min-height: 44px; font-size: 14px;">
                        <span class="cnm-progressive-drawer__label">More REFOCUS Execution Tools (25m Sprint, Daily Missions, Weekly Planner, Mock Autopsy)</span>
                        <span class="cnm-progressive-drawer__caret" style="font-size: 14px;" aria-hidden="true">Expand &#9662;</span>
                    </button>
                    <div class="cnm-progressive-drawer__body" id="cnmRhQuickToolsDrawerBody">
                        <section class="cnm-rh-velocity-strip" id="cnmRhVelocityStrip" aria-label="Execution velocity and quick launch">
                            <div class="cnm-rh-vel-meta">
                                <div class="cnm-rh-vel-eyebrow">Execution Velocity &amp; Energy Alignment</div>
                                <div class="cnm-rh-vel-stats">
                                    <span class="cnm-rh-vel-headline" id="cnmRhVelocityHeadline"><?php echo esc_html($velHeadline); ?></span>
                                    <span class="cnm-rh-vel-pill"><?php echo esc_html($velTodayBadge); ?></span>
                                    <?php if ($velStreakBadge !== ''): ?>
                                        <span class="cnm-rh-vel-pill cnm-rh-vel-pill--gold"><?php echo esc_html($velStreakBadge); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="cnm-rh-vel-actions">
                                <a class="cnm-rh-vel-btn cnm-rh-vel-btn--primary" id="cnmRhCmdFocusBtn" href="<?php echo esc_url($cmdFocusUrl); ?>">
                                    <?php echo $isParentView ? 'View Focus Blocks' : '&#9889; Launch 25m Sprint'; ?>
                                </a>
                                <a class="cnm-rh-vel-btn" id="cnmRhCmdMissionsBtn" href="<?php echo esc_url($cmdMissionsUrl); ?>">Daily Missions</a>
                                <a class="cnm-rh-vel-btn" id="cnmRhCmdPlannerBtn" href="<?php echo esc_url($cmdPlannerUrl); ?>">Weekly Planner</a>
                                <a class="cnm-rh-vel-btn" id="cnmRhCmdAutopsyBtn" href="<?php echo esc_url($cmdAutopsyUrl); ?>">Mock Autopsy</a>
                            </div>
                        </section>
                    </div>
                </div>

            <?php endif; ?>

        </main>
    </div>
</div>

<script>
(function () {
    'use strict';

    var shell = document.getElementById('cnmRhShell');
    if (!shell) {
        return;
    }

    // Progressive disclosure drawer toggles
    shell.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var drawer = btn.closest('.cnm-progressive-drawer');
            if (!drawer) { return; }
            var open = drawer.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var caret = btn.querySelector('.cnm-progressive-drawer__caret');
            if (caret) { caret.textContent = open ? 'Collapse \u25B4' : 'Expand \u25BE'; }
        });
    });

    // 1. Bounded Retry & Non-Destructive Error Recovery
    var restUrl = shell.getAttribute('data-rest-url') || '';
    var restNonce = shell.getAttribute('data-rest-nonce') || '';
    var retryBtn = document.getElementById('cnmRhRetryBtn');
    var refreshBtn = document.getElementById('cnmRhRefreshBtn');
    var banner = document.getElementById('cnmRhStatusBanner');
    var bannerText = document.getElementById('cnmRhStatusText');
    var bannerRetryBtn = document.getElementById('cnmRhBannerRetryBtn');

    var MAX_RETRIES = 3;
    var retryAttempts = 0;
    var inFlight = false;

    function showBanner(kind, message, showRetryButton) {
        if (!banner || !bannerText) {
            return;
        }
        banner.className = 'cnm-rh-status-banner is-visible ' + (kind === 'error' ? 'is-error' : 'is-loading');
        banner.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        bannerText.textContent = message;
        if (bannerRetryBtn) {
            bannerRetryBtn.style.display = showRetryButton ? 'inline-flex' : 'none';
            bannerRetryBtn.disabled = retryAttempts >= MAX_RETRIES;
        }
    }

    function hideBanner() {
        if (!banner) {
            return;
        }
        banner.className = 'cnm-rh-status-banner';
    }

    function requestHomeVerification(isRetryClick) {
        if (inFlight || !restUrl) {
            return;
        }
        if (isRetryClick && retryAttempts >= MAX_RETRIES) {
            showBanner('error', 'Maximum retry attempts reached (' + MAX_RETRIES + ' of ' + MAX_RETRIES + '). Your saved plan is untouched — please reload the page shortly.', false);
            if (retryBtn) {
                retryBtn.disabled = true;
            }
            return;
        }

        if (isRetryClick) {
            retryAttempts += 1;
        }

        inFlight = true;
        if (retryBtn) {
            retryBtn.disabled = true;
        }
        if (refreshBtn) {
            refreshBtn.disabled = true;
        }

        showBanner(
            'loading',
            isRetryClick
                ? ('Checking your saved REFOCUS plan (attempt ' + retryAttempts + ' of ' + MAX_RETRIES + ')...')
                : 'Refreshing your REFOCUS Overview...',
            false
        );

        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timeoutId = controller ? setTimeout(function () { controller.abort(); }, 10000) : null;

        fetch(restUrl + window.location.search, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-WP-Nonce': restNonce
            },
            signal: controller ? controller.signal : undefined
        })
        .then(function (resp) {
            if (timeoutId) {
                clearTimeout(timeoutId);
            }
            return resp.json().catch(function () { return null; }).then(function (body) {
                return { ok: resp.ok, status: resp.status, body: body };
            });
        })
        .then(function (res) {
            inFlight = false;
            if (refreshBtn) {
                refreshBtn.disabled = false;
            }

            if (res.ok && res.body && res.body.status === 'ok') {
                retryAttempts = 0;
                showBanner('loading', 'Connected. Loading your current REFOCUS Overview...', false);
                window.location.reload();
                return;
            }

            var errMsg = (res.body && (res.body.error_message || res.body.error))
                ? String(res.body.error_message || res.body.error)
                : 'Unable to reach REFOCUS planning data right now. Your existing saved data is preserved.';
            var canRetryMore = retryAttempts < MAX_RETRIES;
            if (retryBtn) {
                retryBtn.disabled = !canRetryMore;
            }
            showBanner(
                'error',
                canRetryMore
                    ? (errMsg + ' (Retry ' + retryAttempts + ' of ' + MAX_RETRIES + ' available)')
                    : (errMsg + ' (Maximum ' + MAX_RETRIES + ' retries reached)'),
                canRetryMore
            );
        })
        .catch(function () {
            if (timeoutId) {
                clearTimeout(timeoutId);
            }
            inFlight = false;
            if (refreshBtn) {
                refreshBtn.disabled = false;
            }
            var canRetryMore = retryAttempts < MAX_RETRIES;
            if (retryBtn) {
                retryBtn.disabled = !canRetryMore;
            }
            showBanner(
                'error',
                canRetryMore
                    ? 'Network error while checking your REFOCUS plan. Existing displayed state is preserved.'
                    : 'Network error persisted after ' + MAX_RETRIES + ' attempts. Your saved data remains intact.',
                canRetryMore
            );
        });
    }

    if (retryBtn) {
        retryBtn.addEventListener('click', function () {
            requestHomeVerification(true);
        });
    }
    if (bannerRetryBtn) {
        bannerRetryBtn.addEventListener('click', function () {
            requestHomeVerification(true);
        });
    }
    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            hideBanner();
            requestHomeVerification(false);
        });
    }
})();
</script>
</body>
</html>
