// @ts-check

(() => {
    'use strict';

    if (window.__fluteThemeStepsInitialized) return;
    window.__fluteThemeStepsInitialized = true;

    const { raf, getContainer, getStepsId, isLinear, getStepItems, getActiveIndex, getStepPanel, updateProgress, updateLinearLocks, validatePanel } = /** @type {FluteStepsKit} */ (window.__fluteStepsKit);

    /**
     * @param {Element | null} container
     * @param {Element | null | undefined} targetItem
     * @param {{ force?: boolean }} [options]
     */
    const activateStep = (container, targetItem, options) => {
        if (!container || !targetItem) return false;
        options = options || {};

        const items = getStepItems(container);
        const targetIdx = items.indexOf(targetItem);
        if (targetIdx === -1) return false;

        const activeIdx = getActiveIndex(items);
        if (targetIdx === activeIdx && !options.force) return false;

        // Linear mode: no skip ahead beyond completed + 1
        if (isLinear(container) && !options.force) {
            let furthestCompleted = -1;
            items.forEach((item, i) => {
                if (item.classList.contains('completed')) furthestCompleted = i;
            });

            const maxAllowed = Math.max(activeIdx + 1, furthestCompleted + 1);
            if (targetIdx > maxAllowed) {
                return false;
            }
        }

        const stepId = targetItem.getAttribute('data-step-id');
        const stepsId = getStepsId(container);

        const movingForward = targetIdx > activeIdx;
        if (movingForward && !options.force) {
            const activeItem = activeIdx >= 0 ? items[activeIdx] : null;
            const activeStepId = activeItem?.getAttribute('data-step-id');
            const activePanel = activeStepId ? getStepPanel(container, activeStepId) : null;

            if (!validatePanel(activePanel)) {
                return false;
            }
        }

        const beforeEvent = new CustomEvent('steps:before-change', {
            bubbles: true,
            cancelable: true,
            detail: {
                stepsId,
                stepId,
                stepIndex: targetIdx,
                stepName: targetItem.getAttribute('data-step-heading'),
                fromIndex: activeIdx,
                fromName: activeIdx >= 0 ? items[activeIdx]?.getAttribute('data-step-heading') : null,
            },
        });
        if (!container.dispatchEvent(beforeEvent)) return false;

        items.forEach((item, i) => {
            item.classList.remove('active');
            const trigger = item.querySelector('.step-item__trigger');
            if (trigger) trigger.setAttribute('aria-current', 'false');

            if (i < targetIdx) {
                item.classList.add('completed');
            } else if (i > targetIdx && isLinear(container)) {
                item.classList.remove('completed');
            }
        });

        targetItem.classList.add('active');
        targetItem.classList.remove('completed');
        const trigger = targetItem.querySelector('.step-item__trigger');
        if (trigger) trigger.setAttribute('aria-current', 'step');

        showPanel(container, stepId);

        const url = trigger?.getAttribute('data-step-url');
        if (url) {
            lazyLoadPanel(container, stepId, url);
        }

        updateProgress(container);
        updateLinearLocks(container);

        container.dispatchEvent(
            new CustomEvent('steps:change', {
                bubbles: true,
                detail: {
                    stepsId,
                    stepId,
                    stepIndex: targetIdx,
                    stepName: targetItem.getAttribute('data-step-heading'),
                    totalSteps: items.length,
                    isLast: targetIdx === items.length - 1,
                    isFirst: targetIdx === 0,
                },
            }),
        );

        if (targetIdx === items.length - 1) {
            container.dispatchEvent(
                new CustomEvent('steps:complete', {
                    bubbles: true,
                    detail: { stepsId, stepId },
                }),
            );
        }

        return true;
    };

    /**
     * @param {Element | null} container
     * @param {string | null} stepId
     */
    const showPanel = (container, stepId) => {
        if (!container || !stepId) return;
        const content = container.querySelector('.steps-content');
        if (!content) return;

        content.querySelectorAll(/** @type {'div'} */ (':scope > .step-panel')).forEach((panel) => {
            panel.classList.remove('active');
            panel.style.display = 'none';
        });

        const target = /** @type {HTMLElement | null} */ (getStepPanel(container, stepId));
        if (target) {
            target.classList.add('active');
            target.style.display = '';
        }
    };

    /**
     * @param {Element} container
     * @param {string | null} stepId
     * @param {string} url
     */
    const lazyLoadPanel = (container, stepId, url) => {
        const panel = getStepPanel(container, stepId);
        if (!panel) return;

        if (panel.getAttribute('data-step-loaded') === '1') return;

        if (typeof htmx !== 'undefined') {
            panel.setAttribute('hx-get', url);
            panel.setAttribute('hx-swap', 'innerHTML');
            panel.setAttribute('hx-trigger', 'load');
            htmx.process(panel);
            htmx.trigger(panel, 'load');
        } else {
            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'HX-Request': 'true',
                },
            })
                .then((r) => r.text())
                .then((html) => {
                    panel.innerHTML = html;
                    panel.setAttribute('data-step-loaded', '1');
                })
                .catch(() => {});
        }
    };

    /** @param {Event} e */
    const onStepClick = (e) => {
        const trigger = /** @type {HTMLButtonElement | null | undefined} */ (/** @type {Element} */ (e.target).closest?.('.step-item__trigger'));
        if (!trigger) return;

        const item = trigger.closest('.step-item');
        if (!item) return;
        if (
            trigger.disabled ||
            trigger.getAttribute('aria-disabled') === 'true'
        )
            return;

        const container = getContainer(item);
        if (!container) return;

        e.preventDefault();
        activateStep(container, item);
    };

    document.addEventListener('click', onStepClick, true);

    document.addEventListener('click', (e) => {
        const target = /** @type {Element} */ (e.target);
        const nextBtn = target.closest?.('[data-steps-next]');
        const prevBtn = target.closest?.('[data-steps-prev]');
        const btn = nextBtn || prevBtn;
        if (!btn) return;

        const container = getContainer(btn);
        if (!container) return;

        const items = getStepItems(container);
        const activeIdx = getActiveIndex(items);
        if (activeIdx === -1) return;

        const targetIdx = nextBtn ? activeIdx + 1 : activeIdx - 1;
        if (targetIdx < 0 || targetIdx >= items.length) return;

        activateStep(container, items[targetIdx]);
    });

    document.addEventListener('keydown', (e) => {
        const trigger = /** @type {HTMLElement | null | undefined} */ (/** @type {Element} */ (e.target).closest?.('.step-item__trigger'));
        if (!trigger) return;

        const item = trigger.closest('.step-item');
        const container = getContainer(item);
        if (!container) return;

        const items = getStepItems(container).filter(
            (i) =>
                !i.classList.contains('is-disabled') &&
                !i.classList.contains('is-locked'),
        );
        const triggers = items.map((i) =>
            /** @type {HTMLElement | null} */ (i.querySelector('.step-item__trigger')),
        );
        const idx = triggers.indexOf(trigger);
        if (idx === -1) return;

        let next;
        switch (e.key) {
            case 'ArrowRight':
            case 'ArrowDown':
                next = triggers[(idx + 1) % triggers.length];
                break;
            case 'ArrowLeft':
            case 'ArrowUp':
                next = triggers[(idx - 1 + triggers.length) % triggers.length];
                break;
            case 'Home':
                next = triggers[0];
                break;
            case 'End':
                next = triggers[triggers.length - 1];
                break;
            case 'Enter':
            case ' ':
                e.preventDefault();
                trigger.click();
                return;
            default:
                return;
        }

        e.preventDefault();
        next?.focus();
    });

    /** @typedef {string | Element | null} StepsTarget */

    window.FluteSteps = {
        /**
         * @param {StepsTarget} container
         * @param {string} stepName
         */
        goTo(container, stepName) {
            if (typeof container === 'string') {
                container = document.querySelector(
                    `[data-steps-id="${CSS.escape(container)}"]`,
                );
            }
            if (!container) return false;
            const item = container.querySelector(
                `.step-item[data-step-heading="${stepName}"]`,
            );
            return activateStep(container, item, { force: true });
        },

        /**
         * @param {StepsTarget} container
         * @param {number} index
         */
        goToIndex(container, index) {
            if (typeof container === 'string') {
                container = document.querySelector(
                    `[data-steps-id="${CSS.escape(container)}"]`,
                );
            }
            if (!container) return false;
            const items = getStepItems(container);
            if (index < 0 || index >= items.length) return false;
            return activateStep(container, items[index]);
        },

        /** @param {StepsTarget} container */
        next(container) {
            if (typeof container === 'string') {
                container = document.querySelector(
                    `[data-steps-id="${CSS.escape(container)}"]`,
                );
            }
            if (!container) return false;
            const items = getStepItems(container);
            const idx = getActiveIndex(items);
            if (idx === -1 || idx >= items.length - 1) return false;
            return activateStep(container, items[idx + 1]);
        },

        /** @param {StepsTarget} container */
        prev(container) {
            if (typeof container === 'string') {
                container = document.querySelector(
                    `[data-steps-id="${CSS.escape(container)}"]`,
                );
            }
            if (!container) return false;
            const items = getStepItems(container);
            const idx = getActiveIndex(items);
            if (idx <= 0) return false;
            return activateStep(container, items[idx - 1]);
        },

        /** @param {StepsTarget} container */
        reset(container) {
            if (typeof container === 'string') {
                container = document.querySelector(
                    `[data-steps-id="${CSS.escape(container)}"]`,
                );
            }
            if (!container) return false;
            const items = getStepItems(container);
            items.forEach((item) => {
                item.classList.remove('active', 'completed', 'is-locked');
            });
            if (items[0]) {
                return activateStep(container, items[0], { force: true });
            }
            return false;
        },

        /** @param {StepsTarget} container */
        getActive(container) {
            if (typeof container === 'string') {
                container = document.querySelector(
                    `[data-steps-id="${CSS.escape(container)}"]`,
                );
            }
            if (!container) return null;
            const items = getStepItems(container);
            const idx = getActiveIndex(items);
            if (idx === -1) return null;
            return {
                index: idx,
                name: items[idx].getAttribute('data-step-heading'),
                element: items[idx],
                isFirst: idx === 0,
                isLast: idx === items.length - 1,
            };
        },
    };

    /** @param {Element | null} container */
    const initSteps = (container) => {
        if (!container) return;
        if (container.getAttribute('data-steps-init') === '1') return;
        container.setAttribute('data-steps-init', '1');

        const items = getStepItems(container);
        if (!items.length) return;

        const list = /** @type {HTMLElement | null} */ (container.querySelector('.steps-list'));
        if (list) {
            list.style.setProperty('--steps-count', String(items.length));
        }

        const hasActive = items.some((i) => i.classList.contains('active'));
        if (!hasActive) {
            items[0].classList.add('active');
            const trigger = items[0].querySelector('.step-item__trigger');
            if (trigger) trigger.setAttribute('aria-current', 'step');
        }

        const activeItem = items.find((i) => i.classList.contains('active'));
        if (activeItem) {
            const stepId = activeItem.getAttribute('data-step-id');
            showPanel(container, stepId);

            const trigger = activeItem.querySelector('.step-item__trigger');
            const url = trigger?.getAttribute('data-step-url');
            if (url) lazyLoadPanel(container, stepId, url);
        }

        updateProgress(container);
        updateLinearLocks(container);
    };

    /** @param {ParentNode | null} [root] */
    const processStepsIn = (root) => {
        const scope = root || document;
        const containers = scope.querySelectorAll?.('.steps-container') || [];
        containers.forEach(initSteps);
    };

    const onReady = () => processStepsIn(document);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', onReady, { once: true });
    } else {
        onReady();
    }

    if (typeof htmx !== 'undefined') {
        htmx.on('htmx:afterSwap', (event) => {
            const swapped = /** @type {Element | null} */ (/** @type {CustomEvent<{ target?: Element } | undefined>} */ (event).detail?.target || event.target);
            if (!swapped) return;

            if (swapped.classList?.contains('step-panel')) {
                swapped.setAttribute('data-step-loaded', '1');
            }

            if (swapped.classList?.contains('steps-container')) {
                initSteps(swapped);
            } else if ('querySelectorAll' in swapped) {
                processStepsIn(swapped);
            }
        });

        htmx.on('htmx:historyRestore', () => {
            raf(() => processStepsIn(document));
        });
    }
})();
