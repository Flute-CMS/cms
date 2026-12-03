{{-- One comment: $item from Discussion\Wire\ThreadView; $threaded = replies hang under it. --}}
@php
    /** @var \Flute\Core\Database\Entities\Comment $comment */
    $comment = $item['comment'];
    $author = $item['author'];
    $reply = $comment->parentId !== null;
    $class = 'comments__item' . ($reply ? ' comments__item--reply' : '');
@endphp
@if ($comment->deletedAt !== null)
    <div class="{{ $class }} comments__item--gone" id="comment-{{ $comment->id }}">
        <div class="comments__aside">
            <span class="comments__ghost" aria-hidden="true"><x-icon path="sl.linear.trash-bin-minimalistic" /></span>
            @if ($threaded)<span class="comments__line" aria-hidden="true"></span>@endif
        </div>
        <div class="comments__body"><p class="comments__gone">@t('discussion.state.deleted')</p></div>
    </div>
@else
    <div class="{{ $class }}" id="comment-{{ $comment->id }}" @if ($comment->status !== 'published') data-state="{{ $comment->status }}" @endif @if ($item['fresh']) data-fresh @endif>
        <div class="comments__aside">
            <x-avatar :size="$reply ? 'sm' : null" :src="$author?->getAvatarUrl()" alt="" class="comments__avatar"
                :fallback="mb_strtoupper(mb_substr((string) ($author?->name ?? '?'), 0, 1))" />
            @if ($threaded)<span class="comments__line" aria-hidden="true"></span>@endif
        </div>
        <div class="comments__body">
            @include('ui::partials.discussion.meta', ['item' => $item])
            <x-typography-prose @class(['comments__text', 'comments__text--jumbo' => $item['jumbo'] ?? false])>{!! $item['html'] !!}</x-typography-prose>
            @include('ui::partials.discussion.foot', ['item' => $item])
        </div>
    </div>
@endif
