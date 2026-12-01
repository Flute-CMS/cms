// @ts-check

/**
 * @param {Element} wrapper
 */
function initializeTable(wrapper) {
    const wrapperId = wrapper.getAttribute('yoyo:name');
    const columnsList = wrapper.querySelector('.table__columns');
    const tableId = columnsList
        ? columnsList.getAttribute('data-table-id') || wrapperId
        : wrapperId;

    const preferencesKey = `tableColumnPreferences-${tableId}`;
    const cookieKey = `columns_${tableId}`;

    /** @type {Record<string, boolean>} */
    let cookiePreferences = {};
    try {
        const cookieValue = getCookie(cookieKey);
        if (cookieValue) {
            cookiePreferences = JSON.parse(cookieValue);
            if (!cookiePreferences || typeof cookiePreferences !== 'object' || Array.isArray(cookiePreferences)) {
                cookiePreferences = {};
            }
        }
    } catch (e) {
        console.error('Error parsing cookie preferences:', e);
    }

    /** @type {Record<string, boolean>} */
    let localPreferences = {};
    try {
        localPreferences = JSON.parse(
            localStorage.getItem(preferencesKey) || '{}',
        );
        if (!localPreferences || typeof localPreferences !== 'object' || Array.isArray(localPreferences)) {
            localPreferences = {};
        }
    } catch (e) {
        console.error('Error parsing local table preferences:', e);
    }

    const preferences = { ...localPreferences, ...cookiePreferences };

    const checkboxes = /** @type {NodeListOf<HTMLInputElement>} */ (wrapper.querySelectorAll(
        '.table__columns input[type="checkbox"]',
    ));

    checkboxes.forEach((cb) => {
        const column = cb.value.replace(/_/g, '-');
        const show = preferences.hasOwnProperty(cb.value)
            ? preferences[cb.value]
            : cb.checked;
        cb.checked = show;
        toggleColumn(wrapper, column, show);
        cb.addEventListener('change', () => {
            const isChecked = cb.checked;
            preferences[cb.value] = isChecked;

            try {
                localStorage.setItem(preferencesKey, JSON.stringify(preferences));
            } catch (e) {}

            setCookie(cookieKey, JSON.stringify(preferences), 365);

            toggleColumn(wrapper, column, isChecked);
        });
    });

    /**
     * @param {Element} wrapper
     * @param {string} column
     * @param {boolean} show
     */
    function toggleColumn(wrapper, column, show) {
        const th = /** @type {HTMLElement|null} */ (wrapper.querySelector(`th[data-column="${column}"]`));
        const tds = /** @type {NodeListOf<HTMLElement>} */ (wrapper.querySelectorAll(`td[data-column="${column}"]`));

        if (!th && !tds.length) {
            return;
        }

        if (show) {
            if (th) {
                th.style.display = '';
                th.setAttribute('aria-hidden', 'false');
            }
            tds.forEach((td) => {
                td.style.display = '';
                td.setAttribute('aria-hidden', 'false');
            });
        } else {
            if (th) {
                th.style.display = 'none';
                th.setAttribute('aria-hidden', 'true');
            }
            tds.forEach((td) => {
                td.style.display = 'none';
                td.setAttribute('aria-hidden', 'true');
            });
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.yoyo-wrapper').forEach(initializeTable);
});

document.addEventListener('htmx:afterSwap', (evt) => {
    const detail = /** @type {CustomEvent<AdminHtmxDetail>} */ (evt).detail;
    const elt = detail && detail.elt;
    if (elt instanceof Element) {
        elt.querySelectorAll('#screen-container').forEach(initializeTable);
    }
});
