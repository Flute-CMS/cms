// @ts-check

/**
 * Marks the active nav link per group: a[data-nav-link] by its group, legacy markup by class.
 * Per group the link whose path is the current page or its nearest parent wins (.active + aria-current="page").
 */
(function () {
    'use strict';

    /** @type {Record<string, string>} */
    var LEGACY = {
        top: '.navbar-dropdown__items > a.navbar-dropdown__item',
        side: '.sidebar-nav__nav a[href]',
    };

    /** @param {string} path */
    function trim(path) {
        return path.replace(/\/$/, '') || '/';
    }

    /**
     * @param {string} [pathname]
     * @param {ParentNode} [root]
     */
    function mark(pathname, root) {
        // htmx's requestPath may carry a query string.
        var here = trim(new URL(pathname || location.pathname, location.href).pathname);
        var scope = root || document;
        /** @type {Record<string, HTMLAnchorElement[]>} */
        var groups = {};

        /** @param {string} group @param {Element} el */
        function add(group, el) {
            if (el instanceof HTMLAnchorElement) (groups[group] = groups[group] || []).push(el);
        }

        scope.querySelectorAll('a[data-nav-link]').forEach(function (el) {
            add(el.getAttribute('data-nav-link') || 'default', el);
        });
        Object.keys(LEGACY).forEach(function (group) {
            scope.querySelectorAll(LEGACY[group]).forEach(function (el) {
                if (!el.hasAttribute('data-nav-link')) add(group, el);
            });
        });

        Object.keys(groups).forEach(function (group) {
            /** @type {HTMLAnchorElement|null} */
            var best = null;
            var bestLength = -1;

            for (var link of groups[group]) {
                link.classList.remove('active');
                link.removeAttribute('aria-current');
                if (link.origin !== location.origin || (link.getAttribute('href') || '').charAt(0) === '#') continue;

                var path = trim(link.pathname);
                var match = path === here || (path !== '/' && here.indexOf(path + '/') === 0);
                if (match && path.length > bestLength) {
                    best = link;
                    bestLength = path.length;
                }
            }

            if (best) {
                best.classList.add('active');
                best.setAttribute('aria-current', 'page');
            }
        });
    }

    window.FluteNavActive = { mark: mark };
})();
