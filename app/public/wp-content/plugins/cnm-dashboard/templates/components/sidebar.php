<?php
/**
 * Component: Sidebar Navigation Layout
 * 
 * Variables:
 * - $dto: DashboardDTO
 * - $active_target: string (optional)
 */
$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$showRise = $authz->hasStudentProductAccess($dto->studentId, 'rise');
$showRewire = $authz->hasStudentProductAccess($dto->studentId, 'rewire');
$showRefocus = $authz->hasStudentProductAccess($dto->studentId, 'refocus');

// Guess active target based on current URL path if not explicitly provided
if (!isset($active_target) || empty($active_target)) {
    $path = $_SERVER['REQUEST_URI'];
    if (strpos($path, '/tests/history') !== false) {
        $active_target = 'test-history';
    } elseif (strpos($path, '/tests/add') !== false) {
        $active_target = 'add-test';
    } elseif (strpos($path, '/tests/') !== false) {
        $active_target = 'test-history';
    } elseif (strpos($path, '/refocus') !== false) {
        $active_target = 'refocus';
    } else {
        $active_target = 'dashboard';
    }
}
?>
<style>
/* Sidebar Container & Flex Pinning */
.cnm-sidebar {
    height: 100vh;
    max-height: 100vh;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    padding: 20px 12px 16px 12px;
    overflow: hidden;
}

.cnm-sidebar-brand {
    flex-shrink: 0;
    padding: 0 8px 16px 8px;
}

.cnm-sidebar-bottom-card {
    flex-shrink: 0;
    margin-top: auto;
    width: 100%;
    box-sizing: border-box;
    padding: 14px 16px;
}

/* Sidebar Nav Scroll Area: vertical scrolling preserved, scrollbars hidden */
.cnm-sidebar-nav {
    flex: 1 1 auto;
    min-height: 0;
    width: 100%;
    box-sizing: border-box;
    overflow-y: auto;
    overflow-x: hidden;
    scrollbar-width: none; /* Firefox */
    -ms-overflow-style: none; /* IE and Edge */
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 0 2px 8px 2px;
}

/* Scoped WebKit scrollbar suppression (only sidebar nav) */
.cnm-sidebar-nav::-webkit-scrollbar {
    display: none !important;
    width: 0 !important;
    height: 0 !important;
}

/* Nav Groups & Items - Horizontal Overflow Prevention */
.cnm-nav-group {
    display: flex;
    flex-direction: column;
    width: 100%;
    box-sizing: border-box;
}

.cnm-nav-group-header {
    display: flex;
    align-items: center;
    width: 100%;
    box-sizing: border-box;
    padding: 9px 10px;
    background: transparent;
    border: none;
    color: var(--text-secondary);
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    text-align: left;
    outline: none;
    font-family: inherit;
    border-radius: var(--button-radius, 10px);
    gap: 10px;
}

.cnm-nav-group-header:hover {
    color: var(--text-primary);
    background: rgba(255, 255, 255, 0.03);
}

.cnm-nav-group-header svg {
    width: 18px;
    height: 18px;
    stroke: currentColor;
    fill: none;
    stroke-width: 2;
    flex-shrink: 0;
}

.cnm-nav-group-label {
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.cnm-nav-group-arrow {
    font-size: 10px;
    transition: transform 0.2s;
    color: var(--text-muted);
    flex-shrink: 0;
    margin-left: auto;
}

.cnm-nav-group-items {
    display: flex;
    flex-direction: column;
    padding-left: 8px;
    border-left: 1px solid rgba(255, 255, 255, 0.08);
    margin-left: 14px;
    margin-bottom: 6px;
    width: calc(100% - 14px);
    box-sizing: border-box;
    gap: 2px;
}

.cnm-nav-group.collapsed .cnm-nav-group-items {
    display: none;
}

.cnm-nav-group.collapsed .cnm-nav-group-arrow {
    transform: rotate(-90deg);
}

/* Nav Link Sizing & Layout */
.cnm-nav-link {
    display: flex;
    align-items: center;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    padding: 8px 10px;
    gap: 10px;
    border-radius: var(--button-radius, 10px);
    text-decoration: none;
    min-width: 0;
}

.cnm-nav-group-items .cnm-nav-link {
    padding: 6px 8px;
    font-size: 13px;
    gap: 8px;
    width: 100%;
    box-sizing: border-box;
    min-width: 0;
}

.cnm-nav-link svg {
    width: 18px;
    height: 18px;
    flex-shrink: 0;
}

.cnm-nav-label {
    flex: 1 1 auto;
    min-width: 0;
    overflow-wrap: break-word;
    word-break: break-word;
    line-height: 1.25;
}

.cnm-nav-link-disabled {
    opacity: 0.4;
    cursor: not-allowed !important;
    pointer-events: none !important;
    user-select: none;
}

.cnm-nav-link-disabled:hover {
    background: transparent !important;
    color: var(--text-muted, #64748b) !important;
    transform: none !important;
}

.cnm-badge-coming-soon {
    flex-shrink: 0;
    margin-left: auto;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.3px;
    padding: 2px 5px;
    border-radius: 4px;
    background: rgba(255, 255, 255, 0.06);
    color: #94a3b8;
    border: 1px solid rgba(255, 255, 255, 0.1);
    white-space: nowrap;
    line-height: 1.2;
}

.cnm-nav-link.cnm-logout-link {
    margin-top: 8px;
    border-top: 1px solid var(--border-color);
    padding-top: 12px;
    border-radius: 0;
    flex-shrink: 0;
}

/* Accessible Keyboard Focus Visible */
.cnm-nav-link:focus-visible,
.cnm-nav-group-header:focus-visible {
    outline: 2px solid var(--primary-gold, #D6AF36) !important;
    outline-offset: -1px !important;
    background-color: var(--hover-bg, #171717) !important;
}
</style>

<!-- Sidebar -->
<aside class="cnm-sidebar" id="cnmSidebar">
    <!-- Logo Area -->
    <div class="cnm-sidebar-brand">
        <span class="cnm-brand-logo">CNM SYSTEM LABS</span>
        <span class="cnm-brand-sub">STUDENT OS</span>
    </div>
    <div class="cnm-sidebar-brand-collapsed">CNM</div>

    <!-- Navigation Menu -->
    <nav class="cnm-sidebar-nav">
        <!-- 1. Dashboard Home -->
        <a href="<?php echo esc_url(site_url('/dashboard#dashboard')); ?>" class="cnm-nav-link<?php echo $active_target === 'dashboard' ? ' active' : ''; ?>" data-target="dashboard">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
            <span class="cnm-nav-label">Dashboard</span>
        </a>

        <!-- Courses & Lectures (Sprint 1 Shared Delivery) -->
        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-nav-link<?php echo $active_target === 'courses' ? ' active' : ''; ?>" data-target="courses">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
            <span class="cnm-nav-label">Courses & Lectures</span>
        </a>

        <?php if ($showRewire): ?>
        <!-- 2. REWIRE — Change yourself -->
        <div class="cnm-nav-group<?php echo !in_array($active_target, ['identity-audit', 'win-vault', 'rewire', 'rewire-bugs', 'rewire-power-zone', 'rewire-reset', 'rewire-operator', 'rewire-radar', 'rewire-emergency'], true) ? ' collapsed' : ''; ?>">
            <button type="button" class="cnm-nav-group-header">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                <span class="cnm-nav-group-label">REWIRE</span>
                <span class="cnm-nav-group-arrow">▼</span>
            </button>
            <div class="cnm-nav-group-items">
                <!-- Identity Audit (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#identity-audit')); ?>" class="cnm-nav-link<?php echo $active_target === 'identity-audit' ? ' active' : ''; ?>" data-target="identity-audit">
                    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    <span class="cnm-nav-label">Identity Audit</span>
                </a>
                <!-- Win Vault (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#win-vault')); ?>" class="cnm-nav-link<?php echo $active_target === 'win-vault' ? ' active' : ''; ?>" data-target="win-vault">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"></path><path d="M4 22h16"></path><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"></path><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"></path><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path></svg>
                    <span class="cnm-nav-label">Win Vault</span>
                </a>
                <!-- Bug Tracker (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rewire-bugs')); ?>" class="cnm-nav-link<?php echo $active_target === 'rewire-bugs' ? ' active' : ''; ?>" data-target="rewire-bugs">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m8 2 1.88 1.88M14.12 3.88 16 2M9 7.13v-1a3.003 3.003 0 0 1 6 0v1M12 20c-3.3 0-6-2.7-6-6v-3a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v3c0 3.3-2.7 6-6 6ZM12 20v-9M6.53 9C4.6 9.8 3.22 11.4 3 13.5M17.47 9c1.93.8 3.31 2.4 3.53 4.5M4 19c1.5-1 3.5-1.5 5-1.5M15 17.5c1.5 0 3.5.5 5 1.5"></path></svg>
                    <span class="cnm-nav-label">Bug Tracker</span>
                </a>
                <!-- Power Zone (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rewire-power-zone')); ?>" class="cnm-nav-link<?php echo $active_target === 'rewire-power-zone' ? ' active' : ''; ?>" data-target="rewire-power-zone">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                    <span class="cnm-nav-label">Power Zone</span>
                </a>
                <!-- Reset Engine (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rewire-reset')); ?>" class="cnm-nav-link<?php echo $active_target === 'rewire-reset' ? ' active' : ''; ?>" data-target="rewire-reset">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                    <span class="cnm-nav-label">Reset Engine</span>
                </a>
                <!-- Emergency Mode (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rewire-emergency')); ?>" class="cnm-nav-link<?php echo $active_target === 'rewire-emergency' ? ' active' : ''; ?>" data-target="rewire-emergency">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22C6.477 22 2 17.523 2 12S6.477 2 12 2s10 4.477 10 10-4.477 10-10 10z"></path><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <span class="cnm-nav-label">Emergency Mode</span>
                </a>
                <!-- Operator Profile -->
                <a href="<?php echo esc_url(site_url('/dashboard#rewire-operator')); ?>" class="cnm-nav-link<?php echo $active_target === 'rewire-operator' ? ' active' : ''; ?>" data-target="rewire-operator">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    <span class="cnm-nav-label">Operator Profile</span>
                </a>
                <!-- Progress Radar (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rewire-radar')); ?>" class="cnm-nav-link<?php echo $active_target === 'rewire-radar' ? ' active' : ''; ?>" data-target="rewire-radar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"></path></svg>
                    <span class="cnm-nav-label">Progress Radar</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($showRefocus): ?>
        <!-- 3. REFOCUS — Execute consistently -->
        <div class="cnm-nav-group<?php echo !in_array($active_target, ['refocus-rank-snapshot', 'refocus-power-planner', 'daily-missions', 'refocus-missions', 'focus-block', 'refocus-win-vault'], true) ? ' collapsed' : ''; ?>">
            <button type="button" class="cnm-nav-group-header">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><circle cx="12" cy="12" r="6"></circle><circle cx="12" cy="12" r="2"></circle></svg>
                <span class="cnm-nav-group-label">REFOCUS</span>
                <span class="cnm-nav-group-arrow">▼</span>
            </button>
            <div class="cnm-nav-group-items">
                <!-- Rank Snapshot (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#refocus-rank-snapshot')); ?>" class="cnm-nav-link<?php echo $active_target === 'refocus-rank-snapshot' ? ' active' : ''; ?>" data-target="refocus-rank-snapshot">
                    <svg viewBox="0 0 24 24"><path d="M12 20V10M18 20V4M6 20v-4"></path></svg>
                    <span class="cnm-nav-label">Rank Snapshot</span>
                </a>
                <!-- Weekly Power Planner (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#refocus-power-planner')); ?>" class="cnm-nav-link<?php echo $active_target === 'refocus-power-planner' ? ' active' : ''; ?>" data-target="refocus-power-planner">
                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"></rect></svg>
                    <span class="cnm-nav-label">Weekly Power Planner</span>
                </a>
                <!-- Daily Missions (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#daily-missions')); ?>" class="cnm-nav-link<?php echo in_array($active_target, ['daily-missions', 'refocus-missions'], true) ? ' active' : ''; ?>" data-target="daily-missions">
                    <svg viewBox="0 0 24 24"><path d="m9 11-4 4 4 4m6-4H5m14-8v8"></path><circle cx="19" cy="5" r="2"></circle></svg>
                    <span class="cnm-nav-label">Daily Missions</span>
                </a>
                <!-- Focus Block (Moved to Refocus) -->
                <a href="<?php echo esc_url(site_url('/dashboard#focus-block')); ?>" class="cnm-nav-link<?php echo in_array($active_target, ['focus-block', 'refocus'], true) ? ' active' : ''; ?>" data-target="focus-block">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 16 14"></polyline></svg>
                    <span class="cnm-nav-label">Focus Block</span>
                </a>
                <!-- Win Vault (Moved to Refocus) -->
                <a href="<?php echo esc_url(site_url('/dashboard#refocus-win-vault')); ?>" class="cnm-nav-link<?php echo $active_target === 'refocus-win-vault' ? ' active' : ''; ?>" data-target="refocus-win-vault">
                    <svg viewBox="0 0 24 24"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
                    <span class="cnm-nav-label">Win Vault</span>
                </a>

                <!-- 90-Day Blueprint (Refocus V1) -->
                <a href="<?php echo esc_url(site_url('/dashboard#refocus-blueprint')); ?>" class="cnm-nav-link<?php echo $active_target === 'refocus-blueprint' ? ' active' : ''; ?>" data-target="refocus-blueprint">
                    <svg viewBox="0 0 24 24"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon></svg>
                    <span class="cnm-nav-label">90-Day Blueprint</span>
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard#refocus-autopsy')); ?>" class="cnm-nav-link<?php echo $active_target === 'refocus-autopsy' ? ' active' : ''; ?>" data-target="refocus-autopsy">
                    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <span class="cnm-nav-label">Mock Autopsy</span>
                </a>
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="refocus-ledger" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                    <span class="cnm-nav-label">Learning Ledger</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="refocus-streak" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                    <span class="cnm-nav-label">Study Streak Engine</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="refocus-confidence" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                    <span class="cnm-nav-label">Confidence Dashboard</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="refocus-xp" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                    <span class="cnm-nav-label">Rank XP System</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($showRise): ?>
        <!-- 4. RISE — Diagnose readiness and prepare mentally -->
        <div class="cnm-nav-group<?php echo !in_array($active_target, ['rise-score', 'brain-dump', 'rise-card', 'rise-fear', 'rise-panic'], true) ? ' collapsed' : ''; ?>">
            <button type="button" class="cnm-nav-group-header">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.5 2A2.5 2.5 0 0 1 12 4.5v15a2.5 2.5 0 0 1-4.96.44 2.5 2.5 0 0 1-2.96-3.08 3 3 0 0 1-.34-5.58 2.5 2.5 0 0 1 1.32-4.84A2.5 2.5 0 0 1 9.5 2"></path><path d="M14.5 2A2.5 2.5 0 0 0 12 4.5v15a2.5 2.5 0 0 0 4.96.44 2.5 2.5 0 0 0 2.96-3.08 3 3 0 0 0 .34-5.58 2.5 2.5 0 0 0-1.32-4.84A2.5 2.5 0 0 0 14.5 2"></path></svg>
                <span class="cnm-nav-group-label">RISE</span>
                <span class="cnm-nav-group-arrow">▼</span>
            </button>
            <div class="cnm-nav-group-items">
                <!-- Brain Dump Tracker (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#brain-dump')); ?>" class="cnm-nav-link<?php echo $active_target === 'brain-dump' ? ' active' : ''; ?>" data-target="brain-dump">
                    <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                    <span class="cnm-nav-label">Brain Dump Tracker</span>
                </a>
                <!-- Exam Readiness Meter (rise-score) (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rise-score')); ?>" class="cnm-nav-link<?php echo $active_target === 'rise-score' ? ' active' : ''; ?>" data-target="rise-score">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>
                    <span class="cnm-nav-label">Exam Readiness Meter</span>
                </a>
                <!-- Fear Deconstructor (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rise-fear')); ?>" class="cnm-nav-link<?php echo $active_target === 'rise-fear' ? ' active' : ''; ?>" data-target="rise-fear">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    <span class="cnm-nav-label">Fear Deconstructor</span>
                </a>
                <!-- Panic Trigger Detector (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rise-panic')); ?>" class="cnm-nav-link<?php echo $active_target === 'rise-panic' ? ' active' : ''; ?>" data-target="rise-panic">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4M12 17h.01M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path></svg>
                    <span class="cnm-nav-label">Panic Trigger Detector</span>
                </a>
                <!-- RISE Card Generator (Enabled) -->
                <a href="<?php echo esc_url(site_url('/dashboard#rise-card')); ?>" class="cnm-nav-link<?php echo $active_target === 'rise-card' ? ' active' : ''; ?>" data-target="rise-card">
                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                    <span class="cnm-nav-label">RISE Card Generator</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- 5. PERFORMANCE (Disabled) -->
        <div class="cnm-nav-group collapsed">
            <button type="button" class="cnm-nav-group-header">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                <span class="cnm-nav-group-label">Performance</span>
                <span class="cnm-nav-group-arrow">▼</span>
            </button>
            <div class="cnm-nav-group-items">
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="weakness-radar" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m16.2 7.8-2.9 5.6-5.6 2.9 2.9-5.6z"></path></svg>
                    <span class="cnm-nav-label">Weakness Radar</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="test-history" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    <span class="cnm-nav-label">Test History</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
                <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="add-test" data-disabled="true" tabindex="-1">
                    <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                    <span class="cnm-nav-label">Log Test Result</span>
                    <span class="cnm-badge-coming-soon">Coming Soon</span>
                </a>
            </div>
        </div>

        <!-- 6. Study Planner (Disabled) -->
        <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="study-planner" data-disabled="true" tabindex="-1">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            <span class="cnm-nav-label">Study Planner</span>
            <span class="cnm-badge-coming-soon">Coming Soon</span>
        </a>

        <!-- 7. Parent Dashboard (Disabled) -->
        <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="parent-dashboard" data-disabled="true" tabindex="-1">
            <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            <span class="cnm-nav-label">Parent Dashboard</span>
            <span class="cnm-badge-coming-soon">Coming Soon</span>
        </a>

        <!-- 8. Settings (Disabled) -->
        <a href="javascript:void(0);" class="cnm-nav-link cnm-nav-link-disabled" data-target="settings" data-disabled="true" tabindex="-1">
            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.5 1z"></path></svg>
            <span class="cnm-nav-label">Settings</span>
            <span class="cnm-badge-coming-soon">Coming Soon</span>
        </a>

        <!-- 9. Logout -->
        <a href="<?php echo esc_url(wp_logout_url(home_url())); ?>" class="cnm-nav-link cnm-logout-link" data-target="logout">
            <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            <span class="cnm-nav-label">Logout</span>
        </a>
    </nav>

    <?php if ($showRise): ?>
    <!-- Sidebar Bottom Card -->
    <div class="cnm-sidebar-bottom-card">
        <span class="cnm-rank-engine-title">Rank Engine</span>
        <span class="cnm-rank-engine-sub">Driven By Rank Engine™</span>
        <div class="cnm-rank-engine-stats">
            <span>Readiness</span>
            <span><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></span>
        </div>
        <div class="cnm-progress-bar">
            <div class="cnm-progress-fill" style="width: <?php echo $dto->readinessUnlocked ? esc_attr($dto->readinessScore) : 0; ?>%;"></div>
        </div>
    </div>
    <?php endif; ?>
</aside>

<script>
(function() {
    function initSidebar() {
        document.querySelectorAll('.cnm-nav-group-header').forEach(header => {
            if (header._hasSidebarListener) return;
            header._hasSidebarListener = true;
            header.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                header.parentElement.classList.toggle('collapsed');
            });
        });

        const navEl = document.querySelector('.cnm-sidebar-nav');
        if (navEl && !navEl._hasScrollFocusListener) {
            navEl._hasScrollFocusListener = true;
            navEl.addEventListener('focusin', (e) => {
                const target = e.target.closest('.cnm-nav-link, .cnm-nav-group-header');
                if (target && typeof target.scrollIntoView === 'function') {
                    target.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
                }
            });

            // Keyboard navigation (Arrow keys) across accessible sidebar elements
            navEl.addEventListener('keydown', (e) => {
                if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                const focusable = Array.from(navEl.querySelectorAll('a.cnm-nav-link:not([tabindex="-1"]):not([data-disabled="true"]), button.cnm-nav-group-header'))
                    .filter(el => {
                        const parentGroup = el.closest('.cnm-nav-group');
                        if (parentGroup && parentGroup.classList.contains('collapsed') && el.classList.contains('cnm-nav-link')) {
                            return false;
                        }
                        return el.offsetParent !== null;
                    });
                
                const currentIndex = focusable.indexOf(document.activeElement);
                if (currentIndex === -1) return;

                if (e.key === 'ArrowDown') {
                    const next = focusable[currentIndex + 1];
                    if (next) {
                        e.preventDefault();
                        next.focus();
                    }
                } else if (e.key === 'ArrowUp') {
                    const prev = focusable[currentIndex - 1];
                    if (prev) {
                        e.preventDefault();
                        prev.focus();
                    }
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSidebar);
    } else {
        initSidebar();
    }
})();
</script>
