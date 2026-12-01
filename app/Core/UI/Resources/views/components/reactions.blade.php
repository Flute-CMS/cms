@props(['type' => '', 'id' => ''])
@php
    $row = app(\Flute\Core\Discussion\Wire\ReactionStrip::class)->of((string) $type, (string) $id, user()->getCurrentUser());
@endphp
@if ($row !== null)
    <div {{ $attributes->merge(['class' => 'reactions-host']) }}>
        @include('ui::partials.discussion.reactions', ['row' => $row])
    </div>
@endif
