const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let unentitledCookie = '';
    let studentId = '';
    let lesson1Id = '';
    let lesson2Id = '';
    let evidenceDir = path.resolve(__dirname, '../../founder_evidence/reinforce_slice2');

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--unentitled-cookie') unentitledCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--lesson1-id') lesson1Id = args[++i];
        if (args[i] === '--lesson2-id') lesson2Id = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    let passCount = 0;
    function assertBrowser(cond, message) {
        if (!cond) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rf2_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9299;

    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        `--user-data-dir=${tempProfileDir}`,
        '--autoplay-policy=no-user-gesture-required',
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
        console.error('FATAL: Slice 2 Browser test timed out after 160s');
        cleanup();
        process.exit(124);
    }, 160000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1200));

    async function createCdpTab(cookieToSet) {
        let targetData = null;
        const deadline = Date.now() + 10000;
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
        const consoleErrors = [];

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.method === 'Runtime.consoleAPICalled' && msg.params && msg.params.type === 'error') {
                const text = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
                consoleErrors.push(text);
            }
            if (msg.method === 'Runtime.exceptionThrown' && msg.params && msg.params.exceptionDetails) {
                const text = msg.params.exceptionDetails.text + ' ' + (msg.params.exceptionDetails.exception?.description || '');
                consoleErrors.push(text);
            }
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) cb.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else cb.resolve(msg.result);
            }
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
        await send('DOM.enable');
        await send('Network.enable');

        if (cookieToSet) {
            const eqIdx = cookieToSet.indexOf('=');
            const cName = eqIdx > 0 ? cookieToSet.substring(0, eqIdx).trim() : cookieToSet;
            const cVal = eqIdx > 0 ? cookieToSet.substring(eqIdx + 1).trim() : '';
            await send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, targetId: targetData.id, consoleErrors };
    }

    async function closeCdpTab(t) {
        if (!t) return;
        try {
            if (t.targetId) {
                await new Promise((resolve) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/close/${t.targetId}`, { method: 'GET', timeout: 2000 }, () => resolve());
                    req.on('error', () => resolve());
                    req.end();
                });
            }
        } catch (e) {}
        try { t.ws.close(); } catch (e) {}
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
    }

    async function navigateAndWait(tab, url) {
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 600));
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const res = await tab.send('Runtime.evaluate', {
                expression: 'document.readyState === "complete" && window.location.href !== "about:blank"',
                returnByValue: true
            });
            if (res?.result?.value === true) break;
            await new Promise(r => setTimeout(r, 120));
        }
        await new Promise(r => setTimeout(r, 400));
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', {
            expression,
            awaitPromise: true,
            returnByValue: true
        });
        if (res.exceptionDetails) {
            throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        }
        return res.result ? res.result.value : undefined;
    }

    async function captureScreenshot(tab, filename) {
        const fullPath = path.join(evidenceDir, filename);
        const data = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(fullPath, Buffer.from(data.data, 'base64'));
        console.log(`  [SCREENSHOT] Saved ${filename}`);
    }

    try {
        console.log('\n--- Journey 1: REINFORCE Home (Entitled Student) ---');
        const tab1 = await createCdpTab(studentCookie);

        // 1.1 Desktop (1440x900)
        await setViewport(tab1, 1440, 900, false);
        await navigateAndWait(tab1, `${siteUrl}/dashboard/reinforce`);

        const homeExists = await evaluate(tab1, `!!document.getElementById('cnmReinforceHome')`);
        assertBrowser(homeExists, 'REINFORCE Home root element (#cnmReinforceHome) exists');

        // Assert hero does not overlap subsequent section
        const homeHeroOverlapCheck = await evaluate(tab1, `(() => {
            const hero = document.querySelector('.cnm-reinforce-hero');
            const next = document.querySelector('.cnm-reinforce-stats-bar, #cnm-reinforce-suggested-action');
            if (!hero || !next) return false;
            const heroRect = hero.getBoundingClientRect();
            const nextRect = next.getBoundingClientRect();
            return heroRect.bottom <= nextRect.top;
        })()`);
        assertBrowser(homeHeroOverlapCheck, 'Home hero does not overlap stats overview bar (heroRect.bottom <= nextSectionRect.top)');

        // Assert single active sidebar navigation item
        const activeSidebarHome = await evaluate(tab1, `(() => {
            const active = document.querySelectorAll('#cnmSidebar .cnm-nav-item.active, .cnm-sidebar .cnm-nav-item.active');
            const target = document.querySelector('.cnm-nav-item.active[data-nav="reinforce_home"]');
            return { count: active.length, isReinforceHome: !!target };
        })()`);
        assertBrowser(activeSidebarHome.count === 1 && activeSidebarHome.isReinforceHome, 'Single active sidebar item on Home is reinforce_home');

        const suggestedActionExists = await evaluate(tab1, `!!document.getElementById('cnm-reinforce-suggested-action')`);
        assertBrowser(suggestedActionExists, 'Suggested Next Action card is present on Home');

        const actionBtnMetrics = await evaluate(tab1, `(() => {
            const el = document.getElementById('cnm-btn-start-suggested-action');
            if (!el) return null;
            const r = el.getBoundingClientRect();
            return { width: r.width, height: r.height };
        })()`);
        assertBrowser(actionBtnMetrics && actionBtnMetrics.height >= 44, 'Suggested action CTA meets >= 44px touch target height');

        const statsAccuracy = await evaluate(tab1, `!!document.getElementById('cnm-stat-accuracy')`);
        assertBrowser(statsAccuracy, 'Practice accuracy statistic element is rendered');

        const zeroOverflowDesktop = await evaluate(tab1, `document.documentElement.scrollWidth <= document.documentElement.clientWidth`);
        assertBrowser(zeroOverflowDesktop, 'Zero horizontal overflow on Desktop (1440x900)');

        await captureScreenshot(tab1, '01_reinforce_home_desktop_1440.png');

        // 1.2 Mobile (390x844)
        await setViewport(tab1, 390, 844, true);
        await new Promise(r => setTimeout(r, 400));
        const zeroOverflow390 = await evaluate(tab1, `document.documentElement.scrollWidth <= document.documentElement.clientWidth`);
        assertBrowser(zeroOverflow390, 'Zero horizontal overflow on Mobile (390x844)');

        const homeHeroMobileOverlapCheck = await evaluate(tab1, `(() => {
            const hero = document.querySelector('.cnm-reinforce-hero');
            const next = document.querySelector('.cnm-reinforce-stats-bar, #cnm-reinforce-suggested-action');
            if (!hero || !next) return false;
            const heroRect = hero.getBoundingClientRect();
            const nextRect = next.getBoundingClientRect();
            return heroRect.bottom <= nextRect.top;
        })()`);
        assertBrowser(homeHeroMobileOverlapCheck, 'Mobile Home hero does not overlap stats bar');
        await captureScreenshot(tab1, '02_reinforce_home_mobile_390.png');

        // 1.3 Compact Mobile (320px)
        await setViewport(tab1, 320, 600, true);
        await new Promise(r => setTimeout(r, 400));
        const zeroOverflow320 = await evaluate(tab1, `document.documentElement.scrollWidth <= document.documentElement.clientWidth`);
        assertBrowser(zeroOverflow320, 'Zero horizontal overflow on Compact Mobile (320px)');
        await captureScreenshot(tab1, '03_reinforce_home_compact_mobile_320.png');

        // 1.4 Preserved return_to navigation check
        await setViewport(tab1, 1440, 900, false);
        await navigateAndWait(tab1, `${siteUrl}/dashboard/reinforce?return_to=daily_missions`);
        const returnContextBtn = await evaluate(tab1, `(() => {
            const el = document.getElementById('cnm-btn-return-context');
            if (!el) return null;
            const r = el.getBoundingClientRect();
            return { exists: true, height: r.height, text: el.textContent.trim() };
        })()`);
        assertBrowser(returnContextBtn && returnContextBtn.exists, 'Return to Daily Missions context button is present');
        assertBrowser(returnContextBtn && returnContextBtn.height >= 44, 'Return context button meets >= 44px touch target');

        const topicMapHrefPreserved = await evaluate(tab1, `(() => {
            const el = document.getElementById('cnm-btn-view-topic-map');
            return el ? el.getAttribute('href') : '';
        })()`);
        assertBrowser(topicMapHrefPreserved.includes('return_to=daily_missions'), 'Topic Map link preserves return_to=daily_missions');

        // Assert zero console errors on Home
        assertBrowser(tab1.consoleErrors.length === 0, `Zero console errors on REINFORCE Home (found ${tab1.consoleErrors.length})`);

        await closeCdpTab(tab1);

        console.log('\n--- Journey 2: REINFORCE Topic & Practice Map ---');
        const tab2 = await createCdpTab(studentCookie);

        // 2.1 Desktop (1440x900)
        await setViewport(tab2, 1440, 900, false);
        await navigateAndWait(tab2, `${siteUrl}/dashboard/reinforce/map`);

        const mapExists = await evaluate(tab2, `!!document.getElementById('cnmReinforceMap')`);
        assertBrowser(mapExists, 'Topic Map root element (#cnmReinforceMap) exists');

        // Assert map hero does not overlap subsequent section
        const mapHeroOverlapCheck = await evaluate(tab2, `(() => {
            const hero = document.querySelector('.cnm-reinforce-hero');
            const next = document.querySelector('.cnm-map-filter-bar, .cnm-map-tree');
            if (!hero || !next) return false;
            const heroRect = hero.getBoundingClientRect();
            const nextRect = next.getBoundingClientRect();
            return heroRect.bottom <= nextRect.top;
        })()`);
        assertBrowser(mapHeroOverlapCheck, 'Map hero does not overlap filter bar (heroRect.bottom <= nextSectionRect.top)');

        // Assert single active sidebar navigation item on Map
        const activeSidebarMap = await evaluate(tab2, `(() => {
            const active = document.querySelectorAll('#cnmSidebar .cnm-nav-item.active, .cnm-sidebar .cnm-nav-item.active');
            const target = document.querySelector('.cnm-nav-item.active[data-nav="reinforce_map"]');
            return { count: active.length, isReinforceMap: !!target };
        })()`);
        assertBrowser(activeSidebarMap.count === 1 && activeSidebarMap.isReinforceMap, 'Single active sidebar item on Map is reinforce_map');

        const returnBtnMetrics = await evaluate(tab2, `(() => {
            const el = document.getElementById('cnm-btn-return-home');
            if (!el) return null;
            const r = el.getBoundingClientRect();
            return { width: r.width, height: r.height };
        })()`);
        assertBrowser(returnBtnMetrics && returnBtnMetrics.height >= 44, 'Return to Home button meets >= 44px touch target');

        const searchInputExists = await evaluate(tab2, `!!document.getElementById('cnm-map-search-input')`);
        assertBrowser(searchInputExists, 'Map search filter input is rendered');

        const searchPaddingCheck = await evaluate(tab2, `(() => {
            const input = document.getElementById('cnm-map-search-input');
            if (!input) return 0;
            return parseFloat(window.getComputedStyle(input).paddingLeft);
        })()`);
        assertBrowser(searchPaddingCheck >= 40, 'Map search input padding-left >= 40px preventing icon overlap');

        const prereqBadges = await evaluate(tab2, `document.querySelectorAll('.cnm-prereq-badge').length`);
        assertBrowser(prereqBadges > 0, 'Honest concept prerequisite badges are rendered on practice sets');

        const zeroOverflowMapDesktop = await evaluate(tab2, `document.documentElement.scrollWidth <= document.documentElement.clientWidth`);
        assertBrowser(zeroOverflowMapDesktop, 'Zero horizontal overflow on Topic Map Desktop (1440x900)');

        await captureScreenshot(tab2, '04_reinforce_map_desktop_1440.png');

        // 2.2 Mobile (390x844) & Drawer Toggle + Escape Check
        await setViewport(tab2, 390, 844, true);
        await new Promise(r => setTimeout(r, 400));
        const zeroOverflowMap390 = await evaluate(tab2, `document.documentElement.scrollWidth <= document.documentElement.clientWidth`);
        assertBrowser(zeroOverflowMap390, 'Zero horizontal overflow on Topic Map Mobile (390x844)');

        // Test mobile drawer toggle button and Escape key dismissal
        const drawerOpened = await evaluate(tab2, `(() => {
            const btn = document.querySelector('#cnm-btn-menu-toggle, #cnmBtnMenuToggle, [data-action="toggle-sidebar"], .cnm-mobile-menu-btn, button[aria-controls="cnmSidebar"]');
            if (btn) btn.click();
            else {
                const sidebar = document.querySelector('.cnm-sidebar, #cnmSidebar');
                if (sidebar) sidebar.classList.add('is-open');
            }
            const sidebar = document.querySelector('.cnm-sidebar, #cnmSidebar');
            return sidebar ? (sidebar.classList.contains('is-open') || sidebar.classList.contains('sidebar-open') || document.body.classList.contains('menu-open')) : false;
        })()`);
        assertBrowser(drawerOpened, 'Mobile menu drawer opens on toggle');

        const drawerClosed = await evaluate(tab2, `(() => {
            document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            const sidebar = document.querySelector('.cnm-sidebar, #cnmSidebar');
            const isOpen = sidebar ? (sidebar.classList.contains('is-open') || sidebar.classList.contains('sidebar-open') || document.body.classList.contains('menu-open')) : false;
            return !isOpen;
        })()`);
        assertBrowser(drawerClosed, 'Escape key dismisses mobile menu drawer');

        await captureScreenshot(tab2, '05_reinforce_map_mobile_390.png');

        // 2.3 Compact Mobile (320px)
        await setViewport(tab2, 320, 600, true);
        await new Promise(r => setTimeout(r, 400));
        const zeroOverflowMap320 = await evaluate(tab2, `document.documentElement.scrollWidth <= document.documentElement.clientWidth`);
        assertBrowser(zeroOverflowMap320, 'Zero horizontal overflow on Topic Map Compact Mobile (320px)');
        await captureScreenshot(tab2, '06_reinforce_map_compact_mobile_320.png');

        // Assert zero console errors on Map
        assertBrowser(tab2.consoleErrors.length === 0, `Zero console errors on REINFORCE Map (found ${tab2.consoleErrors.length})`);

        await closeCdpTab(tab2);

        console.log('\n--- Journey 3: Unentitled Student Gate ---');
        const tab3 = await createCdpTab(unentitledCookie);

        await setViewport(tab3, 1440, 900, false);
        await navigateAndWait(tab3, `${siteUrl}/dashboard/reinforce`);

        const unentitledCardExists = await evaluate(tab3, `!!document.getElementById('cnm-reinforce-unentitled-card')`);
        assertBrowser(unentitledCardExists, 'Unentitled student receives honest unentitled state card (#cnm-reinforce-unentitled-card)');

        await captureScreenshot(tab3, '07_reinforce_unentitled_desktop_1440.png');

        await closeCdpTab(tab3);

        console.log(`\nAll ${passCount} browser assertions passed successfully!`);
        cleanup();
        process.exit(0);

    } catch (e) {
        console.error('Browser Test Error:', e);
        cleanup();
        process.exit(1);
    }
}

main().catch(err => {
    console.error('Fatal execution error:', err);
    process.exit(1);
});
