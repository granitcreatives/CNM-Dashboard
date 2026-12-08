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
            <div class="cnm-container py-8 max-w-5xl mx-auto cnm-s-p-32px-16px">
                <!-- Page Header -->
                <div class="mb-8 cnm-u-mb-6">
                    <h1 class="text-3xl font-black text-white tracking-tight cnm-s-fs-32px cnm-s-fw-900 cnm-s-c-white cnm-u-m-0 cnm-u-flex cnm-u-items-center cnm-u-gap-3">
                        <span class="cnm-s-bg-grad-135deg-primary-gold-primary-purple cnm-s--webkit-background-clip-text cnm-s--webkit-text-fill-color-transparent">REFOCUS</span>
                        <span class="cnm-s-fs-14px cnm-s-bg-rgba-139-92-246-0p15 cnm-s-b-1px-solid-rgba-139-92-246-0p3 cnm-s-c-purple-text cnm-s-p-4px-10px cnm-s-rad-12px cnm-u-font-bold cnm-s-tt-uppercase">Study Session Tracker</span>
                    </h1>
                    <p class="cnm-s-c-text-muted cnm-s-fs-14px cnm-s-mt-6px">Calibrate your focus ratios, block cognitive distractions, and feed the Readiness Engine with real-time study telemetry.</p>
                </div>

                <!-- Tabs Navigation Bar -->
                <div class="cnm-u-flex cnm-u-gap-2 cnm-s-bb-1px-solid-rgba-255-255-255-0p06 cnm-s-pb-12px cnm-u-mb-6">
                    <button type="button" id="tab-btn-timer" class="refocus-tab-btn active cnm-s-bg-none cnm-s-b-none cnm-s-p-8px-16px cnm-s-c-primary-gold cnm-s-fs-14px cnm-s-fw-800 cnm-u-cursor-pointer cnm-s-bb-2px-solid-primary-gold cnm-s-tr-all-0p2s cnm-s-out-none" onclick="switchRefocusTab('timer')">
                        Focus Timer
                    </button>
                    <button type="button" id="tab-btn-insights" class="refocus-tab-btn cnm-s-bg-none cnm-s-b-none cnm-s-p-8px-16px cnm-s-c-text-muted cnm-s-fs-14px cnm-u-font-bold cnm-u-cursor-pointer cnm-s-bb-2px-solid-transparent cnm-s-tr-all-0p2s cnm-s-out-none" onclick="switchRefocusTab('insights')">
                        Focus Insights
                    </button>
                </div>

                <!-- TAB CONTENT: TIMER WORKSPACE -->
                <div id="refocus-timer-tab-content">
                    <div class="cnm-u-grid cnm-s-gtc-1fr cnm-u-gap-6 cnm-s-minh-500px">
                        <!-- MAIN WORKSPACE CONTAINER -->
                        <div id="workspace-card" class="cnm-card cnm-s-bg-rgba-30-41-59-0p35 cnm-s-b-1px-solid-border-color cnm-s-rad-16px cnm-s-p-32px cnm-s-bf-blur-20px cnm-s-pos-relative cnm-s-ov-hidden cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                            
                            <!-- SETUP STATE VIEW -->
                            <div id="view-setup" class="cnm-u-w-full cnm-s-tr-opacity-0p3s-ease">
                                <h2 class="cnm-s-fs-18px cnm-u-font-bold cnm-s-c-white cnm-u-mb-5 cnm-u-text-center">Set Up Your Study Session</h2>
                                
                                <form id="refocus-setup-form" onsubmit="event.preventDefault(); startFocusSession();" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                                    <!-- Subject Selector -->
                                    <div>
                                        <label for="subject_id" class="cnm-u-block cnm-s-fs-12px cnm-u-font-semi cnm-s-c-text-secondary cnm-s-mb-6px cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Select Subject *</label>
                                        <select id="subject_id" required onchange="filterTopics()" class="cnm-u-w-full cnm-s-h-42px cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-c-white cnm-s-p-0-12px cnm-s-fs-14px cnm-s-out-none cnm-s-tr-border-color-0p2s">
                                            <option value="">-- Choose Subject --</option>
                                            <?php foreach ($subjects as $s) : ?>
                                                <option value="<?php echo esc_attr($s->subject_id); ?>"><?php echo esc_html($s->subject_name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <!-- Topic Selector -->
                                    <div>
                                        <label for="topic_id" class="cnm-u-block cnm-s-fs-12px cnm-u-font-semi cnm-s-c-text-secondary cnm-s-mb-6px cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Select Topic *</label>
                                        <select id="topic_id" required onchange="filterSubTopics()" class="cnm-u-w-full cnm-s-h-42px cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-c-white cnm-s-p-0-12px cnm-s-fs-14px cnm-s-out-none cnm-s-tr-border-color-0p2s">
                                            <option value="">-- Choose Topic --</option>
                                        </select>
                                    </div>

                                    <!-- Sub-Topic Selector -->
                                    <div>
                                        <label for="sub_topic_id" class="cnm-u-block cnm-s-fs-12px cnm-u-font-semi cnm-s-c-text-secondary cnm-s-mb-6px cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Select Sub-Topic *</label>
                                        <select id="sub_topic_id" required class="cnm-u-w-full cnm-s-h-42px cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-c-white cnm-s-p-0-12px cnm-s-fs-14px cnm-s-out-none cnm-s-tr-border-color-0p2s">
                                            <option value="">-- Choose Sub-Topic --</option>
                                        </select>
                                    </div>

                                    <!-- Duration Presets -->
                                    <div>
                                        <label class="cnm-u-block cnm-s-fs-12px cnm-u-font-semi cnm-s-c-text-secondary cnm-u-mb-2 cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Session Target Duration</label>
                                        <div class="cnm-u-grid cnm-s-gtc-rep-4-1fr cnm-u-gap-2 cnm-u-mb-3">
                                            <button type="button" class="preset-btn active cnm-s-h-38px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-b-1px-solid-border-color cnm-s-rad-6px cnm-s-c-white cnm-s-fs-12px cnm-u-cursor-pointer cnm-s-tr-all-0p2s cnm-u-font-bold" onclick="setDurationPreset(1500, this)">25 M</button>
                                            <button type="button" class="preset-btn cnm-s-h-38px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-b-1px-solid-border-color cnm-s-rad-6px cnm-s-c-white cnm-s-fs-12px cnm-u-cursor-pointer cnm-s-tr-all-0p2s cnm-u-font-bold" onclick="setDurationPreset(2700, this)">45 M</button>
                                            <button type="button" class="preset-btn cnm-s-h-38px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-b-1px-solid-border-color cnm-s-rad-6px cnm-s-c-white cnm-s-fs-12px cnm-u-cursor-pointer cnm-s-tr-all-0p2s cnm-u-font-bold" onclick="setDurationPreset(3600, this)">60 M</button>
                                            <button type="button" class="preset-btn cnm-s-h-38px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-b-1px-solid-border-color cnm-s-rad-6px cnm-s-c-white cnm-s-fs-12px cnm-u-cursor-pointer cnm-s-tr-all-0p2s cnm-u-font-bold" onclick="setDurationPreset(5400, this)">90 M</button>
                                        </div>
                                        <input type="number" id="custom_duration" placeholder="Or enter custom minutes..." min="1" max="480" oninput="setCustomDuration(this)" class="cnm-u-w-full cnm-s-h-42px cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-c-white cnm-s-p-0-12px cnm-s-fs-14px cnm-s-out-none cnm-s-tr-border-color-0p2s">
                                    </div>

                                    <!-- Notes -->
                                    <div>
                                        <label for="notes" class="cnm-u-block cnm-s-fs-12px cnm-u-font-semi cnm-s-c-text-secondary cnm-s-mb-6px cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Study Notes / Focus Goal</label>
                                        <textarea id="notes" placeholder="What are you focusing on in this block?" class="cnm-u-w-full cnm-s-h-80px cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-c-white cnm-s-p-10px-12px cnm-s-fs-14px cnm-s-out-none cnm-s-tr-border-color-0p2s cnm-s-resize-none"></textarea>
                                    </div>

                                    <!-- Submit Button -->
                                    <button type="submit" class="cnm-btn cnm-btn-primary cnm-s-h-46px cnm-s-rad-8px cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-gold-ink cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-u-w-full cnm-u-cursor-pointer cnm-u-mt-2 cnm-s-b-none cnm-s-bg-primary-gold">
                                        Start Study Block
                                    </button>
                                </form>
                            </div>

                            <!-- COUNTDOWN TIMER VIEW -->
                            <div id="view-timer" class="cnm-u-hidden cnm-u-w-full cnm-u-flex-col cnm-u-items-center cnm-u-gap-6 cnm-s-tr-opacity-0p3s-ease">
                                <!-- Glowing Circle Dial -->
                                <div class="cnm-s-pos-relative cnm-s-w-260px cnm-s-h-260px cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                                    <svg width="260" height="260" viewBox="0 0 260 260">
                                        <circle cx="130" cy="130" r="110" stroke="rgba(255,255,255,0.03)" stroke-width="8" fill="none"></circle>
                                        <circle id="timer-progress-ring" cx="130" cy="130" r="110" stroke="var(--primary-gold)" stroke-width="8" fill="none" stroke-dasharray="691" stroke-dashoffset="0" stroke-linecap="round" class="cnm-s-tr-stroke-dashoffset-1s-linear cnm-u-rot-neg90 cnm-s-transform-origin-50pct-50pct cnm-s-filter-drop-shadow-0-0-6px-rgba-245-158-11-0p45"></circle>
                                    </svg>
                                    <!-- Core timer numerical display -->
                                    <div class="cnm-s-pos-absolute cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                                        <span id="timer-display-time" class="cnm-s-fs-48px cnm-s-fw-900 cnm-s-c-white cnm-s-ff-monospace cnm-s-ls-1px cnm-s-lh-1">25:00</span>
                                        <span id="timer-display-label" class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase cnm-s-tracking-widest-1px cnm-s-mt-6px">Focus Phase</span>
                                    </div>
                                </div>

                                <!-- Stats Panel -->
                                <div class="cnm-u-flex cnm-s-g-32px cnm-s-bg-rgba-0-0-0-0p2 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-12px-32px cnm-u-justify-center cnm-u-w-full">
                                    <div class="cnm-u-text-center">
                                        <span id="stat-distractions" class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-rose-text cnm-u-block">0</span>
                                        <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase">Distractions</span>
                                    </div>
                                    <div class="cnm-s-w-1px cnm-s-bg-border-color"></div>
                                    <div class="cnm-u-text-center">
                                        <span id="stat-pauses" class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-primary-gold cnm-u-block">0</span>
                                        <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase">Pauses</span>
                                    </div>
                                    <div class="cnm-s-w-1px cnm-s-bg-border-color"></div>
                                    <div class="cnm-u-text-center">
                                        <span id="stat-focus-score" class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-primary-emerald cnm-u-block">100</span>
                                        <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase">Focus Score</span>
                                    </div>
                                </div>

                                <!-- Actions Controls -->
                                <div class="cnm-u-flex cnm-u-gap-4 cnm-u-items-center cnm-u-justify-center cnm-u-w-full">
                                    <button type="button" onclick="logDistraction()" class="cnm-btn cnm-s-h-44px cnm-s-p-0-20px cnm-s-bg-rgba-244-63-94-0p15 cnm-s-c-rose-bright cnm-s-b-1px-solid-rgba-244-63-94-0p3 cnm-s-rad-8px cnm-s-fw-800 cnm-s-fs-12px cnm-s-tt-uppercase cnm-u-cursor-pointer cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-s-tr-all-0p2s" onmouseover="this.style.background='rgba(244, 63, 94, 0.25)'" onmouseout="this.style.background='rgba(244, 63, 94, 0.15)'">
                                        ⚠️ Log Distraction
                                    </button>
                                    <button type="button" id="btn-pause-resume" onclick="togglePauseResume()" class="cnm-btn cnm-s-h-44px cnm-s-p-0-24px cnm-s-bg-primary-gold cnm-s-c-gold-ink cnm-s-b-none cnm-s-rad-8px cnm-s-fw-800 cnm-s-fs-12px cnm-s-tt-uppercase cnm-u-cursor-pointer cnm-s-tr-all-0p2s">
                                        Pause
                                    </button>
                                    <button type="button" onclick="cancelSession()" class="cnm-btn cnm-s-h-44px cnm-s-p-0-20px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-c-text-muted cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-fw-800 cnm-s-fs-12px cnm-s-tt-uppercase cnm-u-cursor-pointer cnm-s-tr-all-0p2s">
                                        Cancel
                                    </button>
                                </div>
                            </div>

                            <!-- SELF RATING / DIALOG LOGGING STATE VIEW -->
                            <div id="view-rating" class="cnm-u-hidden cnm-u-w-full cnm-u-flex-col cnm-u-items-center cnm-u-text-center cnm-u-gap-6 cnm-s-tr-opacity-0p3s-ease">
                                <div>
                                    <span class="cnm-s-fs-40px cnm-u-block cnm-u-mb-2">🏆</span>
                                    <h2 class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-white cnm-u-m-0">Session Completed!</h2>
                                    <p id="rating-explanation-text" class="cnm-s-fs-13px cnm-s-c-text-muted cnm-u-mt-2 cnm-s-lh-1p5"></p>
                                </div>

                                <div>
                                    <span class="cnm-s-fs-11px cnm-s-tt-uppercase cnm-s-c-text-secondary cnm-u-font-bold cnm-s-ls-0p5px-2 cnm-u-block cnm-u-mb-2">Rate Your Self-Focus Level</span>
                                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-justify-center">
                                        <button type="button" onclick="setRatingValue(1)" class="star-btn cnm-s-bg-none cnm-s-b-none cnm-s-fs-28px cnm-u-cursor-pointer cnm-s-out-none cnm-s-tr-transform-0p15s-ease">★</button>
                                        <button type="button" onclick="setRatingValue(2)" class="star-btn cnm-s-bg-none cnm-s-b-none cnm-s-fs-28px cnm-u-cursor-pointer cnm-s-out-none cnm-s-tr-transform-0p15s-ease">★</button>
                                        <button type="button" onclick="setRatingValue(3)" class="star-btn cnm-s-bg-none cnm-s-b-none cnm-s-fs-28px cnm-u-cursor-pointer cnm-s-out-none cnm-s-tr-transform-0p15s-ease">★</button>
                                        <button type="button" onclick="setRatingValue(4)" class="star-btn cnm-s-bg-none cnm-s-b-none cnm-s-fs-28px cnm-u-cursor-pointer cnm-s-out-none cnm-s-tr-transform-0p15s-ease">★</button>
                                        <button type="button" onclick="setRatingValue(5)" class="star-btn cnm-s-bg-none cnm-s-b-none cnm-s-fs-28px cnm-u-cursor-pointer cnm-s-out-none cnm-s-tr-transform-0p15s-ease">★</button>
                                    </div>
                                </div>

                                <button type="button" id="btn-submit-telemetry" onclick="submitSessionTelemetry()" class="cnm-btn cnm-btn-primary cnm-s-h-46px cnm-s-rad-8px cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-gold-ink cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-u-w-full cnm-u-cursor-pointer cnm-s-b-none cnm-s-bg-primary-gold">
                                    Sync Focus Telemetry
                                </button>
                            </div>

                            <!-- REST BREAK STATE VIEW -->
                            <div id="view-break" class="cnm-u-hidden cnm-u-w-full cnm-u-flex-col cnm-u-items-center cnm-u-text-center cnm-u-gap-6 cnm-s-tr-opacity-0p3s-ease">
                                <div>
                                    <span class="cnm-s-fs-40px cnm-u-block cnm-u-mb-2">☕</span>
                                    <h2 class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-white cnm-u-m-0">Rest Break</h2>
                                    <p class="cnm-s-fs-13px cnm-s-c-text-muted cnm-u-mt-2 cnm-s-lh-1p5">Give your brain a short break to recover. Refocus starts automatically when break ends.</p>
                                </div>

                                <div class="cnm-s-pos-relative cnm-s-w-200px cnm-s-h-200px cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                                    <svg width="200" height="200" viewBox="0 0 200 200">
                                        <circle cx="100" cy="100" r="80" stroke="rgba(255,255,255,0.03)" stroke-width="6" fill="none"></circle>
                                        <circle id="break-progress-ring" cx="100" cy="100" r="80" stroke="var(--primary-purple)" stroke-width="6" fill="none" stroke-dasharray="502" stroke-dashoffset="0" stroke-linecap="round" class="cnm-s-tr-stroke-dashoffset-1s-linear cnm-u-rot-neg90 cnm-s-transform-origin-50pct-50pct cnm-s-filter-drop-shadow-0-0-6px-rgba-139-92-246-0p45"></circle>
                                    </svg>
                                    <div class="cnm-s-pos-absolute cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                                        <span id="break-display-time" class="cnm-s-fs-36px cnm-s-fw-900 cnm-s-c-white cnm-s-ff-monospace cnm-s-ls-0p5px">05:00</span>
                                        <span class="cnm-s-fs-9px cnm-s-c-text-muted cnm-s-tt-uppercase cnm-s-tracking-widest-1px cnm-u-mt-1">Rest Phase</span>
                                    </div>
                                </div>

                                <button type="button" onclick="skipBreak()" class="cnm-btn cnm-s-h-44px cnm-s-p-0-24px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-c-white cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-s-fw-800 cnm-s-fs-12px cnm-s-tt-uppercase cnm-u-cursor-pointer cnm-s-tr-all-0p2s">
                                    Skip Break & Setup Timer
                                </button>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- TAB CONTENT: FOCUS INSIGHTS -->
                <div id="refocus-insights-tab-content" class="cnm-u-hidden">
                    <!-- KPI Analytics Summaries -->
                    <div class="cnm-u-flex cnm-u-gap-5 cnm-u-flex-wrap cnm-u-mb-6 cnm-u-w-full">
                        <!-- Focus Grade Circle -->
                        <div class="cnm-u-text-center cnm-s-p-24px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-rad-12px cnm-s-b-1px-solid-border-color cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-s-minw-160px cnm-s-fx-1">
                            <span class="cnm-u-text-10 cnm-s-tt-uppercase cnm-s-c-text-muted cnm-s-fw-800 cnm-s-ls-0p5px-2 cnm-u-mb-3">Focus Grade</span>
                            <div class="cnm-s-w-76px cnm-s-h-76px cnm-s-rad-50pct cnm-s-b-3px-solid-primary-gold cnm-s-bg-rgba-245-158-11-0p05 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-sh-0-0-16px-rgba-245-158-11-0p15">
                                <span class="cnm-s-fs-34px cnm-s-fw-900 cnm-s-c-white cnm-s-lh-1"><?php echo esc_html($stats['focus_grade']); ?></span>
                            </div>
                            <span class="cnm-s-fs-11px cnm-s-c-text-secondary cnm-s-mt-10px cnm-u-font-semi">Overall Level</span>
                        </div>

                        <!-- Current/Longest Streak Card -->
                        <div class="cnm-s-p-24px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-rad-12px cnm-s-b-1px-solid-border-color cnm-s-fx-1p5 cnm-s-minw-200px cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-s-tt-uppercase cnm-s-c-text-muted cnm-s-fw-800 cnm-s-ls-0p5px-2 cnm-u-mb-2">Focus Streak</span>
                            <span class="cnm-s-fs-26px cnm-s-fw-900 cnm-s-c-primary-gold cnm-s-lh-1p1"><?php echo esc_html($stats['current_streak']); ?> <span class="cnm-s-fs-13px cnm-s-c-text-muted cnm-s-fw-500">Days Current</span></span>
                            <span class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-mt-2 cnm-u-font-semi">Longest Streak: <?php echo esc_html($stats['longest_streak']); ?> days</span>
                        </div>

                        <!-- Deep Work Hours -->
                        <div class="cnm-s-p-24px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-rad-12px cnm-s-b-1px-solid-border-color cnm-s-fx-1p5 cnm-s-minw-200px cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-s-tt-uppercase cnm-s-c-text-muted cnm-s-fw-800 cnm-s-ls-0p5px-2 cnm-u-mb-2">Deep Work Hours</span>
                            <span class="cnm-s-fs-26px cnm-s-fw-900 cnm-s-c-primary-emerald cnm-s-lh-1p1"><?php echo esc_html($stats['deep_work_hours']); ?> <span class="cnm-s-fs-13px cnm-s-c-text-muted cnm-s-fw-500">Hours</span></span>
                            <span class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-mt-2 cnm-u-font-semi">Quality focus &ge; 80%</span>
                        </div>

                        <!-- Most Distracting Subject -->
                        <div class="cnm-s-p-24px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-rad-12px cnm-s-b-1px-solid-border-color cnm-s-fx-1p5 cnm-s-minw-200px cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-s-tt-uppercase cnm-s-c-text-muted cnm-s-fw-800 cnm-s-ls-0p5px-2 cnm-u-mb-2">Most Distracting Subject</span>
                            <span class="cnm-s-fs-20px cnm-s-fw-900 cnm-s-c-rose-bright cnm-s-lh-1p2 cnm-s-wb-break-all"><?php echo esc_html($stats['most_distracting_subject']); ?></span>
                            <span class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-mt-2 cnm-u-font-semi">Needs focus calibration</span>
                        </div>
                    </div>

                    <!-- Row 2: Parent Summary (Supportive and Explanatory) -->
                    <div class="cnm-u-mb-6">
                        <div class="cnm-s-bg-grad-135deg-rgba-245-158-11-0p04-rgba-13 cnm-s-b-1px-solid-rgba-245-158-11-0p25 cnm-s-rad-12px cnm-s-p-24px cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-s-bl-4px-solid-primary-gold">
                            <span class="cnm-s-fs-24px cnm-s-lh-1">👨‍👩‍👦</span>
                            <div>
                                <h4 class="cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-primary-gold cnm-s-m-0-0-6px-0 cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Parent Summary Report</h4>
                                <p class="cnm-s-fs-13px cnm-s-c-text-secondary cnm-u-m-0 cnm-s-lh-1p6">
                                    <?php echo esc_html($stats['parent_summary']); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Trends & Readiness Integrations -->
                    <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-320px-1fr cnm-u-gap-6 cnm-u-mb-6">
                        <!-- Weekly Focus Trend (7 vs 30 days) -->
                        <div class="cnm-card cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-24px">
                            <h3 class="cnm-s-fs-15px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-16px-0 cnm-s-bb-1px-solid-rgba-255-255-255-0p04 cnm-s-pb-8px">Weekly Focus Trend</h3>
                            <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-4">
                                <div class="cnm-s-bg-rgba-0-0-0-0p15 cnm-s-b-1px-solid-rgba-255-255-255-0p03 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-u-text-10 cnm-s-tt-uppercase cnm-s-c-text-muted cnm-u-font-bold cnm-u-block cnm-u-mb-2">Last 7 Days</span>
                                    <span class="cnm-s-fw-800 cnm-s-fs-18px cnm-s-c-white cnm-u-block"><?php echo esc_html($stats['trends']['last_7_days']['sessions']); ?> <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-s-fw-500">sessions</span></span>
                                    <span class="cnm-u-font-bold cnm-s-fs-13px cnm-s-c-primary-gold cnm-u-block cnm-u-mt-1"><?php echo esc_html($stats['trends']['last_7_days']['study_hours']); ?>h <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-s-fw-500">focused</span></span>
                                    <span class="cnm-s-fs-11px cnm-s-c-text-secondary cnm-u-block cnm-u-mt-1">Score: <?php echo esc_html($stats['trends']['last_7_days']['avg_score']); ?>%</span>
                                </div>
                                <div class="cnm-s-bg-rgba-0-0-0-0p15 cnm-s-b-1px-solid-rgba-255-255-255-0p03 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-u-text-10 cnm-s-tt-uppercase cnm-s-c-text-muted cnm-u-font-bold cnm-u-block cnm-u-mb-2">Last 30 Days</span>
                                    <span class="cnm-s-fw-800 cnm-s-fs-18px cnm-s-c-white cnm-u-block"><?php echo esc_html($stats['trends']['last_30_days']['sessions']); ?> <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-s-fw-500">sessions</span></span>
                                    <span class="cnm-u-font-bold cnm-s-fs-13px cnm-s-c-primary-gold cnm-u-block cnm-u-mt-1"><?php echo esc_html($stats['trends']['last_30_days']['study_hours']); ?>h <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-s-fw-500">focused</span></span>
                                    <span class="cnm-s-fs-11px cnm-s-c-text-secondary cnm-u-block cnm-u-mt-1">Score: <?php echo esc_html($stats['trends']['last_30_days']['avg_score']); ?>%</span>
                                </div>
                            </div>
                        </div>

                        <!-- Readiness Integration -->
                        <div class="cnm-card cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-24px cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-s-bl-4px-solid-primary-purple">
                            <div class="cnm-u-flex cnm-u-gap-3 cnm-u-items-start">
                                <span class="cnm-s-fs-22px cnm-s-lh-1">⚙️</span>
                                <div>
                                    <h4 class="cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-primary-purple cnm-s-m-0-0-6px-0 cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Readiness Score Integration</h4>
                                    <p class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-m-0 cnm-s-lh-1p5">
                                        Your focus performance averages contribute to the <strong>Focus Component (15% Weight)</strong>. Keep your scores high to maximize readiness!
                                    </p>
                                    <p class="cnm-s-fs-11px cnm-s-c-text-muted cnm-u-mt-2 cnm-s-lh-1p5">
                                        Readiness calculations automatically run upon completed sessions.
                                    </p>
                                </div>
                            </div>
                            <div class="cnm-u-mt-4 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-s-bg-rgba-0-0-0-0p15 cnm-s-p-12px-18px cnm-s-rad-8px cnm-s-b-1px-solid-rgba-255-255-255-0p03">
                                <span class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-font-semi">Focus Component Current</span>
                                <strong class="cnm-s-fs-18px cnm-s-c-primary-purple"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : esc_html($stats['avg_focus_score']) . '%'; ?></strong>
                            </div>
                        </div>
                    </div>

                    <!-- Row 4: Subject Analytics rankings and milestones -->
                    <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-320px-1fr cnm-u-gap-6 cnm-u-mb-6">
                        <!-- Subject rankings -->
                        <div class="cnm-card cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-24px">
                            <h3 class="cnm-s-fs-15px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-16px-0 cnm-s-bb-1px-solid-rgba-255-255-255-0p04 cnm-s-pb-8px">Subject Focus Strength</h3>
                            <?php if (empty($stats['subject_rankings'])) : ?>
                                <p class="cnm-s-fs-12px cnm-s-c-text-muted cnm-u-text-center cnm-s-p-32px-0">No subject-specific focus data available.</p>
                            <?php else : ?>
                                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                                    <?php foreach ($stats['subject_rankings'] as $idx => $sr) : ?>
                                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bg-rgba-255-255-255-0p015 cnm-s-b-1px-solid-rgba-255-255-255-0p04 cnm-s-rad-8px cnm-s-p-12px-16px">
                                            <div>
                                                <strong class="cnm-s-c-white cnm-s-fs-13px"><?php echo esc_html($sr['name']); ?></strong>
                                                <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-u-block cnm-s-mt-2px"><?php echo esc_html($sr['sessions']); ?> sessions • <?php echo esc_html($sr['hours']); ?>h study</span>
                                            </div>
                                            <div class="cnm-u-text-right">
                                                <strong class="cnm-s-c-primary-gold cnm-s-fs-14px"><?php echo esc_html($sr['avg_score']); ?>%</strong>
                                                <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-u-block cnm-s-mt-2px">Focus score</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Focus Milestones (Medals) -->
                        <div class="cnm-card cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-24px">
                            <h3 class="cnm-s-fs-15px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-16px-0 cnm-s-bb-1px-solid-rgba-255-255-255-0p04 cnm-s-pb-8px">Focus Milestones</h3>
                            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                                <?php foreach ($stats['milestones'] as $m) : ?>
                                    <?php
                                    $badgeBg = $m['unlocked'] ? 'rgba(245, 158, 11, 0.08)' : 'rgba(255,255,255,0.02)';
                                    $badgeBorder = $m['unlocked'] ? '1px solid rgba(245, 158, 11, 0.3)' : '1px solid rgba(255,255,255,0.05)';
                                    $badgeColor = $m['unlocked'] ? 'var(--primary-gold)' : 'var(--text-muted)';
                                    $titleColor = $m['unlocked'] ? '#fff' : 'var(--text-muted)';
                                    ?>
                                    <div style="background: <?php echo esc_attr($badgeBg); ?>; border: <?php echo esc_attr($badgeBorder); ?>; border-radius: 8px; padding: 12px; display: flex; align-items: flex-start; gap: 12px;">
                                        <span style="font-size: 20px; color: <?php echo esc_attr($badgeColor); ?>; line-height: 1;"><?php echo $m['unlocked'] ? '🏆' : '🔒'; ?></span>
                                        <div>
                                            <h4 style="font-size: 12.5px; font-weight: 700; color: <?php echo esc_attr($titleColor); ?>; margin: 0;"><?php echo esc_html($m['title']); ?></h4>
                                            <p class="cnm-s-fs-11px cnm-s-c-text-muted cnm-u-mt-1 cnm-s-lh-1p3"><?php echo esc_html($m['desc']); ?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Detailed Focus Session Logs -->
                    <div class="cnm-card cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-0 cnm-s-ov-hidden cnm-u-mb-6">
                        <div class="cnm-s-p-20px cnm-s-bb-1px-solid-border-color cnm-s-bg-rgba-255-255-255-0p015">
                            <h3 class="cnm-s-fs-15px cnm-s-fw-800 cnm-s-c-white cnm-u-m-0">Session History Logs</h3>
                        </div>
                        <div id="focus-history-table-container"></div>
                        <div id="focus-history-pagination" class="cnm-u-hidden cnm-s-p-12px-20px cnm-s-bt-1px-solid-border-color cnm-s-bg-rgba-0-0-0-0p15"></div>
                    </div>

                    <!-- Edit Focus Session Modal -->
                    <div id="editFocusModal" class="cnm-u-hidden cnm-s-pos-fixed cnm-s-inset-0 cnm-s-bg-rgba-0-0-0-0p85 cnm-s-z-10000 cnm-u-justify-center cnm-u-items-center cnm-s-p-16px">
                        <div class="cnm-card cnm-u-w-full cnm-s-maxw-480px cnm-s-bg-surface-track cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-24px cnm-s-bs-border-box">
                            <h3 class="cnm-s-c-white cnm-s-fs-16px cnm-s-fw-800 cnm-s-m-0-0-16px-0">Edit Study Session</h3>
                            <input type="hidden" id="edit-session-id">
                            
                            <div class="cnm-u-mb-4">
                                <label class="cnm-u-block cnm-s-fs-12px cnm-s-c-text-secondary cnm-s-mb-6px cnm-u-font-semi">Self Rating</label>
                                <div id="edit-stars-container" class="cnm-u-flex cnm-u-gap-2 cnm-s-fs-28px cnm-s-lh-1">
                                    <span onclick="setEditRating(1)" class="cnm-u-cursor-pointer cnm-s-us-none">☆</span>
                                    <span onclick="setEditRating(2)" class="cnm-u-cursor-pointer cnm-s-us-none">☆</span>
                                    <span onclick="setEditRating(3)" class="cnm-u-cursor-pointer cnm-s-us-none">☆</span>
                                    <span onclick="setEditRating(4)" class="cnm-u-cursor-pointer cnm-s-us-none">☆</span>
                                    <span onclick="setEditRating(5)" class="cnm-u-cursor-pointer cnm-s-us-none">☆</span>
                                </div>
                            </div>

                            <div class="cnm-u-mb-5">
                                <label class="cnm-u-block cnm-s-fs-12px cnm-s-c-text-secondary cnm-s-mb-6px cnm-u-font-semi">Notes & Reflections</label>
                                <textarea id="edit-session-notes" rows="4" class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-6px cnm-s-c-white cnm-s-p-10px cnm-s-fs-13px cnm-s-resize-vertical cnm-s-bs-border-box cnm-s-ff-inherit cnm-s-out-none"></textarea>
                            </div>

                            <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-3">
                                <button onclick="closeEditFocusModal()" class="cnm-s-bg-rgba-255-255-255-0p05 cnm-s-c-white cnm-s-b-1px-solid-border-color cnm-s-p-8px-16px cnm-s-fs-13px cnm-u-cursor-pointer cnm-s-rad-6px cnm-u-font-semi">Cancel</button>
                                <button onclick="submitEditFocus()" class="cnm-s-bg-primary-gold cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-8px-16px cnm-s-fs-13px cnm-u-cursor-pointer cnm-s-rad-6px cnm-u-font-semi">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>
</div>

<script>
// Switch between Focus Timer and Focus Insights tabs
function switchRefocusTab(tabName) {
    const tabTimer = document.getElementById('refocus-timer-tab-content');
    const tabInsights = document.getElementById('refocus-insights-tab-content');
    const btnTimer = document.getElementById('tab-btn-timer');
    const btnInsights = document.getElementById('tab-btn-insights');

    if (tabName === 'timer') {
        tabTimer.style.display = 'block';
        tabInsights.style.display = 'none';
        btnTimer.style.color = 'var(--primary-gold)';
        btnTimer.style.borderBottomColor = 'var(--primary-gold)';
        btnTimer.style.fontWeight = '800';
        btnInsights.style.color = 'var(--text-muted)';
        btnInsights.style.borderBottomColor = 'transparent';
        btnInsights.style.fontWeight = '700';
    } else {
        tabTimer.style.display = 'none';
        tabInsights.style.display = 'block';
        btnTimer.style.color = 'var(--text-muted)';
        btnTimer.style.borderBottomColor = 'transparent';
        btnTimer.style.fontWeight = '700';
        btnInsights.style.color = 'var(--primary-gold)';
        btnInsights.style.borderBottomColor = 'var(--primary-gold)';
        btnInsights.style.fontWeight = '800';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const allTopics = <?php echo json_encode($topics); ?>;
    const allSubTopics = <?php echo json_encode($sub_topics); ?>;

    const subjectSelect = document.getElementById('subject_id');
    const topicSelect = document.getElementById('topic_id');
    const subTopicSelect = document.getElementById('sub_topic_id');

    // Cascading Dropdowns filters
    window.filterTopics = function() {
        const subjectId = parseInt(subjectSelect.value);
        topicSelect.innerHTML = '<option value="">-- Choose Topic --</option>';
        subTopicSelect.innerHTML = '<option value="">-- Choose Sub-Topic --</option>';

        if (!subjectId) return;

        const filtered = allTopics.filter(t => parseInt(t.subject_id) === subjectId);
        filtered.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.topic_id;
            opt.textContent = t.topic_name;
            topicSelect.appendChild(opt);
        });
    };

    window.filterSubTopics = function() {
        const topicId = parseInt(topicSelect.value);
        subTopicSelect.innerHTML = '<option value="">-- Choose Sub-Topic --</option>';

        if (!topicId) return;

        const filtered = allSubTopics.filter(s => parseInt(s.topic_id) === topicId);
        filtered.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.sub_topic_id;
            opt.textContent = s.sub_topic_name;
            subTopicSelect.appendChild(opt);
        });
    };

    // Pomodoro Timer Mechanics
    let targetDuration = 1500; // default 25 mins
    let actualDuration = 0;
    let pauseCount = 0;
    let distractionCount = 0;
    let remainingSeconds = 1500;
    let timerInterval = null;
    let sessionState = 'setup'; // setup, running, paused, rating, break
    let isBreakPhase = false;
    let selfRatingValue = 5;
    let tabSwitchCount = 0;
    let windowBlurCount = 0;
    let totalPauseDuration = 0;
    let pauseStartTime = null;

    window.setDurationPreset = function(seconds, btn) {
        // Clear active classes and inline overrides
        document.querySelectorAll('.preset-btn').forEach(b => {
            b.classList.remove('active');
            b.style.background = 'rgba(255,255,255,0.05)';
            b.style.color = '#fff';
        });
        if (btn) {
            btn.classList.add('active');
            btn.style.background = 'var(--primary-gold)';
            btn.style.color = '#000';
        }

        document.getElementById('custom_duration').value = '';
        targetDuration = seconds;
        remainingSeconds = seconds;
        updateTimerDisplay();
    };

    window.setCustomDuration = function(input) {
        document.querySelectorAll('.preset-btn').forEach(b => {
            b.classList.remove('active');
            b.style.background = 'rgba(255,255,255,0.05)';
            b.style.color = '#fff';
        });
        const mins = parseInt(input.value) || 0;
        if (mins > 0) {
            targetDuration = mins * 60;
            remainingSeconds = targetDuration;
            updateTimerDisplay();
        }
    };

    function updateTimerDisplay() {
        const m = Math.floor(remainingSeconds / 60).toString().padStart(2, '0');
        const s = (remainingSeconds % 60).toString().padStart(2, '0');
        document.getElementById('timer-display-time').textContent = `${m}:${s}`;
        document.title = `[${m}:${s}] REFOCUS`;

        // Progress ring calculations
        const ring = document.getElementById('timer-progress-ring');
        if (ring) {
            const total = isBreakPhase ? 300 : targetDuration;
            const offset = (remainingSeconds / total) * 691;
            ring.style.strokeDashoffset = offset;
        }
    }

    function calculateFocusScore() {
        const base = 100;
        const score = base + (pauseCount * -3) + (distractionCount * -5);
        return Math.max(0, Math.min(100, score));
    }

    window.startFocusSession = function() {
        if (!subjectSelect.value || !topicSelect.value || !subTopicSelect.value) {
            if (window.CNMUI) window.CNMUI.toast('Please select Subject, Topic and Sub-topic to start.', 'warning');
            return;
        }

        actualDuration = 0;
        pauseCount = 0;
        distractionCount = 0;
        remainingSeconds = targetDuration;
        isBreakPhase = false;

        document.getElementById('stat-distractions').textContent = '0';
        document.getElementById('stat-pauses').textContent = '0';
        document.getElementById('stat-focus-score').textContent = '100';

        document.getElementById('view-setup').style.display = 'none';
        document.getElementById('view-timer').style.display = 'flex';
        sessionState = 'running';

        updateTimerDisplay();
        startTimerLoop();
        startHeartbeatSync();
    };

    function startTimerLoop() {
        clearInterval(timerInterval);
        timerInterval = setInterval(() => {
            if (sessionState === 'running') {
                remainingSeconds--;
                if (!isBreakPhase) {
                    actualDuration++;
                }

                updateTimerDisplay();

                if (remainingSeconds <= 0) {
                    clearInterval(timerInterval);
                    if (isBreakPhase) {
                        endBreak();
                    } else {
                        endFocusSession();
                    }
                }
            }
        }, 1000);
    }

    window.logDistraction = function() {
        distractionCount++;
        document.getElementById('stat-distractions').textContent = distractionCount;
        document.getElementById('stat-focus-score').textContent = calculateFocusScore();

        // Warning flash effect
        const ring = document.getElementById('timer-progress-ring');
        if (ring) {
            ring.style.stroke = '#f43f5e';
            setTimeout(() => {
                ring.style.stroke = 'var(--primary-gold)';
            }, 500);
        }
    };

    window.togglePauseResume = function() {
        const btn = document.getElementById('btn-pause-resume');
        if (sessionState === 'running') {
            sessionState = 'paused';
            pauseCount++;
            pauseStartTime = Date.now();
            document.getElementById('stat-pauses').textContent = pauseCount;
            document.getElementById('stat-focus-score').textContent = calculateFocusScore();
            btn.textContent = 'Resume';
            btn.style.background = 'var(--primary-emerald)';
            startHeartbeatSync();
        } else if (sessionState === 'paused') {
            sessionState = 'running';
            if (pauseStartTime) {
                totalPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
                pauseStartTime = null;
            }
            btn.textContent = 'Pause';
            btn.style.background = 'var(--primary-gold)';
            startHeartbeatSync();
        }
    };

    window.cancelSession = async function() {
        const confirmed = window.CNMUI
            ? await window.CNMUI.confirm('Are you sure you want to discard this focus study session? Progress will not be saved.', {
                title: 'Discard Focus Session',
                confirmText: 'Discard Session',
                cancelText: 'Keep Studying',
                danger: true
            })
            : false;
        if (confirmed) {
            resetTimerWorkspace();
        }
    };

    function endFocusSession() {
        sessionState = 'rating';
        clearInterval(timerInterval);
        
        const minsTotal = Math.floor(targetDuration / 60);
        document.getElementById('rating-explanation-text').innerHTML = `Awesome job! You completed a <strong>${minsTotal} minutes</strong> focus session with <strong>${distractionCount} distractions</strong>.`;
        
        document.getElementById('view-timer').style.display = 'none';
        document.getElementById('view-rating').style.display = 'flex';
        
        setRatingValue(5);
    }

    window.setRatingValue = function(rating) {
        selfRatingValue = rating;
        const stars = document.querySelectorAll('.star-btn');
        stars.forEach((btn, idx) => {
            if (idx < rating) {
                btn.innerHTML = '★';
                btn.style.color = 'var(--primary-gold)';
                btn.style.transform = 'scale(1.15)';
            } else {
                btn.innerHTML = '☆';
                btn.style.color = 'rgba(255,255,255,0.15)';
                btn.style.transform = 'scale(1)';
            }
        });
    };

    window.submitSessionTelemetry = function() {
        const btn = document.getElementById('btn-submit-telemetry');
        btn.disabled = true;
        btn.textContent = 'Saving Telemetry...';

        let tempPauseDuration = totalPauseDuration;
        if (sessionState === 'paused' && pauseStartTime) {
            tempPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
        }

        const payload = {
            subject_id: parseInt(subjectSelect.value),
            topic_id: parseInt(topicSelect.value) || 0,
            sub_topic_id: parseInt(subTopicSelect.value) || 0,
            duration_seconds: actualDuration,
            planned_duration_seconds: targetDuration,
            pause_count: pauseCount,
            distraction_count: distractionCount,
            self_rating: selfRatingValue,
            notes: document.getElementById('notes').value,
            tab_switch_count: tabSwitchCount,
            window_blur_count: windowBlurCount,
            total_pause_duration: tempPauseDuration
        };

        fetch('/wp-json/cnm-dashboard/v1/refocus/session', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            },
            body: JSON.stringify(payload)
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Telemetry sync failed.');
            }
            return response.json();
        })
        .then(data => {
            // Success, switch to Break view
            document.getElementById('view-rating').style.display = 'none';
            document.getElementById('view-break').style.display = 'flex';
            sessionState = 'running';
            isBreakPhase = true;
            remainingSeconds = 300; // 5 minute rest break
            btn.disabled = false;
            btn.textContent = 'Sync Focus Telemetry';
            updateTimerDisplay();
            startTimerLoop();
        })
        .catch(err => {
            if (window.CNMUI) window.CNMUI.toast(err.message || 'Could not sync focus telemetry.', 'error');
            btn.disabled = false;
            btn.textContent = 'Sync Focus Telemetry';
        });
    };

    window.skipBreak = function() {
        clearInterval(timerInterval);
        resetTimerWorkspace();
    };

    function endBreak() {
        if (window.CNMUI) window.CNMUI.toast('Break phase completed! Time to refocus.', 'info');
        resetTimerWorkspace();
    }

    function resetTimerWorkspace() {
        clearActiveSession();
        clearInterval(timerInterval);
        sessionState = 'setup';
        isBreakPhase = false;
        
        document.getElementById('view-timer').style.display = 'none';
        document.getElementById('view-rating').style.display = 'none';
        document.getElementById('view-break').style.display = 'none';
        document.getElementById('view-setup').style.display = 'block';

        // Reset display values
        targetDuration = 1500;
        remainingSeconds = 1500;
        document.getElementById('notes').value = '';
        document.title = 'REFOCUS Timer - CNM Student OS';
        
        // Reset preset buttons active states
        document.querySelectorAll('.preset-btn').forEach((b, idx) => {
            b.classList.remove('active');
            if (idx === 0) {
                b.classList.add('active');
                b.style.background = 'var(--primary-gold)';
                b.style.color = '#000';
            } else {
                b.style.background = 'rgba(255,255,255,0.05)';
                b.style.color = '#fff';
            }
        });
        document.getElementById('custom_duration').value = '';
        
        updateTimerDisplay();
    }

    // Dynamic History Loader and Pagination Functions
    function escapeJs(str) {
        return str ? str.replace(/'/g, "\\'").replace(/\n/g, "\\n").replace(/\r/g, "") : '';
    }

    window.cnmFocusPageChange = function(page) {
        loadRefocusHistory(page);
    };

    window.loadRefocusHistory = function(page = 1) {
        const container = document.getElementById('focus-history-table-container');
        if (!container) return;

        container.innerHTML = '<p class="cnm-u-text-center cnm-s-c-text-muted cnm-s-p-24px">Loading session history...</p>';

        fetch(`/wp-json/cnm-dashboard/v1/refocus/history?page=${page}&limit=10`, {
            headers: {
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            }
        })
        .then(res => {
            if (!res.ok) throw new Error('Could not fetch history.');
            return res.json();
        })
        .then(res => {
            const history = res.data || [];
            const pag = res.pagination || { current_page: 1, total_pages: 1 };

            if (history.length === 0) {
                container.innerHTML = '<p class="cnm-s-fs-12px cnm-s-c-text-muted cnm-u-text-center cnm-s-p-48px-0">No completed study blocks logged yet.</p>';
                document.getElementById('focus-history-pagination').style.display = 'none';
                return;
            }

            let html = `
                <div class="cnm-s-ovx-auto cnm-u-w-full">
                    <table class="cnm-u-w-full cnm-s-border-collapse-collapse cnm-s-ta-left cnm-s-fs-12p5px">
                        <thead class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-bb-1px-solid-border-color">
                            <tr>
                                <th class="cnm-s-p-12px-18px cnm-s-c-text-muted cnm-u-text-10 cnm-s-tt-uppercase cnm-u-font-bold cnm-s-ls-0p5px-2">Date</th>
                                <th class="cnm-s-p-12px-18px cnm-s-c-text-muted cnm-u-text-10 cnm-s-tt-uppercase cnm-u-font-bold cnm-s-ls-0p5px-2">Topic Concept</th>
                                <th class="cnm-s-p-12px-18px cnm-s-c-text-muted cnm-u-text-10 cnm-s-tt-uppercase cnm-u-font-bold cnm-s-ls-0p5px-2">Duration (Actual / Target)</th>
                                <th class="cnm-s-p-12px-18px cnm-s-c-text-muted cnm-u-text-10 cnm-s-tt-uppercase cnm-u-font-bold cnm-s-ls-0p5px-2">Focus Score</th>
                                <th class="cnm-s-p-12px-18px cnm-s-c-text-muted cnm-u-text-10 cnm-s-tt-uppercase cnm-u-font-bold cnm-s-ls-0p5px-2">Self Rating</th>
                                <th class="cnm-s-p-12px-18px cnm-s-c-text-muted cnm-u-text-10 cnm-s-tt-uppercase cnm-u-font-bold cnm-s-ls-0p5px-2 cnm-u-text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
            `;

            history.forEach(row => {
                const dateObj = new Date(row.completedAt.replace(/-/g, '/'));
                const dateStr = dateObj.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                const parsedRating = (row.selfRating !== null && row.selfRating !== undefined && row.selfRating !== '') ? Number(row.selfRating) : NaN;
                const hasRating = Number.isInteger(parsedRating) && parsedRating >= 1 && parsedRating <= 5;
                const stars = hasRating
                    ? ('★'.repeat(parsedRating) + '☆'.repeat(5 - parsedRating))
                    : '<span class="cnm-s-c-text-muted cnm-s-fs-12px">Unrated</span>';
                const editRatingArg = hasRating ? parsedRating : 'null';

                html += `
                    <tr class="cnm-s-bb-1px-solid-border-color cnm-s-bg-rgba-255-255-255-0p002 cnm-s-tr-background-0p15s">
                        <td class="cnm-s-p-14px-18px cnm-s-c-white cnm-u-font-semi">
                            ${dateStr}
                        </td>
                        <td class="cnm-s-p-14px-18px">
                            <strong class="cnm-s-c-white cnm-u-block cnm-s-fs-13px">${row.subTopicName || 'Concept'}</strong>
                            <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-u-mt-1 cnm-u-block cnm-u-font-semi">
                                ${row.subjectName} • ${row.topicName}
                            </span>
                        </td>
                        <td class="cnm-s-p-14px-18px cnm-s-c-white">
                            ${Math.round(row.durationSeconds / 60)} Min <span class="cnm-s-fs-11px cnm-s-c-text-muted">/ ${Math.round(row.plannedDurationSeconds / 60)} Min</span>
                        </td>
                        <td class="cnm-s-p-14px-18px">
                            <strong class="cnm-s-c-primary-gold cnm-s-fs-13px">${Math.round(row.focusRatio * 100)}%</strong>
                        </td>
                        <td class="cnm-s-p-14px-18px cnm-s-c-primary-gold cnm-s-fs-14px">
                            ${stars}
                        </td>
                        <td class="cnm-s-p-14px-18px cnm-u-text-right cnm-u-flex cnm-u-gap-2 cnm-u-justify-end cnm-u-items-center">
                            <button onclick="openEditFocusModal(${row.sessionId}, '${escapeJs(row.notes)}', ${editRatingArg})" title="Edit" class="cnm-s-bg-none cnm-s-b-none cnm-s-c-primary-gold cnm-u-cursor-pointer cnm-s-fs-14px">✏️</button>
                            <button onclick="deleteFocusSession(${row.sessionId})" title="Delete" class="cnm-s-bg-none cnm-s-b-none cnm-s-c-error-text cnm-u-cursor-pointer cnm-s-fs-14px">🗑️</button>
                        </td>
                    </tr>
                `;
            });

            html += `
                        </tbody>
                    </table>
                </div>
            `;
            container.innerHTML = html;

            // Render Pagination
            window.cnmRenderPagination('focus-history-pagination', pag.current_page, pag.total_pages, 'cnmFocusPageChange');
        })
        .catch(err => {
            container.innerHTML = `<p class="cnm-u-text-center cnm-u-text-error cnm-s-p-24px">Failed to load session history: ${err.message}</p>`;
        });
    };

    let editSelfRating = null;
    window.openEditFocusModal = function(id, notes, rating) {
        document.getElementById('edit-session-id').value = id;
        document.getElementById('edit-session-notes').value = notes;
        setEditRating((rating !== null && rating !== undefined && Number(rating) >= 1 && Number(rating) <= 5) ? Number(rating) : null);
        document.getElementById('editFocusModal').style.display = 'flex';
    };

    window.closeEditFocusModal = function() {
        document.getElementById('editFocusModal').style.display = 'none';
    };

    window.setEditRating = function(rating) {
        const valid = (rating !== null && rating !== undefined && Number(rating) >= 1 && Number(rating) <= 5) ? Number(rating) : null;
        editSelfRating = valid;
        const spans = document.querySelectorAll('#edit-stars-container span');
        spans.forEach((span, idx) => {
            if (valid !== null && idx < valid) {
                span.innerHTML = '★';
                span.style.color = 'var(--primary-gold)';
            } else {
                span.innerHTML = '☆';
                span.style.color = 'rgba(255,255,255,0.15)';
            }
        });
    };

    window.submitEditFocus = function() {
        const id = document.getElementById('edit-session-id').value;
        const notes = document.getElementById('edit-session-notes').value;

        fetch('/wp-json/cnm-dashboard/v1/refocus/session/edit', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            },
            body: JSON.stringify({
                session_id: id,
                notes: notes,
                self_rating: editSelfRating
            })
        })
        .then(res => {
            if (!res.ok) throw new Error('Failed to update session.');
            return res.json();
        })
        .then(() => {
            closeEditFocusModal();
            loadRefocusHistory(1);
        })
        .catch(err => {
            if (window.CNMUI) window.CNMUI.toast(err.message || 'Failed to update session.', 'error');
        });
    };

    window.deleteFocusSession = async function(id) {
        const confirmed = window.CNMUI
            ? await window.CNMUI.confirm('Are you sure you want to delete this study session?', {
                title: 'Delete Study Session',
                confirmText: 'Delete Session',
                cancelText: 'Cancel',
                danger: true
            })
            : false;
        if (!confirmed) return;

        fetch('/wp-json/cnm-dashboard/v1/refocus/session/delete', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            },
            body: JSON.stringify({ session_id: id })
        })
        .then(res => {
            if (!res.ok) throw new Error('Failed to delete session.');
            return res.json();
        })
        .then(() => {
            loadRefocusHistory(1);
        })
        .catch(err => {
            if (window.CNMUI) window.CNMUI.toast(err.message || 'Failed to delete session.', 'error');
        });
    };

    let syncInterval = null;

    function startHeartbeatSync() {
        if (syncInterval) clearInterval(syncInterval);
        
        let intervalMs = 5000;
        if (document.hidden || document.visibilityState === 'hidden') {
            intervalMs = 60000;
        } else if (sessionState === 'paused' || sessionState === 'setup') {
            intervalMs = 20000;
        }

        syncInterval = setInterval(() => {
            if (sessionState === 'running' || sessionState === 'paused') {
                syncActiveSession();
            }
        }, intervalMs);
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            tabSwitchCount++;
        }
        startHeartbeatSync();
    });

    window.addEventListener('blur', () => {
        windowBlurCount++;
    });

    function syncActiveSession() {
        let tempPauseDuration = totalPauseDuration;
        if (sessionState === 'paused' && pauseStartTime) {
            tempPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
        }

        const payload = {
            subject_id: parseInt(subjectSelect.value),
            topic_id: parseInt(topicSelect.value) || 0,
            sub_topic_id: parseInt(subTopicSelect.value) || 0,
            target_duration: targetDuration,
            remaining_seconds: remainingSeconds,
            actual_duration: actualDuration,
            pause_count: pauseCount,
            distraction_count: distractionCount,
            session_state: sessionState,
            notes: document.getElementById('notes').value,
            is_break_phase: isBreakPhase ? 1 : 0,
            tab_switch_count: tabSwitchCount,
            window_blur_count: windowBlurCount,
            total_pause_duration: tempPauseDuration
        };

        fetch('/wp-json/cnm-dashboard/v1/refocus/session/sync', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            },
            body: JSON.stringify(payload)
        }).catch(err => console.error('Heartbeat sync failed:', err));
    }

    function clearActiveSession() {
        if (syncInterval) clearInterval(syncInterval);
        fetch('/wp-json/cnm-dashboard/v1/refocus/session/active', {
            method: 'DELETE',
            headers: {
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            }
        }).catch(err => console.error('Clear sync failed:', err));
    }

    function checkForActiveSession() {
        fetch('/wp-json/cnm-dashboard/v1/refocus/session/active', {
            method: 'GET',
            headers: {
                'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
            }
        })
        .then(res => {
            if (res.status === 200) {
                return res.json();
            }
            return null;
        })
        .then(data => {
            if (data) {
                subjectSelect.value = data.subject_id;
                subjectSelect.dispatchEvent(new Event('change'));

                setTimeout(() => {
                    if (data.topic_id) {
                        topicSelect.value = data.topic_id;
                        topicSelect.dispatchEvent(new Event('change'));
                    }
                    setTimeout(() => {
                        if (data.sub_topic_id) {
                            subTopicSelect.value = data.sub_topic_id;
                        }
                    }, 100);
                }, 100);

                targetDuration = parseInt(data.target_duration);
                remainingSeconds = parseInt(data.remaining_seconds);
                actualDuration = parseInt(data.actual_duration);
                pauseCount = parseInt(data.pause_count);
                distractionCount = parseInt(data.distraction_count);
                sessionState = data.session_state;
                isBreakPhase = data.is_break_phase == 1;
                document.getElementById('notes').value = data.notes || '';
                tabSwitchCount = parseInt(data.tab_switch_count) || 0;
                windowBlurCount = parseInt(data.window_blur_count) || 0;
                totalPauseDuration = parseInt(data.total_pause_duration) || 0;

                document.getElementById('stat-distractions').textContent = distractionCount;
                document.getElementById('stat-pauses').textContent = pauseCount;
                document.getElementById('stat-focus-score').textContent = calculateFocusScore();

                document.getElementById('view-setup').style.display = 'none';
                if (isBreakPhase) {
                    document.getElementById('view-break').style.display = 'flex';
                } else {
                    document.getElementById('view-timer').style.display = 'flex';
                }

                updateTimerDisplay();
                startTimerLoop();
                startHeartbeatSync();
            }
        });
    }

    window.addEventListener('beforeunload', () => {
        if (sessionState === 'running' || sessionState === 'paused') {
            let tempPauseDuration = totalPauseDuration;
            if (sessionState === 'paused' && pauseStartTime) {
                tempPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
            }

            const payload = {
                subject_id: parseInt(subjectSelect.value),
                topic_id: parseInt(topicSelect.value) || 0,
                sub_topic_id: parseInt(subTopicSelect.value) || 0,
                target_duration: targetDuration,
                remaining_seconds: remainingSeconds,
                actual_duration: actualDuration,
                pause_count: pauseCount,
                distraction_count: distractionCount,
                session_state: sessionState,
                notes: document.getElementById('notes').value,
                is_break_phase: isBreakPhase ? 1 : 0,
                tab_switch_count: tabSwitchCount,
                window_blur_count: windowBlurCount,
                total_pause_duration: tempPauseDuration
            };

            fetch('/wp-json/cnm-dashboard/v1/refocus/session/sync', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                },
                body: JSON.stringify(payload),
                keepalive: true
            });
        }
    });

    // Initial load
    loadRefocusHistory(1);
    checkForActiveSession();
});
</script>
