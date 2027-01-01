// @ts-check
/** Admin tables runtime: the panel console (websocket / poll / RCON) and the echo of typed commands. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /** Live panel console: websocket credential from [data-console-ws], reconnects with backoff while the card stays in the DOM. */
    /** @param {Partial<ParentNode>|null} [root] */
    function hydrateConsoles(root) {
        var scope = /** @type {ParentNode} */ (root && root.querySelectorAll ? root : doc);
        scope.querySelectorAll('[data-console-ws]').forEach(function (box) {
            if (box.getAttribute('data-console-bound') || typeof global.WebSocket !== 'function') {
                return;
            }
            box.setAttribute('data-console-bound', '1');
            var tokenUrl = /** @type {string} */ (box.getAttribute('data-console-ws'));
            var log = /** @type {HTMLElement} */ (box.querySelector('[data-console-log]'));
            if (!tokenUrl || !log) {
                return;
            }
            var status = box.querySelector('[data-console-status]');
            var statusLabel = box.querySelector('[data-console-status-label]');
            /** @type {WebSocket|null} */
            var ws = null;
            var attempts = 0;
            var alive = true;
            /** @type {number|null} */
            var pollTimer = null;

            /** @param {string} state */
            function setStatus(state) {
                if (!status) {
                    return;
                }
                status.classList.toggle('is-live', state === 'live' || state === 'rcon' || state === 'link');
                status.classList.toggle('is-off', state === 'offline');
                if (statusLabel) {
                    statusLabel.textContent = box.getAttribute('data-l10n-' + state) || state;
                }
            }

            /** @param {string} text */
            function appendLine(text) {
                var clean = String(text)
                    .replace(/\u001b\[[0-9;?]*[A-Za-z]/g, '')
                    .replace(/\u001b\]0;[^\u0007]*\u0007/g, '')
                    .replace(/\u001b/g, '')
                    .replace(/\r$/, '');
                if (clean.trim() === '') {
                    return;
                }
                var welcome = log.querySelector('.flute-console__welcome');
                if (welcome) {
                    welcome.remove();
                }
                var stick = log.scrollHeight - log.scrollTop - log.clientHeight < 40;
                var line = doc.createElement('p');
                line.className = 'flute-console__output';
                line.textContent = clean;
                log.appendChild(line);
                while (log.childElementCount > 400) {
                    log.removeChild(/** @type {Element} */ (log.firstElementChild));
                }
                if (stick) {
                    log.scrollTop = log.scrollHeight;
                }
            }

            /** @returns {Promise<FluteConsoleToken|null>} */
            function fetchToken() {
                return global
                    .fetch(tokenUrl, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) {
                        // The password prompt was dismissed: reconnecting would only ask again.
                        if (r.status === 403 && r.headers.get('X-Elevation-Required')) {
                            alive = false;
                        }
                        return r.ok ? r.json() : null;
                    })
                    .then(function (data) {
                        return data && data.success ? data : null;
                    });
            }

            function connect() {
                if (!alive || !doc.body.contains(box)) {
                    return;
                }
                setStatus('connecting');
                fetchToken().then(function (data) {
                    if (!data) {
                        setStatus('offline');
                        scheduleReconnect();
                        return;
                    }
                    if (data.mode === 'rcon' || data.mode === 'link') {
                        // Wings refused our origin (or there is no panel) but
                        // the server has RCON — commands run through the
                        // backend and their output prints right here. `link`:
                        // the GameLink plugin runs them on its next sync.
                        alive = false;
                        box.setAttribute('data-console-mode', data.mode);
                        setStatus(data.mode);
                        var welcomeEl = log.querySelector('.flute-console__welcome');
                        var hint = box.getAttribute('data-l10n-' + data.mode + '-hint');
                        if (welcomeEl && hint) {
                            welcomeEl.textContent = hint;
                        }
                        return;
                    }
                    if (data.mode === 'poll') {
                        // Hosting provider (MyArena): no websocket, poll the log
                        // buffer and print only the newly appended tail.
                        attempts = 0;
                        box.setAttribute('data-console-mode', 'poll');
                        setStatus('live');
                        var pollUrl = data.url;
                        var seen = '';
                        var poll = function () {
                            if (!alive || !doc.body.contains(box) || !pollUrl) {
                                return;
                            }
                            global
                                .fetch(pollUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                                .then(function (r) {
                                    return r.ok ? r.json() : null;
                                })
                                .then(function (res) {
                                    if (res && res.success) {
                                        var full = String(res.log || '');
                                        var fresh = seen && full.indexOf(seen) === 0 ? full.slice(seen.length) : full;
                                        seen = full;
                                        fresh.split('\n').forEach(appendLine);
                                    }
                                })
                                .catch(function () {
                                    /* transient — the next tick retries */
                                })
                                .finally(function () {
                                    if (alive && doc.body.contains(box)) {
                                        pollTimer = global.setTimeout(poll, 4000);
                                    }
                                });
                        };
                        poll();
                        return;
                    }
                    if (data.mode === 'none') {
                        // Wings only accepts websockets from origins in its
                        // allowed_origins list — connecting is pointless, so
                        // explain instead of silently retrying forever.
                        alive = false;
                        setStatus('offline');
                        var note = box.getAttribute('data-l10n-blocked');
                        if (note && !log.querySelector('.flute-console__note')) {
                            var welcome = log.querySelector('.flute-console__welcome');
                            if (welcome) {
                                welcome.remove();
                            }
                            var p = doc.createElement('p');
                            p.className = 'flute-console__note';
                            p.textContent = note;
                            log.appendChild(p);
                        }
                        return;
                    }
                    /** @type {WebSocket} */
                    var socket;
                    try {
                        socket = new global.WebSocket(/** @type {string} */ (data.socket));
                    } catch (err) {
                        setStatus('offline');
                        scheduleReconnect();
                        return;
                    }
                    ws = socket;
                    socket.addEventListener('open', function () {
                        socket.send(JSON.stringify({ event: 'auth', args: [data.token] }));
                    });
                    socket.addEventListener('message', function (e) {
                        var msg;
                        try {
                            msg = JSON.parse(e.data);
                        } catch (err) {
                            return;
                        }
                        if (!msg || !msg.event) {
                            return;
                        }
                        if (msg.event === 'auth success') {
                            attempts = 0;
                            setStatus('live');
                            socket.send(JSON.stringify({ event: 'send logs', args: [null] }));
                        } else if (msg.event === 'console output' && msg.args) {
                            String(msg.args[0]).split('\n').forEach(appendLine);
                        } else if (msg.event === 'token expiring' || msg.event === 'token expired' || msg.event === 'jwt error') {
                            fetchToken().then(function (fresh) {
                                if (fresh && socket.readyState === 1) {
                                    socket.send(JSON.stringify({ event: 'auth', args: [fresh.token] }));
                                }
                            });
                        }
                    });
                    socket.addEventListener('close', function () {
                        if (ws === socket) {
                            ws = null;
                            setStatus('offline');
                            scheduleReconnect();
                        }
                    });
                });
            }

            function scheduleReconnect() {
                if (!alive || !doc.body.contains(box)) {
                    return;
                }
                attempts += 1;
                global.setTimeout(connect, Math.min(3000 * attempts, 30000));
            }

            /** @type {IntersectionObserver|null} */
            var io = null;

            function shutdown() {
                alive = false;
                global.clearInterval(watchdog);
                if (io) {
                    io.disconnect();
                }
                if (pollTimer) {
                    global.clearTimeout(pollTimer);
                    pollTimer = null;
                }
                if (ws) {
                    ws.close();
                    ws = null;
                }
            }

            var watchdog = global.setInterval(function () {
                if (!doc.body.contains(box)) {
                    shutdown();
                }
            }, 10000);
            if (global.Flute) {
                global.Flute.lifetime(box).addEventListener('abort', shutdown);
            }

            // Lazy connect: don't mint a Wings token / open the socket until the
            // console scrolls into view (it usually sits below the fold).
            if (typeof global.IntersectionObserver === 'function') {
                io = new global.IntersectionObserver(function (entries) {
                    for (var i = 0; i < entries.length; i++) {
                        if (entries[i].isIntersecting) {
                            /** @type {IntersectionObserver} */ (io).disconnect();
                            connect();
                            return;
                        }
                    }
                }, { rootMargin: '200px' });
                io.observe(box);
            } else {
                connect();
            }
        });
    }

    function initConsoleEcho() {
        // RCON commands post to console-cmd instead of the generic form handler; panel commands are cleared on the next tick because FormData is built synchronously.
        doc.addEventListener('submit', function (e) {
            var form = /** @type {HTMLFormElement|null} */ (e.target);
            if (!form || form.nodeName !== 'FORM' || form.getAttribute('data-flute-form') !== 'server-view-console') {
                return;
            }
            // A log implies its card and a non-empty value its input: both are set past the guard below.
            var input = /** @type {HTMLInputElement} */ (form.querySelector('[name="command"]'));
            var card = /** @type {Element} */ (form.closest('.flute-console'));
            const log = card ? card.querySelector('[data-console-log]') : null;
            var value = input ? String(input.value).trim() : '';
            if (!log || value === '') {
                return;
            }
            var welcome = log.querySelector('.flute-console__welcome');
            if (welcome) {
                welcome.remove();
            }
            var line = doc.createElement('p');
            line.className = 'flute-console__line';
            line.textContent = value;
            log.appendChild(line);
            log.scrollTop = log.scrollHeight;

            var consoleMode = card ? card.getAttribute('data-console-mode') : null;
            if (consoleMode === 'rcon' || consoleMode === 'poll' || consoleMode === 'link') {
                e.preventDefault();
                var cmdUrl = card.getAttribute('data-console-cmd');
                var tokenField = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="x-csrf-token"]'));
                var submitBtn = form.querySelector('[type="submit"]');
                if (!cmdUrl) {
                    return;
                }
                if (submitBtn) {
                    submitBtn.setAttribute('aria-busy', 'true');
                }
                input.value = '';
                input.focus();
                var body = new global.URLSearchParams();
                body.append('id', card.getAttribute('data-console-id') || '');
                body.append('command', value);
                global
                    .fetch(ns.base(cmdUrl), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-Token': (tokenField && tokenField.value) || ns.csrf(),
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/x-www-form-urlencoded',
                            Accept: 'application/json',
                        },
                        body: body.toString(),
                    })
                    .then(function (r) {
                        return r.json().catch(function () {
                            return null;
                        });
                    })
                    .then(function (res) {
                        var text = res && res.success
                            ? String(res.output || '')
                            : String((res && res.error) || ns.l10n('action_failed', 'Could not complete the action. Please try again.'));
                        text.split('\n').forEach(function (chunk) {
                            if (chunk.trim() === '') {
                                return;
                            }
                            var out = doc.createElement('p');
                            out.className = res && res.success ? 'flute-console__output' : 'flute-console__error';
                            out.textContent = chunk;
                            log.appendChild(out);
                        });
                        while (log.childElementCount > 400) {
                            log.removeChild(/** @type {Element} */ (log.firstElementChild));
                        }
                        log.scrollTop = log.scrollHeight;
                    })
                    .catch(function () {
                        /* network hiccup — the next command will retry */
                    })
                    .finally(function () {
                        if (submitBtn) {
                            submitBtn.removeAttribute('aria-busy');
                        }
                    });
                return;
            }

            global.setTimeout(function () {
                if (input) {
                    input.value = '';
                    input.focus();
                }
            }, 0);
        });
    }

    ns.hydrateConsoles = hydrateConsoles;
    ns.initConsoleEcho = initConsoleEcho;
})(window);
