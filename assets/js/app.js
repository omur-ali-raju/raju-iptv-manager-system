/**
 * Raju IPTV Manager - Shared Admin Interactions
 */
(function () {
    'use strict';

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const CSRF_TOKEN = csrfMeta ? csrfMeta.getAttribute('content') : '';
    const BASE_URL = document.body.getAttribute('data-base-url') || '';

    window.RajuIPTV = {
        csrfToken: CSRF_TOKEN,
        baseUrl: BASE_URL,

        showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            if (!container) return;

            const iconMap = {
                success: 'bi-check-circle-fill text-success',
                danger: 'bi-exclamation-triangle-fill text-danger',
                warning: 'bi-exclamation-circle-fill text-warning',
                info: 'bi-info-circle-fill text-info',
            };
            const icon = iconMap[type] || iconMap.info;

            const toastEl = document.createElement('div');
            toastEl.className = 'toast align-items-center text-bg-dark border border-secondary-subtle shadow';
            toastEl.setAttribute('role', 'alert');
            toastEl.setAttribute('aria-live', 'assertive');
            toastEl.setAttribute('aria-atomic', 'true');
            toastEl.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body d-flex align-items-center gap-2 small">
                        <i class="bi ${icon}"></i>
                        <span></span>
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            `;
            toastEl.querySelector('.toast-body span').textContent = message;
            container.appendChild(toastEl);

            const toast = new bootstrap.Toast(toastEl, { delay: 3500 });
            toast.show();
            toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
        },

        async postJSON(path, payload = {}) {
            const resp = await fetch(BASE_URL + path, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });
            const data = await resp.json().catch(() => ({ status: 'error', message: 'Invalid JSON response' }));
            if (!resp.ok && data.status !== 'error') {
                data.status = 'error';
                data.message = data.message || `HTTP ${resp.status}`;
            }
            return data;
        }
    };

    // Copy-to-clipboard buttons
    document.addEventListener('click', async (e) => {
        const copyBtn = e.target.closest('[data-copy-target], [data-copy-text]');
        if (!copyBtn) return;

        let text = copyBtn.getAttribute('data-copy-text') || '';
        const targetSelector = copyBtn.getAttribute('data-copy-target');
        if (targetSelector) {
            const target = document.querySelector(targetSelector);
            if (target) {
                text = target.value !== undefined ? target.value : target.textContent.trim();
            }
        }
        if (!text) return;

        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }
            window.RajuIPTV.showToast('Copied to clipboard!', 'success');
        } catch {
            window.RajuIPTV.showToast('Could not copy automatically. Please copy manually.', 'warning');
        }
    });

    // Active/Inactive toggle switches on channels list
    document.addEventListener('change', async (e) => {
        const toggle = e.target.closest('.js-channel-toggle');
        if (!toggle) return;

        const channelId = parseInt(toggle.getAttribute('data-channel-id'), 10);
        const isActive = toggle.checked ? 1 : 0;
        toggle.disabled = true;

        try {
            const res = await window.RajuIPTV.postJSON('/api/channels.php', {
                action: 'toggle_active',
                channel_id: channelId,
                is_active: isActive,
            });
            if (res.status === 'success') {
                window.RajuIPTV.showToast(res.message || 'Channel status updated.', 'success');
            } else {
                toggle.checked = !toggle.checked;
                window.RajuIPTV.showToast(res.message || 'Failed to update status.', 'danger');
            }
        } catch {
            toggle.checked = !toggle.checked;
            window.RajuIPTV.showToast('Network error updating status.', 'danger');
        } finally {
            toggle.disabled = false;
        }
    });

    // Single-channel Stream Check button
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-check-stream');
        if (!btn) return;

        const channelId = parseInt(btn.getAttribute('data-channel-id'), 10);
        if (!channelId) return;

        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';

        try {
            const res = await window.RajuIPTV.postJSON('/api/stream-check.php', {
                action: 'check_one',
                channel_id: channelId,
            });
            if (res.status === 'success' && res.result) {
                const r = res.result;
                const badgeCell = document.getElementById('stream-status-' + channelId);
                if (badgeCell) {
                    const cls = r.status === 'online' ? 'badge-soft-success' : (r.status === 'offline' ? 'badge-soft-danger' : 'badge-soft-secondary');
                    const dot = r.status === 'online' ? 'bg-success' : (r.status === 'offline' ? 'bg-danger' : 'bg-secondary');
                    const label = r.status.charAt(0).toUpperCase() + r.status.slice(1);
                    const meta = r.response_time_ms ? `${r.response_time_ms}ms` : '';
                    badgeCell.innerHTML = `<span class="badge ${cls}"><span class="status-dot ${dot}"></span>${label}</span>` +
                        (meta ? `<div class="small text-secondary mt-1">${meta}${r.http_status ? ' · HTTP ' + r.http_status : ''}</div>` : '');
                }
                const summary = r.status === 'online'
                    ? `Online (${r.response_time_ms}ms)${r.manifest_accessible ? ' — HLS manifest verified' : ''}`
                    : `Offline: ${r.error_message || 'Stream unreachable'}`;
                window.RajuIPTV.showToast(summary, r.status === 'online' ? 'success' : 'warning');
            } else {
                window.RajuIPTV.showToast(res.message || 'Stream check failed.', 'danger');
            }
        } catch {
            window.RajuIPTV.showToast('Network error during stream check.', 'danger');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });

    // Bulk selection checkboxes
    const selectAll = document.getElementById('selectAllChannels');
    if (selectAll) {
        const updateBulkBar = () => {
            const checked = document.querySelectorAll('.js-channel-checkbox:checked');
            const bulkBar = document.getElementById('bulkActionBar');
            const countEl = document.getElementById('bulkSelectedCount');
            if (bulkBar) {
                bulkBar.classList.toggle('d-none', checked.length === 0);
            }
            if (countEl) {
                countEl.textContent = String(checked.length);
            }
        };

        selectAll.addEventListener('change', () => {
            document.querySelectorAll('.js-channel-checkbox').forEach((cb) => {
                cb.checked = selectAll.checked;
            });
            updateBulkBar();
        });

        document.addEventListener('change', (e) => {
            if (e.target.classList.contains('js-channel-checkbox')) {
                updateBulkBar();
            }
        });
    }
})();
