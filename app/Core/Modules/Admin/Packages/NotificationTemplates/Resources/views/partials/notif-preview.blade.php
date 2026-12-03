@php
    /**
     * One notification as the bell shows it; {variables} stay visible as tokens.
     *
     * @var string $title @var string $content @var string $icon
     * @var list<array{label: string, style?: string}> $buttons
     */
    $tokens = static fn(string $text): string => preg_replace(
        '/\{([a-z0-9_.]+)\}/i',
        '<span class="notif-preview__var">{$1}</span>',
        e($text),
    ) ?? e($text);
    $buttons = $buttons ?? [];
@endphp
<div class="notif-preview" data-notif-preview>
    <span class="notif-preview__icon"><x-icon :path="$icon !== '' ? $icon : 'sl.linear.bell'" /></span>
    <div class="notif-preview__body">
        <div class="notif-preview__head">
            <strong class="notif-preview__title" data-notif-preview-title>{!! $tokens($title) !!}</strong>
            <span class="notif-preview__time">{{ __('admin-notifications.preview.just_now') }}</span>
        </div>
        <p class="notif-preview__text" data-notif-preview-content>{!! $tokens($content) !!}</p>
        <div class="notif-preview__buttons" data-notif-preview-buttons @if($buttons === []) hidden @endif>
            @foreach($buttons as $button)
                <span class="notif-preview__button notif-preview__button--{{ $button['style'] ?? 'primary' }}">{{ $button['label'] }}</span>
            @endforeach
        </div>
    </div>
</div>
