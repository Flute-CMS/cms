<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Surfaces\Concerns\CollectsProviders;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Template\Contracts\HeaderItem;
use Flute\Core\Template\Values\HeaderElement;

/**
 * What modules put in the site header. The theme draws the list; a provider that throws is skipped.
 */
final class HeaderItems
{
    use CollectsProviders;

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<HeaderElement>
     */
    public function for(?User $viewer, ?callable $can = null): array
    {
        $items = $this->collect(
            $this->registry,
            SurfaceKeys::HEADER_ITEM,
            HeaderItem::class,
            $can ?? Audience::gate($viewer),
            static fn(HeaderItem $provider): ?HeaderElement => $provider->provide($viewer),
        );
        usort($items, static fn(HeaderElement $a, HeaderElement $b): int => $a->order <=> $b->order);

        return $items;
    }
}
