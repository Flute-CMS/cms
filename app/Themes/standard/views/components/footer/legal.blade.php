@php($_legalDocs = app(\Flute\Core\Legal\LegalDocuments::class))
<nav class="footer__legal" aria-label="{{ __('legal.nav_label') }}" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
    @foreach (['terms', 'privacy', 'offer', 'rules'] as $_legalDoc)
        @continue($_legalDoc === 'offer' && !config('lk.oferta_view'))
        <a href="{{ $_legalDocs->url($_legalDoc) }}">{{ __('legal.titles.' . $_legalDoc) }}</a>
    @endforeach
</nav>

{{-- The rich-text editor saves an emptied field as "<p></p>". --}}
@if(trim(strip_tags(transConfig('app.footer_additional'), '<img>')) !== '')
    <div class="footer__additional">
        {!! markdown()->parse(transConfig('app.footer_additional')) !!}
    </div>
@endif
