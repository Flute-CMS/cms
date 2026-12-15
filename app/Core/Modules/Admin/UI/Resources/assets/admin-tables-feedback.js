// @ts-check
/**
 * Admin tables runtime: copy-to-clipboard, the shell toast renderer and post-navigation flash toasts.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    function initCopyButtons() {
        // Copy-to-clipboard ([data-flute-copy]): writes the attribute value and
        // flashes feedback on the trigger (tooltip text + is-copied class).
        doc.addEventListener('click', function (e) {
            var t = /** @type {Element|null} */ (e.target);
            const btn = t && t.closest && t.closest('[data-flute-copy]');
            if (!btn) {
                return;
            }
            e.preventDefault();
            var text = btn.getAttribute('data-flute-copy') || '';
            if (!text || !global.navigator || !global.navigator.clipboard) {
                return;
            }
            global.navigator.clipboard.writeText(text).then(function () {
                var prev = btn.getAttribute('data-tooltip');
                btn.setAttribute('data-tooltip', ns.l10n('copied', 'Copied!'));
                btn.classList.add('is-copied');
                var reveal = btn.closest('.ak-reveal');
                if (reveal) {
                    reveal.setAttribute('data-copied', '');
                }
                doc.body.dispatchEvent(new global.CustomEvent('flute:ui.toast', {
                    detail: { message: ns.l10n('copied', 'Copied!'), type: 'success' },
                }));
                setTimeout(function () {
                    btn.classList.remove('is-copied');
                    if (prev != null) {
                        btn.setAttribute('data-tooltip', prev);
                    }
                }, 1400);
            }).catch(function () {
                /* clipboard denied — leave silently */
            });
        });

        // A one-time secret card goes away only when dismissed: the plaintext cannot be fetched again.
        doc.addEventListener('click', function (e) {
            var t = /** @type {Element|null} */ (e.target);
            var btn = t && t.closest && t.closest('[data-ak-dismiss]');
            var card = btn && btn.closest('.ak-reveal');
            if (!btn || !card) {
                return;
            }
            var question = btn.getAttribute('data-ak-confirm');
            if (card.hasAttribute('data-copied') || !question || typeof ns.fluteConfirm !== 'function') {
                card.remove();
                return;
            }
            var closing = card;
            ns.fluteConfirm(question, btn.getAttribute('data-ak-confirm-ok')).then(function (accepted) {
                if (accepted) {
                    closing.remove();
                }
            });
        });

        // A reload drops the card too, so the browser asks first while the secret is still uncopied.
        global.addEventListener('beforeunload', function (e) {
            if (doc.querySelector('.ak-reveal:not([data-copied])')) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    function initCopyText() {
        // Copy-to-clipboard affordance: any [data-copy-text] copies its payload
        // and confirms with the shared toast (no per-view JS).
        doc.addEventListener('click', function (e) {
            var t = /** @type {Element|null} */ (e.target);
            var btn = t && t.closest ? t.closest('[data-copy-text]') : null;
            if (!btn) {
                return;
            }
            var text = btn.getAttribute('data-copy-text') || '';
            if (!text || !global.navigator || !global.navigator.clipboard) {
                return;
            }
            global.navigator.clipboard.writeText(text).then(function () {
                var l10nMap = global.FluteAdminL10n || {};
                doc.body.dispatchEvent(new global.CustomEvent('flute:ui.toast', {
                    detail: { message: l10nMap.copied || 'Copied', type: 'success' },
                }));
            }).catch(function () {
                /* clipboard denied — the tooltip already shows the value */
            });
        });
    }

    function initToasts() {
        // Admin scripts raise toasts as a flute:ui.toast body event. Forward the whole
        // payload to the kit; before its module has run, its queue takes it. The kit
        // also drains the 'flute:pending-toasts' stash left before a navigation.
        doc.body.addEventListener('flute:ui.toast', function (e) {
            var detail = e && /** @type {CustomEvent} */ (e).detail;
            if (!detail || (!detail.message && !detail.title)) {
                return;
            }
            if (global.ToastKit) {
                global.ToastKit.show(detail);
            } else {
                (global.__fluteToasts = global.__fluteToasts || []).push(detail);
            }
        });
    }

    ns.initCopyButtons = initCopyButtons;
    ns.initCopyText = initCopyText;
    ns.initToasts = initToasts;
})(window);
