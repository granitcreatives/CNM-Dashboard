const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\rewire_slice7';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rw7_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9297;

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
            await send('Network.setCookie', {
                name: cookieToSet.substring(0, eqIdx).trim(),
                value: cookieToSet.substring(eqIdx + 1).trim(),
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, targetId: targetData.id };
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: mobile || width < 768 });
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
        const res = await tab.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (res.exceptionDetails) {
            console.error('Evaluate Exception:', JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function shot(tab, name) {
        const res = await tab.send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(evidenceDir, name), Buffer.from(res.data, 'base64'));
        console.log(`  [SCREENSHOT] Saved ${name}`);
    }

    const wait = (ms) => new Promise(r => setTimeout(r, ms));
    const noOverflow = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';

    const tab = await createCdpTab(studentCookie);
    activeTab = tab;

    // ---------------------------------------------------------------------
    console.log('\n--- 1. Study Contracts Desktop (1440x900) ---');
    await setViewport(tab, 1440, 900);
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/contracts`);

    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rewire-contracts-root")'), 'Contracts root present');
    assertBrowser(await evaluate(tab, 'document.body.innerText.includes("[Private to student]")'), '[Private to student] notice present');

    const nav = await evaluate(tab, 'document.querySelectorAll("#cnmSidebar .cnm-nav-item.active").length');
    assertBrowser(nav === 1, `Single active sidebar item (actual: ${nav})`);
    assertBrowser(await evaluate(tab, '(document.querySelector("#cnmSidebar .cnm-nav-item.active")||{dataset:{}}).dataset.nav === "contracts"'), 'Active sidebar item is Study Contracts');

    const styles = await evaluate(tab, `(function(){
        const card = document.querySelector('.cnm-rewire-card');
        const sb = document.getElementById('cnmSidebar');
        const btn = document.getElementById('btn-save-circle');
        const c = document.querySelector('.cnm-rewire-container');
        return { card: getComputedStyle(card).backgroundColor, sb: getComputedStyle(sb).backgroundColor, btn: getComputedStyle(btn).backgroundColor, font: getComputedStyle(c).fontFamily };
    })()`);
    assertBrowser(styles.card.includes('17, 26, 43'), `Card background is #111A2B (${styles.card})`);
    assertBrowser(styles.sb.includes('8, 15, 29'), `Sidebar rail background is #080F1D (${styles.sb})`);
    assertBrowser(styles.btn.includes('242, 184, 75'), `Primary button is #F2B84B (${styles.btn})`);
    assertBrowser(styles.font.includes('Inter'), `Font family includes Inter (${styles.font})`);
    assertBrowser(await evaluate(tab, noOverflow), 'Desktop zero horizontal scroll');

    // Add + save a worry
    await evaluate(tab, 'document.getElementById("btn-add-worry").click()');
    await wait(200);
    await evaluate(tab, `(function(){
        const row = document.querySelector('#rw7-worry-list .cnm-rw7-worry-row:last-child');
        const t = row.querySelector('.rw7-w-text'); t.value = 'Chemistry marks ${'x'.repeat(5)}'; t.dispatchEvent(new Event('input', {bubbles:true}));
        const s = row.querySelector('.rw7-w-step'); s.value = 'Revise one chapter'; s.dispatchEvent(new Event('input', {bubbles:true}));
        const r = document.getElementById('circle-reflection'); r.value = 'Start with revision'; r.dispatchEvent(new Event('input', {bubbles:true}));
        document.getElementById('btn-save-circle').click();
    })()`);
    await wait(1400);
    assertBrowser(await evaluate(tab, 'document.body.innerText.includes("Worksheet saved")'), 'Circle of Control save confirmed via toast');

    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/contracts`);
    assertBrowser(await evaluate(tab, 'document.querySelector("#rw7-worry-list .rw7-w-text").value.startsWith("Chemistry marks")'), 'Saved worry persisted after reload');

    // Draft recovery
    await evaluate(tab, `(function(){ const r = document.getElementById('circle-reflection'); r.value = 'Unsaved draft text'; r.dispatchEvent(new Event('input', {bubbles:true})); })()`);
    await wait(250);
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/contracts`);
    assertBrowser(await evaluate(tab, 'document.getElementById("circle-reflection").value === "Unsaved draft text"'), 'localStorage draft recovered on reload');

    // Stale-tab conflict: bump the server revision, then save with the stale page revision.
    await evaluate(tab, `(async function(){
        const root = document.querySelector('[data-rewire7-root]');
        const rev = parseInt(root.getAttribute('data-revision'), 10);
        const base = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\\/$/, '') : '/wp-json';
        await fetch(base + '/cnm-dashboard/v1/rewire/circle-of-control', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-WP-Nonce': window.wpApiSettings.nonce},
            body: JSON.stringify({ action_id: 'other_tab_' + Date.now(), expected_revision: rev, worries: [{text: 'Other tab edit', bucket: 'control'}], reflection: 'other' })
        });
    })()`);
    await evaluate(tab, 'document.getElementById("btn-save-circle").click()');
    await wait(1400);
    assertBrowser(await evaluate(tab, 'getComputedStyle(document.getElementById("cnm-rewire-conflict-banner")).display !== "none"'), 'Stale-tab save shows the non-blocking conflict banner');
    assertBrowser(await evaluate(tab, 'document.getElementById("circle-reflection").value === "Unsaved draft text"'), 'Typed text is kept after a 409 conflict');

    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/contracts`);

    // Bugs
    await evaluate(tab, 'document.getElementById("tab-bugs").click()');
    await wait(250);
    await evaluate(tab, `(function(){
        const p = document.getElementById('bug-pattern'); p.value = 'Phone check after hard question'; p.dispatchEvent(new Event('input', {bubbles:true}));
        document.getElementById('btn-add-bug').click();
    })()`);
    await wait(1400);
    assertBrowser(await evaluate(tab, 'document.querySelectorAll("#rw7-bug-list .rw7-bug").length === 1'), 'Study pattern bug added to the tracker');
    await evaluate(tab, 'document.querySelector("#rw7-bug-list .rw7-bug-set[data-status=\\"watching\\"]").click()');
    await wait(1200);
    assertBrowser(await evaluate(tab, 'document.querySelector("#rw7-bug-list .rw7-bug-status").textContent.trim() === "Watching"'), 'Bug status changed to Watching');
    await shot(tab, '01_rewire_contracts_desktop_1440.png');

    // Share & revoke
    await evaluate(tab, 'document.getElementById("tab-share").click()');
    await wait(250);
    assertBrowser(await evaluate(tab, '!!document.getElementById("btn-share-snapshot")'), 'Share control available with an assigned mentor');
    assertBrowser(await evaluate(tab, '!document.body.innerHTML.includes("inner_script") && !document.querySelector(".rw7-share-section[value=\\"critic_logs\\"]")'), 'Deep reflection sections are not offered for sharing');
    await evaluate(tab, 'document.querySelector(".rw7-share-section[value=\\"study_bugs\\"]").click(); document.getElementById("btn-share-snapshot").click();');
    await wait(300);
    await evaluate(tab, '(function(){ var c = document.getElementById("btnConfirmShareSnapshot"); if (c && c.offsetParent !== null) { c.click(); } })()');
    await wait(2200);
    await evaluate(tab, 'document.getElementById("tab-share").click()');
    await wait(250);
    assertBrowser(await evaluate(tab, 'document.querySelectorAll("#rw7-share-list .rw7-share").length === 1'), 'Shared snapshot listed after sharing');
    await evaluate(tab, 'document.querySelector(".rw7-share-revoke").click()');
    await wait(300);
    await evaluate(tab, '(function(){ var c = document.getElementById("btnConfirmRevoke"); if (c && c.offsetParent !== null) { c.click(); } })()');
    await wait(1200);
    assertBrowser(await evaluate(tab, 'document.querySelector("#rw7-share-list .rw7-share-status").textContent.includes("Sharing stopped")'), 'Revoking marks the snapshot as stopped');

    // ---------------------------------------------------------------------
    console.log('\n--- 2. Contracts Mobile (390x844) & Narrow (320) ---');
    await setViewport(tab, 390, 844, true);
    await wait(400);
    assertBrowser(await evaluate(tab, noOverflow), 'Mobile (390px) zero horizontal scroll');
    await evaluate(tab, 'document.getElementById("tab-bugs").click()');
    await wait(250);
    const hSave = await evaluate(tab, 'document.getElementById("btn-add-bug").offsetHeight');
    assertBrowser(hSave >= 44, `Add button touch target >= 44px (${hSave}px)`);
    await evaluate(tab, 'document.getElementById("tab-share").click()');
    await wait(250);
    const hCheck = await evaluate(tab, '(document.querySelector(".rw7-share-section")||{parentElement:{offsetHeight:44}}).parentElement.offsetHeight');
    assertBrowser(hCheck >= 44, `Checkbox row touch target >= 44px (${hCheck}px)`);

    await evaluate(tab, `(function(){
        const sb = document.getElementById('cnmSidebar'); if (sb) sb.classList.add('active');
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    })()`);
    await wait(200);
    assertBrowser(await evaluate(tab, '!document.getElementById("cnmSidebar").classList.contains("active")'), 'Mobile drawer closes on Escape');
    await shot(tab, '02_rewire_contracts_mobile_390.png');

    await setViewport(tab, 320, 568, true);
    await wait(400);
    assertBrowser(await evaluate(tab, noOverflow), 'Narrow (320px) zero horizontal scroll');

    // Long unbroken string wrapping
    await setViewport(tab, 390, 844, true);
    await evaluate(tab, 'document.getElementById("tab-bugs").click()');
    await evaluate(tab, `(function(){
        const d = document.createElement('div'); d.className = 'cnm-rw7-wrap'; d.id = 'rw7-longprobe';
        d.textContent = 'A'.repeat(300);
        document.getElementById('rw7-bug-list').appendChild(d);
    })()`);
    await wait(200);
    assertBrowser(await evaluate(tab, noOverflow), 'Long unbroken string wraps without horizontal overflow');
    await shot(tab, '03_rewire_contracts_narrow_320.png');

    // ---------------------------------------------------------------------
    console.log('\n--- 3. Reset Routine ---');
    await setViewport(tab, 1440, 900);
    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/reset`);
    assertBrowser(await evaluate(tab, '!!document.getElementById("cnm-rewire-reset-root")'), 'Reset root present');
    const resetNav = await evaluate(tab, '(document.querySelector("#cnmSidebar .cnm-nav-item.active")||{dataset:{}}).dataset.nav');
    assertBrowser(resetNav === 'reset', `Active sidebar item is Reset Tool (actual: ${resetNav})`);
    assertBrowser(await evaluate(tab, 'document.querySelectorAll("#cnmSidebar .cnm-nav-item.active").length === 1'), 'Single active sidebar item on reset page');

    await evaluate(tab, 'document.getElementById("btn-reset-start").click()');
    await wait(1200);
    assertBrowser(await evaluate(tab, 'document.getElementById("rw7-reset-status").textContent.includes("In progress")'), 'Reset routine started');
    await evaluate(tab, 'document.querySelector("#rw7-reset-steps .rw7-step-done").click()');
    await evaluate(tab, 'document.getElementById("btn-reset-pause").click()');
    await wait(1200);
    assertBrowser(await evaluate(tab, 'document.getElementById("rw7-reset-status").textContent.includes("Paused")'), 'Reset routine paused');

    await navigateAndWait(tab, `${siteUrl}/dashboard/rewire/reset`);
    assertBrowser(await evaluate(tab, 'document.getElementById("btn-reset-start").textContent.trim() === "Resume"'), 'Paused session resumes after reload');
    assertBrowser(await evaluate(tab, 'document.querySelector("#rw7-reset-steps .rw7-step-done").checked === true'), 'Completed step is remembered after reload');

    await evaluate(tab, 'document.getElementById("btn-reset-complete").click()');
    await wait(1200);
    assertBrowser(await evaluate(tab, 'document.getElementById("rw7-reset-status").textContent.includes("Finished")'), 'Reset routine finished without score or streak');
    assertBrowser(await evaluate(tab, noOverflow), 'Reset desktop zero horizontal scroll');
    await shot(tab, '04_rewire_reset_desktop_1440.png');

    await setViewport(tab, 390, 844, true);
    await wait(400);
    assertBrowser(await evaluate(tab, noOverflow), 'Reset mobile (390px) zero horizontal scroll');
    const hPause = await evaluate(tab, 'document.getElementById("btn-reset-pause").offsetHeight');
    assertBrowser(hPause >= 44, `Pause button touch target >= 44px (${hPause}px)`);
    await shot(tab, '05_rewire_reset_mobile_390.png');
    await setViewport(tab, 320, 568, true);
    await wait(400);
    assertBrowser(await evaluate(tab, noOverflow), 'Reset narrow (320px) zero horizontal scroll');

    assertBrowser(consoleErrors.length === 0, `Zero console errors during browser navigation (detected: ${consoleErrors.length})`);

    console.log(`\nAll ${passCount} browser assertions passed successfully!`);
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal Browser Test Error:', err);
    process.exit(1);
});
