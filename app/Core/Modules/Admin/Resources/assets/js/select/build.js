// @ts-check
(function () {
	'use strict';

	var ns = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect);
	var FluteSel = ns.FluteSel;
	var qsa = ns.qsa;
	var el = ns.el;
	var t = ns.t;
	var hideNative = ns.hideNative;
	var ICON_CHEV = ns.ICON_CHEV;
	var ICON_X = ns.ICON_X;
	var ICON_SEARCH = ns.ICON_SEARCH;

	FluteSel.prototype._readOptionsFromSelect = function () {
		var rich = this.manager.collectRichOptions(this.select);
		if (rich.length) {
			this.options = rich;
			return;
		}
		this.options = [];
		var self = this;
		qsa(this.select, 'option').forEach(function (opt) {
			if (opt.value === '') return;
			self.options.push({
				value: opt.value,
				label: (opt.textContent || '').trim(),
				disabled: !!opt.disabled,
			});
		});
	};

	FluteSel.prototype._build = function () {
		var select = this.select;
		select.classList.add('flute-sel__native');
		select.tabIndex = -1;
		select.setAttribute('aria-hidden', 'true');

		// Required on a non-focusable control triggers "invalid form control"
		// on a natively validated submit: there the trigger carries it. A novalidate
		// form keeps it, so the form's own check reports the field like any other.
		if (select.required && !(select.form && select.form.noValidate)) {
			select.required = false;
			select.dataset.wasRequired = '1';
			this.required = true;
		}

		var root = el('div', 'flute-sel');
		if (this.multiple) root.classList.add('flute-sel--multi');
		if (this.disabled) root.classList.add('is-disabled');

		// A div, not a <button> — avoids UA button { text-align:center } centering the value.
		var trigger = el('div', 'flute-sel__trigger');
		trigger.setAttribute('role', 'combobox');
		trigger.tabIndex = 0;
		trigger.setAttribute('aria-haspopup', 'listbox');
		trigger.setAttribute('aria-expanded', 'false');
		if (this.required) trigger.setAttribute('aria-required', 'true');
		if (select.id) {
			trigger.id = select.id + '-trigger';
			var escId =
				window.CSS && CSS.escape
					? CSS.escape(select.id)
					: String(select.id).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
			// A rebuilt control finds its label already pointed at the old trigger.
			var lab = document.querySelector('label[for="' + escId + '"], label[for="' + escId + '-trigger"]');
			// `for` does not name a div: the combobox takes its name through aria-labelledby; the hidden native select keeps the same name.
			if (lab) {
				lab.setAttribute('for', trigger.id);
				if (!lab.id) lab.id = select.id + '-label';
				trigger.setAttribute('aria-labelledby', lab.id);
				select.setAttribute('aria-labelledby', lab.id);
			}
		}
		if (!trigger.hasAttribute('aria-labelledby') && select.getAttribute('aria-label')) {
			trigger.setAttribute('aria-label', String(select.getAttribute('aria-label')));
		}

		var label = el('span', 'flute-sel__label flute-sel__label--empty');
		var tags = el('span', 'flute-sel__tags');
		tags.hidden = true;
		var clear = el('span', 'flute-sel__clear', ICON_X);
		clear.setAttribute('role', 'button');
		clear.tabIndex = -1;
		clear.hidden = true;
		clear.setAttribute('aria-label', t('def.clear', 'Clear'));
		var chev = el('span', 'flute-sel__chev', ICON_CHEV);

		trigger.appendChild(tags);
		trigger.appendChild(label);
		trigger.appendChild(clear);
		trigger.appendChild(chev);

		// Keep native <select> in-form for submit; UI sits after it.
		hideNative(select);
		// A swap's attribute settle (or a morph) rewrites class/style to the server's
		// after we mounted, which shows the native box next to ours: hide it again.
		if (window.MutationObserver) {
			this._guard = new MutationObserver(function () {
				if (!select.classList.contains('flute-sel__native') || select.style.opacity !== '0') hideNative(select);
			});
			this._guard.observe(select, { attributes: true, attributeFilter: ['class', 'style'] });
		}
		select.insertAdjacentElement('afterend', root);
		root.appendChild(trigger);

		var drop = el('div', 'flute-sel__drop');
		drop.hidden = true;
		drop.id = 'flute-sel-' + ++FluteSel.seq;
		drop.setAttribute('role', 'listbox');
		trigger.setAttribute('aria-controls', drop.id);
		// Native Popover API → top layer above admin modals/sidebars (z-index 100k+).
		drop.setAttribute('popover', 'manual');
		if (this.multiple) drop.setAttribute('aria-multiselectable', 'true');

		var searchWrap = el('div', 'flute-sel__search');
		searchWrap.hidden = !this.searchable;
		var searchIcon = el('span', 'flute-sel__search-icon', ICON_SEARCH);
		var search = el('input', 'flute-sel__search-input');
		search.type = 'search';
		search.autocomplete = 'off';
		search.placeholder = t('def.search', 'Search…');
		searchWrap.appendChild(searchIcon);
		searchWrap.appendChild(search);

		var list = el('div', 'flute-sel__list');
		var empty = el('div', 'flute-sel__empty', t('def.no_results', 'No results'));
		empty.hidden = true;

		drop.appendChild(searchWrap);
		drop.appendChild(list);
		drop.appendChild(empty);
		// Portal to body for fixed coords; popover=manual stacks above surfaces.
		this._themeDrop(drop, true);
		document.body.appendChild(drop);

		this.root = root;
		this.trigger = trigger;
		this.labelEl = label;
		this.tagsEl = tags;
		this.clearBtn = clear;
		this.drop = drop;
		this.searchWrap = searchWrap;
		this.search = search;
		this.list = list;
		this.empty = empty;

		this._themeDrop(drop, true);
	};

	FluteSel.prototype._bind = function () {
		var self = this;

		this.trigger.addEventListener('click', function (e) {
			if (self.disabled) return;
			var target = /** @type {Element} */ (e.target);
			if (target.closest && target.closest('.flute-sel__clear')) return;
			e.preventDefault();
			self.toggle();
		});

		this.clearBtn.addEventListener('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			if (self.disabled) return;
			self.clear();
		});

		this.search.addEventListener('input', function () {
			self.filter = self.search.value || '';
			self.highlight = 0;
			if (self.async) {
				self.asyncPage = 1;
				self.asyncDone = false;
				clearTimeout(/** @type {number | undefined} */ (self._debounce));
				self._debounce = setTimeout(function () {
					self._loadAsync(self.filter);
				}, 280);
			} else {
				self._renderList();
			}
		});

		this.search.addEventListener('keydown', function (e) {
			self._onKey(e);
		});

		this.trigger.addEventListener('keydown', function (e) {
			if (self.disabled || e.altKey || e.ctrlKey || e.metaKey) return;
			var printable = e.key.length === 1 && e.key !== ' ';
			if (!self.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ')) {
				e.preventDefault();
				self.show(true);
			} else if (printable && self.searchable) {
				e.preventDefault();
				if (!self.open) self.show(true);
				self.search.value += e.key;
				self.search.dispatchEvent(new Event('input'));
			} else if (printable) {
				if (!self.open) self.show(true);
				self._typeahead(e.key);
			} else if (self.open) {
				self._onKey(e);
			}
		});

		// Clicking a row must not pull focus out of the search box (or off the trigger).
		this.list.addEventListener('mousedown', function (e) {
			e.preventDefault();
		});
		// Same-coordinate mousemoves are ignored: Chrome fakes one after a scroll and would undo keyboard scrolling.
		var lastX = -1,
			lastY = -1;
		this.list.addEventListener('pointermove', function (e) {
			if (e.clientX === lastX && e.clientY === lastY) return;
			lastX = e.clientX;
			lastY = e.clientY;
			var target = /** @type {Element | null} */ (e.target);
			var item = /** @type {HTMLElement | null} */ (target && target.closest && target.closest('.flute-sel__option'));
			var idx = item ? Number(item.dataset.idx) : -1;
			if (idx >= 0 && idx !== self.highlight) {
				self.highlight = idx;
				self._paintHighlight(true);
			}
		});

		this.list.addEventListener('scroll', function () {
			if (!self.async || self.asyncLoading || self.asyncDone) return;
			if (self.list.scrollTop + self.list.clientHeight >= self.list.scrollHeight - 40) {
				self._loadAsync(self.filter, true);
			}
		});

		this._onDoc = function (e) {
			if (!self.open) return;
			var target = /** @type {Node | null} */ (e.target);
			if (self.root.contains(target) || self.drop.contains(target)) return;
			self.hide();
		};
		this._onReposition = function () {
			if (self.open) self._place();
		};
		// Esc while focus sits elsewhere (the field was rebuilt under an open list and
		// focus fell to <body>) still closes the list and brings focus back.
		this._onDocKey = function (e) {
			if (e.key !== 'Escape' || !self.open) return;
			var target = /** @type {Node | null} */ (e.target);
			if (self.root.contains(target) || self.drop.contains(target)) return;
			e.preventDefault();
			e.stopPropagation();
			self.hide();
			self._focusTrigger();
		};

		// External scripts / HTMX may flip value on the native select.
		this._onNativeChange = function () {
			if (self.select._dispatchingSyntheticChange) return;
			self._readOptionsFromSelect();
			self.disabled = !!self.select.disabled;
			self._paint();
			if (self.open) self._renderList();
		};
		this.select.addEventListener('change', this._onNativeChange);

		// Form submit: re-apply required when value missing so the browser
		// shows a message on our focusable trigger instead of a hidden control.
		this._onFormSubmit = function (e) {
			if (!self.required || self.disabled || self.select.required) return;
			if (self._selectedValues().length) return;
			e.preventDefault();
			self.trigger.focus();
			self.root.classList.add('is-invalid');
			if (!self.open) self.show();
		};
		if (this.select.form) {
			this.select.form.addEventListener('submit', this._onFormSubmit, true);
		}
	};

})();
