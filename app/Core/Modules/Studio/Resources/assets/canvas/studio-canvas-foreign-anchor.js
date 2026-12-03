// @ts-check
/**
 * The anchor an owner's block is placed by on a page Studio does not own: the same shape and filters as the
 * server's ElementFingerprint (state classes and generated ids left out), which re-filters it anyway.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.foreignAnchor) return;

    var STATE_CLASS = /^(?:is-|has-|js-|studio-|htmx-|yoyo-)|^(?:active|open|opened|show|shown|hover|focus|focused|selected|current|visible|hidden|collapsed|expanded|disabled|loading|scrolled|sticky|dragging)$/;
    // Attributes the canvas itself adds to blocks; visitors never have them.
    var DECORATION = ['role', 'aria-selected', 'tabindex', 'draggable'];

    /** @param {string} value */
    function volatile(value) {
        return String(value).split(/[^A-Za-z0-9]+/).some(function (token) {
            if (token.length >= 5 && /^\d+$/.test(token)) return true;

            return token.length >= 6 && /\d/.test(token) && /[A-Za-z]/.test(token);
        });
    }

    /** @param {Element} el */
    function classes(el) {
        /** @type {Record<string, true>} */
        var seen = {};

        Array.prototype.forEach.call(el.classList, function (/** @type {string} */ name) {
            if (name.length <= 80 && !STATE_CLASS.test(name) && !volatile(name)) seen[name] = true;
        });

        return Object.keys(seen).sort().slice(0, 20);
    }

    /** @param {Element} el */
    function skipped(el) {
        return !!el.closest('[data-studio-ui], [data-fs-insert]');
    }

    /** @param {Element} el */
    function nthOfType(el) {
        var n = 1;

        for (var sib = el.previousElementSibling; sib; sib = sib.previousElementSibling) {
            if (sib.tagName === el.tagName && !sib.hasAttribute('data-fs-insert')) n++;
        }

        return n;
    }

    /** @param {Element} el */
    function rootOf(el) {
        var id = String(el.id || '').trim();

        if (id && id.length <= 100 && !volatile(id)) return '#' + id;
        for (var i = 0; i < el.attributes.length; i++) {
            var name = el.attributes[i].name;

            if (name.indexOf('data-fs-') === 0 && name !== 'data-fs-view' && name !== 'data-fs-insert') return name + '=' + el.attributes[i].value;
        }

        return '';
    }

    /** @param {Element} el */
    function parentOf(el) {
        var parent = el.parentElement;

        while (parent && parent.hasAttribute('data-fs-insert')) parent = parent.parentElement;

        return parent;
    }

    /** @param {Element} el */
    function ownText(el) {
        var text = '';

        for (var node = el.firstChild; node; node = node.nextSibling) {
            if (node.nodeType === 3) text += node.nodeValue;
        }

        return Array.from(text.replace(/[\s ]+/g, ' ').trim()).slice(0, 80).join('');
    }

    /** @param {Element} el */
    function ordinalOf(el) {
        var signature = classes(el).join(' ');
        var all = document.getElementsByTagName(el.tagName);
        var ordinal = 0;

        for (var i = 0; i < all.length; i++) {
            if (all[i] === el) return ordinal;
            if (!skipped(all[i]) && classes(all[i]).join(' ') === signature) ordinal++;
        }

        return ordinal;
    }

    /** @param {Element} el */
    function fingerprint(el) {
        /** @type {Record<string, string>} */
        var attrs = {};
        var decorated = el.hasAttribute('data-studio-label');
        /** @type {string[]} */
        var path = [];
        var root = '';

        for (var i = 0; i < el.attributes.length; i++) {
            var name = el.attributes[i].name;

            if (name === 'class' || name === 'id' || name === 'style' || (decorated && DECORATION.indexOf(name) >= 0)) continue;
            attrs[name] = el.attributes[i].value;
        }
        for (var parent = parentOf(el); parent && path.length < 16; parent = parentOf(parent)) {
            root = rootOf(parent);
            if (root) break;
            path.unshift(parent.tagName.toLowerCase() + ':' + nthOfType(parent));
        }
        var view = el.closest('[data-fs-view]');

        return {
            tag: el.tagName.toLowerCase(),
            id: el.id || '',
            classes: classes(el),
            attrs: attrs,
            root: root,
            path: path,
            text: ownText(el),
            view: view ? view.getAttribute('data-fs-view') || '' : '',
            ordinal: ordinalOf(el),
        };
    }

    C.foreignAnchor = { fingerprint: fingerprint };
})(window);
