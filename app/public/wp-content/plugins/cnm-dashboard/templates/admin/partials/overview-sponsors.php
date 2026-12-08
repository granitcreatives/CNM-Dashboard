<?php
/**
 * Admin Overview Partial: Sponsor & Parent Linkages Pane (#cnm-tab-pane-sponsors)
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="cnm-tab-pane-sponsors" role="tabpanel" aria-labelledby="cnm-tab-btn-sponsors" hidden>
    <div class="cnm-sponsor-toolbar">
        <div class="cnm-sponsor-toolbar-left">
            <label for="cnm-sponsor-search" class="screen-reader-text">Search sponsor links</label>
            <input
                type="search"
                id="cnm-sponsor-search"
                class="cnm-adm-ov-input"
                placeholder="Search parent, student, email, or relationship..."
                oninput="filterSponsorMappings()"
            >
            <?php if ($fixtureMappings > 0): ?>
                <button
                    type="button"
                    id="cnm-sponsor-fixture-toggle"
                    class="cnm-adm-ov-toggle-pill cnm-adm-tabular <?php echo $sponsorShowFixturesInitial ? 'is-active' : ''; ?>"
                    aria-pressed="<?php echo $sponsorShowFixturesInitial ? 'true' : 'false'; ?>"
                    onclick="toggleSponsorFixtures(this)"
                >
                    Show Fixtures (<?php echo (int) $fixtureMappings; ?>)
                </button>
            <?php endif; ?>
        </div>
        <div id="cnm-sponsor-count-live" class="cnm-adm-tabular" aria-live="polite">
            <?php
            $initialVisibleSponsors = $sponsorShowFixturesInitial ? $totalMappings : $realMappings;
            echo 'Showing ' . (int) $initialVisibleSponsors . ' of ' . (int) $totalMappings . ' parent-student ' . ($totalMappings === 1 ? 'link' : 'links');
            ?>
        </div>
    </div>

    <?php if ($sponsorAutoFixturePreview): ?>
        <div id="cnm-sponsor-fallback-note">
            0 verified real links yet &mdash; previewing <?php echo (int) $fixtureMappings; ?> isolated fixture <?php echo $fixtureMappings === 1 ? 'link' : 'links'; ?>.
        </div>
    <?php endif; ?>

    <div id="cnm-sponsor-list">
        <?php if (empty($mappings)): ?>
            <div class="cnm-adm-ov-alert is-info" id="cnm-sponsor-empty-static">
                <span>No active parent-student linkages found.</span>
            </div>
        <?php else: ?>
            <div class="cnm-os-table-wrap">
                <table class="cnm-os-table">
                    <thead>
                        <tr>
                            <th scope="col">Parent Sponsor</th>
                            <th scope="col">Relationship</th>
                            <th scope="col">Linked Student</th>
                            <th scope="col">Linked Date</th>
                            <th scope="col" class="is-right">Privacy Scope</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mappings as $map): ?>
                            <?php
                            $mapParentId = isset($map->parent_id) ? (int) $map->parent_id : 0;
                            $mapParentName = isset($map->parent_name) ? (string) $map->parent_name : 'Parent';
                            $mapParentEmail = isset($map->parent_email) ? (string) $map->parent_email : '';
                            $mapStudentName = isset($map->student_name) ? (string) $map->student_name : 'Student';
                            $mapStudentEmail = isset($map->student_email) ? (string) $map->student_email : '';
                            $mapStudentId = isset($map->student_id) ? (int) $map->student_id : 0;
                            $mapRel = !empty($map->relationship_label)
                                ? (string) $map->relationship_label
                                : ucfirst((string) ($map->relationship_type ?? 'Parent'));
                            $mapIsFixture = !empty($map->is_fixture);
                            $rawCreated = !empty($map->created_at) ? strtotime((string) $map->created_at) : false;
                            $linkedDateLabel = $rawCreated ? wp_date('M j, Y', $rawCreated) : 'Recorded';
                            $searchHaystack = strtolower(
                                $mapParentName . ' ' . $mapParentEmail . ' ' . $mapStudentName . ' ' . $mapStudentEmail . ' ' . $mapRel . ' #' . $mapStudentId
                            );
                            ?>
                            <tr
                                class="cnm-sponsor-item"
                                data-is-fixture="<?php echo $mapIsFixture ? '1' : '0'; ?>"
                                data-search="<?php echo esc_attr($searchHaystack); ?>"
                                <?php echo ($mapIsFixture && !$sponsorShowFixturesInitial) ? 'hidden' : ''; ?>
                            >
                                <td data-label="Parent Sponsor">
                                    <div class="cnm-os-student-cell">
                                        <span class="cnm-os-avatar" data-tone="<?php echo (int) ($mapParentId % 6); ?>" aria-hidden="true">
                                            <?php echo esc_html($extractInitials($mapParentName)); ?>
                                        </span>
                                        <div class="cnm-student-identity">
                                            <div class="cnm-student-name-row">
                                                <strong class="cnm-student-name"><?php echo esc_html($mapParentName); ?></strong>
                                                <?php if ($mapIsFixture): ?>
                                                    <span class="cnm-badge is-fixture">FIXTURE</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($mapParentEmail !== ''): ?>
                                                <div class="cnm-student-meta-line"><?php echo esc_html($mapParentEmail); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Relationship">
                                    <span class="cnm-sponsor-rel-pill"><?php echo esc_html($mapRel); ?></span>
                                </td>
                                <td data-label="Linked Student">
                                    <div class="cnm-student-name-row">
                                        <strong class="cnm-student-name"><?php echo esc_html($mapStudentName); ?></strong>
                                        <?php if ($mapStudentId > 0): ?>
                                            <span class="cnm-student-id-pill cnm-adm-tabular">#<?php echo (int) $mapStudentId; ?></span>
                                            <button
                                                type="button"
                                                class="cnm-adm-btn cnm-adm-btn-ghost"
                                                onclick="window.cnmInspectOrNavigateStudent(<?php echo (int) $mapStudentId; ?>, this)"
                                            >Inspect &rsaquo;</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Linked Date" class="cnm-adm-tabular">
                                    <?php echo esc_html($linkedDateLabel); ?>
                                </td>
                                <td data-label="Privacy Scope" class="is-right">
                                    <span class="cnm-badge is-student">Read-Only Enforced</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="cnm-adm-ov-alert is-info cnm-u-mt-3" id="cnm-sponsor-empty-filtered" <?php echo $initialVisibleSponsors > 0 ? 'hidden' : ''; ?>>
                <span><?php echo $initialVisibleSponsors > 0 ? 'No sponsor links matched your search.' : '0 verified real parent links yet. Enable Show Fixtures to inspect isolated test links.'; ?></span>
            </div>
        <?php endif; ?>
    </div>
</div>
