@php($_painted = \Flute\Core\Modules\Studio\Shell\Blocks\ShellCopyright::painted($settings))
@if ($_painted !== null)
    {!! $_painted !!}
@else
    <x-footer.copyright />
    @include('flute::components.footer.legal')
@endif
