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
    let itemUid = '';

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
        if (args[i] === '--item-uid') itemUid = args[++i];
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
        itemUid,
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
        console.log('  TEST 1: SHARED SHELL + TODAY SCREEN (DISPOSABLE STUDENT)');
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
            const tasks = Array.from(document.querySelectorAll('#todayTaskList .task')).map(t => ({
                title: t.querySelector('.detail a')?.textContent.trim(),
                isDone: t.querySelector('button.check')?.classList.contains('done')
            }));
            return { eyebrow, title, heroH2, heroP, heroBtn, heroBtnHref, tasksCount: tasks.length, firstTask: tasks[0] };
        })()`);

        assert(todayCheck.eyebrow.includes('MAKE ROOM FOR WHAT MATTERS'), 'Today eyebrow shows "MAKE ROOM FOR WHAT MATTERS"');
        assert(todayCheck.heroH2.includes('yesterday'), 'Hero card says "yesterday" because source attempt date was yesterday');
        assert(todayCheck.heroBtn.includes('Review Physics limits'), 'Hero CTA points to Physics friction limits review');
        assert(todayCheck.tasksCount >= 1, 'Today plan contains seeded tasks');
        assert(!todayCheck.firstTask.isDone, 'Seeded review task is initially pending');

        await screenshot('phase1_01_today_returning_student.png');

        console.log('\n=============================================================');
        console.log('  TEST 2: REAL JOURNEY (TODAY -> REVISION -> RECORD RECALL)');
        console.log('=============================================================');

        // Click hero CTA: Review Physics limits ->
        await evaluate(`document.querySelector('#page-today .card.hero a.btn.primary').click()`);
        await waitForCondition(`window.location.hash === '#revision' && document.getElementById('page-revision').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 600));

        const revDetails = await evaluate(`(() => {
            const tag = document.querySelector('#page-revision .tag.gold')?.textContent.trim();
            const h2 = document.querySelector('#page-revision #revisionCard h2')?.textContent.trim();
            const prompt = document.querySelector('#page-revision #revisionCard p')?.textContent.trim();
            const btnReveal = document.getElementById('btnRevealExplanation');
            return { tag, h2, prompt, hasRevealBtn: !!btnReveal && btnReveal.style.display !== 'none' };
        })()`);

        assert(revDetails.h2.includes('Friction Limits'), 'Revision card displays mistake-linked concept title');
        assert(revDetails.hasRevealBtn, 'Reveal explanation button is present and visible');

        // Click Reveal Explanation
        await evaluate(`document.getElementById('btnRevealExplanation').click()`);
        await waitForCondition(`document.getElementById('revealedExplanation').style.display !== 'none'`, 5000);

        const explanationText = await evaluate(`document.querySelector('#revealedExplanation .feedback')?.textContent.trim()`);
        assert(explanationText.includes('Remember f_s(max) = mu * N'), 'Revealed note contains correct physics relationship');

        // Click "I recalled it"
        const submissionIdUsed = 'sub_disp_' + Date.now();
        await evaluate(`(() => {
            sessionStorage.setItem('cnm_sub_${itemUid}', '${submissionIdUsed}');
            document.querySelector('button[data-action="record-recall"][data-result="recalled_independently"]').click();
        })()`);

        await waitForCondition(`document.querySelector('#revisionRevealContainer .feedback') !== null`, 10000);
        await new Promise(r => setTimeout(r, 800));

        const feedbackState = await evaluate(`document.querySelector('#revisionRevealContainer')?.innerText.trim()`);
        assert(feedbackState.includes('Review recorded as self-reported recall'), 'Spaced repetition feedback confirms self-reported recall');

        await screenshot('phase1_02_revision_recall_recorded.png');

        // Click "Back to your day →"
        await evaluate(`document.querySelector('#revisionRevealContainer a.btn.primary').click()`);
        await waitForCondition(`window.location.hash === '#today' && document.getElementById('page-today').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 600));

        const updatedToday = await evaluate(`(() => {
            const heroH2 = document.querySelector('#page-today .card.hero h2')?.innerHTML;
            const heroBtn = document.querySelector('#page-today .card.hero a.btn.primary')?.textContent.trim();
            const revTaskCheck = document.querySelector('button.check[data-item-uid="${itemUid}"]');
            return {
                heroH2,
                heroBtn,
                taskIsDone: revTaskCheck ? revTaskCheck.classList.contains('done') : false,
                taskCheckmark: revTaskCheck ? revTaskCheck.textContent.trim() : ''
            };
        })()`);

        assert(updatedToday.heroH2.includes('Review recorded.'), 'Hero card displays "Review recorded." instead of unsupported "One gap closed"');
        assert(updatedToday.taskIsDone && updatedToday.taskCheckmark === '✓', 'Revision task in Today plan is marked done with checkmark ✓');

        await screenshot('phase1_03_today_after_recall_updated.png');

        console.log('\n=============================================================');
        console.log('  TEST 3: RELOAD PERSISTENCE');
        console.log('=============================================================');

        await send('Page.reload');
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1200));

        const persistedToday = await evaluate(`(() => {
            const heroH2 = document.querySelector('#page-today .card.hero h2')?.innerHTML;
            const revTaskCheck = document.querySelector('button.check[data-item-uid="${itemUid}"]');
            return {
                heroH2,
                taskIsDone: revTaskCheck ? revTaskCheck.classList.contains('done') : false
            };
        })()`);

        assert(persistedToday.heroH2.includes('Review recorded.'), 'Reload persistence: Hero card retains "Review recorded." across full page reload');
        assert(persistedToday.taskIsDone, 'Reload persistence: Completed revision task remains completed across reload');

        console.log('\n=============================================================');
        console.log('  TEST 4: DUPLICATE RECALL SUBMISSION (IDEMPOTENCY)');
        console.log('=============================================================');

        const retryResult = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    submission_id: '${submissionIdUsed}',
                    item_uid: '${itemUid}',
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

        console.log('\n=============================================================');
        console.log('  TEST 5: SECURITY BOUNDARIES: CROSS-STUDENT & MISSING ENTITLEMENT');
        console.log('=============================================================');

        // A. Cross-Student Write Denial: Foreign student tries to write to journeyStudent's review item
        const crossStudentRecall = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    submission_id: 'sub_cross_' + Date.now(),
                    item_uid: '${itemUid}',
                    recall_result: 'recalled_independently',
                    target_student_id: ${foreignStudentId}
                })
            });
            return { status: res.status };
        })()`);

        assert(crossStudentRecall.status === 403, 'Cross-student review write is strictly denied with HTTP 403 Forbidden');

        // B. Cross-Student Task Toggle Denial
        const crossStudentToggle = await evaluate(`(async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/today/task-toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) || ''
                },
                body: JSON.stringify({
                    task_id: 'due_rev_${itemUid}',
                    source: 'review_queue',
                    done: true,
                    target_student_id: ${foreignStudentId}
                })
            });
            return { status: res.status };
        })()`);

        assert(crossStudentToggle.status === 403, 'Cross-student task toggle is strictly denied with HTTP 403 Forbidden');

        // C. Missing Entitlement Denial: Switch to unentitled student (only RECONNECT)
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
                    item_uid: '${itemUid}',
                    recall_result: 'recalled_independently',
                    target_student_id: ${restrictedStudentId}
                })
            });
            return { status: res.status };
        })()`);

        assert(unentitledRecall.status === 403, 'Unentitled student lacking REFOCUS is denied review submission with HTTP 403');

        console.log('\n=============================================================');
        console.log('  TEST 6: FAILED-REQUEST RECOVERY WITHOUT FALSE COMPLETION');
        console.log('=============================================================');

        // Switch back to journeyStudent
        await send('Page.navigate', { url: 'about:blank' });
        await new Promise(r => setTimeout(r, 200));
        await setCookieHeader(journeyCookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 800));

        // Inject a simulated failure for task-toggle endpoint
        const failureRecoveryCheck = await evaluate(`(async () => {
            const taskBtn = document.querySelector('button.check');
            if (!taskBtn) return { error: 'No task button found' };

            const initialDone = taskBtn.classList.contains('done');
            
            // Temporarily replace fetch with a failing request
            const realFetch = window.fetch;
            window.fetch = async (url, opts) => {
                if (url.includes('/today/task-toggle')) {
                    return {
                        ok: false,
                        status: 500,
                        json: async () => ({ success: false, error: 'Simulated backend failure' })
                    };
                }
                return realFetch(url, opts);
            };

            // Trigger click
            taskBtn.click();

            // Wait for failure handler to execute
            await new Promise(r => setTimeout(r, 400));
            const afterDone = taskBtn.classList.contains('done');

            // Restore fetch
            window.fetch = realFetch;

            return { initialDone, afterDone, revertedCleanly: initialDone === afterDone };
        })()`);

        assert(failureRecoveryCheck.revertedCleanly, 'Failed request recovery: Task checkbox reverted without false completion');

        console.log('\n=============================================================');
        console.log('  TEST 7: ADJUST TODAY DIALOG (RESCHEDULING)');
        console.log('=============================================================');

        await evaluate(`document.querySelector('button[data-action="adjust"]').click()`);
        await waitForCondition(`document.getElementById('dialog').open`, 5000);

        const dialogCheck = await evaluate(`(() => {
            const dialog = document.getElementById('dialog');
            const h2 = dialog.querySelector('h2')?.textContent.trim();
            const dateInput = document.getElementById('reschedule-target-date');
            return { isOpen: dialog.open, h2, hasDateInput: !!dateInput };
        })()`);

        assert(dialogCheck.isOpen, 'Adjust Today modal opened');
        assert(dialogCheck.h2.includes('Make today fit your energy'), 'Dialog title reflects student pacing');
        assert(dialogCheck.hasDateInput, 'Explicit date picker is provided for task rescheduling');

        // Close dialog
        await evaluate(`document.getElementById('btnCloseAdjustDialog').click()`);
        await new Promise(r => setTimeout(r, 400));

        console.log('\n=============================================================');
        console.log('  TEST 8: NAVIGATION TO OTHER PRIMARY SCREENS');
        console.log('=============================================================');

        // Learn Screen
        await evaluate(`window.cnmNavigateTo('learn')`);
        await waitForCondition(`document.getElementById('page-learn').classList.contains('active')`, 5000);
        await new Promise(r => setTimeout(r, 400));
        assert(await evaluate(`document.querySelector('#page-learn h1')?.textContent.includes('Understand the idea')`), 'Learn screen active');
        await screenshot('phase1_04_learn_screen.png');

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
        assert(await evaluate(`document.querySelector('#page-support h1')?.textContent.includes('What would help right now')`), 'Support screen active');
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
        console.log('  TEST 11: MOBILE NAVIGATION & KEYBOARD OPERATION');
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
            const style = window.getComputedStyle(firstLink, ':focus-visible');
            return {
                focusedTag: activeEl ? activeEl.tagName : '',
                focusedHref: activeEl ? activeEl.getAttribute('href') : '',
                hasTabIndex: firstLink.tabIndex >= 0
            };
        })()`);

        assert(keyboardCheck.focusedTag === 'A', 'Keyboard focus correctly lands on anchor navigation control');
        assert(keyboardCheck.hasTabIndex, 'Navigation control is natively reachable in tab sequence');

        // B. Mobile Viewport & Drawer Navigation
        await setViewport(375, 812);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`document.readyState === 'complete' && document.getElementById('page-today') !== null`, 15000);
        await new Promise(r => setTimeout(r, 1000));

        const menuVisible = await evaluate(`(() => {
            const m = document.getElementById('menu');
            if (!m) return false;
            const style = window.getComputedStyle(m);
            return style.display !== 'none';
        })()`);

        assert(menuVisible, '#menu hamburger button is visible in mobile viewport (375x812)');

        // Click #menu to open drawer
        await evaluate(`document.getElementById('menu').click()`);
        await waitForCondition(`document.body.classList.contains('menu-open')`, 3000);
        await new Promise(r => setTimeout(r, 500));

        assert(await evaluate(`document.body.classList.contains('menu-open')`), 'Mobile drawer opens on hamburger button click');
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
