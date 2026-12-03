// @ts-check
/**
 * Flute AI — plan, task list and delegated subagent.
 * Anatomy from AI Elements `plan.tsx`, `task.tsx` and `chain-of-thought.tsx`
 * (vercel/ai-elements, Apache-2.0, modified): a collapsible with an icon,
 * a title that shimmers while it is still being worked on, a muted count,
 * and the items below. A plan awaiting approval carries the confirmation
 * (FluteAITool.approvalButtons) and never hides itself.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAITask) {
        return;
    }

    var STATES = ['is-running', 'is-await', 'is-done', 'is-error', 'is-denied', 'is-pending'];

    /** @param {{ T: FluteAIL10nTable, base: FluteAIBase, renderParts: (into: Element, parts: FluteAIPart[]) => void }} deps */
    function create(deps) {
        var T = deps.T;
        var base = deps.base;

        /** @param {string} cls @param {string} icon @param {string} [title] @param {boolean} [open] */
        function card(cls, icon, title, open) {
            var f = base.fold('flute-ai-task ' + cls, open);
            f.trigger.insertAdjacentHTML('beforeend',
                '<span class="flute-ai-fold__icon">' + base.icon(icon) + '</span>'
                + '<span class="flute-ai-task__title"></span>'
                + '<span class="flute-ai-task__meta"></span>'
                + '<span class="flute-ai-chev">' + base.icon('chev') + '</span>');
            /** @type {Element} */ (f.trigger.querySelector('.flute-ai-task__title')).textContent = title || '';
            return f;
        }
        /** @param {Element} el @param {string} [text] */
        function meta(el, text) {
            /** @type {Element} */ (el.querySelector(':scope > summary .flute-ai-task__meta')).textContent = text || '';
        }
        /** @param {Element} el @param {string} status */
        function state(el, status) {
            el.classList.remove.apply(el.classList, STATES);
            el.classList.add('is-' + status);
            base.shimmer(/** @type {HTMLElement} */ (el.querySelector(':scope > summary .flute-ai-task__title')),
                status === 'running' || status === 'await');
        }

        /** @param {FluteAICardPart} part */
        function planNode(part) {
            var steps = part.steps || [];
            var f = card('flute-ai-plan', 'plan', part.title || T.planTitle, true);
            var ol = doc.createElement('ol');
            ol.className = 'flute-ai-plan__steps';
            steps.forEach(function (s) {
                var li = doc.createElement('li');
                li.textContent = s;
                ol.appendChild(li);
            });
            f.body.appendChild(ol);
            meta(f.el, steps.length ? (T.planCount || ':n').replace(':n', String(steps.length)) : '');
            setPlanState(f.el, part.status || 'done');
            return f.el;
        }

        /** @param {Element} el @param {string} status */
        function setPlanState(el, status) {
            state(el, status);
            var body = /** @type {Element} */ (el.querySelector(':scope > .flute-ai-fold__body'));
            var note = body.querySelector('.flute-ai-plan__note');
            if (status === 'await' && !note && T.planSafe) {
                note = doc.createElement('p');
                note.className = 'flute-ai-plan__note';
                note.textContent = T.planSafe;
                body.appendChild(note);
            } else if (status !== 'await' && note) {
                note.remove();
            }
            if (status === 'await') { /** @type {HTMLDetailsElement} */ (el).open = true; }
        }

        /** @param {FluteAICardPart} part @param {boolean} [settled] */
        function tasksNode(part, settled) {
            var f = card('flute-ai-tasks', 'tasks', T.tasksTitle, !settled);
            /** @type {Element} */ (f.trigger.querySelector('.flute-ai-chev')).insertAdjacentHTML('beforebegin',
                '<span class="flute-ai-tasks__bar" aria-hidden="true"><i></i></span>');
            var list = doc.createElement('ul');
            list.className = 'flute-ai-tasks__list';
            f.body.appendChild(list);
            setTasks(f.el, part.tasks || [], settled);
            return f.el;
        }

        /* Rows update in place so a finished item can play its check; an item still in progress when the run ended is shown as not done. */
        /** @param {Element} el @param {FluteAITaskItem[]} tasks @param {boolean} [settled] */
        function setTasks(el, tasks, settled) {
            var list = /** @type {Element} */ (el.querySelector('.flute-ai-tasks__list'));
            var done = 0;
            while (list.children.length > tasks.length) { /** @type {Element} */ (list.lastElementChild).remove(); }
            tasks.forEach(function (task, i) {
                var li = list.children[i];
                if (!li) {
                    li = doc.createElement('li');
                    li.innerHTML = '<span class="flute-ai-tasks__mark"></span><span class="flute-ai-tasks__text"></span>';
                    list.appendChild(li);
                }
                var status = task.status === 'done' || task.status === 'in_progress' ? task.status : 'pending';
                if (status === 'in_progress' && settled) { status = 'pending'; }
                if (status === 'done') { done++; }
                var was = li.getAttribute('data-status');
                if (was !== status) {
                    li.className = 'is-' + status + (was && status === 'done' ? ' is-fresh' : '');
                    li.setAttribute('data-status', status);
                    /** @type {Element} */ (li.firstElementChild).innerHTML = status === 'done' ? base.icon('check') : '';
                }
                /** @type {Element} */ (li.lastElementChild).textContent = task.title || '';
            });
            meta(el, done + '/' + tasks.length);
            /** @type {HTMLElement} */ (el).style.setProperty('--ai-tasks-p', String(tasks.length ? done / tasks.length : 0));
            var complete = !!tasks.length && done === tasks.length;
            if (complete && !el.classList.contains('is-done') && !settled) { /** @type {HTMLDetailsElement} */ (el).open = false; }
            state(el, settled || complete ? 'done' : 'running');
            // The spinning row is the progress; the title stays still.
            base.shimmer(/** @type {HTMLElement} */ (el.querySelector(':scope > summary .flute-ai-task__title')), false);
        }

        /** A card that OWNS a nested part stream: a side-quest folds to one row. */
        /** @param {FluteAICardPart} part */
        function agentNode(part) {
            var f = card('flute-ai-agent', 'agent', part.title || T.agentTitle, false);
            meta(f.el, part.task || '');
            var stream = doc.createElement('div');
            stream.className = 'flute-ai-agent-stream';
            f.body.appendChild(stream);
            if (part.parts && part.parts.length) { deps.renderParts(stream, part.parts); }
            setAgentState(f.el, part.status || 'done', part.summary);
            return f.el;
        }

        /** @param {Element} el @param {string} status @param {string} [summary] */
        function setAgentState(el, status, summary) {
            state(el, status);
            // Each subagent carries its own status, like a tool row: a spinner
            // while it works, a check or a warning once it reported back.
            var mark = el.querySelector(':scope > summary .flute-ai-fold__icon');
            if (mark) {
                mark.innerHTML = status === 'running' || status === 'await'
                    ? '<i class="flute-ai-spin" aria-hidden="true"></i>'
                    : base.icon(status === 'done' ? 'stateDone' : 'stateError');
            }
            var body = /** @type {Element} */ (el.querySelector(':scope > .flute-ai-fold__body'));
            var old = body.querySelector(':scope > .flute-ai-agent__sum');
            if (old) { old.remove(); }
            if (summary) {
                var sum = doc.createElement('p');
                sum.className = 'flute-ai-agent__sum';
                sum.textContent = summary;
                body.appendChild(sum);
            }
            /** @type {HTMLDetailsElement} */ (el).open = status === 'running' || status === 'await';
        }

        return {
            planNode: planNode,
            setPlanState: setPlanState,
            tasksNode: tasksNode,
            setTasks: setTasks,
            agentNode: agentNode,
            setAgentState: setAgentState,
        };
    }

    global.FluteAITask = { create: create };
})(window);
