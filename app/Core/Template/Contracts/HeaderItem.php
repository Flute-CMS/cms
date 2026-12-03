<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Template\Values\HeaderElement;

interface HeaderItem
{
    /**
     * Runs on every page: answer from memory or cache, no queries. Null hides the element.
     *
     * @param ?User $viewer null for a guest
     */
    public function provide(?User $viewer): ?HeaderElement;
}
