// @ts-check
/**
 * Delegated from the document, so blocks rendered later (Studio re-render, htmx swap) work without re-binding.
 */
(function () {
    if (window.__fsLayoutTabs) {
        return;
    }
    window.__fsLayoutTabs = true;

    /** @param {Element} root */
    function tabsOf(root) {
        return Array.prototype.slice.call(root.querySelectorAll(':scope > .fs-tabs__strip > .fs-tabs__tab'));
    }

    /** @param {Element} root @param {Element} tab */
    function select(root, tab) {
        tabsOf(root).forEach(function (/** @type {HTMLElement} */ item) {
            var on = item === tab;
            item.setAttribute('aria-selected', on ? 'true' : 'false');
            item.tabIndex = on ? 0 : -1;
            var panel = root.querySelector('#' + CSS.escape(item.getAttribute('aria-controls') || ''));
            if (panel instanceof HTMLElement) {
                panel.hidden = !on;
            }
        });
        tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        root.querySelectorAll('[data-fs-scroller]').forEach(sync);
    }

    /** @param {Element} scroller */
    function sync(scroller) {
        var track = scroller.querySelector('[data-fs-track]');
        var arrows = scroller.querySelector('[data-fs-arrows]');
        if (!(track instanceof HTMLElement) || !(arrows instanceof HTMLElement)) {
            return;
        }
        var row = track;
        var max = row.scrollWidth - row.clientWidth;
        var at = slideOf(row);
        scroller.querySelectorAll('[data-fs-goto]').forEach(function (dot) {
            if (Number(dot.getAttribute('data-fs-goto')) === at) dot.setAttribute('aria-current', 'true');
            else dot.removeAttribute('aria-current');
        });
        arrows.hidden = max <= 2;
        var loops = scroller.hasAttribute('data-fs-slider');
        arrows.querySelectorAll('[data-fs-scroll]').forEach(function (button) {
            var back = button.getAttribute('data-fs-scroll') === '-1';
            if (button instanceof HTMLButtonElement) {
                button.disabled = !loops && (back ? row.scrollLeft <= 2 : row.scrollLeft >= max - 2);
            }
        });
        if (!loops) {
            return;
        }
        Array.prototype.forEach.call(row.children, function (/** @type {Element} */ slide, /** @type {number} */ i) {
            slide.toggleAttribute('data-fs-current', i === at);
        });
        // Written only on a change: the observer below reads every write inside a scroller as a new block.
        var counter = scroller.querySelector('[data-fs-at]');
        var shown = String(at + 1).padStart(2, '0');
        if (counter && counter.textContent !== shown) {
            counter.textContent = shown;
        }
    }

    /** @param {HTMLElement} track */
    function slideOf(track) {
        return Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
    }

    /** @param {HTMLElement} track @param {number} index */
    function goTo(track, index) {
        var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        track.scrollTo({ left: index * track.clientWidth, behavior: still ? 'auto' : 'smooth' });
    }

    /** @param {HTMLElement} track @param {number} by */
    function turn(track, by) {
        var count = Math.max(1, track.children.length);
        goTo(track, (slideOf(track) + by + count) % count);
    }

    /**
     * A slider turns when the fill of its current mark ends (slider.css): the stylesheet is what holds it still
     * under a pointer, focus, a pause or reduced motion. Off screen is the one state a stylesheet cannot see.
     */
    var seen = typeof IntersectionObserver === 'function'
        ? new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                entry.target.toggleAttribute('data-fs-away', !entry.isIntersecting);
            });
        })
        : null;

    function autoplay() {
        document.querySelectorAll('[data-fs-autoplay]:not([data-fs-autoplay-on])').forEach(function (scroller) {
            scroller.setAttribute('data-fs-autoplay-on', '');
            if (seen) seen.observe(scroller);
        });
    }

    document.addEventListener('animationend', function (event) {
        var scroller = event.animationName === 'fs-slider-fill' && event.target instanceof Element
            ? event.target.closest('[data-fs-autoplay]')
            : null;
        var track = scroller ? scroller.querySelector('[data-fs-track]') : null;
        if (track instanceof HTMLElement) {
            turn(track, 1);
        }
    });

    /** A mouse drags the slides like a finger does; a drag is not a click on what it started over. */
    document.addEventListener('pointerdown', function (event) {
        var track = event.target instanceof Element ? event.target.closest('[data-fs-slider] [data-fs-track]') : null;
        if (!(track instanceof HTMLElement) || event.pointerType !== 'mouse' || event.button !== 0) {
            return;
        }
        var row = track;
        var from = event.clientX;
        var left = row.scrollLeft;
        var start = slideOf(row);
        var moved = 0;

        /** @param {PointerEvent} move */
        function drag(move) {
            moved = move.clientX - from;
            if (Math.abs(moved) < 6) {
                return;
            }
            row.classList.add('is-dragging');
            row.scrollLeft = left - moved;
        }

        function drop() {
            window.removeEventListener('pointermove', drag);
            window.removeEventListener('pointerup', drop);
            window.removeEventListener('pointercancel', drop);
            if (!row.classList.contains('is-dragging')) {
                return;
            }
            var far = Math.abs(moved) > row.clientWidth * 0.15;
            var last = row.children.length - 1;
            goTo(row, Math.min(last, Math.max(0, start + (far ? (moved < 0 ? 1 : -1) : 0))));
            // Snapping comes back once the slide has settled, or it would jump to the nearest one at once.
            window.setTimeout(function () {
                row.classList.remove('is-dragging');
            }, 450);
            /** @param {Event} click */
            function swallow(click) {
                click.preventDefault();
                click.stopPropagation();
            }
            window.addEventListener('click', swallow, { capture: true, once: true });
            // No click follows a drag that ended off the slide: the guard must not wait for an unrelated one.
            window.setTimeout(function () {
                window.removeEventListener('click', swallow, { capture: true });
            }, 0);
        }

        window.addEventListener('pointermove', drag);
        window.addEventListener('pointerup', drop);
        window.addEventListener('pointercancel', drop);
    });

    /** Countdowns tick once a second from `data-fs-until`; at zero the clock gives way to the «after» line. */
    var ticking = 0;
    function tick() {
        var boxes = document.querySelectorAll('[data-fs-until]');
        if (!boxes.length) {
            window.clearInterval(ticking);
            ticking = 0;
            return;
        }
        boxes.forEach(function (box) {
            var rest = Math.max(0, Math.floor((new Date(box.getAttribute('data-fs-until') || '').getTime() - Date.now()) / 1000));
            if (isNaN(rest)) {
                return;
            }
            /** @type {Record<string, number>} */
            var parts = { d: Math.floor(rest / 86400), h: Math.floor(rest % 86400 / 3600), m: Math.floor(rest % 3600 / 60), s: rest % 60 };
            box.querySelectorAll('[data-fs-unit]').forEach(function (cell) {
                var unit = cell.getAttribute('data-fs-unit') || 's';
                var value = String(parts[unit] || 0);
                cell.textContent = unit === 'd' ? value : value.padStart(2, '0');
            });
            var clock = box.querySelector('[role="timer"]');
            var after = box.querySelector('[data-fs-after]');
            if (clock instanceof HTMLElement) clock.hidden = rest === 0;
            if (after instanceof HTMLElement) after.hidden = rest !== 0;
        });
    }

    function syncAll() {
        document.querySelectorAll('[data-fs-scroller]').forEach(sync);
    }

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        var tab = target ? target.closest('.fs-tabs__tab') : null;
        var root = tab ? tab.closest('[data-fs-tabs]') : null;
        if (tab && root) {
            select(root, tab);
            return;
        }

        var dot = target ? target.closest('[data-fs-goto]') : null;
        var dotTrack = dot ? dot.closest('[data-fs-scroller]')?.querySelector('[data-fs-track]') : null;
        if (dot && dotTrack instanceof HTMLElement) {
            goTo(dotTrack, Number(dot.getAttribute('data-fs-goto')));
            return;
        }

        var pause = target ? target.closest('[data-fs-pause]') : null;
        var paused = pause ? pause.closest('[data-fs-autoplay]') : null;
        if (pause && paused) {
            var stopped = paused.toggleAttribute('data-fs-paused');
            pause.setAttribute('aria-pressed', stopped ? 'true' : 'false');
            pause.setAttribute('aria-label', pause.getAttribute(stopped ? 'data-fs-label-on' : 'data-fs-label-off') || '');
            return;
        }

        var arrow = target ? target.closest('[data-fs-scroll]') : null;
        var track = arrow ? arrow.closest('[data-fs-scroller]')?.querySelector('[data-fs-track]') : null;
        if (arrow && track instanceof HTMLElement && arrow.closest('[data-fs-slider]')) {
            turn(track, Number(arrow.getAttribute('data-fs-scroll')));
            return;
        }
        if (arrow && track instanceof HTMLElement) {
            var step = Math.max(track.clientWidth * 0.85, 160) * Number(arrow.getAttribute('data-fs-scroll'));
            var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            track.scrollBy({ left: step, behavior: still ? 'auto' : 'smooth' });
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
            return;
        }
        var target = event.target instanceof Element ? event.target : null;
        var tab = target ? target.closest('.fs-tabs__tab') : null;
        var root = tab ? tab.closest('[data-fs-tabs]') : null;
        var slides = !tab && target && !target.closest('input, textarea, select, [contenteditable]')
            ? target.closest('[data-fs-slider]')?.querySelector('[data-fs-track]')
            : null;
        if (slides instanceof HTMLElement) {
            event.preventDefault();
            turn(slides, event.key === 'ArrowRight' ? 1 : -1);
            return;
        }
        if (!tab || !root) {
            return;
        }
        var items = tabsOf(root);
        var next = items[(items.indexOf(tab) + (event.key === 'ArrowRight' ? 1 : items.length - 1)) % items.length];
        if (next) {
            event.preventDefault();
            select(root, next);
            next.focus();
        }
    });

    /** A field marked `data-fs-filter` leaves only the rows that hold what was typed. */
    document.addEventListener('input', function (event) {
        var field = event.target instanceof HTMLInputElement && event.target.matches('[data-fs-filter]') ? event.target : null;
        var box = field ? field.closest('[data-fs-filtered]') : null;
        if (!field || !box) {
            return;
        }
        var words = field.value.trim().toLowerCase();
        var left = 0;
        box.querySelectorAll('[data-fs-row]').forEach(function (row) {
            var fits = (row.textContent || '').toLowerCase().indexOf(words) !== -1;
            /** @type {HTMLElement} */ (row).hidden = !fits;
            if (fits) left++;
        });
        var none = box.querySelector('[data-fs-none]');
        if (none instanceof HTMLElement) none.hidden = left > 0;
    });

    // Scroll events do not bubble: listen in the capture phase.
    document.addEventListener('scroll', function (event) {
        var track = event.target instanceof Element ? event.target.closest('[data-fs-track]') : null;
        var scroller = track ? track.closest('[data-fs-scroller]') : null;
        if (scroller) {
            sync(scroller);
        }
    }, true);

    /** Calendar rows come from a shared cache in the server's zone: print them in the visitor's. */
    function localTimes() {
        var lang = document.documentElement.lang || undefined;
        document.querySelectorAll('time[data-fs-when]:not([data-fs-when-done])').forEach(function (time) {
            time.setAttribute('data-fs-when-done', '');
            var at = new Date(time.getAttribute('datetime') || '');
            if (isNaN(at.getTime())) {
                return;
            }
            var day = time.querySelector('[data-fs-when-day]');
            var hour = time.querySelector('[data-fs-when-time]');
            var left = time.parentElement && time.parentElement.querySelector('[data-fs-when-in]');
            if (day) {
                day.textContent = at.toLocaleDateString(lang, { weekday: 'short', day: 'numeric', month: 'short' });
            }
            if (hour) {
                hour.textContent = at.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' });
            }
            if (left && typeof Intl.RelativeTimeFormat === 'function') {
                var minutes = Math.round((at.getTime() - Date.now()) / 60000);
                /** @type {Intl.RelativeTimeFormatUnit} */
                var unit = Math.abs(minutes) < 60 ? 'minute' : Math.abs(minutes) < 2880 ? 'hour' : 'day';
                var per = unit === 'minute' ? 1 : unit === 'hour' ? 60 : 1440;
                left.textContent = new Intl.RelativeTimeFormat(lang, { numeric: 'auto' }).format(Math.round(minutes / per), unit);
            }
        });
    }

    var pending = 0;
    function later() {
        cancelAnimationFrame(pending);
        pending = requestAnimationFrame(function () {
            syncAll();
            localTimes();
            autoplay();
            if (!ticking && document.querySelector('[data-fs-until]')) {
                tick();
                ticking = window.setInterval(tick, 1000);
            }
        });
    }

    // Only a change that brings in (or lands inside) one of the blocks below is worth a pass.
    var WATCHED = '[data-fs-scroller], [data-fs-until], [data-fs-autoplay], time[data-fs-when]';
    /** @param {MutationRecord[]} records */
    function touchesBlocks(records) {
        return records.some(function (record) {
            if (record.target instanceof Element && record.target.closest('[data-fs-scroller]')) return true;
            return Array.from(record.addedNodes).some(function (node) {
                return node instanceof Element && (node.matches(WATCHED) || !!node.querySelector(WATCHED));
            });
        });
    }

    window.addEventListener('resize', later);
    window.addEventListener('load', later);
    document.addEventListener('DOMContentLoaded', later);
    // Studio re-renders blocks in place; new rows need their arrows measured.
    new MutationObserver(function (records) {
        if (touchesBlocks(records)) later();
    }).observe(document.documentElement, { childList: true, subtree: true });
    later();
})();
