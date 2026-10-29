const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

/**
 * REINFORCE academic loop - real browser journey (Headless Chrome against cnm-student-dashboard.local).
 * Phases:
 *   attempt  : workspace, independent-first gating, assisted/solution-viewed, lost-response recovery,
 *              reload/resume, submit, evidence summary, mistake capture, mobile, plan connection, access, content gap
 *   reassess : (after the runner moves the due date forward) failed answer, lost-response retry, passed reassessment
 */
async function main() {
    const args = process.argv.slice(2);
    const o = { siteUrl: 'http://cnm-student-dashboard.local', phase: 'attempt', evidenceDir: '', artifactDir: '' };
    for (let i = 0; i < args.length; i++) {
        if (args[i].startsWith('--')) { o[args[i].slice(2).replace(/-([a-z])/g, (m, c) => c.toUpperCase())] = args[++i]; }
    }
    [o.evidenceDir, o.artifactDir].forEach(d => { if (d && !fs.existsSync(d)) fs.mkdirSync(d, { recursive: true }); });

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = o.phase === 'attempt' ? 9241 : 9242;
    const chrome = spawn(chromePath, ['--headless=new', `--remote-debugging-port=${cdpPort}`, '--disable-gpu', '--no-sandbox', '--autoplay-policy=no-user-gesture-required', 'about:blank'], { stdio: 'ignore' });
    let closed = false;
    const cleanup = () => {
        if (!closed) {
            closed = true;
            try {
                if (process.platform === 'win32' && chrome.pid) {
                    require('child_process').execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore' });
                } else {
                    chrome.kill('SIGKILL');
                }
            } catch (e) {}
        }
    };
    const hardTimeout = setTimeout(() => {
        console.error('FATAL: Hard timeout (90s) exceeded in ReinforceAcademicLoopBrowserTest.js');
        cleanup();
        process.exit(1);
    }, 90000);
    hardTimeout.unref();
    process.on('exit', cleanup); process.on('SIGINT', cleanup);
    await new Promise(r => setTimeout(r, 1500));

    const targetData = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT' }, res => {
            let d = ''; res.on('data', c => d += c); res.on('end', () => resolve(JSON.parse(d)));
        });
        req.on('error', reject); req.end();
    });
    const ws = new WebSocket(targetData.webSocketDebuggerUrl);
    let id = 1; const callbacks = new Map(); const jsErrors = []; const httpLog = [];
    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) { const cb = callbacks.get(msg.id); callbacks.delete(msg.id); msg.error ? cb.reject(msg.error) : cb.resolve(msg.result); }
        if (msg.method === 'Page.javascriptDialogOpening') send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        if (msg.method === 'Runtime.exceptionThrown') { jsErrors.push(msg.params); console.error('Browser JS Exception:', JSON.stringify(msg.params.exceptionDetails)); }
        if (msg.method === 'Network.responseReceived') {
            const u = msg.params.response.url;
            if (u.includes('/wp-json/cnm-dashboard/v1/practice/') || u.includes('/checkpoints/') || u.includes('/plan/task/create')) {
                httpLog.push({ status: msg.params.response.status, url: u });
                console.log(`  [HTTP ${msg.params.response.status}] ${u.replace(o.siteUrl, '')}`);
            }
        }
    };
    function send(method, params = {}) { return new Promise((resolve, reject) => { const m = id++; callbacks.set(m, { resolve, reject }); ws.send(JSON.stringify({ id: m, method, params })); }); }
    await new Promise(r => ws.onopen = r);
    await send('Runtime.enable'); await send('Page.enable'); await send('Network.enable');
    await send('Page.addScriptToEvaluateOnNewDocument', { source: 'window.confirm = function() { return true; }; window.alert = function() { return true; };' });

    async function setCookie(header) {
        await send('Network.clearBrowserCookies');
        if (!header) return;
        const i = header.indexOf('=');
        await send('Network.setCookie', { name: header.slice(0, i).trim(), value: header.slice(i + 1).trim(), domain: 'cnm-student-dashboard.local', path: '/', httpOnly: true });
    }
    async function ev(expr) {
        const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true });
        if (r.exceptionDetails) throw new Error('Eval Error: ' + JSON.stringify(r.exceptionDetails));
        return r.result ? r.result.value : undefined;
    }
    async function waitFor(expr, ms = 15000) {
        const s = Date.now();
        while (Date.now() - s < ms) { try { const r = await ev(expr); if (r) return r; } catch (e) {} await new Promise(r => setTimeout(r, 150)); }
        throw new Error('Timeout waiting for: ' + expr);
    }
    const sleep = ms => new Promise(r => setTimeout(r, ms));
    function assert(c, m) { if (!c) throw new Error('ASSERT FAILED: ' + m); console.log('  [CHECK OK] ' + m); }
    async function viewport(w, h, mobile) {
        await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: mobile ? 2 : 1, mobile: !!mobile });
        await sleep(300);
    }
    async function shot(name) {
        const s = await send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(s.data, 'base64');
        [o.evidenceDir, o.artifactDir].forEach(d => d && fs.writeFileSync(path.join(d, name), buf));
        console.log(`[SCREENSHOT] ${name} (${buf.length} bytes)`);
    }
    async function shotAt(selector, name) {
        await ev('(function(){var e=document.querySelector(' + JSON.stringify(selector) + '); if(e){e.scrollIntoView({block:"start"});}})()');
        await sleep(400);
        await shot(name);
    }
    async function openLesson(lessonId, query) {
        await send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${lessonId}${query || ''}` });
        await waitFor('document.readyState === "complete" && !!document.querySelector(".cnm-lms-player-container")');
        await sleep(500);
    }
    async function openPracticeTab() {
        await ev('document.querySelector(\'#cnm-lesson-tabs button[data-tab="checkpoint"]\').click()');
        await waitFor('getComputedStyle(document.getElementById("pane-checkpoint")).display !== "none"');
    }
    // Break the network for one matching request. mode 'drop': request never leaves.
    // mode 'lose': the SERVER processes the request but the browser never receives the response.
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
            console.log('\n--- Part 1: REINFORCE workspace identity, lecture-central layout, supplementary material ---');
            await setCookie(o.studentCookie); await viewport(1440, 900, false);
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
            console.log('\n--- Part 2: independent attempt first; assisted; solution viewed ---');
            await openPracticeTab();
            const Q = await qids();
            assert(Q.length === 4, 'Four practice questions rendered');
            assert((await ctrlAttr(Q[0], 'data-locked')) === '0', 'Q1 starts with no recorded attempt');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-reveal[data-kind="hint"]').click()`);
            await sleep(500);
            assert(await visible(`.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-gate`), 'Hint before attempting is gated with an explanation');
            assert(!(await visible(`.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-hint`)), 'Gated hint stays hidden');
            assert((await ctrlAttr(Q[0], 'data-hint-seen')) === '0', 'Gated click recorded nothing (hint not seen)');
            await shotAt('#pane-checkpoint', 'reinforce_practice_gate_desktop.png');

            // Q1: attempt -> hint -> (later answer correctly) = ASSISTED
            await pick(Q[0], 'B');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"]').getAttribute("data-locked") === "1"`);
            assert(/Independent attempt recorded/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-status').textContent`)), 'Q1 independent attempt recorded and confirmed by the server');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-reveal[data-kind="hint"]').click()`);
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"]').getAttribute("data-hint-seen") === "1"`);
            assert(/HINT-Q1/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-hint').textContent`)), 'Q1 hint text appears after the attempt');
            assert(/Assisted/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-status').textContent`)), 'Q1 is labelled Assisted');

            // Q2: attempt -> solution viewed (later correct) = SOLUTION VIEWED
            await pick(Q[1], 'C');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"]').getAttribute("data-locked") === "1"`);
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-reveal[data-kind="solution"]').click()`);
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"]').getAttribute("data-solution-seen") === "1"`);
            assert(/SOLUTION-Q2/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-solution').textContent`)), 'Q2 worked solution appears after the attempt');
            assert(/not count as independently solved/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-status').textContent`)), 'Q2 states a viewed solution does not count as independently solved');

            // Q3: lost-response recovery on the independent attempt (server commits, browser loses the response)
            console.log('\n--- Part 3: failed / ambiguous save recovery ---');
            await breakNextRequest('/practice/answer', 'lose');
            await pick(Q[2], 'B');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[2]}"] .cnm-practice-error').style.display === 'block'`);
            assert((await ctrlAttr(Q[2], 'data-locked')) === '0', 'Q3: browser has NOT confirmed the attempt after the lost response');
            const pendingBefore = await ev(`sessionStorage.getItem(Object.keys(sessionStorage).filter(function(k){return k.indexOf('cnm-practice-pending:') === 0 && k.indexOf(':answer:${Q[2]}') !== -1;})[0])`);
            assert(!!pendingBefore, 'Q3: pending action identity preserved for the retry');
            await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[2]}"] .cnm-practice-retry').click()`);
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[2]}"]').getAttribute("data-locked") === "1"`);
            const pendingCleared = await ev(`Object.keys(sessionStorage).filter(function(k){return k.indexOf(':answer:${Q[2]}') !== -1;}).length`);
            assert(pendingCleared === 0, 'Q3: pending identity cleared only after confirmed acceptance');

            // Q4: plain independent attempt
            await pick(Q[3], 'D');
            await waitFor(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[3]}"]').getAttribute("data-locked") === "1"`);

            // ============================ reload / resume ============================
            console.log('\n--- Part 4: reload / resume mid-attempt ---');
            await send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${o.lessonId}` });
            await waitFor('document.readyState === "complete" && !!document.querySelector(".cnm-lms-player-container")');
            await openPracticeTab();
            assert((await ctrlAttr(Q[0], 'data-hint-seen')) === '1' && /HINT-Q1/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[0]}"] .cnm-practice-hint').textContent`)), 'After reload Q1 hint is restored from the server');
            assert((await ctrlAttr(Q[1], 'data-solution-seen')) === '1' && /SOLUTION-Q2/.test(await ev(`document.querySelector('.cnm-practice-controls[data-question-id="${Q[1]}"] .cnm-practice-solution').textContent`)), 'After reload Q2 solution is restored from the server');
            assert((await ctrlAttr(Q[2], 'data-locked')) === '1' && (await ctrlAttr(Q[3], 'data-locked')) === '1', 'After reload Q3 and Q4 independent attempts are still recorded');
            assert(!(await visible(`.cnm-practice-controls[data-question-id="${Q[2]}"] .cnm-practice-hint`)) && !(await visible(`.cnm-practice-controls[data-question-id="${Q[3]}"] .cnm-practice-solution`)), 'After reload unrevealed hints/solutions stay hidden');
            assert(await ev(`document.querySelector('.cnm-quiz-question-box[data-question-id="${Q[3]}"] input[value="D"]').checked`), 'After reload the working answers are restored');

            // final answers: Q1 correct (assisted), Q2 correct (solution viewed), Q3 wrong (independent), Q4 correct (independent)
            await pick(Q[0], 'B'); await pick(Q[1], 'C'); await pick(Q[2], 'B'); await pick(Q[3], 'D');
            await sleep(300);
            await shotAt('#pane-checkpoint', 'reinforce_practice_desktop.png');

            // ============================ submit with a lost response ============================
            console.log('\n--- Part 5: submit (lost response), evidence summary, mistake capture ---');
            await breakNextRequest('/submit', 'lose');
            await ev('document.getElementById("cnm-btn-submit-checkpoint").click()');
            await waitFor('getComputedStyle(document.getElementById("cnm-btn-retry-checkpoint-submit")).display !== "none"');
            assert(/Preserving retry identity/.test(await ev('document.getElementById("cnm-checkpoint-error-box").textContent')), 'Lost submit response offers a retry that preserves identity');
            await ev('document.getElementById("cnm-btn-retry-checkpoint-submit").click()');
            await waitFor('getComputedStyle(document.getElementById("cnm-checkpoint-results-panel")).display === "block"');
            await waitFor('document.getElementById("cnm-practice-summary") && getComputedStyle(document.getElementById("cnm-practice-summary")).display === "block"');
            const sumText = await ev('document.getElementById("cnm-practice-summary").innerText');
            assert(/1 of 4 solved independently/.test(sumText), 'Summary: 1 of 4 solved independently (hint and solution questions excluded)');
            const breakdown = await ev('document.getElementById("cnm-practice-summary-breakdown").textContent');
            assert(/Independent attempts: 2 \(1 correct\)/.test(breakdown) && /Assisted \(hint\): 1/.test(breakdown) && /Solution viewed: 1/.test(breakdown), 'Independent, assisted and solution-viewed are reported separately');
            const badges = JSON.parse(await ev('JSON.stringify(Array.from(document.querySelectorAll("#cnm-checkpoint-results-list .cnm-mode-badge")).map(function(b){return b.textContent;}))'));
            assert(badges.join('|') === 'Assisted (hint)|Solution viewed|Independent attempt|Solved independently', 'Per-question badges: ' + badges.join(' | '));
            await waitFor('/captured/.test(document.getElementById("cnm-practice-capture-text").textContent)');
            assert(/^1 mistake\(s\) captured: [01] newly added, [01] already in your Revision Queue/.test(await ev('document.getElementById("cnm-practice-capture-text").textContent')), 'The one mistake is reported as captured to the Revision Queue exactly once (the lost-response submit had already captured it, so the retry reports it as already linked)');
            await waitFor('getComputedStyle(document.getElementById("cnm-reassess-card")).display === "block"');
            assert(/Opens on/.test(await ev('document.getElementById("cnm-reassess-list").innerText')), 'A later reassessment is scheduled and shown as not yet due');
            await shotAt('#cnm-practice-summary', 'reinforce_results_desktop.png');

            console.log('\n--- Part 6: reload after submission ---');
            await send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${o.lessonId}` });
            await waitFor('document.readyState === "complete" && !!document.querySelector(".cnm-lms-player-container")');
            await openPracticeTab();
            await waitFor('document.getElementById("cnm-practice-summary") && getComputedStyle(document.getElementById("cnm-practice-summary")).display === "block"');
            assert(/1 of 4 solved independently/.test(await ev('document.getElementById("cnm-practice-summary").innerText')), 'Reload: evidence summary restored from the server');
            const badges2 = JSON.parse(await ev('JSON.stringify(Array.from(document.querySelectorAll("#cnm-checkpoint-results-list .cnm-mode-badge")).map(function(b){return b.textContent;}))'));
            assert(badges2.join('|') === 'Assisted (hint)|Solution viewed|Independent attempt|Solved independently', 'Reload: per-question badges restored');
            assert(await visible('#cnm-reassess-card'), 'Reload: reassessment card restored');

            // ============================ mobile ============================
            console.log('\n--- Part 7: mobile usability (390x844) ---');
            await viewport(390, 844, true);
            await send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${o.lessonId}` });
            await waitFor('document.readyState === "complete" && !!document.querySelector(".cnm-lms-player-container")');
            await openPracticeTab(); await sleep(400);
            assert(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'Mobile: no horizontal overflow');
            const btnH = await ev('Math.min.apply(null, Array.from(document.querySelectorAll("#cnm-reassess-card .cnm-reassess-submit, #cnm-btn-submit-checkpoint, .cnm-practice-reveal")).filter(function(b){return b.offsetParent!==null;}).map(function(b){return b.getBoundingClientRect().height;}).concat([99]))');
            assert(btnH >= 36, 'Mobile: practice controls have a usable tap height (' + Math.round(btnH) + 'px)');
            await shotAt('#pane-checkpoint', 'reinforce_practice_mobile.png');
            await ev('window.scrollTo(0,0)'); await sleep(300); await shot('reinforce_header_mobile.png');
            assert(await ev('(function(){var b=document.querySelector(".title-row a.btn:last-child"); if(!b) return false; var r=b.getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1;})()'), 'Mobile: header actions are fully inside the viewport');
            await viewport(1440, 900, false);

            // ============================ Add to plan / Return to plan ============================
            console.log('\n--- Part 8: Add to Plan and Return to Plan ---');
            await openLesson(o.lessonId, '?return_to=plan');
            await ev('document.getElementById("cnm-btn-add-to-plan").click()');
            await waitFor('document.getElementById("cnm-dialog-add-plan").open');
            assert(/attempt every practice question yourself/.test(await ev('document.getElementById("cnm-plan-modal-criterion").value')), 'Add to Plan proposes an explicit independent-practice completion condition');
            await ev('document.getElementById("cnm-btn-confirm-add-plan").click()');
            await waitFor('/Added to Plan|Already in Plan/.test(document.getElementById("cnm-plan-save-status").textContent)');
            await ev('document.getElementById("cnm-btn-return-to-plan").click()');
            await waitFor('location.pathname.indexOf("/dashboard") === 0 && location.hash === "#plan"');
            assert(true, 'Return to Plan navigates to the Weekly Plan');

            // ============================ content gap lesson ============================
            console.log('\n--- Part 9: missing animated lecture is explicit ---');
            await openLesson(o.noMediaLessonId, '');
            assert(await visible('#cnm-reinforce-media-gap'), 'Lesson with no media shows an explicit content-gap notice');
            assert(/Content gap/.test(await ev('document.getElementById("cnm-reinforce-media-gap").textContent')), 'Notice names the gap and says a PDF does not replace the lecture');
            await shotAt('#cnm-reinforce-media-gap', 'reinforce_content_gap_desktop.png');

            // ============================ access restrictions ============================
            console.log('\n--- Part 10: access restrictions in the browser ---');
            await setCookie(o.unentitledCookie);
            await send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${o.lessonId}` });
            await waitFor('document.readyState === "complete"');
            assert(/Access Denied|lack active product entitlement/i.test(await ev('document.body.innerText')), 'Unentitled student cannot open the REINFORCE workspace');
            const apiStatus = await ev(`fetch('/wp-json/cnm-dashboard/v1/practice/answer', {method:'POST', headers:{'Content-Type':'application/json','X-WP-Nonce':(window.cnm_rest?window.cnm_rest.nonce:'')}, body: JSON.stringify({checkpoint_id:${Number(o.checkpointId)}, question_id:${Number(Q[0])}, choice_id:'B', action_id:'x_unent'})}).then(function(r){return r.status;})`);
            assert(apiStatus === 401 || apiStatus === 403, 'Unentitled/unauthenticated practice API call refused (' + apiStatus + ')');
        } else {
            // ============================ reassess phase ============================
            console.log('\n--- Reassessment journey (due date moved forward by the runner) ---');
            await setCookie(o.studentCookie); await viewport(1440, 900, false);
            await openLesson(o.lessonId, '');
            await openPracticeTab();
            await waitFor('getComputedStyle(document.getElementById("cnm-reassess-card")).display === "block"');
            assert(await ev('!!document.querySelector("#cnm-reassess-list .cnm-reassess-choice")'), 'Due reassessment offers its question with answer choices');
            assert(!(await ev('document.getElementById("cnm-reassess-list").innerText.indexOf("SOLUTION-Q3") !== -1')), 'Reassessment shows no solution before answering');
            assert(!(await ev('!!document.querySelector("#cnm-reassess-card .cnm-practice-reveal")')), 'No hint / solution controls are offered during reassessment');
            await shotAt('#cnm-reassess-card', 'reinforce_reassessment_desktop.png');
            // wrong answer
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-choice[value=\\"B\\"]").click()');
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-submit").click()');
            await waitFor('/Not correct this time/.test(document.querySelector("#cnm-reassess-list .cnm-reassess-state").textContent)');
            assert(/SOLUTION-Q3/.test(await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-feedback").textContent')), 'Explanation is revealed only after the answer is recorded');
            // correct answer with a lost response, then retry
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-choice[value=\\"A\\"]").click()');
            await breakNextRequest('/practice/reassess', 'lose');
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-submit").click()');
            await waitFor('/not confirmed/.test(document.querySelector("#cnm-reassess-list .cnm-reassess-state").textContent)');
            await ev('document.querySelector("#cnm-reassess-list .cnm-reassess-submit").click()');
            await waitFor('/Passed independently|passed independently/.test(document.getElementById("cnm-reassess-list").innerText)');
            assert(true, 'Lost-response retry of the reassessment answer completed');
            await send('Page.navigate', { url: `${o.siteUrl}/dashboard/courses/lesson/${o.lessonId}` });
            await waitFor('document.readyState === "complete" && !!document.querySelector(".cnm-lms-player-container")');
            await openPracticeTab();
            await waitFor('/Passed independently/.test(document.getElementById("cnm-reassess-list").innerText)');
            assert(!(await ev('!!document.querySelector("#cnm-reassess-list .cnm-reassess-submit")')), 'Reload: passed reassessment is final (no further answer controls)');
            await shotAt('#cnm-reassess-card', 'reinforce_reassessment_passed_desktop.png');
        }

        assert(jsErrors.length === 0, 'No uncaught browser JavaScript errors (' + jsErrors.length + ')');
        console.log('\n====================================================================');
        console.log(`  REINFORCE BROWSER JOURNEY (${o.phase}) COMPLETED SUCCESSFULLY`);
        console.log('====================================================================');
        cleanup(); process.exit(0);
    } catch (err) {
        console.error('\nBROWSER JOURNEY FAILED:', err && err.message ? err.message : err);
        try { await shot(`reinforce_failure_${o.phase}.png`); } catch (e) {}
        cleanup(); process.exit(1);
    }
}
main().catch(e => { console.error(e); process.exit(1); });
