<?php
/**
 * Shared Desktop Styling and Component Framework for REWIRE Module.
 */
$userTargetExam = 'JEE';
if (isset($dto->studentId)) {
    $metaExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
    if ($metaExam) {
        $userTargetExam = strtoupper($metaExam);
}
}

$subjectsList = ($userTargetExam === 'NEET') 
    ? ['Physics', 'Chemistry', 'Biology'] 
    : ['Physics', 'Chemistry', 'Mathematics'];
?>
<?php
$rewireSharedBoot = [
    'root'       => esc_url_raw(rest_url()),
    'nonce'      => wp_create_nonce('wp_rest'),
    'student_id' => (int) ($dto->studentId ?? get_current_user_id()),
];
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
?>
<script id="cnmRewireSharedBoot" type="application/json"><?php echo wp_json_encode($rewireSharedBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
