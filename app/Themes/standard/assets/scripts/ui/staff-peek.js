// @ts-check

/**
 * Header moderation button: its panel is filled when opened. A plain fetch, not htmx —
 * the kit closes every dropdown on an htmx swap, this one included.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    if (root.dataset.staffPeekBound) return;
    root.dataset.staffPeekBound = '1';

    /** @param {HTMLElement} box */
    function load(box) {
        if (box.dataset.loading) return;
        box.dataset.loading = '1';

        // `X-Flute-Styles`: the list's own sheet loads before it is shown, on pages that do not carry it.
        fetch(box.dataset.staffPeek || '', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Flute-Styles': '1' } })
            .then(function (response) {
                if (!response.ok) throw new Error(String(response.status));
                const styles = /** @type {any} */ (window).FluteScopedStyles;

                return Promise.all([response.text(), styles ? styles.ensure(response.headers.get('X-Flute-Styles')) : null])
                    .then(function (done) { return done[0]; });
            })
            // Faces load with the list: a lazy image in a just-opened panel can stay an empty circle.
            .then(function (html) { box.innerHTML = html.replace(/loading="lazy"/g, 'loading="eager"'); })
            .catch(function () {
                const failed = /** @type {HTMLTemplateElement | null} */ (box.parentElement && box.parentElement.querySelector('template'));
                if (failed) box.replaceChildren(failed.content.cloneNode(true));
            })
            .finally(function () { delete box.dataset.loading; });
    }

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        const opener = target && target.closest('[data-dropdown-open="staff-peek"], [data-staff-peek-retry]');
        const box = /** @type {HTMLElement | null} */ (document.querySelector('[data-staff-peek]'));
        if (opener && box) load(box);
    });
})();
