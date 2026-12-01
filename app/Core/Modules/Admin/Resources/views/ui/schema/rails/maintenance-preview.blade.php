<div class="flute-settings__rail-card">
    <h4 class="flute-settings__rail-title">{{ __('admin-main-settings.rail.maintenance_preview') }}</h4>
    <div
        class="flute-settings__stub @if(!empty($data['enabled'])) is-enabled @endif"
        data-live-enabled="maintenance_mode"
    >
        <x-icon path="sl.linear.danger-triangle" />
        <strong
            data-live-text="maintenance_title"
            data-live-fallback="{{ __('def.maintenance_mode') }}"
        >{{ $data['title'] ?? '' }}</strong>
        <span
            data-live-text="maintenance_message"
            data-live-fallback="{{ __('def.maintenance_description') }}"
        >{{ $data['message'] ?? '' }}</span>
    </div>
</div>
