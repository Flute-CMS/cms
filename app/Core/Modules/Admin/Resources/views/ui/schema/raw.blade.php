@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // `html` is trusted markup the page assembled server-side; `text` is escaped.
    $html = $component->getProp('html');
    $text = $component->getProp('text');
@endphp
@if($html !== null)
    {!! $html !!}
@elseif($text !== null)
    {{ $text }}
@endif
