// @ts-check
/** Admin tables runtime: the admin overlay (modal surface): chrome, focus trap, sticky footer and flute:surface.* wiring. Row expansion is admin-tables-expansion.js. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    function ensureOverlay() {
        var ov = doc.getElementById('flute-admin-overlay');
        if (ov) {
            return ov;
        }
        ov = doc.createElement('div');
        ov.id = 'flute-admin-overlay';
        ov.className = 'flute-admin-overlay flute-admin-overlay--modal';
        var backdrop = doc.createElement('div');
        backdrop.className = 'flute-admin-overlay__backdrop';
        backdrop.setAttribute('data-flute-overlay-close', '');
        var panel = doc.createElement('div');
        panel.className = 'flute-admin-overlay__panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        var header = doc.createElement('div');
        header.className = 'flute-admin-overlay__header';
        var avatar = doc.createElement('div');
        avatar.className = 'flute-admin-overlay__avatar';
        var heading = doc.createElement('div');
        heading.className = 'flute-admin-overlay__heading';
        var title = doc.createElement('h2');
        title.className = 'flute-admin-overlay__title';
        var subtitle = doc.createElement('div');
        subtitle.className = 'flute-admin-overlay__subtitle';
        var badges = doc.createElement('div');
        badges.className = 'flute-admin-overlay__badges';
        heading.appendChild(title);
        heading.appendChild(subtitle);
        heading.appendChild(badges);
        var close = doc.createElement('button');
        close.type = 'button';
        close.className = 'flute-admin-overlay__close';
        close.setAttribute('data-flute-overlay-close', '');
        close.setAttribute('aria-label', ns.l10n('close', 'Close'));
        close.textContent = '✕';
        header.appendChild(avatar);
        header.appendChild(heading);
        header.appendChild(close);
        var bodyEl = doc.createElement('div');
        bodyEl.className = 'flute-admin-overlay__body';
        var footer = doc.createElement('div');
        footer.className = 'flute-admin-overlay__footer';
        footer.hidden = true;
        panel.appendChild(header);
        panel.appendChild(bodyEl);
        panel.appendChild(footer);
        ov.appendChild(backdrop);
        ov.appendChild(panel);
        doc.body.appendChild(ov);
        bindFocusTrap(ov, panel);
        return ov;
    }

    var FOCUSABLE =
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]),' +
        ' textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    /** Element that opened the surface; focus goes back to it on close. */
    /** @type {HTMLElement|null} */
    var surfaceOpener = null;

    /**
     * @param {Element} root
     * @returns {HTMLElement[]}
     */
    function focusables(root) {
        return Array.prototype.filter.call(root.querySelectorAll(FOCUSABLE), function (/** @type {HTMLElement} */ el) {
            return el.offsetWidth > 0 || el.offsetHeight > 0 || el === doc.activeElement;
        });
    }

    // The panel is `role="dialog" aria-modal="true"`, so Tab must not walk the page behind it.
    // Without this the surface was a dialog in name only: Tab left it on the first press.
    /** @param {HTMLElement} ov @param {HTMLElement} panel */
    function bindFocusTrap(ov, panel) {
        panel.setAttribute('data-focus-trap', '');
        if (!panel.hasAttribute('tabindex')) {
            panel.setAttribute('tabindex', '-1');
        }
        // A page swap behind the modal (a wire re-render restoring focus to its button) must not take focus out of it.
        doc.addEventListener('focusin', function (evt) {
            var t = /** @type {Element|null} */ (evt.target);
            if (!ov.classList.contains('is-open') || !t || !t.closest || ov.contains(t)) {
                return;
            }
            if (!t.closest('[role="dialog"], [role="alertdialog"], [popover], .flute-toast, .toast')) {
                panel.focus({ preventScroll: true });
            }
        });
        ov.addEventListener('keydown', function (evt) {
            if (!ov.classList.contains('is-open')) {
                return;
            }
            // Escape is owned by the document-level handler below (it also settles the
            // confirm dialog first); this trap only owns Tab.
            if (evt.key !== 'Tab') {
                return;
            }
            var items = focusables(panel);
            if (!items.length) {
                evt.preventDefault();
                panel.focus();
                return;
            }
            var first = items[0];
            var last = items[items.length - 1];
            if (evt.shiftKey && (doc.activeElement === first || doc.activeElement === panel)) {
                evt.preventDefault();
                last.focus();
            } else if (!evt.shiftKey && doc.activeElement === last) {
                evt.preventDefault();
                first.focus();
            }
        });
    }

    /** @param {HTMLElement} ov */
    function focusSurface(ov) {
        var panel = /** @type {HTMLElement|null} */ (ov.querySelector('.flute-admin-overlay__panel'));
        if (!panel) {
            return;
        }
        var items = focusables(panel);
        // Land in the first field so typing can start at once; on touch that would pop the keyboard over the sheet.
        var touch = global.matchMedia && global.matchMedia('(pointer: coarse)').matches;
        var field = touch ? null : items.filter(function (el) {
            return el.matches('input:not([type=checkbox]):not([type=radio]):not([type=button]), textarea, select');
        })[0];
        (field || items[0] || panel).focus();
    }

    /** @param {HTMLElement} ov */
    function resetOverlayChrome(ov) {
        var subtitle = ov.querySelector('.flute-admin-overlay__subtitle');
        var badges = ov.querySelector('.flute-admin-overlay__badges');
        var footer = /** @type {HTMLElement|null} */ (ov.querySelector('.flute-admin-overlay__footer'));
        var avatar = ov.querySelector('.flute-admin-overlay__avatar');
        if (avatar) {
            avatar.replaceChildren();
        }
        if (subtitle) {
            subtitle.textContent = '';
        }
        if (badges) {
            badges.replaceChildren();
        }
        if (footer) {
            footer.replaceChildren();
            footer.hidden = true;
        }
    }

    function closeAdminSurface() {
        const ov = doc.getElementById('flute-admin-overlay');
        if (!ov || !ov.classList.contains('is-open')) {
            return;
        }
        surfaceSeq++;
        ov.classList.remove('is-open');
        if (surfaceOpener && doc.contains(surfaceOpener)) {
            surfaceOpener.focus();
        }
        surfaceOpener = null;
        setTimeout(function () {
            if (ov.classList.contains('is-open')) {
                return;
            }
            var bodyEl = ov.querySelector('.flute-admin-overlay__body');
            if (bodyEl) {
                ns.teardown(bodyEl);
                bodyEl.replaceChildren();
            }
            resetOverlayChrome(ov);
        }, 320);
    }

    /** Sticky footer: a surface ships its own [data-surface-footer], or its primary form's submit buttons are lifted into it with a Cancel. */
    /** Form id read (and assigned) through attributes, immune to DOM clobbering. */
    /** @param {Element} form */
    function formIdOf(form) {
        var id = form.getAttribute('id');

        if (!id) {
            id = 'flute-surface-form';
            form.setAttribute('id', id);
        }

        return id;
    }

    /** @param {HTMLElement} ov @param {HTMLElement} bodyEl */
    function buildOverlayFooter(ov, bodyEl) {
        const footer = /** @type {HTMLElement|null} */ (ov.querySelector('.flute-admin-overlay__footer'));
        if (!footer) {
            return;
        }
        footer.replaceChildren();
        footer.hidden = true;
        var provided = bodyEl.querySelector('[data-surface-footer]');
        if (provided) {
            footer.appendChild(provided);
            footer.hidden = false;
            return;
        }
        // A list above the form may hold one-button forms of its own (edit, remove): the footer belongs to the form with the main action.
        var form =
            bodyEl.querySelector('form[data-flute-form]:has([type=submit].flute-ui-button--primary)')
            || bodyEl.querySelector('form[data-flute-form]');
        if (!form) {
            return;
        }
        var submits = form.querySelectorAll('[type=submit]');
        if (!submits.length) {
            return;
        }
        // getAttribute, never `form.id`: a form owning a control named "id"
        // (every record surface posts one) exposes that INPUT as `form.id`, so
        // the property reads truthy and the lifted submit would be wired to
        // form="[object HTMLInputElement]" — a button that submits nothing.
        var formId = formIdOf(form);
        var cancel = doc.createElement('button');
        cancel.type = 'button';
        cancel.className = 'flute-ui-button flute-ui-button--secondary';
        cancel.setAttribute('data-flute-overlay-close', '');
        // A form of one button (delete) edits nothing, so there is nothing to cancel.
        cancel.textContent = form.querySelector('input:not([type=hidden]), select, textarea')
            ? ns.l10n('cancel', 'Cancel')
            : ns.l10n('close', 'Close');
        footer.appendChild(cancel);
        Array.prototype.forEach.call(submits, function (/** @type {Element} */ btn) {
            btn.setAttribute('form', formId);
            footer.appendChild(btn);
        });
        footer.hidden = false;
    }

    /** Open an admin surface in the overlay: GET its body from SurfaceController. record becomes the trusted &id= PK for record-scoped surfaces. */
    /** @type {FluteAdminSurfacePayload|null} */
    var lastSurfacePayload = null;
    // A newer open (or a close) makes an answer still under way stale: it must not fill or close the current surface.
    var surfaceSeq = 0;

    function refreshAdminSurface() {
        var ov = doc.getElementById('flute-admin-overlay');
        if (ov && ov.classList.contains('is-open') && lastSurfacePayload) {
            openAdminSurface(lastSurfacePayload);
        }
    }

    /** @param {FluteAdminSurfacePayload|null|undefined} payload */
    function openAdminSurface(payload) {
        payload = payload || {};
        var id = payload.id;
        if (!id) {
            return;
        }
        lastSurfacePayload = payload;
        if (doc.activeElement && doc.activeElement !== doc.body) {
            surfaceOpener = /** @type {HTMLElement} */ (doc.activeElement);
        }
        var url = payload.url;
        if (!url) {
            url = ns.base('/admin/ui/surface') + '?_surface=' + encodeURIComponent(id);
            if (payload.record != null) {
                url += '&id=' + encodeURIComponent(payload.record);
            }
            Object.keys(payload).forEach(function (k) {
                if (['id', 'url', 'type', 'placement', 'record', 'title'].indexOf(k) === -1 && payload[k] != null) {
                    url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(payload[k]);
                }
            });
        }
        // Always a centred modal: right-side drawers are banned in the admin.
        var ov = ensureOverlay();
        var bodyEl = /** @type {HTMLElement} */ (ov.querySelector('.flute-admin-overlay__body'));
        var titleEl = ov.querySelector('.flute-admin-overlay__title');
        resetOverlayChrome(ov);
        if (titleEl) {
            // Skeleton bars alone do not say what is coming: the title names it, or says it is loading.
            titleEl.textContent = payload.title || ns.l10n('loading', 'Loading…');
        }
        var skeletonNodes = [];
        for (var si = 0; si < 4; si++) {
            var sk = doc.createElement('div');
            sk.className = 'flute-admin-overlay__skeleton' + (si === 0 ? ' flute-admin-overlay__skeleton--head' : '');
            skeletonNodes.push(sk);
        }
        bodyEl.replaceChildren.apply(bodyEl, skeletonNodes);
        bodyEl.scrollTop = 0;
        ov.classList.add('is-open');
        // Off the opener at once: the form arrives later, and keys must not reach the page behind meanwhile.
        var openPanel = /** @type {HTMLElement|null} */ (ov.querySelector('.flute-admin-overlay__panel'));
        if (openPanel) {
            openPanel.focus({ preventScroll: true });
        }
        var mine = ++surfaceSeq;
        ns.boostBar(1);
        return ns.fetchWithTimeout(url, { credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                ns.boostBar(-1);
                if (mine !== surfaceSeq) {
                    return;
                }
                if (html == null) {
                    ns.toastError(ns.l10n('load_failed', 'Failed to load data. Please try again.'));
                    closeAdminSurface();
                    return;
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = String(html).trim();
                // Lift the header chrome out of the body so nothing shows twice.
                var titleNode =
                    tpl.content.querySelector('[data-surface-title]') ||
                    tpl.content.querySelector('h1, h2, h3, legend');
                if (titleEl) {
                    titleEl.textContent = titleNode ? titleNode.textContent.trim() : (payload.title || '');
                }
                if (titleNode && titleNode.parentNode) {
                    var headerBox = titleNode.closest && titleNode.closest('.flute-ui-page-header');
                    (headerBox || titleNode).remove();
                }
                var subNode = tpl.content.querySelector('[data-surface-subtitle]');
                var subtitleEl = ov.querySelector('.flute-admin-overlay__subtitle');
                if (subNode) {
                    if (subtitleEl) {
                        subtitleEl.textContent = subNode.textContent.trim();
                    }
                    subNode.remove();
                }
                const badgesEl = ov.querySelector('.flute-admin-overlay__badges');
                if (badgesEl) {
                    Array.prototype.forEach.call(tpl.content.querySelectorAll('[data-surface-badge]'), function (/** @type {Element} */ b) {
                        badgesEl.appendChild(b);
                    });
                }
                var avatarNode = tpl.content.querySelector('[data-surface-avatar]');
                var avatarSlot = ov.querySelector('.flute-admin-overlay__avatar');
                if (avatarNode && avatarSlot) {
                    avatarSlot.appendChild(avatarNode);
                }
                bodyEl.replaceChildren.apply(bodyEl, Array.prototype.slice.call(tpl.content.childNodes));
                // A template does not run scripts: a surface's own (self-guarded) scripts are loaded once.
                bodyEl.querySelectorAll('script[src]').forEach(function (/** @type {Element} */ old) {
                    var src = old.getAttribute('src') || '';
                    var known = Array.prototype.some.call(doc.querySelectorAll('script[src]'), function (/** @type {Element} */ s) {
                        return s !== old && s.getAttribute('src') === src;
                    });
                    if (!known) {
                        var script = doc.createElement('script');
                        script.src = src;
                        script.nonce = /** @type {HTMLScriptElement} */ (old).nonce;
                        script.setAttribute('data-surface-loaded', '');
                        doc.head.appendChild(script);
                    }
                    old.remove();
                });
                bodyEl.scrollTop = 0;
                buildOverlayFooter(ov, bodyEl);
                ns.enhance(bodyEl);
                focusSurface(ov);
            })
            .catch(function () {
                ns.boostBar(-1);
                if (mine !== surfaceSeq) {
                    return;
                }
                ns.toastError(ns.l10n('load_failed', 'Failed to load data. Please try again.'));
                closeAdminSurface();
            });
    }

    /** @param {string} surfaceId @param {string|null} [rowId] */
    function openSurface(surfaceId, rowId) {
        openAdminSurface({ id: surfaceId, record: rowId });
    }

    function initSurfaceEvents() {
        // flute:surface.open {id,url?,record?} comes from an openSurface ActionResult op; flute:surface.close (after a save) hides it.
        doc.body.addEventListener('flute:surface.open', function (e) {
            openAdminSurface(e && /** @type {CustomEvent} */ (e).detail);
        });
        doc.body.addEventListener('flute:surface.close', function () {
            closeAdminSurface();
        });
        doc.body.addEventListener('flute:surface.refresh', function () {
            var ov = doc.getElementById('flute-admin-overlay');
            if (ov && ov.classList.contains('is-open')) {
                refreshAdminSurface();
                return;
            }
            doc.querySelectorAll('[data-scan-url][data-scan-loaded]').forEach(function (zone) {
                zone.removeAttribute('data-scan-loaded');
                ns.loadScanZone(zone);
            });
        });
    }

    function initSurfaceDismiss() {
        doc.addEventListener('click', function (e) {
            var t = /** @type {Element|null} */ (e.target);
            if (t && t.closest && t.closest('[data-flute-overlay-close], [data-flute-close], [data-surface-close]')) {
                e.preventDefault();
                closeAdminSurface();
            }
        });
        doc.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') {
                return;
            }
            var cf = doc.getElementById('flute-admin-confirm');
            if (cf && cf.classList.contains('is-open')) {
                ns.settleConfirm(false);
                return;
            }
            // An open "…"/language menu takes this Esc (admin-more-menu.js), not the modal.
            if (e.defaultPrevented || doc.querySelector('details.flute-more[open]')) {
                return;
            }
            closeAdminSurface();
        });
    }

    ns.closeAdminSurface = closeAdminSurface;
    ns.refreshAdminSurface = refreshAdminSurface;
    ns.openAdminSurface = openAdminSurface;
    ns.openSurface = openSurface;
    ns.initSurfaceEvents = initSurfaceEvents;
    ns.initSurfaceDismiss = initSurfaceDismiss;
})(window);
