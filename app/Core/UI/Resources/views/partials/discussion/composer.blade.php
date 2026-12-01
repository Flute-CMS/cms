{{-- What stands in the place of the form: the form itself, or why the viewer has none. --}}
@php
    $state = $thread['form'][0];
    $viewer = $state === 'open' ? $thread['viewer'] : null;
    $glyph = ['guest' => 'sl.linear.chat-round-dots', 'closed' => 'sl.linear.lock', 'restricted' => 'sl.linear.forbidden-circle'][$state] ?? null;
@endphp
@if ($viewer !== null)
    <div class="comments__composer">
        <x-avatar :src="$viewer->getAvatarUrl()" alt="" class="comments__avatar"
            :fallback="mb_strtoupper(mb_substr((string) $viewer->name, 0, 1))" />
        @include('ui::partials.discussion.form', ['mode' => 'post', 'field' => 'body_' . substr($thread['id'], -12), 'hidden' => ['type' => $thread['type'], 'id' => $thread['subject'], 'order' => $thread['order']]])
    </div>
@elseif ($glyph !== null)
    <div class="comments__composer comments__composer--stub" @if ($state !== 'guest') role="status" @endif>
        <span class="comments__glyph" aria-hidden="true"><x-icon :path="$glyph" /></span>
        <div class="comments__stub">
            <div class="comments__stub-text">
                <strong>@t('discussion.form.' . $state)</strong>
                @if ($state === 'restricted')
                    <span>{{ $thread['form'][1] }}</span>
                @elseif ($state === 'closed')
                    <span>{{ $thread['form'][1] ?? __('discussion.form.closed_hint') }}</span>
                @endif
            </div>
            @if ($state === 'guest' && config('auth.only_modal'))
                <x-button type="primary" size="small" htmlType="button" data-modal-open="auth-modal">{{ __('discussion.form.login') }}</x-button>
            @elseif ($state === 'guest')
                <x-button type="primary" size="small" href="{{ url('/login') }}">{{ __('discussion.form.login') }}</x-button>
            @endif
        </div>
    </div>
@endif
