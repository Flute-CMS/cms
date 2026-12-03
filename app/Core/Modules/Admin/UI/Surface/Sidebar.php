<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface;

/**
 * A persistent navigation/context panel beside the page content.
 *
 * Display mode controls how it relates to the page:
 *  - overlay: floats over content (default)
 *  - push:    shifts content aside
 *  - fixed:   always-present, non-dismissable column
 */
final class Sidebar extends Surface
{
    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->prop('placement', 'left');
        $this->prop('mode', 'overlay');
    }

    public function surfaceType(): string
    {
        return 'sidebar';
    }

    public function mode(string $mode): static
    {
        return $this->prop('mode', $mode);
    }
}
