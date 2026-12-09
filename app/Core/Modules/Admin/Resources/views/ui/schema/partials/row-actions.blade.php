{{-- An action marked inline() stays a visible button named by its label. --}}
@php
    $menu = [];
    $inline = [];
    $rowAsk = null;
    foreach ($rowActions as $action) {
        if (!$action->isVisibleFor($row)) {
            continue;
        }
        if (($aiAsk = $action->aiAskPayload($row)) !== null) {
            $rowAsk = json_decode($aiAsk, true);
            continue;
        }
        if ($action->isInline()) {
            $inline[] = $action;
            continue;
        }
        $menu[] = array_filter([
            'label' => $action->getProp('label'),
            'icon' => $action->getProp('icon'),
            'action' => $action->name(),
            'rowId' => $rowId,
            'confirm' => $action->needsConfirmation() ? $action->confirmFor($row) : null,
            'danger' => $action->getProp('color') === 'danger',
            'confirmTone' => $action->getProp('confirmTone'),
        ], static fn($v) => $v !== null && $v !== false);
    }
@endphp
@foreach($inline as $action)
    <button
        type="button"
        class="flute-ui-button flute-ui-button--{{ $action->getProp('color') === 'danger' ? 'danger' : 'secondary' }} flute-ui-button--sm"
        data-flute-action="{{ $action->name() }}"
        @if($rowId !== null) data-row-id="{{ $rowId }}" @endif
        @if($action->needsConfirmation()) data-confirm="{{ $action->confirmFor($row) }}" @endif
        @if($action->needsConfirmation() && $action->getProp('confirmTone')) data-confirm-tone="{{ $action->getProp('confirmTone') }}" @endif
    >
        <span class="flute-ui-button__label">{{ __($action->getProp('label')) }}</span>
    </button>
@endforeach
<x-admin::more-menu :items="$menu" :ask="$rowAsk" :quiet="true" :name="$rowName ?? null" />
