@php
    /** @var \Flute\Core\Players\Values\QuickAction $action */
    $modal = \Flute\Core\Surfaces\QuickActionSurface::MODAL;
@endphp
<form class="fields-stack" method="post" novalidate yoyo:ignore
    action="{{ url(route('wire.action')) }}?_surface={{ rawurlencode($surface) }}&_action={{ rawurlencode($action->id) }}"
    data-wire-surface="{{ $surface }}" data-wire-action="{{ $action->id }}"
    @if ($action->confirm) data-wire-confirm="{{ __($action->confirm) }}" @endif
    @if ($action->confirm && $action->confirmText) data-wire-confirm-text="{{ __($action->confirmText) }}" @endif>
    <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
    @foreach ($params as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach
    <x-typography variant="h4" as="h2" id="{{ $modal }}-title">{{ __($action->label) }}</x-typography>
    @include('ui::partials.fields', ['fields' => $action->fields, 'idPrefix' => 'action-'])
    <div class="fields-stack__actions">
        <x-button type="tertiary" htmlType="button" data-modal-close="{{ $modal }}">{{ __('def.cancel') }}</x-button>
        <x-button :type="$action->variant === 'danger' ? 'danger' : 'primary'" :submit="true">{{ __($action->label) }}</x-button>
    </div>
</form>
