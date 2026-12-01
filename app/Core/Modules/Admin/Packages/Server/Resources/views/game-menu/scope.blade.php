@php
    /** @var list<\Flute\Admin\UI\Form\Fields\Select> $fields */
@endphp
{{-- Scope = a plain GET form of kit selects; picking a value reloads the page for that scope. --}}
<form method="get" action="{{ url('/admin/servers/menu') }}" class="flute-game-menu-scope" data-submit-on-change>
    @foreach ($fields as $field)
        @include('admin::ui.schema.field-select', ['component' => $field])
    @endforeach
    <noscript><button type="submit" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small">OK</button></noscript>
</form>
