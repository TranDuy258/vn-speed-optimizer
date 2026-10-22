document.addEventListener('DOMContentLoaded', function () {
    var facades = document.querySelectorAll('.vnspo-facade');

    facades.forEach(function (facade) {
        facade.addEventListener('click', function (e) {
            e.preventDefault();

            var src = this.getAttribute('data-src');
            var type = this.getAttribute('data-type');

            var iframe = document.createElement('iframe');
            iframe.setAttribute('src', src);
            iframe.setAttribute('frameborder', '0');
            iframe.setAttribute('allowfullscreen', 'true');
            iframe.setAttribute('allow', 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture');

            // Retain styling
            iframe.style.width = '100%';
            iframe.style.height = '100%';
            iframe.style.position = 'absolute';
            iframe.style.top = '0';
            iframe.style.left = '0';

            this.innerHTML = '';
            this.appendChild(iframe);
            this.classList.add('loaded');
        });
    });
});
