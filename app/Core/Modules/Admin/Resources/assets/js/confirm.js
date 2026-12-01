// @ts-check
/**
 * Confirmation dialog management
 */
/**
 * @typedef {'close'|'confirm'|'cancel'} AdminConfirmSlot
 * @typedef {{
 *   message?: string|null, title?: string, confirmText?: string, cancelText?: string, type?: string,
 *   actionKey?: string|null, withoutTrigger?: unknown, onConfirm?: () => void, onCancel?: () => void,
 * }} AdminConfirmOptions
 * @typedef {{
 *   message?: string, title?: string, confirmText?: string, cancelText?: string, type?: string,
 *   actionKey?: string, action?: string, originalRequestData?: Record<string, any>, withoutTrigger?: unknown,
 * }} AdminConfirmRequest
 */
class ConfirmationManager {
    constructor() {
        /** @type {Record<string, { buttonClass: string, iconClass: string }>} */
        this.confirmTypes = {
            accent: {
                buttonClass: 'btn-accent',
                iconClass: 'icon-accent',
            },
            primary: {
                buttonClass: 'btn-primary',
                iconClass: 'icon-primary',
            },
            error: {
                buttonClass: 'btn-error',
                iconClass: 'icon-error',
            },
            warning: {
                buttonClass: 'btn-warning',
                iconClass: 'icon-warning',
            },
            info: {
                buttonClass: 'btn-info',
                iconClass: 'icon-info',
            },
            success: {
                buttonClass: 'btn-success',
                iconClass: 'icon-success',
            },
        };

        this.confirmedActions = new Set();
        // Replaces jQuery's 'click.confirm' namespace: each slot remembers the
        // exact nodes/handler we bound, so detaching never touches foreign listeners.
        /** @type {Record<AdminConfirmSlot, { elements: Element[], handler: () => void }|null>} */
        this.handlers = { close: null, confirm: null, cancel: null };
        this.initConfirmEvents();
    }

    /**
     * @param {AdminConfirmSlot} slot
     * @param {(Element|null)[]} elements
     * @param {(() => void)|null} handler
     */
    setHandler(slot, elements, handler) {
        const previous = this.handlers[slot];
        if (previous) {
            previous.elements.forEach((el) =>
                el.removeEventListener('click', previous.handler),
            );
        }

        const targets = /** @type {Element[]} */ ((elements || []).filter(Boolean));
        this.handlers[slot] = handler ? { elements: targets, handler } : null;

        if (handler) {
            targets.forEach((el) => el.addEventListener('click', handler));
        }
    }

    initConfirmEvents() {
        document.addEventListener('click', (event) => {
            const triggerElement =
                event.target instanceof Element
                    ? event.target.closest('[hx-flute-confirm]')
                    : null;
            if (!triggerElement) return;

            event.preventDefault();

            let confirmMessage = triggerElement.getAttribute('hx-flute-confirm');
            const confirmType =
                triggerElement.getAttribute('hx-flute-confirm-type') || 'error';

            if (confirmMessage && confirmMessage.includes('{count}')) {
                const bulkBar = triggerElement.closest('[data-bulk-table]');
                const countEl = bulkBar
                    ? bulkBar.querySelector('.bulk-selected-count')
                    : null;
                const count = (countEl ? countEl.textContent : '') || '0';
                confirmMessage = confirmMessage.replace('{count}', count);
            }
            const actionKey = triggerElement.getAttribute('hx-flute-action-key');
            const withoutTrigger = triggerElement.getAttribute(
                'hx-flute-without-trigger',
            );

            if (actionKey && this.confirmedActions.has(actionKey)) {
                htmx?.trigger(triggerElement, 'confirmed');
                return;
            }

            this.showConfirmDialog({
                message: confirmMessage,
                type: confirmType,
                actionKey: actionKey,
                withoutTrigger: withoutTrigger,
                onConfirm: () => {
                    if (actionKey) {
                        this.confirmedActions.add(actionKey);
                    }
                    htmx?.trigger(triggerElement, 'confirmed');
                },
                onCancel: () => {
                    if (actionKey) {
                        this.confirmedActions.delete(actionKey);
                    }
                },
            });
        });

        document.addEventListener('confirm', (evt) => {
            const event = /** @type {CustomEvent<AdminConfirmRequest[] & { elt?: Element }>} */ (evt);
            const {
                message,
                title,
                confirmText,
                cancelText,
                type,
                actionKey,
                action,
                originalRequestData,
                withoutTrigger,
            } = event.detail[0];
            const yoyoComponent = event.detail.elt;

            if (!yoyoComponent) {
                console.error('No component found for confirmation event');
                return;
            }

            event.preventDefault();

            this.showConfirmDialog({
                message,
                title,
                confirmText,
                cancelText,
                type,
                withoutTrigger,
                onConfirm: () => {
                    this.handleYoyoConfirmation(
                        yoyoComponent,
                        action,
                        actionKey,
                        originalRequestData,
                    );
                },
            });
        });
    }

    /** @param {AdminConfirmOptions} options */
    showConfirmDialog(options) {
        const {
            message,
            title,
            confirmText,
            cancelText,
            type = 'error',
            withoutTrigger,
            onConfirm,
            onCancel,
        } = options;

        const currentType =
            this.confirmTypes[type] || this.confirmTypes['error'];

        const messageEl = document.getElementById('confirmation-dialog-message');
        if (messageEl) messageEl.textContent = message ?? '';

        const confirmButton = document.getElementById('confirmation-dialog-confirm');
        const cancelButton = document.getElementById('confirmation-dialog-cancel');
        const titleEl = document.getElementById('confirmation-dialog-title');
        const dialog = document.getElementById('confirmation-dialog');
        const closeButtons = dialog
            ? Array.from(dialog.querySelectorAll('.modal__close'))
            : [];

        this.setHandler('close', [], null);

        if (confirmButton) {
            confirmButton.classList.remove(
                'btn-accent',
                'btn-primary',
                'btn-error',
                'btn-warning',
                'btn-info',
            );
            confirmButton.classList.add(currentType.buttonClass);

            if (confirmText) {
                confirmButton.setAttribute('old-text', confirmButton.textContent);
                confirmButton.textContent = confirmText;
            }

            if (withoutTrigger) {
                confirmButton.style.display = 'none';
            }
        }

        const iconContainer = document.getElementById('confirmation-dialog-icon');
        if (iconContainer) {
            Array.from(iconContainer.children).forEach((el) => {
                /** @type {HTMLElement} */ (el).style.display = 'none';
            });
            iconContainer
                .querySelectorAll('.' + currentType.iconClass)
                .forEach((el) => {
                    /** @type {HTMLElement} */ (el).style.display = '';
                });
        }

        if (cancelText && cancelButton) {
            cancelButton.setAttribute('old-text', cancelButton.textContent);
            cancelButton.textContent = cancelText;
        }

        if (title && titleEl) {
            titleEl.setAttribute('old-text', titleEl.textContent);
            titleEl.textContent = title;
        }

        callModal('openModal', 'confirmation-dialog');

        let confirmHandled = false;
        let cancelHandled = false;

        const resetConfirmState = () => {
            if (confirmText && confirmButton) {
                confirmButton.textContent = confirmButton.getAttribute('old-text') ?? '';
            }
            if (cancelText && cancelButton) {
                cancelButton.textContent = cancelButton.getAttribute('old-text') ?? '';
            }
            if (title && titleEl) {
                titleEl.textContent = titleEl.getAttribute('old-text') ?? '';
            }

            if (withoutTrigger && confirmButton) {
                confirmButton.style.display = '';
            }

            confirmHandled = false;
            cancelHandled = false;

            this.setHandler('confirm', [], null);
            this.setHandler('cancel', [], null);
            this.setHandler('close', [], null);
        };

        this.setHandler('close', closeButtons, () => {
            if (typeof onCancel === 'function') {
                onCancel();
            }

            setTimeout(resetConfirmState, 300);
        });

        this.setHandler('confirm', [confirmButton], () => {
            if (confirmHandled) return;
            confirmHandled = true;

            this.setHandler('confirm', [], null);
            this.setHandler('cancel', [], null);

            callModal('closeModal', 'confirmation-dialog');

            if (typeof onConfirm === 'function') {
                onConfirm();
            }

            setTimeout(resetConfirmState, 300);
        });

        this.setHandler('cancel', [cancelButton], () => {
            if (cancelHandled) return;
            cancelHandled = true;

            this.setHandler('confirm', [], null);
            this.setHandler('cancel', [], null);

            callModal('closeModal', 'confirmation-dialog');

            if (typeof onCancel === 'function') {
                onCancel();
            }

            setTimeout(resetConfirmState, 300);
        });
    }

    /**
     * @param {Element} yoyoComponent
     * @param {string|undefined} action
     * @param {string|undefined} actionKey
     * @param {Record<string, any>|undefined} originalRequestData
     */
    handleYoyoConfirmation(
        yoyoComponent,
        action,
        actionKey,
        originalRequestData,
    ) {
        if (!yoyoComponent || !action) return;

        try {
            const requestData = originalRequestData || {};

            if (requestData['confirmed_action']) {
                if (Array.isArray(requestData['confirmed_action'])) {
                    requestData['confirmed_action'].push(actionKey);
                } else {
                    requestData['confirmed_action'] = [
                        requestData['confirmed_action'],
                        actionKey,
                    ];
                }
            } else {
                requestData['confirmed_action'] = actionKey;
            }

            /** @type {Record<string, string>} */
            const headers = {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-HX-Request': 'true',
                'HX-Target': 'screen-container',
                'HX-Trigger': 'screen-container-1',
                'X-Csrf-Token': /** @type {FluteBridge} */ (window.Flute).csrf(),
            };

            const componentName = yoyoComponent.getAttribute('yoyo:name');
            requestData['component'] = `${componentName}/${action}`;

            if (requestData['actionArgs']) {
                requestData['actionArgs'] = JSON.stringify(
                    requestData['actionArgs'],
                );
            }

            const formData = new URLSearchParams(requestData).toString();

            const targetSelector = yoyoComponent.getAttribute('id')
                ? `#${yoyoComponent.getAttribute('id')}`
                : null;

            if (targetSelector) {
                const yoyo = /** @type {AdminYoyo} */ (window.Yoyo);
                const engine = /** @type {NonNullable<Window['htmx']>} */ (window.YoyoEngine);
                const xhr = new XMLHttpRequest();
                let restarts = 0;
                const post = () => {
                    xhr.open('POST', yoyo.url, true);
                    Object.keys(headers).forEach((key) => {
                        xhr.setRequestHeader(key, headers[key]);
                    });
                    xhr.send(formData);
                };

                xhr.onload = () => {
                    if (window.FluteElevation?.restartRetry(xhr, restarts++, 'POST', yoyo.url, post)) return;
                    if (xhr.status >= 200 && xhr.status < 300) {
                        const newCsrfToken = xhr.getResponseHeader('X-CSRF-Token');
                        if (newCsrfToken) {
                            const meta = document.querySelector('meta[name="csrf-token"]');
                            if (meta) {
                                meta.setAttribute('content', newCsrfToken);
                            }
                        }

                        htmx?.trigger(document.body, 'htmx:afterRequest', {
                            target: yoyoComponent,
                            xhr: xhr,
                        });

                        if (
                            xhr
                                .getAllResponseHeaders()
                                .indexOf('hx-trigger') !== -1
                        ) {
                            const triggerHeader =
                                xhr.getResponseHeader('hx-trigger');
                            if (triggerHeader) {
                                try {
                                    const triggers = JSON.parse(triggerHeader);
                                    Object.keys(triggers).forEach(
                                        (eventName) => {
                                            htmx?.trigger(
                                                document.body,
                                                eventName,
                                                triggers[eventName],
                                            );
                                        },
                                    );
                                } catch (e) {
                                    htmx?.trigger(document.body, triggerHeader);
                                }
                            }
                        }

                        const emitHeader = xhr.getResponseHeader('yoyo-emit');
                        if (emitHeader) {
                            yoyo.processEmitEvents(yoyoComponent, emitHeader);
                        }

                        const browserEventsHeader =
                            xhr.getResponseHeader('yoyo-browser-event');
                        if (browserEventsHeader) {
                            yoyo.processBrowserEvents(browserEventsHeader);
                        }

                        if (xhr.responseText.trim() !== '') {
                            const temp = document.createElement('div');
                            temp.innerHTML = xhr.responseText;

                            const responseEl = temp.querySelector('#screen-container');

                            if (responseEl) {
                                yoyoComponent.outerHTML = responseEl.outerHTML;
                                // Re-query the new element (outerHTML detaches the old node)
                                const newComponent = document.querySelector(targetSelector);
                                if (newComponent) {
                                    engine.trigger(newComponent, action);
                                    htmx?.process(newComponent);
                                }
                            }
                        } else {
                            engine.trigger(yoyoComponent, action);
                            htmx?.trigger(document.body, 'htmx:afterSwap', {
                                target: yoyoComponent,
                            });
                        }
                    } else {
                        htmx?.trigger(document.body, 'htmx:responseError', {
                            target: yoyoComponent,
                            xhr: xhr,
                            requestConfig: { verb: 'post', path: yoyo.url },
                        });
                    }
                };

                post();
            }
        } catch (error) {
            console.error('Error in YoYo confirmation handling:', error);
        }
    }
}

let confirmationManager;

document.addEventListener('DOMContentLoaded', () => {
    confirmationManager = new ConfirmationManager();
});