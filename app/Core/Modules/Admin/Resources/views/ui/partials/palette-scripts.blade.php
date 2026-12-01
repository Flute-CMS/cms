{{-- The ⌘K palette in load order: the stateless helpers first, the entry point last. `before` / `after` join the same bundle. --}}
@bundle(array_merge($before ?? [], [
    'Core/Modules/Admin/UI/Resources/assets/admin-palette-links.js',
    'Core/Modules/Admin/UI/Resources/assets/admin-palette.js',
], $after ?? []), 'js')
