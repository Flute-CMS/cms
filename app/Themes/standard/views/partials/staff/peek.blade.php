{{-- Body of the header moderation button: what waits first, links only. --}}
<div class="staff-peek__head">
    <span class="staff-peek__title">{{ $hasSources ? ($waiting > 0 ? __('staff.waiting', ['count' => $waiting]) : __('staff.inbox.empty_title')) : __('staff.title') }}</span>
    <a class="link" href="{{ url('staff') }}">@t('staff.peek.open')</a>
</div>
@php($withFaces = $faces !== [])
@if ($mine !== [])
    <p class="staff-peek__group">@t('staff.claim.peek')</p>
    <ul class="staff-rows">
        @foreach ($mine as $entry)
            @include('flute::partials.staff.row', [
                'title' => $entry['item']->title,
                'face' => $withFaces ? ($faces[$entry['item']->playerId ?? 0] ?? false) : null,
                'plain' => true,
                'due' => $entry['item']->dueAt,
                'href' => url('staff') . '?' . http_build_query(['view' => 'mine', 'source' => $entry['source']->key(), 'item' => $entry['item']->id]),
                'current' => false,
                'at' => $entry['item']->at,
                'aside' => null,
                'meta' => implode(' · ', array_filter([__($entry['source']->label()), $entry['item']->object])),
                'urgent' => $entry['item']->urgent,
                'state' => $entry['item']->state,
                'tone' => $entry['item']->tone,
            ])
        @endforeach
    </ul>
    @if ($entries !== [])
        <p class="staff-peek__group">@t('staff.views.queue')</p>
    @endif
@endif
@if ($entries !== [])
    <ul class="staff-rows">
        @foreach ($entries as $entry)
            @include('flute::partials.staff.row', [
                'title' => $entry['item']->title,
                'face' => $withFaces ? ($faces[$entry['item']->playerId ?? 0] ?? false) : null,
                'plain' => true,
                'due' => $entry['item']->dueAt,
                'href' => url('staff') . '?' . http_build_query(['view' => 'queue', 'source' => $entry['source']->key(), 'item' => $entry['item']->id]),
                'current' => false,
                'at' => $entry['item']->at,
                'aside' => null,
                'meta' => implode(' · ', array_filter([__($entry['source']->label()), $entry['item']->object])),
                'urgent' => $entry['item']->urgent,
                'state' => $entry['item']->state,
                'tone' => $entry['item']->tone,
            ])
        @endforeach
    </ul>
@elseif ($hasSources && $mine === [])
    <div class="staff-peek__state">
        <p class="staff__note">@t('staff.inbox.empty_text')</p>
    </div>
@endif
<div class="staff-peek__foot">
    <a class="link" href="{{ url('staff') . '?view=online' }}">{{ __('staff.peek.online', ['count' => $online]) }}</a>
</div>
