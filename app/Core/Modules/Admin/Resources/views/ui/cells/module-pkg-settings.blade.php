@if(!empty($row['needsAdaptation']))
    <a class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" href="{{ \Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException::docsUrl() }}" target="_blank" rel="noopener noreferrer">
        <x-icon path="sl.linear.square-arrow-right-up" />
        <span class="flute-ui-button__label">{{ __('admin-modules.legacy.how_to') }}</span>
    </a>
@elseif(!empty($row['settings']))
    <a class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" href="{{ url($row['settings']) }}">
        <x-icon path="sl.linear.settings" />
        <span class="flute-ui-button__label">{{ __('admin-modules.actions.settings') }}</span>
    </a>
@endif
