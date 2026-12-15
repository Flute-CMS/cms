// @ts-check

/**
 * Profile editor: tiles open pickers; picking previews on the card, Apply posts {param: id} to the picker's endpoint,
 * a locked item becomes Buy. Items carry id / name / desc / img / class / price / owned; the picker's data-mode
 * (avatar-frame | card-effect | card-frame | name-style) says how to paint the preview.
 */
(function () {
    'use strict';

    var MODAL_ID = 'profile-editor-modal';

    /** @typedef {{ success?: boolean, message?: string, balance?: number, error?: string }} EditorAnswer */

    /** @param {number} amount */
    function fmt(amount) {
        return new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 2 }).format(amount);
    }

    /**
     * @param {string} kind
     * @param {string} message
     */
    function toast(kind, message) {
        var notyf = /** @type {Record<string, ((message: string) => void) | undefined> | undefined} */ (window.notyf);
        if (notyf && typeof notyf[kind] === 'function') notyf[kind](message);
    }

    /** @param {Element} root */
    function card(root) {
        return root.querySelector('.pe__card .profile-card');
    }

    /**
     * @param {Element} root
     * @param {string | null} mode
     * @param {Element | null} item
     */
    function paint(root, mode, item) {
        var img = item ? item.getAttribute('data-img') || '' : '';
        var cls = item ? item.getAttribute('data-class') || '' : '';
        var c = card(root);
        if (!c) return;

        if (mode === 'avatar-frame') {
            var ava = c.querySelector('.flute-avatar');
            if (ava) {
                var layer = /** @type {HTMLImageElement | null} */ (ava.querySelector('.flute-avatar__frame'));
                if (!img) {
                    if (layer) layer.remove();
                } else {
                    if (!layer) {
                        layer = document.createElement('img');
                        layer.className = 'flute-avatar__frame';
                        layer.alt = '';
                        ava.appendChild(layer);
                    }
                    layer.setAttribute('src', img);
                }
            }
        } else if (mode === 'card-effect') {
            // Layered overlay played by ui/profile-fx.js; re-picking replays it from the intro.
            var spec = item ? item.getAttribute('data-fx') || '' : '';
            if (!spec && img) spec = JSON.stringify([{ src: img, loop: true, start: 0, duration: 0, loop_delay: 0, z: 100, x: 0, y: 0, w: 450 }]);
            if (window.FluteFx) window.FluteFx.set(c, 'profile-card__effect', spec);
        } else if (mode === 'card-frame') {
            // partials/profile-frame renders the .pf-layer next to the card (inside .pf-host).
            root.querySelectorAll(/** @type {'div'} */ ('.pe__card .pf-layer')).forEach(function (layer) {
                if (img) layer.style.setProperty('--pf-img', 'url("' + img.replace(/["\\\n]/g, '') + '")');
                else layer.style.removeProperty('--pf-img');
                /** @type {HTMLElement} */ (layer).hidden = !img;
            });
        } else if (mode === 'name-style') {
            root.querySelectorAll('[data-cos-preview-name]').forEach(function (el) {
                Array.from(el.classList).forEach(function (k) { if (k.indexOf('nick-style') === 0) el.classList.remove(k); });
                if (cls) cls.split(/\s+/).forEach(function (k) { if (k) el.classList.add(k); });
            });
        }
    }

    /** @param {Element} root */
    function picker(root) {
        var mode = root.getAttribute('data-pe-mode');
        return mode && mode !== 'tiles' ? root.querySelector('[data-pe-picker="' + mode + '"]') : null;
    }

    /** @param {Element} p */
    function selectedItem(p) {
        return p.querySelector('[data-pe-item].is-picked') || p.querySelector('[data-pe-item].is-active');
    }

    /**
     * @param {Element} root
     * @param {Element | null} p
     * @param {Element | null} item
     */
    function caption(root, p, item) {
        var box = /** @type {HTMLElement | null} */ (root.querySelector('[data-pe-caption]'));
        if (!box) return;
        var show = !!(p && item && item.getAttribute('data-id') !== 'none');
        box.hidden = !show;
        if (!show || !p || !item) return;
        var price = parseFloat(item.getAttribute('data-price') || '0');
        var owned = item.getAttribute('data-owned') !== '0';
        /** @type {Element} */ (root.querySelector('[data-pe-caption-name]')).textContent = item.getAttribute('data-name') || '';
        /** @type {Element} */ (root.querySelector('[data-pe-caption-kind]')).textContent = [
            item.getAttribute('data-desc') || p.getAttribute('data-kind-label') || '',
            owned ? '' : fmt(price) + ' ' + (p.getAttribute('data-currency') || ''),
        ].filter(Boolean).join(' · ');
    }

    /**
     * @param {Element} root
     * @param {Element} p
     */
    function footer(root, p) {
        var item = selectedItem(p);
        var apply = p.querySelector('[data-pe-apply]');
        var note = /** @type {HTMLElement | null} */ (p.querySelector('[data-pe-note]'));
        var topup = p.querySelector('[data-pe-topup]');
        if (!apply) return;
        var owned = !item || item.getAttribute('data-owned') !== '0';
        var price = item ? parseFloat(item.getAttribute('data-price') || '0') : 0;
        var balance = parseFloat(root.getAttribute('data-balance') || '0');
        var cur = p.getAttribute('data-currency') || '';
        var short = owned ? 0 : Math.max(0, price - balance);

        apply.textContent = owned ? p.getAttribute('data-l-apply') : (p.getAttribute('data-l-buy') || '').replace('__PRICE__', fmt(price) + ' ' + cur);
        apply.classList.toggle('pe-buy', !owned);
        /** @type {HTMLButtonElement} */ (apply).disabled = !item || short > 0
            || (owned && /** @type {Element} */ (item).getAttribute('data-id') === p.getAttribute('data-selected'));
        if (note) {
            note.hidden = short <= 0;
            note.textContent = (p.getAttribute('data-l-short') || '').replace('__PRICE__', fmt(short) + ' ' + cur);
        }
        if (topup) /** @type {HTMLElement} */ (topup).hidden = short <= 0;
    }

    /**
     * @param {Element} root
     * @param {string} kind
     */
    function open(root, kind) {
        var p = root.querySelector('[data-pe-picker="' + kind + '"]');
        if (!p) return;
        root.setAttribute('data-pe-mode', kind);
        /** @type {HTMLElement} */ (root.querySelector('[data-pe-tiles]')).hidden = true;
        root.querySelectorAll('[data-pe-picker]').forEach(function (el) { /** @type {HTMLElement} */ (el).hidden = el !== p; });
        p.querySelectorAll('.is-picked').forEach(function (el) { el.classList.remove('is-picked'); });
        confirmStep(p, false);
        if (p.hasAttribute('data-mode')) {
            footer(root, p);
            caption(root, p, selectedItem(p));
        }
        var active = p.querySelector('.is-active');
        if (active) active.scrollIntoView({ block: 'nearest' });
        var focus = p.querySelector('[data-pe-search], [data-pe-back]');
        if (focus instanceof HTMLElement) focus.focus({ preventScroll: true });
    }

    /**
     * Back to the tiles; an un-applied try-on is rolled back to the equipped item.
     * @param {Element} root
     */
    function close(root) {
        var p = picker(root);
        if (p && p.hasAttribute('data-mode') && p.querySelector('.is-picked')) {
            paint(root, p.getAttribute('data-mode'), p.querySelector('[data-pe-item].is-active'));
        }
        if (p) p.querySelectorAll('.is-picked').forEach(function (el) { el.classList.remove('is-picked'); });
        root.setAttribute('data-pe-mode', 'tiles');
        root.querySelectorAll('[data-pe-picker]').forEach(function (el) { /** @type {HTMLElement} */ (el).hidden = true; });
        /** @type {HTMLElement} */ (root.querySelector('[data-pe-tiles]')).hidden = false;
        caption(root, null, null);
    }

    /**
     * @param {Element} p
     * @param {boolean} on
     */
    function confirmStep(p, on) {
        var actions = p.querySelector('[data-pe-actions]');
        var confirm = p.querySelector('[data-pe-confirm]');
        if (actions) /** @type {HTMLElement} */ (actions).hidden = on;
        if (confirm) /** @type {HTMLElement} */ (confirm).hidden = !on;
    }

    /**
     * @param {string} url
     * @param {FormData} body
     * @returns {Promise<{ ok: boolean, data: EditorAnswer }>}
     */
    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'HX-Request': 'true', Accept: 'application/json' },
        }).then(function (r) {
            if (window.FluteProfileLive) window.FluteProfileLive.forward(r);
            return r.json().catch(function () { return {}; }).then(function (data) { return { ok: r.ok, data: data }; });
        });
    }

    /**
     * @param {Element} root
     * @param {Element} p
     * @param {Element} item
     */
    function form(root, p, item) {
        var body = new FormData();
        body.append('_csrf_token', root.getAttribute('data-csrf') || '');
        body.append('kind', p.getAttribute('data-cos-kind') || '');
        body.append('id', item.getAttribute('data-id') || 'none');
        return body;
    }

    /**
     * @param {Element} root
     * @param {Element} p
     * @param {Element} item
     * @param {Element | null} btn
     */
    function equip(root, p, item, btn) {
        if (btn) btn.setAttribute('aria-busy', 'true');
        return post(p.getAttribute('data-endpoint') || '', form(root, p, item)).then(function (res) {
            if (btn) btn.removeAttribute('aria-busy');
            if (!res.ok || res.data.success === false) {
                toast('error', res.data.message || root.getAttribute('data-l-failed') || '');
                return;
            }
            p.querySelectorAll('.is-active').forEach(function (el) { el.classList.remove('is-active'); el.setAttribute('aria-selected', 'false'); });
            item.classList.remove('is-picked');
            item.classList.add('is-active');
            item.setAttribute('aria-selected', 'true');
            p.setAttribute('data-selected', item.getAttribute('data-id') || 'none');
            root.querySelectorAll('[data-pe-layer="' + p.getAttribute('data-mode') + '"]').forEach(function (layer) {
                var img = item.getAttribute('data-img') || '';
                if (img) layer.setAttribute('src', img);
                /** @type {HTMLElement} */ (layer).hidden = !img;
            });
            close(root);
        }).catch(function () {
            if (btn) btn.removeAttribute('aria-busy');
        });
    }

    /**
     * Buy, then equip. A short balance comes back as 422 insufficient_balance: show the shortfall + top-up.
     * @param {Element} root
     * @param {Element} p
     * @param {Element} item
     */
    function buy(root, p, item) {
        var btn = p.querySelector('[data-pe-confirm-yes]');
        if (btn) btn.setAttribute('aria-busy', 'true');
        post(p.getAttribute('data-purchase-endpoint') || '', form(root, p, item)).then(function (res) {
            if (btn) btn.removeAttribute('aria-busy');
            if (res.data.balance !== undefined) root.setAttribute('data-balance', String(res.data.balance));
            if (!res.ok || !res.data.success) {
                confirmStep(p, false);
                footer(root, p);
                if (res.data.error !== 'insufficient_balance') toast('error', res.data.message || root.getAttribute('data-l-failed') || '');
                return;
            }
            item.setAttribute('data-owned', '1');
            item.classList.remove('is-locked');
            item.querySelectorAll('.cos-tile__lock, .cos-tile__price').forEach(function (el) { el.remove(); });
            item.setAttribute('aria-label', item.getAttribute('data-name') || '');
            toast('success', root.getAttribute('data-l-purchased') || '');
            equip(root, p, item, null);
        }).catch(function () {
            if (btn) btn.removeAttribute('aria-busy');
        });
    }

    /** @param {Element} root */
    function init(root) {
        if (!(root instanceof HTMLElement) || root.hasAttribute('data-pe-ready')) return;
        root.setAttribute('data-pe-ready', '');

        // The preview renders the public card partial as-is; opt it into the colour paint hooks here.
        var c = card(root);
        if (c) {
            c.setAttribute('data-cos-preview-card', '');
            c.classList.add('profile-card--themed');
            var name = c.querySelector('[data-user-name]');
            var tileName = root.querySelector('.pe-tile__name');
            if (name instanceof HTMLElement && tileName instanceof HTMLElement) {
                const nameEl = name;
                const tileEl = tileName;
                name.setAttribute('data-cos-preview-name', '');
                ['--dc-name-dark', '--dc-name-light', '--dc-role'].forEach(function (k) {
                    var v = tileEl.style.getPropertyValue(k);
                    if (v) nameEl.style.setProperty(k, v);
                });
            }
        }

        var tpl = root.querySelector('template[data-pe-color-extras]');
        if (tpl instanceof HTMLTemplateElement) {
            const extras = tpl.content;
            root.querySelectorAll('[data-cos-color-slot] .color-picker__panel').forEach(function (panel) {
                panel.appendChild(extras.cloneNode(true));
            });
            if ('EyeDropper' in window) {
                root.querySelectorAll('[data-pe-eyedropper]').forEach(function (b) { /** @type {HTMLElement} */ (b).hidden = false; });
            }
        }

        if (window.FluteProfileLive) window.FluteProfileLive.autoAll(root);
    }

    /**
     * @param {Element} from
     * @param {string} hex
     */
    function setPickerColor(from, hex) {
        var kit = from.closest('[data-ui-color-picker]');
        var text = kit && kit.querySelector('[data-color-text]');
        if (!(text instanceof HTMLInputElement)) return;
        text.value = hex;
        text.dispatchEvent(new Event('input', { bubbles: true }));
        text.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!(t instanceof Element)) return;
        var root = t.closest('[data-pe]');
        if (!root) return;

        var opener = t.closest('[data-pe-open]');
        if (opener) { open(root, opener.getAttribute('data-pe-open') || ''); return; }
        if (t.closest('[data-pe-back]')) { close(root); return; }

        var p = picker(root);
        var item = t.closest('[data-pe-item]');
        if (p && item) {
            p.querySelectorAll('.is-picked').forEach(function (el) { el.classList.remove('is-picked'); });
            if (!item.classList.contains('is-active')) item.classList.add('is-picked');
            paint(root, p.getAttribute('data-mode'), item);
            caption(root, p, item);
            confirmStep(p, false);
            footer(root, p);
            return;
        }

        if (p && t.closest('[data-pe-apply]')) {
            var chosen = selectedItem(p);
            if (!chosen) return;
            if (chosen.getAttribute('data-owned') === '0') {
                var confirmText = p.querySelector('[data-pe-confirm-text]');
                if (confirmText) {
                    confirmText.textContent = (p.getAttribute('data-l-confirm') || '')
                        .replace('__NAME__', chosen.getAttribute('data-name') || '')
                        .replace('__PRICE__', fmt(parseFloat(chosen.getAttribute('data-price') || '0')) + ' ' + (p.getAttribute('data-currency') || ''));
                }
                confirmStep(p, true);
            } else {
                equip(root, p, chosen, p.querySelector('[data-pe-apply]'));
            }
            return;
        }
        if (p && t.closest('[data-pe-confirm-no]')) { confirmStep(p, false); return; }
        if (p && t.closest('[data-pe-confirm-yes]')) {
            var buying = selectedItem(p);
            if (buying) buy(root, p, buying);
            return;
        }

        var preset = t.closest('[data-pe-preset]');
        if (preset) { setPickerColor(preset, preset.getAttribute('data-pe-preset') || ''); return; }

        var dropper = t.closest('[data-pe-eyedropper]');
        if (dropper && 'EyeDropper' in window) {
            var picked = dropper;
            var EyeDropper = /** @type {{ EyeDropper: new () => { open(): Promise<{ sRGBHex: string }> } }} */ (/** @type {unknown} */ (window)).EyeDropper;
            new EyeDropper().open().then(function (res) { setPickerColor(picked, res.sRGBHex); }).catch(function () {});
        }
    });

    // The name renderer wraps the name in styling and badges, so only the text node holding it changes.
    document.addEventListener('input', function (e) {
        var t = e.target;
        if (!(t instanceof HTMLInputElement) || t.id !== 'pe-name') return;
        var root = t.closest('[data-pe]');
        if (!root) return;
        var prev = t.dataset.pePrev || t.defaultValue.trim();
        var next = t.value.trim() || t.defaultValue.trim();
        root.querySelectorAll('[data-cos-preview-name]').forEach(function (el) {
            var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
            for (var n = walker.nextNode(); n; n = walker.nextNode()) {
                if ((n.nodeValue || '').trim() === prev) {
                    n.nodeValue = next;
                    break;
                }
            }
        });
        t.dataset.pePrev = next;
    });

    document.addEventListener('reset', function (e) {
        var name = e.target instanceof HTMLFormElement ? e.target.querySelector('#pe-name') : null;
        if (!name) return;
        var field = name;
        setTimeout(function () { field.dispatchEvent(new Event('input', { bubbles: true })); });
    });

    document.addEventListener('input', function (e) {
        var t = e.target;
        if (!(t instanceof HTMLInputElement) || !t.matches('[data-pe-search]')) return;
        var p = t.closest('[data-pe-picker]');
        if (!p) return;
        var q = t.value.trim().toLowerCase();
        p.querySelectorAll('[data-pe-item]').forEach(function (item) {
            /** @type {HTMLElement} */ (item).hidden = q !== '' && item.getAttribute('data-id') !== 'none'
                && (item.getAttribute('data-search') || '').indexOf(q) === -1;
        });
    });

    function openModal() {
        var modal = document.getElementById(MODAL_ID);
        // #lk-modal (top-up) can sit on top of the editor; it owns the keyboard then.
        return modal && modal.hasAttribute('open') && !document.querySelector('#lk-modal[open]') ? modal : null;
    }

    // Escape steps back one level: colour popover (kit) → picker → tiles → closes the modal. Handled here,
    // not by the dialog, because focus can drop to <body> after a popover closes.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var modal = openModal();
        if (!modal || document.querySelector('[data-color-picker-popover]:popover-open')) return;
        e.preventDefault();
        e.stopPropagation();
        var root = modal.querySelector('[data-pe]');
        var mode = root && root.getAttribute('data-pe-mode');
        if (root && mode && mode !== 'tiles') {
            close(root);
            var opener = root.querySelector('[data-pe-open="' + mode + '"]');
            if (opener instanceof HTMLElement) opener.focus({ preventScroll: true });
            return;
        }
        var closeBtn = modal.querySelector('.pe__close, [data-modal-close]');
        if (closeBtn instanceof HTMLElement) closeBtn.click();
    }, true);

    // Keep focus inside the editor while it is open (the dialog is not a native modal).
    document.addEventListener('focusin', function (e) {
        var modal = openModal();
        if (!modal || !(e.target instanceof Node) || modal.contains(e.target)) return;
        var target = Array.prototype.find.call(modal.querySelectorAll('[data-pe-back], .pe-tile, .pe__close'), function (el) {
            return el instanceof HTMLElement && el.offsetParent !== null;
        });
        if (target instanceof HTMLElement) target.focus({ preventScroll: true });
    });

    // Balance changes (top-up in #lk-modal) arrive as user-change; the footer re-evaluates the shortfall.
    document.addEventListener('user-change', function (e) {
        var d = /** @type {CustomEvent} */ (e).detail;
        var root = document.querySelector('#' + MODAL_ID + ' [data-pe]');
        if (!root || !d || d.balance === undefined) return;
        root.setAttribute('data-balance', String(d.balance));
        var p = picker(root);
        if (p && p.hasAttribute('data-mode')) footer(root, p);
    });

    /** A picker named by the address (?pick=frames) opens once the editor body arrives. */
    var startPicker = '';

    document.addEventListener('htmx:afterSettle', function (e) {
        var target = e.target;
        if (target instanceof Element && target.closest('#' + MODAL_ID)) {
            target.querySelectorAll('[data-pe]').forEach(init);
            var root = target.querySelector('[data-pe]');
            if (root && startPicker) {
                open(root, startPicker);
                startPicker = '';
            }
        }
    });

    // /profile/editor opened directly lands on the profile with ?openEditor: the editor opens over it.
    function openFromAddress() {
        var url = new URL(window.location.href);
        if (!url.searchParams.has('openEditor') || !document.getElementById(MODAL_ID)) return;
        startPicker = (url.searchParams.get('pick') || '').replace(/[^a-z-]/g, '');
        url.searchParams.delete('openEditor');
        url.searchParams.delete('pick');
        window.history.replaceState({}, '', url.pathname + url.search + url.hash);
        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.hidden = true;
        trigger.setAttribute('data-modal-open', MODAL_ID);
        document.body.appendChild(trigger);
        setTimeout(function () {
            trigger.click();
            trigger.remove();
        }, 60);
    }

    if (document.readyState !== 'loading') {
        openFromAddress();
    } else {
        document.addEventListener('DOMContentLoaded', openFromAddress);
    }
})();
