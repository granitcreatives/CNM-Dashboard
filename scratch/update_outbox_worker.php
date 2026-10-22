<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OutboxWorkerService.php';
$content = file_get_contents($file);

$targetCheck = "        \$isAutosave = (\$job && ((\$job->event_type ?? '') === 'tool_autosaved' || (\$job->event_name ?? '') === 'tool_autosaved'));\r\n        \$isTestAttempt = (\$job && ((\$job->event_type ?? '') === 'test_attempt_submitted' || (\$job->event_name ?? '') === 'test_attempt_submitted'));";

$replacementCheck = "        \$isAutosave = (\$job && ((\$job->event_type ?? '') === 'tool_autosaved' || (\$job->event_name ?? '') === 'tool_autosaved'));\r\n        \$isTestAttempt = (\$job && ((\$job->event_type ?? '') === 'test_attempt_submitted' || (\$job->event_name ?? '') === 'test_attempt_submitted'));\r\n        \$isLectureCompleted = (\$job && ((\$job->event_type ?? '') === 'lecture_completed' || (\$job->event_name ?? '') === 'lecture_completed'));";

if (strpos($content, $targetCheck) === false) {
    echo "targetCheck not found with CRLF, checking LF...\n";
    $targetCheck = "        \$isAutosave = (\$job && ((\$job->event_type ?? '') === 'tool_autosaved' || (\$job->event_name ?? '') === 'tool_autosaved'));\n        \$isTestAttempt = (\$job && ((\$job->event_type ?? '') === 'test_attempt_submitted' || (\$job->event_name ?? '') === 'test_attempt_submitted'));";
    $replacementCheck = "        \$isAutosave = (\$job && ((\$job->event_type ?? '') === 'tool_autosaved' || (\$job->event_name ?? '') === 'tool_autosaved'));\n        \$isTestAttempt = (\$job && ((\$job->event_type ?? '') === 'test_attempt_submitted' || (\$job->event_name ?? '') === 'test_attempt_submitted'));\n        \$isLectureCompleted = (\$job && ((\$job->event_type ?? '') === 'lecture_completed' || (\$job->event_name ?? '') === 'lecture_completed'));";
}

$content = str_replace($targetCheck, $replacementCheck, $content);

$targetConsumer = "} elseif (\$isAutosave) {";
$replacementConsumer = "} elseif (\$isLectureCompleted) {\r\n            // Lecture completion: update AI context, stage WhatsApp contract, and update dashboard snapshot.\r\n            // Explicitly excludes XP awarding and readiness recalculation (no invented policies).\r\n            \$consumers = [\r\n                'syncAIContextStore'          => function() use (\$studentId) {\r\n                    \$this->syncAIContextStore(\$studentId);\r\n                },\r\n                'stageWhatsAppNotification'   => function() use (\$studentId, \$payload) {\r\n                    \$this->stageWhatsAppNotificationContract(\$studentId, \$payload);\r\n                },\r\n                'updateDashboardSnapshot'      => function() use (\$studentId) {\r\n                    \$this->updateDashboardSnapshot(\$studentId);\r\n                },\r\n            ];\r\n        } elseif (\$isAutosave) {";

if (strpos($content, "\r\n") === false) {
    $replacementConsumer = str_replace("\r\n", "\n", $replacementConsumer);
}

$content = str_replace($targetConsumer, $replacementConsumer, $content);

$newMethod = "    /**\r\n     * Prepare WhatsApp notification event contract for lecture completion.\r\n     * Staged contract only - does NOT dispatch external network messages or WhatsApp calls.\r\n     *\r\n     * @param int   \$studentId\r\n     * @param array \$payload\r\n     * @return array Staged notification contract\r\n     */\r\n    public function stageWhatsAppNotificationContract(int \$studentId, array \$payload): array {\r\n        \$studentUser = get_userdata(\$studentId);\r\n        \$studentName = \$studentUser ? \$studentUser->display_name : \"Student #{\$studentId}\";\r\n        \$phone = (string) get_user_meta(\$studentId, 'phone_number', true);\r\n\r\n        \$contract = [\r\n            'event'               => 'lecture_completed',\r\n            'recipient_id'        => \$studentId,\r\n            'recipient_name'      => \$studentName,\r\n            'recipient_phone'     => \$phone,\r\n            'template_code'       => 'CNM_LECTURE_COMPLETION_V1',\r\n            'template_parameters' => [\r\n                'student_name'     => \$studentName,\r\n                'course_id'        => (int) (\$payload['course_id'] ?? 0),\r\n                'course_title'     => (string) (\$payload['course_title'] ?? 'Course'),\r\n                'lesson_id'        => (int) (\$payload['lesson_id'] ?? 0),\r\n                'lesson_title'     => (string) (\$payload['lesson_title'] ?? 'Lesson'),\r\n                'progress_percent' => (float) (\$payload['progress_percent'] ?? 100.0),\r\n                'completed_at'     => (string) (\$payload['completed_at'] ?? current_time('mysql')),\r\n            ],\r\n            'status'              => 'staged_contract_only',\r\n            'dispatched'          => false,\r\n            'created_at'          => current_time('mysql'),\r\n        ];\r\n\r\n        \$stagedQueue = get_user_meta(\$studentId, '_cnm_staged_whatsapp_notifications', true);\r\n        if (!is_array(\$stagedQueue)) {\r\n            \$stagedQueue = [];\r\n        }\r\n        \$stagedQueue[] = \$contract;\r\n        update_user_meta(\$studentId, '_cnm_staged_whatsapp_notifications', \$stagedQueue);\r\n\r\n        return \$contract;\r\n    }\r\n\r\n    public function awardTestXP(";

$targetMethod = "    public function awardTestXP(";
$content = str_replace($targetMethod, $newMethod, $content);

file_put_contents($file, $content);
echo "Successfully updated OutboxWorkerService.php\n";
