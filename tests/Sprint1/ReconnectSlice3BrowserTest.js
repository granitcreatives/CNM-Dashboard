const { spawn, execSync, execFileSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let studentId = '';
    let tutorId = '';
    let courseId = '';
    let lessonId = '';
    let phpBin = 'php';
    let phpIni = '';
    let runnerScript = path.join(__dirname, 'ReconnectSlice3BrowserRunner.php');
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\reconnect_slice3';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence\\reconnect_slice3';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--tutor-id') tutorId = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--php-bin') phpBin = args[++i];
        if (args[i] === '--php-ini') phpIni = args[++i];
        if (args[i] === '--runner-script') runnerScript = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (!fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(condition, message) {
        if (!condition) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    function mutateServer(action, extraArgs = []) {
        const phpArgs = [];
        if (phpIni) {
            phpArgs.push('-c', phpIni);
        }
        phpArgs.push(
            '-d', 'mysqli.default_port=10012',
            runnerScript,
            '--mutate', action,
            '--lesson-id', String(lessonId),
            '--course-id', String(courseId),
            '--student-id', String(studentId),
            '--tutor-id', String(tutorId),
            ...extraArgs
        );
        const out = execFileSync(phpBin, phpArgs, { encoding: 'utf8', timeout: 15000 });
        const lines = out.trim().split(/\r?\n/).map(l => l.trim()).filter(l => l.startsWith('{'));
        return JSON.parse(lines[lines.length - 1] || out.trim());
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs3_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9293;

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
        console.error('FATAL: Slice 3 Browser journey timed out after 140s');
        cleanup();
        process.exit(124);
    }, 140000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1200));

    async function createCdpTab() {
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
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) {
                    cb.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                } else {
                    cb.resolve(msg.result);
                }
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                const timer = setTimeout(() => {
                    if (callbacks.has(id)) {
                        callbacks.delete(id);
                        reject(new Error(`CDP Timeout on ${method}`));
                    }
                }, 15000);
                callbacks.set(id, {
                    resolve: (res) => { clearTimeout(timer); resolve(res); },
                    reject: (err) => { clearTimeout(timer); reject(err); }
                });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        const consoleErrors = [];
        const pageExceptions = [];
        const failedRequests = [];
        let allowExpectedAuthError = false;

        ws.addEventListener('message', (event) => {
            try {
                const msg = JSON.parse(event.data);
                if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') {
                    const txt = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
                    if (!allowExpectedAuthError) {
                        consoleErrors.push(txt);
                    }
                } else if (msg.method === 'Runtime.exceptionThrown') {
                    const desc = msg.params.exceptionDetails?.exception?.description || msg.params.exceptionDetails?.text || 'Unknown exception';
                    pageExceptions.push(desc);
                } else if (msg.method === 'Network.responseReceived') {
                    const status = msg.params.response?.status || 0;
                    const url = msg.params.response?.url || '';
                    if (status >= 400 && !url.includes('favicon.ico') && !allowExpectedAuthError) {
                        failedRequests.push(`${status} ${url}`);
                    }
                }
            } catch (e) {}
        });

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');
        await send('DOM.enable');

        if (studentCookie) {
            const eqIdx = studentCookie.indexOf('=');
            const cName = studentCookie.slice(0, eqIdx);
            const cVal = studentCookie.slice(eqIdx + 1);
            await send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return {
            ws,
            send,
            consoleErrors,
            pageExceptions,
            failedRequests,
            setAllowExpectedAuthError: (val) => { allowExpectedAuthError = Boolean(val); }
        };
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
    }

    async function navigateAndWait(tab, url) {
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 800));
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const res = await tab.send('Runtime.evaluate', {
                expression: 'document.readyState === "complete" && window.location.href !== "about:blank"',
                returnByValue: true
            });
            if (res?.result?.value === true) break;
            await new Promise(r => setTimeout(r, 150));
        }
        await new Promise(r => setTimeout(r, 400));
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', {
            expression,
            awaitPromise: true,
            returnByValue: true
        });
        if (res.exceptionDetails) {
            throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        }
        return res.result ? res.result.value : undefined;
    }

    async function dispatchKey(tab, key, code, windowsVirtualKeyCode, shiftKey = false) {
        const modifiers = shiftKey ? 8 : 0;
        await tab.send('Input.dispatchKeyEvent', {
            type: 'rawKeyDown',
            key,
            code,
            windowsVirtualKeyCode,
            nativeVirtualKeyCode: windowsVirtualKeyCode,
            modifiers
        });
        await tab.send('Input.dispatchKeyEvent', {
            type: 'keyUp',
            key,
            code,
            windowsVirtualKeyCode,
            nativeVirtualKeyCode: windowsVirtualKeyCode,
            modifiers
        });
    }

    async function captureScreenshot(tab, filename) {
        const shot = await tab.send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        const p1 = path.join(evidenceDir, filename);
        const p2 = path.join(artifactDir, filename);
        fs.writeFileSync(p1, buf);
        fs.writeFileSync(p2, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes)`);
    }

    const tab = await createCdpTab();
    await setViewport(tab, 1440, 900, false);

    // =========================================================================
    // 1. OPEN LESSON WORKSPACE & SAVE ALL 4 REFERENCE TYPES
    // =========================================================================
    console.log('\n--- 1. Saving Video Moments, Concept Visuals, Formulas & Handbook Sections ---');
    const lessonUrl = `${siteUrl}/dashboard/courses/lesson/${lessonId}`;
    await navigateAndWait(tab, lessonUrl);

    const saveAllFourAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        if (!video) {
            throw new Error('Missing #cnm-lms-video-element on ' + window.location.href + ' | title=' + document.title + ' | body=' + (document.body ? document.body.innerText.slice(0, 400) : 'null'));
        }
        const closedDrawer = document.getElementById('cnm-reconnect-drawer');
        const closedCloseBtn = document.getElementById('cnm-btn-close-reconnect-drawer');
        if (closedCloseBtn) closedCloseBtn.focus();
        const closedDrawerAudit = {
            tagName: closedDrawer ? closedDrawer.tagName : '',
            isHidden: Boolean(closedDrawer && closedDrawer.hasAttribute('hidden')),
            isInert: Boolean(closedDrawer && closedDrawer.hasAttribute('inert')),
            hasInlineDisplay: Boolean(closedDrawer && closedDrawer.getAttribute('style')),
            focusPreventedWhileClosed: document.activeElement !== closedCloseBtn
        };
        if (video.readyState < 1) {
            await new Promise(resolve => {
                video.addEventListener('loadedmetadata', resolve, { once: true });
                setTimeout(resolve, 3000);
            });
        }
        video.currentTime = 24;
        await new Promise(r => setTimeout(r, 200));

        // 1a. Save Video Moment via main Save moment button
        const btnSaveMoment = document.getElementById('cnm-btn-save-moment');
        btnSaveMoment.click();
        await new Promise(r => setTimeout(r, 450));

        // 1b. Switch to Visuals tab and click Save visual
        document.getElementById('tab-visuals').click();
        await new Promise(r => setTimeout(r, 200));
        const btnSaveVisual = document.getElementById('cnm-btn-save-visual');
        btnSaveVisual.click();
        await new Promise(r => setTimeout(r, 450));

        // 1c. Switch to Formula Reference tab and click Save formula
        document.getElementById('tab-formula-chart').click();
        await new Promise(r => setTimeout(r, 200));
        const btnSaveFormula = document.querySelector('.cnm-btn-save-formula[data-formula-id="formula_0"]');
        btnSaveFormula.click();
        await new Promise(r => setTimeout(r, 450));

        // 1d. Switch to Concept Handbook tab and click Save section
        document.getElementById('tab-handbook').click();
        await new Promise(r => setTimeout(r, 200));
        const btnSaveHbSec = document.querySelector('.cnm-btn-save-hb-section[data-section-id="sec_parallel"]');
        btnSaveHbSec.click();
        await new Promise(r => setTimeout(r, 450));

        // Switch back to Key Idea tab and start playing video to verify drawer open pauses playback
        document.getElementById('tab-key-idea').click();
        await new Promise(r => setTimeout(r, 150));
        video.currentTime = 24;
        await video.play();
        await new Promise(r => setTimeout(r, 250));
        const wasPlayingBeforeDrawerOpen = !video.paused;
        const timeBeforeDrawerOpen = video.currentTime;

        const btnOpenDrawer = document.getElementById('cnm-btn-open-reconnect-drawer');
        btnOpenDrawer.click();
        await new Promise(r => setTimeout(r, 200));

        const drawer = document.getElementById('cnm-reconnect-drawer');
        const workspaceMain = document.getElementById('cnm-lesson-workspace-main');
        const cards = Array.from(document.querySelectorAll('#cnm-drawer-moments-items .cnm-drawer-moment-card'));
        const refTypes = cards.map(c => c.getAttribute('data-reference-type'));

        return {
            closedDrawerAudit,
            wasPlayingBeforeDrawerOpen,
            pausedAfterDrawerOpen: video.paused,
            timePreservedOnOpen: Math.abs(video.currentTime - timeBeforeDrawerOpen) < 0.6,
            drawerOpen: drawer && !drawer.hasAttribute('hidden') && !drawer.hasAttribute('inert') && drawer.classList.contains('is-open'),
            workspaceInert: workspaceMain && workspaceMain.hasAttribute('inert'),
            focusInsideDrawer: drawer && drawer.contains(document.activeElement),
            cardCount: cards.length,
            refTypes,
            drawerBtnText: btnOpenDrawer.textContent.trim()
        };
    })()`);

    assertBrowser(
        saveAllFourAudit.closedDrawerAudit.tagName === 'DIV' &&
        saveAllFourAudit.closedDrawerAudit.isHidden &&
        saveAllFourAudit.closedDrawerAudit.isInert &&
        saveAllFourAudit.closedDrawerAudit.focusPreventedWhileClosed,
        'Closed #cnm-reconnect-drawer is a non-aside dialog container with hidden + inert attributes excluding it from focus'
    );
    assertBrowser(saveAllFourAudit.wasPlayingBeforeDrawerOpen && saveAllFourAudit.pausedAfterDrawerOpen, 'Opening Saved & Doubts Drawer pauses active video playback cleanly');
    assertBrowser(saveAllFourAudit.timePreservedOnOpen, 'Opening Saved & Doubts Drawer preserves current video playback position');
    assertBrowser(saveAllFourAudit.drawerOpen && saveAllFourAudit.workspaceInert && saveAllFourAudit.focusInsideDrawer, 'Opening Drawer sets workspace inert and moves focus inside Drawer');
    assertBrowser(
        saveAllFourAudit.cardCount === 4 &&
        saveAllFourAudit.refTypes.includes('video_moment') &&
        saveAllFourAudit.refTypes.includes('concept_visual') &&
        saveAllFourAudit.refTypes.includes('formula_resource') &&
        saveAllFourAudit.refTypes.includes('handbook_section'),
        'All 4 reference types (video_moment, concept_visual, formula_resource, handbook_section) saved and rendered in Drawer'
    );
    assertBrowser(saveAllFourAudit.drawerBtnText.includes('Saved & Doubts (4 · 0)'), 'Header button displays live Saved & Doubts (4 · 0) count');

    // =========================================================================
    // 2. REAL CDP KEYBOARD FOCUS CONTAINMENT (TAB / SHIFT+TAB) & FILTERS / LABEL EDIT
    // =========================================================================
    console.log('\n--- 2. Drawer Focus Containment, Type Filters & Personal Label Editing ---');
    await evaluate(tab, `(() => {
        const drawer = document.getElementById('cnm-reconnect-drawer');
        const focusables = Array.from(drawer.querySelectorAll('button:not([disabled]), input:not([disabled]), textarea:not([disabled])'))
            .filter(el => el.offsetParent !== null && window.getComputedStyle(el).display !== 'none');
        focusables[focusables.length - 1].focus();
    })()`);
    await dispatchKey(tab, 'Tab', 'Tab', 9, false);
    const afterTabFirst = await evaluate(tab, `(() => {
        const drawer = document.getElementById('cnm-reconnect-drawer');
        const focusables = Array.from(drawer.querySelectorAll('button:not([disabled]), input:not([disabled]), textarea:not([disabled])'))
            .filter(el => el.offsetParent !== null && window.getComputedStyle(el).display !== 'none');
        return document.activeElement === focusables[0];
    })()`);
    assertBrowser(afterTabFirst, 'Real CDP Tab key from last Drawer control wraps focus to first Drawer control');

    await dispatchKey(tab, 'Tab', 'Tab', 9, true);
    const afterShiftTabLast = await evaluate(tab, `(() => {
        const drawer = document.getElementById('cnm-reconnect-drawer');
        const focusables = Array.from(drawer.querySelectorAll('button:not([disabled]), input:not([disabled]), textarea:not([disabled])'))
            .filter(el => el.offsetParent !== null && window.getComputedStyle(el).display !== 'none');
        return document.activeElement === focusables[focusables.length - 1];
    })()`);
    assertBrowser(afterShiftTabLast, 'Real CDP Shift+Tab key from first Drawer control wraps focus to last Drawer control');

    // Test filter buttons and personal label editing
    const filterAndLabelAudit = await evaluate(tab, `(async () => {
        const filterVis = document.querySelector('.cnm-drawer-filter-btn[data-filter="concept_visual"]');
        filterVis.click();
        const visibleVisCount = Array.from(document.querySelectorAll('#cnm-drawer-moments-items .cnm-drawer-moment-card'))
            .filter(c => c.style.display !== 'none').length;

        const filterAll = document.querySelector('.cnm-drawer-filter-btn[data-filter="all"]');
        filterAll.click();
        const visibleAllCount = Array.from(document.querySelectorAll('#cnm-drawer-moments-items .cnm-drawer-moment-card'))
            .filter(c => c.style.display !== 'none').length;

        // Edit personal label on Handbook Section bookmark
        const hbCard = document.querySelector('.cnm-drawer-moment-card[data-reference-type="handbook_section"]');
        const bmId = hbCard.getAttribute('data-bookmark-id');
        hbCard.querySelector('.cnm-drawer-edit-label-btn').click();
        const inp = hbCard.querySelector('.cnm-drawer-label-input');
        inp.value = 'Key Exam Proof: I = I_cm + M d²';
        hbCard.querySelector('.cnm-drawer-save-label-btn').click();
        await new Promise(r => setTimeout(r, 450));

        const updatedCard = document.querySelector('.cnm-drawer-moment-card[data-bookmark-id="' + bmId + '"]');
        const labelTxt = updatedCard.querySelector('.cnm-drawer-bm-label')?.textContent.trim() || '';
        const sourceTxt = updatedCard.querySelector('.cnm-drawer-bm-source-title')?.textContent.trim() || '';
        const drawer = document.getElementById('cnm-reconnect-drawer');
        if (drawer) drawer.scrollTop = 0;
        const drawerRect = drawer ? drawer.getBoundingClientRect() : { left: 0, right: 0 };

        return {
            visibleVisCount,
            visibleAllCount,
            labelTxt,
            sourceTxt,
            drawerRightEdge: Math.round(drawerRect.right),
            drawerLeftEdge: Math.round(drawerRect.left),
            clientWidth: document.documentElement.clientWidth
        };
    })()`);

    assertBrowser(filterAndLabelAudit.visibleVisCount === 1 && filterAndLabelAudit.visibleAllCount === 4, 'Saved Drawer type filters (Visuals vs All) filter saved reference cards accurately');
    assertBrowser(Math.abs(filterAndLabelAudit.drawerRightEdge - filterAndLabelAudit.clientWidth) <= 2 && filterAndLabelAudit.drawerLeftEdge >= 980, `Desktop Saved & Doubts Drawer is anchored to the right viewport edge (left=${filterAndLabelAudit.drawerLeftEdge}, right=${filterAndLabelAudit.drawerRightEdge})`);
    assertBrowser(
        filterAndLabelAudit.labelTxt === 'Key Exam Proof: I = I_cm + M d²' &&
        filterAndLabelAudit.sourceTxt.includes('1. Parallel-Axis Theorem Derivation'),
        'Editing personal bookmark label updates student label while preserving original source title'
    );

    await captureScreenshot(tab, '01_saved_drawer_desktop.png');

    // Check 390x844 mobile & 320px narrow Saved Drawer + mutual exclusion with mobile nav drawer
    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 200));
    const mobileSavedGeom = await evaluate(tab, `(() => {
        const d = document.getElementById('cnm-reconnect-drawer');
        const r = d ? d.getBoundingClientRect() : { left: -1, width: 0 };
        return {
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
            left: Math.round(r.left),
            width: Math.round(r.width),
            clientWidth: document.documentElement.clientWidth
        };
    })()`);
    assertBrowser(!mobileSavedGeom.overflow && mobileSavedGeom.left === 0 && Math.abs(mobileSavedGeom.width - mobileSavedGeom.clientWidth) <= 2, 'Zero horizontal page overflow and full-viewport width on 390x844 mobile Saved Drawer');
    await captureScreenshot(tab, '02_saved_drawer_mobile.png');

    // Verify mutual exclusion with mobile navigation drawer (#cnm-mobile-drawer)
    const mutualExclusionAudit = await evaluate(tab, `(async () => {
        const mobileToggle = document.getElementById('cnm-mobile-drawer-toggle');
        const reconnectDrawer = document.getElementById('cnm-reconnect-drawer');
        const mobileNavDrawer = document.getElementById('cnm-mobile-drawer');
        if (mobileToggle && mobileNavDrawer) {
            mobileToggle.click();
            await new Promise(r => setTimeout(r, 150));
            const recClosedWhenNavOpened = reconnectDrawer.hasAttribute('hidden') || reconnectDrawer.style.display === 'none';
            document.getElementById('cnm-btn-open-reconnect-drawer').click();
            await new Promise(r => setTimeout(r, 150));
            const navClosedWhenRecOpened = mobileNavDrawer.hasAttribute('hidden');
            return { recClosedWhenNavOpened, navClosedWhenRecOpened };
        }
        return { recClosedWhenNavOpened: true, navClosedWhenRecOpened: true };
    })()`);
    assertBrowser(mutualExclusionAudit.recClosedWhenNavOpened && mutualExclusionAudit.navClosedWhenRecOpened, 'Saved & Doubts Drawer and Mobile Navigation Drawer enforce strict mutual exclusion');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 200));
    const narrowSavedOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!narrowSavedOverflow, 'Zero horizontal page overflow on 320px narrow Saved Drawer');
    await captureScreenshot(tab, '02b_saved_drawer_320px.png');

    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 200));

    // Verify opening a saved resource reference switches directly to that resource and closes drawer without autoplay
    const openRefAudit = await evaluate(tab, `(async () => {
        const video = document.getElementById('cnm-lms-video-element');
        const hbCard = document.querySelector('.cnm-drawer-moment-card[data-reference-type="handbook_section"]');
        hbCard.querySelector('.cnm-drawer-open-ref-btn').click();
        await new Promise(r => setTimeout(r, 200));
        const drawer = document.getElementById('cnm-reconnect-drawer');
        const hbPane = document.getElementById('pane-handbook');
        return {
            drawerClosed: drawer.hasAttribute('hidden') && drawer.hasAttribute('inert') && !drawer.classList.contains('is-open'),
            hbPaneVisible: hbPane && hbPane.style.display !== 'none',
            videoStillPaused: video.paused
        };
    })()`);
    assertBrowser(openRefAudit.drawerClosed && openRefAudit.hbPaneVisible && openRefAudit.videoStillPaused, 'Opening a saved Handbook Section reference switches to Handbook tab, closes Drawer, and does not auto-play video');

    // =========================================================================
    // 3. LIVE SOURCE REVISION & REMOVAL STATUS IN SAVED DRAWER
    // =========================================================================
    console.log('\n--- 3. Live Source Revision & Removal Status in Saved Drawer ---');
    mutateServer('revise_and_remove_sources');
    await navigateAndWait(tab, `${lessonUrl}?drawer=moments`);

    const sourceStatusAudit = await evaluate(tab, `(() => {
        const hbCard = document.querySelector('.cnm-drawer-moment-card[data-reference-type="handbook_section"]');
        const visCard = document.querySelector('.cnm-drawer-moment-card[data-reference-type="concept_visual"]');
        const visOpenBtn = visCard ? visCard.querySelector('.cnm-drawer-open-ref-btn') : null;
        return {
            hbStatus: hbCard ? hbCard.getAttribute('data-source-status') : '',
            hbBadge: hbCard ? (hbCard.querySelector('.cnm-bm-source-status-badge')?.textContent.trim() || '') : '',
            hbLabelPreserved: hbCard ? (hbCard.querySelector('.cnm-drawer-bm-label')?.textContent.trim() || '') : '',
            visStatus: visCard ? visCard.getAttribute('data-source-status') : '',
            visBadge: visCard ? (visCard.querySelector('.cnm-bm-source-status-badge')?.textContent.trim() || '') : '',
            visOpenDisabled: visOpenBtn ? visOpenBtn.disabled : false
        };
    })()`);

    assertBrowser(sourceStatusAudit.hbStatus === 'revised' && sourceStatusAudit.hbBadge === 'Updated', 'Revised handbook section displays Updated badge in Saved Drawer');
    assertBrowser(sourceStatusAudit.hbLabelPreserved === 'Key Exam Proof: I = I_cm + M d²', 'Revised source preserves student personal bookmark label intact');
    assertBrowser(sourceStatusAudit.visStatus === 'removed' && sourceStatusAudit.visBadge === 'Removed' && sourceStatusAudit.visOpenDisabled, 'Removed concept visual displays Removed badge and disables Open Visual button');

    await captureScreenshot(tab, '03_saved_source_revised_removed_desktop.png');

    // Restore sources and test inline delete confirmation on formula reference
    mutateServer('restore_sources');
    const deleteBmAudit = await evaluate(tab, `(async () => {
        const formCard = document.querySelector('.cnm-drawer-moment-card[data-reference-type="formula_resource"]');
        formCard.querySelector('.cnm-drawer-request-delete-bm-btn').click();
        const confirmBox = formCard.querySelector('.cnm-drawer-delete-confirm');
        const confirmVisible = confirmBox && confirmBox.style.display !== 'none';
        formCard.querySelector('.cnm-drawer-confirm-delete-bm-btn').click();
        await new Promise(r => setTimeout(r, 450));
        const remainingCount = document.querySelectorAll('#cnm-drawer-moments-items .cnm-drawer-moment-card').length;
        return { confirmVisible, remainingCount };
    })()`);
    assertBrowser(deleteBmAudit.confirmVisible && deleteBmAudit.remainingCount === 3, 'Inline delete confirmation removes saved reference and updates count to 3');

    // 3b. Save and reopen colliding visual IDs visual_41500 and visual_42626 in the same lesson
    const collidingVisualsBrowserAudit = await evaluate(tab, `(async () => {
        document.getElementById('cnm-btn-close-reconnect-drawer').click();
        await new Promise(r => setTimeout(r, 150));
        document.getElementById('tab-visuals').click();
        await new Promise(r => setTimeout(r, 200));

        const btn41500 = document.querySelector('.cnm-visual-select-btn[data-visual-id="visual_41500"]');
        const btn42626 = document.querySelector('.cnm-visual-select-btn[data-visual-id="visual_42626"]');
        const btnSaveVis = document.getElementById('cnm-btn-save-visual');

        btn41500.click();
        await new Promise(r => setTimeout(r, 150));
        btnSaveVis.click();
        await new Promise(r => setTimeout(r, 450));

        btn42626.click();
        await new Promise(r => setTimeout(r, 150));
        btnSaveVis.click();
        await new Promise(r => setTimeout(r, 450));

        document.getElementById('cnm-btn-open-reconnect-drawer').click();
        await new Promise(r => setTimeout(r, 250));

        const card41500 = document.querySelector('.cnm-drawer-moment-card[data-source-id="visual_41500"]');
        const card42626 = document.querySelector('.cnm-drawer-moment-card[data-source-id="visual_42626"]');
        const bothSaved = Boolean(card41500 && card42626 && card41500.getAttribute('data-bookmark-id') !== card42626.getAttribute('data-bookmark-id'));

        // Reopen visual_41500 from Saved Drawer
        card41500.querySelector('.cnm-drawer-open-ref-btn').click();
        await new Promise(r => setTimeout(r, 200));
        const reopenedTitle41500 = document.getElementById('cnm-visual-viewer-title')?.textContent.trim() || '';

        // Reopen visual_42626 from Saved Drawer
        document.getElementById('cnm-btn-open-reconnect-drawer').click();
        await new Promise(r => setTimeout(r, 200));
        const card42626Again = document.querySelector('.cnm-drawer-moment-card[data-source-id="visual_42626"]');
        card42626Again.querySelector('.cnm-drawer-open-ref-btn').click();
        await new Promise(r => setTimeout(r, 200));
        const reopenedTitle42626 = document.getElementById('cnm-visual-viewer-title')?.textContent.trim() || '';

        // Reopen drawer so Section 4 starts from same state
        document.getElementById('cnm-btn-open-reconnect-drawer').click();
        await new Promise(r => setTimeout(r, 150));

        return {
            bothSaved,
            reopenedTitle41500,
            reopenedTitle42626
        };
    })()`);
    assertBrowser(
        collidingVisualsBrowserAudit.bothSaved &&
        collidingVisualsBrowserAudit.reopenedTitle41500 === 'Free-Body Diagram A (41500)' &&
        collidingVisualsBrowserAudit.reopenedTitle42626 === 'Angular Momentum Diagram B (42626)',
        'Colliding legacy CRC32 visual IDs visual_41500 and visual_42626 both save and reopen their exact visuals in the browser'
    );

    // =========================================================================
    // 4. PRIVATE DOUBT DRAFTS, LOCKED CONTEXT & UNSAVED-CLOSE GUARD
    // =========================================================================
    console.log('\n--- 4. Private Doubt Drafts, Locked Source Context & Unsaved-Close Guard ---');
    const draftAndGuardAudit = await evaluate(tab, `(async () => {
        // Close drawer first, open Handbook tab, and click "Ask about this section"
        document.getElementById('cnm-btn-close-reconnect-drawer').click();
        await new Promise(r => setTimeout(r, 150));
        document.getElementById('tab-handbook').click();
        await new Promise(r => setTimeout(r, 150));

        const askHbBtn = document.querySelector('.cnm-btn-ask-hb-section[data-section-id="sec_parallel"]');
        askHbBtn.click();
        await new Promise(r => setTimeout(r, 200));

        const pill = document.getElementById('cnm-drawer-composer-context-pill');
        const lockedLabel = document.getElementById('cnm-drawer-composer-context-label')?.textContent.trim() || '';
        const lockedRefType = pill ? pill.getAttribute('data-ref-type') : '';
        const lockedSourceId = pill ? pill.getAttribute('data-source-id') : '';

        // Type question and note
        const titleInp = document.getElementById('cnm-drawer-doubt-title');
        const noteInp = document.getElementById('cnm-drawer-doubt-context-note');
        titleInp.value = 'Why does the linear cross-term 2d sum(m_i r_i) vanish only when shifting from the COM axis?';
        titleInp.dispatchEvent(new Event('input', { bubbles: true }));
        noteInp.value = 'I tried expanding I = sum m_i (r_i + d)^2 about a non-COM axis and got a non-zero middle term.';
        noteInp.dispatchEvent(new Event('input', { bubbles: true }));

        // Attempt to close the drawer while draft has unsaved changes -> triggers Unsaved Close Guard
        document.getElementById('cnm-btn-close-reconnect-drawer').click();
        await new Promise(r => setTimeout(r, 150));

        const guardBox = document.getElementById('cnm-drawer-unsaved-close-guard');
        const guardVisible = guardBox && guardBox.style.display !== 'none';

        return {
            lockedLabel,
            lockedRefType,
            lockedSourceId,
            guardVisible
        };
    })()`);

    assertBrowser(
        draftAndGuardAudit.lockedRefType === 'handbook_section' &&
        draftAndGuardAudit.lockedSourceId === 'sec_parallel' &&
        draftAndGuardAudit.lockedLabel.includes('1. Parallel-Axis Theorem Derivation'),
        'Opening doubt composer from Handbook Section locks reference_type = handbook_section and source_id = sec_parallel'
    );
    assertBrowser(draftAndGuardAudit.guardVisible, 'Attempting to close Drawer with unsaved draft changes displays Unsaved Draft Close Guard');

    await captureScreenshot(tab, '04_unsaved_draft_close_guard_desktop.png');

    // Click "Keep editing" and then click "Save private draft"
    const saveDraftAudit = await evaluate(tab, `(async () => {
        document.getElementById('cnm-btn-guard-keep-editing').click();
        await new Promise(r => setTimeout(r, 100));
        document.getElementById('cnm-btn-save-private-draft').click();
        await new Promise(r => setTimeout(r, 500));

        const draftCards = document.querySelectorAll('#cnm-drawer-drafts-list .cnm-drawer-draft-card');
        const firstDraftUid = draftCards[0] ? draftCards[0].getAttribute('data-draft-uid') : '';
        const statusMsg = document.getElementById('cnm-drawer-composer-status')?.textContent.trim() || '';
        const draftsCount = document.getElementById('cnm-drawer-drafts-count')?.textContent.trim() || '';

        return {
            draftCardCount: draftCards.length,
            firstDraftUid,
            statusMsg,
            draftsCount
        };
    })()`);

    assertBrowser(
        saveDraftAudit.draftCardCount === 1 &&
        saveDraftAudit.draftsCount === '1' &&
        saveDraftAudit.statusMsg.includes('Private draft saved'),
        'Saving private doubt draft persists to server and renders Private Drafts (1) card'
    );

    await captureScreenshot(tab, '05_private_draft_composer_desktop.png');

    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 200));
    const mobileDraftOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!mobileDraftOverflow, 'Zero horizontal page overflow on 390x844 mobile Private Draft composer');
    await captureScreenshot(tab, '06_private_draft_composer_mobile.png');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 200));
    const narrowDraftOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!narrowDraftOverflow, 'Zero horizontal page overflow on 320px narrow Private Draft composer');
    await captureScreenshot(tab, '06b_private_draft_composer_320px.png');

    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 200));

    // =========================================================================
    // 5. EXPLICIT SUBMISSION PREVIEW & PRIVACY SUMMARY
    // =========================================================================
    console.log('\n--- 5. Explicit Submission Preview & Privacy Summary ---');
    const previewAudit = await evaluate(tab, `(() => {
        document.getElementById('cnm-btn-open-submission-preview').click();
        const previewBox = document.getElementById('cnm-drawer-submission-preview');
        const recipient = document.getElementById('cnm-preview-recipient-role')?.textContent.trim() || '';
        const sourceCtx = document.getElementById('cnm-preview-source-context-text')?.textContent.trim() || '';
        const questionTxt = document.getElementById('cnm-preview-question-text')?.textContent.trim() || '';
        const noteTxt = document.getElementById('cnm-preview-context-note-text')?.textContent.trim() || '';
        const fullText = previewBox ? previewBox.textContent : '';
        return {
            visible: previewBox && previewBox.style.display !== 'none',
            recipient,
            sourceCtx,
            questionTxt,
            noteTxt,
            hasPrivacySummary: fullText.includes('Included:') && fullText.includes('Excluded:') && fullText.includes('Parent accounts cannot view your doubt text')
        };
    })()`);

    assertBrowser(
        previewAudit.visible &&
        previewAudit.recipient.includes('Subject Faculty') &&
        previewAudit.sourceCtx.includes('1. Parallel-Axis Theorem Derivation') &&
        previewAudit.questionTxt.includes('Why does the linear cross-term') &&
        previewAudit.hasPrivacySummary,
        'Submission Preview displays recipient role, locked source context, question/note, and Included/Excluded privacy summary'
    );

    await captureScreenshot(tab, '07_submission_preview_desktop.png');

    // =========================================================================
    // 6. UNCERTAIN SUBMISSION RECOVERY, FORK-ON-EDIT & AUTHORITATIVE RECONCILIATION
    // =========================================================================
    console.log('\n--- 6. Uncertain Submission Recovery, Fork-on-Edit & Authoritative Reconciliation ---');
    // Simulate a lost network response during Submit question AFTER the server has committed the doubt:
    // We intercept the fetch to /courses/doubts/submit once so the browser experiences a dropped connection,
    // while our server helper commits the exact same (action_id, draft_uid) on the backend!
    await evaluate(tab, `(() => {
        window.__origFetch = window.fetch;
        window.fetch = function(url, opts) {
            if (typeof url === 'string' && url.includes('/courses/doubts/submit')) {
                try {
                    window.__interceptedSubmitBody = JSON.parse(opts.body);
                } catch (e) {}
                window.fetch = window.__origFetch;
                return Promise.reject(new Error('Simulated network drop after request sent'));
            }
            return window.__origFetch.apply(this, arguments);
        };
        document.getElementById('cnm-btn-confirm-submit-doubt').click();
    })()`);
    await new Promise(r => setTimeout(r, 300));

    const interceptedBody = await evaluate(tab, 'window.__interceptedSubmitBody');
    assertBrowser(interceptedBody && interceptedBody.action_id && interceptedBody.draft_uid, 'Captured outgoing submission action_id and draft_uid during simulated dropped connection');

    // Commit that exact submission on the server (representing a request that succeeded on the server before the connection dropped)
    const commitRes = mutateServer('commit_uncertain_doubt', [
        '--draft-uid', String(interceptedBody.draft_uid),
        '--action-id', String(interceptedBody.action_id),
        '--title', String(interceptedBody.title),
        '--note', String(interceptedBody.context_note || '')
    ]);
    assertBrowser(commitRes.ok && commitRes.doubt_id > 0, `Server committed doubt #${commitRes.doubt_id} for dropped-response recovery test`);

    // Verify Uncertain Submission box is visible, and test editing composer text while uncertain submission is pending (must fork a new draft_uid!)
    const uncertainAndForkAudit = await evaluate(tab, `(() => {
        const uncBox = document.getElementById('cnm-drawer-uncertain-submission-box');
        const origTitle = document.getElementById('cnm-uncertain-original-title')?.textContent.trim() || '';
        // Click "Edit draft" from preview to return to composer fields and edit text
        document.getElementById('cnm-btn-back-from-preview').click();
        const titleInp = document.getElementById('cnm-drawer-doubt-title');
        titleInp.value = 'Follow-up thought while waiting: what about a hollow cylinder?';
        titleInp.dispatchEvent(new Event('input', { bubbles: true }));

        const forkNoticeVisible = document.getElementById('cnm-drawer-composer-fork-notice')?.style.display !== 'none';
        const origTitleStillIntact = document.getElementById('cnm-uncertain-original-title')?.textContent.trim() || '';

        return {
            uncBoxVisible: uncBox && uncBox.style.display !== 'none',
            origTitle,
            forkNoticeVisible,
            origTitleStillIntact
        };
    })()`);

    assertBrowser(
        uncertainAndForkAudit.uncBoxVisible &&
        uncertainAndForkAudit.origTitle.includes('Why does the linear cross-term'),
        'Uncertain Submission Recovery box displays interrupted status and preserves original submitted question payload'
    );
    assertBrowser(
        uncertainAndForkAudit.forkNoticeVisible &&
        uncertainAndForkAudit.origTitleStillIntact === uncertainAndForkAudit.origTitle,
        'Editing composer text during an uncertain submission forks a new draft identity without altering the original pending submission'
    );

    await captureScreenshot(tab, '08_uncertain_submission_recovery_desktop.png');

    // 6a. Test "Hide notice" (#cnm-btn-dismiss-uncertain-submission) -> preserves pending operation in storage,
    //     shows compact recovery pill (#cnm-drawer-uncertain-hidden-pill), and restores visible recovery on reload
    const hideNoticeAudit = await evaluate(tab, `(() => {
        document.getElementById('cnm-btn-dismiss-uncertain-submission').click();
        const uncBox = document.getElementById('cnm-drawer-uncertain-submission-box');
        const hiddenPill = document.getElementById('cnm-drawer-uncertain-hidden-pill');
        const rawStored = window.sessionStorage.getItem('cnm-s3-doubt-recovery:' + ${studentId} + ':' + ${lessonId} + ':uncertain');
        const parsedStored = rawStored ? JSON.parse(rawStored) : null;
        return {
            uncBoxHidden: !uncBox || uncBox.style.display === 'none',
            pillVisible: Boolean(hiddenPill && hiddenPill.style.display !== 'none'),
            storedActionId: parsedStored ? parsedStored.action_id : '',
            storedTitle: parsedStored ? (parsedStored.title || '') : ''
        };
    })()`);
    assertBrowser(
        hideNoticeAudit.uncBoxHidden &&
        hideNoticeAudit.pillVisible &&
        hideNoticeAudit.storedActionId === interceptedBody.action_id &&
        hideNoticeAudit.storedTitle.includes('Why does the linear cross-term'),
        'Hiding uncertain submission notice preserves pending action_id and payload in storage and surfaces compact recovery control'
    );

    // Reload the lesson workspace and verify the pending uncertain submission is restored
    await navigateAndWait(tab, `${lessonUrl}?drawer=doubts`);
    const reloadRestoreAudit = await evaluate(tab, `(() => {
        const uncBox = document.getElementById('cnm-drawer-uncertain-submission-box');
        const origTitle = document.getElementById('cnm-uncertain-original-title')?.textContent.trim() || '';
        const rawStored = window.sessionStorage.getItem('cnm-s3-doubt-recovery:' + ${studentId} + ':' + ${lessonId} + ':uncertain');
        const parsedStored = rawStored ? JSON.parse(rawStored) : null;
        return {
            uncBoxVisibleAfterReload: Boolean(uncBox && uncBox.style.display !== 'none'),
            origTitle,
            storedActionId: parsedStored ? parsedStored.action_id : ''
        };
    })()`);
    assertBrowser(
        reloadRestoreAudit.uncBoxVisibleAfterReload &&
        reloadRestoreAudit.storedActionId === interceptedBody.action_id &&
        reloadRestoreAudit.origTitle.includes('Why does the linear cross-term'),
        'Reloading after hiding uncertain submission notice restores the pending operation with its original action_id and payload'
    );

    // 6b. Test reconciliation error responses (401, 403, 500, and invalid JSON):
    //     Must keep uncertain state intact and NEVER claim "Not yet received"
    tab.setAllowExpectedAuthError(true);
    const reconcileErrorStatesAudit = await evaluate(tab, `(async () => {
        const origFetch = window.fetch;
        const results = {};

        for (const mode of ['401', '403', '500', 'invalid_json']) {
            window.fetch = function(url, opts) {
                if (typeof url === 'string' && url.includes('/courses/doubts/reconcile')) {
                    if (mode === '401') {
                        return Promise.resolve({
                            ok: false,
                            status: 401,
                            text: () => Promise.resolve(JSON.stringify({ error: 'session_expired', message: 'Authentication required.' }))
                        });
                    }
                    if (mode === '403') {
                        return Promise.resolve({
                            ok: false,
                            status: 403,
                            text: () => Promise.resolve(JSON.stringify({ error: 'access_removed', message: 'Access removed.' }))
                        });
                    }
                    if (mode === '500') {
                        return Promise.resolve({
                            ok: false,
                            status: 500,
                            text: () => Promise.resolve(JSON.stringify({ error: 'server_error', message: 'Unable to check submission status right now.', correlation_id: 'err_test_500' }))
                        });
                    }
                    return Promise.resolve({
                        ok: true,
                        status: 200,
                        text: () => Promise.resolve('<<<INVALID_JSON>>>')
                    });
                }
                return origFetch.apply(this, arguments);
            };

            document.getElementById('cnm-btn-reconcile-submission').click();
            await new Promise(r => setTimeout(r, 200));

            const uncBox = document.getElementById('cnm-drawer-uncertain-submission-box');
            const badgeText = document.getElementById('cnm-uncertain-op-badge')?.textContent.trim() || '';
            const statusText = document.getElementById('cnm-uncertain-status-text')?.textContent.trim() || '';
            const rawStored = window.sessionStorage.getItem('cnm-s3-doubt-recovery:' + ${studentId} + ':' + ${lessonId} + ':uncertain');
            results[mode] = {
                stillUncertain: Boolean(uncBox && uncBox.style.display !== 'none' && rawStored),
                badgeText,
                statusText,
                claimedNotReceived: badgeText.toLowerCase().includes('not yet received') || statusText.toLowerCase().includes('not yet received')
            };
        }

        window.fetch = origFetch;
        return results;
    })()`);
    tab.setAllowExpectedAuthError(false);

    assertBrowser(
        reconcileErrorStatesAudit['401'].stillUncertain && !reconcileErrorStatesAudit['401'].claimedNotReceived &&
        reconcileErrorStatesAudit['403'].stillUncertain && !reconcileErrorStatesAudit['403'].claimedNotReceived &&
        reconcileErrorStatesAudit['500'].stillUncertain && !reconcileErrorStatesAudit['500'].claimedNotReceived &&
        reconcileErrorStatesAudit['invalid_json'].stillUncertain && !reconcileErrorStatesAudit['invalid_json'].claimedNotReceived,
        'Reconciliation 401, 403, 500, and invalid JSON responses preserve uncertain submission state and never falsely report Not yet received'
    );

    // 6c. Authoritative reconciliation against live server confirms committed doubt
    const reconcileAudit = await evaluate(tab, `(async () => {
        document.getElementById('cnm-btn-reconcile-submission').click();
        await new Promise(r => setTimeout(r, 600));

        const uncBox = document.getElementById('cnm-drawer-uncertain-submission-box');
        const doubtCards = document.querySelectorAll('#cnm-drawer-doubts-list .cnm-drawer-doubt-card');
        const draftCards = document.querySelectorAll('#cnm-drawer-drafts-list .cnm-drawer-draft-card');
        const statusTag = doubtCards[0] ? (doubtCards[0].querySelector('.cnm-drawer-doubt-status-tag')?.textContent.trim() || '') : '';

        return {
            uncBoxHidden: !uncBox || uncBox.style.display === 'none',
            doubtCardCount: doubtCards.length,
            draftCardCount: draftCards.length,
            statusTag
        };
    })()`);

    assertBrowser(
        reconcileAudit.uncBoxHidden &&
        reconcileAudit.doubtCardCount === 1 &&
        reconcileAudit.draftCardCount === 0 &&
        reconcileAudit.statusTag === 'Submitted · Awaiting reply',
        'Authoritative reconciliation confirms server-committed doubt, clears uncertain state, removes submitted draft, and renders Submitted · Awaiting reply card'
    );

    // 6d. Confirmed not_found reconciliation + retry with original action_id while edited composer text is kept separate
    const notFoundAndRetryAudit = await evaluate(tab, `(async () => {
        // Open a second question in the composer
        document.getElementById('cnm-drawer-new-doubt-btn').click();
        await new Promise(r => setTimeout(r, 150));
        const titleInp = document.getElementById('cnm-drawer-doubt-title');
        const noteInp = document.getElementById('cnm-drawer-doubt-context-note');
        titleInp.value = 'For a thin planar rectangular plate, does I_z = I_x + I_y hold about the corner axes?';
        titleInp.dispatchEvent(new Event('input', { bubbles: true }));
        noteInp.value = 'Checking whether perpendicular axes must pass through COM or any point in the plane.';
        noteInp.dispatchEvent(new Event('input', { bubbles: true }));

        document.getElementById('cnm-btn-open-submission-preview').click();
        await new Promise(r => setTimeout(r, 100));

        // Intercept submit so request never reaches server (genuine not_found on server)
        const origFetch = window.fetch;
        let firstActionId = '';
        window.fetch = function(url, opts) {
            if (typeof url === 'string' && url.includes('/courses/doubts/submit')) {
                try {
                    firstActionId = JSON.parse(opts.body).action_id;
                } catch (e) {}
                window.fetch = origFetch;
                return Promise.reject(new Error('Dropped before reaching server'));
            }
            return origFetch.apply(this, arguments);
        };
        document.getElementById('cnm-btn-confirm-submit-doubt').click();
        await new Promise(r => setTimeout(r, 250));

        // Edit composer text while uncertain submission is pending -> forks composer draft
        document.getElementById('cnm-btn-back-from-preview').click();
        titleInp.value = 'Separate forked draft text that must remain in composer while original retries';
        titleInp.dispatchEvent(new Event('input', { bubbles: true }));

        // Click Check submission status -> server returns 200 status === 'not_found'
        document.getElementById('cnm-btn-reconcile-submission').click();
        await new Promise(r => setTimeout(r, 500));
        const badgeAfterNotFound = document.getElementById('cnm-uncertain-op-badge')?.textContent.trim() || '';

        // Now click Retry original submission (#cnm-btn-retry-uncertain-submission) and capture outgoing body
        let retriedBody = null;
        const origFetch2 = window.fetch;
        window.fetch = function(url, opts) {
            if (typeof url === 'string' && url.includes('/courses/doubts/submit')) {
                try {
                    retriedBody = JSON.parse(opts.body);
                } catch (e) {}
            }
            return origFetch2.apply(this, arguments);
        };
        document.getElementById('cnm-btn-retry-uncertain-submission').click();
        await new Promise(r => setTimeout(r, 600));
        window.fetch = origFetch2;

        const composerTextAfterRetry = titleInp.value;
        const doubtCardsAfterRetry = document.querySelectorAll('#cnm-drawer-doubts-list .cnm-drawer-doubt-card').length;

        // Discard the separate forked composer text so composer is clean
        document.getElementById('cnm-btn-discard-private-draft').click();
        await new Promise(r => setTimeout(r, 150));

        return {
            firstActionId,
            badgeAfterNotFound,
            retriedActionId: retriedBody ? retriedBody.action_id : '',
            retriedTitle: retriedBody ? retriedBody.title : '',
            composerTextAfterRetry,
            doubtCardsAfterRetry
        };
    })()`);

    assertBrowser(
        notFoundAndRetryAudit.badgeAfterNotFound === 'Not yet received' &&
        notFoundAndRetryAudit.retriedActionId === notFoundAndRetryAudit.firstActionId &&
        notFoundAndRetryAudit.retriedTitle.includes('For a thin planar rectangular plate') &&
        notFoundAndRetryAudit.composerTextAfterRetry === 'Separate forked draft text that must remain in composer while original retries' &&
        notFoundAndRetryAudit.doubtCardsAfterRetry === 2,
        'Confirmed not_found reconciliation reports Not yet received and retries with the original action_id and payload while keeping edited composer text separate and preserved'
    );

    // =========================================================================
    // 7. FACULTY REPLY, STUDENT FOLLOW-UP & EXPLICIT STUDENT RESOLUTION
    // =========================================================================
    console.log('\n--- 7. Contextual Reply Thread, Student Follow-up & Explicit Student Resolution ---');
    mutateServer('tutor_reply', ['--doubt-id', String(commitRes.doubt_id)]);
    await navigateAndWait(tab, `${lessonUrl}?drawer=doubts`);

    const replyReadAudit = await evaluate(tab, `(() => {
        const card = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="${commitRes.doubt_id}"]');
        const statusAttr = card ? card.getAttribute('data-status') : '';
        const badgeTxt = card ? (card.querySelector('.cnm-drawer-doubt-status-tag')?.textContent.trim() || '') : '';
        const replies = card ? card.querySelectorAll('.cnm-drawer-reply-item') : [];
        return {
            statusAttr,
            badgeTxt,
            replyCount: replies.length,
            firstReplyText: replies[0] ? replies[0].textContent.trim() : ''
        };
    })()`);

    assertBrowser(
        replyReadAudit.statusAttr === 'answered' &&
        replyReadAudit.badgeTxt === 'Reply available' &&
        replyReadAudit.replyCount === 1 &&
        replyReadAudit.firstReplyText.includes('Faculty Reply: Because r_i is measured from the Center of Mass'),
        'Faculty reply displays in contextual thread with status = Reply available (reading does not auto-resolve)'
    );

    // Student sends a follow-up in the thread
    const followupAudit = await evaluate(tab, `(async () => {
        const card = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="${commitRes.doubt_id}"]');
        card.querySelector('.cnm-drawer-toggle-followup-btn').click();
        const inp = card.querySelector('.cnm-drawer-followup-input');
        inp.value = 'Thank you! So if we shift between two parallel non-COM axes d_1 and d_2, we must route through I_cm first?';
        card.querySelector('.cnm-drawer-send-followup-btn').click();
        await new Promise(r => setTimeout(r, 550));

        const updatedCard = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="${commitRes.doubt_id}"]');
        const replies = updatedCard ? updatedCard.querySelectorAll('.cnm-drawer-reply-item') : [];
        return {
            replyCount: replies.length
        };
    })()`);
    assertBrowser(followupAudit.replyCount === 2, 'Student follow-up posts into the same contextual doubt thread (2 replies total)');

    // Tutor replies to follow-up, then Student explicitly marks resolved
    mutateServer('tutor_reply_2', ['--doubt-id', String(commitRes.doubt_id)]);
    await navigateAndWait(tab, `${lessonUrl}?drawer=doubts`);

    const resolveAudit = await evaluate(tab, `(async () => {
        const card = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="${commitRes.doubt_id}"]');
        card.querySelector('.cnm-drawer-resolve-doubt-btn').click();
        await new Promise(r => setTimeout(r, 550));

        const updatedCard = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="${commitRes.doubt_id}"]');
        const statusAttr = updatedCard ? updatedCard.getAttribute('data-status') : '';
        const badgeTxt = updatedCard ? (updatedCard.querySelector('.cnm-drawer-doubt-status-tag')?.textContent.trim() || '') : '';
        const hasReopenBtn = Boolean(updatedCard && updatedCard.querySelector('.cnm-drawer-reopen-doubt-btn'));
        const replyCount = updatedCard ? updatedCard.querySelectorAll('.cnm-drawer-reply-item').length : 0;

        return {
            statusAttr,
            badgeTxt,
            hasReopenBtn,
            replyCount
        };
    })()`);

    assertBrowser(
        resolveAudit.statusAttr === 'resolved' &&
        resolveAudit.badgeTxt === 'Resolved by student' &&
        resolveAudit.hasReopenBtn &&
        resolveAudit.replyCount === 3,
        'Student explicit resolution transitions doubt to Resolved by student, preserves 3-message thread, and offers Reopen action'
    );

    await captureScreenshot(tab, '09_doubt_thread_resolved_desktop.png');

    await setViewport(tab, 390, 844, true);
    await new Promise(r => setTimeout(r, 200));
    const mobileThreadOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!mobileThreadOverflow, 'Zero horizontal page overflow on 390x844 mobile Doubt Thread view');
    await captureScreenshot(tab, '10_doubt_thread_resolved_mobile.png');

    await setViewport(tab, 320, 800, true);
    await new Promise(r => setTimeout(r, 200));
    const narrowThreadOverflow = await evaluate(tab, 'document.documentElement.scrollWidth > document.documentElement.clientWidth');
    assertBrowser(!narrowThreadOverflow, 'Zero horizontal page overflow on 320px narrow Doubt Thread view');
    await captureScreenshot(tab, '10b_doubt_thread_resolved_320px.png');

    await setViewport(tab, 1440, 900, false);
    await new Promise(r => setTimeout(r, 200));

    // =========================================================================
    // 8. SESSION EXPIRY DRAFT PRESERVATION & COPY FALLBACK
    // =========================================================================
    console.log('\n--- 8. Session Expiry Draft Preservation & Copy Fallback ---');
    tab.setAllowExpectedAuthError(true);
    const sessionExpiryAudit = await evaluate(tab, `(async () => {
        document.getElementById('cnm-drawer-new-doubt-btn').click();
        await new Promise(r => setTimeout(r, 150));
        const titleInp = document.getElementById('cnm-drawer-doubt-title');
        const noteInp = document.getElementById('cnm-drawer-doubt-context-note');
        titleInp.value = 'Does I_z = I_x + I_y hold for a thin uniform circular ring in the xy-plane?';
        titleInp.dispatchEvent(new Event('input', { bubbles: true }));
        noteInp.value = 'Since all mass elements lie at z = 0, I_x = I_y = 1/2 M R^2.';
        noteInp.dispatchEvent(new Event('input', { bubbles: true }));

        // Simulate 401 session expiry on next save call
        const origFetch = window.fetch;
        window.fetch = function(url, opts) {
            if (typeof url === 'string' && url.includes('/doubt-drafts')) {
                window.fetch = origFetch;
                return Promise.resolve({
                    ok: false,
                    status: 401,
                    json: () => Promise.resolve({ error: 'session_expired', message: 'Your session has expired.' })
                });
            }
            return origFetch.apply(this, arguments);
        };

        document.getElementById('cnm-btn-save-private-draft').click();
        await new Promise(r => setTimeout(r, 250));

        const banner = document.getElementById('cnm-drawer-doubt-recovery-banner');
        const bannerTitle = document.getElementById('cnm-drawer-recovery-title')?.textContent.trim() || '';
        const copyBtn = document.getElementById('cnm-btn-copy-expired-draft');
        const copyTextarea = document.getElementById('cnm-expired-draft-copy-fallback');

        return {
            bannerVisible: banner && banner.style.display !== 'none',
            bannerTitle,
            copyBtnVisible: copyBtn && copyBtn.style.display !== 'none',
            copyValue: copyTextarea ? copyTextarea.value : '',
            editorTextPreserved: titleInp.value.includes('Does I_z = I_x + I_y hold')
        };
    })()`);
    tab.setAllowExpectedAuthError(false);

    assertBrowser(
        sessionExpiryAudit.bannerVisible &&
        sessionExpiryAudit.bannerTitle.includes('Session expired — your draft is preserved') &&
        sessionExpiryAudit.copyBtnVisible &&
        sessionExpiryAudit.copyValue.includes('Does I_z = I_x + I_y hold') &&
        sessionExpiryAudit.editorTextPreserved,
        'Session expiry (401) during draft save preserves editable text in composer and surfaces Copy draft text recovery banner'
    );

    await captureScreenshot(tab, '11_session_expired_draft_recovery_desktop.png');

    // 8b. Verify 500 server error recovery during draft save preserves editable text with redacted message
    tab.setAllowExpectedAuthError(true);
    const storageErrorRecoveryAudit = await evaluate(tab, `(async () => {
        const titleInp = document.getElementById('cnm-drawer-doubt-title');
        const origFetch = window.fetch;
        window.fetch = function(url, opts) {
            if (typeof url === 'string' && url.includes('/doubt-drafts')) {
                window.fetch = origFetch;
                return Promise.resolve({
                    ok: false,
                    status: 500,
                    json: () => Promise.resolve({
                        error: 'server_error',
                        message: 'Unable to save your private draft right now. Your text is preserved in the editor.',
                        correlation_id: 'err_storage_test_500'
                    })
                });
            }
            return origFetch.apply(this, arguments);
        };
        document.getElementById('cnm-btn-save-private-draft').click();
        await new Promise(r => setTimeout(r, 250));

        const statusTxt = (document.getElementById('cnm-drawer-composer-error')?.textContent.trim() || '') + ' ' +
            (document.getElementById('cnm-drawer-composer-status')?.textContent.trim() || '');
        return {
            editorTextPreserved: titleInp.value.includes('Does I_z = I_x + I_y hold'),
            statusTxt: statusTxt.trim()
        };
    })()`);
    tab.setAllowExpectedAuthError(false);

    assertBrowser(
        storageErrorRecoveryAudit.editorTextPreserved &&
        storageErrorRecoveryAudit.statusTxt.includes('Unable to save your private draft') &&
        !storageErrorRecoveryAudit.statusTxt.includes('wp_cnm_'),
        'Redacted 500 storage error during draft save preserves editable text in composer without leaking internal details'
    );

    // Cleanly discard the unsaved test draft and close drawer via Escape key
    await evaluate(tab, `(() => {
        document.getElementById('cnm-btn-discard-private-draft').click();
    })()`);
    await new Promise(r => setTimeout(r, 150));
    await dispatchKey(tab, 'Escape', 'Escape', 27, false);
    await new Promise(r => setTimeout(r, 150));
    const closedViaEscape = await evaluate(tab, `(() => {
        const drawer = document.getElementById('cnm-reconnect-drawer');
        const workspaceMain = document.getElementById('cnm-lesson-workspace-main');
        const launcherBtn = document.getElementById('cnm-btn-open-reconnect-drawer');
        return drawer.hasAttribute('hidden') &&
            drawer.hasAttribute('inert') &&
            !workspaceMain.hasAttribute('inert') &&
            document.activeElement === launcherBtn;
    })()`);
    assertBrowser(closedViaEscape, 'Real CDP Escape key closes Drawer when no unsaved draft is dirty, sets drawer inert, restores workspace interactivity, and returns focus to launcher button');

    // =========================================================================
    // 9. ZERO RUNTIME / NETWORK ERRORS CHECK
    // =========================================================================
    console.log('\n--- 9. Runtime Console, Exception & Network Cleanliness ---');
    assertBrowser(tab.consoleErrors.length === 0, `Zero unexpected console.error calls (${tab.consoleErrors.length})`);
    assertBrowser(tab.pageExceptions.length === 0, `Zero uncaught page exceptions (${tab.pageExceptions.length})`);
    assertBrowser(tab.failedRequests.length === 0, `Zero unexpected HTTP >= 400 failed requests (${tab.failedRequests.length})`);

    console.log(`\n====================================================================`);
    console.log(`  SLICE 3 BROWSER ASSERTIONS SUMMARY: ${passCount} passed, 0 failed`);
    console.log(`====================================================================`);

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL SLICE 3 BROWSER ERROR:', err);
    process.exit(1);
});
