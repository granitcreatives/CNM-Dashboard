<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Executive 4-Card Curriculum Health Strip -->
    <section class="cnm-adm-health-grid" aria-label="Curriculum Health Summary">
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Real Courses &amp; Chapters</span>
            <div class="cnm-adm-health-val is-gold" id="cnm-kpi-courses-val"><?php echo (int) $stats['real_courses_count']; ?> <span class="cnm-adm-health-val-unit">courses</span></div>
            <div class="cnm-adm-health-sub cnm-adm-tabular" id="cnm-kpi-courses-sub">
                <?php echo (int) $stats['real_published_courses']; ?> published &middot; <?php echo (int) $stats['real_draft_courses']; ?> draft &middot; <?php echo (int) $stats['real_chapters_count']; ?> chapters
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Published Lectures</span>
            <div class="cnm-adm-health-val is-emerald" id="cnm-kpi-lessons-val"><?php echo (int) $stats['real_lessons_published']; ?> <span class="cnm-adm-health-val-unit">/ <?php echo (int) $stats['real_lessons_total']; ?></span></div>
            <div class="cnm-adm-health-sub cnm-adm-tabular" id="cnm-kpi-lessons-sub">
                <?php
                $withVideo = max(0, (int) $stats['real_lessons_total'] - (int) $stats['real_video_pending']);
                echo esc_html((int) $stats['real_lessons_published'] . ' live for students Â· ' . $withVideo . ' with lecture media');
                ?>
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Subject Balance (P &middot; C &middot; M &middot; B)</span>
            <div class="cnm-adm-subject-pills-mini">
                <span class="cnm-adm-subj-chip is-phy">P <?php echo (int) ($subjCounts['Physics'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip is-chem">C <?php echo (int) ($subjCounts['Chemistry'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip is-math">M <?php echo (int) ($subjCounts['Mathematics'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip is-bio">B <?php echo (int) ($subjCounts['Biology'] ?? 0); ?></span>
            </div>
            <div class="cnm-adm-health-sub cnm-adm-tabular">
                <?php
                $unmappedCourseCount = (int) ($subjCounts['Unmapped'] ?? 0);
                $fixCourseCount = (int) $stats['fixture_courses_count'];
                echo esc_html($unmappedCourseCount . ' course' . ($unmappedCourseCount === 1 ? '' : 's') . ' unmapped Â· ' . $fixCourseCount . ' hidden test fixture' . ($fixCourseCount === 1 ? '' : 's'));
                ?>
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Attention Queue</span>
            <div class="cnm-adm-attn-chips">
                <?php
                $liveDeg = (int) ($stats['real_live_degraded_courses'] ?? 0);
                $vidPend = (int) $stats['real_video_pending'];
                $mapPend = (int) $stats['real_mapping_pending'];
                $unsecPend = (int) $stats['real_unsectioned_lessons'];
                ?>
                <button type="button" id="cnm-attn-chip-live-degraded" class="cnm-adm-attn-chip <?php echo $liveDeg > 0 ? 'is-danger' : 'is-clear'; ?>" data-attn-filter="live_degraded">
                    <?php echo $liveDeg === 0 ? 'âœ“ ' : ''; ?>Live w/ Gaps: <?php echo (int) $liveDeg; ?>
                </button>
                <button type="button" id="cnm-attn-chip-video" class="cnm-adm-attn-chip <?php echo $vidPend > 0 ? 'is-danger' : 'is-clear'; ?>" data-attn-filter="video_pending">
                    <?php echo $vidPend === 0 ? 'âœ“ ' : ''; ?>Video Pending: <?php echo (int) $vidPend; ?>
                </button>
                <button type="button" id="cnm-attn-chip-mapping" class="cnm-adm-attn-chip <?php echo $mapPend > 0 ? '' : 'is-clear'; ?>" data-attn-filter="mapping_pending">
                    <?php echo $mapPend === 0 ? 'âœ“ ' : ''; ?>Subtopic Pending: <?php echo (int) $mapPend; ?>
                </button>
                <button type="button" id="cnm-attn-chip-unsectioned" class="cnm-adm-attn-chip <?php echo $unsecPend > 0 ? '' : 'is-clear'; ?>" data-attn-filter="unsectioned">
                    <?php echo $unsecPend === 0 ? 'âœ“ ' : ''; ?>Unsectioned: <?php echo (int) $unsecPend; ?>
                </button>
            </div>
            <div class="cnm-adm-health-sub">Click any chip to isolate courses needing action.</div>
        </div>
    </section>

