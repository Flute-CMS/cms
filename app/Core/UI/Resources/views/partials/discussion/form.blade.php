{{-- The comment form: $mode = post | reply | edit, $field = the text field's name (unique per form on the page). --}}
@php
    $action = $mode === 'edit' ? 'edit' : 'post';
    $modal = \Flute\Core\Surfaces\QuickActionSurface::MODAL;
    $max = (int) config('discussion.max_length', 4000);
    $length = mb_strlen((string) ($value ?? ''));
    $placeholder = match (true) {
        $mode === 'reply' && ($to ?? null) !== null => __('discussion.form.reply_to_placeholder', ['name' => $to]),
        $mode === 'reply' => __('discussion.form.reply_placeholder'),
        default => __('discussion.form.placeholder'),
    };
@endphp
<form class="comments__form comments__form--{{ $mode }}" method="post" novalidate yoyo:ignore data-comment-form data-max="{{ $max }}"
    data-too-long="{{ __('discussion.errors.too_long', ['max' => $max]) }}"
    action="{{ url(route('wire.action')) }}?_surface=discussion&_action={{ $action }}" data-wire-surface="discussion" data-wire-action="{{ $action }}">
    <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
    @if ($mode !== 'edit')
        <input type="hidden" name="field" value="{{ $field }}">
    @endif
    @foreach ($hidden as $key => $hiddenValue)
        <input type="hidden" name="{{ $key }}" value="{{ $hiddenValue }}">
    @endforeach
    @if ($mode === 'edit')
        <x-typography variant="h4" as="h2" id="{{ $modal }}-title">@t('discussion.form.edit_title')</x-typography>
    @endif
    {{-- No maxlength: the browser would cut the text silently; the counter and the server say it is too long. --}}
    <x-markdown-editor :name="$field" :scope="\Flute\Core\Markdown\EditorUploads::DISCUSSION" :value="$value ?? ''" :rows="1" :placeholder="$placeholder" :emoji="true" :composer="true"
        :label="$mode === 'edit' ? __('discussion.form.edit_title') : $placeholder">
        <x-slot:footer>
            <span class="composer__counter" data-comment-counter aria-live="polite" @if ($length < $max * 0.9) hidden @endif>{{ $length }} / {{ $max }}</span>
            @if ($mode === 'edit')
                <x-button type="tertiary" size="small" htmlType="button" data-modal-close="{{ $modal }}">{{ __('def.cancel') }}</x-button>
            @elseif ($cancel ?? false)
                <x-button type="tertiary" size="small" htmlType="button" data-comment-cancel>{{ __('def.cancel') }}</x-button>
            @endif
            <x-button type="primary" size="small" :submit="true">{{ __($mode === 'edit' ? 'discussion.form.save' : ($mode === 'reply' ? 'discussion.form.reply' : 'discussion.form.send')) }}</x-button>
        </x-slot:footer>
    </x-markdown-editor>
</form>
