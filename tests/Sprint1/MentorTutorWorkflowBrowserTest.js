const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let unassignedStudentCookie = '';
    let assignedStudentCookie = '';
    let assignedMentorCookie = '';
    let unassignedMentorCookie = '';
    let linkedParentCookie = '';
    let assignedStudentId = '';
    let mentorDisplayName = '';
    let doubtTitle = '';
    let suffix = '';
    let evidenceDir = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--unassigned-student-cookie') unassignedStudentCookie = args[++i];
        if (args[i] === '--assigned-student-cookie') assignedStudentCookie = args[++i];
        if (args[i] === '--assigned-mentor-cookie') assignedMentorCookie = args[++i];
        if (args[i] === '--unassigned-mentor-cookie') unassignedMentorCookie = args[++i];
        if (args[i] === '--linked-parent-cookie') linkedParentCookie = args[++i];
        if (args[i] === '--assigned-student-id') assignedStudentId = args[++i];
        if (args[i] === '--mentor-display-name') mentorDisplayName = args[++i];
        if (args[i] === '--doubt-title') doubtTitle = args[++i];
        if (args[i] === '--suffix') suffix = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (evidenceDir && !fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (artifactDir && !fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_mentor_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9238;

    console.log(JSON.stringify({
        step: 'init_mentor_browser_journey',
        siteUrl,
        assignedStudentId,
        mentorDisplayName,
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
        console.error('FATAL: Inner journey deadline (240s) exceeded in MentorTutorWorkflowBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 240000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    // Wait for CDP endpoint readiness with bounded retry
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
            const rUrl = msg.params.response.url;
            if (rUrl.includes('/wp-json/cnm-dashboard/')) {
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

    async function setCookie(cookieStr) {
        await send('Page.navigate', { url: 'about:blank' });
        await waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank session switch');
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

    async function captureScreenshot(filename) {
        try {
            const shot = await send('Page.captureScreenshot', { format: 'png' }, 10000);
            const buf = Buffer.from(shot.data, 'base64');
            if (evidenceDir) fs.writeFileSync(path.join(evidenceDir, filename), buf);
            if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
            console.log(`  [SCREENSHOT] ${filename} (${buf.length} bytes)`);
        } catch (e) {
            console.error(`  [SCREENSHOT_WARN] Could not save ${filename}: ${e.message}`);
        }
    }

    async function waitForCondition(expr, timeoutMs = 15000, desc = '') {
        const start = Date.now();
        const label = desc || currentStep;
        while (Date.now() - start < timeoutMs) {
            try {
                const val = await evalScript(expr);
                if (val) return val;
            } catch (e) {
                // Execution context may be navigating/reloading
            }
            await new Promise(r => setTimeout(r, 150));
        }
        let curUrl = 'unknown';
        try { curUrl = await evalScript('window.location.href'); } catch (e) {}
        console.error(`[TIMEOUT DIAGNOSTIC] step="${label}" | url="${curUrl}" | expr=${expr}`);
        await captureScreenshot('mentoring_timeout_diagnostic.png');
        throw new Error(`Timeout (${timeoutMs}ms) waiting for "${label}" at ${curUrl}`);
    }

    async function navigateTo(url, readyExpr, desc = '') {
        await evalScript('window.__cnmUnloadingDoc = 1').catch(() => {});
        await send('Page.navigate', { url });
        await waitForCondition(
            `window.__cnmUnloadingDoc !== 1 && document.readyState === "complete" && (${readyExpr})`,
            20000,
            desc || `navigate ${url}`
        );
    }

    async function reloadAndWait(readyExpr, desc = 'page reload') {
        await evalScript('window.__cnmUnloadingDoc = 1; window.location.reload();');
        await waitForCondition(
            `window.__cnmUnloadingDoc !== 1 && document.readyState === "complete" && (${readyExpr})`,
            20000,
            desc
        );
    }

    async function setViewport(width, height, isMobile = false) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: isMobile ? 2 : 1,
            mobile: isMobile
        });
        await new Promise(r => setTimeout(r, 200));
    }

    async function openStudentReviewTab() {
        await evalScript('document.querySelector(\'button[data-refocus-tab="review"]\').click()');
        await waitForCondition(
            'window.getComputedStyle(document.getElementById("cnm-tab-pane-review")).display === "block"',
            10000,
            'Weekly Review tab visible'
        );
    }

    try {
        await setViewport(1440, 900, false);

        // =====================================================================
        // PART 1: UNASSIGNED STUDENT — Honest Missing-Assignment Handling
        // =====================================================================
        logStep('Part 1: Unassigned student sees honest missing-assignment state & private draft persistence');
        await setCookie(unassignedStudentCookie);
        await navigateTo(`${siteUrl}/dashboard#plan`, '!!document.getElementById("cnm-refocus-hub")', 'Unassigned student #plan');
        await openStudentReviewTab();

        const unassignedDom = await evalScript(`({
            mentorHeading: (document.getElementById("cnm-assigned-mentor-name") || {}).textContent?.trim() || "",
            hasNoMentorNotice: !!document.getElementById("cnm-no-mentor-notice"),
            hasShareBtn: !!document.getElementById("cnm-btn-share-with-mentor"),
            statusAttr: (document.getElementById("cnm-review-status-badge") || {}).getAttribute("data-review-status"),
            badgeText: (document.getElementById("cnm-review-status-badge") || {}).textContent?.trim() || ""
        })`);
        assert(unassignedDom.mentorHeading === 'No Mentor Assigned Yet', 'Unassigned student sees "No Mentor Assigned Yet"');
        assert(unassignedDom.hasNoMentorNotice === true, 'Honest missing-mentor explanation is rendered');
        assert(unassignedDom.hasShareBtn === false, 'Share button is absent when no mentor is assigned');
        assert(unassignedDom.statusAttr === 'draft' && /Draft \(Saved to your workspace\)/.test(unassignedDom.badgeText), 'Unassigned student starts in honest Draft state');

        await evalScript(`
            window.__cnmUnloadingDoc = 1;
            document.getElementById("cnm-review-worked").value = "Unassigned private draft ${suffix}";
            document.getElementById("cnm-btn-save-review-draft").click();
        `);
        await waitForCondition(
            'window.__cnmUnloadingDoc !== 1 && document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")',
            20000,
            'Unassigned draft save reload'
        );
        await openStudentReviewTab();
        const unassignedAfterReload = await evalScript(`({
            worked: document.getElementById("cnm-review-worked").value,
            statusAttr: document.getElementById("cnm-review-status-badge").getAttribute("data-review-status")
        })`);
        assert(unassignedAfterReload.worked === `Unassigned private draft ${suffix}`, 'Unassigned student draft preserved across reload');
        assert(unassignedAfterReload.statusAttr === 'draft', 'Unassigned student status remains honest Draft after reload');

        // =====================================================================
        // PART 2: ASSIGNED STUDENT PRIVATE DRAFT -> MENTOR SEES NO SHARED REVIEW
        // =====================================================================
        logStep('Part 2: Assigned student saves private draft; assigned mentor cannot see unshared draft');
        const v1Worked = `Browser V1 Morning Physics Worked ${suffix}`;
        const v1Obstacle = `Browser V1 Rotational Slipping Confusion ${suffix}`;
        const v1Adj = `Browser V1 Draw FBD Before Torque Equations ${suffix}`;
        const v1Question = `Browser V1 Should I drill instantaneous axis problems next? (${suffix})`;

        await setCookie(assignedStudentCookie);
        await navigateTo(`${siteUrl}/dashboard#plan`, '!!document.getElementById("cnm-refocus-hub")', 'Assigned student #plan');
        await openStudentReviewTab();

        const assignedInitial = await evalScript(`({
            mentorHeading: (document.getElementById("cnm-assigned-mentor-name") || {}).textContent?.trim() || "",
            hasShareBtn: !!document.getElementById("cnm-btn-share-with-mentor"),
            statusAttr: document.getElementById("cnm-review-status-badge").getAttribute("data-review-status")
        })`);
        assert(assignedInitial.mentorHeading === mentorDisplayName, `Assigned mentor "${mentorDisplayName}" displayed in student workspace`);
        assert(assignedInitial.hasShareBtn === true, 'Deliberate Share button rendered for assigned student');
        assert(assignedInitial.statusAttr === 'draft', 'Assigned student starts in Draft state before deliberate share');

        await evalScript(`
            window.__cnmUnloadingDoc = 1;
            document.getElementById("cnm-review-worked").value = ${JSON.stringify(v1Worked)};
            document.getElementById("cnm-review-obstacles").value = ${JSON.stringify(v1Obstacle)};
            document.getElementById("cnm-review-adj-0").value = ${JSON.stringify(v1Adj)};
            document.getElementById("cnm-review-mentor-q").value = ${JSON.stringify(v1Question)};
            document.getElementById("cnm-btn-save-review-draft").click();
        `);
        await waitForCondition(
            'window.__cnmUnloadingDoc !== 1 && document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")',
            20000,
            'Assigned student private draft save reload'
        );
        await openStudentReviewTab();
        const afterPrivateDraft = await evalScript(`({
            worked: document.getElementById("cnm-review-worked").value,
            statusAttr: document.getElementById("cnm-review-status-badge").getAttribute("data-review-status")
        })`);
        assert(afterPrivateDraft.worked === v1Worked && afterPrivateDraft.statusAttr === 'draft', 'Save Review Draft keeps review private (status=draft)');

        // Switch to assigned mentor and verify private draft is NOT exposed
        await setCookie(assignedMentorCookie);
        await navigateTo(
            `${siteUrl}/admin/mentoring`,
            '!!document.getElementById("cnm-mentoring-workspace") && !!document.getElementById("mentor-no-shared-review-notice")',
            'Assigned mentor workspace before share'
        );
        const mentorBeforeShare = await evalScript(`({
            badgeText: document.getElementById("shared-review-badge").textContent.trim(),
            formDisplay: window.getComputedStyle(document.getElementById("mentor-feedback-form")).display,
            pageText: document.body.innerText
        })`);
        assert(mentorBeforeShare.badgeText === 'No Shared Review', 'Assigned mentor sees "No Shared Review" while student only saved a draft');
        assert(mentorBeforeShare.formDisplay === 'none', 'Mentor feedback form is gated until student deliberately shares');
        assert(!mentorBeforeShare.pageText.includes(v1Worked) && !mentorBeforeShare.pageText.includes(v1Question), 'Zero private draft text leaked into mentor console');

        // =====================================================================
        // PART 3: DELIBERATE SHARE WITH FAILED-SAVE RETRY, RELOAD & LATER DRAFT EDIT
        // =====================================================================
        logStep('Part 3: Student deliberate share -> failed-save retry (preserving action_id & payload) -> reload -> later draft edit immutability');
        await setCookie(assignedStudentCookie);
        await navigateTo(`${siteUrl}/dashboard#plan`, '!!document.getElementById("cnm-refocus-hub")', 'Assigned student #plan for share');
        await openStudentReviewTab();

        // Intercept 1st share POST to simulate transient network failure
        await evalScript(`
            window.__capturedShareBodies = [];
            window.__failNextShare = true;
            const origFetch = window.fetch.bind(window);
            window.fetch = function(url, opts) {
                if (typeof url === "string" && url.includes("/mentoring/reviews/share")) {
                    window.__capturedShareBodies.push(JSON.parse(opts.body));
                    if (window.__failNextShare) {
                        window.__failNextShare = false;
                        return Promise.reject(new Error("Simulated transient network failure"));
                    }
                }
                return origFetch(url, opts);
            };
            document.getElementById("cnm-btn-share-with-mentor").click();
        `);

        await waitForCondition(
            'document.getElementById("cnm-review-share-error").style.display === "block" && !document.getElementById("cnm-btn-share-with-mentor").disabled',
            10000,
            'Share network failure surfaced honestly'
        );
        const failedShareState = await evalScript(`({
            statusAttr: document.getElementById("cnm-review-status-badge").getAttribute("data-review-status"),
            badgeText: document.getElementById("cnm-review-status-badge").textContent.trim(),
            btnText: document.getElementById("cnm-btn-share-with-mentor").textContent.trim(),
            inputReadOnly: document.getElementById("cnm-review-worked").readOnly
        })`);
        assert(failedShareState.statusAttr === 'draft', 'Status badge does NOT claim Shared when request fails');
        assert(failedShareState.btnText.includes('Retry Sharing Review'), 'Button switches to Retry Sharing Review');
        assert(failedShareState.inputReadOnly === true, 'Inputs lock during unresolved retry to protect payload integrity');

        // Attempt DOM value tampering during locked retry, then click retry
        await evalScript(`
            document.getElementById("cnm-review-worked").value = "DOM_TAMPER_ATTEMPT_DURING_RETRY";
            document.getElementById("cnm-btn-share-with-mentor").click();
        `);

        await waitForCondition(
            'document.getElementById("cnm-review-status-badge").getAttribute("data-review-status") === "shared"',
            15000,
            'Share retry succeeds and confirms mentor retrievability'
        );

        const shareRetryProof = await evalScript(`({
            reqs: window.__capturedShareBodies,
            badgeText: document.getElementById("cnm-review-status-badge").textContent.trim(),
            inputReadOnly: document.getElementById("cnm-review-worked").readOnly
        })`);
        assert(shareRetryProof.reqs.length === 2, 'Exactly 2 share requests captured (initial failure + retry)');
        assert(shareRetryProof.reqs[0].action_id === shareRetryProof.reqs[1].action_id, 'Retry preserved exact original action_id');
        assert(shareRetryProof.reqs[0].what_worked === v1Worked && shareRetryProof.reqs[1].what_worked === v1Worked, 'Retry preserved exact original payload despite DOM mutation attempt');
        assert(shareRetryProof.badgeText.includes('Shared') && shareRetryProof.badgeText.includes('Version #1') && shareRetryProof.badgeText.includes(mentorDisplayName), 'Badge transitions to Shared Version #1 only after mentor retrievability confirmation');
        assert(shareRetryProof.inputReadOnly === false, 'Inputs unlock after confirmed share');

        // Reload page and confirm Shared Version #1 persists
        await reloadAndWait('!!document.getElementById("cnm-refocus-hub")', 'Student reload after share');
        await openStudentReviewTab();
        const persistedShareBadge = await evalScript('document.getElementById("cnm-review-status-badge").textContent.trim()');
        assert(persistedShareBadge.includes('Shared') && persistedShareBadge.includes('Version #1'), 'Shared Version #1 badge persists across browser reload');

        await captureScreenshot('mentoring_student_shared_desktop.png');
        await setViewport(390, 844, true);
        const studentMobileNoOverflow = await evalScript('document.documentElement.scrollWidth <= window.innerWidth + 2');
        assert(studentMobileNoOverflow === true, 'Student Weekly Review mentoring UI has zero horizontal overflow on 390x844 mobile');
        await captureScreenshot('mentoring_student_shared_mobile.png');
        await setViewport(1440, 900, false);

        // Edit private draft LATER without re-sharing
        const laterPrivateDraft = `LATER_UNSHARED_DRAFT_EDIT_${suffix}`;
        await evalScript(`
            window.__cnmUnloadingDoc = 1;
            document.getElementById("cnm-review-worked").value = ${JSON.stringify(laterPrivateDraft)};
            document.getElementById("cnm-btn-save-review-draft").click();
        `);
        await waitForCondition(
            'window.__cnmUnloadingDoc !== 1 && document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")',
            20000,
            'Later private draft edit save reload'
        );
        await openStudentReviewTab();
        const unsharedChangeUi = await evalScript(`({
            worked: document.getElementById("cnm-review-worked").value,
            unsharedBadgeVisible: window.getComputedStyle(document.getElementById("cnm-review-unshared-changes-badge")).display !== "none",
            unsharedBadgeText: document.getElementById("cnm-review-unshared-changes-badge").textContent.trim()
        })`);
        assert(unsharedChangeUi.worked === laterPrivateDraft, 'Later private draft edit saved in student workspace');
        assert(unsharedChangeUi.unsharedBadgeVisible && unsharedChangeUi.unsharedBadgeText.includes('earlier shared snapshot is unchanged'), 'UI explicitly informs student that earlier shared snapshot is unchanged');

        // =====================================================================
        // PART 4: BROWSER ACCESS DENIAL (UNASSIGNED MENTOR & LINKED PARENT)
        // =====================================================================
        logStep('Part 4: Access denial in browser for unassigned mentor and linked parent');
        await setCookie(unassignedMentorCookie);
        await navigateTo(`${siteUrl}/admin/mentoring`, '!!document.getElementById("cnm-mentoring-workspace")', 'Unassigned mentor console');
        await waitForCondition('document.getElementById("mentor-students-list").textContent.length > 0', 10000, 'Unassigned mentor list loaded');
        const unassignedCheck = await evalScript(`(async () => {
            const hasStudentCard = !!document.querySelector('button.student-item[data-student-id="${assignedStudentId}"]');
            const nonce = (window.CNM_MENTORING_BOOT || {}).restNonce || "";
            const res = await fetch("/wp-json/cnm-dashboard/v1/mentoring/mentor/students/${assignedStudentId}", {
                headers: { "X-WP-Nonce": nonce }
            });
            const bodyTxt = await res.text();
            return { hasStudentCard, directStatus: res.status, bodyTxt };
        })()`);
        assert(unassignedCheck.hasStudentCard === false, 'Unassigned mentor sidebar does not list Student A');
        assert(unassignedCheck.directStatus === 403 && !unassignedCheck.bodyTxt.includes(v1Worked), 'Unassigned mentor direct fetch returns 403 with zero leaked content');

        await setCookie(linkedParentCookie);
        await send('Page.navigate', { url: `${siteUrl}/admin/mentoring` });
        await waitForCondition('document.readyState === "complete" && document.body && document.body.innerText.length > 0', 15000, 'Linked parent blocked from /admin/mentoring');
        const parentPageCheck = await evalScript(`({
            hasMentorConsole: !!document.getElementById("cnm-mentoring-workspace"),
            bodyText: document.body.innerText
        })`);
        assert(parentPageCheck.hasMentorConsole === false && /Access Denied/i.test(parentPageCheck.bodyText), 'Linked parent blocked with 403 Access Denied on /admin/mentoring');

        // =====================================================================
        // PART 5: ASSIGNED MENTOR — IMMUTABLE V1 SNAPSHOT, SEPARATED EVIDENCE,
        //         CONNECTED DOUBT DESK & FEEDBACK RETRY
        // =====================================================================
        logStep('Part 5: Assigned mentor retrieves immutable v1 snapshot, separated evidence, connected Doubt Desk, and submits feedback');
        await setCookie(assignedMentorCookie);
        await navigateTo(
            `${siteUrl}/admin/mentoring`,
            '!!document.getElementById("shared-review-what-worked")',
            'Assigned mentor loads shared review v1'
        );

        const mentorView = await evalScript(`({
            whatWorked: document.getElementById("shared-review-what-worked").textContent.trim(),
            obstacles: document.getElementById("shared-review-obstacles").textContent.trim(),
            question: document.getElementById("shared-review-question").textContent.trim(),
            indSolved: document.getElementById("metric-ind-solved").textContent.trim(),
            hintAssisted: document.getElementById("metric-hint-assisted").textContent.trim(),
            solutionViewed: document.getElementById("metric-solution-viewed").textContent.trim(),
            selfReported: document.getElementById("metric-self-reported-done").textContent.trim(),
            doubtText: document.getElementById("mentor-doubts-body").innerText,
            fullText: document.body.innerText
        })`);

        assert(mentorView.whatWorked === v1Worked, 'Assigned mentor sees exact Version #1 shared reflection');
        assert(!mentorView.fullText.includes(laterPrivateDraft), 'Later unshared student draft edit did NOT silently alter shared review');
        assert(mentorView.indSolved === '1', 'Independent practice card shows 1 independently solved question');
        assert(mentorView.hintAssisted === '1' && mentorView.solutionViewed === '1', 'Assisted activity card separately reports 1 hint-assisted and 1 solution-viewed question');
        assert(mentorView.selfReported === '1 / 2', 'Self-reported planner completion card separately reports 1 / 2 tasks');
        assert(mentorView.doubtText.includes(doubtTitle) && mentorView.doubtText.includes('Video 02:25'), 'Contextual lesson doubt with Video 02:25 timestamp surfaced in mentor workspace');

        await captureScreenshot('mentoring_workspace_desktop.png');
        await setViewport(390, 844, true);
        const mentorMobileNoOverflow = await evalScript('document.documentElement.scrollWidth <= window.innerWidth + 2');
        assert(mentorMobileNoOverflow === true, 'Mentor workspace has zero horizontal overflow on 390x844 mobile');
        await captureScreenshot('mentoring_workspace_mobile.png');
        await setViewport(1440, 900, false);

        // Follow contextual doubt deep-link into existing /admin/doubts
        logStep('Part 5b: Connected Doubt Desk navigation (/admin/doubts?search=...)');
        const doubtHref = await evalScript('document.querySelector(".mentor-open-doubt-link").getAttribute("href")');
        assert(doubtHref && doubtHref.includes('/admin/doubts?search='), 'Contextual doubt links directly to existing /admin/doubts inbox');
        await navigateTo(doubtHref, '!!document.getElementById("filter-search")', 'Navigate to connected Doubt Desk');
        await waitForCondition(
            `document.body.innerText.includes(${JSON.stringify(doubtTitle)})`,
            15000,
            'Doubt Desk filters and renders connected contextual doubt'
        );
        const prefilledSearch = await evalScript('document.getElementById("filter-search").value');
        assert(prefilledSearch === doubtTitle, 'Existing Doubt Desk search box prefilled from mentoring deep-link');

        // Return to /admin/mentoring and submit feedback with failed-save retry check
        logStep('Part 5c: Mentor submits feedback + concrete next action (with failed-save retry check & reload)');
        await navigateTo(
            `${siteUrl}/admin/mentoring`,
            '!!document.getElementById("shared-review-what-worked")',
            'Return to /admin/mentoring'
        );

        const mentorFeedbackText = `Browser Mentor Strategy Feedback ${suffix}: Great morning focus. Since Q2/Q3 needed hints and solutions, complete 1 unaided torque set before moving on.`;
        const suggestedActionTitle = `Unaided Rotational Torque Set ${suffix}`;
        const suggestedActionCriterion = `Done means 4 rotational torque questions solved independently without opening hints or solutions (${suffix}).`;

        await evalScript(`
            window.__capturedFbBodies = [];
            window.__failNextFb = true;
            const origFetchFb = window.fetch.bind(window);
            window.fetch = function(url, opts) {
                if (typeof url === "string" && url.includes("/mentoring/mentor/reviews/") && url.includes("/feedback")) {
                    window.__capturedFbBodies.push(JSON.parse(opts.body));
                    if (window.__failNextFb) {
                        window.__failNextFb = false;
                        return Promise.reject(new Error("Simulated feedback network drop"));
                    }
                }
                return origFetchFb(url, opts);
            };
            document.getElementById("mentor-fb-text").value = ${JSON.stringify(mentorFeedbackText)};
            document.getElementById("mentor-action-title").value = ${JSON.stringify(suggestedActionTitle)};
            document.getElementById("mentor-action-subject").value = "Physics";
            document.getElementById("mentor-action-type").value = "Practice";
            document.getElementById("mentor-action-duration").value = "40";
            document.getElementById("mentor-action-criterion").value = ${JSON.stringify(suggestedActionCriterion)};
            document.getElementById("btn-submit-mentor-feedback").click();
        `);

        await waitForCondition(
            '!document.getElementById("btn-submit-mentor-feedback").disabled && document.getElementById("btn-submit-mentor-feedback").textContent.includes("Retry Sending Feedback")',
            10000,
            'Mentor feedback failure locks form for retry'
        );
        await evalScript(`
            document.getElementById("mentor-fb-text").value = "TAMPERED_DURING_MENTOR_RETRY";
            document.getElementById("btn-submit-mentor-feedback").click();
        `);

        await waitForCondition(
            'document.querySelectorAll(".mentor-sent-feedback-card").length === 1',
            15000,
            'Mentor feedback retry succeeds and renders sent feedback card'
        );
        const fbRetryCheck = await evalScript('window.__capturedFbBodies');
        assert(fbRetryCheck.length === 2, 'Captured 2 mentor feedback requests (initial drop + retry)');
        assert(fbRetryCheck[0].action_id === fbRetryCheck[1].action_id && fbRetryCheck[1].feedback_text === mentorFeedbackText, 'Mentor feedback retry preserved original action_id and payload');

        await reloadAndWait('document.querySelectorAll(".mentor-sent-feedback-card").length === 1', 'Mentor reload preserves sent feedback');

        // =====================================================================
        // PART 6: STUDENT READS FEEDBACK & SCHEDULES ACTION WITHOUT DUPLICATES
        // =====================================================================
        logStep('Part 6: Student reads mentor feedback & deliberately adds action to canonical planner without duplicates');
        await setCookie(assignedStudentCookie);
        await navigateTo(`${siteUrl}/dashboard#plan`, '!!document.getElementById("cnm-refocus-hub")', 'Student loads #plan with mentor feedback');
        await openStudentReviewTab();

        const studentFbDom = await evalScript(`({
            cardVisible: window.getComputedStyle(document.getElementById("cnm-mentor-feedback-card")).display !== "none",
            fbBody: (document.querySelector(".cnm-mentor-feedback-body") || {}).textContent?.trim() || "",
            actionTitle: (document.querySelector(".cnm-mentor-action-title") || {}).textContent?.trim() || "",
            criterionText: (document.querySelector(".cnm-mentor-action-criterion") || {}).textContent?.trim() || "",
            btnAddedAttr: (document.querySelector(".cnm-btn-add-mentor-suggestion") || {}).getAttribute("data-added")
        })`);
        assert(studentFbDom.cardVisible === true, 'Mentor Feedback & Next Action card visible in student Weekly Review');
        assert(studentFbDom.fbBody === mentorFeedbackText, 'Student reads exact mentor strategy feedback');
        assert(studentFbDom.actionTitle === suggestedActionTitle && studentFbDom.criterionText.includes(suggestedActionCriterion), 'Student sees concrete suggested action and "Done means..." criterion');
        assert(studentFbDom.btnAddedAttr === '0', 'Action is not automatically added before student deliberate click');

        // Simulate 1st-attempt network drop on add-to-plan, then retry (triggers page reload on 200)
        await evalScript(`
            window.__capturedAddBodies = [];
            window.__failNextAdd = true;
            const origFetchAdd = window.fetch.bind(window);
            window.fetch = function(url, opts) {
                if (typeof url === "string" && url.includes("/mentoring/suggestions/") && url.includes("/add-to-plan")) {
                    const parsed = JSON.parse(opts.body);
                    window.__capturedAddBodies.push(parsed);
                    try { sessionStorage.setItem("__mtw_add_reqs", JSON.stringify(window.__capturedAddBodies)); } catch (e) {}
                    if (window.__failNextAdd) {
                        window.__failNextAdd = false;
                        return Promise.reject(new Error("Simulated add-to-plan network drop"));
                    }
                    window.__cnmUnloadingDoc = 1;
                }
                return origFetchAdd(url, opts);
            };
            document.querySelector(".cnm-btn-add-mentor-suggestion").click();
        `);

        await waitForCondition(
            '!document.querySelector(".cnm-btn-add-mentor-suggestion").disabled && document.querySelector(".cnm-btn-add-mentor-suggestion").textContent.includes("Retry Adding to Plan")',
            10000,
            'Add-to-plan failure offers safe retry'
        );

        await evalScript('document.querySelector(".cnm-btn-add-mentor-suggestion").click()');
        await waitForCondition(
            'window.__cnmUnloadingDoc !== 1 && document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")',
            20000,
            'Add-to-plan retry succeeds and reloads canonical planner'
        );
        await openStudentReviewTab();

        const afterAddState = await evalScript(`({
            reqs: JSON.parse(sessionStorage.getItem("__mtw_add_reqs") || "[]"),
            btnDisabled: document.querySelector(".cnm-btn-add-mentor-suggestion").disabled,
            btnAdded: document.querySelector(".cnm-btn-add-mentor-suggestion").getAttribute("data-added"),
            btnText: document.querySelector(".cnm-btn-add-mentor-suggestion").textContent.trim()
        })`);
        assert(afterAddState.reqs.length === 2 && afterAddState.reqs[0].action_id === afterAddState.reqs[1].action_id, 'Add-to-plan retry preserved exact original action_id');
        assert(afterAddState.btnDisabled === true && afterAddState.btnAdded === '1' && afterAddState.btnText.includes('Added to Planner'), 'Button reflects Added to Planner state after reload');

        await captureScreenshot('mentoring_student_feedback_planned_desktop.png');

        // Switch to Today tab and Weekly Plan tab -> assert zero duplicate tasks
        await evalScript('document.querySelector(\'button[data-refocus-tab="today"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-today")).display === "block"', 10000, 'Switch to Today tab');
        const todayOccurrences = await evalScript(`
            Array.from(document.querySelectorAll("#cnm-tab-pane-today .cnm-today-task-card, #cnm-tab-pane-today .card"))
                .filter(el => el.innerText.includes(${JSON.stringify(suggestedActionTitle)})).length
        `);
        // Count exact matching task titles inside Today pane
        const exactTodayTitleMatches = await evalScript(`
            (document.getElementById("cnm-tab-pane-today").innerText.split(${JSON.stringify(suggestedActionTitle)}).length - 1)
        `);
        assert(exactTodayTitleMatches === 1, `Today tab displays suggested action exactly once (occurrences=${exactTodayTitleMatches}, cards=${todayOccurrences})`);

        await evalScript('document.querySelector(\'button[data-refocus-tab="week"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-week")).display === "block"', 10000, 'Switch to Weekly Plan tab');
        const exactWeekTitleMatches = await evalScript(`
            (document.getElementById("cnm-tab-pane-week").innerText.split(${JSON.stringify(suggestedActionTitle)}).length - 1)
        `);
        assert(exactWeekTitleMatches === 1, `Weekly Plan tab displays suggested action exactly once (occurrences=${exactWeekTitleMatches})`);

        assert(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire journey (count=${jsErrors.length})`);

        console.log('\n====================================================================');
        console.log('  ALL MENTOR / TUTOR BROWSER JOURNEY ASSERTIONS PASSED CLEANLY');
        console.log('====================================================================');
        ws.close();
        cleanup();
        process.exit(0);
    } catch (err) {
        console.error('\n[BROWSER_JOURNEY_FAILURE]', err && err.stack ? err.stack : err);
        await captureScreenshot('mentoring_failure_state.png');
        try { ws.close(); } catch (e) {}
        cleanup();
        process.exit(1);
    }
}

main().catch((err) => {
    console.error('[FATAL_UNHANDLED]', err);
    process.exit(1);
});
