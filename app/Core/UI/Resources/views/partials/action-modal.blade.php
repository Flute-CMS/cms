{{-- What loads into it names the dialog: its heading carries the id `<modal>-title`. A trigger that loads into it shows `<modal>-skeleton` first. --}}
<template id="{{ \Flute\Core\Surfaces\QuickActionSurface::MODAL }}-skeleton">@include('ui::partials.modal-skeleton')</template>
<x-modal :id="\Flute\Core\Surfaces\QuickActionSurface::MODAL" size="lg" :inline="true" aria-labelledby="{{ \Flute\Core\Surfaces\QuickActionSurface::MODAL }}-title"></x-modal>
