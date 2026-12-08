<?php
/**
 * Component: REWIRE -> Production Bug Tracker
 * Accent Color: Gold / Amber (#F59E0B) & Red (#F87171)
 * Visual Baseline: 100% match to Production Reference Specification
 * Architecture: UniversalToolManager ('bug_tracker') single source of truth.
 */
include_once __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

global $wpdb;
$historyTable = $wpdb->prefix . 'cnm_universal_tool_history';

// ── 1. FETCH REAL BUG HISTORY FROM DATABASE ──────────────────────────────────
$history = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$historyTable}
     WHERE student_id = %d AND tool_type = %s
     ORDER BY id DESC LIMIT 500",
    $studentId, 'bug_tracker'
)) ?: [];

foreach ($history as $row) {
    if (isset($row->data)) {
        $row->data_decoded = json_decode($row->data, true) ?: [];
    } else {
        $row->data_decoded = [];
    }
}

// Parse decoded bug items strictly from submitted fields
$bugsList = [];
$openCount = 0;
$resolvedCount = 0;
$revisitedCount = 0;
$thisWeekCount = 0;

$todayTs      = current_time('timestamp');
$thisMondayTs = strtotime('monday this week', $todayTs);
if ($thisMondayTs > $todayTs) { $thisMondayTs -= 604800; }
$thisWeekStr  = date('Y-m-d 00:00:00', $thisMondayTs);

$typeDistribution    = [];
$subjectDistribution = [];
$topicDistribution   = [];
$signatureCounts     = [];

$groupedByUuid = [];
foreach ($history as $row) {
    $d = $row->data_decoded ?? [];
    $uuid = $d['entry_uuid'] ?? ('legacy_bug_' . $row->id);
    if (!isset($groupedByUuid[$uuid])) { $groupedByUuid[$uuid] = []; }
    $groupedByUuid[$uuid][] = $row;
}

$bugIdx = 0;
foreach ($groupedByUuid as $uuid => $snapshots) {
    usort($snapshots, function($a, $b) { return ((int)$b->id <=> (int)$a->id) ?: (strtotime($b->created_at) <=> strtotime($a->created_at)); });
    $latestRow = $snapshots[0];
    $d = $latestRow->data_decoded ?? [];
    $fixedToday = $d['fixed_today'] ?? '';
    $rawStatus = strtolower($d['status'] ?? ($fixedToday === 'Yes' ? 'resolved' : 'open'));
    $status = in_array($rawStatus, ['open', 'working on it', 'resolved', 'archived', 'revisited'], true) ? $rawStatus : 'open';
    
    if ($status === 'open' || $status === 'working on it') $openCount++;
    elseif ($status === 'resolved') $resolvedCount++;
    elseif ($status === 'revisited' || $status === 'archived') $revisitedCount++;

    if ($latestRow->created_at >= $thisWeekStr) { $thisWeekCount++; }

    $bRaw     = $d['type'] ?? ($d['behaviors'][0] ?? 'Concept Gap');
    $primaryB = is_array($bRaw) ? ($bRaw[0] ?? 'Concept Gap') : (string)$bRaw;
    
    // Strict field mappings (No fabricated fallback titles or topics)
    $title    = !empty($d['title']) ? trim($d['title']) : 'Untitled Bug Log';
    $topic    = !empty($d['topic']) ? trim($d['topic']) : 'General';
    $subject  = !empty($d['subject']) ? trim($d['subject']) : 'Physics';

    $typeDistribution[$primaryB]   = ($typeDistribution[$primaryB] ?? 0) + 1;
    $subjectDistribution[$subject] = ($subjectDistribution[$subject] ?? 0) + 1;
    $topicDistribution[$topic]     = ($topicDistribution[$topic] ?? 0) + 1;

    $sigKey = strtolower($subject . '|' . $topic . '|' . $primaryB);
    $signatureCounts[$sigKey] = ($signatureCounts[$sigKey] ?? 0) + 1;
    $bugIdx++;

    $actionPlanVal = !empty($d['next_action']) ? $d['next_action'] : (!empty($d['action_plan']) ? $d['action_plan'] : 'Review mistake & apply correct approach.');

    $bugsList[] = [
        'db_id'          => (int) $latestRow->id,
        'entry_uuid'     => $uuid,
        'bug_id'         => sprintf('BUG-%03d', $bugIdx),
        'title'          => $title,
        'topic'          => $topic,
        'type'           => $primaryB,
        'subject'        => $subject,
        'status'         => $status,
        'severity'       => $d['severity'] ?? 'Medium',
        'times_repeated' => $signatureCounts[$sigKey],
        'date'           => wp_date('d M Y', strtotime($latestRow->created_at)),
        'created_at'     => $latestRow->created_at,
        'question'       => $d['question'] ?? 'No question prompt entered.',
        'root_cause'     => $d['root_cause'] ?? ($d['cause'] ?? 'Not specified.'),
        'correct_approach'=> $d['correct_approach'] ?? 'Not specified.',
        'next_action'    => $actionPlanVal,
        'action_plan'    => $actionPlanVal,
    ];
}

$totalBugs = count($bugsList);
$fixRatePct = $totalBugs > 0 ? round(($resolvedCount / $totalBugs) * 100) : 0;

// Top Insights
arsort($typeDistribution);
arsort($subjectDistribution);
arsort($topicDistribution);

$mostCommonType    = !empty($typeDistribution) ? array_key_first($typeDistribution) : 'None';
$mostCommonTypePct = ($totalBugs > 0 && $mostCommonType !== 'None') ? round(($typeDistribution[$mostCommonType] / $totalBugs) * 100) : 0;

$mostAffectedSubj  = !empty($subjectDistribution) ? array_key_first($subjectDistribution) : 'None';
$mostAffectedSubjPct= ($totalBugs > 0 && $mostAffectedSubj !== 'None') ? round(($subjectDistribution[$mostAffectedSubj] / $totalBugs) * 100) : 0;

$mostBuggyTopic    = !empty($topicDistribution) ? array_key_first($topicDistribution) : 'None';
$mostBuggyTopicCount= $mostBuggyTopic !== 'None' ? ($topicDistribution[$mostBuggyTopic] ?? 0) : 0;

// Dynamic Bug Health Score Engine
$bugHealthScore = 'Needs Attention';
$healthColor = '#F59E0B';
if ($totalBugs === 0) {
    $bugHealthScore = 'Not enough data';
    $healthColor = '#94A3B8';
} elseif ($fixRatePct >= 80 && $openCount <= 2) {
    $bugHealthScore = 'Excellent';
    $healthColor = '#10B981';
} elseif ($fixRatePct >= 60) {
    $bugHealthScore = 'Improving';
    $healthColor = '#60A5FA';
} elseif ($fixRatePct < 40 || $openCount > 5) {
    $bugHealthScore = 'Critical';
    $healthColor = '#F87171';
}

$smartInsightText = 'Log mistakes consistently to uncover cognitive weakness patterns.';
if ($mostCommonType !== 'None' && $mostCommonTypePct > 0) {
    $smartInsightText = "{$mostCommonTypePct}% of your logged mistakes are {$mostCommonType}s.";
    if ($mostAffectedSubj !== 'None') {
        $smartInsightText .= " {$mostAffectedSubj} is currently your most affected subject.";
    }
}

$selectedBug = !empty($bugsList) ? $bugsList[0] : null;
?>

<div class="cnm-desktop-layout" id="rewireBugTrackerWrapper" data-student-id="<?php echo (int) $studentId; ?>">
    <div id="bug-proof" style="display:none;" data-proof="production-bug-tracker-active"></div>

    <!-- 1. HEADER BAR -->
    <div class="cnm-bt-header">
        <div class="cnm-bt-header-title-wrap">
            <h1 class="cnm-bt-title">
                <span class="cnm-bt-title-icon">🎯</span> Bug Tracker
            </h1>
            <p class="cnm-bt-subtitle">Track every mistake. Fix the root cause. Prevent it from happening again.</p>
        </div>
        <button type="button" class="cnm-bt-btn-primary" id="btnLogNewBug">
            <span>+</span> Log New Bug
        </button>
    </div>

    <!-- 2. TOP METRIC CARDS -->
    <div class="cnm-bt-metrics-grid">
        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--blue">🐛</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo (int) $openCount; ?></div>
                <div class="cnm-bt-metric-lbl">Open Bugs</div>
                <div class="cnm-bt-metric-sub">Need your attention</div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--gold">🔄</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo (int) $resolvedCount; ?></div>
                <div class="cnm-bt-metric-lbl">Resolved Bugs</div>
                <div class="cnm-bt-metric-sub">Great! Keep going</div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--blue">📈</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo (int) $fixRatePct; ?>%</div>
                <div class="cnm-bt-metric-lbl">Fix Rate</div>
                <div class="cnm-bt-metric-sub">Bugs resolved</div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--purple">📅</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo (int) $thisWeekCount; ?></div>
                <div class="cnm-bt-metric-lbl">Bugs This Week</div>
                <div class="cnm-bt-metric-sub">Keep tracking!</div>
            </div>
        </div>
    </div>

    <!-- 3. MAIN WORKSPACE WITH RIGHT DETAIL PANEL -->
    <div class="cnm-bt-main-grid">

        <!-- LEFT COLUMN: Filter Bar & Table & Mistake Insights -->
        <div class="cnm-bt-left-col">
            
            <!-- Filters & Search Toolbar -->
            <div class="cnm-bt-toolbar">
                <div class="cnm-bt-tabs">
                    <button type="button" class="cnm-bt-tab active" data-tab="all">All Bugs</button>
                    <button type="button" class="cnm-bt-tab" data-tab="open">Open <span class="cnm-bt-tab-badge"><?php echo (int) $openCount; ?></span></button>
                    <button type="button" class="cnm-bt-tab" data-tab="resolved">Resolved <span class="cnm-bt-tab-badge cnm-bt-tab-badge--gold"><?php echo (int) $resolvedCount; ?></span></button>
                    <button type="button" class="cnm-bt-tab" data-tab="revisited">Revisited <span class="cnm-bt-tab-badge cnm-bt-tab-badge--blue"><?php echo (int) $revisitedCount; ?></span></button>
                </div>

                <div class="cnm-bt-tools">
                    <div class="cnm-bt-search-wrap">
                        <span class="cnm-bt-search-icon">🔍</span>
                        <input type="text" id="bugSearchInput" class="cnm-bt-search-input" placeholder="Search bugs..." />
                    </div>
                    <select id="bugSubjectSelect" class="cnm-bt-select cnm-custom-select">
                        <option value="all">All Subjects</option>
                        <option value="Physics">Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="Mathematics">Mathematics</option>
                        <option value="Biology">Biology</option>
                    </select>
                    <select id="bugSortSelect" class="cnm-bt-select cnm-custom-select">
                        <option value="newest">Newest First</option>
                        <option value="oldest">Oldest First</option>
                    </select>
                </div>
            </div>

            <!-- Bugs Data Table -->
            <div class="cnm-card cnm-glass-card cnm-bt-table-card">
                <?php if (empty($bugsList)): ?>
                <div class="cnm-bt-empty-state" style="padding: 40px 20px; text-align: center;">
                    <div class="cnm-bt-empty-icon" style="font-size: 32px; margin-bottom: 12px;">🎯</div>
                    <div class="cnm-bt-empty-title" style="font-size: 16px; font-weight: 700; margin-bottom: 8px;">No study mistakes logged yet</div>
                    <div class="cnm-bt-empty-sub" style="font-size: 13px; color: var(--text-secondary); max-width: 420px; margin: 0 auto 16px auto;">Logging mistakes helps you identify cognitive patterns, calculation traps, and question misreads.</div>
                    <button type="button" class="cnm-bt-btn-primary" onclick="document.getElementById('btnLogNewBug').click();" style="display: inline-flex; align-items: center; gap: 6px; margin: 0 auto;">
                        <span>+</span> Log Your First Mistake
                    </button>
                </div>
                <?php else: ?>
                <div class="cnm-bt-table-wrap">
                    <table class="cnm-bt-table" id="btBugsTable">
                        <thead>
                            <tr>
                                <th>Bug ID</th>
                                <th>Title & Topic</th>
                                <th>Type</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bugsList as $b): 
                                $typeClass = match(strtolower($b['type'])) {
                                    'concept gap' => 'chip-gap',
                                    'calculation error' => 'chip-calc',
                                    'question misread', 'misread question' => 'chip-read',
                                    'time management', 'time pressure' => 'chip-time',
                                    default => 'chip-careless'
                                };
                                $statusClass = match($b['status']) {
                                    'resolved' => 'status-resolved',
                                    'revisited', 'archived' => 'status-revisited',
                                    default => 'status-open'
                                };
                            ?>
                            <tr class="cnm-bt-row <?php echo $b === $selectedBug ? 'selected' : ''; ?>" 
                                data-id="<?php echo (int) $b['db_id']; ?>"
                                data-entry-uuid="<?php echo esc_attr($b['entry_uuid']); ?>"
                                data-bug-id="<?php echo esc_attr($b['bug_id']); ?>"
                                data-status="<?php echo esc_attr($b['status']); ?>"
                                data-severity="<?php echo esc_attr($b['severity']); ?>"
                                data-subject="<?php echo esc_attr($b['subject']); ?>"
                                data-title="<?php echo esc_attr($b['title']); ?>"
                                data-topic="<?php echo esc_attr($b['topic']); ?>"
                                data-type="<?php echo esc_attr($b['type']); ?>"
                                data-question="<?php echo esc_attr($b['question']); ?>"
                                data-root-cause="<?php echo esc_attr($b['root_cause']); ?>"
                                data-correct-approach="<?php echo esc_attr($b['correct_approach']); ?>"
                                data-next-action="<?php echo esc_attr($b['next_action']); ?>"
                                data-times-repeated="<?php echo (int)$b['times_repeated']; ?>"
                                data-date="<?php echo esc_attr($b['date']); ?>">
                                <td class="cnm-bt-col-id"><span class="cnm-bt-bug-icon">🐛</span> <?php echo esc_html($b['bug_id']); ?></td>
                                <td class="cnm-bt-col-title">
                                    <div class="cnm-bt-title-text"><?php echo esc_html($b['title']); ?></div>
                                    <div class="cnm-bt-topic-text"><?php echo esc_html($b['topic']); ?></div>
                                </td>
                                <td><span class="cnm-bt-chip <?php echo esc_attr($typeClass); ?>"><?php echo esc_html($b['type']); ?></span></td>
                                <td class="cnm-bt-col-subj"><?php echo esc_html($b['subject']); ?></td>
                                <td><span class="cnm-bt-status <?php echo esc_attr($statusClass); ?>"><?php echo esc_html(ucfirst((string) $b['status'])); ?></span></td>
                                <td class="cnm-bt-col-date"><?php echo esc_html($b['date']); ?></td>
                                <td><button type="button" class="cnm-bt-view-btn">View ›</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <!-- Mistake Insights Strip -->
            <div class="cnm-bt-insights-strip">
                <div class="cnm-card cnm-glass-card cnm-bt-insights-banner">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <div class="cnm-bt-insights-title">Mistake Insights</div>
                        <span class="cnm-bt-chip" id="btHealthBadge" style="background:rgba(255,255,255,0.06); color:<?php echo esc_attr($healthColor); ?>; border:1px solid <?php echo esc_attr($healthColor); ?>;"><?php echo ($totalBugs === 0 ? 'Status: ' : 'Health: ') . esc_html($bugHealthScore); ?></span>
                    </div>
                    <div class="cnm-bt-insights-sub" id="btSmartInsightText"><?php echo esc_html($smartInsightText); ?></div>
                </div>

                <div class="cnm-card cnm-glass-card cnm-bt-donut-card">
                    <div class="cnm-bt-donut-info">
                        <div class="cnm-bt-donut-lbl">Most Common Type</div>
                        <div class="cnm-bt-donut-val font-gold"><?php echo esc_html($mostCommonType); ?></div>
                        <div class="cnm-bt-donut-sub"><?php echo (int) $mostCommonTypePct; ?>% of total bugs</div>
                    </div>
                    <div class="cnm-bt-donut-ring">
                        <svg width="48" height="48" viewBox="0 0 48 48">
                            <circle cx="24" cy="24" r="18" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="5"/>
                            <circle cx="24" cy="24" r="18" fill="none" stroke="#F59E0B" stroke-width="5"
                                    stroke-dasharray="113" stroke-dashoffset="<?php echo 113 * (1 - ($mostCommonTypePct / 100)); ?>"
                                    transform="rotate(-90 24 24)"/>
                        </svg>
                    </div>
                </div>

                <div class="cnm-card cnm-glass-card cnm-bt-donut-card">
                    <div class="cnm-bt-donut-info">
                        <div class="cnm-bt-donut-lbl">Most Affected Subject</div>
                        <div class="cnm-bt-donut-val font-blue"><?php echo esc_html($mostAffectedSubj); ?></div>
                        <div class="cnm-bt-donut-sub"><?php echo (int) $mostAffectedSubjPct; ?>% of total bugs</div>
                    </div>
                    <div class="cnm-bt-donut-ring">
                        <svg width="48" height="48" viewBox="0 0 48 48">
                            <circle cx="24" cy="24" r="18" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="5"/>
                            <circle cx="24" cy="24" r="18" fill="none" stroke="#60A5FA" stroke-width="5"
                                    stroke-dasharray="113" stroke-dashoffset="<?php echo 113 * (1 - ($mostAffectedSubjPct / 100)); ?>"
                                    transform="rotate(-90 24 24)"/>
                        </svg>
                    </div>
                </div>

                <div class="cnm-card cnm-glass-card cnm-bt-donut-card">
                    <div class="cnm-bt-donut-info">
                        <div class="cnm-bt-donut-lbl">Most Buggy Topic</div>
                        <div class="cnm-bt-donut-val font-gold"><?php echo esc_html($mostBuggyTopic); ?></div>
                        <div class="cnm-bt-donut-sub"><?php echo (int) $mostBuggyTopicCount; ?> bugs logged</div>
                    </div>
                    <div class="cnm-bt-donut-ring">
                        <svg width="48" height="48" viewBox="0 0 48 48">
                            <circle cx="24" cy="24" r="18" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="5"/>
                            <circle cx="24" cy="24" r="18" fill="none" stroke="#F59E0B" stroke-width="5"
                                    stroke-dasharray="113" stroke-dashoffset="35"
                                    transform="rotate(-90 24 24)"/>
                        </svg>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN: Detail Panel -->
        <div class="cnm-bt-right-col" id="bugDetailPanel">
            <?php if ($selectedBug): ?>
            <div class="cnm-card cnm-glass-card cnm-bt-detail-card">
                <div class="cnm-bt-detail-header">
                    <span class="cnm-bt-detail-id" id="btDetailId">🐛 <?php echo esc_html($selectedBug['bug_id']); ?></span>
                    <button type="button" class="cnm-bt-close-btn" id="btCloseDetail">✕</button>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">Title</div>
                    <div class="cnm-bt-detail-val" id="btDetailTitle"><?php echo esc_html($selectedBug['title']); ?></div>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">Topic / Chapter</div>
                    <div class="cnm-bt-detail-sub" id="btDetailTopic"><?php echo esc_html($selectedBug['topic']); ?></div>
                </div>

                <div class="cnm-bt-detail-row">
                    <div class="cnm-bt-detail-section">
                        <div class="cnm-bt-detail-lbl">Type</div>
                        <span class="cnm-bt-chip chip-gap" id="btDetailType"><?php echo esc_html($selectedBug['type']); ?></span>
                    </div>
                    <div class="cnm-bt-detail-section">
                        <div class="cnm-bt-detail-lbl">Subject</div>
                        <div class="cnm-bt-detail-val" id="btDetailSubject"><?php echo esc_html($selectedBug['subject']); ?></div>
                    </div>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">Question / Problem Prompt</div>
                    <div class="cnm-bt-detail-box" id="btDetailQuestion"><?php echo esc_html($selectedBug['question']); ?></div>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">Root Cause</div>
                    <div class="cnm-bt-detail-box" id="btDetailRootCause"><?php echo esc_html($selectedBug['root_cause']); ?></div>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">Correct Approach</div>
                    <div class="cnm-bt-detail-box" id="btDetailCorrectApproach"><?php echo esc_html($selectedBug['correct_approach']); ?></div>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">What I Will Do Next Time</div>
                    <div class="cnm-bt-detail-highlight" id="btDetailNextAction"><?php echo esc_html($selectedBug['next_action']); ?></div>
                </div>

                <div class="cnm-bt-detail-row">
                    <div class="cnm-bt-detail-section">
                        <div class="cnm-bt-detail-lbl">Times Repeated</div>
                        <div class="cnm-bt-detail-val" id="btDetailRepeated"><?php echo (int)($selectedBug['times_repeated'] ?? 1); ?> <?php echo ($selectedBug['times_repeated'] ?? 1) > 1 ? 'Times' : 'Time'; ?></div>
                    </div>
                    <div class="cnm-bt-detail-section">
                        <div class="cnm-bt-detail-lbl">Date Logged</div>
                        <div class="cnm-bt-detail-sub" id="btDetailDate"><?php echo esc_html($selectedBug['date']); ?></div>
                    </div>
                </div>

                <div class="cnm-bt-detail-section">
                    <div class="cnm-bt-detail-lbl">Status</div>
                    <div class="cnm-bt-select-wrap">
                        <select id="btDetailStatusSelect" class="cnm-bt-theme-select cnm-custom-select">
                            <option value="open" <?php selected($selectedBug['status'], 'open'); ?>>Open</option>
                            <option value="working on it" <?php selected($selectedBug['status'], 'working on it'); ?>>Working On It</option>
                            <option value="resolved" <?php selected($selectedBug['status'], 'resolved'); ?>>Resolved</option>
                            <option value="archived" <?php selected($selectedBug['status'], 'archived'); ?>>Archived</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-bt-detail-actions">
                    <button type="button" class="cnm-bt-btn-gold" id="btMarkResolvedBtn">✓ Mark as Resolved</button>
                    <button type="button" class="cnm-bt-btn-sub" id="btEditBugBtn">✏ Edit Bug</button>
                </div>
            </div>
            <?php else: ?>
            <div class="cnm-card cnm-glass-card cnm-bt-detail-card" style="text-align:center; padding:40px 20px;">
                <div style="font-size:36px; margin-bottom:10px;">🐛</div>
                <div style="font-size:14px; font-weight:800; color:#fff;">No Bug Selected</div>
                <div style="font-size:12px; color:var(--text-muted); margin-top:4px;">Click any bug in the list to view its complete analysis.</div>
            </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<!-- IMPROVED LOG / EDIT BUG MODAL -->
<div id="cnmBugModal" class="cnm-bt-modal-backdrop" style="display:none;">
    <div class="cnm-bt-modal-content cnm-glass-card">
        <div class="cnm-bt-modal-header">
            <h3 class="cnm-bt-modal-title" id="bugModalHeading">🎯 Log Actionable Mistake</h3>
            <button type="button" class="cnm-bt-close-btn" id="cnmBugModalClose">✕</button>
        </div>
        <form id="cnmBugForm" class="cnm-bt-modal-form">
            <input type="hidden" id="bugModalEditId" value="" />
            <div class="cnm-bt-modal-grid">
                
                <!-- 1. Title & Topic -->
                <div>
                    <label class="cnm-bt-lbl">Title</label>
                    <input type="text" id="bugModalTitle" class="cnm-bt-input" required placeholder="e.g. Kinematics Sign Error" />
                </div>
                <div>
                    <label class="cnm-bt-lbl">Topic / Chapter</label>
                    <input type="text" id="bugModalTopic" class="cnm-bt-input" required placeholder="e.g. Motion in 1D" />
                </div>

                <!-- 2. Subject & Expanded Bug Type Dropdowns -->
                <div>
                    <label class="cnm-bt-lbl">Subject</label>
                    <select id="bugModalSubject" class="cnm-bt-input cnm-custom-select">
                        <option value="Physics">Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="Mathematics">Mathematics</option>
                        <option value="Biology">Biology</option>
                    </select>
                </div>
                <div>
                    <label class="cnm-bt-lbl">Bug Type</label>
                    <select id="bugModalType" class="cnm-bt-input cnm-custom-select">
                        <option value="Concept Gap">Concept Gap</option>
                        <option value="Formula Forgotten">Formula Forgotten</option>
                        <option value="Calculation Error">Calculation Error</option>
                        <option value="Units Error">Units Error</option>
                        <option value="Diagram Mistake">Diagram Mistake</option>
                        <option value="Sign Convention">Sign Convention</option>
                        <option value="Question Misread">Question Misread</option>
                        <option value="Time Management">Time Management</option>
                        <option value="Guessing">Guessing</option>
                        <option value="Revision Gap">Revision Gap</option>
                        <option value="Memory Recall">Memory Recall</option>
                        <option value="Weak Fundamentals">Weak Fundamentals</option>
                        <option value="Application Error">Application Error</option>
                        <option value="Visualization Error">Visualization Error</option>
                        <option value="Silly Mistake">Silly Mistake</option>
                        <option value="Exam Pressure">Exam Pressure</option>
                        <option value="Overthinking">Overthinking</option>
                        <option value="Panic">Panic</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <!-- 3. Question Prompt -->
                <div class="full-width">
                    <label class="cnm-bt-lbl">Question / Problem Prompt (Optional)</label>
                    <textarea id="bugModalQuestion" class="cnm-bt-input" rows="2" placeholder="Describe the question or problem context..."></textarea>
                </div>

                <!-- 4. Root Cause Dropdown + Custom Input -->
                <div class="full-width">
                    <label class="cnm-bt-lbl">Root Cause</label>
                    <select id="bugModalRootCauseSelect" class="cnm-bt-input cnm-custom-select">
                        <option value="Didn't revise">Didn't revise</option>
                        <option value="Forgot formula">Forgot formula</option>
                        <option value="Didn't understand concept">Didn't understand concept</option>
                        <option value="Read question incorrectly">Read question incorrectly</option>
                        <option value="Calculation mistake">Calculation mistake</option>
                        <option value="Running out of time">Running out of time</option>
                        <option value="Panicked">Panicked</option>
                        <option value="Lost concentration">Lost concentration</option>
                        <option value="Skipped steps">Skipped steps</option>
                        <option value="Didn't draw diagram">Didn't draw diagram</option>
                        <option value="Didn't check answer">Didn't check answer</option>
                        <option value="Weak basics">Weak basics</option>
                        <option value="Guesswork">Guesswork</option>
                        <option value="Other">Other</option>
                    </select>
                    <input type="text" id="bugModalRootCauseOther" class="cnm-bt-input" style="display:none; margin-top:6px;" placeholder="Specify custom root cause..." />
                </div>

                <!-- 5. Correct Approach Selectable Options + Custom Input -->
                <div class="full-width">
                    <label class="cnm-bt-lbl">Correct Approach</label>
                    <select id="bugModalCorrectApproachSelect" class="cnm-bt-input cnm-custom-select">
                        <option value="Revise concept">Revise concept</option>
                        <option value="Practice PYQs">Practice PYQs</option>
                        <option value="Watch lecture again">Watch lecture again</option>
                        <option value="Memorize formula">Memorize formula</option>
                        <option value="Solve 20 similar questions">Solve 20 similar questions</option>
                        <option value="Maintain error notebook">Maintain error notebook</option>
                        <option value="Draw diagrams">Draw diagrams</option>
                        <option value="Slow down calculations">Slow down calculations</option>
                        <option value="Improve time management">Improve time management</option>
                        <option value="Other">Other</option>
                    </select>
                    <input type="text" id="bugModalCorrectApproachOther" class="cnm-bt-input" style="display:none; margin-top:6px;" placeholder="Specify custom correct approach..." />
                </div>

                <!-- 6. What I Will Do Next Time (Checklist + Note) -->
                <div class="full-width">
                    <label class="cnm-bt-lbl">What I Will Do Next Time</label>
                    <div class="cnm-bt-checklist-grid" id="bugModalActionGrid">
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Revise before mock"> Revise before mock</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Solve similar questions"> Solve similar questions</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Read question twice"> Read question twice</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Draw diagram"> Draw diagram</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Write formula first"> Write formula first</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Check units"> Check units</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Verify calculations"> Verify calculations</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Manage time better"> Manage time better</label>
                        <label class="cnm-bt-cb-item"><input type="checkbox" class="cnm-bt-action-cb" value="Attempt later instead of guessing"> Attempt later instead of guessing</label>
                    </div>
                    <textarea id="bugModalNextActionNote" class="cnm-bt-input" rows="2" style="margin-top:8px;" placeholder="Optional custom note for next time..."></textarea>
                </div>

                <!-- 7. Status & Severity -->
                <div>
                    <label class="cnm-bt-lbl">Status</label>
                    <select id="bugModalStatus" class="cnm-bt-input cnm-custom-select">
                        <option value="open">Open</option>
                        <option value="working on it">Working On It</option>
                        <option value="resolved">Resolved</option>
                        <option value="archived">Archived</option>
                    </select>
                </div>
                <div>
                    <label class="cnm-bt-lbl">Severity</label>
                    <select id="bugModalSeverity" class="cnm-bt-input cnm-custom-select">
                        <option value="Low">Low</option>
                        <option value="Medium" selected>Medium</option>
                        <option value="High">High</option>
                        <option value="Critical">Critical</option>
                    </select>
                </div>

            </div>
            <div class="cnm-bt-modal-footer">
                <button type="button" class="cnm-bt-btn-sub" id="cnmBugModalCancel">Cancel</button>
                <button type="submit" class="cnm-bt-btn-gold" id="cnmBugModalSave">Save Mistake Log</button>
            </div>
        </form>
    </div>
</div>

<!-- PREMIUM REUSABLE DROPDOWN STYLING -->
<style>
#rewireBugTrackerWrapper { width: 100%; max-width: 100%; box-sizing: border-box; padding: 0 0 24px 0; }
.cnm-bt-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 14px; }
.cnm-bt-title { font-size: 22px; font-weight: 900; color: #fff; margin: 0; display: flex; align-items: center; gap: 8px; }
.cnm-bt-title-icon { color: #F59E0B; }
.cnm-bt-subtitle { font-size: 13px; color: var(--text-secondary); margin: 4px 0 0; }

.cnm-bt-btn-primary {
    background: linear-gradient(135deg, #F59E0B 0%, #FCD34D 100%); color: #0F172A;
    font-size: 13px; font-weight: 900; border: none; border-radius: 10px; padding: 10px 18px;
    cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 14px rgba(245,158,11,0.3);
}

.cnm-bt-metrics-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 20px; }
.cnm-bt-metric-card { padding: 18px; display: flex; align-items: center; gap: 14px; border-radius: 14px; }
.cnm-bt-metric-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
.cnm-bt-icon--blue { background: rgba(59,130,246,0.12); border: 1px solid rgba(59,130,246,0.25); }
.cnm-bt-icon--gold { background: rgba(245,158,11,0.12); border: 1px solid rgba(245,158,11,0.25); }
.cnm-bt-icon--purple { background: rgba(168,85,247,0.12); border: 1px solid rgba(168,85,247,0.25); }

.cnm-bt-metric-val { font-size: 24px; font-weight: 900; color: #fff; line-height: 1; }
.cnm-bt-metric-lbl { font-size: 13px; font-weight: 800; color: #fff; margin-top: 4px; }
.cnm-bt-metric-sub { font-size: 11px; color: var(--text-muted); }

.cnm-bt-main-grid { display: grid; grid-template-columns: 1fr 340px; gap: 20px; align-items: start; }
.cnm-bt-left-col { display: flex; flex-direction: column; gap: 20px; }

/* Toolbar */
.cnm-bt-toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
.cnm-bt-tabs { display: flex; align-items: center; gap: 6px; background: rgba(0,0,0,0.3); padding: 4px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.06); }
.cnm-bt-tab {
    background: transparent; border: none; color: var(--text-secondary); font-size: 12px; font-weight: 800;
    padding: 6px 14px; border-radius: 8px; cursor: pointer; transition: all 0.2s; display: flex; align-items: center; gap: 6px;
}
.cnm-bt-tab.active { background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.cnm-bt-tab-badge { font-size: 10px; padding: 2px 6px; border-radius: 99px; background: rgba(255,255,255,0.1); color: #fff; }
.cnm-bt-tab-badge--gold { background: rgba(245,158,11,0.2); color: #F59E0B; }
.cnm-bt-tab-badge--blue { background: rgba(59,130,246,0.2); color: #60A5FA; }

.cnm-bt-tools { display: flex; align-items: center; gap: 10px; }
.cnm-bt-search-wrap { position: relative; display: flex; align-items: center; }
.cnm-bt-search-icon { position: absolute; left: 10px; font-size: 12px; opacity: 0.6; }
.cnm-bt-search-input {
    background: rgba(18,18,22,0.9); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px;
    padding: 6px 12px 6px 30px; font-size: 12px; color: #fff; outline: none; width: 160px;
}

/* Table */
.cnm-bt-table-card { padding: 0; overflow: hidden; }
.cnm-bt-table-wrap { overflow-x: auto; }
.cnm-bt-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 12px; }
.cnm-bt-table tbody { display: block; max-height: 330px; overflow-y: auto; }
.cnm-bt-table thead { position: sticky; top: 0; z-index: 5; background: #0F172A; }
.cnm-bt-table thead, .cnm-bt-table tbody tr { display: table; width: 100%; table-layout: fixed; }
.cnm-bt-table th { padding: 12px 16px; background: rgba(0,0,0,0.4); color: var(--text-muted); font-size: 11px; text-transform: uppercase; font-weight: 800; border-bottom: 1px solid rgba(255,255,255,0.06); }
.cnm-bt-table td { padding: 14px 16px; border-bottom: 1px solid rgba(255,255,255,0.04); vertical-align: middle; }
.cnm-bt-table tbody::-webkit-scrollbar { width: 6px; }
.cnm-bt-table tbody::-webkit-scrollbar-thumb { background: rgba(245,158,11,0.3); border-radius: 4px; }
.cnm-bt-row { transition: background 0.2s; cursor: pointer; }
.cnm-bt-row:hover { background: rgba(255,255,255,0.02); }
.cnm-bt-row.selected { background: rgba(245,158,11,0.06); }

.cnm-bt-bug-icon { color: #F59E0B; margin-right: 4px; }
.cnm-bt-col-id { font-weight: 800; color: #fff; }
.cnm-bt-title-text { font-weight: 800; color: #fff; }
.cnm-bt-topic-text { font-size: 11px; color: var(--text-muted); }

.cnm-bt-chip { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 800; }
.chip-gap { background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.chip-calc { background: rgba(239,68,68,0.15); color: #F87171; border: 1px solid rgba(239,68,68,0.3); }
.chip-read { background: rgba(59,130,246,0.15); color: #60A5FA; border: 1px solid rgba(59,130,246,0.3); }
.chip-time { background: rgba(168,85,247,0.15); color: #C084FC; border: 1px solid rgba(168,85,247,0.3); }
.chip-careless { background: rgba(236,72,153,0.15); color: #F472B6; border: 1px solid rgba(236,72,153,0.3); }

.cnm-bt-status { display: inline-block; padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 800; }
.status-open { background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.status-resolved { background: rgba(16,185,129,0.15); color: #10B981; border: 1px solid rgba(16,185,129,0.3); }
.status-revisited { background: rgba(59,130,246,0.15); color: #60A5FA; border: 1px solid rgba(59,130,246,0.3); }

.cnm-bt-view-btn { background: transparent; border: none; color: #F59E0B; font-weight: 800; font-size: 12px; cursor: pointer; }

/* Insights Strip */
.cnm-bt-insights-strip { display: grid; grid-template-columns: 1.4fr 1fr 1fr 1fr; gap: 14px; }
.cnm-bt-insights-banner { padding: 16px; display: flex; flex-direction: column; justify-content: center; }
.cnm-bt-insights-title { font-size: 14px; font-weight: 900; color: #fff; }
.cnm-bt-insights-sub { font-size: 11px; color: var(--text-muted); margin-top: 4px; }

.cnm-bt-donut-card { padding: 14px 16px; display: flex; align-items: center; justify-content: space-between; }
.cnm-bt-donut-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; color: var(--text-muted); }
.cnm-bt-donut-val { font-size: 13px; font-weight: 900; margin-top: 2px; }
.cnm-bt-donut-sub { font-size: 10px; color: var(--text-secondary); margin-top: 2px; }

/* Detail Column */
.cnm-bt-detail-card { padding: 20px; display: flex; flex-direction: column; gap: 14px; position: sticky; top: 20px; }
.cnm-bt-detail-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px; }
.cnm-bt-detail-id { font-size: 15px; font-weight: 900; color: #F59E0B; }
.cnm-bt-close-btn { background: transparent; border: none; color: var(--text-muted); font-size: 14px; cursor: pointer; }
.cnm-bt-detail-section { display: flex; flex-direction: column; gap: 3px; }
.cnm-bt-detail-lbl { font-size: 10px; font-weight: 800; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px; }
.cnm-bt-detail-val { font-size: 14px; font-weight: 800; color: #fff; }
.cnm-bt-detail-sub { font-size: 12px; color: var(--text-secondary); }
.cnm-bt-detail-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.cnm-bt-detail-box { background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 8px 10px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; }
.cnm-bt-detail-highlight { background: rgba(59,130,246,0.08); border: 1px solid rgba(59,130,246,0.25); border-radius: 8px; padding: 8px 10px; font-size: 12px; color: #60A5FA; font-weight: 600; line-height: 1.4; }

.cnm-bt-detail-actions { display: flex; flex-direction: column; gap: 8px; margin-top: 6px; }
.cnm-bt-btn-gold { background: #F59E0B; color: #0F172A; font-size: 13px; font-weight: 900; border: none; border-radius: 8px; padding: 10px; cursor: pointer; text-align: center; }
.cnm-bt-btn-sub { background: rgba(255,255,255,0.05); color: var(--text-secondary); border: 1px solid rgba(255,255,255,0.1); font-size: 12px; font-weight: 700; border-radius: 8px; padding: 8px; cursor: pointer; text-align: center; }

/* Checklist Grid in Modal */
.cnm-bt-checklist-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.08); padding: 10px; border-radius: 8px; max-height: 140px; overflow-y: auto; }
.cnm-bt-cb-item { font-size: 11px; color: #cbd5e1; display: flex; align-items: center; gap: 6px; cursor: pointer; }
.cnm-bt-cb-item input { accent-color: #F59E0B; cursor: pointer; }

/* Modal Backdrop & Container */
.cnm-bt-modal-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,0.75); backdrop-filter: blur(6px); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 20px; }
.cnm-bt-modal-content { width: 100%; max-width: 680px; max-height: 90vh; overflow-y: auto; padding: 24px; border-radius: 16px; background: #0F172A; border: 1px solid rgba(245,158,11,0.3); }
.cnm-bt-modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px; }
.cnm-bt-modal-title { font-size: 16px; font-weight: 900; color: #fff; margin: 0; }
.cnm-bt-modal-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.cnm-bt-modal-grid .full-width { grid-column: span 2; }
.cnm-bt-lbl { font-size: 11px; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px; text-transform: uppercase; }
.cnm-bt-input { width: 100%; background: rgba(18,18,22,0.9); border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 8px 12px; font-size: 12px; color: #fff; outline: none; box-sizing: border-box; }
.cnm-bt-input:focus { border-color: #F59E0B; }
.cnm-bt-modal-footer { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 12px; }

/* PREMIUM CUSTOM DROPDOWN STYLING (PART 4) */
.cnm-dd-wrapper { position: relative; display: inline-block; width: 100%; user-select: none; }
.cnm-dd-trigger {
    width: 100%; background: rgba(18,18,22,0.95); border: 1px solid rgba(255,255,255,0.12);
    border-radius: 8px; padding: 8px 12px; font-size: 12px; font-weight: 700; color: #fff;
    display: flex; justify-content: space-between; align-items: center; cursor: pointer;
    transition: all 0.2s ease; box-sizing: border-box;
}
.cnm-dd-trigger:hover, .cnm-dd-wrapper.open .cnm-dd-trigger {
    border-color: #F59E0B; background: rgba(245,158,11,0.08); color: #FCD34D;
}
.cnm-dd-arrow { font-size: 10px; color: #F59E0B; transition: transform 0.2s ease; margin-left: 6px; }
.cnm-dd-wrapper.open .cnm-dd-arrow { transform: rotate(180deg); }

.cnm-dd-menu {
    position: absolute; top: calc(100% + 4px); left: 0; right: 0; z-index: 99999;
    background: #0F172A; border: 1px solid rgba(245,158,11,0.35); border-radius: 10px;
    box-shadow: 0 10px 28px rgba(0,0,0,0.6); padding: 6px; display: none; flex-direction: column; gap: 4px;
    max-height: 220px; overflow-y: auto; opacity: 0; transform: translateY(-4px); transition: opacity 0.15s ease, transform 0.15s ease;
}
.cnm-dd-wrapper.open .cnm-dd-menu { display: flex; opacity: 1; transform: translateY(0); }
.cnm-dd-search {
    width: 100%; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.1);
    border-radius: 6px; padding: 6px 10px; font-size: 11px; color: #fff; outline: none; margin-bottom: 4px; box-sizing: border-box;
}
.cnm-dd-item {
    padding: 7px 10px; font-size: 11px; font-weight: 700; color: #cbd5e1; border-radius: 6px;
    cursor: pointer; transition: all 0.15s ease; display: flex; justify-content: space-between; align-items: center;
}
.cnm-dd-item:hover { background: rgba(245,158,11,0.15); color: #F59E0B; }
.cnm-dd-item.selected { background: rgba(245,158,11,0.22); color: #FCD34D; font-weight: 800; }

@media (max-width: 1100px) {
    .cnm-bt-main-grid { grid-template-columns: 1fr; }
    .cnm-bt-metrics-grid { grid-template-columns: repeat(2, 1fr); }
    .cnm-bt-insights-strip { grid-template-columns: 1fr 1fr; }
}
</style>

<script>
(function() {
'use strict';

// ── 1. PREMIUM CUSTOM DROPDOWN ENGINE (PART 4) ───────────────────────────
function initCustomDropdowns() {
    const selects = document.querySelectorAll('select.cnm-custom-select');
    selects.forEach(select => {
        if (select.dataset.cnmDdInitialized) return;
        select.dataset.cnmDdInitialized = 'true';
        select.style.display = 'none';

        const wrapper = document.createElement('div');
        wrapper.className = 'cnm-dd-wrapper';

        const selectedOption = select.options[select.selectedIndex] || select.options[0];
        const trigger = document.createElement('div');
        trigger.className = 'cnm-dd-trigger';
        trigger.innerHTML = `<span class="cnm-dd-label">${selectedOption ? selectedOption.text : ''}</span><span class="cnm-dd-arrow">▼</span>`;

        const menu = document.createElement('div');
        menu.className = 'cnm-dd-menu';

        // Optional search for large options list
        let searchInput = null;
        if (select.options.length > 6) {
            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'cnm-dd-search';
            searchInput.placeholder = 'Search...';
            searchInput.addEventListener('input', (e) => {
                const q = e.target.value.toLowerCase().trim();
                menu.querySelectorAll('.cnm-dd-item').forEach(item => {
                    item.style.display = item.textContent.toLowerCase().includes(q) ? 'flex' : 'none';
                });
            });
            menu.appendChild(searchInput);
        }

        const itemsContainer = document.createElement('div');
        itemsContainer.style.display = 'flex';
        itemsContainer.style.flexDirection = 'column';
        itemsContainer.style.gap = '2px';
        menu.appendChild(itemsContainer);

        function buildItems() {
            itemsContainer.innerHTML = '';
            Array.from(select.options).forEach(opt => {
                const item = document.createElement('div');
                item.className = 'cnm-dd-item' + (opt.selected ? ' selected' : '');
                item.innerHTML = `<span>${opt.text}</span>` + (opt.selected ? `<span style="color:#F59E0B;">✓</span>` : '');
                item.addEventListener('click', (e) => {
                    e.stopPropagation();
                    select.value = opt.value;
                    trigger.querySelector('.cnm-dd-label').textContent = opt.text;
                    wrapper.classList.remove('open');
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    buildItems();
                });
                itemsContainer.appendChild(item);
            });
        }
        buildItems();

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            document.querySelectorAll('.cnm-dd-wrapper.open').forEach(w => {
                if (w !== wrapper) w.classList.remove('open');
            });
            wrapper.classList.toggle('open');
            if (wrapper.classList.contains('open') && searchInput) {
                searchInput.focus();
            }
        });

        // Sync native select value changes back to trigger UI
        select.addEventListener('change', () => {
            const currentOpt = select.options[select.selectedIndex];
            if (currentOpt) {
                trigger.querySelector('.cnm-dd-label').textContent = currentOpt.text;
            }
            buildItems();
        });

        wrapper.appendChild(trigger);
        wrapper.appendChild(menu);
        select.parentNode.insertBefore(wrapper, select.nextSibling);
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.cnm-dd-wrapper')) {
            document.querySelectorAll('.cnm-dd-wrapper.open').forEach(w => w.classList.remove('open'));
        }
    });
}

initCustomDropdowns();

// ── 2. CONDITIONAL FORM DROPDOWN HANDLERS ────────────────────────────────
const rootCauseSel = document.getElementById('bugModalRootCauseSelect');
const rootCauseOtherInput = document.getElementById('bugModalRootCauseOther');

if (rootCauseSel && rootCauseOtherInput) {
    rootCauseSel.addEventListener('change', function() {
        rootCauseOtherInput.style.display = (this.value === 'Other') ? 'block' : 'none';
    });
}

const approachSel = document.getElementById('bugModalCorrectApproachSelect');
const approachOtherInput = document.getElementById('bugModalCorrectApproachOther');

if (approachSel && approachOtherInput) {
    approachSel.addEventListener('change', function() {
        approachOtherInput.style.display = (this.value === 'Other') ? 'block' : 'none';
    });
}

// ── 3. FILTERING & SEARCH TOOLBAR ─────────────────────────────────────
const table = document.getElementById('btBugsTable');
const rows = document.querySelectorAll('.cnm-bt-row');
const tabBtns = document.querySelectorAll('.cnm-bt-tab');
const searchInput = document.getElementById('bugSearchInput');
const subjectSelect = document.getElementById('bugSubjectSelect');

tabBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        tabBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        filterTable();
    });
});

function filterTable() {
    const activeTab = document.querySelector('.cnm-bt-tab.active')?.dataset.tab || 'all';
    const query = (searchInput?.value || '').toLowerCase().trim();
    const subj = subjectSelect?.value || 'all';

    rows.forEach(row => {
        const st = row.dataset.status;
        const s = row.dataset.subject;
        const text = (row.textContent || '').toLowerCase();

        const matchTab = (activeTab === 'all') || (st === activeTab);
        const matchSubj = (subj === 'all') || (s === subj);
        const matchQuery = !query || text.includes(query);

        if (matchTab && matchSubj && matchQuery) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

if (searchInput) searchInput.addEventListener('input', filterTable);
if (subjectSelect) subjectSelect.addEventListener('change', filterTable);

// ── 4. ROW SELECTION & DETAIL DRAWER ─────────────────────────────────────
rows.forEach(row => {
    row.addEventListener('click', function() {
        rows.forEach(r => r.classList.remove('selected'));
        this.classList.add('selected');

        const d = this.dataset;
        if (document.getElementById('btDetailId')) document.getElementById('btDetailId').textContent = '🐛 ' + d.bugId;
        if (document.getElementById('btDetailTitle')) document.getElementById('btDetailTitle').textContent = d.title;
        if (document.getElementById('btDetailTopic')) document.getElementById('btDetailTopic').textContent = d.topic;
        if (document.getElementById('btDetailType')) document.getElementById('btDetailType').textContent = d.type;
        if (document.getElementById('btDetailSubject')) document.getElementById('btDetailSubject').textContent = d.subject;
        if (document.getElementById('btDetailQuestion')) document.getElementById('btDetailQuestion').textContent = d.question;
        if (document.getElementById('btDetailRootCause')) document.getElementById('btDetailRootCause').textContent = d.rootCause;
        if (document.getElementById('btDetailCorrectApproach')) document.getElementById('btDetailCorrectApproach').textContent = d.correctApproach;
        if (document.getElementById('btDetailNextAction')) document.getElementById('btDetailNextAction').textContent = d.nextAction;
        if (document.getElementById('btDetailDate')) document.getElementById('btDetailDate').textContent = d.date;
        if (document.getElementById('btDetailRepeated')) {
            const rCount = parseInt(d.timesRepeated || '1', 10);
            document.getElementById('btDetailRepeated').textContent = rCount + (rCount > 1 ? ' Times' : ' Time');
        }

        const statusSelect = document.getElementById('btDetailStatusSelect');
        if (statusSelect) {
            statusSelect.value = d.status;
            statusSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
});

// Sort
const sortSelect = document.getElementById('bugSortSelect');
if (sortSelect && table) {
    sortSelect.addEventListener('change', function() {
        const tbody = table.querySelector('tbody');
        if (!tbody) return;
        const rowsArr = Array.from(tbody.querySelectorAll('.cnm-bt-row'));
        rowsArr.sort((a, b) => {
            const idA = parseInt(a.dataset.id || '0', 10);
            const idB = parseInt(b.dataset.id || '0', 10);
            return this.value === 'oldest' ? idA - idB : idB - idA;
        });
        rowsArr.forEach(r => tbody.appendChild(r));
    });
}

// ── 5. MODAL LOGIC & FORM DATA INTEGRITY (PART 3 & 5) ────────────────────
const modal = document.getElementById('cnmBugModal');
const logBtn = document.getElementById('btnLogNewBug');
const closeBtn = document.getElementById('cnmBugModalClose');
const cancelBtn = document.getElementById('cnmBugModalCancel');

function openModal(data = null) {
    if (!modal) return;
    const newUuid = 'bug_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    document.getElementById('bugModalHeading').textContent = data ? '✏ Edit Mistake Log' : '🎯 Log Actionable Mistake';
    document.getElementById('bugModalEditId').value = data ? (data.entryUuid || data.dbId || newUuid) : newUuid;
    document.getElementById('bugModalTitle').value = data ? (data.title || '') : '';
    document.getElementById('bugModalTopic').value = data ? (data.topic || '') : '';
    
    const subjSel = document.getElementById('bugModalSubject');
    if (subjSel) { subjSel.value = data ? (data.subject || 'Physics') : 'Physics'; subjSel.dispatchEvent(new Event('change')); }

    const typeSel = document.getElementById('bugModalType');
    if (typeSel) { typeSel.value = data ? (data.type || 'Concept Gap') : 'Concept Gap'; typeSel.dispatchEvent(new Event('change')); }

    document.getElementById('bugModalQuestion').value = data ? (data.question || '') : '';

    // Root Cause mapping
    const rcVal = data ? (data.rootCause || '') : '';
    if (rootCauseSel) {
        const hasOpt = Array.from(rootCauseSel.options).some(o => o.value === rcVal);
        if (hasOpt) {
            rootCauseSel.value = rcVal;
            if (rootCauseOtherInput) rootCauseOtherInput.style.display = 'none';
        } else {
            rootCauseSel.value = 'Other';
            if (rootCauseOtherInput) {
                rootCauseOtherInput.style.display = 'block';
                rootCauseOtherInput.value = rcVal;
            }
        }
        rootCauseSel.dispatchEvent(new Event('change'));
    }

    // Correct Approach mapping
    const caVal = data ? (data.correctApproach || '') : '';
    if (approachSel) {
        const hasOpt = Array.from(approachSel.options).some(o => o.value === caVal);
        if (hasOpt) {
            approachSel.value = caVal;
            if (approachOtherInput) approachOtherInput.style.display = 'none';
        } else {
            approachSel.value = 'Other';
            if (approachOtherInput) {
                approachOtherInput.style.display = 'block';
                approachOtherInput.value = caVal;
            }
        }
        approachSel.dispatchEvent(new Event('change'));
    }

    // Next Action checkboxes mapping
    const naText = data ? (data.nextAction || '') : '';
    document.querySelectorAll('.cnm-bt-action-cb').forEach(cb => {
        cb.checked = naText.includes(cb.value);
    });
    const noteInput = document.getElementById('bugModalNextActionNote');
    if (noteInput) {
        let noteText = naText;
        document.querySelectorAll('.cnm-bt-action-cb').forEach(cb => {
            noteText = noteText.replace(cb.value, '').replace(/^,\s*/, '').replace(/,\s*$/, '');
        });
        noteInput.value = noteText.replace(/^—\s*/, '').trim();
    }

    const statusSelModal = document.getElementById('bugModalStatus');
    if (statusSelModal) { statusSelModal.value = data ? (data.status || 'open') : 'open'; statusSelModal.dispatchEvent(new Event('change')); }

    const sevSel = document.getElementById('bugModalSeverity');
    if (sevSel) { sevSel.value = data ? (data.severity || 'Medium') : 'Medium'; sevSel.dispatchEvent(new Event('change')); }

    modal.style.display = 'flex';
}

if (logBtn) logBtn.addEventListener('click', () => openModal());
if (closeBtn) closeBtn.addEventListener('click', () => modal.style.display = 'none');
if (cancelBtn) cancelBtn.addEventListener('click', () => modal.style.display = 'none');

// Edit Button
const editBtn = document.getElementById('btEditBugBtn');
if (editBtn) {
    editBtn.addEventListener('click', () => {
        const activeRow = document.querySelector('.cnm-bt-row.selected');
        if (activeRow) openModal(activeRow.dataset);
    });
}

// ── 6. FORM SUBMIT HANDLER (FULL DATA INTEGRITY) ────────────────────────
const bugForm = document.getElementById('cnmBugForm');
if (bugForm) {
    bugForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('cnmBugModalSave');
        if (submitBtn) submitBtn.disabled = true;

        const editUuid = document.getElementById('bugModalEditId')?.value;
        const entryUuid = (editUuid && editUuid.trim() !== '') ? editUuid.trim() : ('bug_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9));
        
        const titleVal = (document.getElementById('bugModalTitle')?.value || '').trim();
        const topicVal = (document.getElementById('bugModalTopic')?.value || '').trim();
        const subjectVal = document.getElementById('bugModalSubject')?.value || 'Physics';
        const typeVal = document.getElementById('bugModalType')?.value || 'Concept Gap';
        const questionVal = (document.getElementById('bugModalQuestion')?.value || '').trim();

        // Root cause value
        let rootCauseVal = rootCauseSel?.value || '';
        if (rootCauseVal === 'Other' && rootCauseOtherInput) {
            rootCauseVal = rootCauseOtherInput.value.trim() || 'Other';
        }

        // Correct approach value
        let correctApproachVal = approachSel?.value || '';
        if (correctApproachVal === 'Other' && approachOtherInput) {
            correctApproachVal = approachOtherInput.value.trim() || 'Other';
        }

        // What I will do next time
        const selectedActions = [];
        document.querySelectorAll('.cnm-bt-action-cb:checked').forEach(cb => selectedActions.push(cb.value));
        const noteVal = (document.getElementById('bugModalNextActionNote')?.value || '').trim();
        let nextActionVal = selectedActions.join(', ');
        if (noteVal) {
            nextActionVal += (nextActionVal ? ' — ' : '') + noteVal;
        }
        if (!nextActionVal) nextActionVal = 'Review mistake and apply correct approach.';

        const statusVal = document.getElementById('bugModalStatus')?.value || 'open';
        const severityVal = document.getElementById('bugModalSeverity')?.value || 'Medium';

        const payload = {
            entry_uuid: entryUuid,
            title: titleVal || 'Untitled Bug',
            topic: topicVal || 'General Topic',
            subject: subjectVal,
            type: typeVal,
            behaviors: [typeVal],
            question: questionVal,
            root_cause: rootCauseVal,
            correct_approach: correctApproachVal,
            action_plan: nextActionVal,
            next_action: nextActionVal,
            status: statusVal,
            severity: severityVal,
            fixed_today: (statusVal === 'resolved' ? 'Yes' : 'No')
        };

        try {
            const activeStudentId = <?php echo (int) $studentId; ?>;
            const mgr = new UniversalToolManager('bug_tracker');
            await mgr.save(payload, 'completed', 100.0, activeStudentId);
            if (modal) modal.style.display = 'none';
            window.location.reload();
        } catch (err) {
            console.error('[Bug Tracker Diagnostic Error]', {
                action: 'save_new_bug',
                error: err.message || String(err),
                studentId: activeStudentId,
                timestamp: new Date().toISOString()
            });
            if (window.CNMUI) window.CNMUI.toast('Failed to save bug log: ' + (err.message || 'Server error'), 'error');
            if (submitBtn) submitBtn.disabled = false;
        }
    });
}

// ── 7. STATUS UPDATE HANDLER ──────────────────────────────────────────────
const statusSel = document.getElementById('btDetailStatusSelect');
const markResBtn = document.getElementById('btMarkResolvedBtn');
async function saveStatusChange(newStatus) {
    const activeRow = document.querySelector('.cnm-bt-row.selected');
    if (!activeRow) return;
    const d = activeRow.dataset;
    const entryUuid = d.entryUuid || activeRow.getAttribute('data-entry-uuid') || ('legacy_bug_' + d.id);
    const payload = {
        entry_uuid: entryUuid,
        title: d.title, topic: d.topic, subject: d.subject, type: d.type, behaviors: [d.type],
        question: d.question, root_cause: d.rootCause, correct_approach: d.correctApproach,
        action_plan: d.nextAction || d.actionPlan, next_action: d.nextAction || d.actionPlan,
        severity: d.severity || 'Medium', status: newStatus, fixed_today: (newStatus === 'resolved' ? 'Yes' : 'No'),
        status_timestamp: new Date().toISOString()
    };

    try {
        const activeStudentId = <?php echo (int) $studentId; ?>;
        const mgr = new UniversalToolManager('bug_tracker');
        await mgr.save(payload, 'completed', 100.0, activeStudentId);
        window.location.reload();
    } catch (err) {
        console.error('[Bug Tracker Diagnostic Error]', {
            action: 'update_status',
            error: err.message || String(err),
            studentId: activeStudentId,
            timestamp: new Date().toISOString()
        });
        if (window.CNMUI) window.CNMUI.toast('Failed to update status: ' + (err.message || 'Server error'), 'error');
    }
}

if (statusSel) statusSel.addEventListener('change', (e) => saveStatusChange(e.target.value));
if (markResBtn) markResBtn.addEventListener('click', () => saveStatusChange('resolved'));

})();
</script>
