const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let parentCookie = '';
    let unentitledCookie = '';
    let lessonId = '';
    let evidenceDir = path.resolve(__dirname, '../../founder_evidence/reinforce_slice3');

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--unentitled-cookie') unentitledCookie = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    let passCount = 0;
    function assertBrowser(cond, message) {
        if (!cond) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rf3_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9298;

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
        console.error('FATAL: Slice 3 Browser test timed out after 180s');
        cleanup();
        process.exit(124);
    }, 180000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1500));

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
            throw new Error('Failed to create new CDP tab on port ' + cdpPort);
        }

        const ws = new WebSocket(targetData.webSocketDebuggerUrl);
        let idSeq = 1;
        const pending = new Map();
        const consoleErrors = [];

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id && pending.has(msg.id)) {
                const { resolve, reject } = pending.get(msg.id);
                pending.delete(msg.id);
                if (msg.error) reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else resolve(msg.result);
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = idSeq++;
                pending.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await send('Page.enable');
        await send('Runtime.enable');
        await send('DOM.enable');
        await send('Network.enable');

        if (cookieToSet) {
            const parts = cookieToSet.split(';')[0].split('=');
            if (parts.length >= 2) {
                const name = parts[0].trim();
                const value = parts.slice(1).join('=').trim();
                await send('Network.setCookie', {
                    name,
                    value,
                    domain: 'cnm-student-dashboard.local',
                    path: '/'
                });
            }
        }

        return {
            send,
            close: async () => {
                try { ws.close(); } catch (e) {}
            },
            navigate: async (url) => {
                await send('Page.navigate', { url });
                await new Promise(r => setTimeout(r, 2500));
            },
            setViewport: async (width, height) => {
                await send('Emulation.setDeviceMetricsOverride', {
                    width,
                    height,
                    deviceScaleFactor: 1,
                    mobile: width < 960
                });
                await new Promise(r => setTimeout(r, 300));
            },
            evalExpr: async (expr) => {
                const res = await send('Runtime.evaluate', {
                    expression: expr,
                    returnByValue: true,
                    awaitPromise: true
                });
                return res && res.result ? res.result.value : null;
            },
            screenshot: async (filepath) => {
                const res = await send('Page.captureScreenshot', { format: 'png' });
                fs.writeFileSync(filepath, Buffer.from(res.data, 'base64'));
            }
        };
    }

    try {
        console.log('\n====================================================================');
        console.log('  REINFORCE SLICE 3 (PROBLEM-SOLVING & DPP WORKSPACE) BROWSER TEST');
        console.log('====================================================================\n');

        const workspaceUrl = `${siteUrl}/dashboard/reinforce/workspace/${lessonId}?return_to=daily_missions`;

        // ---------------------------------------------------------------------
        // Phase 1: Entitled Student Desktop (1440x900)
        // ---------------------------------------------------------------------
        console.log('--- Phase 1: Desktop Viewport (1440x900) ---');
        let tab = await createCdpTab(studentCookie);
        await tab.setViewport(1440, 900);
        await tab.navigate(workspaceUrl);

        let exists = await tab.evalExpr('!!document.getElementById("cnmReinforceWorkspace")');
        assertBrowser(exists, 'Workspace container #cnmReinforceWorkspace rendered on Desktop');

        let titleText = await tab.evalExpr('document.querySelector(".cnm-workspace-title") ? document.querySelector(".cnm-workspace-title").innerText : ""');
        assertBrowser(titleText.length > 0, `Workspace title rendered: "${titleText}"`);

        let pedagogySection = await tab.evalExpr('!!document.getElementById("cnmPedagogySection")');
        assertBrowser(pedagogySection, 'Problem-solving protocol section #cnmPedagogySection is present');

        let diagramPresent = await tab.evalExpr('!!document.querySelector(".cnm-diagram-container svg")');
        assertBrowser(diagramPresent, 'Analytical trajectory SVG diagram rendered in left column');

        let stepsCount = await tab.evalExpr('document.querySelectorAll(".cnm-step-item").length');
        assertBrowser(stepsCount >= 3, `Walkthrough steps rendered (${stepsCount} steps)`);

        let trapsCount = await tab.evalExpr('document.querySelectorAll(".cnm-trap-item").length');
        assertBrowser(trapsCount >= 2, `Common examination pitfalls rendered (${trapsCount} traps)`);

        let altPresent = await tab.evalExpr('!!document.querySelector(".cnm-alt-box")');
        assertBrowser(altPresent, 'Alternative perspective section rendered');

        let checksPresent = await tab.evalExpr('!!document.querySelector(".cnm-checks-box")');
        assertBrowser(checksPresent, 'Final verification criteria rendered');

        let practiceSection = await tab.evalExpr('!!document.getElementById("cnmPracticeSection")');
        assertBrowser(practiceSection, 'DPP Practice solver section #cnmPracticeSection is present');

        let qCount = await tab.evalExpr('document.querySelectorAll(".cnm-question-block").length');
        assertBrowser(qCount >= 2, `Practice questions rendered in solver (${qCount} questions)`);

        let overflowDesktop = await tab.evalExpr('document.documentElement.scrollWidth <= window.innerWidth');
        assertBrowser(overflowDesktop, 'Zero horizontal scroll on Desktop (1440px)');

        await tab.screenshot(path.join(evidenceDir, '01_workspace_desktop_1440.png'));
        console.log('  [SAVED] 01_workspace_desktop_1440.png');

        // ---------------------------------------------------------------------
        // Phase 2: Mobile Viewport (390x844) & Compact Mobile (320px)
        // ---------------------------------------------------------------------
        console.log('\n--- Phase 2: Mobile Viewports (390x844 & 320px) ---');
        await tab.setViewport(390, 844);
        await new Promise(r => setTimeout(r, 400));

        let overflow390 = await tab.evalExpr('document.documentElement.scrollWidth <= window.innerWidth');
        assertBrowser(overflow390, 'Zero horizontal scroll on Mobile (390px)');

        let gridStacked390 = await tab.evalExpr(`
            window.getComputedStyle(document.querySelector('.cnm-workspace-grid')).gridTemplateColumns.indexOf(' ') === -1
        `);
        assertBrowser(gridStacked390, 'Workspace grid cleanly stacked vertically on Mobile (390px)');

        await tab.screenshot(path.join(evidenceDir, '02_workspace_mobile_390.png'));
        console.log('  [SAVED] 02_workspace_mobile_390.png');

        await tab.setViewport(320, 600);
        await new Promise(r => setTimeout(r, 400));

        let overflow320 = await tab.evalExpr('document.documentElement.scrollWidth <= window.innerWidth');
        assertBrowser(overflow320, 'Zero horizontal scroll on Compact Mobile (320px)');

        let touchTargets320 = await tab.evalExpr(`
            (() => {
                const btns = Array.from(document.querySelectorAll('.cnm-btn, .cnm-choice-option'));
                return btns.every(el => el.getBoundingClientRect().height >= 40);
            })()
        `);
        assertBrowser(touchTargets320, 'All interactive buttons and choice options maintain >=40px touch targets at 320px');

        await tab.screenshot(path.join(evidenceDir, '03_workspace_compact_mobile_320.png'));
        console.log('  [SAVED] 03_workspace_compact_mobile_320.png');

        // ---------------------------------------------------------------------
        // Phase 3: Interactive Practice & Progressive Hint / Solution Disclosures
        // ---------------------------------------------------------------------
        console.log('\n--- Phase 3: Interactive Practice & Disclosures ---');
        await tab.setViewport(1440, 900);
        await new Promise(r => setTimeout(r, 300));

        // 3a. Answer Q1
        await tab.evalExpr(`
            (() => {
                const firstChoice = document.querySelector('.cnm-question-block input[type="radio"]');
                if (firstChoice) {
                    firstChoice.checked = true;
                    firstChoice.dispatchEvent(new Event('change', { bubbles: true }));
                }
            })()
        `);
        await new Promise(r => setTimeout(r, 600));

        // 3b. Unlock Hint for Q1
        let hintBtnExists = await tab.evalExpr('!!document.querySelector("[data-action=\\"reveal-hint\\"]")');
        assertBrowser(hintBtnExists, 'Unlock hint button is present');

        await tab.evalExpr('document.querySelector("[data-action=\\"reveal-hint\\"]").click()');
        await new Promise(r => setTimeout(r, 1200));

        let hintVisible = await tab.evalExpr(`
            (() => {
                const hintEl = document.querySelector('.cnm-revealed-hint');
                return hintEl && !hintEl.classList.contains('cnm-hidden') && hintEl.innerText.length > 5;
            })()
        `);
        assertBrowser(hintVisible, 'Hint unveiled dynamically without page reload');

        let modeAfterHint = await tab.evalExpr(`
            document.querySelector('.cnm-question-block').getAttribute('data-engagement-mode')
        `);
        assertBrowser(modeAfterHint === 'assisted', `Question engagement mode updated to assisted (got: ${modeAfterHint})`);

        await tab.screenshot(path.join(evidenceDir, '04_workspace_hint_unlocked.png'));
        console.log('  [SAVED] 04_workspace_hint_unlocked.png');

        // 3c. View Worked Solution
        let solBtnExists = await tab.evalExpr('!!document.querySelector("[data-action=\\"reveal-solution\\"]")');
        assertBrowser(solBtnExists, 'View worked solution button is present');

        await tab.evalExpr('document.querySelector("[data-action=\\"reveal-solution\\"]").click()');
        await new Promise(r => setTimeout(r, 1200));

        let solVisible = await tab.evalExpr(`
            (() => {
                const solEl = document.querySelector('.cnm-revealed-solution');
                return solEl && !solEl.classList.contains('cnm-hidden') && solEl.innerText.length > 5;
            })()
        `);
        assertBrowser(solVisible, 'Worked solution exposed dynamically without page reload');

        let modeAfterSol = await tab.evalExpr(`
            document.querySelector('.cnm-question-block').getAttribute('data-engagement-mode')
        `);
        assertBrowser(modeAfterSol === 'solution_viewed', `Question engagement mode updated to solution_viewed (got: ${modeAfterSol})`);

        await tab.screenshot(path.join(evidenceDir, '05_workspace_solution_exposed.png'));
        console.log('  [SAVED] 05_workspace_solution_exposed.png');

        // 3d. Submit DPP Practice Set
        let submitBtnExists = await tab.evalExpr('!!document.getElementById("cnmBtnSubmitPractice")');
        assertBrowser(submitBtnExists, 'Submit practice button #cnmBtnSubmitPractice is present');

        await tab.evalExpr('document.getElementById("cnmBtnSubmitPractice").click()');
        await new Promise(r => setTimeout(r, 1800));

        let completedSummary = await tab.evalExpr('!!document.getElementById("cnmCompletedBar")');
        assertBrowser(completedSummary, 'Completion summary #cnmCompletedBar displayed after submission');

        let radiosDisabled = await tab.evalExpr(`
            (() => {
                const radios = Array.from(document.querySelectorAll('.cnm-question-block input[type="radio"]'));
                return radios.every(r => r.disabled);
            })()
        `);
        assertBrowser(radiosDisabled, 'All question radios permanently disabled after attempt submission');

        await tab.screenshot(path.join(evidenceDir, '06_workspace_submitted_results.png'));
        console.log('  [SAVED] 06_workspace_submitted_results.png');

        await tab.close();

        // ---------------------------------------------------------------------
        // Phase 4: Parent Observer Read-Only Mode
        // ---------------------------------------------------------------------
        console.log('\n--- Phase 4: Parent Observer Mode ---');
        let parentTab = await createCdpTab(parentCookie);
        await parentTab.setViewport(1440, 900);
        await parentTab.navigate(workspaceUrl);

        let parentNotice = await parentTab.evalExpr('!!document.getElementById("cnmParentNotice")');
        assertBrowser(parentNotice, 'Parent observer notice #cnmParentNotice is rendered');

        let parentInputsDisabled = await parentTab.evalExpr(`
            (() => {
                const inputs = Array.from(document.querySelectorAll('.cnm-practice-form input, .cnm-q-actions button'));
                return inputs.every(el => el.disabled);
            })()
        `);
        assertBrowser(parentInputsDisabled, 'All interactive submission and reveal controls disabled for parent observer');

        await parentTab.screenshot(path.join(evidenceDir, '07_workspace_parent_view.png'));
        console.log('  [SAVED] 07_workspace_parent_view.png');

        await parentTab.close();

        // ---------------------------------------------------------------------
        // Phase 5: Unentitled Student Gate
        // ---------------------------------------------------------------------
        console.log('\n--- Phase 5: Unentitled Student Gate ---');
        let unentTab = await createCdpTab(unentitledCookie);
        await unentTab.setViewport(1440, 900);
        await unentTab.navigate(workspaceUrl);

        let unentCard = await unentTab.evalExpr('!!document.getElementById("cnm-reinforce-unentitled-card")');
        assertBrowser(unentCard, 'Unentitled student receives honest #cnm-reinforce-unentitled-card without 500 error');

        await unentTab.screenshot(path.join(evidenceDir, '07_workspace_unentitled_gate.png'));
        console.log('  [SAVED] 07_workspace_unentitled_gate.png');

        await unentTab.close();

        console.log(`\n====================================================================`);
        console.log(`  REINFORCE SLICE 3 BROWSER TEST PASSED (${passCount} assertions)`);
        console.log(`====================================================================\n`);

        cleanup();
        process.exit(0);
    } catch (err) {
        console.error('Browser Test Error:', err);
        cleanup();
        process.exit(1);
    }
}

main();
