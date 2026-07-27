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
     */
    constructor(toolType, toolKey = 'default') {
        this.toolType = toolType;
        this.toolKey = toolKey;
        this.restUrl = '/wp-json/cnm-dashboard/v1/tools';
        
        // Retrieve standard WordPress REST nonce if registered
        this.nonce = typeof wpApiSettings !== 'undefined' ? wpApiSettings.nonce : '';
    }

    /**
     * Helper for HTTP calls
     * 
     * @private
     */
    async _request(endpoint, method = 'GET', body = null) {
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

        let url = `${this.restUrl}${endpoint}`;
        if (method === 'GET' && body) {
            const params = new URLSearchParams(body).toString();
            url += `?${params}`;
        } else if (body) {
            config.body = JSON.stringify(body);
        }

        const response = await fetch(url, config);
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Server connection error.');
        }
        return result;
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

        return await this._request('/state', 'GET', params);
    }

    /**
     * Save/Edit current state and create a historical snapshot
     * 
     * @param {Object} data Custom tool data payload
     * @param {string} status Status identifier ('active', 'completed', 'paused', etc.)
     * @param {number} progress Current progress index from 0.0 to 100.0
     * @param {number|null} studentId Optional student ID override (for admin edits)
     */
    async save(data, status = 'active', progress = 0.0, studentId = null) {
        const body = {
            tool_type: this.toolType,
            tool_key: this.toolKey,
            data,
            status,
            progress
        };
        if (studentId) body.student_id = studentId;

        return await this._request('/state', 'POST', body);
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
