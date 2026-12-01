@at('Core/Modules/Studio/Resources/assets/site/studio-theme.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-accent.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-launcher.css')

{{-- The draft preview on the live site (editors only), shown from the first paint; it rides the launcher's script, one copy per page. --}}
<div @class(['studio-launcher studio-launcher--preview', 'is-live' => !$draft]) data-studio-launcher role="status">
    <a class="studio-launcher__button" href="{{ $shell }}" rel="nofollow" aria-keyshortcuts="E"
        title="{{ __('studio.launcher.hint') }}">
        <span class="studio-launcher__dot" aria-hidden="true"></span>
        <span class="studio-launcher__label">{{ $draft ? __('studio.launcher.preview') : __('studio.launcher.live') }}</span>
        <span class="studio-launcher__sep" aria-hidden="true"></span>
        <span class="studio-launcher__label">{{ __('studio.launcher.edit') }}</span>
        <kbd class="studio-launcher__kbd" aria-hidden="true">E</kbd>
    </a>
    <a class="studio-launcher__button studio-launcher__exit" href="{{ $exit }}" rel="nofollow">
        {{ __('studio.launcher.preview_exit') }}
    </a>
</div>
@at('Core/Modules/Studio/Resources/assets/site/studio-launcher.js')
