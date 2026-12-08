<?php
/**
 * Partial: Power Planner Data Hydration
 */
if (!defined('ABSPATH')) {
    return;
}

$studentId = $dto->studentId ?? get_current_user_id();
$user = get_userdata($studentId);
$studentName = $dto->userName ?? ($user ? $user->display_name : 'Student');

$targetExam = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE';
$targetExam = strtoupper(trim($targetExam));
$currentClass = get_user_meta($studentId, 'cnm_class', true) ?: '12';

$showBio = ($targetExam === 'NEET');
$activeSubjects = $showBio ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];

$kolkataTz = new \DateTimeZone('Asia/Kolkata');
$nowKolkata = new \DateTimeImmutable('now', $kolkataTz);
$todayDateKolkata = $nowKolkata->format('Y-m-d');
$defaultReviewDate = $nowKolkata->modify('+1 day')->format('Y-m-d');

$repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$savedState = $repo->getCurrentState($studentId, 'power_planner', 'default');
$savedData = ($savedState && isset($savedState->data_decoded)) ? $savedState->data_decoded : [];

$schemaVersion = $savedData['schemaVersion'] ?? 1;
$allPlannerMap = $savedData['planner'] ?? [];

$rankState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
$rankData = ($rankState && isset($rankState->data_decoded) && is_array($rankState->data_decoded)) ? $rankState->data_decoded : [];
if (empty($rankData)) {
    $metaRankData = get_user_meta($studentId, 'cnm_chapter_grades_data', true);
    if (is_array($metaRankData)) {
        $rankData = $metaRankData;
    }
}
$rankProfiles = \CNM\Dashboard\Services\ChapterPriorityEngine::extractChapterAssessmentProfiles($rankData, (int) $studentId);
$rankSnapshotGrades = [];
foreach ($rankProfiles as $chapKey => $prof) {
    if (!empty($prof['effective_grade'])) {
        $rankSnapshotGrades[(string) $chapKey] = (string) $prof['effective_grade'];
    }
}

$allPrioritiesForCheck = \CNM\Dashboard\Services\ChapterPriorityEngine::calculateAllPriorities($studentId, $targetExam, 'all', $rankSnapshotGrades, $rankProfiles);
$hasBcCandidates = !empty(array_filter($allPrioritiesForCheck, function ($item) {
    return in_array($item['grade'], ['B', 'C'], true) && !empty($item['weightage_available']) && ($item['priority_score'] ?? 0) > 0;
}));

$aiRecommendations = \CNM\Dashboard\Services\ChapterPriorityEngine::getWeeklyRecommendations($studentId, $targetExam, 'all', 3);

$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$timeBlocks  = [
    'Morning'      => ['time' => '6 AM – 9 AM',   'icon' => '☀️'],
    'Late Morning' => ['time' => '9 AM – 12 PM',  'icon' => '🌤️'],
    'Afternoon'    => ['time' => '12 PM – 3 PM',  'icon' => '☀️'],
    'Evening'      => ['time' => '6 PM – 8 PM',   'icon' => '🌇'],
    'Night'        => ['time' => '7 PM – 10 PM',  'icon' => '🌙'],
];

$chaptersMaster = function_exists('cnm_get_canonical_chapter_taxonomy')
    ? cnm_get_canonical_chapter_taxonomy(null, true)
    : [];

$approvedTaskTypes = ['Theory', 'Problem Solving', 'Revision', 'PYQs', 'Mock Test', 'Mock Analysis', 'Concept Review'];
