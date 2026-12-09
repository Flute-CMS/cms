// @ts-check
// Entity picker: the instance, its events, opening and remote loading. picker/render.js adds the list and chips.
(function () {
    'use strict';

    var CAP = 200; // rows rendered at once — past that the admin narrows by typing
    var HEX = /^#[0-9a-f]{3,8}$/i;
    var CHIPS = 6; // chips shown before the rest fold into "+N"

    /**
     * @this {AdminPicker}
     * @param {HTMLElement} root
     */
    function Picker(root) {
        var cfgEl = root.querySelector('[data-picker-config]');
        /** @type {any} */
        var cfg = {};
        try { cfg = JSON.parse((cfgEl && cfgEl.textContent) || '{}'); } catch (e) { cfg = {}; }

        this.root = root;
        this.name = root.getAttribute('data-name') || '';
        this.multiple = !!cfg.multiple;
        this.required = !!cfg.required;
        this.remote = cfg.remote || null;
        this.custom = !!cfg.custom;
        this.text = cfg.text || {};
        /** @type {Record<string, any>} */
        this.byValue = {};
        /** @type {any[]} */
        this.list = [];
        this.addOptions(cfg.options || []);
        this.list = (cfg.options || []).slice();
        this.selected = /** @type {string[]} */ (Array.prototype.map.call(
            root.querySelectorAll('[data-picker-values] input'),
            function (/** @type {HTMLInputElement} */ i) { return i.value; }
        ).filter(Boolean));

        this.pop = /** @type {HTMLElement} */ (root.querySelector('[data-picker-pop]'));
        this.search = /** @type {HTMLInputElement} */ (root.querySelector('[data-picker-search]'));
        this.listEl = /** @type {HTMLElement} */ (root.querySelector('[data-picker-list]'));
        this.trigger = /** @type {HTMLButtonElement} */ (root.querySelector('[data-picker-trigger]'));
        this.active = -1;
        this.page = 1;
        this.timer = 0;
        this.bind();
        if (this.selected.length > CHIPS + 2) this.renderChips();
    }

    var proto = /** @type {AdminPicker} */ (Picker.prototype);

    proto.addOptions = function (/** @type {any[]} */ opts) {
        var self = this;
        opts.forEach(function (o) { self.byValue[String(o.value)] = o; });
    };

    proto.bind = function () {
        var self = this;
        var root = this.root;

        /** @type {HTMLElement} */ (root.querySelector('.flute-picker__field')).addEventListener('click', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            var x = t.closest('[data-picker-remove]');
            if (x) {
                var chip = x.closest('[data-value]');
                chip && self.toggle(chip.getAttribute('data-value') || '');
                return;
            }
            self.isOpen() ? self.close() : self.open();
        });

        this.trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                self.open();
            } else if (e.key === 'Backspace' && self.multiple && self.selected.length) {
                self.toggle(self.selected[self.selected.length - 1]);
            } else if (self.custom && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                // Free entry: typing on the closed field starts the search with that character.
                e.preventDefault();
                self.open();
                self.search.value = e.key;
                self.search.dispatchEvent(new Event('input'));
            }
        });

        this.search.addEventListener('input', function () {
            self.active = 0;
            if (self.remote) {
                clearTimeout(self.timer);
                self.timer = window.setTimeout(function () { self.fetch(false); }, 250);
            } else {
                self.render();
            }
        });

        this.search.addEventListener('keydown', function (e) {
            var rows = self.rows();
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!rows.length) return;
                self.active = (self.active + (e.key === 'ArrowDown' ? 1 : -1) + rows.length) % rows.length;
                self.paintActive(true);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                var row = rows[self.active];
                row && self.toggle(row.getAttribute('data-value') || '');
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation(); // close the popover, not the modal around it
                self.close();
                self.trigger.focus();
            } else if (e.key === 'Tab') {
                self.keepTyped();
                self.close();
            }
        });

        // Keep focus in the search box when rows, group links or the footer are clicked.
        this.pop.addEventListener('mousedown', function (e) {
            if (e.target !== self.search) e.preventDefault();
        });
        // Ignore same-coordinate mousemoves: Chrome fakes one after a scroll and would undo keyboard scrolling.
        var lastX = -1, lastY = -1;
        this.listEl.addEventListener('pointermove', function (e) {
            if (e.clientX === lastX && e.clientY === lastY) return;
            lastX = e.clientX; lastY = e.clientY;
            var row = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (e.target).closest('[role=option]'));
            var i = row ? self.rows().indexOf(row) : -1;
            if (i !== -1 && i !== self.active) {
                self.active = i;
                self.paintActive(false);
            }
        });
        this.listEl.addEventListener('click', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            var bulk = t.closest('[data-picker-group]');
            if (bulk) {
                self.bulk(bulk.getAttribute('data-picker-group') || '', bulk.getAttribute('data-mode') === 'all');
                return;
            }
            var row = t.closest('[data-value]');
            row && self.toggle(row.getAttribute('data-value') || '');
        });
        this.listEl.addEventListener('scroll', function () {
            var l = self.listEl;
            if (self.remote && self.more && l.scrollTop + l.clientHeight > l.scrollHeight - 40) self.fetch(true);
        });

        var clear = root.querySelector('[data-picker-clear]');
        clear && clear.addEventListener('click', function () {
            self.selected = [];
            self.sync();
            self.render(true);
            if (self.isOpen()) self.place();
        });

        this.onDoc = function (/** @type {Event} */ e) {
            var t = /** @type {Node} */ (e.target);
            if (!root.contains(t)) {
                self.keepTyped();
                self.close();
            }
        };
        this.onMove = function () { self.place(); };
    };

    /** An empty single free-entry field takes what was typed when focus leaves; a chosen value is replaced only on purpose. */
    proto.keepTyped = function () {
        var v = this.search.value.trim();
        if (!this.custom || this.multiple || !v || this.selected.length) return;
        if (!this.byValue[v]) {
            var own = { value: v, label: v };
            this.addOptions([own]);
            this.list.unshift(own);
        }
        this.selected = [v];
        this.search.value = '';
        this.sync();
    };

    proto.isOpen = function () {
        return this.root.classList.contains('is-open');
    };

    proto.open = function () {
        if (this.isOpen()) return;
        this.root.classList.add('is-open');
        this.trigger.setAttribute('aria-expanded', 'true');
        try { this.pop.showPopover(); } catch (e) { this.pop.style.display = 'flex'; }
        this.search.value = '';
        this.active = 0;
        if (this.remote && !this.fetched) {
            this.fetch(false);
        }
        this.render();
        this.place();
        this.search.focus();
        document.addEventListener('pointerdown', this.onDoc, true);
        window.addEventListener('resize', this.onMove);
        window.addEventListener('scroll', this.onMove, true);
    };

    proto.close = function () {
        if (!this.isOpen()) return;
        this.root.classList.remove('is-open');
        this.trigger.setAttribute('aria-expanded', 'false');
        try { this.pop.hidePopover(); } catch (e) { this.pop.style.display = ''; }
        document.removeEventListener('pointerdown', this.onDoc, true);
        window.removeEventListener('resize', this.onMove);
        window.removeEventListener('scroll', this.onMove, true);
    };

    // Top-layer popover: fixed positioning, so modal overflow and transforms never clip it.
    proto.place = function () {
        var field = /** @type {HTMLElement} */ (this.root.querySelector('.flute-picker__field'));
        // The interface scale zooms the shell: rects and the viewport are measured after the zoom, the pop is placed before it.
        var zoom = window.Flute ? window.Flute.zoomIn(this.root) : 1;
        var rect = field.getBoundingClientRect();
        var r = { left: rect.left / zoom, top: rect.top / zoom, bottom: rect.bottom / zoom, width: rect.width / zoom };
        var vw = window.innerWidth / zoom;
        var vh = window.innerHeight / zoom;
        var pop = this.pop;
        var w = Math.min(Math.max(r.width, 280), vw - 16);
        pop.style.width = w + 'px';
        var h = pop.offsetHeight || 320;
        var below = vh - r.bottom - 8;
        var top = h > below && r.top > below ? Math.max(8, r.top - h - 6) : r.bottom + 6;
        pop.style.left = Math.round(Math.min(Math.max(8, r.left), vw - w - 8)) + 'px';
        pop.style.top = Math.round(top) + 'px';
        pop.classList.toggle('is-above', top < r.top);
    };

    proto.fetch = function (/** @type {boolean} */ append) {
        var self = this;
        var q = this.search.value.trim();
        if (q.length === 1) return;
        this.page = append ? this.page + 1 : 1;
        this.fetched = true;
        var remote = /** @type {{ url: string, entity: string }} */ (this.remote);
        var url = remote.url + '?entity=' + encodeURIComponent(remote.entity)
            + '&query=' + encodeURIComponent(q) + '&page=' + this.page;
        this.loading = true;
        fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (rows) {
                var opts = (Array.isArray(rows) ? rows : []).map(function (row) {
                    return { value: String(row.value), label: String(row.text || row.value), desc: row.desc || row.email || row.login || null, image: row.image !== undefined ? row.image : row.avatar };
                });
                self.addOptions(opts);
                self.list = append ? self.list.concat(opts) : opts;
                self.more = opts.length >= 20;
                self.render(append);
            })
            .catch(function () { /* keep the current list */ })
            .finally(function () { self.loading = false; });
    };

    proto.matches = function (/** @type {any} */ o, /** @type {string} */ q) {
        if (!q || this.remote) return true;
        return ((o.label || '') + ' ' + (o.desc || '') + ' ' + (o.group || '') + ' ' + o.value).toLowerCase().indexOf(q) !== -1;
    };

    window.__fluteAdminPicker = {
        Picker: /** @type {AdminPickerCtor} */ (/** @type {unknown} */ (Picker)),
        CAP: CAP,
        HEX: HEX,
        CHIPS: CHIPS,
    };
})();
