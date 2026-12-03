<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Values;

/**
 * A wire fragment the core opens in a centred modal; its buttons are ordinary actions of that surface.
 */
final class FragmentTarget
{
    /** @param array<string, scalar> $params */
    public function __construct(
        public readonly string $surface,
        public readonly string $fragment,
        public readonly array $params = [],
    ) {
    }

    /**
     * @param array<string, scalar> $context where the button stands (server, message); the target's own keys win
     */
    public function path(array $context = []): string
    {
        return '/wire?' . http_build_query(['_surface' => $this->surface, '_fragment' => $this->fragment]
        + $this->params
        + $context);
    }
}
