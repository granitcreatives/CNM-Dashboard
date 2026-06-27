<?php
/**
 * Template: Weakness Radar Overview
 */
?>
<div class="cnm-container py-8 max-w-5xl mx-auto">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-white tracking-tight">Weakness Radar™</h1>
            <p class="text-gray-400 mt-1">Real-time educational intelligence mapping and prioritizing academic knowledge gaps.</p>
        </div>
        <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-btn-secondary">
            View Assessment History
        </a>
    </div>

    <!-- Summary metrics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl flex items-center justify-between shadow-lg">
            <div>
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Active Gaps</span>
                <span class="text-3xl font-bold text-red-500"><?php echo esc_html($summary->totalActive); ?></span>
            </div>
            <span class="text-2xl p-2 bg-red-950/40 rounded-lg">🚨</span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl flex items-center justify-between shadow-lg">
            <div>
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Improving Gaps</span>
                <span class="text-3xl font-bold text-yellow-500"><?php echo esc_html($summary->totalImproving); ?></span>
            </div>
            <span class="text-2xl p-2 bg-yellow-950/40 rounded-lg">📈</span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl flex items-center justify-between shadow-lg">
            <div>
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Resolved Gaps</span>
                <span class="text-3xl font-bold text-green-500"><?php echo esc_html($summary->totalResolved); ?></span>
            </div>
            <span class="text-2xl p-2 bg-green-950/40 rounded-lg">✅</span>
        </div>
    </div>

    <!-- Table of weaknesses list -->
    <div class="cnm-card bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-xl">
        <div class="px-6 py-4 border-b border-slate-800 flex justify-between items-center bg-slate-950/30">
            <h2 class="text-lg font-semibold text-white">Detected Weakness Nodes</h2>
            <span class="text-xs text-gray-400">Derived from assessment incorrect counters</span>
        </div>

        <?php if (empty($weaknesses)) : ?>
            <div class="p-8 text-center text-gray-500">
                <span class="text-3xl block mb-2">🎯</span>
                No academic weaknesses detected! Perform assessment attempts to generate intelligence radar.
            </div>
        <?php else : ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-300">
                    <thead class="bg-slate-950 text-gray-400 text-xs uppercase font-semibold">
                        <tr>
                            <th class="px-6 py-3.5">Academic Hierarchy</th>
                            <th class="px-6 py-3.5">Avg Accuracy</th>
                            <th class="px-6 py-3.5">Severity</th>
                            <th class="px-6 py-3.5">Confidence</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5 text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        <?php foreach ($weaknesses as $w) : ?>
                            <?php 
                            // Determine severity style color
                            $sevColor = 'text-yellow-400 bg-yellow-950/40 border-yellow-800/30';
                            if ($w->severity === 'High') {
                                $sevColor = 'text-red-400 bg-red-950/40 border-red-800/30';
                            } elseif ($w->severity === 'Low') {
                                $sevColor = 'text-green-400 bg-green-950/40 border-green-800/30';
                            }
                            
                            // Determine status style color
                            $statusColor = 'text-red-400';
                            if ($w->nodeStatus === 'Improving') {
                                $statusColor = 'text-yellow-400';
                            } elseif ($w->nodeStatus === 'Resolved') {
                                $statusColor = 'text-green-400';
                            }
                            ?>
                            <tr class="hover:bg-slate-800/50 transition duration-150">
                                <td class="px-6 py-4">
                                    <span class="text-white font-semibold block text-base"><?php echo esc_html($w->subTopicName); ?></span>
                                    <span class="text-xs text-gray-500 mt-0.5 block">
                                        <?php echo esc_html($w->subjectName); ?> • <?php echo esc_html($w->topicName); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 font-bold text-white text-base">
                                    <?php echo esc_html($w->accuracy); ?>%
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-xs px-2.5 py-1 rounded-full border font-semibold <?php echo esc_attr($sevColor); ?>">
                                        <?php echo esc_html($w->severity); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center space-x-1.5">
                                        <span class="text-white font-medium"><?php echo esc_html($w->confidenceScore); ?>%</span>
                                    </div>
                                    <span class="text-[10px] text-gray-500 block">Dynamic recency log</span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="font-bold text-sm <?php echo esc_attr($statusColor); ?>">
                                        <?php echo esc_html($w->nodeStatus); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <a href="<?php echo esc_url(site_url('/weaknesses/' . $w->subTopicId . '?student_id=' . $student_id)); ?>" class="text-xs text-indigo-400 hover:text-indigo-300 font-semibold hover:underline">
                                        Analyze Gap →
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
