// @ts-check
(function () {
	'use strict';

	var ns = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect);
	var FluteSel = ns.FluteSel;
	var qsa = ns.qsa;
	var t = ns.t;

	/** @this {FluteAdminSelectManager} */
	function createManager() {
		this.instances = new Map();
		this._swapping = false;
	}
	var SelectManager = /** @type {{ new (): FluteAdminSelectManager, prototype: FluteAdminSelectManager }} */ (
		/** @type {unknown} */ (createManager)
	);


	SelectManager.prototype.cleanup = function () {
		var self = this;
		this.instances.forEach(function (instance, select) {
			if (!document.body.contains(select)) self.destroyInstance(select);
		});
	};

	SelectManager.prototype.init = function (root) {
		this.cleanup();
		var self = this;
		this.getSelectElements(root || document).forEach(function (select) {
			// After an outerHTML swap htmx hands over the detached old target; its selects would leak drops into body.
			if (!select.isConnected) return;
			if (self.instances.has(select)) {
				var existing = self.instances.get(select);
				if (existing && existing._paint) {
					existing.disabled = !!select.disabled;
					existing._paint();
				}
				return;
			}
			if (select._fluteSel && select._fluteSel.root && document.body.contains(select._fluteSel.root)) {
				self.instances.set(select, select._fluteSel);
				return;
			}
			// Stale instance after HTMX swap
			if (select._fluteSel) {
				try {
					select._fluteSel.destroy();
				} catch (e) {}
				select._fluteSel = null;
			}
			var inst = new FluteSel(select, self);
			select._fluteSel = inst;
			self.instances.set(select, inst);
		});
	};

	SelectManager.prototype.getSelectElements = function (root) {
		var scope = root instanceof Element ? root : document;
		var selects = Array.from(/** @type {NodeListOf<FluteAdminSelectEl>} */ (scope.querySelectorAll('select[data-select]')));
		if (scope instanceof Element && scope.matches && scope.matches('select[data-select]')) {
			selects.unshift(/** @type {FluteAdminSelectEl} */ (scope));
		}
		return selects;
	};

	SelectManager.prototype.resolvePlaceholder = function (select) {
		var explicit = select.getAttribute('placeholder') || select.dataset.placeholder;
		if (explicit) return explicit;
		var emptyOpt = select.querySelector('option[value=""]');
		if (emptyOpt) {
			var tx = (emptyOpt.textContent || '').trim();
			if (tx) return tx;
		}
		var container = /** @type {HTMLElement | null} */ (select.closest('[data-select-placeholder]'));
		if (container && container.dataset.selectPlaceholder) return container.dataset.selectPlaceholder;
		return t('def.select_option', 'Select…');
	};

	SelectManager.prototype.getEnableSearch = function (select) {
		var mode = select.dataset.mode || 'static';
		var raw = (select.dataset.searchable || 'auto').toLowerCase();
		var threshold = parseInt(select.dataset.searchThreshold || '6', 10);
		if (raw === 'true') return true;
		if (raw === 'false') return false;
		if (mode !== 'static') return true;
		return select.querySelectorAll('option').length > threshold;
	};

	SelectManager.prototype.isAllowEmpty = function (select) {
		if (select.dataset.allowEmpty === 'true') return true;
		if (select.dataset.allowEmpty === 'false') return false;
		return !!select.querySelector('option[value=""]');
	};

	SelectManager.prototype.collectRichOptions = function (select) {
		/** @type {FluteAdminSelOption[]} */
		var result = [];
		/**
		 * @param {HTMLOptionElement} opt
		 * @param {string | null} groupLabel
		 */
		function parseOption(opt, groupLabel) {
			if (opt.value === '') return;
			var dataAttr = opt.getAttribute('data-data');
			var dataHtml = opt.getAttribute('data-html');
			if (dataAttr || dataHtml) {
				/** @type {Record<string, any>} */
				var data = {};
				if (dataAttr) {
					try {
						data = JSON.parse(dataAttr);
					} catch (e) {}
				}
				/** @type {FluteAdminSelOption} */
				var option = {
					value: opt.value,
					label: data.text || data.label || (opt.textContent || '').trim(),
					disabled: opt.disabled,
				};
				// optionHtml is the list row, itemHtml the selected value.
				var listHtml = dataHtml || data.optionHtml || data.itemHtml || null;
				var itemHtml = data.itemHtml || data.optionHtml || dataHtml || null;
				if (listHtml) option.html = listHtml;
				if (itemHtml) option.itemHtml = itemHtml;
				if (data.icon) option.icon = data.icon;
				if (data.image || data.avatar) option.image = data.image || data.avatar;
				if (data.description || data.email) option.description = data.description || data.email;
				if (groupLabel) option.group = groupLabel;
				option.data = data;
				result.push(option);
			} else {
				/** @type {FluteAdminSelOption} */
				var o = { value: opt.value, label: (opt.textContent || '').trim(), disabled: opt.disabled };
				if (groupLabel) o.group = groupLabel;
				result.push(o);
			}
		}
		for (var i = 0; i < select.children.length; i++) {
			var child = select.children[i];
			if (child.tagName === 'OPTGROUP') {
				var gl = child.getAttribute('label') || '';
				qsa(child, 'option').forEach(function (opt) {
					parseOption(/** @type {HTMLOptionElement} */ (opt), gl);
				});
			} else if (child.tagName === 'OPTION') {
				parseOption(/** @type {HTMLOptionElement} */ (child), null);
			}
		}
		return result;
	};

	SelectManager.prototype.getAsyncConfig = function (select) {
		var searchUrl = select.dataset.searchUrl || '/admin/select/search';
		var params = new URLSearchParams();
		if (select.dataset.entity) params.set('entity', select.dataset.entity);
		if (select.dataset.displayField) params.set('displayField', select.dataset.displayField);
		if (select.dataset.valueField) params.set('valueField', select.dataset.valueField);
		if (select.dataset.searchFields) params.set('searchFields', select.dataset.searchFields);
		if (select.dataset.extraFields) params.set('extraFields', select.dataset.extraFields);
		if (select.dataset.optionView) params.set('optionView', select.dataset.optionView);
		if (select.dataset.itemView) params.set('itemView', select.dataset.itemView);
		var sep = searchUrl.indexOf('?') >= 0 ? '&' : '?';
		var fullSourceUrl = searchUrl + sep + params.toString();
		return {
			source: fullSourceUrl,
			lazy: {
				pageSize: 20,
				searchParam: 'query',
				pageParam: 'page',
				headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
				transformResponse: function (json) {
					var data = Array.isArray(json) ? json : json.data || [];
					return data.map(/** @param {Record<string, any>} item */ function (item) {
						/** @type {FluteAdminSelOption} */
						var opt = { value: String(item.value), label: item.text || item.label || '' };
						var listHtml = item.optionHtml || item.itemHtml || null;
						var itemHtml = item.itemHtml || item.optionHtml || null;
						if (listHtml) opt.html = listHtml;
						if (itemHtml) opt.itemHtml = itemHtml;
						if (item.icon) opt.icon = item.icon;
						if (item.image || item.avatar) opt.image = item.image || item.avatar;
						if (item.description || item.email) opt.description = item.description || item.email;
						opt.data = item;
						return opt;
					});
				},
			},
		};
	};

	SelectManager.prototype.destroyInstance = function (select) {
		var instance = this.instances.get(select) || (select && select._fluteSel);
		if (instance) {
			try {
				instance.destroy();
			} catch (e) {}
		}
		this.instances.delete(select);
		if (select) select._fluteSel = null;
	};

	SelectManager.prototype.getInstance = function (select) {
		return this.instances.get(select) || (select && select._fluteSel) || null;
	};

	/** Alias for older call sites that used FluteSelect.get(select). */
	SelectManager.prototype.get = function (select) {
		return this.getInstance(select);
	};

	SelectManager.prototype.destroy = function () {
		var self = this;
		this.instances.forEach(function (_inst, sel) {
			self.destroyInstance(sel);
		});
		this.instances.clear();
	};

	ns.SelectManager = SelectManager;
})();
