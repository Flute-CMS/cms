// @ts-check
'use strict';

// Admin datepicker: day, month and year grids.
(function () {
	var ns = /** @type {AdminDatepickerNs} */ (window.__fluteAdminDatepicker);
	var el = ns.el, cap = ns.cap, sameDay = ns.sameDay;
	var proto = ns.FluteDatePicker.prototype;

	proto._setMode = function (mode) {
		this.mode = mode;
		if (mode === 'years') {
			this.yearPage = Math.floor(this.view.getFullYear() / 12) * 12;
		}
		this._render();
		this._place();
	};

	proto._step = function (delta) {
		if (this.mode === 'days') {
			this.view = new Date(this.view.getFullYear(), this.view.getMonth() + delta, 1);
		} else if (this.mode === 'months') {
			this.view = new Date(this.view.getFullYear() + delta, this.view.getMonth(), 1);
		} else {
			this.yearPage += delta * 12;
		}
		this._render();
	};

	proto._render = function () {
		if (!this.panel) return;
		var self = this;
		var loc = this.loc;
		var y = this.view.getFullYear();
		var m = this.view.getMonth();

		if (this._monthBtn && this._yearBtn) {
			if (this.mode === 'days') {
				this._monthBtn.hidden = false;
				this._yearBtn.hidden = false;
				this._monthBtn.textContent = cap(loc.months[m]);
				this._yearBtn.textContent = String(y);
			} else if (this.mode === 'months') {
				this._monthBtn.hidden = true;
				this._yearBtn.hidden = false;
				this._yearBtn.textContent = String(y);
			} else {
				this._monthBtn.hidden = true;
				this._yearBtn.hidden = false;
				this._yearBtn.textContent = this.yearPage + '–' + (this.yearPage + 11);
			}
		}

		this.panel.dataset.mode = this.mode;
		this._body.innerHTML = '';

		if (this.mode === 'days' && !this.timeOnly) {
			var week = el('div', 'flute-dp__weekdays');
			for (var i = 0; i < 7; i++) {
				week.appendChild(el('span', 'flute-dp__wd', loc.weekdaysMin[i]));
			}
			this._body.appendChild(week);

			var grid = el('div', 'flute-dp__days');
			var first = new Date(y, m, 1);
			var startPad = (first.getDay() + 6) % 7; // Mon-first
			var daysInMonth = new Date(y, m + 1, 0).getDate();
			var prevDays = new Date(y, m, 0).getDate();
			var today = new Date();
			var total = Math.ceil((startPad + daysInMonth) / 7) * 7;

			for (var cell = 0; cell < total; cell++) {
				var dayNum;
				var cellDate;
				var cls = 'flute-dp__day';
				if (cell < startPad) {
					dayNum = prevDays - startPad + cell + 1;
					cellDate = new Date(y, m - 1, dayNum);
					cls += ' is-outside';
				} else if (cell >= startPad + daysInMonth) {
					dayNum = cell - startPad - daysInMonth + 1;
					cellDate = new Date(y, m + 1, dayNum);
					cls += ' is-outside';
				} else {
					dayNum = cell - startPad + 1;
					cellDate = new Date(y, m, dayNum);
				}
				if (sameDay(cellDate, today)) cls += ' is-today';
				if (this.selected && sameDay(cellDate, this.selected)) cls += ' is-selected';

				var btn = el('button', cls, String(dayNum));
				btn.type = 'button';
				if (this.maxDate && cellDate > this.maxDate) btn.disabled = true;
				(function (date) {
					btn.addEventListener('click', function (e) {
						e.preventDefault();
						var h = 0;
						var mi = 0;
						if (self.enableTime) {
							if (self.selected) {
								h = self.selected.getHours();
								mi = self.selected.getMinutes();
							} else if (self._hour && self._minute) {
								h = parseInt(self._hour.value, 10) || 0;
								mi = parseInt(self._minute.value, 10) || 0;
							}
						}
						self.selected = new Date(date.getFullYear(), date.getMonth(), date.getDate(), h, mi, 0, 0);
						self.view = new Date(date.getFullYear(), date.getMonth(), 1);
						self._emit();
						self._fillTimeInputs();
						if (!self.enableTime) self.hide();
						else self._render();
					});
				})(cellDate);
				grid.appendChild(btn);
			}
			this._body.appendChild(grid);
		} else if (this.mode === 'months') {
			var months = el('div', 'flute-dp__grid flute-dp__grid--months');
			loc.monthsShort.forEach(function (label, i) {
				var b = el('button', 'flute-dp__cell', cap(label));
				b.type = 'button';
				b.title = cap(loc.months[i]);
				if (i === m) b.classList.add('is-selected');
				var now = new Date();
				if (i === now.getMonth() && y === now.getFullYear()) b.classList.add('is-today');
				b.addEventListener('click', function (e) {
					e.preventDefault();
					self.view = new Date(y, i, 1);
					self._setMode('days');
				});
				months.appendChild(b);
			});
			this._body.appendChild(months);
		} else if (this.mode === 'years') {
			var years = el('div', 'flute-dp__grid flute-dp__grid--years');
			var nowY = new Date().getFullYear();
			for (var yy = this.yearPage; yy < this.yearPage + 12; yy++) {
				(function (year) {
					var b = el('button', 'flute-dp__cell flute-dp__cell--year', String(year));
					b.type = 'button';
					if (year === y) b.classList.add('is-selected');
					if (year === nowY) b.classList.add('is-today');
					b.addEventListener('click', function (e) {
						e.preventDefault();
						self.view = new Date(year, self.view.getMonth(), 1);
						self._setMode('months');
					});
					years.appendChild(b);
				})(yy);
			}
			this._body.appendChild(years);
		}

		if (this._timeRow) {
			this._timeRow.hidden = this.mode !== 'days' && this.mode !== 'time';
			this._fillTimeInputs();
		}
	};
})();
