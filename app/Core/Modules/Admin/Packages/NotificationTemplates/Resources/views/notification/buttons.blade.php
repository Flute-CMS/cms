@php
    /** @var list<array<string, string>> $buttons */
    $styles = ['primary', 'secondary', 'outline', 'danger'];
    $actions = ['navigate', 'dismiss', 'api'];
@endphp
{{-- The <template> row is outside the form data until it is cloned. --}}
<div class="notif-buttons" data-notif-buttons>
    <p class="notif-buttons__empty" data-notif-buttons-empty @if($buttons !== []) hidden @endif>
        {{ __('admin-notifications.buttons.empty') }}
    </p>
    <div class="notif-buttons__list" data-notif-buttons-list>
        @foreach($buttons as $i => $button)
            @include('admin-emails::notification.button-row', ['i' => $i, 'button' => $button, 'styles' => $styles, 'actions' => $actions])
        @endforeach
    </div>
    <template data-notif-buttons-template>
        @include('admin-emails::notification.button-row', [
            'i' => '__INDEX__',
            'button' => ['label' => '', 'style' => 'primary', 'action' => 'navigate', 'url' => '', 'target' => '_self', 'method' => ''],
            'styles' => $styles,
            'actions' => $actions,
        ])
    </template>
    <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-notif-buttons-add>
        <x-icon path="sl.linear.add-circle" />
        <span class="flute-ui-button__label">{{ __('admin-notifications.buttons.add') }}</span>
    </button>
</div>
