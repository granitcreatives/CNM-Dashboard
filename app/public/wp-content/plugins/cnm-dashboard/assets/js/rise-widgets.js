/* RISE Module Widgets JS (extracted from templates/rise/*.php) */

(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-home-root');
    if (!root) return;

    const studentId = parseInt(root.dataset.studentId || '0', 10);
    const startBtn = document.getElementById('cnmStartRehearsalBtn');
    const feedback = document.getElementById('cnmStartFeedback');
    const form = document.getElementById('cnmRehearsalSetupForm');
    const durSelect = document.getElementById('cnmRehearsalDurationSelect');
    const examSelect = document.getElementById('cnmRehearsalExamTypeSelect');

    function updateSelectedSummary() {
        const selCard = document.querySelector('.cnm-rise-template-option.selected');
        const titleEl = document.getElementById('cnmSelectedBlueprintTitle');
        const metaEl  = document.getElementById('cnmSelectedBlueprintMeta');
        if (selCard && titleEl) {
            const h = selCard.querySelector('.cnm-rise-template-heading');
            if (h) titleEl.textContent = h.textContent.trim();
        }
        if (metaEl && examSelect && durSelect) {
            const durMin = Math.round(parseInt(durSelect.value, 10) / 60);
            metaEl.textContent = examSelect.value + ' · ' + durMin + ' mins · +4 / -1 Marking';
        }
    }

    if (durSelect) durSelect.addEventListener('change', updateSelectedSummary);
    if (examSelect) examSelect.addEventListener('change', updateSelectedSummary);

    // Handle template card selection highlight + auto-sync duration & exam type
    const templateCards = document.querySelectorAll('.cnm-rise-template-option');
    function syncFromCard(card) {
        if (!card) return;
        const tExam = card.getAttribute('data-template-exam');
        const tDur  = card.getAttribute('data-template-duration');
        if (examSelect && tExam && (tExam === 'JEE' || tExam === 'NEET')) {
            examSelect.value = tExam;
        }
        if (durSelect && tDur) {
            const matchingOpt = durSelect.querySelector('option[value="' + tDur + '"]');
            if (matchingOpt) {
                durSelect.value = tDur;
            }
        }
        updateSelectedSummary();
    }

    templateCards.forEach(card => {
        card.addEventListener('click', function() {
            templateCards.forEach(c => c.classList.remove('selected'));
            this.classList.add('selected');
            syncFromCard(this);
        });
    });

    // Blueprint stream filter pills (All / NEET UG / JEE Main & Adv)
    const filterPills = document.querySelectorAll('[data-tmpl-filter]');
    filterPills.forEach(pill => {
        pill.addEventListener('click', function() {
            const filter = (this.getAttribute('data-tmpl-filter') || 'ALL').toUpperCase();
            filterPills.forEach(p => p.classList.toggle('is-selected', p === this));
            let firstVisible = null;
            templateCards.forEach(card => {
                const cExam = (card.getAttribute('data-template-exam') || '').toUpperCase();
                const show = (filter === 'ALL' || cExam === filter);
                card.style.display = show ? '' : 'none';
                if (show && !firstVisible) firstVisible = card;
            });
            const curSel = document.querySelector('.cnm-rise-template-option.selected');
            if (firstVisible && (!curSel || curSel.style.display === 'none')) {
                templateCards.forEach(c => c.classList.remove('selected'));
                firstVisible.classList.add('selected');
                const r = firstVisible.querySelector('input[type="radio"]');
                if (r) r.checked = true;
                syncFromCard(firstVisible);
            }
        });
    });

    if (startBtn && form) {
        startBtn.addEventListener('click', async function() {
            startBtn.disabled = true;
            feedback.textContent = 'Initializing server exam clock...';
            feedback.style.color = '#F2B84B';

            const selectedTemplateInput = form.querySelector('input[name="rehearsal_template"]:checked');
            const templateId = selectedTemplateInput ? selectedTemplateInput.value : '';
            const duration = parseInt(document.getElementById('cnmRehearsalDurationSelect').value, 10);
            const examType = document.getElementById('cnmRehearsalExamTypeSelect').value;

            const checklist = [];
            form.querySelectorAll('input[name="setup_checklist[]"]:checked').forEach(cb => {
                checklist.push(cb.value);
            });

            const actionId = 'act_start_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            const payload = {
                template_id: templateId,
                duration_seconds: duration,
                exam_type: examType,
                setup_checklist: checklist,
                action_id: actionId
            };

            try {
                const restUrl = (window.wpApiSettings && window.wpApiSettings.root) ?
                    window.wpApiSettings.root + 'cnm-dashboard/v1/rise/rehearsal/start' :
                    '/wp-json/cnm-dashboard/v1/rise/rehearsal/start';

                const headers = {
                    'Content-Type': 'application/json',
                    'X-Action-ID': actionId
                };
                if (window.wpApiSettings && window.wpApiSettings.nonce) {
                    headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
                }

                const res = await fetch(restUrl, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify(payload)
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Failed to start rehearsal.');
                }

                const rehearsal = data.data && data.data.rehearsal ? data.data.rehearsal : data.data;
                const uid = rehearsal.attempt_uid;
                const targetUrl = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid);

                const hasBreathing = !window.CNM_STUDENT_PREFS || !window.CNM_STUDENT_PREFS.prefs || !window.CNM_STUDENT_PREFS.prefs.tools || window.CNM_STUDENT_PREFS.prefs.tools.rise_pre_exam_breathing !== false;
                const breathPrompt = document.getElementById('cnmRisePreExamBreathPrompt');

                if (hasBreathing && breathPrompt) {
                    feedback.textContent = 'Rehearsal generated! Take a calm 60s breath or proceed immediately.';
                    feedback.style.color = '#4ECDC4';
                    breathPrompt.style.display = 'block';
                    breathPrompt.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

                    const skipBtn = document.getElementById('cnmBtnRiseSkipBreath');
                    const breathBtn = document.getElementById('cnmBtnRiseStartBreath');
                    const countdownEl = document.getElementById('cnmRiseBreathCountdown');
                    const secsEl = document.getElementById('cnmRiseBreathSecs');

                    if (skipBtn) {
                        skipBtn.onclick = function() {
                            window.location.href = targetUrl;
                        };
                    }
                    if (breathBtn) {
                        breathBtn.onclick = function() {
                            breathBtn.disabled = true;
                            if (countdownEl) countdownEl.style.display = 'block';
                            let bSec = 60;
                            const bTimer = setInterval(() => {
                                bSec--;
                                if (secsEl) secsEl.textContent = bSec + 's';
                                if (bSec <= 0) {
                                    clearInterval(bTimer);
                                    window.location.href = targetUrl;
                                }
                            }, 1000);
                        };
                    }
                } else {
                    feedback.textContent = 'Rehearsal started! Navigating to examination cockpit...';
                    feedback.style.color = '#10B981';
                    setTimeout(() => {
                        window.location.href = targetUrl;
                    }, 300);
                }
            } catch (err) {
                feedback.textContent = err.message || 'Error starting rehearsal.';
                feedback.style.color = '#F43F5E';
                startBtn.disabled = false;
            }
        });
    }

    // Live countdown timer for active rehearsal banner
    const activeTimer = document.getElementById('cnmHomeActiveTimer');
    if (activeTimer) {
        let remaining = parseInt(activeTimer.dataset.remaining || '0', 10);
        setInterval(() => {
            if (remaining > 0) {
                remaining--;
                const m = Math.floor(remaining / 60);
                const s = remaining % 60;
                activeTimer.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            } else {
                activeTimer.textContent = '00:00';
            }
        }, 1000);
    }

    // What-If Rank-Jump Simulator controller
    const simRoot = document.getElementById('cnmRiseRankSimulator');
    const slipSlider = document.getElementById('cnmSimSlipSlider');
    const skipSlider = document.getElementById('cnmSimSkipSlider');
    if (simRoot && slipSlider && skipSlider) {
        const baseScore  = parseFloat(simRoot.dataset.baseScore || '0');
        const maxScore   = Math.max(1, parseFloat(simRoot.dataset.maxScore || '300'));
        const slipPool   = parseFloat(simRoot.dataset.slipPool || '0');
        const examType   = (simRoot.dataset.examType || 'JEE').toUpperCase();
        const sampleSize = parseInt(simRoot.dataset.sampleSize || '0', 10) || 0;
        const confLabel  = simRoot.dataset.confidence || 'Low Confidence';

        const slipReadout = document.getElementById('cnmSimSlipReadout');
        const skipReadout = document.getElementById('cnmSimSkipReadout');
        const projScoreEl = document.getElementById('cnmSimProjectedScore');
        const gainBadgeEl = document.getElementById('cnmSimGainBadge');
        const barBaseEl   = document.getElementById('cnmSimBarBase');
        const barPotEl    = document.getElementById('cnmSimBarPotential');
        const basePctTxt  = document.getElementById('cnmSimBasePctText');
        const potPctTxt   = document.getElementById('cnmSimPotPctText');
        const rankShiftEl = document.getElementById('cnmSimRankShiftText');

        function estimateBracket(pct, ex) {
            const p = Math.max(0, Math.min(100, pct));
            let percentile = 50.0;
            if (p >= 85) percentile = 99.85;
            else if (p >= 70) percentile = 99.1 + ((p - 70) / 15) * 0.75;
            else if (p >= 50) percentile = 96.2 + ((p - 50) / 20) * 2.9;
            else if (p >= 33) percentile = 90.0 + ((p - 33) / 17) * 6.2;
            else percentile = Math.max(25, (p / 33) * 90.0);

            const poolSize = ex === 'NEET' ? 2200000 : 1200000;
            const estRank = Math.max(10, Math.round(((100 - percentile) / 100) * poolSize));
            let bandTxt;
            if (estRank < 1000) bandTxt = 'AIR < 1K Band';
            else if (estRank < 5000) bandTxt = 'AIR 1K–5K Band';
            else if (estRank < 15000) bandTxt = 'AIR 5K–15K Band';
            else if (estRank < 40000) bandTxt = 'AIR 15K–40K Band';
            else {
                const lowK = Math.max(40, Math.floor((estRank * 0.75) / 5000) * 5);
                const highK = Math.max(lowK + 10, Math.ceil((estRank * 1.25) / 5000) * 5);
                bandTxt = 'AIR ' + lowK + 'K–' + highK + 'K Band';
            }
            return { percentile: percentile.toFixed(1), band: bandTxt };
        }

        function recalcSim() {
            const slipPct = parseInt(slipSlider.value, 10) || 0;
            const skipQs  = parseInt(skipSlider.value, 10) || 0;
            const slipGain = Math.round((slipPool * slipPct) / 100);
            const skipGain = skipQs * 4;
            const rawGain = slipGain + skipGain;
            const simScore = Math.min(maxScore, baseScore + rawGain);
            const actualGain = Math.max(0, Math.round(simScore - baseScore));

            if (slipReadout) slipReadout.textContent = slipPct + '% (+' + slipGain + ')';
            if (skipReadout) skipReadout.textContent = skipQs + ' Qs (+' + skipGain + ')';
            if (projScoreEl) projScoreEl.textContent = Math.round(simScore) + ' / ' + Math.round(maxScore);
            if (gainBadgeEl) gainBadgeEl.textContent = '+' + actualGain + ' Marks';

            const basePct = Math.min(100, (baseScore / maxScore) * 100);
            const potPct  = Math.min(100, (simScore / maxScore) * 100);
            if (barBaseEl) barBaseEl.style.width = basePct.toFixed(1) + '%';
            if (barPotEl)  barPotEl.style.width = potPct.toFixed(1) + '%';
            if (basePctTxt) basePctTxt.textContent = basePct.toFixed(1) + '%';
            if (potPctTxt)  potPctTxt.textContent = potPct.toFixed(1) + '%';

            if (rankShiftEl) {
                const curB = estimateBracket(basePct, examType);
                const newB = estimateBracket(potPct, examType);
                const mockWord = sampleSize === 1 ? 'mock' : 'mocks';
                rankShiftEl.textContent = curB.percentile + '%ile (' + curB.band + ') → ' + newB.percentile + '%ile (' + newB.band + ') · Estimate (' + confLabel + ', based on ' + sampleSize + ' ' + mockWord + ')';
            }
        }

        slipSlider.addEventListener('input', recalcSim);
        skipSlider.addEventListener('input', recalcSim);
        recalcSim();
    }

    // Progressive Disclosure Drawers Toggle Handler
    document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(btn => {
        btn.addEventListener('click', function() {
            const drawer = this.closest('.cnm-progressive-drawer');
            if (!drawer) return;
            const isOpen = drawer.classList.toggle('is-open');
            this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const icon = this.querySelector('.cnm-progressive-drawer__toggle-icon');
            if (icon) {
                icon.textContent = isOpen ? '▴' : '▾';
            }
        });
    });
})();

(function() {
    'use strict';
    const analyticsBootEl = document.getElementById('cnmRiseAnalyticsBoot');
    if (!analyticsBootEl) return;
    const analyticsBoot = (function(){var el=document.getElementById('cnmRiseAnalyticsBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
    const quadNodesData = analyticsBoot.quadNodes || [];
    const nodeMap = {};
    if (Array.isArray(quadNodesData)) {
        quadNodesData.forEach(n => { nodeMap[n.id] = n; });
    }

    const nodeTitleEl = document.getElementById('cnmQuadNodeTitle');
    const zoneBadgeEl = document.getElementById('cnmQuadZoneBadge');
    const paceValEl   = document.getElementById('cnmQuadPaceVal');
    const accValEl    = document.getElementById('cnmQuadAccVal');
    const rxTextEl    = document.getElementById('cnmQuadPrescriptionText');
    const primaryCta  = document.getElementById('cnmQuadPrimaryCta');

    function selectQuadNode(nodeId) {
        const node = nodeMap[nodeId];
        if (!node) return;
        document.querySelectorAll('.cnm-rise-quad-node, .cnm-rise-quad-pill-btn').forEach(el => {
            if (el.getAttribute('data-node-id') === nodeId) {
                el.classList.add('is-selected');
            } else {
                el.classList.remove('is-selected');
            }
        });
        if (nodeTitleEl) nodeTitleEl.textContent = node.label;
        if (zoneBadgeEl) {
            zoneBadgeEl.textContent = node.zone_label;
            zoneBadgeEl.className = 'cnm-rise-zone-badge ' + node.zone_class;
        }
        if (paceValEl) paceValEl.textContent = node.pace_sec + 's/Q';
        if (accValEl) accValEl.textContent = node.accuracy_pct + '%';
        if (rxTextEl) rxTextEl.textContent = node.prescription;
        if (primaryCta) {
            primaryCta.textContent = node.cta_label;
            primaryCta.setAttribute('href', node.cta_url);
        }
    }

    document.querySelectorAll('.cnm-rise-quad-node, .cnm-rise-quad-pill-btn').forEach(el => {
        el.addEventListener('click', function() {
            selectQuadNode(this.getAttribute('data-node-id'));
        });
        el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                selectQuadNode(this.getAttribute('data-node-id'));
            }
        });
    });

    // What-If Rank-Jump Simulator controller
    const simRoot = document.getElementById('cnmRiseRankSimulator');
    const slipSlider = document.getElementById('cnmSimSlipSlider');
    const skipSlider = document.getElementById('cnmSimSkipSlider');
    if (simRoot && slipSlider && skipSlider) {
        const baseScore = parseFloat(simRoot.dataset.baseScore || '0');
        const maxScore  = Math.max(1, parseFloat(simRoot.dataset.maxScore || '300'));
        const slipPool  = parseFloat(simRoot.dataset.slipPool || '0');
        const examType  = (simRoot.dataset.examType || 'JEE').toUpperCase();
        const mockCount = parseInt(simRoot.dataset.mockCount || '0', 10) || 0;
        const confLabel = simRoot.dataset.confidenceLabel || (mockCount >= 7 ? 'High Confidence' : (mockCount >= 3 ? 'Medium Confidence' : 'Low Confidence'));
        const sampleTxt = 'Estimate · based on ' + mockCount + ' ' + (mockCount === 1 ? 'mock' : 'mocks');

        const slipReadout = document.getElementById('cnmSimSlipReadout');
        const skipReadout = document.getElementById('cnmSimSkipReadout');
        const projScoreEl = document.getElementById('cnmSimProjectedScore');
        const gainBadgeEl = document.getElementById('cnmSimGainBadge');
        const barBaseEl   = document.getElementById('cnmSimBarBase');
        const barPotEl    = document.getElementById('cnmSimBarPotential');
        const basePctTxt  = document.getElementById('cnmSimBasePctText');
        const potPctTxt   = document.getElementById('cnmSimPotPctText');
        const rankShiftEl = document.getElementById('cnmSimRankShiftText');

        function estimateBracket(pct, ex) {
            const p = Math.max(0, Math.min(100, pct));
            let percentile = 50.0;
            if (p >= 85) percentile = 99.85;
            else if (p >= 70) percentile = 99.1 + ((p - 70) / 15) * 0.75;
            else if (p >= 50) percentile = 96.2 + ((p - 50) / 20) * 2.9;
            else if (p >= 33) percentile = 90.0 + ((p - 33) / 17) * 6.2;
            else percentile = Math.max(25, (p / 33) * 90.0);
            const poolSize = ex === 'NEET' ? 2200000 : 1200000;
            const estRank = Math.max(10, Math.round(((100 - percentile) / 100) * poolSize));
            const bandTxt = estRank < 1000 ? 'AIR < 1,000 Band' :
                (estRank < 5000 ? 'AIR 1,000–5,000 Band' :
                (estRank < 15000 ? 'AIR 5,000–15,000 Band' :
                (estRank < 40000 ? 'AIR 15,000–40,000 Band' :
                (estRank < 100000 ? 'AIR 40,000–1,00,000 Band' :
                (estRank < 250000 ? 'AIR 1,00,000–2,50,000 Band' : 'AIR 2,50,000+ Band')))));
            return { percentile: percentile.toFixed(1), band: bandTxt };
        }

        function recalcSim() {
            const slipPct = parseInt(slipSlider.value, 10) || 0;
            const skipQs  = parseInt(skipSlider.value, 10) || 0;
            const slipGain = Math.round((slipPool * slipPct) / 100);
            const skipGain = skipQs * 4;
            const simScore = Math.min(maxScore, baseScore + slipGain + skipGain);
            const actualGain = Math.max(0, Math.round(simScore - baseScore));

            if (slipReadout) slipReadout.textContent = slipPct + '% (+' + slipGain + ')';
            if (skipReadout) skipReadout.textContent = skipQs + ' Qs (+' + skipGain + ')';
            if (projScoreEl) projScoreEl.textContent = Math.round(simScore) + ' / ' + Math.round(maxScore);
            if (gainBadgeEl) gainBadgeEl.textContent = '+' + actualGain + ' Marks';

            const basePct = Math.min(100, (baseScore / maxScore) * 100);
            const potPct  = Math.min(100, (simScore / maxScore) * 100);
            if (barBaseEl) barBaseEl.style.width = basePct.toFixed(1) + '%';
            if (barPotEl)  barPotEl.style.width = potPct.toFixed(1) + '%';
            if (basePctTxt) basePctTxt.textContent = basePct.toFixed(1) + '%';
            if (potPctTxt)  potPctTxt.textContent = potPct.toFixed(1) + '%';

            if (rankShiftEl) {
                const curB = estimateBracket(basePct, examType);
                const newB = estimateBracket(potPct, examType);
                rankShiftEl.textContent = curB.band + ' (' + curB.percentile + '%ile) → ' + newB.band + ' (' + newB.percentile + '%ile) · ' + confLabel + ' · ' + sampleTxt;
            }
        }

        slipSlider.addEventListener('input', recalcSim);
        skipSlider.addEventListener('input', recalcSim);
        recalcSim();
    }

    // -------------------------------------------------------------------------
    // Shareable Rehearsal Performance Debrief Card (1080x1080 PNG + Copy)
    // -------------------------------------------------------------------------
    const debriefExportBtn = document.getElementById('cnmExportRiseDebriefBtn');
    const debriefModal = document.getElementById('cnmRiseDebriefModal');
    const debriefCanvas = document.getElementById('cnmRiseDebriefCanvas');
    const debriefDownloadBtn = document.getElementById('cnmDownloadRiseDebriefPngBtn');
    const debriefCopyBtn = document.getElementById('cnmCopyRiseDebriefBtn');
    const debriefCloseBtn = document.getElementById('cnmCloseRiseDebriefModalBtn');
    const debriefStatusEl = document.getElementById('cnmRiseDebriefCopyStatus');
    const debriefData = analyticsBoot.debriefCardPayload || {};

    function getActiveZoneLabel() {
        const badge = document.getElementById('cnmQuadZoneBadge');
        if (badge && badge.textContent && badge.textContent.trim()) {
            return badge.textContent.trim();
        }
        return debriefData.quadrant_zone || 'Execution Baseline';
    }

    function drawRoundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function renderDebriefCanvas() {
        if (!debriefCanvas || !debriefCanvas.getContext) return;
        const ctx = debriefCanvas.getContext('2d');
        const W = 1080, H = 1080;
        const zoneText = getActiveZoneLabel();

        ctx.fillStyle = '#070E1B';
        ctx.fillRect(0, 0, W, H);

        const g1 = ctx.createRadialGradient(920, 140, 20, 920, 140, 520);
        g1.addColorStop(0, 'rgba(242, 184, 75, 0.22)');
        g1.addColorStop(1, 'rgba(7, 14, 27, 0)');
        ctx.fillStyle = g1;
        ctx.fillRect(0, 0, W, H);

        const g2 = ctx.createRadialGradient(160, 920, 20, 160, 920, 480);
        g2.addColorStop(0, 'rgba(78, 205, 196, 0.16)');
        g2.addColorStop(1, 'rgba(7, 14, 27, 0)');
        ctx.fillStyle = g2;
        ctx.fillRect(0, 0, W, H);

        drawRoundRect(ctx, 48, 48, W - 96, H - 96, 36);
        ctx.fillStyle = 'rgba(17, 26, 43, 0.92)';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.35)';
        ctx.stroke();

        const _t = (str) => (window.CNM_I18N && window.CNM_I18N.t ? window.CNM_I18N.t(str) : str);

        ctx.fillStyle = '#F2B84B';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('CNM OPERATING SYSTEM  ·  RISE PERFORMANCE LAB'), 96, 126);

        drawRoundRect(ctx, 840, 92, 144, 48, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.16)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.45)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '800 22px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(_t(String(debriefData.exam_type || 'JEE')), 912, 124);
        ctx.textAlign = 'left';

        ctx.fillStyle = '#F8FAFC';
        ctx.font = '800 46px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.title || 'Rehearsal Debrief')), 96, 204);

        ctx.fillStyle = '#94A3B8';
        ctx.font = '600 24px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.attempts_label || 'Verified Results')) + '  ·  ' + String(debriefData.pace_text || ''), 96, 248);

        // Two primary stat cards
        const cardY = 300, cardH = 220, cardW = 426;
        drawRoundRect(ctx, 96, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('SCORE RATE'), 132, cardY + 58);
        ctx.fillStyle = '#F2B84B';
        ctx.font = '800 48px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.score_text || '—'), 132, cardY + 134);
        ctx.fillStyle = '#CBD5E1';
        ctx.font = '600 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Server-graded outcome'), 132, cardY + 180);

        drawRoundRect(ctx, 558, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('ATTEMPT ACCURACY'), 594, cardY + 58);
        ctx.fillStyle = '#4ECDC4';
        ctx.font = '800 54px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.accuracy_text || '—'), 594, cardY + 136);
        ctx.fillStyle = '#CBD5E1';
        ctx.font = '600 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Precision on attempted items'), 594, cardY + 180);

        // Quadrant Zone Card
        drawRoundRect(ctx, 96, 560, 888, 164, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(78, 205, 196, 0.36)';
        ctx.stroke();
        ctx.fillStyle = '#7DD3FC';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('QUADRANT EXECUTION ZONE'), 132, 616);
        ctx.fillStyle = '#F8FAFC';
        ctx.font = '800 44px Inter, system-ui, sans-serif';
        ctx.fillText(_t(zoneText), 132, 682);

        // Recoverable Marks Potential Card
        drawRoundRect(ctx, 96, 756, 888, 164, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.11)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.42)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('RECOVERABLE MARKS POTENTIAL (SLIP + SKIP DISCIPLINE)'), 132, 812);
        ctx.fillStyle = '#34D399';
        ctx.font = '800 50px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.recoverable_text || '+0 Marks'), 132, 878);

        ctx.fillStyle = '#64748B';
        ctx.font = '600 20px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Verified Results Only · Private Student Reflections Omitted · CNM Student OS'), 96, 984);
    }

    function openDebriefModal() {
        if (!debriefModal) return;
        renderDebriefCanvas();
        if (debriefStatusEl) debriefStatusEl.textContent = '';
        debriefModal.classList.add('is-open');
        if (debriefCloseBtn) debriefCloseBtn.focus();
    }

    function closeDebriefModal() {
        if (debriefModal) debriefModal.classList.remove('is-open');
        if (debriefExportBtn) debriefExportBtn.focus();
    }

    if (debriefExportBtn && debriefModal) {
        debriefExportBtn.addEventListener('click', openDebriefModal);
    }
    if (debriefCloseBtn) {
        debriefCloseBtn.addEventListener('click', closeDebriefModal);
    }
    if (debriefModal) {
        debriefModal.addEventListener('click', function(e) {
            if (e.target === debriefModal) closeDebriefModal();
        });
        document.addEventListener('keydown', function(e) {
            if (!debriefModal.classList.contains('is-open')) return;
            if (e.key === 'Escape') {
                closeDebriefModal();
            } else if (e.key === 'Tab') {
                const focusables = debriefModal.querySelectorAll('button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        });
    }
    if (debriefDownloadBtn && debriefCanvas) {
        debriefDownloadBtn.addEventListener('click', function() {
            try {
                const a = document.createElement('a');
                a.href = debriefCanvas.toDataURL('image/png');
                a.download = 'cnm-rise-debrief-card.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#34D399';
                    debriefStatusEl.textContent = 'PNG downloaded.';
                }
            } catch (e) {
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#FCA5A5';
                    debriefStatusEl.textContent = 'Download unavailable in this browser.';
                }
            }
        });
    }
    if (debriefCopyBtn) {
        debriefCopyBtn.addEventListener('click', async function() {
            const summaryTxt = [
                'CNM RISE Performance Debrief (' + (debriefData.exam_type || 'JEE') + ')',
                'Score: ' + (debriefData.score_text || '—'),
                'Accuracy: ' + (debriefData.accuracy_text || '—'),
                'Quadrant Zone: ' + getActiveZoneLabel(),
                'Recoverable Marks Potential: ' + (debriefData.recoverable_text || '+0 Marks')
            ].join('\n');
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(summaryTxt);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = summaryTxt;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#34D399';
                    debriefStatusEl.textContent = 'Debrief summary copied!';
                }
            } catch (e) {
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#FCA5A5';
                    debriefStatusEl.textContent = 'Clipboard permission blocked.';
                }
            }
        });
    }
})();

(function() {
    'use strict';
    const card = document.getElementById('cnmAutopsy72hProtocol');
    if (!card) return;
    const studentId = parseInt(card.getAttribute('data-student-id') || '0', 10);
    const isParent = card.getAttribute('data-is-parent') === '1';
    const storageKey = 'cnm_rise_autopsy_72h_v1_' + studentId;
    const checks = Array.from(card.querySelectorAll('.cnm-rise-72h-chk'));
    const badgeEl = document.getElementById('cnmAutopsy72hBadge');
    const resetBtn = document.getElementById('cnmAutopsy72hResetBtn');

    function loadState() {
        try {
            const raw = localStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : {};
        } catch (e) {
            return {};
        }
    }

    function saveState(st) {
        try {
            localStorage.setItem(storageKey, JSON.stringify(st));
        } catch (e) {}
    }

    function renderState() {
        let done = 0;
        const total = checks.length || 3;
        checks.forEach(chk => {
            const wrap = chk.closest('.cnm-rise-72h-step');
            if (chk.checked) {
                done++;
                if (wrap) wrap.classList.add('is-done');
            } else if (wrap) {
                wrap.classList.remove('is-done');
            }
        });
        if (badgeEl) {
            badgeEl.textContent = done === total
                ? (total + ' / ' + total + ' Protocol Complete')
                : (done + ' / ' + total + ' Steps Locked');
            badgeEl.className = 'cnm-rise-traj-pill' + (done === total ? ' is-up' : '');
        }
    }

    const initial = loadState();
    checks.forEach(chk => {
        const sid = chk.getAttribute('data-step-id');
        if (sid && initial && initial[sid] === true) {
            chk.checked = true;
        }
        chk.addEventListener('change', function() {
            if (isParent) {
                chk.checked = !!(initial && initial[sid]);
                return;
            }
            const next = {};
            checks.forEach(c => {
                const cid = c.getAttribute('data-step-id');
                if (cid) next[cid] = !!c.checked;
            });
            saveState(next);
            renderState();
        });
    });

    if (resetBtn && !isParent) {
        resetBtn.addEventListener('click', function() {
            checks.forEach(c => { c.checked = false; });
            saveState({});
            renderState();
        });
    }

    renderState();
})();

(function () {
    'use strict';
    var root = document.getElementById('cnmCbtRoot');
    if (!root) return;

    var mode      = root.getAttribute('data-mode') || 'hub';
    var restBase  = root.getAttribute('data-rest-base') || '';
    var restNonce = root.getAttribute('data-rest-nonce') || '';
    var hubUrl    = root.getAttribute('data-hub-url') || '/dashboard/rise/cbt';

    function toast(msg, type) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, type || 'info');
        }
    }

    function renderMathSafe(el) {
        if (typeof window.cnmRenderMath === 'function') {
            try { window.cnmRenderMath(el || root); } catch (e) {}
        }
    }

    function apiFetch(path, method, body) {
        var opts = {
            method: method || 'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': restNonce,
                'Content-Type': 'application/json'
            }
        };
        if (body !== undefined) {
            opts.body = JSON.stringify(body);
        }
        return fetch(restBase + path, opts).then(function (res) {
            return res.json().then(function (data) {
                if (!res.ok) {
                    throw new Error((data && data.message) ? data.message : 'Request failed');
                }
                return data;
            });
        });
    }

    if (mode === 'results') {
        renderMathSafe(document.getElementById('cnmCbtReviewList'));
        return;
    }

    if (mode === 'hub') {
        // Stream filter tabs
        var filterTabs = root.querySelectorAll('[data-stream-filter]');
        var cards = root.querySelectorAll('.cnm-cbt-test-card');
        filterTabs.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-stream-filter');
                filterTabs.forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                cards.forEach(function (card) {
                    var st = card.getAttribute('data-stream');
                    card.style.display = (target === 'ALL' || st === target) ? '' : 'none';
                });
            });
        });

        // Launch CBT test buttons
        root.querySelectorAll('.cnm-cbt-start-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var testId = parseInt(btn.getAttribute('data-test-id') || '0', 10);
                if (!testId) return;
                btn.disabled = true;
                apiFetch('/attempts/start', 'POST', { test_id: testId })
                    .then(function (res) {
                        var uid = res && res.data && res.data.attempt ? res.data.attempt.attempt_uid : '';
                        if (uid) {
                            window.location.href = hubUrl.replace(/\/$/, '') + '/attempt/' + encodeURIComponent(uid);
                        }
                    })
                    .catch(function (err) {
                        btn.disabled = false;
                        toast(err.message || 'Unable to launch CBT test.', 'error');
                    });
            });
        });
        return;
    }

    // =========================================================================
    // MODE 2: LIVE NTA CBT COCKPIT CONTROLLER
    // =========================================================================
    var bootEl = document.getElementById('cnmCbtBootstrapData');
    if (!bootEl) return;

    var attempt = JSON.parse(bootEl.textContent || '{}');
    var questions = Array.isArray(attempt.questions) ? attempt.questions : [];
    if (!questions.length) return;

    var currentIdx = 0;
    var activeSubject = questions[0].subject || '';
    var paperLang = 'en';
    var remainingSec = parseInt(attempt.remaining_seconds || 0, 10);
    var questionEnterTs = Date.now();
    var isSubmitting = false;

    var elSubjectTabs = document.getElementById('cnmCbtSubjectTabs');
    var elQHeader     = document.getElementById('cnmCbtQHeader');
    var elSecBadge    = document.getElementById('cnmCbtSectionBadge');
    var elMarksBadge  = document.getElementById('cnmCbtMarksBadge');
    var elSaveState   = document.getElementById('cnmCbtSaveState');
    var elStem        = document.getElementById('cnmCbtQStem');
    var elInputHost   = document.getElementById('cnmCbtInputHost');
    var elPaletteGrid = document.getElementById('cnmCbtPaletteGrid');
    var elClock       = document.getElementById('cnmCbtClock');
    var elClockBox    = document.getElementById('cnmCbtClockBox');

    function formatClock(sec) {
        sec = Math.max(0, sec);
        var h = Math.floor(sec / 3600);
        var m = Math.floor((sec % 3600) / 60);
        var s = sec % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }

    function updateClockUI() {
        elClock.textContent = formatClock(remainingSec);
        elClockBox.classList.remove('cnm-cbt-clock--warn', 'cnm-cbt-clock--danger');
        if (remainingSec <= 300) {
            elClockBox.classList.add('cnm-cbt-clock--danger');
        } else if (remainingSec <= 900) {
            elClockBox.classList.add('cnm-cbt-clock--warn');
        }
    }

    updateClockUI();
    var timerHandle = setInterval(function () {
        if (isSubmitting) return;
        remainingSec = Math.max(0, remainingSec - 1);
        updateClockUI();
        if (remainingSec <= 0) {
            clearInterval(timerHandle);
            submitExamNow(true);
        }
    }, 1000);

    function getSubjectsList() {
        var order = Array.isArray(attempt.subject_order) && attempt.subject_order.length
            ? attempt.subject_order.slice()
            : [];
        questions.forEach(function (q) {
            if (q.subject && order.indexOf(q.subject) === -1) {
                order.push(q.subject);
            }
        });
        return order;
    }

    function renderSubjectTabs() {
        elSubjectTabs.textContent = '';
        getSubjectsList().forEach(function (subj) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cnm-cbt-tab' + (subj === activeSubject ? ' active' : '');
            var count = questions.filter(function (q) { return q.subject === subj; }).length;
            btn.textContent = subj + ' (' + count + ')';
            btn.addEventListener('click', function () {
                var firstIdx = questions.findIndex(function (q) { return q.subject === subj; });
                if (firstIdx !== -1) {
                    jumpToQuestion(firstIdx);
                }
            });
            elSubjectTabs.appendChild(btn);
        });
    }

    function updatePaletteCounters() {
        var counts = { not_visited: 0, not_answered: 0, answered: 0, marked_review: 0, answered_and_marked: 0 };
        questions.forEach(function (q) {
            var st = q.nta_state || 'not_visited';
            if (counts[st] !== undefined) counts[st]++;
        });
        document.getElementById('cnmCntNotVisited').textContent  = String(counts.not_visited);
        document.getElementById('cnmCntNotAnswered').textContent = String(counts.not_answered);
        document.getElementById('cnmCntAnswered').textContent    = String(counts.answered);
        document.getElementById('cnmCntMarked').textContent      = String(counts.marked_review);
        document.getElementById('cnmCntAnsMarked').textContent   = String(counts.answered_and_marked);
        return counts;
    }

    function renderPaletteGrid() {
        elPaletteGrid.textContent = '';
        questions.forEach(function (q, idx) {
            if (activeSubject && q.subject !== activeSubject) return;
            var btn = document.createElement('button');
            btn.type = 'button';
            var st = q.nta_state || 'not_visited';
            btn.className = 'cnm-nta-qbtn cnm-nta-state-' + st + (idx === currentIdx ? ' active' : '');
            btn.textContent = String(q.question_order || (idx + 1));
            btn.setAttribute('aria-label', 'Question ' + (q.question_order || (idx + 1)) + ' - ' + st.replace(/_/g, ' '));
            btn.addEventListener('click', function () {
                jumpToQuestion(idx);
            });
            elPaletteGrid.appendChild(btn);
        });
        updatePaletteCounters();
    }

    function hasDraftResponse(q) {
        var r = q.response;
        if (!r) return false;
        if (q.question_type === 'numerical') return r.value !== undefined && String(r.value).trim() !== '';
        if (q.question_type === 'multi_correct') return Array.isArray(r.options) && r.options.length > 0;
        return Boolean(r.option && String(r.option).trim() !== '');
    }

    function renderCurrentQuestion() {
        var q = questions[currentIdx];
        activeSubject = q.subject || activeSubject;
        if (q.nta_state === 'not_visited') {
            q.nta_state = 'not_answered';
        }
        questionEnterTs = Date.now();

        elQHeader.textContent = 'Question ' + (q.question_order || (currentIdx + 1)) + ' of ' + questions.length + ' · ' + q.subject;
        elSecBadge.textContent = 'Section ' + (q.section_code || 'A') + ' · ' + (q.question_type || 'mcq_single').replace(/_/g, ' ').toUpperCase();
        var negStr = q.marks_negative < 0 ? String(q.marks_negative) : '0';
        elMarksBadge.textContent = (q.question_type === 'multi_correct' && q.partial_marking)
            ? '+4 / +3 / +2 / +1 / ' + negStr
            : '+' + q.marks_correct + ' / ' + negStr;

        elStem.textContent = (paperLang === 'hi' && q.stem_hi) ? q.stem_hi : q.stem_en;
        elInputHost.textContent = '';

        if (q.question_type === 'numerical') {
            renderNumericalKeypad(q);
        } else if (q.question_type === 'multi_correct') {
            renderMultiCorrectOptions(q);
        } else {
            renderSingleChoiceOptions(q);
        }

        document.getElementById('cnmCbtPrevBtn').disabled = (currentIdx <= 0);
        renderSubjectTabs();
        renderPaletteGrid();
        renderMathSafe(document.getElementById('cnmCbtStage'));
    }

    function renderSingleChoiceOptions(q) {
        var wrap = document.createElement('div');
        wrap.className = 'cnm-cbt-options';
        wrap.setAttribute('role', 'radiogroup');
        var opts = q.options || {};
        var selected = (q.response && q.response.option) ? String(q.response.option).toUpperCase() : '';

        ['A', 'B', 'C', 'D'].forEach(function (key) {
            if (!opts[key]) return;
            var lbl = document.createElement('label');
            lbl.className = 'cnm-cbt-opt' + (selected === key ? ' selected' : '');

            var inp = document.createElement('input');
            inp.type = 'radio';
            inp.name = 'cbt_q_' + q.id;
            inp.value = key;
            inp.checked = (selected === key);
            inp.addEventListener('change', function () {
                q.response = { option: key };
                wrap.querySelectorAll('.cnm-cbt-opt').forEach(function (el) { el.classList.remove('selected'); });
                lbl.classList.add('selected');
            });

            var badge = document.createElement('span');
            badge.className = 'cnm-cbt-opt-key';
            badge.textContent = key;

            var txt = document.createElement('span');
            txt.textContent = (paperLang === 'hi' && opts[key].hi) ? opts[key].hi : (opts[key].en || '');

            lbl.appendChild(inp);
            lbl.appendChild(badge);
            lbl.appendChild(txt);
            wrap.appendChild(lbl);
        });
        elInputHost.appendChild(wrap);
    }

    function renderMultiCorrectOptions(q) {
        var note = document.createElement('p');
        note.className = 'cnm-cbt-sub';
        note.style.marginBottom = '10px';
        note.textContent = 'One or more options may be correct. Select all that apply (+4 all correct, +1 each partial with zero wrong, -2 if any wrong option chosen).';
        elInputHost.appendChild(note);

        var wrap = document.createElement('div');
        wrap.className = 'cnm-cbt-options';
        var opts = q.options || {};
        var selectedSet = (q.response && Array.isArray(q.response.options)) ? q.response.options.slice() : [];

        ['A', 'B', 'C', 'D'].forEach(function (key) {
            if (!opts[key]) return;
            var isSel = selectedSet.indexOf(key) !== -1;
            var lbl = document.createElement('label');
            lbl.className = 'cnm-cbt-opt' + (isSel ? ' selected' : '');

            var inp = document.createElement('input');
            inp.type = 'checkbox';
            inp.value = key;
            inp.checked = isSel;
            inp.addEventListener('change', function () {
                var idx = selectedSet.indexOf(key);
                if (inp.checked && idx === -1) selectedSet.push(key);
                if (!inp.checked && idx !== -1) selectedSet.splice(idx, 1);
                selectedSet.sort();
                q.response = selectedSet.length ? { options: selectedSet.slice() } : null;
                lbl.classList.toggle('selected', inp.checked);
            });

            var badge = document.createElement('span');
            badge.className = 'cnm-cbt-opt-key';
            badge.textContent = key;

            var txt = document.createElement('span');
            txt.textContent = (paperLang === 'hi' && opts[key].hi) ? opts[key].hi : (opts[key].en || '');

            lbl.appendChild(inp);
            lbl.appendChild(badge);
            lbl.appendChild(txt);
            wrap.appendChild(lbl);
        });
        elInputHost.appendChild(wrap);
    }

    function renderNumericalKeypad(q) {
        var box = document.createElement('div');
        box.className = 'cnm-cbt-num-box';

        var lbl = document.createElement('label');
        lbl.className = 'cnm-cbt-sub';
        lbl.style.display = 'block';
        lbl.style.marginBottom = '8px';
        lbl.textContent = 'Section B · Enter Numerical Value using On-Screen Keypad';

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'cnm-cbt-num-display';
        input.id = 'cnmCbtNumInput';
        input.setAttribute('inputmode', 'decimal');
        input.placeholder = 'Enter numeric value';
        input.value = (q.response && q.response.value !== undefined && q.response.value !== null) ? String(q.response.value) : '';

        function syncVal(val) {
            var cleaned = String(val).replace(/[^0-9.\-]/g, '');
            input.value = cleaned;
            q.response = cleaned.trim() !== '' ? { value: cleaned.trim() } : null;
        }
        input.addEventListener('input', function () { syncVal(input.value); });

        var pad = document.createElement('div');
        pad.className = 'cnm-cbt-keypad';
        var keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '-', '0', '.', 'Backspace', 'Clear'];
        keys.forEach(function (k) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cnm-cbt-key' + (k === 'Backspace' ? ' cnm-cbt-key--wide' : '') + (k === 'Clear' ? ' cnm-cbt-key--danger' : '');
            btn.textContent = k === 'Backspace' ? '⌫ Backspace' : k;
            btn.addEventListener('click', function () {
                var cur = input.value;
                if (k === 'Clear') {
                    syncVal('');
                } else if (k === 'Backspace') {
                    syncVal(cur.slice(0, -1));
                } else if (k === '.' && cur.indexOf('.') !== -1) {
                    return;
                } else if (k === '-') {
                    syncVal(cur.startsWith('-') ? cur.slice(1) : ('-' + cur));
                } else {
                    syncVal(cur + k);
                }
            });
            pad.appendChild(btn);
        });

        box.appendChild(lbl);
        box.appendChild(input);
        box.appendChild(pad);
        elInputHost.appendChild(box);
    }

    function persistCurrentQuestion(action, nextIdx) {
        var q = questions[currentIdx];
        var deltaSec = Math.max(0, Math.round((Date.now() - questionEnterTs) / 1000));
        var hasAns = hasDraftResponse(q);

        if (action === 'clear') {
            q.response = null;
            q.nta_state = 'not_answered';
        } else if (action === 'mark_review') {
            q.nta_state = hasAns ? 'answered_and_marked' : 'marked_review';
        } else if (action === 'save') {
            q.nta_state = hasAns ? 'answered' : 'not_answered';
        } else if (action === 'visit') {
            if (q.nta_state === 'not_visited') {
                q.nta_state = hasAns ? 'answered' : 'not_answered';
            }
        }

        elSaveState.textContent = 'Saving...';
        renderPaletteGrid();

        apiFetch('/attempts/' + encodeURIComponent(attempt.attempt_uid) + '/response', 'POST', {
            question_id: q.id,
            action: action,
            nta_state: q.nta_state,
            response: q.response,
            time_spent_delta: deltaSec
        }).then(function (res) {
            if (res && res.data && res.data.auto_submitted) {
                window.location.reload();
                return;
            }
            if (res && res.data && typeof res.data.remaining_seconds === 'number') {
                remainingSec = res.data.remaining_seconds;
                updateClockUI();
            }
            elSaveState.textContent = 'Synced';
        }).catch(function (err) {
            elSaveState.textContent = 'Sync warning';
            toast(err.message || 'Could not sync response.', 'error');
        });

        if (typeof nextIdx === 'number' && nextIdx >= 0 && nextIdx < questions.length) {
            currentIdx = nextIdx;
            renderCurrentQuestion();
        } else if (action === 'clear') {
            renderCurrentQuestion();
        }
    }

    function jumpToQuestion(targetIdx) {
        if (targetIdx === currentIdx) return;
        persistCurrentQuestion('visit', targetIdx);
    }

    function submitExamNow(isAuto) {
        if (isSubmitting) return;
        isSubmitting = true;
        var submitBtn = document.getElementById('cnmCbtSubmitBtn');
        if (submitBtn) submitBtn.disabled = true;

        apiFetch('/attempts/' + encodeURIComponent(attempt.attempt_uid) + '/submit', 'POST', {})
            .then(function () {
                toast(isAuto ? 'Time up! Test submitted and graded.' : 'CBT test submitted & graded!', 'success');
                window.location.reload();
            })
            .catch(function (err) {
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
                toast(err.message || 'Submission failed. Please retry.', 'error');
            });
    }

    document.getElementById('cnmCbtSaveNextBtn').addEventListener('click', function () {
        var next = (currentIdx + 1 < questions.length) ? currentIdx + 1 : currentIdx;
        persistCurrentQuestion('save', next);
    });
    document.getElementById('cnmCbtMarkNextBtn').addEventListener('click', function () {
        var next = (currentIdx + 1 < questions.length) ? currentIdx + 1 : currentIdx;
        persistCurrentQuestion('mark_review', next);
    });
    document.getElementById('cnmCbtClearBtn').addEventListener('click', function () {
        persistCurrentQuestion('clear');
    });
    document.getElementById('cnmCbtPrevBtn').addEventListener('click', function () {
        if (currentIdx > 0) jumpToQuestion(currentIdx - 1);
    });
    document.getElementById('cnmCbtLangBtn').addEventListener('click', function () {
        paperLang = (paperLang === 'en') ? 'hi' : 'en';
        renderCurrentQuestion();
    });
    document.getElementById('cnmCbtSubmitBtn').addEventListener('click', function () {
        var c = updatePaletteCounters();
        var summary = 'Answered: ' + c.answered + ' | Answered & Marked (Evaluated): ' + c.answered_and_marked
            + ' | Marked Only: ' + c.marked_review + ' | Not Answered/Visited: ' + (c.not_answered + c.not_visited)
            + '. Seal and grade your CBT attempt now?';
        if (window.CNMUI && typeof window.CNMUI.confirm === 'function') {
            window.CNMUI.confirm(summary, {
                title: 'Submit NTA CBT Mock Test?',
                confirmText: 'Submit & Grade',
                cancelText: 'Return to Exam'
            }).then(function (ok) {
                if (ok) submitExamNow(false);
            });
        } else {
            submitExamNow(false);
        }
    });

    renderCurrentQuestion();
})();

(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-cockpit-root');
    if (!root) return;
    const cpBoot = (function(){var el=document.getElementById('cnmRiseCockpitBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();

    const uid = root.dataset.uid;
    let version = parseInt(root.dataset.version || '1', 10);
    const studentId = parseInt(root.dataset.studentId || '0', 10);
    let remainingSeconds = parseInt(root.dataset.remainingSeconds || '0', 10);

    const questions = cpBoot.questions || [];

    let currentIndex = 0;
    const totalCount = questions.length;

    // DOM Elements
    const clockEl = document.getElementById('cnmCockpitClock');
    const clockBox = document.getElementById('cnmCockpitClockBox');
    const saveDot = document.getElementById('cnmSaveDot');
    const saveText = document.getElementById('cnmSaveText');
    const alertBox = document.getElementById('cnmCockpitAlert');
    const prevBtn = document.getElementById('cnmPrevQBtn');
    const nextBtn = document.getElementById('cnmNextQBtn');
    const flagBtn = document.getElementById('cnmFlagCurrentBtn');
    const flagBtnLabel = document.getElementById('cnmFlagBtnLabel');
    const currentQIndexText = document.getElementById('cnmCurrentQIndexText');
    const countAnswered = document.getElementById('cnmCountAnswered');
    const countFlagged = document.getElementById('cnmCountFlagged');
    const countUnanswered = document.getElementById('cnmCountUnanswered');

    const submitModal = document.getElementById('cnmSubmitModal');
    const openSubmitBtn = document.getElementById('cnmOpenSubmitModalBtn');
    const cancelSubmitBtn = document.getElementById('cnmCancelSubmitModalBtn');
    const confirmSubmitBtn = document.getElementById('cnmConfirmSubmitBtn');
    const modalAnswered = document.getElementById('cnmModalAnswered');
    const modalFlagged = document.getElementById('cnmModalFlagged');
    const modalUnanswered = document.getElementById('cnmModalUnanswered');
    const unansweredWarning = document.getElementById('cnmUnansweredWarning');

    function getApiUrl(endpoint) {
        const base = (window.wpApiSettings && window.wpApiSettings.root) ?
            window.wpApiSettings.root + 'cnm-dashboard/v1/rise/' :
            '/wp-json/cnm-dashboard/v1/rise/';
        return base + endpoint;
    }

    function getHeaders(actionId) {
        const h = { 'Content-Type': 'application/json' };
        if (actionId) {
            h['X-Action-ID'] = actionId;
            h['Idempotency-Key'] = actionId;
        }
        if (version) {
            h['X-Expected-Revision'] = String(version);
        }
        if (window.wpApiSettings && window.wpApiSettings.nonce) {
            h['X-WP-Nonce'] = window.wpApiSettings.nonce;
        }
        return h;
    }

    function setSaveState(status, text) {
        if (!saveDot || !saveText) return;
        saveDot.className = 'cnm-rise-status-dot';
        if (status === 'saving') {
            saveDot.classList.add('saving');
            saveText.textContent = text || 'Saving...';
        } else if (status === 'error') {
            saveDot.classList.add('error');
            saveText.textContent = text || 'Sync Error';
        } else {
            saveDot.classList.add('synced');
            saveText.textContent = text || 'Server Synced';
        }
    }

    function updateStats() {
        let ans = 0;
        let flg = 0;
        questions.forEach(q => {
            if (q.selected_choice_id) ans++;
            if (q.is_flagged) flg++;
        });
        if (countAnswered) countAnswered.textContent = String(ans);
        if (countFlagged) countFlagged.textContent = String(flg);
        if (countUnanswered) countUnanswered.textContent = String(totalCount - ans);
    }

    const questionTimeMap = {};
    const dismissedTimeSink = {};
    const timeSinkAlert = document.getElementById('cnmTimeSinkAlert');

    let activeQElapsedSeconds = 0;
    const dismissedSkipCue = {};
    const skipRuleCue = document.getElementById('cnmRiseSkipRuleCue');
    const skipRuleThreshold = skipRuleCue ? parseInt(skipRuleCue.getAttribute('data-threshold') || '90', 10) : 90;

    function refreshSkipRuleCue() {
        if (!skipRuleCue) return;
        const curQ = questions[currentIndex];
        if (!curQ) {
            skipRuleCue.style.display = 'none';
            return;
        }
        if (activeQElapsedSeconds >= skipRuleThreshold && !dismissedSkipCue[curQ.id]) {
            skipRuleCue.style.display = 'flex';
        } else {
            skipRuleCue.style.display = 'none';
        }
    }

    function refreshTimeSinkBanner() {
        if (!timeSinkAlert) return;
        const curQ = questions[currentIndex];
        if (!curQ) {
            timeSinkAlert.style.display = 'none';
            return;
        }
        const elapsedOnQ = questionTimeMap[curQ.id] || 0;
        if (elapsedOnQ > 180 && !dismissedTimeSink[curQ.id]) {
            timeSinkAlert.style.display = 'flex';
        } else {
            timeSinkAlert.style.display = 'none';
        }
    }

    function showQuestion(index) {
        if (index < 0 || index >= totalCount) return;
        currentIndex = index;

        // Hide all cards, show active
        document.querySelectorAll('.cnm-rise-q-card').forEach((card, idx) => {
            card.style.display = (idx === currentIndex) ? 'block' : 'none';
        });

        // Update active palette pill
        document.querySelectorAll('.cnm-rise-q-pill').forEach((pill, idx) => {
            if (idx === currentIndex) {
                pill.classList.add('active');
            } else {
                pill.classList.remove('active');
            }
        });

        const curQ = questions[currentIndex];
        if (currentQIndexText) {
            currentQIndexText.textContent = 'Question ' + (currentIndex + 1) + ' of ' + totalCount;
        }

        // Update Flag button state
        if (flagBtn && flagBtnLabel) {
            if (curQ.is_flagged) {
                flagBtn.classList.add('active');
                flagBtn.setAttribute('aria-pressed', 'true');
                flagBtnLabel.textContent = 'Flagged';
            } else {
                flagBtn.classList.remove('active');
                flagBtn.setAttribute('aria-pressed', 'false');
                flagBtnLabel.textContent = 'Flag for Review';
            }
        }

        // Nav buttons
        if (prevBtn) prevBtn.disabled = (currentIndex === 0);
        if (nextBtn) nextBtn.disabled = (currentIndex === totalCount - 1);
        activeQElapsedSeconds = 0;
        refreshSkipRuleCue();
        refreshTimeSinkBanner();
    }

    // Palette jump
    document.querySelectorAll('.cnm-rise-q-pill').forEach(pill => {
        pill.addEventListener('click', function() {
            const idx = parseInt(this.dataset.index, 10);
            showQuestion(idx);
        });
    });

    if (prevBtn) {
        prevBtn.addEventListener('click', () => showQuestion(currentIndex - 1));
    }
    if (nextBtn) {
        nextBtn.addEventListener('click', () => showQuestion(currentIndex + 1));
    }

    // Choice selection
    document.querySelectorAll('.cnm-rise-choice-radio').forEach(radio => {
        radio.addEventListener('change', async function() {
            const card = this.closest('.cnm-rise-q-card');
            const qid = parseInt(card.dataset.qid, 10);
            const choiceId = this.value;

            // Highlight choice option
            card.querySelectorAll('.cnm-rise-choice-option').forEach(opt => opt.classList.remove('selected'));
            this.closest('.cnm-rise-choice-option').classList.add('selected');

            // Update local state
            const targetQ = questions.find(q => q.id === qid);
            if (targetQ) targetQ.selected_choice_id = choiceId;

            const pill = document.getElementById('cnmQPill_' + qid);
            if (pill) pill.classList.add('answered');
            updateStats();

            // Save to server
            await persistAnswer(qid, choiceId);
        });
    });

    // Clear response
    document.querySelectorAll('.cnm-rise-clear-btn').forEach(btn => {
        btn.addEventListener('click', async function() {
            const qid = parseInt(this.dataset.qid, 10);
            const card = document.getElementById('cnmQCard_' + qid);
            if (!card) return;

            card.querySelectorAll('.cnm-rise-choice-radio').forEach(r => r.checked = false);
            card.querySelectorAll('.cnm-rise-choice-option').forEach(opt => opt.classList.remove('selected'));

            const targetQ = questions.find(q => q.id === qid);
            if (targetQ) targetQ.selected_choice_id = null;

            const pill = document.getElementById('cnmQPill_' + qid);
            if (pill) pill.classList.remove('answered');
            updateStats();

            await persistAnswer(qid, '');
        });
    });

    async function persistAnswer(questionId, choiceId) {
        setSaveState('saving');
        const actionId = 'act_ans_' + uid + '_' + questionId + '_' + Date.now();
        try {
            const res = await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/answer'), {
                method: 'POST',
                headers: getHeaders(actionId),
                body: JSON.stringify({
                    question_id: questionId,
                    choice_id: choiceId,
                    action_id: actionId,
                    expected_revision: version
                })
            });

            const data = await res.json();
            if (!res.ok) {
                if (res.status === 409) {
                    showConflict('Sync conflict detected: another tab may have updated the exam. Reloading state...');
                    setTimeout(() => window.location.reload(), 1500);
                    return;
                }
                throw new Error(data.message || 'Failed to save answer');
            }

            if (data.data && data.data.rehearsal && data.data.rehearsal.version) {
                version = data.data.rehearsal.version;
            }
            setSaveState('synced');
            hideConflict();
        } catch (err) {
            setSaveState('error', 'Sync Failed');
            showConflict('Network connection error: answer saved locally. Reconnecting...');
        }
    }

    // Flag toggle
    if (flagBtn) {
        flagBtn.addEventListener('click', async function() {
            const curQ = questions[currentIndex];
            const nextFlag = !curQ.is_flagged;
            curQ.is_flagged = nextFlag;

            const pill = document.getElementById('cnmQPill_' + curQ.id);
            if (pill) {
                if (nextFlag) {
                    pill.classList.add('flagged');
                } else {
                    pill.classList.remove('flagged');
                }
            }

            showQuestion(currentIndex);
            updateStats();

            // Persist flag to server
            const actionId = 'act_flg_' + uid + '_' + curQ.id + '_' + Date.now();
            try {
                const res = await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/flag'), {
                    method: 'POST',
                    headers: getHeaders(actionId),
                    body: JSON.stringify({
                        question_id: curQ.id,
                        flagged: nextFlag,
                        action_id: actionId,
                        expected_revision: version
                    })
                });
                const data = await res.json();
                if (res.ok && data.data && data.data.rehearsal && data.data.rehearsal.version) {
                    version = data.data.rehearsal.version;
                }
            } catch (e) {
                // Non-blocking
            }
        });
    }

    function showConflict(msg) {
        if (!alertBox) return;
        alertBox.textContent = msg;
        alertBox.style.display = 'block';
    }

    function hideConflict() {
        if (!alertBox) return;
        alertBox.style.display = 'none';
    }

    // Submission Modal Trigger
    if (openSubmitBtn && submitModal) {
        openSubmitBtn.addEventListener('click', function() {
            let ans = 0;
            let flg = 0;
            questions.forEach(q => {
                if (q.selected_choice_id) ans++;
                if (q.is_flagged) flg++;
            });
            const unans = totalCount - ans;

            if (modalAnswered) modalAnswered.textContent = String(ans);
            if (modalFlagged) modalFlagged.textContent = String(flg);
            if (modalUnanswered) modalUnanswered.textContent = String(unans);

            if (unansweredWarning) {
                unansweredWarning.style.display = (unans > 0) ? 'block' : 'none';
            }

            submitModal.style.display = 'flex';
        });
    }

    if (cancelSubmitBtn && submitModal) {
        cancelSubmitBtn.addEventListener('click', function() {
            submitModal.style.display = 'none';
        });
    }

    // Confirm Submission
    if (confirmSubmitBtn) {
        confirmSubmitBtn.addEventListener('click', async function() {
            confirmSubmitBtn.disabled = true;
            confirmSubmitBtn.textContent = 'Submitting & Grading...';

            const actionId = 'act_sub_' + uid + '_' + Date.now();
            try {
                const res = await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/submit'), {
                    method: 'POST',
                    headers: getHeaders(actionId),
                    body: JSON.stringify({
                        action_id: actionId,
                        expected_revision: version
                    })
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Submission failed.');
                }

                window.location.href = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid) + '/results';
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Submission error: ' + (err.message || 'Unknown error'), 'error');
                confirmSubmitBtn.disabled = false;
                confirmSubmitBtn.textContent = 'Confirm & Submit Exam';
            }
        });
    }

    // Countdown Clock Authority
    const timerInterval = setInterval(async () => {
        if (remainingSeconds > 0) {
            remainingSeconds--;
            const m = Math.floor(remainingSeconds / 60);
            const s = remainingSeconds % 60;
            if (clockEl) {
                clockEl.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            }

            // Visual urgency classes
            if (clockBox) {
                if (remainingSeconds <= 60) {
                    clockBox.classList.add('urgent');
                    clockBox.classList.remove('warning');
                } else if (remainingSeconds <= 300) {
                    clockBox.classList.add('warning');
                    clockBox.classList.remove('urgent');
                }
            }

            // Per-question time-sink tracking (> 180s nudge)
            const curQ = questions[currentIndex];
            if (curQ) {
                questionTimeMap[curQ.id] = (questionTimeMap[curQ.id] || 0) + 1;
                if (questionTimeMap[curQ.id] === 181) {
                    refreshTimeSinkBanner();
                }

                activeQElapsedSeconds++;
                if (activeQElapsedSeconds === skipRuleThreshold) {
                    refreshSkipRuleCue();
                }
            }
        } else {
            clearInterval(timerInterval);
            if (clockEl) clockEl.textContent = '00:00';
            // Auto-submit immediately when time runs out (non-blocking notification)
            if (cockpitAlert) {
                cockpitAlert.textContent = 'Rehearsal time has expired. Submitting examination now...';
                cockpitAlert.style.display = 'block';
            }
            try {
                const actionId = 'act_exp_' + uid + '_' + Date.now();
                await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/submit'), {
                    method: 'POST',
                    headers: getHeaders(actionId),
                    body: JSON.stringify({ action_id: actionId })
                });
            } catch (e) {}
            window.location.href = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid) + '/results';
        }
    }, 1000);

    // Collapsible CBT Keyboard Legend
    const toggleKeysBtn = document.getElementById('cnmToggleCbtKeysBtn');
    const keysLegend = document.getElementById('cnmCbtKeysLegend');
    if (toggleKeysBtn && keysLegend) {
        toggleKeysBtn.addEventListener('click', function() {
            const isOpen = keysLegend.style.display !== 'none';
            keysLegend.style.display = isOpen ? 'none' : 'flex';
            toggleKeysBtn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        });
    }

    // Fullscreen Distraction-Free Exam Hall Mode Toggle
    const fullscreenBtn = document.getElementById('cnmFullscreenExamBtn');
    if (fullscreenBtn) {
        function syncFullscreenState() {
            const isFs = !!document.fullscreenElement;
            fullscreenBtn.setAttribute('aria-pressed', isFs ? 'true' : 'false');
            fullscreenBtn.textContent = isFs ? '⛶ Exit Fullscreen' : '⛶ Fullscreen Hall Mode';
            root.classList.toggle('is-fullscreen-hall', isFs);
        }
        fullscreenBtn.addEventListener('click', async function() {
            try {
                if (!document.fullscreenElement) {
                    const targetEl = document.documentElement;
                    if (targetEl.requestFullscreen) {
                        await targetEl.requestFullscreen();
                    } else {
                        root.classList.toggle('is-fullscreen-hall');
                    }
                } else if (document.exitFullscreen) {
                    await document.exitFullscreen();
                }
            } catch (err) {
                root.classList.toggle('is-fullscreen-hall');
            }
            syncFullscreenState();
        });
        document.addEventListener('fullscreenchange', syncFullscreenState);
    }

    // Per-Question Time-Sink Nudge Actions
    const timeSinkMarkNextBtn = document.getElementById('cnmTimeSinkMarkNextBtn');
    const timeSinkDismissBtn = document.getElementById('cnmTimeSinkDismissBtn');
    async function markForReviewAndNext() {
        const curQ = questions[currentIndex];
        if (!curQ) return;
        if (!curQ.is_flagged && flagBtn) {
            flagBtn.click();
        }
        if (currentIndex < totalCount - 1) {
            showQuestion(currentIndex + 1);
        }
    }
    if (timeSinkMarkNextBtn) {
        timeSinkMarkNextBtn.addEventListener('click', markForReviewAndNext);
    }
    if (timeSinkDismissBtn) {
        timeSinkDismissBtn.addEventListener('click', function() {
            const curQ = questions[currentIndex];
            if (curQ) dismissedTimeSink[curQ.id] = true;
            refreshTimeSinkBanner();
        });
    }

    // 90s / 48s Skip-Rule Visual Cue Actions
    const skipRuleMarkNextBtn = document.getElementById('cnmSkipRuleMarkNextBtn');
    const skipRuleDismissBtn = document.getElementById('cnmSkipRuleDismissBtn');
    if (skipRuleMarkNextBtn) {
        skipRuleMarkNextBtn.addEventListener('click', function() {
            if (skipRuleCue) skipRuleCue.style.display = 'none';
            markForReviewAndNext();
        });
    }
    if (skipRuleDismissBtn) {
        skipRuleDismissBtn.addEventListener('click', function() {
            const curQ = questions[currentIndex];
            if (curQ) dismissedSkipCue[curQ.id] = true;
            if (skipRuleCue) skipRuleCue.style.display = 'none';
        });
    }

    // NTA/JEE Pro Keyboard Shortcuts (strictly disabled inside text inputs/textareas/selects)
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const activeEl = document.activeElement;
        if (activeEl) {
            const tag = activeEl.tagName;
            if (tag === 'TEXTAREA' || tag === 'SELECT' || activeEl.isContentEditable) return;
            if (tag === 'INPUT' && (activeEl.type || '').toLowerCase() !== 'radio') return;
        }
        if (submitModal && submitModal.style.display === 'flex') return;

        const key = e.key;
        const upper = key.toUpperCase();
        const curQ = questions[currentIndex];
        if (!curQ) return;

        // Decouple Option selection from 'C': 1-4 for options A-D.
        // 'C' is reserved strictly for Clear Response to prevent negative marking penalties.
        const choiceIdxMap = { '1': 0, '2': 1, '3': 2, '4': 3 };
        if (Object.prototype.hasOwnProperty.call(choiceIdxMap, upper)) {
            const card = document.getElementById('cnmQCard_' + curQ.id);
            if (card) {
                const radios = card.querySelectorAll('.cnm-rise-choice-radio');
                const targetRadio = radios[choiceIdxMap[upper]];
                if (targetRadio) {
                    e.preventDefault();
                    targetRadio.checked = true;
                    targetRadio.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            return;
        }

        if (upper === 'M') {
            e.preventDefault();
            markForReviewAndNext();
        } else if (upper === 'C' || upper === 'X' || key === 'Backspace' || key === 'Delete') {
            e.preventDefault();
            const card = document.getElementById('cnmQCard_' + curQ.id);
            const clrBtn = card ? card.querySelector('.cnm-rise-clear-btn') : null;
            if (clrBtn) clrBtn.click();
        } else if (upper === 'S' || key === 'ArrowRight') {
            if (currentIndex < totalCount - 1) {
                e.preventDefault();
                showQuestion(currentIndex + 1);
            }
        } else if (key === 'ArrowLeft') {
            if (currentIndex > 0) {
                e.preventDefault();
                showQuestion(currentIndex - 1);
            }
        }
    });

    // Initial render
    showQuestion(0);
    updateStats();
})();

(function() {
    const root = document.getElementById('cnm-rise-exam-plan-root');
    if (!root) return;
    const epBoot = (function(){var el=document.getElementById('cnmRiseExamPlanBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();

    const studentId = parseInt(root.getAttribute('data-student-id'), 10) || 0;
    let planVersion = parseInt(root.getAttribute('data-plan-version'), 10) || 1;
    const examType = root.getAttribute('data-exam-type') || 'JEE';
    const isParent = !!epBoot.isParent;

    // -------------------------------------------------------------------------
    // 1. Logistics Checklist Saving & Version-Guarded Draft Persistence
    // -------------------------------------------------------------------------
    const saveLogisticsBtn = document.getElementById('cnmSaveLogisticsBtn');
    const logisticsStatus = document.getElementById('cnmLogisticsStatus');
    const checklistStorageKey = 'cnm_rise_checklist_' + studentId + '_' + examType;
    const logisticsCheckboxes = document.querySelectorAll('.cnm-logistics-item-chk');
    let pendingLogisticsActionId = null;

    // Only restore unsaved local draft if its planVersion matches current server planVersion (never overwrite newer server state)
    try {
        const savedChecklist = localStorage.getItem(checklistStorageKey);
        if (savedChecklist) {
            const parsed = JSON.parse(savedChecklist);
            if (parsed && parsed.dirty === true && parseInt(parsed.version, 10) === planVersion && parsed.items && typeof parsed.items === 'object') {
                logisticsCheckboxes.forEach(chk => {
                    const id = chk.getAttribute('data-id');
                    if (id && parsed.items[id] !== undefined) {
                        chk.checked = !!parsed.items[id];
                        const label = chk.closest('label');
                        const text = label ? label.querySelector('.cnm-rise-chk-text') : null;
                        if (text) {
                            text.classList.toggle('checked-item', chk.checked);
                        }
                    }
                });
            }
        }
    } catch(e) {}

    logisticsCheckboxes.forEach(chk => {
        chk.addEventListener('change', function() {
            if (isParent) return;
            pendingLogisticsActionId = null;
            const state = {};
            logisticsCheckboxes.forEach(c => {
                const id = c.getAttribute('data-id');
                if (id) state[id] = c.checked;
            });
            try { localStorage.setItem(checklistStorageKey, JSON.stringify({ version: planVersion, dirty: true, items: state })); } catch(e) {}
            const label = chk.closest('label');
            const text = label ? label.querySelector('.cnm-rise-chk-text') : null;
            if (text) {
                text.classList.toggle('checked-item', chk.checked);
            }
        });
    });

    if (saveLogisticsBtn && !isParent) {
        saveLogisticsBtn.addEventListener('click', async function() {
            const checkboxes = document.querySelectorAll('.cnm-logistics-item-chk');
            const checklist = [];
            checkboxes.forEach(chk => {
                checklist.push({
                    id: chk.getAttribute('data-id'),
                    label: chk.closest('label').querySelector('.cnm-rise-chk-text').textContent.trim(),
                    checked: chk.checked,
                    category: chk.getAttribute('data-category') || 'logistics'
                });
            });

            saveLogisticsBtn.disabled = true;
            if (logisticsStatus) logisticsStatus.textContent = 'Saving checklist...';

            if (!pendingLogisticsActionId) {
                pendingLogisticsActionId = 'log_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
            }
            const actionId = pendingLogisticsActionId;

            const headers = {
                'Content-Type': 'application/json',
                'X-Action-ID': actionId,
                'X-Expected-Revision': planVersion.toString()
            };
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
            }

            try {
                const res = await fetch('/wp-json/cnm-dashboard/v1/rise/exam-plan/logistics', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: studentId,
                        exam_type: examType,
                        checklist: checklist
                    })
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    pendingLogisticsActionId = null;
                    if (logisticsStatus) {
                        logisticsStatus.style.color = '#4ECDC4';
                        logisticsStatus.textContent = 'Checklist saved successfully.';
                    }
                    if (data.data && data.data.plan && data.data.plan.version !== undefined) {
                        planVersion = parseInt(data.data.plan.version, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    try { localStorage.removeItem(checklistStorageKey); } catch(e) {}
                } else if (res.status === 409) {
                    const serverVer = (data && data.data && (data.data.current_version || (data.data.plan && data.data.plan.version)));
                    if (serverVer !== undefined && serverVer !== null) {
                        planVersion = parseInt(serverVer, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    pendingLogisticsActionId = null;
                    if (logisticsStatus) {
                        logisticsStatus.style.color = '#F59E0B';
                        logisticsStatus.textContent = 'Plan was updated in another tab (synced to v' + planVersion + '). Click Save again to apply.';
                    }
                } else {
                    if (logisticsStatus) {
                        logisticsStatus.style.color = '#FF6B6B';
                        logisticsStatus.textContent = (data && data.message) ? data.message : 'Error saving checklist.';
                    }
                }
            } catch (err) {
                if (logisticsStatus) {
                    logisticsStatus.style.color = '#FF6B6B';
                    logisticsStatus.textContent = 'Network error saving checklist.';
                }
            } finally {
                saveLogisticsBtn.disabled = false;
            }
        });
    }

    // -------------------------------------------------------------------------
    // 2. Interactive 4-4-4-4 Box Breathing Widget with Pause & Exit Controls
    // -------------------------------------------------------------------------
    const orb = document.getElementById('cnmBreathingOrb');
    const phaseEl = document.getElementById('cnmOrbPhase');
    const countEl = document.getElementById('cnmOrbCount');
    const startBreathingBtn = document.getElementById('cnmStartBreathingBtn');
    const pauseBreathingBtn = document.getElementById('cnmPauseBreathingBtn');
    const exitBreathingBtn = document.getElementById('cnmExitBreathingBtn');

    let breathingInterval = null;
    let breathingPhase = 0; // 0: inhale, 1: hold_full, 2: exhale, 3: hold_empty
    let secondsLeft = 4;
    let isPaused = false;

    const phases = [
        { name: 'Inhale Slowly', class: 'phase-inhale' },
        { name: 'Hold Full', class: 'phase-hold' },
        { name: 'Exhale Steadily', class: 'phase-exhale' },
        { name: 'Hold Empty', class: 'phase-hold-empty' }
    ];

    function updateBreathingDisplay() {
        if (!phaseEl || !countEl || !orb) return;
        const cur = phases[breathingPhase];
        phaseEl.textContent = cur.name;
        countEl.textContent = secondsLeft + 's';

        orb.className = 'cnm-rise-breathing-orb ' + cur.class;
    }

    function tickBreathing() {
        if (isPaused) return;

        secondsLeft--;
        if (secondsLeft <= 0) {
            breathingPhase = (breathingPhase + 1) % 4;
            secondsLeft = 4;
        }
        updateBreathingDisplay();
    }

    if (startBreathingBtn) {
        startBreathingBtn.addEventListener('click', function() {
            if (isPaused) {
                isPaused = false;
                startBreathingBtn.style.display = 'none';
                pauseBreathingBtn.style.display = 'inline-flex';
                return;
            }

            breathingPhase = 0;
            secondsLeft = 4;
            isPaused = false;
            updateBreathingDisplay();

            clearInterval(breathingInterval);
            breathingInterval = setInterval(tickBreathing, 1000);

            startBreathingBtn.style.display = 'none';
            pauseBreathingBtn.style.display = 'inline-flex';
            exitBreathingBtn.style.display = 'inline-flex';
        });
    }

    if (pauseBreathingBtn) {
        pauseBreathingBtn.addEventListener('click', function() {
            isPaused = true;
            if (phaseEl) phaseEl.textContent = 'Paused';
            pauseBreathingBtn.style.display = 'none';
            startBreathingBtn.textContent = 'Resume Breathing';
            startBreathingBtn.style.display = 'inline-flex';
        });
    }

    if (exitBreathingBtn) {
        exitBreathingBtn.addEventListener('click', function() {
            clearInterval(breathingInterval);
            breathingInterval = null;
            isPaused = false;
            breathingPhase = 0;
            secondsLeft = 4;

            if (phaseEl) phaseEl.textContent = 'Ready';
            if (countEl) countEl.textContent = '4s';
            if (orb) orb.className = 'cnm-rise-breathing-orb';

            startBreathingBtn.textContent = 'Start Breathing Sequence';
            startBreathingBtn.style.display = 'inline-flex';
            pauseBreathingBtn.style.display = 'none';
            exitBreathingBtn.style.display = 'none';
        });
    }

    // -------------------------------------------------------------------------
    // 3. Solution Reveal for Active Recall Cards
    // -------------------------------------------------------------------------
    document.querySelectorAll('.cnm-toggle-solution-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const targetId = btn.getAttribute('data-target');
            const target = document.getElementById(targetId);
            if (!target) return;

            if (target.style.display === 'none' || target.style.display === '') {
                target.style.display = 'block';
                btn.textContent = 'Hide Solution';
            } else {
                target.style.display = 'none';
                btn.textContent = 'Reveal Solution';
            }
        });
    });

    // -------------------------------------------------------------------------
    // 4. REFOCUS Planner Handoff Form
    // -------------------------------------------------------------------------
    const handoffBtn = document.getElementById('cnmSubmitHandoffBtn');
    const handoffStatus = document.getElementById('cnmHandoffStatus');
    const handoffTitle = document.getElementById('cnmHandoffTitle');
    const handoffFocus = document.getElementById('cnmHandoffFocus');
    const handoffDate = document.getElementById('cnmHandoffDate');
    const tasksList = document.getElementById('cnmLinkedTasksList');
    const emptyTasks = document.getElementById('cnmEmptyTasksState');

    if (handoffBtn && !isParent) {
        handoffBtn.addEventListener('click', async function() {
            const title = handoffTitle ? handoffTitle.value.trim() : '';
            if (!title) {
                if (handoffStatus) {
                    handoffStatus.style.color = '#FF6B6B';
                    handoffStatus.textContent = 'Task title is required.';
                }
                return;
            }

            const focus = handoffFocus ? handoffFocus.value : 'General Exam Prep';
            const targetDate = handoffDate ? handoffDate.value : '';

            handoffBtn.disabled = true;
            if (handoffStatus) handoffStatus.textContent = 'Scheduling in REFOCUS planner...';

            const handoffKey = title + '|' + focus + '|' + targetDate;
            if (!handoffBtn.dataset.pendingActionId || handoffBtn.dataset.pendingKey !== handoffKey) {
                handoffBtn.dataset.pendingKey = handoffKey;
                handoffBtn.dataset.pendingActionId = 'tsk_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
            }
            const actionId = handoffBtn.dataset.pendingActionId;

            const headers = {
                'Content-Type': 'application/json',
                'X-Action-ID': actionId,
                'X-Expected-Revision': planVersion.toString()
            };
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
            }

            try {
                const res = await fetch('/wp-json/cnm-dashboard/v1/rise/exam-plan/planner-handoff', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: studentId,
                        exam_type: examType,
                        task: {
                            title: title,
                            focus_area: focus,
                            target_date: targetDate
                        }
                    })
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    delete handoffBtn.dataset.pendingActionId;
                    delete handoffBtn.dataset.pendingKey;
                    if (handoffStatus) {
                        handoffStatus.style.color = '#4ECDC4';
                        handoffStatus.textContent = 'Scheduled in REFOCUS planner!';
                    }
                    if (handoffTitle) handoffTitle.value = '';

                    if (data.data && data.data.plan && data.data.plan.version !== undefined) {
                        planVersion = parseInt(data.data.plan.version, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }

                    // Dynamically prepend new task to list using safe DOM nodes (no innerHTML interpolation)
                    if (emptyTasks) emptyTasks.style.display = 'none';
                    if (tasksList && data.data && data.data.task) {
                        const t = data.data.task;
                        const item = document.createElement('div');
                        item.className = 'cnm-rise-task-item';
                        item.id = 'task_' + String(t.task_id || '');

                        const mainDiv = document.createElement('div');
                        mainDiv.className = 'cnm-rise-task-main';

                        const bullet = document.createElement('span');
                        bullet.className = 'cnm-rise-task-bullet';
                        bullet.textContent = '\u2713';

                        const textWrap = document.createElement('div');
                        const titleStrong = document.createElement('strong');
                        titleStrong.textContent = String(t.title || '');
                        const hintDiv = document.createElement('div');
                        hintDiv.className = 'cnm-rise-subtle-hint';
                        hintDiv.textContent = 'Focus: ' + String(t.focus_area || '') + ' \u00b7 Target Date: ' + String(t.target_date || '');

                        textWrap.appendChild(titleStrong);
                        textWrap.appendChild(hintDiv);
                        mainDiv.appendChild(bullet);
                        mainDiv.appendChild(textWrap);

                        const pill = document.createElement('span');
                        pill.className = 'cnm-rise-type-pill';
                        pill.textContent = 'REFOCUS Planner';

                        item.appendChild(mainDiv);
                        item.appendChild(pill);
                        tasksList.insertBefore(item, tasksList.firstChild);
                    }
                } else if (res.status === 409) {
                    const serverVer = (data && data.data && (data.data.current_version || (data.data.plan && data.data.plan.version)));
                    if (serverVer !== undefined && serverVer !== null) {
                        planVersion = parseInt(serverVer, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    delete handoffBtn.dataset.pendingActionId;
                    if (handoffStatus) {
                        handoffStatus.style.color = '#F59E0B';
                        handoffStatus.textContent = 'Plan was updated in another tab (synced to v' + planVersion + '). Click Schedule again to apply.';
                    }
                } else {
                    if (handoffStatus) {
                        handoffStatus.style.color = '#FF6B6B';
                        handoffStatus.textContent = (data && data.message) ? data.message : 'Error scheduling planner task.';
                    }
                }
            } catch (err) {
                if (handoffStatus) {
                    handoffStatus.style.color = '#FF6B6B';
                    handoffStatus.textContent = 'Network error scheduling task.';
                }
            } finally {
                handoffBtn.disabled = false;
            }
        });
    }

    // -------------------------------------------------------------------------
    // 5. Interactive 180-Minute 3-Round Time Allocator
    // -------------------------------------------------------------------------
    const r1Slider = document.getElementById('cnmRound1Slider');
    const r2Slider = document.getElementById('cnmRound2Slider');
    const r1Readout = document.getElementById('cnmRound1Readout');
    const r2Readout = document.getElementById('cnmRound2Readout');
    const r3Readout = document.getElementById('cnmRound3Readout');
    const r3Display = document.getElementById('cnmRound3Display');
    const r1Bar = document.getElementById('cnmRound1Bar');
    const r2Bar = document.getElementById('cnmRound2Bar');
    const r3Bar = document.getElementById('cnmRound3Bar');
    const bufferStatusEl = document.getElementById('cnmRoundBufferStatus');

    function updateThreeRoundBudget(changedSlider) {
        if (!r1Slider || !r2Slider) return;
        let r1 = parseInt(r1Slider.value, 10) || 55;
        let r2 = parseInt(r2Slider.value, 10) || 85;
        if (r1 + r2 > 170) {
            if (changedSlider === 'r1') {
                r2 = 170 - r1;
                r2Slider.value = String(r2);
            } else {
                r1 = 170 - r2;
                r1Slider.value = String(r1);
            }
        }
        const r3 = Math.max(10, 180 - r1 - r2);
        if (r1Readout) r1Readout.textContent = r1 + 'm';
        if (r2Readout) r2Readout.textContent = r2 + 'm';
        if (r3Readout) r3Readout.textContent = r3 + 'm';
        if (r3Display) r3Display.textContent = r3 + ' mins reserved';

        if (r1Bar) {
            r1Bar.style.width = ((r1 / 180) * 100).toFixed(1) + '%';
            r1Bar.textContent = 'R1: ' + r1 + 'm';
        }
        if (r2Bar) {
            r2Bar.style.width = ((r2 / 180) * 100).toFixed(1) + '%';
            r2Bar.textContent = 'R2: ' + r2 + 'm';
        }
        if (r3Bar) {
            r3Bar.style.width = ((r3 / 180) * 100).toFixed(1) + '%';
            r3Bar.textContent = 'R3: ' + r3 + 'm';
        }
        if (bufferStatusEl) {
            if (r3 < 20) {
                bufferStatusEl.style.color = '#F59E0B';
                bufferStatusEl.textContent = 'Tight ' + r3 + 'm buffer — leave at least 20m for verification & mark checks.';
            } else {
                bufferStatusEl.style.color = '#4ECDC4';
                bufferStatusEl.textContent = 'Healthy ' + r3 + 'm verification buffer locked.';
            }
        }
    }

    const threeRoundKey = 'cnm_rise_three_round_budget_' + studentId + '_' + examType;
    const guardrailsKey = 'cnm_rise_guardrails_' + studentId + '_' + examType;
    const serverTactical = epBoot.serverTactical || {};
    const guardrailChecks = Array.from(document.querySelectorAll('.cnm-rise-guardrail-chk'));
    let tacticalSaveTimer = null;
    let pendingTacticalActionId = null;

    function collectThreeRoundBudget() {
        const r1 = r1Slider ? (parseInt(r1Slider.value, 10) || 55) : 55;
        const r2 = r2Slider ? (parseInt(r2Slider.value, 10) || 85) : 85;
        const r3 = Math.max(10, 180 - r1 - r2);
        return { r1: r1, r2: r2, r3: r3 };
    }

    function collectGuardrails() {
        const out = {};
        guardrailChecks.forEach(chk => {
            const gid = chk.getAttribute('data-guardrail-id');
            if (gid) out[gid] = !!chk.checked;
        });
        return out;
    }

    function collectReadinessChecklist() {
        const out = {};
        document.querySelectorAll('.cnm-rise-bio-chk').forEach(chk => {
            const rid = chk.getAttribute('data-readiness-id');
            if (rid) out[rid] = !!chk.checked;
        });
        return out;
    }

    async function syncTacticalStateToServer(immediate) {
        if (isParent) return;
        const runSync = async () => {
            if (!pendingTacticalActionId) {
                pendingTacticalActionId = 'tac_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
            }
            const actionId = pendingTacticalActionId;
            const headers = {
                'Content-Type': 'application/json',
                'X-Action-ID': actionId,
                'X-Expected-Revision': planVersion.toString()
            };
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
            }
            try {
                const res = await fetch('/wp-json/cnm-dashboard/v1/rise/exam-plan/tactical-state', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: studentId,
                        exam_type: examType,
                        three_round_budget: collectThreeRoundBudget(),
                        guardrails: collectGuardrails(),
                        readiness_checklist: collectReadinessChecklist(),
                        action_id: actionId,
                        expected_revision: planVersion
                    })
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.status === 'success') {
                    pendingTacticalActionId = null;
                    if (data.data && data.data.plan && data.data.plan.version !== undefined) {
                        planVersion = parseInt(data.data.plan.version, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                } else if (res.status === 409) {
                    const serverVer = (data && data.data && (data.data.current_version || (data.data.plan && data.data.plan.version)));
                    if (serverVer !== undefined && serverVer !== null) {
                        planVersion = parseInt(serverVer, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    pendingTacticalActionId = null;
                }
            } catch (e) {
                // Keep versioned localStorage draft for offline/retry fallback
            }
        };
        if (tacticalSaveTimer) clearTimeout(tacticalSaveTimer);
        if (immediate) {
            runSync();
        } else {
            tacticalSaveTimer = setTimeout(runSync, 350);
        }
    }

    function persistThreeRound() {
        if (isParent || !r1Slider || !r2Slider) return;
        pendingTacticalActionId = null;
        try {
            localStorage.setItem(threeRoundKey, JSON.stringify({
                version: planVersion,
                r1: parseInt(r1Slider.value, 10) || 55,
                r2: parseInt(r2Slider.value, 10) || 85
            }));
        } catch(e) {}
        syncTacticalStateToServer(false);
    }

    if (r1Slider && r2Slider) {
        const srvBudget = (serverTactical && serverTactical.three_round_budget) ? serverTactical.three_round_budget : null;
        if (srvBudget && srvBudget.r1 && srvBudget.r2) {
            r1Slider.value = String(srvBudget.r1);
            r2Slider.value = String(srvBudget.r2);
        } else if (!isParent) {
            try {
                const savedThreeRound = localStorage.getItem(threeRoundKey);
                if (savedThreeRound) {
                    const parsed = JSON.parse(savedThreeRound);
                    if (parsed && parsed.r1 && parsed.r2 && (parsed.version === undefined || parseInt(parsed.version, 10) === planVersion)) {
                        r1Slider.value = String(parsed.r1);
                        r2Slider.value = String(parsed.r2);
                    }
                }
            } catch(e) {}
        }

        const srvGuard = (serverTactical && serverTactical.guardrails) ? serverTactical.guardrails : null;
        let fallbackGuard = null;
        if (!srvGuard || Object.keys(srvGuard).length === 0) {
            try {
                const rawGuard = localStorage.getItem(guardrailsKey);
                if (rawGuard) {
                    const parsedGuard = JSON.parse(rawGuard);
                    if (parsedGuard && (parsedGuard.version === undefined || parseInt(parsedGuard.version, 10) === planVersion)) {
                        fallbackGuard = parsedGuard.items || parsedGuard;
                    }
                }
            } catch(e) {}
        }
        guardrailChecks.forEach(chk => {
            const gid = chk.getAttribute('data-guardrail-id');
            if (gid && srvGuard && srvGuard[gid] !== undefined) {
                chk.checked = !!srvGuard[gid];
            } else if (gid && fallbackGuard && fallbackGuard[gid] !== undefined) {
                chk.checked = !!fallbackGuard[gid];
            }
            chk.addEventListener('change', function() {
                if (isParent) return;
                pendingTacticalActionId = null;
                try { localStorage.setItem(guardrailsKey, JSON.stringify({ version: planVersion, items: collectGuardrails() })); } catch(e) {}
                syncTacticalStateToServer(true);
            });
        });

        r1Slider.addEventListener('input', () => {
            if (isParent) return;
            updateThreeRoundBudget('r1');
            persistThreeRound();
        });
        r2Slider.addEventListener('input', () => {
            if (isParent) return;
            updateThreeRoundBudget('r2');
            persistThreeRound();
        });
        document.querySelectorAll('.cnm-round-preset-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                if (isParent) return;
                document.querySelectorAll('.cnm-round-preset-btn').forEach(b => b.classList.remove('is-selected'));
                this.classList.add('is-selected');
                r1Slider.value = this.getAttribute('data-r1') || '55';
                r2Slider.value = this.getAttribute('data-r2') || '85';
                updateThreeRoundBudget('preset');
                persistThreeRound();
            });
        });
        updateThreeRoundBudget('init');
    }

    // -------------------------------------------------------------------------
    // 6. 60-Second Pre-Exam Tactical Box-Breathing Overlay
    // -------------------------------------------------------------------------
    const openTacticalBtn = document.getElementById('cnmOpenTacticalBreathingBtn');
    const tacticalModal = document.getElementById('cnmPreExamBreathingModal');
    const tacticalOrb = document.getElementById('cnmTacticalOrb');
    const tacticalPhaseEl = document.getElementById('cnmTacticalPhase');
    const tacticalSecEl = document.getElementById('cnmTacticalPhaseSec');
    const tacticalRemEl = document.getElementById('cnmTacticalRemainingLabel');
    const tacticalPauseBtn = document.getElementById('cnmTacticalPauseBtn');
    const tacticalCloseBtn = document.getElementById('cnmTacticalCloseBtn');

    if (openTacticalBtn && tacticalModal && !isParent) {
        let tacTimer = null;
        let tacTotalLeft = 60;
        let tacPaused = false;
        const tacSteps = [
            { label: 'Breathe In', cls: 'phase-in' },
            { label: 'Hold Steady', cls: 'phase-hold' },
            { label: 'Breathe Out', cls: 'phase-out' },
            { label: 'Hold Empty', cls: 'phase-rest' }
        ];
        let tacStepIdx = 0;
        let tacStepSec = 4;

        function renderTacticalState() {
            const st = tacSteps[tacStepIdx];
            if (tacticalPhaseEl) tacticalPhaseEl.textContent = tacPaused ? 'Paused' : st.label;
            if (tacticalSecEl) tacticalSecEl.textContent = tacStepSec + 's';
            if (tacticalOrb) tacticalOrb.className = 'cnm-rise-tactical-orb ' + (tacPaused ? '' : st.cls);
            if (tacticalRemEl) {
                tacticalRemEl.textContent = tacTotalLeft > 0
                    ? (tacTotalLeft + 's remaining in protocol')
                    : 'Protocol Complete — Enter Paper Calm & Sharp';
            }
        }

        function stopTacticalProtocol() {
            clearInterval(tacTimer);
            tacTimer = null;
            tacticalModal.classList.remove('is-open');
            if (openTacticalBtn) openTacticalBtn.focus();
        }

        openTacticalBtn.addEventListener('click', function() {
            // Stop inline breathing timer if running so two timers never run simultaneously
            if (exitBreathingBtn && exitBreathingBtn.style.display !== 'none') {
                exitBreathingBtn.click();
            }
            tacTotalLeft = 60;
            tacPaused = false;
            tacStepIdx = 0;
            tacStepSec = 4;
            if (tacticalPauseBtn) tacticalPauseBtn.textContent = 'Pause';
            tacticalModal.classList.add('is-open');
            renderTacticalState();
            if (tacticalCloseBtn) tacticalCloseBtn.focus();
            clearInterval(tacTimer);
            tacTimer = setInterval(function() {
                if (tacPaused) return;
                if (tacTotalLeft <= 0) {
                    clearInterval(tacTimer);
                    tacTimer = null;
                    renderTacticalState();
                    return;
                }
                tacTotalLeft--;
                tacStepSec--;
                if (tacStepSec <= 0) {
                    tacStepIdx = (tacStepIdx + 1) % 4;
                    tacStepSec = 4;
                }
                renderTacticalState();
            }, 1000);
        });

        if (tacticalPauseBtn) {
            tacticalPauseBtn.addEventListener('click', function() {
                tacPaused = !tacPaused;
                tacticalPauseBtn.textContent = tacPaused ? 'Resume' : 'Pause';
                renderTacticalState();
            });
        }
        if (tacticalCloseBtn) {
            tacticalCloseBtn.addEventListener('click', stopTacticalProtocol);
        }
        tacticalModal.addEventListener('click', function(e) {
            if (e.target === tacticalModal) stopTacticalProtocol();
        });
        document.addEventListener('keydown', function(e) {
            if (!tacticalModal.classList.contains('is-open')) return;
            if (e.key === 'Escape') {
                stopTacticalProtocol();
            } else if (e.key === 'Tab') {
                const focusables = tacticalModal.querySelectorAll('button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        });
    }

    // -------------------------------------------------------------------------
    // 7. Exam-Day Biological & Tactical Readiness Checklist (localStorage)
    // -------------------------------------------------------------------------
    const bioCard = document.getElementById('cnmExamDayReadinessCard');
    if (bioCard) {
        const bioStorageKey = 'cnm_rise_exam_day_readiness_v1_' + studentId;
        const bioChecks = Array.from(bioCard.querySelectorAll('.cnm-rise-bio-chk'));
        const bioRingCircle = document.getElementById('cnmExamReadinessRingCircle');
        const bioPctEl = document.getElementById('cnmExamReadinessPct');
        const bioCountEl = document.getElementById('cnmExamReadinessCount');
        const bioStatusEl = document.getElementById('cnmExamReadinessStatus');
        const bioResetBtn = document.getElementById('cnmExamReadinessResetBtn');
        const ringCirc = 263.89;

        function loadBioState() {
            try {
                const raw = localStorage.getItem(bioStorageKey);
                return raw ? JSON.parse(raw) : {};
            } catch (e) {
                return {};
            }
        }

        function saveBioState(state) {
            try {
                localStorage.setItem(bioStorageKey, JSON.stringify(state));
            } catch (e) {}
        }

        function renderBioRing() {
            const total = bioChecks.length || 5;
            let checked = 0;
            bioChecks.forEach(chk => {
                const label = chk.closest('.cnm-rise-bio-item');
                if (chk.checked) {
                    checked++;
                    if (label) label.classList.add('is-checked');
                } else if (label) {
                    label.classList.remove('is-checked');
                }
            });
            const pct = Math.round((checked / total) * 100);
            const offset = ringCirc * (1 - checked / total);
            if (bioRingCircle) {
                bioRingCircle.style.strokeDashoffset = offset.toFixed(2);
                bioRingCircle.style.stroke = checked === total ? '#34D399' : (checked >= 3 ? '#F2B84B' : '#4ECDC4');
            }
            if (bioPctEl) bioPctEl.textContent = pct + '%';
            if (bioCountEl) bioCountEl.textContent = checked + ' / ' + total;
            if (bioStatusEl && !isParent) {
                bioStatusEl.textContent = checked === total
                    ? 'All 5 exam-hall protocols calibrated.'
                    : (checked === 0
                        ? 'Tap completed pillars below to calibrate readiness'
                        : (total - checked) + ' remaining pillar(s) to lock protocol');
            }
        }

        const srvReadiness = (serverTactical && serverTactical.readiness_checklist && Object.keys(serverTactical.readiness_checklist).length > 0)
            ? serverTactical.readiness_checklist
            : null;
        const initialBioState = srvReadiness || loadBioState();
        bioChecks.forEach(chk => {
            const id = chk.getAttribute('data-readiness-id');
            if (id && initialBioState && initialBioState[id] === true) {
                chk.checked = true;
            }
            chk.addEventListener('change', function() {
                if (isParent) {
                    chk.checked = !!(initialBioState && initialBioState[id]);
                    return;
                }
                pendingTacticalActionId = null;
                const nextState = {};
                bioChecks.forEach(c => {
                    const cid = c.getAttribute('data-readiness-id');
                    if (cid) nextState[cid] = !!c.checked;
                });
                saveBioState(nextState);
                renderBioRing();
                syncTacticalStateToServer(true);
            });
        });

        if (bioResetBtn && !isParent) {
            bioResetBtn.addEventListener('click', function() {
                pendingTacticalActionId = null;
                bioChecks.forEach(c => { c.checked = false; });
                saveBioState({});
                renderBioRing();
                syncTacticalStateToServer(true);
            });
        }

        renderBioRing();
    }

})();

(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-results-root');
    if (!root) return;
    const rsBoot = (function(){var el=document.getElementById('cnmRiseResultsBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();

    const uid = root.dataset.uid;
    let version = parseInt(root.dataset.version || '1', 10);
    const saveBtn = document.getElementById('cnmSaveDebriefBtn');
    const statusEl = document.getElementById('cnmDebriefStatus');

    // Range badges live sync
    const pressRange = document.getElementById('cnmPressureRange');
    const pressBadge = document.getElementById('cnmPressureBadge');
    if (pressRange && pressBadge) {
        pressRange.addEventListener('input', () => {
            pressBadge.textContent = pressRange.value + ' / 5';
        });
    }

    const focusRange = document.getElementById('cnmFocusRange');
    const focusBadge = document.getElementById('cnmFocusBadge');
    if (focusRange && focusBadge) {
        focusRange.addEventListener('input', () => {
            focusBadge.textContent = focusRange.value + ' / 5';
        });
    }

    // Radio chips highlight
    document.querySelectorAll('.cnm-rise-chip-label').forEach(label => {
        label.addEventListener('click', function() {
            document.querySelectorAll('.cnm-rise-chip-label').forEach(l => l.classList.remove('selected'));
            this.classList.add('selected');
        });
    });

    if (saveBtn) {
        saveBtn.addEventListener('click', async function() {
            saveBtn.disabled = true;
            statusEl.textContent = 'Saving debrief...';
            statusEl.style.color = '#F2B84B';

            const form = document.getElementById('cnmDebriefForm');
            const pacingInput = form.querySelector('input[name="pacing_reflection"]:checked');
            const reflection = {
                pressure_rating: parseInt(pressRange.value, 10),
                focus_rating: parseInt(focusRange.value, 10),
                pacing_reflection: pacingInput ? pacingInput.value : 'balanced',
                worked_notes: document.getElementById('cnmWorkedNotes').value,
                blocker_notes: document.getElementById('cnmBlockerNotes').value
            };

            const actionId = 'act_deb_' + uid + '_' + Date.now();
            try {
                const restUrl = (window.wpApiSettings && window.wpApiSettings.root) ?
                    window.wpApiSettings.root + 'cnm-dashboard/v1/rise/rehearsal/' + encodeURIComponent(uid) + '/debrief' :
                    '/wp-json/cnm-dashboard/v1/rise/rehearsal/' + encodeURIComponent(uid) + '/debrief';

                const headers = {
                    'Content-Type': 'application/json',
                    'X-Action-ID': actionId,
                    'X-Expected-Revision': String(version)
                };
                if (window.wpApiSettings && window.wpApiSettings.nonce) {
                    headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
                }

                const res = await fetch(restUrl, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        reflection: reflection,
                        action_id: actionId,
                        expected_revision: version
                    })
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Failed to save debrief.');
                }

                if (data.data && data.data.rehearsal && data.data.rehearsal.version) {
                    version = data.data.rehearsal.version;
                }

                statusEl.textContent = 'Debrief reflection saved successfully.';
                statusEl.style.color = '#10B981';
            } catch (err) {
                statusEl.textContent = err.message || 'Error saving debrief.';
                statusEl.style.color = '#F43F5E';
            } finally {
                saveBtn.disabled = false;
            }
        });
    }

    // Shareable Rehearsal Performance Debrief Card (1080x1080 PNG + Copy; scored outcomes only)
    const debriefExportBtn = document.getElementById('cnmExportRiseDebriefBtn');
    const debriefModal = document.getElementById('cnmRiseDebriefModal');
    const debriefCanvas = document.getElementById('cnmRiseDebriefCanvas');
    const debriefDownloadBtn = document.getElementById('cnmDownloadRiseDebriefPngBtn');
    const debriefCopyBtn = document.getElementById('cnmCopyRiseDebriefBtn');
    const debriefCloseBtn = document.getElementById('cnmCloseRiseDebriefModalBtn');
    const debriefStatusEl = document.getElementById('cnmRiseDebriefCopyStatus');
    const debriefData = rsBoot.debriefCardPayload || {};

    function drawRoundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function renderDebriefCanvas() {
        if (!debriefCanvas || !debriefCanvas.getContext) return;
        const ctx = debriefCanvas.getContext('2d');
        const W = 1080, H = 1080;

        ctx.fillStyle = '#070E1B';
        ctx.fillRect(0, 0, W, H);

        const g1 = ctx.createRadialGradient(920, 140, 20, 920, 140, 520);
        g1.addColorStop(0, 'rgba(242, 184, 75, 0.22)');
        g1.addColorStop(1, 'rgba(7, 14, 27, 0)');
        ctx.fillStyle = g1;
        ctx.fillRect(0, 0, W, H);

        const g2 = ctx.createRadialGradient(160, 920, 20, 160, 920, 480);
        g2.addColorStop(0, 'rgba(78, 205, 196, 0.16)');
        g2.addColorStop(1, 'rgba(7, 14, 27, 0)');
        ctx.fillStyle = g2;
        ctx.fillRect(0, 0, W, H);

        drawRoundRect(ctx, 48, 48, W - 96, H - 96, 36);
        ctx.fillStyle = 'rgba(17, 26, 43, 0.92)';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.35)';
        ctx.stroke();

        const _t = (str) => (window.CNM_I18N && window.CNM_I18N.t ? window.CNM_I18N.t(str) : str);

        ctx.fillStyle = '#F2B84B';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('CNM OPERATING SYSTEM  ·  RISE PERFORMANCE LAB'), 96, 126);

        drawRoundRect(ctx, 840, 92, 144, 48, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.16)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.45)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '800 22px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(_t(String(debriefData.exam_type || 'JEE')), 912, 124);
        ctx.textAlign = 'left';

        ctx.fillStyle = '#F8FAFC';
        ctx.font = '800 44px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.title || 'Rehearsal Debrief').slice(0, 34)), 96, 204);

        ctx.fillStyle = '#94A3B8';
        ctx.font = '600 24px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.attempts_label || 'Verified Results')) + '  ·  ' + String(debriefData.pace_text || ''), 96, 248);

        const cardY = 300, cardH = 220, cardW = 426;
        drawRoundRect(ctx, 96, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('FINAL SCORE'), 132, cardY + 58);
        ctx.fillStyle = '#F2B84B';
        ctx.font = '800 44px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.score_text || '—'), 132, cardY + 134);
        ctx.fillStyle = '#CBD5E1';
        ctx.font = '600 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Server-graded outcome'), 132, cardY + 180);

        drawRoundRect(ctx, 558, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('ATTEMPT ACCURACY'), 594, cardY + 58);
        ctx.fillStyle = '#4ECDC4';
        ctx.font = '800 54px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.accuracy_text || '—'), 594, cardY + 136);
        ctx.fillStyle = '#CBD5E1';
        ctx.font = '600 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Precision on attempted items'), 594, cardY + 180);

        drawRoundRect(ctx, 96, 560, 888, 164, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(78, 205, 196, 0.36)';
        ctx.stroke();
        ctx.fillStyle = '#7DD3FC';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('QUADRANT EXECUTION ZONE'), 132, 616);
        ctx.fillStyle = '#F8FAFC';
        ctx.font = '800 44px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.quadrant_zone || 'Execution Baseline')), 132, 682);

        drawRoundRect(ctx, 96, 756, 888, 164, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.11)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.42)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('RECOVERABLE MARKS POTENTIAL'), 132, 812);
        ctx.fillStyle = '#34D399';
        ctx.font = '800 50px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.recoverable_text || '+0 Marks'), 132, 878);

        ctx.fillStyle = '#64748B';
        ctx.font = '600 20px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Objective Scored Outcomes Only · Private Self-Reflection Redacted · CNM Student OS'), 96, 984);
    }

    function openDebriefModal() {
        if (!debriefModal) return;
        renderDebriefCanvas();
        if (debriefStatusEl) debriefStatusEl.textContent = '';
        debriefModal.classList.add('is-open');
    }

    function closeDebriefModal() {
        if (debriefModal) debriefModal.classList.remove('is-open');
    }

    if (debriefExportBtn && debriefModal) {
        debriefExportBtn.addEventListener('click', openDebriefModal);
    }
    if (debriefCloseBtn) {
        debriefCloseBtn.addEventListener('click', closeDebriefModal);
    }
    if (debriefModal) {
        debriefModal.addEventListener('click', function(e) {
            if (e.target === debriefModal) closeDebriefModal();
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && debriefModal.classList.contains('is-open')) {
                closeDebriefModal();
            }
        });
    }
    if (debriefDownloadBtn && debriefCanvas) {
        debriefDownloadBtn.addEventListener('click', function() {
            try {
                const a = document.createElement('a');
                a.href = debriefCanvas.toDataURL('image/png');
                a.download = 'cnm-rise-debrief-card.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#34D399';
                    debriefStatusEl.textContent = 'PNG downloaded.';
                }
            } catch (e) {
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#FCA5A5';
                    debriefStatusEl.textContent = 'Download unavailable in this browser.';
                }
            }
        });
    }
    if (debriefCopyBtn) {
        debriefCopyBtn.addEventListener('click', async function() {
            const summaryTxt = [
                'CNM RISE Rehearsal Debrief (' + (debriefData.exam_type || 'JEE') + ')',
                'Title: ' + (debriefData.title || 'Rehearsal'),
                'Score: ' + (debriefData.score_text || '—'),
                'Accuracy: ' + (debriefData.accuracy_text || '—'),
                'Quadrant Zone: ' + (debriefData.quadrant_zone || 'Execution Baseline'),
                'Recoverable Marks Potential: ' + (debriefData.recoverable_text || '+0 Marks')
            ].join('\n');
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(summaryTxt);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = summaryTxt;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#34D399';
                    debriefStatusEl.textContent = 'Debrief summary copied!';
                }
            } catch (e) {
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#FCA5A5';
                    debriefStatusEl.textContent = 'Clipboard permission blocked.';
                }
            }
        });
    }

    // Trigger celebration toast on finished rehearsal
    if (typeof window.cnmCelebrateWin === 'function') {
        window.cnmCelebrateWin({
            title: 'Timed Rehearsal Completed ✓',
            subtext: 'Mock attempt saved.',
            tone: 'emerald'
        });
    }
})();
