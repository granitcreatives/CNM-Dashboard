(function () {
    'use strict';
    var root = document.getElementById('cnmRankArenaRoot');
    if (!root) {
        return;
    }
    var restBase = root.getAttribute('data-rest-base') || '/wp-json/cnm-dashboard/v1/arena';
    var nonce = root.getAttribute('data-nonce') || (window.wpApiSettings && window.wpApiSettings.nonce) || '';

    function unitLabel(board) {
        if (board === 'focus_minutes') return ' mins';
        if (board === 'bugs_squashed') return ' bugs';
        if (board === 'streak_days') return ' days';
        return ' XP';
    }

    function renderBoardRows(lb, board) {
        var list = document.getElementById('cnmArenaLeaderboardList');
        if (!list) return;
        list.textContent = '';
        var entries = (lb && Array.isArray(lb.entries)) ? lb.entries : [];
        if (lb && !lb.cohort_unlocked) {
            var noticeWrap = document.createElement('div');
            noticeWrap.className = 'cnm-arena-threshold-notice';
            var titleEl = document.createElement('div');
            titleEl.className = 'cnm-arena-threshold-notice__title';
            titleEl.textContent = 'Cohort Leaderboard Locked (< ' + Number(lb.min_cohort_size || 30) + ' Active Students)';
            var bodyEl = document.createElement('div');
            bodyEl.textContent = lb.threshold_notice || 'Cohort rankings unlock once 30 active students participate this week.';
            noticeWrap.appendChild(titleEl);
            noticeWrap.appendChild(bodyEl);
            list.appendChild(noticeWrap);
            return;
        }
        if (!entries.length) {
            var empty = document.createElement('div');
            empty.className = 'cnm-arena-empty-board';
            empty.textContent = 'Complete your first verified action this week to appear on this board.';
            list.appendChild(empty);
            return;
        }
        var suffix = unitLabel(board);
        entries.forEach(function (r) {
            var row = document.createElement('div');
            row.className = 'cnm-lb-row' + (r.is_me ? ' is-me' : '') + (r.zone === 'promotion' ? ' is-promo' : '');

            var left = document.createElement('div');
            left.className = 'cnm-lb-left';

            var rk = document.createElement('span');
            rk.className = 'cnm-lb-rank';
            rk.textContent = '#' + r.rank;

            var info = document.createElement('div');
            var nm = document.createElement('div');
            nm.className = 'cnm-lb-name';
            nm.textContent = String(r.callsign || 'Scholar') + (r.is_me ? ' (You)' : '');
            var mt = document.createElement('div');
            mt.className = 'cnm-lb-meta';
            mt.textContent = 'LVL ' + r.level + ' · ' + r.rank_title + (r.zone === 'promotion' ? ' · Promotion Zone' : '');
            info.appendChild(nm);
            info.appendChild(mt);

            left.appendChild(rk);
            left.appendChild(info);

            var sc = document.createElement('div');
            sc.className = 'cnm-lb-score';
            sc.textContent = Number(r.metric_value || 0).toLocaleString() + suffix;

            row.appendChild(left);
            row.appendChild(sc);
            list.appendChild(row);
        });
    }

    function unitShort(board) {
        if (board === 'focus_minutes') return 'mins';
        if (board === 'bugs_squashed') return 'bugs';
        if (board === 'streak_days') return 'days';
        return 'XP';
    }

    function updateRaceTrack(lb, board) {
        var card = document.getElementById('cnmArenaRivalRaceCard');
        var mount = document.getElementById('cnmArenaRaceTrackMount');
        if (!lb || !lb.cohort_unlocked) {
            if (card) card.hidden = true;
            return;
        }
        if (card) card.hidden = false;
        if (!mount) return;
        var entries = Array.isArray(lb.entries) ? lb.entries : [];
        var unit = unitShort(board);
        var myScore = Math.max(0, Number(lb.my_metric || 0));
        var myRank = Number(lb.my_rank || 0);
        var myEntry = entries.find(function (e) { return e && e.is_me; });
        var inputEl = document.getElementById('cnmArenaCallsignInput');
        var myLabel = (myEntry && myEntry.callsign) ? String(myEntry.callsign) : ((inputEl && inputEl.value) ? String(inputEl.value) : 'You');
        var defaultPromo = (board === 'weekly_xp') ? 150 : ((board === 'focus_minutes') ? 120 : 5);
        var promoCutoff = (entries.length >= 5 && entries[4]) ? Math.max(1, Number(entries[4].metric_value || defaultPromo)) : defaultPromo;
        var leaderScore = (entries.length > 0 && entries[0]) ? Number(entries[0].metric_value || promoCutoff) : promoCutoff;
        leaderScore = Math.max(leaderScore, promoCutoff, myScore, 1);

        var rivals = [];
        var seen = {};
        function pushRival(ent) {
            if (!ent || ent.is_me || rivals.length >= 3) return;
            var nm = String(ent.callsign || '').trim();
            if (!nm || seen[nm]) return;
            seen[nm] = true;
            rivals.push({ label: nm, score: Math.max(0, Number(ent.metric_value || 0)) });
        }
        if (myRank > 1 && entries[myRank - 2]) pushRival(entries[myRank - 2]);
        if (entries[0]) pushRival(entries[0]);
        if (entries[4]) pushRival(entries[4]);
        entries.forEach(pushRival);

        mount.setAttribute('data-cnm-chart-data', JSON.stringify({
            myLabel: myLabel,
            myScore: myScore,
            promoCutoff: promoCutoff,
            leaderScore: leaderScore,
            unit: unit,
            rivals: rivals
        }));

        var badge = document.getElementById('cnmArenaRaceBadge');
        if (badge) {
            if (myRank > 0 && myRank <= 5) {
                badge.textContent = 'Top-5 Promotion Zone';
            } else if (lb.rival_gap && lb.rival_gap.delta_needed) {
                badge.textContent = '+' + Number(lb.rival_gap.delta_needed) + ' ' + unit + ' to Pass #' + Number(lb.rival_gap.target_rank || 1);
            } else {
                badge.textContent = 'Top-5 Line: ' + Number(promoCutoff).toLocaleString() + ' ' + unit;
            }
        }

        if (window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
            window.CNM_GAMIFIED_CHARTS.mountAll();
        }
    }

    var tabBtns = root.querySelectorAll('[data-arena-board]');
    tabBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var board = btn.getAttribute('data-arena-board') || 'weekly_xp';
            tabBtns.forEach(function (b) {
                var active = (b === btn);
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            fetch(restBase + '/leaderboard?board=' + encodeURIComponent(board), {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce }
            }).then(function (r) { return r.json(); }).then(function (json) {
                if (json && json.leaderboard) {
                    renderBoardRows(json.leaderboard, board);
                    updateRaceTrack(json.leaderboard, board);
                }
            }).catch(function () {});
        });
    });

    var saveBtn = document.getElementById('cnmArenaSaveIdentityBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            var cs = (document.getElementById('cnmArenaCallsignInput') || {}).value || '';
            var pv = (document.getElementById('cnmArenaPrivacySelect') || {}).value || 'callsign';
            var st = document.getElementById('cnmArenaIdentityStatus');
            fetch(restBase + '/callsign', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify({ callsign: cs, privacy_mode: pv })
            }).then(function (r) { return r.json(); }).then(function (json) {
                if (st) {
                    st.textContent = (json && json.success) ? 'Identity updated cleanly.' : 'Could not update identity.';
                }
                window.dispatchEvent(new CustomEvent('cnm:sfx', { detail: { cue: 'xp_tick' } }));
            }).catch(function () {});
        });
    }

    root.addEventListener('click', function (e) {
        var claimBtn = e.target && e.target.closest ? e.target.closest('[data-claim-quest]') : null;
        if (!claimBtn || claimBtn.disabled) return;
        claimBtn.disabled = true;
        fetch(restBase + '/quests/claim', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({
                scope: claimBtn.getAttribute('data-claim-scope') || 'daily',
                quest_key: claimBtn.getAttribute('data-claim-quest') || ''
            })
        }).then(function (r) { return r.json(); }).then(function (json) {
            if (json && json.success) {
                claimBtn.textContent = 'Claimed';
                var xpEl = document.getElementById('cnmArenaTotalXp');
                if (xpEl && json.result && typeof json.result.total_xp === 'number') {
                    xpEl.textContent = Number(json.result.total_xp).toLocaleString();
                }
                window.dispatchEvent(new CustomEvent('cnm:xp-awarded', {
                    detail: { xp_awarded: (json.result && json.result.xp_awarded) || 50, label: 'Quest Claimed!', sfx_cue: 'quest_clear' }
                }));
            } else {
                claimBtn.disabled = false;
            }
        }).catch(function () { claimBtn.disabled = false; });
    });
})();
