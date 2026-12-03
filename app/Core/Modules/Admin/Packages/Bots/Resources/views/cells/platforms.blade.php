@php
    $own = $row['own'];
    $current = count($row['platforms']) > 1 ? 'both' : $row['platforms'][0];
    $options = ['telegram' => 'Telegram', 'discord' => 'Discord', 'both' => __('admin-bots.platforms.both')];
@endphp
@if(count($own) < 2)
    <span data-tooltip="{{ __('admin-bots.platforms.only') }}">{{ $options[$own[0]] }}</span>
@else
    <div class="button-group button-group--tiny" role="radiogroup" aria-label="{{ __('admin-bots.columns.platforms') }}">
        @foreach($options as $value => $label)
            <label
                class="button-group__option"
                @unless($value === $current || $row['locked'])
                    data-flute-action="setBotPlatforms"
                    data-row-id="{{ $row['id'] }}"
                    data-action-params='@json(['platforms' => $value])'
                @endunless
            >
                <input
                    type="radio"
                    class="button-group__input"
                    name="bot-platforms-{{ $row['id'] }}"
                    value="{{ $value }}"
                    @checked($value === $current)
                    @disabled($row['locked'] && $value !== $current)
                >
                <span class="button-group__content"><span class="button-group__option-label">{{ $label }}</span></span>
            </label>
        @endforeach
    </div>
@endif
