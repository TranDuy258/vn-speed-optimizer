(function (config) {
	'use strict';

	var seen = new Set();
	var timer;
	var status = document.getElementById('vnspeed-safe-preview-status');
	var reload = document.getElementById('vnspeed-safe-preview-reload');
	if (!status || !reload || !config || !config.ajaxUrl || !config.nonce) return;

	function report(file) {
		if (!file) return;
		try {
			var url = new URL(file, window.location.href);
			if (url.origin !== window.location.origin) return;
			var script = Array.prototype.find.call(document.scripts, function (element) {
				return element.src && new URL(element.src, window.location.href).href === url.href;
			});
			if (!script || !/-js$/.test(script.id)) return;
			var handle = script.id.slice(0, -3);
			if (!handle || /^wp-/.test(handle)
				|| ['jquery', 'jquery-core', 'jquery-migrate', 'react', 'react-dom'].indexOf(handle) !== -1) return;
			seen.add(handle);
			window.clearTimeout(timer);
			timer = window.setTimeout(send, 500);
		} catch (error) {
			// An unresolvable filename cannot be mapped to a WordPress script handle.
		}
	}

	function send() {
		var body = new URLSearchParams({
			action: 'vnspeed_preview_errors',
			nonce: config.nonce,
			handles: JSON.stringify(Array.from(seen)),
		});
		window.fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
		}).then(function (response) {
			if (!response.ok) throw new Error('Preview error report failed.');
			status.textContent = config.errors;
			reload.hidden = false;
		}).catch(function () {
			status.textContent = config.failed;
		});
	}

	window.addEventListener('error', function (event) {
		report(event.filename);
	});
	window.addEventListener('unhandledrejection', function (event) {
		var stack = event && event.reason && event.reason.stack;
		var match = stack ? String(stack).match(/https?:\/\/[^\s)]+/) : null;
		if (match) report(match[0]);
	});
	Array.prototype.forEach.call(window.__vnspeedPreviewErrors || [], report);
	window.setTimeout(function () {
		if (!seen.size) status.textContent = config.clear;
	}, 3000);
	reload.addEventListener('click', function () {
		window.location.reload();
	});
})(window.vnspoSafePreview || {});
