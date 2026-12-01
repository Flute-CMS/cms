{{-- Kit control prototypes: studio-controls.js clones, re-ids and fills them (no hand-built kit anatomy in JS). --}}
<template data-studio-control="select"><x-select name="studio-proto" :options="['__' => '__']" value="__" /></template>
<template data-studio-control="select-section"><x-listbox.section label="__"></x-listbox.section></template>
<template data-studio-control="color"><x-color-picker name="studio-proto" value="#000000" label="" /></template>
<template data-studio-control="switch"><x-switch name="studio-proto" label="__" size="sm" /></template>
<template data-studio-control="disclosure"><x-disclosure label="__"></x-disclosure></template>
<template data-studio-control="slider"><x-slider name="studio-proto" /></template>
<template data-studio-control="segment"><x-toggle-button-group size="sm" fullWidth class="studio-seg"><x-toggle-button size="sm" value="__">__</x-toggle-button></x-toggle-button-group></template>
<template data-studio-control="menu-item"><x-menu.item value="__">__</x-menu.item></template>
<template data-studio-control="chip"><x-chip size="sm">__</x-chip></template>
