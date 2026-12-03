// @ts-check
/**
 * Where a canvas drag lands, as ONE op (`beside` or `move`), and the columns cap: a row takes at most
 * `max` columns, and a drop or a duplicate that would make one more says so instead of failing quietly.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.drop) return;

    /** @param {StudioDocKey} key @param {any} row a `layout.row` @param {string} moving a block that leaves a column of this row anyway */
    function full(key, row, moving) {
        var max = (S.boot.types['layout.row'] || {}).max;
        var columns = (row.children || []).filter(function (/** @type {string} */ id) {
            var column = S.store.block(key, id);
            var kids = (column && column.children) || [];

            // The dragged block alone in its column: that column goes as the new one comes.
            return !(kids.length === 1 && kids[0] === moving);
        });

        if (!max || columns.length < max) return false;
        S.wire.toast(S.t('canvas.columns_full', { max: max }), 'warning');

        return true;
    }

    /** The row a column or a column's block sits in, else null. @param {StudioDocKey} key @param {any} block */
    function rowOf(key, block) {
        var column = block && block.type === 'layout.stack' ? block : block && block.parent ? S.store.block(key, block.parent) : null;
        var row = column && column.type === 'layout.stack' && column.parent ? S.store.block(key, column.parent) : null;

        return row && row.type === 'layout.row' ? row : null;
    }

    /**
     * A canvas drag ended on a block's edge: left / right puts the two in columns, top / bottom is a move
     * next to it (also into or out of a column). A drop where the block already sits does nothing.
     * @param {StudioDocKey} key @param {string} id @param {string} target @param {string} side
     */
    function dropped(key, id, target, side) {
        var record = S.store.doc(key);
        var to = S.store.block(key, target);
        // The block lands selected; a row or column picked before may be gone with the drop.
        var placed = function (/** @type {Promise<any>} */ done) { done.then(function (result) { if (result && result.ok) S.app.select(key, id, false); }); };

        if (!record || !to || !S.store.block(key, id) || id === target) return;
        if (side === 'left' || side === 'right') {
            var row = rowOf(key, to);

            if (row && full(key, row, id)) return;
            return void placed(S.ops.apply(key, 'beside', { section: id, target: target, side: side }));
        }

        if (to.type === 'layout.stack') {
            var held = (to.children || []).filter(function (/** @type {string} */ child) { return child !== id; });

            return void placed(S.ops.apply(key, 'move', { section: id, parent: target, index: side === 'top' ? 0 : held.length }));
        }

        var around = record.blocks.filter(function (/** @type {any} */ row) { return (row.parent || '') === (to.parent || ''); });
        var at = around.indexOf(to);
        var near = around[side === 'top' ? at - 1 : at + 1];

        if (near && near.id === id) return;
        // `after` is read on the server without the moved block; the first slot has no block to name.
        var rest = around.filter(function (/** @type {any} */ row) { return row.id !== id; });
        var before = side === 'top' ? rest[rest.indexOf(to) - 1] : to;

        placed(S.ops.apply(key, 'move', before ? { section: id, after: before.id } : { section: id, parent: to.parent || '', index: 0 }));
    }

    /** False (and says why) when duplicating this block would make a row's columns one too many. @param {StudioDocKey} key @param {any} block */
    function canDuplicate(key, block) {
        var row = block && block.type === 'layout.stack' && block.parent ? S.store.block(key, block.parent) : null;

        return !(row && row.type === 'layout.row' && full(key, row, ''));
    }

    S.drop = { dropped: dropped, canDuplicate: canDuplicate };
})(window);
