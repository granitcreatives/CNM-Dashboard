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
    let planWeekCookie = '';
    let parentCookie = '';
    let studentId = '';
    let bpTaskId = '';
    let longTaskId = '';
    let draftTaskId = '';
    let untimedTaskId = '';
    let doneTaskId = '';
    let overdueTaskId = '';
    let unschedTaskId = '';
    let lessonId = '';
    let todayDate = '';
    let yesterdayDate = '';
    let tomorrowDate = '';
    let dayAfterDate = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--no-avail-cookie') noAvailCookie = args[++i];
        if (args[i] === '--no-avail-student-id') noAvailStudentId = args[++i];
        if (args[i] === '--plan-week-cookie') planWeekCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--bp-task-id') bpTaskId = args[++i];
        if (args[i] === '--long-task-id') longTaskId = args[++i];
        if (args[i] === '--draft-task-id') draftTaskId = args[++i];
        if (args[i] === '--untimed-task-id') untimedTaskId = args[++i];
        if (args[i] === '--done-task-id') doneTaskId = args[++i];
        if (args[i] === '--overdue-task-id') overdueTaskId = args[++i];
        if (args[i] === '--unsched-task-id') unschedTaskId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--today-date') todayDate = args[++i];
        if (args[i] === '--yesterday-date') yesterdayDate = args[++i];
        if (args[i] === '--tomorrow-date') tomorrowDate = args[++i];
        if (args[i] === '--day-after-date') dayAfterDate = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_daily_missions_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9248;

    console.log(JSON.stringify({
        step: 'init_daily_missions_v1_browser_journey',
        siteUrl,
        studentId,
        bpTaskId,
        todayDate,
        yesterdayDate,
        tomorrowDate,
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
        console.error('FATAL: Inner journey deadline (165s) exceeded in RefocusDailyMissionsBrowserTest.js');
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
            if (rUrl.includes('/wp-json/cnm-dashboard/') || rUrl.includes('/dashboard/refocus')) {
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

    async function captureScreenshot(filename, fullPage = false) {
        await new Promise(r => setTimeout(r, 250));
        const dims = await evalScript(`({
            w: window.innerWidth,
            h: window.innerHeight,
            fullH: Math.max(window.innerHeight, Math.min(2800, document.documentElement.scrollHeight))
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
    // STEP 1: REFOCUS Home + #daily-missions Alias -> Desktop 1366x900 Audit
    // =========================================================================
    logStep('1. Student opens REFOCUS Home + /dashboard#daily-missions alias -> lands on /dashboard/refocus/daily-missions (1366x900)');
    await setViewport(1366, 900, false);
    await setCookie(studentCookie);

    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('[data-rh-nav-key="daily_missions"]')`,
        15000,
        'REFOCUS Home loaded with Daily Missions nav link'
    );
    const dmHref = await evalScript(`document.querySelector('[data-rh-nav-key="daily_missions"]').getAttribute('href')`);
    assert(
        dmHref && dmHref.includes('/dashboard/refocus/daily-missions'),
        `REFOCUS Home nav links directly to standalone /dashboard/refocus/daily-missions (${dmHref})`
    );

    // Verify /dashboard#daily-missions hash alias routes cleanly to /dashboard/refocus/daily-missions
    await send('Page.navigate', { url: `${siteUrl}/dashboard#daily-missions` });
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/refocus/daily-missions')
         && !!document.getElementById('cnmDmShell')
         && !document.getElementById('cnmDmNextMissionSection').hidden`,
        20000,
        'Standalone Daily Missions v1 desktop page rendered via #daily-missions alias'
    );

    // Dispatch real keyboard Tab to verify visible :focus-visible outline & accessible navigation
    await evalScript(`document.getElementById('cnmDmPrevDayBtn').focus()`);
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9, nativeVirtualKeyCode: 9 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9, nativeVirtualKeyCode: 9 });

    const desktopAudit = await evalScript(`(() => {
        const activeNavs = Array.from(document.querySelectorAll('#cnmDmShell .cnm-rh-rail .cnm-rh-nav-link.is-active'));
        const bodyStyle = getComputedStyle(document.body);
        const focusedEl = document.activeElement;
        const focusStyle = focusedEl ? getComputedStyle(focusedEl) : null;

        // Summary metrics separation
        const allocVal = document.getElementById('cnmDmAllocatedValue')?.textContent.trim() || '';
        const allocDetail = document.getElementById('cnmDmAllocatedDetail')?.textContent.trim() || '';
        const recVal = document.getElementById('cnmDmRecordedValue')?.textContent.trim() || '';
        const compVal = document.getElementById('cnmDmCompletedValue')?.textContent.trim() || '';
        const pctText = document.getElementById('cnmDmCompletionPctLabel')?.textContent.trim() || '';
        const availVal = document.getElementById('cnmDmAvailabilityValue')?.textContent.trim() || '';

        // Progress bar mathematical ratio check
        const trackRect = document.getElementById('cnmDmCompletionProgressbar').getBoundingClientRect();
        const fillRect = document.getElementById('cnmDmCompletionBarFill').getBoundingClientRect();
        const barRatioPct = trackRect.width > 0 ? Math.round((fillRect.width / trackRect.width) * 1000) / 10 : 0;
        const parsedLabelPct = parseFloat(pctText.replace('%', ''));

        // Touch target check (>= 44px height) across main interactive buttons
        const touchControls = [
            document.getElementById('cnmDmPrevDayBtn'),
            document.getElementById('cnmDmTodayBtn'),
            document.getElementById('cnmDmNextDayBtn'),
            document.getElementById('cnmDmAddMissionBtn'),
            document.getElementById('cnmDmOpenWeeklyPlannerLink'),
            document.getElementById('cnmDmOverdueSummaryToggle'),
            ...Array.from(document.querySelectorAll('#cnmDmNextMissionContainer .cnm-dm-btn'))
        ].filter(Boolean);
        const minTouchHeight = Math.min(...touchControls.map(el => Math.round(el.getBoundingClientRect().height)));

        const summaryRect = document.getElementById('cnmDmSummaryStrip').getBoundingClientRect();
        const nextSectionRect = document.getElementById('cnmDmNextMissionSection').getBoundingClientRect();

        // Long-title wrapping check (165+ chars must wrap onto >= 2 lines without horizontal overflow/ellipsis)
        const longCard = document.querySelector('[data-mission-id="${longTaskId}"]');
        const longTitleEl = longCard ? longCard.querySelector('.cnm-dm-mission-title') : null;
        const longTitleStyle = longTitleEl ? getComputedStyle(longTitleEl) : null;
        const longTitleRect = longTitleEl ? longTitleEl.getBoundingClientRect() : null;
        const longLineHeight = longTitleStyle ? parseFloat(longTitleStyle.lineHeight) || 22 : 22;

        // Destination buttons check
        const nextCard = document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"]');
        const nextActionLabels = nextCard ? Array.from(nextCard.querySelectorAll('.cnm-dm-actions-primary .cnm-dm-btn')).map(b => b.textContent.trim()) : [];

        const draftCard = document.querySelector('[data-mission-id="${draftTaskId}"]');
        const draftBtns = draftCard ? Array.from(draftCard.querySelectorAll('.cnm-dm-btn')).map(b => b.textContent.trim()) : [];
        const draftHasMissingNote = draftCard ? !!draftCard.querySelector('[data-missing-destination="1"]') : false;

        const untimedCard = document.querySelector('[data-mission-id="${untimedTaskId}"]');
        const untimedText = untimedCard ? untimedCard.textContent : '';

        const unschedCard = document.querySelector('#cnmDmUnscheduledList [data-mission-id="${unschedTaskId}"]');
        const unschedBtns = unschedCard ? Array.from(unschedCard.querySelectorAll('.cnm-dm-btn')).map(b => b.textContent.trim()) : [];

        return {
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            docScrollHeight: document.documentElement.scrollHeight,
            viewportHeight: window.innerHeight,
            activeNavCount: activeNavs.length,
            activeNavKey: activeNavs[0] ? activeNavs[0].getAttribute('data-rh-nav-key') : '',
            activeAriaCurrent: activeNavs[0] ? activeNavs[0].getAttribute('aria-current') : '',
            bodyBg: bodyStyle.backgroundColor,
            focusedId: focusedEl ? focusedEl.id : '',
            focusOutlineStyle: focusStyle ? focusStyle.outlineStyle : '',
            focusOutlineWidth: focusStyle ? parseFloat(focusStyle.outlineWidth) : 0,
            relativeBadge: document.getElementById('cnmDmRelativeBadge')?.textContent.trim() || '',
            tzBadge: document.getElementById('cnmDmTimezoneBadge')?.textContent.trim() || '',
            allocVal,
            allocDetail,
            recVal,
            compVal,
            pctText,
            barRatioPct,
            parsedLabelPct,
            availVal,
            minTouchHeight,
            summaryHeightPx: Math.round(summaryRect.height),
            nextMissionTopPx: Math.round(nextSectionRect.top),
            nextMissionBottomPx: Math.round(nextSectionRect.bottom),
            overdueVisible: !document.getElementById('cnmDmOverdueSection').hidden,
            overdueCollapsedByDefault: document.getElementById('cnmDmOverdueDetails')?.open === false,
            overdueCountBadgeText: document.getElementById('cnmDmOverdueCountBadge')?.textContent.trim() || '',
            overdueId: document.querySelector('#cnmDmOverdueList [data-mission-id]')?.getAttribute('data-mission-id') || '',
            nextActionLabels,
            draftBtns,
            draftHasMissingNote,
            untimedHasRevisionBtn: untimedText.includes('Open revision'),
            untimedShowsUntimedPill: untimedText.includes('Untimed'),
            unschedHasStartTest: unschedBtns.includes('Start test'),
            completedDetailsOpen: document.getElementById('cnmDmCompletedDetails')?.open === true,
            longTitleFullText: longTitleEl ? longTitleEl.textContent.trim() : '',
            longTitleLines: longTitleRect ? (longTitleRect.height / longLineHeight) : 0,
            longTitleOverflowStyle: longTitleStyle ? longTitleStyle.textOverflow : ''
        };
    })()`);

    assert(desktopAudit.overflowPx <= 0, `Zero horizontal overflow at 1366x900 desktop (overflow=${desktopAudit.overflowPx}px)`);
    assert(
        desktopAudit.activeNavCount === 1
        && desktopAudit.activeNavKey === 'daily_missions'
        && desktopAudit.activeAriaCurrent === 'page',
        `Strictly ONLY Daily Missions is active in REFOCUS program navigation (key=${desktopAudit.activeNavKey})`
    );
    assert(desktopAudit.relativeBadge === 'Today' && desktopAudit.tzBadge === 'Asia/Kolkata', 'Opened on student actual Today in configured Asia/Kolkata timezone');
    assert(
        desktopAudit.allocVal === '2h 55m + 1 untimed'
        && desktopAudit.recVal === '40m'
        && desktopAudit.compVal === '1 / 5'
        && desktopAudit.availVal === '3h budget',
        `Summary metrics strictly separated: Allocated='${desktopAudit.allocVal}', Recorded='${desktopAudit.recVal}', Completed='${desktopAudit.compVal}', Availability='${desktopAudit.availVal}'`
    );
    assert(
        Math.abs(desktopAudit.barRatioPct - desktopAudit.parsedLabelPct) <= 0.6 && desktopAudit.parsedLabelPct === 20,
        `Progress bar fill (${desktopAudit.barRatioPct}%) mathematically matches its '${desktopAudit.pctText}' label`
    );
    assert(desktopAudit.minTouchHeight >= 44, `All audited desktop controls meet >= 44px touch target height (min=${desktopAudit.minTouchHeight}px)`);
    assert(
        desktopAudit.focusedId === 'cnmDmTodayBtn' && desktopAudit.focusOutlineWidth >= 1.5,
        `Keyboard Tab moves focus cleanly with visible :focus-visible outline (#${desktopAudit.focusedId}, outline=${desktopAudit.focusOutlineWidth}px)`
    );
    assert(
        desktopAudit.overdueVisible
        && desktopAudit.overdueCollapsedByDefault
        && desktopAudit.overdueCountBadgeText === '1'
        && desktopAudit.overdueId === overdueTaskId,
        `Earlier unfinished work is collapsed behind its count ('${desktopAudit.overdueCountBadgeText}') by default without moving into today`
    );
    assert(
        desktopAudit.summaryHeightPx <= 150
        && desktopAudit.nextMissionTopPx < 430
        && desktopAudit.nextMissionBottomPx <= 900,
        `Compacted desktop execution screen keeps summary strip compact (${desktopAudit.summaryHeightPx}px) and Next mission prominent above 900px fold (top=${desktopAudit.nextMissionTopPx}px, bottom=${desktopAudit.nextMissionBottomPx}px)`
    );
    assert(
        desktopAudit.nextActionLabels[0] === 'Open lesson' && desktopAudit.nextActionLabels[1] === 'Study in a Focus Block',
        `Accessible lesson mission shows Primary 'Open lesson' and Secondary 'Study in a Focus Block' (${JSON.stringify(desktopAudit.nextActionLabels)})`
    );
    assert(
        !desktopAudit.draftBtns.includes('Open lesson')
        && desktopAudit.draftBtns.includes('Study in a Focus Block')
        && desktopAudit.draftBtns.includes('Record outcome')
        && desktopAudit.draftHasMissingNote,
        'Unpublished lesson mission NEVER displays an Open lesson button, explains what is missing, and keeps Focus Block + Record outcome accessible'
    );
    assert(
        desktopAudit.untimedHasRevisionBtn && desktopAudit.untimedShowsUntimedPill && desktopAudit.unschedHasStartTest,
        'Revision, Practice, and unscheduled Test missions expose exact destination actions while keeping untimed work visibly Untimed'
    );
    assert(
        desktopAudit.longTitleFullText.length >= 160
        && desktopAudit.longTitleLines >= 1.6
        && desktopAudit.longTitleOverflowStyle !== 'ellipsis',
        `165-char long mission title wraps sensibly across lines without ellipsis clipping (lines=${desktopAudit.longTitleLines.toFixed(2)})`
    );
    assert(
        desktopAudit.docScrollHeight > desktopAudit.viewportHeight + 150,
        `Clear content continuation below the 900px desktop fold (scrollHeight=${desktopAudit.docScrollHeight}px)`
    );

    // Toggle collapsible Completed work section closed and back open to verify disclosure behavior
    await evalScript(`document.getElementById('cnmDmCompletedSummaryToggle').click()`);
    const closedDetails = await evalScript(`document.getElementById('cnmDmCompletedDetails').open === false`);
    assert(closedDetails, 'Completed work <details> section collapses cleanly on click');
    await evalScript(`document.getElementById('cnmDmCompletedSummaryToggle').click()`);

    await captureScreenshot('daily_missions_v1_desktop_main.png', false);

    // =========================================================================
    // STEP 2: Day Navigation (Prev/Next/Today), Midnight Rollover & Overdue Action
    // =========================================================================
    logStep('2. Day navigation (Previous day, Next day, Today), Midnight Rollover banner & Overdue Move to today');
    await evalScript(`document.getElementById('cnmDmPrevDayBtn').click()`);
    await waitForCondition(
        `window.location.search.includes('date=${yesterdayDate}')
         && !!document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${overdueTaskId}"]')`,
        12000,
        'Previous day control navigated to yesterday and showed yesterday scheduled mission'
    );
    assert(true, `Previous day control loaded ${yesterdayDate} cleanly`);

    // Next day twice -> tomorrow (empty day in an active weekly plan -> day_empty state!)
    await evalScript(`document.getElementById('cnmDmTodayBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmRelativeBadge')?.textContent.trim() === 'Today'
         && !!document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"]')`,
        12000,
        'Today button returned to student Today'
    );

    await evalScript(`document.getElementById('cnmDmNextDayBtn').click()`);
    await waitForCondition(
        `window.location.search.includes('date=${tomorrowDate}')
         && !document.getElementById('cnmDmScreenStateCard').hidden
         && document.getElementById('cnmDmScreenStateCard').getAttribute('data-screen-mode') === 'day_empty'`,
        12000,
        'Next day loaded empty tomorrow date with day_empty state'
    );
    assert(true, `Next day (${tomorrowDate}) rendered 'day_empty' state offering existing work or adding a mission without inventing tasks`);

    await evalScript(`document.getElementById('cnmDmTodayBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmRelativeBadge')?.textContent.trim() === 'Today'`,
        12000,
        'Returned to Today'
    );

    // Simulate midnight rollover in client clock -> verify rollover banner appears without auto-moving tasks
    const rolloverShown = await evalScript(`(() => {
        window.__cnmDmSimulatedClientNowIso = '${tomorrowDate}T12:00:00Z';
        const triggered = window.__cnmDmCheckRolloverNow();
        const bannerVisible = !document.getElementById('cnmDmRolloverBanner').hidden;
        window.__cnmDmSimulatedClientNowIso = null;
        document.getElementById('cnmDmRolloverBanner').hidden = true;
        return triggered && bannerVisible;
    })()`);
    assert(rolloverShown, 'Midnight rollover detector surfaces explicit rollover notice without silently moving unfinished work');

    // Expand collapsed Earlier Unfinished Work disclosure and move overdue task to today preserving canonical task ID
    await evalScript(`document.getElementById('cnmDmOverdueSummaryToggle').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmOverdueDetails')?.open === true`,
        5000,
        'Earlier unfinished work disclosure expanded on click'
    );
    await evalScript(`document.querySelector('#cnmDmOverdueList [data-mission-id="${overdueTaskId}"] [data-dm-action="move-to-today"]').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmOverdueSection').hidden
         && !!document.querySelector('#cnmDmRemainingList [data-mission-id="${overdueTaskId}"]')`,
        12000,
        'Overdue mission moved to today preserving canonical task ID'
    );
    assert(true, `Overdue 'Move to today' moved ${overdueTaskId} onto today preserving its canonical ID`);

    // =========================================================================
    // STEP 3: Open Linked Lesson -> Return Without False Completion
    // =========================================================================
    logStep('3. Open lesson -> verify lesson player return button -> return to Daily Missions with mission still incomplete');
    await evalScript(`document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"] [data-dm-activity-kind="lesson"]').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/courses/lesson/${lessonId}')
         && !!document.getElementById('cnm-btn-return-to-daily-missions')`,
        20000,
        'Lesson player opened with Return to Daily Missions button'
    );

    await evalScript(`document.getElementById('cnm-btn-return-to-daily-missions').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/refocus/daily-missions')
         && !!document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"]')`,
        20000,
        'Returned from Lesson Player to Daily Missions'
    );

    const stillIncompleteAfterLesson = await evalScript(`(() => {
        const card = document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"]');
        const badge = card ? card.querySelector('.cnm-dm-status-badge')?.textContent.trim() : '';
        return {
            inSpotlight: !!card,
            badge,
            completedText: document.getElementById('cnmDmCompletedValue')?.textContent.trim() || ''
        };
    })()`);
    assert(
        stillIncompleteAfterLesson.inSpotlight
        && stillIncompleteAfterLesson.badge === 'Not started'
        && stillIncompleteAfterLesson.completedText === '1 / 6',
        `Opening linked lesson did NOT falsely complete the mission (status='${stillIncompleteAfterLesson.badge}', completed='${stillIncompleteAfterLesson.completedText}')`
    );

    // =========================================================================
    // STEP 4: Study in a Focus Block Handoff -> Idle Preselected Timer -> Return
    // =========================================================================
    logStep('4. Study in a Focus Block handoff -> verify linked mission, objective, activity & idle 60m duration -> return');
    await evalScript(`document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"] [data-dm-activity-kind="focus_block"]').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && (window.location.pathname.includes('/dashboard/refocus/focus-blocks') || window.location.hash === '#focus-block')
         && !!document.getElementById('focusCanonicalMissionBox')
         && !!document.getElementById('cnm-focus-back-daily-missions-link')`,
        20000,
        'Focus Block Launcher opened with linked canonical Daily Mission'
    );

    const focusAudit = await evalScript(`(() => {
        const badge = document.getElementById('focusMissionSourceBadge')?.textContent.trim() || '';
        const title = document.getElementById('focusCanonicalMissionTitle')?.textContent.trim() || '';
        const obj = document.getElementById('focusCanonicalMissionObjective')?.textContent.replace(/\\s+/g, ' ').trim() || '';
        const act = document.getElementById('focusCanonicalMissionActivity')?.textContent.replace(/\\s+/g, ' ').trim() || '';
        const btn60Active = document.getElementById('btnDuration60')?.classList.contains('active') || false;
        const recoveryBannerDisplay = getComputedStyle(document.getElementById('focusActiveRecoveryBanner')).display;
        return { badge, title, obj, act, btn60Active, recoveryBannerDisplay };
    })()`);

    assert(
        (focusAudit.badge === 'REFOCUS Mission Linked' || focusAudit.badge === 'From Daily Missions')
        && focusAudit.title.includes('Rotational Dynamics')
        && focusAudit.obj.includes('Master torque about instantaneous axis of rotation')
        && focusAudit.act.includes('Torque & Rolling Motion Masterclass')
        && focusAudit.btn60Active
        && focusAudit.recoveryBannerDisplay === 'none',
        `Focus Block received task_id, objective, linked activity ('Torque & Rolling Motion Masterclass'), and idle preselected 60m duration`
    );

    await captureScreenshot('daily_missions_v1_focus_block_handoff_desktop.png', false);

    await evalScript(`document.getElementById('cnm-focus-back-daily-missions-link').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/refocus/daily-missions')
         && !!document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${bpTaskId}"]')`,
        20000,
        'Returned from Focus Block to Daily Missions preserving task connection'
    );

    // =========================================================================
    // STEP 5: Record Outcome Modal (Partial -> Tomorrow, Blocked, Completed + All-Completed)
    // =========================================================================
    logStep('5. Record Outcome: Partial (remaining 30m scheduled onto tomorrow), Blocked, Completed & All-Completed on tomorrow');
    await evalScript(`document.querySelector('[data-mission-id="${longTaskId}"] [data-dm-action="record-outcome"]').click()`);
    await waitForCondition(`!document.getElementById('cnmDmOutcomeModal').hidden`, 5000, 'Record outcome modal opened');

    // Verify all 4 required choices, explicit Study / completion date input, and accessible labels exist inside the modal
    const modalAudit = await evalScript(`(() => {
        const choices = Array.from(document.querySelectorAll('#cnmDmOutcomeForm input[name="outcome"]')).map(r => r.value);
        const studyDateVal = document.getElementById('cnmDmOutcomeStudyDate')?.value || '';
        const unlabeled = Array.from(document.querySelectorAll('#cnmDmOutcomeForm input:not([type="hidden"]), #cnmDmOutcomeForm select, #cnmDmOutcomeForm textarea'))
            .filter(el => {
                if (el.id && document.querySelector('label[for="' + el.id + '"]')) return false;
                if (el.closest('label')) return false;
                return !el.getAttribute('aria-label');
            });
        return { choices, studyDateVal, unlabeledCount: unlabeled.length };
    })()`);
    assert(
        JSON.stringify(modalAudit.choices) === JSON.stringify(['completed', 'partial', 'blocked', 'could_not_start'])
        && modalAudit.studyDateVal === todayDate
        && modalAudit.unlabeledCount === 0,
        `Record outcome modal provides all 4 choices, explicit Study / completion date defaulting to today (${modalAudit.studyDateVal}), and 100% accessible labels`
    );

    // Choose Partially completed: 20m completed, 30m remaining, move remaining onto tomorrowDate + 15m manual study time
    await evalScript(`(() => {
        const r = document.getElementById('cnmDmChoicePartial');
        r.checked = true;
        r.dispatchEvent(new Event('change', { bubbles: true }));
        document.getElementById('cnmDmPartialCompletedMins').value = '20';
        document.getElementById('cnmDmPartialRemainingMins').value = '30';
        document.getElementById('cnmDmPartialNextStep').value = 'Solve concentric cavity problems Q9-Q14';
        document.getElementById('cnmDmRemainingScheduleMode').value = 'date';
        document.getElementById('cnmDmRemainingScheduleMode').dispatchEvent(new Event('change', { bubbles: true }));
        document.getElementById('cnmDmRemainingTargetDate').value = '${tomorrowDate}';
        const optDetails = document.querySelector('#cnmDmOutcomeForm .cnm-dm-optional-details');
        if (optDetails) optDetails.open = true;
        document.getElementById('cnmDmManualMinutes').value = '15';
        document.getElementById('cnmDmOutcomeNote').value = 'Private partial note on cavity superposition';
    })()`);

    await captureScreenshot('daily_missions_v1_desktop_record_outcome_modal.png', false);

    await evalScript(`document.getElementById('cnmDmOutcomeSubmitBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmOutcomeModal').hidden
         && !document.querySelector('#cnmDmRemainingList [data-mission-id="${longTaskId}"]')
         && document.getElementById('cnmDmReceiptsList')?.textContent.includes('Partially completed')`,
        15000,
        'Partial outcome saved, remaining work moved off today, and day receipt recorded'
    );
    const todayManualAfterPartial = await evalScript(`document.getElementById('cnmDmManualTimeDetail')?.textContent.trim() || ''`);
    assert(
        todayManualAfterPartial.includes('Manually reported: 15m'),
        `Today (${todayDate}) retains its 15m manually reported study time after rescheduling remaining 30m to tomorrow (${todayManualAfterPartial})`
    );

    // Record Blocked on draftTaskId with optional blocker reason + suggested next action chip
    await evalScript(`document.querySelector('[data-mission-id="${draftTaskId}"] [data-dm-action="record-outcome"]').click()`);
    await waitForCondition(`!document.getElementById('cnmDmOutcomeModal').hidden`, 5000, 'Outcome modal opened for Blocked');
    await evalScript(`(() => {
        const r = document.getElementById('cnmDmChoiceBlocked');
        r.checked = true;
        r.dispatchEvent(new Event('change', { bubbles: true }));
        document.getElementById('cnmDmBlockedReason').value = 'PRIVATE_BLOCKER_NOTE_MISSING_VIDEO';
        document.querySelector('[data-fill-blocked-next]').click();
        document.getElementById('cnmDmRemainingScheduleMode').value = 'keep';
        document.getElementById('cnmDmRemainingScheduleMode').dispatchEvent(new Event('change', { bubbles: true }));
        document.getElementById('cnmDmOutcomeSubmitBtn').click();
    })()`);
    await waitForCondition(
        `document.getElementById('cnmDmOutcomeModal').hidden
         && document.querySelector('[data-mission-id="${draftTaskId}"] .cnm-dm-status-badge')?.textContent.trim() === 'Blocked'`,
        12000,
        'Blocked outcome recorded cleanly'
    );

    // Record Completed on Blueprint lesson mission (bpTaskId) and reload to prove idempotency
    await evalScript(`document.querySelector('[data-mission-id="${bpTaskId}"] [data-dm-action="record-outcome"]').click()`);
    await waitForCondition(`!document.getElementById('cnmDmOutcomeModal').hidden`, 5000, 'Outcome modal opened for Completed');
    await evalScript(`document.getElementById('cnmDmOutcomeSubmitBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmOutcomeModal').hidden
         && !!document.querySelector('#cnmDmCompletedList [data-mission-id="${bpTaskId}"]')`,
        15000,
        'Blueprint mission marked Completed and moved into Completed work list'
    );

    // Navigate to tomorrowDate, verify partial remaining mission (30 min remaining of 50 min + separate 15m manual time), then complete it -> all_completed state!
    await evalScript(`document.getElementById('cnmDmNextDayBtn').click()`);
    await waitForCondition(
        `window.location.search.includes('date=${tomorrowDate}')
         && !!document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${longTaskId}"]')`,
        12000,
        'Tomorrow view loaded remaining 30m partial mission'
    );

    const tomorrowPartialAudit = await evalScript(`(() => {
        const cardText = document.getElementById('cnmDmNextMissionContainer')?.textContent || '';
        const recVal = document.getElementById('cnmDmRecordedValue')?.textContent.trim() || '';
        const manualEl = document.getElementById('cnmDmManualTimeDetail');
        const manualText = manualEl ? manualEl.textContent.trim() : '';
        const manualHidden = manualEl ? manualEl.hidden === true : true;
        return {
            has30RemainingOf50: cardText.includes('30 min remaining (of 50 min)'),
            hasNextStep: cardText.includes('Solve concentric cavity problems Q9-Q14'),
            hasMovedManualPill: cardText.includes('Manual report:'),
            recVal,
            manualText,
            manualHidden
        };
    })()`);
    assert(
        tomorrowPartialAudit.has30RemainingOf50
        && tomorrowPartialAudit.hasNextStep
        && tomorrowPartialAudit.recVal === '0m'
        && tomorrowPartialAudit.manualHidden
        && tomorrowPartialAudit.manualText === ''
        && !tomorrowPartialAudit.hasMovedManualPill,
        `Tomorrow (${tomorrowDate}) shows remaining '30 min remaining (of 50 min)' and initially has 0 reported manual minutes (moving remaining work did NOT move today's 15m study time)`
    );

    // Complete tomorrow's sole scheduled mission -> triggers Section 9 'all_completed' state with recorded Win Vault wins & zero auto-added work!
    await evalScript(`document.querySelector('#cnmDmNextMissionContainer [data-mission-id="${longTaskId}"] [data-dm-action="record-outcome"]').click()`);
    await waitForCondition(`!document.getElementById('cnmDmOutcomeModal').hidden`, 5000, 'Outcome modal opened on tomorrow');
    await evalScript(`document.getElementById('cnmDmOutcomeSubmitBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmOutcomeModal').hidden
         && !document.getElementById('cnmDmScreenStateCard').hidden
         && document.getElementById('cnmDmScreenStateCard').getAttribute('data-screen-mode') === 'all_completed'`,
        15000,
        'All-completed state rendered on tomorrow with recorded Win Vault win'
    );

    const allDoneAudit = await evalScript(`(() => {
        const stateText = document.getElementById('cnmDmScreenStateCard')?.textContent.replace(/\\s+/g, ' ').trim() || '';
        const pct = document.getElementById('cnmDmCompletionPctLabel')?.textContent.trim() || '';
        const unschedCount = document.querySelectorAll('#cnmDmUnscheduledList [data-mission-id]').length;
        return { stateText, pct, unschedCount };
    })()`);
    assert(
        allDoneAudit.stateText.includes('All scheduled missions completed')
        && allDoneAudit.stateText.includes('Recorded in Win Vault')
        && allDoneAudit.pct === '100%'
        && allDoneAudit.unschedCount === 1,
        'All-completed state displays recorded Win Vault wins and leaves unscheduled work untouched (zero auto-added missions)'
    );

    await captureScreenshot('daily_missions_v1_all_completed_desktop.png', false);

    // Return to Today for Step 6 persistence & recovery checks
    await evalScript(`document.getElementById('cnmDmTodayBtn').click()`);
    await waitForCondition(`document.getElementById('cnmDmRelativeBadge')?.textContent.trim() === 'Today'`, 12000, 'Returned to Today');

    // =========================================================================
    // STEP 6: Persistence, Pre-Commit 503, Post-Commit Lost-Response 409,
    //         Session Expired 401, Storage Warning, Draft Recovery & Remove/Undo
    // =========================================================================
    logStep('6. Persistence & recovery: Pre-commit 503, Post-commit lost-response 409 reconciliation, 401 Session expired, Storage warning, Reload draft recovery & Remove/Undo');

    // 6a. Honest browser storage warning when localStorage is unavailable
    await evalScript(`(() => {
        window.__cnmDmForceStorageUnavailable = true;
        document.getElementById('cnmDmAddMissionBtn').click();
    })()`);
    await waitForCondition(`!document.getElementById('cnmDmTaskModal').hidden`, 5000, 'Add mission modal opened');

    // Arm pre-commit 503 failure on create
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=create', '--count=1']);

    await evalScript(`(() => {
        document.getElementById('cnmDmTaskTitleInput').value = 'Thermodynamics Carnot Cycle Sheet';
        document.getElementById('cnmDmTaskSubjectInput').value = 'Physics';
        document.getElementById('cnmDmTaskTypeInput').value = 'Practice';
        document.getElementById('cnmDmTaskDurationInput').value = '40';
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);

    await waitForCondition(
        `document.getElementById('cnmDmSyncStatusPill')?.getAttribute('data-sync-state') === 'not_saved'
         && !document.getElementById('cnmDmStorageWarningBanner').hidden
         && !document.getElementById('cnmDmTaskModal').hidden`,
        12000,
        'Pre-commit 503 showed Not saved + storage warning while keeping draft in modal'
    );
    assert(true, 'Pre-commit HTTP 503 displays Not saved (never Saved), surfaces honest storage-unavailable warning, and preserves draft');

    // Re-enable storage and retry save -> succeeds idempotently!
    await evalScript(`(() => {
        window.__cnmDmForceStorageUnavailable = false;
        document.getElementById('cnmDmStorageWarningBanner').hidden = true;
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);
    await waitForCondition(
        `document.getElementById('cnmDmTaskModal').hidden
         && document.getElementById('cnmDmSyncStatusPill')?.getAttribute('data-sync-state') === 'saved'
         && Array.from(document.querySelectorAll('.cnm-dm-mission-title')).some(el => el.textContent.includes('Thermodynamics Carnot Cycle Sheet'))`,
        15000,
        'Retry after pre-commit 503 saved Thermodynamics Carnot Cycle Sheet'
    );

    // 6b. Remove + Undo restores identical canonical task ID
    const carnotTaskId = await evalScript(`(() => {
        const card = Array.from(document.querySelectorAll('[data-mission-id]')).find(el => el.textContent.includes('Thermodynamics Carnot Cycle Sheet'));
        return card ? card.getAttribute('data-mission-id') : '';
    })()`);
    assert(Boolean(carnotTaskId), `Located created Carnot task (${carnotTaskId}) for Remove + Undo check`);

    await evalScript(`document.querySelector('[data-mission-id="${carnotTaskId}"] [data-dm-action="edit-task"]').click()`);
    await waitForCondition(`!document.getElementById('cnmDmTaskModal').hidden`, 5000, 'Edit modal opened for Remove');
    await evalScript(`document.getElementById('cnmDmTaskDeleteBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmTaskModal').hidden
         && !document.getElementById('cnmDmUndoBanner').hidden
         && !document.querySelector('[data-mission-id="${carnotTaskId}"]')`,
        12000,
        'Mission removed and Undo banner displayed'
    );
    const undoBannerText = await evalScript(`document.getElementById('cnmDmUndoText').textContent.trim()`);
    assert(undoBannerText.includes('Thermodynamics Carnot Cycle Sheet'), `Undo banner names removed mission ('${undoBannerText}')`);

    await evalScript(`document.getElementById('cnmDmUndoBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmUndoBanner').hidden
         && !!document.querySelector('[data-mission-id="${carnotTaskId}"]')`,
        12000,
        'Undo restored identical canonical task ID'
    );
    assert(true, `Undo restored canonical task ID ${carnotTaskId} cleanly`);

    // 6c. Post-commit lost response (create_post_commit) -> student edits draft -> retry receives HTTP 409 reconciliation -> Apply edited draft updates the single committed task!
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=create_post_commit', '--count=1']);
    await evalScript(`document.getElementById('cnmDmAddMissionBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmDmTaskModal').hidden`, 5000, 'Add modal opened for post-commit lost response test');
    await evalScript(`(() => {
        document.getElementById('cnmDmTaskTitleInput').value = 'Modern Physics Photoelectric V1 Original';
        document.getElementById('cnmDmTaskDurationInput').value = '35';
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);
    await waitForCondition(
        `document.getElementById('cnmDmSyncStatusPill')?.getAttribute('data-sync-state') === 'not_saved'`,
        12000,
        'Post-commit lost response returned HTTP 503 Not saved'
    );

    // Student edits draft title & duration before retrying -> must NOT silently return V1 as though V2 were saved!
    await evalScript(`(() => {
        document.getElementById('cnmDmTaskTitleInput').value = 'Modern Physics Photoelectric V2 Reconciled';
        document.getElementById('cnmDmTaskDurationInput').value = '45';
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);
    await waitForCondition(
        `!document.getElementById('cnmDmAlertBanner').hidden
         && document.getElementById('cnmDmAlertTitle')?.textContent.includes('Earlier request committed')
         && document.getElementById('cnmDmTaskSubmitBtn')?.textContent.includes('Apply edited draft')`,
        12000,
        'HTTP 409 modified-draft reconciliation banner & Apply edited draft CTA displayed'
    );

    await captureScreenshot('daily_missions_v1_lost_response_reconcile_desktop.png', false);

    // Click "Apply edited draft" -> updates the committed task to V2 with strictly 1 task total!
    await evalScript(`document.getElementById('cnmDmTaskSubmitBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmDmTaskModal').hidden
         && document.getElementById('cnmDmSyncStatusPill')?.getAttribute('data-sync-state') === 'saved'
         && Array.from(document.querySelectorAll('.cnm-dm-mission-title')).filter(el => el.textContent.includes('Modern Physics Photoelectric')).length === 1
         && Array.from(document.querySelectorAll('.cnm-dm-mission-title')).some(el => el.textContent.includes('Modern Physics Photoelectric V2 Reconciled'))`,
        15000,
        'Reconciled update saved V2 onto the single committed task'
    );
    assert(true, 'Post-commit lost-response + modified draft reconciled cleanly to V2 with strictly 1 canonical task');

    // 6d. Verified localStorage draft recovery across page reload + Session Expired (401) state distinction
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=create', '--count=1']);
    await evalScript(`document.getElementById('cnmDmAddMissionBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmDmTaskModal').hidden`, 5000, 'Add modal opened for reload draft recovery check');
    await evalScript(`(() => {
        document.getElementById('cnmDmTaskTitleInput').value = 'Unsaved Optics Prism Draft Before Reload';
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);
    await waitForCondition(`document.getElementById('cnmDmSyncStatusPill')?.getAttribute('data-sync-state') === 'not_saved'`, 10000, 'Draft saved to localStorage on failed write');

    // Reload page -> verified localStorage draft banner appears WITHOUT claiming draft is saved in production store!
    await send('Page.reload', { ignoreCache: false });
    await waitForCondition(
        `document.readyState === 'complete'
         && !document.getElementById('cnmDmDraftRecoveryBanner').hidden`,
        15000,
        'Unsaved draft recovery banner shown after reload'
    );
    const draftNotInCanonicalList = await evalScript(`!Array.from(document.querySelectorAll('.cnm-dm-mission-title')).some(el => el.textContent.includes('Unsaved Optics Prism Draft Before Reload'))`);
    assert(draftNotInCanonicalList, 'Local browser recovery draft is NOT treated as saved in canonical mission list');

    // Resume draft -> test simulated 401 Session expired state -> then discard draft cleanly
    await evalScript(`document.getElementById('cnmDmResumeDraftBtn').click()`);
    await waitForCondition(
        `!document.getElementById('cnmDmTaskModal').hidden
         && document.getElementById('cnmDmTaskTitleInput').value === 'Unsaved Optics Prism Draft Before Reload'`,
        5000,
        'Resumed unsaved draft into task modal'
    );
    await evalScript(`(() => {
        const origFetch = window.fetch;
        window.fetch = async function () {
            window.fetch = origFetch;
            return new Response(JSON.stringify({ code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' }), {
                status: 401,
                headers: { 'Content-Type': 'application/json' }
            });
        };
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);
    await waitForCondition(
        `document.getElementById('cnmDmSyncStatusPill')?.getAttribute('data-sync-state') === 'session_expired'
         && !document.getElementById('cnmDmAlertLoginLink').hidden`,
        8000,
        'HTTP 401 distinctly enters Session expired state with Sign in again link and preserved draft'
    );
    assert(true, 'HTTP 401 distinctly enters Session expired state while preserving the student draft');
    await evalScript(`(() => {
        document.getElementById('cnmDmTaskCancelBtn').click();
        if (!document.getElementById('cnmDmDraftRecoveryBanner').hidden) {
            document.getElementById('cnmDmDiscardDraftBtn').click();
        } else {
            localStorage.clear();
        }
        document.getElementById('cnmDmAlertDismissBtn').click();
    })()`);

    // =========================================================================
    // STEP 7: Actual 390x844 Mobile Viewport & Off-Canvas Program Drawer Audit
    // =========================================================================
    logStep('7. Actual 390x844 mobile viewport quality audit (0px overflow, >= 44px touch targets, wrapping titles, mobile drawer)');
    await setViewport(390, 844, true);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/daily-missions` });
    await waitForCondition(
        `document.readyState === 'complete'
         && window.innerWidth === 390
         && !!document.getElementById('cnmRhMenuBtn')`,
        15000,
        'Daily Missions rendered at actual 390x844 mobile width'
    );

    const mobileAudit = await evalScript(`(() => {
        const menuBtn = document.getElementById('cnmRhMenuBtn');
        const prevBtn = document.getElementById('cnmDmPrevDayBtn');
        const todayBtn = document.getElementById('cnmDmTodayBtn');
        const nextBtn = document.getElementById('cnmDmNextDayBtn');
        const addBtn = document.getElementById('cnmDmAddMissionBtn');
        const controls = [menuBtn, prevBtn, todayBtn, nextBtn, addBtn].filter(Boolean);
        const minHeight = Math.min(...controls.map(el => Math.round(el.getBoundingClientRect().height)));
        const minWidth = Math.min(...controls.map(el => Math.round(el.getBoundingClientRect().width)));

        // Check body & secondary font sizes are readable (>= 11.5px secondary, >= 14px titles)
        const titleEl = document.querySelector('.cnm-dm-mission-title');
        const subEl = document.querySelector('.cnm-dm-summary-sub');
        const titleFontPx = titleEl ? parseFloat(getComputedStyle(titleEl).fontSize) : 0;
        const subFontPx = subEl ? parseFloat(getComputedStyle(subEl).fontSize) : 0;

        // Check no mission card overflows 390px viewport
        const maxCardRight = Math.max(...Array.from(document.querySelectorAll('.cnm-dm-mission-card, .cnm-dm-summary-card')).map(el => Math.round(el.getBoundingClientRect().right)));
        const nextSectionRect = document.getElementById('cnmDmNextMissionSection').getBoundingClientRect();
        const nextTitleEl = document.querySelector('#cnmDmNextMissionContainer .cnm-dm-mission-title');
        const nextTitleRect = nextTitleEl ? nextTitleEl.getBoundingClientRect() : null;

        return {
            innerWidth: window.innerWidth,
            innerHeight: window.innerHeight,
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            maxCardRight,
            minHeight,
            minWidth,
            titleFontPx,
            subFontPx,
            nextSectionTopPx: Math.round(nextSectionRect.top),
            nextTitleBottomPx: nextTitleRect ? Math.round(nextTitleRect.bottom) : 9999,
            scrollHeight: document.documentElement.scrollHeight
        };
    })()`);

    assert(
        mobileAudit.innerWidth === 390
        && mobileAudit.overflowPx <= 0
        && mobileAudit.maxCardRight <= 390,
        `Zero horizontal overflow at actual 390px mobile width (scrollWidth-innerWidth=${mobileAudit.overflowPx}px, maxCardRight=${mobileAudit.maxCardRight}px)`
    );
    assert(
        mobileAudit.minHeight >= 44 && mobileAudit.minWidth >= 44,
        `Mobile touch targets meet >= 44x44px minimum (minHeight=${mobileAudit.minHeight}px, minWidth=${mobileAudit.minWidth}px)`
    );
    assert(
        mobileAudit.titleFontPx >= 15 && mobileAudit.subFontPx >= 11.5,
        `Mobile typography remains readable (missionTitle=${mobileAudit.titleFontPx}px, secondaryLabel=${mobileAudit.subFontPx}px)`
    );
    assert(
        mobileAudit.nextSectionTopPx < 650 && mobileAudit.nextTitleBottomPx <= 844,
        `Compacted 390x844 mobile execution screen keeps Next mission prominent above the 844px fold (nextTop=${mobileAudit.nextSectionTopPx}px, nextTitleBottom=${mobileAudit.nextTitleBottomPx}px)`
    );

    await captureScreenshot('daily_missions_v1_mobile_390_main.png', false);

    // Open mobile off-canvas REFOCUS drawer and verify strictly only Daily Missions is active
    await evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmRhNavDrawer').classList.contains('is-open')`,
        5000,
        'Mobile REFOCUS program drawer opened'
    );
    const mobileDrawerActive = await evalScript(`(() => {
        const actives = Array.from(document.querySelectorAll('#cnmRhNavDrawer .cnm-rh-nav-link.is-active'));
        return actives.map(a => a.getAttribute('data-rh-nav-key'));
    })()`);
    assert(
        JSON.stringify(mobileDrawerActive) === JSON.stringify(['daily_missions']),
        `Mobile navigation drawer has strictly ONLY Daily Missions active (${JSON.stringify(mobileDrawerActive)})`
    );

    await captureScreenshot('daily_missions_v1_mobile_390_nav_drawer.png', false);

    // =========================================================================
    // STEP 8: Empty States ("Set your starting point", "Plan your week.", 503 Unavailable)
    //         + Cross-Midnight Guard + First Task With Unknown Availability
    // =========================================================================
    logStep('8. Empty states (Set your starting point, Plan your week., 503 Error vs Empty) + Cross-midnight guard + Unknown availability preservation');
    await setViewport(1366, 900, false);

    // 8a. "Plan your week." (ratings exist, no weekly plan)
    await setCookie(planWeekCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/daily-missions` });
    await waitForCondition(
        `document.readyState === 'complete'
         && document.getElementById('cnmDmScreenStateCard')?.getAttribute('data-screen-mode') === 'ratings_no_plan'`,
        15000,
        'Plan your week empty state rendered'
    );
    const planWeekHeading = await evalScript(`document.getElementById('cnmDmScreenStateHeading')?.textContent.trim() || ''`);
    assert(planWeekHeading === 'Plan your week.', `Ratings-with-no-plan student sees '${planWeekHeading}'`);

    // 8b. "Set your starting point" (no ratings, no plan, availability not set)
    await setCookie(noAvailCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/daily-missions` });
    await waitForCondition(
        `document.readyState === 'complete'
         && document.getElementById('cnmDmScreenStateCard')?.getAttribute('data-screen-mode') === 'no_ratings_no_plan'`,
        15000,
        'Set your starting point empty state rendered'
    );

    const startPointAudit = await evalScript(`(() => {
        const heading = document.getElementById('cnmDmScreenStateHeading')?.textContent.trim() || '';
        const subjectsCount = document.querySelectorAll('.cnm-dm-subject-guidance-card').length;
        const availText = document.getElementById('cnmDmAvailabilityValue')?.textContent.trim() || '';
        const setupBtnText = document.getElementById('cnmDmAvailabilityBtn')?.textContent.trim() || '';
        return { heading, subjectsCount, availText, setupBtnText };
    })()`);
    assert(
        startPointAudit.heading === 'Set your starting point'
        && startPointAudit.subjectsCount === 3
        && startPointAudit.availText === 'Availability not set'
        && startPointAudit.setupBtnText === 'Set availability',
        `'Set your starting point' shows 3-subject assessment guidance and 'Availability not set' with setup action`
    );

    await captureScreenshot('daily_missions_v1_empty_starting_point_desktop.png', false);

    // 8c. Cross-midnight 23:30 + 60m rejected inline before saving; then valid first mission keeps "Availability not set"
    await evalScript(`document.getElementById('cnmDmAddMissionBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmDmTaskModal').hidden`, 5000, 'Add modal opened for no-availability student');
    const crossMidRejected = await evalScript(`(() => {
        document.getElementById('cnmDmTaskTitleInput').value = 'Cross Midnight Invalid Mission';
        document.getElementById('cnmDmTaskStartTimeInput').value = '23:30';
        document.getElementById('cnmDmTaskDurationInput').value = '60';
        document.getElementById('cnmDmTaskSubmitBtn').click();
        const errEl = document.getElementById('cnmDmTaskFormError');
        return !errEl.hidden && errEl.textContent.toLowerCase().includes('midnight');
    })()`);
    assert(crossMidRejected, '23:30 mission lasting 60 minutes is rejected clearly before saving');

    await evalScript(`(() => {
        document.getElementById('cnmDmTaskTitleInput').value = 'Wave Motion Standing Waves Drill';
        document.getElementById('cnmDmTaskStartTimeInput').value = '19:00';
        document.getElementById('cnmDmTaskDurationInput').value = '40';
        document.getElementById('cnmDmTaskSubmitBtn').click();
    })()`);
    await waitForCondition(
        `document.getElementById('cnmDmTaskModal').hidden
         && Array.from(document.querySelectorAll('.cnm-dm-mission-title')).some(el => el.textContent.includes('Wave Motion Standing Waves Drill'))`,
        15000,
        'First mission saved for no-availability student'
    );
    await send('Page.reload', { ignoreCache: false });
    await waitForCondition(`document.readyState === 'complete' && !!document.getElementById('cnmDmAvailabilityValue')`, 15000, 'Reloaded no-availability student');
    const availAfterReload = await evalScript(`document.getElementById('cnmDmAvailabilityValue').textContent.trim()`);
    assert(availAfterReload === 'Availability not set', `Creating first mission preserved 'Availability not set' after save and reload`);

    // 8d. Read failure (HTTP 503) renders distinct service-unavailable card (never mistaken for an empty day)
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${noAvailStudentId}`, '--operation=read', '--count=1']);
    await send('Page.reload', { ignoreCache: false });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmDmUnavailableCard')`,
        15000,
        'HTTP 503 loading failure rendered distinct unavailable state card'
    );
    const unavailCopy = await evalScript(`document.getElementById('cnmDmUnavailableCard').textContent.replace(/\\s+/g, ' ').trim()`);
    assert(
        unavailCopy.includes('Could not load Daily Missions') && unavailCopy.includes('not an empty day'),
        'Loading failure is explicitly distinguished from an empty day'
    );

    // =========================================================================
    // STEP 9: Linked Parent Read-Only View & Privacy Boundary Verification
    // =========================================================================
    logStep('9. Linked Parent opens /dashboard/refocus/daily-missions?student_id=' + studentId + ' -> read-only & private notes stripped');
    await setCookie(parentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/daily-missions?student_id=${studentId}` });
    await waitForCondition(
        `document.readyState === 'complete'
         && !!document.getElementById('cnmDmParentBanner')`,
        15000,
        'Parent read-only Daily Missions view rendered'
    );

    const parentAudit = await evalScript(`(() => {
        const html = document.documentElement.innerHTML;
        return {
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            canEditAttr: document.getElementById('cnmDmShell')?.getAttribute('data-can-edit'),
            hasAddBtn: !!document.getElementById('cnmDmAddMissionBtn'),
            hasAvailBtn: !!document.getElementById('cnmDmAvailabilityBtn'),
            mutationBtnsCount: document.querySelectorAll('[data-dm-action]').length,
            modalsCount: document.querySelectorAll('.cnm-dm-modal-backdrop').length,
            leakedReflection: html.includes('PRIVATE_STUDENT_REFLECTION_DO_NOT_LEAK_TO_PARENT'),
            leakedBlocker: html.includes('PRIVATE_BLOCKER_NOTE_MISSING_VIDEO')
        };
    })()`);

    assert(
        parentAudit.overflowPx <= 0
        && parentAudit.canEditAttr === '0'
        && !parentAudit.hasAddBtn
        && !parentAudit.hasAvailBtn
        && parentAudit.mutationBtnsCount === 0
        && parentAudit.modalsCount === 0
        && !parentAudit.leakedReflection
        && !parentAudit.leakedBlocker,
        'Parent view is strictly read-only with 0 mutation controls and 0 leaked private reflections or blocker reasons'
    );

    await captureScreenshot('daily_missions_v1_parent_readonly_desktop.png', false);

    assert(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire journey (count=${jsErrors.length})`);

    console.log('\n====================================================================');
    console.log('  ALL HEADLESS CHROME DAILY MISSIONS V1 CHECKS PASSED!');
    console.log('====================================================================');

    ws.close();
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('\n[FATAL BROWSER TEST FAILURE]', err && err.stack ? err.stack : err);
    process.exit(1);
});
