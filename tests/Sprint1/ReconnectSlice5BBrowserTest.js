const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let emptyStudentCookie = '';
    let studentId = '';
    let physLesson1Id = '';
    let physLesson2Id = '';
    let physLesson3Id = '';
    let chemLesson1Id = '';
    let physChk3Id = '';
    let missedQId = '';
    let bmVisId = '';
    let bmFrmId = '';
    let bmHbId = '';
    let bmMissId = '';
    let bmChemId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\reconnect_slice5b';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence\\reconnect_slice5b';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--empty-student-cookie') emptyStudentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--phys-lesson1-id') physLesson1Id = args[++i];
        if (args[i] === '--phys-lesson2-id') physLesson2Id = args[++i];
        if (args[i] === '--phys-lesson3-id') physLesson3Id = args[++i];
        if (args[i] === '--chem-lesson1-id') chemLesson1Id = args[++i];
        if (args[i] === '--phys-chk3-id') physChk3Id = args[++i];
        if (args[i] === '--missed-q-id') missedQId = args[++i];
        if (args[i] === '--bm-vis-id') bmVisId = args[++i];
        if (args[i] === '--bm-frm-id') bmFrmId = args[++i];
        if (args[i] === '--bm-hb-id') bmHbId = args[++i];
        if (args[i] === '--bm-miss-id') bmMissId = args[++i];
        if (args[i] === '--bm-chem-id') bmChemId = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs5b_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9296;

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
        console.error('FATAL: Slice 5B Browser journey timed out after 165s');
        cleanup();
        process.exit(124);
    }, 165000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1200));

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
        const pageErrors = [];
        ws.addEventListener('message', (event) => {
            try {
                const msg = JSON.parse(event.data);
                if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') {
                    const txt = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
                    if (!txt.includes('favicon.ico')) {
                        consoleErrors.push(txt);
                    }
                }
                if (msg.method === 'Runtime.exceptionThrown') {
                    const desc = msg.params.exceptionDetails?.exception?.description || msg.params.exceptionDetails?.text || 'Uncaught exception';
                    pageErrors.push(desc);
                }
            } catch (e) {}
        });

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');
        await send('DOM.enable');

        await send('Network.clearBrowserCookies');
        if (cookieToSet) {
            const eqIdx = cookieToSet.indexOf('=');
            const cName = cookieToSet.slice(0, eqIdx);
            const cVal = cookieToSet.slice(eqIdx + 1);
            await send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, consoleErrors, pageErrors, targetId: targetData.id };
    }

    async function closeCdpTab(t) {
        if (!t) return;
        try {
            if (t.targetId) {
                await new Promise((resolve) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/close/${t.targetId}`, { method: 'GET', timeout: 2000 }, () => resolve());
                    req.on('error', () => resolve());
                    req.end();
                });
            }
        } catch (e) {}
        try { t.ws.close(); } catch (e) {}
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
            throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        }
        return res.result ? res.result.value : undefined;
    }

    async function installTestFetchHarness(tab) {
        await evaluate(tab, `(() => {
            if (window.__cnmRevisitTestHarnessInstalled) return;
            window.__cnmRevisitTestHarnessInstalled = true;
            const origFetch = window.fetch.bind(window);
            window.__cnmOrigFetch = origFetch;
            window.__cnmRevisitFetchConfig = {
                failNextRevisitQuery: false,
                holdNextRevisitQuery: false,
                heldRevisitQueryMode: 'success', // 'success' | 'failure'
                heldRevisitQueryResolvers: [],
                heldRevisitQueryServerSnapshots: [],
                failNextBookmarkDeleteBeforeCommit: false,
                dropNextBookmarkDeleteAfterCommit: false,
                holdNextBookmarkDelete: false,
                heldBookmarkDeleteResolvers: [],
                failNextBookmarkUpdateBeforeCommit: false,
                dropNextBookmarkUpdateAfterCommit: false,
                holdNextBookmarkUpdate: false,
                heldBookmarkUpdateResolvers: [],
                failNextUnderstandingPostBeforeCommit: false,
                dropNextUnderstandingPostAfterCommit: false,
                holdNextUnderstandingPost: false,
                heldUnderstandingPostResolvers: [],
                failNextReconcileGet: false,
                capturedRequests: []
            };
            window.__cnmWaitRevisitIdle = async function(maxMs = 15000) {
                const start = Date.now();
                await new Promise(r => setTimeout(r, 50));
                while (Date.now() - start < maxMs) {
                    const loadingEl = document.getElementById('cnm-revisit-loading-state');
                    if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
                    await new Promise(r => setTimeout(r, 50));
                }
                await new Promise(r => setTimeout(r, 50));
            };
            window.fetch = async function(input, init) {
                const url = typeof input === 'string' ? input : (input && input.url ? input.url : String(input));
                const method = (init && init.method ? init.method : 'GET').toUpperCase();
                const cfg = window.__cnmRevisitFetchConfig;
                if (init && init.headers && init.headers['X-WP-Nonce']) {
                    cfg.lastRestNonce = init.headers['X-WP-Nonce'];
                }
                cfg.capturedRequests.push({
                    url,
                    method,
                    body: init && init.body ? String(init.body) : ''
                });

                // 1. Reconcile GET failure injection (either /courses/revisit or /understanding?reconcile_action_id=)
                if (method === 'GET' && cfg.failNextReconcileGet && (url.includes('/courses/revisit') || url.includes('/understanding'))) {
                    cfg.failNextReconcileGet = false;
                    return new Response(JSON.stringify({
                        error: 'server_error',
                        state: 'query_failure',
                        message: 'Simulated temporary server failure during reconciliation.'
                    }), {
                        status: 500,
                        headers: { 'Content-Type': 'application/json' }
                    });
                }

                // 2. GET /courses/revisit query interception
                if (method === 'GET' && url.includes('/courses/revisit')) {
                    if (cfg.failNextRevisitQuery) {
                        cfg.failNextRevisitQuery = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            state: 'query_failure',
                            message: 'Simulated temporary server error loading My Revisit List.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                    if (cfg.holdNextRevisitQuery) {
                        cfg.holdNextRevisitQuery = false;
                        const mode = cfg.heldRevisitQueryMode || 'success';
                        const realRes = mode === 'success' ? await origFetch(input, init) : null;
                        let snap = null;
                        if (realRes) {
                            try { snap = await realRes.clone().json(); } catch (e) {}
                        }
                        cfg.heldRevisitQueryServerSnapshots.push(snap);
                        return await new Promise((resolve) => {
                            cfg.heldRevisitQueryResolvers.push(async () => {
                                if (mode === 'failure') {
                                    resolve(new Response(JSON.stringify({
                                        error: 'server_error',
                                        state: 'query_failure',
                                        message: 'Delayed older query failure.'
                                    }), { status: 500, headers: { 'Content-Type': 'application/json' } }));
                                } else {
                                    resolve(realRes);
                                }
                            });
                        });
                    }
                }

                // 3. DELETE /bookmarks/{id}
                if (method === 'DELETE' && url.includes('/bookmarks/')) {
                    if (cfg.failNextBookmarkDeleteBeforeCommit) {
                        cfg.failNextBookmarkDeleteBeforeCommit = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            message: 'Simulated server error before bookmark delete committed.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                    if (cfg.dropNextBookmarkDeleteAfterCommit) {
                        cfg.dropNextBookmarkDeleteAfterCommit = false;
                        const realRes = await origFetch(input, init);
                        await realRes.clone().text();
                        throw new Error('Simulated lost network response after delete commit');
                    }
                    if (cfg.holdNextBookmarkDelete) {
                        cfg.holdNextBookmarkDelete = false;
                        const realRes = await origFetch(input, init);
                        return await new Promise((resolve) => {
                            cfg.heldBookmarkDeleteResolvers.push(async () => resolve(realRes));
                        });
                    }
                }

                // 4. POST /bookmarks/{id} (label edit)
                if (method === 'POST' && /\\/bookmarks\\/\\d+/.test(url)) {
                    if (cfg.failNextBookmarkUpdateBeforeCommit) {
                        cfg.failNextBookmarkUpdateBeforeCommit = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            message: 'Simulated server error before label update committed.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                    if (cfg.dropNextBookmarkUpdateAfterCommit) {
                        cfg.dropNextBookmarkUpdateAfterCommit = false;
                        const realRes = await origFetch(input, init);
                        await realRes.clone().text();
                        throw new Error('Simulated lost network response after label update commit');
                    }
                    if (cfg.holdNextBookmarkUpdate) {
                        cfg.holdNextBookmarkUpdate = false;
                        const realRes = await origFetch(input, init);
                        return await new Promise((resolve) => {
                            cfg.heldBookmarkUpdateResolvers.push(async () => resolve(realRes));
                        });
                    }
                }

                // 5. POST /understanding
                if (method === 'POST' && url.includes('/understanding')) {
                    if (cfg.failNextUnderstandingPostBeforeCommit) {
                        cfg.failNextUnderstandingPostBeforeCommit = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            message: 'Simulated server error before understanding update committed.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                    if (cfg.dropNextUnderstandingPostAfterCommit) {
                        cfg.dropNextUnderstandingPostAfterCommit = false;
                        const realRes = await origFetch(input, init);
                        await realRes.clone().text();
                        throw new Error('Simulated lost network response after understanding commit');
                    }
                    if (cfg.holdNextUnderstandingPost) {
                        cfg.holdNextUnderstandingPost = false;
                        const realRes = await origFetch(input, init);
                        return await new Promise((resolve) => {
                            cfg.heldUnderstandingPostResolvers.push(async () => resolve(realRes));
                        });
                    }
                }

                return origFetch(input, init);
            };
        })()`);
    }

    async function checkPageClean(tab, contextLabel) {
        const htmlAudit = await evaluate(tab, `(() => {
            const html = document.documentElement ? document.documentElement.innerHTML : '';
            const patterns = ['<b>Warning</b>:', '<b>Notice</b>:', '<b>Fatal error</b>:', '<b>Deprecated</b>:', 'Undefined variable'];
            const matched = patterns.filter(p => html.includes(p));
            return { matched };
        })()`);
        assertBrowser(
            htmlAudit.matched.length === 0,
            `[${contextLabel}] Rendered HTML is clean of PHP warnings/notices/errors (matched: ${htmlAudit.matched.join(', ') || 'none'})`
        );
        assertBrowser(
            tab.consoleErrors.length === 0 && tab.pageErrors.length === 0,
            `[${contextLabel}] Zero JavaScript console/page errors (console=${tab.consoleErrors.length}, page=${tab.pageErrors.length})`
        );
    }

    async function scrollAndCapture(tab, selector, filename) {
        try { await tab.send('Page.bringToFront'); } catch (e) {}
        if (selector) {
            await evaluate(tab, `(() => {
                const el = document.querySelector(${JSON.stringify(selector)});
                if (el) {
                    el.scrollIntoView({ behavior: 'instant', block: 'start' });
                }
            })()`);
            await new Promise(r => setTimeout(r, 200));
        }
        const shot = await tab.send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        const p1 = path.join(evidenceDir, filename);
        const p2 = path.join(artifactDir, filename);
        fs.writeFileSync(p1, buf);
        fs.writeFileSync(p2, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes, scrolled to ${selector || 'top'})`);
    }

    // =========================================================================
    // 1. DESKTOP SHELL, SIDEBAR NAVIGATION & AUTHORITATIVE ITEMS (1440x900)
    // =========================================================================
    console.log('\n--- 1. Shared RECONNECT Shell, Sidebar Navigation & Authoritative Records (1440x900) ---');
    const tab = await createCdpTab(studentCookie);
    await setViewport(tab, 1440, 900, false);

    // Start from RECONNECT Home (/dashboard/courses) and navigate via the sidebar entry
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses`);
    await checkPageClean(tab, 'RECONNECT Home Entry Check');

    const homeNavAudit = await evaluate(tab, `(() => {
        const sideLink = document.getElementById('cnm-reconnect-nav-revisit');
        const homeCardLink = document.getElementById('cnm-home-view-revisit-list-link');
        return {
            sideHref: sideLink ? sideLink.getAttribute('href') : '',
            homeHref: homeCardLink ? homeCardLink.getAttribute('href') : '',
            sideLinkH: sideLink ? Math.round(sideLink.getBoundingClientRect().height) : 0,
            homeLinkH: homeCardLink ? Math.round(homeCardLink.getBoundingClientRect().height) : 0
        };
    })()`);
    assertBrowser(
        homeNavAudit.sideHref.endsWith('/dashboard/courses/revisit') &&
        homeNavAudit.homeHref.endsWith('/dashboard/courses/revisit'),
        `Sidebar (#cnm-reconnect-nav-revisit) and RECONNECT Home link point to canonical /dashboard/courses/revisit`
    );
    assertBrowser(
        homeNavAudit.sideLinkH >= 44 && homeNavAudit.homeLinkH >= 44,
        `RF-5B-09: Sidebar link (${homeNavAudit.sideLinkH}px) and RECONNECT Home link (${homeNavAudit.homeLinkH}px) meet >=44px interactive target minimum`
    );
    await scrollAndCapture(tab, '#cnm-home-view-revisit-list-link', '00_reconnect_home_revisit_entry_desktop.png');

    await navigateAndWait(tab, homeNavAudit.sideHref);
    await checkPageClean(tab, 'My Revisit List Desktop Initial Load');
    await installTestFetchHarness(tab);

    const initialDesktopAudit = await evaluate(tab, `(() => {
        const root = document.getElementById('cnm-revisit-list-root');
        const sideNav = document.getElementById('cnm-reconnect-nav-revisit');
        const cards = Array.from(document.querySelectorAll('.cnm-revisit-item-card'));
        const unavailCard = document.querySelector('.cnm-revisit-item-card.is-source-unavailable');
        const html = document.documentElement.innerHTML;
        return {
            scrollW: document.documentElement.scrollWidth,
            clientW: document.documentElement.clientWidth,
            state: root ? root.getAttribute('data-revisit-state') : '',
            activeCat: root ? root.getAttribute('data-active-category') : '',
            activeSubj: root ? root.getAttribute('data-active-subject') : '',
            sideAriaCurrent: sideNav ? sideNav.getAttribute('aria-current') : '',
            countAll: document.getElementById('cnm-revisit-count-all')?.textContent.trim(),
            countSaved: document.getElementById('cnm-revisit-count-saved')?.textContent.trim(),
            countUnclear: document.getElementById('cnm-revisit-count-unclear')?.textContent.trim(),
            countChecks: document.getElementById('cnm-revisit-count-checks')?.textContent.trim(),
            renderedCount: cards.length,
            hasPrivateDoubtLeak: html.includes('PRIVATE_BROWSER_DOUBT_DRAFT_999') || html.includes('Secret Unsent Doubt Draft Heading'),
            unavailCardExists: Boolean(unavailCard),
            unavailBadgeText: unavailCard ? (unavailCard.querySelector('.cnm-revisit-unavailable-badge')?.textContent.trim() || '') : '',
            unavailOpenDisabled: unavailCard ? Boolean(unavailCard.querySelector('.cnm-revisit-unavailable-open-btn')?.disabled) : false,
            unavailHasEditAndRemove: unavailCard ? Boolean(unavailCard.querySelector('.cnm-revisit-btn-edit-label') && unavailCard.querySelector('.cnm-revisit-btn-remove-saved')) : false,
            granularityNoteVisible: window.getComputedStyle(document.getElementById('cnm-revisit-granularity-note')).display !== 'none'
        };
    })()`);

    assertBrowser(
        initialDesktopAudit.scrollW <= initialDesktopAudit.clientW + 2,
        `Desktop (1440x900) My Revisit List has zero horizontal overflow (scrollWidth=${initialDesktopAudit.scrollW}, clientWidth=${initialDesktopAudit.clientW})`
    );
    assertBrowser(
        initialDesktopAudit.sideAriaCurrent === 'page' && initialDesktopAudit.state === 'ready',
        `Shared RECONNECT shell highlights My Revisit List (aria-current="page") with state="ready"`
    );
    assertBrowser(
        initialDesktopAudit.countAll === '8' &&
        initialDesktopAudit.countSaved === '6' &&
        initialDesktopAudit.countUnclear === '1' &&
        initialDesktopAudit.countChecks === '1' &&
        initialDesktopAudit.renderedCount === 8,
        `Authoritative category counts match seeded student records (All=8, Saved=6, Still unclear=1, Checks to revisit=1)`
    );
    assertBrowser(
        !initialDesktopAudit.hasPrivateDoubtLeak,
        `Private doubt drafts never appear in My Revisit List DOM or JSON payload`
    );
    assertBrowser(
        initialDesktopAudit.unavailCardExists &&
        initialDesktopAudit.unavailBadgeText.includes('Source unavailable') &&
        initialDesktopAudit.unavailOpenDisabled &&
        initialDesktopAudit.unavailHasEditAndRemove,
        `Unavailable saved source renders .is-source-unavailable with "Source unavailable" badge, disabled open button, and active Edit label / Remove controls`
    );
    assertBrowser(
        initialDesktopAudit.granularityNoteVisible,
        `Honest curriculum granularity note renders when Still unclear lesson has no subtopic mapping`
    );

    await scrollAndCapture(tab, '#cnm-revisit-list-root', '01_revisit_all_desktop.png');
    await scrollAndCapture(tab, '.cnm-revisit-item-card.is-source-unavailable', '02_revisit_unavailable_source_and_check_desktop.png');

    // =========================================================================
    // 2. FILTERING, CHECK SEPARATION, NO MATCHES, QUERY FAILURE & EMPTY LIST
    // =========================================================================
    console.log('\n--- 2. Category + Subject Filtering, First-Attempt Separation, No Matches, Query Failure & Empty List ---');

    const filterAndStatesAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const pillSaved = document.getElementById('cnm-revisit-pill-saved');
        const pillUnclear = document.getElementById('cnm-revisit-pill-unclear');
        const pillChecks = document.getElementById('cnm-revisit-pill-checks');
        const subjSel = document.getElementById('cnm-revisit-subject-filter');

        // 2a. Filter Checks to revisit -> verify First Attempt vs Practice After Feedback + Revision Queue label
        pillChecks.click();
        await window.__cnmWaitRevisitIdle();
        const chkCard = document.querySelector('.cnm-revisit-item-card[data-category="checks"]');
        const firstAttSummary = chkCard ? (chkCard.querySelector('.cnm-revisit-first-attempt-summary')?.textContent.trim() || '') : '';
        const retrySummary = chkCard ? (chkCard.querySelector('.cnm-revisit-practice-retry-summary')?.textContent.trim() || '') : '';
        const schedBadge = chkCard ? (chkCard.querySelector('.cnm-revisit-schedule-badge')?.textContent.trim() || '') : '';

        return {
            checksFilteredCount: document.querySelectorAll('.cnm-revisit-item-card').length,
            firstAttSummary,
            retrySummary,
            schedBadge
        };
    })()`);

    assertBrowser(
        filterAndStatesAudit.checksFilteredCount === 1 &&
        filterAndStatesAudit.firstAttSummary.includes('1/2 correct (50%)') &&
        filterAndStatesAudit.firstAttSummary.includes('Independent') &&
        filterAndStatesAudit.retrySummary.includes('1 retry') &&
        filterAndStatesAudit.retrySummary.includes('2/2 (100%)') &&
        filterAndStatesAudit.schedBadge.includes('Revision Queue · Due Tomorrow'),
        `Checks to revisit strictly separates First Attempt ("${filterAndStatesAudit.firstAttSummary}") from Practice After Feedback ("${filterAndStatesAudit.retrySummary}") and displays real Revision Queue schedule ("${filterAndStatesAudit.schedBadge}")`
    );

    await scrollAndCapture(tab, '#cnm-revisit-list-root', '03_revisit_checks_separation_desktop.png');

    // 2b. Filter Still unclear + Chemistry -> No Filter Matches state
    const noMatchesAudit = await evaluate(tab, `(async () => {
        const pillUnclear = document.getElementById('cnm-revisit-pill-unclear');
        const subjSel = document.getElementById('cnm-revisit-subject-filter');
        pillUnclear.click();
        await window.__cnmWaitRevisitIdle();
        subjSel.value = 'chemistry';
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        await window.__cnmWaitRevisitIdle();

        const root = document.getElementById('cnm-revisit-list-root');
        const noMatchBox = document.getElementById('cnm-revisit-no-matches-state');
        const emptyBox = document.getElementById('cnm-revisit-empty-list-state');
        const errBox = document.getElementById('cnm-revisit-error-state');
        return {
            state: root.getAttribute('data-revisit-state'),
            noMatchVisible: window.getComputedStyle(noMatchBox).display !== 'none',
            emptyVisible: window.getComputedStyle(emptyBox).display !== 'none',
            errVisible: window.getComputedStyle(errBox).display !== 'none',
            urlSearch: window.location.search
        };
    })()`);

    assertBrowser(
        noMatchesAudit.state === 'no_matches' &&
        noMatchesAudit.noMatchVisible &&
        !noMatchesAudit.emptyVisible &&
        !noMatchesAudit.errVisible &&
        noMatchesAudit.urlSearch.includes('category=unclear') &&
        noMatchesAudit.urlSearch.includes('subject=chemistry'),
        `Filtering Still unclear + Chemistry renders distinct No Filter Matches state (URL=${noMatchesAudit.urlSearch})`
    );

    await scrollAndCapture(tab, '#cnm-revisit-list-root', '04_revisit_no_filter_matches_desktop.png');

    // Clear filters via #cnm-btn-revisit-clear-filters, then test Query Failure state & Retry
    const queryFailureAudit = await evaluate(tab, `(async () => {
        const clearBtn = document.getElementById('cnm-btn-revisit-clear-filters');
        clearBtn.click();
        await window.__cnmWaitRevisitIdle();
        const afterClearCount = document.querySelectorAll('.cnm-revisit-item-card').length;

        // Simulate failed read when clicking Saved pill
        window.__cnmRevisitFetchConfig.failNextRevisitQuery = true;
        document.getElementById('cnm-revisit-pill-saved').click();
        await window.__cnmWaitRevisitIdle();

        const root = document.getElementById('cnm-revisit-list-root');
        const errBox = document.getElementById('cnm-revisit-error-state');
        const failedState = {
            status: root.getAttribute('data-revisit-status'),
            state: root.getAttribute('data-revisit-state'),
            activeCat: root.getAttribute('data-active-category'),
            errVisible: window.getComputedStyle(errBox).display !== 'none'
        };

        return { afterClearCount, failedState };
    })()`);

    assertBrowser(
        queryFailureAudit.afterClearCount === 8 &&
        queryFailureAudit.failedState.status === 'query_failure' &&
        queryFailureAudit.failedState.state === 'query_failure' &&
        queryFailureAudit.failedState.activeCat === 'saved' &&
        queryFailureAudit.failedState.errVisible,
        `Clear filters restores all 8 items, and simulated read failure renders #cnm-revisit-error-state while preserving active category="saved"`
    );

    await scrollAndCapture(tab, '#cnm-revisit-list-root', '05_revisit_query_failure_desktop.png');

    const afterRetryQueryCount = await evaluate(tab, `(async () => {
        document.getElementById('cnm-btn-revisit-retry-query').click();
        await window.__cnmWaitRevisitIdle();
        return document.querySelectorAll('.cnm-revisit-item-card').length;
    })()`);
    assertBrowser(afterRetryQueryCount === 6, `Clicking "Retry loading revisit list" recovers cleanly and renders all 6 Saved items`);

    // 2c. Open a separate clean browser tab for emptyStudentCookie to verify Empty List state
    const emptyTab = await createCdpTab(emptyStudentCookie);
    await setViewport(emptyTab, 1440, 900, false);
    await navigateAndWait(emptyTab, `${siteUrl}/dashboard/courses/revisit`);
    await checkPageClean(emptyTab, 'My Revisit List Empty Student State');

    const emptyStudentAudit = await evaluate(emptyTab, `(() => {
        const root = document.getElementById('cnm-revisit-list-root');
        const emptyBox = document.getElementById('cnm-revisit-empty-list-state');
        const noMatchBox = document.getElementById('cnm-revisit-no-matches-state');
        const errBox = document.getElementById('cnm-revisit-error-state');
        return {
            state: root ? root.getAttribute('data-revisit-state') : '',
            emptyVisible: emptyBox ? window.getComputedStyle(emptyBox).display !== 'none' : false,
            noMatchVisible: noMatchBox ? window.getComputedStyle(noMatchBox).display !== 'none' : false,
            errVisible: errBox ? window.getComputedStyle(errBox).display !== 'none' : false,
            hasChapterLink: Boolean(document.getElementById('cnm-empty-revisit-go-chapters')),
            hasLibraryLink: Boolean(document.getElementById('cnm-empty-revisit-go-library'))
        };
    })()`);

    assertBrowser(
        emptyStudentAudit.state === 'empty_list' &&
        emptyStudentAudit.emptyVisible &&
        !emptyStudentAudit.noMatchVisible &&
        !emptyStudentAudit.errVisible &&
        emptyStudentAudit.hasChapterLink &&
        emptyStudentAudit.hasLibraryLink,
        `Entitled student with 0 revisit records sees distinct Empty List state (#cnm-revisit-empty-list-state) with Chapter Map & Concept Library actions`
    );

    await scrollAndCapture(emptyTab, '#cnm-revisit-list-root', '06_revisit_empty_list_desktop.png');
    await closeCdpTab(emptyTab);

    // Restore main student cookie in browser session (since cookies are shared per profile domain)
    {
        const eqIdx = studentCookie.indexOf('=');
        await tab.send('Network.clearBrowserCookies');
        await tab.send('Network.setCookie', {
            name: studentCookie.slice(0, eqIdx),
            value: studentCookie.slice(eqIdx + 1),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    // =========================================================================
    // 3. OPEN ITEMS IN LESSON PLAYER, MARK STILL UNCLEAR & VALIDATED RETURN CONTEXT
    // =========================================================================
    console.log('\n--- 3. Open Saved Resources & Recorded Check Feedback + Validated Return Context ---');

    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=saved&subject=physics`);
    await checkPageClean(tab, 'My Revisit List Filtered Saved + Physics');

    const openVisualHref = await evaluate(tab, `(() => {
        const card = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmVisId}');
        const link = card ? card.querySelector('.cnm-revisit-open-btn') : null;
        return link ? link.getAttribute('href') : '';
    })()`);

    assertBrowser(
        openVisualHref.includes('tab=visuals') &&
        openVisualHref.includes('visual_id=vis_parallel') &&
        openVisualHref.includes('return_to=revisit') &&
        openVisualHref.includes('rev_category=saved') &&
        openVisualHref.includes('rev_subject=physics') &&
        openVisualHref.includes(`rev_item=rev_saved_bm_${bmVisId}`),
        `Saved visual card builds validated deep link with tab=visuals, visual_id=vis_parallel, return_to=revisit, rev_category=saved, rev_subject=physics`
    );

    await navigateAndWait(tab, openVisualHref);
    await checkPageClean(tab, 'Lesson Player Opened from My Revisit List (Visual + Understanding Self-Report)');

    // Verify #pane-visuals + #cnm-btn-return-to-revisit, then switch to Key idea tab (#tab-key-idea) so #cnm-lesson-understanding-card is visible when marking Still unclear & capturing 07 screenshot!
    const playerVisualAndUnclearAudit = await evaluate(tab, `(async () => {
        const visualsPane = document.getElementById('pane-visuals');
        const returnBtn = document.getElementById('cnm-btn-return-to-revisit');
        const activeTitle = document.getElementById('cnm-visual-viewer-title');
        const visualsVisibleOnEntry = visualsPane ? window.getComputedStyle(visualsPane).display !== 'none' : false;
        const entryVisualTitle = activeTitle ? activeTitle.textContent.trim() : '';

        // Switch to Key idea tab so #pane-key-idea and #cnm-lesson-understanding-card are visibly displayed
        const keyIdeaTabBtn = document.getElementById('tab-key-idea');
        if (keyIdeaTabBtn) keyIdeaTabBtn.click();
        await new Promise(r => setTimeout(r, 100));

        const keyIdeaPane = document.getElementById('pane-key-idea');
        const undCard = document.getElementById('cnm-lesson-understanding-card');
        const btnUnclear = document.getElementById('cnm-btn-mark-still-unclear');
        const recPanel = document.getElementById('cnm-lesson-understanding-recovery');
        const retryUndBtn = document.getElementById('cnm-btn-retry-understanding');
        const reconcileUndBtn = document.getElementById('cnm-btn-reconcile-understanding');

        // Measure recovery button touch targets while temporarily visible, then restore hidden state
        let retryUndH = 0;
        let reconcileUndH = 0;
        if (recPanel && retryUndBtn && reconcileUndBtn) {
            const prevDisplay = recPanel.style.display;
            recPanel.style.display = 'block';
            retryUndH = Math.round(retryUndBtn.getBoundingClientRect().height);
            reconcileUndH = Math.round(reconcileUndBtn.getBoundingClientRect().height);
            recPanel.style.display = prevDisplay;
        }

        btnUnclear.click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (undCard.getAttribute('data-understanding-state') === 'still_unclear' && !btnUnclear.disabled) break;
        }

        return {
            visualsVisible: visualsVisibleOnEntry,
            activeVisualTitle: entryVisualTitle,
            hasReturnBtn: Boolean(returnBtn),
            returnBtnText: returnBtn ? returnBtn.textContent.trim() : '',
            returnHref: returnBtn ? returnBtn.getAttribute('href') : '',
            keyIdeaVisible: keyIdeaPane ? window.getComputedStyle(keyIdeaPane).display !== 'none' : false,
            undCardHeight: undCard ? Math.round(undCard.getBoundingClientRect().height) : 0,
            retryUndH,
            reconcileUndH,
            understandingStateAfterClick: undCard ? undCard.getAttribute('data-understanding-state') : ''
        };
    })()`);

    assertBrowser(
        playerVisualAndUnclearAudit.visualsVisible &&
        playerVisualAndUnclearAudit.activeVisualTitle.includes('Parallel Axis Shift Geometry') &&
        playerVisualAndUnclearAudit.hasReturnBtn &&
        playerVisualAndUnclearAudit.returnBtnText.includes('Return to My Revisit List'),
        `Lesson Player opens exact saved visual ("${playerVisualAndUnclearAudit.activeVisualTitle}") and displays "← Return to My Revisit List"`
    );
    assertBrowser(
        playerVisualAndUnclearAudit.understandingStateAfterClick === 'still_unclear',
        `Student explicitly marked Lesson 1 "Still unclear" via #cnm-lesson-understanding-card on Lesson Player`
    );
    assertBrowser(
        playerVisualAndUnclearAudit.keyIdeaVisible &&
        playerVisualAndUnclearAudit.undCardHeight >= 60 &&
        playerVisualAndUnclearAudit.retryUndH >= 44 &&
        playerVisualAndUnclearAudit.reconcileUndH >= 44,
        `RF-5B-09 & RF-5B-10: #cnm-lesson-understanding-card is visibly rendered (${playerVisualAndUnclearAudit.undCardHeight}px) on Key idea tab and recovery buttons meet >=44px (${playerVisualAndUnclearAudit.retryUndH}px / ${playerVisualAndUnclearAudit.reconcileUndH}px)`
    );

    await scrollAndCapture(tab, '#cnm-lesson-understanding-card', '07_lesson_player_from_revisit_and_still_unclear_desktop.png');

    // Return to My Revisit List via #cnm-btn-return-to-revisit
    await navigateAndWait(tab, playerVisualAndUnclearAudit.returnHref);
    await checkPageClean(tab, 'My Revisit List After Return from Lesson Player');

    const restoredRevisitAudit = await evaluate(tab, `(() => {
        const root = document.getElementById('cnm-revisit-list-root');
        const banner = document.getElementById('cnm-revisit-restored-banner');
        const restoredCard = document.querySelector('.cnm-revisit-item-card.is-restored-target');
        const unclearCount = document.getElementById('cnm-revisit-count-unclear')?.textContent.trim();
        return {
            activeCat: root ? root.getAttribute('data-active-category') : '',
            activeSubj: root ? root.getAttribute('data-active-subject') : '',
            filteredCount: document.querySelectorAll('.cnm-revisit-item-card').length,
            bannerVisible: banner ? window.getComputedStyle(banner).display !== 'none' : false,
            restoredItemKey: restoredCard ? restoredCard.getAttribute('data-item-key') : '',
            unclearCount
        };
    })()`);

    assertBrowser(
        restoredRevisitAudit.activeCat === 'saved' &&
        restoredRevisitAudit.activeSubj === 'physics' &&
        restoredRevisitAudit.filteredCount === 5 &&
        restoredRevisitAudit.bannerVisible &&
        restoredRevisitAudit.restoredItemKey === `rev_saved_bm_${bmVisId}` &&
        restoredRevisitAudit.unclearCount === '2',
        `Return from Lesson Player restores active filters (category=saved, subject=physics), highlights restored card (${restoredRevisitAudit.restoredItemKey}), and reflects new Still unclear count = 2`
    );

    await scrollAndCapture(tab, '#cnm-revisit-list-root', '08_revisit_restored_return_context_desktop.png');

    // Verify opening Formula entry, Handbook section, Video timestamp, and Check to revisit recorded feedback!
    const otherDeepLinksAudit = await evaluate(tab, `(() => {
        const frmHref = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmFrmId} .cnm-revisit-open-btn')?.getAttribute('href') || '';
        const hbHref = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmHbId} .cnm-revisit-open-btn')?.getAttribute('href') || '';
        const vidCard = Array.from(document.querySelectorAll('.cnm-revisit-item-card')).find(c => (c.getAttribute('data-canonical-key') || '').includes(':video_moment:'));
        const vidHref = vidCard ? (vidCard.querySelector('.cnm-revisit-open-btn')?.getAttribute('href') || '') : '';
        return { frmHref, hbHref, vidHref };
    })()`);

    assertBrowser(
        otherDeepLinksAudit.frmHref.includes('tab=formula-chart') &&
        otherDeepLinksAudit.frmHref.includes('formula_id=formula_1') &&
        otherDeepLinksAudit.frmHref.includes('#formula-card-formula_1') &&
        otherDeepLinksAudit.hbHref.includes('tab=handbook') &&
        otherDeepLinksAudit.hbHref.includes('section_id=sec_parallel_axis') &&
        otherDeepLinksAudit.hbHref.includes('#hb-section-sec_parallel_axis') &&
        otherDeepLinksAudit.vidHref.includes('t=42'),
        `Saved Formula (?tab=formula-chart&formula_id=formula_1#formula-card-formula_1), Handbook (?tab=handbook&section_id=sec_parallel_axis#hb-section-sec_parallel_axis), and Video Moment (?t=42) deep links verified`
    );

    // Open Check to revisit in Lesson Player and verify recorded Attempt #1 feedback card (#checkpoint-q-{missedQId})
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=checks`);
    const openCheckHref = await evaluate(tab, `(() => {
        const chkLink = document.querySelector('.cnm-revisit-item-card[data-category="checks"] .cnm-revisit-open-btn');
        return chkLink ? chkLink.getAttribute('href') : '';
    })()`);

    assertBrowser(
        openCheckHref.includes('tab=checkpoint') &&
        openCheckHref.includes('attempt=1') &&
        openCheckHref.includes(`#checkpoint-q-${missedQId}`),
        `Check to revisit links directly to recorded first attempt (?tab=checkpoint&attempt=1#checkpoint-q-${missedQId})`
    );

    await navigateAndWait(tab, openCheckHref);
    await checkPageClean(tab, 'Lesson Player Opened on Recorded Checkpoint Attempt #1');

    const checkFeedbackAudit = await evaluate(tab, `(() => {
        const chkPane = document.getElementById('pane-checkpoint');
        const targetQCard = document.getElementById('checkpoint-q-${missedQId}');
        const returnBtn = document.getElementById('cnm-btn-return-to-revisit');
        return {
            chkPaneVisible: chkPane ? window.getComputedStyle(chkPane).display !== 'none' : false,
            hasTargetQCard: Boolean(targetQCard),
            hasReturnBtn: Boolean(returnBtn),
            returnHref: returnBtn ? returnBtn.getAttribute('href') : ''
        };
    })()`);

    assertBrowser(
        checkFeedbackAudit.chkPaneVisible && checkFeedbackAudit.hasTargetQCard && checkFeedbackAudit.hasReturnBtn,
        `Opening Check to revisit displays #pane-checkpoint with recorded question feedback (#checkpoint-q-${missedQId}) and Return to My Revisit List`
    );

    await scrollAndCapture(tab, `#checkpoint-q-${missedQId}`, '09_lesson_player_recorded_check_feedback_desktop.png');

    // =========================================================================
    // 4. DESTRUCTIVE CONFIRMATION, LABEL EDIT, UNDERSTANDING CLEAR & PERSISTENT RECOVERY
    // =========================================================================
    console.log('\n--- 4. Destructive Removal Confirmation, Label Edit, Clear Understanding & Persistent Recovery ---');

    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit`);
    await checkPageClean(tab, 'My Revisit List Before Mutation & Recovery Tests');
    await installTestFetchHarness(tab);

    // 4.0 RF-5B-01..02: Label Editor Accessibility (>=44px, label[for], role="alert"), Discard Confirmation, and Escape Focus Return
    const rf5bRepairsAudit = await evaluate(tab, `(async () => {
        const cardId = 'cnm-revisit-card-rev_saved_bm_${bmChemId}';
        const getCard = () => document.getElementById(cardId);
        if (!getCard()) return { error: 'Card not found' };

        // 1. Open edit label
        getCard().querySelector('.cnm-revisit-btn-edit-label').click();
        let editorBox = getCard() ? getCard().querySelector('.cnm-revisit-label-editor') : null;
        const labelEl = editorBox ? editorBox.querySelector('label') : null;
        let inputEl = editorBox ? editorBox.querySelector('.cnm-revisit-label-input') : null;
        let saveBtn = editorBox ? editorBox.querySelector('.cnm-revisit-btn-save-label') : null;
        let cancelBtn = editorBox ? editorBox.querySelector('.cnm-revisit-btn-cancel-label') : null;

        const inputHeight = inputEl ? Math.round(inputEl.getBoundingClientRect().height) : 0;
        const labelForBound = Boolean(labelEl && inputEl && labelEl.getAttribute('for') === inputEl.id);

        // 2. Empty Save validation -> role='alert' error
        if (inputEl) {
            inputEl.value = '   ';
            inputEl.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (saveBtn) saveBtn.click();
        editorBox = getCard() ? getCard().querySelector('.cnm-revisit-label-editor') : null;
        const errorEl = editorBox ? editorBox.querySelector('.cnm-revisit-label-error') : null;
        const hasAlertRole = errorEl ? errorEl.getAttribute('role') === 'alert' : false;
        const errorVisible = errorEl ? (window.getComputedStyle(errorEl).display !== 'none') : false;

        // 3. Dirty draft -> Cancel -> Discard confirmation prompt
        inputEl = editorBox ? editorBox.querySelector('.cnm-revisit-label-input') : null;
        cancelBtn = editorBox ? editorBox.querySelector('.cnm-revisit-btn-cancel-label') : null;
        if (inputEl) {
            inputEl.value = 'Draft Modified Label';
            inputEl.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (cancelBtn) cancelBtn.click();
        editorBox = getCard() ? getCard().querySelector('.cnm-revisit-label-editor') : null;
        const discardConfirmBox = editorBox ? editorBox.querySelector('.cnm-revisit-discard-confirm') : null;
        const keepEditingBtn = discardConfirmBox ? discardConfirmBox.querySelector('.cnm-revisit-btn-keep-editing') : null;

        // 4. Keep editing -> prompt hides, draft remains
        if (keepEditingBtn) keepEditingBtn.click();
        const discardGoneAfterKeep = !getCard()?.querySelector('.cnm-revisit-discard-confirm');
        const draftPreserved = (getCard()?.querySelector('.cnm-revisit-label-input')?.value === 'Draft Modified Label');

        // 5. Escape key dismissal on dirty draft -> shows discard confirm
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true }));
        const discardAppearedOnEscape = Boolean(getCard()?.querySelector('.cnm-revisit-discard-confirm'));

        // 6. Confirm discard -> closes editor and restores focus to editBtn
        const confirmDiscardBtn = getCard()?.querySelector('.cnm-revisit-btn-confirm-discard');
        if (confirmDiscardBtn) confirmDiscardBtn.click();
        await new Promise(r => setTimeout(r, 60));
        const editorClosedAfterDiscard = !getCard()?.querySelector('.cnm-revisit-label-editor');
        const editBtn = getCard()?.querySelector('.cnm-revisit-btn-edit-label');
        const focusRestoredToEdit = (document.activeElement === editBtn);

        // 7. Test Escape key on Remove confirmation and focus restoration to removeBtn
        getCard()?.querySelector('.cnm-revisit-btn-remove-saved')?.click();
        const removeConfirmVisible = Boolean(getCard()?.querySelector('.cnm-revisit-remove-confirm'));
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true }));
        await new Promise(r => setTimeout(r, 60));
        const removeConfirmClosedOnEscape = !getCard()?.querySelector('.cnm-revisit-remove-confirm');
        const removeBtn = getCard()?.querySelector('.cnm-revisit-btn-remove-saved');
        const focusRestoredToRemove = (document.activeElement === removeBtn);

        return {
            inputMinHeightGe44: inputHeight >= 44,
            labelForBound,
            hasAlertRole,
            errorVisible,
            discardPromptAppearedOnCancel: Boolean(discardConfirmBox),
            discardGoneAfterKeep,
            draftPreserved,
            discardAppearedOnEscape,
            editorClosedAfterDiscard,
            focusRestoredToEdit,
            removeConfirmVisible,
            removeConfirmClosedOnEscape,
            focusRestoredToRemove
        };
    })()`);

    assertBrowser(
        rf5bRepairsAudit.inputMinHeightGe44 &&
        rf5bRepairsAudit.labelForBound &&
        rf5bRepairsAudit.hasAlertRole &&
        rf5bRepairsAudit.errorVisible,
        `RF-5B-01: Bookmark label input min-height >= 44px, label[for] linked to input[id], and role='alert' error displayed on empty Save`
    );

    assertBrowser(
        rf5bRepairsAudit.discardPromptAppearedOnCancel &&
        rf5bRepairsAudit.discardGoneAfterKeep &&
        rf5bRepairsAudit.draftPreserved &&
        rf5bRepairsAudit.discardAppearedOnEscape &&
        rf5bRepairsAudit.editorClosedAfterDiscard &&
        rf5bRepairsAudit.focusRestoredToEdit &&
        rf5bRepairsAudit.removeConfirmVisible &&
        rf5bRepairsAudit.removeConfirmClosedOnEscape &&
        rf5bRepairsAudit.focusRestoredToRemove,
        `RF-5B-02: Dirty-draft discard confirmation (.cnm-revisit-discard-confirm) protects unsaved edits, and Escape dismisses edit/remove boxes with focus restored`
    );

    // 4a. Destructive confirmation before DELETE + Cancel + Failure before commit + Filter change (orphan recovery)
    const preReloadDeleteRecoveryAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        cfg.capturedRequests = [];

        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-btn-remove-saved').click();

        const confirmBox = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-remove-confirm');
        const deleteReqsBeforeConfirm = cfg.capturedRequests.filter(r => r.method === 'DELETE').length;

        // Click Cancel -> verify box closes and zero DELETE requests sent
        confirmBox.querySelector('.cnm-revisit-btn-cancel-remove').click();
        const confirmBoxAfterCancel = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-remove-confirm');
        const deleteReqsAfterCancel = cfg.capturedRequests.filter(r => r.method === 'DELETE').length;

        // Re-open Remove, inject server failure before commit, click Confirm remove
        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-btn-remove-saved').click();
        cfg.failNextBookmarkDeleteBeforeCommit = true;
        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-btn-confirm-remove').click();

        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 40));
            if (document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-card-recovery')) break;
        }

        const cardStillExists = Boolean(document.getElementById('cnm-revisit-card-rev_saved_bm_${bmChemId}'));
        const recoveryBox = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmChemId} .cnm-revisit-card-recovery');

        return {
            confirmAppearedBeforeSend: Boolean(confirmBox) && deleteReqsBeforeConfirm === 0,
            cancelAbortedCleanly: !confirmBoxAfterCancel && deleteReqsAfterCancel === 0,
            cardStillExistsAfterFailedDelete: cardStillExists,
            recoveryVisibleOnCard: Boolean(recoveryBox)
        };
    })()`);

    assertBrowser(
        preReloadDeleteRecoveryAudit.confirmAppearedBeforeSend && preReloadDeleteRecoveryAudit.cancelAbortedCleanly,
        `Destructive removal shows confirmation prompt BEFORE any DELETE request is sent, and Cancel aborts cleanly`
    );
    assertBrowser(
        preReloadDeleteRecoveryAudit.cardStillExistsAfterFailedDelete && preReloadDeleteRecoveryAudit.recoveryVisibleOnCard,
        `Failed DELETE before commit keeps card visible (never removes unconfirmed) and renders .cnm-revisit-card-recovery`
    );

    await scrollAndCapture(tab, `#cnm-revisit-card-rev_saved_bm_${bmChemId}`, '10_revisit_recovery_controls_desktop.png');

    // Switch filter to Checks to revisit -> verify orphan recovery card stays visible -> then reload page!
    const orphanBeforeReload = await evaluate(tab, `(async () => {
        document.getElementById('cnm-revisit-pill-checks').click();
        await window.__cnmWaitRevisitIdle();
        const orphanCard = document.querySelector('.cnm-revisit-orphan-recovery-card');
        return {
            hasOrphanRecoveryCard: Boolean(orphanCard),
            orphanText: orphanCard ? orphanCard.textContent.trim() : ''
        };
    })()`);

    assertBrowser(
        orphanBeforeReload.hasOrphanRecoveryCard && orphanBeforeReload.orphanText.includes('Gibbs Spontaneity Sign'),
        `Changing filter to Checks to revisit preserves pending removal recovery via .cnm-revisit-orphan-recovery-card`
    );

    // Reload page at /dashboard/courses/revisit?category=checks and verify recovery survives reload,
    // test failed reconcile (keeps recovery), test live reconcile (server row still present -> keeps recovery),
    // test Retry vs Reconcile race guard, and finish Retry remove!
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=checks`);
    await checkPageClean(tab, 'My Revisit List After Reload With Pending Removal Recovery');
    await installTestFetchHarness(tab);

    const postReloadDeleteRecoveryAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const orphanAfterReload = document.querySelector('.cnm-revisit-orphan-recovery-card');
        if (!orphanAfterReload) return { survivedReload: false };

        // 1. Failed reconcile GET must keep recovery intact (never falsely confirm removal)
        cfg.failNextReconcileGet = true;
        orphanAfterReload.querySelector('.cnm-revisit-btn-reconcile-op').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            const btn = document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-btn-reconcile-op');
            if (btn && !btn.disabled) break;
        }
        const stillPendingAfterFailedReconcile = Boolean(document.querySelector('.cnm-revisit-orphan-recovery-card'));

        // 2. Real reconcile GET when bookmark row still exists on server -> keeps recovery available
        document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-btn-reconcile-op').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            const msg = document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-recovery-message')?.textContent.trim() || '';
            const btn = document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-btn-reconcile-op');
            if (msg.includes('still present') && btn && !btn.disabled) break;
        }
        const msgAfterPresentReconcile = document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-recovery-message')?.textContent.trim() || '';

        // 3. Retry vs Reconcile race guard: hold DELETE, click Retry remove, verify Reconcile is disabled and clicking it sends 0 extra requests
        cfg.capturedRequests = [];
        cfg.holdNextBookmarkDelete = true;
        document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-btn-retry-op').click();
        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 30));
            if (cfg.heldBookmarkDeleteResolvers.length > 0) break;
        }

        const reconcileBtnWhileInFlight = document.querySelector('.cnm-revisit-orphan-recovery-card .cnm-revisit-btn-reconcile-op');
        const reconcileDisabledDuringRetry = reconcileBtnWhileInFlight ? reconcileBtnWhileInFlight.disabled : false;
        if (reconcileBtnWhileInFlight) reconcileBtnWhileInFlight.click();
        await new Promise(r => setTimeout(r, 100));
        const reqCountDuringRace = cfg.capturedRequests.length;

        // Release held DELETE -> confirms removal and clears orphan recovery!
        while (cfg.heldBookmarkDeleteResolvers.length > 0) {
            const rel = cfg.heldBookmarkDeleteResolvers.shift();
            await rel();
        }
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (!document.querySelector('.cnm-revisit-orphan-recovery-card')) break;
        }

        const orphanGoneAfterConfirm = !document.querySelector('.cnm-revisit-orphan-recovery-card');
        const savedCountAfterConfirm = document.getElementById('cnm-revisit-count-saved')?.textContent.trim();

        return {
            survivedReload: true,
            stillPendingAfterFailedReconcile,
            stillPresentDetected: msgAfterPresentReconcile.includes('still present'),
            reconcileDisabledDuringRetry,
            reqCountDuringRace,
            orphanGoneAfterConfirm,
            savedCountAfterConfirm
        };
    })()`);

    assertBrowser(
        postReloadDeleteRecoveryAudit.survivedReload &&
        postReloadDeleteRecoveryAudit.stillPendingAfterFailedReconcile &&
        postReloadDeleteRecoveryAudit.stillPresentDetected &&
        postReloadDeleteRecoveryAudit.reconcileDisabledDuringRetry &&
        postReloadDeleteRecoveryAudit.reqCountDuringRace === 1 &&
        postReloadDeleteRecoveryAudit.orphanGoneAfterConfirm &&
        postReloadDeleteRecoveryAudit.savedCountAfterConfirm === '5',
        `Pending removal survived reload, kept recovery on reconcile failure & unremoved check, prevented Retry/Reconcile race (requests=${postReloadDeleteRecoveryAudit.reqCountDuringRace}), and confirmed removal (Saved=5)`
    );

    // 4b. Lost response after server commit on Edit Label + Reload + Reconcile status
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=saved`);
    await installTestFetchHarness(tab);

    const editLabelDropBeforeReload = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const visCard = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmVisId}');
        visCard.querySelector('.cnm-revisit-btn-edit-label').click();

        const inp = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-label-input');
        inp.value = 'Renamed Parallel Axis Visual';
        inp.dispatchEvent(new Event('input', { bubbles: true }));

        cfg.dropNextBookmarkUpdateAfterCommit = true;
        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-btn-save-label').click();

        for (let i = 0; i < 50; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-card-recovery')) break;
        }

        const titleBeforeConfirm = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-card-title')?.textContent.trim() || '';
        const recBox = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-card-recovery');
        const copyDraftBtn = recBox ? recBox.querySelector('.cnm-revisit-btn-copy-draft') : null;

        return {
            hasRecovery: Boolean(recBox),
            titleUnchangedWhileUnconfirmed: titleBeforeConfirm === 'Parallel Axis Shift Diagram',
            hasCopyDraftBtn: Boolean(copyDraftBtn)
        };
    })()`);

    assertBrowser(
        editLabelDropBeforeReload.hasRecovery &&
        editLabelDropBeforeReload.titleUnchangedWhileUnconfirmed &&
        editLabelDropBeforeReload.hasCopyDraftBtn,
        `RF-5B-03: Recovery box for unconfirmed label edit provides .cnm-revisit-btn-copy-draft action, keeping prior title until confirmed`
    );

    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=saved`);
    await installTestFetchHarness(tab);

    const editLabelReconcileAfterReload = await evaluate(tab, `(async () => {
        const recBtn = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-btn-reconcile-op');
        if (!recBtn) return { hasRecBtn: false };
        recBtn.click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (!document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-card-recovery')) break;
        }
        const newTitle = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-card-title')?.textContent.trim() || '';
        const recGone = !document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmVisId} .cnm-revisit-card-recovery');
        return { hasRecBtn: true, newTitle, recGone };
    })()`);

    assertBrowser(
        editLabelReconcileAfterReload.hasRecBtn &&
        editLabelReconcileAfterReload.newTitle === 'Renamed Parallel Axis Visual' &&
        editLabelReconcileAfterReload.recGone,
        `After reload, Reconcile status confirms committed bookmark label ("Renamed Parallel Axis Visual") and clears recovery`
    );

    // 4c-pre. RF-5B-06 & RF-5B-07 Browser Regression: Historical "Clear to me" receipt superseded by newer "Still unclear" report (both Reconcile status & Retry update) + zero private note in reconciliation payload
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=unclear`);
    await installTestFetchHarness(tab);

    const supersededClearDropSetup = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const l1Card = document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}');
        if (!l1Card) return { ok: false, reason: 'missing_l1_card' };

        // 1. Student clicks "✓ Mark Clear to me"; server commits clear_to_me, response dropped so Tab A keeps pendingOp
        cfg.dropNextUnderstandingPostAfterCommit = true;
        l1Card.querySelector('.cnm-revisit-btn-mark-clear').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery')) break;
        }

        // 2. Newer "Still unclear" report with private student note is recorded on server (e.g. from Lesson Player tab)
        const nonce = cfg.lastRestNonce || (document.documentElement.innerHTML.match(/restNonce\s*=\s*["']([^"']+)["']/) || [])[1] || '';
        const newerRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/understanding', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({
                state: 'still_unclear',
                note: 'SECRET_BROWSER_CONFUSION_NOTE_RF5B06',
                action_id: 's5b_browser_newer_unclear_1_' + Date.now()
            })
        });
        const newerJson = await newerRes.json();
        return {
            ok: newerRes.ok && newerJson.understanding && newerJson.understanding.state === 'still_unclear',
            hasRecoveryBeforeReload: Boolean(document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery'))
        };
    })()`);

    // Reload My Revisit List so stale pendingOp (act_clear_1) loads against fresh Still unclear server state, then click Reconcile status
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit?category=unclear`);
    await installTestFetchHarness(tab);

    const supersededReconcileAudit = await evaluate(tab, `(async () => {
        let capturedReconcilePayload = null;
        const origFetch = window.fetch;
        window.fetch = async function(...args) {
            const resp = await origFetch.apply(this, args);
            const u = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
            if (u.includes('/understanding?reconcile_action_id=')) {
                try { capturedReconcilePayload = await resp.clone().json(); } catch (e) {}
            }
            return resp;
        };

        const recBtn = document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-btn-reconcile-op');
        if (!recBtn) return { hasRecBtn: false };
        recBtn.click();

        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (!document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery')) break;
        }
        await window.__cnmWaitRevisitIdle();

        const cardStillVisibleAfterReconcile = Boolean(document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}'));
        const recoveryClearedAfterReconcile = !document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery');
        const unclearCountAfterReconcile = document.getElementById('cnm-revisit-count-unclear')?.textContent.trim();
        const globalFeedback = document.getElementById('cnm-revisit-global-feedback')?.textContent.trim() || '';
        const recObj = capturedReconcilePayload && capturedReconcilePayload.understanding
            ? capturedReconcilePayload.understanding.reconciled_action
            : null;
        const rawRecStr = JSON.stringify(recObj || {});

        // Now test Retry update path when historical Clear to me receipt is superseded by a newer Still unclear report
        const cfg = window.__cnmRevisitFetchConfig;
        cfg.dropNextUnderstandingPostAfterCommit = true;
        document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-btn-mark-clear').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery')) break;
        }

        const nonce = cfg.lastRestNonce || (document.documentElement.innerHTML.match(/restNonce\s*=\s*["']([^"']+)["']/) || [])[1] || '';
        await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/understanding', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({
                state: 'still_unclear',
                note: 'SECRET_BROWSER_CONFUSION_NOTE_RF5B06_RETRY',
                action_id: 's5b_browser_newer_unclear_2_' + Date.now()
            })
        });

        document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-btn-retry-op').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (!document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery')) break;
        }
        await window.__cnmWaitRevisitIdle();

        const cardStillVisibleAfterRetry = Boolean(document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}'));
        const recoveryClearedAfterRetry = !document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery');
        const unclearCountAfterRetry = document.getElementById('cnm-revisit-count-unclear')?.textContent.trim();

        return {
            hasRecBtn: true,
            recSupersededFlag: Boolean(recObj && recObj.superseded === true && recObj.is_current === false),
            noPrivateNoteInReceipt: !rawRecStr.includes('SECRET_BROWSER_CONFUSION_NOTE') && !(recObj && recObj.payload && 'note' in recObj.payload),
            cardStillVisibleAfterReconcile,
            recoveryClearedAfterReconcile,
            unclearCountAfterReconcile,
            supersededFeedbackShown: globalFeedback.includes('superseded'),
            cardStillVisibleAfterRetry,
            recoveryClearedAfterRetry,
            unclearCountAfterRetry
        };
    })()`);

    assertBrowser(
        supersededClearDropSetup.ok &&
        supersededClearDropSetup.hasRecoveryBeforeReload &&
        supersededReconcileAudit.hasRecBtn &&
        supersededReconcileAudit.recSupersededFlag &&
        supersededReconcileAudit.noPrivateNoteInReceipt &&
        supersededReconcileAudit.cardStillVisibleAfterReconcile &&
        supersededReconcileAudit.recoveryClearedAfterReconcile &&
        supersededReconcileAudit.unclearCountAfterReconcile === '2' &&
        supersededReconcileAudit.supersededFeedbackShown &&
        supersededReconcileAudit.cardStillVisibleAfterRetry &&
        supersededReconcileAudit.recoveryClearedAfterRetry &&
        supersededReconcileAudit.unclearCountAfterRetry === '2',
        `RF-5B-06 & RF-5B-07: Historical Clear to me receipt leaks zero private text and never hides a newer Still unclear report on either Reconcile status or Retry update (Still unclear stays 2)`
    );

    // 4c. Lost response after server commit on "✓ Mark Clear to me" + Idempotent Retry convergence
    const unclearClearRecoveryAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        document.getElementById('cnm-revisit-pill-unclear').click();
        await window.__cnmWaitRevisitIdle();

        const l1Card = document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}');
        cfg.dropNextUnderstandingPostAfterCommit = true;
        l1Card.querySelector('.cnm-revisit-btn-mark-clear').click();

        for (let i = 0; i < 50; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-card-recovery')) break;
        }

        const stillVisibleWhenUnconfirmed = Boolean(document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}'));

        // Click Retry update -> replays identical action_id idempotently -> confirms Clear to me -> removes card!
        document.querySelector('#cnm-revisit-card-rev_unclear_l_${physLesson1Id} .cnm-revisit-btn-retry-op').click();
        for (let i = 0; i < 50; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (!document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}')) break;
        }

        return {
            stillVisibleWhenUnconfirmed,
            removedAfterIdempotentRetry: !document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}'),
            unclearCountAfter: document.getElementById('cnm-revisit-count-unclear')?.textContent.trim()
        };
    })()`);

    assertBrowser(
        unclearClearRecoveryAudit.stillVisibleWhenUnconfirmed &&
        unclearClearRecoveryAudit.removedAfterIdempotentRetry &&
        unclearClearRecoveryAudit.unclearCountAfter === '1',
        `Lost response on "Mark Clear to me" keeps item visible until idempotent Retry confirms Clear to me (Still unclear decrements to 1)`
    );

    // =========================================================================
    // 5. STALE QUERY ORDERING + BOTH OVERLAPPING FILTER/MUTATION ORDERS + FRESH READ
    // =========================================================================
    console.log('\n--- 5. Stale Query Protection, Both Overlapping Filter/Mutation Response Orders & Fresh Read ---');

    // 5a. Stale older success & older failure ignored after newer query completes
    const staleQueryAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const pillChecks = document.getElementById('cnm-revisit-pill-checks');
        const pillSaved = document.getElementById('cnm-revisit-pill-saved');
        const pillAll = document.getElementById('cnm-revisit-pill-all');

        // Hold older success (Checks) AND older failure (Saved), then run newer query (All = 7 items: 5 Saved + 1 Unclear + 1 Check)
        cfg.heldRevisitQueryResolvers = [];
        cfg.holdNextRevisitQuery = true;
        cfg.heldRevisitQueryMode = 'success';
        pillChecks.click();
        for (let i = 0; i < 40; i++) {
            if (cfg.heldRevisitQueryResolvers.length >= 1) break;
            await new Promise(r => setTimeout(r, 40));
        }

        cfg.holdNextRevisitQuery = true;
        cfg.heldRevisitQueryMode = 'failure';
        pillSaved.click();
        for (let i = 0; i < 40; i++) {
            if (cfg.heldRevisitQueryResolvers.length >= 2) break;
            await new Promise(r => setTimeout(r, 40));
        }

        // Latest query: All
        pillAll.click();
        await window.__cnmWaitRevisitIdle();
        const latestCountBeforeStaleRelease = document.querySelectorAll('.cnm-revisit-item-card').length;

        // Release both older responses (1 success + 1 failure)
        while (cfg.heldRevisitQueryResolvers.length > 0) {
            const rel = cfg.heldRevisitQueryResolvers.shift();
            await rel();
        }
        await new Promise(r => setTimeout(r, 200));

        const root = document.getElementById('cnm-revisit-list-root');
        return {
            latestCountBeforeStaleRelease,
            countAfterStaleRelease: document.querySelectorAll('.cnm-revisit-item-card').length,
            activeCatAfterStaleRelease: root.getAttribute('data-active-category'),
            statusAfterStaleRelease: root.getAttribute('data-revisit-status'),
            urlSearch: window.location.search
        };
    })()`);

    assertBrowser(
        staleQueryAudit.latestCountBeforeStaleRelease === 7 &&
        staleQueryAudit.countAfterStaleRelease === 7 &&
        staleQueryAudit.activeCatAfterStaleRelease === 'all' &&
        staleQueryAudit.statusAfterStaleRelease === 'ok',
        `Latest Revisit query remains authoritative: delayed older success and delayed older failure are ignored (activeCategory=all, count=7)`
    );

    // 5b. ORDER 1: Start mutation (Edit label on Formula card), switch filter (All -> Saved) while mutation is in flight, then release mutation
    const order1Audit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const frmCardBefore = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmFrmId}');
        frmCardBefore.querySelector('.cnm-revisit-btn-edit-label').click();

        const inp = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmFrmId} .cnm-revisit-label-input');
        inp.value = 'Order1 Confirmed Formula Label';
        inp.dispatchEvent(new Event('input', { bubbles: true }));

        cfg.heldBookmarkUpdateResolvers = [];
        cfg.holdNextBookmarkUpdate = true;
        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmFrmId} .cnm-revisit-btn-save-label').click();
        for (let i = 0; i < 40; i++) {
            if (cfg.heldBookmarkUpdateResolvers.length > 0) break;
            await new Promise(r => setTimeout(r, 40));
        }
        document.getElementById('cnm-revisit-card-rev_saved_bm_${bmFrmId}').setAttribute('data-dom-gen', 'before_order1_filter');

        // Switch filter from All -> Saved while label update is in flight
        document.getElementById('cnm-revisit-pill-saved').click();
        await window.__cnmWaitRevisitIdle();

        const replacementCardInFlight = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmFrmId}');
        const wasReplaced = Boolean(replacementCardInFlight && !replacementCardInFlight.hasAttribute('data-dom-gen'));
        const editDisabledInFlight = replacementCardInFlight ? replacementCardInFlight.querySelector('.cnm-revisit-btn-edit-label')?.disabled : false;

        // Release held POST /bookmarks/{id}
        while (cfg.heldBookmarkUpdateResolvers.length > 0) {
            const rel = cfg.heldBookmarkUpdateResolvers.shift();
            await rel();
        }
        await new Promise(r => setTimeout(r, 200));

        const cardAfterConfirm = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmFrmId}');
        return {
            wasReplaced,
            editDisabledInFlight,
            confirmedTitle: cardAfterConfirm ? cardAfterConfirm.querySelector('.cnm-revisit-card-title')?.textContent.trim() : '',
            activeCat: document.getElementById('cnm-revisit-list-root').getAttribute('data-active-category')
        };
    })()`);

    assertBrowser(
        order1Audit.wasReplaced &&
        order1Audit.editDisabledInFlight &&
        order1Audit.confirmedTitle === 'Order1 Confirmed Formula Label' &&
        order1Audit.activeCat === 'saved',
        `Order 1 (Mutation Resolves After Filter Rerender): Replacement card stays busy while in flight and reflects confirmed label ("Order1 Confirmed Formula Label") on Saved filter`
    );

    // 5c. ORDER 2 (Older Revisit Snapshot Arrives AFTER Confirmed Mutation) + Subsequent Fresh Read:
    // Covers Label Edit (Order 2a), Bookmark Removal (Order 2b), and Understanding Clear + Fresh Read (Order 2c)
    const order2AndFreshReadAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmRevisitFetchConfig;
        const bootJson = JSON.parse(document.getElementById('cnm-revisit-initial-payload').textContent || '{}');
        const nonce = bootJson.rest_nonce || '';

        // --- Order 2a (Label Edit on Handbook card):
        // Currently on category=saved. Hold GET /courses/revisit?category=all (contains old label 'Parallel Axis Proof Section'),
        // complete & confirm Edit label ('Order2 Confirmed Handbook Label'), then release held GET!
        cfg.heldRevisitQueryResolvers = [];
        cfg.heldRevisitQueryServerSnapshots = [];
        cfg.holdNextRevisitQuery = true;
        cfg.heldRevisitQueryMode = 'success';
        document.getElementById('cnm-revisit-pill-all').click();
        for (let i = 0; i < 60; i++) {
            if (cfg.heldRevisitQueryResolvers.length > 0 && cfg.heldRevisitQueryServerSnapshots.length > 0) break;
            await new Promise(r => setTimeout(r, 40));
        }

        const hbCardBefore = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmHbId}');
        hbCardBefore.querySelector('.cnm-revisit-btn-edit-label').click();
        const hbInp = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmHbId} .cnm-revisit-label-input');
        hbInp.value = 'Order2 Confirmed Handbook Label';
        hbInp.dispatchEvent(new Event('input', { bubbles: true }));
        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmHbId} .cnm-revisit-btn-save-label').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 40));
            const t = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmHbId} .cnm-revisit-card-title')?.textContent.trim();
            if (t === 'Order2 Confirmed Handbook Label') break;
        }

        // Release held GET (category=all) containing old pre-edit label
        while (cfg.heldRevisitQueryResolvers.length > 0) {
            const rel = cfg.heldRevisitQueryResolvers.shift();
            await rel();
        }
        await window.__cnmWaitRevisitIdle();
        const order2aTitleAfterHeldRelease = document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmHbId} .cnm-revisit-card-title')?.textContent.trim() || '';
        const order2aActiveCat = document.getElementById('cnm-revisit-list-root').getAttribute('data-active-category');

        // --- Order 2b (Removal of unavailable visual bookmark bmMissId):
        // Currently on category=all. Hold GET /courses/revisit?category=saved (contains bmMissId),
        // complete & confirm Remove on bmMissId, then release held GET!
        cfg.heldRevisitQueryResolvers = [];
        cfg.heldRevisitQueryServerSnapshots = [];
        cfg.holdNextRevisitQuery = true;
        cfg.heldRevisitQueryMode = 'success';
        document.getElementById('cnm-revisit-pill-saved').click();
        for (let i = 0; i < 60; i++) {
            if (cfg.heldRevisitQueryResolvers.length > 0 && cfg.heldRevisitQueryServerSnapshots.length > 0) break;
            await new Promise(r => setTimeout(r, 40));
        }

        const missCard = document.getElementById('cnm-revisit-card-rev_saved_bm_${bmMissId}');
        missCard.querySelector('.cnm-revisit-btn-remove-saved').click();
        document.querySelector('#cnm-revisit-card-rev_saved_bm_${bmMissId} .cnm-revisit-btn-confirm-remove').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 40));
            if (!document.getElementById('cnm-revisit-card-rev_saved_bm_${bmMissId}')) break;
        }

        while (cfg.heldRevisitQueryResolvers.length > 0) {
            const rel = cfg.heldRevisitQueryResolvers.shift();
            await rel();
        }
        await window.__cnmWaitRevisitIdle();
        const order2bCardStillGone = !document.getElementById('cnm-revisit-card-rev_saved_bm_${bmMissId}');
        const order2bSavedCount = document.querySelectorAll('.cnm-revisit-item-card').length;

        // --- Order 2c (Mark Clear to me vs Older Snapshot + Subsequent Fresh Authoritative Read):
        // First mark Lesson 1 still_unclear on server & refresh All so unclear:${physLesson1Id} is visible
        await window.__cnmOrigFetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/understanding', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({ state: 'still_unclear', action_id: 'brw_readd_unc_' + Date.now() })
        });
        document.getElementById('cnm-revisit-pill-all').click();
        await window.__cnmWaitRevisitIdle();

        // Hold GET /courses/revisit?category=unclear (contains Lesson 1 + Lesson 2 = 2 unclear items),
        // complete & confirm "Mark Clear to me" on Lesson 1, then release held GET!
        cfg.heldRevisitQueryResolvers = [];
        cfg.heldRevisitQueryServerSnapshots = [];
        cfg.holdNextRevisitQuery = true;
        cfg.heldRevisitQueryMode = 'success';
        document.getElementById('cnm-revisit-pill-unclear').click();
        for (let i = 0; i < 60; i++) {
            if (cfg.heldRevisitQueryResolvers.length > 0 && cfg.heldRevisitQueryServerSnapshots.length > 0) break;
            await new Promise(r => setTimeout(r, 40));
        }

        const l1UncCard = document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}');
        l1UncCard.querySelector('.cnm-revisit-btn-mark-clear').click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 40));
            if (!document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}')) break;
        }

        while (cfg.heldRevisitQueryResolvers.length > 0) {
            const rel = cfg.heldRevisitQueryResolvers.shift();
            await rel();
        }
        await window.__cnmWaitRevisitIdle();
        const order2cLesson1StayedCleared = !document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}');
        const order2cUnclearCount = document.querySelectorAll('.cnm-revisit-item-card').length;

        // Now perform a LATER server change (mark Lesson 1 still_unclear again) and dispatch a FRESH authoritative query!
        await window.__cnmOrigFetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/understanding', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({ state: 'still_unclear', action_id: 'brw_fresh_unc_' + Date.now() })
        });
        document.getElementById('cnm-revisit-filter-form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await window.__cnmWaitRevisitIdle();

        const freshReadReflectedLesson1 = Boolean(document.getElementById('cnm-revisit-card-rev_unclear_l_${physLesson1Id}'));
        const freshReadUnclearCount = document.querySelectorAll('.cnm-revisit-item-card').length;

        return {
            order2aTitleAfterHeldRelease,
            order2aActiveCat,
            order2bCardStillGone,
            order2bSavedCount,
            order2cLesson1StayedCleared,
            order2cUnclearCount,
            freshReadReflectedLesson1,
            freshReadUnclearCount
        };
    })()`);

    assertBrowser(
        order2AndFreshReadAudit.order2aTitleAfterHeldRelease === 'Order2 Confirmed Handbook Label' &&
        order2AndFreshReadAudit.order2aActiveCat === 'all',
        `Order 2a (Older Snapshot After Label Edit): Held Revisit response (category=all) renders filter results while preserving confirmed "Order2 Confirmed Handbook Label"`
    );
    assertBrowser(
        order2AndFreshReadAudit.order2bCardStillGone &&
        order2AndFreshReadAudit.order2bSavedCount === 4,
        `Order 2b (Older Snapshot After Removal): Held Revisit response (category=saved) renders 4 remaining Saved cards without resurrecting confirmed-removed bookmark`
    );
    assertBrowser(
        order2AndFreshReadAudit.order2cLesson1StayedCleared &&
        order2AndFreshReadAudit.order2cUnclearCount === 1,
        `Order 2c (Older Snapshot After Mark Clear to me): Held Revisit response (category=unclear) preserves confirmed Clear to me state (1 remaining unclear item)`
    );
    assertBrowser(
        order2AndFreshReadAudit.freshReadReflectedLesson1 &&
        order2AndFreshReadAudit.freshReadUnclearCount === 2,
        `Subsequent Fresh Authoritative Read: Fresh GET /courses/revisit dispatched after confirmation reflects later server change (2 unclear items)`
    );

    // =========================================================================
    // 6. MOBILE (390x844) & COMPACT MOBILE (320px) INTERACTIVE CONTROLS & OVERFLOW
    // =========================================================================
    console.log('\n--- 6. Mobile (390x844) & Compact Mobile (320px) Layout, Touch Targets & Overflow ---');

    await setViewport(tab, 390, 844, true);
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/revisit`);
    await checkPageClean(tab, 'My Revisit List Mobile (390x844)');

    const mobile390Audit = await evaluate(tab, `(async () => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;

        const waitMobileIdle = async () => {
            for (let i = 0; i < 200; i++) {
                await new Promise(r => setTimeout(r, 50));
                const l = document.getElementById('cnm-revisit-loading-state');
                if (!l || window.getComputedStyle(l).display === 'none') break;
            }
            await new Promise(r => setTimeout(r, 50));
        };

        const savedPill = document.getElementById('cnm-revisit-pill-saved');
        const allPill = document.getElementById('cnm-revisit-pill-all');
        savedPill.click();
        await waitMobileIdle();
        const savedCountMobile = document.querySelectorAll('.cnm-revisit-item-card').length;

        allPill.click();
        await waitMobileIdle();
        const allCountMobile = document.querySelectorAll('.cnm-revisit-item-card').length;

        const pillH = Math.round(allPill.getBoundingClientRect().height);
        const subjH = Math.round(document.getElementById('cnm-revisit-subject-filter').getBoundingClientRect().height);
        const openBtnH = Math.round(document.querySelector('.cnm-revisit-open-btn').getBoundingClientRect().height);
        const editBtnH = Math.round(document.querySelector('.cnm-revisit-btn-edit-label').getBoundingClientRect().height);

        let maxChildBleed390 = 0;
        document.querySelectorAll('.cnm-revisit-item-card').forEach(card => {
            const cRect = card.getBoundingClientRect();
            card.querySelectorAll('.cnm-revisit-card-title, .cnm-revisit-card-subline, .cnm-revisit-why-text, .cnm-revisit-private-note, .cnm-revisit-source-unavailable-banner, .cnm-revisit-recovery-message').forEach(ch => {
                const r = ch.getBoundingClientRect();
                const bleed = Math.max(0, r.right - cRect.right, ch.scrollWidth - ch.clientWidth);
                if (bleed > maxChildBleed390) maxChildBleed390 = bleed;
            });
        });

        return {
            scrollW,
            clientW,
            noOverflow: scrollW <= clientW + 2,
            maxChildBleed390: Math.round(maxChildBleed390),
            savedCountMobile,
            allCountMobile,
            pillH,
            subjH,
            openBtnH,
            editBtnH
        };
    })()`);

    assertBrowser(
        mobile390Audit.noOverflow,
        `Mobile (390x844) My Revisit List has zero horizontal overflow (scrollWidth=${mobile390Audit.scrollW}, clientWidth=${mobile390Audit.clientW})`
    );
    assertBrowser(
        mobile390Audit.maxChildBleed390 <= 1,
        `RF-5B-08: Mobile (390x844) long unbroken note/title strings wrap cleanly inside card bounds (maxBleed=${mobile390Audit.maxChildBleed390}px)`
    );
    assertBrowser(
        mobile390Audit.pillH >= 44 && mobile390Audit.subjH >= 44 && mobile390Audit.openBtnH >= 44 && mobile390Audit.editBtnH >= 44,
        `Mobile (390x844) primary & card controls meet >=44px touch target minimum (pill=${mobile390Audit.pillH}px, select=${mobile390Audit.subjH}px, open=${mobile390Audit.openBtnH}px, edit=${mobile390Audit.editBtnH}px)`
    );
    assertBrowser(
        mobile390Audit.savedCountMobile === 4 && mobile390Audit.allCountMobile === 7,
        `Mobile (390x844) interactive category filtering works cleanly (Saved=${mobile390Audit.savedCountMobile}, All=${mobile390Audit.allCountMobile})`
    );

    await scrollAndCapture(tab, '#cnm-revisit-list-root', '11_revisit_controls_mobile_390px.png');
    await scrollAndCapture(tab, '#cnm-revisit-card-rev_unclear_l_' + physLesson1Id, '12_revisit_cards_mobile_390px.png');

    await setViewport(tab, 320, 740, true);
    await new Promise(r => setTimeout(r, 300));
    const mobile320Audit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        let maxChildBleed320 = 0;
        document.querySelectorAll('.cnm-revisit-item-card').forEach(card => {
            const cRect = card.getBoundingClientRect();
            card.querySelectorAll('.cnm-revisit-card-title, .cnm-revisit-card-subline, .cnm-revisit-why-text, .cnm-revisit-private-note, .cnm-revisit-source-unavailable-banner, .cnm-revisit-recovery-message').forEach(ch => {
                const r = ch.getBoundingClientRect();
                const bleed = Math.max(0, r.right - cRect.right, ch.scrollWidth - ch.clientWidth);
                if (bleed > maxChildBleed320) maxChildBleed320 = bleed;
            });
        });
        return {
            scrollW,
            clientW,
            noOverflow: scrollW <= clientW + 2,
            maxChildBleed320: Math.round(maxChildBleed320)
        };
    })()`);

    assertBrowser(
        mobile320Audit.noOverflow,
        `Compact Mobile (320px) My Revisit List reflows cleanly with zero horizontal overflow (scrollWidth=${mobile320Audit.scrollW}, clientWidth=${mobile320Audit.clientW})`
    );
    assertBrowser(
        mobile320Audit.maxChildBleed320 <= 1,
        `RF-5B-08: Compact Mobile (320px) long unbroken note/title strings wrap cleanly inside card bounds (maxBleed=${mobile320Audit.maxChildBleed320}px)`
    );

    await scrollAndCapture(tab, '#cnm-revisit-card-rev_unclear_l_' + physLesson1Id, '13_revisit_compact_mobile_320px.png');

    await closeCdpTab(tab);
    cleanup();
    console.log(`\n  [SUMMARY] Slice 5B Browser Assertions Passed: ${passCount}`);
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL Browser Test Error:', err);
    process.exit(1);
});
