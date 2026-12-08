<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Sticky Command Toolbar: Program Pills, Subject Stream Filter Bar, 1-Click 116-Chapter Sync, Live Search & Fixture Switch -->
    <div class="cnm-adm-toolbar" id="cnm-curriculum-toolbar">
        <div class="cnm-adm-toolbar-row">
            <div class="cnm-adm-pill-group">
                <?php
                $realTotal = (int) $stats['real_courses_count'];
                $allTotal = count($courses);
                ?>
                <button type="button" class="cnm-filter-pill active" data-filter="all" data-label="All Programs" data-real-count="<?php echo (int) $realTotal; ?>" data-all-count="<?php echo (int) $allTotal; ?>">
                    All Programs (<?php echo (int) $realTotal; ?>)
                </button>
                <?php
                $programs = [
                    'reconnect' => 'RECONNECT (Theory)',
                    'reinforce' => 'REINFORCE (Practice)',
                    'refocus'   => 'REFOCUS',
                    'rewire'    => 'REWIRE',
                    'rise'      => 'RISE',
                    'full_cnm'  => 'Full CNM',
                ];
                foreach ($programs as $code => $label):
                    $realCount = (int) ($stats['program_real_counts'][$code] ?? 0);
                    $allCount = (int) ($stats['program_all_counts'][$code] ?? 0);
                ?>
                    <button type="button" class="cnm-filter-pill<?php echo $realCount === 0 ? ' is-zero' : ''; ?>" data-filter="<?php echo esc_attr($code); ?>" data-label="<?php echo esc_attr($label); ?>" data-real-count="<?php echo (int) $realCount; ?>" data-all-count="<?php echo (int) $allCount; ?>">
                        <?php echo esc_html($label); ?> (<?php echo (int) $realCount; ?>)
                    </button>
                <?php endforeach; ?>
            </div>
            <span id="cnm-curriculum-results-count" class="cnm-adm-results-meta" aria-live="polite">
                Showing <?php echo (int) $realTotal; ?> of <?php echo (int) $realTotal; ?> courses
            </span>
        </div>

        <!-- Udemy-Style Subject Stream Quick Filter Pills & 1-Click Canonical 116-Chapter Sync -->
        <div class="cnm-adm-toolbar-row cnm-adm-subject-stream-bar" aria-label="Canonical Subject Stream Filter Bar">
            <div class="cnm-adm-pill-group cnm-subject-stream-pills">
                <button type="button" class="cnm-subject-stream-pill active" data-subject-pill="all">
                    All Streams (116 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-phy" data-subject-pill="physics">
                    Physics (26 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-chem" data-subject-pill="chemistry">
                    Chemistry (24 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-math" data-subject-pill="mathematics">
                    Mathematics (28 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-bio" data-subject-pill="biology">
                    Biology (38 Chapters)
                </button>
            </div>
            <button type="button" id="btnProvisionCanonicalChapters" class="cnm-cur-btn-primary cnm-btn-sync-canonical" title="Idempotently provision and sync all 116 canonical IIT-JEE &amp; NEET chapters across Physics, Chemistry, Mathematics, and Biology">
                Sync 116 JEE/NEET Chapters
            </button>
        </div>

        <div class="cnm-adm-toolbar-row">
            <div class="cnm-adm-search-wrap">
                <span class="cnm-adm-search-icon" aria-hidden="true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input type="search" id="cnm-curriculum-search" class="cnm-adm-search-input" placeholder="Search course, chapter, lesson, or #ID..." aria-label="Search curriculum">
            </div>
            <select id="cnm-curriculum-stream-filter" class="cnm-adm-select" aria-label="Filter by exam stream">
                <option value="all">All Streams</option>
                <option value="jee">JEE</option>
                <option value="neet">NEET</option>
                <option value="shared">JEE &amp; NEET</option>
            </select>
            <select id="cnm-curriculum-class-filter" class="cnm-adm-select" aria-label="Filter by class level">
                <option value="all">All Classes</option>
                <option value="11">Class 11</option>
                <option value="12">Class 12</option>
                <option value="both">Class 11 &amp; 12</option>
            </select>
            <select id="cnm-curriculum-subject-filter" class="cnm-adm-select" aria-label="Filter by subject">
                <option value="all">All Subjects (116 Chapters)</option>
                <option value="physics">Physics (26 Chapters)</option>
                <option value="chemistry">Chemistry (24 Chapters)</option>
                <option value="mathematics">Mathematics (28 Chapters)</option>
                <option value="biology">Biology (38 Chapters)</option>
                <option value="mapping_pending">Mapping Pending</option>
            </select>
            <select id="cnm-curriculum-readiness-filter" class="cnm-adm-select" aria-label="Filter by readiness">
                <option value="all">All Readiness</option>
                <option value="published">Published</option>
                <option value="draft">Draft</option>
                <option value="live_degraded">Published w/ Gaps</option>
                <option value="video_pending">Video Pending</option>
                <option value="mapping_pending">Subtopic / Mapping Pending</option>
                <option value="unsectioned">Unsectioned Lessons</option>
            </select>
            <label class="cnm-adm-fixture-toggle" title="Toggle internal automated test fixtures">
                <input type="checkbox" id="cnm-toggle-show-fixtures">
                <span>Show Test Fixtures (<?php echo (int) $stats['fixture_courses_count']; ?>)</span>
            </label>
            <button type="button" id="cnm-btn-expand-all" class="cnm-adm-toolbar-btn">Expand All</button>
            <button type="button" id="cnm-btn-collapse-all" class="cnm-adm-toolbar-btn">Collapse All</button>
            <button type="button" id="cnm-btn-publish-due-scheduled" class="cnm-adm-toolbar-btn" title="Publish any approved lessons whose scheduled time has passed">Publish Scheduled</button>
        </div>
    </div>

