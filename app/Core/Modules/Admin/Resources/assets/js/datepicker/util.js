// @ts-check
'use strict';

// Admin datepicker: icons, locale strings, value parsing and formatting, DOM helpers.
(function () {
	var ICONS = {
		prev:
			'<svg width="16" height="16" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M165.66,202.34a8,8,0,0,1-11.32,11.32l-80-80a8,8,0,0,1,0-11.32l80-80a8,8,0,0,1,11.32,11.32L91.31,128Z"/></svg>',
		next:
			'<svg width="16" height="16" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M181.66,133.66l-80,80a8,8,0,0,1-11.32-11.32L164.69,128,90.34,53.66a8,8,0,0,1,11.32-11.32l80,80A8,8,0,0,1,181.66,133.66Z"/></svg>',
		minus:
			'<svg width="12" height="12" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M224,128a8,8,0,0,1-8,8H40a8,8,0,0,1,0-16H216A8,8,0,0,1,224,128Z"/></svg>',
		plus:
			'<svg width="12" height="12" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M224,128a8,8,0,0,1-8,8H136v80a8,8,0,0,1-16,0V136H40a8,8,0,0,1,0-16h80V40a8,8,0,0,1,16,0v80h80A8,8,0,0,1,224,128Z"/></svg>',
	};

	// Fallbacks when Intl is incomplete (old engines).
	/** @type {Record<string, { months: string[], monthsShort: string[], weekdaysMin: string[] }>} */
	var FALLBACK = {
		en: {
			months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
			monthsShort: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
			weekdaysMin: ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'],
		},
		ru: {
			months: ['январь', 'февраль', 'март', 'апрель', 'май', 'июнь', 'июль', 'август', 'сентябрь', 'октябрь', 'ноябрь', 'декабрь'],
			monthsShort: ['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'],
			weekdaysMin: ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'],
		},
	};

	function langCode() {
		return (document.documentElement.getAttribute('lang') || 'en').toLowerCase().replace('_', '-');
	}

	/** @param {string} code */
	function shortLang(code) {
		return code.split('-')[0];
	}

	/** @returns {AdminDatepickerLocale} */
	function buildLocale() {
		var code = langCode();
		var base = shortLang(code);
		var fb = FALLBACK[base] || FALLBACK.en;
		var months = fb.months.slice();
		var monthsShort = fb.monthsShort.slice();
		var weekdaysMin = fb.weekdaysMin.slice();

		try {
			if (typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
				var longFmt = new Intl.DateTimeFormat(code, { month: 'long' });
				var shortFmt = new Intl.DateTimeFormat(code, { month: 'short' });
				var dayFmt = new Intl.DateTimeFormat(code, { weekday: 'short' });
				for (var m = 0; m < 12; m++) {
					var probe = new Date(2020, m, 1);
					months[m] = longFmt.format(probe);
					monthsShort[m] = shortFmt.format(probe);
				}
				// Monday-first weekday labels: 2020-01-06 was Monday.
				var mon = new Date(2020, 0, 6);
				for (var d = 0; d < 7; d++) {
					var wd = new Date(mon);
					wd.setDate(mon.getDate() + d);
					weekdaysMin[d] = dayFmt.format(wd);
				}
			}
		} catch (e) {
		}

		return {
			code: code,
			months: months,
			monthsShort: monthsShort,
			weekdaysMin: weekdaysMin,
			weekStart: 1, // Monday — admin default
			done: uiString('done', base),
			prev: uiString('prev', base),
			next: uiString('next', base),
			hour: uiString('hour', base),
			minute: uiString('minute', base),
		};
	}

	/**
	 * @param {string} key
	 * @param {string} base
	 */
	function uiString(key, base) {
		/** @type {Record<string, Record<string, string>>} */
		var map = {
			done: { en: 'Done', ru: 'Готово', uk: 'Готово', de: 'Fertig', fr: 'OK', es: 'Listo', pl: 'Gotowe', ja: '完了', zh: '完成', pt: 'OK', cs: 'Hotovo', sv: 'Klar', uz: 'Tayyor', bg: 'Готово', br: 'OK' },
			prev: { en: 'Previous', ru: 'Назад', uk: 'Назад', de: 'Zurück', fr: 'Précédent', es: 'Anterior', pl: 'Wstecz', ja: '前', zh: '上一步', pt: 'Anterior', cs: 'Zpět', sv: 'Föregående', uz: 'Oldingi', bg: 'Назад', br: 'Anterior' },
			next: { en: 'Next', ru: 'Вперёд', uk: 'Далі', de: 'Weiter', fr: 'Suivant', es: 'Siguiente', pl: 'Dalej', ja: '次', zh: '下一步', pt: 'Próximo', cs: 'Další', sv: 'Nästa', uz: 'Keyingi', bg: 'Напред', br: 'Próximo' },
			hour: { en: 'Hour', ru: 'Часы', uk: 'Години', de: 'Stunde', fr: 'Heure', es: 'Hora', pl: 'Godzina', ja: '時', zh: '时', pt: 'Hora', cs: 'Hodina', sv: 'Timme', uz: 'Soat', bg: 'Час', br: 'Hora' },
			minute: { en: 'Min', ru: 'Мин', uk: 'Хв', de: 'Min', fr: 'Min', es: 'Min', pl: 'Min', ja: '分', zh: '分', pt: 'Min', cs: 'Min', sv: 'Min', uz: 'Daq', bg: 'Мин', br: 'Min' },
		};
		var row = map[key] || {};
		return row[base] || row.en || key;
	}

	/** @param {string} s */
	function cap(s) {
		return s ? s.charAt(0).toUpperCase() + s.slice(1) : '';
	}

	/** @param {number|string} n */
	function pad(n) {
		n = parseInt(/** @type {string} */ (n), 10) || 0;
		return n < 10 ? '0' + n : String(n);
	}

	/**
	 * @param {string|null|undefined} str
	 * @param {boolean} enableTime
	 * @param {boolean} timeOnly
	 * @returns {Date|null}
	 */
	function parseValue(str, enableTime, timeOnly) {
		str = (str || '').trim();
		if (!str) return null;

		if (timeOnly) {
			var tm = str.match(/^(\d{1,2}):(\d{2})$/);
			if (!tm) return null;
			var d0 = new Date();
			d0.setHours(+tm[1], +tm[2], 0, 0);
			return d0;
		}

		var m = str.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2}))?$/);
		if (m) {
			return new Date(
				+m[1],
				+m[2] - 1,
				+m[3],
				enableTime ? +(m[4] || 0) : 0,
				enableTime ? +(m[5] || 0) : 0,
				0,
				0
			);
		}
		var t = Date.parse(str);
		if (!isNaN(t)) return new Date(t);
		return null;
	}

	/**
	 * @param {Date|null} d
	 * @param {boolean} enableTime
	 * @param {boolean} timeOnly
	 * @param {string} [joint]
	 */
	function formatCanonical(d, enableTime, timeOnly, joint) {
		if (!d) return '';
		if (timeOnly) return pad(d.getHours()) + ':' + pad(d.getMinutes());
		var s = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
		if (enableTime) s += (joint || ' ') + pad(d.getHours()) + ':' + pad(d.getMinutes());
		return s;
	}

	/**
	 * @param {Date|null} d
	 * @param {boolean} enableTime
	 * @param {boolean} timeOnly
	 * @param {AdminDatepickerLocale} loc
	 */
	function formatDisplay(d, enableTime, timeOnly, loc) {
		if (!d) return '';
		if (timeOnly) return pad(d.getHours()) + ':' + pad(d.getMinutes());
		var s;
		try {
			// Intl gives the grammatical form and order per language ("26 сентября 2026", "September 26, 2026").
			var parts = new Intl.DateTimeFormat(loc.code, { day: 'numeric', month: 'long', year: 'numeric' }).formatToParts(d);
			while (parts.length && parts[parts.length - 1].type === 'literal') parts.pop(); // ru: no trailing " г."
			s = parts.map(function (p) { return p.value; }).join('');
		} catch (e) {
			s = d.getDate() + ' ' + cap(loc.months[d.getMonth()]) + ' ' + d.getFullYear();
		}
		if (enableTime) s += ' · ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
		return s;
	}

	/**
	 * @param {Date|null} a
	 * @param {Date|null} b
	 */
	function sameDay(a, b) {
		return a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
	}

	/**
	 * @template {keyof HTMLElementTagNameMap} K
	 * @param {K} tag
	 * @param {string|null} [cls]
	 * @param {string|null} [html]
	 * @returns {HTMLElementTagNameMap[K]}
	 */
	function el(tag, cls, html) {
		var n = document.createElement(tag);
		if (cls) n.className = cls;
		if (html != null) n.innerHTML = html;
		return n;
	}

	function isMobile() {
		return window.matchMedia && window.matchMedia('(max-width: 640px)').matches;
	}

	window.__fluteAdminDatepicker = /** @type {AdminDatepickerNs} */ ({
		ICONS: ICONS,
		buildLocale: buildLocale,
		cap: cap,
		pad: pad,
		parseValue: parseValue,
		formatCanonical: formatCanonical,
		formatDisplay: formatDisplay,
		sameDay: sameDay,
		el: el,
		isMobile: isMobile,
	});
})();
