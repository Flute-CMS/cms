@props([
    'variant' => null,
    'type' => null,
    'placement' => 'top',
    'title' => null,
    'description' => null,
    'message' => null,
    'action' => null,
    'dismissible' => true,
    'frontmost' => null,
    'hidden' => null,
])
@php
    $variant = (string) ($variant ?? $type ?? 'default');
    $variant = $variant === 'error' ? 'danger' : $variant;
    $variant = in_array($variant, ['default', 'accent', 'success', 'warning', 'danger'], true) ? $variant : 'default';
    $placement = in_array((string) $placement, ['bottom', 'bottom-start', 'bottom-end', 'top', 'top-start', 'top-end'], true) ? (string) $placement : 'top';
    $dismissible = filter_var($dismissible, FILTER_VALIDATE_BOOLEAN);
    // A stack shows the close button only on the frontmost toast; a standalone toast is
    // frontmost by default, otherwise it renders with no way to dismiss it.
    $frontmost = $frontmost === null ? true : filter_var($frontmost, FILTER_VALIDATE_BOOLEAN);
    $state = ['data-frontmost' => $frontmost ? 'true' : 'false'];
    if ($hidden !== null) $state['data-hidden'] = filter_var($hidden, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
    // Vendor CSS injects a status glyph per variant; mirror it (default has none).
    $variantIcon = [
        'accent' => 'sl.linear.info-circle',
        'success' => 'sl.linear.check-circle',
        'warning' => 'sl.linear.danger-triangle',
        'danger' => 'sl.linear.close-circle',
    ][$variant] ?? null;
@endphp
<div {{ $attributes->merge(['class' => 'toast toast--' . $variant . ' toast--' . $placement, 'role' => $variant === 'danger' ? 'alert' : 'status'])->merge($state) }}>
    @isset($indicator)<div class="toast__indicator">{{ $indicator }}</div>@elseif($variantIcon)<div class="toast__indicator"><x-icon :path="$variantIcon" aria-hidden="true" /></div>@endif
    <div class="toast__content">
        @if($title)<div class="toast__title">{{ $title }}</div>@endif
        <div class="toast__description">{{ $description ?? $message ?? $slot }}</div>
    </div>
    @if($action)
        @if(is_object($action))<div class="toast__action">{{ $action }}</div>@else<button type="button" class="toast__action">{{ $action }}</button>@endif
    @endif
    @if($dismissible)<button type="button" class="toast__close-button" aria-label="{{ __('def.close') }}">@isset($close){{ $close }}@else<x-icon path="tb.outline.x" />@endisset</button>@endif
</div>
