<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

/** A queue with a docs page of its own: the inbox opened on it links there instead of the general page. */
interface HasDocs
{
    /** A path on the docs site, e.g. `catalog/example#queue`. */
    public function docs(): string;
}
