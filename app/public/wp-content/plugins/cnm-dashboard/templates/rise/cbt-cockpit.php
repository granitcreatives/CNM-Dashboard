<?php
/**
 * NTA CBT Examination Hub, Authentic 5-State Cockpit & Calibrated Scorecard Template
 *
 * @var string     $mode           'hub' | 'cockpit' | 'results'
 * @var array      $catalog
 * @var array|null $attempt
 * @var int        $studentId
 * @var bool       $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$mode          = (string) ($mode ?? 'hub');
$catalog       = is_array($catalog ?? null) ? $catalog : [];
$attempt       = is_array($attempt ?? null) ? $attempt : null;
$isParent      = !empty($is_parent_view);
$tests         = (array) ($catalog['tests'] ?? []);
$activeAttempt = $catalog['active_attempt'] ?? null;
$history       = (array) ($catalog['history'] ?? []);
$restBase      = esc_url_raw(rest_url('cnm-dashboard/v1/rise/cbt'));
$restNonce     = wp_create_nonce('wp_rest');
$cbtHubUrl     = site_url('/dashboard/rise/cbt');
$riseHomeUrl   = site_url('/dashboard/rise');
$jsonFlags     = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<style>
/* NTA CBT Mock Series & Cockpit — Dark + Daylight Light Mode (WCAG AA) */
.cnm-cbt-wrap { max-width: 1280px; margin: 0 auto; padding: 16px 20px 48px; color: var(--cnm-text-primary, #F4F7FC); }
.cnm-cbt-card { background: var(--cnm-bg-surface, #111A2B); border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.22)); border-radius: 14px; padding: 20px; }
.cnm-cbt-header-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 18px; padding: 14px 18px; background: var(--cnm-bg-surface, #111A2B); border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.25)); border-radius: 14px; }
.cnm-cbt-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: var(--cnm-text-primary, #F4F7FC); }
.cnm-cbt-sub { margin: 4px 0 0; font-size: 0.875rem; color: var(--cnm-text-secondary, #94A3B8); }
.cnm-cbt-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; background: rgba(56,189,248,0.16); color: #38BDF8; border: 1px solid rgba(56,189,248,0.35); }
.cnm-cbt-pill--adv { background: rgba(168,85,247,0.16); color: #C084FC; border-color: rgba(168,85,247,0.38); }
.cnm-cbt-pill--neet { background: rgba(16,185,129,0.16); color: #34D399; border-color: rgba(16,185,129,0.38); }
.cnm-cbt-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 0 18px; border-radius: 10px; font-weight: 700; font-size: 0.9rem; cursor: pointer; border: 1px solid transparent; text-decoration: none; transition: transform 0.12s ease, opacity 0.12s ease, background 0.15s ease; }
.cnm-cbt-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.cnm-cbt-btn--primary { background: #2563EB; color: #FFFFFF; }
.cnm-cbt-btn--primary:hover:not(:disabled) { background: #1D4ED8; }
.cnm-cbt-btn--success { background: #059669; color: #FFFFFF; }
.cnm-cbt-btn--success:hover:not(:disabled) { background: #047857; }
.cnm-cbt-btn--purple { background: #7C3AED; color: #FFFFFF; }
.cnm-cbt-btn--purple:hover:not(:disabled) { background: #6D28D9; }
.cnm-cbt-btn--ghost { background: transparent; color: var(--cnm-text-primary, #E2E8F0); border-color: var(--cnm-border-subtle, rgba(148,163,184,0.35)); }
.cnm-cbt-btn--ghost:hover:not(:disabled) { background: rgba(148,163,184,0.12); }

/* Hub Cards */
.cnm-cbt-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; margin-top: 16px; }
.cnm-cbt-test-card { display: flex; flex-direction: column; justify-content: space-between; gap: 14px; background: var(--cnm-bg-surface, #111A2B); border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.22)); border-radius: 14px; padding: 20px; }
.cnm-cbt-meta-row { display: flex; flex-wrap: wrap; gap: 8px; font-size: 0.82rem; color: var(--cnm-text-secondary, #94A3B8); }
.cnm-cbt-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
.cnm-cbt-tab { min-height: 44px; padding: 0 16px; border-radius: 10px; font-weight: 700; font-size: 0.875rem; background: var(--cnm-bg-elevated, #1E293B); color: var(--cnm-text-secondary, #CBD5E1); border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.25)); cursor: pointer; }
.cnm-cbt-tab.active { background: #2563EB; color: #FFFFFF; border-color: #2563EB; }

/* Cockpit Two-Column NTA Grid */
.cnm-cbt-cockpit-grid { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 18px; align-items: start; }
@media (max-width: 960px) { .cnm-cbt-cockpit-grid { grid-template-columns: 1fr; } }

.cnm-cbt-clock { display: inline-flex; flex-direction: column; align-items: flex-end; padding: 6px 14px; border-radius: 10px; background: rgba(15,23,42,0.85); border: 1px solid rgba(56,189,248,0.35); }
.cnm-cbt-clock-lbl { font-size: 0.68rem; font-weight: 700; letter-spacing: 0.08em; color: #94A3B8; text-transform: uppercase; }
.cnm-cbt-clock-val { font-size: 1.25rem; font-weight: 900; font-variant-numeric: tabular-nums; color: #38BDF8; }
.cnm-cbt-clock--warn .cnm-cbt-clock-val { color: #F59E0B; }
.cnm-cbt-clock--danger .cnm-cbt-clock-val { color: #F43F5E; }

.cnm-cbt-q-meta { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 12px; border-bottom: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.2)); margin-bottom: 16px; }
.cnm-cbt-stem { font-size: 1.05rem; line-height: 1.65; color: var(--cnm-text-primary, #F8FAFC); margin-bottom: 18px; overflow-x: auto; }
.cnm-cbt-options { display: flex; flex-direction: column; gap: 10px; margin-bottom: 18px; }
.cnm-cbt-opt { display: flex; align-items: flex-start; gap: 12px; padding: 13px 16px; min-height: 48px; border-radius: 12px; border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.28)); background: var(--cnm-bg-elevated, rgba(30,41,59,0.55)); cursor: pointer; transition: border-color 0.14s ease, background 0.14s ease; }
.cnm-cbt-opt:hover { border-color: #38BDF8; }
.cnm-cbt-opt.selected { border-color: #38BDF8; background: rgba(56,189,248,0.14); }
.cnm-cbt-opt-key { flex-shrink: 0; width: 28px; height: 28px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 0.85rem; background: rgba(148,163,184,0.2); color: var(--cnm-text-primary, #F8FAFC); }
.cnm-cbt-opt.selected .cnm-cbt-opt-key { background: #2563EB; color: #FFFFFF; }
.cnm-cbt-opt input { position: absolute; opacity: 0; pointer-events: none; }

/* Section B On-Screen NTA Numeric Keypad */
.cnm-cbt-num-box { max-width: 340px; padding: 16px; border-radius: 12px; background: var(--cnm-bg-elevated, #1E293B); border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.3)); margin-bottom: 18px; }
.cnm-cbt-num-display { width: 100%; min-height: 48px; padding: 10px 14px; font-size: 1.25rem; font-weight: 800; font-variant-numeric: tabular-nums; border-radius: 10px; border: 1px solid rgba(56,189,248,0.45); background: var(--cnm-bg-canvas, #0B1220); color: var(--cnm-text-primary, #F8FAFC); margin-bottom: 12px; box-sizing: border-box; }
.cnm-cbt-keypad { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.cnm-cbt-key { min-height: 44px; border-radius: 10px; border: 1px solid rgba(148,163,184,0.28); background: var(--cnm-bg-surface, #111A2B); color: var(--cnm-text-primary, #F8FAFC); font-weight: 800; font-size: 1rem; cursor: pointer; }
.cnm-cbt-key:hover { background: rgba(56,189,248,0.18); border-color: #38BDF8; }
.cnm-cbt-key--wide { grid-column: span 2; }
.cnm-cbt-key--danger { color: #FB7185; border-color: rgba(244,63,94,0.35); }

/* 5-State NTA Question Palette */
.cnm-nta-legend { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 14px; font-size: 0.78rem; color: var(--cnm-text-secondary, #CBD5E1); }
.cnm-nta-leg-item { display: flex; align-items: center; gap: 7px; }
.cnm-nta-leg-item--full { grid-column: span 2; }
.cnm-nta-dot { position: relative; width: 22px; height: 22px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; font-size: 0.72rem; font-weight: 800; flex-shrink: 0; color: #FFFFFF; }
.cnm-nta-state-not_visited { background: #475569; color: #F8FAFC; border: 1px solid #64748B; }
.cnm-nta-state-not_answered { background: #DC2626; color: #FFFFFF; border: 1px solid #EF4444; }
.cnm-nta-state-answered { background: #059669; color: #FFFFFF; border: 1px solid #10B981; }
.cnm-nta-state-marked_review { background: #7C3AED; color: #FFFFFF; border: 1px solid #8B5CF6; border-radius: 999px; }
.cnm-nta-state-answered_and_marked { background: #7C3AED; color: #FFFFFF; border: 1px solid #8B5CF6; border-radius: 999px; }
.cnm-nta-state-answered_and_marked::after { content: "✓"; position: absolute; right: -3px; bottom: -3px; width: 13px; height: 13px; border-radius: 999px; background: #10B981; color: #FFFFFF; font-size: 9px; font-weight: 900; display: flex; align-items: center; justify-content: center; border: 1.5px solid #0F172A; }

.cnm-nta-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-bottom: 16px; }
.cnm-nta-qbtn { position: relative; min-height: 44px; font-weight: 800; font-size: 0.88rem; cursor: pointer; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; transition: transform 0.1s ease, box-shadow 0.12s ease; }
.cnm-nta-qbtn.active { box-shadow: 0 0 0 2.5px #38BDF8; transform: translateY(-1px); }

.cnm-cbt-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding-top: 14px; border-top: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.2)); }
.cnm-cbt-score-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin: 16px 0; }
.cnm-cbt-kpi { padding: 16px; border-radius: 12px; background: var(--cnm-bg-elevated, #1E293B); border: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.22)); }
.cnm-cbt-kpi-lbl { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--cnm-text-secondary, #94A3B8); }
.cnm-cbt-kpi-val { font-size: 1.5rem; font-weight: 900; margin-top: 4px; color: var(--cnm-text-primary, #F8FAFC); }
.cnm-cbt-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; margin-top: 12px; }
.cnm-cbt-table th, .cnm-cbt-table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.2)); }

/* Daylight Light Mode Overrides */
html[data-cnm-theme="light"] .cnm-cbt-wrap { color: #0F172A; }
html[data-cnm-theme="light"] .cnm-cbt-card,
html[data-cnm-theme="light"] .cnm-cbt-header-bar,
html[data-cnm-theme="light"] .cnm-cbt-test-card { background: #FFFFFF; border-color: #CBD5E1; color: #0F172A; }
html[data-cnm-theme="light"] .cnm-cbt-title,
html[data-cnm-theme="light"] .cnm-cbt-stem,
html[data-cnm-theme="light"] .cnm-cbt-kpi-val { color: #0F172A; }
html[data-cnm-theme="light"] .cnm-cbt-sub,
html[data-cnm-theme="light"] .cnm-cbt-meta-row,
html[data-cnm-theme="light"] .cnm-nta-legend,
html[data-cnm-theme="light"] .cnm-cbt-kpi-lbl { color: #475569; }
html[data-cnm-theme="light"] .cnm-cbt-opt,
html[data-cnm-theme="light"] .cnm-cbt-num-box,
html[data-cnm-theme="light"] .cnm-cbt-kpi,
html[data-cnm-theme="light"] .cnm-cbt-tab { background: #F8FAFC; border-color: #CBD5E1; color: #0F172A; }
html[data-cnm-theme="light"] .cnm-cbt-tab.active { background: #1D4ED8; color: #FFFFFF; border-color: #1D4ED8; }
html[data-cnm-theme="light"] .cnm-cbt-opt.selected { background: #EFF6FF; border-color: #2563EB; }
html[data-cnm-theme="light"] .cnm-cbt-opt-key { background: #E2E8F0; color: #0F172A; }
html[data-cnm-theme="light"] .cnm-cbt-opt.selected .cnm-cbt-opt-key { background: #1D4ED8; color: #FFFFFF; }
html[data-cnm-theme="light"] .cnm-cbt-num-display,
html[data-cnm-theme="light"] .cnm-cbt-key { background: #FFFFFF; color: #0F172A; border-color: #94A3B8; }
html[data-cnm-theme="light"] .cnm-cbt-clock { background: #F1F5F9; border-color: #94A3B8; }
html[data-cnm-theme="light"] .cnm-cbt-clock-val { color: #0369A1; }
html[data-cnm-theme="light"] .cnm-cbt-btn--ghost { color: #1E293B; border-color: #94A3B8; }
html[data-cnm-theme="light"] .cnm-cbt-pill { background: #E0F2FE; color: #0369A1; border-color: #7DD3FC; }
html[data-cnm-theme="light"] .cnm-cbt-pill--adv { background: #F3E8FF; color: #6D28D9; border-color: #D8B4FE; }
html[data-cnm-theme="light"] .cnm-cbt-pill--neet { background: #D1FAE5; color: #047857; border-color: #6EE7B7; }
</style>

<div class="cnm-cbt-wrap" id="cnmCbtRoot"
     data-mode="<?php echo esc_attr($mode); ?>"
     data-rest-base="<?php echo esc_attr($restBase); ?>"
     data-rest-nonce="<?php echo esc_attr($restNonce); ?>"
     data-hub-url="<?php echo esc_attr($cbtHubUrl); ?>">

    <?php if ($mode === 'hub'): ?>
        <!-- ================================================================= -->
        <!-- MODE 1: NTA 3-HR CBT MOCK SERIES HUB                              -->
        <!-- ================================================================= -->
        <div class="cnm-cbt-header-bar">
            <div>
                <span class="cnm-cbt-pill">RISE · Official NTA CBT Simulator</span>
                <h1 class="cnm-cbt-title" style="margin-top: 6px;">NTA 3-Hr CBT Mock Series</h1>
                <p class="cnm-cbt-sub">Authentic 5-state NTA palette, Section B on-screen numeric keypad, JEE Advanced partial marking, and exam-calibrated percentile projections.</p>
            </div>
            <a href="<?php echo esc_url($riseHomeUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost">&larr; Back to RISE Home</a>
        </div>

        <?php if ($activeAttempt && !$isParent): ?>
            <div class="cnm-cbt-card" style="margin-bottom: 18px; border-color: rgba(56,189,248,0.5); display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px;">
                <div>
                    <span class="cnm-cbt-pill">In-Progress CBT Attempt</span>
                    <div style="font-weight: 800; font-size: 1.05rem; margin-top: 6px;">You have an active CBT exam session running on the server clock.</div>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt/attempt/' . rawurlencode((string) $activeAttempt['attempt_uid']))); ?>" class="cnm-cbt-btn cnm-cbt-btn--primary">
                    Resume Active CBT Test &rarr;
                </a>
            </div>
        <?php endif; ?>

        <div class="cnm-cbt-tabs" role="tablist" aria-label="Filter mock tests by exam stream">
            <button type="button" class="cnm-cbt-tab active" data-stream-filter="ALL">All Exams</button>
            <button type="button" class="cnm-cbt-tab" data-stream-filter="JEE_MAIN">JEE Main</button>
            <button type="button" class="cnm-cbt-tab" data-stream-filter="JEE_ADVANCED">JEE Advanced</button>
            <button type="button" class="cnm-cbt-tab" data-stream-filter="NEET">NEET UG</button>
        </div>

        <div class="cnm-cbt-grid" id="cnmCbtTestGrid">
            <?php foreach ($tests as $t): ?>
                <?php
                $stream = (string) ($t['exam_stream'] ?? 'JEE_MAIN');
                $pillCls = $stream === 'JEE_ADVANCED' ? 'cnm-cbt-pill cnm-cbt-pill--adv' : ($stream === 'NEET' ? 'cnm-cbt-pill cnm-cbt-pill--neet' : 'cnm-cbt-pill');
                $subjectsLabel = implode(' · ', (array) ($t['subject_order'] ?? []));
                ?>
                <article class="cnm-cbt-test-card" data-stream="<?php echo esc_attr($stream); ?>">
                    <div>
                        <span class="<?php echo esc_attr($pillCls); ?>"><?php echo esc_html(str_replace('_', ' ', $stream)); ?></span>
                        <h2 style="margin: 10px 0 6px; font-size: 1.08rem; font-weight: 800;"><?php echo esc_html((string) $t['title']); ?></h2>
                        <div class="cnm-cbt-meta-row">
                            <span>⏱ <?php echo (int) $t['duration_minutes']; ?> mins</span>
                            <span>•</span>
                            <span><?php echo (int) $t['total_questions']; ?> Qs</span>
                            <span>•</span>
                            <span>Max <?php echo (int) round((float) $t['max_marks']); ?> Marks</span>
                        </div>
                        <div class="cnm-cbt-sub" style="margin-top: 8px;"><?php echo esc_html($subjectsLabel); ?></div>
                    </div>
                    <div>
                        <?php if (!$isParent): ?>
                            <button type="button"
                                    class="cnm-cbt-btn cnm-cbt-btn--primary cnm-cbt-start-btn"
                                    data-test-id="<?php echo (int) $t['id']; ?>"
                                    style="width: 100%;">
                                Launch NTA CBT Cockpit &rarr;
                            </button>
                        <?php else: ?>
                            <span class="cnm-cbt-sub">Parent Observer Mode (Read-Only)</span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($history)): ?>
            <div class="cnm-cbt-card" style="margin-top: 24px;">
                <h2 class="cnm-cbt-title" style="font-size: 1.05rem;">Recent CBT Attempts</h2>
                <div style="overflow-x: auto;">
                    <table class="cnm-cbt-table">
                        <thead>
                            <tr>
                                <th>Mock Test</th>
                                <th>Status</th>
                                <th>Score</th>
                                <th>Accuracy</th>
                                <th>Calibrated Percentile</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $h): ?>
                                <tr>
                                    <td><?php echo esc_html((string) ($h['test_title'] ?? ('CBT #' . (int) $h['test_id']))); ?></td>
                                    <td><?php echo esc_html(ucfirst((string) $h['status'])); ?></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.2f / %.0f', (float) $h['total_marks'], (float) $h['max_marks'])); ?></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.1f%%', (float) $h['accuracy_pct'])); ?></td>
                                    <td data-no-i18n="1">
                                        <?php echo $h['estimated_percentile'] !== null ? esc_html(sprintf('%.2f %%ile', (float) $h['estimated_percentile'])) : '—'; ?>
                                    </td>
                                    <td>
                                        <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt/attempt/' . rawurlencode((string) $h['attempt_uid']))); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost" style="min-height: 36px; padding: 0 12px; font-size: 0.82rem;">
                                            <?php echo $h['status'] === 'submitted' ? 'View Scorecard' : 'Resume'; ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($mode === 'cockpit' && $attempt !== null): ?>
        <!-- ================================================================= -->
        <!-- MODE 2: AUTHENTIC NTA CBT EXAMINATION COCKPIT                     -->
        <!-- ================================================================= -->
        <header class="cnm-cbt-header-bar">
            <div>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <a href="<?php echo esc_url($cbtHubUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost" style="min-height: 36px; padding: 0 12px;">&larr; Hub</a>
                    <span class="cnm-cbt-pill"><?php echo esc_html(str_replace('_', ' ', (string) $attempt['exam_stream'])); ?></span>
                </div>
                <h1 class="cnm-cbt-title" style="margin-top: 6px;"><?php echo esc_html((string) $attempt['title']); ?></h1>
            </div>

            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <button type="button" id="cnmCbtLangBtn" class="cnm-cbt-btn cnm-cbt-btn--ghost" style="min-height: 44px;">
                    Paper: EN / हिं
                </button>
                <div class="cnm-cbt-clock" id="cnmCbtClockBox" aria-live="polite">
                    <span class="cnm-cbt-clock-lbl">Server Timer</span>
                    <span class="cnm-cbt-clock-val" id="cnmCbtClock" data-no-i18n="1">--:--:--</span>
                </div>
                <button type="button" id="cnmCbtSubmitBtn" class="cnm-cbt-btn cnm-cbt-btn--success">
                    Submit CBT Test
                </button>
            </div>
        </header>

        <!-- Subject Navigation Tabs -->
        <div class="cnm-cbt-tabs" id="cnmCbtSubjectTabs" role="tablist" aria-label="Exam Subject Sections"></div>

        <div class="cnm-cbt-cockpit-grid">
            <!-- Left: Active Question Stage -->
            <main class="cnm-cbt-card" id="cnmCbtStage">
                <div class="cnm-cbt-q-meta">
                    <strong id="cnmCbtQHeader">Question 1</strong>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                        <span class="cnm-cbt-pill" id="cnmCbtSectionBadge">Section A</span>
                        <span class="cnm-cbt-pill" id="cnmCbtMarksBadge">+4 / -1</span>
                        <span class="cnm-cbt-sub" id="cnmCbtSaveState" role="status">Synced</span>
                    </div>
                </div>

                <div class="cnm-cbt-stem" id="cnmCbtQStem" data-no-i18n="1"></div>
                <div id="cnmCbtInputHost" data-no-i18n="1"></div>

                <div class="cnm-cbt-actions">
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <button type="button" id="cnmCbtPrevBtn" class="cnm-cbt-btn cnm-cbt-btn--ghost">&larr; Previous</button>
                        <button type="button" id="cnmCbtClearBtn" class="cnm-cbt-btn cnm-cbt-btn--ghost">Clear Response</button>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <button type="button" id="cnmCbtMarkNextBtn" class="cnm-cbt-btn cnm-cbt-btn--purple">Mark for Review &amp; Next</button>
                        <button type="button" id="cnmCbtSaveNextBtn" class="cnm-cbt-btn cnm-cbt-btn--primary">Save &amp; Next &rarr;</button>
                    </div>
                </div>
            </main>

            <!-- Right: Authentic 5-State NTA Question Palette -->
            <div role="complementary" aria-label="Question Palette" class="cnm-cbt-card">
                <h2 class="cnm-cbt-title" style="font-size: 1rem; margin-bottom: 12px;">NTA Question Palette</h2>
                <div class="cnm-nta-legend">
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-not_visited" id="cnmCntNotVisited">0</span>
                        <span>Not Visited</span>
                    </div>
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-not_answered" id="cnmCntNotAnswered">0</span>
                        <span>Not Answered</span>
                    </div>
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-answered" id="cnmCntAnswered">0</span>
                        <span>Answered</span>
                    </div>
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-marked_review" id="cnmCntMarked">0</span>
                        <span>Marked for Review</span>
                    </div>
                    <div class="cnm-nta-leg-item cnm-nta-leg-item--full">
                        <span class="cnm-nta-dot cnm-nta-state-answered_and_marked" id="cnmCntAnsMarked">0</span>
                        <span>Answered &amp; Marked for Review <em>(Evaluated per NTA rules)</em></span>
                    </div>
                </div>

                <div class="cnm-nta-grid" id="cnmCbtPaletteGrid" role="navigation" aria-label="Questions grid"></div>
            </div>
        </div>

        <script id="cnmCbtBootstrapData" type="application/json"><?php echo wp_json_encode($attempt, $jsonFlags); ?></script>

    <?php elseif ($mode === 'results' && $attempt !== null): ?>
        <!-- ================================================================= -->
        <!-- MODE 3: GRADED CBT SCORECARD & CALIBRATED PERCENTILE              -->
        <!-- ================================================================= -->
        <?php
        $bd          = (array) ($attempt['subject_breakdown'] ?? []);
        $subjectsBd  = (array) ($bd['subjects'] ?? []);
        $summaryBd   = (array) ($bd['summary'] ?? []);
        $pctInfo     = (array) ($bd['percentile'] ?? []);
        $estPct      = (float) ($attempt['estimated_percentile'] ?? ($pctInfo['estimated_percentile'] ?? 0.0));
        $airBand     = (string) ($pctInfo['estimated_air_band'] ?? 'Calibrating');
        $tierLabel   = (string) ($pctInfo['tier_label'] ?? '');
        ?>
        <div class="cnm-cbt-header-bar">
            <div>
                <span class="cnm-cbt-pill">CBT Attempt Sealed &amp; Graded</span>
                <h1 class="cnm-cbt-title" style="margin-top: 6px;"><?php echo esc_html((string) $attempt['title']); ?></h1>
                <p class="cnm-cbt-sub"><?php echo esc_html($tierLabel); ?> <?php echo !empty($pctInfo['cohort_blended']) ? ('· Blended with ' . (int) $pctInfo['cohort_size'] . ' CNM cohort attempts') : '· Empirical NTA Distribution Curve'; ?></p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="<?php echo esc_url($cbtHubUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--primary">&larr; All CBT Mocks</a>
                <a href="<?php echo esc_url($riseHomeUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost">RISE Home</a>
            </div>
        </div>

        <div class="cnm-cbt-score-grid">
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Total Marks</div>
                <div class="cnm-cbt-kpi-val" data-no-i18n="1"><?php echo esc_html(sprintf('%.2f / %.0f', (float) $attempt['total_marks'], (float) $attempt['max_marks'])); ?></div>
            </div>
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Calibrated Percentile</div>
                <div class="cnm-cbt-kpi-val" style="color: #38BDF8;" data-no-i18n="1"><?php echo esc_html(sprintf('%.2f %%ile', $estPct)); ?></div>
                <div class="cnm-cbt-sub"><?php echo esc_html($airBand); ?></div>
            </div>
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Accuracy Rate</div>
                <div class="cnm-cbt-kpi-val" style="color: #10B981;" data-no-i18n="1"><?php echo esc_html(sprintf('%.1f%%', (float) $attempt['accuracy_pct'])); ?></div>
                <div class="cnm-cbt-sub"><?php echo (int) ($summaryBd['correct'] ?? 0); ?> Correct · <?php echo (int) ($summaryBd['incorrect'] ?? 0); ?> Incorrect</div>
            </div>
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Attempted</div>
                <div class="cnm-cbt-kpi-val" data-no-i18n="1"><?php echo (int) ($summaryBd['attempted'] ?? 0); ?> / <?php echo (int) ($summaryBd['total_questions'] ?? count((array) $attempt['questions'])); ?></div>
                <div class="cnm-cbt-sub"><?php echo (int) ($summaryBd['unattempted'] ?? 0); ?> Unattempted</div>
            </div>
        </div>

        <?php if (!empty($subjectsBd)): ?>
            <div class="cnm-cbt-card" style="margin-bottom: 18px;">
                <h2 class="cnm-cbt-title" style="font-size: 1.05rem;">Subject-Wise Performance Breakdown</h2>
                <div style="overflow-x: auto;">
                    <table class="cnm-cbt-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Marks</th>
                                <th>Correct</th>
                                <th>Incorrect</th>
                                <th>Unattempted</th>
                                <th>Accuracy</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjectsBd as $sb): ?>
                                <tr>
                                    <td><strong><?php echo esc_html((string) $sb['subject']); ?></strong></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.2f / %.0f', (float) $sb['marks'], (float) $sb['max_marks'])); ?></td>
                                    <td style="color: #10B981;"><?php echo (int) $sb['correct']; ?><?php echo !empty($sb['partial']) ? (' (+' . (int) $sb['partial'] . ' partial)') : ''; ?></td>
                                    <td style="color: #F43F5E;"><?php echo (int) $sb['incorrect']; ?></td>
                                    <td><?php echo (int) $sb['unattempted']; ?></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.1f%%', (float) $sb['accuracy_pct'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($attempt['questions'])): ?>
            <div class="cnm-cbt-card" id="cnmCbtReviewList">
                <h2 class="cnm-cbt-title" style="font-size: 1.05rem; margin-bottom: 14px;">Question-by-Question Solutions &amp; Audit</h2>
                <?php foreach ($attempt['questions'] as $q): ?>
                    <?php
                    $mAward = (float) ($q['marks_awarded'] ?? 0.0);
                    $badgeColor = $mAward > 0 ? '#10B981' : ($mAward < 0 ? '#F43F5E' : '#94A3B8');
                    $ca = $q['correct_answer'] ?? [];
                    $caText = isset($ca['option']) ? (string) $ca['option']
                        : (isset($ca['options']) ? implode(', ', (array) $ca['options'])
                        : (isset($ca['value']) ? (string) $ca['value'] : '—'));
                    ?>
                    <article style="padding: 14px 0; border-bottom: 1px solid var(--cnm-border-subtle, rgba(148,163,184,0.2));" data-no-i18n="1">
                        <div style="display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;">
                            <strong>Q<?php echo (int) $q['question_order']; ?> · <?php echo esc_html((string) $q['subject']); ?> · <?php echo esc_html((string) $q['chapter_key']); ?></strong>
                            <span style="font-weight: 800; color: <?php echo esc_attr($badgeColor); ?>;">
                                <?php echo esc_html(($mAward > 0 ? '+' : '') . sprintf('%.2f', $mAward) . ' Marks'); ?>
                            </span>
                        </div>
                        <div class="cnm-cbt-stem" style="font-size: 0.96rem; margin-bottom: 8px;"><?php echo esc_html((string) $q['stem_en']); ?></div>
                        <div class="cnm-cbt-sub">
                            <strong>Correct Answer:</strong> <?php echo esc_html($caText); ?>
                            <?php if (!empty($q['solution_en'])): ?>
                                <div style="margin-top: 6px;"><?php echo esc_html((string) $q['solution_en']); ?></div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
(function () {
    'use strict';
    var root = document.getElementById('cnmCbtRoot');
    if (!root) return;

    var mode      = root.getAttribute('data-mode') || 'hub';
    var restBase  = root.getAttribute('data-rest-base') || '';
    var restNonce = root.getAttribute('data-rest-nonce') || '';
    var hubUrl    = root.getAttribute('data-hub-url') || '/dashboard/rise/cbt';

    function toast(msg, type) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, type || 'info');
        }
    }

    function renderMathSafe(el) {
        if (typeof window.cnmRenderMath === 'function') {
            try { window.cnmRenderMath(el || root); } catch (e) {}
        }
    }

    function apiFetch(path, method, body) {
        var opts = {
            method: method || 'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': restNonce,
                'Content-Type': 'application/json'
            }
        };
        if (body !== undefined) {
            opts.body = JSON.stringify(body);
        }
        return fetch(restBase + path, opts).then(function (res) {
            return res.json().then(function (data) {
                if (!res.ok) {
                    throw new Error((data && data.message) ? data.message : 'Request failed');
                }
                return data;
            });
        });
    }

    if (mode === 'results') {
        renderMathSafe(document.getElementById('cnmCbtReviewList'));
        return;
    }

    if (mode === 'hub') {
        // Stream filter tabs
        var filterTabs = root.querySelectorAll('[data-stream-filter]');
        var cards = root.querySelectorAll('.cnm-cbt-test-card');
        filterTabs.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-stream-filter');
                filterTabs.forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                cards.forEach(function (card) {
                    var st = card.getAttribute('data-stream');
                    card.style.display = (target === 'ALL' || st === target) ? '' : 'none';
                });
            });
        });

        // Launch CBT test buttons
        root.querySelectorAll('.cnm-cbt-start-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var testId = parseInt(btn.getAttribute('data-test-id') || '0', 10);
                if (!testId) return;
                btn.disabled = true;
                apiFetch('/attempts/start', 'POST', { test_id: testId })
                    .then(function (res) {
                        var uid = res && res.data && res.data.attempt ? res.data.attempt.attempt_uid : '';
                        if (uid) {
                            window.location.href = hubUrl.replace(/\/$/, '') + '/attempt/' + encodeURIComponent(uid);
                        }
                    })
                    .catch(function (err) {
                        btn.disabled = false;
                        toast(err.message || 'Unable to launch CBT test.', 'error');
                    });
            });
        });
        return;
    }

    // =========================================================================
    // MODE 2: LIVE NTA CBT COCKPIT CONTROLLER
    // =========================================================================
    var bootEl = document.getElementById('cnmCbtBootstrapData');
    if (!bootEl) return;

    var attempt = JSON.parse(bootEl.textContent || '{}');
    var questions = Array.isArray(attempt.questions) ? attempt.questions : [];
    if (!questions.length) return;

    var currentIdx = 0;
    var activeSubject = questions[0].subject || '';
    var paperLang = 'en';
    var remainingSec = parseInt(attempt.remaining_seconds || 0, 10);
    var questionEnterTs = Date.now();
    var isSubmitting = false;

    var elSubjectTabs = document.getElementById('cnmCbtSubjectTabs');
    var elQHeader     = document.getElementById('cnmCbtQHeader');
    var elSecBadge    = document.getElementById('cnmCbtSectionBadge');
    var elMarksBadge  = document.getElementById('cnmCbtMarksBadge');
    var elSaveState   = document.getElementById('cnmCbtSaveState');
    var elStem        = document.getElementById('cnmCbtQStem');
    var elInputHost   = document.getElementById('cnmCbtInputHost');
    var elPaletteGrid = document.getElementById('cnmCbtPaletteGrid');
    var elClock       = document.getElementById('cnmCbtClock');
    var elClockBox    = document.getElementById('cnmCbtClockBox');

    function formatClock(sec) {
        sec = Math.max(0, sec);
        var h = Math.floor(sec / 3600);
        var m = Math.floor((sec % 3600) / 60);
        var s = sec % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }

    function updateClockUI() {
        elClock.textContent = formatClock(remainingSec);
        elClockBox.classList.remove('cnm-cbt-clock--warn', 'cnm-cbt-clock--danger');
        if (remainingSec <= 300) {
            elClockBox.classList.add('cnm-cbt-clock--danger');
        } else if (remainingSec <= 900) {
            elClockBox.classList.add('cnm-cbt-clock--warn');
        }
    }

    updateClockUI();
    var timerHandle = setInterval(function () {
        if (isSubmitting) return;
        remainingSec = Math.max(0, remainingSec - 1);
        updateClockUI();
        if (remainingSec <= 0) {
            clearInterval(timerHandle);
            submitExamNow(true);
        }
    }, 1000);

    function getSubjectsList() {
        var order = Array.isArray(attempt.subject_order) && attempt.subject_order.length
            ? attempt.subject_order.slice()
            : [];
        questions.forEach(function (q) {
            if (q.subject && order.indexOf(q.subject) === -1) {
                order.push(q.subject);
            }
        });
        return order;
    }

    function renderSubjectTabs() {
        elSubjectTabs.textContent = '';
        getSubjectsList().forEach(function (subj) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cnm-cbt-tab' + (subj === activeSubject ? ' active' : '');
            var count = questions.filter(function (q) { return q.subject === subj; }).length;
            btn.textContent = subj + ' (' + count + ')';
            btn.addEventListener('click', function () {
                var firstIdx = questions.findIndex(function (q) { return q.subject === subj; });
                if (firstIdx !== -1) {
                    jumpToQuestion(firstIdx);
                }
            });
            elSubjectTabs.appendChild(btn);
        });
    }

    function updatePaletteCounters() {
        var counts = { not_visited: 0, not_answered: 0, answered: 0, marked_review: 0, answered_and_marked: 0 };
        questions.forEach(function (q) {
            var st = q.nta_state || 'not_visited';
            if (counts[st] !== undefined) counts[st]++;
        });
        document.getElementById('cnmCntNotVisited').textContent  = String(counts.not_visited);
        document.getElementById('cnmCntNotAnswered').textContent = String(counts.not_answered);
        document.getElementById('cnmCntAnswered').textContent    = String(counts.answered);
        document.getElementById('cnmCntMarked').textContent      = String(counts.marked_review);
        document.getElementById('cnmCntAnsMarked').textContent   = String(counts.answered_and_marked);
        return counts;
    }

    function renderPaletteGrid() {
        elPaletteGrid.textContent = '';
        questions.forEach(function (q, idx) {
            if (activeSubject && q.subject !== activeSubject) return;
            var btn = document.createElement('button');
            btn.type = 'button';
            var st = q.nta_state || 'not_visited';
            btn.className = 'cnm-nta-qbtn cnm-nta-state-' + st + (idx === currentIdx ? ' active' : '');
            btn.textContent = String(q.question_order || (idx + 1));
            btn.setAttribute('aria-label', 'Question ' + (q.question_order || (idx + 1)) + ' - ' + st.replace(/_/g, ' '));
            btn.addEventListener('click', function () {
                jumpToQuestion(idx);
            });
            elPaletteGrid.appendChild(btn);
        });
        updatePaletteCounters();
    }

    function hasDraftResponse(q) {
        var r = q.response;
        if (!r) return false;
        if (q.question_type === 'numerical') return r.value !== undefined && String(r.value).trim() !== '';
        if (q.question_type === 'multi_correct') return Array.isArray(r.options) && r.options.length > 0;
        return Boolean(r.option && String(r.option).trim() !== '');
    }

    function renderCurrentQuestion() {
        var q = questions[currentIdx];
        activeSubject = q.subject || activeSubject;
        if (q.nta_state === 'not_visited') {
            q.nta_state = 'not_answered';
        }
        questionEnterTs = Date.now();

        elQHeader.textContent = 'Question ' + (q.question_order || (currentIdx + 1)) + ' of ' + questions.length + ' · ' + q.subject;
        elSecBadge.textContent = 'Section ' + (q.section_code || 'A') + ' · ' + (q.question_type || 'mcq_single').replace(/_/g, ' ').toUpperCase();
        var negStr = q.marks_negative < 0 ? String(q.marks_negative) : '0';
        elMarksBadge.textContent = (q.question_type === 'multi_correct' && q.partial_marking)
            ? '+4 / +3 / +2 / +1 / ' + negStr
            : '+' + q.marks_correct + ' / ' + negStr;

        elStem.textContent = (paperLang === 'hi' && q.stem_hi) ? q.stem_hi : q.stem_en;
        elInputHost.textContent = '';

        if (q.question_type === 'numerical') {
            renderNumericalKeypad(q);
        } else if (q.question_type === 'multi_correct') {
            renderMultiCorrectOptions(q);
        } else {
            renderSingleChoiceOptions(q);
        }

        document.getElementById('cnmCbtPrevBtn').disabled = (currentIdx <= 0);
        renderSubjectTabs();
        renderPaletteGrid();
        renderMathSafe(document.getElementById('cnmCbtStage'));
    }

    function renderSingleChoiceOptions(q) {
        var wrap = document.createElement('div');
        wrap.className = 'cnm-cbt-options';
        wrap.setAttribute('role', 'radiogroup');
        var opts = q.options || {};
        var selected = (q.response && q.response.option) ? String(q.response.option).toUpperCase() : '';

        ['A', 'B', 'C', 'D'].forEach(function (key) {
            if (!opts[key]) return;
            var lbl = document.createElement('label');
            lbl.className = 'cnm-cbt-opt' + (selected === key ? ' selected' : '');

            var inp = document.createElement('input');
            inp.type = 'radio';
            inp.name = 'cbt_q_' + q.id;
            inp.value = key;
            inp.checked = (selected === key);
            inp.addEventListener('change', function () {
                q.response = { option: key };
                wrap.querySelectorAll('.cnm-cbt-opt').forEach(function (el) { el.classList.remove('selected'); });
                lbl.classList.add('selected');
            });

            var badge = document.createElement('span');
            badge.className = 'cnm-cbt-opt-key';
            badge.textContent = key;

            var txt = document.createElement('span');
            txt.textContent = (paperLang === 'hi' && opts[key].hi) ? opts[key].hi : (opts[key].en || '');

            lbl.appendChild(inp);
            lbl.appendChild(badge);
            lbl.appendChild(txt);
            wrap.appendChild(lbl);
        });
        elInputHost.appendChild(wrap);
    }

    function renderMultiCorrectOptions(q) {
        var note = document.createElement('p');
        note.className = 'cnm-cbt-sub';
        note.style.marginBottom = '10px';
        note.textContent = 'One or more options may be correct. Select all that apply (+4 all correct, +1 each partial with zero wrong, -2 if any wrong option chosen).';
        elInputHost.appendChild(note);

        var wrap = document.createElement('div');
        wrap.className = 'cnm-cbt-options';
        var opts = q.options || {};
        var selectedSet = (q.response && Array.isArray(q.response.options)) ? q.response.options.slice() : [];

        ['A', 'B', 'C', 'D'].forEach(function (key) {
            if (!opts[key]) return;
            var isSel = selectedSet.indexOf(key) !== -1;
            var lbl = document.createElement('label');
            lbl.className = 'cnm-cbt-opt' + (isSel ? ' selected' : '');

            var inp = document.createElement('input');
            inp.type = 'checkbox';
            inp.value = key;
            inp.checked = isSel;
            inp.addEventListener('change', function () {
                var idx = selectedSet.indexOf(key);
                if (inp.checked && idx === -1) selectedSet.push(key);
                if (!inp.checked && idx !== -1) selectedSet.splice(idx, 1);
                selectedSet.sort();
                q.response = selectedSet.length ? { options: selectedSet.slice() } : null;
                lbl.classList.toggle('selected', inp.checked);
            });

            var badge = document.createElement('span');
            badge.className = 'cnm-cbt-opt-key';
            badge.textContent = key;

            var txt = document.createElement('span');
            txt.textContent = (paperLang === 'hi' && opts[key].hi) ? opts[key].hi : (opts[key].en || '');

            lbl.appendChild(inp);
            lbl.appendChild(badge);
            lbl.appendChild(txt);
            wrap.appendChild(lbl);
        });
        elInputHost.appendChild(wrap);
    }

    function renderNumericalKeypad(q) {
        var box = document.createElement('div');
        box.className = 'cnm-cbt-num-box';

        var lbl = document.createElement('label');
        lbl.className = 'cnm-cbt-sub';
        lbl.style.display = 'block';
        lbl.style.marginBottom = '8px';
        lbl.textContent = 'Section B · Enter Numerical Value using On-Screen Keypad';

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'cnm-cbt-num-display';
        input.id = 'cnmCbtNumInput';
        input.setAttribute('inputmode', 'decimal');
        input.placeholder = 'Enter numeric value';
        input.value = (q.response && q.response.value !== undefined && q.response.value !== null) ? String(q.response.value) : '';

        function syncVal(val) {
            var cleaned = String(val).replace(/[^0-9.\-]/g, '');
            input.value = cleaned;
            q.response = cleaned.trim() !== '' ? { value: cleaned.trim() } : null;
        }
        input.addEventListener('input', function () { syncVal(input.value); });

        var pad = document.createElement('div');
        pad.className = 'cnm-cbt-keypad';
        var keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '-', '0', '.', 'Backspace', 'Clear'];
        keys.forEach(function (k) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cnm-cbt-key' + (k === 'Backspace' ? ' cnm-cbt-key--wide' : '') + (k === 'Clear' ? ' cnm-cbt-key--danger' : '');
            btn.textContent = k === 'Backspace' ? '⌫ Backspace' : k;
            btn.addEventListener('click', function () {
                var cur = input.value;
                if (k === 'Clear') {
                    syncVal('');
                } else if (k === 'Backspace') {
                    syncVal(cur.slice(0, -1));
                } else if (k === '.' && cur.indexOf('.') !== -1) {
                    return;
                } else if (k === '-') {
                    syncVal(cur.startsWith('-') ? cur.slice(1) : ('-' + cur));
                } else {
                    syncVal(cur + k);
                }
            });
            pad.appendChild(btn);
        });

        box.appendChild(lbl);
        box.appendChild(input);
        box.appendChild(pad);
        elInputHost.appendChild(box);
    }

    function persistCurrentQuestion(action, nextIdx) {
        var q = questions[currentIdx];
        var deltaSec = Math.max(0, Math.round((Date.now() - questionEnterTs) / 1000));
        var hasAns = hasDraftResponse(q);

        if (action === 'clear') {
            q.response = null;
            q.nta_state = 'not_answered';
        } else if (action === 'mark_review') {
            q.nta_state = hasAns ? 'answered_and_marked' : 'marked_review';
        } else if (action === 'save') {
            q.nta_state = hasAns ? 'answered' : 'not_answered';
        } else if (action === 'visit') {
            if (q.nta_state === 'not_visited') {
                q.nta_state = hasAns ? 'answered' : 'not_answered';
            }
        }

        elSaveState.textContent = 'Saving...';
        renderPaletteGrid();

        apiFetch('/attempts/' + encodeURIComponent(attempt.attempt_uid) + '/response', 'POST', {
            question_id: q.id,
            action: action,
            nta_state: q.nta_state,
            response: q.response,
            time_spent_delta: deltaSec
        }).then(function (res) {
            if (res && res.data && res.data.auto_submitted) {
                window.location.reload();
                return;
            }
            if (res && res.data && typeof res.data.remaining_seconds === 'number') {
                remainingSec = res.data.remaining_seconds;
                updateClockUI();
            }
            elSaveState.textContent = 'Synced';
        }).catch(function (err) {
            elSaveState.textContent = 'Sync warning';
            toast(err.message || 'Could not sync response.', 'error');
        });

        if (typeof nextIdx === 'number' && nextIdx >= 0 && nextIdx < questions.length) {
            currentIdx = nextIdx;
            renderCurrentQuestion();
        } else if (action === 'clear') {
            renderCurrentQuestion();
        }
    }

    function jumpToQuestion(targetIdx) {
        if (targetIdx === currentIdx) return;
        persistCurrentQuestion('visit', targetIdx);
    }

    function submitExamNow(isAuto) {
        if (isSubmitting) return;
        isSubmitting = true;
        var submitBtn = document.getElementById('cnmCbtSubmitBtn');
        if (submitBtn) submitBtn.disabled = true;

        apiFetch('/attempts/' + encodeURIComponent(attempt.attempt_uid) + '/submit', 'POST', {})
            .then(function () {
                toast(isAuto ? 'Time up! Test submitted and graded.' : 'CBT test submitted & graded!', 'success');
                window.location.reload();
            })
            .catch(function (err) {
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
                toast(err.message || 'Submission failed. Please retry.', 'error');
            });
    }

    document.getElementById('cnmCbtSaveNextBtn').addEventListener('click', function () {
        var next = (currentIdx + 1 < questions.length) ? currentIdx + 1 : currentIdx;
        persistCurrentQuestion('save', next);
    });
    document.getElementById('cnmCbtMarkNextBtn').addEventListener('click', function () {
        var next = (currentIdx + 1 < questions.length) ? currentIdx + 1 : currentIdx;
        persistCurrentQuestion('mark_review', next);
    });
    document.getElementById('cnmCbtClearBtn').addEventListener('click', function () {
        persistCurrentQuestion('clear');
    });
    document.getElementById('cnmCbtPrevBtn').addEventListener('click', function () {
        if (currentIdx > 0) jumpToQuestion(currentIdx - 1);
    });
    document.getElementById('cnmCbtLangBtn').addEventListener('click', function () {
        paperLang = (paperLang === 'en') ? 'hi' : 'en';
        renderCurrentQuestion();
    });
    document.getElementById('cnmCbtSubmitBtn').addEventListener('click', function () {
        var c = updatePaletteCounters();
        var summary = 'Answered: ' + c.answered + ' | Answered & Marked (Evaluated): ' + c.answered_and_marked
            + ' | Marked Only: ' + c.marked_review + ' | Not Answered/Visited: ' + (c.not_answered + c.not_visited)
            + '. Seal and grade your CBT attempt now?';
        if (window.CNMUI && typeof window.CNMUI.confirm === 'function') {
            window.CNMUI.confirm(summary, {
                title: 'Submit NTA CBT Mock Test?',
                confirmText: 'Submit & Grade',
                cancelText: 'Return to Exam'
            }).then(function (ok) {
                if (ok) submitExamNow(false);
            });
        } else {
            submitExamNow(false);
        }
    });

    renderCurrentQuestion();
})();
</script>
