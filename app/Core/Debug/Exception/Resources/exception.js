// @ts-check
(function () {
    const found = document.getElementById('flute-exception-overlay') || document.getElementById('flute-exception');
    if (!found) return;
    const root = found;

    var boot = __FX_BOOT__;
    var t = boot.i18n || {};

    /** @param {string} selector @returns {HTMLElement|null} */
    var $ = function (selector) { return root.querySelector(selector); };
    /** @param {string} selector @returns {HTMLElement[]} */
    var $$ = function (selector) { return Array.prototype.slice.call(root.querySelectorAll(selector)); };

    var framesEl = $('#fx-frames');
    var countEl = $('#fx-frame-count');
    var vendorEl = /** @type {HTMLInputElement|null} */ ($('#fx-show-vendor'));

    /** @param {string} tag @param {string} [className] @param {string|null} [text] @returns {HTMLElement} */
    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }

    /** @param {number} index @returns {Partial<FluteFxLink>} */
    function link(index) {
        return (boot.chain && boot.chain[index]) || { frames: [] };
    }

    /** @param {number} chainIndex @param {number} frameIndex @returns {Partial<FluteFxFrame>|null} */
    function frameAt(chainIndex, frameIndex) {
        var frames = link(chainIndex).frames || [];
        for (var i = 0; i < frames.length; i++) {
            if (frames[i].index === frameIndex) return frames[i];
        }
        return null;
    }

    /** @param {string} text @returns {Promise<unknown>} */
    function copy(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).catch(function () { return legacyCopy(text); });
        }
        return legacyCopy(text) ? Promise.resolve() : Promise.reject(new Error('copy failed'));
    }

    /** @param {string} text @returns {boolean} */
    function legacyCopy(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        area.style.opacity = '0';
        (root || document.body).appendChild(area);
        area.select();
        area.setSelectionRange(0, area.value.length);
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        area.remove();
        return ok;
    }

    /** @type {HTMLElement|null} */
    var toastEl = null;
    /** @type {ReturnType<typeof setTimeout>|undefined} */
    var toastTimer;

    /** @param {string} message */
    function toast(message) {
        if (!toastEl) {
            toastEl = el('div', 'fx-toast');
            root.appendChild(toastEl);
        }
        const shown = toastEl;
        shown.textContent = message;
        shown.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { shown.classList.remove('is-visible'); }, 1400);
    }

    /** @param {string|undefined} text @param {Element|null} button */
    function copyAndReport(text, button) {
        if (!text) return;
        copy(text).then(function () {
            toast(t['action.copied'] || 'Copied');
            if (button) {
                button.classList.add('is-copied');
                setTimeout(function () { button.classList.remove('is-copied'); }, 1400);
            }
        }).catch(function () {
            toast(t['action.copy_failed'] || 'Copy failed');
        });
    }

    /** @param {FluteFxCodeRow} row @returns {HTMLElement} */
    function codeLine(row) {
        var line = el('div', 'fx-line' + (row.highlight ? ' hl' : ''));
        line.appendChild(el('span', 'fx-ln', String(row.no)));
        var pre = el('pre', 'fx-code');
        if (row.html) {
            pre.insertAdjacentHTML('afterbegin', row.html);
        } else {
            pre.textContent = String(row.code || '');
        }
        line.appendChild(pre);
        return line;
    }

    /** @param {FluteFxCodeRow[]} rows @returns {HTMLElement} */
    function renderCode(rows) {
        var wrap = el('div', 'fx-code-wrap');
        if (!rows.length) {
            wrap.appendChild(el('div', 'fx-empty fx-empty--pad', t['code.empty'] || 'Source is not available'));
            return wrap;
        }
        rows.forEach(function (row) { wrap.appendChild(codeLine(row)); });
        return wrap;
    }

    /** @param {unknown[]} args @returns {HTMLElement} */
    function renderArgs(args) {
        var box = el('div', 'fx-args');
        box.appendChild(el('div', 'fx-args-title', t['args.title'] || 'Arguments'));
        args.forEach(function (arg, i) {
            var row = el('div', 'fx-arg');
            row.appendChild(el('span', 'fx-arg-idx', '#' + i));
            row.appendChild(el('code', '', String(arg)));
            box.appendChild(row);
        });
        return box;
    }

    /** @param {HTMLElement} node @param {Partial<FluteFxFrame>} frame */
    function fill(node, frame) {
        var body = node.querySelector('.fx-frame-body');
        if (!body || body.hasChildNodes()) return;

        var file = frame.file || 'internal';
        var where = frame.line ? file + ':' + frame.line : file;
        var bar = el('div', 'fx-frame-bar');
        bar.appendChild(el('span', 'fx-frame-path', where));
        var tpl = /** @type {HTMLTemplateElement|null} */ ($('#fx-tpl-actions'));
        var proto = tpl && tpl.content.firstElementChild;
        if (proto) {
            var actions = /** @type {HTMLElement} */ (proto.cloneNode(true));
            var editor = /** @type {HTMLAnchorElement|null} */ (actions.querySelector('[data-fx-editor]'));
            if (editor && frame.abs) {
                editor.href = 'vscode://file/' + String(frame.abs).replace(/\\/g, '/') + (frame.line ? ':' + frame.line : '');
            } else if (editor) {
                editor.remove();
            }
            var copyBtn = /** @type {HTMLElement|null} */ (actions.querySelector('[data-fx-copy-text]'));
            if (copyBtn) copyBtn.dataset.fxCopyText = where;
            bar.appendChild(actions);
        }
        body.appendChild(bar);
        body.appendChild(renderCode(Array.isArray(frame.code) ? frame.code : []));
        if (Array.isArray(frame.args) && frame.args.length) body.appendChild(renderArgs(frame.args));
    }

    /** @param {HTMLElement} node @param {boolean} open */
    function toggle(node, open) {
        node.classList.toggle('is-open', open);
        var head = node.querySelector('.fx-frame-head');
        if (head) head.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!open) return;

        var chainIndex = Number(node.dataset.chain);
        var frame = frameAt(chainIndex, Number(node.dataset.frame));
        if (!frame) {
            var entry = link(chainIndex);
            frame = { file: entry.file, abs: entry.abs, line: entry.line, code: entry.code, args: [] };
        }
        fill(node, frame);

        // Centre the failing line inside the code box, never scroll the page.
        var code = node.querySelector('.fx-code-wrap');
        var hl = /** @type {HTMLElement|null} */ (code && code.querySelector('.fx-line.hl'));
        if (code && hl) code.scrollTop = Math.max(0, hl.offsetTop - code.clientHeight / 2 + hl.offsetHeight / 2);
    }

    /** @param {boolean} on */
    function showVendor(on) {
        root.classList.toggle('fx-vendor-on', on);
        if (vendorEl) vendorEl.checked = on;
    }

    /** @param {number} chainIndex */
    function selectChain(chainIndex) {
        $$('.fx-chain-btn').forEach(function (btn) {
            btn.classList.toggle('is-active', Number(btn.dataset.chain) === chainIndex);
        });
        var pane = /** @type {HTMLElement|null} */ (null);
        $$('.fx-chain-pane').forEach(function (node) {
            node.hidden = Number(node.dataset.chainPane) !== chainIndex;
            if (!node.hidden) pane = node;
        });
        if (countEl && boot.counts && boot.counts[chainIndex]) countEl.textContent = boot.counts[chainIndex];
        if (!pane || pane.querySelector('.fx-frame.is-open')) return;

        var entry = link(chainIndex);
        var first = typeof entry.app === 'number' ? entry.app : 0;
        var node = /** @type {HTMLElement|null} */ (pane.querySelector('.fx-frame[data-frame="' + first + '"]') || pane.querySelector('.fx-frame'));
        if (node) toggle(node, true);
    }

    framesEl && framesEl.addEventListener('click', function (event) {
        var head = event.target instanceof Element && event.target.closest('.fx-frame-head');
        var node = head && head.parentElement;
        if (!node) return;
        toggle(node, !node.classList.contains('is-open'));
    });

    vendorEl && vendorEl.addEventListener('change', function () { showVendor(!!vendorEl && vendorEl.checked); });

    var chainEl = $('#fx-chain');
    chainEl && chainEl.addEventListener('click', function (event) {
        var btn = event.target instanceof Element && /** @type {HTMLElement|null} */ (event.target.closest('.fx-chain-btn'));
        if (!btn) return;
        selectChain(Number(btn.dataset.chain));
    });

    root.addEventListener('click', function (event) {
        var target = /** @type {Element} */ (event.target);
        var cause = /** @type {HTMLElement|null} */ (target.closest('.fx-cause'));
        if (cause) {
            selectChain(Number(cause.dataset.chain));
            var work = $('#fx-stack');
            if (work) work.scrollIntoView({ block: 'start', behavior: 'smooth' });
            return;
        }

        var reportBtn = /** @type {HTMLElement|null} */ (target.closest('[data-fx-copy]'));
        if (reportBtn) {
            var reports = boot.reports || {};
            copyAndReport(reportBtn.dataset.fxCopy === 'ai' ? reports.ai : reports.markdown, reportBtn);
            return;
        }

        var textBtn = /** @type {HTMLElement|null} */ (target.closest('[data-fx-copy-text]'));
        if (textBtn) {
            copyAndReport(textBtn.dataset.fxCopyText || '', textBtn);
        }
    });

    $$('[data-fx-theme-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('flute-exception-theme', next); } catch (e) {}
        });
    });

    var closeBtn = $('[data-fx-close]');
    if (closeBtn && root.id === 'flute-exception-overlay') {
        var close = function () {
            root.remove();
            document.documentElement.classList.remove('fx-overlay-open');
        };
        closeBtn.hidden = false;
        closeBtn.title = 'Esc';
        closeBtn.addEventListener('click', close);
        document.addEventListener('keydown', function onEsc(/** @type {KeyboardEvent} */ ev) {
            if (ev.key !== 'Escape') return;
            close();
            document.removeEventListener('keydown', onEsc);
        });
        // Scrim click. mousedown+click on the SAME scrim target, so a selection
        // drag that starts inside the panel and ends on the scrim never closes it.
        var pressedScrim = false;
        root.addEventListener('mousedown', function (ev) {
            pressedScrim = ev.target === root;
        });
        root.addEventListener('click', function (ev) {
            if (pressedScrim && ev.target === root) close();
            pressedScrim = false;
        });
    }

    $$('.fx-frame.is-open').forEach(function (node) {
        toggle(node, true);
        if (node.classList.contains('is-vendor')) showVendor(true);
    });
})();
