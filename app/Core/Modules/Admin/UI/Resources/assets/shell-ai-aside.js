// @ts-check
/** Flute AI run panel: plan, subagents, artifacts, and the live status slot. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIAside) {
        return;
    }

    /**
     * @param {{ app: Element, T: NonNullable<Window['FluteAIL10n']>, model: { asideNudged: boolean }, parts: { clear(el: Element): void } }} deps
     * @returns {FluteAIAsideApi}
     */
    function create(deps) {
        var app = deps.app;
        var T = deps.T;
        var model = deps.model;
        var clear = deps.parts.clear;

        var liveHost = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-live]'));
        var aside = {
            planWrap: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-plan-wrap]')),
            plan: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-plan]')),
            agentsWrap: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-agents-wrap]')),
            agents: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-agents]')),
            artifactsWrap: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-artifacts-wrap]')),
            artifacts: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-artifacts]')),
            empty: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-empty]')),
            dot: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-aside-dot]')),
        };
        var ASIDE_T = T.aside || {};

        function asideOpen() { return app.classList.contains('is-aside-open'); }

        /**
         * @param {string} id
         * @param {string} [title]
         * @param {string} [task]
         * @returns {FluteAIAsideRow|null}
         */
        function asideRow(id, title, task) {
            var agents = aside.agents;
            if (!agents) { return null; }

            var row = doc.createElement('div');
            row.className = 'flute-aip__agent is-running';
            row.dataset.agent = id;

            var head = doc.createElement('button');
            head.type = 'button';
            head.className = 'flute-aip__agent-head';
            head.insertAdjacentHTML('beforeend',
                '<i class="flute-aip__agent-dot"></i>'
                + '<span class="flute-aip__agent-text"><b></b><small></small></span>');
            var line = /** @type {HTMLElement} */ (head.querySelector('small'));
            /** @type {HTMLElement} */ (head.querySelector('b')).textContent = title || '';
            line.textContent = task || ASIDE_T.running || '';

            var steps = doc.createElement('div');
            steps.className = 'flute-aip__agent-steps';
            steps.hidden = true;

            head.addEventListener('click', function () {
                steps.hidden = !steps.hidden;
                row.classList.toggle('is-open', !steps.hidden);
            });

            row.appendChild(head);
            row.appendChild(steps);
            agents.appendChild(row);
            syncAside();
            // A run that starts delegating is exactly when the panel earns its
            // place, so it opens itself the first time — once.
            if (!asideOpen() && !model.asideNudged) {
                model.asideNudged = true;
                toggleAside(true);
            }

            return { row: row, line: line, steps: steps };
        }

        /**
         * @param {FluteAIAsideRow|null} ref
         * @param {string} status
         * @param {string} [line]
         */
        function setAsideRow(ref, status, line) {
            if (!ref) { return; }
            ref.row.classList.remove('is-running', 'is-done', 'is-denied');
            ref.row.classList.add('is-' + status);
            if (line) {
                ref.line.textContent = line;
                if (status === 'running') {
                    var step = doc.createElement('div');
                    step.className = 'flute-aip__agent-step';
                    step.textContent = line;
                    ref.steps.appendChild(step);
                }
            }
        }

        /** Links to the cards a run drew; the card itself stays in the thread. */
        /**
         * @param {Element|null} node
         * @param {string} [title]
         */
        function asideArtifact(node, title) {
            var artifacts = aside.artifacts;
            if (!artifacts || !node) { return; }

            var row = doc.createElement('button');
            row.type = 'button';
            row.className = 'flute-aip__artifact';
            row.textContent = title || ASIDE_T.artifact || '';
            row.addEventListener('click', function () {
                node.scrollIntoView({ block: 'center', behavior: 'smooth' });
                node.classList.add('is-flash');
                setTimeout(function () { node.classList.remove('is-flash'); }, 1200);
            });
            artifacts.appendChild(row);
            syncAside();
        }

        function syncAside() {
            var hasPlan = aside.plan && aside.plan.childNodes.length > 0;
            var hasAgents = aside.agents && aside.agents.childNodes.length > 0;
            var hasArtifacts = aside.artifacts && aside.artifacts.childNodes.length > 0;
            var any = hasPlan || hasAgents || hasArtifacts;
            if (aside.planWrap) { aside.planWrap.hidden = !hasPlan; }
            if (aside.agentsWrap) { aside.agentsWrap.hidden = !hasAgents; }
            if (aside.artifactsWrap) { aside.artifactsWrap.hidden = !hasArtifacts; }
            if (aside.empty) { aside.empty.hidden = !!any; }
            if (aside.dot) { aside.dot.hidden = asideOpen() || !any; }
        }

        /** @param {boolean} [force] */
        function toggleAside(force) {
            var next = typeof force === 'boolean' ? force : !asideOpen();
            app.classList.toggle('is-aside-open', next);
            doc.cookie = 'ai-aside=' + (next ? 'open' : 'closed') + ';path=/;max-age=31536000;samesite=lax';
            syncAside();
        }

        /* Live status slot above the composer, emptied when the run ends —
           by then the transcript owns the same card. */
        /** @param {Node} node */
        function showLive(node) {
            var plan = aside.plan;
            if (plan && asideOpen()) {
                clear(plan);
                plan.appendChild(node);
                if (liveHost) { clear(liveHost); liveHost.hidden = true; }
                syncAside();

                return;
            }
            if (!liveHost) { return; }
            clear(liveHost);
            liveHost.appendChild(node);
            liveHost.hidden = false;
            syncAside();
        }
        function clearLive() {
            if (liveHost) { clear(liveHost); liveHost.hidden = true; }
            if (aside.plan) { clear(aside.plan); }
            if (aside.agents) { clear(aside.agents); }
            syncAside();
        }

        return {
            isOpen: asideOpen,
            toggle: toggleAside,
            sync: syncAside,
            row: asideRow,
            setRow: setAsideRow,
            artifact: asideArtifact,
            clearArtifacts: function () { if (aside.artifacts) { clear(aside.artifacts); } },
            live: showLive,
            clearLive: clearLive,
        };
    }

    global.FluteAIAside = { create: create };
})(window);
