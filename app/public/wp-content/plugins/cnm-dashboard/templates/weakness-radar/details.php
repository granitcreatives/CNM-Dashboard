<?php
/**
 * Template: Weakness Radar Details
 */
$daysSince = 0;
if ($weakness->lastSeenDate) {
    $diff = time() - strtotime($weakness->lastSeenDate);
    $daysSince = max(0, floor($diff / 86400));
}
?>
<div class="cnm-container py-8 max-w-3xl mx-auto">
    <!-- Breadcrumbs -->
    <div class="mb-6">
        <a href="<?php echo esc_url(site_url('/weaknesses?student_id=' . $student_id)); ?>" class="text-sm text-gray-400 hover:text-indigo-400 transition">
            ← Back to Weakness Radar
        </a>
    </div>

    <!-- Header Card -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-6">
        <div>
            <span class="text-xs font-semibold text-red-400 uppercase tracking-widest block mb-1">Knowledge Gap Analysis</span>
            <h1 class="text-3xl font-bold text-white tracking-tight"><?php echo esc_html($weakness->subTopicName); ?></h1>
            <p class="text-gray-400 mt-1 text-sm">
                <?php echo esc_html($weakness->subjectName); ?> • <?php echo esc_html($weakness->topicName); ?>
            </p>
        </div>
    </div>

    <!-- Metrics Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs text-gray-500 uppercase tracking-wider block mb-1">Avg Accuracy</span>
            <span class="text-2xl font-bold text-white"><?php echo esc_html($weakness->accuracy); ?>%</span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs text-gray-500 uppercase tracking-wider block mb-1">Decayed Confidence</span>
            <span class="text-2xl font-bold text-indigo-400"><?php echo esc_html($weakness->confidenceScore); ?>%</span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs text-gray-500 uppercase tracking-wider block mb-1">Status</span>
            <span class="text-2xl font-bold text-white"><?php echo esc_html($weakness->nodeStatus); ?></span>
        </div>
    </div>

    <!-- Recency Decay Details -->
    <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl mb-6 flex items-start space-x-3 text-sm text-gray-400">
        <span class="text-lg">⏳</span>
        <div>
            <strong class="text-white">Recency Decay Audit:</strong> Last seen <?php echo esc_html($daysSince); ?> days ago (on <?php echo esc_html($weakness->lastSeenDate ?: 'N/A'); ?>).
            <p class="text-xs text-gray-500 mt-1">Confidence scores degrade by 2% per day of assessment inactivity to account for cognitive fading. Keep practicing this sub-topic to maintain high confidence intervals.</p>
        </div>
    </div>

    <!-- Attempt History Log Table -->
    <div class="cnm-card bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-lg mb-6">
        <div class="px-6 py-4 border-b border-slate-800 bg-slate-950/30">
            <h2 class="text-base font-semibold text-white">Assessment Window History</h2>
        </div>

        <?php if (empty($attempts)) : ?>
            <div class="p-6 text-center text-gray-500 text-sm">
                No attempt logs found for this specific sub-topic.
            </div>
        <?php else : ?>
            <table class="w-full text-left text-sm text-gray-300">
                <thead class="bg-slate-950 text-gray-400 text-xs uppercase font-semibold">
                    <tr>
                        <th class="px-6 py-3">Date</th>
                        <th class="px-6 py-3">Assessment Name</th>
                        <th class="px-6 py-3">Breakdown</th>
                        <th class="px-6 py-3 text-right">Score</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    <?php foreach ($attempts as $att) : ?>
                        <tr class="hover:bg-slate-800/50 transition">
                            <td class="px-6 py-4 font-semibold text-white"><?php echo esc_html($att->attempt_date); ?></td>
                            <td class="px-6 py-4"><?php echo esc_html($att->test_name); ?></td>
                            <td class="px-6 py-4 text-xs text-gray-500">
                                <span class="text-green-500 font-semibold">C: <?php echo esc_html($att->correct_count); ?></span> • 
                                <span class="text-red-500 font-semibold">I: <?php echo esc_html($att->incorrect_count); ?></span>
                            </td>
                            <td class="px-6 py-4 text-right font-bold text-white"><?php echo esc_html($att->score_percentage); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- Remediation Advice card -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg">
        <h3 class="text-lg font-bold text-white mb-2">Remediation Blueprint</h3>
        <p class="text-sm text-gray-400 mb-4">
            To resolve this knowledge gap, the student must demonstrate consistent accuracy above the threshold of <strong>75%</strong> across at least 3 assessment attempts on this sub-topic.
        </p>
        <div class="flex items-center space-x-2 text-xs font-semibold text-indigo-400 bg-indigo-950/40 border border-indigo-800/30 p-3 rounded-lg">
            <span>ℹ️</span>
            <span>A custom Remediation Mission has been queued inside the Mission Engine.</span>
        </div>
    </div>
</div>
