<template id="richtext-editor-icons">
    <span data-icon="bold"><x-icon path="sl.linear.text-bold" /></span>
    <span data-icon="italic"><x-icon path="sl.linear.text-italic" /></span>
    <span data-icon="underline"><x-icon path="sl.linear.text-underline" /></span>
    <span data-icon="strikethrough"><x-icon path="sl.linear.text-cross" /></span>

    <span data-icon="heading"><x-icon path="tb.outline.heading" /></span>
    <span data-icon="heading-1"><x-icon path="tb.outline.h-1" /></span>
    <span data-icon="heading-2"><x-icon path="tb.outline.h-2" /></span>
    <span data-icon="heading-3"><x-icon path="tb.outline.h-3" /></span>
    <span data-icon="paragraph"><x-icon path="tb.outline.pilcrow" /></span>

    <span data-icon="code"><x-icon path="sl.linear.code" /></span>
    <span data-icon="inline-code"><x-icon path="sl.linear.code" /></span>

    <span data-icon="quote"><x-icon path="tb.outline.quote" /></span>
    <span data-icon="horizontal-rule"><x-icon path="tb.outline.minus" /></span>

    <span data-icon="unordered-list"><x-icon path="sl.linear.list" /></span>
    <span data-icon="ordered-list"><x-icon path="tb.outline.list-numbers" /></span>
    <span data-icon="task-list"><x-icon path="sl.linear.checklist-minimalistic" /></span>

    <span data-icon="link"><x-icon path="sl.linear.link" /></span>
    <span data-icon="unlink"><x-icon path="sl.linear.link-broken" /></span>
    <span data-icon="external-link"><x-icon path="sl.linear.square-arrow-right-up" /></span>

    <span data-icon="image"><x-icon path="sl.linear.gallery" /></span>
    <span data-icon="youtube"><x-icon path="si.brands.youtube" /></span>

    <span data-icon="table"><x-icon path="tb.outline.table" /></span>
    <span data-icon="add-col-after"><x-icon path="tb.outline.plus" /></span>
    <span data-icon="add-row-after"><x-icon path="tb.outline.plus" /></span>
    <span data-icon="delete-col"><x-icon path="tb.outline.x" /></span>
    <span data-icon="delete-row"><x-icon path="tb.outline.x" /></span>
    <span data-icon="merge-cells"><x-icon path="sl.linear.layers" /></span>

    <span data-icon="align-left"><x-icon path="tb.outline.align-left" /></span>
    <span data-icon="align-center"><x-icon path="tb.outline.align-center" /></span>
    <span data-icon="align-right"><x-icon path="tb.outline.align-right" /></span>

    <span data-icon="highlight"><x-icon path="tb.outline.highlight" /></span>
    <span data-icon="text-color"><x-icon path="sl.linear.palette" /></span>
    <span data-icon="superscript"><x-icon path="tb.outline.superscript" /></span>
    <span data-icon="subscript"><x-icon path="tb.outline.subscript" /></span>
    <span data-icon="translation"><x-icon path="tb.outline.language" /></span>
    <span data-icon="clear"><x-icon path="sl.linear.eraser" /></span>

    <span data-icon="fullscreen"><x-icon path="sl.linear.maximize" /></span>
    <span data-icon="exit-fullscreen"><x-icon path="sl.linear.minimize" /></span>
    <span data-icon="chevron-down"><x-icon path="sl.linear.alt-arrow-down" /></span>
    <span data-icon="undo"><x-icon path="sl.linear.undo-left-round" /></span>
    <span data-icon="redo"><x-icon path="sl.linear.restart" /></span>
    <span data-icon="trash"><x-icon path="sl.linear.trash-bin-minimalistic" /></span>
    <span data-icon="pencil"><x-icon path="sl.linear.pen" /></span>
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
</script>


<template id="tiptap-modal-link-tpl">
    <x-modal id="tiptap-modal-link" size="sm" :title="__('editor.link')" :inline="true">
        <div class="tiptap-modal__field">
            <x-label for="tiptap-field-url">URL</x-label>
            <x-input type="url" id="tiptap-field-url" data-field="url" placeholder="https://..." />
        </div>
        <div class="tiptap-modal__field">
            <x-label for="tiptap-field-title">{{ __('editor.title') }}</x-label>
            <x-input type="text" id="tiptap-field-title" data-field="title" placeholder="{{ __('editor.link_title') }}" />
        </div>
        <x-checkbox name="blank" id="tiptap-field-blank" :label="__('editor.open_in_new_tab')" />
        <x-slot:footer>
            <x-button type="error" htmlType="button" size="small" class="w-100"
                data-modal-action="unlink">{{ __('editor.remove') }}</x-button>
            <x-button type="outline-primary" htmlType="button" size="small" class="w-100"
                data-modal-action="cancel">{{ __('editor.cancel') }}</x-button>
            <x-button type="primary" htmlType="button" size="small" class="w-100"
                data-modal-action="apply">{{ __('editor.apply') }}</x-button>
        </x-slot:footer>
    </x-modal>
</template>

<template id="tiptap-modal-table-tpl">
    <x-modal id="tiptap-modal-table" size="sm" :title="__('editor.insert_table')" :inline="true">
        <div>
            <div class="table-grid-picker"></div>
            <div class="table-grid-label">0 &times; 0</div>
        </div>
    </x-modal>
</template>

<template id="tiptap-modal-youtube-tpl">
    <x-modal id="tiptap-modal-youtube" size="sm" :title="__('editor.youtube')" :inline="true">
        <div class="tiptap-modal__field">
            <x-label for="tiptap-field-url">{{ __('editor.video_url') }}</x-label>
            <x-input type="url" id="tiptap-field-url" data-field="url" placeholder="https://youtube.com/watch?v=..." />
        </div>
        <x-slot:footer>
            <x-button type="outline-primary" htmlType="button" size="small" class="w-100"
                data-modal-action="cancel">{{ __('editor.cancel') }}</x-button>
            <x-button type="primary" htmlType="button" size="small" class="w-100"
                data-modal-action="insert">{{ __('editor.insert') }}</x-button>
        </x-slot:footer>
    </x-modal>
</template>

<template id="tiptap-modal-image-alt-tpl">
    <x-modal id="tiptap-modal-image-alt" size="sm" :title="__('editor.image_alt_text')" :inline="true">
        <div class="tiptap-modal__field">
            <x-label for="tiptap-field-alt">{{ __('editor.alt_text') }}</x-label>
            <x-input type="text" id="tiptap-field-alt" data-field="alt" placeholder="{{ __('editor.describe_image') }}" />
        </div>
        <x-slot:footer>
            <x-button type="outline-primary" htmlType="button" size="small" class="w-100"
                data-modal-action="cancel">{{ __('editor.cancel') }}</x-button>
            <x-button type="primary" htmlType="button" size="small" class="w-100"
                data-modal-action="save">{{ __('editor.save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</template>
