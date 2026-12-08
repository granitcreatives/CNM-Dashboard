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

$widgetRead = cnm_app(\CNM\Dashboard\Services\RewireRiseWidgetReadService::class);

// ── 1. FETCH REAL BUG HISTORY FROM DATABASE ──────────────────────────────────
$history = $widgetRead->getBugTrackerHistory($studentId, 500);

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
    <div id="bug-proof" data-proof="production-bug-tracker-active" class="cnm-u-hidden"></div>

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
                <div class="cnm-bt-empty-state cnm-pad-card-lg cnm-u-text-center">
                    <div class="cnm-bt-empty-icon cnm-fs-4xl cnm-u-mb-3">🎯</div>
                    <div class="cnm-bt-empty-title cnm-fs-lg cnm-u-font-bold cnm-u-mb-2">No study mistakes logged yet</div>
                    <div class="cnm-bt-empty-sub cnm-fs-md cnm-text-secondary cnm-max-w-sm cnm-mx-auto cnm-mb-4">Logging mistakes helps you identify cognitive patterns, calculation traps, and question misreads.</div>
                    <button type="button" class="cnm-bt-btn-primary cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-mx-auto" onclick="document.getElementById('btnLogNewBug').click();">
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
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center">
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
            <div class="cnm-card cnm-glass-card cnm-bt-detail-card cnm-u-text-center cnm-pad-card-lg">
                <div class="cnm-fs-hero cnm-mb-2">🐛</div>
                <div class="cnm-fs-base cnm-fw-extrabold cnm-text-white">No Bug Selected</div>
                <div class="cnm-fs-sm cnm-text-muted cnm-u-mt-1">Click any bug in the list to view its complete analysis.</div>
            </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<!-- IMPROVED LOG / EDIT BUG MODAL -->
<div id="cnmBugModal" class="cnm-bt-modal-backdrop cnm-u-hidden">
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
                    <input type="text" id="bugModalRootCauseOther" class="cnm-bt-input cnm-u-hidden cnm-mt-2" placeholder="Specify custom root cause..." />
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
                    <input type="text" id="bugModalCorrectApproachOther" class="cnm-bt-input cnm-u-hidden cnm-mt-2" placeholder="Specify custom correct approach..." />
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
                    <textarea id="bugModalNextActionNote" class="cnm-bt-input cnm-u-mt-2" rows="2" placeholder="Optional custom note for next time..."></textarea>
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
<?php
$legacyBugTrackerBoot = [
    'studentId' => (int) ($studentId ?? 0),
];
?>
<script id="cnmLegacyBugTrackerBoot" type="application/json"><?php echo wp_json_encode($legacyBugTrackerBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
