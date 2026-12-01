// @ts-check
(function () {
	'use strict';

	var ns = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect);
	var FluteSel = ns.FluteSel;

	FluteSel.prototype._loadAsync = function (query, append) {
		var self = this;
		if (this.asyncLoading && append) return;
		var seq = (this._asyncSeq = (this._asyncSeq || 0) + 1);
		if (!append) {
			this.asyncPage = 1;
			this.asyncDone = false;
			this.options = [];
		}
		if (this.asyncDone) return;

		var cfg = this.manager.getAsyncConfig(this.select);
		var url = cfg.source;
		var lazy = cfg.lazy || {};
		var page = this.asyncPage;
		var sep = url.indexOf('?') >= 0 ? '&' : '?';
		url +=
			sep +
			encodeURIComponent(lazy.searchParam || 'query') +
			'=' +
			encodeURIComponent(query || '') +
			'&' +
			encodeURIComponent(lazy.pageParam || 'page') +
			'=' +
			page;

		this.asyncLoading = true;
		this._renderList();

		fetch(url, {
			headers: lazy.headers || { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
			credentials: 'same-origin',
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (json) {
				if (seq !== self._asyncSeq) return;
				var rows = lazy.transformResponse
					? lazy.transformResponse(json)
					: Array.isArray(json)
						? json
						: json.data || [];
				if (!rows.length) self.asyncDone = true;
				else {
					rows.forEach(function (/** @type {FluteAdminSelOption} */ row) {
						if (
							!self.options.some(function (o) {
								return String(o.value) === String(row.value);
							})
						) {
							self.options.push(row);
						}
					});
					self.asyncPage = page + 1;
					if (rows.length < (lazy.pageSize || 20)) self.asyncDone = true;
				}
			})
			.catch(function () {
				if (seq === self._asyncSeq) self.asyncDone = true;
			})
			.finally(function () {
				if (seq !== self._asyncSeq) return;
				self.asyncLoading = false;
				self._renderList();
				self._place();
			});
	};

	FluteSel.prototype.setDisabled = function (on) {
		this.disabled = !!on;
		this.select.disabled = this.disabled;
		this.root.classList.toggle('is-disabled', this.disabled);
		this.root.classList.toggle('fs--disabled', this.disabled);
		this._paint();
		if (this.disabled) this.hide();
	};

	FluteSel.prototype.destroy = function () {
		if (this._hideTimer) {
			clearTimeout(this._hideTimer);
			this._hideTimer = null;
		}
		this.open = false;
		if (this.drop) {
			this.drop.classList.remove('is-open', 'is-leaving');
			this.drop.hidden = true;
		}
		if (this.root) this.root.classList.remove('is-open');
		document.removeEventListener('mousedown', this._onDoc, true);
		document.removeEventListener('keydown', this._onDocKey, true);
		window.removeEventListener('resize', this._onReposition);
		window.removeEventListener('scroll', this._onReposition, true);
		if (this.select && this._onNativeChange) {
			this.select.removeEventListener('change', this._onNativeChange);
		}
		if (this.select && this.select.form && this._onFormSubmit) {
			this.select.form.removeEventListener('submit', this._onFormSubmit, true);
		}
		if (this._guard) {
			this._guard.disconnect();
			this._guard = null;
		}
		if (this.drop && this.drop.parentNode) this.drop.parentNode.removeChild(this.drop);
		if (this.root && this.root.parentNode) this.root.parentNode.removeChild(this.root);
		if (this.select) {
			this.select.classList.remove('flute-sel__native');
			this.select.removeAttribute('aria-hidden');
			this.select.tabIndex = 0;
			this.select.style.cssText = '';
			if (this.select.dataset.wasRequired === '1') {
				this.select.required = true;
			}
		}
	};

})();
