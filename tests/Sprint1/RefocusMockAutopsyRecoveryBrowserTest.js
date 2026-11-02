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
    let topicId = '';
    let practiceLessonId = '';
    let attemptIdenticalId = '';
    let attemptEditedId = '';
    let q1Id = '';
    let q2Id = '';
    let todayDate = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--topic-id') topicId = args[++i];
        if (args[i] === '--practice-lesson-id') practiceLessonId = args[++i];
        if (args[i] === '--attempt-identical-id') attemptIdenticalId = args[++i];
        if (args[i] === '--attempt-edited-id') attemptEditedId = args[++i];
        if (args[i] === '--q1-id') q1Id = args[++i];
        if (args[i] === '--q2-id') q2Id = args[++i];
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
        const out = execFileSync(phpExe, cli, { encoding: 'utf8', timeout: 15000 });
        const lines = out.trim().split(/\r?\n/).map(s => s.trim()).filter(Boolean);
        const jsonLine = lines.reverse().find(s => s.startsWith('{') && s.endsWith('}')) || '{}';
        console.log('  [PHP_HELPER]', jsonLine);
        return JSON.parse(jsonLine);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_mock_autopsy_rec_cdp_'));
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
        console.error('FATAL: Inner journey deadline (82s) exceeded in RefocusMockAutopsyRecoveryBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 82000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    async function createCdpTab() {
        let targetData = null;
        const deadline = Date.now() + 12000;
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

        async function waitForCondition(expr, timeoutMs = 12000, desc = '') {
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

        return { targetData, ws, send, evalScript, waitForCondition, setViewport, jsErrors };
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

    async function setCookieOnTab(t, cookieStr) {
        await t.send('Page.navigate', { url: 'about:blank' });
        await t.waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank');
        await t.send('Network.clearBrowserCookies');
        if (!cookieStr) return;
        const eqIdx = cookieStr.indexOf('=');
        await t.send('Network.setCookie', {
            name: cookieStr.slice(0, eqIdx).trim(),
            value: cookieStr.slice(eqIdx + 1).trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function captureShot(t, filename) {
        await t.send('Page.bringToFront').catch(() => {});
        await new Promise(r => setTimeout(r, 180));
        const dims = await t.evalScript('({ w: window.innerWidth, h: window.innerHeight })');
        const shot = await t.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }, 20000);
        const buf = Buffer.from(shot.data, 'base64');
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    async function assertZeroOverflow(t, label) {
        const res = await t.evalScript(`(() => ({ vw: window.innerWidth, sw: document.documentElement.scrollWidth }))()`);
        assert(res.sw <= res.vw, `[${label}] Zero horizontal overflow (scrollWidth=${res.sw}, innerWidth=${res.vw})`);
    }

    try {
        await tab.setViewport(1440, 900, false);
        await setCookieOnTab(tab, studentCookie);

        // =========================================================================
        // SCENARIO A: Partial Commit (after_first_planner_task) -> Full Reload -> Identical Retry Recovery
        // =========================================================================
        logStep('1. Scenario A: Inject failure after 1st planner task -> clear localStorage + reload -> verify honest partial state -> identical retry resumes cleanly');

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy?attempt_id=${attemptIdenticalId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaWorkspaceView').hidden`,
            15000,
            'Workspace opened for attemptIdenticalId=' + attemptIdenticalId
        );

        // Open Step 3 directly and configure Q1 (dated today, 30 min, Revision Queue opt-in) & Q2 (unscheduled, 25 min)
        await tab.evalScript(`document.getElementById('cnmMaStepBtn3').click()`);
        await tab.waitForCondition(`!document.getElementById('cnmMaStep3Panel').hidden`, 6000, 'Step 3 opened');

        const configuredA = await tab.evalScript(`(() => {
            const getQ1 = () => document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}_"]');
            const getQ2 = () => document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q2Id}_"]');
            if (!getQ1() || !getQ2()) return { ok: false };

            const s1 = getQ1().querySelector('.cnm-ma-cor-sched');
            if (s1 && s1.value !== 'dated') {
                s1.value = 'dated';
                s1.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const d1 = getQ1().querySelector('.cnm-ma-cor-date');
            if (d1) {
                d1.value = ${JSON.stringify(todayDate)};
                d1.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const m1 = getQ1().querySelector('.cnm-ma-cor-mins');
            if (m1) {
                m1.value = '30';
                m1.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const r1 = getQ1().querySelector('.cnm-ma-cor-revision');
            if (r1 && !r1.checked) {
                r1.checked = true;
                r1.dispatchEvent(new Event('change', { bubbles: true }));
            }

            const s2 = getQ2().querySelector('.cnm-ma-cor-sched');
            if (s2 && s2.value !== 'unscheduled') {
                s2.value = 'unscheduled';
                s2.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const m2 = getQ2().querySelector('.cnm-ma-cor-mins');
            if (m2) {
                m2.value = '25';
                m2.dispatchEvent(new Event('input', { bubbles: true }));
            }
            return { ok: true, q1Title: getQ1().querySelector('.cnm-ma-cor-title')?.value || '' };
        })()`);
        assert(configuredA.ok, `Configured 2 corrections in Step 3 for Scenario A (Q1="${configuredA.q1Title}")`);

        // Arm mid-commit failure after Task 1 is created in canonical power_planner
        runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=after_first_planner_task', '--count=1']);
        await tab.evalScript(`document.getElementById('cnmMaStep3ApplyBtn').click()`);
        await tab.waitForCondition(
            `(document.getElementById('cnmMaSaveStateBadge')?.getAttribute('data-state') || '') === 'failed'`,
            10000,
            'HTTP 503 failure surfaced after first planner task was created'
        );

        const midDbA = runPhpHelper([
            '--helper-action=inspect_attempt_state',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptIdenticalId}`,
            `--q1-id=${q1Id}`,
            `--q2-id=${q2Id}`,
            `--today-date=${todayDate}`
        ]);
        assert(
            midDbA.matching_tasks_count === 1
            && midDbA.q1_matches === 1
            && midDbA.q2_matches === 0
            && midDbA.review_items_count === 0
            && midDbA.has_in_progress_op === true
            && midDbA.autopsy_status === 'in_progress',
            `Durable in_progress ledger bound after Task 1 creation (tasks=${midDbA.matching_tasks_count}, revisions=${midDbA.review_items_count}, status=${midDbA.autopsy_status})`
        );

        // Clear localStorage completely and perform a full page reload to prove server-backed reload recovery!
        await tab.evalScript(`window.localStorage.clear()`);
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaRecoveryBanner').hidden && !document.getElementById('cnmMaStep3Panel').hidden`,
            12000,
            'Reloaded directly into Step 3 with durable server-backed partial recovery banner'
        );

        const reloadUiA = await tab.evalScript(`(() => {
            const q1Card = document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}_"]');
            return {
                saveState: document.getElementById('cnmMaSaveStateText')?.textContent.trim() || '',
                badges: document.getElementById('cnmMaTestBadges')?.textContent || '',
                recTitle: document.getElementById('cnmMaRecoveryTitle')?.textContent.trim() || '',
                recPill: document.getElementById('cnmMaRecoveryPill')?.textContent.trim() || '',
                recBody: document.getElementById('cnmMaRecoveryBody')?.textContent.trim() || '',
                recBtn: document.getElementById('cnmMaRecoveryResumeBtn')?.textContent.trim() || '',
                discardHidden: Boolean(document.getElementById('cnmMaRecoveryDiscardBtn')?.hidden),
                applyBtn: document.getElementById('cnmMaStep3ApplyBtn')?.textContent.trim() || '',
                q1PartialClass: Boolean(q1Card && q1Card.classList.contains('is-partially-committed')),
                q1Text: q1Card ? q1Card.textContent : ''
            };
        })()`);

        assert(
            reloadUiA.saveState.includes('Partial save')
            && reloadUiA.badges.includes('Partial save — recovery needed')
            && !reloadUiA.badges.includes('Reviewed')
            && reloadUiA.recPill === 'Partial progress: 1 of 2 tasks saved'
            && reloadUiA.recBody.includes('1 of 2 planned tasks')
            && reloadUiA.recBody.includes('0 of 1 revision items')
            && reloadUiA.recBtn === 'Retry pending save'
            && reloadUiA.discardHidden === true
            && reloadUiA.applyBtn.includes('Resume or reconcile 2 actions')
            && reloadUiA.q1PartialClass === true
            && reloadUiA.q1Text.includes('Partial save: currently in plan (30 min)')
            && reloadUiA.q1Text.includes('Saved in plan right now:'),
            `Reload recovery honestly represents partial progress without claiming full completion (${JSON.stringify(reloadUiA)})`
        );

        await assertZeroOverflow(tab, 'Scenario A Reload Recovery 1440x900');
        await captureShot(tab, 'desktop_01_partial_save_reload_recovery.png');

        // Click "Retry pending save" -> identical retry resumes remaining Task 2 + Revision/Reassessment without duplicating Task 1
        await tab.evalScript(`document.getElementById('cnmMaRecoveryResumeBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaSavedDetailView').hidden && document.getElementById('cnmMaRecoveryBanner').hidden`,
            12000,
            'Identical retry completed remaining work and transitioned to Saved Analysis Detail'
        );

        const savedTextA = await tab.evalScript(`document.getElementById('cnmMaSavedDetailContent')?.textContent || ''`);
        assert(
            savedTextA.includes('Reviewed')
            && savedTextA.includes('2 corrections planned in study plan')
            && savedTextA.includes('1 question reassessment pending'),
            'Saved Analysis Detail confirms Reviewed status, 2 planned corrections, and 1 pending reassessment'
        );

        const finalDbA = runPhpHelper([
            '--helper-action=inspect_attempt_state',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptIdenticalId}`,
            `--q1-id=${q1Id}`,
            `--q2-id=${q2Id}`,
            `--today-date=${todayDate}`
        ]);
        assert(
            finalDbA.matching_tasks_count === 2
            && finalDbA.q1_matches === 1
            && finalDbA.q2_matches === 1
            && finalDbA.q1_task_id === midDbA.q1_task_id
            && finalDbA.q1_topic_id === Number(topicId)
            && finalDbA.q1_source_id === Number(practiceLessonId)
            && finalDbA.q2_bucket === 'unscheduled'
            && finalDbA.review_items_count === 1
            && finalDbA.reassessments_count === 1
            && finalDbA.q1_question_version === 1
            && finalDbA.has_in_progress_op === false
            && finalDbA.autopsy_status === 'completed',
            `Identical retry preserved Task 1 (${finalDbA.q1_task_id}), created Task 2 once, linked 1 v1 reassessment, and cleared in_progress state (${JSON.stringify(finalDbA)})`
        );

        // =========================================================================
        // SCENARIO B: Partial Commit -> Reload -> Edited Retry -> Explicit 409 Reconciliation
        // =========================================================================
        logStep('2. Scenario B: Inject failure after 1st planner task -> reload -> edit committed task details -> 409 reconciliation banner -> verify DB honesty -> reconcile in-place');

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy?attempt_id=${attemptEditedId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaWorkspaceView').hidden`,
            15000,
            'Workspace opened for attemptEditedId=' + attemptEditedId
        );

        await tab.evalScript(`document.getElementById('cnmMaStepBtn3').click()`);
        await tab.waitForCondition(`!document.getElementById('cnmMaStep3Panel').hidden`, 6000, 'Step 3 opened for attemptEditedId');

        const origTitleB = 'Original Pre-Crash Inertia Review';
        const editedTitleB = 'Reconciled Inertia Drill [EDITED]';

        await tab.evalScript(`(() => {
            const getQ1 = () => document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}_"]');
            const getQ2 = () => document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q2Id}_"]');

            const t1 = getQ1().querySelector('.cnm-ma-cor-title');
            t1.value = ${JSON.stringify(origTitleB)};
            t1.dispatchEvent(new Event('input', { bubbles: true }));

            const s1 = getQ1().querySelector('.cnm-ma-cor-sched');
            if (s1 && s1.value !== 'dated') {
                s1.value = 'dated';
                s1.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const d1 = getQ1().querySelector('.cnm-ma-cor-date');
            if (d1) {
                d1.value = ${JSON.stringify(todayDate)};
                d1.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const m1 = getQ1().querySelector('.cnm-ma-cor-mins');
            if (m1) {
                m1.value = '30';
                m1.dispatchEvent(new Event('input', { bubbles: true }));
            }

            const s2 = getQ2().querySelector('.cnm-ma-cor-sched');
            if (s2 && s2.value !== 'unscheduled') {
                s2.value = 'unscheduled';
                s2.dispatchEvent(new Event('change', { bubbles: true }));
            }
        })()`);

        runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=after_first_planner_task', '--count=1']);
        await tab.evalScript(`document.getElementById('cnmMaStep3ApplyBtn').click()`);
        await tab.waitForCondition(
            `(document.getElementById('cnmMaSaveStateBadge')?.getAttribute('data-state') || '') === 'failed'`,
            10000,
            'Scenario B HTTP 503 failure surfaced after Task 1 creation'
        );

        const midDbB = runPhpHelper([
            '--helper-action=inspect_attempt_state',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptEditedId}`,
            `--q1-id=${q1Id}`,
            `--q2-id=${q2Id}`,
            `--today-date=${todayDate}`
        ]);
        assert(
            midDbB.matching_tasks_count === 1
            && midDbB.q1_title === origTitleB
            && midDbB.q1_duration === 30,
            `Scenario B Task 1 created with original details ("${midDbB.q1_title}", ${midDbB.q1_duration}m, id=${midDbB.q1_task_id})`
        );

        // Clear localStorage and reload page
        await tab.evalScript(`window.localStorage.clear()`);
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaRecoveryBanner').hidden && !document.getElementById('cnmMaStep3Panel').hidden`,
            12000,
            'Scenario B reloaded into Step 3 partial recovery state'
        );

        // Edit Q1 title and duration after reload, then submit -> must require explicit reconciliation (HTTP 409)!
        await tab.evalScript(`(() => {
            const q1Card = document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}_"]');
            const t1 = q1Card.querySelector('.cnm-ma-cor-title');
            t1.value = ${JSON.stringify(editedTitleB)};
            t1.dispatchEvent(new Event('input', { bubbles: true }));

            const m1 = q1Card.querySelector('.cnm-ma-cor-mins');
            m1.value = '45';
            m1.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);

        await tab.evalScript(`document.getElementById('cnmMaStep3ApplyBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaConflictBanner').hidden`,
            10000,
            'HTTP 409 partial_commit_reconciliation_required banner surfaced on edited retry'
        );

        const reconcileUi = await tab.evalScript(`(() => ({
            saveState: document.getElementById('cnmMaSaveStateText')?.textContent.trim() || '',
            pill: document.getElementById('cnmMaConflictCodePill')?.textContent.trim() || '',
            title: document.getElementById('cnmMaConflictTitle')?.textContent.trim() || '',
            comp: document.getElementById('cnmMaConflictComparison')?.textContent.trim() || '',
            applyBtn: document.getElementById('cnmMaConflictNewActionBtn')?.textContent.trim() || '',
            applyHidden: Boolean(document.getElementById('cnmMaConflictNewActionBtn')?.hidden),
            keepBtn: document.getElementById('cnmMaConflictRefreshBtn')?.textContent.trim() || ''
        }))()`);

        assert(
            reconcileUi.pill === 'Reconciliation needed'
            && reconcileUi.title === 'Partial progress exists with earlier correction details'
            && reconcileUi.comp.includes(origTitleB)
            && reconcileUi.comp.includes('30 min')
            && reconcileUi.comp.includes(editedTitleB)
            && reconcileUi.comp.includes('45 min')
            && !reconcileUi.applyHidden
            && reconcileUi.applyBtn === 'Apply edited details to plan'
            && reconcileUi.keepBtn === 'Keep committed details & finish',
            `Explicit reconciliation banner compares committed ("${origTitleB}", 30m) vs edited ("${editedTitleB}", 45m) details (${JSON.stringify(reconcileUi)})`
        );

        // Verify DB BEFORE clicking reconcile: saved analysis must NOT claim edited details were applied while linked task holds earlier details!
        const preReconcileDb = runPhpHelper([
            '--helper-action=inspect_attempt_state',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptEditedId}`,
            `--q1-id=${q1Id}`,
            `--q2-id=${q2Id}`,
            `--today-date=${todayDate}`
        ]);
        assert(
            preReconcileDb.matching_tasks_count === 1
            && preReconcileDb.q1_title === origTitleB
            && preReconcileDb.q1_duration === 30
            && preReconcileDb.saved_q1_title !== editedTitleB
            && preReconcileDb.autopsy_status === 'in_progress',
            `Saved analysis does NOT claim edited details were applied prior to explicit reconciliation (q1_title="${preReconcileDb.q1_title}", saved_q1_title=${JSON.stringify(preReconcileDb.saved_q1_title)})`
        );

        await assertZeroOverflow(tab, 'Scenario B Reconciliation Banner 1440x900');
        await captureShot(tab, 'desktop_02_partial_commit_reconciliation.png');

        // Click "Apply edited details to plan" -> updates Task 1 in-place, creates Task 2, and completes analysis
        await tab.evalScript(`document.getElementById('cnmMaConflictNewActionBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaSavedDetailView').hidden && document.getElementById('cnmMaConflictBanner').hidden`,
            12000,
            'Explicit apply_edits reconciliation completed and transitioned to Saved Analysis Detail'
        );

        const savedTextB = await tab.evalScript(`document.getElementById('cnmMaSavedDetailContent')?.textContent || ''`);
        assert(
            savedTextB.includes('Reviewed')
            && savedTextB.includes(editedTitleB)
            && savedTextB.includes('45 min')
            && !savedTextB.includes(origTitleB),
            `Saved Analysis Detail reflects reconciled task title ("${editedTitleB}") and 45 min duration`
        );

        const finalDbB = runPhpHelper([
            '--helper-action=inspect_attempt_state',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptEditedId}`,
            `--q1-id=${q1Id}`,
            `--q2-id=${q2Id}`,
            `--today-date=${todayDate}`
        ]);
        assert(
            finalDbB.matching_tasks_count === 2
            && finalDbB.q1_matches === 1
            && finalDbB.q2_matches === 1
            && finalDbB.q1_task_id === midDbB.q1_task_id
            && finalDbB.q1_title === editedTitleB
            && finalDbB.q1_duration === 45
            && finalDbB.q1_topic_id === Number(topicId)
            && finalDbB.q1_source_id === Number(practiceLessonId)
            && finalDbB.saved_q1_title === editedTitleB
            && finalDbB.saved_q1_minutes === 45
            && finalDbB.has_in_progress_op === false
            && finalDbB.autopsy_status === 'completed',
            `Explicit reconciliation updated Task 1 in-place (${finalDbB.q1_task_id}) to "${finalDbB.q1_title}" (45m), preserved provenance, created Task 2 once, and synced saved analysis (${JSON.stringify(finalDbB)})`
        );

        assert(tab.jsErrors.length === 0, `Zero uncaught browser JS exceptions across recovery & reconciliation scenarios (count=${tab.jsErrors.length})`);
        console.log('\n[ALL FOCUSED BROWSER RECOVERY & RECONCILIATION ASSERTIONS PASSED]');
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('\n[BROWSER_RECOVERY_TEST_FAILURE]', err && err.stack ? err.stack : err);
    process.exit(1);
});
