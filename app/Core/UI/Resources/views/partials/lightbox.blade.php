<script @nonce>
    window.FluteLightboxL10n = {!! json_encode([
        'title' => __('def.lightbox.title'),
        'close' => __('def.lightbox.close'),
        'prev' => __('def.lightbox.prev'),
        'next' => __('def.lightbox.next'),
        'counter' => __('def.lightbox.counter'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!};
</script>
<script type="module" fetchpriority="low" src="@at('Core/UI/Resources/assets/kit/lightbox.js', true)" @nonce></script>
