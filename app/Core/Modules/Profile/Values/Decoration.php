<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Values;

/**
 * Something shown with a nickname. The core picks the place by `slot` and decides
 * how many fit; a provider never knows about its neighbours.
 */
final class Decoration
{
    /** Glyph after the name. */
    public const SLOT_BADGE = 'badge';
    /** Short text before the name. */
    public const SLOT_TAG = 'tag';
    /** CSS class on the name itself. */
    public const SLOT_STYLE = 'style';
    /** Frame image of the avatar next to the name. */
    public const SLOT_FRAME = 'frame';

    public const SLOTS = [self::SLOT_BADGE, self::SLOT_TAG, self::SLOT_STYLE, self::SLOT_FRAME];

    public readonly ?string $color;

    /**
     * @param string $label tag text, or the tooltip of a badge
     * @param string $icon badge glyph (an icon path)
     * @param string $class CSS class of a style
     * @param ?string $image frame image URL, or a badge picture (a rank) shown instead of the glyph
     * @param ?string $color `#rrggbb` a badge glyph is tinted with; anything else is dropped
     * @param ?float $ratio width / height of the badge picture: its place is kept before the picture arrives
     */
    public function __construct(
        public readonly string $slot,
        public readonly string $label = '',
        public readonly string $icon = '',
        public readonly string $class = '',
        public readonly ?string $image = null,
        public readonly int $order = 100,
        ?string $color = null,
        public readonly ?float $ratio = null,
    ) {
        $this->color = $color !== null && preg_match('/\A#[0-9a-f]{6}\z/i', $color) === 1 ? $color : null;
        if (!in_array($slot, self::SLOTS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown name decoration slot "%s".', $slot));
        }
    }
}
