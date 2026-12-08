/**
 * CNM Student Revision Scheduler, Active-Recall Flashcards, Notes Vault & Ledger UI
 */
(function () {
    'use strict';

    function init() {
        var root = document.getElementById('cnmLearningWorkspace');
        if (!root) {
            return;
        }

        var restBase = root.getAttribute('data-rest-base') || '/wp-json/cnm-dashboard/v1/learning';
        var journeyBase = root.getAttribute('data-journey-base') || '/wp-json/cnm-dashboard/v1/journey';
        var nonce = root.getAttribute('data-rest-nonce') || '';
        var isObserver = root.getAttribute('data-observer') === '1';

        var state = {
            dueCards: [],
            currentCardIndex: 0,
            revealed: false
        };

        try {
            var seedEl = document.getElementById('cnmFlashcardDeckSeed');
            if (seedEl && seedEl.textContent) {
                var parsed = JSON.parse(seedEl.textContent);
                if (Array.isArray(parsed)) {
                    state.dueCards = parsed;
                }
            }
        } catch (_err) {
            state.dueCards = [];
        }

        function toast(msg, type) {
            if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                window.CNMUI.toast(msg, type || 'info');
            }
        }

        function apiFetch(url, options) {
            var opts = options || {};
            opts.credentials = 'same-origin';
            opts.headers = Object.assign({
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            }, opts.headers || {});
            return fetch(url, opts).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    if (!res.ok) {
                        throw new Error((data && data.message) || 'Request failed');
                    }
                    return data;
                });
            });
        }

        // Tab Switching
        var tabs = root.querySelectorAll('.cnm-learning-tab[data-tab]');
        var panels = root.querySelectorAll('.cnm-learning-panel[data-panel]');
        function switchTab(target) {
            tabs.forEach(function (btn) {
                var active = btn.getAttribute('data-tab') === target;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panels.forEach(function (panel) {
                var active = panel.getAttribute('data-panel') === target;
                panel.classList.toggle('is-hidden', !active);
            });
            if (target === 'timeline') {
                loadTimeline();
            }
        }

        tabs.forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchTab(btn.getAttribute('data-tab'));
            });
        });

        // Flashcard Deck UI
        var cardPromptEl = document.getElementById('cnmFlashcardPrompt');
        var cardAnswerEl = document.getElementById('cnmFlashcardAnswer');
        var cardMetaSubject = document.getElementById('cnmFlashcardSubject');
        var cardMetaTitle = document.getElementById('cnmFlashcardTitle');
        var cardMetaType = document.getElementById('cnmFlashcardType');
        var cardMetaSrs = document.getElementById('cnmFlashcardSrsMeta');
        var cardFlipBtn = document.getElementById('cnmFlashcardFlipBtn');
        var cardRatingWrap = document.getElementById('cnmFlashcardRatings');
        var cardEmptyEl = document.getElementById('cnmFlashcardEmpty');
        var cardActiveWrap = document.getElementById('cnmFlashcardActiveWrap');
        var dueCountBadge = document.getElementById('cnmDueCardsCount');

        function renderActiveCard() {
            if (!cardActiveWrap || !cardEmptyEl) {
                return;
            }
            if (dueCountBadge) {
                dueCountBadge.textContent = String(state.dueCards.length);
            }
            if (state.dueCards.length === 0) {
                cardActiveWrap.classList.add('is-hidden');
                cardEmptyEl.classList.remove('is-hidden');
                return;
            }
            if (state.currentCardIndex >= state.dueCards.length) {
                state.currentCardIndex = 0;
            }
            var card = state.dueCards[state.currentCardIndex];
            cardEmptyEl.classList.add('is-hidden');
            cardActiveWrap.classList.remove('is-hidden');
            state.revealed = false;

            if (cardMetaSubject) cardMetaSubject.textContent = card.subject || 'General';
            if (cardMetaTitle) cardMetaTitle.textContent = card.concept_title || 'Concept';
            if (cardMetaType) {
                var isMistake = card.card_type === 'mistake_flashcard';
                cardMetaType.textContent = isMistake ? 'Mistake Auto-Card' : 'Active Recall Card';
                cardMetaType.classList.toggle('cnm-flashcard-badge--mistake', isMistake);
            }
            if (cardMetaSrs) {
                cardMetaSrs.textContent = 'EF ' + (card.ease_factor || 2.5) + ' | Stability ' + (card.stability_days || 1) + 'd';
            }
            if (cardPromptEl) {
                cardPromptEl.textContent = card.recall_prompt || card.concept_title || '';
            }
            if (cardAnswerEl) {
                cardAnswerEl.textContent = card.short_note || 'Review this concept from your lesson notes and verify every step.';
                cardAnswerEl.classList.add('is-hidden');
            }
            if (cardFlipBtn) {
                cardFlipBtn.textContent = 'Reveal Answer';
            }
            if (cardRatingWrap) {
                cardRatingWrap.classList.toggle('is-hidden', isObserver);
            }
        }

        if (cardFlipBtn && cardAnswerEl) {
            cardFlipBtn.addEventListener('click', function () {
                state.revealed = !state.revealed;
                cardAnswerEl.classList.toggle('is-hidden', !state.revealed);
                cardFlipBtn.textContent = state.revealed ? 'Hide Answer' : 'Reveal Answer';
            });
        }

        root.querySelectorAll('.cnm-rate-btn[data-rating]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (isObserver || state.dueCards.length === 0) {
                    return;
                }
                var card = state.dueCards[state.currentCardIndex];
                var rating = btn.getAttribute('data-rating');
                var submissionId = 'fc_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                btn.disabled = true;

                apiFetch(restBase + '/flashcards/' + encodeURIComponent(card.item_uid) + '/rate', {
                    method: 'POST',
                    body: JSON.stringify({
                        rating: rating,
                        submission_id: submissionId
                    })
                }).then(function (res) {
                    toast('Scheduled next recall in ' + (res.interval_days || 1) + ' day(s).', 'success');
                    state.dueCards.splice(state.currentCardIndex, 1);
                    renderActiveCard();
                }).catch(function (err) {
                    toast(err.message || 'Could not save rating.', 'error');
                }).finally(function () {
                    btn.disabled = false;
                });
            });
        });

        renderActiveCard();

        // Modal controls for Create Flashcard & Create Note
        var flashcardModal = document.getElementById('cnmCreateFlashcardModal');
        var noteModal = document.getElementById('cnmCreateNoteModal');

        function toggleModal(modalEl, open) {
            if (!modalEl) return;
            modalEl.classList.toggle('is-hidden', !open);
        }

        root.querySelectorAll('[data-open-modal]').forEach(function (trigger) {
            trigger.addEventListener('click', function () {
                if (isObserver) {
                    toast('Observer mode is read-only.', 'info');
                    return;
                }
                var target = trigger.getAttribute('data-open-modal');
                if (target === 'flashcard') toggleModal(flashcardModal, true);
                if (target === 'note') toggleModal(noteModal, true);
            });
        });

        root.querySelectorAll('[data-close-modal]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                toggleModal(flashcardModal, false);
                toggleModal(noteModal, false);
            });
        });

        var flashcardForm = document.getElementById('cnmCreateFlashcardForm');
        if (flashcardForm) {
            flashcardForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData(flashcardForm);
                apiFetch(restBase + '/flashcards', {
                    method: 'POST',
                    body: JSON.stringify({
                        concept_title: fd.get('concept_title'),
                        subject: fd.get('subject'),
                        recall_prompt: fd.get('recall_prompt'),
                        short_note: fd.get('short_note'),
                        card_type: fd.get('card_type') || 'flashcard'
                    })
                }).then(function (res) {
                    if (res.item) {
                        state.dueCards.unshift(res.item);
                        state.currentCardIndex = 0;
                        renderActiveCard();
                    }
                    flashcardForm.reset();
                    toggleModal(flashcardModal, false);
                    toast('Flashcard added to active-recall deck.', 'success');
                }).catch(function (err) {
                    toast(err.message || 'Failed to add flashcard.', 'error');
                });
            });
        }

        // Notes Vault
        var notesGrid = document.getElementById('cnmNotesVaultGrid');
        var noteSearchInput = document.getElementById('cnmNotesSearchInput');
        var noteSubjectFilter = document.getElementById('cnmNotesSubjectFilter');

        function escapeHtml(str) {
            var div = document.createElement('div');
            div.textContent = str == null ? '' : String(str);
            return div.innerHTML;
        }

        function refreshNotes() {
            if (!notesGrid) return;
            var q = noteSearchInput ? noteSearchInput.value.trim() : '';
            var subj = noteSubjectFilter ? noteSubjectFilter.value : 'all';
            var url = restBase + '/notes?subject=' + encodeURIComponent(subj) + '&q=' + encodeURIComponent(q);
            apiFetch(url, { method: 'GET' }).then(function (res) {
                var notes = Array.isArray(res.notes) ? res.notes : [];
                if (notes.length === 0) {
                    notesGrid.innerHTML = '<div class="cnm-learning-empty"><p>No study notes saved yet. Capture a formula sheet or chapter brain dump to build your vault.</p></div>';
                    return;
                }
                notesGrid.innerHTML = notes.map(function (note) {
                    return '<article class="cnm-note-card ' + (note.is_pinned ? 'is-pinned' : '') + '" data-note-uid="' + escapeHtml(note.note_uid) + '">' +
                        '<div>' +
                        '<div class="cnm-flashcard-meta"><span>' + escapeHtml(note.subject) + '</span><span>' + (note.is_pinned ? 'Pinned' : 'Saved') + '</span></div>' +
                        '<h4 class="cnm-learning-card__title" data-no-i18n="1">' + escapeHtml(note.topic) + '</h4>' +
                        '<p class="cnm-note-card__body" data-no-i18n="1">' + escapeHtml(note.content) + '</p>' +
                        '</div>' +
                        (isObserver ? '' :
                            '<div class="cnm-learning-actions">' +
                            '<button type="button" class="cnm-learning-btn cnm-learning-btn--ghost" data-note-pin="' + escapeHtml(note.note_uid) + '">' + (note.is_pinned ? 'Unpin' : 'Pin') + '</button>' +
                            '<button type="button" class="cnm-learning-btn cnm-learning-btn--danger" data-note-delete="' + escapeHtml(note.note_uid) + '">Delete</button>' +
                            '</div>') +
                        '</article>';
                }).join('');
            }).catch(function () {
                toast('Unable to filter notes right now.', 'error');
            });
        }

        var noteForm = document.getElementById('cnmCreateNoteForm');
        if (noteForm) {
            noteForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData(noteForm);
                apiFetch(restBase + '/notes', {
                    method: 'POST',
                    body: JSON.stringify({
                        topic: fd.get('topic'),
                        subject: fd.get('subject'),
                        tags: fd.get('tags'),
                        content: fd.get('content'),
                        is_pinned: fd.get('is_pinned') ? 1 : 0
                    })
                }).then(function () {
                    noteForm.reset();
                    toggleModal(noteModal, false);
                    toast('Study note saved.', 'success');
                    refreshNotes();
                }).catch(function (err) {
                    toast(err.message || 'Failed to save study note.', 'error');
                });
            });
        }

        if (notesGrid) {
            notesGrid.addEventListener('click', function (e) {
                var pinBtn = e.target.closest('[data-note-pin]');
                if (pinBtn) {
                    var uid = pinBtn.getAttribute('data-note-pin');
                    apiFetch(restBase + '/notes/' + encodeURIComponent(uid) + '/pin', { method: 'POST', body: '{}' })
                        .then(refreshNotes)
                        .catch(function (err) { toast(err.message || 'Could not update pin.', 'error'); });
                    return;
                }
                var delBtn = e.target.closest('[data-note-delete]');
                if (delBtn) {
                    var delUid = delBtn.getAttribute('data-note-delete');
                    apiFetch(restBase + '/notes/' + encodeURIComponent(delUid), { method: 'DELETE' })
                        .then(function () {
                            toast('Study note removed.', 'info');
                            refreshNotes();
                        })
                        .catch(function (err) { toast(err.message || 'Could not delete note.', 'error'); });
                }
            });
        }

        if (noteSearchInput) {
            noteSearchInput.addEventListener('input', refreshNotes);
        }
        if (noteSubjectFilter) {
            noteSubjectFilter.addEventListener('change', refreshNotes);
        }

        // Timeline Loader (preserves existing #timeline-items-container contract)
        function loadTimeline() {
            var container = document.getElementById('timeline-items-container');
            if (!container) return;
            var subjEl = document.getElementById('timeline-filter-subject');
            var dateEl = document.getElementById('timeline-filter-date');
            var subj = subjEl ? subjEl.value : 'all';
            var dateRange = dateEl ? dateEl.value : '7d';

            apiFetch(journeyBase + '?category=' + encodeURIComponent(subj) + '&range=' + encodeURIComponent(dateRange), {
                method: 'GET'
            }).then(function (res) {
                var items = Array.isArray(res.events) ? res.events : (Array.isArray(res.items) ? res.items : []);
                if (items.length === 0) {
                    container.innerHTML = '<div class="cnm-learning-empty"><p>No timeline events recorded for this filter yet. Complete a lecture, checkpoint, or flashcard recall to log real activity.</p></div>';
                    return;
                }
                container.innerHTML = items.map(function (ev) {
                    return '<div class="cnm-learning-row">' +
                        '<div><strong>' + escapeHtml(ev.title || ev.event_type || 'Activity') + '</strong>' +
                        '<div class="cnm-learning-kpi__meta">' + escapeHtml(ev.summary || ev.subtitle || '') + '</div></div>' +
                        '<span class="cnm-flashcard-badge">' + escapeHtml(ev.occurred_at || ev.created_at || '') + '</span>' +
                        '</div>';
                }).join('');
            }).catch(function () {
                container.innerHTML = '<div class="cnm-learning-empty"><p>Activity log is empty right now. Start a lecture or flashcard review above.</p></div>';
            });
        }

        var timelineSubj = document.getElementById('timeline-filter-subject');
        var timelineDate = document.getElementById('timeline-filter-date');
        if (timelineSubj) timelineSubj.addEventListener('change', loadTimeline);
        if (timelineDate) timelineDate.addEventListener('change', loadTimeline);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
