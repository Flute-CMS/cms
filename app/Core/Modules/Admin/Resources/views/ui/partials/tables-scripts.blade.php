{{-- The admin tables runtime in load order: chunks share window.__fluteAdminTables, admin-tables-boot.js comes last. `before` / `after` join the same bundle. --}}
@php
    $tableScripts = array_map(
        static fn (string $name): string => 'Core/Modules/Admin/UI/Resources/assets/admin-tables-' . $name . '.js',
        ['core', 'live', 'console', 'reactive', 'confirm', 'surface', 'expansion', 'actions', 'list', 'uploads', 'feedback', 'tabs', 'strips', 'deeplink', 'groups', 'chrome', 'resize', 'boot'],
    );
@endphp
@bundle(array_merge($before ?? [], $tableScripts, $after ?? []), 'js')
