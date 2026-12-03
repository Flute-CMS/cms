// @ts-check
// Dedup: prevent the same container from being re-initialized multiple times
// within the same animation frame (e.g. afterSwap + click handler + component hooks).
const _reinitScheduled = new WeakSet();

/** @param {Element | null | undefined} container */
function reinitializeComponents(container) {
    if (!container) return;
    if (_reinitScheduled.has(container)) return;
    _reinitScheduled.add(container);

    requestAnimationFrame(() => {
        _reinitScheduled.delete(container);
        if (!document.body.contains(container)) return;

        initRichTextEditors(container);
        initUploads(container);
        initSelects(container);
        initPopovers(container);
        initColorPickersInContainer(container);
        initIconPickersInContainer(container);
        initButtonGroupsInContainer(container);
        initModalsInContainer(container);
        initFiltersInContainer(container);
        if (typeof window.initDatePickers === 'function') window.initDatePickers(container);
        if (typeof window.initializeSortables === 'function') window.initializeSortables(container);

        if (typeof htmx !== 'undefined') {
            try { htmx.process(container); } catch (_) { }
        }
    });
}

// Global accessor so other scripts can trigger re-initialization.
window.reinitDynamicComponents = reinitializeComponents;

/** @param {Element} container */
function initRichTextEditors(container) {
    if (!window.fluteRichTextEditor) return;
    const editor = /** @type {{ initialize(target: NodeListOf<Element>): void, instances?: Record<string, { codemirror?: { refresh(): void } }> }} */ (
        /** @type {unknown} */ (window.fluteRichTextEditor)
    );

    try {
        const textareas = container.querySelectorAll('[data-editor="markdown"]');
        if (!textareas.length) return;

        editor.initialize(textareas);

        textareas.forEach((textarea) => {
            if (!textarea.id) return;
            const instance =
                editor.instances &&
                editor.instances[textarea.id];
            const codemirror = instance && instance.codemirror;
            if (codemirror) {
                try { codemirror.refresh(); } catch (_) { }
                requestAnimationFrame(() => {
                    try { codemirror.refresh(); } catch (_) { }
                });
                setTimeout(() => {
                    try { codemirror.refresh(); } catch (_) { }
                }, 80);
            }
        });
    } catch (_) { }
}

/** @param {Element} container */
function initUploads(container) {
    if (!window.Upload) return;
    try { /** @type {{ init(root?: ParentNode): void }} */ (window.Upload).init(container); } catch (_) { }
}

/** @param {Element} container */
function initSelects(container) {
    if (!container.querySelector('[data-select]')) return;

    if (window.Select) {
        try { window.Select.init(container); } catch (_) { }
        return;
    }

    // Select class not yet instantiated — wait for DOMContentLoaded to finish.
    const tryInit = () => {
        if (window.Select) {
            try { window.Select.init(container); } catch (_) { }
        }
    };
    // Single retry after a short delay is enough — Select initializes on DOMContentLoaded.
    setTimeout(tryInit, 200);
}

/** @param {Element} container */
function initPopovers(container) {
    if (typeof window.initializePopovers === 'function') {
        try { window.initializePopovers(container); } catch (_) { }
    }
}

/** @param {Element} container */
function initColorPickersInContainer(container) {
    if (typeof window.initColorPickers === 'function') {
        try { window.initColorPickers(container); } catch (_) { }
    }
}

/** @param {Element} container */
function initIconPickersInContainer(container) {
    if (typeof window.initIconPickers === 'function') {
        try { window.initIconPickers(container); } catch (_) { }
    }
}

/** @param {Element} container */
function initButtonGroupsInContainer(container) {
    if (typeof initButtonGroups === 'function') {
        try { initButtonGroups(container); } catch (_) { }
    }
}

/** @param {Element} container */
function initModalsInContainer(container) {
    if (typeof initializeA11yDialog === 'function') {
        try { initializeA11yDialog(container); } catch (_) { }
    }
}

/** @param {Element} container */
function initFiltersInContainer(container) {
    if (typeof initFilters === 'function') {
        try { initFilters(container); } catch (_) { }
    }
}

