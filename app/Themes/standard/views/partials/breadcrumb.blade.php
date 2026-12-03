{{-- Side layout: the header's crumbs follow the page; rendered through the block so a forked template survives navigation. --}}
@if (frame('header.layout') === 'side' && request()->htmx()->omitsLayoutShell())
    {!! section_zone_oob('shell.header', 'shell.crumbs') !!}
@endif

@if (breadcrumb()->all())
    <div class="container">
        <x-breadcrumbs class="breadcrumb" :items="breadcrumb()->all()" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" />
    </div>
@endif
