// @ts-check
// Reloads on return from t.me so the status line is current.
(function () {
    if (/** @type {any} */ (window).__fluteTelegramLink) return;
    /** @type {any} */ (window).__fluteTelegramLink = true;

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-telegram-link')) return;
        window.addEventListener('focus', function () { window.location.reload(); }, { once: true });
    });
})();
