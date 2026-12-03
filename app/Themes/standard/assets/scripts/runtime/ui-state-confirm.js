// @ts-check

(function () {
    'use strict';

    const { showElement, hideElement, bindClick } = /** @type {NonNullable<Window['__fluteUiState']>} */ (window.__fluteUiState);

    /**
     * Confirmation dialog management
     */
    class ConfirmationManager {
        constructor() {
            // buttonClass = kit variant (keep in sync with x-button variantMap).
            /** @type {Record<string, { buttonClass: string, iconClass: string }>} */
            this.confirmTypes = {
                accent: {
                    buttonClass: "button--primary",
                    iconClass: "icon-accent",
                },
                primary: {
                    buttonClass: "button--primary",
                    iconClass: "icon-primary",
                },
                error: {
                    buttonClass: "button--danger",
                    iconClass: "icon-error",
                },
                warning: {
                    buttonClass: "button--secondary",
                    iconClass: "icon-warning",
                },
                info: {
                    buttonClass: "button--primary",
                    iconClass: "icon-info",
                },
                success: {
                    buttonClass: "button--primary",
                    iconClass: "icon-success",
                },
            };

            // Every kit button variant: stripped before the requested one is applied.
            this.variantClasses =
                "button--primary button--secondary button--tertiary button--ghost button--outline button--danger button--danger-soft";

            this.confirmedActions = new Set();
            this.initConfirmEvents();
        }

        initConfirmEvents() {
            document.addEventListener("click", (event) => {
                const triggerElement =
                    event.target instanceof Element
                        ? event.target.closest("[hx-flute-confirm]")
                        : null;
                if (!triggerElement) return;

                event.preventDefault();

                const confirmMessage =
                    triggerElement.getAttribute("hx-flute-confirm");
                const confirmType =
                    triggerElement.getAttribute("hx-flute-confirm-type") || "error";
                const actionKey = triggerElement.getAttribute(
                    "hx-flute-action-key"
                );
                const withoutTrigger = triggerElement.getAttribute(
                    "hx-flute-without-trigger"
                );

                if (actionKey && this.confirmedActions.has(actionKey)) {
                    htmx?.trigger(triggerElement, "confirmed");
                    return;
                }

                this.showConfirmDialog({
                    message: confirmMessage,
                    type: confirmType,
                    actionKey: actionKey,
                    withoutTrigger: withoutTrigger,
                    onConfirm: () => {
                        htmx?.trigger(triggerElement, "confirmed");
                        if (actionKey) {
                            this.confirmedActions.add(actionKey);
                        }
                    },
                    onCancel: () => {
                        if (actionKey) {
                            this.confirmedActions.delete(actionKey);
                        }
                    },
                });
            });

            document.addEventListener("confirm", (event) => {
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
                } = /** @type {CustomEvent<FluteYoyoConfirmDetail>} */ (event).detail[0];
                const yoyoComponent = /** @type {CustomEvent<FluteYoyoConfirmDetail>} */ (event).detail.elt;

                if (!yoyoComponent) {
                    console.error("No component found for confirmation event");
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
                            originalRequestData
                        );
                    },
                });
            });
        }

        /** @param {FluteConfirmOptions} options */
        showConfirmDialog(options) {
            const {
                message,
                title,
                confirmText,
                cancelText,
                type = "error",
                withoutTrigger,
                onConfirm,
                onCancel,
            } = options;

            const currentType =
                this.confirmTypes[type] || this.confirmTypes["error"];
            const variantClasses = this.variantClasses.split(" ");

            const messageElement = document.getElementById(
                "confirmation-dialog-message"
            );
            const confirmButton = document.getElementById(
                "confirmation-dialog-confirm"
            );
            const cancelButton = document.getElementById(
                "confirmation-dialog-cancel"
            );
            const titleElement = document.getElementById(
                "confirmation-dialog-title"
            );
            const iconContainer = document.getElementById(
                "confirmation-dialog-icon"
            );
            const dialogElement = document.getElementById("confirmation-dialog");

            if (
                !messageElement ||
                !confirmButton ||
                !cancelButton ||
                !titleElement ||
                !iconContainer
            ) {
                openModal("confirmation-dialog");
                return;
            }

            messageElement.textContent = message ?? null;

            confirmButton.classList.remove(...variantClasses);
            confirmButton.classList.add(currentType.buttonClass);

            if (confirmText) {
                confirmButton.setAttribute("old-text", confirmButton.textContent);
                confirmButton.textContent = confirmText;
            }

            if (withoutTrigger) {
                hideElement(confirmButton);
            }

            /** @type {HTMLElement[]} */ (Array.from(iconContainer.children)).forEach(hideElement);
            /** @type {NodeListOf<HTMLElement>} */ (iconContainer
                .querySelectorAll("." + currentType.iconClass))
                .forEach(showElement);

            if (cancelText) {
                cancelButton.setAttribute("old-text", cancelButton.textContent);
                cancelButton.textContent = cancelText;
            }

            if (title) {
                titleElement.setAttribute("old-text", titleElement.textContent);
                titleElement.textContent = title;
            }

            const restoreTexts = () => {
                if (confirmText)
                    confirmButton.textContent =
                        confirmButton.getAttribute("old-text");
                if (cancelText)
                    cancelButton.textContent =
                        cancelButton.getAttribute("old-text");
                if (title)
                    titleElement.textContent =
                        titleElement.getAttribute("old-text");
            };

            let confirmHandled = false;
            let cancelHandled = false;
            let answered = false;

            bindClick(confirmButton, () => {
                if (confirmHandled) return;
                confirmHandled = true;
                answered = true;

                bindClick(confirmButton, null);
                bindClick(cancelButton, null);

                closeModal("confirmation-dialog");

                if (typeof onConfirm === "function") {
                    onConfirm();
                }

                restoreTexts();

                confirmButton.classList.remove(...variantClasses);
                confirmButton.classList.add("button--danger");

                confirmHandled = false;
                cancelHandled = false;
            });

            bindClick(cancelButton, () => {
                if (cancelHandled) return;
                cancelHandled = true;
                answered = true;

                bindClick(confirmButton, null);
                bindClick(cancelButton, null);

                closeModal("confirmation-dialog");

                if (typeof onCancel === "function") {
                    onCancel();
                }

                setTimeout(() => {
                    restoreTexts();

                    confirmButton.classList.remove(...variantClasses);
                    confirmButton.classList.add("button--danger");

                    if (withoutTrigger) {
                        showElement(confirmButton);
                    }

                    confirmHandled = false;
                    cancelHandled = false;
                }, 300);
            });

            // Dismissed without an answer (Escape, the close button, a swipe on phones).
            dialogElement?.addEventListener(
                "close",
                () => {
                    if (answered) return;
                    bindClick(confirmButton, null);
                    bindClick(cancelButton, null);
                    restoreTexts();
                    confirmButton.classList.remove(...variantClasses);
                    confirmButton.classList.add("button--danger");
                    if (withoutTrigger) showElement(confirmButton);
                },
                { once: true }
            );

            openModal("confirmation-dialog");
        }

        /** @param {Element} yoyoComponent @param {string|undefined} action @param {string|null|undefined} actionKey @param {Record<string, any>|undefined} originalRequestData */
        handleYoyoConfirmation(
            yoyoComponent,
            action,
            actionKey,
            originalRequestData
        ) {
            if (!yoyoComponent || !action) return;

            try {
                const requestData = originalRequestData || {};

                if (requestData["confirmed_action"]) {
                    if (Array.isArray(requestData["confirmed_action"])) {
                        requestData["confirmed_action"].push(actionKey);
                    } else {
                        requestData["confirmed_action"] = [
                            requestData["confirmed_action"],
                            actionKey,
                        ];
                    }
                } else {
                    requestData["confirmed_action"] = actionKey;
                }

                /** @type {Record<string, string>} */
                const headers = {
                    "Content-Type": "application/x-www-form-urlencoded",
                    "X-Requested-With": "XMLHttpRequest",
                    "X-HX-Request": "true",
                    "X-Csrf-Token": /** @type {FluteThemeUtils} */ (window.FluteTheme).csrfToken() ?? '',
                };

                if (!requestData["component"]) {
                    const componentName = yoyoComponent.getAttribute("yoyo:name");
                    requestData["component"] = `${componentName}/${action}`;
                }

                if (requestData["actionArgs"]) {
                    requestData["actionArgs"] = JSON.stringify(
                        requestData["actionArgs"]
                    );
                }

                const formData = new URLSearchParams(requestData).toString();

                const targetSelector = yoyoComponent.getAttribute("id")
                    ? `#${yoyoComponent.getAttribute("id")}`
                    : null;

                if (targetSelector) {
                    const xhr = new XMLHttpRequest();
                    let restarts = 0;
                    const post = () => {
                        xhr.open("POST", Yoyo.url, true);
                        Object.keys(headers).forEach((key) => {
                            xhr.setRequestHeader(key, headers[key]);
                        });
                        xhr.send(formData);
                    };

                    xhr.onload = () => {
                        if (window.FluteElevation?.restartRetry(xhr, restarts++, "POST", Yoyo.url, post)) return;
                        const liveComponent = document.querySelector(targetSelector) || yoyoComponent;

                        if (xhr.status >= 200 && xhr.status < 300) {
                            const newCsrfToken = xhr.getResponseHeader("X-CSRF-Token");
                            if (newCsrfToken) {
                                const meta = document.querySelector('meta[name="csrf-token"]');
                                if (meta) {
                                    meta.setAttribute("content", newCsrfToken);
                                }
                            }

                            htmx?.trigger(document.body, "htmx:afterRequest", {
                                target: liveComponent,
                                xhr: xhr,
                            });

                            if (
                                xhr
                                    .getAllResponseHeaders()
                                    .indexOf("hx-trigger") !== -1
                            ) {
                                const triggerHeader =
                                    xhr.getResponseHeader("hx-trigger");
                                if (triggerHeader) {
                                    try {
                                        const triggers = JSON.parse(triggerHeader);
                                        Object.keys(triggers).forEach(
                                            (eventName) => {
                                                htmx?.trigger(
                                                    document.body,
                                                    eventName,
                                                    triggers[eventName]
                                                );
                                            }
                                        );
                                    } catch (e) {
                                        htmx?.trigger(document.body, triggerHeader);
                                    }
                                }
                            }

                            const emitHeader = xhr.getResponseHeader("yoyo-emit");
                            if (emitHeader) {
                                Yoyo.processEmitEvents(liveComponent, emitHeader);
                            }

                            const browserEventsHeader =
                                xhr.getResponseHeader("yoyo-browser-event");
                            if (browserEventsHeader) {
                                Yoyo.processBrowserEvents(browserEventsHeader);
                            }

                            if (xhr.responseText.trim() !== "") {
                                const temp = document.createElement("div");
                                temp.textContent = "";
                                const parsed = new DOMParser().parseFromString(xhr.responseText, "text/html");
                                const responseEl = parsed.body.firstElementChild;

                                if (responseEl) {
                                    const activeElement =
                                        /** @type {HTMLInputElement|null} */ (document.activeElement);
                                    const shouldRestoreFocus =
                                        activeElement &&
                                        liveComponent.contains(activeElement);
                                    let restoreState = null;

                                    if (
                                        shouldRestoreFocus &&
                                        (activeElement.tagName === "INPUT" ||
                                            activeElement.tagName === "TEXTAREA")
                                    ) {
                                        const inputType =
                                            (activeElement.getAttribute("type") ||
                                                "")
                                                .toLowerCase();
                                        const isTextLike =
                                            ![
                                                "checkbox",
                                                "radio",
                                                "hidden",
                                                "submit",
                                                "button",
                                                "reset",
                                                "file",
                                            ].includes(inputType);

                                        if (isTextLike) {
                                            restoreState = {
                                                id: activeElement.getAttribute(
                                                    "id"
                                                ),
                                                name: activeElement.getAttribute(
                                                    "name"
                                                ),
                                                value: activeElement.value,
                                                selectionStart:
                                                    activeElement.selectionStart,
                                                selectionEnd:
                                                    activeElement.selectionEnd,
                                            };
                                        }
                                    }

                                    liveComponent.outerHTML = responseEl.outerHTML;
                                    const processedEl = document.querySelector(targetSelector);
                                    htmx?.process(/** @type {Element} */ (processedEl));
                                    htmx?.trigger(processedEl || document.body, "htmx:afterSettle", {
                                        target: processedEl,
                                        elt: processedEl,
                                    });
                                }
                            } else {
                                YoyoEngine.trigger(liveComponent, action);
                                htmx?.trigger(document.body, "htmx:afterSwap", {
                                    target: liveComponent,
                                });
                            }
                        } else {
                            htmx?.trigger(document.body, "htmx:responseError", {
                                target: liveComponent,
                                xhr: xhr,
                            });
                        }
                    };

                    xhr.onerror = () => {
                        const liveComponent = document.querySelector(targetSelector) || yoyoComponent;
                        htmx?.trigger(document.body, "htmx:sendError", {
                            target: liveComponent,
                            xhr: xhr,
                        });
                    };

                    post();
                }
            } catch (error) {
                console.error("Error in YoYo confirmation handling:", error);
            }
        }
    }

    window.ConfirmationManager = ConfirmationManager;
})();
