/**
 * Parent Mobile OTP Signup & Sign-In Handler (/parent/signup)
 */
(function (root, doc) {
    'use strict';

    doc.addEventListener('DOMContentLoaded', function () {
        var cfg = root.CNM_PARENT_OTP_CFG || {};
        var form = doc.getElementById('cnmParentOtpForm');
        var sendBtn = doc.getElementById('cnmBtnParentSendOtp');
        var verifyWrap = doc.getElementById('cnmParentOtpVerifyWrap');
        var verifyBtn = doc.getElementById('cnmBtnParentVerifyOtp');
        var banner = doc.getElementById('cnmParentOtpBanner');
        var mobileEl = doc.getElementById('cnmParentOtpMobile');
        var otpEl = doc.getElementById('cnmParentOtpCode');
        var nameEl = doc.getElementById('cnmParentOtpName');
        var emailEl = doc.getElementById('cnmParentOtpEmail');

        function showStatus(msg, isErr) {
            if (banner) {
                banner.textContent = String(msg || '');
                banner.classList.add('is-visible');
                banner.style.color = isErr ? 'var(--cnm-status-error)' : 'var(--cnm-status-success)';
            }
            if (root.CNMUI && typeof root.CNMUI.toast === 'function') {
                root.CNMUI.toast(String(msg || ''), isErr ? 'error' : 'success');
            }
        }

        if (sendBtn) {
            sendBtn.addEventListener('click', function () {
                var mobile = mobileEl ? mobileEl.value.trim() : '';
                if (!mobile) {
                    showStatus('Please enter your 10-digit mobile number.', true);
                    return;
                }
                sendBtn.disabled = true;
                fetch(cfg.sendUrl || '', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CNM-OTP-Nonce': cfg.nonce || ''
                    },
                    body: JSON.stringify({ mobile: mobile, nonce: cfg.nonce || '' })
                }).then(function (r) {
                    return r.json().then(function (d) { return { ok: r.ok, data: d }; });
                }).then(function (res) {
                    sendBtn.disabled = false;
                    if (res.ok && res.data && res.data.ok) {
                        showStatus(res.data.message || 'OTP sent!', false);
                        if (verifyWrap) verifyWrap.hidden = false;
                        if (otpEl) otpEl.focus();
                    } else {
                        showStatus((res.data && res.data.message) || 'Could not send OTP.', true);
                    }
                }).catch(function () {
                    sendBtn.disabled = false;
                    showStatus('Network error sending OTP.', true);
                });
            });
        }

        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (verifyBtn) verifyBtn.disabled = true;
                fetch(cfg.verifyUrl || '', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CNM-OTP-Nonce': cfg.nonce || ''
                    },
                    body: JSON.stringify({
                        mobile: mobileEl ? mobileEl.value.trim() : '',
                        otp: otpEl ? otpEl.value.trim() : '',
                        full_name: nameEl ? nameEl.value.trim() : '',
                        email: emailEl ? emailEl.value.trim() : '',
                        nonce: cfg.nonce || ''
                    })
                }).then(function (r) {
                    return r.json().then(function (d) { return { ok: r.ok, data: d }; });
                }).then(function (res) {
                    if (verifyBtn) verifyBtn.disabled = false;
                    if (res.ok && res.data && res.data.ok) {
                        showStatus(res.data.message || 'Signed in!', false);
                        root.location.href = res.data.redirect_url || '/parent';
                    } else {
                        showStatus((res.data && res.data.message) || 'OTP verification failed.', true);
                    }
                }).catch(function () {
                    if (verifyBtn) verifyBtn.disabled = false;
                    showStatus('Network error verifying OTP.', true);
                });
            });
        }
    });
})(window, document);
