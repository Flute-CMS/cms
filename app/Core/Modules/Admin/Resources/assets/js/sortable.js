// @ts-check

if (typeof window.Sortable === 'undefined') {
    throw new Error('Sortable.js is required but not loaded.');
}

/**
 * @typedef {{
 *   from: HTMLElement, to: HTMLElement, item: HTMLElement,
 *   oldIndex?: number, newIndex?: number, related?: HTMLElement, willInsertAfter?: boolean,
 * }} AdminSortableEvent
 * @typedef {{ id: string|undefined, children: AdminSortableNode[] }} AdminSortableNode
 */

(function () {
    if (!window.__fluteSortableParam) {
        window.__fluteSortableParam = true;
        document.addEventListener('htmx:configRequest', (event) => {
            const detail = /** @type {AdminHtmxDetail & { triggeringEvent?: CustomEvent<{ sortable: string }>, parameters: Record<string, unknown> }} */ (/** @type {CustomEvent} */ (event).detail || {});
            const trigger = detail.triggeringEvent;
            const name = detail.elt && detail.elt.getAttribute && detail.elt.getAttribute('data-sortable-param');
            if (name && trigger && trigger.type === 'sortEnd' && trigger.detail) {
                detail.parameters[name] = trigger.detail.sortable;
            }
        });
    }

    /** @type {WeakMap<Element, { destroy(): void }>} */
    const instances = new WeakMap();
    /** @type {WeakMap<Element, number>} */
    const debounceTimers = new WeakMap();

    /** @param {HTMLElement} container */
    function getContainerKey(container) {
        return container?.dataset?.containerKey ||
            (location.pathname + '#' + Array.from(document.querySelectorAll('.sortable-container')).indexOf(container));
    }

    /**
     * @param {Element} el
     * @returns {number}
     */
    function getMaxChildDepth(el) {
        const li = (el.matches && el.matches('li.sortable-list-item'))
            ? el
            : el.closest('li.sortable-list-item');
        if (!li) return 0;
        const nested = li.querySelector(':scope > ol[data-sortable]');
        if (!nested) return 0;
        const children = nested.querySelectorAll(':scope > li');
        if (!children.length) return 0;
        let max = 0;
        children.forEach(child => {
            const d = 1 + getMaxChildDepth(child);
            if (d > max) max = d;
        });
        return max;
    }

    /** @param {HTMLElement} listEl */
    function getListDepth(listEl) {
        const container = listEl.closest('.sortable-container');
        if (!container) return 0;
        let depth = 0;
        let node = listEl.parentElement;
        while (node && node !== container) {
            if (node.matches && node.matches('li.sortable-list-item')) depth++;
            node = node.parentElement;
        }
        return depth;
    }

    /**
     * Runs from group.put, before the element enters the list, so a refusal never causes ghost-snap jitter.
     * @param {{ el: HTMLElement }} toSortable
     * @param {HTMLElement} draggedEl
     */
    function canDropIntoList(toSortable, draggedEl) {
        const container = /** @type {HTMLElement|null} */ (toSortable.el.closest('.sortable-container'));
        if (!container) return true;
        const maxLevels = parseInt(container.dataset.maxLevels || '', 10) || 2;
        const listDepth  = getListDepth(toSortable.el);
        const dropDepth  = listDepth + 1;            // the item would sit here
        const childDepth = getMaxChildDepth(draggedEl); // it brings these extra levels
        return (dropDepth + childDepth) <= maxLevels;
    }

    function clearInsertionIndicators() {
        document.querySelectorAll('.insert-before, .insert-after').forEach(el => {
            el.classList.remove('insert-before', 'insert-after');
        });
    }

    /**
     * @param {Element} list
     * @returns {AdminSortableNode[]}
     */
    function serializeList(list) {
        /** @type {AdminSortableNode[]} */
        const items = [];
        /** @type {NodeListOf<HTMLElement>} */ (list.querySelectorAll(':scope > li')).forEach(li => {
            /** @type {AdminSortableNode} */
            const item = { id: li.dataset.id, children: [] };
            const nested = li.querySelector(':scope > ol');
            if (nested) item.children = serializeList(nested);
            items.push(item);
        });
        return items;
    }

    /**
     * @param {HTMLElement} container
     * @param {Record<string, string>} [extra]
     */
    function triggerSortEnd(container, extra) {
        const rootList = container.querySelector(':scope > ol');
        if (!rootList) return;
        htmx?.trigger(container, 'sortEnd', Object.assign({
            sortable: JSON.stringify(serializeList(rootList)),
        }, extra || {}));
    }

    /**
     * Cross-container drop (header ↔ footer): confirmed first, reverted on refusal, and one request saves both trees.
     * @param {AdminSortableEvent} evt
     * @param {HTMLElement} from
     * @param {HTMLElement} to
     */
    function handleCrossContainer(evt, from, to) {
        const restore = () => {
            const ref = evt.from.children[/** @type {number} */ (evt.oldIndex)] || null;
            evt.from.insertBefore(evt.item, ref);
        };
        const message = to.dataset.crossZoneConfirm || '';
        const tables = /** @type {{ confirm?: FluteAdminTablesNs['fluteConfirm'] }|undefined} */ (window.FluteAdminTables);
        const ask = (tables && tables.confirm)
            ? tables.confirm
            : (/** @type {string} */ m) => Promise.resolve(!m || window.confirm(m));

        ask(message).then(accepted => {
            if (!accepted) {
                restore();
                return;
            }
            const sourceList = from.querySelector(':scope > ol');
            triggerSortEnd(to, {
                sourceZone: from.dataset.zone || '',
                sourceTree: sourceList ? JSON.stringify(serializeList(sourceList)) : '[]',
            });
        });
    }

    /** @param {HTMLElement} li */
    function scheduleUpdate(li) {
        const container = /** @type {HTMLElement|null} */ (li.closest('.sortable-container'));
        if (!container) return;
        const existing = debounceTimers.get(container);
        if (existing) clearTimeout(existing);
        const key = getContainerKey(container);
        const t = window.setTimeout(() => {
            if (li.dataset.id) {
                sessionStorage.setItem('sortable:lastChanged:' + key, li.dataset.id);
            }
            triggerSortEnd(container);
            debounceTimers.delete(container);
        }, 400);
        debounceTimers.set(container, t);
    }

    /** @param {HTMLElement} el */
    function makeSortableOptions(el) {
        // A flat list whose whole row is the grip: neighbours give way as soon as the pointer reaches them.
        const row = el.hasAttribute('data-sortable-row');
        return {
            // Use group.put for depth validation — avoids ghost-snap jitter caused
            // by onMove returning false after the ghost already rendered.
            group: {
                name: el.dataset.sortableGroup || 'nested',
                put: (/** @type {{ el: HTMLElement }} */ to, /** @type {unknown} */ _from, /** @type {HTMLElement} */ draggedEl) => canDropIntoList(to, draggedEl),
            },
            animation: 150,
            easing: 'cubic-bezier(.2, .8, .3, 1)',
            swapThreshold: row ? 1 : 0.5,
            invertSwap: !row,
            // A touch on a row is a scroll or a tap until it is held.
            delay: row ? 180 : 0,
            delayOnTouchOnly: true,
            invertedSwapThreshold: 0.5,
            emptyInsertThreshold: 6,
            direction: 'vertical',
            handle: row ? undefined : el.dataset.sortableHandle || '.reorder-handle',
            filter: row ? '.non-draggable' : [
                'a', 'button', 'input', 'textarea', 'select',
                '[contenteditable]', '.non-draggable', '.toggle-children',
                '.js-collapse-all', '.js-expand-all', '.js-move-up', '.js-move-down',
            ].join(','),
            // Filtered targets (inputs, buttons) keep their native mousedown:
            // preventing it stopped a click from ever focusing an inline input
            // inside a row, so rows could not be renamed. Drags still start
            // only from the handle.
            preventOnFilter: false,
            ghostClass: 'sortable-ghost',
            chosenClass: 'sortable-chosen',
            dragClass: 'sortable-drag',
            fallbackTolerance: 3,
            scroll: true,
            scrollSensitivity: 80,
            scrollSpeed: 10,
            /** @param {AdminSortableEvent} evt */
            onStart(evt) {
                // Drop targets (empty child lists) only announce themselves while
                // something is actually being dragged.
                evt.from?.closest('[data-drag-scope]')?.classList.add('is-dragging');
            },
            /** @param {AdminSortableEvent} evt */
            onMove(evt) {
                // Only visual indicator — no depth blocking here (handled by group.put).
                clearInsertionIndicators();
                const related = evt.related?.closest('li.sortable-list-item');
                if (related) {
                    related.classList.add(evt.willInsertAfter ? 'insert-after' : 'insert-before');
                }
            },
            /** @param {AdminSortableEvent} evt */
            onEnd(evt) {
                clearInsertionIndicators();
                document.querySelectorAll('[data-drag-scope].is-dragging')
                    .forEach(t => t.classList.remove('is-dragging'));
                const container = /** @type {HTMLElement|null} */ ((evt.from || el).closest('.sortable-container'));
                if (!container) return;
                if (evt.oldIndex === evt.newIndex && evt.from === evt.to) return;
                const target = /** @type {HTMLElement|null|undefined} */ (evt.to?.closest('.sortable-container'));
                if (target && target !== container) {
                    handleCrossContainer(evt, container, target);
                    return;
                }
                const li = /** @type {HTMLElement|null|undefined} */ (evt.item?.closest('li.sortable-list-item'));
                const key = getContainerKey(container);
                if (li?.dataset.id) {
                    sessionStorage.setItem('sortable:lastChanged:' + key, li.dataset.id);
                }
                triggerSortEnd(container);
            },
        };
    }

    /** @param {unknown} [scope] */
    function initializeSortables(scope) {
        const root = (scope instanceof Element) ? scope : document;
        const lib = /** @type {{ create(el: HTMLElement, options: Record<string, unknown>): { destroy(): void } }} */ (window.Sortable);
        /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[data-sortable]')).forEach(el => {
            if (instances.has(el) || !el.isConnected) return;
            instances.set(el, lib.create(el, makeSortableOptions(el)));
        });
        restoreCollapsedState(root);
    }

    /** @param {Element|Document|null|undefined} scope */
    function destroySortablesIn(scope) {
        if (!scope) return;
        /** @type {Element[]} */
        const els = [];
        if (scope instanceof Element && scope.matches('[data-sortable]')) els.push(scope);
        if (scope.querySelectorAll) {
            els.push(...scope.querySelectorAll('[data-sortable]'));
        }
        els.forEach(el => {
            const inst = instances.get(el);
            if (inst) {
                try { inst.destroy(); } catch (_) {}
                instances.delete(el);
            }
        });
    }

    /** @param {Element|null|undefined} target */
    function highlightLastChanged(target) {
        const container = /** @type {HTMLElement|null|undefined} */ (target?.closest?.('.sortable-container')
            ?? target?.querySelector?.('.sortable-container'));
        if (!container) return;
        const key = getContainerKey(container);
        const id  = sessionStorage.getItem('sortable:lastChanged:' + key);
        if (!id) return;
        sessionStorage.removeItem('sortable:lastChanged:' + key);
        const li = container.querySelector('li.sortable-list-item[data-id="' + id + '"]');
        if (!li) return;
        li.classList.add('just-changed');
        li.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        setTimeout(() => li.classList.remove('just-changed'), 1200);
    }

    /**
     * @param {HTMLElement} container
     * @returns {Set<string|undefined>}
     */
    function getCollapsedSet(container) {
        const key = getContainerKey(container);
        try {
            const raw = localStorage.getItem('sortable:collapsed:' + key);
            return raw ? new Set(JSON.parse(raw)) : new Set();
        } catch (_) { return new Set(); }
    }

    /**
     * @param {HTMLElement} container
     * @param {Set<string|undefined>} set
     */
    function saveCollapsedSet(container, set) {
        const key = getContainerKey(container);
        try {
            localStorage.setItem('sortable:collapsed:' + key, JSON.stringify([...set]));
        } catch (_) {}
    }

    /**
     * @param {HTMLElement} container
     * @param {string|undefined} id
     * @param {boolean} collapsed
     */
    function updateCollapsedState(container, id, collapsed) {
        const set = getCollapsedSet(container);
        collapsed ? set.add(id) : set.delete(id);
        saveCollapsedSet(container, set);
    }

    /** @param {Element|Document} scope */
    function restoreCollapsedState(scope) {
        /** @type {HTMLElement[]} */
        const containers = [];
        if (scope instanceof HTMLElement && scope.classList.contains('sortable-container')) {
            containers.push(scope);
        } else if (scope.querySelectorAll) {
            containers.push(.../** @type {NodeListOf<HTMLElement>} */ (scope.querySelectorAll('.sortable-container')));
        }
        containers.forEach(container => {
            const set = getCollapsedSet(container);
            if (!set.size) return;
            /** @type {NodeListOf<HTMLElement>} */ (container.querySelectorAll('li.sortable-list-item')).forEach(li => {
                if (!set.has(li.dataset.id)) return;
                li.classList.add('collapsed');
                li.querySelector('.toggle-children')?.setAttribute('aria-expanded', 'false');
            });
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initializeSortables();

        /** @param {Event} evt */
        const detailOf = evt => /** @type {CustomEvent<AdminHtmxDetail>} */ (evt).detail;
        document.body.addEventListener('htmx:beforeSwap', evt => destroySortablesIn(detailOf(evt) && detailOf(evt).target ? detailOf(evt).target : /** @type {Element|null} */ (evt.target)));
        document.body.addEventListener('htmx:beforeCleanupElement', evt => destroySortablesIn(/** @type {Element|null} */ (evt.target)));
        document.body.addEventListener('htmx:afterSettle', evt => {
            initializeSortables(detailOf(evt).target);
            highlightLastChanged(detailOf(evt).target);
        });
        // A component an action reloads is swapped without htmx.
        document.body.addEventListener('flute:admin.component.reloaded', () => initializeSortables());

        document.body.addEventListener('click', e => {
            if (!(e.target instanceof Element)) return;
            const toggleBtn = e.target.closest('.toggle-children');
            if (toggleBtn) {
                const li = /** @type {HTMLElement|null} */ (toggleBtn.closest('li.sortable-list-item'));
                if (!li) return;
                const collapsed = li.classList.toggle('collapsed');
                toggleBtn.setAttribute('aria-expanded', String(!collapsed));
                const container = /** @type {HTMLElement|null} */ (li.closest('.sortable-container'));
                if (container) updateCollapsedState(container, li.dataset.id, collapsed);
                e.preventDefault();
                return;
            }

            const collapseAll = e.target.closest('.js-collapse-all');
            if (collapseAll) {
                const container = /** @type {HTMLElement|null} */ (collapseAll.closest('.sortable-container'));
                if (!container) return;
                /** @type {(string|undefined)[]} */
                const ids = [];
                /** @type {NodeListOf<HTMLElement>} */ (container.querySelectorAll('li.sortable-list-item')).forEach(li => {
                    if (!li.querySelector(':scope > ol > li')) return;
                    li.classList.add('collapsed');
                    li.querySelector('.toggle-children')?.setAttribute('aria-expanded', 'false');
                    ids.push(li.dataset.id);
                });
                saveCollapsedSet(container, new Set(ids));
                e.preventDefault();
                return;
            }

            const expandAll = e.target.closest('.js-expand-all');
            if (expandAll) {
                const container = /** @type {HTMLElement|null} */ (expandAll.closest('.sortable-container'));
                if (!container) return;
                container.querySelectorAll('li.sortable-list-item.collapsed').forEach(li => {
                    li.classList.remove('collapsed');
                    li.querySelector('.toggle-children')?.setAttribute('aria-expanded', 'true');
                });
                saveCollapsedSet(container, new Set());
                e.preventDefault();
                return;
            }

            const moveUp = e.target.closest('.js-move-up');
            if (moveUp) {
                const li = /** @type {HTMLElement|null} */ (moveUp.closest('li.sortable-list-item'));
                if (!li) return;
                const prev = li.previousElementSibling;
                if (prev) li.parentElement?.insertBefore(li, prev);
                scheduleUpdate(li);
                e.preventDefault();
                return;
            }

            const moveDown = e.target.closest('.js-move-down');
            if (moveDown) {
                const li = /** @type {HTMLElement|null} */ (moveDown.closest('li.sortable-list-item'));
                if (!li) return;
                const next = li.nextElementSibling;
                if (next) li.parentElement?.insertBefore(next, li);
                scheduleUpdate(li);
                e.preventDefault();
            }
        });
    });

    window.initializeSortables = initializeSortables;
    window.destroySortablesIn   = destroySortablesIn;
})();
