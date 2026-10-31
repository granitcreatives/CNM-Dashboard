const { spawn, execFileSync, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let studentId = '';
    let taskAId = '';
    let taskBId = '';
    let todayDate = '';
    let tomorrowDate = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--task-a-id') taskAId = args[++i];
        if (args[i] === '--task-b-id') taskBId = args[++i];
        if (args[i] === '--today-date') todayDate = args[++i];
        if (args[i] === '--tomorrow-date') tomorrowDate = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_fb_outcome_rec_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9256;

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
        console.error('FATAL: Inner journey deadline (85s) exceeded in RefocusFocusBlocksOutcomeRecoveryBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 85000);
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
                await new Promise(r => setTimeout(r, 200));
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
                await new Promise(r => setTimeout(r, 120));
            }
            throw new Error(`Timed out (${timeoutMs}ms) waiting for: ${desc}`);
        }

        async function setViewport(width, height, mobile = false) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
        }

        return { ws, send, evalScript, waitForCondition, setViewport, jsErrors };
    }

    const tab = await createCdpTab();
    let currentStep = 'startup';
    function logStep(label) {
        currentStep = label;
        console.log(`\n[${new Date().toISOString()}] [STEP] ${label}`);
    }
    function assert(cond, msg) {
        if (!cond) throw new Error(`ASSERTION FAILED (${currentStep}): ${msg}`);
        console.log(`  [PASS] ${msg}`);
    }

    await tab.send('Page.navigate', { url: 'about:blank' });
    await tab.waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank');
    await tab.send('Network.clearBrowserCookies');
    const eqIdx = studentCookie.indexOf('=');
    await tab.send('Network.setCookie', {
        name: studentCookie.slice(0, eqIdx).trim(),
        value: studentCookie.slice(eqIdx + 1).trim(),
        domain: 'cnm-student-dashboard.local',
        path: '/',
        httpOnly: true
    });
    await tab.setViewport(1440, 900, false);

    // -------------------------------------------------------------------------
    // STEP 1: Complete & save one qualifying 28-minute Focus Block for Task A
    // -------------------------------------------------------------------------
    logStep('1. Complete and save one qualifying 28m Focus Block for Task A (60m)');
    const focusUrlA = `${siteUrl}/dashboard/refocus/focus-blocks?focus_task_id=${encodeURIComponent(taskAId)}`;
    await tab.send('Page.navigate', { url: focusUrlA });
    await tab.waitForCondition(
        'document.readyState === "complete" && !!window.__cnmFocusBlocksRuntime && !document.getElementById("cnmFbReadySection").hidden',
        15000,
        'Focus Blocks Ready screen loaded for Task A'
    );

    await tab.evalScript('document.getElementById("cnmFbStartBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbActiveSection").hidden && !!window.__cnmFocusBlocksRuntime.getState().vm.active_session',
        10000,
        'Focus Block started for Task A'
    );

    const ffA = runPhpHelper(['--helper-action=fast_forward_active', `--student-id=${studentId}`, '--duration-seconds=1680']);
    assert(ffA.ok === true, 'Fast-forwarded active Focus Block to 1680s (28m)');

    await tab.evalScript('document.getElementById("cnmFbFinishBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbFinishSection").hidden',
        10000,
        'Finish screen visible for Task A'
    );

    await tab.evalScript(`(() => {
        const r = document.getElementById('cnmFbReflectionInput');
        r.value = 'Completed first 4 torque equilibrium problems.';
        r.dispatchEvent(new Event('input', { bubbles: true }));
        document.getElementById('cnmFbSaveSessionBtn').click();
    })()`);
    await tab.waitForCondition(
        '!document.getElementById("cnmFbSavedSection").hidden && !!window.__cnmFocusBlocksRuntime.getState().savedSessionReceipt',
        10000,
        'Saved Session receipt visible for Task A'
    );

    const savedReceiptA = await tab.evalScript('window.__cnmFocusBlocksRuntime.getState().savedSessionReceipt');
    assert(savedReceiptA && savedReceiptA.mission_id === taskAId && savedReceiptA.session_uuid, `Saved session receipt bound to Task A (session_uuid=${savedReceiptA.session_uuid})`);

    const baseStateA = runPhpHelper(['--helper-action=inspect_state', `--student-id=${studentId}`, `--task-id=${taskAId}`]);
    assert(
        baseStateA.focus_session_count === 1
        && baseStateA.total_timer_seconds === 1680
        && baseStateA.total_xp === 100
        && baseStateA.fb_xp_tx_count === 1
        && baseStateA.fb_win_count === 1
        && baseStateA.dm_xp_tx_count === 0
        && baseStateA.dm_win_count === 0
        && baseStateA.outcome_state === null,
        'Baseline after Focus Block save: 1680s timer, 100 XP, 1 Focus Block win, 0 mission outcomes yet'
    );

    // -------------------------------------------------------------------------
    // STEP 2: Open Record mission outcome, enter Partial (18m remaining, rescheduled to tomorrow), and interrupt outcome response (503)
    // -------------------------------------------------------------------------
    logStep('2. Open Record mission outcome, enter Partial (18m remaining -> tomorrow), and interrupt outcome response');
    await tab.evalScript('document.getElementById("cnmFbOpenMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbMissionOutcomeModal").hidden && window.__cnmFocusBlocksRuntime.getState().outcomeModal.authoritativeFetched === true',
        10000,
        'Mission outcome modal opened with authoritative mission state'
    );

    await tab.evalScript(`(() => {
        const partRadio = document.getElementById('cnmFbChoicePartial');
        partRadio.checked = true;
        partRadio.dispatchEvent(new Event('change', { bubbles: true }));

        const compEl = document.getElementById('cnmFbPartialCompletedMins');
        compEl.value = '28';
        compEl.dispatchEvent(new Event('input', { bubbles: true }));

        const untimedEl = document.getElementById('cnmFbPartialRemainingUntimed');
        untimedEl.checked = false;
        untimedEl.dispatchEvent(new Event('change', { bubbles: true }));

        const remEl = document.getElementById('cnmFbPartialRemainingMins');
        remEl.value = '18';
        remEl.dispatchEvent(new Event('input', { bubbles: true }));

        const nextEl = document.getElementById('cnmFbPartialNextStep');
        nextEl.value = 'Finish problems 5 through 8 without hints';
        nextEl.dispatchEvent(new Event('input', { bubbles: true }));

        const modeEl = document.getElementById('cnmFbRemainingScheduleMode');
        modeEl.value = 'date';
        modeEl.dispatchEvent(new Event('change', { bubbles: true }));

        const targetEl = document.getElementById('cnmFbRemainingTargetDate');
        targetEl.value = ${JSON.stringify(tomorrowDate)};
        targetEl.dispatchEvent(new Event('change', { bubbles: true }));

        const noteEl = document.getElementById('cnmFbOutcomeNote');
        noteEl.value = 'Solved 1-4 cleanly during 28m Focus Block';
        noteEl.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);

    runPhpHelper(['--helper-action=arm_dm_fail', `--student-id=${studentId}`, '--operation=outcome', '--count=1']);

    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbOutcomeFormError").hidden && window.__cnmFocusBlocksRuntime.getState().inFlight === false',
        10000,
        'Interrupted outcome response surfaced error while saving draft on device'
    );

    const preReloadModal = await tab.evalScript(`({
        actionId: window.__cnmFocusBlocksRuntime.getState().outcomeModal.actionId,
        sessionUuid: window.__cnmFocusBlocksRuntime.getState().outcomeModal.sessionUuid,
        taskId: window.__cnmFocusBlocksRuntime.getState().outcomeModal.taskId,
        expectedRevision: window.__cnmFocusBlocksRuntime.getState().outcomeModal.expectedRevision,
        errText: document.getElementById('cnmFbOutcomeFormError').textContent.trim(),
    })`);
    assert(
        preReloadModal.actionId && preReloadModal.sessionUuid === savedReceiptA.session_uuid && preReloadModal.taskId === taskAId,
        `Draft captured pre-reload identity (actionId=${preReloadModal.actionId}, sessionUuid=${preReloadModal.sessionUuid})`
    );
    assert(
        preReloadModal.errText.includes('Saved on this device'),
        `Interrupted outcome error confirmed verified local persistence ("${preReloadModal.errText}")`
    );

    // Bump planner revision concurrently BEFORE reload so pre-reload revision is stale
    const bump1 = runPhpHelper(['--helper-action=bump_planner_revision', `--student-id=${studentId}`]);
    assert(bump1.new_revision > preReloadModal.expectedRevision, `Concurrent planner edit bumped revision (${preReloadModal.expectedRevision} -> ${bump1.new_revision})`);

    // -------------------------------------------------------------------------
    // STEP 3: Full Page Reload -> Detect pending draft on load & offer Resume outcome draft (Desktop + 390px Mobile check)
    // -------------------------------------------------------------------------
    logStep('3. Reload page -> verify pending mission-outcome draft detected on page load and Resume outcome draft offered');
    await tab.send('Page.reload', { ignoreCache: true });
    await tab.waitForCondition(
        'document.readyState === "complete" && !!window.__cnmFocusBlocksRuntime && !document.getElementById("cnmFbOutcomeRecoveryBanner").hidden',
        15000,
        'Outcome recovery banner detected and visible on page load'
    );

    const loadBannerInfo = await tab.evalScript(`(() => {
        const banner = document.getElementById('cnmFbOutcomeRecoveryBanner');
        const resumeBtn = document.getElementById('cnmFbResumeOutcomeDraftBtn');
        const discardBtn = document.getElementById('cnmFbDiscardOutcomeDraftBtn');
        const connText = document.getElementById('cnmFbConnStatusText');
        const r = resumeBtn.getBoundingClientRect();
        const d = discardBtn.getBoundingClientRect();
        return {
            bannerVisible: !banner.hidden,
            bodyText: document.getElementById('cnmFbOutcomeRecoveryBody').textContent.trim(),
            resumeLabel: resumeBtn.textContent.trim(),
            resumeW: Math.round(r.width),
            resumeH: Math.round(r.height),
            discardW: Math.round(d.width),
            discardH: Math.round(d.height),
            connStatus: connText ? connText.textContent.trim() : '',
            overflowPx: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
        };
    })()`);
    assert(loadBannerInfo.bannerVisible === true, 'Pending mission-outcome recovery banner visible on page load');
    assert(loadBannerInfo.resumeLabel === 'Resume outcome draft', `Exact CTA label rendered: "${loadBannerInfo.resumeLabel}"`);
    assert(loadBannerInfo.resumeW >= 44 && loadBannerInfo.resumeH >= 44 && loadBannerInfo.discardW >= 44 && loadBannerInfo.discardH >= 44, `Desktop touch targets >= 44x44px (Resume=${loadBannerInfo.resumeW}x${loadBannerInfo.resumeH})`);
    assert(loadBannerInfo.overflowPx === 0, 'Desktop zero horizontal overflow with outcome recovery banner');
    assert(loadBannerInfo.connStatus === 'Outcome draft pending', `Header status pill reflects "${loadBannerInfo.connStatus}"`);

    // Quick 390x844 mobile viewport check on the new Resume outcome draft banner
    await tab.setViewport(390, 844, true);
    const mobileBannerCheck = await tab.evalScript(`(() => {
        const resumeBtn = document.getElementById('cnmFbResumeOutcomeDraftBtn');
        const r = resumeBtn.getBoundingClientRect();
        return {
            overflowPx: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
            w: Math.round(r.width),
            h: Math.round(r.height),
        };
    })()`);
    assert(mobileBannerCheck.overflowPx === 0 && mobileBannerCheck.w >= 44 && mobileBannerCheck.h >= 44, `390px mobile zero horizontal overflow & Resume outcome draft >= 44x44px (${mobileBannerCheck.w}x${mobileBannerCheck.h})`);
    await tab.setViewport(1440, 900, false);

    // -------------------------------------------------------------------------
    // STEP 4: Click Resume outcome draft -> verify restored identity, fields, and authoritative mission fetch
    // -------------------------------------------------------------------------
    logStep('4. Click Resume outcome draft -> verify restored mission/session/action identity, remaining effort, scheduling choices, and authoritative fetch');
    await tab.evalScript('document.getElementById("cnmFbResumeOutcomeDraftBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbMissionOutcomeModal").hidden && window.__cnmFocusBlocksRuntime.getState().outcomeModal.isRecoveredDraft === true',
        10000,
        'Mission outcome modal restored from Resume outcome draft'
    );

    const restoredCheck = await tab.evalScript(`(() => {
        const om = window.__cnmFocusBlocksRuntime.getState().outcomeModal;
        const checkedRadio = document.querySelector('#cnmFbMissionOutcomeForm input[name="mission_outcome"]:checked');
        return {
            taskId: om.taskId,
            sessionUuid: om.sessionUuid,
            actionId: om.actionId,
            authoritativeFetched: om.authoritativeFetched,
            expectedRevision: om.expectedRevision,
            outcome: checkedRadio ? checkedRadio.value : '',
            completedEffort: document.getElementById('cnmFbPartialCompletedMins').value,
            remainingEffort: document.getElementById('cnmFbPartialRemainingMins').value,
            leaveUntimed: document.getElementById('cnmFbPartialRemainingUntimed').checked,
            nextStep: document.getElementById('cnmFbPartialNextStep').value,
            scheduleMode: document.getElementById('cnmFbRemainingScheduleMode').value,
            targetDate: document.getElementById('cnmFbRemainingTargetDate').value,
            note: document.getElementById('cnmFbOutcomeNote').value,
        };
    })()`);

    assert(restoredCheck.taskId === taskAId, `Restored exact mission identity (${restoredCheck.taskId})`);
    assert(restoredCheck.sessionUuid === savedReceiptA.session_uuid, `Restored exact session identity (${restoredCheck.sessionUuid})`);
    assert(restoredCheck.actionId === preReloadModal.actionId, `Restored exact action identity (${restoredCheck.actionId})`);
    assert(restoredCheck.authoritativeFetched === true && restoredCheck.expectedRevision === bump1.new_revision, `Fetched authoritative mission & planner revision before submission (revision=${restoredCheck.expectedRevision})`);
    assert(
        restoredCheck.outcome === 'partial'
        && restoredCheck.completedEffort === '28'
        && restoredCheck.remainingEffort === '18'
        && restoredCheck.leaveUntimed === false
        && restoredCheck.nextStep === 'Finish problems 5 through 8 without hints'
        && restoredCheck.scheduleMode === 'date'
        && restoredCheck.targetDate === tomorrowDate
        && restoredCheck.note === 'Solved 1-4 cleanly during 28m Focus Block',
        'Restored selected outcome (partial), remaining effort (18m), completed effort (28m), scheduling mode (date -> tomorrow), next step, and note'
    );

    // -------------------------------------------------------------------------
    // STEP 5: Stale-plan 409 conflict checks (both unrefreshed-409 honesty guard AND real Daily Missions 409 revision_conflict -> retry)
    // -------------------------------------------------------------------------
    logStep('5A. Verify unrefreshed 409 NEVER claims "Refreshed latest revision"');
    await tab.evalScript(`(() => {
        const origFetch = window.fetch;
        window.__cnmOrigFetch = origFetch;
        window.fetch = async function (url, opts) {
            const u = String(url);
            if (u.includes('/task/outcome')) {
                return new Response(JSON.stringify({
                    status: 'conflict',
                    error_code: 'revision_conflict',
                    error: 'Your plan was updated in another tab or Weekly Planner session. Latest schedule loaded—review and save your changes.',
                    missions_view: null
                }), { status: 409, headers: { 'Content-Type': 'application/json' } });
            }
            if (u.includes('/refocus/focus-blocks') || u.includes('/refocus/daily-missions')) {
                return new Response(JSON.stringify({
                    status: 'unavailable',
                    error: 'Temporary read outage'
                }), { status: 503, headers: { 'Content-Type': 'application/json' } });
            }
            return origFetch.apply(this, arguments);
        };
    })()`);

    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        'window.__cnmFocusBlocksRuntime.getState().inFlight === false && document.getElementById("cnmFbOutcomeFormError").textContent.includes("could not be loaded")',
        10000,
        'Unrefreshed 409 handled honestly'
    );
    const unrefreshedCheck = await tab.evalScript(`({
        errText: document.getElementById('cnmFbOutcomeFormError').textContent.trim(),
        authoritativeFetched: window.__cnmFocusBlocksRuntime.getState().outcomeModal.authoritativeFetched,
    })`);
    assert(
        !unrefreshedCheck.errText.includes('Refreshed latest revision')
        && !unrefreshedCheck.errText.includes('Latest schedule loaded')
        && unrefreshedCheck.authoritativeFetched === false,
        `Unrefreshed 409 never falsely claimed refreshed revision ("${unrefreshedCheck.errText}")`
    );

    // Restore real window.fetch and mark authoritativeFetched=true at bump1.new_revision, then bump server revision to trigger a REAL backend 409 revision_conflict!
    await tab.evalScript(`(() => {
        if (window.__cnmOrigFetch) {
            window.fetch = window.__cnmOrigFetch;
            delete window.__cnmOrigFetch;
        }
        window.__cnmFocusBlocksRuntime.getState().outcomeModal.authoritativeFetched = true;
    })()`);

    logStep('5B. Trigger real backend 409 revision_conflict with real missions_view contract, then retry cleanly');
    const bump2 = runPhpHelper(['--helper-action=bump_planner_revision', `--student-id=${studentId}`]);
    assert(bump2.new_revision > bump1.new_revision, `Second concurrent planner edit bumped revision (${bump1.new_revision} -> ${bump2.new_revision})`);

    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        'window.__cnmFocusBlocksRuntime.getState().inFlight === false && window.__cnmFocusBlocksRuntime.getState().outcomeModal.expectedRevision === ' + bump2.new_revision,
        10000,
        'Real 409 revision_conflict refreshed expectedRevision from real Daily Missions missions_view / current_revision response'
    );

    const realConflictCheck = await tab.evalScript(`({
        errText: document.getElementById('cnmFbOutcomeFormError').textContent.trim(),
        expectedRevision: window.__cnmFocusBlocksRuntime.getState().outcomeModal.expectedRevision,
        actionId: window.__cnmFocusBlocksRuntime.getState().outcomeModal.actionId,
        remainingEffort: document.getElementById('cnmFbPartialRemainingMins').value,
        targetDate: document.getElementById('cnmFbRemainingTargetDate').value,
    })`);
    assert(
        realConflictCheck.expectedRevision === bump2.new_revision
        && realConflictCheck.errText.includes('Refreshed latest revision')
        && realConflictCheck.actionId === preReloadModal.actionId
        && realConflictCheck.remainingEffort === '18'
        && realConflictCheck.targetDate === tomorrowDate,
        `Real 409 updated revision to ${realConflictCheck.expectedRevision} and preserved draft choices & actionId (${realConflictCheck.actionId})`
    );

    // Retry submission now that revision was genuinely refreshed -> must succeed (200 OK)
    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        'document.getElementById("cnmFbMissionOutcomeModal").hidden && document.getElementById("cnmFbOutcomeRecoveryBanner").hidden',
        10000,
        'Outcome retry succeeded, modal closed, and recovery banner cleared'
    );

    const afterRetryA = runPhpHelper(['--helper-action=inspect_state', `--student-id=${studentId}`, `--task-id=${taskAId}`]);
    assert(
        afterRetryA.outcome_state === 'partial'
        && afterRetryA.duration === 18
        && afterRetryA.remaining_effort_minutes === 18
        && afterRetryA.completed_effort_minutes === 28
        && afterRetryA.original_duration === 60
        && afterRetryA.scheduled_date === tomorrowDate
        && afterRetryA.manual_reported_minutes === 0
        && afterRetryA.history_count === 1
        && afterRetryA.focus_session_count === 1
        && afterRetryA.total_timer_seconds === 1680
        && afterRetryA.total_xp === 100
        && afterRetryA.fb_xp_tx_count === 1
        && afterRetryA.fb_win_count === 1
        && afterRetryA.dm_xp_tx_count === 0
        && afterRetryA.dm_win_count === 0,
        'Verified Task A after retry: single partial outcome, preserved 18m remaining effort on tomorrow, 0 manual minutes, 1680s timer unchanged, 100 XP & 1 win unchanged (zero duplicates)'
    );

    // -------------------------------------------------------------------------
    // STEP 6: Post-commit lost outcome response (outcome_post_commit 503) -> reload -> Resume outcome draft -> idempotent retry
    // -------------------------------------------------------------------------
    logStep('6. Post-commit lost outcome response (outcome_post_commit) -> reload -> Resume outcome draft -> idempotent retry');
    const focusUrlB = `${siteUrl}/dashboard/refocus/focus-blocks?focus_task_id=${encodeURIComponent(taskBId)}`;
    await tab.send('Page.navigate', { url: focusUrlB });
    await tab.waitForCondition(
        'document.readyState === "complete" && !!window.__cnmFocusBlocksRuntime && !document.getElementById("cnmFbReadySection").hidden',
        15000,
        'Focus Blocks Ready screen loaded for Task B'
    );

    await tab.evalScript('document.getElementById("cnmFbStartBtn").click()');
    await tab.waitForCondition('!document.getElementById("cnmFbActiveSection").hidden', 10000, 'Started Focus Block for Task B');
    runPhpHelper(['--helper-action=fast_forward_active', `--student-id=${studentId}`, '--duration-seconds=1500']);
    await tab.evalScript('document.getElementById("cnmFbFinishBtn").click()');
    await tab.waitForCondition('!document.getElementById("cnmFbFinishSection").hidden', 10000, 'Finished Focus Block for Task B');
    await tab.evalScript('document.getElementById("cnmFbSaveSessionBtn").click()');
    await tab.waitForCondition('!document.getElementById("cnmFbSavedSection").hidden', 10000, 'Saved 25m Focus Block for Task B');

    await tab.evalScript('document.getElementById("cnmFbOpenMissionOutcomeBtn").click()');
    await tab.waitForCondition('!document.getElementById("cnmFbMissionOutcomeModal").hidden', 10000, 'Outcome modal opened for Task B');

    await tab.evalScript(`(() => {
        const partRadio = document.getElementById('cnmFbChoicePartial');
        partRadio.checked = true;
        partRadio.dispatchEvent(new Event('change', { bubbles: true }));

        const compEl = document.getElementById('cnmFbPartialCompletedMins');
        compEl.value = '25';
        compEl.dispatchEvent(new Event('input', { bubbles: true }));

        const remEl = document.getElementById('cnmFbPartialRemainingMins');
        remEl.value = '15';
        remEl.dispatchEvent(new Event('input', { bubbles: true }));

        const modeEl = document.getElementById('cnmFbRemainingScheduleMode');
        modeEl.value = 'unscheduled';
        modeEl.dispatchEvent(new Event('change', { bubbles: true }));

        const noteEl = document.getElementById('cnmFbOutcomeNote');
        noteEl.value = 'Post-commit lost response partial test';
        noteEl.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);

    runPhpHelper(['--helper-action=arm_dm_fail', `--student-id=${studentId}`, '--operation=outcome_post_commit', '--count=1']);

    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbOutcomeFormError").hidden && window.__cnmFocusBlocksRuntime.getState().inFlight === false',
        10000,
        'Post-commit 503 lost response triggered while server already committed outcome'
    );

    const actionIdB = await tab.evalScript('window.__cnmFocusBlocksRuntime.getState().outcomeModal.actionId');
    const midCommitB = runPhpHelper(['--helper-action=inspect_state', `--student-id=${studentId}`, `--task-id=${taskBId}`]);
    assert(
        midCommitB.outcome_state === 'partial' && midCommitB.duration === 15 && midCommitB.bucket === 'unscheduled' && midCommitB.history_count === 1,
        'Confirmed server already committed Task B partial outcome (15m unscheduled) before 503 response drop'
    );

    await tab.send('Page.reload', { ignoreCache: true });
    await tab.waitForCondition(
        'document.readyState === "complete" && !!window.__cnmFocusBlocksRuntime && !document.getElementById("cnmFbOutcomeRecoveryBanner").hidden',
        15000,
        'Outcome recovery banner detected on reload after post-commit lost response'
    );

    await tab.evalScript('document.getElementById("cnmFbResumeOutcomeDraftBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbMissionOutcomeModal").hidden && window.__cnmFocusBlocksRuntime.getState().outcomeModal.isRecoveredDraft === true',
        10000,
        'Restored Task B draft modal via Resume outcome draft'
    );

    const restoredB = await tab.evalScript(`({
        actionId: window.__cnmFocusBlocksRuntime.getState().outcomeModal.actionId,
        remainingEffort: document.getElementById('cnmFbPartialRemainingMins').value,
        scheduleMode: document.getElementById('cnmFbRemainingScheduleMode').value,
    })`);
    assert(
        restoredB.actionId === actionIdB && restoredB.remainingEffort === '15' && restoredB.scheduleMode === 'unscheduled',
        `Restored exact post-commit actionId (${restoredB.actionId}), remaining effort (15m), and unscheduled choice`
    );

    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        'document.getElementById("cnmFbMissionOutcomeModal").hidden && document.getElementById("cnmFbOutcomeRecoveryBanner").hidden',
        10000,
        'Idempotent replay of post-commit outcome draft succeeded cleanly'
    );

    const afterReplayB = runPhpHelper(['--helper-action=inspect_state', `--student-id=${studentId}`, `--task-id=${taskBId}`]);
    assert(
        afterReplayB.outcome_state === 'partial'
        && afterReplayB.bucket === 'unscheduled'
        && afterReplayB.duration === 15
        && afterReplayB.remaining_effort_minutes === 15
        && afterReplayB.completed_effort_minutes === 25
        && afterReplayB.original_duration === 45
        && afterReplayB.manual_reported_minutes === 0
        && afterReplayB.history_count === 1
        && afterReplayB.focus_session_count === 2
        && afterReplayB.total_timer_seconds === (1680 + 1500)
        && afterReplayB.total_xp === 200
        && afterReplayB.fb_xp_tx_count === 2
        && afterReplayB.fb_win_count === 2
        && afterReplayB.dm_xp_tx_count === 0
        && afterReplayB.dm_win_count === 0,
        'Post-commit replay verified: 1 history entry (completed_effort=25 not doubled, remaining=15m preserved), 3180s timer across 2 saved blocks, 200 XP & 2 wins exact (zero duplicate rewards or timer minutes)'
    );

    // -------------------------------------------------------------------------
    // STEP 7: Post-commit lost response on "Completed" outcome -> reload -> Resume outcome draft -> retry -> zero duplicate mission XP/wins or timer minutes
    // -------------------------------------------------------------------------
    logStep('7. Post-commit lost response on Completed outcome -> reload -> Resume outcome draft -> retry -> exact-once mission reward & untouched timer minutes');
    await tab.evalScript(`(() => {
        const btn = document.getElementById('cnmFbOpenMissionOutcomeBtn');
        btn.hidden = false;
        btn.click();
    })()`);
    await tab.waitForCondition('!document.getElementById("cnmFbMissionOutcomeModal").hidden', 10000, 'Reopened outcome modal for Task B completion');

    await tab.evalScript(`(() => {
        const compRadio = document.getElementById('cnmFbChoiceCompleted');
        compRadio.checked = true;
        compRadio.dispatchEvent(new Event('change', { bubbles: true }));
        const critChk = document.getElementById('cnmFbConfirmCriterionInput');
        if (critChk) critChk.checked = true;
        const noteEl = document.getElementById('cnmFbOutcomeNote');
        noteEl.value = 'Finished remaining 15m Nernst derivations cleanly';
        noteEl.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);

    runPhpHelper(['--helper-action=arm_dm_fail', `--student-id=${studentId}`, '--operation=outcome_post_commit', '--count=1']);
    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbOutcomeFormError").hidden && window.__cnmFocusBlocksRuntime.getState().inFlight === false',
        10000,
        'Post-commit 503 lost response triggered on Completed outcome'
    );
    const completeActionIdB = await tab.evalScript('window.__cnmFocusBlocksRuntime.getState().outcomeModal.actionId');

    await tab.send('Page.reload', { ignoreCache: true });
    await tab.waitForCondition(
        'document.readyState === "complete" && !!window.__cnmFocusBlocksRuntime && !document.getElementById("cnmFbOutcomeRecoveryBanner").hidden',
        15000,
        'Outcome recovery banner detected on reload for Completed draft'
    );

    await tab.evalScript('document.getElementById("cnmFbResumeOutcomeDraftBtn").click()');
    await tab.waitForCondition(
        '!document.getElementById("cnmFbMissionOutcomeModal").hidden && window.__cnmFocusBlocksRuntime.getState().outcomeModal.isRecoveredDraft === true',
        10000,
        'Restored Completed draft modal via Resume outcome draft (authoritative completed unscheduled task resolved)'
    );

    const restoredCompB = await tab.evalScript(`({
        actionId: window.__cnmFocusBlocksRuntime.getState().outcomeModal.actionId,
        missionMissing: window.__cnmFocusBlocksRuntime.getState().outcomeModal.missionMissing,
        outcome: document.querySelector('#cnmFbMissionOutcomeForm input[name="mission_outcome"]:checked').value,
        note: document.getElementById('cnmFbOutcomeNote').value,
    })`);
    assert(
        restoredCompB.actionId === completeActionIdB
        && restoredCompB.missionMissing === false
        && restoredCompB.outcome === 'completed'
        && restoredCompB.note === 'Finished remaining 15m Nernst derivations cleanly',
        `Restored Completed draft for unscheduled task without false missing-mission error (actionId=${restoredCompB.actionId})`
    );

    await tab.evalScript('document.getElementById("cnmFbSubmitMissionOutcomeBtn").click()');
    await tab.waitForCondition(
        'document.getElementById("cnmFbMissionOutcomeModal").hidden && document.getElementById("cnmFbOutcomeRecoveryBanner").hidden',
        10000,
        'Idempotent replay of Completed outcome succeeded cleanly'
    );

    const finalStateB = runPhpHelper(['--helper-action=inspect_state', `--student-id=${studentId}`, `--task-id=${taskBId}`]);
    assert(
        finalStateB.outcome_state === 'completed'
        && finalStateB.history_count === 2
        && finalStateB.manual_reported_minutes === 0
        && finalStateB.focus_session_count === 2
        && finalStateB.total_timer_seconds === 3180
        && finalStateB.fb_xp_tx_count === 2
        && finalStateB.dm_xp_tx_count === 1
        && finalStateB.total_xp === 350
        && finalStateB.fb_win_count === 2
        && finalStateB.dm_win_count === 1,
        'Completed post-commit replay verified: exact-once Daily Missions reward (+150 XP, 1 win), untouched Focus Block rewards (+200 XP, 2 wins) & 3180s timer minutes, 0 manual minutes'
    );

    assert(tab.jsErrors.length === 0, 'Zero uncaught browser JavaScript exceptions across entire scenario');
    console.log('\n[SUCCESS] All Focus Blocks mission-outcome recovery & stale-plan conflict browser assertions passed!');
    cleanup();
    process.exit(0);
}

main().catch((err) => {
    console.error('\n[FATAL_BROWSER_ERROR]', err && err.stack ? err.stack : err);
    process.exit(1);
});
