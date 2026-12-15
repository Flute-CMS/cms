@props(['name' => 'text', 'value' => '', 'rows' => 4, 'placeholder' => '', 'label' => null, 'maxlength' => null, 'error' => null, 'uploads' => true, 'mentions' => true, 'scope' => '', 'context' => '', 'emoji' => false, 'composer' => false])
@php
    $uid = 'editor-' . substr(md5((string) $name), 0, 8) . '-' . random_int(1, PHP_INT_MAX);
    $text = __('editor.kit.sample_text');
    $tools = [
        ['bold', 'sl.linear.text-bold', '**', '**', $text, false],
        ['link', 'sl.linear.link', '[', '](' . __('editor.kit.sample_link') . ')', $text, false],
        ['list', 'sl.linear.list', '- ', '', $text, true],
        ['quote', 'tb.outline.quote', ':::quote ' . __('editor.kit.sample_author') . "\n", "\n:::", $text, true],
        ['spoiler', 'sl.linear.eye-closed', ':::spoiler ' . __('editor.kit.sample_title') . "\n", "\n:::", $text, true],
        ['note', 'sl.linear.info-circle', ":::note\n", "\n:::", $text, true],
    ];
    // Pictures and `@login` hints (the textarea's own) need an account: a guest's form stays a plain text field.
    // A scope (a module's own key) and its context go with every upload, signed: the module's policy rules both.
    // An editor without a scope takes no pictures.
    $viewer = user()->getCurrentUser();
    $signedIn = $viewer !== null;
    $scope = (string) $scope;
    $context = (string) $context;
    $uploads = $signedIn && filter_var($uploads, FILTER_VALIDATE_BOOLEAN) && \Flute\Core\Markdown\EditorUploads::allows($viewer, $scope, $context);
    $uploadUrl = $uploads ? route('editor.upload', ['scope' => $scope, 'context' => $context, 'sig' => \Flute\Core\Markdown\EditorUploads::signature($viewer, $scope, $context)]) : '';
    $mentions = $signedIn && filter_var($mentions, FILTER_VALIDATE_BOOLEAN);
    $emoji = $signedIn && filter_var($emoji, FILTER_VALIDATE_BOOLEAN) && (config('discussion.editor.emoji', true) || config('discussion.editor.stickers', true));
    // A composer is one filled field: its tools and the caller's `footer` (counter, send) sit in a row under the text.
    $composer = filter_var($composer, FILTER_VALIDATE_BOOLEAN);
    $tool = $composer ? 'editor__tool composer__tool' : 'editor__tool';
@endphp
<div {{ $attributes->only('class')->merge(['class' => $composer ? 'editor composer' : 'editor']) }} data-editor data-mode="write"
    @if ($uploads) data-editor-upload-url="{{ $uploadUrl }}" data-editor-upload-max="{{ \Flute\Core\Markdown\EditorUploads::maxMb() }}" data-editor-uploading="{{ __('editor.kit.uploading') }}" data-editor-too-big="{{ __('editor.kit.upload_too_big', ['mb' => \Flute\Core\Markdown\EditorUploads::maxMb()]) }}" @endif>
    <div @class(['editor__bar', 'composer__bar' => $composer])>
        <x-toolbar @class(['editor__tools', 'composer__tools' => $composer]) aria-label="{{ __('editor.kit.toolbar') }}">
            @foreach ($tools as [$key, $icon, $before, $after, $sample, $block])
                <button type="button" class="{{ $tool }}" data-tooltip="{{ __('editor.kit.' . $key) }}" aria-label="{{ __('editor.kit.' . $key) }}"
                    data-editor-insert @if ($composer) data-format @endif data-before="{{ $before }}" data-after="{{ $after }}" data-sample="{{ $sample }}" @if ($block) data-block @endif><x-icon :path="$icon" aria-hidden="true" /></button>
            @endforeach
            @if ($uploads)
                <button type="button" class="{{ $tool }}" data-tooltip="{{ __('editor.kit.upload') }}" aria-label="{{ __('editor.kit.upload') }}" data-editor-pick><x-icon path="sl.linear.gallery" aria-hidden="true" /></button>
                <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden data-editor-file tabindex="-1">
            @endif
            @if ($emoji)
                <button type="button" class="{{ $tool }}" data-tooltip="{{ __('editor.kit.emoji') }}" aria-label="{{ __('editor.kit.emoji') }}" data-dropdown-open="{{ $uid }}-emoji"
                    aria-expanded="false" aria-controls="{{ $uid }}-emoji"><x-icon path="sl.linear.smile-circle" aria-hidden="true" /></button>
            @endif
        </x-toolbar>
        @if ($emoji)
            @include('ui::partials.discussion.reactions-script')
            <div id="{{ $uid }}-emoji" class="dropdown__popover" data-dropdown="{{ $uid }}-emoji" data-dropdown-placement="bottom-start" role="dialog" aria-label="{{ __('editor.kit.emoji') }}" hidden>
                <div class="dropdown__menu reactions__picker reactions__picker--open" data-slot="dropdown-menu" data-picker-for="{{ $uid }}-input">
                    <div class="reactions__more" data-picker-src="{{ \Flute\Core\Discussion\Wire\EmojiPicker::address(\Flute\Core\Discussion\Wire\EmojiPicker::INSERT) }}" aria-busy="true">
                        <span class="spinner spinner--sm" aria-hidden="true"></span>
                    </div>
                </div>
            </div>
        @endif
        <div class="editor__modes">
            <button type="button" class="editor__mode" data-editor-mode="write" aria-pressed="true">@t('editor.kit.write')</button>
            <button type="button" class="editor__mode" data-editor-mode="preview" aria-pressed="false" data-wire-surface="editor"
                data-wire-action="preview" data-wire-param-field="{{ $name }}" data-wire-param-target="{{ $uid }}" @if ($emoji) data-wire-param-comment="1" @endif>@t('editor.kit.preview')</button>
        </div>
        @if ($composer)
            {{ $footer ?? '' }}
        @endif
    </div>
    <x-fields.textarea :name="$name" :value="$value" :rows="$rows" :fullWidth="true" :error="$error" id="{{ $uid }}-input"
        placeholder="{{ $placeholder }}" aria-label="{{ $label ?: $placeholder }}" :maxlength="$maxlength" :mentions="$mentions" {{ $attributes->except('class') }} />
    <div id="{{ $uid }}" class="editor__preview typography-prose"></div>
</div>
