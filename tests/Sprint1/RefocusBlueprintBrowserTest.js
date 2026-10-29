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
    let lessonId = '';
    let unratedSubtopicId = '';
    let shortExamDate = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--unrated-subtopic-id') unratedSubtopicId = args[++i];
        if (args[i] === '--short-exam-date') shortExamDate = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_blueprint_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9244;

    console.log(JSON.stringify({
        step: 'init_blueprint_v1_browser_journey',
        siteUrl,
        studentId,
        lessonId,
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
        console.error('FATAL: Inner journey deadline (165s) exceeded in RefocusBlueprintBrowserTest.js');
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
    // STEP 1: REFOCUS Home -> Standalone 90-Day Blueprint v1 (1366x900 Desktop)
    // =========================================================================
    logStep('1. Student opens REFOCUS Home (/dashboard/refocus) and navigates to /dashboard/refocus/blueprint');
    await setViewport(1366, 900, false);
    await setCookie(studentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.querySelector('[data-rh-nav-key="blueprint"]')`,
        15000,
        'REFOCUS Home loaded with 90-Day Blueprint nav item'
    );

    const bpHref = await evalScript(`document.querySelector('[data-rh-nav-key="blueprint"]').getAttribute('href')`);
    assert(
        bpHref && bpHref.includes('/dashboard/refocus/blueprint'),
        `REFOCUS Home nav links to standalone /dashboard/refocus/blueprint (${bpHref})`
    );

    await evalScript(`document.querySelector('[data-rh-nav-key="blueprint"]').click()`);
    await waitForCondition(
        `document.readyState === 'complete'
         && window.location.pathname.includes('/dashboard/refocus/blueprint')
         && !!document.getElementById('cnmBpShell')
         && !!document.getElementById('cnmBpDesktopRoot')`,
        20000,
        'Standalone 90-Day Blueprint v1 page rendered'
    );

    const desktopCheck = await evalScript(`(() => {
        const activeNavs = Array.from(document.querySelectorAll('.cnm-rh-nav-link.is-active'));
        const bodyBg = getComputedStyle(document.body).backgroundColor;
        const cardEl = document.getElementById('cnmBpDesktopGoalCard');
        const cardStyle = cardEl ? getComputedStyle(cardEl) : null;
        const planBtn = document.getElementById('cnmBpDesktopPlanWeekBtn');
        const adjustBtn = document.getElementById('cnmBpDesktopAdjustBtn');
        const statusPill = document.querySelector('#cnmBpDesktopGoalCard [data-plan-status-state]');
        const phaseCards = Array.from(document.querySelectorAll('#cnmBpDesktopRoadmapCard [data-phase-card]'));
        const prioText = (document.getElementById('cnmBpDesktopPrioritiesCard') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const lessonLinks = Array.from(document.querySelectorAll('#cnmBpDesktopPrioritiesCard .cnm-bp-lesson-link')).map(a => ({
            text: a.textContent.trim(),
            href: a.getAttribute('href') || ''
        }));
        const gapLabels = Array.from(document.querySelectorAll('#cnmBpDesktopPrioritiesCard .cnm-bp-lesson-gap')).map(s => s.textContent.trim());
        const verifiedIcons = document.querySelectorAll('#cnmBpDesktopMilestoneCard .cnm-bp-crit-icon--verified').length;
        const neutralIcons = document.querySelectorAll('#cnmBpDesktopMilestoneCard .cnm-bp-crit-icon--doc, #cnmBpDesktopMilestoneCard .cnm-bp-crit-icon--empty').length;
        const meterFill = document.querySelector('#cnmBpDesktopCapacityCard .cnm-bp-meter-fill');
        const capText = (document.getElementById('cnmBpDesktopCapacityCard') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const mentorText = (document.getElementById('cnmBpDesktopMentorCard') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '';
        const initialJson = JSON.parse(document.getElementById('cnmBpInitialStateJson').textContent);

        return {
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            activeNavCount: activeNavs.length,
            activeNavKey: activeNavs[0] ? activeNavs[0].getAttribute('data-rh-nav-key') : '',
            bodyBg,
            cardBg: cardStyle ? cardStyle.backgroundColor : '',
            cardBorder: cardStyle ? cardStyle.borderTopColor : '',
            planBtnBg: planBtn ? getComputedStyle(planBtn).backgroundColor : '',
            planBtnHeight: planBtn ? planBtn.getBoundingClientRect().height : 0,
            adjustBtnHeight: adjustBtn ? adjustBtn.getBoundingClientRect().height : 0,
            statusPillHeight: statusPill ? statusPill.getBoundingClientRect().height : 0,
            statusState: statusPill ? statusPill.getAttribute('data-plan-status-state') : '',
            statusText: statusPill ? statusPill.textContent.replace(/\\s+/g, ' ').trim() : '',
            heading: (document.getElementById('cnmBpPageHeading') || {}).textContent?.trim() || '',
            phaseDaysLabels: phaseCards.map(c => c.textContent.replace(/\\s+/g, ' ').trim()),
            prioText,
            lessonLinks,
            gapLabels,
            verifiedIcons,
            neutralIcons,
            meterPctAttr: meterFill ? meterFill.getAttribute('data-committed-bar-pct') : '',
            meterWidthStyle: meterFill ? meterFill.style.width : '',
            capText,
            mentorText,
            initialVersion: initialJson.meta ? initialJson.meta.version : -1,
            allPhaseTopicsJson: JSON.stringify(initialJson.phase_plans || [])
        };
    })()`);

    assert(desktopCheck.overflowPx <= 2, `Desktop 1366x900 zero horizontal overflow (overflowPx=${desktopCheck.overflowPx})`);
    assert(
        desktopCheck.activeNavCount === 1 && desktopCheck.activeNavKey === 'blueprint',
        `ONLY 90-Day Blueprint appears active in REFOCUS navigation (count=${desktopCheck.activeNavCount}, key=${desktopCheck.activeNavKey})`
    );
    assert(
        desktopCheck.bodyBg === 'rgb(7, 14, 27)'
        && desktopCheck.cardBg === 'rgb(17, 26, 43)'
        && desktopCheck.cardBorder === 'rgb(43, 59, 82)'
        && desktopCheck.planBtnBg === 'rgb(242, 184, 75)',
        `Approved navy-and-gold theme tokens applied (${desktopCheck.bodyBg}, ${desktopCheck.cardBg}, ${desktopCheck.cardBorder}, ${desktopCheck.planBtnBg})`
    );
    assert(
        desktopCheck.planBtnHeight >= 44 && desktopCheck.adjustBtnHeight >= 44 && desktopCheck.statusPillHeight >= 44,
        `Desktop interactive controls meet >= 44px touch target requirement (plan=${desktopCheck.planBtnHeight}px, adjust=${desktopCheck.adjustBtnHeight}px, status=${desktopCheck.statusPillHeight}px)`
    );
    assert(
        desktopCheck.initialVersion === 0
        && desktopCheck.statusState === 'provisional'
        && desktopCheck.statusText.includes('Continue assessment'),
        `Opening Blueprint did NOT mutate state (version=0) and displays honest provisional status ("${desktopCheck.statusText}")`
    );
    assert(
        desktopCheck.phaseDaysLabels.length === 3
        && desktopCheck.phaseDaysLabels[0].includes('Days 1 – 30')
        && desktopCheck.phaseDaysLabels[1].includes('Days 31 – 60')
        && desktopCheck.phaseDaysLabels[2].includes('Days 61 – 90'),
        'Three phases render exact Days 1 – 30, Days 31 – 60, and Days 61 – 90 windows'
    );
    assert(
        desktopCheck.prioText.includes('Rotational Motion')
        && desktopCheck.prioText.includes('Gravitation')
        && desktopCheck.prioText.indexOf('Rotational Motion') < desktopCheck.prioText.indexOf('Gravitation')
        && desktopCheck.prioText.includes('internal planning assumptions')
        && desktopCheck.allPhaseTopicsJson.includes('Partly rated (A so far)'),
        'Phase priorities place C (Rotational Motion) before reserved untouched N/A (Gravitation), preserve partial A without false B, and label weightage as internal planning assumption'
    );
    assert(
        desktopCheck.lessonLinks.some(l => l.href.includes(`/dashboard/courses/lesson/${lessonId}?return_to=blueprint`))
        && desktopCheck.gapLabels.includes('No linked lesson published yet'),
        'Current priorities render real entitled RECONNECT lesson link (?return_to=blueprint) AND honest missing-lesson gap without invented links'
    );
    assert(
        desktopCheck.verifiedIcons === 0 && desktopCheck.neutralIcons >= 2,
        `Pending milestone criteria use document/empty-circle icons (${desktopCheck.neutralIcons}) and zero checked icons (${desktopCheck.verifiedIcons})`
    );
    assert(
        desktopCheck.meterWidthStyle === `${desktopCheck.meterPctAttr}%`
        && desktopCheck.capText.includes('Measures scheduled time, not completed study')
        && desktopCheck.capText.includes('Recorded execution (separate from planned capacity)'),
        `Capacity meter width (${desktopCheck.meterWidthStyle}) matches exact data percentage (${desktopCheck.meterPctAttr}%) and distinguishes planned capacity from completed study`
    );
    assert(
        desktopCheck.mentorText.includes('No mentor assigned') && desktopCheck.planBtnHeight >= 44,
        'No mentor assigned state is honest while independent "Plan this week" action remains available'
    );

    await captureViewportScreenshot('blueprint_v1_provisional_desktop.png', true);

    // =========================================================================
    // STEP 2: Mobile 390x844 Layout, Priority Order, Stacked Criteria & Drawer
    // =========================================================================
    logStep('2. Mobile 390x844 priority order (Current phase -> Milestone -> Plan this week), stacked criteria & drawer');
    await setViewport(390, 844, true);
    await waitForCondition(
        `getComputedStyle(document.getElementById('cnmBpMobileRoot')).display !== 'none'
         && getComputedStyle(document.getElementById('cnmBpDesktopRoot')).display === 'none'`,
        5000,
        'Mobile 390px layout active'
    );

    const mobileCheck = await evalScript(`(() => {
        const phaseSec = document.querySelector('#cnmBpMobileRoot section[aria-label="Current phase"]');
        const msSec = document.querySelector('#cnmBpMobileRoot section[aria-label="Next milestone"]');
        const planBtn = document.getElementById('cnmBpMobilePlanWeekBtn');
        const adjustBtn = document.getElementById('cnmBpMobileAdjustBtn');
        const menuBtn = document.getElementById('cnmRhMenuBtn');
        const accordions = Array.from(document.querySelectorAll('#cnmBpMobileRoot details.cnm-bp-mob-acc'));
        const critCards = Array.from(document.querySelectorAll('#cnmBpMobileRoot [data-mobile-criterion-card]'));

        const allStacked = critCards.length > 0 && critCards.every(card => {
            const topPart = card.querySelector('.cnm-bp-mob-crit-top');
            const pillPart = card.querySelector('.cnm-bp-mob-crit-status-wrap');
            if (!topPart || !pillPart) return false;
            return topPart.getBoundingClientRect().bottom <= pillPart.getBoundingClientRect().top + 4;
        });

        return {
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            phaseTop: phaseSec ? phaseSec.getBoundingClientRect().top : 9999,
            msTop: msSec ? msSec.getBoundingClientRect().top : 9999,
            planTop: planBtn ? planBtn.getBoundingClientRect().top : 9999,
            firstAccTop: accordions[0] ? accordions[0].getBoundingClientRect().top : 9999,
            allAccordionsCollapsed: accordions.length >= 3 && accordions.every(d => !d.open),
            allStacked,
            critCount: critCards.length,
            menuHeight: menuBtn ? menuBtn.getBoundingClientRect().height : 0,
            planHeight: planBtn ? planBtn.getBoundingClientRect().height : 0,
            adjustHeight: adjustBtn ? adjustBtn.getBoundingClientRect().height : 0
        };
    })()`);

    assert(mobileCheck.overflowPx <= 2, `Mobile 390x844 has zero horizontal overflow (overflowPx=${mobileCheck.overflowPx})`);
    assert(
        mobileCheck.phaseTop < mobileCheck.msTop
        && mobileCheck.msTop < mobileCheck.planTop
        && mobileCheck.planTop < mobileCheck.firstAccTop
        && mobileCheck.allAccordionsCollapsed,
        `Mobile 390px prioritises Current phase (${Math.round(mobileCheck.phaseTop)}) -> Milestone (${Math.round(mobileCheck.msTop)}) -> Plan this week (${Math.round(mobileCheck.planTop)}) above collapsed supporting accordions (${Math.round(mobileCheck.firstAccTop)})`
    );
    assert(
        mobileCheck.allStacked,
        `All ${mobileCheck.critCount} mobile milestone criteria stack criterion text cleanly above status pill at 390px`
    );
    assert(
        mobileCheck.menuHeight >= 44 && mobileCheck.planHeight >= 44 && mobileCheck.adjustHeight >= 44,
        `Mobile touch targets >= 44px (menu=${mobileCheck.menuHeight}px, plan=${mobileCheck.planHeight}px, adjust=${mobileCheck.adjustHeight}px)`
    );

    await captureViewportScreenshot('blueprint_v1_provisional_mobile.png', true);

    // Verify mobile REFOCUS navigation drawer opens & closes cleanly via Escape
    await evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
    await waitForCondition(`document.getElementById('cnmRhNavDrawer').classList.contains('is-open')`, 4000, 'Mobile drawer opened');
    await evalScript(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))`);
    await waitForCondition(`!document.getElementById('cnmRhNavDrawer').classList.contains('is-open')`, 4000, 'Mobile drawer closed on Escape');

    // =========================================================================
    // STEP 3: Save Failure (HTTP 503), User-Scoped Recovery Draft & Retry Save
    // =========================================================================
    logStep('3. Simulated save failure (HTTP 503) preserves user-scoped unsaved draft + Retry save + Reload persistence');
    await setViewport(1366, 900, false);
    runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=write', '--count=1']);

    const customGoalText = 'Master Rotational Motion and Chemical Bonding with verified independent reassessments.';
    await evalScript(`document.getElementById('cnmBpDesktopAdjustBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmBpAdjustModal').hidden`, 4000, 'Adjust blueprint modal opened');

    await evalScript(`(() => {
        const goalEl = document.getElementById('cnmBpInputGoal');
        goalEl.value = ${JSON.stringify(customGoalText)};
        goalEl.dispatchEvent(new Event('input', { bubbles: true }));

        const hrsEl = document.getElementById('cnmBpInputWeeklyHours');
        hrsEl.value = '21';
        hrsEl.dispatchEvent(new Event('input', { bubbles: true }));

        document.getElementById('cnmBpSaveAdjustBtn').click();
    })()`);

    await waitForCondition(
        `!document.getElementById('cnmBpAdjustModalError').hidden && !document.getElementById('cnmBpRecoveryBanner').hidden`,
        10000,
        'Save failure surfaced recovery banner and preserved edits'
    );

    const recoveryState = await evalScript(`(() => {
        const raw = localStorage.getItem('cnm_bp_recovery_v1_u' + ${JSON.stringify(String(studentId))});
        const parsed = raw ? JSON.parse(raw) : null;
        return {
            hasRaw: !!raw,
            scopedStudentId: parsed ? parsed.student_id : null,
            savedGoalDraft: parsed && parsed.payload && parsed.payload.assumptions ? parsed.payload.assumptions.goal_statement : '',
            savedHoursDraft: parsed && parsed.payload && parsed.payload.assumptions ? parsed.payload.assumptions.weekly_availability_total_hours : null,
            bannerTitle: (document.getElementById('cnmBpRecoveryTitle') || {}).textContent?.trim() || ''
        };
    })()`);

    assert(
        recoveryState.hasRaw
        && Number(recoveryState.scopedStudentId) === Number(studentId)
        && recoveryState.savedGoalDraft === customGoalText
        && Number(recoveryState.savedHoursDraft) === 21
        && recoveryState.bannerTitle.toLowerCase().includes('unsaved recovery draft'),
        `Save failure preserved user-scoped unsaved recovery draft (cnm_bp_recovery_v1_u${studentId}) clearly marked unsaved`
    );

    // Close modal so full page recovery banner &Retry button are clearly visible in Desktop & Mobile screenshots
    await evalScript(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))`);
    await waitForCondition(`document.getElementById('cnmBpAdjustModal').hidden`, 4000, 'Adjust modal closed showing recovery banner');
    await captureViewportScreenshot('blueprint_v1_save_failure_recovery_desktop.png');

    await setViewport(390, 844, true);
    const mobRecoveryOverflow = await evalScript(`document.documentElement.scrollWidth - window.innerWidth`);
    assert(mobRecoveryOverflow <= 2, `Mobile 390px failure recovery state has zero horizontal overflow (${mobRecoveryOverflow})`);
    await captureViewportScreenshot('blueprint_v1_save_failure_recovery_mobile.png');

    // Switch back to Desktop, click Retry save (#cnmBpRetrySaveBtn), then reload page and confirm server persistence!
    await setViewport(1366, 900, false);
    await evalScript(`document.getElementById('cnmBpRetrySaveBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmBpRecoveryBanner').hidden
         && !localStorage.getItem('cnm_bp_recovery_v1_u' + ${JSON.stringify(String(studentId))})`,
        12000,
        'Retry save succeeded and cleared temporary recovery draft'
    );

    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/blueprint` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmBpDesktopGoalCard')`,
        15000,
        'Blueprint page reloaded from server'
    );

    const afterReloadCheck = await evalScript(`(() => {
        return {
            goalText: (document.querySelector('#cnmBpDesktopGoalCard .cnm-bp-goal-text') || {}).textContent?.trim() || '',
            availText: (document.querySelector('#cnmBpDesktopCapacityCard .cnm-bp-cap-available') || {}).textContent?.trim() || '',
            recoveryHidden: document.getElementById('cnmBpRecoveryBanner').hidden
        };
    })()`);
    assert(
        afterReloadCheck.goalText === customGoalText
        && afterReloadCheck.availText === '21h'
        && afterReloadCheck.recoveryHidden,
        `Reload after Retry save restores authoritative server-saved goal and 21h availability (${afterReloadCheck.availText})`
    );

    // =========================================================================
    // STEP 4: Edit Phase Priorities & Milestone Criteria + Shortened Horizon Preview
    // =========================================================================
    logStep('4. Edit Phase 1 priorities & milestone criteria, then Preview & Apply shortened 45-day exam horizon');
    await evalScript(`document.querySelector('#cnmBpDesktopRoadmapCard [data-bp-action="open-phase-modal"][data-phase-num="1"]').click()`);
    await waitForCondition(`!document.getElementById('cnmBpPhaseModal').hidden`, 4000, 'Phase & Milestone editor modal opened');

    const customPhaseTitle = 'Repair Mechanics & Torque Foundations';
    const customMsTitle = 'Solve rotational dynamics sets independently';
    const customCritText = 'Derive parallel and perpendicular axis theorems without notes.';

    await evalScript(`(() => {
        const pTitle = document.getElementById('cnmBpPhaseTitleInput');
        pTitle.value = ${JSON.stringify(customPhaseTitle)};
        pTitle.dispatchEvent(new Event('input', { bubbles: true }));

        const msTitle = document.getElementById('cnmBpMsTitleInput');
        msTitle.value = ${JSON.stringify(customMsTitle)};
        msTitle.dispatchEvent(new Event('input', { bubbles: true }));

        const firstCrit = document.querySelector('#cnmBpMsCriteriaEditor [data-crit-field="text"]');
        if (firstCrit) {
            firstCrit.value = ${JSON.stringify(customCritText)};
            firstCrit.dispatchEvent(new Event('input', { bubbles: true }));
        }

        document.getElementById('cnmBpSavePhaseBtn').click();
    })()`);

    await waitForCondition(
        `document.getElementById('cnmBpPhaseModal').hidden
         && (document.getElementById('cnmBpMilestoneHeading') || {}).textContent?.trim() === ${JSON.stringify(customMsTitle)}`,
        12000,
        'Edited phase title, milestone goal & criterion saved and rendered'
    );

    // Open Adjust blueprint, enter shortened exam date (+45d), click Preview proposed changes (non-mutating), then Apply
    await evalScript(`document.getElementById('cnmBpDesktopAdjustBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmBpAdjustModal').hidden`, 4000, 'Adjust modal opened for shortened exam date');

    await evalScript(`(() => {
        const exInput = document.getElementById('cnmBpInputExamDate');
        exInput.value = ${JSON.stringify(shortExamDate)};
        exInput.dispatchEvent(new Event('input', { bubbles: true }));
        exInput.dispatchEvent(new Event('change', { bubbles: true }));
        document.getElementById('cnmBpPreviewAdjustBtn').click();
    })()`);

    await waitForCondition(
        `!document.getElementById('cnmBpPreviewModal').hidden
         && (document.getElementById('cnmBpPreviewBody') || {}).textContent?.includes('Existing Commitments Preserved')`,
        12000,
        'Non-mutating Preview proposed changes modal rendered'
    );

    const previewInspection = await evalScript(`(() => {
        return {
            bgHeadingStill90: (document.getElementById('cnmBpPageHeading') || {}).textContent?.trim() || '',
            previewText: (document.getElementById('cnmBpPreviewBody') || {}).textContent?.replace(/\\s+/g, ' ').trim() || ''
        };
    })()`);
    assert(
        previewInspection.bgHeadingStill90 === 'Your next 90 days.'
        && previewInspection.previewText.includes('1 manual Weekly Planner task(s)')
        && previewInspection.previewText.includes('1 customized phase(s) are preserved'),
        'Preview proposed changes inspects diff without mutating saved Blueprint and reports preserved manual commitments & custom phases'
    );

    await evalScript(`document.getElementById('cnmBpApplyPreviewBtn').click()`);
    await waitForCondition(
        `document.getElementById('cnmBpPreviewModal').hidden
         && !(document.getElementById('cnmBpPageHeading') || {}).textContent?.includes('90 days')`,
        12000,
        'Shortened exam horizon applied'
    );

    const shortenedCheck = await evalScript(`(() => {
        return {
            heading: (document.getElementById('cnmBpPageHeading') || {}).textContent?.trim() || '',
            goalCardText: (document.getElementById('cnmBpDesktopGoalCard') || {}).textContent?.replace(/\\s+/g, ' ').trim() || '',
            roadmapText: (document.getElementById('cnmBpDesktopRoadmapCard') || {}).textContent?.replace(/\\s+/g, ' ').trim() || ''
        };
    })()`);
    assert(
        shortenedCheck.heading.startsWith('Your next 4')
        && !shortenedCheck.heading.includes('90 days')
        && shortenedCheck.goalCardText.includes('fewer than 90 days remain')
        && (shortenedCheck.roadmapText.includes(customPhaseTitle.toUpperCase()) || shortenedCheck.roadmapText.includes(customPhaseTitle)),
        `Shortened horizon displays "${shortenedCheck.heading}" without suggesting 90 days remain and preserves custom phase title`
    );

    await captureViewportScreenshot('blueprint_v1_shortened_horizon_desktop.png', true);

    // =========================================================================
    // STEP 5: Established State + Non-Auto-Scheduling "Plan this week" + Selective Apply
    // =========================================================================
    logStep('5. Complete topic ratings -> Established state -> Non-auto-scheduling Plan this week -> Selective apply -> Weekly Planner');
    runPhpHelper([
        '--helper-action=complete_all_ratings',
        `--student-id=${studentId}`,
        `--subtopic-id=${unratedSubtopicId}`
    ]);

    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/blueprint` });
    await waitForCondition(
        `document.readyState === 'complete'
         && !!document.querySelector('#cnmBpDesktopGoalCard [data-plan-status-state="established"]')`,
        15000,
        'Established Blueprint status rendered after completing ratings'
    );

    const publishCallsBeforeModal = apiStatuses.filter(s => s.url.includes('/blueprint/publish')).length;
    await evalScript(`document.getElementById('cnmBpDesktopPlanWeekBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmBpPlanWeekModal').hidden`, 5000, 'Plan this week modal opened');
    await new Promise(r => setTimeout(r, 300));
    const publishCallsAfterModal = apiStatuses.filter(s => s.url.includes('/blueprint/publish')).length;
    assert(
        publishCallsAfterModal === publishCallsBeforeModal,
        'Opening "Plan this week" modal did NOT silently schedule or publish tasks'
    );

    // Clear all, then explicitly select ONLY 2 tasks (re-querying live DOM after each change re-render)
    const selectedTwoCount = await evalScript(`(() => {
        const clearBtn = document.querySelector('#cnmBpPlanWeekModal [data-bp-action="clear-all-week-tasks"]');
        if (clearBtn) clearBtn.click();
        let picked = 0;
        for (let i = 0; i < 2; i++) {
            const unchecked = document.querySelector('#cnmBpPlanWeekTaskList input[data-week-task-checkbox]:not(:disabled):not(:checked)');
            if (!unchecked) break;
            unchecked.checked = true;
            unchecked.dispatchEvent(new Event('change', { bubbles: true }));
            picked++;
        }
        return picked;
    })()`);
    assert(selectedTwoCount === 2, `Explicitly selected ${selectedTwoCount} tasks in Plan this week modal`);

    await captureViewportScreenshot('blueprint_v1_plan_this_week_desktop.png');

    await evalScript(`document.getElementById('cnmBpApplyWeekTasksBtn').click()`);
    await waitForCondition(
        `document.querySelectorAll('#cnmBpPlanWeekTaskList .cnm-bp-task-scheduled-tag').length === 2`,
        15000,
        'Selected 2 tasks applied to Weekly Planner and marked "Already in Weekly Planner"'
    );

    await evalScript(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))`);
    await waitForCondition(`document.getElementById('cnmBpPlanWeekModal').hidden`, 4000, 'Plan this week modal closed');

    await captureViewportScreenshot('blueprint_v1_established_desktop.png', true);

    await setViewport(390, 844, true);
    const estMobOverflow = await evalScript(`document.documentElement.scrollWidth - window.innerWidth`);
    assert(estMobOverflow <= 2, `Established mobile 390px layout has zero horizontal overflow (${estMobOverflow})`);
    await captureViewportScreenshot('blueprint_v1_established_mobile.png', true);

    // Navigate via "Open Weekly Planner ->" to verify downstream Weekly Planner handoff & manual task preservation
    await setViewport(1366, 900, false);
    await evalScript(`document.getElementById('cnmBpDesktopPlanWeekBtn').click()`);
    await waitForCondition(`!document.getElementById('cnmBpPlanWeekModal').hidden`, 4000, 'Plan this week modal reopened for handoff link');
    await evalScript(`document.getElementById('cnmBpOpenWeeklyPlannerLink').click()`);

    await waitForCondition(
        `window.location.hash === '#plan'
         && !!document.getElementById('cnm-week-matrix')
         && document.getElementById('cnm-week-matrix').textContent.includes('Blueprint')`,
        20000,
        'Weekly Planner (#plan) loaded showing synced Blueprint tasks'
    );

    const downstreamState = await evalScript(`(() => {
        const bpBanner = document.getElementById('cnm-plan-blueprint-context-banner');
        const weekGrid = document.getElementById('cnm-week-matrix');
        return {
            bannerVisible: bpBanner ? getComputedStyle(bpBanner).display !== 'none' : false,
            weekText: weekGrid ? weekGrid.textContent.replace(/\\s+/g, ' ').trim() : ''
        };
    })()`);
    assert(
        downstreamState.bannerVisible
        && downstreamState.weekText.includes('School Coaching Doubt Sheet')
        && downstreamState.weekText.includes('Blueprint'),
        'Weekly Planner displays Blueprint context banner, synced Blueprint tasks, and preserved manual task ("School Coaching Doubt Sheet")'
    );

    await captureViewportScreenshot('blueprint_v1_downstream_weekly_planner_desktop.png');

    // =========================================================================
    // STEP 6: Linked Parent Read-Only View (/dashboard/refocus/blueprint?student_id=...)
    // =========================================================================
    logStep('6. Linked Parent read-only view strips mutation actions and private mentor guidance');
    await setCookie(parentCookie);
    await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/blueprint?student_id=${studentId}` });
    await waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmBpParentReadOnlyBadge')`,
        15000,
        'Parent read-only Blueprint view rendered'
    );

    const parentState = await evalScript(`(() => {
        return {
            overflowPx: document.documentElement.scrollWidth - window.innerWidth,
            badgeText: (document.getElementById('cnmBpParentReadOnlyBadge') || {}).textContent?.trim() || '',
            hasAdjustBtn: !!document.getElementById('cnmBpDesktopAdjustBtn'),
            hasPlanWeekBtn: !!document.getElementById('cnmBpDesktopPlanWeekBtn'),
            hasPhaseEditBtns: document.querySelectorAll('[data-bp-action="open-phase-modal"]').length,
            hasMentorCard: !!document.getElementById('cnmBpDesktopMentorCard')
        };
    })()`);

    assert(
        parentState.overflowPx <= 2
        && parentState.badgeText.includes('Parent read-only view')
        && !parentState.hasAdjustBtn
        && !parentState.hasPlanWeekBtn
        && parentState.hasPhaseEditBtns === 0
        && !parentState.hasMentorCard,
        'Linked parent view is strictly read-only, has zero horizontal overflow, and strips private mentor guidance'
    );

    await captureViewportScreenshot('blueprint_v1_parent_readonly_desktop.png', true);

    assert(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire journey (count=${jsErrors.length})`);

    console.log('\n====================================================================');
    console.log('  ALL HEADLESS CHROME BLUEPRINT V1 BROWSER CHECKS PASSED');
    console.log('====================================================================');

    ws.close();
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('\n[BROWSER_TEST_FAILURE]', err && err.stack ? err.stack : err);
    process.exit(1);
});
