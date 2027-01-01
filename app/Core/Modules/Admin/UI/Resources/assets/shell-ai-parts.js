// @ts-check
/**
 * Flute AI transcript kit: every block a message is made of, and the dispatcher that replays saved parts into them.
 * Part model (persisted per message): text {text, mid?} · think {text, dur} · tool {title, call, kind, status, result, diff, note, ms} ·
 * plan · tasks · agent {parts[]} · question · widget {w} · changes {n, run, undone?} · limit · sources {list}.
 * The first part of a stretch of steps may carry `wms`: the stretch's wall-clock time.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIParts) {
        return;
    }

    var P = global.FluteAIPrimitives;
    var NARRATION_FOLD = 160;

    /** @param {{ T: FluteAIL10nTable, MD: FluteAIMarkdownKit, act?: (prompt: string) => void, onChange?: () => void }} deps @returns {FluteAIPartsApi} */
    function create(deps) {
        var T = deps.T;
        var MD = deps.MD;

        var base = P.create({ T: T });
        var reasoning = global.FluteAIReasoning.create({ T: T, MD: MD, base: base });
        var tool = global.FluteAITool.create({ T: T, base: base });
        var steps = global.FluteAISteps.create({ T: T, base: base });
        var question = global.FluteAIQuestion.create({ T: T });
        var charts = global.FluteAICharts.create({ T: T, clear: P.clear });
        var widgets = global.FluteAIWidgets.create({
            T: T,
            clear: P.clear,
            chartHolder: charts.chartHolder,
            act: deps.act,
        });
        // An agent card renders its subagent's parts, and the dispatcher builds
        // agent cards: the late-bound call is what breaks the cycle.
        var task = global.FluteAITask.create({
            T: T,
            base: base,
            renderParts: function (/** @type {Element} */ c, /** @type {FluteAIStoredPart[]} */ p) { renderParts(c, p); },
        });

        /** @param {FluteAIStoredPart} part */
        function textNode(part) {
            var el = doc.createElement('div');
            // `mid`: narration between two steps, not the answer.
            el.className = 'flute-ai-text flute-ai-md' + (part.mid ? ' is-narration' : '');
            el.insertAdjacentHTML('beforeend', MD.render(part.text || ''));
            if (global.FluteAICode) { global.FluteAICode.decorate(el, false); }
            if (global.FluteAIRefs) { global.FluteAIRefs.hydrate(el); }
            return el;
        }

        /** Narration past a line or two is folded: a short "Checking the logs" stays in sight. @param {HTMLElement} el */
        function foldNarration(el) {
            return (el.textContent || '').trim().length > NARRATION_FOLD ? reasoning.wrap(el) : el;
        }

        /** "Changes applied: 3" under the answer; Undo lives in the actions row. @param {FluteAIStoredPart} part */
        function changesNode(part) {
            var el = doc.createElement('div');
            el.className = 'flute-ai-changes';
            el.insertAdjacentHTML('beforeend', '<span class="flute-ai-changes__icon">' + base.icon('check') + '</span><span class="flute-ai-changes__text"></span>');
            paintChanges(el, part);
            return el;
        }

        /** @param {Element} el @param {FluteAIStoredPart} part @param {string} [error] */
        function paintChanges(el, part, error) {
            var CT = T.changes || {};
            var text = /** @type {Element} */ (el.querySelector('.flute-ai-changes__text'));
            text.textContent = (CT.applied || ':n').replace(':n', String(part.n || 0));
            var note = error || (part.undone != null ? (CT.undone || ':n').replace(':n', String(part.undone)) : '');
            if (note) {
                var span = doc.createElement('span');
                span.className = 'flute-ai-changes__note';
                span.textContent = ' · ' + note;
                text.appendChild(span);
            }
            el.classList.toggle('is-undone', part.undone != null);
            el.classList.toggle('is-error', !!error);
        }

        /** The run stopped at the step limit: Continue sends a follow-up through the composer, so it is an ordinary message. @param {FluteAIStoredPart} [part] */
        function limitNode(part) {
            var LT = T.limit || {};
            var kind = (part && part.kind) || 'steps';
            var el = doc.createElement('div');
            el.className = 'flute-ai-limit is-' + kind;
            var text = doc.createElement('div');
            text.className = 'flute-ai-limit__text';
            var b = doc.createElement('b');
            b.textContent = LT[kind + 'Title'] || LT.title || '';
            var small = doc.createElement('span');
            small.textContent = LT[kind + 'Lead'] || LT.lead || '';
            text.appendChild(b);
            text.appendChild(small);
            var backend = global.FluteAIBackend || { topup: '', change: '' };
            if (kind === 'paused' && (backend.topup || backend.change)) {
                [[backend.topup, T.planTopup], [backend.change, T.planChange]].forEach(function (pair) {
                    if (!pair[0]) { return; }
                    var a = doc.createElement('a');
                    a.className = 'flute-ai-limit__link';
                    a.href = pair[0];
                    a.target = '_blank';
                    a.rel = 'noopener';
                    a.textContent = pair[1] || '';
                    text.appendChild(a);
                });
            } else if (kind === 'quota' || kind === 'paused') {
                var link = doc.createElement('a');
                link.className = 'flute-ai-limit__link';
                link.href = (global.FluteAIBackend && global.FluteAIBackend.settings) || '#';
                link.textContent = T.planSettings || '';
                text.appendChild(link);
            }
            var go = doc.createElement('button');
            go.type = 'button';
            go.className = 'flute-ai-limit__action';
            go.textContent = LT.action || '';
            go.addEventListener('click', function () {
                if (deps.act) { deps.act(LT.prompt || LT.action || ''); }
            });
            el.appendChild(text);
            el.appendChild(go);
            return el;
        }

        /** Follow-up buttons under an answer (suggest_actions, validated server-side). Once one is used the row goes away for good. @param {FluteAIStoredPart} part */
        function actionsNode(part) {
            var el = doc.createElement('div');
            el.className = 'flute-ai-offer';
            if (part.used != null || !part.list) { el.hidden = true; return el; }
            part.list.forEach(function (/** @type {{ label?: string, kind?: string, url?: string, prompt?: string }} */ a, /** @type {number} */ i) {
                var b = doc.createElement('button');
                b.type = 'button';
                b.className = 'flute-ai-offer__btn' + (i === 0 ? ' is-primary' : '');
                b.textContent = a.label || '';
                b.addEventListener('click', function () {
                    part.used = i;
                    el.remove();
                    if (deps.onChange) { deps.onChange(); }
                    if (a.kind === 'link' && /^\/(?![\/\\])/.test(a.url || '')) {
                        global.location.assign(/** @type {string} */ (a.url));
                    } else if (deps.act) {
                        deps.act(a.prompt || a.label || '');
                    }
                });
                el.appendChild(b);
            });
            return el;
        }

        /** @param {FluteAIStoredPart} part @returns {Element} */
        function partNode(part) {
            switch (part.t) {
                case 'think': return reasoning.node(part);
                case 'tool': return tool.toolNode(part);
                case 'plan': return task.planNode(part);
                case 'tasks': return task.tasksNode(part, true);
                case 'agent': return task.agentNode(part);
                case 'question': return question.questionNode(part);
                case 'widget': return widgets.widgetNode(part.w || {});
                case 'changes': return changesNode(part);
                case 'limit': return limitNode(part);
                case 'actions': return actionsNode(part);
                case 'sources': return global.FluteAISources.node(part);
                default: return part.mid ? foldNarration(textNode(part)) : textNode(part);
            }
        }

        /** Everything the run did (reasoning, calls, subagents, narration) goes into ONE closed work block where the first of it happened; the answer and cards render around it. @param {FluteAIStoredPart} p */
        function presents(p) {
            return p.t === 'widget' || p.t === 'actions' || p.t === 'changes' || p.t === 'limit' || p.t === 'sources'
                || (p.t === 'tool' && /^widget\.show/.test(p.call || ''));
        }
        /** @param {FluteAIStoredPart[]} list */
        function settle(list) {
            var out = list.map(function (p, i) {
                if (p.t !== 'text' || !p.mid) { return p; }
                for (var k = i + 1; k < list.length; k++) {
                    if (list[k].t === 'text') { break; }
                    if (!presents(list[k])) { return p; }
                }
                var copy = Object.assign({}, p);
                delete copy.mid;
                return copy;
            });
            var answers = out.filter(function (p) { return p.t === 'text' && !p.mid; });
            var last = answers[answers.length - 1];
            if (last && answers.length > 1) {
                var tail = String(last.text || '').trim();
                var before = answers.slice(0, -1).map(function (p) { return p.text; }).join('\n').trim();
                if (tail.length < 90 && before.length > Math.max(160, tail.length * 3)) {
                    out = out.filter(function (p) { return p !== last; });
                }
            }
            return out;
        }

        /** @param {Element} container @param {FluteAIStoredPart[]} [parts] */
        function renderParts(container, parts) {
            /** @type {Element|null} */
            var block = null;
            /** @type {Element} */
            var host = container;
            var steps_ = 0;
            var ms = 0;
            var measured = false;
            var list = parts || [];
            list = list.filter(function (p) { return p.t === 'tasks'; })
                .concat(list.filter(function (p) { return p.t !== 'tasks'; }));
            // Dialogs saved before the answer rules: narration followed only by
            // a card was the answer; a closing one-liner after it is dropped.
            list = settle(list);
            list.forEach(function (part) {
                var isWork = part.t === 'think' || part.t === 'tool' || part.t === 'agent' || (part.t === 'text' && part.mid);
                if (!isWork) {
                    container.appendChild(partNode(part));
                    return;
                }
                if (!block) {
                    block = /** @type {Element} */ (steps.workNode(''));
                    container.appendChild(block);
                    host = /** @type {Element} */ (block.querySelector(':scope > .flute-ai-fold__body'));
                }
                if (!measured && typeof part.wms === 'number') {
                    // Measured live; older transcripts add up their steps.
                    measured = true;
                    ms = part.wms;
                }
                if (part.t === 'tool' || part.t === 'agent') { steps_++; }
                if (!measured) { ms += part.t === 'think' ? (part.dur || 0) * 1000 : (part.ms || 0); }
                host.appendChild(partNode(part));
            });
            if (block) { steps.setWorkLabel(block, steps.workSummary(steps_, ms), false); }
            global.FluteAISources.cite(container);
        }

        return {
            ICONS: P.ICONS,
            clear: P.clear,
            icon: base.icon,
            toolButton: base.toolButton,
            iconButton: base.iconButton,
            copyButton: base.copyButton,
            fold: base.fold,
            shimmer: base.shimmer,
            reasoningNode: reasoning.node,
            reasoningLive: reasoning.live,
            toolNode: tool.toolNode,
            setToolState: tool.setToolState,
            setToolTime: tool.setToolTime,
            approvalButtons: tool.approvalButtons,
            workNode: steps.workNode,
            setWorkLabel: steps.setWorkLabel,
            workSummary: steps.workSummary,
            setWorkLive: steps.setWorkLive,
            planNode: task.planNode,
            setPlanState: task.setPlanState,
            tasksNode: task.tasksNode,
            setTasks: task.setTasks,
            agentNode: task.agentNode,
            setAgentState: task.setAgentState,
            questionNode: question.questionNode,
            questionControls: question.questionControls,
            widgetNode: widgets.widgetNode,
            textNode: textNode,
            foldNarration: foldNarration,
            changesNode: changesNode,
            limitNode: limitNode,
            actionsNode: actionsNode,
            sourcesNode: function (/** @type {FluteAIStoredPart} */ part) { return global.FluteAISources.node(part); },
            paintChanges: paintChanges,
            renderParts: renderParts,
        };
    }

    global.FluteAIParts = { create: create, ICONS: P.ICONS };
})(window);
