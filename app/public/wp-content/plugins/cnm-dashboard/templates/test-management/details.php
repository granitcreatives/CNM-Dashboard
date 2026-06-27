<?php
/**
 * Template: Test Scorecard Details
 */
$attempted = $attempt->correctCount + $attempt->incorrectCount;
$accuracy = $attempted > 0 ? ($attempt->correctCount / $attempted) * 100 : 0;
?>
<div class="cnm-container py-8 max-w-3xl mx-auto">
    <!-- Breadcrumbs -->
    <div class="mb-6">
        <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="text-sm text-gray-400 hover:text-indigo-400 transition">
            ← Back to Test History
        </a>
    </div>

    <!-- Header Card -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <span class="text-xs font-semibold text-indigo-400 uppercase tracking-widest block mb-1">Attempt Scorecard</span>
                <h1 class="text-3xl font-bold text-white tracking-tight"><?php echo esc_html($attempt->testName); ?></h1>
                <p class="text-gray-400 mt-1 text-sm">
                    <?php echo esc_html($attempt->testType); ?> • <?php echo esc_html($attempt->examType); ?> • <?php echo esc_html($attempt->testSource); ?> • Taken on <?php echo esc_html($attempt->attemptDate); ?>
                </p>
            </div>
            <div class="text-left md:text-right">
                <span class="text-5xl font-black text-white"><?php echo esc_html($attempt->scorePercentage); ?><span class="text-lg font-bold text-indigo-400">%</span></span>
                <span class="block text-xs text-gray-500 mt-1 uppercase tracking-wider">Score Percentage</span>
            </div>
        </div>
    </div>

    <!-- Details Grid -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
        <!-- Main stats -->
        <div class="cnm-card md:col-span-2 p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg flex flex-col justify-between">
            <h2 class="text-lg font-semibold text-white mb-4">Performance Metrics</h2>
            
            <div class="grid grid-cols-2 gap-4">
                <div class="p-4 bg-slate-950 border border-slate-800 rounded-lg">
                    <span class="text-xs text-gray-500 uppercase tracking-wider block mb-0.5">Score Obtained</span>
                    <span class="text-2xl font-bold text-white"><?php echo esc_html($attempt->scoreObtained); ?> <span class="text-sm text-gray-500">/ <?php echo esc_html($attempt->totalScore); ?></span></span>
                </div>
                <div class="p-4 bg-slate-950 border border-slate-800 rounded-lg">
                    <span class="text-xs text-gray-500 uppercase tracking-wider block mb-0.5">Accuracy Ratio</span>
                    <span class="text-2xl font-bold text-indigo-400"><?php echo esc_html(round($accuracy, 1)); ?>%</span>
                </div>
                <div class="p-4 bg-slate-950 border border-slate-800 rounded-lg">
                    <span class="text-xs text-gray-500 uppercase tracking-wider block mb-0.5">Duration Logged</span>
                    <span class="text-2xl font-bold text-white"><?php echo esc_html(round($attempt->timeTakenSeconds / 60)); ?> <span class="text-sm text-gray-500">min</span></span>
                </div>
                <div class="p-4 bg-slate-950 border border-slate-800 rounded-lg">
                    <span class="text-xs text-gray-500 uppercase tracking-wider block mb-0.5">Attempt Status</span>
                    <span class="text-2xl font-bold text-green-400">Completed</span>
                </div>
            </div>
        </div>

        <!-- Question counts breakdown -->
        <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg flex flex-col justify-between">
            <h2 class="text-lg font-semibold text-white mb-4">Question Logs</h2>
            
            <div class="space-y-3.5">
                <div class="flex justify-between items-center text-sm border-b border-slate-850 pb-2">
                    <span class="text-gray-400">Total Questions</span>
                    <span class="text-white font-bold"><?php echo esc_html($attempt->correctCount + $attempt->incorrectCount + $attempt->unattemptedCount); ?></span>
                </div>
                <div class="flex justify-between items-center text-sm border-b border-slate-850 pb-2">
                    <span class="text-gray-400">Correct Answers</span>
                    <span class="text-green-400 font-bold"><?php echo esc_html($attempt->correctCount); ?></span>
                </div>
                <div class="flex justify-between items-center text-sm border-b border-slate-850 pb-2">
                    <span class="text-gray-400">Incorrect Answers</span>
                    <span class="text-red-400 font-bold"><?php echo esc_html($attempt->incorrectCount); ?></span>
                </div>
                <div class="flex justify-between items-center text-sm">
                    <span class="text-gray-400">Unattempted</span>
                    <span class="text-gray-400 font-bold"><?php echo esc_html($attempt->unattemptedCount); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Weakness Detection & Syllabus Breakdown -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg">
        <h2 class="text-lg font-semibold text-white mb-4">Syllabus Mapping</h2>
        
        <div class="flex flex-wrap gap-2 mb-6">
            <span class="bg-indigo-950/60 border border-indigo-800/40 text-indigo-300 text-xs px-3 py-1.5 rounded-full font-medium">
                Subject: <?php echo esc_html($attempt->subjectName); ?>
            </span>
            <span class="bg-slate-950 border border-slate-800 text-gray-300 text-xs px-3 py-1.5 rounded-full font-medium">
                Topic: <?php echo esc_html($attempt->topicName); ?>
            </span>
            <span class="bg-slate-950 border border-slate-800 text-gray-300 text-xs px-3 py-1.5 rounded-full font-medium">
                Sub-topic: <?php echo esc_html($attempt->subTopicName); ?>
            </span>
        </div>

        <?php if ($attempt->incorrectCount > 0) : ?>
            <!-- Weakness detection alert widget -->
            <div class="p-4 bg-red-950/40 border border-red-800/30 rounded-lg flex items-start space-x-3">
                <span class="text-xl">⚠️</span>
                <div>
                    <h4 class="text-sm font-bold text-red-300">Weakness Node Detected</h4>
                    <p class="text-xs text-red-400/80 mt-1">
                        Student missed <?php echo esc_html($attempt->incorrectCount); ?> questions on <strong><?php echo esc_html($attempt->subTopicName); ?></strong>. This sub-topic has been flagged for remediation. The Weakness Radar gravity score has been recalculated.
                    </p>
                </div>
            </div>
        <?php else : ?>
            <div class="p-4 bg-green-950/40 border border-green-800/30 rounded-lg flex items-start space-x-3">
                <span class="text-xl">🎉</span>
                <div>
                    <h4 class="text-sm font-bold text-green-300">Perfect Execution</h4>
                    <p class="text-xs text-green-400/80 mt-1">
                        Zero incorrect answers logged. This sub-topic continues to hold strong diagnostic weights. Excellent consistency!
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
