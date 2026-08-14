<?php
/**
 * Component: REFOCUS → Win Vault
 *
 * Achievement collection with automatic logging and premium timeline.
 * Persistence: win_vault / default via UniversalToolManager → wp_cnm_universal_tool_state
 * Schema: 12-field future-ready win entry (id, title, subject, chapter, category,
 *         date, auto, xp, source_tool, reference_id, pinned)
 *
 * Immutability rules:
 * - Auto wins: pin/unpin only (no edit, no delete)
 * - Personal wins: pin/unpin + delete
 *
 * Variables:
 * - $dto: DashboardDTO
 */

$studentId = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::resolveStudentId($dto->studentId ?? 0);
$todayStr  = function_exists('wp_date') ? wp_date('Y-m-d') : date('Y-m-d');
$monthStr  = function_exists('wp_date') ? wp_date('Y-m') : date('Y-m');

$summaryData = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getWinVaultSummary($studentId);
$historyWins = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getWinVaultHistory($studentId, 100, 0);

$wins = [];
foreach ($historyWins as $hw) {
    $meta = is_string($hw['metadata_json'] ?? null) ? (json_decode($hw['metadata_json'], true) ?: []) : ($hw['metadata_json'] ?? []);
    $wins[] = [
        'id'            => $hw['win_id'],
        'title'         => $hw['title'],
        'subject'       => $meta['subject'] ?? ($hw['category'] ?? ''),
        'chapter'       => $meta['chapter'] ?? '',
        'category'      => strtolower($hw['source_tool'] ?? $hw['category'] ?? ''),
        'date'          => date('Y-m-d', strtotime($hw['created_at'] ?? 'today')),
        'auto'          => true,
        'xp'            => (int)($hw['xp_earned'] ?? 50),
        'source_tool'   => $hw['source_tool'] ?? '',
        'reference_id'  => $hw['event_key'] ?? '',
        'pinned'        => false,
        'created_at'    => $hw['created_at']
    ];
}

$totalWins  = (int)($summaryData['total_wins'] ?? count($wins));
$monthWins  = (int)($summaryData['wins_this_month'] ?? count(array_filter($wins, fn($w) => str_starts_with($w['date'] ?? '', $monthStr))));
$todayWins  = array_values(array_filter($wins, fn($w) => ($w['date'] ?? '') === $todayStr));
$recentWins = array_slice($wins, 0, 20);
$pinnedWins = array_values(array_filter($wins, fn($w) => !empty($w['pinned'])));

$winDates = array_unique(array_map(fn($w) => $w['date'] ?? '', $wins));
rsort($winDates);
$biggestStreak = 0;
$currentStreak = 0;
$prevDate = null;
foreach ($winDates as $d) {
    if (empty($d)) continue;
    if ($prevDate === null) { $currentStreak = 1; }
    else {
        $diff = (int)((strtotime($prevDate) - strtotime($d)) / 86400);
        if ($diff === 1) { $currentStreak++; }
        else { $currentStreak = 1; }
    }
    $biggestStreak = max($biggestStreak, $currentStreak);
    $prevDate = $d;
}

// ─── Category icon map ────────────────────────────────────────────────
function cnm_wv_icon(string $cat): string {
    $map = [
        'study_block'       => '📖',
        'focus_session'     => '⚡',
        'daily_mission'     => '🎯',
        'weekly_goal'       => '🏅',
        'chapter'           => '⭐',
        'grade_improved'    => '📈',
        'rank_snapshot'     => '🚀',
        'mock_best'         => '🏆',
        'study_day'         => '🔥',
        'focus_session_best'=> '⏱️',
        'personal'          => '✍️',
    ];
    return $map[$cat] ?? '🏆';
}

// ─── Pass data to JS ──────────────────────────────────────────────────
$jsWvData = json_encode([
    'studentId' => $studentId,
    'todayStr'  => $todayStr,
    'monthStr'  => $monthStr,
    'wins'      => $wins,
]);
?>

<div class="cnm-wv-wrapper" id="refocusWinVaultWrapper">

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 1. HEADER                                               -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-header">
        <div class="cnm-wv-header-left">
            <div class="cnm-wv-icon-badge">🏆</div>
            <div>
                <h2 class="cnm-wv-title">Win Vault</h2>
                <p class="cnm-wv-subtitle">Your Proof That You're Improving</p>
            </div>
        </div>
        <div class="cnm-wv-header-right">
            <button class="cnm-wv-add-btn" id="wvAddWinToggle">+ Add Personal Win</button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 2. THREE STATISTICS                                     -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-stats-bar">
        <div class="cnm-wv-stat-card">
            <div class="cnm-wv-stat-val" id="wvStatTotal"><?php echo $totalWins; ?></div>
            <div class="cnm-wv-stat-label">Total Wins</div>
        </div>
        <div class="cnm-wv-stat-divider"></div>
        <div class="cnm-wv-stat-card">
            <div class="cnm-wv-stat-val" id="wvStatMonth"><?php echo $monthWins; ?></div>
            <div class="cnm-wv-stat-label">This Month</div>
        </div>
        <div class="cnm-wv-stat-divider"></div>
        <div class="cnm-wv-stat-card">
            <div class="cnm-wv-stat-val" id="wvStatStreak"><?php echo $biggestStreak > 0 ? $biggestStreak . ' Days' : '—'; ?></div>
            <div class="cnm-wv-stat-label">Biggest Streak</div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- ADD PERSONAL WIN FORM (hidden by default)               -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-wv-add-form" id="wvAddWinForm" style="display:none; padding:22px;">
        <div class="cnm-wv-section-label">ADD PERSONAL WIN</div>
        <div class="cnm-wv-form-grid">
            <div class="cnm-wv-form-group">
                <label class="cnm-wv-form-label" for="wvWinTitle">Title <span style="color:#ef4444;">*</span></label>
                <input type="text" id="wvWinTitle" class="cnm-wv-form-input" placeholder="e.g. I finally understood Rotational Motion" maxlength="120" />
            </div>
            <div class="cnm-wv-form-group">
                <label class="cnm-wv-form-label" for="wvWinSubject">Subject</label>
                <select id="wvWinSubject" class="cnm-wv-form-input">
                    <option value="">— Optional —</option>
                    <option value="Physics">Physics</option>
                    <option value="Chemistry">Chemistry</option>
                    <option value="Mathematics">Mathematics</option>
                    <option value="Biology">Biology</option>
                    <option value="General">General</option>
                </select>
            </div>
            <div class="cnm-wv-form-group" style="grid-column: 1 / -1;">
                <label class="cnm-wv-form-label" for="wvWinDesc">Description <span style="color:var(--text-muted); font-weight:400;">(optional)</span></label>
                <textarea id="wvWinDesc" class="cnm-wv-form-input" rows="2" maxlength="300" placeholder="Briefly describe this win…" style="height:auto; padding: 10px 12px; resize:vertical;"></textarea>
            </div>
        </div>
        <div class="cnm-wv-form-actions">
            <button class="cnm-wv-save-btn" id="wvSaveWinBtn">Save Win</button>
            <button class="cnm-wv-cancel-btn" id="wvCancelWinBtn">Cancel</button>
        </div>
        <div class="cnm-wv-form-msg" id="wvFormMsg" style="display:none;"></div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 3. TODAY'S WINS                                         -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-wv-section-card">
        <div class="cnm-wv-section-label">TODAY'S WINS</div>
        <div id="wvTodayWins">
        <?php if (empty($todayWins)): ?>
            <div class="cnm-wv-empty-state">
                <div class="cnm-wv-empty-icon">🌱</div>
                <p class="cnm-wv-empty-title">No wins recorded today yet.</p>
                <p class="cnm-wv-empty-desc">Complete your first study session to start building your Win Vault.</p>
            </div>
        <?php else: ?>
            <div class="cnm-wv-today-list">
            <?php foreach ($todayWins as $w): ?>
                <div class="cnm-wv-today-item" data-id="<?php echo esc_attr($w['id'] ?? ''); ?>">
                    <span class="cnm-wv-today-check">✓</span>
                    <span class="cnm-wv-today-title"><?php echo esc_html($w['title'] ?? ''); ?></span>
                    <?php if (!empty($w['xp'])): ?>
                    <span class="cnm-wv-xp-badge">+<?php echo (int)$w['xp']; ?> XP</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- SEARCH + FILTERS                                        -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-wv-filter-bar">
        <div class="cnm-wv-filter-scroll">
            <button class="cnm-wv-filter-btn active" data-filter="all">All</button>
            <button class="cnm-wv-filter-btn" data-filter="today">Today</button>
            <button class="cnm-wv-filter-btn" data-filter="week">This Week</button>
            <button class="cnm-wv-filter-btn" data-filter="month">This Month</button>
            <div class="cnm-wv-filter-sep"></div>
            <button class="cnm-wv-filter-btn" data-filter="auto">Auto</button>
            <button class="cnm-wv-filter-btn" data-filter="personal">Personal</button>
            <div class="cnm-wv-filter-sep"></div>
            <button class="cnm-wv-filter-btn" data-filter="Physics">Physics</button>
            <button class="cnm-wv-filter-btn" data-filter="Chemistry">Chemistry</button>
            <button class="cnm-wv-filter-btn" data-filter="Mathematics">Maths/Bio</button>
            <button class="cnm-wv-filter-btn" data-filter="mock_best">Mocks</button>
            <button class="cnm-wv-filter-btn" data-filter="milestone">Milestones</button>
        </div>
        <div class="cnm-wv-search-wrap">
            <input type="text" id="wvSearch" class="cnm-wv-search-input" placeholder="Search wins by title, subject, chapter, category, date…" />
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 4. RECENT WINS TIMELINE                                 -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-wv-section-card">
        <div class="cnm-wv-section-label">RECENT WINS</div>
        <div id="wvRecentList">
        <?php if (empty($recentWins)): ?>
            <div class="cnm-wv-empty-state">
                <div class="cnm-wv-empty-icon">📭</div>
                <p class="cnm-wv-empty-title">No achievements yet.</p>
                <p class="cnm-wv-empty-desc">Complete your first study session to start building your Win Vault.</p>
            </div>
        <?php else: ?>
            <div class="cnm-wv-timeline" id="wvTimelineEl">
            <?php foreach ($recentWins as $w):
                $wId     = $w['id']         ?? '';
                $wTitle  = $w['title']       ?? '';
                $wSubj   = $w['subject']     ?? '';
                $wChap   = $w['chapter']     ?? '';
                $wCat    = $w['category']    ?? '';
                $wDate   = $w['date']        ?? '';
                $wAuto   = !empty($w['auto']);
                $wXp     = (int) ($w['xp']   ?? 0);
                $wPinned = !empty($w['pinned']);
                $wSrc    = $w['source_tool'] ?? '';
                $wRefId  = $w['reference_id'] ?? '';
                $wIcon   = cnm_wv_icon($wCat);
                $dateLabel = $wDate === $todayStr ? 'Today' : (
                    $wDate === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' :
                    date('M j', strtotime($wDate))
                );
                $hasChapterLink = !empty($wChap) && in_array($wCat, ['study_block','focus_session','chapter','grade_improved'], true);
            ?>
            <div class="cnm-wv-win-card" data-id="<?php echo esc_attr($wId); ?>"
                 data-title="<?php echo esc_attr(strtolower($wTitle)); ?>"
                 data-subject="<?php echo esc_attr(strtolower($wSubj)); ?>"
                 data-chapter="<?php echo esc_attr(strtolower($wChap)); ?>"
                 data-category="<?php echo esc_attr($wCat); ?>"
                 data-date="<?php echo esc_attr($wDate); ?>"
                 data-auto="<?php echo $wAuto ? '1' : '0'; ?>"
                 data-pinned="<?php echo $wPinned ? '1' : '0'; ?>">
                <div class="cnm-wv-win-icon"><?php echo $wIcon; ?></div>
                <div class="cnm-wv-win-body">
                    <div class="cnm-wv-win-title-row">
                        <?php if ($hasChapterLink): ?>
                        <a href="#refocus-rank-snapshot" class="cnm-wv-chapter-link"
                           data-chapter="<?php echo esc_attr($wChap); ?>"
                           data-subject="<?php echo esc_attr($wSubj); ?>"><?php echo esc_html($wTitle); ?></a>
                        <?php else: ?>
                        <span class="cnm-wv-win-title"><?php echo esc_html($wTitle); ?></span>
                        <?php endif; ?>
                        <?php if ($wAuto): ?>
                        <span class="cnm-wv-badge cnm-wv-badge--auto">Auto</span>
                        <?php else: ?>
                        <span class="cnm-wv-badge cnm-wv-badge--personal">Personal</span>
                        <?php endif; ?>
                        <?php if ($wPinned): ?><span class="cnm-wv-pin-indicator" title="Pinned">📌</span><?php endif; ?>
                    </div>
                    <div class="cnm-wv-win-meta">
                        <?php if ($wSubj): ?><span><?php echo esc_html($wSubj); ?></span><?php endif; ?>
                        <?php if ($wChap): ?><span class="cnm-wv-meta-sep">·</span><span><?php echo esc_html($wChap); ?></span><?php endif; ?>
                        <span class="cnm-wv-meta-sep">·</span><span><?php echo esc_html($dateLabel); ?></span>
                        <?php if ($wXp > 0): ?>
                        <span class="cnm-wv-meta-sep">·</span><span class="cnm-wv-xp-text">+<?php echo $wXp; ?> XP</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="cnm-wv-win-actions">
                    <button class="cnm-wv-action-btn wv-pin-btn" title="<?php echo $wPinned ? 'Unpin' : 'Pin'; ?>"
                            data-id="<?php echo esc_attr($wId); ?>" data-pinned="<?php echo $wPinned ? '1' : '0'; ?>">
                        <?php echo $wPinned ? '📌' : '📍'; ?>
                    </button>
                    <?php if (!$wAuto): ?>
                    <button class="cnm-wv-action-btn wv-delete-btn" title="Delete"
                            data-id="<?php echo esc_attr($wId); ?>">🗑️</button>
                    <?php else: ?>
                    <span class="cnm-wv-lock-icon" title="Auto-logged win — cannot be deleted">🔒</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 5. MY BIGGEST WINS (pinned only)                        -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-wv-section-card">
        <div class="cnm-wv-section-label">MY BIGGEST WINS</div>
        <div id="wvBiggestWins">
        <?php if (empty($pinnedWins)): ?>
            <div class="cnm-wv-empty-state">
                <div class="cnm-wv-empty-icon">📌</div>
                <p class="cnm-wv-empty-title">Pin any win to keep it here as a permanent reminder.</p>
            </div>
        <?php else: ?>
            <div class="cnm-wv-biggest-grid">
            <?php foreach ($pinnedWins as $pw):
                $pwIcon = cnm_wv_icon($pw['category'] ?? '');
            ?>
            <div class="cnm-wv-biggest-card" data-id="<?php echo esc_attr($pw['id'] ?? ''); ?>">
                <div class="cnm-wv-biggest-icon"><?php echo $pwIcon; ?></div>
                <div class="cnm-wv-biggest-body">
                    <div class="cnm-wv-biggest-title"><?php echo esc_html($pw['title'] ?? ''); ?></div>
                    <div class="cnm-wv-biggest-meta">
                        <?php if (!empty($pw['subject'])): ?><?php echo esc_html($pw['subject']); ?> · <?php endif; ?>
                        <?php echo esc_html(date('M j, Y', strtotime($pw['date'] ?? 'today'))); ?>
                        <?php if (!empty($pw['xp']) && $pw['xp'] > 0): ?> · <span class="cnm-wv-xp-text">+<?php echo (int)$pw['xp']; ?> XP</span><?php endif; ?>
                    </div>
                </div>
                <button class="cnm-wv-action-btn wv-pin-btn" data-id="<?php echo esc_attr($pw['id'] ?? ''); ?>" data-pinned="1" title="Unpin">📌</button>
            </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- WIN VAULT STYLES                                                   -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<style>
.cnm-wv-wrapper { display: flex; flex-direction: column; gap: 20px; font-family: inherit; }

/* Header */
.cnm-wv-header {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;
    background: var(--card-bg, rgba(20,20,20,0.65)); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 20px 26px; backdrop-filter: blur(12px);
}
.cnm-wv-header-left { display: flex; align-items: center; gap: 14px; }
.cnm-wv-icon-badge {
    width: 46px; height: 46px; border-radius: 12px;
    background: rgba(245,158,11,0.12); border: 1px solid rgba(245,158,11,0.3);
    display: flex; align-items: center; justify-content: center; font-size: 22px;
}
.cnm-wv-title {
    font-size: 22px; font-weight: 800; margin: 0;
    background: linear-gradient(135deg, #fff 0%, #e2e8f0 100%);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
}
.cnm-wv-subtitle { font-size: 13px; color: var(--text-secondary); margin: 3px 0 0; }
.cnm-wv-add-btn {
    height: 38px; padding: 0 18px; border-radius: 10px; border: 1px solid rgba(245,158,11,0.4);
    background: rgba(245,158,11,0.08); color: var(--primary-gold);
    font-size: 13px; font-weight: 700; cursor: pointer; transition: background 0.2s;
}
.cnm-wv-add-btn:hover { background: rgba(245,158,11,0.18); }

/* Stats bar */
.cnm-wv-stats-bar {
    display: flex; align-items: center; gap: 0;
    background: var(--card-bg, rgba(20,20,20,0.65)); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 20px 32px; backdrop-filter: blur(12px);
}
.cnm-wv-stat-card { flex: 1; text-align: center; }
.cnm-wv-stat-val { font-size: 32px; font-weight: 800; color: var(--text-primary); line-height: 1; }
.cnm-wv-stat-label { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-muted); font-weight: 700; margin-top: 4px; }
.cnm-wv-stat-divider { width: 1px; height: 40px; background: var(--border-color); flex-shrink: 0; }

/* Section cards */
.cnm-wv-section-card { padding: 22px; }
.cnm-wv-section-label { font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: var(--text-muted); margin-bottom: 16px; }

/* Add form */
.cnm-wv-add-form { }
.cnm-wv-form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 16px; }
.cnm-wv-form-group { display: flex; flex-direction: column; gap: 6px; }
.cnm-wv-form-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-muted); }
.cnm-wv-form-input {
    height: 40px; border-radius: 8px; border: 1px solid var(--border-color);
    background: rgba(255,255,255,0.04); color: var(--text-primary); font-size: 13px;
    padding: 0 12px; outline: none; font-family: inherit;
}
.cnm-wv-form-input:focus { border-color: var(--primary-gold); }
.cnm-wv-form-actions { display: flex; gap: 10px; margin-bottom: 10px; }
.cnm-wv-save-btn {
    height: 40px; padding: 0 20px; border-radius: 8px; border: none;
    background: var(--primary-gold); color: #0f172a; font-weight: 800; font-size: 13px; cursor: pointer;
}
.cnm-wv-cancel-btn {
    height: 40px; padding: 0 16px; border-radius: 8px;
    background: rgba(255,255,255,0.06); border: 1px solid var(--border-color);
    color: var(--text-secondary); font-size: 13px; cursor: pointer;
}
.cnm-wv-form-msg { font-size: 12px; padding: 8px 12px; border-radius: 6px; margin-top: 4px; }
.cnm-wv-form-msg.success { background: rgba(16,185,129,0.1); color: var(--primary-emerald); }
.cnm-wv-form-msg.error { background: rgba(239,68,68,0.1); color: #f87171; }

/* Today's wins */
.cnm-wv-today-list { display: flex; flex-direction: column; gap: 8px; }
.cnm-wv-today-item {
    display: flex; align-items: center; gap: 10px; padding: 10px 14px;
    background: rgba(255,255,255,0.02); border: 1px solid rgba(16,185,129,0.15); border-radius: 8px;
}
.cnm-wv-today-check { color: var(--primary-emerald); font-weight: 800; font-size: 15px; flex-shrink: 0; }
.cnm-wv-today-title { font-size: 13px; font-weight: 700; color: var(--text-primary); flex: 1; }
.cnm-wv-xp-badge { font-size: 11px; font-weight: 700; color: var(--primary-gold); background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.2); padding: 2px 8px; border-radius: 4px; }

/* Filter bar */
.cnm-wv-filter-bar { display: flex; flex-direction: column; gap: 10px; }
.cnm-wv-filter-scroll { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.cnm-wv-filter-btn {
    height: 32px; padding: 0 14px; border-radius: 8px; border: 1px solid var(--border-color);
    background: rgba(255,255,255,0.04); color: var(--text-secondary);
    font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap; transition: all 0.2s;
}
.cnm-wv-filter-btn.active, .cnm-wv-filter-btn:hover { background: rgba(245,158,11,0.12); border-color: rgba(245,158,11,0.4); color: var(--primary-gold); }
.cnm-wv-filter-sep { width: 1px; height: 20px; background: var(--border-color); flex-shrink: 0; margin: 0 4px; }
.cnm-wv-search-wrap { position: relative; }
.cnm-wv-search-input {
    width: 100%; height: 38px; border-radius: 10px; border: 1px solid var(--border-color);
    background: rgba(255,255,255,0.04); color: var(--text-primary); font-size: 13px;
    padding: 0 14px; outline: none; font-family: inherit; box-sizing: border-box;
}
.cnm-wv-search-input:focus { border-color: var(--primary-gold); }

/* Recent wins timeline */
.cnm-wv-timeline { display: flex; flex-direction: column; gap: 10px; }
.cnm-wv-win-card {
    display: flex; align-items: flex-start; gap: 14px;
    padding: 14px 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);
    border-radius: 10px; transition: border-color 0.2s;
}
.cnm-wv-win-card:hover { border-color: rgba(245,158,11,0.3); }
.cnm-wv-win-card[data-pinned="1"] { border-color: rgba(245,158,11,0.2); background: rgba(245,158,11,0.03); }
.cnm-wv-win-icon { font-size: 22px; flex-shrink: 0; width: 32px; text-align: center; padding-top: 2px; }
.cnm-wv-win-body { flex: 1; min-width: 0; }
.cnm-wv-win-title-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px; }
.cnm-wv-win-title { font-size: 14px; font-weight: 700; color: var(--text-primary); }
.cnm-wv-chapter-link { font-size: 14px; font-weight: 700; color: var(--primary-gold); text-decoration: none; cursor: pointer; }
.cnm-wv-chapter-link:hover { text-decoration: underline; }
.cnm-wv-badge {
    font-size: 9px; font-weight: 700; text-transform: uppercase; padding: 2px 7px;
    border-radius: 4px; letter-spacing: 0.5px; flex-shrink: 0;
}
.cnm-wv-badge--auto { background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.25); }
.cnm-wv-badge--personal { background: rgba(139,92,246,0.15); color: #a78bfa; border: 1px solid rgba(139,92,246,0.25); }
.cnm-wv-pin-indicator { font-size: 13px; }
.cnm-wv-win-meta { font-size: 12px; color: var(--text-secondary); display: flex; gap: 4px; flex-wrap: wrap; align-items: center; }
.cnm-wv-meta-sep { color: var(--text-muted); }
.cnm-wv-xp-text { color: var(--primary-gold); font-weight: 700; }
.cnm-wv-win-actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
.cnm-wv-action-btn { background: none; border: none; cursor: pointer; font-size: 16px; padding: 4px; border-radius: 6px; transition: background 0.2s; }
.cnm-wv-action-btn:hover { background: rgba(255,255,255,0.06); }
.cnm-wv-lock-icon { font-size: 13px; opacity: 0.35; cursor: default; padding: 4px; }

/* Empty states */
.cnm-wv-empty-state { text-align: center; padding: 32px 20px; }
.cnm-wv-empty-icon { font-size: 36px; margin-bottom: 10px; }
.cnm-wv-empty-title { font-size: 15px; font-weight: 700; color: var(--text-secondary); margin: 0 0 4px; }
.cnm-wv-empty-desc { font-size: 13px; color: var(--text-muted); margin: 0; }

/* Biggest wins grid */
.cnm-wv-biggest-grid { display: flex; flex-direction: column; gap: 10px; }
.cnm-wv-biggest-card {
    display: flex; align-items: center; gap: 14px; padding: 14px 16px;
    background: rgba(245,158,11,0.05); border: 1px solid rgba(245,158,11,0.2); border-radius: 10px;
}
.cnm-wv-biggest-icon { font-size: 24px; flex-shrink: 0; }
.cnm-wv-biggest-body { flex: 1; min-width: 0; }
.cnm-wv-biggest-title { font-size: 14px; font-weight: 700; color: var(--text-primary); margin-bottom: 3px; }
.cnm-wv-biggest-meta { font-size: 12px; color: var(--text-secondary); }

@media (max-width: 640px) {
    .cnm-wv-stats-bar { padding: 16px; flex-wrap: wrap; }
    .cnm-wv-stat-divider { display: none; }
    .cnm-wv-filter-scroll { gap: 4px; }
}
</style>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- WIN VAULT JAVASCRIPT                                               -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<script>
(function() {
'use strict';

// ─── Server data ──────────────────────────────────────────────────────
const WV = <?php echo $jsWvData; ?>;
let wins = WV.wins || [];

// ─── UTM ─────────────────────────────────────────────────────────────
const utm = typeof UniversalToolManager !== 'undefined'
    ? new UniversalToolManager('win_vault', 'default')
    : null;

// ─── Helpers ─────────────────────────────────────────────────────────
function genUUID() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
        const r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });
}

function iconForCat(cat) {
    const m = {
        study_block:'📖', focus_session:'⚡', daily_mission:'🎯',
        weekly_goal:'🏅', chapter:'⭐', grade_improved:'📈',
        rank_snapshot:'🚀', mock_best:'🏆', study_day:'🔥',
        focus_session_best:'⏱️', personal:'✍️',
    };
    return m[cat] || '🏆';
}

function dateLabel(d) {
    if (d === WV.todayStr) return 'Today';
    const yest = new Date(); yest.setDate(yest.getDate() - 1);
    const ys = yest.toISOString().slice(0,10);
    if (d === ys) return 'Yesterday';
    const dt = new Date(d + 'T00:00:00');
    return dt.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
}

// ─── Save to DB ───────────────────────────────────────────────────────
async function saveWins(newWins) {
    if (!utm) return;
    wins = newWins;
    try {
        await utm.save({ schemaVersion: 1, wins: newWins }, 'active', 0);
        recomputeStats();
    } catch(e) { console.error('Win Vault save error:', e); }
}

// ─── Stats recompute ──────────────────────────────────────────────────
function recomputeStats() {
    const total = wins.length;
    const month = wins.filter(w => (w.date || '').startsWith(WV.monthStr)).length;

    const dates = [...new Set(wins.map(w => w.date || ''))].sort().reverse();
    let best = 0, cur = 0, prev = null;
    dates.forEach(d => {
        if (!prev) { cur = 1; }
        else {
            const diff = Math.round((new Date(prev) - new Date(d)) / 86400000);
            cur = diff === 1 ? cur + 1 : 1;
        }
        best = Math.max(best, cur); prev = d;
    });

    const tEl = document.getElementById('wvStatTotal');
    const mEl = document.getElementById('wvStatMonth');
    const sEl = document.getElementById('wvStatStreak');
    if (tEl) tEl.textContent = total;
    if (mEl) mEl.textContent = month;
    if (sEl) sEl.textContent = best > 0 ? best + ' Days' : '—';
}

// ─── Render TODAY'S WINS ──────────────────────────────────────────────
function renderTodayWins() {
    const el = document.getElementById('wvTodayWins');
    if (!el) return;
    const today = wins.filter(w => w.date === WV.todayStr);
    if (today.length === 0) {
        el.innerHTML = `<div class="cnm-wv-empty-state">
            <div class="cnm-wv-empty-icon">🌱</div>
            <p class="cnm-wv-empty-title">No wins recorded today yet.</p>
            <p class="cnm-wv-empty-desc">Complete your first study session to start building your Win Vault.</p>
        </div>`;
        return;
    }
    el.innerHTML = `<div class="cnm-wv-today-list">${today.map(w => `
        <div class="cnm-wv-today-item" data-id="${w.id}">
            <span class="cnm-wv-today-check">✓</span>
            <span class="cnm-wv-today-title">${escHtml(w.title)}</span>
            ${w.xp > 0 ? `<span class="cnm-wv-xp-badge">+${w.xp} XP</span>` : ''}
        </div>`).join('')}</div>`;
}

// ─── Render RECENT WINS ───────────────────────────────────────────────
function renderRecentWins(filtered) {
    const el = document.getElementById('wvRecentList');
    if (!el) return;
    const list = (filtered || wins).slice(0, 20);
    if (list.length === 0) {
        el.innerHTML = `<div class="cnm-wv-empty-state">
            <div class="cnm-wv-empty-icon">📭</div>
            <p class="cnm-wv-empty-title">No achievements yet.</p>
            <p class="cnm-wv-empty-desc">Complete your first study session to start building your Win Vault.</p>
        </div>`;
        return;
    }
    const html = list.map(w => {
        const icon = iconForCat(w.category);
        const dl = dateLabel(w.date || '');
        const hasLink = w.chapter && ['study_block','focus_session','chapter','grade_improved'].includes(w.category);
        const titleHtml = hasLink
            ? `<a href="#refocus-rank-snapshot" class="cnm-wv-chapter-link" data-chapter="${escAttr(w.chapter)}" data-subject="${escAttr(w.subject)}">${escHtml(w.title)}</a>`
            : `<span class="cnm-wv-win-title">${escHtml(w.title)}</span>`;
        return `
        <div class="cnm-wv-win-card" data-id="${w.id}" data-pinned="${w.pinned ? '1' : '0'}">
            <div class="cnm-wv-win-icon">${icon}</div>
            <div class="cnm-wv-win-body">
                <div class="cnm-wv-win-title-row">
                    ${titleHtml}
                    <span class="cnm-wv-badge ${w.auto ? 'cnm-wv-badge--auto' : 'cnm-wv-badge--personal'}">${w.auto ? 'Auto' : 'Personal'}</span>
                    ${w.pinned ? '<span class="cnm-wv-pin-indicator" title="Pinned">📌</span>' : ''}
                </div>
                <div class="cnm-wv-win-meta">
                    ${w.subject ? escHtml(w.subject) : ''}
                    ${w.chapter ? `<span class="cnm-wv-meta-sep">·</span>${escHtml(w.chapter)}` : ''}
                    <span class="cnm-wv-meta-sep">·</span>${dl}
                    ${w.xp > 0 ? `<span class="cnm-wv-meta-sep">·</span><span class="cnm-wv-xp-text">+${w.xp} XP</span>` : ''}
                </div>
            </div>
            <div class="cnm-wv-win-actions">
                <button class="cnm-wv-action-btn wv-pin-btn" data-id="${w.id}" data-pinned="${w.pinned ? '1' : '0'}" title="${w.pinned ? 'Unpin' : 'Pin'}">${w.pinned ? '📌' : '📍'}</button>
                ${!w.auto ? `<button class="cnm-wv-action-btn wv-delete-btn" data-id="${w.id}" title="Delete">🗑️</button>` : '<span class="cnm-wv-lock-icon" title="Auto-logged win — cannot be deleted">🔒</span>'}
            </div>
        </div>`;
    }).join('');
    el.innerHTML = `<div class="cnm-wv-timeline">${html}</div>`;
    wireTimelineActions();
}

// ─── Render BIGGEST WINS (pinned) ─────────────────────────────────────
function renderBiggestWins() {
    const el = document.getElementById('wvBiggestWins');
    if (!el) return;
    const pinned = wins.filter(w => w.pinned);
    if (pinned.length === 0) {
        el.innerHTML = `<div class="cnm-wv-empty-state">
            <div class="cnm-wv-empty-icon">📌</div>
            <p class="cnm-wv-empty-title">Pin any win to keep it here as a permanent reminder.</p>
        </div>`;
        return;
    }
    el.innerHTML = `<div class="cnm-wv-biggest-grid">${pinned.map(pw => `
        <div class="cnm-wv-biggest-card" data-id="${pw.id}">
            <div class="cnm-wv-biggest-icon">${iconForCat(pw.category)}</div>
            <div class="cnm-wv-biggest-body">
                <div class="cnm-wv-biggest-title">${escHtml(pw.title)}</div>
                <div class="cnm-wv-biggest-meta">${pw.subject ? escHtml(pw.subject) + ' · ' : ''}${new Date((pw.date||'') + 'T00:00:00').toLocaleDateString(undefined,{month:'short',day:'numeric',year:'numeric'})}${pw.xp > 0 ? ` · <span class="cnm-wv-xp-text">+${pw.xp} XP</span>` : ''}</div>
            </div>
            <button class="cnm-wv-action-btn wv-pin-btn" data-id="${pw.id}" data-pinned="1" title="Unpin">📌</button>
        </div>`).join('')}</div>`;
    document.querySelectorAll('#wvBiggestWins .wv-pin-btn').forEach(btn => {
        btn.addEventListener('click', () => togglePin(btn.dataset.id));
    });
}

// ─── Wire timeline actions ────────────────────────────────────────────
function wireTimelineActions() {
    document.querySelectorAll('#wvRecentList .wv-pin-btn').forEach(btn => {
        btn.addEventListener('click', () => togglePin(btn.dataset.id));
    });
    document.querySelectorAll('#wvRecentList .wv-delete-btn').forEach(btn => {
        btn.addEventListener('click', () => deleteWin(btn.dataset.id));
    });
    document.querySelectorAll('#wvRecentList .cnm-wv-chapter-link').forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const navLink = document.querySelector('.cnm-nav-link[data-target="refocus-rank-snapshot"]');
            if (navLink) navLink.click();
        });
    });
}

// ─── Pin / Unpin ──────────────────────────────────────────────────────
async function togglePin(id) {
    const idx = wins.findIndex(w => w.id === id);
    if (idx < 0) return;
    wins[idx] = { ...wins[idx], pinned: !wins[idx].pinned };
    await saveWins([...wins]);
    renderRecentWins(getCurrentFiltered());
    renderBiggestWins();
}

// ─── Delete (personal only) ───────────────────────────────────────────
async function deleteWin(id) {
    const win = wins.find(w => w.id === id);
    if (!win || win.auto) return; // immutable auto wins
    wins = wins.filter(w => w.id !== id);
    await saveWins([...wins]);
    renderTodayWins();
    renderRecentWins(getCurrentFiltered());
    renderBiggestWins();
}

// ─── Add personal win ─────────────────────────────────────────────────
document.getElementById('wvAddWinToggle')?.addEventListener('click', () => {
    const form = document.getElementById('wvAddWinForm');
    if (form) form.style.display = form.style.display === 'none' ? 'block' : 'none';
});
document.getElementById('wvCancelWinBtn')?.addEventListener('click', () => {
    const form = document.getElementById('wvAddWinForm');
    if (form) form.style.display = 'none';
});
document.getElementById('wvSaveWinBtn')?.addEventListener('click', async () => {
    const titleEl = document.getElementById('wvWinTitle');
    const subjEl  = document.getElementById('wvWinSubject');
    const descEl  = document.getElementById('wvWinDesc');
    const msgEl   = document.getElementById('wvFormMsg');
    const title = titleEl?.value.trim();
    if (!title) {
        if (msgEl) { msgEl.className = 'cnm-wv-form-msg error'; msgEl.textContent = 'Title is required.'; msgEl.style.display = 'block'; }
        return;
    }
    const newWin = {
        id:           genUUID(),
        title,
        subject:      subjEl?.value || '',
        chapter:      '',
        description:  descEl?.value.trim() || '',
        category:     'personal',
        date:         WV.todayStr,
        auto:         false,
        xp:           0,
        source_tool:  'personal',
        reference_id: '',
        pinned:       false,
    };
    wins = [newWin, ...wins];
    await saveWins([...wins]);
    renderTodayWins();
    renderRecentWins(getCurrentFiltered());
    if (titleEl) titleEl.value = '';
    if (subjEl)  subjEl.value = '';
    if (descEl)  descEl.value = '';
    if (msgEl)   { msgEl.className = 'cnm-wv-form-msg success'; msgEl.textContent = 'Win saved!'; msgEl.style.display = 'block'; setTimeout(() => { msgEl.style.display = 'none'; }, 2000); }
    const form = document.getElementById('wvAddWinForm');
    if (form) setTimeout(() => { form.style.display = 'none'; }, 1800);
});

// ─── Filtering ────────────────────────────────────────────────────────
let activeFilter = 'all';
let activeSearch = '';

function getCurrentFiltered() {
    const today = WV.todayStr;
    const now   = new Date();
    const weekAgo = new Date(now); weekAgo.setDate(now.getDate() - 7);
    const weekStr = weekAgo.toISOString().slice(0,10);

    return wins.filter(w => {
        // Filter
        if (activeFilter === 'today')   { if ((w.date || '') !== today) return false; }
        if (activeFilter === 'week')    { if ((w.date || '') < weekStr) return false; }
        if (activeFilter === 'month')   { if (!(w.date || '').startsWith(WV.monthStr)) return false; }
        if (activeFilter === 'auto')    { if (!w.auto) return false; }
        if (activeFilter === 'personal') { if (w.auto) return false; }
        if (activeFilter === 'mock_best') { if (w.category !== 'mock_best') return false; }
        if (activeFilter === 'milestone') {
            if (!['weekly_goal','mock_best','study_day','focus_session_best','rank_snapshot'].includes(w.category)) return false;
        }
        if (['Physics','Chemistry','Mathematics'].includes(activeFilter)) {
            if ((w.subject || '') !== activeFilter && !((w.subject||'').includes('Biology') && activeFilter==='Mathematics')) return false;
        }

        // Search (title, subject, chapter, category, date)
        if (activeSearch) {
            const q = activeSearch.toLowerCase();
            const hay = [w.title, w.subject, w.chapter, w.category, w.date].join(' ').toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
}

document.querySelectorAll('.cnm-wv-filter-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.cnm-wv-filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        activeFilter = this.dataset.filter;
        renderRecentWins(getCurrentFiltered());
    });
});
document.getElementById('wvSearch')?.addEventListener('input', function() {
    activeSearch = this.value.trim();
    renderRecentWins(getCurrentFiltered());
});

// ─── Server-driven refresh: re-load Win Vault after Focus Block complete ──
// Win entries are written server-side (WinVaultService via WP hooks).
// This listener re-fetches today's wins from the server and re-renders.
document.addEventListener('cnm:planner-updated', async function() {
    if (!utm) return;
    try {
        const state = await utm.load();
        if (state && state.found && state.data && Array.isArray(state.data.wins)) {
            wins = state.data.wins;
            wins.sort((a, b) => (b.date || '').localeCompare(a.date || ''));
            recomputeStats();
            renderTodayWins();
            renderRecentWins(getCurrentFiltered());
            renderBiggestWins();
        }
    } catch(e) { /* silent */ }
});

    async function syncRefocusWinVaultFromRest() {
        try {
            const restUrl = '<?php echo esc_url_raw(rest_url('cnm-dashboard/v1/dashboard/win-vault/summary')); ?>';
            const nonce   = '<?php echo wp_create_nonce('wp_rest'); ?>';
            const res = await fetch(restUrl, {
                method: 'GET',
                headers: { 'X-WP-Nonce': nonce },
                credentials: 'same-origin'
            });
            const data = await res.json();
            const payload = data?.summary || data?.data?.summary || data?.data || data || {};
            if (payload && Array.isArray(payload.recent_wins) && payload.recent_wins.length > 0) {
                const restWins = payload.recent_wins.map(w => ({
                    id: w.win_id,
                    title: w.title,
                    subject: w.category || '',
                    chapter: '',
                    description: w.description || '',
                    category: (w.source_tool || w.category || 'personal').toLowerCase(),
                    date: w.created_at ? w.created_at.slice(0, 10) : WV.todayStr,
                    auto: true,
                    xp: parseInt(w.xp_earned || 50, 10),
                    source_tool: w.source_tool || '',
                    reference_id: w.event_key || '',
                    pinned: false
                }));
                const existingIds = new Set(wins.map(w => String(w.id)));
                restWins.forEach(rw => {
                    if (!existingIds.has(String(rw.id))) {
                        wins.push(rw);
                    }
                });
                wins.sort((a, b) => (b.date || '').localeCompare(a.date || ''));
                recomputeStats();
                renderTodayWins();
                renderRecentWins(getCurrentFiltered());
                renderBiggestWins();
            }
        } catch (e) {
            console.error('[REFOCUS WIN VAULT] REST sync error:', e);
        }
    }

    // Attach SPA & Hash Navigation Listeners
    window.addEventListener('cnm:page:changed', function(e) {
        const tid = e && e.detail && e.detail.targetId;
        if (!tid || tid === 'refocus-win-vault' || tid.indexOf('win-vault') !== -1) {
            syncRefocusWinVaultFromRest();
        }
    });

    window.addEventListener('hashchange', function() {
        const h = window.location.hash || '';
        if (h.indexOf('win-vault') !== -1) {
            syncRefocusWinVaultFromRest();
        }
    });

    // ─── Initial wire-up ──────────────────────────────────────────────────
    wireTimelineActions();
    syncRefocusWinVaultFromRest();

})();
</script>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- NEXT STEP FOOTER                                                   -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<div class="cnm-wv-next-step-footer">
    <span class="cnm-wv-next-label">After reviewing your wins, plan tomorrow's sessions:</span>
    <a href="#" class="cnm-wv-next-link cnm-nav-link" data-target="refocus-power-planner">
        <span class="cnm-wv-next-arrow">→</span> Plan Tomorrow
    </a>
</div>

<style>
.cnm-wv-next-step-footer {
    display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
    background: rgba(255,255,255,0.03); border: 1px solid var(--border-color);
    border-radius: 12px; padding: 16px 22px; margin-top: 4px;
}
.cnm-wv-next-label { font-size: 13px; color: var(--text-muted); flex: 1; }
.cnm-wv-next-link {
    display: flex; align-items: center; gap: 8px;
    font-size: 14px; font-weight: 700; color: var(--primary-gold); text-decoration: none;
    padding: 8px 16px; border: 1px solid rgba(245,158,11,0.35); border-radius: 8px;
    transition: background 0.2s; cursor: pointer;
}
.cnm-wv-next-link:hover { background: rgba(245,158,11,0.1); }
.cnm-wv-next-arrow { font-size: 16px; }
</style>

<script>
// Wire Next Step footer nav links
document.querySelectorAll('.cnm-wv-next-link').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        const t = this.dataset.target;
        document.querySelector(`.cnm-nav-link[data-target="${t}"]`)?.click();
    });
});
</script>
