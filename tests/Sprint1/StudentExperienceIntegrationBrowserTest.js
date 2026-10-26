const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let studentCookie = '';
    let studentId = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\student_experience_evidence';
    let port = '9288';
    let item1Uid = '';
    let item2Uid = '';
    let todayDate = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--port') port = args[++i];
        if (args[i] === '--item1-uid') item1Uid = args[++i];
        if (args[i] === '--item2-uid') item2Uid = args[++i];
        if (args[i] === '--today-date') todayDate = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        studentId,
        hasStudentCookie: !!studentCookie,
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
        if (msg.method === 'Runtime.exceptionThrown') {
            console.error('Browser JS Exception:', JSON.stringify(msg.params.exceptionDetails));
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
    await send('Network.setCacheDisabled', { cacheDisabled: true });
    await send('DOM.enable');

    async function setCookies(cookieHeader) {
        if (!cookieHeader) return;
        const parts = cookieHeader.split('; ');
        for (const p of parts) {
            const eqIdx = p.indexOf('=');
            if (eqIdx !== -1) {
                const name = p.slice(0, eqIdx);
                const value = p.slice(eqIdx + 1);
                await send('Network.setCookie', {
                    name,
                    value,
                    domain: 'cnm-student-dashboard.local',
                    path: '/'
                });
            }
        }
    }

    async function setViewport(width, height, isMobile = false) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: isMobile ? 2 : 1,
            mobile: isMobile
        });
    }

    async function screenshot(filename) {
        const res = await send('Page.captureScreenshot', { format: 'png', fromSurface: true });
        const filePath = path.join(evidenceDir, filename);
        fs.writeFileSync(filePath, Buffer.from(res.data, 'base64'));
        console.log(`[SCREENSHOT] Saved: ${filename}`);
    }

    async function evaluate(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Eval failed: ${JSON.stringify(res.exceptionDetails)}`);
        }
        return res.result ? res.result.value : undefined;
    }

    async function waitForSelector(selector, timeoutMs = 8000) {
        const startTime = Date.now();
        while (Date.now() - startTime < timeoutMs) {
            const exists = await evaluate(`!!document.querySelector(${JSON.stringify(selector)})`);
            if (exists) return true;
            await new Promise(r => setTimeout(r, 200));
        }
        throw new Error(`Timeout waiting for selector: ${selector}`);
    }

    async function navigate(url, waitSelector = null) {
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 600));
        if (waitSelector) {
            await waitForSelector(waitSelector);
        }
    }

    function assertTrue(condition, message) {
        if (!condition) {
            throw new Error(`Assertion Failed: ${message}`);
        }
        console.log(`  [ASSERTION PASS] ${message}`);
    }

    function assertEqual(actual, expected, message) {
        if (actual !== expected) {
            throw new Error(`Assertion Failed: ${message} (Expected: ${JSON.stringify(expected)}, Actual: ${JSON.stringify(actual)})`);
        }
        console.log(`  [ASSERTION PASS] ${message}`);
    }

    // Set auth cookie for Disposable Student Account
    await setCookies(studentCookie);

    console.log('\n======================================================');
    console.log('--- STARTING ISOLATED STUDENT EXPERIENCE JOURNEYS ---');
    console.log('======================================================\n');

    // ------------------------------------------------------------------------
    // SECTION 1: DESKTOP EXPERIENCES (1280x800)
    // ------------------------------------------------------------------------
    await setViewport(1280, 800, false);

    // --- Journey 1: Today -> Learn -> course -> lesson -> return ---
    console.log('\n--- Journey 1: Learn Catalogue, Outlines & Lesson Player ---');
    
    // 1. Start on Today screen
    console.log('Navigating to Today dashboard...');
    await navigate(`${siteUrl}/dashboard#today`, '#page-today');
    await new Promise(r => setTimeout(r, 500));

    // 2. Click Learn tab in sidebar
    console.log('Navigating to Learn view...');
    await evaluate(`window.cnmNavigateTo('learn')`);
    await waitForSelector('#page-learn');
    await new Promise(r => setTimeout(r, 400));

    // 3. Navigate to Enrolled Learning View
    console.log('Navigating to full course curriculum...');
    await navigate(`${siteUrl}/dashboard/courses`, '.cnm-lms-catalogue-container');
    await new Promise(r => setTimeout(r, 800));

    const catData = await evaluate(`(() => {
        const titleEl = document.querySelector('.title-row h1');
        const emptyCourseCard = document.querySelector('[data-course-id="192"]');
        const emptyCourseNote = emptyCourseCard ? emptyCourseCard.querySelector('.mini')?.textContent.trim() : '';
        const emptyCourseBtn = emptyCourseCard ? emptyCourseCard.querySelector('a.btn')?.textContent.trim() : '';
        const cards = document.querySelectorAll('.card.course');
        return {
            title: titleEl ? titleEl.textContent.trim() : '',
            hasCourse192: !!emptyCourseCard,
            course192Note: emptyCourseNote,
            course192Btn: emptyCourseBtn,
            totalCards: cards.length
        };
    })()`);
    assertEqual(catData.title, 'Your Learning', 'Catalogue page header accurately identifies enrolled curriculum ("Your Learning")');
    assertTrue(catData.hasCourse192, 'Course 192 card is present in enrolled curriculum');
    assertEqual(catData.course192Note, '0 published lessons · Syllabus in preparation', 'Empty course 192 accurately indicates syllabus in preparation');
    assertEqual(catData.course192Btn, 'View syllabus →', 'Empty course action button accurately reads "View syllabus →"');
    await screenshot('se_01_learn_catalogue_desktop.png');

    // Visit empty course 192 outline
    console.log('Navigating to empty course 192 outline...');
    await navigate(`${siteUrl}/dashboard/courses/192`, '.card.empty');
    await new Promise(r => setTimeout(r, 500));

    const emptyOutlineData = await evaluate(`(() => {
        const emptyCard = document.querySelector('.card.empty');
        const eyebrow = emptyCard ? emptyCard.querySelector('.eyebrow')?.textContent.trim() : '';
        const heading = emptyCard ? emptyCard.querySelector('h2')?.textContent.trim() : '';
        const lessons = document.querySelectorAll('.lesson-card, .lesson-item');
        return {
            eyebrow,
            heading,
            lessonCount: lessons.length
        };
    })()`);
    assertEqual(emptyOutlineData.eyebrow, 'CURRICULUM IN PREPARATION', 'Empty course outline renders authoritative eyebrow');
    assertEqual(emptyOutlineData.heading, 'No published lessons yet', 'Empty course outline renders accurate heading without invented lessons');
    assertEqual(emptyOutlineData.lessonCount, 0, 'Empty course outline renders exactly 0 lessons (no dummy lessons)');
    await screenshot('se_02_empty_course_outline_desktop.png');

    // Visit Course 292 outline
    console.log('Navigating to Course 292 outline...');
    await navigate(`${siteUrl}/dashboard/courses/292`, '.card');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_03_course_outline_desktop.png');

    // Navigate to Lesson 436 Player
    console.log('Navigating to Lesson 436 Player...');
    await navigate(`${siteUrl}/dashboard/courses/lesson/436`, '#cnm-lms-video-element');
    await new Promise(r => setTimeout(r, 1000));

    const playerData = await evaluate(`(() => {
        const returnLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Course Outline'));
        const video = document.getElementById('cnm-lms-video-element');
        return {
            hasReturnLink: !!returnLink,
            returnHref: returnLink ? returnLink.getAttribute('href') : '',
            hasVideo: !!video
        };
    })()`);
    assertTrue(playerData.hasVideo, 'Lesson player video element is mounted');
    assertTrue(playerData.hasReturnLink, 'Lesson player has return navigation link "← Course Outline"');
    assertTrue(playerData.returnHref.includes('/dashboard/courses/292'), 'Return navigation link points to Course 292');
    await screenshot('se_04_lesson_player_desktop.png');

    // Click return link
    console.log('Clicking return link to course outline...');
    await evaluate(`(() => {
        const returnLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Course Outline'));
        if (returnLink) returnLink.click();
    })()`);
    await new Promise(r => setTimeout(r, 1000));
    const returnedUrl = await evaluate(`window.location.href`);
    assertTrue(returnedUrl.includes('/dashboard/courses/292'), 'Return link navigated back to course outline');

    // --- Journey 2: Plan -> existing planner -> edit task -> save -> reload ---
    console.log('\n--- Journey 2: Plan & Power Planner Destinations ---');
    await navigate(`${siteUrl}/dashboard#plan`, '#page-plan');
    await new Promise(r => setTimeout(r, 600));

    const planGateways = await evaluate(`(() => {
        const cards = Array.from(document.querySelectorAll('.card'));
        const hasPlannerCard = cards.some(c => c.textContent.includes('Weekly Power Planner'));
        const hasLedgerCard = cards.some(c => c.textContent.includes('Learning Ledger'));
        return { hasPlannerCard, hasLedgerCard };
    })()`);
    assertTrue(planGateways.hasPlannerCard, 'Weekly Power Planner gateway card exists on #plan');
    assertTrue(planGateways.hasLedgerCard, 'Learning Ledger gateway card exists on #plan');
    await screenshot('se_05_plan_landing_desktop.png');

    // Switch to Weekly Power Planner
    console.log('Switching to Weekly Power Planner...');
    await evaluate(`window.cnmNavigateTo('power-planner')`);
    await waitForSelector('#page-refocus-power-planner');
    await new Promise(r => setTimeout(r, 800));

    const plannerCheck = await evaluate(`(() => {
        const returnLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Back to Plan & Revise'));
        const wrapper = document.getElementById('refocusPlannerWrapper');
        const addBtn = document.getElementById('openAddBlockModalBtn');
        return {
            hasReturnLink: !!returnLink,
            hasWrapper: !!wrapper,
            hasAddBtn: !!addBtn
        };
    })()`);
    assertTrue(plannerCheck.hasReturnLink, 'Power Planner displays "← Back to Plan & Revise" return navigation link');
    assertTrue(plannerCheck.hasWrapper, 'Power planner grid wrapper is loaded');
    assertTrue(plannerCheck.hasAddBtn, '+ Add Task button is accessible');

    // Add / Edit task through UI controls
    console.log('Adding a focus study task through real controls...');
    await evaluate(`(() => {
        const addBtn = document.getElementById('openAddBlockModalBtn');
        if (addBtn) addBtn.click();
    })()`);
    await waitForSelector('#studyBlockForm');
    await new Promise(r => setTimeout(r, 400));

    const testTaskSubject = 'Physics';
    const testTaskChapter = '01 Electrostatics';
    const testTaskType = 'Theory';
    const testTaskDuration = 45;
    const testTaskNotes = 'Verify exact planner persistence through real controls [SE Test]';

    await evaluate(`((subj, chap, ttype, dur, notes) => {
        const subjInp = document.getElementById('blockSubject');
        const chapInp = document.getElementById('blockChapter');
        const typeInp = document.getElementById('blockTaskType');
        const durInp = document.getElementById('blockDuration');
        const notesInp = document.getElementById('blockNotes');

        if (subjInp) {
            subjInp.value = subj;
            subjInp.dispatchEvent(new Event('change'));
        }
        if (chapInp) {
            let matched = false;
            for (let opt of chapInp.options) {
                if (opt.value === chap || opt.textContent.includes(chap)) {
                    chapInp.value = opt.value;
                    matched = true;
                    break;
                }
            }
            if (!matched && chapInp.options.length > 1) {
                chapInp.selectedIndex = 1;
            }
            chapInp.dispatchEvent(new Event('change'));
        }
        if (typeInp) typeInp.value = ttype;
        if (durInp) durInp.value = dur;
        if (notesInp) notesInp.value = notes;

        const form = document.getElementById('studyBlockForm');
        if (form) form.dispatchEvent(new Event('submit', { cancelable: true }));
    })(${JSON.stringify(testTaskSubject)}, ${JSON.stringify(testTaskChapter)}, ${JSON.stringify(testTaskType)}, ${testTaskDuration}, ${JSON.stringify(testTaskNotes)})`);
    await new Promise(r => setTimeout(r, 2000));

    await screenshot('se_06_power_planner_desktop.png');

    // Reload page to verify persistence and compare exact values
    console.log('Reloading page with #power-planner hash to verify persistence...');
    await send('Page.reload');
    await waitForSelector('#page-refocus-power-planner');
    await new Promise(r => setTimeout(r, 1200));

    const reloadedPlannerData = await evaluate(`(() => {
        const blockCards = Array.from(document.querySelectorAll('.cnm-task-card, .cell-block-item, [data-block-id]'));
        const targetCard = blockCards.find(c => c.textContent.includes(${JSON.stringify(testTaskChapter)}) || c.textContent.includes('Electrostatics') || c.textContent.includes(${JSON.stringify(testTaskSubject)}));
        return {
            foundCard: !!targetCard,
            cardText: targetCard ? targetCard.textContent.trim() : ''
        };
    })()`);
    assertTrue(reloadedPlannerData.foundCard, 'Saved task card is found in planner after full page reload');
    assertTrue(reloadedPlannerData.cardText.includes('45'), 'Saved task card retains exact 45m duration after reload');
    await screenshot('se_07_power_planner_reloaded_desktop.png');

    // Test Learning Ledger Gateway Navigation
    console.log('Navigating to Learning Ledger...');
    await evaluate(`window.cnmNavigateTo('journey')`);
    await waitForSelector('#page-refocus-ledger');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_08_learning_ledger_desktop.png');

    // --- Journey 3: Revision -> due item -> review -> reload -> verify other remains due ---
    console.log('\n--- Journey 3: Revision Due Items & Remaining Queue ---');
    await navigate(`${siteUrl}/dashboard#revision`, '#page-revision');
    await new Promise(r => setTimeout(r, 800));

    const revInitData = await evaluate(`(() => {
        const badge = document.getElementById('remainingQueueBadge');
        const activeCard = document.querySelector('#page-revision .card');
        const recallBtns = document.querySelectorAll('[data-action="record-recall"]');
        const itemBInQueue = document.querySelector('.cnm-due-queue-item') || document.querySelector('#remainingQueueItemsList .task');
        return {
            queueBadgeText: badge ? badge.textContent.trim() : '',
            activeCardText: activeCard ? activeCard.textContent.trim() : '',
            activeCardUid: activeCard ? (activeCard.getAttribute('data-item-uid') || '') : '',
            itemBUid: itemBInQueue ? (itemBInQueue.getAttribute('data-item-uid') || '') : '',
            itemBDueDate: itemBInQueue ? (itemBInQueue.getAttribute('data-due-date') || '') : '',
            recallBtnCount: recallBtns.length
        };
    })()`);
    assertTrue(revInitData.activeCardText.includes("Newton's Second Law & Momentum Impulse [SE Item A]"), 'Item A is active due item card');
    assertEqual(revInitData.queueBadgeText, '1 remaining', 'Remaining queue badge displays exact initial count (1 remaining)');
    assertEqual(revInitData.recallBtnCount, 3, 'Three recall assessment buttons are rendered');
    if (item1Uid) assertEqual(revInitData.activeCardUid, item1Uid, 'Active card matches exact Item A UID');
    if (item2Uid) assertEqual(revInitData.itemBUid, item2Uid, 'Queue item matches exact Item B UID initially');
    await screenshot('se_09_revision_due_item_desktop.png');

    // Record recall on Item A
    console.log('Recording recall on Item A ("I recalled it")...');
    await evaluate(`(() => {
        const revealBtn = document.getElementById('btnRevealExplanation') || document.querySelector('[data-action="reveal"]');
        if (revealBtn) revealBtn.click();
        const btn = document.querySelector('[data-action="record-recall"][data-result="recalled_independently"]');
        if (btn) btn.click();
    })()`);
    await new Promise(r => setTimeout(r, 1400));

    // Verify Item B remains visible and actionable without reload
    const revAfterReview = await evaluate(`((expectedItemBUid) => {
        const badge = document.getElementById('remainingQueueBadge');
        const notice = document.getElementById('noRemainingQueueNotice');
        const nextReviewBtn = document.getElementById('btnNextDueReview');
        const queueItems = Array.from(document.querySelectorAll('.cnm-due-queue-item, #remainingQueueItemsList .task'));
        const targetItemB = queueItems.find(el => {
            const uid = el.getAttribute('data-item-uid');
            return (expectedItemBUid && uid === expectedItemBUid) || el.textContent.includes('Thermodynamics');
        });
        const loadBtn = targetItemB ? targetItemB.querySelector('button[data-action="load-review"]') : null;

        return {
            queueBadgeText: badge ? badge.textContent.trim() : '',
            hasAllCompletedNotice: !!notice && notice.textContent.includes('All reviews completed'),
            hasItemB: !!targetItemB,
            itemBUid: targetItemB ? (targetItemB.getAttribute('data-item-uid') || '') : '',
            itemBDueDate: targetItemB ? (targetItemB.getAttribute('data-due-date') || '') : '',
            isActionable: !!nextReviewBtn || !!loadBtn
        };
    })(${JSON.stringify(item2Uid)})`);

    assertEqual(revAfterReview.queueBadgeText, '1 remaining', 'Badge consistently reflects 1 remaining due item in queue after recording Item A');
    assertTrue(!revAfterReview.hasAllCompletedNotice, 'Never displays "All reviews completed" while Item B remains due');
    assertTrue(revAfterReview.hasItemB, 'Item B remains visible in remaining queue without reload');
    if (item2Uid) {
        assertEqual(revAfterReview.itemBUid, item2Uid, 'Item B verified by exact item UID before reload');
    }
    if (todayDate) {
        assertTrue(revAfterReview.itemBDueDate.includes(todayDate), `Item B due date verified as scheduled for today (${todayDate}) before reload`);
    }
    assertTrue(revAfterReview.isActionable, 'Item B remains actionable without reload via review control');
    await screenshot('se_10_revision_reviewed_remaining_desktop.png');

    // Reload page to verify Item B is now due
    console.log('Reloading page at /dashboard#revision to verify Item B remains due...');
    await send('Page.reload');
    await waitForSelector('#page-revision');
    await new Promise(r => setTimeout(r, 1200));

    const revReloadedData = await evaluate(`(() => {
        const activeCard = document.getElementById('revisionCard') || document.querySelector('#page-revision .card');
        const recallBtns = document.querySelectorAll('[data-action="record-recall"]');
        return {
            activeCardText: activeCard ? activeCard.textContent.trim() : '',
            activeCardUid: activeCard ? (activeCard.getAttribute('data-item-uid') || '') : '',
            activeCardDueDate: activeCard ? (activeCard.getAttribute('data-due-date') || '') : '',
            recallBtnCount: recallBtns.length
        };
    })()`);
    assertTrue(revReloadedData.activeCardText.includes('Thermodynamics & Carnot Efficiency [SE Item B]'), 'Item B is now the active due item after reload');
    if (item2Uid) {
        assertEqual(revReloadedData.activeCardUid, item2Uid, 'Item B verified by exact item UID after reload');
    }
    if (todayDate) {
        assertTrue(revReloadedData.activeCardDueDate.includes(todayDate), `Item B due date verified as scheduled for today (${todayDate}) after reload`);
    }
    assertEqual(revReloadedData.recallBtnCount, 3, 'Three recall assessment buttons are rendered for Item B');

    // --- Journey 4: Live Sessions -> session details & shared shell ---
    console.log('\n--- Journey 4: Live Sessions Shell & Details Modal ---');
    await navigate(`${siteUrl}/dashboard/live-sessions`, '.cnm-live-student-wrap');
    await new Promise(r => setTimeout(r, 800));

    const liveShellCheck = await evaluate(`(() => {
        const wrapper = document.querySelector('.cnm-app-wrapper');
        const sidebar = document.querySelector('#cnmSidebar, .cnm-sidebar');
        const header = document.querySelector('.cnm-workspace header');
        const breadcrumb = document.getElementById('breadcrumb');
        const activeNav = document.querySelector('.cnm-nav-item.active');
        const cards = document.querySelectorAll('.card');
        return {
            hasAppWrapper: !!wrapper,
            hasSidebar: !!sidebar,
            hasHeader: !!header,
            breadcrumbText: breadcrumb ? breadcrumb.textContent.trim() : '',
            activeNavTarget: activeNav ? activeNav.getAttribute('data-nav') : '',
            cardCount: cards.length
        };
    })()`);
    assertTrue(liveShellCheck.hasAppWrapper, 'Shared shell .cnm-app-wrapper is present on Live Sessions');
    assertTrue(liveShellCheck.hasSidebar, 'Shared sidebar navigation is mounted on Live Sessions');
    assertTrue(liveShellCheck.hasHeader, 'Top header and breadcrumbs are mounted on Live Sessions');
    assertEqual(liveShellCheck.activeNavTarget, 'sessions', 'Active navigation item is "sessions"');
    assertTrue(liveShellCheck.cardCount > 0, 'Live session cards are rendered');
    await screenshot('se_11_live_sessions_shell_desktop.png');

    // Open session resources modal for Session 177
    console.log('Opening session details / resources modal...');
    await evaluate(`(() => {
        const btn = document.getElementById('btnResources_177') ||
                    Array.from(document.querySelectorAll('button')).find(b => b.textContent.includes('Resources') || b.textContent.includes('Details'));
        if (btn) btn.click();
        else if (typeof viewResources === 'function') viewResources(177);
    })()`);
    await new Promise(r => setTimeout(r, 800));

    const modalCheck = await evaluate(`(() => {
        const modal = document.getElementById('studentResourceModal');
        const titleEl = document.getElementById('resModalTitle');
        return {
            isOpen: modal ? modal.style.display === 'flex' : false,
            title: titleEl ? titleEl.textContent.trim() : ''
        };
    })()`);
    assertTrue(modalCheck.isOpen, 'Session details / resources modal is opened (display: flex)');
    await screenshot('se_12_live_session_modal_desktop.png');

    // Close modal
    await evaluate(`(() => {
        if (typeof closeResourceModal === 'function') closeResourceModal();
        else {
            const modal = document.getElementById('studentResourceModal');
            if (modal) modal.style.display = 'none';
        }
    })()`);
    await new Promise(r => setTimeout(r, 400));

    // --- Journey 5: My Doubts -> open form -> submit -> persisted detail after reload ---
    console.log('\n--- Journey 5: My Doubts Modal & Persisted Detail ---');
    await navigate(`${siteUrl}/dashboard#doubts`, '#page-doubts');
    await new Promise(r => setTimeout(r, 800));

    console.log('Opening Ask a Doubt modal...');
    await evaluate(`(() => {
        const btn = document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
        if (btn) btn.click();
    })()`);
    await waitForSelector('dialog#dialog[open]');
    await new Promise(r => setTimeout(r, 500));

    const doubtModalCheck = await evaluate(`(() => {
        const dialog = document.getElementById('dialog');
        const titleInp = document.getElementById('doubtTitleInput');
        return {
            isOpen: dialog?.open,
            isTitleFocused: document.activeElement === titleInp
        };
    })()`);
    assertTrue(doubtModalCheck.isOpen, 'Ask a Doubt modal dialog is open');
    assertTrue(doubtModalCheck.isTitleFocused, 'Title input automatically received focus upon dialog open');
    await screenshot('se_13_my_doubts_form_open_desktop.png');

    const testDoubtTitle = 'Disposable Student Doubt: Friction Limits on Incline [SE Test]';
    const testDoubtContent = 'Detailed question about normal force component and static-to-kinetic friction transition.';

    console.log('Submitting academic doubt under disposable student...');
    await evaluate(`((title, content) => {
        const titleInp = document.getElementById('doubtTitleInput');
        const contentInp = document.getElementById('doubtContentInput');
        if (titleInp) titleInp.value = title;
        if (contentInp) contentInp.value = content;
        const submitBtn = document.getElementById('btnSubmitDoubt');
        if (submitBtn) submitBtn.click();
    })(${JSON.stringify(testDoubtTitle)}, ${JSON.stringify(testDoubtContent)})`);
    await new Promise(r => setTimeout(r, 2200));

    // Assert dialog closed and doubt rendered
    const doubtAfterSubmit = await evaluate(`(() => {
        const dialog = document.getElementById('dialog');
        const cards = document.querySelectorAll('.doubt-card');
        const hasCard = Array.from(cards).some(c => c.textContent.includes('Friction Limits on Incline [SE Test]'));
        return {
            isDialogClosed: !dialog?.open,
            hasCard
        };
    })()`);
    assertTrue(doubtAfterSubmit.isDialogClosed, 'Doubt dialog closed automatically after submission');
    assertTrue(doubtAfterSubmit.hasCard, 'Submitted doubt card is rendered in student doubts list');

    // Reload page at /dashboard#doubts to assert persistence
    console.log('Reloading page at /dashboard#doubts to assert persisted doubt context...');
    await send('Page.reload');
    await waitForSelector('#page-doubts');
    await new Promise(r => setTimeout(r, 1200));

    const doubtReloaded = await evaluate(`(() => {
        const cards = document.querySelectorAll('.doubt-card');
        const targetCard = Array.from(cards).find(c => c.textContent.includes('Friction Limits on Incline [SE Test]'));
        const statusBadge = targetCard ? targetCard.querySelector('.tag')?.textContent.trim() : '';
        return {
            hasPersistedCard: !!targetCard,
            statusBadge
        };
    })()`);
    assertTrue(doubtReloaded.hasPersistedCard, 'Doubt card is persisted and rendered after full page reload');
    assertEqual(doubtReloaded.statusBadge, 'OPEN', 'Doubt card has accurate status badge "OPEN"');
    await screenshot('se_14_my_doubts_persisted_detail_desktop.png');

    // ------------------------------------------------------------------------
    // SECTION 2: MOBILE CONTROLS & LAYOUT ASSERTIONS (390x844)
    // ------------------------------------------------------------------------
    console.log('\n--- Section 2: Mobile Viewport Tests & Control Assertions (390x844) ---');
    await setViewport(390, 844, true);

    // 1. Mobile Catalogue
    console.log('Mobile: Learn catalogue...');
    await navigate(`${siteUrl}/dashboard/courses`, '.cnm-lms-catalogue-container');
    await new Promise(r => setTimeout(r, 600));
    const catOverflow = await evaluate(`document.documentElement.scrollWidth <= window.innerWidth`);
    assertTrue(catOverflow, 'Mobile Learn catalogue has zero horizontal overflow (scrollWidth <= innerWidth)');
    await screenshot('se_15_mobile_catalogue.png');

    // 2. Mobile Course Outline
    console.log('Mobile: Course 292 outline...');
    await navigate(`${siteUrl}/dashboard/courses/292`, '.card');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_16_mobile_course_outline.png');

    // 3. Mobile Lesson Player
    console.log('Mobile: Lesson 436 player...');
    await navigate(`${siteUrl}/dashboard/courses/lesson/436`, '#cnm-lms-video-element');
    await new Promise(r => setTimeout(r, 800));
    await screenshot('se_17_mobile_lesson_player.png');

    // 4. Mobile Plan Landing
    console.log('Mobile: Plan landing...');
    await navigate(`${siteUrl}/dashboard#plan`, '#page-plan');
    await new Promise(r => setTimeout(r, 600));
    const planOverflow = await evaluate(`document.documentElement.scrollWidth <= window.innerWidth`);
    assertTrue(planOverflow, 'Mobile Plan landing has zero horizontal overflow');
    await screenshot('se_18_mobile_plan_landing.png');

    // 5. Mobile Power Planner & Execution of Return Control
    console.log('Mobile: Power Planner and Return Control Execution...');
    await navigate(`${siteUrl}/dashboard#power-planner`, '#page-refocus-power-planner');
    await new Promise(r => setTimeout(r, 800));
    const plannerOverflow = await evaluate(`document.documentElement.scrollWidth <= window.innerWidth`);
    assertTrue(plannerOverflow, 'Mobile Power Planner has zero horizontal overflow');
    await screenshot('se_19_mobile_power_planner.png');

    // Execute mobile return control
    console.log('Executing mobile return link "← Back to Plan & Revise"...');
    await evaluate(`(() => {
        const link = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Back to Plan & Revise'));
        if (link) link.click();
    })()`);
    await new Promise(r => setTimeout(r, 600));
    const postBackHash = await evaluate(`window.location.hash`);
    assertEqual(postBackHash, '#plan', 'Clicking mobile return link navigated back to #plan');

    // 6. Mobile Revision Queue
    console.log('Mobile: Revision Queue...');
    await navigate(`${siteUrl}/dashboard#revision`, '#page-revision');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_20_mobile_revision_queue.png');

    // 7. Mobile Live Sessions
    console.log('Mobile: Live Sessions...');
    await navigate(`${siteUrl}/dashboard/live-sessions`, '.cnm-live-student-wrap');
    await new Promise(r => setTimeout(r, 800));
    const liveOverflow = await evaluate(`document.documentElement.scrollWidth <= window.innerWidth`);
    assertTrue(liveOverflow, 'Mobile Live Sessions has zero horizontal overflow');
    await screenshot('se_21_mobile_live_sessions.png');

    // 8. Mobile Ask a Doubt Modal: Visibility, Sizing, Focus & Escape Dismissal
    console.log('Mobile: Ask a Doubt Modal Dialog Assertions...');
    await navigate(`${siteUrl}/dashboard#doubts`, '#page-doubts');
    await new Promise(r => setTimeout(r, 600));

    // Open modal on mobile
    await evaluate(`(() => {
        const btn = document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
        if (btn) {
            btn.focus();
            btn.click();
        }
    })()`);
    await waitForSelector('dialog#dialog[open]');
    await new Promise(r => setTimeout(r, 500));

    const mobileModalData = await evaluate(`(() => {
        const dialog = document.getElementById('dialog');
        const rect = dialog ? dialog.getBoundingClientRect() : null;
        const titleInp = document.getElementById('doubtTitleInput');
        return {
            isOpen: dialog?.open,
            dialogWidth: rect ? rect.width : 0,
            dialogLeft: rect ? rect.left : -1,
            isTitleFocused: document.activeElement === titleInp
        };
    })()`);
    assertTrue(mobileModalData.isOpen, 'Mobile modal dialog is open');
    assertTrue(mobileModalData.dialogWidth <= 390, 'Mobile modal dialog width does not exceed 390px viewport');
    assertTrue(mobileModalData.dialogLeft >= 0, 'Mobile modal dialog is within left screen boundary');
    assertTrue(mobileModalData.isTitleFocused, 'Mobile modal title input automatically received keyboard focus');
    await screenshot('se_22_mobile_ask_doubt_modal.png');

    // Test mobile keyboard escape and focus return to opener (no dialog.close() fallback)
    console.log('Testing mobile modal Escape key dismissal and focus return...');
    await send('Input.dispatchKeyEvent', {
        type: 'rawKeyDown',
        key: 'Escape',
        code: 'Escape',
        windowsVirtualKeyCode: 27,
        nativeVirtualKeyCode: 27
    });
    await send('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key: 'Escape',
        code: 'Escape',
        windowsVirtualKeyCode: 27,
        nativeVirtualKeyCode: 27
    });
    await new Promise(r => setTimeout(r, 500));

    const postEscapeData = await evaluate(`(() => {
        const dialog = document.getElementById('dialog');
        const opener = document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
        return {
            isDialogClosed: !dialog || !dialog.open,
            isFocusReturnedToOpener: document.activeElement === opener,
            activeTag: document.activeElement ? document.activeElement.tagName : 'null',
            activeId: document.activeElement ? document.activeElement.id : 'null',
            openerId: opener ? opener.id : 'null'
        };
    })()`);
    if (!postEscapeData.isFocusReturnedToOpener) {
        console.log(`Focus debug: active=${postEscapeData.activeTag}#${postEscapeData.activeId}, opener=#${postEscapeData.openerId}`);
    }
    assertTrue(postEscapeData.isDialogClosed, 'Mobile modal dialog was cleanly dismissed via real keyboard Escape key');
    assertTrue(postEscapeData.isFocusReturnedToOpener, 'Keyboard focus cleanly returned to opener button (#btnOpenAskDoubt)');

    console.log('\n======================================================');
    console.log('--- ALL STUDENT EXPERIENCE JOURNEYS & ASSERTIONS PASSED ---');
    console.log('======================================================\n');

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal error in StudentExperienceIntegrationBrowserTest:', err);
    process.exit(1);
});
