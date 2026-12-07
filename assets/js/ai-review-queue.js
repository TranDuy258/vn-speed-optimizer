(function () {
    'use strict';
    document.addEventListener('click', async function (event) {
        var button = event.target.closest('.vnspeed-ai-review button[data-proposal]');
        if (!button || button.disabled) return;
        var container = button.closest('.vnspeed-ai-review');
        var status = container.querySelector('.vnspeed-review-status');
        var buttons = Array.from(container.querySelectorAll('button'));
        buttons.forEach(function (item) { item.disabled = true; });
        status.textContent = 'Saving review…';
        try {
            var body = new URLSearchParams({ action: 'vnspeed_ai_review', proposal_id: button.dataset.proposal, decision: button.dataset.decision, nonce: button.dataset.nonce });
            var response = await fetch(container.dataset.endpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body });
            var result = await response.json();
            if (result.success) { window.location.reload(); return; }
            status.textContent = (result.data && result.data.message) || 'Review could not be saved. Reload before retrying.';
        } catch (error) {
            status.textContent = 'Review status is unknown. Reload before retrying.';
        }
        // Keep actions disabled after an uncertain response to avoid a stale second decision.
    });
}());
