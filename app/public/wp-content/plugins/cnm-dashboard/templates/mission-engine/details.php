<?php
/**
 * Template: Daily Mission Details
 */
?>
<div class="cnm-container py-8 max-w-xl mx-auto">
    <!-- Breadcrumbs -->
    <div class="mb-6">
        <a href="<?php echo esc_url(site_url('/missions?student_id=' . $student_id . '&date=' . $date)); ?>" class="text-sm text-gray-400 hover:text-indigo-400 transition">
            ← Back to Daily Checklist
        </a>
    </div>

    <!-- Header Card -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-6">
        <div class="flex items-center space-x-2 mb-3">
            <span class="text-xs px-2 py-0.5 rounded border font-semibold tracking-wider text-indigo-400 bg-indigo-950/40 border-indigo-800/30">
                Slot <?php echo esc_html($mission->missionSlot); ?>
            </span>
            <span class="text-xs px-2 py-0.5 rounded border font-semibold tracking-wider text-gray-400 bg-slate-950 border-slate-850">
                <?php echo esc_html($mission->missionCategory); ?>
            </span>
        </div>
        <h1 class="text-2xl font-bold text-white tracking-tight leading-snug"><?php echo esc_html($mission->missionTitle); ?></h1>
        <p class="text-sm text-gray-400 mt-2"><?php echo esc_html($mission->description); ?></p>
    </div>

    <!-- Status Audit Panel -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl mb-6 shadow-lg">
        <h3 class="text-base font-bold text-white mb-2">Completion Rules</h3>
        <p class="text-sm text-gray-400 mb-4">
            <?php if ($mission->missionCategory === 'HABIT') : ?>
                This habit task is **auto-completed** dynamically when you complete a focus study session or log a morning reflection dump today.
            <?php elseif ($mission->missionCategory === 'REMEDIATION') : ?>
                This weakness remediation task requires an explicit student complete action. Click the **Complete Task** button once you study the target performance gap.
            <?php else : ?>
                This test preparation task requires an explicit student complete action. Click the **Complete Task** button once you attempt or study the upcoming exam goals.
            <?php endif; ?>
        </p>

        <div class="border-t border-slate-800 pt-4 flex items-center justify-between">
            <span class="text-sm text-gray-500">Current Status: <strong class="text-white"><?php echo esc_html($mission->missionStatus); ?></strong></span>
            
            <div class="flex items-center space-x-2">
                <?php if ($mission->missionStatus === 'Pending') : ?>
                    <button onclick="startMissionSlot(<?php echo esc_attr($mission->missionSlot); ?>)" class="text-xs px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold rounded-lg transition">
                        Start Task
                    </button>
                <?php elseif ($mission->missionStatus === 'Started') : ?>
                    <?php if ($mission->missionCategory !== 'HABIT') : ?>
                        <button onclick="completeMissionSlot(<?php echo esc_attr($mission->missionSlot); ?>)" class="text-xs px-4 py-2 bg-green-600 hover:bg-green-500 text-white font-semibold rounded-lg transition">
                            Complete Task
                        </button>
                    <?php else : ?>
                        <span class="text-xs text-gray-500 italic">Waiting for activity completion...</span>
                    <?php endif; ?>
                <?php elseif ($mission->missionStatus === 'Completed') : ?>
                    <span class="text-xs font-semibold text-green-400">✔ Fully Resolved</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function startMissionSlot(slot) {
    const studentId = <?php echo (int) $student_id; ?>;
    const date = '<?php echo esc_js($date); ?>';
    
    fetch(`<?php echo esc_url(site_url('/wp-json/cnm-dashboard/v1/missions/')); ?>${slot}/start?student_id=${studentId}&date=${date}`, {
        method: 'POST',
        headers: {
            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.error) {
            if (window.CNMUI) window.CNMUI.toast(data.error, 'error');
        } else {
            window.location.reload();
        }
    });
}

function completeMissionSlot(slot) {
    const studentId = <?php echo (int) $student_id; ?>;
    const date = '<?php echo esc_js($date); ?>';
    
    fetch(`<?php echo esc_url(site_url('/wp-json/cnm-dashboard/v1/missions/')); ?>${slot}/complete?student_id=${studentId}&date=${date}`, {
        method: 'POST',
        headers: {
            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.error) {
            if (window.CNMUI) window.CNMUI.toast(data.error, 'error');
        } else {
            window.location.reload();
        }
    });
}
</script>
