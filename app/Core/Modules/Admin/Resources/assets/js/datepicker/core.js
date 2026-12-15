// @ts-check
'use strict';

// Admin datepicker: the picker instance — hidden value, visible display, open/close and placement.
(function () {
	var ns = /** @type {AdminDatepickerNs} */ (window.__fluteAdminDatepicker);
	var el = ns.el, buildLocale = ns.buildLocale, parseValue = ns.parseValue, formatCanonical = ns.formatCanonical, formatDisplay = ns.formatDisplay, isMobile = ns.isMobile;

	/**
	 * @this {AdminDatePicker}
	 * @param {HTMLElement} wrapper
	 * @param {AdminDatepickerConfig} config
	 */
	function FluteDatePicker(wrapper, config) {
		this.wrapper = wrapper;
		this.config = config || {};
		this.enableTime = !!this.config.enableTime;
		this.timeOnly = !!this.config.noCalendar;
		// `maxDate` (Y-m-d) stands in for a native input's `max`: later days are disabled.
		this.maxDate = this.config.maxDate ? parseValue(String(this.config.maxDate), false, false) : null;
		this.loc = buildLocale();
		this.mode = 'days';
		this.yearPage = 0;
		this.view = new Date();
		this.selected = null;
		this.open = false;
		this.panel = null;
		this.backdrop = null;

		this.input = /** @type {HTMLInputElement} */ (wrapper.querySelector('.datepicker-field__input'));
		if (!this.input) return;

		this.clearBtn = /** @type {HTMLElement|null} */ (wrapper.querySelector('.flute-date__clear, .datepicker-field__clear'));
		this.iconBtn = /** @type {HTMLElement|null} */ (wrapper.querySelector('.flute-date__icon, .datepicker-field__icon'));

		this.initial = this.input.value;
		this._buildDisplay();
		this._bind();
		this._loadFromInput();
		this._syncUI();
	}

	var proto = /** @type {AdminDatePicker} */ (FluteDatePicker.prototype);

	proto._buildDisplay = function () {
		var input = this.input;
		input.type = 'hidden';
		input.classList.add('flute-date__value');
		input.tabIndex = -1;

		var display = el('input', 'flute-field__control flute-date__display');
		display.type = 'text';
		display.readOnly = true;
		display.autocomplete = 'off';
		display.inputMode = 'none';
		if (input.placeholder) display.placeholder = input.placeholder;
		if (input.id) {
			display.id = input.id + '-display';
			var label = document.querySelector('label[for="' + input.id + '"]');
			if (label) label.setAttribute('for', display.id);
		}
		input.insertAdjacentElement('afterend', display);
		this.display = display;
	};

	proto._loadFromInput = function () {
		var d = parseValue(this.input.value, this.enableTime, this.timeOnly);
		this.selected = d;
		if (d) {
			this.view = new Date(d.getFullYear(), d.getMonth(), 1);
		} else {
			var now = new Date();
			this.view = new Date(now.getFullYear(), now.getMonth(), 1);
		}
	};

	proto._syncUI = function () {
		// `Y-m-d\TH:i` posts what a native datetime-local input would.
		var joint = String(this.config.dateFormat || '').indexOf('T') !== -1 ? 'T' : ' ';
		this.input.value = formatCanonical(this.selected, this.enableTime, this.timeOnly, joint);
		this.display.value = formatDisplay(this.selected, this.enableTime, this.timeOnly, this.loc);
		if (this.clearBtn) this.clearBtn.style.display = this.selected ? '' : 'none';
	};

	proto._emit = function () {
		this._syncUI();
		this.input.dispatchEvent(new Event('input', { bubbles: true }));
		this.input.dispatchEvent(new Event('change', { bubbles: true }));
	};

	proto._bind = function () {
		var self = this;

		/** @param {Event} [e] */
		function open(e) {
			if (e) {
				e.preventDefault();
				e.stopPropagation();
			}
			if (self.input.disabled) return;
			self.show();
		}

		// form.reset() leaves a hidden input as it is and empties the display: put the rendered value back.
		if (this.input.form) {
			this.input.form.addEventListener('reset', function () {
				setTimeout(function () {
					self.input.value = self.initial;
					self._loadFromInput();
					self._syncUI();
				}, 0);
			});
		}

		this.display.addEventListener('click', open);
		this.display.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
				e.preventDefault();
				self.show();
			}
		});

		if (this.iconBtn) this.iconBtn.addEventListener('click', open);

		if (this.clearBtn) {
			this.clearBtn.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				self.selected = null;
				self._emit();
				self.hide();
			});
		}

		this._onDoc = function (e) {
			if (!self.open) return;
			var target = /** @type {Node|null} */ (e.target);
			if (self.panel && self.panel.contains(target)) return;
			if (self.backdrop && self.backdrop.contains(target)) return;
			if (self.wrapper.contains(target)) return;
			self.hide();
		};
		this._onKey = function (e) {
			// The Esc that closes the picker must not also close the popover or modal under it.
			if (e.key === 'Escape' && self.open) {
				e.preventDefault();
				e.stopPropagation();
				self.hide();
			}
		};
		this._onScroll = function () {
			if (self.open && !isMobile()) self._place();
		};
		this._onMq = function () {
			if (self.open) {
				self._applyMobileClass();
				self._place();
			}
		};
	};

	proto._applyMobileClass = function () {
		if (!this.panel) return;
		this.panel.classList.toggle('is-mobile', isMobile());
		if (this.backdrop) this.backdrop.classList.toggle('is-mobile', isMobile());
	};

	proto.show = function () {
		if (this.open) return;
		this.loc = buildLocale(); // refresh if lang changed
		this._loadFromInput();
		if (!this.panel) this._buildPanel();
		this.mode = this.timeOnly ? 'time' : 'days';
		this.yearPage = Math.floor(this.view.getFullYear() / 12) * 12;
		this.open = true;

		if (isMobile()) {
			this.backdrop = el('div', 'flute-dp-backdrop is-mobile');
			document.body.appendChild(this.backdrop);
			var self = this;
			this.backdrop.addEventListener('click', function () {
				self.hide();
			});
		}

		var panel = /** @type {HTMLElement} */ (this.panel);
		document.body.appendChild(panel);
		this._applyMobileClass();
		this._render();
		this._place();
		panel.classList.remove('is-leaving');
		panel.classList.add('is-open');
		document.addEventListener('mousedown', this._onDoc, true);
		document.addEventListener('keydown', this._onKey, true);
		window.addEventListener('resize', this._onMq);
		window.addEventListener('scroll', this._onScroll, true);
		document.documentElement.classList.add('flute-dp-open');
	};

	proto.hide = function () {
		if (!this.open) return;
		this.open = false;
		if (this.panel) {
			// Fade out (--dur-1, 0 under reduced motion), then detach — unless it
			// was reopened meanwhile.
			var panel = this.panel;
			var self = this;
			var ms = parseFloat(getComputedStyle(panel).getPropertyValue('--dur-1')) || 0;
			panel.classList.remove('is-open');
			panel.classList.add('is-leaving');
			setTimeout(function () {
				panel.classList.remove('is-leaving', 'is-mobile');
				if (!self.open && panel.parentNode) panel.parentNode.removeChild(panel);
			}, ms);
		}
		if (this.backdrop && this.backdrop.parentNode) {
			this.backdrop.parentNode.removeChild(this.backdrop);
		}
		this.backdrop = null;
		document.removeEventListener('mousedown', this._onDoc, true);
		document.removeEventListener('keydown', this._onKey, true);
		window.removeEventListener('resize', this._onMq);
		window.removeEventListener('scroll', this._onScroll, true);
		document.documentElement.classList.remove('flute-dp-open');
	};

	proto.destroy = function () {
		this.hide();
		if (this.display && this.display.parentNode) this.display.parentNode.removeChild(this.display);
		if (this.input) {
			this.input.type = 'text';
			this.input.classList.remove('flute-date__value');
			this.input.tabIndex = 0;
			if (this.display && this.display.id && this.input.id) {
				var label = document.querySelector('label[for="' + this.display.id + '"]');
				if (label) label.setAttribute('for', this.input.id);
			}
		}
		if (this.panel && this.panel.parentNode) this.panel.parentNode.removeChild(this.panel);
		this.panel = null;
	};

	proto._place = function () {
		if (!this.panel || !this.display) return;
		if (isMobile()) {
			this.panel.style.left = '';
			this.panel.style.top = '';
			this.panel.style.right = '';
			this.panel.style.bottom = '';
			return;
		}
		var r = this.display.getBoundingClientRect();
		var pw = this.panel.offsetWidth || 308;
		var ph = this.panel.offsetHeight || 340;
		var left = Math.min(Math.max(8, r.left), window.innerWidth - pw - 8);
		var top = r.bottom + 6;
		var above = top + ph > window.innerHeight - 8 && r.top - 6 - ph > 8;
		if (above) {
			top = r.top - ph - 6;
		}
		this.panel.classList.toggle('is-above', above);
		this.panel.style.left = left + 'px';
		this.panel.style.top = Math.max(8, top) + 'px';
	};

	ns.FluteDatePicker = /** @type {AdminDatePickerCtor} */ (/** @type {unknown} */ (FluteDatePicker));
})();
