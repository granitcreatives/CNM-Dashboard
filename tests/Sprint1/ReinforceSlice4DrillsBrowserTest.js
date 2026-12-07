const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    const opt = {
        siteUrl: 'http://cnm-student-dashboard.local',
        studentCookie: '', unentitledCookie: '', parentCookie: '',
        studentId: '', lessonId: '',
        evidenceDir: path.resolve(__dirname, '../../founder_evidence/reinforce_slice4'),
    };
    const map = {
        '--site-url': 'siteUrl', '--student-cookie': 'studentCookie', '--unentitled-cookie': 'unentitledCookie',
        '--parent-cookie': 'parentCookie', '--student-id': 'studentId', '--lesson-id': 'lessonId', '--evidence-dir': 'evidenceDir',
    };
    for (let i = 0; i < args.length; i++) {
        if (map[args[i]]) opt[map[args[i]]] = args[++i];
    }
    const siteUrl = opt.siteUrl;
    fs.mkdirSync(opt.evidenceDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(cond, message) {
        if (!cond) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rf4_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9314;
    const chrome = spawn(chromePath, [
        '--headless=new', `--remote-debugging-port=${cdpPort}`, `--user-data-dir=${tempProfileDir}`,
        '--no-first-run', '--no-default-browser-check', '--disable-gpu', '--no-sandbox', 'about:blank',
    ], { stdio: 'ignore', windowsHide: true });

    let closed = false;
    function cleanup() {
        if (closed) return;
        closed = true;
        try {
            if (process.platform === 'win32' && chrome.pid) execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore', timeout: 5000 });
            else chrome.kill('SIGKILL');
        } catch (e) {}
        try { fs.rmSync(tempProfileDir, { recursive: true, force: true }); } catch (e) {}
    }
    const hardTimeout = setTimeout(() => { console.error('FATAL: Slice 4 browser test timed out after 170s'); cleanup(); process.exit(124); }, 170000);
    hardTimeout.unref();
    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    await sleep(1200);

    async function createCdpTab(cookieToSet) {
        let target = null;
        const deadline = Date.now() + 10000;
        while (Date.now() < deadline && !target) {
            try {
                target = await new Promise((resolve, reject) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT', timeout: 2000 }, res => {
                        let body = '';
                        res.on('data', c => body += c);
                        res.on('end', () => { try { resolve(JSON.parse(body)); } catch (e) { reject(e); } });
                    });
                    req.on('error', reject);
                    req.end();
                });
            } catch (e) { await sleep(200); }
        }
        if (!target || !target.webSocketDebuggerUrl) throw new Error('Failed to create CDP tab');
        const ws = new WebSocket(target.webSocketDebuggerUrl);
        let seq = 1;
        const callbacks = new Map();
        const consoleErrors = [];
        await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.method === 'Runtime.consoleAPICalled' && msg.params && msg.params.type === 'error') {
                consoleErrors.push((msg.params.args || []).map(a => a.value || a.description || '').join(' '));
            }
            if (msg.method === 'Runtime.exceptionThrown' && msg.params && msg.params.exceptionDetails) {
                consoleErrors.push(msg.params.exceptionDetails.text + ' ' + (msg.params.exceptionDetails.exception?.description || ''));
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
                const id = seq++;
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }
        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');
        if (cookieToSet) {
            const eq = cookieToSet.indexOf('=');
            await send('Network.setCookie', {
                name: cookieToSet.substring(0, eq).trim(), value: cookieToSet.substring(eq + 1).trim(),
                domain: 'cnm-student-dashboard.local', path: '/', httpOnly: true,
            });
        }
        return { ws, send, targetId: target.id, consoleErrors };
    }
    async function closeTab(t) {
        if (!t) return;
        try {
            await new Promise((resolve) => {
                const req = http.request(`http://127.0.0.1:${cdpPort}/json/close/${t.targetId}`, { method: 'GET', timeout: 2000 }, () => resolve());
                req.on('error', () => resolve());
                req.end();
            });
        } catch (e) {}
        try { t.ws.close(); } catch (e) {}
    }
    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
    }
    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (res.exceptionDetails) throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        return res.result ? res.result.value : undefined;
    }
    async function navigate(tab, url) {
        await tab.send('Page.navigate', { url });
        await sleep(700);
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            if (await evaluate(tab, 'document.readyState === "complete" && location.href !== "about:blank"') === true) break;
            await sleep(120);
        }
        await sleep(500);
    }
    async function waitFor(tab, expression, timeoutMs = 8000) {
        const deadline = Date.now() + timeoutMs;
        while (Date.now() < deadline) {
            if (await evaluate(tab, expression)) return true;
            await sleep(150);
        }
        return false;
    }
    async function shot(tab, name) {
        const data = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(opt.evidenceDir, name), Buffer.from(data.data, 'base64'));
        console.log(`  [SCREENSHOT] Saved ${name}`);
    }
    const noOverflow = `document.documentElement.scrollWidth <= document.documentElement.clientWidth`;
    const heroClear = `(() => { const h = document.querySelector('.cnm-reinforce-hero'); const n = document.querySelector('.cnm-drill-section, .cnm-drill-run, .cnm-drill-results, .cnm-reinforce-stats-bar, .cnm-reinforce-unentitled-card'); if (!h || !n) return false; return h.getBoundingClientRect().bottom <= n.getBoundingClientRect().top + 1; })()`;
    const activeNav = (nav) => `(() => { const a = document.querySelectorAll('.cnm-sidebar .cnm-nav-item.active, #cnmSidebar .cnm-nav-item.active'); return a.length === 1 && !!document.querySelector('.cnm-nav-item.active[data-nav="${nav}"]'); })()`;
    const minTouch = `(() => { const els = Array.from(document.querySelectorAll('#cnmReinforceDrills .cnm-btn, #cnmReinforceDrills .cnm-drill-choice, #cnmReinforceQueue .cnm-btn')).filter(e => e.offsetParent !== null); return els.every(e => { const r = e.getBoundingClientRect(); return r.height >= 43.5 && r.width >= 43.5; }); })()`;

    try {
        // ---------------- Journey 1: Hub ----------------
        console.log('\n--- Journey 1: Drills Hub (Entitled Student) ---');
        const tabA = await createCdpTab(opt.studentCookie);
        await setViewport(tabA, 1440, 900, false);
        await navigate(tabA, `${siteUrl}/dashboard/reinforce/drills`);
        assertBrowser(await evaluate(tabA, `!!document.getElementById('cnmReinforceDrills')`), 'Drills hub root (#cnmReinforceDrills) exists');
        assertBrowser(await evaluate(tabA, activeNav('drills')), 'Single active sidebar item on Drills is "drills"');
        assertBrowser(await evaluate(tabA, heroClear), 'Hub hero does not overlap the next section');
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on Hub (1440x900)');
        const styles = await evaluate(tabA, `(() => { const c = document.querySelector('.cnm-drill-card'); const s = document.querySelector('.cnm-sidebar, #cnmSidebar'); return { card: c ? getComputedStyle(c).backgroundColor : '', rail: s ? getComputedStyle(s).backgroundColor : '', font: getComputedStyle(document.body).fontFamily }; })()`);
        assertBrowser(styles.card === 'rgb(17, 26, 43)', 'Drill cards use #111A2B surface');
        assertBrowser(/Inter/i.test(styles.font), 'Inter font family in use');
        assertBrowser(await evaluate(tabA, minTouch), 'Hub controls meet >= 44x44px touch targets');
        const startSel = `.cnm-drill-start[data-type="sectional"][data-lesson-id="${opt.lessonId}"]`;
        const startExists = await evaluate(tabA, `!!document.querySelector('${startSel}')`);
        assertBrowser(startExists, 'Sectional start control is rendered for the drill-ready set');
        await shot(tabA, '01_drills_hub_desktop_1440.png');

        // ---------------- Journey 2: Run drill ----------------
        console.log('\n--- Journey 2: Server-Timed Drill, Reload & Cross-Tab Recovery ---');
        await evaluate(tabA, `document.querySelector('${startSel}').click()`);
        assertBrowser(await waitFor(tabA, `!!document.getElementById('cnmDrillRun')`, 12000), 'Starting a drill opens the running drill view');
        const t0 = await evaluate(tabA, `(() => { const t = document.getElementById('cnm-drill-timer').textContent; const p = t.split(':'); return parseInt(p[0],10)*60 + parseInt(p[1],10); })()`);
        assertBrowser(t0 > 0 && t0 <= 300, `Timer is rendered from server remaining time (${t0}s)`);
        assertBrowser(await evaluate(tabA, `document.querySelectorAll('.cnm-drill-q').length === 2`), 'Two safe questions are rendered');
        assertBrowser(await evaluate(tabA, `!document.getElementById('cnmDrillRun').innerText.includes('RF4BSECRET') && !document.getElementById('cnmDrillForm').innerHTML.includes('correct_choice_id')`), 'Running drill page never exposes the answer key');
        assertBrowser(await evaluate(tabA, heroClear), 'Run hero does not overlap the drill panel');
        const runUrl = await evaluate(tabA, 'location.href');

        // answer Q1 and check persistence across reload
        await evaluate(tabA, `document.querySelectorAll('.cnm-drill-q')[0].querySelector('input[value="C"]').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnm-drill-save-state').textContent.trim() === 'Saved'`), 'Answer is saved to the server');
        await sleep(1500);
        await navigate(tabA, runUrl);
        assertBrowser(await evaluate(tabA, `document.querySelectorAll('.cnm-drill-q')[0].querySelector('input[value="C"]').checked`), 'Reload restores the saved answer from the server');
        const t1 = await evaluate(tabA, `(() => { const t = document.getElementById('cnm-drill-timer').textContent; const p = t.split(':'); return parseInt(p[0],10)*60 + parseInt(p[1],10); })()`);
        assertBrowser(t1 <= t0 && t1 > 0, `Reload does not reset the server clock (${t0}s -> ${t1}s)`);

        // cross-tab: tab B changes Q1; tab A answering afterwards must hit the stale banner
        const tabB = await createCdpTab(opt.studentCookie);
        await setViewport(tabB, 1440, 900, false);
        await navigate(tabB, runUrl);
        assertBrowser(await evaluate(tabB, `document.querySelectorAll('.cnm-drill-q')[0].querySelector('input[value="C"]').checked`), 'Second tab sees the same saved answer');
        await evaluate(tabB, `document.querySelectorAll('.cnm-drill-q')[0].querySelector('input[value="B"]').click()`);
        assertBrowser(await waitFor(tabB, `document.getElementById('cnm-drill-save-state').textContent.trim() === 'Saved'`), 'Second tab saves a newer answer');
        await evaluate(tabA, `document.querySelectorAll('.cnm-drill-q')[1].querySelector('input[value="A"]').click()`);
        assertBrowser(await waitFor(tabA, `!document.getElementById('cnm-drill-stale').classList.contains('cnm-drill-hidden')`), 'Stale tab shows the cross-tab conflict banner (409 stale_drill)');
        await evaluate(tabA, `document.getElementById('cnm-drill-reload').click()`);
        await sleep(1500);
        assertBrowser(await waitFor(tabA, `document.readyState === 'complete' && !!document.getElementById('cnmDrillRun')`), 'Reload latest returns to the live drill');
        assertBrowser(await evaluate(tabA, `document.querySelectorAll('.cnm-drill-q')[0].querySelector('input[value="B"]').checked`), 'Reloaded tab now reflects the newer answer from the other tab');
        assertBrowser(tabB.consoleErrors.length === 0, `Zero console errors in second tab (found ${tabB.consoleErrors.length})`);
        await closeTab(tabB);

        // responsive
        await setViewport(tabA, 390, 844, true);
        await sleep(400);
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on running drill (390x844)');
        assertBrowser(await evaluate(tabA, minTouch), 'Drill choices and controls meet >= 44x44px on mobile');
        const drawer = await evaluate(tabA, `(() => { const btn = document.querySelector('#cnm-btn-menu-toggle, #cnmBtnMenuToggle, [data-action="toggle-sidebar"], .cnm-mobile-menu-btn, button[aria-controls="cnmSidebar"]'); if (btn) btn.click(); const s = document.querySelector('.cnm-sidebar, #cnmSidebar'); return s ? (s.classList.contains('is-open') || s.classList.contains('sidebar-open') || document.body.classList.contains('menu-open')) : false; })()`);
        assertBrowser(drawer, 'Mobile menu drawer opens');
        const drawerClosed = await evaluate(tabA, `(() => { document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); const s = document.querySelector('.cnm-sidebar, #cnmSidebar'); return !(s && (s.classList.contains('is-open') || s.classList.contains('sidebar-open') || document.body.classList.contains('menu-open'))); })()`);
        assertBrowser(drawerClosed, 'Escape closes the mobile drawer');
        await shot(tabA, '02_drill_run_mobile_390.png');
        await setViewport(tabA, 320, 600, true);
        await sleep(400);
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on running drill (320px)');
        await shot(tabA, '03_drill_run_compact_320.png');
        await setViewport(tabA, 1440, 900, false);
        await sleep(300);
        await evaluate(tabA, `document.querySelectorAll('.cnm-drill-q')[1].querySelector('input[value="A"]').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnm-drill-save-state').textContent.trim() === 'Saved'`), 'Second answer saved after resync');
        await shot(tabA, '04_drill_run_desktop_1440.png');

        // ---------------- Journey 3: Submit, immutable results, assisted feedback ----------------
        console.log('\n--- Journey 3: Results, Assisted Feedback & Mistake Queue ---');
        await evaluate(tabA, `document.getElementById('cnm-drill-submit').click()`);
        assertBrowser(await waitFor(tabA, `!!document.getElementById('cnm-drill-results')`, 12000), 'Submit shows the locked results view');
        const scoreBefore = await evaluate(tabA, `document.getElementById('cnm-drill-score').textContent.replace(/\\s+/g,' ').trim()`);
        assertBrowser(/-2\s*\/\s*8/.test(scoreBefore), `Marking +4/-1/0 produced ${scoreBefore}`);
        assertBrowser(await evaluate(tabA, `!!document.getElementById('cnm-drill-lock-note')`), 'Original-attempt lock note is shown');
        assertBrowser(await evaluate(tabA, `document.getElementById('cnm-drill-feedback').classList.contains('cnm-drill-hidden') && !document.body.innerHTML.includes('RF4BSECRET')`), 'Answers and explanations stay hidden until assisted feedback is opened');
        await evaluate(tabA, `document.getElementById('cnm-drill-open-feedback').click()`);
        assertBrowser(await waitFor(tabA, `!document.getElementById('cnm-drill-feedback').classList.contains('cnm-drill-hidden') && document.getElementById('cnm-drill-feedback').textContent.includes('RF4BSECRET')`), 'Assisted feedback reveals correct answers and explanations on request');
        assertBrowser(await evaluate(tabA, `document.getElementById('cnm-drill-feedback').textContent.includes('NOT COUNTED AS INDEPENDENT')`), 'Assisted feedback is clearly labelled as not independent');
        const scoreAfter = await evaluate(tabA, `document.getElementById('cnm-drill-score').textContent.replace(/\\s+/g,' ').trim()`);
        assertBrowser(scoreAfter === scoreBefore, 'Original score is unchanged after viewing assisted feedback');
        assertBrowser(await evaluate(tabA, `document.getElementById('cnm-drill-refocus-note').textContent.includes('never automatically')`), 'REFOCUS note states missions are never auto-completed');
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on results (1440x900)');
        assertBrowser(await evaluate(tabA, minTouch), 'Result controls meet >= 44x44px');
        await shot(tabA, '05_drill_results_feedback_desktop_1440.png');
        assertBrowser(tabA.consoleErrors.length === 0, `Zero console errors in drill tab (found ${tabA.consoleErrors.length})`);

        await navigate(tabA, `${siteUrl}/dashboard/reinforce/reassessments`);
        assertBrowser(await evaluate(tabA, `!!document.getElementById('cnmReinforceQueue')`), 'Mistake queue root (#cnmReinforceQueue) exists');
        assertBrowser(await evaluate(tabA, activeNav('reassessments')), 'Single active sidebar item on Queue is "reassessments"');
        assertBrowser(await evaluate(tabA, `document.querySelectorAll('.cnm-queue-item').length === 2`), 'Both drill mistakes are queued');
        assertBrowser(await evaluate(tabA, `document.querySelector('#cnm-queue-refocus-link').getAttribute('href').includes('/dashboard/refocus')`), 'Queue links to REFOCUS');
        assertBrowser(await evaluate(tabA, `document.querySelectorAll('.cnm-queue-choice').length === 0 && document.querySelectorAll('.cnm-queue-not-due').length === 2`), 'New mistakes open on their due date (no premature retry controls)');
        assertBrowser(await evaluate(tabA, `!document.body.innerHTML.includes('RF4BSECRET') && !document.body.innerHTML.includes('correct_choice_id')`), 'Queue never exposes answers');
        assertBrowser(await evaluate(tabA, heroClear), 'Queue hero does not overlap the stats bar');
        await setViewport(tabA, 390, 844, true);
        await sleep(400);
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on Queue (390x844)');
        await setViewport(tabA, 320, 600, true);
        await sleep(400);
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on Queue (320px)');
        await shot(tabA, '06_queue_compact_320.png');
        assertBrowser(tabA.consoleErrors.length === 0, `Zero console errors across drill and queue pages (found ${tabA.consoleErrors.length})`);
        await closeTab(tabA);

        // ---------------- Journey 4: Unentitled + Parent ----------------
        console.log('\n--- Journey 4: Unentitled Gate & Parent Observer ---');
        const tabU = await createCdpTab(opt.unentitledCookie);
        await setViewport(tabU, 1440, 900, false);
        await navigate(tabU, `${siteUrl}/dashboard/reinforce/drills`);
        assertBrowser(await evaluate(tabU, `!!document.getElementById('cnm-drills-unentitled-card')`), 'Unentitled student gets an honest unentitled card on Drills');
        await navigate(tabU, `${siteUrl}/dashboard/reinforce/reassessments`);
        assertBrowser(await evaluate(tabU, `!!document.getElementById('cnm-queue-unentitled-card')`), 'Unentitled student gets an honest unentitled card on the Queue');
        await shot(tabU, '07_drills_unentitled_desktop_1440.png');
        await closeTab(tabU);

        if (opt.parentCookie) {
            const tabP = await createCdpTab(opt.parentCookie);
            await setViewport(tabP, 1440, 900, false);
            await navigate(tabP, `${siteUrl}/dashboard/reinforce/drills?student_id=${opt.studentId}`);
            assertBrowser(await evaluate(tabP, `!!document.getElementById('cnmParentNotice')`), 'Parent sees the read-only observer banner');
            assertBrowser(await evaluate(tabP, `document.querySelectorAll('.cnm-drill-start').length === 0 && !document.body.innerHTML.includes('RF4B question') && !document.body.innerHTML.includes('RF4BSECRET')`), 'Parent view has zero start controls and no question content');
            await navigate(tabP, `${siteUrl}/dashboard/reinforce/reassessments?student_id=${opt.studentId}`);
            assertBrowser(await evaluate(tabP, `document.querySelectorAll('.cnm-queue-item').length === 0 && !document.body.innerHTML.includes('RF4B question')`), 'Parent queue shows aggregate counts only');
            assertBrowser(tabP.consoleErrors.length === 0, `Zero console errors in parent tab (found ${tabP.consoleErrors.length})`);
            await closeTab(tabP);
        }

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
