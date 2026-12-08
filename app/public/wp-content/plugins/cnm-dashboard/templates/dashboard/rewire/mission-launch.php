<?php
/**
 * Component: REWIRE -> Today's Study Plan (Mission Launch)
 * Accent Color: Yellow (#fbbf24)
 * Responsibility: Behavioural Preparation & Study Planning (Status: Planned)
 */
include_once __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

$todayPlan     = $analytics->getTodayPlan($studentId);
$history       = $analytics->getAllHistory($studentId, 'mission_launch', 50);
$streak        = $analytics->getStreak($studentId, 'mission_launch');
$rate          = $analytics->getCompletionRate($studentId, 'mission_launch');
$weekStats     = $analytics->getThisWeekStats($studentId, 'mission_launch');
$aiInsight     = $insights->generateMissionInsight($history, $streak, $rate, $weekStats);
$personalBests = $analytics->getPersonalBests($studentId, 'mission_launch');

// ──────────────────────────────────────────────────────────────────────────────
// DAILY GOAL PERSISTENCE
// Resolves the student's current goal-cycle state from DB + user meta.
//
// Storage keys (WordPress user meta):
//   cnm_daily_goal_cycle_start  – MySQL datetime: start of the active cycle
//   cnm_daily_goal_completed_at – MySQL datetime: when 3/3 was hit (empty = not yet)
//   cnm_daily_goal_target       – integer target (default 3, future-upgradable)
//
// Count is: COUNT(DISTINCT entry_uuid) WHERE status='completed'
//           since cycle_start — executed directly in SQL, never via PHP row-counting.
//
// Reset rule:
//   Only reset when the PREVIOUS cycle was COMPLETED and a NEW calendar day has begun.
//   If the previous cycle was never completed, carry progress forward indefinitely.
// ──────────────────────────────────────────────────────────────────────────────
if ( ! function_exists('cnm_resolve_daily_goal') ) :
    function cnm_resolve_daily_goal( int $studentId ) : array {
        global $wpdb;

        // ── 1. Read and validate user meta ───────────────────────────────────
        // Clamp target to 1–10. Never trust a stored value blindly:
        // corrupt meta (0, -4, 999) must never break the daily goal display.
        $target = (int) get_user_meta( $studentId, 'cnm_daily_goal_target', true );
        if ( $target < 1 || $target > 10 ) {
            $target = 3; // behavioural default
            update_user_meta( $studentId, 'cnm_daily_goal_target', $target );
        }

        $cycleStart  = get_user_meta( $studentId, 'cnm_daily_goal_cycle_start',  true );
        $completedAt = get_user_meta( $studentId, 'cnm_daily_goal_completed_at', true );

        // ── 2. Bootstrap: first ever page load ──────────────────────────────
        // Anchor to the start of today in WordPress's configured timezone.
        // Never use PHP date() here — it ignores the WP timezone setting.
        if ( ! $cycleStart ) {
            $cycleStart = wp_date( 'Y-m-d' ) . ' 00:00:00';
            update_user_meta( $studentId, 'cnm_daily_goal_cycle_start', $cycleStart );
        }

        // ── 3. Count distinct completed missions since cycle start ────────────
        //
        // TODO [Performance – future migration]: entry_uuid is currently stored
        //   inside the `data` JSON column. Every query must run JSON_EXTRACT() and
        //   JSON_UNQUOTE() on each row. At current student volumes this is fine.
        //   When wp_cnm_universal_tool_history grows to tens of thousands of rows
        //   per student, add entry_uuid as a dedicated VARCHAR(36) indexed column
        //   so this can become COUNT(DISTINCT entry_uuid) with a full index scan.
        //   Implement during the next planned database migration.
        //
        // Corrupted-record guard: rows where entry_uuid is NULL or empty string are
        //   excluded entirely. COUNT(DISTINCT NULL) in MariaDB/MySQL evaluates to 1
        //   if any NULL is present, which would falsely inflate the goal counter.
        //   Filtering prevents that edge case, even if today every row is clean.
        $table    = $wpdb->prefix . 'cnm_universal_tool_history';
        $rawCount = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')))
               FROM {$table}
              WHERE student_id = %d
                AND tool_type  = 'mission_launch'
                AND status     = 'completed'
                AND created_at >= %s
                AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')) IS NOT NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')) != ''",
            $studentId,
            $cycleStart
        ) );

        // ── 4. Recovery / self-healing ───────────────────────────────────────
        // If rawCount already meets or exceeds the target but completed_at was
        // never written (server crash, race condition, failed meta write, etc.),
        // record it now. This MUST run before the reset check so that the next
        // day's reset logic has a valid completed_at date to compare against.
        // Without this, a crash mid-save would leave the goal perpetually un-reset.
        if ( $rawCount >= $target && ! $completedAt ) {
            $completedAt = current_time( 'mysql' );
            update_user_meta( $studentId, 'cnm_daily_goal_completed_at', $completedAt );
        }

        // ── 5. Reset check ───────────────────────────────────────────────────
        // Only reset when the goal was completed (recorded normally or via recovery
        // step above) AND a new calendar day has started in WP's timezone.
        // An INCOMPLETE cycle must always carry forward — never auto-reset.
        if ( $completedAt ) {
            $completedDateLocal = wp_date( 'Y-m-d', strtotime( $completedAt ) );
            $todayLocal         = wp_date( 'Y-m-d' );

            if ( $completedDateLocal < $todayLocal ) {
                // Previous cycle is done and a new day has begun → fresh cycle
                $cycleStart  = $todayLocal . ' 00:00:00';
                $completedAt = '';
                update_user_meta( $studentId, 'cnm_daily_goal_cycle_start',  $cycleStart );
                update_user_meta( $studentId, 'cnm_daily_goal_completed_at', '' );

                // Re-count against the NEW cycle start so $rawCount is never stale.
                // Without this second query, the return value would still hold the
                // previous cycle's total (e.g. 3) and the card would show 3/3 instead
                // of 0/3 on the fresh day — a critical display correctness bug.
                $rawCount = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')))
                       FROM {$table}
                      WHERE student_id = %d
                        AND tool_type  = 'mission_launch'
                        AND status     = 'completed'
                        AND created_at >= %s
                        AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')) IS NOT NULL
                        AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')) != ''",
                    $studentId,
                    $cycleStart
                ) );
            }
            // completedDateLocal === todayLocal: goal completed today, carry as-is.
        }

        return [
            'target'       => $target,
            'actual'       => $rawCount,                  // true completed-session count
            'done'         => min( $rawCount, $target ),  // capped for display at target
            'completed'    => $rawCount >= $target,
            'cycle_start'  => $cycleStart,
            'completed_at' => $completedAt,
        ];
    }
endif;

$goalState = cnm_resolve_daily_goal( $studentId );
?>

<style>
.cnm-chip-group {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.cnm-chip-btn {
    height: 42px;
    padding: 0 16px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    background: transparent !important;
    border: 1px solid rgba(251, 191, 36, 0.35) !important;
    color: #cbd5e1 !important;
}
.cnm-chip-btn:hover {
    border-color: #fbbf24 !important;
    color: #ffffff !important;
    background: rgba(251, 191, 36, 0.08) !important;
    transform: translateY(-1px);
}
.cnm-chip-btn.active {
    background: #fbbf24 !important;
    border: 1px solid #fbbf24 !important;
    color: #0f172a !important;
    font-weight: 800 !important;
    box-shadow: 0 0 16px rgba(251, 191, 36, 0.35) !important;
}
.cnm-btn-gold-save {
    background: #fbbf24;
    color: #0f172a;
    font-size: 15px;
    font-weight: 800;
    border: none;
    border-radius: 12px;
    height: 48px;
    width: 100%;
    cursor: pointer;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-shadow: 0 4px 14px rgba(251, 191, 36, 0.25);
}
.cnm-btn-gold-save:hover {
    background: #f59e0b;
    box-shadow: 0 0 22px rgba(251, 191, 36, 0.45);
    transform: translateY(-1px);
}
</style>

<div class="cnm-desktop-layout" id="rewireMissionLaunchWrapper" data-student-id="<?php echo (int)$studentId; ?>">
    <!-- Page Header -->
    <div class="cnm-desktop-header">
        <div class="cnm-header-left">
            <span class="cnm-eyebrow-tag cnm-u-text-warning">REWIRE • STUDY PLANNING</span>
            <h1 class="cnm-page-title">Plan Today's Study</h1>
            <p class="cnm-page-subtitle">Pick your subject, set a topic, and get ready for your Focus Block.</p>
        </div>
        <div class="cnm-header-badge">
            Exam Target: <strong class="cnm-u-text-warning"><?php echo esc_html($userTargetExam); ?></strong>
        </div>
    </div>

    <!-- 70% / 30% Responsive Desktop Grid -->
    <div class="cnm-desktop-grid">
        
        <!-- LEFT WORKSPACE (70%) -->
        <div class="cnm-main-workspace">
            
            <!-- 1. PRIMARY WORKSPACE CARD: WHAT WILL YOU STUDY TODAY? -->
            <div class="cnm-workspace-card cnm-s-bt-3px-solid-status-warning" id="create-plan-form">
                <div class="cnm-card-section-title cnm-u-text-warning">
                    <span>🚀</span> WHAT WILL YOU STUDY TODAY?
                </div>

                <!-- Form Controls -->
                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-4">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Subject</label>
                        <select class="cnm-select-field" id="mission-subject-select">
                            <?php foreach ($subjectsList as $subj): ?>
                                <option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="cnm-form-group">
                        <label class="cnm-form-label">How long will you study?</label>
                        <select class="cnm-select-field" id="mission-duration-select">
                            <option value="15">15 Minutes</option>
                            <option value="20">20 Minutes</option>
                            <option value="25">25 Minutes</option>
                            <option value="30">30 Minutes</option>
                            <option value="45" selected>45 Minutes (Recommended)</option>
                            <option value="60">60 Minutes</option>
                            <option value="75">75 Minutes</option>
                            <option value="90">90 Minutes</option>
                            <option value="120">120 Minutes</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-form-group cnm-s-mt-14px">
                    <label class="cnm-form-label">What topic will you study?</label>
                    <input type="text" class="cnm-text-input" id="mission-topic-input" placeholder="e.g. Electrostatics PYQs 1–15, or Thermodynamics Ch. 4">
                    <span id="topic-error-msg" class="cnm-s-fs-11px cnm-s-c-error-text cnm-u-hidden cnm-u-mt-1">⚠️ Please write your topic before saving.</span>
                </div>

                <!-- Chips: Mood & Challenge -->
                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-4 cnm-s-mt-14px">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">How are you feeling?</label>
                        <div class="cnm-chip-group" id="mood-chips">
                            <button type="button" class="cnm-chip-btn active" data-value="Great">😊 Great</button>
                            <button type="button" class="cnm-chip-btn" data-value="Good">🙂 Good</button>
                            <button type="button" class="cnm-chip-btn" data-value="Okay">😐 Okay</button>
                            <button type="button" class="cnm-chip-btn" data-value="Struggling">😟 Need a push</button>
                        </div>
                    </div>

                    <div class="cnm-form-group">
                        <label class="cnm-form-label">What's your biggest challenge today?</label>
                        <div class="cnm-chip-group" id="challenge-chips">
                            <button type="button" class="cnm-chip-btn active" data-value="Low Motivation">💪 Low Motivation</button>
                            <button type="button" class="cnm-chip-btn" data-value="Phone Distractions">📱 Phone Distractions</button>
                            <button type="button" class="cnm-chip-btn" data-value="Difficult Topic">🧠 Hard Topic</button>
                            <button type="button" class="cnm-chip-btn" data-value="Low Energy">⚡ Low Energy</button>
                        </div>
                    </div>
                </div>

                <!-- CTA Button -->
                <div class="cnm-u-mt-5">
                    <button class="cnm-btn-gold-save" id="save-mission-btn">
                        Save Plan & Start →
                    </button>
                </div>
            </div>

            <!-- 2. SECONDARY WORKSPACE CARD: TODAY'S ACTIVE STUDY PLAN -->
            <div class="cnm-workspace-card" id="today-saved-plan-panel" style="border-top: 3px solid #10b981; margin-top: 20px; <?php echo $todayPlan ? '' : 'display:none;'; ?>">
                <div class="cnm-card-section-title cnm-u-color-emerald">
                    <span>✅</span> TODAY'S ACTIVE STUDY PLAN
                </div>

                <?php 
                $pData = $todayPlan ? $todayPlan->data_decoded : [];
                $pSubj = $pData['subject'] ?? '';
                $pTopic = $pData['topic'] ?? '';
                $pDur = $pData['duration'] ?? 0;
                $pMood = $pData['mood'] ?? '';
                $pChallenge = $pData['challenge'] ?? '';
                $pStatus = $todayPlan ? ucfirst($todayPlan->status ?? 'Planned') : '';
                $coachAdviceNote = ($pMood && $pChallenge) ? $insights->getCoachNote($pMood, $pChallenge) : '';
                ?>

                <div class="cnm-s-bg-rgba-255-255-255-0p03 cnm-s-b-1px-solid-rgba-255-255-255-0p08 cnm-s-rad-12px cnm-s-p-20px cnm-u-mb-5">
                    <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-4 cnm-s-mb-14px">
                        <div>
                            <span class="cnm-s-fs-11px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Subject</span>
                            <div id="saved-plan-subj" class="cnm-s-fs-18px cnm-s-fw-800 cnm-s-c-white"><?php echo esc_html($pSubj); ?></div>
                        </div>
                        <div>
                            <span class="cnm-s-fs-11px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Duration</span>
                            <div id="saved-plan-dur" class="cnm-s-fs-18px cnm-s-fw-800 cnm-u-text-warning"><?php echo (int)$pDur; ?> Minutes</div>
                        </div>
                    </div>
                    <div>
                        <span class="cnm-s-fs-11px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Topic</span>
                        <div id="saved-plan-topic" class="cnm-s-fs-15px cnm-u-font-bold cnm-u-color-secondary"><?php echo esc_html($pTopic); ?></div>
                    </div>
                    <div class="cnm-u-mt-3 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bt-1px-solid-rgba-255-255-255-0p06 cnm-s-pt-12px">
                        <span class="cnm-s-fs-12px cnm-u-color-muted">Status</span>
                        <span id="saved-plan-status" class="cnm-s-bg-rgba-251-191-36-0p2 cnm-u-text-warning cnm-s-b-1px-solid-rgba-251-191-36-0p4 cnm-s-p-3px-10px cnm-s-rad-99px cnm-s-fs-11px cnm-s-fw-800"><?php echo esc_html($pStatus); ?></span>
                    </div>
                </div>

                <!-- COACH ADVICE CARD -->
                <div id="today-coach-note-card" class="cnm-s-bg-rgba-251-191-36-0p04 cnm-s-b-1px-solid-rgba-251-191-36-0p25 cnm-s-rad-12px cnm-s-p-18px cnm-u-mb-5">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-dashed-rgba-251-191-36-0p3 cnm-s-pb-10px cnm-u-mb-3">
                        <span class="cnm-s-fs-13px cnm-s-fw-800 cnm-u-text-warning cnm-u-flex cnm-u-items-center cnm-s-g-6px">
                            <span>💡</span> COACH'S ADVICE
                        </span>
                    </div>
                    
                    <div class="cnm-u-flex cnm-u-gap-5 cnm-s-fs-12px cnm-u-color-muted cnm-u-mb-3">
                        <div>How you're feeling: <strong id="note-feeling-val" class="cnm-s-c-white"><?php echo esc_html($pMood); ?></strong></div>
                        <div>Today's challenge: <strong id="note-challenge-val" class="cnm-u-text-warning"><?php echo esc_html($pChallenge); ?></strong></div>
                    </div>

                    <div class="cnm-s-bt-1px-solid-rgba-255-255-255-0p06 cnm-s-pt-12px">
                        <p id="note-text-val" class="cnm-s-fs-14px cnm-s-lh-1p5 cnm-s-c-ink-bright cnm-u-font-semi cnm-u-m-0">
                            "<?php echo esc_html($coachAdviceNote); ?>"
                        </p>
                        <span class="cnm-s-fs-11px cnm-u-color-muted cnm-s-mt-6px cnm-u-block">Small actions today build tomorrow's confidence.</span>
                    </div>
                </div>

                <div class="cnm-s-bg-rgba-56-189-248-0p06 cnm-s-b-1px-solid-rgba-56-189-248-0p2 cnm-s-rad-10px cnm-s-p-14px cnm-u-mb-5">
                    <div class="cnm-s-fs-11px cnm-u-text-info cnm-u-font-bold cnm-s-tt-uppercase">WHAT'S NEXT</div>
                    <p class="cnm-s-fs-13px cnm-u-color-secondary cnm-s-m-4px-0-0-0">
                        Your plan is saved. Now start your <strong>Focus Block</strong> and begin studying.
                    </p>
                </div>

                <div>
                    <button class="cnm-btn-primary-action cnm-s-bg-status-info cnm-s-c-gold-ink cnm-u-w-full" id="start-focus-block-btn">
                        ▶ Start Focus Block
                    </button>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR (30%) -->
        <div class="cnm-sidebar-stack">

            <!-- 1. THIS WEEK Summary Stats -->
            <div class="cnm-sidebar-card">
                <div class="cnm-card-section-title">THIS WEEK</div>
                <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-10px cnm-s-mt-10px">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-10px-14px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px">
                        <span class="cnm-s-fs-12px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Study Plans</span>
                        <strong id="mission-count-val" class="cnm-s-fs-20px cnm-u-text-warning"><?php echo (int)($weekStats['plans'] ?? 0); ?></strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-10px-14px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px">
                        <span class="cnm-s-fs-12px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Completed</span>
                        <strong id="completed-sessions-val" class="cnm-s-fs-20px cnm-u-color-emerald"><?php echo (int)($weekStats['completed'] ?? 0); ?> / <?php echo (int)($weekStats['plans'] ?? 0); ?></strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-10px-14px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px">
                        <span class="cnm-s-fs-12px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Completion Rate</span>
                        <strong id="completion-rate-val" class="cnm-s-fs-20px cnm-u-text-info"><?php echo (int)($weekStats['completion_rate'] ?? 0); ?>%</strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-10px-14px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px">
                        <span class="cnm-s-fs-12px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Current Streak</span>
                        <strong id="current-streak-val" class="cnm-s-fs-20px cnm-s-c-purple-bright"><?php echo (int)($streak['current'] ?? 0); ?> Days</strong>
                    </div>
                </div>
            </div>

            <!-- 2. TODAY'S JOURNEY Workflow Tracker -->
            <div class="cnm-sidebar-card">
                <div class="cnm-card-section-title">TODAY'S JOURNEY</div>
                <?php $curStatus = $todayPlan ? ($todayPlan->status ?? 'planned') : null; ?>
                <div id="todays-journey-items" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-s-mt-10px">
                    <div style="display:flex; align-items:center; gap:10px; color:<?php echo $todayPlan ? '#10b981' : '#cbd5e1'; ?>; font-weight:700; font-size:13px;">
                        <span><?php echo $todayPlan ? '✔' : '○'; ?></span> <span>Study Plan Created</span>
                    </div>
                    <div id="journey-step-focus" style="display:flex; align-items:center; gap:10px; font-size:13px; <?php echo ($curStatus==='in_progress') ? 'color:#38bdf8; font-weight:700;' : (($curStatus==='completed') ? 'color:#10b981; font-weight:700;' : 'color:#cbd5e1;'); ?>">
                        <span><?php echo ($curStatus==='completed') ? '✔' : (($curStatus==='in_progress') ? '🟡' : '○'); ?></span>
                        <span><?php echo ($curStatus==='in_progress') ? 'Focus Block In Progress' : (($curStatus==='completed') ? 'Focus Block Completed' : 'Focus Block'); ?></span>
                    </div>
                </div>
            </div>

            <!-- 3. TODAY'S MISSION Card -->
            <?php
            // Daily Goal reads from the persistent goal-cycle state (DB + user meta)
            // NOT from weekStats — weekStats is a weekly aggregate and is date-reset.
            $DAILY_TARGET = $goalState['target'];          // read from user meta (default 3)
            $todayDone    = $goalState['actual'];          // COUNT(DISTINCT entry_uuid)
            $todayStreak  = (int)($streak['current'] ?? 0);
            $cappedDone   = $goalState['done'];            // min(actual, target)
            $progressPct  = (int)round(($cappedDone / $DAILY_TARGET) * 100);
            if ($todayDone === 0) {
                $nextGoalLabel = 'Next Goal';
                $nextGoalText  = 'Complete your first Focus Block today.';
                $nextGoalBg    = 'rgba(16,185,129,0.05)';
                $nextGoalBorder= 'rgba(16,185,129,0.15)';
                $nextGoalColor = '#10b981';
            } elseif ($todayDone === 1) {
                $nextGoalLabel = 'Next Goal';
                $nextGoalText  = 'Complete 2 more Focus Blocks today.';
                $nextGoalBg    = 'rgba(16,185,129,0.05)';
                $nextGoalBorder= 'rgba(16,185,129,0.15)';
                $nextGoalColor = '#10b981';
            } elseif ($todayDone === 2) {
                $nextGoalLabel = 'Next Goal';
                $nextGoalText  = 'Complete 1 more Focus Block to achieve today\'s target.';
                $nextGoalBg    = 'rgba(16,185,129,0.05)';
                $nextGoalBorder= 'rgba(16,185,129,0.15)';
                $nextGoalColor = '#10b981';
            } else {
                $nextGoalLabel = '🎉 Daily Goal Achieved';
                $nextGoalText  = 'Excellent work. Any additional Focus Block today will further strengthen your Readiness Score.';
                $nextGoalBg    = 'rgba(251,191,36,0.06)';
                $nextGoalBorder= 'rgba(251,191,36,0.25)';
                $nextGoalColor = '#fbbf24';
            }
            ?>
            <div class="cnm-sidebar-card cnm-s-bl-3px-solid-status-warning cnm-s-bg-grad-135deg-rgba-251-191-36-0p04-0pct-rg">
                <div class="cnm-card-section-title cnm-u-text-warning cnm-u-flex cnm-u-items-center cnm-s-g-6px">🎯 TODAY'S MISSION</div>

                <!-- Progress bar (capped at 3/3) -->
                <div class="cnm-s-mt-14px">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                        <span class="cnm-s-fs-11px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Focus Blocks Today</span>
                        <strong id="tm-done-label" class="cnm-s-fs-14px cnm-u-text-warning"><?php echo (int) $cappedDone; ?> / <?php echo (int) $DAILY_TARGET; ?></strong>
                    </div>
                    <div class="cnm-s-h-6px cnm-s-bg-rgba-255-255-255-0p06 cnm-s-rad-3px cnm-s-ov-hidden">
                        <div id="tm-progress-bar" style="height:100%; width:<?php echo (int) $progressPct; ?>%; background: linear-gradient(90deg, #fbbf24, #f59e0b); border-radius:3px; transition: width 0.5s ease;"></div>
                    </div>
                </div>

                <!-- Streak -->
                <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-s-mt-14px cnm-s-p-10px-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px">
                    <span class="cnm-s-fs-18px">🔥</span>
                    <div>
                        <div class="cnm-u-text-10 cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Current Streak</div>
                        <div id="tm-streak-val" class="cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-white"><?php echo (int) $todayStreak; ?> Days</div>
                    </div>
                </div>

                <!-- Next Goal / Achievement panel -->
                <div id="tm-goal-panel" style="margin-top:12px; padding:10px 12px; background:<?php echo esc_attr($nextGoalBg); ?>; border:1px solid <?php echo esc_attr($nextGoalBorder); ?>; border-radius:8px;">
                    <div style="font-size:10px; color:<?php echo esc_attr($nextGoalColor); ?>; font-weight:700; text-transform:uppercase; margin-bottom:4px;" id="tm-goal-label"><?php echo esc_html($nextGoalLabel); ?></div>
                    <div id="tm-next-goal" class="cnm-s-fs-12px cnm-u-color-secondary cnm-s-lh-1p5"><?php echo esc_html($nextGoalText); ?></div>
                </div>
            </div>

            <!-- 4. RANK MOMENTUM Card -->
            <?php
            $xpToday       = $todayDone * 75;
            $weekConsistency = (int)($weekStats['completion_rate'] ?? 0);
            $momentum = 'Stable';
            $momentumColor = '#fbbf24';
            $momentumIcon  = '→';
            if ($weekConsistency >= 70) { $momentum = 'Improving'; $momentumColor = '#10b981'; $momentumIcon = '↑'; }
            elseif ($weekConsistency < 40) { $momentum = 'Needs Attention'; $momentumColor = '#f87171'; $momentumIcon = '↓'; }
            $readinessPct = (int)($personalBests['avg_progress'] ?? $weekConsistency);
            ?>
            <div class="cnm-sidebar-card cnm-s-bl-3px-solid-purple-bright cnm-s-bg-grad-135deg-rgba-168-85-247-0p04-0pct-rg">
                <div class="cnm-card-section-title cnm-s-c-purple-bright cnm-u-flex cnm-u-items-center cnm-s-g-6px">🏆 RANK MOMENTUM</div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-s-mt-14px cnm-s-fs-12px">
                    <div onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='rgba(255,255,255,0.02)'" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-8px-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-tr-background-0p2s">
                        <span class="cnm-u-color-muted cnm-u-font-bold">Readiness</span>
                        <strong class="cnm-u-text-info"><?php echo (int) $readinessPct; ?>%</strong>
                    </div>
                    <div onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='rgba(255,255,255,0.02)'" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-8px-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-tr-background-0p2s">
                        <span class="cnm-u-color-muted cnm-u-font-bold">XP Earned Today</span>
                        <strong id="rm-xp-today" class="cnm-s-c-purple-bright">+<?php echo (int) $xpToday; ?> XP</strong>
                    </div>
                    <div onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='rgba(255,255,255,0.02)'" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-p-8px-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-tr-background-0p2s">
                        <span class="cnm-u-color-muted cnm-u-font-bold">Weekly Consistency</span>
                        <strong class="cnm-u-text-warning"><?php echo (int) $weekConsistency; ?>%</strong>
                    </div>
                    <div style="padding:10px 12px; background:rgba(<?php echo $momentum==='Improving' ? '16,185,129' : ($momentum==='Needs Attention' ? '248,113,113' : '251,191,36'); ?>,0.07); border:1px solid rgba(<?php echo $momentum==='Improving' ? '16,185,129' : ($momentum==='Needs Attention' ? '248,113,113' : '251,191,36'); ?>,0.25); border-radius:8px; text-align:center;">
                        <div class="cnm-s-fs-11px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase cnm-u-mb-1">Momentum</div>
                        <div style="font-size:15px; font-weight:800; color:<?php echo esc_attr($momentumColor); ?>;" id="rm-momentum-val"><?php echo esc_html((string) $momentumIcon); ?> <?php echo esc_html($momentum); ?></div>
                    </div>
                </div>
            </div>

            <!-- 5. AI COACH ASSISTANT -->
            <div class="cnm-sidebar-card cnm-s-bl-3px-solid-status-warning cnm-s-bg-rgba-251-191-36-0p03">
                <div class="cnm-card-section-title cnm-u-text-warning cnm-u-flex cnm-u-items-center cnm-s-g-6px">
                    <span>💡</span> TODAY'S COACH
                </div>
                <p id="ai-coach-text" class="cnm-s-fs-13px cnm-s-lh-1p5 cnm-u-color-secondary cnm-u-m-0">
                    "<?php echo esc_html($aiInsight); ?>"
                </p>
            </div>

        </div>

    </div>

    <!-- FULL-WIDTH BOTTOM HISTORY SECTION (Matching Bug Tracker width & IST date format) -->
    <div class="cnm-bottom-history-section">
        <div class="cnm-workspace-card" id="mission-history-card">
            <div class="cnm-card-section-title">STUDY HISTORY (PERMANENT RECORD)</div>
            <div class="cnm-s-maxh-380px cnm-s-ovy-auto cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-10px cnm-s-bg-rgba-0-0-0-0p2">
                <table class="cnm-history-table cnm-u-m-0 cnm-u-w-full">
                    <thead class="cnm-s-pos-sticky cnm-s-top-0 cnm-s-bg-surface-card cnm-s-z-2">
                        <tr>
                            <th>Date</th>
                            <th>Subject</th>
                            <th>Topic</th>
                            <th>Duration</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="past-sessions-body">
                        <?php if (!empty($history)): ?>
                            <?php foreach ($history as $row):
                                $d = $row->data_decoded;
                                $subj = !empty($d['subject']) ? $d['subject'] : (!empty($d['subject_name']) ? $d['subject_name'] : 'General');
                                $topic = !empty($d['topic']) ? $d['topic'] : 'Study Session';
                                $dur = !empty($d['duration']) ? (int)$d['duration'] : (!empty($d['duration_minutes']) ? (int)$d['duration_minutes'] : 45);
                                $statusVal = $row->status ?? 'planned';
                                $statusLbl = ucfirst(str_replace('_', ' ', $statusVal));
                                $statusColor = '#fbbf24';
                                $statusIcon = '🟡';
                                if ($statusVal === 'in_progress') {
                                    $statusColor = '#38bdf8';
                                    $statusIcon = '🔵';
                                } elseif ($statusVal === 'completed') {
                                    $statusColor = '#10b981';
                                    $statusIcon = '🟢';
                                } elseif ($statusVal === 'cancelled') {
                                    $statusColor = '#f87171';
                                    $statusIcon = '🔴';
                                }
                                $dateStr = wp_date('M d, Y', strtotime($row->created_at));
                            ?>
                            <tr data-uuid="<?php echo esc_attr($d['entry_uuid'] ?? ''); ?>" class="cnm-s-tr-background-0p15s-ease">
                                <td class="cnm-u-color-muted cnm-s-fs-12px"><?php echo esc_html($dateStr); ?></td>
                                <td><strong class="cnm-s-c-white"><?php echo esc_html($subj); ?></strong></td>
                                <td class="cnm-u-color-secondary"><?php echo esc_html($topic); ?></td>
                                <td class="cnm-u-text-warning cnm-u-font-bold"><?php echo (int)$dur; ?> Mins</td>
                                <td><span style="background:rgba(255,255,255,0.03); color:<?php echo esc_attr($statusColor); ?>; border:1px solid <?php echo esc_attr($statusColor); ?>; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:800;"><?php echo esc_html((string) $statusIcon); ?> <?php echo esc_html($statusLbl); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr id="no-sessions-row">
                                <td colspan="5" class="cnm-u-color-muted cnm-s-fs-13px cnm-u-text-center cnm-s-p-24px">No study sessions yet. Create your first plan above to get started.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// Server-rendered initial goal state — the JS live-updater must anchor to this
// value, never to a DOM-parsed string, to avoid drift across multiple events.
const CNM_GOAL_INIT_DONE   = <?php echo (int) $goalState['actual']; ?>;
const CNM_GOAL_TARGET      = <?php echo (int) $goalState['target']; ?>;
// sessionIncrements tracks completions during the CURRENT page session only.
let cnmSessionIncrements   = 0;

document.addEventListener('DOMContentLoaded', () => {
    // Helper: rebuild Mission History showing only latest status per entry_uuid
    function deduplicateHistoryTable() {
        const tbody = document.getElementById('past-sessions-body');
        if (!tbody) return;
        const rows = Array.from(tbody.querySelectorAll('tr[data-uuid]'));
        const seen = {};
        // Status priority: completed > in_progress > planned (higher = wins)
        const priority = { completed: 3, in_progress: 2, planned: 1 };
        rows.forEach(row => {
            const uuid = row.getAttribute('data-uuid');
            if (!uuid) return;
            if (!seen[uuid] || (priority[row.getAttribute('data-status')] || 0) > (priority[seen[uuid].getAttribute('data-status')] || 0)) {
                if (seen[uuid]) seen[uuid].remove();
                seen[uuid] = row;
            } else {
                row.remove();
            }
        });
    }

    // ─── Behavioural daily-target helper ────────────────────────────────────
    // DAILY_TARGET and CNM_GOAL_INIT_DONE are injected by PHP above the
    // DOMContentLoaded block so they are available before this closure runs.

    function getMissionGoalState(done) {
        const target  = CNM_GOAL_TARGET;   // read from PHP, not hardcoded
        const capped  = Math.min(done, target);
        const pct     = Math.round((capped / target) * 100);
        let label, text, accentColor, bgColor, borderColor;

        if (done === 0) {
            label = 'Next Goal';
            text  = 'Complete your first Focus Block today.';
        } else if (done === 1) {
            label = 'Next Goal';
            text  = 'Complete 2 more Focus Blocks today.';
        } else if (done === 2) {
            label = 'Next Goal';
            text  = "Complete 1 more Focus Block to achieve today's target.";
        } else {
            label = '\uD83C\uDF89 Daily Goal Achieved';
            text  = 'Excellent work. Any additional Focus Block today will further strengthen your Readiness Score.';
        }

        const achieved = done >= target;
        accentColor  = achieved ? '#fbbf24' : '#10b981';
        bgColor      = achieved ? 'rgba(251,191,36,0.06)'  : 'rgba(16,185,129,0.05)';
        borderColor  = achieved ? 'rgba(251,191,36,0.25)'  : 'rgba(16,185,129,0.15)';

        return { capped, pct, label, text, accentColor, bgColor, borderColor };
    }

    function applyMissionGoalState(done) {
        const s = getMissionGoalState(done);
        const doneLabel   = document.getElementById('tm-done-label');
        const progressBar = document.getElementById('tm-progress-bar');
        const goalPanel   = document.getElementById('tm-goal-panel');
        const goalLabel   = document.getElementById('tm-goal-label');
        const nextGoalEl  = document.getElementById('tm-next-goal');

        if (doneLabel)   doneLabel.textContent = `${s.capped} / ${DAILY_TARGET}`;
        if (progressBar) progressBar.style.width = `${s.pct}%`;
        if (goalPanel) {
            goalPanel.style.background   = s.bgColor;
            goalPanel.style.borderColor  = s.borderColor;
        }
        if (goalLabel) {
            goalLabel.textContent = s.label;
            goalLabel.style.color = s.accentColor;
        }
        if (nextGoalEl)  nextGoalEl.textContent = s.text;
    }
    // ─────────────────────────────────────────────────────────────────────────

    // 1. Listen for Mission Planned Event
    document.addEventListener('cnm:mission:planned', (e) => {
        const journeyFocus = document.getElementById('journey-step-focus');
        if (journeyFocus) {
            journeyFocus.style.color = '#cbd5e1';
            journeyFocus.style.fontWeight = 'normal';
            journeyFocus.innerHTML = '<span>○</span> <span>Focus Block</span>';
        }
    });

    // 2. Listen for Focus Block Start Event
    document.addEventListener('cnm:focus-block:start', (e) => {
        const savedStatus = document.getElementById('saved-plan-status');
        if (savedStatus) {
            savedStatus.textContent = 'In Progress';
            savedStatus.style.background = 'rgba(56,189,248,0.2)';
            savedStatus.style.color = '#38bdf8';
            savedStatus.style.borderColor = 'rgba(56,189,248,0.4)';
        }

        const journeyFocus = document.getElementById('journey-step-focus');
        if (journeyFocus) {
            journeyFocus.style.color = '#38bdf8';
            journeyFocus.style.fontWeight = '700';
            journeyFocus.innerHTML = '<span>🟡</span> <span>Focus Block In Progress</span>';
        }

        // Update Mission History row status to In Progress (live)
        const pastTbody = document.getElementById('past-sessions-body');
        if (pastTbody && pastTbody.firstElementChild) {
            const firstRow = pastTbody.firstElementChild;
            firstRow.setAttribute('data-status', 'in_progress');
            const badge = firstRow.querySelector('span');
            if (badge) {
                badge.textContent = '🔵 In Progress';
                badge.style.color = '#38bdf8';
                badge.style.borderColor = '#38bdf8';
            }
        }
    });

    // 3. Listen for Focus Block Completion Event
    document.addEventListener('cnm:focus-block:completed', (e) => {
        const savedStatus = document.getElementById('saved-plan-status');
        if (savedStatus) {
            savedStatus.textContent = 'Completed';
            savedStatus.style.background = 'rgba(16,185,129,0.2)';
            savedStatus.style.color = '#10b981';
            savedStatus.style.borderColor = 'rgba(16,185,129,0.4)';
        }

        const journeyFocus = document.getElementById('journey-step-focus');
        if (journeyFocus) {
            journeyFocus.style.color = '#10b981';
            journeyFocus.style.fontWeight = '700';
            journeyFocus.innerHTML = '<span>✔</span> <span>Focus Block Completed</span>';
        }

        // Update Mission History: mark first row completed, then deduplicate
        const pastTbody = document.getElementById('past-sessions-body');
        if (pastTbody && pastTbody.firstElementChild) {
            const firstRow = pastTbody.firstElementChild;
            firstRow.setAttribute('data-status', 'completed');
            const badge = firstRow.querySelector('span');
            if (badge) {
                badge.textContent = '🟢 Completed';
                badge.style.color = '#10b981';
                badge.style.borderColor = '#10b981';
            }
        }
        deduplicateHistoryTable();

        // Update THIS WEEK stats
        const completedEl = document.getElementById('completed-sessions-val');
        const rateEl = document.getElementById('completion-rate-val');
        const plansEl = document.getElementById('mission-count-val');
        let plans = 1, curCompleted = 1;
        if (completedEl && plansEl) {
            plans = parseInt(plansEl.textContent || '1') || 1;
            curCompleted = parseInt(completedEl.textContent.split('/')[0] || '0') + 1;
            completedEl.textContent = `${curCompleted} / ${plans}`;
            if (rateEl) rateEl.textContent = `${Math.round((curCompleted / plans) * 100)}%`;
        }

        // Update TODAY'S MISSION card live.
        // IMPORTANT: anchor to CNM_GOAL_INIT_DONE (server-rendered) + session increments.
        // Never parse the DOM label — that value is already capped and will drift
        // if the student completes more than target blocks in one session.
        cnmSessionIncrements++;
        applyMissionGoalState(CNM_GOAL_INIT_DONE + cnmSessionIncrements);

        // Update RANK MOMENTUM XP live
        const xpEl = document.getElementById('rm-xp-today');
        if (xpEl) {
            const prevXp = parseInt((xpEl.textContent || '0').replace(/[^0-9]/g, '')) || 0;
            xpEl.textContent = `+${prevXp + 75} XP`;
        }

        // Update Rank Momentum label
        const momentumEl = document.getElementById('rm-momentum-val');
        if (momentumEl && plans > 0) {
            const rate = Math.round((curCompleted / plans) * 100);
            if (rate >= 70) { momentumEl.textContent = '↑ Improving'; momentumEl.style.color = '#10b981'; }
            else if (rate < 40) { momentumEl.textContent = '↓ Needs Attention'; momentumEl.style.color = '#f87171'; }
            else { momentumEl.textContent = '→ Stable'; momentumEl.style.color = '#fbbf24'; }
        }
    });
});
</script>
