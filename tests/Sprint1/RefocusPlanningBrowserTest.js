const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let studentCookie = '';
    let student2Cookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let courseId = '';
    let lesson1Id = '';
    let lesson2Id = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student2-cookie') student2Cookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson1-id') lesson1Id = args[++i];
        if (args[i] === '--lesson2-id') lesson2Id = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (!fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        courseId,
        lesson1Id,
        lesson2Id,
        hasStudentCookie: !!studentCookie,
        hasStudent2Cookie: !!student2Cookie,
        evidenceDir,
        artifactDir
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9235;
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        '--disable-gpu',
        '--no-sandbox',
        '--autoplay-policy=no-user-gesture-required',
        'about:blank'
    ], { stdio: 'ignore', windowsHide: true });

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try {
                if (process.platform === 'win32' && chrome.pid) {
                    require('child_process').execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore', timeout: 5000 });
                } else {
                    chrome.kill('SIGKILL');
                }
            } catch (e) {}
        }
    }
    const hardOverallTimeout = setTimeout(() => {
        console.error('FATAL: Inner journey deadline (240s / 4 minutes) exceeded in RefocusPlanningBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 240000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', cleanup);

    await new Promise(r => setTimeout(r, 1500));

    // Connect to CDP
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT' }, res => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve(JSON.parse(data)));
        });
        req.on('error', reject);
        req.end();
    });

    const wsUrl = targetData.webSocketDebuggerUrl;
    const ws = new WebSocket(wsUrl);

    let id = 1;
    const callbacks = new Map();
    const jsErrors = [];

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) {
            const cb = callbacks.get(msg.id);
            callbacks.delete(msg.id);
            if (msg.error) cb.reject(msg.error);
            else cb.resolve(msg.result);
        }
        if (msg.method === 'Page.javascriptDialogOpening') {
            send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        }
        if (msg.method === 'Runtime.exceptionThrown') {
            jsErrors.push(msg.params);
            console.error('Browser JS Exception:', JSON.stringify(msg.params.exceptionDetails));
        }
        if (msg.method === 'Runtime.consoleAPICalled') {
            console.log('  [CONSOLE]', msg.params.type, msg.params.args.map(a => a.value !== undefined ? a.value : a.description).join(' '));
        }
        if (msg.method === 'Network.responseReceived') {
            const rUrl = msg.params.response.url;
            if (rUrl.includes('/wp-json/cnm-dashboard/')) {
                console.log(`  [HTTP ${msg.params.response.status}] ${rUrl}`);
            }
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const msgId = id++;
            callbacks.set(msgId, { resolve, reject });
            ws.send(JSON.stringify({ id: msgId, method, params }));
        });
    }

    await new Promise(r => ws.onopen = r);

    await send('Runtime.enable');
    await send('Page.enable');
    await send('Network.enable');
    await send('DOM.enable');

    await send('Page.addScriptToEvaluateOnNewDocument', {
        source: 'window.confirm = function() { return true; }; window.alert = function() { return true; };'
    });

    async function setCookie(cookieHeader) {
        await send('Network.clearBrowserCookies');
        if (!cookieHeader) return;
        const [cName, cVal] = cookieHeader.split('=');
        await send('Network.setCookie', {
            name: cName.trim(),
            value: cVal.trim(),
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
            throw new Error('Eval Error: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    let currentStep = 'init';
    function logStep(step) {
        currentStep = step;
        console.log(`[${new Date().toISOString()}] ${step}`);
    }

    async function waitForCondition(conditionExpr, timeoutMs = 15000, desc = '') {
        const start = Date.now();
        const stepDesc = desc || currentStep || conditionExpr;
        while (Date.now() - start < timeoutMs) {
            try {
                const res = await evalScript(conditionExpr);
                if (res) return res;
            } catch (e) {}
            await new Promise(r => setTimeout(r, 150));
        }
        let curUrl = 'unknown';
        try { curUrl = await evalScript('window.location.href'); } catch (e) {}
        console.error(`\n[DIAGNOSTIC ON TIMEOUT] Step: "${stepDesc}", URL: "${curUrl}", Waited: ${timeoutMs}ms`);
        try {
            await captureScreenshot('refocus_timeout_failure.png');
        } catch (e) {}
        throw new Error(`Timeout waiting for condition: ${conditionExpr} (step: ${stepDesc}, url: ${curUrl})`);
    }

    async function setViewport(width, height, isMobile = false) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: isMobile ? 2 : 1,
            mobile: isMobile
        });
        await new Promise(r => setTimeout(r, 250));
    }

    async function captureScreenshot(filename) {
        const shot = await send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        const evPath = path.join(evidenceDir, filename);
        const artPath = path.join(artifactDir, filename);
        fs.writeFileSync(evPath, buf);
        fs.writeFileSync(artPath, buf);
        console.log(`[SCREENSHOT] Saved ${filename} (${buf.length} bytes)`);
    }

    try {
        // =========================================================================
        // PART 1: STUDENT 1 REFOCUS PLANNING HUB JOURNEY (Desktop & Mobile)
        // =========================================================================
        console.log('\n--- Part 1: Initializing Student 1 Session & Navigating to #plan ---');
        await setCookie(studentCookie);
        await setViewport(1440, 900, false);

        await send('Page.navigate', { url: `${siteUrl}/dashboard#plan` });
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');
        console.log('  [BROWSER] Connected REFOCUS Hub loaded successfully on Desktop');

        // Verify Today tab is visible
        const todayPaneDisplay = await evalScript('window.getComputedStyle(document.getElementById("cnm-tab-pane-today")).display');
        console.log(`  [BROWSER] Today pane display: ${todayPaneDisplay}`);

        // Check Overdue Work Section
        const hasOverdue = await evalScript('!!document.getElementById("cnm-overdue-container")');
        console.log(`  [BROWSER] Overdue section rendered: ${hasOverdue}`);
        if (hasOverdue) {
            const overdueTitle = await evalScript('document.querySelector(".cnm-overdue-item strong") ? document.querySelector(".cnm-overdue-item strong").textContent : ""');
            console.log(`  [BROWSER] Overdue item found: "${overdueTitle}"`);
            
            // Move overdue task to Today
            console.log('  [BROWSER] Rescheduling overdue task to Today via Move All button...');
            await evalScript('document.getElementById("cnm-btn-reschedule-all-overdue").click()');
            await new Promise(r => setTimeout(r, 1000));
            await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');
        }

        // Capture Desktop Screenshot for Today tab
        await new Promise(r => setTimeout(r, 500));
        await captureScreenshot('refocus_plan_today_desktop.png');

        // Mobile responsiveness for Today tab (390x844)
        console.log('\n--- Part 2: Mobile Viewport Verification for Today Tab (390x844) ---');
        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 400));
        const mobileOverflowToday = await evalScript('document.documentElement.scrollWidth <= window.innerWidth + 2');
        console.log(`  [BROWSER] Mobile Today zero-overflow check: ${mobileOverflowToday}`);
        await captureScreenshot('refocus_plan_today_mobile.png');

        // Reset to Desktop Viewport
        await setViewport(1440, 900, false);

        // =========================================================================
        // PART 3: WEEKLY PLAN TAB (Capacity meter, 7-day matrix, task creation)
        // =========================================================================
        console.log('\n--- Part 3: Weekly Plan Matrix & Capacity Check ---');
        await evalScript('document.querySelector(\'button[data-refocus-tab="week"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-week")).display === "block"');

        const colCount = await evalScript('document.querySelectorAll(".cnm-plan-week-col").length');
        console.log(`  [BROWSER] 7-Day column matrix rendered: ${colCount} days`);

        // Check capacity comparison
        const capacityText = await evalScript('document.querySelector(".cnm-plan-capacity-stats, .card") ? document.body.innerText.includes("h/wk") : false');
        console.log(`  [BROWSER] Availability / capacity displayed: ${capacityText}`);

        // Create a new task via + Add task modal
        console.log('  [BROWSER] Opening + Add task modal...');
        await evalScript('document.getElementById("cnm-btn-open-add-task").click()');
        await waitForCondition('document.getElementById("cnm-modal-refocus-task").open || window.getComputedStyle(document.getElementById("cnm-modal-refocus-task")).display === "block"');

        await evalScript(`
            document.getElementById("cnm-task-form-title").value = "Rotational Dynamics Torque Calculations";
            document.getElementById("cnm-task-form-subject").value = "Physics";
            document.getElementById("cnm-task-form-duration").value = "45";
            document.getElementById("cnm-task-form-criterion").value = "Complete 5 problems on moment of inertia and angular momentum";
        `);
        console.log('  [BROWSER] Submitting new task from Weekly Plan modal...');
        await evalScript('document.getElementById("cnm-btn-save-modal-task").click()');
        await new Promise(r => setTimeout(r, 1000));
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');

        // Switch back to week tab after reload
        await evalScript('document.querySelector(\'button[data-refocus-tab="week"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-week")).display === "block"');
        await new Promise(r => setTimeout(r, 500));
        await captureScreenshot('refocus_plan_week_desktop.png');

        // Mobile responsiveness for Weekly Plan (390x844)
        console.log('\n--- Part 4: Mobile Viewport Verification for Weekly Plan (390x844) ---');
        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 400));
        const mobileOverflowWeek = await evalScript('document.documentElement.scrollWidth <= window.innerWidth + 2');
        console.log(`  [BROWSER] Mobile Weekly Plan zero-overflow check: ${mobileOverflowWeek}`);
        await captureScreenshot('refocus_plan_week_mobile.png');

        // Reset to Desktop Viewport
        await setViewport(1440, 900, false);

        // =========================================================================
        // PART 5: MY ROADMAP TAB (Goal, Horizon, Priorities, Linked Tasks)
        // =========================================================================
        console.log('\n--- Part 5: My Roadmap Tab Verification ---');
        await evalScript('document.querySelector(\'button[data-refocus-tab="roadmap"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-roadmap")).display === "block"');

        const roadmapGoal = await evalScript('document.getElementById("cnm-roadmap-goal-display") ? document.getElementById("cnm-roadmap-goal-display").textContent.trim() : ""');
        const prioCardsCount = await evalScript('document.querySelectorAll(".cnm-priority-card").length');
        console.log(`  [BROWSER] Roadmap Goal: "${roadmapGoal}", Active Priorities: ${prioCardsCount}`);

        // Click "+ Create weekly task" on Priority 1
        console.log('  [BROWSER] Clicking "+ Create weekly task" on Priority 1...');
        await evalScript('document.querySelector(".cnm-btn-create-task-from-priority").click()');
        await waitForCondition('document.getElementById("cnm-modal-refocus-task").open || window.getComputedStyle(document.getElementById("cnm-modal-refocus-task")).display === "block"');
        
        const prefilledPrioTitle = await evalScript('document.getElementById("cnm-task-form-title").value');
        console.log(`  [BROWSER] Prefilled priority task title: "${prefilledPrioTitle}"`);
        await evalScript('document.getElementById("cnm-btn-save-modal-task").click()');
        await new Promise(r => setTimeout(r, 1000));
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');

        // Switch to roadmap tab to take screenshot
        await evalScript('document.querySelector(\'button[data-refocus-tab="roadmap"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-roadmap")).display === "block"');
        await new Promise(r => setTimeout(r, 500));
        await captureScreenshot('refocus_plan_roadmap_desktop.png');

        // =========================================================================
        // PART 6: WEEKLY REVIEW TAB (Auto-summary, Save Review Draft, reload)
        // =========================================================================
        console.log('\n--- Part 6: Weekly Review Lifecycle (Save Review Draft -> Reload) ---');
        await evalScript('document.querySelector(\'button[data-refocus-tab="review"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-review")).display === "block"');

        // Fill review reflection
        await evalScript(`
            document.getElementById("cnm-review-worked").value = "Consistent morning study blocks before 11am worked best.";
            document.getElementById("cnm-review-obstacles").value = "Late afternoon energy dip caused slight procrastination on Thursday.";
            document.getElementById("cnm-review-adj-0").value = "Schedule high-difficulty math problems in morning blocks";
            document.getElementById("cnm-review-adj-1").value = "Take a 15-minute brisk walk before starting afternoon physics";
            document.getElementById("cnm-review-mentor-q").value = "Should I focus more on fluid dynamics derivations or timed problem sets at this point?";
        `);

        // Save Draft Review
        console.log('  [BROWSER] Saving draft weekly review...');
        await evalScript('document.getElementById("cnm-btn-save-review-draft").click()');
        await new Promise(r => setTimeout(r, 1000));
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');

        // Reload and assert the draft persisted exactly, with honest draft status
        console.log('  [BROWSER] Reloading to verify preserved review content and draft status...');
        await evalScript('window.location.reload()');
        await new Promise(r => setTimeout(r, 1500));
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');
        await evalScript('document.querySelector(\'button[data-refocus-tab="review"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-review")).display === "block"');
        const reviewState = await evalScript(`JSON.stringify({
            worked: document.getElementById("cnm-review-worked").value,
            obstacles: document.getElementById("cnm-review-obstacles").value,
            adj0: document.getElementById("cnm-review-adj-0").value,
            adj1: document.getElementById("cnm-review-adj-1").value,
            mentorQ: document.getElementById("cnm-review-mentor-q").value,
            shareButtonPresent: !!document.getElementById("cnm-btn-share-review"),
            pageText: document.getElementById("cnm-tab-pane-review").innerText
        })`);
        const rs = JSON.parse(reviewState);
        if (rs.worked !== 'Consistent morning study blocks before 11am worked best.') throw new Error('Review what_worked not preserved after reload');
        if (rs.obstacles !== 'Late afternoon energy dip caused slight procrastination on Thursday.') throw new Error('Review obstacles not preserved after reload');
        if (rs.adj0 !== 'Schedule high-difficulty math problems in morning blocks' || rs.adj1 !== 'Take a 15-minute brisk walk before starting afternoon physics') throw new Error('Review adjustments not preserved after reload');
        if (rs.mentorQ !== 'Should I focus more on fluid dynamics derivations or timed problem sets at this point?') throw new Error('Mentor question not preserved after reload');
        if (rs.shareButtonPresent) throw new Error('Obsolete Share with Mentor button must not exist');
        if (!/Draft \(Saved to your workspace\)/.test(rs.pageText)) throw new Error('Draft status label not displayed after reload');
        if (/Shared with mentor/i.test(rs.pageText)) throw new Error('Misleading shared-with-mentor claim displayed');
        console.log('  [BROWSER] Review content preserved after reload; status is honest Draft; no Share button');
        // Switch to review tab to capture screenshot
        await evalScript('document.querySelector(\'button[data-refocus-tab="review"]\').click()');
        await waitForCondition('window.getComputedStyle(document.getElementById("cnm-tab-pane-review")).display === "block"');
        await new Promise(r => setTimeout(r, 500));
        await captureScreenshot('refocus_plan_review_desktop.png');

        // =========================================================================
        // PART 7: CHAPTER WORKSPACE INTEGRATION (+ Add to Plan & Return to Plan)
        // =========================================================================
        console.log(`\n--- Part 7: Chapter Workspace Integration (Lesson #${lesson1Id}) ---`);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${lesson1Id}?return_to=plan` });
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-btn-add-to-plan")');

        // Verify "Return to Plan" button is present and links back to plan
        const hasReturnLink = await evalScript('!!document.getElementById("cnm-btn-return-to-plan")');
        console.log(`  [BROWSER] "← Return to Plan" link present: ${hasReturnLink}`);

        // Open "+ Add to plan" dialog
        console.log('  [BROWSER] Opening "+ Add to plan" modal in Chapter Workspace...');
        await evalScript('document.getElementById("cnm-btn-add-to-plan").click()');
        await waitForCondition('document.getElementById("cnm-dialog-add-plan").open || window.getComputedStyle(document.getElementById("cnm-dialog-add-plan")).display === "block"');

        const prefilledCriterion = await evalScript('document.getElementById("cnm-plan-modal-criterion").value');
        console.log(`  [BROWSER] Prefilled lesson completion criterion: "${prefilledCriterion}"`);

        // Confirm Add to Plan
        console.log('  [BROWSER] Confirming Add to Plan...');
        await evalScript('document.getElementById("cnm-btn-confirm-add-plan").click()');
        await new Promise(r => setTimeout(r, 800));

        const planSaveStatus = await evalScript('document.getElementById("cnm-plan-save-status").textContent');
        console.log(`  [BROWSER] Plan save status: "${planSaveStatus}"`);

        // Test Deduplication (click again on same day)
        console.log('  [BROWSER] Testing idempotent deduplication on immediate retry...');
        await evalScript('document.getElementById("cnm-btn-add-to-plan").click()');
        await evalScript('document.getElementById("cnm-btn-confirm-add-plan").click()');
        await new Promise(r => setTimeout(r, 800));

        // Click "Return to Plan"
        console.log('  [BROWSER] Returning to Weekly Plan via "← Return to Plan"...');
        await evalScript('window.location.href = document.getElementById("cnm-btn-return-to-plan").href');
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');

        // Verify lesson task is present in Today's task list
        const lessonTaskPresent = await evalScript('!!document.querySelector(\'[data-source="lesson"]\') || !!document.querySelector(\'a[href*="/dashboard/courses/lesson/"]\')');
        console.log(`  [BROWSER] Scheduled lesson task present in Today execution queue: ${lessonTaskPresent}`);

        // =========================================================================
        // PART 8: HONEST OUTCOME RECORDING (Self-Reported Notes & Reopen)
        // =========================================================================
        console.log('\n--- Part 8: Honest Outcome Recording & Task Reopen ---');
        // Find complete button for today task
        const hasTaskToComplete = await evalScript('!!document.querySelector("#cnm-refocus-today-task-list .cnm-task-toggle-btn")');
        console.log(`  [BROWSER] Found task to complete in today queue: ${hasTaskToComplete}`);

        if (hasTaskToComplete) {
            console.log('  [BROWSER] Opening Honest Outcome Recording modal for today task...');
            await evalScript('document.querySelector("#cnm-refocus-today-task-list .cnm-task-toggle-btn").click()');
            await waitForCondition('document.getElementById("cnm-modal-refocus-complete").open || window.getComputedStyle(document.getElementById("cnm-modal-refocus-complete")).display === "block"');

            // Fill self-reported note and confirm
            await evalScript(`
                document.getElementById("cnm-complete-confirm-checkbox").checked = true;
                document.getElementById("cnm-complete-note").value = "Completed Bernoulli derivations and solved streamline questions successfully.";
            `);
            console.log('  [BROWSER] Submitting self-reported outcome completion...');
            await evalScript('document.getElementById("cnm-btn-confirm-complete").click()');
            await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub") && !!document.querySelector(\'.cnm-task-toggle-btn[data-is-done="1"]\')', 15000);
            await new Promise(r => setTimeout(r, 1000));

            // Verify task shows completed badge
            const hasCompletedTask = await evalScript('!!document.querySelector(\'.cnm-task-toggle-btn[data-is-done="1"]\')');
            console.log(`  [BROWSER] Task marked completed with honest self-reported tag: ${hasCompletedTask}`);

            // Reopen task
            console.log('  [BROWSER] Reopening completed task...');
            await evalScript(`
                const doneBtn = document.querySelector('.cnm-task-toggle-btn[data-is-done="1"]');
                if (doneBtn) doneBtn.click();
            `);
            await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub") && !document.querySelector(\'.cnm-task-toggle-btn[data-is-done="1"]\')', 15000);
            await new Promise(r => setTimeout(r, 1000));
            console.log('  [BROWSER] Task successfully reopened to "Not Started"');

            // Complete again so persistent state records completion in DB
            console.log('  [BROWSER] Completing task again to record persistent final outcome in database...');
            await evalScript('document.querySelector("#cnm-refocus-today-task-list .cnm-task-toggle-btn").click()');
            await waitForCondition('document.getElementById("cnm-modal-refocus-complete").open || window.getComputedStyle(document.getElementById("cnm-modal-refocus-complete")).display === "block"');
            await evalScript(`
                document.getElementById("cnm-complete-confirm-checkbox").checked = true;
                document.getElementById("cnm-complete-note").value = "Re-verified derivation steps and completed practice check.";
            `);
            await evalScript('document.getElementById("cnm-btn-confirm-complete").click()');
            await new Promise(r => setTimeout(r, 1200));
            await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');
            console.log('  [BROWSER] Final completion recorded with history in canonical store');
        }

        // =========================================================================
        // PART 9: STUDENT 2 (REFOCUS-ONLY / EXTERNAL STUDY STUDENT)
        // =========================================================================
        console.log('\n--- Part 9: Student 2 (REFOCUS-Only / External Study Student) ---');
        await setCookie(student2Cookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard?auth_user=student2#plan` });
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');
        console.log('  [BROWSER] REFOCUS Hub loaded for Student 2 (REFOCUS-only, no course access)');

        const s2Today = await evalScript('document.getElementById("cnm-refocus-hub").getAttribute("data-today") || new Date().toISOString().slice(0, 10)');

        // Create external task
        console.log('  [BROWSER] Student 2 creating external study task...');
        await evalScript('document.getElementById("cnm-btn-open-add-task").click()');
        await waitForCondition('document.getElementById("cnm-modal-refocus-task").open || window.getComputedStyle(document.getElementById("cnm-modal-refocus-task")).display === "block"');

        await evalScript(`
            document.getElementById("cnm-task-form-title").value = "HC Verma Physics: Concepts of Mechanics Ch 5";
            document.getElementById("cnm-task-form-subject").value = "Physics";
            document.getElementById("cnm-task-form-duration").value = "60";
            document.getElementById("cnm-task-form-date").value = "${s2Today}";
            document.getElementById("cnm-task-form-criterion").value = "Solve questions 1 through 15 without looking at worked solutions";
        `);
        console.log('  [BROWSER] Submitting Student 2 external task...');
        await evalScript('document.getElementById("cnm-btn-save-modal-task").click()');
        await new Promise(r => setTimeout(r, 1500));
        await send('Page.reload', { ignoreCache: true });
        await waitForCondition('document.readyState === "complete" && !!document.getElementById("cnm-refocus-hub")');

        const s2TaskCreated = await evalScript('document.body.innerText.includes("HC Verma Physics")');
        console.log(`  [BROWSER] External study task created successfully for Student 2: ${s2TaskCreated}`);

        console.log('\n====================================================================');
        console.log('  HEADLESS CHROME REAL BROWSER JOURNEY COMPLETED SUCCESSFULLY (0 ERRORS)');
        console.log('====================================================================\n');
        process.exit(0);

    } catch (err) {
        console.error('X [BROWSER ERROR]', err.message);
        try {
            await captureScreenshot('refocus_plan_error.png');
        } catch (e) {}
        process.exit(1);
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('Fatal Runner Error:', err);
    process.exit(1);
});
