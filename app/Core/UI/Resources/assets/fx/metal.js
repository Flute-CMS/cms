// @ts-check
/* FluteEffects.metal: a liquid-metal ring on a round control (Paper liquidMetal through FluteShader). The CSS ring of kit .fx-metal stays under it, so without WebGL nothing is missing. */
(function () {
    'use strict';

    var fx = window.FluteEffects;
    if (!fx || fx.metal) return;

    /** @param {HTMLElement} el */
    function metal(el) {
        if (el.querySelector(':scope > .fx-metal__gl') || !window.FluteShader) return;
        var ring = document.createElement('span');
        ring.className = 'fx-metal__gl';
        ring.setAttribute('aria-hidden', 'true');
        var gl = document.createElement('span');
        ring.appendChild(gl);
        el.appendChild(ring);
        window.FluteShader.mount(gl, { preset: 'metal', vars: '--fx-metal' });
    }

    fx.metal = metal;
})();
