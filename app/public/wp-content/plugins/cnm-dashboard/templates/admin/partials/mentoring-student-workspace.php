<?php
/**
 * Partial: Mentoring Workspace Left Scholar Roster + Right Shared Review, Evidence & Feedback Pane.
 *
 * @var bool   $isAdminUser
 * @var string $defaultScope
 * @var array  $initialStudents
 * @var string $todayStr
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="mentor-layout">
    <!-- Left Rail: Assigned / Cohort Scholars -->
    <div class="panel-card" role="region" aria-label="Assigned Students">
        <div class="panel-head">
            <h2 class="panel-title" id="cnm-roster-heading"><?php echo $defaultScope === 'cohort' ? 'Cohort Mentorships' : 'Assigned Scholars'; ?></h2>
            <span class="badge badge-gold cnm-adm-tabular" id="assigned-students-count"><?php echo count($initialStudents); ?></span>
        </div>
        <p id="cnm-roster-subcopy" class="cnm-fs-xs cnm-text-muted cnm-mb-3">
            <?php echo $defaultScope === 'cohort'
                ? 'All mentor-assigned scholars across the lab. Private unshared review drafts remain hidden.'
                : 'Only scholars explicitly assigned to your mentor profile appear here. Private unshared review drafts remain hidden.'; ?>
        </p>
        <div class="cnm-mentor-rail-controls">
            <label for="cnm-mentor-search" class="screen-reader-text">Search scholars</label>
            <input
                type="search"
                id="cnm-mentor-search"
                class="field-input"
                placeholder="Filter by scholar, mentor, or exam..."
            >
            <div class="cnm-mentor-filter-row" role="group" aria-label="Filter scholar roster">
                <button type="button" class="cnm-mentor-filter-pill is-active" data-roster-filter="all">All</button>
                <button type="button" class="cnm-mentor-filter-pill" data-roster-filter="needs_feedback">Needs Feedback</button>
                <button type="button" class="cnm-mentor-filter-pill" data-roster-filter="shared">Shared</button>
                <button type="button" class="cnm-mentor-filter-pill" data-roster-filter="awaiting">Awaiting Share</button>
            </div>
        </div>
        <div id="mentor-students-list" class="student-list"></div>
    </div>

    <!-- Right Workspace: Selected Student Shared Review, Separated Evidence, Doubts & Feedback -->
    <section id="mentor-detail-pane" aria-live="polite">
        <div class="cnm-mentor-readiness-box" id="mentor-empty-selection">
            <div class="cnm-mentor-readiness-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>
            </div>
            <h3 id="mentor-empty-heading" class="cnm-u-m-0 cnm-fs-xl cnm-fw-extrabold">
                <?php
                if (empty($initialStudents)) {
                    echo $isAdminUser
                        ? 'No mentor-to-scholar assignments are active yet.'
                        : 'No scholars are currently assigned to your mentor profile.';
                } else {
                    echo 'Select a scholar from the roster to inspect their shared weekly review and 5R evidence.';
                }
                ?>
            </h3>
            <p id="mentor-empty-subcopy" class="cnm-u-m-0 cnm-text-muted cnm-fs-md cnm-max-w-md">
                <?php
                if (empty($initialStudents)) {
                    echo $isAdminUser
                        ? 'Assign mentors to real scholars in Identity Graph so students can deliberately share weekly snapshots, REFOCUS execution, and REWIRE study contracts.'
                        : 'Scholar-to-mentor assignments are managed by administrators in Identity Graph. Private student drafts stay hidden until shared.';
                } else {
                    echo 'Private student working drafts remain strictly hidden until the scholar deliberately shares a weekly review snapshot.';
                }
                ?>
            </p>
            <?php if (empty($initialStudents)): ?>
                <div class="cnm-mentor-readiness-actions">
                    <?php if ($isAdminUser): ?>
                        <a href="<?php echo esc_url(home_url('/admin/identities')); ?>" class="btn btn-gold">Assign Mentors in Identity Graph &#8599;</a>
                        <a href="<?php echo esc_url(home_url('/admin')); ?>" class="btn">Return to Flight Deck &#8599;</a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="btn">Open Doubt Triage &#8599;</a>
                </div>
            <?php endif; ?>
        </div>

        <div id="mentor-active-workspace" class="cnm-u-hidden cnm-u-flex-col cnm-u-gap-4">
            <!-- Student Header + Shared Week Selector -->
            <div class="panel-card">
                <div class="panel-head cnm-u-mb-0">
                    <div>
                        <div class="mentor-eyebrow" id="detail-student-meta">ASSIGNED SCHOLAR</div>
                        <h2 id="detail-student-name" class="cnm-mt-1 cnm-fs-2xl cnm-fw-extrabold">Scholar</h2>
                    </div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                        <?php if ($isAdminUser): ?>
                            <a href="<?php echo esc_url(home_url('/admin')); ?>" id="detail-360-dossier-link" class="btn">360&deg; Dossier &#8599;</a>
                        <?php endif; ?>
                        <label for="mentor-week-select" class="cnm-fs-sm cnm-text-muted cnm-u-font-bold">Review Week:</label>
                        <select id="mentor-week-select" class="field-select cnm-w-auto cnm-min-w-md"></select>
                    </div>
                </div>
            </div>

            <!-- 1. Immutable Shared Weekly Review Snapshot -->
            <div class="panel-card" id="mentor-shared-review-panel">
                <div class="panel-head">
                    <div>
                        <span class="mentor-eyebrow">1. DELIBERATELY SHARED WEEKLY REVIEW</span>
                        <h3 class="panel-title cnm-u-mt-1" id="shared-review-heading">Weekly Review Snapshot</h3>
                    </div>
                    <span class="badge badge-muted" id="shared-review-badge">Not Shared Yet</span>
                </div>
                <div id="shared-review-body"></div>
            </div>

            <!-- 2. Separated Learning Evidence (3 Distinct Panels) -->
            <div>
                <div class="mentor-eyebrow cnm-mb-2">2. SEPARATED LEARNING EVIDENCE</div>
                <div class="evidence-grid" id="mentor-evidence-grid">
                    <div class="evidence-card independent" id="evidence-card-independent" data-evidence-category="independent_practice">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2">
                            <strong class="cnm-fs-base">Independent Practice</strong>
                            <span class="badge badge-green">Server-Assessed</span>
                        </div>
                        <div class="policy-note">
                            Questions solved correctly without hints or viewing the worked solution, plus independent spaced reassessments and verified test scores.
                        </div>
                        <div id="evidence-independent-body"></div>
                    </div>

                    <div class="evidence-card assisted" id="evidence-card-assisted" data-evidence-category="assisted_activity">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2">
                            <strong class="cnm-fs-base">Assisted &amp; Solution-Viewed</strong>
                            <span class="badge badge-amber">Not Independent Solves</span>
                        </div>
                        <div class="policy-note">
                            Hint-assisted and solution-viewed activity is recorded separately. Watching or reading a solution never counts as independently solving.
                        </div>
                        <div id="evidence-assisted-body"></div>
                    </div>

                    <div class="evidence-card self-reported" id="evidence-card-self-reported" data-evidence-category="self_reported_task_completion">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2">
                            <strong class="cnm-fs-base">Self-Reported Task Completion</strong>
                            <span class="badge badge-blue">Self-Reported</span>
                        </div>
                        <div class="policy-note">
                            Canonical planner study blocks marked complete against &ldquo;Done means...&rdquo; conditions. Separate from assessed scores.
                        </div>
                        <div id="evidence-self-reported-body"></div>
                    </div>
                </div>
            </div>

            <!-- 3. Connected Contextual Lesson Doubts -->
            <div class="panel-card" id="mentor-contextual-doubts-panel">
                <div class="panel-head">
                    <div>
                        <span class="mentor-eyebrow">3. CONTEXTUAL LESSON DOUBTS</span>
                        <h3 class="panel-title cnm-u-mt-1">Chapter Workspace &amp; Doubt Triage Threads</h3>
                    </div>
                    <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="btn" id="detail-doubt-desk-link">
                        Resolve in Doubt Triage &rarr;
                    </a>
                </div>
                <div id="mentor-doubts-body"></div>
            </div>

            <!-- 3B. Shared REWIRE Mental Armor Snapshots -->
            <div class="panel-card" id="mentor-rewire-shares-panel">
                <div class="panel-head">
                    <div>
                        <span class="mentor-eyebrow">REWIRE MENTAL ARMOR</span>
                        <h3 class="panel-title cnm-u-mt-1">Shared Study Contracts &amp; Circle of Control</h3>
                    </div>
                    <span class="badge badge-muted" id="mentor-rewire-badge">Loading...</span>
                </div>
                <div id="mentor-rewire-shares-body">
                    <div class="cnm-fs-md cnm-text-muted cnm-py-3">
                        No REWIRE mental armor snapshots shared by this student yet.
                    </div>
                </div>
            </div>

            <!-- 4. Mentor Feedback & Concrete Suggested Next Action -->
            <div class="panel-card" id="mentor-feedback-panel">
                <div class="panel-head">
                    <div>
                        <span class="mentor-eyebrow">4. MENTOR FEEDBACK &amp; SUGGESTED NEXT ACTION</span>
                        <h3 class="panel-title cnm-u-mt-1">Respond to Shared Weekly Review</h3>
                    </div>
                </div>

                <div id="mentor-existing-feedback-list" class="cnm-u-mb-4"></div>

                <div id="mentor-feedback-oversight-gate" class="cnm-mentor-oversight-note cnm-u-hidden"></div>

                <div id="mentor-feedback-unshared-gate" class="cnm-u-hidden cnm-bg-subtle cnm-border-dashed cnm-radius-ctrl cnm-p-4 cnm-text-muted cnm-fs-md">
                    Feedback submission opens once this student deliberately shares a weekly review snapshot for the selected week.
                </div>

                <form id="mentor-feedback-form" onsubmit="return false;" class="cnm-u-hidden">
                    <input type="hidden" id="mentor-fb-share-id" value="">

                    <div class="cnm-mb-3">
                        <label class="field-label" for="mentor-fb-text">Written Strategy Feedback for Student</label>
                        <textarea id="mentor-fb-text" class="field-textarea" rows="3" placeholder="Acknowledge what worked, address their obstacle or question, and explain why the suggested next action below is the priority."></textarea>
                    </div>

                    <div class="cnm-mb-3">
                        <label class="field-label" for="mentor-fb-clarification">Clarification Question for Student (Optional)</label>
                        <input type="text" id="mentor-fb-clarification" class="field-input" placeholder="e.g. Did the Rotational Dynamics errors happen under timed pressure or untimed practice?">
                    </div>

                    <div class="cnm-bg-subtle cnm-border cnm-radius-md cnm-p-3 cnm-mb-3">
                        <div class="mentor-eyebrow cnm-mb-2">CONCRETE SUGGESTED NEXT ACTION (STUDENT CAN ADD TO PLANNER)</div>

                        <div class="cnm-u-mb-3">
                            <label class="field-label" for="mentor-action-title">Action Title</label>
                            <input type="text" id="mentor-action-title" class="field-input" placeholder="e.g. Solve 6 rotational dynamics torque problems independently">
                        </div>

                        <div class="form-grid cnm-u-mb-3">
                            <div>
                                <label class="field-label" for="mentor-action-subject">Subject</label>
                                <select id="mentor-action-subject" class="field-select">
                                    <option value="Physics">Physics</option>
                                    <option value="Chemistry">Chemistry</option>
                                    <option value="Mathematics">Mathematics</option>
                                    <option value="Biology">Biology</option>
                                    <option value="General">General / Strategy</option>
                                </select>
                            </div>
                            <div>
                                <label class="field-label" for="mentor-action-type">Task Type</label>
                                <select id="mentor-action-type" class="field-select">
                                    <option value="Practice">Practice</option>
                                    <option value="Revision">Revision</option>
                                    <option value="Theory">Theory</option>
                                    <option value="Strategy">Strategy</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-grid cnm-u-mb-3">
                            <div>
                                <label class="field-label" for="mentor-action-duration">Estimated Duration (Minutes)</label>
                                <input type="number" id="mentor-action-duration" class="field-input" value="35" min="5" max="240" step="5">
                            </div>
                            <div>
                                <label class="field-label" for="mentor-action-date">Suggested Target Date</label>
                                <input type="date" id="mentor-action-date" class="field-input" value="<?php echo esc_attr($todayStr); ?>">
                            </div>
                        </div>

                        <div>
                            <label class="field-label" for="mentor-action-criterion">Done means... (Explicit Completion Condition)</label>
                            <textarea id="mentor-action-criterion" class="field-textarea" rows="2" placeholder="e.g. Attempt all 6 questions before revealing any hints and capture any mistake to Revision Queue"></textarea>
                        </div>
                    </div>

                    <div id="mentor-fb-error" class="status-banner" role="alert"></div>

                    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                        <button type="button" class="btn btn-danger-outline cnm-u-hidden" id="btn-discard-pending-feedback">
                            Discard Pending Retry
                        </button>
                        <button type="button" class="btn btn-gold" id="btn-submit-mentor-feedback">
                            Send Feedback &amp; Suggested Action
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>
