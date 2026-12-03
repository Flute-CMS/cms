// @ts-check
// Legacy modal globals for third-party code. Kit dialogs belong to the overlay kit; this drives only #right-sidebar.
(function () {
    'use strict';

    /** @typedef {HTMLElement & { dialogInstance?: { show(): void, hide(): void, on(type: string, fn: () => void): unknown } }} Sidebar */

    const SIDEBAR = '.right_sidebar';
    const FOCUSABLE =
        'a[href]:not([disabled]), button:not([disabled]), textarea:not([disabled]), input[type="text"]:not([disabled]), input[type="radio"]:not([disabled]), input[type="checkbox"]:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const trapped = new WeakSet();
    /** @type {HTMLElement | null} */
    let returnFocus = null;
    /** @type {MutationObserver | null} */
    let removalObserver = null;

    /** @param {Sidebar} el */
    function setup(el) {
        if (el.dialogInstance) return;

        const dialog = (el.dialogInstance = new A11yDialog(el));

        dialog.on('show', () => {
            el.removeAttribute('aria-hidden');
            el.classList.add('is-open');
            if (window.onModalShow) window.onModalShow(el);
        });

        dialog.on('hide', () => {
            el.setAttribute('aria-hidden', 'true');

            // aria-hidden starts the exit keyframes of _right_sidebar.scss; .is-open (display) goes after them.
            // The timer covers a theme that switches those keyframes off: no animationend would come.
            /** @param {AnimationEvent} [event] */
            const settle = (event) => {
                if (event && !/^rightSidebar(fade|slide)Out$/.test(event.animationName)) return;
                if (el.getAttribute('aria-hidden') !== 'true') return;
                el.classList.remove('is-open');
                el.removeEventListener('animationend', settle);
            };
            el.addEventListener('animationend', settle);
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) settle();
            else window.setTimeout(settle, 400);

            if (window.onModalHide) window.onModalHide(el);
        });
    }

    /** @param {ParentNode} [root] */
    function initializeA11yDialog(root = document) {
        if (typeof A11yDialog === 'undefined') return;

        const scope = /** @type {Partial<Element> & ParentNode} */ (root || document);
        if (scope.matches && scope.matches(SIDEBAR)) setup(/** @type {Sidebar} */ (scope));
        scope.querySelectorAll(SIDEBAR).forEach((el) => setup(/** @type {Sidebar} */ (el)));
    }

    /** @param {ParentNode} [root] */
    function scheduleA11yDialogInit(root = document) {
        requestAnimationFrame(() => initializeA11yDialog(root));
    }

    /** @param {string | null} id @returns {Sidebar | null} */
    function sidebar(id) {
        const el = /** @type {Sidebar | null} */ (id ? document.getElementById(id) : null);
        if (!el || !el.matches || !el.matches(SIDEBAR)) return null;

        initializeA11yDialog(el);

        return el.dialogInstance ? el : null;
    }

    /** @param {Sidebar} el */
    function open(el) {
        if (window.flute && window.flute.dropdowns) window.flute.dropdowns.closeAllDropdowns();

        /** @type {NonNullable<Sidebar['dialogInstance']>} */ (el.dialogInstance).show();
        document.body.dispatchEvent(
            new CustomEvent('modalOpened', { detail: { modalId: el.id, modalElement: el } }),
        );
    }

    /** @param {Element | null | undefined} target */
    function closeBottomSheet(target) {
        const el = /** @type {Sidebar | null | undefined} */ (target);
        if (!el) return;
        if (el.dialogInstance) el.dialogInstance.hide();
        else if (window.OverlayKit) window.OverlayKit.close(el);
    }

    // Kit sheets size themselves in CSS; kept so old callers do not throw.
    function calculateModalHeight() {}

    /** @param {HTMLElement} element */
    function trapFocus(element) {
        if (trapped.has(element)) return;
        trapped.add(element);

        element.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                const closer = /** @type {HTMLElement | null} */ (
                    element.querySelector('[data-a11y-dialog-hide], [data-modal-close]')
                );
                if (closer) closer.click();
                return;
            }

            if (event.key !== 'Tab') return;

            const items = /** @type {NodeListOf<HTMLElement>} */ (element.querySelectorAll(FOCUSABLE));
            if (!items.length) return;

            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    }

    // The panel can leave the DOM while it is open (a body swap): the page must not stay locked.
    /** @param {HTMLElement} el */
    function watchRemoval(el) {
        if (removalObserver) removalObserver.disconnect();
        removalObserver = null;
        if (!el.parentNode) return;

        const observer = (removalObserver = new MutationObserver(() => {
            if (document.body.contains(el)) return;
            document.body.classList.remove('no-scroll');
            observer.disconnect();
        }));
        observer.observe(document.body, { childList: true, subtree: true });
    }

    /** @param {HTMLElement} el */
    function onModalShow(el) {
        document.body.classList.add('no-scroll');

        const autofocus = /** @type {HTMLElement | null} */ (el.querySelector('[autofocus]'));
        if (autofocus) autofocus.focus();
        else trapFocus(el);

        watchRemoval(el);
    }

    function onModalHide() {
        document.body.classList.remove('no-scroll');
        if (removalObserver) removalObserver.disconnect();
        removalObserver = null;

        if (returnFocus) returnFocus.focus();
        returnFocus = null;
    }

    document.addEventListener('overlay:open', (event) => {
        const el = sidebar(/** @type {Element} */ (event.target).id);
        if (el) open(el);
    });

    document.addEventListener('overlay:close', (event) => {
        const el = sidebar(/** @type {Element} */ (event.target).id);
        if (el) closeBottomSheet(el);
    });

    // The kit's own [data-modal-open] handler only opens <dialog>s.
    document.addEventListener('click', (event) => {
        const target = /** @type {Element | null} */ (event.target);
        const trigger = /** @type {HTMLElement | null} */ (
            target && target.closest ? target.closest('[data-modal-open]') : null
        );
        const el = trigger && sidebar(trigger.getAttribute('data-modal-open'));
        if (!trigger || !el) return;

        event.preventDefault();
        returnFocus = trigger;
        open(el);
    });

    window.addEventListener('DOMContentLoaded', () => initializeA11yDialog());

    window.initializeA11yDialog = initializeA11yDialog;
    window.scheduleA11yDialogInit = scheduleA11yDialogInit;
    window.closeBottomSheet = closeBottomSheet;
    window.calculateModalHeight = calculateModalHeight;
    window.trapFocus = trapFocus;
    window.onModalShow = onModalShow;
    window.onModalHide = onModalHide;
})();
