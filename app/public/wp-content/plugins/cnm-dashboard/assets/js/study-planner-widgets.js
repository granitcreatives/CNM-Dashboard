(function () {
    'use strict';

    var bootEl = document.getElementById('cnmPlannerBootstrapData');
    if (!bootEl || !bootEl.textContent) {
        return;
    }
    try {
        var boot = JSON.parse(bootEl.textContent) || {};
        if (boot.config) {
            window.cnmPlannerConfig = boot.config;
        }
        if (boot.subjects !== undefined) {
            window.cnmAcademicSubjects = boot.subjects;
        }
        if (boot.topics !== undefined) {
            window.cnmAcademicTopics = boot.topics;
        }
    } catch (err) {
        // Leave existing globals untouched on malformed JSON
    }
})();
