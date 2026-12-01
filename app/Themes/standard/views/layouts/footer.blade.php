@php
    $_shell = section_zone_regions('shell.footer');
    $_footerBlocks = section_zone('footer.blocks');
@endphp
<footer id="footer" itemscope itemtype="https://schema.org/WPFooter">
    <div class="container">
        <div class="footer">
            <div class="footer__content">
                <div class="footer__col footer__brand">{!! $_shell['start'] !!}</div>
                <div class="footer__nav-cols">{!! $_shell['center'] !!}</div>
            </div>
        </div>

        @if ($_footerBlocks !== '')
            <div class="footer__blocks">{!! $_footerBlocks !!}</div>
        @endif
        <div class="footer__bottom">
            {!! $_shell['end'] !!}
            <ul class="footer__controls" aria-label="{{ __('def.settings') }}">{!! $_shell['controls'] !!}</ul>
        </div>
    </div>
</footer>
