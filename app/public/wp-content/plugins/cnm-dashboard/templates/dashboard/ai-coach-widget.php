<?php
/**
 * Component: AI Coach Widget
 * 
 * Renders the primary AI Coach Intelligence Engine card for the Student Dashboard homepage.
 * Provides daily focus recommendation, high-return chapter focus, and 3-step action priorities.
 */
$aiCoachNonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-card cnm-ai-coach-widget" id="aiCoachWidget">
    <!-- Card Header -->
    <div class="cnm-card-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span style="font-size: 20px;">🤖</span>
            <span class="cnm-title-section" style="color: var(--primary-gold);">AI Study Coach</span>
        </div>
        <span class="cnm-label-small" style="background: rgba(245, 158, 11, 0.15); color: var(--primary-gold); font-weight: 700;">
            PROACTIVE INSIGHTS
        </span>
    </div>

    <!-- Loading Shimmer -->
    <div class="cnm-ai-coach-skeleton" id="aiCoachSkeleton">
        <div class="cnm-ai-coach-skeleton-line" style="width: 85%; height: 16px;"></div>
        <div class="cnm-ai-coach-skeleton-line" style="width: 60%; height: 12px; margin-top: 8px;"></div>
    </div>

    <!-- Content Body -->
    <div class="cnm-ai-coach-content" id="aiCoachContent" style="display: none;">
        <!-- Headline Quote -->
        <div class="cnm-ai-coach-headline" id="aiCoachHeadline">
            Loading your daily AI coaching plan...
        </div>

        <!-- Priorities Checklist -->
        <div class="cnm-ai-coach-section">
            <span class="cnm-ai-coach-subtitle">🎯 TODAY'S TOP PRIORITIES</span>
            <div class="cnm-ai-coach-priorities" id="aiCoachPriorities"></div>
        </div>

        <!-- Insights List -->
        <div class="cnm-ai-coach-section" style="margin-top: 14px;">
            <span class="cnm-ai-coach-subtitle">💡 DIAGNOSTIC INSIGHTS</span>
            <div class="cnm-ai-coach-insights" id="aiCoachInsights"></div>
        </div>
    </div>
</div>

<style>
.cnm-ai-coach-widget {
    grid-column: span 2;
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.05) 0%, rgba(20, 20, 20, 0.7) 100%);
    border: 1px solid rgba(245, 158, 11, 0.25) !important;
    position: relative;
    overflow: hidden;
}
.cnm-ai-coach-widget::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: linear-gradient(90deg, transparent, var(--primary-gold), transparent);
}

.cnm-ai-coach-headline {
    font-size: 15px;
    font-weight: 700;
    color: var(--text-primary);
    background: rgba(255, 255, 255, 0.03);
    border-left: 3px solid var(--primary-gold);
    padding: 12px 16px;
    border-radius: 0 8px 8px 0;
    margin: 12px 0 16px;
    line-height: 1.5;
}

.cnm-ai-coach-subtitle {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;
    color: var(--text-muted);
    display: block;
    margin-bottom: 8px;
}

.cnm-ai-coach-priorities {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cnm-ai-priority-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 12px;
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border-color);
    border-radius: 6px;
    font-size: 13px;
    color: var(--text-secondary);
}

.cnm-ai-insight-card {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 14px;
    background: var(--sidebar-bg);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    margin-bottom: 8px;
    gap: 12px;
}
.cnm-ai-insight-card:last-child { margin-bottom: 0; }
.cnm-ai-insight-title {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: 2px;
}
.cnm-ai-insight-desc {
    font-size: 11px;
    color: var(--text-secondary);
    line-height: 1.4;
}

.cnm-ai-coach-skeleton {
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cnm-ai-coach-skeleton-line {
    background: var(--sidebar-bg);
    border-radius: 4px;
    animation: cnm-shimmer 1.5s infinite;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var nonce = <?php echo wp_json_encode($aiCoachNonce); ?>;
    var api   = <?php echo wp_json_encode(get_rest_url(null, 'cnm-dashboard/v2/ai-coach')); ?>;

    fetch(api, { headers: { 'X-WP-Nonce': nonce } })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        document.getElementById('aiCoachSkeleton').style.display = 'none';
        if (!res.success || !res.advice) return;

        var advice = res.advice;
        document.getElementById('aiCoachHeadline').textContent = advice.headline || 'Target your weak topics today to maximize your predicted rank.';

        // Priorities
        var prioritiesEl = document.getElementById('aiCoachPriorities');
        prioritiesEl.innerHTML = '';
        (advice.daily_priorities || []).forEach(function(p, i) {
            var item = document.createElement('div');
            item.className = 'cnm-ai-priority-item';
            item.innerHTML = '<span style="color: var(--primary-gold); font-weight:700;">0' + (i+1) + '</span> ' + escHtml(p);
            prioritiesEl.appendChild(item);
        });

        // Insights
        var insightsEl = document.getElementById('aiCoachInsights');
        insightsEl.innerHTML = '';
        (advice.insights || []).forEach(function(ins) {
            var card = document.createElement('div');
            card.className = 'cnm-ai-insight-card';
            var btnHtml = ins.action_label
                ? '<button class="cnm-btn" style="height:28px; padding:0 10px; font-size:11px; background:var(--primary-gold); color:#000; font-weight:700; border:none; border-radius:4px; cursor:pointer;" onclick="cnmNavigateTo(\'' + escAttr(ins.action_target || 'dashboard') + '\')">' + escHtml(ins.action_label) + '</button>'
                : '';

            card.innerHTML =
                '<div>' +
                    '<div class="cnm-ai-insight-title">' + escHtml(ins.title || '') + '</div>' +
                    '<div class="cnm-ai-insight-desc">' + escHtml(ins.description || '') + '</div>' +
                '</div>' +
                btnHtml;
            insightsEl.appendChild(card);
        });

        document.getElementById('aiCoachContent').style.display = '';
    })
    .catch(function() {
        document.getElementById('aiCoachSkeleton').style.display = 'none';
    });

    function escHtml(str) {
        var d = document.createElement('div');
        d.appendChild(document.createTextNode(String(str)));
        return d.innerHTML;
    }
    function escAttr(str) {
        return String(str).replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
});
</script>
