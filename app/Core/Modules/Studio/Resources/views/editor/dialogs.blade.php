{{-- Native dialogs and the versions menu; bodies are filled from JS by the task that owns each one. --}}
@php
    $_dialogs = [
        'new-page' => ['title' => 'studio-editor.pages.new', 'submit' => 'studio-editor.pages.create'],
        'page-settings' => ['title' => 'studio-editor.pages.settings', 'submit' => 'studio-editor.pages.save'],
        'publish' => ['title' => 'studio-editor.publish.title', 'submit' => 'studio-editor.publish.all'],
        'variant' => ['title' => 'studio-editor.code.save_variant', 'submit' => 'studio-editor.code.save'],
        'confirm' => ['title' => 'studio-editor.common.confirm', 'submit' => 'studio-editor.common.confirm'],
    ];
@endphp
@foreach ($_dialogs as $_key => $_dialog)
    <dialog class="modal__dialog modal__dialog--sm studio-dialog" data-studio-dialog="{{ $_key }}"
        aria-labelledby="studio-dialog-{{ $_key }}">
        <form method="dialog" class="studio-dialog__form">
            <header class="modal__header studio-dialog__head">
                <h2 class="modal__heading" id="studio-dialog-{{ $_key }}">{{ __($_dialog['title']) }}</h2>
                {{-- No value: tests and submit handlers tell the footer buttons apart by value. --}}
                <x-button type="ghost" size="sm" iconOnly htmlType="button" data-studio-dialog-cancel
                    aria-label="{{ __('studio-editor.common.close') }}" data-tooltip="{{ __('studio-editor.common.close') }}">
                    <x-icon path="tb.outline.x" />
                </x-button>
            </header>
            <div class="modal__body" data-studio-dialog-body></div>
            <footer class="modal__footer">
                <x-button type="ghost" size="sm" htmlType="button" value="cancel" data-studio-dialog-cancel>{{ __('studio-editor.common.cancel') }}</x-button>
                <x-button type="accent" size="sm" htmlType="submit" value="confirm" data-studio-dialog-submit>{{ __($_dialog['submit']) }}</x-button>
            </footer>
        </form>
    </dialog>
@endforeach
{{-- Kit prototypes cloned from JS: checkbox (S.pages.check), search field (pages menu), chip (publish rows). --}}
<template data-studio-checkbox><x-checkbox name="studio-proto" description="" /></template>
<template data-studio-search><x-search-field name="studio-proto" fullWidth /></template>
<template data-studio-chip><x-chip soft size="sm"></x-chip></template>
<div class="studio-popover studio-menu" data-studio-versions-menu popover="manual" role="dialog" aria-label="{{ __('studio-editor.versions.title') }}"></div>
