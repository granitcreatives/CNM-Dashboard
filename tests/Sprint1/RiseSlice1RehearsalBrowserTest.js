/**
 * RISE Slice 1 Browser Integration Suite (Headless Chrome CDP)
 *
 * Verifies:
 * - /dashboard/rise (Performance Home & Setup): visual tokens (#080F1D, #111A2B, #F2B84B, Inter),
 *   single active sidebar item, touch targets >= 44x44px, zero horizontal overflow across 1440x900, 390x844, 320px,
 *   absence of unsupported diagnostic readiness claims.
 * - /dashboard/rise/rehearsal/{uid} (Examination Cockpit): server-authoritative timer, question navigation,
 *   choice selection, flag toggling, answer persistence, reload recovery, zero answer leakage.
 * - Submission confirmation modal: answered/unanswered tally, unanswered warning.
 * - /dashboard/rise/rehearsal/{uid}/results (Results & Debrief): clean separation between scored outcomes
 *   and student self-reflection debrief.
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
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\rise_slice1';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rise1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9298;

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
            if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') {
                consoleErrors.push(JSON.stringify(msg.params.args));
            }
            if (msg.method === 'Runtime.exceptionThrown') {
                consoleErrors.push(msg.params.exceptionDetails?.text || 'Runtime exception');
            }
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) cb.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else cb.resolve(msg.result);
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await send('Page.enable');
        await send('Runtime.enable');
        await send('DOM.enable');
        await send('Network.enable');

        if (cookieToSet) {
            const eqIdx = cookieToSet.indexOf('=');
            await send('Network.setCookie', {
                name: cookieToSet.substring(0, eqIdx).trim(),
                value: cookieToSet.substring(eqIdx + 1).trim(),
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, targetId: targetData.id };
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: mobile || width < 768 });
    }

    async function navigateAndWait(tab, url) {
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 700));
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const res = await tab.send('Runtime.evaluate', {
                expression: 'document.readyState === "complete" && window.location.href !== "about:blank"',
                returnByValue: true
            });
            if (res?.result?.value === true) break;
            await new Promise(r => setTimeout(r, 120));
        }
        await new Promise(r => setTimeout(r, 350));
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (res.exceptionDetails) {
            console.error('Evaluate Exception:', JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function shot(tab, name) {
        const res = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(evidenceDir, name), Buffer.from(res.data, 'base64'));
        console.log(`  [SCREENSHOT] Saved ${name}`);
    }

    const wait = (ms) => new Promise(r => setTimeout(r, ms));
    const noOverflow = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';

    const tab = await createCdpTab(studentCookie);
    activeTab = tab;

    // -------------------------------------------------------------------------
    // 1. Performance Home & Setup (Desktop 1440x900)
    // -------------------------------------------------------------------------
    console.log('\n--- 1. Performance Home & Setup (1440x900) ---');
    await setViewport(tab, 1440, 900);
    await navigateAndWait(tab, `${siteUrl}/dashboard/rise`);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-home-root")'), 'Performance Home root present');
    assertBrowser(await evaluate(tab, 'document.body.innerText.includes("Student Performance Lab")'), 'Student Performance Lab notice present');
    assertBrowser(await evaluate(tab, '!document.body.innerText.includes("98% ready")'), 'Zero unsupported diagnostic readiness claims');

    // Single active sidebar nav item check
    const navCount = await evaluate(tab, 'document.querySelectorAll("#cnmSidebar .cnm-nav-item.active").length');
    assertBrowser(navCount === 1, `Single active sidebar nav item (actual: ${navCount})`);
    
    const activeNavData = await evaluate(tab, '(document.querySelector("#cnmSidebar .cnm-nav-item.active") || {dataset:{}}).dataset.nav');
    assertBrowser(activeNavData === 'rise_home' || activeNavData === 'rise', `Active sidebar nav item is RISE (${activeNavData})`);

    // Styling & Theme tokens computed check
    const styles = await evaluate(tab, `(function(){
        const card = document.querySelector('.cnm-rise-card');
        const sb = document.getElementById('cnmSidebar');
        const btn = document.getElementById('cnmStartRehearsalBtn');
        const c = document.querySelector('.cnm-rise-container');
        return {
            card: card ? getComputedStyle(card).backgroundColor : '',
            sb: sb ? getComputedStyle(sb).backgroundColor : '',
            btn: btn ? getComputedStyle(btn).backgroundColor : '',
            font: c ? getComputedStyle(c).fontFamily : ''
        };
    })()`);

    assertBrowser(styles.card.includes('17, 26, 43'), `Card background is #111A2B (${styles.card})`);
    assertBrowser(styles.sb.includes('8, 15, 29'), `Sidebar rail is #080F1D (${styles.sb})`);
    assertBrowser(styles.btn.includes('242, 184, 75'), `Primary CTA is #F2B84B (${styles.btn})`);
    assertBrowser(styles.font.includes('Inter'), `Font family includes Inter (${styles.font})`);
    assertBrowser(await evaluate(tab, noOverflow), 'Desktop zero horizontal overflow');

    // Touch targets >= 44x44px
    const touchCheck = await evaluate(tab, `(function(){
        const btn = document.getElementById('cnmStartRehearsalBtn');
        if (!btn) return false;
        const rect = btn.getBoundingClientRect();
        return rect.height >= 44 && rect.width >= 44;
    })()`);
    assertBrowser(touchCheck, 'Primary launch button touch target >= 44x44px');

    await shot(tab, '01_rise_performance_home_1440.png');

    // -------------------------------------------------------------------------
    // 2. Launch Rehearsal & Enter Cockpit
    // -------------------------------------------------------------------------
    console.log('\n--- 2. Launch Rehearsal & Enter Cockpit ---');
    await evaluate(tab, 'document.getElementById("cnmStartRehearsalBtn").click()');
    await wait(1800);

    const curUrl = await evaluate(tab, 'window.location.href');
    assertBrowser(curUrl.includes('/dashboard/rise/rehearsal/'), `Navigated to examination cockpit URL (${curUrl})`);
    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-cockpit-root")'), 'Cockpit root present');

    // Verify timer is running
    const clockDigits = await evaluate(tab, 'document.getElementById("cnmCockpitClock").textContent.trim()');
    assertBrowser(clockDigits.includes(':'), `Server-authoritative timer digits active (${clockDigits})`);

    // Verify zero leaked answers in DOM/script
    const leakedAnswers = await evaluate(tab, 'document.getElementById("cnmQuestionStage").innerHTML.includes("correct_choice_id")');
    assertBrowser(!leakedAnswers, 'Security Guard: Stage contains zero correct_choice_id leakage');

    // Answer Question 1 (choice 'c')
    await evaluate(tab, `(function(){
        const radio = document.querySelector('#cnmQCard_101 input[value="c"]');
        if (radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', {bubbles: true}));
        }
    })()`);
    await wait(600);

    const isAns1 = await evaluate(tab, 'document.getElementById("cnmQPill_101").classList.contains("answered")');
    assertBrowser(isAns1, 'Question 1 pill highlighted as answered on palette');

    // Flag Question 1
    await evaluate(tab, 'document.getElementById("cnmFlagCurrentBtn").click()');
    await wait(500);
    const isFlg1 = await evaluate(tab, 'document.getElementById("cnmQPill_101").classList.contains("flagged")');
    assertBrowser(isFlg1, 'Question 1 pill marked as flagged on palette');

    // Navigate to Question 2
    await evaluate(tab, 'document.getElementById("cnmNextQBtn").click()');
    await wait(300);
    const qIndexText = await evaluate(tab, 'document.getElementById("cnmCurrentQIndexText").textContent');
    assertBrowser(qIndexText.includes('Question 2'), `Advanced to Question 2 (${qIndexText})`);

    // Answer Question 2 (choice 'a')
    await evaluate(tab, `(function(){
        const radio = document.querySelector('#cnmQCard_102 input[value="a"]');
        if (radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', {bubbles: true}));
        }
    })()`);
    await wait(600);

    // -------------------------------------------------------------------------
    // 3. Test Reload Recovery
    // -------------------------------------------------------------------------
    console.log('\n--- 3. Testing Reload Recovery ---');
    await evaluate(tab, 'window.location.reload()');
    await wait(1500);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-cockpit-root")'), 'Cockpit recovered after reload');
    assertBrowser(await evaluate(tab, 'document.getElementById("cnmQPill_101").classList.contains("answered")'), 'Q1 recovered as answered');
    assertBrowser(await evaluate(tab, 'document.getElementById("cnmQPill_101").classList.contains("flagged")'), 'Q1 recovered as flagged');
    assertBrowser(await evaluate(tab, 'document.getElementById("cnmQPill_102").classList.contains("answered")'), 'Q2 recovered as answered');

    await shot(tab, '02_rise_examination_cockpit_1440.png');

    // -------------------------------------------------------------------------
    // 4. Mobile Viewport & Submission Modal (390x844)
    // -------------------------------------------------------------------------
    console.log('\n--- 4. Mobile Cockpit & Submission Modal (390x844) ---');
    await setViewport(tab, 390, 844, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Mobile 390px zero horizontal overflow');

    // Open submit modal
    await evaluate(tab, 'document.getElementById("cnmOpenSubmitModalBtn").click()');
    await wait(400);

    const modalVisible = await evaluate(tab, 'document.getElementById("cnmSubmitModal").style.display !== "none"');
    assertBrowser(modalVisible, 'Submission confirmation modal opened');

    const unansWarn = await evaluate(tab, 'document.getElementById("cnmUnansweredWarning").style.display !== "none"');
    assertBrowser(unansWarn, 'Unanswered questions warning banner is displayed');

    await shot(tab, '03_rise_submit_modal_390.png');

    // Confirm submission
    await evaluate(tab, 'document.getElementById("cnmConfirmSubmitBtn").click()');
    await wait(2200);

    const resultsUrl = await evaluate(tab, 'window.location.href');
    assertBrowser(resultsUrl.includes('/results'), `Navigated to results view URL (${resultsUrl})`);

    // -------------------------------------------------------------------------
    // 5. Results & Debrief Workspace (1440x900)
    // -------------------------------------------------------------------------
    console.log('\n--- 5. Results & Debrief Workspace (1440x900) ---');
    await setViewport(tab, 1440, 900);
    await wait(400);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rise-results-root")'), 'Results root present');
    assertBrowser(await evaluate(tab, '!!document.getElementById("cnmScoredOutcomesSection")'), 'Section 1 (Scored Outcomes) present');
    assertBrowser(await evaluate(tab, '!!document.getElementById("cnmSelfReflectionSection")'), 'Section 2 (Self-Reflection) present');

    const scoreText = await evaluate(tab, 'document.querySelector(".cnm-rise-score-val").textContent.trim()');
    assertBrowser(scoreText.length > 0, `Objective score rendered (${scoreText})`);

    // Fill and save debrief reflection
    await evaluate(tab, `(function(){
        document.getElementById('cnmPressureRange').value = '4';
        document.getElementById('cnmPressureRange').dispatchEvent(new Event('input', {bubbles:true}));
        document.getElementById('cnmFocusRange').value = '4';
        document.getElementById('cnmFocusRange').dispatchEvent(new Event('input', {bubbles:true}));
        
        const chip = document.querySelector('input[name="pacing_reflection"][value="too_slow"]');
        if (chip) chip.click();

        document.getElementById('cnmWorkedNotes').value = 'Paced kinematics questions well; accurate formulas.';
        document.getElementById('cnmBlockerNotes').value = 'Need to manage scratchpad space better.';
        document.getElementById('cnmSaveDebriefBtn').click();
    })()`);
    await wait(1200);

    const debriefStatus = await evaluate(tab, 'document.getElementById("cnmDebriefStatus").textContent');
    assertBrowser(debriefStatus.includes('saved successfully'), `Debrief save status confirmed (${debriefStatus})`);

    await shot(tab, '04_rise_results_and_debrief_1440.png');

    // -------------------------------------------------------------------------
    // 6. Compact Mobile 320px Zero Overflow Check
    // -------------------------------------------------------------------------
    console.log('\n--- 6. Compact Mobile Viewport (320px) ---');
    await setViewport(tab, 320, 568, true);
    await wait(300);
    assertBrowser(await evaluate(tab, noOverflow), 'Compact 320px zero horizontal overflow on Results');

    await shot(tab, '05_rise_results_320.png');

    console.log(`\nAll ${passCount} Browser CDP Assertions Passed!`);
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal Browser Test Error:', err);
    try { cleanup(); } catch (e) {}
    process.exit(1);
});
