@php
    $stackContent = trim($__env->yieldPushContent('content'));
@endphp

@if (!empty($stackContent))
    @stack('content')
@elseif(page()->hasAccessToEdit())
    <div class="pe-content-placeholder">
        <div class="pe-content-placeholder__icon">
            <x-icon path="sl.linear.file-text" />
        </div>
        <div class="pe-content-placeholder__title">{{ __('widgets.content.name') }}</div>
        <div class="pe-content-placeholder__desc">{{ __('widgets.content.editor_hint') }}</div>
    </div>
@endif
