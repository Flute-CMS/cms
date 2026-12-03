@php
    /** @var \Flute\Core\Modules\Profile\Contracts\UserSettingsSection $section */
    $surface = \Flute\Core\Modules\Profile\Wire\UserSettingsSurface::ID;
    $body = $section instanceof \Flute\Core\Modules\Profile\Contracts\UserSettingsBody ? $section->body($user) : '';
@endphp
@if ($fields === [] && trim($body) === '')
    {{-- Nothing to show this account: the section is absent, not an empty title. --}}
@elseif ($fields === [])
    <section class="fields-stack" data-settings-section="{{ $section->id() }}">
        <x-typography variant="h4" as="h3">{{ __($section->title()) }}</x-typography>
        {!! $body !!}
    </section>
@else
    <form class="fields-stack" method="post" yoyo:ignore data-settings-section="{{ $section->id() }}"
        action="{{ url(route('wire.action')) }}?_surface={{ rawurlencode($surface) }}&_action=save"
        data-wire-surface="{{ $surface }}" data-wire-action="save">
        <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
        <input type="hidden" name="section" value="{{ $section->id() }}">
        <x-typography variant="h4" as="h3">{{ __($section->title()) }}</x-typography>
        {!! $body !!}
        @include('ui::partials.fields', ['fields' => $fields, 'idPrefix' => 'settings-' . preg_replace('/[^a-z0-9]+/i', '-', $section->id()) . '-'])
        <div class="fields-stack__actions">
            <x-button type="primary" :submit="true">{{ __('def.save') }}</x-button>
        </div>
    </form>
@endif
