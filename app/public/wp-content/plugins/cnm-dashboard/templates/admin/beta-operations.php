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
<div class="cnm-beta-admin-wrapper cnm-u-x0acd09">
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-6">
        <div>
            <h1 class="cnm-u-x7f0901 cnm-u-font-bold cnm-u-x29dc4c cnm-u-m-0">🚀 Beta Operations & Analytics</h1>
            <p class="cnm-u-xeefff2 cnm-u-x0f6b1e cnm-u-xbd940d">Closed Beta cohort management, student feedback, and production error diagnostics</p>
        </div>
        <button class="cnm-btn cnm-btn--primary" id="cnmGenerateReportBtn">
            📄 Generate Beta Review Report
        </button>
    </div>

    <!-- Stats Counter Grid -->
    <div class="cnm-u-grid cnm-u-x722e9a cnm-u-gap-4 cnm-u-mb-6">
        <div class="cnm-card cnm-u-x872b66">
            <span class="cnm-label-small">TOTAL STUDENTS</span>
            <div id="statTotalStudents" class="cnm-u-x264028 cnm-u-font-bold cnm-u-x38ae72">--</div>
        </div>
        <div class="cnm-card cnm-u-x872b66">
            <span class="cnm-label-small">FEEDBACK SUBMISSIONS</span>
            <div id="statTotalFeedback" class="cnm-u-x264028 cnm-u-font-bold cnm-u-x1b1142">--</div>
        </div>
        <div class="cnm-card cnm-u-x872b66">
            <span class="cnm-label-small">ERRORS LOGGED</span>
            <div id="statTotalErrors" class="cnm-u-x264028 cnm-u-font-bold cnm-u-xe8f3aa">--</div>
        </div>
        <div class="cnm-card cnm-u-x872b66">
            <span class="cnm-label-small">CLOSED BETA COHORT</span>
            <div class="cnm-u-x264028 cnm-u-font-bold cnm-u-x88160c">Alpha/Beta-1</div>
        </div>
    </div>

    <!-- Two-Column Feed Grid -->
    <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-6">
        <!-- Recent Student Feedback -->
        <div class="cnm-card cnm-u-xf8d354">
            <div class="cnm-card-header cnm-u-x390758">
                <span class="cnm-title-section">💬 Recent Student Feedback</span>
                <span class="cnm-label-small cnm-u-x38ae72">Live Feed</span>
            </div>
            <div id="cnmFeedbackList" class="cnm-u-flex cnm-u-flex-col cnm-u-xa6798b">
                <div class="cnm-text-body cnm-u-xbf4b67">Loading feedback...</div>
            </div>
        </div>

        <!-- Recent Diagnostics & Errors -->
        <div class="cnm-card cnm-u-xf8d354">
            <div class="cnm-card-header cnm-u-x390758">
                <span class="cnm-title-section">⚠️ Error Monitoring Diagnostics</span>
                <span class="cnm-label-small cnm-u-xe8f3aa">System Log</span>
            </div>
            <div id="cnmErrorList" class="cnm-u-flex cnm-u-flex-col cnm-u-xa6798b">
                <div class="cnm-text-body cnm-u-xbf4b67">Loading system diagnostics...</div>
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
                        '<div class="cnm-u-flex cnm-u-justify-between cnm-u-font-bold cnm-u-x29dc4c cnm-u-mb-1">' +
                            '<span>' + escHtml(fb.display_name || 'Student #' + fb.student_id) + '</span>' +
                            '<span class="cnm-u-x38ae72 cnm-u-xcdc34a">' + escHtml(fb.feedback_type) + '</span>' +
                        '</div>' +
                        '<div class="cnm-u-x0f6b1e cnm-u-mb-1">' + escHtml(fb.comment) + '</div>' +
                        '<div class="cnm-u-xbf4b67 cnm-u-xcdc34a">Page: ' + escHtml(fb.page_context) + ' · ' + escHtml(fb.created_at) + '</div>';
                    fbList.appendChild(item);
                });
            } else {
                fbList.innerHTML = '<div class="cnm-text-body cnm-u-xbf4b67">No student feedback submissions yet.</div>';
            }

            // Render Errors
            var errList = document.getElementById('cnmErrorList');
            errList.innerHTML = '';
            if (s.recent_errors && s.recent_errors.length > 0) {
                s.recent_errors.forEach(function(err) {
                    var item = document.createElement('div');
                    item.style.cssText = 'padding:10px; background:var(--sidebar-bg); border:1px solid rgba(239,68,68,0.3); border-radius:6px; font-size:12px;';
                    item.innerHTML =
                        '<div class="cnm-u-flex cnm-u-justify-between cnm-u-font-bold cnm-u-xe8f3aa cnm-u-mb-1">' +
                            '<span>' + escHtml(err.error_type) + '</span>' +
                            '<span class="cnm-u-xbf4b67 cnm-u-xcdc34a">' + escHtml(err.created_at) + '</span>' +
                        '</div>' +
                        '<div class="cnm-u-x0f6b1e">' + escHtml(err.message) + '</div>';
                    errList.appendChild(item);
                });
            } else {
                errList.innerHTML = '<div class="cnm-text-body cnm-u-xbf4b67">Zero system errors logged. Platform is stable.</div>';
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
