<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Values;

use Flute\Core\Surfaces\Values\FragmentTarget;

/**
 * An entry of the account menu in the site header.
 */
final class MenuItem
{
    /**
     * @param ?string $url where the entry leads
     * @param ?FragmentTarget $fragment opened in a modal instead of navigating; wins over $url
     * @param null|int|string $counter short count next to the label
     */
    public function __construct(
        public readonly string $label,
        public readonly ?string $url = null,
        public readonly string $icon = '',
        public readonly int|string|null $counter = null,
        public readonly int $order = 100,
        public readonly ?FragmentTarget $fragment = null,
    ) {
    }
}
