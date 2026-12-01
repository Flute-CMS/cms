// @ts-check
/**
 * Keys of the Structure tree, on the focused row: ↑/↓/Home/End move (the canvas outlines that block),
 * ← collapses or goes to the parent, → expands or goes to the first child, Enter/Space select,
 * H hides/shows, Delete/Backspace remove, ⌘D duplicates. Block keys act on the focused row, never on
 * a selection made elsewhere, so what the person sees is what changes.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.structureKeys) return;

    /**
     * @param {HTMLElement} root
     * @param {{ items(scope: Element | null, shown?: boolean): HTMLElement[], nameOf(el: Element): string, split(name: string): { doc: StudioDocKey, id: string }, toggle(name: string, open?: boolean): void, focusItem(el: HTMLElement): void }} tree
     */
    function bind(root, tree) {
        /** @param {HTMLElement} el */
        function go(el) {
            tree.focusItem(el);
            S.store.set({ hover: tree.split(tree.nameOf(el)) });
        }

        root.addEventListener('keydown', function (event) {
            var target = /** @type {HTMLElement} */ (event.target);
            var all = tree.items(target.closest('[role="tree"]'), true);
            var at = all.indexOf(target);
            var next = { ArrowUp: at - 1, ArrowDown: at + 1, Home: 0, End: all.length - 1 }[event.key];
            var open = target.getAttribute('aria-expanded');
            var name = tree.nameOf(target);
            var block = name ? tree.split(name) : null;
            var parent = target.parentElement && /** @type {HTMLElement | null} */ (target.parentElement.closest('[role="treeitem"]'));
            var mod = event.metaKey || event.ctrlKey;
            var key = event.code === 'KeyD' ? 'd' : event.code === 'KeyH' ? 'h' : event.key;

            if (at === -1 || !block || event.altKey || (mod && key !== 'd')) return;
            if (mod) S.app.act(block.doc, block.id, 'duplicate');
            else if (next !== undefined) {
                if (all[next]) go(all[next]);
            } else if (event.key === 'ArrowLeft') {
                if (open === 'true') tree.toggle(name, false);
                else if (parent) go(parent);
            } else if (event.key === 'ArrowRight') {
                if (open === 'false') tree.toggle(name, true);
                else if (open === 'true' && all[at + 1]) go(all[at + 1]);
            } else if (event.key === 'Enter' || event.key === ' ') {
                S.app.select(block.doc, block.id, true);
            } else if (key === 'h' || key === 'H') {
                S.app.act(block.doc, block.id, 'toggle');
            } else if (event.key === 'Delete' || event.key === 'Backspace') {
                S.app.act(block.doc, block.id, 'remove');
            } else return;
            event.preventDefault();
        });
        root.addEventListener('focusout', function (event) {
            var to = /** @type {FocusEvent} */ (event).relatedTarget;

            if (!(to instanceof Element && root.contains(to))) S.store.set({ hover: null });
        });
    }

    S.structureKeys = { bind: bind };
})(window);
