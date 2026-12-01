<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Values;

/**
 * A small element in the site header, next to the account controls: a counter, a cart, a status.
 */
final class HeaderElement
{
    /**
     * @param string $view Blade view of the element; the theme wraps it in its own list item
     * @param array<string, mixed> $data passed to the view
     * @param ?string $label what the element is, in words; the editor names it so
     * @param ?string $settings site path of the admin screen that configures it
     */
    public function __construct(
        public readonly string $view,
        public readonly array $data = [],
        public readonly int $order = 100,
        public readonly ?string $label = null,
        public readonly ?string $settings = null,
    ) {
    }
}
