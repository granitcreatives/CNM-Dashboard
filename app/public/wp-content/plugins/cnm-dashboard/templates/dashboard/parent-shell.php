<?php
/**
 * CNM Student OS - Parent Dashboard Shell View Layout
 * Mapped to DashboardDTO View Model.
 */
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
?>
<link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/refocus-zen.css', dirname(__DIR__, 2) . '/cnm-dashboard.php') . '?ver=' . rawurlencode($cnmZenCssVer)); ?>">
<div class="cnm-app-wrapper cnm-parent-exec-shell">
    <!-- Sidebar -->
    <aside class="cnm-sidebar" id="cnmSidebar">
        <!-- Logo Area -->
        <div class="cnm-sidebar-brand">
            <span class="cnm-brand-logo">CNM SYSTEM LABS</span>
            <span class="cnm-brand-sub">PARENT OS</span>
        </div>
        <div class="cnm-sidebar-brand-collapsed">CNM</div>

        <!-- Navigation Menu -->
        <nav class="cnm-sidebar-nav">
            <a href="#" class="cnm-nav-link active" data-target="dashboard">
                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
                <span class="cnm-nav-label">Dashboard</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="rise-score">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>
                <span class="cnm-nav-label">RISE Score Logs</span>
            </a>
            <!-- Non-functional placeholder pages commented out for Version 1 -->
            <!--
            <a href="#" class="cnm-nav-link" data-target="brain-dump">
                <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                <span class="cnm-nav-label">Brain Dump Logs</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="daily-missions">
                <svg viewBox="0 0 24 24"><path d="m9 11-4 4 4 4m6-4H5m14-8v8"></path><circle cx="19" cy="5" r="2"></circle></svg>
                <span class="cnm-nav-label">Daily Missions Logs</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="weakness-radar">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m16.2 7.8-2.9 5.6-5.6 2.9 2.9-5.6z"></path></svg>
                <span class="cnm-nav-label">Weakness Radar Logs</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="rewire">
                <svg viewBox="0 0 24 24"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path><path d="M12 6v6l4 2"></path></svg>
                <span class="cnm-nav-label">REWIRE Logs</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="rise-card">
                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <span class="cnm-nav-label">RISE Card Logs</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="parent-dashboard">
                <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                <span class="cnm-nav-label">Parent Dashboard</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="settings">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.5 1z"></path></svg>
                <span class="cnm-nav-label">Settings</span>
            </a>
            -->
            <a href="<?php echo esc_url(wp_logout_url(home_url())); ?>" class="cnm-nav-link cnm-logout-link" data-target="logout">
                <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                <span class="cnm-nav-label">Logout</span>
            </a>
        </nav>

        <!-- Sidebar Bottom Card -->
        <div class="cnm-sidebar-bottom-card">
            <span class="cnm-rank-engine-title">Rank Engine</span>
            <span class="cnm-rank-engine-sub">Driven By Rank Engine™</span>
            <div class="cnm-rank-engine-stats">
                <span>Student Readiness</span>
                <span><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></span>
            </div>
            <div class="cnm-progress-bar">
                <div class="cnm-progress-fill" style="width: <?php echo $dto->readinessUnlocked ? esc_attr($dto->readinessScore) : 0; ?>%;"></div>
            </div>
        </div>
    </aside>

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
                <!-- Search Box -->
                <div class="cnm-search-wrapper">
                    <span class="cnm-search-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </span>
                    <input type="text" class="cnm-search-input" placeholder="Search logs...">
                </div>

                <!-- Notification -->
                <button class="cnm-icon-button" aria-label="Notifications">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                    <?php if ($dto->unreadNotifications > 0): ?>
                        <span class="cnm-notification-dot"></span>
                    <?php endif; ?>
                </button>

                <!-- Settings Icon Link -->
                <button class="cnm-icon-button" aria-label="Quick Settings">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.5 1z"></path></svg>
                </button>

                <!-- Profile Pill -->
                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr($dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name"><?php echo esc_html($dto->userName); ?></span>
                        <?php $targetExam = get_user_meta($dto->studentId, "cnm_target_exam", true); ?><span class="cnm-profile-exam">Target: <?php echo esc_html($targetExam ?: "General Curriculum"); ?></span>
                    </div>
                </div>
            </div>
        </header>

        <!-- Dynamic Content Body -->
        <main class="cnm-main-content">
            <h1 class="cnm-title-dashboard" id="pageTitle">Dashboard</h1>

            <!-- Dashboard Page View -->
            <div class="cnm-content-page" id="page-dashboard">
                <section class="cnm-parent-guide-strip" id="cnmParentPartnershipGuide" aria-label="Parent Partnership Guide">
                    <div class="cnm-parent-guide-intro">
                        <span class="cnm-parent-guide-eyebrow">Parent Partnership Guide · Read-Only Scope</span>
                        <h2 class="cnm-parent-guide-title">How to Support Momentum Without Pressure</h2>
                        <p class="cnm-parent-guide-sub">Calm, predictable encouragement builds stronger exam resilience than reacting to single-day score swings.</p>
                    </div>
                    <div class="cnm-parent-guide-pill">
                        <span class="cnm-parent-guide-pill-k">Consistency &gt; Variance</span>
                        <span class="cnm-parent-guide-pill-v">Celebrate weekly mission streaks and honest effort rather than judging isolated mock dips.</span>
                    </div>
                    <div class="cnm-parent-guide-pill">
                        <span class="cnm-parent-guide-pill-k">Protect Private Space</span>
                        <span class="cnm-parent-guide-pill-v">Personal REWIRE reflections and mental resets remain private so students log honestly.</span>
                    </div>
                    <div class="cnm-parent-guide-pill">
                        <span class="cnm-parent-guide-pill-k">Calm Check-Ins</span>
                        <span class="cnm-parent-guide-pill-v">Ask about energy and rest before reviewing weekly curriculum completions together.</span>
                    </div>
                </section>
                <div class="cnm-cards-grid">
                    <!-- 1. Student Readiness Tracker Ring Card -->
                    <?php echo cnm_view('components/progress-ring-card', [
                        'title' => 'Student Readiness Tracker',
                        'value' => $dto->readinessUnlocked ? $dto->readinessScore : 0,
                        'displayText' => $dto->readinessUnlocked ? null : 'Collecting Data',
                        'badge' => $dto->readinessUnlocked ? ucfirst($dto->readinessStatus) : 'Collecting Data',
                        'footer_text' => $dto->readinessUnlocked ? 'Readiness scoring determines exam success rates.' : 'Student Profile Calibration In Progress. More activity is required before reliable readiness insights can be generated.'
                    ]); ?>

                    <!-- 2. Missions Progression Chart Card -->
                    <?php
                    $missionLabels = [];
                    $missionData = [];
                    $hasMissionData = false;
                    for ($i = 6; $i >= 0; $i--) {
                        $dateStr = date('Y-m-d', strtotime("-{$i} days"));
                        $missionLabels[] = date('D', strtotime("-{$i} days"));
                        $val = $dto->weeklyMissionsHistory[$dateStr] ?? 0;
                        if ($val > 0) $hasMissionData = true;
                        $missionData[] = $val;
                    }
                    if ($hasMissionData) {
                        echo cnm_view('components/chart-card', [
                            'title' => 'Missions Progression',
                            'chart_id' => 'parent_missions_progression',
                            'chart_type' => 'bar',
                            'labels' => $missionLabels,
                            'datasets' => [
                                [
                                    'label' => 'Completed Missions',
                                    'data' => $missionData
                                ]
                            ],
                            'footer_text' => 'Weekly overview of completed student daily missions.'
                        ]);
                    } else {
                        echo cnm_view('components/empty-state', [
                            'title' => 'No Missions Completed Yet',
                            'description' => 'Completed daily study missions will appear here once student begins daily habit routines.',
                            'icon' => '🎯'
                        ]);
                    } ?>
                </div>

                <!-- 3. Academic Progress & Learning Ledger Card -->
                <div class="cnm-card" style="margin-top: 24px; padding: 0; overflow: hidden; width: 100%;">
                    <div style="padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div>
                            <span class="cnm-title-section">ACADEMIC PROGRESS & LEARNING LEDGER</span>
                            <p class="cnm-text-body" style="margin-top: 4px; font-size: 12px; color: var(--text-muted);">Verified concept lessons, learning checkpoints, and problem-solving completions.</p>
                        </div>
                        <span style="font-size: 11px; background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.3); padding: 4px 10px; border-radius: 12px; font-weight: 700;">
                            Academic Scope (Confidential reflections redacted)
                        </span>
                    </div>

                    <?php if (empty($academic_journey)) : ?>
                        <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                            <span style="font-size: 32px; display: block; margin-bottom: 8px;">📚</span>
                            No academic activity or checkpoint submissions logged for this student yet.
                        </div>
                    <?php else : ?>
                        <div style="overflow-x: auto; width: 100%;">
                            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                                <thead style="background: rgba(0,0,0,0.3); border-bottom: 1px solid var(--border-color);">
                                    <tr>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Date</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Activity</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Subject / Topic</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Score / Status</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px; text-align: right;">Category</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($academic_journey as $ev) : ?>
                                        <tr style="border-bottom: 1px solid var(--border-color); background: rgba(255,255,255,0.005);">
                                            <td style="padding: 16px 20px; color: #fff; font-weight: 600;">
                                                <?php echo esc_html($ev['formatted_date'] ?? ($ev['occurred_at'] ?? '')); ?>
                                            </td>
                                            <td style="padding: 16px 20px;">
                                                <span style="color: #fff; font-weight: 700; display: block; font-size: 14px;">
                                                    <?php echo esc_html($ev['title'] ?? ($ev['event_type'] ?? '')); ?>
                                                </span>
                                                <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 2px;">
                                                    <?php echo esc_html($ev['subtitle'] ?? ''); ?>
                                                </span>
                                            </td>
                                            <td style="padding: 16px 20px;">
                                                <?php
                                                $p = is_array($ev['payload'] ?? null) ? $ev['payload'] : (json_decode($ev['payload_json'] ?? '{}', true) ?: []);
                                                $taxParts = array_filter([$p['subject_name'] ?? null, $p['topic_name'] ?? null, $p['sub_topic_name'] ?? null]);
                                                if (!empty($taxParts)) :
                                                ?>
                                                    <span style="font-size: 12px; color: var(--text-secondary);"><?php echo esc_html(implode(' • ', $taxParts)); ?></span>
                                                <?php else : ?>
                                                    <span style="font-size: 12px; color: var(--text-muted);">Curriculum Core</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding: 16px 20px;">
                                                <?php if (isset($ev['formatted_score']) && $ev['formatted_score'] !== '') : ?>
                                                    <span style="color: #fff; font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html($ev['formatted_score']); ?></span>
                                                <?php elseif (isset($ev['score']) && (float)$ev['score'] > 0) : ?>
                                                    <span style="color: #fff; font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html(round((float)$ev['score'], 1)); ?>%</span>
                                                <?php else : ?>
                                                    <span style="color: #34d399; font-weight: 600; font-size: 12px;">Completed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding: 16px 20px; text-align: right;">
                                                <span style="background: rgba(59, 130, 246, 0.1); border: 1px solid rgba(59, 130, 246, 0.25); color: #60a5fa; font-size: 11px; padding: 4px 10px; border-radius: 12px; font-weight: 700; display: inline-block;">
                                                    <?php echo esc_html(ucfirst($ev['category'] ?? 'Academic')); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- RISE Score Page View -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card" style="grid-column: span 3; width:100%; padding:0; overflow:hidden;">
                        <div style="padding: 20px; border-bottom: 1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center;">
                            <div>
                                <span class="cnm-title-section">RISE SCORE AUDIT LOGS</span>
                                <p class="cnm-text-body" style="margin-top: 4px; font-size:12px; color:var(--text-muted);">Tracking historical student test scores and data source reliability ratings.</p>
                            </div>
                        </div>

                        <?php if (empty($test_history)) : ?>
                            <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                                <span style="font-size: 32px; display: block; margin-bottom: 8px;">📊</span>
                                No test results logged for this student yet.
                            </div>
                        <?php else : ?>
                            <div style="overflow-x: auto; width: 100%;">
                                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                                    <thead style="background: rgba(0,0,0,0.3); border-bottom: 1px solid var(--border-color);">
                                        <tr>
                                            <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Date</th>
                                            <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Test Name</th>
                                            <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Syllabus Scope</th>
                                            <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Score</th>
                                            <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px; text-align: right;">Data Source</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($test_history as $row) : ?>
                                            <tr style="border-bottom: 1px solid var(--border-color); background: rgba(255,255,255,0.005);">
                                                <td style="padding: 16px 20px; color: #fff; font-weight:600;">
                                                    <?php echo esc_html($row->attemptDate); ?>
                                                </td>
                                                <td style="padding: 16px 20px;">
                                                    <span style="color: #fff; font-weight: 700; display: block; font-size:14px;"><?php echo esc_html($row->testName); ?></span>
                                                    <span style="font-size:11px; color:var(--text-muted); display:block; margin-top:2px;">Source: <?php echo esc_html($row->testSource); ?></span>
                                                </td>
                                                <td style="padding: 16px 20px;">
                                                    <?php if (!empty($row->subTopicName)) : ?>
                                                        <span style="font-size:12px; color:var(--text-secondary);">Sub-topic: <strong><?php echo esc_html($row->subTopicName); ?></strong></span>
                                                    <?php elseif ($row->isManual && $row->testScope === 'full_syllabus') : ?>
                                                        <span style="font-size:12px; color:var(--text-secondary);">Scope: <strong>Full Syllabus (<?php echo esc_html($row->subjectStream); ?>)</strong></span>
                                                    <?php elseif ($row->isManual && $row->testScope === 'subject_test') : ?>
                                                        <span style="font-size:12px; color:var(--text-secondary);">Subject: <strong><?php echo esc_html($row->subjectName); ?></strong></span>
                                                    <?php else : ?>
                                                        <span style="font-size:12px; color:var(--text-muted);">General Assessment</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="padding: 16px 20px;">
                                                    <span style="color: #fff; font-weight: 700; display: block; font-size:14px;"><?php echo esc_html($row->scoreObtained); ?> / <?php echo esc_html($row->maxScoreDisplay); ?></span>
                                                    <span style="font-size: 12px; font-weight: 600; color: var(--primary-gold); display: block; margin-top: 2px;"><?php echo esc_html(round($row->scorePercentage, 1)); ?>%</span>
                                                </td>
                                                <td style="padding: 16px 20px; text-align: right;">
                                                    <?php if ($row->isManual) : ?>
                                                        <span style="background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.2); color: #fbbf24; font-size: 11px; padding: 4px 10px; border-radius: 12px; font-weight: 700; display: inline-block;">
                                                            Manual Performance Log
                                                        </span>
                                                    <?php else : ?>
                                                        <span style="background: rgba(139, 92, 246, 0.1); border: 1px solid rgba(139, 92, 246, 0.2); color: #a78bfa; font-size: 11px; padding: 4px 10px; border-radius: 12px; font-weight: 700; display: inline-block;">
                                                            External Performance Log
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Brain Dump Page View -->
            <div class="cnm-content-page" id="page-brain-dump" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">BRAIN DUMP LOGS AUDITS</span>
                        <p class="cnm-text-body">Audit trail of student brain dumping journals, listing distraction count metrics.</p>
                    </div>
                </div>
            </div>

            <!-- Daily Missions Page View -->
            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">MISSION COMPLETION LIST</span>
                        <p class="cnm-text-body">Overview of student mission completion timeline history.</p>
                    </div>
                </div>
            </div>

            <!-- Weakness Radar Page View -->
            <div class="cnm-content-page" id="page-weakness-radar" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">WEAKNESS MAP OVERVIEW</span>
                        <p class="cnm-text-body">Topics lists identified as weak parameters requiring remediation sessions.</p>
                    </div>
                </div>
            </div>

            <!-- REWIRE Page View -->
            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">REWIRE AUDITS DATA</span>
                        <p class="cnm-text-body">Review weekly student rewires journal entries to examine stress scales and study compliance.</p>
                    </div>
                </div>
            </div>

            <!-- RISE Card Page View -->
            <div class="cnm-content-page" id="page-rise-card" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">RISE MEMBERSHIP STATUS</span>
                        <p class="cnm-text-body">Sponsorship terms, subscription invoices, and active study terms details.</p>
                    </div>
                </div>
            </div>

            <!-- Parent Dashboard Page View -->
            <div class="cnm-content-page" id="page-parent-dashboard" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">INVITATION MANAGEMENT</span>
                        <p class="cnm-text-body">Configure student link tokens, billing access parameters, and portal visibility rules.</p>
                    </div>
                </div>
            </div>

            <!-- Settings Page View -->
            <div class="cnm-content-page" id="page-settings" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card">
                        <span class="cnm-title-section">PARENT CONSOLE CONFIGURATIONS</span>
                        <p class="cnm-text-body">Setup dashboard updates email reports dispatches, reset details, and manage profile configurations.</p>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>
