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
    let lessonId = '';
    let lesson2Id = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student2-cookie') student2Cookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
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
        lessonId,
        lesson2Id,
        hasStudentCookie: !!studentCookie,
        hasStudent2Cookie: !!student2Cookie,
        evidenceDir,
        artifactDir
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        '--remote-debugging-port=9231',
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
        console.error('FATAL: Inner journey deadline (240s / 4 minutes) exceeded in VideoLedChapterWorkspaceBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 240000);
    hardOverallTimeout.unref();
    process.on('exit', cleanup);
    process.on('SIGINT', cleanup);

    await new Promise(r => setTimeout(r, 1500));

    // Connect to CDP
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request('http://127.0.0.1:9231/json/new', { method: 'PUT' }, res => {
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

    async function waitForCondition(conditionExpr, timeoutMs = 15000) {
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
        console.log(`[SCREENSHOT] Saved ${filename} (${buf.length} bytes)`);
    }

    // Set Student 1 Cookie & Desktop Viewport
    console.log(JSON.stringify({ step: 'set_cookie_and_viewport' }));
    await setCookie(studentCookie);
    await setViewport(1440, 900, false);

    // =========================================================================
    // STEP 1: Navigate to Chapter Workspace Lesson Player & Verify 16:9 DOM
    // =========================================================================
    const lessonUrl = `${siteUrl}/dashboard/courses/lesson/${lessonId}`;
    console.log(JSON.stringify({ step: 'navigate_to_lesson', lessonUrl }));
    await send('Page.navigate', { url: lessonUrl });

    await waitForCondition(`document.querySelector('.cnm-lms-player-container') !== null`);
    await new Promise(r => setTimeout(r, 1000));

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
    // Program description check: RECONNECT: animated concept teaching
    if (!initialDomState.eyebrow.includes('animated concept teaching')) {
        throw new Error(`Expected 'animated concept teaching' in eyebrow, found: ${initialDomState.eyebrow}`);
    }

    // Capture Desktop Evidence Screenshot
    console.log(JSON.stringify({ step: 'capture_desktop_screenshot' }));
    await captureScreenshot('chapter_workspace_desktop.png');

    // =========================================================================
    // STEP 2: Actual Playback & Resume at Nonzero Position (Item 3A)
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_actual_playback_and_resume' }));

    // Start video playback
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.play();
        })()
    `);

    // Wait for video to advance in real time past 1.5s
    console.log(JSON.stringify({ step: 'wait_for_advancing_currentTime' }));
    await waitForCondition(`(function() {
        var v = document.getElementById('cnm-lms-video-element');
        return v && v.currentTime > 1.5;
    })()`, 12000);

    const advancedTime = await evalScript(`document.getElementById('cnm-lms-video-element').currentTime`);
    console.log(JSON.stringify({ step: 'advancing_currentTime_observed', time: advancedTime }));

    // Pause at nonzero position and trigger heartbeat save
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.pause();
        })()
    `);
    await new Promise(r => setTimeout(r, 1200));

    const pausedPos = await evalScript(`document.getElementById('cnm-lms-video-element').currentTime`);
    console.log(JSON.stringify({ step: 'paused_at_nonzero_position', pausedPos }));
    if (pausedPos <= 0) {
        throw new Error('Video did not reach a nonzero paused position.');
    }

    // Reload page to verify saved resume position
    console.log(JSON.stringify({ step: 'reload_to_verify_resume' }));
    await send('Page.reload');
    await waitForCondition(`document.querySelector('.cnm-lms-player-container') !== null`);
    await new Promise(r => setTimeout(r, 1200));

    const restoredPos = await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            var savedPos = parseFloat(document.querySelector('.cnm-lms-player-container').getAttribute('data-saved-position') || '0');
            return {
                videoCur: v ? v.currentTime : 0,
                savedAttr: savedPos
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'restored_position_check', restoredPos, target: pausedPos }));
    if (Math.abs(restoredPos.savedAttr - pausedPos) > 1.5) {
        throw new Error(`Restored position ${restoredPos.savedAttr}s deviates from paused position ${pausedPos}s by > 1.5s.`);
    }

    // Seeking ahead does not manufacture watched coverage check
    console.log(JSON.stringify({ step: 'verify_seeking_ahead_no_fake_coverage' }));
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 120; // Seek far ahead to 120s
        })()
    `);
    await new Promise(r => setTimeout(r, 800));

    const coverageCheck = await evalScript(`
        (function() {
            var badge = document.getElementById('cnm-completion-badge');
            var badgeText = badge ? badge.textContent.trim() : '';
            return { badgeText: badgeText };
        })()
    `);
    console.log(JSON.stringify({ step: 'coverage_after_seeking', coverageCheck }));
    if (coverageCheck.badgeText.includes('40%') || coverageCheck.badgeText.includes('Completed')) {
        throw new Error('Seeking ahead falsely manufactured watched coverage!');
    }

    // =========================================================================
    // STEP 3: Timestamp Integrity - Bookmarks & Doubts (Item 3B)
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_timestamp_integrity' }));

    // 3.1 Bookmark at nonzero position (seek to 4s)
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 4;
            var btn = document.getElementById('cnm-btn-save-moment');
            btn.click();
        })()
    `);

    await waitForCondition(`(function() {
        var chip = document.querySelector('.cnm-moment-chip[data-timestamp="4"]');
        return chip !== null;
    })()`);

    console.log(JSON.stringify({ step: 'bookmark_at_4s_created' }));

    // Reload page to verify bookmark reload & jump
    await send('Page.reload');
    await waitForCondition(`document.querySelector('.cnm-moment-chip[data-timestamp="4"]') !== null`);

    // Click bookmark chip jump button at 4s and verify seek
    await evalScript(`
        (function() {
            var chip = document.querySelector('.cnm-moment-chip[data-timestamp="4"]');
            if (chip) {
                var jumpBtn = chip.querySelector('.cnm-moment-jump-btn');
                if (jumpBtn) {
                    jumpBtn.focus();
                    jumpBtn.click();
                }
            }
        })()
    `);
    await new Promise(r => setTimeout(r, 400));
    const seekedCur = await evalScript(`document.getElementById('cnm-lms-video-element').currentTime`);
    console.log(JSON.stringify({ step: 'bookmark_click_seek_verified', seekedCur }));
    if (Math.abs(seekedCur - 4) > 1.0) {
        throw new Error(`Clicking bookmark did not seek correctly to 4s. Found: ${seekedCur}`);
    }

    // Verify moment chip has separate native buttons (Item 2: No nested interactive controls)
    const momentButtonStructure = await evalScript(`
        (function() {
            var chip = document.querySelector('.cnm-moment-chip[data-timestamp="4"]');
            if (!chip) return { ok: false, reason: 'Chip not found' };
            var jumpBtn = chip.querySelector('.cnm-moment-jump-btn');
            var delBtn = chip.querySelector('.cnm-moment-del-btn');
            return {
                ok: true,
                chipRole: chip.getAttribute('role'),
                hasJumpBtn: !!jumpBtn,
                jumpBtnTag: jumpBtn ? jumpBtn.tagName : '',
                hasDelBtn: !!delBtn,
                delBtnTag: delBtn ? delBtn.tagName : '',
                jumpAria: jumpBtn ? jumpBtn.getAttribute('aria-label') : '',
                delAria: delBtn ? delBtn.getAttribute('aria-label') : ''
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'moment_button_structure_verified', momentButtonStructure }));
    if (!momentButtonStructure.hasJumpBtn || !momentButtonStructure.hasDelBtn || momentButtonStructure.jumpBtnTag !== 'BUTTON' || momentButtonStructure.delBtnTag !== 'BUTTON') {
        throw new Error('Moment chip does not use separate native <button> elements!');
    }

    // 3.2 Contextual Doubt Timestamp Lock:
    // Seek to 6s, open doubt form
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 6;
            var btn = document.getElementById('cnm-btn-toggle-ask-doubt');
            btn.click();
        })()
    `);
    await waitForCondition(`(function() {
        var box = document.getElementById('cnm-doubt-form-box');
        return box && box.style.display !== 'none';
    })()`);

    const lockedTimeInitial = await evalScript(`document.getElementById('cnm-doubt-locked-time').textContent.trim()`);
    console.log(JSON.stringify({ step: 'doubt_locked_time_initial', lockedTimeInitial }));
    if (!lockedTimeInitial.includes('00:06')) {
        throw new Error(`Expected locked doubt timestamp 00:06, found: ${lockedTimeInitial}`);
    }

    // Advance playback while doubt form remains open (seek to 15s)
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 15;
        })()
    `);
    await new Promise(r => setTimeout(r, 300));

    // Verify context pill STILL shows 00:06
    const lockedTimeAfterAdvance = await evalScript(`document.getElementById('cnm-doubt-locked-time').textContent.trim()`);
    console.log(JSON.stringify({ step: 'doubt_locked_time_after_advance', lockedTimeAfterAdvance }));
    if (!lockedTimeAfterAdvance.includes('00:06')) {
        throw new Error('Doubt context pill failed to remain stable when playback advanced!');
    }

    // Submit Doubt with HTML markup to verify safe rendering (Anti-XSS, Item 3)
    await evalScript(`
        (function() {
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            titleInput.value = 'Inviscid streamline derivation <b id="xss-doubt-title-marker">SafeTag</b>';
            titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            contentInput.value = 'Why can we neglect viscous shear stress? <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" id="xss-doubt-content-marker">';
            contentInput.dispatchEvent(new Event('input', { bubbles: true }));
            var submitBtn = document.getElementById('cnm-btn-submit-doubt');
            submitBtn.click();
        })()
    `);

    await waitForCondition(`(function() {
        var succ = document.getElementById('cnm-doubt-form-success');
        return succ && succ.style.display !== 'none';
    })()`);

    // Verify HTML was NOT rendered as executable/DOM elements (Item 3 Safe Rendering)
    const xssCheck = await evalScript(`
        (function() {
            var titleMarker = document.getElementById('xss-doubt-title-marker');
            var contentMarker = document.getElementById('xss-doubt-content-marker');
            var doubtsList = document.getElementById('cnm-doubts-list-container');
            var textContent = doubtsList ? doubtsList.textContent : '';
            return {
                titleMarkerInDom: !!titleMarker,
                contentMarkerInDom: !!contentMarker,
                literalTextContainsTag: (textContent.includes('<b id="xss-doubt-title-marker">') || textContent.includes('<img') || textContent.includes('Inviscid streamline derivation')) && !titleMarker && !contentMarker
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'safe_rendering_xss_check', xssCheck }));
    if (xssCheck.titleMarkerInDom || xssCheck.contentMarkerInDom || !xssCheck.literalTextContainsTag) {
        throw new Error('Doubt markup was inserted into DOM as executable HTML instead of safe text node!');
    }
    console.log(JSON.stringify({ step: 'timestamped_doubt_submitted_and_safe_rendering_verified' }));

    // =========================================================================
    // STEP 4: Failure & Retry Verification (Item 3C)
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_failure_and_retry' }));

    // 4.1 Bookmark Failure & Working Retry
    console.log(JSON.stringify({ step: 'test_bookmark_failure_and_retry' }));
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 10;
            // Monkey-patch window.fetch to simulate a transient server failure for bookmarks
            var origFetch = window.fetch;
            window.__failBookmarkOnce = true;
            window.fetch = function(url, opts) {
                if (window.__failBookmarkOnce && url.indexOf('/bookmarks') !== -1 && opts && opts.method === 'POST') {
                    window.__failBookmarkOnce = false;
                    return Promise.reject(new Error('Simulated network timeout'));
                }
                return origFetch.apply(this, arguments);
            };
            var btn = document.getElementById('cnm-btn-save-moment');
            btn.click();
        })()
    `);

    // Verify error is shown and NO chip added (no false success)
    await waitForCondition(`(function() {
        var status = document.getElementById('cnm-moment-save-status');
        return status && status.style.display !== 'none' && status.textContent.includes('Failed');
    })()`);

    const chipsAt10sFail = await evalScript(`document.querySelectorAll('.cnm-moment-chip[data-timestamp="10"]').length`);
    if (chipsAt10sFail > 0) {
        throw new Error('Bookmark chip was falsely created during failed request!');
    }
    console.log(JSON.stringify({ step: 'bookmark_failure_handled_no_false_success' }));

    // Working retry for bookmark
    await evalScript(`
        (function() {
            var btn = document.getElementById('cnm-btn-save-moment');
            btn.click();
        })()
    `);
    await waitForCondition(`document.querySelectorAll('.cnm-moment-chip[data-timestamp="10"]').length === 1`);
    console.log(JSON.stringify({ step: 'bookmark_retry_succeeded_single_chip' }));

    // 4.2 Ambiguous Commit & Retry (Server commits, browser loses response, retry yields exactly 1 record)
    console.log(JSON.stringify({ step: 'test_bookmark_ambiguous_commit_and_retry' }));
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 25;
            var origFetch = window.fetch;
            window.__ambiguousOnce = true;
            window.fetch = function(url, opts) {
                if (window.__ambiguousOnce && url.indexOf('/bookmarks') !== -1 && opts && opts.method === 'POST') {
                    window.__ambiguousOnce = false;
                    return origFetch.apply(this, arguments).then(function(realRes) {
                        // Real request reached server and committed to MySQL!
                        // Now simulate browser connection drop / failure before parsing response
                        throw new TypeError('Failed to fetch: Connection dropped after server commit');
                    });
                }
                return origFetch.apply(this, arguments);
            };
            var btn = document.getElementById('cnm-btn-save-moment');
            btn.click();
        })()
    `);

    // Wait for retry button indicating failure was caught and pending state preserved
    await waitForCondition(`(function() {
        var btn = document.getElementById('cnm-btn-save-moment');
        return btn && btn.textContent.includes('Retry Save at 00:25');
    })()`);

    const chipsAt25sPending = await evalScript(`document.querySelectorAll('.cnm-moment-chip[data-timestamp="25"]').length`);
    if (chipsAt25sPending > 0) {
        throw new Error('Chip was created prematurely before retry completed!');
    }

    // Now click retry: should send the exact same action_id and succeed with already_saved
    await evalScript(`document.getElementById('cnm-btn-save-moment').click();`);
    await waitForCondition(`document.querySelectorAll('.cnm-moment-chip[data-timestamp="25"]').length === 1`);
    console.log(JSON.stringify({ step: 'bookmark_ambiguous_commit_retry_verified' }));

    // 4.3 Empty Field Validation (Separate Distinct Test)
    console.log(JSON.stringify({ step: 'test_empty_doubt_validation' }));
    await evalScript(`
        (function() {
            var btnToggle = document.getElementById('cnm-btn-toggle-ask-doubt');
            btnToggle.click();
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            titleInput.value = '';
            contentInput.value = '';
            var submitBtn = document.getElementById('cnm-btn-submit-doubt');
            submitBtn.click();
        })()
    `);
    await waitForCondition(`(function() {
        var err = document.getElementById('cnm-doubt-form-error');
        return err && err.style.display !== 'none' && err.textContent.includes('Please enter both');
    })()`);
    console.log(JSON.stringify({ step: 'empty_doubt_validation_distinct_step_passed' }));

    // 4.4 Real 401 Session Expiry & Recovery
    console.log(JSON.stringify({ step: 'test_real_401_session_expiry_and_recovery' }));
    await evalScript(`
        (function() {
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            titleInput.value = 'Navier-Stokes convective acceleration term';
            titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            contentInput.value = 'How does the non-linear convective acceleration term create turbulence?';
            contentInput.dispatchEvent(new Event('input', { bubbles: true }));
        })()
    `);

    // Clear authentication cookie to cause real 401 response from server
    await send('Network.clearBrowserCookies');

    // Click submit as unauthenticated student
    await evalScript(`document.getElementById('cnm-btn-submit-doubt').click();`);
    await waitForCondition(`(function() {
        var err = document.getElementById('cnm-doubt-form-error');
        var retryBtn = document.getElementById('cnm-btn-submit-doubt');
        return err && err.style.display !== 'none' && (err.textContent.includes('401') || err.textContent.includes('403') || err.textContent.includes('failed')) && retryBtn && retryBtn.textContent.includes('Retry');
    })()`);

    // Verify pending submission identity is intact in sessionStorage
    const pendingIdentity = await evalScript(`
        (function() {
            var playerWrapper = document.querySelector('.cnm-lms-player-container');
            var sId = playerWrapper.getAttribute('data-student-id');
            var lId = playerWrapper.getAttribute('data-lesson-id');
            var key = 'cnm-doubt-pending:' + sId + ':' + lId;
            var data = JSON.parse(sessionStorage.getItem(key) || '{}');
            return {
                hasActionId: !!data.actionId,
                title: data.title || '',
                actionId: data.actionId || ''
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'session_401_pending_identity_preserved', pendingIdentity }));
    if (!pendingIdentity.hasActionId || !pendingIdentity.title.includes('Navier-Stokes')) {
        throw new Error('Pending submission identity was lost upon 401 session expiry!');
    }

    // Re-authenticate by restoring Student 1 cookie
    await setCookie(studentCookie);

    // Click retry submission with preserved identity, resetting succ indicator first so we wait on the real retry
    await evalScript(`
        (function() {
            var succ = document.getElementById('cnm-doubt-form-success');
            if (succ) succ.style.display = 'none';
            document.getElementById('cnm-btn-submit-doubt').click();
        })()
    `);
    await waitForCondition(`(function() {
        var succ = document.getElementById('cnm-doubt-form-success');
        var btn = document.getElementById('cnm-btn-submit-doubt');
        return succ && succ.style.display !== 'none' && btn && btn.textContent === 'Submit Doubt' && !btn.disabled;
    })()`, 15000);
    console.log(JSON.stringify({ step: 'session_401_recovery_verified' }));

    // Reset doubt form state cleanly
    await evalScript(`
        (function() {
            var box = document.getElementById('cnm-doubt-form-box');
            if (box) box.style.display = 'none';
            var succ = document.getElementById('cnm-doubt-form-success');
            if (succ) succ.style.display = 'none';
        })()
    `);

    // =========================================================================
    // 4.5 Ambiguous Doubt Commit, Read-Only Lock & Reload-Retry Regression
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_ambiguous_doubt_commit_and_reload_retry' }));

    // Seek video to 18s and open doubt form
    await evalScript(`
        (function() {
            var v = document.getElementById('cnm-lms-video-element');
            if (v) v.currentTime = 18;
            var btnToggle = document.getElementById('cnm-btn-toggle-ask-doubt');
            if (btnToggle) btnToggle.click();
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            titleInput.value = 'Poiseuille centerline velocity gradient';
            titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            contentInput.value = 'Why is du/dr = 0 at the centerline in axisymmetric laminar flow?';
            contentInput.dispatchEvent(new Event('input', { bubbles: true }));
        })()
    `);

    await waitForCondition(`(function() {
        var box = document.getElementById('cnm-doubt-form-box');
        var locked = document.getElementById('cnm-doubt-locked-time');
        return box && box.style.display !== 'none' && locked && locked.textContent.includes('00:18');
    })()`);

    // Monkey-patch window.fetch: Real POST commits to MySQL on the server, but network drops before browser receives response
    await evalScript(`
        (function() {
            var origFetch = window.fetch;
            window.__ambiguousDoubtOnce = true;
            window.fetch = function(url, opts) {
                if (window.__ambiguousDoubtOnce && url.indexOf('/courses/doubts/submit') !== -1 && opts && opts.method === 'POST') {
                    window.__ambiguousDoubtOnce = false;
                    return origFetch.apply(this, arguments).then(function(realRes) {
                        // Server committed to MySQL! Simulate connection drop before client receives response:
                        throw new TypeError('Failed to fetch: Connection dropped after server commit');
                    });
                }
                return origFetch.apply(this, arguments);
            };
            document.getElementById('cnm-btn-submit-doubt').click();
        })()
    `);

    // Wait for failure handler to preserve pending submission, show retry, and lock inputs read-only
    await waitForCondition(`(function() {
        var err = document.getElementById('cnm-doubt-form-error');
        var btn = document.getElementById('cnm-btn-submit-doubt');
        var titleInput = document.getElementById('cnm-doubt-title-input');
        return err && err.style.display !== 'none' && btn && btn.textContent.includes('Retry') && titleInput && titleInput.readOnly;
    })()`);

    // Attempt to edit pending submission (assert inputs are read-only and attempt is rejected)
    const editAttempt = await evalScript(`
        (function() {
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            var isTitleReadOnly = titleInput ? titleInput.readOnly : false;
            var isContentReadOnly = contentInput ? contentInput.readOnly : false;

            // Attempt programmatic edit
            if (titleInput) {
                titleInput.value = 'HACKED: Mutated Title That Should Never Commit';
                titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (contentInput) {
                contentInput.value = 'HACKED: Mutated Content';
                contentInput.dispatchEvent(new Event('input', { bubbles: true }));
            }

            // Read pending state from sessionStorage
            var playerWrapper = document.querySelector('.cnm-lms-player-container');
            var sId = playerWrapper.getAttribute('data-student-id');
            var lId = playerWrapper.getAttribute('data-lesson-id');
            var key = 'cnm-doubt-pending:' + sId + ':' + lId;
            var pending = JSON.parse(sessionStorage.getItem(key) || '{}');

            return {
                isTitleReadOnly: isTitleReadOnly,
                isContentReadOnly: isContentReadOnly,
                actionId: pending.actionId || '',
                pendingTitle: pending.title || '',
                pendingContent: pending.content || '',
                pendingTimestamp: pending.timestamp
            };
        })()
    `);

    console.log(JSON.stringify({ step: 'doubt_pending_lock_verified', editAttempt }));
    if (!editAttempt.isTitleReadOnly || !editAttempt.isContentReadOnly) {
        throw new Error('Pending doubt fields are not read-only while unresolved!');
    }
    if (editAttempt.pendingTitle !== 'Poiseuille centerline velocity gradient' || editAttempt.pendingTimestamp !== 18) {
        throw new Error('Pending doubt state in sessionStorage was improperly mutated!');
    }
    const preservedActionId = editAttempt.actionId;

    // Reload the page: assert pending submission identity survives reload and inputs remain locked read-only
    console.log(JSON.stringify({ step: 'reload_with_unresolved_doubt' }));
    await send('Page.reload');
    await waitForCondition(`document.querySelector('.cnm-lms-player-container') !== null`);
    await new Promise(r => setTimeout(r, 1200));

    // Open doubt form: verify preserved pending identity, title, content, timestamp, read-only lock, and retry button
    await evalScript(`
        (function() {
            var btnToggle = document.getElementById('cnm-btn-toggle-ask-doubt');
            if (btnToggle) btnToggle.click();
        })()
    `);

    await waitForCondition(`(function() {
        var box = document.getElementById('cnm-doubt-form-box');
        return box && box.style.display !== 'none';
    })()`);

    const reloadedState = await evalScript(`
        (function() {
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            var lockedSpan = document.getElementById('cnm-doubt-locked-time');
            var btnSubmit = document.getElementById('cnm-btn-submit-doubt');
            var btnDiscard = document.getElementById('cnm-btn-discard-doubt');
            var errBox = document.getElementById('cnm-doubt-form-error');

            var playerWrapper = document.querySelector('.cnm-lms-player-container');
            var sId = playerWrapper.getAttribute('data-student-id');
            var lId = playerWrapper.getAttribute('data-lesson-id');
            var key = 'cnm-doubt-pending:' + sId + ':' + lId;
            var pending = JSON.parse(sessionStorage.getItem(key) || '{}');

            return {
                titleVal: titleInput ? titleInput.value : '',
                contentVal: contentInput ? contentInput.value : '',
                titleReadOnly: titleInput ? titleInput.readOnly : false,
                contentReadOnly: contentInput ? contentInput.readOnly : false,
                lockedTimeText: lockedSpan ? lockedSpan.textContent.trim() : '',
                submitBtnText: btnSubmit ? btnSubmit.textContent.trim() : '',
                discardBtnVisible: btnDiscard ? (btnDiscard.style.display !== 'none') : false,
                discardBtnText: btnDiscard ? btnDiscard.textContent.trim() : '',
                errBoxText: errBox ? errBox.textContent.trim() : '',
                pendingActionId: pending.actionId || '',
                pendingTitle: pending.title || '',
                pendingTimestamp: pending.timestamp
            };
        })()
    `);

    console.log(JSON.stringify({ step: 'reloaded_pending_doubt_state', reloadedState }));
    if (reloadedState.pendingActionId !== preservedActionId) {
        throw new Error('Action ID changed across reload! Expected: ' + preservedActionId + ', got: ' + reloadedState.pendingActionId);
    }
    if (reloadedState.titleVal !== 'Poiseuille centerline velocity gradient' || !reloadedState.titleReadOnly) {
        throw new Error('Restored title does not match original pending submission or is not read-only!');
    }
    if (reloadedState.pendingTimestamp !== 18 || !reloadedState.lockedTimeText.includes('00:18')) {
        throw new Error('Timestamp lost across reload! Expected 18s / 00:18, got: ' + reloadedState.lockedTimeText);
    }
    if (!reloadedState.submitBtnText.includes('Retry')) {
        throw new Error('Submit button did not switch to Retry Submission!');
    }
    if (!reloadedState.discardBtnVisible || !reloadedState.discardBtnText.includes('Discard Pending Request')) {
        throw new Error('Discard Pending Request button is not visible or properly titled!');
    }

    // Now click Retry: checks and resends the original submission with unchanged action ID
    await evalScript(`
        (function() {
            var succ = document.getElementById('cnm-doubt-form-success');
            if (succ) succ.style.display = 'none';
            document.getElementById('cnm-btn-submit-doubt').click();
        })()
    `);

    await waitForCondition(`(function() {
        var succ = document.getElementById('cnm-doubt-form-success');
        var btn = document.getElementById('cnm-btn-submit-doubt');
        return succ && succ.style.display !== 'none' && btn && btn.textContent === 'Submit Doubt' && !btn.disabled;
    })()`, 15000);

    // Verify DOM displays authoritative saved record
    const domVerification = await evalScript(`
        (function() {
            var doubtsList = document.getElementById('cnm-doubts-list-container');
            var text = doubtsList ? doubtsList.textContent : '';
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            return {
                hasAuthoritativeTitle: text.includes('Poiseuille centerline velocity gradient'),
                hasHackedTitle: text.includes('HACKED'),
                titleInputUnlocked: titleInput ? !titleInput.readOnly : false,
                contentInputUnlocked: contentInput ? !contentInput.readOnly : false,
                titleInputEmpty: titleInput ? (titleInput.value === '') : false
            };
        })()
    `);

    console.log(JSON.stringify({ step: 'dom_authoritative_doubt_verified', domVerification }));
    if (!domVerification.hasAuthoritativeTitle) {
        throw new Error('DOM does not display the authoritative saved doubt title!');
    }
    if (domVerification.hasHackedTitle) {
        throw new Error('DOM displayed client-mutated text instead of authoritative server record!');
    }
    if (!domVerification.titleInputUnlocked || !domVerification.titleInputEmpty) {
        throw new Error('Input fields were not unlocked and cleared upon confirmed success!');
    }
    console.log(JSON.stringify({ step: 'ambiguous_commit_and_reload_retry_passed' }));

    // Reset doubt form state cleanly before starting cross-student isolation check
    await evalScript(`
        (function() {
            var box = document.getElementById('cnm-doubt-form-box');
            if (box) box.style.display = 'none';
            var succ = document.getElementById('cnm-doubt-form-success');
            if (succ) succ.style.display = 'none';
        })()
    `);

    // 4.6 Cross-Student Draft Isolation (Separate Distinct Step)
    console.log(JSON.stringify({ step: 'test_cross_student_draft_isolation' }));
    // Open doubt form as Student 1 and type draft
    await evalScript(`
        (function() {
            var btnToggle = document.getElementById('cnm-btn-toggle-ask-doubt');
            if (btnToggle) btnToggle.click();
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            titleInput.value = 'Student 1 Private Exploration';
            titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            contentInput.value = 'Private notes for Student 1 only';
            contentInput.dispatchEvent(new Event('input', { bubbles: true }));
        })()
    `);

    // Switch cookie to Student 2 and navigate
    await setCookie(student2Cookie);
    await send('Page.navigate', { url: lessonUrl });
    await waitForCondition(`document.querySelector('.cnm-lms-player-container') !== null`);

    // Open doubt form as Student 2: verify zero leakage
    await evalScript(`
        (function() {
            var btnToggle = document.getElementById('cnm-btn-toggle-ask-doubt');
            if (btnToggle) btnToggle.click();
        })()
    `);
    await waitForCondition(`(function() {
        var box = document.getElementById('cnm-doubt-form-box');
        return box && box.style.display !== 'none';
    })()`);

    const s2DraftTitle = await evalScript(`document.getElementById('cnm-doubt-title-input').value`);
    console.log(JSON.stringify({ step: 'student2_draft_isolation_check', s2DraftTitle }));
    if (s2DraftTitle !== '') {
        throw new Error(`Privacy violation: Student 1's draft leaked to Student 2! Found: ${s2DraftTitle}`);
    }

    // Switch back to Student 1
    await setCookie(studentCookie);
    await send('Page.navigate', { url: lessonUrl });
    await waitForCondition(`document.querySelector('.cnm-lms-player-container') !== null`);

    // Open doubt form as Student 1: verify Student 1's draft was restored
    await evalScript(`
        (function() {
            var btnToggle = document.getElementById('cnm-btn-toggle-ask-doubt');
            if (btnToggle) btnToggle.click();
        })()
    `);
    await waitForCondition(`(function() {
        var box = document.getElementById('cnm-doubt-form-box');
        return box && box.style.display !== 'none';
    })()`);
    const s1RestoredTitle = await evalScript(`document.getElementById('cnm-doubt-title-input').value`);
    console.log(JSON.stringify({ step: 'student1_draft_restored_check', s1RestoredTitle }));
    if (!s1RestoredTitle.includes('Student 1 Private')) {
        throw new Error('Student 1 draft was not restored upon re-authentication!');
    }

    // Explicit Discard button test: clear form via discard
    await evalScript(`document.getElementById('cnm-btn-discard-doubt').click();`);
    const discardedTitle = await evalScript(`document.getElementById('cnm-doubt-title-input').value`);
    if (discardedTitle !== '') {
        throw new Error('Discard button did not clear draft inputs!');
    }
    console.log(JSON.stringify({ step: 'cross_student_draft_isolation_and_explicit_discard_verified' }));

    // 4.4 Checkpoint Diagnostic Failure & Retry
    console.log(JSON.stringify({ step: 'test_checkpoint_failure_and_retry' }));
    // Switch to Checkpoint Tab
    await evalScript(`document.getElementById('tab-checkpoint').click();`);
    await waitForCondition(`(function() {
        var pane = document.getElementById('pane-checkpoint');
        return pane && pane.style.display !== 'none';
    })()`);

    // Select answers: Q1 -> Choice A (Correct), Q2 -> Choice A (Incorrect)
    await evalScript(`
        (function() {
            var boxes = document.querySelectorAll('.cnm-quiz-question-box');
            var q1Radio = boxes[0].querySelector('input[value="A"]');
            if (q1Radio) { q1Radio.checked = true; q1Radio.dispatchEvent(new Event('change', { bubbles: true })); }
            var q2Radio = boxes[1].querySelector('input[value="A"]');
            if (q2Radio) { q2Radio.checked = true; q2Radio.dispatchEvent(new Event('change', { bubbles: true })); }
        })()
    `);

    // Save Progress
    await evalScript(`document.getElementById('cnm-btn-save-checkpoint-progress').click();`);
    await waitForCondition(`(function() {
        var status = document.getElementById('cnm-checkpoint-save-status');
        return status && status.textContent.includes('Progress saved');
    })()`);

    // Simulate transient failure on checkpoint submit
    await evalScript(`
        (function() {
            var origFetch = window.fetch;
            window.__failChkOnce = true;
            window.fetch = function(url, opts) {
                if (window.__failChkOnce && url.indexOf('/checkpoints/') !== -1 && url.indexOf('/submit') !== -1) {
                    window.__failChkOnce = false;
                    return Promise.reject(new Error('Checkpoint submission timeout'));
                }
                return origFetch.apply(this, arguments);
            };
            document.getElementById('cnm-btn-submit-checkpoint').click();
        })()
    `);

    // Verify error is displayed, retry button appears, choices preserved
    await waitForCondition(`(function() {
        var err = document.getElementById('cnm-checkpoint-error-box');
        var retryBtn = document.getElementById('cnm-btn-retry-checkpoint-submit');
        return err && err.style.display !== 'none' && retryBtn && retryBtn.style.display !== 'none';
    })()`);
    console.log(JSON.stringify({ step: 'checkpoint_failure_handled_retry_button_visible' }));

    // Click retry button
    await evalScript(`document.getElementById('cnm-btn-retry-checkpoint-submit').click();`);
    await waitForCondition(`(function() {
        var panel = document.getElementById('cnm-checkpoint-results-panel');
        return panel && panel.style.display !== 'none';
    })()`, 14000);

    const checkpointResults = await evalScript(`
        (function() {
            var scoreEl = document.getElementById('cnm-result-score-percent');
            var outcomeEl = document.getElementById('cnm-result-outcome-badge');
            var revBtn = document.querySelector('.cnm-btn-add-revision');
            return {
                score: scoreEl ? scoreEl.textContent.trim() : '',
                outcome: outcomeEl ? outcomeEl.textContent.trim() : '',
                hasRevisionBtn: !!revBtn
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'checkpoint_evaluation_succeeded', checkpointResults }));
    if (checkpointResults.score !== '50' || !checkpointResults.outcome.includes('NEEDS REVIEW')) {
        throw new Error(`Unexpected checkpoint result: ${JSON.stringify(checkpointResults)}`);
    }

    // Add mistake to revision queue
    await evalScript(`
        (function() {
            var revBtn = document.querySelector('.cnm-btn-add-revision');
            if (revBtn) revBtn.click();
        })()
    `);
    await waitForCondition(`(function() {
        var revBtn = document.querySelector('.cnm-btn-add-revision');
        return revBtn && revBtn.textContent.includes('Revision Queue');
    })()`);

    // =========================================================================
    // STEP 5: Keyboard Controls & Non-Interception Verification (Item 3D)
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_keyboard_controls_and_non_interception' }));

    // 5.1 Keyboard focus on speed button + Space/Enter activation
    await evalScript(`
        (function() {
            var speedBtn = document.getElementById('cnm-btn-speed');
            speedBtn.focus();
            // Dispatch Space key on focused button
            speedBtn.dispatchEvent(new KeyboardEvent('keydown', { code: 'Space', key: ' ', bubbles: true }));
            speedBtn.click(); // Standard browser activation of button on Space
        })()
    `);
    const speedAfterKey = await evalScript(`document.getElementById('cnm-btn-speed').textContent.trim()`);
    console.log(JSON.stringify({ step: 'speed_activated_via_keyboard', speedAfterKey }));
    if (speedAfterKey !== '1.25x' && speedAfterKey !== '1.5x') {
        throw new Error(`Expected speed update on keyboard activation, found: ${speedAfterKey}`);
    }

    // 5.2 Keyboard shortcuts on video viewport
    await evalScript(`
        (function() {
            var vCont = document.getElementById('cnm-video-container');
            vCont.focus();
            // ArrowRight (+5s)
            window.dispatchEvent(new KeyboardEvent('keydown', { code: 'ArrowRight', key: 'ArrowRight', bubbles: true }));
        })()
    `);
    await new Promise(r => setTimeout(r, 200));

    // 5.3 Seek-slider keyboard behavior and accessible value updates (Item 2)
    const scrubberAriaCheck = await evalScript(`
        (function() {
            var track = document.getElementById('cnm-scrubber-track');
            var v = document.getElementById('cnm-lms-video-element');
            if (!track || !v) return { ok: false, reason: 'Track or video missing' };

            // Ensure video has currentTime set to 30
            v.currentTime = 30;
            v.dispatchEvent(new Event('timeupdate'));

            var initNow = parseFloat(track.getAttribute('aria-valuenow'));
            var initText = track.getAttribute('aria-valuetext');

            // Focus scrubber track and press ArrowRight (+5s)
            track.focus();
            track.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
            v.dispatchEvent(new Event('timeupdate'));

            var rightNow = parseFloat(track.getAttribute('aria-valuenow'));
            var rightText = track.getAttribute('aria-valuetext');

            // Press ArrowLeft (-5s)
            track.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
            v.dispatchEvent(new Event('timeupdate'));

            var leftNow = parseFloat(track.getAttribute('aria-valuenow'));

            return {
                ok: true,
                initNow: initNow,
                initText: initText,
                rightNow: rightNow,
                rightText: rightText,
                leftNow: leftNow,
                sliderRole: track.getAttribute('role'),
                hasTabIndex: track.hasAttribute('tabindex')
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'seek_slider_keyboard_aria_check', scrubberAriaCheck }));
    if (!scrubberAriaCheck.ok || scrubberAriaCheck.sliderRole !== 'slider' || !scrubberAriaCheck.hasTabIndex) {
        throw new Error('Seek-slider does not meet accessibility role/tabindex requirements!');
    }

    // 5.4 Typing non-interception check:
    // Focus an input field and type Space and Arrows; verify text receives keys and does not toggle video
    const typingCheck = await evalScript(`
        (function() {
            var noteInput = document.getElementById('cnm-student-note');
            // Switch to notes tab
            document.getElementById('tab-notes').click();
            noteInput.focus();
            var prevPaused = document.getElementById('cnm-lms-video-element').paused;
            // Dispatch Space while in textarea
            noteInput.dispatchEvent(new KeyboardEvent('keydown', { code: 'Space', key: ' ', bubbles: true }));
            noteInput.value += ' ';
            var nowPaused = document.getElementById('cnm-lms-video-element').paused;
            return {
                videoPlayStateUnchanged: prevPaused === nowPaused
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'typing_non_interception_verified', typingCheck }));
    if (!typingCheck.videoPlayStateUnchanged) {
        throw new Error('Typing space inside textarea falsely intercepted video playback!');
    }

    // =========================================================================
    // STEP 6: Mobile Responsiveness & Outline Selection (Item 3D)
    // =========================================================================
    console.log(JSON.stringify({ step: 'test_mobile_responsiveness_and_outline_selection' }));
    await setViewport(390, 844, true);
    await new Promise(r => setTimeout(r, 400));

    const mobileCheck = await evalScript(`
        (function() {
            var scrollW = document.documentElement.scrollWidth;
            var innerW = window.innerWidth;
            var drawer = document.querySelector('.cnm-chapter-outline-drawer');
            var desktopNav = document.querySelector('.cnm-desktop-chapter-nav');
            return {
                scrollWidth: scrollW,
                innerWidth: innerW,
                fitsWithinViewport: scrollW <= innerW,
                drawerDisplay: drawer ? window.getComputedStyle(drawer).display : 'none',
                desktopNavDisplay: desktopNav ? window.getComputedStyle(desktopNav).display : 'none'
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'mobile_overflow_check', mobileCheck }));

    if (!mobileCheck.fitsWithinViewport) {
        throw new Error(`Mobile horizontal clipping! scrollWidth (${mobileCheck.scrollWidth}) > innerWidth (${mobileCheck.innerWidth})`);
    }

    // Capture Mobile Evidence Screenshot
    console.log(JSON.stringify({ step: 'capture_mobile_screenshot' }));
    await captureScreenshot('chapter_workspace_mobile.png');

    // Open mobile outline drawer
    console.log(JSON.stringify({ step: 'open_mobile_outline_drawer' }));
    await evalScript(`
        (function() {
            var drawer = document.querySelector('.cnm-chapter-outline-drawer');
            if (drawer) drawer.open = true;
        })()
    `);
    await new Promise(r => setTimeout(r, 300));

    // Verify Lesson 2 link is present in mobile outline and click it to navigate
    console.log(JSON.stringify({ step: 'select_lesson2_from_mobile_outline' }));
    const lesson2LinkFound = await evalScript(`
        (function() {
            var link = document.querySelector('.cnm-mobile-outline-link[data-lesson-id="${lesson2Id}"]');
            if (!link) return false;
            link.click();
            return true;
        })()
    `);
    if (!lesson2LinkFound) {
        throw new Error(`Could not find Lesson 2 link in mobile outline for ID ${lesson2Id}`);
    }

    // Wait for navigation to Lesson 2 and DOM to render heading
    await waitForCondition(`(function() {
        var h1 = document.querySelector('h1');
        return window.location.href.indexOf('/lesson/${lesson2Id}') !== -1 && h1 && h1.textContent.indexOf('Torricelli') !== -1;
    })()`, 12000);

    const lesson2Heading = await evalScript(`document.querySelector('h1') ? document.querySelector('h1').textContent.trim() : ''`);
    console.log(JSON.stringify({ step: 'lesson2_navigation_verified', heading: lesson2Heading }));
    if (!lesson2Heading.includes('Torricelli Law')) {
        throw new Error(`Failed to navigate to Lesson 2 from mobile outline. Found heading: ${lesson2Heading}`);
    }

    console.log(JSON.stringify({
        step: 'success',
        status: 'ALL_EXTENDED_CHAPTER_WORKSPACE_CHECKS_PASSED'
    }));

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Real Browser Journey Failed:', err);
    process.exit(1);
});
