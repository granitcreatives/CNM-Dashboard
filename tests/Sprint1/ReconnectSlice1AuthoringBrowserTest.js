const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let adminCookie = '';
    let lessonId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\reconnect_slice1';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9295;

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
        if (closed) return;
        closed = true;
        try {
            if (process.platform === 'win32' && chrome.pid) {
                execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore' });
            } else {
                chrome.kill('SIGKILL');
            }
        } catch (e) {}
        try {
            fs.rmSync(tempProfileDir, { recursive: true, force: true });
        } catch (e) {}
    }

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(1); });
    process.on('SIGTERM', () => { cleanup(); process.exit(1); });

    // Wait for CDP readiness and acquire Page target via PUT /json/new
    let targetData = null;
    const deadline = Date.now() + 15000;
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
        throw new Error('Failed to acquire Chrome DevTools Protocol endpoint via /json/new.');
    }

    // Connect WebSocket via Node global WebSocket
    const ws = new WebSocket(targetData.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    });

    let msgId = 1;
    const pendingCallbacks = new Map();
    const consoleErrors = [];

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.method === 'Runtime.consoleAPICalled' && msg.params && msg.params.type === 'error') {
            const errStr = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
            consoleErrors.push(errStr);
        }
        if (msg.id && pendingCallbacks.has(msg.id)) {
            const { resolve, reject } = pendingCallbacks.get(msg.id);
            pendingCallbacks.delete(msg.id);
            if (msg.error) reject(new Error(JSON.stringify(msg.error)));
            else resolve(msg.result);
        }
    };

    function send(method, params = {}) {
        const id = msgId++;
        return new Promise((resolve, reject) => {
            pendingCallbacks.set(id, { resolve, reject });
            ws.send(JSON.stringify({ id, method, params }));
        });
    }

    // Enable domains
    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');

    // Parse cookie
    if (adminCookie) {
        const parts = adminCookie.split(';').map(p => p.trim());
        for (const p of parts) {
            const eqIdx = p.indexOf('=');
            if (eqIdx > 0) {
                const name = p.slice(0, eqIdx);
                const value = p.slice(eqIdx + 1);
                await send('Network.setCookie', {
                    name,
                    value,
                    domain: 'cnm-student-dashboard.local',
                    path: '/'
                });
            }
        }
    }

    async function evaluate(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Runtime Exception: ${JSON.stringify(res.exceptionDetails)}`);
        }
        return res.result ? res.result.value : undefined;
    }

    async function setViewport(width, height) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: width < 768
        });
        
    }

    async function captureScreenshot(filepath) {
        const res = await send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(filepath, Buffer.from(res.data, 'base64'));
    }

    async function navigateAndWait(url) {
        await send('Page.navigate', { url });
        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 200));
            try {
                const ready = await evaluate('document.readyState');
                if (ready === 'complete') {
                    const hasContainer = await evaluate('!!document.querySelector(".cnm-authoring-container")');
                    if (hasContainer) break;
                }
            } catch (e) {}
        }
    }

    try {
        console.log('--- 1. Desktop Viewport (1440x900) ---');
        await setViewport(1440, 900);
        const targetUrl = lessonId ? `${siteUrl}/admin/reconnect-authoring?lesson_id=${lessonId}` : `${siteUrl}/admin/reconnect-authoring`;
        await navigateAndWait(targetUrl);

        // Check header & title
        const headerTitle = await evaluate('document.querySelector(".cnm-authoring-header-left h1 span").innerText');
        assertBrowser(headerTitle.includes('RECONNECT Authoring'), 'Header title contains "RECONNECT Authoring"');

        // Check computed styles on Desktop (1440x900)
        const cardBg = await evaluate("getComputedStyle(document.querySelector('.cnm-auth-card')).backgroundColor");
        assertBrowser(cardBg === 'rgb(17, 26, 43)', `Card background is #111A2B (actual: ${cardBg})`);

        const sidebarBg = await evaluate("getComputedStyle(document.querySelector('.cnm-authoring-sidebar')).backgroundColor");
        assertBrowser(sidebarBg === 'rgb(8, 15, 29)', `Sidebar background is #080F1D (actual: ${sidebarBg})`);

        const btnBg = await evaluate("getComputedStyle(document.getElementById('btnPublishLesson')).backgroundColor");
        assertBrowser(btnBg === 'rgb(242, 184, 75)', `Publish button background is #F2B84B (actual: ${btnBg})`);

        const fontFamily = await evaluate("getComputedStyle(document.body).fontFamily");
        assertBrowser(fontFamily.includes('Inter'), `Font family includes Inter (actual: ${fontFamily})`);

        // Check Curriculum Tree
        const treeItemsCount = await evaluate('document.querySelectorAll(".cnm-auth-tree-lesson-item").length');
        assertBrowser(treeItemsCount > 0, `Curriculum tree renders ${treeItemsCount} lesson item(s)`);

        // Check Validation Gates (6 items)
        const gatesCount = await evaluate('document.querySelectorAll(".cnm-auth-gate-item").length');
        assertBrowser(gatesCount === 6, 'Publishing readiness checklist renders exactly 6 gates');

        // Check Tab navigation
        const tabsCount = await evaluate('document.querySelectorAll(".cnm-auth-tab-btn").length');
        assertBrowser(tabsCount === 7, 'Editor renders 7 authoring tabs (Core, Video, Visuals, Handbook, PEE, Checkpoint, Preview)');

        // Switch to Video tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'video\']").click()');
        const videoPaneVisible = await evaluate('document.getElementById("tabPane-video").style.display !== "none"');
        assertBrowser(videoPaneVisible, 'Clicking Tab 2 displays Video & Captions pane');

        // Switch to Visuals & Formulas tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'visuals\']").click()');
        const visualsPaneVisible = await evaluate('document.getElementById("tabPane-visuals").style.display !== "none"');
        assertBrowser(visualsPaneVisible, 'Clicking Tab 3 displays Visuals & Formulas pane');

        // Switch to Concept Handbook tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'handbook\']").click()');
        const handbookPaneVisible = await evaluate('document.getElementById("tabPane-handbook").style.display !== "none"');
        assertBrowser(handbookPaneVisible, 'Clicking Tab 4 displays Concept Handbook pane');

        // Switch to PEE tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'pee\']").click()');
        const peePaneVisible = await evaluate('document.getElementById("tabPane-pee").style.display !== "none"');
        assertBrowser(peePaneVisible, 'Clicking Tab 5 displays Predict-Explore-Explain pane');

        // Switch to Checkpoint tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'checkpoint\']").click()');
        const chkPaneVisible = await evaluate('document.getElementById("tabPane-checkpoint").style.display !== "none"');
        assertBrowser(chkPaneVisible, 'Clicking Tab 6 displays Concept Check pane');

        // Switch to Preview tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'preview\']").click()');
        await new Promise(r => setTimeout(r, 600));
        const previewLoaded = await evaluate('!!document.getElementById("previewSimulatorContainer")');
        assertBrowser(previewLoaded, 'Clicking Tab 7 displays Student Experience Simulator');

        // Zero overflow desktop
        const desktopOverflow = await evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
        assertBrowser(desktopOverflow, 'Zero horizontal overflow on Desktop 1440x900');

        await captureScreenshot(path.join(evidenceDir, '01_authoring_pipeline_desktop.png'));

        // Toggle Preview to Unentitled Mode
        await evaluate(`
            const sel = document.getElementById("selectPreviewMode");
            sel.value = "unentitled";
            sel.dispatchEvent(new Event("change"));
        `);
        await new Promise(r => setTimeout(r, 600));
        const hasLockedBanner = await evaluate('!!document.querySelector(".cnm-preview-banner-lock")');
        assertBrowser(hasLockedBanner, 'Unentitled mode renders locked enrollment CTA banner');
        await captureScreenshot(path.join(evidenceDir, '02_authoring_preview_unentitled_desktop.png'));

        // Toggle back to Core tab
        await evaluate('document.querySelector(".cnm-auth-tab-btn[data-tab=\'core\']").click()');

        // Test dirty-draft localStorage recovery
        console.log('--- Dirty-Draft LocalStorage Recovery Verification ---');
        await evaluate(`
            const tInput = document.getElementById("inputLessonTitle");
            tInput.value = "Draft Modified Title for Recovery Test";
            tInput.dispatchEvent(new Event("input"));
        `);
        await new Promise(r => setTimeout(r, 200));

        const draftStored = await evaluate('!!localStorage.getItem("cnm_reconnect_draft_" + window.currentLessonId)');
        assertBrowser(draftStored, 'Dirty edits are saved to localStorage');

        // Verify recovery banner appears
        await evaluate('window.loadLesson ? window.loadLesson(window.currentLessonId) : location.reload()');
        await new Promise(r => setTimeout(r, 400));
        const bannerVisible = await evaluate('document.getElementById("dirtyDraftRecoveryBanner").style.display !== "none"');
        assertBrowser(bannerVisible, 'Dirty draft recovery banner appears on unsaved edits');

        // Discard local draft
        await evaluate('document.getElementById("btnDiscardDraft").click()');
        const draftCleared = await evaluate('!localStorage.getItem("cnm_reconnect_draft_" + window.currentLessonId)');
        assertBrowser(draftCleared, 'Discarding draft removes it from localStorage');

        console.log('--- 2. Mobile Viewport (390x844) ---');
        await setViewport(390, 844);
        await new Promise(r => setTimeout(r, 400));

        const mobileOverflow = await evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
        assertBrowser(mobileOverflow, 'Zero horizontal overflow on Mobile 390x844');

        // Check touch target height on publish button
        const btnHeight390 = await evaluate('document.getElementById("btnPublishLesson").getBoundingClientRect().height');
        assertBrowser(btnHeight390 >= 44, `Publish button height >= 44px on 390px (actual: ${btnHeight390}px)`);

        // Check tab button touch target height on mobile
        const tabHeight390 = await evaluate('document.querySelector(".cnm-auth-tab-btn").getBoundingClientRect().height');
        assertBrowser(tabHeight390 >= 44, `Tab button height >= 44px on 390px (actual: ${tabHeight390}px)`);

        await captureScreenshot(path.join(evidenceDir, '03_authoring_pipeline_mobile_390.png'));

        console.log('--- 3. Compact Mobile Viewport (320px) ---');
        await setViewport(320, 568);
        await new Promise(r => setTimeout(r, 400));

        const compactOverflow = await evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
        assertBrowser(compactOverflow, 'Zero horizontal overflow on Compact Mobile 320px');

        const btnHeight320 = await evaluate('document.getElementById("btnPublishLesson").getBoundingClientRect().height');
        assertBrowser(btnHeight320 >= 44, `Publish button height >= 44px on 320px (actual: ${btnHeight320}px)`);

        await captureScreenshot(path.join(evidenceDir, '04_authoring_pipeline_compact_mobile_320.png'));

        // Check zero console errors
        assertBrowser(consoleErrors.length === 0, `Zero browser console errors detected (errors: ${JSON.stringify(consoleErrors)})`);

        console.log(`\n====================================================================`);
        console.log(`  RECONNECT SLICE 1 BROWSER RESULTS: ${passCount} Assertions Passed`);
        console.log(`====================================================================\n`);

    } finally {
        ws.close();
        cleanup();
    }
}

main().catch(err => {
    console.error('Fatal Browser Test Error:', err);
    process.exit(1);
});
