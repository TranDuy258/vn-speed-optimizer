(function () {
    'use strict';
    const root = document.getElementById('vnspeed-edge-pairing');
    if (!root) return;

    const status = root.querySelector('.vnspeed-edge-status');
    const endpoint = root.dataset.endpoint;

    async function send(operation, values) {
        const nonce = root.querySelector('[data-edge-nonce="' + operation + '"]');
        const body = new URLSearchParams({ action: 'vnspeed_edge_pairing', operation, nonce: nonce ? nonce.value : '' });
        Object.keys(values || {}).forEach((key) => body.set(key, values[key]));
        const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body });
        const result = await response.json();
        if (!response.ok || !result.success) {
            const error = new Error(result.data && result.data.message ? result.data.message : 'Edge request failed.');
            error.data = result.data || {};
            throw error;
        }
        return result.data;
    }

    root.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-edge-action]');
        if (!button) return;
        const operation = button.dataset.edgeAction;
        button.disabled = true;
        try {
            const values = operation === 'enroll' ? { pairing_code: root.querySelector('[data-edge-pairing-code]').value.trim() } : {};
            await send(operation, values);
            status.textContent = operation === 'revoke' ? 'Edge revocation confirmed.' : 'Edge pairing confirmed. Reload this page to refresh status.';
            if (operation === 'enroll' || operation === 'revoke') button.disabled = true;
        } catch (error) {
            status.textContent = error.message || 'Edge is unavailable. Local optimization continues.';
            button.disabled = false;
        }
    });

    root.querySelectorAll('[data-edge-consent]').forEach((control) => {
        control.addEventListener('change', async () => {
            control.disabled = true;
            try {
                await send('consent', { consent_field: control.dataset.edgeConsent, enabled: control.checked ? '1' : '0' });
                status.textContent = 'Edge confirmed the sharing choice.';
            } catch (error) {
                const localDisabled = error.data && error.data.local_disabled === true;
                if (localDisabled) {
                    control.checked = false;
                    status.textContent = 'Local sharing is off. Edge revocation is queued and will retry automatically.';
                } else {
                    control.checked = !control.checked;
                    status.textContent = error.message || 'Edge did not confirm this choice.';
                }
            } finally {
                control.disabled = false;
            }
        });
    });
}());
