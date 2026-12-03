{{-- A top-level comment with its replies; redrawn alone after an action on any comment in it. --}}
@php
    $top = $branch['top']['comment'];
    $count = count($branch['replies']);
    $form = $branch['replyForm'] ?? null;
@endphp
<article class="comments__branch" id="comment-branch-{{ $top->id }}">
    @include('ui::partials.discussion.item', ['item' => $branch['top'], 'threaded' => $count > 0])
    @if ($count > 0)
        <details class="comments__thread" open>
            <summary class="comments__toggle">
                <x-icon path="sl.linear.alt-arrow-down" aria-hidden="true" />
                <span class="comments__toggle-hide">{{ __('discussion.replies.hide', ['count' => $count]) }}</span>
                <span class="comments__toggle-show">{{ __('discussion.replies.show', ['count' => $count]) }}</span>
            </summary>
            <div class="comments__replies">
                @foreach ($branch['replies'] as $reply)
                    @include('ui::partials.discussion.item', ['item' => $reply, 'threaded' => false])
                @endforeach
            </div>
        </details>
    @endif
    @if ($branch['canReply'])
        <div class="comments__reply-slot">@if ($form !== null)@include('ui::partials.discussion.form', [
            'mode' => 'reply', 'field' => 'reply_' . $top->id, 'to' => $form['to'], 'cancel' => true,
            'hidden' => ['type' => $form['type'], 'id' => $form['subject'], 'parent_id' => $form['parent']],
        ])@endif</div>
    @endif
</article>
