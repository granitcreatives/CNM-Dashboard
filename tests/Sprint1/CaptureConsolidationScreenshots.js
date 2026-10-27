const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let studentCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence';
    let port = '9266';
    let stage = 'all'; // 'fresh', 'journey', or 'all'

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
        if (args[i] === '--port') port = args[++i];
        if (args[i] === '--stage') stage = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }
    if (!fs.existsSync(artifactDir)) {
        fs.mkdirSync(artifactDir, { recursive: true });
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        hasStudentCookie: !!studentCookie,
        evidenceDir,
        artifactDir,
        port,
        stage
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${port}`,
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
    process.on('SIGTERM', cleanup);

    // Wait for Chrome remote debugging
    await new Promise((resolve, reject) => {
        let attempts = 0;
        const check = () => {
            http.get(`http://127.0.0.1:${port}/json/version`, (res) => {
                if (res.statusCode === 200) resolve();
                else retry();
            }).on('error', retry);
        };
        const retry = () => {
            attempts++;
            if (attempts > 50) reject(new Error('Chrome failed to start within timeout'));
            else setTimeout(check, 100);
        };
        check();
    });

    const targets = await new Promise((resolve, reject) => {
        http.get(`http://127.0.0.1:${port}/json/list`, (res) => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve(JSON.parse(data)));
        }).on('error', reject);
    });

    const pageTarget = targets.find(t => t.type === 'page');
    if (!pageTarget) throw new Error('No page target found in Chrome');

    const ws = new WebSocket(pageTarget.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    });

    let msgId = 1;
    const callbacks = new Map();

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) {
            const cb = callbacks.get(msg.id);
            callbacks.delete(msg.id);
            if (msg.error) cb.reject(new Error(msg.error.message));
            else cb.resolve(msg.result);
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const id = msgId++;
            callbacks.set(id, { resolve, reject });
            ws.send(JSON.stringify({ id, method, params }));
        });
    }

    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');

    async function setCookieHeader(cookieStr) {
        if (!cookieStr) return;
        await send('Network.clearBrowserCookies');
        const parts = cookieStr.split('; ');
        for (const p of parts) {
            const eqIdx = p.indexOf('=');
            if (eqIdx !== -1) {
                const name = p.slice(0, eqIdx).trim();
                const value = p.slice(eqIdx + 1).trim();
                if (name && value) {
                    const cookieResult = await send('Network.setCookie', {
                        name,
                        value,
                        url: 'http://cnm-student-dashboard.local',
                        domain: 'cnm-student-dashboard.local',
                        path: '/',
                        httpOnly: false,
                        secure: false
                    });
                    console.log(`Set cookie [${name}]: success=${cookieResult.success}`);
                }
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
            const detail = res.exceptionDetails.exception ? (res.exceptionDetails.exception.description || res.exceptionDetails.exception.value) : res.exceptionDetails.text;
            throw new Error(`Evaluation failed: ${detail}`);
        }
        return res.result ? res.result.value : null;
    }

    async function waitForCondition(conditionExpr, timeoutMs = 15000) {
        const start = Date.now();
        while (Date.now() - start < timeoutMs) {
            try {
                const result = await evaluate(conditionExpr);
                if (result) return result;
            } catch (e) {
                // Ignore transient errors
            }
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout waiting for condition: ${conditionExpr}`);
    }

    async function setViewport(width, height) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: width < 600
        });
        await new Promise(r => setTimeout(r, 200));
    }

    async function captureBoth(baseName) {
        // Desktop
        await setViewport(1440, 900);
        await new Promise(r => setTimeout(r, 350));
        const desktopShot = await send('Page.captureScreenshot', { format: 'png' });
        const desktopBuffer = Buffer.from(desktopShot.data, 'base64');
        const dFile1 = path.join(evidenceDir, `${baseName}_desktop.png`);
        const dFile2 = path.join(artifactDir, `${baseName}_desktop.png`);
        fs.writeFileSync(dFile1, desktopBuffer);
        fs.writeFileSync(dFile2, desktopBuffer);
        console.log(`  [Desktop] Captured: ${baseName}_desktop.png`);

        // Mobile
        await setViewport(375, 812);
        await new Promise(r => setTimeout(r, 350));
        const mobileShot = await send('Page.captureScreenshot', { format: 'png' });
        const mobileBuffer = Buffer.from(mobileShot.data, 'base64');
        const mFile1 = path.join(evidenceDir, `${baseName}_mobile.png`);
        const mFile2 = path.join(artifactDir, `${baseName}_mobile.png`);
        fs.writeFileSync(mFile1, mobileBuffer);
        fs.writeFileSync(mFile2, mobileBuffer);
        console.log(`  [Mobile]  Captured: ${baseName}_mobile.png`);

        // Reset to desktop default
        await setViewport(1440, 900);
    }

    async function navigate(url, waitSelector = null) {
        console.log(`Navigating to: ${url}`);
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 1200));
        const currentHref = await evaluate(`window.location.href`);
        const currentTitle = await evaluate(`document.title`);
        const readyState = await evaluate(`document.readyState`);
        console.log(`Current page: href=${currentHref}, title=${currentTitle}, readyState=${readyState}`);
        if (waitSelector) {
            await waitForCondition(`document.querySelector('${waitSelector}') !== null`);
        }
    }

    try {
        console.log('--- Setting Student Authentication ---');
        await setCookieHeader(studentCookie);

        // Safety: Exclude logout and destructive action links from any automated crawling/link inspection
        await evaluate(`
            (function() {
                // Mark logout and destructive action links so crawlers never trigger them
                document.querySelectorAll('a[href*="logout"], a.cnm-logout-link, a.cnm-admin-signout-btn, [data-target="logout"], [data-action*="logout"]').forEach(function(el) {
                    el.setAttribute('data-crawler-ignore', 'true');
                });
            })()
        `);

        if (stage === 'fresh' || stage === 'all') {
            console.log('\n--- Navigating to Initial Dashboard (#today) ---');
            await setViewport(1440, 900);
            await navigate(`${siteUrl}/dashboard#today`, '#page-today');

            // 1. Rank Snapshot (Honest State)
            console.log('\n1. Capturing Rank Snapshot (Honest State) ...');
            await evaluate(`window.cnmNavigateTo('rank-snapshot')`);
            await waitForCondition(`document.getElementById('page-refocus-rank-snapshot') && document.getElementById('page-refocus-rank-snapshot').style.display !== 'none'`);
            await captureBoth('01_rank_snapshot_honest');

            // 2. Bug Tracker (Empty State)
            console.log('\n2. Capturing Bug Tracker (Neutral Empty State) ...');
            await evaluate(`window.cnmNavigateTo('bug-tracker')`);
            await waitForCondition(`document.getElementById('page-rewire-bugs') && document.getElementById('page-rewire-bugs').style.display !== 'none'`);
            await captureBoth('02_bug_tracker_empty');

            // 3. Brain Dump (Unassessed State)
            console.log('\n3. Capturing Brain Dump (Unassessed State) ...');
            await evaluate(`window.cnmNavigateTo('brain-dump')`);
            await waitForCondition(`document.getElementById('page-brain-dump') && document.getElementById('page-brain-dump').style.display !== 'none'`);
            await captureBoth('03_brain_dump_unassessed');

            // 4. Reset Engine (Activity Telemetry)
            console.log('\n4. Capturing Reset Engine (Activity Telemetry) ...');
            await evaluate(`window.cnmNavigateTo('reset-engine')`);
            await waitForCondition(`document.getElementById('page-rewire-reset') && document.getElementById('page-rewire-reset').style.display !== 'none'`);
            await captureBoth('04_reset_engine_activity');

            // 5. Fear Deconstructor (Fresh Questionnaire)
            console.log('\n5. Capturing Fear Deconstructor (Fresh Questionnaire) ...');
            await evaluate(`window.cnmNavigateTo('fear-deconstructor')`);
            await waitForCondition(`document.getElementById('page-rise-fear') && document.getElementById('page-rise-fear').style.display !== 'none'`);
            await captureBoth('05_fear_deconstructor_fresh');

            // 6. Panic Detector (Fresh Questionnaire)
            console.log('\n6. Capturing Panic Detector (Fresh Questionnaire) ...');
            await evaluate(`window.cnmNavigateTo('panic-detector')`);
            await waitForCondition(`document.getElementById('page-rise-panic') && document.getElementById('page-rise-panic').style.display !== 'none'`);
            await captureBoth('06_panic_detector_fresh');

            // 7. Learn Priority (0 Progress -> Start Learning + Filtered Catalogue)
            console.log('\n7. Capturing Learn Priority (Start Learning + Filtered Catalogue) ...');
            await evaluate(`window.cnmNavigateTo('learn')`);
            await waitForCondition(`document.getElementById('page-learn') && document.getElementById('page-learn').style.display !== 'none'`);
            await captureBoth('07_learn_priority');

            // 8. Live Sessions (Lifecycle & Ended Sessions)
            console.log('\n8. Capturing Live Sessions (Lifecycle & Ended Sessions) ...');
            await navigate(`${siteUrl}/dashboard/live-sessions`, '.cnm-live-student-wrap');
            await evaluate(`if (typeof switchTab === 'function') switchTab('recordings');`);
            await new Promise(r => setTimeout(r, 400));
            await captureBoth('08_live_sessions_lifecycle');

            // 9. Emergency Mode (Simplified Compassionate Mode)
            console.log('\n9. Capturing Emergency Mode (Simplified Compassionate Mode) ...');
            await navigate(`${siteUrl}/dashboard#emergency-mode`, '#page-today');
            await evaluate(`if (window.cnmNavigateTo) window.cnmNavigateTo('emergency-mode')`);
            await waitForCondition(`document.getElementById('page-rewire-emergency') && document.getElementById('page-rewire-emergency').style.display !== 'none'`);
            await captureBoth('09_emergency_mode_simplified');
        }

        if (stage === 'affected') {
            // Recapture only affected authenticated screens: 8, 9, 10
            console.log('\n--- Recapturing Affected Authenticated Screens (8, 9) ---');
            
            // 8. Live Sessions (Lifecycle & Recordings Filter)
            console.log('\n8. Capturing Live Sessions (Lifecycle & Filtered Recordings) ...');
            await navigate(`${siteUrl}/dashboard/live-sessions`, '.cnm-live-student-wrap');
            await evaluate(`if (typeof switchTab === 'function') switchTab('recordings');`);
            await new Promise(r => setTimeout(r, 400));
            await captureBoth('08_live_sessions_lifecycle');

            // 9. Emergency Mode (Simplified Responsive Mode)
            console.log('\n9. Capturing Emergency Mode (Simplified Responsive Mode) ...');
            await navigate(`${siteUrl}/dashboard#emergency-mode`, '#page-today');
            await evaluate(`if (window.cnmNavigateTo) window.cnmNavigateTo('emergency-mode')`);
            await waitForCondition(`document.getElementById('page-rewire-emergency') && document.getElementById('page-rewire-emergency').style.display !== 'none'`);
            await captureBoth('09_emergency_mode_simplified');
        }

        if (stage === 'journey' || stage === 'all' || stage === 'affected') {
            // 10. Connected Journey Today (Real Saved Progress & Due Revision Item)
            console.log('\n10. Capturing Connected Journey Today (Real Saved Progress & Due Revision Item) ...');
            await navigate(`${siteUrl}/dashboard#today`, '#page-today');
            await waitForCondition(`document.getElementById('page-today') && document.getElementById('page-today').style.display !== 'none'`);
            await captureBoth('10_connected_journey_today');
        }

        console.log('\nSUCCESS: All requested viewports captured successfully!');
    } catch (err) {
        console.error('Error during screenshot capture:', err);
        process.exitCode = 1;
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('Fatal execution error:', err);
    process.exit(1);
});
