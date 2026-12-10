/* Adds a "show password" eye button to every password box on the page. */
<!-- Wrapped in a function so its variables stay private -->
(function () {
    // hide the browser's own eye icon (Edge/IE) so only this site's icon shows
    var css = document.createElement('style');
    css.textContent = 'input[type="password"]::-ms-reveal, input[type="password"]::-ms-clear { display: none; }';
    document.head.appendChild(css);

    <!-- Icons (SVG) for "password hidden" (eye) and "password visible" (crossed-out eye) -->
    var EYE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    var EYE_OFF = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7c1.9 0 3.6-.5 5-1.3"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

    <!-- Adds the eye button next to one password box -->
    function attach(input) {
        <!-- Skip if this box already has the button -->
        if (input.parentNode.classList.contains('pw-wrap')) return;

        <!-- Wrap the input in a container so the button can sit inside it -->
        var wrap = document.createElement('div');
        wrap.className = 'pw-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        <!-- Create the show/hide button -->
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pw-toggle';
        btn.setAttribute('aria-label', 'Show password');
        btn.setAttribute('aria-pressed', 'false');
        btn.innerHTML = EYE;
        wrap.appendChild(btn);

        <!-- When clicked: switch the box between hidden (password) and visible (text) -->
        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? EYE_OFF : EYE;
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            input.focus();
        });
    }

    <!-- Find every password box on the page and add the button -->
    function init() {
        var boxes = document.querySelectorAll('input[type="password"]');
        for (var i = 0; i < boxes.length; i++) attach(boxes[i]);
    }

    <!-- Run once the page has finished loading -->
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();