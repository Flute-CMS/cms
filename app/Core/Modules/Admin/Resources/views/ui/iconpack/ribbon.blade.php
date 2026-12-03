@php
    /**
     * Icons are <img> with fixed boxes and lazy loading; an SVG is never inlined.
     *
     * @var array{pack: string, name: string, count: string, items: list<array{key: string, title?: ?string, url?: string, note?: ?string, color?: ?string, label?: ?string}>, builtin: bool, filesOnly: bool, meta: list<string>, used: int} $pack
     * @var array{id: string, name: string, lang: string, deleteUrl: string} $block
     * @var bool $canManage
     */
    $lang = $block['lang'];
    $facts = array_merge(
        [$pack['count']],
        $pack['builtin'] ? [__($lang . '.builtin')] : [],
        $pack['meta'],
    );
@endphp
<div class="flute-iconpack">
    <div class="flute-iconpack__head">
        <p class="flute-iconpack__facts">{{ implode(' · ', $facts) }}</p>
        @if($canManage && !$pack['builtin'])
            @if($pack['used'] > 0)
                <p class="flute-iconpack__used">{{ trans_choice($lang . '.in_use', $pack['used']) }}</p>
            @else
                <button
                    type="button"
                    class="flute-ui-button flute-ui-button--ghost flute-ui-button--small"
                    data-iconpack-delete="{{ $pack['pack'] }}"
                    data-url="{{ $block['deleteUrl'] }}"
                    data-iconpack-reload="{{ $block['id'] }}"
                    data-iconpack-field="{{ $block['name'] }}"
                    data-confirm="{{ __($lang . '.delete_confirm', ['name' => $pack['name']]) }}"
                    data-confirm-ok="{{ __($lang . '.delete') }}"
                >{{ __($lang . '.delete') }}</button>
            @endif
        @endif
    </div>
    @if($pack['items'] === [])
        <p class="flute-iconpack__empty">{{ __($lang . '.broken') }}</p>
    @else
        <ul class="flute-iconpack__grid" tabindex="0" aria-label="{{ $pack['name'] }}">
            @foreach($pack['items'] as $item)
                @php $title = $item['title'] ?? null ?: $item['key']; @endphp
                <li class="flute-iconpack__item" title="{{ $title }}">
                    @if(($item['url'] ?? '') !== '')
                        <img class="flute-iconpack__img" src="{{ $item['url'] }}" width="56" height="32" alt="" loading="lazy" decoding="async">
                    @else
                        <span class="flute-iconpack__num" @if(!empty($item['color'])) style="--tier: {{ $item['color'] }}" @endif>{{ $item['label'] ?? $item['key'] }}</span>
                    @endif
                    <span class="flute-iconpack__title">{{ $title }}</span>
                    @if(!empty($item['note']))
                        <span class="flute-iconpack__note">{{ $item['note'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($pack['filesOnly'])
            <p class="flute-iconpack__hint">{{ __($lang . '.files_only') }}</p>
        @endif
    @endif
</div>
