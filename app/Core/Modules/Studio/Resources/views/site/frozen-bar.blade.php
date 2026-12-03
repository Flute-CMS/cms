@php
    /** @var \Flute\Core\Modules\Studio\Revisions\FrozenSite $site */
    $_path = request()->getPathInfo() ?: '/';
@endphp
@at('Core/Modules/Studio/Resources/assets/site/studio-theme.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-accent.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-launcher.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-frozen.css')

{{-- A frozen site (a stored version, or the draft behind a share link): says what it is and how to leave.
     The launcher's look and its place above a cookie notice; its key and its hiding stay off: a share viewer has no Studio to open. --}}
<div class="studio-launcher studio-launcher--preview" role="status" data-studio-launcher data-studio-frozen>
    <span class="studio-launcher__button">
        <span class="studio-launcher__dot" aria-hidden="true"></span>
        <span class="studio-launcher__label">
            {{ $site->shared ? __('studio-versions.bar.draft') : __('studio-versions.bar.version', ['id' => $site->versionId]) }}
        </span>
    </span>
    @if ($site->shared)
        <a class="studio-launcher__button studio-launcher__exit" href="{{ $_path }}?studio_share=off" rel="nofollow">
            {{ __('studio-versions.bar.exit') }}
        </a>
    @else
        <a class="studio-launcher__button studio-launcher__exit" href="{{ $_path }}?studio=1" rel="nofollow">
            {{ __('studio-versions.bar.back') }}
        </a>
    @endif
</div>
@at('Core/Modules/Studio/Resources/assets/site/studio-launcher.js')
