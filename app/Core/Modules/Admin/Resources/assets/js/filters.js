// @ts-check

/**
 * @typedef {{ setValue: (value: string|string[], silent?: boolean) => void }} AdminSelectInstance
 * @typedef {{ getInstance?: (select: HTMLSelectElement) => AdminSelectInstance|null, get?: (select: HTMLSelectElement) => AdminSelectInstance|null }} AdminSelectGlobal
 */

/**
 * Filters component - reset functionality
 *
 * @param {Document|Element} [container]
 */
function initFilters(container = document) {
    container.querySelectorAll('[data-filters]').forEach((filtersEl) => {
        if (!(filtersEl instanceof HTMLElement)) return;
        if (filtersEl.dataset.filtersInit) return;
        filtersEl.dataset.filtersInit = '1';

        const resetBtn = filtersEl.querySelector('[data-filters-reset]');
        if (resetBtn) {
            resetBtn.addEventListener('click', () => resetFilters(filtersEl));
        }
    });
}

/**
 * @param {HTMLElement} filtersEl
 */
function resetFilters(filtersEl) {
    filtersEl.querySelectorAll('[data-button-group]').forEach((group) => {
        if (!(group instanceof HTMLElement)) return;
        const defaultVal = group.dataset.default || '';
        const input = /** @type {HTMLInputElement|null} */ (group.querySelector(`input[value="${defaultVal}"]`) ||
                      group.querySelector('input[value="all"]') ||
                      group.querySelector('input:first-of-type'));
        if (input && !input.checked) {
            input.checked = true;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    filtersEl.querySelectorAll('[data-select]').forEach((select) => {
        if (!(select instanceof HTMLSelectElement)) return;
        const defaultVal = select.dataset.default || '';
        const globals = /** @type {{ Select?: AdminSelectGlobal }} */ (/** @type {unknown} */ (window));
        const fsInstance = globals.Select?.getInstance?.(select) || globals.Select?.get?.(select) || null;
        if (fsInstance && typeof fsInstance.setValue === 'function') {
            fsInstance.setValue(defaultVal, true);
        } else {
            select.value = defaultVal;
        }
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });

    filtersEl.querySelectorAll('input[type="text"], input[type="date"], input[type="number"]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) return;
        if (input.classList.contains('button-group__input')) return;
        const defaultVal = input.dataset.default || '';
        if (input.value !== defaultVal) {
            input.value = defaultVal;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    filtersEl.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
        if (!(checkbox instanceof HTMLInputElement)) return;
        if (checkbox.classList.contains('button-group__input')) return;
        const defaultVal = checkbox.dataset.default === 'true' || checkbox.dataset.default === '1';
        if (checkbox.checked !== defaultVal) {
            checkbox.checked = defaultVal;
            checkbox.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
}

document.addEventListener('DOMContentLoaded', () => initFilters());
