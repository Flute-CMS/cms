// @ts-check
/**
 * Player page client: quick-action modals recompute the 'after' balance; inline edits refresh the page body; the action menu filters as typed and closes on a pick or an outside click.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var root = doc.documentElement;
    if (root.hasAttribute('data-player-detail-js')) {
        return;
    }
    root.setAttribute('data-player-detail-js', '');

    /** @param {HTMLFormElement} form @param {string} name */
    function val(form, name) {
        var el = /** @type {HTMLInputElement|null} */ (
            form.querySelector('[name="' + name + '"]:checked')
            || form.querySelector('[name="' + name + '"]:not([type="radio"]):not([type="checkbox"])')
        );
        return el ? String(el.value || '').trim() : '';
    }

    /** @param {HTMLElement} box @param {HTMLFormElement} form @param {string} term @param {string} dateName */
    function termText(box, form, term, dateName) {
        if (term === 'forever' || term === '') {
            return box.getAttribute('data-forever') || '';
        }
        if (term === 'custom') {
            var date = val(form, dateName);
            return date ? (box.getAttribute('data-until') || '#').replace('#', date) : '…';
        }
        return (box.getAttribute('data-days') || '#').replace('#', term);
    }

    /** @param {string} cls @param {string} text */
    function span(cls, text) {
        var el = doc.createElement('span');
        el.className = cls;
        el.textContent = text;
        return el;
    }

    /** @param {HTMLFormElement} form */
    function update(form) {
        var scope = form.closest('.flute-admin-overlay__body') || form.parentElement;
        var box = /** @type {HTMLElement|null} */ (scope && scope.querySelector('[data-player-preview]'));
        var after = box && box.querySelector('[data-preview-after]');
        if (!box || !after) {
            return;
        }

        var kind = box.getAttribute('data-player-preview');

        if (kind === 'balance') {
            // The direction carries the sign: a negative amount is refused on submit, so it moves nothing here either.
            var amount = Math.max(0, parseFloat(val(form, 'amount').replace(',', '.')) || 0);
            var before = parseFloat(box.getAttribute('data-before') || '0') || 0;
            var take = val(form, 'direction') === 'take';
            var result = before + (take ? -amount : amount);
            var cls = 'player-preview__value' + (result < 0 ? ' is-negative' : amount > 0 && !take ? ' is-changed' : '');
            after.replaceChildren(span(cls, result.toFixed(2).replace(/\B(?=(\d{3})+\.)/g, ' ') + ' ' + (box.getAttribute('data-currency') || '')));
            return;
        }

        if (kind === 'role') {
            // The role comes from the unified picker (chip label); a plain select still works.
            var select = /** @type {HTMLSelectElement|null} */ (form.querySelector('select[name="role"]'));
            var chip = form.querySelector('[data-picker][data-name="role"] .flute-picker__chip-label');
            var chosen = select && select.value ? select.options[select.selectedIndex].text : (chip ? chip.textContent || '' : '');
            if (!chosen) {
                return;
            }
            var pills = box.querySelector('[data-preview-before]');
            var list = doc.createElement('span');
            list.className = 'player-roles';
            if (pills) {
                pills.querySelectorAll('.player-roles__pill').forEach(function (p) {
                    if (p.textContent !== chosen) {
                        list.appendChild(p.cloneNode(true));
                    }
                });
            }
            list.appendChild(span(
                'player-roles__pill player-roles__pill--new',
                chosen + ' · ' + termText(box, form, val(form, 'term'), 'until'),
            ));
            after.replaceChildren(list);
            return;
        }

        if (kind === 'ban') {
            var status = span('player-status player-status--danger', '');
            status.appendChild(span('flute-dot flute-dot--danger', ''));
            status.appendChild(doc.createTextNode(
                (box.getAttribute('data-banned') || '') + ' · ' + termText(box, form, val(form, 'duration'), 'blockedUntil'),
            ));
            after.replaceChildren(status);
        }
    }

    /** @param {Event} e */
    function onEdit(e) {
        var t = /** @type {Element|null} */ (e.target instanceof Element ? e.target : null);
        var form = t && /** @type {HTMLFormElement|null} */ (t.closest('form'));
        if (form) {
            update(form);
        }
    }

    doc.addEventListener('input', onEdit);
    doc.addEventListener('change', onEdit);

    doc.body.addEventListener('flute:surface.refresh', function () {
        var overlay = doc.getElementById('flute-admin-overlay');
        var api = /** @type {{reloadComponent?: (id: string) => void}|undefined} */ (global.FluteAdminTables);
        if ((overlay && overlay.classList.contains('is-open')) || !api || !api.reloadComponent) {
            return;
        }
        if (doc.querySelector('[data-flute-component="player-detail"]')) {
            api.reloadComponent('player-detail');
        }
    });

    function closeMenus(/** @type {Element|null} */ except) {
        doc.querySelectorAll('details.player-hero__more[open]').forEach(function (d) {
            if (d !== except) {
                d.removeAttribute('open');
            }
        });
    }

    doc.addEventListener('click', function (e) {
        var t = e.target instanceof Element ? e.target : null;
        var jump = t && t.closest('[data-player-jump]');
        var section = jump && doc.querySelector('[data-flute-component="' + jump.getAttribute('data-player-jump') + '"]');
        if (section) {
            // The section may stand in a tab that is not open.
            var panel = section.closest('[data-flute-tab-panel]');
            var tabs = panel && panel.closest('[data-flute-tabs]');
            var tab = /** @type {HTMLElement|null} */ (tabs && panel && tabs.querySelector('[data-flute-tab="' + panel.getAttribute('data-flute-tab-panel') + '"]'));
            if (tab && !tab.classList.contains('is-active')) {
                tab.click();
            }
            section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        var menu = t && t.closest('details.player-hero__more');
        // A pick closes the menu; typing in its filter does not.
        closeMenus(menu && t && !t.closest('.player-hero__items a, .player-hero__items button') ? menu : null);
    });

    // An opened menu takes the keyboard into its filter.
    doc.addEventListener('toggle', function (e) {
        var menu = e.target instanceof HTMLDetailsElement && e.target.matches('[data-player-actions]') ? e.target : null;
        var input = /** @type {HTMLInputElement|null} */ (menu && menu.querySelector('[data-player-actions-filter]'));
        if (menu && input) {
            input.value = '';
            filterActions(input);
            if (menu.open) {
                input.focus({ preventScroll: true });
            }
        }
    }, true);

    /** @param {HTMLInputElement} input */
    function filterActions(input) {
        var list = input.closest('.player-hero__menu');
        if (!list) {
            return;
        }
        var query = input.value.trim().toLowerCase();
        var shown = 0;
        list.querySelectorAll('[role="menuitem"]').forEach(function (item) {
            var match = query === '' || (item.textContent || '').toLowerCase().indexOf(query) !== -1;
            /** @type {HTMLElement} */ (item).hidden = !match;
            shown += match ? 1 : 0;
        });
        list.querySelectorAll('.player-hero__gap').forEach(function (gap) {
            /** @type {HTMLElement} */ (gap).hidden = query !== '';
        });
        var none = /** @type {HTMLElement|null} */ (list.querySelector('[data-player-actions-none]'));
        if (none) {
            none.hidden = shown > 0;
        }
    }

    doc.addEventListener('input', function (e) {
        if (e.target instanceof HTMLInputElement && e.target.hasAttribute('data-player-actions-filter')) {
            filterActions(e.target);
        }
    });

    // Enter in the filter runs the first action left.
    doc.addEventListener('keydown', function (e) {
        var input = e.target instanceof HTMLInputElement && e.target.hasAttribute('data-player-actions-filter') ? e.target : null;
        var list = input && input.closest('.player-hero__menu');
        var first = /** @type {HTMLElement|null} */ (list && list.querySelector('[role="menuitem"]:not([hidden])'));
        if (e.key === 'Enter' && input && first && input.value.trim() !== '') {
            e.preventDefault();
            first.click();
        }
    });

    doc.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeMenus(null);
        }
    });
})(window);
