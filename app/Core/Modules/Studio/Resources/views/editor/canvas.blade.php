{{-- Appended to the page inside the shell's iframe (?studio=canvas): icons, strings and the canvas scripts. --}}
@include('studio::editor.icons')
<script type="application/json" data-studio-canvas>{!! json_encode([
    'text' => [
        'up' => __('studio-editor.block.up'),
        'down' => __('studio-editor.block.down'),
        'duplicate' => __('studio-editor.block.duplicate'),
        'hide' => __('studio-editor.block.hide'),
        'show' => __('studio-editor.block.show'),
        'remove' => __('studio-editor.block.remove'),
        'toolbar' => __('studio-editor.block.toolbar'),
        'add' => __('studio-editor.groups.add'),
        'add.here' => __('studio-editor.canvas.add_here'),
        'close' => __('studio-editor.canvas.close'),
        'inline.placeholder' => __('studio-editor.canvas.placeholder'),
        'canvas.hidden' => __('studio-editor.canvas.hidden'),
        'tip.show' => __('studio-editor.tip.show'),
        'parent' => __('studio-editor.block.parent'),
        'drag.hint' => __('studio-editor.block.drag_hint'),
        'tip.drag' => __('studio-editor.tip.drag'),
        'split.tip' => __('studio-editor.tip.split'),
        'tip.up' => __('studio-editor.tip.up'),
        'tip.down' => __('studio-editor.tip.down'),
        'tip.duplicate' => __('studio-editor.tip.duplicate'),
        'tip.hide' => __('studio-editor.tip.hide'),
        'tip.remove' => __('studio-editor.tip.remove'),
        'foreign.content' => __('studio-editor.foreign.content'),
        'foreign.add_here' => __('studio-editor.foreign.add_here'),
        'start.title' => __('studio.welcome.empty_title'),    ],
    'start' => $start ?? [],
    'wire' => (string) url('wire'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@at('Core/Modules/Studio/Resources/assets/editor/studio-tokens.css')
@at('Core/Modules/Studio/Resources/assets/canvas/studio-canvas.css')
@bundle(array_values(array_filter([
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-bridge.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-guard.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-paint.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-tip.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-bar.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-overlay.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-view.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-slots.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-script.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-insert.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-target.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-lift.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-drag.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-split.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-inline.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-translate.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-reveal.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-foreign-anchor.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-foreign.js',
    'Core/Modules/Studio/Resources/assets/canvas/studio-canvas-foreign-texts.js',
])), 'js')
@if (!empty($ai))
    @foreach ($ai['css'] as $_aiCss)
        @at($_aiCss)
    @endforeach
    @bundle($ai['js'], 'js')
@endif
