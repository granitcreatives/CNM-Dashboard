<?php
/**
 * Template: Log Test Attempt
 */
?>
<div class="cnm-container py-8 max-w-2xl mx-auto">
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

    <!-- Form Glassmorphism Card -->
    <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-2xl">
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
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('add-test-attempt-form');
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

    // Update target labels on dropdown change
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

    // Form submit request trigger
    form.addEventListener('submit', function(e) {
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

        // Post request data to WordPress REST API namespaces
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

        // Get WP REST nonce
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
        .then(response => {
            return response.json().then(data => {
                if (!response.ok) {
                    throw new Error(data.error || 'Server error occurred.');
                }
                return data;
            });
        })
        .then(data => {
            showAlert('Attempt successfully saved! Redirecting to scorecard...', 'green');
            setTimeout(() => {
                window.location.href = '/tests/' + data.score_id;
            }, 1500);
        })
        .catch(err => {
            showAlert(err.message, 'red');
        });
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
