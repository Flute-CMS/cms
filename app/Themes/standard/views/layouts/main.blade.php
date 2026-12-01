<main id="main" class="main-animation" hx-history-elt>
    @includeWhen(!$isPartialRequest, 'flute::partials.loader')

    @stack('before-content')

    @if (isset($sections['before-content']))
        {!! $sections['before-content'] !!}
    @endif

    @include('flute::partials.breadcrumb')
    @include('flute::partials.flash')
    @include('flute::partials.widgets')

    @php
        $pageBlocks = page()->getBlocks();
        $hasContentWidget = false;
        if (!empty($pageBlocks)) {
            foreach ($pageBlocks as $block) {
                if ($block->getWidget() === 'Content') {
                    $hasContentWidget = true;
                    break;
                }
            }
        }
        // Also check if the global layout already rendered the Content widget
        if (!$hasContentWidget) {
            $hasContentWidget = page()->isGlobalContentRendered();
        }
    @endphp

    @if (!$hasContentWidget)
        @stack('content')

        @if (isset($sections['content']))
            {!! $sections['content'] !!}
        @endif
    @endif

    @include('flute::partials.no-widgets')
</main>

@stack('content-after')

@if (isset($sections['content-after']))
    {!! $sections['content-after'] !!}
@endif
