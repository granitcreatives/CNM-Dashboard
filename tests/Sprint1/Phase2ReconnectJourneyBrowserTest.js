/**
 * Phase 2 RECONNECT playback journey - real browser checks (headless Chrome over CDP).
 *
 * Rules this script follows:
 *  - The positive journey uses rendered controls only: real mouse events on the Play/Pause button,
 *    the scrubber track, tabs, answer inputs and Save/Submit/Retry/Complete buttons.
 *  - It never sets video.currentTime and never POSTs progress itself. Coverage evidence is read from
 *    the application's own heartbeat requests/responses (Network domain) while real media time advances.
 *  - Failures are injected with the Fetch domain (fulfil 500, fail request, or drop a response).
 *  - The only direct fetch() is a labelled NEGATIVE ownership probe for another student's note.
 */
const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

const argv = process.argv.slice(2);
const arg = (name, def = '') => { const i = argv.indexOf('--' + name); return i >= 0 ? argv[i + 1] : def; };
const cfg = {
    cookieA: arg('cookie-a'), cookieB: arg('cookie-b'), cookieE: arg('cookie-e'), cookieM: arg('cookie-m'),
    A: parseInt(arg('student-a'), 10), B: parseInt(arg('student-b'), 10), E: parseInt(arg('student-e'), 10), M: parseInt(arg('student-m'), 10),
    courseId: parseInt(arg('course-id'), 10), lessonId: parseInt(arg('lesson-id'), 10),
    lessonTitle: arg('lesson-title'), courseTitle: arg('course-title'),
    expiresMs: parseInt(arg('expires-ms'), 10),
    evidenceDir: arg('evidence-dir'), port: arg('port', '9276'),
    site: 'http://cnm-student-dashboard.local',
};
const L = cfg.lessonId;
const lessonUrl = `${cfg.site}/dashboard/courses/lesson/${L}`;
const sleep = (ms) => new Promise(r => setTimeout(r, ms));

let total = 0, passed = 0;
function check(cond, msg, detail) {
    total++;
    if (!cond) { console.log(`X [FAIL #${total}] ${msg}${detail !== undefined ? ' | ' + JSON.stringify(detail) : ''}`); throw new Error('Assertion failed: ' + msg); }
    passed++; console.log(`  [PASS #${total}] ${msg}${detail !== undefined ? ' | ' + JSON.stringify(detail) : ''}`);
}
const step = (t) => console.log(`\n=== ${t} ===`);

(async () => {
    const profile = path.join(os.tmpdir(), `cnm_p2_${Date.now()}`);
    const chrome = spawn('C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', [
        '--headless=new', `--remote-debugging-port=${cfg.port}`, `--user-data-dir=${profile}`,
        '--disable-gpu', '--no-sandbox', '--autoplay-policy=no-user-gesture-required', 'about:blank'
    ]);
    const cleanup = () => { try { chrome.kill(); } catch (e) {} try { fs.rmSync(profile, { recursive: true, force: true }); } catch (e) {} };
    process.on('exit', cleanup);
    for (let i = 0; i < 40; i++) {
        const ok = await new Promise(r => http.get(`http://127.0.0.1:${cfg.port}/json/version`, res => r(res.statusCode === 200)).on('error', () => r(false)));
        if (ok) break; await sleep(250);
    }
    const target = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${cfg.port}/json/new`, { method: 'PUT' }, res => { let d = ''; res.on('data', c => d += c); res.on('end', () => resolve(JSON.parse(d))); });
        req.on('error', reject); req.end();
    });
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    let msgId = 1; const cbs = new Map();
    const send = (method, params = {}) => new Promise((resolve, reject) => { const i = msgId++; cbs.set(i, { resolve, reject }); ws.send(JSON.stringify({ id: i, method, params })); });

    // ---------------- network observation ----------------
    const requests = new Map();          // requestId -> record
    const heartbeats = [];               // app-generated progress requests (in order)
    const completes = [];                // app-generated completion requests
    const submits = [];                  // app-generated checkpoint submissions
    let fetchRules = [];                 // {match: RegExp, stage: 'Request'|'Response', action: 'fail'|'500'}

    ws.onmessage = async (ev) => {
        const m = JSON.parse(ev.data);
        if (m.id && cbs.has(m.id)) { const cb = cbs.get(m.id); cbs.delete(m.id); m.error ? cb.reject(new Error(JSON.stringify(m.error))) : cb.resolve(m.result); return; }
        const p = m.params || {};
        if (m.method === 'Network.requestWillBeSent') {
            const url = p.request.url;
            let body = null; try { body = p.request.postData ? JSON.parse(p.request.postData) : null; } catch (e) {}
            const rec = { id: p.requestId, url, body, t: Date.now(), status: null, failed: false, done: false, resp: null };
            if (url.includes(`/courses/lessons/${L}/progress`)) { heartbeats.push(rec); requests.set(p.requestId, rec); }
            else if (url.includes(`/courses/lessons/${L}/complete`)) { completes.push(rec); requests.set(p.requestId, rec); }
            else if (/\/courses\/checkpoints\/\d+\/submit/.test(url)) { submits.push(rec); requests.set(p.requestId, rec); }
        } else if (m.method === 'Network.responseReceived') {
            const r = requests.get(p.requestId); if (r) r.status = p.response.status;
        } else if (m.method === 'Network.loadingFinished') {
            const r = requests.get(p.requestId);
            if (r) { try { const b = await send('Network.getResponseBody', { requestId: p.requestId }); r.resp = JSON.parse(b.base64Encoded ? Buffer.from(b.body, 'base64').toString() : b.body); } catch (e) {} r.done = true; }
        } else if (m.method === 'Network.loadingFailed') {
            const r = requests.get(p.requestId); if (r) { r.failed = true; r.done = true; }
        } else if (m.method === 'Fetch.requestPaused') {
            const url = p.request.url;
            const atResponse = p.responseStatusCode !== undefined || p.responseErrorReason !== undefined;
            const rule = fetchRules.find(r => r.match.test(url) && (r.stage === 'Response') === atResponse);
            try {
                if (!rule) {
                    if (atResponse) await send('Fetch.continueResponse', { requestId: p.requestId }).catch(() => send('Fetch.continueRequest', { requestId: p.requestId }));
                    else await send('Fetch.continueRequest', { requestId: p.requestId });
                } else if (rule.action === 'fail') {
                    rule.hits = (rule.hits || 0) + 1;
                    await send('Fetch.failRequest', { requestId: p.requestId, errorReason: 'Failed' });
                } else if (rule.action === '500') {
                    rule.hits = (rule.hits || 0) + 1;
                    await send('Fetch.fulfillRequest', { requestId: p.requestId, responseCode: 500, responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from('{"error":"injected test failure"}').toString('base64') });
                }
            } catch (e) {}
        }
    };
    await new Promise(r => ws.onopen = r);
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');

    async function setRules(rules) {
        fetchRules = rules;
        if (!rules.length) { await send('Fetch.disable'); return; }
        const patterns = [];
        for (const r of rules) patterns.push({ urlPattern: r.pattern, requestStage: r.stage });
        await send('Fetch.enable', { patterns });
    }
    async function evaluate(expression) {
        const res = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (res.exceptionDetails) throw new Error('Eval: ' + JSON.stringify(res.exceptionDetails).slice(0, 400));
        return res.result.value;
    }
    async function waitFor(js, timeout = 15000, label = js) {
        const t0 = Date.now();
        while (Date.now() - t0 < timeout) { try { if (await evaluate(`Boolean(${js})`)) return true; } catch (e) {} await sleep(150); }
        throw new Error('Timeout: ' + label);
    }
    async function waitNode(fn, timeout = 15000, label = 'condition') {
        const t0 = Date.now();
        while (Date.now() - t0 < timeout) { if (fn()) return true; await sleep(100); }
        throw new Error('Timeout: ' + label);
    }
    // Wait until every heartbeat issued since `from` has finished (or failed) and no new one appears.
    // A record that received a status but no loadingFinished within 4 s counts as finished.
    let settleFrom = 0;
    const hbDone = (h) => h.done || (h.status !== null && Date.now() - h.t > 4000);
    async function settleHeartbeats(from = settleFrom) {
        try {
            await waitNode(() => heartbeats.slice(from).every(hbDone), 15000, 'heartbeats settled');
            const n = heartbeats.length; await sleep(700);
            if (heartbeats.length !== n) return settleHeartbeats(from);
        } catch (e) {
            console.log('  [DIAG] unfinished heartbeats: ' + JSON.stringify(heartbeats.slice(from).filter(h => !hbDone(h)).map(h => ({ ev: h.body && h.body.telemetry, status: h.status, ageMs: Date.now() - h.t }))));
            throw e;
        }
    }
    const lastAck = () => [...heartbeats].reverse().find(h => h.status === 200 && h.resp && h.resp.progress);
    async function setCookie(c) {
        await send('Network.clearBrowserCookies');
        const i = c.indexOf('=');
        await send('Network.setCookie', { name: c.slice(0, i), value: c.slice(i + 1), domain: 'cnm-student-dashboard.local', path: '/', httpOnly: true });
    }
    async function go(url) { settleFrom = heartbeats.length; await send('Page.navigate', { url }); await waitFor(`document.readyState === 'complete'`, 20000, 'load ' + url); await sleep(400); }
    async function viewport(w, h) { await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: w < 768 }); }
    async function shot(name) { const r = await send('Page.captureScreenshot', { format: 'png' }); fs.writeFileSync(path.join(cfg.evidenceDir, name), Buffer.from(r.data, 'base64')); console.log(`  [SCREENSHOT] ${name}`); }
    async function mouseAt(x, y) {
        await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y });
        await send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
        await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
    }
    async function box(sel) {
        const b = await evaluate(`(() => { const el = document.querySelector(${JSON.stringify(sel)}); if (!el) return null; el.scrollIntoView({ block: 'center' }); const r = el.getBoundingClientRect(); return { l: r.left, t: r.top, w: r.width, h: r.height }; })()`);
        if (!b) throw new Error('No element ' + sel); await sleep(150); return b;
    }
    async function click(sel) { const b = await box(sel); await mouseAt(b.l + b.w / 2, b.t + b.h / 2); }
    async function clickScrubber(frac) { const b = await box('#cnm-scrubber-track'); await mouseAt(b.l + b.w * frac, b.t + b.h / 2); }
    const vt = () => evaluate(`document.getElementById('cnm-lms-video-element').currentTime`);
    const statusText = () => evaluate(`(() => { const s = document.getElementById('cnm-playback-status'); return s && s.style.display !== 'none' ? s.textContent : ''; })()`);
    const badge = () => evaluate(`document.getElementById('cnm-completion-badge').textContent.trim()`);
    async function playUntil(seconds, timeout = 30000) {
        const samples = [];
        await click('#cnm-btn-toggle-play');
        const t0 = Date.now();
        while (Date.now() - t0 < timeout) {
            const t = await vt(); samples.push(Math.round(t * 100) / 100);
            if (t >= seconds) break; await sleep(250);
        }
        await click('#cnm-btn-toggle-play');
        await sleep(300);
        return samples;
    }
    const watched = () => { const a = lastAck(); return a ? a.resp.progress.watched_seconds : 0; };
    const intervals = () => { const a = lastAck(); return a ? a.resp.progress.watched_intervals : []; };
    const result = {};

    try {
        await viewport(1280, 860);

        // =====================================================================
        step('E1. Expired access during a session (student E, limited entitlement)');
        await setCookie(cfg.cookieE);
        await go(lessonUrl);
        await waitFor(`document.getElementById('cnm-lms-video-element').readyState >= 1`, 15000, 'E metadata');
        let hbStart = heartbeats.length;
        await click('#cnm-btn-toggle-play');
        await waitNode(() => heartbeats.slice(hbStart).some(h => h.body && h.body.telemetry.event === 'playback' && h.status === 200), 12000, 'E first playback heartbeat');
        await click('#cnm-btn-toggle-play');
        await settleHeartbeats();
        check(Date.now() < cfg.expiresMs, 'Heartbeats were accepted while E still had access', { msBeforeExpiry: cfg.expiresMs - Date.now() });
        const eWatched = watched();
        result.expiredWatchedBefore = eWatched;
        const eBadge = await badge();
        console.log(`  [INFO] waiting ${Math.max(0, cfg.expiresMs - Date.now() + 1500)} ms for the entitlement to expire naturally`);
        await sleep(Math.max(0, cfg.expiresMs - Date.now() + 1500));
        hbStart = heartbeats.length;
        await click('#cnm-btn-toggle-play');
        await waitNode(() => heartbeats.slice(hbStart).some(h => h.status === 403), 10000, 'E 403 heartbeat');
        await sleep(500);
        const eState = await evaluate(`({ paused: document.getElementById('cnm-lms-video-element').paused, playDisabled: document.getElementById('cnm-btn-toggle-play').disabled })`);
        const eStatus = await statusText();
        check(eStatus.includes('no longer active'), 'Player tells E access is no longer active', eStatus);
        check(eState.paused && eState.playDisabled, 'Playback stopped and Play disabled after expiry', eState);
        check((await badge()) === eBadge, 'Watched badge did not change after expiry (no false progress)', await badge());
        await shot('phase2_10_expired_access.png');
        await go(lessonUrl);
        const denied = await evaluate(`document.body.innerText`);
        check(/Access Denied|lack active product entitlement/i.test(denied), 'Reloading the lesson after expiry is denied by the server');

        // =====================================================================
        step('A1. Learn catalogue and outline (student A)');
        await setCookie(cfg.cookieA);
        await go(`${cfg.site}/dashboard/courses`);
        const cards = await evaluate(`Array.from(document.querySelectorAll('.card.course h3')).map(h => h.textContent.trim())`);
        check(cards.some(c => c.includes(cfg.courseTitle)), 'Published [TEST FIXTURE] course is listed for the entitled student');
        await shot('phase2_01_learn_catalogue.png');
        await go(`${cfg.site}/dashboard/courses/${cfg.courseId}`);
        const outline = await evaluate(`Array.from(document.querySelectorAll('.task')).map(t => ({ title: t.querySelector('.detail a')?.textContent.trim(), meta: t.querySelector('.detail small')?.textContent.replace(/\\s+/g, ' ').trim() }))`);
        check(outline.length === 1 && outline[0].title === cfg.lessonTitle && outline[0].meta.startsWith('00:20'), 'Outline lists the fixture lesson with its 00:20 metadata duration', outline);
        await shot('phase2_02_course_outline.png');

        // =====================================================================
        step('A2. Player loads the labelled clip; actual duration matches metadata');
        await go(lessonUrl);
        await waitFor(`document.getElementById('cnm-lms-video-element').readyState >= 1`, 15000, 'A metadata');
        const media = await evaluate(`({ d: document.getElementById('cnm-lms-video-element').duration, src: document.getElementById('cnm-lms-video-element').currentSrc, readout: document.getElementById('cnm-time-readout').textContent.trim() })`);
        check(Math.abs(media.d - 20) < 0.5, 'Browser-measured media duration matches the 20 s lesson metadata', { measured: media.d });
        check(media.readout.endsWith('00:20'), 'Player readout shows 00:20', media.readout);
        check(media.src.includes('/media') && media.src.includes('session_token='), 'Video is streamed through the signed media endpoint');

        // =====================================================================
        step('A3. Ordinary playback via the Play/Pause control accumulates coverage');
        hbStart = heartbeats.length;
        const samples = await playUntil(6.2);
        await settleHeartbeats();
        const inc = samples.every((v, i) => i === 0 || v >= samples[i - 1]) && samples[samples.length - 1] > samples[0] + 5;
        check(inc, 'Real media time advanced while playing', samples.filter((_, i) => i % 4 === 0));
        const hb3 = heartbeats.slice(hbStart).filter(h => h.body);
        const ev3 = hb3.map(h => h.body.telemetry.event);
        const sessions = new Set(hb3.map(h => h.body.telemetry.session_id));
        const seqs = hb3.map(h => h.body.telemetry.seq);
        check(ev3[0] === 'play' && ev3.includes('playback') && ev3[ev3.length - 1] === 'pause', 'Application sent play -> playback -> pause heartbeats', ev3);
        check(sessions.size === 1 && seqs.every((s, i) => i === 0 || s > seqs[i - 1]), 'Heartbeats share one playback session with increasing sequence numbers', { seqs });
        check(hb3.every(h => !('watched_seconds' in h.body) && !('progress_percent' in h.body)), 'Client never reports coverage; only position + event');
        const w3 = watched();
        check(w3 >= 5.0 && w3 <= 7.5 && intervals()[0][0] <= 0.6, 'Server credited ~6 s from 0 s of real playback', { watched: w3, intervals: intervals() });
        await shot('phase2_03_lesson_player.png');

        // =====================================================================
        step('A4. Seek forward with the scrubber + brief playback credits only the played segment');
        await clickScrubber(0.75);
        await waitFor(`Math.abs(document.getElementById('cnm-lms-video-element').currentTime - 15) < 0.6 && !document.getElementById('cnm-lms-video-element').seeking`, 8000, 'seek to 15');
        await playUntil(17.2);
        await settleHeartbeats();
        const w4 = watched();
        check(w4 - w3 >= 1.4 && w4 - w3 <= 3.2, 'Coverage grew by ~2 s (the played segment), not by the ~9 s skipped', { before: w3, after: w4, intervals: intervals() });
        check(intervals().some(iv => iv[0] >= 14.4 && iv[0] <= 15.6), 'A separate interval starts at the seek target (~15 s)', intervals());
        check(!intervals().some(iv => iv[0] <= 10 && iv[1] >= 10), 'Skipped middle (10 s) is not covered', intervals());

        // =====================================================================
        step('A5. Replaying an already-watched segment does not double-count');
        await clickScrubber(0.10);
        await waitFor(`document.getElementById('cnm-lms-video-element').currentTime < 3 && !document.getElementById('cnm-lms-video-element').seeking`, 8000, 'seek to 2');
        await playUntil(5.2);
        await settleHeartbeats();
        const w5 = watched();
        check(Math.abs(w5 - w4) <= 0.35, 'Coverage unchanged after replaying 2 s -> 5 s', { before: w4, after: w5 });
        const lastPos = lastAck().resp.progress.last_position_seconds;

        // =====================================================================
        step('A6. Reload resumes the saved position; completion is gated by real coverage');
        await go(lessonUrl);
        await waitFor(`document.getElementById('cnm-lms-video-element').readyState >= 1`, 15000, 'reload metadata');
        await sleep(600);
        const resumed = await evaluate(`({ t: document.getElementById('cnm-lms-video-element').currentTime, attr: parseInt(document.querySelector('.cnm-lms-player-container').getAttribute('data-saved-position'), 10) })`);
        check(resumed.attr === lastPos && Math.abs(resumed.t - lastPos) <= 1, 'Player resumed at the persisted position after reload', { saved: lastPos, resumed });
        const pctNow = Math.round((w5 / 20) * 100);
        check((await badge()).startsWith(pctNow + '% watched') || (await badge()).startsWith((pctNow - 1) + '% watched') || (await badge()).startsWith((pctNow + 1) + '% watched'), 'Badge shows persisted coverage, not position', await badge());
        const cBefore = completes.length;
        check(await evaluate(`document.getElementById('cnm-btn-complete-lesson').disabled`), 'Mark Lesson Completed is disabled below the 80% threshold');
        await click('#cnm-btn-complete-lesson'); await sleep(800);
        check(completes.length === cBefore, 'Clicking the disabled button sends no completion request');

        // =====================================================================
        step('A7. Save failure: no false success, failed segment not credited');
        const badgeBeforeFail = await badge();
        await setRules([{ pattern: `*lessons/${L}/progress*`, stage: 'Request', action: '500', match: new RegExp(`lessons/${L}/progress`) }]);
        hbStart = heartbeats.length;
        const failFrom = await vt();
        await playUntil(failFrom + 5.2);
        await sleep(800);
        const failedHb = heartbeats.slice(hbStart).filter(h => h.status === 500).length;
        const st7 = await statusText();
        check(failedHb >= 2, 'Heartbeats during the outage received HTTP 500', { failedHb });
        check(st7.includes('could not be saved'), 'Player shows that progress could not be saved', st7);
        check((await badge()) === badgeBeforeFail, 'Watched badge did not advance during the outage', await badge());
        await shot('phase2_08_save_failure.png');
        await setRules([]);
        const failTo = await vt();
        await playUntil(failTo + 4.5);
        await settleHeartbeats();
        check((await statusText()) === '', 'Save warning clears after the next acknowledged heartbeat');
        const mid = (Math.max(failFrom, 6.4) + failTo) / 2;
        check(!intervals().some(iv => iv[0] <= mid && iv[1] >= mid), 'Segment played during the outage was not credited later', { outage: [failFrom, failTo], intervals: intervals() });
        check(watched() > w5, 'Playback after recovery is credited again', { before: w5, after: watched() });

        // =====================================================================
        step('A8. Media failure: error shown, no heartbeats, no success state');
        await setRules([{ pattern: `*lessons/${L}/media*`, stage: 'Request', action: 'fail', match: new RegExp(`lessons/${L}/media`) }]);
        hbStart = heartbeats.length;
        await go(lessonUrl);
        await waitFor(`(document.getElementById('cnm-playback-status').textContent || '').includes('could not be loaded')`, 15000, 'media error message');
        await click('#cnm-btn-toggle-play'); await sleep(2500);
        const m8 = await evaluate(`({ playDisabled: document.getElementById('cnm-btn-toggle-play').disabled, t: document.getElementById('cnm-lms-video-element').currentTime })`);
        check(m8.playDisabled, 'Play control disabled after media failure', m8);
        check(heartbeats.slice(hbStart).filter(h => h.body && h.body.telemetry.event !== 'seek').length === 0, 'No playback heartbeats sent while media failed');
        check(!(await badge()).includes('Completed'), 'No completion/success state shown');
        await shot('phase2_09_media_failure.png');
        await setRules([]);

        // =====================================================================
        step('A9. Watch the rest for real; completion request failure then retry');
        await go(lessonUrl);
        await waitFor(`document.getElementById('cnm-lms-video-element').readyState >= 1`, 15000, 'metadata');
        await sleep(500);
        await clickScrubber(0.30);
        await waitFor(`!document.getElementById('cnm-lms-video-element').seeking && Math.abs(document.getElementById('cnm-lms-video-element').currentTime - 6) < 0.6`, 8000, 'seek to 6');
        await click('#cnm-btn-toggle-play');
        await waitFor(`document.getElementById('cnm-lms-video-element').ended`, 30000, 'clip ended');
        await settleHeartbeats();
        check(watched() >= 16, 'Real playback to the end brings validated coverage over 80%', { watched: watched(), intervals: intervals() });
        await waitFor(`!document.getElementById('cnm-btn-complete-lesson').disabled`, 5000, 'complete enabled');
        await setRules([{ pattern: `*lessons/${L}/complete*`, stage: 'Request', action: '500', match: new RegExp(`lessons/${L}/complete`) }]);
        const c0 = completes.length;
        await click('#cnm-btn-complete-lesson');
        await waitFor(`(document.getElementById('cnm-playback-status').textContent || '').includes('not marked complete')`, 8000, 'completion failure message');
        check((await evaluate(`document.getElementById('cnm-btn-complete-lesson').textContent.trim()`)) === 'Retry completion', 'Completion failure is shown with a Retry action (no false success)');
        check(!(await evaluate(`document.body.innerText.includes('Lesson Completed')`)), 'Page does not claim the lesson is completed');
        await shot('phase2_11_completion_failure.png');
        await setRules([]);
        await click('#cnm-btn-complete-lesson');
        await waitFor(`document.body.innerText.includes('Lesson Completed')`, 15000, 'completed after reload');
        const compIds = completes.slice(c0).map(c => c.body && c.body.action_id);
        check(compIds.length === 2 && compIds[0] === compIds[1], 'Retry reused the same completion action_id', compIds);
        result.completionActionId = compIds[0];

        // =====================================================================
        step('A10. Checkpoint: response lost after the server recorded it, then retry');
        await click('#cnm-lesson-tabs button[data-tab="checkpoint"]');
        await waitFor(`document.getElementById('pane-checkpoint').style.display !== 'none'`, 5000, 'checkpoint tab');
        await click('.cnm-quiz-question-box:nth-of-type(1) input[value="B"]');
        await click('.cnm-quiz-question-box:nth-of-type(2) input[value="C"]');
        await setRules([{ pattern: '*/courses/checkpoints/*/submit*', stage: 'Response', action: 'fail', match: /\/courses\/checkpoints\/\d+\/submit/ }]);
        const s0 = submits.length;
        await click('#cnm-btn-submit-checkpoint');
        await waitFor(`document.getElementById('cnm-checkpoint-error-box').style.display === 'block'`, 10000, 'checkpoint error');
        const err = await evaluate(`document.getElementById('cnm-checkpoint-error-box').textContent`);
        check(err.includes('Preserving retry identity'), 'Lost response shows an error and keeps the retry identity', err);
        check(await evaluate(`document.getElementById('cnm-checkpoint-results-panel').style.display === 'none'`), 'No result is shown while the outcome is unknown');
        await shot('phase2_12_checkpoint_response_lost.png');
        await setRules([]);
        await click('#cnm-btn-retry-checkpoint-submit');
        await waitFor(`document.getElementById('cnm-checkpoint-results-panel').style.display === 'block'`, 10000, 'checkpoint results');
        const res10 = await evaluate(`({ score: document.getElementById('cnm-result-score-percent').textContent.trim(), badge: document.getElementById('cnm-result-outcome-badge').textContent.trim() })`);
        const subIds = submits.slice(s0).map(s => s.body && s.body.action_id);
        check(subIds.length === 2 && subIds[0] === subIds[1], 'Both submissions carried one logical action_id', subIds);
        const replay = submits[submits.length - 1].resp || {};
        check(replay.idempotent_replay === true, 'Server answered the retry as an idempotent replay of the recorded attempt', { idempotent_replay: replay.idempotent_replay });
        check(res10.score === '100' && res10.badge.includes('PASSED'), 'Server-marked result 100% PASSED shown after retry', res10);
        result.checkpointActionId = subIds[0];
        await shot('phase2_04_checkpoint_result.png');

        // =====================================================================
        step('A11. Today resume card from persisted records');
        await go(`${cfg.site}/dashboard#today`);
        await waitFor(`document.getElementById('page-today') && document.getElementById('page-today').classList.contains('active')`, 15000, 'today');
        const hero = await evaluate(`(() => { const h = document.querySelector('#page-today .card.hero'); const a = h.querySelector('a.btn.primary'); return { eyebrow: h.querySelector('.eyebrow').textContent.trim(), title: h.querySelector('h2').textContent.trim(), href: a.getAttribute('href'), label: a.textContent.trim() }; })()`);
        check(hero.eyebrow === 'YOUR NEXT STEP · RECONNECT' && hero.title.includes(cfg.lessonTitle) && hero.title.startsWith('Completed'), 'Rendered Today hero reflects the completed fixture lesson', hero);
        check(hero.href === `/dashboard/courses/lesson/${L}`, 'Today CTA links to the lesson', hero.href);
        await shot('phase2_05_today_updated_reconnect.png');

        step('A12. Mobile layouts');
        await viewport(390, 844);
        await go(lessonUrl);
        await waitFor(`document.getElementById('cnm-lms-video-element').readyState >= 1`, 15000, 'mobile metadata');
        await evaluate(`window.scrollTo(0, 0)`);
        const mob = await evaluate(`({ sw: document.documentElement.scrollWidth, playW: document.getElementById('cnm-btn-toggle-play').getBoundingClientRect().width })`);
        check(mob.sw <= 392, 'Mobile lesson player has no horizontal overflow at 390 px', mob);
        await shot('phase2_06_mobile_lesson_player.png');
        await go(`${cfg.site}/dashboard#today`);
        await waitFor(`document.getElementById('page-today').classList.contains('active')`, 15000, 'mobile today');
        check((await evaluate(`document.querySelector('#page-today .card.hero h2').textContent`)).includes(cfg.lessonTitle), 'Mobile Today hero shows the completed lesson');
        await shot('phase2_07_mobile_today_updated.png');
        await viewport(1280, 860);

        // =====================================================================
        step('A13. Private note drafts are scoped to the authenticated account');
        await go(lessonUrl);
        await click('#cnm-lesson-tabs button[data-tab="notes"]');
        await click('#cnm-student-note');
        await evaluate(`document.getElementById('cnm-student-note').select()`);
        await send('Input.insertText', { text: 'ALPHA saved note' });
        await click('#cnm-btn-save-note');
        await waitFor(`document.getElementById('cnm-note-status').textContent.includes('saved to your account')`, 8000, 'A note saved');
        await click('#cnm-student-note');
        await evaluate(`document.getElementById('cnm-student-note').select()`);
        await send('Input.insertText', { text: 'ALPHA-UNSAVED-DRAFT' });
        const aKeys = await evaluate(`Object.keys(sessionStorage).filter(k => k.startsWith('cnm-note'))`);
        check(aKeys.includes(`cnm-note-draft:${cfg.A}:${L}`), 'Unsaved draft stored under a key scoped to student A and the lesson', aKeys);

        await setCookie(cfg.cookieB);   // same tab, same sessionStorage
        await go(lessonUrl);
        await click('#cnm-lesson-tabs button[data-tab="notes"]');
        const bView = await evaluate(`({ value: document.getElementById('cnm-student-note').value, keys: Object.keys(sessionStorage).filter(k => k.startsWith('cnm-note')), html: document.documentElement.innerHTML.includes('ALPHA') })`);
        check(!bView.value.includes('ALPHA'), "Student B's note box does not show A's draft or saved note", bView.value);
        check(!bView.html, "A's text appears nowhere in B's rendered page");
        check(!bView.keys.some(k => k.startsWith(`cnm-note-draft:${cfg.A}:`)), "A's draft key was purged when B loaded the page", bView.keys);
        const probe = await evaluate(`fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${L}/note?student_id=${cfg.A}', { headers: { 'X-WP-Nonce': cnm_rest.nonce } }).then(r => r.status)`);
        check(probe === 403, "NEGATIVE probe: B's request for A's persisted note is refused (403)", probe);
        await shot('phase2_13_notes_after_account_switch.png');
        await click('#cnm-student-note');
        await send('Input.insertText', { text: 'BRAVO note' });
        await click('#cnm-btn-save-note');
        await waitFor(`document.getElementById('cnm-note-status').textContent.includes('saved to your account')`, 8000, 'B note saved');
        check(true, 'Student B saved own note');

        // =====================================================================
        step('A14. Migrated incomplete 90%-legacy / 0%-validated lesson controls');
        if (cfg.cookieM) {
            await setCookie(cfg.cookieM);
            await go(lessonUrl);
            await waitFor(`document.getElementById('cnm-completion-badge')`, 8000, 'completion badge rendered');
            const badgeText = await evaluate(`document.getElementById('cnm-completion-badge').textContent.trim()`);
            check(!badgeText.includes('90% watched'), 'Badge does NOT say "90% watched" on migrated incomplete lesson', badgeText);
            check(badgeText.includes('0% watched'), 'Badge displays server-validated coverage "0% watched"', badgeText);

            const provBadge = await evaluate(`(() => { const el = document.getElementById('cnm-legacy-provenance-badge'); return el ? el.textContent.trim() : null; })()`);
            check(provBadge && provBadge.includes('Legacy: 90% (Unvalidated)'), 'Separate legacy provenance badge indicates 90% unvalidated historical progress', provBadge);

            const btnState = await evaluate(`(() => { const b = document.getElementById('cnm-btn-complete-lesson'); return { exists: !!b, disabled: b ? b.disabled : null, opacity: b ? b.style.opacity : null }; })()`);
            check(btnState.exists && btnState.disabled === true, 'Complete button is disabled for 90%-legacy / 0%-validated lesson', btnState);
            check(btnState.opacity === '0.5', 'Complete button opacity is 0.5 (disabled visual state)', btnState);

            // Click the complete button through rendered controls - must NOT complete the lesson
            await click('#cnm-btn-complete-lesson');
            await sleep(500);
            const stillIncomplete = await evaluate(`document.querySelector('.cnm-lms-player-container').getAttribute('data-is-completed') === '0'`);
            check(stillIncomplete, 'Lesson remains incomplete after clicking disabled complete button');
            await shot('phase2_14_migrated_legacy_player.png');

            // Play ~3.5s of real video to advance validated coverage to ~15-20%
            await playUntil(3.5);
            await waitFor(`!document.getElementById('cnm-completion-badge').textContent.includes('0% watched')`, 6000, 'badge updated after playback');
            const badgeAfterPlay = await evaluate(`document.getElementById('cnm-completion-badge').textContent.trim()`);
            const pctMatch = badgeAfterPlay.match(/(\d+)% watched/);
            const pctVal = pctMatch ? parseInt(pctMatch[1], 10) : 0;
            check(pctVal >= 14 && pctVal <= 22, `Badge updated from 0% to ~15-20% (${badgeAfterPlay})`);

            const provBadgeAfterPlay = await evaluate(`(() => { const el = document.getElementById('cnm-legacy-provenance-badge'); return el ? el.textContent.trim() : null; })()`);
            check(provBadgeAfterPlay && provBadgeAfterPlay.includes('Legacy: 90% (Unvalidated)'), 'Legacy provenance badge remains "Legacy: 90% (Unvalidated)" as coverage grows', provBadgeAfterPlay);

            const btnStateAfterPlay = await evaluate(`(() => { const b = document.getElementById('cnm-btn-complete-lesson'); return { exists: !!b, disabled: b ? b.disabled : null }; })()`);
            check(btnStateAfterPlay.disabled === true, 'Complete button remains disabled when validated coverage is below threshold', btnStateAfterPlay);

            // Reload the player page: verify state preservation across reloads
            await go(lessonUrl);
            await waitFor(`document.getElementById('cnm-completion-badge')`, 8000, 'completion badge rendered after reload');
            const badgeAfterReload = await evaluate(`document.getElementById('cnm-completion-badge').textContent.trim()`);
            const pctMatchReload = badgeAfterReload.match(/(\d+)% watched/);
            const pctValReload = pctMatchReload ? parseInt(pctMatchReload[1], 10) : 0;
            check(pctValReload >= 14 && pctValReload <= 22, `After reload: badge preserves validated coverage (${badgeAfterReload})`);

            const provBadgeAfterReload = await evaluate(`(() => { const el = document.getElementById('cnm-legacy-provenance-badge'); return el ? el.textContent.trim() : null; })()`);
            check(provBadgeAfterReload && provBadgeAfterReload.includes('Legacy: 90% (Unvalidated)'), 'After reload: legacy provenance badge preserved as "Legacy: 90% (Unvalidated)"', provBadgeAfterReload);

            const btnStateAfterReload = await evaluate(`(() => { const b = document.getElementById('cnm-btn-complete-lesson'); return { exists: !!b, disabled: b ? b.disabled : null }; })()`);
            check(btnStateAfterReload.disabled === true, 'After reload: complete button remains disabled', btnStateAfterReload);

            await shot('phase2_15_migrated_legacy_after_reload.png');
        }

        console.log(`\nRESULT ${JSON.stringify(result)}`);
        console.log(`\nBROWSER ASSERTIONS: ${passed}/${total} passed`);
        cleanup();
        process.exit(0);
    } catch (e) {
        console.log(`\nBROWSER FAILURE: ${e.message}`);
        console.log(`BROWSER ASSERTIONS: ${passed}/${total} passed before failure`);
        try { await shot('phase2_browser_error.png'); } catch (x) {}
        try { console.log('URL at failure: ' + await evaluate('location.href')); } catch (x) {}
        console.log(`RESULT ${JSON.stringify(result)}`);
        cleanup();
        process.exit(1);
    }
})();
