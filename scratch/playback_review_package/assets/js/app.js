/**
 * CNM Student Dashboard - Modern Vanilla JS Frontend App Shell Controller
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Navigation Panel Switches
    const navLinks = document.querySelectorAll('.cnm-nav-link');
    const pages = document.querySelectorAll('.cnm-content-page');
    const pageTitleHeader = document.getElementById('pageTitle');

    const isSPAPage = pages.length > 0;
    
    // Explicit white-list of enabled Phase 1 tools
    const ALLOWED_ROUTES = [
        'dashboard',
        'refocus-rank-snapshot',
        'refocus-power-planner',
        'refocus-planner',
        'daily-missions',
        'refocus-missions',
        'focus-block',
        'refocus',
        'refocus-win-vault',
        'identity-audit',
        'rewire-identity-audit',
        'win-vault',
        'rewire-win-vault',
        'rewire-identity',
        'identity',
        'rewire-bugs',
        'bug-tracker',
        'rewire-power-zone',
        'power-zone',
        'rewire-reset',
        'reset-engine',
        'rewire-emergency',
        'emergency-mode',
        'rewire-operator',
        'operator-profile',
        'operator',
        'rewire-radar',
        'progress-radar',
        'radar',
        'progress',
        'brain-dump',
        'rise-score',
        'rise-fear',
        'rise-panic',
        'rise-card',
        'refocus-blueprint',
        'blueprint',
        'refocus-autopsy',
        'autopsy',
        'mock-autopsy'
    ];

    function normalizeTargetId(targetId) {
        if (!targetId) return 'dashboard';
        try { targetId = decodeURIComponent(targetId); } catch(e) {}
        targetId = targetId.trim().toLowerCase().replace(/[\s_]+/g, '-');
        if (targetId === 'blueprint' || targetId === '90-day-blueprint' || targetId === 'refocus-blueprint') targetId = 'refocus-blueprint';
        if (targetId === 'autopsy' || targetId === 'mock-autopsy' || targetId === 'refocus-autopsy') targetId = 'refocus-autopsy';
        if (targetId === 'focus' || targetId === 'refocus') targetId = 'focus-block';
        if (targetId === 'win-vault' || targetId === 'refocus-win') targetId = 'refocus-win-vault';
        if (targetId === 'missions' || targetId === 'refocus-missions') targetId = 'daily-missions';
        if (targetId === 'power-planner' || targetId === 'planner' || targetId === 'refocus-planner') targetId = 'refocus-power-planner';
        if (targetId === 'rank-snapshot' || targetId === 'snapshot') targetId = 'refocus-rank-snapshot';
        if (targetId === 'identity' || targetId === 'identity-audit' || targetId === 'rewire-identity' || targetId === 'rewire-identity-audit') targetId = 'identity-audit';
        if (targetId === 'bugs' || targetId === 'bug-tracker' || targetId === 'rewire-bug-tracker') targetId = 'rewire-bugs';
        if (targetId === 'power-zone' || targetId === 'rewire-power') targetId = 'rewire-power-zone';
        if (targetId === 'reset' || targetId === 'reset-engine' || targetId === 'rewire-reset-engine') targetId = 'rewire-reset';
        if (targetId === 'emergency' || targetId === 'emergency-mode' || targetId === 'rewire-emergency-mode') targetId = 'rewire-emergency';
        if (targetId === 'operator' || targetId === 'operator-profile' || targetId === 'rewire-operator') targetId = 'rewire-operator';
        if (targetId === 'radar' || targetId === 'progress-radar' || targetId === 'rewire-radar' || targetId === 'progress') targetId = 'rewire-radar';
        return targetId;
    }

    function navigateTo(targetId) {
        targetId = normalizeTargetId(targetId);

        // Enforce route restriction for disabled tools
        if (targetId && !ALLOWED_ROUTES.includes(targetId)) {
            console.warn(`[CNM OS] Blocked access to disabled route: #${targetId}. Redirecting to Rank Snapshot.`);
            targetId = 'refocus-rank-snapshot';
        }

        let devPlaceholder = document.getElementById('cnm-dev-placeholder');
        let found = false;

        // Toggle view containers
        pages.forEach(page => {
            if (page.id === `page-${targetId}`) {
                page.style.display = 'block';
                found = true;
            } else {
                page.style.display = 'none';
            }
        });

        // Always scroll to top so the student lands at the top of the page (e.g. Focus Block timer centerpiece)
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
                <span style="font-size: 48px; display: block; margin-bottom: 16px;">âš ï¸</span>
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

        // Toggle active menu indicators
        navLinks.forEach(link => {
            if (link.getAttribute('data-target') === targetId) {
                link.classList.add('active');
                
                // Update header title based on active menu label
                if (pageTitleHeader) {
                    const navLabel = link.querySelector('.cnm-nav-label');
                    pageTitleHeader.textContent = navLabel ? navLabel.textContent.trim() : link.textContent.trim();
                }
            } else {
                link.classList.remove('active');
            }
        });

        // Sync browser hash tag
        window.location.hash = targetId;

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

            const targetId = link.getAttribute('data-target');
            if (targetId === 'logout') {
                return; // Allow standard href redirection for logout links
            }
            
            if (!isSPAPage) {
                return; // Allow normal link redirection on non-SPA views
            }
            
            e.preventDefault();
            navigateTo(targetId);
            
            if (sidebar && sidebar.classList.contains('sidebar-open')) {
                sidebar.classList.remove('sidebar-open');
            }
        });
    });

    // 2. Mobile Responsive Toggle
    const mobileToggleBtn = document.getElementById('mobileToggle');
    const sidebar = document.getElementById('cnmSidebar');

    if (mobileToggleBtn && sidebar) {
        mobileToggleBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebar.classList.toggle('sidebar-open');
        });

        // Close sidebar if user clicks outside of it on mobile views
        document.addEventListener('click', (e) => {
            if (sidebar.classList.contains('sidebar-open') && !sidebar.contains(e.target) && !mobileToggleBtn.contains(e.target)) {
                sidebar.classList.remove('sidebar-open');
            }
        });
    }

    // 3. Initial Load & Hash Change URL Router
    if (isSPAPage) {
        const initialTarget = window.location.hash.substring(1) || 'dashboard';
        navigateTo(initialTarget);
    }

    window.addEventListener('hashchange', () => {
        if (isSPAPage) {
            const target = window.location.hash.substring(1) || 'dashboard';
            navigateTo(target);
        }
    });

    // Expose navigateTo globally
    window.cnmNavigateTo = function(targetId) {
        if (isSPAPage) {
            navigateTo(targetId);
        } else {
            window.location.href = '/dashboard#' + targetId;
        }
    };
    window.navigateTo = window.cnmNavigateTo;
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


