// @ts-check

(function () {
	/** @type {Map<string, any>} */
	const pickrByInputId = new Map();
	/** @type {WeakSet<Element>} */
	const ready = new WeakSet();
	/** @type {WeakMap<HTMLElement, () => void>} */
	const toggles = new WeakMap();
	/** @type {WeakSet<HTMLInputElement>} */
	const typed = new WeakSet();
	/** @type {WeakSet<HTMLInputElement>} */
	const syncing = new WeakSet();

	const SWATCHES = [
		"#000000", "#FFFFFF",
		"#FF453A", "#FF9F0A", "#FFD60A",
		"#34C759", "#64D2FF", "#0A84FF",
		"#5856D6", "#BF5AF2", "#FF375F",
		"#8E8E93",
	];

	/** @param {HTMLElement | null} swatch @param {string} color */
	function paint(swatch, color) {
		if (swatch) swatch.style.setProperty("--swatch-color", color);
	}

	/** @param {HTMLInputElement} input @param {string} value */
	function write(input, value) {
		syncing.add(input);
		input.value = value;
		input.dispatchEvent(new Event("input", { bubbles: true }));
		input.dispatchEvent(new Event("change", { bubbles: true }));
		setTimeout(() => { syncing.delete(input); }, 0);
	}

	/** @param {Document | Element} root */
	function initColorPickers(root) {
		const Pickr = /** @type {any} */ (window).Pickr;
		if (!Pickr) {
			setTimeout(() => {
				if (root !== document && !root.isConnected) return;
				initColorPickers(root);
			}, 100);
			return;
		}

		root.querySelectorAll(".color-inline-picker").forEach((node) => {
			const container = /** @type {HTMLElement} */ (node);
			if (ready.has(container) || !container.isConnected) return;

			const inputId = container.getAttribute("data-input-id");
			const input = inputId ? document.getElementById(inputId) : null;
			const parent = container.parentElement;
			if (!inputId || !(input instanceof HTMLInputElement) || !parent) return;

			ready.add(container);

			if (!container.classList.contains("is-collapsed")) {
				container.style.transition = "none";
				container.classList.add("is-collapsed");
				void container.offsetHeight;
				container.style.transition = "";
			}

			const existing = pickrByInputId.get(inputId);
			if (existing) {
				try { existing.destroy(); } catch (_) {}
				pickrByInputId.delete(inputId);
			}
			container.querySelectorAll(".pickr-inline-trigger, .pcr-app").forEach((el) => el.remove());

			const swatch = /** @type {HTMLElement | null} */ (parent.querySelector('.color-inline-swatch[data-input-id="' + inputId + '"]'));
			if (!swatch) {
				createPickr(Pickr, container, input, inputId, null);
				return;
			}

			swatch.style.cursor = "pointer";
			if (!toggles.has(swatch)) {
				swatch.addEventListener("click", () => {
					const toggle = toggles.get(swatch);
					if (toggle) toggle();
				});
			}
			toggles.set(swatch, () => {
				container.classList.toggle("is-collapsed");
				if (!pickrByInputId.has(inputId)) createPickr(Pickr, container, input, inputId, swatch);
			});

			if (!typed.has(input)) {
				typed.add(input);
				input.addEventListener("input", () => {
					const val = input.value.trim();
					if (val && !pickrByInputId.has(inputId)) paint(swatch, val);
				});
			}
		});
	}

	/**
	 * Created on first open: Pickr polls every frame until its panel has a width, so a picker built while hidden never stops.
	 * @param {any} Pickr
	 * @param {HTMLElement} container
	 * @param {HTMLInputElement} input
	 * @param {string} inputId
	 * @param {HTMLElement | null} swatch
	 */
	function createPickr(Pickr, container, input, inputId, swatch) {
		const seed = (input.value || input.dataset.color || "#42445A").trim();
		const trigger = document.createElement("div");
		trigger.className = "pickr-inline-trigger";
		container.appendChild(trigger);

		try {
			const pickr = Pickr.create({
				el: trigger,
				theme: "nano",
				container: container,
				default: seed,
				inline: true,
				showAlways: true,
				useAsButton: false,
				comparison: false,
				lockOpacity: false,
				swatches: SWATCHES,
				components: {
					preview: false,
					opacity: true,
					hue: true,
					interaction: { input: false, cancel: false, clear: false, save: false },
				},
			});
			pickrByInputId.set(inputId, pickr);

			pickr.on("change", (/** @type {any} */ color) => {
				const hex = color ? color.toHEXA().toString() : "";
				paint(swatch, hex || "transparent");
				write(input, hex);
			});

			input.addEventListener("input", () => {
				if (syncing.has(input) || pickrByInputId.get(inputId) !== pickr) return;
				const val = input.value.trim();
				if (!val) return;
				try {
					const current = pickr.getColor();
					const curHex = current ? current.toHEXA().toString() : "";
					if (curHex.toLowerCase() !== val.toLowerCase()) pickr.setColor(val);
					paint(swatch, val);
				} catch (_) {}
			});

			input.addEventListener("paste", (e) => {
				if (pickrByInputId.get(inputId) !== pickr) return;
				const text = e.clipboardData ? e.clipboardData.getData("text") : "";
				const normalized = text ? normalizeColor(text) : null;
				if (!normalized) return;
				e.preventDefault();
				try { pickr.setColor(normalized); } catch (_) {}
				paint(swatch, normalized);
				write(input, normalized);
			});

			try { pickr.setColor(seed); } catch (_) {}
			paint(swatch, seed);
		} catch (error) {
			console.error("Failed to create inline Pickr:", error);
		}
	}

	/** @param {string} text @returns {string | null} */
	function normalizeColor(text) {
		const t = text.trim();
		if (/^#?[0-9a-fA-F]{3,8}$/.test(t)) return t.startsWith("#") ? t : `#${t}`;
		if (/^(rgba?|hsla?)\(([^)]+)\)$/i.test(t)) return t;
		return null;
	}

	/** @param {EventTarget | null} target */
	function cleanupPickrsIn(target) {
		if (!(target instanceof Element)) return;
		const candidates = target.matches(".color-inline-picker") ? [target] : [];
		candidates.push(...target.querySelectorAll(".color-inline-picker"));
		candidates.forEach((container) => {
			const inputId = container.getAttribute("data-input-id");
			const instance = inputId ? pickrByInputId.get(inputId) : null;
			if (instance) {
				try { instance.destroy(); } catch (_) {}
			}
			if (inputId) pickrByInputId.delete(inputId);
			ready.delete(container);
			container.querySelectorAll(".pickr-inline-trigger, .pcr-app").forEach((r) => r.remove());
		});
	}

	window.initColorPickers = function (/** @type {Document | Element | undefined} */ root) {
		try {
			initColorPickers(root || document);
		} catch (e) {}
	};

	if (document.body) {
		document.body.addEventListener("htmx:beforeCleanupElement", (evt) => cleanupPickrsIn(evt.target));
		document.body.addEventListener("htmx:beforeSwap", (evt) => {
			const detail = /** @type {CustomEvent} */ (evt).detail;
			cleanupPickrsIn(detail ? detail.target : null);
		});
	}
})();
