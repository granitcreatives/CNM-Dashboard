<?php
/**
 * Student Revision Scheduler, Active-Recall Flashcards, Notes Vault & Learning Ledger
 * Loaded at /dashboard/revision and /dashboard/flashcards (and standalone fallback).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/learning-ledger.js', 'cnm-learning-ledger', [], true);
    cnm_enqueue_print_script('js/cnm-offline-pwa.js', 'cnm-offline-pwa', [], true);
}

$student       = is_array($student ?? null) ? $student : [];
$stats         = is_array($stats ?? null) ? $stats : [];
$deck          = is_array($deck ?? null) ? $deck : [];
$notes         = is_array($notes ?? null) ? $notes : [];
$loopTelemetry = is_array($loop_telemetry ?? null) ? $loop_telemetry : [];
$offlinePacks  = is_array($offline_packs ?? null) ? $offline_packs : [];

$dueCards      = is_array($deck['due_cards'] ?? null) ? $deck['due_cards'] : [];
$upcomingCards = is_array($deck['upcoming'] ?? null) ? $deck['upcoming'] : [];
$futureCards   = is_array($deck['future'] ?? null) ? $deck['future'] : [];
$deckCounts    = is_array($deck['counts'] ?? null) ? $deck['counts'] : [];

$overviewUrl = (string) ($overviewUrl ?? home_url('/dashboard'));
$restNonce   = (string) ($restNonce ?? wp_create_nonce('wp_rest'));
$restBase    = (string) ($restBase ?? rest_url('cnm-dashboard/v1/learning'));
$journeyBase = rest_url('cnm-dashboard/v1/journey');
$isObserver  = !empty($isObserver);

$dueNowCount   = (int) ($stats['due_cards'] ?? ($deckCounts['due_now'] ?? count($dueCards)));
$totalCards    = (int) ($stats['total_cards'] ?? ($deckCounts['total_active'] ?? 0));
$masteredCards = (int) ($stats['mastered_cards'] ?? ($deckCounts['mastered'] ?? 0));
$notesCount    = (int) ($stats['notes_count'] ?? count($notes));
$studyHours    = (string) ($stats['study_hours'] ?? '0h');
?>
<div class="cnm-learning-page"
     id="cnmLearningWorkspace"
     data-rest-base="<?php echo esc_url($restBase); ?>"
     data-journey-base="<?php echo esc_url($journeyBase); ?>"
     data-rest-nonce="<?php echo esc_attr($restNonce); ?>"
     data-observer="<?php echo $isObserver ? '1' : '0'; ?>">

    <header class="cnm-learning-header">
        <div>
            <h1 class="cnm-learning-header__title">Revision Scheduler &amp; Active-Recall Flashcards</h1>
            <p class="cnm-learning-header__sub">
                SM-2 / FSRS spaced repetition queue, mistake flashcards, and study notes vault for
                <?php echo esc_html((string) ($student['display_name'] ?? 'Student')); ?>.
            </p>
        </div>
        <div class="cnm-learning-actions">
            <a href="<?php echo esc_url($overviewUrl); ?>" class="cnm-learning-btn cnm-learning-btn--ghost">Back to Workspace</a>
            <?php if (!$isObserver) : ?>
                <button type="button" class="cnm-learning-btn" data-open-modal="note">New Study Note</button>
                <button type="button" class="cnm-learning-btn cnm-learning-btn--primary" data-open-modal="flashcard">New Flashcard</button>
            <?php endif; ?>
        </div>
    </header>

    <!-- Honest Telemetry KPIs (real DB counts, 0 when unused) -->
    <section class="cnm-learning-kpi-grid" aria-label="Revision Metrics">
        <div class="cnm-learning-kpi">
            <span class="cnm-learning-kpi__label">Due for Recall</span>
            <strong class="cnm-learning-kpi__value" id="cnmDueCardsCount"><?php echo esc_html((string) $dueNowCount); ?></strong>
            <span class="cnm-learning-kpi__meta">Overdue + Due Today</span>
        </div>
        <div class="cnm-learning-kpi">
            <span class="cnm-learning-kpi__label">Active Deck</span>
            <strong class="cnm-learning-kpi__value"><?php echo esc_html((string) $totalCards); ?></strong>
            <span class="cnm-learning-kpi__meta"><?php echo esc_html((string) $masteredCards); ?> mastered (3+ streak)</span>
        </div>
        <div class="cnm-learning-kpi">
            <span class="cnm-learning-kpi__label">Study Notes</span>
            <strong class="cnm-learning-kpi__value"><?php echo esc_html((string) $notesCount); ?></strong>
            <span class="cnm-learning-kpi__meta">Formula sheets &amp; summaries</span>
        </div>
        <div class="cnm-learning-kpi">
            <span class="cnm-learning-kpi__label">Watched Time</span>
            <strong class="cnm-learning-kpi__value"><?php echo esc_html($studyHours); ?></strong>
            <span class="cnm-learning-kpi__meta"><?php echo esc_html((string) ((int) ($loopTelemetry['reviews_completed'] ?? 0))); ?> recalls completed</span>
        </div>
    </section>

    <!-- Connected Learning Loop Ribbon -->
    <section class="cnm-loop-ribbon" aria-label="Connected Learning Loop">
        <div class="cnm-loop-step">
            <span class="cnm-loop-step__stage">1. Lecture</span>
            <strong class="cnm-loop-step__count"><?php echo esc_html((string) ((int) ($loopTelemetry['lessons_completed'] ?? 0))); ?> completed</strong>
            <a class="cnm-loop-step__hint" href="<?php echo esc_url(home_url('/dashboard/courses')); ?>">Open Lessons</a>
        </div>
        <div class="cnm-loop-step">
            <span class="cnm-loop-step__stage">2. Checkpoint &amp; DPP</span>
            <strong class="cnm-loop-step__count"><?php echo esc_html((string) ((int) ($loopTelemetry['checkpoint_attempts'] ?? 0))); ?> submitted</strong>
            <a class="cnm-loop-step__hint" href="<?php echo esc_url(home_url('/dashboard/reinforce/drills')); ?>">Practice Drills</a>
        </div>
        <div class="cnm-loop-step">
            <span class="cnm-loop-step__stage">3. Mistakes Queued</span>
            <strong class="cnm-loop-step__count"><?php echo esc_html((string) ((int) ($deckCounts['mistake_flashcards'] ?? 0))); ?> mistake cards</strong>
            <span class="cnm-loop-step__hint">Auto-synced to recall</span>
        </div>
        <div class="cnm-loop-step">
            <span class="cnm-loop-step__stage">4. SM-2 / FSRS Recall</span>
            <strong class="cnm-loop-step__count"><?php echo esc_html((string) ((int) ($loopTelemetry['reviews_completed'] ?? 0))); ?> graded</strong>
            <span class="cnm-loop-step__hint">Adaptive intervals</span>
        </div>
    </section>

    <nav class="cnm-learning-tabs" role="tablist" aria-label="Learning Workspace Views">
        <button type="button" class="cnm-learning-tab is-active" id="tab-revisions" data-tab="revisions" role="tab" aria-selected="true">
            Active-Recall Flashcards &amp; Queue (<?php echo esc_html((string) $dueNowCount); ?>)
        </button>
        <button type="button" class="cnm-learning-tab" id="tab-notes" data-tab="notes" role="tab" aria-selected="false">
            Notes Vault (<?php echo esc_html((string) $notesCount); ?>)
        </button>
        <button type="button" class="cnm-learning-tab" id="tab-offline" data-tab="offline" role="tab" aria-selected="false">
            Offline Study Packs (<?php echo esc_html((string) count($offlinePacks)); ?>)
        </button>
        <button type="button" class="cnm-learning-tab" id="tab-timeline" data-tab="timeline" role="tab" aria-selected="false">
            Activity Timeline
        </button>
    </nav>

    <!-- Tab 1: Active-Recall Flashcards + Revision Schedule -->
    <section class="cnm-learning-panel" id="panel-revisions" data-panel="revisions">
        <div class="cnm-learning-card">
            <div class="cnm-learning-card__head">
                <h2 class="cnm-learning-card__title">Active-Recall Flashcard Deck</h2>
                <?php if (!$isObserver) : ?>
                    <button type="button" class="cnm-learning-btn" data-open-modal="flashcard">Add Flashcard</button>
                <?php endif; ?>
            </div>

            <div class="cnm-flashcard-stage">
                <div>
                    <div id="cnmFlashcardEmpty" class="cnm-learning-empty <?php echo !empty($dueCards) ? 'is-hidden' : ''; ?>">
                        <p><strong>No flashcards due right now.</strong></p>
                        <p>Create a custom active-recall card or complete a lesson checkpoint/DPP — missed questions are automatically queued here.</p>
                    </div>

                    <div id="cnmFlashcardActiveWrap" class="cnm-flashcard-box <?php echo empty($dueCards) ? 'is-hidden' : ''; ?>">
                        <div class="cnm-flashcard-meta">
                            <div>
                                <span class="cnm-flashcard-badge" id="cnmFlashcardSubject">Subject</span>
                                <span class="cnm-flashcard-badge" id="cnmFlashcardType">Active Recall</span>
                            </div>
                            <span id="cnmFlashcardSrsMeta">EF 2.50 | Stability 1.0d</span>
                        </div>

                        <div>
                            <div class="cnm-learning-kpi__meta" id="cnmFlashcardTitle" data-no-i18n="1"></div>
                            <div class="cnm-flashcard-prompt" id="cnmFlashcardPrompt" data-no-i18n="1"></div>
                        </div>

                        <div class="cnm-flashcard-answer is-hidden" id="cnmFlashcardAnswer" data-no-i18n="1"></div>

                        <div class="cnm-learning-actions">
                            <button type="button" class="cnm-learning-btn cnm-learning-btn--primary" id="cnmFlashcardFlipBtn">Reveal Answer</button>
                        </div>

                        <div class="cnm-flashcard-ratings" id="cnmFlashcardRatings">
                            <button type="button" class="cnm-rate-btn cnm-rate-btn--again" data-rating="again">Again (1d)</button>
                            <button type="button" class="cnm-rate-btn cnm-rate-btn--hard" data-rating="hard">Hard</button>
                            <button type="button" class="cnm-rate-btn cnm-rate-btn--good" data-rating="good">Good</button>
                            <button type="button" class="cnm-rate-btn cnm-rate-btn--easy" data-rating="easy">Easy</button>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 class="cnm-learning-card__title">Upcoming Revision Schedule</h3>
                    <?php
                    $schedulePreview = array_slice(array_merge($dueCards, $upcomingCards, $futureCards), 0, 8);
                    ?>
                    <?php if (empty($schedulePreview)) : ?>
                        <div class="cnm-learning-empty">
                            <p>Your spaced-repetition calendar is empty. Queue a concept or missed question to start SM-2/FSRS scheduling.</p>
                        </div>
                    <?php else : ?>
                        <div class="cnm-learning-list">
                            <?php foreach ($schedulePreview as $item) : ?>
                                <div class="cnm-learning-row">
                                    <div>
                                        <strong data-no-i18n="1"><?php echo esc_html((string) ($item['concept_title'] ?? 'Concept')); ?></strong>
                                        <div class="cnm-learning-kpi__meta">
                                            <?php echo esc_html((string) ($item['subject'] ?? 'General')); ?>
                                            &middot;
                                            <?php echo esc_html((string) ($item['relative_due_label'] ?? ($item['next_review_date'] ?? ''))); ?>
                                        </div>
                                    </div>
                                    <span class="cnm-flashcard-badge <?php echo (($item['card_type'] ?? '') === 'mistake_flashcard') ? 'cnm-flashcard-badge--mistake' : ''; ?>">
                                        <?php echo esc_html((string) ($item['next_review_date'] ?? '')); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Tab 2: Study Notes Vault -->
    <section class="cnm-learning-panel is-hidden" id="panel-notes" data-panel="notes">
        <div class="cnm-learning-card">
            <div class="cnm-learning-card__head">
                <h2 class="cnm-learning-card__title">Study Notes &amp; Formula Vault</h2>
                <?php if (!$isObserver) : ?>
                    <button type="button" class="cnm-learning-btn cnm-learning-btn--primary" data-open-modal="note">New Study Note</button>
                <?php endif; ?>
            </div>

            <div class="cnm-learning-form-grid">
                <input type="search" id="cnmNotesSearchInput" class="cnm-learning-input" placeholder="Search notes by topic, formula, or tag..." aria-label="Search study notes" />
                <select id="cnmNotesSubjectFilter" class="cnm-learning-select" aria-label="Filter notes by subject">
                    <option value="all">All Subjects</option>
                    <option value="Physics">Physics</option>
                    <option value="Chemistry">Chemistry</option>
                    <option value="Mathematics">Mathematics</option>
                    <option value="Biology">Biology</option>
                    <option value="General">General</option>
                </select>
            </div>

            <div class="cnm-notes-grid" id="cnmNotesVaultGrid">
                <?php if (empty($notes)) : ?>
                    <div class="cnm-learning-empty">
                        <p>No study notes saved yet. Capture a formula sheet or chapter brain dump to build your vault.</p>
                    </div>
                <?php else : ?>
                    <?php foreach ($notes as $note) : ?>
                        <article class="cnm-note-card <?php echo !empty($note['is_pinned']) ? 'is-pinned' : ''; ?>" data-note-uid="<?php echo esc_attr((string) ($note['note_uid'] ?? '')); ?>">
                            <div>
                                <div class="cnm-flashcard-meta">
                                    <span><?php echo esc_html((string) ($note['subject'] ?? 'General')); ?></span>
                                    <span><?php echo !empty($note['is_pinned']) ? 'Pinned' : 'Saved'; ?></span>
                                </div>
                                <h4 class="cnm-learning-card__title" data-no-i18n="1"><?php echo esc_html((string) ($note['topic'] ?? '')); ?></h4>
                                <p class="cnm-note-card__body" data-no-i18n="1"><?php echo esc_html((string) ($note['content'] ?? '')); ?></p>
                            </div>
                            <?php if (!$isObserver) : ?>
                                <div class="cnm-learning-actions">
                                    <button type="button" class="cnm-learning-btn cnm-learning-btn--ghost" data-note-pin="<?php echo esc_attr((string) ($note['note_uid'] ?? '')); ?>">
                                        <?php echo !empty($note['is_pinned']) ? 'Unpin' : 'Pin'; ?>
                                    </button>
                                    <button type="button" class="cnm-learning-btn cnm-learning-btn--danger" data-note-delete="<?php echo esc_attr((string) ($note['note_uid'] ?? '')); ?>">Delete</button>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Tab 3: Offline Study Packs -->
    <section class="cnm-learning-panel is-hidden" id="panel-offline" data-panel="offline">
        <div class="cnm-learning-card">
            <div class="cnm-learning-card__head">
                <h2 class="cnm-learning-card__title">Offline Notes &amp; DPP Packs</h2>
                <span class="cnm-learning-kpi__meta">Saved locally inside browser Cache Storage for offline study</span>
            </div>

            <?php if (empty($offlinePacks)) : ?>
                <div class="cnm-learning-empty">
                    <p>No chapter study packs are unlocked yet. Enroll in a course or open a free preview lesson to download its offline pack.</p>
                </div>
            <?php else : ?>
                <div class="cnm-learning-list">
                    <?php foreach ($offlinePacks as $pack) : ?>
                        <?php
                        $packUrlsJson = wp_json_encode((array) ($pack['urls'] ?? []));
                        ?>
                        <div class="cnm-offline-pack-bar"
                             data-cnm-offline-pack="<?php echo esc_attr((string) ($pack['pack_id'] ?? '')); ?>"
                             data-cnm-pack-urls="<?php echo esc_attr($packUrlsJson ?: '[]'); ?>">
                            <div>
                                <strong data-no-i18n="1"><?php echo esc_html((string) ($pack['title'] ?? '')); ?></strong>
                                <div class="cnm-learning-kpi__meta">
                                    <?php echo esc_html((string) ($pack['course_title'] ?? '')); ?>
                                    &middot;
                                    <?php echo esc_html((string) ($pack['subject'] ?? 'General')); ?>
                                </div>
                            </div>
                            <div class="cnm-learning-actions">
                                <span class="cnm-offline-badge" data-cnm-pack-badge>Online only</span>
                                <a class="cnm-learning-btn cnm-learning-btn--ghost" href="<?php echo esc_url((string) ($pack['pdf_url'] ?? '#')); ?>" target="_blank" rel="noopener">Open PDF</a>
                                <button type="button" class="cnm-learning-btn cnm-learning-btn--primary" data-cnm-pack-save>Save Offline</button>
                                <button type="button" class="cnm-learning-btn cnm-learning-btn--danger is-hidden" data-cnm-pack-delete>Remove Offline</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Tab 4: Timeline (preserves #timeline-filter-subject, #timeline-filter-date, #timeline-items-container) -->
    <section class="cnm-learning-panel is-hidden" id="panel-timeline" data-panel="timeline">
        <div class="cnm-learning-card">
            <div class="cnm-learning-card__head">
                <h2 class="cnm-learning-card__title">Study Activity Timeline</h2>
                <div class="cnm-learning-actions">
                    <select id="timeline-filter-subject" class="cnm-learning-select" aria-label="Filter activity category">
                        <option value="all">All Categories</option>
                        <option value="academic">Academic</option>
                        <option value="routine">Routine</option>
                        <option value="reflection">Reflection</option>
                    </select>
                    <select id="timeline-filter-date" class="cnm-learning-select" aria-label="Filter activity date range">
                        <option value="7d">Last 7 Days</option>
                        <option value="30d">Last 30 Days</option>
                        <option value="all">All Time</option>
                    </select>
                </div>
            </div>
            <div id="timeline-items-container" class="cnm-learning-list">
                <div class="cnm-learning-empty"><p>Select this tab to load recent study events.</p></div>
            </div>
        </div>
    </section>

    <!-- Modal: New Flashcard -->
    <div id="cnmCreateFlashcardModal" class="cnm-learning-modal is-hidden" role="dialog" aria-modal="true" aria-labelledby="cnmFlashcardModalTitle">
        <form id="cnmCreateFlashcardForm" class="cnm-learning-modal__dialog">
            <div class="cnm-learning-card__head">
                <h3 class="cnm-learning-card__title" id="cnmFlashcardModalTitle">Create Active-Recall Flashcard</h3>
                <button type="button" class="cnm-learning-btn cnm-learning-btn--ghost" data-close-modal>Close</button>
            </div>
            <input type="text" name="concept_title" class="cnm-learning-input" placeholder="Concept title (e.g., Gauss's Law Flux)" required />
            <select name="subject" class="cnm-learning-select">
                <option value="Physics">Physics</option>
                <option value="Chemistry">Chemistry</option>
                <option value="Mathematics">Mathematics</option>
                <option value="Biology">Biology</option>
                <option value="General">General</option>
            </select>
            <textarea name="recall_prompt" class="cnm-learning-textarea" placeholder="Front prompt / question to recall..." required></textarea>
            <textarea name="short_note" class="cnm-learning-textarea" placeholder="Back answer / key derivation or trap to remember..." required></textarea>
            <div class="cnm-learning-actions">
                <button type="button" class="cnm-learning-btn cnm-learning-btn--ghost" data-close-modal>Cancel</button>
                <button type="submit" class="cnm-learning-btn cnm-learning-btn--primary">Save Flashcard</button>
            </div>
        </form>
    </div>

    <!-- Modal: New Study Note -->
    <div id="cnmCreateNoteModal" class="cnm-learning-modal is-hidden" role="dialog" aria-modal="true" aria-labelledby="cnmNoteModalTitle">
        <form id="cnmCreateNoteForm" class="cnm-learning-modal__dialog">
            <div class="cnm-learning-card__head">
                <h3 class="cnm-learning-card__title" id="cnmNoteModalTitle">Save Study Note / Brain Dump</h3>
                <button type="button" class="cnm-learning-btn cnm-learning-btn--ghost" data-close-modal>Close</button>
            </div>
            <input type="text" name="topic" class="cnm-learning-input" placeholder="Topic / Chapter Name" required />
            <select name="subject" class="cnm-learning-select">
                <option value="Physics">Physics</option>
                <option value="Chemistry">Chemistry</option>
                <option value="Mathematics">Mathematics</option>
                <option value="Biology">Biology</option>
                <option value="General">General</option>
            </select>
            <input type="text" name="tags" class="cnm-learning-input" placeholder="Tags (comma separated, e.g., formula, electrostatics)" />
            <textarea name="content" class="cnm-learning-textarea" placeholder="Write key formulas, edge cases, or mistakes to avoid..." required></textarea>
            <label><input type="checkbox" name="is_pinned" value="1" /> Pin to top of Notes Vault</label>
            <div class="cnm-learning-actions">
                <button type="button" class="cnm-learning-btn cnm-learning-btn--ghost" data-close-modal>Cancel</button>
                <button type="submit" class="cnm-learning-btn cnm-learning-btn--primary">Save Note</button>
            </div>
        </form>
    </div>

    <script type="application/json" id="cnmFlashcardDeckSeed"><?php echo wp_json_encode($dueCards); ?></script>
</div>
