{{-- $thread = Discussion\Wire\ThreadView::thread(); also the whole answer to posting, pinning and reordering. --}}
@php
    $base = ['type' => $thread['type'], 'id' => $thread['subject'], 'limit' => $thread['limit'], 'compact' => $thread['form'][0] === 'none' ? '1' : '0'];
    $address = static fn (string $fragment, array $extra): string => url(route('wire.fragment')) . '?' . http_build_query(['_surface' => 'discussion', '_fragment' => $fragment] + $base + $extra);
    $page = explode('#', (string) $thread['url'], 2)[0];
    $ordered = static fn (string $order): string => url($page . (str_contains($page, '?') ? '&' : '?') . 'order=' . $order);
@endphp
<section class="comments" id="{{ $thread['id'] }}" aria-labelledby="{{ $thread['id'] }}-title"
    data-wire-surface="discussion" data-wire-fragment="{{ $thread['id'] }}">
    <header class="comments__head">
        <h2 class="comments__title" id="{{ $thread['id'] }}-title">@t('discussion.title')
            @include('ui::partials.discussion.count', ['id' => $thread['id'], 'total' => $thread['total']])</h2>
        @if ($thread['total'] > 1)
            <nav class="comments__sort" aria-label="{{ __('discussion.order.label') }}">
                @foreach ($thread['orders'] as $order)
                    <a class="comments__sort-item" href="{{ $ordered($order) }}#{{ $thread['id'] }}" rel="nofollow"
                        @if ($thread['order'] === $order) aria-current="true" @endif
                        hx-get="{{ $address('thread', ['order' => $order]) }}" hx-target="#{{ $thread['id'] }}" hx-swap="outerHTML" hx-select="unset" hx-disinherit="*"
                        hx-push-url="{{ $ordered($order) }}" data-no-prefetch>@t('discussion.order.' . $order)</a>
                @endforeach
            </nav>
        @endif
    </header>

    @include('ui::partials.discussion.composer', ['thread' => $thread])

    <div class="comments__list">
        @include('ui::partials.discussion.page', ['thread' => $thread])
    </div>
    <p class="comments__empty"><x-icon path="sl.linear.dialog" aria-hidden="true" />{{ __($thread['form'][0] === 'open' ? 'discussion.empty_write' : 'discussion.empty') }}</p>
</section>
