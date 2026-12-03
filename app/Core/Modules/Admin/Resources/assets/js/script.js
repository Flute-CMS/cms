// @ts-check
/** @param {string} theme */
function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
}

function detectSystemTheme() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
}

var currentTheme = getCookie('theme') || detectSystemTheme();
applyTheme(currentTheme);

const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
if (darkModeMediaQuery.addEventListener) {
    darkModeMediaQuery.addEventListener('change', (e) => {
        if (!getCookie('theme')) {
            const newTheme = e.matches ? 'dark' : 'light';
            applyTheme(newTheme);
        }
    });
}

function hideClearInputs() {
    /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('.clear-input')).forEach((el) => {
        el.style.display = 'none';
    });
}

/** @param {() => void} fn */
function onDomReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

onDomReady(function () {
    document.addEventListener('click', function (e) {
        const trigger =
            e.target instanceof Element ? /** @type {HTMLElement | null} */ (e.target.closest('.clear-input')) : null;
        if (!trigger) return;

        const inputName = trigger.getAttribute('data-input');
        /** @type {NodeListOf<HTMLInputElement>} */ (document
            .querySelectorAll(`input[name="${CSS.escape(inputName ?? '')}"]`))
            .forEach((input) => {
                input.value = '';
            });
        trigger.style.display = 'none';
    });

    document.addEventListener('input', function (e) {
        const input = e.target instanceof Element ? e.target.closest('input') : null;
        if (!input) return;

        const grandParent = input.parentElement && input.parentElement.parentElement;
        const errorElements = grandParent
            ? /** @type {NodeListOf<HTMLElement>} */ (grandParent.querySelectorAll('.input__error'))
            : [];

        if (input.value.length > 0) {
            setTimeout(() => {
                input
                    .closest('.input-wrapper > .input__field-container')
                    ?.classList.remove('has-error');
                input.setAttribute('aria-invalid', 'false');
                errorElements.forEach((el) => {
                    el.style.display = 'none';
                });
            }, 400);
        }
    });

    document.addEventListener('change', function (e) {
        const select = e.target instanceof Element ? e.target.closest('select') : null;
        if (!select) return;

        const wrapper = select.closest('.field--select, .select-wrapper');
        if (!wrapper) return;

        wrapper.querySelectorAll('.has-error').forEach((el) => {
            el.classList.remove('has-error');
        });
        /** @type {NodeListOf<HTMLElement>} */ (wrapper.querySelectorAll('.select__error, .input__error')).forEach((el) => {
            el.style.display = 'none';
        });
    });

    document.addEventListener('keypress', function (e) {
        const input =
            e.target instanceof Element
                ? e.target.closest('input[data-numeric="true"]')
                : null;
        if (!input) return;

        const withDots = input.getAttribute('data-with-dots');
        const dotsAllowed = withDots !== null && withDots !== '' && withDots !== 'false';
        const charCode = e.which || e.keyCode;

        if (
            (charCode < 48 || charCode > 57) &&
            !(dotsAllowed && charCode === 46) &&
            charCode > 31
        ) {
            e.preventDefault();
        }
    });

    // focusout, not blur: blur does not bubble, so delegation from document needs focusout.
    document.addEventListener('focusout', function (e) {
        const input =
            e.target instanceof Element
                ? /** @type {HTMLInputElement | null} */ (e.target.closest('input[data-min], input[data-max]'))
                : null;
        if (!input) return;

        const min = parseFloat(/** @type {string} */ (input.getAttribute('data-min')));
        const max = parseFloat(/** @type {string} */ (input.getAttribute('data-max')));
        const value = parseFloat(input.value);

        if (!isNaN(min) && value < min) input.value = String(min);
        if (!isNaN(max) && value > max) input.value = String(max);
    });

    hideClearInputs();
});

/** @type {NonNullable<typeof htmx>} */ (htmx).onLoad(function () {
    hideClearInputs();
});

document.addEventListener('reRenderComponent', function (event) {
    const componentId = /** @type {CustomEvent<{ componentId?: string }[] | undefined>} */ (event).detail?.[0]?.componentId;
    if (!componentId) return;
    const component = document.getElementById(componentId);
    if (component) {
        /** @type {NonNullable<typeof htmx>} */ (htmx).ajax('GET', window.location.href, {
            target: `#${componentId}`,
            swap: 'innerHTML',
        });
    }
});

document.body.addEventListener('change', function (e) {
    const target = /** @type {HTMLInputElement} */ (e.target);
    if (target.classList.contains('language-card__input')) {
        const card = target.closest('.language-card');
        if (card) {
            card.classList.toggle('language-card--active', target.checked);
        }
    }
});

(function () {
    /** @param {Element | null | undefined} root */
    function scrollToFirstError(root) {
        var errorField = (root || document).querySelector('.has-error, .input__error, .select__error, .textarea__error');
        if (!errorField) return;

        var container = errorField.closest('.input-wrapper, .field, .form-field');
        var target = /** @type {HTMLElement} */ (container || errorField);

        var modal = target.closest('[data-a11y-dialog]');
        if (modal) {
            var scrollable = /** @type {HTMLElement} */ (modal.querySelector('.modal-body, [data-a11y-dialog-content]') || modal);
            var offset = target.offsetTop - scrollable.offsetTop - 20;
            scrollable.scrollTo({ top: Math.max(0, offset), behavior: 'smooth' });
        } else {
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        target.classList.add('field-shake');
        setTimeout(function () { target.classList.remove('field-shake'); }, 600);
    }

    document.body.addEventListener('htmx:afterSettle', function (e) {
        const detail = /** @type {FluteAdminHtmxEvent} */ (e).detail;
        const t = detail && detail.target;
        setTimeout(function () { scrollToFirstError(t); }, 80);
    });
})();