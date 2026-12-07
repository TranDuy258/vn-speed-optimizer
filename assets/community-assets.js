(function ($, wp) {
    'use strict';

    const config = window.vnspoPublicAssets;
    const root = document.getElementById('vnspo-public-assets');
    if (!config || !root || !wp || !wp.media) return;

    const state = new Map();
    (config.assets || []).forEach(function (asset, id) {
        state.set(String(id), Object.assign({}, asset, { confirmed: !!asset.rights_confirmed }));
    });

    function button(label, action, id) {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = 'button';
        el.textContent = label;
        el.addEventListener('click', function () { action(id); });
        return el;
    }

    function post(action, values) {
        return $.post(config.ajaxUrl, Object.assign({ action: action, nonce: config.nonce }, values));
    }

    function applyResponse(response) {
        if (!response || !response.success) throw new Error(response && response.data && response.data.message ? response.data.message : 'Request failed');
        if (Object.prototype.hasOwnProperty.call(response.data, 'consent_enabled')) config.consentEnabled = !!response.data.consent_enabled;
        if (Object.prototype.hasOwnProperty.call(response.data, 'remote_opt_out_pending')) {
            config.consentSync = Object.assign({}, config.consentSync || {}, { pending: !!response.data.remote_opt_out_pending });
        }
        state.clear();
        Object.keys(response.data.assets || {}).forEach(function (id) {
            state.set(String(id), Object.assign({}, response.data.assets[id], { confirmed: !!response.data.assets[id].rights_confirmed }));
        });
        render();
    }

    function render() {
        root.replaceChildren();
        const intro = document.createElement('p');
        intro.textContent = config.strings.description;
        root.appendChild(intro);

        const status = document.createElement('p');
        status.textContent = config.consentSync && config.consentSync.pending
            ? config.strings.remotePending
            : (config.consentEnabled ? config.strings.peerUnavailable : config.strings.consentOff);
        root.appendChild(status);
        if (config.consentSync && config.consentSync.last_error) {
            const syncError = document.createElement('p');
            syncError.className = 'notice notice-error inline';
            syncError.textContent = config.consentSync.last_error;
            root.appendChild(syncError);
        }
        if (config.consentEnabled || (config.consentSync && config.consentSync.pending)) {
            root.appendChild(button(config.consentSync && config.consentSync.pending ? config.strings.retryOptOut : config.strings.stopSharing, function () {
                post('vnspeed_stop_public_asset_sharing', {}).done(applyResponse).fail(showError);
            }));
        }

        root.appendChild(button(config.strings.choose, openPicker));
        const save = button(config.strings.save, saveSelection);
        save.style.marginLeft = '8px';
        root.appendChild(save);

        if (!state.size) {
            const empty = document.createElement('p');
            empty.textContent = config.strings.empty;
            root.appendChild(empty);
            return;
        }

        const list = document.createElement('ul');
        list.className = 'vnspo-public-assets-list';
        state.forEach(function (asset, id) {
            const item = document.createElement('li');
            const title = document.createElement('strong');
            title.textContent = asset.title || ('Attachment ' + id);
            item.appendChild(title);

            const details = document.createElement('p');
            details.textContent = (asset.mime || '') + ' · ' + (asset.status || 'queued') + (asset.byte_size ? ' · ' + asset.byte_size + ' bytes' : '');
            item.appendChild(details);

            const rightsLabel = document.createElement('label');
            const rights = document.createElement('input');
            rights.type = 'checkbox';
            rights.checked = !!asset.confirmed;
            rights.disabled = !!asset.asset_hash;
            rights.addEventListener('change', function () { asset.confirmed = rights.checked; });
            rightsLabel.append(rights, document.createTextNode(' ' + config.strings.rights));
            item.appendChild(rightsLabel);

            if (asset.last_error) {
                const error = document.createElement('p');
                error.className = 'notice notice-error inline';
                error.textContent = asset.last_error;
                item.appendChild(error);
            }
            if (['failed', 'revoking'].includes(asset.status)) {
                item.appendChild(button(config.strings.retry, function (attachmentId) {
                    post('vnspeed_retry_public_asset', { attachment_id: attachmentId }).done(applyResponse).fail(showError);
                }, id));
            }
            item.appendChild(button(config.strings.remove, function (attachmentId) {
                post('vnspeed_remove_public_asset', { attachment_id: attachmentId }).done(applyResponse).fail(showError);
            }, id));
            list.appendChild(item);
        });
        root.appendChild(list);
    }

    function openPicker() {
        const frame = wp.media({ title: config.strings.choose, button: { text: config.strings.choose }, multiple: true, library: { type: ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif', 'font/woff2'] } });
        frame.on('select', function () {
            frame.state().get('selection').each(function (attachment) {
                const data = attachment.toJSON();
                if (!data.id) return;
                const id = String(data.id);
                if (!state.has(id)) state.set(id, { attachment_id: Number(id), title: data.title || data.filename || ('Attachment ' + id), mime: data.mime || '', status: 'queued', rights_confirmed: false, confirmed: false });
            });
            render();
        });
        frame.open();
    }

    function saveSelection() {
        const ids = Array.from(state.keys());
        const rights = {};
        let allConfirmed = true;
        ids.forEach(function (id) {
            const asset = state.get(id);
            if (!asset.asset_hash && !asset.confirmed) allConfirmed = false;
            rights[id] = asset.confirmed ? '1' : '0';
        });
        if (!allConfirmed) {
            window.alert(config.strings.rights);
            return;
        }
        post('vnspeed_save_public_assets', { attachment_ids: ids, rights_confirmed: rights }).done(function (response) {
            applyResponse(response);
            const notice = document.createElement('p');
            notice.textContent = config.strings.saved;
            root.prepend(notice);
        }).fail(showError);
    }

    function showError(xhr) {
        window.alert(xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : 'Unable to update community assets.');
    }

    render();
}(window.jQuery, window.wp));
