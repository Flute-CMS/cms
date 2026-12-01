<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\SearchProviders;

use Flute\Core\Modules\GlobalSearch\Contracts\BrowsableSearchProviderInterface;
use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;
use Flute\Core\Services\NavbarService;

class NavigationSearchProvider implements BrowsableSearchProviderInterface
{
    public function getKey(): string
    {
        return 'navigation';
    }

    public function getTitle(): string
    {
        return __('search_module.providers.navigation');
    }

    public function getDescription(): string
    {
        return __('search_module.providers.navigation_desc');
    }

    public function getIcon(): string
    {
        return 'sl.linear.map-arrow-right';
    }

    public function isEnabledByDefault(): bool
    {
        return true;
    }

    public function search(SearchQuery $query): array
    {
        $search = $query->value;
        $searchLower = $query->valueLower;

        if ($search === '') {
            return [];
        }

        $navbar = app(NavbarService::class)->all();

        $items = [];
        $this->flatten($navbar, $items);

        $results = [];

        foreach ($items as $item) {
            $normalized = $this->normalize($item);
            if ($normalized === null) {
                continue;
            }

            [$title, $desc, $url] = [$normalized['title'], $normalized['desc'], $normalized['url']];

            $haystack = mb_strtolower($title . ' ' . $desc . ' ' . $url, 'UTF-8');
            if (!str_contains($haystack, $searchLower)) {
                continue;
            }

            $titleLower = mb_strtolower($title, 'UTF-8');
            $urlLower = mb_strtolower($url, 'UTF-8');

            $relevance = 1;
            if ($titleLower === $searchLower || $urlLower === $searchLower) {
                $relevance = 4;
            } elseif (str_starts_with($titleLower, $searchLower) || str_starts_with($urlLower, $searchLower)) {
                $relevance = 3;
            } elseif (mb_strpos($titleLower, $searchLower) !== false) {
                $relevance = 2;
            }

            $results[] = $this->createResult($normalized, $item, $relevance);
        }

        return array_slice($results, 0, min(50, $query->limit));
    }

    public function browse(int $limit): array
    {
        $items = [];
        $this->flatten(app(NavbarService::class)->all(), $items);

        $results = [];

        foreach ($items as $item) {
            $normalized = $this->normalize($item);
            if ($normalized === null) {
                continue;
            }

            $results[] = $this->createResult($normalized, $item, 0);

            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    private function normalize(array $item): ?array
    {
        $title = trim((string) transValue($item['title'] ?? ''));
        $desc = trim((string) transValue($item['description'] ?? ''));

        if ($title === '{}' || $title === '[]') {
            $title = '';
        }

        if ($desc === '{}' || $desc === '[]') {
            $desc = '';
        }

        $url = isset($item['url']) ? (string) $item['url'] : '';

        if ($title === '' || $url === '' || $url === '#') {
            return null;
        }

        return ['title' => $title, 'desc' => $desc, 'url' => $url];
    }

    private function createResult(array $normalized, array $item, int $relevance): SearchResult
    {
        return new SearchResult(
            provider: $this->getKey(),
            providerTitle: $this->getTitle(),
            id: $item['id'] ?? $normalized['url'],
            title: $normalized['title'],
            url: $normalized['url'],
            subtitle: $normalized['desc'] !== '' ? $normalized['desc'] : $normalized['url'],
            icon: $item['icon'] ?? 'sl.linear.map-arrow-right',
            image: null,
            relevance: $relevance,
            meta: [
                'new_tab' => (bool) ( $item['new_tab'] ?? false ),
            ],
        );
    }

    private function flatten(array $items, array &$out): void
    {
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $out[] = $item;

            if (!empty($item['children']) && is_array($item['children'])) {
                $this->flatten($item['children'], $out);
            }
        }
    }
}
