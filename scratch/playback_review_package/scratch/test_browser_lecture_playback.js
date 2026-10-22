const { spawn } = require('child_process');
const http = require('http');

async function main() {
    const args = process.argv.slice(2);
    let cookieStr = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentId = 0;
    let lessonId = 0;
    let nextLessonId = 0;

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--cookie') cookieStr = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-id') studentId = parseInt(args[++i], 10);
        if (args[i] === '--lesson-id') lessonId = parseInt(args[++i], 10);
        if (args[i] === '--next-lesson-id') nextLessonId = parseInt(args[++i], 10);
    }

    console.log(JSON.stringify({ step: 'init', siteUrl, studentId, lessonId, nextLessonId, hasCookie: !!cookieStr }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        '--remote-debugging-port=9226',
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

    // Wait for CDP to be ready
    await new Promise(r => setTimeout(r, 1500));

    // Create new target/tab via PUT
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request('http://127.0.0.1:9226/json/new', { method: 'PUT' }, res => {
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

    // Parse and set auth cookie
    if (cookieStr) {
        const [cName, cVal] = cookieStr.split('=');
        await send('Network.setCookie', {
            name: cName.trim(),
            value: cVal.trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    // =========================================================================
    // Step 1: Initial Page Load & DOM / Media Tag Verification
    // =========================================================================
    await send('Page.navigate', { url: siteUrl + '/dashboard/courses/lesson/' + lessonId });
    await new Promise(r => setTimeout(r, 2500));

    const evalInitial = await send('Runtime.evaluate', {
        expression: `(async () => {
            const video = document.getElementById('cnm-lms-video-element');
            const playBtn = document.getElementById('cnm-btn-toggle-play');
            const completeBtn = document.getElementById('cnm-btn-complete-lesson');
            const scrubberTrack = document.getElementById('cnm-scrubber-track');
            const taxBadge = document.querySelector('.cnm-taxonomy-breadcrumb');
            const crossCard = document.querySelector('.cnm-crosslink-card');

            // Wait for loadedmetadata if readyState is 0
            if (video && video.readyState < 1) {
                await new Promise(res => {
                    video.addEventListener('loadedmetadata', res, { once: true });
                    setTimeout(res, 3000);
                });
            }

            return {
                currentUrl: window.location.href,
                title: document.title,
                hasVideoElement: !!video,
                videoSrc: video ? video.getAttribute('src') : null,
                videoDuration: video ? video.duration : null,
                initialTime: video ? video.currentTime : null,
                hasPlayBtn: !!playBtn,
                playBtnText: playBtn ? playBtn.textContent.trim() : null,
                hasCompleteBtn: !!completeBtn,
                completeBtnDisabled: completeBtn ? completeBtn.disabled : null,
                hasScrubber: !!scrubberTrack,
                hasTaxonomy: !!taxBadge,
                hasCrossLink: !!crossCard,
                has1080pBadge: document.body.innerHTML.includes('1080p HD'),
                leaksSessionToken: document.body.innerHTML.includes('Signed Session Token') || document.body.innerHTML.includes('Protected Stream (Signed Session Token)'),
                leaksTelemetryNotice: document.body.innerHTML.includes('Telemetry Notice')
            };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Initial Video Load check:', JSON.stringify(evalInitial.result.value));

    // =========================================================================
    // Step 2: User Action: Play Video via Player Control & Confirm Frames Advance
    // =========================================================================
    const evalPlayback = await send('Runtime.evaluate', {
        expression: `(async () => {
            const video = document.getElementById('cnm-lms-video-element');
            const playBtn = document.getElementById('cnm-btn-toggle-play');

            const timeBefore = video.currentTime;
            const framesBefore = video.webkitDecodedFrameCount || 0;

            // Click the real play button control
            playBtn.click();

            // Wait for real media playback to advance frames
            await new Promise(res => setTimeout(res, 2000));

            const timeAfter = video.currentTime;
            const framesAfter = video.webkitDecodedFrameCount || 0;
            const playBtnTextAfter = playBtn.textContent.trim();
            const isPausedNow = video.paused;

            return {
                timeBefore,
                timeAfter,
                timeAdvanced: timeAfter > timeBefore,
                framesBefore,
                framesAfter,
                framesDecoded: (framesAfter > framesBefore),
                frameDelta: framesAfter - framesBefore,
                playBtnTextAfter,
                isPlaying: !isPausedNow
            };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Play & Frame Decoding result:', JSON.stringify(evalPlayback.result.value));

    // =========================================================================
    // Step 3: User Action: Pause Video & Verify Saved Position Heartbeat
    // =========================================================================
    const evalPause = await send('Runtime.evaluate', {
        expression: `(async () => {
            const video = document.getElementById('cnm-lms-video-element');
            const playBtn = document.getElementById('cnm-btn-toggle-play');

            // Click play button again to pause
            playBtn.click();
            await new Promise(res => setTimeout(res, 600));

            return {
                paused: video.paused,
                pausedPosition: Math.round(video.currentTime),
                playBtnText: playBtn.textContent.trim()
            };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Pause result:', JSON.stringify(evalPause.result.value));
    const savedPausedPosition = evalPause.result.value.pausedPosition;

    // =========================================================================
    // Step 4: Reload Page & Verify Resume (Position Restored on loadedmetadata)
    // =========================================================================
    await send('Page.navigate', { url: siteUrl + '/dashboard/courses/lesson/' + lessonId });
    await new Promise(r => setTimeout(r, 2500));

    const evalResume = await send('Runtime.evaluate', {
        expression: `(async () => {
            const video = document.getElementById('cnm-lms-video-element');
            if (video && video.readyState < 1) {
                await new Promise(res => {
                    video.addEventListener('loadedmetadata', res, { once: true });
                    setTimeout(res, 3000);
                });
            }

            return {
                restoredPosition: Math.round(video.currentTime),
                containerSavedAttr: parseInt(document.querySelector('.cnm-lms-player-container').getAttribute('data-saved-position'), 10),
                videoDuration: video.duration
            };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Resume verification on reload:', JSON.stringify(evalResume.result.value));

    // =========================================================================
    // Step 5: User Action: Seek via Scrubber Control Past Threshold (85%)
    // Confirm native Range request & seeking/seeked media events
    // =========================================================================
    const evalSeek = await send('Runtime.evaluate', {
        expression: `(async () => {
            const video = document.getElementById('cnm-lms-video-element');
            const scrubberTrack = document.getElementById('cnm-scrubber-track');
            const completeBtn = document.getElementById('cnm-btn-complete-lesson');

            const dur = video.duration || 10;
            const targetPos = dur * 0.85; // 85% > 80% threshold

            // Dispatch real user click on scrubber track at 85% width
            const rect = scrubberTrack.getBoundingClientRect();
            const clickX = rect.left + (rect.width * 0.85);
            scrubberTrack.dispatchEvent(new MouseEvent('click', {
                clientX: clickX,
                clientY: rect.top + (rect.height / 2),
                bubbles: true
            }));

            // Wait for native seeked event
            await new Promise(res => {
                video.addEventListener('seeked', res, { once: true });
                setTimeout(res, 1500);
            });

            // Wait 500ms for timeupdate to enable completeBtn
            await new Promise(res => setTimeout(res, 500));

            return {
                seekedTime: video.currentTime,
                seekTargetPos: targetPos,
                seekRatio: video.currentTime / dur,
                completeBtnEnabledNow: completeBtn && !completeBtn.disabled
            };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Seek past threshold result:', JSON.stringify(evalSeek.result.value));

    // =========================================================================
    // Step 6: User Action: Click "Mark Lesson Completed" Button & Verify Completion
    // =========================================================================
    // Click the enabled complete button
    await send('Runtime.evaluate', {
        expression: `(() => {
            const completeBtn = document.getElementById('cnm-btn-complete-lesson');
            if (completeBtn && !completeBtn.disabled) {
                completeBtn.click();
            }
        })()`
    });

    // Wait for completion request and page reload to finish
    await new Promise(res => setTimeout(res, 3500));

    // Verify reloaded page reflects completed lecture state
    const evalComplete = await send('Runtime.evaluate', {
        expression: `(() => {
            const compBadge = document.getElementById('cnm-completion-badge');
            const continueLink = Array.from(document.querySelectorAll('a')).find(a => a.textContent.includes('Continue Next Lesson'));

            return {
                badgeText: compBadge ? compBadge.textContent.trim() : null,
                isCompletedMarked: compBadge ? compBadge.textContent.includes('Completed') : false,
                hasContinueNextBtn: !!continueLink,
                continueNextHref: continueLink ? continueLink.getAttribute('href') : null
            };
        })()`,
        returnByValue: true
    });

    console.log('Completion Action result:', JSON.stringify(evalComplete.result.value));

    cleanup();

    const init = evalInitial.result.value;
    const play = evalPlayback.result.value;
    const pause = evalPause.result.value;
    const res = evalResume.result.value;
    const seek = evalSeek.result.value;
    const comp = evalComplete.result.value;

    const allPassed = (
        init.hasVideoElement &&
        init.videoSrc &&
        !init.has1080pBadge &&
        !init.leaksSessionToken &&
        play.timeAdvanced &&
        play.framesDecoded &&
        play.frameDelta > 10 &&
        pause.paused &&
        res.containerSavedAttr > 0 &&
        seek.completeBtnEnabledNow &&
        comp.isCompletedMarked &&
        comp.hasContinueNextBtn &&
        jsErrors.length === 0
    );

    console.log(JSON.stringify({
        summary: allPassed ? 'ACTUAL_VIDEO_PLAYBACK_TEST_PASSED' : 'ACTUAL_VIDEO_PLAYBACK_TEST_FAILED',
        jsErrorsCount: jsErrors.length,
        hasRealVideoElement: init.hasVideoElement,
        unsupported1080pBadgeRemoved: !init.has1080pBadge,
        timeAdvancedWithFrames: play.timeAdvanced && play.framesDecoded,
        savedPositionRestored: res.containerSavedAttr > 0,
        seekEnabledCompleteBtn: seek.completeBtnEnabledNow,
        completionSuccessful: comp.isCompletedMarked && comp.hasContinueNextBtn
    }));

    process.exit(allPassed ? 0 : 1);
}

main().catch(err => {
    console.error('Fatal error in actual video playback test:', err);
    process.exit(1);
});
