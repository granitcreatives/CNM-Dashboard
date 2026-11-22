/**
 * CNM Student Dashboard - Modern Vanilla JS Frontend App Shell Controller
 * Implements CNM Student Experience — Phase 1: Shared Shell + Today
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Navigation Panel Switches
    const navLinks = document.querySelectorAll('.cnm-nav-link, .cnm-nav-item');
    const pages = document.querySelectorAll('.cnm-content-page');
    const pageTitleHeader = document.getElementById('pageTitle');
    const breadcrumb = document.getElementById('breadcrumb');

    const isSPAPage = pages.length > 0;
    
    // Explicit white-list of enabled Phase 1 tools and primary sections
    const ALLOWED_ROUTES = [
        'today',
        'learn',
        'practice',
        'plan',
        'progress',
        'support',
        'doubts',
        'my-doubts',
        'tutorial',
        'programs',
        'revision',
        'exam',
        'result',
        'lesson',
        'dashboard',
        // REWIRE Tools & Aliases
        'rewire',
        'mission-launch',
        'mission',
        'bug-tracker',
        'bugs',
        'rewire-bugs',
        'reset-engine',
        'reset',
        'rewire-reset',
        'emergency-mode',
        'emergency',
        'rewire-emergency',
        'power-zone',
        'rewire-power-zone',
        'rewire-power',
        'operator-profile',
        'operator',
        'rewire-operator',
        'identity-audit',
        'identity',
        'rewire-identity',
        'rewire-identity-audit',
        'progress-radar',
        'radar',
        'rewire-radar',
        'win-vault',
        'victory-vault',
        'rewire-win-vault',
        // RISE Tools & Aliases
        'rise',
        'rise-dashboard',
        'rise-prep',
        'brain-dump',
        'rise-score',
        'exam-readiness',
        'readiness-index',
        'readiness',
        'rise-fear',
        'fear-deconstructor',
        'fear',
        'rise-panic',
        'panic-detector',
        'panic-trigger-detector',
        'panic',
        'rise-card',
        'card-generator',
        'weakness-radar',
        'weakness',
        // REFOCUS Tools & Aliases
        'refocus-ledger',
        'journey',
        'refocus-streak',
        'streak-engine',
        'streak',
        'refocus-confidence',
        'confidence',
        'refocus-xp',
        'rank-xp',
        'xp',
        'courses',
        'live-sessions',
        'sessions',
        'refocus-rank-snapshot',
        'refocus-weekly-planner',
        'weekly-planner',
        'refocus-power-planner',
        'refocus-planner',
        'power-planner',
        'daily-missions',
        'refocus-missions',
        'focus-blocks',
        'refocus-focus-blocks',
        'focus-block',
        'refocus',
        'refocus-win-vault',
        'refocus-blueprint',
        'blueprint',
        'refocus-autopsy',
        'rise-autopsy',
        'autopsy',
        'mock-autopsy'
    ];

    function normalizeTargetId(targetId) {
        if (!targetId || targetId === 'dashboard') {
            const todayEl = document.getElementById('page-today');
            if (todayEl) return 'today';
            return 'dashboard';
        }
        try { targetId = decodeURIComponent(targetId); } catch(e) {}
        targetId = targetId.trim().toLowerCase().replace(/[\s_]+/g, '-');
        if (targetId.startsWith('#')) targetId = targetId.substring(1);

        // Phase 1 Canonical Destinations
        if (targetId === 'today') {
            return document.getElementById('page-today') ? 'today' : (document.getElementById('page-dashboard') ? 'dashboard' : 'today');
        }
        if (targetId === 'learn') return 'learn';
        if (targetId === 'practice' || targetId === 'practice-tests') return 'practice';
        if (targetId === 'plan' || targetId === 'plan-revise') return 'plan';
        if (targetId === 'progress') return 'support';
        if (targetId === 'support' || targetId === 'tutorial') {
            window.__cnmRequestedSupportTab = window.__cnmRequestedSupportTab || 'tutorial';
            return 'support';
        }
        if (targetId === 'doubts' || targetId === 'my-doubts') {
            window.__cnmRequestedSupportTab = 'doubts';
            return 'support';
        }
        if (targetId === 'programs' || targetId === 'my-programs') return 'programs';
        if (targetId === 'revision' || targetId === 'review-queue') return 'revision';

        // REWIRE Tools & Aliases
        if (targetId === 'rewire' || targetId === 'mission-launch' || targetId === 'mission') return 'rewire';
        if (targetId === 'bugs' || targetId === 'bug-tracker' || targetId === 'rewire-bugs' || targetId === 'rewire-bug-tracker') return 'rewire-bugs';
        if (targetId === 'reset' || targetId === 'reset-engine' || targetId === 'rewire-reset' || targetId === 'rewire-reset-engine') return 'rewire-reset';
        if (targetId === 'emergency' || targetId === 'emergency-mode' || targetId === 'rewire-emergency' || targetId === 'rewire-emergency-mode') return 'rewire-emergency';
        if (targetId === 'power-zone' || targetId === 'rewire-power' || targetId === 'rewire-power-zone') return 'rewire-power-zone';
        if (targetId === 'operator' || targetId === 'operator-profile' || targetId === 'rewire-operator') return 'rewire-operator';
        if (targetId === 'identity' || targetId === 'identity-audit' || targetId === 'rewire-identity' || targetId === 'rewire-identity-audit') return 'identity-audit';
        if (targetId === 'radar' || targetId === 'progress-radar' || targetId === 'rewire-radar') return 'rewire-radar';
        if (targetId === 'win-vault' || targetId === 'victory-vault' || targetId === 'rewire-win' || targetId === 'rewire-win-vault') return 'win-vault';

        // RISE Tools & Aliases
        if (targetId === 'exam-readiness' || targetId === 'readiness-index' || targetId === 'readiness' || targetId === 'rise-score') return 'rise-score';
        if (targetId === 'fear-deconstructor' || targetId === 'fear' || targetId === 'rise-fear') return 'rise-fear';
        if (targetId === 'panic-detector' || targetId === 'panic-trigger-detector' || targetId === 'panic' || targetId === 'rise-panic') return 'rise-panic';
        if (targetId === 'rise-card' || targetId === 'card-generator') return 'rise-card';
        if (targetId === 'brain-dump') return 'brain-dump';
        if (targetId === 'rise' || targetId === 'rise-dashboard' || targetId === 'rise-prep') return 'rise';
        if (targetId === 'weakness-radar' || targetId === 'weakness') return 'weakness-radar';

        // REFOCUS Secondary & Legacy Destinations
        if (targetId === 'refocus-ledger' || targetId === 'ledger' || targetId === 'journey') return 'refocus-ledger';
        if (targetId === 'refocus-streak' || targetId === 'streak-engine' || targetId === 'streak') return 'refocus-streak';
        if (targetId === 'refocus-confidence' || targetId === 'confidence-dashboard' || targetId === 'confidence') return 'refocus-confidence';
        if (targetId === 'refocus-xp' || targetId === 'rank-xp' || targetId === 'xp') return 'refocus-xp';
        if (targetId === 'blueprint' || targetId === '90-day-blueprint' || targetId === 'refocus-blueprint') return 'refocus-blueprint';
        if (targetId === 'autopsy' || targetId === 'mock-autopsy' || targetId === 'refocus-autopsy' || targetId === 'rise-autopsy') return 'refocus-autopsy';
        if (targetId === 'focus' || targetId === 'refocus') return 'focus-block';
        if (targetId === 'focus-blocks' || targetId === 'refocus-focus-blocks') return 'focus-blocks';
        if (targetId === 'refocus-win' || targetId === 'refocus-win-vault') return 'refocus-win-vault';
        if (targetId === 'missions' || targetId === 'refocus-missions') return 'daily-missions';
        if (targetId === 'power-planner' || targetId === 'planner' || targetId === 'refocus-planner') return 'refocus-power-planner';
        if (targetId === 'weekly-planner' || targetId === 'refocus-weekly-planner') return 'refocus-weekly-planner';
        if (targetId === 'rank-snapshot' || targetId === 'snapshot') return 'refocus-rank-snapshot';
        
        return targetId;
    }

    function navigateTo(rawTargetId) {
        const cleanRaw = typeof rawTargetId === 'string' ? rawTargetId.trim().toLowerCase().replace(/[\s_]+/g, '').replace(/^#/, '') : '';
        const isDoubtRoute = (cleanRaw === 'doubts' || cleanRaw === 'mydoubts' || cleanRaw === 'my-doubts');
        if (isDoubtRoute) {
            window.__cnmRequestedSupportTab = 'doubts';
        } else if (cleanRaw === 'support' || cleanRaw === 'tutorial') {
            window.__cnmRequestedSupportTab = window.__cnmRequestedSupportTab || 'tutorial';
        }
        const desiredSupportTab = isDoubtRoute ? 'doubts' : (window.__cnmRequestedSupportTab || 'tutorial');

        let targetId = normalizeTargetId(rawTargetId);

        // Standalone page routes: if targeted via hash, direct call, or back/forward, route cleanly
        if (targetId === 'courses') {
            window.location.href = '/dashboard/courses';
            return;
        }
        if (targetId === 'live-sessions' || targetId === 'sessions') {
            window.location.href = '/dashboard/live-sessions';
            return;
        }
        if (targetId === 'refocus-overview' || targetId === 'refocus-home') {
            window.location.href = '/dashboard/refocus';
            return;
        }
        if (targetId === 'refocus-rank-snapshot') {
            window.location.href = '/dashboard/refocus/rank-snapshot' + (window.location.search || '');
            return;
        }
        if (targetId === 'refocus-blueprint') {
            window.location.href = '/dashboard/refocus/blueprint' + (window.location.search || '');
            return;
        }
        if (targetId === 'refocus-weekly-planner') {
            window.location.href = '/dashboard/refocus/weekly-planner' + (window.location.search || '');
            return;
        }
        if (targetId === 'daily-missions' || targetId === 'refocus-daily-missions') {
            window.location.href = '/dashboard/refocus/daily-missions' + (window.location.search || '');
            return;
        }
        if (targetId === 'focus-blocks' || targetId === 'refocus-focus-blocks') {
            window.location.href = '/dashboard/refocus/focus-blocks' + (window.location.search || '');
            return;
        }

        // Enforce route restriction for disabled tools
        if (targetId && !ALLOWED_ROUTES.includes(targetId)) {
            console.warn(`[CNM OS] Blocked access to disabled route: #${targetId}. Redirecting to Today.`);
            targetId = document.getElementById('page-today') ? 'today' : 'refocus-rank-snapshot';
        }

        let devPlaceholder = document.getElementById('cnm-dev-placeholder');
        let found = false;

        // Toggle view containers
        pages.forEach(page => {
            if (page.id === `page-${targetId}`) {
                page.style.display = 'block';
                page.classList.add('active');
                found = true;
            } else {
                page.style.display = 'none';
                page.classList.remove('active');
            }
        });

        // Always scroll to top
        window.scrollTo({ top: 0, behavior: 'instant' });

        if (!found) {
            console.warn(`SPA Route Error: Page container '#page-${targetId}' not found in DOM.`);
            
            if (!devPlaceholder) {
                devPlaceholder = document.createElement('div');
                devPlaceholder.id = 'cnm-dev-placeholder';
                devPlaceholder.className = 'cnm-card';
                devPlaceholder.style.padding = '40px';
                devPlaceholder.style.border = '2px dashed #ff4d4f';
                devPlaceholder.style.borderRadius = '12px';
                devPlaceholder.style.marginTop = '20px';
                devPlaceholder.style.textAlign = 'center';
                devPlaceholder.style.background = 'rgba(255, 77, 79, 0.05)';
                
                const mainContent = document.querySelector('.cnm-main-content');
                if (mainContent) {
                    mainContent.appendChild(devPlaceholder);
                }
            }
            
            devPlaceholder.innerHTML = `
                <span style="font-size: 48px; display: block; margin-bottom: 16px;">⚠️</span>
                <h3 style="color: #ff4d4f; font-size: 20px; font-weight: 700; margin: 0; font-family: inherit;">Developer Notice: Missing Page Container</h3>
                <p style="color: var(--text-secondary); font-size: 14px; margin-top: 12px; max-width: 500px; margin-left: auto; margin-right: auto; line-height: 1.5;">
                    The active route hash is <strong>#${targetId}</strong>, but the container element <code>&lt;div id="page-${targetId}"&gt;</code> was not found in the DOM.
                </p>
                <p style="color: var(--text-muted); font-size: 12px; margin-top: 8px;">
                    Ensure this page template is registered and rendered conditionally or unconditionally in the layout.
                </p>
            `;
            devPlaceholder.style.display = 'block';
        } else {
            if (devPlaceholder) {
                devPlaceholder.style.display = 'none';
            }
        }

        // Update breadcrumb
        if (breadcrumb) {
            const breadcrumbLabels = {
                'today': 'Workspace / Today',
                'learn': 'Workspace / Learn',
                'practice': 'Workspace / Practice & tests',
                'plan': 'Workspace / Plan & revise',
                'progress': 'Workspace / Support & Doubts',
                'support': 'Workspace / Support & Doubts',
                'doubts': 'Workspace / Support & Doubts / My Doubts',
                'programs': 'Workspace / My programs',
                'revision': 'Workspace / Plan & revise',
                // REWIRE Tools
                'rewire-bugs': 'Workspace / Support / Bug Tracker',
                'rewire-reset': 'Workspace / Support / Reset Engine',
                'rewire-emergency': 'Workspace / Support / Emergency Mode',
                'rewire-power-zone': 'Workspace / Support / Power Zone',
                'identity-audit': 'Workspace / Support / Identity Audit',
                'rewire-operator': 'Workspace / Support / Operator Profile',
                'rewire-radar': 'Workspace / Support / Progress Radar',
                'rewire': 'Workspace / Support / Mission Launch',
                'win-vault': 'Workspace / Support / Win Vault',
                // RISE Tools
                'brain-dump': 'Workspace / Support / Brain Dump',
                'rise-fear': 'Workspace / Support / Fear Deconstructor',
                'rise-panic': 'Workspace / Support / Panic Detector',
                'rise-card': 'Workspace / Practice / RISE Card',
                'rise-score': 'Workspace / Support / Exam Readiness',
                'weakness-radar': 'Workspace / Support / Weakness Radar',
                'rise': 'Workspace / My programs / RISE'
            };
            if (targetId === 'support') {
                breadcrumb.textContent = (desiredSupportTab === 'doubts')
                    ? 'Workspace / Support & Doubts / My Doubts'
                    : 'Workspace / Support & Doubts';
            } else {
                breadcrumb.textContent = breadcrumbLabels[targetId] || ('Workspace / ' + targetId.replace(/-/g, ' '));
            }
        }

        // Parent mapping for sub-routes
        const parentMap = {
            'revision': 'plan',
            'lesson': 'learn',
            'result': 'practice',
            'exam': 'support',
            'doubts': 'support',
            'my-doubts': 'support',
            'tutorial': 'support',
            // REWIRE child routes
            'rewire-bugs': 'support',
            'rewire-reset': 'support',
            'rewire-emergency': 'support',
            'rewire-power-zone': 'support',
            'identity-audit': 'support',
            'rewire-operator': 'support',
            'rewire': 'support',
            'win-vault': 'support',
            // RISE child routes
            'brain-dump': 'support',
            'rise-fear': 'support',
            'rise-panic': 'support',
            'rise-card': 'practice',
            'rise-score': 'support',
            'rewire-radar': 'support',
            'weakness-radar': 'support',
            'rise': 'programs'
        };
        const parentTarget = parentMap[targetId] || targetId;

        // Toggle active menu indicators
        navLinks.forEach(link => {
            const lTarget = link.getAttribute('data-target') || link.getAttribute('data-nav') || (link.getAttribute('href') || '').replace(/^#/, '');
            if (lTarget === targetId || lTarget === parentTarget) {
                link.classList.add('active');
                link.setAttribute('aria-current', 'page');
                
                // Update header title based on active menu label
                if (pageTitleHeader) {
                    const navLabel = link.querySelector('.cnm-nav-label');
                    pageTitleHeader.textContent = navLabel ? navLabel.textContent.trim() : link.textContent.trim();
                }
            } else {
                link.classList.remove('active');
                link.removeAttribute('aria-current');
            }
        });

        if (targetId === 'support') {
            loadStudentDoubts();
            if (typeof window.cnmSwitchSupportTab === 'function') {
                window.cnmSwitchSupportTab(desiredSupportTab || 'tutorial');
            }
        } else if (targetId === 'doubts') {
            loadStudentDoubts();
        }

        // Close mobile drawer on navigation
        document.body.classList.remove('menu-open');
        const sidebar = document.getElementById('cnmSidebar');
        if (sidebar && sidebar.classList.contains('sidebar-open')) {
            sidebar.classList.remove('sidebar-open');
        }

        // Sync browser hash tag
        window.location.hash = targetId;

        // Tool-specific initialization triggers for immediate SPA rendering
        function executeToolInitializer(toolId, toolName, initFn) {
            const pageEl = document.getElementById(`page-${toolId}`);
            if (pageEl) {
                const existingBanner = pageEl.querySelector('.cnm-tool-init-error-banner');
                if (existingBanner) existingBanner.remove();
            }

            const handleFailure = (err) => {
                console.error(`[Tool Initialization Diagnostic Error] Failed to initialize ${toolName} (${toolId}):`, {
                    toolId,
                    toolName,
                    error: err?.message || String(err),
                    timestamp: new Date().toISOString()
                });

                if (pageEl) {
                    let banner = pageEl.querySelector('.cnm-tool-init-error-banner');
                    if (!banner) {
                        banner = document.createElement('div');
                        banner.className = 'cnm-tool-init-error-banner cnm-alert cnm-alert-danger';
                        banner.style.cssText = 'display:flex; background:rgba(239,68,68,0.15); border:1px solid #EF4444; color:#FCA5A5; padding:12px 16px; border-radius:8px; margin-bottom:20px; font-size:13px; justify-content:space-between; align-items:center;';
                        banner.innerHTML = `
                            <div class="cnm-tool-init-error-msg" style="display:flex; align-items:center; gap:8px;">
                                ⚠️ Unable to initialize ${toolName}: <span class="cnm-err-detail">${err?.message || 'Initialization error'}</span>.
                            </div>
                            <button type="button" class="cnm-btn cnm-btn-secondary cnm-tool-retry-btn" onclick="window.cnmNavigateTo('${toolId}')" style="padding:6px 12px; font-size:12px; border:1px solid #EF4444; background:transparent; color:#FFF; border-radius:4px; cursor:pointer;">Retry</button>
                        `;
                        pageEl.insertBefore(banner, pageEl.firstChild);
                    }
                }
                if (typeof showToast === 'function') {
                    showToast(`Error initializing ${toolName}. Click Retry or reload.`);
                } else if (typeof window.cnmShowToast === 'function') {
                    window.cnmShowToast(`Error initializing ${toolName}. Click Retry or reload.`);
                }
            };

            try {
                const result = initFn();
                if (result && typeof result.then === 'function') {
                    result.catch(handleFailure);
                }
            } catch (err) {
                handleFailure(err);
            }
        }

        if (targetId === 'brain-dump' && typeof window.initBrainDump === 'function') {
            executeToolInitializer('brain-dump', 'Brain Dump', window.initBrainDump);
        }
        if (targetId === 'rise-score' && typeof window.initExamReadiness === 'function') {
            executeToolInitializer('rise-score', 'Exam Readiness', window.initExamReadiness);
        }
        if (targetId === 'rise-fear' && typeof window.initFearDeconstructor === 'function') {
            executeToolInitializer('rise-fear', 'Fear Deconstructor', window.initFearDeconstructor);
        }
        if (targetId === 'rise-card' && typeof window.syncCardPreview === 'function') {
            executeToolInitializer('rise-card', 'RISE Card Preview', window.syncCardPreview);
        }
        if (targetId === 'rewire-reset' && typeof window.startResetEngineApp === 'function') {
            executeToolInitializer('rewire-reset', 'Reset Engine', window.startResetEngineApp);
        }
        if (targetId === 'rewire-operator' && typeof window.refreshOperatorProfileReadModel === 'function') {
            executeToolInitializer('rewire-operator', 'Operator Profile', window.refreshOperatorProfileReadModel);
        }
        if (targetId === 'rewire-radar' && typeof window.refreshProgressRadarReadModel === 'function') {
            executeToolInitializer('rewire-radar', 'Progress Radar', window.refreshProgressRadarReadModel);
        }

        // Dispatch page changed event for dynamic SPA panel initialization
        window.dispatchEvent(new CustomEvent('cnm:page:changed', { detail: { targetId } }));
    }

    // Attach click events to nav links
    navLinks.forEach(link => {
        link.addEventListener('click', (e) => {
            const isDisabled = link.getAttribute('data-disabled') === 'true' || link.classList.contains('cnm-nav-link-disabled');
            if (isDisabled) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            }

            const targetId = link.getAttribute('data-target') || link.getAttribute('data-nav') || (link.getAttribute('href') || '').replace(/^#/, '');
            const href = link.getAttribute('href') || '';
            const isStandalone = targetId === 'logout' || 
                                 targetId === 'courses' || 
                                 targetId === 'live-sessions' || 
                                 targetId === 'sessions' ||
                                 (href && !href.includes('#') && !href.startsWith('#'));

            if (isStandalone || !isSPAPage) {
                return; // Allow standard full-page navigation
            }
            
            e.preventDefault();
            navigateTo(targetId);
        });
    });

    // Delegated click handling for in-page SPA hash links (e.g. hero CTA <a href="#revision">, <a href="#today">)
    document.addEventListener('click', (e) => {
        const hashLink = e.target.closest('a[href^="#"]');
        if (!hashLink) return;
        const href = hashLink.getAttribute('href') || '';
        if (!href || href === '#' || href.length <= 1) return;
        const targetId = href.substring(1);
        if (isSPAPage && (ALLOWED_ROUTES.includes(targetId) || document.getElementById('page-' + targetId))) {
            e.preventDefault();
            window.location.hash = '#' + targetId;
            navigateTo(targetId);
        }
    });

    // Keep SPA page state synchronized when hash changes via absolute /dashboard#<tab> links or browser history
    window.addEventListener('hashchange', () => {
        if (!isSPAPage) return;
        const hash = (window.location.hash || '').replace(/^#/, '');
        if (hash && (ALLOWED_ROUTES.includes(hash) || document.getElementById('page-' + hash))) {
            navigateTo(hash);
        }
    });

    // 2. Sidebar Navigation: Desktop Collapse & Accessible Mobile Drawer
    const mobileToggleBtn = document.getElementById('mobileToggle');
    const menuBtn = document.getElementById('menu');
    const sidebar = document.getElementById('cnmSidebar');
    const sidebarBackdrop = document.getElementById('cnmSidebarBackdrop');
    const collapseToggleBtn = document.getElementById('cnmSidebarCollapseToggle');
    const closeBtn = document.getElementById('cnmSidebarCloseBtn');

    // Restore desktop collapsed state from localStorage
    if (sidebar) {
        try {
            const isCollapsed = localStorage.getItem('cnm_sidebar_collapsed') === 'true';
            if (isCollapsed && window.innerWidth > 960) {
                sidebar.classList.add('is-collapsed');
                document.body.classList.add('sidebar-collapsed');
                if (collapseToggleBtn) {
                    collapseToggleBtn.setAttribute('aria-expanded', 'false');
                }
            } else if (collapseToggleBtn) {
                collapseToggleBtn.setAttribute('aria-expanded', 'true');
            }
        } catch (e) {
            // Storage access restricted; proceed with default expanded
        }
    }

    if (collapseToggleBtn && sidebar) {
        collapseToggleBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const nowCollapsed = sidebar.classList.toggle('is-collapsed');
            document.body.classList.toggle('sidebar-collapsed', nowCollapsed);
            collapseToggleBtn.setAttribute('aria-expanded', nowCollapsed ? 'false' : 'true');
            try {
                localStorage.setItem('cnm_sidebar_collapsed', nowCollapsed ? 'true' : 'false');
            } catch (err) {
                // Ignore storage failure
            }
        });
    }

    function updateDrawerAccessibility(isOpen) {
        if (!sidebar) return;
        const workspace = document.querySelector('.cnm-workspace');
        if (window.innerWidth <= 960) {
            if (isOpen) {
                sidebar.removeAttribute('inert');
                sidebar.setAttribute('aria-hidden', 'false');
                if (workspace) {
                    workspace.setAttribute('inert', '');
                    workspace.setAttribute('aria-hidden', 'true');
                }
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'true');
                }
            } else {
                sidebar.setAttribute('inert', '');
                sidebar.setAttribute('aria-hidden', 'true');
                if (workspace) {
                    workspace.removeAttribute('inert');
                    workspace.removeAttribute('aria-hidden');
                }
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                }
            }
        } else {
            sidebar.removeAttribute('inert');
            sidebar.removeAttribute('aria-hidden');
            if (workspace) {
                workspace.removeAttribute('inert');
                workspace.removeAttribute('aria-hidden');
            }
            if (menuBtn) {
                menuBtn.setAttribute('aria-expanded', 'false');
            }
        }
    }

    if (menuBtn) {
        menuBtn.setAttribute('aria-controls', 'cnmSidebar');
        menuBtn.setAttribute('aria-expanded', 'false');
    }
    updateDrawerAccessibility(false);

    function openMobileSidebar() {
        document.body.classList.add('menu-open');
        if (sidebar) {
            sidebar.classList.add('sidebar-open');
            sidebar.classList.add('is-open');
        }
        if (sidebarBackdrop) {
            sidebarBackdrop.classList.add('is-open');
        }
        updateDrawerAccessibility(true);
        // Focus close button inside drawer
        if (closeBtn) {
            closeBtn.focus();
        }
    }

    function closeMobileSidebar() {
        document.body.classList.remove('menu-open');
        if (sidebar) {
            sidebar.classList.remove('sidebar-open');
            sidebar.classList.remove('is-open');
        }
        if (sidebarBackdrop) {
            sidebarBackdrop.classList.remove('is-open');
        }
        updateDrawerAccessibility(false);
        if (menuBtn) {
            menuBtn.focus();
        }
    }

    // Window resize handler: clean up mobile drawer state on desktop transition (> 960px)
    window.addEventListener('resize', () => {
        if (window.innerWidth > 960) {
            if (document.body.classList.contains('menu-open')) {
                closeMobileSidebar();
            } else {
                updateDrawerAccessibility(false);
            }
        } else if (!document.body.classList.contains('menu-open')) {
            updateDrawerAccessibility(false);
        }
    });

    if (mobileToggleBtn) {
        mobileToggleBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            openMobileSidebar();
        });
    }

    if (menuBtn) {
        menuBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (document.body.classList.contains('menu-open')) {
                closeMobileSidebar();
            } else {
                openMobileSidebar();
            }
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            closeMobileSidebar();
        });
    }

    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener('click', (e) => {
            e.stopPropagation();
            closeMobileSidebar();
        });
    }

    // Escape key dismissal
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && document.body.classList.contains('menu-open')) {
            closeMobileSidebar();
        }
    });

    // Tab and Shift+Tab focus trap inside mobile drawer
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Tab' && document.body.classList.contains('menu-open') && sidebar) {
            const focusables = sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');
            const visible = Array.prototype.filter.call(focusables, el => !el.hidden && el.offsetParent !== null);
            if (visible.length === 0) return;
            const first = visible[0];
            const last = visible[visible.length - 1];
            if (e.shiftKey) {
                if (document.activeElement === first || !sidebar.contains(document.activeElement)) {
                    e.preventDefault();
                    last.focus();
                }
            } else {
                if (document.activeElement === last || !sidebar.contains(document.activeElement)) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }
    });

    // Close sidebar if user clicks outside of it on mobile views
    document.addEventListener('click', (e) => {
        if (document.body.classList.contains('menu-open') && sidebar && !sidebar.contains(e.target) && (!menuBtn || !menuBtn.contains(e.target))) {
            closeMobileSidebar();
        }
    });

    // 3. Reusable Toast Notification Helper
    function showToast(text) {
        const toast = document.getElementById('toast');
        if (!toast) return;
        toast.textContent = text;
        toast.style.display = 'block';
        clearTimeout(window.__cnmToastTimer);
        window.__cnmToastTimer = setTimeout(() => {
            toast.style.display = 'none';
        }, 3200);
    }
    window.cnmShowToast = showToast;

    // 4. Task Completed Count Updater
    function updateTaskSummary() {
        const taskList = document.getElementById('todayTaskList');
        if (!taskList) return;
        const checks = taskList.querySelectorAll('button.check');
        const total = checks.length;
        let completed = 0;
        checks.forEach(c => {
            if (c.classList.contains('done')) completed++;
        });
        const completedEl = document.getElementById('taskCompletedCount');
        const totalEl = document.getElementById('taskTotalCount');
        if (completedEl) completedEl.textContent = completed;
        if (totalEl) totalEl.textContent = total;
    }

    // 5. Today Screen Task Checkbox Toggle Handler
    document.addEventListener('click', (e) => {
        const checkBtn = e.target.closest('button.check[data-task-id]');
        if (!checkBtn || checkBtn.closest('#cnm-refocus-hub') || checkBtn.classList.contains('cnm-task-toggle-btn')) return;
        if (checkBtn.disabled || (window.CNM_PULSE_CONFIG && window.CNM_PULSE_CONFIG.isReadOnly)) {
            e.preventDefault();
            return;
        }
        
        e.preventDefault();
        const taskId = checkBtn.getAttribute('data-task-id');
        const source = checkBtn.getAttribute('data-task-source') || 'planner';
        const itemUid = checkBtn.getAttribute('data-item-uid') || '';
        const slot = checkBtn.getAttribute('data-slot') || '';
        const willBeDone = !checkBtn.classList.contains('done');

        // Optimistic UI toggle
        checkBtn.classList.toggle('done', willBeDone);
        checkBtn.textContent = willBeDone ? '✓' : '';
        const currentAria = checkBtn.getAttribute('aria-label') || '';
        checkBtn.setAttribute('aria-label', (willBeDone ? 'Reopen ' : 'Complete ') + currentAria.replace(/^(Reopen|Complete)\s*/, ''));
        updateTaskSummary();

        fetch('/wp-json/cnm-dashboard/v1/today/task-toggle', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
            },
            body: JSON.stringify({
                task_id: taskId,
                source: source,
                done: willBeDone,
                item_uid: itemUid,
                slot: slot
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast(willBeDone ? 'Task completed · Plans can change. Your progress stays.' : 'Task reopened');
            } else {
                // Revert optimistic change on failure
                checkBtn.classList.toggle('done', !willBeDone);
                checkBtn.textContent = !willBeDone ? '✓' : '';
                updateTaskSummary();
                showToast(data.error || 'Failed to update task.');
            }
        })
        .catch(err => {
            checkBtn.classList.toggle('done', !willBeDone);
            checkBtn.textContent = !willBeDone ? '✓' : '';
            updateTaskSummary();
            showToast('Network error updating task.');
        });
    });

    // 6. Real Journey: Revision Recall Flow
    // A. Reveal Explanation
    document.addEventListener('click', (e) => {
        const revealBtn = e.target.closest('#btnRevealExplanation, [data-action="reveal"]');
        if (!revealBtn) return;

        const explanationEl = document.getElementById('revealedExplanation');
        if (explanationEl) {
            explanationEl.style.display = 'block';
        }
        revealBtn.style.display = 'none';
    });

    // B. Record Recall Rating & Spaced Repetition Scheduling
    if (!window._cnmDueReviewItems && Array.isArray(window.cnmInitialDueReviewItems)) {
        window._cnmDueReviewItems = JSON.parse(JSON.stringify(window.cnmInitialDueReviewItems));
    }

    function renderActiveReviewCard(targetItem) {
        const card = document.getElementById('revisionCard');
        if (!card || !targetItem) return;

        card.setAttribute('data-item-uid', targetItem.item_uid);
        card.setAttribute('data-due-date', targetItem.next_review_date || '');

        const subjTag = document.getElementById('revisionSubjectTag') || card.querySelector('.tag.gold');
        if (subjTag) subjTag.textContent = 'DUE TODAY · ' + (targetItem.subject || '').toUpperCase();

        const titleEl = document.getElementById('revisionConceptTitle') || card.querySelector('h2');
        if (titleEl) titleEl.textContent = targetItem.concept_title || '';

        const promptEl = document.getElementById('revisionPrompt') || card.querySelector('p');
        if (promptEl) promptEl.textContent = 'Before looking at the explanation: ' + (targetItem.recall_prompt || '');

        const container = document.getElementById('revisionRevealContainer');
        if (container) {
            container.innerHTML = `
                <button type="button" class="btn primary" id="btnRevealExplanation" data-action="reveal">Reveal explanation</button>
                <div id="revealedExplanation" style="display: none; margin-top: 20px;">
                    <div class="feedback" id="revisionShortNote">
                        ${escapeHtml(targetItem.short_note || 'Concept explanation and key points.')}
                    </div>
                    <p class="mini" style="margin-top: 16px;">How did your recall go? This is your own assessment.</p>
                    <div class="cnm-recall-actions">
                        <button type="button" class="btn primary" data-action="record-recall" data-result="recalled_independently" data-uid="${escapeHtml(targetItem.item_uid)}">I recalled it</button>
                        <button type="button" class="btn" data-action="record-recall" data-result="partly_recalled" data-uid="${escapeHtml(targetItem.item_uid)}">Partly recalled</button>
                        <button type="button" class="btn" data-action="record-recall" data-result="could_not_recall" data-uid="${escapeHtml(targetItem.item_uid)}">Needed the explanation</button>
                    </div>
                </div>
            `;
        }

        // Update remaining queue list
        const queueBadge = document.getElementById('remainingQueueBadge');
        const queueList = document.getElementById('remainingQueueItemsList');
        if (window._cnmDueReviewItems) {
            const others = window._cnmDueReviewItems.filter(it => it.item_uid !== targetItem.item_uid && !it.latest_recall_result);
            if (queueBadge) queueBadge.textContent = `${others.length} remaining`;
            if (queueList) {
                if (others.length === 0) {
                    queueList.innerHTML = '<p class="mini" id="noRemainingQueueNotice" style="margin: 0; color: var(--muted);">No other review items due today. You are reviewing the last item in queue!</p>';
                } else {
                    queueList.innerHTML = `
                        <div style="display: flex; flex-direction: column; gap: 10px;" id="remainingQueueItemsInnerWrap">
                            ${others.map(rem => `
                                <div class="task cnm-due-queue-item" data-item-uid="${escapeHtml(rem.item_uid)}" data-due-date="${escapeHtml(rem.next_review_date || '')}" style="padding: 12px 14px; background: var(--bg); border: 1px solid var(--line); border-radius: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                                    <div style="display: flex; gap: 10px; align-items: center; min-width: 0;">
                                        <span class="tag">${escapeHtml((rem.subject || '').toUpperCase())}</span>
                                        <div class="detail" style="min-width: 0;">
                                            <strong>${escapeHtml(rem.concept_title)}</strong>
                                            <small style="display: block; color: var(--text-muted); font-size: 11px; margin-top: 2px;">
                                                Due: ${escapeHtml(rem.next_review_date || '')} · ${escapeHtml(rem.recall_prompt || 'Concept review')}
                                            </small>
                                        </div>
                                    </div>
                                    <button type="button" class="btn primary cnm-btn-load-review" data-action="load-review" data-uid="${escapeHtml(rem.item_uid)}" style="font-size: 12px; padding: 6px 12px; white-space: nowrap;">Review now →</button>
                                </div>
                            `).join('')}
                        </div>
                    `;
                }
            }
        }
    }

    document.addEventListener('click', (e) => {
        // Handle loading review item into active card
        const loadBtn = e.target.closest('button[data-action="load-review"]');
        if (loadBtn) {
            const uid = loadBtn.getAttribute('data-uid');
            if (uid && window._cnmDueReviewItems) {
                const target = window._cnmDueReviewItems.find(it => it.item_uid === uid);
                if (target) {
                    renderActiveReviewCard(target);
                    return;
                }
            }
        }

        const recallBtn = e.target.closest('button[data-action="record-recall"]');
        if (!recallBtn) return;

        const recallResult = recallBtn.getAttribute('data-result');
        const itemUid = recallBtn.getAttribute('data-uid');
        if (!itemUid || !recallResult) return;

        // Generate stable submission ID for idempotency:
        const submissionKey = 'cnm_sub_' + itemUid;
        let submissionId = sessionStorage.getItem(submissionKey);
        if (!submissionId) {
            submissionId = 'sub_' + Math.random().toString(36).substring(2, 10) + '_' + Date.now();
            sessionStorage.setItem(submissionKey, submissionId);
        }

        recallBtn.disabled = true;

        fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
            },
            body: JSON.stringify({
                submission_id: submissionId,
                item_uid: itemUid,
                recall_result: recallResult,
                target_student_id: (window.wpApiSettings && window.wpApiSettings.student_id) || 0
            })
        })
        .then(async (res) => {
            recallBtn.disabled = false;
            let data = {};
            try {
                data = await res.json();
            } catch (err) {
                data = { error: 'Failed to parse response' };
            }

            // Strictly require res.ok and successful payload. Error responses must fail closed.
            const isSuccess = res.ok && (data.success === true || data.code === 200) && !data.error;

            if (!isSuccess) {
                // Keep the exact same submissionId in sessionStorage so retry sends the identical logical submission identity
                const errorMsg = data.message || data.error || ('Submission failed (HTTP ' + res.status + ')');
                showToast(errorMsg);
                return;
            }

            // Format nextDate as readable date e.g. "29 October"
            let nextDate = data.next_review_date || 'in spaced interval';
            if (data.next_review_date && /^\d{4}-\d{2}-\d{2}$/.test(data.next_review_date)) {
                try {
                    const [y, m, d] = data.next_review_date.split('-');
                    const dateObj = new Date(parseInt(y, 10), parseInt(m, 10) - 1, parseInt(d, 10));
                    const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
                    nextDate = `${parseInt(d, 10)} ${monthNames[dateObj.getMonth()]}`;
                } catch(e) {}
            }

            // Update in-memory item state
            if (!window._cnmDueReviewItems && Array.isArray(window.cnmInitialDueReviewItems)) {
                window._cnmDueReviewItems = JSON.parse(JSON.stringify(window.cnmInitialDueReviewItems));
            }
            if (window._cnmDueReviewItems) {
                const reviewedItem = window._cnmDueReviewItems.find(it => it.item_uid === itemUid);
                if (reviewedItem) {
                    reviewedItem.latest_recall_result = recallResult;
                }
            }

            const unreviewed = (window._cnmDueReviewItems || []).filter(it => it.item_uid !== itemUid && !it.latest_recall_result);
                
            // Update revision container feedback state
            const container = document.getElementById('revisionRevealContainer');
            if (container) {
                if (unreviewed.length > 0) {
                    const nextItem = unreviewed[0];
                    container.innerHTML = `
                        <div class="feedback">
                            Review recorded as self-reported recall. Next review date: <strong>${nextDate}</strong>.
                        </div>
                        <div style="display: flex; gap: 12px; margin-top: 14px; align-items: center; flex-wrap: wrap;">
                            <button type="button" class="btn primary cnm-btn-load-review" id="btnNextDueReview" data-action="load-review" data-uid="${escapeHtml(nextItem.item_uid)}">
                                Review next concept (${escapeHtml(nextItem.concept_title)}) →
                            </button>
                            <a class="btn text" href="#today">Back to your day →</a>
                        </div>
                    `;
                } else {
                    container.innerHTML = `
                        <div class="feedback">
                            Review recorded as self-reported recall. Next review date: <strong>${nextDate}</strong>.
                        </div>
                        <a class="btn primary" href="#today" style="margin-top: 14px;">Back to your day →</a>
                    `;
                }
            }

            // Update remaining queue display
            const queueBadge = document.getElementById('remainingQueueBadge');
            const queueList = document.getElementById('remainingQueueItemsList');
            if (queueBadge) {
                queueBadge.textContent = `${unreviewed.length} remaining`;
            }
            if (queueList) {
                if (unreviewed.length === 0) {
                    queueList.innerHTML = '<p class="mini" id="noRemainingQueueNotice" style="margin: 0; color: var(--muted);">All reviews completed for today! (0 items remaining in queue)</p>';
                } else {
                    queueList.innerHTML = `
                        <div style="display: flex; flex-direction: column; gap: 10px;" id="remainingQueueItemsInnerWrap">
                            ${unreviewed.map(rem => `
                                <div class="task cnm-due-queue-item" data-item-uid="${escapeHtml(rem.item_uid)}" data-due-date="${escapeHtml(rem.next_review_date || '')}" style="padding: 12px 14px; background: var(--bg); border: 1px solid var(--line); border-radius: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                                    <div style="display: flex; gap: 10px; align-items: center; min-width: 0;">
                                        <span class="tag">${escapeHtml((rem.subject || '').toUpperCase())}</span>
                                        <div class="detail" style="min-width: 0;">
                                            <strong>${escapeHtml(rem.concept_title)}</strong>
                                            <small style="display: block; color: var(--text-muted); font-size: 11px; margin-top: 2px;">
                                                Due: ${escapeHtml(rem.next_review_date || '')} · ${escapeHtml(rem.recall_prompt || 'Concept review')}
                                            </small>
                                        </div>
                                    </div>
                                    <button type="button" class="btn primary cnm-btn-load-review" data-action="load-review" data-uid="${escapeHtml(rem.item_uid)}" style="font-size: 12px; padding: 6px 12px; white-space: nowrap;">Review now →</button>
                                </div>
                            `).join('')}
                        </div>
                    `;
                }
            }

            // Update task checkbox in Today plan strictly for this specific review queue item
            const todayTaskBtn = document.querySelector(`button.check[data-task-source="review_queue"][data-item-uid="${itemUid}"], .task[data-task-wrapper="due_rev_${itemUid}"] button.check`);
            if (todayTaskBtn) {
                todayTaskBtn.classList.add('done');
                todayTaskBtn.textContent = '✓';
                updateTaskSummary();
            }

            // Update Hero card in Today screen to "Review recorded."
            const heroCard = document.querySelector('#page-today .card.hero');
            if (heroCard) {
                const h2 = heroCard.querySelector('h2');
                const p = heroCard.querySelector('p');
                const cta = heroCard.querySelector('a.btn.primary');
                if (h2) h2.innerHTML = 'Review recorded.<br>Keep the learning going.';
                if (p) p.textContent = `You reviewed this concept. Your next review is scheduled for ${nextDate}. Continue your learning when you’re ready.`;
                if (cta) {
                    cta.textContent = 'Continue learning →';
                    cta.href = '/dashboard/courses';
                }
            }

            showToast('Review saved · Next review ' + nextDate);
        })
        .catch(err => {
            recallBtn.disabled = false;
            showToast('Network error recording review.');
        });
    });

    // 7. Adjust Today Modal Dialog (Rescheduling uncompleted work with explicit date)
    const dialog = document.getElementById('dialog');
    document.addEventListener('click', (e) => {
        const adjustBtn = e.target.closest('[data-action="adjust"]');
        if (!adjustBtn || !dialog) return;
        if (window.CNM_PULSE_CONFIG && window.CNM_PULSE_CONFIG.isReadOnly) return;

        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const tomorrowStr = tomorrow.toISOString().split('T')[0];

        dialog.innerHTML = `
            <div class="eyebrow">REFOCUS · ADJUST TODAY</div>
            <h2 style="margin-top: 12px;">Make today fit your energy.</h2>
            <p>Keep your essential review. Move uncompleted tasks to a new date when ready. Completed work always stays recorded.</p>
            <div style="margin: 16px 0;">
                <label for="reschedule-target-date" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px;">Choose a new date:</label>
                <input type="date" id="reschedule-target-date" min="${new Date().toISOString().split('T')[0]}" value="${tomorrowStr}" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px;">
            </div>
            <div class="actions">
                <button type="button" class="btn" id="btnCloseAdjustDialog">Cancel</button>
                <button type="button" class="btn primary" id="btnConfirmAdjust">Reschedule uncompleted tasks</button>
            </div>
        `;
        dialog.showModal();

        document.getElementById('btnCloseAdjustDialog')?.addEventListener('click', () => dialog.close());
        document.getElementById('btnConfirmAdjust')?.addEventListener('click', () => {
            const targetDateInput = document.getElementById('reschedule-target-date');
            const targetDate = targetDateInput ? targetDateInput.value : '';
            if (!targetDate) {
                const errMsg = (targetDateInput && targetDateInput.validity && targetDateInput.validity.badInput) 
                    ? 'Impossible calendar date. Please enter a valid date.' 
                    : 'Please select a valid date.';
                window.__lastRescheduleResponse = { status: 400, data: { error: errMsg } };
                showToast(errMsg);
                return;
            }

            fetch('/wp-json/cnm-dashboard/v1/today/reschedule-task', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    task_id: 'all_uncompleted',
                    target_date: targetDate,
                    target_student_id: (window.wpApiSettings && window.wpApiSettings.student_id) || 0
                })
            })
            .then(async res => {
                const data = await res.json();
                window.__lastRescheduleResponse = { status: res.status, data: data };
                if (res.ok && data.success) {
                    dialog.close();
                    showToast(data.message || `Tasks rescheduled to ${targetDate}. Completed work preserved.`);
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    showToast(data.error || 'Failed to reschedule tasks.');
                }
            })
            .catch(err => {
                window.__lastRescheduleResponse = { status: 0, error: err.message };
                showToast('Network error rescheduling tasks.');
            });
        });
    });

    // 8. Interactive Modals: Mentor, Barrier, Reset, Ask Doubt
    let timerInterval = null;
    document.addEventListener('click', (e) => {
        const actionBtn = e.target.closest('[data-action="mentor"], [data-action="barrier"], [data-action="reset"], [data-action="ask"]');
        if (!actionBtn || !dialog) return;

        const action = actionBtn.getAttribute('data-action');
        if (action === 'mentor') {
            dialog.innerHTML = `
                <div class="eyebrow">ACADEMIC MENTOR</div>
                <h2 style="margin-top: 12px;">Your mentor is Nikhil Sir</h2>
                <p>Discuss your weekly study plan, clarify syllabus pacing, or request personal guidance.</p>
                <p class="mini">In this connected workspace, mentor messages are scoped to your enrolled programs.</p>
                <div class="actions">
                    <button type="button" class="btn primary" id="btnDialogClose">Close</button>
                </div>
            `;
            dialog.showModal();
            document.getElementById('btnDialogClose')?.addEventListener('click', () => dialog.close());
        } else if (action === 'barrier') {
            dialog.innerHTML = `
                <div class="eyebrow">REWIRE · STUDY BARRIERS</div>
                <h2 style="margin-top: 12px;">What is getting in the way?</h2>
                <p>Choose one situation to explore. You don’t need to diagnose yourself.</p>
                <div style="display: flex; flex-direction: column; gap: 10px; margin: 16px 0;">
                    <button type="button" class="btn" id="btnBarrierProcrastinate">I keep postponing a difficult task</button>
                    <button type="button" class="btn" id="btnBarrierDifficult">The topic feels too complex</button>
                </div>
                <div class="actions">
                    <button type="button" class="btn" id="btnDialogClose">Close</button>
                </div>
            `;
            dialog.showModal();
            document.getElementById('btnDialogClose')?.addEventListener('click', () => dialog.close());
            document.getElementById('btnBarrierProcrastinate')?.addEventListener('click', () => {
                dialog.innerHTML = `
                    <div class="eyebrow">REWIRE · ONE EXPERIMENT</div>
                    <h2 style="margin-top: 12px;">Start with 5 minutes</h2>
                    <p>Choose only the first question, rather than the whole chapter. Give yourself permission to stop after five minutes.</p>
                    <p class="mini">Afterward, decide whether it helped. This is an experiment, not a rule.</p>
                    <div class="actions">
                        <button type="button" class="btn primary" id="btnDialogClose">Got it</button>
                    </div>
                `;
                document.getElementById('btnDialogClose')?.addEventListener('click', () => dialog.close());
            });
            document.getElementById('btnBarrierDifficult')?.addEventListener('click', () => {
                dialog.innerHTML = `
                    <div class="eyebrow">REWIRE · ONE EXPERIMENT</div>
                    <h2 style="margin-top: 12px;">Identify the first gap</h2>
                    <p>Open one worked example and identify the first line you don’t understand. Ask a doubt at that exact point.</p>
                    <div class="actions">
                        <button type="button" class="btn primary" id="btnDialogClose">Got it</button>
                    </div>
                `;
                document.getElementById('btnDialogClose')?.addEventListener('click', () => dialog.close());
            });
        } else if (action === 'reset') {
            clearInterval(timerInterval);
            let secs = 60;
            dialog.innerHTML = `
                <div class="eyebrow">REWIRE · RESET ENGINE</div>
                <h2 style="margin-top: 12px;">A moment with no score.</h2>
                <p>Take a comfortable pause. You can leave the screen, breathe normally, or simply sit quietly.</p>
                <div class="timer" id="timerCount" style="font-size: 52px; text-align: center; color: var(--gold); margin: 24px 0; font-family: monospace;">01:00</div>
                <p class="mini">No streak, points or recovery percentage. Stop whenever you want.</p>
                <div class="actions">
                    <button type="button" class="btn primary" id="btnStopTimer">Finish pause</button>
                </div>
            `;
            dialog.showModal();
            timerInterval = setInterval(() => {
                secs--;
                const timerEl = document.getElementById('timerCount');
                if (timerEl) {
                    timerEl.textContent = '00:' + String(secs).padStart(2, '0');
                }
                if (secs <= 0) {
                    clearInterval(timerInterval);
                    if (timerEl) timerEl.textContent = 'Take your time.';
                }
            }, 1000);
            document.getElementById('btnStopTimer')?.addEventListener('click', () => {
                clearInterval(timerInterval);
                dialog.close();
            });
        } else if (action === 'ask') {
            openAskDoubtDialog(actionBtn);
        }
    });

    if (dialog) {
        dialog.addEventListener('close', () => {
            clearInterval(timerInterval);
        });
    }

    // 9. Initial Load & Hash Change URL Router
    const defaultSpaRoute = document.getElementById('page-today') ? 'today' : (document.getElementById('page-dashboard') ? 'dashboard' : 'today');
    if (isSPAPage) {
        const initialTarget = window.location.hash.substring(1) || defaultSpaRoute;
        navigateTo(initialTarget);
    }

    window.addEventListener('hashchange', () => {
        if (isSPAPage) {
            const target = window.location.hash.substring(1) || defaultSpaRoute;
            navigateTo(target);
        }
    });

    // --- Academic Doubt Resolution & Persisted Doubts ---
    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
        });
    }

    async function loadStudentDoubts() {
        const listContainer = document.getElementById('doubtsListContainer');
        const badge = document.getElementById('doubtsHeaderBadge');
        if (!listContainer) return;

        try {
            const res = await fetch('/wp-json/cnm-dashboard/v1/courses/doubts/my', {
                headers: {
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                }
            });
            const data = await res.json();
            const doubts = data.doubts || [];

            if (badge) {
                badge.textContent = doubts.length > 0 ? `${doubts.length} Question${doubts.length > 1 ? 's' : ''}` : 'Academic Support';
            }

            if (doubts.length === 0) {
                listContainer.innerHTML = `
                    <div class="empty" style="padding: 40px 20px; text-align: center;">
                        <div class="eyebrow">A CLEAR START</div>
                        <h2>No open questions.</h2>
                        <p>When something is unclear, ask from the lesson or question you're working on so faculty has full context.</p>
                        <button type="button" class="btn primary" data-action="ask" style="margin-top: 10px;">+ Ask a question now</button>
                    </div>
                `;
                return;
            }

            let html = '<div style="display: flex; flex-direction: column; gap: 14px;">';
            doubts.forEach(d => {
                const isResolved = d.status === 'resolved';
                const statusClass = isResolved ? '' : 'gold';
                const createdDate = new Date(d.created_at).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
                const refLabel = d.reference_type === 'video_timestamp' 
                    ? ('⏱ Video @ ' + Math.floor(d.timestamp_seconds / 60) + ':' + String(d.timestamp_seconds % 60).padStart(2, '0'))
                    : (d.reference_type === 'checkpoint_question' ? 'Practice Question' : 'General Theory');

                html += `
                    <div class="card doubt-card" style="background: var(--bg); border: 1px solid var(--line); padding: 18px;" data-doubt-id="${d.id}">
                        <div class="title-row" style="align-items: flex-start; margin-bottom: 8px;">
                            <div>
                                <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 6px; flex-wrap: wrap;">
                                    <span class="tag ${statusClass}">${escapeHtml(d.status.toUpperCase())}</span>
                                    <span class="tag">${escapeHtml(refLabel)}</span>
                                    <span class="subtle" style="font-size: 11px;">${escapeHtml(createdDate)}</span>
                                </div>
                                <h3 style="font-size: 16px; margin: 4px 0; color: var(--text);">${escapeHtml(d.title)}</h3>
                            </div>
                            <button type="button" class="btn text toggle-doubt-btn" data-id="${d.id}" style="font-size: 12px; white-space: nowrap;">
                                View detail ▾
                            </button>
                        </div>

                        <div class="doubt-persisted-detail" id="doubtDetail_${d.id}" style="margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--line);">
                            <p style="margin: 0 0 10px; color: var(--text); font-size: 14px; line-height: 1.6;">${escapeHtml(d.content)}</p>
                            <div class="feedback" style="font-size: 12px; margin-top: 8px;">
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;"><a href="/dashboard/courses/${d.course_id}" style="color: var(--gold); text-decoration: underline; font-weight: 600;">${escapeHtml(d.course_title || ('Course #' + d.course_id))}</a><span style="color: var(--muted);">›</span><a href="/dashboard/courses/lesson/${d.lesson_id}" style="color: var(--text); text-decoration: underline;">${escapeHtml(d.lesson_title || ('Lesson #' + d.lesson_id))}</a></div>
                                <span style="display: block; margin-top: 4px; color: var(--muted);">${d.replies_count > 0 ? (d.replies_count + ' faculty reply received') : 'Awaiting faculty response.'}</span>
                            </div>
                        </div>
                    </div>
                `;
            });
            html += '</div>';
            listContainer.innerHTML = html;

            listContainer.querySelectorAll('.toggle-doubt-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = btn.getAttribute('data-id');
                    const detailEl = document.getElementById('doubtDetail_' + id);
                    if (detailEl) {
                        const isHidden = detailEl.style.display === 'none';
                        detailEl.style.display = isHidden ? 'block' : 'none';
                        btn.textContent = isHidden ? 'Hide detail ▴' : 'View detail ▾';
                    }
                });
            });
        } catch (err) {
            console.error('Failed to load student doubts:', err);
        }
    }
    window.loadStudentDoubts = loadStudentDoubts;

    function openAskDoubtDialog(openerEl) {
        const dialog = document.getElementById('dialog');
        if (!dialog) return;

        let lastFocused = openerEl || document.activeElement;
        if (!lastFocused || lastFocused === document.body) {
            lastFocused = document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
        }

        const coursesList = window.cnmCoursesWithLessons || [];
        let optionsHtml = '';
        coursesList.forEach(c => {
            if (c.lessons && c.lessons.length > 0) {
                c.lessons.forEach(l => {
                    optionsHtml += `<option value="${c.id}:${l.id}">${escapeHtml(c.title)} — ${escapeHtml(l.title)}</option>`;
                });
            }
        });

        if (!optionsHtml) {
            optionsHtml = `<option value="292:436">Physics Foundations: Mechanics [Founder Demo] — Newton's Laws & Free Body Diagrams</option>`;
        }

        dialog.innerHTML = `
            <div class="dialog-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 14px; border-bottom: 1px solid var(--line); padding-bottom: 12px;">
                <div>
                    <div class="eyebrow">ACADEMIC DOUBTS</div>
                    <h2 style="margin: 6px 0 0; font-size: 20px;">What would you like to clarify?</h2>
                    <p class="mini" style="margin: 4px 0 0;">Faculty answers with full academic context from your active courses.</p>
                </div>
                <button type="button" class="btn text" id="btnDialogCloseX" aria-label="Close" style="font-size: 18px; padding: 2px 6px; line-height: 1;">✕</button>
            </div>

            <div class="dialog-scroll-body" style="overflow-y: auto; max-height: calc(85vh - 130px); overscroll-behavior: contain;">
                <div id="doubtModalError" class="feedback error" style="display: none; margin-bottom: 12px; color: #f87171; border-color: rgba(239,68,68,0.4); padding: 8px 12px; font-size: 12px;"></div>

                <form id="formSubmitDoubt" style="display: flex; flex-direction: column; gap: 14px;">
                    <div>
                        <label for="doubtCourseLessonSelect" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px;">Active Course & Lesson:</label>
                        <select id="doubtCourseLessonSelect" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; font-size: 13px;">
                            ${optionsHtml}
                        </select>
                    </div>

                    <div>
                        <label for="doubtTitleInput" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px;">Question title / summary:</label>
                        <input type="text" id="doubtTitleInput" placeholder="e.g. Free-body diagram resolution on inclined plane" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; font-size: 14px;" required />
                    </div>

                    <div>
                        <label for="doubtContentInput" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px;">Detailed question description:</label>
                        <textarea id="doubtContentInput" rows="4" placeholder="Describe the specific step, equation, or concept that is unclear..." style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; font-size: 14px;" required></textarea>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label for="doubtRefTypeSelect" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px;">Reference Type:</label>
                            <select id="doubtRefTypeSelect" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; font-size: 13px;">
                                <option value="general">General Concept</option>
                                <option value="video_timestamp">Video Timestamp</option>
                                <option value="checkpoint_question">Checkpoint Question</option>
                            </select>
                        </div>
                        <div id="doubtTimestampWrap" style="display: none;">
                            <label for="doubtTimestampInput" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px;">Timestamp (seconds):</label>
                            <input type="number" id="doubtTimestampInput" min="0" placeholder="e.g. 75" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; font-size: 14px;" />
                        </div>
                    </div>

                    <div class="actions" style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 10px;">
                        <button type="button" class="btn" id="btnDialogClose">Cancel</button>
                        <button type="submit" class="btn primary" id="btnSubmitDoubt">Submit doubt</button>
                    </div>
                </form>
            </div>
        `;

        dialog.showModal();
        document.body.style.overflow = 'hidden';

        setTimeout(() => {
            const titleInp = document.getElementById('doubtTitleInput');
            if (titleInp) titleInp.focus();
        }, 50);

        const refSelect = document.getElementById('doubtRefTypeSelect');
        const tsWrap = document.getElementById('doubtTimestampWrap');
        if (refSelect && tsWrap) {
            refSelect.addEventListener('change', () => {
                tsWrap.style.display = refSelect.value === 'video_timestamp' ? 'block' : 'none';
            });
        }

        const returnFocus = () => {
            document.body.style.overflow = '';
            setTimeout(() => {
                const target = lastFocused || document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
                if (target && typeof target.focus === 'function') {
                    target.focus();
                }
            }, 50);
        };

        const closeHandler = () => {
            dialog.close();
            returnFocus();
        };

        document.getElementById('btnDialogClose')?.addEventListener('click', closeHandler);
        document.getElementById('btnDialogCloseX')?.addEventListener('click', closeHandler);

        dialog.addEventListener('cancel', () => {
            returnFocus();
        }, { once: true });

        dialog.addEventListener('close', () => {
            returnFocus();
        }, { once: true });

        const form = document.getElementById('formSubmitDoubt');
        if (form) {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btnSubmit = document.getElementById('btnSubmitDoubt');
                const errBox = document.getElementById('doubtModalError');

                const val = document.getElementById('doubtCourseLessonSelect')?.value || '';
                const [courseIdStr, lessonIdStr] = val.split(':');
                const courseId = parseInt(courseIdStr, 10) || 0;
                const lessonId = parseInt(lessonIdStr, 10) || 0;
                const title = document.getElementById('doubtTitleInput')?.value.trim() || '';
                const content = document.getElementById('doubtContentInput')?.value.trim() || '';
                const refType = document.getElementById('doubtRefTypeSelect')?.value || 'general';
                const tsVal = document.getElementById('doubtTimestampInput')?.value;
                const timestampSeconds = (refType === 'video_timestamp' && tsVal) ? parseInt(tsVal, 10) : null;

                if (!title || !content) {
                    if (errBox) {
                        errBox.textContent = 'Please fill in both question title and description.';
                        errBox.style.display = 'block';
                    }
                    return;
                }

                if (courseId <= 0 || lessonId <= 0) {
                    if (errBox) {
                        errBox.textContent = 'Please select a valid course and lesson.';
                        errBox.style.display = 'block';
                    }
                    return;
                }

                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.textContent = 'Submitting...';
                }

                const actionId = 'doubt_' + ((window.wpApiSettings && window.wpApiSettings.student_id) || '0') + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);

                try {
                    const res = await fetch('/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                        },
                        body: JSON.stringify({
                            action_id: actionId,
                            course_id: courseId,
                            lesson_id: lessonId,
                            title: title,
                            content: content,
                            reference_type: refType,
                            timestamp_seconds: timestampSeconds
                        })
                    });

                    const data = await res.json();
                    if (!res.ok || !data.success) {
                        throw new Error(data.message || data.error || 'Failed to submit doubt.');
                    }

                    dialog.close();
                    document.body.style.overflow = '';
                    lastFocused?.focus();
                    showToast('Doubt submitted to faculty queue.');

                    await loadStudentDoubts();
                } catch (err) {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.textContent = 'Submit doubt';
                    }
                    if (errBox) {
                        errBox.textContent = err.message || 'Error submitting doubt.';
                        errBox.style.display = 'block';
                    }
                }
            });
        }
    }
    window.openAskDoubtDialog = openAskDoubtDialog;

    // Expose navigateTo globally
    window.cnmNavigateTo = function(targetId) {
        if (targetId === 'courses') {
            window.location.href = '/dashboard/courses';
            return;
        }
        if (targetId === 'live-sessions' || targetId === 'sessions') {
            window.location.href = '/dashboard/live-sessions';
            return;
        }
        if (isSPAPage) {
            navigateTo(targetId);
        } else {
            window.location.href = '/dashboard#' + targetId;
        }
    };
    window.navigateTo = window.cnmNavigateTo;
    window.switchPage = window.cnmNavigateTo;
});

// Reusable Frontend Pagination UI Renderer
window.cnmRenderPagination = function(containerId, currentPage, totalPages, onPageChangeFunctionName) {
    const container = document.getElementById(containerId);
    if (!container) return;

    if (totalPages <= 1) {
        container.innerHTML = '';
        container.style.display = 'none';
        return;
    }

    container.style.display = 'flex';
    container.style.justifyContent = 'center';
    container.style.alignItems = 'center';
    container.style.gap = '10px';
    container.style.marginTop = '20px';

    let html = '';
    
    // Previous button
    if (currentPage > 1) {
        html += `<button class="cnm-btn" style="padding: 6px 12px; font-size: 13px; background: rgba(255,255,255,0.06); color: #fff; border: 1px solid var(--border-color); cursor: pointer;" onclick="window.${onPageChangeFunctionName}(${currentPage - 1})">Prev</button>`;
    } else {
        html += `<button class="cnm-btn" style="padding: 6px 12px; font-size: 13px; background: rgba(255,255,255,0.02); color: var(--text-secondary); border: 1px solid var(--border-color); cursor: not-allowed;" disabled>Prev</button>`;
    }

    // Page indicator
    html += `<span class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary);">Page <strong>${currentPage}</strong> of ${totalPages}</span>`;

    // Next button
    if (currentPage < totalPages) {
        html += `<button class="cnm-btn" style="padding: 6px 12px; font-size: 13px; background: rgba(255,255,255,0.06); color: #fff; border: 1px solid var(--border-color); cursor: pointer;" onclick="window.${onPageChangeFunctionName}(${currentPage + 1})">Next</button>`;
    } else {
        html += `<button class="cnm-btn" style="padding: 6px 12px; font-size: 13px; background: rgba(255,255,255,0.02); color: var(--text-secondary); border: 1px solid var(--border-color); cursor: not-allowed;" disabled>Next</button>`;
    }

    container.innerHTML = html;
};
