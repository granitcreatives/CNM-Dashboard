'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
const { spawn } = require('child_process');

(async () => {
    const baseUrl = process.env.CNM_BASE_URL || 'http://cnm-student-dashboard.local';
    const username = process.env.CNM_TEST_USER || '';
    const password = process.env.CNM_TEST_PASS || '';
    const shotDir = process.env.CNM_SHOT_DIR || '';
    const copyShotDir = process.env.CNM_COPY_SHOT_DIR || '';

    if (!username || !password) {
        console.error('Missing CNM_TEST_USER / CNM_TEST_PASS env vars.');
        process.exit(1);
    }

    if (shotDir && !fs.existsSync(shotDir)) {
        fs.mkdirSync(shotDir, { recursive: true });
    }
    if (copyShotDir && !fs.existsSync(copyShotDir)) {
        fs.mkdirSync(copyShotDir, { recursive: true });
    }

    let passCount = 0;
    const failures = [];
    function assert(cond, msg) {
        if (!cond) {
            console.error('  [FAIL] ' + msg);
            failures.push(msg);
            return false;
        }
        passCount++;
        console.log('  [PASS] ' + msg);
        return true;
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_gv_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9319;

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
    let ws = null;
    function cleanup() {
        if (closed) return;
        closed = true;
        try { if (ws) ws.close(); } catch (e) {}
        try { chrome.kill(); } catch (e) {}
        try {
            if (process.platform === 'win32') {
                require('child_process').execSync(`taskkill /pid ${chrome.pid} /T /F 2>nul`);
            }
        } catch (e) {}
        try { fs.rmSync(tempProfileDir, { recursive: true, force: true }); } catch (e) {}
    }

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(1); });
    process.on('SIGTERM', () => { cleanup(); process.exit(1); });

    await new Promise(r => setTimeout(r, 1200));

    let targetData = null;
    const deadline = Date.now() + 12000;
    while (Date.now() < deadline && !targetData) {
        try {
            targetData = await new Promise((resolve, reject) => {
                const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT', timeout: 2000 }, res => {
                    let body = '';
                    res.on('data', c => body += c);
                    res.on('end', () => { try { resolve(JSON.parse(body)); } catch (e) { reject(e); } });
                });
                req.on('error', reject);
                req.end();
            });
        } catch (e) {
            await new Promise(r => setTimeout(r, 250));
        }
    }
    if (!targetData || !targetData.webSocketDebuggerUrl) {
        throw new Error('Could not connect to Headless Chrome CDP on port ' + cdpPort);
    }

    ws = new WebSocket(targetData.webSocketDebuggerUrl);
    let seq = 1;
    const pending = new Map();
    const consoleErrors = [];
    const failedAssets = [];

    await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
    ws.onmessage = (ev) => {
        const msg = JSON.parse(ev.data);
        if (msg.method === 'Runtime.exceptionThrown') {
            const detail = msg.params.exceptionDetails || {};
            const desc = (detail.exception && detail.exception.description) || detail.text || 'Uncaught JS exception';
            consoleErrors.push(desc);
        }
        if (msg.method === 'Network.responseReceived') {
            const resp = msg.params.response || {};
            if (resp.status >= 400 && /cnm-gamified-charts\.(js|css)/i.test(resp.url || '')) {
                failedAssets.push(`${resp.status} ${resp.url}`);
            }
        }
        if (msg.id && pending.has(msg.id)) {
            const p = pending.get(msg.id);
            pending.delete(msg.id);
            if (msg.error) p.reject(new Error(msg.error.message));
            else p.resolve(msg.result);
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const id = seq++;
            pending.set(id, { resolve, reject });
            ws.send(JSON.stringify({ id, method, params }));
        });
    }

    async function evalJs(expr) {
        const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
        if (r.exceptionDetails) {
            throw new Error('JS Eval Error: ' + (r.exceptionDetails.exception?.description || r.exceptionDetails.text));
        }
        return r.result ? r.result.value : undefined;
    }

    async function setViewport(w, h) {
        await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: w < 768 });
        await new Promise(r => setTimeout(r, 300));
    }

    async function goto(url, waitMs = 1750) {
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, waitMs));
    }

    async function captureShot(name, copyToCoord = false) {
        if (!shotDir) return;
        const r = await send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(r.data, 'base64');
        const dst = path.join(shotDir, name);
        fs.writeFileSync(dst, buf);
        if (copyToCoord && copyShotDir) {
            fs.writeFileSync(path.join(copyShotDir, name), buf);
        }
    }

    async function scrollToSelector(selector) {
        await evalJs(`(() => {
            const el = document.querySelector(${JSON.stringify(selector)});
            if (el) {
                const r = el.getBoundingClientRect();
                const targetY = Math.max(0, window.scrollY + r.top - 90);
                window.scrollTo(0, targetY);
            }
        })()`);
        await new Promise(r => setTimeout(r, 350));
    }

    async function inspectGamifiedRoute(routeSpec) {
        await goto(baseUrl + routeSpec.path, 1850);
        const res = await evalJs(`(() => {
            const mode = document.documentElement.getAttribute('data-cnm-mode');
            const hasEngine = !!(window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function');
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            const deckIds = ${JSON.stringify(routeSpec.decks || [])};
            const deckStatus = deckIds.map(id => {
                const el = document.getElementById(id);
                if (!el) return { id, exists: false, visible: false };
                const st = getComputedStyle(el);
                const r = el.getBoundingClientRect();
                return { id, exists: true, visible: st.display !== 'none' && st.visibility !== 'hidden' && r.width > 0 && r.height > 0, width: Math.round(r.width), height: Math.round(r.height) };
            });

            const mounts = Array.from(document.querySelectorAll('[data-cnm-chart]'));
            const chartDetails = mounts.map(el => {
                const type = (el.getAttribute('data-cnm-chart') || '').toLowerCase().trim();
                const mounted = el.getAttribute('data-cnm-chart-mounted') === '1';
                const svg = el.querySelector('svg');
                const r = svg ? svg.getBoundingClientRect() : { width: 0, height: 0 };
                const elRect = el.getBoundingClientRect();
                const visible = elRect.width > 0 && elRect.height > 0;
                return {
                    type,
                    mounted,
                    hasSvg: !!svg,
                    svgChildren: svg ? svg.children.length : 0,
                    svgW: Math.round(r.width),
                    svgH: Math.round(r.height),
                    visible
                };
            });

            return {
                url: window.location.href,
                mode,
                hasEngine,
                overflow,
                deckStatus,
                chartCount: mounts.length,
                chartDetails
            };
        })()`);

        assert(res.mode === 'gamified', `[${routeSpec.label}] Page renders in Gamified Mode (url=${res.url})`);
        assert(res.hasEngine, `[${routeSpec.label}] window.CNM_GAMIFIED_CHARTS engine loaded`);
        assert(res.overflow <= 2, `[${routeSpec.label}] Zero horizontal overflow at 1440px (overflow=${res.overflow}px)`);

        for (const d of res.deckStatus) {
            assert(d.exists && d.visible, `[${routeSpec.label}] Deck #${d.id} exists and is visible (${d.width}x${d.height})`);
        }

        const visibleCharts = res.chartDetails.filter(c => c.visible);
        assert(visibleCharts.length >= routeSpec.minCharts, `[${routeSpec.label}] Rendered ${visibleCharts.length} visible charts (expected >= ${routeSpec.minCharts})`);

        const broken = visibleCharts.filter(c => !c.mounted || !c.hasSvg || c.svgChildren === 0 || c.svgW < 20 || c.svgH < 10);
        assert(
            broken.length === 0,
            `[${routeSpec.label}] 100% of visible [data-cnm-chart] mounts contain non-empty <svg> with non-zero box (broken=${JSON.stringify(broken)})`
        );

        const typesFound = new Set(visibleCharts.map(c => c.type));
        for (const reqType of (routeSpec.requiredTypes || [])) {
            assert(typesFound.has(reqType), `[${routeSpec.label}] Chart type "${reqType}" rendered with non-zero SVG`);
        }

        return { res, typesFound };
    }

    try {
        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');
        await setViewport(1440, 960);

        // 1. Login via /login
        await goto(baseUrl + '/login', 1600);
        const loggedIn = await evalJs(`(async () => {
            const u = document.querySelector('input[name="username"], input[name="log"], input[type="email"], #username, #user_login');
            const p = document.querySelector('input[name="password"], input[name="pwd"], input[type="password"], #password, #user_pass');
            const form = (u && u.closest('form')) || document.querySelector('form');
            if (!u || !p || !form) return 'missing_form';
            u.value = ${JSON.stringify(username)};
            p.value = ${JSON.stringify(password)};
            form.submit();
            return 'submitted';
        })()`);
        assert(loggedIn === 'submitted', 'Submitted disposable student login form on /login');
        await new Promise(r => setTimeout(r, 2500));

        // 2. Verify ALL 9 Gamified Routes (1440px Dark)
        const allRenderedTypes = new Set();
        const gamifiedRoutes = [
            {
                path: '/dashboard',
                label: 'Command Center',
                decks: ['cnmGamifiedCockpitHud', 'cnmGamifiedOverviewCharts'],
                minCharts: 7,
                requiredTypes: ['segmented-xp-bar', 'area-sparkline', 'spider-radar', 'radial-gauge', 'heatmap-grid'],
                scrollSel: '#cnmGamifiedCockpitHud',
                shot: 'gv_01_overview_gamified_dark_1440.png',
                copyToCoord: true,
                extraScrollSel: '#cnmGamifiedOverviewCharts .cnm-gchart-card:last-child',
                extraShot: 'gv_extra_overview_heatmap_dark_1440.png'
            },
            {
                path: '/dashboard/arena',
                label: 'Rank Arena',
                decks: ['cnmArenaRivalRaceCard', 'cnmArenaLeagueConstellation', 'cnmArenaRankCharts'],
                minCharts: 6,
                requiredTypes: ['rival-race-track', 'skill-constellation', 'vertical-bars', 'donut-ring', 'segmented-xp-bar'],
                scrollSel: '#cnmArenaRivalRaceCard',
                shot: 'gv_02_arena_gamified_dark_1440.png',
                copyToCoord: true,
                extraScrollSel: '#cnmArenaRankCharts',
                extraShot: 'gv_extra_arena_bottom_dark_1440.png'
            },
            {
                path: '/dashboard/rewire/logs?tab=ledger',
                label: 'Bug Tracker',
                decks: ['cnmBugTrackerCharts'],
                minCharts: 3,
                requiredTypes: ['funnel-bars', 'donut-ring', 'radial-gauge'],
                scrollSel: '#cnmBugTrackerCharts',
                shot: 'gv_03_bug_tracker_gamified_dark_1440.png',
                copyToCoord: true
            },
            {
                path: '/dashboard/rewire',
                label: 'Operator HQ',
                decks: ['cnmOperatorHqCharts'],
                minCharts: 2,
                requiredTypes: ['segmented-xp-bar', 'donut-ring'],
                scrollSel: '#cnmOperatorHqCharts',
                shot: 'gv_extra_rewire_hq_dark_1440.png',
                copyToCoord: false
            },
            {
                path: '/dashboard/rise',
                label: 'Boss Arena',
                decks: ['cnmBossArenaCharts'],
                minCharts: 3,
                requiredTypes: ['area-sparkline', 'radial-gauge', 'donut-ring'],
                scrollSel: '#cnmBossArenaCharts',
                shot: 'gv_04_boss_arena_gamified_dark_1440.png',
                copyToCoord: true
            },
            {
                path: '/dashboard/courses',
                label: 'Concept Forge',
                decks: ['cnmConceptForgeCharts'],
                minCharts: 2,
                requiredTypes: ['skill-constellation', 'segmented-xp-bar'],
                scrollSel: '#cnmConceptForgeCharts',
                shot: 'gv_05_courses_forge_gamified_dark_1440.png',
                copyToCoord: true
            },
            {
                path: '/dashboard/reinforce',
                label: 'Training Arena',
                decks: ['cnmTrainingArenaCharts'],
                minCharts: 3,
                requiredTypes: ['radial-gauge', 'donut-ring', 'segmented-xp-bar'],
                scrollSel: '#cnmTrainingArenaCharts',
                shot: 'gv_extra_reinforce_dark_1440.png',
                copyToCoord: false
            },
            {
                path: '/dashboard/refocus/focus-blocks',
                label: 'Focus Reactor',
                decks: ['cnmFocusReactorCharts'],
                minCharts: 2,
                requiredTypes: ['vertical-bars', 'segmented-xp-bar'],
                scrollSel: '#cnmFocusReactorCharts',
                shot: 'gv_extra_focus_blocks_dark_1440.png',
                copyToCoord: false
            },
            {
                path: '/dashboard/refocus/rank-snapshot',
                label: 'Rank Radar',
                decks: ['cnmRsXpMomentumCard', 'cnmRankRadarCharts'],
                minCharts: 3,
                requiredTypes: ['donut-ring', 'area-sparkline', 'spider-radar'],
                scrollSel: '#cnmRsXpMomentumCard',
                shot: 'gv_06_rank_radar_gamified_dark_1440.png',
                copyToCoord: true
            }
        ];

        for (const rSpec of gamifiedRoutes) {
            const { typesFound } = await inspectGamifiedRoute(rSpec);
            for (const t of typesFound) allRenderedTypes.add(t);

            if (rSpec.scrollSel) {
                await scrollToSelector(rSpec.scrollSel);
            }
            if (rSpec.shot) {
                await captureShot(rSpec.shot, !!rSpec.copyToCoord);
            }
            if (rSpec.extraScrollSel && rSpec.extraShot) {
                await scrollToSelector(rSpec.extraScrollSel);
                await captureShot(rSpec.extraShot, false);
            }
        }

        // Verify all 10 chart primitives rendered across the suite
        const expected10 = [
            'radial-gauge', 'spider-radar', 'area-sparkline', 'segmented-xp-bar',
            'donut-ring', 'vertical-bars', 'heatmap-grid', 'funnel-bars',
            'rival-race-track', 'skill-constellation'
        ];
        const missingPrimitives = expected10.filter(t => !allRenderedTypes.has(t));
        assert(
            missingPrimitives.length === 0,
            `All 10 bespoke SVG chart primitives verified rendered (missing=${JSON.stringify(missingPrimitives)})`
        );

        // 3. Interactive Tooltip Check + Daylight Light Mode + Hindi Toggle on /dashboard
        await goto(baseUrl + '/dashboard', 1750);
        const tooltipCheck = await evalJs(`(() => {
            const target = document.querySelector('#cnmGamifiedOverviewCharts svg [tabindex="0"]');
            if (!target) return { found: false };
            target.dispatchEvent(new FocusEvent('focus', { bubbles: true }));
            const tip = document.getElementById('cnmGchartTooltip');
            const shownText = tip ? (tip.textContent || '').trim() : '';
            const shownVisible = tip ? (tip.classList.contains('is-visible') || getComputedStyle(tip).opacity !== '0') : false;
            document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            const hiddenAfterEsc = tip ? !tip.classList.contains('is-visible') : true;
            return { found: true, shownVisible, shownText, hiddenAfterEsc };
        })()`);
        assert(
            tooltipCheck.found && tooltipCheck.shownVisible && tooltipCheck.shownText.length > 0 && tooltipCheck.hiddenAfterEsc,
            `Interactive SVG chart tooltip activates on focus & dismisses on Escape (text="${tooltipCheck.shownText}")`
        );

        // Daylight Light Mode on /dashboard
        await evalJs(`document.documentElement.setAttribute('data-cnm-theme', 'light')`);
        await new Promise(r => setTimeout(r, 550));
        const lightOverview = await evalJs(`(() => {
            const theme = document.documentElement.getAttribute('data-cnm-theme');
            const svgs = Array.from(document.querySelectorAll('#cnmGamifiedOverviewCharts [data-cnm-chart] svg'));
            const validSvgs = svgs.filter(s => { const r = s.getBoundingClientRect(); return r.width > 20 && r.height > 12; }).length;
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            return { theme, total: svgs.length, validSvgs, overflow };
        })()`);
        assert(
            lightOverview.theme === 'light' && lightOverview.total >= 4 && lightOverview.validSvgs === lightOverview.total && lightOverview.overflow <= 2,
            `Daylight Light Mode on /dashboard preserves all ${lightOverview.validSvgs}/${lightOverview.total} SVGs with 0px overflow (${lightOverview.overflow}px)`
        );
        await scrollToSelector('#cnmGamifiedCockpitHud');
        await captureShot('gv_07_overview_daylight_light_1440.png', true);

        // Daylight Light Mode on /dashboard/arena
        await goto(baseUrl + '/dashboard/arena', 1650);
        await evalJs(`document.documentElement.setAttribute('data-cnm-theme', 'light')`);
        await new Promise(r => setTimeout(r, 550));
        const lightArena = await evalJs(`(() => {
            const svgs = Array.from(document.querySelectorAll('[data-cnm-chart] svg'));
            const validSvgs = svgs.filter(s => { const r = s.getBoundingClientRect(); return r.width > 20 && r.height > 10; }).length;
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            return { total: svgs.length, validSvgs, overflow };
        })()`);
        assert(
            lightArena.total >= 6 && lightArena.validSvgs === lightArena.total && lightArena.overflow <= 2,
            `Daylight Light Mode on /dashboard/arena preserves all ${lightArena.validSvgs}/${lightArena.total} SVGs with 0px overflow (${lightArena.overflow}px)`
        );
        await scrollToSelector('#cnmArenaRivalRaceCard');
        await captureShot('gv_extra_arena_daylight_1440.png', false);

        // Conversational Hindi Toggle on /dashboard (Dark)
        await goto(baseUrl + '/dashboard', 1650);
        await evalJs(`
            document.documentElement.setAttribute('data-cnm-theme', 'dark');
            const hiBtn = document.querySelector('[data-cnm-lang-btn="hi"]');
            if (hiBtn) hiBtn.click();
        `);
        await new Promise(r => setTimeout(r, 1000));
        const hindiCheck = await evalJs(`(() => {
            const text = document.body.innerText || '';
            const hasDevanagari = /[\u0900-\u097F]/.test(text);
            const svgs = Array.from(document.querySelectorAll('#cnmGamifiedOverviewCharts [data-cnm-chart] svg'));
            const validSvgs = svgs.filter(s => { const r = s.getBoundingClientRect(); return r.width > 20 && r.height > 12; }).length;
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            return { hasDevanagari, total: svgs.length, validSvgs, overflow };
        })()`);
        assert(
            hindiCheck.hasDevanagari && hindiCheck.validSvgs === hindiCheck.total && hindiCheck.total >= 4 && hindiCheck.overflow <= 2,
            `Hindi toggle translates /dashboard cleanly with ${hindiCheck.validSvgs}/${hindiCheck.total} SVGs intact & 0px overflow (${hindiCheck.overflow}px)`
        );
        await scrollToSelector('#cnmGamifiedCockpitHud');
        await captureShot('gv_extra_overview_hindi_1440.png', false);

        // Restore English before Simple Mode & Mobile checks
        await evalJs(`const enBtn = document.querySelector('[data-cnm-lang-btn="en"]'); if (enBtn) enBtn.click();`);
        await new Promise(r => setTimeout(r, 700));

        // 4. SIMPLE MODE ZERO-LEAK AUDIT across all 8 non-arena student routes!
        await evalJs(`const btn = document.querySelector('[data-cnm-mode-btn="simple"]'); if (btn) btn.click();`);
        await new Promise(r => setTimeout(r, 950));

        const simpleRoutes = [
            { path: '/dashboard', label: 'Simple /dashboard' },
            { path: '/dashboard/rewire/logs?tab=ledger', label: 'Simple /dashboard/rewire/logs' },
            { path: '/dashboard/rewire', label: 'Simple /dashboard/rewire' },
            { path: '/dashboard/rise', label: 'Simple /dashboard/rise' },
            { path: '/dashboard/courses', label: 'Simple /dashboard/courses' },
            { path: '/dashboard/reinforce', label: 'Simple /dashboard/reinforce' },
            { path: '/dashboard/refocus/focus-blocks', label: 'Simple /dashboard/refocus/focus-blocks' },
            { path: '/dashboard/refocus/rank-snapshot', label: 'Simple /dashboard/refocus/rank-snapshot' }
        ];

        for (let i = 0; i < simpleRoutes.length; i++) {
            const sr = simpleRoutes[i];
            if (i > 0) {
                await goto(baseUrl + sr.path, 1500);
            }
            const leakRes = await evalJs(`(() => {
                const mode = document.documentElement.getAttribute('data-cnm-mode');
                const gamifiedEls = Array.from(document.querySelectorAll('.cnm-gamified-only'));
                const leakedGamified = gamifiedEls.filter(el => getComputedStyle(el).display !== 'none').map(el => el.id || el.className);
                const chartEls = Array.from(document.querySelectorAll('[data-cnm-chart]'));
                const leakedCharts = chartEls.filter(el => {
                    const r = el.getBoundingClientRect();
                    return r.width > 0 || r.height > 0;
                }).map(el => el.getAttribute('data-cnm-chart'));
                const overflow = document.documentElement.scrollWidth - window.innerWidth;
                return {
                    mode,
                    gamifiedCount: gamifiedEls.length,
                    leakedGamified,
                    chartCount: chartEls.length,
                    leakedCharts,
                    overflow
                };
            })()`);

            assert(
                leakRes.mode === 'simple' && leakRes.leakedGamified.length === 0 && leakRes.leakedCharts.length === 0,
                `[${sr.label}] Simple Mode hides 100% of ${leakRes.gamifiedCount} .cnm-gamified-only & ${leakRes.chartCount} chart containers (leakedGamified=${JSON.stringify(leakRes.leakedGamified)}, leakedCharts=${JSON.stringify(leakRes.leakedCharts)})`
            );
            assert(leakRes.overflow <= 2, `[${sr.label}] Zero horizontal overflow in Simple Mode (${leakRes.overflow}px)`);
            if (i === 0) {
                await captureShot('gv_extra_overview_simple_1440.png', false);
            }
        }

        // 5. Switch back to Gamified Mode & test Mobile 390px and 320px across key screens
        await goto(baseUrl + '/dashboard', 1500);
        await evalJs(`const btn = document.querySelector('[data-cnm-mode-btn="gamified"]'); if (btn) btn.click();`);
        await new Promise(r => setTimeout(r, 950));

        const mobileRoutes = [
            '/dashboard',
            '/dashboard/arena',
            '/dashboard/rewire/logs?tab=ledger',
            '/dashboard/rise',
            '/dashboard/refocus/rank-snapshot'
        ];

        for (const vp of [{ w: 390, h: 844 }, { w: 320, h: 700 }]) {
            await setViewport(vp.w, vp.h);
            for (const mPath of mobileRoutes) {
                await goto(baseUrl + mPath, 1550);
                const mCheck = await evalJs(`(() => {
                    const overflow = document.documentElement.scrollWidth - window.innerWidth;
                    const svgs = Array.from(document.querySelectorAll('[data-cnm-chart] svg'));
                    const visibleValid = svgs.filter(s => {
                        const r = s.getBoundingClientRect();
                        return r.width > 20 && r.height > 10;
                    }).length;
                    return { overflow, total: svgs.length, visibleValid };
                })()`);
                assert(
                    mCheck.overflow <= 2,
                    `[Mobile ${vp.w}px ${mPath}] Zero horizontal overflow (overflow=${mCheck.overflow}px)`
                );
                assert(
                    mCheck.visibleValid >= 2,
                    `[Mobile ${vp.w}px ${mPath}] Rendered ${mCheck.visibleValid} visible non-zero SVG charts`
                );
                if (vp.w === 390 && mPath === '/dashboard') {
                    await scrollToSelector('#cnmGamifiedOverviewCharts');
                    await captureShot('gv_08_overview_mobile_390.png', true);
                }
            }
        }

        // 6. Final JS & Asset Error Checks
        assert(failedAssets.length === 0, `Zero HTTP 4xx/5xx failures loading cnm-gamified-charts assets (${failedAssets.join('; ')})`);
        assert(consoleErrors.length === 0, `Zero uncaught JS runtime exceptions across all screens (${consoleErrors.join('; ')})`);

        console.log(`\nGAMIFIED VISUALS BROWSER E2E SUMMARY: ${passCount} passed, ${failures.length} failed.`);
        if (failures.length > 0) {
            process.exitCode = 1;
        }
    } finally {
        cleanup();
    }
})().catch(err => {
    console.error(err.message || err);
    process.exit(1);
});
