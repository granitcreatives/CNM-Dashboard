/**
 * CNM Manual Test Score Entry Form
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var bootEl = document.getElementById('cnmAddTestBoot');
    if (!bootEl) return;

    var boot = {};
    try {
        boot = JSON.parse(bootEl.textContent || '{}');
    } catch (err) {
        boot = {};
    }

    var allTopics = Array.isArray(boot.topics) ? boot.topics : [];
    var allSubTopics = Array.isArray(boot.subTopics) ? boot.subTopics : [];
    var studentId = parseInt(boot.studentId, 10) || 0;
    var restNonce = boot.nonce || '';
    var redirectUrl = boot.redirectUrl || '/dashboard#test-history';

    var scopeSelect = document.getElementById('test_scope');
    var streamSelect = document.getElementById('offline_subject_stream');
    var lblMathBio = document.getElementById('lbl-math-bio');

    var streamWrapper = document.getElementById('wrapper-subject-stream');
    var subjectWrapper = document.getElementById('wrapper-subject-select');
    var topicWrapper = document.getElementById('wrapper-topic-select');
    var subTopicWrapper = document.getElementById('wrapper-subtopic-select');
    var marksGrid = document.getElementById('wrapper-marks-grid');
    var scoreObtainedWrapper = document.getElementById('wrapper-score-obtained');
    var weaknessWrapper = document.getElementById('wrapper-weakness-selection');
    var checkboxContainer = document.getElementById('weakness-checkbox-container');

    var subjectSelect = document.getElementById('subject_id');
    var topicSelect = document.getElementById('topic_id');
    var subTopicSelect = document.getElementById('sub_topic_id');

    var physicsInput = document.getElementById('offline_physics_marks');
    var chemistryInput = document.getElementById('offline_chemistry_marks');
    var mathBioInput = document.getElementById('offline_math_bio_marks');
    var scoreObtainedInput = document.getElementById('offline_score_obtained');
    var maxMarksInput = document.getElementById('offline_max_marks');

    var alertDiv = document.getElementById('add-test-alert');
    var formOffline = document.getElementById('add-offline-test-form');
    var btnSubmit = document.getElementById('btn-submit-test');

    if (!scopeSelect || !formOffline || !btnSubmit) return;

    var isSubmitting = false;

    function renderWeaknessCheckboxes() {
        var scope = scopeSelect.value;
        var selectedSubjectId = parseInt(subjectSelect.value, 10) || 0;

        if (scope === 'chapter_test') {
            weaknessWrapper.style.display = 'none';
            return;
        }

        weaknessWrapper.style.display = 'block';
        checkboxContainer.innerHTML = '';

        var filtered = [];
        if (scope === 'full_syllabus') {
            filtered = allSubTopics;
        } else if (scope === 'subject_test') {
            if (selectedSubjectId > 0) {
                var topicIds = allTopics
                    .filter(function (t) { return parseInt(t.subject_id, 10) === selectedSubjectId; })
                    .map(function (t) { return parseInt(t.topic_id, 10); });
                filtered = allSubTopics.filter(function (st) { return topicIds.includes(parseInt(st.topic_id, 10)); });
            }
        }

        if (filtered.length === 0) {
            checkboxContainer.innerHTML = '<p class="cnm-fs-sm cnm-text-muted cnm-u-m-0 cnm-col-span-full cnm-u-text-center">Please select a subject above to filter syllabus concepts.</p>';
            return;
        }

        filtered.forEach(function (sub) {
            var label = document.createElement('label');
            label.style.display = 'flex';
            label.style.alignItems = 'center';
            label.style.gap = '10px';
            label.style.fontSize = '12px';
            label.style.color = 'var(--text-secondary)';
            label.style.cursor = 'pointer';
            label.style.padding = '10px 14px';
            label.style.background = 'rgba(255,255,255,0.02)';
            label.style.border = '1px solid rgba(255,255,255,0.06)';
            label.style.borderRadius = '8px';
            label.style.transition = 'all 0.15s ease';

            var checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'offline_sub_topics[]';
            checkbox.value = sub.sub_topic_id;
            checkbox.style.accentColor = 'var(--primary-gold)';
            checkbox.style.width = '16px';
            checkbox.style.height = '16px';
            checkbox.style.cursor = 'pointer';

            var span = document.createElement('span');
            span.textContent = sub.sub_topic_name;

            label.appendChild(checkbox);
            label.appendChild(span);
            checkboxContainer.appendChild(label);

            label.addEventListener('mouseenter', function () {
                if (!checkbox.checked) {
                    label.style.background = 'rgba(255,255,255,0.05)';
                    label.style.borderColor = 'rgba(255,255,255,0.12)';
                    label.style.color = 'var(--cnm-text-primary, #fff)';
                }
            });
            label.addEventListener('mouseleave', function () {
                if (!checkbox.checked) {
                    label.style.background = 'rgba(255,255,255,0.02)';
                    label.style.borderColor = 'rgba(255,255,255,0.06)';
                    label.style.color = 'var(--text-secondary)';
                }
            });
            checkbox.addEventListener('change', function () {
                if (checkbox.checked) {
                    label.style.background = 'rgba(245, 158, 11, 0.08)';
                    label.style.borderColor = 'rgba(245, 158, 11, 0.3)';
                    label.style.color = 'var(--primary-gold)';
                } else {
                    label.style.background = 'rgba(255,255,255,0.02)';
                    label.style.borderColor = 'rgba(255,255,255,0.06)';
                    label.style.color = 'var(--text-secondary)';
                }
            });
        });
    }

    function updateFormFields() {
        var scope = scopeSelect.value;

        streamWrapper.style.display = 'none';
        subjectWrapper.style.display = 'none';
        topicWrapper.style.display = 'none';
        subTopicWrapper.style.display = 'none';
        marksGrid.style.display = 'none';
        scoreObtainedWrapper.style.display = 'none';

        physicsInput.required = false;
        chemistryInput.required = false;
        mathBioInput.required = false;
        scoreObtainedInput.required = false;
        subjectSelect.required = false;
        topicSelect.required = false;
        subTopicSelect.required = false;

        if (scope === 'full_syllabus') {
            streamWrapper.style.display = 'block';
            marksGrid.style.display = 'grid';

            physicsInput.required = true;
            chemistryInput.required = true;
            mathBioInput.required = true;
        } else if (scope === 'subject_test') {
            subjectWrapper.style.display = 'block';
            scoreObtainedWrapper.style.display = 'block';

            subjectSelect.required = true;
            scoreObtainedInput.required = true;
        } else if (scope === 'chapter_test') {
            subjectWrapper.style.display = 'block';
            topicWrapper.style.display = 'block';
            subTopicWrapper.style.display = 'block';
            scoreObtainedWrapper.style.display = 'block';

            subjectSelect.required = true;
            topicSelect.required = true;
            subTopicSelect.required = true;
            scoreObtainedInput.required = true;
        }

        renderWeaknessCheckboxes();
    }

    scopeSelect.addEventListener('change', updateFormFields);
    subjectSelect.addEventListener('change', renderWeaknessCheckboxes);
    updateFormFields();

    streamSelect.addEventListener('change', function () {
        lblMathBio.textContent = streamSelect.value === 'NEET' ? 'Biology Marks' : 'Mathematics Marks';
    });

    subjectSelect.addEventListener('change', function () {
        var subjectId = parseInt(subjectSelect.value, 10);
        topicSelect.innerHTML = '<option value="">-- Select Topic --</option>';
        subTopicSelect.innerHTML = '<option value="">-- Select Sub-topic --</option>';
        if (!subjectId) return;

        allTopics
            .filter(function (t) { return parseInt(t.subject_id, 10) === subjectId; })
            .forEach(function (t) {
                var opt = document.createElement('option');
                opt.value = t.topic_id;
                opt.textContent = t.topic_name;
                topicSelect.appendChild(opt);
            });
    });

    topicSelect.addEventListener('change', function () {
        var topicId = parseInt(topicSelect.value, 10);
        subTopicSelect.innerHTML = '<option value="">-- Select Sub-topic --</option>';
        if (!topicId) return;

        allSubTopics
            .filter(function (s) { return parseInt(s.topic_id, 10) === topicId; })
            .forEach(function (s) {
                var opt = document.createElement('option');
                opt.value = s.sub_topic_id;
                opt.textContent = s.sub_topic_name;
                subTopicSelect.appendChild(opt);
            });
    });

    var currentActionId = null;
    var currentLogicalKey = null;

    function getOrCreateActionId(logicalKey) {
        if (!currentActionId || currentLogicalKey !== logicalKey) {
            currentActionId = (typeof crypto !== 'undefined' && crypto.randomUUID)
                ? 'act_' + crypto.randomUUID()
                : 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 11);
            currentLogicalKey = logicalKey;
        }
        return currentActionId;
    }

    function resetActionId() {
        currentActionId = null;
        currentLogicalKey = null;
    }

    function showAlert(msg, color) {
        alertDiv.classList.remove('hidden', 'bg-red-950', 'border-red-800', 'text-red-400', 'bg-green-950', 'border-green-800', 'text-green-400', 'bg-indigo-950', 'border-indigo-800', 'text-indigo-400');
        alertDiv.style.display = 'block';

        if (color === 'red') {
            alertDiv.style.backgroundColor = 'var(--color-danger-transparent)';
            alertDiv.style.borderColor = 'var(--color-danger)';
            alertDiv.style.color = 'var(--cnm-danger, #ff4d4f)';
        } else if (color === 'green') {
            alertDiv.style.backgroundColor = 'rgba(16, 185, 129, 0.15)';
            alertDiv.style.borderColor = 'var(--primary-emerald)';
            alertDiv.style.color = 'var(--primary-emerald)';
        } else {
            alertDiv.style.backgroundColor = 'rgba(139, 92, 246, 0.15)';
            alertDiv.style.borderColor = 'var(--primary-purple)';
            alertDiv.style.color = 'var(--cnm-purple-light, #c084fc)';
        }

        alertDiv.textContent = msg;
    }

    formOffline.addEventListener('submit', function (e) {
        e.preventDefault();
        if (isSubmitting) return;

        var scope = scopeSelect.value;
        var name = document.getElementById('offline_test_name').value.trim();
        var dateVal = document.getElementById('offline_test_date').value;
        var source = document.getElementById('test_source').value;
        var maxVal = maxMarksInput.value.trim();
        var maxMarks = parseFloat(maxVal) || 0;

        if (name === '' || maxVal === '') {
            showAlert('Test Name and Maximum Score are required.', 'red');
            return;
        }
        if (maxMarks <= 0) {
            showAlert('Maximum marks must be greater than zero.', 'red');
            return;
        }

        var logicalKey = name + '|' + scope + '|' + dateVal + '|' + source + '|' + maxMarks;

        var pMarks = 0;
        var cMarks = 0;
        var mbMarks = 0;
        var scoreObtained = 0;
        var subjectId = 0;
        var topicId = 0;
        var subTopicId = 0;
        var stream = '';

        if (scope === 'full_syllabus') {
            var pVal = physicsInput.value.trim();
            var cVal = chemistryInput.value.trim();
            var mbVal = mathBioInput.value.trim();
            stream = streamSelect.value;

            if (pVal === '' || cVal === '' || mbVal === '') {
                showAlert('Please provide Physics, Chemistry, and Math/Bio marks.', 'red');
                return;
            }

            pMarks = parseFloat(pVal);
            cMarks = parseFloat(cVal);
            mbMarks = parseFloat(mbVal);

            if (isNaN(pMarks) || isNaN(cMarks) || isNaN(mbMarks)) {
                showAlert('Please provide valid numeric marks for all subjects.', 'red');
                return;
            }

            scoreObtained = pMarks + cMarks + mbMarks;

            if (pMarks > maxMarks || cMarks > maxMarks || mbMarks > maxMarks) {
                showAlert('Individual subject marks cannot exceed Maximum Score (' + maxMarks + ').', 'red');
                return;
            }
            if (pMarks < -maxMarks || cMarks < -maxMarks || mbMarks < -maxMarks) {
                showAlert('Individual subject marks cannot be below -' + maxMarks + '.', 'red');
                return;
            }
        } else {
            var scoreVal = scoreObtainedInput.value.trim();
            if (scoreVal === '') {
                showAlert('Score obtained is required.', 'red');
                return;
            }
            scoreObtained = parseFloat(scoreVal);
            if (isNaN(scoreObtained)) {
                showAlert('Score obtained must be a valid number.', 'red');
                return;
            }
            if (scoreObtained < -maxMarks) {
                showAlert('Score obtained cannot be below -' + maxMarks + '.', 'red');
                return;
            }

            subjectId = parseInt(subjectSelect.value, 10) || 0;
            if (subjectId <= 0) {
                showAlert('Please select a Subject.', 'red');
                return;
            }

            if (scope === 'chapter_test') {
                topicId = parseInt(topicSelect.value, 10) || 0;
                subTopicId = parseInt(subTopicSelect.value, 10) || 0;
                if (topicId <= 0 || subTopicId <= 0) {
                    showAlert('Please select Topic and Subtopic.', 'red');
                    return;
                }
            }
        }

        if (scoreObtained > maxMarks) {
            showAlert('Score obtained (' + scoreObtained + ') cannot exceed Maximum Score (' + maxMarks + ').', 'red');
            return;
        }
        if (scoreObtained < -maxMarks) {
            showAlert('Score obtained (' + scoreObtained + ') cannot be below -' + maxMarks + '.', 'red');
            return;
        }

        var subTopicIds = [];
        if (scope === 'chapter_test') {
            if (scoreObtained < maxMarks && subTopicId > 0) {
                subTopicIds = [subTopicId];
            }
        } else {
            var checkedBoxes = document.querySelectorAll('input[name="offline_sub_topics[]"]:checked');
            subTopicIds = Array.from(checkedBoxes).map(function (cb) { return parseInt(cb.value, 10); });
        }

        isSubmitting = true;
        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Saving Result...';
        btnSubmit.style.opacity = '0.6';

        var actionId = getOrCreateActionId(logicalKey);

        var payload = {
            action_id: actionId,
            test_name: name,
            attempt_date: dateVal,
            test_scope: scope,
            test_source: source,
            max_marks: maxMarks,
            physics_marks: scope === 'full_syllabus' ? pMarks : null,
            chemistry_marks: scope === 'full_syllabus' ? cMarks : null,
            math_bio_marks: scope === 'full_syllabus' ? mbMarks : null,
            score_obtained: scoreObtained,
            subject_stream: scope === 'full_syllabus' ? stream : 'JEE',
            subject_id: subjectId,
            topic_id: topicId,
            sub_topic_id: subTopicId,
            incorrect_sub_topics: subTopicIds,
            student_id: studentId
        };

        showAlert('Saving test result...', 'indigo');

        fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            },
            body: JSON.stringify(payload)
        })
        .then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok) throw new Error(data.error || 'Server error saving test result.');
                return data;
            });
        })
        .then(function () {
            resetActionId();
            isSubmitting = false;
            showAlert('Test result successfully logged! Redirecting back to Test History...', 'green');
            setTimeout(function () {
                if (window.location.pathname.indexOf('/dashboard') !== -1) {
                    window.location.hash = 'test-history';
                    window.location.reload();
                } else {
                    window.location.href = redirectUrl;
                }
            }, 1200);
        })
        .catch(function (err) {
            showAlert(err.message, 'red');
            isSubmitting = false;
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Save Test Result';
            btnSubmit.style.opacity = '1';
        });
    });
});
