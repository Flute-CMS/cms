// @ts-check
// API playground: live requests to same-origin /api/v1 with a pasted Bearer key.

(function () {
    if (window.__fluteApiKeysJs) { return; }
    window.__fluteApiKeysJs = true;

    /** @param {HTMLElement} root @returns {string} */
    function methodOf(root) {
        var checked = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-pg-method] .button-group__input:checked'));
        return checked ? checked.value : 'GET';
    }

    /** @param {HTMLElement} root */
    function syncBody(root) {
        var m = methodOf(root);
        var bodyRow = /** @type {HTMLElement|null} */ (root.querySelector('[data-pg-body-row]'));
        if (bodyRow) { bodyRow.hidden = !(m === 'POST' || m === 'PATCH'); }
    }

    // Body = key/value rows. "10" -> 10, "true"/"false" -> booleans, rest strings.
    /** @param {string} v @returns {string|number|boolean} */
    function coerce(v) {
        if (v === 'true') { return true; }
        if (v === 'false') { return false; }
        if (v !== '' && !isNaN(Number(v))) { return Number(v); }
        return v;
    }

    /** @param {HTMLElement} root @returns {string} */
    function bodyJson(root) {
        /** @type {Record<string, string|number|boolean>} */
        var out = {};
        root.querySelectorAll('[data-pg-fields] .api-pg__field-row').forEach(function (row) {
            var k = /** @type {HTMLInputElement} */ (row.querySelector('[data-pg-k]')).value.trim();
            if (k) { out[k] = coerce(/** @type {HTMLInputElement} */ (row.querySelector('[data-pg-v]')).value.trim()); }
        });
        return JSON.stringify(out);
    }

    /** @param {HTMLElement} root @param {string} k @param {unknown} v */
    function addRow(root, k, v) {
        var tpl = /** @type {HTMLTemplateElement|null} */ (root.querySelector('[data-pg-field-tpl]'));
        var list = root.querySelector('[data-pg-fields]');
        var first = tpl && tpl.content.firstElementChild;
        if (!first || !list) { return; }
        var row = /** @type {HTMLElement} */ (first.cloneNode(true));
        /** @type {HTMLInputElement} */ (row.querySelector('[data-pg-k]')).value = k || '';
        /** @type {HTMLInputElement} */ (row.querySelector('[data-pg-v]')).value = v == null ? '' : String(v);
        list.appendChild(row);
    }

    /** @param {HTMLElement} root @param {Record<string, unknown>} obj */
    function setRows(root, obj) {
        var list = root.querySelector('[data-pg-fields]');
        if (list) { list.replaceChildren(); }
        Object.keys(obj || {}).forEach(function (k) { if (k !== '') { addRow(root, k, obj[k]); } });
        if (!list || !list.children.length) { addRow(root, '', ''); }
    }

    /** @param {HTMLElement} root */
    function send(root) {
        var path = /** @type {HTMLInputElement} */ (root.querySelector('[data-pg-path]'));
        var keyEl = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-pg-key]'));
        var respBox = /** @type {HTMLElement} */ (root.querySelector('[data-pg-response]'));
        var statusEl = /** @type {HTMLElement} */ (root.querySelector('[data-pg-status]'));
        var timeEl = /** @type {HTMLElement} */ (root.querySelector('[data-pg-time]'));
        var outEl = /** @type {HTMLElement} */ (root.querySelector('[data-pg-out]'));

        var m = methodOf(root);
        var key = (keyEl && keyEl.value || '').trim();
        var keyError = /** @type {HTMLElement|null} */ (root.querySelector('[data-pg-key-error]'));
        if (keyEl && keyError) {
            keyError.hidden = key !== '';
            keyEl.setAttribute('aria-invalid', key === '' ? 'true' : 'false');
            if (key === '') {
                keyEl.focus();
                return;
            }
        }
        /** @type {Record<string, string>} */
        var headers = { 'Accept': 'application/json' };
        if (key) { headers['Authorization'] = 'Bearer ' + key; }
        /** @type {RequestInit} */
        var opts = { method: m, headers: headers };
        if (m === 'POST' || m === 'PATCH') {
            headers['Content-Type'] = 'application/json';
            opts.body = bodyJson(root);
        }

        respBox.hidden = false;
        statusEl.textContent = '…';
        statusEl.className = 'api-pg__status-badge';
        outEl.textContent = '';
        var t0 = (window.performance && performance.now) ? performance.now() : Date.now();
        // A slower earlier request must not overwrite the answer to the latest one.
        var mine = String(Number(root.dataset.pgSeq || 0) + 1);
        root.dataset.pgSeq = mine;

        fetch(path.value, opts).then(function (r) {
            return r.text().then(function (text) { return { status: r.status, text: text }; });
        }).then(function (res) {
            if (root.dataset.pgSeq !== mine) { return; }
            var dt = ((window.performance && performance.now) ? performance.now() : Date.now()) - t0;
            statusEl.textContent = String(res.status);
            statusEl.className = 'api-pg__status-badge ' + (res.status < 300 ? 'is-ok' : (res.status < 500 ? 'is-warn' : 'is-bad'));
            timeEl.textContent = Math.round(dt) + ' ms';
            try { outEl.textContent = JSON.stringify(JSON.parse(res.text), null, 2); }
            catch (e) { outEl.textContent = res.text; }
        }).catch(function (e) {
            if (root.dataset.pgSeq !== mine) { return; }
            statusEl.textContent = 'ERR';
            statusEl.className = 'api-pg__status-badge is-bad';
            outEl.textContent = 'Network error: ' + e.message;
        });
    }

    /** @param {Element} root */
    function init(root) {
        if (!(root instanceof HTMLElement) || root.dataset.pgInit) { return; }
        root.dataset.pgInit = '1';

        var method = root.querySelector('[data-pg-method]');
        var preset = /** @type {HTMLSelectElement|null} */ (root.querySelector('[data-pg-preset]'));
        var sendBtn = root.querySelector('[data-pg-send]');
        var path = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-pg-path]'));

        if (method) { method.addEventListener('change', function () { syncBody(root); }); }

        var keyInput = root.querySelector('[data-pg-key]');
        var keyError = root.querySelector('[data-pg-key-error]');
        if (keyInput instanceof HTMLElement && keyError instanceof HTMLElement) {
            var keyField = keyInput;
            var errorEl = keyError;
            keyField.addEventListener('input', function () {
                errorEl.hidden = true;
                keyField.removeAttribute('aria-invalid');
            });
        }

        if (preset) {
            var presetEl = preset;
            presetEl.addEventListener('change', function () {
                var opt = presetEl.options[presetEl.selectedIndex];
                if (!opt || !opt.value) { return; }
                var m = opt.getAttribute('data-method') || 'GET';
                var radio = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-pg-method] .button-group__input[value="' + CSS.escape(m) + '"]'));
                if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
                if (path) { path.value = opt.getAttribute('data-path') || '/api/v1'; }
                var b = opt.getAttribute('data-body');
                if (b !== null) {
                    /** @type {unknown} */
                    var parsed = {};
                    try { parsed = JSON.parse(b); } catch (e) { parsed = {}; }
                    setRows(root, parsed && typeof parsed === 'object' ? /** @type {Record<string, unknown>} */ (parsed) : {});
                }
                syncBody(root);
            });
        }

        if (sendBtn) { sendBtn.addEventListener('click', function () { send(root); }); }
        root.addEventListener('click', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            if (t.closest('[data-pg-add]')) { addRow(root, '', ''); }
            var rm = t.closest('[data-pg-remove]');
            var fieldRow = rm && rm.closest('.api-pg__field-row');
            if (fieldRow) { fieldRow.remove(); }
        });
        setRows(root, {});
        syncBody(root);
    }

    /** @param {Document|Element} ctx */
    function initAll(ctx) {
        ctx.querySelectorAll('[data-api-playground]').forEach(init);
        if (ctx instanceof Element && ctx.matches('[data-api-playground]')) { init(ctx); }
    }

    if (document.readyState !== 'loading') { initAll(document); }
    else { document.addEventListener('DOMContentLoaded', function () { initAll(document); }); }
    document.body.addEventListener('htmx:afterSettle', function (e) { initAll(e.target instanceof Element ? e.target : document); });
})();
