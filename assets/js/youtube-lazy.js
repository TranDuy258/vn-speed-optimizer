document.addEventListener('DOMContentLoaded', function () {
    var lazyVideos = document.querySelectorAll('.vnspo-yt-lazy');

    lazyVideos.forEach(function (wrapper) {
        var playBtn = wrapper.querySelector('.vnspo-yt-play');

        function loadVideo() {
            var vid = wrapper.getAttribute('data-vid');
            var iframe = document.createElement('iframe');

            iframe.setAttribute('src', 'https://www.youtube.com/embed/' + vid + '?autoplay=1&rel=0');
            iframe.setAttribute('frameborder', '0');
            iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
            iframe.setAttribute('allowfullscreen', 'true');

            wrapper.innerHTML = '';
            wrapper.appendChild(iframe);
            wrapper.classList.add('loaded');
        }

        wrapper.addEventListener('click', loadVideo);
        if (playBtn) playBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            loadVideo();
        });
    });
});
