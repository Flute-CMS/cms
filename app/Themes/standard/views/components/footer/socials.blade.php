@if (!empty(footer()->socials()->all()))
    <nav class="footer__socials" aria-label="@t('def.socials')" itemscope itemtype="https://schema.org/Organization">
        @foreach (footer()->socials()->all() as $social)
            @php($_socialName = transValue($social->name))
            <a class="footer__social" href="{{ \Flute\Core\Support\UrlSupport::external((string) $social->url) ?? url((string) $social->url) }}" target="_blank" rel="noopener" itemprop="sameAs"
                aria-label="{{ $_socialName }}" title="{{ $_socialName }}">
                <x-icon path="{{ $social->icon }}" aria-hidden="true" />
            </a>
        @endforeach
    </nav>
@endif
