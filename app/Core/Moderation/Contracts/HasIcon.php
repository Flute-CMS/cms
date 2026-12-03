<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

/**
 * A queue or feed that brings its own glyph for the list of views. Optional: without it
 * the core shows the icon of the group.
 */
interface HasIcon
{
    /** An icon path of the kit set, e.g. `sl.linear.flag`. */
    public function icon(): string;
}
