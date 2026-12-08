<?php
/**
 * Admin Overview Partial: 5R Interlocking Pipeline, Live Signal Stream & 8 Lab Consoles
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<section class="cnm-lab-deck-grid" aria-label="CNM System Labs 5R Telemetry Deck">
    <div class="cnm-lab-deck-left">
        <?php include __DIR__ . '/overview-kpis.php'; ?>

        <!-- Interactive 5R Interlocking Engine Pipeline -->
        <div class="cnm-5r-pipeline-card" aria-label="5R Interlocking Engine Pipeline">
            <div class="cnm-5r-pipeline-head">
                <span class="cnm-lab-coord">PIPELINE // 5R INTERLOCKING ENGINE ARCHITECTURE</span>
                <span class="cnm-adm-ov-section-meta cnm-adm-tabular">
                    <?php echo esc_html(number_format_i18n($activeEntitlements)); ?> Active DB Grants &middot; FULL 5R: <?php echo (int) $progCounts['full_cnm']; ?>
                    <?php if ($activeProgram !== 'all'): ?>
                        &middot; Filtered: <strong><?php echo esc_html(strtoupper($activeProgram)); ?></strong>
                    <?php endif; ?>
                </span>
            </div>
            <div class="cnm-5r-pipeline-nodes">
                <?php
                $pipelineEngines = [
                    'reconnect' => ['idx' => '01', 'name' => 'RECONNECT', 'sub' => (int) $progCounts['reconnect'] . ' Scholars · ' . (int) $lectureSessionsTotal . ' Watch'],
                    'reinforce' => ['idx' => '02', 'name' => 'REINFORCE', 'sub' => (int) $progCounts['reinforce'] . ' Scholars · ' . (int) $checkpointRunsTotal . ' Drills'],
                    'refocus'   => ['idx' => '03', 'name' => 'REFOCUS',   'sub' => (int) $progCounts['refocus'] . ' Scholars · ' . (int) $focusBlocksTotal . ' Blocks'],
                    'rewire'    => ['idx' => '04', 'name' => 'REWIRE',    'sub' => (int) $progCounts['rewire'] . ' Scholars · ' . (int) $peakStreakDays . 'd Peak'],
                    'rise'      => ['idx' => '05', 'name' => 'RISE',      'sub' => (int) $progCounts['rise'] . ' Scholars · ' . (int) $verifiedTestsTotal . ' Tests'],
                ];
                foreach ($pipelineEngines as $engKey => $engMeta):
                    $isNodeActive = ($activeProgram === $engKey);
                    $nodeUrlArgs = $paginationBaseArgs;
                    if ($isNodeActive) {
                        unset($nodeUrlArgs['program']);
                    } else {
                        $nodeUrlArgs['program'] = $engKey;
                    }
                    $nodeUrl = add_query_arg($nodeUrlArgs, home_url('/admin'));
                ?>
                    <a href="<?php echo esc_url($nodeUrl); ?>"
                       class="cnm-5r-node <?php echo $isNodeActive ? 'is-active' : ''; ?>"
                       data-engine="<?php echo esc_attr($engKey); ?>"
                       title="Filter Scholar Matrix by <?php echo esc_attr($engMeta['name']); ?>">
                        <span class="cnm-5r-node-top">
                            <span class="cnm-5r-node-idx cnm-adm-tabular"><?php echo esc_html($engMeta['idx']); ?></span>
                            <span class="cnm-5r-node-dot" aria-hidden="true"></span>
                        </span>
                        <span class="cnm-5r-node-title"><?php echo esc_html($engMeta['name']); ?></span>
                        <span class="cnm-5r-node-sub cnm-adm-tabular"><?php echo esc_html($engMeta['sub']); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right Zone: Live Lab Signal Stream -->
    <div class="cnm-lab-signal-panel" role="complementary" aria-label="Live Lab Signal Stream">
        <div class="cnm-5r-pipeline-head">
            <span class="cnm-lab-coord">SIGNAL // LIVE 5R TELEMETRY</span>
            <span class="cnm-kpi-eyebrow-pill">REAL-TIME DB TRUTH</span>
        </div>
        <div class="cnm-lab-signal-list" id="cnm-lab-signal-list" tabindex="0">
            <?php if (empty($liveLabSignals)): ?>
                <div class="cnm-lab-signal-row">
                    <div class="cnm-lab-signal-copy">
                        <div class="cnm-lab-signal-title">Awaiting live telemetry signals</div>
                        <div class="cnm-lab-signal-meta">Focus blocks, checkpoints, and score logs appear here</div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($liveLabSignals as $sig): ?>
                    <?php
                    $sigEng = strtoupper((string) ($sig['engine'] ?? 'REFOCUS'));
                    $sigClass = 'is-refocus';
                    if ($sigEng === 'RISE') {
                        $sigClass = 'is-rise';
                    } elseif ($sigEng === 'REINFORCE') {
                        $sigClass = 'is-reinforce';
                    } elseif ($sigEng === 'TRIAGE') {
                        $sigClass = 'is-triage';
                    }
                    ?>
                    <div class="cnm-lab-signal-row">
                        <div class="cnm-lab-signal-left">
                            <span class="cnm-lab-signal-engine <?php echo esc_attr($sigClass); ?>"><?php echo esc_html($sigEng); ?></span>
                            <div class="cnm-lab-signal-copy">
                                <div class="cnm-lab-signal-title"><?php echo esc_html((string) ($sig['event_label'] ?? 'Telemetry Event')); ?></div>
                                <div class="cnm-lab-signal-meta cnm-adm-tabular">
                                    <?php echo esc_html((string) ($sig['student_name'] ?? 'Scholar')); ?> #<?php echo (int) ($sig['student_id'] ?? 0); ?>
                                    <?php if (!empty($sig['is_fixture'])): ?> &middot; FIXTURE<?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="cnm-lab-signal-right">
                            <span class="cnm-lab-signal-metric cnm-adm-tabular"><?php echo esc_html((string) ($sig['metric'] ?? '')); ?></span>
                            <span class="cnm-lab-signal-time cnm-adm-tabular"><?php echo esc_html((string) ($sig['time_ago'] ?? '')); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ZONE 3: Ultra-Sleek Lab Subsystems Ribbon (Preserves all 8 .cnm-console-card IDs) -->
<section aria-label="CNM System Labs Subsystems">
    <div class="cnm-adm-ov-section-head">
        <h2 class="cnm-adm-ov-section-title">Lab Subsystems</h2>
        <span class="cnm-adm-ov-section-meta cnm-adm-tabular">8 Active Consoles &middot; Direct Switchboard</span>
    </div>
    <div class="cnm-adm-ov-console-grid">
        <a href="<?php echo esc_url(home_url('/admin/courses')); ?>" class="cnm-console-card" id="adminCardCurriculum">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Curriculum Matrix</strong>
                    <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $realCourses; ?></span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/reconnect-authoring')); ?>" class="cnm-console-card" id="adminCardAuthoring">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">7-Tab Studio</strong>
                    <span class="cnm-console-metric is-emerald cnm-adm-tabular">7-Tab</span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/identities')); ?>" class="cnm-console-card" id="adminCardIdentities">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Identity Graph</strong>
                    <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $totalIdentities; ?></span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/orders')); ?>" class="cnm-console-card" id="adminCardOrders">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Admission Ledger</strong>
                    <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $totalOrders; ?></span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="cnm-console-card" id="adminCardDoubts">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Doubt Triage</strong>
                    <span class="cnm-console-metric cnm-adm-tabular <?php echo $openDoubts > 0 ? 'is-warn' : 'is-emerald'; ?>"><?php echo (int) $openDoubts; ?> Open</span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/mentoring')); ?>" class="cnm-console-card" id="adminCardMentoring">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Mentorship Loop</strong>
                    <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $sharedReviews; ?> Shared</span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/live-sessions')); ?>" class="cnm-console-card" id="adminCardLiveSessions">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Live Broadcasts</strong>
                    <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $upcomingSessions; ?></span>
                </div>
            </div>
        </a>

        <a href="<?php echo esc_url(home_url('/admin/beta')); ?>" class="cnm-console-card" id="adminCardBeta">
            <span class="cnm-console-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
            </span>
            <div class="cnm-console-body">
                <div class="cnm-console-title-row">
                    <strong class="cnm-console-title">Lab Diagnostics</strong>
                    <span class="cnm-console-metric is-emerald cnm-adm-tabular">Nominal</span>
                </div>
            </div>
        </a>
    </div>
</section>
