{{-- One page of branches and the "show more" that loads the next one in its own place. --}}
@foreach ($thread['branches'] as $branch)
    @include('ui::partials.discussion.branch', ['branch' => $branch])
@endforeach
@if ($thread['cursor'] !== null)
    @php
        $more = url(route('wire.fragment')) . '?' . http_build_query([
            '_surface' => 'discussion', '_fragment' => 'list', 'type' => $thread['type'], 'id' => $thread['subject'],
            'order' => $thread['order'], 'limit' => $thread['limit'], 'cursor' => $thread['cursor'],
            'compact' => $thread['form'][0] === 'none' ? '1' : '0',
        ]);
    @endphp
    <div class="comments__more" id="{{ $thread['id'] }}-more">
        <button type="button" class="button button--sm button--tertiary" hx-get="{{ $more }}" hx-target="#{{ $thread['id'] }}-more"
            hx-swap="outerHTML" hx-select="unset" hx-disinherit="*" data-no-prefetch>{{ __('discussion.more_count', ['count' => min((int) $thread['limit'], max(1, (int) $thread['rest']))]) }}</button>
    </div>
@endif
