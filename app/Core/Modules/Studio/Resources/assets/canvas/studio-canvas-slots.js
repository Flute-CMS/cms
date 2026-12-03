// @ts-check
/**
 * While the shell has the site template selected: one outline per placed theme part or zone
 * (`[data-fs-slot]` wrappers of the skeleton), named as in the template. Drawn into the overlay layer
 * and laid out with it.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var on = false;
    /** @type {HTMLElement[]} */
    var boxes = [];

    /** Skeleton wrappers only: a block's own slots (inside `[data-fs-id]`) carry the same attribute. @returns {Element[]} */
    function placed() {
        return on ? Array.prototype.filter.call(document.querySelectorAll('[data-fs-slot]'), function (/** @type {Element} */ el) {
            return !el.closest('[data-fs-id], [data-studio-ui], .studio-component');
        }) : [];
    }

    function layout() {
        var parts = placed();

        while (boxes.length > parts.length) /** @type {HTMLElement} */ (boxes.pop()).remove();
        parts.forEach(function (el, i) {
            var rect = C.overlay.rect(el);
            var box = boxes[i] || (boxes[i] = C.overlay.layer.appendChild(document.createElement('div')));

            box.className = 'studio-ov__slot';
            box.setAttribute('data-name', el.getAttribute('data-fs-slot') || '');
            box.hidden = !rect.width && !rect.height;
            box.style.width = rect.width + 'px';
            box.style.height = rect.height + 'px';
            box.style.transform = 'translate(' + rect.left + 'px,' + rect.top + 'px)';
        });
    }

    C.bridge.on('select', function (data) {
        on = data.doc === 'skeleton';
        layout();
    });
    document.addEventListener('studio:overlay-layout', layout);
})(window);
