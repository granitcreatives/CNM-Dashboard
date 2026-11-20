<?php
/**
 * Shared Admin Navigation Header Partial
 *
 * Provides a unified, role/capability-aware navigation header across all verified CNM admin consoles:
 * - Overview (/admin)
 * - Curriculum (/admin/courses)
 * - Identities & Import (/admin/identities)
 * - Orders & Admissions (/admin/orders)
 * - Doubt Desk (/admin/doubts)
 * - Live Sessions (/admin/live-sessions)
 * - Beta Operations (/admin/beta)
 *
 * Preserves existing page titles, actions, and server-side authorization.
 *
 * @var string|null $activeTab Currently active tab key (optional; auto-detected if not passed)
 * @var string|null $pageTitle Explicit page title override (optional)
 * @var string|null $pageSubtitle Explicit page subtitle override (optional)
 */

if (!defined('ABSPATH')) {
    exit;
}

$currentUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';

if (empty($activeTab)) {
    if (strpos($currentUri, '/admin/courses') !== false) {
        $activeTab = 'curriculum';
    } elseif (strpos($currentUri, '/admin/identities') !== false) {
        $activeTab = 'identities';
    } elseif (strpos($currentUri, '/admin/orders') !== false) {
        $activeTab = 'orders';
    } elseif (strpos($currentUri, '/admin/doubts') !== false) {
        $activeTab = 'doubts';
    } elseif (strpos($currentUri, '/admin/mentoring') !== false) {
        $activeTab = 'mentoring';
    } elseif (strpos($currentUri, '/admin/live-sessions') !== false) {
        $activeTab = 'live-sessions';
    } elseif (strpos($currentUri, '/admin/beta') !== false) {
        $activeTab = 'beta';
    } else {
        $activeTab = 'overview';
    }
}

$currentUser = wp_get_current_user();
$userId = get_current_user_id();
$roles = (array) ($currentUser ? $currentUser->roles : []);
$isAdmin = current_user_can('manage_options') || in_array('administrator', $roles, true);
$canCrm = $isAdmin || user_can($userId, 'manage_cnm_crm');
$canDoubts = $isAdmin || user_can($userId, 'manage_cnm_doubts') || in_array('tutor', $roles, true) || in_array('cnm_tutor', $roles, true);
$canMentoring = $isAdmin
    || user_can($userId, 'manage_cnm_mentoring')
    || user_can($userId, 'cnm_mentor')
    || user_can($userId, 'manage_cnm_doubts')
    || in_array('mentor', $roles, true)
    || in_array('tutor', $roles, true)
    || in_array('cnm_tutor', $roles, true)
    || in_array('instructor', $roles, true);

// Tab Definitions with explicit route mappings, groups, and capability gates
$allNavItems = [
    'overview' => [
        'label' => 'Overview',
        'group' => 'Operations',
        'url' => home_url('/admin'),
        'visible' => $isAdmin,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>',
    ],
    'curriculum' => [
        'label' => 'Curriculum',
        'group' => 'Operations',
        'url' => home_url('/admin/courses'),
        'visible' => $isAdmin,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>',
    ],
    'identities' => [
        'label' => 'Identities & Import',
        'group' => 'Operations',
        'url' => home_url('/admin/identities'),
        'visible' => $canCrm,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>',
    ],
    'orders' => [
        'label' => 'Orders & Admissions',
        'group' => 'Operations',
        'url' => home_url('/admin/orders'),
        'visible' => $isAdmin,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>',
    ],
    'doubts' => [
        'label' => 'Doubt Desk',
        'group' => 'Student Care',
        'url' => home_url('/admin/doubts'),
        'visible' => $canDoubts,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
    ],
    'mentoring' => [
        'label' => 'Mentoring',
        'group' => 'Student Care',
        'url' => home_url('/admin/mentoring'),
        'visible' => $canMentoring,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>',
    ],
    'live-sessions' => [
        'label' => 'Live Sessions',
        'group' => 'Student Care',
        'url' => home_url('/admin/live-sessions'),
        'visible' => $isAdmin,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>',
    ],
    'beta' => [
        'label' => 'Beta Operations',
        'group' => 'Platform',
        'url' => home_url('/admin/beta'),
        'visible' => $isAdmin,
        'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>',
    ],
];

$navGroups = ['Operations', 'Student Care', 'Platform'];

// Determine role badge label
$roleBadge = 'Staff';
if ($isAdmin) {
    $roleBadge = 'Administrator';
} elseif ($canDoubts || $canMentoring) {
    $roleBadge = 'Tutor / Mentor';
} elseif ($canCrm) {
    $roleBadge = 'CRM Operator';
}
$adminDisplayName = $currentUser ? (string) $currentUser->display_name : 'Staff';
?>
<style>
/* CNM Left-Sided Admin Dashboard Shell — Unified Navy/Gold Executive Studio */
body.cnm-has-admin-sidebar {
    padding-left: 248px !important;
    padding-top: 0 !important;
    padding-right: 0 !important;
    margin: 0 !important;
    box-sizing: border-box;
    transition: padding-left 0.18s ease;
}
body.cnm-has-admin-sidebar.cnm-admin-sidebar-collapsed {
    padding-left: 64px !important;
}

aside.cnm-admin-shell-header.cnm-admin-sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 248px;
    background: #0B1220 !important;
    border-right: 1px solid #1E2D45 !important;
    border-bottom: 0 !important;
    color: #F4F7FC;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    z-index: 200;
    display: flex !important;
    flex-direction: column;
    box-sizing: border-box;
    transition: width 0.18s ease;
    overflow: hidden;
}
body.cnm-admin-sidebar-collapsed aside.cnm-admin-shell-header.cnm-admin-sidebar {
    width: 64px;
}

.cnm-admin-topbar {
    order: 1;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 14px 14px;
    border-bottom: 1px solid #1E2D45;
    gap: 8px;
    box-sizing: border-box;
    flex-shrink: 0;
}
body.cnm-admin-sidebar-collapsed .cnm-admin-topbar {
    justify-content: center;
    padding: 14px 8px;
    flex-direction: column;
    gap: 10px;
}

.cnm-admin-brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: inherit;
    min-width: 0;
}
.cnm-admin-monogram {
    width: 34px;
    height: 34px;
    border: 1px solid #F2B84B;
    color: #F2B84B;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Inter', 'Manrope', sans-serif;
    font-weight: 800;
    font-size: 16px;
    border-radius: 6px;
    background: rgba(242, 184, 75, 0.12);
    flex-shrink: 0;
}
.cnm-admin-brand-copy {
    min-width: 0;
}
.cnm-admin-brand-text {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    font-weight: 800;
    font-size: 14.5px;
    letter-spacing: -0.01em;
    color: #F4F7FC;
    line-height: 1.2;
    display: block;
    white-space: nowrap;
}
.cnm-admin-brand-sub {
    font-size: 9.5px;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    color: #F2B84B;
    font-weight: 700;
    display: block;
    line-height: 1.25;
    margin-top: 2px;
    white-space: nowrap;
}

.cnm-admin-collapse-btn {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.10);
    color: #9FB0C7;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: all 0.15s ease;
}
.cnm-admin-collapse-btn:hover,
.cnm-admin-collapse-btn:focus-visible {
    color: #F2B84B;
    border-color: rgba(242, 184, 75, 0.4);
    background: rgba(242, 184, 75, 0.10);
}
body.cnm-admin-sidebar-collapsed .cnm-admin-collapse-btn svg {
    transform: rotate(180deg);
}

.cnm-admin-nav-bar {
    order: 2;
    flex: 1 1 auto;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 12px 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    box-sizing: border-box;
    scrollbar-width: thin;
    scrollbar-color: #1E2D45 transparent;
}
.cnm-admin-nav-group-label {
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.09em;
    text-transform: uppercase;
    color: #64748B;
    padding: 10px 10px 4px;
    margin-top: 4px;
    user-select: none;
}
.cnm-admin-nav-group-label:first-child {
    margin-top: 0;
    padding-top: 4px;
}

nav.cnm-admin-nav-bar a.cnm-admin-nav-item,
.cnm-admin-nav-bar a.cnm-admin-nav-item,
.cnm-admin-nav-item {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 40px;
    margin: 0 !important;
    padding: 8px 11px;
    font-size: 13px;
    font-weight: 500;
    color: #9FB0C7;
    text-decoration: none;
    white-space: nowrap;
    border-top: 0 !important;
    border-right: 0 !important;
    border-bottom: 0 !important;
    border-left: 3px solid transparent !important;
    border-radius: 7px !important;
    transition: all 0.16s ease;
    flex-shrink: 0;
    box-sizing: border-box;
}
.cnm-admin-nav-bar a.cnm-admin-nav-item:hover,
.cnm-admin-nav-item:hover {
    color: #F4F7FC;
    background: rgba(255, 255, 255, 0.05);
}
.cnm-admin-nav-bar a.cnm-admin-nav-item:focus-visible,
.cnm-admin-nav-item:focus-visible {
    outline: 2px solid #F2B84B;
    outline-offset: -2px;
    color: #F2B84B;
}
nav.cnm-admin-nav-bar a.cnm-admin-nav-item.active,
.cnm-admin-nav-bar a.cnm-admin-nav-item.active,
.cnm-admin-nav-item.active {
    color: #F2B84B !important;
    font-weight: 700;
    border-left: 3px solid #F2B84B !important;
    border-bottom: 0 !important;
    background: rgba(242, 184, 75, 0.12) !important;
}
.cnm-admin-nav-item .nav-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    flex-shrink: 0;
    opacity: 0.85;
    line-height: 1;
}
.cnm-admin-nav-item.active .nav-icon {
    opacity: 1;
}

.cnm-admin-user-meta {
    order: 3;
    margin-top: auto;
    border-top: 1px solid #1E2D45;
    padding: 14px 14px 16px;
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    background: rgba(7, 14, 27, 0.45);
    flex-shrink: 0;
    box-sizing: border-box;
}
.cnm-admin-user-head {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}
.cnm-admin-role-badge {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    padding: 3px 7px;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    background: #111A2B;
    color: #9FB0C7;
    border: 1px solid #2B3B52;
    white-space: nowrap;
}
.cnm-admin-role-badge.admin {
    background: rgba(242, 184, 75, 0.12);
    color: #F2B84B;
    border-color: rgba(242, 184, 75, 0.35);
}
.cnm-admin-user-name {
    font-size: 13px;
    color: #E2E8F0;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.cnm-admin-signout-btn {
    min-height: 36px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    font-size: 12.5px;
    font-weight: 600;
    color: #CBD5E1;
    text-decoration: none;
    padding: 0 12px;
    border-radius: 7px;
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.04);
    transition: all 0.18s ease;
    box-sizing: border-box;
    white-space: nowrap;
}
.cnm-admin-signout-btn:hover,
.cnm-admin-signout-btn:focus-visible {
    background: rgba(255, 255, 255, 0.10);
    border-color: rgba(255, 255, 255, 0.28);
    color: #FFFFFF;
    outline: 2px solid #F2B84B;
    outline-offset: 2px;
}

/* Collapsed Desktop Rail (64px icon-only) */
body.cnm-admin-sidebar-collapsed .cnm-admin-brand-copy,
body.cnm-admin-sidebar-collapsed .cnm-admin-nav-group-label,
body.cnm-admin-sidebar-collapsed .cnm-admin-nav-label,
body.cnm-admin-sidebar-collapsed .cnm-admin-user-head,
body.cnm-admin-sidebar-collapsed .cnm-admin-signout-label {
    display: none !important;
}
body.cnm-admin-sidebar-collapsed .cnm-admin-nav-bar {
    padding: 10px 6px;
    align-items: center;
}
body.cnm-admin-sidebar-collapsed nav.cnm-admin-nav-bar a.cnm-admin-nav-item {
    justify-content: center;
    padding: 8px;
    width: 44px;
}
body.cnm-admin-sidebar-collapsed .cnm-admin-user-meta {
    padding: 10px 8px;
    align-items: center;
}
body.cnm-admin-sidebar-collapsed .cnm-admin-signout-btn {
    width: 40px;
    padding: 0;
}

/* Tablet & Mobile (<= 1024px): Clean Top Header + Horizontally Scrollable Tab Strip */
@media (max-width: 1024px) {
    body.cnm-has-admin-sidebar,
    body.cnm-has-admin-sidebar.cnm-admin-sidebar-collapsed {
        padding-left: 0 !important;
    }
    aside.cnm-admin-shell-header.cnm-admin-sidebar,
    body.cnm-admin-sidebar-collapsed aside.cnm-admin-shell-header.cnm-admin-sidebar {
        position: relative;
        top: auto;
        left: auto;
        bottom: auto;
        width: 100% !important;
        height: auto;
        border-right: 0 !important;
        border-bottom: 1px solid #1E2D45 !important;
        flex-direction: row;
        flex-wrap: wrap;
        align-items: center;
        overflow: visible;
    }
    .cnm-admin-collapse-btn,
    .cnm-admin-nav-group-label {
        display: none !important;
    }
    body.cnm-admin-sidebar-collapsed .cnm-admin-brand-copy,
    body.cnm-admin-sidebar-collapsed .cnm-admin-nav-label,
    body.cnm-admin-sidebar-collapsed .cnm-admin-user-head,
    body.cnm-admin-sidebar-collapsed .cnm-admin-signout-label {
        display: block !important;
    }
    .cnm-admin-topbar {
        order: 1;
        flex: 1 1 auto;
        border-bottom: 0;
        padding: 10px 14px;
        min-width: 0;
    }
    .cnm-admin-user-meta {
        order: 2;
        margin-top: 0;
        border-top: 0;
        padding: 8px 14px;
        flex-direction: row;
        align-items: center;
        background: transparent;
        gap: 8px;
    }
    .cnm-admin-user-head {
        flex-direction: row;
        align-items: center;
        gap: 8px;
    }
    .cnm-admin-user-name {
        max-width: 130px;
        font-size: 12px;
    }
    .cnm-admin-nav-bar {
        order: 3;
        width: 100%;
        flex: 0 0 100%;
        flex-direction: row;
        align-items: center;
        gap: 2px;
        padding: 0 10px;
        border-top: 1px solid #1E2D45;
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
    }
    nav.cnm-admin-nav-bar a.cnm-admin-nav-item,
    body.cnm-admin-sidebar-collapsed nav.cnm-admin-nav-bar a.cnm-admin-nav-item {
        width: auto;
        padding: 10px 12px;
        font-size: 12.5px;
        gap: 6px;
        border-left: 0 !important;
        border-bottom: 2px solid transparent !important;
        border-radius: 6px 6px 0 0 !important;
    }
    nav.cnm-admin-nav-bar a.cnm-admin-nav-item.active {
        border-left: 0 !important;
        border-bottom: 2px solid #F2B84B !important;
        background: linear-gradient(180deg, rgba(242, 184, 75, 0.03) 0%, rgba(242, 184, 75, 0.11) 100%) !important;
    }
}

@media (max-width: 480px) {
    .cnm-admin-topbar {
        padding: 8px 10px;
    }
    .cnm-admin-monogram {
        width: 28px;
        height: 28px;
        font-size: 14px;
    }
    .cnm-admin-brand-text {
        font-size: 13.5px;
    }
    .cnm-admin-brand-sub {
        font-size: 8.5px;
    }
    .cnm-admin-user-meta {
        width: 100%;
        justify-content: space-between;
        padding: 4px 10px 8px;
    }
    .cnm-admin-user-name {
        max-width: 110px;
        font-size: 11.5px;
    }
    .cnm-admin-signout-btn {
        min-height: 34px;
        padding: 0 10px;
        font-size: 11.5px;
    }
}
</style>

<aside class="cnm-admin-shell-header cnm-admin-sidebar" role="banner">
    <div class="cnm-admin-topbar">
        <a href="<?php echo esc_url(home_url('/admin')); ?>" class="cnm-admin-brand" title="CNM Admin Overview">
            <span class="cnm-admin-monogram">C</span>
            <div class="cnm-admin-brand-copy">
                <span class="cnm-admin-brand-text">CNM Administration</span>
                <span class="cnm-admin-brand-sub">Platform Switchboard</span>
            </div>
        </a>
        <button type="button" id="cnmAdminSidebarToggle" class="cnm-admin-collapse-btn" aria-label="Toggle admin sidebar" aria-expanded="true" title="Collapse / expand sidebar">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
    </div>

    <nav class="cnm-admin-nav-bar" aria-label="Administrative Consoles">
        <?php foreach ($navGroups as $groupName): ?>
            <?php
            $groupItems = array_filter(
                $allNavItems,
                static fn($it) => !empty($it['visible']) && ($it['group'] ?? '') === $groupName
            );
            if (empty($groupItems)) {
                continue;
            }
            ?>
            <div class="cnm-admin-nav-group-label"><?php echo esc_html($groupName); ?></div>
            <?php foreach ($groupItems as $key => $item): ?>
                <?php $isItemActive = ($activeTab === $key); ?>
                <a href="<?php echo esc_url($item['url']); ?>"
                   id="adminNav_<?php echo esc_attr($key); ?>"
                   class="cnm-admin-nav-item <?php echo $isItemActive ? 'active' : ''; ?>"
                   title="<?php echo esc_attr($item['label']); ?>"
                   <?php echo $isItemActive ? 'aria-current="page"' : ''; ?>
                   data-nav-tab="<?php echo esc_attr($key); ?>">
                    <span class="nav-icon" aria-hidden="true"><?php echo $item['icon']; ?></span>
                    <span class="cnm-admin-nav-label"><?php echo esc_html($item['label']); ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="cnm-admin-user-meta">
        <div class="cnm-admin-user-head">
            <span class="cnm-admin-role-badge <?php echo $isAdmin ? 'admin' : ''; ?>">
                <?php echo esc_html($roleBadge); ?>
            </span>
            <span class="cnm-admin-user-name" title="<?php echo esc_attr($adminDisplayName); ?>">
                <?php echo esc_html($adminDisplayName); ?>
            </span>
        </div>
        <a href="<?php echo esc_url(home_url('/logout')); ?>" class="cnm-admin-signout-btn" title="Sign out of administration session">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span class="cnm-admin-signout-label">Sign Out</span>
        </a>
    </div>
</aside>

<script>
(function() {
    if (document.body) {
        document.body.classList.add('cnm-has-admin-sidebar');
        try {
            if (window.innerWidth >= 1025 && localStorage.getItem('cnm_admin_sidebar_collapsed') === '1') {
                document.body.classList.add('cnm-admin-sidebar-collapsed');
            }
        } catch (err) {}
    }
    var toggleBtn = document.getElementById('cnmAdminSidebarToggle');
    if (toggleBtn) {
        toggleBtn.setAttribute('aria-expanded', document.body.classList.contains('cnm-admin-sidebar-collapsed') ? 'false' : 'true');
        toggleBtn.addEventListener('click', function() {
            var isCollapsed = document.body.classList.toggle('cnm-admin-sidebar-collapsed');
            toggleBtn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
            try { localStorage.setItem('cnm_admin_sidebar_collapsed', isCollapsed ? '1' : '0'); } catch (err) {}
        });
    }
})();
</script>
