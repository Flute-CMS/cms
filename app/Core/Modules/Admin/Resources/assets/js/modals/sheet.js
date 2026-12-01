// @ts-check
/** @param {FluteAdminModal} modalElement */
function closeBottomSheet(modalElement) {
    if (modalElement._closingBottomSheet) return;
    modalElement._closingBottomSheet = true;

    const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
    if (container) {
        container.style.height = '0vh';

        modalElement.classList.remove('fullscreen');

        const handleTransitionEnd = (/** @type {TransitionEvent} */ event) => {
            if (event.target === container && event.propertyName === 'height') {
                modalElement.classList.remove('bottom-sheet', 'dragging');
                removeDragEvents(modalElement);
                container.style.height = '';
                modalElement._closingBottomSheet = false;

                container.removeEventListener(
                    'transitionend',
                    handleTransitionEnd,
                );
            }
        };

        container.addEventListener('transitionend', handleTransitionEnd);
    } else {
        modalElement._closingBottomSheet = false;
    }
}

/** @param {FluteAdminModal} modalElement */
function setModalHeightSync(modalElement) {
    const content = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__content'));
    const header = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__header'));
    const footer = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__footer'));
    const dragHandle = /** @type {HTMLElement | null} */ (modalElement.querySelector('.drag-handle'));
    const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));

    if (!content || !header || !container) return;

    const contentHeightPx =
        content.scrollHeight +
        header.offsetHeight +
        (dragHandle ? dragHandle.offsetHeight : 0) +
        (footer ? footer.offsetHeight : 0);
    const windowHeightPx = window.innerHeight;
    let contentHeightVh = (contentHeightPx / windowHeightPx) * 100;

    if (contentHeightVh >= 100) {
        modalElement._startHeightVh = 100;
        modalElement._maxHeightVh = 100;
        modalElement.classList.add('fullscreen');
    } else {
        let startHeightVh = Math.min(contentHeightVh, 100);
        modalElement._startHeightVh = startHeightVh;
        modalElement._maxHeightVh = startHeightVh;
        modalElement.classList.remove('fullscreen');
    }

    container.style.height = modalElement._startHeightVh + 'vh';

    updateContentOverflow(modalElement);
}

/** @param {FluteAdminModal} modalElement */
function updateContentOverflow(modalElement) {
    const content = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__content'));
    const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));

    if (!content || !container || modalElement.hasAttribute('data-ignore-overflow')) return;

    const header = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__header'));
    const footer = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__footer'));
    const dragHandle = /** @type {HTMLElement | null} */ (modalElement.querySelector('.drag-handle'));

    const headerHeight = header ? header.offsetHeight : 0;
    const footerHeight = footer ? footer.offsetHeight : 0;
    const dragHandleHeight = dragHandle ? dragHandle.offsetHeight : 0;

    const windowHeight = window.innerHeight;
    const maxContainerHeight = isMobileDevice() ? windowHeight : Math.min(windowHeight * 0.9, windowHeight - 20);

    const maxContentHeight = maxContainerHeight - headerHeight - footerHeight - dragHandleHeight;

    const contentScrollHeight = content.scrollHeight;

    if (contentScrollHeight > maxContentHeight) {
        content.style.overflow = 'auto';

        if (isMobileDevice() && modalElement.classList.contains('bottom-sheet')) {
            modalElement.classList.add('fullscreen');
            container.style.height = '100vh';
        }
    } else {
        content.style.overflow = 'visible';
    }
}

/** @param {FluteAdminModal} modalElement */
function addDragHandle(modalElement) {
    if (modalElement.querySelector('.drag-handle')) return;

    const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
    if (!container) return;

    const dragHandle = document.createElement('div');
    dragHandle.className = 'drag-handle';
    dragHandle.innerHTML = '<span></span>';
    container.prepend(dragHandle);
}

/** @param {FluteAdminModal} modalElement */
function addDragEvents(modalElement) {
    if (modalElement._dragHandlers) return;

    const dragHandle = /** @type {HTMLElement | null} */ (modalElement.querySelector('.drag-handle'));
    if (!dragHandle) return;

    let isDragging = false;
    let startY = 0;
    let startHeightVh = 0;

    const dragStart = (/** @type {MouseEvent | TouchEvent} */ e) => {
        isDragging = true;
        startY = e.type.startsWith('touch') ? /** @type {TouchEvent} */ (e).touches[0].pageY : /** @type {MouseEvent} */ (e).pageY;
        const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
        if (container) {
            startHeightVh = (container.offsetHeight / window.innerHeight) * 100;
        }

        modalElement.classList.add('dragging');
    };

    const dragging = (/** @type {MouseEvent | TouchEvent} */ e) => {
        if (!isDragging) return;

        const currentY = e.type.startsWith('touch')
            ? /** @type {TouchEvent} */ (e).touches[0].pageY
            : /** @type {MouseEvent} */ (e).pageY;
        if (currentY === undefined) return;

        const delta = startY - currentY;
        const windowHeight = window.innerHeight;
        let newHeightVh = startHeightVh + (delta / windowHeight) * 100;

        const minHeightVh = 6;
        let maxHeightVh = (modalElement._maxHeightVh || 100) + 5;

        newHeightVh = Math.max(minHeightVh, Math.min(newHeightVh, maxHeightVh));
        const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
        if (container) {
            container.style.height = newHeightVh + 'vh';
        }
    };

    const dragEnd = () => {
        if (!isDragging) return;
        isDragging = false;
        modalElement.classList.remove('dragging');

        const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
        if (!container) return;

        const currentHeightVh =
            (container.offsetHeight / window.innerHeight) * 100;
        const sHeightVh = modalElement._startHeightVh || 50;
        const maxHeightVh = modalElement._maxHeightVh || 100;

        if (currentHeightVh < maxHeightVh / 3) {
            if (modalElement.dialogInstance) {
                modalElement.dialogInstance.hide();
            }
        } else if (currentHeightVh >= maxHeightVh - 5) {
            container.style.height = maxHeightVh + 'vh';
            if (maxHeightVh === 100) {
                modalElement.classList.add('fullscreen');
            }
        } else {
            container.style.height = sHeightVh + 'vh';
            modalElement.classList.remove('fullscreen');
        }
    };

    dragHandle.addEventListener('mousedown', dragStart);
    dragHandle.addEventListener('touchstart', dragStart, { passive: true });
    document.addEventListener('mousemove', dragging);
    document.addEventListener('touchmove', dragging, { passive: true });
    document.addEventListener('mouseup', dragEnd);
    document.addEventListener('touchend', dragEnd);

    dragHandle.setAttribute('tabindex', '0');
    dragHandle.setAttribute('role', 'button');
    if (!dragHandle.hasAttribute('aria-label')) {
        dragHandle.setAttribute('aria-label', 'Drag to resize modal');
    }
    if (!dragHandle.hasAttribute('aria-expanded')) {
        dragHandle.setAttribute('aria-expanded', 'false');
    }

    const keydown = (/** @type {KeyboardEvent} */ event) => {
        const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
        if (!container) return;

        if (event.key === ' ' || event.key === 'Enter') {
            event.preventDefault();
            if (!modalElement.classList.contains('fullscreen')) {
                container.style.height = '100vh';
                modalElement.classList.add('fullscreen');
                dragHandle.setAttribute('aria-expanded', 'true');
                dragHandle.setAttribute('aria-label', 'Collapse modal');
            } else {
                const sHeightVh = modalElement._startHeightVh || 50;
                container.style.height = sHeightVh + 'vh';
                modalElement.classList.remove('fullscreen');
                dragHandle.setAttribute('aria-expanded', 'false');
                dragHandle.setAttribute('aria-label', 'Expand modal');
            }
        }
        else if (event.key === 'Escape') {
            if (modalElement.dialogInstance) {
                modalElement.dialogInstance.hide();
            }
        }
        else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
            event.preventDefault();
            const step = 5;
            const currentHeight = parseInt(container.style.height, 10) || 0;
            const windowHeight = window.innerHeight;
            let currentHeightVh = (currentHeight / windowHeight) * 100;

            if (event.key === 'ArrowUp') {
                currentHeightVh = Math.min(100, currentHeightVh + step);
                if (currentHeightVh >= 95) {
                    modalElement.classList.add('fullscreen');
                    dragHandle.setAttribute('aria-expanded', 'true');
                }
            } else {
                currentHeightVh = Math.max(10, currentHeightVh - step);
                modalElement.classList.remove('fullscreen');
                dragHandle.setAttribute('aria-expanded', 'false');
            }

            container.style.height = currentHeightVh + 'vh';
        }
    };

    dragHandle.addEventListener('keydown', keydown);

    modalElement._dragHandlers = { dragStart, dragging, dragEnd, keydown };
}

/** @param {FluteAdminModal} modalElement */
function removeDragEvents(modalElement) {
    const handlers = modalElement._dragHandlers;

    if (handlers) {
        const dragHandle = /** @type {HTMLElement | null} */ (modalElement.querySelector('.drag-handle'));
        if (dragHandle) {
            dragHandle.removeEventListener('mousedown', handlers.dragStart);
            dragHandle.removeEventListener('touchstart', handlers.dragStart);
            if (handlers.keydown) {
                dragHandle.removeEventListener('keydown', handlers.keydown);
            }
        }
        document.removeEventListener('mousemove', handlers.dragging);
        document.removeEventListener('touchmove', handlers.dragging);
        document.removeEventListener('mouseup', handlers.dragEnd);
        document.removeEventListener('touchend', handlers.dragEnd);
        delete modalElement._dragHandlers;
    }
    // Drag handle is rendered from blade — don't remove it from DOM.
}

function lockBodyScroll() {
    document.body.classList.add('no-scroll');
}

function unlockBodyScroll() {
    document.body.classList.remove('no-scroll');
}

