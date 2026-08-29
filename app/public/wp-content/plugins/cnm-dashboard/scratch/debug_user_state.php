<?php
// Debug CLI script to inspect saved rank_snapshot and power_planner state in database
require_once 'c:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\ChapterWeightageData;

echo "==================================================\n";
echo "DATABASE STATE DIAGNOSTIC AUDIT\n";
echo "==================================================\n\n";

$users = get_users(['fields' => ['ID', 'user_login', 'display_name']]);
echo "Found " . count($users) . " users in WordPress DB:\n";
foreach ($users as $u) {
    echo " - ID: {$u->ID} | Login: {$u->user_login} | Name: {$u->display_name}\n";
}

$currentUserId = get_current_user_id() ?: 1;
echo "\nTarget User ID for audit: {$currentUserId}\n";

$repo = cnm_app(UniversalToolRepository::class);

$rankState = $repo->getCurrentState($currentUserId, 'rank_snapshot', 'default');
echo "\n[Rank Snapshot Storage]\n";
if ($rankState) {
    echo "State ID: {$rankState->id}\n";
    echo "Updated At: {$rankState->updated_at}\n";
    $data = $rankState->data_decoded;
    echo "Data Keys: " . implode(', ', array_keys($data)) . "\n";
    $grades = $data['grades'] ?? [];
    echo "Total Saved Grades in DB: " . count($grades) . "\n";
    echo "Sample Grades:\n";
    $count = 0;
    foreach ($grades as $k => $v) {
        echo "   - {$k} => {$v}\n";
        $count++;
        if ($count >= 10) break;
    }
} else {
    echo "⚠️ NO rank_snapshot state found in cnm_universal_tool_states table for user {$currentUserId}!\n";
}

$userMetaGrades = get_user_meta($currentUserId, 'cnm_chapter_grades_data', true);
echo "\n[User Meta Storage (cnm_chapter_grades_data)]\n";
if ($userMetaGrades) {
    $mGrades = $userMetaGrades['grades'] ?? [];
    echo "Total Grades in User Meta: " . count($mGrades) . "\n";
} else {
    echo "No user meta grades found.\n";
}

$targetExam = get_user_meta($currentUserId, 'cnm_target_exam', true) ?: 'JEE';
$currentClass = get_user_meta($currentUserId, 'cnm_class', true) ?: '12';

echo "\n[User Preferences]\n";
echo "Target Exam: {$targetExam}\n";
echo "Current Class: {$currentClass}\n";

echo "\n[Testing getWeeklyRecommendations()]\n";
$recs = ChapterPriorityEngine::getWeeklyRecommendations($currentUserId, $targetExam, $currentClass, 3);
echo "Recommendations returned count: " . count($recs) . "\n";
if (!empty($recs)) {
    foreach ($recs as $r) {
        echo " - {$r['chapter']} | {$r['subject']} | Grade: {$r['grade']} | Weight: {$r['weightage_label']} | Score: {$r['priority_score']} | Level: {$r['priority_level']}\n";
    }
} else {
    echo "⚠️ getWeeklyRecommendations returned EMPTY ARRAY []!\n";
}
