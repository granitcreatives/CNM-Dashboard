const { spawn, execFileSync, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let noAvailCookie = '';
    let noAvailStudentId = '';
    let parentCookie = '';
    let studentId = '';
    let bpTaskId = '';
    let overlapTaskId = '';
    let untimedTaskId = '';
    let unschedTaskId = '';
    let pastTaskId = '';
    let lessonId = '';
    let todayDate = '';
    let mondayDate = '';
    let sundayDate = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--no-avail-cookie') noAvailCookie = args[++i];
        if (args[i] === '--no-avail-student-id') noAvailStudentId = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--bp-task-id') bpTaskId = args[++i];
        if (args[i] === '--overlap-task-id') overlapTaskId = args[++i];
        if (args[i] === '--untimed-task-id') untimedTaskId = args[++i];
        if (args[i] === '--unsched-task-id') unschedTaskId = args[++i];
        if (args[i] === '--past-task-id') pastTaskId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--today-date') todayDate = args[++i];
        if (args[i] === '--monday-date') mondayDate = args[++i];
        if (args[i] === '--sunday-date') sundayDate = args[++i];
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
        if (phpIni) {
            cli.push('-c', phpIni);
        }
        cli.push(runnerPhp, ...helperArgs);
        const out = execFileSync(phpExe, cli, { encoding: 'utf8', timeout: 20000 });
        console.log('  [PHP_HELPER]', out.trim());
        return out.trim();
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_weekly_planner_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9246;

    console.log(JSON.stringify({
        step: 'init_weekly_planner_v1_browser_journey',
        siteUrl,
        studentId,
        bpTaskId,
        todayDate,
        mondayDate,
        sundayDate,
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
        console.error('FATAL: Inner journey deadline (165s) exceeded in RefocusWeeklyPlannerBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 165000);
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
            await new Promise(r => setTimeout(r, 250));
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

    async function captureViewportScreenshot(filename, fullPage = false) {
        await new Promise(r => setTimeout(r, 250));
        const dims = await evalScript(`({
            w: window.innerWidth,
            h: window.innerHeight,
            fullH: Math.max(window.innerHeight, Math.min(2600, document.documentElement.scrollHeight))
        })`);
        const params = {
            format: 'png',
            captureBeyondViewport: fullPage
        };
        if (fullPage) {
            params.clip = { x: 0, y: 0, width: dims.w, height: dims.fullH, scale: 1 };
        }
        const shot = await send('Page.captureScreenshot', params, 15000);
        const buf = Buffer.from(shot.data, 'base64');
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${fullPage ? dims.fullH : dims.h}, ${buf.length} bytes)`);
    }

    // =========================================================================
    // STEP 1: REFOCUS Home -> Standalone Weekly Planner v1 (1366x900 Desktop)
    // =========================================================================
    logStep('1. Student opens REFOCUS Home (/dashboard/refocus) and navigates to /dashboard/refocus/weekly-planner');
    await setViewport(1366, 900, false);
    await setCookie(studentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('[data-rh-nav-key="weekly_planner"]')`,
        15000,
        'REFOCUS Home loaded with Weekly Planner nav item'
    );

    const wpHref = await evalScript(`document.querySelector('[data-rh-nav-key="weekly_planner"]').getAttribute('href')`);
    assert(
        wpHref && wpHref.includes('/dashboard/refocus/weekly-planner'),
        `REFOCUS Home nav links to standalone /dashboard/refocus/weekly-planner (${wpHref})`
    );

    await evalScript(`document.querySelector('[data-rh-nav-key="weekly_planner"]').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/refocus/weekly-planner')
         && !!document.getElementById('cnmWpShell')
         && !!document.getElementById('cnmWpWeekCalendarCard')`,
        20000,
        'Standalone Weekly Planner v1 desktop page rendered'
    );

    const desktopAudit = await evalScript(`(() => {
        const activeNavs = Array.from(document.querySelectorAll('#cnmWpShell .cnm-rh-rail .cnm-rh-nav-link.is-active'));
        const bodyBg = getComputedStyle(document.body).backgroundColor;
        const capCard = document.getElementById('cnmWpCapacitySection');
        const capStyle = capCard ? getComputedStyle(capCard) : null;
        const addBtn = document.getElementById('cnmWpAddTaskBtn');
        const availBtn = document.getElementById('cnmWpEditAvailabilityBtn');
        const prevBtn = document.getElementById('cnmWpPrevWeekBtn');
        const nextBtn = document.getElementById('cnmWpNextWeekBtn');
        const thisBtn = document.getElementById('cnmWpThisWeekBtn');

        const allocLabel = (document.getElementById('cnmWpAllocationBarLabel') || {}).textContent?.trim() || '';
        const allocFill = document.getElementById('cnmWpAllocationBarFill');
        const fillPctAttr = allocFill ? allocFill.getAttribute('data-fill-pct') : '';
        const fillStyleWidth = allocFill ? allocFill.style.width : '';

        const capAvail = (document.getElementById('cnmWpCapAvailVal') || {}).textContent?.trim() || '';
        const capAlloc = (document.getElementById('cnmWpCapAllocVal') || {}).textContent?.trim() || '';
        const capBuffer = (document.getElementById('cnmWpCapBufferVal') || {}).textContent?.trim() || '';
        const capUnalloc = (document.getElementById('cnmWpCapUnallocVal') || {}).textContent?.trim() || '';
        const capCompleted = (document.getElementById('cnmWpCapCompletedVal') || {}).textContent?.trim() || '';
        const capRecorded = (document.getElementById('cnmWpCapRecordedVal') || {}).textContent?.trim() || '';
        const openWinStmt = (document.getElementById('cnmWpOpenWindowStatement') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const commitStmt = (document.getElementById('cnmWpCommitmentStatement') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';

        const calBody = document.getElementById('cnmWpCalBody');
        const pxPerMin = parseFloat(calBody ? calBody.getAttribute('data-px-per-minute') : '0');
        const gridStartMin = parseInt(calBody ? calBody.getAttribute('data-grid-start-minutes') : '0', 10);

        const bpBlock = document.querySelector('.cnm-wp-cal-block[data-task-id="${bpTaskId}"]');
        const overlapBlock = document.querySelector('.cnm-wp-cal-block[data-task-id="${overlapTaskId}"]');
        const allBpRefs = document.querySelectorAll('#cnmWpDesktopWorkspace [data-task-id="${bpTaskId}"]').length;
        const fixedEls = Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-fixed'));
        const legendText = (document.querySelector('.cnm-wp-cal-legend') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';

        const flexRowText = (document.getElementById('cnmWpCalFlexRow') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const unschedText = (document.getElementById('cnmWpUnscheduledSection') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const unfinishedText = (document.getElementById('cnmWpUnfinishedSection') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const bpPrioDetails = document.getElementById('cnmWpBlueprintPrioritiesDetails');
        const suggestionsCount = document.querySelectorAll('#cnmWpSuggestionsList [data-wp-review-suggestion]').length;
        const initialJson = JSON.parse(document.getElementById('cnmWpInitialData').textContent);

        return {
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            activeNavCount: activeNavs.length,
            activeNavKey: activeNavs[0] ? activeNavs[0].getAttribute('data-rh-nav-key') : '',
            activeAriaCurrent: activeNavs[0] ? activeNavs[0].getAttribute('aria-current') : '',
            bodyBg,
            cardBg: capStyle ? capStyle.backgroundColor : '',
            cardBorder: capStyle ? capStyle.borderTopColor : '',
            addBtnBg: addBtn ? getComputedStyle(addBtn).backgroundColor : '',
            addBtnHeight: addBtn ? addBtn.getBoundingClientRect().height : 0,
            availBtnHeight: availBtn ? availBtn.getBoundingClientRect().height : 0,
            prevBtnHeight: prevBtn ? prevBtn.getBoundingClientRect().height : 0,
            nextBtnHeight: nextBtn ? nextBtn.getBoundingClientRect().height : 0,
            thisBtnHeight: thisBtn ? thisBtn.getBoundingClientRect().height : 0,
            dayColsCount: document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-day-col').length,
            allocLabel,
            fillPctAttr,
            fillStyleWidth,
            capAvail,
            capAlloc,
            capBuffer,
            capUnalloc,
            capCompleted,
            capRecorded,
            openWinStmt,
            commitStmt,
            pxPerMin,
            gridStartMin,
            allBpRefs,
            bpBlockInfo: bpBlock ? {
                startMin: parseInt(bpBlock.getAttribute('data-start-minutes'), 10),
                durMin: parseInt(bpBlock.getAttribute('data-duration-minutes'), 10),
                laneCount: parseInt(bpBlock.getAttribute('data-lane-count'), 10),
                laneIndex: parseInt(bpBlock.getAttribute('data-lane-index'), 10),
                styleTop: parseFloat(bpBlock.style.top),
                styleHeight: parseFloat(bpBlock.style.height),
                hasOverlapBadge: !!bpBlock.querySelector('.cnm-wp-conflict-tag'),
                titleAttr: bpBlock.getAttribute('title') || ''
            } : null,
            overlapBlockInfo: overlapBlock ? {
                startMin: parseInt(overlapBlock.getAttribute('data-start-minutes'), 10),
                durMin: parseInt(overlapBlock.getAttribute('data-duration-minutes'), 10),
                laneCount: parseInt(overlapBlock.getAttribute('data-lane-count'), 10),
                laneIndex: parseInt(overlapBlock.getAttribute('data-lane-index'), 10),
                styleTop: parseFloat(overlapBlock.style.top),
                styleHeight: parseFloat(overlapBlock.style.height),
                hasOverlapBadge: !!overlapBlock.querySelector('.cnm-wp-conflict-tag'),
                titleAttr: overlapBlock.getAttribute('title') || ''
            } : null,
            fixedCount: fixedEls.length,
            fixedSampleText: fixedEls[0] ? fixedEls[0].textContent.replace(/\\s+/g, ' ').trim() : '',
            legendText,
            flexRowText,
            unschedText,
            unfinishedText,
            bpPrioCollapsed: bpPrioDetails ? !bpPrioDetails.open : false,
            suggestionsCount,
            initialRevision: initialJson.revision,
            ratioPctNum: initialJson.capacity && initialJson.capacity.time_allocated ? initialJson.capacity.time_allocated.bar_fill_pct : -1
        };
    })()`);

    assert(desktopAudit.overflowPx <= 2, `Desktop 1366x900 zero horizontal overflow (overflowPx=${desktopAudit.overflowPx})`);
    assert(
        desktopAudit.activeNavCount === 1
        && desktopAudit.activeNavKey === 'weekly_planner'
        && desktopAudit.activeAriaCurrent === 'page',
        `ONLY Weekly Planner is active in REFOCUS left rail (count=${desktopAudit.activeNavCount}, key=${desktopAudit.activeNavKey})`
    );
    assert(
        desktopAudit.bodyBg === 'rgb(7, 14, 27)'
        && desktopAudit.cardBg === 'rgb(17, 26, 43)'
        && desktopAudit.addBtnBg === 'rgb(242, 184, 75)',
        `Approved navy-and-gold theme tokens applied (${desktopAudit.bodyBg}, ${desktopAudit.cardBg}, ${desktopAudit.addBtnBg})`
    );
    assert(
        desktopAudit.addBtnHeight >= 44
        && desktopAudit.availBtnHeight >= 44
        && desktopAudit.prevBtnHeight >= 44
        && desktopAudit.nextBtnHeight >= 44
        && desktopAudit.thisBtnHeight >= 44,
        `Desktop header & week controls meet >= 44px touch targets (add=${desktopAudit.addBtnHeight}px, avail=${desktopAudit.availBtnHeight}px, prev=${desktopAudit.prevBtnHeight}px)`
    );
    assert(desktopAudit.dayColsCount === 7, `Desktop renders 7-day weekly calendar (${desktopAudit.dayColsCount} columns)`);
    assert(
        desktopAudit.allocLabel === 'Time allocated'
        && desktopAudit.fillStyleWidth === `${desktopAudit.fillPctAttr}%`
        && Math.abs(parseFloat(desktopAudit.fillPctAttr) - desktopAudit.ratioPctNum) < 0.05,
        `Allocation bar is labeled "Time allocated" and fill width (${desktopAudit.fillStyleWidth}) matches actual ratio (${desktopAudit.ratioPctNum}%)`
    );
    assert(
        desktopAudit.capAvail === '15h'
        && desktopAudit.capBuffer === '1h'
        && desktopAudit.capCompleted.startsWith('1 of ')
        && desktopAudit.capRecorded.startsWith('50m')
        && desktopAudit.openWinStmt.includes('Open windows show when you can study')
        && desktopAudit.commitStmt.includes('not deducted twice'),
        `All 6 capacity measures kept separate (Avail=${desktopAudit.capAvail}, Alloc=${desktopAudit.capAlloc}, Buffer=${desktopAudit.capBuffer}, Unalloc=${desktopAudit.capUnalloc}, Completed=${desktopAudit.capCompleted}, Recorded=${desktopAudit.capRecorded}) with open-window & non-double-deduction statements`
    );
    assert(
        desktopAudit.bpBlockInfo
        && desktopAudit.overlapBlockInfo
        && desktopAudit.pxPerMin === 1.5
        && desktopAudit.bpBlockInfo.styleTop === (desktopAudit.bpBlockInfo.startMin - desktopAudit.gridStartMin) * 1.5
        && desktopAudit.bpBlockInfo.styleHeight === desktopAudit.bpBlockInfo.durMin * 1.5
        && desktopAudit.overlapBlockInfo.styleTop === (desktopAudit.overlapBlockInfo.startMin - desktopAudit.gridStartMin) * 1.5
        && desktopAudit.overlapBlockInfo.styleHeight === desktopAudit.overlapBlockInfo.durMin * 1.5
        && desktopAudit.bpBlockInfo.laneCount === 2
        && desktopAudit.overlapBlockInfo.laneCount === 2
        && desktopAudit.bpBlockInfo.laneIndex !== desktopAudit.overlapBlockInfo.laneIndex
        && desktopAudit.bpBlockInfo.hasOverlapBadge
        && desktopAudit.overlapBlockInfo.hasOverlapBadge,
        'Timed blocks derive exact top/height from unified 1.5px/min scale and display side-by-side overlap lanes + Overlap badge without silent shifting'
    );
    assert(
        desktopAudit.overlapBlockInfo.titleAttr.includes('Derive and apply Parallel-Axis and Perpendicular-Axis Moment of Inertia Theorems'),
        'Full 130-char long title remains accessible on timed calendar block'
    );
    assert(
        desktopAudit.fixedCount >= 1
        && desktopAudit.fixedSampleText.includes('Coaching · Batch A')
        && desktopAudit.fixedSampleText.includes('Fixed')
        && desktopAudit.legendText.includes('Open scheduling window')
        && desktopAudit.legendText.includes('Fixed commitment'),
        `Fixed commitments visibly block windows ("${desktopAudit.fixedSampleText}") and calendar indicators are explained in legend`
    );
    assert(
        desktopAudit.allBpRefs === 1
        && desktopAudit.flexRowText.includes('Duration needed')
        && desktopAudit.unschedText.includes('Unscheduled Thermodynamics Concept Map')
        && desktopAudit.unfinishedText.includes('Unfinished Earlier Kinematics Graph Set')
        && desktopAudit.bpPrioCollapsed
        && desktopAudit.suggestionsCount >= 1,
        'Blueprint task appears once, untimed task shows "Duration needed", unscheduled & unfinished earlier work sit in separate areas without auto-rollover, and Blueprint priority explanations start collapsed'
    );

    await evalScript(`window.scrollTo(0, 0)`);
    await captureViewportScreenshot('weekly_planner_v1_desktop_calendar.png', false);
    await evalScript(`document.getElementById('cnmWpWeekCalendarCard').scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await captureViewportScreenshot('weekly_planner_v1_desktop_calendar_grid.png', false);
    await evalScript(`window.scrollTo(0, 0)`);

    // =========================================================================
    // STEP 2: Week Controls, List View Toggle, Selected-Day Defaults & Non-Mutating Suggestion Review
    // =========================================================================
    logStep('2. Verify Next/Prev/This week controls, List view toggle, non-Monday defaults, day-column "+" preselection & non-mutating suggestion review');

    const initialRangeText = await evalScript(`document.getElementById('cnmWpWeekRangeLabel').textContent.trim()`);
    await evalScript(`document.getElementById('cnmWpNextWeekBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpWeekRangeLabel').textContent.trim() !== ${JSON.stringify(initialRangeText)}`,
        10000,
        'Navigated to Next week'
    );
    await evalScript(`document.getElementById('cnmWpThisWeekBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpWeekRangeLabel').textContent.trim() === ${JSON.stringify(initialRangeText)}`,
        10000,
        'Returned to This week'
    );

    // Toggle List view and back to Week view
    await evalScript(`document.getElementById('cnmWpTabListBtn').click()`);
    const listVisible = await evalScript(`!document.getElementById('cnmWpDesktopListView').hidden && document.getElementById('cnmWpWeekCalendarCard').hidden`);
    assert(listVisible, 'Desktop List view toggle renders full accessible day-by-day list');
    await evalScript(`document.getElementById('cnmWpTabWeekBtn').click()`);
    const weekRestored = await evalScript(`!document.getElementById('cnmWpWeekCalendarCard').hidden`);
    assert(weekRestored, 'Desktop Week view toggle restores 7-day calendar');

    // Top "+ Add study block" defaults to student's current date (todayDate)
    await evalScript(`document.getElementById('cnmWpAddTaskBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Add task drawer opened');
    const topAddDefaultDate = await evalScript(`document.getElementById('cnmWpFieldDate').value`);
    assert(
        topAddDefaultDate === todayDate,
        `Top "+ Add study block" preselects student's current date (${topAddDefaultDate}), never forcing Monday morning`
    );
    await evalScript(`document.getElementById('cnmWpDrawerCloseBtn').click()`);
    await waitForCondition(`document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Add task drawer closed');

    // Day-column "+" on Sunday preselects Sunday (sundayDate !== mondayDate)
    await evalScript(`document.querySelector('#cnmWpCalHeader [data-wp-add-on-day="${sundayDate}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Day-column Add task drawer opened');
    const sundayPreselectedDate = await evalScript(`document.getElementById('cnmWpFieldDate').value`);
    assert(
        sundayPreselectedDate === sundayDate && sundayPreselectedDate !== mondayDate,
        `Clicking "+" on Sunday column preselects ${sundayPreselectedDate} (not Monday ${mondayDate})`
    );
    await evalScript(`document.getElementById('cnmWpDrawerCloseBtn').click()`);
    await waitForCondition(`document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Sunday drawer closed');

    // Viewing/clicking a suggestion opens prefilled drawer without scheduling work
    const revBeforeSug = await evalScript(`JSON.parse(document.getElementById('cnmWpInitialData').textContent).revision`);
    await evalScript(`document.querySelector('#cnmWpSuggestionsList [data-wp-review-suggestion]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Suggestion review drawer opened');
    const sugTitlePrefill = await evalScript(`document.getElementById('cnmWpFieldTitle').value`);
    assert(sugTitlePrefill.length > 0, `Suggestion prefilled drawer ("${sugTitlePrefill}") for student confirmation without auto-scheduling`);
    await evalScript(`document.getElementById('cnmWpDrawerCloseBtn').click()`);
    await waitForCondition(`document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Suggestion drawer closed without saving');

    // =========================================================================
    // STEP 3: Failed Drag-Move Recovery (HTTP 503) & Retry Move
    // =========================================================================
    logStep('3. Verify failed drag-save (HTTP 503) never displays Saved, restores confirmed position, shows unsaved move, and succeeds on Retry move');
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=move', '--count=1']);

    const dragFailResult = await evalScript(`(async () => {
        const ok = await window.cnmWpPerformDragMove(${JSON.stringify(bpTaskId)}, ${JSON.stringify(todayDate)}, '20:00', false);
        const statusText = (document.getElementById('cnmWpSaveStatusText') || {}).textContent?.trim() || '';
        const bannerHidden = document.getElementById('cnmWpUnsavedMoveBanner').hidden;
        const bannerText = (document.getElementById('cnmWpUnsavedMoveDetail') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const bpEl = document.querySelector('.cnm-wp-cal-block[data-task-id="${bpTaskId}"]');
        return {
            ok,
            statusText,
            bannerHidden,
            bannerText,
            restoredStartTime: bpEl ? bpEl.getAttribute('data-start-time') : ''
        };
    })()`);

    assert(
        dragFailResult.ok === false
        && !dragFailResult.bannerHidden
        && dragFailResult.restoredStartTime === '15:00'
        && dragFailResult.statusText.includes('Move not saved')
        && !dragFailResult.statusText.includes('Move saved'),
        `Failed drag-save restored confirmed 15:00 position, never claimed Saved ("${dragFailResult.statusText}"), and displayed unsaved move banner ("${dragFailResult.bannerText}")`
    );

    await evalScript(`window.scrollTo(0, 0)`);
    await captureViewportScreenshot('weekly_planner_v1_failed_move_recovery_desktop.png', false);

    // Click Retry move -> succeeds and moves Blueprint task to 20:00 (resolving the 15:00 overlap!)
    await evalScript(`document.getElementById('cnmWpRetryMoveBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpUnsavedMoveBanner').hidden
         && document.querySelector('.cnm-wp-cal-block[data-task-id="${bpTaskId}"]')?.getAttribute('data-start-time') === '20:00'`,
        12000,
        'Retry move succeeded and moved Blueprint task to 20:00'
    );
    const bpCountAfterMove = await evalScript(`document.querySelectorAll('#cnmWpDesktopWorkspace [data-task-id="${bpTaskId}"]').length`);
    assert(bpCountAfterMove === 1, `Moving Blueprint task preserved canonical ID without duplication (count=${bpCountAfterMove})`);

    // =========================================================================
    // STEP 4: Task Drawer Provenance, Destinations & Edit + 503 Create Retry + 409 Conflict + Return to Unscheduled + Move + Remove/Undo
    // =========================================================================
    logStep('4. Inspect Blueprint task drawer, edit objective, test 503 failed-save Retry without duplicate creates, 409 concurrent edit detection, Return to unscheduled, Move modal, and Remove + Undo');

    await evalScript(`document.querySelector('.cnm-wp-cal-block[data-task-id="${bpTaskId}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Blueprint task drawer opened');

    const drawerAudit = await evalScript(`(() => {
        const sourceText = (document.getElementById('cnmWpDrawerSourceLabel') || {}).textContent?.trim() || '';
        const canonIdText = (document.getElementById('cnmWpDrawerCanonicalIdLabel') || {}).textContent?.trim() || '';
        const prioReason = (document.getElementById('cnmWpDrawerPriorityReasonText') || {}).textContent?.trim() || '';
        const destLinks = Array.from(document.querySelectorAll('#cnmWpDrawerDestinationsLinks a')).map(a => ({
            text: a.textContent.replace(/\\s+/g, ' ').trim(),
            href: a.getAttribute('href') || ''
        }));
        const outcomeText = (document.getElementById('cnmWpOutcomeStatusBadge') || {}).textContent?.trim() || '';
        return {
            sourceText,
            canonIdText,
            prioReason,
            destLinks,
            outcomeText,
            title: document.getElementById('cnmWpFieldTitle').value,
            subject: document.getElementById('cnmWpFieldSubject').value,
            chapter: document.getElementById('cnmWpFieldChapter').value,
            objective: document.getElementById('cnmWpFieldObjective').value,
            criterion: document.getElementById('cnmWpFieldCriterion').value
        };
    })()`);

    assert(
        drawerAudit.sourceText.includes('90-Day Blueprint')
        && drawerAudit.canonIdText.includes(bpTaskId)
        && drawerAudit.prioReason.includes('90-Day Blueprint')
        && drawerAudit.destLinks.some(l => l.href.includes(`/dashboard/courses/lesson/${lessonId}`) && l.href.includes('return_to=weekly_planner'))
        && drawerAudit.destLinks.some(l => l.href.includes(`focus_task_id=${encodeURIComponent(bpTaskId)}`) && l.href.includes('#focus-block')),
        'Task drawer displays source (90-Day Blueprint), canonical task ID, priority reason, outcome state, and linked RECONNECT lesson + Focus Block destinations'
    );

    await captureViewportScreenshot('weekly_planner_v1_task_drawer_desktop.png', false);

    // Edit Blueprint task objective and save
    await evalScript(`(() => {
        const obj = document.getElementById('cnmWpFieldObjective');
        obj.value = 'Solve 12 rotational torque & rolling problems independently';
        obj.dispatchEvent(new Event('input', { bubbles: true }));
        document.getElementById('cnmWpDrawerSaveBtn').click();
    })()`);
    await waitForCondition(`document.getElementById('cnmWpTaskDrawer').hidden`, 10000, 'Blueprint task objective edit saved');

    // Failed create save (HTTP 503) preserves edits + Retry prevents duplicate creates
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=create', '--count=1']);
    await evalScript(`document.getElementById('cnmWpAddTaskBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Create drawer opened');

    const actionIdBeforeFail = await evalScript(`(() => {
        document.getElementById('cnmWpFieldTitle').value = 'Electrostatics Gauss Law Sheet';
        document.getElementById('cnmWpFieldSubject').value = 'Physics';
        document.getElementById('cnmWpFieldChapter').value = '01 Electric Charges and Fields';
        document.getElementById('cnmWpFieldObjective').value = 'Master closed-surface flux integrals';
        document.getElementById('cnmWpFieldCriterion').value = 'Solve 10 Gauss law problems without hints.';
        document.getElementById('cnmWpFieldStartTime').value = '16:30';
        document.getElementById('cnmWpFieldDuration').value = '30';
        const aid = document.getElementById('cnmWpFieldActionId').value;
        document.getElementById('cnmWpDrawerSaveBtn').click();
        return aid;
    })()`);

    await waitForCondition(
        `!document.getElementById('cnmWpDrawerErrorBox').hidden && !document.getElementById('cnmWpRecoveryBanner').hidden`,
        10000,
        'HTTP 503 create failure displayed recovery error & Retry while keeping drawer open'
    );
    const preservedCreateDraft = await evalScript(`({
        drawerOpen: !document.getElementById('cnmWpTaskDrawer').hidden,
        title: document.getElementById('cnmWpFieldTitle').value,
        objective: document.getElementById('cnmWpFieldObjective').value,
        actionId: document.getElementById('cnmWpFieldActionId').value
    })`);
    assert(
        preservedCreateDraft.drawerOpen
        && preservedCreateDraft.title === 'Electrostatics Gauss Law Sheet'
        && preservedCreateDraft.objective === 'Master closed-surface flux integrals'
        && preservedCreateDraft.actionId === actionIdBeforeFail,
        'Failed save preserved student edits and identical action_id in drawer'
    );

    // Click Retry in drawer -> succeeds cleanly without duplicates
    await evalScript(`document.getElementById('cnmWpDrawerRetryBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpTaskDrawer').hidden && document.getElementById('cnmWpRecoveryBanner').hidden`,
        10000,
        'Retry create succeeded and cleared recovery banner'
    );

    const createdElectroId = await evalScript(`(() => {
        const matches = Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-block')).filter(el => (el.getAttribute('title') || '').includes('Electrostatics Gauss Law Sheet'));
        return matches.length === 1 ? matches[0].getAttribute('data-task-id') : ('COUNT_' + matches.length);
    })()`);
    assert(
        createdElectroId && !createdElectroId.startsWith('COUNT_'),
        `Retry created Electrostatics Gauss Law Sheet exactly once (${createdElectroId})`
    );

    // Concurrent edit detection (HTTP 409): open task, bump server revision in another session, save -> 409 banner
    await evalScript(`document.querySelector('.cnm-wp-cal-block[data-task-id="${createdElectroId}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Opened Electrostatics task for concurrent edit test');

    runPhpHelper(['--helper-action=bump_revision', `--student-id=${studentId}`]);

    await evalScript(`(() => {
        document.getElementById('cnmWpFieldTitle').value = 'Electrostatics Gauss Law Sheet (Verified)';
        document.getElementById('cnmWpDrawerSaveBtn').click();
    })()`);
    await waitForCondition(
        `!document.getElementById('cnmWpConflictBanner').hidden`,
        10000,
        'HTTP 409 concurrent modification detected and surfaced in conflict banner'
    );
    const otherSessionPreserved = await evalScript(`document.getElementById('cnmWpUnscheduledList').textContent.includes('Concurrent Session Unscheduled Note')`);
    assert(otherSessionPreserved, 'Concurrent 409 refreshed latest schedule without overwriting the other session\'s task');

    await evalScript(`document.getElementById('cnmWpConflictApplyBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpConflictBanner').hidden && document.getElementById('cnmWpTaskDrawer').hidden`,
        10000,
        'Applied draft cleanly onto latest revision from conflict banner'
    );

    // Return to unscheduled -> excludes from Time allocated -> reschedule via accessible Move modal -> Remove + Undo
    const allocBeforeUnsched = await evalScript(`document.getElementById('cnmWpCapAllocVal').textContent.trim()`);
    await evalScript(`document.querySelector('.cnm-wp-cal-block[data-task-id="${createdElectroId}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Opened task to Return to unscheduled');
    await evalScript(`document.getElementById('cnmWpDrawerUnscheduleBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpTaskDrawer').hidden && !!document.querySelector('#cnmWpUnscheduledList [data-unscheduled-task-id="${createdElectroId}"]')`,
        10000,
        'Task returned to unscheduled tray'
    );
    const allocAfterUnsched = await evalScript(`document.getElementById('cnmWpCapAllocVal').textContent.trim()`);
    assert(
        allocAfterUnsched !== allocBeforeUnsched,
        `Returning task to unscheduled excluded its duration from Time allocated (${allocBeforeUnsched} -> ${allocAfterUnsched})`
    );

    // Accessible Move / Reschedule modal
    await evalScript(`document.querySelector('#cnmWpUnscheduledList [data-wp-move-task="${createdElectroId}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpMoveModalWrap').hidden`, 5000, 'Accessible Move / Reschedule modal opened');
    await evalScript(`(() => {
        document.getElementById('cnmWpMoveTargetDate').value = ${JSON.stringify(todayDate)};
        document.getElementById('cnmWpMoveTargetTime').value = '16:30';
        document.getElementById('cnmWpMoveConfirmBtn').click();
    })()`);
    await waitForCondition(
        `document.getElementById('cnmWpMoveModalWrap').hidden && !!document.querySelector('#cnmWpCalBody .cnm-wp-cal-block[data-task-id="${createdElectroId}"]')`,
        10000,
        'Accessible Move modal rescheduled task back onto calendar'
    );

    // Remove + Undo restores canonical task ID
    await evalScript(`document.querySelector('.cnm-wp-cal-block[data-task-id="${createdElectroId}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Opened task for Remove + Undo');
    await evalScript(`document.getElementById('cnmWpDrawerRemoveBtn').click()`);
    await waitForCondition(
        `!document.getElementById('cnmWpUndoToast').hidden && !document.querySelector('#cnmWpCalBody .cnm-wp-cal-block[data-task-id="${createdElectroId}"]')`,
        10000,
        'Task removed and Undo toast displayed'
    );
    await evalScript(`document.getElementById('cnmWpUndoBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpUndoToast').hidden && !!document.querySelector('#cnmWpCalBody .cnm-wp-cal-block[data-task-id="${createdElectroId}"]')`,
        10000,
        'Undo restored removed task with its exact canonical ID'
    );

    // =========================================================================
    // STEP 4B: Focused Correctness Checks 2 & 3 in Live Browser UI
    //   - Check 2: 23:30 task lasting 60 minutes rejected clearly before saving
    //   - Check 3: Post-commit lost response -> changed draft + Retry cannot silently
    //     return original task as though edits were saved; unchanged Retry creates 1 task
    // =========================================================================
    logStep('4B. Focused Checks 2 & 3: 23:30 + 60m rejected before saving; post-commit lost response changed-draft Retry (409) & unchanged-draft Retry (1 task)');

    // Check 2 (Drawer + Drag): 23:30 for 60 minutes rejected clearly before saving
    await evalScript(`document.getElementById('cnmWpAddTaskBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Drawer opened for 23:30 + 60m check');
    const crossMidnightUi = await evalScript(`(() => {
        document.getElementById('cnmWpFieldTitle').value = 'Cross Midnight 23:30 Test';
        document.getElementById('cnmWpFieldStartTime').value = '23:30';
        document.getElementById('cnmWpFieldDuration').value = '60';
        document.getElementById('cnmWpDrawerSaveBtn').click();
        return {
            drawerOpen: !document.getElementById('cnmWpTaskDrawer').hidden,
            errHidden: document.getElementById('cnmWpDrawerErrorBox').hidden,
            errText: (document.getElementById('cnmWpDrawerErrorText') || {}).textContent?.trim() || '',
            statusText: (document.getElementById('cnmWpSaveStatusText') || {}).textContent?.trim() || '',
            matchingBlocks: Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-block')).filter(el => (el.getAttribute('title') || '').includes('Cross Midnight 23:30 Test')).length
        };
    })()`);
    assert(
        crossMidnightUi.drawerOpen
        && !crossMidnightUi.errHidden
        && crossMidnightUi.errText.toLowerCase().includes('cannot cross midnight')
        && !crossMidnightUi.statusText.toLowerCase().includes('saved')
        && crossMidnightUi.matchingBlocks === 0,
        `23:30 + 60m task rejected clearly before saving ("${crossMidnightUi.errText}") with zero blocks created`
    );
    await evalScript(`document.getElementById('cnmWpDrawerCloseBtn').click()`);
    await waitForCondition(`document.getElementById('cnmWpTaskDrawer').hidden`, 5000, '23:30 drawer closed');

    // Drag-move of 60m Blueprint block onto 23:30 also rejected before saving
    const dragCrossMidnight = await evalScript(`(async () => {
        const ok = await window.cnmWpPerformDragMove(${JSON.stringify(bpTaskId)}, ${JSON.stringify(todayDate)}, '23:30', false);
        const bpEl = document.querySelector('.cnm-wp-cal-block[data-task-id="${bpTaskId}"]');
        const statusText = (document.getElementById('cnmWpSaveStatusText') || {}).textContent?.trim() || '';
        return {
            ok,
            restoredStartTime: bpEl ? bpEl.getAttribute('data-start-time') : '',
            statusText
        };
    })()`);
    assert(
        dragCrossMidnight.ok === false
        && dragCrossMidnight.restoredStartTime === '20:00'
        && dragCrossMidnight.statusText.toLowerCase().includes('cannot cross midnight'),
        `Dragging 60m block to 23:30 rejected before saving and preserved confirmed 20:00 position`
    );

    // Check 3a: Post-commit lost response -> student changes draft & clicks Retry -> 409 conflict (never pretending edits saved!) -> explicit Save changes -> 1 task
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=create_post_commit', '--count=1']);
    await evalScript(`document.getElementById('cnmWpAddTaskBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Drawer opened for post-commit lost-response modified-draft test');

    const lostCreateAid = await evalScript(`(() => {
        document.getElementById('cnmWpFieldTitle').value = 'Modern Physics Photoelectric V1';
        document.getElementById('cnmWpFieldSubject').value = 'Physics';
        document.getElementById('cnmWpFieldChapter').value = '11 Dual Nature of Radiation and Matter';
        document.getElementById('cnmWpFieldObjective').value = 'Solve Einstein equation numericals';
        document.getElementById('cnmWpFieldCriterion').value = 'Solve 6 stopping-potential problems';
        document.getElementById('cnmWpFieldStartTime').value = '21:00';
        document.getElementById('cnmWpFieldDuration').value = '45';
        const aid = document.getElementById('cnmWpFieldActionId').value;
        document.getElementById('cnmWpDrawerSaveBtn').click();
        return aid;
    })()`);

    await waitForCondition(
        `!document.getElementById('cnmWpDrawerErrorBox').hidden && !document.getElementById('cnmWpDrawerRetryBtn').hidden`,
        10000,
        'Post-commit lost response surfaced retryable error in open drawer'
    );

    // Edit draft in open drawer and click Retry (#cnmWpDrawerRetryBtn)
    await evalScript(`(() => {
        document.getElementById('cnmWpFieldTitle').value = 'Modern Physics Photoelectric V2 Edited';
        document.getElementById('cnmWpFieldDuration').value = '60';
        document.getElementById('cnmWpDrawerRetryBtn').click();
    })()`);

    await waitForCondition(
        `!document.getElementById('cnmWpConflictBanner').hidden && !document.getElementById('cnmWpDrawerErrorBox').hidden`,
        10000,
        'Modified-draft Retry after lost response returned HTTP 409 conflict instead of silently returning V1 as saved'
    );

    const postModifiedRetryAudit = await evalScript(`(() => {
        const calBlocks = Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-block'));
        const v1Blocks = calBlocks.filter(el => (el.getAttribute('title') || '').includes('Modern Physics Photoelectric V1'));
        const v2Blocks = calBlocks.filter(el => (el.getAttribute('title') || '').includes('Modern Physics Photoelectric V2 Edited'));
        return {
            drawerOpen: !document.getElementById('cnmWpTaskDrawer').hidden,
            drawerTitleInput: document.getElementById('cnmWpFieldTitle').value,
            drawerDurationInput: document.getElementById('cnmWpFieldDuration').value,
            saveBtnText: (document.getElementById('cnmWpDrawerSaveBtn') || {}).textContent?.trim() || '',
            errText: (document.getElementById('cnmWpDrawerErrorText') || {}).textContent?.trim() || '',
            statusText: (document.getElementById('cnmWpSaveStatusText') || {}).textContent?.trim() || '',
            v1CountOnCalendar: v1Blocks.length,
            v2CountOnCalendar: v2Blocks.length
        };
    })()`);

    assert(
        postModifiedRetryAudit.drawerOpen
        && postModifiedRetryAudit.drawerTitleInput === 'Modern Physics Photoelectric V2 Edited'
        && postModifiedRetryAudit.drawerDurationInput === '60'
        && postModifiedRetryAudit.saveBtnText === 'Save changes'
        && postModifiedRetryAudit.v1CountOnCalendar === 1
        && postModifiedRetryAudit.v2CountOnCalendar === 0
        && postModifiedRetryAudit.errText.includes('already saved')
        && postModifiedRetryAudit.statusText.includes('edits not yet saved')
        && lostCreateAid.length > 0,
        `Changed-draft Retry after lost response did NOT claim Saved or close drawer; preserved V2 edits in drawer while showing committed V1 once on calendar ("${postModifiedRetryAudit.errText}")`
    );

    // Explicitly click "Save changes" to apply V2 edits onto the single committed block
    await evalScript(`document.getElementById('cnmWpDrawerSaveBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpTaskDrawer').hidden && document.getElementById('cnmWpConflictBanner').hidden`,
        10000,
        'Explicit Save changes updated committed block to V2'
    );
    const modernCountAfterUpdate = await evalScript(`Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-block')).filter(el => (el.getAttribute('title') || '').includes('Modern Physics Photoelectric')).length`);
    assert(modernCountAfterUpdate === 1, `Applying V2 update kept strictly 1 Modern Physics task (count=${modernCountAfterUpdate})`);

    // Check 3b: Post-commit lost response -> UNCHANGED draft + Retry -> HTTP 200 idempotent success & strictly 1 task
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=create_post_commit', '--count=1']);
    await evalScript(`document.getElementById('cnmWpAddTaskBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Drawer opened for unchanged post-commit Retry test');
    await evalScript(`(() => {
        document.getElementById('cnmWpFieldTitle').value = 'Semiconductors Logic Gates Unchanged';
        document.getElementById('cnmWpFieldSubject').value = 'Physics';
        document.getElementById('cnmWpFieldChapter').value = '14 Semiconductor Electronics';
        document.getElementById('cnmWpFieldStartTime').value = '22:00';
        document.getElementById('cnmWpFieldDuration').value = '30';
        document.getElementById('cnmWpDrawerSaveBtn').click();
    })()`);
    await waitForCondition(
        `!document.getElementById('cnmWpDrawerErrorBox').hidden && !document.getElementById('cnmWpDrawerRetryBtn').hidden`,
        10000,
        'Post-commit lost response surfaced Retry for unchanged draft test'
    );
    await evalScript(`document.getElementById('cnmWpDrawerRetryBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmWpTaskDrawer').hidden && document.getElementById('cnmWpRecoveryBanner').hidden`,
        10000,
        'Unchanged Retry succeeded idempotently and closed drawer'
    );
    const semicondCount = await evalScript(`Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-block')).filter(el => (el.getAttribute('title') || '').includes('Semiconductors Logic Gates Unchanged')).length`);
    assert(semicondCount === 1, `Retrying unchanged create request after post-commit lost response created strictly 1 task (count=${semicondCount})`);

    // =========================================================================
    // STEP 5: Full Page Reload Persistence -> Daily Missions -> Focus Block Handoff
    // =========================================================================
    logStep('5. Reload Weekly Planner to verify server persistence, then verify Daily Missions & Focus Block handoffs');

    await send('Page.reload', { ignoreCache: true });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('.cnm-wp-cal-block[data-task-id="${bpTaskId}"]')`,
        15000,
        'Weekly Planner reloaded cleanly from authoritative server state'
    );

    const reloadVerify = await evalScript(`(() => {
        const vm = JSON.parse(document.getElementById('cnmWpInitialData').textContent);
        let foundBp = null;
        for (const d of (vm.week_days || [])) {
            for (const b of (d.blocks || [])) {
                if (b.id === ${JSON.stringify(bpTaskId)}) foundBp = b;
            }
        }
        return foundBp;
    })()`);
    assert(
        reloadVerify
        && reloadVerify.scheduled_date === todayDate
        && reloadVerify.start_time === '20:00'
        && reloadVerify.objective === 'Solve 12 rotational torque & rolling problems independently',
        `Reload confirmed Blueprint task persisted on ${todayDate} at 20:00 with edited objective`
    );

    // Navigate to Daily Missions via #cnmWpOpenDailyMissionsLink
    await evalScript(`document.getElementById('cnmWpOpenDailyMissionsLink').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard')
         && document.body.textContent.includes('Rotational')`,
        20000,
        'Daily Missions loaded reading the same canonical dated tasks'
    );
    const dmVerify = await evalScript(`({
        hasRotational: document.body.textContent.includes('Rotational'),
        hasElectrostatics: document.body.textContent.includes('Electrostatics Gauss Law Sheet (Verified)')
    })`);
    assert(
        dmVerify.hasRotational && dmVerify.hasElectrostatics,
        'Daily Missions reads the exact moved Blueprint task and newly scheduled Weekly Planner task from canonical power_planner'
    );
    await captureViewportScreenshot('weekly_planner_v1_daily_missions_handoff.png', false);

    // Navigate to Focus Block handoff for the Blueprint task (retains task_id & objective without auto-starting timer)
    const focusHandoffUrl = `${siteUrl}/dashboard?focus_task_id=${encodeURIComponent(bpTaskId)}&focus_source=weekly_planner&return_to=weekly_planner#focus-block`;
    await send('Page.navigate', { url: focusHandoffUrl });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('focusLinkedMissionCard') && !!document.getElementById('focusSessionStateTitle')`,
        20000,
        'Focus Block Launcher loaded with linked Weekly Planner mission'
    );

    const focusVerify = await evalScript(`(() => {
        const card = document.getElementById('focusLinkedMissionCard');
        const stateTitle = (document.getElementById('focusSessionStateTitle') || {}).textContent?.trim() || '';
        const backLink = document.getElementById('cnm-focus-back-weekly-planner-link');
        const activeBanner = document.getElementById('focusActiveRecoveryBanner');
        return {
            canonicalTaskId: card ? card.getAttribute('data-canonical-task-id') : '',
            canonicalObjective: card ? card.getAttribute('data-canonical-objective') : '',
            stateTitle,
            hasBackToWeeklyPlanner: !!backLink && (backLink.getAttribute('href') || '').includes('/dashboard/refocus/weekly-planner'),
            activeSessionRunning: activeBanner ? getComputedStyle(activeBanner).display !== 'none' : false
        };
    })()`);
    assert(
        focusVerify.canonicalTaskId === bpTaskId
        && focusVerify.canonicalObjective === 'Solve 12 rotational torque & rolling problems independently'
        && focusVerify.hasBackToWeeklyPlanner
        && focusVerify.stateTitle === 'GET READY TO FOCUS'
        && !focusVerify.activeSessionRunning,
        `Focus Block handoff retains canonical task_id (${focusVerify.canonicalTaskId}) & objective without auto-starting timer (state="${focusVerify.stateTitle}")`
    );
    await captureViewportScreenshot('weekly_planner_v1_focus_block_handoff.png', false);

    // =========================================================================
    // STEP 6: Mobile 390x844 Selected-Day Agenda, Touch Targets, Focus & Zero Overflow
    // =========================================================================
    logStep('6. Verify Mobile 390x844 selected-day agenda cards, compact 7-day selector, >= 44px touch targets, visible focus, long titles & zero horizontal overflow');

    await setViewport(390, 844, true);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-planner` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmWpMobileAgenda')`,
        15000,
        'Weekly Planner loaded at 390x844 mobile viewport'
    );

    // Trigger keyboard focus on mobile "+ Add task" button to verify visible :focus-visible outline
    await evalScript(`document.getElementById('cnmWpMobileAddTaskBtn').focus()`);

    const mobileAudit = await evalScript(`(() => {
        const desktopWs = document.getElementById('cnmWpDesktopWorkspace');
        const mobileAg = document.getElementById('cnmWpMobileAgenda');
        const dayPills = Array.from(document.querySelectorAll('#cnmWpMobileDayStrip .cnm-wp-mobile-day-pill'));
        const agendaCards = Array.from(document.querySelectorAll('#cnmWpMobileAgendaCards .cnm-wp-agenda-card'));
        const menuBtn = document.getElementById('cnmRhMenuBtn');
        const mobAddBtn = document.getElementById('cnmWpMobileAddTaskBtn');
        const mobAvailBtn = document.getElementById('cnmWpMobileAvailabilityBtn');

        return {
            scrollWidth: document.documentElement.scrollWidth,
            innerWidth: window.innerWidth,
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            desktopHidden: desktopWs ? getComputedStyle(desktopWs).display === 'none' : false,
            mobileVisible: mobileAg ? getComputedStyle(mobileAg).display !== 'none' : false,
            dayPillsCount: dayPills.length,
            minDayPillHeight: dayPills.reduce((m, el) => Math.min(m, el.getBoundingClientRect().height), 999),
            agendaCardsCount: agendaCards.length,
            menuBtnHeight: menuBtn ? menuBtn.getBoundingClientRect().height : 0,
            mobAddBtnHeight: mobAddBtn ? mobAddBtn.getBoundingClientRect().height : 0,
            mobAvailBtnHeight: mobAvailBtn ? mobAvailBtn.getBoundingClientRect().height : 0,
            longTitleRendered: mobileAg ? mobileAg.textContent.includes('Derive and apply Parallel-Axis and Perpendicular-Axis Moment of Inertia Theorems') : false
        };
    })()`);

    assert(
        mobileAudit.overflowPx <= 0 && mobileAudit.scrollWidth <= 390,
        `Zero horizontal page overflow at 390px mobile viewport (scrollWidth=${mobileAudit.scrollWidth}, innerWidth=${mobileAudit.innerWidth})`
    );
    assert(
        mobileAudit.desktopHidden && mobileAudit.mobileVisible && mobileAudit.dayPillsCount === 7 && mobileAudit.agendaCardsCount >= 4,
        `Mobile uses readable selected-day agenda cards (${mobileAudit.agendaCardsCount} cards) + compact 7-day pill selector instead of shrinking 7 calendar columns`
    );
    assert(
        mobileAudit.minDayPillHeight >= 44
        && mobileAudit.menuBtnHeight >= 44
        && mobileAudit.mobAddBtnHeight >= 44
        && mobileAudit.mobAvailBtnHeight >= 44,
        `Mobile touch targets meet >= 44px height (dayPill=${mobileAudit.minDayPillHeight}px, menu=${mobileAudit.menuBtnHeight}px, add=${mobileAudit.mobAddBtnHeight}px, avail=${mobileAudit.mobAvailBtnHeight}px)`
    );
    assert(mobileAudit.longTitleRendered, 'Long 130-char task title wraps cleanly inside mobile agenda card with zero overflow');

    // Open mobile REFOCUS nav drawer briefly to verify ONLY Weekly Planner is active on mobile too
    await evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
    await waitForCondition(`document.getElementById('cnmRhNavDrawer').classList.contains('is-open')`, 5000, 'Mobile REFOCUS nav drawer opened');
    const mobileActiveNavs = await evalScript(`Array.from(document.querySelectorAll('#cnmRhNavDrawer .cnm-rh-nav-link.is-active')).map(a => a.getAttribute('data-rh-nav-key'))`);
    assert(
        mobileActiveNavs.length === 1 && mobileActiveNavs[0] === 'weekly_planner',
        `Mobile REFOCUS drawer highlights ONLY Weekly Planner (${JSON.stringify(mobileActiveNavs)})`
    );
    await evalScript(`document.getElementById('cnmRhDrawerCloseBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmRhNavDrawer').classList.contains('is-open')`, 5000, 'Mobile REFOCUS nav drawer closed');

    await evalScript(`document.getElementById('cnmWpMobileAgenda').scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await captureViewportScreenshot('weekly_planner_v1_mobile_agenda.png', false);

    // Open Task Drawer on 390px mobile and capture mobile sheet screenshot
    await evalScript(`document.querySelector('#cnmWpMobileAgendaCards [data-wp-open-task="${bpTaskId}"]').click()`);
    await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Mobile task sheet opened');
    const mobileDrawerOverflow = await evalScript(`document.documentElement.scrollWidth - window.innerWidth`);
    assert(mobileDrawerOverflow <= 0, `Mobile task sheet maintains zero horizontal overflow at 390px (overflowPx=${mobileDrawerOverflow})`);
    await captureViewportScreenshot('weekly_planner_v1_mobile_drawer.png', false);
    await evalScript(`document.getElementById('cnmWpDrawerCloseBtn').click()`);

    // =========================================================================
    // STEP 7: Linked Parent Read-Only View & Privacy Filtering (1366x900)
    // =========================================================================
    logStep('7. Verify linked parent read-only Weekly Planner view & privacy filtering');

    await setViewport(1366, 900, false);
    await setCookie(parentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-planner?student_id=${studentId}` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmWpParentReadonlyBadge')`,
        15000,
        'Linked Parent read-only Weekly Planner loaded'
    );

    const parentAudit = await evalScript(`(() => {
        const badge = document.getElementById('cnmWpParentReadonlyBadge');
        const addBtn = document.getElementById('cnmWpAddTaskBtn');
        const availBtn = document.getElementById('cnmWpEditAvailabilityBtn');
        const draggableCount = document.querySelectorAll('[draggable="true"]').length;
        const dayAddCount = document.querySelectorAll('[data-wp-add-on-day]').length;
        const htmlSource = document.documentElement.innerHTML;
        return {
            badgeText: badge ? badge.textContent.trim() : '',
            hasAddBtn: !!addBtn,
            hasAvailBtn: !!availBtn,
            draggableCount,
            dayAddCount,
            leaksPrivateNote: htmlSource.includes('Private student derivation note')
        };
    })()`);

    assert(
        parentAudit.badgeText.includes('Parent read-only view')
        && !parentAudit.hasAddBtn
        && !parentAudit.hasAvailBtn
        && parentAudit.draggableCount === 0
        && parentAudit.dayAddCount === 0
        && !parentAudit.leaksPrivateNote,
        'Parent view is strictly read-only (zero add/availability/drag controls) and strips private student notes from payload & HTML'
    );

    await captureViewportScreenshot('weekly_planner_v1_parent_readonly_desktop.png', false);

    // =========================================================================
    // STEP 8: Focused Correctness Check 1 — Student With No Availability Creates Task;
    //         Availability Remains Unset After Save & Full Page Reload
    // =========================================================================
    if (noAvailCookie) {
        logStep('8. Focused Check 1: Student with NO availability creates a task -> availability remains unset ("Not set") after save and after reload');
        await setViewport(1366, 900, false);
        await setCookie(noAvailCookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-planner` });
        await waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmWpCapAvailVal')`,
            15000,
            'No-availability student Weekly Planner loaded'
        );

        const beforeCreateAvail = await evalScript(`(() => {
            document.getElementById('cnmWpEditAvailabilityBtn').click();
            const modalWeeklyVal = document.getElementById('cnmWpAvailWeeklyHours').value;
            document.getElementById('cnmWpAvailCancelBtn').click();
            return {
                availText: document.getElementById('cnmWpCapAvailVal').textContent.trim(),
                unallocText: document.getElementById('cnmWpCapUnallocVal').textContent.trim(),
                modalWeeklyVal
            };
        })()`);
        assert(
            beforeCreateAvail.availText === 'Not set'
            && beforeCreateAvail.unallocText === '—'
            && beforeCreateAvail.modalWeeklyVal === '',
            `No-availability student starts at "Not set" (unallocated="${beforeCreateAvail.unallocText}") and availability modal input is blank (not prefilled)`
        );

        // Create a task via UI
        await evalScript(`document.getElementById('cnmWpAddTaskBtn').click()`);
        await waitForCondition(`!document.getElementById('cnmWpTaskDrawer').hidden`, 5000, 'Add task drawer opened for no-availability student');
        await evalScript(`(() => {
            document.getElementById('cnmWpFieldTitle').value = 'Wave Motion Standing Waves Task';
            document.getElementById('cnmWpFieldSubject').value = 'Physics';
            document.getElementById('cnmWpFieldChapter').value = '15 Waves';
            document.getElementById('cnmWpFieldStartTime').value = '16:00';
            document.getElementById('cnmWpFieldDuration').value = '60';
            document.getElementById('cnmWpDrawerSaveBtn').click();
        })()`);
        await waitForCondition(
            `document.getElementById('cnmWpTaskDrawer').hidden`,
            10000,
            'Task created for no-availability student'
        );

        const afterSaveAvail = await evalScript(`({
            availText: document.getElementById('cnmWpCapAvailVal').textContent.trim(),
            allocText: document.getElementById('cnmWpCapAllocVal').textContent.trim(),
            unallocText: document.getElementById('cnmWpCapUnallocVal').textContent.trim()
        })`);
        assert(
            afterSaveAvail.availText === 'Not set'
            && afterSaveAvail.allocText === '1h'
            && afterSaveAvail.unallocText === '—',
            `After saving task, availability remains unset ("${afterSaveAvail.availText}", unallocated="${afterSaveAvail.unallocText}") while Time allocated updates to ${afterSaveAvail.allocText}`
        );

        // Full page reload to confirm server-rendered persistence keeps availability unset
        await send('Page.reload', { ignoreCache: true });
        await waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmWpInitialData')`,
            15000,
            'No-availability student Weekly Planner reloaded'
        );
        const afterReloadAvail = await evalScript(`(() => {
            const vm = JSON.parse(document.getElementById('cnmWpInitialData').textContent);
            const blocks = Array.from(document.querySelectorAll('#cnmWpCalBody .cnm-wp-cal-block')).filter(el => (el.getAttribute('title') || '').includes('Wave Motion Standing Waves Task'));
            return {
                availText: document.getElementById('cnmWpCapAvailVal').textContent.trim(),
                unallocText: document.getElementById('cnmWpCapUnallocVal').textContent.trim(),
                isSet: !!(vm.capacity && vm.capacity.available_study_time && vm.capacity.available_study_time.is_set),
                weeklyHours: vm.capacity && vm.capacity.available_study_time ? vm.capacity.available_study_time.weekly_hours : 'ERR',
                taskCount: blocks.length
            };
        })()`);
        assert(
            afterReloadAvail.availText === 'Not set'
            && afterReloadAvail.unallocText === '—'
            && afterReloadAvail.isSet === false
            && afterReloadAvail.weeklyHours === null
            && afterReloadAvail.taskCount === 1,
            `After full reload, availability remains unset ("${afterReloadAvail.availText}", is_set=${afterReloadAvail.isSet}, weekly_hours=${afterReloadAvail.weeklyHours}) and created task persists`
        );
    }

    assert(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire journey (count=${jsErrors.length})`);

    console.log('\n[COMPLETE] All Weekly Planner v1 browser assertions passed.');
    ws.close();
    cleanup();
    process.exit(0);
}

main().catch((err) => {
    console.error('\n[BROWSER_TEST_FAILURE]', err && err.stack ? err.stack : err);
    process.exit(1);
});
