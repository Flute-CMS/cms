@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $aiEnabled = (bool) $component->getProp('enabled', false);
    $aiIdeas = (array) $component->getProp('ideas', []);
    $aiPresets = (array) $component->getProp('presets', []);
    $aiLinks = (array) $component->getProp('links', []);
    $aiDialogId = $component->getProp('dialog');
    $aiDialogId = is_string($aiDialogId) && $aiDialogId !== '' ? $aiDialogId : null;
    $aiSideCookie = cookie()->get('ai-side');
    $aiSideCollapsed = $aiSideCookie === 'closed';
    $aiAsideOpen = cookie()->get('ai-aside') === 'open';
@endphp

<div
    class="flute-aip {{ $aiSideCollapsed ? 'is-side-closed' : '' }} {{ $aiAsideOpen ? 'is-aside-open' : '' }} {{ $aiEnabled ? '' : 'is-locked' }}"
    data-flute-ai-app
    data-ai-boot="{{ $aiEnabled ? '1' : '0' }}"
    @if ($aiDialogId !== null) data-ai-dialog="{{ $aiDialogId }}" @endif
>
    @include('admin::ui.schema.ai-workspace.side')

    <section class="flute-aip__main" data-bot-avatar-zone>
        {{-- New dialog only; the shader is mounted by shell-ai-thread.js. --}}
        <div class="flute-aip__backdrop" data-ai-backdrop data-src="{{ asset('assets/js/libs/paper-shaders.js') }}" aria-hidden="true"></div>
        @include('admin::ui.schema.ai-workspace.bar')
        @include('admin::ui.schema.ai-workspace.thread')
        @include('admin::ui.schema.ai-workspace.dock')
        @include('admin::ui.schema.ai-workspace.sched')
        @include('admin::ui.schema.ai-workspace.memory')
    </section>

    @include('admin::ui.schema.ai-workspace.aside')
</div>
