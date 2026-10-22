const { spawn } = require('child_process');
const http = require('http');

async function main() {
    const args = process.argv.slice(2);
    let cookieStr = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentId = 0;

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--cookie') cookieStr = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-id') studentId = parseInt(args[++i], 10);
    }

    console.log(JSON.stringify({ step: 'init', siteUrl, studentId, hasCookie: !!cookieStr }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        '--remote-debugging-port=9223',
        '--disable-gpu',
        '--no-sandbox',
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

    // Wait for CDP to be ready
    await new Promise(r => setTimeout(r, 1500));

    // Create new target/tab via PUT
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request('http://127.0.0.1:9223/json/new', { method: 'PUT' }, res => {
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

    // Parse and set auth cookie
    if (cookieStr) {
        const [cName, cVal] = cookieStr.split('=');
        await send('Network.setCookie', {
            name: cName.trim(),
            value: cVal.trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    // Navigate to dedicated test form page
    await send('Page.navigate', { url: siteUrl + '/tests/add' });

    // Wait for load
    await new Promise(r => setTimeout(r, 2500));

    // Verify form elements exist and stub out window.location redirects
    const evalForm = await send('Runtime.evaluate', {
        expression: `(() => {
            // Stub out window.setTimeout redirect in add-test form so page stays loaded across sequential tests
            const origSetTimeout = window.setTimeout;
            window.setTimeout = function(fn, delay) {
                const fnStr = fn.toString();
                if (fnStr.includes('test-history') || fnStr.includes('reload')) {
                    return 0; // Suppress redirect
                }
                return origSetTimeout(fn, delay);
            };

            return {
                currentUrl: window.location.href,
                title: document.title,
                hasForm: !!document.getElementById('add-offline-test-form'),
                hasPhysics: !!document.getElementById('offline_physics_marks'),
                hasChemistry: !!document.getElementById('offline_chemistry_marks'),
                hasMathBio: !!document.getElementById('offline_math_bio_marks'),
                hasBtn: !!document.getElementById('btn-submit-test'),
                hasAlert: !!document.getElementById('add-test-alert'),
                scopeValue: document.getElementById('test_scope') ? document.getElementById('test_scope').value : null
            };
        })()`,
        returnByValue: true
    });

    console.log('DOM check result:', JSON.stringify(evalForm.result.value));

    // =========================================================================
    // Test 1: Zero score submission in real browser
    // =========================================================================
    const zeroResult = await send('Runtime.evaluate', {
        expression: `(async () => {
            const alertDiv = document.getElementById('add-test-alert');
            alertDiv.style.display = 'none';
            alertDiv.textContent = '';

            document.getElementById('test_scope').value = 'full_syllabus';
            document.getElementById('test_scope').dispatchEvent(new Event('change'));
            document.getElementById('offline_test_name').value = 'Browser Real Test Zero';
            document.getElementById('offline_test_date').value = '2026-10-20';
            document.getElementById('offline_max_marks').value = '300';
            document.getElementById('offline_physics_marks').value = '0';
            document.getElementById('offline_chemistry_marks').value = '0';
            document.getElementById('offline_math_bio_marks').value = '0';
            
            const form = document.getElementById('add-offline-test-form');
            form.dispatchEvent(new Event('submit', { cancelable: true }));
            
            for (let i = 0; i < 50; i++) {
                await new Promise(r => setTimeout(r, 150));
                const alert = document.getElementById('add-test-alert');
                if (alert && alert.textContent && alert.textContent.includes('successfully logged')) {
                    return { success: true, message: alert.textContent };
                }
                if (alert && alert.style.display !== 'none' && alert.textContent && !alert.textContent.includes('Saving')) {
                    return { success: false, error: alert.textContent };
                }
            }
            return { timeout: true, alertText: document.getElementById('add-test-alert')?.textContent };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Zero submission result:', JSON.stringify(zeroResult.result.value));
    await new Promise(r => setTimeout(r, 500));

    // =========================================================================
    // Test 2: Valid Negative score submission in real browser
    // =========================================================================
    const negResult = await send('Runtime.evaluate', {
        expression: `(async () => {
            const alertDiv = document.getElementById('add-test-alert');
            alertDiv.style.display = 'none';
            alertDiv.textContent = '';

            const btn = document.getElementById('btn-submit-test');
            btn.disabled = false;
            btn.textContent = 'Save Test Result';
            btn.style.opacity = '1';

            document.getElementById('test_scope').value = 'full_syllabus';
            document.getElementById('test_scope').dispatchEvent(new Event('change'));
            document.getElementById('offline_test_name').value = 'Browser Real Test Negative';
            document.getElementById('offline_test_date').value = '2026-10-20';
            document.getElementById('offline_max_marks').value = '300';
            document.getElementById('offline_physics_marks').value = '-5';
            document.getElementById('offline_chemistry_marks').value = '10';
            document.getElementById('offline_math_bio_marks').value = '-10'; // Net score = -5
            
            const form = document.getElementById('add-offline-test-form');
            form.dispatchEvent(new Event('submit', { cancelable: true }));
            
            for (let i = 0; i < 50; i++) {
                await new Promise(r => setTimeout(r, 150));
                const alert = document.getElementById('add-test-alert');
                if (alert && alert.textContent && alert.textContent.includes('successfully logged')) {
                    return { success: true, message: alert.textContent };
                }
                if (alert && alert.style.display !== 'none' && alert.textContent && !alert.textContent.includes('Saving')) {
                    return { success: false, error: alert.textContent };
                }
            }
            return { timeout: true, alertText: document.getElementById('add-test-alert')?.textContent };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Negative submission result:', JSON.stringify(negResult.result.value));
    await new Promise(r => setTimeout(r, 500));

    // =========================================================================
    // Test 3: Lost-response retry submission in real browser
    // =========================================================================
    const retryResult = await send('Runtime.evaluate', {
        expression: `(async () => {
            const alertDiv = document.getElementById('add-test-alert');
            alertDiv.style.display = 'none';
            alertDiv.textContent = '';

            const btn = document.getElementById('btn-submit-test');
            btn.disabled = false;
            btn.textContent = 'Save Test Result';
            btn.style.opacity = '1';

            document.getElementById('test_scope').value = 'full_syllabus';
            document.getElementById('test_scope').dispatchEvent(new Event('change'));
            document.getElementById('offline_test_name').value = 'Browser Real Lost Response Retry';
            document.getElementById('offline_test_date').value = '2026-10-20';
            document.getElementById('offline_max_marks').value = '300';
            document.getElementById('offline_physics_marks').value = '25';
            document.getElementById('offline_chemistry_marks').value = '35';
            document.getElementById('offline_math_bio_marks').value = '40'; // Net score = 100

            // Simulate transport failure:
            // Intercept window.fetch to allow the 1st request to reach the server and commit,
            // then throw TypeError('Failed to fetch') before application code receives the response.
            // We do NOT override resetActionId or the application's submission logic.
            const origFetch = window.fetch;
            let firstActionId = null;
            let retryActionId = null;
            let attemptCount = 0;

            window.fetch = async function(...args) {
                const url = typeof args[0] === 'string' ? args[0] : (args[0]?.url || '');
                if (url.includes('/tests/manual')) {
                    attemptCount++;
                    const bodyObj = JSON.parse(args[1]?.body || '{}');
                    if (attemptCount === 1) {
                        firstActionId = bodyObj.action_id;
                        // Allow first request to commit on the server!
                        const realResponse = await origFetch.apply(this, args);
                        if (realResponse.status !== 201) {
                            throw new Error('Initial request server returned unexpected status ' + realResponse.status);
                        }
                        // Now simulate transport failure before application code receives its response
                        throw new TypeError('Failed to fetch');
                    } else {
                        retryActionId = bodyObj.action_id;
                        return origFetch.apply(this, args);
                    }
                }
                return origFetch.apply(this, args);
            };

            // Submit 1st time through unchanged form
            const form = document.getElementById('add-offline-test-form');
            form.dispatchEvent(new Event('submit', { cancelable: true }));

            // Wait for transport failure to be caught and handled by application code:
            // The form's catch block displays 'Failed to fetch' and re-enables the submit button.
            let transportErrorHandled = false;
            for (let i = 0; i < 50; i++) {
                await new Promise(r => setTimeout(r, 150));
                const alert = document.getElementById('add-test-alert');
                if (alert && alert.style.display !== 'none' && alert.textContent && alert.textContent.includes('Failed to fetch')) {
                    if (!btn.disabled && btn.textContent === 'Save Test Result') {
                        transportErrorHandled = true;
                        break;
                    }
                }
            }

            if (!transportErrorHandled) {
                window.fetch = origFetch;
                return { firstOk: false, retryOk: false, error: 'Application did not handle transport failure cleanly' };
            }

            // Clear the alert message for clean retry observation
            alertDiv.style.display = 'none';
            alertDiv.textContent = '';

            // Retry submission through the UNCHANGED form!
            // The user simply clicks Save Test Result again (submits form)
            form.dispatchEvent(new Event('submit', { cancelable: true }));

            // Wait for retry completion
            let retryFinished = false;
            let successMessage = '';
            for (let i = 0; i < 50; i++) {
                await new Promise(r => setTimeout(r, 150));
                const alert = document.getElementById('add-test-alert');
                if (alert && alert.textContent && alert.textContent.includes('successfully logged')) {
                    retryFinished = true;
                    successMessage = alert.textContent;
                    break;
                }
            }

            // Restore window.fetch
            window.fetch = origFetch;

            return {
                firstOk: transportErrorHandled,
                retryOk: retryFinished,
                firstActionId: firstActionId,
                retryActionId: retryActionId,
                sameActionId: (firstActionId !== null && firstActionId === retryActionId),
                message: successMessage
            };
        })()`,
        awaitPromise: true,
        returnByValue: true
    });

    console.log('Lost-response retry result:', JSON.stringify(retryResult.result.value));

    ws.close();
    cleanup();

    console.log(JSON.stringify({
        summary: 'BROWSER_TEST_COMPLETE',
        jsErrorsCount: jsErrors.length,
        zeroSuccess: zeroResult.result.value?.success === true,
        negSuccess: negResult.result.value?.success === true,
        retrySuccess: retryResult.result.value?.retryOk === true,
        sameActionId: retryResult.result.value?.sameActionId === true
    }));
    process.exit(0);
}

main().catch(err => {
    console.error('Fatal in test_browser_form:', err);
    process.exit(1);
});
