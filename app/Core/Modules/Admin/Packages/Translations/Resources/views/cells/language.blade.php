<span class="flute-language">
    @include('admin::ui.schema.partials.flag', ['locale' => $row['id']])
    <span>{{ $row['name'] }}</span>
    <span class="flute-language__code">{{ $row['id'] }}</span>
    @if($row['default'])<span class="flute-badge">{{ __('admin-translations.languages.default') }}</span>@endif
</span>
