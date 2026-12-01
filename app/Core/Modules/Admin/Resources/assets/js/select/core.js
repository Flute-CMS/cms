// @ts-check
(function () {
	'use strict';

	var ns = (window.__fluteAdminSelect = window.__fluteAdminSelect || /** @type {FluteAdminSelectNs} */ ({}));

	/**
	 * @param {ParentNode} el
	 * @param {string} sel
	 */
	function qs(el, sel) {
		return el.querySelector(sel);
	}
	/** @type {FluteAdminSelectNs['qsa']} */
	var qsa = /** @param {ParentNode} el @param {string} sel */ function (el, sel) {
		return Array.prototype.slice.call(el.querySelectorAll(sel));
	};
	// Option markup also comes from search JSON: sanitized, sprite icons (<use>) kept; without DOMPurify only its text is left.
	/** @param {unknown} html */
	function cleanHtml(html) {
		var P = window.DOMPurify;
		if (P && P.sanitize) return P.sanitize(String(html), { ADD_TAGS: ['use'] });
		var box = document.createElement('div');
		box.textContent = new DOMParser().parseFromString(String(html), 'text/html').body.textContent.trim();
		return box.innerHTML;
	}
	/**
	 * @template {keyof HTMLElementTagNameMap} K
	 * @param {K} tag
	 * @param {string | null} [cls]
	 * @param {string | null} [html]
	 */
	function el(tag, cls, html) {
		var n = document.createElement(tag);
		if (cls) n.className = cls;
		if (html != null) n.innerHTML = html;
		return n;
	}

	var ICON_CHEV =
		'<svg width="12" height="12" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M213.66,101.66l-80,80a8,8,0,0,1-11.32,0l-80-80a8,8,0,0,1,11.32-11.32L128,164.69l74.34-74.35a8,8,0,0,1,11.32,11.32Z"/></svg>';
	var ICON_X =
		'<svg width="12" height="12" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M205.66,194.34a8,8,0,0,1-11.32,11.32L128,139.31,61.66,205.66a8,8,0,0,1-11.32-11.32L116.69,128,50.34,61.66A8,8,0,0,1,61.66,50.34L128,116.69l66.34-66.35a8,8,0,0,1,11.32,11.32L139.31,128Z"/></svg>';
	var ICON_SEARCH =
		'<svg width="14" height="14" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M229.66,218.34l-50.07-50.06a88.11,88.11,0,1,0-11.31,11.31l50.06,50.07a8,8,0,0,0,11.32-11.32ZM40,112a72,72,0,1,1,72,72A72.08,72.08,0,0,1,40,112Z"/></svg>';

	// Map def.* keys → FluteAdminL10n (shell injects translated strings server-side).
	/** @type {Record<string, string>} */
	var L10N_MAP = {
		'def.search': 'search',
		'def.clear': 'clear',
		'def.no_results': 'no_results',
		'def.loading': 'loading',
		'def.select_option': 'select_option',
		'def.add': 'add',
	};

	/**
	 * @param {string} key
	 * @param {string} [fallback]
	 * @returns {string}
	 */
	function t(key, fallback) {
		try {
			var l10n = window.FluteAdminL10n || {};
			var short = L10N_MAP[key] || (key.indexOf('.') >= 0 ? /** @type {string} */ (key.split('.').pop()) : key);
			if (l10n[short]) return l10n[short];
			if (l10n[key]) return l10n[key];
			if (typeof window.translate === 'function') {
				var v = translate(key);
				if (v && v !== key) return v;
			}
		} catch (e) {}
		return fallback || key;
	}

	/**
	 * @this {FluteAdminSel}
	 * @param {FluteAdminSelectEl} select
	 * @param {FluteAdminSelectManager} manager
	 */
	function FluteSel(select, manager) {
		this.select = select;
		this.manager = manager;
		this.open = false;
		this.highlight = -1;
		this.options = [];
		this.filter = '';
		this.asyncPage = 1;
		this.asyncLoading = false;
		this.asyncDone = false;
		this._debounce = null;
		this._silent = false;

		this.multiple = !!select.multiple;
		this.disabled = !!select.disabled;
		this.searchable = manager.getEnableSearch(select);
		this.clearable = manager.isAllowEmpty(select);
		this.placeholder = manager.resolvePlaceholder(select);
		this.async = select.dataset.mode === 'async';
		this.creatable = select.dataset.allowAdd === 'true';
		this.maxItems = parseInt(select.dataset.maxItems || '0', 10) || 0;
		this.required = !!select.required || select.dataset.wasRequired === '1';

		this._readOptionsFromSelect();
		this._build();
		this._bind();
		this._syncFromSelect();
		this._paint();

		if (this.async && select.dataset.preload === 'true') {
			this._loadAsync('');
		}
	}

	/** Above admin surface stack ($flute-z-surface 100001 / toast 100010). */
	FluteSel.DROP_Z = '100020';
	FluteSel.seq = 0;

	var NATIVE_HIDDEN =
		'position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;border:0!important;opacity:0!important;pointer-events:none!important';

	/** Visually hidden, still in the form for submit. */
	/** @param {HTMLSelectElement} select */
	function hideNative(select) {
		select.classList.add('flute-sel__native');
		select.style.cssText = NATIVE_HIDDEN;
	}

	ns.qs = qs;
	ns.qsa = qsa;
	ns.cleanHtml = cleanHtml;
	ns.el = el;
	ns.t = t;
	ns.hideNative = hideNative;
	ns.ICON_CHEV = ICON_CHEV;
	ns.ICON_X = ICON_X;
	ns.ICON_SEARCH = ICON_SEARCH;
	ns.FluteSel = /** @type {FluteAdminSelCtor} */ (/** @type {unknown} */ (FluteSel));
})();
