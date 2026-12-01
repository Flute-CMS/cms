{{-- The shell sidebar runtime in load order: shell-product-nav.js, then shell-product-trail.js (active row, trail, recents). --}}
@bundle([
    'Core/Modules/Admin/UI/Resources/assets/shell-product-nav.js',
    'Core/Modules/Admin/UI/Resources/assets/shell-product-trail.js',
], 'js')
