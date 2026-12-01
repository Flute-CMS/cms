<div {{ $attributes->merge(['class' => 'page-note']) }}>
    {{ $slot }}
    @isset($action)
        <div class="page-note__action">{{ $action }}</div>
    @endisset
</div>
