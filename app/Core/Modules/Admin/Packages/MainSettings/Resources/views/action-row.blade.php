<section class="flute-settings-group flute-settings-mailtest" id="settings-action-{{ $section }}-{{ $action->id }}">
    <div class="flute-settings-mailtest__row">
        <div class="flute-settings-mailtest__text">
            <span class="flute-settings-mailtest__title">{{ __($action->label) }}</span>
            @php($hint = $action->hint())
            @if($hint !== '')
                <span class="flute-settings-mailtest__hint">{{ __($hint) }}</span>
            @endif
        </div>
        <button type="button" class="flute-ui-button flute-ui-button--{{ $action->danger ? 'danger' : 'secondary' }}"
            data-flute-action="sectionAction"
            data-action-params="{{ json_encode(['_section' => $section, '_setting_action' => $action->id]) }}"
            @if($action->confirm !== null) data-confirm="{{ __($action->confirm) }}" @endif>
            <span class="flute-ui-button__label">{{ __($action->button) }}</span>
        </button>
    </div>
</section>
