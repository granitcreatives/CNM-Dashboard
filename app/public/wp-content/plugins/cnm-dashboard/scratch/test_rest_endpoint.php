<?php
// Test REST route registration and priority engine output
require_once __DIR__ . '/../app/Services/ChapterWeightageData.php';
require_once __DIR__ . '/../app/Services/ChapterPriorityEngine.php';

use CNM\Dashboard\Services\ChapterPriorityEngine;

$studentId = 1;
$targetExam = 'JEE';
$currentClass = 'Class 12';
$savedGrades = [
    md5('Class 12_Physics_01 Electrostatics') => 'C',
    md5('Class 12_Physics_03 Current Electricity') => 'B',
    md5('Class 12_Physics_10 Modern Physics') => 'A'
];

$allPriorities = ChapterPriorityEngine::calculateAllPriorities($studentId, $targetExam, $currentClass, $savedGrades);
$recommendations = ChapterPriorityEngine::getWeeklyRecommendations($studentId, $targetExam, $currentClass, 3);

$responsePayload = [
    'success'         => true,
    'exam'            => $targetExam,
    'class'           => $currentClass,
    'recommendations' => $recommendations,
    'priorities_count' => count($allPriorities),
    'sample_priority' => $allPriorities[0] ?? null
];

echo json_encode($responsePayload, JSON_PRETTY_PRINT);
