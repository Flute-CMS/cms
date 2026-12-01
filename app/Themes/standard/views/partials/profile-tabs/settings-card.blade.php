@php
    $firstTab = $activeTab->first();
    $tabTitle = $firstTab ? $firstTab->getTitle() : '';
    $tabDesc = $firstTab ? $firstTab->getDescription() : null;
@endphp

{{-- Plain panel, not x-card: the modal is already the card. --}}
<section class="us-panel" id="tab-content" data-tab-path="{{ $activePath }}">
    <header class="us-panel__head">
        <button type="button" class="user-settings__icon-btn us-panel__back" data-us-back
            aria-label="{{ __('profile.edit.shell.back') }}">
            <x-icon path="sl.linear.alt-arrow-left" />
        </button>
        <div class="us-panel__heading">
            <h2 class="us-panel__title" data-us-head-title>{{ $tabTitle }}</h2>
            <p class="us-panel__desc" data-us-head-desc @if (!$tabDesc) hidden @endif>{{ $tabDesc }}</p>
        </div>
        <button type="button" class="user-settings__icon-btn us-panel__close" data-modal-close
            aria-label="{{ __('def.close') }}">
            <x-icon path="tb.outline.x" />
        </button>
    </header>

    <div class="us-panel__body">
        {!! $activeTabContent !!}
    </div>
</section>
