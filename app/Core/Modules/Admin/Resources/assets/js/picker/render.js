// @ts-check
// Entity picker: option rows, group links, chips and the hidden inputs the form posts.
(function () {
    'use strict';

    var ns = /** @type {AdminPickerNs} */ (window.__fluteAdminPicker);
    var CAP = ns.CAP, HEX = ns.HEX, CHIPS = ns.CHIPS;
    var proto = ns.Picker.prototype;

    /** @param {boolean} [keepScroll] */
    proto.render = function (keepScroll) {
        var self = this;
        var scroll = this.listEl.scrollTop;
        var q = this.search.value.trim().toLowerCase();
        var hits = this.list.filter(function (o) { return self.matches(o, q); });
        var shown = hits.slice(0, CAP);
        var frag = document.createDocumentFragment();
        var typed = this.search.value.trim();

        if (this.custom && typed && !this.byValue[typed]) {
            shown.unshift({ value: typed, label: typed, desc: this.text.custom || '', typed: true });
        }
        /** @type {string|null} */
        var group = null;

        shown.forEach(function (o) {
            var g = o.group || '';
            if (g !== group) {
                group = g;
                if (g) frag.appendChild(self.groupHead(g, hits));
            }
            frag.appendChild(self.row(o));
        });

        if (!shown.length) {
            var empty = document.createElement('p');
            empty.className = 'flute-picker__empty';
            empty.textContent = this.loading ? '…' : ((this.custom && !this.list.length && this.text.type) || this.text.empty || '');
            frag.appendChild(empty);
        } else if (hits.length > CAP) {
            var more = document.createElement('p');
            more.className = 'flute-picker__empty';
            more.textContent = this.text.typeMore || '';
            frag.appendChild(more);
        }

        this.listEl.replaceChildren(frag);
        this.active = Math.min(Math.max(this.active, 0), shown.length - 1);
        this.listEl.scrollTop = keepScroll ? scroll : 0;
        this.paintActive(!keepScroll);
        this.paintCount();
    };

    proto.groupHead = function (/** @type {string} */ g, /** @type {any[]} */ hits) {
        var head = document.createElement('div');
        head.className = 'flute-picker__group';
        var label = document.createElement('span');
        label.textContent = g;
        head.appendChild(label);
        if (this.multiple) {
            var inGroup = hits.filter(function (o) { return (o.group || '') === g; });
            var sel = this.selected;
            var all = inGroup.every(function (o) { return sel.indexOf(String(o.value)) !== -1; });
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'flute-picker__link';
            btn.setAttribute('data-picker-group', g);
            btn.setAttribute('data-mode', all ? 'none' : 'all');
            btn.textContent = all ? (this.text.none || '') : (this.text.all || '');
            head.appendChild(btn);
        }
        return head;
    };

    proto.row = function (/** @type {any} */ o) {
        var v = String(o.value);
        var on = this.selected.indexOf(v) !== -1;
        var row = document.createElement('div');
        row.className = 'flute-picker__option' + (on ? ' is-selected' : '');
        row.setAttribute('role', 'option');
        row.setAttribute('aria-selected', on ? 'true' : 'false');
        row.setAttribute('data-value', v);

        var box = document.createElement('span');
        box.className = 'flute-picker__check';
        box.setAttribute('aria-hidden', 'true');
        row.appendChild(box);

        if (o.color && HEX.test(o.color)) {
            var dot = document.createElement('span');
            dot.className = 'flute-picker__dot';
            dot.style.setProperty('--dot', o.color);
            row.appendChild(dot);
        }

        // A face: the picture, or the first letter while the source sends none, so the rows stay in line.
        if (typeof o.image === 'string') {
            var face = document.createElement('span');
            face.className = 'flute-picker__face';
            face.setAttribute('aria-hidden', 'true');
            if (o.image) {
                var img = document.createElement('img');
                img.src = o.image;
                img.alt = '';
                img.loading = 'lazy';
                face.appendChild(img);
            } else {
                face.textContent = (o.label || v).trim().charAt(0).toUpperCase();
            }
            row.appendChild(face);
        }

        var text = document.createElement('span');
        text.className = 'flute-picker__text';
        var label = document.createElement('span');
        label.className = 'flute-picker__label';
        label.textContent = o.label || v;
        text.appendChild(label);
        if (o.desc) {
            var desc = document.createElement('span');
            desc.className = 'flute-picker__desc';
            desc.textContent = o.desc;
            text.appendChild(desc);
        }
        row.appendChild(text);
        return row;
    };

    proto.rows = function () {
        return Array.prototype.slice.call(this.listEl.querySelectorAll('[role=option]'));
    };

    /** @param {boolean} [reveal] */
    proto.paintActive = function (reveal) {
        var self = this;
        var list = this.listEl;
        this.rows().forEach(function (r, i) {
            r.classList.toggle('is-active', i === self.active);
            if (!reveal || i !== self.active) return;
            // Vertical, list-only: scrollIntoView would also scroll the modal and page.
            var top = r.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop;
            if (top < list.scrollTop) list.scrollTop = top;
            else if (top + r.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = top + r.offsetHeight - list.clientHeight;
        });
    };

    proto.paintCount = function () {
        var count = this.root.querySelector('[data-picker-count]');
        if (count) count.textContent = (this.text.selected || ':count').replace(':count', String(this.selected.length));
    };

    proto.toggle = function (/** @type {string} */ v) {
        if (!v) return;
        if (this.custom && !this.byValue[v]) {
            var own = { value: v, label: v };
            this.addOptions([own]);
            this.list.unshift(own);
            this.search.value = '';
        }
        var i = this.selected.indexOf(v);
        if (!this.multiple) {
            // Picking the current value again clears an optional single field.
            this.selected = i !== -1 && !this.required ? [] : [v];
            this.sync();
            this.close();
            this.trigger.focus();
            return;
        }
        i === -1 ? this.selected.push(v) : this.selected.splice(i, 1);
        // Typed text left behind would glue itself to the next value entered.
        if (this.custom) this.search.value = '';
        this.sync();
        if (this.isOpen()) {
            // Chips may have grown the field: re-anchor the popover, keep the list where it was.
            this.render(true);
            this.place();
        }
    };

    proto.bulk = function (/** @type {string} */ g, /** @type {boolean} */ on) {
        var self = this;
        var q = this.search.value.trim().toLowerCase();
        this.list.forEach(function (o) {
            if ((o.group || '') !== g || !self.matches(o, q)) return;
            var v = String(o.value);
            var i = self.selected.indexOf(v);
            if (on && i === -1) self.selected.push(v);
            if (!on && i !== -1) self.selected.splice(i, 1);
        });
        this.sync();
        this.render(true);
        this.place();
    };

    // Past CHIPS the rest fold into one +N chip, so Select all does not bury the form.
    proto.renderChips = function () {
        var self = this;
        var chips = /** @type {HTMLElement} */ (this.root.querySelector('[data-picker-chips]'));
        var tpl = /** @type {HTMLTemplateElement} */ (this.root.querySelector('template[data-picker-chip]'));
        var nodes = document.createDocumentFragment();
        var shown = this.selected.length > CHIPS + 2 ? this.selected.slice(0, CHIPS) : this.selected;

        shown.forEach(function (v) {
            var o = self.byValue[v] || { value: v, label: v };
            var chip = /** @type {HTMLElement} */ (/** @type {Element} */ (tpl.content.firstElementChild).cloneNode(true));
            chip.setAttribute('data-value', v);
            /** @type {HTMLElement} */ (chip.querySelector('.flute-picker__chip-label')).textContent = o.label || v;
            var x = /** @type {HTMLElement} */ (chip.querySelector('[data-picker-remove]'));
            if (self.multiple) {
                x.setAttribute('aria-label', (self.text.remove || '') + ' ' + (o.label || v));
            } else {
                x.remove();
            }
            if (o.color && HEX.test(o.color)) {
                var dot = document.createElement('span');
                dot.className = 'flute-picker__dot';
                dot.style.setProperty('--dot', o.color);
                chip.insertBefore(dot, chip.firstChild);
            }
            nodes.appendChild(chip);
        });

        if (shown.length < this.selected.length) {
            var more = document.createElement('span');
            more.className = 'flute-picker__chip flute-picker__chip--more';
            more.textContent = '+' + (this.selected.length - shown.length);
            nodes.appendChild(more);
        }

        chips.replaceChildren(nodes);
        var ph = this.root.querySelector('.flute-picker__placeholder');
        if (ph && !this.multiple) /** @type {HTMLElement} */ (ph).hidden = this.selected.length > 0;
    };

    // Bubbling change, so the dirty guard and save bar react as to a native control.
    proto.sync = function () {
        var self = this;
        var values = /** @type {HTMLElement} */ (this.root.querySelector('[data-picker-values]'));
        var inputs = document.createDocumentFragment();
        (this.selected.length || this.multiple ? this.selected : ['']).forEach(function (v) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = self.name + (self.multiple ? '[]' : '');
            input.value = v;
            inputs.appendChild(input);
        });
        values.replaceChildren(inputs);
        this.renderChips();
        this.paintCount();

        var first = values.querySelector('input') || values;
        first.dispatchEvent(new Event('input', { bubbles: true }));
        first.dispatchEvent(new Event('change', { bubbles: true }));
        this.root.dispatchEvent(new CustomEvent('picker:change', { bubbles: true, detail: { name: this.name, values: this.selected.slice() } }));
    };
})();
