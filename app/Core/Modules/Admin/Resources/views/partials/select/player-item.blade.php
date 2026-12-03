@php
    /** @var \Flute\Core\Database\Entities\Player $item */
    /** @var string $text */
    /** @var mixed $value */
    use Flute\Core\Players\PlayerService;

    $user = PlayerService::linkedUser($item);
    $label = $text ?: ( '#' . $value );
@endphp
<div class="ts-opt--rich">
    @if($user?->avatar)
        <img class="ts-opt__avatar ts-opt__avatar--sm" src="{{ url((string) $user->avatar) }}" alt="" loading="lazy" />
    @else
        <div class="ts-opt__avatar ts-opt__avatar--sm ts-opt__avatar--placeholder">
            {{ mb_substr((string) $label, 0, 1) }}
        </div>
    @endif
    <span>{{ $label }}</span>
</div>
