{{-- The one media library picker (window.FluteMediaLibrary). Included once per
     document: the admin shell and the Studio shell. Config + icons are server
     data; the styles read --ml-* locals that each host maps to its palette. --}}
@php
    $_mlKeys = [
        'title', 'title_pick', 'title_pick_many', 'search', 'type_label', 'type_all', 'type_photo',
        'type_webp', 'type_svg', 'type_gif', 'sort_label', 'sort_new', 'sort_old', 'sort_name',
        'sort_size', 'usage_label', 'usage_all', 'usage_used', 'usage_unused', 'view_grid',
        'view_list', 'upload', 'upload_url', 'url_placeholder', 'url_add', 'drop', 'hint',
        'empty_title', 'empty_text', 'empty_filtered', 'reset_filters', 'load_failed', 'retry',
        'selected', 'none_selected', 'cancel', 'choose', 'close', 'back', 'details', 'name_label',
        'name_placeholder', 'alt_label', 'alt_hint', 'saved', 'dimensions', 'file_size', 'type',
        'uploaded', 'used_in', 'not_used', 'copy_url', 'copied', 'download', 'replace', 'replaced',
        'delete', 'delete_title', 'delete_text', 'delete_blocked', 'deleted', 'uploading',
        'uploaded_n', 'duplicate', 'remove_selection', 'errors.type', 'errors.too_large', 'errors.invalid',
        'errors.not_found', 'errors.in_use', 'errors.url_invalid', 'errors.url_blocked',
        'errors.url_failed', 'errors.replace_type', 'errors.storage', 'errors.network', 'errors.no_image_lib',
        'crop', 'crop_title', 'crop_apply', 'crop_hint', 'crop_fit', 'crop_skip', 'cropped', 'crop_unavailable',
        'aspect_label', 'aspect_free', 'aspect_field', 'focus_label', 'focus_hint', 'focus_reset', 'focus_saved',
        'folder_root', 'folder_label', 'folder_new', 'folder_name', 'folder_create', 'folder_save', 'folder_rename',
        'folder_delete', 'folder_delete_text', 'folder_moved', 'empty_folder',
    ];
    $_ml = [
        'urls' => [
            'list' => (string) url('/admin/api/media'),
            'item' => (string) url('/admin/api/media/item'),
            'upload' => (string) url('/admin/api/media'),
            'replace' => (string) url('/admin/api/media/replace'),
            'meta' => (string) url('/admin/api/media/meta'),
            'delete' => (string) url('/admin/api/media/delete'),
            'focus' => (string) url('/admin/api/media/focus'),
            'crop' => (string) url('/admin/api/media/crop'),
            'folders' => (string) url('/admin/api/media/folders'),
            'move' => (string) url('/admin/api/media/move'),
        ],
        'canCrop' => \Flute\Core\Support\Media\ImageFile::canCrop(),
        'cropExt' => \Flute\Core\Support\Media\ImageFile::CROP_EXTENSIONS,
        'root' => \Flute\Core\Support\MediaLibrary::ROOT,
        'folderDepth' => \Flute\Core\Support\Media\MediaFolders::DEPTH_MAX,
        'maxMb' => \Flute\Core\Support\MediaLibrary::MAX_MB,
        'svgMax' => \Flute\Core\Support\MediaLibrary::SVG_MAX_BYTES,
        'uploadExt' => \Flute\Core\Support\MediaLibrary::UPLOAD_EXTENSIONS,
        'types' => \Flute\Core\Support\MediaLibrary::TYPES,
        'locale' => app()->getLang(),
        'csrf' => csrf_token(),
        'text' => array_combine($_mlKeys, array_map(
            static fn(string $key): string => __('admin.media.' . $key),
            $_mlKeys,
        )),
    ];
@endphp
<script type="application/json" id="flute-media-config">{!! json_encode($_ml, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@foreach ([
    'search' => 'sl.linear.magnifer',
    'upload' => 'sl.linear.upload',
    'link' => 'sl.linear.link',
    'grid' => 'sl.linear.widget',
    'list' => 'sl.linear.list',
    'copy' => 'sl.linear.copy',
    'download' => 'sl.linear.download',
    'replace' => 'sl.linear.refresh',
    'delete' => 'sl.linear.trash-bin-trash',
    'image' => 'sl.linear.gallery-wide',
    'error' => 'sl.linear.danger-triangle',
    'chevron' => 'sl.linear.alt-arrow-down',
    'crop' => 'sl.linear.crop',
    'folder' => 'sl.linear.folder',
    'folder_new' => 'sl.linear.add-folder',
    'rename' => 'sl.linear.pen',
    'next' => 'sl.linear.alt-arrow-right',
] as $_key => $_path)
    <template data-flute-media-icon="{{ $_key }}"><x-icon path="{{ $_path }}" /></template>
@endforeach
@at('Core/UI/Resources/assets/media-library/media-library.css')
@at('Core/UI/Resources/assets/media-library/media-library-core.js')
@at('Core/UI/Resources/assets/media-library/media-library-grid.js')
@at('Core/UI/Resources/assets/media-library/media-library-detail.js')
@at('Core/UI/Resources/assets/media-library/media-library-upload.js')
@at('Core/UI/Resources/assets/media-library/media-library-crop.js')
@at('Core/UI/Resources/assets/media-library/media-library-folders.js')
@at('Core/UI/Resources/assets/media-library/media-library.js')
