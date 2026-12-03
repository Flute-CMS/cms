// @ts-check

/**
 * @param {Event} event
 */
function togglePassword(event) {
    var button = event.currentTarget;
    if (!(button instanceof Element)) return;

    var wrapper = button.closest('.input-wrapper');
    if (!wrapper) return;

    var input = wrapper.querySelector('input[type="password"], input[type="text"]');
    if (!(input instanceof HTMLInputElement)) return;

    var iconEye = button.querySelector('.icon-eye');
    var iconEyeSlash = button.querySelector('.icon-eye-slash');

    if (input.type === 'password') {
        input.type = 'text';
        if (iconEye instanceof HTMLElement) iconEye.style.display = 'none';
        if (iconEyeSlash instanceof HTMLElement) iconEyeSlash.style.display = 'inline';
    } else {
        input.type = 'password';
        if (iconEye instanceof HTMLElement) iconEye.style.display = 'inline';
        if (iconEyeSlash instanceof HTMLElement) iconEyeSlash.style.display = 'none';
    }
}

function isMobileDevice() {
    return window.innerWidth <= 768;
}

// FilePond removed from admin UI. Stubs kept for backward-compat calls from modules.
function destroyFilePondsIn() {}
/** @param {HTMLInputElement} _element */
function initializeFilePondElement(_element) {}
function _registerFilePondPlugins() {}

window._registerFilePondPlugins = _registerFilePondPlugins;
window.initializeFilePondElement = initializeFilePondElement;

// When the user clicks a new sidebar link before the previous page finishes
// loading, cancel the in-flight request so only the latest one renders.
(function () {
    /** @type {Element|null} */
    let pendingMainElt = null;

    if (typeof htmx === 'undefined') return;

    htmx.on('htmx:beforeRequest', function (event) {
        const detail = /** @type {CustomEvent<AdminHtmxDetail>} */ (event).detail;
        const elt = detail.elt;
        if (!elt) return;

        const target = elt.getAttribute('hx-target') ||
            (elt.closest('[hx-target]')?.getAttribute('hx-target') ?? null);
        if (target !== '#main') return;

        if (pendingMainElt && pendingMainElt !== elt) {
            htmx.trigger(pendingMainElt, 'htmx:abort');
        }
        pendingMainElt = elt;

        const xhr = detail.xhr;
        if (xhr) {
            const origChange = xhr.onreadystatechange;
            xhr.onreadystatechange = function (ev) {
                if (xhr.readyState === 4) pendingMainElt = null;
                if (origChange) origChange.call(this, ev);
            };
        }
    });
})();

(function () {
    function initProfileDropdown() {
        const toggle = document.querySelector('[data-admin-profile-toggle]');
        const dropdown = document.querySelector('[data-admin-profile-dropdown]');
        if (!toggle || !dropdown) return;

        const open = function () {
            dropdown.classList.add('is-open');
            dropdown.setAttribute('aria-hidden', 'false');
            toggle.setAttribute('aria-expanded', 'true');
        };

        const close = function () {
            dropdown.classList.remove('is-open');
            dropdown.setAttribute('aria-hidden', 'true');
            toggle.setAttribute('aria-expanded', 'false');
        };

        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            dropdown.classList.contains('is-open') ? close() : open();
        });

        document.addEventListener('click', function (e) {
            if (!(e.target instanceof Node)) return;
            if (!dropdown.contains(e.target) && !toggle.contains(e.target)) close();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') close();
        });

        dropdown.addEventListener('click', function (e) {
            if (!(e.target instanceof Element)) return;
            if (e.target.closest('a') || e.target.closest('button[type="submit"]')) {
                setTimeout(close, 100);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initProfileDropdown);
    } else {
        initProfileDropdown();
    }
})();

let _enforcingLanguages = false;
document.addEventListener('change', function (event) {
    const checkbox = event.target;
    if (!_enforcingLanguages && checkbox instanceof Element && checkbox.matches('input[type="checkbox"][name^="available["]')) {
        const boxes = /** @type {HTMLInputElement[]} */ (Array.from(document.querySelectorAll('input[type="checkbox"][name^="available["]')));
        if (!boxes.length) return;

        const anyChecked = boxes.some((el) => el.checked);
        if (anyChecked) return;

        _enforcingLanguages = true;
        try {
            const en = /** @type {HTMLInputElement|null} */ (document.querySelector('input[type="checkbox"][name="available[en]"]'));
            const fallback = en || boxes[0];
            if (fallback) {
                fallback.checked = true;
            }
        } finally {
            setTimeout(() => {
                _enforcingLanguages = false;
            }, 0);
        }
    }
});

/** @type {Set<string>} */
const missingModalReported = new Set();

/**
 * Opens or closes a legacy modal; without the modal script it says so once per modal instead of failing silently.
 * @param {'openModal' | 'closeModal'} action
 * @param {string} id
 */
function callModal(action, id) {
    const fn = window[action];
    if (typeof fn === 'function') {
        fn(id);
        return;
    }
    if (missingModalReported.has(id)) return;
    missingModalReported.add(id);
    console.error('[admin] ' + action + '("' + id + '") did nothing: the modal script is not loaded');
}
