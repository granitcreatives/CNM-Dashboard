/**
 * CNM Legacy Mission Engine Slot Controls
 */
(function () {
    'use strict';

    function getMissionConfig() {
        var el = document.getElementById('cnmMissionEngineBoot');
        if (!el) return null;
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (err) {
            return null;
        }
    }

    function postMissionAction(path, cfg) {
        if (!cfg) return;
        fetch(path, {
            method: 'POST',
            headers: {
                'X-WP-Nonce': cfg.nonce || ''
            }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data && data.error) {
                if (window.CNMUI) window.CNMUI.toast(data.error, 'error');
            } else {
                window.location.reload();
            }
        });
    }

    window.startMissionSlot = function (slot) {
        var cfg = getMissionConfig();
        if (!cfg) return;
        var url = cfg.missionsBase + encodeURIComponent(slot) + '/start?student_id=' + encodeURIComponent(cfg.studentId) + '&date=' + encodeURIComponent(cfg.date);
        postMissionAction(url, cfg);
    };

    window.completeMissionSlot = function (slot) {
        var cfg = getMissionConfig();
        if (!cfg) return;
        var url = cfg.missionsBase + encodeURIComponent(slot) + '/complete?student_id=' + encodeURIComponent(cfg.studentId) + '&date=' + encodeURIComponent(cfg.date);
        postMissionAction(url, cfg);
    };

    window.generateBonusSet = function () {
        var cfg = getMissionConfig();
        if (!cfg) return;
        var url = cfg.generateBonusUrl + '?student_id=' + encodeURIComponent(cfg.studentId) + '&date=' + encodeURIComponent(cfg.date);
        postMissionAction(url, cfg);
    };
})();
