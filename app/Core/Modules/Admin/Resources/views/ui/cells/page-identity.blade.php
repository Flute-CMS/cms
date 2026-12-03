@php($row = $row ?? [])
@php($title = (string) ($row['title'] ?? ''))
@php($route = (string) ($row['route'] ?? ''))
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ $title !== '' ? $title : '—' }}</span>
    @if($route !== '')
        <span class="flute-titledesc__desc"><code class="flute-cell-code">{{ $route }}</code></span>
    @endif
</div>
