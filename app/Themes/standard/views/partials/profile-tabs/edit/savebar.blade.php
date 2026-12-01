{{-- Opened by user-settings.js (data-open) only while the form is dirty; collapsed it is inert. --}}
<div class="us-savebar" data-us-savebar aria-hidden="true" inert>
    <div class="us-savebar__clip">
        <div class="us-savebar__inner">
            <span class="us-savebar__text">{{ __('profile.edit.shell.dirty') }}</span>
            <div class="us-savebar__actions">
                <x-button type="ghost" size="small" class="w-auto" data-us-discard>
                    {{ __('profile.edit.shell.discard') }}
                </x-button>
                <x-button type="primary" size="small" class="w-auto" submit>
                    {{ $label ?? __('profile.edit.shell.save') }}
                </x-button>
            </div>
        </div>
    </div>
</div>
