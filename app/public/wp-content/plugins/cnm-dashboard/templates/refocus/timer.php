<?php
/**
 * Template: REFOCUS Timer Workspace Layout
 */
$stats = $insights; // passed from controller
?>
<div class="cnm-app-wrapper">
    <!-- Sidebar -->
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'refocus']); ?>

    <!-- Workspace Panel -->
    <div class="cnm-workspace">
        <!-- Top Navbar -->
        <header class="cnm-navbar">
            <div class="cnm-navbar-left">
                <button class="cnm-mobile-toggle" id="mobileToggle" aria-label="Toggle navigation">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="4" y1="18" x2="20" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="cnm-navbar-right">
                <!-- Profile Pill -->
                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr($dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name"><?php echo esc_html($dto->userName); ?></span>
                        <?php
                        $targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($targetExam):
                        ?>
                        <span class="cnm-profile-exam">Target Exam: <?php echo esc_html($targetExam); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content Area -->
        <main class="cnm-main-content">
            <div class="cnm-container py-8 max-w-5xl mx-auto cnm-pad-card-lg">
                <!-- Page Header -->
                <div class="mb-8 cnm-u-mb-6">
                    <h1 class="text-3xl font-black text-white tracking-tight cnm-fs-4xl cnm-fw-black cnm-text-white cnm-u-m-0 cnm-u-flex cnm-u-items-center cnm-u-gap-3">
                        <span class="cnm-bg-gold-soft cnm-bg-clip-text cnm-text-fill-transparent">REFOCUS</span>
                        <span class="cnm-fs-base cnm-bg-purple-soft cnm-border-purple cnm-text-purple cnm-pad-chip cnm-radius-md cnm-u-font-bold cnm-uppercase">Study Session Tracker</span>
                    </h1>
                    <p class="cnm-text-muted cnm-fs-base cnm-mt-2">Calibrate your focus ratios, block cognitive distractions, and feed the Readiness Engine with real-time study telemetry.</p>
                </div>

                <!-- Tabs Navigation Bar -->
                <div class="cnm-u-flex cnm-u-gap-2 cnm-border-b cnm-pb-3 cnm-u-mb-6">
                    <button type="button" id="tab-btn-timer" class="refocus-tab-btn active cnm-bg-transparent cnm-border-none cnm-pad-btn cnm-text-gold cnm-fs-base cnm-fw-extrabold cnm-u-cursor-pointer cnm-border-b-gold cnm-transition cnm-outline-none" onclick="switchRefocusTab('timer')">
                        Focus Timer
                    </button>
                    <button type="button" id="tab-btn-insights" class="refocus-tab-btn cnm-bg-transparent cnm-border-none cnm-pad-btn cnm-text-muted cnm-fs-base cnm-u-font-bold cnm-u-cursor-pointer cnm-border-b cnm-transition cnm-outline-none" onclick="switchRefocusTab('insights')">
                        Focus Insights
                    </button>
                </div>

                <!-- TAB CONTENT: TIMER WORKSPACE -->
                <div id="refocus-timer-tab-content">
                    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-6 cnm-min-h-panel">
                        <!-- MAIN WORKSPACE CONTAINER -->
                        <div id="workspace-card" class="cnm-card cnm-bg-inset cnm-border cnm-radius-lg cnm-p-8 cnm-blur-md cnm-relative cnm-overflow-hidden cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                            <!-- SETUP STATE VIEW -->
                            <div id="view-setup" class="cnm-u-w-full cnm-transition-opacity">
                                <h2 class="cnm-fs-xl cnm-u-font-bold cnm-text-white cnm-u-mb-5 cnm-u-text-center">Set Up Your Study Session</h2>

                                <form id="refocus-setup-form" onsubmit="event.preventDefault(); startFocusSession();" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                                    <div>
                                        <label for="subject_id" class="cnm-u-block cnm-fs-sm cnm-u-font-semi cnm-text-secondary cnm-mb-2 cnm-uppercase cnm-tracking-wide">Select Subject *</label>
                                        <select id="subject_id" required onchange="filterTopics()" class="cnm-u-w-full cnm-h-avatar cnm-bg-inset cnm-border cnm-radius-ctrl cnm-text-white cnm-px-3 cnm-fs-base cnm-outline-none cnm-transition-colors">
                                            <option value="">-- Choose Subject --</option>
                                            <?php foreach ($subjects as $s) : ?>
                                                <option value="<?php echo esc_attr($s->subject_id); ?>"><?php echo esc_html($s->subject_name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label for="topic_id" class="cnm-u-block cnm-fs-sm cnm-u-font-semi cnm-text-secondary cnm-mb-2 cnm-uppercase cnm-tracking-wide">Select Topic *</label>
                                        <select id="topic_id" required onchange="filterSubTopics()" class="cnm-u-w-full cnm-h-avatar cnm-bg-inset cnm-border cnm-radius-ctrl cnm-text-white cnm-px-3 cnm-fs-base cnm-outline-none cnm-transition-colors">
                                            <option value="">-- Choose Topic --</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label for="sub_topic_id" class="cnm-u-block cnm-fs-sm cnm-u-font-semi cnm-text-secondary cnm-mb-2 cnm-uppercase cnm-tracking-wide">Select Sub-Topic *</label>
                                        <select id="sub_topic_id" required class="cnm-u-w-full cnm-h-avatar cnm-bg-inset cnm-border cnm-radius-ctrl cnm-text-white cnm-px-3 cnm-fs-base cnm-outline-none cnm-transition-colors">
                                            <option value="">-- Choose Sub-Topic --</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="cnm-u-block cnm-fs-sm cnm-u-font-semi cnm-text-secondary cnm-mb-2 cnm-uppercase cnm-tracking-wide">Session Target Duration</label>
                                        <div class="cnm-u-grid cnm-grid-4 cnm-u-gap-2 cnm-u-mb-3">
                                            <button type="button" class="preset-btn active cnm-h-icon-lg cnm-bg-subtle cnm-border cnm-radius-sm cnm-text-white cnm-fs-sm cnm-u-cursor-pointer cnm-transition cnm-u-font-bold" onclick="setDurationPreset(1500, this)">25 M</button>
                                            <button type="button" class="preset-btn cnm-h-icon-lg cnm-bg-subtle cnm-border cnm-radius-sm cnm-text-white cnm-fs-sm cnm-u-cursor-pointer cnm-transition cnm-u-font-bold" onclick="setDurationPreset(2700, this)">45 M</button>
                                            <button type="button" class="preset-btn cnm-h-icon-lg cnm-bg-subtle cnm-border cnm-radius-sm cnm-text-white cnm-fs-sm cnm-u-cursor-pointer cnm-transition cnm-u-font-bold" onclick="setDurationPreset(3600, this)">60 M</button>
                                            <button type="button" class="preset-btn cnm-h-icon-lg cnm-bg-subtle cnm-border cnm-radius-sm cnm-text-white cnm-fs-sm cnm-u-cursor-pointer cnm-transition cnm-u-font-bold" onclick="setDurationPreset(5400, this)">90 M</button>
                                        </div>
                                        <input type="number" id="custom_duration" placeholder="Or enter custom minutes..." min="1" max="480" oninput="setCustomDuration(this)" class="cnm-u-w-full cnm-h-avatar cnm-bg-inset cnm-border cnm-radius-ctrl cnm-text-white cnm-px-3 cnm-fs-base cnm-outline-none cnm-transition-colors">
                                    </div>

                                    <div>
                                        <label for="notes" class="cnm-u-block cnm-fs-sm cnm-u-font-semi cnm-text-secondary cnm-mb-2 cnm-uppercase cnm-tracking-wide">Study Notes / Focus Goal</label>
                                        <textarea id="notes" placeholder="What are you focusing on in this block?" class="cnm-u-w-full cnm-h-avatar-lg cnm-bg-inset cnm-border cnm-radius-ctrl cnm-text-white cnm-pad-input cnm-fs-base cnm-outline-none cnm-transition-colors cnm-resize-none"></textarea>
                                    </div>

                                    <button type="submit" class="cnm-btn cnm-btn-primary cnm-h-avatar cnm-radius-ctrl cnm-fs-base cnm-fw-extrabold cnm-text-gold-ink cnm-uppercase cnm-tracking-wide cnm-u-w-full cnm-u-cursor-pointer cnm-u-mt-2 cnm-border-none cnm-bg-gold">
                                        Start Study Block
                                    </button>
                                </form>
                            </div>

                            <!-- COUNTDOWN TIMER VIEW -->
                            <div id="view-timer" class="cnm-u-hidden cnm-u-w-full cnm-u-flex-col cnm-u-items-center cnm-u-gap-6 cnm-transition-opacity">
                                <div class="cnm-relative cnm-w-lg cnm-h-chart cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                                    <svg width="260" height="260" viewBox="0 0 260 260">
                                        <circle cx="130" cy="130" r="110" stroke="rgba(255,255,255,0.03)" stroke-width="8" fill="none"></circle>
                                        <circle id="timer-progress-ring" cx="130" cy="130" r="110" stroke="var(--primary-gold)" stroke-width="8" fill="none" stroke-dasharray="691" stroke-dashoffset="0" stroke-linecap="round" class="cnm-transition cnm-u-rot-neg90 cnm-origin-center cnm-glow-gold"></circle>
                                    </svg>
                                    <div class="cnm-absolute cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                                        <span id="timer-display-time" class="cnm-fs-hero cnm-fw-black cnm-text-white cnm-font-mono cnm-tracking-tight cnm-leading-none">25:00</span>
                                        <span id="timer-display-label" class="cnm-u-text-10 cnm-text-muted cnm-uppercase cnm-tracking-wider cnm-mt-2">Focus Phase</span>
                                    </div>
                                </div>

                                <div class="cnm-u-flex cnm-gap-8 cnm-bg-inset cnm-border cnm-radius-md cnm-pad-btn-lg cnm-u-justify-center cnm-u-w-full">
                                    <div class="cnm-u-text-center">
                                        <span id="stat-distractions" class="cnm-fs-2xl cnm-fw-extrabold cnm-text-rose cnm-u-block">0</span>
                                        <span class="cnm-u-text-10 cnm-text-muted cnm-uppercase">Distractions</span>
                                    </div>
                                    <div class="cnm-w-dot cnm-bg-card"></div>
                                    <div class="cnm-u-text-center">
                                        <span id="stat-pauses" class="cnm-fs-2xl cnm-fw-extrabold cnm-text-gold cnm-u-block">0</span>
                                        <span class="cnm-u-text-10 cnm-text-muted cnm-uppercase">Pauses</span>
                                    </div>
                                    <div class="cnm-w-dot cnm-bg-card"></div>
                                    <div class="cnm-u-text-center">
                                        <span id="stat-focus-score" class="cnm-fs-2xl cnm-fw-extrabold cnm-text-success cnm-u-block">100</span>
                                        <span class="cnm-u-text-10 cnm-text-muted cnm-uppercase">Focus Score</span>
                                    </div>
                                </div>

                                <div class="cnm-u-flex cnm-u-gap-4 cnm-u-items-center cnm-u-justify-center cnm-u-w-full">
                                    <button type="button" onclick="logDistraction()" class="cnm-btn cnm-h-avatar cnm-px-4 cnm-bg-error-soft cnm-text-rose cnm-border-error cnm-radius-ctrl cnm-fw-extrabold cnm-fs-sm cnm-uppercase cnm-u-cursor-pointer cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-transition" onmouseover="this.style.background='rgba(244, 63, 94, 0.25)'" onmouseout="this.style.background='rgba(244, 63, 94, 0.15)'">
                                        ⚠️ Log Distraction
                                    </button>
                                    <button type="button" id="btn-pause-resume" onclick="togglePauseResume()" class="cnm-btn cnm-h-avatar cnm-px-6 cnm-bg-gold cnm-text-gold-ink cnm-border-none cnm-radius-ctrl cnm-fw-extrabold cnm-fs-sm cnm-uppercase cnm-u-cursor-pointer cnm-transition">
                                        Pause
                                    </button>
                                    <button type="button" onclick="cancelSession()" class="cnm-btn cnm-h-avatar cnm-px-4 cnm-bg-subtle cnm-text-muted cnm-border cnm-radius-ctrl cnm-fw-extrabold cnm-fs-sm cnm-uppercase cnm-u-cursor-pointer cnm-transition">
                                        Cancel
                                    </button>
                                </div>
                            </div>

                            <!-- SELF RATING / DIALOG LOGGING STATE VIEW -->
                            <div id="view-rating" class="cnm-u-hidden cnm-u-w-full cnm-u-flex-col cnm-u-items-center cnm-u-text-center cnm-u-gap-6 cnm-transition-opacity">
                                <div>
                                    <span class="cnm-fs-hero cnm-u-block cnm-u-mb-2">🏆</span>
                                    <h2 class="cnm-fs-2xl cnm-fw-extrabold cnm-text-white cnm-u-m-0">Session Completed!</h2>
                                    <p id="rating-explanation-text" class="cnm-fs-md cnm-text-muted cnm-u-mt-2 cnm-leading-normal"></p>
                                </div>

                                <div>
                                    <span class="cnm-fs-xs cnm-uppercase cnm-text-secondary cnm-u-font-bold cnm-tracking-wide cnm-u-block cnm-u-mb-2">Rate Your Self-Focus Level</span>
                                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-justify-center">
                                        <button type="button" onclick="setRatingValue(1)" class="star-btn cnm-bg-transparent cnm-border-none cnm-fs-4xl cnm-u-cursor-pointer cnm-outline-none cnm-transition-transform">★</button>
                                        <button type="button" onclick="setRatingValue(2)" class="star-btn cnm-bg-transparent cnm-border-none cnm-fs-4xl cnm-u-cursor-pointer cnm-outline-none cnm-transition-transform">★</button>
                                        <button type="button" onclick="setRatingValue(3)" class="star-btn cnm-bg-transparent cnm-border-none cnm-fs-4xl cnm-u-cursor-pointer cnm-outline-none cnm-transition-transform">★</button>
                                        <button type="button" onclick="setRatingValue(4)" class="star-btn cnm-bg-transparent cnm-border-none cnm-fs-4xl cnm-u-cursor-pointer cnm-outline-none cnm-transition-transform">★</button>
                                        <button type="button" onclick="setRatingValue(5)" class="star-btn cnm-bg-transparent cnm-border-none cnm-fs-4xl cnm-u-cursor-pointer cnm-outline-none cnm-transition-transform">★</button>
                                    </div>
                                </div>

                                <button type="button" id="btn-submit-telemetry" onclick="submitSessionTelemetry()" class="cnm-btn cnm-btn-primary cnm-h-avatar cnm-radius-ctrl cnm-fs-base cnm-fw-extrabold cnm-text-gold-ink cnm-uppercase cnm-tracking-wide cnm-u-w-full cnm-u-cursor-pointer cnm-border-none cnm-bg-gold">
                                    Sync Focus Telemetry
                                </button>
                            </div>

                            <!-- REST BREAK STATE VIEW -->
                            <div id="view-break" class="cnm-u-hidden cnm-u-w-full cnm-u-flex-col cnm-u-items-center cnm-u-text-center cnm-u-gap-6 cnm-transition-opacity">
                                <div>
                                    <span class="cnm-fs-hero cnm-u-block cnm-u-mb-2">☕</span>
                                    <h2 class="cnm-fs-2xl cnm-fw-extrabold cnm-text-white cnm-u-m-0">Rest Break</h2>
                                    <p class="cnm-fs-md cnm-text-muted cnm-u-mt-2 cnm-leading-normal">Give your brain a short break to recover. Refocus starts automatically when break ends.</p>
                                </div>

                                <div class="cnm-relative cnm-w-md cnm-h-chart cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                                    <svg width="200" height="200" viewBox="0 0 200 200">
                                        <circle cx="100" cy="100" r="80" stroke="rgba(255,255,255,0.03)" stroke-width="6" fill="none"></circle>
                                        <circle id="break-progress-ring" cx="100" cy="100" r="80" stroke="var(--primary-purple)" stroke-width="6" fill="none" stroke-dasharray="502" stroke-dashoffset="0" stroke-linecap="round" class="cnm-transition cnm-u-rot-neg90 cnm-origin-center cnm-glow-purple"></circle>
                                    </svg>
                                    <div class="cnm-absolute cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                                        <span id="break-display-time" class="cnm-fs-hero cnm-fw-black cnm-text-white cnm-font-mono cnm-tracking-tight">05:00</span>
                                        <span class="cnm-fs-2xs cnm-text-muted cnm-uppercase cnm-tracking-wider cnm-u-mt-1">Rest Phase</span>
                                    </div>
                                </div>

                                <button type="button" onclick="skipBreak()" class="cnm-btn cnm-h-avatar cnm-px-6 cnm-bg-subtle cnm-text-white cnm-border cnm-radius-ctrl cnm-fw-extrabold cnm-fs-sm cnm-uppercase cnm-u-cursor-pointer cnm-transition">
                                    Skip Break & Setup Timer
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php require __DIR__ . '/partials/timer-insights-and-modals.php'; ?>
            </div>
        </main>
    </div>
</div>

<script id="cnmRefocusTimerBoot" type="application/json"><?php echo wp_json_encode([
    'topics'    => $topics ?? [],
    'subTopics' => $sub_topics ?? [],
    'nonce'     => wp_create_nonce('wp_rest'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/refocus-timer-legacy.js', 'cnm-refocus-timer-legacy', [], true, true); ?>
