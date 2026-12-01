// @ts-check
/**
 * Hold Alt to see every block and every text that can be edited outlined; let go and they fade.
 * Alt pressed in the shell arrives as `reveal {on}`; pressed here it is read directly. Alt held with another
 * key (Alt+Tab, Alt+arrows) never reveals.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || !C.bridge || C.reveal) return;

    var root = document.documentElement;
    var HOLD = 150;
    var timer = 0;
    var sheet = new CSSStyleSheet();

    sheet.replaceSync(
        ':root [data-fs-id]{outline:1px dashed transparent;outline-offset:-1px;transition:outline-color var(--studio-reveal-dur) var(--studio-reveal-ease)}'
        + ':root.studio-reveal [data-fs-id]{outline-color:var(--studio-reveal-block)}'
        + ':root.studio-reveal [data-studio-editable]{outline:1px solid var(--studio-reveal-text);outline-offset:2px}',
    );
    document.adoptedStyleSheets = document.adoptedStyleSheets.concat(sheet);

    /** @param {boolean} on */
    function set(on) {
        global.clearTimeout(timer);
        if (!on) {
            root.classList.remove('studio-reveal');
            return;
        }
        timer = global.setTimeout(function () { root.classList.add('studio-reveal'); }, HOLD);
    }

    C.bridge.on('reveal', function (data) { set(!!data.on); });
    document.addEventListener('keydown', function (event) {
        set(event.key === 'Alt' && !event.repeat ? true : event.key === 'Alt' && root.classList.contains('studio-reveal'));
    });
    document.addEventListener('keyup', function (event) {
        if (event.key === 'Alt') set(false);
    });
    global.addEventListener('blur', function () { set(false); });

    C.reveal = { set: set };
})(window);
