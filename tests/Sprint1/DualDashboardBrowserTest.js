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

    if (!username || !password) {
        console.error('Missing CNM_TEST_USER / CNM_TEST_PASS env vars.');
        process.exit(1);
    }

    let passCount = 0;
    function assert(cond, msg) {
        if (!cond) {
            throw new Error('Browser Assertion Failed: ' + msg);
        }
        passCount++;
        console.log('  [PASS] ' + msg);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_dual_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9311;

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
    const deadline = Date.now() + 10000;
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

    await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
    ws.onmessage = (ev) => {
        const msg = JSON.parse(ev.data);
        if (msg.method === 'Runtime.exceptionThrown') {
            consoleErrors.push(msg.params.exceptionDetails?.text || 'Uncaught exception');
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
        await new Promise(r => setTimeout(r, 250));
    }

    async function goto(url) {
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 1700));
    }

    async function screenshot(name) {
        if (!shotDir) return;
        const r = await send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(shotDir, name), Buffer.from(r.data, 'base64'));
    }

    try {
        await send('Page.enable');
        await send('Runtime.enable');
        await setViewport(1440, 900);

        // 1. Login via /login
        await goto(baseUrl + '/login');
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
        assert(loggedIn === 'submitted', 'Submitted student login form on /login');
        await new Promise(r => setTimeout(r, 2400));

        // 2. Verify Simple Mode on /dashboard (1440px Dark)
        await goto(baseUrl + '/dashboard');
        const simpleCheck = await evalJs(`(() => {
            const mode = document.documentElement.getAttribute('data-cnm-mode');
            const simpleHero = document.getElementById('cnmSimpleStudyDeskHero');
            const gamifiedHud = document.getElementById('cnmGamifiedCockpitHud');
            const audioDeck = document.getElementById('cnmAudioMiniDeck');
            const navLearn = document.querySelector('[data-cnm-lex="nav.learn"]');
            const navRewire = document.querySelector('[data-cnm-lex="nav.rewire"]');
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            return {
                mode,
                simpleHeroVisible: simpleHero ? getComputedStyle(simpleHero).display !== 'none' : false,
                gamifiedHudHidden: gamifiedHud ? getComputedStyle(gamifiedHud).display === 'none' : true,
                audioDeckHidden: audioDeck ? getComputedStyle(audioDeck).display === 'none' : true,
                navLearnText: navLearn ? navLearn.textContent.trim() : '',
                navRewireText: navRewire ? navRewire.textContent.trim() : '',
                overflow
            };
        })()`);
        assert(simpleCheck.mode === 'simple', 'Initial dashboard loads cleanly in Simple Mode');
        assert(simpleCheck.simpleHeroVisible, 'Simple Study Desk hero banner & quick actions are visible');
        assert(simpleCheck.gamifiedHudHidden && simpleCheck.audioDeckHidden, 'Gamified HUD & Audio Deck are cleanly hidden in Simple Mode');
        assert(simpleCheck.navLearnText === 'Learn' && simpleCheck.navRewireText === 'Mistake Log & Habits', 'Simple Mode sidebar shows everyday student language');
        assert(simpleCheck.overflow <= 2, 'Zero horizontal overflow in Simple Mode 1440px (overflow=' + simpleCheck.overflow + ')');
        await screenshot('15_dual_simple_dark_1440.png');

        // 3. Instant 1-Click Switch to Gamified Mode on /dashboard
        await evalJs(`document.querySelector('[data-cnm-mode-btn="gamified"]').click()`);
        await new Promise(r => setTimeout(r, 900));
        const gamifiedCheck = await evalJs(`(() => {
            const mode = document.documentElement.getAttribute('data-cnm-mode');
            const simpleHero = document.getElementById('cnmSimpleStudyDeskHero');
            const gamifiedHud = document.getElementById('cnmGamifiedCockpitHud');
            const audioDeck = document.getElementById('cnmAudioMiniDeck');
            const navLearn = document.querySelector('[data-cnm-lex="nav.learn"]');
            const navRewire = document.querySelector('[data-cnm-lex="nav.rewire"]');
            const navArena = document.querySelector('.cnm-arena-nav-item');
            const track = window.CNM_AUDIO ? window.CNM_AUDIO.getEffectiveTrack() : '';
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            return {
                mode,
                simpleHeroHidden: simpleHero ? getComputedStyle(simpleHero).display === 'none' : true,
                gamifiedHudVisible: gamifiedHud ? getComputedStyle(gamifiedHud).display !== 'none' : false,
                audioDeckVisible: audioDeck ? getComputedStyle(audioDeck).display !== 'none' : false,
                navLearnText: navLearn ? navLearn.textContent.trim() : '',
                navRewireText: navRewire ? navRewire.textContent.trim() : '',
                navArenaVisible: navArena ? getComputedStyle(navArena).display !== 'none' : false,
                track,
                overflow
            };
        })()`);
        assert(gamifiedCheck.mode === 'gamified', '1-click switcher updates instantly to Gamified Rank Arena Mode');
        assert(gamifiedCheck.simpleHeroHidden && gamifiedCheck.gamifiedHudVisible, 'Gamified Rank HUD & Subject Power OVR replace Simple Study Desk');
        assert(gamifiedCheck.audioDeckVisible && gamifiedCheck.track === 'lofi', 'Adaptive Audio Mini-Deck appears and selects Velvet Lo-Fi Pulse for Command Center');
        assert(gamifiedCheck.navLearnText === 'Concept Forge' && gamifiedCheck.navRewireText === 'Operator Lab' && gamifiedCheck.navArenaVisible, 'Sidebar transforms live into Gamified labels + Rank Arena & Leagues');
        assert(gamifiedCheck.overflow <= 2, 'Zero horizontal overflow in Gamified Mode 1440px (overflow=' + gamifiedCheck.overflow + ')');
        await screenshot('16_dual_gamified_dark_1440.png');

        // 4. Mistake Log <-> Bug Tracker live transformation on /dashboard/rewire/logs?tab=ledger
        await goto(baseUrl + '/dashboard/rewire/logs?tab=ledger');
        const bugTrackerCheck = await evalJs(`(() => {
            const mode = document.documentElement.getAttribute('data-cnm-mode');
            const title = (document.querySelector('[data-cnm-lex="rewire.ledger.title"]') || {}).textContent || '';
            const tab = (document.querySelector('[data-cnm-lex="rewire.logs.tab_ledger"]') || {}).textContent || '';
            const btn = (document.querySelector('[data-cnm-lex="rewire.ledger.add_btn"]') || {}).textContent || '';
            const track = window.CNM_AUDIO ? window.CNM_AUDIO.getEffectiveTrack() : '';
            const url = window.location.href;
            return { mode, title: title.trim(), tab: tab.trim(), btn: btn.trim(), track, url };
        })()`);
        assert(bugTrackerCheck.title === 'Bug Tracker' && bugTrackerCheck.tab === 'Bug Tracker', 'Gamified Mode transforms Learning Ledger into Bug Tracker');
        assert(bugTrackerCheck.btn === 'Log Bug (+20 XP)', 'Gamified Bug Tracker submit button shows +20 XP reward');
        assert(bugTrackerCheck.track === 'ambient', 'Adaptive Audio Engine auto-matches Analytical Ambient on Bug Tracker');
        await screenshot('17_dual_bug_tracker_gamified_1440.png');

        // Toggle live to Simple Mode on the exact same page!
        await evalJs(`document.querySelector('[data-cnm-mode-btn="simple"]').click()`);
        await new Promise(r => setTimeout(r, 700));
        const mistakeLogCheck = await evalJs(`(() => {
            const title = (document.querySelector('[data-cnm-lex="rewire.ledger.title"]') || {}).textContent || '';
            const tab = (document.querySelector('[data-cnm-lex="rewire.logs.tab_ledger"]') || {}).textContent || '';
            const btn = (document.querySelector('[data-cnm-lex="rewire.ledger.add_btn"]') || {}).textContent || '';
            const playing = window.CNM_AUDIO ? window.CNM_AUDIO.isPlaying() : false;
            return { title: title.trim(), tab: tab.trim(), btn: btn.trim(), playing };
        })()`);
        assert(mistakeLogCheck.title === 'Mistake Log' && mistakeLogCheck.tab === 'Mistake Log' && mistakeLogCheck.btn === 'Save Mistake', 'Switching live to Simple Mode turns Bug Tracker back into everyday Mistake Log');
        assert(!mistakeLogCheck.playing, 'Switching to Simple Mode cleanly stops Gamified background audio');
        await screenshot('18_dual_mistake_log_simple_1440.png');

        // Switch back to Gamified Mode and visit /dashboard/arena
        await evalJs(`document.querySelector('[data-cnm-mode-btn="gamified"]').click()`);
        await new Promise(r => setTimeout(r, 900));
        await goto(baseUrl + '/dashboard/arena');

        const arenaCheck = await evalJs(`(() => {
            const root = document.getElementById('cnmRankArenaRoot');
            const heading = (document.getElementById('cnmArenaBoardHeading') || {}).textContent || '';
            const tabs = document.querySelectorAll('[data-arena-board]').length;
            const quests = document.querySelectorAll('.cnm-quest-row').length;
            const badges = document.querySelectorAll('.cnm-badge-tile').length;
            const overflow = document.documentElement.scrollWidth - window.innerWidth;
            return { exists: !!root, heading: heading.trim(), tabs, quests, badges, overflow };
        })()`);
        assert(arenaCheck.exists && arenaCheck.tabs === 4, 'Rank Arena renders with all 4 leaderboard tabs');
        assert(arenaCheck.quests >= 6 && arenaCheck.badges >= 10, 'Rank Arena renders Daily/Weekly Quests & 10 SVG Trophy Badges');
        assert(arenaCheck.overflow <= 2, 'Zero horizontal overflow on /dashboard/arena 1440px (overflow=' + arenaCheck.overflow + ')');
        await screenshot('19_dual_arena_gamified_dark_1440.png');

        // Daylight Light Mode screenshot on /dashboard/arena
        await evalJs(`document.documentElement.setAttribute('data-cnm-theme', 'light')`);
        await new Promise(r => setTimeout(r, 350));
        await screenshot('20_dual_arena_daylight_1440.png');

        // Conversational Hindi Toggle on /dashboard/arena
        await evalJs(`document.documentElement.setAttribute('data-cnm-theme', 'dark'); const hiBtn = document.querySelector('[data-cnm-lang-btn="hi"]'); if (hiBtn) hiBtn.click();`);
        await new Promise(r => setTimeout(r, 800));
        const hindiArenaText = await evalJs(`document.body.innerText || ''`);
        assert(hindiArenaText.includes('साप्ताहिक लीग') || hindiArenaText.includes('रैंक एरीना'), 'Hindi toggle translates Gamified Rank Arena into conversational Devanagari Hindi');
        await screenshot('21_dual_arena_hindi_1440.png');

        // Restore English & test Mobile 390px and 320px responsiveness (0px horizontal overflow!)
        await evalJs(`const enBtn = document.querySelector('[data-cnm-lang-btn="en"]'); if (enBtn) enBtn.click();`);
        await new Promise(r => setTimeout(r, 500));
        await setViewport(390, 844);
        await goto(baseUrl + '/dashboard');
        const mob390Overflow = await evalJs(`document.documentElement.scrollWidth - window.innerWidth`);
        assert(mob390Overflow <= 2, 'Zero horizontal overflow in Gamified Mobile 390px (overflow=' + mob390Overflow + ')');
        await screenshot('22_dual_gamified_mobile_390.png');

        await setViewport(320, 700);
        const mob320Overflow = await evalJs(`document.documentElement.scrollWidth - window.innerWidth`);
        assert(mob320Overflow <= 2, 'Zero horizontal overflow in Gamified Mobile 320px (overflow=' + mob320Overflow + ')');

        assert(consoleErrors.length === 0, 'Zero uncaught JavaScript runtime exceptions across all screens (' + consoleErrors.join('; ') + ')');
        console.log(`\nBROWSER E2E SUMMARY: ${passCount} passed, 0 failed.`);
    } finally {
        cleanup();
    }
})().catch(err => {
    console.error(err.message || err);
    process.exit(1);
});
