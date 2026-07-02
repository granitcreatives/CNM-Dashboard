<?php
/**
 * Template: Test Attempts History
 */
?>
<div class="cnm-container py-8 max-w-5xl mx-auto">
    <div class="mb-4">
        <a href="<?php echo esc_url(site_url('/dashboard')); ?>" style="color: var(--primary-gold); font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: opacity 0.2s;" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1">
            ← Back to Dashboard
        </a>
    </div>
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-white tracking-tight">Test Center</h1>
            <p class="text-gray-400 mt-1">Review past quiz attempts, academic scores, and study progression logs.</p>
        </div>
        <?php 
        $authz = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
        if ($authz->hasRole('student')) : 
        ?>
            <div style="display: flex; gap: 12px;">
                <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-btn-primary bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-2.5 px-5 rounded-lg shadow-lg transition">
                    + Log Attempt
                </a>
                <a href="<?php echo esc_url(site_url('/tests/add?mode=offline')); ?>" class="cnm-btn-primary bg-emerald-600 hover:bg-emerald-700 text-white font-semibold py-2.5 px-5 rounded-lg shadow-lg transition" style="background-color: var(--primary-purple); border-color: var(--primary-purple);">
                    + Log Offline Test
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Analytical summary stats cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Total Tests</span>
            <span class="text-3xl font-bold text-white"><?php echo esc_html($summary->totalTestsTaken); ?></span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Average Score</span>
            <span class="text-3xl font-bold text-indigo-400"><?php echo esc_html(round($summary->averagePercentage, 1)); ?>%</span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Total Correct</span>
            <span class="text-3xl font-bold text-green-400"><?php echo esc_html($summary->totalCorrectQuestions); ?></span>
        </div>
        <div class="cnm-card p-5 bg-slate-900 border border-slate-800 rounded-xl">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Practice Time</span>
            <span class="text-3xl font-bold text-white"><?php echo esc_html(round($summary->totalTimeSeconds / 60)); ?> <span class="text-sm font-normal text-gray-500">min</span></span>
        </div>
    </div>

    <!-- Attempts History List -->
    <div class="cnm-card bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-xl">
        <div class="px-6 py-4 border-b border-slate-800 flex justify-between items-center">
            <h2 class="text-lg font-semibold text-white">Attempts Logs</h2>
            <span class="text-xs text-gray-400">Sorted by Date (Recent First)</span>
        </div>

        <?php if (empty($history)) : ?>
            <div class="p-8 text-center text-gray-500">
                <span class="text-3xl block mb-2">📊</span>
                No quiz scores have been recorded yet.
            </div>
        <?php else : ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-300">
                    <thead class="bg-slate-950 text-gray-400 text-xs uppercase font-semibold">
                        <tr>
                            <th class="px-6 py-3.5">Attempt Date</th>
                            <th class="px-6 py-3.5">Test Details</th>
                            <th class="px-6 py-3.5">Performance Breakdown</th>
                            <th class="px-6 py-3.5">Score</th>
                            <th class="px-6 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        <?php foreach ($history as $row) : ?>
                            <tr class="hover:bg-slate-800/50 transition">
                                <td class="px-6 py-4 font-medium text-white">
                                    <?php echo esc_html($row->attemptDate); ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-white font-semibold block"><?php echo esc_html($row->testName); ?></span>
                                    <span class="text-xs text-gray-500 mt-0.5 block">
                                        <?php echo esc_html($row->testType); ?> • <?php echo esc_html($row->examType); ?> • <?php echo esc_html($row->testSource); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-xs block text-gray-400">
                                        Sub-topic: <strong class="text-gray-300"><?php echo esc_html($row->subTopicName); ?></strong>
                                    </span>
                                    <div class="flex items-center space-x-2 mt-1 text-xs text-gray-500">
                                        <span class="text-green-500 font-semibold">C: <?php echo esc_html($row->correctCount); ?></span>
                                        <span>•</span>
                                        <span class="text-red-500 font-semibold">I: <?php echo esc_html($row->incorrectCount); ?></span>
                                        <span>•</span>
                                        <span>U: <?php echo esc_html($row->unattemptedCount); ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-white font-bold block"><?php echo esc_html($row->scoreObtained); ?> / <?php echo esc_html($row->totalScore); ?></span>
                                    <span class="text-xs font-semibold text-indigo-400 mt-0.5 block"><?php echo esc_html($row->scorePercentage); ?>%</span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <a href="<?php echo esc_url(site_url('/tests/' . $row->scoreId)); ?>" class="text-xs text-indigo-400 hover:text-indigo-300 hover:underline font-semibold">
                                        View Scorecard →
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
