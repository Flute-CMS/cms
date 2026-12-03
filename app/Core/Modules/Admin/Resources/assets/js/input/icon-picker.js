// @ts-check
/**
 * Legacy `<x-fields.input type="icon">`: the preview and the magnifier button
 * open the shared icon picker (ui::partials.icon-picker, window.FluteIconPicker);
 * a key typed by hand still works and refreshes the preview.
 */
(function (global) {
	'use strict';

	var doc = global.document;

	if (!doc || global.__fluteLegacyIconInput) return;
	global.__fluteLegacyIconInput = true;

	try { global.localStorage.removeItem('iconCache'); } catch (e) { /* storage off */ }

	/** @param {Element} preview @param {string} svg */
	function paint(preview, svg) {
		var root = svg ? new DOMParser().parseFromString(svg, 'image/svg+xml').documentElement : null;
		preview.replaceChildren();
		if (root && root.nodeName.toLowerCase() === 'svg') preview.appendChild(doc.importNode(root, true));
	}

	/** @param {Element|null} box */
	function open(box) {
		var input = box && box.querySelector('input[data-icon-picker]');
		var preview = box && box.querySelector('.icon-input-preview');
		if (!(input instanceof HTMLInputElement) || input.readOnly || !global.FluteIconPicker) return;
		var field = input;
		var packs = [];
		try { packs = JSON.parse(input.getAttribute('data-icon-packs') || '[]'); } catch (e) { /* all packs */ }

		global.FluteIconPicker.pick({ current: field.value, packs: Array.isArray(packs) ? packs : [] }).then(function (icon) {
			if (!icon) return;
			field.value = icon.path;
			if (preview) paint(preview, icon.svg);
			field.dispatchEvent(new Event('input', { bubbles: true }));
			field.dispatchEvent(new Event('change', { bubbles: true }));
		});
	}

	var TRIGGER = '.icon-input-container .input__icon-picker-btn, .icon-input-container .icon-input-preview';

	doc.addEventListener('click', function (e) {
		var t = e.target instanceof Element ? e.target.closest(TRIGGER) : null;
		if (!t) return;
		e.preventDefault();
		open(t.closest('.icon-input-container'));
	});

	doc.addEventListener('keydown', function (e) {
		var t = e.target instanceof Element ? e.target.closest('.icon-input-preview') : null;
		if (!t || (e.key !== 'Enter' && e.key !== ' ')) return;
		e.preventDefault();
		open(t.closest('.icon-input-container'));
	});

	doc.addEventListener('change', function (e) {
		var input = e.target instanceof HTMLInputElement && e.target.hasAttribute('data-icon-picker') ? e.target : null;
		var preview = input && input.closest('.icon-input-container')?.querySelector('.icon-input-preview');
		if (!input || !preview || !global.FluteIconPicker) return;
		var target = preview;
		global.FluteIconPicker.svg(input.value.trim()).then(function (svg) { paint(target, svg); });
	});

	// input.js, tabs.js and modals.js still call this after swaps; delegation needs no setup.
	global.initIconPickers = function () {};
})(window);
