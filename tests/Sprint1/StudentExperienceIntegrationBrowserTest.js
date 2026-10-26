const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let adminCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\student_experience_evidence';
    let port = '9288';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--port') port = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        hasAdminCookie: !!adminCookie,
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

    // Set auth cookies for Founder / Admin
    await setCookies(adminCookie);

    console.log('\n======================================================');
    console.log('--- STARTING STUDENT EXPERIENCE INTEGRATION TESTS ---');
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
    console.log('Clicking Learn tab in sidebar...');
    await evaluate(`window.cnmNavigateTo('learn')`);
    await waitForSelector('#page-learn');
    await new Promise(r => setTimeout(r, 400));

    // 3. Navigate to Full Catalogue
    console.log('Navigating to full Learn catalogue...');
    await navigate(`${siteUrl}/dashboard/courses`, '.cnm-lms-catalogue-container');
    await new Promise(r => setTimeout(r, 800));

    // Verify catalogue sections and empty course state
    const catData = await evaluate(`(() => {
        const enrolledHead = Array.from(document.querySelectorAll('h2')).find(h => h.textContent.includes('Enrolled Learning'));
        const exploreHead = Array.from(document.querySelectorAll('h2')).find(h => h.textContent.includes('Explore Catalogue') || h.textContent.includes('All Courses'));
        const emptyCourseCard = document.querySelector('[data-course-id="192"]');
        const emptyCourseNote = emptyCourseCard ? emptyCourseCard.querySelector('.mini')?.textContent : '';
        return {
            hasEnrolledHead: !!enrolledHead,
            hasExploreHead: !!exploreHead,
            hasCourse192: !!emptyCourseCard,
            course192Note: emptyCourseNote
        };
    })()`);
    console.log('Catalogue evaluation:', JSON.stringify(catData));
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
    console.log('Empty course outline evaluation:', JSON.stringify(emptyOutlineData));
    await screenshot('se_02_empty_course_outline_desktop.png');

    // Visit Founder Demo course 292 outline
    console.log('Navigating to Founder Demo course 292 outline...');
    await navigate(`${siteUrl}/dashboard/courses/292`, '.card');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_03_course_outline_desktop.png');

    // Navigate to Lesson 436
    console.log('Navigating to Lesson 436 Player...');
    await navigate(`${siteUrl}/dashboard/courses/lesson/436`, '#cnm-lms-video-element');
    await new Promise(r => setTimeout(r, 1000));
    const playerData = await evaluate(`(() => {
        const returnLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Course Outline'));
        const video = document.getElementById('cnm-lms-video-element');
        return {
            hasReturnLink: !!returnLink,
            returnHref: returnLink ? returnLink.getAttribute('href') : '',
            hasVideo: !!video,
            title: document.title
        };
    })()`);
    console.log('Lesson player evaluation:', JSON.stringify(playerData));
    await screenshot('se_04_lesson_player_desktop.png');

    // Click return link to go back to course outline
    console.log('Clicking return link to course outline...');
    await evaluate(`(() => {
        const returnLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Course Outline'));
        if (returnLink) returnLink.click();
    })()`);
    await new Promise(r => setTimeout(r, 1000));

    // --- Journey 2: Plan -> existing planner -> save -> reload ---
    console.log('\n--- Journey 2: Plan & Power Planner Destinations ---');
    await navigate(`${siteUrl}/dashboard#plan`, '#page-plan');
    await new Promise(r => setTimeout(r, 600));

    const planGateways = await evaluate(`(() => {
        const cards = Array.from(document.querySelectorAll('.card'));
        const hasPlannerCard = cards.some(c => c.textContent.includes('Weekly Power Planner'));
        const hasLedgerCard = cards.some(c => c.textContent.includes('Learning Ledger'));
        return { hasPlannerCard, hasLedgerCard };
    })()`);
    console.log('Plan gateways evaluation:', JSON.stringify(planGateways));
    await screenshot('se_05_plan_landing_desktop.png');

    // Switch to Weekly Power Planner
    console.log('Switching to Weekly Power Planner...');
    await evaluate(`window.cnmNavigateTo('power-planner')`);
    await waitForSelector('#page-refocus-power-planner');
    await new Promise(r => setTimeout(r, 800));

    const plannerCheck = await evaluate(`(() => {
        const returnLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Back to Plan & Revise'));
        const container = document.getElementById('refocusPlannerWrapper');
        return {
            hasReturnLink: !!returnLink,
            hasWrapper: !!container
        };
    })()`);
    console.log('Power Planner evaluation:', JSON.stringify(plannerCheck));
    await screenshot('se_06_power_planner_desktop.png');

    // Reload page to verify persistence and reload state
    console.log('Reloading page with #power-planner hash...');
    await navigate(`${siteUrl}/dashboard#power-planner`, '#page-refocus-power-planner');
    await new Promise(r => setTimeout(r, 800));
    await screenshot('se_07_power_planner_reloaded_desktop.png');

    // Test Learning Ledger Gateway Navigation
    console.log('Navigating to Learning Ledger...');
    await evaluate(`window.cnmNavigateTo('journey')`);
    await waitForSelector('#page-refocus-ledger');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_08_learning_ledger_desktop.png');

    // --- Journey 3: Revision -> due item -> review -> remaining queue ---
    console.log('\n--- Journey 3: Revision Due Item & Remaining Queue ---');
    await navigate(`${siteUrl}/dashboard#revision`, '#page-revision');
    await new Promise(r => setTimeout(r, 800));

    const revInitData = await evaluate(`(() => {
        const badge = document.getElementById('remainingQueueBadge');
        const queueSection = document.getElementById('remainingReviewQueueSection');
        const recallBtns = document.querySelectorAll('[data-action="record-recall"]');
        return {
            queueCount: badge ? badge.textContent.trim() : '0',
            hasQueueSection: !!queueSection,
            recallBtnCount: recallBtns.length
        };
    })()`);
    console.log('Revision initial evaluation:', JSON.stringify(revInitData));
    await screenshot('se_09_revision_due_item_desktop.png');

    // Record recall on due item
    console.log('Recording recall on active due item...');
    await evaluate(`(() => {
        const btn = document.querySelector('[data-action="record-recall"][data-result="recalled_independently"]') ||
                    document.querySelector('[data-action="record-recall"]');
        if (btn) btn.click();
    })()`);
    await new Promise(r => setTimeout(r, 1200));

    const revAfterData = await evaluate(`(() => {
        const badge = document.getElementById('remainingQueueBadge');
        const feedback = document.getElementById('recallFeedbackToast');
        return {
            queueCount: badge ? badge.textContent.trim() : '0',
            feedbackText: feedback ? feedback.textContent.trim() : ''
        };
    })()`);
    console.log('Revision after review evaluation:', JSON.stringify(revAfterData));
    await screenshot('se_10_revision_reviewed_remaining_desktop.png');

    // --- Journey 4: Live Sessions -> session details ---
    console.log('\n--- Journey 4: Live Sessions Shell & Details Modal ---');
    await navigate(`${siteUrl}/dashboard/live-sessions`, '.cnm-live-student-wrap');
    await new Promise(r => setTimeout(r, 800));

    const sessionsCheck = await evaluate(`(() => {
        const shell = document.querySelector('.cnm-student-app');
        const cards = document.querySelectorAll('.card');
        const headerTitle = document.querySelector('h1')?.textContent.trim();
        return {
            hasShell: !!shell,
            cardCount: cards.length,
            headerTitle
        };
    })()`);
    console.log('Live Sessions evaluation:', JSON.stringify(sessionsCheck));
    await screenshot('se_11_live_sessions_shell_desktop.png');

    // Open session details / resources modal for Session 177
    console.log('Opening session details / resources modal...');
    await evaluate(`(() => {
        const btn = document.getElementById('btnResources_177') ||
                    Array.from(document.querySelectorAll('button')).find(b => b.textContent.includes('Resources') || b.textContent.includes('Details'));
        if (btn) {
            btn.click();
        } else if (typeof viewResources === 'function') {
            viewResources(177);
        }
    })()`);
    await new Promise(r => setTimeout(r, 800));
    await screenshot('se_12_live_session_modal_desktop.png');

    // Close modal
    await evaluate(`(() => {
        if (typeof closeResourceModal === 'function') {
            closeResourceModal();
        } else {
            const modal = document.getElementById('studentResourceModal');
            if (modal) modal.style.display = 'none';
        }
    })()`);
    await new Promise(r => setTimeout(r, 400));

    // --- Journey 5: My Doubts -> open form -> submit -> persisted detail ---
    console.log('\n--- Journey 5: My Doubts Modal & Persisted Detail ---');
    await navigate(`${siteUrl}/dashboard#doubts`, '#page-doubts');
    await new Promise(r => setTimeout(r, 800));

    // Click + Ask a question button
    console.log('Clicking "+ Ask a question" button...');
    await evaluate(`(() => {
        const btn = document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
        if (btn) btn.click();
    })()`);
    await waitForSelector('dialog#dialog[open]');
    await new Promise(r => setTimeout(r, 500));

    const doubtModalData = await evaluate(`(() => {
        const dialog = document.getElementById('dialog');
        const select = document.getElementById('doubtCourseLessonSelect');
        const titleInp = document.getElementById('doubtTitleInput');
        const isFocused = document.activeElement === titleInp;
        return {
            isOpen: dialog?.open,
            optionsCount: select ? select.options.length : 0,
            firstOption: select && select.options.length > 0 ? select.options[0].text : '',
            isTitleFocused: isFocused
        };
    })()`);
    console.log('Doubt modal evaluation:', JSON.stringify(doubtModalData));
    await screenshot('se_13_my_doubts_form_open_desktop.png');

    // Fill doubt form and submit
    console.log('Submitting academic doubt form...');
    await evaluate(`(() => {
        const titleInp = document.getElementById('doubtTitleInput');
        const contentInp = document.getElementById('doubtContentInput');
        if (titleInp) titleInp.value = 'SE Integration Test Doubt: Resolving inclined plane friction forces [SE Test]';
        if (contentInp) contentInp.value = 'Detailed explanation of normal force component balance on a 30-degree incline with static vs kinetic transitions.';
        const submitBtn = document.getElementById('btnSubmitDoubt');
        if (submitBtn) submitBtn.click();
    })()`);
    await new Promise(r => setTimeout(r, 2000));

    const doubtsPersisted = await evaluate(`(() => {
        const cards = document.querySelectorAll('.doubt-card');
        const titles = Array.from(cards).map(c => c.querySelector('h3')?.textContent.trim());
        const hasSubmitted = titles.some(t => t && t.includes('Resolving inclined plane friction forces'));
        return {
            totalDoubts: cards.length,
            hasSubmittedDoubt: hasSubmitted,
            titles
        };
    })()`);
    console.log('Doubts persisted evaluation:', JSON.stringify(doubtsPersisted));
    await screenshot('se_14_my_doubts_persisted_detail_desktop.png');

    // ------------------------------------------------------------------------
    // SECTION 2: MOBILE EXPERIENCES (390x844)
    // ------------------------------------------------------------------------
    console.log('\n--- Section 2: Mobile Viewport Tests (390x844) ---');
    await setViewport(390, 844, true);

    // 1. Mobile Catalogue
    console.log('Mobile: Learn catalogue...');
    await navigate(`${siteUrl}/dashboard/courses`, '.cnm-lms-catalogue-container');
    await new Promise(r => setTimeout(r, 600));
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
    await screenshot('se_18_mobile_plan_landing.png');

    // 5. Mobile Power Planner
    console.log('Mobile: Power Planner...');
    await navigate(`${siteUrl}/dashboard#power-planner`, '#page-refocus-power-planner');
    await new Promise(r => setTimeout(r, 800));
    await screenshot('se_19_mobile_power_planner.png');

    // 6. Mobile Revision Queue
    console.log('Mobile: Revision Queue...');
    await navigate(`${siteUrl}/dashboard#revision`, '#page-revision');
    await new Promise(r => setTimeout(r, 600));
    await screenshot('se_20_mobile_revision_queue.png');

    // 7. Mobile Live Sessions
    console.log('Mobile: Live Sessions...');
    await navigate(`${siteUrl}/dashboard/live-sessions`, '.cnm-live-student-wrap');
    await new Promise(r => setTimeout(r, 800));
    await screenshot('se_21_mobile_live_sessions.png');

    // 8. Mobile Ask a Doubt Modal
    console.log('Mobile: Ask a Doubt Dialog...');
    await navigate(`${siteUrl}/dashboard#doubts`, '#page-doubts');
    await new Promise(r => setTimeout(r, 600));
    await evaluate(`(() => {
        const btn = document.getElementById('btnOpenAskDoubt') || document.querySelector('[data-action="ask"]');
        if (btn) btn.click();
    })()`);
    await waitForSelector('dialog#dialog[open]');
    await new Promise(r => setTimeout(r, 500));
    await screenshot('se_22_mobile_ask_doubt_modal.png');

    // Close modal
    await evaluate(`document.getElementById('dialog')?.close()`);

    console.log('\n======================================================');
    console.log('--- ALL STUDENT EXPERIENCE BROWSER JOURNEYS COMPLETED ---');
    console.log('======================================================\n');

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal error in StudentExperienceIntegrationBrowserTest:', err);
    process.exit(1);
});
