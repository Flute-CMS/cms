// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.calendar) return;
    var closest = core.closest,
        one = core.one,
        enabled = core.enabled,
        ROOT = "[data-ui-calendar], [data-ui-range-calendar]",
        CELL = '[data-calendar-grid-body] [role="gridcell"]',
        YEAR_CELL = '[data-calendar-year-grid] [role="gridcell"]';

    /** @param {ParentNode} root */
    var enabledCells = function (root) {
        return enabled(root, CELL);
    };
    /** @param {Date} date */
    var dateValue = function (date) {
        return (
            date.getFullYear() +
            "-" +
            String(date.getMonth() + 1).padStart(2, "0") +
            "-" +
            String(date.getDate()).padStart(2, "0")
        );
    };
    /** @param {HTMLElement} root @param {string} key @returns {string[]} */
    var calendarDates = function (root, key) {
        try {
            return JSON.parse(root.dataset[key] || "[]");
        } catch (_) {
            return [];
        }
    };
    /** @param {HTMLElement} root */
    var shownMonth = function (root) {
        return (root.dataset.calendarMonth || "2026-01").split("-");
    };
    /** @param {HTMLElement} cell @returns {HTMLElement|null} */
    var rootOf = function (cell) {
        return closest(cell, "[data-ui-range-calendar]") || closest(cell, "[data-ui-calendar]");
    };
    /** @param {Element} cell @param {boolean} chosen */
    var mark = function (cell, chosen) {
        /** @type {HTMLElement} */ (cell).dataset.selected = String(chosen);
        cell.setAttribute("aria-selected", String(chosen));
    };
    /** @param {HTMLElement} root @param {Date} month */
    var render = function (root, month) {
        var body = root.querySelector("[data-calendar-grid-body]");
        if (!body) return;
        var range = root.hasAttribute("data-ui-range-calendar"),
            prefix = range ? "range-calendar" : "calendar",
            start = new Date(month.getFullYear(), month.getMonth(), 1 - ((new Date(month.getFullYear(), month.getMonth(), 1).getDay() + 6) % 7)),
            disabledDates = calendarDates(root, "disabledDates"),
            unavailableDates = calendarDates(root, "unavailableDates"),
            selected = root.dataset.selectedValue || "",
            rangeStart = root.dataset.rangeStart || "",
            rangeEnd = root.dataset.rangeEnd || "",
            today = dateValue(new Date());
        body.replaceChildren();
        for (var week = 0; week < 6; week++) {
            var row = document.createElement("tr");
            row.className = prefix + "__grid-row";
            for (var day = 0; day < 7; day++) {
                var date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + week * 7 + day),
                    value = dateValue(date),
                    outside = date.getMonth() !== month.getMonth(),
                    unavailable = unavailableDates.indexOf(value) >= 0,
                    blocked =
                        root.dataset.disabled === "true" ||
                        unavailable ||
                        disabledDates.indexOf(value) >= 0 ||
                        (!!root.dataset.min && value < root.dataset.min) ||
                        (!!root.dataset.max && value > root.dataset.max),
                    chosen = range
                        ? !!rangeStart && value >= rangeStart && (!rangeEnd || value <= rangeEnd)
                        : value === selected,
                    td = document.createElement("td"),
                    cell = document.createElement("button");
                cell.type = "button";
                cell.className = prefix + "__cell";
                cell.setAttribute("role", "gridcell");
                cell.dataset.value = value;
                mark(cell, chosen);
                cell.tabIndex =
                    !blocked &&
                    ((rangeStart && value === rangeStart) ||
                        (!range && selected && value === selected) ||
                        (!(range ? rangeStart : selected) && !outside && date.getDate() === 1))
                        ? 0
                        : -1;
                cell.toggleAttribute("data-outside-month", outside);
                cell.toggleAttribute("data-today", value === today);
                cell.toggleAttribute("data-selection-start", range && value === rangeStart);
                cell.toggleAttribute("data-selection-end", range && value === rangeEnd);
                if (blocked) {
                    cell.disabled = true;
                    cell.dataset.disabled = "true";
                    cell.setAttribute("aria-disabled", "true");
                }
                if (unavailable) cell.dataset.unavailable = "true";
                if (range) {
                    var text = document.createElement("span");
                    text.className = "range-calendar__cell-button";
                    text.textContent = String(date.getDate());
                    cell.appendChild(text);
                } else {
                    cell.append(String(date.getDate()));
                }
                td.appendChild(cell);
                row.appendChild(td);
            }
            body.appendChild(row);
        }
        root.dataset.calendarMonth = dateValue(month).slice(0, 7);
        var label = root.querySelector("[data-calendar-year-label]");
        // Month name and year, no locale suffix («2026 г.»): the same shape as the server-rendered heading.
        if (label) label.textContent = month.toLocaleString(document.documentElement.lang || undefined, { month: "long" }) + " " + month.getFullYear();
    };
    /** @param {HTMLElement} cell */
    var selectCalendar = function (cell) {
        var root = closest(cell, "[data-ui-calendar]");
        if (!root || root.dataset.readonly === "true") return;
        var value = (root.dataset.selectedValue = cell.dataset.value || "");
        enabledCells(root).forEach(function (item) {
            mark(item, item === cell);
            item.tabIndex = item === cell ? 0 : -1;
        });
        var input = /** @type {HTMLInputElement|null} */ (root.querySelector("[data-calendar-value]"));
        if (input) input.value = value;
    };
    /** @param {HTMLElement} cell */
    var selectRange = function (cell) {
        var root = closest(cell, "[data-ui-range-calendar]");
        if (!root || root.dataset.readonly === "true") return;
        var value = cell.dataset.value || "",
            start = root.dataset.rangeStart || "",
            end = root.dataset.rangeEnd || "";
        if (!start || end) {
            start = value;
            end = "";
        } else if (value < start) {
            end = start;
            start = value;
        } else end = value;
        root.dataset.rangeStart = start;
        root.dataset.rangeEnd = end;
        enabledCells(root).forEach(function (item) {
            var own = item.dataset.value;
            mark(item, own === start || (!!end && own !== undefined && own >= start && own <= end));
            item.toggleAttribute("data-selection-start", own === start);
            item.toggleAttribute("data-selection-end", own === end);
            item.tabIndex = item === cell ? 0 : -1;
        });
        var startInput = /** @type {HTMLInputElement|null} */ (root.querySelector("[data-range-start]")),
            endInput = /** @type {HTMLInputElement|null} */ (root.querySelector("[data-range-end]"));
        if (startInput) startInput.value = start;
        if (endInput) endInput.value = end;
    };
    // Vendor crossfades the year grid in via [data-open]: toggle data-open, never `hidden` (display:none would kill the fade).
    /** @param {HTMLElement} trigger */
    var toggleYearPicker = function (trigger) {
        var root = closest(trigger, ROOT),
            grid = root && one(root, "[data-calendar-year-grid]");
        if (!root || !grid) return;
        var open = grid.dataset.open !== "true";
        if (open) {
            var dayGrid = one(root, '[data-slot="calendar-grid"], [data-slot="range-calendar-grid"]');
            if (dayGrid) {
                grid.style.top = dayGrid.offsetTop + "px";
                grid.style.height = dayGrid.offsetHeight + "px";
            }
        }
        grid.dataset.open = String(open);
        trigger.dataset.open = String(open);
        trigger.setAttribute("aria-expanded", String(open));
        if (open) {
            var cell = one(grid, '[aria-selected="true"]') || one(grid, '[role="gridcell"]');
            if (cell) cell.focus();
        }
    };
    /** @param {HTMLElement} cell */
    var selectYear = function (cell) {
        var grid = closest(cell, "[data-calendar-year-grid]"),
            root = grid && closest(grid, ROOT);
        if (!grid || !root) return;
        render(root, new Date(Number(cell.dataset.year), Number(shownMonth(root)[1]) - 1, 1));
        core.all(grid, '[role="gridcell"]').forEach(function (item) {
            mark(item, item === cell);
            item.tabIndex = item === cell ? 0 : -1;
        });
        var trigger = one(root, "[data-calendar-year-trigger]");
        grid.dataset.open = "false";
        if (trigger) {
            trigger.dataset.open = "false";
            trigger.setAttribute("aria-expanded", "false");
            trigger.focus();
        }
    };
    /** @param {HTMLElement} button */
    var shift = function (button) {
        var root = closest(button, ROOT);
        if (!root) return;
        var parts = shownMonth(root),
            date = new Date(Number(parts[0]), Number(parts[1]) - 1, 1);
        date.setMonth(date.getMonth() + (button.dataset.calendarNav === "previous" ? -1 : 1));
        render(root, date);
    };
    /** @param {HTMLElement} cell @param {HTMLElement} root */
    var pick = function (cell, root) {
        root.hasAttribute("data-ui-range-calendar") ? selectRange(cell) : selectCalendar(cell);
        return root;
    };

    K.calendar = {
        navClick: function (event) {
            var nav = closest(event.target, "[data-calendar-nav]");
            if (nav) {
                shift(nav);
                return true;
            }
            var yearTrigger = closest(event.target, "[data-calendar-year-trigger]");
            if (yearTrigger) {
                toggleYearPicker(yearTrigger);
                return true;
            }
            var yearCell = closest(event.target, YEAR_CELL);
            if (yearCell) selectYear(yearCell);
            return !!yearCell;
        },
        cellClick: function (event) {
            var cell = closest(event.target, CELL),
                root = cell && rootOf(cell);
            return cell && root ? pick(cell, root) : null;
        },
        yearKeydown: function (event) {
            var yearCell = closest(event.target, YEAR_CELL),
                yearGrid = yearCell && closest(yearCell, "[data-calendar-year-grid]");
            if (yearCell && yearGrid) {
                var years = enabled(yearGrid, '[role="gridcell"]'),
                    index = years.indexOf(yearCell);
                if (event.key === "Enter" || event.key === " ") {
                    event.preventDefault();
                    selectYear(yearCell);
                    return true;
                }
                if (event.key === "Home") index = 0;
                else if (event.key === "End") index = years.length - 1;
                else if (event.key === "ArrowRight" || event.key === "ArrowDown")
                    index = Math.min(index + 1, years.length - 1);
                else if (event.key === "ArrowLeft" || event.key === "ArrowUp") index = Math.max(index - 1, 0);
                else return true;
                event.preventDefault();
                years.forEach(function (item, i) {
                    item.tabIndex = i === index ? 0 : -1;
                });
                years[index].focus();
                return true;
            }
            var yearTrigger = closest(event.target, "[data-calendar-year-trigger]");
            if (!yearTrigger || (event.key !== "Enter" && event.key !== " " && event.key !== "ArrowDown")) return false;
            event.preventDefault();
            toggleYearPicker(yearTrigger);
            return true;
        },
        cellKeydown: function (event) {
            var cell = closest(event.target, CELL),
                root = cell && rootOf(cell);
            if (!cell || !root) return null;
            var cells = enabledCells(root),
                index = cells.indexOf(cell);
            if (event.key === "Home") index = 0;
            else if (event.key === "End") index = cells.length - 1;
            else if (event.key === "ArrowRight") index = Math.min(index + 1, cells.length - 1);
            else if (event.key === "ArrowLeft") index = Math.max(index - 1, 0);
            else if (event.key === "ArrowDown") index = Math.min(index + 7, cells.length - 1);
            else if (event.key === "ArrowUp") index = Math.max(index - 7, 0);
            else if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                return pick(cell, root);
            } else return null;
            event.preventDefault();
            cell.tabIndex = -1;
            if (cells[index]) {
                cells[index].tabIndex = 0;
                cells[index].focus();
            }
            return null;
        },
        render: render,
        selectCalendar: selectCalendar,
        selectRange: selectRange,
    };
})(window, document);
