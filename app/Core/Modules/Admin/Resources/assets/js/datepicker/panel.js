// @ts-check
'use strict';

// Admin datepicker: the floating panel — month/year header and the time row.
(function () {
	var ns = /** @type {AdminDatepickerNs} */ (window.__fluteAdminDatepicker);
	var ICONS = ns.ICONS, el = ns.el, pad = ns.pad;
	var proto = ns.FluteDatePicker.prototype;

	proto._buildPanel = function () {
		var self = this;
		var panel = el('div', 'flute-dp');
		panel.setAttribute('role', 'dialog');
		panel.setAttribute('aria-modal', 'true');

		if (!this.timeOnly) {
			var head = el('div', 'flute-dp__head');
			var prev = el('button', 'flute-dp__nav', ICONS.prev);
			prev.type = 'button';
			prev.setAttribute('aria-label', this.loc.prev);
			var next = el('button', 'flute-dp__nav', ICONS.next);
			next.type = 'button';
			next.setAttribute('aria-label', this.loc.next);

			var title = el('div', 'flute-dp__title');
			var monthBtn = el('button', 'flute-dp__title-month');
			monthBtn.type = 'button';
			var yearBtn = el('button', 'flute-dp__title-year');
			yearBtn.type = 'button';
			title.appendChild(monthBtn);
			title.appendChild(yearBtn);

			head.appendChild(prev);
			head.appendChild(title);
			head.appendChild(next);
			panel.appendChild(head);

			this._prev = prev;
			this._next = next;
			this._monthBtn = monthBtn;
			this._yearBtn = yearBtn;

			prev.addEventListener('click', function (e) {
				e.preventDefault();
				self._step(-1);
			});
			next.addEventListener('click', function (e) {
				e.preventDefault();
				self._step(1);
			});
			monthBtn.addEventListener('click', function (e) {
				e.preventDefault();
				if (self.mode === 'days') self._setMode('months');
				else if (self.mode === 'months') self._setMode('days');
				else self._setMode('months');
			});
			yearBtn.addEventListener('click', function (e) {
				e.preventDefault();
				if (self.mode === 'years') self._setMode('months');
				else self._setMode('years');
			});
		}

		var body = el('div', 'flute-dp__body');
		panel.appendChild(body);
		this._body = body;

		if (this.enableTime || this.timeOnly) {
			var time = el('div', 'flute-dp__time');
			var fields = el('div', 'flute-dp__time-fields');

			var hourWrap = el('div', 'flute-dp__spin');
			var hourDown = el('button', 'flute-dp__spin-btn', ICONS.minus);
			hourDown.type = 'button';
			hourDown.setAttribute('aria-label', this.loc.hour + ' −');
			var hour = el('input', 'flute-dp__time-input');
			hour.type = 'text';
			hour.inputMode = 'numeric';
			hour.pattern = '[0-9]*';
			hour.maxLength = 2;
			hour.setAttribute('aria-label', this.loc.hour);
			var hourUp = el('button', 'flute-dp__spin-btn', ICONS.plus);
			hourUp.type = 'button';
			hourUp.setAttribute('aria-label', this.loc.hour + ' +');
			hourWrap.appendChild(hourDown);
			hourWrap.appendChild(hour);
			hourWrap.appendChild(hourUp);

			var sep = el('span', 'flute-dp__time-sep', ':');

			var minWrap = el('div', 'flute-dp__spin');
			var minDown = el('button', 'flute-dp__spin-btn', ICONS.minus);
			minDown.type = 'button';
			minDown.setAttribute('aria-label', this.loc.minute + ' −');
			var minute = el('input', 'flute-dp__time-input');
			minute.type = 'text';
			minute.inputMode = 'numeric';
			minute.pattern = '[0-9]*';
			minute.maxLength = 2;
			minute.setAttribute('aria-label', this.loc.minute);
			var minUp = el('button', 'flute-dp__spin-btn', ICONS.plus);
			minUp.type = 'button';
			minUp.setAttribute('aria-label', this.loc.minute + ' +');
			minWrap.appendChild(minDown);
			minWrap.appendChild(minute);
			minWrap.appendChild(minUp);

			fields.appendChild(hourWrap);
			fields.appendChild(sep);
			fields.appendChild(minWrap);
			time.appendChild(fields);

			if (this.enableTime && !this.timeOnly) {
				var done = el('button', 'flute-dp__done', this.loc.done);
				done.type = 'button';
				done.addEventListener('click', function (e) {
					e.preventDefault();
					self._applyTimeFromInputs();
					self.hide();
				});
				time.appendChild(done);
			}

			panel.appendChild(time);
			this._hour = hour;
			this._minute = minute;
			this._timeRow = time;

			/**
			 * @param {'h'|'m'} which
			 * @param {number} delta
			 */
			function nudge(which, delta) {
				self._applyTimeFromInputs();
				var base = self.selected || self._unsetTime();
				var h = base.getHours();
				var mi = base.getMinutes();
				if (which === 'h') h = (h + delta + 24) % 24;
				else mi = (mi + delta + 60) % 60;
				self._setTime(h, mi);
				self._fillTimeInputs();
			}

			hourUp.addEventListener('click', function (e) {
				e.preventDefault();
				nudge('h', 1);
			});
			hourDown.addEventListener('click', function (e) {
				e.preventDefault();
				nudge('h', -1);
			});
			minUp.addEventListener('click', function (e) {
				e.preventDefault();
				nudge('m', 1);
			});
			minDown.addEventListener('click', function (e) {
				e.preventDefault();
				nudge('m', -1);
			});

			hour.addEventListener('change', function () {
				self._applyTimeFromInputs();
			});
			minute.addEventListener('change', function () {
				self._applyTimeFromInputs();
			});
			hour.addEventListener('blur', function () {
				self._applyTimeFromInputs();
				self._fillTimeInputs();
			});
			minute.addEventListener('blur', function () {
				self._applyTimeFromInputs();
				self._fillTimeInputs();
			});
		}

		this.panel = panel;
	};

	/** The time a day gets before one is typed: the field's own (`defaultTime`, "23:59" for an end), else the next full hour. A time-only field starts from now. */
	proto._unsetTime = function () {
		var d = new Date();
		if (this.timeOnly) return d;
		var own = /^(\d{1,2}):(\d{2})$/.exec(String(this.config.defaultTime || ''));
		if (own) d.setHours(+own[1], +own[2], 0, 0);
		else d.setHours(Math.min(23, d.getHours() + 1), 0, 0, 0);
		return d;
	};

	proto._fillTimeInputs = function () {
		if (!this._hour || !this._minute) return;
		var src = this.selected || this._unsetTime();
		this._hour.value = pad(src.getHours());
		this._minute.value = pad(src.getMinutes());
	};

	proto._setTime = function (h, m) {
		h = Math.min(23, Math.max(0, h | 0));
		m = Math.min(59, Math.max(0, m | 0));
		if (this.timeOnly) {
			var t = new Date();
			t.setHours(h, m, 0, 0);
			this.selected = t;
		} else if (this.selected) {
			this.selected = new Date(
				this.selected.getFullYear(),
				this.selected.getMonth(),
				this.selected.getDate(),
				h,
				m,
				0,
				0
			);
		} else {
			var n = new Date();
			this.selected = new Date(n.getFullYear(), n.getMonth(), n.getDate(), h, m, 0, 0);
			this.view = new Date(n.getFullYear(), n.getMonth(), 1);
		}
		this._emit();
	};

	proto._applyTimeFromInputs = function () {
		if (!this._hour || !this._minute) return;
		var h = parseInt(String(this._hour.value).replace(/\D/g, ''), 10);
		var m = parseInt(String(this._minute.value).replace(/\D/g, ''), 10);
		if (isNaN(h)) h = 0;
		if (isNaN(m)) m = 0;
		this._setTime(h, m);
	};
})();
