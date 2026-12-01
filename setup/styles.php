<?php defined('FLUTE_SETUP_ROOT') || exit; ?>
<style>
    <?php foreach ([
        'cyrillic-ext' => 'U+0460-052F, U+1C80-1C8A, U+20B4, U+2DE0-2DFF, U+A640-A69F, U+FE2E-FE2F',
        'cyrillic'     => 'U+0301, U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116',
        'latin-ext'    => 'U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF',
        'latin'        => 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD',
    ] as $subset => $range): ?>
    @font-face {
        font-family: 'Onest';
        font-style: normal;
        font-weight: 300 800;
        font-display: swap;
        src: url('<?= $e($assetBase) ?>/fonts/onest/Onest-<?= $subset ?>.woff2') format('woff2');
        unicode-range: <?= $range ?>;
    }
    <?php endforeach; ?>

    :root {
        --bg: #f4f4f5;
        --stage: #e9e9ec;
        --panel: #ffffff;
        --fill: rgba(20, 20, 24, .05);
        --fill-2: rgba(20, 20, 24, .09);
        --line: rgba(20, 20, 24, .1);
        --line-2: rgba(20, 20, 24, .22);
        --text: #16171a;
        --muted: #686b73;
        --accent: #e04e0b;
        --on-accent: #fff;
        --ok: #17914c;
        --bad: #d92d20;
        --r: 12px;
        --ease: cubic-bezier(.2, .8, .2, 1);
        --mono: ui-monospace, 'SF Mono', Menlo, Consolas, monospace;
        color-scheme: light;
    }

    @media (prefers-color-scheme: dark) {
        :root {
            --bg: #0c0c0d;
            --stage: #141416;
            --panel: #1b1b1e;
            --fill: rgba(255, 255, 255, .06);
            --fill-2: rgba(255, 255, 255, .1);
            --line: rgba(255, 255, 255, .08);
            --line-2: rgba(255, 255, 255, .2);
            --text: #f1f2f3;
            --muted: #979aa1;
            --accent: #fb691e;
            --ok: #4ade80;
            --bad: #f97066;
            color-scheme: dark;
        }
    }

    * { box-sizing: border-box; }
    html, body { height: 100%; }

    body {
        margin: 0;
        background: var(--bg) linear-gradient(to bottom, color-mix(in oklab, var(--accent) 5%, var(--bg)), var(--bg) 320px) no-repeat;
        color: var(--text);
        font: 15px/1.5 Onest, system-ui, -apple-system, 'Segoe UI', sans-serif;
        -webkit-font-smoothing: antialiased;
    }

    button { font: inherit; color: inherit; cursor: pointer; }
    a { color: inherit; }
    p, h1, h2, ol, ul { margin: 0; }
    ol, ul { padding: 0; list-style: none; }
    [hidden] { display: none !important; }
    :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
    code, pre { font: 13px/1.6 var(--mono); }

    .app { display: grid; grid-template-columns: clamp(520px, 45vw, 720px) minmax(0, 1fr); min-height: 100%; }

    .left { display: flex; flex-direction: column; padding: 28px 64px; min-width: 0; }
    .top { display: flex; align-items: center; justify-content: space-between; gap: 16px; height: 40px; margin-left: -36px; }
    .brand { display: inline-flex; align-items: center; gap: 10px; font-size: 22px; font-weight: 700; letter-spacing: -.03em; text-decoration: none; }
    .brand svg { width: 30px; height: auto; display: block; }
    .brand svg path[fill="#EBEBEB"] { fill: currentColor; }

    .lang { position: relative; }
    .lang summary {
        display: inline-flex; align-items: center; gap: 8px; height: 32px; padding: 0 10px; border-radius: 9px;
        color: var(--muted); font-size: 13px; list-style: none; cursor: pointer; user-select: none;
    }
    .lang summary::-webkit-details-marker { display: none; }
    .lang summary:hover, .lang[open] summary { background: var(--fill); color: var(--text); }
    .lang img { width: 20px; height: 14px; border-radius: 3px; object-fit: cover; }
    .lang-menu {
        position: absolute; right: 0; top: 38px; z-index: 5; min-width: 168px; padding: 6px; border-radius: var(--r);
        background: var(--panel); box-shadow: 0 0 0 1px var(--line), 0 12px 32px rgba(12, 12, 14, .14);
    }
    .lang-menu a { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 8px; font-size: 14px; text-decoration: none; }
    .lang-menu a:hover { background: var(--fill); }
    .lang-menu a[aria-current] { font-weight: 600; }

    .main { margin: auto 0; padding: 40px 0; max-width: 520px; }
    h1 { margin-bottom: 10px; font-size: 32px; line-height: 1.15; font-weight: 600; letter-spacing: -.02em; text-wrap: balance; }
    h2 { font-size: 18px; font-weight: 600; letter-spacing: -.01em; }
    .lead { color: var(--muted); margin-bottom: 28px; max-width: 46ch; }
    .lead b { color: var(--text); font-weight: 500; }

    .label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: 500; }
    .path { display: flex; align-items: center; gap: 8px; min-height: 48px; padding: 6px 6px 6px 16px; border-radius: var(--r); background: var(--panel); }
    .path code { flex: 1; min-width: 0; padding: 6px 0; font-weight: 500; overflow-wrap: break-word; }
    .was { margin-top: 10px; font-size: 13px; color: var(--muted); overflow-wrap: break-word; }
    .was code { font-size: 12px; }

    .icon-btn {
        flex: none; width: 36px; height: 36px; display: grid; place-items: center; border: 0; border-radius: 9px; background: transparent; color: var(--muted);
        transition: background .15s, color .15s;
    }
    .icon-btn:hover { background: var(--fill); color: var(--text); }
    .icon-btn svg { width: 18px; height: 18px; }
    .icon-btn .i-done { display: none; color: var(--ok); }
    .icon-btn.is-done .i-copy { display: none; }
    .icon-btn.is-done .i-done { display: block; }

    .notice { display: flex; gap: 10px; margin-top: 16px; padding: 12px 14px; border-radius: var(--r); background: var(--fill); font-size: 13.5px; }
    .notice svg { flex: none; width: 18px; height: 18px; margin-top: 1px; color: var(--bad); }

    .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 28px; }
    .btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 44px; padding: 0 20px; border: 0; border-radius: var(--r);
        background: var(--accent); color: var(--on-accent); font-weight: 600; text-decoration: none; white-space: nowrap;
        transition: opacity .15s, transform .1s, background .15s;
    }
    .btn svg { width: 18px; height: 18px; }
    .btn:active { transform: scale(.98); }
    .btn[disabled] { opacity: .4; cursor: default; }
    .btn--quiet { background: var(--fill); color: var(--text); font-weight: 500; }
    .btn--quiet:hover { background: var(--fill-2); }
    .btn--small { height: 36px; padding: 0 14px; font-size: 14px; border-radius: 10px; }

    .hint { margin-top: 12px; font-size: 13px; color: var(--muted); max-width: 52ch; }
    .status { margin-top: 12px; font-size: 13.5px; font-weight: 500; }
    .status:empty { display: none; }
    .status.ok { color: var(--ok); }
    .status.err { color: var(--bad); }

    .tools { margin-top: 36px; }
    .tools summary {
        display: inline-flex; align-items: center; gap: 6px; color: var(--muted); font-size: 13.5px; list-style: none; cursor: pointer; border-radius: 6px;
    }
    .tools summary::-webkit-details-marker { display: none; }
    .tools summary:hover, .tools[open] summary { color: var(--text); }
    .tools summary svg { width: 16px; height: 16px; transition: transform .2s var(--ease); }
    .tools[open] summary svg { transform: rotate(90deg); }
    .tools-body { padding-top: 14px; }
    .fix-list { display: grid; gap: 2px; margin: 12px -12px 0; }
    .fix { display: grid; grid-template-columns: 20px 1fr; gap: 12px; padding: 10px 12px; border-radius: var(--r); cursor: pointer; }
    .fix:hover { background: var(--fill); }
    .fix.is-off { cursor: default; color: var(--muted); }
    .fix.is-off:hover { background: none; }
    .fix input {
        appearance: none; -webkit-appearance: none; width: 20px; height: 20px; margin: 1px 0 0; border-radius: 6px; background: var(--panel);
        box-shadow: inset 0 0 0 1.5px var(--line-2); display: grid; place-items: center; cursor: inherit; transition: background .15s;
    }
    .fix input::after { content: ''; width: 10px; height: 6px; margin-top: -2px; border: solid var(--on-accent); border-width: 0 0 2px 2px; transform: rotate(-45deg) scale(0); transition: transform .15s var(--ease); }
    .fix input:checked { background: var(--accent); box-shadow: none; }
    .fix input:checked::after { transform: rotate(-45deg) scale(1); }
    .fix input:disabled { opacity: .5; }
    .fix b { display: block; font-size: 14px; font-weight: 500; color: var(--text); }
    .fix.is-off b { color: var(--muted); }
    .fix span { display: block; font-size: 13px; color: var(--muted); }
    .fix em { font-style: normal; font-weight: 400; color: var(--muted); }

    .foot { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 18px; font-size: 13px; color: var(--muted); }
    .foot a { text-decoration: none; }
    .foot a:hover { color: var(--text); }
    .foot span { margin-right: auto; }

    .stage { display: grid; place-items: center; margin: 12px 12px 12px 0; padding: 48px; border-radius: 24px; background: var(--stage); min-width: 0; }
    .guide { width: 100%; max-width: 520px; }
    .over { display: block; margin-bottom: 6px; font-size: 13px; color: var(--muted); }
    .guide-head { display: flex; align-items: center; gap: 10px; margin-bottom: 24px; }
    .guide-head h2 { margin-right: auto; }
    .mark { flex: none; width: 24px; height: 24px; display: grid; place-items: center; }
    .mark svg, .mark img { max-width: 22px; max-height: 22px; display: block; }
    .mark img { border-radius: 5px; }
    .srv-mark { width: 22px; height: 22px; display: grid; place-items: center; border-radius: 6px; color: #fff; font-size: 10px; font-weight: 700; }
    .link { padding: 0; border: 0; background: none; color: var(--muted); font-size: 13px; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: var(--line); border-radius: 4px; }
    .link:hover { color: var(--text); }

    .picker { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-bottom: 24px; }
    .tile {
        display: flex; align-items: center; gap: 10px; min-height: 48px; padding: 8px 12px; border: 0; border-radius: var(--r); background: var(--fill);
        font-size: 14px; font-weight: 500; text-align: left; transition: background .15s;
    }
    .tile:hover { background: var(--fill-2); }
    .tile[aria-pressed="true"] { background: var(--panel); }
    .tile span:last-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    .steps { display: grid; gap: 18px; counter-reset: step; }
    .steps > li { display: grid; grid-template-columns: 24px minmax(0, 1fr); gap: 12px; counter-increment: step; }
    .steps > li::before {
        content: counter(step); width: 24px; height: 24px; display: grid; place-items: center; border-radius: 50%; background: var(--fill-2);
        font-size: 12px; font-weight: 600;
    }
    .steps p { padding-top: 1px; }
    .steps p + * { margin-top: 10px; }
    .trail { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 14px; font-weight: 500; }
    .trail li { display: inline-flex; align-items: center; gap: 6px; }
    .trail li + li::before { content: ''; width: 5px; height: 5px; border: solid var(--muted); border-width: 1.5px 1.5px 0 0; transform: rotate(45deg); margin-right: 2px; }
    .code { position: relative; padding: 12px 52px 12px 14px; border-radius: var(--r); background: var(--panel); }
    .code pre { margin: 0; white-space: pre; overflow-x: auto; }
    .code--line pre { white-space: pre-wrap; overflow-wrap: break-word; }
    .code .icon-btn { position: absolute; right: 6px; top: 6px; }
    .file { display: inline-block; padding: 4px 10px; border-radius: 8px; background: var(--fill); overflow-wrap: anywhere; }
    .notes { display: grid; gap: 6px; margin-top: 24px; font-size: 13px; color: var(--muted); }

    @media (max-width: 1023px) {
        .app { display: flex; flex-direction: column; }
        .left { display: contents; }
        .top { margin: 20px 20px 0; }
        .main { margin: 0; padding: 36px 20px 32px; max-width: none; }
        h1 { font-size: 28px; }
        .stage { margin: 0 8px; padding: 28px 20px; border-radius: 20px; }
        .foot { order: 1; padding: 20px; }
        .foot span { flex-basis: 100%; }
        .guide { max-width: none; }
    }

    @media (max-width: 479px) {
        .picker { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .actions .btn { flex: 1 1 auto; }
    }

    @media (prefers-reduced-motion: reduce) {
        * { transition: none !important; }
    }
</style>
