// @ts-check

/**
 * Highlights the active table-of-contents entry; delegated to document to survive hx-boost swaps.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    if (root.dataset.legalToc) return;
    root.dataset.legalToc = '1';

    function sync() {
        const toc = document.querySelector('.legal-page__toc');
        if (!toc) return;

        const links = Array.from(toc.querySelectorAll('a[href^="#"]'));
        // Sticky top of the rail plus slack for where an anchor jump lands the heading.
        const offset = (parseFloat(getComputedStyle(toc).top) || 0) + 48;
        const scroller = document.scrollingElement || root;
        const atEnd = scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 2;

        let current = atEnd && scroller.scrollTop > 0 ? links[links.length - 1] : null;
        if (!current) {
            for (const link of links) {
                const heading = document.getElementById((link.getAttribute('href') || '').slice(1));
                if (heading && heading.getBoundingClientRect().top <= offset) current = link;
            }
        }

        for (const link of links) {
            if (link === current) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        }
    }

    // On narrow screens the document switcher scrolls sideways; keep the open document visible.
    function revealCurrentDoc() {
        const nav = document.querySelector('.legal-page__docs');
        const link = nav && nav.querySelector('[aria-current]');
        if (!(nav instanceof HTMLElement) || !(link instanceof HTMLElement)) return;
        nav.scrollLeft = Math.max(0, link.offsetLeft - nav.offsetLeft + link.offsetWidth - nav.clientWidth);
    }

    function init() {
        revealCurrentDoc();
        sync();
    }

    let frame = 0;
    document.addEventListener(
        'scroll',
        function () {
            if (frame) return;
            frame = requestAnimationFrame(function () {
                frame = 0;
                sync();
            });
        },
        { capture: true, passive: true },
    );
    document.addEventListener('htmx:afterSettle', init);
    init();
})();
