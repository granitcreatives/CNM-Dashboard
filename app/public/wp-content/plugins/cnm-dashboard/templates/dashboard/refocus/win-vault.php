<?php
/**
 * Component: WIN VAULT™ — Simplified Canonical Production Evidence System
 *
 * "Your permanent evidence layer."
 *
 * Authoritative Storage: wp_cnm_win_vault (Single Source of Truth)
 * Zero legacy dependency.
 *
 * Variables:
 * - $dto: DashboardDTO
 */

$studentId   = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::resolveStudentId($dto->studentId ?? 0);
$studentNameRaw = (string) ($dto->userName ?? 'Student Member');
$targetExamRaw  = (string) ($dto->targetExam ?? 'JEE Advanced 2026');

// Authoritative DB summary and history (no truncation limit)
$summaryData = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getWinVaultSummary($studentId);
$historyWins = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getWinVaultHistory($studentId, 1000, 0);

$totalWins  = (int)($summaryData['total_wins'] ?? count($historyWins));
$totalXp    = (int)($summaryData['total_xp'] ?? array_sum(array_column($historyWins, 'xp_earned')));
$monthWins  = (int)($summaryData['wins_this_month'] ?? 0);
$todayWinsCount = (int)($summaryData['wins_today'] ?? 0);
$streakDays = (int)($summaryData['streak_days'] ?? 0);

$todayStr   = function_exists('wp_date') ? wp_date('Y-m-d') : date('Y-m-d');
$restNonce  = wp_create_nonce('wp_rest');
$restBaseUrl = esc_url_raw(rest_url('cnm-dashboard/v1/'));

// Prepare normalized history wins payload
$normalizedWins = [];
foreach ($historyWins as $hw) {
    $meta = is_string($hw['metadata_json'] ?? null) ? (json_decode($hw['metadata_json'], true) ?: []) : ($hw['metadata_json'] ?? []);
    $createdAt = $hw['created_at'] ?? 'now';
    $normalizedWins[] = [
        'id'                 => (int)$hw['win_id'],
        'title'              => $hw['title'] ?? 'Achievement Unlocked',
        'description'        => $hw['description'] ?? '',
        'subject'            => $meta['subject'] ?? ($hw['category'] ?? ''),
        'chapter'            => $meta['chapter'] ?? '',
        'category'           => strtoupper($hw['category'] ?? 'EXECUTION'),
        'win_type'           => $hw['win_type'] ?? 'standard',
        'date'               => date('Y-m-d', strtotime($createdAt)),
        'created_at'         => $createdAt,
        'auto'               => true,
        'xp'                 => (int)($hw['xp_earned'] ?? 50),
        'source_tool'        => $hw['source_tool'] ?? 'general',
        'source_event'       => $hw['source_event'] ?? 'action_completed',
        'reference_id'       => $hw['event_key'] ?? '',
        'metric_value'       => $hw['metric_value'] ?? null,
        'pinned'             => false,
    ];
}

$jsPayload = wp_json_encode([
    'studentId'   => $studentId,
    'totalWins'   => $totalWins,
    'totalXp'     => $totalXp,
    'monthWins'   => $monthWins,
    'todayWins'   => $todayWinsCount,
    'streakDays'  => $streakDays,
    'todayStr'    => $todayStr,
    'restBaseUrl' => $restBaseUrl,
    'restNonce'   => $restNonce,
    'wins'        => $normalizedWins,
    'badges'      => $summaryData['badges'] ?? [],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>

<div class="cnm-wv-canonical-wrapper" id="cnmWinVaultCanonicalWrapper">

    <!-- Toast Notification Overlay -->
    <div class="cnm-wv-toast-notification" id="wvToastNotification" style="display:none;"></div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 1. HERO IDENTITY HEADER                                 -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-hero-header">
        <div class="cnm-wv-hero-left">
            <div class="cnm-wv-hero-icon-badge">🏆</div>
            <div>
                <div class="cnm-wv-hero-tag">CNM SYSTEM LABS · PERMANENT EVIDENCE ENGINE</div>
                <h1 class="cnm-wv-hero-title">WIN VAULT™</h1>
                <p class="cnm-wv-hero-subtitle">Your permanent chronological record of verified student progress.</p>
            </div>
        </div>
        <div class="cnm-wv-hero-right">
            <div class="cnm-wv-student-pill">
                <span class="cnm-wv-student-avatar"><?php echo esc_html(strtoupper(substr($studentNameRaw, 0, 1))); ?></span>
                <div>
                    <div class="cnm-wv-student-name"><?php echo esc_html($studentNameRaw); ?></div>
                    <div class="cnm-wv-student-exam"><?php echo esc_html($targetExamRaw); ?></div>
                </div>
            </div>
            <a class="cnm-wv-add-personal-btn" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>" style="display:inline-flex;align-items:center;text-decoration:none;">Open Progress &amp; Wins &rarr;</a>
            <button class="cnm-wv-add-personal-btn" id="wvOpenPersonalModalBtn">+ Add Personal Win</button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 2. THREE KEY METRIC CARDS (DATA-DERIVED)                 -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-stats-grid">
        <div class="cnm-wv-stat-card">
            <div class="cnm-wv-stat-top">
                <span class="cnm-wv-stat-val" id="wvMetricTotalWins"><?php echo number_format($totalWins); ?></span>
                <span class="cnm-wv-stat-badge cnm-wv-badge-gold" id="wvMetricTotalXp">+<?php echo number_format($totalXp); ?> XP</span>
            </div>
            <div class="cnm-wv-stat-label">VERIFIED WINS</div>
            <div class="cnm-wv-stat-sub">Permanent historical evidence</div>
        </div>

        <div class="cnm-wv-stat-card">
            <div class="cnm-wv-stat-top">
                <span class="cnm-wv-stat-val" id="wvMetricMonthWins"><?php echo number_format($monthWins); ?></span>
                <span class="cnm-wv-stat-badge cnm-wv-badge-emerald">↑ Progress</span>
            </div>
            <div class="cnm-wv-stat-label">THIS MONTH</div>
            <div class="cnm-wv-stat-sub">Current active calendar month</div>
        </div>

        <div class="cnm-wv-stat-card">
            <div class="cnm-wv-stat-top">
                <span class="cnm-wv-stat-val" id="wvMetricStreakDays"><?php echo $streakDays > 0 ? "{$streakDays} Days" : '0 Days'; ?></span>
                <span class="cnm-wv-stat-badge cnm-wv-badge-fire">🔥 Active</span>
            </div>
            <div class="cnm-wv-stat-label">CURRENT STREAK</div>
            <div class="cnm-wv-stat-sub">Consecutive study days</div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 3. TODAY'S WINS (COMPACT DAILY FEED)                    -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-card">
        <div class="cnm-wv-card-header-row">
            <div class="cnm-wv-card-title-group">
                <span class="cnm-wv-card-icon">⚡</span>
                <h3 class="cnm-wv-card-title">TODAY'S WINS</h3>
            </div>
            <span class="cnm-wv-today-date-tag"><?php echo date('F j, Y', strtotime($todayStr)); ?></span>
        </div>
        <div id="wvTodayWinsFeed">
            <!-- Dynamically rendered by JS engine -->
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 4. SIMPLIFIED FILTERS (EXACTLY 6 TABS) + SEARCH BAR     -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-controls-row">
        <div class="cnm-wv-filter-tabs">
            <button class="cnm-wv-tab active" data-filter="all">All</button>
            <button class="cnm-wv-tab" data-filter="today">Today</button>
            <button class="cnm-wv-tab" data-filter="week">This Week</button>
            <button class="cnm-wv-tab" data-filter="month">This Month</button>
            <span class="cnm-wv-tab-divider"></span>
            <button class="cnm-wv-tab" data-filter="auto">Auto</button>
            <button class="cnm-wv-tab" data-filter="personal">Personal</button>
        </div>
        <div class="cnm-wv-search-box">
            <span class="cnm-wv-search-icon">🔍</span>
            <input type="text" id="wvSearchInput" class="cnm-wv-search-field" placeholder="Search title, description, subject, tool, date…" />
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 5. RECENT WINS TIMELINE (INITIAL 2 CARDS DISPLAY)       -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-card" id="wvRecentWinsSectionCard">
        <div class="cnm-wv-card-header-row">
            <div class="cnm-wv-card-title-group">
                <span class="cnm-wv-card-icon">📜</span>
                <h3 class="cnm-wv-card-title">RECENT WINS</h3>
            </div>
            <span class="cnm-wv-counter-pill" id="wvTimelineCounterPill">Displaying 2 of <?php echo number_format($totalWins); ?> Wins</span>
        </div>

        <!-- ERROR / RETRY STATE CONTAINER (Hidden by default) -->
        <div class="cnm-wv-error-container" id="wvErrorContainer" style="display:none;">
            <div class="cnm-wv-error-icon">⚠️</div>
            <div class="cnm-wv-error-title">Win Vault couldn't load your data.</div>
            <div class="cnm-wv-error-desc">There was a network or server communication error.</div>
            <button class="cnm-wv-retry-btn" id="wvRetryFetchBtn">🔄 Retry Request</button>
        </div>

        <!-- TIMELINE CONTAINER -->
        <div class="cnm-wv-timeline-wrapper" id="wvTimelineWrapper">
            <div class="cnm-wv-timeline-list" id="wvTimelineList">
                <!-- Dynamically populated by JS engine -->
            </div>
        </div>

        <!-- EXPAND / VIEW ALL BUTTON -->
        <div class="cnm-wv-expand-action-bar">
            <button type="button" class="cnm-wv-expand-btn" id="wvViewAllToggleBtn">
                <span id="wvViewAllBtnText">↓ View All <?php echo number_format($totalWins); ?> Wins</span>
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 6. MY BIGGEST WINS (MILESTONES & PINNED)                -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-card">
        <div class="cnm-wv-card-header-row">
            <div class="cnm-wv-card-title-group">
                <span class="cnm-wv-card-icon">🏆</span>
                <h3 class="cnm-wv-card-title">MY BIGGEST WINS</h3>
            </div>
            <span class="cnm-wv-section-subtitle">Key Milestones & Pinned Proof</span>
        </div>
        <div id="wvBiggestWinsContainer">
            <!-- Dynamically populated by JS engine -->
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 7. VERIFIED BADGES COLLECTION                           -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-card">
        <div class="cnm-wv-card-header-row">
            <div class="cnm-wv-card-title-group">
                <span class="cnm-wv-card-icon">🎖</span>
                <h3 class="cnm-wv-card-title">VERIFIED BADGES COLLECTION</h3>
            </div>
            <span class="cnm-wv-section-subtitle">Click any badge to view progress</span>
        </div>
        <div class="cnm-wv-badges-grid" id="wvBadgesGrid">
            <!-- Rendered dynamically with student-friendly metadata -->
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 8. NEXT STEP PLANNER FOOTER                             -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-next-footer">
        <div class="cnm-wv-next-text">
            <span class="cnm-wv-next-title">Evidence Recorded.</span>
            <span class="cnm-wv-next-desc">Translate today's achievements into tomorrow's momentum.</span>
        </div>
        <button type="button" class="cnm-wv-next-btn" id="wvPlanTomorrowCtaBtn">
            Plan Tomorrow's Sessions →
        </button>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- MODALS (PERSONAL WIN MODAL & BADGE DETAIL POPOVER)                 -->
<!-- ═══════════════════════════════════════════════════════════════════ -->

<!-- 1. Add Personal Win Modal Overlay -->
<div class="cnm-wv-modal-overlay" id="wvAddPersonalWinModal" style="display:none;">
    <div class="cnm-wv-modal-card">
        <div class="cnm-wv-modal-header">
            <div class="cnm-wv-modal-title">✍️ Add Personal Achievement Win</div>
            <button class="cnm-wv-modal-close-btn" id="wvClosePersonalModalBtn">&times;</button>
        </div>
        <div class="cnm-wv-modal-body">
            <div class="cnm-wv-form-group">
                <label class="cnm-wv-form-label" for="wvModalInputTitle">Achievement Title <span class="cnm-wv-req">*</span></label>
                <input type="text" id="wvModalInputTitle" class="cnm-wv-input" placeholder="e.g. Solved 20 Thermodynamics PYQs independently" maxlength="140" />
            </div>
            <div class="cnm-wv-form-row">
                <div class="cnm-wv-form-group">
                    <label class="cnm-wv-form-label" for="wvModalInputCategory">Category <span class="cnm-wv-req">*</span></label>
                    <select id="wvModalInputCategory" class="cnm-wv-input">
                        <option value="PERSONAL">Personal Achievement</option>
                        <option value="EXECUTION">Daily Execution</option>
                        <option value="FOCUS">Focus & Deep Work</option>
                        <option value="ACCURACY">Accuracy Gain</option>
                        <option value="RESILIENCE">Resilience & Recovery</option>
                        <option value="READINESS">Exam Readiness</option>
                        <option value="KNOWLEDGE">Knowledge Reframe</option>
                    </select>
                </div>
                <div class="cnm-wv-form-group">
                    <label class="cnm-wv-form-label" for="wvModalInputSubject">Subject</label>
                    <select id="wvModalInputSubject" class="cnm-wv-input">
                        <option value="">— Select Subject —</option>
                        <option value="Physics">Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="Mathematics">Mathematics</option>
                        <option value="Biology">Biology</option>
                        <option value="General">General</option>
                    </select>
                </div>
            </div>
            <div class="cnm-wv-form-row">
                <div class="cnm-wv-form-group">
                    <label class="cnm-wv-form-label" for="wvModalInputDate">Achievement Date</label>
                    <input type="date" id="wvModalInputDate" class="cnm-wv-input" value="<?php echo esc_attr($todayStr); ?>" />
                </div>
                <div class="cnm-wv-form-group">
                    <label class="cnm-wv-form-label" for="wvModalInputMetric">Metric / Value</label>
                    <input type="text" id="wvModalInputMetric" class="cnm-wv-input" placeholder="e.g. 90 mins, 85% score" />
                </div>
            </div>
            <div class="cnm-wv-form-group">
                <label class="cnm-wv-form-label" for="wvModalInputDesc">Description & Evidence Details</label>
                <textarea id="wvModalInputDesc" class="cnm-wv-input cnm-wv-textarea" rows="2" placeholder="Provide background context or proof of achievement…"></textarea>
            </div>
            <div class="cnm-wv-modal-error" id="wvModalErrorMsg" style="display:none;"></div>
        </div>
        <div class="cnm-wv-modal-footer">
            <button type="button" class="cnm-wv-save-btn" id="wvModalSaveBtn">Save Win Entry</button>
            <button type="button" class="cnm-wv-cancel-btn" id="wvModalCancelBtn">Cancel</button>
        </div>
    </div>
</div>

<!-- 2. Simplified Badge Detail Modal Popover -->
<div class="cnm-wv-modal-overlay" id="wvBadgeDetailModal" style="display:none;">
    <div class="cnm-wv-modal-card cnm-wv-badge-modal-card">
        <div class="cnm-wv-modal-header">
            <div class="cnm-wv-modal-title" id="wvBadgeModalTitle">🎖 Badge Progress</div>
            <button class="cnm-wv-modal-close-btn" id="wvCloseBadgeModalBtn">&times;</button>
        </div>
        <div class="cnm-wv-modal-body" id="wvBadgeModalBody">
            <!-- Dynamically populated on badge click -->
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- CANONICAL WIN VAULT STYLES                                         -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<style>
.cnm-wv-canonical-wrapper {
    max-width: 1450px;
    margin: 0 auto;
    padding: 24px 20px 48px 20px;
    display: flex;
    flex-direction: column;
    gap: 24px;
    color: #f8fafc;
    font-family: Inter, system-ui, -apple-system, sans-serif;
    box-sizing: border-box;
    position: relative;
}

/* Toast Notification */
.cnm-wv-toast-notification {
    position: fixed; top: 24px; right: 24px; z-index: 9999;
    padding: 14px 20px; border-radius: 10px; font-size: 13px; font-weight: 800;
    background: rgba(16, 185, 129, 0.95); color: #000;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4); backdrop-filter: blur(12px);
    border: 1px solid rgba(16, 185, 129, 0.5); transition: all 0.3s ease;
}

/* 1. Hero Header */
.cnm-wv-hero-header {
    display: flex; justify-content: space-between; align-items: center;
    flex-wrap: wrap; gap: 20px; background: rgba(13, 13, 13, 0.85);
    border: 1px solid rgba(255, 255, 255, 0.09); border-radius: 16px;
    padding: 24px 28px; backdrop-filter: blur(16px);
}
.cnm-wv-hero-left { display: flex; align-items: center; gap: 18px; }
.cnm-wv-hero-icon-badge {
    width: 52px; height: 52px; border-radius: 14px;
    background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35);
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; flex-shrink: 0;
}
.cnm-wv-hero-tag { font-size: 10px; font-weight: 800; color: #f59e0b; letter-spacing: 1.2px; text-transform: uppercase; margin-bottom: 4px; }
.cnm-wv-hero-title { font-size: 26px; font-weight: 900; margin: 0; color: #ffffff; letter-spacing: -0.5px; }
.cnm-wv-hero-subtitle { font-size: 13px; color: #94a3b8; margin: 4px 0 0 0; }
.cnm-wv-hero-right { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }

.cnm-wv-student-pill {
    display: flex; align-items: center; gap: 10px; padding: 6px 14px 6px 8px;
    background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 12px;
}
.cnm-wv-student-avatar {
    width: 32px; height: 32px; border-radius: 50%;
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: #000; font-weight: 900; font-size: 14px;
    display: flex; align-items: center; justify-content: center;
}
.cnm-wv-student-name { font-size: 13px; font-weight: 800; color: #fff; }
.cnm-wv-student-exam { font-size: 11px; color: #38bdf8; font-weight: 600; }

.cnm-wv-add-personal-btn {
    height: 40px; padding: 0 18px; border-radius: 10px;
    background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.4);
    color: #f59e0b; font-size: 13px; font-weight: 800; cursor: pointer; transition: all 0.2s ease;
}
.cnm-wv-add-personal-btn:hover { background: rgba(245, 158, 11, 0.22); transform: translateY(-1px); }

/* 2. Stats Grid */
.cnm-wv-stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
.cnm-wv-stat-card {
    background: rgba(13, 13, 13, 0.85); border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px; padding: 20px 24px; backdrop-filter: blur(12px);
    display: flex; flex-direction: column; gap: 4px; transition: border-color 0.2s;
}
.cnm-wv-stat-card:hover { border-color: rgba(245, 158, 11, 0.3); }
.cnm-wv-stat-top { display: flex; align-items: baseline; justify-content: space-between; }
.cnm-wv-stat-val { font-size: 34px; font-weight: 900; color: #ffffff; line-height: 1.1; letter-spacing: -0.5px; }
.cnm-wv-stat-badge { font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 6px; letter-spacing: 0.3px; }
.cnm-wv-badge-gold { background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); }
.cnm-wv-badge-emerald { background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); }
.cnm-wv-badge-fire { background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3); }
.cnm-wv-stat-label { font-size: 11px; font-weight: 800; text-transform: uppercase; color: #94a3b8; letter-spacing: 0.8px; margin-top: 4px; }
.cnm-wv-stat-sub { font-size: 12px; color: #64748b; }

/* General Cards */
.cnm-wv-card {
    background: rgba(13, 13, 13, 0.85); border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px; padding: 22px 26px; backdrop-filter: blur(12px);
}
.cnm-wv-card-header-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 12px; }
.cnm-wv-card-title-group { display: flex; align-items: center; gap: 10px; }
.cnm-wv-card-icon { font-size: 20px; }
.cnm-wv-card-title { font-size: 15px; font-weight: 800; color: #ffffff; letter-spacing: 0.5px; margin: 0; }
.cnm-wv-today-date-tag { font-size: 12px; color: #94a3b8; font-weight: 600; background: rgba(255,255,255,0.04); padding: 4px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.06); }
.cnm-wv-section-subtitle { font-size: 12px; color: #64748b; font-weight: 600; }
.cnm-wv-counter-pill { font-size: 12px; color: #f59e0b; font-weight: 700; background: rgba(245,158,11,0.1); padding: 4px 12px; border-radius: 8px; border: 1px solid rgba(245,158,11,0.25); }

/* Today's Feed */
.cnm-wv-today-feed-list { display: flex; flex-direction: column; gap: 10px; }
.cnm-wv-today-row {
    display: flex; align-items: center; justify-content: space-between; gap: 14px;
    padding: 12px 16px; background: rgba(16, 185, 129, 0.04); border: 1px solid rgba(16, 185, 129, 0.2);
    border-radius: 10px;
}
.cnm-wv-today-left { display: flex; align-items: center; gap: 12px; }
.cnm-wv-today-check { color: #10b981; font-weight: 900; font-size: 15px; }
.cnm-wv-today-time { font-size: 11px; font-weight: 700; color: #64748b; width: 65px; flex-shrink: 0; }
.cnm-wv-today-text { font-size: 13px; font-weight: 700; color: #ffffff; }

/* Empty state */
.cnm-wv-empty-feed { text-align: center; padding: 24px 16px; }
.cnm-wv-empty-feed-icon { font-size: 32px; margin-bottom: 8px; }
.cnm-wv-empty-feed-title { font-size: 14px; font-weight: 700; color: #94a3b8; margin-bottom: 2px; }
.cnm-wv-empty-feed-sub { font-size: 12px; color: #64748b; }

/* Error & Retry State */
.cnm-wv-error-container { text-align: center; padding: 32px 20px; background: rgba(239, 68, 68, 0.05); border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 12px; margin-bottom: 16px; }
.cnm-wv-error-icon { font-size: 32px; margin-bottom: 8px; }
.cnm-wv-error-title { font-size: 15px; font-weight: 800; color: #f87171; margin-bottom: 4px; }
.cnm-wv-error-desc { font-size: 12.5px; color: #94a3b8; margin-bottom: 16px; }
.cnm-wv-retry-btn { height: 36px; padding: 0 18px; border-radius: 8px; border: 1px solid rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.15); color: #f87171; font-weight: 800; font-size: 12.5px; cursor: pointer; }

/* 4. Controls Row */
.cnm-wv-controls-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.cnm-wv-filter-tabs { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.cnm-wv-tab {
    height: 32px; padding: 0 14px; border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.08); background: rgba(255, 255, 255, 0.03);
    color: #94a3b8; font-size: 12px; font-weight: 600; cursor: pointer; transition: all 0.2s; white-space: nowrap;
}
.cnm-wv-tab.active, .cnm-wv-tab:hover { background: rgba(245, 158, 11, 0.12); border-color: rgba(245, 158, 11, 0.4); color: #f59e0b; }
.cnm-wv-tab-divider { width: 1px; height: 20px; background: rgba(255, 255, 255, 0.1); margin: 0 2px; flex-shrink: 0; }

.cnm-wv-search-box { position: relative; width: 320px; max-width: 100%; }
.cnm-wv-search-icon { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 13px; color: #64748b; }
.cnm-wv-search-field {
    width: 100%; height: 36px; border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.1); background: rgba(0, 0, 0, 0.35);
    color: #fff; font-size: 12.5px; padding: 0 12px 0 34px; outline: none;
    font-family: inherit; box-sizing: border-box;
}
.cnm-wv-search-field:focus { border-color: #f59e0b; }

/* 5. Timeline Wrapper & Cards */
.cnm-wv-timeline-wrapper { position: relative; transition: all 0.3s ease; }
.cnm-wv-timeline-list { display: flex; flex-direction: column; gap: 12px; }

/* Expandable Viewport */
.cnm-wv-timeline-wrapper.expanded { max-height: 650px; overflow-y: auto; padding-right: 6px; }
.cnm-wv-timeline-wrapper.expanded::-webkit-scrollbar { width: 6px; }
.cnm-wv-timeline-wrapper.expanded::-webkit-scrollbar-track { background: rgba(0, 0, 0, 0.2); border-radius: 4px; }
.cnm-wv-timeline-wrapper.expanded::-webkit-scrollbar-thumb { background: rgba(245, 158, 11, 0.4); border-radius: 4px; }

/* Achievement Cards (3 Levels) */
.cnm-wv-win-card-item {
    display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;
    padding: 16px 20px; border-radius: 12px; background: rgba(18, 18, 18, 0.85);
    border: 1px solid rgba(255, 255, 255, 0.08); backdrop-filter: blur(8px);
    transition: all 0.2s ease;
}
.cnm-wv-win-card-item:hover { transform: translateX(2px); }

.cnm-wv-level-1 { border: 1px solid rgba(255, 255, 255, 0.08); }
.cnm-wv-level-1:hover { border-color: rgba(255, 255, 255, 0.2); }
.cnm-wv-level-2 { border: 1px solid rgba(16, 185, 129, 0.3); background: linear-gradient(135deg, rgba(16, 185, 129, 0.03) 0%, rgba(18, 18, 18, 0.9) 100%); }
.cnm-wv-level-2:hover { border-color: rgba(16, 185, 129, 0.5); }
.cnm-wv-level-3 { border: 1px solid rgba(245, 158, 11, 0.45); background: linear-gradient(135deg, rgba(245, 158, 11, 0.06) 0%, rgba(18, 18, 18, 0.9) 100%); box-shadow: 0 4px 20px rgba(245, 158, 11, 0.08); }
.cnm-wv-level-3:hover { border-color: rgba(245, 158, 11, 0.7); }

.cnm-wv-card-left { display: flex; align-items: flex-start; gap: 14px; flex: 1; min-width: 0; }
.cnm-wv-card-icon-box {
    width: 40px; height: 40px; border-radius: 10px;
    background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.1);
    display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;
}
.cnm-wv-level-3 .cnm-wv-card-icon-box { background: rgba(245, 158, 11, 0.12); border-color: rgba(245, 158, 11, 0.4); }

.cnm-wv-card-content { flex: 1; min-width: 0; }
.cnm-wv-card-top-line { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 3px; }
.cnm-wv-cat-tag { font-size: 9px; font-weight: 800; letter-spacing: 0.8px; text-transform: uppercase; padding: 2px 7px; border-radius: 4px; }
.cnm-wv-cat-focus { background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3); }
.cnm-wv-cat-accuracy { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
.cnm-wv-cat-identity { background: rgba(168, 85, 247, 0.15); color: #c084fc; border: 1px solid rgba(168, 85, 247, 0.3); }
.cnm-wv-cat-milestone { background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); }

.cnm-wv-item-title { font-size: 14px; font-weight: 800; color: #ffffff; margin-bottom: 3px; line-height: 1.3; }
.cnm-wv-item-desc { font-size: 12.5px; color: #94a3b8; margin-bottom: 6px; line-height: 1.4; }
.cnm-wv-item-meta { font-size: 11px; color: #64748b; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cnm-wv-meta-dot { color: #475569; }
.cnm-wv-tool-tag { color: #f59e0b; font-weight: 700; }

.cnm-wv-card-right { display: flex; flex-direction: column; align-items: flex-end; justify-content: space-between; height: 100%; gap: 8px; flex-shrink: 0; }
.cnm-wv-xp-tag { font-size: 12px; font-weight: 900; color: #f59e0b; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.25); padding: 3px 9px; border-radius: 6px; }
.cnm-wv-metric-tag { font-size: 11px; font-weight: 700; color: #10b981; }

.cnm-wv-action-btn-group { display: flex; align-items: center; gap: 4px; }
.cnm-wv-pin-btn { background: none; border: none; color: #64748b; font-size: 14px; cursor: pointer; padding: 4px; border-radius: 4px; }
.cnm-wv-pin-btn.pinned { color: #f59e0b; }
.cnm-wv-pin-btn:hover { background: rgba(255,255,255,0.06); }

/* Expand Action Bar */
.cnm-wv-expand-action-bar { text-align: center; margin-top: 16px; }
.cnm-wv-expand-btn {
    height: 42px; width: 100%; max-width: 380px; border-radius: 10px;
    border: 1px solid rgba(245, 158, 11, 0.35); background: rgba(245, 158, 11, 0.08);
    color: #f59e0b; font-size: 13px; font-weight: 800; cursor: pointer; transition: all 0.2s ease;
}
.cnm-wv-expand-btn:hover { background: rgba(245, 158, 11, 0.18); transform: translateY(-1px); }

/* 6. Biggest Wins Container */
.cnm-wv-biggest-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; }
.cnm-wv-biggest-card-item {
    display: flex; align-items: center; gap: 14px; padding: 16px 18px;
    background: rgba(245, 158, 11, 0.04); border: 1px solid rgba(245, 158, 11, 0.25);
    border-radius: 12px; backdrop-filter: blur(8px);
}
.cnm-wv-biggest-icon { font-size: 26px; flex-shrink: 0; }
.cnm-wv-biggest-body { flex: 1; min-width: 0; }
.cnm-wv-biggest-title { font-size: 13.5px; font-weight: 800; color: #fff; margin-bottom: 2px; }
.cnm-wv-biggest-meta { font-size: 11px; color: #94a3b8; }

/* 7. Badges Grid */
.cnm-wv-badges-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
.cnm-wv-badge-card-item {
    background: rgba(0, 0, 0, 0.3); border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 12px; padding: 16px; text-align: center; opacity: 0.6; transition: all 0.2s; cursor: pointer;
}
.cnm-wv-badge-card-item:hover { transform: translateY(-2px); border-color: rgba(245,158,11,0.3); }
.cnm-wv-badge-card-item.unlocked { opacity: 1; border-color: rgba(245, 158, 11, 0.4); background: linear-gradient(135deg, rgba(245, 158, 11, 0.08) 0%, rgba(13, 13, 13, 0.9) 100%); }
.cnm-wv-badge-card-icon { font-size: 28px; margin-bottom: 6px; }
.cnm-wv-badge-card-name { font-size: 12px; font-weight: 800; color: #fff; margin-bottom: 2px; }
.cnm-wv-badge-card-level { font-size: 10px; font-weight: 700; color: #f59e0b; margin-bottom: 4px; }
.cnm-wv-badge-card-desc { font-size: 11px; color: #94a3b8; margin-bottom: 6px; line-height: 1.3; }
.cnm-wv-badge-card-progress { font-size: 10px; color: #64748b; font-weight: 600; }

/* 8. Next Step Footer */
.cnm-wv-next-footer {
    display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;
    background: rgba(255, 255, 255, 0.02); border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px; padding: 18px 24px;
}
.cnm-wv-next-text { display: flex; flex-direction: column; gap: 2px; }
.cnm-wv-next-title { font-size: 14px; font-weight: 800; color: #fff; }
.cnm-wv-next-desc { font-size: 12.5px; color: #94a3b8; }
.cnm-wv-next-btn {
    display: inline-flex; align-items: center; gap: 8px;
    font-size: 13px; font-weight: 800; color: #f59e0b; text-decoration: none;
    padding: 10px 18px; border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 8px;
    background: rgba(245, 158, 11, 0.08); transition: all 0.2s ease; cursor: pointer;
}
.cnm-wv-next-btn:hover { background: rgba(245, 158, 11, 0.18); transform: translateX(2px); }

/* Modals Overlay */
.cnm-wv-modal-overlay {
    position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9990;
    background: rgba(0, 0, 0, 0.75); backdrop-filter: blur(8px);
    display: flex; align-items: center; justify-content: center; padding: 20px;
}
.cnm-wv-modal-card {
    background: rgba(18, 18, 18, 0.95); border: 1px solid rgba(245, 158, 11, 0.35);
    border-radius: 16px; width: 100%; max-width: 580px; padding: 24px;
    box-shadow: 0 16px 48px rgba(0, 0, 0, 0.6); display: flex; flex-direction: column; gap: 16px;
}
.cnm-wv-badge-modal-card { max-width: 500px; }
.cnm-wv-modal-header { display: flex; justify-content: space-between; align-items: center; }
.cnm-wv-modal-title { font-size: 16px; font-weight: 900; color: #fff; }
.cnm-wv-modal-close-btn { background: none; border: none; color: #94a3b8; font-size: 24px; cursor: pointer; line-height: 1; }
.cnm-wv-modal-close-btn:hover { color: #fff; }
.cnm-wv-modal-body { display: flex; flex-direction: column; gap: 14px; }
.cnm-wv-form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.cnm-wv-form-group { display: flex; flex-direction: column; gap: 6px; }
.cnm-wv-form-label { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #94a3b8; letter-spacing: 0.5px; }
.cnm-wv-req { color: #ef4444; }
.cnm-wv-input {
    height: 42px; border-radius: 8px; border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(0, 0, 0, 0.4); color: #fff; font-size: 13px; padding: 0 14px; outline: none; font-family: inherit;
}
.cnm-wv-textarea { height: auto; padding: 10px 14px; resize: vertical; }
.cnm-wv-input:focus { border-color: #f59e0b; }
.cnm-wv-modal-footer { display: flex; align-items: center; justify-content: flex-end; gap: 12px; margin-top: 8px; }
.cnm-wv-save-btn { height: 38px; padding: 0 20px; border-radius: 8px; border: none; background: #f59e0b; color: #000; font-weight: 800; font-size: 13px; cursor: pointer; }
.cnm-wv-cancel-btn { height: 38px; padding: 0 16px; border-radius: 8px; border: 1px solid rgba(255, 255, 255, 0.12); background: rgba(255, 255, 255, 0.05); color: #94a3b8; font-size: 13px; cursor: pointer; }
.cnm-wv-modal-error { font-size: 12px; font-weight: 700; color: #ef4444; background: rgba(239, 68, 68, 0.1); padding: 8px 12px; border-radius: 6px; }

/* Student-Friendly Badge Modal Popover Content */
.cnm-wv-badge-popover-content { display: flex; flex-direction: column; gap: 14px; }
.cnm-wv-badge-popover-header { display: flex; align-items: center; gap: 14px; }
.cnm-wv-badge-popover-icon { font-size: 44px; }
.cnm-wv-badge-popover-name { font-size: 18px; font-weight: 900; color: #fff; }
.cnm-wv-badge-popover-level { font-size: 12px; font-weight: 800; color: #f59e0b; margin-top: 2px; }
.cnm-wv-badge-popover-grid { display: flex; flex-direction: column; gap: 10px; margin-top: 6px; }
.cnm-wv-badge-popover-card { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 12px 16px; }
.cnm-wv-badge-popover-label { font-size: 11px; font-weight: 800; color: #f59e0b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 3px; }
.cnm-wv-badge-popover-val { font-size: 13px; font-weight: 600; color: #e2e8f0; line-height: 1.4; }

@media (max-width: 900px) {
    .cnm-wv-stats-grid { grid-template-columns: 1fr; }
    .cnm-wv-hero-header { flex-direction: column; align-items: flex-start; }
    .cnm-wv-controls-row { flex-direction: column; align-items: stretch; }
    .cnm-wv-search-box { width: 100%; }
    .cnm-wv-form-row { grid-template-columns: 1fr; }
}
</style>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- CANONICAL WIN VAULT JAVASCRIPT ENGINE                              -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<script>
(function() {
    'use strict';

    if (window.__cnmWinVaultCanonicalInitialized) {
        return;
    }
    window.__cnmWinVaultCanonicalInitialized = true;

    const PAYLOAD = <?php echo $jsPayload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex-escaped JSON ?>;
    let winsList   = PAYLOAD.wins || [];
    let badgesList = PAYLOAD.badges || [];
    let isExpanded = false;
    let activeFilter = 'all';
    let searchQuery = '';

    // Generate deterministic UUID for personal wins
    function genUUID() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
            const r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
    }

    let activePersonalUuid = genUUID();

    // Toast feedback function
    function showToast(msg, isError = false) {
        const toast = document.getElementById('wvToastNotification');
        if (!toast) return;
        toast.textContent = msg;
        toast.style.background = isError ? 'rgba(239, 68, 68, 0.95)' : 'rgba(16, 185, 129, 0.95)';
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3000);
    }

    // Icon map
    function getIconForTool(tool, cat) {
        const m = {
            'focus_block': '⏱',
            'daily_missions': '🎯',
            'identity_audit': '🧠',
            'rise_card': '📝',
            'panic_detector': '🛡',
            'brain_dump': '📖',
            'exam_readiness': '⚡',
            'fear_deconstructor': '🏹',
            'bug_tracker': '🐞',
            'power_zone': '⚡',
            'reset_engine': '🔄',
            'emergency_mode': '🚨',
            'personal': '✍️'
        };
        if (m[tool]) return m[tool];
        if (cat === 'FOCUS') return '⏱';
        if (cat === 'IDENTITY') return '🧠';
        if (cat === 'ACCURACY') return '🎯';
        if (cat === 'RESILIENCE') return '🛡';
        if (cat === 'EXAM EXECUTION') return '📝';
        if (cat === 'KNOWLEDGE') return '📖';
        return '🏆';
    }

    // Determine visual hierarchy level (1, 2, or 3)
    function getHierarchyLevel(w) {
        const cat = (w.category || '').toUpperCase();
        const tool = (w.source_tool || '').toLowerCase();
        const winType = (w.win_type || '').toLowerCase();

        if (winType === 'milestone' || cat === 'MILESTONE' || (w.xp >= 60) || w.pinned) {
            return 3;
        }
        if (['bug_tracker', 'identity_audit', 'fear_deconstructor', 'exam_readiness'].includes(tool) || ['ACCURACY', 'RESILIENCE', 'IDENTITY', 'READINESS'].includes(cat)) {
            return 2;
        }
        return 1;
    }

    function formatDateLabel(dateStr) {
        if (!dateStr) return '';
        if (dateStr === PAYLOAD.todayStr) return 'Today';
        const d = new Date(dateStr + 'T00:00:00');
        return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function formatTimeLabel(dateTimeStr) {
        if (!dateTimeStr) return '';
        const d = new Date(dateTimeStr);
        if (isNaN(d.getTime())) return '';
        return d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit', hour12: true });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Render Today's Wins Daily Feed
    function renderTodayWinsFeed() {
        const container = document.getElementById('wvTodayWinsFeed');
        if (!container) return;

        const todayItems = winsList.filter(w => (w.date === PAYLOAD.todayStr));
        if (todayItems.length === 0) {
            container.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">🌱</div>
                    <div class="cnm-wv-empty-feed-title">Your first win is waiting.</div>
                    <div class="cnm-wv-empty-feed-sub">Your completed actions today will appear here.</div>
                </div>
            `;
            return;
        }

        container.innerHTML = `<div class="cnm-wv-today-feed-list">${todayItems.map(w => {
            const timeStr = formatTimeLabel(w.created_at) || 'Today';
            return `
                <div class="cnm-wv-today-row">
                    <div class="cnm-wv-today-left">
                        <span class="cnm-wv-today-check">✓</span>
                        <span class="cnm-wv-today-time">${timeStr}</span>
                        <span class="cnm-wv-today-text">${escapeHtml(w.title)}</span>
                    </div>
                    ${w.xp > 0 ? `<span class="cnm-wv-xp-tag">+${w.xp} XP</span>` : ''}
                </div>
            `;
        }).join('')}</div>`;
    }

    // Filter wins array against active filter and search query (EXACTLY 6 FILTERS)
    function getFilteredWins() {
        return winsList.filter(w => {
            // Filter tab check
            if (activeFilter === 'today' && w.date !== PAYLOAD.todayStr) return false;
            if (activeFilter === 'week') {
                const wDate = new Date((w.date || '') + 'T00:00:00');
                const now   = new Date();
                const diff  = (now - wDate) / 86400000;
                if (diff > 7) return false;
            }
            if (activeFilter === 'month') {
                const curMonth = PAYLOAD.todayStr.substring(0, 7);
                if (!(w.date || '').startsWith(curMonth)) return false;
            }
            if (activeFilter === 'auto' && !w.auto) return false;
            if (activeFilter === 'personal' && w.source_tool !== 'personal') return false;

            // Search query check across ALL fields
            if (searchQuery) {
                const q = searchQuery.toLowerCase();
                const hay = [
                    w.title, w.description, w.subject, w.chapter,
                    w.category, w.source_tool, w.source_event, w.date,
                    w.metric_value, w.win_type, w.badge_id
                ].join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }

            return true;
        });
    }

    // Render Timeline List (CRITICAL: 2 cards initially vs all cards when expanded)
    function renderRecentWinsTimeline() {
        const listEl = document.getElementById('wvTimelineList');
        const pillEl = document.getElementById('wvTimelineCounterPill');
        const btnTextEl = document.getElementById('wvViewAllBtnText');
        const wrapperEl = document.getElementById('wvTimelineWrapper');
        if (!listEl) return;

        if (winsList.length === 0) {
            if (pillEl) pillEl.textContent = 'Displaying 0 Wins';
            listEl.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">🌱</div>
                    <div class="cnm-wv-empty-feed-title">Your first win is waiting.</div>
                    <div class="cnm-wv-empty-feed-sub">Complete a study session or add a personal achievement to start your record.</div>
                </div>
            `;
            return;
        }

        const filtered = getFilteredWins();
        const totalFiltered = filtered.length;

        // Determine visible slice
        const visibleWins = isExpanded ? filtered : filtered.slice(0, 2);

        if (pillEl) {
            pillEl.textContent = `Displaying ${visibleWins.length} of ${totalFiltered} Wins`;
        }

        if (btnTextEl) {
            btnTextEl.textContent = isExpanded
                ? `↑ Show Less (Viewing All ${totalFiltered} Wins)`
                : `↓ View All ${totalFiltered} Wins`;
        }

        if (wrapperEl) {
            if (isExpanded) {
                wrapperEl.classList.add('expanded');
            } else {
                wrapperEl.classList.remove('expanded');
            }
        }

        if (visibleWins.length === 0) {
            const isSearch = searchQuery.length > 0;
            listEl.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">📭</div>
                    <div class="cnm-wv-empty-feed-title">${isSearch ? 'No matching wins found.' : 'No wins found here yet.'}</div>
                    <div class="cnm-wv-empty-feed-sub">${isSearch ? 'Try clearing your search query.' : 'Try selecting a different filter tab.'}</div>
                </div>
            `;
            return;
        }

        listEl.innerHTML = visibleWins.map(w => {
            const level = getHierarchyLevel(w);
            const icon = getIconForTool(w.source_tool, w.category);
            const dateLabel = formatDateLabel(w.date);
            const timeLabel = formatTimeLabel(w.created_at);
            const dateDisplay = timeLabel ? `${dateLabel} · ${timeLabel}` : dateLabel;
            const catClass = w.category === 'FOCUS' ? 'cnm-wv-cat-focus' : (
                w.category === 'ACCURACY' ? 'cnm-wv-cat-accuracy' : (
                    w.category === 'IDENTITY' ? 'cnm-wv-cat-identity' : 'cnm-wv-cat-milestone'
                )
            );

            return `
                <div class="cnm-wv-win-card-item cnm-wv-level-${level}" data-id="${w.id}">
                    <div class="cnm-wv-card-left">
                        <div class="cnm-wv-card-icon-box">${icon}</div>
                        <div class="cnm-wv-card-content">
                            <div class="cnm-wv-card-top-line">
                                <span class="cnm-wv-cat-tag ${catClass}">${escapeHtml(w.category)}</span>
                                ${level === 3 ? '<span class="cnm-wv-cat-tag cnm-wv-cat-milestone">MAJOR MILESTONE</span>' : ''}
                            </div>
                            <div class="cnm-wv-item-title">${escapeHtml(w.title)}</div>
                            ${w.description ? `<div class="cnm-wv-item-desc">${escapeHtml(w.description)}</div>` : ''}
                            <div class="cnm-wv-item-meta">
                                <span>${dateDisplay}</span>
                                <span class="cnm-wv-meta-dot">•</span>
                                <span class="cnm-wv-tool-tag">${escapeHtml(w.source_tool || 'CNM Tool')}</span>
                                ${w.subject ? `<span class="cnm-wv-meta-dot">•</span><span>${escapeHtml(w.subject)}</span>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="cnm-wv-card-right">
                        ${w.xp > 0 ? `<span class="cnm-wv-xp-tag">+${w.xp} XP</span>` : ''}
                        ${w.metric_value ? `<span class="cnm-wv-metric-tag">${escapeHtml(w.metric_value)}</span>` : ''}
                        <div class="cnm-wv-action-btn-group">
                            <button class="cnm-wv-pin-btn ${w.pinned ? 'pinned' : ''}" data-id="${w.id}" title="${w.pinned ? 'Unpin' : 'Pin Win'}">
                                ${w.pinned ? '📌' : '📍'}
                            </button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        // Wire pin buttons
        listEl.querySelectorAll('.cnm-wv-pin-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                const id = Number(this.dataset.id);
                togglePinWin(id);
            });
        });
    }

    // Render "My Biggest Wins" Grid (Milestones & Pinned)
    function renderBiggestWins() {
        const container = document.getElementById('wvBiggestWinsContainer');
        if (!container) return;

        const milestones = winsList.filter(w => w.pinned || getHierarchyLevel(w) === 3).slice(0, 6);

        if (milestones.length === 0) {
            container.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">📌</div>
                    <div class="cnm-wv-empty-feed-title">Your major milestones will appear here as your evidence grows.</div>
                    <div class="cnm-wv-empty-feed-sub">Pin any historical win to keep it featured here permanently.</div>
                </div>
            `;
            return;
        }

        container.innerHTML = `<div class="cnm-wv-biggest-grid">${milestones.map(m => `
            <div class="cnm-wv-biggest-card-item">
                <div class="cnm-wv-biggest-icon">${getIconForTool(m.source_tool, m.category)}</div>
                <div class="cnm-wv-biggest-body">
                    <div class="cnm-wv-biggest-title">${escapeHtml(m.title)}</div>
                    <div class="cnm-wv-biggest-meta">${m.subject ? escapeHtml(m.subject) + ' · ' : ''}${formatDateLabel(m.date)} ${m.xp > 0 ? `· <span style="color:#f59e0b;font-weight:700;">+${m.xp} XP</span>` : ''}</div>
                </div>
            </div>
        `).join('')}</div>`;
    }

    // Render Badges Grid with Simplified Student Language Popover Listeners
    function renderBadgesGrid() {
        const grid = document.getElementById('wvBadgesGrid');
        if (!grid) return;

        if (!Array.isArray(badgesList) || badgesList.length === 0) {
            grid.innerHTML = '<div class="cnm-wv-empty-feed"><div class="cnm-wv-empty-feed-sub">Collecting badge progress…</div></div>';
            return;
        }

        grid.innerHTML = badgesList.map(b => `
            <div class="cnm-wv-badge-card-item ${b.unlocked ? 'unlocked' : ''}" data-id="${b.id}">
                <div class="cnm-wv-badge-card-icon">${escapeHtml(b.icon)}</div>
                <div class="cnm-wv-badge-card-name">${escapeHtml(b.name)}</div>
                <div class="cnm-wv-badge-card-level">Level ${b.level || 1} ${b.unlocked ? '✓' : ''}</div>
                <div class="cnm-wv-badge-card-desc">${escapeHtml(b.description || '')}</div>
                <div class="cnm-wv-badge-card-progress">${escapeHtml(b.progress_text)}</div>
            </div>
        `).join('');

        // Wire badge popover modal click
        grid.querySelectorAll('.cnm-wv-badge-card-item').forEach(card => {
            card.addEventListener('click', function() {
                const bId = this.dataset.id;
                const badge = badgesList.find(b => b.id === bId);
                if (badge) openBadgeDetailModal(badge);
            });
        });
    }

    // Open Simplified Badge Detail Modal Popover (NO TECHNICAL DATA EXPOSED)
    function openBadgeDetailModal(b) {
        const modal = document.getElementById('wvBadgeDetailModal');
        const title = document.getElementById('wvBadgeModalTitle');
        const body  = document.getElementById('wvBadgeModalBody');
        if (!modal || !body) return;

        if (title) title.textContent = `${b.icon} ${b.name}`;

        body.innerHTML = `
            <div class="cnm-wv-badge-popover-content">
                <div class="cnm-wv-badge-popover-header">
                    <div class="cnm-wv-badge-popover-icon">${escapeHtml(b.icon)}</div>
                    <div>
                        <div class="cnm-wv-badge-popover-name">${escapeHtml(b.name)}</div>
                        <div class="cnm-wv-badge-popover-level">Level ${b.level} ${b.unlocked ? '· Unlocked' : '· In Progress'}</div>
                    </div>
                </div>
                <div class="cnm-wv-badge-popover-grid">
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">What it means</div>
                        <div class="cnm-wv-badge-popover-val">${escapeHtml(b.description || 'Complete activities to level up this badge.')}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Your progress</div>
                        <div class="cnm-wv-badge-popover-val">${escapeHtml(b.progress_text)}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Current level</div>
                        <div class="cnm-wv-badge-popover-val">Level ${b.level}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Next level</div>
                        <div class="cnm-wv-badge-popover-val" style="color:#f59e0b;">${escapeHtml(b.next_requirement || 'Max level achieved!')}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Based on</div>
                        <div class="cnm-wv-badge-popover-val">${escapeHtml(b.evidence_summary || 'Your completed study wins.')}</div>
                    </div>
                </div>
            </div>
        `;

        modal.style.display = 'flex';
    }

    // Toggle Pin state
    function togglePinWin(id) {
        const item = winsList.find(w => w.id === id);
        if (item) {
            item.pinned = !item.pinned;
            renderRecentWinsTimeline();
            renderBiggestWins();
        }
    }

    // Sync from REST API with Error & Skeleton Loading Handlers
    async function syncCanonicalWinVaultFromRest() {
        const errorContainer = document.getElementById('wvErrorContainer');

        try {
            if (errorContainer) errorContainer.style.display = 'none';

            // 1. Fetch Summary
            const sumUrl = PAYLOAD.restBaseUrl + 'dashboard/win-vault/summary';
            const sumRes = await fetch(sumUrl, {
                method: 'GET',
                headers: { 'X-WP-Nonce': PAYLOAD.restNonce },
                credentials: 'same-origin'
            });
            if (!sumRes.ok) throw new Error('Summary HTTP error ' + sumRes.status);
            const sumData = await sumRes.json();
            const summary = sumData?.summary || {};

            // Update Header Stats
            const totalEl  = document.getElementById('wvMetricTotalWins');
            const xpEl     = document.getElementById('wvMetricTotalXp');
            const monthEl  = document.getElementById('wvMetricMonthWins');
            const streakEl = document.getElementById('wvMetricStreakDays');

            if (totalEl && summary.total_wins !== undefined)  totalEl.textContent = summary.total_wins.toLocaleString();
            if (xpEl && summary.total_xp !== undefined)        xpEl.textContent = '+' + summary.total_xp.toLocaleString() + ' XP';
            if (monthEl && summary.wins_this_month !== undefined) monthEl.textContent = summary.wins_this_month.toLocaleString();
            if (streakEl && summary.streak_days !== undefined) streakEl.textContent = summary.streak_days > 0 ? `${summary.streak_days} Days` : '0 Days';

            if (Array.isArray(summary.badges)) {
                badgesList = summary.badges;
                renderBadgesGrid();
            }

            // 2. Fetch History
            const histUrl = PAYLOAD.restBaseUrl + 'dashboard/win-vault/history?limit=1000';
            const histRes = await fetch(histUrl, {
                method: 'GET',
                headers: { 'X-WP-Nonce': PAYLOAD.restNonce },
                credentials: 'same-origin'
            });
            if (!histRes.ok) throw new Error('History HTTP error ' + histRes.status);
            const histData = await histRes.json();
            const items = histData?.items || histData?.wins || [];

            if (Array.isArray(items)) {
                const pinnedSet = new Set(winsList.filter(w => w.pinned).map(w => w.id));
                winsList = items.map(hw => {
                    const meta = is_string(hw.metadata_json) ? (JSON.parse(hw.metadata_json || '{}')) : (hw.metadata_json || {});
                    const cAt  = hw.created_at || 'now';
                    return {
                        id: Number(hw.win_id || hw.id),
                        title: hw.title || 'Achievement Unlocked',
                        description: hw.description || '',
                        subject: meta.subject || hw.category || '',
                        chapter: meta.chapter || '',
                        category: (hw.category || 'EXECUTION').toUpperCase(),
                        win_type: hw.win_type || 'standard',
                        date: cAt ? cAt.substring(0, 10) : PAYLOAD.todayStr,
                        created_at: cAt,
                        auto: true,
                        xp: parseInt(hw.xp_earned || 50, 10),
                        source_tool: hw.source_tool || 'general',
                        source_event: hw.source_event || 'action_completed',
                        reference_id: hw.event_key || '',
                        metric_value: hw.metric_value || null,
                        pinned: pinnedSet.has(Number(hw.win_id))
                    };
                });

                renderTodayWinsFeed();
                renderRecentWinsTimeline();
                renderBiggestWins();
            }

        } catch(err) {
            console.error('[CANONICAL WIN VAULT] REST sync error:', err);
            if (errorContainer) errorContainer.style.display = 'block';
        }
    }

    // Wire Event Handlers
    function initHandlers() {
        // Retry Button
        document.getElementById('wvRetryFetchBtn')?.addEventListener('click', () => {
            syncCanonicalWinVaultFromRest();
        });

        // View All / Show Less Toggle
        document.getElementById('wvViewAllToggleBtn')?.addEventListener('click', () => {
            isExpanded = !isExpanded;
            renderRecentWinsTimeline();
        });

        // Filter Tabs (EXACTLY 6 TABS)
        document.querySelectorAll('.cnm-wv-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                document.querySelectorAll('.cnm-wv-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                activeFilter = this.dataset.filter;
                renderRecentWinsTimeline();
            });
        });

        // Search Input
        document.getElementById('wvSearchInput')?.addEventListener('input', function() {
            searchQuery = this.value.trim();
            renderRecentWinsTimeline();
        });

        // CTA: Plan Tomorrow's Sessions
        document.getElementById('wvPlanTomorrowCtaBtn')?.addEventListener('click', function(e) {
            e.preventDefault();
            const navLink = document.querySelector('.cnm-nav-link[data-target="refocus-power-planner"]');
            if (navLink) {
                navLink.click();
            } else {
                window.location.hash = 'refocus-power-planner';
            }
        });

        // Personal Win Modal Trigger
        const modal = document.getElementById('wvAddPersonalWinModal');
        const openBtn = document.getElementById('wvOpenPersonalModalBtn');
        const closeBtn = document.getElementById('wvClosePersonalModalBtn');
        const cancelBtn = document.getElementById('wvModalCancelBtn');
        const saveBtn = document.getElementById('wvModalSaveBtn');

        if (openBtn && modal) {
            openBtn.addEventListener('click', () => {
                activePersonalUuid = genUUID(); // Generate idempotency UUID ONCE when opening modal
                modal.style.display = 'flex';
            });
        }
        if (closeBtn && modal) {
            closeBtn.addEventListener('click', () => { modal.style.display = 'none'; });
        }
        if (cancelBtn && modal) {
            cancelBtn.addEventListener('click', () => { modal.style.display = 'none'; });
        }

        // Save Personal Win Handler
        if (saveBtn) {
            saveBtn.addEventListener('click', async () => {
                const titleInput = document.getElementById('wvModalInputTitle');
                const catInput   = document.getElementById('wvModalInputCategory');
                const subjInput  = document.getElementById('wvModalInputSubject');
                const dateInput  = document.getElementById('wvModalInputDate');
                const metricInput= document.getElementById('wvModalInputMetric');
                const descInput  = document.getElementById('wvModalInputDesc');
                const errEl      = document.getElementById('wvModalErrorMsg');

                const title = titleInput ? titleInput.value.trim() : '';
                if (!title) {
                    if (errEl) { errEl.textContent = 'Achievement title is required.'; errEl.style.display = 'block'; }
                    return;
                }
                if (errEl) errEl.style.display = 'none';

                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving…';

                // Reuse exact same activePersonalUuid for retries
                const recordPayload = {
                    student_id: PAYLOAD.studentId,
                    title: title,
                    description: descInput ? descInput.value.trim() : '',
                    category: catInput ? catInput.value : 'PERSONAL',
                    subject: subjInput ? subjInput.value : '',
                    metric_value: metricInput ? metricInput.value.trim() : null,
                    win_type: 'personal',
                    source_tool: 'personal',
                    source_event: 'personal_win_created',
                    event_key: `personal_${PAYLOAD.studentId}_${activePersonalUuid}`,
                    xp_earned: 50,
                    created_at: dateInput && dateInput.value ? dateInput.value + ' 12:00:00' : PAYLOAD.todayStr + ' 12:00:00'
                };

                try {
                    const recordUrl = PAYLOAD.restBaseUrl + 'dashboard/win-vault/record';
                    const res = await fetch(recordUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': PAYLOAD.restNonce
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify(recordPayload)
                    });

                    const data = await res.json();
                    if (!data.success) {
                        throw new Error(data.error || 'Failed to save win record.');
                    }

                    // Success lifecycle
                    if (titleInput) titleInput.value = '';
                    if (descInput)  descInput.value = '';
                    if (metricInput) metricInput.value = '';
                    if (modal) modal.style.display = 'none';

                    showToast('✓ Personal Win recorded successfully (+50 XP)!');

                    // Emit Student OS Real-time event
                    window.dispatchEvent(new CustomEvent('cnm:win-recorded', {
                        detail: {
                            winId: data.win?.win_id,
                            studentId: PAYLOAD.studentId,
                            sourceTool: 'personal',
                            sourceEvent: 'personal_win_created'
                        }
                    }));

                    await syncCanonicalWinVaultFromRest();

                } catch(err) {
                    console.error('[PERSONAL WIN] Save error:', err);
                    if (errEl) { errEl.textContent = err.message || 'Error saving personal win.'; errEl.style.display = 'block'; }
                    showToast('Failed to save personal win.', true);
                } finally {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Win Entry';
                }
            });
        }

        // Close Badge Modal
        document.getElementById('wvCloseBadgeModalBtn')?.addEventListener('click', () => {
            const badgeModal = document.getElementById('wvBadgeDetailModal');
            if (badgeModal) badgeModal.style.display = 'none';
        });

        // Student OS Listeners for real-time reactivity
        window.addEventListener('cnm:win-recorded', function() {
            syncCanonicalWinVaultFromRest();
        });

        window.addEventListener('cnm:planner-updated', function() {
            syncCanonicalWinVaultFromRest();
        });

        window.addEventListener('cnm:page:changed', function(e) {
            const tid = e && e.detail && e.detail.targetId;
            if (!tid || tid.indexOf('win-vault') !== -1) {
                syncCanonicalWinVaultFromRest();
            }
        });

        window.addEventListener('hashchange', function() {
            const h = window.location.hash || '';
            if (h.indexOf('win-vault') !== -1) {
                syncCanonicalWinVaultFromRest();
            }
        });
    }

    function is_string(val) {
        return typeof val === 'string';
    }

    // Initial Execution
    renderTodayWinsFeed();
    renderRecentWinsTimeline();
    renderBiggestWins();
    renderBadgesGrid();
    initHandlers();
})();
</script>
