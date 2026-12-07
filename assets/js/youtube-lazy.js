document.addEventListener('DOMContentLoaded', function () {
	document.querySelectorAll('.vnspo-yt-lazy').forEach(function (container) {
		var playButton = container.querySelector('.vnspo-yt-play');

		function loadVideo() {
			var videoId = container.getAttribute('data-vid');
			if (!videoId || !/^[A-Za-z0-9_-]{6,20}$/.test(videoId)) {
				return;
			}

			var frame = document.createElement('iframe');
			frame.setAttribute('src', 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(videoId) + '?autoplay=1&rel=0');
			frame.setAttribute('title', 'YouTube video');
			frame.setAttribute('frameborder', '0');
			frame.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
			frame.setAttribute('allowfullscreen', 'true');
			frame.setAttribute('loading', 'lazy');
			container.textContent = '';
			container.appendChild(frame);
			container.classList.add('loaded');
		}

		container.addEventListener('click', loadVideo);

		if (playButton) {
			playButton.addEventListener('click', function (event) {
				event.stopPropagation();
				loadVideo();
			});
		}
	});
});
