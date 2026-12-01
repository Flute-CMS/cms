@at('Core/Modules/Studio/Resources/assets/site/studio-theme.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-accent.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-launcher.css')

{{-- The way into Studio from the live site: a brand-coloured round button in the bottom-left corner (above anything fixed there) that unfolds its label on hover, E as the shortcut. --}}
<div class="studio-launcher" data-studio-launcher>
    <a class="studio-launcher__button studio-launcher__button--edit" href="{{ $shell }}" rel="nofollow" aria-keyshortcuts="E"
        title="{{ __('studio.launcher.hint') }}">
        <span class="studio-launcher__icon"><x-icon path="sl.linear.pen" /></span>
        <span class="studio-launcher__label">{{ __('studio.launcher.edit') }}</span>
        <kbd class="studio-launcher__kbd" aria-hidden="true">E</kbd>
    </a>
</div>
@at('Core/Modules/Studio/Resources/assets/site/studio-launcher.js')
