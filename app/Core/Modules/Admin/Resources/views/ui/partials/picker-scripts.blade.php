{{-- The entity picker in load order: chunks share window.__fluteAdminPicker, picker.js comes last. --}}
@bundle([
    'Core/Modules/Admin/Resources/assets/js/picker/core.js',
    'Core/Modules/Admin/Resources/assets/js/picker/render.js',
    'Core/Modules/Admin/Resources/assets/js/picker.js',
], 'js')
