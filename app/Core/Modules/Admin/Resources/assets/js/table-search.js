// @ts-check

(() => {
    const globals = window;

    /**
     * @param {string} value
     */
    const updateUrl = (value) => {
        try {
            const url = new URL(window.location.href);
            const trimmed = (value || '').trim();

            if (trimmed) {
                url.searchParams.set('table-search', trimmed);
                url.searchParams.delete('page');
            } else {
                url.searchParams.delete('table-search');
                url.searchParams.delete('page');
            }

            url.searchParams.delete('yoyo-id');
            url.searchParams.delete('component');

            window.history.replaceState(window.history.state, '', url.toString());
        } catch (_) {
            // ignore
        }
    };

    /**
     * @param {Document|Element|EventTarget|null} root
     */
    const bind = (root) => {
        const scope = root && 'querySelectorAll' in root
            ? /** @type {Document|Element} */ (root)
            : document;
        scope.querySelectorAll('input[name="table-search"]').forEach((input) => {
            if (!(input instanceof HTMLInputElement)) return;
            if (input.dataset.tableSearchBound === '1') return;
            input.dataset.tableSearchBound = '1';

            let t = 0;
            const onInput = () => {
                window.clearTimeout(t);
                t = window.setTimeout(() => updateUrl(input.value), 250);
            };

            input.addEventListener('input', onInput);
            input.addEventListener('change', onInput);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => bind(document));
    } else {
        bind(document);
    }

    if (typeof globals.htmx !== 'undefined') {
        globals.htmx.on('htmx:afterSwap', (evt) => {
            try {
                const customEvent = /** @type {CustomEvent<{ target?: EventTarget|null }>} */ (evt);
                bind(customEvent.detail && customEvent.detail.target ? customEvent.detail.target : evt.target);
            } catch (_) {
                // ignore
            }
        });
    }
})();
