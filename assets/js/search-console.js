(() => {
  'use strict';
  document.querySelectorAll('.vnspeed-search-console').forEach((root) => {
    const status = root.querySelector('.vnspeed-sc-status');
    const report = root.querySelector('.vnspeed-sc-report');
    const property = root.querySelector('.vnspeed-sc-property');
    const controls = [...root.querySelectorAll('button')];
    let polling = null;
    let attempts = 0;
    const request = async (operation, payload = {}) => {
      const response = await fetch(root.dataset.endpoint, {
        method: 'POST', credentials: 'same-origin', redirect: 'error',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'vnspeed_search_console', operation, nonce: root.querySelector('[data-sc-nonce="'+operation+'"]').value, ...payload})
      });
      const value = await response.json();
      if (!response.ok || !value.success) throw new Error(value?.data?.message || 'Search Console request failed.');
      return value.data;
    };
    const refresh = async () => {
      const value = await request('status');
      status.textContent = 'Search Console: '+value.status+(value.selected_property?' — '+value.selected_property:'');
      if (value.status !== 'pending' && polling) {clearInterval(polling); polling = null;}
      return value;
    };
    root.addEventListener('click', async (event) => {
      const button = event.target.closest('[data-sc-action]');
      if (!button || !root.contains(button) || button.disabled) return;
      const operation = button.dataset.scAction;
      // Open synchronously during the click; the one-use URL arrives after WP verifies capability/nonce.
      const popup = operation === 'connect' ? window.open('about:blank', '_blank') : null;
      if (popup) popup.opener = null;
      controls.forEach(control => {control.disabled = true;});
      status.textContent = 'Working…';
      try {
        if (operation === 'status') await refresh();
        else if (operation === 'connect') {
          if (!popup) throw new Error('Allow the authorization tab, then click Connect again.');
          const value = await request('connect');
          const launch = new URL(value.launch_url);
          if (launch.protocol !== 'https:' || launch.pathname !== '/api/v1/brain/search-console/oauth/launch' || !/^\?ticket=[a-f0-9]{64}$/.test(launch.search)) throw new Error('Invalid authorization link.');
          popup.location.replace(launch.href);
          status.textContent = 'Complete Google authorization in the new tab, then refresh status here.';
          if (polling) clearInterval(polling);
          attempts = 0;
          polling = setInterval(async () => {
            if (++attempts > 24) {clearInterval(polling); polling = null; return;}
            try {await refresh();} catch {clearInterval(polling); polling = null; status.textContent = 'Status polling stopped. Refresh status to retry.';}
          }, 5000);
        } else if (operation === 'properties') {
          const value = await request(operation); property.replaceChildren();
          value.properties.forEach(name => {const option = document.createElement('option'); option.value = name; option.textContent = name; property.append(option);});
          status.textContent = value.properties.length ? 'Choose a verified property and click Use property.' : 'No matching verified-owner property is available.';
        } else if (operation === 'property') {await request(operation, {property: property.value}); await refresh();}
        else if (operation === 'inspect') {
          const value = await request(operation, {url: root.querySelector('.vnspeed-sc-url').value});
          report.textContent = JSON.stringify(value.report, null, 2); status.textContent = value.cached ? 'Cached indexed-version diagnostics.' : 'Indexed-version diagnostics received.';
        } else if (operation === 'disconnect') {
          await request(operation); if(polling){clearInterval(polling);polling=null;} property.replaceChildren(); report.textContent=''; await refresh();
        }
      } catch (error) {if(popup && !popup.closed)popup.close(); status.textContent = error.message;}
      finally {controls.forEach(control => {control.disabled = false;});}
    });
  });
})();
