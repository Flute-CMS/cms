// @ts-check
/** Admin tables runtime: live server widgets: auto-scan zones and live-metric sparklines. The panel console is admin-tables-console.js. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /** Auto-scan zones: [data-scan-url] swaps in its server-rendered fragment once; [data-scan-defer] zones wait for their closed details to open. */
    /** @param {Partial<ParentNode>|null} [root] */
    function hydrateScanZones(root) {
        var scope = /** @type {ParentNode} */ (root && root.querySelectorAll ? root : doc);
        scope.querySelectorAll('[data-scan-url]').forEach(function (zone) {
            if (zone.getAttribute('data-scan-loaded')) {
                return;
            }
            if (zone.hasAttribute('data-scan-defer')) {
                const box = /** @type {HTMLDetailsElement|null} */ (zone.closest('details[data-scan-lazy]'));
                if (box && !box.open) {
                    if (!zone.getAttribute('data-scan-bound')) {
                        zone.setAttribute('data-scan-bound', '1');
                        box.addEventListener('toggle', function () {
                            if (box.open) {
                                loadScanZone(zone);
                            }
                        });
                    }
                    return;
                }
            }
            loadScanZone(zone);
        });
    }

    /** @param {Element} zone */
    function loadScanZone(zone) {
        if (zone.getAttribute('data-scan-loaded')) {
            return;
        }
        zone.setAttribute('data-scan-loaded', '1');
        var url = zone.getAttribute('data-scan-url');
        if (!url) {
            return;
        }
        global
            .fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                if (html == null) {
                    zone.removeAttribute('data-scan-loaded');
                    return;
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = String(html).trim();
                zone.replaceChildren.apply(zone, Array.prototype.slice.call(tpl.content.childNodes));
                ns.enhance(zone);
            })
            .catch(function () {
                zone.removeAttribute('data-scan-loaded');
            });
    }

    /** Live metrics poller for ONE server (detail page). Not used on the servers grid: a fan-out of status probes exhausted PHP workers and froze the page. */
    /** @param {Partial<ParentNode>|null} [root] */
    function hydrateLiveMetrics(root) {
        var scope = /** @type {ParentNode} */ (root && root.querySelectorAll ? root : doc);
        scope.querySelectorAll('[data-live-poll]').forEach(function (box) {
            if (box.getAttribute('data-live-bound')) {
                return;
            }
            box.setAttribute('data-live-bound', '1');
            var url = box.getAttribute('data-live-url');
            if (!url) {
                return;
            }
            var interval = parseInt(box.getAttribute('data-live-interval') || '15000', 10);
            if (isNaN(interval) || interval < 5000) {
                interval = 15000;
            }
            /** @type {Record<string, number[]>} */
            var sparks = {};
            /** @type {number|undefined} */
            var timer;

            // A changed value crossfades in (--dur-2, 0 under reduced motion);
            // an unchanged poll result leaves the digits alone.
            /** @param {string} name @param {string} text */
            function setMetric(name, text) {
                var dur = parseFloat(global.getComputedStyle(doc.documentElement).getPropertyValue('--dur-2')) || 0;
                box.querySelectorAll('[data-metric="' + name + '"]').forEach(function (el) {
                    if (el.textContent === text) {
                        return;
                    }
                    el.textContent = text;
                    if (dur && el.animate) {
                        el.animate([{ opacity: 0.2 }, { opacity: 1 }], { duration: dur, easing: 'ease-out' });
                    }
                });
            }

            /** @param {string} name @param {number} pct */
            function setFill(name, pct) {
                var clamped = Math.max(0, Math.min(100, Number(pct) || 0));
                /** @type {NodeListOf<HTMLElement>} */ (box.querySelectorAll('[data-fill="' + name + '"]')).forEach(function (el) {
                    el.style.width = clamped + '%';
                });
            }

            /** @param {string} name @param {number|undefined} value */
            function pushSpark(name, value) {
                var svgs = box.querySelectorAll('[data-spark="' + name + '"]');
                if (!svgs.length) {
                    return;
                }
                if (!sparks[name]) {
                    // Server-rendered history (data-spark-seed, JSON numbers) so
                    // the line starts full instead of from a single dot.
                    var seed = [];
                    try {
                        seed = JSON.parse(svgs[0].getAttribute('data-spark-seed') || '[]');
                    } catch (err) {
                        seed = [];
                    }
                    sparks[name] = Array.isArray(seed) ? seed.slice(-39) : [];
                }
                sparks[name].push(Math.max(0, Number(value) || 0));
                if (sparks[name].length > 40) {
                    sparks[name].shift();
                }
                svgs.forEach(function (svg) {
                    drawSpark(svg, sparks[name]);
                });
            }

            /** @param {FluteLiveStatus|null} data */
            function apply(data) {
                if (!data || !data.success) {
                    return;
                }
                var online = !!data.online;
                var l10nMap = global.FluteAdminL10n || {};
                box.classList.toggle('is-online', online);
                box.classList.toggle('is-offline', !online);
                var stateText = online ? (l10nMap.online || 'Online') : (l10nMap.offline || 'Offline');
                if (data.panel && data.panel.state === 'starting') {
                    stateText = l10nMap.starting || stateText;
                }
                setMetric('state', stateText);
                if (data.maxPlayers) {
                    setMetric('players', data.players + ' / ' + data.maxPlayers);
                    pushSpark('players', (/** @type {number} */ (data.players) / data.maxPlayers) * 100);
                    setFill('players', online ? (/** @type {number} */ (data.players) / data.maxPlayers) * 100 : 0);
                } else if (online && data.players != null) {
                    setMetric('players', String(data.players));
                    pushSpark('players', data.players);
                } else {
                    setFill('players', 0);
                }
                if (data.panel) {
                    setMetric('cpu', data.panel.cpu + '%');
                    setMetric('ram', formatBytes(data.panel.memory));
                    if (data.panel.disk) {
                        setMetric('disk', formatBytes(data.panel.disk));
                    }
                    setMetric('uptime', online && data.panel.uptime ? formatDuration(data.panel.uptime) : '—');
                    pushSpark('cpu', data.panel.cpu);
                    if (data.panel.memoryLimit) {
                        var ramPct = (/** @type {number} */ (data.panel.memory) / data.panel.memoryLimit) * 100;
                        setMetric('ram-percent', Math.round(ramPct) + '%');
                        pushSpark('ram', ramPct);
                    }
                }
                if (!data.panel) {
                    setMetric('uptime', online && data.uptime ? formatDuration(data.uptime * 1000) : '—');
                }
                if (data.tps != null) {
                    setMetric('tps', String(data.tps));
                }
                if (data.map) {
                    setMetric('map', data.map);
                }
                var mapImg = /** @type {HTMLImageElement|null} */ (box.querySelector('[data-live-map-img]'));
                var mapBox = /** @type {HTMLElement|null} */ (box.querySelector('[data-live-map]'));
                if (mapImg && mapBox && data.mapImage) {
                    mapImg.src = data.mapImage;
                    mapBox.hidden = false;
                }
            }

            var inflight = false;

            function stop() {
                global.clearInterval(timer);
                doc.removeEventListener('visibilitychange', onVisible);
            }

            function tick() {
                if (!doc.body.contains(box)) {
                    stop();
                    return;
                }
                // Don't poll a backgrounded tab — the interval still fires but
                // skips the network; a real refresh happens on visibilitychange.
                // A slow probe is not stacked on: one request at a time.
                if (doc.hidden || inflight) {
                    return;
                }
                inflight = true;
                ns.fetchWithTimeout(/** @type {string} */ (url), { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }, interval)
                    .then(function (r) {
                        return r.ok ? r.json() : null;
                    })
                    .then(apply)
                    .catch(function () {
                        /* live metrics are best-effort decoration */
                    })
                    .finally(function () {
                        inflight = false;
                    });
            }

            function onVisible() {
                if (!doc.hidden) {
                    tick();
                }
            }

            doc.addEventListener('visibilitychange', onVisible);
            if (global.Flute) {
                global.Flute.lifetime(box).addEventListener('abort', stop);
            }
            tick();
            timer = global.setInterval(tick, interval);
        });
    }

    /** Sliding-window sparkline. A <polygon> in the SVG turns the line into an area fill; data-spark-max pins the scale, real values above it still win. */
    /** @param {Element} svg @param {number[]} values */
    function drawSpark(svg, values) {
        var poly = svg.querySelector('polyline');
        if (!poly) {
            return;
        }
        var max = parseFloat(svg.getAttribute('data-spark-max') || '') || 0;
        values.forEach(function (v) {
            if (v > max) {
                max = v;
            }
        });
        if (max <= 0) {
            max = 1;
        }
        var box = (svg.getAttribute('viewBox') || '0 0 100 30').split(/\s+/);
        var w = parseFloat(box[2]) || 100;
        var h = parseFloat(box[3]) || 30;
        var n = values.length;
        var pts = values.map(function (v, i) {
            var x = n > 1 ? (i / (n - 1)) * w : w;
            var y = h - (v / max) * (h - 2) - 1;
            return x.toFixed(1) + ',' + y.toFixed(1);
        });
        if (n === 1) {
            pts.unshift('0,' + pts[0].split(',')[1]);
        }
        poly.setAttribute('points', pts.join(' '));
        var area = svg.querySelector('polygon');
        if (area) {
            var first = pts[0].split(',')[0];
            var last = pts[pts.length - 1].split(',')[0];
            area.setAttribute('points', first + ',' + h + ' ' + pts.join(' ') + ' ' + last + ',' + h);
        }
    }

    /** @param {number|undefined} ms */
    function formatDuration(ms) {
        var total = Math.floor((Number(ms) || 0) / 1000);
        /** @type {[number, string][]} */
        var parts = [
            [Math.floor(total / 86400), 'day'],
            [Math.floor(total / 3600) % 24, 'hour'],
            [Math.floor(total / 60) % 60, 'minute'],
            [total % 60, 'second'],
        ];
        var from = parts.findIndex(function (part) {
            return part[0] > 0;
        });
        return parts
            .slice(from < 0 ? 3 : from, from < 0 ? 4 : from + (from < 2 ? 2 : 1))
            .map(function (part) {
                return new Intl.NumberFormat(document.documentElement.lang || undefined, {
                    style: 'unit',
                    unit: String(part[1]),
                    unitDisplay: 'short',
                }).format(Number(part[0]));
            })
            .join(' ')
            .replace(/\./g, '');
    }

    /** @param {number|undefined} bytes */
    function formatBytes(bytes) {
        var value = Number(bytes) || 0;
        if (value >= 1073741824) {
            return (value / 1073741824).toFixed(1) + ' GB';
        }
        return Math.round(value / 1048576) + ' MB';
    }

    ns.hydrateScanZones = hydrateScanZones;
    ns.loadScanZone = loadScanZone;
    ns.hydrateLiveMetrics = hydrateLiveMetrics;
})(window);
