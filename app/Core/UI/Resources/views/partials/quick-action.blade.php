@php
    /** @var \Flute\Core\Players\Values\QuickAction $action */
    $modal = \Flute\Core\Surfaces\QuickActionSurface::MODAL;
    $load = $action->fragment?->path($params ?? []);
    $iconOnly = !empty($iconOnly);
    $named = $iconOnly ? 'data-tooltip="' . e(__($action->label)) . '" aria-label="' . e(__($action->label)) . '"' : '';
    if ($load === null && $action->url === null && $action->fields !== []) {
        $load = route('wire.fragment') . '?' . http_build_query(['_surface' => $surface, '_fragment' => \Flute\Core\Surfaces\QuickActionSurface::FORM, 'action' => $action->id] + $params);
    }
@endphp
@if ($load !== null)
    <button type="button" class="{{ $class }}" @if ($role) role="{{ $role }}" @endif {!! $named !!}
        data-modal-open="{{ $modal }}" hx-get="{{ url($load) }}" hx-target="#{{ $modal }}-content" hx-swap="innerHTML" hx-select="unset" hx-disinherit="*" data-no-prefetch>
        @if ($action->icon !== '')<x-icon :path="$action->icon" aria-hidden="true" />@endif
        @unless ($iconOnly)<span data-slot="label">{{ __($action->label) }}</span>@endunless
    </button>
@elseif ($action->url !== null)
    <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="{{ $class }}" @if ($role) role="{{ $role }}" @endif {!! $named !!} href="{{ url($action->href($params ?? [])) }}"
        @if (preg_match('#\Ahttps?://#i', $action->url) === 1) target="_blank" rel="noopener" @endif>
        @if ($action->icon !== '')<x-icon :path="$action->icon" aria-hidden="true" />@endif
        @unless ($iconOnly)<span data-slot="label">{{ __($action->label) }}</span>@endunless
    </a>
@else
    {{-- A form of its own: the browser posts it without scripts, flute-ui.js sends the same form with them. --}}
    <form class="quick-action-form" method="post" yoyo:ignore hx-boost="false"
        action="{{ url(route('wire.action')) }}?_surface={{ rawurlencode($surface) }}&_action={{ rawurlencode($action->id) }}"
        data-wire-surface="{{ $surface }}" data-wire-action="{{ $action->id }}"
        @if ($action->confirm) data-wire-confirm="{{ __($action->confirm) }}" @endif
        @if ($action->confirm && $action->confirmText) data-wire-confirm-text="{{ __($action->confirmText) }}" @endif>
        <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
        @foreach ($params as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <button type="submit" class="{{ $class }}" @if ($role) role="{{ $role }}" @endif {!! $named !!}>
            @if ($action->icon !== '')<x-icon :path="$action->icon" aria-hidden="true" />@endif
            @unless ($iconOnly)<span data-slot="label">{{ __($action->label) }}</span>@endunless
        </button>
    </form>
@endif
