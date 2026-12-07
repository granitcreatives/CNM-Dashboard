const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let studentId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\rewire_slice6';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rw6_cdp_'));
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

    // Create CDP tab using built-in global WebSocket and /json/new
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
            const cName = eqIdx > 0 ? cookieToSet.substring(0, eqIdx).trim() : cookieToSet;
            const cVal = eqIdx > 0 ? cookieToSet.substring(eqIdx + 1).trim() : '';
            await send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, targetId: targetData.id };
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: mobile || width < 768
        });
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
        const res = await tab.send('Runtime.evaluate', {
            expression,
            awaitPromise: true,
            returnByValue: true
        });
        if (res.exceptionDetails) {
            console.error('Evaluate Exception:', res.exceptionDetails);
        }
        return res.result ? res.result.value : undefined;
    }

    async function captureScreenshot(tab, filepath) {
        const res = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(filepath, Buffer.from(res.data, 'base64'));
    }

    const tab = await createCdpTab(studentCookie);
    activeTab = tab;

    // -------------------------------------------------------------------------
    // 1. Mindset Workspace Desktop (1440x900)
    // -------------------------------------------------------------------------
    console.log('\n--- 1. Mindset Workspace Desktop (1440x900) ---');
    await setViewport(tab, 1440, 900);
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire`);

    const hasRoot = await evaluate(tab, '!!document.getElementById("cnm-rewire-workspace-root")');
    assertBrowser(hasRoot, 'Workspace root element #cnm-rewire-workspace-root present');

    const hasPrivacyPill = await evaluate(tab, 'document.body.innerText.includes("[Private to student]")');
    assertBrowser(hasPrivacyPill, 'Strict privacy notice [Private to student] present on page');

    const hasHero = await evaluate(tab, '!!document.querySelector(".cnm-rewire-hero h1")');
    assertBrowser(hasHero, 'Hero title present on workspace');

    // Single active sidebar item check
    const activeNavCount = await evaluate(tab, 'document.querySelectorAll("#cnmSidebar .cnm-nav-item.active").length');
    assertBrowser(activeNavCount === 1, `Single active sidebar nav item (actual: ${activeNavCount})`);

    // Computed theme styles checks
    const computedStyles = await evaluate(tab, `
        (function() {
            const card = document.querySelector('.cnm-rewire-card') || document.querySelector('.cnm-rewire-hero');
            const sidebar = document.getElementById('cnmSidebar');
            const primaryBtn = document.querySelector('.cnm-rewire-btn-primary') || document.getElementById('btn-save-mvd');
            const container = document.querySelector('.cnm-rewire-container') || document.body;

            return {
                cardBg: card ? window.getComputedStyle(card).backgroundColor : '',
                sidebarBg: sidebar ? window.getComputedStyle(sidebar).backgroundColor : '',
                btnBg: primaryBtn ? window.getComputedStyle(primaryBtn).backgroundColor : '',
                fontFamily: container ? window.getComputedStyle(container).fontFamily : ''
            };
        })()
    `);

    assertBrowser(
        computedStyles.cardBg.includes('17, 26, 43') || computedStyles.cardBg.includes('rgb(17, 26, 43)'),
        `Computed card background matches #111A2B (actual: ${computedStyles.cardBg})`
    );
    assertBrowser(
        computedStyles.sidebarBg.includes('8, 15, 29') || computedStyles.sidebarBg.includes('rgb(8, 15, 29)'),
        `Computed sidebar rail background matches #080F1D (actual: ${computedStyles.sidebarBg})`
    );
    assertBrowser(
        computedStyles.btnBg.includes('242, 184, 75') || computedStyles.btnBg.includes('rgb(242, 184, 75)'),
        `Computed primary button background matches #F2B84B (actual: ${computedStyles.btnBg})`
    );
    assertBrowser(
        computedStyles.fontFamily.includes('Inter'),
        `Computed font family uses Inter (actual: ${computedStyles.fontFamily})`
    );

    // Overflow check
    const overflowDesktop = await evaluate(tab, 'document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    assertBrowser(overflowDesktop, 'Desktop (1440px) zero horizontal scroll verified');

    // Tab switching test: Inner Study Script
    await evaluate(tab, 'document.getElementById("tab-script").click()');
    await new Promise(r => setTimeout(r, 300));
    const scriptVisible = await evaluate(tab, 'document.getElementById("section-script").style.display !== "none"');
    assertBrowser(scriptVisible, 'Switched to Inner Study Script section');

    // Hinglish toggle test
    await evaluate(tab, 'document.getElementById("btn-script-lang-hinglish").click()');
    await new Promise(r => setTimeout(r, 300));
    const hinglishActive = await evaluate(tab, 'document.getElementById("script-cat1-title").textContent.includes("Bachpan")');
    assertBrowser(hinglishActive, 'Hinglish prompt toggle updates category titles to Hinglish');

    // English toggle test
    await evaluate(tab, 'document.getElementById("btn-script-lang-en").click()');
    await new Promise(r => setTimeout(r, 300));
    const enActive = await evaluate(tab, 'document.getElementById("script-cat1-title").textContent.includes("Childhood")');
    assertBrowser(enActive, 'English prompt toggle updates category titles to English');

    // Switch to Self-Definition
    await evaluate(tab, 'document.getElementById("tab-identity").click()');
    await new Promise(r => setTimeout(r, 300));
    const identityVisible = await evaluate(tab, 'document.getElementById("section-identity").style.display !== "none"');
    assertBrowser(identityVisible, 'Switched to Self-Definition Statement section');

    // Switch back to MVD
    await evaluate(tab, 'document.getElementById("tab-mvd").click()');
    await new Promise(r => setTimeout(r, 300));
    const mvdVisible = await evaluate(tab, 'document.getElementById("section-mvd").style.display !== "none"');
    assertBrowser(mvdVisible, 'Switched back to Minimum Viable Day (MVD) section');

    // Real Form Save in Browser: Save MVD
    await evaluate(tab, `
        (function() {
            const ta = document.getElementById('mvd-notes');
            if (ta) {
                ta.value = 'Browser real save MVD persistence test';
                ta.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const btn = document.getElementById('btn-save-mvd');
            if (btn) btn.click();
        })()
    `);
    await new Promise(r => setTimeout(r, 1200));
    const toastPresent = await evaluate(tab, 'document.body.innerText.includes("Minimum Viable Day settings saved")');
    assertBrowser(toastPresent, 'MVD save confirmed via UI toast confirmation');

    // Reload page to verify saved data loaded from DB
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire`);
    const persistedNote = await evaluate(tab, 'document.getElementById("mvd-notes") ? document.getElementById("mvd-notes").value : ""');
    assertBrowser(persistedNote.includes('Browser real save MVD persistence test'), 'Persisted MVD note correctly loaded on reload');

    // LocalStorage dirty draft recovery test
    await evaluate(tab, `
        (function() {
            const ta = document.getElementById('mvd-notes');
            if (ta) {
                ta.value = 'Auto-recovered dirty test draft content';
                ta.dispatchEvent(new Event('input', { bubbles: true }));
            }
        })()
    `);
    await new Promise(r => setTimeout(r, 300));

    // Reload page to verify draft recovery
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire`);
    const recoveredNote = await evaluate(tab, 'document.getElementById("mvd-notes") ? document.getElementById("mvd-notes").value : ""');
    assertBrowser(recoveredNote.includes('Auto-recovered dirty test draft content'), 'LocalStorage draft recovery on reload verified');

    await captureScreenshot(tab, path.join(evidenceDir, '01_rewire_workspace_desktop_1440.png'));
    console.log('  [SCREENSHOT] Saved 01_rewire_workspace_desktop_1440.png');

    // -------------------------------------------------------------------------
    // 2. Mindset Workspace Mobile (390x844)
    // -------------------------------------------------------------------------
    console.log('\n--- 2. Mindset Workspace Mobile (390x844) ---');
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 400));

    const overflowMobile = await evaluate(tab, 'document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    assertBrowser(overflowMobile, 'Mobile (390px) zero horizontal scroll verified');

    // Check touch target height on save button
    const btnHeight = await evaluate(tab, 'document.getElementById("btn-save-mvd").offsetHeight');
    assertBrowser(btnHeight >= 44, `MVD save button touch target >= 44px (actual: ${btnHeight}px)`);

    // Check touch target on MVD active checkbox label
    const checkLabelHeight = await evaluate(tab, 'document.getElementById("mvd-toggle-active").parentElement.offsetHeight');
    assertBrowser(checkLabelHeight >= 44, `MVD active checkbox label touch target >= 44px (actual: ${checkLabelHeight}px)`);

    // Test mobile drawer Escape key handling
    await evaluate(tab, `
        (function() {
            const sidebar = document.getElementById('cnmSidebar');
            if (sidebar) sidebar.classList.add('active');
            document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        })()
    `);
    await new Promise(r => setTimeout(r, 200));
    const sidebarClosed = await evaluate(tab, '!(document.getElementById("cnmSidebar") && document.getElementById("cnmSidebar").classList.contains("active"))');
    assertBrowser(sidebarClosed, 'Mobile drawer Escape key dismissal verified');

    await captureScreenshot(tab, path.join(evidenceDir, '02_rewire_workspace_mobile_390.png'));
    console.log('  [SCREENSHOT] Saved 02_rewire_workspace_mobile_390.png');

    // -------------------------------------------------------------------------
    // 3. Mindset Workspace Narrow Mobile (320px)
    // -------------------------------------------------------------------------
    console.log('\n--- 3. Mindset Workspace Narrow Mobile (320px) ---');
    await setViewport(tab, 320, 568, true);
    await new Promise(r => setTimeout(r, 400));

    const overflow320 = await evaluate(tab, 'document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    assertBrowser(overflow320, 'Narrow Mobile (320px) zero horizontal scroll verified');

    await captureScreenshot(tab, path.join(evidenceDir, '03_rewire_workspace_narrow_320.png'));
    console.log('  [SCREENSHOT] Saved 03_rewire_workspace_narrow_320.png');

    // -------------------------------------------------------------------------
    // 4. Mindset Logs Desktop (1440x900)
    // -------------------------------------------------------------------------
    console.log('\n--- 4. Mindset Logs Desktop (1440x900) ---');
    await setViewport(tab, 1440, 900);
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/logs`);

    const hasLogsRoot = await evaluate(tab, '!!document.getElementById("cnm-rewire-logs-root")');
    assertBrowser(hasLogsRoot, 'Logs root element #cnm-rewire-logs-root present');

    const logsActiveNavCount = await evaluate(tab, 'document.querySelectorAll("#cnmSidebar .cnm-nav-item.active").length');
    assertBrowser(logsActiveNavCount === 1, `Single active sidebar nav item on logs (actual: ${logsActiveNavCount})`);

    const hasCriticSection = await evaluate(tab, '!!document.getElementById("section-critic")');
    assertBrowser(hasCriticSection, 'Inner Critic Log section present');

    // Switch to Learning Ledger
    await evaluate(tab, 'document.getElementById("tab-ledger").click()');
    await new Promise(r => setTimeout(r, 300));
    const ledgerVisible = await evaluate(tab, 'document.getElementById("section-ledger").style.display !== "none"');
    assertBrowser(ledgerVisible, 'Switched to Learning Ledger (Mistakes) section');

    // Switch to Daily Win Log
    await evaluate(tab, 'document.getElementById("tab-wins").click()');
    await new Promise(r => setTimeout(r, 300));
    const winsVisible = await evaluate(tab, 'document.getElementById("section-wins").style.display !== "none"');
    assertBrowser(winsVisible, 'Switched to Daily Win Log section');

    // Real Form Save in Browser: Submit Daily Win Entry
    await evaluate(tab, `
        (function() {
            const effort = document.getElementById('win-effort');
            const discipline = document.getElementById('win-discipline');
            const learning = document.getElementById('win-learning');
            const persistence = document.getElementById('win-persistence');
            if (effort) effort.value = 'Completed 4 deep work blocks without phone distractions';
            if (discipline) discipline.value = 'Started study session at 8 AM sharp';
            if (learning) learning.value = 'Mastered capacitor circuit problem solving';
            if (persistence) persistence.value = 'Kept working through difficult integration steps';
            const btn = document.getElementById('btn-submit-win');
            if (btn) btn.click();
        })()
    `);
    await new Promise(r => setTimeout(r, 1200));
    const winInDom = await evaluate(tab, 'document.body.innerText.includes("Completed 4 deep work blocks without phone distractions")');
    assertBrowser(winInDom, 'Daily Win entry successfully submitted and appended to DOM');

    await captureScreenshot(tab, path.join(evidenceDir, '04_rewire_logs_desktop_1440.png'));
    console.log('  [SCREENSHOT] Saved 04_rewire_logs_desktop_1440.png');

    // -------------------------------------------------------------------------
    // 5. Mindset Logs Mobile (390x844)
    // -------------------------------------------------------------------------
    console.log('\n--- 5. Mindset Logs Mobile (390x844) ---');
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 400));

    const overflowLogsMobile = await evaluate(tab, 'document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    assertBrowser(overflowLogsMobile, 'Logs Mobile (390px) zero horizontal scroll verified');

    await captureScreenshot(tab, path.join(evidenceDir, '05_rewire_logs_mobile_390.png'));
    console.log('  [SCREENSHOT] Saved 05_rewire_logs_mobile_390.png');

    // -------------------------------------------------------------------------
    // 6. Mindset Logs Narrow Mobile (320px)
    // -------------------------------------------------------------------------
    console.log('\n--- 6. Mindset Logs Narrow Mobile (320px) ---');
    await setViewport(tab, 320, 568, true);
    await new Promise(r => setTimeout(r, 400));

    const overflowLogs320 = await evaluate(tab, 'document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    assertBrowser(overflowLogs320, 'Logs Narrow Mobile (320px) zero horizontal scroll verified');

    await captureScreenshot(tab, path.join(evidenceDir, '06_rewire_logs_narrow_320.png'));
    console.log('  [SCREENSHOT] Saved 06_rewire_logs_narrow_320.png');

    // Zero console errors assertion
    assertBrowser(consoleErrors.length === 0, `Zero console errors during browser navigation (detected: ${consoleErrors.length})`);

    console.log(`\nAll ${passCount} browser assertions passed successfully!`);
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal Browser Test Error:', err);
    process.exit(1);
});
