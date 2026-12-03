<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Contracts;

use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;

interface SearchProviderInterface
{
    public function getKey(): string;

    public function getTitle(): string;

    public function getDescription(): string;

    public function getIcon(): string;

    public function isEnabledByDefault(): bool;

    /**
     * @return SearchResult[]
     */
    public function search(SearchQuery $query): array;
}
