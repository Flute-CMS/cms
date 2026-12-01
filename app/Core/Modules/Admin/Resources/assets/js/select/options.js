// @ts-check
(function () {
	'use strict';

	var ns = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect);
	var FluteSel = ns.FluteSel;
	var qsa = ns.qsa;
	var cleanHtml = ns.cleanHtml;
	var el = ns.el;
	var t = ns.t;

	FluteSel.prototype._selectedValues = function () {
		return /** @type {string[]} */ (
			Array.prototype.map
				.call(this.select.selectedOptions || [], function (/** @type {HTMLOptionElement} */ o) {
					return o.value;
				})
				.filter(function (v) {
					return v !== '';
				})
		);
	};

	FluteSel.prototype._setNative = function (values) {
		/** @type {Record<string, boolean>} */
		var set = {};
		(values || []).forEach(function (v) {
			set[String(v)] = true;
		});
		qsa(this.select, 'option').forEach(function (opt) {
			opt.selected = !!set[opt.value];
		});
		(values || []).forEach(/** @this {FluteAdminSel} */ function (v) {
			v = String(v);
			if (!v) return;
			var found = false;
			qsa(this.select, 'option').forEach(function (opt) {
				if (opt.value === v) found = true;
			});
			if (!found) {
				var o = document.createElement('option');
				o.value = v;
				var meta = this.options.find(function (x) {
					return String(x.value) === v;
				});
				o.textContent = meta ? meta.label : v;
				o.selected = true;
				this.select.appendChild(o);
			}
		}, this);
	};

	FluteSel.prototype._syncFromSelect = function () {
		var init = this.select.dataset.initialValue;
		if (init && !this._selectedValues().length) {
			try {
				var parsed = JSON.parse(init);
				if (parsed !== null && parsed !== '' && parsed !== undefined) {
					var vals = Array.isArray(parsed) ? parsed : [parsed];
					this._setNative(vals.map(String));
				}
			} catch (e) {
				if (init) this._setNative([String(init)]);
			}
		}
	};

	FluteSel.prototype._visibleOptions = function () {
		var q = (this.filter || '').toLowerCase().trim();
		var list = this.options.filter(function (o) {
			if (o.disabled) return false;
			if (!q) return true;
			return (
				(o.label || '').toLowerCase().indexOf(q) !== -1 ||
				String(o.value).toLowerCase().indexOf(q) !== -1
			);
		});
		if (this.creatable && q) {
			var exact = list.some(function (o) {
				return (o.label || '').toLowerCase() === q || String(o.value).toLowerCase() === q;
			});
			if (!exact) {
				list = list.concat([
					{
						value: this.filter,
						label: t('def.add', 'Add') + ' “' + this.filter + '”',
						_create: true,
					},
				]);
			}
		}
		return list;
	};

	FluteSel.prototype._renderList = function () {
		var self = this;
		this._listRendered = true;
		var selected = this._selectedValues();
		/** @type {Record<string, boolean>} */
		var selectedSet = {};
		selected.forEach(function (v) {
			selectedSet[v] = true;
		});
		var visible = this._visibleOptions();
		var scroll = this.list.scrollTop;
		this.list.innerHTML = '';

		if (this.asyncLoading && !visible.length) {
			this.empty.hidden = false;
			this.empty.textContent = t('def.loading', 'Loading…');
			return;
		}

		if (!visible.length) {
			this.empty.hidden = false;
			this.empty.textContent = t('def.no_results', 'No results');
			return;
		}
		this.empty.hidden = true;

		/** @type {string | null} */
		var lastGroup = null;
		visible.forEach(function (opt, idx) {
			if (opt.group && opt.group !== lastGroup) {
				lastGroup = opt.group;
				var g = el('div', 'flute-sel__group');
				g.textContent = opt.group;
				self.list.appendChild(g);
			}
			var item = el('button', 'flute-sel__option');
			item.type = 'button';
			item.tabIndex = -1;
			item.id = self.drop.id + '-' + idx;
			item.setAttribute('role', 'option');
			item.dataset.value = opt.value;
			item.dataset.idx = String(idx);
			if (selectedSet[String(opt.value)]) {
				item.classList.add('is-selected');
				item.setAttribute('aria-selected', 'true');
			} else {
				item.setAttribute('aria-selected', 'false');
			}
			if (opt._create) item.classList.add('is-create');
			var listHtml = !opt._create && (opt.html || opt.itemHtml);
			if (listHtml) {
				var wrap = el('span', 'flute-sel__option-rich');
				wrap.innerHTML = cleanHtml(listHtml);
				// Rich rows ellipsize; the full text stays one hover away.
				if (opt.label) item.title = opt.label;
				item.appendChild(wrap);
			} else {
				var row = el('span', 'flute-sel__option-row');
				if (opt.icon) {
					row.appendChild(self._iconNode(opt.icon));
				}
				if (opt.image) {
					var img = el('img', 'flute-sel__option-img');
					img.src = opt.image;
					img.alt = '';
					row.appendChild(img);
				}
				var col = el('span', 'flute-sel__option-text');
				var lab = el('span', 'flute-sel__option-label');
				lab.textContent = opt.label;
				col.appendChild(lab);
				if (opt.description) {
					var desc = el('span', 'flute-sel__option-desc');
					desc.textContent = opt.description;
					col.appendChild(desc);
				}
				row.appendChild(col);
				item.appendChild(row);
			}
			item.addEventListener('click', function (e) {
				e.preventDefault();
				self._choose(opt);
			});
			self.list.appendChild(item);
		});

		if (this.highlight < 0 || this.highlight >= visible.length) this.highlight = 0;
		this.list.scrollTop = scroll;
		this._paintHighlight();
	};

	/** @param {boolean} [noReveal] the pointer moved it: never scroll under the mouse */
	FluteSel.prototype._paintHighlight = function (noReveal) {
		var list = this.list;
		var active = /** @type {HTMLElement | null} */ (null);
		qsa(list, '.flute-sel__option').forEach(/** @this {FluteAdminSel} */ function (it, i) {
			it.classList.toggle('is-active', i === this.highlight);
			if (i === this.highlight) active = it;
		}, this);
		var owner = this.searchable ? this.search : this.trigger;
		if (!active) {
			owner.removeAttribute('aria-activedescendant');
			return;
		}
		owner.setAttribute('aria-activedescendant', active.id);
		if (noReveal) return;
		// Vertical only: scrollIntoView would also scroll the list (and every
		// scrollable ancestor) sideways.
		var top = active.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop;
		if (top < list.scrollTop) list.scrollTop = top;
		else if (top + active.offsetHeight > list.scrollTop + list.clientHeight) {
			list.scrollTop = top + active.offsetHeight - list.clientHeight;
		}
	};

	FluteSel.prototype._choose = function (opt) {
		if (!opt || opt.disabled) return;
		if (opt._create) {
			var created = { value: opt.value, label: String(opt.value) };
			if (
				!this.options.some(function (o) {
					return String(o.value) === String(created.value);
				})
			) {
				this.options.push(created);
			}
			opt = created;
		}
		var vals = this._selectedValues();
		if (this.multiple) {
			var i = vals.indexOf(String(opt.value));
			if (i >= 0) vals.splice(i, 1);
			else {
				if (this.maxItems > 0 && vals.length >= this.maxItems) return;
				vals.push(String(opt.value));
			}
			this._setNative(vals);
			this.root.classList.remove('is-invalid');
			this._paint();
			this._renderList();
			this._place();
			this._emitChange();
		} else {
			this._setNative([String(opt.value)]);
			this.root.classList.remove('is-invalid');
			this._paint();
			this._emitChange();
			this.hide();
			this._focusTrigger();
		}
	};

	FluteSel.prototype.clear = function () {
		this._setNative([]);
		var empty = /** @type {HTMLOptionElement | null} */ (this.select.querySelector('option[value=""]'));
		if (empty && !this.multiple) empty.selected = true;
		this.root.classList.remove('is-invalid');
		this._paint();
		this._emitChange();
	};

	/** Public: set value(s). silent=true skips change event (filters reset). */
	FluteSel.prototype.setValue = function (value, silent) {
		/** @type {string[]} */
		var vals;
		if (value == null || value === '') vals = [];
		else if (Array.isArray(value)) vals = value.map(String);
		else vals = [String(value)];
		this._setNative(vals);
		if (!vals.length && !this.multiple) {
			var empty = /** @type {HTMLOptionElement | null} */ (this.select.querySelector('option[value=""]'));
			if (empty) empty.selected = true;
		}
		this.root.classList.remove('is-invalid');
		this._paint();
		if (this.open) this._renderList();
		if (!silent) this._emitChange();
	};

	FluteSel.prototype.getValue = function () {
		var vals = this._selectedValues();
		if (this.multiple) return vals;
		return vals[0] || '';
	};

	/** icon may be HTML (svg) or a plain path string. */
	FluteSel.prototype._iconNode = function (icon) {
		var n = el('span', 'flute-sel__icon');
		if (icon && String(icon).indexOf('<') !== -1) {
			n.innerHTML = cleanHtml(icon);
		} else if (icon) {
			n.textContent = String(icon);
		}
		return n;
	};

	FluteSel.prototype._metaFor = function (value) {
		var v = String(value);
		return (
			this.options.find(function (o) {
				return String(o.value) === v;
			}) || null
		);
	};

})();
