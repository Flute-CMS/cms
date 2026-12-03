@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $id = $component->getId();
@endphp
<div class="flute-surface-slot" data-surface-content @if($id) data-flute-component="{{ $id }}" @endif></div>
