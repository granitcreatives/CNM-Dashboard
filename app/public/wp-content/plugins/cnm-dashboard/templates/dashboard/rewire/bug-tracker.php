<?php
/**
 * Component: REWIRE -> Production Bug Tracker
 * Accent Color: Gold / Amber (#F59E0B) & Red (#F87171)
 * Visual Baseline: 100% match to Production Reference Specification (Screenshot 1)
 * Architecture: UniversalToolManager ('bug_tracker') single source of truth.
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

global $wpdb;
$historyTable = $wpdb->prefix . 'cnm_universal_tool_history';

echo "<!-- BUG TRACKER STUDENT ID = {$studentId} -->\n";

// ── 1. FETCH REAL BUG HISTORY FROM DATABASE ──────────────────────────────────
$history = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$historyTable}
     WHERE student_id = %d AND tool_type = %s
     ORDER BY id DESC LIMIT 500",
    $studentId, 'bug_tracker'
)) ?: [];

echo "<!-- HISTORY COUNT = " . count($history) . " -->\n";

foreach ($history as $row) {
    if (isset($row->data)) {
        $row->data_decoded = json_decode($row->data, true) ?: [];
    } else {
        $row->data_decoded = [];
    }
}

// Parse decoded bug items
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
    $status = in_array($rawStatus, ['open', 'resolved', 'revisited'], true) ? $rawStatus : 'open';
    
    if ($status === 'open') $openCount++;
    elseif ($status === 'resolved') $resolvedCount++;
    elseif ($status === 'revisited') $revisitedCount++;

    if ($latestRow->created_at >= $thisWeekStr) { $thisWeekCount++; }

    $bRaw     = $d['behaviors'] ?? ($d['type'] ?? 'Concept Gap');
    $bRaw     = $d['type'] ?? ($d['behaviors'] ?? 'Concept Gap');
    $primaryB = is_array($bRaw) ? ($bRaw[0] ?? 'Concept Gap') : (string)$bRaw;
    $subject  = $d['subject'] ?? 'Physics';
    $topic    = $d['topic']   ?? $d['cause'] ?? $d['causes'] ?? 'General Topic';
    $title    = $d['title']   ?? $d['action_plan'] ?? 'Study Distraction / Error';

    $typeDistribution[$primaryB]  = ($typeDistribution[$primaryB] ?? 0) + 1;
    $subjectDistribution[$subject] = ($subjectDistribution[$subject] ?? 0) + 1;
    $topicDistribution[$topic]     = ($topicDistribution[$topic] ?? 0) + 1;

    $sigKey = strtolower($subject . '|' . $topic . '|' . $primaryB);
    $signatureCounts[$sigKey] = ($signatureCounts[$sigKey] ?? 0) + 1;
    $bugIdx++;

    $actionPlanVal = $d['action_plan'] ?? $d['next_action'] ?? 'Revise sub-topic daily and solve 5 PYQs.';

    $bugsList[] = [
        'db_id'          => (int) $latestRow->id,
        'entry_uuid'     => $uuid,
        'bug_id'         => sprintf('BUG-%03d', $bugIdx),
        'title'          => $title,
        'topic'          => $topic,
        'type'           => $primaryB,
        'subject'        => $subject,
        'status'         => $status,
        'times_repeated' => $signatureCounts[$sigKey],
        'date'           => wp_date('d M Y', strtotime($latestRow->created_at)),
        'created_at'     => $latestRow->created_at,
        'question'       => $d['question'] ?? 'Practice mistake identified during study session.',
        'root_cause'     => $d['root_cause'] ?? $d['cause'] ?? $d['causes'] ?? 'Formula recall or distraction during block.',
        'correct_approach'=> $d['correct_approach'] ?? 'Review definitions and execute targeted practice.',
        'next_action'    => $actionPlanVal,
        'action_plan'    => $actionPlanVal,
    ];
}

echo "<!-- BUGS COUNT = " . count($bugsList) . " -->\n";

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
if ($totalBugs === 0 || ($fixRatePct >= 80 && $openCount <= 2)) {
    $bugHealthScore = 'Excellent';
    $healthColor = '#10B981';
} elseif ($fixRatePct >= 60) {
    $bugHealthScore = 'Improving';
    $healthColor = '#60A5FA';
} elseif ($fixRatePct < 40 || $openCount > 5) {
    $bugHealthScore = 'Critical';
    $healthColor = '#F87171';
}

// Smart Dynamic Insights Text Generator
$smartInsightText = 'Log mistakes consistently to uncover cognitive weakness patterns.';
if ($mostCommonType !== 'None' && $mostCommonTypePct > 0) {
    $smartInsightText = "{$mostCommonTypePct}% of your logged mistakes are {$mostCommonType}s.";
    if ($mostAffectedSubj !== 'None') {
        $smartInsightText .= " {$mostAffectedSubj} is currently your most affected subject.";
    }
}

$selectedBug = !empty($bugsList) ? $bugsList[0] : null;
?>

<div class="cnm-desktop-layout" id="rewireBugTrackerWrapper" data-student-id="<?php echo $studentId; ?>">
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

    <!-- 2. TOP METRIC CARDS (4 CARDS MATCHING SCREENSHOT 1) -->
    <div class="cnm-bt-metrics-grid">
        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--blue">🐛</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo $openCount; ?></div>
                <div class="cnm-bt-metric-lbl">Open Bugs</div>
                <div class="cnm-bt-metric-sub">Need your attention</div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--gold">🔄</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo $resolvedCount; ?></div>
                <div class="cnm-bt-metric-lbl">Resolved Bugs</div>
                <div class="cnm-bt-metric-sub">Great! Keep going</div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--blue">📈</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo $fixRatePct; ?>%</div>
                <div class="cnm-bt-metric-lbl">Fix Rate</div>
                <div class="cnm-bt-metric-sub">Bugs resolved</div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-bt-metric-card">
            <div class="cnm-bt-metric-icon cnm-bt-icon--purple">📅</div>
            <div class="cnm-bt-metric-body">
                <div class="cnm-bt-metric-val"><?php echo $thisWeekCount; ?></div>
                <div class="cnm-bt-metric-lbl">Bugs This Week</div>
                <div class="cnm-bt-metric-sub">Keep tracking!</div>
            </div>
        </div>
    </div>

    <!-- 3. MAIN WORKSPACE WITH RIGHT DETAIL PANEL (SCREENSHOT 1) -->
    <div class="cnm-bt-main-grid">

        <!-- LEFT COLUMN: Filter Bar & Table & Mistake Insights -->
        <div class="cnm-bt-left-col">
            
            <!-- Filters & Search Toolbar -->
            <div class="cnm-bt-toolbar">
                <div class="cnm-bt-tabs">
                    <button type="button" class="cnm-bt-tab active" data-tab="all">All Bugs</button>
                    <button type="button" class="cnm-bt-tab" data-tab="open">Open <span class="cnm-bt-tab-badge"><?php echo $openCount; ?></span></button>
                    <button type="button" class="cnm-bt-tab" data-tab="resolved">Resolved <span class="cnm-bt-tab-badge cnm-bt-tab-badge--gold"><?php echo $resolvedCount; ?></span></button>
                    <button type="button" class="cnm-bt-tab" data-tab="revisited">Revisited <span class="cnm-bt-tab-badge cnm-bt-tab-badge--blue"><?php echo $revisitedCount; ?></span></button>
                </div>

                <div class="cnm-bt-tools">
                    <div class="cnm-bt-search-wrap">
                        <span class="cnm-bt-search-icon">🔍</span>
                        <input type="text" id="bugSearchInput" class="cnm-bt-search-input" placeholder="Search bugs..." />
                    </div>
                    <select id="bugSubjectSelect" class="cnm-bt-select">
                        <option value="all">All Subjects</option>
                        <option value="Physics">Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="Mathematics">Mathematics</option>
                        <option value="Biology">Biology</option>
                    </select>
                    <select id="bugSortSelect" class="cnm-bt-select">
                        <option value="newest">Newest First</option>
                        <option value="oldest">Oldest First</option>
                    </select>
                </div>
            </div>

            <!-- Bugs Data Table -->
            <div class="cnm-card cnm-glass-card cnm-bt-table-card">
                <?php if (empty($bugsList)): ?>
                <div class="cnm-bt-empty-state">
                    <div class="cnm-bt-empty-icon">🐛</div>
                    <div class="cnm-bt-empty-title">No study mistakes logged yet</div>
                    <div class="cnm-bt-empty-sub">Click "+ Log New Bug" to record your first mistake and protect your rank.</div>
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
                            <?php echo "<!-- FIRST BUG UUID = " . ($bugsList[0]['entry_uuid'] ?? 'NONE') . " -->\n"; ?>
                            <?php foreach ($bugsList as $b): 
                                $typeClass = match(strtolower($b['type'])) {
                                    'concept gap' => 'chip-gap',
                                    'calculation error' => 'chip-calc',
                                    'misread question' => 'chip-read',
                                    'time pressure' => 'chip-time',
                                    default => 'chip-careless'
                                };
                                $statusClass = match($b['status']) {
                                    'resolved' => 'status-resolved',
                                    'revisited' => 'status-revisited',
                                    default => 'status-open'
                                };
                            ?>
                            <tr class="cnm-bt-row <?php echo $b === $selectedBug ? 'selected' : ''; ?>" 
                                data-id="<?php echo $b['db_id']; ?>"
                                data-entry-uuid="<?php echo esc_attr($b['entry_uuid']); ?>"
                                data-bug-id="<?php echo esc_attr($b['bug_id']); ?>"
                                data-status="<?php echo esc_attr($b['status']); ?>"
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
                                <td><span class="cnm-bt-chip <?php echo $typeClass; ?>"><?php echo esc_html($b['type']); ?></span></td>
                                <td class="cnm-bt-col-subj"><?php echo esc_html($b['subject']); ?></td>
                                <td><span class="cnm-bt-status <?php echo $statusClass; ?>"><?php echo ucfirst($b['status']); ?></span></td>
                                <td class="cnm-bt-col-date"><?php echo esc_html($b['date']); ?></td>
                                <td><button type="button" class="cnm-bt-view-btn">View ›</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <!-- Mistake Insights Strip (Bottom 3 Donut Cards) -->
            <div class="cnm-bt-insights-strip">
                <div class="cnm-card cnm-glass-card cnm-bt-insights-banner">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <div class="cnm-bt-insights-title">Mistake Insights</div>
                        <span class="cnm-bt-chip" id="btHealthBadge" style="background:rgba(255,255,255,0.06); color:<?php echo $healthColor; ?>; border:1px solid <?php echo $healthColor; ?>;">Health: <?php echo esc_html($bugHealthScore); ?></span>
                    </div>
                    <div class="cnm-bt-insights-sub" id="btSmartInsightText"><?php echo esc_html($smartInsightText); ?></div>
                </div>

                <div class="cnm-card cnm-glass-card cnm-bt-donut-card">
                    <div class="cnm-bt-donut-info">
                        <div class="cnm-bt-donut-lbl">Most Common Type</div>
                        <div class="cnm-bt-donut-val font-gold"><?php echo esc_html($mostCommonType); ?></div>
                        <div class="cnm-bt-donut-sub"><?php echo $mostCommonTypePct; ?>% of total bugs</div>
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
                        <div class="cnm-bt-donut-sub"><?php echo $mostAffectedSubjPct; ?>% of total bugs</div>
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
                        <div class="cnm-bt-donut-sub"><?php echo $mostBuggyTopicCount; ?> bugs logged</div>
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

        <!-- RIGHT COLUMN: Production Detail Panel (Screenshot 1) -->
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
                    <div class="cnm-bt-detail-lbl">Topic</div>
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
                    <div class="cnm-bt-detail-lbl">Question</div>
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
                        <select id="btDetailStatusSelect" class="cnm-bt-theme-select">
                            <option value="open" <?php selected($selectedBug['status'], 'open'); ?>>Open</option>
                            <option value="resolved" <?php selected($selectedBug['status'], 'resolved'); ?>>Resolved</option>
                            <option value="revisited" <?php selected($selectedBug['status'], 'revisited'); ?>>Revisited</option>
                        </select>
                        <span class="cnm-bt-arrow">▼</span>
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

<!-- LOG / EDIT BUG MODAL -->
<div id="cnmBugModal" class="cnm-bt-modal-backdrop" style="display:none;">
    <div class="cnm-bt-modal-content cnm-glass-card">
        <div class="cnm-bt-modal-header">
            <h3 class="cnm-bt-modal-title" id="bugModalHeading">🎯 Log Actionable Mistake</h3>
            <button type="button" class="cnm-bt-close-btn" id="cnmBugModalClose">✕</button>
        </div>
        <form id="cnmBugForm" class="cnm-bt-modal-form">
            <input type="hidden" id="bugModalEditId" value="" />
            <div class="cnm-bt-modal-grid">
                <div><label class="cnm-bt-lbl">Title</label><input type="text" id="bugModalTitle" class="cnm-bt-input" required placeholder="e.g. Kinematics Sign Error" /></div>
                <div><label class="cnm-bt-lbl">Topic / Chapter</label><input type="text" id="bugModalTopic" class="cnm-bt-input" required placeholder="e.g. Motion in 1D" /></div>
                <div><label class="cnm-bt-lbl">Subject</label><select id="bugModalSubject" class="cnm-bt-input"><option value="Physics">Physics</option><option value="Chemistry">Chemistry</option><option value="Mathematics">Mathematics</option><option value="Biology">Biology</option></select></div>
                <div><label class="cnm-bt-lbl">Bug Type</label><select id="bugModalType" class="cnm-bt-input"><option value="Concept Gap">Concept Gap</option><option value="Calculation Error">Calculation Error</option><option value="Misread Question">Misread Question</option><option value="Time Pressure">Time Pressure</option><option value="Careless Error">Careless Error</option></select></div>
                <div class="full-width"><label class="cnm-bt-lbl">Question / Problem Prompt</label><textarea id="bugModalQuestion" class="cnm-bt-input" rows="2" placeholder="What was the question?"></textarea></div>
                <div class="full-width"><label class="cnm-bt-lbl">Root Cause</label><textarea id="bugModalRootCause" class="cnm-bt-input" rows="2" placeholder="Why did the mistake happen?"></textarea></div>
                <div class="full-width"><label class="cnm-bt-lbl">Correct Approach</label><textarea id="bugModalCorrectApproach" class="cnm-bt-input" rows="2" placeholder="How to solve it correctly?"></textarea></div>
                <div class="full-width"><label class="cnm-bt-lbl">What I Will Do Next Time</label><textarea id="bugModalNextAction" class="cnm-bt-input" rows="2" placeholder="Specific action plan to prevent recurrence..."></textarea></div>
                <div><label class="cnm-bt-lbl">Status</label><select id="bugModalStatus" class="cnm-bt-input"><option value="open">Open</option><option value="resolved">Resolved</option><option value="revisited">Revisited</option></select></div>
                <div><label class="cnm-bt-lbl">Severity</label><select id="bugModalSeverity" class="cnm-bt-input"><option value="Low">Low</option><option value="Medium" selected>Medium</option><option value="High">High</option><option value="Critical">Critical</option></select></div>
            </div>
            <div class="cnm-bt-modal-footer">
                <button type="button" class="cnm-bt-btn-sub" id="cnmBugModalCancel">Cancel</button>
                <button type="submit" class="cnm-bt-btn-gold" id="cnmBugModalSave">Save Mistake Log</button>
            </div>
        </form>
    </div>
</div>

<!-- STYLES MATCHING PRODUCTION BASELINE (SCREENSHOT 1) -->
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
.cnm-bt-select {
    background: rgba(18,18,22,0.9); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px;
    padding: 6px 12px; font-size: 12px; color: var(--text-secondary); outline: none; cursor: pointer;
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
.cnm-bt-pagination { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: rgba(0,0,0,0.2); }
.cnm-bt-page-info { font-size: 11px; color: var(--text-muted); }
.cnm-bt-page-btns { display: flex; gap: 4px; }
.cnm-bt-page-btn { background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); color: #fff; width: 26px; height: 26px; border-radius: 6px; font-size: 11px; cursor: pointer; }
.cnm-bt-page-btn.active { background: #F59E0B; color: #0F172A; font-weight: 800; border-color: #F59E0B; }

/* Insights Strip */
.cnm-bt-insights-strip { display: grid; grid-template-columns: 1.4fr 1fr 1fr 1fr; gap: 14px; }
.cnm-bt-insights-banner { padding: 16px; display: flex; flex-direction: column; justify-content: center; }
.cnm-bt-insights-title { font-size: 14px; font-weight: 900; color: #fff; }
.cnm-bt-insights-sub { font-size: 11px; color: var(--text-muted); margin-top: 4px; }

.cnm-bt-donut-card { padding: 14px 16px; display: flex; align-items: center; justify-content: space-between; }
.cnm-bt-donut-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; color: var(--text-muted); }
.cnm-bt-donut-val { font-size: 13px; font-weight: 900; margin-top: 2px; }
.cnm-bt-donut-sub { font-size: 10px; color: var(--text-secondary); margin-top: 2px; }

/* Right Detail Column */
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

.cnm-bt-select-wrap { position: relative; display: flex; align-items: center; }
.cnm-bt-theme-select { width: 100%; background: rgba(18,18,22,0.9); border: 1px solid rgba(245,158,11,0.3); border-radius: 8px; padding: 8px 12px; font-size: 12px; font-weight: 800; color: #FCD34D; outline: none; appearance: none; cursor: pointer; }
.cnm-bt-arrow { position: absolute; right: 10px; font-size: 10px; color: #F59E0B; pointer-events: none; }

.cnm-bt-detail-actions { display: flex; flex-direction: column; gap: 8px; margin-top: 6px; }
.cnm-bt-btn-gold { background: #F59E0B; color: #0F172A; font-size: 13px; font-weight: 900; border: none; border-radius: 8px; padding: 10px; cursor: pointer; text-align: center; }
.cnm-bt-btn-sub { background: rgba(255,255,255,0.05); color: var(--text-secondary); border: 1px solid rgba(255,255,255,0.1); font-size: 12px; font-weight: 700; border-radius: 8px; padding: 8px; cursor: pointer; text-align: center; }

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

@media (max-width: 1100px) {
    .cnm-bt-main-grid { grid-template-columns: 1fr; }
    .cnm-bt-metrics-grid { grid-template-columns: repeat(2, 1fr); }
    .cnm-bt-insights-strip { grid-template-columns: 1fr 1fr; }
}
</style>

<script>
(function() {
'use strict';

const table = document.getElementById('btBugsTable');
const rows = document.querySelectorAll('.cnm-bt-row');
const tabBtns = document.querySelectorAll('.cnm-bt-tab');
const searchInput = document.getElementById('bugSearchInput');
const subjectSelect = document.getElementById('bugSubjectSelect');

// Tab filtering
tabBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        tabBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const tab = this.dataset.tab;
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

// Row selection & Detail Drawer Update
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
            const rCount = parseInt(d.timesRepeated || '1');
            document.getElementById('btDetailRepeated').textContent = rCount + (rCount > 1 ? ' Times' : ' Time');
        }

        const statusSelect = document.getElementById('btDetailStatusSelect');
        if (statusSelect) statusSelect.value = d.status;
    });
});
// Sorting logic & Modal Triggers
const sortSelect = document.getElementById('bugSortSelect');
if (sortSelect && table) {
    sortSelect.addEventListener('change', function() {
        const tbody = table.querySelector('tbody');
        if (!tbody) return;
        const rowsArr = Array.from(tbody.querySelectorAll('.cnm-bt-row'));
        rowsArr.sort((a, b) => {
            const idA = parseInt(a.dataset.id || '0');
            const idB = parseInt(b.dataset.id || '0');
            return this.value === 'oldest' ? idA - idB : idB - idA;
        });
        rowsArr.forEach(r => tbody.appendChild(r));
    });
}

// Modal open/close handlers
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
    document.getElementById('bugModalSubject').value = data ? (data.subject || 'Physics') : 'Physics';
    document.getElementById('bugModalType').value = data ? (data.type || 'Concept Gap') : 'Concept Gap';
    document.getElementById('bugModalQuestion').value = data ? (data.question || '') : '';
    document.getElementById('bugModalRootCause').value = data ? (data.rootCause || '') : '';
    document.getElementById('bugModalCorrectApproach').value = data ? (data.correctApproach || '') : '';
    document.getElementById('bugModalNextAction').value = data ? (data.nextAction || '') : '';
    document.getElementById('bugModalStatus').value = data ? (data.status || 'open') : 'open';
    modal.style.display = 'flex';
}

if (logBtn) logBtn.addEventListener('click', () => openModal());
if (closeBtn) closeBtn.addEventListener('click', () => modal.style.display = 'none');
if (cancelBtn) cancelBtn.addEventListener('click', () => modal.style.display = 'none');

// Edit active bug handler
const editBtn = document.getElementById('btEditBugBtn');
if (editBtn) {
    editBtn.addEventListener('click', () => {
        const activeRow = document.querySelector('.cnm-bt-row.selected');
        if (activeRow) openModal(activeRow.dataset);
    });
}

// Clean Single Submit Handler
const bugForm = document.getElementById('cnmBugForm');
if (bugForm) {
    bugForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('cnmBugModalSave');
        if (submitBtn) submitBtn.disabled = true;

        const editUuid = document.getElementById('bugModalEditId')?.value;
        const entryUuid = (editUuid && editUuid.trim() !== '') ? editUuid.trim() : ('bug_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9));
        
        const titleVal = (document.getElementById('bugModalTitle')?.value || '').trim() || 'Untitled Mistake Log';
        const topicVal = (document.getElementById('bugModalTopic')?.value || '').trim() || 'General Topic';
        const subjectVal = document.getElementById('bugModalSubject')?.value || 'Physics';
        const typeVal = document.getElementById('bugModalType')?.value || 'Concept Gap';
        const questionVal = (document.getElementById('bugModalQuestion')?.value || '').trim() || 'Practice question context';
        const rootCauseVal = (document.getElementById('bugModalRootCause')?.value || '').trim() || 'Formula recall gap';
        const correctApproachVal = (document.getElementById('bugModalCorrectApproach')?.value || '').trim() || 'Targeted practice';
        const actionPlanVal = (document.getElementById('bugModalNextAction')?.value || '').trim() || 'Revise sub-topic daily';
        const statusVal = document.getElementById('bugModalStatus')?.value || 'open';
        const severityVal = document.getElementById('bugModalSeverity')?.value || 'Medium';

        const payload = {
            entry_uuid: entryUuid,
            title: titleVal,
            topic: topicVal,
            subject: subjectVal,
            type: typeVal,
            behaviors: [typeVal],
            question: questionVal,
            root_cause: rootCauseVal,
            correct_approach: correctApproachVal,
            action_plan: actionPlanVal,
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
            alert('Failed to save bug log: ' + (err.message || 'Server error'));
            if (submitBtn) submitBtn.disabled = false;
        }
    });
}

// Clean Single Status Change Function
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
        action_plan: d.nextAction || d.actionPlan, status: newStatus, fixed_today: (newStatus === 'resolved' ? 'Yes' : 'No'),
        status_timestamp: new Date().toISOString()
    };

    try {
        const activeStudentId = <?php echo (int) $studentId; ?>;
        const mgr = new UniversalToolManager('bug_tracker');
        await mgr.save(payload, 'completed', 100.0, activeStudentId);
        window.location.reload();
    } catch (err) {
        alert('Failed to update status: ' + (err.message || 'Server error'));
    }
}

if (statusSel) statusSel.addEventListener('change', (e) => saveStatusChange(e.target.value));
if (markResBtn) markResBtn.addEventListener('click', () => saveStatusChange('resolved'));

})();
</script>
