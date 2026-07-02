<?php
/**
 * Template: Log Test Attempt
 */
?>
<div class="cnm-container py-8 max-w-2xl mx-auto">
    <div class="mb-4">
        <a href="<?php echo esc_url(site_url('/dashboard')); ?>" style="color: var(--primary-gold); font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: opacity 0.2s;" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1">
            ← Back to Dashboard
        </a>
    </div>
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-white tracking-tight">Log Test Attempt</h1>
            <p class="text-gray-400 mt-1">Record score details and question metrics for analysis.</p>
        </div>
        <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-btn-secondary">
            ← View History
        </a>
    </div>

    <!-- Status Alert Card -->
    <div id="add-test-alert" class="hidden mb-6 p-4 rounded-lg border text-sm"></div>

    <!-- Switch Navigation Tabs -->
    <div style="display: flex; border-bottom: 1px solid var(--border-color); margin-bottom: 24px; gap: 16px;">
        <button id="btn-tab-system" class="active-tab" style="background: none; border: none; font-weight: 700; font-size: 14px; padding-bottom: 12px; color: var(--primary-gold); cursor: pointer; border-bottom: 2px solid var(--primary-gold); font-family: inherit;">
            System Test Attempt
        </button>
        <button id="btn-tab-offline" style="background: none; border: none; font-weight: 600; font-size: 14px; padding-bottom: 12px; color: var(--text-muted); cursor: pointer; border-bottom: 2px solid transparent; font-family: inherit;">
            Custom Offline Test
        </button>
    </div>

    <!-- 1. System Quiz Form Card -->
    <div id="container-system" class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-2xl">
        <form id="add-test-attempt-form" class="space-y-6">
            <!-- Test Template selection -->
            <div>
                <label for="add_test_definition" class="block text-sm font-semibold text-gray-300 mb-2">Select Assessment</label>
                <select id="add_test_definition" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500" required>
                    <option value="">-- Choose Quiz --</option>
                    <?php foreach ($test_definitions as $def) : ?>
                        <option value="<?php echo esc_attr($def->test_id); ?>" 
                                data-questions="<?php echo esc_attr($def->total_questions); ?>" 
                                data-score="<?php echo esc_attr($def->total_score); ?>">
                            <?php echo esc_html($def->test_name); ?> (Q: <?php echo esc_html($def->total_questions); ?>, Max Score: <?php echo esc_html($def->total_score); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Quantitative Counters Row -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="add_test_correct_count" class="block text-sm font-medium text-gray-400 mb-1">Correct Questions</label>
                    <input type="number" id="add_test_correct_count" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-green-500" placeholder="0" required>
                </div>
                <div>
                    <label for="add_test_incorrect_count" class="block text-sm font-medium text-gray-400 mb-1">Incorrect Questions</label>
                    <input type="number" id="add_test_incorrect_count" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-red-500" placeholder="0" required>
                </div>
                <div>
                    <label for="add_test_unattempted_count" class="block text-sm font-medium text-gray-400 mb-1">Unattempted</label>
                    <input type="number" id="add_test_unattempted_count" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-gray-500" placeholder="0" required>
                </div>
            </div>

            <!-- Score & Time Details -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label for="add_test_score_obtained" class="block text-sm font-medium text-gray-400 mb-1">Score Obtained</label>
                    <input type="number" step="0.01" id="add_test_score_obtained" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="0.00" required>
                </div>
                <div>
                    <label for="add_test_time_taken" class="block text-sm font-medium text-gray-400 mb-1">Time Taken (min)</label>
                    <input type="number" id="add_test_time_taken" min="1" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="Duration" required>
                </div>
            </div>

            <!-- Test Source Selection -->
            <div>
                <label for="add_test_source" class="block text-sm font-semibold text-gray-300 mb-2">Test Source</label>
                <select id="add_test_source" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="Self Practice Test">Self Practice Test</option>
                    <option value="Coaching Test">Coaching Test</option>
                    <option value="School Test">School Test</option>
                    <option value="Mock Test">Mock Test</option>
                    <option value="PYQ Test">PYQ Test</option>
                    <option value="Custom">Custom / Other</option>
                </select>
            </div>

            <!-- Attempt Date -->
            <div>
                <label for="add_test_attempt_date" class="block text-sm font-semibold text-gray-300 mb-2">Attempt Date</label>
                <input type="date" id="add_test_attempt_date" value="<?php echo esc_attr(date('Y-m-d')); ?>" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" required>
            </div>

            <!-- Validation Info Widget -->
            <div class="p-3 bg-slate-950 rounded-lg border border-slate-800 flex justify-between text-xs text-gray-500">
                <span>Selected Questions Target: <strong id="val-q-target" class="text-white">0</strong></span>
                <span>Active Sum: <strong id="val-q-sum" class="text-white">0</strong></span>
            </div>

            <!-- Submit Action -->
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-3.5 px-4 rounded-lg transition duration-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 shadow-lg">
                Save Attempt Records
            </button>
        </form>
    </div>

    <!-- 2. Custom Offline Test Form Card -->
    <div id="container-offline" class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-2xl" style="display: none;">
        <form id="add-offline-test-form" class="space-y-6">
            <!-- Test Name -->
            <div>
                <label for="offline_test_name" class="block text-sm font-semibold text-gray-300 mb-2">Test Name</label>
                <input type="text" id="offline_test_name" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="e.g. Weekly Phase Test - Mechanics" required>
            </div>

            <!-- Attempt Date & Stream -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="offline_test_date" class="block text-sm font-semibold text-gray-300 mb-2">Test Date</label>
                    <input type="date" id="offline_test_date" value="<?php echo esc_attr(date('Y-m-d')); ?>" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" required>
                </div>
                <div>
                    <label for="offline_subject_stream" class="block text-sm font-semibold text-gray-300 mb-2">Subject Stream</label>
                    <select id="offline_subject_stream" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                        <option value="JEE">JEE (Math Stream)</option>
                        <option value="NEET">NEET (Biology Stream)</option>
                    </select>
                </div>
            </div>

            <!-- Test Type -->
            <div>
                <label for="offline_test_type" class="block text-sm font-semibold text-gray-300 mb-2">Test Type</label>
                <select id="offline_test_type" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="Chapter Test">Chapter Test</option>
                    <option value="Part Test">Part Test</option>
                    <option value="Full Syllabus Test">Full Syllabus Test</option>
                </select>
            </div>

            <!-- Subject-Specific Marks Fields -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4" style="background: rgba(0,0,0,0.15); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div>
                    <label for="offline_physics_marks" class="block text-sm font-medium text-gray-400 mb-1">Physics Marks</label>
                    <input type="number" step="0.01" id="offline_physics_marks" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="0.00" required>
                </div>
                <div>
                    <label for="offline_chemistry_marks" class="block text-sm font-medium text-gray-400 mb-1">Chemistry Marks</label>
                    <input type="number" step="0.01" id="offline_chemistry_marks" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="0.00" required>
                </div>
                <div id="field-math-bio-wrapper">
                    <label for="offline_math_bio_marks" id="lbl-math-bio" class="block text-sm font-medium text-gray-400 mb-1">Mathematics Marks</label>
                    <input type="number" step="0.01" id="offline_math_bio_marks" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="0.00" required>
                </div>
            </div>

            <!-- Maximum Marks -->
            <div>
                <label for="offline_max_marks" class="block text-sm font-semibold text-gray-300 mb-2">Maximum Marks</label>
                <input type="number" step="0.01" id="offline_max_marks" min="1" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white focus:outline-none focus:ring-1 focus:ring-indigo-500" placeholder="e.g. 300" required>
            </div>

            <!-- Incorrect Sub-topics Checklist -->
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-2">Flag Incorrect Sub-topics (Gaps)</label>
                <div class="w-full bg-slate-950 border border-slate-800 rounded-lg px-4 py-3 text-white max-h-48 overflow-y-auto space-y-2" style="background-color: rgba(0,0,0,0.25);">
                    <?php if (empty($sub_topics)) : ?>
                        <p class="text-xs text-gray-500">No sub-topics found in database.</p>
                    <?php else : ?>
                        <?php foreach ($sub_topics as $subTopic) : ?>
                            <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;" class="hover:text-white">
                                <input type="checkbox" name="offline_sub_topics[]" value="<?php echo esc_attr($subTopic->sub_topic_id); ?>" style="accent-color: var(--primary-gold);">
                                <span><?php echo esc_html($subTopic->sub_topic_name); ?></span>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <p class="text-xs text-gray-500 mt-1">Select any sub-topics where you committed errors to update your Weakness Radar diagnostic map.</p>
            </div>

            <!-- Submit Action -->
            <button type="submit" class="w-full text-black font-semibold py-3.5 px-4 rounded-lg transition duration-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 shadow-lg" style="background-color: var(--primary-gold);">
                Save Offline Test Entry
            </button>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnTabSystem = document.getElementById('btn-tab-system');
    const btnTabOffline = document.getElementById('btn-tab-offline');
    const containerSystem = document.getElementById('container-system');
    const containerOffline = document.getElementById('container-offline');

    const selectStream = document.getElementById('offline_subject_stream');
    const lblMathBio = document.getElementById('lbl-math-bio');

    // 1. Dual form toggling logic
    function activateTab(tab) {
        if (tab === 'offline') {
            btnTabSystem.style.color = 'var(--text-muted)';
            btnTabSystem.style.borderBottom = '2px solid transparent';
            btnTabSystem.style.fontWeight = '600';

            btnTabOffline.style.color = 'var(--primary-gold)';
            btnTabOffline.style.borderBottom = '2px solid var(--primary-gold)';
            btnTabOffline.style.fontWeight = '700';

            containerSystem.style.display = 'none';
            containerOffline.style.display = 'block';
        } else {
            btnTabSystem.style.color = 'var(--primary-gold)';
            btnTabSystem.style.borderBottom = '2px solid var(--primary-gold)';
            btnTabSystem.style.fontWeight = '700';

            btnTabOffline.style.color = 'var(--text-muted)';
            btnTabOffline.style.borderBottom = '2px solid transparent';
            btnTabOffline.style.fontWeight = '600';

            containerSystem.style.display = 'block';
            containerOffline.style.display = 'none';
        }
    }

    btnTabSystem.addEventListener('click', () => activateTab('system'));
    btnTabOffline.addEventListener('click', () => activateTab('offline'));

    // Check query parameter mode
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('mode') === 'offline') {
        activateTab('offline');
    }

    // Dynamic stream label update
    selectStream.addEventListener('change', function() {
        if (selectStream.value === 'NEET') {
            lblMathBio.textContent = 'Biology Marks';
        } else {
            lblMathBio.textContent = 'Mathematics Marks';
        }
    });


    // 2. Predefined quiz submit logic
    const formSystem = document.getElementById('add-test-attempt-form');
    const select = document.getElementById('add_test_definition');
    const correctInput = document.getElementById('add_test_correct_count');
    const incorrectInput = document.getElementById('add_test_incorrect_count');
    const unattemptedInput = document.getElementById('add_test_unattempted_count');
    const scoreInput = document.getElementById('add_test_score_obtained');
    const timeInput = document.getElementById('add_test_time_taken');
    const dateInput = document.getElementById('add_test_attempt_date');
    const sourceInput = document.getElementById('add_test_source');
    const alertDiv = document.getElementById('add-test-alert');
    const targetEl = document.getElementById('val-q-target');
    const sumEl = document.getElementById('val-q-sum');

    select.addEventListener('change', function() {
        const option = select.selectedOptions[0];
        if (option && option.value) {
            targetEl.textContent = option.getAttribute('data-questions');
        } else {
            targetEl.textContent = '0';
        }
        validateSums();
    });

    function validateSums() {
        const c = parseInt(correctInput.value) || 0;
        const i = parseInt(incorrectInput.value) || 0;
        const u = parseInt(unattemptedInput.value) || 0;
        const sum = c + i + u;
        sumEl.textContent = sum;

        const option = select.selectedOptions[0];
        if (option && option.value) {
            const target = parseInt(option.getAttribute('data-questions')) || 0;
            if (sum !== target) {
                sumEl.className = 'text-red-500 font-bold';
            } else {
                sumEl.className = 'text-green-500 font-bold';
            }
        }
    }

    [correctInput, incorrectInput, unattemptedInput].forEach(el => {
        el.addEventListener('input', validateSums);
    });

    formSystem.addEventListener('submit', function(e) {
        e.preventDefault();

        const selectedOption = select.selectedOptions[0];
        if (!selectedOption || !selectedOption.value) {
            showAlert('Please select a valid quiz definition.', 'red');
            return;
        }

        const correct = parseInt(correctInput.value) || 0;
        const incorrect = parseInt(incorrectInput.value) || 0;
        const unattempted = parseInt(unattemptedInput.value) || 0;
        const sum = correct + incorrect + unattempted;
        const target = parseInt(selectedOption.getAttribute('data-questions')) || 0;

        if (sum !== target) {
            showAlert('Validation Error: The sum of Correct, Incorrect, and Unattempted questions (' + sum + ') must equal the assessment total questions (' + target + ').', 'red');
            return;
        }

        const maxScore = parseFloat(selectedOption.getAttribute('data-score')) || 0;
        const obtained = parseFloat(scoreInput.value) || 0;
        if (obtained < 0 || obtained > maxScore) {
            showAlert('Validation Error: Score obtained must be between 0 and ' + maxScore + '.', 'red');
            return;
        }

        const payload = {
            test_id: parseInt(select.value),
            correct_count: correct,
            incorrect_count: incorrect,
            unattempted_count: unattempted,
            score_obtained: obtained,
            time_taken_seconds: (parseInt(timeInput.value) || 0) * 60,
            attempt_date: dateInput.value,
            test_source: sourceInput.value
        };

        const nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        showAlert('Submitting results...', 'indigo');

        fetch('/wp-json/cnm-dashboard/v1/tests', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json().then(data => {
            if (!response.ok) throw new Error(data.error || 'Server error.');
            return data;
        }))
        .then(data => {
            showAlert('Attempt successfully saved! Redirecting to scorecard...', 'green');
            setTimeout(() => {
                window.location.href = '/tests/' + data.score_id;
            }, 1500);
        })
        .catch(err => showAlert(err.message, 'red'));
    });


    // 3. Custom Offline Test submit logic
    const formOffline = document.getElementById('add-offline-test-form');
    
    formOffline.addEventListener('submit', function(e) {
        e.preventDefault();

        const testName = document.getElementById('offline_test_name').value.trim();
        const testDate = document.getElementById('offline_test_date').value;
        const testType = document.getElementById('offline_test_type').value;
        const subjectStream = selectStream.value;
        const physicsMarks = parseFloat(document.getElementById('offline_physics_marks').value) || 0;
        const chemistryMarks = parseFloat(document.getElementById('offline_chemistry_marks').value) || 0;
        const mathBioMarks = parseFloat(document.getElementById('offline_math_bio_marks').value) || 0;
        const maxMarks = parseFloat(document.getElementById('offline_max_marks').value) || 0;

        if (maxMarks <= 0) {
            showAlert('Validation Error: Maximum marks must be greater than zero.', 'red');
            return;
        }

        const marksObtainedSum = physicsMarks + chemistryMarks + mathBioMarks;
        if (marksObtainedSum > maxMarks) {
            showAlert('Validation Error: Combined obtained marks (' + marksObtainedSum + ') cannot exceed Maximum Marks (' + maxMarks + ').', 'red');
            return;
        }

        const incorrectSubTopics = Array.from(document.querySelectorAll('input[name="offline_sub_topics[]"]:checked')).map(el => parseInt(el.value));

        const payload = {
            test_name: testName,
            attempt_date: testDate,
            test_type: testType,
            subject_stream: subjectStream,
            physics_marks: physicsMarks,
            chemistry_marks: chemistryMarks,
            math_bio_marks: mathBioMarks,
            max_marks: maxMarks,
            incorrect_sub_topics: incorrectSubTopics,
            student_id: <?php echo $student_id; ?>
        };

        const nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        showAlert('Saving offline test score details...', 'indigo');

        fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json().then(data => {
            if (!response.ok) throw new Error(data.error || 'Server error saving offline test.');
            return data;
        }))
        .then(data => {
            showAlert('Offline attempt successfully saved! Redirecting back to Test Center...', 'green');
            setTimeout(() => {
                window.location.href = '/tests/history';
            }, 1500);
        })
        .catch(err => showAlert(err.message, 'red'));
    });

    function showAlert(msg, color) {
        alertDiv.classList.remove('hidden', 'bg-red-950', 'border-red-800', 'text-red-400', 'bg-green-950', 'border-green-800', 'text-green-400', 'bg-indigo-950', 'border-indigo-800', 'text-indigo-400');
        
        if (color === 'red') {
            alertDiv.classList.add('bg-red-950', 'border-red-800', 'text-red-400');
        } else if (color === 'green') {
            alertDiv.classList.add('bg-green-950', 'border-green-800', 'text-green-400');
        } else {
            alertDiv.classList.add('bg-indigo-950', 'border-indigo-800', 'text-indigo-400');
        }

        alertDiv.textContent = msg;
        alertDiv.classList.remove('hidden');
    }
});
</script>
