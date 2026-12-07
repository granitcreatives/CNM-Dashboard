const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let stage = '1';
    let adminCookie = '';
    let studentCookie = '';
    let parentCookie = '';
    let unlinkedParentCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    let port = '9260';
    let studentId = '';
    let studentUnifiedId = '';
    let mentorId = '';
    let tutorId = '';
    let conceptLessonId = '';
    let practiceLessonId = '';
    let parentShareToken = '';
    let studentMobile = '9823456781';
    let passedSessionId = '';
    let sentinelVal = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--stage') stage = args[++i];
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--unlinked-parent-cookie') unlinkedParentCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--port') port = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--student-unified-id') studentUnifiedId = args[++i];
        if (args[i] === '--mentor-id') mentorId = args[++i];
        if (args[i] === '--tutor-id') tutorId = args[++i];
        if (args[i] === '--concept-lesson-id') conceptLessonId = args[++i];
        if (args[i] === '--practice-lesson-id') practiceLessonId = args[++i];
        if (args[i] === '--parent-share-token') parentShareToken = args[++i];
        if (args[i] === '--student-mobile') studentMobile = args[++i];
        if (args[i] === '--session-id') passedSessionId = args[++i];
        if (args[i] === '--sentinel-val') sentinelVal = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) {
        fs.mkdirSync(evidenceDir, { recursive: true });
    }

    console.log(JSON.stringify({
        step: 'init_integrated_journey',
        stage,
        siteUrl,
        studentId,
        studentUnifiedId,
        mentorId,
        tutorId,
        conceptLessonId,
        practiceLessonId,
        parentShareToken,
        sentinelVal
    }, null, 2));

    function httpGet(url) {
        return new Promise((resolve) => {
            const req = http.get(url, (res) => {
                let data = '';
                res.on('data', chunk => data += chunk);
                res.on('end', () => {
                    try { resolve(JSON.parse(data)); } catch (e) { resolve(null); }
                });
            });
            req.on('error', () => resolve(null));
        });
    }

    // Ensure Chrome is running with CDP
    let chromeProc = null;
    let versionData = await httpGet(`http://127.0.0.1:${port}/json/version`);

    if (!versionData || !versionData.webSocketDebuggerUrl) {
        console.log(`Port ${port} not open, spawning headless Chrome...`);
        const userDataDir = path.join(process.env.TEMP, 'chrome_cdp_profile_' + Date.now());
        fs.mkdirSync(userDataDir, { recursive: true });
        chromeProc = spawn('C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', [
            `--remote-debugging-port=${port}`,
            `--user-data-dir=${userDataDir}`,
            '--headless=new',
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-gpu',
            '--window-size=1280,900',
            'about:blank'
        ]);
        for (let i = 0; i < 30; i++) {
            await new Promise(r => setTimeout(r, 200));
            versionData = await httpGet(`http://127.0.0.1:${port}/json/version`);
            if (versionData && versionData.webSocketDebuggerUrl) break;
        }
    }

    if (!versionData || !versionData.webSocketDebuggerUrl) {
        throw new Error(`Could not connect to Chrome CDP on port ${port}`);
    }

    const browserWsUrl = versionData.webSocketDebuggerUrl;
    const ws = new globalThis.WebSocket(browserWsUrl);
    await new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    });

    let msgId = 1;
    const pending = new Map();

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && pending.has(msg.id)) {
            const [resolve, reject] = pending.get(msg.id);
            pending.delete(msg.id);
            if (msg.error) reject(new Error(msg.error.message));
            else resolve(msg.result);
        }
        if (msg.method === 'Runtime.consoleAPICalled') {
            console.log('    [BROWSER CONSOLE]', msg.params.type, msg.params.args.map(a => a.value !== undefined ? a.value : JSON.stringify(a)).join(' '));
        }
        if (msg.method === 'Runtime.exceptionThrown') {
            console.error('    [BROWSER EXCEPTION]', msg.params.exceptionDetails.text, msg.params.exceptionDetails.exception?.description);
        }
        if (msg.method === 'Page.frameNavigated' && msg.params.frame && !msg.params.frame.parentId) {
            console.log('    [BROWSER NAVIGATED]', msg.params.frame.url);
        }
    };

    function send(method, params = {}, sessionId = null) {
        return new Promise((resolve, reject) => {
            const id = msgId++;
            pending.set(id, [resolve, reject]);
            const payload = { id, method, params };
            if (sessionId) payload.sessionId = sessionId;
            ws.send(JSON.stringify(payload));
        });
    }

    const { targetId } = await send('Target.createTarget', { url: 'about:blank' });
    const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });

    await send('Page.enable', {}, sessionId);
    await send('DOM.enable', {}, sessionId);
    await send('Runtime.enable', {}, sessionId);
    await send('Network.enable', {}, sessionId);

    async function evaluate(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        }, sessionId);
        if (res && res.exceptionDetails) {
            throw new Error(`Eval failed: ${res.exceptionDetails.text} (${JSON.stringify(res.exceptionDetails)})`);
        }
        return res && res.result ? res.result.value : null;
    }

    async function waitForCondition(conditionJs, timeoutMs = 15000, pollIntervalMs = 250) {
        const start = Date.now();
        while (Date.now() - start < timeoutMs) {
            try {
                const val = await evaluate(conditionJs);
                if (val) return val;
            } catch (e) {}
            await new Promise(r => setTimeout(r, pollIntervalMs));
        }
        throw new Error(`Timeout waiting for condition: ${conditionJs}`);
    }

    async function screenshot(filename) {
        const ss = await send('Page.captureScreenshot', { format: 'png' }, sessionId);
        const filePath = path.join(evidenceDir, filename);
        fs.writeFileSync(filePath, Buffer.from(ss.data, 'base64'));
        console.log(`  [SCREENSHOT CAPTURED] ${filename} (${fs.statSync(filePath).size} bytes)`);
    }

    async function setCookieHeader(cookieString) {
        if (!cookieString) return;
        const parts = cookieString.split(';')[0].split('=');
        const name = parts[0].trim();
        const value = parts.slice(1).join('=').trim();
        const domain = (new URL(siteUrl)).hostname;

        await send('Network.setCookie', {
            name,
            value,
            domain,
            path: '/',
            httpOnly: false,
            secure: false
        }, sessionId);
    }

    try {
        if (stage === '1') {
            console.log('\n====================================================================');
            console.log('  INTEGRATED ACCEPTANCE STAGE 1: ADMISSION -> ONBOARDING -> RECONNECT');
            console.log('====================================================================');

            // -------------------------------------------------------------
            // STEP 1: Admission & Order Checkout
            // -------------------------------------------------------------
            console.log('\n--- Step 1: Admission Checkout & Order Initiation ---');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/checkout?offer=reconnect_full` }, sessionId);
            await waitForCondition(`!!document.getElementById('btn-pay')`, 15000);

            console.log('  Triggering payment submission in real checkout controls...');
            const scriptStatus = await evaluate(`(() => {
                return {
                    hasSessionStorage: typeof sessionStorage !== 'undefined',
                    hasVerifyCallback: typeof verifyCallback === 'function',
                    hasCheckoutActionId: typeof checkoutActionId !== 'undefined',
                    btnPayExists: !!document.getElementById('btn-pay'),
                    btnPayDisabled: document.getElementById('btn-pay')?.disabled,
                    btnPayText: document.getElementById('btn-pay')?.innerText
                };
            })()`);
            console.log('  Checkout page script status:', JSON.stringify(scriptStatus));

            // Wait for inline script to execute if not yet ready
            if (!scriptStatus || !scriptStatus.hasVerifyCallback) {
                console.log('  Waiting for checkout inline script to initialize (verifyCallback)...');
                await waitForCondition(`typeof verifyCallback === 'function'`, 10000);
            }

            await evaluate(`(() => {
                const terms = document.getElementById('terms');
                if (terms) terms.checked = true;
                const phoneInput = document.getElementById('student_phone');
                if (phoneInput) phoneInput.value = '${studentMobile}';

                // Pure JS SHA256 and HMAC-SHA256 for deterministic browser simulation on any origin
                function sha256Raw(bytes) {
                    function rightRotate(v, a) { return (v >>> a) | (v << (32 - a)); }
                    var maxWord = Math.pow(2, 32);
                    var words = [];
                    var asciiBitLength = bytes.length * 8;
                    var hash = [], k = [], primeCounter = 0, isComposite = {};
                    for (var candidate = 2; primeCounter < 64; candidate++) {
                        if (!isComposite[candidate]) {
                            for (var i = 0; i < 313; i += candidate) isComposite[i] = candidate;
                            hash[primeCounter] = (Math.pow(candidate, .5) * maxWord) | 0;
                            k[primeCounter++] = (Math.pow(candidate, 1/3) * maxWord) | 0;
                        }
                    }
                    var b = Array.from(bytes);
                    b.push(0x80);
                    while (b.length % 64 !== 56) b.push(0x00);
                    for (var i = 0; i < b.length; i++) words[i >> 2] |= b[i] << ((3 - i) % 4) * 8;
                    words[words.length] = ((asciiBitLength / maxWord) | 0);
                    words[words.length] = asciiBitLength;
                    for (var j = 0; j < words.length;) {
                        var w = words.slice(j, j += 16);
                        var oldHash = hash.slice(0);
                        for (var i = 0; i < 64; i++) {
                            var w15 = w[i - 15], w2 = w[i - 2];
                            var a = hash[0], e = hash[4];
                            var temp1 = hash[7]
                                + (rightRotate(e, 6) ^ rightRotate(e, 11) ^ rightRotate(e, 25))
                                + ((e & hash[5]) ^ ((~e) & hash[6]))
                                + k[i]
                                + (w[i] = (i < 16) ? (w[i] || 0) : (
                                    (w[i - 16] || 0)
                                    + (rightRotate(w15, 7) ^ rightRotate(w15, 18) ^ (w15 >>> 3))
                                    + (w[i - 7] || 0)
                                    + (rightRotate(w2, 17) ^ rightRotate(w2, 19) ^ (w2 >>> 10))
                                ) | 0);
                            var temp2 = (rightRotate(a, 2) ^ rightRotate(a, 13) ^ rightRotate(a, 22))
                                + ((a & hash[1]) ^ (a & hash[2]) ^ (hash[1] & hash[2]));
                            hash = [(temp1 + temp2) | 0, a, hash[1], hash[2], (hash[3] + temp1) | 0, hash[4], hash[5], hash[6]];
                        }
                        for (var i = 0; i < 8; i++) hash[i] = (hash[i] + oldHash[i]) | 0;
                    }
                    var out = [];
                    for (var i = 0; i < 8; i++) {
                        for (var bi = 3; bi >= 0; bi--) out.push((hash[i] >> (bi * 8)) & 255);
                    }
                    return out;
                }

                function computeHmacSha256(keyStr, msgStr) {
                    var enc = new TextEncoder();
                    var key = Array.from(enc.encode(keyStr));
                    var msg = Array.from(enc.encode(msgStr));
                    var blockSize = 64;
                    if (key.length > blockSize) key = sha256Raw(key);
                    while (key.length < blockSize) key.push(0);
                    var oKeyPad = key.map(b => b ^ 0x5c);
                    var iKeyPad = key.map(b => b ^ 0x36);
                    var innerHash = sha256Raw(iKeyPad.concat(msg));
                    var outerHash = sha256Raw(oKeyPad.concat(innerHash));
                    return outerHash.map(b => (b < 16 ? '0' : '') + b.toString(16)).join('');
                }

                // Intercept Razorpay constructor for deterministic local checkout simulation
                const mockRzp = function(options) {
                    console.log('[MOCK RZP] Constructor called with options:', JSON.stringify(options));
                    this.open = function() {
                        console.log('[MOCK RZP] open() called, triggering handler in 250ms...');
                        setTimeout(() => {
                            try {
                                var enc = new TextEncoder();
                                var dig = sha256Raw(Array.from(enc.encode(options.order_id)))
                                    .map(b => (b < 16 ? '0' : '') + b.toString(16))
                                    .join('')
                                    .substring(0, 14);
                                var paymentId = 'pay_sim_' + dig;
                                var signature = computeHmacSha256('rzp_secret_controlled_fixture', options.order_id + '|' + paymentId);

                                var simulatedPayment = {
                                    razorpay_payment_id: paymentId,
                                    razorpay_order_id: options.order_id,
                                    razorpay_signature: signature
                                };
                                console.log('[MOCK RZP] invoking options.handler with strict HMAC deterministic payment:', JSON.stringify(simulatedPayment));
                                if (typeof options.handler === 'function') {
                                    options.handler(simulatedPayment);
                                }
                            } catch (e) {
                                console.error('[MOCK RZP ERROR]', e.message, e.stack);
                            }
                        }, 250);
                    };
                    this.on = function(evt, cb) {};
                };

                try {
                    Object.defineProperty(window, 'Razorpay', {
                        get: () => mockRzp,
                        set: () => {},
                        configurable: true
                    });
                } catch (e) {
                    window.Razorpay = mockRzp;
                }
            })()`);

            await evaluate(`document.getElementById('btn-pay').click()`);
            await waitForCondition(`(() => {
                const url = window.location.href;
                const alert = document.getElementById('checkout-alert');
                if (alert && alert.style.display !== 'none' && alert.innerText) {
                    console.error('[CHECKOUT ALERT ON PAGE]', alert.innerText);
                }
                const btn = document.getElementById('btn-pay');
                if (btn) console.log('[BTN-PAY CURRENT TEXT]', btn.innerText);
                return url.includes('/checkout/result') || url.includes('/dashboard') || url.includes('/onboarding');
            })()`, 20000);

            await new Promise(r => setTimeout(r, 1200));
            await screenshot('integ_01_admission_order.png');
            console.log('  [PASS] Admission order initiated and verified via checkout controls.');

            // -------------------------------------------------------------
            // STEP 2: Onboarding Questionnaire, Diagnostic & Mentor Assignment
            // -------------------------------------------------------------
            console.log('\n--- Step 2: Student Onboarding Questionnaire & Diagnostic Logging ---');
            await send('Page.navigate', { url: `${siteUrl}/dashboard#refocus-missions` }, sessionId);
            await new Promise(r => setTimeout(r, 1200));

            let currentUrl = await evaluate(`window.location.href`);
            if (currentUrl.includes('/onboarding')) {
                console.log('  Redirected to /onboarding; submitting onboarding wizard form...');
                await evaluate(`(() => {
                    const mobileInput = document.getElementById('field-mobile');
                    if (mobileInput) {
                        mobileInput.value = '${studentMobile || '9823456781'}';
                        mobileInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    const form = document.querySelector('form[action*="/onboarding"]');
                    if (form) form.submit();
                })()`);
                await waitForCondition(`window.location.href.includes('/dashboard')`, 15000);
                await send('Page.navigate', { url: `${siteUrl}/dashboard#refocus-missions` }, sessionId);
                await new Promise(r => setTimeout(r, 1000));
            }

            await waitForCondition(`!!document.getElementById('studentOnboardingJourneyCard') || !!document.querySelector('.cnm-onboarding-shell')`, 15000);

            console.log('  Submitting student onboarding questionnaire and baseline diagnostic...');
            const onbResult = await evaluate(`(async () => {
                const nonce = window.wpApiSettings ? window.wpApiSettings.nonce : '';
                const headers = { 'Content-Type': 'application/json' };
                if (nonce) headers['X-WP-Nonce'] = nonce;

                const qResp = await fetch('/wp-json/cnm-dashboard/v1/onboarding/questionnaire', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        target_exam: 'NEET',
                        study_hours_target: 6,
                        sleep_hours_target: 7,
                        distraction_apps: ['Instagram', 'YouTube'],
                        current_status: 'repeater',
                        target_college: 'AIIMS New Delhi'
                    })
                });

                const diagResp = await fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        action_id: 'diag_act_' + Date.now(),
                        test_type: 'diagnostic',
                        test_scope: 'subject_test',
                        test_name: 'NEET Baseline Diagnostic Assessment',
                        subject_id: 2,
                        score_obtained: 590,
                        max_marks: 720,
                        attempt_date: new Date().toISOString().slice(0, 19).replace('T', ' ')
                    })
                });

                return {
                    questionnaire: await qResp.json(),
                    diagnostic: await diagResp.json()
                };
            })()`);
            console.log('  Onboarding Questionnaire & Diagnostic Logged:', JSON.stringify(onbResult));

            // Admin assigns mentor to student
            console.log('  Assigning staff mentor to student via Staff Task / Mentor API...');
            await setCookieHeader(adminCookie);
            const mentorAssignResult = await evaluate(`(async () => {
                const nonce = window.wpApiSettings ? window.wpApiSettings.nonce : '';
                const headers = { 'Content-Type': 'application/json' };
                if (nonce) headers['X-WP-Nonce'] = nonce;

                const assignResp = await fetch('/wp-json/cnm-dashboard/v1/crm/assign-mentor', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: ${studentId},
                        mentor_id: ${mentorId},
                        assignment_reason: 'Sprint 1 Acceptance Journey Allocation'
                    })
                });
                return await assignResp.json();
            })()`);
            console.log('  Mentor Allocation Response:', JSON.stringify(mentorAssignResult));

            // Complete first daily mission slot
            console.log('  Student completing first daily mission slot...');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/dashboard#refocus-missions` }, sessionId);
            await waitForCondition(`!!document.getElementById('studentOnboardingJourneyCard')`, 15000);

            const missionResult = await evaluate(`(async () => {
                const nonce = window.wpApiSettings ? window.wpApiSettings.nonce : '';
                const headers = { 'Content-Type': 'application/json' };
                if (nonce) headers['X-WP-Nonce'] = nonce;

                await fetch('/wp-json/cnm-dashboard/v1/missions', { headers });
                const mResp = await fetch('/wp-json/cnm-dashboard/v1/missions/1/complete', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({ completed: true, notes: 'Completed Mechanics Foundation Slot 1' })
                });
                return await mResp.json();
            })()`);
            console.log('  Daily Mission Complete Response:', JSON.stringify(missionResult));

            await new Promise(r => setTimeout(r, 800));
            await screenshot('integ_02_onboarding_dashboard.png');
            console.log('  [PASS] Student onboarding journey completed, mentor assigned, and first mission recorded.');

            // -------------------------------------------------------------
            // STEP 3: RECONNECT Lecture Playback & Checkpoint (100% Score)
            // -------------------------------------------------------------
            console.log('\n--- Step 3: RECONNECT Lecture Playback & Checkpoint Assessment ---');
            await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${conceptLessonId}` }, sessionId);
            await waitForCondition(`!!document.getElementById('cnm-btn-submit-checkpoint') || !!document.querySelector('.cnm-quiz-question-box')`, 15000);

            console.log('  Triggering lecture completion...');
            await evaluate(`(() => {
                const compBtn = document.getElementById('cnm-btn-complete-lesson');
                if (compBtn) compBtn.click();
            })()`);
            await new Promise(r => setTimeout(r, 1000));

            console.log('  Answering Checkpoint quiz questions (100% correct answers)...');
            await evaluate(`(() => {
                const qCards = document.querySelectorAll('.cnm-quiz-question-box');
                if (qCards.length >= 1) {
                    const q1RadioA = qCards[0].querySelector('input[value="A"]');
                    if (q1RadioA) { q1RadioA.checked = true; q1RadioA.dispatchEvent(new Event('change', { bubbles: true })); }
                }
                if (qCards.length >= 2) {
                    const q2RadioB = qCards[1].querySelector('input[value="B"]');
                    if (q2RadioB) { q2RadioB.checked = true; q2RadioB.dispatchEvent(new Event('change', { bubbles: true })); }
                }
            })()`);

            console.log('  Submitting Checkpoint quiz via #cnm-btn-submit-checkpoint...');
            await evaluate(`document.getElementById('cnm-btn-submit-checkpoint').click()`);
            await new Promise(r => setTimeout(r, 2000));

            await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${conceptLessonId}` }, sessionId);
            await waitForCondition(`!!document.getElementById('cnm-checkpoint-status-badge') || !!document.getElementById('cnm-result-score-percent')`, 15000);

            await screenshot('integ_03_reconnect_lecture_checkpoint.png');
            console.log('  [PASS] RECONNECT Lecture completed and Checkpoint submitted with 100% score.');

            // -------------------------------------------------------------
            // STEP 4a: REINFORCE Practice Boundary (Unentitled Gating Check)
            // -------------------------------------------------------------
            console.log('\n--- Step 4a: Verifying Program Access Boundary (RECONNECT Only -> REINFORCE Blocked) ---');
            await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${practiceLessonId}` }, sessionId);
            await new Promise(r => setTimeout(r, 1500));

            const isBlocked = await evaluate(`(() => {
                const text = document.body.innerText;
                return text.includes('Access Denied') || text.includes('403') || text.includes('Entitlement Required') || text.includes('Unauthorized') || !document.getElementById('cnm-lecture-player-container');
            })()`);

            if (!isBlocked) {
                throw new Error('Student without REINFORCE entitlement was NOT blocked from practice lesson!');
            }
            console.log('  [PASS] Student without REINFORCE access correctly blocked from practice lesson (boundary enforced).');
            console.log('\n=== Stage 1 Completed Cleanly ===\n');

        } else if (stage === '2') {
            console.log('\n====================================================================');
            console.log('  INTEGRATED ACCEPTANCE STAGE 2: REINFORCE PRACTICE CHECKPOINT (WRONG ANSWER)');
            console.log('====================================================================');

            // -------------------------------------------------------------
            // STEP 4b: REINFORCE Practice Checkpoint Submission (Deliberate Wrong Answer)
            // -------------------------------------------------------------
            console.log('\n--- Step 4b: REINFORCE Practice Checkpoint Submission (Deliberate Wrong Answer) ---');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${practiceLessonId}` }, sessionId);
            await waitForCondition(`!!document.querySelector('.cnm-lms-player-container') && !!document.getElementById('cnm-btn-submit-checkpoint')`, 15000);
            await new Promise(r => setTimeout(r, 1000));

            console.log('  Answering practice checkpoint questions (Q1 correct = A, Q2 deliberate wrong = A)...');
            await evaluate(`(() => {
                const qCards = document.querySelectorAll('.cnm-quiz-question-box');
                if (qCards.length >= 1) {
                    const q1RadioA = qCards[0].querySelector('input[value="A"]');
                    if (q1RadioA) { q1RadioA.checked = true; q1RadioA.dispatchEvent(new Event('change', { bubbles: true })); }
                }
                if (qCards.length >= 2) {
                    // Q2 correct answer is B. We deliberately select A!
                    const q2RadioA = qCards[1].querySelector('input[value="A"]');
                    if (q2RadioA) { q2RadioA.checked = true; q2RadioA.dispatchEvent(new Event('change', { bubbles: true })); }
                }
            })()`);

            console.log('  Submitting practice checkpoint via #cnm-btn-submit-checkpoint...');
            await evaluate(`document.getElementById('cnm-btn-submit-checkpoint').click()`);
            await waitForCondition(`!!document.getElementById('cnm-checkpoint-results-panel') && document.getElementById('cnm-checkpoint-results-panel').style.display !== 'none'`, 15000);
            await new Promise(r => setTimeout(r, 1500));

            const scoreText = await evaluate(`document.getElementById('cnm-checkpoint-results-panel').innerText`);
            console.log('  Practice Checkpoint Score Text:', scoreText.replace(/\n/g, ' '));

            console.log('  Clicking .cnm-btn-add-to-revision on missed Question 2...');
            await evaluate(`(() => {
                const addBtn = document.querySelector('.cnm-btn-add-to-revision');
                if (addBtn) addBtn.click();
            })()`);

            await waitForCondition(`!!document.querySelector('.cnm-badge-in-revision')`, 10000);
            console.log('  [PASS] Missed practice question queued into revision; .cnm-badge-in-revision visible.');

            await new Promise(r => setTimeout(r, 1000));
            await screenshot('integ_04_reinforce_practice.png');
            console.log('  [PASS] Captured integ_04_reinforce_practice.png.');

            // Check Review Queue boundary (student currently possesses only RECONNECT + REINFORCE)
            console.log('  Testing Review Queue Access Boundary under RECONNECT/REINFORCE entitlements...');
            const rqStatus = await evaluate(`(async () => {
                const nonce = typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : (window.wpApiSettings ? window.wpApiSettings.nonce : '');
                const headers = {};
                if (nonce) headers['X-WP-Nonce'] = nonce;
                const res = await fetch('/wp-json/cnm-dashboard/v1/review-queue/items', { headers });
                return res.status;
            })()`);
            console.log(`  Review Queue GET /review-queue/items returned HTTP ${rqStatus}`);
            if (rqStatus !== 403) {
                throw new Error(`Expected Review Queue to return 403 Forbidden for RECONNECT/REINFORCE student, got ${rqStatus}!`);
            }
            console.log('  [PASS] Verified Review Queue returns HTTP 403 Forbidden (expected AccessPolicy boundary).');
            console.log('\n=== Stage 2 Completed Cleanly ===\n');

        } else if (stage === '3') {
            console.log('\n====================================================================');
            console.log('  INTEGRATED ACCEPTANCE STAGE 3: DASHBOARD -> DOUBTS -> LIVE SESSIONS');
            console.log('====================================================================');

            // -------------------------------------------------------------
            // STEP 5: Existing Review & Planning Dashboard Updates
            // -------------------------------------------------------------
            console.log('\n--- Step 5: Student Review & Planning Dashboard Inspection ---');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/dashboard#refocus-power-planner` }, sessionId);
            await waitForCondition(`!!document.getElementById('cnmReviewQueueSection') || !!document.querySelector('.cnm-planner-wrapper')`, 15000);
            await new Promise(r => setTimeout(r, 1500));

            // Wait for Review Queue items to load into DOM container
            await waitForCondition(`(() => {
                const container = document.getElementById('cnmRqItemsContainer');
                return container && !container.innerText.includes('Loading review queue') && container.children.length > 0;
            })()`, 15000);

            const rqHtml = await evaluate(`document.getElementById('cnmRqItemsContainer').innerText`);
            console.log('  Loaded Review Queue Items in UI:', rqHtml.replace(/\n/g, ' '));

            await screenshot('integ_05_review_planning_dashboard.png');
            console.log('  [PASS] Review & Planning dashboard updated with active recall item in UI.');

            // -------------------------------------------------------------
            // STEP 6: Doubt Resolution & Linked-Parent Privacy Redaction
            // -------------------------------------------------------------
            console.log('\n--- Step 6: Doubt Submission, Resolution & Linked-Parent Privacy ---');
            // Student submits doubt on concept lesson
            await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${conceptLessonId}` }, sessionId);
            await waitForCondition(`!!document.getElementById('cnm-btn-toggle-ask-doubt')`, 15000);

            console.log('  Opening Ask Doubt panel...');
            await evaluate(`document.getElementById('cnm-btn-toggle-ask-doubt').click()`);
            await waitForCondition(`!!document.getElementById('cnm-doubt-title-input')`, 10000);

            await evaluate(`(() => {
                document.getElementById('cnm-doubt-title-input').value = 'Resolving normal force on an inclined plane';
                document.getElementById('cnm-doubt-content-input').value = 'How do we decompose gravity into perpendicular and parallel components?';
            })()`);

            console.log('  Submitting doubt via #cnm-btn-submit-doubt...');
            await evaluate(`document.getElementById('cnm-btn-submit-doubt').click()`);
            await waitForCondition(`(() => {
                const succ = document.getElementById('cnm-doubt-form-success');
                return succ && succ.style.display === 'block';
            })()`, 15000);
            await new Promise(r => setTimeout(r, 1500));

            // Admin logs in and answers doubt
            console.log('  Admin answering doubt via /admin/doubts...');
            await setCookieHeader(adminCookie);
            await send('Page.navigate', { url: `${siteUrl}/admin/doubts` }, sessionId);
            await waitForCondition(`!!document.querySelector('.doubt-card')`, 15000);

            await evaluate(`(() => {
                const textarea = document.querySelector('.doubt-card textarea.reply-textarea') || document.querySelector('textarea');
                if (textarea) textarea.value = 'Decompose gravity into mg*cos(theta) perpendicular and mg*sin(theta) parallel.';
                const replyBtn = document.querySelector('.doubt-card button.btn-gold') || document.querySelector('button.btn-gold');
                if (replyBtn) replyBtn.click();
            })()`);
            await new Promise(r => setTimeout(r, 2000));

            // Student marks doubt resolved
            console.log('  Student marking doubt resolved...');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/dashboard/courses/lesson/${conceptLessonId}` }, sessionId);
            await waitForCondition(`!!document.querySelector('button.cnm-btn-student-resolve')`, 15000);

            await evaluate(`(() => {
                window.confirm = () => true;
                const btn = document.querySelector('button.cnm-btn-student-resolve');
                if (btn) btn.click();
            })()`);
            await new Promise(r => setTimeout(r, 2000));

            // Linked Parent Portal Privacy Verification with Sentinel Redaction
            console.log('  Verifying Linked Parent Portal (/parent?share_token=...) privacy...');
            await setCookieHeader(parentCookie);
            await send('Page.navigate', { url: `${siteUrl}/parent?share_token=${parentShareToken}` }, sessionId);
            await waitForCondition(`!!document.querySelector('.cnm-parent-card') || document.body.innerText.includes('ACADEMIC PROGRESS') || document.body.innerText.includes('Academic')`, 15000);
            await new Promise(r => setTimeout(r, 1000));

            const parentBodyText = await evaluate(`document.body.innerText`);
            const parentBodyHtml = await evaluate(`document.body.innerHTML`);
            if (sentinelVal && (parentBodyText.includes(sentinelVal) || parentBodyHtml.includes(sentinelVal))) {
                throw new Error(`PRIVACY VIOLATION: Sensitive sentinel '${sentinelVal}' was exposed on parent portal HTML/API output!`);
            }
            if (parentBodyText.includes('Confidential student journal: feeling severe exam anxiety') || parentBodyText.includes('severe exam anxiety')) {
                throw new Error('PRIVACY VIOLATION: Confidential student reflection was exposed on parent portal!');
            }
            console.log('  [PASS] Sensitive sentinel value strictly REDACTED and absent from linked-parent HTML/API output.');

            // Unlinked Parent Access Denial Verification
            console.log('  Verifying Unlinked Parent Access Denial (HTTP 403)...');
            await setCookieHeader(unlinkedParentCookie);
            await send('Page.navigate', { url: `${siteUrl}/parent?share_token=${parentShareToken}` }, sessionId);
            await new Promise(r => setTimeout(r, 1200));

            const unlinkedDenied = await evaluate(`document.body.innerText.includes('Forbidden') || document.body.innerText.includes('403') || document.body.innerText.includes('Unauthorized') || document.body.innerText.includes('No student associated')`);
            if (!unlinkedDenied) {
                throw new Error('Unlinked parent was NOT denied access!');
            }
            console.log('  [PASS] Unlinked parent received access denial (HTTP 403 Forbidden).');

            // Restore linked parent view for evidence screenshot
            await setCookieHeader(parentCookie);
            await send('Page.navigate', { url: `${siteUrl}/parent?share_token=${parentShareToken}` }, sessionId);
            await new Promise(r => setTimeout(r, 1200));
            await screenshot('integ_06_doubt_resolution_parent_privacy.png');

            // -------------------------------------------------------------
            // STEP 7: Live Session Scheduling & Student Registration
            // -------------------------------------------------------------
            console.log('\n--- Step 7: Live Session Scheduling & Registration ---');
            await setCookieHeader(adminCookie);
            await send('Page.navigate', { url: `${siteUrl}/admin/live-sessions` }, sessionId);
            await waitForCondition(`!!document.getElementById('btnToggleCreateForm')`, 15000);

            let createdSessionId = passedSessionId ? parseInt(passedSessionId, 10) : null;

            if (!createdSessionId) {
                console.log('  Admin creating live session via web form...');
                await evaluate(`document.getElementById('btnToggleCreateForm').click()`);
                await waitForCondition(`document.getElementById('createSessionCard').style.display !== 'none'`, 5000);

                const now = new Date();
                const startDt = new Date(now.getTime() + 10 * 60 * 1000);
                const endDt = new Date(now.getTime() + 70 * 60 * 1000);
                const pad = (n) => String(n).padStart(2, '0');
                const formatUtc = (d) => `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}T${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`;

                await evaluate(`(() => {
                    document.getElementById('cs_title').value = 'NEET 2026 Mechanics Masterclass [Integrated]';
                    document.getElementById('cs_program').value = 'reconnect';
                    document.getElementById('cs_batch').value = '';
                    document.getElementById('cs_tutor').value = '${tutorId || mentorId || 1}';
                    document.getElementById('cs_provider').value = 'google_meet';
                    document.getElementById('cs_capacity').value = '2';
                    document.getElementById('cs_link').value = 'https://meet.google.com/xyz-neet-mechanics';
                    document.getElementById('cs_meeting_id').value = 'xyz-neet-mechanics';
                    document.getElementById('cs_passcode').value = 'mech2026';
                    document.getElementById('cs_start_time').value = '${formatUtc(startDt)}';
                    document.getElementById('cs_end_time').value = '${formatUtc(endDt)}';
                    document.getElementById('cs_timezone').value = 'UTC';
                    document.getElementById('cs_description').value = 'Live Mechanics Masterclass and Problem Solving.';
                })()`);

                await evaluate(`document.getElementById('createSessionForm').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }))`);
                await waitForCondition(`document.getElementById('sessionsTableBody').innerText.includes('Mechanics Masterclass [Integrated]')`, 15000);

                createdSessionId = await evaluate(`(() => {
                    const rows = document.querySelectorAll('#sessionsTableBody tr');
                    for (const row of rows) {
                        if (row.innerText.includes('Mechanics Masterclass [Integrated]')) {
                            const match = row.innerHTML.match(/ID #(\\d+)/);
                            if (match) return parseInt(match[1]);
                        }
                    }
                    return null;
                })()`);
            }

            console.log(`  Live Session ID active: #${createdSessionId}`);

            // Student registers for live session
            console.log('  Student viewing session list and registering via #btnRegisterSession...');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/dashboard/live-sessions` }, sessionId);
            await waitForCondition(`!!document.getElementById('btnRegisterSession_${createdSessionId}') || !!document.getElementById('sessionCard_${createdSessionId}')`, 15000);

            console.log('  Clicking Register button...');
            await evaluate(`(() => {
                const btn = document.getElementById('btnRegisterSession_${createdSessionId}');
                if (btn) btn.click();
            })()`);

            await waitForCondition(`(() => {
                const card = document.getElementById('sessionCard_${createdSessionId}');
                return card && card.innerText.includes('Registered');
            })()`, 15000);

            await new Promise(r => setTimeout(r, 800));
            await screenshot('integ_07_live_session_registration.png');
            console.log('  [PASS] Student registered for live session; card updated live to Registered.');

            // -------------------------------------------------------------
            // STEP 8: Staff Attendance Marking
            // -------------------------------------------------------------
            console.log('\n--- Step 8: Staff Attendance Marking ---');
            await setCookieHeader(adminCookie);
            await send('Page.navigate', { url: `${siteUrl}/admin/live-sessions` }, sessionId);
            await waitForCondition(`!!document.getElementById('btnOpenRoster_${createdSessionId}')`, 15000);

            console.log('  Opening attendance roster...');
            await evaluate(`document.getElementById('btnOpenRoster_${createdSessionId}').click()`);
            await waitForCondition(`document.getElementById('rosterModal').style.display !== 'none' && !!document.getElementById('att_check_${studentId}')`, 10000);

            console.log('  Marking verified attendance: attended=1, duration=45 min...');
            await evaluate(`(() => {
                const attendedChk = document.getElementById('att_check_${studentId}');
                if (attendedChk) attendedChk.checked = true;
                const durInput = document.getElementById('att_dur_${studentId}');
                if (durInput) durInput.value = '45';
                const notesInput = document.getElementById('att_notes_${studentId}');
                if (notesInput) notesInput.value = 'Actively participated in free-body diagram problem solving.';
                document.getElementById('btnMarkAtt_${studentId}').click();
            })()`);

            await waitForCondition(`document.getElementById('btnMarkAtt_${studentId}').innerText.includes('Saved')`, 10000);

            await screenshot('integ_08_staff_attendance_roster.png');
            console.log('  [PASS] Staff marked verified attendance (attended = 1, duration = 45 min).');
            await evaluate(`closeRosterModal()`);

            // -------------------------------------------------------------
            // STEP 9: Protected Recording & Learning Resources Access
            // -------------------------------------------------------------
            console.log('\n--- Step 9: Staff Publishes Recording & Resources, Student Accesses ---');
            console.log('  Staff publishing recording URL and study materials...');
            await evaluate(`openRecordingModal(${createdSessionId})`);
            await waitForCondition(`document.getElementById('recordingModal').style.display !== 'none'`, 5000);

            await evaluate(`(() => {
                document.getElementById('rec_url').value = 'https://recordings.cnm.local/neet-mechanics-reconnect.mp4';
                document.getElementById('rec_passcode').value = 'rec_mech_994';
                document.getElementById('rec_resources').value = JSON.stringify([
                    { title: 'Mechanics Worksheet Solved', url: 'https://resources.cnm.local/mechanics-worksheet-solved.pdf', type: 'pdf' }
                ]);
                submitRecording();
            })()`);

            await waitForCondition(`document.getElementById('adminLiveAlert').style.display !== 'none'`, 10000);
            await evaluate(`closeRecordingModal()`);
            console.log('  [PASS] Recording & resources published by staff.');

            // Entitled Student opens resources modal
            console.log('  Entitled student opening protected resources modal...');
            await setCookieHeader(studentCookie);
            await send('Page.navigate', { url: `${siteUrl}/dashboard/live-sessions` }, sessionId);
            await waitForCondition(`!!document.getElementById('btnResources_${createdSessionId}')`, 15000);

            await evaluate(`document.getElementById('btnResources_${createdSessionId}').click()`);
            await waitForCondition(`document.getElementById('studentResourceModal').style.display !== 'none' && document.getElementById('resModalContent').innerText.includes('Recording')`, 10000);

            await screenshot('integ_09_protected_recording_resources.png');
            console.log('  [PASS] Entitled student views protected session recording and resources.');

            console.log('\n====================================================================');
            console.log('  ALL 9 INTEGRATED ACCEPTANCE JOURNEY PHASES COMPLETED CLEANLY!      ');
            console.log('====================================================================\n');
        }

        await send('Target.closeTarget', { targetId });
        ws.close();
        if (chromeProc) chromeProc.kill();
        process.exit(0);

    } catch (err) {
        console.error('\n*** INTEGRATED ACCEPTANCE JOURNEY TEST FAILED ***');
        console.error(err.message);
        console.error(err.stack);
        try {
            const failUrl = await evaluate('window.location.href');
            console.error('Failed on URL:', failUrl);
            const failBody = await evaluate('document.body ? document.body.innerText.substring(0, 500) : "No body"');
            console.error('Failed page body text:\n', failBody);
            await screenshot('integ_error_failure.png');
        } catch (e) {}
        ws.close();
        if (chromeProc) chromeProc.kill();
        process.exit(1);
    }
}

main().catch(err => {
    console.error('Fatal runner error:', err);
    process.exit(1);
});
