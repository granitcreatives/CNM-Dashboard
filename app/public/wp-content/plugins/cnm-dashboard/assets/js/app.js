/**
 * CNM Student Dashboard - Modern Vanilla JS Frontend App Shell Controller
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Navigation Panel Switches
    const navLinks = document.querySelectorAll('.cnm-nav-link');
    const pages = document.querySelectorAll('.cnm-content-page');
    const pageTitleHeader = document.getElementById('pageTitle');

    const isSPAPage = pages.length > 0;

    function navigateTo(targetId) {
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
            const targetId = link.getAttribute('data-target');
            if (targetId === 'logout') {
                return; // Allow standard href redirection for logout links
            }
            
            if (!isSPAPage) {
                return; // Allow normal link redirection on non-SPA views
            }
            
            e.preventDefault();
            navigateTo(targetId);
            
            // Close mobile sidebar overlay automatically on link click
            const sidebar = document.getElementById('cnmSidebar');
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

    // 3. Initial Load URL Router
    if (isSPAPage) {
        const initialTarget = window.location.hash.substring(1) || 'dashboard';
        navigateTo(initialTarget);
    }

    // Expose navigateTo globally
    window.cnmNavigateTo = function(targetId) {
        if (isSPAPage) {
            navigateTo(targetId);
        } else {
            window.location.href = '<?php echo esc_url(site_url("/dashboard#")); ?>' + targetId;
        }
    };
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
