{{-- Inputs carry no name, so nothing here is submitted with the style; a picked variant fills the real fields. --}}
<details class="flute-disclosure nick-ai" data-nick-ai data-url="{{ url('/admin/nickname-styles/ai') }}"
    data-sample="{{ user()->getCurrentUser()?->name ?? 'Flute' }}">
    <summary class="flute-disclosure__summary">
        <x-icon path="sl.linear.alt-arrow-right" class="flute-disclosure__chevron" />
        <x-icon path="flute.ai" />
        <span>{{ __('admin-avatar-frames.ai.title') }}</span>
        <span class="flute-disclosure__hint">{{ __('admin-avatar-frames.ai.hint') }}</span>
    </summary>
    <div class="flute-disclosure__body nick-ai__body">
        @if ($offer === null)
            <div class="flute-field">
                <label class="flute-field__label" for="nick-ai-prompt">{{ __('admin-avatar-frames.ai.prompt') }}</label>
                <input class="flute-field__control" id="nick-ai-prompt" type="text" maxlength="300" autocomplete="off"
                    data-nick-ai-prompt placeholder="{{ __('admin-avatar-frames.ai.placeholder') }}">
            </div>
            <div class="nick-ai__row">
                <div class="nick-ai__colors" data-nick-ai-colors>
                    <span class="nick-ai__colors-label">{{ __('admin-avatar-frames.ai.colors') }}</span>
                    <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--sm"
                        data-nick-ai-color-add aria-label="{{ __('admin-avatar-frames.ai.add_color') }}"
                        data-remove-label="{{ __('admin-avatar-frames.ai.remove_color') }}">
                        <x-icon path="sl.linear.add-circle" />
                        <span class="flute-ui-button__label">{{ __('admin-avatar-frames.ai.add_color') }}</span>
                    </button>
                </div>
                <button type="button" class="flute-ui-button flute-ui-button--primary" data-nick-ai-go>
                    <x-icon path="flute.ai" />
                    <span class="flute-ui-button__label">{{ __('admin-avatar-frames.ai.generate') }}</span>
                </button>
            </div>
            <p class="nick-ai__status" role="status" aria-live="polite" data-nick-ai-status
                data-busy="{{ __('admin-avatar-frames.ai.busy') }}"
                data-picked="{{ __('admin-avatar-frames.ai.picked') }}"
                data-halo="{{ __('admin-avatar-frames.ai.halo') }}"
                data-failed="{{ __('admin-avatar-frames.ai.failed') }}"
                data-pick="{{ __('admin-avatar-frames.ai.pick') }}"></p>
            <div class="nick-ai__grid" data-nick-ai-grid></div>
            <div class="nick-ai__row" data-nick-ai-more hidden>
                <input class="flute-field__control" type="text" maxlength="300" autocomplete="off" data-nick-ai-refine
                    aria-label="{{ __('admin-avatar-frames.ai.refine') }}"
                    placeholder="{{ __('admin-avatar-frames.ai.refine_placeholder') }}">
                <button type="button" class="flute-ui-button flute-ui-button--secondary" data-nick-ai-refine-go>
                    <span class="flute-ui-button__label">{{ __('admin-avatar-frames.ai.refine') }}</span>
                </button>
                <button type="button" class="flute-ui-button flute-ui-button--ghost" data-nick-ai-go>
                    <x-icon path="sl.linear.refresh" />
                    <span class="flute-ui-button__label">{{ __('admin-avatar-frames.ai.again') }}</span>
                </button>
            </div>
        @else
            <p class="nick-ai__off">{{ $offer->text() }}</p>
            @if (ai()->offerUrl() !== '')
                <div>
                    @include('admin::ui.schema.partials.ai-offer-link', ['offer' => $offer, 'linkClass' => 'flute-ui-button flute-ui-button--secondary flute-ui-button--sm'])
                </div>
            @endif
        @endif
    </div>
</details>
