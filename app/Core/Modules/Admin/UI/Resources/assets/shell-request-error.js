// @ts-check
(function () {
    'use strict';

    var BLOCK = 'data-shell-request-error';

    /** @returns {HTMLTemplateElement | null} */
    function template() {
        var node = document.getElementById('shell-request-error');
        return node instanceof HTMLTemplateElement ? node : null;
    }

    /** @param {HTMLTemplateElement} tpl @param {string} type @param {XMLHttpRequest | undefined} xhr */
    function cause(tpl, type, xhr) {
        if (type === 'htmx:timeout') return tpl.dataset.timeout || '';
        if (type === 'htmx:sendError' || !xhr || !xhr.status) return tpl.dataset.network || '';
        return (tpl.dataset.server || '').replace(':status', String(xhr.status));
    }

    /** @param {Element | null} elt */
    function navigates(elt) {
        var push = elt && elt.closest('[hx-push-url]');
        return !!push && push.getAttribute('hx-push-url') !== 'false';
    }

    /**
     * @param {HTMLTemplateElement} tpl
     * @param {Element} host
     * @param {string} text
     * @param {() => void} retry
     */
    function show(tpl, host, text, retry) {
        clear();
        var fragment = /** @type {DocumentFragment} */ (tpl.content.cloneNode(true));
        var block = fragment.firstElementChild;
        if (!block) return;
        block.setAttribute(BLOCK, '');
        var slot = block.querySelector('[data-cause]');
        if (slot) slot.textContent = text;
        var button = block.querySelector('[data-retry]');
        if (button) {
            button.addEventListener('click', function () {
                clear();
                retry();
            });
        }
        host.prepend(block);
        if (button instanceof HTMLElement) button.focus({ preventScroll: true });
        block.scrollIntoView({ block: 'nearest' });
    }

    function clear() {
        document.querySelectorAll('[' + BLOCK + ']').forEach(function (node) {
            node.remove();
        });
    }

    /** @param {Event} event */
    function onFail(event) {
        var tpl = template();
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        var config = detail.requestConfig || {};
        var verb = String(config.verb || '').toLowerCase();
        if (!tpl || !verb) return;

        var text = cause(tpl, event.type, detail.xhr);
        var elt = detail.elt instanceof Element ? detail.elt : null;
        var target = detail.target instanceof Element ? detail.target : null;
        var screen = document.getElementById('screen-container');

        if (verb === 'get' && target && (navigates(elt) || detail.boosted || (screen && target.contains(screen)))) {
            var host = screen && target.contains(screen) ? screen : target;
            var path = String(config.path || '');
            var full = String((detail.pathInfo && detail.pathInfo.finalRequestPath) || path);
            show(tpl, host, text, function () {
                if (elt && elt.isConnected && window.htmx) {
                    window.htmx.ajax('GET', path, { source: elt });
                } else {
                    window.location.assign(full);
                }
            });
            return;
        }

        if (verb !== 'get' && (event.type !== 'htmx:responseError' || (detail.xhr && detail.xhr.status >= 500))) {
            (window.__fluteToasts = window.__fluteToasts || []).push({ type: 'error', message: tpl.dataset.action || '' });
        }
    }

    ['htmx:sendError', 'htmx:responseError', 'htmx:timeout'].forEach(function (name) {
        document.addEventListener(name, onFail);
    });
})();
