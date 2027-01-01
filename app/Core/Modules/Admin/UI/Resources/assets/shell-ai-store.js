// @ts-check
/**
 * Flute AI dialog store (server-backed): history and the tab strip live in the database, so the archive follows the account.
 */
(function (global) {
    'use strict';

    if (global.FluteAIStore) {
        return;
    }

    var LEGACY_DIALOGS_KEY = 'flute-ai-dialogs';
    var LEGACY_ACTIVE_KEY = 'flute-ai-active';
    var LEGACY_TABS_KEY = 'flute-ai-tabs';

    var SYNC_DELAY = 700;

    /** @param {string|null|undefined} s */
    function trim40(s) {
        s = (s || '').replace(/\s+/g, ' ').trim();
        return s.length > 40 ? s.slice(0, 40) + '…' : s;
    }

    function endpoint() {
        var backend = global.FluteAIBackend;
        return ((backend && backend.base) || '/admin/ai') + '/dialogs';
    }

    // Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
    function csrf() {
        return /** @type {FluteBridge} */ (global.Flute).csrf();
    }

    /**
     * @param {string} newLabel
     * @returns {FluteAIStoreApi}
     */
    function create(newLabel) {
        /** @type {FluteAIDialog[]} */
        var dialogs = [];
        /** @type {string|null} */
        var activeId = null;
        /** @type {string[]} */
        var openIds = [];
        /** @type {string[]} */
        var deleted = [];
        /** @type {Record<string, string>} */
        var sent = {};
        /** @type {ReturnType<typeof setTimeout>|null} */
        var timer = null;
        var ready = false;

        /** Dialog ids are minted here, random so two tabs or devices cannot collide; old ordinal ids keep working. */
        function mintId() {
            var out = '';
            var alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
            var bytes = new Uint8Array(14);

            if (global.crypto && global.crypto.getRandomValues) {
                global.crypto.getRandomValues(bytes);
            } else {
                for (var i = 0; i < bytes.length; i++) { bytes[i] = Math.floor(Math.random() * 256); }
            }
            bytes.forEach(function (byte) { out += alphabet.charAt(byte % alphabet.length); });

            return out;
        }

        /** @param {FluteAISnapshot|null} snapshot */
        function adopt(snapshot) {
            /* Typing can start before the snapshot lands — whatever the panel
               already holds outranks the server copy and is kept. */
            var pending = dialogs.filter(function (d) { return d.msgs && d.msgs.length; });
            var pendingActive = activeId;
            var pendingTabs = openIds.slice();

            var arr = (snapshot && snapshot.dialogs) || [];
            dialogs = arr.filter(function (d) { return d && d.id && Array.isArray(d.msgs); });
            openIds = ((snapshot && snapshot.tabs) || []).filter(function (id) { return byId(id); });
            activeId = (snapshot && snapshot.active) || null;
            if (activeId && !byId(activeId)) { activeId = null; }

            dialogs.forEach(function (d) { sent[d.id] = JSON.stringify(payloadOf(d)); });

            pending.forEach(function (d) {
                var existing = byId(d.id);
                if (existing) { dialogs[dialogs.indexOf(existing)] = d; }
                else { dialogs.push(d); }
                delete sent[d.id];
            });

            if (pending.length) {
                pendingTabs.forEach(function (id) {
                    if (byId(id) && openIds.indexOf(id) < 0) { openIds.push(id); }
                });
                if (pendingActive && byId(pendingActive)) { activeId = pendingActive; }
            }

        }

        /* One-time rescue of the pre-database archive. */
        /** @returns {FluteAISnapshot|null} */
        function legacy() {
            /** @type {FluteAISnapshot|null} */
            var out = null;
            try {
                var arr = JSON.parse(localStorage.getItem(LEGACY_DIALOGS_KEY) || '[]');
                if (Array.isArray(arr) && arr.length) {
                    out = { dialogs: arr.filter(/** @param {FluteAIDialog} d */ function (d) { return d && d.id && Array.isArray(d.msgs); }) };
                }
            } catch (e) { return null; }
            if (!out) { return null; }
            try { out.active = localStorage.getItem(LEGACY_ACTIVE_KEY) || null; } catch (e) {}
            try {
                var tabs = JSON.parse(localStorage.getItem(LEGACY_TABS_KEY) || '[]');
                out.tabs = Array.isArray(tabs) ? tabs : [];
            } catch (e) { out.tabs = []; }
            return out;
        }

        function dropLegacy() {
            try {
                localStorage.removeItem(LEGACY_DIALOGS_KEY);
                localStorage.removeItem(LEGACY_ACTIVE_KEY);
                localStorage.removeItem(LEGACY_TABS_KEY);
            } catch (e) {}
        }

        /** @param {() => void} [done] */
        function load(done) {
            // No working assistant: nothing to fetch, the locked workspace starts empty.
            if (!(global.FluteAIBackend || {}).enabled) {
                ready = true;
                // Async like the fetch path: the caller's mount has not returned yet.
                if (typeof done === 'function') { Promise.resolve().then(done); }
                return;
            }
            fetch(endpoint(), {
                credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).catch(function () {
                return null;
            }).then(function (snapshot) {
                ready = true;

                if (snapshot && snapshot.dialogs && snapshot.dialogs.length) {
                    adopt(snapshot);
                    dropLegacy();
                } else {
                    var old = legacy();
                    if (old) {
                        adopt(old);
                        sent = {};
                        flush();
                        dropLegacy();
                    } else if (snapshot) {
                        adopt(snapshot);
                    }
                }

                if (typeof done === 'function') { done(); }
            });
        }

        /** Server shape of one dialog — also the change-detection fingerprint. */
        /** @param {FluteAIDialog} d */
        function payloadOf(d) {
            // A lazy dialog (listed, never opened) has no history here: sending
            // `msgs` would wipe it on the server, which keeps it when absent.
            /** @type {{ id: string, msgs?: FluteAIMsg[], name?: string, sum?: FluteAIDialog['sum'], forkOf?: string, pin?: number }} */
            var out = d.lazy ? { id: d.id } : { id: d.id, msgs: d.msgs || [] };
            if (d.name) { out.name = d.name; }
            if (d.sum) { out.sum = d.sum; }
            if (d.forkOf) { out.forkOf = d.forkOf; }
            if (d.pin) { out.pin = 1; }
            return out;
        }

        /** @param {boolean} [keepalive] */
        function flush(keepalive) {
            timer = null;
            if (!ready) { return; }

            /** @type {FluteAIDialog[]} */
            var changed = [];
            dialogs.forEach(function (d) {
                var body = JSON.stringify(payloadOf(d));
                if (sent[d.id] !== body) {
                    sent[d.id] = body;
                    changed.push(JSON.parse(body));
                }
            });

            var dropping = deleted.slice();
            deleted = [];
            dropping.forEach(function (id) { delete sent[id]; });

            var body = JSON.stringify({
                dialogs: changed,
                tabs: openTabs(),
                active: activeId,
                deleted: dropping,
            });

            fetch(endpoint() + '/sync', {
                method: 'POST',
                credentials: 'same-origin',
                // keepalive survives the unload, but browsers cap it at 64 KB.
                keepalive: !!keepalive && body.length < 60000,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
                body: body,
            }).catch(function () {
                /* Keep the in-memory model authoritative; the next save retries. */
                changed.forEach(function (d) { delete sent[d.id]; });
            });
        }

        function save() {
            if (timer) { global.clearTimeout(timer); }
            timer = global.setTimeout(flush, SYNC_DELAY);
        }

        function openTabs() {
            return openIds.filter(function (id) { return byId(id); });
        }
        /**
         * @param {string|null} id
         * @param {string} [after]
         */
        function openTab(id, after) {
            if (!id || openIds.indexOf(id) >= 0) { return; }
            var at = after ? openIds.indexOf(after) : -1;
            if (at >= 0) { openIds.splice(at + 1, 0, id); }
            else { openIds.push(id); }
            save();
        }
        /** @param {string} id */
        function closeTab(id) {
            var at = openIds.indexOf(id);
            if (at < 0) { return null; }
            openIds.splice(at, 1);
            save();
            if (activeId !== id) { return activeId; }
            return openIds[at] || openIds[at - 1] || null;
        }
        /** @param {string|null} id */
        function byId(id) {
            for (var i = 0; i < dialogs.length; i++) {
                if (dialogs[i].id === id) { return dialogs[i]; }
            }
            return null;
        }
        function active() {
            return byId(activeId);
        }
        function ensureActive() {
            /** @type {FluteAIDialog|null} */
            var d = active();
            if (!d) {
                d = { id: mintId(), msgs: [] };
                dialogs.push(d);
                activeId = d.id;
            }
            openTab(d.id);
            return d;
        }
        /** @param {string|null} id */
        function setActive(id) {
            activeId = id;
            if (id) { openTab(id); }
            save();
        }
        /** Pinning is a property of the dialog, so it follows the account. */
        /** @param {string} id */
        function togglePin(id) {
            var d = byId(id);
            if (!d) { return false; }
            if (d.pin) { delete d.pin; } else { d.pin = 1; }
            save();
            return !!d.pin;
        }
        /** Fetch a lazy dialog's history on first open; done runs once it is in memory (synchronously when it already was). */
        /**
         * @param {string|null} id
         * @param {() => void} [done]
         */
        function hydrate(id, done) {
            const d = byId(id);
            done = done || function () {};
            if (!d || !d.lazy) { done(); return; }
            if (d.waiting) { d.waiting.push(done); return; }
            d.waiting = [done];
            fetch(endpoint() + '?id=' + encodeURIComponent(d.id), {
                credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).catch(function () {
                return null;
            }).then(function (data) {
                var full = data && data.dialog;
                var waiting = d.waiting || [];
                delete d.waiting;
                if (full && Array.isArray(full.msgs)) {
                    // A rename or pin made before the history landed is not on the server yet.
                    var unsent = d.msgs.length > 0 || sent[d.id] !== JSON.stringify(payloadOf(d));
                    // Anything typed while it loaded goes after the history.
                    d.msgs = full.msgs.concat(d.msgs);
                    delete d.lazy;
                    delete d.n;
                    delete d.title;
                    if (unsent) { delete sent[d.id]; save(); }
                    else { sent[d.id] = JSON.stringify(payloadOf(d)); }
                }
                waiting.forEach(function (fn) { fn(); });
            });
        }
        /** @param {string} id */
        function remove(id) {
            if (byId(id)) { deleted.push(id); }
            dialogs = dialogs.filter(function (d) { return d.id !== id; });
            openIds = openIds.filter(function (openId) { return openId !== id; });
            var wasActive = activeId === id;
            if (wasActive) { activeId = null; }
            save();
            return wasActive;
        }
        /** @param {FluteAIDialog} d */
        function title(d) {
            if (d.name) { return d.name; }
            for (var i = 0; i < d.msgs.length; i++) {
                // A user message always carries its text.
                if (d.msgs[i].role === 'user') { return /** @type {string} */ (d.msgs[i].text); }
            }
            return d.title || newLabel;
        }
        /**
         * @param {FluteAIMsg|null|undefined} msg
         * @returns {FluteAIPart[]}
         */
        function msgParts(msg) {
            if (msg && msg.vs && msg.vs.length) {
                var cur = Math.min(msg.cur || 0, msg.vs.length - 1);
                return msg.vs[cur].parts || [];
            }
            if (msg && msg.parts) { return msg.parts; }
            return [{ t: 'text', text: (msg && msg.text) || '' }];
        }
        /** @param {FluteAIMsg|null|undefined} msg */
        function msgText(msg) {
            return msgParts(msg).filter(function (p) { return p.t === 'text'; })
                .map(function (p) { return p.text; }).join('\n\n');
        }
        /* Regeneration keeps every reply as a switchable version (msg.vs). */
        /**
         * @param {FluteAIMsg} msg
         * @param {FluteAIPart[]} parts
         */
        function addVariant(msg, parts) {
            if (!msg.vs) {
                msg.vs = [{ parts: msg.parts || [], fb: msg.fb || null }];
                delete msg.parts;
                delete msg.fb;
            }
            msg.vs.push({ parts: parts });
            msg.cur = msg.vs.length - 1;
        }
        /** @param {FluteAIMsg} msg */
        function getFb(msg) {
            if (msg.vs) { return msg.vs[Math.min(msg.cur || 0, msg.vs.length - 1)].fb || null; }
            return msg.fb || null;
        }
        /**
         * @param {FluteAIMsg} msg
         * @param {string|null} value
         */
        function setFb(msg, value) {
            if (msg.vs) { msg.vs[Math.min(msg.cur || 0, msg.vs.length - 1)].fb = value; }
            else { msg.fb = value; }
        }
        /** @param {FluteAIDialog} d */
        function touch(d) {
            d.ts = Date.now();
        }
        /** Branch a dialog at a message: the copy keeps history up to upto (exclusive) and becomes active; the source stays untouched. */
        /**
         * @param {FluteAIDialog|null} src
         * @param {number} upto
         */
        function fork(src, upto) {
            if (!src) { return null; }
            /** @type {FluteAIMsg[]} */
            var msgs;
            try {
                msgs = JSON.parse(JSON.stringify(src.msgs.slice(0, Math.max(0, upto))));
            } catch (e) {
                msgs = [];
            }
            /** @type {FluteAIDialog} */
            var d = { id: mintId(), msgs: msgs, ts: Date.now(), forkOf: src.id };
            if (src.name) { d.name = src.name; }
            if (src.sum && (src.sum.upto || 0) <= msgs.length) { d.sum = src.sum; }
            dialogs.push(d);
            activeId = d.id;
            openTab(src.id);
            openTab(d.id, src.id);
            save();
            return d;
        }

        /* A pending debounce would die with the page — push it out first. */
        global.addEventListener('pagehide', function () {
            if (timer) { global.clearTimeout(timer); flush(true); }
        });

        return {
            fork: fork,
            openTabs: openTabs,
            openTab: openTab,
            closeTab: closeTab,
            addVariant: addVariant,
            getFb: getFb,
            setFb: setFb,
            touch: touch,
            load: load,
            save: save,
            all: function () { return dialogs; },
            togglePin: togglePin,
            active: active,
            activeId: function () { return activeId; },
            byId: byId,
            ensureActive: ensureActive,
            hydrate: hydrate,
            setActive: setActive,
            remove: remove,
            title: title,
            trim40: trim40,
            msgParts: msgParts,
            msgText: msgText,
        };
    }

    global.FluteAIStore = { create: create };
})(window);
