const { spawn, execSync } = require('child_process');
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
    let shortExamDate = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--short-exam-date') shortExamDate = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (artifactDir && !fs.existsSync(artifactDir)) {
        fs.mkdirSync(artifactDir, { recursive: true });
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_blueprint_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9242;

    console.log(JSON.stringify({
        step: 'init_blueprint_browser_journey',
        siteUrl,
        studentId,
        shortExamDate,
        cdpPort,
        tempProfileDir
    }));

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
        console.error('FATAL: Inner journey deadline (180s) exceeded in RefocusBlueprintBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 180000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    let targetData = null;
    const cdpDeadline = Date.now() + 15000;
    while (Date.now() < cdpDeadline && !targetData) {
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
                req.on('timeout', () => { req.destroy(new Error('CDP connect timeout')); });
                req.end();
            });
        } catch (e) {
            await new Promise(r => setTimeout(r, 300));
        }
    }
    if (!targetData || !targetData.webSocketDebuggerUrl) {
        cleanup();
        throw new Error('Failed to connect to headless Chrome CDP endpoint on port ' + cdpPort);
    }

    const ws = new WebSocket(targetData.webSocketDebuggerUrl);
    let msgSeq = 1;
    const callbacks = new Map();
    const jsErrors = [];
    const apiStatuses = [];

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
        if (msg.method === 'Network.responseReceived') {
            const rUrl = msg.params.response.url || '';
            if (rUrl.includes('/wp-json/cnm-dashboard/') || rUrl.includes('/dashboard')) {
                apiStatuses.push({ status: msg.params.response.status, url: rUrl });
                console.log(`  [HTTP ${msg.params.response.status}] ${rUrl}`);
            }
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

    let currentStep = 'startup';
    function logStep(label) {
        currentStep = label;
        console.log(`\n[${new Date().toISOString()}] [STEP] ${label}`);
    }

    function assert(cond, msg) {
        if (!cond) {
            throw new Error(`ASSERTION FAILED (${currentStep}): ${msg}`);
        }
        console.log(`  [PASS] ${msg}`);
    }

    async function setViewport(width, height, mobile = false) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
    }

    async function evalScript(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Eval Error (${currentStep}): ` + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function waitForCondition(expr, timeoutMs = 15000, desc = '') {
        const start = Date.now();
        const label = desc || currentStep;
        while (Date.now() - start < timeoutMs) {
            try {
                const val = await evalScript(expr);
                if (val) return val;
            } catch (e) {}
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timed out (${timeoutMs}ms) waiting for condition: ${label}`);
    }

    async function setCookie(cookieStr) {
        await send('Page.navigate', { url: 'about:blank' });
        await waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank switch');
        await send('Network.clearBrowserCookies');
        if (!cookieStr) return;
        const eqIdx = cookieStr.indexOf('=');
        const cName = cookieStr.slice(0, eqIdx).trim();
        const cVal = cookieStr.slice(eqIdx + 1).trim();
        await send('Network.setCookie', {
            name: cName,
            value: cVal,
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function captureViewportScreenshot(filename) {
        await new Promise(r => setTimeout(r, 250));
        const dims = await evalScript(`({ w: window.innerWidth, h: window.innerHeight })`);
        const shot = await send('Page.captureScreenshot', {
            format: 'png',
            captureBeyondViewport: false
        }, 15000);
        const buf = Buffer.from(shot.data, 'base64');
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    // =========================================================================
    // STEP 1: Upstream Navigation from REFOCUS Home -> 90-Day Blueprint
    // =========================================================================
    logStep('1. Student opens REFOCUS Home (/dashboard/refocus) and navigates to 90-Day Blueprint');
    await setViewport(1366, 900, false);
    await setCookie(studentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('[data-rh-nav-key="blueprint"]')`,
        15000,
        'REFOCUS Home loaded with 90-Day Blueprint nav item'
    );

    const bpHref = await evalScript(`document.querySelector('[data-rh-nav-key="blueprint"]').getAttribute('href')`);
    assert(bpHref && bpHref.includes('#refocus-blueprint'), `REFOCUS Home ASSESS & PLAN nav links to #refocus-blueprint (${bpHref})`);

    await evalScript(`document.querySelector('[data-rh-nav-key="blueprint"]').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && !!document.getElementById('refocusBlueprintWrapper')
         && getComputedStyle(document.getElementById('refocusBlueprintWrapper')).display !== 'none'`,
        20000,
        '90-Day Blueprint view rendered and visible'
    );

    const initialState = await evalScript(`(() => {
        const nav = document.getElementById('cnmBpJourneyNav');
        const chapVal = document.getElementById('cnmBpParamChaptersVal');
        const rsLink = document.getElementById('cnmBpOpenRankSnapshotLink');
        const tasksEl = document.getElementById('cnmBpTasksContainer');
        const overflowPx = document.documentElement.scrollWidth - window.innerWidth;
        return {
            hasJourneyNav: !!nav,
            journeyText: nav ? nav.textContent.replace(/\\s+/g, ' ').trim() : '',
            chaptersText: chapVal ? chapVal.textContent.replace(/\\s+/g, ' ').trim() : '',
            rsLinkText: rsLink ? rsLink.textContent.replace(/\\s+/g, ' ').trim() : '',
            rsLinkHref: rsLink ? rsLink.getAttribute('href') : '',
            tasksText: tasksEl ? tasksEl.textContent.replace(/\\s+/g, ' ').trim() : '',
            taskRowCount: document.querySelectorAll('#cnmBpTasksContainer .cnm-bp-task-row').length,
            overflowPx
        };
    })()`);

    assert(
        initialState.hasJourneyNav
        && initialState.journeyText.includes('REFOCUS Overview')
        && initialState.journeyText.includes('1. Rank Snapshot')
        && initialState.journeyText.includes('2. 90-Day Blueprint')
        && initialState.journeyText.includes('3. Weekly Planner')
        && initialState.journeyText.includes('Today'),
        'Connected REFOCUS Journey Nav Bar renders upstream & downstream planning steps'
    );
    assert(
        initialState.chaptersText.includes('N/A (Not started): 1')
        && initialState.chaptersText.includes('Unrated:')
        && initialState.rsLinkHref.includes('/dashboard/refocus/rank-snapshot'),
        `Chapter Preparation summary separates N/A (Not started) vs Unrated (${initialState.chaptersText}) and links to Rank Snapshot`
    );
    assert(
        initialState.taskRowCount > 0
        && initialState.tasksText.includes('08 Rotational Motion')
        && initialState.tasksText.includes('09 Gravitation'),
        `Subtopic-only C (08 Rotational Motion) and A+N/A (09 Gravitation) drive visible 7-day proposed tasks (${initialState.taskRowCount} tasks)`
    );
    assert(initialState.overflowPx <= 2, `Desktop 1366x900 layout has zero horizontal overflow (overflowPx=${initialState.overflowPx})`);

    await captureViewportScreenshot('blueprint_main_desktop.png');

    // =========================================================================
    // STEP 2: Edit Assumptions & In-Place Recalculation (Zero Full-Page Reload)
    // =========================================================================
    logStep('2. Edit Assumptions & Save/Recalculate Blueprint in-place without full-page reload');
    await evalScript(`(() => {
        window.__cnmBpNoReloadSentinel = 'still_in_place';
        document.getElementById('cnmBpOpenAssumptionsBtn').click();
    })()`);

    await waitForCondition(
        `getComputedStyle(document.getElementById('cnmBpAssumptionsModal')).display !== 'none'`,
        5000,
        'Assumptions Modal opened'
    );

    await evalScript(`(() => {
        const examDateInput = document.getElementById('cnmBpInputExamDate');
        examDateInput.value = ${JSON.stringify(shortExamDate)};
        examDateInput.dispatchEvent(new Event('change', { bubbles: true }));

        document.querySelectorAll('.cnm-bp-day-avail-input').forEach(inp => {
            inp.value = '4';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
            inp.dispatchEvent(new Event('change', { bubbles: true }));
        });

        document.getElementById('cnmBpModalSaveRecalcBtn').click();
    })()`);

    await waitForCondition(
        `getComputedStyle(document.getElementById('cnmBpAssumptionsModal')).display === 'none'
         && getComputedStyle(document.getElementById('cnmBpRevisionDiffBanner')).display !== 'none'`,
        15000,
        'Recalculation completed and updated DOM in-place'
    );

    const afterRecalc = await evalScript(`(() => {
        return {
            sentinel: window.__cnmBpNoReloadSentinel || 'reloaded',
            hash: window.location.hash,
            horizonText: (document.getElementById('cnmBpHorizonVal') || {}).textContent?.trim() || '',
            shortenedVisible: getComputedStyle(document.getElementById('cnmBpShortenedAlert')).display !== 'none',
            diffHeading: (document.getElementById('cnmBpRevisionDiffHeading') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '',
            diffPreserved: (document.getElementById('cnmBpRevisionDiffPreserved') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '',
            pastNoticeVisible: getComputedStyle(document.getElementById('cnmBpRevisionDiffPastNotice')).display !== 'none',
            availText: (document.getElementById('cnmBpParamAvailVal') || {}).textContent?.replace(/\\s+/g, ' ').trim() || ''
        };
    })()`);

    assert(afterRecalc.sentinel === 'still_in_place', 'Recalculation updated Blueprint DOM in-place with ZERO full-page reload');
    assert(afterRecalc.hash === '#refocus-blueprint', `Browser stayed on #refocus-blueprint (actual=${afterRecalc.hash})`);
    assert(
        afterRecalc.shortenedVisible && afterRecalc.horizonText.includes('45 Days'),
        `Shortened 45-day exam horizon updated in-place (${afterRecalc.horizonText})`
    );
    assert(
        afterRecalc.diffHeading.includes('Recalculated Draft')
        && afterRecalc.diffPreserved.includes('1 manual commitments preserved')
        && afterRecalc.pastNoticeVisible,
        `Revision diff banner displays preserved manual tasks & honest unfinished past-task notice (${afterRecalc.diffHeading})`
    );
    assert(afterRecalc.availText.includes('28'), `Declared weekly availability updated in-place (${afterRecalc.availText})`);

    await captureViewportScreenshot('blueprint_recalculated_desktop.png');

    // =========================================================================
    // STEP 3: Publish Next 7 Days to Weekly Planner & Live Downstream Handoff
    // =========================================================================
    logStep('3. Publish Next 7 Days to Weekly Planner and verify live downstream handoff');
    await evalScript(`document.getElementById('cnmBpPublishToPlannerBtn').click()`);

    await waitForCondition(
        `getComputedStyle(document.getElementById('cnmBpPublishHandoffBanner')).display !== 'none'
         && ((document.getElementById('cnmBpPublishHandoffSummary') || {}).textContent || '').includes('Blueprint task(s) synced')`,
        15000,
        'Post-Publish Handoff Banner visible with synced task count'
    );

    const publishState = await evalScript(`(() => {
        return {
            handoffSummary: (document.getElementById('cnmBpPublishHandoffSummary') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '',
            chipVal: (document.getElementById('cnmBpTaskProgressVal') || {}).textContent?.replace(/\\s+/g, ' ').trim() || ''
        };
    })()`);
    assert(
        publishState.handoffSummary.includes('Blueprint task(s) synced')
        && !publishState.chipVal.includes('No tasks published yet'),
        `Publish handoff banner and header progress chip updated live (${publishState.handoffSummary} | chip=${publishState.chipVal})`
    );

    await captureViewportScreenshot('blueprint_published_handoff_desktop.png');

    // Click downstream handoff CTA -> Open Weekly Planner
    await evalScript(`document.getElementById('cnmBpHandoffWeeklyPlannerLink').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && !!document.getElementById('cnm-refocus-hub')
         && getComputedStyle(document.getElementById('cnm-refocus-hub')).display !== 'none'`,
        20000,
        'Downstream Weekly Planner (#plan / #cnm-refocus-hub) loaded'
    );

    // Ensure Weekly Plan tab is active and check Blueprint provenance tags + clean task titles
    await evalScript(`(() => {
        const weekTab = document.querySelector('#cnm-refocus-tab-nav [data-refocus-tab="week"]');
        if (weekTab) weekTab.click();
    })()`);
    await waitForCondition(
        `getComputedStyle(document.getElementById('cnm-tab-pane-week')).display !== 'none'`,
        5000,
        'Weekly Plan tab active'
    );

    const downstreamWeek = await evalScript(`(() => {
        const weekPane = document.getElementById('cnm-tab-pane-week');
        const bpBtn = document.getElementById('cnm-btn-open-blueprint-from-plan');
        const weekText = weekPane ? weekPane.textContent.replace(/\\s+/g, ' ').trim() : '';
        return {
            hasOpenBpBtn: !!bpBtn,
            hasBlueprintBadge: weekText.includes('Blueprint'),
            hasRotationalTask: weekText.includes('08 Rotational Motion'),
            hasLegacyBracketNoise: weekText.includes('[Blueprint:')
        };
    })()`);

    assert(downstreamWeek.hasOpenBpBtn, 'Weekly Planner renders "90-Day Blueprint ↗" quick-navigation button');
    assert(
        downstreamWeek.hasBlueprintBadge
        && downstreamWeek.hasRotationalTask
        && !downstreamWeek.hasLegacyBracketNoise,
        'Weekly Planner displays synced Blueprint blocks with "Blueprint" provenance tag, clean chapter title, and zero [Blueprint: ...] clutter'
    );

    await captureViewportScreenshot('blueprint_downstream_weekly_planner_desktop.png');

    // Switch to Today tab inside Weekly Planner hub and check Today's Execution Queue provenance badge
    await evalScript(`(() => {
        const todayTab = document.querySelector('#cnm-refocus-tab-nav [data-refocus-tab="today"]');
        if (todayTab) todayTab.click();
    })()`);
    await waitForCondition(
        `getComputedStyle(document.getElementById('cnm-tab-pane-today')).display !== 'none'`,
        5000,
        'Today Execution Queue tab active'
    );
    const downstreamToday = await evalScript(`(() => {
        const todayPane = document.getElementById('cnm-tab-pane-today');
        const txt = todayPane ? todayPane.textContent.replace(/\\s+/g, ' ').trim() : '';
        return {
            hasBpBadgeOrManual: txt.includes('90-Day Blueprint') || txt.includes('School Coaching Doubt Sheet'),
            hasLegacyBracketNoise: txt.includes('[Blueprint:')
        };
    })()`);
    assert(
        downstreamToday.hasBpBadgeOrManual && !downstreamToday.hasLegacyBracketNoise,
        'Today Execution Queue renders synced tasks cleanly with zero legacy bracket clutter'
    );

    // =========================================================================
    // STEP 4: Mobile Responsive Check (390x844) on 90-Day Blueprint
    // =========================================================================
    logStep('4. Mobile 390x844 responsive check on 90-Day Blueprint');
    await setViewport(390, 844, true);
    await send('Page.navigate', { url: `${siteUrl}/dashboard#refocus-blueprint` });
    await waitForCondition(
        `document.readyState === 'complete'
         && !!document.getElementById('refocusBlueprintWrapper')
         && getComputedStyle(document.getElementById('refocusBlueprintWrapper')).display !== 'none'`,
        20000,
        'Mobile 90-Day Blueprint rendered'
    );
    const mobileMetrics = await evalScript(`({
        overflowPx: document.documentElement.scrollWidth - window.innerWidth,
        handoffVisible: getComputedStyle(document.getElementById('cnmBpPublishHandoffBanner')).display !== 'none'
    })`);
    assert(mobileMetrics.overflowPx <= 2, `Mobile 390x844 Blueprint has zero horizontal overflow (overflowPx=${mobileMetrics.overflowPx})`);
    assert(mobileMetrics.handoffVisible, 'Published handoff banner persists across reloads on Mobile 390x844');

    await captureViewportScreenshot('blueprint_main_mobile.png');

    // =========================================================================
    // STEP 5: Linked Parent Read-Only Session (REFOCUS Home -> /dashboard/refocus/blueprint?student_id=...)
    // =========================================================================
    logStep('5. Linked Parent navigates from REFOCUS Home to read-only 90-Day Blueprint');
    await setViewport(1366, 900, false);
    await setCookie(parentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus?student_id=${studentId}` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('[data-rh-nav-key="blueprint"]')`,
        15000,
        'Linked parent REFOCUS Home loaded'
    );

    const parentBpHref = await evalScript(`document.querySelector('[data-rh-nav-key="blueprint"]').getAttribute('href')`);
    assert(
        parentBpHref && parentBpHref.includes('/dashboard/refocus/blueprint') && parentBpHref.includes(`student_id=${studentId}`),
        `Parent REFOCUS Home links to parent-safe standalone Blueprint route (${parentBpHref})`
    );

    await evalScript(`document.querySelector('[data-rh-nav-key="blueprint"]').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/refocus/blueprint')
         && !!document.getElementById('refocusBlueprintWrapper')
         && getComputedStyle(document.getElementById('refocusBlueprintWrapper')).display !== 'none'`,
        20000,
        'Linked parent 90-Day Blueprint rendered'
    );

    const parentState = await evalScript(`(() => {
        const badge = document.getElementById('cnmBpParentReadOnlyBadge');
        const dateInputs = Array.from(document.querySelectorAll('#cnmBpTasksContainer .cnm-bp-date-input'));
        const durInputs = Array.from(document.querySelectorAll('#cnmBpTasksContainer .cnm-bp-duration-input'));
        const rsLink = document.getElementById('cnmBpOpenRankSnapshotLink');
        return {
            hasReadOnlyBadge: !!badge && badge.textContent.includes('Read-Only Parent View'),
            hasOpenAssumptionsBtn: !!document.getElementById('cnmBpOpenAssumptionsBtn'),
            hasHeaderPublishBtn: !!document.getElementById('cnmBpHeaderPublishBtn'),
            hasPublishBtn: !!document.getElementById('cnmBpPublishToPlannerBtn'),
            hasSaveDraftBtn: !!document.getElementById('cnmBpSaveDraftBtn'),
            hasRecalcBtn: !!document.getElementById('cnmBpRecalculateDraftBtn'),
            allInputsDisabled: dateInputs.length > 0
                && dateInputs.every(el => el.disabled)
                && durInputs.every(el => el.disabled),
            rsLinkText: rsLink ? rsLink.textContent.replace(/\\s+/g, ' ').trim() : '',
            rsLinkHref: rsLink ? rsLink.getAttribute('href') : ''
        };
    })()`);

    assert(parentState.hasReadOnlyBadge, 'Linked parent sees "Read-Only Parent View" pill in Blueprint journey header');
    assert(
        !parentState.hasOpenAssumptionsBtn
        && !parentState.hasHeaderPublishBtn
        && !parentState.hasPublishBtn
        && !parentState.hasSaveDraftBtn
        && !parentState.hasRecalcBtn,
        'All Blueprint mutation buttons (Edit Assumptions, Save Draft, Recalculate, Publish) are hidden for linked parent'
    );
    assert(parentState.allInputsDisabled, 'All inline task date and duration inputs are disabled for linked parent');
    assert(
        parentState.rsLinkText.includes('View Topic Ratings in Rank Snapshot')
        && parentState.rsLinkHref.includes(`student_id=${studentId}`),
        `Parent Rank Snapshot link uses read-only copy and preserves student_id (${parentState.rsLinkHref})`
    );

    await captureViewportScreenshot('blueprint_parent_readonly_desktop.png');

    // =========================================================================
    // STEP 6: Zero Browser JS Exceptions Check
    // =========================================================================
    logStep('6. Verify zero uncaught browser JS exceptions across entire journey');
    assert(jsErrors.length === 0, `Zero uncaught JS exceptions in Chrome (count=${jsErrors.length})`);

    ws.close();
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('\n[FATAL BROWSER TEST ERROR]', err && err.stack ? err.stack : err);
    process.exit(1);
});
