// @ts-check
// Behaviours markup asks for with data attributes: the script policy runs no inline `on*=` handler.
(function () {
    if (window.__fluteActions) {
        return;
    }
    window.__fluteActions = true;

    /** @param {HTMLImageElement} img */
    function failed(img) {
        var mode = img.getAttribute('data-img-error');
        var fallback = img.getAttribute('data-fallback');

        if (mode === 'remove') {
            img.remove();
        } else if (mode === 'hide') {
            img.style.display = 'none';
        } else if (fallback && img.getAttribute('src') !== fallback) {
            img.src = fallback;
        } else {
            img.style.visibility = 'hidden';
        }
    }

    /** @param {ParentNode} root */
    function sweep(root) {
        root.querySelectorAll('img[data-img-error]').forEach(function (node) {
            var img = /** @type {HTMLImageElement} */ (node);
            // Failed before this script was there to hear it; decode() tells a broken image from a sizeless SVG.
            if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) {
                img.decode().catch(function () {
                    failed(img);
                });
            }
        });
        root.querySelectorAll('link[data-async-css]').forEach(function (node) {
            var link = /** @type {HTMLLinkElement} */ (node);
            link.removeAttribute('data-async-css');
            if (link.rel === 'preload') {
                link.rel = 'stylesheet';
            } else {
                link.media = 'all';
            }
        });
    }

    document.addEventListener('error', function (event) {
        var img = event.target;
        if (img instanceof HTMLImageElement && img.hasAttribute('data-img-error')) {
            failed(img);
        }
    }, true);

    document.addEventListener('load', function (event) {
        var img = event.target;
        if (img instanceof HTMLImageElement && img.hasAttribute('data-loaded-class')) {
            img.classList.add(img.getAttribute('data-loaded-class') || 'is-loaded');
        }
    }, true);

    document.addEventListener('focusin', function (event) {
        var field = event.target;
        if ((field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) && field.hasAttribute('data-select-on-focus')) {
            field.select();
        }
    });

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        var trigger = target && target.closest('[data-reload-page], [data-password-toggle], [data-stepper], [data-hide-closest], [data-copy-toast]');
        if (!(trigger instanceof HTMLElement)) {
            return;
        }

        if (trigger.hasAttribute('data-reload-page')) {
            window.location.reload();
        } else if (trigger.hasAttribute('data-password-toggle')) {
            var toggle = /** @type {((event: { currentTarget: Element }) => void) | undefined} */ (
                /** @type {any} */ (window).togglePassword
            );
            if (typeof toggle === 'function') {
                toggle({ currentTarget: trigger });
            }
        } else if (trigger.hasAttribute('data-stepper')) {
            var input = trigger.parentElement && trigger.parentElement.querySelector('input');
            if (input) {
                if (trigger.getAttribute('data-stepper') === 'down') {
                    input.stepDown();
                } else {
                    input.stepUp();
                }
                // As the browser's own spinner does: a step is a committed value, so `change` follows `input`.
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } else if (trigger.hasAttribute('data-hide-closest')) {
            var box = trigger.closest(trigger.getAttribute('data-hide-closest') || '*');
            if (box instanceof HTMLElement) {
                box.style.display = 'none';
            }
        } else {
            var message = trigger.getAttribute('data-copied-message') || '';
            var text = trigger.getAttribute('data-copy-toast') || '';
            // The shared helper falls back to a selection copy where the Clipboard API is refused.
            var copied = typeof copyToClipboard === 'function'
                ? copyToClipboard(text)
                : navigator.clipboard ? navigator.clipboard.writeText(text).then(function () { return true; }, function () { return false; }) : Promise.resolve(false);
            copied.then(function (ok) {
                var notyf = /** @type {any} */ (window).notyf;
                if (ok && message && notyf) {
                    notyf.success(message);
                }
            });
        }
    });

    document.addEventListener('change', function (event) {
        var form = event.target instanceof Element ? event.target.closest('form[data-submit-on-change]') : null;
        // requestSubmit, not submit(): a wire form is sent by its own listener and stays on the page.
        if (form instanceof HTMLFormElement) {
            form.requestSubmit();
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        if (form.hasAttribute('data-no-submit')) {
            event.preventDefault();
        } else if (form.hasAttribute('data-reload-on-return')) {
            window.addEventListener('focus', function () {
                window.location.reload();
            }, { once: true });
        }
    });

    // hx-on runs code the policy blocks: `data-success-close` (modal id), `data-success-event`, `data-success-reload` (ms)
    // act on the requesting element once its request succeeded; `data-request-reset` empties a field after any answer.
    document.addEventListener('htmx:afterRequest', function (event) {
        var element = event.target;
        var detail = /** @type {CustomEvent} */ (event).detail;
        if (!(element instanceof HTMLElement) || !detail) {
            return;
        }
        if (element.hasAttribute('data-request-reset') && 'value' in element) {
            /** @type {HTMLInputElement} */ (element).value = '';
        }
        if (!detail.successful) {
            return;
        }
        var modal = element.getAttribute('data-success-close');
        var closeModal = /** @type {any} */ (window).closeModal;
        if (modal && typeof closeModal === 'function') {
            closeModal(modal);
        }
        var name = element.getAttribute('data-success-event');
        if (name) {
            element.dispatchEvent(new CustomEvent(name, { bubbles: true }));
        }
        var reload = element.getAttribute('data-success-reload');
        if (reload !== null) {
            setTimeout(function () {
                window.location.reload();
            }, Number(reload) || 300);
        }
    });

    sweep(document);
    document.addEventListener('htmx:afterSettle', function (event) {
        sweep(event.target instanceof Element ? event.target : document);
    });
})();
