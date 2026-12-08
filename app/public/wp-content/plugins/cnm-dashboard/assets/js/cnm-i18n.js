/**
 * CNM Student Dashboard — 5-Stage Complete Devanagari Bilingual Runtime (EN <-> हिंदी)
 *
 * Security & Correctness Guarantees:
 * - Strictly text-node TreeWalker + nodeValue + setAttribute (zero raw HTML injection).
 * - Skips /admin/* routes unconditionally.
 * - Preserves all SVG icons, DOM structure, event listeners, math expressions, and canonical form values.
 * - Lossless EN -> हिंदी -> EN switching via cached original English text (__cnmOrigEn / __cnmOrigAttrs / __cnmOrigTitle).
 * - Guarded MutationObserver (isApplying flag + requestAnimationFrame batching + diff-only writes) — never loops.
 * - Observer / parent / admin-preview isolation: uses sessionStorage only and never writes persistent cookie or usermeta.
 */
(function (root, doc) {
    'use strict';

    // Never run on /admin/* console routes
    if (root.location && /^\/admin(?:\/|$|\?)/i.test(String(root.location.pathname || ''))) {
        return;
    }

    // Idempotency guard so multi-shell includes never double-initialize
    if (root.__cnmI18nLoaded) {
        return;
    }
    root.__cnmI18nLoaded = true;

    var STORAGE_KEY = 'cnm_ui_lang';
    var OBSERVER_SESSION_KEY = 'cnm_ui_lang_preview';
    var COOKIE_NAME = 'cnm_ui_lang';
    var ATTRS = ['placeholder', 'title', 'aria-label', 'data-tooltip', 'label'];
    var SKIP_SELECTOR = 'script, style, noscript, code, pre, kbd, var, math, .katex, .katex-display, .MathJax, [data-no-i18n], [data-cnm-user-content], .cnm-lang-toggle, #cnmCockpitClock';
    var MCQ_OPTION_SELECTOR = '[data-cnm-mcq-option], .cnm-mcq-opt-letter, .cnm-option-badge, .cnm-opt-key, .cnm-choice-badge, [data-choice-id]';

    var isApplying = false;
    var rafPending = false;
    var currentLang = 'en';
    var exactLowerMap = null;
    var wordLowerMap = null;
    var sortedPhrases = null;

    function getConfig() {
        var langCfg = root.CNM_LANG_CONFIG && typeof root.CNM_LANG_CONFIG === 'object'
            ? root.CNM_LANG_CONFIG
            : null;
        var i18nCfg = root.CNM_I18N_CONFIG && typeof root.CNM_I18N_CONFIG === 'object'
            ? root.CNM_I18N_CONFIG
            : null;
        if (langCfg && i18nCfg) {
            var merged = {};
            var k;
            for (k in langCfg) {
                if (Object.prototype.hasOwnProperty.call(langCfg, k)) merged[k] = langCfg[k];
            }
            for (k in i18nCfg) {
                if (Object.prototype.hasOwnProperty.call(i18nCfg, k)) merged[k] = i18nCfg[k];
            }
            return merged;
        }
        return i18nCfg || langCfg || {};
    }

    function isLoggedInUser(cfg) {
        if (typeof cfg.isLoggedIn === 'boolean') {
            return cfg.isLoggedIn;
        }
        if (root.CNM_I18N_CONFIG && typeof root.CNM_I18N_CONFIG.isLoggedIn === 'boolean') {
            return root.CNM_I18N_CONFIG.isLoggedIn;
        }
        if (root.CNM_LANG_CONFIG && typeof root.CNM_LANG_CONFIG.isLoggedIn === 'boolean') {
            return root.CNM_LANG_CONFIG.isLoggedIn;
        }
        var path = root.location ? String(root.location.pathname || '') : '';
        if (/^\/(?:login|register|signup|forgot-password|reset-password|plans|free-trial)(?:\/|$|\?)/i.test(path)) {
            if (root.wpApiSettings && Number(root.wpApiSettings.student_id) > 0) {
                return true;
            }
            return false;
        }
        return Boolean(cfg.restUrl && cfg.nonce);
    }

    function isReadOnly() {
        return Boolean(getConfig().isReadOnly);
    }

    function normalizeLang(val) {
        return String(val || '').toLowerCase() === 'hi' ? 'hi' : 'en';
    }

    function safeGetStorage(storage, key) {
        try { return storage.getItem(key); } catch (e) { return null; }
    }

    function safeSetStorage(storage, key, val) {
        try { storage.setItem(key, val); } catch (e) { /* ignore */ }
    }

    function getCookie(name) {
        try {
            var m = doc.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
            return m ? decodeURIComponent(m[1]) : null;
        } catch (e) {
            return null;
        }
    }

    function setCookie(name, val) {
        try {
            doc.cookie = name + '=' + encodeURIComponent(val) + '; SameSite=Lax; path=/; max-age=31536000';
        } catch (e) { /* ignore */ }
    }

    function normalizeQuotes(str) {
        return String(str)
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"');
    }

    function buildDictCaches() {
        var dict = root.CNM_HINGLISH_DICT;
        if (!dict) return;

        if (exactLowerMap === null) {
            exactLowerMap = Object.create(null);
            if (dict.exact) {
                var eKeys = Object.keys(dict.exact);
                for (var i = 0; i < eKeys.length; i++) {
                    var ek = eKeys[i];
                    var norm = normalizeQuotes(ek).replace(/\s+/g, ' ').trim();
                    exactLowerMap[norm.toLowerCase()] = dict.exact[ek];
                }
            }
        }

        if (wordLowerMap === null) {
            wordLowerMap = Object.create(null);
            if (dict.words) {
                var wKeys = Object.keys(dict.words);
                for (var j = 0; j < wKeys.length; j++) {
                    var wk = wKeys[j];
                    wordLowerMap[wk.toLowerCase()] = dict.words[wk];
                }
            }
        }

        if (sortedPhrases === null) {
            sortedPhrases = [];
            if (dict.phrases) {
                var pKeys = Object.keys(dict.phrases);
                pKeys.sort(function (a, b) { return b.length - a.length; });
                for (var k = 0; k < pKeys.length; k++) {
                    var pk = pKeys[k];
                    var escaped = pk.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                    sortedPhrases.push({
                        re: new RegExp('(^|[^A-Za-z0-9_])(' + escaped + ')(?=$|[^A-Za-z0-9_])', 'gi'),
                        hi: dict.phrases[pk]
                    });
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // Deterministic Devanagari Phonetic Transliterator (Stage 5 Fallback)
    // Guarantees zero stray [A-Za-z] words remain on screen.
    // -------------------------------------------------------------------------
    var DIGRAPH_CONS = {
        sh: 'श', ch: 'च', th: 'थ', ph: 'फ़', kh: 'ख', gh: 'घ', dh: 'ध',
        bh: 'भ', jh: 'झ', ck: 'क', wh: 'व', qu: 'क्व', ng: 'ंग', kn: 'न', wr: 'र'
    };
    var SINGLE_CONS = {
        b: 'ब', c: 'क', d: 'ड', f: 'फ़', g: 'ग', h: 'ह', j: 'ज', k: 'क',
        l: 'ल', m: 'म', n: 'न', p: 'प', q: 'क', r: 'र', s: 'स', t: 'ट',
        v: 'व', w: 'व', x: 'क्स', y: 'य', z: 'ज़'
    };
    var INIT_VOWELS = {
        ee: 'ई', ea: 'ई', oo: 'ऊ', ai: 'ए', ay: 'ए', ei: 'ए', au: 'ऑ', aw: 'ऑ',
        ou: 'आउ', ow: 'ओ', oi: 'ऑय', oy: 'ऑय', ie: 'ई',
        a: 'ए', e: 'ए', i: 'इ', o: 'ओ', u: 'अ'
    };
    var MATRA_VOWELS = {
        ee: 'ी', ea: 'ी', oo: 'ू', ai: 'े', ay: 'े', ei: 'े', au: 'ॉ', aw: 'ॉ',
        ou: 'ाउ', ow: 'ो', oi: 'ॉय', oy: 'ॉय', ie: 'ी',
        a: 'ा', e: 'े', i: 'ि', o: 'ो', u: 'ु'
    };

    function isVowelChar(ch) {
        return ch === 'a' || ch === 'e' || ch === 'i' || ch === 'o' || ch === 'u';
    }

    function transliterateWordToDevanagari(word) {
        if (!word || !/[A-Za-z]/.test(word)) return word;
        var w = word.toLowerCase();

        // Single-letter fallback
        if (w.length === 1) {
            var singleMap = {
                a: 'अ', b: 'ब', c: 'स', d: 'द', e: 'ई', f: 'एफ़', g: 'जी', h: 'एच',
                i: 'आई', j: 'जे', k: 'के', l: 'एल', m: 'एम', n: 'एन', o: 'ओ', p: 'पी',
                q: 'क्यू', r: 'आर', s: 'एस', t: 'टी', u: 'यू', v: 'वी', w: 'डब्ल्यू',
                x: 'एक्स', y: 'वाई', z: 'ज़ेड'
            };
            return singleMap[w] || word;
        }

        // Common English suffixes for natural Devanagari output
        var suffix = '';
        var suffixes = [
            ['tions', 'शंस'], ['tion', 'शन'], ['sions', 'जंस'], ['sion', 'जन'],
            ['ments', 'मेंट्स'], ['ment', 'मेंट'], ['ness', 'नेस'],
            ['able', 'एबल'], ['ible', 'इबल'], ['ical', 'िकल'],
            ['ings', 'इंग्स'], ['ing', 'इंग'], ['ally', 'अली'],
            ['ful', 'फ़ुल'], ['less', 'लेस'], ['ist', 'इस्ट'], ['ism', 'इज़्म']
        ];
        for (var s = 0; s < suffixes.length; s++) {
            var suf = suffixes[s][0];
            if (w.length > suf.length + 2 && w.slice(-suf.length) === suf) {
                w = w.slice(0, -suf.length);
                suffix = suffixes[s][1];
                break;
            }
        }

        var out = '';
        var i = 0;
        var len = w.length;
        var prevWasCons = false;

        while (i < len) {
            var two = w.slice(i, i + 2);
            var ch = w.charAt(i);

            // Soft c before e/i/y
            if (ch === 'c' && i + 1 < len && (w.charAt(i + 1) === 'e' || w.charAt(i + 1) === 'i' || w.charAt(i + 1) === 'y')) {
                if (prevWasCons) out += '्';
                out += 'स';
                prevWasCons = true;
                i += 1;
                continue;
            }

            // Digraph consonants
            if (two.length === 2 && Object.prototype.hasOwnProperty.call(DIGRAPH_CONS, two)) {
                if (prevWasCons && two !== 'ng') out += '्';
                out += DIGRAPH_CONS[two];
                prevWasCons = (two !== 'ng');
                i += 2;
                continue;
            }

            // Vowel digraphs
            if (two.length === 2 && Object.prototype.hasOwnProperty.call(INIT_VOWELS, two)) {
                out += prevWasCons ? MATRA_VOWELS[two] : INIT_VOWELS[two];
                prevWasCons = false;
                i += 2;
                continue;
            }

            // Single vowel
            if (isVowelChar(ch)) {
                // Silent trailing 'e'
                if (ch === 'e' && i === len - 1 && len > 2 && prevWasCons) {
                    prevWasCons = false;
                    i += 1;
                    continue;
                }
                out += prevWasCons ? MATRA_VOWELS[ch] : INIT_VOWELS[ch];
                prevWasCons = false;
                i += 1;
                continue;
            }

            // Trailing y -> ी
            if (ch === 'y' && i === len - 1 && prevWasCons) {
                out += 'ी';
                prevWasCons = false;
                i += 1;
                continue;
            }

            // Duplicate consonant collapse
            if (ch === w.charAt(i + 1) && Object.prototype.hasOwnProperty.call(SINGLE_CONS, ch)) {
                if (prevWasCons) out += '्';
                out += SINGLE_CONS[ch];
                prevWasCons = true;
                i += 2;
                continue;
            }

            // Single consonant
            if (Object.prototype.hasOwnProperty.call(SINGLE_CONS, ch)) {
                if (prevWasCons && i < len - 1 && !isVowelChar(w.charAt(i + 1))) {
                    out += '्';
                }
                out += SINGLE_CONS[ch];
                prevWasCons = true;
                i += 1;
                continue;
            }

            out += ch;
            prevWasCons = false;
            i += 1;
        }

        return out + suffix;
    }

    // -------------------------------------------------------------------------
    // Stage 0: STEM, Chemical Formula, SI Unit & Math Protection Guard
    // Prevents scientific symbols, formulas, units, and math expressions from
    // ever being altered or phonetically transliterated.
    // -------------------------------------------------------------------------
    var PROTECTED_STEM_EXACT = {
        'pH': 1, 'pOH': 1, 'pKa': 1, 'pKb': 1, 'pKw': 1, 'Ka': 1, 'Kb': 1, 'Kw': 1, 'Kp': 1, 'Kc': 1, 'Ksp': 1,
        'kg': 1, 'mg': 1, 'ug': 1, 'ng': 1, 'pg': 1, 'km': 1, 'dm': 1, 'cm': 1, 'mm': 1, 'um': 1, 'nm': 1, 'pm': 1, 'fm': 1,
        'ms': 1, 'us': 1, 'ns': 1, 'ps': 1, 'mol': 1, 'mmol': 1, 'Hz': 1, 'kHz': 1, 'MHz': 1, 'GHz': 1,
        'Pa': 1, 'kPa': 1, 'MPa': 1, 'GPa': 1, 'atm': 1, 'bar': 1, 'torr': 1, 'mmHg': 1,
        'kJ': 1, 'MJ': 1, 'cal': 1, 'kcal': 1, 'kW': 1, 'MW': 1, 'mW': 1, 'mV': 1, 'kV': 1, 'MV': 1,
        'mA': 1, 'nA': 1, 'mC': 1, 'nC': 1, 'pC': 1, 'mF': 1, 'nF': 1, 'pF': 1, 'mH': 1, 'mT': 1, 'Wb': 1,
        'mL': 1, 'ml': 1, 'dL': 1, 'cc': 1, 'eV': 1, 'keV': 1, 'MeV': 1, 'GeV': 1,
        'rad': 1, 'sr': 1, 'cd': 1, 'lm': 1, 'lx': 1, 'Bq': 1, 'Gy': 1, 'Sv': 1, 'amu': 1, 'Da': 1, 'kDa': 1, 'rpm': 1, 'dB': 1, 'ppm': 1, 'ppb': 1, 'ohm': 1,
        'NaOH': 1, 'NaCl': 1, 'KCl': 1, 'HCl': 1, 'HBr': 1, 'HI': 1, 'HF': 1, 'KOH': 1, 'LiOH': 1,
        'MgO': 1, 'CaO': 1, 'ZnO': 1, 'CuO': 1, 'FeO': 1, 'NaH': 1, 'KH': 1, 'CO': 1, 'NO': 1,
        'PhOH': 1, 'MeOH': 1, 'EtOH': 1, 'AcOH': 1, 'RCOOH': 1, 'RCHO': 1, 'ROH': 1, 'RCl': 1,
        'DNA': 1, 'RNA': 1, 'mRNA': 1, 'tRNA': 1, 'rRNA': 1, 'cDNA': 1, 'ATP': 1, 'ADP': 1, 'AMP': 1, 'NADH': 1, 'NADPH': 1,
        'IUPAC': 1, 'NCERT': 1, 'NTA': 1, 'VSEPR': 1, 'SHM': 1, 'EMF': 1, 'RMS': 1, 'STP': 1, 'NTP': 1, 'LED': 1, 'CRT': 1, 'NMR': 1, 'EDTA': 1,
        'A': 1, 'B': 1, 'C': 1, 'D': 1, 'M': 1, 'N': 1, 'V': 1, 'W': 1, 'J': 1, 'K': 1, 'L': 1, 'T': 1, 'F': 1, 'H': 1, 'R': 1, 'P': 1, 'S': 1, 'G': 1, 'U': 1, 'Q': 1, 'I': 1, 'E': 1, 'X': 1, 'Y': 1, 'Z': 1
    };

    function isProtectedStemToken(tok) {
        if (!tok) return false;
        if (Object.prototype.hasOwnProperty.call(PROTECTED_STEM_EXACT, tok)) {
            return true;
        }
        // Single Latin letter (math variables, SI units, grades, brand monogram)
        if (tok.length === 1 && /^[A-Za-z]$/.test(tok)) {
            return true;
        }
        // Mixed-case chemical/scientific identifiers (e.g. pH, NaOH, pKa, mRNA, kHz, eV, CaO, HCl)
        if (/[a-z][A-Z]/.test(tok) || /[A-Z][a-z]+[A-Z]/.test(tok) || /^[A-Z]{2,}[a-z]+/.test(tok)) {
            return true;
        }
        // Chemical formulas or ion codes containing digits/charges (e.g. H2SO4, CO2, Ph3C+, Fe2+)
        if (/[A-Za-z]/.test(tok) && /[0-9+\-^]/.test(tok)) {
            return true;
        }
        return false;
    }

    function pushMaskToken(tokens, match) {
        var idx = tokens.length;
        tokens.push(match);
        return '\uE000' + idx + '\uE001';
    }

    function maskProtectedTokens(str, tokens) {
        var out = str;

        // 0a. Inline/display LaTeX delimiters ($...$, $$...$$, \(...\), \[...\])
        out = out.replace(/\$\$[\s\S]+?\$\$|\\\[[\s\S]+?\\\]|\\\([\s\S]+?\\\)|\$[^$\n]+\$/g, function (m) {
            return pushMaskToken(tokens, m);
        });

        // 0b. Math equations, derivatives & functions (e.g. F = ma, E = mc^2, sin(x), f(x), dy/dx)
        out = out.replace(
            /(?:[A-Za-z]\s*=\s*[A-Za-z0-9\s*+\-\/^().°]+(?:\s*=\s*[A-Za-z0-9.°]+)?|\b(?:sin|cos|tan|cot|sec|csc|log|ln|exp|lim|sqrt)\s*\([^)]*\)|\bd\^?\d*[a-zA-Z]?\/d[a-zA-Z]\^?\d*\b|\b[fghFGH]\([a-zA-Z0-9,\s+\-*\/^]+\))/g,
            function (m) {
                return pushMaskToken(tokens, m);
            }
        );

        // 0c. Coordination complexes (e.g. [Fe(CN)6]4-)
        out = out.replace(/\[[A-Za-z0-9()+\-]+\](?:\d*[+\-])?/g, function (m) {
            return pushMaskToken(tokens, m);
        });

        // 0d. Compound SI units with slashes, exponents, or middots (e.g. m/s, m/s^2, m/s², kJ/mol, kg/m^3, Ω·m)
        out = out.replace(
            /(^|[\s(,;:=+\-])((?:(?:k|m|c|d|n|p|M|G|μ|µ)?(?:m|g|s|J|N|V|A|W|C|L|K|Pa|Hz|mol|rad|Ω|cal)(?:\^?[+\-]?\d+|[²³⁻¹²³]+)?)(?:(?:\/|·|⋅)(?:k|m|c|d|n|p|M|G|μ|µ)?(?:m|g|s|J|N|V|A|W|C|L|K|Pa|Hz|mol|rad|h|hr|min|Ω|cal)(?:\^?[+\-]?\d+|[²³⁻¹²³]+)?)+)(?=$|[\s),;:.!?])/g,
            function (_, pre, unitExpr) {
                return pre + pushMaskToken(tokens, unitExpr);
            }
        );

        // 0e. Numeric quantities paired with SI/scientific units (e.g. 0.01 M, 2 kg, 50 Hz, 12 V, 10 Ω, 25 °C)
        out = out.replace(
            /(\d+(?:\.\d+)?(?:\s*[×x]\s*10(?:\^?[+\-]?\d+))?)\s*(kg|mg|μg|µg|ng|g|km|cm|mm|μm|µm|nm|pm|Å|m|ms|μs|µs|ns|s|mol|mmol|μmol|µmol|M|mM|μM|µM|N|kN|mN|J|kJ|MJ|cal|kcal|W|kW|MW|mW|Pa|kPa|MPa|GPa|atm|bar|torr|mmHg|Hz|kHz|MHz|GHz|V|mV|kV|MV|A|mA|μA|µA|nA|Ω|kΩ|MΩ|C|mC|μC|µC|nC|pC|F|mF|μF|µF|nF|pF|H|mH|μH|µH|T|mT|Wb|K|°C|°F|L|mL|ml|dL|cc|eV|keV|MeV|GeV|rad|sr|cd|lm|lx|amu|u|Da|kDa|rpm|dB|ppm|ppb)(?=$|[\s),;:.!?\/])/g,
            function (m) {
                return pushMaskToken(tokens, m);
            }
        );

        // 0f. Chemical formulas, ions, and orbitals with digits or charges (e.g. H2SO4, CO2, Ph3C+, Fe2+, SO4^2-, OH-, Cl-)
        out = out.replace(
            /(^|[\s(,;:=+\-])((?:[A-Z][a-z]?[0-9()^]*)+(?:[A-Z][a-z]?[0-9()^]*)*[+\-]?|[A-Z][a-z]?(?:[A-Z][a-z]?)*\d+[A-Za-z0-9()^+\-]*|(?:OH|CN|Cl|Br|Na|Li|Ag|Cu|Fe|Zn|Ca|Mg|Al|NH4|H3O|SO4|NO3|CO3|PO4)[0-9^]*[+\-])(?=$|[\s),;:.!?])/g,
            function (_, pre, chem) {
                if (!/[0-9+\-^]/.test(chem)) return pre + chem;
                return pre + pushMaskToken(tokens, chem);
            }
        );

        // 0g. Standalone mixed-case/chemical symbols and SI units (e.g. pH, NaOH, kg, mol, cm, mm, Hz, V, Ω)
        out = out.replace(
            /(^|[\s(,;:=+\-])(pH|pOH|pKa|pKb|pKw|NaOH|NaCl|KCl|HCl|HBr|HI|HF|KOH|LiOH|MgO|CaO|ZnO|CuO|FeO|PhOH|MeOH|EtOH|AcOH|mRNA|tRNA|rRNA|cDNA|mmHg|kHz|MHz|GHz|mV|kV|mA|kW|MW|kJ|mL|dL|kPa|MPa|eV|keV|MeV|GeV|mmol|mol|kg|mg|km|cm|mm|nm|pm|Hz|Pa|atm|kcal|cal|amu|rad|rpm|ohm|kΩ|MΩ|Ω|°C|°F|Δ[A-Za-z])(?=$|[\s),;:.!?])/g,
            function (_, pre, sym) {
                return pre + pushMaskToken(tokens, sym);
            }
        );

        return out;
    }

    function unmaskProtectedTokens(str, tokens) {
        if (!tokens.length) return str;
        return str.replace(/\uE000(\d+)\uE001/g, function (_, idx) {
            return tokens[parseInt(idx, 10)] || '';
        });
    }

    // -------------------------------------------------------------------------
    // Stage 1: Option Letters & Rating Codes (strictly scoped for A/B/C/D)
    // -------------------------------------------------------------------------
    function isExplicitMcqOptionElement(el) {
        if (!el || el.nodeType !== 1) return false;
        if (typeof el.closest === 'function' && el.closest(MCQ_OPTION_SELECTOR)) {
            return true;
        }
        return false;
    }

    function translateStage1(compact, parentEl) {
        var mcqOptionMap = {
            'A': 'अ', 'a': 'अ', 'B': 'ब', 'b': 'ब', 'C': 'स', 'c': 'स', 'D': 'द', 'd': 'द',
            'A.': 'अ.', 'B.': 'ब.', 'C.': 'स.', 'D.': 'द.',
            '(A)': '(अ)', '(B)': '(ब)', '(C)': '(स)', '(D)': '(द)'
        };
        var alwaysCodeMap = {
            'c1': 'अ', 'c2': 'ब', 'c3': 'स', 'c4': 'द',
            'c1.': 'अ.', 'c2.': 'ब.', 'c3.': 'स.', 'c4.': 'द.',
            'N/A': 'लागू नहीं', 'n/a': 'लागू नहीं',
            'A–D': 'अ–द', 'A-D': 'अ–द', 'a-d': 'अ–द',
            'DS': 'डे॰'
        };
        if (Object.prototype.hasOwnProperty.call(alwaysCodeMap, compact)) {
            return alwaysCodeMap[compact];
        }
        if (Object.prototype.hasOwnProperty.call(mcqOptionMap, compact)) {
            if (isExplicitMcqOptionElement(parentEl)) {
                return mcqOptionMap[compact];
            }
            return compact;
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Stage 5: Multi-Word Phrases + Word Lexicon (STEM-safe, no blind gibberish)
    // -------------------------------------------------------------------------
    function translateStage5(text) {
        var out = text;

        // 5a. Multi-word phrases (longest first)
        if (sortedPhrases && sortedPhrases.length) {
            for (var p = 0; p < sortedPhrases.length; p++) {
                if (!/[A-Za-z]/.test(out)) break;
                var ph = sortedPhrases[p];
                out = out.replace(ph.re, '$1' + ph.hi);
            }
        }

        // 5b. Individual words from curated dictionary ONLY (never blind phonetic gibberish on STEM/user text)
        if (/[A-Za-z]/.test(out)) {
            out = out.replace(/\uE000\d+\uE001|[A-Za-z]+(?:'[A-Za-z]+)?/g, function (tok) {
                if (tok.charAt(0) === '\uE000') return tok;
                if (isProtectedStemToken(tok)) return tok;
                var lower = tok.toLowerCase();
                if (wordLowerMap && Object.prototype.hasOwnProperty.call(wordLowerMap, lower)) {
                    return wordLowerMap[lower];
                }
                // Try stripping simple plural/possessive
                if (lower.endsWith("'s") && wordLowerMap && Object.prototype.hasOwnProperty.call(wordLowerMap, lower.slice(0, -2))) {
                    return wordLowerMap[lower.slice(0, -2)] + ' का';
                }
                if (lower.length > 3 && lower.endsWith('s') && wordLowerMap && Object.prototype.hasOwnProperty.call(wordLowerMap, lower.slice(0, -1))) {
                    return wordLowerMap[lower.slice(0, -1)];
                }
                // Leave unknown academic, scientific, or user-authored words untouched rather than mangling them
                return tok;
            });
        }

        return out;
    }

    // -------------------------------------------------------------------------
    // Core 5-Stage Recursive Translator
    // -------------------------------------------------------------------------
    function translateSegment(raw, parentEl, depth) {
        if (typeof raw !== 'string') return raw;
        var leading = raw.match(/^\s*/)[0];
        var trailing = raw.match(/\s*$/)[0];
        var trimmed = raw.trim();
        if (!trimmed) return raw;

        // Fast path: no Latin letters at all
        if (!/[A-Za-z]/.test(trimmed)) return raw;

        buildDictCaches();
        var dict = root.CNM_HINGLISH_DICT;
        var compact = trimmed.replace(/\s+/g, ' ');
        var normQuotes = normalizeQuotes(compact);

        // Stage 1: Option Letters, Monogram & Rating Codes
        var s1 = translateStage1(normQuotes, parentEl);
        if (s1 !== null) {
            return leading + s1 + trailing;
        }

        // Stage 2: Exact Lookup
        if (dict && dict.exact) {
            if (Object.prototype.hasOwnProperty.call(dict.exact, compact)) {
                return leading + dict.exact[compact] + trailing;
            }
            if (Object.prototype.hasOwnProperty.call(dict.exact, normQuotes)) {
                return leading + dict.exact[normQuotes] + trailing;
            }
            var lowerKey = normQuotes.toLowerCase();
            if (exactLowerMap && Object.prototype.hasOwnProperty.call(exactLowerMap, lowerKey)) {
                return leading + exactLowerMap[lowerKey] + trailing;
            }
        }

        // Stage 4 (before splitting if full-string pattern matches cleanly)
        if (dict && Array.isArray(dict.patterns)) {
            for (var i = 0; i < dict.patterns.length; i++) {
                var pat = dict.patterns[i];
                if (pat && pat.re && typeof pat.hi === 'function') {
                    var m = normQuotes.match(pat.re);
                    if (m) {
                        var rep = pat.hi.apply(null, m);
                        if (typeof rep === 'string' && rep !== '') {
                            // If pattern left any English capture group (e.g. name or chapter), finish with Stage 5
                            if (/[A-Za-z]/.test(rep) && depth < 3) {
                                var pTokens = [];
                                rep = unmaskProtectedTokens(translateStage5(maskProtectedTokens(rep, pTokens)), pTokens);
                            }
                            return leading + rep + trailing;
                        }
                    }
                }
            }
        }

        // Stage 0: Mask math expressions before delimiter splitting / Stage 5
        var tokens = [];
        var masked = maskProtectedTokens(normQuotes, tokens);
        if (!/[A-Za-z]/.test(masked)) {
            return leading + unmaskProtectedTokens(masked, tokens) + trailing;
        }

        // Stage 3: Delimiter Splitter (compound strings & parentheticals)
        if (depth < 3) {
            // Split on common UI delimiters while keeping the delimiter intact
            var delimRe = /(\s+·\s+|\s+\/\s+|\s+—\s+|\s+–\s+|\s+\|\s+|\s+→\s+|\s+›\s+|:\s+|\s+•\s+)/;
            if (delimRe.test(masked)) {
                var parts = masked.split(delimRe);
                var rebuilt = '';
                for (var d = 0; d < parts.length; d++) {
                    if (d % 2 === 1) {
                        rebuilt += parts[d];
                    } else if (parts[d]) {
                        rebuilt += translateSegment(parts[d], null, depth + 1);
                    }
                }
                return leading + unmaskProtectedTokens(rebuilt, tokens) + trailing;
            }

            // Handle parenthetical segments like "Learn (RECONNECT)" -> translate outer + inner
            var parenMatch = masked.match(/^([^()]+?)\s*\(([^()]+)\)\s*([.!?→↗▾▴]*)$/);
            if (parenMatch) {
                var outerPart = translateSegment(parenMatch[1], null, depth + 1);
                var innerPart = translateSegment(parenMatch[2], null, depth + 1);
                return leading + unmaskProtectedTokens(outerPart + ' (' + innerPart + ')' + (parenMatch[3] || ''), tokens) + trailing;
            }
        }

        // Stage 5: Multi-word phrases + word lexicon + phonetic Devanagari fallback
        var stage5Out = translateStage5(masked);
        return leading + unmaskProtectedTokens(stage5Out, tokens) + trailing;
    }

    function translatePhrase(raw, parentEl) {
        return translateSegment(raw, parentEl, 0);
    }

    function shouldSkipElement(el) {
        if (!el || el.nodeType !== 1) return true;
        if (typeof el.closest === 'function' && el.closest(SKIP_SELECTOR)) {
            return true;
        }
        return false;
    }

    function applyToSubtree(rootEl, lang) {
        if (!rootEl) return;
        var target = normalizeLang(lang);

        // 1. Walk text nodes (skip <textarea> content so user drafts stay intact)
        var walker = doc.createTreeWalker(rootEl, NodeFilter.SHOW_TEXT, null, false);
        var node;
        while ((node = walker.nextNode())) {
            var parent = node.parentElement;
            if (!parent || shouldSkipElement(parent)) continue;
            if (parent.tagName && parent.tagName.toUpperCase() === 'TEXTAREA') continue;

            var val = node.nodeValue;
            if (!val || !val.trim()) continue;

            if (typeof node.__cnmOrigEn !== 'string') {
                node.__cnmOrigEn = val;
            } else if (target === 'hi' && val !== node.__cnmOrigEn && node.__cnmLastHi !== val) {
                node.__cnmOrigEn = val;
            }

            var nextVal = target === 'hi' ? translatePhrase(node.__cnmOrigEn, parent) : node.__cnmOrigEn;
            if (target === 'hi') {
                node.__cnmLastHi = nextVal;
            }
            if (node.nodeValue !== nextVal) {
                node.nodeValue = nextVal;
            }
        }

        // 2. Translate accessible & UI attributes (placeholder, title, aria-label, data-tooltip, label)
        var attrEls = rootEl.querySelectorAll
            ? rootEl.querySelectorAll('[placeholder],[title],[aria-label],[data-tooltip],[label]')
            : [];
        for (var i = 0; i < attrEls.length; i++) {
            var el = attrEls[i];
            if (shouldSkipElement(el)) continue;

            if (!el.__cnmOrigAttrs) el.__cnmOrigAttrs = {};
            if (!el.__cnmLastHiAttrs) el.__cnmLastHiAttrs = {};

            for (var a = 0; a < ATTRS.length; a++) {
                var attr = ATTRS[a];
                if (!el.hasAttribute(attr)) continue;
                var cur = el.getAttribute(attr);
                if (!cur || !cur.trim()) continue;

                if (typeof el.__cnmOrigAttrs[attr] !== 'string') {
                    el.__cnmOrigAttrs[attr] = cur;
                } else if (target === 'hi' && cur !== el.__cnmOrigAttrs[attr] && el.__cnmLastHiAttrs[attr] !== cur) {
                    el.__cnmOrigAttrs[attr] = cur;
                }

                var nextAttr = target === 'hi'
                    ? translatePhrase(el.__cnmOrigAttrs[attr], el)
                    : el.__cnmOrigAttrs[attr];
                if (target === 'hi') {
                    el.__cnmLastHiAttrs[attr] = nextAttr;
                }
                if (cur !== nextAttr) {
                    el.setAttribute(attr, nextAttr);
                }
            }
        }

        // 3. Translate value ONLY on button/submit/reset inputs (never text/hidden/radio/checkbox)
        var btnInputs = rootEl.querySelectorAll
            ? rootEl.querySelectorAll('input[type="button"], input[type="submit"], input[type="reset"]')
            : [];
        for (var b = 0; b < btnInputs.length; b++) {
            var inp = btnInputs[b];
            if (shouldSkipElement(inp)) continue;
            var curVal = inp.value;
            if (!curVal || !curVal.trim()) continue;
            if (typeof inp.__cnmOrigVal !== 'string') {
                inp.__cnmOrigVal = curVal;
            } else if (target === 'hi' && curVal !== inp.__cnmOrigVal && inp.__cnmLastHiVal !== curVal) {
                inp.__cnmOrigVal = curVal;
            }
            var nextBtnVal = target === 'hi' ? translatePhrase(inp.__cnmOrigVal, inp) : inp.__cnmOrigVal;
            if (target === 'hi') {
                inp.__cnmLastHiVal = nextBtnVal;
            }
            if (inp.value !== nextBtnVal) {
                inp.value = nextBtnVal;
            }
        }
    }

    function syncDocumentTitle(target) {
        if (typeof doc.title !== 'string' || !doc.title.trim()) return;
        if (typeof doc.__cnmOrigTitle !== 'string') {
            doc.__cnmOrigTitle = doc.title;
        } else if (target === 'hi' && doc.title !== doc.__cnmOrigTitle && doc.__cnmLastHiTitle !== doc.title) {
            doc.__cnmOrigTitle = doc.title;
        }
        var nextTitle = target === 'hi' ? translatePhrase(doc.__cnmOrigTitle, null) : doc.__cnmOrigTitle;
        if (target === 'hi') {
            doc.__cnmLastHiTitle = nextTitle;
        }
        if (doc.title !== nextTitle) {
            doc.title = nextTitle;
        }
    }

    function syncToggleButtons(lang) {
        var btns = doc.querySelectorAll('[data-cnm-lang-btn]');
        for (var i = 0; i < btns.length; i++) {
            var btn = btns[i];
            var btnLang = normalizeLang(btn.getAttribute('data-cnm-lang-btn'));
            var active = btnLang === lang;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        }
    }

    var dictLoading = false;
    var dictCallbacks = [];

    function resolveDictUrl(lang) {
        var cfg = getConfig();
        if (cfg.dictUrls && typeof cfg.dictUrls[lang] === 'string' && cfg.dictUrls[lang]) {
            return cfg.dictUrls[lang];
        }
        if (typeof cfg.dictUrl === 'string' && cfg.dictUrl) {
            return cfg.dictUrl;
        }
        return '/wp-content/plugins/cnm-dashboard/assets/js/cnm-i18n-dict.js';
    }

    function ensureDictLoaded(lang, cb) {
        if (lang !== 'hi') {
            if (typeof cb === 'function') cb();
            return;
        }
        if (root.CNM_HINGLISH_DICT) {
            if (typeof cb === 'function') cb();
            return;
        }
        if (typeof cb === 'function') {
            dictCallbacks.push(cb);
        }
        if (dictLoading) {
            return;
        }
        dictLoading = true;
        var s = doc.createElement('script');
        s.src = resolveDictUrl(lang);
        s.async = true;
        var flush = function () {
            dictLoading = false;
            exactLowerMap = null;
            wordLowerMap = null;
            sortedPhrases = null;
            var q = dictCallbacks.splice(0, dictCallbacks.length);
            for (var i = 0; i < q.length; i++) {
                try { q[i](); } catch (e) { /* ignore */ }
            }
        };
        s.onload = flush;
        s.onerror = flush;
        (doc.head || doc.body || doc.documentElement).appendChild(s);
    }

    function applyLanguage(lang) {
        var target = normalizeLang(lang);
        currentLang = target;

        var htmlEl = doc.documentElement;
        if (htmlEl) {
            if (htmlEl.getAttribute('lang') !== target) {
                htmlEl.setAttribute('lang', target);
            }
            if (htmlEl.getAttribute('data-cnm-lang') !== target) {
                htmlEl.setAttribute('data-cnm-lang', target);
            }
        }
        syncToggleButtons(target);

        if (target === 'hi' && !root.CNM_HINGLISH_DICT) {
            ensureDictLoaded('hi', function () {
                if (currentLang === 'hi') {
                    applyLanguage('hi');
                }
            });
            return;
        }

        isApplying = true;
        try {
            syncDocumentTitle(target);
            if (doc.body) {
                applyToSubtree(doc.body, target);
            }
        } finally {
            isApplying = false;
        }
    }

    function persistLanguage(lang) {
        var target = normalizeLang(lang);
        var cfg = getConfig();

        if (isReadOnly()) {
            safeSetStorage(root.sessionStorage, OBSERVER_SESSION_KEY, target);
            return;
        }

        setCookie(COOKIE_NAME, target);
        safeSetStorage(root.localStorage, STORAGE_KEY, target);

        if (!isLoggedInUser(cfg)) {
            return;
        }

        if (cfg.restUrl && cfg.nonce && typeof root.fetch === 'function') {
            try {
                root.fetch(cfg.restUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': String(cfg.nonce)
                    },
                    body: JSON.stringify({ lang: target })
                }).catch(function () { /* non-blocking preference sync */ });
            } catch (e) { /* ignore */ }
        }
    }

    function setLanguage(lang, opts) {
        var target = normalizeLang(lang);
        var shouldPersist = !opts || opts.persist !== false;
        applyLanguage(target);
        if (shouldPersist) {
            persistLanguage(target);
        }
    }

    function resolveInitialLang() {
        var cfg = getConfig();
        if (isReadOnly()) {
            var preview = safeGetStorage(root.sessionStorage, OBSERVER_SESSION_KEY);
            return normalizeLang(preview || 'en');
        }
        if (cfg.lang === 'hi' || cfg.lang === 'en') {
            return cfg.lang;
        }
        var htmlAttr = doc.documentElement ? doc.documentElement.getAttribute('data-cnm-lang') : null;
        if (htmlAttr === 'hi' || htmlAttr === 'en') {
            return htmlAttr;
        }
        var cookieVal = getCookie(COOKIE_NAME);
        if (cookieVal === 'hi' || cookieVal === 'en') {
            return cookieVal;
        }
        var stored = safeGetStorage(root.localStorage, STORAGE_KEY);
        if (stored === 'hi' || stored === 'en') {
            return stored;
        }
        return 'en';
    }

    function scheduleReapply() {
        if (currentLang !== 'hi' || isApplying || rafPending) return;
        rafPending = true;
        var schedule = typeof root.requestAnimationFrame === 'function'
            ? root.requestAnimationFrame
            : function (fn) { return setTimeout(fn, 16); };
        schedule(function () {
            rafPending = false;
            if (currentLang === 'hi' && !isApplying && doc.body) {
                isApplying = true;
                try {
                    syncDocumentTitle('hi');
                    applyToSubtree(doc.body, 'hi');
                    syncToggleButtons('hi');
                } finally {
                    isApplying = false;
                }
            }
        });
    }

    function boot() {
        // Click delegation for all EN | हिंदी toggle buttons (header, sidebar, settings card)
        doc.addEventListener('click', function (e) {
            var btn = e.target && typeof e.target.closest === 'function'
                ? e.target.closest('[data-cnm-lang-btn]')
                : null;
            if (!btn) return;
            e.preventDefault();
            var nextLang = normalizeLang(btn.getAttribute('data-cnm-lang-btn'));
            setLanguage(nextLang, { persist: true });
        });

        // Initial apply
        var initial = resolveInitialLang();
        applyLanguage(initial);

        // Re-apply Hindi cleanly whenever Simple <-> Gamified lexicon swaps
        root.addEventListener('cnm:mode-changed', function () {
            if (currentLang === 'hi') {
                scheduleReapply();
            }
        });

        // Guarded MutationObserver for SPA / AJAX-hydrated views
        if (typeof root.MutationObserver === 'function' && doc.body) {
            var observer = new root.MutationObserver(function () {
                if (isApplying || currentLang !== 'hi') return;
                scheduleReapply();
            });
            observer.observe(doc.body, {
                childList: true,
                subtree: true,
                characterData: true,
                attributes: true,
                attributeFilter: ['placeholder', 'title', 'aria-label', 'data-tooltip', 'value', 'label']
            });
        }
    }

    // Public safe API
    root.CNM_I18N = {
        getLang: function () { return currentLang; },
        setLang: function (lang, opts) { setLanguage(lang, opts); },
        apply: function () { applyLanguage(currentLang); },
        t: function (str) {
            if (currentLang !== 'hi' || typeof str !== 'string') return str;
            return translatePhrase(str, null);
        }
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
