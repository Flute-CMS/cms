// @ts-check
'use strict';

/**
 * Flute admin datepicker (no flatpickr).
 *
 * Markup: [data-datepicker][data-datepicker-config] > .datepicker-field__input
 * API: window.initDatePickers(root?)
 */
// Chunks in datepicker/ load first (util, core, panel, view); this file binds them to the page.
(function () {
	var ns = /** @type {AdminDatepickerNs} */ (window.__fluteAdminDatepicker);
	var FluteDatePicker = ns.FluteDatePicker;

	/** @param {Element} node */
	function initOne(node) {
		var wrapper = /** @type {AdminDatepickerHost} */ (node);
		if (wrapper._fluteDp) return;
		if (!wrapper.isConnected) return;
		if (!wrapper.querySelector('.datepicker-field__input')) return;
		/** @type {AdminDatepickerConfig} */
		var config = {};
		try {
			config = JSON.parse(wrapper.dataset.datepickerConfig || '{}');
		} catch (e) {
			console.error('DatePicker: invalid config JSON', e);
		}
		wrapper._fluteDp = new FluteDatePicker(wrapper, config);
	}

	/** @param {Element} node */
	function destroyOne(node) {
		var wrapper = /** @type {AdminDatepickerHost} */ (node);
		if (wrapper._fluteDp) {
			try {
				wrapper._fluteDp.destroy();
			} catch (_) {}
			wrapper._fluteDp = null;
		}
	}

	/** @param {unknown} root */
	function initDatePickers(root) {
		var scope = root instanceof Element ? root : document;
		scope.querySelectorAll('[data-datepicker]').forEach(initOne);
	}

	/** @param {Element} el */
	function destroyDatePickers(el) {
		/** @type {Element[]} */
		var list = [];
		if (el.matches && el.matches('[data-datepicker]')) list.push(el);
		if (el.querySelectorAll) list.push.apply(list, Array.from(el.querySelectorAll('[data-datepicker]')));
		list.forEach(destroyOne);
	}

	window.initDatePickers = function (/** @type {ParentNode|undefined} */ root) {
		try {
			initDatePickers(root || document);
		} catch (e) {
			console.error('initDatePickers error:', e);
		}
	};

	function boot() {
		initDatePickers(document);
		document.body.addEventListener('htmx:beforeSwap', function (evt) {
			var detail = /** @type {CustomEvent<AdminHtmxDetail>} */ (evt).detail;
			var el = detail && detail.target;
			if (el) destroyDatePickers(el);
		});
		document.body.addEventListener('htmx:afterSettle', function (evt) {
			var detail = /** @type {CustomEvent<AdminHtmxDetail>} */ (evt).detail;
			var el = detail && detail.target;
			if (el) initDatePickers(el);
		});
		document.body.addEventListener('htmx:beforeCleanupElement', function (evt) {
			if (evt.target) destroyDatePickers(/** @type {Element} */ (evt.target));
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, { once: true });
	} else {
		boot();
	}
})();
