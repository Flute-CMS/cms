// @ts-check
/**
 * Site script as the `scripts` layer of `S.layerCode`. The draft runs only on the canvas; its last errors show here.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.layerCode || S.layerCode.panels.scripts) return;

    var h = S.layerCode.el;
    /** It speaks before the panel is open. @type {{message: string, line: number}[]} */
    var errors = [];
    /** @type {(() => void) | null} */
    var paint = null;
    var heard = false;

    function listen() {
        var channel = S.app.canvas();

        if (heard || !channel) return;
        heard = true;
        channel.on('site-script', function (data) {
            errors = Array.isArray(data.errors) ? data.errors : [];
            if (paint) paint();
        });
    }

    /** The server names a line only, counted in the trimmed text. @param {string} text @returns {Promise<StudioLintRow[]>} */
    function lint(text) {
        var lines = text.split('\n');
        var lead = (/** @type {RegExpExecArray} */ (/^\s*/.exec(text))[0].match(/\n/g) || []).length;

        return S.wire.call('studio.scripts', 'lint', { script: text }).then(function (answer) {
            var rows = (answer.events['studio:scripts.lint'] || {}).diagnostics;

            return (Array.isArray(rows) ? rows : []).map(function (/** @type {any} */ row) {
                var line = (Number(row.line) || 1) + lead;

                return { line: line, col: 1, len: Math.max((lines[line - 1] || '').length, 1), severity: 'error', message: String(row.message || ''), code: row.code };
            });
        });
    }

    /** @param {string} code @param {string} text */
    function rule(code, text) {
        var row = h('li');

        row.append(h('code', '', code), ' — ' + text);

        return row;
    }

    S.layerCode.register({
        layer: 'scripts',
        icon: 'script',
        usable: function (sheet) { return typeof sheet.revision === 'number'; },
        drafted: function (sheet) { return !!sheet.script; },
        stored: function (sheet) { return { script: String(sheet.script || '') }; },
        build: function (ctx) {
            var box = h('div', 'studio-code__block');
            var live = h('p', 'studio-code__alert');
            var help = h('ul', 'studio-code__rules');

            live.setAttribute('role', 'alert');
            live.setAttribute('data-studio-script-error', '');
            box.append(h('h3', 'studio-code__label', S.t('scripts.label')));
            help.append(rule('flute.site.ready(function () { … })', S.t('scripts.help_ready')), h('li', '', S.t('scripts.help_publish')));
            ctx.host.replaceChildren(h('p', 'studio-code__scope', S.t('scripts.scope')), box);
            ctx.editor('script', box, { lang: 'js', label: S.t('scripts.label'), lint: lint });
            ctx.host.append(ctx.alert, ctx.note, ctx.actions, live, help);

            paint = function () {
                var first = errors[0];

                live.hidden = !first;
                live.textContent = first ? S.t(first.line > 0 ? 'scripts.runtime' : 'scripts.runtime_unplaced', { line: first.line, message: first.message }) : '';
            };
            listen();
            paint();

            return function () { paint = null; };
        },
    });
})(window);
