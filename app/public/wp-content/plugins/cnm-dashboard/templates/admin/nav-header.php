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
        'icon' => '&#9638;',
    ],
    'curriculum' => [
        'label' => 'Curriculum',
        'url' => home_url('/admin/courses'),
        'visible' => $isAdmin,
        'icon' => '&#128218;',
    ],
    'identities' => [
        'label' => 'Identities & Import',
        'url' => home_url('/admin/identities'),
        'visible' => $canCrm,
        'icon' => '&#128101;',
    ],
    'orders' => [
        'label' => 'Orders & Admissions',
        'url' => home_url('/admin/orders'),
        'visible' => $isAdmin,
        'icon' => '&#128179;',
    ],
    'doubts' => [
        'label' => 'Doubt Desk',
        'url' => home_url('/admin/doubts'),
        'visible' => $canDoubts,
        'icon' => '&#128172;',
    ],
    'mentoring' => [
        'label' => 'Mentoring',
        'url' => home_url('/admin/mentoring'),
        'visible' => $canMentoring,
        'icon' => '&#127891;',
    ],
    'live-sessions' => [
        'label' => 'Live Sessions',
        'url' => home_url('/admin/live-sessions'),
        'visible' => $isAdmin,
        'icon' => '&#127916;',
    ],
    'beta' => [
        'label' => 'Beta Operations',
        'url' => home_url('/admin/beta'),
        'visible' => $isAdmin,
        'icon' => '&#9881;',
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
/* CNM Admin Shell Navigation Styles */
.cnm-admin-shell-header {
    background: #141715;
    border-bottom: 1px solid #2c302c;
    color: #f1f0e9;
    font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    margin-bottom: 24px;
    position: relative;
    z-index: 100;
}
.cnm-admin-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 24px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
    flex-wrap: wrap;
    gap: 12px;
}
.cnm-admin-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    text-decoration: none;
    color: inherit;
}
.cnm-admin-monogram {
    width: 32px;
    height: 32px;
    border: 1px solid #dfc182;
    color: #dfc182;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: Georgia, serif;
    font-weight: 700;
    font-size: 18px;
    border-radius: 4px;
    background: rgba(223, 193, 130, 0.08);
}
.cnm-admin-brand-text {
    font-family: 'Manrope', 'DM Sans', sans-serif;
    font-weight: 800;
    font-size: 16px;
    letter-spacing: 0.5px;
    color: #f1f0e9;
}
.cnm-admin-brand-sub {
    font-size: 10px;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    color: #dfc182;
    display: block;
}
.cnm-admin-user-meta {
    display: flex;
    align-items: center;
    gap: 16px;
}
.cnm-admin-role-badge {
    display: inline-flex;
    align-items: center;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    background: #2a3028;
    color: #b3cfac;
    border: 1px solid #3c483a;
}
.cnm-admin-role-badge.admin {
    background: #373123;
    color: #dfc182;
    border-color: #554830;
}
.cnm-admin-user-name {
    font-size: 13px;
    color: #a3aaa1;
    font-weight: 500;
}
.cnm-admin-signout-btn {
    font-size: 12px;
    color: #ef4444;
    text-decoration: none;
    padding: 5px 10px;
    border-radius: 4px;
    border: 1px solid rgba(239, 68, 68, 0.3);
    transition: all 0.18s ease;
}
.cnm-admin-signout-btn:hover,
.cnm-admin-signout-btn:focus-visible {
    background: rgba(239, 68, 68, 0.15);
    border-color: #ef4444;
    outline: 2px solid #dfc182;
    outline-offset: 2px;
}
.cnm-admin-nav-bar {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 0 20px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
    scrollbar-color: #2c302c transparent;
}
.cnm-admin-nav-bar::-webkit-scrollbar {
    height: 4px;
}
.cnm-admin-nav-bar::-webkit-scrollbar-thumb {
    background: #2c302c;
    border-radius: 2px;
}
.cnm-admin-nav-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 16px;
    font-size: 13px;
    font-weight: 500;
    color: #a3aaa1;
    text-decoration: none;
    white-space: nowrap;
    border-bottom: 2px solid transparent;
    transition: all 0.18s ease;
    border-radius: 4px 4px 0 0;
}
.cnm-admin-nav-item:hover {
    color: #f1f0e9;
    background: rgba(255, 255, 255, 0.03);
}
.cnm-admin-nav-item:focus-visible {
    outline: 2px solid #dfc182;
    outline-offset: -2px;
    color: #dfc182;
}
.cnm-admin-nav-item.active {
    color: #dfc182;
    font-weight: 700;
    border-bottom-color: #dfc182;
    background: #222721;
}
.cnm-admin-nav-item .nav-icon {
    font-size: 14px;
    opacity: 0.8;
}
@media (max-width: 768px) {
    .cnm-admin-topbar {
        padding: 10px 14px;
    }
    .cnm-admin-brand-text {
        font-size: 14px;
    }
    .cnm-admin-nav-bar {
        padding: 0 10px;
        gap: 2px;
    }
    .cnm-admin-nav-item {
        padding: 10px 12px;
        font-size: 12px;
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
