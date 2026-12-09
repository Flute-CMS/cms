<template id="richtext-editor-icons">
    <span data-icon="bold"><x-icon path="sl.linear.text-bold" /></span>
    <span data-icon="italic"><x-icon path="sl.linear.text-italic" /></span>
    <span data-icon="underline"><x-icon path="sl.linear.text-underline" /></span>
    <span data-icon="strikethrough"><x-icon path="sl.linear.text-cross" /></span>

    <span data-icon="heading"><x-icon path="sl.linear.text-bold-square" /></span>
    <span data-icon="heading-1"><x-icon path="sl.linear.text-bold-circle" /></span>
    <span data-icon="heading-2"><x-icon path="sl.linear.text-bold-square" /></span>
    <span data-icon="heading-3"><x-icon path="sl.linear.text-bold" /></span>
    <span data-icon="paragraph"><x-icon path="sl.linear.paragraph-spacing" /></span>

    <span data-icon="code"><x-icon path="sl.linear.code" /></span>
    <span data-icon="inline-code"><x-icon path="sl.linear.code" /></span>

    <span data-icon="quote"><x-icon path="sl.linear.chat-square" /></span>
    <span data-icon="horizontal-rule"><x-icon path="sl.linear.minus-circle" /></span>

    <span data-icon="unordered-list"><x-icon path="sl.linear.hamburger-menu" /></span>
    <span data-icon="ordered-list"><x-icon path="sl.linear.checklist" /></span>
    <span data-icon="task-list"><x-icon path="sl.linear.checklist" /></span>

    <span data-icon="link"><x-icon path="sl.linear.link" /></span>
    <span data-icon="unlink"><x-icon path="sl.linear.link-broken" /></span>
    <span data-icon="external-link"><x-icon path="sl.linear.square-arrow-right-up" /></span>

    <span data-icon="image"><x-icon path="sl.linear.gallery" /></span>
    <span data-icon="youtube"><x-icon path="si.brands.youtube" /></span>

    <span data-icon="ai"><x-icon path="flute.ai" /></span>

    <span data-icon="table"><x-icon path="sl.linear.widget-5" /></span>
    <span data-icon="add-col-after"><x-icon path="sl.linear.add-circle" /></span>
    <span data-icon="add-row-after"><x-icon path="sl.linear.add-circle" /></span>
    <span data-icon="delete-col"><x-icon path="sl.linear.close-circle" /></span>
    <span data-icon="delete-row"><x-icon path="sl.linear.close-circle" /></span>
    <span data-icon="merge-cells"><x-icon path="sl.linear.layers" /></span>

    <span data-icon="align-left"><x-icon path="sl.linear.align-left" /></span>
    <span data-icon="align-center"><x-icon path="sl.linear.align-horizontal-center" /></span>
    <span data-icon="align-right"><x-icon path="sl.linear.align-right" /></span>

    <span data-icon="highlight"><x-icon path="sl.linear.pen-new-square" /></span>
    <span data-icon="text-color"><x-icon path="sl.linear.palette" /></span>
    <span data-icon="superscript"><x-icon path="sl.linear.text" /></span>
    <span data-icon="subscript"><x-icon path="sl.linear.text" /></span>
    <span data-icon="translation"><x-icon path="sl.linear.global" /></span>
    <span data-icon="clear"><x-icon path="sl.linear.eraser" /></span>

    <span data-icon="fullscreen"><x-icon path="sl.linear.maximize-square" /></span>
    <span data-icon="exit-fullscreen"><x-icon path="sl.linear.minimize-square" /></span>
    <span data-icon="chevron-down"><x-icon path="sl.linear.alt-arrow-down" /></span>
    <span data-icon="undo"><x-icon path="sl.linear.restart" /></span>
    <span data-icon="redo"><x-icon path="sl.linear.refresh" /></span>
    <span data-icon="trash"><x-icon path="sl.linear.trash-bin-trash" /></span>
    <span data-icon="pencil"><x-icon path="sl.linear.pen-2" /></span>
    <span data-icon="variable"><x-icon path="sl.linear.code-square" /></span>
    <span data-icon="eye"><x-icon path="sl.linear.eye" /></span>
    <span data-icon="more"><x-icon path="sl.linear.menu-dots" /></span>
    <span data-icon="button"><x-icon path="sl.linear.cursor-square" /></span>
    <span data-icon="ai-improve"><x-icon path="sl.linear.magic-stick-3" /></span>
    <span data-icon="ai-fix"><x-icon path="sl.linear.check-read" /></span>
    <span data-icon="ai-shorten"><x-icon path="sl.linear.minimize" /></span>
    <span data-icon="ai-expand"><x-icon path="sl.linear.maximize" /></span>
    <span data-icon="ai-continue"><x-icon path="sl.linear.pen-new-round" /></span>
    <span data-icon="ai-tone"><x-icon path="sl.linear.chat-round-line" /></span>
    <span data-icon="ai-translate"><x-icon path="sl.linear.global" /></span>
    <span data-icon="ai-ask"><x-icon path="sl.linear.arrow-right" /></span>
    <span data-icon="ai-again"><x-icon path="sl.linear.refresh" /></span>
    <span data-icon="ai-chevron"><x-icon path="sl.linear.alt-arrow-right" /></span>
</template>

@php
    $_ek = [
        'bold',
        'italic',
        'underline',
        'strikethrough',
        'heading',
        'heading_1',
        'heading_2',
        'heading_3',
        'paragraph',
        'code',
        'inline_code',
        'quote',
        'unordered_list',
        'ordered_list',
        'task_list',
        'horizontal_rule',
        'link',
        'image',
        'table',
        'fullscreen',
        'clear',
        'highlight',
        'youtube',
        'undo',
        'redo',
        'superscript',
        'subscript',
        'text_color',
        'bg_color',
        'custom_color',
        'reset_color',
        'align',
        'align_left',
        'align_center',
        'align_right',
        'left',
        'center',
        'right',
        'edit',
        'open',
        'remove',
        'small',
        'medium',
        'full_width',
        'float_left',
        'float_right',
        'alt_text',
        'delete',
        'add_column',
        'add_row',
        'delete_column',
        'delete_row',
        'merge_cells',
        'delete_table',
        'insert_table',
        'edit_table',
        'video_url',
        'insert',
        'cancel',
        'apply',
        'save',
        'title',
        'link_title',
        'open_in_new_tab',
        'image_alt_text',
        'describe_image',
        'insert_image',
        'create_link',
        'words',
        'kit.toolbar',
        'chars',
        'toggle_header_row',
        'toggle_header_col',
        'insert_left',
        'insert_right',
        'insert_above',
        'insert_below',
        'ai',
        'ai_improve',
        'ai_fix',
        'ai_shorten',
        'ai_expand',
        'ai_continue',
        'ai_formal',
        'ai_friendly',
        'ai_casual',
        'ai_bold',
        'ai_translate',
        'ai_translate_to',
        'ai_custom',
        'ai_custom_ph',
        'ai_write_ph',
        'ai_write_hint',
        'ai_group_edit',
        'ai_group_write',
        'ai_working',
        'ai_error',
        'ai_err_quota',
        'ai_err_network',
        'ai_err_empty',
        'ai_err_off',
        'ai_apply',
        'ai_insert',
        'ai_insert_below',
        'ai_again',
        'ai_retry',
        'ai_discard',
        'ai_selection',
        'ai_whole',
        'ai_stop',
        'ai_stopped',
        'ai_tip',
        'ai_fill_langs',
        'ai_tone',
        'ai_humanize',
        'ai_humanize_hint',
        'ai_key_pick',
        'ai_key_run',
        'ai_key_close',
        'variable',
        'var_search',
        'var_none',
        'var_example',
        'var_preview',
        'var_unknown',
        'var_unknown_list',
        'more',
        'button',
        'button_text',
        'button_link',
        'button_link_hint',
        'button_done',
        'button_remove',
        'button_edit',
    ];
    $_ei = [];
    foreach ($_ek as $_k) {
        $_v = __('editor.' . $_k);
        if ($_v !== 'editor.' . $_k) {
            $_ei[$_k] = $_v;
        }
    }
@endphp
<script @nonce>
    window.FluteRichText = window.FluteRichText || {};
    window.FluteRichText.i18n = {!! json_encode($_ei, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    window.FluteRichText.locales = {!! json_encode(array_map(static fn (string $l): array => ['code' => $l, 'name' => __('langs.' . $l)], \Flute\Core\Localization\LocaleText::locales()), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>


<template id="tiptap-modal-link-tpl">
    <div class="modal modal--sm" role="dialog" aria-hidden="true" data-a11y-dialog>
        <div class="modal__overlay" tabindex="-1" data-a11y-dialog-hide></div>
        <div class="modal__container" role="document">
            <header class="modal__header">
                <h4 class="modal__title">{{ __('editor.link') }}</h4>
                <button class="modal__close" aria-label="{{ __('def.close') }}" data-a11y-dialog-hide></button>
            </header>
            <div class="modal__content">
                <div class="form__group">
                    <label class="form__label">URL</label>
                    <div class="input__field-container">
                        <input type="url" class="input__field" data-field="url" placeholder="https://...">
                    </div>
                </div>
                <div class="form__group">
                    <label class="form__label">{{ __('editor.title') }}</label>
                    <div class="input__field-container">
                        <input type="text" class="input__field" data-field="title"
                            placeholder="{{ __('editor.link_title') }}">
                    </div>
                </div>
                <div class="form__group">
                    <input type="checkbox" class="checkbox__field" data-field="blank">
                    <label class="checkbox__label">{{ __('editor.open_in_new_tab') }}</label>
                </div>
            </div>
            <footer class="modal__footer">
                <button type="button" class="btn btn-error btn-small w-100"
                    data-modal-action="unlink">{{ __('editor.remove') }}</button>
                <button type="button" class="btn btn-outline-primary btn-small w-100"
                    data-modal-action="cancel">{{ __('editor.cancel') }}</button>
                <button type="button" class="btn btn-primary btn-small w-100"
                    data-modal-action="apply">{{ __('editor.apply') }}</button>
            </footer>
        </div>
    </div>
</template>

<template id="tiptap-modal-table-tpl">
    <div class="modal modal--sm" role="dialog" aria-hidden="true" data-a11y-dialog>
        <div class="modal__overlay" tabindex="-1" data-a11y-dialog-hide></div>
        <div class="modal__container" role="document">
            <header class="modal__header">
                <h4 class="modal__title">{{ __('editor.insert_table') }}</h4>
                <button class="modal__close" aria-label="{{ __('def.close') }}" data-a11y-dialog-hide></button>
            </header>
            <div class="modal__content">
                <div>
                    <div class="table-grid-picker"></div>
                    <div class="table-grid-label">0 &times; 0</div>
                </div>
            </div>
        </div>
    </div>
</template>

<template id="tiptap-modal-youtube-tpl">
    <div class="modal modal--sm" role="dialog" aria-hidden="true" data-a11y-dialog>
        <div class="modal__overlay" tabindex="-1" data-a11y-dialog-hide></div>
        <div class="modal__container" role="document">
            <header class="modal__header">
                <h4 class="modal__title">{{ __('editor.youtube') }}</h4>
                <button class="modal__close" aria-label="{{ __('def.close') }}" data-a11y-dialog-hide></button>
            </header>
            <div class="modal__content">
                <div class="form__group">
                    <label class="form__label">{{ __('editor.video_url') }}</label>
                    <div class="input__field-container">
                        <input type="url" class="input__field" data-field="url"
                            placeholder="https://youtube.com/watch?v=...">
                    </div>
                </div>
            </div>
            <footer class="modal__footer">
                <button type="button" class="btn btn-outline-primary btn-small w-100"
                    data-modal-action="cancel">{{ __('editor.cancel') }}</button>
                <button type="button" class="btn btn-primary btn-small w-100"
                    data-modal-action="insert">{{ __('editor.insert') }}</button>
            </footer>
        </div>
    </div>
</template>

<template id="tiptap-modal-image-alt-tpl">
    <div class="modal modal--sm" role="dialog" aria-hidden="true" data-a11y-dialog>
        <div class="modal__overlay" tabindex="-1" data-a11y-dialog-hide></div>
        <div class="modal__container" role="document">
            <header class="modal__header">
                <h4 class="modal__title">{{ __('editor.image_alt_text') }}</h4>
                <button class="modal__close" aria-label="{{ __('def.close') }}" data-a11y-dialog-hide></button>
            </header>
            <div class="modal__content">
                <div class="form__group">
                    <label class="form__label">{{ __('editor.alt_text') }}</label>
                    <div class="input__field-container">
                        <input type="text" class="input__field" data-field="alt"
                            placeholder="{{ __('editor.describe_image') }}">
                    </div>
                </div>
            </div>
            <footer class="modal__footer">
                <button type="button" class="btn btn-outline-primary btn-small w-100"
                    data-modal-action="cancel">{{ __('editor.cancel') }}</button>
                <button type="button" class="btn btn-primary btn-small w-100"
                    data-modal-action="save">{{ __('editor.save') }}</button>
            </footer>
        </div>
    </div>
</template>
