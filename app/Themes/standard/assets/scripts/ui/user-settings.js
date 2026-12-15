// @ts-check

(function () {
    'use strict';

    var MODAL_ID = 'user-settings-modal';

    /** @param {unknown} value */
    function cssEscape(value) {
        return String(value).replace(/["\\]/g, '\\$&');
    }

    /** @param {string} tab */
    function activateTabWhenReady(tab) {
        var found = document.getElementById(MODAL_ID);
        if (!found) return;
        var modal = found;

        var attempts = 0;
        var tryClick = function () {
            var item = modal.querySelector(
                '.user-settings__nav-item[data-tab-path="' + cssEscape(tab) + '"]',
            );
            if (item instanceof HTMLElement) {
                var root = item.closest('.user-settings');
                if (!item.classList.contains('active')) {
                    item.click();
                } else if (root) {
                    root.setAttribute('data-us-view', 'detail');
                }
                return true;
            }
            return false;
        };

        if (tryClick()) return;

        var timer = setInterval(function () {
            attempts += 1;
            if (tryClick() || attempts > 40) {
                clearInterval(timer);
            }
        }, 100);
    }

    // Every fresh open starts on the phone nav list; a deep link then pushes its tab.
    function resetView() {
        var modal = document.getElementById(MODAL_ID);
        var root = modal && modal.querySelector('.user-settings');
        if (root) root.setAttribute('data-us-view', 'list');
    }

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (target instanceof Element && target.closest('[data-modal-open="' + MODAL_ID + '"]')) resetView();
    }, true);

    /** @param {string} [tab] */
    function openSettingsModal(tab) {
        resetView();

        var trigger = document.querySelector('[data-modal-open="' + MODAL_ID + '"]');
        var temp = null;

        if (!trigger) {
            temp = document.createElement('button');
            temp.type = 'button';
            temp.setAttribute('data-modal-open', MODAL_ID);
            temp.style.display = 'none';
            document.body.appendChild(temp);
            trigger = temp;
        }

        if (trigger instanceof HTMLElement) {
            trigger.click();
        }

        if (temp) {
            temp.remove();
        }

        if (tab && tab !== 'full') {
            activateTabWhenReady(tab);
        }
    }

    // Per-tab skeleton that mirrors the real body under the (kept) sticky head.
    /** @param {number} count */
    function skeletonRows(count) {
        var html = '<div class="us-skel__group"><div class="skeleton us-skel__title"></div>';
        for (var i = 0; i < count; i++) {
            html +=
                '<div class="us-skel__row">' +
                    '<div class="us-skel__label"><div class="skeleton us-skel__name"></div><div class="skeleton us-skel__hint"></div></div>' +
                    '<div class="skeleton us-skel__control"></div>' +
                '</div>';
        }
        return html + '</div>';
    }

    /** @param {string} path */
    function buildTabSkeleton(path) {
        var wrap = document.createElement('div');
        wrap.className = 'us-skel';
        wrap.setAttribute('aria-hidden', 'true');
        var html;
        switch (path) {
            case 'main':
                html = skeletonRows(1) + skeletonRows(2);
                break;
            case 'appearance':
                html = '<div class="us-skel__group"><div class="skeleton us-skel__title"></div><div class="us-skel__cards">' +
                    '<div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div></div>';
                break;
            case 'payments':
                html = skeletonRows(1) + '<div class="skeleton us-skel__segment"></div>' + skeletonRows(4);
                break;
            default:
                html = skeletonRows(3) + skeletonRows(2);
        }
        wrap.innerHTML = html;
        return wrap;
    }

    /** @param {HTMLFormElement} form */
    function serialize(form) {
        /** @type {string[]} */
        var out = [];
        new FormData(form).forEach(function (value, key) {
            // current_password only confirms a change; password managers autofill it on open,
            // which must not count as an edit.
            if (key.charAt(0) === '_' || key === 'current_password') return;
            out.push(key + '=' + (typeof value === 'string' ? value : ''));
        });
        return out.join('&');
    }

    /** @type {WeakMap<HTMLFormElement, string>} */
    var baselines = new WeakMap();

    /** @param {ParentNode} scope */
    function captureBaselines(scope) {
        scope.querySelectorAll('form[data-us-dirty]').forEach(function (form) {
            if (form instanceof HTMLFormElement && !baselines.has(form)) {
                baselines.set(form, serialize(form));
            }
        });
    }

    /** @param {HTMLFormElement} form */
    function isDirty(form) {
        return baselines.has(form) && baselines.get(form) !== serialize(form);
    }

    /** @param {HTMLFormElement} form */
    function syncForm(form) {
        var dirty = isDirty(form);
        form.toggleAttribute('data-us-is-dirty', dirty);
        var bar = form.querySelector('[data-us-savebar]');
        if (bar instanceof HTMLElement) {
            var opening = dirty && !bar.hasAttribute('data-open');
            // Toggle an attribute, not [hidden], so CSS can animate both in and out.
            bar.toggleAttribute('data-open', dirty);
            // The bar sticks over the bottom of the pane: the field being typed in moves clear of it (scroll-padding).
            var typing = document.activeElement;
            if (opening && typing instanceof HTMLElement && form.contains(typing)) {
                var field = typing;
                setTimeout(function () { field.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }, 320);
            }
            bar.toggleAttribute('inert', !dirty);
            bar.setAttribute('aria-hidden', dirty ? 'false' : 'true');
        }

        form.querySelectorAll('[data-us-reveal-for]').forEach(function (row) {
            var source = form.elements.namedItem(row.getAttribute('data-us-reveal-for') || '');
            if (row instanceof HTMLElement && source instanceof HTMLInputElement) {
                row.hidden = source.value === source.defaultValue;
            }
        });

        var uri = form.elements.namedItem('uri');
        var preview = form.querySelector('[data-us-slug-preview]');
        if (uri instanceof HTMLInputElement && preview instanceof HTMLElement) {
            preview.textContent = uri.value.trim() || preview.getAttribute('data-fallback') || '';
        }
    }

    /** @param {ParentNode} scope */
    function hasDirtyForm(scope) {
        var forms = scope.querySelectorAll('form[data-us-dirty]');
        for (var i = 0; i < forms.length; i++) {
            var form = forms[i];
            if (form instanceof HTMLFormElement && isDirty(form)) return true;
        }
        return false;
    }

    /** @param {Element | null} root */
    function confirmLeave(root) {
        if (!root || !hasDirtyForm(root)) return true;
        return window.confirm(root.getAttribute('data-us-dirty-confirm') || '');
    }

    /** @param {HTMLFormElement} form */
    function commitDefaults(form) {
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement)) return;
            if (el.type === 'password') {
                el.value = '';
                el.defaultValue = '';
            } else if (el.type === 'checkbox' || el.type === 'radio') {
                /** @type {HTMLInputElement} */ (el).defaultChecked = /** @type {HTMLInputElement} */ (el).checked;
            } else if (el.type !== 'hidden') {
                el.defaultValue = el.value;
            }
        });
        baselines.set(form, serialize(form));
        syncForm(form);
    }

    /**
     * flute-ui marks the submitter aria-busy for the request's lifetime and fills
     * [data-field-error] slots on a 422. Busy cleared + no filled slot = saved.
     * @param {Element} button
     * @param {() => void} onSuccess
     */
    function whenSaved(button, onSuccess) {
        var form = button.closest('form');
        var observer = new MutationObserver(function () {
            if (button.getAttribute('aria-busy') === 'true') return;
            observer.disconnect();
            if (form && !form.querySelector('[data-has-error="true"]')) onSuccess();
        });
        observer.observe(button, { attributes: true, attributeFilter: ['aria-busy'] });
        setTimeout(function () { observer.disconnect(); }, 20000);
    }

    /** @param {Element | null} anchor */
    function flashSaved(anchor) {
        var group = anchor && anchor.closest('.us-group');
        var badge = group && group.querySelector('[data-us-saved]');
        if (!(badge instanceof HTMLElement)) return;
        var shown = badge;
        badge.setAttribute('data-visible', '');
        clearTimeout(Number(badge.dataset.timer || 0));
        badge.dataset.timer = String(setTimeout(function () { shown.removeAttribute('data-visible'); }, 1800));
    }

    document.addEventListener('input', function (event) {
        var form = event.target instanceof Element ? event.target.closest('form[data-us-dirty]') : null;
        if (form instanceof HTMLFormElement) syncForm(form);
    });
    document.addEventListener('change', function (event) {
        var form = event.target instanceof Element ? event.target.closest('form[data-us-dirty]') : null;
        if (form instanceof HTMLFormElement) syncForm(form);
    });
    // ⌘S / Ctrl+S saves the dirty form that is on screen (same shortcut as the admin strip).
    document.addEventListener('keydown', function (event) {
        if (!(event.metaKey || event.ctrlKey) || event.altKey || event.shiftKey || String(event.key).toLowerCase() !== 's') return;
        var forms = document.querySelectorAll('#' + MODAL_ID + ' form[data-us-is-dirty]');
        for (var i = 0; i < forms.length; i++) {
            var form = forms[i];
            if (form instanceof HTMLFormElement && form.getClientRects().length > 0) {
                event.preventDefault();
                form.requestSubmit(/** @type {HTMLElement|null} */ (form.querySelector('[data-us-savebar] [type="submit"]')));
                return;
            }
        }
    });
    // Fallback for forms that appeared without an htmx settle (baseline before the first edit).
    document.addEventListener('focusin', function (event) {
        var form = event.target instanceof Element ? event.target.closest('form[data-us-dirty]') : null;
        if (form instanceof HTMLFormElement && !baselines.has(form)) baselines.set(form, serialize(form));
    });
    document.addEventListener('htmx:afterSettle', function (event) {
        var target = event.target;
        if (target instanceof Element && target.closest('#' + MODAL_ID)) captureBaselines(target);
    });

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) return;
        var discard = target.closest('[data-us-discard]');
        if (!discard) return;
        var form = discard.closest('form');
        if (!(form instanceof HTMLFormElement)) return;
        event.preventDefault();
        form.reset();
        form.querySelectorAll('[data-field-error]').forEach(function (slot) {
            slot.textContent = '';
            slot.removeAttribute('data-has-error');
            slot.removeAttribute('data-visible');
        });
        form.querySelectorAll('[aria-invalid="true"], [data-invalid="true"]').forEach(function (el) {
            el.removeAttribute('aria-invalid');
            el.removeAttribute('data-invalid');
        });
        syncForm(form);
    });

    // Capture phase: runs before flute-ui's submit handler marks the submitter busy.
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-us-dirty')) return;
        var submitter = /** @type {SubmitEvent} */ (event).submitter || form.querySelector('[data-us-savebar] [type="submit"]');
        if (submitter) whenSaved(submitter, function () { commitDefaults(form); });
    }, true);

    // The open tab lives in the address, so a reload or a shared link comes back to it.
    /** @param {string} tab */
    function rememberTab(tab) {
        var url = new URL(window.location.href);
        if (tab) url.searchParams.set('openSettings', tab);
        else url.searchParams.delete('openSettings');
        window.history.replaceState(window.history.state, '', url);
    }

    document.addEventListener('close', function (event) {
        var dialog = event.target;
        if (dialog instanceof HTMLDialogElement && dialog.id === MODAL_ID) rememberTab('');
    }, true);

    // Escape raises `cancel`, which does not bubble: only a capture listener sees it before the dialog closes.
    document.addEventListener('cancel', function (event) {
        var dialog = event.target;
        if (!(dialog instanceof HTMLDialogElement) || dialog.id !== MODAL_ID) return;
        if (confirmLeave(dialog.querySelector('.user-settings'))) return;
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);

    // Capture phase: must run before htmx's own click handler on the nav link, or a
    // cancelled "leave unsaved changes?" could not stop the request.
    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) return;

        var dialog = target.closest('#' + MODAL_ID);
        var closing = dialog && (target.hasAttribute('data-overlay-backdrop') || target.closest('[data-modal-close]'));
        if (dialog && closing && !confirmLeave(dialog.querySelector('.user-settings'))) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        var root = target.closest('.user-settings');
        if (!root || closing) return;

        if (target.closest('[data-us-back]')) {
            if (!confirmLeave(root)) return;
            root.setAttribute('data-us-view', 'list');
            return;
        }

        var item = target.closest('.user-settings__nav-item');
        if (!item) return;

        var path = item.getAttribute('data-tab-path') || '';
        var contentEl = root.querySelector('#tab-content');
        var sameTab = contentEl && contentEl.getAttribute('data-tab-path') === path && item.classList.contains('active');

        if (!sameTab && !confirmLeave(root)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        root.querySelectorAll('.user-settings__nav-item.active').forEach(function (el) {
            el.classList.remove('active');
            el.removeAttribute('aria-current');
        });
        item.classList.add('active');
        item.setAttribute('aria-current', 'page');
        root.setAttribute('data-us-view', 'detail');
        if (path) rememberTab(path);

        // Re-selecting the loaded tab (phone list → same tab) needs no request.
        if (sameTab) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (!item.hasAttribute('hx-get') || !contentEl) return;

        contentEl.setAttribute('data-tab-path', path);
        var title = contentEl.querySelector('[data-us-head-title]');
        var desc = contentEl.querySelector('[data-us-head-desc]');
        if (title) title.textContent = item.getAttribute('data-us-title') || '';
        if (desc instanceof HTMLElement) {
            desc.textContent = item.getAttribute('data-us-desc') || '';
            desc.hidden = desc.textContent === '';
        }
        var body = contentEl.querySelector('.us-panel__body');
        if (body) {
            body.innerHTML = '';
            body.appendChild(buildTabSkeleton(path));
        }
        var main = root.querySelector('.user-settings__main');
        if (main) main.scrollTop = 0;

        // Issue the request ourselves: a deep link clicks the item right after the modal
        // body lands, before htmx has bound the link, which left the skeleton up forever.
        event.preventDefault();
        event.stopImmediatePropagation();
        if (window.htmx) window.htmx.ajax('GET', item.getAttribute('hx-get') || '', { target: contentEl, swap: 'outerHTML' });
    }, true);

    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!(input instanceof HTMLInputElement) || input.name !== 'theme' || input.type !== 'radio') return;

        if (!input.closest('.theme-picker') || !input.hasAttribute('data-save-theme')) return;

        var theme = input.value;
        if (theme === 'system') {
            setCookie('theme', '', -1);
        } else {
            setCookie('theme', theme, 365);
        }
        window.dispatchEvent(new CustomEvent('switch-theme', { detail: { theme: theme } }));
        flashSaved(input);
    });

    /** @type {Record<string, ReturnType<typeof setTimeout>>} */
    var notifTimers = {};
    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!(input instanceof HTMLInputElement)) return;

        if (input.id === 'notification-sound-profile-toggle') {
            flashSaved(input);
            return;
        }

        // A kit select posts through a hidden input, so the flag may sit on its row.
        var holder = input.closest('[data-autosave]');
        var saveType = holder && holder.getAttribute('data-autosave');
        if (!saveType) return;

        clearTimeout(notifTimers[saveType]);
        notifTimers[saveType] = setTimeout(function () {
            var btn = document.getElementById('autosave-' + saveType);
            if (!btn) return;
            whenSaved(btn, function () { flashSaved(btn); });
            btn.click();
        }, 600);
    });

    function checkAutoOpen() {
        var params = new URLSearchParams(window.location.search);
        if (!params.has('openSettings')) return;

        var tab = params.get('openSettings') || 'full';
        params.delete('openSettings');

        var qs = params.toString();
        var newUrl = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        window.history.replaceState({}, '', newUrl);

        setTimeout(function () { openSettingsModal(tab); }, 60);
    }

    if (document.readyState !== 'loading') {
        checkAutoOpen();
    } else {
        document.addEventListener('DOMContentLoaded', checkAutoOpen);
    }

    // Opens the modal in place (capture phase, so htmx boost never sees the link).
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        var target = event.target;
        if (!(target instanceof Element)) return;
        var link = target.closest('a[href]');
        if (!(link instanceof HTMLAnchorElement) || link.target === '_blank') return;
        if (!document.getElementById(MODAL_ID)) return;

        var url;
        try {
            url = new URL(link.href, window.location.href);
        } catch (e) {
            return;
        }
        if (url.origin !== window.location.origin || !/\/profile\/settings\/?$/.test(url.pathname)) return;

        event.preventDefault();
        event.stopPropagation();
        openSettingsModal(url.searchParams.get('tab') || 'full');
    }, true);

    // Those links open a modal, so the hover/press page prefetch must skip them.
    function markSettingsLinks() {
        document.querySelectorAll('a[href$="/profile/settings"], a[href*="/profile/settings?"]').forEach(function (a) {
            a.setAttribute('data-no-prefetch', '');
        });
    }
    markSettingsLinks();
    document.addEventListener('htmx:afterSettle', markSettingsLinks);

    // A boosted swap never re-fires DOMContentLoaded: re-run the auto-open once the URL is pushed.
    document.addEventListener('htmx:pushedIntoHistory', checkAutoOpen);
})();
