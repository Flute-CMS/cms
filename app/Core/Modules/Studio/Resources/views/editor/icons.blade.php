{{-- Icon sheet: scripts clone these (FluteStudio.icon / the canvas toolbar) instead of building SVG. --}}
@php
    $_icons = [
        'back' => 'sl.linear.arrow-left', 'undo' => 'sl.linear.undo-left-round', 'redo' => 'sl.linear.restart',
        'desktop' => 'sl.linear.monitor', 'tablet' => 'sl.linear.tablet', 'phone' => 'sl.linear.smartphone',
        'versions' => 'sl.linear.history', 'preview' => 'sl.linear.eye', 'up' => 'sl.linear.arrow-up', 'down' => 'sl.linear.arrow-down',
        'duplicate' => 'sl.linear.copy', 'hide' => 'sl.linear.eye-closed', 'show' => 'sl.linear.eye', 'remove' => 'sl.linear.trash-bin-minimalistic', 'plus' => 'tb.outline.plus',
        'drag' => 'tb.outline.grip-vertical', 'chevron' => 'sl.linear.alt-arrow-right', 'close' => 'tb.outline.x', 'search' => 'sl.linear.magnifer',
        'check' => 'sl.linear.unread', 'missing' => 'sl.linear.danger-triangle', 'page' => 'sl.linear.file', 'ai' => 'sl.linear.stars-minimalistic', 'assistant' => 'flute.ai',
        'parent' => 'tb.outline.corner-left-up',
        'reset' => 'sl.linear.undo-left-round', 'theme' => 'sl.linear.palette', 'fonts' => 'sl.linear.text', 'shape' => 'sl.linear.widget',
        'frame' => 'sl.linear.widget-2', 'brand' => 'sl.linear.flag', 'settings' => 'sl.linear.tuning-2', 'look' => 'tb.outline.brush', 'code' => 'sl.linear.code', 'script' => 'tb.outline.braces',
        'visibility' => 'sl.linear.eye', 'audience' => 'sl.linear.users-group-rounded', 'device' => 'sl.linear.devices', 'variant' => 'sl.linear.palette-round', 'more' => 'sl.linear.menu-dots',
        'external' => 'sl.linear.square-arrow-right-up', 'gear' => 'sl.linear.settings', 'new-page' => 'sl.linear.document-add', 'home' => 'sl.linear.home-2','save' => 'sl.linear.diskette',
        'history' => 'sl.linear.history', 'published' => 'sl.linear.global', 'draft' => 'sl.linear.pen-2',
        'modules' => 'tb.outline.puzzle', 'game' => 'sl.linear.gamepad', 'keyboard' => 'sl.linear.keyboard', 'link' => 'sl.linear.link', 'image' => 'sl.linear.gallery',
        'place-start' => 'tb.outline.layout-align-left', 'place-center' => 'tb.outline.layout-align-center', 'place-end' => 'tb.outline.layout-align-right',
        'place-top' => 'tb.outline.layout-align-top', 'place-middle' => 'tb.outline.layout-align-middle', 'place-bottom' => 'tb.outline.layout-align-bottom',
        'sun' => 'sl.linear.sun-2', 'moon' => 'sl.linear.moon', 'warning' => 'sl.linear.danger-triangle',
        'cursor' => 'sl.bold.cursor', 'bulb' => 'sl.linear.lightbulb-minimalistic',
        'ax-none' => 'sl.linear.forbidden-circle', 'ax-narrow' => 'tb.outline.viewport-narrow', 'ax-normal' => 'tb.outline.container', 'ax-wide' => 'tb.outline.viewport-wide', 'ax-full' => 'tb.outline.arrow-autofit-width',
        'ax-dense-s' => 'tb.outline.baseline-density-small', 'ax-dense-m' => 'tb.outline.baseline-density-medium', 'ax-dense-l' => 'tb.outline.baseline-density-large', 'ax-dense-xl' => 'tb.outline.arrow-autofit-height',
        'ax-start' => 'tb.outline.align-left', 'ax-center' => 'tb.outline.align-center', 'ax-h3' => 'tb.outline.h-3', 'ax-h2' => 'tb.outline.h-2', 'ax-h1' => 'tb.outline.h-1',
        'ax-soft' => 'sl.linear.stop', 'ax-accent' => 'sl.bold.stop', 'ax-top' => 'tb.outline.layout-navbar', 'ax-side' => 'tb.outline.layout-sidebar-right', 'ax-background' => 'sl.linear.gallery-wide',
        'ax-corner-s' => 'tb.outline.border-corner-square', 'ax-corner-m' => 'tb.outline.border-corner-rounded', 'ax-corner-l' => 'tb.outline.border-corner-pill', 'ax-line' => 'tb.outline.separator-horizontal', 'ax-slope' => 'tb.outline.slash',
        'ax-stepped' => 'tb.outline.stairs', 'ax-beveled' => 'tb.outline.octagon', 'ax-flat' => 'tb.outline.shadow-off', 'ax-shadow' => 'tb.outline.shadow', 'ax-raised' => 'tb.outline.stack-2',
        'ax-text-s' => 'tb.outline.text-decrease', 'ax-text-m' => 'tb.outline.text-size', 'ax-text-l' => 'tb.outline.text-increase',
        'ax-subtle' => 'tb.outline.wave-sine', 'ax-lively' => 'tb.outline.sparkles', 'ax-slow' => 'tb.outline.walk', 'ax-steady' => 'tb.outline.run', 'ax-fast' => 'tb.outline.bolt',
        'bold' => 'sl.linear.text-bold', 'italic' => 'sl.linear.text-italic', 'list' => 'sl.linear.list', 'list-numbers' => 'tb.outline.list-numbers', 'heading' => 'tb.outline.heading',
    ];
@endphp
@foreach ($_icons as $_name => $_icon)
    <template data-studio-icon="{{ $_name }}"><x-icon path="{{ $_icon }}" /></template>
@endforeach
{{-- Theme frame options name their own glyphs; the template is keyed by the path. --}}
@foreach ($boot['frame']['icons'] ?? [] as $_icon)
    <template data-studio-icon="{{ $_icon }}"><x-icon path="{{ $_icon }}" /></template>
@endforeach
@foreach ($boot['types'] ?? [] as $_type => $_meta)
    @if (($_meta['icon'] ?? '') !== '')
        <template data-studio-icon="type:{{ $_type }}"><x-icon path="{{ $_meta['icon'] }}" /></template>
    @endif
@endforeach
