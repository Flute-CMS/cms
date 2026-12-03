@php
    /** @var string $driver @var string $label @var ?string $console @var bool $steam */
    // Steps are numbered keys (guide.<driver>.1..n); drivers without their own use the generic list.
    $base = 'admin-social.setup.guide.' . strtolower($driver);
    if (__($base . '.1') === $base . '.1') {
        $base = 'admin-social.setup.guide.' . ($steam ? 'steam' : 'oauth');
    }
    $steps = [];
    for ($i = 1; $i <= 6 && __($base . '.' . $i) !== $base . '.' . $i; $i++) {
        $steps[] = __($base . '.' . $i, [':name' => $label]);
    }
@endphp
<div class="flute-provider-guide">
    <ol class="flute-provider-guide__steps">
        @foreach($steps as $step)
            <li>{{ $step }}</li>
        @endforeach
    </ol>
    @if($console)
        <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $console }}" target="_blank" rel="noopener noreferrer">
            <x-icon path="sl.linear.square-arrow-right-up" />
            <span class="flute-ui-button__label">{{ __('admin-social.setup.open_console', [':name' => $label]) }}</span>
        </a>
    @endif
</div>
