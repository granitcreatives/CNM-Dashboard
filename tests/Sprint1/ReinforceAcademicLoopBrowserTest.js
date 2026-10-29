const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

/**
 * REINFORCE academic loop - real browser journey (Headless Chrome against cnm-student-dashboard.local).
 *
 * Timeout & diagnostic architecture:
 *   - Inner journey deadline: 240,000 ms (4 minutes) via INNER_DEADLINE_MS (disabled only in --phase stall).
 *   - Per-wait navigation/assertion deadline: 15,000 ms default in waitFor().
 *   - Diagnostic CDP call deadline: 3,000 ms per call via withDeadline() so wedged renderers cannot stall teardown.
 *   - Child cleanup deadline: 5,000 ms on taskkill of ONLY the spawned headless chrome.pid tree.
 *
 * Phases:
 *   attempt       : workspace, independent-first gating, assisted/solution-viewed, lost-response recovery
 *                   (verifying BOTH action_id AND choice_id/answers payload retention), reload/resume, submit,
 *                   evidence summary, mistake capture, mobile, plan connection, content gap, access restrictions.
 *   reassess_fail : (after first due-date advance) wrong answer -> revealed explanation + rescheduled due_date,
 *                   UI answer controls closed, immediate follow-up correct answer refused 409 server-side, reload check.
 *   reassess_pass : (after second due-date advance) due reassessment -> lost-response retry retaining action_id +
 *                   choice_id payload -> passed independently -> reload finality check.
 *   stall         : spawns headless Chrome, emits node_pid/chrome_pid on stdout + active stderr line, and stalls
 *                   indefinitely so the outer PHP runner's independent deadline + process-tree cleanup can be proven.
 */

const INNER_DEADLINE_MS = 240000; // 4-minute inner deadline
const WAIT_DEADLINE_MS = 15000;   // 15-second explicit navigation/assertion wait limit
const DIAG_DEADLINE_MS = 3000;    // 3-second bounded diagnostic CDP call limit
const CLEANUP_TIMEOUT_MS = 5000;  // 5-second bounded taskkill limit

function ts() {
    return new Date().toISOString();
}

function logStep(stepMsg) {
    console.log(`[${ts()}] ${stepMsg}`);
}

function withDeadline(promise, ms, label) {
    return new Promise((resolve, reject) => {
        let settled = false;
        const timer = setTimeout(() => {
            if (!settled) {
                settled = true;
                reject(new Error(`Diagnostic/call deadline (${ms}ms) exceeded for ${label}`));
            }
        }, ms);
        if (timer.unref) timer.unref();
        Promise.resolve(promise).then(
            val => {
                if (!settled) {
                    settled = true;
                    clearTimeout(timer);
                    resolve(val);
                }
            },
            err => {
                if (!settled) {
                    settled = true;
                    clearTimeout(timer);
                    reject(err);
                }
            }
        );
    });
}

async function main() {
    const args = process.argv.slice(2);
    const o = { siteUrl: 'http://cnm-student-dashboard.local', phase: 'attempt', evidenceDir: '', artifactDir: '' };
    for (let i = 0; i < args.length; i++) {
        if (args[i].startsWith('--')) {
            o[args[i].slice(2).replace(/-([a-z])/g, (m, c) => c.toUpperCase())] = args[++i];
        }
    }
    [o.evidenceDir, o.artifactDir].forEach(d => {
        if (d && !fs.existsSync(d)) fs.mkdirSync(d, { recursive: true });
    });

    const portMap = { attempt: 9241, reassess_fail: 9242, reassess_pass: 9243, reassess: 9242, stall: 9249 };
    const cdpPort = portMap[o.phase] || 9244;
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(
        chromePath,
        [
            '--headless=new',
            `--remote-debugging-port=${cdpPort}`,
            '--disable-gpu',
            '--no-sandbox',
            '--autoplay-policy=no-user-gesture-required',
            'about:blank'
        ],
        { stdio: 'ignore', windowsHide: true }
    );

    let closed = false;
    let currentStep = `init(${o.phase})`;
    let ws = null;
    const jsErrors = [];
    const httpLog = [];

    const cleanup = () => {
        if (!closed) {
            closed = true;
            try {
                if (ws && ws.readyState === 1) {
                    try { ws.close(); } catch (e) {}
                }
                if (process.platform === 'win32' && chrome.pid) {
                    execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore', timeout: CLEANUP_TIMEOUT_MS });
                } else if (chrome.pid) {
                    chrome.kill('SIGKILL');
                }
            } catch (e) {}
        }
    };

    // Deliberate stall mode: test outer PHP runner's independent deadline without inner self-termination.
    if (o.phase === 'stall') {
        console.log(`[STALL_CHILD_READY] ${JSON.stringify({ node_pid: process.pid, chrome_pid: chrome.pid, port: cdpPort })}`);
        console.error(`[STALL_CHILD_STDERR] Deliberately stalling child tree (node=${process.pid}, chrome=${chrome.pid}) to test outer runner timeout.`);
        setInterval(() => {}, 60000);
        return;
    }

    const innerLimitMs = o.innerTimeoutMs ? Number(o.innerTimeoutMs) : INNER_DEADLINE_MS;
    let sendFn = null;
    let evFn = null;
    let shotFn = null;

    async function captureBoundedDiagnostics(reason) {
        console.error(`[${ts()}] [DIAGNOSTICS] reason=${reason} | pending_step=${currentStep}`);
        if (evFn) {
            try {
                const curUrl = await withDeadline(evFn('window.location.href'), DIAG_DEADLINE_MS, 'current_url');
                console.error(`[${ts()}] [DIAGNOSTICS] current_url=${curUrl}`);
            } catch (e) {
                console.error(`[${ts()}] [DIAGNOSTICS] current_url_unavailable=${e.message}`);
            }
        }
        if (jsErrors.length > 0) {
            console.error(`[${ts()}] [DIAGNOSTICS] console_js_errors=${JSON.stringify(jsErrors.slice(-5))}`);
        }
        if (httpLog.length > 0) {
            console.error(`[${ts()}] [DIAGNOSTICS] recent_network=${JSON.stringify(httpLog.slice(-10))}`);
        }
        if (shotFn) {
            try {
                await withDeadline(shotFn(`reinforce_failure_${o.phase}.png`), DIAG_DEADLINE_MS, 'failure_screenshot');
            } catch (e) {
                console.error(`[${ts()}] [DIAGNOSTICS] screenshot_unavailable=${e.message}`);
            }
        }
    }

    const hardTimeout = setTimeout(async () => {
        console.error(`[${ts()}] FATAL: Inner deadline (${innerLimitMs}ms / ${Math.round(innerLimitMs / 1000)}s) exceeded in ReinforceAcademicLoopBrowserTest.js`);
        try {
            await withDeadline(captureBoundedDiagnostics(`inner_timeout_${innerLimitMs}ms`), DIAG_DEADLINE_MS * 2 + 500, 'diagnostics_bundle');
        } catch (e) {}
        cleanup();
        process.exit(124);
    }, innerLimitMs);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1500));

    currentStep = 'cdp_target_connect';
    const targetData = await withDeadline(new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT' }, res => {
            let d = '';
            res.on('data', c => d += c);
            res.on('end', () => {
                try { resolve(JSON.parse(d)); } catch (err) { reject(err); }
            });
        });
        req.on('error', reject);
        req.end();
    }), 10000, 'cdp_json_new');

    ws = new WebSocket(targetData.webSocketDebuggerUrl);
    let id = 1;
    const callbacks = new Map();
    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) {
            const cb = callbacks.get(msg.id);
            callbacks.delete(msg.id);
            msg.error ? cb.reject(msg.error) : cb.resolve(msg.result);
        }
        if (msg.method === 'Page.javascriptDialogOpening' && sendFn) {
            sendFn('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        }
        if (msg.method === 'Runtime.exceptionThrown') {
            jsErrors.push(msg.params);
            console.error(`[${ts()}] Browser JS Exception:`, JSON.stringify(msg.params.exceptionDetails));
        }
        if (msg.method === 'Network.responseReceived') {
            const u = msg.params.response.url;
            if (u.includes('/wp-json/cnm-dashboard/v1/practice/') || u.includes('/checkpoints/') || u.includes('/plan/task/create')) {
                httpLog.push({ status: msg.params.response.status, url: u });
                console.log(`  [HTTP ${msg.params.response.status}] ${u.replace(o.siteUrl, '')}`);
            }
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const m = id++;
            callbacks.set(m, { resolve, reject });
            ws.send(JSON.stringify({ id: m, method, params }));
        });
    }
    sendFn = send;

    currentStep = 'cdp_ws_open';
    await withDeadline(new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    }), 10000, 'cdp_ws_open');

    await withDeadline(send('Runtime.enable'), 5000, 'Runtime.enable');
    await withDeadline(send('Page.enable'), 5000, 'Page.enable');
    await withDeadline(send('Network.enable'), 5000, 'Network.enable');
    await withDeadline(send('Page.addScriptToEvaluateOnNewDocument', {
        source: 'window.confirm = function() { return true; }; window.alert = function() { return true; };'
    }), 5000, 'Page.addScriptToEvaluateOnNewDocument');

    async function setCookie(header) {
        await withDeadline(send('Network.clearBrowserCookies'), 5000, 'clearBrowserCookies');
        if (!header) return;
        const i = header.indexOf('=');
        await withDeadline(send('Network.setCookie', {
            name: header.slice(0, i).trim(),
            value: header.slice(i + 1).trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        }), 5000, 'setCookie');
    }

    async function ev(expr) {
        const r = await withDeadline(
            send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true }),
            WAIT_DEADLINE_MS,
            'Runtime.evaluate'
        );
        if (r.exceptionDetails) throw new Error('Eval Error: ' + JSON.stringify(r.exceptionDetails));
        return r.result ? r.result.value : undefined;
    }
    evFn = ev;

    async function waitFor(expr, ms = WAIT_DEADLINE_MS, label = '') {
        currentStep = label ? `waitFor(${label})` : `waitFor(${expr.slice(0, 80)})`;
        const s = Date.now();
        while (Date.now() - s < ms) {
            try {
                const r = await withDeadline(
                    send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true }),
                    Math.min(5000, ms),
                    'waitFor.eval'
                );
                if (!r.exceptionDetails && r.result && r.result.value) return r.result.value;
            } catch (e) {}
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout (${ms}ms) waiting for ${label || expr}`);
    }

    const sleep = ms => new Promise(r => setTimeout(r, ms));
    function assert(c, m) {
        if (!c) throw new Error('ASSERT FAILED: ' + m);
        console.log('  [CHECK OK] ' + m);
    }
    async function viewport(w, h, mobile) {
        await withDeadline(
            send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: mobile ? 2 : 1, mobile: !!mobile }),
            5000,
            'viewport'
        );
        await sleep(250);
    }
    async function shot(name) {
        const s = await withDeadline(send('Page.captureScreenshot', { format: 'png' }), DIAG_DEADLINE_MS, `shot(${name})`);
        const buf = Buffer.from(s.data, 'base64');
        [o.evidenceDir, o.artifactDir].forEach(d => d && fs.writeFileSync(path.join(d, name), buf));
        console.log(`[SCREENSHOT] ${name} (${buf.length} bytes)`);
    }
    shotFn = shot;

    async function shotAt(selector, name) {
        await ev('(function(){var e=document.querySelector(' + JSON.stringify(selector) + '); if(e){e.scrollIntoView({block:"start"});}})()');
        await sleep(300);
        await shot(name);
    }
    async function openLesson(lessonId, query) {
        const targetUrl = `${o.siteUrl}/dashboard/courses/lesson/${lessonId}${query || ''}`;
        currentStep = `navigate(${targetUrl})`;
        try { await ev('window.__cnmUnloadingDoc = 1'); } catch (e) {}
        await withDeadline(send('Page.navigate', { url: targetUrl }), WAIT_DEADLINE_MS, `navigate(${targetUrl})`);
        await waitFor('!window.__cnmUnloadingDoc && document.readyState === "complete" && !!document.querySelector(".cnm-lms-player-container")', WAIT_DEADLINE_MS, `lesson_${lessonId}_ready`);
        await sleep(250);
    }
    async function openPracticeTab() {
        currentStep = 'openPracticeTab';
        await ev('document.querySelector(\'#cnm-lesson-tabs button[data-tab="checkpoint"]\').click()');
        await waitFor('getComputedStyle(document.getElementById("pane-checkpoint")).display !== "none"', WAIT_DEADLINE_MS, 'pane_checkpoint_visible');
    }
    // Break the network for one matching request. mode 'lose': SERVER commits, browser loses the response.
    async function breakNextRequest(match, mode) {
        await ev(`(function(){
            if (!window.__origFetch) {
                window.__origFetch = window.fetch;
                window.fetch = function(u, op) {
                    var url = (typeof u === 'string') ? u : u.url;
                    var f = window.__fail;
                    if (f && f.n > 0 && url.indexOf(f.match) !== -1) {
                        f.n--;
                        if (f.mode === 'lose') { return window.__origFetch(u, op).then(function(){ throw new TypeError('Failed to fetch'); }); }
                        return Promise.reject(new TypeError('Failed to fetch'));
                    }
                    return window.__origFetch(u, op);
                };
            }
            window.__fail = { match: ${JSON.stringify(match)}, mode: ${JSON.stringify(mode)}, n: 1 };
            return true;
        })()`);
    }
    const qids = async () => JSON.parse(await ev('JSON.stringify(Array.from(document.querySelectorAll(".cnm-quiz-question-box")).map(function(b){return b.getAttribute("data-question-id");}))'));
    const pick = (qid, choice) => ev(`document.querySelector('.cnm-quiz-question-box[data-question-id="${qid}"] input[value="${choice}"]').click()`);
    const ctrlAttr = (qid, a) => ev(`document.querySelector('.cnm-practice-controls[data-question-id="${qid}"]').getAttribute("${a}")`);
    const visible = (sel) => ev(`(function(){var e=document.querySelector(${JSON.stringify(sel)}); return !!e && getComputedStyle(e).display !== 'none' && e.offsetParent !== null;})()`);

    try {
        if (o.phase === 'attempt') {
            // ============================ PART 1: workspace (desktop) ============================
            logStep('--- Part 1: REINFORCE workspace identity, lecture-central layout, supplementary material ---');
            await setCookie(o.studentCookie);
            await viewport(1440, 900, false);
            await openLesson(o.lessonId, '?return_to=plan');
            const header = await ev('document.querySelector(".cnm-lms-player-container .eyebrow").textContent');
            assert(/REINFORCE/.test(header) && /animated problem-solving teaching and independent practice/.test(header), 'Program badge reads REINFORCE: animated problem-solving teaching and independent practice');
            assert(await ev('!!document.getElementById("cnm-reinforce-flow")'), 'Problem-solving loop guidance is shown');
            assert(await ev('!!document.getElementById("cnm-lms-video-element") && !!document.getElementById("cnm-lms-video-element").getAttribute("src")'), 'The animated lecture player is present and has a stream');
            const videoTop = await ev('document.getElementById("cnm-video-container").getBoundingClientRect().top');
            const practiceTop = await ev('document.getElementById("cnm-lesson-tabs").getBoundingClientRect().top');
            assert(videoTop < practiceTop, 'Lecture video sits above the practice set (lecture is central, practice follows)');
            assert(await visible('#cnm-reinforce-media-placeholder'), 'Placeholder media is explicitly identified (not the real animated lecture)');
            assert(await ev('!!document.getElementById("cnm-link-concept-lesson")'), 'Link to the matching RECONNECT concept lecture is present');
            assert((await ev('document.getElementById("tab-checkpoint").textContent')).trim() === 'Practice', 'Assessment tab is labelled Practice for REINFORCE');
            assert(await ev('!!document.getElementById("cnm-btn-return-to-plan") && document.getElementById("cnm-btn-return-to-plan").getAttribute("href").indexOf("#plan") !== -1'), 'Return to Plan link preserved');
            assert(await ev('!!document.getElementById("cnm-btn-add-to-plan")'), 'Add to plan preserved');
            assert(!(await ev('document.body.innerText.indexOf("HINT-Q1") !== -1 || document.body.innerText.indexOf("SOLUTION-Q1") !== -1')), 'No hint or solution text exists in the page before any attempt');

            // ============================ PART 2: independent attempt first ============================
            logStep('--- Part 2: independent attempt first; assisted; solution viewed ---');
            await openPracticeTab();
            const Q = await qids();
            assert(Q.length === 4, 'Four practice questions rendered');
            assert((await ctrlAttr(Q[0], 'data-locked')) === '0', 'Q1 starts with no recorded attempt');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-reveal[data-kind="hint"]').click()`);
            await waitFor(`(function(){var e=document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-gate'); return !!e && getComputedStyle(e).display !== 'none';})()`, WAIT_DEADLINE_MS, 'q1_hint_gate');
            assert(await visible(`.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-gate`), 'Hint before attempting is gated with an explanation');
            assert(!(await visible(`.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-hint`)), 'Gated hint stays hidden');
            assert((await ctrlAttr(Q[0], 'data-hint-seen')) === '0', 'Gated click recorded nothing (hint not seen)');
            await shotAt('#pane-checkpoint', 'reinforce_practice_gate_desktop.png');

            // Q1: attempt -> hint -> (later answer correctly) = ASSISTED
            await pick(Q[0], 'B');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"]').getAttribute("data-locked") === "1"`, WAIT_DEADLINE_MS, 'q1_locked');
            assert(/Independent attempt recorded/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-status').textContent`)), 'Q1 independent attempt recorded and confirmed by the server');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-reveal[data-kind="hint"]').click()`);
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"]').getAttribute("data-hint-seen") === "1"`, WAIT_DEADLINE_MS, 'q1_hint_seen');
            assert(/HINT-Q1/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-hint').textContent`)), 'Q1 hint text appears after the attempt');
            assert(/Assisted/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-status').textContent`)), 'Q1 is labelled Assisted');

            // Q2: attempt -> solution viewed (later correct) = SOLUTION VIEWED
            await pick(Q[1], 'C');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"]').getAttribute("data-locked") === "1"`, WAIT_DEADLINE_MS, 'q2_locked');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-reveal[data-kind="solution"]').click()`);
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"]').getAttribute("data-solution-seen") === "1"`, WAIT_DEADLINE_MS, 'q2_solution_seen');
            assert(/SOLUTION-Q2/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-solution').textContent`)), 'Q2 worked solution appears after the attempt');
            assert(/not count as independently solved/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-status').textContent`)), 'Q2 states a viewed solution does not count as independently solved');

            // Q3: lost-response recovery on the independent attempt (retains BOTH action_id AND choice_id payload)
            logStep('--- Part 3: failed / ambiguous save recovery (retains action_id AND choice_id payload) ---');
            await breakNextRequest('/practice/answer', 'lose');
            await pick(Q[2], 'B');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[2]}"] .cnm-practice-error').style.display === 'block'`, WAIT_DEADLINE_MS, 'q3_lost_resp_error');
            assert((await ctrlAttr(Q[2], 'data-locked')) === '0', 'Q3: browser has NOT confirmed the attempt after the lost response');
            const pendingRaw = await ev(`sessionStorage.getItem(Object.keys(sessionStorage).filter(function(k){return k.indexOf('cnm-practice-pending:') === 0 && k.indexOf(':answer:${Q[2]}') !== -1;})[0])`);
            const pendingObj = pendingRaw ? JSON.parse(pendingRaw) : null;
            assert(!!pendingObj && !!pendingObj.id && pendingObj.payload && pendingObj.payload.choice_id === 'B', 'Q3: pending state retains BOTH original action_id AND original choice_id payload ("B")');
            const q3RadiosLocked = await ev(`Array.from(document.querySelectorAll('.cnm-quiz-question-box[data-question-id="${Q[2]}"] input[type="radio"]')).every(function(r){ return r.disabled === true; })`);
            assert(q3RadiosLocked === true, 'Q3: radio choices remain disabled while unresolved retry is pending so payload cannot drift');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[2]}"] .cnm-practice-retry').click()`);
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[2]}"]').getAttribute("data-locked") === "1"`, WAIT_DEADLINE_MS, 'q3_retry_locked');
            const pendingCleared = await ev(`Object.keys(sessionStorage).filter(function(k){return k.indexOf(':answer:${Q[2]}') !== -1;}).length`);
            assert(pendingCleared === 0, 'Q3: pending identity and payload cleared only after confirmed acceptance');

            // Q4: plain independent attempt
            await pick(Q[3], 'D');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[3]}"]').getAttribute("data-locked") === "1"`, WAIT_DEADLINE_MS, 'q4_locked');

            // ============================ reload / resume ============================
            logStep('--- Part 4: reload / resume mid-attempt ---');
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            assert((await ctrlAttr(Q[0], 'data-hint-seen')) === '1' && /HINT-Q1/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-hint').textContent`)), 'After reload Q1 hint is restored from the server');
            assert((await ctrlAttr(Q[1], 'data-solution-seen')) === '1' && /SOLUTION-Q2/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-solution').textContent`)), 'After reload Q2 solution is restored from the server');
            assert((await ctrlAttr(Q[2], 'data-locked')) === '1' && (await ctrlAttr(Q[3], 'data-locked')) === '1', 'After reload Q3 and Q4 independent attempts are still recorded');
            assert(!(await visible(`.cnm-practice-controls[data-question-id="${Q[2]}"] .cnm-practice-hint`)) && !(await visible(`.cnm-practice-controls[data-question-id="${Q[3]}"] .cnm-practice-solution`)), 'After reload unrevealed hints/solutions stay hidden');
            assert(await ev(`document.querySelector('.cnm-quiz-question-box[data-question-id="${Q[3]}"] input[value="D"]').checked`), 'After reload the working answers are restored');

            // final answers: Q1 correct (assisted), Q2 correct (solution viewed), Q3 wrong (independent), Q4 correct (independent)
            await pick(Q[0], 'B');
            await pick(Q[1], 'C');
            await pick(Q[2], 'B');
            await pick(Q[3], 'D');
            await sleep(250);
            await shotAt('#pane-checkpoint', 'reinforce_practice_desktop.png');

            // ============================ submit with a lost response ============================
            logStep('--- Part 5: submit (lost response retaining actionId + answers), evidence summary, mistake capture ---');
            await breakNextRequest('/submit', 'lose');
            await ev('document.getElementById("cnm-btn-submit-checkpoint").click()');
            await waitFor('getComputedStyle(document.getElementById("cnm-btn-retry-checkpoint-submit")).display !== "none"', WAIT_DEADLINE_MS, 'submit_retry_btn_visible');
            assert(/Preserving retry identity/.test(await ev('document.getElementById("cnm-checkpoint-error-box").textContent')), 'Lost submit response offers a retry that preserves identity');
            const chkPendingRaw = await ev(`sessionStorage.getItem(Object.keys(sessionStorage).filter(function(k){return k.indexOf('cnm-chk-submit-pending:') === 0;})[0])`);
            const chkPendingObj = chkPendingRaw ? JSON.parse(chkPendingRaw) : null;
            assert(!!chkPendingObj && !!chkPendingObj.actionId && chkPendingObj.answers && chkPendingObj.answers[Q[2]] === 'B', 'Checkpoint submit retry retains BOTH original actionId AND frozen answers payload');
            const submitRadiosLocked = await ev(`Array.from(document.querySelectorAll('#cnm-checkpoint-questions-list input[type="radio"]')).every(function(r){ return r.disabled === true; })`);
            assert(submitRadiosLocked === true, 'Checkpoint radio inputs remain locked while unresolved submit retry is pending');
            await ev('document.getElementById("cnm-btn-retry-checkpoint-submit").click()');
            await waitFor('getComputedStyle(document.getElementById("cnm-checkpoint-results-panel")).display === "block"', WAIT_DEADLINE_MS, 'results_panel_visible');
            await waitFor('document.getElementById("cnm-practice-summary") && getComputedStyle(document.getElementById("cnm-practice-summary")).display === "block"', WAIT_DEADLINE_MS, 'practice_summary_visible');
            const sumText = await ev('document.getElementById("cnm-practice-summary").innerText');
            assert(/1 of 4 solved independently/.test(sumText), 'Summary: 1 of 4 solved independently (hint and solution questions excluded)');
            const breakdown = await ev('document.getElementById("cnm-practice-summary-breakdown").textContent');
            assert(/Independent attempts: 2 \(1 correct\)/.test(breakdown) && /Assisted \(hint\): 1/.test(breakdown) && /Solution viewed: 1/.test(breakdown), 'Independent, assisted and solution-viewed are reported separately');
            const badges = JSON.parse(await ev('JSON.stringify(Array.from(document.querySelectorAll("#cnm-checkpoint-results-list .cnm-mode-badge")).map(function(b){return b.textContent;}))'));
            assert(badges.join('|') === 'Assisted (hint)|Solution viewed|Independent attempt|Solved independently', 'Per-question badges: ' + badges.join(' | '));
            await waitFor('/captured/.test(document.getElementById("cnm-practice-capture-text").textContent)', WAIT_DEADLINE_MS, 'capture_text_ready');
            assert(/^1 mistake\(s\) captured: [01] newly added, [01] already in your Revision Queue/.test(await ev('document.getElementById("cnm-practice-capture-text").textContent')), 'The one mistake is reported as captured to the Revision Queue exactly once');
            await waitFor('getComputedStyle(document.getElementById("cnm-reassess-card")).display === "block"', WAIT_DEADLINE_MS, 'reassess_card_visible');
            assert(/Opens on/.test(await ev('document.getElementById("cnm-reassess-list").innerText')), 'A later reassessment is scheduled and shown as not yet due');
            await shotAt('#cnm-practice-summary', 'reinforce_results_desktop.png');

            logStep('--- Part 6: reload after submission ---');
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await waitFor('document.getElementById("cnm-practice-summary") && getComputedStyle(document.getElementById("cnm-practice-summary")).display === "block"', WAIT_DEADLINE_MS, 'reload_summary_visible');
            assert(/1 of 4 solved independently/.test(await ev('document.getElementById("cnm-practice-summary").innerText')), 'Reload: evidence summary restored from the server');
            const badges2 = JSON.parse(await ev('JSON.stringify(Array.from(document.querySelectorAll("#cnm-checkpoint-results-list .cnm-mode-badge")).map(function(b){return b.textContent;}))'));
            assert(badges2.join('|') === 'Assisted (hint)|Solution viewed|Independent attempt|Solved independently', 'Reload: per-question badges restored');
            assert(await visible('#cnm-reassess-card'), 'Reload: reassessment card restored');

            // ============================ mobile ============================
            logStep('--- Part 7: mobile usability (390x844) ---');
            await viewport(390, 844, true);
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await sleep(300);
            assert(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'Mobile: no horizontal overflow');
            const btnH = await ev('Math.min.apply(null, Array.from(document.querySelectorAll("#cnm-reassess-card .cnm-reassess-submit, #cnm-btn-submit-checkpoint, .cnm-practice-reveal")).filter(function(b){return b.offsetParent!==null;}).map(function(b){return b.getBoundingClientRect().height;}).concat([99]))');
            assert(btnH >= 36, 'Mobile: practice controls have a usable tap height (' + Math.round(btnH) + 'px)');
            await shotAt('#pane-checkpoint', 'reinforce_practice_mobile.png');
            await ev('window.scrollTo(0,0)');
            await sleep(250);
            await shot('reinforce_header_mobile.png');
            assert(await ev('(function(){var b=document.querySelector(".title-row a.btn:last-child"); if(!b) return false; var r=b.getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1;})()'), 'Mobile: header actions are fully inside the viewport');
            await viewport(1440, 900, false);

            // ============================ Add to plan / Return to plan ============================
            logStep('--- Part 8: Add to Plan and Return to Plan ---');
            await openLesson(o.lessonId, '?return_to=plan');
            await ev('document.getElementById("cnm-btn-add-to-plan").click()');
            await waitFor('document.getElementById("cnm-dialog-add-plan").open', WAIT_DEADLINE_MS, 'add_plan_modal_open');
            assert(/attempt every practice question yourself/.test(await ev('document.getElementById("cnm-plan-modal-criterion").value')), 'Add to Plan proposes an explicit independent-practice completion condition');
            await ev('document.getElementById("cnm-btn-confirm-add-plan").click()');
            await waitFor('/Added to Plan|Already in Plan/.test(document.getElementById("cnm-plan-save-status").textContent)', WAIT_DEADLINE_MS, 'plan_saved');
            await ev('document.getElementById("cnm-btn-return-to-plan").click()');
            await waitFor('location.pathname.indexOf("/dashboard") === 0 && location.hash === "#plan"', WAIT_DEADLINE_MS, 'returned_to_plan');
            assert(true, 'Return to Plan navigates to the Weekly Plan');

            // ============================ content gap lesson ============================
            logStep('--- Part 9: missing animated lecture is explicit ---');
            await openLesson(o.noMediaLessonId, '');
            assert(await visible('#cnm-reinforce-media-gap'), 'Lesson with no media shows an explicit content-gap notice');
            assert(/Content gap/.test(await ev('document.getElementById("cnm-reinforce-media-gap").textContent')), 'Notice names the gap and says a PDF does not replace the lecture');
            await shotAt('#cnm-reinforce-media-gap', 'reinforce_content_gap_desktop.png');

            // ============================ access restrictions ============================
            logStep('--- Part 10: access restrictions in the browser ---');
            await setCookie(o.unentitledCookie);
            await withDeadline(send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${o.lessonId}` }), WAIT_DEADLINE_MS, 'navigate_unentitled');
            await waitFor('document.readyState === "complete"', WAIT_DEADLINE_MS, 'unentitled_ready');
            assert(/Access Denied|lack active product entitlement/i.test(await ev('document.body.innerText')), 'Unentitled student cannot open the REINFORCE workspace');
            const apiStatus = await ev(`fetch('/wp-json/cnm-dashboard/v1/practice/answer', {method:'POST', headers:{'Content-Type':'application/json','X-WP-Nonce':(window.cnm_rest?window.cnm_rest.nonce:'')}, body: JSON.stringify({checkpoint_id:${Number(o.checkpointId)}, question_id:${Number(Q[0])}, choice_id:'B', action_id:'x_unent'})}).then(function(r){return r.status;})`);
            assert(apiStatus === 401 || apiStatus === 403, 'Unentitled/unauthenticated practice API call refused (' + apiStatus + ')');
        } else if (o.phase === 'reassess_fail') {
            // ============================ reassess_fail phase (honest reassessment) ============================
            logStep('--- Reassessment Phase A: wrong answer -> reveal -> rescheduled (no immediate independent pass) ---');
            await setCookie(o.studentCookie);
            await viewport(1440, 900, false);
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await waitFor('getComputedStyle(document.getElementById("cnm-reassess-card")).display === "block"', WAIT_DEADLINE_MS, 'reassess_card_due');
            assert(await ev('!!document.querySelector("#cnm-reassess-list .cnm-reassess-choice")'), 'Due reassessment offers its question with answer choices');
            assert(!(await ev('document.getElementById("cnm-reassess-list").innerText.indexOf("SOLUTION-Q3") !== -1')), 'Reassessment shows no solution before answering');
            assert(!(await ev('!!document.querySelector("#cnm-reassess-card .cnm-practice-reveal")')), 'No hint / solution controls are offered during reassessment');
            await shotAt('#cnm-reassess-card', 'reinforce_reassessment_desktop.png');

            const raId = await ev('document.querySelector("#cnm-reassess-list [data-reassessment-id]").getAttribute("data-reassessment-id")');
            // Submit wrong answer 'B'
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-choice[value=\\"B\\"]").click()');
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-submit").click()');
            await waitFor('/Not correct this time/.test(document.querySelector("#cnm-reassess-list .cnm-reassess-state").textContent)', WAIT_DEADLINE_MS, 'reassess_wrong_recorded');
            const wrongStateText = await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-state").textContent');
            assert(/rescheduled for/.test(wrongStateText), 'Wrong reassessment states that the next independent reassessment is rescheduled: ' + wrongStateText);
            assert(/SOLUTION-Q3/.test(await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-feedback").textContent')), 'Explanation is revealed only after the failed attempt is recorded');
            assert(!(await visible('#cnm-reassess-list .cnm-reassess-submit')), 'Submit control is closed after revealed feedback so immediate pass is impossible in UI');

            // Verify server-side refusal (409) if client attempts an immediate correct answer right after revealed feedback
            const immediatePassStatus = await ev(`fetch('/wp-json/cnm-dashboard/v1/practice/reassess', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': (window.cnm_rest ? window.cnm_rest.nonce : '') },
                body: JSON.stringify({ reassessment_id: ${Number(raId)}, choice_id: 'A', action_id: 'ra_imm_browser_bypass' })
            }).then(function(r){ return r.status; })`);
            assert(immediatePassStatus === 409, 'Server refuses immediate correct answer after revealed feedback with HTTP 409');

            // Reload and confirm rescheduled non-due state (failed attempt preserved, no answer controls)
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await waitFor('/rescheduled for/i.test(document.getElementById("cnm-reassess-list").textContent)', WAIT_DEADLINE_MS, 'reassess_rescheduled_reload');
            assert(!(await ev('!!document.querySelector("#cnm-reassess-list .cnm-reassess-submit")')), 'Reload: rescheduled reassessment offers no immediate answer controls');
        } else if (o.phase === 'reassess_pass') {
            // ============================ reassess_pass phase (later scheduled reassessment) ============================
            logStep('--- Reassessment Phase B: later scheduled due date arrives -> lost-response retry -> independent pass ---');
            await setCookie(o.studentCookie);
            await viewport(1440, 900, false);
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await waitFor('getComputedStyle(document.getElementById("cnm-reassess-card")).display === "block"', WAIT_DEADLINE_MS, 'reassess_card_second_due');
            assert(await ev('!!document.querySelector("#cnm-reassess-list .cnm-reassess-choice")'), 'Later scheduled reassessment offers answer choices again when due');
            assert(!(await ev('document.getElementById("cnm-reassess-list").innerText.indexOf("SOLUTION-Q3") !== -1')), 'Later scheduled reassessment hides solution before answering');

            // Select correct answer 'A' with simulated lost response, verify payload + identity lock, then retry
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-choice[value=\\"A\\"]").click()');
            await breakNextRequest('/practice/reassess', 'lose');
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-submit").click()');
            await waitFor('/not confirmed/.test(document.querySelector("#cnm-reassess-list .cnm-reassess-state").textContent)', WAIT_DEADLINE_MS, 'reassess_lost_response');
            const raPendingRaw = await ev(`sessionStorage.getItem(Object.keys(sessionStorage).filter(function(k){return k.indexOf('cnm-practice-pending:') === 0 && k.indexOf(':reassess:') !== -1;})[0])`);
            const raPendingObj = raPendingRaw ? JSON.parse(raPendingRaw) : null;
            assert(!!raPendingObj && !!raPendingObj.id && raPendingObj.payload && raPendingObj.payload.choice_id === 'A', 'Reassessment pending state retains BOTH action_id AND choice_id ("A")');
            const raChoicesLocked = await ev(`Array.from(document.querySelectorAll('#cnm-reassess-list .cnm-reassess-choice')).every(function(r){ return r.disabled === true; })`);
            assert(raChoicesLocked === true, 'Reassessment choices remain locked to original payload while retry is unresolved');

            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-submit").click()');
            await waitFor('/Passed independently|passed independently/.test(document.getElementById("cnm-reassess-list").innerText)', WAIT_DEADLINE_MS, 'reassess_passed');
            assert(true, 'Lost-response retry of the later scheduled reassessment completed and passed independently');

            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await waitFor('/Passed independently/.test(document.getElementById("cnm-reassess-list").innerText)', WAIT_DEADLINE_MS, 'reassess_passed_reload');
            assert(!(await ev('!!document.querySelector("#cnm-reassess-list .cnm-reassess-submit")')), 'Reload: passed reassessment is final (no further answer controls)');
            await shotAt('#cnm-reassess-card', 'reinforce_reassessment_passed_desktop.png');
        } else {
            throw new Error(`Unknown browser phase: ${o.phase}`);
        }

        assert(jsErrors.length === 0, 'No uncaught browser JavaScript errors (' + jsErrors.length + ')');
        clearTimeout(hardTimeout);
        console.log('\n====================================================================');
        console.log(`  REINFORCE BROWSER JOURNEY (${o.phase}) COMPLETED SUCCESSFULLY`);
        console.log('====================================================================');
        cleanup();
        process.exit(0);
    } catch (err) {
        clearTimeout(hardTimeout);
        console.error(`\n[${ts()}] BROWSER JOURNEY FAILED (${o.phase}):`, err && err.message ? err.message : err);
        try {
            await withDeadline(captureBoundedDiagnostics('journey_exception'), DIAG_DEADLINE_MS * 2 + 500, 'exception_diagnostics');
        } catch (e) {}
        cleanup();
        process.exit(1);
    }
}

main().catch(e => {
    console.error(e);
    process.exit(1);
});
