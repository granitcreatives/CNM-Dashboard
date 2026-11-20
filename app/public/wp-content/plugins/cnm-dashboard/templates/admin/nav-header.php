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

// Tab Definitions with explicit route mappings and capability gates
$allNavItems = [
    'overview' => [
        'label' => 'Overview',
        'url' => home_url('/admin'),
        'visible' => $isAdmin,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>',
    ],
    'curriculum' => [
        'label' => 'Curriculum',
        'url' => home_url('/admin/courses'),
        'visible' => $isAdmin,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>',
    ],
    'identities' => [
        'label' => 'Identities & Import',
        'url' => home_url('/admin/identities'),
        'visible' => $canCrm,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>',
    ],
    'orders' => [
        'label' => 'Orders & Admissions',
        'url' => home_url('/admin/orders'),
        'visible' => $isAdmin,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>',
    ],
    'doubts' => [
        'label' => 'Doubt Desk',
        'url' => home_url('/admin/doubts'),
        'visible' => $canDoubts,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
    ],
    'mentoring' => [
        'label' => 'Mentoring',
        'url' => home_url('/admin/mentoring'),
        'visible' => $canMentoring,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>',
    ],
    'live-sessions' => [
        'label' => 'Live Sessions',
        'url' => home_url('/admin/live-sessions'),
        'visible' => $isAdmin,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>',
    ],
    'beta' => [
        'label' => 'Beta Operations',
        'url' => home_url('/admin/beta'),
        'visible' => $isAdmin,
        'icon' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>',
    ],
];

// Determine role badge label
$roleBadge = 'Staff';
if ($isAdmin) {
    $roleBadge = 'Administrator';
} elseif ($canDoubts || $canMentoring) {
    $roleBadge = 'Tutor / Mentor';
} elseif ($canCrm) {
    $roleBadge = 'CRM Operator';
}
?>
<style>
/* CNM Admin Shell Navigation Styles — Unified Navy/Gold Executive Studio */
header.cnm-admin-shell-header,
.cnm-admin-shell-header {
    display: block !important;
    height: auto !important;
    min-height: 0 !important;
    padding: 0 !important;
    align-items: stretch;
    justify-content: flex-start;
    background: #0B1220 !important;
    border-bottom: 1px solid #1E2D45 !important;
    color: #F4F7FC;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    margin-bottom: 0;
    position: relative;
    z-index: 100;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}
.cnm-admin-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 9px 24px;
    border-bottom: 1px solid #1E2D45;
    flex-wrap: wrap;
    gap: 12px;
    box-sizing: border-box;
    max-width: 100%;
}
.cnm-admin-brand {
    display: inline-flex;
    align-items: center;
    gap: 12px;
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
.cnm-admin-brand-text {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    font-weight: 800;
    font-size: 15.5px;
    letter-spacing: -0.01em;
    color: #F4F7FC;
    line-height: 1.2;
    display: block;
}
.cnm-admin-brand-sub {
    font-size: 10px;
    letter-spacing: 1.4px;
    text-transform: uppercase;
    color: #F2B84B;
    font-weight: 700;
    display: block;
    line-height: 1.25;
    margin-top: 1px;
}
.cnm-admin-user-meta {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    min-width: 0;
    max-width: 100%;
}
.cnm-admin-role-badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 8px;
    border-radius: 5px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.05em;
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
    color: #CBD5E1;
    font-weight: 600;
    max-width: 240px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.cnm-admin-signout-btn {
    min-height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12.5px;
    font-weight: 600;
    color: #CBD5E1;
    text-decoration: none;
    padding: 0 13px;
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
.cnm-admin-nav-bar {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 0 20px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
    scrollbar-color: #1E2D45 transparent;
    box-sizing: border-box;
    max-width: 100%;
}
.cnm-admin-nav-bar::-webkit-scrollbar {
    height: 4px;
}
.cnm-admin-nav-bar::-webkit-scrollbar-thumb {
    background: #1E2D45;
    border-radius: 2px;
}
nav.cnm-admin-nav-bar a.cnm-admin-nav-item,
.cnm-admin-nav-bar a.cnm-admin-nav-item,
.cnm-admin-nav-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin: 0 !important;
    padding: 10px 13px;
    font-size: 13px;
    font-weight: 500;
    color: #9FB0C7;
    text-decoration: none;
    white-space: nowrap;
    border-top: 0 !important;
    border-left: 0 !important;
    border-right: 0 !important;
    border-bottom: 2px solid transparent !important;
    border-radius: 6px 6px 0 0 !important;
    transition: all 0.18s ease;
    flex-shrink: 0;
    box-sizing: border-box;
}
.cnm-admin-nav-bar a.cnm-admin-nav-item:hover,
.cnm-admin-nav-item:hover {
    color: #F4F7FC;
    background: rgba(255, 255, 255, 0.04);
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
    border-left: 0 !important;
    border-bottom: 2px solid #F2B84B !important;
    background: linear-gradient(180deg, rgba(242, 184, 75, 0.03) 0%, rgba(242, 184, 75, 0.11) 100%) !important;
}
.cnm-admin-nav-item .nav-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 15px;
    height: 15px;
    flex-shrink: 0;
    opacity: 0.85;
    line-height: 1;
}
.cnm-admin-nav-item.active .nav-icon {
    opacity: 1;
}
@media (max-width: 768px) {
    .cnm-admin-topbar {
        padding: 9px 14px;
        gap: 8px;
    }
    .cnm-admin-brand-text {
        font-size: 14px;
    }
    .cnm-admin-user-meta {
        gap: 8px;
    }
    .cnm-admin-user-name {
        max-width: 140px;
        font-size: 12px;
    }
    .cnm-admin-signout-btn {
        min-height: 36px;
        padding: 0 11px;
        font-size: 12px;
    }
    .cnm-admin-nav-bar {
        padding: 0 10px;
        gap: 2px;
    }
    .cnm-admin-nav-bar a.cnm-admin-nav-item,
    .cnm-admin-nav-item {
        padding: 10px 12px;
        font-size: 12px;
        gap: 6px;
    }
}
@media (max-width: 380px) {
    .cnm-admin-topbar {
        padding: 8px 10px;
        gap: 6px;
    }
    .cnm-admin-brand {
        gap: 8px;
    }
    .cnm-admin-monogram {
        width: 28px;
        height: 28px;
        font-size: 16px;
    }
    .cnm-admin-brand-text {
        font-size: 13.5px;
    }
    .cnm-admin-brand-sub {
        font-size: 9px;
        letter-spacing: 1.1px;
    }
    .cnm-admin-user-meta {
        width: 100%;
        justify-content: space-between;
        gap: 6px;
    }
    .cnm-admin-user-name {
        max-width: 108px;
        font-size: 11.5px;
    }
    .cnm-admin-signout-btn {
        min-height: 36px;
        padding: 0 10px;
        font-size: 11.5px;
    }
}
</style>

<header class="cnm-admin-shell-header" role="banner">
    <div class="cnm-admin-topbar">
        <a href="<?php echo esc_url(home_url('/admin')); ?>" class="cnm-admin-brand" title="CNM Admin Overview">
            <span class="cnm-admin-monogram">C</span>
            <div>
                <span class="cnm-admin-brand-text">CNM Administration</span>
                <span class="cnm-admin-brand-sub">Platform Switchboard</span>
            </div>
        </a>

        <div class="cnm-admin-user-meta">
            <span class="cnm-admin-role-badge <?php echo $isAdmin ? 'admin' : ''; ?>">
                <?php echo esc_html($roleBadge); ?>
            </span>
            <span class="cnm-admin-user-name">
                <?php echo esc_html($currentUser ? $currentUser->display_name : 'Staff'); ?>
            </span>
            <a href="<?php echo esc_url(home_url('/logout')); ?>" class="cnm-admin-signout-btn" title="Sign out of administration session">
                Sign Out
            </a>
        </div>
    </div>

    <nav class="cnm-admin-nav-bar" aria-label="Administrative Consoles">
        <?php foreach ($allNavItems as $key => $item): ?>
            <?php if (!empty($item['visible'])): ?>
                <?php $isItemActive = ($activeTab === $key); ?>
                <a href="<?php echo esc_url($item['url']); ?>"
                   id="adminNav_<?php echo esc_attr($key); ?>"
                   class="cnm-admin-nav-item <?php echo $isItemActive ? 'active' : ''; ?>"
                   <?php echo $isItemActive ? 'aria-current="page"' : ''; ?>
                   data-nav-tab="<?php echo esc_attr($key); ?>">
                    <span class="nav-icon" aria-hidden="true"><?php echo $item['icon']; ?></span>
                    <span><?php echo esc_html($item['label']); ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
</header>
