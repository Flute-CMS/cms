<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Contracts;

use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;

interface BrowsableSearchProviderInterface extends SearchProviderInterface
{
    /**
     * Items shown when a category is selected without a query.
     *
     * @return SearchResult[]
     */
    public function browse(int $limit): array;
}
