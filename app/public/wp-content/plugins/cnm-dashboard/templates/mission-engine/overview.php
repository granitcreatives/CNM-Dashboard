<?php
/**
 * Template: Daily Checklist Overview
 */
?>
<div class="cnm-container py-8 max-w-2xl mx-auto">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-white tracking-tight">Daily Missions</h1>
            <p class="text-gray-400 mt-1">Focus on exactly three high-priority actions generated for today.</p>
        </div>
        <span class="text-xs text-gray-500 bg-slate-800 px-3 py-1.5 rounded-full border border-slate-700">
            Target Date: <?php echo esc_html($date); ?>
        </span>
    </div>

    <!-- Completion Celebration Banner -->
    <?php
    $completedSet1Count = 0;
    $hasSet2 = false;
    $completedSet2Count = 0;
    foreach ($missions as $m) {
        $slot = (int)$m->missionSlot;
        if ($slot >= 1 && $slot <= 3) {
            if ($m->isCompleted) {
                $completedSet1Count++;
            }
        } elseif ($slot >= 4 && $slot <= 6) {
            $hasSet2 = true;
            if ($m->isCompleted) {
                $completedSet2Count++;
            }
        }
    }
    $set1Complete = ($completedSet1Count === 3);
    $set2Complete = ($hasSet2 && $completedSet2Count === 3);
    ?>

    <?php if ($set1Complete && !$hasSet2) : ?>
        <div class="p-6 bg-gradient-to-r from-emerald-950/40 to-indigo-950/20 border border-emerald-500/30 rounded-xl text-center mb-8 shadow-lg flex flex-col items-center justify-center gap-3">
            <span style="font-size: 36px; display: block; filter: drop-shadow(0 0 8px rgba(16,185,129,0.3));">🎉</span>
            <h3 class="text-lg font-extrabold text-white">Mission Set Complete!</h3>
            <p class="text-sm text-gray-300 max-w-md leading-relaxed">Awesome! You have completed today's first set of daily missions. Challenge yourself with a bonus set!</p>
            <button onclick="generateBonusSet()" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-lg transition shadow-md">
                Generate Bonus Set
            </button>
        </div>
    <?php elseif ($set2Complete) : ?>
        <div class="p-6 bg-gradient-to-r from-emerald-950/40 to-indigo-950/20 border border-emerald-500/30 rounded-xl text-center mb-8 shadow-lg flex flex-col items-center justify-center gap-2">
            <span style="font-size: 36px; display: block; filter: drop-shadow(0 0 8px rgba(16,185,129,0.3));">🏆</span>
            <h3 class="text-lg font-extrabold text-white">All Daily Objectives Fulfilled!</h3>
            <p class="text-sm text-gray-300 max-w-md leading-relaxed">Fantastic work! You have checked off both mission sets. Your streak is secure and telemetry has rolled over.</p>
        </div>
    <?php elseif ((int)$progress === 100 && !$hasSet2) : ?>
        <div class="p-6 bg-gradient-to-r from-emerald-950/40 to-indigo-950/20 border border-emerald-500/30 rounded-xl text-center mb-8 shadow-lg flex flex-col items-center justify-center gap-2">
            <span style="font-size: 36px; display: block; filter: drop-shadow(0 0 8px rgba(16,185,129,0.3));">🏆</span>
            <h3 class="text-lg font-extrabold text-white">All Daily Objectives Fulfilled!</h3>
            <p class="text-sm text-gray-300 max-w-md leading-relaxed">Fantastic work! You have checked off all daily missions. Your streak is secure and telemetry has rolled over.</p>
        </div>
    <?php endif; ?>

    <!-- Progress Bar -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg mb-8">
        <div class="flex justify-between items-center mb-2.5">
            <span class="text-sm font-semibold text-gray-400">Daily Completion Progress</span>
            <span class="text-sm font-bold text-white"><?php echo esc_html($progress); ?>%</span>
        </div>
        <div class="w-full bg-slate-850 h-3 rounded-full overflow-hidden border border-slate-800">
            <div class="bg-indigo-500 h-3 rounded-full transition-all duration-500" style="width: <?php echo esc_attr($progress); ?>%;"></div>
        </div>
    </div>

    <!-- Missions Checklist -->
    <div class="space-y-4">
        <?php foreach ($missions as $m) : ?>
            <?php 
            // Determine category color scheme
            $catColor = 'text-blue-400 bg-blue-950/40 border-blue-800/30';
            if ($m->missionCategory === 'REMEDIATION') {
                $catColor = 'text-red-400 bg-red-950/40 border-red-800/30';
            } elseif ($m->missionCategory === 'PREPARATION') {
                $catColor = 'text-yellow-400 bg-yellow-950/40 border-yellow-800/30';
            }

            // Determine status style
            $statusBg = 'bg-slate-950 text-gray-400 border-slate-850';
            if ($m->missionStatus === 'Started') {
                $statusBg = 'bg-indigo-950/30 text-indigo-400 border-indigo-800/40';
            } elseif ($m->missionStatus === 'Completed') {
                $statusBg = 'bg-green-950/40 text-green-400 border-green-800/40';
            }
            ?>
            <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-lg hover:border-slate-700/60 transition duration-150">
                <div class="flex-1">
                    <div class="flex items-center space-x-2 mb-2">
                        <span class="text-[10px] px-2 py-0.5 rounded border font-semibold tracking-wider <?php echo esc_attr($catColor); ?>">
                            <?php echo esc_html($m->missionCategory); ?>
                        </span>
                        <span class="text-[10px] px-2 py-0.5 rounded border font-medium <?php echo esc_attr($statusBg); ?>">
                            <?php echo esc_html($m->missionStatus); ?>
                        </span>
                    </div>
                    <h3 class="text-lg font-bold text-white leading-snug">
                        <a href="<?php echo esc_url(site_url('/missions/' . $m->missionSlot . '?student_id=' . $student_id . '&date=' . $date)); ?>" class="hover:text-indigo-400 transition">
                            <?php echo esc_html($m->missionTitle); ?>
                        </a>
                    </h3>
                    <p class="text-sm text-gray-400 mt-1"><?php echo esc_html($m->description); ?></p>
                </div>

                <div class="flex items-center space-x-2.5 md:self-center">
                    <?php if ($m->missionStatus === 'Pending') : ?>
                        <button onclick="startMissionSlot(<?php echo esc_attr($m->missionSlot); ?>)" class="text-xs px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold rounded-lg transition">
                            Start Task
                        </button>
                    <?php elseif ($m->missionStatus === 'Started') : ?>
                        <?php if ($m->missionCategory === 'HABIT') : ?>
                            <span class="text-xs text-gray-500 italic">Auto-completing on action...</span>
                        <?php else : ?>
                            <button onclick="completeMissionSlot(<?php echo esc_attr($m->missionSlot); ?>)" class="text-xs px-4 py-2 bg-green-600 hover:bg-green-500 text-white font-semibold rounded-lg transition">
                                Mark Completed
                            </button>
                        <?php endif; ?>
                    <?php elseif ($m->missionStatus === 'Completed') : ?>
                        <span class="text-sm font-semibold text-green-400 flex items-center space-x-1">
                            <span>✔</span>
                            <span>Completed</span>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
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

function generateBonusSet() {
    const studentId = <?php echo (int) $student_id; ?>;
    const date = '<?php echo esc_js($date); ?>';
    
    fetch(`<?php echo esc_url(site_url('/wp-json/cnm-dashboard/v1/missions/generate-bonus')); ?>?student_id=${studentId}&date=${date}`, {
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
