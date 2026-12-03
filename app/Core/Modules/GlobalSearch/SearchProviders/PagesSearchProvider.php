<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\SearchProviders;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\GlobalSearch\Contracts\BrowsableSearchProviderInterface;
use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;

class PagesSearchProvider implements BrowsableSearchProviderInterface
{
    public function getKey(): string
    {
        return 'pages';
    }

    public function getTitle(): string
    {
        return __('search_module.providers.pages');
    }

    public function getDescription(): string
    {
        return __('search_module.providers.pages_desc');
    }

    public function getIcon(): string
    {
        return 'sl.linear.file-text';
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

        $like = '%' . $this->escapeLike($search) . '%';

        $pages = Page::query()
            ->load('permissions')
            ->where(static function ($q) use ($like) {
                $q
                    ->where('title', 'LIKE', $like)
                    ->orWhere('route', 'LIKE', $like)
                    ->orWhere('description', 'LIKE', $like);
            })
            ->where('route', 'NOT LIKE', '/admin%')
            ->orderBy('title', 'ASC')
            // Taken with room: access and the match on texts (not JSON keys) drop rows after SQL.
            ->limit(min(20, $query->limit) * 3)
            ->fetchAll();

        $results = [];

        foreach ($pages as $page) {
            if (count($results) >= min(20, $query->limit)) {
                break;
            }

            if (!$this->canAccessPage($page)) {
                continue;
            }

            // A translated column is a JSON map: SQL LIKE also hits its locale
            // keys, so match again on the texts themselves (every language).
            $texts =
                implode(' ', LocaleText::toMap($page->title))
                . ' '
                . implode(' ', LocaleText::toMap($page->description));
            $routeLower = mb_strtolower($page->route ?? '', 'UTF-8');

            if (
                !str_contains($routeLower, $searchLower) && !str_contains(mb_strtolower($texts, 'UTF-8'), $searchLower)
            ) {
                continue;
            }

            $titleLower = mb_strtolower(transValue($page->title), 'UTF-8');

            $relevance = 1;
            if ($titleLower === $searchLower || $routeLower === $searchLower) {
                $relevance = 4;
            } elseif (str_starts_with($titleLower, $searchLower) || str_starts_with($routeLower, $searchLower)) {
                $relevance = 3;
            } elseif (
                mb_strpos($titleLower, $searchLower) !== false
                || mb_strpos($routeLower, $searchLower) !== false
            ) {
                $relevance = 2;
            }

            $results[] = $this->createResult($page, $relevance);
        }

        return $results;
    }

    public function browse(int $limit): array
    {
        $pages = Page::query()->load('permissions')->orderBy('title', 'ASC')->limit(max($limit, 40))->fetchAll();

        $results = [];

        foreach ($pages as $page) {
            if (str_starts_with($page->route, '/admin')) {
                continue;
            }

            if (!$this->canAccessPage($page)) {
                continue;
            }

            $results[] = $this->createResult($page, 0);

            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    private function createResult(Page $page, int $relevance): SearchResult
    {
        return new SearchResult(
            provider: $this->getKey(),
            providerTitle: $this->getTitle(),
            id: $page->id,
            title: transValue($page->title),
            url: (string) url($page->route),
            subtitle: $page->route,
            icon: 'sl.linear.file-text',
            image: $page->og_image ? (string) url($page->og_image) : null,
            relevance: $relevance,
            meta: [
                'description' => transValue($page->description),
            ],
        );
    }

    private function canAccessPage(Page $page): bool
    {
        if (!$page->isAccessibleBy(user()->isLoggedIn())) {
            return false;
        }

        $permissions = array_filter($page->permissions);

        if ($permissions === []) {
            return true;
        }

        if (user()->can('admin.boss')) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($permission instanceof Permission && user()->can($permission->name)) {
                return true;
            }
        }

        return false;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
