{{-- FluteStore (flute-store.js) in load order: chunks first, the entry point last. --}}
@bundle([
    'Core/Store/Resources/js/flute-store-reactive.js',
    'Core/Store/Resources/js/flute-store-parse.js',
    'Core/Store/Resources/js/flute-store-eval.js',
    'Core/Store/Resources/js/flute-store-dom.js',
    'Core/Store/Resources/js/flute-store.js',
], 'js')
