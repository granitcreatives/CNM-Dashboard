<?php
/**
 * Admin View: Beta Operations & Administration Dashboard
 *
 * Provides Beta cohort management, student feedback review, system diagnostics error monitoring,
 * and automated Beta Review Report generation.
 */
$betaApiUrl = esc_url(get_rest_url(null, 'cnm-dashboard/v2/admin/beta-stats'));
$betaNonce  = wp_create_nonce('wp_rest');
$activeTab  = 'beta';
include __DIR__ . '/nav-header.php';
?>
<div class="cnm-beta-admin-wrapper" style="padding: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h1 style="font-size: 24px; font-weight: 700; color: var(--text-primary); margin: 0;">🚀 Beta Operations & Analytics</h1>
            <p style="font-size: 13px; color: var(--text-secondary); margin: 4px 0 0 0;">Closed Beta cohort management, student feedback, and production error diagnostics</p>
        </div>
        <button class="cnm-btn cnm-btn--primary" id="cnmGenerateReportBtn">
            📄 Generate Beta Review Report
        </button>
    </div>

    <!-- Stats Counter Grid -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div class="cnm-card" style="padding: 16px;">
            <span class="cnm-label-small">TOTAL STUDENTS</span>
            <div style="font-size: 28px; font-weight: 700; color: var(--primary-gold);" id="statTotalStudents">--</div>
        </div>
        <div class="cnm-card" style="padding: 16px;">
            <span class="cnm-label-small">FEEDBACK SUBMISSIONS</span>
            <div style="font-size: 28px; font-weight: 700; color: #10B981;" id="statTotalFeedback">--</div>
        </div>
        <div class="cnm-card" style="padding: 16px;">
            <span class="cnm-label-small">ERRORS LOGGED</span>
            <div style="font-size: 28px; font-weight: 700; color: #EF4444;" id="statTotalErrors">--</div>
        </div>
        <div class="cnm-card" style="padding: 16px;">
            <span class="cnm-label-small">CLOSED BETA COHORT</span>
            <div style="font-size: 28px; font-weight: 700; color: #8B5CF6;">Alpha/Beta-1</div>
        </div>
    </div>

    <!-- Two-Column Feed Grid -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
        <!-- Recent Student Feedback -->
        <div class="cnm-card" style="padding: 20px;">
            <div class="cnm-card-header" style="margin-bottom: 14px;">
                <span class="cnm-title-section">💬 Recent Student Feedback</span>
                <span class="cnm-label-small" style="color: var(--primary-gold);">Live Feed</span>
            </div>
            <div id="cnmFeedbackList" style="display: flex; flex-direction: column; gap: 10px;">
                <div class="cnm-text-body" style="color: var(--text-muted);">Loading feedback...</div>
            </div>
        </div>

        <!-- Recent Diagnostics & Errors -->
        <div class="cnm-card" style="padding: 20px;">
            <div class="cnm-card-header" style="margin-bottom: 14px;">
                <span class="cnm-title-section">⚠️ Error Monitoring Diagnostics</span>
                <span class="cnm-label-small" style="color: #EF4444;">System Log</span>
            </div>
            <div id="cnmErrorList" style="display: flex; flex-direction: column; gap: 10px;">
                <div class="cnm-text-body" style="color: var(--text-muted);">Loading system diagnostics...</div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var nonce   = <?php echo wp_json_encode($betaNonce); ?>;
    var apiBase = <?php echo wp_json_encode(get_rest_url(null, 'cnm-dashboard/v2')); ?>;

    function loadBetaStats() {
        fetch(apiBase + '/admin/beta-stats', { headers: { 'X-WP-Nonce': nonce } })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (!res.success || !res.summary) return;
            var s = res.summary;
            document.getElementById('statTotalStudents').textContent = s.total_students || '0';
            document.getElementById('statTotalFeedback').textContent = s.total_feedback || '0';
            document.getElementById('statTotalErrors').textContent   = s.total_errors || '0';

            // Render Feedback
            var fbList = document.getElementById('cnmFeedbackList');
            fbList.innerHTML = '';
            if (s.recent_feedback && s.recent_feedback.length > 0) {
                s.recent_feedback.forEach(function(fb) {
                    var item = document.createElement('div');
                    item.style.cssText = 'padding:10px; background:var(--sidebar-bg); border:1px solid var(--border-color); border-radius:6px; font-size:12px;';
                    item.innerHTML =
                        '<div style="display:flex; justify-content:space-between; font-weight:700; color:var(--text-primary); margin-bottom:4px;">' +
                            '<span>' + escHtml(fb.display_name || 'Student #' + fb.student_id) + '</span>' +
                            '<span style="color:var(--primary-gold); font-size:10px;">' + escHtml(fb.feedback_type) + '</span>' +
                        '</div>' +
                        '<div style="color:var(--text-secondary); margin-bottom:4px;">' + escHtml(fb.comment) + '</div>' +
                        '<div style="color:var(--text-muted); font-size:10px;">Page: ' + escHtml(fb.page_context) + ' · ' + escHtml(fb.created_at) + '</div>';
                    fbList.appendChild(item);
                });
            } else {
                fbList.innerHTML = '<div class="cnm-text-body" style="color:var(--text-muted);">No student feedback submissions yet.</div>';
            }

            // Render Errors
            var errList = document.getElementById('cnmErrorList');
            errList.innerHTML = '';
            if (s.recent_errors && s.recent_errors.length > 0) {
                s.recent_errors.forEach(function(err) {
                    var item = document.createElement('div');
                    item.style.cssText = 'padding:10px; background:var(--sidebar-bg); border:1px solid rgba(239,68,68,0.3); border-radius:6px; font-size:12px;';
                    item.innerHTML =
                        '<div style="display:flex; justify-content:space-between; font-weight:700; color:#EF4444; margin-bottom:4px;">' +
                            '<span>' + escHtml(err.error_type) + '</span>' +
                            '<span style="color:var(--text-muted); font-size:10px;">' + escHtml(err.created_at) + '</span>' +
                        '</div>' +
                        '<div style="color:var(--text-secondary);">' + escHtml(err.message) + '</div>';
                    errList.appendChild(item);
                });
            } else {
                errList.innerHTML = '<div class="cnm-text-body" style="color:var(--text-muted);">Zero system errors logged. Platform is stable.</div>';
            }
        })
        .catch(function() {});
    }

    document.getElementById('cnmGenerateReportBtn').addEventListener('click', function() {
        fetch(apiBase + '/admin/generate-report', { headers: { 'X-WP-Nonce': nonce } })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.report) {
                var summary = 'Title: ' + res.report.title + '\nStudents Onboarded: ' + res.report.cohort_count + '\nFeedback Count: ' + res.report.feedback_submissions + '\nErrors Logged: ' + res.report.system_errors_logged;
                if (window.CNMUI) {
                    window.CNMUI.alert(summary, { title: '🚀 Beta Review Report Generated', tone: 'success', okText: 'Close' });
                }
            }
        });
    });

    loadBetaStats();

    function escHtml(str) {
        var d = document.createElement('div');
        d.appendChild(document.createTextNode(String(str)));
        return d.innerHTML;
    }
});
</script>
