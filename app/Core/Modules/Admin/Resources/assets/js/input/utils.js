// @ts-check

(function () {
	// Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
	if (!window.Flute) return;
	const debounce = window.Flute.debounce;

	window.AdminInputUtils = Object.assign(window.AdminInputUtils || {}, {
		debounce,
	});

	window.debounce = window.debounce || debounce;
})();

