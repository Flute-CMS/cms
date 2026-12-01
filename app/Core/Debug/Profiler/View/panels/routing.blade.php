@php
    /** @var array<string,mixed> $data */
    $available = (bool) ($data['available'] ?? false);
    $matched = $data['matched'] ?? [];
    $routes = $data['routes'] ?? [];
    $count = (int) ($data['count'] ?? 0);
    $matchedName = $matched['name'] ?? '';
    $matchedMethods = implode(', ', (array) ($matched['methods'] ?? []));
@endphp
<h2>Routing</h2>

@if(!$available)
    <div class="empty"><div class="empty-panel"><p>The router was unavailable for this request — no routing data could be collected.</p></div></div>
@else
    <div class="metrics">
        <div class="metric-group">
            <div class="metric">
                <span class="value value--text">{{ $matchedName ?: '—' }}</span>
                <span class="label">Matched route</span>
            </div>
            <div class="metric">
                <span class="value value--text">{{ $matchedMethods ?: 'ANY' }}</span>
                <span class="label">Methods</span>
            </div>
            <div class="metric">
                <span class="value">{{ $count }}</span>
                <span class="label">Registered routes</span>
            </div>
        </div>
    </div>

    @include('profiler::panels._table', ['title' => 'Matched route', 'empty' => 'No route matched this request', 'rows' => array_filter([
        'Route name' => $matchedName,
        'Controller' => \Flute\Core\Debug\DebugFormat::shortClass((string) ($matched['controller'] ?? '')),
        'Path' => $matched['path'] ?? '',
        'Methods' => $matchedMethods,
    ])])

    @include('profiler::panels._table', ['title' => 'Route parameters', 'empty' => 'No bound parameters', 'rows' => $matched['params'] ?? []])

    <h3>Registered routes <small class="text-muted">({{ $count }})</small></h3>
    @if(empty($routes))
        <div class="empty"><p>No routes registered.</p></div>
    @else
        <div class="table-with-search-field" id="routing-all-routes">
            <label class="table-search-field-label" for="routing-search">Search</label>
            <input class="table-search-field-input" id="routing-search" type="search" placeholder="Filter routes…" autocomplete="off">
            <table>
                <thead>
                    <tr>
                        <th style="width:110px;">Method</th>
                        <th style="width:26%;">Name</th>
                        <th>Path</th>
                        <th>Controller</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($routes as $r)
                    @php $isMatched = ($r['name'] ?? '') !== '' && ($r['name'] ?? '') === $matchedName; @endphp
                    <tr @class(['selected' => $isMatched])>
                        <td><span class="font-normal">{{ $r['methods'] ?? 'ANY' }}</span></td>
                        <td>{{ $r['name'] ?: '—' }}</td>
                        <td>{{ $r['path'] ?? '' }}</td>
                        <td><small class="text-muted" title="{{ $r['controller'] ?: '' }}">{{ $r['controller'] ? \Flute\Core\Debug\DebugFormat::shortClass((string) $r['controller']) : '—' }}</small></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="no-results-message" hidden>No routes match your search.</div>
        </div>
        <script @nonce>
            (function () {
                var box = document.getElementById('routing-all-routes');
                if (!box || box.dataset.wired) { return; }
                box.dataset.wired = '1';
                var input = box.querySelector('.table-search-field-input');
                var rows = Array.prototype.slice.call(box.querySelectorAll('tbody tr'));
                var empty = box.querySelector('.no-results-message');
                input.addEventListener('input', function () {
                    var q = input.value.trim().toLowerCase();
                    var shown = 0;
                    rows.forEach(function (row) {
                        var hit = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
                        row.hidden = !hit;
                        if (hit) { shown++; }
                    });
                    if (empty) { empty.hidden = shown !== 0; }
                });
            })();
        </script>
    @endif
@endif
