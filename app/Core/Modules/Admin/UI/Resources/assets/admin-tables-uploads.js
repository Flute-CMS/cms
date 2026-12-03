// @ts-check
/** Admin tables runtime: out-of-band uploads (icon-pack ZIP, pack deletion) and the import wizard. Images go through media-library.js. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    function initUploads() {
        // Pack select (IconPackField): the ZIP upload and "delete pack" are
        // out-of-band POSTs; afterwards only the block is re-rendered, so the
        // rest of the form keeps what was typed into it.
        /** @param {string} message @param {string} type */
        function toast(message, type) {
            doc.body.dispatchEvent(new CustomEvent('flute:ui.toast', { detail: { message: message, type: type } }));
        }

        /**
         * @param {string} url
         * @param {Record<string, string|File>} fields
         * @returns {Promise<any>} the endpoint's JSON answer, null when it is not JSON
         */
        function postPack(url, fields) {
            var token = ns.csrf();
            var fd = new global.FormData();
            Object.keys(fields).forEach(function (k) {
                fd.append(k, fields[k]);
            });
            fd.append('_csrf_token', token);
            return global
                .fetch(ns.base(url), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    body: fd,
                })
                .then(function (r) {
                    return r.json().catch(function () {
                        return null;
                    });
                });
        }

        // A failed reload never fires `reloaded`: its waiter is dropped by the next one, not stacked.
        /** @type {Record<string, EventListener>} */
        var reloadWaiters = {};

        /** Re-render the block with `pick` selected (the stored value when empty). */
        /** @param {Element} el @param {string} [pick] */
        function reloadPacks(el, pick) {
            if (el.closest('#flute-admin-overlay')) {
                ns.refreshAdminSurface();
                return;
            }
            var id = /** @type {string} */ (el.getAttribute('data-iconpack-reload'));
            /** @type {Record<string, string>} */
            var params = {};
            params[/** @type {string} */ (el.getAttribute('data-iconpack-field'))] = pick || '';
            // The swapped-in select may hold another value: let the form's
            // unsaved-changes tracking and dependent groups see it.
            if (reloadWaiters[id]) {
                doc.body.removeEventListener('flute:admin.component.reloaded', reloadWaiters[id]);
            }
            doc.body.addEventListener('flute:admin.component.reloaded', (reloadWaiters[id] = function done(e) {
                var detail = /** @type {CustomEvent} */ (e).detail;
                if (!detail || detail.id !== id) {
                    return;
                }
                doc.body.removeEventListener('flute:admin.component.reloaded', done);
                delete reloadWaiters[id];
                var field = doc.querySelector('[data-flute-component="' + id + '"] select');
                if (field) {
                    field.dispatchEvent(new global.Event('change', { bubbles: true }));
                }
            }));
            ns.reloadComponent(id, params);
        }

        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var pick = hit && hit.closest && hit.closest('[data-iconpack-pick]');
            if (pick) {
                e.preventDefault();
                var input = /** @type {HTMLElement|null} */ (/** @type {Element} */ (pick.closest('[data-iconpack-zone]')).querySelector('[data-iconpack-input]'));
                if (input) {
                    input.click();
                }
                return;
            }
            var hit = /** @type {Element|null} */ (e.target);
            const del = hit && hit.closest && hit.closest('[data-iconpack-delete]');
            if (!del) {
                return;
            }
            e.preventDefault();
            ns.fluteConfirm(del.getAttribute('data-confirm'), del.getAttribute('data-confirm-ok')).then(function (ok) {
                if (!ok) {
                    return;
                }
                var pack = del.getAttribute('data-iconpack-delete');
                var field = /** @type {HTMLSelectElement|null} */ (doc.querySelector('select[name="' + del.getAttribute('data-iconpack-field') + '"]'));
                var current = field ? field.value : '';
                del.setAttribute('aria-busy', 'true');
                postPack(/** @type {string} */ (del.getAttribute('data-url')), { pack: /** @type {string} */ (pack) })
                    .then(function (data) {
                        del.removeAttribute('aria-busy');
                        var done = !!(data && data.success);
                        toast((data && data.message) || ns.l10n('action_failed', 'Could not complete the action. Please try again.'), done ? 'success' : 'error');
                        // A refusal also redraws: it means the block is out of date.
                        reloadPacks(del, current === pack ? '' : current);
                    })
                    .catch(function () {
                        del.removeAttribute('aria-busy');
                    });
            });
        });
        doc.addEventListener('change', function (e) {
            const input = /** @type {HTMLInputElement|null} */ (e.target);
            if (!input || !input.matches || !input.matches('[data-iconpack-input]')) {
                return;
            }
            const zone = input.closest('[data-iconpack-zone]');
            var file = input.files && input.files[0];
            if (!zone || !file) {
                return;
            }
            zone.setAttribute('aria-busy', 'true');
            postPack(/** @type {string} */ (zone.getAttribute('data-upload-url')), { archive: file })
                .then(function (data) {
                    zone.removeAttribute('aria-busy');
                    input.value = '';
                    if (data && data.success) {
                        var okText = zone.getAttribute('data-success-text') || 'OK';
                        toast(
                            data.message || okText + (data.pack ? ' (' + data.pack + ')' : ''),
                            data.warning ? 'warning' : 'success'
                        );
                        reloadPacks(zone, data.pack);
                        return;
                    }
                    toast((data && data.message) || ns.l10n('action_failed', 'Could not complete the action. Please try again.'), 'error');
                })
                .catch(function () {
                    zone.removeAttribute('aria-busy');
                    input.value = '';
                });
        });

        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var btn = hit && hit.closest && hit.closest('[data-import-toggle-all]');
            if (!btn) {
                return;
            }
            e.preventDefault();
            var list = btn.closest('.flute-import-list');
            if (!list) {
                return;
            }
            var boxes = list.querySelectorAll('input[type=checkbox]');
            var allChecked = Array.prototype.every.call(boxes, function (b) {
                return b.checked;
            });
            Array.prototype.forEach.call(boxes, function (b) {
                b.checked = !allChecked;
            });
        });

        // Import wizard Done: connect every loaded scan card's selected integrations (one POST each), then follow the link. Nothing selected = plain navigation.
        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var btn = hit && hit.closest && hit.closest('[data-scan-apply-all]');
            if (!btn) {
                return;
            }
            var forms = Array.prototype.slice
                .call(doc.querySelectorAll('form[data-flute-form^="server-scan-apply-"]'))
                .filter(function (f) {
                    return f.querySelector('input[type=checkbox]:checked:not([disabled])');
                });
            if (!forms.length || btn.getAttribute('aria-busy')) {
                return; // nothing to apply -> let the anchor navigate normally
            }
            e.preventDefault();
            btn.setAttribute('aria-busy', 'true');
            var href = btn.getAttribute('href');
            /** @type {{ message: string, type: string }[]} */
            var toasts = [];
            var failed = function () {
                toasts.push({ message: ns.l10n('action_failed', 'Could not complete the action. Please try again.'), type: 'error' });
            };
            var jobs = forms.map(function (form) {
                var action = form.getAttribute('action');
                if (!action || typeof global.FormData !== 'function') {
                    return global.Promise.resolve(null);
                }
                var tokenField = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="x-csrf-token"], [name="_csrf_token"]'));
                var token = (tokenField && tokenField.value) || ns.csrf();
                var body = new global.URLSearchParams();
                new global.FormData(form).forEach(function (val, key) {
                    if (global.File && val instanceof global.File) {
                        return;
                    }
                    body.append(key, /** @type {string} */ (val));
                });
                return global
                    .fetch(ns.base(action), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-Token': token,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/x-www-form-urlencoded',
                            Accept: 'text/html, */*;q=0.9',
                        },
                        body: body.toString(),
                    })
                    .then(function (r) {
                        var before = toasts.length;
                        // Each server's toast rides HX-Trigger [flute:toast]; stash it so
                        // the destination page can show real per-server results after nav.
                        try {
                            var trig = r && r.headers.get('HX-Trigger');
                            if (trig) {
                                var t = JSON.parse(trig)['flute:toast'];
                                // One toast -> bare payload; repeated -> list of payloads.
                                (Array.isArray(t) ? t : [t]).forEach(function (one) {
                                    if (one && one.message) {
                                        toasts.push({ message: String(one.message), type: one.type || 'success' });
                                    }
                                });
                            }
                        } catch (err) {
                            /* non-JSON / no toast */
                        }
                        if (!r.ok && toasts.length === before) {
                            failed();
                        }
                    })
                    .catch(failed);
            });
            global.Promise.all(jobs).then(function () {
                try {
                    if (toasts.length) {
                        global.sessionStorage.setItem('flute:pending-toasts', JSON.stringify(toasts));
                    }
                } catch (err) {
                    /* sessionStorage unavailable -> silently skip the flash */
                }
                if (href) {
                    global.location.href = ns.base(href);
                } else {
                    global.location.reload();
                }
            });
        });
    }

    ns.initUploads = initUploads;
})(window);
