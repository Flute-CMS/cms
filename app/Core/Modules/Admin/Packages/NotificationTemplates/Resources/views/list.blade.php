@if ($groups === [])
    <div class="flute-ui-empty-state"><p>{{ __('admin-emails.list.empty') }}</p></div>
@endif
@foreach (['system', 'notifications'] as $group)
    @continue(empty($groups[$group]))
    <section class="email-list">
        <header class="email-list__head">
            <h2 class="email-list__title">{{ __('admin-emails.list.' . $group) }}</h2>
            <p class="email-list__hint">{{ __('admin-emails.list.' . $group . '_hint') }}</p>
        </header>
        <ul class="email-list__items">
            @foreach ($groups[$group] as $item)
                <li>
                    <a class="email-list__item" href="{{ $item['href'] }}">
                        <span class="email-list__name">{{ $item['label'] }}</span>
                        <span class="email-list__locales">
                            @foreach ($item['locales'] as $locale)
                                <span
                                    class="email-list__locale @if ($locale['custom']) is-custom @endif"
                                    title="{{ __($locale['custom'] ? 'admin-emails.list.custom' : 'admin-emails.list.standard') }}"
                                >{{ strtoupper($locale['code']) }}@if ($locale['custom']) · {{ __('admin-emails.editor.custom_badge') }}@endif</span>
                            @endforeach
                        </span>
                        <x-icon path="sl.linear.alt-arrow-right" class="email-list__chevron" />
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
