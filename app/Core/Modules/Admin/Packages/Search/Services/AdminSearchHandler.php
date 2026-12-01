<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Services;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;

/**
 * The one admin search: providers listen to AdminSearchEvent, directly or via a SearchProvider surface.
 */
class AdminSearchHandler
{
    /** Rows per group when the search is not scoped / when it is. */
    public const PER_GROUP = 5;

    public const PER_GROUP_SCOPED = 20;

    /** Relevance bonus for a destination the admin opened recently. */
    public const RECENT_BONUS = 15;

    /**
     * Emit a search event and return its results, best first.
     *
     * @return list<AdminSearchResult>
     */
    public function emit(string $term, string $scope = ''): array
    {
        $event = new AdminSearchEvent($term, $scope);

        // A failing provider logs and contributes nothing rather than
        // 500ing the whole aggregated search.
        foreach (events()->getListeners(AdminSearchEvent::NAME) as $listener) {
            if (!is_callable($listener)) {
                continue;
            }
            try {
                $listener($event, AdminSearchEvent::NAME, events());
            } catch (\Throwable $e) {
                logs()->error('Admin search provider failed', ['exception' => $e]);
            }
        }

        $results = array_values(array_filter($event->getResults(), static fn(AdminSearchResult $r): bool => $event->wants(
            $r->getGroup() !== '' ? $r->getGroup() : 'other',
        )));

        usort(
            $results,
            static fn(AdminSearchResult $a, AdminSearchResult $b) => $b->getRelevance() <=> $a->getRelevance(),
        );

        return $results;
    }

    /**
     * Results grouped for the palette: groups ordered by their best hit, each
     * capped, recently visited destinations nudged up.
     *
     * @param list<string> $recent paths the admin opened recently, newest first
     * @return list<array{key: string, label: string, items: list<AdminSearchResult>}>
     */
    public function groups(string $term, string $scope = '', array $recent = []): array
    {
        $recentPaths = array_flip(array_map(self::path(...), $recent));
        $cap = $scope === '' ? self::PER_GROUP : self::PER_GROUP_SCOPED;

        $groups = [];
        foreach ($this->emit($term, $scope) as $result) {
            // Legacy providers rank on 1–10, core on SearchMatch's 0–100: lift the old scale so their exact hits aren't buried.
            if ($result->getRelevance() <= 10) {
                $result->setRelevance($result->getRelevance() * 9);
            }

            if ($result->getUrl() !== '' && isset($recentPaths[self::path($result->getUrl())])) {
                $result->setRelevance($result->getRelevance() + self::RECENT_BONUS);
            }

            $key = $result->getGroup() !== '' ? $result->getGroup() : ( $result->getCategory() ?: 'other' );
            $groups[$key] ??= [
                'key' => $key,
                'label' => $result->getCategory() ?: __('search.category_other'),
                'items' => [],
            ];
            $groups[$key]['items'][] = $result;
        }

        foreach ($groups as &$group) {
            usort(
                $group['items'],
                static fn(AdminSearchResult $a, AdminSearchResult $b) => $b->getRelevance() <=> $a->getRelevance(),
            );
            $group['items'] = array_slice($group['items'], 0, $cap);
        }
        unset($group);

        $groups = array_values($groups);
        usort(
            $groups,
            static fn(array $a, array $b) => $b['items'][0]->getRelevance() <=> $a['items'][0]->getRelevance(),
        );

        return $groups;
    }

    private static function path(string $url): string
    {
        $path = (string) ( parse_url($url, PHP_URL_PATH) ?: $url );

        return rtrim($path, '/') ?: '/';
    }
}
