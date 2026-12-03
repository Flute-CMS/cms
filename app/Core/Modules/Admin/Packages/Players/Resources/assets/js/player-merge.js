// @ts-check
/**
 * Merge desk preview: picking a player fills the other-profile tile from the option markup, so no extra request is made.
 */
(function (global) {
    'use strict';

    if (global.__flutePlayerMerge) return;
    global.__flutePlayerMerge = true;

    var doc = global.document;
    var FORM = 'player-merge-form';

    /**
     * @typedef {{ value: unknown, html?: string, itemHtml?: string }} MergeOption
     * @typedef {{ id: string, name: string, avatar: string, facts: string }} MergeFacts
     */

    /** Rich option markup for the current value, whatever runtime drew it. @param {HTMLSelectElement} select @returns {string} */
    function optionHtml(select) {
        var manager = /** @type {(NonNullable<Window['Select']> & { getInstance?: (select: HTMLSelectElement) => { options?: MergeOption[] } | null }) | undefined} */ (global.Select);
        var instance = manager && manager.getInstance ? manager.getInstance(select) : null;

        if (instance && Array.isArray(instance.options)) {
            var meta = instance.options.filter(function (/** @type {MergeOption} */ option) {
                return String(option.value) === String(select.value);
            })[0];
            if (meta) {
                return meta.html || meta.itemHtml || '';
            }
        }

        // No enhanced select (or a server-preloaded value): the native option
        // carries the same payload in data-data.
        var native = select.selectedOptions && select.selectedOptions[0];
        var raw = native && native.getAttribute('data-data');
        if (!raw) {
            return '';
        }
        try {
            var data = JSON.parse(raw);
            return data.optionHtml || data.itemHtml || '';
        } catch (err) {
            return '';
        }
    }

    /** @param {string} html @returns {MergeFacts|null} */
    function readFacts(html) {
        if (!html) {
            return null;
        }

        var holder = doc.createElement('template');
        holder.innerHTML = html;
        var node = holder.content.querySelector('[data-player-id]');
        if (!node) {
            return null;
        }

        var desc = holder.content.querySelector('.ts-opt__desc');

        return {
            id: node.getAttribute('data-player-id') || '',
            name: node.getAttribute('data-player-name') || '',
            avatar: node.getAttribute('data-player-avatar') || '',
            facts: desc ? (desc.textContent || '').trim() : '',
        };
    }

    /** @param {HTMLElement} scheme @param {MergeFacts|null} data */
    function fill(scheme, data) {
        var tile = scheme.querySelector('[data-merge-loser]');
        const avatar = scheme.querySelector('[data-merge-loser-avatar]');
        var name = scheme.querySelector('[data-merge-loser-name]');
        var note = scheme.querySelector('[data-merge-loser-note]');
        if (!tile || !avatar || !name || !note) {
            return;
        }

        if (!data) {
            tile.classList.remove('is-picked');
            avatar.innerHTML = scheme.dataset.defaultAvatar || '';
            name.textContent = scheme.dataset.defaultName || '';
            note.textContent = scheme.dataset.defaultNote || '';
            return;
        }

        tile.classList.add('is-picked');
        name.textContent = data.name || '#' + data.id;
        note.textContent = data.facts || scheme.dataset.defaultNote || '';

        if (!data.avatar) {
            avatar.innerHTML = scheme.dataset.defaultAvatar || '';
            return;
        }

        var img = doc.createElement('img');
        img.src = data.avatar;
        img.alt = '';
        img.loading = 'lazy';
        img.addEventListener('error', function () {
            avatar.innerHTML = scheme.dataset.defaultAvatar || '';
        });
        avatar.innerHTML = '';
        avatar.appendChild(img);
    }

    /** @param {HTMLElement} scheme */
    function remember(scheme) {
        if (scheme.dataset.defaultName !== undefined) {
            return;
        }
        var avatar = scheme.querySelector('[data-merge-loser-avatar]');
        var name = scheme.querySelector('[data-merge-loser-name]');
        var note = scheme.querySelector('[data-merge-loser-note]');
        scheme.dataset.defaultAvatar = avatar ? avatar.innerHTML : '';
        scheme.dataset.defaultName = name ? (name.textContent || '').trim() : '';
        scheme.dataset.defaultNote = note ? (note.textContent || '').trim() : '';
    }

    // One delegated listener: the shell swaps page bodies in place, so binding
    // per element would need re-binding after every navigation.
    doc.addEventListener('change', function (e) {
        var select = e.target;
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        var form = select.closest('[data-flute-form="' + FORM + '"]');
        if (!form) {
            return;
        }

        var card = form.closest('.flute-ui-card') || doc;
        var scheme = /** @type {HTMLElement|null} */ (card.querySelector('[data-merge-scheme]'));
        if (!scheme) {
            return;
        }

        remember(scheme);
        fill(scheme, select.value ? readFacts(optionHtml(select)) : null);
    });
})(window);
