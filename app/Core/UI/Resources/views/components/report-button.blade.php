@props(['type' => '', 'id' => '', 'owner' => null, 'menu' => false, 'label' => null])
@php
    $viewer = user()->getCurrentUser();
    $action = $viewer !== null && (string) $id !== '' && ($owner === null || (int) $owner !== $viewer->id)
        ? app(\Flute\Core\Moderation\Reports\ReportButton::class)->action($viewer, (string) $type)
        : null;
@endphp
<x-quick-actions :surface="\Flute\Core\Moderation\Reports\ReportButton::SURFACE" :actions="$action === null ? [] : [$action]"
    :params="['type' => $type, 'id' => $id]" :menu="$menu" :label="$label" {{ $attributes }} />
