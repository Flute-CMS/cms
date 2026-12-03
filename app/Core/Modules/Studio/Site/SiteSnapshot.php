<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

interface SiteSnapshot
{
    public function layer(string $layer): array|string;

    /** Changes whenever any layer's content changes; use it in derived cache keys. */
    public function revision(): string;
}
