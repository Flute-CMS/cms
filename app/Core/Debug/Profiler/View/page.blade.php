@php
    /** @var \Flute\Core\Debug\Profiler\Profile|null $profile */
    /** @var \Flute\Core\Debug\Profiler\Contracts\DataCollectorInterface[] $collectors */
    /** @var \Flute\Core\Debug\Profiler\Contracts\DataCollectorInterface|null $activeCollector */
    /** @var array<int,array<string,mixed>> $history */
    /** @var string $token */
    /** @var string $query */
    $profilerCss = $profilerCss ?? '';
    $fmt = \Flute\Core\Debug\DebugFormat::class;
    $tone = static fn (int $c): string => $c >= 500 ? 'error' : ($c >= 400 ? 'warning' : 'success');
    $code = $profile?->getStatusCode() ?? 0;
    $statusClass = $tone($code);
    $statusText = \Symfony\Component\HttpFoundation\Response::$statusTexts[$code] ?? '';
    $base = '/_profiler';
    $tok = $profile?->getToken() ?? '';
    $qs = $query !== '' ? '?q=' . urlencode($query) : '';
    $fluteLogo = $fluteLogo ?? '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="dark light">
    <title>Flute Profiler{{ $tok !== '' ? ' · ' . $tok : '' }}</title>
    <link rel="stylesheet" href="/assets/fonts/geist/geist.css">
    <style>{!! $profilerCss !!}</style>
    <script src="/assets/js/htmx/core.js" defer @nonce></script>
    <script @nonce>
        (function () {
            try {
                var t = localStorage.getItem('flute-profiler-theme');
                if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t);
                else if (window.matchMedia('(prefers-color-scheme: light)').matches) document.documentElement.setAttribute('data-theme', 'light');
                else document.documentElement.setAttribute('data-theme', 'dark');
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>
</head>
<body hx-boost="true" class="fp">
<header class="fp-top">
    <a class="fp-brand" href="{{ $base }}">
        <span class="fp-brand__logo">{!! $fluteLogo !!}</span>
        <span class="fp-brand__text">Flute <em>Profiler</em></span>
    </a>

    <form class="fp-search" method="get" action="{{ $base }}" role="search">
        <label class="fp-search__field">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input name="q" type="search" value="{{ $query }}" placeholder="Search URL, method, status…" autocomplete="off" aria-label="Search requests">
        </label>
    </form>

    <div class="fp-top__actions">
        <button type="button" class="fp-btn fp-btn--icon fp-theme" id="fp-theme-toggle" title="Toggle theme" aria-label="Toggle theme">
            <svg class="fp-theme__moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M21 14.5A8.5 8.5 0 1 1 9.5 3 7 7 0 0 0 21 14.5z"/></svg>
            <svg class="fp-theme__sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        </button>
        <a class="fp-btn" href="/" title="Back to site">Site</a>
    </div>
</header>

@if($profile)
@php
    $fullUrl = $profile->getUrl();
    $profileTime = (int) $profile->getTime();
    $timeData = $profile->getCollectorData('time');
    $memData = $profile->getCollectorData('memory');
    $dbData = $profile->getCollectorData('db');
    $peak = (int) ($memData['peak'] ?? 0);
@endphp
<div class="fp-shell">
    <aside class="fp-side" aria-label="Profiler navigation">
        <a class="fp-back" href="{{ $base }}{{ $qs }}">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
            All requests
        </a>

        @if(!empty($collectors))
            <nav class="fp-nav" aria-label="Panels">
                <h2 class="fp-nav__title">Panels</h2>
                <ul class="fp-nav__list" id="menu-profiler">
                    @foreach($collectors as $c)
                        @php
                            $seg = $c->getToolbarSegment();
                            $isActive = $activeCollector && $c->getName() === $activeCollector->getName();
                            $cStatus = method_exists($c, 'getStatus') ? $c->getStatus() : 'normal';
                        @endphp
                        <li class="{{ $c->getName() }} {{ $isActive ? 'selected' : '' }} {{ $cStatus !== 'normal' ? 'fp-nav__item--' . $cStatus : '' }}">
                            <a href="{{ $base }}/{{ $tok }}?panel={{ $c->getName() }}{{ $query !== '' ? '&q=' . urlencode($query) : '' }}" @if($isActive) aria-current="page" @endif>
                                <span class="icon">{!! $c->getIcon() !!}</span>
                                <span class="label">
                                    <span class="name">{{ ucfirst($c->getName()) }}</span>
                                    @if($seg !== null && $seg !== '')
                                        <span class="count"><span>{{ $seg }}</span></span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <nav class="fp-history" aria-label="Recent requests">
            <h2 class="fp-nav__title">Recent</h2>
            <ul class="fp-history__list profiler-history">
                @forelse(array_slice($history, 0, 12) as $row)
                    @php
                        $rc = (int) ($row['status'] ?? 0);
                        $rowTok = (string) ($row['token'] ?? '');
                        $rowUrl = (string) ($row['url'] ?? '/');
                        $rowTime = (int) ($row['time'] ?? 0);
                    @endphp
                    <li class="{{ $tok === $rowTok ? 'selected' : '' }}">
                        <a href="{{ $base }}/{{ $rowTok }}{{ $qs }}" title="{{ $rowUrl }}">
                            <span class="fp-dot fp-dot--{{ $tone($rc) }}" aria-label="{{ $rc }}"></span>
                            <span class="fp-history__url"><em>{{ $row['method'] ?? 'GET' }}</em> {{ $fmt::shortUrl($rowUrl, 40) }}</span>
                            @if($rowTime > 0)
                                <time datetime="{{ $fmt::absoluteTime($rowTime) }}" title="{{ $fmt::absoluteTime($rowTime) }}">{{ $fmt::relativeTime($rowTime) }}</time>
                            @endif
                        </a>
                    </li>
                @empty
                    <li class="disabled"><span class="fp-history__empty">No requests yet.</span></li>
                @endforelse
            </ul>
        </nav>
    </aside>

    <main class="fp-main" id="content">
        <section class="fp-req" aria-label="Request summary">
            <div class="fp-req__line">
                <span class="fp-method">{{ $profile->getMethod() }}</span>
                <h1 class="fp-req__url" title="{{ $fullUrl }}">{{ $fmt::shortUrl($fullUrl, 120) }}</h1>
            </div>
            <ul class="fp-insights">
                <li class="fp-insight">
                    <span class="fp-insight__label">Status</span>
                    <span class="fp-insight__value"><span class="fp-dot fp-dot--{{ $statusClass }}"></span>{{ $code }} <small>{{ $statusText }}</small></span>
                </li>
                @if(isset($timeData['total']))
                    <li class="fp-insight">
                        <span class="fp-insight__label">Duration</span>
                        <span class="fp-insight__value">{{ number_format((float) $timeData['total'], 0) }} <small>ms</small></span>
                    </li>
                @endif
                @if($peak > 0)
                    <li class="fp-insight">
                        <span class="fp-insight__label">Peak memory</span>
                        <span class="fp-insight__value">{{ number_format($peak / 1048576, 1) }} <small>MB</small></span>
                    </li>
                @endif
                @if(isset($dbData['count']))
                    <li class="fp-insight">
                        <span class="fp-insight__label">Queries</span>
                        <span class="fp-insight__value">{{ (int) $dbData['count'] }} <small>· {{ number_format((float) ($dbData['time_ms'] ?? 0), 0) }} ms</small></span>
                    </li>
                @endif
                <li class="fp-insight">
                    <span class="fp-insight__label">Captured</span>
                    <span class="fp-insight__value">
                        <time datetime="{{ $fmt::absoluteTime($profileTime) }}" title="{{ $fmt::absoluteTime($profileTime) }}">{{ $fmt::relativeTime($profileTime) }}</time>
                        <small title="{{ $tok }}">{{ $profile->getIp() ?: '' }} · {{ $fmt::shortToken($tok) }}</small>
                    </span>
                </li>
            </ul>
        </section>

        <div id="collector-wrapper">
            <div id="collector-content">
                @if($activeCollector)
                    @include($activeCollector->getTemplate(), ['data' => $activeCollector->getData(), 'collector' => $activeCollector])
                @else
                    <div class="empty"><div class="empty-panel"><p>This profile has no collector data.</p></div></div>
                @endif
            </div>
        </div>
    </main>
</div>
@else
@php
    $buckets = ['2' => 0, '3' => 0, '4' => 0, '5' => 0];
    foreach ($history as $row) {
        $k = (string) intdiv((int) ($row['status'] ?? 0), 100);
        if (isset($buckets[$k])) {
            $buckets[$k]++;
        }
    }
@endphp
<main class="fp-list" id="content">
    <div class="fp-list__head">
        <div>
            <h1 class="fp-list__title">Requests</h1>
            <p class="fp-list__sub">
                @if($query !== '')
                    {{ count($history) }} matching “{{ $query }}” · <a href="{{ $base }}">clear</a>
                @else
                    Last {{ count($history) }} profiled requests
                @endif
            </p>
        </div>
        <div class="fp-pills" id="fp-list-filter" role="group" aria-label="Filter by status">
            <button type="button" class="fp-pill is-active" data-filter="all" aria-pressed="true">All <span>{{ count($history) }}</span></button>
            @foreach($buckets as $k => $n)
                <button type="button" class="fp-pill" data-filter="{{ $k }}" aria-pressed="false" @disabled($n === 0)>
                    <span class="fp-dot fp-dot--{{ $tone((int) $k * 100) }}"></span>{{ $k }}xx <span>{{ $n }}</span>
                </button>
            @endforeach
        </div>
    </div>

    @if(empty($history))
        <div class="empty"><div class="empty-panel">
            <p>{{ $query !== '' ? 'No requests match this search.' : 'No requests yet — browse the site with debug enabled.' }}</p>
        </div></div>
    @else
        <div class="fp-card fp-table-wrap">
            <table class="fp-table profiler-history">
                <thead>
                    <tr><th>Status</th><th>Method</th><th>URL</th><th>Token</th><th>IP</th><th class="num">When</th></tr>
                </thead>
                <tbody>
                @foreach($history as $row)
                    @php
                        $rc = (int) ($row['status'] ?? 0);
                        $rowTok = (string) ($row['token'] ?? '');
                        $rowUrl = (string) ($row['url'] ?? '/');
                        $rowTime = (int) ($row['time'] ?? 0);
                    @endphp
                    <tr data-status="{{ intdiv($rc, 100) }}">
                        <td><span class="fp-status"><span class="fp-dot fp-dot--{{ $tone($rc) }}"></span>{{ $rc }}</span></td>
                        <td><span class="fp-method fp-method--sm">{{ $row['method'] ?? 'GET' }}</span></td>
                        <td class="fp-table__url"><a href="{{ $base }}/{{ $rowTok }}{{ $qs }}" title="{{ $rowUrl }}">{{ $fmt::shortUrl($rowUrl, 90) }}</a></td>
                        <td><code title="{{ $rowTok }}">{{ $fmt::shortToken($rowTok) }}</code></td>
                        <td class="text-muted">{{ $row['ip'] ?? '' }}</td>
                        <td class="num text-muted">
                            @if($rowTime > 0)
                                <time datetime="{{ $fmt::absoluteTime($rowTime) }}" title="{{ $fmt::absoluteTime($rowTime) }}">{{ $fmt::relativeTime($rowTime) }}</time>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="no-results-message" hidden>No requests with this status.</div>
        </div>
    @endif
</main>
<script @nonce>
(function () {
    var box = document.getElementById('fp-list-filter');
    if (!box || box.dataset.wired) return;
    box.dataset.wired = '1';
    var rows = Array.prototype.slice.call(document.querySelectorAll('.fp-table tbody tr'));
    var empty = document.querySelector('.fp-table-wrap .no-results-message');
    box.addEventListener('click', function (e) {
        var b = e.target.closest('.fp-pill');
        if (!b || b.disabled) return;
        var f = b.getAttribute('data-filter'), shown = 0;
        box.querySelectorAll('.fp-pill').forEach(function (p) {
            var on = p === b;
            p.classList.toggle('is-active', on);
            p.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        rows.forEach(function (r) {
            var hit = f === 'all' || r.getAttribute('data-status') === f;
            r.hidden = !hit;
            if (hit) shown++;
        });
        if (empty) empty.hidden = shown !== 0;
    });
})();
</script>
@endif

<script @nonce>
(function () {
    // narrow layout: the panel nav is a horizontal strip — bring the active panel into view
    var sel = document.querySelector('#menu-profiler li.selected');
    var list = sel && sel.parentElement;
    if (list && list.scrollWidth > list.clientWidth) list.scrollLeft = sel.offsetLeft - (list.clientWidth - sel.offsetWidth) / 2;
})();
</script>
<script @nonce>
(function () {
    var btn = document.getElementById('fp-theme-toggle');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
        var next = cur === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('flute-profiler-theme', next); } catch (e) {}
    });
})();
</script>
</body>
</html>
