// @ts-check
/* The admin shell aura: one Paper shader behind the page top, mounted through FluteShader (kit fx/shader.js). */
(function () {
    'use strict';

    var aura = /** @type {HTMLElement | null} */ (document.querySelector('[data-shell-aura]'));
    if (aura && window.FluteShader && 'IntersectionObserver' in window) {
        window.FluteShader.mount(aura, { preset: 'mesh', vars: '--aura', src: aura.dataset.src });
    }
})();
