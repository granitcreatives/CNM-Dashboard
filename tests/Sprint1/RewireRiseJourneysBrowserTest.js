const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let studentACookie = '';
    let studentBCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    let port = '9255';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--student-a-cookie') studentACookie = args[++i];
        if (args[i] === '--student-b-cookie') studentBCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--port') port = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        hasStudentACookie: !!studentACookie,
        hasStudentBCookie: !!studentBCookie,
        evidenceDir,
        port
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
                    await send('Network.setCookie', {
                        name,
                        value,
                        domain: 'cnm-student-dashboard.local',
                        path: '/',
                        httpOnly: false,
                        secure: false
                    });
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
            throw new Error(`Evaluation failed: ${res.exceptionDetails.text}`);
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
                // Ignore transient errors while navigating
            }
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout waiting for condition: ${conditionExpr}`);
    }

    async function captureScreenshot(filePath) {
        const shot = await send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(filePath, Buffer.from(shot.data, 'base64'));
        console.log(`Saved screenshot: ${filePath}`);
    }

    async function setViewport(width, height) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: width < 600
        });
    }

    try {
        console.log('\n====================================================================');
        console.log('  SECTION 1: ENTITLED STUDENT (A) - DESKTOP DISCOVERY & NAVIGATION  ');
        console.log('====================================================================\n');

        await setViewport(1280, 800);
        await setCookieHeader(studentACookie);

        // 1. Practice & Tests -> RISE Entry Points
        console.log('1. Loading /dashboard#practice ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard#practice` });
        await waitForCondition(`document.getElementById('page-practice') !== null && document.getElementById('page-practice').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));

        // Click Exam Readiness (RISE) tab
        console.log('  Navigating to Exam Readiness from Practice ...');
        await evaluate(`document.querySelector('#page-practice [onclick*="rise-score"]').click()`);
        await waitForCondition(`document.getElementById('page-rise-score') !== null && document.getElementById('page-rise-score').style.display !== 'none'`);
        const breadcrumbRise = await evaluate(`(document.getElementById('headerBreadcrumb') || document.getElementById('breadcrumb'))?.textContent`);
        console.log(`  [PASS] Exam Readiness displayed. Breadcrumb: '${breadcrumbRise}'`);
        if (!breadcrumbRise || !breadcrumbRise.includes('Exam Readiness')) {
            throw new Error(`Expected breadcrumb to contain 'Exam Readiness', got: '${breadcrumbRise}'`);
        }
        await captureScreenshot(path.join(evidenceDir, 'rr_04_exam_readiness.png'));

        // Return to Practice and click RISE Card
        console.log('  Navigating to RISE Card from Practice ...');
        await evaluate(`window.cnmNavigateTo('practice')`);
        await waitForCondition(`document.getElementById('page-practice').style.display !== 'none'`);
        await evaluate(`document.querySelector('#page-practice [onclick*="rise-card"]').click()`);
        await waitForCondition(`document.getElementById('page-rise-card') !== null && document.getElementById('page-rise-card').style.display !== 'none'`);
        const hasCardWrapper = await evaluate(`document.getElementById('riseCardGeneratorWrapper') !== null`);
        console.log(`  [PASS] RISE Card displayed. Has generator wrapper: ${hasCardWrapper}`);
        if (!hasCardWrapper) throw new Error('RISE Card generator wrapper missing from DOM');
        await captureScreenshot(path.join(evidenceDir, 'rr_03_rise_card.png'));

        // 2. Support Hub -> Dead Link Elimination & REWIRE / RISE Support Tools
        console.log('\n2. Navigating to Support Hub (#support) ...');
        await evaluate(`window.cnmNavigateTo('support')`);
        await waitForCondition(`document.getElementById('page-support') !== null && document.getElementById('page-support').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));

        // Assert dead anchors are removed
        const deadFriction = await evaluate(`document.querySelector('a[href="#friction-tracker"]') !== null`);
        const deadReframe = await evaluate(`document.querySelector('a[href="#cognitive-reframing"]') !== null`);
        const deadStrategy = await evaluate(`document.querySelector('a[href="#strategy-designer"]') !== null`);
        console.log(`  [PASS] Dead anchors check - friction: ${deadFriction}, reframe: ${deadReframe}, strategy: ${deadStrategy}`);
        if (deadFriction || deadReframe || deadStrategy) {
            throw new Error('Dead prototype anchors (#friction-tracker, #cognitive-reframing, #strategy-designer) must not exist in Support view!');
        }
        await captureScreenshot(path.join(evidenceDir, 'rr_01_support_hub.png'));

        // Test each connected REWIRE tool from Support
        const rewireTools = [
            { href: '#emergency-mode', pageId: 'page-rewire-emergency', name: 'Emergency Mode' },
            { href: '#power-zone', pageId: 'page-rewire-power-zone', name: 'Power Zone' },
            { href: '#bug-tracker', pageId: 'page-rewire-bugs', name: 'Bug Tracker' },
            { href: '#identity-audit', pageId: 'page-identity-audit', name: 'Identity Audit' },
            { href: '#operator-profile', pageId: 'page-rewire-operator', name: 'Operator Profile' },
            { href: '#reset-engine', pageId: 'page-rewire-reset', name: 'Reset Engine' },
            { href: '#win-vault', pageId: 'page-win-vault', name: 'Win Vault' }
        ];

        for (const tool of rewireTools) {
            console.log(`  Opening REWIRE tool: ${tool.name} (${tool.href}) ...`);
            await evaluate(`document.querySelector('#page-support a[href="${tool.href}"]').click()`);
            await waitForCondition(`document.getElementById('${tool.pageId}') !== null && document.getElementById('${tool.pageId}').style.display !== 'none'`);
            const hasReturnBar = await evaluate(`document.querySelector('#${tool.pageId} .cnm-tool-return-bar') !== null`);
            console.log(`    [PASS] ${tool.name} active and visible. Has return navigation: ${hasReturnBar}`);
            if (!hasReturnBar) throw new Error(`${tool.name} missing return navigation bar`);
            if (tool.pageId === 'page-rewire-bugs') {
                await captureScreenshot(path.join(evidenceDir, 'rr_02_bug_tracker.png'));
            }
            // Return to support
            await evaluate(`window.cnmNavigateTo('support')`);
            await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);
        }

        // Test connected RISE exam-pressure tools from Support
        const riseSupportTools = [
            { href: '#brain-dump', pageId: 'page-brain-dump', name: 'Brain Dump' },
            { href: '#fear-deconstructor', pageId: 'page-rise-fear', name: 'Fear Deconstructor' },
            { href: '#panic-detector', pageId: 'page-rise-panic', name: 'Panic Trigger Detector' }
        ];

        for (const tool of riseSupportTools) {
            console.log(`  Opening RISE support tool: ${tool.name} (${tool.href}) ...`);
            await evaluate(`document.querySelector('#page-support a[href="${tool.href}"]').click()`);
            await waitForCondition(`document.getElementById('${tool.pageId}') !== null && document.getElementById('${tool.pageId}').style.display !== 'none'`);
            const hasReturnBar = await evaluate(`document.querySelector('#${tool.pageId} .cnm-tool-return-bar') !== null`);
            console.log(`    [PASS] ${tool.name} active and visible. Has return navigation: ${hasReturnBar}`);
            if (!hasReturnBar) throw new Error(`${tool.name} missing return navigation bar`);
            // Return to support
            await evaluate(`window.cnmNavigateTo('support')`);
            await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);
        }

        // 3. Progress Hub -> Progress Radar & Weakness Radar
        console.log('\n3. Navigating to Progress Hub (#progress) ...');
        await evaluate(`window.cnmNavigateTo('progress')`);
        await waitForCondition(`document.getElementById('page-progress') !== null && document.getElementById('page-progress').style.display !== 'none'`);

        console.log('  Opening Progress Radar (REWIRE) ...');
        await evaluate(`document.querySelector('#page-progress [onclick*="progress-radar"]').click()`);
        await waitForCondition(`document.getElementById('page-rewire-radar') !== null && document.getElementById('page-rewire-radar').style.display !== 'none'`);
        console.log('    [PASS] Progress Radar container active and visible.');
        await captureScreenshot(path.join(evidenceDir, 'rr_05_progress_radar.png'));

        console.log('  Opening Weakness Radar ...');
        await evaluate(`window.cnmNavigateTo('progress')`);
        await waitForCondition(`document.getElementById('page-progress').style.display !== 'none'`);
        await evaluate(`document.querySelector('#page-progress [onclick*="weakness-radar"]').click()`);
        await waitForCondition(`document.getElementById('page-weakness-radar') !== null && document.getElementById('page-weakness-radar').style.display !== 'none'`);
        console.log('    [PASS] Weakness Radar container active and visible.');

        // 4. My Programs Hub -> All 5 Canonical Programs
        console.log('\n4. Navigating to My Programs Hub (#programs) ...');
        await evaluate(`window.cnmNavigateTo('programs')`);
        await waitForCondition(`document.getElementById('page-programs') !== null && document.getElementById('page-programs').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));

        const programCardsCount = await evaluate(`document.querySelectorAll('#page-programs .program-card, #page-programs .card').length`);
        console.log(`  [PASS] My Programs loaded. Program cards count: ${programCardsCount}`);
        if (programCardsCount < 5) throw new Error(`Expected at least 5 program cards in My Programs, found ${programCardsCount}`);
        await captureScreenshot(path.join(evidenceDir, 'rr_06_my_programs.png'));

        // Click Mission Launch under REWIRE
        console.log('  Opening Mission Launch from My Programs ...');
        await evaluate(`(document.querySelector('#page-programs a[href="#mission-launch"]') || document.querySelector('#page-programs a[href="#rewire"]')).click()`);
        await waitForCondition(`document.getElementById('page-rewire') !== null && document.getElementById('page-rewire').style.display !== 'none'`);
        console.log('    [PASS] Mission Launch (page-rewire) active and visible.');

        // Click Daily Preparation Tracker under RISE
        await evaluate(`window.cnmNavigateTo('programs')`);
        await waitForCondition(`document.getElementById('page-programs').style.display !== 'none'`);
        console.log('  Opening Daily Preparation Tracker from My Programs ...');
        await evaluate(`document.querySelector('#page-programs a[href="#rise"]').click()`);
        await waitForCondition(`document.getElementById('page-rise') !== null && document.getElementById('page-rise').style.display !== 'none'`);
        console.log('    [PASS] Daily Preparation Tracker (page-rise) active and visible.');

        // 5. Direct Cold Load & Browser Back/Forward
        console.log('\n5. Testing Direct Cold Load & Browser History ...');
        console.log('  Cold loading /dashboard#brain-dump directly ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard#brain-dump` });
        await waitForCondition(`document.getElementById('page-brain-dump') !== null && document.getElementById('page-brain-dump').style.display !== 'none'`);
        const hashOnColdLoad = await evaluate(`window.location.hash`);
        console.log(`  [PASS] Cold load successful. Current hash: '${hashOnColdLoad}'`);
        if (hashOnColdLoad !== '#brain-dump') throw new Error(`Expected hash '#brain-dump', got '${hashOnColdLoad}'`);

        // Navigate in-app to #bug-tracker then use Back button
        console.log('  In-app navigating to #bug-tracker ...');
        await evaluate(`window.cnmNavigateTo('bug-tracker')`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        console.log('  Triggering history.back() ...');
        await evaluate(`window.history.back()`);
        await waitForCondition(`document.getElementById('page-brain-dump').style.display !== 'none'`);
        console.log('  [PASS] history.back() restored #brain-dump page successfully.');

        console.log('\n====================================================================');
        console.log('  SECTION 2: UNENTITLED STUDENT (B) - RESTRICTED ACCESS GATES       ');
        console.log('====================================================================\n');

        await setCookieHeader(studentBCookie);

        // Load dashboard with Student B cookie (force fresh document load)
        console.log('Loading /dashboard as Student B (unentitled) ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard?user=b#bug-tracker` });
        await waitForCondition(`document.getElementById('page-rewire-bugs') !== null && document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));

        const bugGateText = await evaluate(`document.getElementById('page-rewire-bugs').innerText`);
        console.log(`  Bug Tracker content sample: ${bugGateText.substring(0, 120)} ...`);
        if (!bugGateText.includes('PROGRAM ACCESS REQUIRED') || !bugGateText.includes('REWIRE enrollment')) {
            throw new Error('Unentitled student must see PROGRAM ACCESS REQUIRED banner for Bug Tracker');
        }
        console.log('  [PASS] PROGRAM ACCESS REQUIRED banner rendered for unentitled student on Bug Tracker.');

        // Navigate to RISE Card
        console.log('Navigating to #rise-card as Student B ...');
        await evaluate(`window.cnmNavigateTo('rise-card')`);
        await waitForCondition(`document.getElementById('page-rise-card') !== null && document.getElementById('page-rise-card').style.display !== 'none'`);
        const riseCardGateText = await evaluate(`document.getElementById('page-rise-card').innerText`);
        if (!riseCardGateText.includes('PROGRAM ACCESS REQUIRED') || !riseCardGateText.includes('RISE enrollment')) {
            throw new Error('Unentitled student must see PROGRAM ACCESS REQUIRED banner for RISE Card');
        }
        console.log('  [PASS] PROGRAM ACCESS REQUIRED banner rendered for unentitled student on RISE Card.');
        await captureScreenshot(path.join(evidenceDir, 'rr_07_unentitled_banner.png'));

        console.log('\n====================================================================');
        console.log('  SECTION 3: MOBILE VIEWPORT & KEYBOARD INTERACTION (375x667)       ');
        console.log('====================================================================\n');

        await setViewport(375, 667);
        await setCookieHeader(studentACookie);

        console.log('Loading mobile dashboard #support ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard?user=a#support` });
        await waitForCondition(`document.getElementById('page-support') !== null && document.getElementById('page-support').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));
        await captureScreenshot(path.join(evidenceDir, 'rr_08_mobile_support.png'));

        // Navigate to Bug Tracker on mobile
        console.log('Mobile navigating to Bug Tracker ...');
        await evaluate(`window.cnmNavigateTo('bug-tracker')`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        const mobileReturnBtn = await evaluate(`document.querySelector('#page-rewire-bugs .cnm-tool-return-bar a') !== null`);
        console.log(`  [PASS] Mobile Bug Tracker visible. Return button present: ${mobileReturnBtn}`);
        if (!mobileReturnBtn) throw new Error('Return button missing on mobile Bug Tracker');
        await captureScreenshot(path.join(evidenceDir, 'rr_09_mobile_bug_tracker.png'));

        // Mobile navigate to RISE Card
        console.log('Mobile navigating to RISE Card ...');
        await evaluate(`window.cnmNavigateTo('rise-card')`);
        await waitForCondition(`document.getElementById('page-rise-card').style.display !== 'none'`);
        await captureScreenshot(path.join(evidenceDir, 'rr_10_mobile_rise_card.png'));

        // Keyboard interaction on return link
        console.log('Testing keyboard activation on return link ...');
        await evaluate(`document.querySelector('#page-rise-card .cnm-tool-return-bar a').focus()`);
        const isFocused = await evaluate(`document.activeElement === document.querySelector('#page-rise-card .cnm-tool-return-bar a')`);
        console.log(`  [PASS] Return link focused via keyboard navigation: ${isFocused}`);
        if (!isFocused) throw new Error('Failed to focus return link with keyboard');

        // Trigger Enter key
        await send('Input.dispatchKeyEvent', {
            type: 'rawKeyDown',
            key: 'Enter',
            code: 'Enter',
            windowsVirtualKeyCode: 13,
            nativeVirtualKeyCode: 13,
            text: '\r',
            unmodifiedText: '\r'
        });
        await send('Input.dispatchKeyEvent', {
            type: 'keyUp',
            key: 'Enter',
            code: 'Enter',
            windowsVirtualKeyCode: 13,
            nativeVirtualKeyCode: 13
        });
        await waitForCondition(`document.getElementById('page-practice') && document.getElementById('page-practice').style.display !== 'none'`);
        console.log('  [PASS] Keyboard Enter activated return navigation to Practice & Tests.');

        console.log('\n====================================================================');
        console.log('  ALL BROWSER JOURNEYS, PERMISSIONS & CONTROLS PASSED (0 FAILURES)  ');
        console.log('====================================================================\n');

    } finally {
        ws.close();
        cleanup();
    }
}

main().catch(err => {
    console.error('BROWSER RUNNER ERROR:', err);
    process.exit(1);
});
