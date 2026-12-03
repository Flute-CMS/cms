// @ts-check
/**
 * Translatable form fields: one switcher per form flips every [data-i18n-field] to the same language.
 * Edits are client-side: the form turns dirty and saves through the unsaved-changes bar.
 *
 * The switcher sits in the header of the nearest block that has one; with data-i18n-form it stays in a page header.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var STORE = 'flute.i18n.locale';
    var menu = /** @type {NonNullable<Window['__fluteI18nMenu']>} */ (global.__fluteI18nMenu);

    function remembered() {
        try {
            return global.localStorage.getItem(STORE) || '';
        } catch (e) {
            return '';
        }
    }

    /** @param {string} locale */
    function remember(locale) {
        try {
            global.localStorage.setItem(STORE, locale);
        } catch (e) {
            /* storage blocked: the choice lasts for this page only */
        }
    }

    /** Moved switchers keep their form here (they may no longer sit inside it). */
    /** @type {WeakMap<Element, HTMLFormElement>} */
    var formOfBar = new WeakMap();
    /** @type {WeakMap<HTMLFormElement, Element>} */
    var barOfForm = new WeakMap();

    /** @param {Element} bar */
    function localesOf(bar) {
        return (bar.getAttribute('data-locales') || '').split(',').filter(Boolean);
    }

    /**
     * @param {HTMLFormElement} form
     * @returns {Element|null}
     */
    function barOf(form) {
        return barOfForm.get(form) || form.querySelector('[data-i18n-bar]') ||
            doc.querySelector('[data-i18n-bar][data-i18n-form="' + (form.getAttribute('data-flute-form') || '') + '"]');
    }

    /**
     * @param {Element} bar
     * @returns {HTMLFormElement|null}
     */
    function formOf(bar) {
        var named = bar.getAttribute('data-i18n-form');
        return formOfBar.get(bar) || /** @type {HTMLFormElement|null} */ (bar.closest('form') || (named ? doc.querySelector('form[data-flute-form="' + named + '"]') : null));
    }

    /** @param {Element} field @param {string} locale */
    function control(field, locale) {
        var pane = field.querySelector('[data-i18n-pane="' + locale + '"]');
        // The text control, never a mode radio or checkbox sharing the pane.
        return pane ? /** @type {HTMLInputElement|null} */ (pane.querySelector('input:not([type=radio]):not([type=checkbox]):not([type=hidden]), textarea')) : null;
    }

    /** @param {HTMLInputElement|null} el */
    function valueOf(el) {
        if (!el) return '';
        var rt = /** @type {any} */ (global).fluteRichTextEditor;
        var inst = rt && rt.instances && rt.instances[el.id];
        var raw = inst && typeof rt._value === 'function' ? rt._value(inst) : el.value;
        return String(raw || '').replace(/<[^>]*>/g, '').trim() === '' ? '' : String(raw);
    }

    /**
     * @param {HTMLFormElement} form
     * @returns {Element[]}
     */
    function fields(form) {
        return Array.prototype.slice.call(form.querySelectorAll('[data-i18n-field]'));
    }

    /** @param {HTMLFormElement} form @param {string} def @param {string} locale */
    function missing(form, def, locale) {
        return fields(form).filter(function (field) {
            return valueOf(control(field, def)) !== '' && valueOf(control(field, locale)) === '';
        });
    }

    /** @param {Element} bar @param {string} locale */
    function languageName(bar, locale) {
        var btn = bar.querySelector('[data-i18n-locale="' + locale + '"]');
        return (btn && btn.getAttribute('data-i18n-name')) || locale.toUpperCase();
    }

    /** @param {HTMLFormElement} form */
    function paint(form) {
        const bar = barOf(form);
        if (!bar) return;
        var def = bar.getAttribute('data-default') || '';
        var locale = bar.getAttribute('data-current') || def;

        fields(form).forEach(function (field) {
            var gap = locale !== def && valueOf(control(field, def)) !== '' && valueOf(control(field, locale)) === '';
            var note = /** @type {HTMLElement|null} */ (field.querySelector('[data-i18n-missing]'));
            if (note) note.hidden = !gap;
        });

        localesOf(bar).forEach(function (code) {
            var gap = code !== def && missing(form, def, code).length > 0;
            bar.querySelectorAll('[data-i18n-locale="' + code + '"] [data-i18n-dot]').forEach(function (dot) {
                /** @type {HTMLElement} */ (dot).hidden = !gap;
            });
            if (code === locale) {
                var head = bar.querySelector('summary [data-i18n-dot]');
                if (head) /** @type {HTMLElement} */ (head).hidden = !gap;
            }
        });
    }

    /** @param {HTMLFormElement} form @param {string} locale */
    function show(form, locale) {
        var bar = barOf(form);
        if (!bar) return;
        if (localesOf(bar).indexOf(locale) === -1) locale = bar.getAttribute('data-default') || '';
        bar.setAttribute('data-current', locale);

        fields(form).forEach(function (field) {
            field.querySelectorAll('[data-i18n-pane]').forEach(function (pane) {
                /** @type {HTMLElement} */ (pane).hidden = pane.getAttribute('data-i18n-pane') !== locale;
            });
            var tag = field.querySelector('[data-i18n-tag]');
            if (tag) tag.textContent = locale.toUpperCase();
            var label = field.querySelector('.flute-field__label[for]');
            var el = control(field, locale);
            if (label && el) label.setAttribute('for', el.id);
        });

        bar.querySelectorAll('[data-i18n-locale]').forEach(function (btn) {
            var on = btn.getAttribute('data-i18n-locale') === locale;
            btn.setAttribute(btn.hasAttribute('aria-checked') ? 'aria-checked' : 'aria-pressed', on ? 'true' : 'false');
        });
        var current = bar.querySelector('[data-i18n-current]');
        if (current) current.textContent = locale.toUpperCase();
        var flagSlot = bar.querySelector('[data-i18n-current-flag]');
        var flag = bar.querySelector('[data-i18n-locale="' + locale + '"] .flute-flag');
        if (flagSlot) flagSlot.replaceChildren.apply(flagSlot, flag ? [flag.cloneNode(true)] : []);

        bar.querySelectorAll('[data-i18n-ai="redo"]').forEach(function (redo) {
            /** @type {HTMLElement} */ (redo).hidden = redo.getAttribute('data-i18n-source') === locale;
        });
        var heading = bar.querySelector('[data-i18n-ai-heading]');
        if (heading) heading.textContent = (heading.getAttribute('data-label') || '').replace(':lang', languageName(bar, locale));

        paint(form);
    }

    /** @param {string} message @param {string} type */
    function toast(message, type) {
        doc.body.dispatchEvent(new global.CustomEvent('flute:ui.toast', { detail: { message: message, type: type } }));
    }

    /**
     * @param {string} message
     * @returns {Promise<boolean>}
     */
    function confirmed(message) {
        var tables = /** @type {any} */ (global).FluteAdminTables;
        if (tables && typeof tables.confirm === 'function') return tables.confirm(message);
        return Promise.resolve(global.confirm(message));
    }

    /** @param {HTMLInputElement} el @param {string} value */
    function fill(el, value) {
        var rt = /** @type {any} */ (global).fluteRichTextEditor;
        if (rt && rt.instances && rt.instances[el.id]) {
            rt.destroyInstance(el.id);
            el.value = value;
            rt.initialize(el);
        } else {
            el.value = value;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /** The field itself, or the rich text editor that replaced it. @param {HTMLInputElement} el */
    function reveal(el) {
        var fx = global.FluteEffects;
        if (!fx || !fx.reveal) return;
        var shown = el.hidden || el.getClientRects().length === 0 ? (el.parentElement && el.parentElement.querySelector('.ProseMirror')) : el;
        if (shown) fx.reveal(shown);
    }

    /** @param {HTMLInputElement} el */
    function formatOf(el) {
        var editor = el.getAttribute('data-editor');
        // The code editor holds a whole HTML document (e-mail HTML mode): its tags are checked too.
        if (editor === 'code') return 'html';
        return editor === 'richtext' ? el.getAttribute('data-format') || 'html' : 'text';
    }

    /** @param {HTMLFormElement} form @param {string} mode @param {HTMLElement} trigger */
    function translate(form, mode, trigger) {
        var bar = /** @type {HTMLElement} */ (barOf(form));
        var text = JSON.parse(bar.getAttribute('data-i18n-text') || '{}');
        var def = bar.getAttribute('data-default') || '';
        var current = bar.getAttribute('data-current') || def;
        var from = mode === 'redo' ? trigger.getAttribute('data-i18n-source') || def : def;
        var targets = mode === 'redo' ? [current] : localesOf(bar).filter(function (l) { return l !== def; });

        /** @type {Array<{key: string, text: string, format: string, targets: string[]}>} */
        var items = [];
        fields(form).forEach(function (field) {
            var source = control(field, from);
            var body = valueOf(source);
            if (!source || body === '') return;
            var want = targets.filter(function (l) {
                return mode === 'redo' || valueOf(control(field, l)) === '';
            });
            if (want.length) items.push({ key: field.getAttribute('data-field') || '', text: body, format: formatOf(source), targets: want });
        });

        if (!items.length) {
            toast(text.none, 'info');
            return;
        }

        var token = form.querySelector('[name="x-csrf-token"]') || doc.querySelector('meta[name="csrf-token"]');
        bar.setAttribute('data-busy', '');
        trigger.setAttribute('disabled', '');
        // Flute AI at work on the switcher's menu button (styles: ui/_i18n.scss "Flute AI at work").
        var magic = bar.querySelector('.flute-more > summary');
        if (magic) magic.classList.add('flute-ai-working');
        var notice = global.setTimeout(function () { toast(text.working, 'info'); }, 1000);

        global.fetch(bar.getAttribute('data-i18n-endpoint') || '', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-Token': token ? (token.getAttribute('content') || /** @type {HTMLInputElement} */ (token).value || '') : '',
            },
            body: JSON.stringify({ source: from, items: items }),
        })
            .then(function (res) {
                // An HTML error page is not JSON: the toast says the step failed, not the parser.
                return res.json().catch(function () { return null; }).then(function (json) {
                    if (!res.ok || !json) throw new Error(json && json.error ? json.error : text.failed);
                    return json;
                });
            })
            .then(function (json) {
                var done = 0;
                var results = json.results || {};
                fields(form).forEach(function (field) {
                    var byLocale = results[field.getAttribute('data-field') || ''] || {};
                    Object.keys(byLocale).forEach(function (locale) {
                        var el = control(field, locale);
                        if (!el || typeof byLocale[locale] !== 'string') return;
                        fill(el, byLocale[locale]);
                        reveal(el);
                        done++;
                    });
                });
                if (done) toast(text.done.replace(':count', String(done)), 'success');
                if (json.rejected) toast(text.rejected.replace(':count', String(json.rejected)), 'warning');
                if (!done && !json.rejected) toast(text.failed, 'error');
                paint(form);
            })
            .catch(function (err) {
                toast(err && err.message ? err.message : text.failed, 'error');
            })
            .finally(function () {
                global.clearTimeout(notice);
                bar.removeAttribute('data-busy');
                trigger.removeAttribute('disabled');
                if (!magic) return;
                var m = magic;
                m.classList.replace('flute-ai-working', 'flute-ai-ending');
                global.setTimeout(function () { m.classList.remove('flute-ai-ending'); }, 260);
            });
    }

    /** @param {Element} bar */
    function bind(bar) {
        if (bar.hasAttribute('data-i18n-ready')) return;
        const form = formOf(bar);
        bar.setAttribute('data-i18n-ready', '');
        if (!form) return;
        formOfBar.set(bar, form);
        barOfForm.set(form, bar);
        place(bar, form);

        show(form, remembered() || bar.getAttribute('data-start') || bar.getAttribute('data-default') || '');
        menu.bindSubmenu(bar);

        bar.addEventListener('click', function (e) {
            var target = /** @type {Element} */ (e.target);
            var opener = target.closest('[data-i18n-ai-open], [data-i18n-ai-back]');
            if (opener) {
                // Not a pick: keep the menu open (admin-more-menu.js closes it on any click inside).
                e.stopPropagation();
                if (opener.hasAttribute('data-i18n-ai-back')) menu.closeSub(bar, true);
                else menu.openSub(bar, /** @type {MouseEvent} */ (e).detail === 0, false);
                return;
            }
            var pick = target.closest('[data-i18n-locale]');
            if (pick) {
                var locale = pick.getAttribute('data-i18n-locale') || '';
                remember(locale);
                show(form, locale);
                var details = pick.closest('details');
                if (details) details.open = false;
                return;
            }
            const ai = /** @type {HTMLElement|null} */ (target.closest('[data-i18n-ai]'));
            if (!ai || ai.hasAttribute('disabled')) return;
            var details2 = ai.closest('details');
            if (details2) details2.open = false;
            var mode = ai.getAttribute('data-i18n-ai') || 'fill';
            if (mode === 'redo') {
                var ask = (ai.getAttribute('data-confirm-text') || '').replace(':lang', languageName(bar, bar.getAttribute('data-current') || ''));
                confirmed(ask).then(function (ok) { if (ok) translate(form, mode, ai); });
            } else {
                translate(form, mode, ai);
            }
        });

        var queued = false;
        form.addEventListener('input', function () {
            if (queued) return;
            queued = true;
            global.requestAnimationFrame(function () {
                queued = false;
                paint(form);
            });
        });

        // A required default-language field hidden behind another language:
        // switch to it so the browser can point at it.
        form.addEventListener('invalid', function (e) {
            var pane = /** @type {Element} */ (e.target).closest('[data-i18n-pane]');
            if (pane && /** @type {HTMLElement} */ (pane).hidden) show(form, pane.getAttribute('data-i18n-pane') || '');
        }, true);
    }

    /**
     * @param {Element} title
     * @param {Element} bar
     */
    function headRow(title, bar) {
        var row = doc.createElement('div');
        row.className = 'flute-i18n-head';
        title.before(row);
        row.append(title, bar);
    }

    /** See the placement rule at the top of this file. @param {Element} bar @param {HTMLFormElement} form */
    function place(bar, form) {
        if (bar.hasAttribute('data-i18n-form')) return;
        var modal = form.closest('#flute-admin-overlay, .flute-surface');
        if (modal) {
            var close = modal.querySelector('.flute-admin-overlay__close, .flute-surface__close');
            if (close && close.parentElement && !close.parentElement.querySelector('[data-i18n-bar]')) {
                close.before(bar);
                bar.setAttribute('data-i18n-place', 'modal');
            }
            return;
        }
        var field = form.querySelector('[data-i18n-field]');
        var group = field && field.closest('.flute-settings-group');
        var title = group && group.querySelector(':scope > .flute-settings-group__title');
        if (title) {
            headRow(title, bar);
            bar.setAttribute('data-i18n-place', 'card');
            return;
        }
        var main = form.closest('.flute-shell__main');
        var actions = main && main.querySelector('.flute-ui-page-header__actions');
        if (actions && !actions.querySelector('[data-i18n-bar]')) {
            actions.prepend(bar);
            bar.setAttribute('data-i18n-place', 'page');
        }
    }

    /** @param {ParentNode} [root] */
    function init(root) {
        // A switcher moved out of its form (modal / page header) leaves with it.
        doc.querySelectorAll('[data-i18n-place="modal"], [data-i18n-place="page"]').forEach(function (bar) {
            var form = formOfBar.get(bar);
            if (!form || !form.isConnected) bar.remove();
        });
        (root || doc).querySelectorAll('[data-i18n-bar]').forEach(bind);
    }

    // Sidebar "Translations" badge: any admin save of a translatable value sends
    // flute:i18n.changed (EventSerializer); refresh the count in place.
    doc.addEventListener('flute:i18n.changed', function () {
        var link = doc.querySelector('.flute-shell__menu-item[data-nav-key="translations"]');
        if (!link) return;
        global.fetch((link.getAttribute('href') || '').replace(/\/?$/, '') + '/count', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (json) {
                if (!json || typeof json.count !== 'number') return;
                doc.querySelectorAll('.flute-shell__menu-item[data-nav-key="translations"]').forEach(function (item) {
                    var badge = item.querySelector('.flute-shell__count');
                    if (!json.count) {
                        if (badge) badge.remove();
                        return;
                    }
                    if (!badge) {
                        badge = doc.createElement('span');
                        badge.className = 'flute-shell__count';
                        item.appendChild(badge);
                    }
                    badge.textContent = String(json.count);
                });
            })
            .catch(function () { /* the badge is a hint */ });
    });

    doc.addEventListener('DOMContentLoaded', function () { init(doc); });
    // htmx swaps, surfaces and fragment reloads all mount forms later.
    var scheduled = false;
    new global.MutationObserver(function () {
        if (scheduled) return;
        scheduled = true;
        global.requestAnimationFrame(function () {
            scheduled = false;
            if (doc.querySelector('[data-i18n-bar]:not([data-i18n-ready]), [data-i18n-place="modal"], [data-i18n-place="page"]')) init(doc);
        });
    }).observe(doc.documentElement, { childList: true, subtree: true });
})(window);
