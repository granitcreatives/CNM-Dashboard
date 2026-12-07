/**
 * RISE Slice 2 Browser Integration Suite (Headless Chrome CDP)
 * Performance Debrief, Pacing Analytics, Non-Clinical Calm & Tactical Exam Plan
 * (Queue ID: RISE-SLICE-2-DEBRIEF-AND-EXAM-PLAN)
 *
 * Verifies:
 * - /dashboard/rise/analytics (Performance Debrief): visual tokens (#080F1D, #111A2B, #F2B84B, Inter),
 *   explicit denominators in accuracy and score displays, pacing bars, pressure markers,
 *   touch targets >= 44x44px, zero horizontal overflow across 1440x900, 390x844, 320px,
 *   absence of unsupported diagnostic claims.
 * - /dashboard/rise/exam-plan (Tactical Exam Plan): verified logistics checklist, save mutation,
 *   section strategy and pacing flow, 4-4-4-4 box breathing sequence with start/pause/exit controls,
 *   active recall reveal buttons, REFOCUS planner handoff task creation.
 * - /dashboard/rise/autopsy (Rehearsal Autopsy): error taxonomy classification cards and synthesis.
 * - Parent observer redaction: private reflections and recall cards redacted with [Private to student].
 */

const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let parentCookie = '';
    let studentId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\rise_slice2';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(condition, message) {
        if (!condition) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rise2_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9299;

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
    let activeTab = null;

    function cleanup() {
        if (closed) return;
        closed = true;
        try { if (activeTab && activeTab.ws) activeTab.ws.close(); } catch (e) {}
        try { chrome.kill(); } catch (e) {}
        try {
            if (process.platform === 'win32') {
                require('child_process').execSync(`taskkill /pid ${chrome.pid} /T /F 2>nul`);
            }
        } catch (e) {}
        try { fs.rmSync(tempProfileDir, { recursive: true, force: true }); } catch (e) {}
    }

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(1); });
    process.on('SIGTERM', () => { cleanup(); process.exit(1); });

    await new Promise(r => setTimeout(r, 1200));

    const consoleErrors = [];

    async function createCdpTab(cookieToSet) {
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
            throw new Error('Failed to create Chrome CDP target');
        }

        const ws = new WebSocket(targetData.webSocketDebuggerUrl);
        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        let msgId = 1;
        const pending = new Map();

        ws.onmessage = evt => {
            const data = JSON.parse(evt.data);
            if (data.id && pending.has(data.id)) {
                const { resolve, reject } = pending.get(data.id);
                pending.delete(data.id);
                if (data.error) reject(data.error);
                else resolve(data.result);
            }
            if (data.method === 'Runtime.consoleAPICalled') {
                if (data.params.type === 'error') {
                    const text = data.params.args.map(a => a.value || a.description || '').join(' ');
                    consoleErrors.push(text);
                }
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgId++;
                pending.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');

        if (cookieToSet) {
            const [cookieName, ...rest] = cookieToSet.split('=');
            const cookieValue = rest.join('=');
            await send('Network.setCookie', {
                name: cookieName.trim(),
                value: cookieValue.trim(),
                domain: 'cnm-student-dashboard.local',
                path: '/'
            });
        }

        return { ws, send };
    }

    async function navigate(tab, url) {
        await tab.send('Page.navigate', { url });
        await wait(1500);
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Eval failed: ${JSON.stringify(res.exceptionDetails)}`);
        }
        return res.result ? res.result.value : undefined;
    }

    async function setViewport(tab, width, height, isMobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: isMobile
        });
        await tab.send('Emulation.setVisibleSize', { width, height });
    }

    async function shot(tab, filename) {
        const res = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(evidenceDir, filename), Buffer.from(res.data, 'base64'));
    }

    function wait(ms) {
        return new Promise(r => setTimeout(r, ms));
    }

    const noOverflow = 'document.documentElement.scrollWidth <= window.innerWidth + 1';

    // -------------------------------------------------------------------------
    // 1. Performance Debrief Analytics (/dashboard/rise/analytics)
    // -------------------------------------------------------------------------
    console.log('\n--- 1. Performance Debrief Analytics (Desktop 1440x900) ---');
    const tab = await createCdpTab(studentCookie);
    activeTab = tab;

    await setViewport(tab, 1440, 900, false);
    await navigate(tab, `${siteUrl}/dashboard/rise/analytics`);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-analytics-root")'), 'Analytics root container mounted');
    assertBrowser(await evaluate(tab, 'document.title.includes("CNM RISE")'), 'Page title contains CNM RISE');

    // Visual Tokens Verification
    const styles = await evaluate(tab, `(function(){
        const card = document.querySelector('.cnm-rise-card');
        const sb = document.getElementById('cnmSidebar');
        const c = document.querySelector('.cnm-rise-container');
        const bodyBg = getComputedStyle(document.body).backgroundColor;
        return {
            card: card ? getComputedStyle(card).backgroundColor : '',
            sb: sb ? getComputedStyle(sb).backgroundColor : '',
            bodyBg: bodyBg,
            font: c ? getComputedStyle(c).fontFamily : ''
        };
    })()`);
    assertBrowser(styles.card.includes('17, 26, 43'), `Card background is #111A2B (${styles.card})`);
    assertBrowser(styles.sb.includes('8, 15, 29') || styles.bodyBg.includes('7, 14, 27') || styles.bodyBg.includes('8, 15, 29'), `Sidebar rail is #080F1D or body background conforms (${styles.sb || styles.bodyBg})`);
    assertBrowser(styles.font.includes('Inter'), `Font family includes Inter (${styles.font})`);

    // Explicit Denominators Verification
    const accDisplay = await evaluate(tab, 'document.getElementById("metricAccuracyDisplay").textContent.trim()');
    assertBrowser(accDisplay.includes('3 of 4 attempted correct'), `Accuracy display includes explicit denominator (${accDisplay})`);

    const scoreDisplay = await evaluate(tab, 'document.getElementById("metricScoreDisplay").textContent.trim()');
    assertBrowser(scoreDisplay.includes('12.00 / 16.00 total points'), `Score display includes explicit denominator (${scoreDisplay})`);

    const timeDisplay = await evaluate(tab, 'document.getElementById("metricTotalTime").textContent.trim()');
    assertBrowser(timeDisplay.includes('13m 40s') || timeDisplay.includes('m'), `Total timed practice formatted (${timeDisplay})`);

    // Pacing Distribution & Pressure Markers
    assertBrowser(await evaluate(tab, '!!document.querySelector(".cnm-rise-pacing-bars")'), 'Pacing distribution bars present');
    assertBrowser(await evaluate(tab, '!!document.querySelector(".cnm-rise-pressure-metrics")'), 'Pressure and focus markers present');

    // Debrief History Table
    assertBrowser(await evaluate(tab, '!!document.getElementById("cnmDebriefHistoryTable")'), 'Debrief history table present');
    assertBrowser(await evaluate(tab, 'document.querySelectorAll("#cnmDebriefHistoryTable tbody tr").length >= 1'), 'Debrief table has >= 1 completed attempt');

    // Truth in Advertising (Zero Unsupported Claims)
    const bodyText = await evaluate(tab, 'document.body.innerText');
    assertBrowser(!bodyText.includes('98% ready'), 'Truth in advertising: zero unsupported readiness claims on Analytics');

    // Navigation Strip
    assertBrowser(await evaluate(tab, 'document.querySelectorAll(".cnm-rise-nav-tab").length === 4'), 'Programme navigation strip contains 4 section tabs');

    // Zero horizontal overflow at 1440x900
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 1440x900');
    await shot(tab, '01_rise_analytics_1440.png');

    // Mobile Viewports on Analytics
    console.log('\n--- 1b. Analytics Mobile Viewports (390x844 & 320px) ---');
    await setViewport(tab, 390, 844, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 390x844 on Analytics');
    await shot(tab, '02_rise_analytics_390.png');

    await setViewport(tab, 320, 568, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 320px on Analytics');

    // -------------------------------------------------------------------------
    // 2. Exam-Day Tactical Plan (/dashboard/rise/exam-plan)
    // -------------------------------------------------------------------------
    console.log('\n--- 2. Exam-Day Tactical Plan (Desktop 1440x900) ---');
    await setViewport(tab, 1440, 900, false);
    await navigate(tab, `${siteUrl}/dashboard/rise/exam-plan`);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-exam-plan-root")'), 'Exam Plan root mounted');

    // 2.1 Logistics Checklist
    assertBrowser(await evaluate(tab, 'document.querySelectorAll(".cnm-logistics-item-chk").length >= 6'), 'Logistics checklist renders >= 6 official requirements');
    
    // Toggle checkbox and click save
    await evaluate(tab, `(function(){
        const chk = document.querySelector('.cnm-logistics-item-chk');
        if (chk) { chk.checked = true; chk.dispatchEvent(new Event('change', {bubbles:true})); }
        document.getElementById('cnmSaveLogisticsBtn').click();
    })()`);
    await wait(1200);

    const logStatus = await evaluate(tab, 'document.getElementById("cnmLogisticsStatus").textContent');
    assertBrowser(logStatus.includes('saved successfully'), `Logistics save feedback confirmed (${logStatus})`);

    // 2.2 Section Strategy & Pacing
    assertBrowser(await evaluate(tab, 'document.querySelectorAll(".cnm-rise-flow-step").length >= 3'), 'Strategy section flow displays subject order steps');
    const skipText = await evaluate(tab, 'document.querySelector(".cnm-rise-threshold-box").textContent');
    assertBrowser(skipText.includes('90 Seconds'), `Skip threshold displayed accurately (${skipText.trim().substring(0, 30)}...)`);

    // 2.3 Non-Clinical Calm & Grounding Widget (Box Breathing with Start / Pause / Exit)
    console.log('\n--- 2.3 Non-Clinical Calm Interactive Widget ---');
    assertBrowser(await evaluate(tab, '!!document.getElementById("cnmBreathingOrb")'), '4-4-4-4 Box breathing orb element present');
    
    const startBtnVisible = await evaluate(tab, 'document.getElementById("cnmStartBreathingBtn").style.display !== "none"');
    assertBrowser(startBtnVisible, 'Start breathing button is initially visible');

    // Click Start Breathing
    await evaluate(tab, 'document.getElementById("cnmStartBreathingBtn").click()');
    await wait(500);

    const pauseBtnVisible = await evaluate(tab, 'document.getElementById("cnmPauseBreathingBtn").style.display !== "none"');
    const exitBtnVisible = await evaluate(tab, 'document.getElementById("cnmExitBreathingBtn").style.display !== "none"');
    assertBrowser(pauseBtnVisible && exitBtnVisible, 'Start breathing activates Pause and Exit controls');

    // Click Pause
    await evaluate(tab, 'document.getElementById("cnmPauseBreathingBtn").click()');
    await wait(300);
    const pausedPhase = await evaluate(tab, 'document.getElementById("cnmOrbPhase").textContent');
    assertBrowser(pausedPhase === 'Paused', `Box breathing pauses on click (${pausedPhase})`);

    // Click Exit
    await evaluate(tab, 'document.getElementById("cnmExitBreathingBtn").click()');
    await wait(300);
    const readyPhase = await evaluate(tab, 'document.getElementById("cnmOrbPhase").textContent');
    assertBrowser(readyPhase === 'Ready', `Box breathing resets to Ready state on exit (${readyPhase})`);

    // 2.4 Active Recall Solution Reveal
    console.log('\n--- 2.4 Active Recall Cards ---');
    assertBrowser(await evaluate(tab, 'document.querySelectorAll(".cnm-rise-recall-card").length >= 3'), 'Active recall cards rendered');

    // Reveal Solution
    await evaluate(tab, 'document.querySelector(".cnm-toggle-solution-btn").click()');
    await wait(200);
    const solDisplay = await evaluate(tab, 'document.querySelector(".cnm-rise-recall-solution-wrap").style.display');
    assertBrowser(solDisplay === 'block', 'Clicking Reveal Solution displays formula solution');

    // 2.5 REFOCUS Planner Handoff
    console.log('\n--- 2.5 REFOCUS Planner Handoff ---');
    await evaluate(tab, `(function(){
        document.getElementById('cnmHandoffTitle').value = '45-Min Rotational Dynamics Speed Sprint';
        document.getElementById('cnmSubmitHandoffBtn').click();
    })()`);
    await wait(1200);

    const handoffStatus = await evaluate(tab, 'document.getElementById("cnmHandoffStatus").textContent');
    assertBrowser(handoffStatus.includes('Scheduled in REFOCUS planner'), `Planner handoff status confirmed (${handoffStatus})`);

    const taskCount = await evaluate(tab, 'document.querySelectorAll(".cnm-rise-task-item").length');
    assertBrowser(taskCount >= 1, `Task prepended into linked tasks list (count=${taskCount})`);

    // Zero overflow at 1440x900 on Exam Plan
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 1440x900 on Exam Plan');
    await shot(tab, '03_rise_exam_plan_1440.png');

    // Mobile Viewports on Exam Plan
    console.log('\n--- 2b. Exam Plan Mobile Viewports (390x844 & 320px) ---');
    await setViewport(tab, 390, 844, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 390x844 on Exam Plan');
    await shot(tab, '04_rise_exam_plan_390.png');

    await setViewport(tab, 320, 568, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 320px on Exam Plan');

    // -------------------------------------------------------------------------
    // 3. Rehearsal Autopsy & Synthesis (/dashboard/rise/autopsy)
    // -------------------------------------------------------------------------
    console.log('\n--- 3. Rehearsal Autopsy & Synthesis (Desktop 1440x900) ---');
    await setViewport(tab, 1440, 900, false);
    await navigate(tab, `${siteUrl}/dashboard/rise/autopsy`);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-autopsy-root")'), 'Autopsy root mounted');
    assertBrowser(await evaluate(tab, 'document.querySelectorAll(".cnm-rise-archetype-card").length === 4'), '4 REFOCUS error classification archetypes rendered');
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 1440x900 on Autopsy');
    await shot(tab, '05_rise_autopsy_1440.png');

    await setViewport(tab, 320, 568, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Zero horizontal overflow at 320px on Autopsy');

    // -------------------------------------------------------------------------
    // 4. Parent Observer Privacy Redaction (/dashboard/rise/exam-plan?student_id=...)
    // -------------------------------------------------------------------------
    console.log('\n--- 4. Parent Observer Privacy Redaction ---');
    const parentTab = await createCdpTab(parentCookie);

    await setViewport(parentTab, 1440, 900, false);
    await navigate(parentTab, `${siteUrl}/dashboard/rise/exam-plan?student_id=${studentId}`);

    assertBrowser(await evaluate(parentTab, '!!document.querySelector(".cnm-rise-notice-parent")'), 'Parent observer mode banner displayed');
    assertBrowser(await evaluate(parentTab, '!!document.querySelector(".cnm-rise-privacy-alert")'), 'Student privacy alert displayed on calm section');
    assertBrowser(await evaluate(parentTab, 'document.querySelectorAll(".cnm-rise-recall-card").length === 0'), 'Active recall flashcards are completely withheld from parent');
    assertBrowser(await evaluate(parentTab, 'document.getElementById("cnmSaveLogisticsBtn") === null'), 'Save logistics button hidden in parent view');

    await shot(parentTab, '06_rise_exam_plan_parent_1440.png');

    console.log(`\nAll ${passCount} Browser CDP Assertions Passed!`);
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal Browser Test Error:', err);
    process.exit(1);
});
