/**
 * CNM Universal Tool Framework Client Manager
 * Reusable frontend wrapper managing AJAX state synchronizations,
 * data persistence, progress bars, and historical snapshot listings.
 */
class UniversalToolManager {
    /**
     * Constructor.
     * 
     * @param {string} toolType Machine identifier for the specific tool (e.g. 'fear_deconstructor')
     * @param {string} toolKey Machine sub-key identifier (defaults to 'default')
     * @param {number|null} studentId Target student ID
     */
    constructor(toolType, toolKey = 'default', studentId = null) {
        this.toolType = toolType;
        this.toolKey = toolKey;
        this.studentId = studentId ? parseInt(studentId, 10) : null;
        this.restUrl = '/wp-json/cnm-dashboard/v1/tools';
        this.loadedRevision = null;
        
        // Retrieve standard WordPress REST nonce if registered
        this.nonce = typeof wpApiSettings !== 'undefined' ? wpApiSettings.nonce : '';

        // Listen for online status to trigger automatic sync
        window.addEventListener('online', () => this.syncOfflineQueue());
        // Periodic fallback sync check (every 30s)
        setInterval(() => this.syncOfflineQueue(), 30000);
    }

    /**
     * Helper for HTTP calls with resilient network execution and student-scoped offline fallback
     * 
     * @private
     */
    async _request(endpoint, method = 'GET', body = null) {
        try {
            return await this._rawRequest(endpoint, method, body);
        } catch (err) {
            // Only route to offline queue if mutating request and network is genuinely unreachable
            const isNetworkError = (err.message && (
                err.message.includes('Failed to fetch') ||
                err.message.includes('NetworkError') ||
                err.message.includes('net::ERR_') ||
                err.message.includes('Network request failed')
            )) || !navigator.onLine;

            if (isNetworkError && method !== 'GET') {
                this._enqueueOffline(endpoint, method, body);
                this.showRestoredBanner('Offline Mode: Server unreachable. Progress saved locally and will sync when connection returns.');
                return { success: true, status: 'offline', offline: true };
            }
            throw err;
        }
    }

    /**
     * Raw fetch call to WordPress REST API with dynamic nonce check and clear error parsing
     * 
     * @private
     */
    async _rawRequest(endpoint, method, body = null) {
        if (!this.nonce && typeof wpApiSettings !== 'undefined' && wpApiSettings.nonce) {
            this.nonce = wpApiSettings.nonce;
        }

        const headers = {
            'Content-Type': 'application/json'
        };
        if (this.nonce) {
            headers['X-WP-Nonce'] = this.nonce;
        }

        const config = {
            method,
            headers
        };

        let baseUrl = (typeof wpApiSettings !== 'undefined' && wpApiSettings.root) ? wpApiSettings.root + 'cnm-dashboard/v1/tools' : this.restUrl;
        let url = `${baseUrl}${endpoint}`;

        if (method === 'GET' && body) {
            const params = new URLSearchParams(body).toString();
            url += `?${params}`;
        } else if (body) {
            config.body = JSON.stringify(body);
        }

        let response;
        try {
            response = await fetch(url, config);
        } catch (e) {
            console.error('[UTM fetch failed]', e);
            throw e;
        }
        const rawText = await response.text();

        let result = null;
        try {
            result = rawText ? JSON.parse(rawText) : {};
        } catch (e) {
            const headerObj = {};
            response.headers.forEach((val, key) => { headerObj[key] = val; });
            throw new Error(`Invalid JSON Response (HTTP ${response.status}): ${rawText} | Headers: ${JSON.stringify(headerObj)}`);
        }
        
        if (!response.ok) {
            const msg = (result && (result.error || result.message)) || `Server connection error (HTTP ${response.status}): ${rawText}`;
            throw new Error(msg);
        }
        return result;
    }

    /**
     * Store operation in localstorage offline queue (partitioned by student)
     * 
     * @private
     */
    _enqueueOffline(endpoint, method, body) {
        const sid = (body && body.student_id) ? body.student_id : (this.studentId || 'default');
        const queueKey = 'cnm_offline_queue_' + sid;
        let queue = JSON.parse(localStorage.getItem(queueKey) || '[]');
        
        // Remove duplicate drafts for the same tool state from the queue to prevent bloated sync runs
        if (body && body.tool_type) {
            queue = queue.filter(item => !(item.body && item.body.tool_type === body.tool_type && item.body.tool_key === body.tool_key && item.body.status === 'draft'));
        }

        if (body && typeof body.expected_revision === 'undefined' && this.loadedRevision !== null) {
            body.expected_revision = this.loadedRevision;
        }

        queue.push({
            endpoint,
            method,
            body,
            student_id: sid,
            timestamp: Date.now(),
            version: 1
        });
        localStorage.setItem(queueKey, JSON.stringify(queue));
    }

    /**
     * Synchronize local offline queue items to the server
     * 
     * @param {number|null} targetStudentId
     */
    async syncOfflineQueue(targetStudentId = null) {
        const sid = targetStudentId || this.studentId || 'default';
        const queueKey = 'cnm_offline_queue_' + sid;
        let queue = JSON.parse(localStorage.getItem(queueKey) || '[]');
        if (queue.length === 0) return;

        console.log(`[CNM Offline Sync] Synchronizing ${queue.length} queued operations for student ${sid}...`);
        let remaining = [];

        for (const item of queue) {
            try {
                if (item.endpoint === '/state' && item.method === 'POST') {
                    // Check version/timestamp compatibility
                    const serverState = await this.load(item.student_id || sid);
                    if (serverState && serverState.found) {
                        const serverTime = new Date(serverState.last_updated).getTime();
                        if (item.body && item.body.tool_type === 'power_planner') {
                            const serverRev = serverState.revision || (serverState.data && serverState.data.revision) || 0;
                            const itemExpected = item.body.expected_revision !== undefined ? item.body.expected_revision : (item.body.data ? item.body.data.expected_revision : null);
                            if (itemExpected === null || serverRev !== itemExpected) {
                                console.warn('[CNM Offline Sync] Planner conflict: server revision ' + serverRev + ' !== offline expected ' + itemExpected + '. Preserving offline payload to conflict recovery.');
                                try {
                                    localStorage.setItem('cnm_planner_offline_conflict_' + sid, JSON.stringify(item.body));
                                } catch(e) {}
                                continue;
                            }
                        } else if (serverTime > item.timestamp) {
                            console.warn('[CNM Offline Sync] Conflict resolved: newer server draft found. Discarding offline edit.');
                            continue;
                        }
                    }
                }
                
                await this._rawRequest(item.endpoint, item.method, item.body);
            } catch (err) {
                console.error('[CNM Offline Sync] Synchronizing error for item:', err);
                remaining.push(item);
            }
        }

        localStorage.setItem(queueKey, JSON.stringify(remaining));
        if (remaining.length === 0) {
            console.log('[CNM Offline Sync] Synchronization completed for student ' + sid);
            this.showSavedIndicator();
            const banner = document.getElementById('cnm-restored-banner');
            if (banner) banner.remove();
        }
    }

    /**
     * Load current state from the database
     * 
     * @param {number|null} studentId Optional student ID override (for admin viewing)
     */
    async load(studentId = null) {
        const params = {
            tool_type: this.toolType,
            tool_key: this.toolKey
        };
        if (studentId) params.student_id = studentId;

        const res = await this._request('/state', 'GET', params);
        if (res && typeof res.revision !== 'undefined') {
            this.loadedRevision = res.revision;
        } else if (res && res.data && typeof res.data.revision !== 'undefined') {
            this.loadedRevision = res.data.revision;
        }
        return res;
    }

    /**
     * Save/Edit current state and create a historical snapshot
     * 
     * @param {Object} data Custom tool data payload
     * @param {string} status Status identifier ('active', 'completed', 'paused', etc.)
     * @param {number} progress Current progress index from 0.0 to 100.0
     * @param {number|null} studentId Optional student ID override (for admin edits)
     * @param {Object} options Optional options such as expected_revision, allow_merge, strict_revision
     */
    async save(data, status = 'active', progress = 0.0, studentId = null, options = {}) {
        const targetStudentId = studentId || this.studentId || (typeof wpApiSettings !== 'undefined' ? wpApiSettings.student_id : null);
        const expectedRev = options.expected_revision !== undefined 
            ? options.expected_revision 
            : (data && data.expected_revision !== undefined ? data.expected_revision : this.loadedRevision);

        if (this.toolType === 'power_planner' && expectedRev !== null && expectedRev !== undefined && data && typeof data === 'object') {
            if (typeof data.expected_revision === 'undefined') data.expected_revision = expectedRev;
            if (typeof data.revision === 'undefined') data.revision = expectedRev;
        }

        const body = {
            tool_type: this.toolType,
            tool_key: this.toolKey,
            data,
            status,
            progress
        };
        if (expectedRev !== null && expectedRev !== undefined) {
            body.expected_revision = expectedRev;
        }
        if (options.allow_merge !== undefined) {
            body.allow_merge = options.allow_merge;
        }
        if (options.strict_revision !== undefined) {
            body.strict_revision = options.strict_revision;
        }
        if (status === 'completed') {
            if (options.action_id !== undefined) {
                body.action_id = options.action_id;
                this.currentActionId = options.action_id;
            } else if (options.idempotency_key !== undefined) {
                body.action_id = options.idempotency_key;
                this.currentActionId = options.idempotency_key;
            } else if (data && data.action_id !== undefined) {
                body.action_id = data.action_id;
                this.currentActionId = data.action_id;
            } else if (data && data.idempotency_key !== undefined) {
                body.action_id = data.idempotency_key;
                this.currentActionId = data.idempotency_key;
            } else {
                if (!this.currentActionId) {
                    this.currentActionId = this.toolType + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
                }
                body.action_id = this.currentActionId;
            }
        }
        if (targetStudentId) body.student_id = targetStudentId;

        const res = await this._request('/state', 'POST', body);
        if (res && typeof res.revision !== 'undefined') {
            this.loadedRevision = res.revision;
        }
        if (res && res.success && status === 'completed') {
            this.currentActionId = null;
        }
        return res;
    }

    startNewAction() {
        this.currentActionId = null;
    }

    /**
     * Determine if a tool completion response has a pending background recalculation.
     * Safely and explicitly handles boolean and null states (never assumes truthy/falsy).
     *
     * @param {Object|null} response
     * @return {boolean|null} true if scheduled, false if known not scheduled, null if unknown/unavailable
     */
    isRecalculationPending(response) {
        if (!response || response.recalculation_pending === null || typeof response.recalculation_pending === 'undefined') {
            return null;
        }
        return response.recalculation_pending === true;
    }

    /**
     * Soft delete active current state (keeps history archive active for admin recovery)
     * 
     * @param {number|null} studentId
     */
    async delete(studentId = null) {
        const body = {
            tool_type: this.toolType,
            tool_key: this.toolKey
        };
        if (studentId) body.student_id = studentId;

        return await this._request('/state', 'DELETE', body);
    }

    /**
     * Get permanent historical snapshot records list
     * 
     * @param {number} limit
     * @param {number|null} studentId
     */
    async getHistory(limit = 100, studentId = null) {
        const params = {
            tool_type: this.toolType,
            tool_key: this.toolKey,
            limit
        };
        if (studentId) params.student_id = studentId;

        return await this._request('/history', 'GET', params);
    }

    /**
     * Recover soft-deleted state (Admin only)
     * 
     * @param {number} targetStudentId
     */
    async recover(targetStudentId) {
        const body = {
            student_id: targetStudentId,
            tool_type: this.toolType,
            tool_key: this.toolKey
        };
        return await this._request('/recover', 'POST', body);
    }

    /**
     * Debounced autosave (700ms delay) to prevent hammering the server.
     * 
     * @param {Object} data Custom tool data payload
     * @param {number} progress Current progress index
     */
    autosave(data, progress = 0.0) {
        if (this._debounceTimer) {
            clearTimeout(this._debounceTimer);
        }
        this._debounceTimer = setTimeout(async () => {
            try {
                await this.save(data, 'draft', progress);
                this.showSavedIndicator();
            } catch (err) {
                console.error('Autosave failure:', err);
            }
        }, 700);
    }

    /**
     * Load current state and return only if it's an active draft.
     * Useful for FTUE/Session recovery.
     */
    async restoreState() {
        try {
            const state = await this.load();
            if (state && state.found && state.status === 'draft') {
                return state.data;
            }
        } catch (err) {
            console.error('State restoration failure:', err);
        }
        return null;
    }

    /**
     * Mark tool interaction complete and trigger live dashboard updates.
     * 
     * @param {Object} data Final payload
     */
    async onComplete(data) {
        const result = await this.save(data, 'completed', 100.0);
        await this.refreshDashboardWidgets();
        return result;
    }

    /**
     * Fetch live lightweight widget values and update the DOM in-place.
     */
    async refreshDashboardWidgets() {
        try {
            const origUrl = this.restUrl;
            this.restUrl = '/wp-json/cnm-dashboard/v1';
            const data = await this._request('/dashboard/refresh', 'GET');
            this.restUrl = origUrl;

            this._updateWidgetDOM(data);
        } catch (err) {
            console.error('Dashboard widget refresh failure:', err);
        }
    }

    /**
     * Helper to show a floating "Saved ✓" indicator in top right.
     */
    showSavedIndicator() {
        let indicator = document.getElementById('cnm-saved-toast');
        if (!indicator) {
            indicator = document.createElement('div');
            indicator.id = 'cnm-saved-toast';
            indicator.style.position = 'fixed';
            indicator.style.top = '20px';
            indicator.style.right = '20px';
            indicator.style.background = 'rgba(16, 185, 129, 0.9)';
            indicator.style.color = '#fff';
            indicator.style.padding = '8px 16px';
            indicator.style.borderRadius = '4px';
            indicator.style.fontSize = '12px';
            indicator.style.fontWeight = '600';
            indicator.style.zIndex = '99999';
            indicator.style.transition = 'opacity 0.3s ease';
            indicator.style.fontFamily = 'sans-serif';
            indicator.style.pointerEvents = 'none';
            document.body.appendChild(indicator);
        }
        indicator.textContent = 'Saved ✓';
        indicator.style.opacity = '1';
        
        if (this._toastTimer) clearTimeout(this._toastTimer);
        this._toastTimer = setTimeout(() => {
            indicator.style.opacity = '0';
        }, 1200);
    }

    /**
     * Show premium micro-interaction success toast for completed actions.
     *
     * @param {number} delta Readiness delta (honest measured change)
     * @param {string} title Action title (e.g. 'Mission Recorded')
     * @param {string} subtitle Additional metric (e.g. 'Behaviour Stability +1')
     */
    showSuccessToast(delta = 0, title = 'Action Saved', subtitle = 'Task Completed') {
        let toast = document.getElementById('cnm-action-success-toast');
        if (toast) toast.remove();

        const numDelta = typeof delta === 'number' ? delta : parseInt(delta, 10);
        const hasPositiveDelta = !isNaN(numDelta) && numDelta > 0;

        toast = document.createElement('div');
        toast.id = 'cnm-action-success-toast';
        toast.style.position = 'fixed';
        toast.style.bottom = '28px';
        toast.style.right = '28px';
        toast.style.background = 'linear-gradient(135deg, rgba(16, 185, 129, 0.95), rgba(5, 150, 105, 0.95))';
        toast.style.color = '#ffffff';
        toast.style.padding = '14px 22px';
        toast.style.borderRadius = '12px';
        toast.style.boxShadow = '0 10px 25px -5px rgba(16, 185, 129, 0.4), 0 8px 10px -6px rgba(0, 0, 0, 0.1)';
        toast.style.display = 'flex';
        toast.style.alignItems = 'center';
        toast.style.gap = '14px';
        toast.style.zIndex = '999999';
        toast.style.fontFamily = 'Inter, system-ui, -apple-system, sans-serif';
        toast.style.transition = 'all 0.4s cubic-bezier(0.16, 1, 0.3, 1)';
        toast.style.transform = 'translateY(20px)';
        toast.style.opacity = '0';

        const badgeContent = hasPositiveDelta ? `+${numDelta}` : `✓`;
        const deltaLabel = hasPositiveDelta ? ` • Readiness +${numDelta}` : ``;

        toast.innerHTML = `
            <div style="background:rgba(255,255,255,0.2); border-radius:50%; width:36px; height:36px; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:14px;">
                ${badgeContent}
            </div>
            <div>
                <div style="font-weight:700; font-size:14px; line-height:1.2;">${title}</div>
                <div style="font-size:12px; opacity:0.9; margin-top:2px;">${subtitle}${deltaLabel}</div>
            </div>
        `;

        document.body.appendChild(toast);
        requestAnimationFrame(() => {
            toast.style.transform = 'translateY(0)';
            toast.style.opacity = '1';
        });

        setTimeout(() => {
            toast.style.transform = 'translateY(20px)';
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 400);
        }, 3200);
    }

    /**
     * Render a clean restoration alert banner.
     */
    showRestoredBanner(msg = 'Your last session was recovered automatically.') {
        const workspace = document.querySelector('.cnm-workspace') || document.body;
        let banner = document.getElementById('cnm-restored-banner');
        if (banner) {
            banner.remove();
        }
        banner = document.createElement('div');
        banner.id = 'cnm-restored-banner';
        banner.style.background = 'rgba(59, 130, 246, 0.15)';
        banner.style.border = '1px solid rgba(59, 130, 246, 0.4)';
        banner.style.color = '#60a5fa';
        banner.style.padding = '12px 20px';
        banner.style.margin = '20px';
        banner.style.borderRadius = '6px';
        banner.style.fontSize = '13px';
        banner.style.display = 'flex';
        banner.style.justifyContent = 'space-between';
        banner.style.alignItems = 'center';
        banner.style.fontFamily = 'sans-serif';
        
        banner.innerHTML = `
            <span>🔄 ${msg}</span>
            <button onclick="this.parentElement.remove()" style="background:transparent; border:none; color:inherit; cursor:pointer; font-weight:bold; font-size:14px;">✕</button>
        `;
        
        if (workspace.firstChild) {
            workspace.insertBefore(banner, workspace.firstChild);
        } else {
            workspace.appendChild(banner);
        }
    }

    /**
     * Map DTO update fields to DOM selectors.
     * 
     * @private
     */
    _updateWidgetDOM(data) {
        if (!data) return;
        
        const selectors = {
            'cnm-readiness-score': data.readiness_score + '%',
            'cnm-readiness-state': data.readiness_state,
            'cnm-xp-badge': data.xp_total ? data.xp_total.toLocaleString() : '0',
            'cnm-xp-level': 'Level ' + data.level,
            'cnm-streak-count': data.streak_count,
            'cnm-notif-badge': data.notifications_count
        };

        for (const [id, value] of Object.entries(selectors)) {
            const el = document.getElementById(id);
            if (el) {
                el.textContent = value;
            }
        }

        const streakEl = document.querySelector('.cnm-workspace .cnm-profile-info .cnm-profile-exam');
        if (streakEl) {
            streakEl.textContent = `Lvl ${data.level} | ${data.xp_total.toLocaleString()} XP`;
        }
    }

    // ==========================================
    // REUSABLE UI RENDERING UTILITIES
    // ==========================================

    /**
     * Render a premium gold gradient progress bar
     * 
     * @param {HTMLElement|string} container DOM element or ID selector
     * @param {number} percent Current progress percent
     */
    renderProgressBar(container, percent) {
        const parent = typeof container === 'string' ? document.getElementById(container) : container;
        if (!parent) return;

        percent = Math.min(100, Math.max(0, percent));
        parent.innerHTML = `
            <div class="cnm-progress-wrapper" style="width: 100%; margin-top: 10px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <span class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary);">Progress</span>
                    <span class="cnm-text-body" style="font-size: 13px; font-weight: 600; color: var(--primary-gold);">${Math.round(percent)}%</span>
                </div>
                <div style="width: 100%; height: 8px; background: rgba(255,255,255,0.08); border-radius: 4px; overflow: hidden;">
                    <div style="width: ${percent}%; height: 100%; background: linear-gradient(90deg, #d4af37, #f9e076); border-radius: 4px; transition: width 0.4s ease-out;"></div>
                </div>
            </div>
        `;
    }

    /**
     * Render a sleek last updated timestamp
     * 
     * @param {HTMLElement|string} container DOM element or ID selector
     * @param {string} datetimeStr
     */
    renderLastUpdated(container, datetimeStr) {
        const parent = typeof container === 'string' ? document.getElementById(container) : container;
        if (!parent) return;

        if (!datetimeStr) {
            parent.innerHTML = '';
            return;
        }

        const date = new Date(datetimeStr.replace(/-/g, '/'));
        const formatted = date.toLocaleDateString(undefined, {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });

        parent.innerHTML = `
            <div style="display: flex; align-items: center; gap: 6px; color: var(--text-secondary); font-size: 12px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-clock" style="color: var(--primary-gold);"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span>Last updated: ${formatted}</span>
            </div>
        `;
    }

    /**
     * Render dynamic timeline of historical snapshots
     * 
     * @param {HTMLElement|string} container DOM element or ID selector
     * @param {Array} logs List of historical entries
     * @param {Function} dataSummaryCallback Custom renderer function representing the DTO parameters
     */
    renderHistoryTimeline(container, logs, dataSummaryCallback = null) {
        const parent = typeof container === 'string' ? document.getElementById(container) : container;
        if (!parent) return;

        if (!logs || logs.length === 0) {
            parent.innerHTML = `
                <div style="text-align: center; padding: 24px; border: 1px dashed var(--border-color); border-radius: 8px;">
                    <p class="cnm-text-body" style="font-size: 14px; color: var(--text-secondary);">No history found.</p>
                </div>
            `;
            return;
        }

        let html = '<div style="display: flex; flex-direction: column; gap: 16px; border-left: 2px solid rgba(255,255,255,0.06); padding-left: 18px; margin-left: 6px; position: relative;">';
        
        logs.forEach((log, index) => {
            const date = new Date(log.created_at.replace(/-/g, '/'));
            const formattedDate = date.toLocaleDateString(undefined, {
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });

            const summaryText = dataSummaryCallback ? dataSummaryCallback(log.data) : JSON.stringify(log.data);
            const badgeColor = log.status === 'completed' ? '#2e7d32' : (log.status === 'deleted' ? '#c62828' : 'rgba(255,255,255,0.1)');
            const textColor = log.status === 'completed' || log.status === 'deleted' ? '#fff' : 'var(--text-primary)';

            html += `
                <div style="position: relative;">
                    <!-- Timeline Node dot -->
                    <div style="width: 10px; height: 10px; border-radius: 50%; background: var(--primary-gold); position: absolute; left: -24px; top: 6px; border: 2px solid #000;"></div>
                    
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 4px;">
                        <span class="cnm-text-body" style="font-size: 12px; color: var(--text-secondary);">${formattedDate}</span>
                        <span style="font-size: 10px; text-transform: uppercase; padding: 2px 6px; border-radius: 4px; background: ${badgeColor}; color: ${textColor}; font-weight: 600;">${log.status}</span>
                    </div>

                    <div class="cnm-card" style="padding: 12px 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 6px;">
                        <div class="cnm-text-body" style="font-size: 13px; line-height: 1.5; color: var(--text-primary); word-break: break-word;">${summaryText}</div>
                        ${log.progress > 0 ? `<div style="font-size: 11px; color: var(--primary-gold); margin-top: 6px; font-weight: 600;">Progress: ${Math.round(log.progress)}%</div>` : ''}
                    </div>
                </div>
            `;
        });

        html += '</div>';
        parent.innerHTML = html;
    }
}

// Application Event Bus Helper
window.cnmDispatch = function(eventName, detail = {}) {
    document.dispatchEvent(new CustomEvent(eventName, { detail }));
};

// Auto-initialize click listeners for REWIRE tool actions when document is ready
function getJSCoachNote(mood, challenge) {
    const m = (mood || '').toLowerCase();
    const c = (challenge || '').toLowerCase();
    if (m.includes('great')) {
        if (c.includes('difficult') || c.includes('topic')) return "You're feeling confident today, which is the perfect time to tackle difficult concepts. Start with the toughest questions while your energy is high.";
        if (c.includes('phone') || c.includes('distraction')) return "You're in a high-energy state today. Protect that momentum by keeping your phone away until your Focus Block is complete.";
        if (c.includes('energy')) return "Your mindset is positive today. Capitalize on it by working in short, focused sprints with frequent hydration.";
        return "Your mood is great even if drive is low. Channel this positive emotional state to knock out your target topic without overthinking.";
    } else if (m.includes('good')) {
        if (c.includes('motivation')) return "Motivation comes after action, not before it. Commit to just the first 10 minutes of your Focus Block. Once you begin, momentum usually follows.";
        if (c.includes('difficult') || c.includes('topic')) return "You're in a solid headspace today. Break down the difficult topic into smaller problem sets and attack them one by one.";
        if (c.includes('phone') || c.includes('distraction')) return "Channel your good mood into deep work. Put your phone in another room until your session timer finishes.";
        return "A positive attitude will carry you far today. Keep your session targeted on key concepts and take brief restorative breaks.";
    } else if (m.includes('okay')) {
        if (c.includes('difficult') || c.includes('topic')) return "Start with just 20 minutes on the difficult topic. Once you're engaged, continuing becomes much easier than starting.";
        if (c.includes('phone') || c.includes('distraction')) return "Eliminate digital noise around you today. Environment design beats willpower every single time.";
        if (c.includes('energy')) return "Reduce the pressure today. Focus on one quality study session rather than trying to finish everything at once.";
        return "Focus on the commitment, not the feeling. Showing up and executing your plan today is 90% of the battle.";
    } else {
        if (c.includes('phone') || c.includes('distraction')) return "Today's biggest challenge isn't the subject—it's protecting your attention. Put your phone away before starting your Focus Block. One distraction-free session is enough to rebuild momentum.";
        if (c.includes('motivation')) return "Today isn't about perfection. Completing even one Focus Block is a win. Start small, lower the bar, and keep moving.";
        if (c.includes('difficult') || c.includes('topic')) return "Don't fight the hardest chapter immediately while struggling. Warm up with a few easy review questions, then transition into the main topic.";
        return "Pace yourself gently today. Treat this session as a progress step, take deep breaths, and focus on one question at a time.";
    }
}

document.addEventListener('DOMContentLoaded', () => {
    // Single-selection chip handlers for Mood and Challenge
    ['mood-chips', 'challenge-chips'].forEach(groupId => {
        const container = document.getElementById(groupId);
        if (container) {
            container.addEventListener('click', (e) => {
                const btn = e.target.closest('.cnm-chip-btn');
                if (!btn) return;
                container.querySelectorAll('.cnm-chip-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
            });
        }
    });

    // 1. Today's Study Plan (Mission Launch)
    const missionBtn = document.getElementById('save-mission-btn');
    if (missionBtn) {
        missionBtn.addEventListener('click', async () => {
            const subject = document.getElementById('mission-subject-select')?.value || 'Physics';
            const topicInput = document.getElementById('mission-topic-input');
            const topicErr = document.getElementById('topic-error-msg');
            const topic = topicInput?.value ? topicInput.value.trim() : '';
            
            if (!topic) {
                if (topicErr) topicErr.style.display = 'block';
                if (topicInput) topicInput.focus();
                return;
            } else {
                if (topicErr) topicErr.style.display = 'none';
            }

            const duration = document.getElementById('mission-duration-select')?.value || 90;
            const mood = document.querySelector('#mood-chips .active')?.getAttribute('data-value') || 'Great';
            const challenge = document.querySelector('#challenge-chips .active')?.getAttribute('data-value') || 'Low Motivation';

            const mgr = new UniversalToolManager('mission_launch');
            const studentIdAttr = document.getElementById('rewireMissionLaunchWrapper')?.getAttribute('data-student-id');
            const studentId = studentIdAttr ? parseInt(studentIdAttr) : null;
            try {
                missionBtn.disabled = true;
                missionBtn.textContent = 'Saving Plan...';
                const res = await mgr.save({ subject, topic, duration: parseInt(duration), mood, challenge }, 'planned', 25.0, studentId);
                mgr.showSuccessToast(res.delta ?? 0, 'Study Plan Saved', `${subject} • ${duration} Mins`);
                
                const entryUuid = res.correlation_id || `${Date.now()}-${Math.random().toString(36).slice(2,9)}`;
                const planData = { subject, topic, duration: parseInt(duration), mood, challenge, entry_uuid: entryUuid };
                window.cnmCurrentPlan = planData;
                try {
                    sessionStorage.setItem('cnm_active_focus_plan', JSON.stringify(planData));
                } catch(e) {}

                // Dispatch Application Event
                window.cnmDispatch('cnm:mission:planned', planData);

                // Update Confirmation View DOM
                const savedSubj = document.getElementById('saved-plan-subj');
                const savedDur = document.getElementById('saved-plan-dur');
                const savedTopic = document.getElementById('saved-plan-topic');
                const savedStatus = document.getElementById('saved-plan-status');
                
                if (savedSubj) savedSubj.textContent = subject;
                if (savedDur) savedDur.textContent = `${duration} Minutes`;
                if (savedTopic) savedTopic.textContent = topic;
                if (savedStatus) savedStatus.textContent = 'Planned';

                // Update Smart Today's Coach Note Card
                const noteFeel = document.getElementById('note-feeling-val');
                const noteChal = document.getElementById('note-challenge-val');
                const noteText = document.getElementById('note-text-val');
                if (noteFeel) noteFeel.textContent = mood;
                if (noteChal) noteChal.textContent = challenge;
                if (noteText) noteText.textContent = `"${getJSCoachNote(mood, challenge)}"`;

                // Display Today's Active Plan card, auto-scroll, and highlight
                const savedPanel = document.getElementById('today-saved-plan-panel');
                if (savedPanel) {
                    savedPanel.style.display = 'block';
                    setTimeout(() => {
                        savedPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        savedPanel.style.transition = 'box-shadow 0.4s ease, border-color 0.4s ease';
                        savedPanel.style.boxShadow = '0 0 24px rgba(16, 185, 129, 0.4)';
                        savedPanel.style.borderColor = '#10b981';
                        setTimeout(() => {
                            savedPanel.style.boxShadow = 'none';
                        }, 1200);
                    }, 100);
                }
                if (topicInput) topicInput.value = '';

                // Update Stats DOM
                const countEl = document.getElementById('mission-count-val');
                if (countEl) {
                    const currentVal = parseInt(countEl.textContent || '0');
                    countEl.textContent = (currentVal + 1).toString();
                }

                const aiCoachEl = document.getElementById('ai-coach-text');
                if (aiCoachEl) {
                    aiCoachEl.textContent = '"Your study plan is ready. Begin your Focus Block to stay on track."';
                }

                // Append to history table
                const pastTbody = document.getElementById('past-sessions-body');
                if (pastTbody) {
                    const noRow = document.getElementById('no-sessions-row');
                    if (noRow) noRow.remove();

                    const nowStr = new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'}) + ' · Today';
                    const newRow = document.createElement('tr');
                    newRow.style.transition = 'background 0.15s ease';
                    newRow.innerHTML = `
                        <td style="color:#94a3b8; font-size:12px;">${nowStr}</td>
                        <td><strong style="color:#fff;">${subject}</strong></td>
                        <td style="color:#cbd5e1;">${topic}</td>
                        <td style="color:#fbbf24; font-weight:700;">${duration} Mins</td>
                        <td><span style="background:rgba(255,255,255,0.03); color:#fbbf24; border:1px solid #fbbf24; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:800;">🟡 Planned</span></td>
                    `;
                    pastTbody.insertBefore(newRow, pastTbody.firstChild);
                }

                missionBtn.disabled = false;
                missionBtn.textContent = 'Save Plan & Continue';
            } catch (err) {
                console.error('Mission launch save error:', err);
                if (window.CNMUI) window.CNMUI.toast('Save error: ' + (err.message || 'Please try again.'), 'error');
                missionBtn.disabled = false;
                missionBtn.textContent = 'Save Plan & Continue';
            }
        });
    }

    // Create New Study Plan Button Listener
    const editPlanBtn = document.getElementById('edit-plan-btn');
    if (editPlanBtn) {
        editPlanBtn.addEventListener('click', () => {
            const createForm = document.getElementById('create-plan-form');
            const savedPanel = document.getElementById('today-saved-plan-panel');
            const topicInput = document.getElementById('mission-topic-input');
            if (topicInput) topicInput.value = '';
            if (savedPanel) savedPanel.style.display = 'none';
            if (createForm) createForm.style.display = 'block';
        });
    }

    // Start Focus Block Listener
    const startFocusBtn = document.getElementById('start-focus-block-btn');
    if (startFocusBtn) {
        startFocusBtn.addEventListener('click', async () => {
            const currentPlan = window.cnmCurrentPlan || {};
            if (!currentPlan.subject) {
                try {
                    const raw = sessionStorage.getItem('cnm_active_focus_plan');
                    if (raw) Object.assign(currentPlan, JSON.parse(raw));
                } catch(e) {}
            }

            // 1. Save in_progress state to REST API — carry same entry_uuid for deduplication
            if (currentPlan.subject && currentPlan.topic) {
                const mgr = new UniversalToolManager('mission_launch');
                try {
                    await mgr.save(currentPlan, 'in_progress', 50.0);
                } catch(e) {}
            }

            // Update sessionStorage so Focus Block completion also carries entry_uuid
            try {
                sessionStorage.setItem('cnm_active_focus_plan', JSON.stringify(currentPlan));
            } catch(e) {}

            // 2. Dispatch Event Bus Custom Event (Loose Coupling)
            window.cnmDispatch('cnm:focus-block:start', currentPlan);

            // 3. Navigate to REFOCUS / Focus Block SPA view via standard sidebar item click
            const navLink = document.querySelector('.cnm-nav-link[data-target="refocus"]') ||
                            document.querySelector('.cnm-nav-link[data-target="power-zone"]') ||
                            document.querySelector('.cnm-nav-link[data-target="focus-block"]');
            
            if (navLink) {
                navLink.click();
            } else {
                window.location.hash = 'refocus';
            }
        });
    }

    // 2. Today's Distractions (Bug Tracker)
    const bugBtn = document.getElementById('save-bug-btn');
    if (bugBtn) {
        bugBtn.addEventListener('click', async () => {
            const cause       = document.getElementById('bug-causes-select')?.value || 'Hard study topic';
            const patch       = document.getElementById('bug-action-plan')?.value || 'Keep phone in another room.';
            const behaviors   = Array.from(document.querySelectorAll('#bug-behaviors .active')).map(b => b.getAttribute('data-value'));
            const severity    = document.querySelector('#bug-severity-chips .active')?.getAttribute('data-value') || 'Medium';
            const recurrence  = document.querySelector('#bug-recurrence-chips .active')?.getAttribute('data-value') || 'First Time';
            const fixedToday  = document.querySelector('#bug-fixed-chips .active')?.getAttribute('data-value') || 'Yes';
            const stoppedStudy= document.querySelector('#bug-stopped-chips .active')?.getAttribute('data-value') || 'No';

            const mgr = new UniversalToolManager('bug_tracker');
            try {
                bugBtn.disabled = true;
                bugBtn.textContent = 'Saving Distraction & Plan...';
                const payload = {
                    behaviors: behaviors.length ? behaviors : ['Phone'],
                    cause,
                    action_plan: patch,
                    severity,
                    recurrence,
                    fixed_today: fixedToday,
                    stopped_study: stoppedStudy
                };

                const res = await mgr.save(payload, 'completed', 100.0);
                mgr.showSuccessToast(res.delta ?? 0, 'Distraction Saved', 'Your study pattern has been updated');

                const nextRoute = res.next_route || 'rewire-power-zone';

                // Populate After-Save Analysis Modal with simple mentor English
                const whatImprovedEl = document.getElementById('modal-what-improved');
                const whatNeedsWorkEl = document.getElementById('modal-what-needs-work');
                const modal = document.getElementById('bug-after-save-modal');
                const continueBtn = document.getElementById('modal-continue-btn');

                if (whatImprovedEl) {
                    if (fixedToday === 'Yes') {
                        whatImprovedEl.textContent = 'You already started fixing today\'s distraction. Great effort staying on track!';
                    } else {
                        whatImprovedEl.textContent = 'You\'ve taken the first step by finding today\'s biggest distraction instead of ignoring it.';
                    }
                }

                if (whatNeedsWorkEl) {
                    const topBugName = behaviors[0] || 'Phone';
                    if (topBugName === 'Phone' || topBugName === 'Social Media') {
                        whatNeedsWorkEl.textContent = 'Your phone is still your biggest distraction. Try keeping it outside your study room before every Focus Block.';
                    } else if (topBugName === 'Low Energy') {
                        whatNeedsWorkEl.textContent = 'You often lose energy while studying. Try studying difficult topics earlier in the day.';
                    } else if (topBugName === 'Procrastination') {
                        whatNeedsWorkEl.textContent = 'You usually begin studying without a clear plan. Complete Mission Launch before your first study session.';
                    } else if (topBugName === 'Anxiety') {
                        whatNeedsWorkEl.textContent = 'You reported feeling anxious. Complete a Reset Engine session before your next Focus Block.';
                    } else {
                        whatNeedsWorkEl.textContent = `${topBugName} is affecting your focus. Keep your study desk clean and focus on one topic at a time.`;
                    }
                }

                if (modal) {
                    modal.style.display = 'flex';
                }

                if (continueBtn) {
                    continueBtn.onclick = () => {
                        modal.style.display = 'none';
                        if (nextRoute === 'rewire-reset' || nextRoute === 'reset-engine') {
                            sessionStorage.setItem('cnm_reset_source', 'bug_tracker');
                        }
                        if (window.cnmNavigateTo) {
                            window.cnmNavigateTo(nextRoute);
                        } else {
                            location.reload();
                        }
                    };
                }

                bugBtn.disabled = false;
                bugBtn.textContent = '✔ Save Distraction & Plan';
            } catch (err) {
                console.error('Bug tracker save error:', err);
                if (window.CNMUI) window.CNMUI.toast('Save error: ' + (err.message || 'Please try again.'), 'error');
                bugBtn.disabled = false;
                bugBtn.textContent = '✔ Save Distraction & Plan';
            }
        });
    }

    // 3. Today's Priority (Power Zone)
    const pzBtn = document.getElementById('save-pz-btn');
    if (pzBtn) {
        pzBtn.addEventListener('click', async () => {
            const subject     = document.getElementById('pz-subject-select')?.value || 'Physics';
            const topic       = document.getElementById('pz-chapter-input')?.value || 'Core Topic';
            const duration    = parseInt(document.querySelector('#pz-duration-chips .active')?.getAttribute('data-value') || '90');
            const impact      = document.querySelector('#pz-impact-chips .active')?.getAttribute('data-value') || 'High Impact';
            const confidence  = document.querySelector('#pz-confidence-chips .active')?.getAttribute('data-value') || 'Moderate';
            const aiAccepted  = true;

            const mgr = new UniversalToolManager('power_zone');
            try {
                pzBtn.disabled = true;
                pzBtn.textContent = 'Saving Priority...';
                const payload = {
                    subject,
                    topic,
                    chapter: topic,
                    duration_minutes: duration,
                    rank_impact: impact,
                    confidence,
                    ai_accepted: aiAccepted,
                    priority_score: 95
                };

                const res = await mgr.save(payload, 'completed', 100.0);
                mgr.showSuccessToast(res.delta ?? 0, 'Priority Saved', `${subject} • ${duration} Mins`);

                const nextRoute = res.next_route || 'refocus';
                setTimeout(() => {
                    if (window.cnmNavigateTo) {
                        window.cnmNavigateTo(nextRoute);
                    } else {
                        location.reload();
                    }
                }, 800);
            } catch (err) {
                console.error('Power zone save error:', err);
                if (window.CNMUI) window.CNMUI.toast('Save error: ' + (err.message || 'Please try again.'), 'error');
                pzBtn.disabled = false;
                pzBtn.textContent = '⚡ Save Priority & Launch Focus Block';
            }
        });
    }

    // 4. Take a Break (Reset Engine & Persisted Recovery Timer)
    let resetTimerInterval = null;

    function startResetCountdown(remainingSecs, onCompleteCallback) {
        if (resetTimerInterval) clearInterval(resetTimerInterval);
        const display = document.getElementById('reset-countdown-display');
        let current = remainingSecs;

        function updateDisplay() {
            if (display) {
                const m = Math.floor(current / 60);
                const s = current % 60;
                display.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            }
        }

        updateDisplay();
        resetTimerInterval = setInterval(() => {
            current--;
            if (current <= 0) {
                clearInterval(resetTimerInterval);
                updateDisplay();
                if (onCompleteCallback) onCompleteCallback();
            } else {
                updateDisplay();
            }
        }, 1000);
    }

    // Helper for processing recovery completion redirection
    function handleRecoveryCompletionRedirect() {
        const sourceTool = sessionStorage.getItem('cnm_reset_source');
        if (sourceTool === 'bug_tracker') {
            sessionStorage.removeItem('cnm_reset_source');
            setTimeout(() => {
                if (window.cnmNavigateTo) {
                    window.cnmNavigateTo('rewire-bugs');
                } else {
                    window.location.hash = 'rewire-bugs';
                }
            }, 200);
            return true;
        }
        return false;
    }

    // Auto-resume timer if active on page load
    if (typeof window.CNM_RESET_TIMER_REMAINING !== 'undefined' && window.CNM_RESET_TIMER_REMAINING > 0) {
        const wizardCard = document.getElementById('reset-wizard-card');
        const activeCard = document.getElementById('reset-timer-active-card');
        if (wizardCard) wizardCard.style.display = 'none';
        if (activeCard) activeCard.style.display = 'block';

        startResetCountdown(window.CNM_RESET_TIMER_REMAINING, async () => {
            const mgr = new UniversalToolManager('reset_engine');
            try {
                await mgr.save({ status_note: 'timer_expired' }, 'completed', 100.0);
            } catch(e) {}
            if (activeCard) activeCard.style.display = 'none';
            if (handleRecoveryCompletionRedirect()) return;
            const readyPanel = document.getElementById('reset-ready-panel');
            if (readyPanel) readyPanel.style.display = 'block';
        });
    }

    // Execute Recovery Reset Button
    const resetBtn = document.getElementById('start-reset-btn');
    if (resetBtn) {
        resetBtn.addEventListener('click', async () => {
            const emotion  = document.querySelector('#reset-emotions .active')?.getAttribute('data-value') || 'Anxious';
            const behavior = document.getElementById('reset-behavior-select')?.value || 'Couldn\'t Focus';
            const duration = parseInt(document.querySelector('#reset-timer-chips .active')?.getAttribute('data-value') || '10');

            const mgr = new UniversalToolManager('reset_engine');
            try {
                resetBtn.disabled = true;
                resetBtn.textContent = 'Executing Reset...';
                const payload = {
                    emotion,
                    behavior,
                    duration_minutes: duration,
                    timer_start: new Date().toISOString()
                };

                const res = await mgr.save(payload, 'in_progress', 50.0);
                mgr.showSuccessToast(res.delta ?? 0, 'Recovery Reset Active', `Executing ${duration}-minute recovery protocol`);

                const wizardCard = document.getElementById('reset-wizard-card');
                const activeCard = document.getElementById('reset-timer-active-card');
                if (wizardCard) wizardCard.style.display = 'none';
                if (activeCard) activeCard.style.display = 'block';

                startResetCountdown(duration * 60, async () => {
                    try {
                        const finishRes = await mgr.save(payload, 'completed', 100.0);
                        mgr.showSuccessToast(finishRes.delta ?? 0, 'Recovery Complete', 'Mental state restored');
                    } catch(e) {}
                    if (activeCard) activeCard.style.display = 'none';
                    if (handleRecoveryCompletionRedirect()) return;
                    const readyPanel = document.getElementById('reset-ready-panel');
                    if (readyPanel) readyPanel.style.display = 'block';
                });
            } catch (err) {
                console.error('Reset engine save error:', err);
                if (window.CNMUI) window.CNMUI.toast('Save error: ' + (err.message || 'Please try again.'), 'error');
                resetBtn.disabled = false;
                resetBtn.textContent = '🛡️ Execute Recovery Reset';
            }
        });
    }

    // Complete Recovery Button in Timer
    const completeTimerBtn = document.getElementById('complete-reset-timer-btn');
    if (completeTimerBtn) {
        completeTimerBtn.addEventListener('click', async () => {
            if (resetTimerInterval) clearInterval(resetTimerInterval);
            const emotion  = document.querySelector('#reset-emotions .active')?.getAttribute('data-value') || 'Anxious';
            const behavior = document.getElementById('reset-behavior-select')?.value || 'Couldn\'t Focus';
            const duration = parseInt(document.querySelector('#reset-timer-chips .active')?.getAttribute('data-value') || '10');

            const mgr = new UniversalToolManager('reset_engine');
            try {
                completeTimerBtn.disabled = true;
                const finishRes = await mgr.save({ emotion, behavior, duration_minutes: duration }, 'completed', 100.0);
                mgr.showSuccessToast(finishRes.delta ?? 0, 'Recovery Complete', 'Mental state restored');
            } catch(e) {}

            const activeCard = document.getElementById('reset-timer-active-card');
            if (activeCard) activeCard.style.display = 'none';
            if (handleRecoveryCompletionRedirect()) return;
            const readyPanel = document.getElementById('reset-ready-panel');
            if (readyPanel) readyPanel.style.display = 'block';
        });
    }

    // Ready Panel Actions (Focus Block & Plan New Session)
    const resetFocusBtn = document.getElementById('reset-action-focus-btn');
    if (resetFocusBtn) {
        resetFocusBtn.addEventListener('click', () => {
            if (window.cnmNavigateTo) window.cnmNavigateTo('refocus');
        });
    }

    const resetPlanBtn = document.getElementById('reset-action-plan-btn');
    if (resetPlanBtn) {
        resetPlanBtn.addEventListener('click', () => {
            if (handleRecoveryCompletionRedirect()) return;
            if (window.cnmNavigateTo) window.cnmNavigateTo('rewire');
        });
    }

    // Dynamic State Refresh every time Reset Engine panel becomes active
    function refreshResetEngineUI() {
        const wizardCard = document.getElementById('reset-wizard-card');
        const activeCard = document.getElementById('reset-timer-active-card');
        const readyPanel = document.getElementById('reset-ready-panel');

        const isTimerActive = (resetTimerInterval !== null) || (typeof window.CNM_RESET_TIMER_REMAINING !== 'undefined' && window.CNM_RESET_TIMER_REMAINING > 0);

        if (isTimerActive) {
            if (wizardCard) wizardCard.style.display = 'none';
            if (readyPanel) readyPanel.style.display = 'none';
            if (activeCard) activeCard.style.display = 'block';

            // Ensure timer interval is actively running
            if (!resetTimerInterval && window.CNM_RESET_TIMER_REMAINING > 0) {
                startResetCountdown(window.CNM_RESET_TIMER_REMAINING, async () => {
                    const mgr = new UniversalToolManager('reset_engine');
                    try {
                        await mgr.save({ status_note: 'timer_expired' }, 'completed', 100.0);
                    } catch(e) {}
                    if (activeCard) activeCard.style.display = 'none';
                    if (handleRecoveryCompletionRedirect()) return;
                    if (readyPanel) readyPanel.style.display = 'block';
                });
            }
        } else {
            if (activeCard) activeCard.style.display = 'none';
            if (readyPanel) readyPanel.style.display = 'none';
            if (wizardCard) wizardCard.style.display = 'block';
        }
    }

    window.addEventListener('cnm:page:changed', (e) => {
        if (e.detail && (e.detail.targetId === 'rewire-reset' || e.detail.targetId === 'reset-engine')) {
            refreshResetEngineUI();
        }
    });

    window.addEventListener('hashchange', () => {
        const target = window.location.hash.substring(1);
        if (target === 'rewire-reset' || target === 'reset-engine') {
            refreshResetEngineUI();
        }
    });

    // Dynamic Steps Update when Emotion Chip is clicked
    const emotionStepsMap = {
        'Anxious': [
            '3-Minute Box Breathing exercise (Inhale 4s, Hold 4s, Exhale 4s)',
            'Hydrate with fresh water & clear study workspace',
            '5-Minute calm mental reset walk',
            'Restart low-friction 15-minute problem review session'
        ],
        'Tired': [
            '5-Minute physical walk & wash face with cold water',
            'Hydrate with fresh water',
            'Light physical stretching (2 mins)',
            'Resume study with a short 25-minute focus sprint'
        ],
        'Frustrated': [
            'Brain dump frustration on paper (3 mins)',
            '4-7-8 Deep Breathing sequence (3 mins)',
            'Switch to a fresh sub-topic node',
            'Resume study with a clear micro-goal'
        ],
        'Overwhelmed': [
            'Pick a single micro-task (1 practice problem)',
            'Clear all clutter from desk workspace',
            '3-minute mindfulness breathing exercise',
            'Execute single micro-task without pressure'
        ]
    };

    const emotionContainer = document.getElementById('reset-emotions');
    if (emotionContainer) {
        emotionContainer.addEventListener('click', (e) => {
            const btn = e.target.closest('.cnm-choice-chip');
            if (!btn) return;
            const emotionVal = btn.getAttribute('data-value') || 'Anxious';
            const steps = emotionStepsMap[emotionVal] || emotionStepsMap['Anxious'];
            const stepsContainer = document.getElementById('reset-dynamic-steps');
            if (stepsContainer) {
                stepsContainer.innerHTML = steps.map((stepText, idx) => `
                    <div style="display:flex; align-items:center; gap:10px; font-size:13px; color:#cbd5e1;">
                        <span style="background:rgba(16,185,129,0.2); color:#10b981; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:11px;">${idx + 1}</span>
                        <span>${stepText}</span>
                    </div>
                `).join('');
            }
        });
    }

    // Universal Chip toggle listeners
    document.querySelectorAll('.cnm-choice-chip').forEach(chip => {
        chip.addEventListener('click', () => {
            const container = chip.parentElement;
            if (!container.classList.contains('multi-select')) {
                container.querySelectorAll('.cnm-choice-chip').forEach(c => {
                    c.classList.remove('active');
                    c.style.background = 'rgba(255,255,255,0.05)';
                    c.style.borderColor = 'rgba(255,255,255,0.1)';
                });
            }
            chip.classList.toggle('active');
            if (chip.classList.contains('active')) {
                chip.style.background = 'rgba(56,189,248,0.15)';
                chip.style.borderColor = '#38bdf8';
            } else {
                chip.style.background = 'rgba(255,255,255,0.05)';
                chip.style.borderColor = 'rgba(255,255,255,0.1)';
            }
        });
    });
});

