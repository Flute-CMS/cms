<x-modal id="confirmation-dialog" :title="__('def.are_you_sure')" :closeOnOverlay="false">
    <div class="confirmation-dialog__icon" id="confirmation-dialog-icon">
        <x-icon path="sl.linear.close-circle" class="icon-error" style="display: none;" />
        <x-icon path="sl.linear.check-circle" class="icon-success" style="display: none;" />
        <x-icon path="sl.linear.info-circle" class="icon-info" style="display: none;" />
        <x-icon path="sl.linear.danger-circle" class="icon-warning" style="display: none;" />
    </div>

    <div id="confirmation-dialog-message" class="text-center">
    </div>

    <x-slot:footer>
        <div class="d-flex justify-content-end align-items-center gap-3 w-100">
            <x-button autofocus class="w-100" type="outline-primary" data-a11y-dialog-hide id="confirmation-dialog-cancel">
                {{ __('def.cancel') }}
            </x-button>
            <x-button class="w-100" type="error" id="confirmation-dialog-confirm" hx-swap="morph">
                {{ __('def.confirm_text') }}
            </x-button>
        </div>
    </x-slot:footer>
</x-modal>
