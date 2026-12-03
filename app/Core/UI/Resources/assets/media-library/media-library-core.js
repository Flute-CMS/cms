// @ts-check
/**
 * Media library shared runtime for the picker chunks: config and strings come from admin::partials.media-library; nothing here knows the host shell.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.__fluteMedia) return;

    /** @type {FluteMediaConfig|null} */
    var cfg = null;

    /** @returns {FluteMediaConfig} */
    function config() {
        if (cfg) return cfg;
        var tag = doc.getElementById('flute-media-config');
        /** @type {Partial<FluteMediaConfig>} */
        var raw;
        try {
            raw = JSON.parse((tag && tag.textContent) || '{}');
        } catch (e) {
            raw = {};
        }
        raw.urls = raw.urls || {};
        raw.text = raw.text || {};
        raw.types = raw.types || {};
        raw.uploadExt = raw.uploadExt || ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        cfg = /** @type {FluteMediaConfig} */ (raw);
        return cfg;
    }

    /**
     * @param {string} key
     * @param {Object<string, string|number>} [repl]
     */
    function t(key, repl) {
        var s = config().text[key];
        if (typeof s !== 'string' || s === '') s = key;
        if (repl) {
            Object.keys(repl).forEach(function (k) {
                s = s.split(':' + k).join(String(repl[k]));
            });
        }
        return s;
    }

    /**
     * @param {string} tag
     * @param {string} [cls]
     * @param {string} [text]
     * @returns {HTMLElement}
     */
    function el(tag, cls, text) {
        var node = doc.createElement(tag);
        if (cls) node.className = cls;
        if (text != null) node.textContent = text;
        return node;
    }

    /** A server-rendered <x-icon> from the partial's templates. @param {string} name */
    function icon(name) {
        var span = el('span', 'flute-mlib__icon');
        span.setAttribute('aria-hidden', 'true');
        var tpl = doc.querySelector('template[data-flute-media-icon="' + name + '"]');
        if (tpl instanceof HTMLTemplateElement) span.appendChild(tpl.content.cloneNode(true));
        return span;
    }

    /**
     * @param {string} label
     * @param {{icon?: string, cls?: string, title?: string}} [o]
     */
    function button(label, o) {
        var opts = o || {};
        var b = /** @type {HTMLButtonElement} */ (el('button', 'flute-mlib__btn' + (opts.cls ? ' ' + opts.cls : '')));
        b.type = 'button';
        if (opts.icon) b.appendChild(icon(opts.icon));
        if (label) b.appendChild(el('span', '', label));
        if (opts.title) {
            b.title = opts.title;
            b.setAttribute('aria-label', opts.title);
        }
        return b;
    }

    function csrf() {
        var c = config().csrf;
        if (c) return c;
        var m = doc.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') || '' : '';
    }

    /** @param {Response} r */
    function parse(r) {
        return r
            .json()
            .catch(function () { return null; })
            .then(function (data) {
                if (r.ok && data && data.success) return data;
                throw failure(r.status, data);
            });
    }

    /** @param {number} status @param {{ message?: string, usage?: string[] }|null} data */
    function failure(status, data) {
        var err = /** @type {FluteMediaError} */ (new Error((data && data.message) || t('errors.network')));
        err.status = status;
        err.usage = (data && data.usage) || [];
        return err;
    }

    /** @param {Object<string, any>} params */
    function qs(params) {
        return Object.keys(params)
            .filter(function (k) { return params[k] !== '' && params[k] != null; })
            .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); })
            .join('&');
    }

    /** @param {string} url @param {Object<string, any>} params */
    function getJson(url, params) {
        return global
            .fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + qs(params), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            })
            .then(parse);
    }

    /**
     * POST a form with progress. Resolves with the JSON payload.
     * @param {string} url
     * @param {FormData} form
     * @param {(fraction: number) => void} [onProgress]
     */
    function send(url, form, onProgress) {
        var restarts = 0;
        return new Promise(function attempt(resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            xhr.withCredentials = true;
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-Token', csrf());
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            if (onProgress) {
                xhr.upload.addEventListener('progress', function (e) {
                    if (e.lengthComputable) onProgress(e.loaded / e.total);
                });
            }
            xhr.addEventListener('load', function () {
                var again = function () { attempt(resolve, reject); };
                if (global.FluteElevation && global.FluteElevation.restartRetry(xhr, restarts++, 'POST', url, again)) return;
                var data = null;
                try {
                    data = JSON.parse(xhr.responseText);
                } catch (e) {
                    data = null;
                }
                if (xhr.status >= 200 && xhr.status < 300 && data && data.success) resolve(data);
                else reject(failure(xhr.status, data));
            });
            xhr.addEventListener('error', function () { reject(failure(0, null)); });
            form.set('_csrf_token', csrf());
            xhr.send(form);
        });
    }

    /** @param {Object<string, string|Blob>} fields */
    function form(fields) {
        var f = new FormData();
        Object.keys(fields).forEach(function (k) { f.append(k, fields[k]); });
        return f;
    }

    /** @type {FluteMediaRuntime["api"]} */
    var api = {
        list: function (params, folder) {
            // Always sent: the root is an empty `folder`, without it the whole library answers.
            return getJson(config().urls.list + (folder == null ? '' : '?folder=' + encodeURIComponent(folder)), params);
        },
        item: function (name) { return getJson(config().urls.item, { name: name }).then(function (d) { return d.item; }); },
        upload: function (file, accept, onProgress, folder) {
            return send(config().urls.upload, form({ file: file, accept: accept.join(','), folder: folder || '' }), onProgress)
                .then(function (d) { return d.item; });
        },
        uploadUrl: function (url, accept, folder) {
            return send(config().urls.upload, form({ url: url, accept: accept.join(','), folder: folder || '' }))
                .then(function (d) { return d.item; });
        },
        replace: function (name, file, onProgress) {
            return send(config().urls.replace, form({ name: name, file: file }), onProgress)
                .then(function (d) { return d.item; });
        },
        meta: function (name, alt, title) {
            return send(config().urls.meta, form({ name: name, alt: alt, title: title })).then(function (d) { return d.item; });
        },
        remove: function (name) { return send(config().urls.delete, form({ name: name })); },
        /** @param {number[]|null} focus [x, y] percent, null = centre */
        focus: function (name, focus) {
            return send(config().urls.focus, form({ name: name, focus: focus ? focus.join(',') : '' }))
                .then(function (d) { return d.item; });
        },
        folders: function (of) { return getJson(config().urls.folders, { of: of }); },
        folder: function (action, path, name) {
            return send(config().urls.folders, form({ do: action, path: path, name: name }));
        },
        move: function (names, folder) {
            return send(config().urls.move, form({ names: names.join(','), folder: folder }));
        },
        crop: function (name, rect) {
            return send(config().urls.crop, form({
                name: name,
                x: String(rect.x),
                y: String(rect.y),
                width: String(rect.width),
                height: String(rect.height),
            })).then(function (d) { return d.item; });
        },
    };

    /** @param {number|undefined} bytes */
    function size(bytes) {
        if (!bytes && bytes !== 0) return '';
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    /** @param {number|undefined} sec */
    function date(sec) {
        if (!sec) return '';
        try {
            return new Intl.DateTimeFormat(config().locale || undefined, { dateStyle: 'medium', timeStyle: 'short' })
                .format(new Date(sec * 1000));
        } catch (e) {
            return new Date(sec * 1000).toLocaleString();
        }
    }

    /** @param {FluteMediaItem|null|undefined} item */
    function dims(item) {
        return item && item.width && item.height ? item.width + ' × ' + item.height : '';
    }

    /** Lower-case extension of a file name ('' when none). @param {string} name */
    function ext(name) {
        var m = /\.([a-z0-9]+)$/i.exec(String(name || ''));
        return m ? m[1].toLowerCase() : '';
    }

    /** jpg and jpeg are one format. @param {string} e */
    function family(e) {
        return e === 'jpeg' ? 'jpg' : e;
    }

    /**
     * Extensions a picker takes, from an `accept` option: a list, a comma
     * string of extensions or MIME types, or `image/*` (= every upload type).
     * @param {any} accept
     * @returns {string[]}
     */
    function acceptList(accept) {
        var all = config().uploadExt.slice();
        if (!accept || accept === 'image/*') return all;
        var raw = Array.isArray(accept) ? accept : String(accept).split(',');
        /** @type {string[]} */
        var out = [];
        raw.forEach(function (/** @type {unknown} */ a) {
            var v = String(a).trim().toLowerCase().replace(/^\./, '').replace(/^image\//, '');
            if (v === 'svg+xml') v = 'svg';
            if (v === 'jpeg') out.push('jpg');
            if (v === '*') out.push.apply(out, all);
            else if (all.indexOf(v) >= 0) out.push(v);
        });
        return out.length ? out.filter(function (v, i) { return out.indexOf(v) === i; }) : all;
    }

    /**
     * Client-side check before a byte leaves the browser (the server checks again).
     * @param {File} file
     * @param {string[]} accept
     * @returns {string} an error message, or ''
     */
    function validate(file, accept) {
        var e = family(ext(file.name) || String(file.type || '').replace(/^image\//, '').replace('svg+xml', 'svg'));
        if (accept.map(family).indexOf(e) < 0) {
            return t('errors.type', { types: accept.filter(function (a) { return a !== 'jpeg'; }).join(', ').toUpperCase() });
        }
        var max = e === 'svg' ? config().svgMax : (config().maxMb || 5) * 1048576;
        if (file.size > max) return t('errors.too_large', { max: Math.round(max / 1048576) || 1 });
        return '';
    }

    /** @type {FluteMediaRuntime} */
    var runtime = {
        config: config,
        t: t,
        el: el,
        icon: icon,
        button: button,
        api: api,
        fmt: { size: size, date: date, dims: dims },
        ext: ext,
        acceptList: acceptList,
        validate: validate,
    };
    global.__fluteMedia = runtime;
})(window);
