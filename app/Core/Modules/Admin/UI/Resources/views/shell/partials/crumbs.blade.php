@php
    /** @var list<array{label: string, href: ?string}> $crumbs */
    $crumbLast = array_key_last($crumbs);
    $crumbParent = null;
    foreach ($crumbs as $crumb) {
        $crumbParent = $crumb['href'] ?? $crumbParent;
    }
    $crumbHx = static fn (string $href): string => 'href="' . e($href) . '" hx-get="' . e($href) . '" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true"';
@endphp
@if ($crumbParent !== null)
    <a class="flute-shell__crumb-back" {!! $crumbHx($crumbParent) !!} aria-label="{{ __('admin.shell.top.back') }}">
        <x-icon path="sl.linear.alt-arrow-left" />
    </a>
@endif
<ol class="flute-shell__crumbs">
    @foreach ($crumbs as $i => $crumb)
        @php
            $crumbTip = mb_strlen($crumb['label']) > \Flute\Admin\UI\Shell\ShellCrumbs::TOOLTIP_FROM ? $crumb['label'] : null;
        @endphp
        <li class="flute-shell__crumb" @if ($i === $crumbLast) data-crumb-here @endif>
            @if ($crumb['href'] !== null)
                <a class="flute-shell__crumb-link" {!! $crumbHx($crumb['href']) !!} @if ($crumbTip) data-tooltip="{{ $crumbTip }}" @endif>{{ $crumb['label'] }}</a>
            @else
                <span class="flute-shell__crumb-current" data-shell-crumb aria-current="page" @if ($crumbTip) data-tooltip="{{ $crumbTip }}" @endif>{{ $crumb['label'] }}</span>
            @endif
        </li>
    @endforeach
</ol>
