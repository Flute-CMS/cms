@php
    $items = is_array($settings['items'] ?? null) ? $settings['items'] : [];
@endphp
<div class="fs-faq__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'faq'])
    @if ($items !== [])
        <div class="fs-faq__body" data-fs-filtered>
        @if (\Flute\Core\Modules\Sections\Sections\Catalog\FaqSection::searchable($settings))
            <label class="fs-faq__search">
                <x-icon path="sl.linear.magnifer" aria-hidden="true" />
                <input type="search" data-fs-filter placeholder="{{ __('sections.catalog.faq.search_placeholder') }}"
                    aria-label="{{ __('sections.catalog.faq.search_placeholder') }}" autocomplete="off">
            </label>
        @endif
        <div class="fs-faq__list" data-fs-slot="items">
            @foreach ($items as $i => $item)
                <details class="fs-faq__item" itemscope itemtype="https://schema.org/Question" data-fs-row @if($i === 0 && !empty($settings['open_first'])) open @endif>
                    <summary class="fs-faq__question">
                        <span itemprop="name">{{ $item['question'] ?? '' }}</span>
                        <x-icon path="sl.linear.add-circle" class="fs-faq__mark" aria-hidden="true" />
                    </summary>
                    <div class="fs-faq__answer" itemprop="acceptedAnswer" itemscope itemtype="https://schema.org/Answer"><span itemprop="text">{{ $item['answer'] ?? '' }}</span></div>
                </details>
            @endforeach
        </div>
        <p class="fs-faq__none" data-fs-none hidden>{{ __('sections.catalog.faq.none') }}</p>
        </div>
    @endif
</div>
