@at('Core/Modules/Studio/Resources/assets/site/studio-theme.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-accent.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-shared-comments.css')

{{-- Open team threads on a shared draft (SharedComments): read only, a link jumps to the block. --}}
<details class="studio-chrome studio-shared-comments">
    <summary class="studio-shared-comments__head">
        <span>{{ __('studio-editing.comments.shared_title') }}</span>
        <span class="studio-shared-comments__count">{{ count($threads) }}</span>
    </summary>
    <p class="studio-shared-comments__hint">{{ __('studio-editing.comments.shared_hint') }}</p>
    <ol class="studio-shared-comments__list">
        @foreach ($threads as $_thread)
            <li class="studio-shared-comments__item">
                <a class="studio-shared-comments__link" href="#{{ $_thread['block'] }}">
                    <span class="studio-shared-comments__author">{{ $_thread['author'] }}</span>
                    <span class="studio-shared-comments__text">{{ $_thread['text'] }}</span>
                    @foreach ($_thread['replies'] as $_reply)
                        <span class="studio-shared-comments__reply">{{ $_reply['author'] }}: {{ $_reply['text'] }}</span>
                    @endforeach
                </a>
            </li>
        @endforeach
    </ol>
</details>
