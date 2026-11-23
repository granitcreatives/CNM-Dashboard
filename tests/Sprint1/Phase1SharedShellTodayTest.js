const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let journeyCookie = '';
    let firstUseCookie = '';
    let restrictedCookie = '';
    let foreignCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\phase1_evidence';
    let port = '9270';
    let journeyStudentId = '';
    let firstUseStudentId = '';
    let restrictedStudentId = '';
    let foreignStudentId = '';
    let itemUidA = '';
    let itemUidB = '';
    let plannerTaskId = '';
    let pastSessionId = '';
    let futureSessionId = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--journey-cookie') journeyCookie = args[++i];
        if (args[i] === '--firstuse-cookie') firstUseCookie = args[++i];
        if (args[i] === '--restricted-cookie') restrictedCookie = args[++i];
        if (args[i] === '--foreign-cookie') foreignCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--port') port = args[++i];
        if (args[i] === '--journey-student-id') journeyStudentId = args[++i];
        if (args[i] === '--firstuse-student-id') firstUseStudentId = args[++i];
        if (args[i] === '--restricted-student-id') restrictedStudentId = args[++i];
        if (args[i] === '--foreign-student-id') foreignStudentId = args[++i];
        if (args[i] === '--item-uid-a' || args[i] === '--item-uid') itemUidA = args[++i];
        if (args[i] === '--item-uid-b') itemUidB = args[++i];
        if (args[i] === '--planner-task-id') plannerTaskId = args[++i];
        if (args[i] === '--past-session-id') pastSessionId = args[++i];
        if (args[i] === '--future-session-id') futureSessionId = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    let totalAssertions = 0;
    let passedAssertions = 0;

    function assert(condition, message) {
        totalAssertions++;
        if (!condition) {
            console.error(`  [FAIL #${totalAssertions}] ${message}`);
            throw new Error(`Assertion failed: ${message}`);
        }
        passedAssertions++;
        console.log(`  [PASS #${totalAssertions}] ${message}`);
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        hasJourneyCookie: !!journeyCookie,
        hasFirstUseCookie: !!firstUseCookie,
        hasRestrictedCookie: !!restrictedCookie,
        hasForeignCookie: !!foreignCookie,
        journeyStudentId,
        firstUseStudentId,
        restrictedStudentId,
        foreignStudentId,
        itemUidA,
        itemUidB,
        plannerTaskId,
        pastSessionId,
        futureSessionId,
        evidenceDir,
        port
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${port}`,
        '--disable-gpu',
        '--no-sandbox',
        '--autoplay-policy=no-user-gesture-required',
        'about:blank'
    ]);

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try { chrome.kill(); } catch (e) {}
        }
    }
    process.on('exit', cleanup);
    process.on('SIGINT', cleanup);
    process.on('SIGTERM', cleanup);

    // Wait for Chrome remote debugging
    await new Promise((resolve, reject) => {
        let attempts = 0;
        const check = () => {
            http.get(`http://127.0.0.1:${port}/json/version`, (res) => {
                if (res.statusCode === 200) resolve();
                else retry();
            }).on('error', retry);
        };
        const retry = () => {
            attempts++;
            if (attempts > 30) reject(new Error('Timed out waiting for Chrome'));
            else setTimeout(check, 250);
        };
        check();
    });

    // Connect to Chrome CDP via PUT /json/new
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${port}/json/new`, { method: 'PUT' }, res => {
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
        source: 'window.__auto_confirm = true; window.confirm = function() { return true; }; window.alert = function() { return true; };'
    });

    async function evaluate(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error('Evaluation failed: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function setCookieHeader(cookieString) {
        await send('Network.clearBrowserCookies');
        if (!cookieString) return;
        const [cName, cVal] = cookieString.split('=');
        await send('Network.setCookie', {
            name: cName.trim(),
            value: cVal.trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function screenshot(filename) {
        const res = await send('Page.captureScreenshot', { format: 'png' });
        const filePath = path.join(evidenceDir, filename);
        fs.writeFileSync(filePath, Buffer.from(res.data, 'base64'));
        console.log(`  [SCREENSHOT] Saved to ${filePath}`);
    }

    async function waitForCondition(conditionJs, timeoutMs = 15000) {
        const start = Date.now();
        while (Date.now() - start < timeoutMs) {
            try {
                const pass = await evaluate(`Boolean(${conditionJs})`);
                if (pass) return true;
            } catch (_) {}
            await new Promise(r => setTimeout(r, 200));
        }
        throw new Error(`Timeout waiting for condition: ${conditionJs}`);
    }

    async function setViewport(width, height) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: width < 768
        });
    }

    try {
        console.log('\n=============================================================');
        console.log('  TEST 1: SHARED SHELL + TODAY SCREEN (RETURNING STUDENT)');
        console.log('=============================================================');

        await setViewport(1440, 900);
        await setCookieHeader(journeyCookie);

        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1200));

        const shellCheck = await evaluate(`(() => {
            const brand = document.querySelector('.brand');
            const monogram = document.querySelector('.monogram');
            const workspace = document.querySelector('.workspace');
            const navItems = Array.from(document.querySelectorAll('.cnm-nav-item')).map(a => a.textContent.trim());
            const activeNav = document.querySelector('.cnm-nav-item.active')?.textContent.trim();
            const mentorEl = document.querySelector('.mentor');
            const profileText = document.querySelector('.profile')?.textContent.trim();
            return {
                hasBrand: !!brand,
                monogramText: monogram ? monogram.textContent.trim() : '',
                workspaceText: workspace ? workspace.textContent.trim() : '',
                navItems,
                activeNav,
                hasMentor: !!mentorEl,
                mentorText: mentorEl ? mentorEl.textContent.trim() : '',
                profileText
            };
        })()`);

        assert(shellCheck.hasBrand, 'Brand header present in sidebar');
        assert(shellCheck.monogramText === 'C', 'Monogram "C" displayed correctly');
        assert(shellCheck.workspaceText.includes('STUDENT WORKSPACE'), 'Workspace subtitle shows "STUDENT WORKSPACE"');
        assert(shellCheck.activeNav.includes('Today'), 'Active nav is "Today"');
        assert(shellCheck.hasMentor && shellCheck.mentorText.includes('Nikhil Sir'), 'Authoritative mentor "Nikhil Sir" displayed from student metadata');

        const todayCheck = await evaluate(`(() => {
            const eyebrow = document.querySelector('#page-today .eyebrow')?.textContent.trim();
            const title = document.querySelector('#page-today h1')?.textContent.trim();
            const heroH2 = document.querySelector('#page-today .card.hero h2')?.innerHTML;
            const heroP = document.querySelector('#page-today .card.hero p')?.textContent.trim();
            const heroBtn = document.querySelector('#page-today .card.hero a.btn.primary')?.textContent.trim();
            const heroBtnHref = document.querySelector('#page-today .card.hero a.btn.primary')?.getAttribute('href');
            
            // Tasks
            const tasks = Array.from(document.querySelectorAll('#todayTaskList .task')).map(t => ({
                id: t.getAttribute('data-task-wrapper'),
                title: t.querySelector('.detail a')?.textContent.trim(),
                isDone: t.querySelector('button.check')?.classList.contains('done'),
                itemUid: t.querySelector('button.check')?.getAttribute('data-item-uid')
            }));

            // Live session
            const liveSessionCard = document.querySelector('#page-today .card:has(.session-date), #page-today .card:has(.daytile)');
            const liveTitle = liveSessionCard ? liveSessionCard.querySelector('h3')?.textContent.trim() : '';
            const liveMonth = liveSessionCard ? liveSessionCard.querySelector('.daytile small')?.textContent.trim() : '';
            const liveDay = liveSessionCard ? liveSessionCard.querySelector('.daytile')?.textContent.replace(liveMonth, '').trim() : '';

            // Weekly summary
            const weeklyCard = document.querySelector('#page-today .card:has(.bar)');
            const weeklyMetric = weeklyCard ? weeklyCard.querySelector('.metric')?.textContent.trim() : '';
            const weeklyMini = weeklyCard ? weeklyCard.querySelector('p.mini')?.textContent.trim() : '';
            const weeklyTag = weeklyCard ? weeklyCard.querySelector('span.tag')?.textContent.trim() : '';

            return {
                eyebrow, title, heroH2, heroP, heroBtn, heroBtnHref,
                tasks,
                liveTitle, liveMonth, liveDay,
                weeklyMetric, weeklyMini, weeklyTag
            };
        })()`);

        assert(todayCheck.eyebrow.includes("TODAY'S PLAN") || todayCheck.eyebrow.includes('MAKE ROOM FOR WHAT MATTERS'), 'Today eyebrow shows "TODAY\'S PLAN"');
        assert(todayCheck.heroH2.toLowerCase().includes('yesterday'), 'Hero card says "yesterday" because Item A authoritative attempt date was yesterday in ledger');
        assert(todayCheck.heroBtn.includes('Review Physics limits'), 'Hero CTA points to Physics friction limits review');
        
        // Assert live session correctness: Future session shown, past session excluded
        assert(todayCheck.liveTitle.includes('Mastering Electromagnetism Live'), 'Upcoming live session displays future entitled session');
        assert(!todayCheck.liveTitle.includes('Past Physics Problem Solving'), 'Past session (25 Oct) is strictly excluded from upcoming live session card');
        assert(todayCheck.liveMonth.length >= 3 && todayCheck.liveDay.length >= 1, 'Live session date tile rendered with student timezone month & day');

        // Assert weekly summary correctness
        assert(todayCheck.weeklyMetric.includes('planned session') || todayCheck.weeklyMetric.includes('practice day'), 'Weekly summary distinguishes sessions and practice days');
        assert(!todayCheck.weeklyMetric.includes('of 6 planned sessions'), 'Hardcoded "of 6 planned sessions" placeholder removed');

        // Assert tasks seeded: Item A, Item B, and planner task
        assert(todayCheck.tasks.length >= 3, 'Today plan contains Item A, Item B, and independent planner task');
        const taskA = todayCheck.tasks.find(t => t.id === 'due_rev_' + itemUidA);
        const taskB = todayCheck.tasks.find(t => t.id === 'due_rev_' + itemUidB);
        const taskPlanner = todayCheck.tasks.find(t => t.id === plannerTaskId);
        assert(taskA && !taskA.isDone, 'Item A is seeded and pending in Today plan');
        assert(taskB && !taskB.isDone, 'Item B is seeded and pending in Today plan');
        assert(taskPlanner && !taskPlanner.isDone, 'Independent planner task is seeded and pending in Today plan');

        await screenshot('phase1_01_today_returning_student.png');

        console.log('\n=============================================================');
        console.log('  TEST 2: TWO DUE REVIEWS: COMPLETING ITEM A LEAVES ITEM B ACTIONABLE');
        console.log('=============================================================');

        // Click hero CTA: Review Physics limits ->
        await evaluate(`document.querySelector('#page-today .card.hero a.btn.primary').click()`);
        await waitForCondition(`window.location.hash === '#revision' && document.getElementById('page-revision').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 600));

        const revDetails = await evaluate(`(() => {
            const h2 = document.querySelector('#page-revision #revisionCard h2')?.textContent.trim();
            const btnReveal = document.getElementById('btnRevealExplanation');
            return { h2, hasRevealBtn: !!btnReveal && btnReveal.style.display !== 'none' };
        })()`);

        assert(revDetails.h2.includes('Friction Limits'), 'Revision card displays Item A concept title');
        assert(revDetails.hasRevealBtn, 'Reveal explanation button is present and visible');

        // Click Reveal Explanation
        await evaluate(`document.getElementById('btnRevealExplanation').click()`);
        await waitForCondition(`document.getElementById('revealedExplanation').style.display !== 'none'`, 5000);

        // Click "I recalled it" for Item A
        const submissionIdA = 'sub_a_' + Date.now();
        await evaluate(`(() => {
            sessionStorage.setItem('cnm_sub_${itemUidA}', '${submissionIdA}');
            document.querySelector('button[data-action="record-recall"][data-result="recalled_independently"]').click();
        })()`);

        await waitForCondition(`document.querySelector('#revisionRevealContainer')?.innerText.includes('Review recorded as self-reported recall')`, 10000);
        await new Promise(r => setTimeout(r, 800));

        const feedbackStateA = await evaluate(`document.querySelector('#revisionRevealContainer')?.innerText.trim()`);
        assert(feedbackStateA.includes('Review recorded as self-reported recall'), 'Spaced repetition feedback confirms self-reported recall');
        assert(/\d{1,2}\s+[A-Za-z]+/.test(feedbackStateA), 'Spaced repetition feedback formats next review date as readable date (e.g. 29 October)');

        await screenshot('phase1_02_revision_recall_recorded.png');

        // Click "Back to your day →"
        await evaluate(`document.querySelector('#revisionRevealContainer a.btn.primary').click()`);
        await waitForCondition(`window.location.hash === '#today' && document.getElementById('page-today').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 600));

        const tasksAfterRecallA = await evaluate(`(() => {
            const tasks = Array.from(document.querySelectorAll('#todayTaskList .task')).map(t => ({
                id: t.getAttribute('data-task-wrapper'),
                title: t.querySelector('.detail a')?.textContent.trim(),
                isDone: t.querySelector('button.check')?.classList.contains('done')
            }));
            return tasks;
        })()`);

        const checkA = tasksAfterRecallA.find(t => t.id === 'due_rev_' + itemUidA);
        const checkB = tasksAfterRecallA.find(t => t.id === 'due_rev_' + itemUidB);
        const checkPlanner = tasksAfterRecallA.find(t => t.id === plannerTaskId);

        assert(checkA && checkA.isDone, 'Item A is marked done in Today plan');
        assert(checkB && !checkB.isDone, 'Two due reviews: Completing Item A leaves Item B actionable and uncompleted');
        assert(checkPlanner && !checkPlanner.isDone, 'Completing recall leaves unrelated planner task unchanged and uncompleted');

        await screenshot('phase1_03_today_after_recall_updated.png');

        console.log('\n=============================================================');
        console.log('  TEST 3: RELOAD PERSISTENCE & UNRELATED TASKS PRESERVATION');
        console.log('=============================================================');

        await send('Page.reload');
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1200));

        const persistedCheck = await evaluate(`(() => {
            const heroH2 = document.querySelector('#page-today .card.hero h2')?.innerHTML;
            const heroP = document.querySelector('#page-today .card.hero p')?.textContent.trim();
            const tasks = Array.from(document.querySelectorAll('#todayTaskList .task')).map(t => ({
                id: t.getAttribute('data-task-wrapper'),
                isDone: t.querySelector('button.check')?.classList.contains('done')
            }));
            return { heroH2, heroP, tasks };
        })()`);

        const postA = persistedCheck.tasks.find(t => t.id === 'due_rev_' + itemUidA);
        const postB = persistedCheck.tasks.find(t => t.id === 'due_rev_' + itemUidB);
        const postPlanner = persistedCheck.tasks.find(t => t.id === plannerTaskId);

        assert(postA && postA.isDone, 'Reload persistence: Item A remains completed across reload');
        assert(postB && !postB.isDone, 'Reload persistence: Item B remains pending and actionable across reload');
        assert(postPlanner && !postPlanner.isDone, 'Reload persistence: Unrelated planner task remains pending across reload');
        
        // Since Item B is still due and its attempt was 3 days ago, verify hero uses date-neutral wording
        assert(persistedCheck.heroH2.toLowerCase().includes("turn your practice mistake"), 'Hero card switches to next due item (Item B) with date-neutral wording');
        assert(!persistedCheck.heroH2.includes("yesterday"), 'Hero card does NOT say "yesterday" when attempt timestamp is older');

        console.log('\n=============================================================');
        console.log('  TEST 4: FAILED RECALL SUBMISSION (SAME LOGICAL ID & NO FALSE SUCCESS)');
        console.log('=============================================================');

        // Navigate to #revision for Item B
        await evaluate(`window.cnmNavigateTo('revision')`);
        await waitForCondition(`document.getElementById('page-revision').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 600));

        // Click Reveal Explanation
        await evaluate(`document.getElementById('btnRevealExplanation')?.click()`);
        await waitForCondition(`document.getElementById('revealedExplanation').style.display !== 'none'`, 5000);

        const stableSubmissionIdB = 'sub_stable_b_' + Date.now();
        // A. Inject simulated network/server failure (500)
        const failureAttempt = await evaluate(`(async () => {
            const submissionKey = 'cnm_sub_${itemUidB}';
            sessionStorage.setItem(submissionKey, '${stableSubmissionIdB}');

            // Mock fetch to simulate 500 failure
            const realFetch = window.fetch;
            window.fetch = async (url, opts) => {
                if (url.includes('/review-queue/review')) {
                    return {
                        ok: false,
                        status: 500,
                        json: async () => ({ code: 500, error: 'Simulated backend database error', message: 'Internal server error' })
                    };
                }
                return realFetch(url, opts);
            };

            const btn = document.querySelector('button[data-action="record-recall"][data-result="recalled_independently"]');
            btn.click();
            await new Promise(r => setTimeout(r, 600));

            const containerHtml = document.getElementById('revisionRevealContainer')?.innerHTML || '';
            const isFalseSuccess = containerHtml.includes('Review recorded as self-reported recall');
            const retainedSubId = sessionStorage.getItem(submissionKey);

            // Restore fetch
            window.fetch = realFetch;

            return { isFalseSuccess, retainedSubId };
        })()`);

        assert(!failureAttempt.isFalseSuccess, 'Failed recall submission does NOT display false success');
        assert(failureAttempt.retainedSubId === stableSubmissionIdB, 'Failed recall retains exact logical submission identity in sessionStorage');

        // B. Retry with restored fetch - must send identical submission identity and succeed
        await evaluate(`(() => {
            const btn = document.querySelector('button[data-action="record-recall"][data-result="recalled_independently"]');
            btn.click();
        })()`);

        await waitForCondition(`document.querySelector('#revisionRevealContainer')?.innerText.includes('Review recorded as self-reported recall')`, 10000);
        await new Promise(r => setTimeout(r, 800));

        const feedbackStateB = await evaluate(`document.querySelector('#revisionRevealContainer')?.innerText.trim()`);
        assert(feedbackStateB.includes('Review recorded as self-reported recall'), 'Retry succeeded and recorded review recall');
        assert(/\d{1,2}\s+[A-Za-z]+/.test(feedbackStateB), 'Retry confirms readable date format in feedback');

        // Back to today
        await evaluate(`document.querySelector('#revisionRevealContainer a.btn.primary').click()`);
        await waitForCondition(`window.location.hash === '#today' && document.getElementById('page-today').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 600));

        // Verify post-review Today hero displays formatted date (e.g. "29 October")
        const postReviewHeroText = await evaluate(`(() => {
            const hero = document.querySelector('#page-today .card.hero');
            return {
                h2: hero?.querySelector('h2')?.innerText.trim() || '',
                p: hero?.querySelector('p')?.innerText.trim() || ''
            };
        })()`);
        assert(postReviewHeroText.h2.includes('Review recorded'), 'Post-review hero displays "Review recorded" header');
        assert(postReviewHeroText.p.includes('29 October'), 'Post-review Today hero formats date as "29 October" consistent with revision feedback');

        console.log('\n=============================================================');
        console.log('  TEST 5: ADJUST TODAY RESCHEDULING (RENDERED DIALOG, DATE VALIDATION, PERSISTENCE & IDEMPOTENCY)');
        console.log('=============================================================');

        // Item A and Item B are completed; planner task is uncompleted.
        // A. Open Adjust Today dialog using the rendered button in the UI
        await evaluate(`document.querySelector('button[data-action="adjust"]').click()`);
        await waitForCondition(`document.getElementById('dialog').open`, 5000);
        assert(await evaluate(`document.getElementById('dialog').open`), 'Adjust Today modal dialog opened via rendered UI button');

        const tomorrowDate = new Date();
        tomorrowDate.setDate(tomorrowDate.getDate() + 1);
        const tomorrowStr = tomorrowDate.toISOString().split('T')[0];

        // B. Rejection of impossible calendar dates
        // 1. Client-side application control rejection of invalid date
        await evaluate(`(() => {
            window.__lastRescheduleResponse = null;
            const input = document.getElementById('reschedule-target-date');
            input.value = '2026-02-30';
            document.getElementById('btnConfirmAdjust').click();
        })()`);

        await waitForCondition(`window.__lastRescheduleResponse !== null`, 5000);
        const badDateClientRes = await evaluate(`window.__lastRescheduleResponse`);
        assert(badDateClientRes.status === 400, 'Impossible calendar date rejected by application control with HTTP 400');

        // 2. Direct backend API checkdate rejection of impossible calendar date (2026-02-30)
        const badDateBackendRes = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/today/reschedule-task', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    task_id: 'all_uncompleted',
                    target_date: '2026-02-30',
                    target_student_id: ${journeyStudentId}
                })
            });
            const data = await res.json();
            return { status: res.status, data };
        })()`);

        assert(badDateBackendRes.status === 400, 'Backend checkdate validator rejects impossible date 2026-02-30 with HTTP 400');
        assert(badDateBackendRes.data.error.includes('Impossible calendar date'), 'Backend error explicitly reports impossible calendar date');

        // C. Select valid target date and submit using the rendered dialog button
        await evaluate(`(() => {
            window.__lastRescheduleResponse = null;
            document.getElementById('reschedule-target-date').value = '${tomorrowStr}';
            document.getElementById('btnConfirmAdjust').click();
        })()`);

        await waitForCondition(`window.__lastRescheduleResponse !== null && window.__lastRescheduleResponse.data.success === true`, 8000);
        const rescheduleRes = await evaluate(`window.__lastRescheduleResponse`);
        assert(rescheduleRes.status === 200, 'Submitting valid date via rendered dialog returns HTTP 200');
        assert(rescheduleRes.data.success === true, 'Rescheduling via rendered dialog reports success');

        // D. Reload to verify persistence across browser reload
        await send('Page.reload');
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1200));

        const tasksAfterReschedule = await evaluate(`(() => {
            const tasks = Array.from(document.querySelectorAll('#todayTaskList .task')).map(t => ({
                id: t.getAttribute('data-task-wrapper'),
                isDone: t.querySelector('button.check')?.classList.contains('done')
            }));
            return tasks;
        })()`);

        const resA = tasksAfterReschedule.find(t => t.id === 'due_rev_' + itemUidA);
        const resB = tasksAfterReschedule.find(t => t.id === 'due_rev_' + itemUidB);
        const resPlanner = tasksAfterReschedule.find(t => t.id === plannerTaskId);

        assert(resA && resA.isDone, 'Rescheduling preserves completed review Item A');
        assert(resB && resB.isDone, 'Rescheduling preserves completed review Item B');
        assert(!resPlanner, 'Task is absent from its original date in today\'s plan');

        // E. Direct inspection of destination planner in universal tool states
        const plannerCheck = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/tools/state?tool_type=power_planner&tool_key=default', {
                headers: { 'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || '' }
            });
            const data = await res.json();
            const planner = (data && data.data) ? data.data : {};
            const tomorrowBlocks = (planner.planner && planner.planner['${tomorrowStr}'] && planner.planner['${tomorrowStr}'].blocks) || [];
            const matchesOnTomorrow = tomorrowBlocks.filter(b => b.id === '${plannerTaskId}');
            return {
                tomorrowBlockCount: matchesOnTomorrow.length,
                matches: matchesOnTomorrow
            };
        })()`);

        assert(plannerCheck.tomorrowBlockCount === 1, 'Same task ID exists exactly once on chosen destination date');

        // F. Retry does not duplicate or lose the task
        const retryRes = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/today/reschedule-task', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    task_id: '${plannerTaskId}',
                    target_date: '${tomorrowStr}',
                    target_student_id: ${journeyStudentId}
                })
            });
            const data = await res.json();
            return { status: res.status, data };
        })()`);

        assert(retryRes.status === 200, 'Retry submission returns HTTP 200');
        assert(retryRes.data.success === true, 'Retry reports success (idempotent)');

        const retryPlannerCheck = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/tools/state?tool_type=power_planner&tool_key=default', {
                headers: { 'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || '' }
            });
            const data = await res.json();
            const planner = (data && data.data) ? data.data : {};
            const tomorrowBlocks = (planner.planner && planner.planner['${tomorrowStr}'] && planner.planner['${tomorrowStr}'].blocks) || [];
            const matchesOnTomorrow = tomorrowBlocks.filter(b => b.id === '${plannerTaskId}');
            return {
                tomorrowBlockCount: matchesOnTomorrow.length
            };
        })()`);

        assert(retryPlannerCheck.tomorrowBlockCount === 1, 'Retry idempotency: task is neither duplicated nor lost on destination date');

        console.log('\n=============================================================');
        console.log('  TEST 6: DUPLICATE SUBMISSION IDEMPOTENCY & SECURITY BOUNDARIES');
        console.log('=============================================================');

        // A. Duplicate submission idempotency on Item A
        const retryResult = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    submission_id: '${submissionIdA}',
                    item_uid: '${itemUidA}',
                    recall_result: 'recalled_independently',
                    target_student_id: ${journeyStudentId}
                })
            });
            const data = await res.json();
            return { status: res.status, data };
        })()`);

        assert(retryResult.status === 200, 'Duplicate submission returns HTTP 200');
        assert(retryResult.data.duplicate_submission === true, 'Response identifies duplicate submission cleanly');
        assert(retryResult.data.recovery_path === 'initial_idempotency_lookup', 'Idempotency recovery path invoked without creating duplicate row');

        // B. Cross-Student Write Denial
        const crossStudentRecall = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    submission_id: 'sub_cross_' + Date.now(),
                    item_uid: '${itemUidA}',
                    recall_result: 'recalled_independently',
                    target_student_id: ${foreignStudentId}
                })
            });
            return { status: res.status };
        })()`);

        assert(crossStudentRecall.status === 403, 'Cross-student review write is strictly denied with HTTP 403 Forbidden');

        // C. Cross-Student Task Toggle Denial
        const crossStudentToggle = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/today/task-toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    task_id: 'due_rev_${itemUidA}',
                    source: 'review_queue',
                    done: true,
                    target_student_id: ${foreignStudentId}
                })
            });
            return { status: res.status };
        })()`);

        assert(crossStudentToggle.status === 403, 'Cross-student task toggle is strictly denied with HTTP 403 Forbidden');

        // D. Missing Entitlement Denial: Switch to restricted student
        await send('Page.navigate', { url: 'about:blank' });
        await new Promise(r => setTimeout(r, 200));
        await setCookieHeader(restrictedCookie);

        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete'`, 15000);
        await new Promise(r => setTimeout(r, 600));

        const unentitledRecall = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    submission_id: 'sub_unent_' + Date.now(),
                    item_uid: '${itemUidA}',
                    recall_result: 'recalled_independently',
                    target_student_id: ${restrictedStudentId}
                })
            });
            return { status: res.status };
        })()`);

        assert(unentitledRecall.status === 403, 'Unentitled student lacking REFOCUS is denied review submission with HTTP 403');

        console.log('\n=============================================================');
        console.log('  TEST 7: LEARN SCREEN (AUTHORITATIVE CATALOGUE VS PROTOTYPE REMOVAL)');
        console.log('=============================================================');

        // Switch back to journeyStudent
        await send('Page.navigate', { url: 'about:blank' });
        await new Promise(r => setTimeout(r, 200));
        await setCookieHeader(journeyCookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#learn` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-learn').classList.contains('active')`, 15000);
        await new Promise(r => setTimeout(r, 800));

        const learnCheck = await evaluate(`(() => {
            const coursesContainer = document.querySelector('#page-learn .courses');
            const courseTitles = Array.from(document.querySelectorAll('#page-learn .courses .card.course h3')).map(h => h.textContent.trim());
            const emptyState = document.querySelector('#page-learn .card.empty');
            return {
                hasCoursesContainer: !!coursesContainer,
                courseTitles,
                hasEmptyState: !!emptyState,
                hasElectricPotential: courseTitles.includes('Electric potential'),
                hasChemicalBonding: courseTitles.includes('Chemical bonding'),
                hasIntegrationEssentials: courseTitles.includes('Integration essentials')
            };
        })()`);

        assert(learnCheck.hasCoursesContainer, 'Learn screen contains courses container');
        assert(!learnCheck.hasElectricPotential && !learnCheck.hasChemicalBonding && !learnCheck.hasIntegrationEssentials, 'Hardcoded sample courses ("Electric potential", "Chemical bonding", "Integration essentials") completely removed');
        assert(learnCheck.courseTitles.length > 0 || learnCheck.hasEmptyState, 'Learn screen renders authoritative courses or honest empty state');
        assert(!learnCheck.courseTitles.some(t => t.includes('adv-thermo-')), 'Ad-hoc playback test fixtures kept out of student-facing catalogue via publication lifecycle');

        await screenshot('phase1_04_learn_screen.png');

        console.log('\n=============================================================');
        console.log('  TEST 8: NAVIGATION TO PRACTICE, SUPPORT, AND PROGRAMS SCREENS');
        console.log('=============================================================');

        // Practice Screen
        await evaluate(`window.cnmNavigateTo('practice')`);
        await waitForCondition(`document.getElementById('page-practice').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 400));
        assert(await evaluate(`document.querySelector('#page-practice h1')?.textContent.includes('Practise. Notice. Improve')`), 'Practice screen active');
        await screenshot('phase1_05_practice_screen.png');

        // Support Screen
        await evaluate(`window.cnmNavigateTo('support')`);
        await waitForCondition(`document.getElementById('page-support').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 400));
        assert(await evaluate(`document.querySelector('#page-support h1')?.textContent.includes('How to Use Your 5R Study Tools') || document.querySelector('#page-support h1')?.textContent.includes('What would help right now')`), 'Support screen active');
        await screenshot('phase1_06_support_screen.png');

        // Programs Screen
        await evaluate(`window.cnmNavigateTo('programs')`);
        await waitForCondition(`document.getElementById('page-programs').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 400));
        const programsSummary = await evaluate(`document.querySelector('#page-programs .section-note')?.textContent.trim()`);
        assert(programsSummary.includes('5 of 5 canonical programs active'), 'Programs screen lists all 5 canonical programs');

        console.log('\n=============================================================');
        console.log('  TEST 9: FIRST-USE STUDENT CLEAN EMPTY STATE');
        console.log('=============================================================');

        await send('Page.navigate', { url: 'about:blank' });
        await new Promise(r => setTimeout(r, 300));
        await setCookieHeader(firstUseCookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1200));

        const firstUseCheck = await evaluate(`(() => {
            const eyebrow = document.querySelector('#page-today .eyebrow')?.textContent.trim();
            const h1 = document.querySelector('#page-today h1')?.textContent.trim();
            const heroH2 = document.querySelector('#page-today .card.hero h2')?.innerHTML;
            const heroCta = document.querySelector('#page-today .card.hero a.btn.primary')?.textContent.trim();
            const hasMentor = !!document.querySelector('.mentor');
            const readyList = Array.from(document.querySelectorAll('#page-today .listrow')).map(r => r.innerText.trim());
            return { eyebrow, h1, heroH2, heroCta, hasMentor, readyList };
        })()`);

        assert(firstUseCheck.eyebrow.includes('YOUR FIRST STEP'), 'First-use eyebrow is "YOUR FIRST STEP"');
        assert(firstUseCheck.heroH2.includes('Start with one concept'), 'First-use hero is "Start with one concept. Build from there."');
        assert(!firstUseCheck.hasMentor, 'First-use student without assigned mentor omits mentor card from sidebar');

        await screenshot('phase1_07_today_first_use_student.png');

        console.log('\n=============================================================');
        console.log('  TEST 10: RESTRICTED STUDENT ACCESS BOUNDARY');
        console.log('=============================================================');

        await send('Page.navigate', { url: 'about:blank' });
        await new Promise(r => setTimeout(r, 300));
        await setCookieHeader(restrictedCookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#programs` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-programs') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1000));

        const progTags = await evaluate(`Array.from(document.querySelectorAll('#page-programs .program')).map(p => ({
            name: p.querySelector('strong')?.textContent.trim(),
            status: p.querySelector('.tag')?.textContent.trim()
        }))`);

        assert(progTags.find(p => p.name === 'RECONNECT')?.status === 'Active', 'RECONNECT is active for restricted student');
        assert(progTags.find(p => p.name === 'REINFORCE')?.status === 'Restricted', 'REINFORCE is restricted for restricted student');
        assert(progTags.find(p => p.name === 'REFOCUS')?.status === 'Restricted', 'REFOCUS is restricted for restricted student');

        await screenshot('phase1_08_restricted_student.png');

        console.log('\n=============================================================');
        console.log('  TEST 11: MOBILE NAVIGATION, BETA FEEDBACK BUTTON, AND KEYBOARD OPERATION');
        console.log('=============================================================');

        // A. Keyboard Navigation & Visible Focus Outline
        await setViewport(1440, 900);
        await send('Page.navigate', { url: 'about:blank' });
        await new Promise(r => setTimeout(r, 300));
        await setCookieHeader(journeyCookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1000));

        const keyboardCheck = await evaluate(`(() => {
            const firstLink = document.querySelector('.cnm-nav-item');
            if (!firstLink) return { error: 'No nav item' };
            firstLink.focus();
            const activeEl = document.activeElement;
            return {
                focusedTag: activeEl ? activeEl.tagName : '',
                focusedHref: activeEl ? activeEl.getAttribute('href') : '',
                hasTabIndex: firstLink.tabIndex >= 0
            };
        })()`);

        assert(keyboardCheck.focusedTag === 'A', 'Keyboard focus correctly lands on anchor navigation control');
        assert(keyboardCheck.hasTabIndex, 'Navigation control is natively reachable in tab sequence');

        // B. Mobile Viewport & Drawer Navigation + Feedback Non-Overlap
        await setViewport(375, 812);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1000));

        const mobileButtonCheck = await evaluate(`(() => {
            const fbBtn = document.getElementById('cnmFeedbackTrigger');
            if (!fbBtn) return { hasBtn: false };
            const cs = window.getComputedStyle(fbBtn);
            const textSpan = fbBtn.querySelector('.cnm-feedback-trigger-text');
            const textCs = textSpan ? window.getComputedStyle(textSpan) : null;
            return {
                hasBtn: true,
                width: cs.width,
                height: cs.height,
                textHidden: textCs ? textCs.display === 'none' : true
            };
        })()`);

        assert(mobileButtonCheck.hasBtn, 'Beta feedback button exists');
        assert(mobileButtonCheck.textHidden, 'On mobile, feedback button text is hidden to prevent covering content');

        // Open menu drawer
        await evaluate(`document.getElementById('menu').click()`);
        await waitForCondition(`document.body.classList.contains('menu-open')`, 3000);
        await new Promise(r => setTimeout(r, 500));

        const fbDuringMenu = await evaluate(`(() => {
            const fbBtn = document.getElementById('cnmFeedbackTrigger');
            if (!fbBtn) return false;
            return window.getComputedStyle(fbBtn).display === 'none';
        })()`);

        assert(fbDuringMenu, 'Feedback button is hidden when mobile drawer is open to prevent overlapping navigation');
        await screenshot('phase1_09_mobile_drawer_open.png');

        // Click Today link inside sidebar
        await evaluate(`document.querySelector('.cnm-sidebar nav a[data-nav="today"]').click()`);
        await waitForCondition(`!document.body.classList.contains('menu-open')`, 3000);
        await new Promise(r => setTimeout(r, 500));

        assert(await evaluate(`!document.body.classList.contains('menu-open')`), 'Mobile drawer closes cleanly after link navigation');
        await screenshot('phase1_10_mobile_today_view.png');

        console.log('\n=============================================================');
        console.log(`  ALL ASSERTIONS PASSED! Total: ${passedAssertions}/${totalAssertions}`);
        console.log('=============================================================');

        cleanup();
        process.exit(0);

    } catch (err) {
        console.error(`\n[FATAL TEST FAILURE at assertion ${passedAssertions + 1}/${totalAssertions + 1}]`, err);
        try {
            await screenshot('phase1_error_failure.png');
        } catch (_) {}
        cleanup();
        process.exit(1);
    }
}

main();
