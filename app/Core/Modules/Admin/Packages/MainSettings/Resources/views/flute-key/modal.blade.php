@php
    /** @var bool $disconnect @var bool $replacing @var string $form */
    $title = __('admin-main-settings.flute_key.' . ($disconnect ? 'disconnect_title' : ($replacing ? 'replace_title' : 'hero_title')));
@endphp
<div class="flute-key {{ $disconnect ? '' : 'flute-key--hero' }}" id="flute-key-body">
    <span data-surface-title>{{ $title }}</span>

    @if($disconnect)
        <p class="flute-key__lead">{{ __('admin-main-settings.flute_key.disconnect_lead') }}</p>
    @else
        @include('admin-main-settings::flute-key.hero', ['title' => $title])
    @endif

    {!! $form !!}

    @if($disconnect)
        <p class="flute-key__checking" role="status">{{ __('admin-main-settings.flute_key.disconnecting') }}</p>
    @endif
</div>
