<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Events;

use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Symfony\Contracts\EventDispatcher\Event;

class AdminSearchEvent extends Event
{
    public const NAME = 'admin.search';

    private string $value;

    /** @var AdminSearchResult[] */
    private array $results = [];

    /**
     * @param string $value the search term, scope prefix already stripped
     * @param string $scope '' (everything) or one group key: navigation, players,
     *                      actions, navigation… Providers may skip work outside it; the
     *                      handler drops off-scope results either way.
     */
    public function __construct(
        string $value,
        private string $scope = '',
    ) {
        $this->value = $value;
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    /** True when results of `$group` can be shown for this search. */
    public function wants(string $group): bool
    {
        return $this->scope === '' || $this->scope === $group || $this->scope === 'navigation' && $group === 'settings';
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function add(AdminSearchResult $result): void
    {
        $this->results[] = $result;
    }

    /**
     * @return AdminSearchResult[]
     */
    public function getResults(): array
    {
        return $this->results;
    }
}
