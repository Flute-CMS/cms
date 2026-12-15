// @ts-check
/** Admin tables runtime: data-flute-tabs activation, sliding thumb and hover ink, keyboard walk, remembered tab and #tab~field deep links. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    function initTabs() {
        var TAB_MEMORY_KEY = 'flute-admin-ui-tabs';
        var TAB_MEMORY_LIMIT = 40;
        // Travel curve and duration come from motion tokens; --dur-5 is 0 under reduced motion, which is the whole check.
        function inkMotion() {
            var root = global.getComputedStyle(doc.documentElement);
            return {
                duration: parseFloat(root.getPropertyValue('--dur-5')) || 0,
                easing: root.getPropertyValue('--ease-pop').trim() || 'ease-out'
            };
        }

        function tabMemory() {
            try {
                return JSON.parse(/** @type {string} */ (global.localStorage.getItem(TAB_MEMORY_KEY))) || {};
            } catch (err) {
                return {};
            }
        }

        // During a screen swap the address still names the old page; the swap's own path keys the memory.
        var swappedPath = '';

        /** @param {Element} group */
        function tabMemoryKey(group) {
            var id = group.getAttribute('data-flute-component');
            if (!id || group.hasAttribute('data-flute-tabs-forget')) {
                return null;
            }
            return (swappedPath || global.location.pathname) + '::' + id;
        }

        /** @param {Element} group @param {string|null} index */
        function rememberFluteTab(group, index) {
            var key = tabMemoryKey(group);
            if (!key) {
                return;
            }
            try {
                var store = tabMemory();
                delete store[key];
                store[key] = index;
                var keys = Object.keys(store);
                for (var i = 0; i < keys.length - TAB_MEMORY_LIMIT; i++) {
                    delete store[keys[i]];
                }
                global.localStorage.setItem(TAB_MEMORY_KEY, JSON.stringify(store));
            } catch (err) { /* storage disabled */ }
        }

        // Thumb travel: park it on the target box, then play it back from where
        // it stood. Transform only; the scale morphs the old width into the new.
        /**
         * @param {FluteTabInk} ink
         * @param {{ x: number, y: number, w: number, h: number }} box
         */
        function moveTabInk(ink, box) {
            var prev = ink._inkBox;
            ink._inkBox = box;

            ink.style.opacity = '1';
            ink.style.width = box.w + 'px';
            ink.style.height = box.h + 'px';
            ink.style.transform = 'translate(' + box.x + 'px, ' + box.y + 'px)';

            var motion = inkMotion();
            if (!prev || typeof ink.animate !== 'function' || !motion.duration) {
                return;
            }
            if (prev.x === box.x && prev.y === box.y && prev.w === box.w && prev.h === box.h) {
                return;
            }

            var sx = prev.w / box.w;
            var sy = prev.h / box.h;

            ink.animate([
                { transform: 'translate(' + prev.x + 'px, ' + prev.y + 'px) scale(' + sx + ', ' + sy + ')' },
                { transform: 'translate(' + box.x + 'px, ' + box.y + 'px) scale(1, 1)' }
            ], motion);
        }

        // Both tab strips ride the same runtime: the schema tabs (.flute-tabs__list)
        // and the settings archetype's section rail (.flute-settings__nav).
        var TAB_LIST_SELECTOR = '.flute-tabs__list, .flute-settings__nav';

        /** @param {Element} group */
        function syncTabInk(group) {
            const list = /** @type {HTMLElement|null} */ (group.querySelector(TAB_LIST_SELECTOR));
            if (!list) {
                return;
            }
            /** @type {FluteTabInk|null} */
            var ink = list.querySelector(':scope > .flute-tabs__ink');
            if (!ink) {
                ink = doc.createElement('span');
                ink.className = 'flute-tabs__ink';
                ink.setAttribute('aria-hidden', 'true');
                list.appendChild(ink);
            }
            // Tells the CSS the thumb paints the active fill; without it the item
            // keeps a static fill of its own so nothing goes invisible.
            list.setAttribute('data-has-ink', '1');

            global.requestAnimationFrame(function () {
                if (!doc.body.contains(list)) {
                    return;
                }
                var active = /** @type {HTMLElement|null} */ (list.querySelector('[data-flute-tab].is-active'));
                var thumb = /** @type {FluteTabInk} */ (ink);
                if (!active) {
                    thumb.style.opacity = '0';
                    thumb._inkBox = null;
                    return;
                }

                moveTabInk(thumb, { x: active.offsetLeft, y: active.offsetTop, w: active.offsetWidth, h: active.offsetHeight });

                if (list.scrollWidth > list.clientWidth) {
                    var right = active.offsetLeft + active.offsetWidth;
                    if (active.offsetLeft < list.scrollLeft + 20) {
                        list.scrollLeft = Math.max(0, active.offsetLeft - 20);
                    } else if (right > list.scrollLeft + list.clientWidth - 20) {
                        list.scrollLeft = right - list.clientWidth + 20;
                    }
                }
            });
        }

        // Hover highlight: a second travelling shape under the thumb, so the
        // pointer drags one highlight along the strip.
        /** @param {Element} list */
        function hoverInk(list) {
            /** @type {FluteTabInk|null} */
            var ghost = list.querySelector(':scope > .flute-tabs__hover');
            if (!ghost) {
                ghost = doc.createElement('span');
                ghost.className = 'flute-tabs__hover';
                ghost.setAttribute('aria-hidden', 'true');
                list.appendChild(ghost);
            }
            return ghost;
        }

        // `instant`: the thumb is taking this tab — a hover plate fading out
        // under the arriving thumb read as two shapes.
        /** @param {Element} list @param {boolean} [instant] */
        function hideHoverInk(list, instant) {
            /** @type {FluteTabInk|null} */
            var ghost = list.querySelector(':scope > .flute-tabs__hover');
            if (!ghost) {
                return;
            }
            if (instant) {
                ghost.style.transition = 'none';
                ghost.style.opacity = '0';
                void ghost.offsetWidth;
                ghost.style.transition = '';
            } else {
                ghost.style.opacity = '0';
            }
            ghost._inkBox = null;
        }

        doc.addEventListener('mouseover', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var tab = /** @type {HTMLElement|null} */ (hit && hit.closest && hit.closest('[data-flute-tab]'));
            if (!tab) {
                return;
            }
            var list = tab.closest(TAB_LIST_SELECTOR);
            var group = tab.closest('[data-flute-tabs]');
            if (!list || !group) {
                return;
            }
            if (tab.classList.contains('is-active')) {
                hideHoverInk(list);
                return;
            }
            moveTabInk(hoverInk(list), { x: tab.offsetLeft, y: tab.offsetTop, w: tab.offsetWidth, h: tab.offsetHeight });
        });

        doc.addEventListener('mouseout', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var list = hit && hit.closest && hit.closest(TAB_LIST_SELECTOR);
            if (!list) {
                return;
            }
            if (e.relatedTarget && list.contains(/** @type {Node} */ (e.relatedTarget))) {
                return;
            }
            hideHoverInk(list);
        });

        // Lazy panel: skeleton with data-flute-tab-src until the answer replaces it; loaded on open or on intent.
        /** @param {Element} tab */
        function loadLazyPanel(tab) {
            var group = tab.closest('[data-flute-tabs]');
            var index = tab.getAttribute('data-flute-tab');
            if (!group || index === null || !global.htmx || !global.CSS || !CSS.escape) {
                return;
            }
            var panel = group.querySelector('[data-flute-tab-panel="' + CSS.escape(index) + '"]');
            const lazy = /** @type {HTMLElement|null} */ (panel && panel.querySelector('[data-flute-tab-src]'));
            if (!lazy || lazy.dataset.fluteTabLoading === '1') {
                return;
            }
            lazy.dataset.fluteTabLoading = '1';
            var request = global.htmx.ajax('GET', lazy.getAttribute('data-flute-tab-src') || '', {
                target: lazy,
                swap: 'outerHTML'
            });
            if (request && typeof request.then === 'function') {
                // A failed answer leaves the skeleton to be asked for again on the next open.
                request.then(null, function () {
                    if (lazy.isConnected) {
                        lazy.dataset.fluteTabLoading = '';
                    }
                });
            }
        }

        /** @type {number|undefined} */
        var preloadTimer;
        /** @param {Event} e */
        function tabOf(e) {
            var hit = /** @type {Element|null} */ (e.target);
            return hit && hit.closest ? hit.closest('[data-flute-tab]') : null;
        }
        doc.addEventListener('pointerover', function (e) {
            const tab = tabOf(e);
            global.clearTimeout(preloadTimer);
            if (tab) {
                preloadTimer = global.setTimeout(function () {
                    loadLazyPanel(tab);
                }, 65);
            }
        }, { passive: true });
        doc.addEventListener('pointerout', function (e) {
            if (tabOf(e)) {
                global.clearTimeout(preloadTimer);
            }
        }, { passive: true });
        doc.addEventListener('focusin', function (e) {
            var tab = tabOf(e);
            if (tab) {
                loadLazyPanel(tab);
            }
        });

        // A shorter pane would pull a scrolled page (and its sticky rail) up under the pointer:
        // the panels keep their height until the page is back at the top.
        /** @param {HTMLElement} pane @param {HTMLElement} panels @param {number} height */
        function holdPanelsHeight(pane, panels, height) {
            panels.style.minHeight = height ? height + 'px' : '';
            if (!height) {
                return;
            }
            pane.addEventListener('scroll', function release() {
                if (pane.scrollTop > 0 && panels.isConnected) {
                    return;
                }
                panels.style.minHeight = '';
                pane.removeEventListener('scroll', release);
            }, { passive: true });
        }

        /** @param {Element} tab @param {boolean} remember */
        function activateFluteTab(tab, remember) {
            var group = tab.closest('[data-flute-tabs]');
            if (!group) {
                return;
            }
            loadLazyPanel(tab);
            var fold = /** @type {HTMLDetailsElement|null} */ (tab.closest('[data-flute-tabs-fold]'));
            if (fold) {
                fold.open = true;
            }
            var index = tab.getAttribute('data-flute-tab');
            group.querySelectorAll('[data-flute-tab]').forEach(function (b) {
                var active = b === tab;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-selected', active ? 'true' : 'false');
                b.setAttribute('tabindex', active ? '0' : '-1');
            });
            var pane = /** @type {HTMLElement|null} */ (group.closest('.flute-shell__main'));
            var scrolled = pane ? pane.scrollTop : 0;
            var before = /** @type {HTMLElement|null} */ (group.querySelector('[data-flute-tab-panel]:not(.is-hidden)'));
            var held = before && before.parentElement ? before.parentElement.offsetHeight : 0;
            /** @type {HTMLElement|null} */
            var panels = null;
            // Only a user switch plays the pane arrival (utils/_animations.scss);
            // restoring the remembered tab on load stays still.
            group.querySelectorAll('[data-flute-tab-panel]').forEach(function (p) {
                var shown = p.getAttribute('data-flute-tab-panel') === index;
                p.classList.toggle('is-hidden', !shown);
                p.classList.toggle('is-entering', shown && remember !== false);
                if (shown) {
                    panels = p.parentElement;
                }
            });
            if (pane && panels) {
                holdPanelsHeight(pane, panels, scrolled > 0 ? held : 0);
            }
            var list = group.querySelector(TAB_LIST_SELECTOR);
            if (list) {
                // The thumb takes over this tab, so the hover ghost steps aside.
                hideHoverInk(list, true);
            }
            syncTabInk(group);
            syncSettingsPicker(group, tab);
            if (remember !== false) {
                rememberFluteTab(group, index);
                // The open tab is part of the address: a reload or a shared link opens it again (activateTabFromHash).
                if (global.history && global.history.replaceState) {
                    global.history.replaceState(global.history.state, '', '#tab-' + index);
                }
            }
        }

        // On a narrow page column the settings rail folds behind a picker
        // button (_settings.scss): it names the open section, a pick closes it.
        /** @param {Element} group @param {boolean} on */
        function openSettingsPicker(group, on) {
            var picker = group.querySelector('[data-flute-settings-picker]');
            if (!picker) {
                return;
            }
            group.classList.toggle('is-picking', on);
            picker.setAttribute('aria-expanded', on ? 'true' : 'false');
            if (on) {
                syncTabInk(group);
                var active = /** @type {HTMLElement|null} */ (group.querySelector('[data-flute-tab].is-active'));
                if (active) {
                    active.focus({ preventScroll: true });
                }
            }
        }

        /** @param {Element} group @param {Element} tab */
        function syncSettingsPicker(group, tab) {
            var picker = group.querySelector('[data-flute-settings-picker]');
            if (!picker) {
                return;
            }
            var label = picker.querySelector('[data-flute-settings-picker-label]');
            var name = tab.querySelector('.flute-settings__navlabel, .flute-tabs__tab-label');
            if (label && name) {
                label.textContent = name.textContent;
            }
            var glyph = tab.querySelector('svg');
            var old = picker.querySelector('svg:not(.flute-settings__picker-chev, .flute-tabs__picker-chev)');
            if (glyph) {
                var copy = glyph.cloneNode(true);
                if (old) {
                    old.replaceWith(copy);
                } else {
                    picker.prepend(copy);
                }
            } else if (old) {
                old.remove();
            }
            openSettingsPicker(group, false);
        }

        doc.addEventListener('click', function (e) {
            var t = /** @type {Element|null} */ (e.target);
            var picker = t && t.closest && t.closest('[data-flute-settings-picker]');
            if (picker) {
                var own = /** @type {Element} */ (picker.closest('[data-flute-tabs]'));
                openSettingsPicker(own, !own.classList.contains('is-picking'));
                return;
            }
            doc.querySelectorAll('[data-flute-tabs].is-picking').forEach(function (g) {
                if (!(t && t.closest && t.closest('.flute-settings__side, .flute-tabs__rail') && g.contains(t))) {
                    openSettingsPicker(g, false);
                }
            });
            var tab = t && t.closest && t.closest('[data-flute-tab]');
            if (tab) {
                activateFluteTab(tab, true);
            }
        });

        // The rail's filter: tabs that do not match step out, a caption with nothing under it follows them,
        // and the folded sections open for as long as something is typed.
        /** @param {HTMLInputElement} input */
        function filterTabs(input) {
            var group = input.closest('[data-flute-tabs]');
            var list = group && group.querySelector('.flute-tabs__list');
            if (!group || !list) {
                return;
            }
            var query = input.value.trim().toLowerCase();
            var shown = 0;
            /** @type {HTMLElement|null} */
            var caption = null;
            var under = 0;
            function closeCaption() {
                if (caption) {
                    caption.hidden = under === 0;
                }
            }
            Array.prototype.forEach.call(list.querySelectorAll('.flute-tabs__group, [data-flute-tab]'), function (/** @type {HTMLElement} */ el) {
                if (el.classList.contains('flute-tabs__group')) {
                    closeCaption();
                    caption = el;
                    under = 0;
                    return;
                }
                var match = query === '' || (el.textContent || '').toLowerCase().indexOf(query) !== -1;
                el.hidden = !match;
                if (match) {
                    shown++;
                    if (!el.closest('[data-flute-tabs-fold]')) {
                        under++;
                    }
                }
            });
            closeCaption();
            var fold = /** @type {HTMLDetailsElement|null} */ (list.querySelector('[data-flute-tabs-fold]'));
            if (fold) {
                if (query !== '' && !fold.hasAttribute('data-was-open')) {
                    fold.setAttribute('data-was-open', fold.open ? '1' : '0');
                }
                fold.hidden = query !== '' && !fold.querySelector('[data-flute-tab]:not([hidden])');
                if (query !== '') {
                    fold.open = true;
                } else if (fold.hasAttribute('data-was-open')) {
                    fold.open = fold.getAttribute('data-was-open') === '1' || !!fold.querySelector('.is-active');
                    fold.removeAttribute('data-was-open');
                }
            }
            var none = /** @type {HTMLElement|null} */ (list.querySelector('[data-flute-tabs-none]'));
            if (none) {
                none.hidden = shown > 0;
            }
            syncTabInk(group);
        }

        doc.addEventListener('input', function (e) {
            var input = /** @type {Element|null} */ (e.target);
            if (input instanceof HTMLInputElement && input.hasAttribute('data-flute-tabs-search')) {
                filterTabs(input);
            }
        });

        // Enter in the filter opens the first section left.
        doc.addEventListener('keydown', function (e) {
            var input = /** @type {Element|null} */ (e.target);
            if (e.key !== 'Enter' || !(input instanceof HTMLInputElement) || !input.hasAttribute('data-flute-tabs-search')) {
                return;
            }
            var group = input.closest('[data-flute-tabs]');
            var first = group && group.querySelector('.flute-tabs__list [data-flute-tab]:not([hidden])');
            if (first && input.value.trim() !== '') {
                e.preventDefault();
                input.value = '';
                filterTabs(input);
                activateFluteTab(first, true);
            }
        });

        // `toggle` does not bubble; the thumb follows the rows the fold moved.
        doc.addEventListener('toggle', function (e) {
            var fold = /** @type {Element|null} */ (e.target);
            var group = fold && fold.matches && fold.matches('[data-flute-tabs-fold]') ? fold.closest('[data-flute-tabs]') : null;
            if (group) {
                syncTabInk(group);
            }
        }, true);

        doc.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') {
                return;
            }
            doc.querySelectorAll('[data-flute-tabs].is-picking').forEach(function (g) {
                openSettingsPicker(g, false);
                var p = /** @type {HTMLElement|null} */ (g.querySelector('[data-flute-settings-picker]'));
                if (p) {
                    p.focus();
                }
            });
        });

        doc.addEventListener('keydown', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var tab = /** @type {HTMLElement|null} */ (hit && hit.closest && hit.closest('[data-flute-tab]'));
            if (!tab) {
                return;
            }
            var group = tab.closest('[data-flute-tabs]');
            if (!group) {
                return;
            }
            var vertical = group.classList.contains('flute-tabs--side');
            var forward = vertical ? 'ArrowDown' : 'ArrowRight';
            var backward = vertical ? 'ArrowUp' : 'ArrowLeft';
            if (e.key !== forward && e.key !== backward && e.key !== 'Home' && e.key !== 'End') {
                return;
            }

            /** @type {HTMLElement[]} */
            var tabs = Array.prototype.slice.call(group.querySelectorAll('[data-flute-tab]'));
            var at = tabs.indexOf(tab);
            if (at === -1) {
                return;
            }
            var next = at;
            if (e.key === 'Home') {
                next = 0;
            } else if (e.key === 'End') {
                next = tabs.length - 1;
            } else if (e.key === forward) {
                next = (at + 1) % tabs.length;
            } else {
                next = (at - 1 + tabs.length) % tabs.length;
            }

            e.preventDefault();
            tabs[next].focus();
            activateFluteTab(tabs[next], true);
        });

        function initFluteTabs() {
            /** @type {NodeListOf<HTMLElement>} */ (doc.querySelectorAll('[data-flute-tabs]')).forEach(function (group) {
                if (group.dataset.fluteTabsReady === '1') {
                    syncTabInk(group);
                    return;
                }
                group.dataset.fluteTabsReady = '1';

                group.querySelectorAll('[data-flute-tab]').forEach(function (b) {
                    b.setAttribute('tabindex', b.classList.contains('is-active') ? '0' : '-1');
                });

                var key = tabMemoryKey(group);
                var stored = key ? tabMemory()[key] : null;
                var target = stored === null || stored === undefined
                    ? null
                    : group.querySelector('[data-flute-tab="' + (global.CSS && CSS.escape ? CSS.escape(stored) : stored) + '"]');

                if (target && !target.classList.contains('is-active') && !global.location.hash) {
                    activateFluteTab(target, false);
                    return;
                }
                var active = group.querySelector('[data-flute-tab].is-active');
                if (active) {
                    loadLazyPanel(active);
                    // The page may have opened this tab itself before the first paint; the picker still names the first one.
                    syncSettingsPicker(group, active);
                }
                syncTabInk(group);
            });
        }

        initFluteTabs();
        // Before the swapped screen is painted, or the first tab shows for a frame ahead of the remembered one.
        doc.body.addEventListener('htmx:afterSwap', function (e) {
            var info = /** @type {CustomEvent} */ (e).detail.pathInfo;
            swappedPath = String(info && (info.responsePath || info.finalRequestPath) || '').split(/[?#]/)[0];
            initFluteTabs();
            swappedPath = '';
        });
        doc.body.addEventListener('htmx:afterSettle', function () {
            initFluteTabs();
            // A shell navigation to /page#<tab> may push its URL before the swap
            // lands (the hashchange replay then finds no tabs yet) — apply it here.
            ns.activateTabFromHash();
        });

        // A reloaded group is new markup: it opens on the tab the admin was on.
        doc.body.addEventListener('flute:admin.component.reloaded', function () {
            initFluteTabs();
            ns.activateTabFromHash();
        });
        // An action result opens the tab its record lives on: { id: the group's component id, tab: the tab's index }.
        doc.body.addEventListener('flute:tabs.open', function (e) {
            var detail = /** @type {CustomEvent} */ (e).detail || {};
            if (!global.CSS || !CSS.escape) {
                return;
            }
            var tab = /** @type {HTMLElement|null} */ (doc.querySelector(
                '[data-flute-component="' + CSS.escape(String(detail.id)) + '"] [data-flute-tab="' + CSS.escape(String(detail.tab)) + '"]'
            ));
            if (tab && !tab.classList.contains('is-active')) {
                tab.click();
            }
        });

        /** @type {number|undefined} */
        var tabInkResize;
        global.addEventListener('resize', function () {
            global.clearTimeout(tabInkResize);
            tabInkResize = global.setTimeout(function () {
                doc.querySelectorAll('[data-flute-tabs]').forEach(syncTabInk);
            }, 60);
        }, { passive: true });

        ns.activateTabFromHash();
        global.addEventListener('hashchange', ns.activateTabFromHash);
    }

    ns.initTabs = initTabs;
})(window);
