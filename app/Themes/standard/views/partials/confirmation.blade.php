@push('modals')
@php
    $iconFinder = app(\Flute\Core\Modules\Icons\Services\IconFinder::class);
@endphp
<x-alert-dialog id="confirmation-dialog" size="sm" :title="__('def.are_you_sure')" :keyboardDismiss="true"
    aria-describedby="confirmation-dialog-message">
    <x-slot:icon>
        <span class="confirmation-dialog__icon" id="confirmation-dialog-icon">
            <span class="icon-error" style="display: none;">{!! $iconFinder->loadFile('sl.linear.danger-triangle') !!}</span>
            <span class="icon-success" style="display: none;">{!! $iconFinder->loadFile('sl.linear.check-circle') !!}</span>
            <span class="icon-info" style="display: none;">{!! $iconFinder->loadFile('sl.linear.info-circle') !!}</span>
            <span class="icon-warning" style="display: none;">{!! $iconFinder->loadFile('sl.linear.danger-circle') !!}</span>
        </span>
    </x-slot:icon>

    <div id="confirmation-dialog-message"></div>

    <x-slot:footer>
        <div class="confirmation-dialog__actions" hx-swap="morph">
            <x-button class="w-100" type="outline-primary" htmlType="button" id="confirmation-dialog-cancel" autofocus>
                {{ __('def.cancel') }}
            </x-button>
            <x-button class="w-100" type="error" htmlType="button" id="confirmation-dialog-confirm">
                {{ __('def.confirm_text') }}
            </x-button>
        </div>
    </x-slot:footer>
</x-alert-dialog>
@endpush
