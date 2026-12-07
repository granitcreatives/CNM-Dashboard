const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let studentId = '';
    let physCourseId = '';
    let chemCourseId = '';
    let physChap1Id = '';
    let physChap2Id = '';
    let chemChap1Id = '';
    let physLesson1Id = '';
    let physLesson2Id = '';
    let chemLesson1Id = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\reconnect_slice5a';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence\\reconnect_slice5a';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--phys-course-id') physCourseId = args[++i];
        if (args[i] === '--chem-course-id') chemCourseId = args[++i];
        if (args[i] === '--phys-chap1-id') physChap1Id = args[++i];
        if (args[i] === '--phys-chap2-id') physChap2Id = args[++i];
        if (args[i] === '--chem-chap1-id') chemChap1Id = args[++i];
        if (args[i] === '--phys-lesson1-id') physLesson1Id = args[++i];
        if (args[i] === '--phys-lesson2-id') physLesson2Id = args[++i];
        if (args[i] === '--chem-lesson1-id') chemLesson1Id = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs5a_cdp_'));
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
        console.error('FATAL: Slice 5A Browser journey timed out after 140s');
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
        await new Promise(r => setTimeout(r, 450));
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
            if (window.__cnmTestFetchHarnessInstalled) return;
            window.__cnmTestFetchHarnessInstalled = true;
            const origFetch = window.fetch.bind(window);
            window.__cnmTestFetchConfig = {
                failNextLibraryQuery: false,
                holdNextLibraryQuery: false,
                heldLibraryQueryMode: 'success', // 'success' | 'failure'
                heldLibraryQueryResolvers: [],
                heldLibraryQueryServerSnapshots: [],
                failNextBookmarkSaveBeforeCommit: false,
                failNextBookmarkDeleteBeforeCommit: false,
                dropNextBookmarkSaveAfterCommit: false,
                dropNextBookmarkDeleteAfterCommit: false,
                holdNextBookmarkSave: false,
                heldBookmarkSaveResolvers: [],
                holdNextBookmarkDelete: false,
                heldBookmarkDeleteResolvers: [],
                failNextBookmarkReconcile: false,
                capturedRequests: []
            };
            window.__cnmWaitLibraryIdle = async function(maxMs = 4000) {
                const start = Date.now();
                await new Promise(r => setTimeout(r, 40));
                while (Date.now() - start < maxMs) {
                    const loadingEl = document.getElementById('cnm-library-loading-state');
                    if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
                    await new Promise(r => setTimeout(r, 40));
                }
                await new Promise(r => setTimeout(r, 40));
            };
            window.fetch = async function(input, init) {
                const url = typeof input === 'string' ? input : (input && input.url ? input.url : String(input));
                const method = (init && init.method ? init.method : 'GET').toUpperCase();
                const cfg = window.__cnmTestFetchConfig;
                cfg.capturedRequests.push({
                    url,
                    method,
                    body: init && init.body ? String(init.body) : ''
                });

                if (url.includes('/courses/library') && method === 'GET') {
                    if (cfg.holdNextLibraryQuery) {
                        cfg.holdNextLibraryQuery = false;
                        const mode = cfg.heldLibraryQueryMode || 'success';
                        let heldRealRes = null;
                        if (mode === 'success') {
                            heldRealRes = await origFetch(input, init);
                            try {
                                const clonedJson = await heldRealRes.clone().json();
                                cfg.heldLibraryQueryServerSnapshots.push(clonedJson);
                            } catch (e) {}
                        }
                        return new Promise((resolve) => {
                            cfg.heldLibraryQueryResolvers.push(async () => {
                                if (mode === 'failure') {
                                    resolve(new Response(JSON.stringify({
                                        error: 'query_failure',
                                        state: 'query_failure',
                                        message: 'Simulated delayed stale query failure.'
                                    }), {
                                        status: 500,
                                        headers: { 'Content-Type': 'application/json' }
                                    }));
                                } else {
                                    resolve(heldRealRes);
                                }
                            });
                        });
                    }
                    if (cfg.failNextLibraryQuery) {
                        cfg.failNextLibraryQuery = false;
                        return new Response(JSON.stringify({
                            error: 'query_failure',
                            state: 'query_failure',
                            message: 'Concept Library resources could not be loaded right now. Please retry.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                }

                if (url.includes('/bookmarks') && method === 'POST') {
                    if (cfg.holdNextBookmarkSave) {
                        cfg.holdNextBookmarkSave = false;
                        const realPromise = origFetch(input, init);
                        return new Promise((resolve, reject) => {
                            cfg.heldBookmarkSaveResolvers.push(async () => {
                                try {
                                    const realRes = await realPromise;
                                    resolve(realRes);
                                } catch (err) {
                                    reject(err);
                                }
                            });
                        });
                    }
                    if (cfg.failNextBookmarkSaveBeforeCommit) {
                        cfg.failNextBookmarkSaveBeforeCommit = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            message: 'Simulated server failure before bookmark persistence.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                    if (cfg.dropNextBookmarkSaveAfterCommit) {
                        cfg.dropNextBookmarkSaveAfterCommit = false;
                        const realRes = await origFetch(input, init);
                        await realRes.clone().text();
                        throw new Error('Simulated lost network response after server commit');
                    }
                }

                if (url.includes('/bookmarks/') && method === 'DELETE') {
                    if (cfg.holdNextBookmarkDelete) {
                        cfg.holdNextBookmarkDelete = false;
                        const realPromise = origFetch(input, init);
                        return new Promise((resolve, reject) => {
                            cfg.heldBookmarkDeleteResolvers.push(async () => {
                                try {
                                    const realRes = await realPromise;
                                    resolve(realRes);
                                } catch (err) {
                                    reject(err);
                                }
                            });
                        });
                    }
                    if (cfg.failNextBookmarkDeleteBeforeCommit) {
                        cfg.failNextBookmarkDeleteBeforeCommit = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            message: 'An internal error occurred while deleting the bookmark. Please try again.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }
                    if (cfg.dropNextBookmarkDeleteAfterCommit) {
                        cfg.dropNextBookmarkDeleteAfterCommit = false;
                        const realRes = await origFetch(input, init);
                        await realRes.clone().text();
                        throw new Error('Simulated lost network response after server delete commit');
                    }
                }

                if (url.includes('/bookmarks') && method === 'GET') {
                    if (cfg.failNextBookmarkReconcile) {
                        cfg.failNextBookmarkReconcile = false;
                        return new Response(JSON.stringify({
                            error: 'server_error',
                            message: 'An internal error occurred while retrieving bookmarks. Please try again.'
                        }), {
                            status: 500,
                            headers: { 'Content-Type': 'application/json' }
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
            await new Promise(r => setTimeout(r, 250));
        }
        const shot = await tab.send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        const p1 = path.join(evidenceDir, filename);
        const p2 = path.join(artifactDir, filename);
        fs.writeFileSync(p1, buf);
        fs.writeFileSync(p2, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes, scrolled to ${selector || 'top'})`);
    }

    const tab = await createCdpTab();

    // =========================================================================
    // 1. CONCEPT LIBRARY SHELL ENTRY, PUBLISHED RESOURCE DISPLAY & UNAVAILABLE SECTION
    // =========================================================================
    console.log('\n--- 1. Concept Library Shell Entry, Published Resources & Unavailable Reporting ---');
    await setViewport(tab, 1440, 900, false);

    const libraryUrl = `${siteUrl}/dashboard/courses/library`;
    await navigateAndWait(tab, libraryUrl);
    await installTestFetchHarness(tab);
    await checkPageClean(tab, 'Concept Library Initial Load (1440x900)');

    const initAudit = await evaluate(tab, `(() => {
        const root = document.getElementById('cnm-concept-library-root');
        const sidebarActive = document.querySelector('aside a[aria-current="page"]');
        const cards = Array.from(document.querySelectorAll('.cnm-library-resource-card'));
        const unavCards = Array.from(document.querySelectorAll('.cnm-library-card-unavailable'));
        const unavSection = document.getElementById('cnm-library-unavailable-section');
        const searchBtn = document.getElementById('cnm-btn-library-search');
        const firstOpenLink = document.querySelector('.cnm-library-open-link');
        const firstBmBtn = document.querySelector('.cnm-library-bookmark-btn');
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        const allTitles = cards.map(c => c.getAttribute('data-resource-title') || '');

        return {
            hasRoot: Boolean(root),
            libraryStatus: root ? root.getAttribute('data-library-status') : '',
            bookmarksStatus: root ? root.getAttribute('data-bookmarks-status') : '',
            totalPublished: root ? parseInt(root.getAttribute('data-total-published') || '0', 10) : 0,
            filteredCount: root ? parseInt(root.getAttribute('data-filtered-count') || '0', 10) : 0,
            cardCount: cards.length,
            unavCount: unavCards.length,
            unavSectionVisible: unavSection ? window.getComputedStyle(unavSection).display !== 'none' : false,
            sidebarActiveHref: sidebarActive ? sidebarActive.getAttribute('href') : '',
            sidebarActiveText: sidebarActive ? sidebarActive.textContent.trim() : '',
            hasDraftSecret: allTitles.some(t => t.includes('Secret Draft')),
            hasBrokenInPublished: allTitles.some(t => t.includes('Broken Missing Gyroscope')),
            searchBtnHeight: searchBtn ? Math.round(searchBtn.getBoundingClientRect().height) : 0,
            openLinkHeight: firstOpenLink ? Math.round(firstOpenLink.getBoundingClientRect().height) : 0,
            bmBtnHeight: firstBmBtn ? Math.round(firstBmBtn.getBoundingClientRect().height) : 0,
            noHorizontalOverflow: scrollW <= clientW + 2
        };
    })()`);

    assertBrowser(initAudit.hasRoot && initAudit.libraryStatus === 'ok' && initAudit.bookmarksStatus === 'ok', 'Concept Library root rendered with status = ok and bookmarks_status = ok');
    assertBrowser(
        initAudit.sidebarActiveHref.includes('/dashboard/courses/library') && initAudit.sidebarActiveText.includes('Concept Library'),
        `RECONNECT sidebar highlights Concept Library as active page (text="${initAudit.sidebarActiveText}")`
    );
    assertBrowser(
        initAudit.totalPublished === 8 && initAudit.cardCount === 8,
        `Rendered all 8 published Concept Library resources across Physics & Chemistry (found ${initAudit.cardCount})`
    );
    assertBrowser(!initAudit.hasDraftSecret, 'Draft lesson visual is strictly excluded from student Concept Library');
    assertBrowser(!initAudit.hasBrokenInPublished, 'Broken visual with missing file is excluded from active published cards');
    assertBrowser(
        initAudit.unavSectionVisible && initAudit.unavCount === 2,
        `Unavailable Resources section honestly reports 2 configured-but-unavailable items (found ${initAudit.unavCount})`
    );
    assertBrowser(
        initAudit.searchBtnHeight >= 44 && initAudit.openLinkHeight >= 44 && initAudit.bmBtnHeight >= 44,
        `Primary controls meet >=44px touch target minimum (search=${initAudit.searchBtnHeight}px, open=${initAudit.openLinkHeight}px, save=${initAudit.bmBtnHeight}px)`
    );
    assertBrowser(initAudit.noHorizontalOverflow, 'Desktop (1440x900) Concept Library has zero horizontal overflow');

    await scrollAndCapture(tab, '#cnm-concept-library-root', '01_library_all_resources_desktop.png');
    await scrollAndCapture(tab, '#cnm-library-unavailable-section', '02_library_unavailable_resources_desktop.png');

    // =========================================================================
    // 2. FILTERING BY VISIBLE UI CONTROLS & AUTHORITATIVE LATEST QUERY (REPAIR 1)
    // =========================================================================
    console.log('\n--- 2. Filtering via Visible Controls & Authoritative Latest Query Ordering ---');

    // 2a. Filter by Subject = physics using visible dropdown change event
    const physFilterAudit = await evaluate(tab, `(async () => {
        const subjSel = document.getElementById('cnm-library-subject-filter');
        subjSel.value = 'physics';
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        for (let i = 0; i < 30; i++) {
            await new Promise(r => setTimeout(r, 50));
            const root = document.getElementById('cnm-concept-library-root');
            const loadingEl = document.getElementById('cnm-library-loading-state');
            const isLoading = loadingEl ? window.getComputedStyle(loadingEl).display !== 'none' : false;
            if (!isLoading && root && root.getAttribute('data-active-subject') === 'physics') break;
        }

        const cards = Array.from(document.querySelectorAll('.cnm-library-resource-card'));
        const chapOpts = Array.from(document.querySelectorAll('#cnm-library-chapter-filter option')).map(o => o.value);
        return {
            cardCount: cards.length,
            allPhysics: cards.every(c => c.getAttribute('data-subject-key') === 'physics'),
            chapOptionCount: chapOpts.length,
            urlSearch: window.location.search
        };
    })()`);

    assertBrowser(
        physFilterAudit.cardCount === 6 && physFilterAudit.allPhysics,
        `Subject filter subject=physics narrows list to 6 Physics resources (found ${physFilterAudit.cardCount})`
    );
    assertBrowser(
        physFilterAudit.chapOptionCount === 3,
        `Subject filter subject=physics scopes Chapter dropdown to All Chapters + 2 Physics chapters (found ${physFilterAudit.chapOptionCount} options)`
    );
    assertBrowser(physFilterAudit.urlSearch.includes('subject=physics'), 'URL query state synced with subject=physics');

    // 2b. Filter by Chapter = section_{physChap2Id} using visible dropdown change event
    const chap2Key = `section_${physChap2Id}`;
    const chapFilterAudit = await evaluate(tab, `(async () => {
        const chapSel = document.getElementById('cnm-library-chapter-filter');
        chapSel.value = ${JSON.stringify(chap2Key)};
        chapSel.dispatchEvent(new Event('change', { bubbles: true }));
        await window.__cnmWaitLibraryIdle();

        const cards = Array.from(document.querySelectorAll('.cnm-library-resource-card'));
        return {
            cardCount: cards.length,
            firstSourceId: cards[0] ? cards[0].getAttribute('data-source-id') : '',
            urlSearch: window.location.search
        };
    })()`);

    assertBrowser(
        chapFilterAudit.cardCount === 1 && chapFilterAudit.firstSourceId === 'vis_orbit',
        `Chapter filter ${chap2Key} narrows list to 1 resource: vis_orbit`
    );

    // 2c. Repair 1a: Delayed older SUCCESS response arriving AFTER newer query succeeds is ignored
    const staleSuccessAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const subjSel = document.getElementById('cnm-library-subject-filter');
        const chapSel = document.getElementById('cnm-library-chapter-filter');
        const typeAllPill = document.querySelector('.cnm-library-type-pill[data-type="all"]');

        // Reset to All first
        subjSel.value = 'all';
        chapSel.value = 'all';
        typeAllPill.click();
        await window.__cnmWaitLibraryIdle();

        // Hold Query 1 (subject=chemistry, which has 2 resources)
        cfg.holdNextLibraryQuery = true;
        cfg.heldLibraryQueryMode = 'success';
        subjSel.value = 'chemistry';
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        for (let i = 0; i < 40; i++) {
            if (cfg.heldLibraryQueryResolvers.length > 0) break;
            await new Promise(r => setTimeout(r, 40));
        }

        // Immediately trigger Query 2 (subject=physics, which has 6 resources)
        subjSel.value = 'physics';
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        await window.__cnmWaitLibraryIdle();

        // Now resolve the delayed older Query 1 (subject=chemistry)
        while (cfg.heldLibraryQueryResolvers.length > 0) {
            const resolveHeld = cfg.heldLibraryQueryResolvers.shift();
            await resolveHeld();
        }
        await new Promise(r => setTimeout(r, 150));

        const root = document.getElementById('cnm-concept-library-root');
        const visibleCountEl = document.getElementById('cnm-library-visible-count');
        const loadingEl = document.getElementById('cnm-library-loading-state');
        const cards = Array.from(document.querySelectorAll('.cnm-library-resource-card'));
        return {
            activeSubjectAttr: root.getAttribute('data-active-subject'),
            subjSelectVal: subjSel.value,
            visibleCountText: visibleCountEl ? visibleCountEl.textContent.trim() : '',
            cardCount: cards.length,
            allPhysics: cards.every(c => c.getAttribute('data-subject-key') === 'physics'),
            urlSearch: window.location.search,
            loadingHidden: loadingEl ? window.getComputedStyle(loadingEl).display === 'none' : true
        };
    })()`);

    assertBrowser(
        staleSuccessAudit.activeSubjectAttr === 'physics' &&
        staleSuccessAudit.subjSelectVal === 'physics' &&
        staleSuccessAudit.visibleCountText === '6' &&
        staleSuccessAudit.cardCount === 6 &&
        staleSuccessAudit.allPhysics &&
        staleSuccessAudit.urlSearch.includes('subject=physics') &&
        !staleSuccessAudit.urlSearch.includes('subject=chemistry') &&
        staleSuccessAudit.loadingHidden,
        'Authoritative Latest Query (Repair 1a): Delayed older success (chemistry=2) is ignored after newer query (physics=6) succeeds; results, counts, filters, URL, and loading state stay aligned'
    );

    // 2d. Repair 1b: Delayed older FAILURE response arriving AFTER newer query succeeds is ignored
    const staleFailureAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const subjSel = document.getElementById('cnm-library-subject-filter');
        const formulaPill = document.querySelector('.cnm-library-type-pill[data-type="formula_chart"]');

        // Hold Query 1 (subject=chemistry) and configure it to fail with HTTP 500 when released
        cfg.holdNextLibraryQuery = true;
        cfg.heldLibraryQueryMode = 'failure';
        subjSel.value = 'chemistry';
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        for (let i = 0; i < 40; i++) {
            if (cfg.heldLibraryQueryResolvers.length > 0) break;
            await new Promise(r => setTimeout(r, 40));
        }

        // Immediately switch subject back to all and click Formula Charts pill (2 formula charts across Physics & Chemistry)
        subjSel.value = 'all';
        formulaPill.click();
        await window.__cnmWaitLibraryIdle();

        // Release delayed older failing Query 1
        while (cfg.heldLibraryQueryResolvers.length > 0) {
            const resolveHeld = cfg.heldLibraryQueryResolvers.shift();
            await resolveHeld();
        }
        await new Promise(r => setTimeout(r, 150));

        const root = document.getElementById('cnm-concept-library-root');
        const errState = document.getElementById('cnm-library-error-state');
        const loadingEl = document.getElementById('cnm-library-loading-state');
        const visibleCountEl = document.getElementById('cnm-library-visible-count');
        const cards = Array.from(document.querySelectorAll('.cnm-library-resource-card'));
        return {
            libStatus: root.getAttribute('data-library-status'),
            activeTypeAttr: root.getAttribute('data-active-type'),
            errHidden: errState ? window.getComputedStyle(errState).display === 'none' : true,
            loadingHidden: loadingEl ? window.getComputedStyle(loadingEl).display === 'none' : true,
            visibleCountText: visibleCountEl ? visibleCountEl.textContent.trim() : '',
            cardCount: cards.length,
            allFormulaCharts: cards.every(c => c.getAttribute('data-resource-type') === 'formula_chart'),
            pillActive: formulaPill.classList.contains('active') && formulaPill.getAttribute('aria-pressed') === 'true',
            urlSearch: window.location.search
        };
    })()`);

    assertBrowser(
        staleFailureAudit.libStatus === 'ok' &&
        staleFailureAudit.activeTypeAttr === 'formula_chart' &&
        staleFailureAudit.errHidden &&
        staleFailureAudit.loadingHidden &&
        staleFailureAudit.visibleCountText === '2' &&
        staleFailureAudit.cardCount === 2 &&
        staleFailureAudit.allFormulaCharts &&
        staleFailureAudit.pillActive &&
        staleFailureAudit.urlSearch.includes('type=formula_chart'),
        'Authoritative Latest Query (Repair 1b): Delayed older failure (500) is ignored after newer query (type=formula_chart) succeeds; error banner stays hidden and results/counts/filters/URL stay aligned'
    );

    await scrollAndCapture(tab, '#cnm-concept-library-root', '03_library_filtered_formula_charts_desktop.png');

    // =========================================================================
    // 3. NO-MATCHES EMPTY STATES (EDIT SEARCH vs CLEAR FILTERS) & QUERY FAILURE
    // =========================================================================
    console.log('\n--- 3. No-Matches Empty States (Edit Search vs Clear Filters) & Query Failure ---');

    // 3a. Search-only No Matches state (subject=all, chapter=all, type=all, q="NonexistentTensorXYZ") via visible controls
    const noMatchSearchAudit = await evaluate(tab, `(async () => {
        const allPill = document.querySelector('.cnm-library-type-pill[data-type="all"]');
        const searchInput = document.getElementById('cnm-library-search-input');
        const searchBtn = document.getElementById('cnm-btn-library-search');
        allPill.click();
        await window.__cnmWaitLibraryIdle();

        searchInput.value = 'NonexistentTensorXYZ';
        searchBtn.click();
        await window.__cnmWaitLibraryIdle();

        const emptyState = document.getElementById('cnm-library-empty-state');
        const emptyQueryText = document.getElementById('cnm-library-empty-query-text');
        const editSearchBtn = document.getElementById('cnm-btn-library-edit-search');
        const clearFiltersBtn = document.getElementById('cnm-btn-library-clear-filters');

        editSearchBtn.click();

        return {
            emptyVisible: emptyState ? window.getComputedStyle(emptyState).display !== 'none' : false,
            preservedInputVal: searchInput.value,
            displayedQueryText: emptyQueryText ? emptyQueryText.textContent : '',
            editSearchVisible: editSearchBtn ? window.getComputedStyle(editSearchBtn).display !== 'none' : false,
            editSearchIsPrimary: editSearchBtn ? editSearchBtn.classList.contains('primary') : false,
            clearFiltersVisible: clearFiltersBtn ? window.getComputedStyle(clearFiltersBtn).display !== 'none' : false,
            searchInputFocusedAfterEditClick: document.activeElement === searchInput
        };
    })()`);

    assertBrowser(
        noMatchSearchAudit.emptyVisible &&
        noMatchSearchAudit.preservedInputVal === 'NonexistentTensorXYZ' &&
        noMatchSearchAudit.displayedQueryText === 'NonexistentTensorXYZ',
        'No-matches search state preserves the student\'s actual query in the input and empty-state heading'
    );
    assertBrowser(
        noMatchSearchAudit.editSearchVisible && noMatchSearchAudit.editSearchIsPrimary && !noMatchSearchAudit.clearFiltersVisible,
        'When no filters are applied, No-Matches shows "Edit search" as primary and hides "Clear filters"'
    );
    assertBrowser(
        noMatchSearchAudit.searchInputFocusedAfterEditClick && noMatchSearchAudit.preservedInputVal === 'NonexistentTensorXYZ',
        'Clicking "Edit search" focuses the search box while keeping the student\'s query intact'
    );

    await scrollAndCapture(tab, '#cnm-library-empty-state', '04_library_no_matches_search_desktop.png');

    // 3b. Filter-driven No Matches state (Chemistry + Visuals = 0 visuals in Chemistry) via visible controls
    const noMatchFilterAudit = await evaluate(tab, `(async () => {
        const waitIdle = async () => {
            for (let i = 0; i < 40; i++) {
                await new Promise(r => setTimeout(r, 50));
                const loadingEl = document.getElementById('cnm-library-loading-state');
                if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
            }
            await new Promise(r => setTimeout(r, 50));
        };
        const clearSearchBtn = document.getElementById('cnm-btn-library-clear-search');
        const subjSel = document.getElementById('cnm-library-subject-filter');
        const visualPill = document.querySelector('.cnm-library-type-pill[data-type="visual"]');

        clearSearchBtn.click();
        await waitIdle();

        subjSel.value = 'chemistry';
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        await waitIdle();

        visualPill.click();
        await waitIdle();

        const emptyState = document.getElementById('cnm-library-empty-state');
        const clearFiltersBtn = document.getElementById('cnm-btn-library-clear-filters');
        const clearFiltersVisible = clearFiltersBtn ? window.getComputedStyle(clearFiltersBtn).display !== 'none' : false;
        const clearFiltersPrimary = clearFiltersBtn ? clearFiltersBtn.classList.contains('primary') : false;

        // Click visible "Clear filters" button and verify all 8 resources return
        clearFiltersBtn.click();
        await waitIdle();
        const restoredCards = document.querySelectorAll('.cnm-library-resource-card').length;

        return {
            emptyVisibleBeforeClear: Boolean(emptyState),
            clearFiltersVisible,
            clearFiltersPrimary,
            restoredCards
        };
    })()`);

    assertBrowser(
        noMatchFilterAudit.clearFiltersVisible && noMatchFilterAudit.clearFiltersPrimary && noMatchFilterAudit.restoredCards === 8,
        'When active filters produce no matches, "Clear filters" is shown as primary and clicking it restores all 8 published resources'
    );

    // 3c. Test-harness Query Failure state (preserves search & filters, retryable via visible button)
    const queryFailureAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const searchInput = document.getElementById('cnm-library-search-input');
        const subjSel = document.getElementById('cnm-library-subject-filter');
        searchInput.value = 'Parallel Axis';
        subjSel.value = 'physics';

        cfg.failNextLibraryQuery = true;
        subjSel.dispatchEvent(new Event('change', { bubbles: true }));
        await new Promise(r => setTimeout(r, 350));

        const errState = document.getElementById('cnm-library-error-state');
        const errVisible = errState ? window.getComputedStyle(errState).display !== 'none' : false;
        const preservedSearch = searchInput.value;
        const preservedSubj = subjSel.value;

        return {
            errVisible,
            preservedSearch,
            preservedSubj
        };
    })()`);

    assertBrowser(
        queryFailureAudit.errVisible &&
        queryFailureAudit.preservedSearch === 'Parallel Axis' &&
        queryFailureAudit.preservedSubj === 'physics',
        'Query failure state renders alert while preserving student search ("Parallel Axis") and subject ("physics")'
    );

    await scrollAndCapture(tab, '#cnm-library-error-state', '05_library_query_failure_desktop.png');

    // Click visible "Retry loading library" button -> recovers and loads the 5 matching "Parallel Axis" Physics resources
    const queryRetryAudit = await evaluate(tab, `(async () => {
        const retryBtn = document.getElementById('cnm-btn-library-retry-query');
        retryBtn.click();
        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 50));
            const loadingEl = document.getElementById('cnm-library-loading-state');
            if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
        }
        await new Promise(r => setTimeout(r, 50));

        const errState = document.getElementById('cnm-library-error-state');
        const cards = Array.from(document.querySelectorAll('.cnm-library-resource-card'));
        return {
            errHidden: errState ? window.getComputedStyle(errState).display === 'none' : true,
            cardCount: cards.length
        };
    })()`);

    assertBrowser(
        queryRetryAudit.errHidden && queryRetryAudit.cardCount === 5,
        `Clicking "Retry loading library" recovers from query failure and renders ${queryRetryAudit.cardCount} matching "Parallel Axis" resources`
    );

    // =========================================================================
    // 4. CANONICAL BOOKMARKS SAVE / REMOVE & RECOVERY ACROSS FILTERING + RELOAD (REPAIR 2)
    // =========================================================================
    console.log('\n--- 4. Canonical Bookmarks Save/Remove & Recovery Across Filtering + Reload ---');

    // 4a. Server failure before commit on vis_parallel -> does NOT show Saved, shows Retry save
    const bmFailAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const card = document.querySelector('.cnm-library-resource-card[data-source-id="vis_parallel"]');
        const bmBtn = card ? card.querySelector('.cnm-library-bookmark-btn') : null;
        cfg.failNextBookmarkSaveBeforeCommit = true;
        bmBtn.click();
        await new Promise(r => setTimeout(r, 350));

        const recoveryBox = card.querySelector('.cnm-library-card-recovery');
        const retryBtn = card.querySelector('.cnm-btn-library-retry-bookmark');
        return {
            isSavedAttr: card.getAttribute('data-is-saved'),
            btnText: bmBtn.textContent.trim(),
            recoveryVisible: recoveryBox ? window.getComputedStyle(recoveryBox).display !== 'none' : false,
            retryLabel: retryBtn ? retryBtn.textContent.trim() : '',
            actionId: card.getAttribute('data-last-action-id') || ''
        };
    })()`);

    assertBrowser(
        bmFailAudit.isSavedAttr === '0' &&
        bmFailAudit.btnText === 'Save reference' &&
        bmFailAudit.recoveryVisible &&
        bmFailAudit.retryLabel === 'Retry save' &&
        bmFailAudit.actionId.startsWith('lib_bm_save_'),
        'Failed bookmark save does NOT show false Saved state; displays per-card recovery banner with "Retry save"'
    );

    await scrollAndCapture(tab, '.cnm-library-resource-card[data-source-id="vis_parallel"]', '06_library_bookmark_failure_recovery_desktop.png');

    // 4b. Click visible "Retry save" on vis_parallel -> succeeds with same action_id and transitions to confirmed "✓ Saved"
    const bmRetrySuccessAudit = await evaluate(tab, `(async () => {
        const card = document.querySelector('.cnm-library-resource-card[data-source-id="vis_parallel"]');
        const retryBtn = card.querySelector('.cnm-btn-library-retry-bookmark');
        retryBtn.click();
        await new Promise(r => setTimeout(r, 400));

        const bmBtn = card.querySelector('.cnm-library-bookmark-btn');
        const recoveryBox = card.querySelector('.cnm-library-card-recovery');
        return {
            isSavedAttr: card.getAttribute('data-is-saved'),
            bookmarkId: parseInt(card.getAttribute('data-bookmark-id') || '0', 10),
            btnText: bmBtn.textContent.trim(),
            recoveryHidden: recoveryBox ? window.getComputedStyle(recoveryBox).display === 'none' : true
        };
    })()`);

    assertBrowser(
        bmRetrySuccessAudit.isSavedAttr === '1' &&
        bmRetrySuccessAudit.bookmarkId > 0 &&
        bmRetrySuccessAudit.btnText.includes('Saved') &&
        bmRetrySuccessAudit.recoveryHidden,
        `Clicking "Retry save" confirms bookmark persistence (bookmark_id=${bmRetrySuccessAudit.bookmarkId}) and updates button to "✓ Saved"`
    );

    // 4c. Repair 2a: Lost response AFTER save on Formula Chart -> change filters -> reload page -> recovery controls & original action_id survive -> Retry save confirms Saved with 1 server row
    const lostSaveBeforeReload = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const card = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"]');
        const bmBtn = card.querySelector('.cnm-library-bookmark-btn');

        // Intercept POST /bookmarks so it commits in MySQL and then drops the browser response
        cfg.dropNextBookmarkSaveAfterCommit = true;
        bmBtn.click();
        await new Promise(r => setTimeout(r, 450));

        const originalActionId = card.getAttribute('data-last-action-id') || '';
        const recoveryAfterDrop = card.querySelector('.cnm-library-card-recovery');
        const visibleAfterDrop = recoveryAfterDrop ? window.getComputedStyle(recoveryAfterDrop).display !== 'none' : false;
        const isSavedAfterDrop = card.getAttribute('data-is-saved');

        // Change filter via visible UI control (click "Formula Charts" pill) so the grid re-renders via applyLibraryPayloadToDom()
        const formulaPill = document.querySelector('.cnm-library-type-pill[data-type="formula_chart"]');
        formulaPill.click();
        await window.__cnmWaitLibraryIdle();

        const rerenderedCard = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"][data-lesson-id="${physLesson1Id}"]');
        const rerenderedRecovery = rerenderedCard ? rerenderedCard.querySelector('.cnm-library-card-recovery') : null;
        const rerenderedRetryBtn = rerenderedCard ? rerenderedCard.querySelector('.cnm-btn-library-retry-bookmark') : null;

        return {
            originalActionId,
            visibleAfterDrop,
            isSavedAfterDrop,
            survivedFilterRerender: Boolean(rerenderedRecovery && window.getComputedStyle(rerenderedRecovery).display !== 'none'),
            rerenderedActionId: rerenderedCard ? (rerenderedCard.getAttribute('data-last-action-id') || '') : '',
            rerenderedIsSaved: rerenderedCard ? rerenderedCard.getAttribute('data-is-saved') : '',
            rerenderedRetryLabel: rerenderedRetryBtn ? rerenderedRetryBtn.textContent.trim() : ''
        };
    })()`);

    assertBrowser(
        lostSaveBeforeReload.visibleAfterDrop &&
        lostSaveBeforeReload.isSavedAfterDrop === '0' &&
        lostSaveBeforeReload.survivedFilterRerender &&
        lostSaveBeforeReload.rerenderedActionId === lostSaveBeforeReload.originalActionId &&
        lostSaveBeforeReload.rerenderedIsSaved === '0' &&
        lostSaveBeforeReload.rerenderedRetryLabel === 'Retry save',
        `Bookmark Recovery After Lost Save (Repair 2a - Filter Rerender): Unconfirmed save keeps data-is-saved="0" and restores Retry save + action_id (${lostSaveBeforeReload.originalActionId}) after filter change`
    );

    // Now reload the page and verify recovery controls + original action_id survive full reload (even though server DB already committed the row)
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/library?q=Parallel+Axis&subject=physics&type=formula_chart`);
    await installTestFetchHarness(tab);
    await checkPageClean(tab, 'Concept Library Reload During Pending Bookmark Save Recovery');

    const lostSaveAfterReload = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const card = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"][data-lesson-id="${physLesson1Id}"]');
        const recoveryBox = card ? card.querySelector('.cnm-library-card-recovery') : null;
        const retryBtn = card ? card.querySelector('.cnm-btn-library-retry-bookmark') : null;
        const bmBtn = card ? card.querySelector('.cnm-library-bookmark-btn') : null;

        const survivedReload = Boolean(recoveryBox && window.getComputedStyle(recoveryBox).display !== 'none');
        const reloadedActionId = card ? (card.getAttribute('data-last-action-id') || '') : '';
        const isSavedBeforeRecover = card ? card.getAttribute('data-is-saved') : '';
        const retryLabelBeforeRecover = retryBtn ? retryBtn.textContent.trim() : '';

        // Click visible "Retry save" button and verify it sends the exact original action_id
        cfg.capturedRequests = [];
        retryBtn.click();
        await new Promise(r => setTimeout(r, 450));

        const postReq = cfg.capturedRequests.find(r => r.method === 'POST' && r.url.includes('/bookmarks'));
        const sentBody = postReq && postReq.body ? JSON.parse(postReq.body) : {};

        // Also query canonical server rows via GET /bookmarks to verify exactly 1 row exists for formula_chart
        const restNonceVal = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
        const checkRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/bookmarks', {
            headers: restNonceVal ? { 'X-WP-Nonce': restNonceVal } : {}
        });
        const checkJson = await checkRes.json();
        const formulaChartRows = (checkJson.bookmarks || []).filter(
            b => b.reference_type === 'formula_resource' && b.source_id === 'formula_chart'
        );

        return {
            survivedReload,
            reloadedActionId,
            isSavedBeforeRecover,
            retryLabelBeforeRecover,
            sentActionId: sentBody.action_id || '',
            isSavedAfterRecover: card ? card.getAttribute('data-is-saved') : '',
            bookmarkIdAfterRecover: card ? parseInt(card.getAttribute('data-bookmark-id') || '0', 10) : 0,
            btnTextAfterRecover: bmBtn ? bmBtn.textContent.trim() : '',
            recoveryHiddenAfterRecover: recoveryBox ? window.getComputedStyle(recoveryBox).display === 'none' : false,
            serverRowCount: formulaChartRows.length,
            serverRowId: formulaChartRows[0] ? formulaChartRows[0].id : 0
        };
    })()`);

    assertBrowser(
        lostSaveAfterReload.survivedReload &&
        lostSaveAfterReload.reloadedActionId === lostSaveBeforeReload.originalActionId &&
        lostSaveAfterReload.isSavedBeforeRecover === '0' &&
        lostSaveAfterReload.retryLabelBeforeRecover === 'Retry save',
        `Bookmark Recovery After Lost Save (Repair 2a - Page Reload): Pending save recovery controls and original action_id (${lostSaveAfterReload.reloadedActionId}) survive page reload without prematurely showing Saved`
    );
    assertBrowser(
        lostSaveAfterReload.sentActionId === lostSaveBeforeReload.originalActionId &&
        lostSaveAfterReload.isSavedAfterRecover === '1' &&
        lostSaveAfterReload.bookmarkIdAfterRecover > 0 &&
        lostSaveAfterReload.btnTextAfterRecover.includes('Saved') &&
        lostSaveAfterReload.recoveryHiddenAfterRecover &&
        lostSaveAfterReload.serverRowCount === 1 &&
        lostSaveAfterReload.serverRowId === lostSaveAfterReload.bookmarkIdAfterRecover,
        `Bookmark Recovery After Lost Save (Repair 2a - Server Verification): Clicking Retry save replays original action_id (${lostSaveAfterReload.sentActionId}), confirms ✓ Saved, and leaves exactly 1 canonical server row (id=${lostSaveAfterReload.serverRowId})`
    );

    // 4d. Repair 2b: Lost response AFTER removal on Formula Chart -> change filters -> reload page -> recovery controls & removal target survive -> Retry remove confirms Unsaved with 0 server rows
    const lostDeleteBeforeReload = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const card = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"][data-lesson-id="${physLesson1Id}"]');
        const bmBtn = card.querySelector('.cnm-library-bookmark-btn');
        const savedBmId = parseInt(card.getAttribute('data-bookmark-id') || '0', 10);

        // Intercept DELETE /bookmarks/{id} so it commits deletion in MySQL and drops the browser response
        cfg.dropNextBookmarkDeleteAfterCommit = true;
        bmBtn.click();
        await new Promise(r => setTimeout(r, 450));

        const recoveryBox = card.querySelector('.cnm-library-card-recovery');
        const visibleAfterDrop = recoveryBox ? window.getComputedStyle(recoveryBox).display !== 'none' : false;
        const isSavedAfterDrop = card.getAttribute('data-is-saved');

        // Change filter via visible UI control (click "All Types" pill) so the grid re-renders
        const allPill = document.querySelector('.cnm-library-type-pill[data-type="all"]');
        allPill.click();
        await window.__cnmWaitLibraryIdle();

        const rerenderedCard = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"][data-lesson-id="${physLesson1Id}"]');
        const rerenderedRecovery = rerenderedCard ? rerenderedCard.querySelector('.cnm-library-card-recovery') : null;
        const rerenderedRetryBtn = rerenderedCard ? rerenderedCard.querySelector('.cnm-btn-library-retry-bookmark') : null;

        return {
            savedBmId,
            visibleAfterDrop,
            isSavedAfterDrop,
            survivedFilterRerender: Boolean(rerenderedRecovery && window.getComputedStyle(rerenderedRecovery).display !== 'none'),
            rerenderedIsSaved: rerenderedCard ? rerenderedCard.getAttribute('data-is-saved') : '',
            rerenderedBmId: rerenderedCard ? parseInt(rerenderedCard.getAttribute('data-bookmark-id') || '0', 10) : 0,
            rerenderedRetryLabel: rerenderedRetryBtn ? rerenderedRetryBtn.textContent.trim() : ''
        };
    })()`);

    assertBrowser(
        lostDeleteBeforeReload.visibleAfterDrop &&
        lostDeleteBeforeReload.isSavedAfterDrop === '1' &&
        lostDeleteBeforeReload.survivedFilterRerender &&
        lostDeleteBeforeReload.rerenderedIsSaved === '1' &&
        lostDeleteBeforeReload.rerenderedBmId === lostDeleteBeforeReload.savedBmId &&
        lostDeleteBeforeReload.rerenderedRetryLabel === 'Retry remove',
        `Bookmark Recovery After Lost Removal (Repair 2b - Filter Rerender): Unconfirmed removal keeps data-is-saved="1", preserves removal target (id=${lostDeleteBeforeReload.rerenderedBmId}), and restores Retry remove after filter change`
    );

    // Reload the page and verify removal recovery controls + removal target survive reload (even though server DB already deleted the row)
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/library?q=Parallel+Axis&subject=physics`);
    await installTestFetchHarness(tab);
    await checkPageClean(tab, 'Concept Library Reload During Pending Bookmark Removal Recovery');

    const lostDeleteAfterReload = await evaluate(tab, `(async () => {
        const card = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"][data-lesson-id="${physLesson1Id}"]');
        const recoveryBox = card ? card.querySelector('.cnm-library-card-recovery') : null;
        const retryBtn = card ? card.querySelector('.cnm-btn-library-retry-bookmark') : null;
        const bmBtn = card ? card.querySelector('.cnm-library-bookmark-btn') : null;

        const survivedReload = Boolean(recoveryBox && window.getComputedStyle(recoveryBox).display !== 'none');
        const isSavedBeforeRecover = card ? card.getAttribute('data-is-saved') : '';
        const bmIdBeforeRecover = card ? parseInt(card.getAttribute('data-bookmark-id') || '0', 10) : 0;
        const retryLabelBeforeRecover = retryBtn ? retryBtn.textContent.trim() : '';

        // Click visible "Retry remove" button -> receives 404 on already-deleted row, reconciles against canonical server state, and confirms Unsaved
        retryBtn.click();
        await new Promise(r => setTimeout(r, 500));

        // Verify server DB has 0 rows for formula_chart and still has 1 row for vis_parallel
        const restNonceVal = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
        const checkRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/bookmarks', {
            headers: restNonceVal ? { 'X-WP-Nonce': restNonceVal } : {}
        });
        const checkJson = await checkRes.json();
        const formulaChartRows = (checkJson.bookmarks || []).filter(
            b => b.reference_type === 'formula_resource' && b.source_id === 'formula_chart'
        );
        const visParallelRows = (checkJson.bookmarks || []).filter(
            b => b.reference_type === 'concept_visual' && b.source_id === 'vis_parallel'
        );

        return {
            survivedReload,
            isSavedBeforeRecover,
            bmIdBeforeRecover,
            retryLabelBeforeRecover,
            isSavedAfterRecover: card ? card.getAttribute('data-is-saved') : '',
            btnTextAfterRecover: bmBtn ? bmBtn.textContent.trim() : '',
            recoveryHiddenAfterRecover: recoveryBox ? window.getComputedStyle(recoveryBox).display === 'none' : false,
            formulaServerRowCount: formulaChartRows.length,
            visParallelServerRowCount: visParallelRows.length
        };
    })()`);

    assertBrowser(
        lostDeleteAfterReload.survivedReload &&
        lostDeleteAfterReload.isSavedBeforeRecover === '1' &&
        lostDeleteAfterReload.bmIdBeforeRecover === lostDeleteBeforeReload.savedBmId &&
        lostDeleteAfterReload.retryLabelBeforeRecover === 'Retry remove',
        `Bookmark Recovery After Lost Removal (Repair 2b - Page Reload): Pending removal recovery controls and removal target (id=${lostDeleteAfterReload.bmIdBeforeRecover}) survive page reload without prematurely showing Unsaved`
    );
    assertBrowser(
        lostDeleteAfterReload.isSavedAfterRecover === '0' &&
        lostDeleteAfterReload.btnTextAfterRecover === 'Save reference' &&
        lostDeleteAfterReload.recoveryHiddenAfterRecover &&
        lostDeleteAfterReload.formulaServerRowCount === 0 &&
        lostDeleteAfterReload.visParallelServerRowCount === 1,
        'Bookmark Recovery After Lost Removal (Repair 2b - Server Verification): Clicking Retry remove reconciles against canonical server state, confirms Save reference (Unsaved), and verifies 0 server rows for formula_chart while preserving vis_parallel'
    );

    // 4e. Focused Repair Item 1: Reconcile failure on GET /courses/lessons/{id}/bookmarks with a real saved row and a pending removal
    // Currently vis_parallel has a real saved row on the server. Trigger a removal failure before commit so vis_parallel has a pending removal while the real saved row still exists in MySQL.
    const reconcileFailAndRestoreAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const card = document.querySelector('.cnm-library-resource-card[data-source-id="vis_parallel"]');
        const bmBtn = card.querySelector('.cnm-library-bookmark-btn');
        const realSavedBmId = parseInt(card.getAttribute('data-bookmark-id') || '0', 10);

        // 1. Trigger removal failure before server commit -> card enters pending removal state while server row still exists
        cfg.failNextBookmarkDeleteBeforeCommit = true;
        bmBtn.click();
        await new Promise(r => setTimeout(r, 350));

        const origPendingActionId = card.getAttribute('data-last-action-id') || '';
        const storageKey = 'cnm-lib-bm-pending:u' + ${studentId} + ':${physLesson1Id}:concept_visual:vis_parallel';
        const storedBeforeReconcile = JSON.parse(localStorage.getItem(storageKey) || 'null');

        // 2. Inject a query failure on GET /courses/lessons/{id}/bookmarks and click "Reconcile status"
        cfg.failNextBookmarkReconcile = true;
        const reconcileBtn = card.querySelector('.cnm-btn-library-reconcile-bookmark');
        reconcileBtn.click();
        await new Promise(r => setTimeout(r, 400));

        const recoveryBox = card.querySelector('.cnm-library-card-recovery');
        const retryBtn = card.querySelector('.cnm-btn-library-retry-bookmark');
        const storedAfterFailedReconcile = JSON.parse(localStorage.getItem(storageKey) || 'null');
        const stateAfterFailedReconcile = {
            isSavedAttr: card.getAttribute('data-is-saved'),
            bmStatusAttr: card.getAttribute('data-bookmark-status'),
            bmIdAttr: parseInt(card.getAttribute('data-bookmark-id') || '0', 10),
            btnText: bmBtn.textContent.trim(),
            recoveryVisible: recoveryBox ? window.getComputedStyle(recoveryBox).display !== 'none' : false,
            retryLabel: retryBtn ? retryBtn.textContent.trim() : '',
            retryDisabled: retryBtn ? retryBtn.disabled : true,
            reconcileDisabled: reconcileBtn ? reconcileBtn.disabled : true,
            preservedActionId: storedAfterFailedReconcile ? storedAfterFailedReconcile.action_id : '',
            preservedRemovalBmId: (storedAfterFailedReconcile && storedAfterFailedReconcile.removal_target) ? storedAfterFailedReconcile.removal_target.bookmark_id : 0
        };

        // 3. Restore the query and click "Reconcile status" again -> verifies authoritative saved row on server!
        reconcileBtn.click();
        await new Promise(r => setTimeout(r, 450));

        const stateAfterRestoredReconcile = {
            isSavedAttr: card.getAttribute('data-is-saved'),
            bmStatusAttr: card.getAttribute('data-bookmark-status'),
            bmIdAttr: parseInt(card.getAttribute('data-bookmark-id') || '0', 10),
            btnText: bmBtn.textContent.trim(),
            recoveryHidden: recoveryBox ? window.getComputedStyle(recoveryBox).display === 'none' : false,
            storedAfterRestore: localStorage.getItem(storageKey)
        };

        return {
            realSavedBmId,
            origPendingActionId,
            storedBeforeReconcile,
            stateAfterFailedReconcile,
            stateAfterRestoredReconcile
        };
    })()`);

    assertBrowser(
        reconcileFailAndRestoreAudit.realSavedBmId > 0 &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.isSavedAttr === '1' &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.bmStatusAttr === 'pending_recovery' &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.bmIdAttr === reconcileFailAndRestoreAudit.realSavedBmId &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.recoveryVisible &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.retryLabel === 'Retry remove' &&
        !reconcileFailAndRestoreAudit.stateAfterFailedReconcile.retryDisabled &&
        !reconcileFailAndRestoreAudit.stateAfterFailedReconcile.reconcileDisabled &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.preservedActionId === reconcileFailAndRestoreAudit.origPendingActionId &&
        reconcileFailAndRestoreAudit.stateAfterFailedReconcile.preservedRemovalBmId === reconcileFailAndRestoreAudit.realSavedBmId,
        `Reconcile Failure Protection (Focused Repair 1a): Failed GET /bookmarks lookup during pending removal does NOT confirm Unsaved; preserves action_id (${reconcileFailAndRestoreAudit.origPendingActionId}), removal_target (id=${reconcileFailAndRestoreAudit.realSavedBmId}), and active recovery controls`
    );

    assertBrowser(
        reconcileFailAndRestoreAudit.stateAfterRestoredReconcile.isSavedAttr === '1' &&
        reconcileFailAndRestoreAudit.stateAfterRestoredReconcile.bmStatusAttr === 'saved' &&
        reconcileFailAndRestoreAudit.stateAfterRestoredReconcile.bmIdAttr === reconcileFailAndRestoreAudit.realSavedBmId &&
        reconcileFailAndRestoreAudit.stateAfterRestoredReconcile.btnText.includes('Saved') &&
        reconcileFailAndRestoreAudit.stateAfterRestoredReconcile.recoveryHidden &&
        reconcileFailAndRestoreAudit.stateAfterRestoredReconcile.storedAfterRestore === null,
        `Reconcile Authoritative Restore (Focused Repair 1b): Restoring GET /bookmarks query and clicking Reconcile status confirms authoritative Saved row (id=${reconcileFailAndRestoreAudit.realSavedBmId}) and clears pending recovery`
    );

    // 4f. Focused Repair Item 2: Apply delayed bookmark outcomes to replacement card by (lesson_id, reference_type, source_id) across filter change + Retry/Reconcile race prevention
    const delayedSaveAndDeleteAcrossFilterAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;

        // Part A: Delayed SAVE on Physics Formula Chart while changing filter (All Types -> Formula Charts) keeping Formula Chart visible
        const initialFcCard = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        initialFcCard.setAttribute('data-stale-dom-marker', 'before_save_filter');
        const initialSaveBtn = initialFcCard.querySelector('.cnm-library-bookmark-btn');

        cfg.holdNextBookmarkSave = true;
        initialSaveBtn.click();
        await new Promise(r => setTimeout(r, 80));

        // Change filter via visible UI control ("Formula Charts" pill) while POST /bookmarks is still held in flight
        const formulaPill = document.querySelector('.cnm-library-type-pill[data-type="formula_chart"]');
        formulaPill.click();
        await window.__cnmWaitLibraryIdle();

        const replacementFcCardDuringSave = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const replacementSaveBtnDuringSave = replacementFcCardDuringSave ? replacementFcCardDuringSave.querySelector('.cnm-library-bookmark-btn') : null;
        const replacementRecBoxDuringSave = replacementFcCardDuringSave ? replacementFcCardDuringSave.querySelector('.cnm-library-card-recovery') : null;

        const saveInFlightStateOnReplacement = {
            cardWasReplacedInDom: Boolean(replacementFcCardDuringSave && replacementFcCardDuringSave !== initialFcCard && !replacementFcCardDuringSave.hasAttribute('data-stale-dom-marker')),
            btnDisabledWhileInFlight: replacementSaveBtnDuringSave ? replacementSaveBtnDuringSave.disabled : false,
            btnTextWhileInFlight: replacementSaveBtnDuringSave ? replacementSaveBtnDuringSave.textContent.trim() : '',
            recoveryHiddenWhileInFlight: replacementRecBoxDuringSave ? window.getComputedStyle(replacementRecBoxDuringSave).display === 'none' : false
        };

        // Now release the delayed POST /bookmarks save response
        while (cfg.heldBookmarkSaveResolvers.length > 0) {
            const releaseSave = cfg.heldBookmarkSaveResolvers.shift();
            await releaseSave();
        }
        await new Promise(r => setTimeout(r, 200));

        const replacementFcCardAfterSave = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const replacementSaveBtnAfterSave = replacementFcCardAfterSave ? replacementFcCardAfterSave.querySelector('.cnm-library-bookmark-btn') : null;
        const replacementRecBoxAfterSave = replacementFcCardAfterSave ? replacementFcCardAfterSave.querySelector('.cnm-library-card-recovery') : null;
        const fcStorageKey = 'cnm-lib-bm-pending:u' + ${studentId} + ':${physLesson1Id}:formula_resource:formula_chart';

        const saveConfirmedOnReplacement = {
            isSavedAttr: replacementFcCardAfterSave ? replacementFcCardAfterSave.getAttribute('data-is-saved') : '',
            bmStatusAttr: replacementFcCardAfterSave ? replacementFcCardAfterSave.getAttribute('data-bookmark-status') : '',
            bmIdAttr: replacementFcCardAfterSave ? parseInt(replacementFcCardAfterSave.getAttribute('data-bookmark-id') || '0', 10) : 0,
            btnText: replacementSaveBtnAfterSave ? replacementSaveBtnAfterSave.textContent.trim() : '',
            btnDisabled: replacementSaveBtnAfterSave ? replacementSaveBtnAfterSave.disabled : true,
            recoveryHidden: replacementRecBoxAfterSave ? window.getComputedStyle(replacementRecBoxAfterSave).display === 'none' : false,
            pendingStorageCleared: localStorage.getItem(fcStorageKey) === null
        };

        // Part B: Delayed REMOVAL on Physics Formula Chart while changing filter (Formula Charts -> All Types) keeping Formula Chart visible
        replacementFcCardAfterSave.setAttribute('data-stale-dom-marker', 'before_delete_filter');
        cfg.holdNextBookmarkDelete = true;
        replacementSaveBtnAfterSave.click();
        await new Promise(r => setTimeout(r, 80));

        const allPill = document.querySelector('.cnm-library-type-pill[data-type="all"]');
        allPill.click();
        await window.__cnmWaitLibraryIdle();

        const replacementFcCardDuringDelete = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const replacementBtnDuringDelete = replacementFcCardDuringDelete ? replacementFcCardDuringDelete.querySelector('.cnm-library-bookmark-btn') : null;
        const replacementRecBoxDuringDelete = replacementFcCardDuringDelete ? replacementFcCardDuringDelete.querySelector('.cnm-library-card-recovery') : null;

        const deleteInFlightStateOnReplacement = {
            cardWasReplacedInDom: Boolean(replacementFcCardDuringDelete && replacementFcCardDuringDelete !== replacementFcCardAfterSave && !replacementFcCardDuringDelete.hasAttribute('data-stale-dom-marker')),
            btnDisabledWhileInFlight: replacementBtnDuringDelete ? replacementBtnDuringDelete.disabled : false,
            btnTextWhileInFlight: replacementBtnDuringDelete ? replacementBtnDuringDelete.textContent.trim() : '',
            recoveryHiddenWhileInFlight: replacementRecBoxDuringDelete ? window.getComputedStyle(replacementRecBoxDuringDelete).display === 'none' : false
        };

        // Release the delayed DELETE /bookmarks/{id} response
        while (cfg.heldBookmarkDeleteResolvers.length > 0) {
            const releaseDel = cfg.heldBookmarkDeleteResolvers.shift();
            await releaseDel();
        }
        await new Promise(r => setTimeout(r, 200));

        const replacementFcCardAfterDelete = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const replacementBtnAfterDelete = replacementFcCardAfterDelete ? replacementFcCardAfterDelete.querySelector('.cnm-library-bookmark-btn') : null;
        const replacementRecBoxAfterDelete = replacementFcCardAfterDelete ? replacementFcCardAfterDelete.querySelector('.cnm-library-card-recovery') : null;

        const deleteConfirmedOnReplacement = {
            isSavedAttr: replacementFcCardAfterDelete ? replacementFcCardAfterDelete.getAttribute('data-is-saved') : '',
            bmStatusAttr: replacementFcCardAfterDelete ? replacementFcCardAfterDelete.getAttribute('data-bookmark-status') : '',
            bmIdAttr: replacementFcCardAfterDelete ? parseInt(replacementFcCardAfterDelete.getAttribute('data-bookmark-id') || '0', 10) : -1,
            btnText: replacementBtnAfterDelete ? replacementBtnAfterDelete.textContent.trim() : '',
            btnDisabled: replacementBtnAfterDelete ? replacementBtnAfterDelete.disabled : true,
            recoveryHidden: replacementRecBoxAfterDelete ? window.getComputedStyle(replacementRecBoxAfterDelete).display === 'none' : false,
            pendingStorageCleared: localStorage.getItem(fcStorageKey) === null
        };

        // Part C: Retry vs Reconcile race guard for the same pending action
        // Put Formula Chart into pending save recovery, hold the Retry save request, and attempt to click Reconcile status while Retry is in flight
        cfg.failNextBookmarkSaveBeforeCommit = true;
        replacementBtnAfterDelete.click();
        await new Promise(r => setTimeout(r, 300));

        const retryBtnRace = replacementFcCardAfterDelete.querySelector('.cnm-btn-library-retry-bookmark');
        const reconcileBtnRace = replacementFcCardAfterDelete.querySelector('.cnm-btn-library-reconcile-bookmark');
        cfg.capturedRequests = [];
        cfg.holdNextBookmarkSave = true;
        retryBtnRace.click();
        await new Promise(r => setTimeout(r, 60));

        const reconcileDisabledDuringRetry = reconcileBtnRace ? reconcileBtnRace.disabled : false;
        // Also invoke reconcile directly and click reconcileBtnRace to prove it cannot start a competing GET /bookmarks request
        reconcileBtnRace.click();
        window.__cnmReconcileCardBookmarkStatus(replacementFcCardAfterDelete);
        await new Promise(r => setTimeout(r, 60));

        const requestsDuringRace = cfg.capturedRequests.filter(r => r.url.includes('/bookmarks'));

        // Release held Retry save -> confirms Saved, then remove it so Formula Chart returns to clean Unsaved state for subsequent tests
        while (cfg.heldBookmarkSaveResolvers.length > 0) {
            const releaseRaceSave = cfg.heldBookmarkSaveResolvers.shift();
            await releaseRaceSave();
        }
        await new Promise(r => setTimeout(r, 200));
        replacementBtnAfterDelete.click();
        await new Promise(r => setTimeout(r, 300));

        return {
            saveInFlightStateOnReplacement,
            saveConfirmedOnReplacement,
            deleteInFlightStateOnReplacement,
            deleteConfirmedOnReplacement,
            reconcileDisabledDuringRetry,
            requestsDuringRaceCount: requestsDuringRace.length,
            requestsDuringRaceMethods: requestsDuringRace.map(r => r.method)
        };
    })()`);

    assertBrowser(
        delayedSaveAndDeleteAcrossFilterAudit.saveInFlightStateOnReplacement.cardWasReplacedInDom &&
        delayedSaveAndDeleteAcrossFilterAudit.saveInFlightStateOnReplacement.btnDisabledWhileInFlight &&
        delayedSaveAndDeleteAcrossFilterAudit.saveInFlightStateOnReplacement.btnTextWhileInFlight === 'Saving…' &&
        delayedSaveAndDeleteAcrossFilterAudit.saveInFlightStateOnReplacement.recoveryHiddenWhileInFlight &&
        delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.isSavedAttr === '1' &&
        delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.bmStatusAttr === 'saved' &&
        delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.bmIdAttr > 0 &&
        delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.btnText.includes('Saved') &&
        !delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.btnDisabled &&
        delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.recoveryHidden &&
        delayedSaveAndDeleteAcrossFilterAudit.saveConfirmedOnReplacement.pendingStorageCleared,
        `Delayed Save Across Filter Rerender (Focused Repair 2a): Replacement card for (${physLesson1Id}, formula_resource, formula_chart) keeps Saving… while in flight and transitions to confirmed ✓ Saved only when response resolves`
    );

    assertBrowser(
        delayedSaveAndDeleteAcrossFilterAudit.deleteInFlightStateOnReplacement.cardWasReplacedInDom &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteInFlightStateOnReplacement.btnDisabledWhileInFlight &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteInFlightStateOnReplacement.btnTextWhileInFlight === 'Removing…' &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteInFlightStateOnReplacement.recoveryHiddenWhileInFlight &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.isSavedAttr === '0' &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.bmStatusAttr === 'unsaved' &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.bmIdAttr === 0 &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.btnText === 'Save reference' &&
        !delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.btnDisabled &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.recoveryHidden &&
        delayedSaveAndDeleteAcrossFilterAudit.deleteConfirmedOnReplacement.pendingStorageCleared,
        `Delayed Removal Across Filter Rerender (Focused Repair 2b): Replacement card for (${physLesson1Id}, formula_resource, formula_chart) keeps Removing… while in flight and transitions to confirmed Save reference only when response resolves`
    );

    assertBrowser(
        delayedSaveAndDeleteAcrossFilterAudit.reconcileDisabledDuringRetry &&
        delayedSaveAndDeleteAcrossFilterAudit.requestsDuringRaceCount === 1 &&
        delayedSaveAndDeleteAcrossFilterAudit.requestsDuringRaceMethods[0] === 'POST',
        `Retry vs Reconcile Race Guard (Focused Repair 2c): Reconcile is disabled while Retry is in flight and zero competing GET /bookmarks requests are dispatched (requests=${delayedSaveAndDeleteAcrossFilterAudit.requestsDuringRaceCount})`
    );

    // 4g. Bookmark vs Older Library Snapshot Ordering Race (Save, Removal, and Subsequent Fresh Read)
    const olderSnapshotOrderingAudit = await evaluate(tab, `(async () => {
        const cfg = window.__cnmTestFetchConfig;
        const formulaPill = document.querySelector('.cnm-library-type-pill[data-type="formula_chart"]');
        const allPill = document.querySelector('.cnm-library-type-pill[data-type="all"]');

        // Case 1: Hold a real Library response (Formula Charts) containing the old UNSAVED bookmark snapshot,
        // let SAVE complete and verify confirmation on the current card, then release the held Library response.
        cfg.heldLibraryQueryServerSnapshots = [];
        cfg.holdNextLibraryQuery = true;
        cfg.heldLibraryQueryMode = 'success';
        formulaPill.click();

        // Wait until the real server response has been read and captured in heldLibraryQueryResolvers
        for (let i = 0; i < 60; i++) {
            if (cfg.heldLibraryQueryResolvers.length > 0 && cfg.heldLibraryQueryServerSnapshots.length > 0) break;
            await new Promise(r => setTimeout(r, 50));
        }

        const heldSaveSnapshotBody = cfg.heldLibraryQueryServerSnapshots[0] || {};
        const heldSaveSnapshotFc = ((heldSaveSnapshotBody.library && heldSaveSnapshotBody.library.resources) || []).find(
            r => parseInt(r.lesson_id || 0, 10) === ${physLesson1Id} && r.reference_type === 'formula_resource' && r.source_id === 'formula_chart'
        );

        // Click the existing DOM card's Save button and wait until POST /bookmarks confirms Saved
        const cardBeforeSaveRelease = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        cardBeforeSaveRelease.setAttribute('data-old-snapshot-dom-marker', 'before_held_save_query_release');
        const btnBeforeSaveRelease = cardBeforeSaveRelease.querySelector('.cnm-library-bookmark-btn');
        btnBeforeSaveRelease.click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (cardBeforeSaveRelease.getAttribute('data-is-saved') === '1' && !btnBeforeSaveRelease.disabled) break;
        }

        const confirmedSaveBeforeRelease = {
            isSavedAttr: cardBeforeSaveRelease.getAttribute('data-is-saved'),
            bmStatusAttr: cardBeforeSaveRelease.getAttribute('data-bookmark-status'),
            bmIdAttr: parseInt(cardBeforeSaveRelease.getAttribute('data-bookmark-id') || '0', 10),
            btnText: btnBeforeSaveRelease.textContent.trim()
        };

        // Now release the held Library response (type=formula_chart) that contains the old unsaved snapshot
        while (cfg.heldLibraryQueryResolvers.length > 0) {
            const releaseHeldQuery = cfg.heldLibraryQueryResolvers.shift();
            await releaseHeldQuery();
        }
        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 50));
            const loadingEl = document.getElementById('cnm-library-loading-state');
            if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
        }
        await new Promise(r => setTimeout(r, 50));

        const rootEl = document.getElementById('cnm-concept-library-root');
        const cardAfterSaveRelease = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const btnAfterSaveRelease = cardAfterSaveRelease ? cardAfterSaveRelease.querySelector('.cnm-library-bookmark-btn') : null;
        const allCardsAfterSaveRelease = Array.from(document.querySelectorAll('.cnm-library-resource-card'));

        const stateAfterHeldSaveQueryRelease = {
            heldSnapshotHadOldUnsavedState: Boolean(heldSaveSnapshotFc && heldSaveSnapshotFc.is_saved === false && parseInt(heldSaveSnapshotFc.bookmark_id || 0, 10) === 0),
            cardWasReplacedInDom: Boolean(cardAfterSaveRelease && cardAfterSaveRelease !== cardBeforeSaveRelease && !cardAfterSaveRelease.hasAttribute('data-old-snapshot-dom-marker')),
            activeTypeAttr: rootEl ? rootEl.getAttribute('data-active-type') : '',
            renderedCardCount: allCardsAfterSaveRelease.length,
            allRenderedAreFormulaCharts: allCardsAfterSaveRelease.every(c => c.getAttribute('data-resource-type') === 'formula_chart'),
            isSavedAttr: cardAfterSaveRelease ? cardAfterSaveRelease.getAttribute('data-is-saved') : '',
            bmStatusAttr: cardAfterSaveRelease ? cardAfterSaveRelease.getAttribute('data-bookmark-status') : '',
            bmIdAttr: cardAfterSaveRelease ? parseInt(cardAfterSaveRelease.getAttribute('data-bookmark-id') || '0', 10) : 0,
            btnText: btnAfterSaveRelease ? btnAfterSaveRelease.textContent.trim() : ''
        };

        // Case 2: Hold a real Library response (All Types) containing the old SAVED bookmark snapshot,
        // let REMOVAL complete and verify confirmation on the current card, then release the held Library response.
        cfg.heldLibraryQueryServerSnapshots = [];
        cfg.holdNextLibraryQuery = true;
        cfg.heldLibraryQueryMode = 'success';
        allPill.click();

        for (let i = 0; i < 60; i++) {
            if (cfg.heldLibraryQueryResolvers.length > 0 && cfg.heldLibraryQueryServerSnapshots.length > 0) break;
            await new Promise(r => setTimeout(r, 50));
        }

        const heldDeleteSnapshotBody = cfg.heldLibraryQueryServerSnapshots[0] || {};
        const heldDeleteSnapshotFc = ((heldDeleteSnapshotBody.library && heldDeleteSnapshotBody.library.resources) || []).find(
            r => parseInt(r.lesson_id || 0, 10) === ${physLesson1Id} && r.reference_type === 'formula_resource' && r.source_id === 'formula_chart'
        );

        const cardBeforeDeleteRelease = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        cardBeforeDeleteRelease.setAttribute('data-old-snapshot-dom-marker', 'before_held_delete_query_release');
        const btnBeforeDeleteRelease = cardBeforeDeleteRelease.querySelector('.cnm-library-bookmark-btn');
        btnBeforeDeleteRelease.click();
        for (let i = 0; i < 60; i++) {
            await new Promise(r => setTimeout(r, 50));
            if (cardBeforeDeleteRelease.getAttribute('data-is-saved') === '0' && !btnBeforeDeleteRelease.disabled) break;
        }

        const confirmedDeleteBeforeRelease = {
            isSavedAttr: cardBeforeDeleteRelease.getAttribute('data-is-saved'),
            bmStatusAttr: cardBeforeDeleteRelease.getAttribute('data-bookmark-status'),
            bmIdAttr: parseInt(cardBeforeDeleteRelease.getAttribute('data-bookmark-id') || '0', 10),
            btnText: btnBeforeDeleteRelease.textContent.trim()
        };

        // Release the held Library response (type=all) that contains the old saved snapshot
        while (cfg.heldLibraryQueryResolvers.length > 0) {
            const releaseHeldQuery = cfg.heldLibraryQueryResolvers.shift();
            await releaseHeldQuery();
        }
        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 50));
            const loadingEl = document.getElementById('cnm-library-loading-state');
            if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
        }
        await new Promise(r => setTimeout(r, 50));

        const cardAfterDeleteRelease = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const btnAfterDeleteRelease = cardAfterDeleteRelease ? cardAfterDeleteRelease.querySelector('.cnm-library-bookmark-btn') : null;
        const allCardsAfterDeleteRelease = Array.from(document.querySelectorAll('.cnm-library-resource-card'));

        const stateAfterHeldDeleteQueryRelease = {
            heldSnapshotHadOldSavedState: Boolean(heldDeleteSnapshotFc && heldDeleteSnapshotFc.is_saved === true && parseInt(heldDeleteSnapshotFc.bookmark_id || 0, 10) === confirmedSaveBeforeRelease.bmIdAttr),
            cardWasReplacedInDom: Boolean(cardAfterDeleteRelease && cardAfterDeleteRelease !== cardBeforeDeleteRelease && !cardAfterDeleteRelease.hasAttribute('data-old-snapshot-dom-marker')),
            activeTypeAttr: rootEl ? rootEl.getAttribute('data-active-type') : '',
            renderedCardCount: allCardsAfterDeleteRelease.length,
            isSavedAttr: cardAfterDeleteRelease ? cardAfterDeleteRelease.getAttribute('data-is-saved') : '',
            bmStatusAttr: cardAfterDeleteRelease ? cardAfterDeleteRelease.getAttribute('data-bookmark-status') : '',
            bmIdAttr: cardAfterDeleteRelease ? parseInt(cardAfterDeleteRelease.getAttribute('data-bookmark-id') || '0', 10) : -1,
            btnText: btnAfterDeleteRelease ? btnAfterDeleteRelease.textContent.trim() : ''
        };

        // Case 3: Subsequent fresh authoritative read reflects later server changes (does not permanently mask fresh server state)
        const restNonceVal = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
        const directSaveRes = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/${physLesson1Id}/bookmarks', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                ...(restNonceVal ? { 'X-WP-Nonce': restNonceVal } : {})
            },
            body: JSON.stringify({
                reference_type: 'formula_resource',
                source_id: 'formula_chart',
                source_title: 'Rotational Dynamics Formula Chart',
                source_context: 'Rotational Inertia & Parallel Axis Theorem · Rotational Dynamics Formula Chart',
                title: 'Rotational Dynamics Formula Chart',
                timestamp_seconds: 0,
                action_id: 'lib_bm_external_server_save_' + Date.now()
            })
        });
        const directSaveJson = await directSaveRes.json();
        const externalCreatedBmId = (directSaveJson && directSaveJson.bookmark) ? parseInt(directSaveJson.bookmark.id || 0, 10) : 0;

        // Dispatch a subsequent fresh authoritative Library query (started AFTER the previous removal confirmation)
        await window.__cnmExecuteLibraryQuery();
        for (let i = 0; i < 40; i++) {
            await new Promise(r => setTimeout(r, 50));
            const loadingEl = document.getElementById('cnm-library-loading-state');
            if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
        }
        await new Promise(r => setTimeout(r, 50));

        const cardAfterFreshRead = document.querySelector('.cnm-library-resource-card[data-lesson-id="${physLesson1Id}"][data-reference-type="formula_resource"][data-source-id="formula_chart"]');
        const btnAfterFreshRead = cardAfterFreshRead ? cardAfterFreshRead.querySelector('.cnm-library-bookmark-btn') : null;

        const freshReadReflectedLaterChange = {
            externalCreatedBmId,
            isSavedAttr: cardAfterFreshRead ? cardAfterFreshRead.getAttribute('data-is-saved') : '',
            bmStatusAttr: cardAfterFreshRead ? cardAfterFreshRead.getAttribute('data-bookmark-status') : '',
            bmIdAttr: cardAfterFreshRead ? parseInt(cardAfterFreshRead.getAttribute('data-bookmark-id') || '0', 10) : 0,
            btnText: btnAfterFreshRead ? btnAfterFreshRead.textContent.trim() : ''
        };

        // Clean up the external bookmark via the card button so Formula Chart returns to clean Unsaved state
        if (btnAfterFreshRead && freshReadReflectedLaterChange.isSavedAttr === '1') {
            btnAfterFreshRead.click();
            for (let i = 0; i < 60; i++) {
                await new Promise(r => setTimeout(r, 50));
                if (cardAfterFreshRead.getAttribute('data-is-saved') === '0' && !btnAfterFreshRead.disabled) break;
            }
        }

        return {
            confirmedSaveBeforeRelease,
            stateAfterHeldSaveQueryRelease,
            confirmedDeleteBeforeRelease,
            stateAfterHeldDeleteQueryRelease,
            freshReadReflectedLaterChange
        };
    })()`);

    assertBrowser(
        olderSnapshotOrderingAudit.confirmedSaveBeforeRelease.isSavedAttr === '1' &&
        olderSnapshotOrderingAudit.confirmedSaveBeforeRelease.bmStatusAttr === 'saved' &&
        olderSnapshotOrderingAudit.confirmedSaveBeforeRelease.bmIdAttr > 0 &&
        olderSnapshotOrderingAudit.confirmedSaveBeforeRelease.btnText.includes('Saved') &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.heldSnapshotHadOldUnsavedState &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.cardWasReplacedInDom &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.activeTypeAttr === 'formula_chart' &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.renderedCardCount === 1 &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.allRenderedAreFormulaCharts &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.isSavedAttr === '1' &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.bmStatusAttr === 'saved' &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.bmIdAttr === olderSnapshotOrderingAudit.confirmedSaveBeforeRelease.bmIdAttr &&
        olderSnapshotOrderingAudit.stateAfterHeldSaveQueryRelease.btnText.includes('Saved'),
        `Older Library Snapshot vs Confirmed Save (Ordering Race Repair - Save): Held Library response (type=formula_chart, 1 card) with old unsaved snapshot renders filter results while preserving confirmed ✓ Saved state (id=${olderSnapshotOrderingAudit.confirmedSaveBeforeRelease.bmIdAttr})`
    );

    assertBrowser(
        olderSnapshotOrderingAudit.confirmedDeleteBeforeRelease.isSavedAttr === '0' &&
        olderSnapshotOrderingAudit.confirmedDeleteBeforeRelease.bmStatusAttr === 'unsaved' &&
        olderSnapshotOrderingAudit.confirmedDeleteBeforeRelease.bmIdAttr === 0 &&
        olderSnapshotOrderingAudit.confirmedDeleteBeforeRelease.btnText === 'Save reference' &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.heldSnapshotHadOldSavedState &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.cardWasReplacedInDom &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.activeTypeAttr === 'all' &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.renderedCardCount === 5 &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.isSavedAttr === '0' &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.bmStatusAttr === 'unsaved' &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.bmIdAttr === 0 &&
        olderSnapshotOrderingAudit.stateAfterHeldDeleteQueryRelease.btnText === 'Save reference',
        'Older Library Snapshot vs Confirmed Removal (Ordering Race Repair - Removal): Held Library response (type=all, 5 cards) with old saved snapshot renders filter results while preserving confirmed Save reference (Unsaved) state'
    );

    assertBrowser(
        olderSnapshotOrderingAudit.freshReadReflectedLaterChange.externalCreatedBmId > 0 &&
        olderSnapshotOrderingAudit.freshReadReflectedLaterChange.isSavedAttr === '1' &&
        olderSnapshotOrderingAudit.freshReadReflectedLaterChange.bmStatusAttr === 'saved' &&
        olderSnapshotOrderingAudit.freshReadReflectedLaterChange.bmIdAttr === olderSnapshotOrderingAudit.freshReadReflectedLaterChange.externalCreatedBmId &&
        olderSnapshotOrderingAudit.freshReadReflectedLaterChange.btnText.includes('Saved'),
        `Subsequent Fresh Authoritative Read (Ordering Race Repair - Fresh Read): Fresh Library query dispatched after confirmation reflects later server change (id=${olderSnapshotOrderingAudit.freshReadReflectedLaterChange.externalCreatedBmId})`
    );

    // =========================================================================
    // 5. EXACT RESOURCE OPENING IN LESSON PLAYER & RETURN CONTEXT RESTORATION
    // =========================================================================
    console.log('\n--- 5. Exact Resource Opening in Lesson Player & Return Context Restoration ---');

    // Currently filtered by q="Parallel Axis", subject="physics" (5 matching cards).
    // Click "Open in lesson ->" on Visual #2 (vis_parallel: "Parallel Axis Shift Geometry")
    const openVisualHref = await evaluate(tab, `(() => {
        const card = document.querySelector('.cnm-library-resource-card[data-source-id="vis_parallel"]');
        const openLink = card ? card.querySelector('.cnm-library-open-link') : null;
        if (!openLink) return '';
        openLink.click();
        return openLink.getAttribute('href') || '';
    })()`);

    assertBrowser(
        openVisualHref.includes('tab=visuals') &&
        openVisualHref.includes('visual_id=vis_parallel') &&
        openVisualHref.includes('return_to=library') &&
        openVisualHref.includes('lib_q=Parallel'),
        `Visual card "Open in lesson" link includes exact tab=visuals, visual_id=vis_parallel, and return_to=library context`
    );

    await navigateAndWait(tab, openVisualHref);
    await checkPageClean(tab, 'Lesson Player Opened from Concept Library (Visuals Tab)');

    const playerVisualAudit = await evaluate(tab, `(() => {
        const visualsPane = document.getElementById('pane-visuals');
        const returnBtn = document.getElementById('cnm-btn-return-to-library');
        const activeTitle = document.getElementById('cnm-visual-viewer-title');
        const activeAlt = document.getElementById('cnm-visual-viewer-alt-text');
        return {
            visualsPaneVisible: visualsPane ? window.getComputedStyle(visualsPane).display !== 'none' : false,
            hasReturnBtn: Boolean(returnBtn),
            returnBtnText: returnBtn ? returnBtn.textContent.trim() : '',
            returnBtnHref: returnBtn ? returnBtn.getAttribute('href') : '',
            activeVisualTitle: activeTitle ? activeTitle.textContent.trim() : '',
            activeVisualAltText: activeAlt ? activeAlt.textContent.trim() : ''
        };
    })()`);

    assertBrowser(playerVisualAudit.visualsPaneVisible, 'Lesson player opened directly on Concept Visuals tab (#pane-visuals)');
    assertBrowser(
        playerVisualAudit.activeVisualTitle.includes('Parallel Axis Shift Geometry') &&
        playerVisualAudit.activeVisualAltText.includes('Parallel axis displaced by perpendicular distance d'),
        `Lesson player selected exact requested visual #2 ("${playerVisualAudit.activeVisualTitle}") with matching alt text ("${playerVisualAudit.activeVisualAltText}")`
    );
    assertBrowser(
        playerVisualAudit.hasReturnBtn && playerVisualAudit.returnBtnText.includes('Return to Concept Library'),
        `Lesson player top bar displays validated "${playerVisualAudit.returnBtnText}" return button`
    );

    await scrollAndCapture(tab, '#pane-visuals', '07_lesson_player_opened_visual_from_library_desktop.png');

    // Click "<- Return to Concept Library" and verify search query, subject filter, and item highlight are restored
    await navigateAndWait(tab, playerVisualAudit.returnBtnHref);
    await checkPageClean(tab, 'Concept Library After Return from Lesson Player');

    const restoredLibraryAudit = await evaluate(tab, `(() => {
        const searchInput = document.getElementById('cnm-library-search-input');
        const subjSel = document.getElementById('cnm-library-subject-filter');
        const restoredBanner = document.getElementById('cnm-library-restored-banner');
        const restoredCard = document.querySelector('.cnm-library-resource-card.is-restored-target');
        const cards = document.querySelectorAll('.cnm-library-resource-card');
        return {
            searchVal: searchInput ? searchInput.value : '',
            searchPaddingLeft: searchInput ? parseFloat(window.getComputedStyle(searchInput).paddingLeft || '0') : 0,
            subjVal: subjSel ? subjSel.value : '',
            cardCount: cards.length,
            bannerVisible: restoredBanner ? window.getComputedStyle(restoredBanner).display !== 'none' : false,
            restoredCardSourceId: restoredCard ? restoredCard.getAttribute('data-source-id') : '',
            restoredCardSaved: restoredCard ? restoredCard.getAttribute('data-is-saved') === '1' : false
        };
    })()`);

    assertBrowser(
        restoredLibraryAudit.searchPaddingLeft >= 36,
        `Search input padding-left (${restoredLibraryAudit.searchPaddingLeft}px) clears the search icon cleanly`
    );

    assertBrowser(
        restoredLibraryAudit.searchVal === 'Parallel Axis' &&
        restoredLibraryAudit.subjVal === 'physics' &&
        restoredLibraryAudit.cardCount === 5,
        'Returning from Lesson Player restores exact search query ("Parallel Axis"), subject filter ("physics"), and 5 matching cards'
    );
    assertBrowser(
        restoredLibraryAudit.bannerVisible &&
        restoredLibraryAudit.restoredCardSourceId === 'vis_parallel' &&
        restoredLibraryAudit.restoredCardSaved,
        'Returning from Lesson Player highlights the restored card (vis_parallel) and preserves its confirmed Saved state'
    );

    await scrollAndCapture(tab, '#cnm-concept-library-root', '08_library_restored_context_after_return_desktop.png');

    // Verify opening Handbook Section 2 (sec_parallel_axis) opens #pane-handbook with Section 2 active
    const openHandbookHref = await evaluate(tab, `(() => {
        const card = document.querySelector('.cnm-library-resource-card[data-source-id="sec_parallel_axis"]');
        const openLink = card ? card.querySelector('.cnm-library-open-link') : null;
        return openLink ? openLink.getAttribute('href') : '';
    })()`);

    assertBrowser(
        openHandbookHref.includes('tab=handbook') && openHandbookHref.includes('section_id=sec_parallel_axis'),
        'Handbook section card links to ?tab=handbook&section_id=sec_parallel_axis'
    );

    await navigateAndWait(tab, openHandbookHref);
    await checkPageClean(tab, 'Lesson Player Opened from Concept Library (Handbook Section 2)');

    const playerHandbookAudit = await evaluate(tab, `(() => {
        const hbPane = document.getElementById('pane-handbook');
        const secEl = document.getElementById('hb-section-sec_parallel_axis');
        const returnBtn = document.getElementById('cnm-btn-return-to-library');
        return {
            hbPaneVisible: hbPane ? window.getComputedStyle(hbPane).display !== 'none' : false,
            secExists: Boolean(secEl),
            hasReturnBtn: Boolean(returnBtn),
            returnHref: returnBtn ? returnBtn.getAttribute('href') : ''
        };
    })()`);

    assertBrowser(
        playerHandbookAudit.hbPaneVisible && playerHandbookAudit.secExists && playerHandbookAudit.hasReturnBtn,
        'Opening Handbook Section 2 from Concept Library activates #pane-handbook and scrolls to #hb-section-sec_parallel_axis'
    );

    // Verify opening Formula Chart opens #pane-formula-chart
    await navigateAndWait(tab, playerHandbookAudit.returnHref);
    const openFormulaHref = await evaluate(tab, `(() => {
        const card = document.querySelector('.cnm-library-resource-card[data-resource-type="formula_chart"]');
        const openLink = card ? card.querySelector('.cnm-library-open-link') : null;
        return openLink ? openLink.getAttribute('href') : '';
    })()`);

    await navigateAndWait(tab, openFormulaHref);
    await checkPageClean(tab, 'Lesson Player Opened from Concept Library (Formula Chart)');

    const playerFormulaAudit = await evaluate(tab, `(() => {
        const fcPane = document.getElementById('pane-formula-chart');
        const returnBtn = document.getElementById('cnm-btn-return-to-library');
        return {
            fcPaneVisible: fcPane ? window.getComputedStyle(fcPane).display !== 'none' : false,
            hasReturnBtn: Boolean(returnBtn)
        };
    })()`);

    assertBrowser(
        playerFormulaAudit.fcPaneVisible && playerFormulaAudit.hasReturnBtn,
        'Opening Formula Chart from Concept Library activates #pane-formula-chart with Return to Concept Library button'
    );

    // =========================================================================
    // 6. MOBILE (390x844) & COMPACT MOBILE (320px) INTERACTIVE CONTROLS & OVERFLOW CHECKS
    // =========================================================================
    console.log('\n--- 6. Mobile (390x844) & Compact Mobile (320px) Usability & Interactive Controls ---');

    await setViewport(tab, 390, 844, true);
    await navigateAndWait(tab, `${siteUrl}/dashboard/courses/library`);
    await checkPageClean(tab, 'Concept Library Mobile (390x844)');

    const mobile390Audit = await evaluate(tab, `(async () => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;

        // Exercise visible controls on 390px mobile: click Visuals type pill, verify 3 cards, then click All Types pill
        const waitMobileIdle = async () => {
            for (let i = 0; i < 40; i++) {
                await new Promise(r => setTimeout(r, 50));
                const loadingEl = document.getElementById('cnm-library-loading-state');
                if (!loadingEl || window.getComputedStyle(loadingEl).display === 'none') break;
            }
            await new Promise(r => setTimeout(r, 50));
        };
        const visualPill = document.querySelector('.cnm-library-type-pill[data-type="visual"]');
        const allPill = document.querySelector('.cnm-library-type-pill[data-type="all"]');
        visualPill.click();
        await waitMobileIdle();
        const visualCardCount = document.querySelectorAll('.cnm-library-resource-card').length;

        allPill.click();
        await waitMobileIdle();
        const restoredAllCount = document.querySelectorAll('.cnm-library-resource-card').length;

        const searchBtn = document.getElementById('cnm-btn-library-search');
        const firstOpenLink = document.querySelector('.cnm-library-open-link');
        const firstBmBtn = document.querySelector('.cnm-library-bookmark-btn');

        return {
            scrollW,
            clientW,
            noOverflow: scrollW <= clientW + 2,
            searchBtnHeight: searchBtn ? Math.round(searchBtn.getBoundingClientRect().height) : 0,
            openLinkHeight: firstOpenLink ? Math.round(firstOpenLink.getBoundingClientRect().height) : 0,
            bmBtnHeight: firstBmBtn ? Math.round(firstBmBtn.getBoundingClientRect().height) : 0,
            visualCardCount,
            restoredAllCount
        };
    })()`);

    assertBrowser(
        mobile390Audit.noOverflow,
        `Mobile (390x844) Concept Library has zero horizontal overflow (scrollWidth=${mobile390Audit.scrollW}, clientWidth=${mobile390Audit.clientW})`
    );
    assertBrowser(
        mobile390Audit.searchBtnHeight >= 44 && mobile390Audit.openLinkHeight >= 44 && mobile390Audit.bmBtnHeight >= 44,
        `Mobile (390x844) touch targets meet >=44px minimum (search=${mobile390Audit.searchBtnHeight}px, open=${mobile390Audit.openLinkHeight}px, save=${mobile390Audit.bmBtnHeight}px)`
    );
    assertBrowser(
        mobile390Audit.visualCardCount === 3 && mobile390Audit.restoredAllCount === 8,
        `Mobile (390x844) visible filter controls work interactively (Visuals=${mobile390Audit.visualCardCount}, All=${mobile390Audit.restoredAllCount})`
    );

    await scrollAndCapture(tab, '#cnm-concept-library-root', '09_library_controls_mobile_390px.png');
    await scrollAndCapture(tab, '.cnm-library-resource-card', '10_library_cards_mobile_390px.png');

    // Compact Mobile (320px) reflow verification
    await setViewport(tab, 320, 740, true);
    await new Promise(r => setTimeout(r, 300));
    const mobile320Audit = await evaluate(tab, `(() => {
        const scrollW = document.documentElement.scrollWidth;
        const clientW = document.documentElement.clientWidth;
        return {
            scrollW,
            clientW,
            noOverflow: scrollW <= clientW + 2
        };
    })()`);

    assertBrowser(
        mobile320Audit.noOverflow,
        `Compact Mobile (320px) Concept Library reflows cleanly without horizontal overflow (scrollWidth=${mobile320Audit.scrollW}, clientWidth=${mobile320Audit.clientW})`
    );

    await scrollAndCapture(tab, '.cnm-library-resource-card', '11_library_compact_mobile_320px.png');

    await closeCdpTab(tab);
    cleanup();
    console.log(`\n  [SUMMARY] Slice 5A Browser Assertions Passed: ${passCount}`);
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL Browser Test Error:', err);
    process.exit(1);
});
