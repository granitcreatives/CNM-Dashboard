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
        // Toggle view containers
        pages.forEach(page => {
            if (page.id === `page-${targetId}`) {
                page.style.display = 'block';
            } else {
                page.style.display = 'none';
            }
        });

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
});
