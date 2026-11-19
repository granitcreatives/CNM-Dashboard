<?php
declare(strict_types=1);

/**
 * Bounded Backend Verification Suite: REFOCUS Progress & Wins v1
 *
 * Covers Section 16 backend acceptance requirements:
 * 1. Date range resolution (`this_week` default, `last_week`, validated `custom` range, `"Week so far"` badge, invalid/inverted date rejection).
 * 2. Consistency & Streak Engine integration: current streak, explicit endpoint (`Through ... · Today in progress` vs `Qualified today`),
 *    best streak, qualifying days, `"How this is counted"`, unfinished today non-breaking rule, and calendar day states
 *    (`qualifying`, `other_activity`, `no_record`, `today_in_progress`, `future`, `"No recorded activity is not proof of no study"`).
 * 3. Recorded Focus Time vs Manually Reported Study Time strict separation, eligible session count, and average Focus Block duration
 *    (`eligible_duration / eligible_session_count`).
 * 4. Daily Missions outcomes (`completed`, `partial`, `blocked`, `could_not_start`, `unfinished_scheduled`) and dated link.
 * 5. Practice & Question Engagement: independent practice (`independent_correct / (independent_correct + independent_incorrect)`),
 *    assisted practice (hints used), solution-viewed count, and overlap handling without distorting independent accuracy.
 * 6. Mock Autopsy corrections, reassessments, Weekly Review completion, Strategy Session trials/follow-ups (`Student-reported`),
 *    Rank Snapshot topic rating changes (`Student-reported`), and Blueprint limitation note.
 * 7. Deterministic suggested win selection (favours valid favourited win, then recent valid win; never claims to detect low mood).
 * 8. Win Vault deduplication, badges (`Recorded achievement` vs `Student-reported`), search, source/date/favourite filters, sort, and pagination.
 * 9. Activity History ordering (`study_date DESC, recorded_at DESC`), dual-date display when `study_date != recorded_date`, and filtering.
 * 10. Evidence Detail provenance separation (`original_evidence` vs `current_source_state` vs `subsequent_changes`) when a completed
 *     Daily Mission task is later edited (`superseded`) or reopened (`corrected`), preserving original completion title and objective version.
 * 11. XP Rewards Ledger & Reversal (`XPService::reverseTransaction`): marks original transaction `is_reversed = 1`, inserts linked negative
 *     reversal entry, updates net XP, and marks Win Vault achievement `reward_reversed` with distinguishable original and reversal entries.
 * 12. Personal-win create/edit/delete: validates required title and student-local occurrence date (rejects invalid calendar dates and future dates),
 *     separates `occurrence_date` from server `recorded_at`, labels `Student-reported`, awards `0` XP, does not alter streaks,
 *     and refuses modifying recorded achievements (`403`) or another student's personal win (`403`).
 * 13. Favourites (`favourite: true/false`) and private annotations (`"Private note · Why this mattered to me"`): explicit, idempotent, `0` XP.
 * 14. Read-only GET invariant: `GET /refocus/progress-wins` and `GET /refocus/progress-wins/evidence` perform zero DB writes.
 * 15. Write failure (`503` checkpoint), identical `action_id` retry idempotency, changed-payload `409`, and stale version `409`.
 * 16. Access control & privacy scoping: unauthenticated `401`, unentitled `403`, cross-student `403`, parent read-only privacy redaction
 *     (personal wins, favourites, and private notes stripped; parent writes refused `403`), mentor refusal (`403`), and baseline invariants.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Controllers\RefocusProgressWinsController;
use CNM\Dashboard\App\Services\Refocus\MockAutopsyService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\ProgressWinsService;
use CNM\Dashboard\App\Services\Refocus\WeeklyReviewService;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Services\XPService;

TableInstaller::install();

global $wpdb;

$passed   = 0;
$failed   = 0;
$failures = [];

function assert_pw(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $msg = $detail !== '' ? "{$label} — {$detail}" : $label;
        $failures[] = $msg;
        echo "[FAIL] {$msg}\n";
    }
}

echo "=== REFOCUS Progress & Wins v1 Backend Verification Suite ===\n";
echo 'Executed at: ' . gmdate('Y-m-d\TH:i:s\Z') . "\n\n";

// Capture pre-test baseline invariants
$scoreRow167Before  = (string) $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
$s96ToolCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before     = $wpdb->get_row("SELECT updated_at, data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$founderRevsBefore  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

$createdUserIds = [];

function cleanup_pw_fixtures(): void
{
    global $wpdb, $createdUserIds;

    if (!empty($createdUserIds)) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($createdUserIds as $uid) {
            $uid = (int) $uid;
            delete_option('cnm_pw_fail_checkpoint_' . $uid);
            delete_option('cnm_xp_fail_checkpoint_' . $uid);
            delete_user_meta($uid, 'cnm_test_pw_now');
            $wpdb->delete($wpdb->prefix . 'cnm_win_vault', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_progress_wins_state', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_xp_transactions', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_focus_sessions', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_streaks', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_checkpoint_attempts', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_practice_events', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_practice_reassessments', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_practice_reassessment_attempts', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_mock_autopsies', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_items', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_weekly_reviews', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_strategy_applications', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
            wp_delete_user($uid);
        }
    }
}

register_shutdown_function('cleanup_pw_fixtures');

/**
 * Helper to invoke a controller method via WP_REST_Request
 *
 * @param array<string, mixed> $params
 * @param string               $method
 * @return array{status:int,data:array<string,mixed>}
 */
function call_pw_endpoint(RefocusProgressWinsController $ctrl, string $actionMethod, array $params = [], string $httpMethod = 'GET'): array
{
    $req = new WP_REST_Request($httpMethod, '/cnm-dashboard/v1/refocus/progress-wins');
    if ($httpMethod === 'GET') {
        foreach ($params as $k => $v) {
            $req->set_param($k, $v);
        }
    } else {
        $req->set_header('Content-Type', 'application/json');
        $req->set_body(wp_json_encode($params));
        foreach ($params as $k => $v) {
            $req->set_param($k, $v);
        }
    }
    $res  = $ctrl->{$actionMethod}($req);
    $code = $res->get_status();
    $data = (array) $res->get_data();
    return ['status' => $code, 'data' => $data];
}

try {
    $suffix = bin2hex(random_bytes(4));

    // Create disposable users:
    // 1. Entitled Student A
    $studentA = (int) wp_insert_user([
        'user_login'   => 'pw_student_a_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'pw_student_a_' . $suffix . '@example.test',
        'display_name' => 'Aarav Progress Fixture',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentA;
    update_user_meta($studentA, 'cnm_is_test_fixture', 1);

    // 2. Entitled Student B (for cross-student isolation)
    $studentB = (int) wp_insert_user([
        'user_login'   => 'pw_student_b_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'pw_student_b_' . $suffix . '@example.test',
        'display_name' => 'Diya Isolation Fixture',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentB;
    update_user_meta($studentB, 'cnm_is_test_fixture', 1);

    // 3. Unentitled Student C
    $studentUnentitled = (int) wp_insert_user([
        'user_login'   => 'pw_student_c_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'pw_student_c_' . $suffix . '@example.test',
        'display_name' => 'Unentitled Student Fixture',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentUnentitled;
    update_user_meta($studentUnentitled, 'cnm_is_test_fixture', 1);

    // 4. Linked Parent for Student A
    $parentA = (int) wp_insert_user([
        'user_login'   => 'pw_parent_a_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'pw_parent_a_' . $suffix . '@example.test',
        'display_name' => 'Parent of Aarav',
        'role'         => 'parent',
    ]);
    $createdUserIds[] = $parentA;
    update_user_meta($parentA, 'cnm_is_test_fixture', 1);

    // 5. Unlinked Parent
    $parentUnlinked = (int) wp_insert_user([
        'user_login'   => 'pw_parent_u_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'pw_parent_u_' . $suffix . '@example.test',
        'display_name' => 'Unlinked Parent',
        'role'         => 'parent',
    ]);
    $createdUserIds[] = $parentUnlinked;
    update_user_meta($parentUnlinked, 'cnm_is_test_fixture', 1);

    // 6. Assigned Mentor for Student A
    $mentorA = (int) wp_insert_user([
        'user_login'   => 'pw_mentor_a_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'pw_mentor_a_' . $suffix . '@example.test',
        'display_name' => 'Assigned Mentor',
        'role'         => 'mentor',
    ]);
    $createdUserIds[] = $mentorA;
    update_user_meta($mentorA, 'cnm_is_test_fixture', 1);

    // Grant active REFOCUS entitlements to Student A & Student B
    $entitlementRepo = new \CNM\Dashboard\Database\EntitlementRepository($wpdb);
    foreach ([$studentA, $studentB] as $sid) {
        $entitlementRepo->grantEntitlement((int) $sid, 'refocus', ['is_unlimited' => true, 'is_test_fixture' => true]);
    }

    // Link Parent A -> Student A
    $wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
        'parent_id'  => $parentA,
        'student_id' => $studentA,
        'created_at' => current_time('mysql'),
    ]);

    // Link Mentor A -> Student A
    update_user_meta($studentA, 'cnm_assigned_mentor_id', $mentorA);

    // Pin Student A & Student B deterministic "now" to Wednesday 2026-11-04 14:30:00 Asia/Kolkata
    // (Current week: Monday 2026-11-02 .. Sunday 2026-11-08; today = 2026-11-04 -> incomplete current week)
    update_user_meta($studentA, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($studentA, 'cnm_test_pw_now', '2026-11-04 14:30:00');
    update_user_meta($studentB, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($studentB, 'cnm_test_pw_now', '2026-11-04 14:30:00');

    $ctrl      = new RefocusProgressWinsController();
    $service   = new ProgressWinsService();
    $xpService = new XPService();

    // -------------------------------------------------------------------------
    // SECTION 1: Access Control & First-Visit / Zero Read Side-Effects
    // -------------------------------------------------------------------------
    wp_set_current_user(0);
    $resUnauth = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    assert_pw($resUnauth['status'] === 401, '1.1 Unauthenticated GET /refocus/progress-wins returns 401');

    wp_set_current_user($studentUnentitled);
    $resUnent = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    assert_pw($resUnent['status'] === 403 && ($resUnent['data']['code'] ?? '') === 'refocus_entitlement_required', '1.2 Unentitled student GET returns 403 refocus_entitlement_required');

    wp_set_current_user($mentorA);
    $resMentor = call_pw_endpoint($ctrl, 'getWorkspace', ['student_id' => $studentA], 'GET');
    assert_pw($resMentor['status'] === 403 && ($resMentor['data']['code'] ?? '') === 'mentor_access_forbidden', '1.3 Assigned mentor GET is refused with 403 mentor_access_forbidden');

    wp_set_current_user($parentUnlinked);
    $resUnlinkedParent = call_pw_endpoint($ctrl, 'getWorkspace', ['student_id' => $studentA], 'GET');
    assert_pw($resUnlinkedParent['status'] === 403, '1.4 Unlinked parent GET is refused with 403');

    wp_set_current_user($studentB);
    $resCrossStudent = call_pw_endpoint($ctrl, 'getWorkspace', ['student_id' => $studentA], 'GET');
    assert_pw($resCrossStudent['status'] === 403 && ($resCrossStudent['data']['code'] ?? '') === 'forbidden_student_scope', '1.5 Student B requesting Student A returns 403 forbidden_student_scope');

    // First-visit state for Student A (0 activity, 0 wins, 0 DB writes on GET)
    wp_set_current_user($studentA);
    $winsBeforeRead  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentA));
    $xpBeforeRead    = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentA));
    $stateBeforeRead = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d", $studentA));

    $resFirstVisit = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    $wsFirst       = $resFirstVisit['data']['workspace'] ?? [];

    $winsAfterRead  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentA));
    $xpAfterRead    = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentA));
    $stateAfterRead = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d", $studentA));

    assert_pw($resFirstVisit['status'] === 200 && ($wsFirst['workspace_state'] ?? '') === 'first_visit', '1.6 Clean student returns workspace_state = first_visit with zero seeded mockup numbers');
    assert_pw($winsBeforeRead === $winsAfterRead && $xpBeforeRead === $xpAfterRead && $stateBeforeRead === $stateAfterRead, '1.7 GET /refocus/progress-wins performs zero database writes');
    assert_pw(
        ($wsFirst['date_range']['preset'] ?? '') === 'this_week'
        && ($wsFirst['date_range']['start_date'] ?? '') === '2026-11-02'
        && ($wsFirst['date_range']['end_date'] ?? '') === '2026-11-08'
        && !empty($wsFirst['date_range']['is_week_so_far'])
        && ($wsFirst['date_range']['week_so_far_badge'] ?? '') === 'Week so far',
        '1.8 Default range is This week (2026-11-02..2026-11-08) with "Week so far" badge when today is 2026-11-04'
    );

    // Date range validation checks
    $resLastWeek = call_pw_endpoint($ctrl, 'getWorkspace', ['range_preset' => 'last_week'], 'GET');
    assert_pw(
        $resLastWeek['status'] === 200
        && ($resLastWeek['data']['workspace']['date_range']['start_date'] ?? '') === '2026-10-26'
        && ($resLastWeek['data']['workspace']['date_range']['end_date'] ?? '') === '2026-11-01'
        && empty($resLastWeek['data']['workspace']['date_range']['is_week_so_far']),
        '1.9 Last week preset resolves 2026-10-26..2026-11-01 without Week so far badge'
    );

    $resInvalidRange = call_pw_endpoint($ctrl, 'getWorkspace', ['range_preset' => 'custom', 'start_date' => '2026-11-05', 'end_date' => '2026-11-01'], 'GET');
    assert_pw($resInvalidRange['status'] === 400 && ($resInvalidRange['data']['code'] ?? '') === 'invalid_parameters', '1.10 Inverted custom date range returns 400 invalid_parameters');

    $resBadCalDate = call_pw_endpoint($ctrl, 'getWorkspace', ['range_preset' => 'custom', 'start_date' => '2026-02-30', 'end_date' => '2026-03-02'], 'GET');
    assert_pw($resBadCalDate['status'] === 400, '1.11 Impossible calendar date (2026-02-30) returns 400');

    // -------------------------------------------------------------------------
    // SECTION 2: Populate Multi-Source Connected Evidence for Student A
    // -------------------------------------------------------------------------
    // 2A. Focus Blocks:
    // - Session 1 on 2026-11-02 (Monday): completed, 1800s (30m) -> qualifies 2026-11-02
    // - Session 2 on 2026-11-03 (Tuesday): finished_early, 1500s (25m) -> qualifies 2026-11-03
    // - Session 3 on 2026-11-04 (Wednesday / Today): completed, 600s (10m) -> < 25m, other activity on today (today remains in_progress)
    // - Session 4 on 2026-11-02: abandoned, 900s -> excluded from eligible focus time and session count
    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'student_id'                 => $studentA,
        'session_uuid'               => 'fb-uuid-mon-' . $suffix,
        'subject_label'              => 'Physics',
        'chapter_label'              => 'Electrostatics',
        'objective'                  => 'Gauss Law Derivations',
        'duration_seconds'           => 1800,
        'confirmed_duration_seconds' => 1800,
        'completion_status'          => 'completed',
        'daily_attribution_json'     => wp_json_encode(['2026-11-02' => 1800]),
        'started_at'                 => '2026-11-02 09:00:00',
        'completed_at'               => '2026-11-02 09:30:00',
    ]);
    $focusIdMon = (int) $wpdb->insert_id;

    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'student_id'                 => $studentA,
        'session_uuid'               => 'fb-uuid-tue-' . $suffix,
        'subject_label'              => 'Chemistry',
        'chapter_label'              => 'Thermodynamics',
        'objective'                  => 'First Law Numericals',
        'duration_seconds'           => 1500,
        'confirmed_duration_seconds' => 1500,
        'completion_status'          => 'finished_early',
        'daily_attribution_json'     => wp_json_encode(['2026-11-03' => 1500]),
        'started_at'                 => '2026-11-03 10:00:00',
        'completed_at'               => '2026-11-03 10:25:00',
    ]);
    $focusIdTue = (int) $wpdb->insert_id;

    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'student_id'                 => $studentA,
        'session_uuid'               => 'fb-uuid-wed-' . $suffix,
        'subject_label'              => 'Mathematics',
        'chapter_label'              => 'Calculus',
        'objective'                  => 'Definite Integrals Warmup',
        'duration_seconds'           => 600,
        'confirmed_duration_seconds' => 600,
        'completion_status'          => 'completed',
        'daily_attribution_json'     => wp_json_encode(['2026-11-04' => 600]),
        'started_at'                 => '2026-11-04 08:00:00',
        'completed_at'               => '2026-11-04 08:10:00',
    ]);
    $focusIdWed = (int) $wpdb->insert_id;

    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'student_id'                 => $studentA,
        'session_uuid'               => 'fb-uuid-aband-' . $suffix,
        'subject_label'              => 'Physics',
        'chapter_label'              => 'Optics',
        'objective'                  => 'Abandoned Session',
        'duration_seconds'           => 900,
        'confirmed_duration_seconds' => 900,
        'completion_status'          => 'abandoned',
        'daily_attribution_json'     => wp_json_encode(['2026-11-02' => 900]),
        'started_at'                 => '2026-11-02 18:00:00',
        'completed_at'               => '2026-11-02 18:15:00',
    ]);

    // Record Win Vault + XP for Monday Focus Block
    DashboardController::recordWinEvent($studentA, [
        'event_key'          => "focus_block_session_{$studentA}_{$focusIdMon}",
        'source_tool'        => 'focus_blocks',
        'source_event'       => 'session_completed',
        'title'              => 'Focus Block Completed: Gauss Law Derivations',
        'description'        => 'Completed 30m Focus Block in Physics.',
        'category'           => 'FOCUS',
        'xp_earned'          => 50,
        'occurrence_date'    => '2026-11-02',
        'evidence_reference' => "Focus Session #{$focusIdMon}",
        'metadata'           => ['session_id' => $focusIdMon, 'study_date' => '2026-11-02'],
    ]);
    $xpService->awardXP($studentA, 50, 'focus_blocks', "focus_session_{$focusIdMon}");
    $wpdb->update(
        $wpdb->prefix . 'cnm_xp_transactions',
        ['earned_at' => '2026-11-02 10:00:00'],
        ['student_id' => $studentA, 'source_id' => "focus_session_{$focusIdMon}"]
    );

    // 2B. Canonical Planner & Daily Missions (`power_planner/default`):
    // - Task 1 (`t_mon_1`, 2026-11-02): completed (Objective v1), manual_reported_minutes = 45 (no linked focus block)
    //   Later edited in live plan to Objective v2 ("Edited Gauss Law Sheet v2") while preserving Objective v1 in completion_history!
    // - Task 2 (`t_tue_partial`, 2026-11-03): partial outcome, manual_reported_minutes = 20
    // - Task 3 (`t_tue_blocked`, 2026-11-03): blocked outcome with private blocked_reason
    // - Task 4 (`t_tue_unfin`, 2026-11-03): scheduled past task left Not Started (unfinished scheduled)
    $plannerPayload = [
        'revision' => 4,
        'planner'  => [
            '2026-11-02' => [
                'blocks' => [
                    [
                        'id'                 => 't_mon_1',
                        'title'              => 'Edited Gauss Law Sheet v2',
                        'subject'            => 'Physics',
                        'chapter'            => 'Electrostatics',
                        'scheduled_date'     => '2026-11-02',
                        'duration'           => 60,
                        'status'             => 'Not Started',
                        'outcome_state'      => null,
                        'is_completed'       => false,
                        'objective_version'  => 2,
                        'completion_history' => [
                            [
                                'entry_id'                => 'cmp_t_mon_1_v1',
                                'action'                  => 'completed',
                                'objective_version'       => 1,
                                'study_date'              => '2026-11-02',
                                'scheduled_date'          => '2026-11-02',
                                'recorded_at'             => '2026-11-02T11:15:00+05:30',
                                'timestamp'               => '2026-11-02 11:15:00',
                                'manual_reported_minutes' => 45,
                                'completion_valid'        => true,
                                'completion_evidence'     => [
                                    'id'                      => 't_mon_1',
                                    'task_id'                 => 't_mon_1',
                                    'objective_version'       => 1,
                                    'title'                   => 'Original Gauss Law Sheet v1',
                                    'subject'                 => 'Physics',
                                    'chapter'                 => 'Electrostatics',
                                    'study_date'              => '2026-11-02',
                                    'scheduled_date'          => '2026-11-02',
                                    'completed_at'            => '2026-11-02 11:15:00',
                                    'recorded_at'             => '2026-11-02T11:15:00+05:30',
                                    'manual_reported_minutes' => 45,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            '2026-11-03' => [
                'blocks' => [
                    [
                        'id'                 => 't_tue_partial',
                        'title'              => 'Thermodynamics Problem Set A',
                        'subject'            => 'Chemistry',
                        'chapter'            => 'Thermodynamics',
                        'scheduled_date'     => '2026-11-03',
                        'duration'           => 45,
                        'status'             => 'Partially Completed',
                        'outcome_state'      => 'partial',
                        'last_outcome_date'  => '2026-11-03',
                        'is_completed'       => false,
                        'objective_version'  => 1,
                        'updated_at'         => '2026-11-03 19:00:00',
                        'completion_history' => [
                            [
                                'entry_id'                => 'part_t_tue_1',
                                'action'                  => 'partial',
                                'objective_version'       => 1,
                                'study_date'              => '2026-11-03',
                                'scheduled_date'          => '2026-11-03',
                                'recorded_at'             => '2026-11-03T19:00:00+05:30',
                                'timestamp'               => '2026-11-03 19:00:00',
                                'manual_reported_minutes' => 20,
                                'outcome'                 => 'Completed first 12 problems',
                            ],
                        ],
                    ],
                    [
                        'id'                => 't_tue_blocked',
                        'title'             => 'Ionic Equilibrium Advanced Sheet',
                        'subject'           => 'Chemistry',
                        'chapter'           => 'Equilibrium',
                        'scheduled_date'    => '2026-11-03',
                        'duration'          => 60,
                        'status'            => 'Blocked',
                        'outcome_state'     => 'blocked',
                        'last_outcome_date' => '2026-11-03',
                        'blocked_reason'    => 'Confused by buffer capacity sign convention',
                        'next_step'         => 'Ask mentor in next session',
                        'is_completed'      => false,
                        'objective_version' => 1,
                        'updated_at'        => '2026-11-03 20:00:00',
                    ],
                    [
                        'id'                => 't_tue_unfin',
                        'title'             => 'Coordinate Geometry Revision',
                        'subject'           => 'Mathematics',
                        'chapter'           => 'Conic Sections',
                        'scheduled_date'    => '2026-11-03',
                        'duration'          => 40,
                        'status'            => 'Not Started',
                        'outcome_state'     => null,
                        'is_completed'      => false,
                        'objective_version' => 1,
                    ],
                ],
            ],
        ],
    ];
    $toolRepo = new \CNM\Dashboard\Database\UniversalToolRepository($wpdb);
    $toolRepo->saveState($studentA, 'power_planner', 'default', $plannerPayload, 'active');

    // Record Win Vault + XP for Task 1 Objective v1 completion
    $missionWinRes = DashboardController::recordWinEvent($studentA, [
        'event_key'          => "mission_{$studentA}_t_mon_1_v1",
        'source_tool'        => 'daily_missions',
        'source_event'       => 'mission_completed',
        'title'              => 'Daily Mission Completed: Original Gauss Law Sheet v1',
        'description'        => 'Completed Physics mission on 2026-11-02.',
        'category'           => 'EXECUTION',
        'xp_earned'          => 25,
        'occurrence_date'    => '2026-11-02',
        'evidence_reference' => 'Daily Mission · t_mon_1 · Objective v1',
        'metadata'           => [
            'task_id'           => 't_mon_1',
            'objective_version' => 1,
            'study_date'        => '2026-11-02',
            'original_title'    => 'Original Gauss Law Sheet v1',
        ],
    ]);
    $missionWinId = is_array($missionWinRes)
        ? (int) ($missionWinRes['win_id'] ?? 0)
        : (int) $missionWinRes;
    if ($missionWinId <= 0) {
        $missionWinId = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT win_id FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d AND event_key = %s LIMIT 1",
            $studentA,
            "mission_{$studentA}_t_mon_1_v1"
        ));
    }
    $xpService->awardXP($studentA, 25, 'daily_missions', 'mission_complete_t_mon_1_v1');
    $wpdb->update(
        $wpdb->prefix . 'cnm_xp_transactions',
        ['earned_at' => '2026-11-02 11:15:00'],
        ['student_id' => $studentA, 'source_id' => 'mission_complete_t_mon_1_v1']
    );

    // 2C. Practice & Question Engagement (Independent vs Assisted vs Solution-viewed):
    // 5 questions in attempt:
    // - Q1 (1001): independent correct
    // - Q2 (1002): independent correct
    // - Q3 (1003): independent incorrect
    // - Q4 (1004): assisted (hint_viewed before submit)
    // - Q5 (1005): both hint_viewed AND solution_viewed before submit
    // Expected:
    //   independent_correct = 2
    //   independent_incorrect = 1
    //   independent_denominator = 3 (2 / 3)
    //   assisted_attempts_count = 2 (Q4 and Q5)
    //   solution_viewed_count = 1 (Q5)
    //   overlap_hint_and_solution = 1
    $chkId = 9101;
    $wpdb->insert($wpdb->prefix . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => 'att-uuid-' . $suffix,
        'action_id'          => 'att-act-' . $suffix,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => 1,
        'student_id'         => $studentA,
        'attempt_number'     => 1,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 60.0,
        'score_obtained'     => 3.0,
        'total_questions'    => 5,
        'correct_count'      => 3,
        'incorrect_count'    => 2,
        'unattempted_count'  => 0,
        'detailed_results'   => wp_json_encode([
            ['question_id' => 1001, 'is_correct' => true,  'status' => 'correct'],
            ['question_id' => 1002, 'is_correct' => true,  'status' => 'correct'],
            ['question_id' => 1003, 'is_correct' => false, 'status' => 'incorrect'],
            ['question_id' => 1004, 'is_correct' => true,  'status' => 'correct'],
            ['question_id' => 1005, 'is_correct' => false, 'status' => 'incorrect'],
        ]),
        'created_at'         => '2026-11-02 14:40:00',
        'updated_at'         => '2026-11-02 15:00:00',
        'submitted_at'       => '2026-11-02 15:00:00',
    ]);
    $attemptId = (int) $wpdb->insert_id;

    // Insert practice events for Q1..Q5
    $practiceEventRows = [
        ['question_id' => 1001, 'event_type' => 'first_answer',    'choice_id' => 'A'],
        ['question_id' => 1002, 'event_type' => 'first_answer',    'choice_id' => 'B'],
        ['question_id' => 1003, 'event_type' => 'first_answer',    'choice_id' => 'C'],
        ['question_id' => 1004, 'event_type' => 'hint_viewed',     'choice_id' => null],
        ['question_id' => 1004, 'event_type' => 'first_answer',    'choice_id' => 'A'],
        ['question_id' => 1005, 'event_type' => 'hint_viewed',     'choice_id' => null],
        ['question_id' => 1005, 'event_type' => 'solution_viewed', 'choice_id' => null],
        ['question_id' => 1005, 'event_type' => 'first_answer',    'choice_id' => 'D'],
    ];
    foreach ($practiceEventRows as $idx => $pe) {
        $wpdb->insert($wpdb->prefix . 'cnm_practice_events', [
            'student_id'       => $studentA,
            'lesson_id'        => 1,
            'checkpoint_id'    => $chkId,
            'attempt_number'   => 1,
            'question_id'      => $pe['question_id'],
            'event_type'       => $pe['event_type'],
            'choice_id'        => $pe['choice_id'],
            'bypassed_attempt' => 0,
            'action_id'        => "pe_{$suffix}_{$idx}",
            'created_at'       => '2026-11-02 14:50:00',
        ]);
    }

    // 2D. Mock Autopsy, Weekly Review, Strategy Session Trial, Rank Snapshot Rating Change
    $autopsyUid = 'aut_uid_' . $suffix;
    $wpdb->insert($wpdb->prefix . 'cnm_mock_autopsies', [
        'autopsy_uid'               => $autopsyUid,
        'student_id'                => $studentA,
        'score_id'                  => 0,
        'status'                    => 'completed',
        'notes'                     => 'Reviewed Electrostatics checkpoint errors',
        'version'                   => 1,
        'source_type'               => 'checkpoint',
        'checkpoint_attempt_id'     => $attemptId,
        'current_step'              => 4,
        'selected_corrections_json' => wp_json_encode([['question_id' => 1003, 'action' => 'Re-derive flux']]),
        'reviewed_at'               => '2026-11-02 16:30:00',
        'is_test_fixture'           => 1,
        'created_at'                => '2026-11-02 16:00:00',
        'updated_at'                => '2026-11-02 16:30:00',
    ]);
    $wpdb->insert($wpdb->prefix . 'cnm_mock_autopsy_items', [
        'entry_uid'             => 'mai_' . $suffix,
        'autopsy_uid'           => $autopsyUid,
        'student_id'            => $studentA,
        'score_id'              => 0,
        'question_ref'          => 'Q3',
        'subject'               => 'Physics',
        'chapter_link'          => 'Electrostatics',
        'question_type'         => 'mcq',
        'outcome'               => 'incorrect',
        'primary_cause'         => 'concept_gap',
        'corrective_action'     => 'Re-derive flux through non-uniform cylinder',
        'planner_task_id'       => 't_mon_1',
        'checkpoint_attempt_id' => $attemptId,
        'question_id'           => 1003,
        'is_test_fixture'       => 1,
        'created_at'            => '2026-11-02 16:20:00',
        'updated_at'            => '2026-11-02 16:30:00',
    ]);

    $wpdb->insert($wpdb->prefix . 'cnm_weekly_reviews', [
        'student_id'               => $studentA,
        'week_key'                 => '2026-W44',
        'week_start_date'          => '2026-10-26',
        'week_end_date'            => '2026-11-01',
        'review_status'            => 'completed',
        'applied_adjustments_json' => wp_json_encode([['type' => 'rebalance', 'subject' => 'Chemistry']]),
        'completed_at'             => '2026-11-02 20:00:00',
        'created_at'               => '2026-11-02 19:45:00',
        'updated_at'               => '2026-11-02 20:00:00',
    ]);

    $wpdb->insert($wpdb->prefix . 'cnm_strategy_applications', [
        'application_uid'          => 'strat_app_' . $suffix,
        'student_id'               => $studentA,
        'session_id'               => 101,
        'lesson_id'                => 101,
        'session_title_snapshot'   => 'Two-Pass Numerical Triage',
        'method_title'             => 'Two-Pass Triage Protocol',
        'chosen_action_text'       => 'Mark multi-concept questions for pass 2 after 90 seconds',
        'exercise_status'          => 'saved',
        'application_status'       => 'followed_up',
        'is_student_reported_trial'=> 1,
        'tried_reported_at'        => '2026-11-03 11:00:00',
        'follow_up_recorded_at'    => '2026-11-03 17:00:00',
        'feedback_outcome'         => 'helped',
        'follow_up_change_note'    => 'Saved 8 minutes on Thermodynamics set',
        'target_date'              => '2026-11-03',
        'explicit_target_date'     => '2026-11-03',
        'created_at'               => '2026-11-02 21:00:00',
        'updated_at'               => '2026-11-03 17:00:00',
    ]);

    $toolRepo->saveState($studentA, 'rank_snapshot', 'default', [
        'rating_history' => [
            [
                'topic_key'      => 'electrostatics',
                'title'          => 'Electrostatics',
                'subject'        => 'Physics',
                'previous_grade' => 'C',
                'current_grade'  => 'B',
                'updated_at'     => '2026-11-03 18:00:00',
            ],
        ],
    ], 'active');

    // -------------------------------------------------------------------------
    // SECTION 3: Verify Overview Summaries, Consistency, Separation & Practice
    // -------------------------------------------------------------------------
    wp_set_current_user($studentA);
    $resPopulated = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    $ws           = $resPopulated['data']['workspace'] ?? [];
    $ov           = $ws['overview'] ?? [];
    $cons         = $ov['consistency'] ?? [];
    $focusSummary = $ov['recorded_focus_time'] ?? [];
    $missSummary  = $ov['daily_missions'] ?? [];
    $wle          = $ov['work_learning_evidence'] ?? [];

    // 3.1 Consistency & Streak
    // Qualifying days: 2026-11-02 (30m Focus Block) and 2026-11-03 (25m Focus Block).
    // Today (2026-11-04) has 10m Focus Block (< 25m) -> today is in progress and does NOT break the 2-day streak!
    assert_pw(
        (int) ($cons['current_streak'] ?? -1) === 2
        && (int) ($cons['best_streak'] ?? -1) === 2
        && (int) ($cons['qualifying_days_total'] ?? -1) === 2
        && str_contains((string) ($cons['endpoint_label'] ?? ''), 'Through 3 Nov')
        && str_contains((string) ($cons['endpoint_label'] ?? ''), 'Today in progress'),
        '2.1 Consistency reports current_streak = 2, best_streak = 2, and explicit endpoint "Through 3 Nov · Today in progress"',
        'Got: ' . wp_json_encode($cons)
    );

    // Calendar day states across 2026-11-02..2026-11-08
    $calByDate = [];
    foreach ((array) ($cons['calendar_days'] ?? []) as $cd) {
        $calByDate[$cd['date']] = $cd['state'];
    }
    assert_pw(
        ($calByDate['2026-11-02'] ?? '') === 'qualifying'
        && ($calByDate['2026-11-03'] ?? '') === 'qualifying'
        && ($calByDate['2026-11-04'] ?? '') === 'today_in_progress'
        && ($calByDate['2026-11-05'] ?? '') === 'future',
        '2.2 Consistency calendar distinguishes qualifying (Nov 2, Nov 3), today_in_progress (Nov 4), and future (Nov 5..8)',
        'Got: ' . wp_json_encode($calByDate)
    );
    assert_pw(
        ($cons['no_record_disclaimer'] ?? '') === 'No recorded activity is not proof of no study.'
        && !empty($cons['how_counted']['rules']),
        '2.3 Consistency includes "How this is counted" rules and "No recorded activity is not proof of no study."'
    );

    // 3.2 Recorded Focus Time vs Manually Reported Study Time separation
    // Eligible sessions in range: Mon (30m) + Tue (25m) + Wed (10m) = 65m (3900s) across 3 eligible sessions (abandoned excluded!)
    // Average Focus Block duration = 3900s / 3 = 1300s (~22m)
    // Manually reported study time = 45m (t_mon_1) + 20m (t_tue_partial) = 65m (1h 5m), shown separately!
    assert_pw(
        (int) ($focusSummary['eligible_focus_seconds'] ?? -1) === 3900
        && (int) ($focusSummary['eligible_focus_minutes'] ?? -1) === 65
        && ($focusSummary['eligible_focus_formatted'] ?? '') === '1h 5m'
        && (int) ($focusSummary['eligible_session_count'] ?? -1) === 3
        && (int) ($focusSummary['average_block_seconds'] ?? -1) === 1300
        && (int) ($focusSummary['manual_reported_minutes'] ?? -1) === 65
        && ($focusSummary['manual_reported_formatted'] ?? '') === '1h 5m',
        '3.1 Recorded Focus Time (65m across 3 eligible sessions, avg 22m) is strictly separated from Manually Reported Time (65m)',
        'Got: ' . wp_json_encode($focusSummary)
    );

    // 3.3 Daily Missions summary (1 completed Objective v1, 1 partial, 1 blocked, 2 unfinished scheduled: reopened t_mon_1 v2 + t_tue_unfin v1)
    assert_pw(
        (int) ($missSummary['completed_count'] ?? -1) === 1
        && (int) ($missSummary['partial_count'] ?? -1) === 1
        && (int) ($missSummary['blocked_count'] ?? -1) === 1
        && (int) ($missSummary['unfinished_scheduled_count'] ?? -1) === 2,
        '4.1 Daily Missions summary counts completed (1), partial (1), blocked (1), and unfinished scheduled (2)',
        'Got: ' . wp_json_encode($missSummary)
    );

    // 3.4 Independent vs Assisted vs Solution-viewed practice
    $ipCard = $wle['independent_practice'] ?? [];
    assert_pw(
        (int) ($ipCard['independent_correct'] ?? -1) === 2
        && (int) ($ipCard['independent_denominator'] ?? -1) === 3
        && (int) ($ipCard['assisted_attempts_count'] ?? -1) === 2
        && (int) ($ipCard['solution_viewed_count'] ?? -1) === 1
        && (int) ($ipCard['overlap_hint_and_solution'] ?? -1) === 1
        && ($ipCard['icon_type'] ?? '') === 'neutral_assessment',
        '5.1 Independent practice uses denominator = independent_correct + independent_incorrect (2/3), separates assisted (2) & solution-viewed (1), and uses neutral_assessment icon',
        'Got: ' . wp_json_encode($ipCard)
    );

    // 3.5 Student-reported badges on Topic Rating Changes & Strategy Applications + Blueprint limitation note
    assert_pw(
        ($wle['topic_rating_changes']['badge_label'] ?? '') === 'Student-reported'
        && ($wle['strategy_applications']['badge_label'] ?? '') === 'Student-reported'
        && str_contains((string) ($wle['blueprint_planning']['limitation_note'] ?? ''), 'evaluated dynamically'),
        '6.1 Topic rating changes and strategy trials are explicitly labelled Student-reported, and Blueprint limitation is documented'
    );

    // -------------------------------------------------------------------------
    // SECTION 4: Evidence Detail & Superseded / Corrected / Reward Reversal
    // -------------------------------------------------------------------------
    // Task `t_mon_1` was completed at Objective v1 ("Original Gauss Law Sheet v1") and later edited in the live planner to Objective v2 ("Edited Gauss Law Sheet v2").
    $resEvMission = call_pw_endpoint($ctrl, 'getEvidence', ['evidence_key' => "win:{$missionWinId}"], 'GET');
    $evData       = $resEvMission['data']['evidence'] ?? [];
    assert_pw(
        $resEvMission['status'] === 200
        && ($evData['validity_status'] ?? '') === 'superseded'
        && ($evData['original_evidence']['title'] ?? '') === 'Original Gauss Law Sheet v1'
        && ($evData['current_source_state']['current_title'] ?? '') === 'Edited Gauss Law Sheet v2'
        && !empty($evData['subsequent_changes']),
        '10.1 Evidence detail preserves immutable original completion title ("Original Gauss Law Sheet v1") while showing current edited title ("Edited Gauss Law Sheet v2") and validity_status = superseded',
        'Got: ' . wp_json_encode($evData)
    );

    // Now test XP Reward Reversal via XPService::reverseTransaction
    $revResult = $xpService->reverseTransaction(
        $studentA,
        'daily_missions',
        'mission_complete_t_mon_1_v1',
        'Mission completion retracted after review'
    );
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}cnm_xp_transactions SET earned_at = '2026-11-04 10:00:00' WHERE student_id = %d AND xp_amount < 0", $studentA));
    assert_pw(
        !empty($revResult['reversed'])
        && (int) ($revResult['reversal_amount'] ?? 0) === -25
        && (int) ($revResult['net_xp'] ?? -1) === 50,
        '11.1 XPService::reverseTransaction records a linked -25 XP reversal entry and updates net XP from 75 to 50',
        'Got: ' . wp_json_encode($revResult)
    );

    // Verify idempotency of reverseTransaction when called a second time
    $revResultRepeat = $xpService->reverseTransaction(
        $studentA,
        'daily_missions',
        'mission_complete_t_mon_1_v1',
        'Mission completion retracted after review'
    );
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}cnm_xp_transactions SET earned_at = '2026-11-04 10:00:00' WHERE student_id = %d AND xp_amount < 0", $studentA));
    assert_pw(
        !empty($revResultRepeat['already_reversed'])
        && (int) ($revResultRepeat['net_xp'] ?? -1) === 50,
        '11.2 XPService::reverseTransaction is idempotent on repeat calls (no double deduction)'
    );

    // Verify Win Vault & Rewards Ledger reflect the reversal
    $resAfterRev = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    $rewardsAfterRev = $resAfterRev['data']['workspace']['overview']['rewards_earned'] ?? [];
    assert_pw(
        (int) ($rewardsAfterRev['lifetime_net_xp'] ?? -1) === 50
        && (int) ($rewardsAfterRev['range_earned_xp'] ?? -1) === 75
        && (int) ($rewardsAfterRev['range_reversed_xp'] ?? -1) === 25
        && (int) ($rewardsAfterRev['range_net_xp'] ?? -1) === 50,
        '11.3 Rewards Earned ledger distinguishes earned (+75 XP), reversed (-25 XP), and net (50 XP)'
    );

    $resEvMissionRev = call_pw_endpoint($ctrl, 'getEvidence', ['evidence_key' => "win:{$missionWinId}"], 'GET');
    $evRevData       = $resEvMissionRev['data']['evidence'] ?? [];
    assert_pw(
        ($evRevData['validity_status'] ?? '') === 'reward_reversed'
        && !empty($evRevData['reward_reversed']),
        '11.4 Win Vault evidence detail marks the achievement reward_reversed with original and reversal distinguishable'
    );

    // -------------------------------------------------------------------------
    // SECTION 5: Personal Wins Create / Edit / Delete, Validation & Ownership
    // -------------------------------------------------------------------------
    // 5.1 Reject future date and invalid calendar date
    $resFutureWin = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => 'pw_future_' . $suffix,
        'title'           => 'Future dated win',
        'occurrence_date' => '2026-11-05', // Tomorrow (today is 2026-11-04)
    ], 'POST');
    assert_pw($resFutureWin['status'] === 400, '12.1 Personal win creation rejects future occurrence_date (2026-11-05 > 2026-11-04)');

    $resInvalidCalWin = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => 'pw_badcal_' . $suffix,
        'title'           => 'Bad calendar date win',
        'occurrence_date' => '2026-02-29', // 2026 is not a leap year
    ], 'POST');
    assert_pw($resInvalidCalWin['status'] === 400, '12.2 Personal win creation rejects invalid calendar date (2026-02-29)');

    // 5.2 Create valid personal win on past date (2026-11-01) so occurrence_date != recorded_at date
    $xpBeforePWin     = $xpService->getTotalXP($studentA);
    $createActionId   = 'pw_create_1_' . $suffix;
    $resCreatePWin    = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'        => $createActionId,
        'expected_version' => 1,
        'title'            => 'Solved 20 Rotational Dynamics PYQs without hints',
        'why_it_mattered'  => 'First time rotational torque problems felt intuitive',
        'description'      => 'Timed 60-minute drill from 2019-2023 papers',
        'occurrence_date'  => '2026-11-01',
    ], 'POST');

    $createdWin = $resCreatePWin['data']['personal_win'] ?? [];
    $pWinId     = (int) ($createdWin['win_id'] ?? 0);
    $xpAfterPWin = $xpService->getTotalXP($studentA);

    assert_pw(
        $resCreatePWin['status'] === 200
        && $pWinId > 0
        && !empty($createdWin['is_personal_win'])
        && ($createdWin['badge_label'] ?? '') === 'Student-reported'
        && ($createdWin['occurrence_date'] ?? '') === '2026-11-01'
        && (int) ($createdWin['xp_awarded'] ?? -1) === 0
        && $xpBeforePWin === $xpAfterPWin,
        '12.3 Valid personal win is saved with badge_label = Student-reported, occurrence_date = 2026-11-01, and 0 XP awarded',
        'Got: ' . wp_json_encode($createdWin)
    );

    // 5.3 Identical action_id retry returns idempotent replay without creating a duplicate row
    $winCountBeforeRetry = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d AND deleted_at IS NULL", $studentA));
    $resCreateRetry = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'        => $createActionId,
        'expected_version' => 1,
        'title'            => 'Solved 20 Rotational Dynamics PYQs without hints',
        'why_it_mattered'  => 'First time rotational torque problems felt intuitive',
        'description'      => 'Timed 60-minute drill from 2019-2023 papers',
        'occurrence_date'  => '2026-11-01',
    ], 'POST');
    $winCountAfterRetry = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d AND deleted_at IS NULL", $studentA));

    assert_pw(
        $resCreateRetry['status'] === 200
        && !empty($resCreateRetry['data']['replayed'])
        && (int) ($resCreateRetry['data']['personal_win']['win_id'] ?? 0) === $pWinId
        && $winCountBeforeRetry === $winCountAfterRetry,
        '15.1 Identical action_id retry on createPersonalWin replays the receipt with zero duplicate rows'
    );

    // 5.4 Reusing same action_id with different payload returns 409 action_payload_conflict
    $resCreateMismatch = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'        => $createActionId,
        'expected_version' => 1,
        'title'            => 'Different title with same action_id',
        'occurrence_date'  => '2026-11-01',
    ], 'POST');
    assert_pw(
        $resCreateMismatch['status'] === 409
        && in_array($resCreateMismatch['data']['code'] ?? '', ['action_payload_conflict', 'action_id_payload_mismatch'], true),
        '15.2 Reusing action_id with modified payload returns 409 action_payload_conflict'
    );

    // 5.5 Update personal win & test stale version 409 conflict
    $resUpdatePWin = call_pw_endpoint($ctrl, 'updatePersonalWin', [
        'action_id'            => 'pw_upd_1_' . $suffix,
        'expected_version'     => 2,
        'expected_win_version' => 1,
        'win_id'               => $pWinId,
        'title'                => 'Solved 25 Rotational Dynamics PYQs without hints',
        'why_it_mattered'      => 'Built strong confidence in rolling motion',
        'description'          => 'Updated count after checking notebook',
        'occurrence_date'      => '2026-11-01',
    ], 'POST');
    assert_pw(
        $resUpdatePWin['status'] === 200
        && ($resUpdatePWin['data']['personal_win']['title'] ?? '') === 'Solved 25 Rotational Dynamics PYQs without hints'
        && (int) ($resUpdatePWin['data']['personal_win']['version'] ?? 0) === 2,
        '12.4 Updating personal win increments win version to 2 and persists updated fields'
    );

    // Stale expected_win_version = 1 now returns 409 version_conflict
    $resStaleUpdate = call_pw_endpoint($ctrl, 'updatePersonalWin', [
        'action_id'            => 'pw_upd_stale_' . $suffix,
        'expected_win_version' => 1,
        'win_id'               => $pWinId,
        'title'                => 'Stale overwrite attempt',
        'occurrence_date'      => '2026-11-01',
    ], 'POST');
    assert_pw(
        $resStaleUpdate['status'] === 409
        && ($resStaleUpdate['data']['code'] ?? '') === 'version_conflict',
        '15.3 Updating personal win with stale expected_win_version returns 409 version_conflict'
    );

    // 5.6 Refuse editing or deleting a Recorded Achievement via personal-win endpoints
    $resEditRecorded = call_pw_endpoint($ctrl, 'updatePersonalWin', [
        'action_id'            => 'pw_edit_rec_' . $suffix,
        'expected_win_version' => 1,
        'win_id'               => $missionWinId,
        'title'                => 'Attempt to edit recorded mission achievement',
        'occurrence_date'      => '2026-11-02',
    ], 'POST');
    assert_pw(
        $resEditRecorded['status'] === 403
        && in_array($resEditRecorded['data']['code'] ?? '', ['recorded_achievement_immutable', 'cannot_modify_recorded_achievement'], true),
        '12.5 Editing a recorded achievement via personal-win endpoint is refused with 403 recorded_achievement_immutable'
    );

    $resDelRecorded = call_pw_endpoint($ctrl, 'deletePersonalWin', [
        'action_id' => 'pw_del_rec_' . $suffix,
        'win_id'    => $missionWinId,
    ], 'POST');
    assert_pw(
        $resDelRecorded['status'] === 403
        && in_array($resDelRecorded['data']['code'] ?? '', ['recorded_achievement_immutable', 'cannot_delete_recorded_achievement'], true),
        '12.6 Deleting a recorded achievement via personal-win endpoint is refused with 403 recorded_achievement_immutable'
    );

    // 5.7 Refuse cross-student personal-win edit/delete
    wp_set_current_user($studentB);
    $resCrossEdit = call_pw_endpoint($ctrl, 'updatePersonalWin', [
        'action_id'       => 'pw_cross_edit_' . $suffix,
        'win_id'          => $pWinId,
        'title'           => 'Student B tampering with Student A win',
        'occurrence_date' => '2026-11-01',
    ], 'POST');
    assert_pw(
        $resCrossEdit['status'] === 403
        && ($resCrossEdit['data']['code'] ?? '') === 'forbidden_ownership',
        '12.7 Student B attempting to edit Student A personal win returns 403 forbidden_ownership'
    );

    // -------------------------------------------------------------------------
    // SECTION 6: Favourites, Private Annotations & Suggested Win Selection
    // -------------------------------------------------------------------------
    wp_set_current_user($studentA);

    // Mark personal win as favourite (`favourite: true`)
    $resFavOn = call_pw_endpoint($ctrl, 'setFavourite', [
        'action_id'            => 'pw_fav_on_' . $suffix,
        'win_id'               => $pWinId,
        'favourite'            => true,
        'expected_win_version' => 2,
    ], 'POST');
    assert_pw(
        $resFavOn['status'] === 200
        && !empty($resFavOn['data']['win']['is_favourite'])
        && (int) ($resFavOn['data']['workspace']['overview']['suggested_win']['win_id'] ?? 0) === $pWinId,
        '13.1 Setting favourite = true persists idempotently and promotes the valid favourited win to Overview Suggested Win'
    );

    // Calling setFavourite with favourite = true a second time under a new action_id stays true (never toggles to false)
    $resFavRepeatTrue = call_pw_endpoint($ctrl, 'setFavourite', [
        'action_id'            => 'pw_fav_on_repeat_' . $suffix,
        'win_id'               => $pWinId,
        'favourite'            => true,
        'expected_win_version' => 3,
    ], 'POST');
    assert_pw(
        $resFavRepeatTrue['status'] === 200
        && !empty($resFavRepeatTrue['data']['win']['is_favourite']),
        '13.1b Calling setFavourite(favourite = true) again keeps is_favourite = true (no blind toggle)'
    );

    // Qualify today (2026-11-04) with an additional 20m Focus Block (600s + 1200s = 1800s >= 1500s) and verify streak advances to 3 ("Through 4 Nov · Qualified today")
    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'student_id'                 => $studentA,
        'session_uuid'               => 'fb-uuid-wed2-' . $suffix,
        'subject_label'              => 'Mathematics',
        'chapter_label'              => 'Calculus',
        'objective'                  => 'Definite Integrals Deep Practice',
        'duration_seconds'           => 1200,
        'confirmed_duration_seconds' => 1200,
        'completion_status'          => 'completed',
        'daily_attribution_json'     => wp_json_encode(['2026-11-04' => 1200]),
        'started_at'                 => '2026-11-04 12:00:00',
        'completed_at'               => '2026-11-04 12:20:00',
    ]);
    $resTodayQual = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    $consTodayQual = $resTodayQual['data']['workspace']['overview']['consistency'] ?? [];
    assert_pw(
        (int) ($consTodayQual['current_streak'] ?? 0) === 3
        && !empty($consTodayQual['today_qualified'])
        && str_contains((string) ($consTodayQual['endpoint_label'] ?? ''), 'Through 4 Nov · Qualified today'),
        '2.4 Qualifying today updates current_streak = 3 and endpoint_label = "Through 4 Nov · Qualified today"'
    );

    // Save private note on the recorded Focus Block win
    $focusWinRow = $wpdb->get_row($wpdb->prepare(
        "SELECT win_id, version FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d AND event_key = %s LIMIT 1",
        $studentA,
        "focus_block_session_{$studentA}_{$focusIdMon}"
    ), ARRAY_A);
    $focusWinId = (int) ($focusWinRow['win_id'] ?? 0);

    $resSaveNote = call_pw_endpoint($ctrl, 'savePrivateNote', [
        'action_id'            => 'pw_note_1_' . $suffix,
        'win_id'               => $focusWinId,
        'private_note'         => 'Drawing the Gaussian surface first stopped sign mistakes.',
        'expected_win_version' => (int) ($focusWinRow['version'] ?? 1),
    ], 'POST');
    assert_pw(
        $resSaveNote['status'] === 200
        && ($resSaveNote['data']['win']['private_note'] ?? '') === 'Drawing the Gaussian surface first stopped sign mistakes.',
        '13.2 Saving "Private note · Why this mattered to me" persists on recorded achievement without altering source evidence'
    );

    // -------------------------------------------------------------------------
    // SECTION 7: Simulated 503 Write Failure & Recovery
    // -------------------------------------------------------------------------
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'create_personal_win',
        'message'    => 'Simulated database write interruption during personal win save.',
        'consume'    => true,
    ]);

    $failActionId = 'pw_recover_after_503_' . $suffix;
    $res503 = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $failActionId,
        'title'           => 'Win saved after 503 retry',
        'occurrence_date' => '2026-11-03',
    ], 'POST');
    assert_pw($res503['status'] === 503, '15.4 Simulated database failure returns HTTP 503');

    // Retry with the exact same action_id succeeds cleanly
    $resRetryAfter503 = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $failActionId,
        'title'           => 'Win saved after 503 retry',
        'occurrence_date' => '2026-11-03',
    ], 'POST');
    $recoveredWinId = (int) ($resRetryAfter503['data']['personal_win']['win_id'] ?? 0);
    assert_pw(
        $resRetryAfter503['status'] === 200 && $recoveredWinId > 0,
        '15.5 Retrying the exact same action_id after 503 succeeds cleanly'
    );

    // Delete the temporary second personal win and verify idempotent delete replay
    $delActionId = 'pw_del_temp_' . $suffix;
    $resDelTemp  = call_pw_endpoint($ctrl, 'deletePersonalWin', [
        'action_id'            => $delActionId,
        'win_id'               => $recoveredWinId,
        'expected_win_version' => 1,
    ], 'POST');
    $resDelTempReplay = call_pw_endpoint($ctrl, 'deletePersonalWin', [
        'action_id'            => $delActionId,
        'win_id'               => $recoveredWinId,
        'expected_win_version' => 1,
    ], 'POST');
    assert_pw(
        $resDelTemp['status'] === 200
        && $resDelTempReplay['status'] === 200
        && !empty($resDelTempReplay['data']['replayed']),
        '12.8 Deleting personal win soft-deletes record and replays idempotently on retry'
    );

    // Verify Win Vault filters (search, source, favourites_only, sort) & Activity History ordering (study_date DESC, recorded_at DESC)
    $resFavFilter = call_pw_endpoint($ctrl, 'getWorkspace', ['favourites_only' => '1'], 'GET');
    $favItems     = $resFavFilter['data']['workspace']['win_vault']['items'] ?? [];
    assert_pw(
        count($favItems) === 1 && (int) ($favItems[0]['win_id'] ?? 0) === $pWinId,
        '8.1 Win Vault favourites_only filter returns only the favourited win'
    );

    $resSearchFilter = call_pw_endpoint($ctrl, 'getWorkspace', ['win_search' => 'Gaussian surface'], 'GET');
    $searchItems     = $resSearchFilter['data']['workspace']['win_vault']['items'] ?? [];
    assert_pw(
        count($searchItems) === 1 && (int) ($searchItems[0]['win_id'] ?? 0) === $focusWinId,
        '8.2 Win Vault search matches text across titles, descriptions, and private annotations'
    );

    $histItems = $resFavFilter['data']['workspace']['activity_history']['items'] ?? [];
    $isSortedDesc = true;
    for ($i = 1, $n = count($histItems); $i < $n; $i++) {
        $prevDate = (string) ($histItems[$i - 1]['study_date'] ?? '');
        $currDate = (string) ($histItems[$i]['study_date'] ?? '');
        if ($prevDate < $currDate) {
            $isSortedDesc = false;
            break;
        }
    }
    $foundDatesDifferOnPWin = false;
    foreach ($histItems as $hi) {
        if (($hi['source_tool'] ?? '') === 'personal' && !empty($hi['dates_differ'])) {
            $foundDatesDifferOnPWin = true;
        }
    }
    assert_pw(
        $isSortedDesc && $foundDatesDifferOnPWin,
        '9.1 Activity History is ordered by study_date DESC, recorded_at DESC and flags dates_differ when study_date != recorded_date'
    );

    // -------------------------------------------------------------------------
    // SECTION 8: Parent Read-Only Privacy Scoping & Write Refusal
    // -------------------------------------------------------------------------
    wp_set_current_user($parentA);
    $resParentView = call_pw_endpoint($ctrl, 'getWorkspace', ['student_id' => $studentA], 'GET');
    $pWs           = $resParentView['data']['workspace'] ?? [];
    $pWinItems     = $pWs['win_vault']['items'] ?? [];

    $parentSawPersonalWin = false;
    $parentSawPrivateNote = false;
    $parentSawFavourite   = false;
    foreach ($pWinItems as $pwItem) {
        if (!empty($pwItem['is_personal_win'])) {
            $parentSawPersonalWin = true;
        }
        if (!empty($pwItem['private_note']) || !empty($pwItem['why_it_mattered'])) {
            $parentSawPrivateNote = true;
        }
        if (!empty($pwItem['is_favourite'])) {
            $parentSawFavourite = true;
        }
    }

    assert_pw(
        $resParentView['status'] === 200
        && !empty($pWs['is_parent_view'])
        && empty($pWs['can_edit'])
        && !$parentSawPersonalWin
        && !$parentSawPrivateNote
        && !$parentSawFavourite
        && (int) ($pWs['win_vault']['personal_count'] ?? -1) === 0,
        '16.1 Linked parent read-only view strips personal wins, favourites, why_it_mattered, and private notes while showing recorded achievements'
    );

    // Parent attempting to open evidence for a personal win is refused with 403
    $resParentPersonalEv = call_pw_endpoint($ctrl, 'getEvidence', [
        'student_id'   => $studentA,
        'evidence_key' => "win:{$pWinId}",
    ], 'GET');
    assert_pw(
        $resParentPersonalEv['status'] === 403,
        '16.2 Parent attempting to read evidence detail of a student personal win is refused with 403'
    );

    // Parent write attempts are refused with 403 parent_write_forbidden
    $resParentWrite = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'student_id'      => $studentA,
        'action_id'       => 'pw_parent_write_' . $suffix,
        'title'           => 'Parent write attempt',
        'occurrence_date' => '2026-11-02',
    ], 'POST');
    assert_pw(
        $resParentWrite['status'] === 403
        && ($resParentWrite['data']['code'] ?? '') === 'parent_write_forbidden',
        '16.3 Parent write attempt is refused with 403 parent_write_forbidden'
    );

    // -------------------------------------------------------------------------
    // SECTION 8B: Focused Correctness Repairs Verification (Sprint 1 Review)
    // -------------------------------------------------------------------------
    wp_set_current_user($studentA);

    // 17. Atomicity & Idempotent Rollback of Mutations
    $actionIdFault1 = 'pw_fault_after_win_' . $suffix;
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'save_personal_win_after_win_mutation',
        'message'    => 'Simulated failure after win insert before receipt persistence.',
        'consume'    => true,
    ]);
    $resFault1 = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $actionIdFault1,
        'title'           => 'Win that must rollback completely',
        'description'     => 'Rollback context',
        'why_it_mattered' => 'Rollback why',
        'occurrence_date' => '2026-11-03',
    ], 'POST');
    $winCheck1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d AND title = %s",
        $studentA,
        'Win that must rollback completely'
    ));
    assert_pw(
        $resFault1['status'] === 503 && $winCheck1 === 0,
        '17.1 Fault injection AFTER win insert but BEFORE receipt persistence completely rolls back (zero win rows)'
    );

    $actionIdFault2 = 'pw_fault_receipt_' . $suffix;
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'save_personal_win_receipt_failure',
        'message'    => 'Simulated failure on receipt persistence.',
        'consume'    => true,
    ]);
    $resFault2 = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $actionIdFault2,
        'title'           => 'Win with receipt persistence failure',
        'occurrence_date' => '2026-11-03',
    ], 'POST');
    $winCheck2 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d AND title = %s",
        $studentA,
        'Win with receipt persistence failure'
    ));
    assert_pw(
        $resFault2['status'] === 503 && $winCheck2 === 0,
        '17.2 Fault injection on receipt write failure rolls back completely'
    );

    // Retrying with the same action_id after fault injection succeeds deterministically
    $resRetryFault1 = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $actionIdFault1,
        'title'           => 'Win that must rollback completely',
        'description'     => 'Rollback context',
        'why_it_mattered' => 'Rollback why',
        'occurrence_date' => '2026-11-03',
    ], 'POST');
    $fault1WinId = (int) ($resRetryFault1['data']['personal_win']['win_id'] ?? 0);
    $resRepeatRetryFault1 = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $actionIdFault1,
        'title'           => 'Win that must rollback completely',
        'description'     => 'Rollback context',
        'why_it_mattered' => 'Rollback why',
        'occurrence_date' => '2026-11-03',
    ], 'POST');
    assert_pw(
        $resRetryFault1['status'] === 200
        && $fault1WinId > 0
        && $resRepeatRetryFault1['status'] === 200
        && !empty($resRepeatRetryFault1['data']['replayed']),
        '17.3 Retrying after fault injection succeeds deterministically with idempotent replay on subsequent identical submission'
    );

    // Update personal win fault injection
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'update_personal_win_after_win_mutation',
        'message'    => 'Simulated failure during update after win update.',
        'consume'    => true,
    ]);
    $resUpdFault = call_pw_endpoint($ctrl, 'updatePersonalWin', [
        'action_id'            => 'pw_upd_fault_' . $suffix,
        'win_id'               => $fault1WinId,
        'expected_win_version' => 1,
        'title'                => 'Title that should NOT update on fault',
        'occurrence_date'      => '2026-11-03',
    ], 'POST');
    $titleInDb = (string) $wpdb->get_var($wpdb->prepare("SELECT title FROM {$wpdb->prefix}cnm_win_vault WHERE win_id = %d", $fault1WinId));
    assert_pw(
        $resUpdFault['status'] === 503 && $titleInDb === 'Win that must rollback completely',
        '17.4 Fault injection on updatePersonalWin rolls back database modification'
    );

    // Set favourite fault injection
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'set_favourite_after_win_mutation',
        'message'    => 'Simulated failure during setFavourite after row update.',
        'consume'    => true,
    ]);
    $resFavFault = call_pw_endpoint($ctrl, 'setFavourite', [
        'action_id' => 'pw_fav_fault_' . $suffix,
        'win_id'    => $fault1WinId,
        'favourite' => true,
    ], 'POST');
    $favInDb = (int) $wpdb->get_var($wpdb->prepare("SELECT is_favourite FROM {$wpdb->prefix}cnm_win_vault WHERE win_id = %d", $fault1WinId));
    assert_pw(
        $resFavFault['status'] === 503 && $favInDb === 0,
        '17.5 Fault injection on setFavourite rolls back database modification'
    );

    // Save private note fault injection
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'save_private_note_after_win_mutation',
        'message'    => 'Simulated failure during savePrivateNote after row update.',
        'consume'    => true,
    ]);
    $resNoteFault = call_pw_endpoint($ctrl, 'savePrivateNote', [
        'action_id'            => 'pw_note_fault_' . $suffix,
        'win_id'               => $fault1WinId,
        'expected_win_version' => 1,
        'private_note'         => 'Note that should rollback',
    ], 'POST');
    $noteInDb = (string) $wpdb->get_var($wpdb->prepare("SELECT private_note FROM {$wpdb->prefix}cnm_win_vault WHERE win_id = %d", $fault1WinId));
    assert_pw(
        $resNoteFault['status'] === 503 && $noteInDb === '',
        '17.6 Fault injection on savePrivateNote rolls back database modification'
    );

    // Delete personal win fault injection
    update_option('cnm_pw_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'delete_personal_win_after_win_mutation',
        'message'    => 'Simulated failure during deletePersonalWin after soft-delete.',
        'consume'    => true,
    ]);
    $resDelFault = call_pw_endpoint($ctrl, 'deletePersonalWin', [
        'action_id'            => 'pw_del_fault_' . $suffix,
        'win_id'               => $fault1WinId,
        'expected_win_version' => 1,
    ], 'POST');
    $deletedAtInDb = $wpdb->get_var($wpdb->prepare("SELECT deleted_at FROM {$wpdb->prefix}cnm_win_vault WHERE win_id = %d", $fault1WinId));
    assert_pw(
        $resDelFault['status'] === 503 && $deletedAtInDb === null,
        '17.7 Fault injection on deletePersonalWin rolls back soft delete'
    );

    // 18. Atomic & Concurrency-Safe XP Reversal
    $xpService->awardXP($studentA, 40, 'daily_missions', 'test_xp_fault_' . $suffix);
    $xpTxnFaultId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT transaction_id FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_id = %s LIMIT 1",
        $studentA,
        'test_xp_fault_' . $suffix
    ));

    update_option('cnm_xp_fail_checkpoint_' . $studentA, [
        'checkpoint' => 'xp_reversal_between_writes',
        'message'    => 'Simulated DB failure between marking reversed and inserting negative row.',
        'consume'    => true,
    ]);
    $caughtXpException = false;
    try {
        $xpService->reverseTransaction(
            $studentA,
            'daily_missions',
            'test_xp_fault_' . $suffix,
            'Test reversal fault injection'
        );
    } catch (\Throwable $e) {
        $caughtXpException = true;
    }
    $origTxnAfterFault = $wpdb->get_row($wpdb->prepare(
        "SELECT is_reversed FROM {$wpdb->prefix}cnm_xp_transactions WHERE transaction_id = %d",
        $xpTxnFaultId
    ), ARRAY_A);
    $negCountAfterFault = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_id = %s AND xp_amount < 0",
        $studentA,
        'test_xp_fault_' . $suffix
    ));
    assert_pw(
        $caughtXpException
        && (int) ($origTxnAfterFault['is_reversed'] ?? -1) === 0
        && $negCountAfterFault === 0,
        '18.1 Fault injection between XP writes rolls back completely (original txn unreversed, zero negative rows)'
    );

    // Reversal retry succeeds cleanly
    $retryXpRev = $xpService->reverseTransaction(
        $studentA,
        'daily_missions',
        'test_xp_fault_' . $suffix,
        'Test reversal fault injection retry'
    );
    $origTxnAfterRetry = $wpdb->get_row($wpdb->prepare(
        "SELECT is_reversed FROM {$wpdb->prefix}cnm_xp_transactions WHERE transaction_id = %d",
        $xpTxnFaultId
    ), ARRAY_A);
    $negCountAfterRetry = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_id = %s AND xp_amount < 0",
        $studentA,
        'test_xp_fault_' . $suffix
    ));
    assert_pw(
        !empty($retryXpRev['reversed'])
        && (int) ($origTxnAfterRetry['is_reversed'] ?? -1) === 1
        && $negCountAfterRetry === 1,
        '18.2 Reversal retry after fault recovery commits atomically with exactly one negative row'
    );

    // Concurrency check: identical reversal call returns existing reversal with zero new negative rows
    $repeatXpRev = $xpService->reverseTransaction(
        $studentA,
        'daily_missions',
        'test_xp_fault_' . $suffix,
        'Concurrent duplicate reversal attempt'
    );
    $negCountAfterRepeat = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_id = %s AND xp_amount < 0",
        $studentA,
        'test_xp_fault_' . $suffix
    ));
    assert_pw(
        !empty($repeatXpRev['already_reversed'])
        && !empty($repeatXpRev['reversal_id'])
        && !empty($retryXpRev['reversal_id'])
        && (int) $repeatXpRev['reversal_id'] > 0
        && (int) $repeatXpRev['reversal_id'] === (int) $retryXpRev['reversal_id']
        && $negCountAfterRepeat === 1,
        '18.3 Sequential replay of identical reversal returns authoritative reversal record with identical reversal_id and zero duplicate negative rows'
    );

    // 19. Parent Privacy with Distinct Private Sentinel Strings
    $sentinelStrategyFollowup = 'SENTINEL_STRATEGY_FOLLOWUP_' . $suffix;
    $sentinelStrategyChosen   = 'SENTINEL_STRATEGY_CHOSEN_' . $suffix;
    $sentinelPersonalWin      = 'SENTINEL_PERSONAL_WIN_TITLE_' . $suffix;
    $sentinelPersonalDesc     = 'SENTINEL_PERSONAL_WIN_DESC_' . $suffix;
    $sentinelPersonalWhy      = 'SENTINEL_PERSONAL_WIN_WHY_' . $suffix;
    $sentinelPrivateNote      = 'SENTINEL_PRIVATE_NOTE_' . $suffix;

    $appUidSentinel = 'strat-sentinel-' . $suffix;
    $wpdb->insert($wpdb->prefix . 'cnm_strategy_applications', [
        'student_id'                => $studentA,
        'application_uid'           => $appUidSentinel,
        'session_title_snapshot'    => 'Two-Pass Attempt Strategy',
        'method_title'              => 'Two-Pass Attempt Strategy',
        'chosen_action_text'        => $sentinelStrategyChosen,
        'follow_up_change_note'     => $sentinelStrategyFollowup,
        'exercise_status'           => 'saved',
        'is_student_reported_trial' => 1,
        'target_date'               => '2026-11-04',
        'explicit_target_date'      => '2026-11-04',
        'application_status'        => 'tried',
        'created_at'                => '2026-11-04 14:00:00',
        'updated_at'                => '2026-11-04 14:00:00',
    ]);

    $wpdb->insert($wpdb->prefix . 'cnm_win_vault', [
        'student_id'      => $studentA,
        'source_tool'     => 'personal',
        'event_key'       => 'personal_sentinel_' . $suffix,
        'title'           => $sentinelPersonalWin,
        'description'     => $sentinelPersonalDesc,
        'why_it_mattered' => $sentinelPersonalWhy,
        'occurrence_date' => '2026-11-04',
        'validity_status' => 'valid',
        'version'         => 1,
        'created_at'      => '2026-11-04 15:00:00',
    ]);
    $sentinelWinId = (int) $wpdb->insert_id;

    $wpdb->insert($wpdb->prefix . 'cnm_win_vault', [
        'student_id'      => $studentA,
        'source_tool'     => 'daily_missions',
        'event_key'       => 'mission_sentinel_' . $suffix,
        'title'           => 'Gauss Law Mission with Sentinel Note',
        'description'     => 'Recorded mission description',
        'private_note'    => $sentinelPrivateNote,
        'occurrence_date' => '2026-11-04',
        'validity_status' => 'valid',
        'version'         => 1,
        'created_at'      => '2026-11-04 16:00:00',
    ]);
    $sentinelMissionWinId = (int) $wpdb->insert_id;

    // Student view contains all sentinels
    wp_set_current_user($studentA);
    $studentWsRes = call_pw_endpoint($ctrl, 'getWorkspace', [], 'GET');
    $studentJson  = wp_json_encode($studentWsRes);
    assert_pw(
        str_contains($studentJson, $sentinelStrategyFollowup)
        && str_contains($studentJson, $sentinelStrategyChosen)
        && str_contains($studentJson, $sentinelPersonalWin)
        && str_contains($studentJson, $sentinelPersonalDesc)
        && str_contains($studentJson, $sentinelPersonalWhy)
        && str_contains($studentJson, $sentinelPrivateNote),
        '19.1 Student view JSON contains all personal sentinels, private notes, and strategy notes'
    );

    // Parent view scrubs ALL sentinels from the entire response
    wp_set_current_user($parentA);
    $parentWsRes = call_pw_endpoint($ctrl, 'getWorkspace', ['student_id' => $studentA], 'GET');
    $parentJson  = wp_json_encode($parentWsRes);
    $parentHasSentinel = str_contains($parentJson, $sentinelStrategyFollowup)
        || str_contains($parentJson, $sentinelStrategyChosen)
        || str_contains($parentJson, $sentinelPersonalWin)
        || str_contains($parentJson, $sentinelPersonalDesc)
        || str_contains($parentJson, $sentinelPersonalWhy)
        || str_contains($parentJson, $sentinelPrivateNote);

    assert_pw(
        !$parentHasSentinel,
        '19.2 Parent workspace response JSON scrubs 100% of student private sentinels (zero occurrences anywhere in JSON)'
    );

    // Parent strategy evidence detail scrubs private change notes and chosen action
    $parentStratEv = call_pw_endpoint($ctrl, 'getEvidence', [
        'student_id'   => $studentA,
        'evidence_key' => "strategy:{$appUidSentinel}",
    ], 'GET');
    $parentStratJson = wp_json_encode($parentStratEv);
    assert_pw(
        !str_contains($parentStratJson, $sentinelStrategyFollowup)
        && !str_contains($parentStratJson, $sentinelStrategyChosen),
        '19.3 Parent strategy evidence detail scrubs private change notes and chosen action sentinels'
    );

    // 20. Personal Win Context Field (description + why_it_mattered)
    wp_set_current_user($studentA);
    $pWinDualContextActionId = 'pw_create_dual_context_' . $suffix;
    $resCreateDual = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $pWinDualContextActionId,
        'title'           => 'Solved 30 Capacitance Advanced Problems',
        'description'     => 'Additional context: Worked through IE Irodov Section 3.2 without solutions',
        'why_it_mattered' => 'Why it mattered: Finally conquered multi-dielectric boundary conditions',
        'occurrence_date' => '2026-11-04',
    ], 'POST');
    $dualWinId = (int) ($resCreateDual['data']['personal_win']['win_id'] ?? 0);
    $dualWinDb = $wpdb->get_row($wpdb->prepare(
        "SELECT title, description, why_it_mattered FROM {$wpdb->prefix}cnm_win_vault WHERE win_id = %d",
        $dualWinId
    ), ARRAY_A);
    assert_pw(
        $resCreateDual['status'] === 200
        && ($dualWinDb['description'] ?? '') === 'Additional context: Worked through IE Irodov Section 3.2 without solutions'
        && ($dualWinDb['why_it_mattered'] ?? '') === 'Why it mattered: Finally conquered multi-dielectric boundary conditions',
        '20.1 Personal win preserves both description (notes/context) and why_it_mattered on create'
    );

    $resUpdateDual = call_pw_endpoint($ctrl, 'updatePersonalWin', [
        'action_id'            => 'pw_upd_dual_context_' . $suffix,
        'win_id'               => $dualWinId,
        'expected_win_version' => 1,
        'title'                => 'Solved 35 Capacitance Advanced Problems',
        'description'          => 'Updated context: added 5 Pathfinder challenge problems',
        'why_it_mattered'      => 'Updated why: verified all answers against answer key',
        'occurrence_date'      => '2026-11-04',
    ], 'POST');
    $dualWinDb2 = $wpdb->get_row($wpdb->prepare(
        "SELECT title, description, why_it_mattered FROM {$wpdb->prefix}cnm_win_vault WHERE win_id = %d",
        $dualWinId
    ), ARRAY_A);
    assert_pw(
        $resUpdateDual['status'] === 200
        && ($dualWinDb2['description'] ?? '') === 'Updated context: added 5 Pathfinder challenge problems'
        && ($dualWinDb2['why_it_mattered'] ?? '') === 'Updated why: verified all answers against answer key',
        '20.2 Personal win preserves both description and why_it_mattered on update and reload'
    );

    // 21. Distinguish Unavailable Sources from Empty Results
    $mockBadTableService = new class extends ProgressWinsService {
        public function testUnavailableFocusBlocks(int $studentId): array {
            return $this->loadFocusBlocksEvidenceReadOnly($studentId, ['start_date' => '2026-11-01', 'end_date' => '2026-11-07'], new \DateTimeZone('Asia/Kolkata'));
        }
        public function testUnavailableWinVault(int $studentId): array {
            return $this->loadWinVaultReadOnly($studentId, false, [], [], [], []);
        }
        public function testUnavailableRewards(int $studentId): array {
            return $this->loadRewardsLedgerReadOnly($studentId, ['start_date' => '2026-11-01', 'end_date' => '2026-11-07']);
        }
        protected function tableExistsChecked(string $tableName): bool {
            return false;
        }
    };
    $unavailFocus = $mockBadTableService->testUnavailableFocusBlocks($studentA);
    $unavailWins  = $mockBadTableService->testUnavailableWinVault($studentA);
    $unavailXp    = $mockBadTableService->testUnavailableRewards($studentA);
    assert_pw(
        ($unavailFocus['status'] ?? '') === 'unavailable'
        && $unavailFocus['eligible_focus_minutes'] === null
        && ($unavailWins['status'] ?? '') === 'unavailable'
        && $unavailWins['total_all_count'] === null
        && ($unavailXp['status'] ?? '') === 'unavailable'
        && $unavailXp['lifetime_net_xp'] === null,
        '21.1 Missing/failed required database sources return status = unavailable with null metrics, never available + 0'
    );

    // 22. Authentication Recovery & Nonce Refresh Handoff
    wp_set_current_user(0);
    $authSessionUnauth = $ctrl->checkAuthSession([], false);
    assert_pw(
        ($authSessionUnauth['status'] ?? '') === 'ok'
        && ($authSessionUnauth['authenticated'] ?? true) === false
        && (int) ($authSessionUnauth['user_id'] ?? -1) === 0
        && empty($authSessionUnauth['nonce']),
        '22.1 checkAuthSession when logged out returns authenticated = false and empty nonce'
    );

    wp_set_current_user($studentA);
    $authSessionStudent = $ctrl->checkAuthSession([], false);
    $verifiedNonce = !empty($authSessionStudent['nonce']) ? wp_verify_nonce($authSessionStudent['nonce'], 'wp_rest') : false;
    assert_pw(
        ($authSessionStudent['status'] ?? '') === 'ok'
        && ($authSessionStudent['authenticated'] ?? false) === true
        && (int) ($authSessionStudent['user_id'] ?? 0) === $studentA
        && $verifiedNonce !== false,
        '22.2 checkAuthSession when logged in returns authenticated = true, valid user_id, and fresh verifiable REST nonce'
    );

    wp_set_current_user($studentB);
    $crossStudentWriteRes = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'student_id'      => $studentA,
        'action_id'       => 'pw_cross_student_write_' . $suffix,
        'title'           => 'Cross student win',
        'occurrence_date' => '2026-11-04',
    ], 'POST');
    assert_pw(
        $crossStudentWriteRes['status'] === 403
        && in_array($crossStudentWriteRes['data']['code'] ?? '', ['write_forbidden', 'forbidden_student_scope', 'forbidden_ownership'], true),
        '22.3 Cross-account mutation returns genuine permission 403 distinct from expired session nonce'
    );

    // 23. Ambiguous Save Disposal & Action Status Lookup
    wp_set_current_user($studentA);
    $uncommittedActionId = 'pw_uncommitted_action_' . $suffix;
    $resStatusUncommitted = call_pw_endpoint($ctrl, 'getActionStatus', ['action_id' => $uncommittedActionId], 'GET');
    assert_pw(
        $resStatusUncommitted['status'] === 200
        && ($resStatusUncommitted['data']['status'] ?? '') === 'not_found'
        && ($resStatusUncommitted['data']['committed'] ?? true) === false,
        '23.1 getActionStatus for uncommitted action returns status = not_found and committed = false'
    );

    $resStatusCommitted = call_pw_endpoint($ctrl, 'getActionStatus', ['action_id' => $actionIdFault1], 'GET');
    assert_pw(
        $resStatusCommitted['status'] === 200
        && ($resStatusCommitted['data']['status'] ?? '') === 'committed'
        && ($resStatusCommitted['data']['committed'] ?? false) === true
        && ($resStatusCommitted['data']['action_id'] ?? '') === $actionIdFault1
        && !empty($resStatusCommitted['data']['committed_at'])
        && !empty($resStatusCommitted['data']['workspace']),
        '23.2 getActionStatus for committed action returns authoritative status = committed with receipt and workspace'
    );

    // 24. XP Reversal Transaction Ownership Coordination
    // 24.1 Raw external transaction rejection
    $wpdb->query('START TRANSACTION');
    $caughtRawTxEx = false;
    try {
        $xpService->reverseTransaction($studentA, 'daily_missions', 'test_xp_fault_' . $suffix, 'Raw external transaction test');
    } catch (\Throwable $e) {
        $caughtRawTxEx = true;
    }
    $wpdb->query('ROLLBACK');
    assert_pw(
        $caughtRawTxEx,
        '24.1 XPService::reverseTransaction rejects raw uncoordinated external transaction with 503 before mutation'
    );

    // 24.2 Coordinated outer transaction with outer commit
    $coordTxnSourceKey = 'coord_commit_' . $suffix;
    $xpService->awardXP($studentA, 50, 'daily_missions', $coordTxnSourceKey);
    $xpBeforeCoord = $xpService->getTotalXP($studentA);

    \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
    $revOuterCommit = $xpService->reverseTransaction($studentA, 'daily_missions', $coordTxnSourceKey, 'Coordinated outer commit test');
    assert_pw(
        !empty($revOuterCommit['reversed']) && !empty($revOuterCommit['in_outer_transaction']),
        '24.2a reverseTransaction inside RuntimeEngine outer transaction succeeds with in_outer_transaction = true'
    );
    \CNM\Dashboard\Services\RuntimeEngine::commit();

    $xpAfterCoordCommit = $xpService->getTotalXP($studentA);
    assert_pw(
        $xpAfterCoordCommit === ($xpBeforeCoord - 50),
        '24.2b Committing outer transaction executes deferred total XP rebuild and locks are released cleanly'
    );

    // 24.3 Coordinated outer transaction with outer rollback
    $coordRollbackSourceKey = 'coord_rollback_' . $suffix;
    $xpService->awardXP($studentA, 30, 'daily_missions', $coordRollbackSourceKey);
    $xpBeforeCoordRollback = $xpService->getTotalXP($studentA);

    \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
    $revOuterRollback = $xpService->reverseTransaction($studentA, 'daily_missions', $coordRollbackSourceKey, 'Coordinated outer rollback test');
    \CNM\Dashboard\Services\RuntimeEngine::rollback();

    $xpAfterCoordRollback = $xpService->getTotalXP($studentA);
    $sourceTxnAfterRollback = $wpdb->get_row($wpdb->prepare(
        "SELECT is_reversed FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_id = %s LIMIT 1",
        $studentA,
        $coordRollbackSourceKey
    ), ARRAY_A);
    assert_pw(
        $xpAfterCoordRollback === $xpBeforeCoordRollback
        && (int) ($sourceTxnAfterRollback['is_reversed'] ?? -1) === 0,
        '24.3 Rolling back outer transaction completely rolls back reversal and original transaction remains unreversed'
    );

    // 24.2c Replay inside SAME still-open outer transaction
    $coordReplayKey = 'coord_replay_' . $suffix;
    $xpService->awardXP($studentA, 20, 'daily_missions', $coordReplayKey);
    $xpBeforeReplayTx = $xpService->getTotalXP($studentA);

    \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
    $revReplayInitial = $xpService->reverseTransaction($studentA, 'daily_missions', $coordReplayKey, 'Initial reverse in outer tx');
    // Replay inside SAME still-open outer transaction
    $revReplayDuplicate = $xpService->reverseTransaction($studentA, 'daily_missions', $coordReplayKey, 'Duplicate reverse in SAME outer tx');

    $xpWhileReplayTxOpen = $xpService->getTotalXP($studentA);
    \CNM\Dashboard\Services\RuntimeEngine::commit();
    $xpAfterReplayCommit = $xpService->getTotalXP($studentA);

    assert_pw(
        !empty($revReplayInitial['reversed'])
        && !empty($revReplayDuplicate['reversed'])
        && !empty($revReplayDuplicate['already_reversed'])
        && !empty($revReplayDuplicate['in_outer_transaction'])
        && (int) $revReplayDuplicate['reversal_id'] === (int) $revReplayInitial['reversal_id']
        && (int) $revReplayDuplicate['reversal_id'] > 0
        && $xpWhileReplayTxOpen === $xpBeforeReplayTx
        && $xpAfterReplayCommit === ($xpBeforeReplayTx - 20),
        '24.2c Replay inside SAME still-open outer transaction defers cache rebuild and commits authoritative matching reversal_id'
    );

    // 24.4 Genuinely overlapping reversal using child worker with barrier sync across separate DB processes
    $concurrentRevKey = 'concurrent_rev_' . $suffix;
    $xpService->awardXP($studentA, 25, 'daily_missions', $concurrentRevKey);
    $xpBeforeConcurrent = $xpService->getTotalXP($studentA);

    $readyFile   = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xp_rev_ready_' . $suffix . '.tmp';
    $barrierFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xp_rev_barrier_' . $suffix . '.tmp';
    $outputFile  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xp_rev_out_' . $suffix . '.json';

    if (file_exists($readyFile)) @unlink($readyFile);
    if (file_exists($barrierFile)) @unlink($barrierFile);
    if (file_exists($outputFile)) @unlink($outputFile);

    $phpCli = 'C:\Users\Preoator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe';
    $phpIni = 'C:\Users\Preoator\AppData\Roaming\Local\run\uLJpiaxW1\conf\php\php.ini';
    $workerScript = __DIR__ . DIRECTORY_SEPARATOR . 'xp_reversal_concurrency_worker.php';

    $cmd = sprintf(
        'cmd /c start /B "" "%s" -c "%s" "%s" %d "%s" "%s" "%s" "%s" "%s" "%s"',
        $phpCli,
        $phpIni,
        $workerScript,
        $studentA,
        'daily_missions',
        $concurrentRevKey,
        'Concurrent worker reversal',
        $readyFile,
        $barrierFile,
        $outputFile
    );

    pclose(popen($cmd, 'r'));

    // Wait for worker to boot and signal readiness
    $workerReady = false;
    $waitStart = time();
    while (time() - $waitStart < 10) {
        if (file_exists($readyFile)) {
            $workerReady = true;
            break;
        }
        usleep(5000);
    }

    // Release barrier and run concurrent reverseTransaction simultaneously
    touch($barrierFile);
    $mainConcurrentRes = $xpService->reverseTransaction(
        $studentA,
        'daily_missions',
        $concurrentRevKey,
        'Concurrent main process reversal'
    );

    // Wait for worker output
    $workerOut = null;
    $waitWorker = time();
    while (time() - $waitWorker < 10) {
        if (file_exists($outputFile) && filesize($outputFile) > 0) {
            $raw = file_get_contents($outputFile);
            $workerOut = json_decode($raw, true);
            if (is_array($workerOut)) {
                break;
            }
        }
        usleep(5000);
    }

    $negCountConcurrent = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_id = %s AND xp_amount < 0",
        $studentA,
        $concurrentRevKey
    ));
    $xpAfterConcurrent = $xpService->getTotalXP($studentA);

    @unlink($readyFile);
    @unlink($barrierFile);
    @unlink($outputFile);

    assert_pw(
        $workerReady
        && is_array($workerOut)
        && ($workerOut['status'] ?? '') === 'ok'
        && !empty($mainConcurrentRes['reversed'])
        && !empty($workerOut['data']['reversed'])
        && $negCountConcurrent === 1
        && $xpAfterConcurrent === ($xpBeforeConcurrent - 25),
        '24.4 Genuinely overlapping concurrent reversal across separate DB connections commits exactly one negative row with zero duplicate deductions'
    );

    // 25. Source Availability Workspace State & HTTP 503 Propagation
    $mockBrokenCtrl = new RefocusProgressWinsController($mockBadTableService);
    wp_set_current_user($studentA);
    $resBrokenWs = call_pw_endpoint($mockBrokenCtrl, 'getWorkspace', [], 'GET');
    assert_pw(
        $resBrokenWs['status'] === 503
        && ($resBrokenWs['data']['status'] ?? '') === 'unavailable'
        && ($resBrokenWs['data']['workspace']['workspace_state'] ?? '') === 'unavailable',
        '25.1 Unavailable core sources propagate HTTP 503 and workspace_state = unavailable, never first_visit'
    );

    // 26. Parent Multi-Page Pagination with Mixed Personal & Recorded Achievements
    // Insert 10 recorded achievements and 5 personal wins for studentA
    $multiPageSuffix = 'mp_' . $suffix;
    for ($i = 1; $i <= 10; $i++) {
        $wpdb->insert($wpdb->prefix . 'cnm_win_vault', [
            'student_id'      => $studentA,
            'source_tool'     => 'daily_missions',
            'event_key'       => "mp_recorded_{$multiPageSuffix}_{$i}",
            'title'           => "Recorded Achievement {$i} {$multiPageSuffix}",
            'description'     => "Mission completion {$i}",
            'occurrence_date' => '2026-11-04',
            'validity_status' => 'valid',
            'created_at'      => sprintf('2026-11-04 10:00:%02d', $i),
        ]);
    }
    for ($j = 1; $j <= 5; $j++) {
        $wpdb->insert($wpdb->prefix . 'cnm_win_vault', [
            'student_id'      => $studentA,
            'source_tool'     => 'personal',
            'event_key'       => "mp_personal_{$multiPageSuffix}_{$j}",
            'title'           => "Personal Win {$j} {$multiPageSuffix}",
            'description'     => "Student reported notes {$j}",
            'occurrence_date' => '2026-11-04',
            'validity_status' => 'valid',
            'created_at'      => sprintf('2026-11-04 11:00:%02d', $j),
        ]);
    }

    wp_set_current_user($parentA);
    // Request page 1 with win_per_page = 5
    $resParentP1 = call_pw_endpoint($ctrl, 'getWorkspace', [
        'student_id'   => $studentA,
        'win_per_page' => 5,
        'win_page'     => 1,
    ], 'GET');
    $p1Vault = $resParentP1['data']['workspace']['win_vault'] ?? [];
    $p1Items = (array) ($p1Vault['items'] ?? []);

    // Request page 2 with win_per_page = 5
    $resParentP2 = call_pw_endpoint($ctrl, 'getWorkspace', [
        'student_id'   => $studentA,
        'win_per_page' => 5,
        'win_page'     => 2,
    ], 'GET');
    $p2Vault = $resParentP2['data']['workspace']['win_vault'] ?? [];
    $p2Items = (array) ($p2Vault['items'] ?? []);

    // Verify parent counts and pagination
    $parentP1HasPersonal = false;
    foreach ($p1Items as $item) {
        if (!empty($item['is_personal_win']) || ($item['source_tool'] ?? '') === 'personal') {
            $parentP1HasPersonal = true;
        }
    }
    $parentP2HasPersonal = false;
    foreach ($p2Items as $item) {
        if (!empty($item['is_personal_win']) || ($item['source_tool'] ?? '') === 'personal') {
            $parentP2HasPersonal = true;
        }
    }

    assert_pw(
        $resParentP1['status'] === 200
        && count($p1Items) === 5
        && !$parentP1HasPersonal
        && (int) ($p1Vault['page'] ?? 0) === 1
        && (int) ($p1Vault['total_pages'] ?? 0) >= 2
        && (int) ($p1Vault['personal_count'] ?? -1) === 0
        && (int) ($p1Vault['total_all_count'] ?? 0) >= 10,
        '26.1 Parent Win Vault page 1 has 5 items, excludes personal wins, and maintains global total count (never single-page count)'
    );

    assert_pw(
        $resParentP2['status'] === 200
        && count($p2Items) === 5
        && !$parentP2HasPersonal
        && (int) ($p2Vault['page'] ?? 0) === 2
        && (int) ($p2Vault['personal_count'] ?? -1) === 0
        && (int) ($p2Vault['total_all_count'] ?? 0) === (int) ($p1Vault['total_all_count'] ?? 0),
        '26.2 Parent Win Vault page 2 displays next page of recorded achievements with identical global total count'
    );

    // -------------------------------------------------------------------------
    // SECTION 10: Derived Metrics Availability & Parent View Null Invariants
    // -------------------------------------------------------------------------
    // 27.1 Focus unavailable: consistency calendar marks non-qualifying past days as data_unavailable, never no_record
    $mockFocusUnavailService = new class extends ProgressWinsService {
        protected function loadFocusBlocksEvidenceReadOnly(int $studentId, array $rangeBounds, \DateTimeZone $tz): array {
            return [
                'status'                  => 'unavailable',
                'eligible_focus_minutes'  => null,
                'qualifying_dates'        => [],
                'all_eligible_sessions'   => [],
                'sessions_in_range'       => [],
                'other_activity_dates'    => [],
            ];
        }
    };
    $mockFocusCtrl = new RefocusProgressWinsController($mockFocusUnavailService);
    $resFocusUnavail = call_pw_endpoint($mockFocusCtrl, 'getWorkspace', ['student_id' => $studentA], 'GET');
    $calDaysFocus = $resFocusUnavail['data']['workspace']['overview']['consistency']['calendar_days'] ?? [];
    $consStatusFocus = $resFocusUnavail['data']['workspace']['overview']['consistency']['status'] ?? '';
    $foundNoRecordFocus = false;
    $foundDataUnavailFocus = false;
    foreach ($calDaysFocus as $cd) {
        if ($cd['state'] === 'no_record') $foundNoRecordFocus = true;
        if ($cd['state'] === 'data_unavailable') $foundDataUnavailFocus = true;
    }
    assert_pw(
        $resFocusUnavail['status'] === 503
        && $consStatusFocus === 'partial'
        && !$foundNoRecordFocus
        && $foundDataUnavailFocus,
        '27.1 Focus unavailable marks past missing dates data_unavailable and summary status partial, never publishing no_record'
    );

    // 27.2 Planner unavailable: consistency calendar marks non-qualifying past days as data_unavailable, never no_record
    $mockPlannerUnavailService = new class extends ProgressWinsService {
        protected function loadPlannerAndMissionsReadOnly(int $studentId, array $rangeBounds): array {
            return [
                'status'                    => 'unavailable',
                'completed_count'           => null,
                'qualifying_mission_dates'  => [],
                'tasks_by_id'               => [],
                'completion_evidence_index' => [],
                'other_activity_dates'      => [],
            ];
        }
    };
    $mockPlannerCtrl = new RefocusProgressWinsController($mockPlannerUnavailService);
    $resPlannerUnavail = call_pw_endpoint($mockPlannerCtrl, 'getWorkspace', ['student_id' => $studentA, 'range_preset' => 'last_week'], 'GET');
    $calDaysPlanner = $resPlannerUnavail['data']['workspace']['overview']['consistency']['calendar_days'] ?? [];
    $consStatusPlanner = $resPlannerUnavail['data']['workspace']['overview']['consistency']['status'] ?? '';
    $foundNoRecordPlanner = false;
    $foundDataUnavailPlanner = false;
    foreach ($calDaysPlanner as $cd) {
        if ($cd['state'] === 'no_record') $foundNoRecordPlanner = true;
        if ($cd['state'] === 'data_unavailable') $foundDataUnavailPlanner = true;
    }
    assert_pw(
        $resPlannerUnavail['status'] === 503
        && $consStatusPlanner === 'partial'
        && !$foundNoRecordPlanner
        && $foundDataUnavailPlanner,
        '27.2 Planner unavailable marks past missing dates data_unavailable and summary status partial, never publishing no_record'
    );

    // 27.3 Win Vault unavailable in parent view preserves null totals and pagination (never 0 or 1)
    $vmWithUnavailableVault = [
        'win_vault' => [
            'status'           => 'unavailable',
            'recorded_count'   => null,
            'personal_count'   => null,
            'favourites_count' => null,
            'total_all_count'  => null,
            'filtered_count'   => null,
            'total_pages'      => null,
            'items'            => [],
        ],
    ];
    $parentSafeVault = $service->projectParentSafeWorkspace($vmWithUnavailableVault);
    assert_pw(
        $parentSafeVault['win_vault']['recorded_count'] === null
        && $parentSafeVault['win_vault']['total_all_count'] === null
        && $parentSafeVault['win_vault']['filtered_count'] === null
        && $parentSafeVault['win_vault']['total_pages'] === null,
        '27.3 Win Vault unavailable in parent view preserves null totals and pagination (never substituted with 0 or 1)'
    );

    // 27.4 Activity History unavailable in parent view preserves null totals and pagination (never 0)
    $vmWithUnavailableHistory = [
        'activity_history' => [
            'status'          => 'unavailable',
            'total_all_count' => null,
            'filtered_count'  => null,
            'total_pages'     => null,
            'items'           => [],
        ],
    ];
    $parentSafeHistory = $service->projectParentSafeWorkspace($vmWithUnavailableHistory);
    assert_pw(
        $parentSafeHistory['activity_history']['total_all_count'] === null
        && $parentSafeHistory['activity_history']['filtered_count'] === null
        && $parentSafeHistory['activity_history']['total_pages'] === null,
        '27.4 Activity History unavailable in parent view preserves null totals and pagination'
    );

    // 27.5 Valid empty student returns available status with truthful no_record
    $cleanCalDays = $wsFirst['overview']['consistency']['calendar_days'] ?? [];
    $foundCleanNoRecord = false;
    foreach ($cleanCalDays as $cd) {
        if ($cd['state'] === 'no_record') $foundCleanNoRecord = true;
    }
    assert_pw(
        $resFirstVisit['status'] === 200
        && ($wsFirst['overview']['consistency']['status'] ?? '') === 'available'
        && $foundCleanNoRecord,
        '27.5 Valid empty student returns consistency status available with truthful no_record calendar days'
    );

    // -------------------------------------------------------------------------
    // SECTION 11: Durable Action Status & Cancellation
    // -------------------------------------------------------------------------
    // 28.1 checkActionStatus under student lock
    wp_set_current_user($studentA);
    $statusLockedRes = $service->checkActionStatus($studentA, 'pw_status_test_' . $suffix);
    assert_pw(
        $statusLockedRes['status'] === 'not_found' && empty($statusLockedRes['committed']),
        '28.1 checkActionStatus executes safely under student mutation lock'
    );

    // 28.2 checkActionStatus with cancel=true sets durable tombstone and rejects subsequent mutation with 409
    $cancelActionId = 'pw_cancel_tombstone_' . $suffix;
    $cancelRes = $service->checkActionStatus($studentA, $cancelActionId, [], true);
    assert_pw(
        $cancelRes['status'] === 'cancelled' && empty($cancelRes['committed']),
        '28.2a checkActionStatus with cancel=true records durable cancellation tombstone in student action ledger'
    );

    $caughtCancelledMutation = false;
    $cancelledMutationCode = '';
    try {
        $service->createPersonalWin($studentA, [
            'action_id'       => $cancelActionId,
            'title'           => 'Win that was cancelled',
            'occurrence_date' => '2026-11-03',
        ]);
    } catch (\CNM\Dashboard\Exceptions\ProgressWinsConflictException $e) {
        $caughtCancelledMutation = true;
        $cancelledMutationCode = $e->getErrorCode();
    } catch (\Throwable $e) {
        $caughtCancelledMutation = true;
        $cancelledMutationCode = (string) $e->getCode();
    }
    assert_pw(
        $caughtCancelledMutation && ($cancelledMutationCode === 'action_cancelled' || $cancelledMutationCode === '409'),
        '28.2b Mutation re-attempting a cancelled action_id is rejected with 409 action_cancelled'
    );

    // 28.3 Action status for expired ledger receipt (>200 entries) returns status=unknown, receipt_expired=true
    $padStudentId = $studentB;
    $paddedLedger = [];
    for ($k = 1; $k <= 200; $k++) {
        $paddedLedger['pw_pad_' . $k] = [
            'op'           => 'save_personal_win',
            'committed_at' => '2026-10-01 10:00:00',
            'summary'      => [],
        ];
    }
    $stRow = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d", $padStudentId));
    if ($stRow) {
        $wpdb->update(
            $wpdb->prefix . 'cnm_progress_wins_state',
            ['action_ledger_json' => wp_json_encode($paddedLedger)],
            ['student_id' => $padStudentId]
        );
    } else {
        $wpdb->insert(
            $wpdb->prefix . 'cnm_progress_wins_state',
            [
                'student_id'         => $padStudentId,
                'version'            => 2,
                'action_ledger_json' => wp_json_encode($paddedLedger),
                'created_at'         => function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s'),
                'updated_at'         => function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s'),
            ]
        );
    }
    $expiredStatusRes = $service->checkActionStatus($padStudentId, 'pw_ancient_unrecorded_action');
    assert_pw(
        $expiredStatusRes['status'] === 'unknown' && !empty($expiredStatusRes['receipt_expired']),
        '28.3 Action status lookup on saturated ledger (>200 entries) honestly returns status=unknown and receipt_expired=true'
    );

    // -------------------------------------------------------------------------
    // SECTION 12: Recovery Security, Parent Hardening & Survivor Tombstones
    // -------------------------------------------------------------------------
    // 29.1 Linked parent GET action-status is denied with 403 parent_access_forbidden and zero sentinels leak
    wp_set_current_user($parentA);
    $parentStatusRes = call_pw_endpoint($ctrl, 'getActionStatus', [
        'student_id' => $studentA,
        'action_id'  => 'pw_parent_probe_' . $suffix,
    ], 'GET');
    $parentStatusJson = wp_json_encode($parentStatusRes);
    $parentStatusHasSentinel = str_contains($parentStatusJson, $sentinelStrategyFollowup)
        || str_contains($parentStatusJson, $sentinelPersonalWin)
        || str_contains($parentStatusJson, $sentinelPrivateNote);
    assert_pw(
        $parentStatusRes['status'] === 403
        && ($parentStatusRes['data']['code'] ?? '') === 'parent_access_forbidden'
        && !$parentStatusHasSentinel,
        '29.1 Linked parent GET action-status is refused with 403 parent_access_forbidden and leaks zero student sentinels'
    );

    // 29.2 Linked parent POST action-cancel is denied with 403 parent_write_forbidden
    wp_set_current_user($parentA);
    $parentCancelRes = call_pw_endpoint($ctrl, 'cancelAction', [
        'student_id' => $studentA,
        'action_id'  => 'pw_parent_cancel_' . $suffix,
    ], 'POST');
    assert_pw(
        $parentCancelRes['status'] === 403
        && ($parentCancelRes['data']['code'] ?? '') === 'parent_write_forbidden',
        '29.2 Linked parent POST action-cancel is refused with 403 parent_write_forbidden'
    );

    // 29.3 Unrelated student GET status and POST cancel are denied with 403 forbidden_student_scope
    wp_set_current_user($studentB);
    $foreignStatusRes = call_pw_endpoint($ctrl, 'getActionStatus', [
        'student_id' => $studentA,
        'action_id'  => 'pw_foreign_status_' . $suffix,
    ], 'GET');
    $foreignCancelRes = call_pw_endpoint($ctrl, 'cancelAction', [
        'student_id' => $studentA,
        'action_id'  => 'pw_foreign_cancel_' . $suffix,
    ], 'POST');
    assert_pw(
        $foreignStatusRes['status'] === 403
        && in_array($foreignStatusRes['data']['code'] ?? '', ['forbidden_student_scope', 'write_forbidden'], true)
        && $foreignCancelRes['status'] === 403
        && in_array($foreignCancelRes['data']['code'] ?? '', ['forbidden_student_scope', 'write_forbidden'], true),
        '29.3 Unrelated student is denied from reading action status or cancelling actions for another student (403 forbidden_student_scope / write_forbidden)'
    );

    // 29.4 GET action-status with cancel=1 causes ZERO DB writes (strictly read-only invariant)
    wp_set_current_user($studentA);
    $stateRowBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT version, updated_at, action_ledger_json FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d",
        $studentA
    ), ARRAY_A);
    $getCancelActId = 'pw_get_cancel_noop_' . $suffix;
    $resGetCancelNoop = call_pw_endpoint($ctrl, 'getActionStatus', [
        'action_id' => $getCancelActId,
        'cancel'    => 1,
    ], 'GET');
    $stateRowAfter = $wpdb->get_row($wpdb->prepare(
        "SELECT version, updated_at, action_ledger_json FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d",
        $studentA
    ), ARRAY_A);
    assert_pw(
        $resGetCancelNoop['status'] === 200
        && ($resGetCancelNoop['data']['status'] ?? '') === 'not_found'
        && ($resGetCancelNoop['data']['committed'] ?? true) === false
        && (int) ($stateRowBefore['version'] ?? 0) === (int) ($stateRowAfter['version'] ?? 0)
        && ($stateRowBefore['updated_at'] ?? '') === ($stateRowAfter['updated_at'] ?? '')
        && ($stateRowBefore['action_ledger_json'] ?? '') === ($stateRowAfter['action_ledger_json'] ?? '')
        && !str_contains($stateRowAfter['action_ledger_json'] ?? '', $getCancelActId),
        '29.4 GET action-status with cancel=1 is strictly read-only, returning not_found and performing zero database writes'
    );

    // 29.5 Action ID format validation (missing, oversized, special chars)
    wp_set_current_user($studentA);
    $resEmptyActId   = call_pw_endpoint($ctrl, 'getActionStatus', ['action_id' => ''], 'GET');
    $resLongActId    = call_pw_endpoint($ctrl, 'getActionStatus', ['action_id' => str_repeat('a', 129)], 'GET');
    $resBadCharId    = call_pw_endpoint($ctrl, 'getActionStatus', ['action_id' => 'bad action id with spaces!'], 'GET');
    $resEmptyCancel  = call_pw_endpoint($ctrl, 'cancelAction', ['action_id' => ''], 'POST');
    $resLongCancel   = call_pw_endpoint($ctrl, 'cancelAction', ['action_id' => str_repeat('b', 129)], 'POST');
    $resBadCharCancel = call_pw_endpoint($ctrl, 'cancelAction', ['action_id' => 'bad!action<cancel>'], 'POST');

    assert_pw(
        $resEmptyActId['status'] === 400 && ($resEmptyActId['data']['code'] ?? '') === 'missing_action_id'
        && $resLongActId['status'] === 400 && ($resLongActId['data']['code'] ?? '') === 'invalid_action_id'
        && $resBadCharId['status'] === 400 && ($resBadCharId['data']['code'] ?? '') === 'invalid_action_id'
        && $resEmptyCancel['status'] === 400 && ($resEmptyCancel['data']['code'] ?? '') === 'missing_action_id'
        && $resLongCancel['status'] === 400 && ($resLongCancel['data']['code'] ?? '') === 'invalid_action_id'
        && $resBadCharCancel['status'] === 400 && ($resBadCharCancel['data']['code'] ?? '') === 'invalid_action_id',
        '29.5 Status and cancellation endpoints reject missing, oversized (>128 chars), and invalid format action IDs with 400'
    );

    // 29.6 Cancellation on saturated ledger (>200 entries) refused
    wp_set_current_user($padStudentId);
    $cancelSaturatedRes = call_pw_endpoint($ctrl, 'cancelAction', [
        'action_id' => 'pw_cancel_on_saturated_' . $suffix,
    ], 'POST');
    assert_pw(
        $cancelSaturatedRes['status'] === 200
        && ($cancelSaturatedRes['data']['status'] ?? '') === 'unknown'
        && !empty($cancelSaturatedRes['data']['receipt_expired']),
        '29.6 Cancellation on saturated ledger (>200 entries) is refused with status=unknown and receipt_expired=true'
    );

    // 29.7 Fallback DB failure yields 503 RuntimeException without writing cancellation tombstone
    $mockDbErrorService = new class extends ProgressWinsService {
        protected function queryWinVaultForActionStatus(int $studentId, string $actionId, string $eventKey): ?array {
            throw new \RuntimeException('Simulated deadlock during win vault query');
        }
    };
    $mockDbErrorCtrl = new RefocusProgressWinsController($mockDbErrorService);
    wp_set_current_user($studentA);
    $resDbError = call_pw_endpoint($mockDbErrorCtrl, 'getActionStatus', [
        'action_id' => 'pw_db_error_test_' . $suffix,
    ], 'GET');
    $resDbErrorCancel = call_pw_endpoint($mockDbErrorCtrl, 'cancelAction', [
        'action_id' => 'pw_db_error_cancel_' . $suffix,
    ], 'POST');
    assert_pw(
        $resDbError['status'] === 503
        && ($resDbError['data']['code'] ?? '') === 'service_unavailable'
        && $resDbErrorCancel['status'] === 503
        && ($resDbErrorCancel['data']['code'] ?? '') === 'service_unavailable',
        '29.7 Win Vault fallback query failure yields 503 service_unavailable and never declares not_found or records cancellation'
    );

    // 29.8 Survivor tombstones survive 205 subsequent operations and reject late replay with 409 action_cancelled
    wp_set_current_user($studentA);
    $survivorActionId = 'pw_survivor_tombstone_' . $suffix;
    $resCancelSurvivor = call_pw_endpoint($ctrl, 'cancelAction', [
        'action_id' => $survivorActionId,
    ], 'POST');
    assert_pw(
        $resCancelSurvivor['status'] === 200
        && ($resCancelSurvivor['data']['status'] ?? '') === 'cancelled',
        '29.8a Student POST action-cancel creates authoritative cancellation tombstone'
    );

    // Now perform 205 operations for studentA into ledger
    $stateSurvivor = $wpdb->get_row($wpdb->prepare("SELECT version, action_ledger_json FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d", $studentA), ARRAY_A);
    $survivorLedger = json_decode((string) ($stateSurvivor['action_ledger_json'] ?? '{}'), true);
    if (!is_array($survivorLedger)) $survivorLedger = [];
    for ($rot = 1; $rot <= 205; $rot++) {
        $survivorLedger['pw_rot_' . $rot] = [
            'op'           => 'save_personal_win',
            'committed_at' => sprintf('2026-10-02 12:00:%02d', $rot % 60),
            'summary'      => ['rot' => $rot],
        ];
    }
    // Persist rotated ledger through service
    $survivorNextVer = $service->testPersistLedger($studentA, (int) $stateSurvivor['version'], true, $survivorLedger);
    // Check DB directly: tombstone is STILL in ledger
    $stateAfterRotation = $wpdb->get_row($wpdb->prepare("SELECT action_ledger_json FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d", $studentA), ARRAY_A);
    $ledgerAfterRotation = json_decode((string) ($stateAfterRotation['action_ledger_json'] ?? '{}'), true);
    $tombstoneSurvived = isset($ledgerAfterRotation[$survivorActionId]) && ($ledgerAfterRotation[$survivorActionId]['status'] ?? '') === 'cancelled';

    // Now attempt late replay of cancelled action
    $resLateReplay = call_pw_endpoint($ctrl, 'createPersonalWin', [
        'action_id'       => $survivorActionId,
        'title'           => 'Attempting late replay of cancelled action',
        'occurrence_date' => '2026-11-04',
    ], 'POST');

    assert_pw(
        $tombstoneSurvived
        && $resLateReplay['status'] === 409
        && ($resLateReplay['data']['code'] ?? '') === 'action_cancelled',
        '29.8b Cancelled action tombstone survives 205 subsequent operations and late replay is authoritatively rejected with 409 action_cancelled'
    );

    // -------------------------------------------------------------------------
    // SECTION 9: Protected Baseline Records Invariant Check
    // -------------------------------------------------------------------------
    $scoreRow167After  = (string) $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
    $s96ToolCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After     = $wpdb->get_row("SELECT updated_at, data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $founderRevsAfter  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

    assert_pw(
        $scoreRow167Before === '175.00' && $scoreRow167After === '175.00',
        '16.4 Protected baseline invariant: Student 96 score_id 167 remains 175.00'
    );
    assert_pw(
        $s96ToolCountBefore === 17 && $s96ToolCountAfter === 17,
        '16.5 Protected baseline invariant: Student 96 universal_tool_states count remains 17'
    );
    assert_pw(
        ($s95Row24Before['updated_at'] ?? '') === ($s95Row24After['updated_at'] ?? '')
        && ($s95Row24Before['data'] ?? '') === ($s95Row24After['data'] ?? ''),
        '16.6 Protected baseline invariant: Student 95 row 24 remains untouched'
    );
    assert_pw(
        $founderRevsBefore === 2 && $founderRevsAfter === 2,
        '16.7 Protected baseline invariant: Founder review rows 336 and 337 remain intact'
    );

} finally {
    cleanup_pw_fixtures();
}

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo " - {$f}\n";
    }
    exit(1);
}
exit(0);
