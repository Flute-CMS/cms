@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id          = $component->getId();
    $title       = $component->getProp('title');
    $description = $component->getProp('description');
    $icon        = $component->getProp('icon');
    // Record pages: a "← List" link; history.back() when the list is the previous entry keeps search and scroll.
    $back        = $component->getProp('back');
    // Record state next to the title: ['label' => …, 'tone' => success|warning|muted].
    $status      = $component->getProp('status');
    // Screen key of its Flute AI menu (Ai\Generators\AiGenerators); rendered before the other actions.
    $aiScreen    = $component->getProp('ai');
    // Docs path of the feature (`site/redirects`), opened in the admin's language.
    $docs        = $component->getProp('docs');
    $tag         = (int) $component->getProp('level', 1) === 2 ? 'h2' : 'h1';
@endphp
<header class="flute-ui-page-header" @if($id) data-flute-component="{{ $id }}" @endif>
    <div class="flute-ui-page-header__heading">
        <div class="flute-ui-page-header__copy">
            @if(is_array($back) && !empty($back['href']))
                <a class="flute-ui-page-header__back" href="{{ $back['href'] }}" data-history-back>
                    <x-icon path="sl.linear.alt-arrow-left" />{{ __((string) ($back['label'] ?? '')) }}
                </a>
            @endif
            @if($title)
                @if(is_array($status) && !empty($status['label']))<div class="flute-ui-page-header__titlerow">@endif
                <{{ $tag }} class="flute-ui-page-header__title">
                    @if($icon)
                        <span class="flute-ui-page-header__glyph" aria-hidden="true">
                            <x-icon :path="$icon" />
                        </span>
                    @endif
                    <span class="flute-ui-page-header__label">{{ __($title) }}</span>
                </{{ $tag }}>
                {{-- Outside the h1: the top-bar trail names a record by its h1 text. --}}
                @if(is_array($status) && !empty($status['label']))
                    <span class="flute-ui-page-header__status flute-ui-page-header__status--{{ $status['tone'] ?? 'muted' }}">{{ __((string) $status['label']) }}</span>
                </div>
                @endif
            @endif
            @if($description)
                <p class="flute-ui-page-header__description">{{ __($description) }}</p>
            @endif
        </div>
    </div>
    @if($component->getChildren() || $aiScreen || $docs)
        <div class="flute-ui-page-header__actions">
            @if($docs)
                <a class="flute-ui-button flute-ui-button--ghost flute-ui-page-header__docs" href="{{ \Flute\Admin\UI\Onboarding\Docs::url((string) $docs) }}" target="_blank" rel="noopener noreferrer">
                    <x-icon path="sl.linear.book" /><span class="flute-ui-button__label">{{ __('def.documentation') }}</span>
                </a>
            @endif
            @if($aiScreen)
                @include('admin::ui.schema.partials.ai-generate', ['screen' => $aiScreen])
            @endif
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    @endif
</header>
