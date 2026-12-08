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
            <div class="cnm-container py-8 max-w-5xl mx-auto" style="padding: 32px 16px;">
                <!-- Page Header -->
                <div class="mb-8" style="margin-bottom: 24px;">
                    <h1 class="text-3xl font-black text-white tracking-tight" style="font-size: 32px; font-weight: 900; color: #fff; margin: 0; display: flex; align-items: center; gap: 12px;">
                        <span style="background: linear-gradient(135deg, var(--primary-gold), var(--primary-purple)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">REFOCUS</span>
                        <span style="font-size: 14px; background: rgba(139, 92, 246, 0.15); border: 1px solid rgba(139, 92, 246, 0.3); color: #c084fc; padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase;">Study Session Tracker</span>
                    </h1>
                    <p style="color: var(--text-muted); font-size: 14px; margin-top: 6px;">Calibrate your focus ratios, block cognitive distractions, and feed the Readiness Engine with real-time study telemetry.</p>
                </div>

                <!-- Tabs Navigation Bar -->
                <div style="display: flex; gap: 8px; border-bottom: 1px solid rgba(255,255,255,0.06); padding-bottom: 12px; margin-bottom: 24px;">
                    <button type="button" id="tab-btn-timer" class="refocus-tab-btn active" onclick="switchRefocusTab('timer')" style="background: none; border: none; padding: 8px 16px; color: var(--primary-gold); font-size: 14px; font-weight: 800; cursor: pointer; border-bottom: 2px solid var(--primary-gold); transition: all 0.2s; outline: none;">
                        Focus Timer
                    </button>
                    <button type="button" id="tab-btn-insights" class="refocus-tab-btn" onclick="switchRefocusTab('insights')" style="background: none; border: none; padding: 8px 16px; color: var(--text-muted); font-size: 14px; font-weight: 700; cursor: pointer; border-bottom: 2px solid transparent; transition: all 0.2s; outline: none;">
                        Focus Insights
                    </button>
                </div>

                <!-- TAB CONTENT: TIMER WORKSPACE -->
                <div id="refocus-timer-tab-content">
                    <div style="display: grid; grid-template-columns: 1fr; gap: 24px; min-height: 500px;">
                        <!-- MAIN WORKSPACE CONTAINER -->
                        <div id="workspace-card" class="cnm-card" style="background: rgba(30, 41, 59, 0.35); border: 1px solid var(--border-color); border-radius: 16px; padding: 32px; backdrop-filter: blur(20px); position: relative; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                            
                            <!-- SETUP STATE VIEW -->
                            <div id="view-setup" style="width: 100%; max-w-md; transition: opacity 0.3s ease;">
                                <h2 style="font-size: 18px; font-weight: 700; color: #fff; margin-bottom: 20px; text-align: center;">Set Up Your Study Session</h2>
                                
                                <form id="refocus-setup-form" onsubmit="event.preventDefault(); startFocusSession();" style="display: flex; flex-direction: column; gap: 16px;">
                                    <!-- Subject Selector -->
                                    <div>
                                        <label for="subject_id" style="display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px;">Select Subject *</label>
                                        <select id="subject_id" required onchange="filterTopics()" style="width: 100%; height: 42px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); border-radius: 8px; color: #fff; padding: 0 12px; font-size: 14px; outline: none; transition: border-color 0.2s;">
                                            <option value="">-- Choose Subject --</option>
                                            <?php foreach ($subjects as $s) : ?>
                                                <option value="<?php echo esc_attr($s->subject_id); ?>"><?php echo esc_html($s->subject_name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <!-- Topic Selector -->
                                    <div>
                                        <label for="topic_id" style="display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px;">Select Topic *</label>
                                        <select id="topic_id" required onchange="filterSubTopics()" style="width: 100%; height: 42px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); border-radius: 8px; color: #fff; padding: 0 12px; font-size: 14px; outline: none; transition: border-color 0.2s;">
                                            <option value="">-- Choose Topic --</option>
                                        </select>
                                    </div>

                                    <!-- Sub-Topic Selector -->
                                    <div>
                                        <label for="sub_topic_id" style="display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px;">Select Sub-Topic *</label>
                                        <select id="sub_topic_id" required style="width: 100%; height: 42px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); border-radius: 8px; color: #fff; padding: 0 12px; font-size: 14px; outline: none; transition: border-color 0.2s;">
                                            <option value="">-- Choose Sub-Topic --</option>
                                        </select>
                                    </div>

                                    <!-- Duration Presets -->
                                    <div>
                                        <label style="display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">Session Target Duration</label>
                                        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 12px;">
                                            <button type="button" class="preset-btn active" onclick="setDurationPreset(1500, this)" style="height: 38px; background: rgba(255,255,255,0.05); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; font-size: 12px; cursor: pointer; transition: all 0.2s; font-weight: 700;">25 M</button>
                                            <button type="button" class="preset-btn" onclick="setDurationPreset(2700, this)" style="height: 38px; background: rgba(255,255,255,0.05); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; font-size: 12px; cursor: pointer; transition: all 0.2s; font-weight: 700;">45 M</button>
                                            <button type="button" class="preset-btn" onclick="setDurationPreset(3600, this)" style="height: 38px; background: rgba(255,255,255,0.05); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; font-size: 12px; cursor: pointer; transition: all 0.2s; font-weight: 700;">60 M</button>
                                            <button type="button" class="preset-btn" onclick="setDurationPreset(5400, this)" style="height: 38px; background: rgba(255,255,255,0.05); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; font-size: 12px; cursor: pointer; transition: all 0.2s; font-weight: 700;">90 M</button>
                                        </div>
                                        <input type="number" id="custom_duration" placeholder="Or enter custom minutes..." min="1" max="480" oninput="setCustomDuration(this)" style="width: 100%; height: 42px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); border-radius: 8px; color: #fff; padding: 0 12px; font-size: 14px; outline: none; transition: border-color 0.2s;">
                                    </div>

                                    <!-- Notes -->
                                    <div>
                                        <label for="notes" style="display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px;">Study Notes / Focus Goal</label>
                                        <textarea id="notes" placeholder="What are you focusing on in this block?" style="width: 100%; height: 80px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); border-radius: 8px; color: #fff; padding: 10px 12px; font-size: 14px; outline: none; transition: border-color 0.2s; resize: none;"></textarea>
                                    </div>

                                    <!-- Submit Button -->
                                    <button type="submit" class="cnm-btn cnm-btn-primary" style="height: 46px; border-radius: 8px; font-size: 14px; font-weight: 800; color: #000; text-transform: uppercase; letter-spacing: 0.5px; width: 100%; cursor: pointer; margin-top: 8px; border: none; background: var(--primary-gold);">
                                        Start Study Block
                                    </button>
                                </form>
                            </div>

                            <!-- COUNTDOWN TIMER VIEW -->
                            <div id="view-timer" style="display: none; width: 100%; flex-direction: column; align-items: center; gap: 24px; transition: opacity 0.3s ease;">
                                <!-- Glowing Circle Dial -->
                                <div style="position: relative; width: 260px; height: 260px; display: flex; align-items: center; justify-content: center;">
                                    <svg width="260" height="260" viewBox="0 0 260 260">
                                        <circle cx="130" cy="130" r="110" stroke="rgba(255,255,255,0.03)" stroke-width="8" fill="none"></circle>
                                        <circle id="timer-progress-ring" cx="130" cy="130" r="110" stroke="var(--primary-gold)" stroke-width="8" fill="none" stroke-dasharray="691" stroke-dashoffset="0" stroke-linecap="round" style="transition: stroke-dashoffset 1s linear; transform: rotate(-90deg); transform-origin: 50% 50%; filter: drop-shadow(0 0 6px rgba(245, 158, 11, 0.45));"></circle>
                                    </svg>
                                    <!-- Core timer numerical display -->
                                    <div style="position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                        <span id="timer-display-time" style="font-size: 48px; font-weight: 900; color: #fff; font-family: monospace; letter-spacing: -1px; line-height: 1;">25:00</span>
                                        <span id="timer-display-label" style="font-size: 10px; color: var(--text-muted); text-transform: uppercase; tracking-widest: 1px; margin-top: 6px;">Focus Phase</span>
                                    </div>
                                </div>

                                <!-- Stats Panel -->
                                <div style="display: flex; gap: 32px; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); border-radius: 12px; padding: 12px 32px; justify-content: center; width: 100%; max-w-sm;">
                                    <div style="text-align: center;">
                                        <span id="stat-distractions" style="font-size: 20px; font-weight: 800; color: #f43f5e; display: block;">0</span>
                                        <span style="font-size: 10px; color: var(--text-muted); text-transform: uppercase;">Distractions</span>
                                    </div>
                                    <div style="width: 1px; background: var(--border-color);"></div>
                                    <div style="text-align: center;">
                                        <span id="stat-pauses" style="font-size: 20px; font-weight: 800; color: var(--primary-gold); display: block;">0</span>
                                        <span style="font-size: 10px; color: var(--text-muted); text-transform: uppercase;">Pauses</span>
                                    </div>
                                    <div style="width: 1px; background: var(--border-color);"></div>
                                    <div style="text-align: center;">
                                        <span id="stat-focus-score" style="font-size: 20px; font-weight: 800; color: var(--primary-emerald); display: block;">100</span>
                                        <span style="font-size: 10px; color: var(--text-muted); text-transform: uppercase;">Focus Score</span>
                                    </div>
                                </div>

                                <!-- Actions Controls -->
                                <div style="display: flex; gap: 16px; align-items: center; justify-content: center; width: 100%; max-w-md;">
                                    <button type="button" onclick="logDistraction()" class="cnm-btn" style="height: 44px; padding: 0 20px; background: rgba(244, 63, 94, 0.15); color: #fb7185; border: 1px solid rgba(244, 63, 94, 0.3); border-radius: 8px; font-weight: 800; font-size: 12px; text-transform: uppercase; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s;" onmouseover="this.style.background='rgba(244, 63, 94, 0.25)'" onmouseout="this.style.background='rgba(244, 63, 94, 0.15)'">
                                        ⚠️ Log Distraction
                                    </button>
                                    <button type="button" id="btn-pause-resume" onclick="togglePauseResume()" class="cnm-btn" style="height: 44px; padding: 0 24px; background: var(--primary-gold); color: #000; border: none; border-radius: 8px; font-weight: 800; font-size: 12px; text-transform: uppercase; cursor: pointer; transition: all 0.2s;">
                                        Pause
                                    </button>
                                    <button type="button" onclick="cancelSession()" class="cnm-btn" style="height: 44px; padding: 0 20px; background: rgba(255,255,255,0.05); color: var(--text-muted); border: 1px solid var(--border-color); border-radius: 8px; font-weight: 800; font-size: 12px; text-transform: uppercase; cursor: pointer; transition: all 0.2s;">
                                        Cancel
                                    </button>
                                </div>
                            </div>

                            <!-- SELF RATING / DIALOG LOGGING STATE VIEW -->
                            <div id="view-rating" style="display: none; width: 100%; max-w-md; flex-direction: column; align-items: center; text-align: center; gap: 24px; transition: opacity 0.3s ease;">
                                <div>
                                    <span style="font-size: 40px; display: block; margin-bottom: 8px;">🏆</span>
                                    <h2 style="font-size: 20px; font-weight: 800; color: #fff; margin: 0;">Session Completed!</h2>
                                    <p id="rating-explanation-text" style="font-size: 13px; color: var(--text-muted); margin-top: 8px; line-height: 1.5;"></p>
                                </div>

                                <div>
                                    <span style="font-size: 11px; text-transform: uppercase; color: var(--text-secondary); font-weight: 700; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Rate Your Self-Focus Level</span>
                                    <div style="display: flex; gap: 8px; justify-content: center;">
                                        <button type="button" onclick="setRatingValue(1)" class="star-btn" style="background: none; border: none; font-size: 28px; cursor: pointer; outline: none; transition: transform 0.15s ease;">★</button>
                                        <button type="button" onclick="setRatingValue(2)" class="star-btn" style="background: none; border: none; font-size: 28px; cursor: pointer; outline: none; transition: transform 0.15s ease;">★</button>
                                        <button type="button" onclick="setRatingValue(3)" class="star-btn" style="background: none; border: none; font-size: 28px; cursor: pointer; outline: none; transition: transform 0.15s ease;">★</button>
                                        <button type="button" onclick="setRatingValue(4)" class="star-btn" style="background: none; border: none; font-size: 28px; cursor: pointer; outline: none; transition: transform 0.15s ease;">★</button>
                                        <button type="button" onclick="setRatingValue(5)" class="star-btn" style="background: none; border: none; font-size: 28px; cursor: pointer; outline: none; transition: transform 0.15s ease;">★</button>
                                    </div>
                                </div>

                                <button type="button" id="btn-submit-telemetry" onclick="submitSessionTelemetry()" class="cnm-btn cnm-btn-primary" style="height: 46px; border-radius: 8px; font-size: 14px; font-weight: 800; color: #000; text-transform: uppercase; letter-spacing: 0.5px; width: 100%; cursor: pointer; border: none; background: var(--primary-gold);">
                                    Sync Focus Telemetry
                                </button>
                            </div>

                            <!-- REST BREAK STATE VIEW -->
                            <div id="view-break" style="display: none; width: 100%; max-w-md; flex-direction: column; align-items: center; text-align: center; gap: 24px; transition: opacity 0.3s ease;">
                                <div>
                                    <span style="font-size: 40px; display: block; margin-bottom: 8px;">☕</span>
                                    <h2 style="font-size: 20px; font-weight: 800; color: #fff; margin: 0;">Rest Break</h2>
                                    <p style="font-size: 13px; color: var(--text-muted); margin-top: 8px; line-height: 1.5;">Give your brain a short break to recover. Refocus starts automatically when break ends.</p>
                                </div>

                                <div style="position: relative; width: 200px; height: 200px; display: flex; align-items: center; justify-content: center;">
                                    <svg width="200" height="200" viewBox="0 0 200 200">
                                        <circle cx="100" cy="100" r="80" stroke="rgba(255,255,255,0.03)" stroke-width="6" fill="none"></circle>
                                        <circle id="break-progress-ring" cx="100" cy="100" r="80" stroke="var(--primary-purple)" stroke-width="6" fill="none" stroke-dasharray="502" stroke-dashoffset="0" stroke-linecap="round" style="transition: stroke-dashoffset 1s linear; transform: rotate(-90deg); transform-origin: 50% 50%; filter: drop-shadow(0 0 6px rgba(139, 92, 246, 0.45));"></circle>
                                    </svg>
                                    <div style="position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                        <span id="break-display-time" style="font-size: 36px; font-weight: 900; color: #fff; font-family: monospace; letter-spacing: -0.5px;">05:00</span>
                                        <span style="font-size: 9px; color: var(--text-muted); text-transform: uppercase; tracking-widest: 1px; margin-top: 4px;">Rest Phase</span>
                                    </div>
                                </div>

                                <button type="button" onclick="skipBreak()" class="cnm-btn" style="height: 44px; padding: 0 24px; background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); border-radius: 8px; font-weight: 800; font-size: 12px; text-transform: uppercase; cursor: pointer; transition: all 0.2s;">
                                    Skip Break & Setup Timer
                                </button>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- TAB CONTENT: FOCUS INSIGHTS -->
                <div id="refocus-insights-tab-content" style="display: none;">
                    <!-- KPI Analytics Summaries -->
                    <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 24px; width: 100%;">
                        <!-- Focus Grade Circle -->
                        <div style="text-align: center; padding: 24px; background: rgba(30, 41, 59, 0.25); border-radius: 12px; border: 1px solid var(--border-color); display: flex; flex-direction: column; align-items: center; justify-content: center; min-width: 160px; flex: 1;">
                            <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); font-weight: 800; letter-spacing: 0.5px; margin-bottom: 12px;">Focus Grade</span>
                            <div style="width: 76px; height: 76px; border-radius: 50%; border: 3px solid var(--primary-gold); background: rgba(245, 158, 11, 0.05); display: flex; align-items: center; justify-content: center; box-shadow: 0 0 16px rgba(245, 158, 11, 0.15);">
                                <span style="font-size: 34px; font-weight: 900; color: #fff; line-height: 1;"><?php echo esc_html($stats['focus_grade']); ?></span>
                            </div>
                            <span style="font-size: 11px; color: var(--text-secondary); margin-top: 10px; font-weight: 600;">Overall Level</span>
                        </div>

                        <!-- Current/Longest Streak Card -->
                        <div style="padding: 24px; background: rgba(30, 41, 59, 0.25); border-radius: 12px; border: 1px solid var(--border-color); flex: 1.5; min-width: 200px; display: flex; flex-direction: column; justify-content: center;">
                            <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); font-weight: 800; letter-spacing: 0.5px; margin-bottom: 8px;">Focus Streak</span>
                            <span style="font-size: 26px; font-weight: 900; color: var(--primary-gold); line-height: 1.1;"><?php echo esc_html($stats['current_streak']); ?> <span style="font-size: 13px; color: var(--text-muted); font-weight: 500;">Days Current</span></span>
                            <span style="font-size: 12px; color: var(--text-secondary); margin-top: 8px; font-weight: 600;">Longest Streak: <?php echo esc_html($stats['longest_streak']); ?> days</span>
                        </div>

                        <!-- Deep Work Hours -->
                        <div style="padding: 24px; background: rgba(30, 41, 59, 0.25); border-radius: 12px; border: 1px solid var(--border-color); flex: 1.5; min-width: 200px; display: flex; flex-direction: column; justify-content: center;">
                            <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); font-weight: 800; letter-spacing: 0.5px; margin-bottom: 8px;">Deep Work Hours</span>
                            <span style="font-size: 26px; font-weight: 900; color: var(--primary-emerald); line-height: 1.1;"><?php echo esc_html($stats['deep_work_hours']); ?> <span style="font-size: 13px; color: var(--text-muted); font-weight: 500;">Hours</span></span>
                            <span style="font-size: 12px; color: var(--text-secondary); margin-top: 8px; font-weight: 600;">Quality focus &ge; 80%</span>
                        </div>

                        <!-- Most Distracting Subject -->
                        <div style="padding: 24px; background: rgba(30, 41, 59, 0.25); border-radius: 12px; border: 1px solid var(--border-color); flex: 1.5; min-width: 200px; display: flex; flex-direction: column; justify-content: center;">
                            <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); font-weight: 800; letter-spacing: 0.5px; margin-bottom: 8px;">Most Distracting Subject</span>
                            <span style="font-size: 20px; font-weight: 900; color: #fb7185; line-height: 1.2; word-break: break-all;"><?php echo esc_html($stats['most_distracting_subject']); ?></span>
                            <span style="font-size: 12px; color: var(--text-secondary); margin-top: 8px; font-weight: 600;">Needs focus calibration</span>
                        </div>
                    </div>

                    <!-- Row 2: Parent Summary (Supportive and Explanatory) -->
                    <div style="margin-bottom: 24px;">
                        <div style="background: linear-gradient(135deg, rgba(245, 158, 11, 0.04), rgba(139, 92, 246, 0.04)); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 12px; padding: 24px; display: flex; align-items: flex-start; gap: 16px; border-left: 4px solid var(--primary-gold);">
                            <span style="font-size: 24px; line-height: 1;">👨‍👩‍👦</span>
                            <div>
                                <h4 style="font-size: 14px; font-weight: 800; color: var(--primary-gold); margin: 0 0 6px 0; text-transform: uppercase; letter-spacing: 0.5px;">Parent Summary Report</h4>
                                <p style="font-size: 13px; color: var(--text-secondary); margin: 0; line-height: 1.6;">
                                    <?php echo esc_html($stats['parent_summary']); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Trends & Readiness Integrations -->
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px; margin-bottom: 24px;">
                        <!-- Weekly Focus Trend (7 vs 30 days) -->
                        <div class="cnm-card" style="background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
                            <h3 style="font-size: 15px; font-weight: 800; color: #fff; margin: 0 0 16px 0; border-bottom: 1px solid rgba(255,255,255,0.04); padding-bottom: 8px;">Weekly Focus Trend</h3>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                <div style="background: rgba(0,0,0,0.15); border: 1px solid rgba(255,255,255,0.03); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); font-weight: 700; display: block; margin-bottom: 8px;">Last 7 Days</span>
                                    <span style="font-weight: 800; font-size: 18px; color: #fff; display: block;"><?php echo esc_html($stats['trends']['last_7_days']['sessions']); ?> <span style="font-size: 11px; color: var(--text-muted); font-weight: 500;">sessions</span></span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-gold); display: block; margin-top: 4px;"><?php echo esc_html($stats['trends']['last_7_days']['study_hours']); ?>h <span style="font-size: 11px; color: var(--text-muted); font-weight: 500;">focused</span></span>
                                    <span style="font-size: 11px; color: var(--text-secondary); display: block; margin-top: 4px;">Score: <?php echo esc_html($stats['trends']['last_7_days']['avg_score']); ?>%</span>
                                </div>
                                <div style="background: rgba(0,0,0,0.15); border: 1px solid rgba(255,255,255,0.03); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); font-weight: 700; display: block; margin-bottom: 8px;">Last 30 Days</span>
                                    <span style="font-weight: 800; font-size: 18px; color: #fff; display: block;"><?php echo esc_html($stats['trends']['last_30_days']['sessions']); ?> <span style="font-size: 11px; color: var(--text-muted); font-weight: 500;">sessions</span></span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-gold); display: block; margin-top: 4px;"><?php echo esc_html($stats['trends']['last_30_days']['study_hours']); ?>h <span style="font-size: 11px; color: var(--text-muted); font-weight: 500;">focused</span></span>
                                    <span style="font-size: 11px; color: var(--text-secondary); display: block; margin-top: 4px;">Score: <?php echo esc_html($stats['trends']['last_30_days']['avg_score']); ?>%</span>
                                </div>
                            </div>
                        </div>

                        <!-- Readiness Integration -->
                        <div class="cnm-card" style="background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; display: flex; flex-direction: column; justify-content: space-between; border-left: 4px solid var(--primary-purple);">
                            <div style="display: flex; gap: 12px; align-items: flex-start;">
                                <span style="font-size: 22px; line-height: 1;">⚙️</span>
                                <div>
                                    <h4 style="font-size: 14px; font-weight: 800; color: var(--primary-purple); margin: 0 0 6px 0; text-transform: uppercase; letter-spacing: 0.5px;">Readiness Score Integration</h4>
                                    <p style="font-size: 12px; color: var(--text-secondary); margin: 0; line-height: 1.5;">
                                        Your focus performance averages contribute to the <strong>Focus Component (15% Weight)</strong>. Keep your scores high to maximize readiness!
                                    </p>
                                    <p style="font-size: 11px; color: var(--text-muted); margin-top: 8px; line-height: 1.5;">
                                        Readiness calculations automatically run upon completed sessions.
                                    </p>
                                </div>
                            </div>
                            <div style="margin-top: 16px; display: flex; align-items: center; justify-content: space-between; background: rgba(0,0,0,0.15); padding: 12px 18px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.03);">
                                <span style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Focus Component Current</span>
                                <strong style="font-size: 18px; color: var(--primary-purple);"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : esc_html($stats['avg_focus_score']) . '%'; ?></strong>
                            </div>
                        </div>
                    </div>

                    <!-- Row 4: Subject Analytics rankings and milestones -->
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px; margin-bottom: 24px;">
                        <!-- Subject rankings -->
                        <div class="cnm-card" style="background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
                            <h3 style="font-size: 15px; font-weight: 800; color: #fff; margin: 0 0 16px 0; border-bottom: 1px solid rgba(255,255,255,0.04); padding-bottom: 8px;">Subject Focus Strength</h3>
                            <?php if (empty($stats['subject_rankings'])) : ?>
                                <p style="font-size: 12px; color: var(--text-muted); text-align: center; padding: 32px 0;">No subject-specific focus data available.</p>
                            <?php else : ?>
                                <div style="display: flex; flex-direction: column; gap: 12px;">
                                    <?php foreach ($stats['subject_rankings'] as $idx => $sr) : ?>
                                        <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.015); border: 1px solid rgba(255,255,255,0.04); border-radius: 8px; padding: 12px 16px;">
                                            <div>
                                                <strong style="color: #fff; font-size: 13px;"><?php echo esc_html($sr['name']); ?></strong>
                                                <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 2px;"><?php echo esc_html($sr['sessions']); ?> sessions • <?php echo esc_html($sr['hours']); ?>h study</span>
                                            </div>
                                            <div style="text-align: right;">
                                                <strong style="color: var(--primary-gold); font-size: 14px;"><?php echo esc_html($sr['avg_score']); ?>%</strong>
                                                <span style="font-size: 10px; color: var(--text-muted); display: block; margin-top: 2px;">Focus score</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Focus Milestones (Medals) -->
                        <div class="cnm-card" style="background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
                            <h3 style="font-size: 15px; font-weight: 800; color: #fff; margin: 0 0 16px 0; border-bottom: 1px solid rgba(255,255,255,0.04); padding-bottom: 8px;">Focus Milestones</h3>
                            <div style="display: flex; flex-direction: column; gap: 12px;">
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
                                            <p style="font-size: 11px; color: var(--text-muted); margin-top: 4px; line-height: 1.3;"><?php echo esc_html($m['desc']); ?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Detailed Focus Session Logs -->
                    <div class="cnm-card" style="background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: 12px; padding: 0; overflow: hidden; margin-bottom: 24px;">
                        <div style="padding: 20px; border-bottom: 1px solid var(--border-color); background: rgba(255,255,255,0.015);">
                            <h3 style="font-size: 15px; font-weight: 800; color: #fff; margin: 0;">Session History Logs</h3>
                        </div>
                        <div id="focus-history-table-container"></div>
                        <div id="focus-history-pagination" style="display: none; padding: 12px 20px; border-top: 1px solid var(--border-color); background: rgba(0,0,0,0.15);"></div>
                    </div>

                    <!-- Edit Focus Session Modal -->
                    <div id="editFocusModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card" style="width: 100%; max-width: 480px; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; box-sizing: border-box;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit Study Session</h3>
                            <input type="hidden" id="edit-session-id">
                            
                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Self Rating</label>
                                <div style="display: flex; gap: 8px; font-size: 28px; line-height: 1;" id="edit-stars-container">
                                    <span style="cursor: pointer; user-select: none;" onclick="setEditRating(1)">☆</span>
                                    <span style="cursor: pointer; user-select: none;" onclick="setEditRating(2)">☆</span>
                                    <span style="cursor: pointer; user-select: none;" onclick="setEditRating(3)">☆</span>
                                    <span style="cursor: pointer; user-select: none;" onclick="setEditRating(4)">☆</span>
                                    <span style="cursor: pointer; user-select: none;" onclick="setEditRating(5)">☆</span>
                                </div>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Notes & Reflections</label>
                                <textarea id="edit-session-notes" rows="4" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 10px; font-size: 13px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditFocusModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditFocus()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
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

        container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 24px;">Loading session history...</p>';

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
                container.innerHTML = '<p style="font-size: 12px; color: var(--text-muted); text-align: center; padding: 48px 0;">No completed study blocks logged yet.</p>';
                document.getElementById('focus-history-pagination').style.display = 'none';
                return;
            }

            let html = `
                <div style="overflow-x: auto; width: 100%;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 12.5px;">
                        <thead style="background: rgba(0,0,0,0.3); border-bottom: 1px solid var(--border-color);">
                            <tr>
                                <th style="padding: 12px 18px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Date</th>
                                <th style="padding: 12px 18px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Topic Concept</th>
                                <th style="padding: 12px 18px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Duration (Actual / Target)</th>
                                <th style="padding: 12px 18px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Focus Score</th>
                                <th style="padding: 12px 18px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Self Rating</th>
                                <th style="padding: 12px 18px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; text-align: right;">Actions</th>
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
                    : '<span style="color: var(--text-muted); font-size: 12px;">Unrated</span>';
                const editRatingArg = hasRating ? parsedRating : 'null';

                html += `
                    <tr style="border-bottom: 1px solid var(--border-color); background: rgba(255,255,255,0.002); transition: background 0.15s;">
                        <td style="padding: 14px 18px; color: #fff; font-weight: 600;">
                            ${dateStr}
                        </td>
                        <td style="padding: 14px 18px;">
                            <strong style="color: #fff; display: block; font-size: 13px;">${row.subTopicName || 'Concept'}</strong>
                            <span style="font-size: 10px; color: var(--text-muted); margin-top: 4px; display: block; font-weight: 600;">
                                ${row.subjectName} • ${row.topicName}
                            </span>
                        </td>
                        <td style="padding: 14px 18px; color: #fff;">
                            ${Math.round(row.durationSeconds / 60)} Min <span style="font-size: 11px; color: var(--text-muted);">/ ${Math.round(row.plannedDurationSeconds / 60)} Min</span>
                        </td>
                        <td style="padding: 14px 18px;">
                            <strong style="color: var(--primary-gold); font-size: 13px;">${Math.round(row.focusRatio * 100)}%</strong>
                        </td>
                        <td style="padding: 14px 18px; color: var(--primary-gold); font-size: 14px;">
                            ${stars}
                        </td>
                        <td style="padding: 14px 18px; text-align: right; display: flex; gap: 8px; justify-content: flex-end; align-items: center;">
                            <button onclick="openEditFocusModal(${row.sessionId}, '${escapeJs(row.notes)}', ${editRatingArg})" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 14px;" title="Edit">✏️</button>
                            <button onclick="deleteFocusSession(${row.sessionId})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 14px;" title="Delete">🗑️</button>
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
            container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 24px;">Failed to load session history: ${err.message}</p>`;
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
