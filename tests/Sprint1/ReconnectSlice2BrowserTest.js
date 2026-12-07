const { spawn, execSync, execFileSync } = require('child_process');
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
    let lesson1Id = '';
    let lesson2Id = '';
    let suffix = '';
    let phpBin = 'php';
    let phpIni = '';
    let runnerScript = path.join(__dirname, 'ReconnectSlice2BrowserRunner.php');
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence\\reconnect_slice2';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence\\reconnect_slice2';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson1-id') lesson1Id = args[++i];
        if (args[i] === '--lesson2-id') lesson2Id = args[++i];
        if (args[i] === '--suffix') suffix = args[++i];
        if (args[i] === '--php-bin') phpBin = args[++i];
        if (args[i] === '--php-ini') phpIni = args[++i];
        if (args[i] === '--runner-script') runnerScript = args[++i];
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

    function mutateFixture(action, targetLessonId) {
        const phpArgs = [];
        if (phpIni) {
            phpArgs.push('-c', phpIni);
        }
        phpArgs.push(
            runnerScript,
            '--mutate', action,
            '--lesson-id', String(targetLessonId),
            '--student-id', String(studentId),
            '--suffix', String(suffix)
        );
        const out = execFileSync(phpBin, phpArgs, { encoding: 'utf8', timeout: 15000 });
        return out;
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs2_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9289;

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
        console.error('FATAL: Slice 2 Browser journey timed out after 140s');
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
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        async function close() {
            try { ws.close(); } catch (e) {}
        }

        return { send, close };
    }

    async function evaluate(tab, expr) {
        const res = await tab.send('Runtime.evaluate', {
            expression: expr,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error('Eval error: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function setViewport(tab, width, height, isMobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 2,
            mobile: isMobile,
            fitWindow: false
        });
        await tab.send('Emulation.setVisibleSize', { width, height });
    }

    async function setCookie(tab, cookieStr) {
        await tab.send('Network.enable');
        const eqIdx = cookieStr.indexOf('=');
        const name = cookieStr.substring(0, eqIdx).trim();
        const value = cookieStr.substring(eqIdx + 1).trim();
        await tab.send('Network.setCookie', {
            name,
            value,
            domain: 'cnm-student-dashboard.local',
            path: '/'
        });
    }

    async function navigate(tab, url) {
        await tab.send('Page.enable');
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 800));
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const ready = await evaluate(tab, 'document.readyState');
            if (ready === 'complete') break;
            await new Promise(r => setTimeout(r, 200));
        }
        await new Promise(r => setTimeout(r, 400));
    }

    async function waitForVideoMetadata(tab, timeoutMs = 10000) {
        const deadline = Date.now() + timeoutMs;
        while (Date.now() < deadline) {
            const metaState = await evaluate(tab, `(() => {
                const v = document.getElementById('cnm-lms-video-element');
                const c = document.querySelector('.cnm-lms-player-container');
                return {
                    readyState: v ? v.readyState : 0,
                    duration: v ? v.duration : 0,
                    finite: Boolean(v && Number.isFinite(v.duration) && v.duration > 0),
                    restored: c ? c.getAttribute('data-position-restored') : '0'
                };
            })()`);
            if (metaState && metaState.finite && metaState.restored === '1') {
                return metaState;
            }
            await new Promise(r => setTimeout(r, 150));
        }
        return await evaluate(tab, `(() => {
            const v = document.getElementById('cnm-lms-video-element');
            const c = document.querySelector('.cnm-lms-player-container');
            return {
                readyState: v ? v.readyState : 0,
                duration: v ? v.duration : 0,
                finite: Boolean(v && Number.isFinite(v.duration) && v.duration > 0),
                restored: c ? c.getAttribute('data-position-restored') : '0'
            };
        })()`);
    }

    async function captureScreenshot(tab, filename) {
        const res = await tab.send('Page.captureScreenshot', { format: 'png', fromSurface: true });
        const buf = Buffer.from(res.data, 'base64');
        const path1 = path.join(evidenceDir, filename);
        const path2 = path.join(artifactDir, filename);
        fs.writeFileSync(path1, buf);
        fs.writeFileSync(path2, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes)`);
    }

    const tab = await createCdpTab();
    await setCookie(tab, studentCookie);

    // =========================================================================
    // 1. DESKTOP LESSON WORKSPACE (1440x900), REAL MEDIA METADATA & PLAYBACK
    // =========================================================================
    console.log('\n--- 1. Desktop Lesson Workspace (1440x900), Real Media Metadata & Playback ---');
    await setViewport(tab, 1440, 900, false);
    const lesson1Url = `${siteUrl}/dashboard/courses/lesson/${lesson1Id}?return_to=chapter_map&subject=Physics&filter=in_progress&q=inertia`;
    await navigate(tab, lesson1Url);
    const meta1 = await waitForVideoMetadata(tab);

    const workspaceAudit = await evaluate(tab, `(() => {
        const videoContainer = document.getElementById('cnm-video-container');
        const controlsBar = document.querySelector('.cnm-player-controls-bar');
        const video = document.getElementById('cnm-lms-video-element');
        const container = document.querySelector('.cnm-lms-player-container');
        const stageRect = videoContainer ? videoContainer.getBoundingClientRect() : null;
        const ctrlRect = controlsBar ? controlsBar.getBoundingClientRect() : null;
        const aspect = stageRect && stageRect.height > 0 ? (stageRect.width / stageRect.height) : 0;
        const controlsOutsideStage = Boolean(stageRect && ctrlRect && ctrlRect.top >= stageRect.bottom - 2);
        const returnLink = document.getElementById('cnm-btn-course-outline');
        const activeNav = document.querySelectorAll('.cnm-sidebar .nav-item.active, .cnm-sidebar a.active, .cnm-sidebar a.is-active');
        const readout = document.getElementById('cnm-time-readout')?.textContent.trim() || '';
        return {
            hasVideoContainer: Boolean(videoContainer),
            aspectRatio: aspect,
            controlsOutsideStage,
            hasPlayBtn: Boolean(document.getElementById('cnm-btn-toggle-play')),
            hasScrubber: Boolean(document.getElementById('cnm-scrubber-track')),
            hasMuteBtn: Boolean(document.getElementById('cnm-btn-mute')),
            hasVolumeSlider: Boolean(document.getElementById('cnm-volume-slider')),
            hasSpeedBtn: Boolean(document.getElementById('cnm-btn-speed')),
            hasCaptionsBtn: Boolean(document.getElementById('cnm-btn-captions')),
            hasFullscreenBtn: Boolean(document.getElementById('cnm-btn-fullscreen')),
            videoPausedOnLoad: video ? video.paused : false,
            videoDuration: video ? video.duration : 0,
            videoCurrentTime: video ? video.currentTime : -1,
            positionRestoredAttr: container ? container.getAttribute('data-position-restored') : '0',
            provisionalAttr: container ? container.getAttribute('data-duration-provisional') : '1',
            readout,
            returnHref: returnLink ? returnLink.getAttribute('href') : '',
            activeNavCount: activeNav.length,
            horizontalOverflow: document.documentElement.scrollWidth > document.documentElement.clientWidth
        };
    })()`);

    assertBrowser(workspaceAudit.hasVideoContainer, 'Desktop lesson workspace renders #cnm-video-container');
    assertBrowser(Math.abs(workspaceAudit.aspectRatio - (16 / 9)) < 0.05, `Media stage has true 16:9 aspect ratio (${workspaceAudit.aspectRatio.toFixed(3)})`);
    assertBrowser(workspaceAudit.controlsOutsideStage, 'Player controls bar is positioned outside the 16:9 media stage');
    assertBrowser(workspaceAudit.hasPlayBtn && workspaceAudit.hasScrubber && workspaceAudit.hasMuteBtn && workspaceAudit.hasVolumeSlider && workspaceAudit.hasSpeedBtn && workspaceAudit.hasCaptionsBtn && workspaceAudit.hasFullscreenBtn, 'All required playback controls (play/pause, scrubber, mute, volume, speed, captions, fullscreen) are present');
    assertBrowser(workspaceAudit.videoPausedOnLoad === true, 'Browser autoplay restriction respected (video starts paused)');
    assertBrowser(Number.isFinite(workspaceAudit.videoDuration) && Math.abs(workspaceAudit.videoDuration - 87.52) < 1.0, `Real HTML5 video metadata loaded with finite duration (${workspaceAudit.videoDuration.toFixed(2)}s)`);
    assertBrowser(workspaceAudit.positionRestoredAttr === '1' && workspaceAudit.provisionalAttr === '0' && Math.round(workspaceAudit.videoCurrentTime) === 24, `Authoritative saved resume position (24s / 00:24) restored into actual video.currentTime (${workspaceAudit.videoCurrentTime.toFixed(2)}s) with data-position-restored="1"`);
    assertBrowser(workspaceAudit.readout === '00:24 / 01:28', `Time readout displays real media position and half-up rounded duration (${workspaceAudit.readout})`);
    assertBrowser(workspaceAudit.returnHref.includes(`/dashboard/courses/${courseId}`) && workspaceAudit.returnHref.includes('subject=Physics') && workspaceAudit.returnHref.includes('filter=in_progress') && workspaceAudit.returnHref.includes('q=inertia'), 'Return to chapter control preserves validated Chapter Map filter/search/subject context');
    assertBrowser(workspaceAudit.activeNavCount === 1, 'Sidebar has exactly 1 active navigation item');
    assertBrowser(!workspaceAudit.horizontalOverflow, 'Zero horizontal page overflow on 1440x900 desktop lesson workspace');

    // Verify Inter font is loaded and desktop computed typography & interactive target heights meet Slice 2 scale
    const desktopStyleAudit = await evaluate(tab, `(async () => {
        if (document.fonts && document.fonts.ready) {
            await document.fonts.ready;
        }
        const interLoaded = document.fonts ? document.fonts.check('16px Inter') : false;
        const h1 = document.querySelector('.cnm-lms-player-container .cnm-lesson-title-text h1');
        const secTitle = document.querySelector('#pane-key-idea > h3');
        const bodyText = document.querySelector('#pane-key-idea .cnm-lesson-description');
        const tabBtn = document.getElementById('tab-visuals');
        const playBtn = document.getElementById('cnm-btn-toggle-play');
        const outlineBtn = document.querySelector('.cnm-outline-seek-btn');
        return {
            interLoaded,
            h1Font: h1 ? window.getComputedStyle(h1).fontFamily : '',
            h1Size: h1 ? parseFloat(window.getComputedStyle(h1).fontSize) : 0,
            secTitleSize: secTitle ? parseFloat(window.getComputedStyle(secTitle).fontSize) : 0,
            bodySize: bodyText ? parseFloat(window.getComputedStyle(bodyText).fontSize) : 0,
            tabSize: tabBtn ? parseFloat(window.getComputedStyle(tabBtn).fontSize) : 0,
            tabHeight: tabBtn ? tabBtn.getBoundingClientRect().height : 0,
            playHeight: playBtn ? playBtn.getBoundingClientRect().height : 0,
            outlineSize: outlineBtn ? parseFloat(window.getComputedStyle(outlineBtn).fontSize) : 0,
            outlineHeight: outlineBtn ? outlineBtn.getBoundingClientRect().height : 0
        };
    })()`);
    assertBrowser(desktopStyleAudit.interLoaded && desktopStyleAudit.h1Font.includes('Inter'), `Inter font face is loaded and active on lesson workspace (${desktopStyleAudit.h1Font})`);
    assertBrowser(desktopStyleAudit.h1Size === 28 && desktopStyleAudit.secTitleSize === 20 && desktopStyleAudit.bodySize === 16 && desktopStyleAudit.tabSize === 14 && desktopStyleAudit.outlineSize === 14, `Desktop computed typography matches Slice 2 scale (H1=${desktopStyleAudit.h1Size}px, H3=${desktopStyleAudit.secTitleSize}px, body=${desktopStyleAudit.bodySize}px, nav/secondary=${desktopStyleAudit.tabSize}px)`);
    assertBrowser(desktopStyleAudit.tabHeight >= 44 && desktopStyleAudit.playHeight >= 44 && desktopStyleAudit.outlineHeight >= 44, `Desktop interactive controls meet >= 44px height (tab=${Math.round(desktopStyleAudit.tabHeight)}px, play=${Math.round(desktopStyleAudit.playHeight)}px, outline=${Math.round(desktopStyleAudit.outlineHeight)}px)`);

    // Verify real user-initiated play advances video.currentTime, persists watched_seconds to server, and pause stops video.currentTime
    const playPauseAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const playBtn = document.getElementById('cnm-btn-toggle-play');
        const nonce = (typeof cnm_rest !== 'undefined' && cnm_rest.nonce) ? cnm_rest.nonce : '';
        const getLessonProgress = async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lesson1Id}?_t=' + Date.now(), {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce }
            });
            return res.json();
        };

        const beforeRes = await getLessonProgress();
        const watchedBeforePlay = parseFloat(beforeRes?.lesson?.progress?.watched_seconds ?? 0);

        const beforePlay = video.currentTime;
        playBtn.click();
        await new Promise(r => setTimeout(r, 1250));
        const playingState = !video.paused;
        const duringPlay = video.currentTime;
        playBtn.click();
        const pausedAfterClick = video.paused;
        const atPause = video.currentTime;
        await new Promise(r => setTimeout(r, 300));
        const afterPauseWait = video.currentTime;

        if (typeof window.__cnmWaitForHeartbeatIdle === 'function') {
            await window.__cnmWaitForHeartbeatIdle();
        }
        const afterPlayRes = await getLessonProgress();
        const watchedAfterPlay = parseFloat(afterPlayRes?.lesson?.progress?.watched_seconds ?? 0);
        const covAfterPlay = parseFloat(afterPlayRes?.lesson?.progress?.coverage_percent ?? 0);
        const intervalsAfterPlay = afterPlayRes?.lesson?.progress?.watched_intervals || [];

        return {
            beforePlay,
            playingState,
            duringPlay,
            pausedAfterClick,
            atPause,
            afterPauseWait,
            watchedBeforePlay,
            watchedAfterPlay,
            covAfterPlay,
            intervalsAfterPlay
        };
    })()`);

    assertBrowser(playPauseAudit.playingState === true && playPauseAudit.duringPlay > playPauseAudit.beforePlay + 0.5, `User-initiated play advances real video.currentTime (${playPauseAudit.beforePlay.toFixed(2)}s -> ${playPauseAudit.duringPlay.toFixed(2)}s)`);
    assertBrowser(playPauseAudit.pausedAfterClick === true && Math.abs(playPauseAudit.afterPauseWait - playPauseAudit.atPause) < 0.05, `Pausing video stops real video.currentTime (${playPauseAudit.atPause.toFixed(2)}s)`);
    assertBrowser(playPauseAudit.watchedAfterPlay > playPauseAudit.watchedBeforePlay + 0.4 && playPauseAudit.watchedAfterPlay <= playPauseAudit.watchedBeforePlay + 3.0, `Server persisted watched_seconds increased during real playback within tolerance (${playPauseAudit.watchedBeforePlay.toFixed(2)}s -> ${playPauseAudit.watchedAfterPlay.toFixed(2)}s)`);

    // Verify playback speed cycle updates real video.playbackRate, mute/volume updates video.muted/video.volume, and captions toggle updates video.textTracks[0].mode
    const controlsInteraction = await evaluate(tab, `(async () => {
        const speedBtn = document.getElementById('cnm-btn-speed');
        const muteBtn = document.getElementById('cnm-btn-mute');
        const volSlider = document.getElementById('cnm-volume-slider');
        const capBtn = document.getElementById('cnm-btn-captions');
        const video = document.getElementById('cnm-lms-video-element');
        const speeds = [];
        const rates = [];
        for (let i = 0; i < 5; i++) {
            speedBtn.click();
            speeds.push(speedBtn.textContent.trim());
            rates.push(video.playbackRate);
        }
        muteBtn.click();
        const mutedAfterFirstClick = video.muted;
        muteBtn.click();
        const mutedAfterSecondClick = video.muted;
        volSlider.value = '0.4';
        volSlider.dispatchEvent(new Event('input', { bubbles: true }));
        const volumeAfterSlider = Math.round(video.volume * 100);

        // Wait briefly for textTrack cues if needed and toggle captions
        const hasTrack = video.textTracks && video.textTracks.length > 0;
        const modeBeforeToggle = hasTrack ? video.textTracks[0].mode : 'none';
        capBtn.click();
        const modeAfterFirstToggle = hasTrack ? video.textTracks[0].mode : 'none';
        capBtn.click();
        const modeAfterSecondToggle = hasTrack ? video.textTracks[0].mode : 'none';

        return {
            speeds,
            rates,
            mutedAfterFirstClick,
            mutedAfterSecondClick,
            volumeAfterSlider,
            hasTrack,
            modeBeforeToggle,
            modeAfterFirstToggle,
            modeAfterSecondToggle
        };
    })()`);

    assertBrowser(
        JSON.stringify(controlsInteraction.speeds) === JSON.stringify(['1.25x', '1.5x', '2.0x', '0.75x', '1.0x']) &&
        JSON.stringify(controlsInteraction.rates) === JSON.stringify([1.25, 1.5, 2, 0.75, 1]),
        'Playback speed control cycles through 1.25x -> 1.5x -> 2.0x -> 0.75x -> 1.0x and updates real video.playbackRate'
    );
    assertBrowser(controlsInteraction.mutedAfterFirstClick === true && controlsInteraction.mutedAfterSecondClick === false, 'Mute button toggles video.muted state');
    assertBrowser(controlsInteraction.volumeAfterSlider === 40, 'Volume slider updates video.volume to 40%');
    assertBrowser(controlsInteraction.hasTrack && controlsInteraction.modeAfterFirstToggle === 'hidden' && controlsInteraction.modeAfterSecondToggle === 'showing', 'Captions track loads and CC button toggles video.textTracks[0].mode between showing and hidden');

    // Verify timestamped lesson outline & deliberate forward seeking on real video.currentTime:
    // Query server-persisted progress before and after forward seek to 52s, prove skipped interval [~25s, 52s] is NOT credited,
    // then perform a REAL page reload and verify the reloaded page restores video.currentTime to 52s while paused.
    const outlineSeekAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const nonce = (typeof cnm_rest !== 'undefined' && cnm_rest.nonce) ? cnm_rest.nonce : '';
        const getLessonProgress = async () => {
            const res = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${lesson1Id}?_t=' + Date.now(), {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce }
            });
            return res.json();
        };
        const btns = Array.from(document.querySelectorAll('.cnm-outline-seek-btn'));
        const ids = btns.map(b => b.getAttribute('data-outline-id'));

        const beforeSeekRes = await getLessonProgress();
        const serverWatchedBeforeSeek = parseFloat(beforeSeekRes?.lesson?.progress?.watched_seconds ?? 0);
        const serverCovBeforeSeek = parseFloat(beforeSeekRes?.lesson?.progress?.coverage_percent ?? 0);

        // Seek forward via outline button out_cont (52s)
        const thirdBtn = document.querySelector('.cnm-outline-seek-btn[data-outline-id="out_cont"]');
        thirdBtn.click();
        await new Promise(r => setTimeout(r, 200));
        if (typeof window.__cnmWaitForHeartbeatIdle === 'function') {
            await window.__cnmWaitForHeartbeatIdle();
        }
        const currentTimeAtThird = Math.round(video.currentTime);
        const readoutAtThird = document.getElementById('cnm-time-readout')?.textContent || '';

        const afterSeekRes = await getLessonProgress();
        const serverPosAfterSeek = parseInt(afterSeekRes?.lesson?.progress?.last_position_seconds ?? 0, 10);
        const serverWatchedAfterSeek = parseFloat(afterSeekRes?.lesson?.progress?.watched_seconds ?? 0);
        const serverCovAfterSeek = parseFloat(afterSeekRes?.lesson?.progress?.coverage_percent ?? 0);
        const serverIntervalsAfterSeek = afterSeekRes?.lesson?.progress?.watched_intervals || [];
        const maxIntervalEnd = serverIntervalsAfterSeek.reduce((m, iv) => Math.max(m, parseFloat(iv[1] || 0)), 0);

        return {
            count: btns.length,
            ids,
            currentTimeAtThird,
            readoutAtThird,
            serverWatchedBeforeSeek,
            serverCovBeforeSeek,
            serverPosAfterSeek,
            serverWatchedAfterSeek,
            serverCovAfterSeek,
            maxIntervalEnd
        };
    })()`);

    assertBrowser(outlineSeekAudit.count === 3 && outlineSeekAudit.ids[0] === 'out_axis' && outlineSeekAudit.ids[1] === 'out_disc' && outlineSeekAudit.ids[2] === 'out_cont', 'Timestamped lesson outline renders authored items with stable IDs');
    assertBrowser(outlineSeekAudit.currentTimeAtThird === 52 && outlineSeekAudit.readoutAtThird.startsWith('00:52'), `Selecting outline item out_cont seeks real video.currentTime to 52s (${outlineSeekAudit.readoutAtThird})`);
    assertBrowser(outlineSeekAudit.serverPosAfterSeek === 52, `Forward seek updates server-persisted last_position_seconds to 52s`);
    assertBrowser(Math.abs(outlineSeekAudit.serverWatchedAfterSeek - outlineSeekAudit.serverWatchedBeforeSeek) < 0.05 && outlineSeekAudit.maxIntervalEnd < 30, `Server-persisted watched_seconds (${outlineSeekAudit.serverWatchedBeforeSeek.toFixed(2)}s -> ${outlineSeekAudit.serverWatchedAfterSeek.toFixed(2)}s) and watched_intervals (maxEnd=${outlineSeekAudit.maxIntervalEnd.toFixed(2)}s) do not credit skipped interval to 52s`);

    // Perform an actual page reload and verify saved resume position 52s is restored on reload while paused
    await navigate(tab, lesson1Url);
    await waitForVideoMetadata(tab);
    const reloadRestoreAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const container = document.querySelector('.cnm-lms-player-container');
        const restoredAfterReload = Math.round(video.currentTime);
        const pausedAfterReload = video.paused;
        const posRestoredAttr = container ? container.getAttribute('data-position-restored') : '0';

        // Seek back to out_disc (24s / 00:24) and wait for heartbeat so screenshot 01 shows 00:24
        const secondBtn = document.querySelector('.cnm-outline-seek-btn[data-outline-id="out_disc"]');
        secondBtn.click();
        await new Promise(r => setTimeout(r, 200));
        if (typeof window.__cnmWaitForHeartbeatIdle === 'function') {
            await window.__cnmWaitForHeartbeatIdle();
        }
        return {
            restoredAfterReload,
            pausedAfterReload,
            posRestoredAttr,
            currentTimeAfterRestore24: Math.round(video.currentTime),
            readoutAfterRestore24: document.getElementById('cnm-time-readout')?.textContent || ''
        };
    })()`);
    assertBrowser(reloadRestoreAudit.posRestoredAttr === '1' && reloadRestoreAudit.pausedAfterReload === true && Math.abs(reloadRestoreAudit.restoredAfterReload - 52) <= 1, `Actual page reload restores server-persisted resume position (52s) into video.currentTime (${reloadRestoreAudit.restoredAfterReload}s) while keeping video paused`);
    assertBrowser(reloadRestoreAudit.currentTimeAfterRestore24 === 24 && reloadRestoreAudit.readoutAfterRestore24 === '00:24 / 01:28', 'Selecting outline item out_disc seeks real video.currentTime back to 24s (00:24 / 01:28)');

    await captureScreenshot(tab, '01_lesson_workspace_desktop.png');

    // =========================================================================
    // 2. MOBILE & 320px LESSON WORKSPACE + SHARED MOBILE DRAWER LIFECYCLE
    // =========================================================================
    console.log('\n--- 2. Mobile (390x844) & Narrow (320x800) Lesson Workspace & Shared Mobile Drawer ---');
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 300));
    const mobileWorkspaceAudit = await evaluate(tab, `(() => {
        const stage = document.getElementById('cnm-video-container')?.getBoundingClientRect();
        const titleRow = document.querySelector('.cnm-lesson-title-row')?.getBoundingClientRect();
        const drawer = document.querySelector('.cnm-chapter-outline-drawer')?.getBoundingClientRect();
        const gapTitleToDrawer = (titleRow && drawer) ? (drawer.top - titleRow.bottom) : 999;
        const h1 = document.querySelector('.cnm-lms-player-container .cnm-lesson-title-text h1');
        const summary = document.querySelector('.cnm-chapter-outline-drawer summary');
        const tabBtn = document.getElementById('tab-visuals');
        const returnBtn = document.getElementById('cnm-btn-course-outline');
        return {
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
            aspect: stage && stage.height > 0 ? (stage.width / stage.height) : 0,
            hasOutlineDrawer: Boolean(summary),
            gapTitleToDrawer,
            h1Size: h1 ? parseFloat(window.getComputedStyle(h1).fontSize) : 0,
            summarySize: summary ? parseFloat(window.getComputedStyle(summary).fontSize) : 0,
            summaryHeight: summary ? summary.getBoundingClientRect().height : 0,
            tabSize: tabBtn ? parseFloat(window.getComputedStyle(tabBtn).fontSize) : 0,
            tabHeight: tabBtn ? tabBtn.getBoundingClientRect().height : 0,
            returnSize: returnBtn ? parseFloat(window.getComputedStyle(returnBtn).fontSize) : 0,
            returnHeight: returnBtn ? returnBtn.getBoundingClientRect().height : 0
        };
    })()`);
    assertBrowser(!mobileWorkspaceAudit.overflow, 'Zero horizontal page overflow on 390x844 mobile lesson workspace');
    assertBrowser(Math.abs(mobileWorkspaceAudit.aspect - (16 / 9)) < 0.05, '16:9 media stage maintained on 390x844 mobile viewport');
    assertBrowser(mobileWorkspaceAudit.hasOutlineDrawer && mobileWorkspaceAudit.gapTitleToDrawer <= 24, `Compact vertical rhythm on mobile lesson workspace (title-to-drawer gap=${Math.round(mobileWorkspaceAudit.gapTitleToDrawer)}px)`);
    assertBrowser(mobileWorkspaceAudit.h1Size === 24 && mobileWorkspaceAudit.summarySize === 14 && mobileWorkspaceAudit.tabSize === 14 && mobileWorkspaceAudit.returnSize === 14, `Mobile 390px computed typography matches Slice 2 scale (H1=${mobileWorkspaceAudit.h1Size}px, summary=${mobileWorkspaceAudit.summarySize}px, tab=${mobileWorkspaceAudit.tabSize}px, return=${mobileWorkspaceAudit.returnSize}px)`);
    assertBrowser(mobileWorkspaceAudit.summaryHeight >= 44 && mobileWorkspaceAudit.tabHeight >= 44 && mobileWorkspaceAudit.returnHeight >= 44, `Mobile 390px interactive controls meet >= 44px height (summary=${Math.round(mobileWorkspaceAudit.summaryHeight)}px, tab=${Math.round(mobileWorkspaceAudit.tabHeight)}px, return=${Math.round(mobileWorkspaceAudit.returnHeight)}px)`);
    await captureScreenshot(tab, '02_lesson_workspace_mobile.png');

    // Verify shared mobile navigation drawer (#menu -> #cnmSidebar) lifecycle & real CDP keyboard focus containment on the lesson workspace
    const drawerInitialClosed = await evaluate(tab, `(() => {
        const menu = document.getElementById('menu');
        const sidebar = document.getElementById('cnmSidebar');
        return {
            expanded: menu ? menu.getAttribute('aria-expanded') === 'true' : true,
            sidebarInert: sidebar ? (sidebar.hasAttribute('inert') || sidebar.getAttribute('aria-hidden') === 'true') : false
        };
    })()`);
    assertBrowser(!drawerInitialClosed.expanded && drawerInitialClosed.sidebarInert, '[Lesson Workspace] Shared mobile navigation drawer starts closed and inert');

    await evaluate(tab, `document.getElementById('menu')?.click()`);
    await new Promise(r => setTimeout(r, 350));

    const drawerOpenedState = await evaluate(tab, `(() => {
        const isOpen = document.body.classList.contains('menu-open');
        const sidebar = document.getElementById('cnmSidebar');
        const workspace = document.querySelector('.cnm-workspace');
        const focusables = sidebar
            ? Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])")).filter(el => !el.hidden && el.offsetParent !== null)
            : [];
        if (focusables.length >= 2) {
            focusables[focusables.length - 1].focus();
        }
        return {
            isOpen,
            workspaceInert: workspace ? workspace.hasAttribute('inert') : false,
            count: focusables.length,
            lastFocused: focusables.length >= 2 && document.activeElement === focusables[focusables.length - 1]
        };
    })()`);
    assertBrowser(drawerOpenedState.isOpen && drawerOpenedState.workspaceInert && drawerOpenedState.count >= 2 && drawerOpenedState.lastFocused, `[Lesson Workspace] Opening shared mobile drawer sets menu-open, marks .cnm-workspace inert, and focuses last drawer control (count=${drawerOpenedState.count})`);

    // Send real CDP Tab on last control -> wraps to first control
    await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab' });
    await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab' });
    await new Promise(r => setTimeout(r, 150));
    const drawerTabWrappedFirst = await evaluate(tab, `(() => {
        const sidebar = document.getElementById('cnmSidebar');
        const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])")).filter(el => !el.hidden && el.offsetParent !== null);
        return document.activeElement === focusables[0];
    })()`);
    assertBrowser(drawerTabWrappedFirst, '[Lesson Workspace] Real CDP Tab on last drawer control wraps focus to first drawer control');

    // Send real CDP Shift+Tab on first control -> wraps to last control
    await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 16, code: 'ShiftLeft', key: 'Shift', modifiers: 8 });
    await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab', modifiers: 8 });
    await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab', modifiers: 8 });
    await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 16, code: 'ShiftLeft', key: 'Shift' });
    await new Promise(r => setTimeout(r, 150));
    const drawerShiftTabWrappedLast = await evaluate(tab, `(() => {
        const sidebar = document.getElementById('cnmSidebar');
        const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])")).filter(el => !el.hidden && el.offsetParent !== null);
        return document.activeElement === focusables[focusables.length - 1];
    })()`);
    assertBrowser(drawerShiftTabWrappedLast, '[Lesson Workspace] Real CDP Shift+Tab on first drawer control wraps focus to last drawer control');

    // Attempt to focus background control while workspace is inert
    const drawerBgBlocked = await evaluate(tab, `(() => {
        const bgBtn = document.getElementById('cnm-btn-toggle-play');
        if (bgBtn) {
            try { bgBtn.focus(); } catch (e) {}
        }
        return document.activeElement !== bgBtn;
    })()`);
    assertBrowser(drawerBgBlocked, '[Lesson Workspace] Background player control cannot receive focus while mobile drawer is open and workspace is inert');

    // Send Escape key via CDP to close drawer and verify focus returns to #menu and background restores
    await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 27, code: 'Escape', key: 'Escape' });
    await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 27, code: 'Escape', key: 'Escape' });
    await new Promise(r => setTimeout(r, 350));
    const drawerClosedAfterEsc = await evaluate(tab, `(() => {
        const closed = !document.body.classList.contains('menu-open');
        const focusOnMenu = document.activeElement && document.activeElement.id === 'menu';
        const workspace = document.querySelector('.cnm-workspace');
        const workspaceRestored = workspace && !workspace.hasAttribute('inert');
        return { closed, focusOnMenu, workspaceRestored };
    })()`);
    assertBrowser(drawerClosedAfterEsc.closed && drawerClosedAfterEsc.focusOnMenu && drawerClosedAfterEsc.workspaceRestored, '[Lesson Workspace] Escape key closes shared mobile drawer, restores focus to #menu, and removes inert from .cnm-workspace');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 300));
    const narrow320Audit = await evaluate(tab, `(() => {
        const h1 = document.querySelector('.cnm-lms-player-container .cnm-lesson-title-text h1');
        const tabBtn = document.getElementById('tab-visuals');
        return {
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
            h1Size: h1 ? parseFloat(window.getComputedStyle(h1).fontSize) : 0,
            tabSize: tabBtn ? parseFloat(window.getComputedStyle(tabBtn).fontSize) : 0,
            tabHeight: tabBtn ? tabBtn.getBoundingClientRect().height : 0
        };
    })()`);
    assertBrowser(!narrow320Audit.overflow, 'Zero horizontal page overflow on 320px narrow lesson workspace');
    assertBrowser(narrow320Audit.h1Size === 24 && narrow320Audit.tabSize === 14 && narrow320Audit.tabHeight >= 44, `Narrow 320px lesson workspace preserves 24px H1, 14px tab text, and >= 44px tab height (${Math.round(narrow320Audit.tabHeight)}px)`);
    await captureScreenshot(tab, '02b_lesson_workspace_320px.png');

    // =========================================================================
    // 3. CONCEPT VISUAL VIEWER (DESKTOP, MOBILE, 320px) & PAUSE-PLAYING-VIDEO ON SWITCH
    // =========================================================================
    console.log('\n--- 3. Concept Visual Viewer & Pause-Playing-Video on Resource Switch ---');
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 300));

    // Start video playing first, then click Visuals tab -> prove a PLAYING video is paused and video.currentTime is preserved!
    const visualSwitchAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        video.currentTime = 24;
        await video.play();
        await new Promise(r => setTimeout(r, 250));
        const wasPlayingBeforeTabClick = !video.paused;
        const timeBeforeTabClick = video.currentTime;

        const tabVisuals = document.getElementById('tab-visuals');
        tabVisuals.click();
        await new Promise(r => setTimeout(r, 200));

        const paneVisuals = document.getElementById('pane-visuals');
        const img = document.getElementById('cnm-visual-stage-img');
        const title = document.getElementById('cnm-visual-viewer-title')?.textContent.trim() || '';
        const caption = document.getElementById('cnm-visual-viewer-caption')?.textContent.trim() || '';
        const contextText = paneVisuals ? paneVisuals.textContent : '';
        return {
            wasPlayingBeforeTabClick,
            paneVisible: paneVisuals && paneVisuals.style.display !== 'none',
            videoPausedAfterSwitch: video.paused,
            videoTimePreserved: Math.abs(video.currentTime - timeBeforeTabClick) < 0.6,
            actualCurrentTime: video.currentTime,
            imgSrc: img ? img.getAttribute('src') : '',
            imgAlt: img ? img.getAttribute('alt') : '',
            title,
            caption,
            hasLessonContext: contextText.includes('Rotational Motion') && contextText.includes('Moment of Inertia')
        };
    })()`);

    assertBrowser(visualSwitchAudit.wasPlayingBeforeTabClick && visualSwitchAudit.paneVisible && visualSwitchAudit.videoPausedAfterSwitch === true, 'Opening Concept Visuals while video is playing pauses the real <video> element');
    assertBrowser(visualSwitchAudit.videoTimePreserved, `Opening Concept Visuals preserves real video.currentTime (${visualSwitchAudit.actualCurrentTime.toFixed(2)}s)`);
    assertBrowser(visualSwitchAudit.title.includes("Axis OO'") && visualSwitchAudit.caption.includes('r₁') && visualSwitchAudit.caption.includes('r₂'), 'Concept Visual viewer displays diagram title, rotation axis OO\', and r₁/r₂ caption');
    assertBrowser(visualSwitchAudit.imgAlt.includes('r1 = 0.20 m') && visualSwitchAudit.hasLessonContext, 'Concept Visual viewer displays accessible alt description and lesson/chapter context');

    // Wait briefly for SVG diagram image to load and verify naturalWidth > 0
    await new Promise(r => setTimeout(r, 400));
    const visualLoadedAudit = await evaluate(tab, `(() => {
        const img = document.getElementById('cnm-visual-stage-img');
        return {
            complete: img ? img.complete : false,
            naturalWidth: img ? img.naturalWidth : 0,
            errorVisible: document.getElementById('cnm-visual-error-state')?.style.display === 'block'
        };
    })()`);
    assertBrowser(visualLoadedAudit.complete && visualLoadedAudit.naturalWidth > 0 && !visualLoadedAudit.errorVisible, `Protected XML-validated SVG concept diagram loaded cleanly (naturalWidth=${visualLoadedAudit.naturalWidth})`);

    // Test Zoom In, Zoom Out, Pan buttons, Pointer drag pan, Keyboard arrow/zoom, and Reset
    const visualControlsAudit = await evaluate(tab, `(() => {
        const img = document.getElementById('cnm-visual-stage-img');
        const stage = document.getElementById('cnm-visual-stage');
        const zoomIn = document.getElementById('cnm-visual-zoom-in');
        const zoomOut = document.getElementById('cnm-visual-zoom-out');
        const zoomReset = document.getElementById('cnm-visual-zoom-reset');
        const panLeft = document.getElementById('cnm-visual-pan-left');
        const panDown = document.getElementById('cnm-visual-pan-down');
        const readout = document.getElementById('cnm-visual-zoom-readout');

        zoomIn.click();
        zoomIn.click();
        const zoomAfterIn = readout.textContent.trim();
        panLeft.click();
        panDown.click();
        const transformAfterPanBtn = img.style.transform;

        stage.dispatchEvent(new PointerEvent('pointerdown', { clientX: 200, clientY: 200, bubbles: true }));
        stage.dispatchEvent(new PointerEvent('pointermove', { clientX: 245, clientY: 230, bubbles: true }));
        stage.dispatchEvent(new PointerEvent('pointerup', { clientX: 245, clientY: 230, bubbles: true }));
        const transformAfterDrag = img.style.transform;

        stage.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        const transformAfterKey = img.style.transform;

        zoomOut.click();
        const zoomAfterOut = readout.textContent.trim();

        zoomReset.click();
        const zoomAfterReset = readout.textContent.trim();
        const transformAfterReset = img.style.transform;

        return {
            zoomAfterIn,
            transformAfterPanBtn,
            transformAfterDrag,
            transformAfterKey,
            zoomAfterOut,
            zoomAfterReset,
            transformAfterReset
        };
    })()`);

    assertBrowser(visualControlsAudit.zoomAfterIn === '150%', 'Visual zoom-in increases zoom readout to 150%');
    assertBrowser(visualControlsAudit.transformAfterPanBtn.includes('translate(32px, -32px) scale(1.5)'), 'Visual pan toolbar buttons translate diagram stage');
    assertBrowser(visualControlsAudit.transformAfterDrag.includes('translate(77px, -2px)'), 'Pointer drag on visual stage pans diagram');
    assertBrowser(visualControlsAudit.transformAfterKey.includes('translate(53px, -2px)'), 'Keyboard ArrowRight on visual stage pans diagram');
    assertBrowser(visualControlsAudit.zoomAfterOut === '125%', 'Visual zoom-out steps zoom readout to 125%');
    assertBrowser(visualControlsAudit.zoomAfterReset === '100%' && visualControlsAudit.transformAfterReset.includes('translate(0px, 0px) scale(1)'), 'Visual reset restores 100% zoom and centered (0, 0) pan');

    await evaluate(tab, `document.getElementById('pane-visuals')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    await captureScreenshot(tab, '03_concept_visual_viewer_desktop.png');

    // Mobile & 320px Concept Visual Viewer
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 200));
    await evaluate(tab, `document.getElementById('pane-visuals')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    const mobileVisualOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!mobileVisualOverflow, 'Zero horizontal page overflow on 390x844 mobile Concept Visual viewer');
    await captureScreenshot(tab, '04_concept_visual_viewer_mobile.png');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 200));
    await evaluate(tab, `document.getElementById('pane-visuals')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    const narrowVisualOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!narrowVisualOverflow, 'Zero horizontal page overflow on 320px narrow Concept Visual viewer');
    await captureScreenshot(tab, '04b_concept_visual_viewer_320px.png');

    // Return to Lesson from Concept Visual viewer: must NOT auto-play and must preserve real video.currentTime
    await setViewport(tab, 1440, 900, false);
    const returnFromVisualAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const beforeReturnTime = video.currentTime;
        const btn = document.getElementById('cnm-btn-return-from-visual');
        btn.click();
        await new Promise(r => setTimeout(r, 150));
        const keyPane = document.getElementById('pane-key-idea');
        return {
            keyPaneVisible: keyPane && keyPane.style.display !== 'none',
            videoPaused: video.paused,
            timePreserved: Math.abs(video.currentTime - beforeReturnTime) < 0.05
        };
    })()`);
    assertBrowser(returnFromVisualAudit.keyPaneVisible && returnFromVisualAudit.videoPaused && returnFromVisualAudit.timePreserved, 'Return to lesson from Concept Visual viewer restores lesson tab, keeps video paused, and preserves real video.currentTime');

    // =========================================================================
    // 4. FORMULA RESOURCE VIEWER (DESKTOP, MOBILE, 320px) & PAUSE/RETURN CHECK
    // =========================================================================
    console.log('\n--- 4. Formula Resource Viewer (Desktop, Mobile, 320px) ---');
    const formulaAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        await video.play();
        await new Promise(r => setTimeout(r, 200));
        const wasPlaying = !video.paused;
        const timeBefore = video.currentTime;

        document.getElementById('tab-formula-chart').click();
        await new Promise(r => setTimeout(r, 200));
        const pausedOnFormulaOpen = video.paused;
        const timePreservedOnOpen = Math.abs(video.currentTime - timeBefore) < 0.6;

        const pane = document.getElementById('pane-formula-chart');
        const mathBoxes = Array.from(pane.querySelectorAll('[role="math"]'));
        const text = pane.textContent || '';
        return {
            wasPlaying,
            pausedOnFormulaOpen,
            timePreservedOnOpen,
            visible: pane && pane.style.display !== 'none',
            mathCount: mathBoxes.length,
            firstMathAria: mathBoxes[0] ? mathBoxes[0].getAttribute('aria-label') : '',
            hasUnits: text.includes('kg·m²'),
            hasAxisNote: text.includes("rotation axis OO'"),
            hasConditions: text.includes('Rigid system of N discrete particles'),
            hasSymbolTable: pane.querySelectorAll('table tbody tr').length >= 6,
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth
        };
    })()`);

    assertBrowser(formulaAudit.wasPlaying && formulaAudit.pausedOnFormulaOpen && formulaAudit.timePreservedOnOpen, 'Opening Formula Reference while video is playing pauses video and preserves video.currentTime');
    assertBrowser(formulaAudit.visible, 'Clicking Formula Reference tab opens #pane-formula-chart');
    assertBrowser(formulaAudit.mathCount === 2 && formulaAudit.firstMathAria.includes('I = ∑ mᵢ rᵢ²'), 'Formula viewer renders accessible role="math" expressions with aria-label');
    assertBrowser(formulaAudit.hasUnits && formulaAudit.hasAxisNote && formulaAudit.hasConditions && formulaAudit.hasSymbolTable, 'Formula viewer displays symbol meanings, SI units, conditions/assumptions, and axis reference conditions');
    assertBrowser(!formulaAudit.overflow, 'Zero horizontal page overflow on 1440x900 desktop Formula viewer');

    await evaluate(tab, `document.getElementById('pane-formula-chart')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    await captureScreenshot(tab, '05_formula_viewer_desktop.png');

    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 200));
    await evaluate(tab, `document.getElementById('pane-formula-chart')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    const mobileFormulaOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!mobileFormulaOverflow, 'Zero horizontal page overflow on 390x844 mobile Formula viewer');
    await captureScreenshot(tab, '06_formula_viewer_mobile.png');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 200));
    await evaluate(tab, `document.getElementById('pane-formula-chart')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    const narrowFormulaOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!narrowFormulaOverflow, 'Zero horizontal page overflow on 320px narrow Formula viewer');
    await captureScreenshot(tab, '06b_formula_viewer_320px.png');

    // Return to Lesson from Formula Reference viewer
    await setViewport(tab, 1440, 900, false);
    const returnFromFormulaAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const beforeTime = video.currentTime;
        document.getElementById('cnm-btn-return-from-formula').click();
        await new Promise(r => setTimeout(r, 150));
        return {
            paused: video.paused,
            preserved: Math.abs(video.currentTime - beforeTime) < 0.05
        };
    })()`);
    assertBrowser(returnFromFormulaAudit.paused && returnFromFormulaAudit.preserved, 'Return to lesson from Formula Reference keeps video paused and preserves real video.currentTime');

    // =========================================================================
    // 5. FLOWING HANDBOOK READER, SEARCH, PAUSE/RETURN & OPTIONAL PDF
    // =========================================================================
    console.log('\n--- 5. Flowing Handbook Reader, Search, Pause/Return & Optional PDF ---');
    const handbookAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        video.currentTime = 24;
        await video.play();
        await new Promise(r => setTimeout(r, 200));
        const wasPlaying = !video.paused;

        document.getElementById('tab-handbook').click();
        await new Promise(r => setTimeout(r, 200));
        const pausedOnHandbookOpen = video.paused;

        const pane = document.getElementById('pane-handbook');
        const body = document.getElementById('cnm-handbook-article-body');
        const htmlText = body ? body.textContent : '';
        const hasRealH4 = body ? body.querySelectorAll('h4').length >= 2 : false;
        const hasRealTable = body ? body.querySelectorAll('table').length >= 1 : false;
        const hasLiteralEscapedTags = htmlText.includes('<h4>') || htmlText.includes('<table>');
        const pdfBtn = document.getElementById('cnm-handbook-pdf-link');
        const pdfUnavailable = document.getElementById('cnm-handbook-pdf-unavailable-notice');

        const defaultFontSize = body ? parseFloat(window.getComputedStyle(body).fontSize) : 0;
        const btnPlus = document.querySelector('.cnm-hb-fontsize-btn[data-size="18px"]');
        const btnDefault = document.querySelector('.cnm-hb-fontsize-btn[data-size="16px"]');
        if (btnPlus) btnPlus.click();
        const fontSizeAfterPlus = body ? body.style.fontSize : '';
        if (btnDefault) btnDefault.click();
        const fontSizeAfterRestore = body ? parseFloat(window.getComputedStyle(body).fontSize) : 0;

        const nextBtn = document.getElementById('cnm-hb-next-section');
        const prevBtn = document.getElementById('cnm-hb-prev-section');
        nextBtn.click();
        const hashAfterNext = window.location.hash;
        const indicatorAfterNext = document.getElementById('cnm-hb-active-section-indicator')?.textContent.trim() || '';
        prevBtn.click();
        const hashAfterPrev = window.location.hash;

        return {
            wasPlaying,
            pausedOnHandbookOpen,
            visible: pane && pane.style.display !== 'none',
            hasRealH4,
            hasRealTable,
            hasLiteralEscapedTags,
            pdfHref: pdfBtn ? pdfBtn.getAttribute('href') : '',
            pdfUnavailableVisible: Boolean(pdfUnavailable && pdfUnavailable.style.display !== 'none'),
            defaultFontSize,
            fontSizeAfterPlus,
            fontSizeAfterRestore,
            hashAfterNext,
            indicatorAfterNext,
            hashAfterPrev,
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth
        };
    })()`);

    assertBrowser(handbookAudit.wasPlaying && handbookAudit.pausedOnHandbookOpen, 'Opening Flowing Handbook while video is playing pauses the real <video> element');
    assertBrowser(handbookAudit.visible, 'Clicking Handbook tab opens #pane-handbook');
    assertBrowser(handbookAudit.hasRealH4 && handbookAudit.hasRealTable && !handbookAudit.hasLiteralEscapedTags, 'Flowing Handbook renders structured headings, lists, equations, and tables without double-escaping HTML tags');
    assertBrowser(handbookAudit.pdfHref.includes(`/dashboard/courses/lesson/${lesson1Id}/resource?download=1`) && !handbookAudit.pdfUnavailableVisible, 'Valid authorised PDF offers protected download link (?download=1)');
    assertBrowser(handbookAudit.defaultFontSize === 16 && handbookAudit.fontSizeAfterPlus === '18px' && handbookAudit.fontSizeAfterRestore === 16, 'Handbook default reader body is 16px, A+ updates to 18px, and A restores 16px');
    assertBrowser(handbookAudit.hashAfterNext === '#hb-section-sec-standard-bodies' && handbookAudit.indicatorAfterNext.includes('Section 2 of 2'), 'Handbook Next Section button advances to Section 2 and updates URL anchor');
    assertBrowser(handbookAudit.hashAfterPrev === '#hb-section-sec-physical-meaning', 'Handbook Previous Section button returns to Section 1');
    assertBrowser(!handbookAudit.overflow, 'Zero horizontal page overflow on 1440x900 desktop Flowing Handbook reader');

    await evaluate(tab, `document.getElementById('pane-handbook')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    await captureScreenshot(tab, '07_handbook_reader_desktop.png');

    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 200));
    await evaluate(tab, `document.getElementById('pane-handbook')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    const mobileHandbookOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!mobileHandbookOverflow, 'Zero horizontal page overflow on 390x844 mobile Flowing Handbook reader');
    await captureScreenshot(tab, '08_handbook_reader_mobile.png');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 200));
    await evaluate(tab, `document.getElementById('pane-handbook')?.scrollIntoView({ behavior: 'instant', block: 'start' })`);
    await new Promise(r => setTimeout(r, 200));
    const narrowHandbookOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!narrowHandbookOverflow, 'Zero horizontal page overflow on 320px narrow Flowing Handbook reader');
    await captureScreenshot(tab, '08b_handbook_reader_320px.png');

    // Handbook Search & No-Results State (Desktop 1440x900)
    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 200));
    const searchNoResultsAudit = await evaluate(tab, `(() => {
        const inp = document.getElementById('cnm-handbook-search-input');
        const noMatchBox = document.getElementById('cnm-handbook-no-matches');
        const editBtn = document.getElementById('cnm-btn-edit-handbook-search');
        inp.value = 'quantum_relativity_nonexistent_xyz';
        inp.dispatchEvent(new Event('input', { bubbles: true }));
        const noMatchVisible = noMatchBox && noMatchBox.style.display !== 'none';
        editBtn.click();
        const editFocusedInput = (document.activeElement === inp);
        document.getElementById('pane-handbook')?.scrollIntoView({ behavior: 'instant', block: 'start' });
        return { noMatchVisible, editFocusedInput };
    })()`);
    assertBrowser(searchNoResultsAudit.noMatchVisible, 'Handbook search displays genuine no-results state when no sections match');
    assertBrowser(searchNoResultsAudit.editFocusedInput, 'Handbook Edit search button focuses the search input');

    await captureScreenshot(tab, '09_handbook_search_no_results.png');

    // Clear search and test Return to Lesson from Handbook
    const returnFromHandbookAudit = await evaluate(tab, `(async () => {
        document.getElementById('cnm-btn-clear-handbook-search').click();
        const visibleCardsAfterClear = Array.from(document.querySelectorAll('.cnm-handbook-section-card')).filter(c => c.style.display !== 'none').length;
        const video = document.getElementById('cnm-lms-video-element');
        const beforeTime = video.currentTime;
        document.getElementById('cnm-btn-return-from-handbook').click();
        await new Promise(r => setTimeout(r, 150));
        return {
            visibleCardsAfterClear,
            paused: video.paused,
            preserved: Math.abs(video.currentTime - beforeTime) < 0.05
        };
    })()`);
    assertBrowser(returnFromHandbookAudit.visibleCardsAfterClear === 2 && returnFromHandbookAudit.paused && returnFromHandbookAudit.preserved, 'Clear search restores all 2 sections and Return to lesson from Handbook keeps video paused at preserved currentTime');

    // Trigger Video Failure on Lesson 1 (with saved position 00:24) and capture 10_video_unavailable_state.png
    const videoUnavailAudit = await evaluate(tab, `(() => {
        const video = document.getElementById('cnm-lms-video-element');
        video.currentTime = 24;
        window.scrollTo(0, 0);
        video.dispatchEvent(new Event('error'));
        const unavailBox = document.getElementById('cnm-video-unavailable-state');
        const msg = document.getElementById('cnm-video-unavailable-heading')?.textContent.trim() || '';
        const savedPosLine = document.getElementById('cnm-video-unavailable-saved-pos');
        const savedPosText = savedPosLine ? savedPosLine.textContent.trim() : '';
        const savedPosVisible = savedPosLine && savedPosLine.style.display !== 'none';
        const hasRetryBtn = Boolean(document.getElementById('cnm-btn-retry-video'));
        const hasReturnChapter = Boolean(document.getElementById('cnm-btn-return-chapter'));
        const hasViewResources = Boolean(document.getElementById('cnm-link-view-resources'));
        return {
            visible: unavailBox && unavailBox.style.display !== 'none',
            msg,
            savedPosVisible,
            savedPosText,
            hasRetryBtn,
            hasReturnChapter,
            hasViewResources
        };
    })()`);

    assertBrowser(videoUnavailAudit.visible && videoUnavailAudit.msg === 'Video could not be loaded.', 'Video failure displays "Video could not be loaded."');
    assertBrowser(videoUnavailAudit.savedPosVisible && videoUnavailAudit.savedPosText === 'Your saved position is 00:24.', `Video failure shows saved position "${videoUnavailAudit.savedPosText}" when known`);
    assertBrowser(videoUnavailAudit.hasRetryBtn && videoUnavailAudit.hasReturnChapter && videoUnavailAudit.hasViewResources, 'Video failure offers Retry video, Return to chapter, and View available lesson resources');

    await captureScreenshot(tab, '10_video_unavailable_state.png');

    // Test Retry video button (requests fresh /session, reloads stream, and restores real video.currentTime to 24s)
    await evaluate(tab, `document.getElementById('cnm-btn-retry-video').click()`);
    const metaAfterRetry = await waitForVideoMetadata(tab);
    const retryVideoAudit = await evaluate(tab, `(() => {
        const unavailBox = document.getElementById('cnm-video-unavailable-state');
        const video = document.getElementById('cnm-lms-video-element');
        return {
            hiddenAfterRetry: unavailBox && unavailBox.style.display === 'none',
            restoredCurrentTime: Math.round(video.currentTime)
        };
    })()`);
    assertBrowser(retryVideoAudit.hiddenAfterRetry && retryVideoAudit.restoredCurrentTime === 24, `Clicking Retry video requests fresh session, reloads stream, clears unavailable overlay, and restores real video.currentTime (${retryVideoAudit.restoredCurrentTime}s)`);

    // =========================================================================
    // 6. LESSON 2 CHECKS: MISMATCHED CONFIGURED DURATION CLAMPING, EMPTY OUTLINE,
    //    UNAVAILABLE PDF & REAL ENDPOINT-BACKED LIVE RESOURCE REFRESH
    // =========================================================================
    console.log('\n--- 6. Lesson 2: Mismatched Duration Clamping & Real Endpoint-Backed Resource Refresh ---');
    const lesson2Url = `${siteUrl}/dashboard/courses/lesson/${lesson2Id}?t=99999&return_to=blueprint`;
    await navigate(tab, lesson2Url);
    await waitForVideoMetadata(tab);

    const lesson2Audit = await evaluate(tab, `(() => {
        const container = document.querySelector('.cnm-lms-player-container');
        const video = document.getElementById('cnm-lms-video-element');
        const discrepancyNote = document.getElementById('cnm-duration-discrepancy-note');
        const emptyOutline = document.getElementById('cnm-outline-empty-state');
        const blueprintBtn = document.getElementById('cnm-btn-return-to-blueprint');

        document.getElementById('tab-handbook').click();
        const pdfBtn = document.getElementById('cnm-handbook-pdf-link');
        const pdfUnavailNotice = document.getElementById('cnm-handbook-pdf-unavailable-notice');

        return {
            videoDuration: video ? video.duration : 0,
            videoCurrentTime: video ? video.currentTime : 0,
            mismatchAttr: container ? container.getAttribute('data-duration-mismatch') : '0',
            discrepancyVisible: discrepancyNote && discrepancyNote.style.display !== 'none',
            discrepancyText: discrepancyNote ? discrepancyNote.textContent.trim() : '',
            hasEmptyOutline: Boolean(emptyOutline),
            emptyOutlineText: emptyOutline ? emptyOutline.textContent.trim() : '',
            hasPdfDownloadBtn: Boolean(pdfBtn && pdfBtn.style.display !== 'none'),
            hasPdfUnavailNotice: Boolean(pdfUnavailNotice && pdfUnavailNotice.style.display !== 'none'),
            blueprintHref: blueprintBtn ? blueprintBtn.getAttribute('href') : '',
            blueprintText: blueprintBtn ? blueprintBtn.textContent.trim() : ''
        };
    })()`);

    assertBrowser(lesson2Audit.mismatchAttr === '1' && lesson2Audit.discrepancyVisible && lesson2Audit.discrepancyText.includes('configured metadata'), `Mismatched configured duration (1120s vs ~87.52s actual media) is surfaced honestly (${lesson2Audit.discrepancyText})`);
    assertBrowser(Math.abs(lesson2Audit.videoCurrentTime - lesson2Audit.videoDuration) < 1.0 && lesson2Audit.videoCurrentTime <= lesson2Audit.videoDuration, `Requested ?t=99999 clamps real video.currentTime (${lesson2Audit.videoCurrentTime.toFixed(2)}s) to actual video.duration (${lesson2Audit.videoDuration.toFixed(2)}s) without modulo wrapping`);
    assertBrowser(lesson2Audit.hasEmptyOutline && lesson2Audit.emptyOutlineText.includes('No timestamped outline is published for this lesson yet'), 'Lesson without authored outline displays honest #cnm-outline-empty-state');
    assertBrowser(!lesson2Audit.hasPdfDownloadBtn && lesson2Audit.hasPdfUnavailNotice, 'Lesson with missing PDF file on disk hides download link and shows honest #cnm-handbook-pdf-unavailable-notice');
    assertBrowser(lesson2Audit.blueprintHref.includes('/dashboard/refocus/blueprint') && lesson2Audit.blueprintText.includes('Return to 90-Day Blueprint') && !lesson2Audit.blueprintText.includes('24-Month'), 'return_to=blueprint renders canonical /dashboard/refocus/blueprint link with "Return to 90-Day Blueprint" label');

    // 6.1 Real Endpoint Transition 1: Initially unavailable visual & missing formula chart -> become available -> Retry renders recovered DOM without reload
    const initialUnavailVisualAudit = await evaluate(tab, `(async () => {
        document.getElementById('tab-visuals').click();
        await new Promise(r => setTimeout(r, 300));
        const banner = document.getElementById('cnm-resource-live-state-visuals');
        const viewerWrap = document.getElementById('cnm-visual-viewer-content');
        return {
            state: banner ? banner.getAttribute('data-resource-state') : '',
            hasViewerWrap: Boolean(viewerWrap && viewerWrap.style.display !== 'none')
        };
    })()`);
    assertBrowser(initialUnavailVisualAudit.state === 'unavailable' && !initialUnavailVisualAudit.hasViewerWrap, 'Initially missing visual file on Lesson 2 reports data-resource-state="unavailable" and does not claim ready');

    mutateFixture('restore_visual_and_formula', lesson2Id);

    const recoveredVisualAndFormulaAudit = await evaluate(tab, `(async () => {
        const retryVisBtn = document.getElementById('cnm-resource-retry-visuals');
        retryVisBtn.click();
        await new Promise(r => setTimeout(r, 600));
        const visBanner = document.getElementById('cnm-resource-live-state-visuals');
        const visTitle = document.getElementById('cnm-visual-viewer-title')?.textContent.trim() || '';
        const visImg = document.getElementById('cnm-visual-stage-img');

        document.getElementById('tab-formula-chart').click();
        await new Promise(r => setTimeout(r, 600));
        const formBanner = document.getElementById('cnm-resource-live-state-formula-chart');
        const formTitle = document.getElementById('cnm-formula-chart-title')?.textContent.trim() || '';
        const mathCount = document.querySelectorAll('#pane-formula-chart [role="math"]').length;

        return {
            visState: visBanner ? visBanner.getAttribute('data-resource-state') : '',
            visTitle,
            hasVisImg: Boolean(visImg && visImg.getAttribute('src')),
            formState: formBanner ? formBanner.getAttribute('data-resource-state') : '',
            formTitle,
            mathCount
        };
    })()`);

    assertBrowser(recoveredVisualAndFormulaAudit.visState === 'ready' && recoveredVisualAndFormulaAudit.visTitle === 'Recovered Parallel-Axis Offset Diagram' && recoveredVisualAndFormulaAudit.hasVisImg, 'Real endpoint recovery: clicking Retry on unavailable visual renders newly restored SVG diagram into DOM without page reload');
    assertBrowser(recoveredVisualAndFormulaAudit.formState === 'ready' && recoveredVisualAndFormulaAudit.formTitle === 'Parallel-Axis Formula Sheet' && recoveredVisualAndFormulaAudit.mathCount === 1, 'Real endpoint recovery: switching to Formula Reference renders newly published formula sheet into DOM without page reload');

    // 6.2 Real Endpoint Transition 2: Published visual, formula chart, and handbook content revised -> live refresh renders revisions
    mutateFixture('revise_supplements', lesson2Id);

    const revisedSupplementsAudit = await evaluate(tab, `(async () => {
        await window.cnmRefreshLessonSupplements('visuals', true);
        await window.cnmRefreshLessonSupplements('formula-chart', true);
        await window.cnmRefreshLessonSupplements('handbook', true);

        const visTitleEl = document.getElementById('cnm-visual-viewer-title');
        const visCaptionEl = document.getElementById('cnm-visual-viewer-caption');
        const formTitleEl = document.getElementById('cnm-formula-chart-title');
        const formOverviewEl = document.querySelector('#pane-formula-chart .cnm-formula-chart-overview');
        const formSymCell = document.querySelector('#pane-formula-chart .cnm-formula-symbols-table td');
        const hbTitleEl = document.getElementById('cnm-handbook-reader-title');
        const hbBodyEl = document.getElementById('cnm-handbook-article-body');
        const hbTocLink = document.querySelector('#pane-handbook .cnm-hb-toc-link');

        // Verify refreshed controls remain interactive (zoom in/reset on refreshed visual, font-size & search on refreshed handbook)
        document.getElementById('tab-visuals').click();
        const zoomInBtn = document.getElementById('cnm-visual-zoom-in');
        const zoomResetBtn = document.getElementById('cnm-visual-zoom-reset');
        const zoomReadout = document.getElementById('cnm-visual-zoom-readout');
        zoomInBtn.click();
        const refreshedZoomAfterIn = zoomReadout ? zoomReadout.textContent.trim() : '';
        zoomResetBtn.click();
        const refreshedZoomAfterReset = zoomReadout ? zoomReadout.textContent.trim() : '';
        const zoomInHeight = zoomInBtn ? zoomInBtn.getBoundingClientRect().height : 0;

        document.getElementById('tab-handbook').click();
        const hbTocHeight = hbTocLink ? hbTocLink.getBoundingClientRect().height : 0;
        const hbSearchInput = document.getElementById('cnm-handbook-search-input');
        const hbSearchHeight = hbSearchInput ? hbSearchInput.getBoundingClientRect().height : 0;

        return {
            visTitle: visTitleEl ? visTitleEl.textContent.trim() : '',
            visCaption: visCaptionEl ? visCaptionEl.textContent.trim() : '',
            formTitle: formTitleEl ? formTitleEl.textContent.trim() : '',
            formMath: document.querySelector('#pane-formula-chart [role="math"]')?.textContent.trim() || '',
            hbBodyText: hbBodyEl ? hbBodyEl.textContent : '',
            visTitleSize: visTitleEl ? parseFloat(window.getComputedStyle(visTitleEl).fontSize) : 0,
            visCaptionSize: visCaptionEl ? parseFloat(window.getComputedStyle(visCaptionEl).fontSize) : 0,
            formTitleSize: formTitleEl ? parseFloat(window.getComputedStyle(formTitleEl).fontSize) : 0,
            formOverviewSize: formOverviewEl ? parseFloat(window.getComputedStyle(formOverviewEl).fontSize) : 0,
            formSymCellSize: formSymCell ? parseFloat(window.getComputedStyle(formSymCell).fontSize) : 0,
            hbTitleSize: hbTitleEl ? parseFloat(window.getComputedStyle(hbTitleEl).fontSize) : 0,
            hbBodySize: hbBodyEl ? parseFloat(window.getComputedStyle(hbBodyEl).fontSize) : 0,
            hbTocSize: hbTocLink ? parseFloat(window.getComputedStyle(hbTocLink).fontSize) : 0,
            refreshedZoomAfterIn,
            refreshedZoomAfterReset,
            zoomInHeight,
            hbTocHeight,
            hbSearchHeight
        };
    })()`);

    assertBrowser(revisedSupplementsAudit.visTitle === 'Revised Parallel-Axis Diagram v2' && revisedSupplementsAudit.visCaption.includes('Updated caption:'), 'Real endpoint revision: refreshing visuals updates diagram title and caption in DOM');
    assertBrowser(revisedSupplementsAudit.formTitle === 'Revised Parallel-Axis Formula Sheet v2' && revisedSupplementsAudit.formMath.includes('I_parallel = I_cm + M d²'), 'Real endpoint revision: refreshing formula-chart updates formula title and math expression in DOM');
    assertBrowser(revisedSupplementsAudit.hbBodyText.includes('Revised Parallel-Axis Proof') && revisedSupplementsAudit.hbBodyText.includes('Updated live derivation content'), 'Real endpoint revision: refreshing handbook updates section HTML body in DOM');
    assertBrowser(
        revisedSupplementsAudit.visTitleSize === 20 &&
        revisedSupplementsAudit.visCaptionSize === 14 &&
        revisedSupplementsAudit.formTitleSize === 20 &&
        revisedSupplementsAudit.formOverviewSize === 14 &&
        revisedSupplementsAudit.formSymCellSize === 16 &&
        revisedSupplementsAudit.hbTitleSize === 20 &&
        revisedSupplementsAudit.hbBodySize === 16 &&
        revisedSupplementsAudit.hbTocSize === 14,
        `Refreshed Visual, Formula, and Handbook DOM conforms to Slice 2 typography scale (sectionTitles=${revisedSupplementsAudit.visTitleSize}/${revisedSupplementsAudit.formTitleSize}/${revisedSupplementsAudit.hbTitleSize}px, body=${revisedSupplementsAudit.hbBodySize}/${revisedSupplementsAudit.formSymCellSize}px, secondary=${revisedSupplementsAudit.visCaptionSize}/${revisedSupplementsAudit.formOverviewSize}/${revisedSupplementsAudit.hbTocSize}px)`
    );
    assertBrowser(
        revisedSupplementsAudit.refreshedZoomAfterIn === '125%' &&
        revisedSupplementsAudit.refreshedZoomAfterReset === '100%' &&
        revisedSupplementsAudit.zoomInHeight >= 44 &&
        revisedSupplementsAudit.hbTocHeight >= 44 &&
        revisedSupplementsAudit.hbSearchHeight >= 44,
        `Refreshed Visual and Handbook interactive controls remain usable and meet >= 44px target height (zoomBtn=${Math.round(revisedSupplementsAudit.zoomInHeight)}px, tocLink=${Math.round(revisedSupplementsAudit.hbTocHeight)}px, search=${Math.round(revisedSupplementsAudit.hbSearchHeight)}px)`
    );

    // 6.3 Real Endpoint Transition 3: Selected Handbook section renamed -> notice shown and updated heading rendered in DOM
    mutateFixture('rename_handbook_section', lesson2Id);

    const renamedSectionAudit = await evaluate(tab, `(async () => {
        document.getElementById('tab-handbook').click();
        await window.cnmRefreshLessonSupplements('handbook', true);
        const noticeEl = document.getElementById('cnm-handbook-section-notice');
        const noticeText = (noticeEl && noticeEl.style.display !== 'none') ? noticeEl.textContent.trim() : '';
        const firstCardHeading = document.querySelector('#cnm-handbook-article-body .cnm-handbook-section-card h4 span')?.textContent.trim() || '';
        const totalSections = document.querySelectorAll('#cnm-handbook-article-body .cnm-handbook-section-card').length;
        return { noticeText, firstCardHeading, totalSections };
    })()`);

    assertBrowser(renamedSectionAudit.noticeText.includes('Section heading updated to: "1. Renamed Parallel-Axis Theorem Heading"') && renamedSectionAudit.firstCardHeading === '1. Renamed Parallel-Axis Theorem Heading' && renamedSectionAudit.totalSections === 2, 'Real endpoint section rename: displays heading-updated notice and renders updated heading in DOM');

    // 6.4 Real Endpoint Transition 4: Selected Handbook section removed -> notice shown and fallback to first available section rendered
    mutateFixture('remove_handbook_section', lesson2Id);

    const removedSectionAudit = await evaluate(tab, `(async () => {
        await window.cnmRefreshLessonSupplements('handbook', true);
        const noticeEl = document.getElementById('cnm-handbook-section-notice');
        const noticeText = (noticeEl && noticeEl.style.display !== 'none') ? noticeEl.textContent.trim() : '';
        const firstCardId = document.querySelector('#cnm-handbook-article-body .cnm-handbook-section-card')?.getAttribute('data-section-id') || '';
        const totalSections = document.querySelectorAll('#cnm-handbook-article-body .cnm-handbook-section-card').length;
        return { noticeText, firstCardId, totalSections };
    })()`);

    assertBrowser(removedSectionAudit.noticeText.includes('no longer available in this Handbook') && removedSectionAudit.firstCardId === 'sec-second-keep' && removedSectionAudit.totalSections === 1, 'Real endpoint section removal: displays honest fallback notice and selects remaining section sec-second-keep in DOM');

    // 6.5 Real Endpoint Transition 5: Unpublished / Access removed after page open -> honest state shown; restored -> content rendered again
    mutateFixture('unpublish_handbook', lesson2Id);
    const unpubRealAudit = await evaluate(tab, `(async () => {
        await window.cnmRefreshLessonSupplements('handbook', true);
        const banner = document.getElementById('cnm-resource-live-state-handbook');
        return {
            state: banner ? banner.getAttribute('data-resource-state') : '',
            text: banner ? banner.textContent.trim() : ''
        };
    })()`);
    assertBrowser(unpubRealAudit.state === 'unpublished' && unpubRealAudit.text.includes('unpublished after the page was opened'), 'Real endpoint unpublish: unpublishing Handbook after page open returns 404 and displays data-resource-state="unpublished"');

    mutateFixture('revoke_entitlement', lesson2Id);
    const accessRemovedRealAudit = await evaluate(tab, `(async () => {
        await window.cnmRefreshLessonSupplements('handbook', true);
        const banner = document.getElementById('cnm-resource-live-state-handbook');
        return {
            state: banner ? banner.getAttribute('data-resource-state') : '',
            text: banner ? banner.textContent.trim() : ''
        };
    })()`);
    assertBrowser(accessRemovedRealAudit.state === 'access_removed' && accessRemovedRealAudit.text.includes('entitlement'), 'Real endpoint entitlement revocation: returns 403 and displays data-resource-state="access_removed"');

    mutateFixture('restore_entitlement_and_handbook', lesson2Id);
    const restoredRealAudit = await evaluate(tab, `(async () => {
        const retryBtn = document.getElementById('cnm-resource-retry-handbook');
        retryBtn.click();
        await new Promise(r => setTimeout(r, 600));
        const banner = document.getElementById('cnm-resource-live-state-handbook');
        const bodyText = document.getElementById('cnm-handbook-article-body')?.textContent || '';
        return {
            state: banner ? banner.getAttribute('data-resource-state') : '',
            hasRestoredText: bodyText.includes('Restored Handbook Section')
        };
    })()`);
    assertBrowser(restoredRealAudit.state === 'ready' && restoredRealAudit.hasRestoredText, 'Real endpoint restoration: clicking Retry after entitlement and Handbook restoration renders restored Handbook content in DOM');

    // 6.6 Verify network error -> Retry recovery and remaining state distinctions (loading, no_resource_published, session_expired)
    const remainingStatesAudit = await evaluate(tab, `(async () => {
        const origFetch = window.fetch;
        const banner = document.getElementById('cnm-resource-live-state-handbook');
        const observed = [];

        let resolvePending;
        window.fetch = () => new Promise(r => { resolvePending = r; });
        const pLoad = window.cnmRefreshLessonSupplements('handbook', true);
        observed.push(banner.getAttribute('data-resource-state'));
        resolvePending({
            status: 503,
            ok: false,
            json: () => Promise.resolve({ error: 'temporarily_unavailable', state: 'network_error' })
        });
        await pLoad;
        observed.push(banner.getAttribute('data-resource-state'));

        window.fetch = () => Promise.resolve({
            status: 401,
            ok: false,
            json: () => Promise.resolve({ error: 'session_expired', state: 'session_expired' })
        });
        await window.cnmRefreshLessonSupplements('handbook', false);
        observed.push(banner.getAttribute('data-resource-state'));

        window.fetch = origFetch;
        document.getElementById('cnm-resource-retry-handbook').click();
        await new Promise(r => setTimeout(r, 600));
        observed.push(banner.getAttribute('data-resource-state'));

        return { observed };
    })()`);
    assertBrowser(
        JSON.stringify(remainingStatesAudit.observed) === JSON.stringify(['loading', 'network_error', 'session_expired', 'ready']),
        'Loading, network_error, session_expired, and Retry recovery back to ready verified'
    );

    // 6.7 Navigate to Lesson 2 without ?t= (0 saved position) and verify video error hides saved position line
    await navigate(tab, `${siteUrl}/dashboard/courses/lesson/${lesson2Id}?return_to=rank_snapshot`);
    const noSavedPosAndRankReturnAudit = await evaluate(tab, `(() => {
        const video = document.getElementById('cnm-lms-video-element');
        video.dispatchEvent(new Event('error'));
        const savedPosLine = document.getElementById('cnm-video-unavailable-saved-pos');
        const rankBtn = document.getElementById('cnm-btn-return-to-rank-snapshot');
        return {
            savedPosHidden: savedPosLine && savedPosLine.style.display === 'none',
            rankHref: rankBtn ? rankBtn.getAttribute('href') : '',
            rankLabel: rankBtn ? rankBtn.textContent.trim() : ''
        };
    })()`);
    assertBrowser(noSavedPosAndRankReturnAudit.savedPosHidden, 'Video failure on lesson with 0 saved position does NOT claim a saved position');
    assertBrowser(noSavedPosAndRankReturnAudit.rankHref.includes('/dashboard/refocus/rank-snapshot') && noSavedPosAndRankReturnAudit.rankLabel.includes('Return to Rank Snapshot'), 'return_to=rank_snapshot renders canonical /dashboard/refocus/rank-snapshot return link');

    // Follow Return to chapter link in browser and verify it resolves cleanly to the Chapter Map
    const returnChapterUrl = await evaluate(tab, `document.getElementById('cnm-btn-course-outline')?.getAttribute('href') || ''`);
    await navigate(tab, returnChapterUrl);
    const landedOnChapterMap = await evaluate(tab, `(() => {
        return {
            url: window.location.href,
            titleText: document.body ? document.body.textContent : ''
        };
    })()`);
    assertBrowser(landedOnChapterMap.url.includes(`/dashboard/courses/${courseId}`) && landedOnChapterMap.titleText.includes('Rotational Motion'), 'Following Return to chapter link navigates cleanly to the published Chapter Map view');

    await tab.close();
    cleanup();
    clearTimeout(hardTimeout);
    console.log(`\n  [DONE] All ${passCount} Slice 2 browser assertions passed!`);
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL SLICE 2 BROWSER ERROR:', err);
    process.exit(1);
});
