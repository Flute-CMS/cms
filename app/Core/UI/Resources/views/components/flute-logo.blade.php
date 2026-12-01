@props([
    'uid' => null,
    'size' => null,
    'assemble' => true,
    'idle' => false,
    'hover' => false,
    'speed' => 1,
    'delay' => 0,
    'title' => null,
    'bodyColor' => null,
])

@php
    // $uid namespaces url(#)/use refs so several logos can share one page.
    $uid = $uid ?: 'fl-' . substr(md5(uniqid('flute-logo', true)), 0, 8);
    $assemble = filter_var($assemble, FILTER_VALIDATE_BOOLEAN);
    $idle = filter_var($idle, FILTER_VALIDATE_BOOLEAN);
    $hover = filter_var($hover, FILTER_VALIDATE_BOOLEAN);
    $speed = max(0.2, (float) $speed);
    $delay = max(0.0, (float) $delay);

    $vars = '--fl-t:' . round(1 / $speed, 3) . 's;--fl-d:' . round($delay, 3) . 's;';
    $vars .= $size ? 'height:' . (int) $size . 'px;width:auto;' : '';
@endphp

<svg id="{{ $uid }}"
    {{ $attributes->merge([
        'class' => 'flute-logo' . ($assemble ? ' flute-logo--assemble' : '') . ($idle ? ' flute-logo--idle' : '') . ($hover ? ' flute-logo--hover' : ''),
        'style' => $vars,
    ]) }}
    viewBox="0 0 1991 2373" fill="none" xmlns="http://www.w3.org/2000/svg"
    role="{{ $title ? 'img' : 'presentation' }}" @if(!$title) aria-hidden="true" @endif>
    @if($title)<title>{{ $title }}</title>@endif
    <style>
        .flute-logo { --fl-t: 1s; --fl-d: 0s; overflow: visible; }
        .flute-logo .fl-mark, .flute-logo .fl-body, .flute-logo .fl-mid, .flute-logo .fl-tail {
            transform-box: fill-box;
            transform-origin: 50% 50%;
        }

        .flute-logo--assemble .fl-body {
            animation: fl-body-in calc(var(--fl-t) * 1.05) cubic-bezier(.3, .18, .18, 1) var(--fl-d) both;
        }
        .flute-logo--assemble .fl-mid {
            animation: fl-brick-in calc(var(--fl-t) * .8) cubic-bezier(.22, 1.24, .36, 1) calc(var(--fl-d) + var(--fl-t) * .5) both;
        }
        .flute-logo--assemble .fl-tail {
            animation: fl-brick-in calc(var(--fl-t) * .8) cubic-bezier(.22, 1.24, .36, 1) calc(var(--fl-d) + var(--fl-t) * .72) both;
        }
        .flute-logo--assemble .fl-mark {
            animation: fl-settle calc(var(--fl-t) * .5) cubic-bezier(.34, 1.5, .64, 1) calc(var(--fl-d) + var(--fl-t) * 1.22) both;
        }
        .flute-logo--assemble .fl-sheen {
            animation: fl-sheen-once calc(var(--fl-t) * 1.15) ease-out calc(var(--fl-d) + var(--fl-t) * 1.3) both;
        }

        /* Hover replays a wobble, never the build-in: rebuilding makes the mark vanish
           on every hover. No dwell keyframe — a hold inside a looping animation reads as
           a stutter. Parent :hover is matched too: at 26px the pointer lands on the
           wrapper far more often than on the shapes themselves. */
        .flute-logo--hover:hover .fl-mid,
        :hover > .flute-logo--hover .fl-mid {
            animation: fl-brick-wave calc(var(--fl-t) * .72) ease-in-out infinite alternate both;
        }
        .flute-logo--hover:hover .fl-tail,
        :hover > .flute-logo--hover .fl-tail {
            animation: fl-brick-wave calc(var(--fl-t) * .72) ease-in-out calc(var(--fl-t) * .14) infinite alternate both;
        }
        .flute-logo--hover:hover .fl-sheen,
        :hover > .flute-logo--hover .fl-sheen {
            animation: fl-sheen-loop calc(var(--fl-t) * 1.6) ease-in-out infinite both;
        }

        .flute-logo--idle .fl-sheen { animation: fl-sheen-loop 5.5s ease-in-out infinite; }
        .flute-logo--idle .fl-body { animation: fl-breathe 4.5s ease-in-out infinite; }
        .flute-logo--idle .fl-stop-a { animation: fl-warm-a 4s ease-in-out infinite; }
        .flute-logo--idle .fl-stop-b { animation: fl-warm-b 4s ease-in-out infinite; }
        .flute-logo--idle .fl-stop-c { animation: fl-hot-a 5s ease-in-out infinite; }
        .flute-logo--idle .fl-stop-d { animation: fl-hot-b 5s ease-in-out infinite; }

        .flute-logo--assemble.flute-logo--idle .fl-body {
            animation:
                fl-body-in calc(var(--fl-t) * 1.05) cubic-bezier(.3, .18, .18, 1) var(--fl-d) both,
                fl-breathe 4.5s ease-in-out calc(var(--fl-d) + var(--fl-t) * 1.4) infinite;
        }
        .flute-logo--assemble.flute-logo--idle .fl-sheen {
            animation: fl-sheen-loop 5.5s ease-in-out calc(var(--fl-d) + var(--fl-t) * 1.3) infinite both;
        }

        @keyframes fl-body-in {
            from { opacity: .3; transform: translateY(80px); clip-path: polygon(-60% 128%, 200% 96%, 200% 260%, -60% 260%); }
            to { opacity: 1; transform: translateY(0); clip-path: polygon(-60% -32%, 200% -72%, 200% 260%, -60% 260%); }
        }
        @keyframes fl-brick-wave {
            from { transform: none; }
            to { transform: translate(240px, -185px); }
        }
        @keyframes fl-brick-in {
            from { opacity: 0; transform: translate(1180px, -910px); }
            to { opacity: 1; transform: none; }
        }
        @keyframes fl-settle {
            0% { transform: scale(1); }
            45% { transform: scale(1.04); }
            100% { transform: scale(1); }
        }
        @keyframes fl-sheen-once {
            from { transform: translateX(0); }
            to { transform: translateX(4000px); }
        }
        @keyframes fl-sheen-loop {
            0% { transform: translateX(0); }
            34% { transform: translateX(4000px); }
            100% { transform: translateX(4000px); }
        }
        @keyframes fl-breathe {
            0%, 100% { opacity: .85; }
            50% { opacity: 1; }
        }
        @keyframes fl-warm-a { 0%, 100% { stop-color: #FB691E; } 50% { stop-color: #FEA805; } }
        @keyframes fl-warm-b { 0%, 100% { stop-color: #FEA805; } 50% { stop-color: #FB691E; } }
        @keyframes fl-hot-a { 0%, 100% { stop-color: #E93424; } 50% { stop-color: #FE701D; } }
        @keyframes fl-hot-b { 0%, 100% { stop-color: #FE701D; } 50% { stop-color: #E93424; } }

        @media (prefers-reduced-motion: reduce) {
            .flute-logo .fl-mark, .flute-logo .fl-body, .flute-logo .fl-mid,
            .flute-logo .fl-tail, .flute-logo .fl-sheen {
                animation: none !important;
                opacity: 1;
                transform: none;
                clip-path: none;
            }
            .flute-logo .fl-sheen { opacity: 0; }
        }
    </style>
    <g class="fl-mark">
        <path id="{{ $uid }}-body" class="fl-body" fill="{{ $bodyColor ?: 'currentColor' }}"
            d="M539.846 1621.96C537.789 2054.34 536.247 2145.86 530.077 2152.54C526.478 2157.68 520.309 2161.28 517.224 2161.28C514.139 2161.28 486.376 2145.34 455.014 2125.81C424.167 2106.78 336.251 2052.28 259.645 2004.98C175.328 1952.54 110.034 1908.33 93.0676 1892.39C55.022 1855.89 27.7732 1812.19 12.8634 1764.37L0.0101389 1723.76V1236.88C0.0101389 698.069 -1.5322 724.804 33.4286 651.797C56.0503 605.011 105.921 551.028 157.848 517.609C179.956 503.214 325.454 410.671 480.721 311.958C985.082 -8.34471 942.409 16.8476 1003.59 3.99439C1045.75 -4.7458 1090.99 0.909699 1135.72 20.4466C1172.22 36.8987 1534.17 262.601 1553.19 281.11C1571.19 298.59 1572.22 313.5 1556.28 331.495C1550.11 339.207 1476.59 388.049 1393.3 439.976C1310.01 491.903 1113.1 615.294 956.291 714.521C639.073 914.003 616.451 931.483 579.434 1002.43C540.36 1077.5 542.931 1039.45 539.846 1621.96Z" />
        <path id="{{ $uid }}-mid" class="fl-mid" fill="url(#{{ $uid }}-warm)"
            d="M1144.74 1439.24C1054.26 1496.83 970.967 1548.75 959.656 1554.41C928.809 1570.35 884.089 1570.84 848.605 1555.95C794.631 1533.31 760.174 1499.91 733.953 1444.9C727.864 1432.12 719.632 1411.61 719.632 1411.61L718.016 1308.14C718.016 1209.94 718.53 1203.77 731.383 1170.87C766.344 1080.38 811.073 1032.05 928.809 958.019C974.052 929.742 1167.88 806.351 1359.65 683.989C1749.36 435.664 1742.16 439.263 1800.77 454.687C1893.31 478.337 1965.81 551.857 1985.34 642.858C1995.11 686.045 1989.46 780.645 1975.58 822.289C1950.9 894.782 1896.91 964.189 1833.68 1004.81L1833.66 1004.81C1816.68 1015.62 1754.48 1055.2 1694.86 1092.21C1500.01 1214.57 1311.83 1333.33 1144.74 1439.24Z" />
        <path id="{{ $uid }}-tail" class="fl-tail" fill="url(#{{ $uid }}-hot)"
            d="M1258.08 2194.01C1114.13 2285.01 985.596 2363.16 973.257 2366.76C911.047 2386.3 833.414 2359.05 775.831 2297.87C731.616 2250.05 710.537 2194.01 710.537 2119.98C710.537 2043.89 734.187 1976.02 782.515 1915.87C815.934 1873.71 833.414 1859.83 918.759 1805.84C958.347 1781.17 1010.27 1747.75 1034.44 1732.32C1058.6 1716.39 1102.3 1688.62 1132.12 1669.6C1270.94 1581.68 1405.64 1495.82 1499.73 1435.67C1656.02 1335.93 1759.87 1270.64 1779.41 1260.87C1788.67 1256.24 1808.72 1251.1 1823.63 1249.56C1877.61 1243.9 1939.82 1286.06 1968.61 1348.27C1982.49 1378.09 1983.01 1382.2 1984.55 1476.8C1986.61 1595.57 1980.95 1630.53 1946.5 1699.93C1917.71 1758.03 1870.93 1807.9 1810.77 1844.92C1767.59 1871.65 1640.08 1951.86 1258.08 2194.01Z" />
    </g>
    <g clip-path="url(#{{ $uid }}-clip)">
        <g transform="rotate(-24 995 1186)">
            <rect class="fl-sheen" x="-1400" y="-2200" width="520" height="7000" fill="url(#{{ $uid }}-sheen)" />
        </g>
    </g>
    <defs>
        <linearGradient id="{{ $uid }}-warm" x1="1918.45" y1="560.948" x2="826.466" y2="1406.11" gradientUnits="userSpaceOnUse">
            <stop class="fl-stop-a" stop-color="#FB691E" />
            <stop class="fl-stop-b" offset="1" stop-color="#FEA805" />
        </linearGradient>
        <linearGradient id="{{ $uid }}-hot" x1="411.364" y1="2550.45" x2="1982.02" y2="1600.58" gradientUnits="userSpaceOnUse">
            <stop class="fl-stop-c" stop-color="#E93424" />
            <stop class="fl-stop-d" offset="1" stop-color="#FE701D" />
        </linearGradient>
        <linearGradient id="{{ $uid }}-sheen" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0" stop-color="#FFFFFF" stop-opacity="0" />
            <stop offset="0.5" stop-color="#FFFFFF" stop-opacity="0.45" />
            <stop offset="1" stop-color="#FFFFFF" stop-opacity="0" />
        </linearGradient>
        <clipPath id="{{ $uid }}-clip">
            <use href="#{{ $uid }}-body" />
            <use href="#{{ $uid }}-mid" />
            <use href="#{{ $uid }}-tail" />
        </clipPath>
    </defs>
</svg>
