// @ts-check
(function () {
	'use strict';

	var ns = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect);
	var FluteSel = ns.FluteSel;

	FluteSel.prototype._typeahead = function (ch) {
		var self = this;
		clearTimeout(this._typeTimer);
		this._typeTimer = setTimeout(function () {
			self._typed = '';
		}, 600);
		this._typed = (this._typed || '') + ch.toLowerCase();
		var visible = this._visibleOptions();
		var q = this._typed;
		// Repeating one letter cycles through the options that start with it.
		var cycle = q.length > 1 && q.split('').every(function (c) {
			return c === q[0];
		});
		if (cycle) q = q[0];
		var start = cycle || q.length === 1 ? this.highlight + 1 : this.highlight;
		for (var i = 0; i < visible.length; i++) {
			var idx = (start + i) % visible.length;
			if ((visible[idx].label || '').toLowerCase().indexOf(q) === 0) {
				this.highlight = idx;
				this._paintHighlight();
				return;
			}
		}
	};

	FluteSel.prototype._onKey = function (e) {
		var visible = this._visibleOptions();
		if (e.key === 'Escape') {
			e.preventDefault();
			// Close the list only — not the modal or sheet it sits in.
			e.stopPropagation();
			this.hide();
			this._focusTrigger();
			return;
		}
		if (e.key === 'Tab') {
			this.hide();
			return;
		}
		if (e.key === ' ' && e.target === this.trigger) {
			e.preventDefault();
			var cur = visible[this.highlight];
			if (cur) this._choose(cur);
			return;
		}
		if (e.key === 'ArrowDown') {
			e.preventDefault();
			if (!this.open) {
				this.show();
				return;
			}
			this.highlight = Math.min(visible.length - 1, this.highlight + 1);
			this._paintHighlight();
			return;
		}
		if (e.key === 'ArrowUp') {
			e.preventDefault();
			this.highlight = Math.max(0, this.highlight - 1);
			this._paintHighlight();
			return;
		}
		if (e.key === 'Enter') {
			e.preventDefault();
			var opt = visible[this.highlight];
			if (opt) this._choose(opt);
			return;
		}
		if (e.key === 'Home') {
			e.preventDefault();
			this.highlight = 0;
			this._paintHighlight();
			return;
		}
		if (e.key === 'End') {
			e.preventDefault();
			this.highlight = Math.max(0, visible.length - 1);
			this._paintHighlight();
		}
	};

	/**
	 * Focus back to the trigger. A live reload (tab switch, table refresh) may have
	 * rebuilt the field while the list was open: then focus the new field's trigger.
	 */
	FluteSel.prototype._focusTrigger = function () {
		var trigger = this.trigger;
		if (!trigger.isConnected) {
			var fresh = this.select.isConnected && this.manager.instances.get(this.select);
			/** @type {HTMLElement | null} */
			var found = (fresh && fresh.trigger) || (trigger.id && document.getElementById(trigger.id)) || null;
			if (!found) return;
			trigger = found;
		}
		if (trigger && trigger.isConnected) trigger.focus({ preventScroll: true });
	};

})();
