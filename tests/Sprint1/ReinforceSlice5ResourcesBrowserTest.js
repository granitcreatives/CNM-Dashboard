const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    const opt = {
        siteUrl: 'http://cnm-student-dashboard.local',
        studentCookie: '',
        unentitledCookie: '',
        parentCookie: '',
        studentId: '',
        lessonId: '',
        resourceUid: '',
        evidenceDir: path.resolve(__dirname, '../../founder_evidence/reinforce_slice5'),
    };
    const map = {
        '--site-url': 'siteUrl',
        '--student-cookie': 'studentCookie',
        '--unentitled-cookie': 'unentitledCookie',
        '--parent-cookie': 'parentCookie',
        '--student-id': 'studentId',
        '--lesson-id': 'lessonId',
        '--resource-uid': 'resourceUid',
        '--evidence-dir': 'evidenceDir',
    };
    for (let i = 0; i < args.length; i++) {
        if (map[args[i]]) opt[map[args[i]]] = args[++i];
    }
    const siteUrl = opt.siteUrl;
    fs.mkdirSync(opt.evidenceDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(cond, message) {
        if (!cond) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rf5_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9315;
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        `--user-data-dir=${tempProfileDir}`,
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-gpu',
        '--no-sandbox',
        'about:blank',
    ], { stdio: 'ignore', windowsHide: true });

    let closed = false;
    function cleanup() {
        if (closed) return;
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
    const hardTimeout = setTimeout(() => {
        console.error('FATAL: Slice 5 browser test timed out after 170s');
        cleanup();
        process.exit(124);
    }, 170000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    await sleep(1200);

    async function createCdpTab(cookieToSet) {
        let target = null;
        const deadline = Date.now() + 10000;
        while (Date.now() < deadline && !target) {
            try {
                target = await new Promise((resolve, reject) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT', timeout: 2000 }, res => {
                        let body = '';
                        res.on('data', c => body += c);
                        res.on('end', () => {
                            try { resolve(JSON.parse(body)); } catch (e) { reject(e); }
                        });
                    });
                    req.on('error', reject);
                    req.end();
                });
            } catch (e) {
                await sleep(200);
            }
        }
        if (!target || !target.webSocketDebuggerUrl) {
            throw new Error('Failed to create CDP tab on port ' + cdpPort);
        }
        const ws = new WebSocket(target.webSocketDebuggerUrl);
        let seq = 1;
        const callbacks = new Map();
        const consoleErrors = [];

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.method === 'Runtime.consoleAPICalled' && msg.params && msg.params.type === 'error') {
                consoleErrors.push((msg.params.args || []).map(a => a.value || a.description || '').join(' '));
            }
            if (msg.method === 'Runtime.exceptionThrown' && msg.params && msg.params.exceptionDetails) {
                consoleErrors.push(msg.params.exceptionDetails.text + ' ' + (msg.params.exceptionDetails.exception?.description || ''));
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
                const id = seq++;
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');

        if (cookieToSet) {
            const eq = cookieToSet.indexOf('=');
            await send('Network.setCookie', {
                name: cookieToSet.substring(0, eq).trim(),
                value: cookieToSet.substring(eq + 1).trim(),
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true,
            });
        }

        return { ws, send, targetId: target.id, consoleErrors };
    }

    async function closeTab(t) {
        if (!t) return;
        try {
            await new Promise((resolve) => {
                const req = http.request(`http://127.0.0.1:${cdpPort}/json/close/${t.targetId}`, { method: 'GET', timeout: 2000 }, () => resolve());
                req.on('error', () => resolve());
                req.end();
            });
        } catch (e) {}
        try { t.ws.close(); } catch (e) {}
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (res.exceptionDetails) {
            throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        }
        return res.result ? res.result.value : undefined;
    }

    async function navigate(tab, url) {
        await tab.send('Page.navigate', { url });
        await sleep(700);
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            if (await evaluate(tab, 'document.readyState === "complete" && location.href !== "about:blank"') === true) break;
            await sleep(120);
        }
        await sleep(500);
    }

    async function waitFor(tab, expression, timeoutMs = 8000) {
        const deadline = Date.now() + timeoutMs;
        while (Date.now() < deadline) {
            if (await evaluate(tab, expression)) return true;
            await sleep(150);
        }
        return false;
    }

    async function shot(tab, name) {
        const data = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(opt.evidenceDir, name), Buffer.from(data.data, 'base64'));
        console.log(`  [SCREENSHOT] Saved ${name}`);
    }

    const noOverflow = `document.documentElement.scrollWidth <= document.documentElement.clientWidth`;
    const minTouch = `(() => { const els = Array.from(document.querySelectorAll('#cnmReinforceResources .cnm-btn, #cnmReinforceResources .cnm-type-tab, #cnmReinforceResources .cnm-select-filter, #cnmReinforceResources .cnm-resource-search')).filter(e => e.offsetParent !== null); return els.every(e => { const r = e.getBoundingClientRect(); return r.height >= 43.5 && r.width >= 43.5; }); })()`;

    try {
        // =====================================================================
        // Journey 1: Desktop Reference Library & Faceted Filtering (1440x900)
        // =====================================================================
        console.log('\n--- Journey 1: Entitled Student Desktop Reference Library (1440x900) ---');
        const tabA = await createCdpTab(opt.studentCookie);
        await setViewport(tabA, 1440, 900, false);
        await navigate(tabA, `${siteUrl}/dashboard/reinforce/resources?include_fixtures=1`);

        assertBrowser(await evaluate(tabA, `!!document.getElementById('cnmReinforceResources')`), 'Resources hub root (#cnmReinforceResources) exists');
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on desktop (1440x900)');
        assertBrowser(tabA.consoleErrors.length === 0, 'Zero console errors on load');

        // Check cards count
        const totalCards = await evaluate(tabA, `document.querySelectorAll('.cnm-resource-card').length`);
        assertBrowser(totalCards >= 3, `Found ${totalCards} resource cards rendered`);

        // Check stat counters
        assertBrowser(await evaluate(tabA, `parseInt(document.getElementById('cnm-stat-total-res').textContent, 10) >= 3`), 'Total resources counter is >= 3');
        assertBrowser(await evaluate(tabA, `parseInt(document.getElementById('cnm-stat-doubts').textContent, 10) >= 1`), 'Doubts counter reflects seeded doubt (>= 1)');

        // Test Type Filter Tabs
        console.log('Testing Facet Tab Filter: Diagrams');
        await evaluate(tabA, `document.querySelector('.cnm-type-tab[data-type="concept_diagram"]').click()`);
        await sleep(300);
        const diagCards = await evaluate(tabA, `Array.from(document.querySelectorAll('.cnm-resource-card')).filter(c => c.style.display !== 'none').length`);
        const diagTypes = await evaluate(tabA, `Array.from(document.querySelectorAll('.cnm-resource-card')).filter(c => c.style.display !== 'none').every(c => c.getAttribute('data-type') === 'concept_diagram')`);
        assertBrowser(diagCards >= 1 && diagTypes, 'Faceted type tab filters down to concept diagrams only');

        // Reset to All
        await evaluate(tabA, `document.querySelector('.cnm-type-tab[data-type="all"]').click()`);
        await sleep(300);
        const resetCards = await evaluate(tabA, `Array.from(document.querySelectorAll('.cnm-resource-card')).filter(c => c.style.display !== 'none').length`);
        assertBrowser(resetCards === totalCards, 'Resetting type tab restores all resource cards');

        // Test Search Input
        console.log('Testing Real-Time Search Filter');
        await evaluate(tabA, `(() => { const input = document.getElementById('cnm-resource-search'); input.value = 'Wavefront'; input.dispatchEvent(new Event('input')); })()`);
        await sleep(300);
        const searchedCards = await evaluate(tabA, `Array.from(document.querySelectorAll('.cnm-resource-card')).filter(c => c.style.display !== 'none').length`);
        assertBrowser(searchedCards === 1, 'Search query "Wavefront" isolates single matching card');

        // Clear search
        await evaluate(tabA, `(() => { const input = document.getElementById('cnm-resource-search'); input.value = ''; input.dispatchEvent(new Event('input')); })()`);
        await sleep(300);

        // Test Resource Modal Preview
        console.log('Testing Resource Preview Modal');
        await evaluate(tabA, `document.querySelector('.cnm-btn-view-resource').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnmResourceModal').style.display === 'flex'`), 'Clicking View Resource opens #cnmResourceModal');
        await shot(tabA, '02_resource_modal.png');

        // Close modal
        await evaluate(tabA, `document.getElementById('cnm-modal-close').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnmResourceModal').style.display === 'none'`), 'Closing modal hides #cnmResourceModal');

        // Test Bookmark Toggle Button
        console.log('Testing Canonical Bookmark Toggle');
        const bmSelector = `.cnm-btn-bookmark[data-uid="${opt.resourceUid}"]`;
        await evaluate(tabA, `document.querySelector('${bmSelector}').click()`);
        assertBrowser(await waitFor(tabA, `document.querySelector('${bmSelector}').classList.contains('is-bookmarked')`, 6000), 'Bookmark button toggles active state (.is-bookmarked)');
        assertBrowser(await evaluate(tabA, `document.querySelector('${bmSelector} .cnm-bookmark-text').textContent.trim() === 'Saved'`), 'Bookmark button displays "Saved" label');

        // Test Contextual Doubt Drawer
        console.log('Testing Contextual Doubt Drawer');
        const doubtBtnSel = `.cnm-btn-ask-doubt[data-uid="${opt.resourceUid}"]`;
        await evaluate(tabA, `document.querySelector('${doubtBtnSel}').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnmDoubtDrawer').style.display === 'block'`), 'Clicking Ask Doubt opens #cnmDoubtDrawer');
        await shot(tabA, '03_doubt_drawer.png');

        // Fill and save draft
        await evaluate(tabA, `(() => {
            document.getElementById('cnm-doubt-title').value = 'Testing browser doubt submission';
            document.getElementById('cnm-doubt-content').value = 'Detailed query on boundary conditions.';
            document.getElementById('cnm-doubt-note').value = 'Browser test note.';
        })()`);
        await evaluate(tabA, `document.getElementById('cnm-btn-save-draft').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnm-doubt-status').textContent.includes('Draft saved')`, 6000), 'Doubt draft save succeeds');

        // Submit Doubt
        await evaluate(tabA, `document.getElementById('cnm-btn-submit-doubt').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnm-doubt-status').textContent.includes('Doubt submitted successfully')`, 8000), 'Doubt submitted successfully');

        // Close drawer
        await evaluate(tabA, `document.getElementById('cnm-drawer-close').click()`);
        assertBrowser(await waitFor(tabA, `document.getElementById('cnmDoubtDrawer').style.display === 'none'`), 'Closing drawer hides #cnmDoubtDrawer');

        await shot(tabA, '01_desktop_resources.png');

        // =====================================================================
        // Journey 2: Mobile Viewport (390x844)
        // =====================================================================
        console.log('\n--- Journey 2: Mobile Viewport & Touch Targets (390x844) ---');
        await setViewport(tabA, 390, 844, true);
        await sleep(500);
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on mobile (390x844)');
        assertBrowser(await evaluate(tabA, minTouch), 'All buttons and interactive controls meet >= 43.5px touch target standards');
        await shot(tabA, '04_mobile_resources.png');

        // =====================================================================
        // Journey 3: Compact Mobile (320px)
        // =====================================================================
        console.log('\n--- Journey 3: Compact Mobile (320px) ---');
        await setViewport(tabA, 320, 568, true);
        await sleep(500);
        assertBrowser(await evaluate(tabA, noOverflow), 'Zero horizontal overflow on compact mobile (320px)');
        await shot(tabA, '05_compact_mobile_320px.png');
        await closeTab(tabA);

        // =====================================================================
        // Journey 4: Unentitled Student Gate
        // =====================================================================
        console.log('\n--- Journey 4: Unentitled Student Gate ---');
        const tabU = await createCdpTab(opt.unentitledCookie);
        await setViewport(tabU, 1440, 900, false);
        await navigate(tabU, `${siteUrl}/dashboard/reinforce/resources?include_fixtures=1`);
        assertBrowser(await evaluate(tabU, `!!document.getElementById('cnm-reinforce-unentitled-card')`), 'Unentitled student sees #cnm-reinforce-unentitled-card');
        assertBrowser(await evaluate(tabU, `document.querySelectorAll('.cnm-resource-card').length === 0`), 'Unentitled student sees zero active resource cards');
        await shot(tabU, '06_unentitled_gate.png');
        await closeTab(tabU);

        // =====================================================================
        // Journey 5: Parent Observer View & Strict Privacy Redaction
        // =====================================================================
        console.log('\n--- Journey 5: Parent Observer View & Strict Privacy Redaction ---');
        const tabP = await createCdpTab(opt.parentCookie);
        await setViewport(tabP, 1440, 900, false);
        await navigate(tabP, `${siteUrl}/dashboard/reinforce/resources?student_id=${opt.studentId}&include_fixtures=1`);

        assertBrowser(await evaluate(tabP, `!!document.getElementById('cnmParentNotice')`), 'Parent views #cnmParentNotice observer banner');
        assertBrowser(await evaluate(tabP, `!!document.getElementById('cnmParentDoubtsSummary')`), 'Parent views #cnmParentDoubtsSummary aggregate card');
        assertBrowser(await evaluate(tabP, `document.querySelectorAll('.cnm-btn-bookmark').length === 0`), 'Parent view strictly omits bookmark mutation buttons');
        assertBrowser(await evaluate(tabP, `document.querySelectorAll('.cnm-btn-ask-doubt').length === 0`), 'Parent view strictly omits ask-doubt buttons');
        assertBrowser(await evaluate(tabP, `!document.getElementById('cnmDoubtDrawer')`), 'Parent view strictly omits #cnmDoubtDrawer from DOM');

        // Check privacy redaction: student private doubts text does NOT leak into parent HTML
        const parentHtml = await evaluate(tabP, `document.getElementById('cnmReinforceResources').innerText`);
        assertBrowser(!parentHtml.includes('Can the observer hear the sound before the Mach cone arrives'), 'Parent view never exposes private student doubt questions');
        assertBrowser(!parentHtml.includes('Detailed query on boundary conditions'), 'Parent view never exposes student private draft details');

        await shot(tabP, '07_parent_observer_redacted.png');
        await closeTab(tabP);

        console.log(`\nAll Browser Assertions Passed: ${passCount}`);

    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('Fatal Browser Error:', err.message);
    process.exit(1);
});
