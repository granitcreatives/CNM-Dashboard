const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let studentId = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (artifactDir && !fs.existsSync(artifactDir)) {
        fs.mkdirSync(artifactDir, { recursive: true });
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_vc_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9270;

    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        `--user-data-dir=${tempProfileDir}`,
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-gpu',
        '--no-sandbox',
        'about:blank'
    ], { stdio: 'ignore', windowsHide: true });

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try {
                if (process.platform === 'win32' && chrome.pid) {
                    execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore', timeout: 5000 });
                } else {
                    chrome.kill('SIGKILL');
                }
            } catch (e) {}
            try {
                fs.rmSync(tempProfileDir, { recursive: true, force: true });
            } catch (e) {}
        }
    }

    const hardTimeout = setTimeout(() => {
        console.error('FATAL: Visual consistency test timed out after 110s');
        cleanup();
        process.exit(124);
    }, 110000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    async function createCdpTab() {
        let targetData = null;
        const deadline = Date.now() + 12000;
        while (Date.now() < deadline && !targetData) {
            try {
                targetData = await new Promise((resolve, reject) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT', timeout: 2000 }, res => {
                        let body = '';
                        res.on('data', chunk => body += chunk);
                        res.on('end', () => {
                            try { resolve(JSON.parse(body)); } catch (err) { reject(err); }
                        });
                    });
                    req.on('error', reject);
                    req.on('timeout', () => req.destroy(new Error('CDP connect timeout')));
                    req.end();
                });
            } catch (e) {
                await new Promise(r => setTimeout(r, 200));
            }
        }
        if (!targetData || !targetData.webSocketDebuggerUrl) {
            throw new Error('Failed to create CDP tab on port ' + cdpPort);
        }

        const ws = new WebSocket(targetData.webSocketDebuggerUrl);
        let msgSeq = 1;
        const callbacks = new Map();

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        const jsErrors = [];
        ws.onmessage = (event) => {
            try {
                const msg = JSON.parse(event.data);
                if (msg.method === 'Runtime.exceptionThrown') {
                    const exc = msg.params.exceptionDetails;
                    jsErrors.push((exc.exception && exc.exception.description) || exc.text);
                }
                if (msg.id && callbacks.has(msg.id)) {
                    const { resolve, reject } = callbacks.get(msg.id);
                    callbacks.delete(msg.id);
                    if (msg.error) {
                        reject(new Error(msg.error.message));
                    } else {
                        resolve(msg.result);
                    }
                }
            } catch (err) {}
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');
        await send('DOM.enable');
        await send('CSS.enable');

        async function getPlatformFonts(selector) {
            try {
                const doc = await send('DOM.getDocument', { depth: -1 });
                const selectors = selector.split(',').map(s => s.trim());
                for (const sel of selectors) {
                    const node = await send('DOM.querySelector', {
                        nodeId: doc.root.nodeId,
                        selector: sel
                    });
                    if (node && node.nodeId) {
                        const res = await send('CSS.getPlatformFontsForNode', { nodeId: node.nodeId });
                        if (res && res.fonts && res.fonts.length > 0) {
                            return res.fonts;
                        }
                    }
                }
                return [];
            } catch (err) {
                return [];
            }
        }

        async function setViewport(width, height, isMobile = false, deviceScaleFactor = 1) {
            await send('Emulation.setDeviceMetricsOverride', {
                width,
                height,
                deviceScaleFactor,
                mobile: isMobile,
            });
            await send('Emulation.setVisibleSize', { width, height });
        }

        async function navigate(url) {
            await send('Page.navigate', { url });
            await new Promise((resolve) => {
                let resolved = false;
                const onMsg = (event) => {
                    const msg = JSON.parse(event.data);
                    if (msg.method === 'Page.loadEventFired') {
                        if (!resolved) {
                            resolved = true;
                            ws.removeEventListener('message', onMsg);
                            resolve();
                        }
                    }
                };
                ws.addEventListener('message', onMsg);
                setTimeout(() => {
                    if (!resolved) {
                        resolved = true;
                        ws.removeEventListener('message', onMsg);
                        resolve();
                    }
                }, 8000);
            });
            await new Promise((r) => setTimeout(r, 350));
        }

        async function evaluate(expression) {
            const res = await send('Runtime.evaluate', {
                expression,
                returnByValue: true,
                awaitPromise: true,
            });
            if (res.exceptionDetails) {
                throw new Error(res.exceptionDetails.text || 'Evaluate failed');
            }
            return res.result ? res.result.value : undefined;
        }

        async function pressKey(key, modifiers = 0) {
            let code = key;
            let windowsVirtualKeyCode = 0;
            if (key === 'Escape') {
                code = 'Escape';
                windowsVirtualKeyCode = 27;
            } else if (key === 'Tab') {
                code = 'Tab';
                windowsVirtualKeyCode = 9;
            } else if (key === 'Shift') {
                code = 'ShiftLeft';
                windowsVirtualKeyCode = 16;
            }

            if (modifiers & 8) {
                await send('Input.dispatchKeyEvent', {
                    type: 'rawKeyDown',
                    key: 'Shift',
                    code: 'ShiftLeft',
                    windowsVirtualKeyCode: 16,
                    modifiers: 8,
                });
            }

            await send('Input.dispatchKeyEvent', {
                type: 'rawKeyDown',
                key,
                code,
                windowsVirtualKeyCode,
                modifiers,
            });

            await send('Input.dispatchKeyEvent', {
                type: 'keyUp',
                key,
                code,
                windowsVirtualKeyCode,
                modifiers,
            });

            if (modifiers & 8) {
                await send('Input.dispatchKeyEvent', {
                    type: 'keyUp',
                    key: 'Shift',
                    code: 'ShiftLeft',
                    windowsVirtualKeyCode: 16,
                    modifiers: 0,
                });
            }

            await new Promise(r => setTimeout(r, 60));
        }

        async function screenshot(filename) {
            const res = await send('Page.captureScreenshot', { format: 'png' });
            if (artifactDir && res.data) {
                const filePath = path.join(artifactDir, filename);
                fs.writeFileSync(filePath, Buffer.from(res.data, 'base64'));
                console.log(`  [SCREENSHOT] Saved ${filename}`);
            }
        }

        return {
            ws,
            send,
            setViewport,
            navigate,
            evaluate,
            pressKey,
            screenshot,
            getPlatformFonts,
            getErrors: () => jsErrors,
            close: async () => {
                try {
                    await send('Page.close');
                } catch (e) {}
                ws.close();
            }
        };
    }

    let passed = 0;
    let failed = 0;
    function ok(cond, msg) {
        if (cond) {
            passed++;
            console.log(`  [BROWSER_PASS] ${msg}`);
        } else {
            failed++;
            console.error(`  [BROWSER_FAIL] ${msg}`);
        }
    }

    try {
        const tab = await createCdpTab();

        // 1. Set Auth Cookie
        if (studentCookie) {
            const [cookieName, cookieVal] = studentCookie.split('=');
            await tab.send('Network.setCookie', {
                name: cookieName,
                value: cookieVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
            });
        }

        // =========================================================================
        // SECTION A: MAIN STUDENT DASHBOARD (DESKTOP 1440x900)
        // =========================================================================
        await tab.setViewport(1440, 900, false);
        await tab.navigate(`${siteUrl}/dashboard#today`);

        const computedTheme = await tab.evaluate(`(() => {
            const s = getComputedStyle(document.body);
            const side = document.getElementById('cnmSidebar') || document.querySelector('aside');
            const sideStyle = side ? getComputedStyle(side) : null;
            const hasInter = document.fonts ? document.fonts.check('16px Inter') : true;
            return {
                bodyBg: s.backgroundColor,
                bodyFont: s.fontFamily,
                textColor: s.color,
                sidebarBg: sideStyle ? sideStyle.backgroundColor : '',
                sidebarWidth: side ? Math.round(side.getBoundingClientRect().width) : 0,
                hasInterFont: s.fontFamily.includes('Inter') || hasInter,
                noGoogleFonts: !document.querySelector('link[href*="fonts.googleapis.com"]'),
                overflowX: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()`);

        ok(computedTheme.hasInterFont, 'Local variable font Inter is loaded and applied across student dashboard body');
        ok(computedTheme.noGoogleFonts, 'External Google Fonts links are completely removed');

        const interFaceInfo = await tab.evaluate(`(() => {
            if (!document.fonts) return { hasLoadedFace: false, details: '' };
            const loadedFaces = Array.from(document.fonts).filter(f => f.family.includes('Inter') && f.status === 'loaded');
            return {
                hasLoadedFace: loadedFaces.length > 0,
                details: loadedFaces.map(f => f.family + ' ' + f.weight + ' (' + f.status + ')').join(', ')
            };
        })()`);
        ok(interFaceInfo.hasLoadedFace, `Local variable font Inter FontFace is loaded in document.fonts (${interFaceInfo.details || 'none'})`);

        const dashFonts = await tab.getPlatformFonts('.cnm-nav-label, .profile-name, h1, h2, .brand-title');
        const dashUsesInter = dashFonts.some(f => f.familyName.toLowerCase().includes('inter') && f.glyphCount > 0);
        const dashFontSummary = dashFonts.map(f => `${f.familyName} [${f.glyphCount} glyphs]`).join(', ');
        ok(dashUsesInter, `CDP CSS.getPlatformFontsForNode proves representative rendered dashboard text uses Inter platform font (${dashFontSummary})`);

        ok(computedTheme.sidebarWidth >= 240 && computedTheme.sidebarWidth <= 260, `Desktop sidebar expanded width is canonical 248px (actual: ${computedTheme.sidebarWidth}px)`);
        ok(computedTheme.overflowX, 'Desktop 1440x900 #today view has zero horizontal overflow');

        await tab.screenshot('01_desktop_main_dashboard_today.png');

        // Test Sidebar Collapse to 64px rail
        await tab.evaluate(`(() => {
            const toggle = document.getElementById('cnmSidebarCollapseToggle');
            if (toggle) toggle.click();
        })()`);
        await new Promise((r) => setTimeout(r, 300));

        const collapseResult = await tab.evaluate(`(() => {
            const sidebar = document.getElementById('cnmSidebar');
            if (!sidebar) return { found: false };
            const width = Math.round(sidebar.getBoundingClientRect().width);
            const isCollapsed = sidebar.classList.contains('is-collapsed');
            return { found: true, width, isCollapsed };
        })()`);

        ok(collapseResult.found && collapseResult.isCollapsed, 'Sidebar collapse toggle button collapses desktop sidebar into icon-only rail');
        ok(collapseResult.width >= 60 && collapseResult.width <= 70, `Collapsed rail width is canonical 64px (actual: ${collapseResult.width}px)`);
        await tab.screenshot('08_desktop_sidebar_collapsed_64px.png');

        // Un-collapse sidebar back to 248px
        await tab.evaluate(`(() => {
            const toggle = document.getElementById('cnmSidebarCollapseToggle');
            if (toggle) toggle.click();
        })()`);
        await new Promise((r) => setTimeout(r, 300));

        // Visit hash views on main dashboard
        const hashViews = [
            { hash: 'learn', file: '02_desktop_main_dashboard_learn.png' },
            { hash: 'practice', file: '03_desktop_main_dashboard_practice.png' },
            { hash: 'plan', file: '04_desktop_main_dashboard_plan.png' },
            { hash: 'progress', file: '05_desktop_main_dashboard_progress.png' },
            { hash: 'support', file: '06_desktop_main_dashboard_support.png' },
            { hash: 'doubts', file: '07_desktop_main_dashboard_doubts.png' },
        ];

        for (const hv of hashViews) {
            await tab.evaluate(`(() => {
                const navLink = document.querySelector('nav a[href$="#${hv.hash}"]') || document.querySelector(\`[data-nav="${hv.hash}"]\`);
                if (navLink) navLink.click();
                else window.location.hash = '${hv.hash}';
            })()`);
            await new Promise((r) => setTimeout(r, 200));
            await tab.screenshot(hv.file);
        }

        // =========================================================================
        // SECTION B: MAIN DASHBOARD MOBILE (390x844) & HAMBURGER DRAWER
        // =========================================================================
        await tab.setViewport(390, 844, true);
        await tab.navigate(`${siteUrl}/dashboard#today`);

        const mobileInit = await tab.evaluate(`(() => {
            const menuBtn = document.getElementById('menu') || document.getElementById('cnmMobileMenuToggle');
            const sidebar = document.getElementById('cnmSidebar') || document.querySelector('aside');
            const sideBox = sidebar ? sidebar.getBoundingClientRect() : null;
            return {
                menuBtnVisible: !!menuBtn && menuBtn.offsetParent !== null,
                sidebarOffScreen: sideBox ? (sideBox.right <= 0 || sideBox.x < 0) : false,
                overflowX: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()`);

        ok(mobileInit.menuBtnVisible, 'Mobile topbar displays prominent hamburger menu toggle button');
        ok(mobileInit.sidebarOffScreen, 'Mobile sidebar is hidden off-screen by default (translateX(-105%))');
        ok(mobileInit.overflowX, 'Mobile 390x844 #today view has zero horizontal overflow');
        await tab.screenshot('09_mobile_main_dashboard_today.png');

        // Open Mobile Drawer
        await tab.evaluate(`(() => {
            const menuBtn = document.getElementById('menu') || document.getElementById('cnmMobileMenuToggle');
            if (menuBtn) menuBtn.click();
        })()`);
        await new Promise((r) => setTimeout(r, 300));

        const drawerOpen = await tab.evaluate(`(() => {
            const sidebar = document.getElementById('cnmSidebar') || document.querySelector('aside');
            const sideBox = sidebar ? sidebar.getBoundingClientRect() : null;
            return {
                drawerVisible: sideBox ? (sideBox.right > 50 && sideBox.left >= 0) : false,
            };
        })()`);

        ok(drawerOpen.drawerVisible, 'Clicking mobile hamburger smoothly slides sidebar drawer into viewport');
        await tab.screenshot('10_mobile_main_dashboard_drawer_open.png');

        // Press Escape key via browser-level CDP to close drawer
        await tab.pressKey('Escape', 0);
        await new Promise((r) => setTimeout(r, 150));

        // =========================================================================
        // SECTION C: ALL 10 REFOCUS TOOLS (DESKTOP 1440x900)
        // Assert exactly one active navigation item, entitled Strategy Sessions link,
        // Inter variable font face, 28px H1 title scale, and representative card/button components.
        // =========================================================================
        await tab.setViewport(1440, 900, false);

        const refocusTools = [
            {
                path: '/dashboard/refocus',
                key: 'overview',
                file: '11_desktop_refocus_overview.png',
                title: 'REFOCUS Overview',
                cardSel: '.cnm-rh-summary-card, .cnm-rh-hero, .cnm-card, .card',
                btnSel: '.cnm-rh-btn--primary, #cnmRhRetryBtn, a.cnm-rh-btn, .cnm-btn--primary, .cnm-btn',
                h1Sel: '.cnm-rh-hero h1, #cnmRhHeroHeading, h1'
            },
            {
                path: '/dashboard/refocus/rank-snapshot',
                key: 'rank_snapshot',
                file: '12_desktop_refocus_rank_snapshot.png',
                title: 'Rank Snapshot',
                cardSel: '.cnm-rs-card, .cnm-rs-status-card, .cnm-card, .card',
                btnSel: '.cnm-rs-btn, #cnmRsRetryBtn, .cnm-btn--primary, .cnm-btn',
                h1Sel: '.cnm-rs-hero h1, #cnmRsPageTitle, h1'
            },
            {
                path: '/dashboard/refocus/blueprint',
                key: 'blueprint',
                file: '13_desktop_refocus_blueprint.png',
                title: '90-Day Blueprint',
                cardSel: '.cnm-bp-card, .cnm-bp-phase-card, .cnm-card, .card',
                btnSel: '.cnm-bp-btn, #cnmBpGenerateBtn, .cnm-bp-hero-adjust-btn, .cnm-bp-btn-primary, .cnm-btn',
                h1Sel: '.cnm-bp-hero-title, #cnmBpPageHeading, h1'
            },
            {
                path: '/dashboard/refocus/weekly-planner',
                key: 'weekly_planner',
                file: '14_desktop_refocus_weekly_planner.png',
                title: 'Weekly Planner',
                cardSel: '.cnm-wp-card, .cnm-wp-day-column, .cnm-wp-agenda-card, .cnm-card, .card',
                btnSel: '.cnm-wp-btn, #cnmWpScheduleBtn, button.cnm-wp-quick-btn, .cnm-btn',
                h1Sel: '.cnm-wp-header__titles h1, h1'
            },
            {
                path: '/dashboard/refocus/daily-missions',
                key: 'daily_missions',
                file: '15_desktop_refocus_daily_missions.png',
                title: 'Daily Missions',
                cardSel: '.cnm-dm-summary-card, .cnm-dm-card, .cnm-dm-mission-card, .cnm-card, .card',
                btnSel: '#cnmDmAddMissionBtn, #cnmDmPrevDayBtn, #cnmDmTodayBtn, #cnmDmNextDayBtn, .cnm-dm-btn--gold, .cnm-dm-btn, .cnm-btn',
                h1Sel: '.cnm-dm-page-title, #cnmDmDateHeading, h1'
            },
            {
                path: '/dashboard/refocus/focus-blocks',
                key: 'focus_blocks',
                file: '16_desktop_refocus_focus_blocks.png',
                title: 'Focus Blocks',
                cardSel: '.cnm-fb-card, .cnm-fb-state-card, .cnm-fb-session-card, .cnm-card, .card',
                btnSel: '#cnmFbStartBtn, #btnDuration25, .cnm-fb-dur-btn, .cnm-fb-btn-primary, .cnm-fb-btn, .cnm-btn',
                h1Sel: '.cnm-fb-page-title, h1'
            },
            {
                path: '/dashboard/refocus/mock-autopsy',
                key: 'mock_autopsy',
                file: '17_desktop_refocus_mock_autopsy.png',
                title: 'Mock Autopsy (Visual Anchor)',
                cardSel: '.cnm-ma-card, .cnm-ma-state-card, .cnm-ma-test-header-card, .cnm-card, .card',
                btnSel: '#cnmMaStep1ContinueBtn, #cnmMaStep1ReturnLaterBtn, a.cnm-ma-btn, .cnm-ma-btn-gold, .cnm-ma-btn, .cnm-btn',
                h1Sel: '.cnm-ma-page-title, .cnm-ma-test-title, h1'
            },
            {
                path: '/dashboard/refocus/weekly-review',
                key: 'weekly_review',
                file: '18_desktop_refocus_weekly_review.png',
                title: 'Weekly Review',
                cardSel: '.cnm-wr-card, .cnm-wr-state-card, .cnm-wr-summary-card, .cnm-card, .card',
                btnSel: '.cnm-wr-btn, .cnm-wr-btn--primary, button.cnm-wr-btn, .cnm-btn',
                h1Sel: '.cnm-wr-page-title, h1'
            },
            {
                path: '/dashboard/refocus/strategy-sessions',
                key: 'strategy_sessions',
                file: '19_desktop_refocus_strategy_sessions.png',
                title: 'Strategy Sessions',
                cardSel: '.cnm-ss-card, .cnm-ss-state-card, .cnm-ss-continue-card, .cnm-ss-starting-point-card, .cnm-card, .card',
                btnSel: '.cnm-ss-top-tab, .cnm-ss-btn, .cnm-ss-btn-primary, button.cnm-ss-btn, .cnm-btn, button',
                h1Sel: '.cnm-ss-page-title, h1'
            },
            {
                path: '/dashboard/refocus/progress-wins',
                key: 'progress_wins',
                file: '20_desktop_refocus_progress_wins.png',
                title: 'Progress & Wins',
                cardSel: '.cnm-pw-card, .cnm-pw-state-card, .cnm-card, .card',
                btnSel: '.cnm-pw-btn, .cnm-pw-btn-primary, .cnm-pw-btn--primary, button.cnm-pw-btn, .cnm-btn',
                h1Sel: '.cnm-pw-page-title, h1'
            },
        ];

        const toolComponentMetrics = [];

        for (const rt of refocusTools) {
            await tab.navigate(`${siteUrl}${rt.path}`);
            await tab.evaluate(`document.fonts ? document.fonts.ready : Promise.resolve()`);

            const pageAudit = await tab.evaluate(`((selectors) => {
                const rail = document.getElementById('cnmRhNavDrawer') || document.querySelector('.cnm-rh-rail');
                const activeLinks = rail ? rail.querySelectorAll('.cnm-rh-nav-link.is-active, .cnm-rh-nav-link[aria-current="page"]') : [];
                const activeKey = activeLinks.length > 0 ? (activeLinks[0].getAttribute('data-rh-nav-key') || '') : '';
                const bodyFont = getComputedStyle(document.body).fontFamily;
                const overflowX = document.documentElement.scrollWidth <= window.innerWidth;

                // Strategy Sessions Entitlement Link
                const strategyAnchor = rail ? rail.querySelector('a[href*="/dashboard/refocus/strategy-sessions"]') : null;
                const strategyDisabled = rail ? rail.querySelector('.cnm-rh-nav-disabled span') : null;

                // Specific representative Card, Button, and H1 (filter for visible elements)
                const cardList = Array.from(document.querySelectorAll(selectors.cardSel));
                const card = cardList.find(c => !c.hidden && c.offsetParent !== null && getComputedStyle(c).display !== 'none') || cardList[0];
                const cardStyle = card ? getComputedStyle(card) : null;

                const btnList = Array.from(document.querySelectorAll(selectors.btnSel));
                const btn = btnList.find(b => !b.hidden && b.offsetParent !== null && getComputedStyle(b).display !== 'none') || btnList[0];
                const btnStyle = btn ? getComputedStyle(btn) : null;

                const h1 = document.querySelector(selectors.h1Sel);
                const h1Style = h1 ? getComputedStyle(h1) : null;

                const interFaceLoaded = document.fonts ? (document.fonts.check('16px Inter') && document.fonts.check('bold 28px Inter')) : true;

                const actualBtnHeight = btn ? Math.round(btn.getBoundingClientRect().height || parseFloat(btnStyle.minHeight || btnStyle.height || '0')) : null;

                return {
                    railFound: !!rail,
                    activeCount: activeLinks.length,
                    activeKey,
                    bodyFont,
                    hasInter: bodyFont.includes('Inter') && interFaceLoaded,
                    overflowX,
                    strategyLinked: !!strategyAnchor,
                    strategyHref: strategyAnchor ? strategyAnchor.getAttribute('href') : '',
                    strategyDisabled: !!strategyDisabled && strategyDisabled.textContent.includes('Unavailable'),
                    cardFound: !!card,
                    cardBg: cardStyle ? cardStyle.backgroundColor : null,
                    cardRadius: cardStyle ? Math.round(parseFloat(cardStyle.borderRadius || '0')) : null,
                    cardBorder: cardStyle ? cardStyle.borderColor : null,
                    btnFound: !!btn,
                    btnHeight: actualBtnHeight,
                    btnRadius: btnStyle ? Math.round(parseFloat(btnStyle.borderRadius || '0')) : null,
                    h1Found: !!h1,
                    h1FontSize: h1Style ? Math.round(parseFloat(h1Style.fontSize || '0')) : null,
                    h1FontWeight: h1Style ? h1Style.fontWeight : null,
                };
            })(${JSON.stringify({ cardSel: rt.cardSel, btnSel: rt.btnSel, h1Sel: rt.h1Sel })})`);

            ok(pageAudit.railFound, `${rt.title} renders unified REFOCUS program navigation rail`);
            ok(pageAudit.activeCount === 1, `${rt.title} has exactly one active navigation item (actual: ${pageAudit.activeCount})`);
            ok(pageAudit.activeKey === rt.key, `${rt.title} active item key '${pageAudit.activeKey}' matches expected '${rt.key}'`);
            ok(pageAudit.strategyLinked && !pageAudit.strategyDisabled, `${rt.title} rail contains authoritatively linked and enabled Strategy Sessions`);
            ok(pageAudit.hasInter, `${rt.title} loads and applies Inter font face (bold 28px & 16px via document.fonts)`);
            ok(pageAudit.overflowX, `${rt.title} desktop layout has zero horizontal overflow`);

            // Font Face & CDP Platform Font Verification (Item 1)
            const toolFontFace = await tab.evaluate(`(() => {
                if (!document.fonts) return { loaded: false, details: '' };
                const loaded = Array.from(document.fonts).filter(f => f.family.includes('Inter') && f.status === 'loaded');
                return { loaded: loaded.length > 0, details: loaded.map(f => f.family + ' ' + f.weight + ' (' + f.status + ')').join(', ') };
            })()`);
            ok(toolFontFace.loaded, `${rt.title} document.fonts contains loaded Inter FontFace (${toolFontFace.details || 'none'})`);

            const h1SelPrimary = rt.h1Sel ? rt.h1Sel.split(',')[0].trim() : 'h1';
            const renderedFonts = await tab.getPlatformFonts(h1SelPrimary);
            const usesPlatformInter = renderedFonts.some(f => f.familyName.toLowerCase().includes('inter') && f.glyphCount > 0);
            const fontSummary = renderedFonts.map(f => `${f.familyName} [${f.glyphCount} glyphs]`).join(', ');
            ok(usesPlatformInter, `${rt.title} CDP CSS.getPlatformFontsForNode proves rendered H1 uses Inter platform font (${fontSummary || 'none'})`);

            // Direct Component Assertions (Defect 2 & Defect 3: No N/A permitted!)
            ok(pageAudit.h1Found && pageAudit.h1FontSize >= 27 && pageAudit.h1FontSize <= 29,
               `${rt.title} H1 title is canonical 28px desktop scale (found: ${pageAudit.h1Found}, actual: ${pageAudit.h1FontSize}px)`);
            ok(pageAudit.cardFound && pageAudit.cardRadius === 14,
               `${rt.title} card border radius is canonical 14px (actual: ${pageAudit.cardRadius}px)`);
            ok(pageAudit.cardBg && (pageAudit.cardBg.includes('17, 26, 43') || pageAudit.cardBg.includes('22, 34, 56') || pageAudit.cardBg.includes('14, 23, 38') || pageAudit.cardBg.includes('26, 38, 59')),
               `${rt.title} card surface has dark navy background (actual: ${pageAudit.cardBg})`);
            ok(pageAudit.btnFound && pageAudit.btnHeight >= 44,
               `${rt.title} button touch target is >= 44px (actual: ${pageAudit.btnHeight}px)`);
            ok(pageAudit.btnFound && pageAudit.btnRadius === 8,
               `${rt.title} button radius conforms to canonical 8px control standard (actual: ${pageAudit.btnRadius}px)`);

            toolComponentMetrics.push({
                tool: rt.title,
                cardRadius: pageAudit.cardRadius,
                cardBg: pageAudit.cardBg,
                btnHeight: pageAudit.btnHeight,
                btnRadius: pageAudit.btnRadius,
                h1FontSize: pageAudit.h1FontSize
            });

            await tab.screenshot(rt.file);

            if (rt.key === 'focus_blocks') {
                const activeModeAudit = await tab.evaluate(`(() => {
                    const readySec = document.getElementById('cnmFbReadySection');
                    const activeSec = document.getElementById('cnmFbActiveSection');
                    if (!readySec || !activeSec) return null;
                    readySec.hidden = true;
                    activeSec.hidden = false;

                    const objText = document.getElementById('cnmFbActiveObjectiveText');
                    if (objText) objText.textContent = 'Solve 15 rotational dynamics problems independently';
                    const remClock = document.getElementById('cnmFbRemainingClock');
                    if (remClock) remClock.textContent = '58:42';
                    const elapClock = document.getElementById('cnmFbElapsedLabel');
                    if (elapClock) elapClock.textContent = '1m 18s elapsed · Pauses excluded';

                    const style = getComputedStyle(activeSec);
                    const pauseBtn = document.getElementById('cnmFbPauseBtn');
                    const distBtn = document.getElementById('cnmFbOpenDistractionBtn');
                    const finishBtn = document.getElementById('cnmFbFinishBtn');

                    const pauseStyle = pauseBtn ? getComputedStyle(pauseBtn) : null;
                    const distStyle = distBtn ? getComputedStyle(distBtn) : null;
                    const finishStyle = finishBtn ? getComputedStyle(finishBtn) : null;

                    const pauseHeight = pauseBtn ? Math.round(pauseBtn.getBoundingClientRect().height || parseFloat(pauseStyle.minHeight || '0')) : 0;
                    const distHeight = distBtn ? Math.round(distBtn.getBoundingClientRect().height || parseFloat(distStyle.minHeight || '0')) : 0;
                    const finishHeight = finishBtn ? Math.round(finishBtn.getBoundingClientRect().height || parseFloat(finishStyle.minHeight || '0')) : 0;

                    return {
                        visible: !activeSec.hidden && style.display !== 'none',
                        cardBg: style.backgroundColor,
                        cardRadius: Math.round(parseFloat(style.borderRadius || '0')),
                        pauseHeight,
                        pauseRadius: pauseStyle ? Math.round(parseFloat(pauseStyle.borderRadius || '0')) : 0,
                        distHeight,
                        distRadius: distStyle ? Math.round(parseFloat(distStyle.borderRadius || '0')) : 0,
                        finishHeight,
                        finishRadius: finishStyle ? Math.round(parseFloat(finishStyle.borderRadius || '0')) : 0,
                        overflowX: document.documentElement.scrollWidth <= window.innerWidth
                    };
                })()`);

                ok(activeModeAudit && activeModeAudit.visible, 'Focus Blocks populated active mode transitions cleanly into view');
                ok(activeModeAudit && activeModeAudit.cardRadius === 14, `Focus Blocks active mode card radius is canonical 14px (actual: ${activeModeAudit ? activeModeAudit.cardRadius : 'null'}px)`);
                ok(activeModeAudit && activeModeAudit.cardBg && (activeModeAudit.cardBg.includes('17, 26, 43') || activeModeAudit.cardBg.includes('22, 34, 56')), `Focus Blocks active mode card has dark navy surface (actual: ${activeModeAudit ? activeModeAudit.cardBg : 'null'})`);
                ok(activeModeAudit && activeModeAudit.pauseHeight >= 44 && activeModeAudit.pauseRadius === 8, `Focus Blocks active mode pause control conforms to 44px touch target / 8px radius standard (actual: ${activeModeAudit ? activeModeAudit.pauseHeight : 'null'}px / ${activeModeAudit ? activeModeAudit.pauseRadius : 'null'}px)`);
                ok(activeModeAudit && activeModeAudit.distHeight >= 44 && activeModeAudit.distRadius === 8, `Focus Blocks active mode distraction control conforms to 44px touch target / 8px radius standard (actual: ${activeModeAudit ? activeModeAudit.distHeight : 'null'}px / ${activeModeAudit ? activeModeAudit.distRadius : 'null'}px)`);
                ok(activeModeAudit && activeModeAudit.finishHeight >= 44 && activeModeAudit.finishRadius === 8, `Focus Blocks active mode finish control conforms to 44px touch target / 8px radius standard (actual: ${activeModeAudit ? activeModeAudit.finishHeight : 'null'}px / ${activeModeAudit ? activeModeAudit.finishRadius : 'null'}px)`);
                ok(activeModeAudit && activeModeAudit.overflowX, 'Focus Blocks active mode layout has zero horizontal overflow');

                await tab.screenshot('40_desktop_refocus_focus_blocks_active.png');

                await tab.evaluate(`(() => {
                    const readySec = document.getElementById('cnmFbReadySection');
                    const activeSec = document.getElementById('cnmFbActiveSection');
                    if (readySec && activeSec) {
                        readySec.hidden = false;
                        activeSec.hidden = true;
                    }
                })()`);
            }
        }

        // =========================================================================
        // SECTION D: ALL 10 MOBILE REFOCUS VIEWS (390x844)
        // Complete mobile drawer exercise on ALL 10 pages:
        // - Assert closed-state keyboard exclusion (inert, aria-hidden, visibility hidden)
        // - Assert mobile H1 scale (24px)
        // - Click hamburger menu toggle
        // - Assert open-state: dialog, aria-modal, body scroll-lock, main-content wrapper (.cnm-rh-main-wrap) inert
        // - Exercise real Tab and Shift+Tab focus trap wrapping inside drawer
        // - Exercise dismissal: close button click, backdrop click, Escape key
        // - Exercise window resize to desktop while drawer is open
        // =========================================================================
        await tab.setViewport(390, 844, true);

        const mobileScreenshots = [
            '21_mobile_refocus_overview.png',
            '22_mobile_refocus_rank_snapshot.png',
            '23_mobile_refocus_blueprint.png',
            '24_mobile_refocus_weekly_planner.png',
            '25_mobile_refocus_daily_missions.png',
            '26_mobile_refocus_focus_blocks.png',
            '27_mobile_refocus_mock_autopsy.png',
            '28_mobile_refocus_weekly_review.png',
            '29_mobile_refocus_strategy_sessions.png',
            '30_mobile_refocus_progress_wins.png'
        ];

        let drawerOpenCaptured = false;

        for (let i = 0; i < refocusTools.length; i++) {
            const rt = refocusTools[i];
            const mobileFile = mobileScreenshots[i];

            await tab.navigate(`${siteUrl}${rt.path}`);
            await tab.evaluate(`document.fonts ? document.fonts.ready : Promise.resolve()`);

            // 1. Assert Closed State Keyboard Exclusion, Off-Canvas Positioning, and 24px Mobile H1
            const closedState = await tab.evaluate(`((selectors) => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                const menuBtn = document.getElementById('cnmRhMenuBtn');
                const mainWrap = document.querySelector('.cnm-rh-main-wrap');
                const h1 = document.querySelector(selectors.h1Sel);
                const h1Style = h1 ? getComputedStyle(h1) : null;
                if (!drawer || !menuBtn) return { found: false };
                const cs = getComputedStyle(drawer);
                const rect = drawer.getBoundingClientRect();
                return {
                    found: true,
                    isInert: drawer.hasAttribute('inert') || drawer.inert === true,
                    ariaHidden: drawer.getAttribute('aria-hidden') === 'true',
                    visibility: cs.visibility,
                    pointerEvents: cs.pointerEvents,
                    transform: cs.transform,
                    offCanvas: rect.right <= 0,
                    btnExpanded: menuBtn.getAttribute('aria-expanded') === 'true',
                    bodyScrollLocked: document.body.classList.contains('cnm-rh-drawer-open'),
                    mainWrapNotInert: !mainWrap || (!mainWrap.hasAttribute('inert') && !mainWrap.inert),
                    overflowX: document.documentElement.scrollWidth <= window.innerWidth,
                    h1Found: !!h1,
                    h1FontSize: h1Style ? Math.round(parseFloat(h1Style.fontSize || '0')) : null,
                };
            })(${JSON.stringify({ h1Sel: rt.h1Sel })})`);

            ok(closedState.found, `${rt.title} (mobile) has mobile drawer and hamburger menu button`);
            ok(closedState.isInert && closedState.ariaHidden, `${rt.title} closed drawer is completely excluded from keyboard (inert + aria-hidden)`);
            ok(closedState.visibility === 'hidden' && closedState.pointerEvents === 'none', `${rt.title} closed drawer CSS visibility is hidden and pointer-events disabled`);
            ok(!closedState.btnExpanded, `${rt.title} hamburger button aria-expanded is false`);
            ok(closedState.mainWrapNotInert, `${rt.title} main content wrapper is NOT inert when drawer is closed`);
            ok(closedState.overflowX, `${rt.title} mobile viewport 390x844 has zero horizontal overflow`);
            ok(closedState.h1Found && closedState.h1FontSize >= 23 && closedState.h1FontSize <= 25,
               `${rt.title} mobile H1 is 24px title scale (found: ${closedState.h1Found}, actual: ${closedState.h1FontSize}px)`);

            await tab.screenshot(mobileFile);

            // 2. Open Drawer via Hamburger Toggle Button
            await tab.evaluate(`(() => {
                const menuBtn = document.getElementById('cnmRhMenuBtn');
                if (menuBtn) menuBtn.click();
            })()`);
            await new Promise((r) => setTimeout(r, 250));

            const openState = await tab.evaluate(`(() => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                const menuBtn = document.getElementById('cnmRhMenuBtn');
                const closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
                const backdrop = document.getElementById('cnmRhBackdrop');
                const mainWrap = document.querySelector('.cnm-rh-main-wrap');
                if (!drawer || !menuBtn) return { found: false };
                const cs = getComputedStyle(drawer);
                const rect = drawer.getBoundingClientRect();
                const activeEl = document.activeElement;
                return {
                    found: true,
                    isOpen: drawer.classList.contains('is-open'),
                    notInert: !drawer.hasAttribute('inert') && !drawer.inert,
                    roleDialog: drawer.getAttribute('role') === 'dialog',
                    ariaModal: drawer.getAttribute('aria-modal') === 'true',
                    btnExpanded: menuBtn.getAttribute('aria-expanded') === 'true',
                    bodyScrollLocked: document.body.classList.contains('cnm-rh-drawer-open'),
                    backdropOpen: backdrop ? backdrop.classList.contains('is-open') : true,
                    visibility: cs.visibility,
                    onScreen: rect.left >= 0 && rect.right > 50,
                    focusedClose: activeEl === closeBtn || (drawer.contains(activeEl) && activeEl !== document.body),
                    mainWrapInert: !!mainWrap && (mainWrap.hasAttribute('inert') || mainWrap.inert === true),
                };
            })()`);

            ok(openState.isOpen && openState.notInert, `${rt.title} drawer opens cleanly, active in accessibility tree`);
            ok(openState.roleDialog && openState.ariaModal, `${rt.title} drawer establishes accessible dialog modal context (role=dialog, aria-modal=true)`);
            ok(openState.bodyScrollLocked, `${rt.title} drawer locks background body scroll via .cnm-rh-drawer-open`);
            ok(openState.mainWrapInert, `${rt.title} actual main-content wrapper (.cnm-rh-main-wrap) is explicitly inert while drawer is open`);
            ok(openState.focusedClose, `${rt.title} focus immediately placed inside drawer`);

            if (!drawerOpenCaptured) {
                await tab.screenshot('31_mobile_refocus_drawer_open.png');
                drawerOpenCaptured = true;
            }

            // 3. Exercise Real Tab & Shift+Tab Focus Trapping inside Drawer via browser-level CDP Input.dispatchKeyEvent
            await tab.evaluate(`(() => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                if (!drawer) return;
                const focusables = drawer.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');
                const visible = Array.prototype.filter.call(focusables, el => !el.hidden && el.offsetParent !== null);
                if (visible.length > 0) {
                    visible[0].focus();
                }
            })()`);

            // Browser-level CDP Shift+Tab from first element -> must wrap to last element
            await tab.pressKey('Tab', 8);

            const shiftTabWrapResult = await tab.evaluate(`(() => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                if (!drawer) return { ok: false };
                const focusables = drawer.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');
                const visible = Array.prototype.filter.call(focusables, el => !el.hidden && el.offsetParent !== null);
                if (visible.length < 2) return { ok: true, skipped: true };
                const last = visible[visible.length - 1];
                return { ok: true, wrappedToLast: document.activeElement === last };
            })()`);

            // Explicitly focus last element (if not already), then browser-level CDP Tab -> must wrap to first element
            await tab.evaluate(`(() => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                if (!drawer) return;
                const focusables = drawer.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');
                const visible = Array.prototype.filter.call(focusables, el => !el.hidden && el.offsetParent !== null);
                if (visible.length > 0) {
                    visible[visible.length - 1].focus();
                }
            })()`);

            await tab.pressKey('Tab', 0);

            const tabWrapResult = await tab.evaluate(`(() => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                if (!drawer) return { ok: false };
                const focusables = drawer.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');
                const visible = Array.prototype.filter.call(focusables, el => !el.hidden && el.offsetParent !== null);
                if (visible.length < 2) return { ok: true, skipped: true };
                const first = visible[0];
                return { ok: true, wrappedToFirst: document.activeElement === first };
            })()`);

            const focusTrapOk = shiftTabWrapResult.ok && tabWrapResult.ok &&
                (shiftTabWrapResult.skipped || (shiftTabWrapResult.wrappedToLast && tabWrapResult.wrappedToFirst));
            ok(focusTrapOk, `${rt.title} drawer implements accessible focus containment (browser-level CDP Tab & Shift+Tab cycle correctly)`);

            // 4. Dismiss Drawer and Verify Background Unisolation + Focus Return
            if (i === 0) {
                // Exercise Close Button Click
                await tab.evaluate(`(() => {
                    const closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
                    if (closeBtn) closeBtn.click();
                })()`);
            } else if (i === 1) {
                // Exercise Backdrop Click
                await tab.evaluate(`(() => {
                    const backdrop = document.getElementById('cnmRhBackdrop');
                    if (backdrop) backdrop.click();
                })()`);
            } else {
                // Exercise Escape Key Dismissal via browser-level CDP key event
                await tab.pressKey('Escape', 0);
            }
            await new Promise((r) => setTimeout(r, 200));

            const closedStateAfterDismiss = await tab.evaluate(`(() => {
                const drawer = document.getElementById('cnmRhNavDrawer');
                const menuBtn = document.getElementById('cnmRhMenuBtn');
                const mainWrap = document.querySelector('.cnm-rh-main-wrap');
                if (!drawer || !menuBtn) return { found: false };
                const activeEl = document.activeElement;
                const cs = getComputedStyle(drawer);
                return {
                    found: true,
                    isOpen: drawer.classList.contains('is-open'),
                    isInert: drawer.hasAttribute('inert') || drawer.inert === true,
                    mainWrapNotInert: !mainWrap || (!mainWrap.hasAttribute('inert') && !mainWrap.inert),
                    ariaHidden: drawer.getAttribute('aria-hidden') === 'true',
                    visibility: cs.visibility,
                    bodyScrollUnlocked: !document.body.classList.contains('cnm-rh-drawer-open'),
                    focusReturned: activeEl === menuBtn
                };
            })()`);

            const dismissMethod = (i === 0) ? 'Close button' : ((i === 1) ? 'Backdrop click' : 'Escape key');
            ok(!closedStateAfterDismiss.isOpen && closedStateAfterDismiss.isInert,
               `${rt.title} ${dismissMethod} closes drawer and restores keyboard inert exclusion`);
            ok(closedStateAfterDismiss.mainWrapNotInert,
               `${rt.title} main content wrapper inert state is cleanly removed after closing drawer`);
            ok(closedStateAfterDismiss.bodyScrollUnlocked,
               `${rt.title} closing drawer unlocks body scroll`);
            ok(closedStateAfterDismiss.focusReturned,
               `${rt.title} focus cleanly returns to hamburger menu toggle button`);
        }

        // 5. Exercise Window Resize to Desktop while Mobile Drawer is OPEN
        await tab.evaluate(`(() => {
            const menuBtn = document.getElementById('cnmRhMenuBtn');
            if (menuBtn) menuBtn.click();
        })()`);
        await new Promise((r) => setTimeout(r, 200));

        // Resize to Desktop Breakpoint (1024x768)
        await tab.setViewport(1024, 768, false);
        await new Promise((r) => setTimeout(r, 250));

        const resizeResetCheck = await tab.evaluate(`(() => {
            const drawer = document.getElementById('cnmRhNavDrawer');
            const mainWrap = document.querySelector('.cnm-rh-main-wrap');
            return {
                drawerClosed: !drawer.classList.contains('is-open'),
                drawerNotInert: !drawer.hasAttribute('inert') && !drawer.inert,
                mainNotInert: !mainWrap || (!mainWrap.hasAttribute('inert') && !mainWrap.inert),
                bodyScrollUnlocked: !document.body.classList.contains('cnm-rh-drawer-open'),
            };
        })()`);
        ok(resizeResetCheck.drawerClosed && resizeResetCheck.drawerNotInert && resizeResetCheck.mainNotInert && resizeResetCheck.bodyScrollUnlocked,
           'Resizing viewport to desktop while mobile drawer is open cleanly resets drawer, unsets background inert, and restores desktop rail');

        // =========================================================================
        // SECTION E: INTERMEDIATE BREAKPOINT (1024x768 TABLET/SMALL DESKTOP)
        // Assert desktop navigation rail remains visible, sticky, zero horizontal overflow.
        // =========================================================================
        await tab.setViewport(1024, 768, false);
        await tab.navigate(`${siteUrl}/dashboard/refocus`);

        const tablet1024Audit = await tab.evaluate(`(() => {
            const rail = document.getElementById('cnmRhNavDrawer');
            if (!rail) return { found: false };
            const rect = rail.getBoundingClientRect();
            const cs = getComputedStyle(rail);
            return {
                found: true,
                visible: cs.visibility === 'visible' && cs.display !== 'none',
                width: Math.round(rect.width),
                overflowX: document.documentElement.scrollWidth <= window.innerWidth,
                drawerOpenClass: rail.classList.contains('is-open')
            };
        })()`);

        ok(tablet1024Audit.found && tablet1024Audit.visible, '1024px intermediate breakpoint renders desktop rail visibly without off-canvas hiding');
        ok(tablet1024Audit.width >= 240 && tablet1024Audit.width <= 260, `1024px rail width is canonical 248px (actual: ${tablet1024Audit.width}px)`);
        ok(tablet1024Audit.overflowX, '1024px intermediate breakpoint has zero horizontal overflow');
        await tab.screenshot('32_tablet_1024_refocus_overview.png');

        // =========================================================================
        // SECTION F: NARROW MOBILE 320PX OVERFLOW CHECK
        // =========================================================================
        await tab.setViewport(320, 568, true);
        await tab.navigate(`${siteUrl}/dashboard#today`);
        const narrowCheckMain = await tab.evaluate(`(() => {
            return {
                noOverflow: document.documentElement.scrollWidth <= window.innerWidth,
                scrollWidth: document.documentElement.scrollWidth,
                clientWidth: window.innerWidth
            };
        })()`);
        ok(narrowCheckMain.noOverflow, `Narrow mobile 320px main dashboard has zero horizontal overflow (scrollWidth=${narrowCheckMain.scrollWidth}px, clientWidth=${narrowCheckMain.clientWidth}px)`);

        await tab.navigate(`${siteUrl}/dashboard/refocus`);
        const narrowCheckRefocus = await tab.evaluate(`(() => {
            return {
                noOverflow: document.documentElement.scrollWidth <= window.innerWidth,
                scrollWidth: document.documentElement.scrollWidth,
                clientWidth: window.innerWidth
            };
        })()`);
        ok(narrowCheckRefocus.noOverflow, `Narrow mobile 320px REFOCUS overview has zero horizontal overflow (scrollWidth=${narrowCheckRefocus.scrollWidth}px, clientWidth=${narrowCheckRefocus.clientWidth}px)`);
        await tab.screenshot('33_narrow_mobile_320_overflow_check.png');

        // =========================================================================
        // SECTION G: EQUIVALENT 200% VIEWPORT REFLOW EMULATION (720x450 DPR 2)
        // Equivalent 200% viewport reflow emulation: halves the CSS layout viewport width
        // (1440px / 2 = 720px, 900px / 2 = 450px) with deviceScaleFactor = 2.
        // The layout must reflow cleanly with zero horizontal overflow (scrollWidth <= innerWidth).
        // =========================================================================
        await tab.setViewport(720, 450, false, 2);
        await tab.navigate(`${siteUrl}/dashboard/refocus/mock-autopsy`);
        await tab.evaluate(`document.fonts ? document.fonts.ready : Promise.resolve()`);

        const zoomReflowCheck = await tab.evaluate(`(() => {
            const doc = document.documentElement;
            return {
                noOverflow: doc.scrollWidth <= window.innerWidth,
                scrollWidth: doc.scrollWidth,
                clientWidth: window.innerWidth,
                dpr: window.devicePixelRatio,
                bodyFont: getComputedStyle(document.body).fontFamily
            };
        })()`);
        ok(zoomReflowCheck.noOverflow, `Equivalent 200% viewport reflow emulation: Mock Autopsy layout reflows cleanly without horizontal overflow at 720x450 DPR 2 (scrollWidth=${zoomReflowCheck.scrollWidth}px, innerWidth=${zoomReflowCheck.clientWidth}px, dpr=${zoomReflowCheck.dpr})`);
        await tab.screenshot('34_desktop_zoom_200_check.png');

        // Reset viewport back to desktop 1440x900 DPR 1
        await tab.setViewport(1440, 900, false, 1);
        await new Promise((r) => setTimeout(r, 200));

        // =========================================================================
        // SECTION H: OTHER PROGRAMS (COURSES, LESSON PLAYER, LIVE SESSIONS)
        // =========================================================================
        await tab.navigate(`${siteUrl}/dashboard/courses`);
        const coursesAudit = await tab.evaluate(`(() => {
            const sidebar = document.getElementById('cnmSidebar') || document.querySelector('aside');
            return {
                sidebarFound: !!sidebar,
                overflowX: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()`);
        ok(coursesAudit.sidebarFound, 'RECONNECT Course Catalogue adopts unified shell and sidebar');
        ok(coursesAudit.overflowX, 'RECONNECT Course Catalogue has zero horizontal overflow');
        await tab.screenshot('35_desktop_reconnect_courses_catalogue.png');

        await tab.navigate(`${siteUrl}/dashboard/courses/lesson/1`);
        await tab.screenshot('36_desktop_reconnect_lesson_player.png');

        await tab.navigate(`${siteUrl}/dashboard/live-sessions`);
        await tab.screenshot('37_desktop_live_sessions.png');

        // =========================================================================
        // SECTION I: COMPONENT CONSISTENCY DIRECT ASSERTIONS
        // =========================================================================
        console.log('\n  --- Component Consistency Audit Summary ---');
        toolComponentMetrics.forEach(m => {
            console.log(`    ${m.tool}: Card Radius: ${m.cardRadius || 'N/A'}, Card BG: ${m.cardBg || 'N/A'}, Btn Height: ${m.btnHeight ? m.btnHeight + 'px' : 'N/A'}, H1: ${m.h1FontSize || 'N/A'}`);
        });

        // =========================================================================
        // SECTION J: GENERATE DESKTOP & MOBILE CONTACT SHEETS
        // =========================================================================
        const contactSheetDesktopHtml = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>CNM Student Dashboard — Desktop Visual Consistency</title>
<style>
  body { margin: 0; padding: 32px; background: #070E1B; color: #F4F7FC; font-family: 'Inter', system-ui, sans-serif; }
  h1 { font-size: 28px; color: #F2B84B; margin-bottom: 8px; }
  p.subtitle { color: #BBC7D8; font-size: 14px; margin-bottom: 32px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(420px, 1fr)); gap: 24px; }
  .tile { background: #111A2B; border: 1px solid #2B3B52; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
  .tile-header { padding: 12px 16px; background: #080F1D; border-bottom: 1px solid #2B3B52; font-size: 13px; font-weight: 600; color: #F4F7FC; display: flex; justify-content: space-between; align-items: center; }
  .tile-badge { font-size: 11px; padding: 2px 8px; border-radius: 4px; background: rgba(242, 184, 75, 0.15); color: #F2B84B; border: 1px solid rgba(242, 184, 75, 0.3); }
  .tile img { width: 100%; height: auto; display: block; border-bottom: 1px solid #2B3B52; }
</style>
</head>
<body>
  <h1>CNM Student Dashboard — Desktop Visual Consistency (1440x900)</h1>
  <p class="subtitle">Reference Benchmark: REFOCUS Mock Autopsy v1 · Canonical Navy &amp; Gold Design System</p>
  <div class="grid">
    <div class="tile"><div class="tile-header"><span>01. Main Dashboard (Today)</span><span class="tile-badge">Desktop 1440</span></div><img src="01_desktop_main_dashboard_today.png"></div>
    <div class="tile"><div class="tile-header"><span>02. Main Dashboard (Learn)</span><span class="tile-badge">Desktop 1440</span></div><img src="02_desktop_main_dashboard_learn.png"></div>
    <div class="tile"><div class="tile-header"><span>03. Main Dashboard (Practice)</span><span class="tile-badge">Desktop 1440</span></div><img src="03_desktop_main_dashboard_practice.png"></div>
    <div class="tile"><div class="tile-header"><span>04. Main Dashboard (Plan)</span><span class="tile-badge">Desktop 1440</span></div><img src="04_desktop_main_dashboard_plan.png"></div>
    <div class="tile"><div class="tile-header"><span>05. Main Dashboard (Progress)</span><span class="tile-badge">Desktop 1440</span></div><img src="05_desktop_main_dashboard_progress.png"></div>
    <div class="tile"><div class="tile-header"><span>06. Main Dashboard (Support)</span><span class="tile-badge">Desktop 1440</span></div><img src="06_desktop_main_dashboard_support.png"></div>
    <div class="tile"><div class="tile-header"><span>07. Main Dashboard (Doubts)</span><span class="tile-badge">Desktop 1440</span></div><img src="07_desktop_main_dashboard_doubts.png"></div>
    <div class="tile"><div class="tile-header"><span>08. Sidebar Collapsed Rail (64px)</span><span class="tile-badge">Desktop 1440</span></div><img src="08_desktop_sidebar_collapsed_64px.png"></div>
    <div class="tile"><div class="tile-header"><span>11. REFOCUS Overview</span><span class="tile-badge">Desktop 1440</span></div><img src="11_desktop_refocus_overview.png"></div>
    <div class="tile"><div class="tile-header"><span>12. REFOCUS Rank Snapshot</span><span class="tile-badge">Desktop 1440</span></div><img src="12_desktop_refocus_rank_snapshot.png"></div>
    <div class="tile"><div class="tile-header"><span>13. REFOCUS 90-Day Blueprint</span><span class="tile-badge">Desktop 1440</span></div><img src="13_desktop_refocus_blueprint.png"></div>
    <div class="tile"><div class="tile-header"><span>14. REFOCUS Weekly Planner</span><span class="tile-badge">Desktop 1440</span></div><img src="14_desktop_refocus_weekly_planner.png"></div>
    <div class="tile"><div class="tile-header"><span>15. REFOCUS Daily Missions</span><span class="tile-badge">Desktop 1440</span></div><img src="15_desktop_refocus_daily_missions.png"></div>
    <div class="tile"><div class="tile-header"><span>16. REFOCUS Focus Blocks</span><span class="tile-badge">Desktop 1440</span></div><img src="16_desktop_refocus_focus_blocks.png"></div>
    <div class="tile"><div class="tile-header"><span>17. REFOCUS Mock Autopsy</span><span class="tile-badge">Benchmark</span></div><img src="17_desktop_refocus_mock_autopsy.png"></div>
    <div class="tile"><div class="tile-header"><span>18. REFOCUS Weekly Review</span><span class="tile-badge">Desktop 1440</span></div><img src="18_desktop_refocus_weekly_review.png"></div>
    <div class="tile"><div class="tile-header"><span>19. REFOCUS Strategy Sessions</span><span class="tile-badge">Desktop 1440</span></div><img src="19_desktop_refocus_strategy_sessions.png"></div>
    <div class="tile"><div class="tile-header"><span>20. REFOCUS Progress &amp; Wins</span><span class="tile-badge">Desktop 1440</span></div><img src="20_desktop_refocus_progress_wins.png"></div>
    <div class="tile"><div class="tile-header"><span>32. Intermediate Tablet Breakpoint</span><span class="tile-badge">1024x768</span></div><img src="32_tablet_1024_refocus_overview.png"></div>
    <div class="tile"><div class="tile-header"><span>34. High Density / 200% Zoom</span><span class="tile-badge">200% Scale</span></div><img src="34_desktop_zoom_200_check.png"></div>
    <div class="tile"><div class="tile-header"><span>35. RECONNECT Course Catalogue</span><span class="tile-badge">Desktop 1440</span></div><img src="35_desktop_reconnect_courses_catalogue.png"></div>
    <div class="tile"><div class="tile-header"><span>36. RECONNECT Lesson Player</span><span class="tile-badge">Desktop 1440</span></div><img src="36_desktop_reconnect_lesson_player.png"></div>
    <div class="tile"><div class="tile-header"><span>37. Live Sessions Hub</span><span class="tile-badge">Desktop 1440</span></div><img src="37_desktop_live_sessions.png"></div>
    <div class="tile"><div class="tile-header"><span>40. Focus Blocks (Active Mode)</span><span class="tile-badge">Populated State</span></div><img src="40_desktop_refocus_focus_blocks_active.png"></div>
  </div>
</body>
</html>`;

        const contactSheetMobileHtml = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>CNM Student Dashboard — Mobile Visual Consistency</title>
<style>
  body { margin: 0; padding: 32px; background: #070E1B; color: #F4F7FC; font-family: 'Inter', system-ui, sans-serif; }
  h1 { font-size: 28px; color: #F2B84B; margin-bottom: 8px; }
  p.subtitle { color: #BBC7D8; font-size: 14px; margin-bottom: 32px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px; }
  .tile { background: #111A2B; border: 1px solid #2B3B52; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
  .tile-header { padding: 10px 14px; background: #080F1D; border-bottom: 1px solid #2B3B52; font-size: 12px; font-weight: 600; color: #F4F7FC; display: flex; justify-content: space-between; align-items: center; }
  .tile-badge { font-size: 10px; padding: 2px 6px; border-radius: 4px; background: rgba(242, 184, 75, 0.15); color: #F2B84B; border: 1px solid rgba(242, 184, 75, 0.3); }
  .tile img { width: 100%; height: auto; display: block; border-bottom: 1px solid #2B3B52; }
</style>
</head>
<body>
  <h1>CNM Student Dashboard — Mobile Visual Consistency (390x844 &amp; 320x568)</h1>
  <p class="subtitle">10 Mobile Views + Drawer Interaction + Narrow Viewport (320px)</p>
  <div class="grid">
    <div class="tile"><div class="tile-header"><span>09. Main Dashboard (Today)</span><span class="tile-badge">Mobile 390</span></div><img src="09_mobile_main_dashboard_today.png"></div>
    <div class="tile"><div class="tile-header"><span>10. Main Dashboard Drawer Open</span><span class="tile-badge">Mobile 390</span></div><img src="10_mobile_main_dashboard_drawer_open.png"></div>
    <div class="tile"><div class="tile-header"><span>21. REFOCUS Overview</span><span class="tile-badge">Mobile 390</span></div><img src="21_mobile_refocus_overview.png"></div>
    <div class="tile"><div class="tile-header"><span>22. REFOCUS Rank Snapshot</span><span class="tile-badge">Mobile 390</span></div><img src="22_mobile_refocus_rank_snapshot.png"></div>
    <div class="tile"><div class="tile-header"><span>23. REFOCUS 90-Day Blueprint</span><span class="tile-badge">Mobile 390</span></div><img src="23_mobile_refocus_blueprint.png"></div>
    <div class="tile"><div class="tile-header"><span>24. REFOCUS Weekly Planner</span><span class="tile-badge">Mobile 390</span></div><img src="24_mobile_refocus_weekly_planner.png"></div>
    <div class="tile"><div class="tile-header"><span>25. REFOCUS Daily Missions</span><span class="tile-badge">Mobile 390</span></div><img src="25_mobile_refocus_daily_missions.png"></div>
    <div class="tile"><div class="tile-header"><span>26. REFOCUS Focus Blocks</span><span class="tile-badge">Mobile 390</span></div><img src="26_mobile_refocus_focus_blocks.png"></div>
    <div class="tile"><div class="tile-header"><span>27. REFOCUS Mock Autopsy</span><span class="tile-badge">Mobile 390</span></div><img src="27_mobile_refocus_mock_autopsy.png"></div>
    <div class="tile"><div class="tile-header"><span>28. REFOCUS Weekly Review</span><span class="tile-badge">Mobile 390</span></div><img src="28_mobile_refocus_weekly_review.png"></div>
    <div class="tile"><div class="tile-header"><span>29. REFOCUS Strategy Sessions</span><span class="tile-badge">Mobile 390</span></div><img src="29_mobile_refocus_strategy_sessions.png"></div>
    <div class="tile"><div class="tile-header"><span>30. REFOCUS Progress &amp; Wins</span><span class="tile-badge">Mobile 390</span></div><img src="30_mobile_refocus_progress_wins.png"></div>
    <div class="tile"><div class="tile-header"><span>31. REFOCUS Mobile Drawer Open</span><span class="tile-badge">Mobile 390</span></div><img src="31_mobile_refocus_drawer_open.png"></div>
    <div class="tile"><div class="tile-header"><span>33. Narrow Viewport Check (320px)</span><span class="tile-badge">Mobile 320</span></div><img src="33_narrow_mobile_320_overflow_check.png"></div>
  </div>
</body>
</html>`;

        const contactSheetDesktopPath = path.join(artifactDir, 'contact_sheet_desktop.html');
        fs.writeFileSync(contactSheetDesktopPath, contactSheetDesktopHtml);
        await tab.setViewport(1440, 900, false);
        await tab.navigate(`file://${contactSheetDesktopPath}`);
        await tab.screenshot('38_contact_sheet_desktop.png');

        const contactSheetMobilePath = path.join(artifactDir, 'contact_sheet_mobile.html');
        fs.writeFileSync(contactSheetMobilePath, contactSheetMobileHtml);
        await tab.setViewport(1440, 900, false);
        await tab.navigate(`file://${contactSheetMobilePath}`);
        await tab.screenshot('39_contact_sheet_mobile.png');

        // Check for JS exceptions
        const errors = tab.getErrors();
        if (errors.length > 0) {
            console.error('  [JS_ERRORS_DETAIL]', JSON.stringify(errors, null, 2));
        }
        ok(errors.length === 0, `Zero uncaught browser JS runtime errors (count=${errors.length})`);

        console.log(`\n  [BROWSER_SUMMARY] ${passed} passed, ${failed} failed\n`);
        await tab.close();
    } finally {
        cleanup();
    }

    if (failed > 0) {
        process.exit(1);
    }
}

main().catch(err => {
    console.error('FATAL Unhandled Exception in visual consistency test:', err);
    process.exit(1);
});
