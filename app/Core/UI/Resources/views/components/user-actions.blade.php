@props(['user' => null, 'menu' => false, 'label' => null, 'icons' => false, 'lazy' => false])
@php
    // lazy (with menu): the actions are asked for when the menu opens — for a row repeated down a list.
    $lazy = filter_var($menu, FILTER_VALIDATE_BOOLEAN) && filter_var($lazy, FILTER_VALIDATE_BOOLEAN) && isset($user->id);
    // Skip the menu for viewers no provider would offer anything to; decided from declarations, without asking providers.
    $offered = !$lazy || app(\Flute\Core\Modules\Profile\UserCard::class)->offers($user, user()->getCurrentUser());
    $actions = !$lazy && $user instanceof \Flute\Core\Database\Entities\User && isset($user->id)
        ? array_column(app(\Flute\Core\Modules\Profile\UserCard::class)->actions($user, user()->getCurrentUser()), 'action')
        : [];
@endphp
@if ($offered)
<x-quick-actions :surface="\Flute\Core\Modules\Profile\UserCard::ACTIONS_SURFACE" :actions="$actions"
    :params="['user' => $user?->id]" :menu="$menu" :label="$label" :icons="$icons" :lazy="$lazy" {{ $attributes }} />
@endif
