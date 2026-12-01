<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

/**
 * A module's request to place one item into a core navigation group.
 * `group` is a core group key (community, observe, content, monetization); an unknown one falls back to a module section.
 */
final class NavContribution
{
    public function __construct(
        public readonly string $group,
        public readonly string $key,
        public readonly string $label,
        public readonly string $icon,
        public readonly string $href,
        public readonly string $permission = '',
        public readonly int $order = 100,
        public readonly bool $advanced = false,
    ) {
    }
}
