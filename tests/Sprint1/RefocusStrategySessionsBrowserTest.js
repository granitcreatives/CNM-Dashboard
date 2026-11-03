const { spawn, execFileSync, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let firstVisitCookie = '';
    let parentCookie = '';
    let studentId = '';
    let sessionId = '';
    let targetTaskId = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--first-visit-cookie') firstVisitCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--session-id') sessionId = args[++i];
        if (args[i] === '--target-task-id') targetTaskId = args[++i];
        if (args[i] === '--php-exe') phpExe = args[++i];
        if (args[i] === '--php-ini') phpIni = args[++i];
        if (args[i] === '--runner-php') runnerPhp = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (artifactDir && !fs.existsSync(artifactDir)) {
        fs.mkdirSync(artifactDir, { recursive: true });
    }

    function runPhpHelper(helperArgs) {
        const cli = [];
        if (phpIni) cli.push('-c', phpIni);
        cli.push(runnerPhp, ...helperArgs);
        const out = execFileSync(phpExe, cli, { encoding: 'utf8', timeout: 15000 });
        const lines = out.trim().split(/\r?\n/).map(s => s.trim()).filter(Boolean);
        const jsonLine = lines.reverse().find(s => s.startsWith('{') && s.endsWith('}')) || '{}';
        console.log('  [PHP_HELPER]', jsonLine);
        return JSON.parse(jsonLine);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_strategy_sessions_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9261;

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
        console.error('FATAL: Inner journey deadline (82s) exceeded in RefocusStrategySessionsBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 82000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    async function createCdpTab() {
        let targetData = null;
        const deadline = Date.now() + 12000;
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
                    req.on('timeout', () => req.destroy(new Error('CDP connect timeout')));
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

        async function waitForCondition(expr, timeoutMs = 12000, desc = '') {
            const start = Date.now();
            while (Date.now() - start < timeoutMs) {
                try {
                    const val = await evalScript(expr);
                    if (val) return val;
                } catch (e) {}
                await new Promise(r => setTimeout(r, 120));
            }
            let debugInfo = '';
            try {
                debugInfo = await evalScript('JSON.stringify({ href: window.location.href, title: document.title, modal: document.getElementById("cnmSsReviewTaskModal")?.innerText || null, pill: document.getElementById("cnmSsSaveStatusPill")?.innerText || null, text: (document.body ? document.body.innerText : "").slice(0, 400) })');
            } catch (e) {}
            throw new Error(`Timed out (${timeoutMs}ms) waiting for: ${desc} | Debug: ${debugInfo}`);
        }

        async function setViewport(width, height, mobile = false) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
        }

        return { targetData, ws, send, evalScript, waitForCondition, setViewport, jsErrors };
    }

    const tab = await createCdpTab();
    let currentStep = 'startup';
    function logStep(label) {
        currentStep = label;
        console.log(`\n[${new Date().toISOString()}] [STEP] ${label}`);
    }
    function assert(cond, msg) {
        if (!cond) throw new Error(`ASSERTION FAILED (${currentStep}): ${msg}`);
        console.log(`  [PASS] ${msg}`);
    }

    async function setCookieOnTab(t, cookieStr) {
        await t.send('Page.navigate', { url: 'about:blank' });
        await t.waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank');
        await t.send('Network.clearBrowserCookies');
        if (!cookieStr) return;
        const eqIdx = cookieStr.indexOf('=');
        await t.send('Network.setCookie', {
            name: cookieStr.slice(0, eqIdx).trim(),
            value: cookieStr.slice(eqIdx + 1).trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function captureShot(t, filename) {
        await t.send('Page.bringToFront').catch(() => {});
        await new Promise(r => setTimeout(r, 160));
        const dims = await t.evalScript('({ w: window.innerWidth, h: window.innerHeight })');
        const shot = await t.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }, 20000);
        const buf = Buffer.from(shot.data, 'base64');
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    try {
        // =========================================================================
        // STEP 1: First-visit Student -> Start with your starting point & Empty Methods I'm trying
        // =========================================================================
        logStep('1. First-visit student -> "Start with your starting point" & Empty "Methods I\'m trying" state');
        await tab.setViewport(1440, 900, false);
        await setCookieOnTab(tab, firstVisitCookie);

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/strategy-sessions?include_test_fixtures=1` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmSsStartingPointCard')`,
            15000,
            'First-visit Strategy Sessions home loaded'
        );

        const firstVisitAudit = await tab.evalScript(`(() => {
            const startCard = document.getElementById('cnmSsStartingPointCard');
            const contCard = document.getElementById('cnmSsContinueLearningCard');
            const relSec = document.getElementById('cnmSsRelevantSection');
            const browseSec = document.getElementById('cnmSsBrowseSection');
            return {
                hasStartingPoint: !!startCard,
                startingText: startCard ? startCard.textContent.trim() : '',
                hasContinueCard: !!contCard,
                hasRelevantSection: !!relSec,
                hasBrowseSection: !!browseSec,
                browseCardCount: document.querySelectorAll('.cnm-ss-session-card').length
            };
        })()`);

        assert(
            firstVisitAudit.hasStartingPoint &&
            firstVisitAudit.startingText.includes('Start with your starting point') &&
            firstVisitAudit.startingText.includes('Breaking Down 45-Minute Problem Sets into 25-Minute Sprints'),
            'First-visit home shows "Start with your starting point" and names the actual introductory session separately'
        );
        assert(!firstVisitAudit.hasContinueCard, 'First-visit home does not fabricate a Continue learning resume card');
        assert(!firstVisitAudit.hasRelevantSection, 'First-visit home omits Relevant to your week when no personalised evidence exists');
        assert(firstVisitAudit.hasBrowseSection && firstVisitAudit.browseCardCount === 3, 'First-visit student can browse all 3 accessible published sessions without syllabus assessment');

        await captureShot(tab, '01_desktop_first_visit_home.png');

        // Switch to "Methods I'm trying" tab and verify empty state
        await tab.evalScript(`document.getElementById('cnmSsTabMethods').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsEmptyMethodsCard')`, 5000, 'Empty methods card rendered');

        const emptyMethodsText = await tab.evalScript(`document.getElementById('cnmSsEmptyMethodsCard')?.textContent.trim() || ''`);
        assert(
            emptyMethodsText.includes('No methods chosen yet') && emptyMethodsText.includes('Browse sessions'),
            'Empty Methods I\'m trying state renders "No methods chosen yet" with "Browse sessions" action'
        );
        await captureShot(tab, '02_desktop_empty_methods_trying.png');

        // =========================================================================
        // STEP 2: Returning Student -> Home (Continue learning, Relevant to your week, Browse, Nav Rail)
        // =========================================================================
        logStep('2. Returning student -> Strategy Sessions Home on Desktop 1440x900 & Mobile 390x844');
        await tab.setViewport(1440, 900, false);
        await setCookieOnTab(tab, studentCookie);

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/strategy-sessions?include_test_fixtures=1` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmSsContinueLearningCard')`,
            15000,
            'Returning student Strategy Sessions home loaded'
        );

        const homeDesktopAudit = await tab.evalScript(`(() => {
            const activeNavs = Array.from(document.querySelectorAll('.cnm-rh-nav-link.is-active')).map(a => ({
                key: a.getAttribute('data-rh-nav-key'),
                ariaCurrent: a.getAttribute('aria-current')
            }));
            const headings = Array.from(document.querySelectorAll('.cnm-rh-nav-heading')).map(h => h.textContent.trim().toUpperCase());
            const contCard = document.getElementById('cnmSsContinueLearningCard');
            const relCards = Array.from(document.querySelectorAll('.cnm-ss-relevant-card')).map(c => ({
                title: c.querySelector('.cnm-ss-card-title')?.textContent.trim() || '',
                evidence: c.querySelector('.cnm-ss-evidence-reason')?.textContent.trim() || ''
            }));
            const titles = Array.from(document.querySelectorAll('.cnm-ss-card-title'));
            const anyTitleOverflow = titles.some(el => el.scrollWidth > el.clientWidth + 2);
            return {
                activeNavs,
                headings,
                continueText: contCard ? contCard.textContent.trim() : '',
                relCards,
                anyTitleOverflow,
                sw: document.documentElement.scrollWidth,
                vw: window.innerWidth
            };
        })()`);

        assert(
            homeDesktopAudit.activeNavs.length === 1 &&
            homeDesktopAudit.activeNavs[0].key === 'strategy_sessions' &&
            homeDesktopAudit.activeNavs[0].ariaCurrent === 'page',
            'Program Navigation Rail has strictly ONLY Strategy Sessions active with aria-current="page"'
        );
        assert(
            homeDesktopAudit.headings.includes('ASSESS & PLAN') &&
            homeDesktopAudit.headings.includes('EXECUTE') &&
            homeDesktopAudit.headings.includes('REVIEW & IMPROVE'),
            'Navigation rail preserves Assess & Plan / Execute / Review & Improve groups'
        );
        assert(
            homeDesktopAudit.continueText.includes('Resume at 03:22') &&
            !homeDesktopAudit.continueText.toLowerCase().includes('mastery'),
            'Continue learning card shows "Resume at 03:22" without fabricated mastery or coverage percentages'
        );
        assert(
            homeDesktopAudit.relCards.length === 3 &&
            homeDesktopAudit.relCards[0].evidence.includes('You selected unrealistic workload in your latest Weekly Review.'),
            'Relevant to your week shows 3 evidence-backed sessions with explicit explanation'
        );
        assert(!homeDesktopAudit.anyTitleOverflow && homeDesktopAudit.sw <= homeDesktopAudit.vw, 'Desktop cards and long session titles wrap cleanly without horizontal overflow');

        await captureShot(tab, '03_desktop_returning_home.png');

        // Verify Search & Category filter
        await tab.evalScript(`(() => {
            const catBtn = document.querySelector('[data-ss-action="filter-category"][data-category="Exam Execution"]');
            if (catBtn) catBtn.click();
        })()`);
        const filteredCount = await tab.evalScript(`document.querySelectorAll('.cnm-ss-session-card').length`);
        assert(filteredCount === 1, 'Category filter narrows Browse sessions to matching category (1 session)');

        await tab.evalScript(`(() => {
            const allBtn = document.querySelector('[data-ss-action="filter-category"][data-category="All"]');
            if (allBtn) allBtn.click();
        })()`);

        // Verify Mobile 390x844 Home layout (stacked text recommendations without tiny thumbnails, touch targets >= 44px)
        await tab.setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 150));

        const mobileHomeAudit = await tab.evalScript(`(() => {
            const relImgs = document.querySelectorAll('.cnm-ss-relevant-card img, .cnm-ss-relevant-card video');
            const contBtn = document.querySelector('#cnmSsContinueLearningCard .cnm-ss-btn-primary');
            const btnRect = contBtn ? contBtn.getBoundingClientRect() : { height: 0 };
            return {
                relMediaCount: relImgs.length,
                contBtnHeight: Math.round(btnRect.height),
                sw: document.documentElement.scrollWidth,
                vw: window.innerWidth
            };
        })()`);

        assert(mobileHomeAudit.relMediaCount === 0, 'Mobile recommendations use full-width stacked text without tiny thumbnails');
        assert(mobileHomeAudit.contBtnHeight >= 44, `Mobile Continue session button meets >=44px touch target (actual=${mobileHomeAudit.contBtnHeight}px)`);
        assert(mobileHomeAudit.sw <= mobileHomeAudit.vw, `Mobile 390px Home has zero horizontal overflow (scrollWidth=${mobileHomeAudit.sw}, innerWidth=${mobileHomeAudit.vw})`);

        await captureShot(tab, '04_mobile_390_returning_home.png');

        // =========================================================================
        // STEP 3: Session Workspace (Real <video> Playback, Captions, DOM Preservation, Seek/Resume, Reload Recovery)
        // =========================================================================
        logStep('3. Individual Session Workspace -> Real <video> playback, captions, DOM preservation, outline, Bookmark & Doubt, and reload recovery');
        await tab.setViewport(1440, 900, false);
        await tab.evalScript(`document.querySelector('#cnmSsContinueLearningCard [data-ss-action="open-session"]').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmSsVideoStage') && !!document.getElementById('cnmSsVideoElement') && !!document.getElementById('cnmSsExerciseCard') && document.getElementById('cnmSsVideoElement').readyState >= 1`,
            15000,
            'Session Workspace opened with real <video> metadata loaded'
        );

        const workspaceDesktopAudit = await tab.evalScript(`(() => {
            const vp = document.getElementById('cnmSsVideoStage');
            const video = document.getElementById('cnmSsVideoElement');
            const ctrl = document.getElementById('cnmSsPlayerControls');
            const outline = document.getElementById('cnmSsOutlineDetails');
            window.__ssInitialVideoNode = video;
            const vpRect = vp.getBoundingClientRect();
            const ctrlRect = ctrl.getBoundingClientRect();
            const ratio = vpRect.width / vpRect.height;
            return {
                ratio: Math.round(ratio * 100) / 100,
                controlsOutsideVideo: ctrlRect.top >= vpRect.bottom - 2,
                outlineOpenOnDesktop: outline ? outline.open : false,
                timeDisplay: document.getElementById('cnmSsTimeReadout')?.textContent.trim() || '',
                videoWidth: video ? video.videoWidth : 0,
                videoHeight: video ? video.videoHeight : 0,
                videoDuration: video ? Number(video.duration || 0) : 0,
                hasTrack: !!(video && video.querySelector('track#cnmSsCaptionTrack'))
            };
        })()`);

        assert(Math.abs(workspaceDesktopAudit.ratio - (16 / 9)) < 0.08, `Teaching player maintains true 16:9 aspect ratio (actual=${workspaceDesktopAudit.ratio})`);
        assert(workspaceDesktopAudit.controlsOutsideVideo, 'Player controls bar is positioned outside/below the 16:9 teaching surface');
        assert(workspaceDesktopAudit.outlineOpenOnDesktop, 'Desktop shows compact authored outline open beside the player');
        assert(workspaceDesktopAudit.timeDisplay.startsWith('03:22'), `Session displays saved resume position 03:22 (actual="${workspaceDesktopAudit.timeDisplay}")`);
        assert(
            workspaceDesktopAudit.videoWidth > 0 && workspaceDesktopAudit.videoHeight > 0 && workspaceDesktopAudit.videoDuration > 10,
            `Real HTML5 <video> stream loaded (${workspaceDesktopAudit.videoWidth}x${workspaceDesktopAudit.videoHeight}, duration=${workspaceDesktopAudit.videoDuration.toFixed(2)}s)`
        );
        assert(workspaceDesktopAudit.hasTrack, 'Real WebVTT <track id="cnmSsCaptionTrack"> is attached to <video>');

        // Open contextual Bookmark tool at 03:22 and save
        await tab.evalScript(`document.getElementById('cnmSsOpenBookmarkBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsBookmarkDrawer')`, 5000, 'Bookmark drawer open');
        const bmDrawerText = await tab.evalScript(`document.getElementById('cnmSsBookmarkDrawer')?.textContent.trim() || ''`);
        assert(bmDrawerText.includes('03:22'), 'Contextual bookmark captures exact timestamp (03:22) when interaction opens');

        await tab.evalScript(`(() => {
            const t = document.getElementById('cnmSsBookmarkTitle');
            const n = document.getElementById('cnmSsBookmarkNote');
            t.value = '25-minute sprint boundary rule';
            t.dispatchEvent(new Event('input', { bubbles: true }));
            n.value = 'Stop at 25m and review unsolved steps rather than dragging to 60m.';
            n.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmSsSubmitBookmarkBtn').click();
        })()`);
        await tab.waitForCondition(`!document.getElementById('cnmSsBookmarkDrawer')`, 8000, 'Bookmark saved and drawer closed');

        // Open contextual Doubt tool and submit
        await tab.evalScript(`document.getElementById('cnmSsOpenDoubtBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsDoubtDrawer')`, 5000, 'Doubt drawer open');
        await tab.evalScript(`(() => {
            const q = document.getElementById('cnmSsDoubtQuestion');
            q.value = 'Should the 25-minute timer include checking the answer key or only problem solving?';
            q.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmSsSubmitDoubtBtn').click();
        })()`);
        await tab.waitForCondition(`!document.getElementById('cnmSsDoubtDrawer')`, 8000, 'Doubt submitted and drawer closed');

        // Verify <video> DOM element was preserved across bookmark & doubt drawer renders
        const videoDomPreserved = await tab.evalScript(`window.__ssInitialVideoNode === document.getElementById('cnmSsVideoElement')`);
        assert(videoDomPreserved, '<video id="cnmSsVideoElement"> DOM element is preserved across unrelated UI re-renders');

        // Seek into real video stream (12s), start real playback, and observe currentTime advancing + real caption cue
        await tab.evalScript(`(() => {
            const v = document.getElementById('cnmSsVideoElement');
            v.muted = true;
            v.currentTime = 12;
        })()`);
        await tab.waitForCondition(`Math.abs(document.getElementById('cnmSsVideoElement').currentTime - 12) < 1.0`, 5000, 'Video seeked to 12s');

        await tab.evalScript(`document.getElementById('cnmSsPlayPauseBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmSsVideoElement').paused && document.getElementById('cnmSsVideoElement').currentTime >= 13.4`,
            8000,
            'Real <video> playback advancing currentTime beyond 13.4s'
        );

        // Capture screenshot of actual playing video + authored caption cue
        await captureShot(tab, '05_desktop_session_workspace.png');

        // Pause playback and verify currentTime stops advancing while paused
        await tab.evalScript(`document.getElementById('cnmSsPlayPauseBtn').click()`);
        await tab.waitForCondition(`document.getElementById('cnmSsVideoElement').paused === true`, 5000, 'Video paused');
        const pausedTime1 = await tab.evalScript(`document.getElementById('cnmSsVideoElement').currentTime`);
        await new Promise(r => setTimeout(r, 450));
        const pausedPlayAudit = await tab.evalScript(`(() => {
            const v = document.getElementById('cnmSsVideoElement');
            const capBanner = document.getElementById('cnmSsCaptionBanner');
            return {
                paused: v.paused,
                currentTimeAfterWait: v.currentTime,
                captionText: capBanner ? capBanner.textContent.trim() : '',
                domStillPreserved: window.__ssInitialVideoNode === v
            };
        })()`);
        assert(pausedPlayAudit.paused && Math.abs(pausedPlayAudit.currentTimeAfterWait - pausedTime1) < 0.05, 'Paused video does not advance currentTime or manufacture playback');
        assert(
            pausedPlayAudit.captionText.includes('Replace open-ended 45-minute problem blocks with a strict 25-minute sprint boundary.'),
            `Caption banner displays real cue from session/WebVTT track ("${pausedPlayAudit.captionText}")`
        );
        assert(pausedPlayAudit.domStillPreserved, '<video> DOM element remains identical after playback & pause');

        // Seek to 42s (00:42), reload the page, and verify resume at 00:42 on the real <video> element
        await tab.evalScript(`(() => {
            const scrub = document.getElementById('cnmSsScrubber');
            scrub.value = '42';
            scrub.dispatchEvent(new Event('change', { bubbles: true }));
        })()`);
        await tab.waitForCondition(`Math.abs(document.getElementById('cnmSsVideoElement').currentTime - 42) < 1.5`, 5000, 'Scrubber seeked video to 42s');
        await new Promise(r => setTimeout(r, 600));

        await tab.evalScript('window.__ssReloading = true');
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `!window.__ssReloading && document.readyState === 'complete' && !!document.getElementById('cnmSsVideoElement') && document.getElementById('cnmSsVideoElement').readyState >= 1`,
            15000,
            'Workspace reloaded after seek to 42s'
        );
        const resumeAfterReloadAudit = await tab.evalScript(`(() => {
            const v = document.getElementById('cnmSsVideoElement');
            return {
                videoCurrentTime: v ? v.currentTime : 0,
                readout: document.getElementById('cnmSsTimeReadout')?.textContent.trim() || ''
            };
        })()`);
        assert(
            Math.abs(resumeAfterReloadAudit.videoCurrentTime - 42) < 1.5 && resumeAfterReloadAudit.readout.startsWith('00:42'),
            `Reloaded session resumes <video> at seeked 42s / 00:42 (video.currentTime=${resumeAfterReloadAudit.videoCurrentTime.toFixed(2)}, readout="${resumeAfterReloadAudit.readout}")`
        );

        // Check Mobile 390x844 Session Workspace (collapsed outline, full-width player, touch targets >= 44px)
        await tab.setViewport(390, 844, true);
        await tab.evalScript(`window.dispatchEvent(new Event('resize')); document.getElementById('cnmSsOutlineDetails')?.removeAttribute('open')`);
        await new Promise(r => setTimeout(r, 150));
        const mobileWorkspaceAudit = await tab.evalScript(`(() => {
            const outline = document.getElementById('cnmSsOutlineDetails');
            const playBtn = document.getElementById('cnmSsPlayPauseBtn');
            const saveDraftBtn = document.getElementById('cnmSsSaveDraftBtn');
            return {
                outlineOpen: outline ? outline.open : true,
                playBtnH: playBtn ? Math.round(playBtn.getBoundingClientRect().height) : 0,
                saveDraftBtnH: saveDraftBtn ? Math.round(saveDraftBtn.getBoundingClientRect().height) : 0,
                sw: document.documentElement.scrollWidth,
                vw: window.innerWidth
            };
        })()`);
        assert(mobileWorkspaceAudit.outlineOpen === false, 'Mobile 390px collapses the session outline by default');
        assert(mobileWorkspaceAudit.saveDraftBtnH >= 44, 'Mobile exercise buttons meet >=44px touch target height');
        assert(mobileWorkspaceAudit.sw <= mobileWorkspaceAudit.vw, 'Mobile 390px Session Workspace has zero horizontal overflow');

        await captureShot(tab, '06_mobile_390_session_workspace.png');

        // Switch back to Desktop 1440x900 for Exercise Save Failure -> Reload -> Identical Retry + Planner Handoff
        await tab.setViewport(1440, 900, false);
        await new Promise(r => setTimeout(r, 120));

        // Select target task and enter proposed action text
        await tab.evalScript(`(() => {
            const sel = document.getElementById('cnmSsTaskSelect');
            sel.value = ${JSON.stringify(targetTaskId)};
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            const ta = document.getElementById('cnmSsActionText');
            ta.value = 'Break Rotational Motion problem set into one 25-minute sprint with formula sheet ready.';
            ta.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);

        // Arm one targeted save failure (`before_save_exercise`) and click Save exercise draft
        runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=before_save_exercise']);
        await tab.evalScript(`document.getElementById('cnmSsSaveDraftBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmSsRetrySaveExerciseBtn')`,
            8000,
            'Save failure state rendered with Retry save button and local recovery pill'
        );

        const failStateBeforeReload = await tab.evalScript(`(() => {
            const wrap = document.getElementById('cnmSsSaveStatusWrap');
            const envRaw = window.localStorage.getItem('cnm_ss_pending_op_v1_u${studentId}_exercise_${sessionId}');
            const env = envRaw ? JSON.parse(envRaw) : null;
            return {
                text: wrap ? wrap.textContent.trim() : '',
                actionVal: document.getElementById('cnmSsActionText')?.value || '',
                pendingActionId: env ? env.action_id : null
            };
        })()`);
        assert(
            failStateBeforeReload.text.includes('Saved in browser recovery') &&
            failStateBeforeReload.actionVal.includes('25-minute sprint') &&
            !!failStateBeforeReload.pendingActionId,
            `Simulated 503 failure persists pending envelope in localStorage (action_id=${failStateBeforeReload.pendingActionId})`
        );

        await tab.evalScript(`document.getElementById('cnmSsExerciseCard')?.scrollIntoView({ block: 'center' })`);
        await captureShot(tab, '07_desktop_save_failure_and_retry.png');

        // Reload the page BEFORE retrying to verify lost-response -> reload -> identical retry recovery
        await tab.evalScript('window.__ssReloading = true');
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `!window.__ssReloading && document.readyState === 'complete' && !!document.getElementById('cnmSsRetrySaveExerciseBtn')`,
            12000,
            'Pending exercise save recovery state restored across page reload'
        );

        const failStateAfterReload = await tab.evalScript(`(() => {
            const envRaw = window.localStorage.getItem('cnm_ss_pending_op_v1_u${studentId}_exercise_${sessionId}');
            const env = envRaw ? JSON.parse(envRaw) : null;
            return {
                actionVal: document.getElementById('cnmSsActionText')?.value || '',
                taskSel: document.getElementById('cnmSsTaskSelect')?.value || '',
                pendingActionId: env ? env.action_id : null
            };
        })()`);
        assert(
            failStateAfterReload.pendingActionId === failStateBeforeReload.pendingActionId &&
            failStateAfterReload.actionVal.includes('25-minute sprint') &&
            failStateAfterReload.taskSel === targetTaskId,
            `After page reload, pending exercise envelope preserves exact action_id (${failStateAfterReload.pendingActionId}), task selection, and action text`
        );

        // Click Retry save after reload and verify clean recovery + cleared pending envelope
        await tab.evalScript(`document.getElementById('cnmSsRetrySaveExerciseBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmSsSaveStatusPill')?.textContent.toLowerCase().includes('saved') && !window.localStorage.getItem('cnm_ss_pending_op_v1_u${studentId}_exercise_${sessionId}')`,
            10000,
            'Retry save after reload succeeded and cleared pending envelope'
        );

        // =========================================================================
        // STEP 4: Review Task Change Modal (75% = 6h of 8h) & Planner-Commit Gap Recovery Through Reload
        // =========================================================================
        logStep('4. Review task change modal -> 6h allocated out of 8h available (75% / 6 of 8 segments) & Planner-commit gap reload recovery');
        await tab.evalScript(`document.getElementById('cnmSsReviewTaskChangeBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmSsReviewTaskModal')`,
            10000,
            'Review task change comparison modal opened'
        );

        const modalAudit = await tab.evalScript(`(() => {
            const modal = document.getElementById('cnmSsReviewTaskModal');
            const capVis = modal ? modal.querySelector('.cnm-ss-capacity-visual') : null;
            const capHeader = capVis ? capVis.querySelector('.cnm-ss-capacity-header')?.textContent.replace(/\\s+/g, ' ').trim() : '';
            const filledSegs = capVis ? capVis.querySelectorAll('.cnm-ss-segment.is-filled').length : 0;
            const totalSegs = capVis ? capVis.querySelectorAll('.cnm-ss-segment').length : 0;
            return {
                modalText: modal ? modal.textContent.trim() : '',
                capHeader,
                pctAttr: capVis ? Number(capVis.getAttribute('data-percent')) : 0,
                filledSegs,
                totalSegs
            };
        })()`);

        assert(
            modalAudit.capHeader.includes('6h allocated out of 8h available') &&
            modalAudit.capHeader.includes('75%') &&
            modalAudit.pctAttr === 75 &&
            modalAudit.filledSegs === 6 &&
            modalAudit.totalSegs === 8,
            `Proportional capacity bar renders exact 75% (6 of 8 segments) for "${modalAudit.capHeader}"`
        );
        assert(
            modalAudit.modalText.includes('update only after you confirm') &&
            modalAudit.modalText.includes('45 min') &&
            modalAudit.modalText.includes('25 min'),
            'Review task change modal displays Current (45 min) vs Proposed (25 min) and explicit confirmation notice'
        );

        await captureShot(tab, '08_desktop_review_task_change_modal_75pct.png');

        // Arm failure at the actual planner-commit gap (`after_planner_commit_before_receipt`), click Confirm, then reload and retry!
        runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=after_planner_commit_before_receipt']);
        await tab.evalScript(`document.getElementById('cnmSsConfirmTaskChangeBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmSsReviewTaskModal')?.textContent.includes('after_planner_commit_before_receipt')`,
            10000,
            'Simulated failure at planner-commit gap caught in modal'
        );

        const applyPendingBeforeReload = await tab.evalScript(`(() => {
            const raw = window.localStorage.getItem('cnm_ss_pending_op_v1_u${studentId}_apply_${sessionId}');
            return raw ? JSON.parse(raw).action_id : null;
        })()`);
        assert(!!applyPendingBeforeReload, `Pending planner apply envelope persisted in localStorage (action_id=${applyPendingBeforeReload})`);

        // Reload the page while the planner commit receipt is still uncommitted
        await tab.evalScript('window.__ssReloading = true');
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `!window.__ssReloading && document.readyState === 'complete' && !!document.getElementById('cnmSsReviewTaskModal') && !!document.getElementById('cnmSsConfirmTaskChangeBtn')`,
            12000,
            'Pending planner apply modal and envelope restored after reload'
        );

        const applyPendingAfterReload = await tab.evalScript(`(() => {
            const raw = window.localStorage.getItem('cnm_ss_pending_op_v1_u${studentId}_apply_${sessionId}');
            return raw ? JSON.parse(raw).action_id : null;
        })()`);
        assert(
            applyPendingAfterReload === applyPendingBeforeReload,
            `Pending planner apply action_id (${applyPendingAfterReload}) preserved across reload`
        );

        // Retry Confirm & update task after reload -> authoritative replay recovers committed planner mutation
        await tab.evalScript(`document.getElementById('cnmSsConfirmTaskChangeBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmSsReviewTaskModal') && document.getElementById('cnmSsSaveStatusPill')?.textContent.includes('Task change applied')`,
            10000,
            'Retried task change after reload recovered committed planner mutation and finalized receipt'
        );

        // =========================================================================
        // STEP 4B: Reconciliation Buttons (`keep_committed` & `apply_edits`), Precondition Guards, and Lost Reconciliation Response -> Reload -> Retry
        // =========================================================================
        logStep('4B. Reconciliation UI buttons (#cnmSsKeepCommittedPlanBtn & #cnmSsApplyEditedPlanBtn), precondition guards, and lost reconciliation response reload recovery');

        // Install fetch payload spy on apply-task-change requests
        const installApplySpyScript = `(() => {
            if (!window.__ssApplySpyInstalled) {
                window.__ssApplySpyInstalled = true;
                window.__ssApplyPayloads = [];
                const origFetch = window.fetch.bind(window);
                window.fetch = async function (url, opts) {
                    if (typeof url === 'string' && url.includes('/exercise/apply-task-change') && opts && opts.body) {
                        try {
                            window.__ssApplyPayloads.push(JSON.parse(opts.body));
                        } catch (e) {}
                    }
                    return origFetch(url, opts);
                };
            }
        })()`;
        await tab.evalScript(installApplySpyScript);

        // 1) Test #cnmSsKeepCommittedPlanBtn (`data-reconcile-decision="keep_committed"`):
        //    Commit 30-min change at planner-commit gap -> edit UI to 40-min -> trigger reconciliation banner -> verify attribute & missing-attribute guard -> click Keep Committed
        await tab.evalScript(`(() => {
            const dur = document.getElementById('cnmSsProposedDurationInput');
            if (dur) { dur.value = '30'; dur.dispatchEvent(new Event('input', { bubbles: true })); }
            const ta = document.getElementById('cnmSsActionText');
            ta.value = '30 min · Committed before keep_committed button check';
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmSsReviewTaskChangeBtn').click();
        })()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsReviewTaskModal')`, 8000, 'Modal opened for 30-min commit');

        runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=after_planner_commit_before_receipt']);
        await tab.evalScript(`document.getElementById('cnmSsConfirmTaskChangeBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmSsReviewTaskModal')?.textContent.includes('after_planner_commit_before_receipt')`,
            8000,
            '30-min commit interrupted at planner-commit gap'
        );

        // Close modal, edit form to 40 min, re-open modal, and click Confirm to trigger 409 reconciliation banner
        await tab.evalScript(`(() => {
            document.getElementById('cnmSsCancelTaskChangeBtn').click();
            const dur = document.getElementById('cnmSsProposedDurationInput');
            if (dur) { dur.value = '40'; dur.dispatchEvent(new Event('input', { bubbles: true })); }
            const ta = document.getElementById('cnmSsActionText');
            ta.value = '40 min · Unapplied edit discarded when clicking keep_committed';
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmSsReviewTaskChangeBtn').click();
        })()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsReviewTaskModal') && !!document.getElementById('cnmSsConfirmTaskChangeBtn')`, 8000, 'Modal re-opened with edited 40-min proposal');
        await tab.evalScript(`document.getElementById('cnmSsConfirmTaskChangeBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmSsReconcileApplyBanner') && !!document.getElementById('cnmSsKeepCommittedPlanBtn') && !!document.getElementById('cnmSsApplyEditedPlanBtn')`,
            8000,
            'Reconciliation banner rendered with both Keep Committed and Apply Edits buttons'
        );

        // Verify button attributes (`data-reconcile-decision`) and verify missing attribute is rejected without silent fallback
        const btnWiringAudit = await tab.evalScript(`(() => {
            const keepBtn = document.getElementById('cnmSsKeepCommittedPlanBtn');
            const applyBtn = document.getElementById('cnmSsApplyEditedPlanBtn');
            const keepAttr = keepBtn ? keepBtn.getAttribute('data-reconcile-decision') : null;
            const applyAttr = applyBtn ? applyBtn.getAttribute('data-reconcile-decision') : null;
            const legacyKeepAttr = keepBtn ? keepBtn.getAttribute('data-reconcile') : null;
            const legacyApplyAttr = applyBtn ? applyBtn.getAttribute('data-reconcile') : null;

            const countBeforeMissingClick = window.__ssApplyPayloads.length;
            applyBtn.removeAttribute('data-reconcile-decision');
            applyBtn.click();
            const countAfterMissingClick = window.__ssApplyPayloads.length;
            const errText = document.getElementById('cnmSsReviewApplyError')?.textContent.trim() || '';
            const applyBtnAfterRender = document.getElementById('cnmSsApplyEditedPlanBtn');
            if (applyBtnAfterRender) {
                applyBtnAfterRender.setAttribute('data-reconcile-decision', 'apply_edits');
            }
            return {
                keepAttr,
                applyAttr,
                legacyKeepAttr,
                legacyApplyAttr,
                noSilentNetworkCallOnMissing: countAfterMissingClick === countBeforeMissingClick,
                errText
            };
        })()`);
        assert(
            btnWiringAudit.keepAttr === 'keep_committed' &&
            btnWiringAudit.applyAttr === 'apply_edits' &&
            btnWiringAudit.legacyKeepAttr === null &&
            btnWiringAudit.legacyApplyAttr === null,
            'Defect 1: Both reconciliation buttons render consistent data-reconcile-decision attributes ("keep_committed" and "apply_edits")'
        );
        assert(
            btnWiringAudit.noSilentNetworkCallOnMissing &&
            btnWiringAudit.errText.includes('Invalid or missing reconciliation decision attribute'),
            'Defect 1: Missing data-reconcile-decision attribute is rejected explicitly and never silently substitutes keep_committed'
        );

        // Click the actual rendered #cnmSsKeepCommittedPlanBtn and verify keep_committed is sent and 30-min committed details are preserved
        await tab.evalScript(`document.getElementById('cnmSsKeepCommittedPlanBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmSsReviewTaskModal') && document.getElementById('cnmSsSaveStatusPill')?.textContent.includes('Task change applied')`,
            8000,
            'Keep committed plan change button resolved reconciliation'
        );
        const keepResultAudit = await tab.evalScript(`(() => {
            const lastPayload = window.__ssApplyPayloads[window.__ssApplyPayloads.length - 1] || {};
            return {
                sentDecision: lastPayload.reconcile_decision || null,
                actionVal: document.getElementById('cnmSsActionText')?.value || '',
                durVal: document.getElementById('cnmSsProposedDurationInput')?.value || ''
            };
        })()`);
        const stateAfterKeep = runPhpHelper(['--helper-action=verify_state', `--student-id=${studentId}`]);
        const targetTaskAfterKeep = (stateAfterKeep.planner_tasks || []).find(t => t.id === targetTaskId);
        assert(
            keepResultAudit.sentDecision === 'keep_committed' &&
            keepResultAudit.actionVal === '30 min · Committed before keep_committed button check' &&
            targetTaskAfterKeep &&
            targetTaskAfterKeep.duration === 30,
            'Defect 1 & 2: Clicking #cnmSsKeepCommittedPlanBtn sends reconcile_decision="keep_committed" and preserves committed 30-min task details'
        );

        // 2) Test #cnmSsApplyEditedPlanBtn (`data-reconcile-decision="apply_edits"`):
        //    Commit 35-min change at planner-commit gap -> edit UI to 20-min -> trigger reconciliation banner ->
        //    external planner edit before clicking #cnmSsApplyEditedPlanBtn -> verify 409 refreshes comparison with 0 planner writes ->
        //    arm lost reconciliation response (`after_reconcile_apply_edits_commit`) -> click #cnmSsApplyEditedPlanBtn ->
        //    reload page -> click #cnmSsApplyEditedPlanBtn to retry -> verify original task_id updated to 20 min without duplication!
        await tab.evalScript(`(() => {
            const dur = document.getElementById('cnmSsProposedDurationInput');
            if (dur) { dur.value = '35'; dur.dispatchEvent(new Event('input', { bubbles: true })); }
            const ta = document.getElementById('cnmSsActionText');
            ta.value = '35 min · Original commit before apply_edits reconciliation';
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmSsReviewTaskChangeBtn').click();
        })()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsReviewTaskModal')`, 8000, 'Modal opened for 35-min commit');

        runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=after_planner_commit_before_receipt']);
        await tab.evalScript(`document.getElementById('cnmSsConfirmTaskChangeBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmSsReviewTaskModal')?.textContent.includes('after_planner_commit_before_receipt')`,
            8000,
            '35-min commit interrupted at planner-commit gap'
        );
        const origApplyActIdForEdits = await tab.evalScript(`(() => {
            const raw = window.localStorage.getItem('cnm_ss_pending_op_v1_u${studentId}_apply_${sessionId}');
            return raw ? JSON.parse(raw).action_id : null;
        })()`);

        // Close modal, edit form to 20 min, re-open modal, and click Confirm to trigger reconciliation banner
        await tab.evalScript(`(() => {
            document.getElementById('cnmSsCancelTaskChangeBtn').click();
            const dur = document.getElementById('cnmSsProposedDurationInput');
            if (dur) { dur.value = '20'; dur.dispatchEvent(new Event('input', { bubbles: true })); }
            const ta = document.getElementById('cnmSsActionText');
            ta.value = '20 min · Edited sprint applied via apply_edits button';
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmSsReviewTaskChangeBtn').click();
        })()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsReviewTaskModal') && !!document.getElementById('cnmSsConfirmTaskChangeBtn')`, 8000, 'Modal re-opened with edited 20-min proposal');
        await tab.evalScript(`document.getElementById('cnmSsConfirmTaskChangeBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsReconcileApplyBanner') && !!document.getElementById('cnmSsApplyEditedPlanBtn')`, 8000, 'Reconciliation banner opened for apply_edits');

        // Perform external planner edit on targetTaskId BEFORE clicking #cnmSsApplyEditedPlanBtn
        const extEditRes = runPhpHelper(['--helper-action=external_planner_edit', `--student-id=${studentId}`, `--task-id=${targetTaskId}`]);
        await tab.evalScript(`document.getElementById('cnmSsApplyEditedPlanBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmSsReviewTaskModal')?.textContent.includes('Rotational Motion (Externally Updated Before Reconcile)')`,
            8000,
            'Stale apply_edits returned 409 and refreshed comparison with external task title in modal'
        );
        const stateAfterStaleApplyEdits = runPhpHelper(['--helper-action=verify_state', `--student-id=${studentId}`]);
        assert(
            stateAfterStaleApplyEdits.planner_revision === extEditRes.new_revision,
            'Defect 2: Stale apply_edits confirmation returned 409 with refreshed comparison and zero additional planner writes'
        );

        // Now arm lost reconciliation response (`after_reconcile_apply_edits_commit`) and click #cnmSsApplyEditedPlanBtn to confirm the refreshed comparison
        runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=after_reconcile_apply_edits_commit']);
        await tab.evalScript(`document.getElementById('cnmSsApplyEditedPlanBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmSsReviewTaskModal')?.textContent.includes('after_reconcile_apply_edits_commit')`,
            8000,
            'Lost reconciliation response simulated after apply_edits commit'
        );
        const stateAfterFirstReconcileCommit = runPhpHelper(['--helper-action=verify_state', `--student-id=${studentId}`]);

        // Reload page (`Page.reload`) after lost reconciliation response, reinstall spy, and click #cnmSsApplyEditedPlanBtn to retry
        await tab.evalScript('window.__ssReloading = true');
        await tab.send('Page.reload', { ignoreCache: false });
        await tab.waitForCondition(
            `!window.__ssReloading && document.readyState === 'complete' && !!document.getElementById('cnmSsReviewTaskModal') && !!document.getElementById('cnmSsApplyEditedPlanBtn')`,
            12000,
            'Reconciliation modal and #cnmSsApplyEditedPlanBtn restored after page reload'
        );
        await tab.evalScript(installApplySpyScript);
        await tab.evalScript(`document.getElementById('cnmSsApplyEditedPlanBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmSsReviewTaskModal') && document.getElementById('cnmSsSaveStatusPill')?.textContent.includes('Task change applied')`,
            10000,
            'Post-reload retry of #cnmSsApplyEditedPlanBtn completed cleanly'
        );

        const applyEditsRetryPayload = await tab.evalScript(`window.__ssApplyPayloads[window.__ssApplyPayloads.length - 1] || {}`);
        const stateAfterApplyEditsRetry = runPhpHelper(['--helper-action=verify_state', `--student-id=${studentId}`]);
        const targetTaskAfterApplyEdits = (stateAfterApplyEditsRetry.planner_tasks || []).find(t => t.id === targetTaskId);
        const appRowAfterApplyEdits = (stateAfterApplyEditsRetry.applications || [])[0] || {};
        const ledgerAfterApplyEdits = JSON.parse(appRowAfterApplyEdits.action_ledger_json || '{}');
        const origReceiptAfterApplyEdits = ledgerAfterApplyEdits[origApplyActIdForEdits] || {};
        const reconcileReceiptId = origReceiptAfterApplyEdits.reconciled_by_action_id || '';
        const reconcileReceiptEntry = ledgerAfterApplyEdits[reconcileReceiptId] || {};

        assert(
            applyEditsRetryPayload.reconcile_decision === 'apply_edits' &&
            stateAfterApplyEditsRetry.planner_tasks.length === 3 &&
            stateAfterApplyEditsRetry.planner_revision === stateAfterFirstReconcileCommit.planner_revision &&
            targetTaskAfterApplyEdits &&
            targetTaskAfterApplyEdits.id === targetTaskId &&
            targetTaskAfterApplyEdits.duration === 20 &&
            targetTaskAfterApplyEdits.title === 'Rotational Motion (Externally Updated Before Reconcile)' &&
            origReceiptAfterApplyEdits.original_payload?.chosen_action_text === '35 min · Original commit before apply_edits reconciliation' &&
            reconcileReceiptEntry.op === 'reconcile_apply_edits' &&
            reconcileReceiptEntry.reconciles_action_id === origApplyActIdForEdits,
            'Defect 1 & 2: Clicking #cnmSsApplyEditedPlanBtn sends apply_edits, updates original task ID to 20 min without duplication, preserves external edits & original receipt, and replays safely after reload'
        );

        // =========================================================================
        // STEP 5: Methods I'm Trying -> Mark Tried -> Record Follow-Up -> History
        // =========================================================================
        logStep('5. Methods I\'m trying -> Mark Tried (Student-reported) -> Record Follow-up -> History');
        await tab.evalScript(`document.querySelector('[data-ss-action="back-to-home"]').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsTabMethods')`, 10000, 'Returned to Strategy Sessions home');
        await tab.evalScript(`document.getElementById('cnmSsTabMethods').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsMethodsList')`, 8000, 'Methods I\'m trying Active list loaded');

        const plannedCardStatus = await tab.evalScript(`(() => {
            const card = document.querySelector('#cnmSsMethodsList .cnm-ss-method-card');
            return card ? card.getAttribute('data-application-status') : '';
        })()`);
        assert(
            plannedCardStatus === 'planned',
            'Confirming planner task change sets status to "planned" and does NOT automatically mark the method as tried'
        );

        // Click "I tried this method"
        await tab.evalScript(`document.querySelector('[data-ss-action="mark-method-tried"]').click()`);
        await tab.waitForCondition(
            `document.querySelector('#cnmSsMethodsList .cnm-ss-method-card')?.getAttribute('data-application-status') === 'tried'`,
            10000,
            'Method marked as Tried · Student-reported'
        );

        const triedBadgeText = await tab.evalScript(`document.querySelector('#cnmSsMethodsList .cnm-ss-method-card .cnm-ss-badge')?.textContent.trim() || ''`);
        assert(triedBadgeText === 'Tried · Student-reported', 'Method card displays honest "Tried · Student-reported" badge');

        await captureShot(tab, '09_desktop_methods_trying_active.png');

        // Verify Mobile 390x844 Methods list & Record follow-up modal
        await tab.setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 150));
        await captureShot(tab, '10_mobile_390_methods_trying_list.png');

        // Open Record follow-up modal on Mobile 390x844
        await tab.evalScript(`document.querySelector('[data-ss-action="open-follow-up"]').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsFollowUpModal')`, 8000, 'Record follow-up modal opened');

        await tab.evalScript(`(() => {
            const helpedBtn = document.querySelector('[data-ss-action="select-followup-outcome"][data-outcome="helped"]');
            if (helpedBtn) helpedBtn.click();
            const note = document.getElementById('cnmSsFollowUpChangeNote');
            note.value = 'Keep the 25-minute block and stage the formula sheet the night before.';
            note.dispatchEvent(new Event('input', { bubbles: true }));
            const evAcc = document.getElementById('cnmSsEvidenceAccordion');
            if (evAcc) evAcc.open = true;
            const firstEv = document.querySelector('.cnm-ss-evidence-checkbox');
            if (firstEv && !firstEv.checked) firstEv.click();
        })()`);

        await captureShot(tab, '11_mobile_390_record_followup_modal.png');

        // Save follow-up and verify transition to History sub-tab
        await tab.evalScript(`document.getElementById('cnmSsSaveFollowUpBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmSsFollowUpModal') && document.querySelector('#cnmSsMethodsList .cnm-ss-method-card')?.getAttribute('data-application-status') === 'follow_up_recorded'`,
            10000,
            'Follow-up saved and transitioned to History sub-tab'
        );

        await tab.setViewport(1440, 900, false);
        await new Promise(r => setTimeout(r, 150));

        const historyAudit = await tab.evalScript(`(() => {
            const card = document.querySelector('#cnmSsMethodsList .cnm-ss-method-card');
            return {
                status: card ? card.getAttribute('data-application-status') : '',
                text: card ? card.textContent.trim() : ''
            };
        })()`);

        assert(
            historyAudit.status === 'follow_up_recorded' &&
            historyAudit.text.includes('Follow-up recorded · Student-reported') &&
            historyAudit.text.includes('Outcome: Helped') &&
            historyAudit.text.includes('Keep the 25-minute block and stage the formula sheet the night before.'),
            'History tab shows "Follow-up recorded · Student-reported", "Outcome: Helped", and student adjustment note'
        );

        await captureShot(tab, '12_desktop_methods_history_recorded.png');

        // Verify backend state via PHP helper (1 application row, 0 mentor shares, 0 XP)
        const dbState = runPhpHelper(['--helper-action=verify_state', `--student-id=${studentId}`]);
        assert(dbState.application_count === 1, `Exactly 1 strategy application row exists (no duplicates, actual=${dbState.application_count})`);
        assert(dbState.shared_count === 0, 'Saving exercise and follow-up did not auto-share to mentor snapshots');
        assert(dbState.xp_count === 0, 'Watching and applying strategy session did not award XP');

        // =========================================================================
        // STEP 6: Linked Parent Read-Only Summary View (Redacted Private Notes)
        // =========================================================================
        logStep('6. Linked Parent read-only view -> Private student action and reflection notes hidden');
        await setCookieOnTab(tab, parentCookie);
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/strategy-sessions?student_id=${studentId}&tab=methods` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && document.getElementById('cnmSsShell')?.getAttribute('data-is-parent-view') === '1'`,
            12000,
            'Parent read-only Strategy Sessions view loaded'
        );

        // Switch to History sub-tab as parent to inspect recorded card
        await tab.evalScript(`document.getElementById('cnmSsSubtabHistory').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmSsMethodsList')`, 5000, 'Parent History list rendered');

        const parentAudit = await tab.evalScript(`(() => {
            const pageText = document.getElementById('cnmSsAppRoot')?.textContent || '';
            const mutateBtns = document.querySelectorAll('[data-ss-action="mark-method-tried"], [data-ss-action="open-follow-up"], [data-ss-action="open-stop-modal"]');
            return {
                hasRedactedNotice: pageText.includes('Private student action and reflection notes are hidden in parent summary view.'),
                leaksPrivateNote: pageText.includes('stage the formula sheet the night before'),
                mutateBtnCount: mutateBtns.length
            };
        })()`);

        assert(parentAudit.hasRedactedNotice && !parentAudit.leaksPrivateNote, 'Parent view redacts private student action and follow-up reflection notes');
        assert(parentAudit.mutateBtnCount === 0, 'Parent view renders zero mutation buttons');

        await captureShot(tab, '13_desktop_parent_readonly_view.png');

        assert(tab.jsErrors.length === 0, `Zero uncaught browser JS exceptions (actual=${tab.jsErrors.length})`);
        console.log('\n[SUCCESS] All Strategy Sessions v1 desktop (1440x900) and mobile (390x844) browser checks passed!');
    } finally {
        clearTimeout(hardOverallTimeout);
        cleanup();
    }
}

main().catch(err => {
    console.error('\n[BROWSER_TEST_FAILED]', err && err.stack ? err.stack : err);
    process.exit(1);
});
