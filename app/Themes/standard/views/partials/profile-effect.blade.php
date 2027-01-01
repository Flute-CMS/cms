{{-- $spec: layer list from ProfileEffectService::resolveSpec(); $class: the host's positioning class.
     Layers are played by profile-fx.js; reduced motion keeps only the loop layers. --}}
@if (!empty($spec))
    <div class="pfx {{ $class ?? '' }}" data-pfx="{{ json_encode($spec, JSON_UNESCAPED_SLASHES) }}" aria-hidden="true"></div>
@endif
