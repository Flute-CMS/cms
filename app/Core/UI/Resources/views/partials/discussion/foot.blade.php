{{-- The row under a comment: reactions, reply, menu. --}}
@php
    $comment = $item['comment'];
    $slot = '#comment-branch-' . ($comment->parentId ?? $comment->id) . ' .comments__reply-slot';
    $replyForm = url(route('wire.fragment')) . '?' . http_build_query(['_surface' => 'discussion', '_fragment' => 'reply', 'comment_id' => $comment->id]);
@endphp
<div class="comments__foot">
    @if ($item['reactions'] !== null)
        @include('ui::partials.discussion.reactions', ['row' => $item['reactions']])
    @endif
    @if ($item['canReply'])
        <a class="comments__act" href="{{ url($item['replyUrl']) }}" rel="nofollow" hx-get="{{ $replyForm }}" hx-target="{{ $slot }}" hx-swap="innerHTML"
            hx-select="unset" hx-disinherit="*" hx-push-url="false" data-no-prefetch><x-icon path="sl.linear.reply" aria-hidden="true" />@t('discussion.form.reply')</a>
    @elseif ($item['askLogin'] && config('auth.only_modal'))
        <button type="button" class="comments__act" data-modal-open="auth-modal"><x-icon path="sl.linear.reply" aria-hidden="true" />@t('discussion.form.reply')</button>
    @elseif ($item['askLogin'])
        <a class="comments__act" href="{{ url('/login') }}"><x-icon path="sl.linear.reply" aria-hidden="true" />@t('discussion.form.reply')</a>
    @endif
    <x-dropdown :id="'comment-menu-' . $comment->id" :label="__('discussion.menu')" icon="sl.linear.menu-dots" placement="bottom-end"
        class="button--ghost button--sm comments__menu">
        <button type="button" class="menu-item menu-item--default" role="menuitem" data-copy-value="{{ url($item['url']) }}"
            data-comment-copied="{{ __('discussion.copied') }}"><x-icon path="sl.linear.link" aria-hidden="true" /><span>@t('discussion.copy_link')</span></button>
        @foreach ($item['actions'] as $entry)
            @include('ui::partials.quick-action', [
                'action' => $entry['action'], 'surface' => $entry['surface'], 'params' => $entry['params'],
                'class' => 'menu-item menu-item--' . ($entry['action']->variant === 'danger' ? 'danger' : 'default'),
                'role' => 'menuitem',
            ])
        @endforeach
    </x-dropdown>
</div>
