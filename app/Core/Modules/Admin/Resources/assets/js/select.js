// @ts-check
/**
 * Native admin select: [data-select] <select> upgraded to an accessible custom control, no FluteSelect dependency.
 * window.Select.init(root?) / destroyInstance / getInstance
 * instance: setValue / getValue / setDisabled / clear / destroy
 */
(function () {
	'use strict';

	var SelectManager = /** @type {FluteAdminSelectNs} */ (window.__fluteAdminSelect).SelectManager;

	/** window.Select once this file has booted: the manager, not only the init/destroy pair other scripts call. */
	function current() {
		return /** @type {FluteAdminSelectManager | undefined} */ (window.Select);
	}

	function boot() {
		var existing = current();
		if (existing && existing._fluteNative) return;
		var mgr = new SelectManager();
		mgr._fluteNative = true;
		window.Select = mgr;
		mgr.init(document);

		document.body.addEventListener('htmx:beforeSwap', function (e) {
			const manager = current();
			if (!manager) return;
			var detail = /** @type {CustomEvent<{ target?: Element }>} */ (e).detail;
			var target = detail && detail.target;
			if (!target) return;
			manager._swapping = true;
			/** @type {NodeListOf<FluteAdminSelectEl>} */ (target.querySelectorAll('select[data-select]')).forEach(function (select) {
				manager.destroyInstance(select);
			});
			if (target.matches && target.matches('select[data-select]')) {
				manager.destroyInstance(/** @type {FluteAdminSelectEl} */ (target));
			}
		});

		document.body.addEventListener('htmx:afterSettle', function (e) {
			const manager = current();
			if (!manager) return;
			manager._swapping = false;
			var detail = /** @type {CustomEvent<{ target?: Element }>} */ (e).detail;
			var target = detail && detail.target;
			// An outerHTML swap settles on the element it replaced: what arrived is in the document, not under it.
			manager.init(target && target.isConnected ? target : document);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, { once: true });
	} else {
		boot();
	}
})();
