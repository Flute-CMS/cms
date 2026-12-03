// @ts-check

/** @param {() => void} callback */
function onInputScriptReady(callback) {
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", callback);
	} else {
		callback();
	}
}

onInputScriptReady(function () {
	if (typeof window.initColorPickers === "function") {
		window.initColorPickers(document);
	}

	if (typeof window.initIconPickers === "function") {
		window.initIconPickers(document);
	}

	window.togglePassword = function (event) {
		const button = event.currentTarget;
		if (!(button instanceof Element)) return;

		const input = button.previousElementSibling;
		if (!(input instanceof HTMLInputElement)) return;

		const iconEye = button.querySelector(".icon-eye");
		const iconEyeSlash = button.querySelector(".icon-eye-slash");

		if (input.type === "password") {
			input.type = "text";
			if (iconEye instanceof HTMLElement) iconEye.style.display = "none";
			if (iconEyeSlash instanceof HTMLElement) iconEyeSlash.style.display = "block";
		} else {
			input.type = "password";
			if (iconEye instanceof HTMLElement) iconEye.style.display = "block";
			if (iconEyeSlash instanceof HTMLElement) iconEyeSlash.style.display = "none";
		}
	};
});
