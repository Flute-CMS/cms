// @ts-check
// Chunks in file-upload/ load first (render, core); this file keeps one UploadInstance per input[data-upload].
class FluteUpload {
    constructor() {
        /** @type {Map<HTMLInputElement, UploadInstance>} */
        this.instances = new Map();
    }

    /** @param {unknown} [root] */
    init(root) {
        this._getElements(root).forEach(el => {
            if (!this.instances.has(el)) this.createInstance(el);
        });
    }

    /**
     * @param {unknown} [root]
     * @returns {HTMLInputElement[]}
     */
    _getElements(root) {
        const scope = (root instanceof Element) ? root : document;
        const els = Array.from(/** @type {NodeListOf<HTMLInputElement>} */ (scope.querySelectorAll('input[data-upload]')));
        if (scope instanceof Element && scope.matches('input[data-upload]')) els.unshift(/** @type {HTMLInputElement} */ (scope));
        return els;
    }

    /** @param {HTMLInputElement} input */
    createInstance(input) {
        // Guard against a stale wrapper restored from an htmx history snapshot:
        // unwrap the bare input before building a fresh instance.
        const parent = input.parentElement;
        if (parent && parent.classList.contains('fu-wrapper') && !this.instances.has(input)) {
            input.style.cssText = '';
            const host = parent.parentElement;
            if (host) host.insertBefore(input, parent);
            parent.remove();
        }

        const inst = new UploadInstance(input, this);
        this.instances.set(input, inst);
        return inst;
    }

    /** @param {Node|null|undefined} container */
    destroyIn(container) {
        if (!container) return;
        /** @type {UploadInstance[]} */
        const toDestroy = [];
        this.instances.forEach((inst, input) => {
            if (container.contains(input)) toDestroy.push(inst);
        });
        toDestroy.forEach(inst => inst.destroy());
    }

    destroyAll() {
        Array.from(this.instances.values()).forEach(inst => inst.destroy());
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const upload = () => /** @type {FluteUpload} */ (window.Upload);
    window.Upload = new FluteUpload();
    upload().init();

    document.body.addEventListener('htmx:beforeSwap', e => {
        const detail = /** @type {CustomEvent<AdminHtmxDetail>} */ (e).detail;
        if (detail && detail.target) upload().destroyIn(detail.target);
    });
    document.body.addEventListener('htmx:beforeCleanupElement', e => {
        upload().destroyIn(/** @type {Node|null} */ (e.target));
    });

    // Keep history snapshots clean: tear down generated DOM before htmx saves
    // the page, then rebuild after a back/forward restore.
    document.body.addEventListener('htmx:beforeHistorySave', () => {
        upload().destroyAll();
    });
    document.body.addEventListener('htmx:historyRestore', () => {
        upload().init(document);
    });
});
