@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $title = (string) $component->getProp('title', __('def.nothing_found'));
    $desc  = $component->getProp('description');
    $icon  = $component->getProp('icon', 'sl.linear.inbox');
@endphp
<div class="flute-empty-state" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @if($icon)<span class="flute-empty-state__icon"><x-icon :path="$icon" /></span>@endif
    <p class="flute-empty-state__title">{{ __($title) }}</p>
    @if($desc)<p class="flute-empty-state__desc">{{ __($desc) }}</p>@endif
    @if(count($component->getChildren()) > 0)
        <div class="flute-empty-state__actions">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    @endif
</div>
