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
    let practiceLessonId = '';
    let checkpointId = '';
    let attemptId = '';
    let manualScoreId = '';
    let q1Id = '';
    let q3Id = '';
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
        if (args[i] === '--practice-lesson-id') practiceLessonId = args[++i];
        if (args[i] === '--checkpoint-id') checkpointId = args[++i];
        if (args[i] === '--attempt-id') attemptId = args[++i];
        if (args[i] === '--manual-score-id') manualScoreId = args[++i];
        if (args[i] === '--q1-id') q1Id = args[++i];
        if (args[i] === '--q3-id') q3Id = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_mock_autopsy_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9254;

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

    // Strict <= 90s inner browser journey deadline (82s inside JS, 88s in PHP runner, 120s outer watchdog)
    const hardOverallTimeout = setTimeout(() => {
        console.error('FATAL: Inner journey deadline (82s) exceeded in RefocusMockAutopsyBrowserTest.js');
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

    async function auditLayoutAndTargets(t, modeLabel, selectors) {
        const res = await t.evalScript(`(() => {
            const vw = window.innerWidth;
            const sw = document.documentElement.scrollWidth;
            const targets = ${JSON.stringify(selectors)}.map(sel => {
                const el = sel.startsWith('#') || sel.startsWith('.') || sel.startsWith('[')
                    ? document.querySelector(sel)
                    : document.getElementById(sel);
                if (!el || el.hidden || getComputedStyle(el).display === 'none') return { sel, skipped: true };
                const r = el.getBoundingClientRect();
                return { sel, skipped: false, w: Math.round(r.width), h: Math.round(r.height) };
            });
            return { vw, sw, overflowPx: Math.max(0, sw - vw), targets };
        })()`);
        assert(res.overflowPx === 0, `[${modeLabel}] Zero horizontal overflow (scrollWidth=${res.sw}, innerWidth=${res.vw})`);
        for (const item of res.targets) {
            if (!item.skipped) {
                assert(item.w >= 44 && item.h >= 44, `[${modeLabel}] Touch target ${item.sel} >= 44x44px (actual=${item.w}x${item.h})`);
            }
        }
    }

    try {
        // =========================================================================
        // STEP 1: Mock Autopsy Home (Desktop 1440x900) — Navigation Rail, Cards & Layout
        // =========================================================================
        logStep('1. Mock Autopsy Home -> navigation rail audit, eligible tests, separated follow-through & desktop layout');
        await tab.setViewport(1440, 900, false);
        await setCookieOnTab(tab, studentCookie);

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.querySelector('[data-attempt-key="chk_${attemptId}"]')`,
            15000,
            'Mock Autopsy Home loaded with eligible completed tests'
        );

        const homeAudit = await tab.evalScript(`(() => {
            const activeNavs = Array.from(document.querySelectorAll('.cnm-rh-nav-link.is-active')).map(a => ({
                key: a.getAttribute('data-rh-nav-key'),
                ariaCurrent: a.getAttribute('aria-current')
            }));
            const fontFam = getComputedStyle(document.body).fontFamily || '';
            const bg = getComputedStyle(document.body).backgroundColor || '';
            const chkCard = document.querySelector('[data-attempt-key="chk_${attemptId}"]');
            const aggCard = document.querySelector('[data-attempt-key="score_${manualScoreId}"]');
            return {
                activeNavs,
                fontFam,
                bg,
                chkText: chkCard ? chkCard.textContent : '',
                chkBtn: chkCard ? (chkCard.querySelector('.cnm-ma-open-attempt-btn')?.textContent.trim() || '') : '',
                aggText: aggCard ? aggCard.textContent : ''
            };
        })()`);

        assert(
            homeAudit.activeNavs.length === 1 && homeAudit.activeNavs[0].key === 'mock_autopsy' && homeAudit.activeNavs[0].ariaCurrent === 'page',
            `Strictly ONLY Mock Autopsy is active in REFOCUS rail (${JSON.stringify(homeAudit.activeNavs)})`
        );
        assert(
            homeAudit.fontFam.toLowerCase().includes('inter'),
            `Shared REFOCUS Inter typography active (${homeAudit.fontFam})`
        );
        assert(
            homeAudit.chkText.includes('Not started')
            && homeAudit.chkText.includes('Correction follow-through:')
            && homeAudit.chkText.includes('No corrections planned yet')
            && homeAudit.chkBtn === 'Start analysis',
            `Home card separates Review status (Not started) from Correction follow-through and offers Start analysis`
        );
        assert(
            homeAudit.aggText.includes('Self-reported') && homeAudit.aggText.includes('Aggregate-only record'),
            'Historical manual test log is clearly labelled Self-reported and Aggregate-only record on Home'
        );

        await auditLayoutAndTargets(tab, 'Desktop Home 1440x900', [
            `[data-attempt-key="chk_${attemptId}"] .cnm-ma-open-attempt-btn`,
            `[data-attempt-key="score_${manualScoreId}"] .cnm-ma-open-attempt-btn`
        ]);
        await captureShot(tab, 'desktop_01_home.png');

        // =========================================================================
        // STEP 2: Start Analysis -> Step 1 Question Review + Failed Save Retry
        // =========================================================================
        logStep('2. Click Start analysis -> Step 1 stats, honest missing-metadata labels, classify Q1 + real failed save & retry');
        await tab.evalScript(`document.querySelector('[data-attempt-key="chk_${attemptId}"] .cnm-ma-open-attempt-btn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaWorkspaceView').hidden && !!document.querySelector('.cnm-ma-open-question-btn')`,
            12000,
            'Analysis workspace opened for attempt_id=' + attemptId
        );

        // Switch filter to All (4) briefly to verify honest labels for missing difficulty, missing topic, timing & assisted correct answer
        await tab.evalScript(`document.querySelector('[data-outcome-filter="all"]').click()`);
        const step1Honesty = await tab.evalScript(`(() => {
            const headerScore = (document.getElementById('cnmMaScoreObtained')?.textContent.trim() || '') + ' ' + (document.getElementById('cnmMaScoreMax')?.textContent.trim() || '');
            const statsText = document.getElementById('cnmMaStatsStrip')?.textContent || '';
            const pillsText = document.getElementById('cnmMaOutcomeFilterPills')?.textContent || '';
            const tableText = document.getElementById('cnmMaQuestionsDesktopTableWrap')?.textContent || '';
            return { headerScore, statsText, pillsText, tableText };
        })()`);

        assert(
            step1Honesty.headerScore === '2 / 16'
            && step1Honesty.statsText.includes('1 / 3')
            && step1Honesty.statsText.includes('33.3%')
            && step1Honesty.statsText.includes('+4'),
            `Authoritative header displays exact score (2 / 16), attempted accuracy (1 / 3, 33.3%) and marking scheme (+4 / -1)`
        );
        assert(
            step1Honesty.tableText.includes('Difficulty not tagged')
            && step1Honesty.tableText.includes('Topic not mapped')
            && step1Honesty.tableText.includes('Timing unavailable')
            && step1Honesty.pillsText.includes('Correct but uncertain (1)'),
            'Step 1 preserves "Difficulty not tagged", "Topic not mapped", "Timing unavailable", and flags assisted/solution-viewed correct answer under Correct but uncertain (1)'
        );

        // Filter back to Incorrect (2) and open Q1 for classification
        await tab.evalScript(`document.querySelector('[data-outcome-filter="incorrect"]').click()`);
        await tab.evalScript(`document.querySelector('.cnm-ma-open-question-btn[data-question-id="${q1Id}"]').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaQuestionDetailPanel').hidden && !!document.getElementById('cnmMaPrimaryCauseSelect')`,
            5000,
            'Q1 contextual detail opened'
        );

        const q1PrivateNote = 'Forgot parallel-axis offset MR^2 term when shifting from diameter to tangent.';
        await tab.evalScript(`(() => {
            const sel = document.getElementById('cnmMaPrimaryCauseSelect');
            sel.value = 'Concept gap';
            sel.dispatchEvent(new Event('change', { bubbles: true }));

            const contrib = Array.from(document.querySelectorAll('.cnm-ma-contrib-cb')).find(cb => cb.value === 'Time allocation');
            if (contrib && !contrib.checked) {
                contrib.checked = true;
                contrib.dispatchEvent(new Event('change', { bubbles: true }));
            }

            const note = document.getElementById('cnmMaQuestionNoteInput');
            note.value = ${JSON.stringify(q1PrivateNote)};
            note.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);

        const deviceStatusBeforeFail = await tab.evalScript(`document.getElementById('cnmMaSaveStateText')?.textContent.trim() || ''`);
        assert(deviceStatusBeforeFail === 'Saved on this device', `Local recovery write confirmed before claiming "Saved on this device" (${deviceStatusBeforeFail})`);

        // Arm a real HTTP 503 failure on question_save -> verify Save failed + preserved form content + retry succeeds
        runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=question_save', '--count=1']);
        await tab.evalScript(`document.getElementById('cnmMaSaveQuestionReviewBtn').click()`);
        await tab.waitForCondition(
            `(document.getElementById('cnmMaSaveStateBadge')?.getAttribute('data-state') || '') === 'failed'`,
            8000,
            'Failed save state surfaced cleanly after HTTP 503'
        );

        const preservedAfterFail = await tab.evalScript(`(() => ({
            saveStateText: document.getElementById('cnmMaSaveStateText')?.textContent.trim() || '',
            noteVal: document.getElementById('cnmMaQuestionNoteInput')?.value || '',
            causeVal: document.getElementById('cnmMaPrimaryCauseSelect')?.value || '',
            detailText: document.getElementById('cnmMaQuestionDetailPanel')?.textContent || ''
        }))()`);
        assert(
            preservedAfterFail.noteVal === q1PrivateNote
            && preservedAfterFail.causeVal === 'Concept gap'
            && preservedAfterFail.saveStateText.includes('Save failed')
            && preservedAfterFail.detailText.includes('Simulated Mock Autopsy question_save interruption'),
            'Failed question save preserves student note and classification and clearly reports Save failed'
        );

        // Retry save (transient remaining was 1, so next click succeeds with same action_id)
        await tab.evalScript(`document.getElementById('cnmMaSaveQuestionReviewBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmMaQuestionDetailPanel')?.textContent.includes('Review saved') && document.getElementById('cnmMaQuestionDetailPanel')?.textContent.includes('Student-confirmed')`,
            8000,
            'Retry save succeeded and rendered Review saved + Student-confirmed'
        );

        await auditLayoutAndTargets(tab, 'Desktop Step 1 Detail 1440x900', ['cnmMaEditQuestionReviewBtn', 'cnmMaStep1ContinueBtn']);
        await captureShot(tab, 'desktop_02_step1_question_detail.png');

        // =========================================================================
        // STEP 3: Step 2 Patterns, Denominators, Draft Save & Full Reload Restoration
        // =========================================================================
        logStep('3. Step 2 error patterns & explicit denominators, N/A vs C ordering, draft save & reload restoration');
        await tab.evalScript(`document.getElementById('cnmMaStep1ContinueBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaStep2Panel').hidden`,
            8000,
            'Advanced to Step 2 (Find patterns)'
        );

        const step2Audit = await tab.evalScript(`(() => {
            const txt = document.getElementById('cnmMaStep2Content')?.textContent || '';
            const topicRows = Array.from(document.querySelectorAll('#cnmMaStep2Content .cnm-ma-topic-row')).map(r => r.textContent);
            const hasReconsiderLink = !!Array.from(document.querySelectorAll('#cnmMaStep2Content a')).find(a =>
                a.textContent.includes('Reconsider rating in Rank Snapshot') && a.href.includes('/dashboard/refocus/rank-snapshot')
            );
            return { txt, topicRows, hasReconsiderLink };
        })()`);

        assert(
            step2Audit.txt.includes('1 of 3')
            && step2Audit.txt.includes('2 of 3')
            && step2Audit.txt.includes('1 of 1 classified')
            && !step2Audit.txt.toLowerCase().includes('autopsy score')
            && step2Audit.txt.includes('12') && step2Audit.txt.includes('missed') && step2Audit.txt.includes('2') && step2Audit.txt.includes('penalty'),
            'Step 2 displays explicit denominators (1 of 3 classified, 2 of 3 unclassified separately), does not double-count contributing causes, separates missed marks vs negative penalty, and has zero opaque Autopsy score'
        );
        assert(
            step2Audit.topicRows.length >= 2
            && step2Audit.topicRows[0].includes('Moment of Inertia')
            && step2Audit.topicRows[0].includes('Rated C')
            && step2Audit.topicRows[1].includes('Angular Momentum')
            && step2Audit.topicRows[1].includes('Rated N/A')
            && step2Audit.hasReconsiderLink,
            `Step 2 orders studied concept gap (C) ahead of untouched topic (N/A) and offers contextual Rank Snapshot link without mutating ratings (${JSON.stringify(step2Audit.topicRows)})`
        );

        const overallPrivateNote = 'Always sketch the rotation axis and parallel-axis offset d before writing moment of inertia.';
        await tab.evalScript(`(() => {
            const ta = document.getElementById('cnmMaOverallReflectionInput');
            ta.value = ${JSON.stringify(overallPrivateNote)};
            ta.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);

        await captureShot(tab, 'desktop_03_step2_patterns.png');

        // Advance & save server draft to Step 3, then perform a full page reload to verify server-saved draft restoration!
        await tab.evalScript(`document.getElementById('cnmMaStep2ContinueBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaStep3Panel').hidden && (document.getElementById('cnmMaSaveStateBadge')?.getAttribute('data-state') || '') === 'saved'`,
            8000,
            'Saved server draft at Step 3'
        );

        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaStep3Panel').hidden`,
            12000,
            'Server-saved draft restored directly to Step 3 after full page reload'
        );

        // =========================================================================
        // STEP 4: Step 3 Corrections, Planner 409 Conflict & Lost Post-Commit Response Reload/Retry
        // =========================================================================
        logStep('4. Step 3 correction scheduling, canonical planner 409 conflict refresh, and lost post-commit response reload/retry');

        // Configure Q1 correction: dated today, 35 min effort, and opt-in to Revision Queue & Reassessment.
        // Skip any other proposal so strictly 1 task is scheduled for today from Mock Autopsy.
        const step3Setup = await tab.evalScript(`(() => {
            const totalCards = document.querySelectorAll('#cnmMaStep3Content .cnm-ma-correction-card').length;
            let configuredQ1 = false;
            for (let idx = 0; idx < totalCards; idx++) {
                const card = document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-idx="' + idx + '"]');
                if (!card) continue;
                const uid = card.getAttribute('data-correction-uid') || '';
                const schedSel = card.querySelector('.cnm-ma-cor-sched');
                if (uid.includes('_q${q1Id}_') || uid.endsWith('_q${q1Id}')) {
                    configuredQ1 = true;
                    if (schedSel && schedSel.value !== 'dated') {
                        schedSel.value = 'dated';
                        schedSel.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                } else if (schedSel && schedSel.value !== 'skip') {
                    schedSel.value = 'skip';
                    schedSel.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            return { cardCount: totalCards, configuredQ1 };
        })()`);
        assert(step3Setup.configuredQ1, 'Located Q1 correction card in Step 3');

        await tab.evalScript(`(() => {
            const getQ1Card = () => document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"]');
            const dateInput = getQ1Card()?.querySelector('.cnm-ma-cor-date');
            if (dateInput) {
                dateInput.value = ${JSON.stringify(todayDate)};
                dateInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const minsInput = getQ1Card()?.querySelector('.cnm-ma-cor-mins');
            if (minsInput) {
                minsInput.value = '35';
                minsInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const revCb = getQ1Card()?.querySelector('.cnm-ma-cor-revision');
            if (revCb && !revCb.checked) {
                revCb.checked = true;
                revCb.dispatchEvent(new Event('change', { bubbles: true }));
            }
        })()`);

        // Trigger a concurrent canonical planner update (adds unrelated Chemistry task -> bumps planner_revision)
        const bumped = runPhpHelper(['--helper-action=bump_planner_revision', `--student-id=${studentId}`, `--today-date=${todayDate}`]);
        assert(bumped.bumped && bumped.planner_revision > 0, `Concurrent canonical power_planner task added (new revision #${bumped.planner_revision})`);

        // Submit Step 3 with stale expected_planner_revision -> must show 409 planner_revision_conflict & refreshed comparison!
        await tab.evalScript(`document.getElementById('cnmMaStep3ApplyBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaConflictBanner').hidden`,
            8000,
            '409 planner_revision_conflict banner displayed'
        );

        const conflictAudit = await tab.evalScript(`(() => ({
            pill: document.getElementById('cnmMaConflictCodePill')?.textContent.trim() || '',
            title: document.getElementById('cnmMaConflictTitle')?.textContent.trim() || '',
            comp: document.getElementById('cnmMaConflictComparison')?.textContent.trim() || '',
            q1Mins: document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"] .cnm-ma-cor-mins')?.value || '',
            q1Date: document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"] .cnm-ma-cor-date')?.value || '',
            q1RevChecked: Boolean(document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"] .cnm-ma-cor-revision')?.checked)
        }))()`);

        assert(
            conflictAudit.pill === 'Plan updated'
            && conflictAudit.comp.includes('Refreshed canonical plan comparison')
            && conflictAudit.q1Mins === '35'
            && conflictAudit.q1Date === todayDate
            && conflictAudit.q1RevChecked === true,
            `Planner conflict shows refreshed canonical workload comparison while preserving student's 35 min effort, today date, and Revision opt-in (${JSON.stringify(conflictAudit)})`
        );

        await captureShot(tab, 'desktop_04_step3_actions.png');

        // Click Review refreshed state (#cnmMaConflictRefreshBtn) and verify edits stay preserved
        await tab.evalScript(`document.getElementById('cnmMaConflictRefreshBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmMaConflictBanner').hidden && (document.getElementById('cnmMaSaveStateBadge')?.getAttribute('data-state') || '') === 'saved'`,
            8000,
            'Refreshed canonical planner state loaded'
        );
        const preservedAfterRefresh = await tab.evalScript(`(() => ({
            q1Mins: document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"] .cnm-ma-cor-mins')?.value || '',
            q1Date: document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"] .cnm-ma-cor-date')?.value || '',
            q1RevChecked: Boolean(document.querySelector('#cnmMaStep3Content .cnm-ma-correction-card[data-correction-uid*="_q${q1Id}"] .cnm-ma-cor-revision')?.checked)
        }))()`);
        assert(
            preservedAfterRefresh.q1Mins === '35' && preservedAfterRefresh.q1Date === todayDate && preservedAfterRefresh.q1RevChecked === true,
            'Clicking Review refreshed state preserved unsaved 35 min effort, today date, and Revision Queue opt-in'
        );

        // Now arm a LOST POST-COMMIT RESPONSE (server commits task + revision + reassessment, then returns 503!)
        runPhpHelper(['--helper-action=arm_fail', `--student-id=${studentId}`, '--operation=apply_corrections_post_commit', '--count=1']);
        await tab.evalScript(`document.getElementById('cnmMaStep3ApplyBtn').click()`);
        await tab.waitForCondition(
            `(document.getElementById('cnmMaSaveStateBadge')?.getAttribute('data-state') || '') === 'failed'`,
            8000,
            'Simulated lost post-commit response surfaced Save failed · Saved on this device'
        );

        // Full page reload after lost post-commit response -> verify Recovery banner offers "Retry pending save" -> click to replay idempotently!
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaRecoveryBanner').hidden`,
            12000,
            'Recovery banner shown after reload with unconfirmed post-commit action'
        );
        const recBtnText = await tab.evalScript(`document.getElementById('cnmMaRecoveryResumeBtn')?.textContent.trim() || ''`);
        assert(recBtnText === 'Retry pending save', `Recovery banner offers Retry pending save after reload (${recBtnText})`);

        await tab.evalScript(`document.getElementById('cnmMaRecoveryResumeBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaSavedDetailView').hidden && document.getElementById('cnmMaRecoveryBanner').hidden`,
            10000,
            'Idempotent replay succeeded after reload and transitioned cleanly to View C (Saved Analysis Detail)'
        );

        // Verify DB has strictly 1 Q1 correction task + 1 unrelated Chemistry task (0 duplicates!), 1 review item, 1 reassessment, 0 invented XP
        const postApplyDb = runPhpHelper([
            '--helper-action=verify_post_apply_db',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptId}`,
            `--q1-id=${q1Id}`,
            `--today-date=${todayDate}`
        ]);
        assert(
            postApplyDb.today_blocks_count === 2
            && postApplyDb.q1_task_matches === 1
            && postApplyDb.q1_duration === 35
            && postApplyDb.review_items_count === 1
            && postApplyDb.reassessments_count === 1
            && postApplyDb.xp_count === 0,
            `Post-recovery DB verified: 2 today tasks total (1 concurrent Chemistry + 1 Q1 35m task, 0 duplicates), 1 revision item, 1 reassessment, 0 invented XP`
        );

        // =========================================================================
        // STEP 5: Canonical Daily Missions Linkage & Separated Follow-Through States
        // =========================================================================
        logStep('5. Verify canonical Daily Missions renders the new correction task & View C separates task completion from independent reassessment');
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/daily-missions?date=${todayDate}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && document.body.textContent.includes('Moment of Inertia') && document.body.textContent.includes('Concurrent Chemistry Kinetics')`,
            15000,
            'Canonical Daily Missions rendered both the new Mock Autopsy correction task and the preserved concurrent Chemistry task'
        );
        await captureShot(tab, 'desktop_05_daily_missions_connected.png');

        // Return to Saved Analysis Detail (View C) and verify initial follow-through states
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy?attempt_id=${attemptId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaSavedDetailView').hidden`,
            12000,
            'Saved Analysis Detail (View C) loaded'
        );

        const ftInitial = await tab.evalScript(`document.getElementById('cnmMaFollowThroughStates')?.textContent || ''`);
        assert(
            ftInitial.includes('Analysis reviewed')
            && ftInitial.includes('Correction planned')
            && ftInitial.includes('Tasks not completed yet')
            && ftInitial.includes('Reassessment pending')
            && ftInitial.includes('Not recorded yet'),
            'View C separates Analysis reviewed, Correction planned, Tasks not completed yet, Reassessment pending, and Not recorded yet'
        );

        // Complete ONLY the planner task -> verify task execution becomes completed while reassessment remains pending (never claims mastery!)
        runPhpHelper([
            '--helper-action=complete_task_only',
            `--student-id=${studentId}`,
            `--attempt-id=${attemptId}`,
            `--q1-id=${q1Id}`,
            `--today-date=${todayDate}`
        ]);
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaSavedDetailView').hidden`,
            12000,
            'Reloaded View C after planner task completion'
        );
        const ftAfterTask = await tab.evalScript(`(() => {
            const c3 = document.querySelector('[data-follow-state="correction_completed"]')?.textContent || '';
            const c4 = document.querySelector('[data-follow-state="reassessment_pending"]')?.textContent || '';
            const c5 = document.querySelector('[data-follow-state="reassessment_recorded"]')?.textContent || '';
            return { c3, c4, c5 };
        })()`);
        assert(
            ftAfterTask.c3.includes('Correction task completed')
            && ftAfterTask.c4.includes('Reassessment pending')
            && ftAfterTask.c5.includes('Not recorded yet'),
            'Completing the correction task marks ONLY Correction task completed while Reassessment stays pending (does not claim mastery)'
        );

        // Now record independent reassessment pass -> verify Reassessment recorded (1 independent pass)
        const reassRes = runPhpHelper([
            '--helper-action=submit_independent_reassessment',
            `--student-id=${studentId}`,
            `--checkpoint-id=${checkpointId}`,
            `--q1-id=${q1Id}`
        ]);
        assert(reassRes.is_correct === true, 'Submitted standalone independent reassessment pass for Q1');

        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaSavedDetailView').hidden`,
            12000,
            'Reloaded View C after independent reassessment pass'
        );
        const ftAfterReassess = await tab.evalScript(`document.querySelector('[data-follow-state="reassessment_recorded"]')?.textContent || ''`);
        assert(
            ftAfterReassess.includes('Reassessment recorded') && ftAfterReassess.includes('1 independent'),
            `View C now records independent reassessment separately (${ftAfterReassess.trim()})`
        );
        await captureShot(tab, 'desktop_06_saved_detail.png');

        // =========================================================================
        // STEP 6: REINFORCE Contextual Link Handoff, Aggregate-Only Honesty & Parent Read-Only Privacy
        // =========================================================================
        logStep('6. REINFORCE contextual link handoff -> Mock Autopsy, Aggregate-only manual test honesty & Parent read-only privacy');
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${practiceLessonId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('tab-checkpoint')`,
            15000,
            'REINFORCE practice lesson loaded'
        );
        await tab.evalScript(`document.getElementById('tab-checkpoint').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnm-checkpoint-mock-autopsy-link') && getComputedStyle(document.getElementById('cnm-checkpoint-mock-autopsy-link')).display !== 'none'`,
            8000,
            'Contextual Analyse in Mock Autopsy link visible on completed REINFORCE checkpoint'
        );
        const reinforceLinkInfo = await tab.evalScript(`(() => {
            const a = document.getElementById('cnm-checkpoint-mock-autopsy-link');
            return { text: a.textContent.trim(), href: a.href };
        })()`);
        assert(
            reinforceLinkInfo.text.includes('Analyse in Mock Autopsy') && reinforceLinkInfo.href.includes(`/dashboard/refocus/mock-autopsy?attempt_id=${attemptId}`),
            `REINFORCE results panel exposes contextual Mock Autopsy link with attempt_id=${attemptId} (${reinforceLinkInfo.href})`
        );
        await tab.evalScript(`document.getElementById('cnm-checkpoint-mock-autopsy-link').click()`);
        await tab.waitForCondition(
            `document.readyState === 'complete' && window.location.pathname.includes('/dashboard/refocus/mock-autopsy') && !document.getElementById('cnmMaSavedDetailView').hidden`,
            12000,
            'Contextual REINFORCE link navigated directly into saved Mock Autopsy view for attempt_id=' + attemptId
        );

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy?score_id=${manualScoreId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !document.getElementById('cnmMaAggregateLimitationWrap').hidden`,
            12000,
            'Aggregate-only manual test log opened in honest limited reflection mode'
        );
        const aggAudit = await tab.evalScript(`(() => ({
            limText: document.getElementById('cnmMaAggregateLimitationWrap')?.textContent || '',
            tableHidden: document.getElementById('cnmMaQuestionsDesktopTableWrap')?.hidden === true,
            fabricatedRows: document.querySelectorAll('#cnmMaQuestionsDesktopTableWrap tbody tr').length
        }))()`);
        assert(
            aggAudit.limText.includes('Data limitation')
            && aggAudit.limText.includes('Timing unavailable')
            && aggAudit.tableHidden
            && aggAudit.fabricatedRows === 0,
            'Aggregate-only manual test log shows explicit data limitation notice and fabricates 0 question rows'
        );

        // Switch to Linked Parent session -> verify read-only badge, zero edit controls, and zero leaked private notes / doubt links
        await setCookieOnTab(tab, parentCookie);
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy?student_id=${studentId}&attempt_id=${attemptId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmMaParentReadOnlyBadge') && !document.getElementById('cnmMaSavedDetailView').hidden`,
            12000,
            'Linked parent read-only Mock Autopsy view loaded'
        );

        const parentAudit = await tab.evalScript(`(() => {
            const html = document.documentElement.innerHTML;
            const bodyText = document.body.textContent || '';
            return {
                hasBadge: !!document.getElementById('cnmMaParentReadOnlyBadge'),
                hasEditBtn: !!document.getElementById('cnmMaSavedEditAnalysisBtn'),
                hasAddCorBtn: !!document.getElementById('cnmMaSavedAddCorrectionsBtn'),
                leakedQ1Note: html.includes('Forgot parallel-axis offset'),
                leakedOverallNote: html.includes('Always sketch the rotation axis'),
                leakedDoubtLink: bodyText.includes('Ask about this question')
            };
        })()`);
        assert(
            parentAudit.hasBadge
            && !parentAudit.hasEditBtn
            && !parentAudit.hasAddCorBtn
            && !parentAudit.leakedQ1Note
            && !parentAudit.leakedOverallNote
            && !parentAudit.leakedDoubtLink,
            'Parent view is strictly read-only and hides private question notes, private reflections, and doubt links from DOM and boot JSON'
        );
        await captureShot(tab, 'desktop_07_parent_readonly.png');

        // =========================================================================
        // STEP 7: Actual 390x844 Mobile Viewport, Touch Targets, Wrapping & Scroll Preservation
        // =========================================================================
        logStep('7. Actual 390x844 mobile viewport verification: zero overflow, >=44x44px touch targets, drawer nav & scroll preservation');
        await setCookieOnTab(tab, studentCookie);
        await tab.setViewport(390, 844, true);

        // Mobile Home
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/mock-autopsy` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.querySelector('[data-attempt-key="chk_${attemptId}"]')`,
            12000,
            'Mobile 390px Mock Autopsy Home loaded'
        );

        // Open & close mobile drawer -> confirm strictly ONLY mock_autopsy is active
        await tab.evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
        const mobileDrawerActive = await tab.evalScript(`Array.from(document.querySelectorAll('#cnmRhNavDrawer .cnm-rh-nav-link.is-active')).map(a => a.getAttribute('data-rh-nav-key'))`);
        assert(mobileDrawerActive.length === 1 && mobileDrawerActive[0] === 'mock_autopsy', '[Mobile 390x844] Drawer highlights strictly ONLY Mock Autopsy');
        await tab.evalScript(`document.getElementById('cnmRhDrawerCloseBtn').click()`);

        const titleWrapOk = await tab.evalScript(`(() => {
            const t = document.querySelector('[data-attempt-key="chk_${attemptId}"] .cnm-ma-test-row-title');
            return t && t.scrollWidth <= t.clientWidth + 2 && t.getBoundingClientRect().height > 28;
        })()`);
        assert(titleWrapOk, '[Mobile 390x844] Long test title wraps cleanly onto multiple lines without clipping or overflow');

        await auditLayoutAndTargets(tab, 'Mobile Home 390x844', [
            '#cnmRhMenuBtn',
            `[data-attempt-key="chk_${attemptId}"] .cnm-ma-open-attempt-btn`
        ]);
        await captureShot(tab, 'mobile_01_home.png');

        // Tap View analysis -> Mobile Saved Analysis Detail (View C)
        await tab.evalScript(`document.querySelector('[data-attempt-key="chk_${attemptId}"] .cnm-ma-open-attempt-btn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaSavedDetailView').hidden`,
            8000,
            'Mobile Saved Analysis Detail opened'
        );
        await auditLayoutAndTargets(tab, 'Mobile Saved Detail 390x844', [
            '#cnmMaBackAllTestsBtn',
            '#cnmMaSavedEditAnalysisBtn',
            '#cnmMaSavedAddCorrectionsBtn'
        ]);
        await captureShot(tab, 'mobile_05_saved_detail.png');

        // Tap Edit analysis -> Mobile Step 1 Stacked Question List + Scroll Preservation check
        await tab.evalScript(`document.getElementById('cnmMaSavedEditAnalysisBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmMaWorkspaceView').hidden && !document.getElementById('cnmMaStep1Panel').hidden`,
            5000,
            'Mobile Step 1 opened'
        );
        await tab.evalScript(`document.querySelector('[data-outcome-filter="all"]').click()`);
        await auditLayoutAndTargets(tab, 'Mobile Step 1 List 390x844', [
            '#cnmMaQuestionsMobileListWrap .cnm-ma-open-question-btn',
            '#cnmMaStep1ContinueBtn'
        ]);
        await captureShot(tab, 'mobile_02_step1_list.png');

        // Scroll down on mobile question list, open Q3 detail, audit detail layout, then tap Back to questions and verify scroll restoration!
        await tab.evalScript(`window.scrollTo(0, 320)`);
        await new Promise(r => setTimeout(r, 120));
        const scrollBeforeDetail = await tab.evalScript(`Math.round(window.scrollY)`);
        assert(scrollBeforeDetail >= 150, `[Mobile 390x844] Scrolled question list down before opening detail (scrollY=${scrollBeforeDetail})`);

        await tab.evalScript(`document.querySelector('#cnmMaQuestionsMobileListWrap .cnm-ma-open-question-btn[data-question-id="${q3Id}"]').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmMaWorkspaceView').getAttribute('data-mobile-detail') === '1' && !document.getElementById('cnmMaQuestionDetailPanel').hidden`,
            5000,
            'Mobile contextual question detail (edit mode) opened'
        );
        await auditLayoutAndTargets(tab, 'Mobile Question Detail Edit 390x844', [
            '#cnmMaCancelQuestionEditBtn',
            '#cnmMaSaveQuestionReviewBtn'
        ]);
        await captureShot(tab, 'mobile_03_question_detail.png');

        await tab.evalScript(`document.getElementById('cnmMaCancelQuestionEditBtn').click()`);
        await new Promise(r => setTimeout(r, 120));
        const scrollAfterCancelClose = await tab.evalScript(`Math.round(window.scrollY)`);
        assert(
            Math.abs(scrollAfterCancelClose - scrollBeforeDetail) <= 12,
            `[Mobile 390x844] Closing editable contextual question detail preserved list scroll position (before=${scrollBeforeDetail}, after=${scrollAfterCancelClose})`
        );

        // Also open saved Q1 detail on mobile -> verify Saved view #cnmMaBackToQuestionsBtn >=44x44px & scroll preservation
        await tab.evalScript(`document.querySelector('#cnmMaQuestionsMobileListWrap .cnm-ma-open-question-btn[data-question-id="${q1Id}"]').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmMaWorkspaceView').getAttribute('data-mobile-detail') === '1' && !!document.getElementById('cnmMaBackToQuestionsBtn')`,
            5000,
            'Mobile contextual question detail (saved mode) opened'
        );
        await auditLayoutAndTargets(tab, 'Mobile Question Detail Saved 390x844', [
            '#cnmMaBackToQuestionsBtn'
        ]);
        await tab.evalScript(`document.getElementById('cnmMaBackToQuestionsBtn').click()`);
        await new Promise(r => setTimeout(r, 120));
        const scrollAfterSavedClose = await tab.evalScript(`Math.round(window.scrollY)`);
        assert(
            Math.abs(scrollAfterSavedClose - scrollBeforeDetail) <= 12,
            `[Mobile 390x844] Closing saved contextual question detail via Back to questions preserved list scroll position (before=${scrollBeforeDetail}, after=${scrollAfterSavedClose})`
        );

        // Tap Step 3 on mobile -> verify "Already added" live state & 0px overflow
        await tab.evalScript(`document.getElementById('cnmMaStepBtn3').click()`);
        await tab.waitForCondition(`!document.getElementById('cnmMaStep3Panel').hidden`, 5000, 'Mobile Step 3 opened');
        const step3MobileText = await tab.evalScript(`document.getElementById('cnmMaStep3Content')?.textContent || ''`);
        assert(
            step3MobileText.includes('Already added') && step3MobileText.includes('Completed'),
            '[Mobile 390x844] Step 3 displays "Already added" with live Completed task state'
        );
        await auditLayoutAndTargets(tab, 'Mobile Step 3 Actions 390x844', [
            '#cnmMaAddCustomCorrectionBtn',
            '#cnmMaStep3ApplyBtn'
        ]);
        await captureShot(tab, 'mobile_04_step3_actions.png');

        assert(tab.jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire desktop & mobile journey (count=${tab.jsErrors.length})`);
        console.log('\n[ALL BROWSER E2E & LAYOUT ASSERTIONS PASSED]');
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('\n[BROWSER_TEST_FAILURE]', err && err.stack ? err.stack : err);
    process.exit(1);
});
