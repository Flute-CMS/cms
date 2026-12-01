@php
    $_devices = [['desktop', 'sl.linear.monitor'], ['tablet', 'sl.linear.tablet'], ['phone', 'sl.linear.smartphone']];
    $_current = collect($boot['pages'] ?? [])->firstWhere('current', true);
    $_published = (bool) ($_current['published'] ?? false);
    // A never-published page has no address on the site yet: its draft preview is where it lives.
    $_draftOnly = $_current !== null && !$_published;
@endphp
<header class="studio-topbar" data-studio-topbar>
    <div class="studio-topbar__side">
        <x-button type="ghost" size="sm" :href="$_draftOnly ? $boot['urls']['preview'] : $boot['urls']['page']" iconOnly data-studio-back
            aria-label="{{ __($_draftOnly ? 'studio-editor.topbar.back_draft' : 'studio-editor.topbar.back') }}"
            data-tooltip="{{ __($_draftOnly ? 'studio-editor.topbar.back_draft_tip' : 'studio-editor.topbar.back_tip') }}" data-tooltip-placement="bottom">
            <x-icon path="sl.linear.arrow-left" />
        </x-button>
        <span class="studio-topbar__sep" aria-hidden="true"></span>
        <x-button type="ghost" size="sm" iconOnly aria-disabled="true" data-studio-undo
            aria-label="{{ __('studio-editor.topbar.undo') }}" data-tooltip="{{ __('studio-editor.topbar.undo_none') }}" data-tooltip-placement="bottom">
            <x-icon path="sl.linear.undo-left-round" />
        </x-button>
        <x-button type="ghost" size="sm" iconOnly aria-disabled="true" data-studio-redo
            aria-label="{{ __('studio-editor.topbar.redo') }}" data-tooltip="{{ __('studio-editor.topbar.redo_none') }}" data-tooltip-placement="bottom">
            <x-icon path="sl.linear.restart" />
        </x-button>
        <span class="studio-topbar__slot" data-studio-mode-slot @if ($boot['ai'] !== null) data-tooltip="{{ __('studio-editor.topbar.mode_tip') }}" data-tooltip-placement="bottom" @endif>@if ($boot['ai'] === null && ai()->assistant() && ($aiOffer = ai()->offer()) !== null)
                {{-- No working assistant here: the AI entry stays and says how to get it. --}}
                <x-button type="ghost" size="sm" htmlType="button" data-dropdown-open="studio-ai-offer" aria-controls="studio-ai-offer" aria-expanded="false">
                    <x-icon path="flute.ai" /><span>{{ __('studio-editor.ai.mode.ai') }}</span>
                </x-button>
                <div id="studio-ai-offer" class="dropdown__popover studio-ai-offer" data-dropdown="studio-ai-offer" data-dropdown-placement="bottom-start" hidden>
                    <p><b>{{ __('admin.shell.ai.paywall_title') }}</b></p>
                    <p>{{ $aiOffer->text() }}</p>
                    @if (ai()->offerUrl() !== '')
                        <x-button type="accent" size="sm" :href="ai()->offerUrl()" :target="$aiOffer->external() ? '_blank' : null" :rel="$aiOffer->external() ? 'noopener' : null">{{ $aiOffer->action() }}</x-button>
                    @endif
                </div>
            @endif</span>
    </div>

    {{-- One black shape that S.island morphs: compact (page switcher), activity, expanded card; a detached bubble beside it. --}}
    <div class="studio-island" data-studio-island data-form="compact">
        <div class="studio-island__float">
            <div class="studio-island__shape" data-studio-island-shape tabindex="-1">
                <div class="studio-island__rest" data-studio-island-rest>
                    <button type="button" class="studio-island__page" data-studio-pages aria-expanded="false" aria-controls="studio-island-card"
                        data-tooltip="{{ __('studio-editor.tip.pages') }}" data-tooltip-placement="bottom">
                        <x-icon path="sl.linear.file" />
                        <span class="studio-island__name" data-studio-page-name>{{ $boot['page']['name'] ?? __('studio-editor.topbar.pages') }}</span>
                        <span class="studio-island__saved" data-studio-island-saved hidden></span>
                        <span class="studio-island__count" data-studio-island-count @if (($boot['pending']['count'] ?? 0) === 0) hidden @endif>{{ $boot['pending']['count'] ?? 0 }}</span>
                        @if ($_current)
                            <span class="studio-dot" data-studio-page-state="{{ $_published ? 'published' : 'draft' }}" aria-hidden="true"></span>
                        @endif
                    </button>
                </div>
                <div class="studio-island__act" data-studio-island-act hidden>
                    <span class="studio-island__glyph" data-studio-island-glyph></span>
                    <button type="button" class="studio-island__text" data-studio-island-open aria-expanded="false" aria-controls="studio-island-card"><span class="studio-island__line" data-studio-status></span></button>
                    <span class="studio-island__meta" data-studio-island-meta hidden></span>
                    <button type="button" class="studio-island__action" data-studio-island-action hidden></button>
                </div>
                <div class="studio-island__card" id="studio-island-card" data-studio-island-card hidden></div>
            </div>
            <span class="studio-island__bubble" data-studio-island-bubble role="img" hidden></span>
        </div>
        {{-- Outside the shape: still announced while the card is open or the row is hidden. --}}
        <span class="studio-island__live" data-studio-island-live role="status" aria-live="polite"></span>
    </div>

    <div class="studio-topbar__side studio-topbar__side--end">
        <x-toggle-button-group size="sm" class="studio-topbar__devices studio-seg">
            @foreach ($boot['devices'] as $_index => $_width)
                @php([$_name, $_icon] = $_devices[$_index] ?? $_devices[0])
                @php($_label = __('studio-editor.topbar.' . $_name))
                <x-toggle-button size="sm" variant="ghost" iconOnly :value="$_width" :selected="$_index === 0"
                    data-studio-device="{{ $_width }}" aria-label="{{ $_label }}" data-tooltip="{{ __('studio-editor.topbar.' . $_name . '_tip') }}" data-tooltip-placement="bottom">
                    <x-icon path="{{ $_icon }}" />
                </x-toggle-button>
            @endforeach
            <span class="studio-seg__thumb" data-studio-device-thumb aria-hidden="true"></span>
        </x-toggle-button-group>
        @if ($boot['lang'])
            @php($_lang = collect($boot['lang']['list'])->firstWhere('code', $boot['lang']['current'] ?? $boot['lang']['list'][0]['code']))
            <x-button type="ghost" size="sm" htmlType="button" class="studio-topbar__lang" popovertarget="studio-lang" data-studio-lang-open
                aria-haspopup="menu" aria-expanded="false" :data-on="$boot['lang']['current'] ? 'true' : null"
                aria-label="{{ __('studio-editor.lang.tip') }}" data-tooltip="{{ __('studio-editor.lang.tip') }}" data-tooltip-placement="bottom">
                <x-icon path="sl.linear.global" />
                <span class="studio-topbar__lang-code">{{ strtoupper($_lang['code']) }}</span>
                <span class="studio-topbar__count" data-studio-lang-count hidden></span>
            </x-button>
            <div class="studio-popover studio-menu studio-help studio-lang" id="studio-lang" popover="auto" data-studio-lang-menu role="menu" aria-label="{{ __('studio-editor.lang.tip') }}">
                @foreach ($boot['lang']['list'] as $_i => $_item)
                    @php($_on = $_item['code'] === $_lang['code'])
                    <a class="menu-item menu-item--default" role="menuitemradio" aria-checked="{{ $_on ? 'true' : 'false' }}" href="{{ $_item['url'] }}" data-studio-lang-go>
                        <span class="menu-item__content">
                            <span data-slot="label">{{ $_item['name'] }}</span>
                            @if ($_i === 0)
                                <span data-slot="description">{{ __('studio-editor.lang.original') }}</span>
                            @endif
                        </span>
                        @if ($_on)
                            <x-icon path="sl.linear.unread" class="menu-item__icon studio-help__out" />
                        @endif
                    </a>
                @endforeach
                @if ($boot['lang']['current'])
                    <div class="separator" role="separator"></div>
                    @foreach ([['fill', 'flute.ai'], ['accept', 'sl.linear.checklist-minimalistic']] as [$_act, $_icon])
                        @continue($_act === 'fill' && !$boot['lang']['ai'])
                        <button type="button" class="menu-item menu-item--default" role="menuitem" data-studio-lang-act="{{ $_act }}" hidden>
                            <x-icon path="{{ $_icon }}" class="menu-item__icon" />
                            <span class="menu-item__content">
                                <span data-slot="label">{{ __('studio-editor.lang.' . $_act) }}</span>
                                <span data-slot="description" data-studio-lang-note></span>
                            </span>
                        </button>
                    @endforeach
                @endif
            </div>
        @endif
        <x-button type="ghost" size="sm" iconOnly class="studio-topbar__scheme" data-studio-canvas-scheme data-scheme="dark"
            aria-label="{{ __('studio-editor.style.canvas_dark') }}" data-tooltip="{{ __('studio-editor.style.canvas_dark') }}" data-tooltip-placement="bottom">
            <span class="studio-topbar__scheme-icon" data-for="dark"><x-icon path="sl.linear.moon" /></span>
            <span class="studio-topbar__scheme-icon" data-for="light"><x-icon path="sl.linear.sun-2" /></span>
        </x-button>
        <span class="studio-topbar__sep" aria-hidden="true"></span>
        <x-button type="ghost" size="sm" iconOnly data-studio-versions aria-haspopup="dialog"
            aria-label="{{ __('studio-editor.topbar.versions') }}" data-tooltip="{{ __('studio-editor.topbar.versions_tip') }}" data-tooltip-placement="bottom">
            <x-icon path="sl.linear.history" />
        </x-button>
        <x-button type="ghost" size="sm" iconOnly :href="$boot['urls']['preview']" target="_blank" data-studio-preview
            aria-label="{{ __('studio-editor.topbar.preview') }}" data-tooltip="{{ __('studio-editor.topbar.preview_tip') }}" data-tooltip-placement="bottom">
            <x-icon path="sl.linear.eye" />
        </x-button>
        <x-button type="ghost" size="sm" iconOnly htmlType="button" popovertarget="studio-help" data-studio-help-open aria-haspopup="menu" aria-expanded="false"
            aria-label="{{ __('studio-editor.help.title') }}" data-tooltip="{{ __('studio-editor.help.tip') }}" data-tooltip-placement="bottom">
            <x-icon path="sl.linear.question-circle" />
        </x-button>
        @if ($boot['can']['publish'])
            <span class="studio-topbar__sep" aria-hidden="true"></span>
            <x-button type="accent" size="sm" data-studio-publish data-tooltip="{{ __('studio-editor.topbar.publish_clean') }}" data-tooltip-placement="bottom">
                {{ __('studio-editor.topbar.publish') }}
                <span class="studio-topbar__count" data-studio-publish-count
                    @if ($boot['pending']['count'] === 0) hidden @endif>{{ $boot['pending']['count'] }}</span>
            </x-button>
        @endif
    </div>
</header>
