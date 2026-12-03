// @ts-check
(function () {
	'use strict';

	var ns = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect);
	var FluteSel = ns.FluteSel;
	var qsa = ns.qsa;
	var cleanHtml = ns.cleanHtml;
	var el = ns.el;
	var t = ns.t;
	var ICON_X = ns.ICON_X;

	FluteSel.prototype._paint = function () {
		var vals = this._selectedValues();
		var self = this;
		var has = vals.length > 0;

		// Keep disabled in sync with native (applyReactive may flip it).
		this.disabled = !!this.select.disabled || this.root.classList.contains('fs--disabled');
		this.clearBtn.hidden = !(this.clearable && has && !this.disabled);
		this.root.classList.toggle('is-disabled', this.disabled);
		this.trigger.tabIndex = this.disabled ? -1 : 0;
		this.trigger.setAttribute('aria-disabled', this.disabled ? 'true' : 'false');

		if (this.multiple) {
			this.tagsEl.hidden = !has;
			this.tagsEl.innerHTML = '';
			vals.forEach(function (v) {
				var meta = self._metaFor(v);
				var tag = el('span', 'flute-sel__tag');
				if (meta && (meta.itemHtml || meta.html)) {
					var rich = el('span', 'flute-sel__tag-rich');
					rich.innerHTML = cleanHtml(meta.itemHtml || meta.html);
					tag.appendChild(rich);
				} else {
					if (meta && meta.icon) tag.appendChild(self._iconNode(meta.icon));
					if (meta && meta.image) {
						var timg = el('img', 'flute-sel__tag-img');
						timg.src = meta.image;
						timg.alt = '';
						tag.appendChild(timg);
					}
					var tlab = el('span', 'flute-sel__tag-label');
					tlab.textContent = meta ? meta.label : v;
					tag.appendChild(tlab);
				}
				// span, not button — tags live inside the trigger <button>
				var x = el('span', 'flute-sel__tag-x', ICON_X);
				x.setAttribute('role', 'button');
				x.setAttribute('aria-label', t('def.clear', 'Clear'));
				x.addEventListener('click', function (e) {
					e.preventDefault();
					e.stopPropagation();
					if (self.disabled) return;
					self._choose({ value: v, label: meta ? meta.label : v });
				});
				tag.appendChild(x);
				self.tagsEl.appendChild(tag);
			});
			if (has) {
				// Clear text before hide so a forced-visible label never leaks
				// The placeholder next to chips (display:flex vs [hidden]).
				this.labelEl.textContent = '';
				this.labelEl.innerHTML = '';
				this.labelEl.classList.remove('flute-sel__label--empty', 'flute-sel__label--rich');
				this.labelEl.hidden = true;
			} else {
				this.labelEl.classList.add('flute-sel__label--empty');
				this.labelEl.classList.remove('flute-sel__label--rich');
				this.labelEl.textContent = this.placeholder;
				this.labelEl.hidden = false;
			}
		} else {
			this.tagsEl.hidden = true;
			this.labelEl.hidden = false;
			if (!has) {
				this.labelEl.classList.add('flute-sel__label--empty');
				this.labelEl.classList.remove('flute-sel__label--rich');
				this.labelEl.textContent = this.placeholder;
			} else {
				this.labelEl.classList.remove('flute-sel__label--empty');
				var meta = this._metaFor(vals[0]);
				var v0 = String(vals[0]);
				var opt = /** @type {HTMLOptionElement | null} */ (null);
				qsa(this.select, 'option').forEach(function (o) {
					if (o.value === v0) opt = o;
				});
				var richHtml = meta && (meta.itemHtml || meta.html);
				if (richHtml) {
					this.labelEl.classList.add('flute-sel__label--rich');
					this.labelEl.innerHTML = cleanHtml(richHtml);
				} else if (meta && (meta.icon || meta.image)) {
					this.labelEl.classList.add('flute-sel__label--rich');
					this.labelEl.innerHTML = '';
					if (meta.icon) this.labelEl.appendChild(this._iconNode(meta.icon));
					if (meta.image) {
						var limg = el('img', 'flute-sel__option-img');
						limg.src = meta.image;
						limg.alt = '';
						this.labelEl.appendChild(limg);
					}
					var span = el('span', 'flute-sel__option-label');
					span.textContent = meta.label || (opt ? (opt.textContent || '').trim() : v0);
					this.labelEl.appendChild(span);
				} else {
					this.labelEl.classList.remove('flute-sel__label--rich');
					this.labelEl.textContent = meta
						? meta.label
						: opt
							? (opt.textContent || '').trim()
							: v0;
				}
			}
			// The value ellipsizes in a narrow field; the full text stays on hover.
			this.labelEl.title = has ? (this.labelEl.textContent || '').trim() : '';
		}
	};

	FluteSel.prototype._emitChange = function () {
		if (this.manager._swapping) return;
		if (this.select._dispatchingSyntheticChange) return;
		this.select._dispatchingSyntheticChange = true;
		try {
			this.select.dispatchEvent(new Event('change', { bubbles: true }));
			var wrap = this.select.closest('.select-wrapper');
			if (wrap && wrap.hasAttribute('yoyo')) {
				wrap.dispatchEvent(new Event('change', { bubbles: true }));
			}
		} finally {
			this.select._dispatchingSyntheticChange = false;
		}
	};

	FluteSel.prototype.toggle = function () {
		if (this.open) this.hide();
		else this.show();
	};

	/** attrsOnly: skip the computed-token copy; it forces a style recalc per select during a swap. */
	FluteSel.prototype._themeDrop = function (drop, attrsOnly) {
		var node = drop || this.drop;
		if (!node) return;
		var shell =
			(this.root && this.root.closest && this.root.closest('.flute-shell, [data-flute-ui], .flute-ui')) ||
			document.querySelector('.flute-shell') ||
			document.documentElement;
		var theme =
			(shell && shell.getAttribute && shell.getAttribute('data-theme')) ||
			document.documentElement.getAttribute('data-theme') ||
			'dark';
		node.classList.add('flute-ui');
		node.setAttribute('data-flute-ui', '');
		node.setAttribute('data-theme', theme);
		// Mirror theme on the field root so light-solid tokens apply to trigger.
		if (this.root) this.root.setAttribute('data-theme', theme);
		if (attrsOnly) return;
		// Mirror key computed tokens in case host CSS order differs
		try {
			var cs = getComputedStyle(shell);
			[
				'--ui-color-surface',
				'--ui-color-surface-raised',
				'--ui-color-border',
				'--ui-color-border-strong',
				'--ui-color-text',
				'--ui-color-text-muted',
				'--ui-color-accent',
				'--ui-font-sans',
			].forEach(function (k) {
				var v = cs.getPropertyValue(k);
				if (v && v.trim()) node.style.setProperty(k, v.trim());
			});
		} catch (e) {}
	};

	FluteSel.prototype._showDropSurface = function () {
		var drop = this.drop;
		if (!drop) return;
		drop.removeAttribute('hidden');
		drop.setAttribute('data-open', 'true');
		if (!drop.hasAttribute('popover')) drop.setAttribute('popover', 'manual');
		if (typeof drop.showPopover === 'function') {
			try {
				// Already open → no-op; InvalidStateError if not in tree.
				if (!(drop.matches && drop.matches(':popover-open'))) drop.showPopover();
				return;
			} catch (e) {}
		}
		drop.style.display = 'flex';
	};

	FluteSel.prototype._hideDropSurface = function () {
		var drop = this.drop;
		if (!drop) return;
		drop.removeAttribute('data-open');
		if (typeof drop.hidePopover === 'function') {
			try {
				if (drop.matches && drop.matches(':popover-open')) drop.hidePopover();
			} catch (e) {}
		}
		drop.hidden = true;
		drop.style.display = '';
	};

	/** @param {boolean} [instant] opened from the keyboard: appear at once, no scale-in. */
	FluteSel.prototype.show = function (instant) {
		if (this.open || this.disabled) return;
		var self = this;
		if (this._hideTimer) {
			clearTimeout(this._hideTimer);
			this._hideTimer = null;
		}
		this.open = true;
		this.filter = '';
		this.search.value = '';
		this.highlight = 0;
		this.root.classList.add('is-open');
		this.trigger.setAttribute('aria-expanded', 'true');
		this._themeDrop(this.drop);
		// Ensure drop is on body (re-parent if something moved it)
		if (this.drop.parentNode !== document.body) {
			document.body.appendChild(this.drop);
		}
		this.drop.classList.remove('is-open', 'is-leaving');
		this.drop.classList.toggle('is-instant', !!instant);
		if (!this.multiple) {
			var current = String(this._selectedValues()[0] == null ? '' : this._selectedValues()[0]);
			var at = this._visibleOptions().findIndex(function (o) {
				return String(o.value) === current;
			});
			if (at > 0) this.highlight = at;
		}
		this._listRendered = false;
		this._showDropSurface();
		this._renderList();
		this._place();
		// Double rAF so transition runs from the closed keyframe
		requestAnimationFrame(function () {
			requestAnimationFrame(function () {
				if (!self.open) return;
				self.drop.classList.add('is-open');
				self._place();
			});
		});
		document.addEventListener('mousedown', this._onDoc, true);
		document.addEventListener('keydown', this._onDocKey, true);
		window.addEventListener('resize', this._onReposition);
		window.addEventListener('scroll', this._onReposition, true);
		if (this.searchable) {
			requestAnimationFrame(function () {
				self.search.focus();
			});
		}
		if (this.async && !this.options.length) this._loadAsync('');
	};

	FluteSel.prototype.hide = function () {
		if (!this.open) return;
		var self = this;
		this.open = false;
		this.root.classList.remove('is-open');
		this.trigger.setAttribute('aria-expanded', 'false');
		this.drop.classList.remove('is-open');
		this.drop.classList.add('is-leaving');
		document.removeEventListener('mousedown', this._onDoc, true);
		document.removeEventListener('keydown', this._onDocKey, true);
		window.removeEventListener('resize', this._onReposition);
		window.removeEventListener('scroll', this._onReposition, true);
		if (this._hideTimer) clearTimeout(this._hideTimer);
		var reduce =
			typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;
		var ms = reduce ? 0 : 140;
		this._hideTimer = setTimeout(function () {
			self._hideTimer = null;
			self.drop.classList.remove('is-leaving');
			self._hideDropSurface();
		}, ms);
	};

	FluteSel.prototype._place = function () {
		if (!this.open || !this.drop || !this.trigger) return;
		var r = this.trigger.getBoundingClientRect();
		var vw = window.innerWidth;
		// Re-measuring resets max-height for a moment, which would clamp the list's scroll.
		var scroll = this.list.scrollTop;
		var gap = 6;
		var maxW = Math.min(Math.max(480, r.width), vw - 16);
		var minW = Math.min(Math.max(r.width, 160), maxW);
		// Measure at the left edge so a previous position cannot squeeze it.
		this.drop.style.left = '0px';
		this.drop.style.maxHeight = '';
		this.drop.style.width = 'auto';
		this.drop.style.minWidth = Math.round(minW) + 'px';
		this.drop.style.maxWidth = Math.round(maxW) + 'px';
		var dw = this.drop.offsetWidth || minW;
		var dh = this.drop.offsetHeight || 240;
		var left = r.left + dw > vw - 8 ? r.right - dw : r.left;
		left = Math.max(8, Math.min(left, vw - dw - 8));
		var spaceBelow = window.innerHeight - r.bottom - gap - 8;
		var spaceAbove = r.top - gap - 8;
		// data-placement="top": a control at the bottom of its surface (a
		// composer toolbar) opens upward whenever the list fits there.
		var preferAbove = this.select.getAttribute('data-placement') === 'top' && dh <= spaceAbove;
		var above = preferAbove || (dh > spaceBelow && spaceAbove > spaceBelow);
		var room = above ? spaceAbove : spaceBelow;
		if (dh > room) {
			// Never cover the trigger: the list gets shorter and scrolls.
			this.drop.style.maxHeight = Math.max(120, Math.floor(room)) + 'px';
			dh = this.drop.offsetHeight;
		}
		var top = above ? Math.max(8, r.top - gap - dh) : r.bottom + gap;
		// The panel grows out of the edge it is anchored to, so the open
		// animation has to know which edge that is.
		this.drop.classList.toggle('is-above', above);
		if (this.list.scrollTop !== scroll) this.list.scrollTop = scroll;
		// Popover UA sets margin/inset — pin fixed under the trigger.
		this.drop.style.position = 'fixed';
		this.drop.style.inset = 'auto';
		this.drop.style.margin = '0';
		this.drop.style.zIndex = FluteSel.DROP_Z;
		this.drop.style.left = Math.round(left) + 'px';
		this.drop.style.top = Math.round(top) + 'px';
		this.drop.style.right = 'auto';
		this.drop.style.bottom = 'auto';
	};

})();
