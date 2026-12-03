<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface;

final class Popover extends Surface
{
    public function surfaceType(): string
    {
        return 'popover';
    }

    /**
     * CSS selector / element id the popover is anchored to.
     */
    public function anchor(string $anchor): static
    {
        return $this->prop('anchor', $anchor);
    }
}
