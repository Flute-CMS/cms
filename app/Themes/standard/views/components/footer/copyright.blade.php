<div class="footer__down">
    <p class="footer__down-copy">
        <span itemprop="copyrightYear">© {{ date('Y') }}</span>
        <span itemprop="copyrightHolder" itemscope itemtype="https://schema.org/Organization">
            <span itemprop="name">{{ trim(transConfig('app.copyright')) ?: transConfig('app.name') }}</span>
        </span>
    </p>
@if (config('app.flute_copyright'))
        <span class="footer__dot" aria-hidden="true">·</span>
        <a class="footer__powered" href="https://flute-cms.com/" target="_blank" rel="noopener nofollow">
            <img class="footer__powered-mark" src="{{ asset('assets/img/flute_logo.svg') }}" alt="" width="12" height="14" loading="lazy" decoding="async">
            <span>Flute CMS</span>
        </a>
@endif
</div>

@if (config('app.flute_copyright'))
    @push('scripts')
        <script @nonce>
            console.log(
                "\n%c Flute CMS %c\n\n%cThis site runs on Flute CMS.\n%cMore:%c https://flute-cms.com/\n",
                "background: #A5FF75; color: #0F0F0F; font-size: 14px; font-weight: bold; padding: 4px; border-radius: 4px;",
                "background: transparent;",
                "color: #555; font-size: 13px; font-family: sans-serif; font-weight: bold;",
                "color: #A5FF75; font-weight: bold; font-size: 12px;",
                "color: #0a73b8; font-size: 12px; font-family: monospace;"
            );
        </script>
    @endpush
@endif
