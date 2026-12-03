// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core,
        calendars = K && K.calendar;
    if (!K || !core || !calendars || K.datePicker) return;
    var closest = core.closest,
        one = core.one,
        motion = core.motion,
        render = calendars.render,
        PICKER = "[data-ui-date-picker], [data-ui-date-range-picker]",
        FIELD = "input[data-date-input]";

    /** @param {EventTarget|null} target @returns {FluteKitAnchored|null} */
    var pickerFor = function (target) {
        return closest(target, PICKER);
    };
    /** @param {ParentNode} picker */
    var partsOf = function (picker) {
        return {
            trigger: /** @type {HTMLButtonElement|null} */ (
                picker.querySelector("[data-date-picker-trigger], [data-date-range-picker-trigger]")
            ),
            popover: one(picker, "[data-date-picker-popover], [data-date-range-picker-popover]"),
        };
    };
    /** @param {FluteKitAnchored} picker @param {boolean} restore */
    var close = function (picker, restore) {
        var parts = partsOf(picker),
            popover = parts.popover;
        if (!popover || popover.hidden) return;
        if (picker._pos) {
            picker._pos();
            picker._pos = null;
        }
        var surface = popover;
        surface.removeAttribute("data-entering");
        motion([surface], "data-exiting", function () {
            surface.hidden = true;
        });
        if (parts.trigger) {
            parts.trigger.setAttribute("aria-expanded", "false");
            if (restore) parts.trigger.focus();
        }
    };
    /** @param {FluteKitAnchored} picker */
    var open = function (picker) {
        var parts = partsOf(picker),
            popover = parts.popover,
            trigger = parts.trigger;
        if (!popover || !trigger || trigger.disabled) return;
        popover.hidden = false;
        popover.removeAttribute("data-exiting");
        trigger.setAttribute("aria-expanded", "true");
        if (window.FlutePosition) {
            if (picker._pos) picker._pos();
            picker._pos = window.FlutePosition.anchor(one(picker, ".date-input-group") || trigger, popover, { placement: "bottom-start", offset: 6 });
        }
        (one(popover, '[data-calendar-grid-body] [role="gridcell"][tabindex="0"]') || popover).focus();
        motion([popover], "data-entering");
    };
    /** @param {ParentNode} calendar @param {string} selector @param {string} value */
    var write = function (calendar, selector, value) {
        var input = /** @type {HTMLInputElement|null} */ (calendar.querySelector(selector));
        if (input) input.value = value;
    };
    /** @param {HTMLElement} calendar */
    var monthStart = function (calendar) {
        return (calendar.dataset.calendarMonth || "2026-01") + "-01";
    };

    /** @typedef {{ key: string, size: number, separator: string }} DatePart */
    /** @param {HTMLInputElement} field @returns {DatePart[]} */
    var patternOf = function (field) {
        /** @type {DatePart[]} */
        var parts = [],
            afterHour = false,
            run = /([a-z]+)([^a-z]*)/gi,
            match;
        while ((match = run.exec(field.dataset.datePattern || "dd.mm.yyyy"))) {
            var letter = match[1].charAt(0).toLowerCase();
            if (letter === "h") afterHour = true;
            parts.push({ key: letter === "m" && afterHour ? "i" : letter, size: match[1].length, separator: match[2] });
        }
        return parts;
    };
    /** @param {HTMLInputElement} field @returns {HTMLInputElement|null} */
    var valueOf = function (field) {
        var next = field.nextElementSibling;
        return next instanceof HTMLInputElement && next.hasAttribute("data-date-value") ? next : null;
    };
    /** Splits typed text into the pattern's parts; a separator typed early closes a short part («1.2» is day 1, month 2).
     * @param {string} text @param {DatePart[]} parts @returns {string[]} */
    var split = function (text, parts) {
        /** @type {string[]} */
        var values = [""];
        for (var i = 0; i < text.length && values.length <= parts.length; i++) {
            var at = values.length - 1,
                char = text.charAt(i);
            if (/\d/.test(char)) {
                if (values[at].length === parts[at].size) {
                    if (at === parts.length - 1) break;
                    values.push("");
                    at++;
                }
                values[at] += char;
            } else if (values[at] !== "" && at < parts.length - 1) {
                if (parts[at].key !== "y") values[at] = values[at].padStart(parts[at].size, "0");
                values.push("");
            }
        }
        return values;
    };
    /** @param {string[]} values @param {DatePart[]} parts @param {boolean} trailing */
    var join = function (values, parts, trailing) {
        return values
            .map(function (value, i) {
                var closed = i < values.length - 1 || (trailing && value.length === parts[i].size && i < parts.length - 1);
                return value + (closed ? parts[i].separator : "");
            })
            .join("");
    };
    /** @param {string} text @param {DatePart[]} parts @param {string} type @returns {string|null} ISO, "" for an empty field, null for text that is no date */
    var parse = function (text, parts, type) {
        if (text.trim() === "") return "";
        var values = split(text, parts);
        /** @type {Record<string, number>} */
        var got = {};
        for (var i = 0; i < parts.length; i++) {
            if (!values[i] || values[i].length !== parts[i].size) return null;
            got[parts[i].key] = Number(values[i]);
        }
        var pad = function (/** @type {number} */ n) {
                return String(n).padStart(2, "0");
            },
            time = pad(got.h) + ":" + pad(got.i);
        if (type !== "date" && (got.h > 23 || got.i > 59)) return null;
        if (type === "time") return time;
        if (got.y < 1000 || got.m < 1 || got.m > 12 || got.d < 1 || got.d > new Date(got.y, got.m, 0).getDate()) return null;
        var date = got.y + "-" + pad(got.m) + "-" + pad(got.d);
        return type === "date" ? date : date + "T" + time;
    };
    /** @param {string} iso @param {DatePart[]} parts */
    var display = function (iso, parts) {
        var m = /^(?:(\d{4})-(\d{2})-(\d{2}))?T?(?:(\d{2}):(\d{2}))?$/.exec(iso);
        if (!iso || !m) return "";
        /** @type {Record<string, string|undefined>} */
        var got = { y: m[1], m: m[2], d: m[3], h: m[4], i: m[5] };
        return join(
            parts.map(function (part) {
                return got[part.key] || "";
            }),
            parts,
            false,
        );
    };
    /** @param {HTMLInputElement} hidden @param {string} type */
    var announce = function (hidden, type) {
        hidden.dispatchEvent(new Event(type, { bubbles: true }));
    };
    /** Reads the typed text into the named field; says nothing when neither the value nor its validity moved.
     * @param {HTMLInputElement} field @returns {string|null} */
    var commit = function (field) {
        var hidden = valueOf(field),
            type = field.dataset.dateInput || "date",
            iso = parse(field.value, patternOf(field), type),
            message = iso === null ? field.dataset.dateMessage || "" : "";
        if (iso && ((field.min && iso < field.min) || (field.max && iso > field.max))) message = field.dataset.dateRangeMessage || "";
        if (message) iso = "";
        var moved = (field.dataset.dateError || "") !== message || (!!hidden && hidden.value !== iso);
        field.dataset.dateError = message;
        field.setCustomValidity(message);
        if (hidden && moved) {
            hidden.value = /** @type {string} */ (iso);
            announce(hidden, "input");
        }
        return message ? null : iso;
    };
    /** @param {HTMLInputElement} field @param {string} iso */
    var assign = function (field, iso) {
        var hidden = valueOf(field);
        field.value = display(iso, patternOf(field));
        field.dataset.dateError = "";
        field.setCustomValidity("");
        if (!hidden || hidden.value === iso) return false;
        hidden.value = iso;
        announce(hidden, "input");
        announce(hidden, "change");
        return true;
    };
    /** @param {HTMLElement} picker @returns {HTMLInputElement[]} */
    var fieldsOf = function (picker) {
        return /** @type {HTMLInputElement[]} */ (core.all(picker, FIELD));
    };
    /** @param {HTMLInputElement} field @returns {string} */
    var isoOf = function (field) {
        var hidden = valueOf(field);
        return hidden ? hidden.value : "";
    };
    /** Typed dates move the calendar to them. @param {HTMLInputElement} field */
    var followCalendar = function (field) {
        var picker = pickerFor(field);
        if (!picker) return;
        var calendar = one(picker, "[data-ui-calendar], [data-ui-range-calendar]"),
            inputs = fieldsOf(picker);
        if (!calendar) return;
        if (calendar.hasAttribute("data-ui-range-calendar")) {
            var start = isoOf(inputs[0]),
                end = isoOf(inputs[1]);
            if (start && end && start > end) {
                assign(inputs[0], end);
                assign(inputs[1], start);
                start = isoOf(inputs[0]);
                end = isoOf(inputs[1]);
            }
            calendar.dataset.rangeStart = start;
            calendar.dataset.rangeEnd = end;
            write(calendar, "[data-range-start]", start);
            write(calendar, "[data-range-end]", end);
            render(calendar, new Date((start || end || monthStart(calendar)) + "T00:00:00"));
        } else {
            var value = isoOf(inputs[0]);
            calendar.dataset.selectedValue = value;
            write(calendar, "[data-calendar-value]", value);
            render(calendar, new Date((value || monthStart(calendar)) + "T00:00:00"));
        }
    };
    // Capture: the named field holds the new value before a form listening below hears the event.
    document.addEventListener(
        "input",
        function (event) {
            var field = /** @type {HTMLInputElement} */ (event.target);
            if (!(field instanceof HTMLInputElement) || !field.matches(FIELD)) return;
            var deleting = /^delete/.test(/** @type {InputEvent} */ (event).inputType || "");
            if (!deleting && field.selectionEnd === field.value.length) {
                var parts = patternOf(field);
                field.value = join(split(field.value, parts), parts, true);
            }
            commit(field);
        },
        true,
    );
    document.addEventListener(
        "change",
        function (event) {
            var field = /** @type {HTMLInputElement} */ (event.target);
            if (!(field instanceof HTMLInputElement) || !field.matches(FIELD)) return;
            // The text field has no name: its change is told once, by the named field.
            event.stopPropagation();
            var iso = commit(field),
                hidden = valueOf(field);
            if (iso) field.value = display(iso, patternOf(field));
            if (hidden) announce(hidden, "change");
            if (iso !== null) followCalendar(field);
        },
        true,
    );

    K.datePicker = {
        triggerClick: function (event) {
            var trigger = closest(event.target, "[data-date-picker-trigger], [data-date-range-picker-trigger]"),
                picker = trigger && pickerFor(trigger);
            if (!picker) return false;
            var popover = partsOf(picker).popover;
            if (popover && popover.hidden) open(picker);
            else close(picker, false);
            return true;
        },
        dismiss: function (target) {
            core.all(document, PICKER).forEach(function (entry) {
                if (!entry.contains(/** @type {Node|null} */ (target))) close(entry, false);
            });
        },
        escape: function (event) {
            var picker = pickerFor(event.target);
            if (!picker || event.key !== "Escape") return false;
            event.preventDefault();
            close(picker, true);
            return true;
        },
        sync: function (calendar) {
            var picker = pickerFor(calendar);
            if (!picker) return;
            var inputs = fieldsOf(picker);
            /** @param {number} index @param {string} selector */
            var copy = function (index, selector) {
                var source = /** @type {HTMLInputElement|null} */ (calendar.querySelector(selector));
                if (inputs[index] && source) assign(inputs[index], source.value);
            };
            if (calendar.hasAttribute("data-ui-range-calendar")) {
                copy(0, "[data-range-start]");
                copy(1, "[data-range-end]");
            } else {
                copy(0, "[data-calendar-value]");
                // One day is the whole answer: the popover gives the field back.
                close(picker, true);
            }
        },
    };
})(window, document);
