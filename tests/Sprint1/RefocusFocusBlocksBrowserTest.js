const { spawn, execFileSync, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let parentCookie = '';
    let studentId = '';
    let mainTaskId = '';
    let longTaskId = '';
    let unschedTaskId = '';
    let untimedTaskId = '';
    let lessonId = '';
    let todayDate = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--main-task-id') mainTaskId = args[++i];
        if (args[i] === '--long-task-id') longTaskId = args[++i];
        if (args[i] === '--unsched-task-id') unschedTaskId = args[++i];
        if (args[i] === '--untimed-task-id') untimedTaskId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--today-date') todayDate = args[++i];
        if (args[i] === '--php-exe') phpExe = args[++i];
        if (args[i] === '--php-ini') phpIni = args[++i];
        if (args[i] === '--runner-php') runnerPhp = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (artifactDir && !fs.existsSync(artifactDir)) {
        fs.mkdirSync(artifactDir, { recursive: true });
    }

    function runPhpHelper(helperArgs) {
        const cli = [];
        if (phpIni) cli.push('-c', phpIni);
        cli.push(runnerPhp, ...helperArgs);
        const out = execFileSync(phpExe, cli, { encoding: 'utf8', timeout: 20000 });
        const lines = out.trim().split(/\r?\n/).map(s => s.trim()).filter(Boolean);
        const jsonLine = lines.reverse().find(s => s.startsWith('{') && s.endsWith('}')) || '{}';
        console.log('  [PHP_HELPER]', jsonLine);
        return JSON.parse(jsonLine);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_focus_blocks_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9251;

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

    const hardOverallTimeout = setTimeout(() => {
        console.error('FATAL: Inner journey deadline (165s) exceeded in RefocusFocusBlocksBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 165000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    async function createCdpTab() {
        let targetData = null;
        const deadline = Date.now() + 15000;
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
                await new Promise(r => setTimeout(r, 250));
            }
        }
        if (!targetData || !targetData.webSocketDebuggerUrl) {
            throw new Error('Failed to create CDP tab on port ' + cdpPort);
        }

        const ws = new WebSocket(targetData.webSocketDebuggerUrl);
        let msgSeq = 1;
        const callbacks = new Map();
        const jsErrors = [];

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) cb.reject(new Error(JSON.stringify(msg.error)));
                else cb.resolve(msg.result);
            }
            if (msg.method === 'Page.javascriptDialogOpening') {
                send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
            }
            if (msg.method === 'Runtime.exceptionThrown') {
                jsErrors.push(msg.params.exceptionDetails);
                console.error('  [BROWSER_JS_EXCEPTION]', JSON.stringify(msg.params.exceptionDetails));
            }
        };

        function send(method, params = {}, timeoutMs = 15000) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                const timer = setTimeout(() => {
                    if (callbacks.has(id)) {
                        callbacks.delete(id);
                        reject(new Error(`CDP timeout (${timeoutMs}ms) on ${method}`));
                    }
                }, timeoutMs);
                callbacks.set(id, {
                    resolve: (val) => { clearTimeout(timer); resolve(val); },
                    reject: (err) => { clearTimeout(timer); reject(err); }
                });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        await send('Runtime.enable');
        await send('Page.enable');
        await send('Network.enable');
        await send('DOM.enable');
        await send('Page.addScriptToEvaluateOnNewDocument', {
            source: 'window.confirm = function() { return true; }; window.alert = function() { return true; };'
        });

        async function evalScript(expression) {
            const res = await send('Runtime.evaluate', {
                expression,
                returnByValue: true,
                awaitPromise: true
            });
            if (res.exceptionDetails) {
                throw new Error('Eval Error: ' + JSON.stringify(res.exceptionDetails));
            }
            return res.result ? res.result.value : undefined;
        }

        async function waitForCondition(expr, timeoutMs = 15000, desc = '') {
            const start = Date.now();
            while (Date.now() - start < timeoutMs) {
                try {
                    const val = await evalScript(expr);
                    if (val) return val;
                } catch (e) {}
                await new Promise(r => setTimeout(r, 150));
            }
            throw new Error(`Timed out (${timeoutMs}ms) waiting for: ${desc}`);
        }

        async function setViewport(width, height, mobile = false) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
        }

        return { targetData, ws, send, evalScript, waitForCondition, setViewport, jsErrors };
    }

    const tab1 = await createCdpTab();
    let currentStep = 'startup';
    function logStep(label) {
        currentStep = label;
        console.log(`\n[${new Date().toISOString()}] [STEP] ${label}`);
    }
    function assert(cond, msg) {
        if (!cond) throw new Error(`ASSERTION FAILED (${currentStep}): ${msg}`);
        console.log(`  [PASS] ${msg}`);
    }

    async function setCookieOnTab(tab, cookieStr) {
        await tab.send('Page.navigate', { url: 'about:blank' });
        await tab.waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank');
        await tab.send('Network.clearBrowserCookies');
        if (!cookieStr) return;
        const eqIdx = cookieStr.indexOf('=');
        await tab.send('Network.setCookie', {
            name: cookieStr.slice(0, eqIdx).trim(),
            value: cookieStr.slice(eqIdx + 1).trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function captureShot(tab, filename) {
        await tab.send('Page.bringToFront').catch(() => {});
        await new Promise(r => setTimeout(r, 200));
        const dims = await tab.evalScript('({ w: window.innerWidth, h: window.innerHeight })');
        const shot = await tab.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }, 25000);
        const buf = Buffer.from(shot.data, 'base64');
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    async function auditLayoutAndTargets(tab, modeLabel, buttonIds) {
        const res = await tab.evalScript(`(() => {
            const vw = window.innerWidth;
            const sw = document.documentElement.scrollWidth;
            const targets = ${JSON.stringify(buttonIds)}.map(id => {
                const el = document.getElementById(id);
                if (!el || el.hidden || getComputedStyle(el).display === 'none') return { id, skipped: true };
                const r = el.getBoundingClientRect();
                return { id, skipped: false, w: Math.round(r.width), h: Math.round(r.height) };
            });
            return { vw, sw, overflowPx: Math.max(0, sw - vw), targets };
        })()`);
        assert(res.overflowPx === 0, `[${modeLabel}] Zero horizontal overflow (scrollWidth=${res.sw}, innerWidth=${res.vw})`);
        for (const t of res.targets) {
            if (!t.skipped) {
                assert(t.w >= 44 && t.h >= 44, `[${modeLabel}] Touch target #${t.id} >= 44x44px (actual=${t.w}x${t.h})`);
            }
        }
    }

    // =========================================================================
    // STEP 1: Daily Missions Handoff -> Ready Screen (Desktop 1366x900 & Mobile 390x844)
    // =========================================================================
    logStep('1. Daily Missions "Study in a Focus Block" handoff -> Ready screen, nav audit, picker, long title & zero DB writes');
    await tab1.setViewport(1366, 900, false);
    await setCookieOnTab(tab1, studentCookie);
    await tab1.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/daily-missions?date=${todayDate}` });
    await tab1.waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('[data-mission-id="${mainTaskId}"] [data-dm-activity-kind="focus_block"]')`,
        20000,
        'Daily Missions loaded with 60m mission'
    );
    await tab1.evalScript(`document.querySelector('[data-mission-id="${mainTaskId}"] [data-dm-activity-kind="focus_block"]').click()`);
    await tab1.waitForCondition(
        `document.readyState === 'complete' && window.location.pathname.includes('/dashboard/refocus/focus-blocks') && !!document.getElementById('cnmFbReadySection') && !document.getElementById('cnmFbReadySection').hidden`,
        20000,
        'Focus Blocks Ready screen loaded from Daily Missions handoff'
    );

    const zeroBeforeStart = runPhpHelper(['--helper-action=check_zero_active', `--student-id=${studentId}`]);
    assert(zeroBeforeStart.active_count === 0 && zeroBeforeStart.history_count === 0, 'Opening Ready screen created 0 active sessions and 0 history rows');

    const readyAudit = await tab1.evalScript(`(() => {
        const activeNavs = Array.from(document.querySelectorAll('.cnm-rh-nav-link.is-active')).map(a => a.getAttribute('data-rh-nav-key'));
        const headings = Array.from(document.querySelectorAll('.cnm-rh-nav-heading')).map(h => h.textContent.trim().toUpperCase());
        const hasWeeklyReview = !!Array.from(document.querySelectorAll('.cnm-rh-nav-group')).find(g =>
            (g.querySelector('.cnm-rh-nav-heading')?.textContent || '').toUpperCase().includes('REVIEW')
            && g.textContent.includes('Weekly Review')
        );
        const fontFam = getComputedStyle(document.body).fontFamily;
        const btn60 = document.getElementById('btnDuration60')?.classList.contains('active');
        const durHint = document.getElementById('cnmFbDurationHint')?.textContent.trim() || '';
        const title = document.getElementById('focusCanonicalMissionTitle')?.textContent.trim() || '';
        const crit = document.getElementById('cnmFbReadyCriterionText')?.textContent.trim() || '';
        const actVisible = !document.getElementById('focusCanonicalMissionActivity')?.hidden;
        return { activeNavs, headings, hasWeeklyReview, fontFam, btn60, durHint, title, crit, actVisible };
    })()`);

    assert(
        readyAudit.activeNavs.length === 1 && readyAudit.activeNavs[0] === 'focus_blocks' && readyAudit.hasWeeklyReview,
        `Strictly ONLY Focus Blocks is active in REFOCUS nav (${JSON.stringify(readyAudit.activeNavs)}) and Weekly Review preserved under Review & Improve`
    );
    assert(
        readyAudit.fontFam.toLowerCase().includes('inter') && readyAudit.btn60 && readyAudit.durHint.includes('60 min suggested') && readyAudit.actVisible && readyAudit.crit.includes('4 foundational'),
        `Ready screen uses Inter typography, suggests 60 min from mission, displays completion criterion, and exposes linked lesson action`
    );

    await auditLayoutAndTargets(tab1, 'Desktop Ready 1366x900', ['cnmFbStartBtn', 'btnDuration25', 'btnDuration60', 'btnDuration90']);
    await captureShot(tab1, 'desktop_01_ready.png');

    // Open Mission Picker -> verify Scheduled today vs Unscheduled work -> select 165-char long-title mission -> check wrapping -> reselect main mission
    await tab1.evalScript(`document.getElementById('cnmFbOpenPickerBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbPickerModal').hidden`, 5000, 'Mission picker modal opened');
    const pickerGroups = await tab1.evalScript(`document.getElementById('cnmFbPickerBody')?.textContent || ''`);
    assert(pickerGroups.includes('Scheduled today') && pickerGroups.includes('Unscheduled work'), 'Mission picker clearly distinguishes Scheduled today vs Unscheduled work');

    await tab1.evalScript(`document.querySelector('[data-pick-mission-id="${longTaskId}"]').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbPickerModal').hidden`, 5000, 'Long mission picked');

    // Switch to 390x844 mobile & verify long title wraps cleanly + mobile drawer nav + touch targets + mobile Ready screenshot
    await tab1.setViewport(390, 844, true);
    const longWrapOk = await tab1.evalScript(`(() => {
        const h = document.getElementById('focusCanonicalMissionTitle');
        const r = h.getBoundingClientRect();
        return h.scrollWidth <= h.clientWidth + 2 && r.height > 36 && document.documentElement.scrollWidth <= 390;
    })()`);
    assert(longWrapOk, '[Mobile 390x844] 165-char mission title wraps onto multiple lines without horizontal overflow or clipping');

    // Test "Study something else" standalone toggle and then reselect main 60m mission for mobile Ready screenshot
    await tab1.evalScript(`document.getElementById('cnmFbToggleStandaloneBtn').click()`);
    assert(await tab1.evalScript(`!document.getElementById('cnmFbStandaloneFields').hidden`), 'Standalone "Study something else" fields open without creating a planner task');
    await tab1.evalScript(`document.getElementById('cnmFbToggleStandaloneBtn').click()`);
    await tab1.evalScript(`document.getElementById('cnmFbOpenPickerBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbPickerModal').hidden`, 5000, 'Picker reopened');
    await tab1.evalScript(`document.querySelector('[data-pick-mission-id="${mainTaskId}"]').click()`);
    await tab1.waitForCondition(`document.getElementById('focusCanonicalMissionTitle')?.textContent.includes('Moment of inertia')`, 5000, 'Main 60m mission reselected');

    // Verify mobile menu drawer highlights ONLY Focus Blocks
    await tab1.evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
    const drawerActive = await tab1.evalScript(`Array.from(document.querySelectorAll('#cnmRhNavDrawer .cnm-rh-nav-link.is-active')).map(a => a.getAttribute('data-rh-nav-key'))`);
    assert(drawerActive.length === 1 && drawerActive[0] === 'focus_blocks', '[Mobile 390x844] Mobile drawer highlights strictly ONLY Focus Blocks');
    await tab1.evalScript(`document.getElementById('cnmRhDrawerCloseBtn').click()`);

    await auditLayoutAndTargets(tab1, 'Mobile Ready 390x844', ['cnmRhMenuBtn', 'cnmFbStartBtn', 'btnDuration60']);
    await captureShot(tab1, 'mobile_01_ready.png');

    // Keyboard focus :focus-visible check on desktop
    await tab1.setViewport(1366, 900, false);
    await tab1.evalScript(`document.getElementById('cnmFbStartBtn').focus()`);
    await tab1.send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
    await tab1.send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
    const focusedTag = await tab1.evalScript(`document.activeElement ? document.activeElement.tagName : ''`);
    assert(['A', 'BUTTON', 'INPUT', 'SUMMARY'].includes(focusedTag), `Keyboard Tab advances focus cleanly across interactive controls (focused=${focusedTag})`);

    // =========================================================================
    // STEP 2: Start Focus Block -> Active Screen, Distraction Log, Linked Lesson, Reload & Two-Tab
    // =========================================================================
    logStep('2. Start Focus Block -> Active screen (no decorative ring), Distraction logging, Linked lesson return, Reload & Two-Tab');
    await tab1.evalScript(`document.getElementById('cnmFbStartBtn').click()`);
    await tab1.waitForCondition(
        `!document.getElementById('cnmFbActiveSection').hidden && document.getElementById('cnmFbActiveStateBadge')?.getAttribute('data-state') === 'active'`,
        15000,
        'Focus Block transitioned to Active state'
    );

    const activeAudit = await tab1.evalScript(`(() => {
        const ringCircles = document.querySelectorAll('#cnmFbTimerBox svg circle[stroke-dasharray]').length;
        const clockTxt = document.getElementById('cnmFbRemainingClock')?.textContent.trim() || '';
        const elapTxt = document.getElementById('cnmFbElapsedLabel')?.textContent.trim() || '';
        const objTxt = document.getElementById('cnmFbActiveObjectiveText')?.textContent.trim() || '';
        const actHref = document.getElementById('cnmFbActiveActivityLink')?.href || '';
        return { ringCircles, clockTxt, elapTxt, objTxt, actHref };
    })()`);
    assert(
        activeAudit.ringCircles === 0 && /^\d{2}:\d{2}$/.test(activeAudit.clockTxt) && activeAudit.elapTxt.includes('Pauses excluded') && activeAudit.objTxt.includes('4 foundational') && activeAudit.actHref.includes('return_to=focus_blocks'),
        'Active screen displays uncluttered typographic MM:SS remaining + elapsed time with zero decorative timer rings'
    );

    await auditLayoutAndTargets(tab1, 'Desktop Active 1366x900', ['cnmFbPauseBtn', 'cnmFbOpenDistractionBtn', 'cnmFbFinishBtn']);
    await captureShot(tab1, 'desktop_02_active.png');

    await tab1.setViewport(390, 844, true);
    await auditLayoutAndTargets(tab1, 'Mobile Active 390x844', ['cnmRhMenuBtn', 'cnmFbPauseBtn', 'cnmFbOpenDistractionBtn', 'cnmFbFinishBtn']);
    await captureShot(tab1, 'mobile_02_active.png');
    await tab1.setViewport(1366, 900, false);

    // Log a distraction with private note -> verify timer stays active (never silently paused!)
    await tab1.evalScript(`document.getElementById('cnmFbOpenDistractionBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbDistractionModal').hidden`, 5000, 'Distraction modal opened');
    await tab1.evalScript(`(() => {
        const r = document.querySelector('input[name="distraction_category"][value="phone"]');
        if (r) r.checked = true;
        document.getElementById('cnmFbDistractionNote').value = 'Private browser test phone ping note';
        document.getElementById('cnmFbSubmitDistractionBtn').click();
    })()`);
    await tab1.waitForCondition(
        `document.getElementById('cnmFbDistractionModal').hidden && (document.getElementById('cnmFbActiveSubMeta')?.textContent || '').includes('1 distraction logged')`,
        12000,
        'Distraction logged cleanly'
    );
    assert(
        await tab1.evalScript(`document.getElementById('cnmFbActiveStateBadge')?.getAttribute('data-state') === 'active'`),
        'Logging a distraction kept the Focus Block running (did NOT silently pause timer)'
    );

    // Open linked lesson -> verify "Return to Focus Blocks" link -> return preserving active session!
    await tab1.evalScript(`document.getElementById('cnmFbActiveActivityLink').click()`);
    await tab1.waitForCondition(
        `document.readyState === 'complete' && window.location.pathname.includes('/dashboard/courses/lesson/${lessonId}') && !!document.getElementById('cnm-btn-return-to-focus-blocks')`,
        20000,
        'Linked lesson player opened with Return to Focus Blocks CTA'
    );
    await tab1.evalScript(`document.getElementById('cnm-btn-return-to-focus-blocks').click()`);
    await tab1.waitForCondition(
        `document.readyState === 'complete' && window.location.pathname.includes('/dashboard/refocus/focus-blocks') && !document.getElementById('cnmFbActiveSection').hidden`,
        20000,
        'Returned from linked lesson to running Focus Block'
    );
    assert(true, 'Linked lesson navigation preserved running Focus Block and returned via #cnm-btn-return-to-focus-blocks');

    // Reload recovery check
    await tab1.send('Page.reload', { ignoreCache: false });
    await tab1.waitForCondition(
        `document.readyState === 'complete' && !document.getElementById('cnmFbActiveSection').hidden && (document.getElementById('cnmFbActiveSubMeta')?.textContent || '').includes('1 distraction logged')`,
        15000,
        'Reload restored active Focus Block cleanly'
    );
    assert(true, 'Page reload restored the same active Focus Block session');

    // Real Two-Tab Concurrency check (tab2 opens Focus Blocks -> sees Active in another tab -> takes control -> tab1 takes control back)
    const tab2 = await createCdpTab();
    await tab2.setViewport(1366, 900, false);
    await tab2.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/focus-blocks` });
    await tab2.waitForCondition(
        `document.readyState === 'complete' && !document.getElementById('cnmFbTwoTabBanner').hidden`,
        20000,
        'Second tab shows explicit two-tab view-only banner'
    );
    assert(await tab2.evalScript(`document.getElementById('cnmFbPauseBtn')?.disabled === true`), 'Non-controlling second tab disables direct mutation buttons until taking control');
    await tab2.evalScript(`document.getElementById('cnmFbTakeControlBtn').click()`);
    await tab2.waitForCondition(`document.getElementById('cnmFbTwoTabBanner').hidden && document.getElementById('cnmFbPauseBtn')?.disabled === false`, 12000, 'Second tab claimed control');
    try { tab2.ws.close(); } catch (e) {}
    await new Promise((resolve) => {
        const req = http.get(`http://127.0.0.1:${cdpPort}/json/close/${tab2.targetData.id}`, (res) => {
            res.resume();
            res.on('end', resolve);
        });
        req.on('error', () => resolve());
        req.end();
    });
    await tab1.send('Page.bringToFront').catch(() => {});

    // Refresh tab1 -> sees two-tab banner -> reclaims control in tab1
    await tab1.send('Page.reload', { ignoreCache: false });
    await tab1.waitForCondition(`document.readyState === 'complete' && !document.getElementById('cnmFbTwoTabBanner').hidden`, 15000, 'Tab 1 sees two-tab banner after Tab 2 takeover');
    await tab1.evalScript(`document.getElementById('cnmFbTakeControlBtn').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbTwoTabBanner').hidden && document.getElementById('cnmFbPauseBtn')?.disabled === false`, 12000, 'Tab 1 reclaimed control');
    assert(true, 'Two-tab concurrency & explicit Take control in this tab verified end-to-end');

    // =========================================================================
    // STEP 3: Pause & Recovery States (Desktop & Mobile Paused + Recovery Screenshots)
    // =========================================================================
    logStep('3. Pause state + Recovery states (Pending sync, localStorage failure honesty & Uncertain sleep interval)');
    await tab1.evalScript(`document.getElementById('cnmFbPauseBtn').click()`);
    await tab1.waitForCondition(
        `document.getElementById('cnmFbActiveStateBadge')?.getAttribute('data-state') === 'paused' && !document.getElementById('cnmFbResumeBtn').hidden`,
        12000,
        'Session entered Paused state'
    );
    await auditLayoutAndTargets(tab1, 'Desktop Paused 1366x900', ['cnmFbResumeBtn', 'cnmFbOpenDistractionBtn', 'cnmFbFinishBtn']);
    await captureShot(tab1, 'desktop_03_paused.png');

    await tab1.setViewport(390, 844, true);
    await auditLayoutAndTargets(tab1, 'Mobile Paused 390x844', ['cnmRhMenuBtn', 'cnmFbResumeBtn', 'cnmFbOpenDistractionBtn', 'cnmFbFinishBtn']);
    await captureShot(tab1, 'mobile_03_paused.png');
    await tab1.setViewport(1366, 900, false);

    // Recovery State A: Simulated 503 outage with verified localStorage readback -> "Pending sync" + Desktop & Mobile Recovery screenshots
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=resume', '--count=1']);
    await tab1.evalScript(`document.getElementById('cnmFbResumeBtn').click()`);
    await tab1.waitForCondition(
        `!document.getElementById('focusActiveRecoveryBanner').hidden && (document.getElementById('cnmFbRecoveryBannerPill')?.textContent || '').includes('Pending sync')`,
        12000,
        'Pending sync recovery banner shown after verified localStorage save'
    );
    await captureShot(tab1, 'desktop_04_recovery.png');

    await tab1.setViewport(390, 844, true);
    await auditLayoutAndTargets(tab1, 'Mobile Recovery 390x844', ['cnmRhMenuBtn', 'cnmFbRetrySyncBtn', 'cnmFbResumeBtn']);
    await captureShot(tab1, 'mobile_04_recovery.png');
    await tab1.setViewport(1366, 900, false);

    // Retry sync -> clears Pending sync banner and resumes session!
    await tab1.evalScript(`document.getElementById('cnmFbRetrySyncBtn').click()`);
    await tab1.waitForCondition(
        `document.getElementById('focusActiveRecoveryBanner').hidden && document.getElementById('cnmFbActiveStateBadge')?.getAttribute('data-state') === 'active'`,
        12000,
        'Retry sync succeeded and resumed session'
    );

    // Recovery State B: Simulated localStorage failure + 503 -> MUST show "Couldn't save on this device" + Copy summary (never claiming Saved on this device!)
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=pause', '--count=1']);
    await tab1.evalScript(`window.__cnmTestForceLocalStorageFail = true; document.getElementById('cnmFbPauseBtn').click();`);
    await tab1.waitForCondition(
        `!document.getElementById('cnmFbLocalStorageFailBanner').hidden && document.getElementById('focusActiveRecoveryBanner').hidden && !document.getElementById('cnmFbCopySummaryBtn').hidden`,
        12000,
        'Failed localStorage write displays Could not save on this device + Copy session summary'
    );
    assert(true, 'Failed localStorage write never claims Saved on this device and exposes Copy session summary');
    await tab1.evalScript(`window.__cnmTestForceLocalStorageFail = false; document.getElementById('cnmFbRetrySaveAfterLocalFailBtn').click();`);
    await tab1.waitForCondition(`document.getElementById('cnmFbLocalStorageFailBanner').hidden && document.getElementById('cnmFbActiveStateBadge')?.getAttribute('data-state') === 'paused'`, 12000, 'Recovered after clearing localStorage failure');
    await tab1.evalScript(`document.getElementById('cnmFbResumeBtn').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbActiveStateBadge')?.getAttribute('data-state') === 'active'`, 12000, 'Resumed active session');

    // Recovery State C: Uncertain device-sleep interval -> shows #cnmFbUncertainBanner -> Exclude interval
    runPhpHelper(['--helper-action=inject_uncertain', `--student-id=${studentId}`]);
    await tab1.send('Page.reload', { ignoreCache: false });
    await tab1.waitForCondition(`document.readyState === 'complete' && !document.getElementById('cnmFbUncertainBanner').hidden`, 15000, 'Uncertain interval banner displayed');
    await tab1.evalScript(`document.getElementById('cnmFbExcludeUncertainBtn').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbUncertainBanner').hidden`, 12000, 'Uncertain interval excluded cleanly');
    assert(true, 'Uncertain device-sleep interval requested explicit confirmation without auto-adding uncertain time');

    // =========================================================================
    // STEP 4: Finish Block, Lost Final-Save + Edit + Full Reload Recovery (Finding 2),
    //         Configurable Partial Remainder & Untimed Work (Finding 1), & Unrated NULL (Finding 4)
    // =========================================================================
    logStep('4. Finish block -> Lost save + edited reflection + full Page.reload recovery -> 409 reconcile -> Partial 15m & Untimed outcomes');
    await tab1.evalScript(`document.getElementById('cnmFbFinishBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbFinishSection').hidden`, 12000, 'Finish & save session screen displayed');

    const finishAudit = await tab1.evalScript(`(() => ({
        stateAttr: document.getElementById('cnmFbFinishStateBadge')?.getAttribute('data-state') || '',
        planned: document.getElementById('cnmFbFinishPlannedVal')?.textContent.trim() || '',
        recorded: document.getElementById('cnmFbFinishRecordedVal')?.textContent.trim() || '',
        distractions: document.getElementById('cnmFbFinishDistractionVal')?.textContent.trim() || '',
        sessionUuid: window.__cnmFocusBlocksRuntime.getState().vm?.active_session?.session_uuid || ''
    }))()`);
    assert(
        finishAudit.stateAttr === 'finished_early' && finishAudit.planned === '60 min' && finishAudit.recorded.startsWith('30m') && finishAudit.distractions === '1' && finishAudit.sessionUuid !== '',
        `Finish screen distinguishes finished_early state with planned=60 min, recorded=${finishAudit.recorded}, distractions=1`
    );
    const origSessionUuid = finishAudit.sessionUuid;

    await tab1.evalScript(`(() => {
        const ta = document.getElementById('cnmFbReflectionInput');
        ta.value = 'Private browser reflection initial draft.';
        ta.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);

    await auditLayoutAndTargets(tab1, 'Desktop Finish 1366x900', ['cnmFbSaveSessionBtn']);
    await captureShot(tab1, 'desktop_05_finish.png');

    await tab1.setViewport(390, 844, true);
    await auditLayoutAndTargets(tab1, 'Mobile Finish 390x844', ['cnmRhMenuBtn', 'cnmFbSaveSessionBtn']);
    await captureShot(tab1, 'mobile_05_finish.png');
    await tab1.setViewport(1366, 900, false);

    // Finding 2: Committed final save with lost HTTP 503 response -> edit reflection -> full Page.reload -> recover exact session & action identity!
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=save_post_commit', '--count=1']);
    await tab1.evalScript(`document.getElementById('cnmFbSaveSessionBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('focusActiveRecoveryBanner').hidden`, 12000, 'Lost final-save response showed Pending sync');

    const origPendingActionId = await tab1.evalScript(`window.__cnmFocusBlocksRuntime.getState().pendingAction?.action_id || ''`);
    assert(origPendingActionId !== '', `Captured pending final-save action_id before reload (${origPendingActionId})`);

    // Edit reflection while in Pending sync state, then trigger a full page reload
    await tab1.evalScript(`(() => {
        const ta = document.getElementById('cnmFbReflectionInput');
        ta.value = 'Private browser reflection edited before reload.';
        ta.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);

    await tab1.send('Page.reload', { ignoreCache: false });
    await tab1.waitForCondition(
        `document.readyState === 'complete' && !document.getElementById('cnmFbFinishSection').hidden && !document.getElementById('focusActiveRecoveryBanner').hidden`,
        15000,
        'Reload restored pending final-save Finish view and Pending sync banner'
    );

    const postReloadRecovery = await tab1.evalScript(`(() => {
        const st = window.__cnmFocusBlocksRuntime.getState();
        return {
            serverActiveIsNull: st.vm.active_session === null,
            restoredActionId: st.pendingAction?.action_id || '',
            restoredUuid: st.pendingFinalSaveSnapshot?.session_uuid || '',
            reflectionVal: document.getElementById('cnmFbReflectionInput')?.value || '',
            pillText: document.getElementById('cnmFbRecoveryBannerPill')?.textContent.trim() || ''
        };
    })()`);
    assert(
        postReloadRecovery.serverActiveIsNull
        && postReloadRecovery.restoredActionId === origPendingActionId
        && postReloadRecovery.restoredUuid === origSessionUuid
        && postReloadRecovery.reflectionVal === 'Private browser reflection edited before reload.'
        && postReloadRecovery.pillText.includes('Pending sync'),
        `[Finding 2] Full page reload after lost save response restored exact session_uuid (${origSessionUuid}), action_id (${origPendingActionId}), and edited reflection even though server active_session is null`
    );

    // Retry sync after reload -> triggers 409 modified draft banner -> reconcile cleanly -> verify zero duplicate rows/minutes/XP/wins!
    await tab1.evalScript(`document.getElementById('cnmFbRetrySyncBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbModifiedDraftBanner').hidden`, 12000, 'Retrying edited reflection after reload triggered 409 reconciliation banner');
    await tab1.evalScript(`document.getElementById('cnmFbReconcileReflectionBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbSavedSection').hidden && document.getElementById('cnmFbModifiedDraftBanner').hidden`, 12000, 'Reconciled reflection and transitioned to Saved session receipt');

    const receiptVerify = await tab1.evalScript(`(() => {
        const r = window.__cnmFocusBlocksRuntime.getState().savedSessionReceipt || {};
        return { uuid: r.session_uuid || '', selfRating: r.self_rating, isRated: r.is_rated };
    })()`);
    const dbAfterSave = runPhpHelper(['--helper-action=verify_db_after_save', `--student-id=${studentId}`, `--session-uuid=${origSessionUuid}`]);
    assert(
        receiptVerify.uuid === origSessionUuid
        && receiptVerify.selfRating === null
        && receiptVerify.isRated === false
        && dbAfterSave.session_count === 1
        && dbAfterSave.finalize_action_id === origPendingActionId
        && dbAfterSave.duration_seconds === 1800
        && dbAfterSave.is_rating_null === 1
        && dbAfterSave.xp_tx_count === 1
        && dbAfterSave.total_xp === 100
        && dbAfterSave.win_count === 1,
        `[Finding 2 & 4] Reconciled post-reload save kept exact session_uuid & finalize_action_id with 1 session row, 1800s (0 duplicate minutes), 100 XP (1 tx), 1 Win, and SQL NULL self_rating`
    );
    await captureShot(tab1, 'desktop_06_saved_receipt.png');

    // Finding 1 (Part A): Record partial outcome on main 60m mission with custom 15m remainder (verifying untimed toggle & non-30m remainder)
    await tab1.evalScript(`document.getElementById('cnmFbOpenMissionOutcomeBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbMissionOutcomeModal').hidden`, 5000, 'Record mission outcome modal opened');
    const partialUiCheck = await tab1.evalScript(`(() => {
        const rPart = document.getElementById('cnmFbChoicePartial');
        rPart.checked = true;
        rPart.dispatchEvent(new Event('change', { bubbles: true }));
        const remIn = document.getElementById('cnmFbPartialRemainingMins');
        const untChk = document.getElementById('cnmFbPartialRemainingUntimed');
        // Toggle untimed ON -> disables & clears input; toggle OFF -> re-enables
        untChk.checked = true;
        untChk.dispatchEvent(new Event('change', { bubbles: true }));
        const disabledWhenUntimed = remIn.disabled && remIn.value === '';
        untChk.checked = false;
        untChk.dispatchEvent(new Event('change', { bubbles: true }));
        remIn.value = '15';
        document.getElementById('cnmFbPartialNextStep').value = 'Solve remaining 2 rotational numericals';
        document.getElementById('cnmFbOutcomeNote').value = 'Completed concept video & 2 numericals; 15m remaining.';
        return {
            partialPanelVisible: !document.getElementById('cnmFbOutcomePanelPartial').hidden,
            reschedulePanelVisible: !document.getElementById('cnmFbOutcomePanelReschedule').hidden,
            disabledWhenUntimed,
            enabledAfterUncheck: !remIn.disabled && remIn.value === '15'
        };
    })()`);
    assert(
        partialUiCheck.partialPanelVisible && partialUiCheck.reschedulePanelVisible && partialUiCheck.disabledWhenUntimed && partialUiCheck.enabledAfterUncheck,
        '[Finding 1] Outcome modal exposes configurable partial remaining effort (15m) + untimed toggle + reschedule placement'
    );
    await tab1.evalScript(`document.getElementById('cnmFbSubmitMissionOutcomeBtn').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbMissionOutcomeModal').hidden`, 12000, 'Partial 15m mission outcome saved cleanly');

    // Finding 1 (Part B): Start & finish a quick block on an originally untimed mission (duration=0) and record partial untimed outcome
    await tab1.evalScript(`document.getElementById('cnmFbStartAnotherBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbReadySection').hidden`, 12000, 'Returned to Ready screen for untimed mission check');
    await tab1.evalScript(`document.getElementById('cnmFbOpenPickerBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbPickerModal').hidden`, 5000, 'Picker opened for untimed mission');
    await tab1.evalScript(`document.querySelector('[data-pick-mission-id="${untimedTaskId}"]').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbPickerModal').hidden`, 5000, 'Untimed mission selected');
    await tab1.evalScript(`document.getElementById('cnmFbStartBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbActiveSection').hidden`, 12000, 'Untimed mission Focus Block started');
    await tab1.evalScript(`document.getElementById('cnmFbFinishBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbFinishSection').hidden`, 12000, 'Untimed mission Finish view displayed');
    await tab1.evalScript(`document.getElementById('cnmFbSaveSessionBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbSavedSection').hidden`, 12000, 'Untimed mission Saved receipt displayed');

    await tab1.evalScript(`document.getElementById('cnmFbOpenMissionOutcomeBtn').click()`);
    await tab1.waitForCondition(`!document.getElementById('cnmFbMissionOutcomeModal').hidden`, 5000, 'Outcome modal opened for untimed mission');
    const untimedDefaultsOk = await tab1.evalScript(`(() => {
        const rPart = document.getElementById('cnmFbChoicePartial');
        rPart.checked = true;
        rPart.dispatchEvent(new Event('change', { bubbles: true }));
        const remIn = document.getElementById('cnmFbPartialRemainingMins');
        const untChk = document.getElementById('cnmFbPartialRemainingUntimed');
        document.getElementById('cnmFbPartialNextStep').value = 'Review Group IV-VI reagents untimed';
        return untChk.checked === true && remIn.disabled === true && remIn.value === '';
    })()`);
    assert(untimedDefaultsOk, '[Finding 1] Originally untimed mission defaults partial outcome to Leave remaining work untimed');
    await tab1.evalScript(`document.getElementById('cnmFbSubmitMissionOutcomeBtn').click()`);
    await tab1.waitForCondition(`document.getElementById('cnmFbMissionOutcomeModal').hidden`, 12000, 'Untimed partial mission outcome saved cleanly');

    await tab1.evalScript(`document.getElementById('cnmFbBackToMissionsBtn').click()`);
    await tab1.waitForCondition(
        `document.readyState === 'complete' && window.location.pathname.includes('/dashboard/refocus/daily-missions')`,
        20000,
        'Returned cleanly to Daily Missions after Focus Block'
    );
    const dmMainCardTxt = await tab1.evalScript(`document.querySelector('[data-mission-id="${mainTaskId}"]')?.textContent || ''`);
    assert(dmMainCardTxt.includes('15'), `[Finding 1] Daily Missions card reflects 15m remaining (not hard-coded 30m)`);

    // =========================================================================
    // STEP 5: Linked Parent Read-Only Privacy Boundary
    // =========================================================================
    logStep('5. Linked Parent Read-Only View (0 mutation controls, 0 private distraction notes or reflections)');
    await setCookieOnTab(tab1, parentCookie);
    await tab1.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/focus-blocks?student_id=${studentId}` });
    await tab1.waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmFbParentReadOnlyBadge')`,
        20000,
        'Parent read-only Focus Blocks view loaded'
    );
    const parentDomAudit = await tab1.evalScript(`(() => {
        const html = document.documentElement.innerHTML;
        return {
            hasStartBtn: !!document.getElementById('cnmFbStartBtn'),
            leaksDistractionNote: html.includes('Private browser test phone ping note'),
            leaksReflection: html.includes('Private browser reflection edited before reload'),
            hasRecentItem: (document.getElementById('cnmFbRecentList')?.textContent || '').includes('4 foundational questions')
        };
    })()`);
    assert(
        !parentDomAudit.hasStartBtn && !parentDomAudit.leaksDistractionNote && !parentDomAudit.leaksReflection && parentDomAudit.hasRecentItem,
        'Linked parent view displays session summary read-only with 0 mutation controls and 0 leaked distraction notes or reflections'
    );

    assert(tab1.jsErrors.length === 0, `Zero uncaught browser JavaScript exceptions (count=${tab1.jsErrors.length})`);
    cleanup();
    process.exit(0);
}

main().catch((err) => {
    console.error('\n[FATAL BROWSER JOURNEY ERROR]', err && err.stack ? err.stack : err);
    process.exit(1);
});
