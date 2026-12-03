// @ts-check
/** Admin tables runtime: table fragments, selection, filters, live search, list tabs. Helpers shared via window.__fluteAdminTables. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /** Reload one admin component by GET ?_fragment=<id>. Not ComponentReloader: that one is /wire-only. */
    /** @param {string|null} id @param {Record<string, unknown>} [params] */
    function reloadComponent(id, params) {
        // `ActionResult::reload($id, $params)`: the params ride the fragment GET.
        var u = new global.URL(global.location.href);
        Object.keys(params || {}).forEach(function (k) {
            u.searchParams.set(k, String(/** @type {Record<string, unknown>} */ (params)[k]));
        });
        reloadComponentFrom(u.toString(), id, null);
    }

    /** Component id a [data-flute-list-tabs] link reloads, or null. Exactly one claimant per click, else a shell nav and a fragment fetch both fire. */
    /** @param {Element} link */
    function listTabsTarget(link) {
        var nav = link.closest && link.closest('[data-flute-list-tabs]');
        if (!nav || !link.matches('.flute-list-tabs__tab[href]')) {
            return null;
        }
        var target = nav.getAttribute('data-tabs-target');
        return target && doc.querySelector('[data-flute-component="' + target + '"]') ? target : null;
    }

    // A newer reload of the same fragment makes an older one still under way stale (the next keystroke of a
    // live search): its answer is dropped, so it never draws over the newer one.
    /** @type {Record<string, number>} */
    var reloadSeq = {};
    /** @type {Record<string, AbortController|null>} */
    var reloadAbort = {};

    /** @param {string} sourceUrl @param {string|null} id @param {string|null} pushUrl */
    function reloadComponentFrom(sourceUrl, id, pushUrl) {
        if (!id) {
            return;
        }
        var node = /** @type {Element} */ (doc.querySelector('[data-flute-component="' + id + '"]'));
        if (!node) {
            return;
        }
        var u = new global.URL(sourceUrl, global.location.href);
        u.searchParams.set('_fragment', id);
        u.searchParams.delete('_action');
        var mine = (reloadSeq[id] = (reloadSeq[id] || 0) + 1);
        if (reloadAbort[id]) {
            reloadAbort[id].abort();
        }
        var abort = typeof AbortController !== 'undefined' ? new AbortController() : null;
        reloadAbort[id] = abort;
        // Keep typing across the swap: the named control inside the fragment that owns focus when the answer
        // lands (live search) keeps its focus and caret, and the text typed while the request was out.
        /** @type {string|null} */
        var focusName = null;
        /** @type {string|null} */
        var focusValue = null;
        /** @type {number|null} */
        var selStart = null;
        /** @type {number|null} */
        var selEnd = null;
        var sent = /** @type {HTMLInputElement|null} */ (doc.activeElement);
        var sentValue = sent && node.contains(sent) && typeof sent.value === 'string' ? sent.value : null;
        /** @param {Element} root */
        function rememberFocus(root) {
            var active = /** @type {HTMLInputElement|null} */ (doc.activeElement);
            if (!active || !root.contains(active) || !active.name) {
                return;
            }
            focusName = active.name;
            focusValue = active === sent && typeof active.value === 'string' && active.value !== sentValue ? active.value : null;
            try {
                selStart = active.selectionStart;
                selEnd = active.selectionEnd;
            } catch (err) {
                selStart = null;
            }
        }
        /** @param {Element} root */
        function restoreFocus(root) {
            if (!focusName || !global.CSS || !CSS.escape) {
                return;
            }
            var next = /** @type {HTMLInputElement|null} */ (root.querySelector('[name="' + CSS.escape(focusName) + '"]'));
            if (!next) {
                return;
            }
            try {
                if (focusValue != null && next.value !== focusValue) {
                    next.value = focusValue;
                }
                next.focus({ preventScroll: true });
                if (selStart != null && typeof next.setSelectionRange === 'function') {
                    next.setSelectionRange(selStart, selEnd == null ? selStart : selEnd);
                }
            } catch (err) {
                /* focus restore is best-effort */
            }
        }
        node.setAttribute('aria-busy', 'true');
        ns.boostBar(1);
        ns.fetchWithTimeout(u.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            signal: abort ? abort.signal : undefined,
        })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                ns.boostBar(-1);
                if (reloadSeq[id] !== mine) {
                    return;
                }
                node.removeAttribute('aria-busy');
                // An earlier answer may have swapped the node out since this request left.
                node = doc.querySelector('[data-flute-component="' + id + '"]') || node;
                if (html == null) {
                    if (pushUrl) {
                        global.location.assign(pushUrl);
                    } else {
                        ns.toastError(ns.l10n('load_failed', 'Failed to load data. Please try again.'));
                    }
                    return;
                }
                if (pushUrl) {
                    // The entry being left is marked too, or "back" to it changes the address and not the rows.
                    var here = global.history.state;
                    if (!here || !here.fluteBoost) {
                        global.history.replaceState(Object.assign({}, here, { fluteBoost: id }), '', global.location.href);
                    }
                    global.history.pushState({ fluteBoost: id }, '', pushUrl);
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = String(html).trim();
                var first = tpl.content && tpl.content.firstElementChild;
                rememberFocus(node);
                ns.teardown(node);
                if (first && first.getAttribute && first.getAttribute('data-flute-component') === id) {
                    node.replaceWith(first);
                    ns.enhance(first);
                    restoreFocus(first);
                } else {
                    node.replaceChildren.apply(node, Array.prototype.slice.call(tpl.content.childNodes));
                    ns.enhance(node);
                    restoreFocus(node);
                }
                doc.body.dispatchEvent(new CustomEvent('flute:admin.component.reloaded', { detail: { id: id } }));
            })
            .catch(function () {
                ns.boostBar(-1);
                if (reloadSeq[id] !== mine) {
                    return;
                }
                node.removeAttribute('aria-busy');
                if (pushUrl) {
                    global.location.assign(pushUrl);
                } else {
                    ns.toastError(ns.l10n('load_failed', 'Failed to load data. Please try again.'));
                }
            });
    }

    /** @param {ParentNode} root */
    function selectedIds(root) {
        /** @type {string[]} */
        var ids = [];
        /** @type {NodeListOf<HTMLInputElement>} */ (root.querySelectorAll('[data-flute-select]:checked')).forEach(function (cb) {
            // A record listed under several groups has one checkbox per copy.
            if (cb.value !== '' && ids.indexOf(cb.value) === -1) {
                ids.push(cb.value);
            }
        });
        return ids;
    }

    /** The table CARD, not the inner <table>: the bulk bar is a sibling of the grid, so a bare table match leaves selection dead. */
    /** @param {Element} el */
    function tableRoot(el) {
        return (el.closest && el.closest('[data-flute-table], .flute-table')) || doc;
    }

    /** @param {ParentNode} root */
    function refreshBulkBar(root) {
        // Unique ids: a record listed under several groups has several boxes.
        /** @type {Record<string, boolean>} */
        var total = {};
        /** @type {NodeListOf<HTMLInputElement>} */ (root.querySelectorAll('[data-flute-select]')).forEach(function (cb) {
            if (cb.value !== '') {
                total[cb.value] = true;
            }
        });
        var totalCount = Object.keys(total).length;
        var ids = selectedIds(root);
        var all = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-flute-select-all]'));
        if (all) {
            all.checked = totalCount > 0 && ids.length === totalCount;
            all.indeterminate = ids.length > 0 && ids.length < totalCount;
        }
        var bar = /** @type {HTMLElement|null} */ (root.querySelector('[data-flute-bulk-bar]'));
        if (!bar) {
            return;
        }
        var label = (bar.getAttribute('data-count-template') || ':count').replace(':count', String(ids.length));
        var count = bar.querySelector('[data-flute-bulk-count]');
        // At zero the bar is fading out: keep the last count instead of "0".
        if (count && ids.length > 0) {
            count.textContent = label;
        }
        // The bar itself is display:none while empty, so the announcement lives
        // in an always-rendered sibling.
        var live = root.querySelector('[data-flute-bulk-live]');
        if (live) {
            live.textContent = ids.length > 0 ? label : '';
        }
        if (ids.length > 0) {
            bar.removeAttribute('hidden');
            // Toasts and the page-end reserve stack on the bar's real height
            // (labels wrap on phones), not on a guess in the stylesheet.
            doc.documentElement.style.setProperty('--bulkbar-h', bar.offsetHeight + 'px');
        } else {
            // Focus inside a bar that is about to vanish would drop to <body>.
            if (bar.contains(doc.activeElement)) {
                var back = /** @type {HTMLElement|null} */ (root.querySelector('[data-flute-select-all]') || root.querySelector('[data-flute-select]'));
                if (back) {
                    back.focus();
                }
            }
            bar.setAttribute('hidden', '');
        }
    }

    /** @param {ParentNode} root */
    function clearSelection(root) {
        /** @type {NodeListOf<HTMLInputElement>} */ (root.querySelectorAll('[data-flute-select]')).forEach(function (cb) {
            cb.checked = false;
        });
        refreshBulkBar(root);
    }

    function initSelection() {
        // The header box drives every row box in its card, then falls through to the same sync.
        doc.addEventListener('change', function (e) {
            const t = /** @type {HTMLInputElement|null} */ (e.target);
            if (!t || !t.matches) {
                return;
            }
            if (t.matches('[data-flute-select-all]')) {
                var root = tableRoot(t);
                /** @type {NodeListOf<HTMLInputElement>} */ (root.querySelectorAll('[data-flute-select]')).forEach(function (cb) {
                    cb.checked = t.checked;
                });
                refreshBulkBar(root);
                return;
            }
            if (t.matches('[data-flute-select]')) {
                var rowRoot = tableRoot(t);
                // Keep every copy of the same record (grouped lists) in step.
                if (t.value !== '') {
                    /** @type {NodeListOf<HTMLInputElement>} */ (rowRoot.querySelectorAll('[data-flute-select]')).forEach(function (cb) {
                        if (cb !== t && cb.value === t.value) {
                            cb.checked = t.checked;
                        }
                    });
                }
                refreshBulkBar(rowRoot);
            }
        });

        // Esc drops the selection — unless it belongs to something in front of
        // the list (open menu/modal/sheet) or a field is being edited.
        doc.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape' || e.defaultPrevented) {
                return;
            }
            var bars = doc.querySelectorAll('[data-flute-bulk-bar]:not([hidden])');
            if (bars.length === 0) {
                return;
            }
            var a = doc.activeElement;
            if (a && a.matches && a.matches('input:not([type=checkbox]):not([type=radio]), textarea, select, [contenteditable]')) {
                return;
            }
            if (a && a.closest && a.closest('[aria-modal="true"], [role="dialog"], dialog, [popover]')) {
                return;
            }
            if (doc.querySelector('.flute-confirm.is-open, dialog[open], .flute-more[open]')) {
                return;
            }
            e.preventDefault();
            bars.forEach(function (bar) {
                clearSelection(tableRoot(bar));
            });
        });
    }

    function initListNav() {
        // Native select keeps its name on <select>; page is omitted so a filter change resets to page 1.
        doc.addEventListener('change', function (e) {
            var f = /** @type {Element|null} */ (e.target);
            if (!f || !f.matches || !f.matches('[data-flute-filter]')) {
                return;
            }
            var form = /** @type {HTMLFormElement|null} */ (f.closest('[data-flute-filter-form]') || f.closest('form'));
            if (!form) {
                return;
            }
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });

        // Per-page select in the pagination footer. Each option carries its own
        // ready-made link, so the page size never has to be re-encoded here.
        doc.addEventListener('change', function (e) {
            var sel = /** @type {HTMLSelectElement|null} */ (e.target);
            // Also the phone sort select: every option carries the header link.
            if (!sel || !sel.matches || !sel.matches('[data-flute-per-page], [data-flute-href-select]')) {
                return;
            }
            var option = sel.options[sel.selectedIndex];
            var href = option && option.getAttribute('data-href');
            if (!href) {
                return;
            }
            // Same as a page link: swap only this table, not the whole screen.
            var component = sel.closest('[data-flute-component]');
            if (component) {
                var abs = new global.URL(href, global.location.href).toString();
                reloadComponentFrom(abs, component.getAttribute('data-flute-component'), abs);
            } else {
                ns.shellNavigate(href, true);
            }
        });

        doc.addEventListener('submit', function (e) {
            var form = /** @type {HTMLFormElement|null} */ (e.target);
            if (!form || !form.matches || !form.matches('[data-flute-filter-form]')) {
                return;
            }
            var component = form.closest('[data-flute-component]');
            if (!component) {
                return;
            }
            e.preventDefault();
            var u = new global.URL(form.getAttribute('action') || global.location.pathname, global.location.href);
            new global.FormData(form).forEach(function (value, key) {
                u.searchParams.set(key, String(value));
            });
            var id = component.getAttribute('data-flute-component');
            reloadComponentFrom(u.toString(), id, u.toString());
            doc.querySelectorAll('[data-flute-follows="' + id + '"]').forEach(function (follower) {
                reloadComponentFrom(u.toString(), follower.getAttribute('data-flute-component'), null);
            });
        });

        // Live search: debounced toolbar submit; focus is restored after the fragment swap.
        /** @type {ReturnType<typeof setTimeout>|null} */
        var searchTimer = null;
        doc.addEventListener('input', function (e) {
            var input = /** @type {Element|null} */ (e.target);
            if (!input || !input.matches || !input.matches('.flute-table__search-input')) {
                return;
            }
            const form = /** @type {HTMLFormElement|null} */ (input.closest('[data-flute-filter-form]'));
            if (!form) {
                return;
            }
            if (searchTimer) {
                clearTimeout(searchTimer);
            }
            searchTimer = setTimeout(function () {
                searchTimer = null;
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }, 400);
        });

        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var link = /** @type {HTMLAnchorElement|null} */ (hit && hit.closest && hit.closest('.flute-pagination__link[href], .flute-table__sort[href], [data-flute-boost][href]'));
            if (!link) {
                return;
            }
            var component = link.closest('[data-flute-component]');
            if (!component) {
                return;
            }
            e.preventDefault();
            reloadComponentFrom(link.href, component.getAttribute('data-flute-component'), link.href);
        });

        var revealActiveTabs = function () {
            doc.querySelectorAll('.flute-list-tabs').forEach(function (root) {
                var nav = root.querySelector('.flute-list-tabs__scroll') || root;
                var tab = nav.querySelector('.flute-list-tabs__tab.is-active');
                if (!tab || nav.scrollWidth <= nav.clientWidth) {
                    return;
                }
                var strip = nav.getBoundingClientRect();
                var box = tab.getBoundingClientRect();
                if (box.left < strip.left || box.right > strip.right) {
                    nav.scrollLeft += box.left - strip.left - (strip.width - box.width) / 2;
                }
            });
        };
        doc.body.addEventListener('flute:admin.component.reloaded', revealActiveTabs);
        doc.body.addEventListener('htmx:afterSettle', revealActiveTabs);
        revealActiveTabs();

        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var tab = /** @type {HTMLAnchorElement} */ (hit && hit.closest && hit.closest('[data-flute-list-tabs] .flute-list-tabs__tab[href]'));
            var target = tab ? listTabsTarget(tab) : null;
            if (!target) {
                return;
            }
            var nav = /** @type {Element} */ (tab.closest('[data-flute-list-tabs]'));
            e.preventDefault();
            nav.querySelectorAll('.flute-list-tabs__tab').forEach(function (t) {
                var active = t === tab;
                t.classList.toggle('is-active', active);
                if (active) {
                    t.setAttribute('aria-current', 'page');
                } else {
                    t.removeAttribute('aria-current');
                }
            });
            revealActiveTabs();
            reloadComponentFrom(tab.href, target, tab.href);
        });

        global.addEventListener('popstate', function (e) {
            // A shell-navigation entry reloads the whole screen by itself.
            if (!e.state || !e.state.fluteBoost || e.state.fluteShellNav) {
                return;
            }
            reloadComponentFrom(global.location.href, e.state.fluteBoost, null);
            doc.querySelectorAll('[data-flute-list-tabs][data-flute-component]').forEach(function (nav) {
                reloadComponentFrom(global.location.href, nav.getAttribute('data-flute-component'), null);
            });
        });
    }

    function initComponentReload() {
        // flute-ui's component.reload handler is /wire-only and no-ops on [data-flute-component] nodes, so admin handles it here.
        doc.body.addEventListener('flute:component.reload', function (e) {
            var detail = e && /** @type {CustomEvent} */ (e).detail;
            // An action may ask for several fragments at once; the serializer
            // groups repeated events into a list, so accept both shapes.
            if (Array.isArray(detail)) {
                detail.forEach(function (item) {
                    reloadComponent(item && item.id, item && item.params);
                });
                return;
            }
            reloadComponent(detail && detail.id, detail && detail.params);
        });
    }

    ns.reloadComponent = reloadComponent;
    ns.listTabsTarget = listTabsTarget;
    ns.selectedIds = selectedIds;
    ns.tableRoot = tableRoot;
    ns.refreshBulkBar = refreshBulkBar;
    ns.clearSelection = clearSelection;
    ns.initSelection = initSelection;
    ns.initListNav = initListNav;
    ns.initComponentReload = initComponentReload;
})(window);
