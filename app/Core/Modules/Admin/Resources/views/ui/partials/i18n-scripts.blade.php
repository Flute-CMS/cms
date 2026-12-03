{{-- Translatable form fields in load order: the switcher's AI flyout first, the entry point last. `before` / `after` join the same bundle. --}}
@bundle(array_merge($before ?? [], [
    'Core/Modules/Admin/UI/Resources/assets/admin-i18n-menu.js',
    'Core/Modules/Admin/UI/Resources/assets/admin-i18n.js',
], $after ?? []), 'js')
