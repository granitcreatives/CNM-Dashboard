/**
 * CNM Student OS — Reusable DateTimeField Component
 *
 * A premium, cross-browser-consistent date and time picker that wraps
 * the native <input type="date"> and <input type="time"> elements with a
 * fully-clickable, icon-driven UI.
 *
 * Usage:
 *   const dtf = new CNMDateTimeField({
 *       container: document.getElementById('my-wrapper'),
 *       dateId:    'task_due_date',
 *       timeId:    'task_due_time',
 *       required:  true,
 *       defaultTime: '09:00',
 *   });
 *
 *   dtf.getValue()   // → '2026-07-20T09:00' (ISO local datetime)
 *   dtf.getISO()     // → 'YYYY-MM-DDTHH:MM' string for backend
 *   dtf.reset()      // clears both fields
 *   dtf.validate()   // returns { valid: bool, message: string }
 *   dtf.markError()  // highlight invalid state
 *   dtf.clearError() // remove invalid state
 *
 * Future modules can call:
 *   CNMDateTimeField.render(container, options) // static factory
 */
class CNMDateTimeField {
    /**
     * @param {object} opts
     * @param {HTMLElement} opts.container  — Wrapper element to inject into
     * @param {string}      opts.dateId     — ID for the date input
     * @param {string}      opts.timeId     — ID for the time input
     * @param {boolean}     [opts.required] — Whether both fields are required
     * @param {string}      [opts.defaultTime] — Default time value (HH:MM)
     * @param {string}      [opts.dateLabel]   — Label for date field
     * @param {string}      [opts.timeLabel]   — Label for time field
     * @param {Function}    [opts.onChange]    — Callback when value changes
     */
    constructor(opts = {}) {
        this.container   = opts.container || null;
        this.dateId      = opts.dateId    || 'cnm_dtf_date_' + Date.now();
        this.timeId      = opts.timeId    || 'cnm_dtf_time_' + Date.now();
        this.required    = opts.required  !== false;
        this.defaultTime = opts.defaultTime || '09:00';
        this.dateLabel   = opts.dateLabel   || 'Due Date';
        this.timeLabel   = opts.timeLabel   || 'Due Time';
        this.onChange    = opts.onChange    || null;

        this._dateInput  = null;
        this._timeInput  = null;
        this._dateError  = null;
        this._timeError  = null;

        if (this.container) {
            this._render();
            this._bind();
        }
    }

    // ─── Static Factory ───────────────────────────────────────────────
    static render(container, opts = {}) {
        return new CNMDateTimeField({ container, ...opts });
    }

    // ─── Rendering ────────────────────────────────────────────────────
    _render() {
        this.container.innerHTML = `
            <div class="cnm-dtf-row">
                <div class="cnm-dtf-field" id="${this.dateId}-wrapper">
                    <label class="cnm-dtf-label" for="${this.dateId}">
                        <span class="cnm-dtf-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </span>
                        <span class="cnm-dtf-label-text">${this.dateLabel}</span>
                        ${this.required ? '<span class="cnm-dtf-required" aria-hidden="true">*</span>' : ''}
                    </label>
                    <div class="cnm-dtf-control-wrapper" id="${this.dateId}-control">
                        <input
                            type="date"
                            id="${this.dateId}"
                            name="${this.dateId}"
                            class="cnm-dtf-input"
                            autocomplete="off"
                            tabindex="0"
                        >
                        <span class="cnm-dtf-display" id="${this.dateId}-display" aria-hidden="true">Pick a date</span>
                    </div>
                    <span class="cnm-dtf-error" id="${this.dateId}-error" role="alert"></span>
                </div>

                <div class="cnm-dtf-field" id="${this.timeId}-wrapper">
                    <label class="cnm-dtf-label" for="${this.timeId}">
                        <span class="cnm-dtf-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="12 6 12 12 16 14"></polyline>
                            </svg>
                        </span>
                        <span class="cnm-dtf-label-text">${this.timeLabel}</span>
                        ${this.required ? '<span class="cnm-dtf-required" aria-hidden="true">*</span>' : ''}
                    </label>
                    <div class="cnm-dtf-control-wrapper" id="${this.timeId}-control">
                        <input
                            type="time"
                            id="${this.timeId}"
                            name="${this.timeId}"
                            class="cnm-dtf-input"
                            value="${this.defaultTime}"
                            autocomplete="off"
                            tabindex="0"
                        >
                        <span class="cnm-dtf-display" id="${this.timeId}-display" aria-hidden="true">${this._formatTimeDisplay(this.defaultTime)}</span>
                    </div>
                    <span class="cnm-dtf-error" id="${this.timeId}-error" role="alert"></span>
                </div>
            </div>
        `;

        this._dateInput  = document.getElementById(this.dateId);
        this._timeInput  = document.getElementById(this.timeId);
        this._dateError  = document.getElementById(`${this.dateId}-error`);
        this._timeError  = document.getElementById(`${this.timeId}-error`);
    }

    // ─── Event Binding ─────────────────────────────────────────────────
    _bind() {
        if (!this._dateInput || !this._timeInput) return;

        // ── Wrapper click → open picker (Fix: bound here, not inline onclick) ──
        // We listen on the wrapper and trigger showPicker() only if the click
        // did NOT already originate from the native input (which handles itself).
        const dateWrapper = document.getElementById(`${this.dateId}-control`);
        const timeWrapper = document.getElementById(`${this.timeId}-control`);

        if (dateWrapper) {
            dateWrapper.addEventListener('click', (e) => {
                if (e.target === this._dateInput) return; // input handles its own click
                try {
                    if (this._dateInput.showPicker) { this._dateInput.showPicker(); }
                    else { this._dateInput.click(); }
                } catch (_) { /* showPicker() may throw if not user-gesture; ignore */ }
            });
        }

        if (timeWrapper) {
            timeWrapper.addEventListener('click', (e) => {
                if (e.target === this._timeInput) return;
                try {
                    if (this._timeInput.showPicker) { this._timeInput.showPicker(); }
                    else { this._timeInput.click(); }
                } catch (_) { /* ignore */ }
            });
        }

        // Update the human-readable display on change
        this._dateInput.addEventListener('change', () => {
            this._updateDateDisplay();
            this.clearError();
            if (typeof this.onChange === 'function') this.onChange(this.getISO());
        });

        this._timeInput.addEventListener('change', () => {
            this._updateTimeDisplay();
            this.clearError();
            if (typeof this.onChange === 'function') this.onChange(this.getISO());
        });

        // Clear error styling on input as well (real-time feedback)
        this._dateInput.addEventListener('input', () => this.clearError());
        this._timeInput.addEventListener('input', () => this.clearError());
    }

    // ─── Display Helpers ──────────────────────────────────────────────
    _updateDateDisplay() {
        const display = document.getElementById(`${this.dateId}-display`);
        if (!display) return;
        const val = this._dateInput.value;
        if (!val) {
            display.textContent = 'Pick a date';
            display.classList.remove('has-value');
        } else {
            display.textContent = this._formatDateDisplay(val);
            display.classList.add('has-value');
        }
    }

    _updateTimeDisplay() {
        const display = document.getElementById(`${this.timeId}-display`);
        if (!display) return;
        const val = this._timeInput.value;
        if (!val) {
            display.textContent = 'Pick a time';
            display.classList.remove('has-value');
        } else {
            display.textContent = this._formatTimeDisplay(val);
            display.classList.add('has-value');
        }
    }

    /**
     * Format a YYYY-MM-DD string into a human-readable "Mon DD, YYYY" label.
     *
     * @param {string} dateStr
     * @returns {string}
     */
    _formatDateDisplay(dateStr) {
        if (!dateStr) return 'Pick a date';
        try {
            // Parse as local date (avoid UTC offset shift by appending T00:00)
            const d = new Date(dateStr + 'T00:00');
            const today    = new Date();
            const tomorrow = new Date(); tomorrow.setDate(today.getDate() + 1);

            const sameDay = (a, b) =>
                a.getFullYear() === b.getFullYear() &&
                a.getMonth()    === b.getMonth()    &&
                a.getDate()     === b.getDate();

            if (sameDay(d, today))    return 'Today';
            if (sameDay(d, tomorrow)) return 'Tomorrow';

            return d.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
        } catch (e) {
            return dateStr;
        }
    }

    /**
     * Format an HH:MM string into a human-readable 12-hour AM/PM label.
     *
     * @param {string} timeStr
     * @returns {string}
     */
    _formatTimeDisplay(timeStr) {
        if (!timeStr) return 'Pick a time';
        try {
            const [hStr, mStr] = timeStr.split(':');
            const h = parseInt(hStr, 10);
            const m = parseInt(mStr, 10);
            const ampm  = h >= 12 ? 'PM' : 'AM';
            const hour  = h % 12 || 12;
            const mins  = m.toString().padStart(2, '0');
            return `${hour}:${mins} ${ampm}`;
        } catch (e) {
            return timeStr;
        }
    }

    // ─── Public API ──────────────────────────────────────────────────

    /**
     * Get the combined ISO local datetime string (YYYY-MM-DDTHH:MM).
     * This is what the backend expects in the `due_date` field.
     *
     * @returns {string} e.g. "2026-07-20T09:00"
     */
    getISO() {
        const date = this._dateInput ? this._dateInput.value : '';
        const time = this._timeInput ? this._timeInput.value : this.defaultTime;
        if (!date) return '';
        return `${date}T${time || '00:00'}`;
    }

    /**
     * Alias for getISO() — the value to send to the backend as `due_date`.
     *
     * @returns {string}
     */
    getValue() {
        return this.getISO();
    }

    /**
     * Programmatically set the date and time values.
     * Also fires onChange so any sync callbacks (e.g. hidden input) stay in sync.
     *
     * @param {string} isoString — e.g. "2026-07-20T18:00" or a MySQL datetime string
     */
    setValue(isoString) {
        if (!isoString) return;
        try {
            // Normalise MySQL "YYYY-MM-DD HH:MM:SS" → "YYYY-MM-DDTHH:MM:SS" so
            // browsers parse it as local time (space separator is non-standard).
            const normalised = isoString.replace(' ', 'T');
            const dt = new Date(normalised);
            if (isNaN(dt.getTime())) return;

            const pad = n => n.toString().padStart(2, '0');
            // Always read via local-time getters — safe even if string had Z suffix
            const dateVal = `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}`;
            const timeVal = `${pad(dt.getHours())}:${pad(dt.getMinutes())}`;

            if (this._dateInput) { this._dateInput.value = dateVal; this._updateDateDisplay(); }
            if (this._timeInput) { this._timeInput.value = timeVal; this._updateTimeDisplay(); }

            // Notify onChange so hidden inputs / callbacks stay in sync
            if (typeof this.onChange === 'function') this.onChange(this.getISO());
        } catch (e) {
            // Silently ignore invalid values
        }
    }

    /**
     * Reset both fields to empty (date) and default time.
     */
    reset() {
        if (this._dateInput) {
            this._dateInput.value = '';
            this._updateDateDisplay();
        }
        if (this._timeInput) {
            this._timeInput.value = this.defaultTime;
            this._updateTimeDisplay();
        }
        this.clearError();
    }

    /**
     * Validate both fields and return a result object.
     *
     * @returns {{ valid: boolean, message: string, field: 'date'|'time'|null }}
     */
    validate() {
        const date = this._dateInput ? this._dateInput.value : '';
        const time = this._timeInput ? this._timeInput.value : '';

        if (this.required && !date) {
            return { valid: false, message: 'Please select a due date.', field: 'date' };
        }
        if (this.required && !time) {
            return { valid: false, message: 'Please select a due time.', field: 'time' };
        }
        if (date && time) {
            const iso = `${date}T${time}`;
            if (isNaN(new Date(iso).getTime())) {
                return { valid: false, message: 'Invalid date or time value.', field: 'date' };
            }
        }
        return { valid: true, message: '', field: null };
    }

    /**
     * Mark the fields as having an error.
     *
     * @param {string} [message] — Error text to display
     * @param {'date'|'time'|'both'} [field] — Which field to highlight
     */
    markError(message = '', field = 'both') {
        const dateWrapper = document.getElementById(`${this.dateId}-wrapper`);
        const timeWrapper = document.getElementById(`${this.timeId}-wrapper`);

        if ((field === 'date' || field === 'both') && dateWrapper) {
            dateWrapper.classList.add('cnm-dtf-has-error');
        }
        if ((field === 'time' || field === 'both') && timeWrapper) {
            timeWrapper.classList.add('cnm-dtf-has-error');
        }

        // Show error message under the relevant field
        const targetError = field === 'time' ? this._timeError : this._dateError;
        if (targetError && message) {
            targetError.textContent = message;
            targetError.style.display = 'block';
        }
    }

    /**
     * Clear all error states from both fields.
     */
    clearError() {
        const dateWrapper = document.getElementById(`${this.dateId}-wrapper`);
        const timeWrapper = document.getElementById(`${this.timeId}-wrapper`);

        if (dateWrapper) dateWrapper.classList.remove('cnm-dtf-has-error');
        if (timeWrapper) timeWrapper.classList.remove('cnm-dtf-has-error');

        if (this._dateError) { this._dateError.textContent = ''; this._dateError.style.display = 'none'; }
        if (this._timeError) { this._timeError.textContent = ''; this._timeError.style.display = 'none'; }
    }

    /**
     * Focus the first relevant input (for validation auto-focus).
     *
     * @param {'date'|'time'} [field]
     */
    focus(field = 'date') {
        const el = field === 'time' ? this._timeInput : this._dateInput;
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.focus();
        }
    }
}

// ─── Global Component Styles ──────────────────────────────────────────────
(function injectCNMDateTimeFieldStyles() {
    if (document.getElementById('cnm-dtf-styles')) return;
    const style = document.createElement('style');
    style.id = 'cnm-dtf-styles';
    style.textContent = `
        /* ── CNM DateTimeField Component Styles ── */
        .cnm-dtf-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            width: 100%;
        }
        @media (max-width: 480px) {
            .cnm-dtf-row { grid-template-columns: 1fr; }
        }

        .cnm-dtf-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            position: relative;
        }

        .cnm-dtf-label {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-secondary, #9ca3af);
            cursor: pointer;
            user-select: none;
        }

        .cnm-dtf-icon {
            display: flex;
            align-items: center;
            color: var(--primary-gold, #d4af37);
            flex-shrink: 0;
        }

        .cnm-dtf-required {
            color: var(--color-danger, #ff4d4f);
            margin-left: 2px;
        }

        /* ── Clickable control wrapper ── */
        .cnm-dtf-control-wrapper {
            position: relative;
            width: 100%;
            cursor: pointer;
            border-radius: 8px;
            border: 1px solid var(--border-color, rgba(255,255,255,0.08));
            background: rgba(0, 0, 0, 0.3);
            transition: border-color 0.2s, box-shadow 0.2s;
            overflow: hidden;
            min-height: 46px;
            display: flex;
            align-items: center;
        }

        .cnm-dtf-control-wrapper:hover {
            border-color: rgba(212, 175, 55, 0.4);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.06);
        }

        .cnm-dtf-control-wrapper:focus-within {
            border-color: var(--primary-gold, #d4af37);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.12);
        }

        /* ── The native input — invisible but fully interactive ── */
        .cnm-dtf-input {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            border: none;
            background: transparent;
            z-index: 2;
            /* Remove native styling artifacts */
            -webkit-appearance: none;
            appearance: none;
        }

        /* ── Human-readable display label ── */
        .cnm-dtf-display {
            position: relative;
            z-index: 1;
            display: block;
            width: 100%;
            padding: 12px 14px;
            font-size: 13px;
            font-weight: 500;
            color: var(--text-muted, #6b7280);
            pointer-events: none;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .cnm-dtf-display.has-value {
            color: #fff;
        }

        /* ── Error state ── */
        .cnm-dtf-has-error .cnm-dtf-control-wrapper {
            border-color: var(--color-danger, #ff4d4f) !important;
            box-shadow: 0 0 0 3px rgba(255, 77, 79, 0.12) !important;
        }

        .cnm-dtf-error {
            display: none;
            font-size: 11px;
            color: var(--color-danger, #ff4d4f);
            padding: 2px 0 0 2px;
            font-weight: 600;
        }

        /* ── Label text ── */
        .cnm-dtf-label-text {
            flex: 1;
        }
    `;
    document.head.appendChild(style);
})();

// Expose globally so any module can instantiate it
window.CNMDateTimeField = CNMDateTimeField;
