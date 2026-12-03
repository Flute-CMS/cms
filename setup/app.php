<?php defined('FLUTE_SETUP_ROOT') || exit; ?>
<script>
var DATA = {
    ui: <?= json_encode($uiForJs, $jsFlags) ?>,
    catalog: <?= json_encode($serverCatalogForJs, $jsFlags) ?>,
    detected: <?= json_encode($detectedCatalogKey, $jsFlags) ?>,
    guides: <?= json_encode(array_map(static fn (array $g): array => [
        'file' => $g['file'], 'code' => $g['code'], 'restart' => $g['restart'],
    ], $guides), $jsFlags) ?>,
    panelGuides: <?= json_encode($panelGuidesForJs, $jsFlags) ?>,
    commonNotes: <?= json_encode(count((array) $tRaw('panel_common.default_notes')), $jsFlags) ?>,
    fixes: <?= json_encode($autoFixesForJs, $jsFlags) ?>,
    recommendedFixIds: <?= json_encode($recommendedFixIds, $jsFlags) ?>,
    accessDefault: <?= json_encode($accessDefault, $jsFlags) ?>,
    publicPath: <?= json_encode($publicPathFwd, $jsFlags) ?>,
    storageProbe: <?= json_encode($storageProbeUrl, $jsFlags) ?>
};

function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
function tr(key, vars) {
    var s = String(DATA.ui[key] != null ? DATA.ui[key] : key);
    if (vars) Object.keys(vars).forEach(function (k) { s = s.split(':' + k).join(String(vars[k])); });
    return s;
}
function byId(id) { return document.getElementById(id); }

var byKey = {};
DATA.catalog.forEach(function (c) { byKey[c.key] = c; });
var currentServer = byKey[DATA.detected] ? DATA.detected : 'generic';

function copyText(text, btn) {
    var done = function () {
        btn.classList.add('is-done');
        setTimeout(function () { btn.classList.remove('is-done'); }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, done);
    else {
        var ta = document.createElement('textarea');
        ta.value = text; document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta); done();
    }
}
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (btn) copyText(btn.dataset.copy, btn);

    var lang = document.querySelector('.lang[open]');
    if (lang && !lang.contains(e.target)) lang.open = false;
});

function codeBlock(text) {
    var line = text.indexOf('\n') === -1;
    return '<div class="code' + (line ? ' code--line' : '') + '"><pre>' + (line ? esc(text).replace(/\//g, '/<wbr>') : esc(text)) + '</pre><button class="icon-btn" type="button" data-copy="' + esc(text) +
        '" title="' + esc(tr('copy')) + '" aria-label="' + esc(tr('copy')) + '">' + byId('copy-icons').innerHTML + '</button></div>';
}
function step(title, body) { return '<li><div><p>' + title + '</p>' + (body || '') + '</div></li>'; }
function isCommand(text) { return /^(sudo |nginx |iisreset|docker |systemctl |service )/.test(text); }

function renderGuide() {
    var cat = byKey[currentServer] || byKey.generic;
    var tile = document.querySelector('.tile[data-server="' + cat.key + '"]');
    var general = cat.key === 'generic';
    var steps = '', notes = [];

    if (cat.kind === 'panel') {
        var panel = DATA.panelGuides[cat.panelKey] || DATA.panelGuides.generic;
        var trail = panel.crumbs.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('');
        steps += step(esc(tr('g_open')), trail ? '<ol class="trail">' + trail + '</ol>' : '');
        steps += step(tr('g_field', { field: '<b>' + esc(panel.root_label) + '</b>' }), codeBlock(DATA.publicPath));
        steps += step(esc(tr('g_save')));
        notes = panel.notes.slice(DATA.commonNotes, DATA.commonNotes + 2);
    } else if (cat.kind === 'cli') {
        steps += step(esc(tr('g_cli_stop')));
        steps += step(esc(tr('g_cli_run')), codeBlock(DATA.guides[cat.guideKey].code));
    } else {
        var g = DATA.guides[cat.guideKey] || DATA.guides.unknown;
        steps += step(esc(tr('g_file')), '<code class="file">' + esc(g.file) + '</code>');
        steps += step(esc(tr('g_code')), codeBlock(g.code));
        steps += isCommand(g.restart) ? step(esc(tr('g_restart')), codeBlock(g.restart)) : step(esc(g.restart));
    }

    byId('guide-mark').innerHTML = tile ? tile.querySelector('.mark').innerHTML : '';
    byId('guide-mark').hidden = general;
    byId('guide-name').textContent = general ? tr('guide_general') : cat.name;
    byId('guide-change').textContent = tr(general ? 'guide_pick' : 'guide_change');
    byId('steps').innerHTML = steps;
    byId('notes').innerHTML = notes.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('');
    byId('notes').hidden = !notes.length;
}

var picker = byId('picker'), change = byId('guide-change');
function togglePicker(open) {
    picker.hidden = !open;
    change.setAttribute('aria-expanded', String(open));
}
change.addEventListener('click', function () { togglePicker(picker.hidden); });
picker.addEventListener('click', function (e) {
    var tile = e.target.closest('.tile');
    if (!tile) return;
    picker.querySelectorAll('.tile').forEach(function (t) { t.setAttribute('aria-pressed', String(t === tile)); });
    currentServer = tile.dataset.server;
    togglePicker(false);
    renderGuide();
    if (byId('tools').open) renderFixes();
});
renderGuide();

byId('recheck').addEventListener('click', function () { location.reload(); });

function report(note, ok, message) {
    note.textContent = message;
    note.className = 'status ' + (ok ? 'ok' : 'err');
}

function send(body, btn, note, after) {
    var prev = btn.textContent;
    btn.disabled = true;
    btn.textContent = tr('applying');
    fetch(location.pathname || '/', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        report(note, data.ok, data.message || tr(data.ok ? 'done' : 'error'));
        if (data.ok && data.reload) { btn.textContent = tr('reloading'); setTimeout(after, 900); return; }
        btn.disabled = false; btn.textContent = prev;
    })
    .catch(function () { report(note, false, tr('request_fail')); btn.disabled = false; btn.textContent = prev; });
}

function applyFixes(ids, btn, note) {
    if (!ids.length) { report(note, false, tr('select_one')); return; }
    send('action=apply_fixes&' + ids.map(function (id) { return 'fixes[]=' + encodeURIComponent(id); }).join('&'), btn, note, function () { location.reload(); });
}

var universal = byId('universal');
if (universal) {
    universal.disabled = true;
    fetch(DATA.storageProbe, { cache: 'no-store' })
        .then(function (r) { return r.ok ? r.text() : ''; })
        .catch(function () { return ''; })
        .then(function (body) {
            if (body.trim() !== 'flute-storage-probe') { universal.disabled = false; return; }
            var warn = document.createElement('div');
            warn.className = 'notice';
            warn.innerHTML = byId('warn-icon').innerHTML + '<span>' + esc(tr('universal_unsafe')) + '</span>';
            byId('notices').appendChild(warn);
            universal.remove();
            byId('primary-hint').remove();
            byId('recheck').classList.remove('btn--quiet');
        });
    universal.addEventListener('click', function () {
        send('action=enable_bridge', this, byId('oc-note'), function () { location.href = location.pathname || '/'; });
    });
}

var oneClick = byId('oneclick');
if (oneClick) {
    oneClick.addEventListener('click', function () {
        applyFixes((this.dataset.fixes || '').split(',').filter(Boolean), this, byId('oc-note'));
    });
}

function fixesForServer() {
    var server = (byKey[currentServer] || {}).guideKey || 'unknown';
    var access = DATA.accessDefault;
    return DATA.fixes.filter(function (f) {
        if (f.group === 'runtime') return true;
        if (f.id === 'root_htaccess') return server === 'apache' || server === 'unknown' || access === 'none';
        if (f.id === 'root_webconfig') return server === 'iis' || access === 'none';
        if (f.id === 'public_htaccess') return server === 'apache' || server === 'iis' || server === 'unknown' || access === 'none';
        if (f.id === 'nginx_snippet') return server === 'nginx' || server === 'unknown';
        if (f.id === 'caddy_snippet') return server === 'caddy' || server === 'unknown';
        if (f.id === 'router_php') return server === 'php' || server === 'unknown' || access === 'full';
        return true;
    });
}

function renderFixes() {
    var list = fixesForServer();
    byId('fix-list').innerHTML = list.map(function (f) {
        var checked = f.available && (f.recommended || DATA.recommendedFixIds.indexOf(f.id) !== -1 || f.group === 'runtime');
        var state = f.available ? '' : ' <em>· ' + esc(tr(f.exists ? 'already' : 'no_perms')) + '</em>';
        return '<label class="fix' + (f.available ? '' : ' is-off') + '">' +
            '<input type="checkbox" name="fix" value="' + esc(f.id) + '"' + (f.available ? '' : ' disabled') + (checked ? ' checked' : '') + '>' +
            '<span><b>' + esc(f.label) + state + '</b><span>' + esc(f.desc) + '</span></span></label>';
    }).join('');
    var anyAvailable = list.some(function (f) { return f.available; });
    byId('autofix').hidden = !anyAvailable;
    byId('fix-hint').textContent = tr(anyAvailable ? 'tools_sub' : 'tools_none');
}

byId('tools').addEventListener('toggle', function () { if (this.open) renderFixes(); });
byId('autofix').addEventListener('click', function () {
    var ids = Array.prototype.map.call(document.querySelectorAll('#fix-list input:checked'), function (el) { return el.value; });
    applyFixes(ids, this, byId('fix-note'));
});
</script>
