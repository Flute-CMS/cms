@php
    $bundles = \Flute\Core\UI\Providers\UIKitServiceProvider::styleBundles($only ?? null);
@endphp
{{-- Cascade: `components/*` ship inside @layer components so unlayered theme CSS wins;
     the flat adapters are unlayered on purpose and must stay last. --}}
@bundle($bundles['components'], 'css')
@if($bundles['adapters'] !== [])
@bundle($bundles['adapters'], 'css')
@endif
