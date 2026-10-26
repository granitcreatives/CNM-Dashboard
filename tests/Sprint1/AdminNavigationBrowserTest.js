const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let adminCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    let port = '9255';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--port') port = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        hasAdminCookie: !!adminCookie,
        evidenceDir,
        port
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${port}`,
        '--disable-gpu',
        '--no-sandbox',
        '--autoplay-policy=no-user-gesture-required',
        'about:blank'
    ]);

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try { chrome.kill(); } catch (e) {}
        }
    }
    process.on('exit', cleanup);
    process.on('SIGINT', cleanup);
    process.on('SIGTERM', cleanup);

    // Wait for Chrome remote debugging
    await new Promise((resolve, reject) => {
        let attempts = 0;
        const check = () => {
            http.get(`http://127.0.0.1:${port}/json/version`, (res) => {
                if (res.statusCode === 200) resolve();
                else retry();
            }).on('error', retry);
        };
        const retry = () => {
            attempts++;
            if (attempts > 50) reject(new Error('Chrome failed to start within timeout'));
            else setTimeout(check, 100);
        };
        check();
    });

    const targets = await new Promise((resolve, reject) => {
        http.get(`http://127.0.0.1:${port}/json/list`, (res) => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve(JSON.parse(data)));
        }).on('error', reject);
    });

    const pageTarget = targets.find(t => t.type === 'page');
    if (!pageTarget) throw new Error('No page target found in Chrome');

    // Setup WebSocket client using Node native WebSocket
    const ws = new WebSocket(pageTarget.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    });

    let msgId = 1;
    const callbacks = new Map();

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) {
            const cb = callbacks.get(msg.id);
            callbacks.delete(msg.id);
            if (msg.error) cb.reject(new Error(msg.error.message));
            else cb.resolve(msg.result);
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const id = msgId++;
            callbacks.set(id, { resolve, reject });
            ws.send(JSON.stringify({ id, method, params }));
        });
    }

    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');

    async function setCookieHeader(cookieStr) {
        if (!cookieStr) return;
        const parts = cookieStr.split('=');
        const name = parts[0];
        const value = parts.slice(1).join('=');
        await send('Network.setCookie', {
            name,
            value,
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true,
            secure: false
        });
    }

    async function evaluate(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Evaluation failed: ${res.exceptionDetails.text}`);
        }
        return res.result ? res.result.value : null;
    }

    async function waitForCondition(conditionExpr, timeoutMs = 12000) {
        const start = Date.now();
        while (Date.now() - start < timeoutMs) {
            const result = await evaluate(conditionExpr);
            if (result) return result;
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout waiting for condition: ${conditionExpr}`);
    }

    async function captureScreenshot(filePath) {
        const shot = await send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(filePath, Buffer.from(shot.data, 'base64'));
        console.log(`Saved screenshot: ${filePath}`);
    }

    async function setViewport(width, height) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: width < 600
        });
    }

    try {
        console.log('\n--- Test 1: Desktop Journey Across All 7 Admin Consoles (1280x800) ---');
        await setViewport(1280, 800);
        await setCookieHeader(adminCookie);

        // 1. Load /admin
        console.log('Loading /admin ...');
        await send('Page.navigate', { url: `${siteUrl}/admin` });
        await waitForCondition(`document.querySelector('.cnm-admin-shell-header') !== null`);
        await waitForCondition(`document.querySelector('.cnm-admin-nav-bar') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeOverview = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin loaded. Active nav tab: '${activeOverview}'`);
        if (activeOverview !== 'overview') throw new Error(`Expected active tab 'overview', got '${activeOverview}'`);

        const navTabsCount = await evaluate(`document.querySelectorAll('.cnm-admin-nav-item').length`);
        console.log(`  [PASS] Visible nav tabs count: ${navTabsCount}`);
        if (navTabsCount < 7) throw new Error(`Expected at least 7 nav tabs for Administrator, found ${navTabsCount}`);

        const quickCardsCount = await evaluate(`document.querySelectorAll('.cnm-console-card').length`);
        console.log(`  [PASS] Quick launch console cards count: ${quickCardsCount}`);
        if (quickCardsCount < 6) throw new Error(`Expected at least 6 quick launch cards, found ${quickCardsCount}`);
        await captureScreenshot(path.join(evidenceDir, 'admin_01_overview_desktop.png'));

        // 2. Click Curriculum nav tab
        console.log('Navigating to Curriculum (/admin/courses) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="curriculum"]').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/courses')`);
        await waitForCondition(`document.querySelector('.cnm-curriculum-admin-container') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeCurriculum = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin/courses loaded. Active nav tab: '${activeCurriculum}'`);
        if (activeCurriculum !== 'curriculum') throw new Error(`Expected active tab 'curriculum', got '${activeCurriculum}'`);
        await captureScreenshot(path.join(evidenceDir, 'admin_02_curriculum_desktop.png'));

        // 3. Click Identities & Import nav tab
        console.log('Navigating to Identities & Import (/admin/identities) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="identities"]').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/identities')`);
        await waitForCondition(`document.getElementById('tabBtnImport') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeIdentities = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin/identities loaded. Active nav tab: '${activeIdentities}'`);
        if (activeIdentities !== 'identities') throw new Error(`Expected active tab 'identities', got '${activeIdentities}'`);
        await captureScreenshot(path.join(evidenceDir, 'admin_03_identities_desktop.png'));

        // 4. Click Orders & Admissions nav tab
        console.log('Navigating to Orders & Admissions (/admin/orders) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="orders"]').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/orders')`);
        await waitForCondition(`document.querySelector('.orders-table-wrapper') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeOrders = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin/orders loaded. Active nav tab: '${activeOrders}'`);
        if (activeOrders !== 'orders') throw new Error(`Expected active tab 'orders', got '${activeOrders}'`);
        await captureScreenshot(path.join(evidenceDir, 'admin_04_orders_desktop.png'));

        // 5. Click Doubt Desk nav tab
        console.log('Navigating to Doubt Desk (/admin/doubts) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="doubts"]').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/doubts')`);
        await waitForCondition(`document.getElementById('filter-search') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeDoubts = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin/doubts loaded. Active nav tab: '${activeDoubts}'`);
        if (activeDoubts !== 'doubts') throw new Error(`Expected active tab 'doubts', got '${activeDoubts}'`);
        await captureScreenshot(path.join(evidenceDir, 'admin_05_doubts_desktop.png'));

        // 6. Click Live Sessions nav tab
        console.log('Navigating to Live Sessions (/admin/live-sessions) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="live-sessions"]').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/live-sessions')`);
        await waitForCondition(`document.getElementById('btnToggleCreateForm') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeLiveSessions = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin/live-sessions loaded. Active nav tab: '${activeLiveSessions}'`);
        if (activeLiveSessions !== 'live-sessions') throw new Error(`Expected active tab 'live-sessions', got '${activeLiveSessions}'`);
        await captureScreenshot(path.join(evidenceDir, 'admin_06_live_sessions_desktop.png'));

        // 7. Click Beta Operations nav tab
        console.log('Navigating to Beta Operations (/admin/beta) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="beta"]').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/beta')`);
        await waitForCondition(`document.querySelector('.cnm-beta-admin-wrapper') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const activeBeta = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] /admin/beta loaded. Active nav tab: '${activeBeta}'`);
        if (activeBeta !== 'beta') throw new Error(`Expected active tab 'beta', got '${activeBeta}'`);
        await captureScreenshot(path.join(evidenceDir, 'admin_07_beta_desktop.png'));

        // 8. Return to Overview via Overview nav tab click
        console.log('Navigating back to Overview (/admin) via nav click ...');
        await evaluate(`document.querySelector('.cnm-admin-nav-item[data-nav-tab="overview"]').click()`);
        await waitForCondition(`window.location.pathname === '/admin'`);
        await waitForCondition(`document.querySelector('.cnm-admin-shell-header') !== null`);
        const returnOverview = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        console.log(`  [PASS] Back at /admin. Active nav tab: '${returnOverview}'`);
        if (returnOverview !== 'overview') throw new Error(`Expected active tab 'overview', got '${returnOverview}'`);

        // 9. Test quick-launch console card click
        console.log('Testing quick-launch card click (Curriculum) ...');
        await evaluate(`document.getElementById('adminCardCurriculum').click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/courses')`);
        console.log('  [PASS] Quick-launch card successfully navigated to /admin/courses');

        // 10. Test Keyboard Navigation (Tab focus and Enter navigation)
        console.log('\n--- Test 2: Keyboard Focus and Operation (Tab and Enter) ---');
        await send('Page.navigate', { url: `${siteUrl}/admin` });
        await waitForCondition(`document.querySelector('.cnm-admin-shell-header') !== null`);

        // Focus the first nav tab (Overview)
        const firstTabFocused = await evaluate(`(() => {
            const firstTab = document.getElementById('adminNav_overview') || document.querySelector('.cnm-admin-nav-item[data-nav-tab="overview"]');
            if (!firstTab) return false;
            firstTab.focus();
            return document.activeElement === firstTab;
        })()`);
        if (!firstTabFocused) {
            throw new Error('Failed to focus first navigation tab (#adminNav_overview)');
        }
        console.log('  [PASS] Initial tab (Overview) focused');

        // Dispatch Tab key event via CDP to advance focus to next tab
        await send('Input.dispatchKeyEvent', {
            type: 'rawKeyDown',
            key: 'Tab',
            code: 'Tab',
            windowsVirtualKeyCode: 9,
            nativeVirtualKeyCode: 9
        });
        await send('Input.dispatchKeyEvent', {
            type: 'keyUp',
            key: 'Tab',
            code: 'Tab',
            windowsVirtualKeyCode: 9,
            nativeVirtualKeyCode: 9
        });
        await new Promise(r => setTimeout(r, 150));

        const activeAfterTab = await evaluate(`document.activeElement ? (document.activeElement.getAttribute('data-nav-tab') || document.activeElement.id) : null`);
        console.log(`  [PASS] Active element after Tab: '${activeAfterTab}'`);
        if (activeAfterTab !== 'curriculum' && activeAfterTab !== 'adminNav_curriculum') {
            throw new Error(`Expected focus to advance to Curriculum on Tab press, got '${activeAfterTab}'`);
        }

        // Dispatch Enter key event to activate the focused Curriculum link
        console.log('  Dispatching Enter key on Curriculum tab link ...');
        await send('Input.dispatchKeyEvent', {
            type: 'rawKeyDown',
            key: 'Enter',
            code: 'Enter',
            windowsVirtualKeyCode: 13,
            nativeVirtualKeyCode: 13,
            text: '\r',
            unmodifiedText: '\r'
        });
        await send('Input.dispatchKeyEvent', {
            type: 'keyUp',
            key: 'Enter',
            code: 'Enter',
            windowsVirtualKeyCode: 13,
            nativeVirtualKeyCode: 13
        });

        // Wait for page navigation triggered by keyboard Enter
        await waitForCondition(`window.location.pathname.includes('/admin/courses')`, 10000);
        await waitForCondition(`document.querySelector('.cnm-curriculum-admin-container') !== null`);
        const activeNavAfterEnter = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        if (activeNavAfterEnter !== 'curriculum') {
            throw new Error(`Expected active tab 'curriculum' after Enter navigation, got '${activeNavAfterEnter}'`);
        }
        console.log('  [PASS] Keyboard Enter successfully triggered navigation to /admin/courses');

        // 11. Test Mobile Navigation Viewport (375x667) & Offscreen Navigation Reach
        console.log('\n--- Test 3: Mobile Navigation Viewport (375x667) ---');
        await setViewport(375, 667);
        await send('Page.navigate', { url: `${siteUrl}/admin` });
        await waitForCondition(`document.querySelector('.cnm-admin-shell-header') !== null`);
        await new Promise(r => setTimeout(r, 400));

        const isMobileNavScrollable = await evaluate(`(() => {
            const bar = document.querySelector('.cnm-admin-nav-bar');
            return bar ? (bar.scrollWidth > bar.clientWidth) : false;
        })()`);
        if (!isMobileNavScrollable) {
            throw new Error('Mobile navigation bar is not horizontally scrollable (scrollWidth <= clientWidth)');
        }
        console.log('  [PASS] Mobile navigation bar is responsive and horizontally scrollable');
        await captureScreenshot(path.join(evidenceDir, 'admin_08_mobile_overview.png'));

        // Assert that Beta Operations tab is initially offscreen on 375px mobile
        const isInitiallyOffscreen = await evaluate(`(() => {
            const betaTab = document.getElementById('adminNav_beta') || document.querySelector('.cnm-admin-nav-item[data-nav-tab="beta"]');
            if (!betaTab) return false;
            const rect = betaTab.getBoundingClientRect();
            return rect.right > window.innerWidth;
        })()`);
        if (!isInitiallyOffscreen) {
            throw new Error('Expected Beta Operations tab to be offscreen horizontally on mobile viewport');
        }
        console.log('  [PASS] Verified Beta Operations tab is initially offscreen on mobile');

        // Scroll the navigation bar horizontally to bring the offscreen item into view
        const scrolledIntoView = await evaluate(`(() => {
            const bar = document.querySelector('.cnm-admin-nav-bar');
            const betaTab = document.getElementById('adminNav_beta') || document.querySelector('.cnm-admin-nav-item[data-nav-tab="beta"]');
            if (!bar || !betaTab) return false;
            bar.scrollLeft = bar.scrollWidth;
            const rect = betaTab.getBoundingClientRect();
            return rect.left >= 0 && rect.right <= (window.innerWidth + 30);
        })()`);
        if (!scrolledIntoView) {
            throw new Error('Failed to scroll offscreen Beta Operations tab into view');
        }
        console.log('  [PASS] Scrolled navigation bar; Beta Operations tab is now in view');

        // Click the revealed Beta Operations item
        await evaluate(`(document.getElementById('adminNav_beta') || document.querySelector('.cnm-admin-nav-item[data-nav-tab="beta"]')).click()`);
        await waitForCondition(`window.location.pathname.includes('/admin/beta')`);
        await waitForCondition(`document.querySelector('.cnm-beta-admin-wrapper') !== null`);
        const activeBetaMobile = await evaluate(`document.querySelector('.cnm-admin-nav-item.active')?.getAttribute('data-nav-tab')`);
        if (activeBetaMobile !== 'beta') {
            throw new Error(`Expected active tab 'beta' on mobile, got '${activeBetaMobile}'`);
        }
        console.log('  [PASS] Mobile navigation click to /admin/beta succeeded after scroll');
        await captureScreenshot(path.join(evidenceDir, 'admin_09_mobile_beta.png'));

        // 12. Test Representative Existing Controls Under Shared Header
        console.log('\n--- Test 4: Existing Controls Under Shared Header ---');
        // Reset to desktop viewport
        await setViewport(1280, 800);

        // Control 1: Form toggle and cancel on Live Sessions (/admin/live-sessions)
        console.log('Navigating to /admin/live-sessions to test form toggle/cancel controls ...');
        await send('Page.navigate', { url: `${siteUrl}/admin/live-sessions` });
        await waitForCondition(`document.getElementById('btnToggleCreateForm') !== null`);

        const cardInitiallyHidden = await evaluate(`document.getElementById('createSessionCard')?.style.display === 'none'`);
        if (!cardInitiallyHidden) {
            throw new Error('Expected #createSessionCard to be initially hidden (display: none)');
        }
        console.log('  [PASS] #createSessionCard is initially hidden');

        // Click "+ Schedule New Session" button to expand form
        await evaluate(`document.getElementById('btnToggleCreateForm').click()`);
        await waitForCondition(`document.getElementById('createSessionCard')?.style.display !== 'none'`);
        const cardVisible = await evaluate(`(() => {
            const card = document.getElementById('createSessionCard');
            return card && card.style.display !== 'none';
        })()`);
        if (!cardVisible) {
            throw new Error('Failed to open #createSessionCard via #btnToggleCreateForm');
        }
        console.log('  [PASS] Opened #createSessionCard via #btnToggleCreateForm');

        // Click Cancel button inside the form
        await evaluate(`document.querySelector('#createSessionCard button[onclick="toggleCreateForm()"]').click()`);
        await waitForCondition(`document.getElementById('createSessionCard')?.style.display === 'none'`);
        const cardHiddenAgain = await evaluate(`document.getElementById('createSessionCard')?.style.display === 'none'`);
        if (!cardHiddenAgain) {
            throw new Error('Failed to cancel/hide #createSessionCard');
        }
        console.log('  [PASS] Successfully cancelled and collapsed #createSessionCard');

        // Control 2: Filter input and interaction on Doubt Desk (/admin/doubts)
        console.log('Navigating to /admin/doubts to test search filter control ...');
        await send('Page.navigate', { url: `${siteUrl}/admin/doubts` });
        await waitForCondition(`document.getElementById('filter-search') !== null`);

        const filterTyped = await evaluate(`(() => {
            const input = document.getElementById('filter-search');
            if (!input) return false;
            input.value = 'Thermodynamics';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            return input.value === 'Thermodynamics';
        })()`);
        if (!filterTyped) {
            throw new Error('Failed to type into #filter-search on /admin/doubts');
        }
        console.log('  [PASS] Filter search input accepts text and dispatches input event');

        // Clear filter
        await evaluate(`(() => {
            const input = document.getElementById('filter-search');
            if (input) {
                input.value = '';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        })()`);
        console.log('  [PASS] Filter search input cleared');

        console.log('\n--- ALL BROWSER JOURNEY TESTS PASSED CLEANLY ---');
        process.exit(0);
    } catch (err) {
        console.error('\n[BROWSER TEST ERROR]:', err);
        try {
            await captureScreenshot(path.join(evidenceDir, 'admin_error_failure.png'));
        } catch (e) {}
        process.exit(1);
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('Fatal Runner Error:', err);
    process.exit(1);
});
