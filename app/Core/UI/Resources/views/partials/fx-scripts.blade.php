{{-- Flute FX scripts: FluteShader (Paper shaders) and FluteEffects (voice glow, AI text reveal, metal ring), FluteBotAvatar; the beam is CSS only (kit fx.css). The libraries load on first use.
     The bot avatar's files go out once per page: `<x-bot-avatar>` includes this with `'part' => 'avatar'`, so a page without a shell that loads FX still draws it. --}}
@php
    $fxScripts = ($part ?? 'all') === 'avatar' ? [] : [
        'Core/UI/Resources/assets/fx/shader.js',
        'Core/UI/Resources/assets/fx/fx.js',
        'Core/UI/Resources/assets/fx/reveal.js',
        'Core/UI/Resources/assets/fx/metal.js',
    ];
    if (!$__env->hasRenderedOnce('flute-fx-avatar')) {
        $__env->markAsRenderedOnce('flute-fx-avatar');
        array_push($fxScripts, 'Core/UI/Resources/assets/fx/avatar.js', 'Core/UI/Resources/assets/fx/avatar-roam.js');
    }
@endphp
@once('flute-fx-libs')
<script type="application/json" id="flute-fx-libs">{!! json_encode(['shaders' => asset('assets/js/libs/paper-shaders.js'), 'avatars' => asset('assets/js/libs/bot-avatars.js')], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endonce
@if ($fxScripts !== [])
    @if ($bundle ?? false)
        @bundle($fxScripts, 'js')
    @else
        @foreach ($fxScripts as $fxScript)
            @at($fxScript)
        @endforeach
    @endif
@endif
