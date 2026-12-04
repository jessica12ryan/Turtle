/*
 * Shared auto-growing textarea behaviour for message composers.
 * Attach via data-autogrow. CSP-safe: no inline handlers, no eval.
 */
(function () {
    'use strict';
    var MAX = 160;

    function grow(el) {
        if (!el || !el.hasAttribute || !el.hasAttribute('data-autogrow')) return;
        el.style.height = 'auto';
        // Wait for the browser to apply height:auto before measuring, otherwise
        // scrollHeight can still report the old (fixed) height.
        requestAnimationFrame(function () {
            if (!el.isConnected) return;
            var full = el.scrollHeight;
            if (full === 0) return; // hidden (e.g. inside a closed x-show panel)
            el.style.height = Math.min(full, MAX) + 'px';
            el.style.overflowY = full > MAX ? 'auto' : 'hidden';
        });
    }

    // Capture phase so dynamically shown/hidden panels still get input events.
    document.addEventListener('input', function (event) {
        if (event.target && event.target.hasAttribute && event.target.hasAttribute('data-autogrow')) {
            grow(event.target);
        }
    }, true);

    window.resetAutoGrow = function (el) {
        if (!el || !el.hasAttribute('data-autogrow')) return;
        el.style.height = 'auto';
        requestAnimationFrame(function () {
            el.style.height = 'auto';
            el.style.overflowY = 'hidden';
            if (el.value !== '') grow(el);
        });
    };

    document.querySelectorAll('textarea[data-autogrow]').forEach(grow);
})();
