@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Wizard outcome: heading, one status line (`tone` dot + `text`, optional `action`), `facts`, then the next actions as children.
    $tone   = (string) $component->getProp('tone', 'success'); // success|warning|danger
    $title  = (string) $component->getProp('title', '');
    $text   = $component->getProp('text');
    $action = $component->getProp('action');
    $facts  = (array) $component->getProp('facts', []);
@endphp
<div class="flute-wizard-done" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    <h1 class="flute-wizard-done__title" tabindex="-1" data-wizard-heading>{{ __($title) }}</h1>
    @if($text)
        <p class="flute-wizard-done__status">
            <span class="flute-dot flute-dot--{{ $tone }}" aria-hidden="true"></span>
            <span>
                {{ __((string) $text) }}
                @if(is_array($action) && !empty($action['href']))
                    <a class="flute-wizard-done__action" href="{{ $action['href'] }}">{{ __((string) ($action['label'] ?? '')) }}</a>
                @endif
            </span>
        </p>
    @endif
    @if($facts !== [])
        {!! $render(\Flute\Admin\UI\Schema\Component::make('fact-list')->props(['items' => $facts])) !!}
    @endif
    @if(count($component->getChildren()) > 0)
        <div class="flute-wizard-done__actions">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    @endif
</div>
