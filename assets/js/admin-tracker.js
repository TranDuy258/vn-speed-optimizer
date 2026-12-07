(function ($) {
	'use strict';

	if (!window.vnspo_tracker || !window.vnspo_tracker.ajaxurl) {
		return;
	}

	var observedImages = new Set();
	var pendingWidths = {};
	var saveTimer = null;

	function recordImageWidth(image) {
		if (!image.naturalWidth || observedImages.has(image.src)) {
			return;
		}

		var displayedWidth = image.clientWidth;
		if (displayedWidth < 50) {
			return;
		}

		var match = image.className.match(/wp-image-(\d+)/);
		if (!match || !match[1]) {
			return;
		}

		var attachmentId = match[1];
		if (image.naturalWidth > displayedWidth * 1.1
			&& (!pendingWidths[attachmentId] || pendingWidths[attachmentId] < displayedWidth)) {
			pendingWidths[attachmentId] = displayedWidth;
			scheduleSave();
		}

		observedImages.add(image.src);
	}

	function scheduleSave() {
		window.clearTimeout(saveTimer);
		saveTimer = window.setTimeout(saveWidths, 2000);
	}

	function saveWidths() {
		if (!Object.keys(pendingWidths).length) {
			return;
		}

		var data = pendingWidths;
		pendingWidths = {};

		$.post(window.vnspo_tracker.ajaxurl, {
			action: 'vnspo_record_usage',
			nonce: window.vnspo_tracker.nonce,
			data: data
		});
	}

	var observer = new IntersectionObserver(function (entries) {
		entries.forEach(function (entry) {
			if (entry.isIntersecting && entry.target.tagName === 'IMG') {
				recordImageWidth(entry.target);
			}
		});
	}, { rootMargin: '50px' });

	$(function () {
		$('img').each(function () {
			observer.observe(this);

			if (this.complete) {
				recordImageWidth(this);
			} else {
				$(this).on('load', function () {
					recordImageWidth(this);
				});
			}
		});
	});
}(jQuery));
