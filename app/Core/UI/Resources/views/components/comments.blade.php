@props(['type' => '', 'id' => '', 'limit' => null, 'order' => 'new', 'compact' => false])
@php
    $focus = (string) request()->input('comment', '');
    $reply = (string) request()->input('reply', '');
    $asked = request()->input('order');
    $thread = app(\Flute\Core\Discussion\Wire\ThreadView::class)->thread((string) $type, (string) $id, user()->getCurrentUser(), [
        'order' => is_string($asked) && $asked !== '' ? $asked : (string) $order,
        'reply' => ctype_digit($reply) ? (int) $reply : null,
        'limit' => $limit === null ? null : (int) $limit,
        'compact' => filter_var($compact, FILTER_VALIDATE_BOOLEAN),
        'focus' => ctype_digit($focus) ? (int) $focus : null,
    ]);
@endphp
@if ($thread !== null)
    <script defer src="@at('Core/UI/Resources/assets/kit/comments.js', true)" @nonce></script>
    @include('ui::partials.discussion.reactions-script')
    <div {{ $attributes->merge(['class' => 'comments-host']) }}>
        @include('ui::partials.discussion.thread', ['thread' => $thread])
    </div>
@endif
