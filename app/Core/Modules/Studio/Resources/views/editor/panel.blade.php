<aside class="studio-panel" data-studio-panel>
    {{-- The rail stays beside the inspector too: it says what the selection belongs to and is the way back. --}}
    <nav class="tabs studio-panel__tabs" data-orientation="vertical">
        <div class="tabs__list-container">
            <div class="tabs__list" role="tablist" aria-orientation="vertical" data-orientation="vertical">
                <span class="tabs__indicator" data-tabs-indicator aria-hidden="true" hidden></span>
                {{-- A page Studio does not own (a module's) keeps the Page tab: it says what can be done there. --}}
                @foreach (array_filter(['structure' => $boot['page'] || $boot['foreign'] ? 'sl.linear.file' : null, 'site' => 'sl.linear.widget-2', 'style' => $boot['can']['theme'] ? 'sl.linear.palette' : null]) as $_tab => $_icon)
                    <button type="button" class="tabs__tab" role="tab" id="studio-tab-{{ $_tab }}" aria-controls="studio-host-{{ $_tab === 'site' ? 'structure' : $_tab }}"
                        data-studio-tab="{{ $_tab }}" aria-selected="{{ $_tab === 'structure' ? 'true' : 'false' }}" data-selected="{{ $_tab === 'structure' ? 'true' : 'false' }}"
                        @if ($_tab !== 'structure') tabindex="-1" @endif
                        aria-label="{{ __('studio-editor.panel.' . $_tab) }}" data-tooltip="{{ __('studio-editor.panel.' . $_tab) }}" data-tooltip-placement="right">
                        <x-icon path="{{ $_icon }}" />
                    </button>
                @endforeach
            </div>
        </div>
    </nav>
    <div class="studio-panel__body">
        <section class="studio-panel__host" id="studio-host-structure" data-studio-screen="structure" data-studio-structure role="tabpanel" aria-labelledby="studio-tab-structure"></section>
        <section class="studio-panel__host" id="studio-host-style" data-studio-screen="style" data-studio-style role="tabpanel" aria-labelledby="studio-tab-style" hidden></section>
        <section class="studio-panel__host" data-studio-screen="inspector" data-studio-inspector hidden></section>
        <section class="studio-panel__host" data-studio-screen="ai" data-studio-ai-slot hidden></section>
        <section class="studio-panel__host" data-studio-screen="palette" aria-label="{{ __('studio-editor.palette.title') }}" hidden>
            @include('studio::editor.palette-list')
        </section>
    </div>
</aside>
