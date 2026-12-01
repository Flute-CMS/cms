@props(['title' => '', 'lead' => ''])
<header {{ $attributes->merge(['class' => 'page-head']) }}>
    <div class="page-head__main">
        <div class="page-head__titles">
            @isset($before)
                <div class="page-head__before">{{ $before }}</div>
            @endisset
            <h1 class="page-head__title">{{ $title }}@if ((string) $lead !== '') <span class="page-head__lead">{{ $lead }}</span>@endif</h1>
            @if (trim((string) $slot) !== '')
                <div class="page-head__text">{{ $slot }}</div>
            @endif
        </div>
        @isset($actions)
            <div class="page-head__actions">{{ $actions }}</div>
        @endisset
    </div>
    @isset($stats)
        {{ $stats }}
    @endisset
</header>
