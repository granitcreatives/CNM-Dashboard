<?php
/**
 * Setup realistic Review Queue fixtures for Student 96
 */
require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;
$studentId = 96;

$repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$universalRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

$tz = $repo->getTimezone();
$now = new DateTimeImmutable('now', $tz);
$todayKolkata = $now->format('Y-m-d');
$overdueKolkata = $now->modify('-2 days')->format('Y-m-d');
$upcomingKolkata = $now->modify('+3 days')->format('Y-m-d');
$tomorrowKolkata = $now->modify('+1 day')->format('Y-m-d');

// Clean student 96 review records
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['student_id' => $studentId]);

// 1. Overdue item
$item1 = $repo->createItem($studentId, [
    'concept_title' => 'Arrhenius Equation & Activation Energy',
    'subject' => 'Chemistry',
    'chapter_link' => '04 Chemical Kinetics',
    'recall_prompt' => 'Write down the Arrhenius rate constant equation and the two-temperature logarithmic form.',
    'short_note' => "k = A * e^(-Ea / RT)\nln(k2 / k1) = (Ea / R) * (1/T1 - 1/T2)\nSlope of ln(k) vs 1/T is -Ea/R.",
    'next_review_date' => $overdueKolkata
]);

// 2. Due Today item
$item2 = $repo->createItem($studentId, [
    'concept_title' => 'Bernoulli Principle & Continuity Equation',
    'subject' => 'Physics',
    'chapter_link' => '10 Mechanical Properties of Fluids',
    'recall_prompt' => 'State the equation of continuity and Bernoulli equation along with physical assumptions.',
    'short_note' => "Continuity: A1 * v1 = A2 * v2 (incompressible flow)\nBernoulli: P + 1/2 * rho * v^2 + rho * g * h = Constant\nAssumptions: Incompressible, non-viscous, irrotational, streamline flow.",
    'next_review_date' => $todayKolkata
]);

// Record a previous review attempt for item2 (partly recalled)
$subId2 = 'sub_seed_' . wp_generate_uuid4();
$repo->recordReview(
    $subId2,
    $item2['item_uid'],
    $studentId,
    'partly_recalled',
    $todayKolkata
);

// 3. Upcoming item (Advanced recall step)
$item3 = $repo->createItem($studentId, [
    'concept_title' => 'Faraday Law of Induction & Lenz Law',
    'subject' => 'Physics',
    'chapter_link' => '06 Electromagnetic Induction',
    'recall_prompt' => 'State Faraday\'s flux rule and Lenz\'s Law conservation of energy principle.',
    'short_note' => "emf = - d(Phi_B) / dt\nLenz's Law: Induced current opposes the change in flux that produces it.",
    'next_review_date' => $upcomingKolkata
]);

// Advance item3 by 2 recall attempts
$subId3a = 'sub_seed_' . wp_generate_uuid4();
$repo->recordReview($subId3a, $item3['item_uid'], $studentId, 'recalled_independently');
$subId3b = 'sub_seed_' . wp_generate_uuid4();
$repo->recordReview($subId3b, $item3['item_uid'], $studentId, 'recalled_independently', $upcomingKolkata);

// 4. Schedule a Revision Task for item2 in Weekly Power Planner
$schedRes = $repo->schedulePlannerTask(
    $item2['item_uid'],
    $studentId,
    $todayKolkata,
    'Morning',
    45,
    'Active Recall Revision: Fluids & Bernoulli'
);

echo "Student 96 fixtures initialized successfully:" . PHP_EOL;
echo "- Overdue: {$item1['item_uid']} ({$overdueKolkata})" . PHP_EOL;
echo "- Due Today: {$item2['item_uid']} ({$todayKolkata})" . PHP_EOL;
echo "- Upcoming: {$item3['item_uid']} ({$upcomingKolkata})" . PHP_EOL;
echo "- Revision Task scheduled: " . ($schedRes['success'] ? 'YES' : 'NO') . PHP_EOL;
