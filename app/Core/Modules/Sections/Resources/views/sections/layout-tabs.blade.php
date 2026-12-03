@php
    $tabs = [];
    foreach ($children ?? [] as $i => $child) {
        $label = trim((string) ($child['settings']['label'] ?? ''));
        $tabs[] = [
            'id' => $child['id'],
            'label' => $label === '' ? __('sections.catalog.layout_tab.label') . ' ' . ($i + 1) : $label,
            'icon' => (string) ($child['settings']['icon'] ?? ''),
            'html' => $child['html'],
        ];
    }
@endphp
{{-- Always emit the shell, with a drop target while it has no tabs, so the editor can drop the first one. --}}
<div class="fs-tabs" data-fs-tabs @if ($tabs === []) data-fs-drop @endif>
    @if ($tabs !== [])
        <div class="fs-tabs__strip" role="tablist">
            @foreach ($tabs as $i => $tab)
                <button type="button" class="fs-tabs__tab" role="tab" id="tab-{{ $tab['id'] }}"
                    aria-controls="panel-{{ $tab['id'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                    tabindex="{{ $i === 0 ? '0' : '-1' }}">
                    @if ($tab['icon'] !== '')
                        <x-icon path="{{ $tab['icon'] }}" class="fs-tabs__icon" aria-hidden="true" />
                    @endif
                    <span>{{ $tab['label'] }}</span>
                </button>
            @endforeach
        </div>
        @foreach ($tabs as $i => $tab)
            <div class="fs-tabs__panel" role="tabpanel" id="panel-{{ $tab['id'] }}"
                aria-labelledby="tab-{{ $tab['id'] }}" @if ($i !== 0) hidden @endif>
                {!! $tab['html'] !!}
            </div>
        @endforeach
    @endif
</div>
