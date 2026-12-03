@php
    $locales = \Flute\Core\Localization\LocaleText::locales();
    $default = $locales[0];
    $current = \Flute\Core\Localization\LocaleText::currentLocale();
    $start = in_array($current, $locales, true) ? $current : $default;
    $canAi = ai()->assistant();
    $aiOffer = $canAi ? ai()->offer() : null;
    $aiReady = $canAi && $aiOffer === null;
@endphp
{{-- admin-i18n.js moves this control into the nearest header. --}}
<div class="flute-i18n-bar" data-i18n-bar data-default="{{ $default }}" data-start="{{ $start }}" data-locales="{{ implode(',', $locales) }}" @isset($i18nForm) data-i18n-form="{{ $i18nForm }}" @endisset
    data-i18n-endpoint="{{ url('/admin/ai/translate') }}"
    data-i18n-text="{{ json_encode([
        'done' => __('admin.i18n.ai_done'),
        'none' => __('admin.i18n.ai_none'),
        'rejected' => __('admin.i18n.ai_rejected'),
        'failed' => __('admin.i18n.ai_failed'),
        'working' => __('admin.i18n.ai_working'),
    ], JSON_UNESCAPED_UNICODE) }}">
    <details class="flute-more flute-i18n-bar__more">
        <summary class="flute-i18n-bar__trigger" aria-label="{{ __('admin.i18n.language') }}" data-tooltip="{{ __('admin.i18n.language') }}">
            <span class="flute-i18n-bar__flag" data-i18n-current-flag>@include('admin::ui.schema.partials.flag', ['locale' => $default])</span><span data-i18n-current>{{ strtoupper($default) }}</span><span class="flute-i18n-bar__dot" data-i18n-dot hidden></span>
            <x-icon path="sl.linear.alt-arrow-down" />
        </summary>
        <div class="flute-more__menu flute-i18n-bar__menu" role="menu" popover="manual">
            @foreach($locales as $locale)
                <button type="button" role="menuitemradio" data-i18n-locale="{{ $locale }}" data-i18n-name="{{ __('langs.' . $locale) }}" aria-checked="{{ $locale === $default ? 'true' : 'false' }}">
                    @include('admin::ui.schema.partials.flag', ['locale' => $locale])<span class="flute-i18n-bar__name">{{ __('langs.' . $locale) }}</span><span class="flute-i18n-bar__dot" data-i18n-dot hidden></span>
                </button>
            @endforeach
            @if($canAi)
                <hr>
                <div class="flute-i18n-bar__ai">
                    <button type="button" role="menuitem" aria-haspopup="menu" aria-expanded="false" data-i18n-ai-open @disabled(!$aiReady)>
                        <x-icon path="flute.ai" /><span class="flute-i18n-bar__name">{{ __('admin.i18n.ai') }}</span><x-icon path="sl.linear.alt-arrow-right" class="flute-i18n-bar__chevron" />
                    </button>
                    <div class="flute-i18n-bar__sub" role="menu" aria-label="{{ __('admin.i18n.ai') }}" data-i18n-ai-menu hidden>
                        <button type="button" role="menuitem" class="flute-i18n-bar__back" data-i18n-ai-back>
                            <x-icon path="sl.linear.alt-arrow-left" />{{ __('admin.i18n.ai') }}
                        </button>
                        <button type="button" role="menuitem" data-i18n-ai="fill">
                            <x-icon path="flute.ai" />{{ __('admin.i18n.ai_fill') }}
                        </button>
                        @if(count($locales) > 1)
                            <hr>
                            <span class="flute-menu__label" data-i18n-ai-heading data-label="{{ __('admin.i18n.ai_from') }}"></span>
                            {{-- "Translate <current> from <source>": any language can be the source, the default one included. --}}
                            @foreach($locales as $source)
                                <button type="button" role="menuitem" data-i18n-ai="redo" data-i18n-source="{{ $source }}" hidden data-confirm-text="{{ __('admin.i18n.ai_redo_confirm') }}">
                                    @include('admin::ui.schema.partials.flag', ['locale' => $source]){{ __('langs.' . $source) }}
                                </button>
                            @endforeach
                        @endif
                    </div>
                </div>
                @unless($aiReady)
                    <p class="flute-i18n-bar__reason">{{ $aiOffer->text() }}</p>
                    @include('admin::ui.schema.partials.ai-offer-link', ['offer' => $aiOffer, 'linkRole' => 'menuitem'])
                @endunless
            @endif
            <hr>
            <a role="menuitem" href="{{ url('/admin/translations') }}">{{ __('admin.i18n.open_all') }}</a>
        </div>
    </details>
</div>
