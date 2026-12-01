<div {{ $attributes->merge(['class' => 'page-bar']) }}>
    <div class="page-bar__start">{{ $slot }}</div>
    @isset($end)
        <div class="page-bar__end">{{ $end }}</div>
    @endisset
</div>
