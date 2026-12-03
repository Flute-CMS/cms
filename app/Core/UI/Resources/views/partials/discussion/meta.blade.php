{{-- Who wrote a comment, in what standing and when. --}}
@php
    $comment = $item['comment'];
    $author = $item['author'];
@endphp
<div class="comments__meta">
    @if ($author !== null)
        <x-user-name :user="$author" :link="true" class="comments__author" />
    @else
        <span class="comments__author">@t('discussion.state.gone_author')</span>
    @endif
    @if ($item['isOwner'])
        <x-chip type="accent" :soft="true" size="sm">@t('discussion.mark.author')</x-chip>
    @endif
    @if ($item['isTeam'])
        <x-chip type="default" size="sm" icon="sl.linear.shield-check">@t('discussion.mark.team')</x-chip>
    @endif
    <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="comments__time" href="{{ url($item['url']) }}" aria-label="{{ __('discussion.permalink') }}"><x-relative-time :at="$comment->createdAt" /></a>
    @if ($comment->editedAt !== null)
        <span class="comments__note" title="{{ carbon($comment->editedAt)->isoFormat('LLL') }}">@t('discussion.state.edited')</span>
    @endif
    @if ($comment->pinnedAt !== null)
        <span class="comments__note comments__note--pin"><x-icon path="sl.linear.pin" aria-hidden="true" />@t('discussion.state.pinned')</span>
    @endif
    @if ($comment->status === 'pending')
        <x-chip type="warning" :soft="true" size="sm">@t('discussion.state.pending')</x-chip>
    @elseif ($comment->status === 'hidden')
        <x-chip type="default" :soft="true" size="sm" icon="sl.linear.eye-closed">@t('discussion.state.hidden')</x-chip>
    @endif
</div>
@if (($item['replyTo'] ?? null) !== null)
    <a class="comments__to" href="#comment-{{ $comment->replyToId }}"><x-icon path="sl.linear.reply" aria-hidden="true" />{{ __('discussion.reply_to', ['name' => '@' . $item['replyTo']->name]) }}</a>
@endif
