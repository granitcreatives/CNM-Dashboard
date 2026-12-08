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
        $widgetRead = function_exists('cnm_app')
            ? cnm_app(\CNM\Dashboard\Services\RewireRiseWidgetReadService::class)
            : new \CNM\Dashboard\Services\RewireRiseWidgetReadService();
        return $widgetRead->resolveDailyGoal($studentId);
    }
endif;

$goalState = cnm_resolve_daily_goal( $studentId );
?>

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
            <div class="cnm-workspace-card cnm-border-t-warning" id="create-plan-form">
                <div class="cnm-card-section-title cnm-u-text-warning">
                    <span>🚀</span> WHAT WILL YOU STUDY TODAY?
                </div>

                <!-- Form Controls -->
                <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-4">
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

                <div class="cnm-form-group cnm-mt-3">
                    <label class="cnm-form-label">What topic will you study?</label>
                    <input type="text" class="cnm-text-input" id="mission-topic-input" placeholder="e.g. Electrostatics PYQs 1–15, or Thermodynamics Ch. 4">
                    <span id="topic-error-msg" class="cnm-fs-xs cnm-text-error cnm-u-hidden cnm-u-mt-1">⚠️ Please write your topic before saving.</span>
                </div>

                <!-- Chips: Mood & Challenge -->
                <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-4 cnm-mt-3">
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

                <div class="cnm-bg-subtle cnm-border cnm-radius-md cnm-p-5 cnm-u-mb-5">
                    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-4 cnm-mb-3">
                        <div>
                            <span class="cnm-fs-xs cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Subject</span>
                            <div id="saved-plan-subj" class="cnm-fs-xl cnm-fw-extrabold cnm-text-white"><?php echo esc_html($pSubj); ?></div>
                        </div>
                        <div>
                            <span class="cnm-fs-xs cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Duration</span>
                            <div id="saved-plan-dur" class="cnm-fs-xl cnm-fw-extrabold cnm-u-text-warning"><?php echo (int)$pDur; ?> Minutes</div>
                        </div>
                    </div>
                    <div>
                        <span class="cnm-fs-xs cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Topic</span>
                        <div id="saved-plan-topic" class="cnm-fs-body cnm-u-font-bold cnm-u-color-secondary"><?php echo esc_html($pTopic); ?></div>
                    </div>
                    <div class="cnm-u-mt-3 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-t cnm-pt-3">
                        <span class="cnm-fs-sm cnm-u-color-muted">Status</span>
                        <span id="saved-plan-status" class="cnm-bg-gold-soft cnm-u-text-warning cnm-border cnm-pad-badge cnm-radius-pill cnm-fs-xs cnm-fw-extrabold"><?php echo esc_html($pStatus); ?></span>
                    </div>
                </div>

                <!-- COACH ADVICE CARD -->
                <div id="today-coach-note-card" class="cnm-bg-gold-tint cnm-border cnm-radius-md cnm-p-4 cnm-u-mb-5">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-2 cnm-u-mb-3">
                        <span class="cnm-fs-md cnm-fw-extrabold cnm-u-text-warning cnm-u-flex cnm-u-items-center cnm-gap-2">
                            <span>💡</span> COACH'S ADVICE
                        </span>
                    </div>
                    
                    <div class="cnm-u-flex cnm-u-gap-5 cnm-fs-sm cnm-u-color-muted cnm-u-mb-3">
                        <div>How you're feeling: <strong id="note-feeling-val" class="cnm-text-white"><?php echo esc_html($pMood); ?></strong></div>
                        <div>Today's challenge: <strong id="note-challenge-val" class="cnm-u-text-warning"><?php echo esc_html($pChallenge); ?></strong></div>
                    </div>

                    <div class="cnm-border-t cnm-pt-3">
                        <p id="note-text-val" class="cnm-fs-base cnm-leading-normal cnm-text-bright cnm-u-font-semi cnm-u-m-0">
                            "<?php echo esc_html($coachAdviceNote); ?>"
                        </p>
                        <span class="cnm-fs-xs cnm-u-color-muted cnm-mt-2 cnm-u-block">Small actions today build tomorrow's confidence.</span>
                    </div>
                </div>

                <div class="cnm-bg-info-tint cnm-border-info cnm-radius-md cnm-p-3 cnm-u-mb-5">
                    <div class="cnm-fs-xs cnm-u-text-info cnm-u-font-bold cnm-uppercase">WHAT'S NEXT</div>
                    <p class="cnm-fs-md cnm-u-color-secondary cnm-mt-1">
                        Your plan is saved. Now start your <strong>Focus Block</strong> and begin studying.
                    </p>
                </div>

                <div>
                    <button class="cnm-btn-primary-action cnm-bg-card cnm-text-gold-ink cnm-u-w-full" id="start-focus-block-btn">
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
                <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-mt-2">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-input cnm-bg-subtle cnm-border cnm-radius-ctrl">
                        <span class="cnm-fs-sm cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Study Plans</span>
                        <strong id="mission-count-val" class="cnm-fs-2xl cnm-u-text-warning"><?php echo (int)($weekStats['plans'] ?? 0); ?></strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-input cnm-bg-subtle cnm-border cnm-radius-ctrl">
                        <span class="cnm-fs-sm cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Completed</span>
                        <strong id="completed-sessions-val" class="cnm-fs-2xl cnm-u-color-emerald"><?php echo (int)($weekStats['completed'] ?? 0); ?> / <?php echo (int)($weekStats['plans'] ?? 0); ?></strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-input cnm-bg-subtle cnm-border cnm-radius-ctrl">
                        <span class="cnm-fs-sm cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Completion Rate</span>
                        <strong id="completion-rate-val" class="cnm-fs-2xl cnm-u-text-info"><?php echo (int)($weekStats['completion_rate'] ?? 0); ?>%</strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-input cnm-bg-subtle cnm-border cnm-radius-ctrl">
                        <span class="cnm-fs-sm cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Current Streak</span>
                        <strong id="current-streak-val" class="cnm-fs-2xl cnm-text-purple"><?php echo (int)($streak['current'] ?? 0); ?> Days</strong>
                    </div>
                </div>
            </div>

            <!-- 2. TODAY'S JOURNEY Workflow Tracker -->
            <div class="cnm-sidebar-card">
                <div class="cnm-card-section-title">TODAY'S JOURNEY</div>
                <?php $curStatus = $todayPlan ? ($todayPlan->status ?? 'planned') : null; ?>
                <div id="todays-journey-items" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-mt-2">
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
            <div class="cnm-sidebar-card cnm-border-l-warning cnm-bg-hero-gradient">
                <div class="cnm-card-section-title cnm-u-text-warning cnm-u-flex cnm-u-items-center cnm-gap-2">🎯 TODAY'S MISSION</div>

                <!-- Progress bar (capped at 3/3) -->
                <div class="cnm-mt-3">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                        <span class="cnm-fs-xs cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Focus Blocks Today</span>
                        <strong id="tm-done-label" class="cnm-fs-base cnm-u-text-warning"><?php echo (int) $cappedDone; ?> / <?php echo (int) $DAILY_TARGET; ?></strong>
                    </div>
                    <div class="cnm-h-bar-sm cnm-bg-subtle cnm-radius-xs cnm-overflow-hidden">
                        <div id="tm-progress-bar" style="height:100%; width:<?php echo (int) $progressPct; ?>%; background: linear-gradient(90deg, #fbbf24, #f59e0b); border-radius:3px; transition: width 0.5s ease;"></div>
                    </div>
                </div>

                <!-- Streak -->
                <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-mt-3 cnm-pad-input cnm-bg-subtle cnm-border cnm-radius-ctrl">
                    <span class="cnm-fs-xl">🔥</span>
                    <div>
                        <div class="cnm-u-text-10 cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Current Streak</div>
                        <div id="tm-streak-val" class="cnm-fs-lg cnm-fw-extrabold cnm-text-white"><?php echo (int) $todayStreak; ?> Days</div>
                    </div>
                </div>

                <!-- Next Goal / Achievement panel -->
                <div id="tm-goal-panel" style="margin-top:12px; padding:10px 12px; background:<?php echo esc_attr($nextGoalBg); ?>; border:1px solid <?php echo esc_attr($nextGoalBorder); ?>; border-radius:8px;">
                    <div style="font-size:10px; color:<?php echo esc_attr($nextGoalColor); ?>; font-weight:700; text-transform:uppercase; margin-bottom:4px;" id="tm-goal-label"><?php echo esc_html($nextGoalLabel); ?></div>
                    <div id="tm-next-goal" class="cnm-fs-sm cnm-u-color-secondary cnm-leading-normal"><?php echo esc_html($nextGoalText); ?></div>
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
            <div class="cnm-sidebar-card cnm-border-l-purple cnm-bg-hero-gradient">
                <div class="cnm-card-section-title cnm-text-purple cnm-u-flex cnm-u-items-center cnm-gap-2">🏆 RANK MOMENTUM</div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-mt-3 cnm-fs-sm">
                    <div onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='rgba(255,255,255,0.02)'" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-btn-sm cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-transition-colors">
                        <span class="cnm-u-color-muted cnm-u-font-bold">Readiness</span>
                        <strong class="cnm-u-text-info"><?php echo (int) $readinessPct; ?>%</strong>
                    </div>
                    <div onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='rgba(255,255,255,0.02)'" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-btn-sm cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-transition-colors">
                        <span class="cnm-u-color-muted cnm-u-font-bold">XP Earned Today</span>
                        <strong id="rm-xp-today" class="cnm-text-purple">+<?php echo (int) $xpToday; ?> XP</strong>
                    </div>
                    <div onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='rgba(255,255,255,0.02)'" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-btn-sm cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-transition-colors">
                        <span class="cnm-u-color-muted cnm-u-font-bold">Weekly Consistency</span>
                        <strong class="cnm-u-text-warning"><?php echo (int) $weekConsistency; ?>%</strong>
                    </div>
                    <div style="padding:10px 12px; background:rgba(<?php echo $momentum==='Improving' ? '16,185,129' : ($momentum==='Needs Attention' ? '248,113,113' : '251,191,36'); ?>,0.07); border:1px solid rgba(<?php echo $momentum==='Improving' ? '16,185,129' : ($momentum==='Needs Attention' ? '248,113,113' : '251,191,36'); ?>,0.25); border-radius:8px; text-align:center;">
                        <div class="cnm-fs-xs cnm-u-color-muted cnm-u-font-bold cnm-uppercase cnm-u-mb-1">Momentum</div>
                        <div style="font-size:15px; font-weight:800; color:<?php echo esc_attr($momentumColor); ?>;" id="rm-momentum-val"><?php echo esc_html((string) $momentumIcon); ?> <?php echo esc_html($momentum); ?></div>
                    </div>
                </div>
            </div>

            <!-- 5. AI COACH ASSISTANT -->
            <div class="cnm-sidebar-card cnm-border-l-warning cnm-bg-gold-tint">
                <div class="cnm-card-section-title cnm-u-text-warning cnm-u-flex cnm-u-items-center cnm-gap-2">
                    <span>💡</span> TODAY'S COACH
                </div>
                <p id="ai-coach-text" class="cnm-fs-md cnm-leading-normal cnm-u-color-secondary cnm-u-m-0">
                    "<?php echo esc_html($aiInsight); ?>"
                </p>
            </div>

        </div>

    </div>

    <!-- FULL-WIDTH BOTTOM HISTORY SECTION (Matching Bug Tracker width & IST date format) -->
    <div class="cnm-bottom-history-section">
        <div class="cnm-workspace-card" id="mission-history-card">
            <div class="cnm-card-section-title">STUDY HISTORY (PERMANENT RECORD)</div>
            <div class="cnm-max-h-md cnm-overflow-y-auto cnm-border cnm-radius-md cnm-bg-inset">
                <table class="cnm-history-table cnm-u-m-0 cnm-u-w-full">
                    <thead class="cnm-sticky cnm-top-0 cnm-bg-card cnm-z-1">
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
                            <tr data-uuid="<?php echo esc_attr($d['entry_uuid'] ?? ''); ?>" class="cnm-transition-colors">
                                <td class="cnm-u-color-muted cnm-fs-sm"><?php echo esc_html($dateStr); ?></td>
                                <td><strong class="cnm-text-white"><?php echo esc_html($subj); ?></strong></td>
                                <td class="cnm-u-color-secondary"><?php echo esc_html($topic); ?></td>
                                <td class="cnm-u-text-warning cnm-u-font-bold"><?php echo (int)$dur; ?> Mins</td>
                                <td><span style="background:rgba(255,255,255,0.03); color:<?php echo esc_attr($statusColor); ?>; border:1px solid <?php echo esc_attr($statusColor); ?>; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:800;"><?php echo esc_html((string) $statusIcon); ?> <?php echo esc_html($statusLbl); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr id="no-sessions-row">
                                <td colspan="5" class="cnm-u-color-muted cnm-fs-md cnm-u-text-center cnm-p-6">No study sessions yet. Create your first plan above to get started.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
$legacyMissionLaunchBoot = [
    'goalDone'   => (int) ($goalState['actual'] ?? 0),
    'goalTarget' => (int) ($goalState['target'] ?? 3),
];
?>
<script id="cnmLegacyMissionLaunchBoot" type="application/json"><?php echo wp_json_encode($legacyMissionLaunchBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
