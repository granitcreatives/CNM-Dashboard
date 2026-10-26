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
    const isIsolatedNeutrality = args.includes('--isolated-neutrality');
    const isInitializerFailureTest = args.includes('--test-initializer-failure');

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
                // Ignore transient errors while navigating
            }
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout waiting for condition: ${conditionExpr}`);
    }

    async function captureScreenshot(filePath) {
        // Explicit 400ms stabilization before snapping screenshot to ensure complete rendering & opacity
        await new Promise(r => setTimeout(r, 400));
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

        // Targeted Run: Isolated Browser Neutrality Sequence (Item 2)
        if (isIsolatedNeutrality) {
            console.log('\n====================================================================');
            console.log('  ISOLATED BROWSER NEUTRALITY SEQUENCE (NO BUG/BRAIN DUMP SUBMITS)  ');
            console.log('====================================================================\n');
            
            console.log('1. Loading /dashboard#support ...');
            await send('Page.navigate', { url: `${siteUrl}/dashboard#support` });
            await waitForCondition(`typeof window.cnmNavigateTo === 'function'`);
            await waitForCondition(`document.getElementById('page-support') !== null && document.getElementById('page-support').style.display !== 'none'`);

            console.log('2. Navigating to #practice ...');
            await evaluate(`window.cnmNavigateTo('practice')`);
            await waitForCondition(`document.getElementById('page-practice') !== null && document.getElementById('page-practice').style.display !== 'none'`);

            console.log('3. Navigating to #rise-card ...');
            await evaluate(`window.cnmNavigateTo('rise-card')`);
            await waitForCondition(`document.getElementById('page-rise-card') !== null && document.getElementById('page-rise-card').style.display !== 'none'`);

            console.log('4. Editing RISE Card draft fields via input events alone ...');
            const testMantra = 'Calm mind, razor sharp execution under pressure';
            const testTrigger = 'Panicking on unfamiliar Question 1';
            await evaluate(`
                const mantraInput = document.getElementById('riseCardMantraInput');
                if (mantraInput) {
                    mantraInput.value = ${JSON.stringify(testMantra)};
                    mantraInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
                const triggerInput = document.getElementById('riseCardTriggerInput');
                if (triggerInput) {
                    triggerInput.value = ${JSON.stringify(testTrigger)};
                    triggerInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            `);

            console.log('5. Waiting for debounce auto-save to complete via input events ...');
            await waitForCondition(`document.getElementById('riseCardDraftStatusText')?.textContent === 'Auto-Saved'`, 10000);
            console.log('  [PASS] RISE Card draft status via input events alone: \'Auto-Saved\'');

            console.log('6. Navigating away to #practice and back to #rise-card ...');
            await evaluate(`window.cnmNavigateTo('practice')`);
            await waitForCondition(`document.getElementById('page-practice').style.display !== 'none'`);
            await evaluate(`window.cnmNavigateTo('rise-card')`);
            await waitForCondition(`document.getElementById('page-rise-card').style.display !== 'none'`);

            const restoredMantra = await evaluate(`document.getElementById('riseCardMantraInput')?.value`);
            console.log(`  [PASS] RISE Card draft preserved after isolated return navigation: '${restoredMantra}'`);
            if (restoredMantra !== testMantra) {
                throw new Error(`Draft value not retained! Expected '${testMantra}', got '${restoredMantra}'`);
            }

            console.log('\n====================================================================');
            console.log('  ISOLATED BROWSER NEUTRALITY SEQUENCE COMPLETED (0 ERRORS)         ');
            console.log('====================================================================\n');
            return;
        }

        // Targeted Run: Tool Initializer Failure & Navigation Retry (Item 1)
        if (isInitializerFailureTest) {
            console.log('\n====================================================================');
            console.log('  TOOL INITIALIZER FAILURE & NAVIGATION RETRY VERIFICATION (ITEM 1)  ');
            console.log('====================================================================\n');

            console.log('1. Loading /dashboard#support ...');
            await send('Page.navigate', { url: `${siteUrl}/dashboard#support` });
            await waitForCondition(`typeof window.cnmNavigateTo === 'function'`);
            await waitForCondition(`document.getElementById('page-support') !== null && document.getElementById('page-support').style.display !== 'none'`);

            console.log('2. Injecting simulated initializer failure on Progress Radar ...');
            await evaluate(`(() => {
                window.__origRefreshProgressRadar = window.refreshProgressRadarReadModel;
                window.refreshProgressRadarReadModel = function() {
                    throw new Error('Simulated failure during Progress Radar read model refresh');
                };
            })()`);

            console.log('3. Navigating to Progress Radar (#rewire-radar) ...');
            await evaluate(`window.cnmNavigateTo('rewire-radar')`);
            await waitForCondition(`document.getElementById('page-rewire-radar') !== null && document.getElementById('page-rewire-radar').style.display !== 'none'`);
            await waitForCondition(`document.querySelector('#page-rewire-radar .cnm-tool-init-error-banner') !== null`, 5000);

            const radarErrorMsg = await evaluate(`document.querySelector('#page-rewire-radar .cnm-tool-init-error-msg')?.textContent`);
            const radarRetryBtn = await evaluate(`(() => {
                const btn = document.querySelector('#page-rewire-radar .cnm-tool-retry-btn');
                return !!(btn && btn.offsetParent !== null);
            })()`);
            console.log(`  [PASS] Initializer failure visible banner rendered: '${radarErrorMsg?.trim()}', Retry Button Visible=${radarRetryBtn}`);
            if (!radarRetryBtn || !radarErrorMsg.includes('Progress Radar')) {
                throw new Error('Expected tool initializer error banner with retry button on Progress Radar');
            }

            console.log('4. Restoring initializer and retrying through navigation ...');
            await evaluate(`(() => {
                window.refreshProgressRadarReadModel = window.__origRefreshProgressRadar;
                document.querySelector('#page-rewire-radar .cnm-tool-retry-btn').click();
            })()`);
            await waitForCondition(`document.querySelector('#page-rewire-radar .cnm-tool-init-error-banner') === null`, 5000);
            console.log('  [PASS] Initializer navigation retry succeeded: error banner dismissed and tool recovered.');

            console.log('\n====================================================================');
            console.log('  TOOL INITIALIZER FAILURE & NAVIGATION RETRY PASSED (0 ERRORS)     ');
            console.log('====================================================================\n');
            return;
        }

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

        // 5. Real Student Persistence Verification: Bug Tracker (Mistake Log Save)
        console.log('\n====================================================================');
        console.log('  SECTION 2: REAL STUDENT PERSISTENCE (BUG TRACKER & RISE CARD)      ');
        console.log('====================================================================\n');

        console.log('5. Testing Bug Tracker UI Form Save & Persistence ...');
        await evaluate(`window.cnmNavigateTo('support')`);
        await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);
        await evaluate(`document.querySelector('#page-support a[href="#bug-tracker"]').click()`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);

        // Click Log New Bug button to open modal
        console.log('  Clicking #btnLogNewBug to open modal ...');
        await evaluate(`document.getElementById('btnLogNewBug').click()`);
        await waitForCondition(`document.getElementById('cnmBugModal') && document.getElementById('cnmBugModal').style.display === 'flex'`);
        console.log('    [PASS] Log New Bug modal opened.');

        // Fill form fields
        const testBugTitle = 'Kinematics Relative Velocity Sign Inversion';
        const testBugTopic = 'Relative Motion in 2D';
        const testBugQuestion = 'Rain problem with wind blowing north-east at 30 deg';
        const testBugNextAction = 'Always sketch velocity vector triangle before calculating components';

        console.log('  Filling Bug Tracker form fields ...');
        await evaluate(`
            document.getElementById('bugModalTitle').value = ${JSON.stringify(testBugTitle)};
            document.getElementById('bugModalTopic').value = ${JSON.stringify(testBugTopic)};
            document.getElementById('bugModalQuestion').value = ${JSON.stringify(testBugQuestion)};
            document.getElementById('bugModalSubject').value = 'Physics';
            document.getElementById('bugModalType').value = 'Concept Gap';
            document.getElementById('bugModalRootCauseSelect').value = 'Concept Gap';
            document.getElementById('bugModalNextActionNote').value = ${JSON.stringify(testBugNextAction)};
            document.getElementById('bugModalSeverity').value = 'High';
        `);

        // Save form through UI
        console.log('  Submitting form via #cnmBugModalSave ...');
        await evaluate(`
            const form = document.getElementById('cnmBugForm');
            form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        `);

        // Wait for save operation and page reload to complete
        await new Promise(r => setTimeout(r, 1200));
        await send('Page.navigate', { url: `${siteUrl}/dashboard#bug-tracker` });
        await waitForCondition(`document.getElementById('page-rewire-bugs') !== null && document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 600));

        // Verify exact values in rendered table
        const bugsTableHtml = await evaluate(`document.getElementById('page-rewire-bugs').innerHTML`);
        const hasPersistedTitle = bugsTableHtml.includes(testBugTitle);
        const hasPersistedTopic = bugsTableHtml.includes(testBugTopic);
        console.log(`  [PASS] Bug Tracker reload verification: title present=${hasPersistedTitle}, topic present=${hasPersistedTopic}`);
        if (!hasPersistedTitle || !hasPersistedTopic) {
            throw new Error(`Persisted bug title '${testBugTitle}' or topic '${testBugTopic}' not found after reload!`);
        }

        // Test Bug Tracker Save Semantics Note:
        // Bug Tracker saves discrete completed mistake logs to cnm_universal_tool_history via UniversalToolManager
        console.log('  [SEMANTICS] Bug Tracker save semantics: saves complete actionable mistake log (completed/100%) to cnm_universal_tool_history.');

        // Navigate away and back again; verify initialization does not clear data or multiply listeners
        console.log('  Navigating away to #support and back to #bug-tracker ...');
        await evaluate(`window.cnmNavigateTo('support')`);
        await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);
        await evaluate(`window.cnmNavigateTo('bug-tracker')`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);

        const bugsAfterReturn = await evaluate(`document.getElementById('page-rewire-bugs').innerHTML.includes(${JSON.stringify(testBugTitle)})`);
        console.log(`  [PASS] Bug Tracker data preserved after return navigation: ${bugsAfterReturn}`);
        if (!bugsAfterReturn) throw new Error('Bug Tracker data cleared on return navigation!');

        // 6. Real Student Persistence Verification: RISE Card (Draft Save & Concurrency)
        console.log('\n6. Testing RISE Card UI Draft Save & Persistence ...');
        await evaluate(`window.cnmNavigateTo('practice')`);
        await waitForCondition(`document.getElementById('page-practice').style.display !== 'none'`);
        await evaluate(`document.querySelector('#page-practice [onclick*="rise-card"]').click()`);
        await waitForCondition(`document.getElementById('page-rise-card').style.display !== 'none'`);

        const testMantra = 'Calm mind, razor sharp execution under pressure';
        const testTrigger = 'Panicking on unfamiliar Question 1';
        const testBreath = '4-4-4 Box Breathing';
        const testRecovery = 'Put pen down for 30s -> 3 box breath cycles -> Skip to question 5';

        console.log('  Editing RISE Card draft fields ...');
        await evaluate(`
            const mantraInput = document.getElementById('riseCardMantraInput');
            if (mantraInput) {
                mantraInput.value = ${JSON.stringify(testMantra)};
                mantraInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const triggerInput = document.getElementById('riseCardTriggerInput');
            if (triggerInput) {
                triggerInput.value = ${JSON.stringify(testTrigger)};
                triggerInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const breathInput = document.getElementById('riseCardBreathInput');
            if (breathInput) {
                breathInput.value = ${JSON.stringify(testBreath)};
                breathInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const recoveryInput = document.getElementById('riseCardRecoveryInput');
            if (recoveryInput) {
                recoveryInput.value = ${JSON.stringify(testRecovery)};
                recoveryInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        `);

        // Wait for draft auto-save confirmation via input events alone (Requirement 4)
        console.log('  Waiting for debounce auto-save to complete via input events alone ...');
        await waitForCondition(`document.getElementById('riseCardDraftStatusText')?.textContent === 'Auto-Saved'`, 6000);
        const draftStatus = await evaluate(`document.getElementById('riseCardDraftStatusText')?.textContent`);
        console.log(`  [PASS] RISE Card draft status via input events alone: '${draftStatus}'`);

        // Reload page at /dashboard#rise-card and verify exact values
        console.log('  Reloading page at /dashboard#rise-card to assert persistence ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard#rise-card` });
        await waitForCondition(`document.getElementById('page-rise-card') !== null && document.getElementById('page-rise-card').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 600));

        const loadedMantra = await evaluate(`document.getElementById('riseCardMantraInput')?.value`);
        const loadedTrigger = await evaluate(`document.getElementById('riseCardTriggerInput')?.value`);
        console.log(`  [PASS] Reloaded RISE Card values: Mantra='${loadedMantra}', Trigger='${loadedTrigger}'`);
        if (loadedMantra !== testMantra) {
            throw new Error(`Expected reloaded mantra '${testMantra}', got '${loadedMantra}'`);
        }
        if (loadedTrigger !== testTrigger) {
            throw new Error(`Expected reloaded trigger '${testTrigger}', got '${loadedTrigger}'`);
        }

        // Navigate away to #practice and back to #rise-card; verify draft remains intact
        console.log('  Navigating away to #practice and back to #rise-card ...');
        await evaluate(`window.cnmNavigateTo('practice')`);
        await waitForCondition(`document.getElementById('page-practice').style.display !== 'none'`);
        await evaluate(`window.cnmNavigateTo('rise-card')`);
        await waitForCondition(`document.getElementById('page-rise-card').style.display !== 'none'`);

        const mantraAfterReturn = await evaluate(`document.getElementById('riseCardMantraInput')?.value`);
        console.log(`  [PASS] RISE Card draft preserved after return navigation: '${mantraAfterReturn}'`);
        if (mantraAfterReturn !== testMantra) {
            throw new Error('RISE Card draft cleared on return navigation!');
        }

        // Verify leaving and returning does not cause duplicate save requests or duplicate records (Requirement 4)
        console.log('  Verifying duplicate prevention after return navigation ...');
        await evaluate(`(() => {
            window.__saveDraftFetchCalls = 0;
            const origFetch = window.fetch;
            window.fetch = function(url, opts) {
                if (typeof url === 'string' && url.includes('rise-card/draft')) {
                    window.__saveDraftFetchCalls = (window.__saveDraftFetchCalls || 0) + 1;
                }
                return origFetch.apply(window, arguments);
            };
            const input = document.getElementById('riseCardMantraInput');
            if (input) {
                input.value = 'Mantra updated once after return';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        })()`);
        await waitForCondition(`document.getElementById('riseCardDraftStatusText')?.textContent === 'Auto-Saved'`, 6000);
        const saveCalls = await evaluate(`window.__saveDraftFetchCalls || 0`);
        console.log(`  [PASS] Draft save HTTP fetch call count after return navigation: ${saveCalls} (expected: 1)`);
        if (saveCalls !== 1) {
            throw new Error(`Expected exactly 1 save call after return, got ${saveCalls}`);
        }

        // 6B. Controlled Failure and Recovery Test (Requirement 3)
        console.log('\n6B. Testing Controlled Initializer Failure and Recovery (Requirement 3) ...');
        console.log('  Injecting simulated network rejection into loadRiseCardData ...');
        await evaluate(`(() => {
            window.__origFetch = window.fetch;
            window.fetch = function(url, opts) {
                if (typeof url === 'string' && url.includes('rise-card/data')) {
                    return Promise.reject(new Error('Simulated network failure for recovery test'));
                }
                return window.__origFetch.apply(window, arguments);
            };
            window.loadRiseCardData();
        })()`);
        await waitForCondition(`document.getElementById('riseCardErrorBanner') && document.getElementById('riseCardErrorBanner').style.display !== 'none'`, 5000);
        const errorMsg = await evaluate(`document.getElementById('riseCardErrorMsg')?.textContent`);
        const retryBtnVisible = await evaluate(`(() => {
            const btn = document.getElementById('riseCardRetryBtn');
            return !!(btn && btn.offsetParent !== null);
        })()`);
        console.log(`  [PASS] Recoverable error state rendered: '${errorMsg}', Retry Button Visible=${retryBtnVisible}`);
        if (!retryBtnVisible) {
            throw new Error('Expected retry button to be visible in error banner');
        }

        console.log('  Restoring fetch and clicking Retry ...');
        await evaluate(`
            window.fetch = window.__origFetch;
            document.getElementById('riseCardRetryBtn').click();
        `);
        await waitForCondition(`document.getElementById('riseCardErrorBanner').style.display === 'none'`, 5000);
        console.log('  [PASS] Controlled recovery succeeded: error banner dismissed and data reloaded.');

        // 6C. Tool Initializer Failure and Navigation Retry Verification (Item 1 Closure)
        console.log('\n6C. Testing Tool Initializer Failure and Navigation Retry Verification (Item 1) ...');
        console.log('  Navigating to #support ...');
        await evaluate(`window.cnmNavigateTo('support')`);
        await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);

        console.log('  Injecting simulated initializer failure on Progress Radar ...');
        await evaluate(`(() => {
            window.__origRefreshProgressRadar = window.refreshProgressRadarReadModel;
            window.refreshProgressRadarReadModel = function() {
                throw new Error('Simulated failure during Progress Radar read model refresh');
            };
        })()`);

        console.log('  Navigating to Progress Radar (#rewire-radar) ...');
        await evaluate(`window.cnmNavigateTo('rewire-radar')`);
        await waitForCondition(`document.getElementById('page-rewire-radar') !== null && document.getElementById('page-rewire-radar').style.display !== 'none'`);
        await waitForCondition(`document.querySelector('#page-rewire-radar .cnm-tool-init-error-banner') !== null`, 5000);

        const radarErrorMsg = await evaluate(`document.querySelector('#page-rewire-radar .cnm-tool-init-error-msg')?.textContent`);
        const radarRetryBtn = await evaluate(`(() => {
            const btn = document.querySelector('#page-rewire-radar .cnm-tool-retry-btn');
            return !!(btn && btn.offsetParent !== null);
        })()`);
        console.log(`  [PASS] Initializer failure visible banner rendered: '${radarErrorMsg?.trim()}', Retry Button Visible=${radarRetryBtn}`);
        if (!radarRetryBtn || !radarErrorMsg.includes('Progress Radar')) {
            throw new Error('Expected tool initializer error banner with retry button on Progress Radar');
        }

        console.log('  Restoring initializer and retrying through navigation ...');
        await evaluate(`(() => {
            window.refreshProgressRadarReadModel = window.__origRefreshProgressRadar;
            document.querySelector('#page-rewire-radar .cnm-tool-retry-btn').click();
        })()`);
        await waitForCondition(`document.querySelector('#page-rewire-radar .cnm-tool-init-error-banner') === null`, 5000);
        console.log('  [PASS] Initializer navigation retry succeeded: error banner dismissed and tool recovered.');

        // 7. Browser History Navigation: Back AND Forward
        console.log('\n====================================================================');
        console.log('  SECTION 3: BROWSER HISTORY NAVIGATION (BACK AND FORWARD)          ');
        console.log('====================================================================\n');

        console.log('7. Testing Back AND Forward history navigation ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard#support` });
        await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);

        await evaluate(`window.cnmNavigateTo('bug-tracker')`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);

        // Back button
        console.log('  Triggering window.history.back() ...');
        await evaluate(`window.history.back()`);
        await waitForCondition(`document.getElementById('page-support').style.display !== 'none'`);
        console.log('  [PASS] history.back() restored #support page.');

        // Forward button
        console.log('  Triggering window.history.forward() ...');
        await evaluate(`window.history.forward()`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        console.log('  [PASS] history.forward() restored #bug-tracker page.');

        // 8. Restricted Access Gates for Unentitled Student B
        console.log('\n====================================================================');
        console.log('  SECTION 4: UNENTITLED STUDENT (B) - RESTRICTED ACCESS GATES       ');
        console.log('====================================================================\n');

        await setCookieHeader(studentBCookie);

        // Load dashboard as Student B
        console.log('Loading /dashboard as Student B (unentitled) ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard?user=b#bug-tracker` });
        await waitForCondition(`document.getElementById('page-rewire-bugs') !== null && document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));

        const bugGateText = await evaluate(`document.getElementById('page-rewire-bugs').innerText`);
        console.log(`  Bug Tracker gate text sample: ${bugGateText.substring(0, 100)} ...`);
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

        // 9. Mobile Viewport (375x667) & Keyboard Interaction
        console.log('\n====================================================================');
        console.log('  SECTION 5: MOBILE VIEWPORT & KEYBOARD INTERACTION (375x667)       ');
        console.log('====================================================================\n');

        await setViewport(375, 667);
        await setCookieHeader(studentACookie);

        console.log('Loading mobile dashboard #support ...');
        await send('Page.navigate', { url: `${siteUrl}/dashboard?user=a#support` });
        await waitForCondition(`document.getElementById('page-support') !== null && document.getElementById('page-support').style.display !== 'none'`);
        await captureScreenshot(path.join(evidenceDir, 'rr_08_mobile_support.png'));

        // Navigate to Bug Tracker on mobile
        console.log('Mobile navigating to Bug Tracker ...');
        await evaluate(`window.cnmNavigateTo('bug-tracker')`);
        await waitForCondition(`document.getElementById('page-rewire-bugs').style.display !== 'none'`);
        const mobileReturnBtn = await evaluate(`document.querySelector('#page-rewire-bugs .cnm-tool-return-bar a') !== null`);
        console.log(`  [PASS] Mobile Bug Tracker visible. Return button present: ${mobileReturnBtn}`);
        if (!mobileReturnBtn) throw new Error('Return button missing on mobile Bug Tracker');
        await captureScreenshot(path.join(evidenceDir, 'rr_09_mobile_bug_tracker.png'));

        // Mobile navigate to RISE Card and verify NO horizontal page overflow
        console.log('Mobile navigating to RISE Card ...');
        await evaluate(`window.cnmNavigateTo('rise-card')`);
        await waitForCondition(`document.getElementById('page-rise-card').style.display !== 'none'`);
        await new Promise(r => setTimeout(r, 400));

        const scrollWidth = await evaluate(`document.documentElement.scrollWidth`);
        const innerWidth = await evaluate(`window.innerWidth`);
        console.log(`  Mobile viewport check: scrollWidth=${scrollWidth}, innerWidth=${innerWidth}`);
        if (scrollWidth > innerWidth + 5) {
            throw new Error(`Mobile horizontal overflow detected! scrollWidth (${scrollWidth}) exceeds innerWidth (${innerWidth})`);
        }
        console.log('  [PASS] Zero horizontal page overflow on mobile RISE Card.');

        const mobileMantraVisible = await evaluate(`(() => {
            const el = document.getElementById('riseCardMantraInput');
            if (!el) return false;
            const rect = el.getBoundingClientRect();
            return rect.width > 0 && rect.left >= 0 && rect.right <= window.innerWidth;
        })()`);
        console.log(`  [PASS] Mobile form controls reachable within viewport: ${mobileMantraVisible}`);
        if (!mobileMantraVisible) throw new Error('Mobile form controls clipped or out of viewport bounds!');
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
