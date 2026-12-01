<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteSnapshot;

/**
 * A site rendered read-only from given layers and page documents: a stored version or a share-link draft.
 */
final class FrozenSite implements SiteSnapshot
{
    /**
     * @param array<string, array|string> $layers
     * @param array<int, array> $docs section page id => document; a page not here renders live
     * @param bool $shared true = seen through a share link (the bar says "Draft · not published")
     */
    public function __construct(
        private readonly array $layers,
        private readonly array $docs,
        public readonly bool $shared,
        public readonly int $versionId = 0,
    ) {
    }

    public function layer(string $layer): array|string
    {
        $value = $this->layers[$layer] ?? null;

        return is_array($value) || is_string($value) ? $value : SiteLayers::blank($layer);
    }

    public function revision(): string
    {
        return 'f' . substr(md5(serialize($this->layers)), 0, 12);
    }

    public function page(int $id): ?array
    {
        return $this->docs[$id] ?? null;
    }
}
