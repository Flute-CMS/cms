// @ts-check
/**
 * ProseMirror JSON → Markdown for fields stored as Markdown; anything the toolbar cannot produce keeps its text.
 */
(function (global) {
    'use strict';

    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});

    var ORDER = ['link', 'bold', 'italic', 'strike', 'code'];
    var DELIM = { bold: '**', italic: '*', strike: '~~' };

    /** @param {string} s */
    function escText(s) {
        return s
            .replace(/[\\`*_[\]]/g, '\\$&')
            .replace(/~~/g, '\\~\\~')
            .replace(/<(?=[A-Za-z/!?])/g, '\\<');
    }

    /** A line that would start a block (heading, quote, list, rule) stays text. */
    function escLineStart(/** @type {string} */ line) {
        return line
            .replace(/^(\s*)(#{1,6}(?=\s|$)|>|[-+](?=\s|$))/, '$1\\$2')
            .replace(/^(\s*\d+)([.)])(?=\s|$)/, '$1\\$2')
            .replace(/^(\s*)(=+\s*)$/, '$1\\$2');
    }

    /** @param {any} a @param {any} b */
    function sameMark(a, b) {
        return a.type === b.type && (a.type !== 'link' || (a.attrs && a.attrs.href) === (b.attrs && b.attrs.href));
    }

    /** @param {any} mark @param {string} text */
    function opener(mark, text) {
        if (mark.type === 'link') return '[';
        if (mark.type === 'code') return text.indexOf('`') === -1 ? '`' : '`` ';
        return DELIM[/** @type {'bold'} */ (mark.type)];
    }

    /** @param {any} mark */
    function closer(mark) {
        if (mark.type === 'link') {
            var href = String((mark.attrs && mark.attrs.href) || '');
            if (/[\s()<>]/.test(href)) href = '<' + href.replace(/[<>]/g, encodeURIComponent) + '>';
            var title = mark.attrs && mark.attrs.title ? ' "' + String(mark.attrs.title).replace(/"/g, '\\"') + '"' : '';
            return '](' + href + title + ')';
        }
        if (mark.type === 'code') return mark._wide ? ' ``' : '`';
        return DELIM[/** @type {'bold'} */ (mark.type)];
    }

    /** @param {any} n */
    function image(n) {
        var a = n.attrs || {};
        var title = a.title ? ' "' + String(a.title).replace(/"/g, '\\"') + '"' : '';
        return '![' + escText(String(a.alt || '')) + '](' + String(a.src || '') + title + ')';
    }

    /**
     * @param {any[]|undefined} nodes
     * @param {(name: string) => string} writeVar
     */
    function inline(nodes, writeVar) {
        var out = '';
        /** @type {any[]} */
        var open = [];

        function closeFrom(/** @type {number} */ i) {
            var trail = /\s+$/.exec(out);
            var ws = trail ? trail[0] : '';
            if (ws) out = out.slice(0, -ws.length);
            for (var k = open.length - 1; k >= i; k--) out += closer(open[k]);
            open.length = i;
            out += ws;
        }

        (nodes || []).forEach(function (n) {
            var marks = (n.marks || [])
                .filter(function (/** @type {any} */ m) {
                    return ORDER.indexOf(m.type) !== -1;
                })
                .sort(function (/** @type {any} */ a, /** @type {any} */ b) {
                    return ORDER.indexOf(a.type) - ORDER.indexOf(b.type);
                });
            var i = 0;
            while (i < open.length && i < marks.length && sameMark(open[i], marks[i])) i++;
            if (i < open.length) closeFrom(i);

            var isCode = marks.some(function (/** @type {any} */ m) {
                return m.type === 'code';
            });
            var text = '';
            if (n.type === 'text') text = isCode ? n.text : escText(n.text);
            else if (n.type === 'hardBreak') text = '\\\n';
            else if (n.type === 'variable') text = writeVar(n.attrs.name);
            else if (n.type === 'image') text = image(n);

            if (marks.length > open.length) {
                var lead = /^\s+/.exec(text);
                if (lead && !isCode) {
                    out += lead[0];
                    text = text.slice(lead[0].length);
                }
                if (text !== '') {
                    for (var k = open.length; k < marks.length; k++) {
                        var mark = Object.assign({}, marks[k]);
                        if (mark.type === 'code') mark._wide = text.indexOf('`') !== -1;
                        out += opener(mark, text);
                        open.push(mark);
                    }
                }
            }
            out += text;
        });
        closeFrom(0);
        return out;
    }

    /** @param {string} text @param {string} first @param {string} rest */
    function indent(text, first, rest) {
        return text
            .split('\n')
            .map(function (line, i) {
                if (i === 0) return first + line;
                return line === '' ? '' : rest + line;
            })
            .join('\n');
    }

    /** @param {any} n */
    function isList(n) {
        return n.type === 'bulletList' || n.type === 'orderedList';
    }

    /** @param {any} n */
    function plainText(n) {
        if (n.type === 'text') return n.text || '';
        return (n.content || []).map(plainText).join('');
    }

    /**
     * @param {any[]|undefined} nodes
     * @param {(name: string) => string} writeVar
     * @param {boolean=} inItem tight joins before nested lists
     */
    function blocks(nodes, writeVar, inItem) {
        var out = '';
        /** @type {unknown} */
        var prev = null;
        (nodes || []).forEach(function (n) {
            var s = block(n, writeVar);
            if (s === '') return;
            if (prev !== null) out += inItem && isList(n) ? '\n' : '\n\n';
            out += s;
            prev = n;
        });
        return out;
    }

    /**
     * @param {any} n
     * @param {(name: string) => string} writeVar
     * @returns {string}
     */
    function block(n, writeVar) {
        switch (n.type) {
            case 'paragraph':
                return inline(n.content, writeVar).split('\n').map(escLineStart).join('\n');
            case 'heading':
                return '#'.repeat((n.attrs && n.attrs.level) || 1) + ' ' + inline(n.content, writeVar);
            case 'blockquote':
                return blocks(n.content, writeVar)
                    .split('\n')
                    .map(function (l) {
                        return l === '' ? '>' : '> ' + l;
                    })
                    .join('\n');
            case 'codeBlock': {
                var code = plainText(n);
                var fence = code.indexOf('```') === -1 ? '```' : '~~~';
                return fence + ((n.attrs && n.attrs.language) || '') + '\n' + code + '\n' + fence;
            }
            case 'horizontalRule':
                return '---';
            case 'image':
                return image(n);
            case 'bulletList':
            case 'orderedList': {
                var start = n.type === 'orderedList' ? Number((n.attrs && n.attrs.start) || 1) : 0;
                return (n.content || [])
                    .map(function (/** @type {any} */ li, /** @type {number} */ i) {
                        var marker = n.type === 'orderedList' ? start + i + '. ' : '- ';
                        return indent(blocks(li.content, writeVar, true), marker, ' '.repeat(marker.length));
                    })
                    .join('\n');
            }
            case 'table':
                return table(n, writeVar);
            default:
                return n.content ? blocks(n.content, writeVar) : '';
        }
    }

    /** @param {any} n @param {(name: string) => string} writeVar */
    function table(n, writeVar) {
        var rows = (n.content || []).map(function (/** @type {any} */ row) {
            return (row.content || []).map(function (/** @type {any} */ cell) {
                return (cell.content || [])
                    .map(function (/** @type {any} */ p) {
                        return inline(p.content, writeVar);
                    })
                    .join('<br>')
                    .replace(/\\\n/g, '<br>')
                    .replace(/\n/g, ' ')
                    .replace(/\|/g, '\\|');
            });
        });
        if (!rows.length) return '';
        var width = Math.max.apply(null, rows.map(function (/** @type {string[]} */ r) { return r.length; }));
        var line = function (/** @type {string[]} */ cells) {
            var full = cells.slice();
            while (full.length < width) full.push('');
            return '| ' + full.join(' | ') + ' |';
        };
        var out = [line(rows[0]), '|' + ' --- |'.repeat(width)];
        rows.slice(1).forEach(function (/** @type {string[]} */ r) {
            out.push(line(r));
        });
        return out.join('\n');
    }

    RT.Markdown = {
        /**
         * @param {any} json editor.getJSON()
         * @param {((name: string) => string)|null=} writeVar
         */
        serialize: function (json, writeVar) {
            var body = blocks(json && json.content, writeVar || function (name) { return '{' + name + '}'; });
            return body === '' ? '' : body + '\n';
        },
    };
})(window);
