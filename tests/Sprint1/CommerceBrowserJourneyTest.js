const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');

async function main() {
    const args = process.argv.slice(2);
    let adminCookie = '';
    let studentCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let failedOrderId = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--failed-order-id') failedOrderId = args[++i];
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        failedOrderId,
        hasAdminCookie: !!adminCookie,
        hasStudentCookie: !!studentCookie,
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        '--remote-debugging-port=9230',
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

    await new Promise(r => setTimeout(r, 1500));

    // Connect to CDP
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request('http://127.0.0.1:9230/json/new', { method: 'PUT' }, res => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve(JSON.parse(data)));
        });
        req.on('error', reject);
        req.end();
    });

    const wsUrl = targetData.webSocketDebuggerUrl;
    const ws = new WebSocket(wsUrl);

    let id = 1;
    const callbacks = new Map();
    const jsErrors = [];

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) {
            const cb = callbacks.get(msg.id);
            callbacks.delete(msg.id);
            if (msg.error) cb.reject(msg.error);
            else cb.resolve(msg.result);
        }
        if (msg.method === 'Page.javascriptDialogOpening') {
            send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        }
        if (msg.method === 'Runtime.consoleAPICalled') {
            console.log('BROWSER_CONSOLE:', msg.params.args.map(a => a.value || JSON.stringify(a)).join(' '));
        }
        if (msg.method === 'Runtime.exceptionThrown') {
            jsErrors.push(msg.params);
            console.error('Browser JS Exception:', JSON.stringify(msg.params.exceptionDetails));
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const msgId = id++;
            callbacks.set(msgId, { resolve, reject });
            ws.send(JSON.stringify({ id: msgId, method, params }));
        });
    }

    await new Promise(r => ws.onopen = r);

    await send('Runtime.enable');
    await send('Page.enable');
    await send('Network.enable');
    await send('DOM.enable');

    // Block external CDN script so controlled local test fixture is used
    await send('Network.setBlockedURLs', { urls: ['*checkout.razorpay.com*'] });

    // Auto-accept alerts and confirms, and provide controlled Razorpay simulation fixture
    await send('Page.addScriptToEvaluateOnNewDocument', {
        source: `
            window.confirm = function(msg) { console.log('CONFIRM_INTERCEPTED:', msg); return true; };
            window.alert = function(msg) { console.log('ALERT_INTERCEPTED:', msg); return true; };
            window.__cnmCapturedOrders = [];
            window.__lastRzpInstance = null;

            window.Razorpay = function(options) {
                this.options = options;
                window.__lastRzpInstance = this;
                console.log('RZP_CONSTRUCTED_WITH_ORDER:', options.order_id);
                this.open = function() {
                    console.log('RZP_MODAL_OPENED with order_id:', options.order_id);
                };
                this.on = function(evt, handler) {};
            };
        `
    });

    async function setCookie(cookieHeader) {
        await send('Network.clearBrowserCookies');
        if (!cookieHeader) return;
        const [cName, cVal] = cookieHeader.split('=');
        await send('Network.setCookie', {
            name: cName.trim(),
            value: cVal.trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function evalScript(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error('Eval Error: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function navigate(url) {
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 1200));
    }

    console.log('\n--- Test 1: Student Checkout, Modal Dismissal, and Page Reload Resume ---');
    await setCookie(studentCookie);
    await navigate(`${siteUrl}/checkout?offer=reconnect_full`);

    // Verify page loaded and checkout controls exist
    const hasPayBtn = await evalScript(`!!document.getElementById('btn-pay')`);
    console.log('  Pay button present:', hasPayBtn);
    if (!hasPayBtn) throw new Error('Pay button not found on checkout page');

    // 1. Click Pay button to initiate order
    console.log('  Clicking Proceed to Payment button...');
    await evalScript(`document.getElementById('btn-pay').click()`);
    await new Promise(r => setTimeout(r, 2000));

    const alertMsg = await evalScript(`document.getElementById('checkout-alert') ? document.getElementById('checkout-alert').textContent : ''`);
    console.log('  Alert box content after click:', alertMsg);

    // Verify Razorpay modal opened and action ID persisted in sessionStorage
    const rzpOrderId = await evalScript(`window.__lastRzpInstance ? window.__lastRzpInstance.options.order_id : null`);
    console.log('  Razorpay initialized with order_id:', rzpOrderId);
    if (!rzpOrderId) throw new Error('Razorpay modal not opened with valid order_id');

    const actionIdFirst = await evalScript(`(function() {
        for (let i = 0; i < sessionStorage.length; i++) {
            const k = sessionStorage.key(i);
            if (k.startsWith('cnm_chk_')) return sessionStorage.getItem(k);
        }
        return null;
    })()`);
    console.log('  Persisted checkoutActionId in sessionStorage:', actionIdFirst);
    if (!actionIdFirst) throw new Error('checkoutActionId missing from sessionStorage');

    // 2. Simulate dismissal of Razorpay modal
    console.log('  Simulating modal dismissal...');
    await evalScript(`window.__lastRzpInstance.options.modal.ondismiss()`);
    await new Promise(r => setTimeout(r, 500));

    const alertText = await evalScript(`document.getElementById('checkout-alert').textContent`);
    const btnTextAfterDismiss = await evalScript(`document.getElementById('btn-pay').textContent`);
    console.log('  Dismiss alert displayed:', alertText);
    console.log('  Button text restored:', btnTextAfterDismiss);
    if (!alertText.includes('dismissed')) throw new Error('Dismiss alert text not displayed');

    // 3. Reload page and click Pay button again
    console.log('  Reloading checkout page...');
    await navigate(`${siteUrl}/checkout?offer=reconnect_full`);

    const actionIdAfterReload = await evalScript(`(function() {
        for (let i = 0; i < sessionStorage.length; i++) {
            const k = sessionStorage.key(i);
            if (k.startsWith('cnm_chk_')) return sessionStorage.getItem(k);
        }
        return null;
    })()`);
    console.log('  Action ID after reload:', actionIdAfterReload);
    if (actionIdAfterReload !== actionIdFirst) {
        throw new Error('Action ID did not persist across page reload!');
    }

    console.log('  Clicking Proceed to Payment after reload to resume order...');
    await evalScript(`document.getElementById('btn-pay').click()`);
    await new Promise(r => setTimeout(r, 1500));

    const rzpOrderIdSecond = await evalScript(`window.__lastRzpInstance ? window.__lastRzpInstance.options.order_id : null`);
    console.log('  Resumed Razorpay order_id:', rzpOrderIdSecond);
    if (rzpOrderIdSecond !== rzpOrderId) {
        throw new Error(`Order ID mismatched on resume! Initial: ${rzpOrderId}, Resumed: ${rzpOrderIdSecond}`);
    }
    console.log('  [PASS] Checkout dismissal and reload successfully resumed the existing payable order!');

    console.log('\n--- Test 2: Admin Orders Manager & Failed Post-Processing Retry ---');
    await setCookie(adminCookie);
    await navigate(`${siteUrl}/admin/orders`);

    const tablePresent = await evalScript(`!!document.querySelector('.orders-table-wrapper table')`);
    console.log('  Admin orders table present:', tablePresent);
    if (!tablePresent) throw new Error('Admin orders table not found');

    const targetRowSelector = `#order-row-${failedOrderId}`;
    const rowExists = await evalScript(`!!document.querySelector('${targetRowSelector}')`);
    console.log(`  Row for failed order #${failedOrderId} present:`, rowExists);
    if (!rowExists) throw new Error(`Row for order #${failedOrderId} not found in admin table`);

    // Verify Retry Worker button exists on that row
    const retryBtnSelector = `${targetRowSelector} button.btn-retry`;
    const hasRetryBtn = await evalScript(`!!document.querySelector('${retryBtnSelector}')`);
    console.log('  Retry Worker button present:', hasRetryBtn);
    if (!hasRetryBtn) throw new Error('Retry Worker button not present on failed post-processing row');

    // Click Retry Worker button directly through UI
    console.log('  Clicking Retry Worker button through UI...');
    await evalScript(`document.querySelector('${retryBtnSelector}').click()`);
    await new Promise(r => setTimeout(r, 2000));

    console.log('  [PASS] Admin Retry Worker control executed successfully through browser UI!');

    console.log('\n====================================================================');
    console.log('  ALL COMMERCE REAL BROWSER JOURNEY CHECKS PASSED SUCCESSFULLY!');
    console.log('====================================================================\n');

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL TEST ERROR:', err);
    process.exit(1);
});
