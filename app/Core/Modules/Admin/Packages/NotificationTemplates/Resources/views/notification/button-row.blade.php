@php
    /** @var int|string $i @var array<string, string> $button @var list<string> $styles @var list<string> $actions */
    $name = static fn(string $field): string => 'buttons[' . $i . '][' . $field . ']';
    $action = in_array($button['action'] ?? 'navigate', $actions, true) ? $button['action'] : 'navigate';
@endphp
<div class="notif-buttons__row" data-notif-button-row data-action="{{ $action }}">
    <label class="flute-field notif-buttons__cell notif-buttons__cell--label">
        <span>{{ __('admin-notifications.buttons.label') }}</span>
        <input class="flute-field__control" type="text" name="{{ $name('label') }}" value="{{ $button['label'] ?? '' }}"
            placeholder="{{ __('admin-notifications.buttons.label_placeholder') }}" data-notif-button-label>
    </label>
    <label class="flute-field notif-buttons__cell">
        <span>{{ __('admin-notifications.buttons.style') }}</span>
        <select class="flute-field__control" data-select name="{{ $name('style') }}" data-notif-button-style>
            @foreach($styles as $style)
                <option value="{{ $style }}" @selected(($button['style'] ?? 'primary') === $style)>{{ __('admin-notifications.buttons.styles.' . $style) }}</option>
            @endforeach
        </select>
    </label>
    <label class="flute-field notif-buttons__cell">
        <span>{{ __('admin-notifications.buttons.action') }}</span>
        <select class="flute-field__control" data-select name="{{ $name('action') }}" data-notif-button-action>
            @foreach($actions as $option)
                <option value="{{ $option }}" @selected($action === $option)>{{ __('admin-notifications.buttons.actions.' . $option) }}</option>
            @endforeach
        </select>
    </label>
    <div class="notif-buttons__cell notif-buttons__cell--url" data-notif-button-url>
        @include('admin::ui.schema.field-picker', [
            'component' => \Flute\Admin\UI\Form\Fields\Picker::make($name('url'), __('admin-notifications.buttons.url'))
                ->source('site-pages')
                ->single()
                ->allowCustom()
                ->value((string) ($button['url'] ?? '')),
        ])
    </div>
    <label class="notif-buttons__newtab" data-notif-button-newtab>
        <input type="checkbox" name="{{ $name('target') }}" value="_blank" @checked(($button['target'] ?? '') === '_blank')>
        <span>{{ __('admin-notifications.buttons.new_tab') }}</span>
    </label>
    @if(($button['method'] ?? '') !== '')
        <input type="hidden" name="{{ $name('method') }}" value="{{ $button['method'] }}">
    @endif
    <button type="button" class="notif-buttons__remove" data-notif-buttons-remove aria-label="{{ __('admin-notifications.buttons.remove') }}" title="{{ __('admin-notifications.buttons.remove') }}">
        <x-icon path="sl.linear.trash-bin-minimalistic" />
    </button>
</div>
