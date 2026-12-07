const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let studentId = '';
    let courseId = '';
    let lessonId = '';
    let unrelatedLessonId = '';
    let checkpointId = '';
    let chapterLessonId = '';
    let chapterCheckpointId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\reconnect_slice4';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence\\reconnect_slice4';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--unrelated-lesson-id') unrelatedLessonId = args[++i];
        if (args[i] === '--checkpoint-id') checkpointId = args[++i];
        if (args[i] === '--chapter-lesson-id') chapterLessonId = args[++i];
        if (args[i] === '--chapter-checkpoint-id') chapterCheckpointId = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (!fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(condition, message) {
        if (!condition) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs4_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9294;

    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        `--user-data-dir=${tempProfileDir}`,
        '--autoplay-policy=no-user-gesture-required',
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

    const hardTimeout = setTimeout(() => {
        console.error('FATAL: Slice 4 Browser journey timed out after 140s');
        cleanup();
        process.exit(124);
    }, 140000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1200));

    async function createCdpTab() {
        let targetData = null;
        const deadline = Date.now() + 10000;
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

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) {
                    cb.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                } else {
                    cb.resolve(msg.result);
                }
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                const timer = setTimeout(() => {
                    if (callbacks.has(id)) {
                        callbacks.delete(id);
                        reject(new Error(`CDP Timeout on ${method}`));
                    }
                }, 15000);
                callbacks.set(id, {
                    resolve: (res) => { clearTimeout(timer); resolve(res); },
                    reject: (err) => { clearTimeout(timer); reject(err); }
                });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        const consoleErrors = [];
        const pageErrors = [];
        ws.addEventListener('message', (event) => {
            try {
                const msg = JSON.parse(event.data);
                if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') {
                    const txt = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
                    if (!txt.includes('favicon.ico')) {
                        consoleErrors.push(txt);
                    }
                }
                if (msg.method === 'Runtime.exceptionThrown') {
                    const desc = msg.params.exceptionDetails?.exception?.description || msg.params.exceptionDetails?.text || 'Uncaught exception';
                    pageErrors.push(desc);
                }
            } catch (e) {}
        });

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');
        await send('DOM.enable');

        if (studentCookie) {
            const eqIdx = studentCookie.indexOf('=');
            const cName = studentCookie.slice(0, eqIdx);
            const cVal = studentCookie.slice(eqIdx + 1);
            await send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, consoleErrors, pageErrors, targetId: targetData.id };
    }

    async function closeCdpTab(t) {
        if (!t) return;
        try {
            if (t.targetId) {
                await new Promise((resolve) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/close/${t.targetId}`, { method: 'GET', timeout: 2000 }, () => resolve());
                    req.on('error', () => resolve());
                    req.end();
                });
            }
        } catch (e) {}
        try { t.ws.close(); } catch (e) {}
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
    }

    async function navigateAndWait(tab, url) {
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 800));
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const res = await tab.send('Runtime.evaluate', {
                expression: 'document.readyState === "complete" && window.location.href !== "about:blank"',
                returnByValue: true
            });
            if (res?.result?.value === true) break;
            await new Promise(r => setTimeout(r, 150));
        }
        await new Promise(r => setTimeout(r, 450));
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', {
            expression,
            awaitPromise: true,
            returnByValue: true
        });
        if (res.exceptionDetails) {
            throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        }
        return res.result ? res.result.value : undefined;
    }

    async function checkPageClean(tab, contextLabel) {
        const htmlAudit = await evaluate(tab, `(() => {
            const html = document.documentElement ? document.documentElement.innerHTML : '';
            const patterns = ['<b>Warning</b>:', '<b>Notice</b>:', '<b>Fatal error</b>:', '<b>Deprecated</b>:', 'Undefined variable'];
            const matched = patterns.filter(p => html.includes(p));
            return { matched };
        })()`);
        assertBrowser(
            htmlAudit.matched.length === 0,
            `[${contextLabel}] Rendered HTML is clean of PHP warnings/notices/errors (matched: ${htmlAudit.matched.join(', ') || 'none'})`
        );
        assertBrowser(
            tab.consoleErrors.length === 0 && tab.pageErrors.length === 0,
            `[${contextLabel}] Zero JavaScript console/page errors (console=${tab.consoleErrors.length}, page=${tab.pageErrors.length})`
        );
    }

    async function scrollAndCapture(tab, selector, filename) {
        try { await tab.send('Page.bringToFront'); } catch (e) {}
        if (selector) {
            await evaluate(tab, `(() => {
                const el = document.querySelector(${JSON.stringify(selector)});
                if (el) {
                    el.scrollIntoView({ behavior: 'instant', block: 'start' });
                }
            })()`);
            await new Promise(r => setTimeout(r, 250));
        }
        const shot = await tab.send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        const p1 = path.join(evidenceDir, filename);
        const p2 = path.join(artifactDir, filename);
        fs.writeFileSync(p1, buf);
        fs.writeFileSync(p2, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes, scrolled to ${selector || 'top'})`);
    }

    const tab = await createCdpTab();

    // =========================================================================
    // 0. EXPLICIT CONTENT BINDING CHECK ON UNRELATED LESSON (REPAIR A.1)
    // =========================================================================
    console.log('\n--- 0. Explicit Lesson-to-Exploration Binding Check (Unrelated Lesson) ---');
    await setViewport(tab, 1440, 900, false);

    if (unrelatedLessonId) {
        const unrelatedUrl = `${siteUrl}/dashboard/courses/lesson/${unrelatedLessonId}`;
        await navigateAndWait(tab, unrelatedUrl);
        await checkPageClean(tab, 'Unrelated Lesson Page');

        const unrelatedAudit = await evaluate(tab, `(() => {
            return {
                hasExploreTab: Boolean(document.getElementById('tab-explore')),
                hasExplorePane: Boolean(document.getElementById('pane-explore')),
                lessonTitle: document.querySelector('h1')?.textContent?.trim() || ''
            };
        })()`);
        assertBrowser(!unrelatedAudit.hasExploreTab && !unrelatedAudit.hasExplorePane, 'Unrelated lesson without exploration binding omits Predict & Explore tab and pane');
    }

    // =========================================================================
    // 1. CONCEPT CHECK ACTIVE STATE, DRAFT PERSISTENCE & RECOVERY (REPAIRS B.5, B.6, B.7)
    // =========================================================================
    console.log('\n--- 1. Concept Check Active State, Touch Targets, Draft Persistence & Recovery ---');
    const lessonUrl = `${siteUrl}/dashboard/courses/lesson/${lessonId}?tab=checkpoint`;
    await navigateAndWait(tab, lessonUrl);
    await checkPageClean(tab, 'Configured Lesson Checkpoint Tab');

    const chkInitAudit = await evaluate(tab, `(() => {
        const pane = document.getElementById('pane-checkpoint');
        const qBoxes = document.querySelectorAll('.cnm-quiz-question-box');
        const submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
        const saveBtn = document.getElementById('cnm-btn-save-checkpoint-progress');
        const exploreTab = document.getElementById('tab-explore');
        const firstAnswerLbl = document.querySelector('.cnm-quiz-question-box label.answer');
        const submitRect = submitBtn ? submitBtn.getBoundingClientRect() : { height: 0 };
        const saveRect = saveBtn ? saveBtn.getBoundingClientRect() : { height: 0 };
        const ansRect = firstAnswerLbl ? firstAnswerLbl.getBoundingClientRect() : { height: 0 };
        const html = document.documentElement.innerHTML;
        return {
            paneVisible: pane ? window.getComputedStyle(pane).display !== 'none' : false,
            questionCount: qBoxes.length,
            hasSubmitBtn: Boolean(submitBtn),
            hasExploreTab: Boolean(exploreTab),
            submitHeight: Math.round(submitRect.height),
            saveHeight: Math.round(saveRect.height),
            answerHeight: Math.round(ansRect.height),
            leaksExplanationBeforeSubmit: html.includes('See explanation at [00:24]')
        };
    })()`);

    assertBrowser(chkInitAudit.paneVisible, 'Concept Check pane is active and visible on load with tab=checkpoint');
    assertBrowser(chkInitAudit.hasExploreTab, 'Configured lesson with published exploration renders Predict & Explore tab');
    assertBrowser(chkInitAudit.questionCount === 2, `Authored checkpoint rendered exactly 2 questions (found ${chkInitAudit.questionCount})`);
    assertBrowser(!chkInitAudit.leaksExplanationBeforeSubmit, 'Pre-submission HTML withholds authored explanation copy');
    assertBrowser(
        chkInitAudit.submitHeight >= 44 && chkInitAudit.saveHeight >= 44 && chkInitAudit.answerHeight >= 44,
        `Concept Check controls meet 44px touch target minimum (submit=${chkInitAudit.submitHeight}px, save=${chkInitAudit.saveHeight}px, option=${chkInitAudit.answerHeight}px)`
    );

    // Select Q1 Option B to test localStorage auto-save
    const draftSaveRes = await evaluate(tab, `(() => {
        const q1Box = document.querySelectorAll('.cnm-quiz-question-box')[0];
        const radB = q1Box ? q1Box.querySelector('input[type="radio"][value="B"]') : null;
        if (!radB) return { ok: false, error: 'missing_radio_B' };
        radB.click();
        radB.dispatchEvent(new Event('change', { bubbles: true }));
        const key = 'cnm-chk-draft:${studentId}:${checkpointId}:1';
        const savedRaw = localStorage.getItem(key);
        return {
            ok: true,
            checked: radB.checked,
            savedRaw: savedRaw
        };
    })()`);

    assertBrowser(draftSaveRes.ok && draftSaveRes.checked, 'Selected Option B on Question 1');
    assertBrowser(draftSaveRes.savedRaw && draftSaveRes.savedRaw.includes('"B"'), 'Draft answer auto-persisted to localStorage on selection change');

    // Reload page to verify draft restoration from localStorage
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Concept Check After Draft Reload');

    const draftRestoreRes = await evaluate(tab, `(() => {
        const q1Box = document.querySelectorAll('.cnm-quiz-question-box')[0];
        const radB = q1Box ? q1Box.querySelector('input[type="radio"][value="B"]') : null;
        return {
            radBChecked: Boolean(radB && radB.checked)
        };
    })()`);

    assertBrowser(draftRestoreRes.radBChecked, 'Draft answer for Question 1 restored from localStorage upon page reload');
    await scrollAndCapture(tab, '#pane-checkpoint', '01_concept_check_draft_restored_desktop.png');

    // Capture Mobile (390x844) active Concept Check state before submission
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 250));
    const mobileActiveChkAudit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        const submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
        return {
            noOverflow: scrollW <= clientW + 2,
            submitHeight: submitBtn ? Math.round(submitBtn.getBoundingClientRect().height) : 0
        };
    })()`);
    assertBrowser(mobileActiveChkAudit.noOverflow && mobileActiveChkAudit.submitHeight >= 44, 'Mobile (390x844) active Concept Check state has >=44px touch targets and zero horizontal overflow');
    await scrollAndCapture(tab, '#pane-checkpoint', '12_concept_check_active_mobile.png');

    // Restore Desktop (1440x900) for Concept Check recovery verification
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 250));

    // Exercise Checkpoint Recovery:
    // Step 1a: Simulate failed request before commit -> verify answers locked, error banner & Retry button shown, actionId preserved
    console.log('\n--- 2. Concept Check Recovery: Failed Request & Lost Response Reconciliation ---');
    const failedChkAttempt = await evaluate(tab, `(async () => {
        const q2Box = document.querySelectorAll('.cnm-quiz-question-box')[1];
        const rad2B = q2Box ? q2Box.querySelector('input[type="radio"][value="B"]') : null;
        if (rad2B) {
            rad2B.click();
            rad2B.dispatchEvent(new Event('change', { bubbles: true }));
        }
        window.__cnmSimulateCheckpointFailOnce = true;
        const submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
        submitBtn.click();
        await new Promise(r => setTimeout(r, 350));
        const errBox = document.getElementById('cnm-checkpoint-error-box');
        const retryBtn = document.getElementById('cnm-btn-retry-checkpoint-submit');
        const rawPending = localStorage.getItem('cnm-chk-submit-pending:${studentId}:${checkpointId}');
        const parsedPending = rawPending ? JSON.parse(rawPending) : null;
        return {
            errVisible: errBox ? window.getComputedStyle(errBox).display !== 'none' : false,
            errText: errBox ? errBox.textContent : '',
            retryVisible: retryBtn ? window.getComputedStyle(retryBtn).display !== 'none' : false,
            pendingActionId: parsedPending ? parsedPending.actionId : null,
            inputsLocked: Boolean(rad2B && rad2B.disabled)
        };
    })()`);

    assertBrowser(failedChkAttempt.errVisible && failedChkAttempt.retryVisible, 'Failed checkpoint request surfaces error notice and Retry button');
    assertBrowser(Boolean(failedChkAttempt.pendingActionId) && failedChkAttempt.inputsLocked, `Pending checkpoint action_id (${failedChkAttempt.pendingActionId}) and answers preserved on failed request`);

    // Step 1b: Retry with simulated lost response AFTER server commits Attempt #1 -> then reload page to verify reconciliation!
    const lostRespChkAttempt = await evaluate(tab, `(async () => {
        window.__cnmSimulateCheckpointLostResponseOnce = true;
        const retryBtn = document.getElementById('cnm-btn-retry-checkpoint-submit');
        retryBtn.click();
        await new Promise(r => setTimeout(r, 800));
        const errBox = document.getElementById('cnm-checkpoint-error-box');
        const rawPending = localStorage.getItem('cnm-chk-submit-pending:${studentId}:${checkpointId}');
        const parsedPending = rawPending ? JSON.parse(rawPending) : null;
        return {
            errVisible: errBox ? window.getComputedStyle(errBox).display !== 'none' : false,
            preservedActionId: parsedPending ? parsedPending.actionId : null
        };
    })()`);

    assertBrowser(
        lostRespChkAttempt.errVisible && lostRespChkAttempt.preservedActionId === failedChkAttempt.pendingActionId,
        `Committed checkpoint write with lost response preserves identical action_id (${lostRespChkAttempt.preservedActionId}) prior to reload`
    );

    // Reload page and verify server-reconciled recovery of the exact action_id & Attempt #1 result without duplicate records
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Concept Check After Lost-Response Reload');

    const recoveredChkRes = await evaluate(tab, `(() => {
        const resultsPanel = document.getElementById('cnm-checkpoint-results-panel');
        const successBox = document.getElementById('cnm-checkpoint-success-box');
        const score = document.getElementById('cnm-result-score-percent')?.textContent?.trim();
        const badge = document.getElementById('cnm-result-outcome-badge')?.textContent?.trim();
        const returnBtns = document.querySelectorAll('.cnm-btn-return-explanation');
        const recMeta = window.__cnmRecoveredCheckpointSubmit || null;
        const pendingAfter = localStorage.getItem('cnm-chk-submit-pending:${studentId}:${checkpointId}');
        return {
            resultsVisible: resultsPanel ? window.getComputedStyle(resultsPanel).display !== 'none' : false,
            successVisible: successBox ? window.getComputedStyle(successBox).display !== 'none' : false,
            successText: successBox ? successBox.textContent.trim() : '',
            score: score,
            badge: badge,
            returnBtnCount: returnBtns.length,
            firstReturnTs: returnBtns[0] ? returnBtns[0].getAttribute('data-timestamp') : null,
            recoveredMeta: recMeta,
            pendingCleared: pendingAfter === null
        };
    })()`);

    assertBrowser(recoveredChkRes.resultsVisible && recoveredChkRes.successVisible, 'Reload after lost checkpoint response reconciles committed Attempt #1 and displays recovery confirmation');
    assertBrowser(
        recoveredChkRes.recoveredMeta && recoveredChkRes.recoveredMeta.action_id === failedChkAttempt.pendingActionId && recoveredChkRes.pendingCleared,
        `Reconciled exact checkpoint action_id (${recoveredChkRes.recoveredMeta?.action_id}) and cleared pending storage`
    );
    assertBrowser(recoveredChkRes.score === '100' || recoveredChkRes.score === '100.00', `Score evaluated as 100% (got ${recoveredChkRes.score})`);
    assertBrowser(recoveredChkRes.returnBtnCount >= 1 && recoveredChkRes.firstReturnTs === '24', 'Return to explanation (00:24) button rendered in feedback');

    await scrollAndCapture(tab, '#cnm-checkpoint-results-panel', '02_concept_check_feedback_return_explanation_desktop.png');

    // Capture Mobile (390x844) Concept Check Feedback state
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 250));
    const mobileFeedbackChkAudit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        const retBtn = document.querySelector('.cnm-btn-return-explanation');
        return {
            noOverflow: scrollW <= clientW + 2,
            retBtnHeight: retBtn ? Math.round(retBtn.getBoundingClientRect().height) : 0
        };
    })()`);
    assertBrowser(mobileFeedbackChkAudit.noOverflow && mobileFeedbackChkAudit.retBtnHeight >= 44, 'Mobile (390x844) Concept Check feedback state has >=44px touch targets and zero horizontal overflow');
    await scrollAndCapture(tab, '#cnm-checkpoint-results-panel', '13_concept_check_feedback_mobile.png');

    // Switch back to Desktop (1440x900) and click Return to explanation (00:24)
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 250));

    const returnExplanationClickRes = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const btn = document.querySelector('.cnm-btn-return-explanation');
        if (!btn) return { ok: false, error: 'no_btn' };
        btn.click();
        await new Promise(r => setTimeout(r, 500));
        const paneKeyIdea = document.getElementById('pane-key-idea');
        const activeId = document.activeElement ? document.activeElement.id : '';
        return {
            ok: true,
            currentTime: video ? Math.round(video.currentTime) : -1,
            isPaused: video ? video.paused : false,
            keyIdeaVisible: paneKeyIdea ? window.getComputedStyle(paneKeyIdea).display !== 'none' : false,
            activeElementId: activeId
        };
    })()`);

    assertBrowser(returnExplanationClickRes.ok && returnExplanationClickRes.keyIdeaVisible, 'Clicked "Return to explanation (00:24)" and switched to Key Idea tab');
    assertBrowser(returnExplanationClickRes.currentTime === 24, `Video sought to exact authored timestamp 24s (actual: ${returnExplanationClickRes.currentTime})`);
    assertBrowser(returnExplanationClickRes.isPaused, 'Video playback stays strictly paused on feedback jump');
    assertBrowser(
        returnExplanationClickRes.activeElementId === 'cnm-btn-toggle-play' || returnExplanationClickRes.activeElementId === 'tab-key-idea',
        `Focus restored to visible playback control (#${returnExplanationClickRes.activeElementId})`
    );

    await scrollAndCapture(tab, '#cnm-player-primary-col', '03_concept_check_seek_key_idea_desktop.png');

    // =========================================================================
    // 3. PREDICT -> EXPLORE -> EXPLAIN -> COMPARE FLOW & WITHHOLDING (REPAIRS A.2, A.3, B.6, B.7)
    // =========================================================================
    console.log('\n--- 3. Predict -> Explore -> Explain: Pre-Prediction Withholding & Focus Exclusion ---');

    const prePredictAudit = await evaluate(tab, `(async () => {
        const exploreTabBtn = document.getElementById('tab-explore');
        const video = document.getElementById('cnm-lms-video-element');
        if (!exploreTabBtn) return { ok: false, error: 'missing_tab_btn_explore' };
        exploreTabBtn.click();
        await new Promise(r => setTimeout(r, 400));
        const paneExplore = document.getElementById('pane-explore');
        const cardPredict = document.getElementById('cnm-card-predict');
        const cardExplore = document.getElementById('cnm-card-explore');
        const cardExplain = document.getElementById('cnm-card-explain');
        const readoutI = document.getElementById('cnm-readout-i');
        const readoutCalc = document.getElementById('cnm-readout-calc');
        const slider = document.getElementById('cnm-explore-r-slider');
        const explainTa = document.getElementById('cnm-student-explain-text');
        const lockBtn = document.getElementById('cnm-btn-lock-prediction');
        const kpItems = document.querySelectorAll('#cnm-key-points-list .cnm-key-point-item');
        const compInputs = document.querySelectorAll('input[name="cnm_reflection_comparison"]');
        const html = document.documentElement.innerHTML;

        // Try focusing locked slider to verify keyboard focus exclusion
        if (slider) slider.focus();
        const sliderFocused = (document.activeElement === slider);

        return {
            ok: true,
            exploreVisible: paneExplore ? window.getComputedStyle(paneExplore).display !== 'none' : false,
            videoPaused: video ? video.paused : false,
            cardPredictVisible: Boolean(cardPredict),
            exploreInert: cardExplore ? cardExplore.hasAttribute('inert') : false,
            explainInert: cardExplain ? cardExplain.hasAttribute('inert') : false,
            sliderDisabled: slider ? slider.disabled : false,
            explainDisabled: explainTa ? explainTa.disabled : false,
            sliderFocused: sliderFocused,
            readoutIWithheld: readoutI ? readoutI.getAttribute('data-withheld') === '1' : false,
            readoutIText: readoutI ? readoutI.textContent.trim() : '',
            readoutCalcWithheld: readoutCalc ? readoutCalc.getAttribute('data-withheld') === '1' : false,
            kpCount: kpItems.length,
            compCount: compInputs.length,
            leaksKeyPointsInHtml: html.includes('Quadratic Distance Dependence') || html.includes('captured_core'),
            lockBtnHeight: lockBtn ? Math.round(lockBtn.getBoundingClientRect().height) : 0
        };
    })()`);

    assertBrowser(prePredictAudit.ok && prePredictAudit.exploreVisible, 'Predict & Explore tab activated');
    assertBrowser(prePredictAudit.videoPaused, 'Video playback paused upon entering Predict & Explore tab');
    assertBrowser(
        prePredictAudit.readoutIWithheld && prePredictAudit.readoutCalcWithheld && prePredictAudit.readoutIText.includes('Lock in prediction to reveal'),
        `Exploration outcome and formula calculation withheld before prediction is confirmed ("${prePredictAudit.readoutIText}")`
    );
    assertBrowser(
        prePredictAudit.exploreInert && prePredictAudit.explainInert && prePredictAudit.sliderDisabled && prePredictAudit.explainDisabled && !prePredictAudit.sliderFocused,
        'Locked Explore and Explain steps carry inert + disabled attributes and exclude locked controls from keyboard focus'
    );
    assertBrowser(
        prePredictAudit.kpCount === 0 && prePredictAudit.compCount === 0 && !prePredictAudit.leaksKeyPointsInHtml,
        'Authored comparison key points and answer-bearing comparison copy withheld from initial HTML and embedded JS before explanation is confirmed'
    );
    assertBrowser(prePredictAudit.lockBtnHeight >= 44, `Prediction lock button meets 44px touch target (${prePredictAudit.lockBtnHeight}px)`);

    await scrollAndCapture(tab, '#cnm-card-predict', '04_predict_step_desktop.png');

    // Capture Mobile (390x844) Prediction state before locking
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 250));
    const mobilePredictAudit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        return { noOverflow: scrollW <= clientW + 2 };
    })()`);
    assertBrowser(mobilePredictAudit.noOverflow, 'Mobile (390x844) Prediction state has zero horizontal overflow');
    await scrollAndCapture(tab, '#cnm-card-predict', '14_predict_step_mobile.png');

    // Restore Desktop (1440x900) and exercise Prediction Recovery (failed request -> lost response -> reload reconciliation)
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 250));

    console.log('\n--- 4. Prediction Recovery: Failed Request & Lost-Response Reconciliation ---');
    const failedPredictRes = await evaluate(tab, `(async () => {
        const radB = document.querySelector('input[name="cnm_predict_choice"][value="B"]');
        const btnLock = document.getElementById('cnm-btn-lock-prediction');
        radB.click();
        radB.dispatchEvent(new Event('change', { bubbles: true }));
        window.__cnmSimulateExplorationFailOnce = true;
        btnLock.click();
        await new Promise(r => setTimeout(r, 350));
        const statusMsg = document.getElementById('cnm-explore-status-msg');
        const retryBar = document.getElementById('cnm-explore-retry-bar');
        const rawPending = localStorage.getItem('cnm-exp-pending:${studentId}:${lessonId}');
        const parsedPending = rawPending ? JSON.parse(rawPending) : null;
        return {
            statusVisible: statusMsg ? window.getComputedStyle(statusMsg).display !== 'none' : false,
            retryVisible: retryBar ? window.getComputedStyle(retryBar).display !== 'none' : false,
            pendingActionId: parsedPending ? parsedPending.action_id : null
        };
    })()`);

    assertBrowser(failedPredictRes.statusVisible && failedPredictRes.retryVisible && Boolean(failedPredictRes.pendingActionId), `Failed prediction request preserves operation ID (${failedPredictRes.pendingActionId}) and shows Retry button`);

    // Retry prediction with simulated lost response after server commit -> then reload page to reconcile
    const lostRespPredictRes = await evaluate(tab, `(async () => {
        window.__cnmSimulateExplorationLostResponseOnce = true;
        const retryBtn = document.getElementById('cnm-btn-retry-explore-op');
        retryBtn.click();
        await new Promise(r => setTimeout(r, 700));
        const rawPending = localStorage.getItem('cnm-exp-pending:${studentId}:${lessonId}');
        const parsedPending = rawPending ? JSON.parse(rawPending) : null;
        return {
            preservedActionId: parsedPending ? parsedPending.action_id : null
        };
    })()`);

    assertBrowser(
        lostRespPredictRes.preservedActionId === failedPredictRes.pendingActionId,
        `Prediction lost response preserves exact operation ID (${lostRespPredictRes.preservedActionId}) prior to reload`
    );

    // Reload on ?tab=explore to verify reconciliation of committed prediction
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/lesson/${lessonId}?tab=explore`);
    await checkPageClean(tab, 'Predict & Explore After Lost-Response Reload');

    const reconciledPredictRes = await evaluate(tab, `(async () => {
        const start = Date.now();
        while (Date.now() - start < 5000) {
            const banner = document.getElementById('cnm-prediction-locked-banner');
            const cardExplore = document.getElementById('cnm-card-explore');
            const cardExplain = document.getElementById('cnm-card-explain');
            const explainText = document.getElementById('cnm-student-explain-text');
            const explainBtn = document.getElementById('cnm-btn-submit-explain');
            if (banner && cardExplore && !cardExplore.hasAttribute('inert')) {
                const readoutR = document.getElementById('cnm-readout-r')?.textContent?.trim();
                const readoutI = document.getElementById('cnm-readout-i')?.textContent?.trim();
                const kpCount = document.querySelectorAll('#cnm-key-points-list .cnm-key-point-item').length;
                return {
                    ok: true,
                    bannerText: banner.textContent.trim(),
                    exploreUnlocked: !cardExplore.hasAttribute('inert'),
                    explainStillInert: Boolean(cardExplain && cardExplain.hasAttribute('inert')),
                    explainControlsDisabled: Boolean(explainText?.disabled && explainBtn?.disabled),
                    readoutR,
                    readoutI,
                    kpStillWithheld: kpCount === 0,
                    recoveredOp: window.__cnmRecoveredExplorationOp || null
                };
            }
            await new Promise(r => setTimeout(r, 150));
        }
        return { ok: false };
    })()`);

    assertBrowser(reconciledPredictRes.ok && reconciledPredictRes.exploreUnlocked, 'Prediction Option B recovered and interactive exploration model unlocked');
    assertBrowser(reconciledPredictRes.explainStillInert && reconciledPredictRes.explainControlsDisabled, 'Defect 3: Explain card remains inert and disabled after locking prediction until student continues from Explore');
    assertBrowser(reconciledPredictRes.readoutR === '0.50 m' && reconciledPredictRes.readoutI === '0.5000 kg·m²', `Initial exploration outcome revealed after prediction: 0.50 m -> 0.5000 kg·m² (got ${reconciledPredictRes.readoutR} -> ${reconciledPredictRes.readoutI})`);
    assertBrowser(reconciledPredictRes.kpStillWithheld, 'Comparison key points remain withheld while in Explore step');

    // Verify direct early POST /explain from browser before continuing from Explore is rejected with 409 and does not unlock Explain or release key points
    const earlyExplainBrowserRes = await evaluate(tab, `(async () => {
        const html = document.documentElement.innerHTML;
        const m = html.match(/var nonce = '([^']+)'/);
        const nonce = m ? m[1] : '';
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lessonId}/exploration/explain', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({ explanation_text: 'Early browser explain before continue', action_id: 'early_br_exp_' + Date.now() })
        });
        const getRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lessonId}/exploration', {
            method: 'GET',
            headers: { 'X-WP-Nonce': nonce }
        });
        const getData = await getRes.json();
        return {
            status: res.status,
            step: getData?.state?.step,
            explainUnlocked: Boolean(getData?.state?.explain_unlocked),
            keyPointsWithheld: Boolean(getData?.spec?.key_points_withheld)
        };
    })()`);
    assertBrowser(
        earlyExplainBrowserRes.status === 409 && earlyExplainBrowserRes.step === 'explore' && !earlyExplainBrowserRes.explainUnlocked && earlyExplainBrowserRes.keyPointsWithheld,
        `Defect 3: Direct early POST /explain rejected with 409; step remains explore and key points remain withheld`
    );

    await scrollAndCapture(tab, '#cnm-card-explore', '05_predict_locked_explore_active_desktop.png');

    // Interact with distance slider: step to r = 1.00 m
    console.log('\n--- 5. Exploring Distance Scaling, Keyboard Interaction, Reload Sequence & Two-Tab Stale Write Protection ---');
    const stepToR1Res = await evaluate(tab, `(async () => {
        const btnPresetOne = document.getElementById('cnm-btn-preset-one');
        if (!btnPresetOne) return { ok: false, error: 'no_preset_btn' };
        btnPresetOne.click();
        await new Promise(r => setTimeout(r, 450));
        const slider = document.getElementById('cnm-explore-r-slider');
        const readoutR = document.getElementById('cnm-readout-r')?.textContent?.trim();
        const readoutI = document.getElementById('cnm-readout-i')?.textContent?.trim();
        const svgM2 = document.getElementById('cnm-svg-m2');
        const decHeight = Math.round(document.getElementById('cnm-btn-step-dec')?.getBoundingClientRect().height || 0);
        const incHeight = Math.round(document.getElementById('cnm-btn-step-inc')?.getBoundingClientRect().height || 0);
        return {
            ok: true,
            sliderVal: slider ? parseFloat(slider.value).toFixed(2) : '',
            readoutR: readoutR,
            readoutI: readoutI,
            cxM2: svgM2 ? svgM2.getAttribute('cx') : '',
            decHeight,
            incHeight
        };
    })()`);

    assertBrowser(stepToR1Res.ok && stepToR1Res.sliderVal === '1.00', `Preset r = 1.00 m updated slider to 1.00 (got ${stepToR1Res.sliderVal})`);
    assertBrowser(stepToR1Res.readoutI === '2.0000 kg·m²', `Physics verified: at r = 1.00 m with two 1.00 kg masses, I quadruples to 2.0000 kg·m² (got ${stepToR1Res.readoutI})`);
    assertBrowser(stepToR1Res.cxM2 === '420', `Reactive SVG mass coordinates updated to cx=420 (got ${stepToR1Res.cxM2})`);
    assertBrowser(stepToR1Res.decHeight >= 44 && stepToR1Res.incHeight >= 44, `Exploration stepper controls meet 44px touch target (${stepToR1Res.decHeight}px, ${stepToR1Res.incHeight}px)`);

    // Verify keyboard navigation on distance slider
    const keyboardNavRes = await evaluate(tab, `(async () => {
        const slider = document.getElementById('cnm-explore-r-slider');
        if (!slider) return { ok: false };
        slider.focus();
        slider.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        await new Promise(r => setTimeout(r, 150));
        const afterDown = parseFloat(slider.value);
        slider.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        await new Promise(r => setTimeout(r, 400));
        const afterRight = parseFloat(slider.value);
        return {
            ok: true,
            afterDown: afterDown,
            afterRight: afterRight
        };
    })()`);

    assertBrowser(keyboardNavRes.ok && keyboardNavRes.afterDown === 0.95 && keyboardNavRes.afterRight === 1.00, 'Keyboard arrow navigation operates distance control with 0.05 m step');

    await scrollAndCapture(tab, '#cnm-card-explore', '06_explore_stepped_r100_desktop.png');

    // Capture Mobile (390x844) Exploration state at r = 1.00 m
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 250));
    const mobileExploreModelAudit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        return { noOverflow: scrollW <= clientW + 2 };
    })()`);
    assertBrowser(mobileExploreModelAudit.noOverflow, 'Mobile (390x844) active Exploration state at r = 1.00 m has zero horizontal overflow');
    await scrollAndCapture(tab, '#cnm-card-explore', '15_explore_model_mobile.png');

    // Restore Desktop (1440x900) and test:
    // (a) Two tabs starting from the same saved state: Tab 2 loads while r = 1.00 m, Tab 1 advances sequence, Tab 2 tries to Reset with stale sequence -> Reset NOT confirmed, UI syncs to authoritative state
    // (b) Save at 1.00 m -> reload -> reset to 0.50 m -> reload (verify UI, server state, locked prediction, and completion status agree)
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 250));

    // Reload Tab 1 after saving at 1.00 m so Tab 1 hydrates from the authoritative server sequence
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Explore Reload At 1.00m');

    const afterReloadAt100 = await evaluate(tab, `(() => {
        const slider = document.getElementById('cnm-explore-r-slider');
        const readoutR = document.getElementById('cnm-readout-r')?.textContent?.trim();
        const readoutI = document.getElementById('cnm-readout-i')?.textContent?.trim();
        const cardExplain = document.getElementById('cnm-card-explain');
        return {
            sliderVal: slider ? parseFloat(slider.value).toFixed(2) : '',
            readoutR,
            readoutI,
            explainStillInert: Boolean(cardExplain && cardExplain.hasAttribute('inert'))
        };
    })()`);
    assertBrowser(
        afterReloadAt100.sliderVal === '1.00' && afterReloadAt100.readoutR === '1.00 m' && afterReloadAt100.readoutI === '2.0000 kg·m²' && afterReloadAt100.explainStillInert,
        `Defect 1 & 3: After reload at 1.00 m, UI hydrates 1.00 m / 2.0000 kg·m² and keeps Explain locked`
    );

    // Open a second CDP tab starting from the same saved state (seq N) to test two-tab stale write & unapplied reset protection
    const tab2 = await createCdpTab();
    await setViewport(tab2, 1440, 900, false);
    await navigateAndWait(tab2, `${siteUrl}/dashboard/courses/lesson/${lessonId}?tab=explore`);
    await checkPageClean(tab2, 'Second Tab Initial Load');

    // In Tab 1, perform an authoritative save at 1.00 m (increments server sequence to N+1)
    await evaluate(tab, `(async () => {
        const btnPresetOne = document.getElementById('cnm-btn-preset-one');
        btnPresetOne.click();
        await new Promise(r => setTimeout(r, 450));
    })()`);

    // Now in Tab 2 (which still has initial sequence N, so its next request sends N+1 <= server N+1), click Reset Model -> server ignores stale sequence and Tab 2 must NOT confirm reset!
    const tab2StaleResetRes = await evaluate(tab2, `(async () => {
        const btnReset = document.getElementById('cnm-btn-reset-explore');
        btnReset.click();
        await new Promise(r => setTimeout(r, 500));
        const statusMsg = document.getElementById('cnm-explore-status-msg')?.textContent?.trim() || '';
        const sliderVal = parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2);
        const readoutI = document.getElementById('cnm-readout-i')?.textContent?.trim() || '';
        return {
            statusMsg,
            sliderVal,
            readoutI
        };
    })()`);
    assertBrowser(
        tab2StaleResetRes.statusMsg.includes('Could not confirm model reset') && tab2StaleResetRes.sliderVal === '1.00' && tab2StaleResetRes.readoutI === '2.0000 kg·m²',
        `Defect 1: Second tab starting from same saved state does NOT overwrite newer state or falsely confirm reset (${tab2StaleResetRes.statusMsg})`
    );
    await closeCdpTab(tab2);
    await tab.send('Page.bringToFront');

    // Now in Tab 1 (authoritative sequence after saving at 1.00 m and reloading): Reset to 0.50 m -> Reload -> Verify UI, server state, locked prediction, and completion status agree
    const resetModelRes = await evaluate(tab, `(async () => {
        const btnReset = document.getElementById('cnm-btn-reset-explore');
        if (!btnReset) return { ok: false, error: 'no_reset_btn' };
        btnReset.click();
        await new Promise(r => setTimeout(r, 500));
        const slider = document.getElementById('cnm-explore-r-slider');
        const readoutI = document.getElementById('cnm-readout-i')?.textContent?.trim();
        const banner = document.getElementById('cnm-prediction-locked-banner');
        const statusMsg = document.getElementById('cnm-explore-status-msg')?.textContent?.trim() || '';
        return {
            ok: true,
            sliderVal: slider ? parseFloat(slider.value).toFixed(2) : '',
            readoutI: readoutI,
            predictionPreserved: banner ? banner.textContent.includes('B') : false,
            statusMsg
        };
    })()`);

    assertBrowser(resetModelRes.ok && resetModelRes.sliderVal === '0.50', `Server-confirmed Reset after reload restored distance to 0.50 m (got ${resetModelRes.sliderVal})`);
    assertBrowser(resetModelRes.readoutI === '0.5000 kg·m²', `Inertia restored to 0.5000 kg·m² (got ${resetModelRes.readoutI})`);
    assertBrowser(resetModelRes.predictionPreserved && resetModelRes.statusMsg.includes('reset to 0.50 m on server'), 'Original prediction (Option B) strictly preserved and server reset confirmed');

    // Reload after reset to 0.50 m and verify UI, server state, locked prediction, and completion status all agree
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Explore Reload After Reset To 0.50m');

    const postResetReloadAudit = await evaluate(tab, `(async () => {
        const html = document.documentElement.innerHTML;
        const m = html.match(/var nonce = '([^']+)'/);
        const nonce = m ? m[1] : '';
        const srvRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lessonId}/exploration', {
            method: 'GET',
            headers: { 'X-WP-Nonce': nonce }
        });
        const srvData = await srvRes.json();
        const st = srvData?.state || {};
        const sliderVal = parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2);
        const readoutR = document.getElementById('cnm-readout-r')?.textContent?.trim() || '';
        const readoutI = document.getElementById('cnm-readout-i')?.textContent?.trim() || '';
        const bannerText = document.getElementById('cnm-prediction-locked-banner')?.textContent?.trim() || '';
        const badgeText = document.getElementById('cnm-explore-status-badge')?.textContent?.trim() || '';
        return {
            sliderVal,
            readoutR,
            readoutI,
            bannerText,
            badgeText,
            srvR: Number(st.distance_r).toFixed(2),
            srvI: Number(st.computed_i).toFixed(4),
            srvPredChoice: st.prediction_choice,
            srvPredLocked: Boolean(st.prediction_locked),
            srvCompleted: Boolean(st.is_completed),
            srvStatus: st.status,
            srvSeqMatch: st.client_seq === st.last_client_seq && st.client_seq > 0
        };
    })()`);

    assertBrowser(
        postResetReloadAudit.sliderVal === '0.50' &&
        postResetReloadAudit.readoutR === '0.50 m' &&
        postResetReloadAudit.readoutI === '0.5000 kg·m²' &&
        postResetReloadAudit.srvR === '0.50' &&
        postResetReloadAudit.srvI === '0.5000' &&
        postResetReloadAudit.srvPredLocked &&
        postResetReloadAudit.srvPredChoice === 'B' &&
        postResetReloadAudit.bannerText.includes('B') &&
        !postResetReloadAudit.srvCompleted &&
        postResetReloadAudit.srvStatus === 'in_progress' &&
        postResetReloadAudit.badgeText === 'Exploring' &&
        postResetReloadAudit.srvSeqMatch,
        'Defect 1: Save at 1.00 m -> reload -> reset to 0.50 m -> reload verified: UI, server state, locked prediction (B), sequence, and completion status agree'
    );

    await scrollAndCapture(tab, '#cnm-card-explore', '07_explore_reset_preserves_prediction_desktop.png');

    // Step 2 -> Step 3 Boundary across two real tabs (Repair 1):
    // Tab A (tab) saves 1.00 m; Tab B (tabContB) still shows 0.50 m and clicks Continue (#cnm-btn-goto-explain);
    // a reload confirms 1.00 m is preserved and Explain is unlocked!
    console.log('\n--- 6. Explore-to-Explain Transition Boundary (Two-Tab Safety), Reload & Retry Lifecycle ---');
    const tabContB = await createCdpTab();
    await setViewport(tabContB, 1440, 900, false);
    await navigateAndWait(tabContB, `${siteUrl}/dashboard/courses/lesson/${lessonId}?tab=explore`);
    await checkPageClean(tabContB, 'Tab B Initial Load At 0.50m');

    const tabBInitAudit = await evaluate(tabContB, `(() => {
        return {
            sliderVal: parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2),
            readoutR: document.getElementById('cnm-readout-r')?.textContent?.trim() || ''
        };
    })()`);
    assertBrowser(tabBInitAudit.sliderVal === '0.50' && tabBInitAudit.readoutR === '0.50 m', 'Repair 1 Prep: Tab B is open and showing 0.50 m');

    // In Tab A (tab), save 1.00 m on the server
    const tabASave100Res = await evaluate(tab, `(async () => {
        const btnPresetOne = document.getElementById('cnm-btn-preset-one');
        btnPresetOne.click();
        await new Promise(r => setTimeout(r, 450));
        return {
            sliderVal: parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2),
            readoutI: document.getElementById('cnm-readout-i')?.textContent?.trim() || ''
        };
    })()`);
    assertBrowser(tabASave100Res.sliderVal === '1.00' && tabASave100Res.readoutI === '2.0000 kg·m²', 'Repair 1 Prep: Tab A saves 1.00 m (2.0000 kg·m²) while Tab B still shows 0.50 m');

    // Now in Tab B (tabContB), which still shows 0.50 m locally, click Continue (#cnm-btn-goto-explain)
    const gotoExplainRes = await evaluate(tabContB, `(async () => {
        const sliderBefore = parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2);
        const btnGoto = document.getElementById('cnm-btn-goto-explain');
        if (!btnGoto) return { ok: false, error: 'missing_btn_goto_explain' };
        btnGoto.click();
        const start = Date.now();
        while (Date.now() - start < 5000) {
            const cardExplain = document.getElementById('cnm-card-explain');
            const textarea = document.getElementById('cnm-student-explain-text');
            const btnSubmit = document.getElementById('cnm-btn-submit-explain');
            if (cardExplain && !cardExplain.hasAttribute('inert') && textarea && !textarea.disabled && btnSubmit && !btnSubmit.disabled) {
                return {
                    ok: true,
                    sliderBefore,
                    sliderAfter: parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2),
                    readoutRAfter: document.getElementById('cnm-readout-r')?.textContent?.trim() || '',
                    readoutIAfter: document.getElementById('cnm-readout-i')?.textContent?.trim() || '',
                    badge: document.getElementById('cnm-explore-status-badge')?.textContent?.trim() || '',
                    explainInd: document.getElementById('cnm-explain-status-indicator')?.textContent?.trim() || ''
                };
            }
            await new Promise(r => setTimeout(r, 100));
        }
        return { ok: false, error: 'timeout_unlocking_explain' };
    })()`);

    await checkPageClean(tabContB, 'Tab B After Clicking Continue');
    await closeCdpTab(tabContB);
    await tab.send('Page.bringToFront');

    assertBrowser(
        gotoExplainRes.ok &&
        gotoExplainRes.sliderBefore === '0.50' &&
        gotoExplainRes.sliderAfter === '1.00' &&
        gotoExplainRes.readoutRAfter === '1.00 m' &&
        gotoExplainRes.readoutIAfter === '2.0000 kg·m²' &&
        gotoExplainRes.badge === 'Explaining' &&
        gotoExplainRes.explainInd === 'Drafting',
        `Repair 1 & Defect 3: Clicking Continue in Tab B (showing 0.50 m) preserves Tab A's saved 1.00 m (2.0000 kg·m²) and unlocks Explain`
    );

    // Reload Tab A to confirm 1.00 m is preserved on the server and Explain is unlocked
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Tab A Reload After Tab B Continue');

    const reloadAfterTabBContinue = await evaluate(tab, `(() => {
        const cardExplain = document.getElementById('cnm-card-explain');
        const textarea = document.getElementById('cnm-student-explain-text');
        const btnSubmit = document.getElementById('cnm-btn-submit-explain');
        return {
            sliderVal: parseFloat(document.getElementById('cnm-explore-r-slider')?.value || '0').toFixed(2),
            readoutR: document.getElementById('cnm-readout-r')?.textContent?.trim() || '',
            readoutI: document.getElementById('cnm-readout-i')?.textContent?.trim() || '',
            explainUnlocked: Boolean(cardExplain && !cardExplain.hasAttribute('inert') && textarea && !textarea.disabled && btnSubmit && !btnSubmit.disabled),
            badge: document.getElementById('cnm-explore-status-badge')?.textContent?.trim() || ''
        };
    })()`);
    assertBrowser(
        reloadAfterTabBContinue.sliderVal === '1.00' &&
        reloadAfterTabBContinue.readoutR === '1.00 m' &&
        reloadAfterTabBContinue.readoutI === '2.0000 kg·m²' &&
        reloadAfterTabBContinue.explainUnlocked &&
        reloadAfterTabBContinue.badge === 'Explaining',
        'Repair 1: Reload confirms 1.00 m (2.0000 kg·m²) is preserved and Explain is unlocked after Tab B clicked Continue'
    );

    // Enter private explanation draft and reload at the Explore-to-Explain boundary to verify Explain stays unlocked and draft persists
    const explainTextSample = 'Because moment of inertia scales with r squared, doubling the distance from 0.50 m to 1.00 m quadruples I from 0.50 to 2.00 kg·m² while the two 1.00 kg masses remain constant.';

    await evaluate(tab, `(() => {
        const textarea = document.getElementById('cnm-student-explain-text');
        textarea.value = ${JSON.stringify(explainTextSample)};
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);

    // Reload page at the Explore-to-Explain boundary
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Explain Boundary & Draft Reload');

    const explainBoundaryAfterReload = await evaluate(tab, `(() => {
        const cardExplain = document.getElementById('cnm-card-explain');
        const textarea = document.getElementById('cnm-student-explain-text');
        const btnSubmit = document.getElementById('cnm-btn-submit-explain');
        const badge = document.getElementById('cnm-explore-status-badge')?.textContent?.trim() || '';
        return {
            explainUnlocked: Boolean(cardExplain && !cardExplain.hasAttribute('inert') && textarea && !textarea.disabled && btnSubmit && !btnSubmit.disabled),
            restoredText: textarea ? textarea.value : '',
            badge
        };
    })()`);
    assertBrowser(
        explainBoundaryAfterReload.explainUnlocked && explainBoundaryAfterReload.badge === 'Explaining',
        'Defect 3: After reload at the Explore-to-Explain boundary, Explain step remains unlocked and active'
    );
    assertBrowser(explainBoundaryAfterReload.restoredText === explainTextSample, 'Private explanation draft text preserved across page reload prior to submission');

    // Defect 2 & Repair 2 Verification:
    // 1) Simulate failed explanation save -> verify visible Retry button (#cnm-btn-retry-explore-op)
    // 2) Type a newer unsaved draft in textarea -> verify original retry payload and newer draft are preserved separately
    // 3) Verify another step cannot overwrite the unresolved pending operation
    // 4) Click visible Retry button -> verify original retry payload commits with same action_id, newer draft remains in editor with visible unsaved indicator
    // 5) Reload WITHOUT deleting localStorage -> verify newer draft is restored in editor with visible unsaved indicator while server holds committed original explanation
    // 6) Save reflection -> verify newer draft remains visible in editor with unsaved indicator and separate from authoritative submitted explanation on server
    const newerUnsavedDraftText = explainTextSample + ' [Newer unsaved local draft note added before clicking Retry]';
    const submitExplainRes = await evaluate(tab, `(async () => {
        const btnSubmit = document.getElementById('cnm-btn-submit-explain');
        const textarea = document.getElementById('cnm-student-explain-text');
        window.__cnmSimulateExplorationFailOnce = true;
        btnSubmit.click();
        await new Promise(r => setTimeout(r, 350));

        const rawPending1 = localStorage.getItem('cnm-exp-pending:${studentId}:${lessonId}');
        const parsedPending1 = rawPending1 ? JSON.parse(rawPending1) : null;
        const retryBtn = document.getElementById('cnm-btn-retry-explore-op');
        const retryVisible = retryBtn ? window.getComputedStyle(retryBtn).display !== 'none' : false;

        // Edit textarea to create a newer unsaved draft while the failed operation is pending
        textarea.value = ${JSON.stringify(newerUnsavedDraftText)};
        textarea.dispatchEvent(new Event('input', { bubbles: true }));

        const rawPendingAfterEdit = localStorage.getItem('cnm-exp-pending:${studentId}:${lessonId}');
        const parsedPendingAfterEdit = rawPendingAfterEdit ? JSON.parse(rawPendingAfterEdit) : null;
        const savedNewerDraft = localStorage.getItem('cnm-exp-draft:${studentId}:${lessonId}');

        // Attempt to trigger another step (e.g. Skip reflection) while explain op is unresolved -> must NOT overwrite pendingExploreOp
        const btnSkip = document.getElementById('cnm-btn-skip-reflection');
        if (btnSkip) {
            btnSkip.disabled = false;
            btnSkip.click();
            await new Promise(r => setTimeout(r, 150));
            btnSkip.disabled = true;
        }
        const rawPendingAfterOtherStep = localStorage.getItem('cnm-exp-pending:${studentId}:${lessonId}');
        const parsedPendingAfterOtherStep = rawPendingAfterOtherStep ? JSON.parse(rawPendingAfterOtherStep) : null;

        // Now click the visible Retry button (#cnm-btn-retry-explore-op) to commit the original retry payload
        retryBtn.click();
        const start = Date.now();
        while (Date.now() - start < 5000) {
            const keyPointsBox = document.getElementById('cnm-authored-key-points-box');
            const kpCount = document.querySelectorAll('#cnm-key-points-list .cnm-key-point-item').length;
            const compCount = document.querySelectorAll('input[name="cnm_reflection_comparison"]').length;
            if (keyPointsBox && window.getComputedStyle(keyPointsBox).display !== 'none' && kpCount >= 3 && compCount >= 3) {
                const statusMsgText = document.getElementById('cnm-explore-status-msg')?.textContent?.trim() || '';
                const draftAfterRetry = localStorage.getItem('cnm-exp-draft:${studentId}:${lessonId}');
                const draftInd = document.getElementById('cnm-explain-unsaved-draft-indicator');
                const draftIndVisible = draftInd ? window.getComputedStyle(draftInd).display !== 'none' : false;
                return {
                    ok: true,
                    failedActionId: parsedPending1 ? parsedPending1.action_id : null,
                    retryVisibleOnFail: retryVisible,
                    pendingPayloadPreservedSeparately: parsedPendingAfterEdit?.payload?.explanation_text === ${JSON.stringify(explainTextSample)},
                    newerDraftSavedSeparately: savedNewerDraft === ${JSON.stringify(newerUnsavedDraftText)},
                    notOverwrittenByOtherStep: parsedPendingAfterOtherStep?.action_id === parsedPending1?.action_id && parsedPendingAfterOtherStep?.step === 'explain',
                    replayedActionId: window.__cnmLastExplorationOp ? window.__cnmLastExplorationOp.action_id : null,
                    committedServerText: window.__cnmLastExplorationOp?.state?.student_explanation || '',
                    newerDraftStillPreservedAfterRetry: draftAfterRetry === ${JSON.stringify(newerUnsavedDraftText)} && textarea.value === ${JSON.stringify(newerUnsavedDraftText)},
                    draftIndVisible,
                    statusMsgText,
                    kpCount,
                    compCount
                };
            }
            await new Promise(r => setTimeout(r, 150));
        }
        return { ok: false };
    })()`);

    await checkPageClean(tab, 'After Clicking Visible Retry Button');
    assertBrowser(
        submitExplainRes.ok && submitExplainRes.retryVisibleOnFail && submitExplainRes.pendingPayloadPreservedSeparately && submitExplainRes.newerDraftSavedSeparately && submitExplainRes.notOverwrittenByOtherStep,
        'Defect 2: Failed explanation preserves original retry payload and newer unsaved draft separately and blocks overwrite by another step'
    );
    assertBrowser(
        submitExplainRes.failedActionId === submitExplainRes.replayedActionId &&
        submitExplainRes.committedServerText === explainTextSample &&
        submitExplainRes.newerDraftStillPreservedAfterRetry &&
        submitExplainRes.draftIndVisible &&
        submitExplainRes.statusMsgText.includes('Preserved explain submission completed on retry!') &&
        submitExplainRes.kpCount === 3 &&
        submitExplainRes.compCount === 3,
        `Defect 2 & Repair 2: Visible Retry button (#cnm-btn-retry-explore-op) committed original payload (${submitExplainRes.replayedActionId}), kept newer draft in editor with visible unsaved indicator, and produced zero JS errors`
    );

    await scrollAndCapture(tab, '#cnm-card-explain', '08_explain_submitted_key_points_desktop.png');

    // Repair 2: Reload page WITHOUT deleting localStorage and verify that the newer unsaved draft is restored in the editor with a clear unsaved indication while older submission exists on server!
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Reload With Newer Unsaved Draft And Older Server Submission');

    const newerDraftAfterReloadAudit = await evaluate(tab, `(async () => {
        const html = document.documentElement.innerHTML;
        const m = html.match(/var nonce = '([^']+)'/);
        const nonce = m ? m[1] : '';
        const srvRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lessonId}/exploration', {
            method: 'GET',
            headers: { 'X-WP-Nonce': nonce }
        });
        const srvData = await srvRes.json();
        const textarea = document.getElementById('cnm-student-explain-text');
        const draftInd = document.getElementById('cnm-explain-unsaved-draft-indicator');
        const draftIndVisible = draftInd ? window.getComputedStyle(draftInd).display !== 'none' : false;
        return {
            editorValue: textarea ? textarea.value : '',
            draftIndVisible,
            draftIndText: draftInd ? draftInd.textContent.trim() : '',
            serverCommittedExplanation: srvData?.state?.student_explanation || ''
        };
    })()`);

    assertBrowser(
        newerDraftAfterReloadAudit.editorValue === newerUnsavedDraftText &&
        newerDraftAfterReloadAudit.draftIndVisible &&
        newerDraftAfterReloadAudit.draftIndText.includes('Unsaved newer draft') &&
        newerDraftAfterReloadAudit.serverCommittedExplanation === explainTextSample,
        'Repair 2: After reload without deleting localStorage, newer unsaved draft is restored in editor with visible unsaved indicator while server preserves older committed explanation separately'
    );

    // Complete Self-Reflection Comparison:
    // 1) First test committed write + simulated lost response -> reload reconciliation (verifies Defect 2 lost-response reload path AND Repair 2 preservation of newer draft across reconciliation)
    // 2) Then click Save Reflection directly to verify direct reflection save also preserves the newer draft in the editor separate from the authoritative server explanation!
    const lostRespReflectionRes = await evaluate(tab, `(async () => {
        const radComp = document.querySelector('input[name="cnm_reflection_comparison"][value="captured_core"]');
        const btnSaveRefl = document.getElementById('cnm-btn-save-reflection');
        if (!radComp || !btnSaveRefl) return { ok: false, error: 'missing_refl_elements' };
        radComp.click();
        radComp.dispatchEvent(new Event('change', { bubbles: true }));
        window.__cnmSimulateExplorationLostResponseOnce = true;
        btnSaveRefl.click();
        await new Promise(r => setTimeout(r, 700));
        const rawPending = localStorage.getItem('cnm-exp-pending:${studentId}:${lessonId}');
        const parsedPending = rawPending ? JSON.parse(rawPending) : null;
        return {
            ok: Boolean(parsedPending && parsedPending.action_id),
            pendingActionId: parsedPending ? parsedPending.action_id : null
        };
    })()`);
    assertBrowser(lostRespReflectionRes.ok, `Defect 2: Reflection committed write with lost response preserved pending action_id (${lostRespReflectionRes.pendingActionId})`);

    // Reload page to reconcile the committed reflection write without duplicate submission
    await tab.send('Page.reload');
    await new Promise(r => setTimeout(r, 1200));
    await checkPageClean(tab, 'Reflection Lost-Response Reload Reconciliation');

    const reflectionRes = await evaluate(tab, `(async () => {
        const start = Date.now();
        while (Date.now() - start < 5000) {
            const statusInd = document.getElementById('cnm-explain-status-indicator');
            const recOp = window.__cnmRecoveredExplorationOp || null;
            const statusMsg = document.getElementById('cnm-explore-status-msg')?.textContent?.trim() || '';
            if (statusInd && recOp && recOp.reconciled) {
                return {
                    ok: true,
                    completed: true,
                    recoveredActionId: recOp.action_id,
                    statusMsg,
                    editorValAfterReconcile: document.getElementById('cnm-student-explain-text')?.value || ''
                };
            }
            await new Promise(r => setTimeout(r, 150));
        }
        return { ok: false, error: 'timeout_reconciling_reflection' };
    })()`);

    assertBrowser(
        reflectionRes.ok &&
        reflectionRes.completed &&
        reflectionRes.recoveredActionId === lostRespReflectionRes.pendingActionId &&
        reflectionRes.statusMsg.includes('Recovered saved reflect submission') &&
        reflectionRes.editorValAfterReconcile === newerUnsavedDraftText,
        `Defect 2 & Repair 2: Committed reflection write with lost response reconciled on reload under identical action_id (${reflectionRes.recoveredActionId}) while preserving newer draft in editor`
    );

    // Also perform a normal direct Save Reflection click and verify the newer draft remains visible in the editor with unsaved indicator and separate from the server's submitted explanation
    const directReflectionSaveAudit = await evaluate(tab, `(async () => {
        const radComp = document.querySelector('input[name="cnm_reflection_comparison"][value="captured_core"]');
        const btnSaveRefl = document.getElementById('cnm-btn-save-reflection');
        if (radComp) {
            radComp.click();
            radComp.dispatchEvent(new Event('change', { bubbles: true }));
        }
        btnSaveRefl.click();
        await new Promise(r => setTimeout(r, 600));
        const html = document.documentElement.innerHTML;
        const m = html.match(/var nonce = '([^']+)'/);
        const nonce = m ? m[1] : '';
        const srvRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lessonId}/exploration', {
            method: 'GET',
            headers: { 'X-WP-Nonce': nonce }
        });
        const srvData = await srvRes.json();
        const textarea = document.getElementById('cnm-student-explain-text');
        const draftInd = document.getElementById('cnm-explain-unsaved-draft-indicator');
        return {
            editorValue: textarea ? textarea.value : '',
            draftIndVisible: draftInd ? window.getComputedStyle(draftInd).display !== 'none' : false,
            serverExplanation: srvData?.state?.student_explanation || '',
            serverComparison: srvData?.state?.comparison_choice || '',
            serverCompleted: Boolean(srvData?.state?.is_completed)
        };
    })()`);

    assertBrowser(
        directReflectionSaveAudit.editorValue === newerUnsavedDraftText &&
        directReflectionSaveAudit.draftIndVisible &&
        directReflectionSaveAudit.serverExplanation === explainTextSample &&
        directReflectionSaveAudit.serverComparison === 'captured_core' &&
        directReflectionSaveAudit.serverCompleted,
        'Repair 2: Saving reflection keeps newer unsaved draft visible in editor with unsaved indicator and separate from authoritative submitted explanation on server'
    );
    await scrollAndCapture(tab, '#cnm-authored-key-points-box', '09_reflection_completed_desktop.png');

    // Capture Mobile (390x844) Comparison & Reflection state
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 250));
    const mobileComparisonAudit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        return { noOverflow: scrollW <= clientW + 2 };
    })()`);
    assertBrowser(mobileComparisonAudit.noOverflow, 'Mobile (390x844) Comparison & Reflection state has zero horizontal overflow');
    await scrollAndCapture(tab, '#cnm-authored-key-points-box', '16_comparison_reflection_mobile.png');

    // Switch to Compact Mobile (320px) and verify reflow + keyboard operability
    console.log('\n--- 7. Compact Viewport (320px) Reflow Verification ---');
    await setViewport(tab, 320, 700, true);
    await new Promise(r => setTimeout(r, 250));
    const compactRes = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        return {
            scrollW,
            clientW,
            hasOverflow: scrollW > clientW + 4
        };
    })()`);
    assertBrowser(!compactRes.hasOverflow, `Compact 320px viewport reflows cleanly without horizontal overflow (scrollW=${compactRes.scrollW}, clientW=${compactRes.clientW})`);
    await scrollAndCapture(tab, '#pane-explore', '14_predict_explore_320px.png');

    // Restore Desktop (1440x900) and click Return to Lesson Playback
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 250));

    const returnPlaybackRes = await evaluate(tab, `(async () => {
        const btnReturn = document.getElementById('cnm-btn-explore-return-playback');
        const video = document.getElementById('cnm-lms-video-element');
        if (!btnReturn) return { ok: false, error: 'missing_btn_return' };
        btnReturn.click();
        await new Promise(r => setTimeout(r, 500));
        const paneKeyIdea = document.getElementById('pane-key-idea');
        const activeId = document.activeElement ? document.activeElement.id : '';
        return {
            ok: true,
            keyIdeaVisible: paneKeyIdea ? window.getComputedStyle(paneKeyIdea).display !== 'none' : false,
            videoPaused: video ? video.paused : false,
            currentTime: video ? Math.round(video.currentTime) : -1,
            activeElementId: activeId
        };
    })()`);

    assertBrowser(returnPlaybackRes.ok && returnPlaybackRes.keyIdeaVisible, 'Returned to lesson playback (Key Idea tab) from exploration');
    assertBrowser(returnPlaybackRes.videoPaused && returnPlaybackRes.currentTime === 24, `Video stays paused at preserved position 24s (actual: ${returnPlaybackRes.currentTime}s)`);
    assertBrowser(
        returnPlaybackRes.activeElementId === 'cnm-btn-toggle-play' || returnPlaybackRes.activeElementId === 'tab-key-idea',
        `Focus restored to visible playback control (#${returnPlaybackRes.activeElementId}) on exploration return`
    );

    await scrollAndCapture(tab, '#cnm-player-primary-col', '10_return_to_playback_paused_desktop.png');

    // =========================================================================
    // 8. CHAPTER OUTLINE CHECK CARD END-TO-END (REPAIR B.4)
    // =========================================================================
    console.log('\n--- 8. Chapter Outline Understanding Check End-to-End Verification ---');
    const outlineUrl = `${siteUrl}/dashboard/courses/${courseId}`;
    await navigateAndWait(tab, outlineUrl);
    await checkPageClean(tab, 'Course Outline Before Chapter Check');

    const outlinePreAudit = await evaluate(tab, `(() => {
        const boxes = Array.from(document.querySelectorAll('.cnm-chapter-check-box'));
        return boxes.map(box => {
            const btn = box.querySelector('a.btn.cnm-chapter-check-action, a.btn.cnm-chapter-check-link');
            const chBody = box.closest('.cnm-chapter-body');
            return {
                status: box.getAttribute('data-chapter-check-status'),
                text: box.textContent.replace(/\\s+/g, ' ').trim(),
                chapterBodyText: chBody ? chBody.textContent.replace(/\\s+/g, ' ').trim() : '',
                hasBtn: Boolean(btn),
                btnHref: btn ? btn.getAttribute('href') : null,
                btnText: btn ? btn.textContent.trim() : null
            };
        });
    })()`);

    assertBrowser(outlinePreAudit.length === 2, `Course Outline rendered 2 chapter check boxes (found ${outlinePreAudit.length})`);
    assertBrowser(
        (outlinePreAudit[0].status === 'ok' || outlinePreAudit[0].status === 'ready') && outlinePreAudit[0].hasBtn && outlinePreAudit[0].btnHref.includes('tab=checkpoint&scope=chapter'),
        `Chapter 1 displays ready chapter check with canonical link (${outlinePreAudit[0].btnHref})`
    );
    assertBrowser(
        !outlinePreAudit[0].text.includes('Confirmed chapter check result') &&
        outlinePreAudit[0].btnText.includes('Start chapter check') &&
        outlinePreAudit[0].chapterBodyText.includes('First-attempt checks: 2 of 2 correct'),
        'Chapter 1 keeps chapter check status separate from lesson concept-check results (lesson 2/2 correct did not mark chapter check completed)'
    );
    assertBrowser(
        outlinePreAudit[1].status === 'in_preparation' && !outlinePreAudit[1].hasBtn && outlinePreAudit[1].text.includes('In preparation'),
        'Chapter 2 without a published chapter check displays "In preparation" without a start action'
    );

    // Click Chapter 1's "Start chapter check" link and complete the chapter check end-to-end
    const chCheckHref = outlinePreAudit[0].btnHref.startsWith('http')
        ? outlinePreAudit[0].btnHref
        : `${siteUrl}${outlinePreAudit[0].btnHref}`;
    await navigateAndWait(tab, chCheckHref);
    await checkPageClean(tab, 'Chapter Check Player Page');

    const submitChapterCheckRes = await evaluate(tab, `(async () => {
        const q1Box = document.querySelectorAll('.cnm-quiz-question-box')[0];
        const radB = q1Box ? q1Box.querySelector('input[type="radio"][value="B"]') : null;
        if (!radB) return { ok: false, error: 'no_chapter_q1_B' };
        radB.click();
        radB.dispatchEvent(new Event('change', { bubbles: true }));
        const submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
        submitBtn.click();
        const start = Date.now();
        while (Date.now() - start < 8000) {
            const resultsPanel = document.getElementById('cnm-checkpoint-results-panel');
            if (resultsPanel && window.getComputedStyle(resultsPanel).display !== 'none') {
                return {
                    ok: true,
                    score: document.getElementById('cnm-result-score-percent')?.textContent?.trim()
                };
            }
            await new Promise(r => setTimeout(r, 150));
        }
        return { ok: false, error: 'timeout_chapter_check_submit' };
    })()`);

    assertBrowser(submitChapterCheckRes.ok && (submitChapterCheckRes.score === '100' || submitChapterCheckRes.score === '100.00'), 'Submitted Chapter 1 Understanding Check end-to-end (score 100%)');

    // Return to Course Outline and verify Chapter 1 shows Confirmed chapter check result separately from lesson results
    await navigateAndWait(tab, outlineUrl);
    await checkPageClean(tab, 'Course Outline After Chapter Check');

    const outlinePostAudit = await evaluate(tab, `(() => {
        const boxes = Array.from(document.querySelectorAll('.cnm-chapter-check-box'));
        return boxes.map(box => {
            const btn = box.querySelector('a.btn.cnm-chapter-check-action, a.btn.cnm-chapter-check-link');
            const chBody = box.closest('.cnm-chapter-body');
            return {
                status: box.getAttribute('data-chapter-check-status'),
                text: box.textContent.replace(/\\s+/g, ' ').trim(),
                chapterBodyText: chBody ? chBody.textContent.replace(/\\s+/g, ' ').trim() : '',
                hasBtn: Boolean(btn),
                btnText: btn ? btn.textContent.trim() : null
            };
        });
    })()`);

    assertBrowser(
        outlinePostAudit[0].text.includes('Confirmed chapter check result: 1 of 1 correct on first attempt') &&
        outlinePostAudit[0].chapterBodyText.includes('First-attempt checks: 2 of 2 correct') &&
        outlinePostAudit[0].btnText.includes('Review chapter check'),
        'Course Outline displays confirmed Chapter 1 check result (1 of 1 correct) separately from lesson checks (2 of 2 correct) and updates action to "Review chapter check"'
    );
    assertBrowser(
        outlinePostAudit[1].status === 'in_preparation' && !outlinePostAudit[1].hasBtn,
        'Chapter 2 remains "In preparation" with no start action'
    );

    await scrollAndCapture(tab, '.cnm-chapter-check-box', '11_chapter_check_outline_desktop.png');

    // Also copy 14_predict_step_mobile.png -> 12_predict_explore_mobile.png so both legacy and expanded screenshot names exist
    try {
        const srcMob = path.join(evidenceDir, '14_predict_step_mobile.png');
        if (fs.existsSync(srcMob)) {
            fs.copyFileSync(srcMob, path.join(evidenceDir, '12_predict_explore_mobile.png'));
            fs.copyFileSync(srcMob, path.join(artifactDir, '12_predict_explore_mobile.png'));
        }
    } catch (e) {}

    console.log(`\n====================================================================`);
    console.log(`  HEADLESS CHROME SLICE 4 BROWSER VERIFICATION COMPLETE: ${passCount} assertions passed`);
    console.log(`====================================================================\n`);

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL Slice 4 Browser Test Exception:', err);
    process.exit(1);
});
