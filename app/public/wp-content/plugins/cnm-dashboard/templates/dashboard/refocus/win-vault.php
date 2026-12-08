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
cnm_enqueue_print_style('css/refocus-widgets.css', 'cnm-refocus-widgets');
?>

<div class="cnm-wv-canonical-wrapper" id="cnmWinVaultCanonicalWrapper">

    <!-- Toast Notification Overlay -->
    <div class="cnm-wv-toast-notification cnm-u-hidden" id="wvToastNotification"></div>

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
            <a class="cnm-wv-add-personal-btn cnm-u-iflex cnm-u-items-center cnm-no-underline" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>">Open Progress &amp; Wins &rarr;</a>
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
        <div class="cnm-wv-error-container cnm-u-hidden" id="wvErrorContainer">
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
<div class="cnm-wv-modal-overlay cnm-u-hidden" id="wvAddPersonalWinModal">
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
            <div class="cnm-wv-modal-error cnm-u-hidden" id="wvModalErrorMsg"></div>
        </div>
        <div class="cnm-wv-modal-footer">
            <button type="button" class="cnm-wv-save-btn" id="wvModalSaveBtn">Save Win Entry</button>
            <button type="button" class="cnm-wv-cancel-btn" id="wvModalCancelBtn">Cancel</button>
        </div>
    </div>
</div>

<!-- 2. Simplified Badge Detail Modal Popover -->
<div class="cnm-wv-modal-overlay cnm-u-hidden" id="wvBadgeDetailModal">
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

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- CANONICAL WIN VAULT JAVASCRIPT ENGINE                              -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<script type="application/json" id="cnmWvWidgetBootData"><?php echo $jsPayload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex-escaped JSON ?></script>
<?php cnm_enqueue_print_script('js/refocus-widgets.js', 'cnm-refocus-widgets', [], true); ?>
