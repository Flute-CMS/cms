{{-- Stands between the tab list and the panels. The tab named in the address, or the one remembered, is open before the first paint: panels still on their way from the server are fixed as the parser adds them. --}}
<script @nonce>
(function (group) {
    if (!group) { return; }
    var named = location.hash.match(/^#tab-([^~]+)$/);
    var key = null;
    try {
        if (named) {
            key = decodeURIComponent(named[1]);
        } else if (!location.hash && !group.hasAttribute('data-flute-tabs-forget')) {
            var id = group.getAttribute('data-flute-component');
            key = id ? (JSON.parse(localStorage.getItem('flute-admin-ui-tabs') || '{}')[location.pathname + '::' + id] || null) : null;
        }
    } catch (e) { return; }
    if (key === null) { return; }
    var tabs = group.querySelectorAll('[data-flute-tab]');
    var open = Array.prototype.filter.call(tabs, function (t) { return t.getAttribute('data-flute-tab') === String(key); })[0];
    if (!open || open.classList.contains('is-active')) { return; }
    tabs.forEach(function (t) {
        t.classList.toggle('is-active', t === open);
        t.setAttribute('aria-selected', t === open ? 'true' : 'false');
        t.setAttribute('tabindex', t === open ? '0' : '-1');
    });
    var fold = open.closest('details');
    if (fold) { fold.open = true; }
    function showPanels() {
        group.querySelectorAll('[data-flute-tab-panel]').forEach(function (p) {
            p.classList.toggle('is-hidden', p.getAttribute('data-flute-tab-panel') !== String(key));
        });
    }
    showPanels();
    if (document.readyState !== 'loading') { return; }
    var parsing = new MutationObserver(showPanels);
    parsing.observe(group, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', function () { parsing.disconnect(); }, { once: true });
})(document.currentScript && document.currentScript.parentElement);
</script>
