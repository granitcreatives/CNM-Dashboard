/**
 * CNM Student Dashboard — Gamified Mode Interactive SVG Chart & Telemetry Engine
 *
 * Implements 10 bespoke, zero-CDN, accessible vector SVG visual primitives on `[data-cnm-chart]`:
 *  1. radial-gauge        270-degree speedometer dial with gradient arc & center KPI
 *  2. spider-radar        4-to-6 axis polygon radar with web rings & dashed target polygon
 *  3. area-sparkline      Smooth curved gradient-filled area chart with crosshair tooltips
 *  4. segmented-xp-bar    Discrete glowing energy cells with fractional frontier & shimmer
 *  5. donut-ring          Multi-slice interactive SVG stroke-dasharray donut & legend
 *  6. vertical-bars       Rounded gradient column chart with dashed target reference line
 *  7. heatmap-grid        56-day 8x7 rounded cell matrix with 5 intensity levels
 *  8. funnel-bars         Tapered horizontal recovery/conversion stages with numeric badges
 *  9. rival-race-track    Horizontal league track with Top-5 promotion finish line & markers
 * 10. skill-constellation Connected mastery orbs (done / active / locked)
 *
 * Security & Accessibility Guarantees:
 * - Strictly createElementNS / createElement / setAttribute / textContent (zero raw HTML string injection).
 * - Full Obsidian Dark & Daylight Light contrast parity.
 * - Reduced motion safe (`html[data-cnm-motion="reduced"]` & `prefers-reduced-motion`).
 * - Keyboard-accessible focusable targets with viewport-clamped shared tooltip.
 */
(function (root, doc) {
    'use strict';

    if (root.__cnmGamifiedChartsLoaded) {
        return;
    }
    root.__cnmGamifiedChartsLoaded = true;

    if (root.location && /^\/(?:admin|parent)(?:\/|$|\?)/i.test(String(root.location.pathname || ''))) {
        return;
    }

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var uidCounter = 0;
    var tooltipEl = null;
    var tooltipTitleEl = null;
    var tooltipBodyEl = null;
    var observerScheduled = false;

    function uid(prefix) {
        uidCounter += 1;
        return 'cnm-gc-' + prefix + '-' + uidCounter;
    }

    function isLightTheme() {
        var html = doc.documentElement;
        return Boolean(html && html.getAttribute('data-cnm-theme') === 'light');
    }

    function isReducedMotion() {
        var html = doc.documentElement;
        if (html && html.getAttribute('data-cnm-motion') === 'reduced') {
            return true;
        }
        try {
            return Boolean(root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches);
        } catch (e) {
            return false;
        }
    }

    function getCurrentMode() {
        var html = doc.documentElement;
        return (html && html.getAttribute('data-cnm-mode') === 'gamified') ? 'gamified' : 'simple';
    }

    function translateText(text) {
        var str = String(text === undefined || text === null ? '' : text);
        try {
            if (
                root.CNM_I18N &&
                typeof root.CNM_I18N.getLang === 'function' &&
                root.CNM_I18N.getLang() === 'hi' &&
                typeof root.CNM_I18N.t === 'function'
            ) {
                return root.CNM_I18N.t(str);
            }
        } catch (e) { /* ignore */ }
        return str;
    }

    function safeNum(val, fallback) {
        var n = Number(val);
        return Number.isFinite(n) ? n : (fallback || 0);
    }

    function clamp(val, minVal, maxVal) {
        return Math.max(minVal, Math.min(maxVal, val));
    }

    function formatCompact(n) {
        var num = safeNum(n, 0);
        if (Math.abs(num) >= 10000) {
            return (num / 1000).toFixed(0) + 'k';
        }
        if (Math.abs(num) >= 1000) {
            return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'k';
        }
        return String(Math.round(num));
    }

    function truncateLabel(str, maxLen) {
        var s = String(str || '').trim();
        if (s.length <= maxLen) {
            return s;
        }
        return s.slice(0, Math.max(1, maxLen - 1)) + '\u2026';
    }

    function getPalette() {
        var light = isLightTheme();
        return {
            light: light,
            text: light ? '#0F172A' : '#F4F7FC',
            textSecondary: light ? '#334155' : '#CBD5E1',
            muted: light ? '#64748B' : '#94A3B8',
            grid: light ? 'rgba(15, 23, 42, 0.11)' : 'rgba(148, 163, 184, 0.17)',
            track: light ? 'rgba(15, 23, 42, 0.09)' : 'rgba(148, 163, 184, 0.17)',
            trackSoft: light ? 'rgba(15, 23, 42, 0.04)' : 'rgba(148, 163, 184, 0.07)',
            target: light ? '#D97706' : '#F2B84B',
            promoBg: light ? 'rgba(5, 150, 105, 0.12)' : 'rgba(52, 211, 153, 0.16)',
            lockedFill: light ? '#E2E8F0' : '#1E293B',
            lockedStroke: light ? '#94A3B8' : '#475569',
            starDust: light ? 'rgba(15, 23, 42, 0.12)' : 'rgba(148, 163, 184, 0.28)',
            heat: light
                ? ['#E2E8F0', '#A7F3D0', '#34D399', '#059669', '#D97706']
                : ['rgba(148, 163, 184, 0.13)', 'rgba(52, 211, 153, 0.30)', 'rgba(52, 211, 153, 0.56)', 'rgba(52, 211, 153, 0.84)', '#F2B84B']
        };
    }

    function getAccent(name) {
        var key = String(name || 'gold').toLowerCase();
        var light = isLightTheme();
        var map = {
            gold:    light ? { a: '#D97706', b: '#F59E0B', solid: '#D97706', soft: 'rgba(217,119,6,0.16)' }
                           : { a: '#F2B84B', b: '#FDE68A', solid: '#F2B84B', soft: 'rgba(242,184,75,0.22)' },
            amber:   light ? { a: '#D97706', b: '#F59E0B', solid: '#D97706', soft: 'rgba(217,119,6,0.16)' }
                           : { a: '#F2B84B', b: '#FDE68A', solid: '#F2B84B', soft: 'rgba(242,184,75,0.22)' },
            cyan:    light ? { a: '#0284C7', b: '#0EA5E9', solid: '#0284C7', soft: 'rgba(2,132,199,0.15)' }
                           : { a: '#38BDF8', b: '#7DD3FC', solid: '#38BDF8', soft: 'rgba(56,189,248,0.22)' },
            blue:    light ? { a: '#0284C7', b: '#0EA5E9', solid: '#0284C7', soft: 'rgba(2,132,199,0.15)' }
                           : { a: '#38BDF8', b: '#7DD3FC', solid: '#38BDF8', soft: 'rgba(56,189,248,0.22)' },
            emerald: light ? { a: '#059669', b: '#10B981', solid: '#059669', soft: 'rgba(5,150,105,0.15)' }
                           : { a: '#34D399', b: '#6EE7B7', solid: '#34D399', soft: 'rgba(52,211,153,0.22)' },
            green:   light ? { a: '#059669', b: '#10B981', solid: '#059669', soft: 'rgba(5,150,105,0.15)' }
                           : { a: '#34D399', b: '#6EE7B7', solid: '#34D399', soft: 'rgba(52,211,153,0.22)' },
            violet:  light ? { a: '#7C3AED', b: '#8B5CF6', solid: '#7C3AED', soft: 'rgba(124,58,237,0.15)' }
                           : { a: '#A78BFA', b: '#C4B5FD', solid: '#A78BFA', soft: 'rgba(167,139,250,0.24)' },
            purple:  light ? { a: '#7C3AED', b: '#8B5CF6', solid: '#7C3AED', soft: 'rgba(124,58,237,0.15)' }
                           : { a: '#A78BFA', b: '#C4B5FD', solid: '#A78BFA', soft: 'rgba(167,139,250,0.24)' },
            rose:    light ? { a: '#E11D48', b: '#F43F5E', solid: '#E11D48', soft: 'rgba(225,29,72,0.14)' }
                           : { a: '#FB7185', b: '#FDA4AF', solid: '#FB7185', soft: 'rgba(251,113,133,0.22)' },
            red:     light ? { a: '#E11D48', b: '#F43F5E', solid: '#E11D48', soft: 'rgba(225,29,72,0.14)' }
                           : { a: '#FB7185', b: '#FDA4AF', solid: '#FB7185', soft: 'rgba(251,113,133,0.22)' }
        };
        return map[key] || map.gold;
    }

    function svgEl(tag, attrs, text) {
        var node = doc.createElementNS(SVG_NS, tag);
        if (attrs) {
            var keys = Object.keys(attrs);
            for (var i = 0; i < keys.length; i++) {
                var k = keys[i];
                if (attrs[k] !== undefined && attrs[k] !== null) {
                    node.setAttribute(k, String(attrs[k]));
                }
            }
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function htmlEl(tag, className, text) {
        var node = doc.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function clearElement(el) {
        while (el.firstChild) {
            el.removeChild(el.firstChild);
        }
    }

    function addLinearGradient(defs, id, x1, y1, x2, y2, stops) {
        var grad = svgEl('linearGradient', { id: id, x1: x1, y1: y1, x2: x2, y2: y2 });
        for (var i = 0; i < stops.length; i++) {
            var s = stops[i];
            grad.appendChild(svgEl('stop', {
                offset: s.offset,
                'stop-color': s.color,
                'stop-opacity': s.opacity !== undefined ? s.opacity : 1
            }));
        }
        defs.appendChild(grad);
        return 'url(#' + id + ')';
    }

    /* --- Shared Floating Accessible Tooltip --- */
    function ensureTooltip() {
        if (tooltipEl && doc.body && doc.body.contains(tooltipEl)) {
            return tooltipEl;
        }
        tooltipEl = doc.getElementById('cnmGchartTooltip');
        if (!tooltipEl) {
            tooltipEl = htmlEl('div', 'cnm-gchart-tooltip');
            tooltipEl.id = 'cnmGchartTooltip';
            tooltipEl.setAttribute('role', 'tooltip');
            tooltipEl.setAttribute('aria-hidden', 'true');
            tooltipTitleEl = htmlEl('div', 'cnm-gchart-tooltip__title');
            tooltipBodyEl = htmlEl('div', 'cnm-gchart-tooltip__body');
            tooltipEl.appendChild(tooltipTitleEl);
            tooltipEl.appendChild(tooltipBodyEl);
            if (doc.body) {
                doc.body.appendChild(tooltipEl);
            }
        } else {
            tooltipTitleEl = tooltipEl.querySelector('.cnm-gchart-tooltip__title');
            tooltipBodyEl = tooltipEl.querySelector('.cnm-gchart-tooltip__body');
        }
        return tooltipEl;
    }

    function positionTooltip(clientX, clientY) {
        var tip = ensureTooltip();
        if (!tip) return;
        var rect = tip.getBoundingClientRect();
        var vw = root.innerWidth || 360;
        var vh = root.innerHeight || 640;
        var margin = 12;
        var w = rect.width || 180;
        var h = rect.height || 50;
        var left = clientX - (w / 2);
        var top = clientY - h - 14;
        if (top < margin) {
            top = clientY + 18;
        }
        left = clamp(left, margin, Math.max(margin, vw - w - margin));
        top = clamp(top, margin, Math.max(margin, vh - h - margin));
        tip.style.transform = 'translate3d(' + Math.round(left) + 'px,' + Math.round(top) + 'px,0)';
    }

    function showTooltip(title, body, evt, anchorEl) {
        if (getCurrentMode() === 'simple') {
            hideTooltip();
            return;
        }
        var tip = ensureTooltip();
        if (!tip || !tooltipTitleEl || !tooltipBodyEl) return;
        tooltipTitleEl.textContent = translateText(title || '');
        tooltipBodyEl.textContent = translateText(body || '');
        tip.classList.add('is-visible');
        tip.setAttribute('aria-hidden', 'false');

        if (evt && typeof evt.clientX === 'number' && typeof evt.clientY === 'number' && (evt.clientX > 0 || evt.clientY > 0)) {
            positionTooltip(evt.clientX, evt.clientY);
        } else if (anchorEl && typeof anchorEl.getBoundingClientRect === 'function') {
            var r = anchorEl.getBoundingClientRect();
            positionTooltip(r.left + (r.width / 2), r.top);
        }
    }

    function hideTooltip() {
        if (!tooltipEl) return;
        tooltipEl.classList.remove('is-visible');
        tooltipEl.setAttribute('aria-hidden', 'true');
        tooltipEl.style.transform = 'translate3d(-9999px,-9999px,0)';
    }

    function bindTooltipTarget(el, title, body, onHoverChange) {
        el.classList.add('cnm-gc-interactive');
        el.setAttribute('tabindex', '0');
        el.setAttribute('role', 'graphics-symbol');
        el.setAttribute('aria-label', String(title || '') + (body ? ': ' + String(body) : ''));

        el.addEventListener('mouseenter', function (ev) {
            if (typeof onHoverChange === 'function') onHoverChange(true);
            showTooltip(title, body, ev, el);
        });
        el.addEventListener('mousemove', function (ev) {
            positionTooltip(ev.clientX, ev.clientY);
        });
        el.addEventListener('mouseleave', function () {
            if (typeof onHoverChange === 'function') onHoverChange(false);
            hideTooltip();
        });
        el.addEventListener('focus', function () {
            if (typeof onHoverChange === 'function') onHoverChange(true);
            showTooltip(title, body, null, el);
        });
        el.addEventListener('blur', function () {
            if (typeof onHoverChange === 'function') onHoverChange(false);
            hideTooltip();
        });
    }

    function parseChartData(el) {
        var raw = el.getAttribute('data-cnm-chart-data');
        if (!raw) return {};
        try {
            var parsed = JSON.parse(raw);
            return (parsed && typeof parsed === 'object') ? parsed : {};
        } catch (e) {
            return {};
        }
    }

    function polarPoint(cx, cy, r, deg) {
        var rad = (deg * Math.PI) / 180;
        return {
            x: cx + (r * Math.cos(rad)),
            y: cy + (r * Math.sin(rad))
        };
    }

    function describeArc(cx, cy, r, startDeg, endDeg) {
        var start = polarPoint(cx, cy, r, startDeg);
        var end = polarPoint(cx, cy, r, endDeg);
        var sweep = endDeg - startDeg;
        var largeArc = sweep > 180 ? 1 : 0;
        return 'M ' + start.x.toFixed(2) + ' ' + start.y.toFixed(2) +
               ' A ' + r + ' ' + r + ' 0 ' + largeArc + ' 1 ' + end.x.toFixed(2) + ' ' + end.y.toFixed(2);
    }

    function niceScaleMax(rawMax) {
        var m = Math.max(1, safeNum(rawMax, 1));
        var padded = m * 1.15;
        var mag = Math.pow(10, Math.floor(Math.log10(padded)));
        var norm = padded / mag;
        var step = norm <= 1.2 ? 1.2 : (norm <= 1.5 ? 1.5 : (norm <= 2 ? 2 : (norm <= 2.5 ? 2.5 : (norm <= 5 ? 5 : 10))));
        return Math.ceil(step * mag);
    }

    /* =========================================================================
     * 1. RADIAL GAUGE (270-degree glowing speedometer arc)
     * ========================================================================= */
    function renderRadialGauge(container, data, animate) {
        var pal = getPalette();
        var acc = getAccent(data.accent || 'gold');
        var maxVal = Math.max(1, safeNum(data.max, 100));
        var value = clamp(safeNum(data.value, 0), 0, maxVal);
        var pct = clamp(value / maxVal, 0, 1);
        var unit = data.unit !== undefined ? String(data.unit) : '%';
        var label = String(data.label || 'Score');
        var sublabel = String(data.sublabel || '');

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg cnm-gc-svg--gauge',
            viewBox: '0 0 220 186',
            role: 'img',
            'aria-label': label + ': ' + value + unit
        });
        var defs = svgEl('defs');
        var gradUrl = addLinearGradient(defs, uid('gauge'), '0%', '100%', '100%', '0%', [
            { offset: '0%', color: acc.a },
            { offset: '100%', color: acc.b }
        ]);
        svg.appendChild(defs);

        var cx = 110;
        var cy = 96;
        var r = 68;
        var startDeg = 135;
        var endDeg = 405;
        var arcLen = (270 / 360) * 2 * Math.PI * r;
        var trackPath = describeArc(cx, cy, r, startDeg, endDeg);

        // Precision outer cockpit ticks
        var tickGroup = svgEl('g', { 'aria-hidden': 'true' });
        for (var t = 0; t <= 16; t++) {
            var deg = startDeg + (270 * (t / 16));
            var isMajor = (t % 4 === 0);
            var p1 = polarPoint(cx, cy, r + (isMajor ? 10 : 11), deg);
            var p2 = polarPoint(cx, cy, r + (isMajor ? 16 : 14.5), deg);
            tickGroup.appendChild(svgEl('line', {
                x1: p1.x.toFixed(1),
                y1: p1.y.toFixed(1),
                x2: p2.x.toFixed(1),
                y2: p2.y.toFixed(1),
                stroke: isMajor ? acc.solid : pal.grid,
                'stroke-opacity': isMajor ? (pal.light ? '0.65' : '0.75') : '1',
                'stroke-width': isMajor ? '2' : '1.2',
                'stroke-linecap': 'round'
            }));
        }
        svg.appendChild(tickGroup);

        // Background track arc
        svg.appendChild(svgEl('path', {
            d: trackPath,
            fill: 'none',
            stroke: pal.track,
            'stroke-width': '12.5',
            'stroke-linecap': 'round'
        }));

        // Soft outer glow halo under active arc
        var targetOffset = arcLen * (1 - pct);
        var glowArc = svgEl('path', {
            class: 'cnm-gc-draw-arc',
            d: trackPath,
            fill: 'none',
            stroke: acc.solid,
            'stroke-opacity': pct > 0.01 ? (pal.light ? '0.18' : '0.28') : '0',
            'stroke-width': '19',
            'stroke-linecap': 'round',
            'stroke-dasharray': arcLen.toFixed(2),
            'stroke-dashoffset': (animate && !isReducedMotion()) ? arcLen.toFixed(2) : targetOffset.toFixed(2)
        });
        svg.appendChild(glowArc);

        // Foreground progress arc
        var progArc = svgEl('path', {
            class: 'cnm-gc-draw-arc',
            d: trackPath,
            fill: 'none',
            stroke: gradUrl,
            'stroke-opacity': pct > 0.005 ? '1' : '0',
            'stroke-width': '12.5',
            'stroke-linecap': 'round',
            'stroke-dasharray': arcLen.toFixed(2),
            'stroke-dashoffset': (animate && !isReducedMotion()) ? arcLen.toFixed(2) : targetOffset.toFixed(2)
        });
        svg.appendChild(progArc);

        // Tip beacon dot at current angle (hidden cleanly at resting 0%)
        if (pct > 0.01) {
            var activeDeg = startDeg + (270 * pct);
            var tipPt = polarPoint(cx, cy, r, activeDeg);
            svg.appendChild(svgEl('circle', {
                cx: tipPt.x.toFixed(2),
                cy: tipPt.y.toFixed(2),
                r: '6',
                fill: pal.light ? '#FFFFFF' : '#09111F',
                stroke: acc.solid,
                'stroke-width': '2.8'
            }));
        }

        // Center big KPI value
        var displayNum = (Math.round(value * 10) / 10);
        var kpiText = svgEl('text', {
            x: cx,
            y: cy + 1,
            'text-anchor': 'middle',
            fill: pal.text,
            'font-size': '30',
            'font-weight': '900',
            'font-variant-numeric': 'tabular-nums'
        });
        kpiText.appendChild(svgEl('tspan', {}, String(displayNum)));
        if (unit) {
            kpiText.appendChild(svgEl('tspan', {
                'font-size': '15',
                'font-weight': '800',
                fill: acc.solid,
                dx: '2'
            }, unit));
        }
        svg.appendChild(kpiText);

        // Label below KPI inside center cavity
        svg.appendChild(svgEl('text', {
            x: cx,
            y: cy + 23,
            'text-anchor': 'middle',
            fill: pal.muted,
            'font-size': '10',
            'font-weight': '800',
            'letter-spacing': '0.08em'
        }, label.toUpperCase()));

        // Sublabel cleanly below both 135/405 arc tips with generous clearance
        if (sublabel) {
            svg.appendChild(svgEl('text', {
                x: cx,
                y: '175',
                'text-anchor': 'middle',
                fill: acc.solid,
                'font-size': '11.5',
                'font-weight': '700'
            }, truncateLabel(sublabel, 28)));
        }

        // Interactive accessible hit zone
        var hit = svgEl('circle', {
            cx: cx,
            cy: cy,
            r: r + 14,
            fill: 'transparent'
        });
        var bodyMsg = displayNum + unit + ' / ' + maxVal + unit + (sublabel ? ' · ' + sublabel : '');
        bindTooltipTarget(hit, label, bodyMsg);
        svg.appendChild(hit);

        container.appendChild(svg);

        if (animate && !isReducedMotion()) {
            root.requestAnimationFrame(function () {
                glowArc.setAttribute('stroke-dashoffset', targetOffset.toFixed(2));
                progArc.setAttribute('stroke-dashoffset', targetOffset.toFixed(2));
            });
        }
    }

    /* =========================================================================
     * 2. SPIDER RADAR (4-to-6 axis polygon radar with web rings & target)
     * ========================================================================= */
    function renderSpiderRadar(container, data, animate) {
        var pal = getPalette();
        var acc = getAccent(data.accent || 'cyan');
        var maxVal = Math.max(1, safeNum(data.max, 100));
        var axes = Array.isArray(data.axes) && data.axes.length >= 3 ? data.axes : [
            { label: 'Learn', value: 0, target: 85 },
            { label: 'Practice', value: 0, target: 85 },
            { label: 'Focus & Plan', value: 0, target: 85 },
            { label: 'Bugs & Mocks', value: 0, target: 85 }
        ];
        var n = axes.length;
        var cx = 180;
        var cy = 122;
        var R = 70;

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg cnm-gc-svg--radar',
            viewBox: '0 0 360 274',
            role: 'img',
            'aria-label': 'Pillar balance radar chart'
        });
        var defs = svgEl('defs');
        var fillGrad = addLinearGradient(defs, uid('radar'), '0%', '0%', '100%', '100%', [
            { offset: '0%', color: acc.a, opacity: pal.light ? 0.28 : 0.34 },
            { offset: '100%', color: acc.b, opacity: pal.light ? 0.14 : 0.16 }
        ]);
        svg.appendChild(defs);

        function axisAngle(idx) {
            return -90 + ((360 / n) * idx);
        }

        function polyStr(radiusFn) {
            var pts = [];
            for (var i = 0; i < n; i++) {
                var p = polarPoint(cx, cy, radiusFn(i), axisAngle(i));
                pts.push(p.x.toFixed(1) + ',' + p.y.toFixed(1));
            }
            return pts.join(' ');
        }

        // Concentric web rings
        var rings = [0.25, 0.5, 0.75, 1.0];
        for (var ri = 0; ri < rings.length; ri++) {
            svg.appendChild(svgEl('polygon', {
                points: polyStr(function () { return R * rings[ri]; }),
                fill: ri % 2 === 1 ? pal.trackSoft : 'none',
                stroke: pal.grid,
                'stroke-width': ri === rings.length - 1 ? '1.3' : '1'
            }));
        }

        // Radial spokes
        for (var si = 0; si < n; si++) {
            var outer = polarPoint(cx, cy, R, axisAngle(si));
            svg.appendChild(svgEl('line', {
                x1: cx,
                y1: cy,
                x2: outer.x.toFixed(1),
                y2: outer.y.toFixed(1),
                stroke: pal.grid,
                'stroke-width': '1'
            }));
        }

        // Dashed target polygon
        svg.appendChild(svgEl('polygon', {
            points: polyStr(function (i) {
                var tgt = clamp(safeNum(axes[i].target, 85), 0, maxVal);
                return R * (tgt / maxVal);
            }),
            fill: 'none',
            stroke: pal.target,
            'stroke-opacity': '0.75',
            'stroke-width': '1.5',
            'stroke-dasharray': '4 3'
        }));

        // Student glowing value polygon (keep subtle 7px core if 0 so shape is clear)
        var poly = svgEl('polygon', {
            class: 'cnm-gc-radar-poly' + ((animate && !isReducedMotion()) ? ' is-entering' : ''),
            points: polyStr(function (i) {
                var v = clamp(safeNum(axes[i].value, 0), 0, maxVal);
                return Math.max(6, R * (v / maxVal));
            }),
            fill: fillGrad,
            stroke: acc.solid,
            'stroke-width': '2.3',
            'stroke-linejoin': 'round'
        });
        svg.appendChild(poly);

        // Axis labels & interactive vertices
        for (var ai = 0; ai < n; ai++) {
            var item = axes[ai];
            var val = clamp(safeNum(item.value, 0), 0, maxVal);
            var tgtVal = clamp(safeNum(item.target, 85), 0, maxVal);
            var deg = axisAngle(ai);
            var vPt = polarPoint(cx, cy, Math.max(6, R * (val / maxVal)), deg);
            var cosA = Math.cos((deg * Math.PI) / 180);
            var sinA = Math.sin((deg * Math.PI) / 180);
            var labelDist = Math.abs(cosA) < 0.25 ? (R + 18) : (R + 15);
            var lPt = polarPoint(cx, cy, labelDist, deg);

            var anchor = Math.abs(cosA) < 0.25 ? 'middle' : (cosA > 0 ? 'start' : 'end');
            var dyLabel = sinA < -0.5 ? -10 : (sinA > 0.5 ? 5 : -1);

            svg.appendChild(svgEl('text', {
                x: lPt.x.toFixed(1),
                y: (lPt.y + dyLabel).toFixed(1),
                'text-anchor': anchor,
                fill: pal.textSecondary,
                'font-size': '10.5',
                'font-weight': '700'
            }, truncateLabel(item.label || '', 14)));

            svg.appendChild(svgEl('text', {
                x: lPt.x.toFixed(1),
                y: (lPt.y + dyLabel + 13).toFixed(1),
                'text-anchor': anchor,
                fill: acc.solid,
                'font-size': '10',
                'font-weight': '800',
                'font-variant-numeric': 'tabular-nums'
            }, Math.round(val) + '%'));

            var dot = svgEl('circle', {
                cx: vPt.x.toFixed(1),
                cy: vPt.y.toFixed(1),
                r: '4.5',
                fill: pal.light ? '#FFFFFF' : '#09111F',
                stroke: acc.solid,
                'stroke-width': '2.4'
            });
            svg.appendChild(dot);

            var hit = svgEl('circle', {
                cx: vPt.x.toFixed(1),
                cy: vPt.y.toFixed(1),
                r: '13',
                fill: 'transparent'
            });
            (function (dEl) {
                bindTooltipTarget(
                    hit,
                    String(item.label || 'Pillar'),
                    Math.round(val) + ' / ' + maxVal + ' (Target ' + Math.round(tgtVal) + ')',
                    function (hovering) {
                        dEl.setAttribute('r', hovering ? '6.2' : '4.5');
                    }
                );
            })(dot);
            svg.appendChild(hit);
        }

        // Compact legend at bottom with generous clearance below bottom axis percentage
        var legY = 260;
        svg.appendChild(svgEl('line', { x1: '100', y1: legY - 3, x2: '116', y2: legY - 3, stroke: acc.solid, 'stroke-width': '2.5' }));
        svg.appendChild(svgEl('text', { x: '122', y: legY, fill: pal.muted, 'font-size': '10', 'font-weight': '700' }, 'Your Pace'));
        svg.appendChild(svgEl('line', { x1: '196', y1: legY - 3, x2: '212', y2: legY - 3, stroke: pal.target, 'stroke-width': '1.8', 'stroke-dasharray': '4 3' }));
        svg.appendChild(svgEl('text', { x: '218', y: legY, fill: pal.muted, 'font-size': '10', 'font-weight': '700' }, 'Target'));

        container.appendChild(svg);

        if (animate && !isReducedMotion()) {
            root.requestAnimationFrame(function () {
                poly.classList.remove('is-entering');
            });
        }
    }

    /* =========================================================================
     * 3. AREA SPARKLINE (Smooth curved gradient-filled area chart)
     * ========================================================================= */
    function buildSmoothMonotonePath(coords, baselineY) {
        if (coords.length === 0) return '';
        if (coords.length === 1) {
            return 'M ' + coords[0].x.toFixed(1) + ' ' + coords[0].y.toFixed(1);
        }
        var d = 'M ' + coords[0].x.toFixed(1) + ' ' + coords[0].y.toFixed(1);
        for (var i = 0; i < coords.length - 1; i++) {
            var p0 = coords[Math.max(0, i - 1)];
            var p1 = coords[i];
            var p2 = coords[i + 1];
            var p3 = coords[Math.min(coords.length - 1, i + 2)];

            var cp1x = p1.x + (p2.x - p0.x) / 6;
            var cp1y = clamp(p1.y + (p2.y - p0.y) / 6, Math.min(p1.y, p2.y) - 6, baselineY);
            var cp2x = p2.x - (p3.x - p1.x) / 6;
            var cp2y = clamp(p2.y - (p3.y - p1.y) / 6, Math.min(p1.y, p2.y) - 6, baselineY);

            // Prevent curved dip below baseline on flat zero stretches
            if (p1.y >= baselineY - 0.5 && p2.y >= baselineY - 0.5) {
                cp1y = baselineY;
                cp2y = baselineY;
            }
            d += ' C ' + cp1x.toFixed(1) + ' ' + cp1y.toFixed(1) + ', ' +
                 cp2x.toFixed(1) + ' ' + cp2y.toFixed(1) + ', ' +
                 p2.x.toFixed(1) + ' ' + p2.y.toFixed(1);
        }
        return d;
    }

    function renderAreaSparkline(container, data, animate) {
        var pal = getPalette();
        var acc = getAccent(data.accent || 'gold');
        var unit = String(data.unit || 'XP');
        var rawPts = Array.isArray(data.points) ? data.points : [];
        var points = rawPts.length > 0 ? rawPts.slice() : [
            { label: 'D1', value: 0 }, { label: 'D2', value: 0 }, { label: 'D3', value: 0 },
            { label: 'D4', value: 0 }, { label: 'D5', value: 0 }, { label: 'D6', value: 0 },
            { label: 'Today', value: 0 }
        ];
        if (points.length === 1) {
            points.unshift({ label: 'Start', value: safeNum(points[0].value, 0) });
        }

        var W = 360;
        var H = 164;
        var padL = 38;
        var padR = 14;
        var padT = 18;
        var padB = 28;
        var plotW = W - padL - padR;
        var plotH = H - padT - padB;
        var baseY = padT + plotH;

        var maxRaw = 0;
        for (var i = 0; i < points.length; i++) {
            maxRaw = Math.max(maxRaw, safeNum(points[i].value, 0));
        }
        var maxY = niceScaleMax(Math.max(10, maxRaw));

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 ' + W + ' ' + H,
            role: 'img',
            'aria-label': 'Trend area chart'
        });
        var defs = svgEl('defs');
        var areaGrad = addLinearGradient(defs, uid('area'), '0%', '0%', '0%', '100%', [
            { offset: '0%', color: acc.a, opacity: pal.light ? 0.32 : 0.38 },
            { offset: '100%', color: acc.b, opacity: 0.02 }
        ]);
        var strokeGrad = addLinearGradient(defs, uid('line'), '0%', '0%', '100%', '0%', [
            { offset: '0%', color: acc.a },
            { offset: '100%', color: acc.b }
        ]);
        svg.appendChild(defs);

        // Horizontal gridlines + Y labels
        for (var g = 0; g <= 3; g++) {
            var frac = g / 3;
            var gy = baseY - (frac * plotH);
            svg.appendChild(svgEl('line', {
                x1: padL,
                y1: gy.toFixed(1),
                x2: W - padR,
                y2: gy.toFixed(1),
                stroke: pal.grid,
                'stroke-dasharray': g === 0 ? 'none' : '3 3',
                'stroke-width': '1'
            }));
            svg.appendChild(svgEl('text', {
                x: padL - 6,
                y: (gy + 3.5).toFixed(1),
                'text-anchor': 'end',
                fill: pal.muted,
                'font-size': '9.5',
                'font-weight': '700',
                'font-variant-numeric': 'tabular-nums'
            }, formatCompact(Math.round(maxY * frac))));
        }

        // Compute coordinates
        var coords = [];
        var stepX = plotW / Math.max(1, points.length - 1);
        for (var pi = 0; pi < points.length; pi++) {
            var v = Math.max(0, safeNum(points[pi].value, 0));
            coords.push({
                x: padL + (pi * stepX),
                y: baseY - ((v / maxY) * plotH),
                value: v,
                label: String(points[pi].label || ('#' + (pi + 1)))
            });
        }

        var lineD = buildSmoothMonotonePath(coords, baseY);
        var areaD = lineD + ' L ' + coords[coords.length - 1].x.toFixed(1) + ' ' + baseY.toFixed(1) +
                    ' L ' + coords[0].x.toFixed(1) + ' ' + baseY.toFixed(1) + ' Z';

        svg.appendChild(svgEl('path', {
            d: areaD,
            fill: areaGrad
        }));

        var linePath = svgEl('path', {
            class: 'cnm-gc-draw-line',
            d: lineD,
            fill: 'none',
            stroke: strokeGrad,
            'stroke-width': '2.6',
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round'
        });
        svg.appendChild(linePath);

        // Crosshair hover guide line
        var guide = svgEl('line', {
            x1: padL,
            y1: padT,
            x2: padL,
            y2: baseY,
            stroke: acc.solid,
            'stroke-width': '1.2',
            'stroke-dasharray': '3 3',
            opacity: '0'
        });
        svg.appendChild(guide);

        // X-axis sparse labels (up to 4 clean non-overlapping labels)
        var labelIndices = {};
        labelIndices[0] = true;
        labelIndices[coords.length - 1] = true;
        if (coords.length >= 5) {
            labelIndices[Math.floor((coords.length - 1) / 3)] = true;
            labelIndices[Math.floor((2 * (coords.length - 1)) / 3)] = true;
        } else if (coords.length >= 3) {
            labelIndices[Math.floor((coords.length - 1) / 2)] = true;
        }

        var colHalf = Math.max(8, stepX / 2);
        for (var ci = 0; ci < coords.length; ci++) {
            var pt = coords[ci];
            if (labelIndices[ci]) {
                var anc = ci === 0 ? 'start' : (ci === coords.length - 1 ? 'end' : 'middle');
                svg.appendChild(svgEl('text', {
                    x: pt.x.toFixed(1),
                    y: (H - 8).toFixed(1),
                    'text-anchor': anc,
                    fill: pal.muted,
                    'font-size': '9.5',
                    'font-weight': '700'
                }, truncateLabel(pt.label, 9)));
            }

            var isEnd = (ci === coords.length - 1);
            var dot = svgEl('circle', {
                cx: pt.x.toFixed(1),
                cy: pt.y.toFixed(1),
                r: isEnd ? '4.2' : '3',
                fill: isEnd ? acc.solid : (pal.light ? '#FFFFFF' : '#09111F'),
                stroke: acc.solid,
                'stroke-width': '2'
            });
            svg.appendChild(dot);

            var hit = svgEl('rect', {
                x: Math.max(padL - 4, pt.x - colHalf).toFixed(1),
                y: padT,
                width: Math.min(plotW, colHalf * 2).toFixed(1),
                height: plotH + 8,
                fill: 'transparent'
            });
            (function (pObj, dEl, endFlag) {
                bindTooltipTarget(
                    hit,
                    pObj.label,
                    Math.round(pObj.value) + (unit ? ' ' + unit : ''),
                    function (hovering) {
                        dEl.setAttribute('r', hovering ? '5.8' : (endFlag ? '4.2' : '3'));
                        if (hovering) {
                            guide.setAttribute('x1', pObj.x.toFixed(1));
                            guide.setAttribute('x2', pObj.x.toFixed(1));
                            guide.setAttribute('opacity', '0.65');
                        } else {
                            guide.setAttribute('opacity', '0');
                        }
                    }
                );
            })(pt, dot, isEnd);
            svg.appendChild(hit);
        }

        container.appendChild(svg);

        if (animate && !isReducedMotion()) {
            try {
                var totalLen = linePath.getTotalLength();
                if (totalLen > 0) {
                    linePath.setAttribute('stroke-dasharray', totalLen.toFixed(1));
                    linePath.setAttribute('stroke-dashoffset', totalLen.toFixed(1));
                    root.requestAnimationFrame(function () {
                        linePath.setAttribute('stroke-dashoffset', '0');
                    });
                }
            } catch (e) { /* ignore if SVG not yet measured */ }
        }
    }

    /* =========================================================================
     * 4. SEGMENTED XP BAR (Discrete glowing energy cells)
     * ========================================================================= */
    function renderSegmentedXpBar(container, data) {
        var pal = getPalette();
        var acc = getAccent(data.accent || 'emerald');
        var maxVal = Math.max(1, safeNum(data.max, 100));
        var value = clamp(safeNum(data.value, 0), 0, maxVal);
        var pct = clamp(value / maxVal, 0, 1);
        var segs = clamp(Math.round(safeNum(data.segments, 12)), 8, 18);
        var label = String(data.label || '');
        var unit = String(data.unit || '');

        var wrap = htmlEl('div', 'cnm-gc-seg-wrap');

        if (label) {
            var head = htmlEl('div', 'cnm-gc-seg-head');
            head.appendChild(htmlEl('span', 'cnm-gc-seg-label', label));
            var rightText = unit === '%'
                ? Math.round(value) + '%'
                : (unit ? (Math.round(value) + ' ' + unit) : (Math.round(value) + ' / ' + Math.round(maxVal)));
            head.appendChild(htmlEl('span', 'cnm-gc-seg-val', rightText));
            wrap.appendChild(head);
        }

        var W = 320;
        var H = 22;
        var gap = 4;
        var padX = 1;
        var cellW = (W - (padX * 2) - (gap * (segs - 1))) / segs;

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg cnm-gc-svg--seg',
            viewBox: '0 0 ' + W + ' ' + H,
            preserveAspectRatio: 'none',
            role: 'img',
            'aria-label': (label || 'Progress') + ': ' + Math.round(pct * 100) + '%'
        });
        var defs = svgEl('defs');
        var cellGrad = addLinearGradient(defs, uid('seg'), '0%', '0%', '100%', '0%', [
            { offset: '0%', color: acc.a },
            { offset: '100%', color: acc.b }
        ]);
        svg.appendChild(defs);

        var exactFill = pct * segs;
        var fullCount = Math.floor(exactFill);
        var partialFrac = exactFill - fullCount;

        for (var i = 0; i < segs; i++) {
            var x = padX + i * (cellW + gap);
            // Recessed empty cell
            svg.appendChild(svgEl('rect', {
                x: x.toFixed(2),
                y: '3',
                width: cellW.toFixed(2),
                height: '16',
                rx: '3.5',
                fill: pal.track,
                stroke: pal.grid,
                'stroke-width': '0.8'
            }));

            if (i < fullCount) {
                svg.appendChild(svgEl('rect', {
                    class: 'cnm-gc-seg-cell',
                    x: x.toFixed(2),
                    y: '3',
                    width: cellW.toFixed(2),
                    height: '16',
                    rx: '3.5',
                    fill: cellGrad
                }));
                // Subtle top specular highlight
                svg.appendChild(svgEl('rect', {
                    x: (x + 1.5).toFixed(2),
                    y: '4.5',
                    width: Math.max(2, cellW - 3).toFixed(2),
                    height: '2.5',
                    rx: '1.2',
                    fill: '#FFFFFF',
                    opacity: pal.light ? '0.35' : '0.28'
                }));
            } else if (i === fullCount && partialFrac > 0.06) {
                var partW = Math.max(3, cellW * partialFrac);
                svg.appendChild(svgEl('rect', {
                    class: 'cnm-gc-seg-cell',
                    x: x.toFixed(2),
                    y: '3',
                    width: partW.toFixed(2),
                    height: '16',
                    rx: '3',
                    fill: cellGrad,
                    opacity: '0.88'
                }));
            }
        }

        // Subtle shimmer highlight strictly clipped to the filled energy region
        if (pct > 0.05 && !isReducedMotion()) {
            var filledW = Math.max(8, (W - 2) * pct);
            var clipId = uid('seg-clip');
            var clipPath = svgEl('clipPath', { id: clipId });
            clipPath.appendChild(svgEl('rect', {
                x: '1',
                y: '3',
                width: filledW.toFixed(1),
                height: '16',
                rx: '3.5'
            }));
            defs.appendChild(clipPath);

            var sheenGrad = addLinearGradient(defs, uid('seg-sheen'), '0%', '0%', '100%', '0%', [
                { offset: '0%', color: '#FFFFFF', opacity: 0 },
                { offset: '50%', color: '#FFFFFF', opacity: pal.light ? 0.32 : 0.24 },
                { offset: '100%', color: '#FFFFFF', opacity: 0 }
            ]);
            var sheenGroup = svgEl('g', { 'clip-path': 'url(#' + clipId + ')' });
            sheenGroup.appendChild(svgEl('rect', {
                class: 'cnm-gc-seg-shimmer',
                x: '1',
                y: '3',
                width: filledW.toFixed(1),
                height: '16',
                rx: '3.5',
                fill: sheenGrad
            }));
            svg.appendChild(sheenGroup);
        }

        var tipTitle = label || 'Energy Meter';
        var tipBody = Math.round(value) + (unit ? ' ' + unit : '') + ' / ' + Math.round(maxVal) +
                      ' (' + Math.round(pct * 100) + '%)';
        bindTooltipTarget(svg, tipTitle, tipBody);

        wrap.appendChild(svg);
        container.appendChild(wrap);
    }

    /* =========================================================================
     * 5. DONUT RING (Interactive multi-slice SVG donut + legend)
     * ========================================================================= */
    function renderDonutRing(container, data) {
        var pal = getPalette();
        var defaultColors = ['#38BDF8', '#34D399', '#F2B84B', '#A78BFA', '#FB7185'];
        var slices = Array.isArray(data.slices) && data.slices.length > 0 ? data.slices : [
            { label: 'Active', value: 0, color: '#38BDF8' }
        ];
        var centerValue = data.centerValue !== undefined ? String(data.centerValue) : '0';
        var centerLabel = data.centerLabel !== undefined ? String(data.centerLabel) : '';

        var total = 0;
        var positiveCount = 0;
        for (var i = 0; i < slices.length; i++) {
            var sv = Math.max(0, safeNum(slices[i].value, 0));
            total += sv;
            if (sv > 0) positiveCount++;
        }

        var wrap = htmlEl('div', 'cnm-gc-donut-wrap');
        var svgBox = htmlEl('div', 'cnm-gc-donut-svg-box');

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 180 180',
            role: 'img',
            'aria-label': (centerLabel || 'Breakdown') + ': ' + centerValue
        });

        var cx = 90;
        var cy = 90;
        var r = 64;
        var C = 2 * Math.PI * r;

        // Track ring
        svg.appendChild(svgEl('circle', {
            cx: cx,
            cy: cy,
            r: r,
            fill: 'none',
            stroke: pal.track,
            'stroke-width': '18'
        }));

        var centerValEl = svgEl('text', {
            x: cx,
            y: cy + 2,
            'text-anchor': 'middle',
            fill: pal.text,
            'font-size': centerValue.length > 5 ? '20' : '25',
            'font-weight': '900',
            'font-variant-numeric': 'tabular-nums'
        }, centerValue);
        var centerLblEl = svgEl('text', {
            x: cx,
            y: cy + 20,
            'text-anchor': 'middle',
            fill: pal.muted,
            'font-size': '10',
            'font-weight': '800',
            'letter-spacing': '0.06em'
        }, truncateLabel(centerLabel.toUpperCase(), 14));

        var legend = htmlEl('ul', 'cnm-gc-donut-legend');
        var sliceEls = [];
        var legendEls = [];

        function setHighlight(idx) {
            if (idx < 0) {
                wrap.classList.remove('has-hover');
                for (var k = 0; k < sliceEls.length; k++) {
                    if (sliceEls[k]) sliceEls[k].classList.remove('is-active');
                    if (legendEls[k]) legendEls[k].classList.remove('is-active');
                }
                centerValEl.textContent = centerValue;
                centerLblEl.textContent = truncateLabel(centerLabel.toUpperCase(), 14);
                return;
            }
            wrap.classList.add('has-hover');
            for (var j = 0; j < slices.length; j++) {
                var active = (j === idx);
                if (sliceEls[j]) sliceEls[j].classList.toggle('is-active', active);
                if (legendEls[j]) legendEls[j].classList.toggle('is-active', active);
            }
            var s = slices[idx];
            var v = Math.max(0, safeNum(s.value, 0));
            var pct = total > 0 ? Math.round((v / total) * 100) : 0;
            centerValEl.textContent = pct + '%';
            centerLblEl.textContent = truncateLabel(String(s.label || '').toUpperCase(), 14);
        }

        if (total <= 0) {
            svg.appendChild(svgEl('circle', {
                cx: cx,
                cy: cy,
                r: r,
                fill: 'none',
                stroke: pal.target,
                'stroke-opacity': '0.45',
                'stroke-width': '3',
                'stroke-dasharray': '6 6'
            }));
        }

        var accumLen = 0;
        var gapPx = positiveCount > 1 ? 3.5 : 0;

        for (var si = 0; si < slices.length; si++) {
            var sl = slices[si];
            var val = Math.max(0, safeNum(sl.value, 0));
            var col = String(sl.color || defaultColors[si % defaultColors.length]);
            var pct = total > 0 ? Math.round((val / total) * 100) : 0;
            var segLen = total > 0 ? (val / total) * C : 0;

            var sliceCircle = null;
            if (val > 0 && total > 0) {
                var drawLen = Math.max(2, segLen - gapPx);
                sliceCircle = svgEl('circle', {
                    class: 'cnm-gc-donut-slice',
                    cx: cx,
                    cy: cy,
                    r: r,
                    fill: 'none',
                    stroke: col,
                    'stroke-width': '18',
                    'stroke-dasharray': drawLen.toFixed(2) + ' ' + C.toFixed(2),
                    'stroke-dashoffset': (-accumLen).toFixed(2),
                    transform: 'rotate(-90 ' + cx + ' ' + cy + ')'
                });
                (function (index, labelStr, vNum, pNum) {
                    bindTooltipTarget(sliceCircle, labelStr, formatCompact(vNum) + ' (' + pNum + '%)', function (hov) {
                        setHighlight(hov ? index : -1);
                    });
                })(si, String(sl.label || ''), val, pct);
                svg.appendChild(sliceCircle);
                accumLen += segLen;
            }
            sliceEls.push(sliceCircle);

            // Legend row
            var li = htmlEl('li', 'cnm-gc-donut-item');
            var left = htmlEl('span', 'cnm-gc-donut-item-left');
            var dot = htmlEl('span', 'cnm-gc-donut-dot');
            dot.style.backgroundColor = col;
            left.appendChild(dot);
            left.appendChild(htmlEl('span', 'cnm-gc-donut-name', String(sl.label || 'Item')));
            li.appendChild(left);
            li.appendChild(htmlEl('span', 'cnm-gc-donut-num', formatCompact(val) + ' · ' + pct + '%'));

            (function (index, labelStr, vNum, pNum) {
                bindTooltipTarget(li, labelStr, formatCompact(vNum) + ' (' + pNum + '%)', function (hov) {
                    setHighlight(hov ? index : -1);
                });
            })(si, String(sl.label || ''), val, pct);

            legend.appendChild(li);
            legendEls.push(li);
        }

        svg.appendChild(centerValEl);
        svg.appendChild(centerLblEl);
        svgBox.appendChild(svg);
        wrap.appendChild(svgBox);
        wrap.appendChild(legend);
        container.appendChild(wrap);
    }

    /* =========================================================================
     * 6. VERTICAL BARS (Animated gradient rounded column chart + target line)
     * ========================================================================= */
    function renderVerticalBars(container, data, animate) {
        var pal = getPalette();
        var acc = getAccent(data.accent || 'gold');
        var hitAcc = getAccent('emerald');
        var unit = String(data.unit || 'XP');
        var target = safeNum(data.target, 0);
        var bars = Array.isArray(data.bars) && data.bars.length > 0 ? data.bars : [
            { label: 'Mon', value: 0 }, { label: 'Tue', value: 0 }, { label: 'Wed', value: 0 },
            { label: 'Thu', value: 0 }, { label: 'Fri', value: 0 }, { label: 'Sat', value: 0 },
            { label: 'Sun', value: 0 }
        ];

        var W = 360;
        var H = 176;
        var padL = 38;
        var padR = 14;
        var padT = 24;
        var padB = 30;
        var plotW = W - padL - padR;
        var plotH = H - padT - padB;
        var baseY = padT + plotH;

        var maxVal = Math.max(target, 10);
        for (var i = 0; i < bars.length; i++) {
            maxVal = Math.max(maxVal, safeNum(bars[i].value, 0));
        }
        var maxY = niceScaleMax(maxVal);

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 ' + W + ' ' + H,
            role: 'img',
            'aria-label': 'Column chart'
        });
        var defs = svgEl('defs');
        var barGrad = addLinearGradient(defs, uid('vbar'), '0%', '0%', '0%', '100%', [
            { offset: '0%', color: acc.b },
            { offset: '100%', color: acc.a }
        ]);
        var hitGrad = addLinearGradient(defs, uid('vbar-hit'), '0%', '0%', '0%', '100%', [
            { offset: '0%', color: hitAcc.b },
            { offset: '100%', color: hitAcc.a }
        ]);
        svg.appendChild(defs);

        // Gridlines & Y labels
        for (var g = 0; g <= 3; g++) {
            var frac = g / 3;
            var gy = baseY - (frac * plotH);
            svg.appendChild(svgEl('line', {
                x1: padL,
                y1: gy.toFixed(1),
                x2: W - padR,
                y2: gy.toFixed(1),
                stroke: pal.grid,
                'stroke-dasharray': g === 0 ? 'none' : '3 3',
                'stroke-width': '1'
            }));
            svg.appendChild(svgEl('text', {
                x: padL - 6,
                y: (gy + 3.5).toFixed(1),
                'text-anchor': 'end',
                fill: pal.muted,
                'font-size': '9.5',
                'font-weight': '700',
                'font-variant-numeric': 'tabular-nums'
            }, formatCompact(Math.round(maxY * frac))));
        }

        // Columns
        var slotW = plotW / bars.length;
        var barW = clamp(slotW * 0.56, 12, 34);
        var animatedBars = [];

        for (var bi = 0; bi < bars.length; bi++) {
            var b = bars[bi];
            var v = Math.max(0, safeNum(b.value, 0));
            var bx = padL + (bi * slotW) + ((slotW - barW) / 2);
            var h = v > 0 ? Math.max(6, (v / maxY) * plotH) : 3;
            var by = baseY - h;
            var reachedTarget = (target > 0 && v >= target);

            // Soft rail behind column
            svg.appendChild(svgEl('rect', {
                x: bx.toFixed(1),
                y: padT,
                width: barW.toFixed(1),
                height: plotH,
                rx: '5',
                fill: pal.trackSoft
            }));

            var rect = svgEl('rect', {
                class: 'cnm-gc-bar-rect',
                x: bx.toFixed(1),
                y: (animate && !isReducedMotion()) ? (baseY - 3).toFixed(1) : by.toFixed(1),
                width: barW.toFixed(1),
                height: (animate && !isReducedMotion()) ? '3' : h.toFixed(1),
                rx: '5',
                fill: v > 0 ? (reachedTarget ? hitGrad : barGrad) : pal.track
            });
            svg.appendChild(rect);
            animatedBars.push({ el: rect, y: by, h: h });

            // Value text above bar when non-zero
            if (v > 0) {
                svg.appendChild(svgEl('text', {
                    x: (bx + barW / 2).toFixed(1),
                    y: Math.max(12, by - 5).toFixed(1),
                    'text-anchor': 'middle',
                    fill: reachedTarget ? hitAcc.solid : pal.textSecondary,
                    'font-size': '9.5',
                    'font-weight': '800',
                    'font-variant-numeric': 'tabular-nums'
                }, formatCompact(v)));
            }

            // X label
            svg.appendChild(svgEl('text', {
                x: (bx + barW / 2).toFixed(1),
                y: (H - 10).toFixed(1),
                'text-anchor': 'middle',
                fill: pal.muted,
                'font-size': '10',
                'font-weight': '700'
            }, truncateLabel(String(b.label || ''), 6)));

            // Full-slot hover hit target
            var hit = svgEl('rect', {
                x: (padL + bi * slotW).toFixed(1),
                y: padT,
                width: slotW.toFixed(1),
                height: plotH + 18,
                fill: 'transparent'
            });
            var tipText = Math.round(v) + (unit ? ' ' + unit : '');
            if (target > 0) {
                tipText += reachedTarget
                    ? ' · Target reached'
                    : (' · ' + Math.round(target - v) + ' ' + unit + ' to target');
            }
            (function (rEl) {
                bindTooltipTarget(hit, String(b.label || 'Day'), tipText, function (hov) {
                    rEl.setAttribute('opacity', hov ? '0.82' : '1');
                });
            })(rect);
            svg.appendChild(hit);
        }

        // Dashed Target Reference Line (drawn above columns)
        if (target > 0 && target <= maxY) {
            var ty = baseY - ((target / maxY) * plotH);
            svg.appendChild(svgEl('line', {
                x1: padL,
                y1: ty.toFixed(1),
                x2: W - padR,
                y2: ty.toFixed(1),
                stroke: pal.target,
                'stroke-width': '1.6',
                'stroke-dasharray': '5 4'
            }));
            var tagText = 'Target ' + formatCompact(target) + (unit ? ' ' + unit : '');
            var tagW = Math.min(110, (tagText.length * 5.6) + 12);
            var tagX = W - padR - tagW;
            var tagY = Math.max(4, ty - 16);
            svg.appendChild(svgEl('rect', {
                x: tagX.toFixed(1),
                y: tagY.toFixed(1),
                width: tagW.toFixed(1),
                height: '14',
                rx: '7',
                fill: pal.light ? '#FEF3C7' : '#1E293B',
                stroke: pal.target,
                'stroke-width': '1'
            }));
            svg.appendChild(svgEl('text', {
                x: (tagX + tagW / 2).toFixed(1),
                y: (tagY + 10).toFixed(1),
                'text-anchor': 'middle',
                fill: pal.light ? '#92400E' : '#F8D47C',
                'font-size': '8.8',
                'font-weight': '800'
            }, tagText));
        }

        container.appendChild(svg);

        if (animate && !isReducedMotion()) {
            root.requestAnimationFrame(function () {
                for (var k = 0; k < animatedBars.length; k++) {
                    animatedBars[k].el.setAttribute('y', animatedBars[k].y.toFixed(1));
                    animatedBars[k].el.setAttribute('height', animatedBars[k].h.toFixed(1));
                }
            });
        }
    }

    /* =========================================================================
     * 7. HEATMAP GRID (56-day 8x7 glowing intensity matrix)
     * ========================================================================= */
    function renderHeatmapGrid(container, data) {
        var pal = getPalette();
        var rawDays = Array.isArray(data.days) ? data.days : [];
        var days = [];
        for (var i = 0; i < 56; i++) {
            var idx = rawDays.length - 56 + i;
            if (idx >= 0 && rawDays[idx]) {
                days.push(rawDays[idx]);
            } else {
                days.push({ date: 'Day ' + (i + 1), level: 0, xp: 0, mins: 0 });
            }
        }

        var cols = 8;
        var rows = 7;
        var W = 336;
        var H = 166;
        var padL = 32;
        var padT = 14;
        var cellW = 30;
        var cellH = 14;
        var gapX = 6;
        var gapY = 4.5;

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 ' + W + ' ' + H,
            role: 'img',
            'aria-label': '56-day study consistency heatmap'
        });

        var rowLabels = ['D1', '', 'D3', '', 'D5', '', 'D7'];
        for (var r = 0; r < rows; r++) {
            if (rowLabels[r]) {
                svg.appendChild(svgEl('text', {
                    x: padL - 7,
                    y: (padT + r * (cellH + gapY) + 10.5).toFixed(1),
                    'text-anchor': 'end',
                    fill: pal.muted,
                    'font-size': '9',
                    'font-weight': '700'
                }, rowLabels[r]));
            }
        }

        var activeDays = 0;
        for (var dIdx = 0; dIdx < 56; dIdx++) {
            var c = Math.floor(dIdx / rows);
            var row = dIdx % rows;
            var item = days[dIdx];
            var lvl = clamp(Math.round(safeNum(item.level, 0)), 0, 4);
            var xp = Math.max(0, Math.round(safeNum(item.xp, 0)));
            var mins = Math.max(0, Math.round(safeNum(item.mins, 0)));
            if (lvl > 0 || xp > 0 || mins > 0) {
                activeDays++;
            }

            var x = padL + c * (cellW + gapX);
            var y = padT + row * (cellH + gapY);
            var isToday = (dIdx === 55);

            var cell = svgEl('rect', {
                class: 'cnm-gc-heat-cell',
                x: x.toFixed(1),
                y: y.toFixed(1),
                width: cellW,
                height: cellH,
                rx: '3.5',
                fill: pal.heat[lvl],
                stroke: isToday ? pal.target : (lvl === 0 ? pal.grid : 'transparent'),
                'stroke-width': isToday ? '1.6' : '0.8'
            });

            var dateTitle = String(item.date || ('Day ' + (dIdx + 1))) + (isToday ? ' (Today)' : '');
            var cellBody = (xp > 0 || mins > 0)
                ? ('+' + xp + ' XP · ' + mins + 'm focus')
                : '0 XP · 0m focus';
            bindTooltipTarget(cell, dateTitle, cellBody);
            svg.appendChild(cell);
        }

        // Bottom summary + intensity legend
        var footY = 156;
        svg.appendChild(svgEl('text', {
            x: padL,
            y: footY,
            fill: pal.textSecondary,
            'font-size': '10',
            'font-weight': '700',
            'font-variant-numeric': 'tabular-nums'
        }, activeDays + ' / 56 active days'));

        var legX = W - 112;
        svg.appendChild(svgEl('text', {
            x: legX - 6,
            y: footY,
            'text-anchor': 'end',
            fill: pal.muted,
            'font-size': '9.5',
            'font-weight': '700'
        }, 'Less'));

        for (var l = 0; l < 5; l++) {
            svg.appendChild(svgEl('rect', {
                x: legX + (l * 14),
                y: footY - 8.5,
                width: '10',
                height: '10',
                rx: '2.5',
                fill: pal.heat[l],
                stroke: l === 0 ? pal.grid : 'none',
                'stroke-width': '0.7'
            }));
        }

        svg.appendChild(svgEl('text', {
            x: legX + 74,
            y: footY,
            fill: pal.muted,
            'font-size': '9.5',
            'font-weight': '700'
        }, 'More'));

        container.appendChild(svg);
    }

    /* =========================================================================
     * 8. FUNNEL BARS (Tapered horizontal recovery / conversion stages)
     * ========================================================================= */
    function renderFunnelBars(container, data) {
        var pal = getPalette();
        var fallbackColors = ['#F59E0B', '#38BDF8', '#34D399', '#A78BFA'];
        var stages = Array.isArray(data.stages) && data.stages.length > 0 ? data.stages : [
            { label: 'Captured', value: 0, color: '#F59E0B' },
            { label: 'Active Queue', value: 0, color: '#38BDF8' },
            { label: 'Squashed', value: 0, color: '#34D399' }
        ];

        var W = 360;
        var rowH = 38;
        var H = (stages.length * rowH) + 12;
        var labelW = 114;
        var trackX = labelW + 6;
        var trackW = 180;
        var badgeX = trackX + trackW + 10;
        var badgeW = W - badgeX - 4;

        var maxVal = 0;
        for (var i = 0; i < stages.length; i++) {
            maxVal = Math.max(maxVal, safeNum(stages[i].value, 0));
        }

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 ' + W + ' ' + H,
            role: 'img',
            'aria-label': 'Recovery funnel stages'
        });
        var defs = svgEl('defs');
        svg.appendChild(defs);

        var firstVal = Math.max(0, safeNum(stages[0].value, 0));

        for (var si = 0; si < stages.length; si++) {
            var st = stages[si];
            var val = Math.max(0, safeNum(st.value, 0));
            var col = String(st.color || fallbackColors[si % fallbackColors.length]);
            var y = 6 + (si * rowH);
            var barH = 24;

            var grad = addLinearGradient(defs, uid('funnel'), '0%', '0%', '100%', '0%', [
                { offset: '0%', color: col, opacity: '0.92' },
                { offset: '100%', color: col, opacity: '0.58' }
            ]);

            // Stage label
            svg.appendChild(svgEl('text', {
                x: '2',
                y: (y + 16).toFixed(1),
                fill: pal.textSecondary,
                'font-size': '11',
                'font-weight': '700'
            }, truncateLabel(String(st.label || ''), 16)));

            // Recessed track
            svg.appendChild(svgEl('rect', {
                x: trackX,
                y: y,
                width: trackW,
                height: barH,
                rx: '6',
                fill: pal.trackSoft,
                stroke: pal.grid,
                'stroke-width': '0.9'
            }));

            // Tapered bar polygon (graceful stepped visual guide if all 0)
            var ratio;
            var emptyMode = (maxVal <= 0);
            if (emptyMode) {
                ratio = Math.max(0.28, 1 - (si * 0.2));
            } else {
                ratio = val > 0 ? Math.max(0.14, val / maxVal) : 0.06;
            }
            var topW = trackW * ratio;
            var botW = Math.max(8, topW - 9);
            var polyPts = [
                trackX + ',' + y,
                (trackX + topW).toFixed(1) + ',' + y,
                (trackX + botW).toFixed(1) + ',' + (y + barH),
                trackX + ',' + (y + barH)
            ].join(' ');

            var barPoly = svgEl('polygon', {
                points: polyPts,
                fill: grad,
                opacity: emptyMode ? '0.26' : (val > 0 ? '0.95' : '0.22')
            });
            svg.appendChild(barPoly);

            // Numeric badge pill on right
            var badgeText = st.displayValue !== undefined
                ? String(st.displayValue)
                : ((st.prefix ? String(st.prefix) : '') + formatCompact(val) + (st.suffix ? String(st.suffix) : ''));

            svg.appendChild(svgEl('rect', {
                x: badgeX,
                y: y + 1,
                width: badgeW,
                height: barH - 2,
                rx: '11',
                fill: pal.light ? '#F8FAFC' : 'rgba(15, 23, 42, 0.72)',
                stroke: col,
                'stroke-width': '1.2'
            }));
            svg.appendChild(svgEl('text', {
                x: (badgeX + badgeW / 2).toFixed(1),
                y: (y + 16).toFixed(1),
                'text-anchor': 'middle',
                fill: pal.text,
                'font-size': '11',
                'font-weight': '800',
                'font-variant-numeric': 'tabular-nums'
            }, truncateLabel(badgeText, 8)));

            // Full-row interactive hit target
            var hit = svgEl('rect', {
                x: '0',
                y: y - 2,
                width: W,
                height: barH + 6,
                fill: 'transparent'
            });
            var tipBody = badgeText;
            if (si > 0 && firstVal > 0 && !st.prefix) {
                tipBody += ' (' + Math.round((val / firstVal) * 100) + '% of stage 1)';
            }
            (function (pEl, baseOp) {
                bindTooltipTarget(hit, String(st.label || 'Stage'), tipBody, function (hov) {
                    pEl.setAttribute('opacity', hov ? '1' : baseOp);
                });
            })(barPoly, emptyMode ? '0.26' : (val > 0 ? '0.95' : '0.22'));
            svg.appendChild(hit);
        }

        container.appendChild(svg);
    }

    /* =========================================================================
     * 9. RIVAL RACE TRACK (Horizontal league track with promotion finish line)
     * ========================================================================= */
    function renderRivalRaceTrack(container, data) {
        var pal = getPalette();
        var gold = getAccent('gold');
        var cyan = getAccent('cyan');
        var emerald = getAccent('emerald');

        var myLabel = String(data.myLabel || 'You');
        var myScore = Math.max(0, safeNum(data.myScore, 0));
        var promoCutoff = Math.max(10, safeNum(data.promoCutoff, 400));
        var leaderScore = Math.max(promoCutoff, safeNum(data.leaderScore, 500));
        var unit = String(data.unit || 'XP');
        var rivals = Array.isArray(data.rivals) ? data.rivals.slice(0, 4) : [];

        var maxScore = Math.max(leaderScore, promoCutoff, myScore, 100);
        for (var i = 0; i < rivals.length; i++) {
            maxScore = Math.max(maxScore, safeNum(rivals[i].score, 0));
        }
        maxScore = maxScore * 1.08;

        var W = 480;
        var H = 136;
        var trackX = 24;
        var trackW = 432;
        var trackY = 66;
        var trackH = 16;

        function scoreToX(sc) {
            return trackX + (clamp(safeNum(sc, 0) / maxScore, 0, 1) * trackW);
        }

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 ' + W + ' ' + H,
            role: 'img',
            'aria-label': 'Weekly league race track'
        });
        var defs = svgEl('defs');
        var trailGrad = addLinearGradient(defs, uid('race'), '0%', '0%', '100%', '0%', [
            { offset: '0%', color: cyan.a },
            { offset: '100%', color: gold.a }
        ]);
        svg.appendChild(defs);

        // Recessed track lane
        svg.appendChild(svgEl('rect', {
            x: trackX,
            y: trackY,
            width: trackW,
            height: trackH,
            rx: '8',
            fill: pal.track,
            stroke: pal.grid,
            'stroke-width': '1'
        }));

        // Promotion Zone shaded lane
        var promoX = scoreToX(promoCutoff);
        svg.appendChild(svgEl('rect', {
            x: promoX.toFixed(1),
            y: trackY,
            width: Math.max(6, (trackX + trackW) - promoX).toFixed(1),
            height: trackH,
            rx: '6',
            fill: pal.promoBg
        }));

        // Distance ticks along track
        for (var tk = 0; tk <= 4; tk++) {
            var tx = trackX + (trackW * (tk / 4));
            svg.appendChild(svgEl('line', {
                x1: tx.toFixed(1),
                y1: trackY + trackH + 3,
                x2: tx.toFixed(1),
                y2: trackY + trackH + 8,
                stroke: pal.grid,
                'stroke-width': '1.2'
            }));
        }

        // Player luminous trail
        var myX = scoreToX(myScore);
        if (myX > trackX + 2) {
            svg.appendChild(svgEl('rect', {
                x: trackX,
                y: trackY + 2,
                width: Math.max(8, myX - trackX).toFixed(1),
                height: trackH - 4,
                rx: '6',
                fill: trailGrad
            }));
        }

        // Vertical Top-5 Promotion Finish Line
        svg.appendChild(svgEl('line', {
            x1: promoX.toFixed(1),
            y1: '24',
            x2: promoX.toFixed(1),
            y2: '106',
            stroke: emerald.solid,
            'stroke-width': '2',
            'stroke-dasharray': '4 3'
        }));

        var promoTagX = clamp(promoX, 82, W - 82);
        svg.appendChild(svgEl('rect', {
            x: (promoTagX - 74).toFixed(1),
            y: '6',
            width: '148',
            height: '18',
            rx: '9',
            fill: pal.light ? '#ECFDF5' : 'rgba(16, 185, 129, 0.18)',
            stroke: emerald.solid,
            'stroke-width': '1.1'
        }));
        svg.appendChild(svgEl('text', {
            x: promoTagX.toFixed(1),
            y: '18',
            'text-anchor': 'middle',
            fill: pal.light ? '#065F46' : '#6EE7B7',
            'font-size': '9.2',
            'font-weight': '800',
            'letter-spacing': '0.04em'
        }, 'TOP-5 PROMO · ' + formatCompact(promoCutoff) + ' ' + unit));

        // Rival pins
        for (var ri = 0; ri < rivals.length; ri++) {
            var rv = rivals[ri];
            var rvScore = Math.max(0, safeNum(rv.score, 0));
            var rx = scoreToX(rvScore);
            var cyR = trackY + (trackH / 2);

            var rPin = svgEl('circle', {
                cx: rx.toFixed(1),
                cy: cyR.toFixed(1),
                r: '6',
                fill: pal.light ? '#FFFFFF' : '#0F172A',
                stroke: cyan.solid,
                'stroke-width': '2.4'
            });
            svg.appendChild(rPin);

            var labelAboveY = (ri % 2 === 0) ? 46 : 36;
            svg.appendChild(svgEl('text', {
                x: clamp(rx, 40, W - 40).toFixed(1),
                y: labelAboveY,
                'text-anchor': 'middle',
                fill: pal.muted,
                'font-size': '9.5',
                'font-weight': '700'
            }, truncateLabel(String(rv.label || 'Rival'), 11)));

            var rHit = svgEl('circle', {
                cx: rx.toFixed(1),
                cy: cyR.toFixed(1),
                r: '13',
                fill: 'transparent'
            });
            var gapVsMe = Math.round(rvScore - myScore);
            var relText = gapVsMe > 0
                ? (gapVsMe + ' ' + unit + ' ahead of you')
                : (gapVsMe < 0 ? (Math.abs(gapVsMe) + ' ' + unit + ' behind you') : 'Tied with you');
            bindTooltipTarget(rHit, String(rv.label || 'Rival'), formatCompact(rvScore) + ' ' + unit + ' · ' + relText);
            svg.appendChild(rHit);
        }

        // Player glowing marker
        var cyMe = trackY + (trackH / 2);
        svg.appendChild(svgEl('circle', {
            class: 'cnm-gc-pulse-ring',
            cx: myX.toFixed(1),
            cy: cyMe.toFixed(1),
            r: '14',
            fill: gold.soft,
            stroke: gold.solid,
            'stroke-width': '1.5'
        }));
        svg.appendChild(svgEl('circle', {
            cx: myX.toFixed(1),
            cy: cyMe.toFixed(1),
            r: '8.5',
            fill: gold.solid,
            stroke: pal.light ? '#FFFFFF' : '#09111F',
            'stroke-width': '2.2'
        }));
        svg.appendChild(svgEl('circle', {
            cx: myX.toFixed(1),
            cy: cyMe.toFixed(1),
            r: '3',
            fill: pal.light ? '#FFFFFF' : '#09111F'
        }));

        // Player callout pill below track (clamped safely inside viewport)
        var myCallX = clamp(myX, 68, W - 68);
        svg.appendChild(svgEl('rect', {
            x: (myCallX - 64).toFixed(1),
            y: '104',
            width: '128',
            height: '22',
            rx: '11',
            fill: pal.light ? '#FEF3C7' : 'rgba(242, 184, 75, 0.20)',
            stroke: gold.solid,
            'stroke-width': '1.2'
        }));
        svg.appendChild(svgEl('text', {
            x: myCallX.toFixed(1),
            y: '118.5',
            'text-anchor': 'middle',
            fill: pal.light ? '#92400E' : '#F8D47C',
            'font-size': '10',
            'font-weight': '800',
            'font-variant-numeric': 'tabular-nums'
        }, truncateLabel(myLabel, 10) + ' · ' + formatCompact(myScore) + ' ' + unit));

        var myHit = svgEl('circle', {
            cx: myX.toFixed(1),
            cy: cyMe.toFixed(1),
            r: '16',
            fill: 'transparent'
        });
        var diffPromo = Math.round(promoCutoff - myScore);
        var myStatus = diffPromo <= 0
            ? 'Inside Top-5 Promotion Zone'
            : (diffPromo + ' ' + unit + ' to Top-5 Promotion');
        bindTooltipTarget(myHit, myLabel + ' (You)', Math.round(myScore) + ' ' + unit + ' · ' + myStatus);
        svg.appendChild(myHit);

        container.appendChild(svg);
    }

    /* =========================================================================
     * 10. SKILL CONSTELLATION (Connected glowing orbs: done / active / locked)
     * ========================================================================= */
    function renderSkillConstellation(container, data) {
        var pal = getPalette();
        var gold = getAccent('gold');
        var emerald = getAccent('emerald');

        var nodes = Array.isArray(data.nodes) && data.nodes.length > 0 ? data.nodes.slice(0, 8) : [
            { label: 'Bronze', state: 'active', meta: 'Current' },
            { label: 'Silver', state: 'locked', meta: 'Locked' },
            { label: 'Gold', state: 'locked', meta: 'Locked' },
            { label: 'Platinum', state: 'locked', meta: 'Locked' },
            { label: 'Diamond', state: 'locked', meta: 'Locked' },
            { label: 'Titan', state: 'locked', meta: 'Locked' }
        ];

        var W = 480;
        var H = 132;
        var padX = 44;
        var spanW = W - (padX * 2);
        var count = nodes.length;

        var svg = svgEl('svg', {
            class: 'cnm-gc-svg',
            viewBox: '0 0 ' + W + ' ' + H,
            role: 'img',
            'aria-label': 'Milestone skill constellation'
        });
        var defs = svgEl('defs');
        var doneGrad = addLinearGradient(defs, uid('orb-done'), '0%', '0%', '100%', '100%', [
            { offset: '0%', color: emerald.b },
            { offset: '100%', color: emerald.a }
        ]);
        var activeGrad = addLinearGradient(defs, uid('orb-act'), '0%', '0%', '100%', '100%', [
            { offset: '0%', color: gold.b },
            { offset: '100%', color: gold.a }
        ]);
        svg.appendChild(defs);

        // Subtle constellation background starlight dots
        var stars = [[30, 22], [105, 16], [190, 28], [280, 14], [365, 26], [446, 18], [148, 80], [330, 76]];
        for (var st = 0; st < stars.length; st++) {
            svg.appendChild(svgEl('circle', {
                cx: stars[st][0],
                cy: stars[st][1],
                r: '1.4',
                fill: pal.starDust
            }));
        }

        // Compute node coordinates along a gentle constellation wave
        var pts = [];
        for (var i = 0; i < count; i++) {
            var frac = count === 1 ? 0.5 : (i / (count - 1));
            var nx = padX + (frac * spanW);
            var ny = 52 + ((i % 2 === 0) ? 8 : -8);
            var state = String(nodes[i].state || 'locked').toLowerCase();
            if (state !== 'done' && state !== 'active') {
                state = 'locked';
            }
            pts.push({
                x: nx,
                y: ny,
                state: state,
                label: String(nodes[i].label || ('Node ' + (i + 1))),
                meta: String(nodes[i].meta || '')
            });
        }

        // Connecting SVG lines
        for (var li = 0; li < pts.length - 1; li++) {
            var a = pts[li];
            var b = pts[li + 1];
            var isLit = (a.state === 'done' && b.state !== 'locked');
            svg.appendChild(svgEl('line', {
                x1: a.x.toFixed(1),
                y1: a.y.toFixed(1),
                x2: b.x.toFixed(1),
                y2: b.y.toFixed(1),
                stroke: isLit ? emerald.solid : pal.grid,
                'stroke-width': isLit ? '2.8' : '2',
                'stroke-dasharray': isLit ? 'none' : '5 4',
                'stroke-linecap': 'round'
            }));
        }

        // Render orbs
        var maxLabelChars = count >= 6 ? 10 : 14;
        for (var ni = 0; ni < pts.length; ni++) {
            var p = pts[ni];
            var group = svgEl('g');

            if (p.state === 'active') {
                group.appendChild(svgEl('circle', {
                    class: 'cnm-gc-pulse-ring',
                    cx: p.x.toFixed(1),
                    cy: p.y.toFixed(1),
                    r: '21',
                    fill: gold.soft,
                    stroke: gold.solid,
                    'stroke-width': '1.4',
                    'stroke-dasharray': '4 3'
                }));
                group.appendChild(svgEl('circle', {
                    cx: p.x.toFixed(1),
                    cy: p.y.toFixed(1),
                    r: '14',
                    fill: activeGrad,
                    stroke: pal.light ? '#FFFFFF' : '#09111F',
                    'stroke-width': '2'
                }));
                // Crisp 4-point star emblem inside active orb
                group.appendChild(svgEl('polygon', {
                    points: [
                        p.x + ',' + (p.y - 6),
                        (p.x + 2.2) + ',' + (p.y - 2.2),
                        (p.x + 6) + ',' + p.y,
                        (p.x + 2.2) + ',' + (p.y + 2.2),
                        p.x + ',' + (p.y + 6),
                        (p.x - 2.2) + ',' + (p.y + 2.2),
                        (p.x - 6) + ',' + p.y,
                        (p.x - 2.2) + ',' + (p.y - 2.2)
                    ].join(' '),
                    fill: pal.light ? '#FFFFFF' : '#09111F'
                }));
            } else if (p.state === 'done') {
                group.appendChild(svgEl('circle', {
                    cx: p.x.toFixed(1),
                    cy: p.y.toFixed(1),
                    r: '12.5',
                    fill: doneGrad,
                    stroke: pal.light ? '#FFFFFF' : '#09111F',
                    'stroke-width': '1.8'
                }));
                // Crisp vector checkmark
                group.appendChild(svgEl('polyline', {
                    points: (p.x - 4.5).toFixed(1) + ',' + (p.y + 0.3).toFixed(1) + ' ' +
                            (p.x - 1.2).toFixed(1) + ',' + (p.y + 3.8).toFixed(1) + ' ' +
                            (p.x + 5.2).toFixed(1) + ',' + (p.y - 3.5).toFixed(1),
                    fill: 'none',
                    stroke: pal.light ? '#FFFFFF' : '#09111F',
                    'stroke-width': '2.3',
                    'stroke-linecap': 'round',
                    'stroke-linejoin': 'round'
                }));
            } else {
                group.appendChild(svgEl('circle', {
                    cx: p.x.toFixed(1),
                    cy: p.y.toFixed(1),
                    r: '11',
                    fill: pal.lockedFill,
                    stroke: pal.lockedStroke,
                    'stroke-width': '1.8'
                }));
                group.appendChild(svgEl('circle', {
                    cx: p.x.toFixed(1),
                    cy: p.y.toFixed(1),
                    r: '3',
                    fill: pal.lockedStroke
                }));
            }

            // Label & meta
            group.appendChild(svgEl('text', {
                x: p.x.toFixed(1),
                y: '99',
                'text-anchor': 'middle',
                fill: p.state === 'active' ? gold.solid : (p.state === 'done' ? pal.text : pal.muted),
                'font-size': '10.5',
                'font-weight': p.state === 'locked' ? '600' : '800'
            }, truncateLabel(p.label, maxLabelChars)));

            if (p.meta) {
                group.appendChild(svgEl('text', {
                    x: p.x.toFixed(1),
                    y: '114',
                    'text-anchor': 'middle',
                    fill: pal.muted,
                    'font-size': '9',
                    'font-weight': '700'
                }, truncateLabel(p.meta, 12)));
            }

            var statusLabel = p.state === 'done' ? 'Completed' : (p.state === 'active' ? 'Active Milestone' : 'Upcoming');
            var tipBody = statusLabel + (p.meta ? ' · ' + p.meta : '');
            bindTooltipTarget(group, p.label, tipBody);
            svg.appendChild(group);
        }

        container.appendChild(svg);
    }

    /* =========================================================================
     * RENDER DISPATCHER & LIFECYCLE SYNC
     * ========================================================================= */
    var RENDERERS = {
        'radial-gauge': renderRadialGauge,
        'spider-radar': renderSpiderRadar,
        'area-sparkline': renderAreaSparkline,
        'segmented-xp-bar': renderSegmentedXpBar,
        'donut-ring': renderDonutRing,
        'vertical-bars': renderVerticalBars,
        'heatmap-grid': renderHeatmapGrid,
        'funnel-bars': renderFunnelBars,
        'rival-race-track': renderRivalRaceTrack,
        'skill-constellation': renderSkillConstellation
    };

    function mountOne(el, animate) {
        if (!el || !el.getAttribute) return false;
        var type = String(el.getAttribute('data-cnm-chart') || '').toLowerCase().trim();
        var renderer = RENDERERS[type];
        if (typeof renderer !== 'function') {
            return false;
        }
        var data = parseChartData(el);
        clearElement(el);
        try {
            renderer(el, data, Boolean(animate));
            el.setAttribute('data-cnm-chart-mounted', '1');
            return true;
        } catch (err) {
            // Never allow a single malformed widget to break the dashboard
            return false;
        }
    }

    function mountAll(options) {
        var opts = (options && typeof options === 'object') ? options : { animate: Boolean(options) };
        var animate = opts.animate !== undefined ? Boolean(opts.animate) : true;
        var nodes = doc.querySelectorAll('[data-cnm-chart]');
        var mounted = 0;
        for (var i = 0; i < nodes.length; i++) {
            if (mountOne(nodes[i], animate)) {
                mounted++;
            }
        }
        return mounted;
    }

    function scheduleRemount(animate) {
        if (observerScheduled) return;
        observerScheduled = true;
        root.requestAnimationFrame(function () {
            observerScheduled = false;
            hideTooltip();
            mountAll({ animate: Boolean(animate) });
        });
    }

    function bindLifecycleEvents() {
        root.addEventListener('cnm:mode-changed', function (ev) {
            var mode = ev && ev.detail && ev.detail.mode ? ev.detail.mode : getCurrentMode();
            hideTooltip();
            if (mode === 'gamified') {
                scheduleRemount(true);
            }
        });

        root.addEventListener('cnm:prefs-changed', function () {
            scheduleRemount(false);
        });

        root.addEventListener('scroll', hideTooltip, { passive: true });
        doc.addEventListener('keydown', function (ev) {
            if (ev && ev.key === 'Escape') {
                hideTooltip();
            }
        });

        // Watch direct html attribute mutations (theme / mode / reduced motion)
        if (typeof root.MutationObserver === 'function' && doc.documentElement) {
            var lastTheme = doc.documentElement.getAttribute('data-cnm-theme') || '';
            var lastMode = doc.documentElement.getAttribute('data-cnm-mode') || '';
            var lastMotion = doc.documentElement.getAttribute('data-cnm-motion') || '';

            var obs = new root.MutationObserver(function () {
                var html = doc.documentElement;
                if (!html) return;
                var nextTheme = html.getAttribute('data-cnm-theme') || '';
                var nextMode = html.getAttribute('data-cnm-mode') || '';
                var nextMotion = html.getAttribute('data-cnm-motion') || '';
                if (nextTheme !== lastTheme || nextMode !== lastMode || nextMotion !== lastMotion) {
                    var switchedToGamified = (nextMode === 'gamified' && lastMode !== 'gamified');
                    lastTheme = nextTheme;
                    lastMode = nextMode;
                    lastMotion = nextMotion;
                    if (nextMode === 'simple') {
                        hideTooltip();
                    } else {
                        scheduleRemount(switchedToGamified);
                    }
                }
            });
            obs.observe(doc.documentElement, {
                attributes: true,
                attributeFilter: ['data-cnm-theme', 'data-cnm-mode', 'data-cnm-motion']
            });
        }
    }

    function boot() {
        ensureTooltip();
        mountAll({ animate: true });
        bindLifecycleEvents();
    }

    root.CNM_GAMIFIED_CHARTS = {
        mountAll: mountAll,
        mountOne: mountOne,
        hideTooltip: hideTooltip,
        version: '1.0.0'
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
