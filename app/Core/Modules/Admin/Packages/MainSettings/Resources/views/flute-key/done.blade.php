@php
    /** @var string $domain */
    $title = __('admin-main-settings.flute_key.done_title');
    $key = (string) config('app.flute_key', '');
    // Only the tail, and only for a key long enough that the tail gives nothing away.
    $meta = mb_strlen($key) >= 12
        ? $domain . ' · ' . __('admin-main-settings.flute_key.done_key', ['key' => '••••' . mb_substr($key, -4)])
        : $domain;
@endphp
<div class="flute-key flute-key--hero flute-key--done" id="flute-key-body">
    <span data-surface-title>{{ $title }}</span>

    @include('admin-main-settings::flute-key.hero', ['title' => $title, 'done' => true, 'meta' => $meta])

    <p class="flute-key__lead">{{ __('admin-main-settings.flute_key.done_lead') }}</p>

    <div class="flute-key__done-actions">
        <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-close>
            <span class="flute-ui-button__label">{{ __('admin-main-settings.flute_key.done') }}</span>
        </button>
        <a class="flute-ui-button flute-ui-button--primary" href="{{ url('/admin/marketplace') }}" data-flute-key-done>
            <span class="flute-ui-button__label">{{ __('admin-main-settings.flute_key.open_marketplace') }}</span>
        </a>
    </div>
</div>
