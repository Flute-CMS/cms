@php
    /**
     * One notification as the bell shows it; {variables} stay visible as tokens, named by their label when one is known.
     *
     * @var string $title @var string $content @var string $icon
     * @var list<array{label: string, style?: string}> $buttons
     * @var array<string, string> $labels variable name => what it stands for
     */
    $labels = $labels ?? [];
    $tokens = static fn(string $text): string => preg_replace_callback(
        '/\{([a-z0-9_.]+)\}/i',
        static fn(array $m): string => '<span class="notif-preview__var">' . e(($labels[$m[1]] ?? '') !== '' ? $labels[$m[1]] : $m[0]) . '</span>',
        e($text),
    ) ?? e($text);
    $buttons = $buttons ?? [];
@endphp
<div class="notif-preview" data-notif-preview data-notif-labels="{{ json_encode((object) $labels) }}">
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
