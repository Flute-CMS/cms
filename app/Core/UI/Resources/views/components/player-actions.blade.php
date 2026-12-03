@props(['player' => null, 'context' => [], 'menu' => false, 'label' => null, 'among' => null, 'icons' => false])
@php
    if (is_array($among) && $among !== []) {
        app(\Flute\Core\Players\PlayerCard::class)->preloadActions(array_values($among));
    }
    $actions = $player instanceof \Flute\Core\Database\Entities\Player && isset($player->id)
        ? array_column(app(\Flute\Core\Players\PlayerCard::class)->actions($player, user()->getCurrentUser()), 'action')
        : [];
    $place = array_intersect_key((array) $context, array_flip(\Flute\Core\Players\PlayerCard::CONTEXT_KEYS));
@endphp
<x-quick-actions :surface="\Flute\Core\Players\PlayerCard::ACTIONS_SURFACE" :actions="$actions"
    :params="['player' => $player?->id] + $place" :menu="$menu" :label="$label" :icons="$icons" {{ $attributes }} />
