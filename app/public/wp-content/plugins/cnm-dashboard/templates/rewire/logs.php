<?php
/**
 * REWIRE Mindset Logs Template
 * Renders Inner Critic Log, Learning Ledger (Mistakes), and Daily Win Log.
 *
 * @var array $logs
 * @var array $prompts
 * @var int $studentId
 */

$criticLogs = $logs['critic_logs'] ?? [];
$mistakes   = $logs['learning_ledger'] ?? [];
$dailyWins  = $logs['daily_wins'] ?? [];

$criticNames = $prompts['critic_suggested_names'] ?? [];
$errorTypes  = $prompts['error_types'] ?? [];
$revision    = (int) ($logs['revision'] ?? 1);
?>
<div class="cnm-rewire-container" id="cnm-rewire-logs-root" data-revision="<?php echo esc_attr((string)$revision); ?>" data-student-id="<?php echo esc_attr((string)$studentId); ?>">
    <!-- Mental Armor Studio navigation (Workspace / Logs / Contracts / Bio-Reset) -->
    <nav class="cnm-rw-studio-nav" aria-label="REWIRE Mental Armor Studio">
        <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🧭</span><span>Workspace</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>" class="cnm-rw-studio-link is-active" aria-current="page"><span aria-hidden="true">📓</span><span>Logs</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🎯</span><span>Contracts</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🌬️</span><span>Bio-Reset</span></a>
    </nav>
    <!-- Header -->
    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge">REWIRE · Evidence &amp; Externalization Logs</div>
        <h1>Mindset &amp; Pattern Logs</h1>
        <p class="cnm-rewire-hero-lead">
            Concrete evidence journals that turn setbacks into clear learning steps. Externalize unhelpful self-talk, 
            systematically reframe mistakes, and record proof of persistence.
        </p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <span>[Private to student] Your logs are strictly private and never shared without your explicit action.</span>
        </div>
    </div>

    <!-- Navigation Strip -->
    <div class="cnm-rewire-nav-strip" role="tablist" aria-label="Logs sections">
        <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-rewire-tab-btn">
            &larr; Mindset Workspace
        </a>
        <button type="button" class="cnm-rewire-tab-btn active" role="tab" aria-selected="true" aria-controls="section-critic" id="tab-critic">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M16 16s-1.5-2-4-2-4 2-4 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
            Inner Critic Log (<?php echo count($criticLogs); ?>)
        </button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" aria-controls="section-ledger" id="tab-ledger">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
            Learning Ledger (<?php echo count($mistakes); ?>)
        </button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" aria-controls="section-wins" id="tab-wins">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.45 1-1 1H7"/><path d="M14 14.66V17c0 .55.45 1 1 1h2"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2z"/></svg>
            Daily Win Log (<?php echo count($dailyWins); ?>)
        </button>
    </div>

    <!-- Toast Notification -->
    <div id="cnm-rewire-toast" class="cnm-rewire-toast" role="alert" aria-live="polite">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
        <span id="cnm-rewire-toast-text">Entry recorded successfully.</span>
    </div>

    <!-- Inline Conflict Banner -->
    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner" style="display: none; background: #2B1515; border: 1px solid #EF4444; border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; color: #FCA5A5; font-size: 14px;" role="alert">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#EF4444" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span id="cnm-rewire-conflict-msg">Workspace was updated in another tab or session. Your local changes are preserved in draft.</span>
            </div>
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" onclick="window.location.reload();" style="border-color: #EF4444; color: #FEE2E2; padding: 6px 14px; font-size: 13px;">
                Reload &amp; Reconcile
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- LOG 1: INNER CRITIC EXTERNALIZATION LOG -->
    <!-- ================================================================= -->
    <div id="section-critic" class="cnm-rewire-section" role="tabpanel" aria-labelledby="tab-critic">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">Inner Critic Externalization Log</h2>
                    <p class="cnm-rewire-card-sub">Separating the voice from the truth. By naming the critic, you strip away its authority and create objective distance.</p>
                </div>
            </div>

            <!-- New Entry Form -->
            <form id="form-critic-entry" style="background: #0D1624; border: 1px solid #203148; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <h3 style="color: #F4F7FC; font-size: 15px; margin: 0 0 14px;">Log a Critic Moment</h3>
                <!-- Wave 2: 1-tap thinking-trap chips (fill only empty fields; you can edit everything) -->
                <div class="cnm-rw-trap-block" id="cnmRwTrapChips">
                    <span class="cnm-rw-trap-label" id="cnmRwTrapLabel">Quick start: which thinking trap showed up?</span>
                    <div class="cnm-rw-trap-chips" role="group" aria-labelledby="cnmRwTrapLabel">
                        <button type="button" class="cnm-rw-chip" data-trap="rank" aria-pressed="false">🎯 Rank Catastrophizing</button>
                        <button type="button" class="cnm-rw-chip" data-trap="comparison" aria-pressed="false">⚖️ Comparison Spiral</button>
                        <button type="button" class="cnm-rw-chip" data-trap="perfectionism" aria-pressed="false">🧊 Perfectionism Freeze</button>
                        <button type="button" class="cnm-rw-chip" data-trap="tilt" aria-pressed="false">📉 Post-Mock Tilt</button>
                    </div>
                    <p class="cnm-rw-trap-hint" id="cnmRwTrapHint" aria-live="polite">Tapping a chip only fills empty boxes with a starter you can rewrite in your own words.</p>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 14px;">
                    <div>
                        <label for="critic-name-select" class="cnm-rewire-label">Critic's Name:</label>
                        <select id="critic-name-select" class="cnm-rewire-select" style="min-height: 44px;">
                            <?php foreach ($criticNames as $cn): ?>
                                <option value="<?php echo esc_attr($cn['name']); ?>"><?php echo esc_html($cn['name'] . ' (' . $cn['meaning'] . ')'); ?></option>
                            <?php endforeach; ?>
                            <option value="Custom">Custom Name...</option>
                        </select>
                        <input type="text" id="critic-custom-name" class="cnm-rewire-input" placeholder="Type custom name..." style="display: none; margin-top: 8px; min-height: 44px;">
                    </div>
                    <div>
                        <label for="critic-trigger-input" class="cnm-rewire-label">When Did It Appear (Trigger)?</label>
                        <input type="text" id="critic-trigger-input" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Right before starting mock test or hard problem">
                        <span class="cnm-draft-indicator" id="draft-ind-critic-trigger-input" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="critic-phrase-input" class="cnm-rewire-label">The Critic's Exact Phrase (Negative Script):</label>
                    <input type="text" id="critic-phrase-input" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. 'You are going to run out of time and fail.'">
                    <span class="cnm-draft-indicator" id="draft-ind-critic-phrase-input" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="critic-reframe-input" class="cnm-rewire-label">Anti-Critic Protocol Reframe (Acknowledge &rarr; Externalize &rarr; Refocus):</label>
                    <textarea id="critic-reframe-input" class="cnm-rewire-textarea" placeholder="e.g. 'Thanks for the feedback, Pappu, but that is not helpful right now. I am focusing on Question 1.'"></textarea>
                    <span class="cnm-draft-indicator" id="draft-ind-critic-reframe-input" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <button type="submit" id="btn-submit-critic" class="cnm-rewire-btn cnm-rewire-btn-primary">
                    Record Critic Entry
                </button>
            </form>

            <!-- Entries List -->
            <h3 style="color: #F4F7FC; font-size: 16px; margin: 0 0 14px;">Recent Externalization Entries</h3>
            <div id="critic-entries-list" class="cnm-rewire-entry-list">
                <?php if (empty($criticLogs)): ?>
                    <p style="color: #7E8B9B; font-size: 13.5px;" id="empty-critic-msg">No critic moments logged yet. Externalize your doubts whenever anxiety arises.</p>
                <?php else: ?>
                    <?php foreach ($criticLogs as $c): ?>
                        <div class="cnm-rewire-entry-card">
                            <div class="cnm-rewire-entry-header">
                                <span class="cnm-rewire-badge cnm-rewire-badge-critic"><?php echo esc_html($c['critic_name'] ?? 'The Critic'); ?></span>
                                <span class="cnm-rewire-entry-date"><?php echo esc_html($c['logged_at'] ?? ''); ?></span>
                            </div>
                            <div style="color: #F87171; font-weight: 600; font-size: 14.5px; margin-bottom: 6px;">
                                &ldquo;<?php echo esc_html($c['phrase'] ?? ''); ?>&rdquo;
                            </div>
                            <?php if (!empty($c['trigger'])): ?>
                                <div style="color: #8E9CAE; font-size: 12.5px; margin-bottom: 8px;">
                                    <strong>Trigger:</strong> <?php echo esc_html($c['trigger']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($c['reframe'])): ?>
                                <div style="background: rgba(16, 185, 129, 0.08); border-left: 3px solid #10B981; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #D1FAE5; font-size: 13px;">
                                    <strong>Reframe:</strong> <?php echo esc_html($c['reframe']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- LOG 2: THE LEARNING LEDGER (MASTERING MISTAKES) -->
    <!-- ================================================================= -->
    <div id="section-ledger" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-ledger">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">The Learning Ledger: Mastering Mistakes</h2>
                    <p class="cnm-rewire-card-sub">Converting gaps into actionable learning. Focus not on marks lost, but on root causes and corrective steps.</p>
                </div>
            </div>

            <!-- New Mistake Form -->
            <form id="form-ledger-entry" style="background: #0D1624; border: 1px solid #203148; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <h3 style="color: #F4F7FC; font-size: 15px; margin: 0 0 14px;">Log an Error for Reassessment</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label for="ledger-date" class="cnm-rewire-label">Date:</label>
                        <input type="date" id="ledger-date" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo current_time('Y-m-d'); ?>">
                    </div>
                    <div>
                        <label for="ledger-subject" class="cnm-rewire-label">Subject &amp; Topic:</label>
                        <input type="text" id="ledger-subject" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. Physics · Rotational Motion">
                    </div>
                    <div>
                        <label for="ledger-source" class="cnm-rewire-label">Test / Problem Source:</label>
                        <input type="text" id="ledger-source" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Mock Test 4, Q.22">
                    </div>
                    <div>
                        <label for="ledger-error-type" class="cnm-rewire-label">Error Type:</label>
                        <select id="ledger-error-type" class="cnm-rewire-select" style="min-height: 44px;">
                            <option value="A">Type A: Calculation / Rushing Error</option>
                            <option value="B">Type B: Conceptual Gap</option>
                            <option value="C">Type C: Misreading / Interpretation</option>
                            <option value="D">Type D: Time Management / Pressure</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="ledger-root-cause" class="cnm-rewire-label">Root Cause Analysis (Why did this error happen?):</label>
                    <textarea id="ledger-root-cause" class="cnm-rewire-textarea" required placeholder="Be honest: e.g. Rushed the algebra and used the wrong sign; did not write down intermediate step."></textarea>
                    <span class="cnm-draft-indicator" id="draft-ind-ledger-root-cause" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 14px;">
                    <div>
                        <label for="ledger-corrective-action" class="cnm-rewire-label">Corrective Action (What will I do to address this?):</label>
                        <input type="text" id="ledger-corrective-action" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. Solve 5 similar torque balance problems with step-by-step sign checks.">
                        <span class="cnm-draft-indicator" id="draft-ind-ledger-corrective-action" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>
                    <div>
                        <label for="ledger-review-date" class="cnm-rewire-label">Review Date:</label>
                        <input type="date" id="ledger-review-date" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo date('Y-m-d', strtotime('+3 days')); ?>">
                    </div>
                </div>

                <button type="submit" id="btn-submit-ledger" class="cnm-rewire-btn cnm-rewire-btn-primary">
                    Record Mistake in Ledger
                </button>
            </form>

            <!-- Entries List -->
            <h3 style="color: #F4F7FC; font-size: 16px; margin: 0 0 14px;">Tracked Mistakes &amp; Reassessment</h3>
            <div id="ledger-entries-list" class="cnm-rewire-entry-list">
                <?php if (empty($mistakes)): ?>
                    <p style="color: #7E8B9B; font-size: 13.5px;" id="empty-ledger-msg">No mistakes logged yet. Every mistake logged is a gap permanently closed.</p>
                <?php else: ?>
                    <?php foreach ($mistakes as $m): 
                        $typeCode = $m['error_type'] ?? 'A';
                        $isReviewed = ($m['status'] ?? '') === 'reviewed';
                    ?>
                        <div class="cnm-rewire-entry-card" id="ledger-row-<?php echo esc_attr($m['id'] ?? ''); ?>">
                            <div class="cnm-rewire-entry-header">
                                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                    <span class="cnm-rewire-badge cnm-rewire-badge-error-<?php echo strtolower($typeCode); ?>">
                                        Type <?php echo esc_html($typeCode); ?>
                                    </span>
                                    <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($m['subject'] ?? ''); ?></strong>
                                    <span style="color: #8E9CAE; font-size: 12.5px;">(<?php echo esc_html($m['source_name'] ?? ''); ?>)</span>
                                </div>
                                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                    <span class="cnm-rewire-entry-date">Review: <?php echo esc_html($m['review_date'] ?? 'Not set'); ?></span>
                                    <button type="button" class="cnm-rewire-btn <?php echo $isReviewed ? 'cnm-rewire-btn-ghost' : 'cnm-rewire-btn-secondary'; ?> btn-toggle-ledger-status" data-id="<?php echo esc_attr($m['id'] ?? ''); ?>" data-status="<?php echo $isReviewed ? 'pending_review' : 'reviewed'; ?>" style="min-height: 44px; min-width: 44px; padding: 6px 14px; font-size: 13px;">
                                        <?php echo $isReviewed ? '✓ Reviewed' : 'Mark Reviewed'; ?>
                                    </button>
                                </div>
                            </div>
                            <div style="font-size: 13.5px; color: #BBC7D8; margin-bottom: 6px;">
                                <strong>Root Cause:</strong> <?php echo esc_html($m['root_cause'] ?? ''); ?>
                            </div>
                            <div style="background: rgba(242, 184, 75, 0.08); border-left: 3px solid #F2B84B; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #FEEBC8; font-size: 13px;">
                                <strong>Corrective Action:</strong> <?php echo esc_html($m['corrective_action'] ?? ''); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- LOG 3: THE DAILY WIN LOG -->
    <!-- ================================================================= -->
    <div id="section-wins" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-wins">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">The Daily Win Log: Building Your Evidence Journal</h2>
                    <p class="cnm-rewire-card-sub">Tracking consistency over external results. Concrete proof that you show up, engage, and improve daily.</p>
                </div>
            </div>

            <!-- Wave 2: Win-day evidence counter (celebrates logged days; no chains to break, a gap never erases anything) -->
            <div class="cnm-rw-win-evidence" id="cnmRwWinEvidence" aria-live="polite">
                <div class="cnm-rw-win-stat">
                    <span class="cnm-rw-win-num" id="cnmRwWinDays">0</span>
                    <span class="cnm-rw-win-cap">Win days logged</span>
                </div>
                <div class="cnm-rw-win-stat">
                    <span class="cnm-rw-win-num" id="cnmRwWinWeek">0</span>
                    <span class="cnm-rw-win-cap">In the last 7 days</span>
                </div>
                <div class="cnm-rw-win-stat">
                    <span class="cnm-rw-win-num" id="cnmRwWinMonth">0</span>
                    <span class="cnm-rw-win-cap">In the last 30 days</span>
                </div>
                <p class="cnm-rw-win-note" id="cnmRwWinNote">Every logged day stays in your evidence journal. A gap never erases it.</p>
            </div>

            <!-- New Win Form -->
            <form id="form-win-entry" style="background: #0D1624; border: 1px solid #203148; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <h3 style="color: #F4F7FC; font-size: 15px; margin: 0 0 14px;">Log Today's Wins</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label for="win-date" class="cnm-rewire-label">Date:</label>
                        <input type="date" id="win-date" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo current_time('Y-m-d'); ?>">
                    </div>
                    <div>
                        <label for="win-day" class="cnm-rewire-label">Day of Week:</label>
                        <input type="text" id="win-day" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo current_time('l'); ?>">
                    </div>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="win-effort" class="cnm-rewire-label">Specific Win #1 (Effort):</label>
                    <input type="text" id="win-effort" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. Completed full study block for Math without phone checks.">
                    <span class="cnm-draft-indicator" id="draft-ind-win-effort" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="win-discipline" class="cnm-rewire-label">Specific Win #2 (Discipline):</label>
                    <input type="text" id="win-discipline" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Started morning session on time as planned.">
                    <span class="cnm-draft-indicator" id="draft-ind-win-discipline" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="win-learning" class="cnm-rewire-label">Specific Win #3 (Mistake Correction / Learning):</label>
                    <input type="text" id="win-learning" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Found the conceptual error in wave optics and fixed it.">
                    <span class="cnm-draft-indicator" id="draft-ind-win-learning" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <div class="cnm-rewire-form-group">
                    <label for="win-persistence" class="cnm-rewire-label">Proof of Persistence:</label>
                    <input type="text" id="win-persistence" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Showed up and completed my chosen MVD with patience.">
                    <span class="cnm-draft-indicator" id="draft-ind-win-persistence" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                </div>

                <button type="submit" id="btn-submit-win" class="cnm-rewire-btn cnm-rewire-btn-primary">
                    Record Daily Win
                </button>
            </form>

            <!-- Entries List -->
            <h3 style="color: #F4F7FC; font-size: 16px; margin: 0 0 14px;">Recent Daily Wins</h3>
            <div id="win-entries-list" class="cnm-rewire-entry-list">
                <?php if (empty($dailyWins)): ?>
                    <p style="color: #7E8B9B; font-size: 13.5px;" id="empty-win-msg">No wins logged yet. At the end of every study day, secure your proof of persistence.</p>
                <?php else: ?>
                    <?php foreach ($dailyWins as $w): ?>
                        <div class="cnm-rewire-entry-card" data-win-date="<?php echo esc_attr((string) ($w['date'] ?? '')); ?>">
                            <div class="cnm-rewire-entry-header">
                                <span class="cnm-rewire-badge cnm-rewire-badge-win">★ Win</span>
                                <span class="cnm-rewire-entry-date"><?php echo esc_html(($w['day'] ?? '') . ' · ' . ($w['date'] ?? '')); ?></span>
                            </div>
                            <div style="font-size: 13.5px; line-height: 1.5; color: #BBC7D8;">
                                <div><strong>Effort:</strong> <?php echo esc_html($w['win_effort'] ?? ''); ?></div>
                                <?php if (!empty($w['win_discipline'])): ?>
                                    <div><strong>Discipline:</strong> <?php echo esc_html($w['win_discipline']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($w['win_learning'])): ?>
                                    <div><strong>Learning:</strong> <?php echo esc_html($w['win_learning']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($w['proof_persistence'])): ?>
                                    <div style="color: #34D399; margin-top: 4px;"><strong>Persistence:</strong> <?php echo esc_html($w['proof_persistence']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';

    const root = document.getElementById('cnm-rewire-logs-root');
    const studentId = root ? (root.getAttribute('data-student-id') || '0') : '0';
    let currentRevision = root ? parseInt(root.getAttribute('data-revision') || '1', 10) : 1;

    function escHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function generateActionId(prefix) {
        return (prefix || 'act_rw_log_') + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    // Stable pending action_id per form scope (reused across retries until success)
    function getPendingActionId(scope) {
        const k = `cnm_rewire_pending_act_${studentId}_${scope}`;
        let act = localStorage.getItem(k);
        if (!act) {
            act = generateActionId('act_' + scope + '_');
            localStorage.setItem(k, act);
        }
        return act;
    }

    function clearPendingActionId(scope) {
        try {
            localStorage.removeItem(`cnm_rewire_pending_act_${studentId}_${scope}`);
        } catch (e) {}
    }

    // Inline conflict banner helper
    function showConflictBanner(msg) {
        const banner = document.getElementById('cnm-rewire-conflict-banner');
        const msgEl = document.getElementById('cnm-rewire-conflict-msg');
        if (msg && msgEl) {
            msgEl.textContent = msg;
        }
        if (banner) {
            banner.style.display = 'block';
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function draftKey(fieldId) {
        return `cnm_rewire_draft_${studentId}_${fieldId}`;
    }

    function saveDraft(fieldId, val) {
        try {
            if (val && val.trim() !== '') {
                localStorage.setItem(draftKey(fieldId), val);
            } else {
                localStorage.removeItem(draftKey(fieldId));
            }
        } catch (e) {}
    }

    function clearDraft(fieldId) {
        try {
            localStorage.removeItem(draftKey(fieldId));
            const ind = document.getElementById('draft-ind-' + fieldId);
            if (ind) ind.style.display = 'none';
        } catch (e) {}
    }

    function restoreDraft(fieldId) {
        try {
            const saved = localStorage.getItem(draftKey(fieldId));
            const elem = document.getElementById(fieldId);
            if (saved && elem && saved !== elem.value) {
                elem.value = saved;
                const ind = document.getElementById('draft-ind-' + fieldId);
                if (ind) ind.style.display = 'block';
            }
        } catch (e) {}
    }

    const logScopeMap = {
        'critic-trigger-input': 'crit',
        'critic-phrase-input': 'crit',
        'critic-reframe-input': 'crit',
        'ledger-root-cause': 'ledger',
        'ledger-corrective-action': 'ledger',
        'win-effort': 'win',
        'win-discipline': 'win',
        'win-learning': 'win',
        'win-persistence': 'win'
    };

    const logDraftFields = Object.keys(logScopeMap);

    logDraftFields.forEach(id => {
        restoreDraft(id);
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => {
                saveDraft(id, el.value);
                clearPendingActionId(logScopeMap[id]);
            });
        }
    });

    ['critic-name-select', 'critic-custom-name'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('crit'));
            el.addEventListener('input', () => clearPendingActionId('crit'));
        }
    });
    ['ledger-date', 'ledger-subject', 'ledger-source', 'ledger-error-type', 'ledger-review-date'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('ledger'));
            el.addEventListener('input', () => clearPendingActionId('ledger'));
        }
    });
    ['win-date', 'win-day'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('win'));
            el.addEventListener('input', () => clearPendingActionId('win'));
        }
    });

    // Mobile Drawer Focus-Trap and Escape Key Handling
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const sidebar = document.getElementById('cnmSidebar');
            const menuBtn = document.getElementById('menu');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                sidebar.classList.remove('active', 'open');
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                    menuBtn.focus();
                }
            }
        } else if (e.key === 'Tab') {
            const sidebar = document.getElementById('cnmSidebar');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                const focusables = sidebar.querySelectorAll('a, button, input, [tabindex="0"]');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        }
    });

    const tabBtns = document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]');
    const sections = document.querySelectorAll('.cnm-rewire-section');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => {
                b.classList.remove('active');
                b.setAttribute('aria-selected', 'false');
            });
            sections.forEach(s => s.style.display = 'none');

            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
            const targetId = btn.getAttribute('aria-controls');
            const targetSection = document.getElementById(targetId);
            if (targetSection) {
                targetSection.style.display = 'block';
            }
        });
    });

    function showToast(msg) {
        const toast = document.getElementById('cnm-rewire-toast');
        const text = document.getElementById('cnm-rewire-toast-text');
        if (toast && text) {
            text.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3500);
        }
    }

    const restRoot = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\/$/, '') : '/wp-json';
    const restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

    // Critic custom name toggle
    const criticSelect = document.getElementById('critic-name-select');
    const criticCustom = document.getElementById('critic-custom-name');
    if (criticSelect && criticCustom) {
        criticSelect.addEventListener('change', () => {
            criticCustom.style.display = (criticSelect.value === 'Custom') ? 'block' : 'none';
        });
    }

    // Submit Critic Entry
    const formCritic = document.getElementById('form-critic-entry');
    if (formCritic) {
        formCritic.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('btn-submit-critic');
            btn.disabled = true;

            const actionId = getPendingActionId('crit');
            const name = (criticSelect.value === 'Custom') ? criticCustom.value.trim() : criticSelect.value;
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                critic_name: name || 'The Critic',
                trigger: document.getElementById('critic-trigger-input').value,
                phrase: document.getElementById('critic-phrase-input').value,
                reframe: document.getElementById('critic-reframe-input').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/critic-log`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('crit');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('crit');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Critic moment logged.');
                    formCritic.reset();
                    ['critic-trigger-input', 'critic-phrase-input', 'critic-reframe-input'].forEach(clearDraft);
                    const list = document.getElementById('critic-entries-list');
                    const empty = document.getElementById('empty-critic-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <span class="cnm-rewire-badge cnm-rewire-badge-critic">${escHtml(d.data.critic_name)}</span>
                            <span class="cnm-rewire-entry-date">${escHtml(d.data.logged_at)}</span>
                        </div>
                        <div style="color: #F87171; font-weight: 600; font-size: 14.5px; margin-bottom: 6px;">
                            &ldquo;${escHtml(d.data.phrase)}&rdquo;
                        </div>
                        ${d.data.trigger ? `<div style="color: #8E9CAE; font-size: 12.5px; margin-bottom: 8px;"><strong>Trigger:</strong> ${escHtml(d.data.trigger)}</div>` : ''}
                        ${d.data.reframe ? `<div style="background: rgba(16, 185, 129, 0.08); border-left: 3px solid #10B981; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #D1FAE5; font-size: 13px;"><strong>Reframe:</strong> ${escHtml(d.data.reframe)}</div>` : ''}
                    `;
                    list.insertBefore(card, list.firstChild);
                } else {
                    showToast('Error: ' + (d.error || 'Failed to save critic entry.'));
                }
            } catch (err) {
                showToast('Network error while saving critic entry.');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Submit Learning Ledger Entry
    const formLedger = document.getElementById('form-ledger-entry');
    if (formLedger) {
        formLedger.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('btn-submit-ledger');
            btn.disabled = true;

            const actionId = getPendingActionId('ledger');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                date: document.getElementById('ledger-date').value,
                subject: document.getElementById('ledger-subject').value,
                source_name: document.getElementById('ledger-source').value,
                error_type: document.getElementById('ledger-error-type').value,
                root_cause: document.getElementById('ledger-root-cause').value,
                corrective_action: document.getElementById('ledger-corrective-action').value,
                review_date: document.getElementById('ledger-review-date').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/learning-ledger`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('ledger');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('ledger');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Mistake logged in Learning Ledger.');
                    formLedger.reset();
                    ['ledger-root-cause', 'ledger-corrective-action'].forEach(clearDraft);
                    document.getElementById('ledger-date').value = '<?php echo current_time("Y-m-d"); ?>';
                    const list = document.getElementById('ledger-entries-list');
                    const empty = document.getElementById('empty-ledger-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.id = `ledger-row-${escHtml(d.data.id)}`;
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <span class="cnm-rewire-badge cnm-rewire-badge-error-${escHtml(d.data.error_type ? d.data.error_type.toLowerCase() : 'a')}">Type ${escHtml(d.data.error_type)}</span>
                                <strong style="color: #F4F7FC; font-size: 14px;">${escHtml(d.data.subject)}</strong>
                                <span style="color: #8E9CAE; font-size: 12.5px;">(${escHtml(d.data.source_name)})</span>
                            </div>
                            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                <span class="cnm-rewire-entry-date">Review: ${escHtml(d.data.review_date)}</span>
                                <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary btn-toggle-ledger-status" data-id="${escHtml(d.data.id)}" data-status="reviewed" style="min-height: 44px; min-width: 44px; padding: 6px 14px; font-size: 13px;">Mark Reviewed</button>
                            </div>
                        </div>
                        <div style="font-size: 13.5px; color: #BBC7D8; margin-bottom: 6px;">
                            <strong>Root Cause:</strong> ${escHtml(d.data.root_cause)}
                        </div>
                        <div style="background: rgba(242, 184, 75, 0.08); border-left: 3px solid #F2B84B; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #FEEBC8; font-size: 13px;">
                            <strong>Corrective Action:</strong> ${escHtml(d.data.corrective_action)}
                        </div>
                    `;
                    list.insertBefore(card, list.firstChild);
                    bindLedgerButtons();
                } else {
                    showToast('Error: ' + (d.error || 'Failed to save mistake entry.'));
                }
            } catch (err) {
                showToast('Network error while saving mistake entry.');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Toggle ledger status
    function bindLedgerButtons() {
        document.querySelectorAll('.btn-toggle-ledger-status').forEach(btn => {
            btn.onclick = async () => {
                const id = btn.getAttribute('data-id');
                const status = btn.getAttribute('data-status');
                const actionId = generateActionId('act_status_');
                try {
                    const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/learning-ledger/status`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce,
                            'X-Action-ID': actionId,
                            'X-Expected-Revision': String(currentRevision)
                        },
                        body: JSON.stringify({
                            action_id: actionId,
                            expected_revision: currentRevision,
                            entry_id: id,
                            status: status
                        })
                    });
                    if (res.status === 409) {
                        showConflictBanner('Workspace was modified in another tab or session. Please reload to sync.');
                        return;
                    }
                    const d = await res.json();
                    if (d.success) {
                        if (d.data && d.data.revision) {
                            currentRevision = d.data.revision;
                        }
                        const isRev = (status === 'reviewed');
                        btn.textContent = isRev ? '✓ Reviewed' : 'Mark Reviewed';
                        btn.className = `cnm-rewire-btn ${isRev ? 'cnm-rewire-btn-ghost' : 'cnm-rewire-btn-secondary'} btn-toggle-ledger-status`;
                        btn.setAttribute('data-status', isRev ? 'pending_review' : 'reviewed');
                        showToast(isRev ? 'Mistake marked as reviewed.' : 'Mistake reopened.');
                    } else {
                        showToast('Failed to update status: ' + (d.error || 'Server error'));
                    }
                } catch (e) {
                    showToast('Network error while updating status.');
                }
            };
        });
    }
    bindLedgerButtons();

    // Submit Daily Win Entry
    const formWin = document.getElementById('form-win-entry');
    if (formWin) {
        formWin.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('btn-submit-win');
            btn.disabled = true;

            const actionId = getPendingActionId('win');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                date: document.getElementById('win-date').value,
                day: document.getElementById('win-day').value,
                win_effort: document.getElementById('win-effort').value,
                win_discipline: document.getElementById('win-discipline').value,
                win_learning: document.getElementById('win-learning').value,
                proof_persistence: document.getElementById('win-persistence').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/win-log`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('win');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('win');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Daily win recorded.');
                    formWin.reset();
                    ['win-effort', 'win-discipline', 'win-learning', 'win-persistence'].forEach(clearDraft);
                    document.getElementById('win-date').value = '<?php echo current_time("Y-m-d"); ?>';
                    document.getElementById('win-day').value = '<?php echo current_time("l"); ?>';
                    const list = document.getElementById('win-entries-list');
                    const empty = document.getElementById('empty-win-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.setAttribute('data-win-date', String((d.data && d.data.date) || ''));
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <span class="cnm-rewire-badge cnm-rewire-badge-win">★ Win</span>
                            <span class="cnm-rewire-entry-date">${escHtml(d.data.day)} · ${escHtml(d.data.date)}</span>
                        </div>
                        <div style="font-size: 13.5px; line-height: 1.5; color: #BBC7D8;">
                            <div><strong>Effort:</strong> ${escHtml(d.data.win_effort)}</div>
                            ${d.data.win_discipline ? `<div><strong>Discipline:</strong> ${escHtml(d.data.win_discipline)}</div>` : ''}
                            ${d.data.win_learning ? `<div><strong>Learning:</strong> ${escHtml(d.data.win_learning)}</div>` : ''}
                            ${d.data.proof_persistence ? `<div style="color: #34D399; margin-top: 4px;"><strong>Persistence:</strong> ${escHtml(d.data.proof_persistence)}</div>` : ''}
                        </div>
                    `;
                    list.insertBefore(card, list.firstChild);
                    document.dispatchEvent(new CustomEvent('cnm-rw-wins-changed', { detail: { added: true } }));
                } else {
                    showToast('Error: ' + (d.error || 'Failed to save win log.'));
                }
            } catch (err) {
                showToast('Network error while saving win log.');
            } finally {
                btn.disabled = false;
            }
        });
    }
})();
</script>

<script>
/* Wave 2: Thinking-trap quick chips + gentle win-day counter (no server contract changes). */
(function () {
    'use strict';

    // ---- Thinking-trap chips: fill only empty (or previous-starter) fields, then fire input so drafts persist ----
    var traps = {
        rank: {
            trigger: 'Thinking about my final rank or result',
            phrase: "If this mock goes badly, my whole rank is finished.",
            reframe: "One paper is one data point, not my final rank. What I control right now is the next question."
        },
        comparison: {
            trigger: "Seeing a friend's score or a topper's post",
            phrase: "Everyone else is ahead of me.",
            reframe: "Their path is not my scoreboard. I compare me-today with me-last-week."
        },
        perfectionism: {
            trigger: 'Right before starting a hard chapter or question',
            phrase: "If I can't do it perfectly, there's no point starting.",
            reframe: "Done imperfectly beats not started. I will give it a rough 10-minute first attempt."
        },
        tilt: {
            trigger: 'Right after seeing a mock test result',
            phrase: "I'm just not good enough for this.",
            reframe: "This score shows me which marks to recover next. I will log three mistakes in my Learning Ledger."
        }
    };
    var fieldMap = { trigger: 'critic-trigger-input', phrase: 'critic-phrase-input', reframe: 'critic-reframe-input' };
    var starters = [];
    Object.keys(traps).forEach(function (k) {
        Object.keys(fieldMap).forEach(function (f) { starters.push(traps[k][f]); });
    });
    var chipWrap = document.getElementById('cnmRwTrapChips');
    var hint = document.getElementById('cnmRwTrapHint');
    if (chipWrap) {
        var chips = Array.prototype.slice.call(chipWrap.querySelectorAll('[data-trap]'));
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var t = traps[chip.getAttribute('data-trap')];
                if (!t) { return; }
                var filled = 0;
                Object.keys(fieldMap).forEach(function (f) {
                    var el = document.getElementById(fieldMap[f]);
                    if (!el) { return; }
                    var cur = (el.value || '').trim();
                    if (cur === '' || starters.indexOf(cur) !== -1) {
                        el.value = t[f];
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                        filled++;
                    }
                });
                chips.forEach(function (c) {
                    var on = c === chip;
                    c.classList.toggle('is-active', on);
                    c.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                if (hint) {
                    hint.textContent = filled > 0
                        ? 'Starter added. Rewrite it in your own words before you save.'
                        : 'Your own words are already there, so nothing was replaced.';
                }
                var reframe = document.getElementById(fieldMap.reframe);
                if (reframe) { reframe.focus(); }
            });
        });
        var formCritic = document.getElementById('form-critic-entry');
        if (formCritic) {
            formCritic.addEventListener('reset', function () {
                chips.forEach(function (c) { c.classList.remove('is-active'); c.setAttribute('aria-pressed', 'false'); });
            });
        }
    }

    // ---- Win-day evidence counter (counts logged days; no chains, a gap never erases evidence) ----
    var daysEl = document.getElementById('cnmRwWinDays');
    var weekEl = document.getElementById('cnmRwWinWeek');
    var monthEl = document.getElementById('cnmRwWinMonth');
    var noteEl = document.getElementById('cnmRwWinNote');
    var box = document.getElementById('cnmRwWinEvidence');

    function toUtcDay(str) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(str || ''));
        return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) / 86400000 : null;
    }
    function compute() {
        var list = document.getElementById('win-entries-list');
        if (!list) { return { days: 0, week: 0, month: 0 }; }
        var seen = {};
        list.querySelectorAll('[data-win-date]').forEach(function (el) {
            var day = toUtcDay(el.getAttribute('data-win-date'));
            if (day !== null) { seen[day] = true; }
        });
        var days = Object.keys(seen).map(Number);
        var now = new Date();
        var today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()) / 86400000;
        var week = days.filter(function (d) { return d <= today && d > today - 7; }).length;
        var month = days.filter(function (d) { return d <= today && d > today - 30; }).length;
        return { days: days.length, week: week, month: month };
    }
    function paint(celebrate) {
        var s = compute();
        if (daysEl) { daysEl.textContent = String(s.days); }
        if (weekEl) { weekEl.textContent = String(s.week); }
        if (monthEl) { monthEl.textContent = String(s.month); }
        if (noteEl) {
            noteEl.textContent = celebrate
                ? 'Win logged. That is one more piece of real evidence in your journal.'
                : (s.days === 0
                    ? 'Log your first win today. Small wins count.'
                    : 'Every logged day stays in your evidence journal. A gap never erases it.');
        }
        if (celebrate && box) {
            box.classList.remove('is-celebrating');
            void box.offsetWidth;
            box.classList.add('is-celebrating');
        }
    }
    document.addEventListener('cnm-rw-wins-changed', function () { paint(true); });
    paint(false);
})();
</script>
