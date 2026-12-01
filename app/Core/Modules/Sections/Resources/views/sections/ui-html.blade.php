{{-- Raw by design: only admin.boss writes this code (HtmlSection::guard on every write path); its scripts run under the page's nonce. --}}
{!! \Flute\Core\Http\CspNonce::sign((string) ($settings['code'] ?? '')) !!}
{{-- The same hooks an authored component has (forms, tabs, panels) work here too. --}}
@if (str_contains((string) ($settings['code'] ?? ''), 'data-lx-'))
    {!! \Flute\Core\Modules\Studio\Components\ComponentBehaviours::assets() !!}
@endif
