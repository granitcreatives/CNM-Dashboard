const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let studentCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let courseId = '';
    let lessonId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (!fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        courseId,
        lessonId,
        hasStudentCookie: !!studentCookie,
        evidenceDir,
        artifactDir
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        '--remote-debugging-port=9230',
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

    await new Promise(r => setTimeout(r, 1500));

    // Connect to CDP
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request('http://127.0.0.1:9230/json/new', { method: 'PUT' }, res => {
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

    async function waitForCondition(conditionExpr, timeoutMs = 12000) {
        const start = Date.now();
        while (Date.now() - start < timeoutMs) {
            try {
                const res = await evalScript(conditionExpr);
                if (res) return res;
            } catch (e) {}
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout waiting for condition: ${conditionExpr}`);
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
        console.log(`[SCREENSHOT] Saved ${filename} to ${evPath} (${buf.length} bytes)`);
    }

    // Set Student Cookie & Desktop Viewport
    console.log(JSON.stringify({ step: 'set_cookie_and_viewport' }));
    await setCookie(studentCookie);
    await setViewport(1440, 900, false);

    // =========================================================================
    // STEP 1: Navigate to Chapter Workspace Lesson Player
    // =========================================================================
    const lessonUrl = `${siteUrl}/dashboard/courses/lesson/${lessonId}`;
    console.log(JSON.stringify({ step: 'navigate_to_lesson', lessonUrl }));
    await send('Page.navigate', { url: lessonUrl });

    await waitForCondition(`document.querySelector('.cnm-lms-player-container') !== null`);
    await new Promise(r => setTimeout(r, 1000));

    // Verify DOM structure
    const initialDomState = await evalScript(`
        (function() {
            var container = document.querySelector('.cnm-lms-player-container');
            var videoContainer = document.getElementById('cnm-video-container');
            var controlsBar = document.querySelector('.cnm-player-controls-bar');
            var videoEl = document.getElementById('cnm-lms-video-element');
            var playBtn = document.getElementById('cnm-btn-toggle-play');
            var speedBtn = document.getElementById('cnm-btn-speed');
            var timeReadout = document.getElementById('cnm-time-readout');
            var momentsSection = document.querySelector('.cnm-saved-moments-section');
            var nextActionCard = document.querySelector('.cnm-next-action-card');
            var heading = document.querySelector('h1') ? document.querySelector('h1').textContent.trim() : '';
            var eyebrow = document.querySelector('.eyebrow') ? document.querySelector('.eyebrow').textContent.trim() : '';

            var vWidth = videoContainer ? videoContainer.clientWidth : 0;
            var vHeight = videoContainer ? videoContainer.clientHeight : 0;
            var ratio = vHeight > 0 ? (vWidth / vHeight) : 0;

            return {
                hasContainer: !!container,
                hasVideoContainer: !!videoContainer,
                hasControlsBar: !!controlsBar,
                hasVideoEl: !!videoEl,
                hasPlayBtn: !!playBtn,
                hasSpeedBtn: !!speedBtn,
                hasTimeReadout: !!timeReadout,
                hasMomentsSection: !!momentsSection,
                hasNextActionCard: !!nextActionCard,
                heading: heading,
                eyebrow: eyebrow,
                viewportRatio: ratio,
                speedText: speedBtn ? speedBtn.textContent.trim() : ''
            };
        })()
    `);

    console.log(JSON.stringify({ step: 'initial_dom_check', initialDomState }));
    if (!initialDomState.hasContainer || !initialDomState.hasVideoContainer || !initialDomState.hasControlsBar) {
        throw new Error('Core Video-Led Chapter Workspace structure missing!');
    }
    if (!initialDomState.eyebrow.includes('RECONNECT')) {
        throw new Error('Program identity RECONNECT missing from workspace header.');
    }

    // Capture Desktop Evidence Screenshot
    console.log(JSON.stringify({ step: 'capture_desktop_screenshot' }));
    await captureScreenshot('chapter_workspace_desktop.png');

    // =========================================================================
    // STEP 2: Playback Controls & Speed Toggle Interaction
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_controls_interaction' }));

    // Click Play/Pause Toggle
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-toggle-play');
            btn.click();
        })()
    `);
    await new Promise(r => setTimeout(r, 400));

    // Cycle Playback Speed to 1.25x
    const speedAfterClick = await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-speed');
            btn.click();
            return btn.textContent.trim();
        })()
    `);
    console.log(JSON.stringify({ step: 'speed_button_click', speedAfterClick }));
    if (speedAfterClick !== '1.25x') {
        throw new Error(`Expected playback speed 1.25x but found: ${speedAfterClick}`);
    }

    // =========================================================================
    // STEP 3: Server-Backed Saved Moment (Bookmark) Capability
    // =========================================================================
    console.log(JSON.stringify({ step: 'save_moment_interaction' }));

    // Click Save Moment button
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-save-moment');
            btn.click();
        })()
    `);

    // Wait for Moment Chip to appear
    await waitForCondition(`document.querySelectorAll('.cnm-moment-chip').length > 0`);
    const momentChipData = await evalScript(`
        (function() {
            var chip = document.querySelector('.cnm-moment-chip');
            if (!chip) return null;
            return {
                id: chip.getAttribute('data-bookmark-id'),
                ts: chip.getAttribute('data-timestamp'),
                text: chip.textContent.trim()
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'moment_chip_created', momentChipData }));
    if (!momentChipData || !momentChipData.text.includes('00:00')) {
        throw new Error('Saved moment chip did not render expected timestamp.');
    }

    // Click moment chip to verify jump interaction
    await evalScript(`
        (function() {
            var chip = document.querySelector('.cnm-moment-chip');
            chip.click();
        })()
    `);
    await new Promise(r => setTimeout(r, 300));

    // =========================================================================
    // STEP 4: Contextual Timestamped Doubt Creation
    // =========================================================================
    console.log(JSON.stringify({ step: 'timestamped_doubt_interaction' }));

    // Open Doubt form
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-toggle-ask-doubt');
            btn.click();
        })()
    `);

    await waitForCondition(`(function() {
        var box = document.getElementById('cnm-doubt-form-box');
        return box && box.style.display !== 'none';
    })()`);

    const doubtContextPill = await evalScript(`
        (function() {
            var pill = document.getElementById('cnm-doubt-context-indicator');
            return pill ? pill.textContent.trim() : '';
        })()
    `);
    console.log(JSON.stringify({ step: 'doubt_context_pill_check', doubtContextPill }));
    if (!doubtContextPill.includes('@ 00:00')) {
        throw new Error(`Doubt context pill failed to lock stable timestamp context. Got: ${doubtContextPill}`);
    }

    // Type Title & Content
    await evalScript(`
        (function() {
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            titleInput.value = 'Inviscid assumption in Bernoulli derivation';
            titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            contentInput.value = 'Why can we neglect viscous shear stress terms when applying conservation of energy along a streamline?';
            contentInput.dispatchEvent(new Event('input', { bubbles: true }));
        })()
    `);

    // Submit Doubt
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-submit-doubt');
            btn.click();
        })()
    `);

    // Wait for server acceptance & success indicator
    await waitForCondition(`(function() {
        var succ = document.getElementById('cnm-doubt-form-success');
        var rows = document.querySelectorAll('.cnm-doubt-row');
        return (succ && succ.style.display !== 'none') || rows.length > 0;
    })()`);

    const submittedDoubtRow = await evalScript(`
        (function() {
            var row = document.querySelector('.cnm-doubt-row');
            return row ? row.textContent.trim() : '';
        })()
    `);
    console.log(JSON.stringify({ step: 'doubt_submitted_and_listed', submittedDoubtRow }));
    if (!submittedDoubtRow.includes('Inviscid assumption')) {
        throw new Error('Submitted doubt failed to render in student doubt list.');
    }

    // =========================================================================
    // STEP 5: Understanding Check (Checkpoint Diagnostic) Flow
    // =========================================================================
    console.log(JSON.stringify({ step: 'checkpoint_diagnostic_interaction' }));

    // Switch to Checkpoint Tab
    await evalScript(`
        (function() {
            var tabBtn = document.getElementById('tab-checkpoint');
            tabBtn.click();
        })()
    `);

    await waitForCondition(`(function() {
        var pane = document.getElementById('pane-checkpoint');
        return pane && pane.style.display !== 'none';
    })()`);

    // Verify Quiz Question Boxes Exist
    const quizQuestionBoxes = await evalScript(`
        (function() {
            var boxes = document.querySelectorAll('.cnm-quiz-question-box');
            return boxes.length;
        })()
    `);
    console.log(JSON.stringify({ step: 'checkpoint_questions_count', count: quizQuestionBoxes }));
    if (quizQuestionBoxes < 2) {
        throw new Error(`Expected at least 2 checkpoint questions, found: ${quizQuestionBoxes}`);
    }

    // Select Answers: Question 1 -> Choice A (Correct), Question 2 -> Choice A (Incorrect deliberate mistake)
    await evalScript(`
        (function() {
            var boxes = document.querySelectorAll('.cnm-quiz-question-box');
            // Q1: Choice A
            var q1Radio = boxes[0].querySelector('input[value="A"]');
            if (q1Radio) {
                q1Radio.checked = true;
                q1Radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
            // Q2: Choice A (Incorrect - test revision queue addition)
            var q2Radio = boxes[1].querySelector('input[value="A"]');
            if (q2Radio) {
                q2Radio.checked = true;
                q2Radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
        })()
    `);

    // Click "Save Progress"
    console.log(JSON.stringify({ step: 'save_checkpoint_progress' }));
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-save-checkpoint-progress');
            btn.click();
        })()
    `);
    await waitForCondition(`(function() {
        var status = document.getElementById('cnm-checkpoint-save-status');
        return status && status.textContent.includes('Progress saved');
    })()`);

    // Click "Submit Checkpoint ->"
    console.log(JSON.stringify({ step: 'submit_checkpoint_evaluation' }));
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-submit-checkpoint');
            btn.click();
        })()
    `);

    // Wait for Results Panel
    await waitForCondition(`(function() {
        var panel = document.getElementById('cnm-checkpoint-results-panel');
        return panel && panel.style.display !== 'none';
    })()`, 14000);

    const checkpointResults = await evalScript(`
        (function() {
            var scoreEl = document.getElementById('cnm-result-score-percent');
            var outcomeEl = document.getElementById('cnm-result-outcome-badge');
            var correctEl = document.getElementById('cnm-result-correct-count');
            var totalEl = document.getElementById('cnm-result-total-count');
            var revBtn = document.querySelector('.cnm-btn-add-revision');

            return {
                score: scoreEl ? scoreEl.textContent.trim() : '',
                outcome: outcomeEl ? outcomeEl.textContent.trim() : '',
                correct: correctEl ? correctEl.textContent.trim() : '',
                total: totalEl ? totalEl.textContent.trim() : '',
                hasRevisionBtn: !!revBtn
            };
        })()
    `);

    console.log(JSON.stringify({ step: 'checkpoint_results_panel_assert', checkpointResults }));
    if (checkpointResults.score !== '50' || !checkpointResults.outcome.includes('NEEDS REVIEW')) {
        throw new Error(`Unexpected checkpoint result: ${JSON.stringify(checkpointResults)}`);
    }

    // Add Mistake to Spaced Revision Queue
    console.log(JSON.stringify({ step: 'add_mistake_to_revision_queue' }));
    await evalScript(`
        (function() {
            var revBtn = document.querySelector('.cnm-btn-add-revision');
            if (revBtn) revBtn.click();
        })()
    `);

    await waitForCondition(`(function() {
        var revBtn = document.querySelector('.cnm-btn-add-revision');
        return revBtn && (revBtn.textContent.includes('Added to Revision') || revBtn.textContent.includes('Already in Revision'));
    })()`);

    // =========================================================================
    // STEP 6: Next Learning Action Assertion
    // =========================================================================
    console.log(JSON.stringify({ step: 'next_learning_action_assert' }));
    const nextActionState = await evalScript(`
        (function() {
            var card = document.querySelector('.cnm-next-action-card');
            if (!card) return null;
            var link = card.querySelector('a.btn');
            return {
                text: card.textContent.trim(),
                href: link ? link.getAttribute('href') : ''
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'next_action_card_data', nextActionState }));
    if (!nextActionState || !nextActionState.href) {
        throw new Error('Next Learning Action card is missing or lacks target URL.');
    }

    // =========================================================================
    // STEP 7: Mobile Viewport & Responsiveness Check (390x844)
    // =========================================================================
    console.log(JSON.stringify({ step: 'mobile_viewport_assertion' }));
    await setViewport(390, 844, true);
    await new Promise(r => setTimeout(r, 400));

    const mobileCheck = await evalScript(`
        (function() {
            var scrollW = document.documentElement.scrollWidth;
            var innerW = window.innerWidth;
            var drawer = document.querySelector('.cnm-chapter-outline-drawer');
            var desktopNav = document.querySelector('.cnm-desktop-chapter-nav');
            var desktopNavDisplay = desktopNav ? window.getComputedStyle(desktopNav).display : 'none';
            var drawerDisplay = drawer ? window.getComputedStyle(drawer).display : 'none';

            return {
                scrollWidth: scrollW,
                innerWidth: innerW,
                fitsWithinViewport: scrollW <= innerW,
                drawerDisplay: drawerDisplay,
                desktopNavDisplay: desktopNavDisplay
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'mobile_overflow_and_drawer_check', mobileCheck }));

    if (!mobileCheck.fitsWithinViewport) {
        throw new Error(`Mobile horizontal clipping detected! scrollWidth (${mobileCheck.scrollWidth}) > innerWidth (${mobileCheck.innerWidth})`);
    }
    if (mobileCheck.desktopNavDisplay !== 'none') {
        throw new Error(`Desktop chapter nav is not hidden on mobile! display: ${mobileCheck.desktopNavDisplay}`);
    }

    // Expand mobile outline drawer
    await evalScript(`
        (function() {
            var drawer = document.querySelector('.cnm-chapter-outline-drawer');
            if (drawer) drawer.open = true;
        })()
    `);
    await new Promise(r => setTimeout(r, 300));

    // Capture Mobile Evidence Screenshot
    console.log(JSON.stringify({ step: 'capture_mobile_screenshot' }));
    await captureScreenshot('chapter_workspace_mobile.png');

    console.log(JSON.stringify({
        step: 'success',
        status: 'ALL_CHAPTER_WORKSPACE_CHECKS_PASSED'
    }));

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Real Browser Journey Failed:', err);
    process.exit(1);
});
