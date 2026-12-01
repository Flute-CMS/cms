<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Admin\UI\Shell\ProductShell;

/**
 * Admin screens for the palette, read from the same destination list as the shell sidebar: searchable exactly when reachable.
 */
class SidebarSearchListener
{
    public static function handle(AdminSearchEvent $event): void
    {
        if (!$event->wants('navigation')) {
            return;
        }

        $term = trim($event->getValue());
        $scoped = $event->getScope() === 'navigation';

        foreach (self::destinations() as $item) {
            $title = __((string) $item['label']);
            $section = (string) $item['section'];

            if ($term === '') {
                if (!$scoped) {
                    return;
                }
                $score = 50;
            } else {
                // Words people type for a screen that its name does not hold ("валюта" → Accept payments).
                $key = 'search.nav.' . ( $item['key'] ?? '' );
                $words = __($key) !== $key ? (string) __($key) : '';
                $score = max(
                    SearchMatch::score($term, $title),
                    SearchMatch::score($term, $section) - 25,
                    $words !== '' ? SearchMatch::score($term, $words, ...explode(' ', $words)) - 15 : 0,
                );
            }

            if ($score <= 0) {
                continue;
            }

            $event->add(
                (new AdminSearchResult(
                    $title,
                    (string) url($item['href']),
                    $item['icon'] ?: null,
                    __('search.category_navigation'),
                    $score,
                ))
                    ->setGroup('navigation')
                    ->setSubtitle($section !== $title ? $section : ''),
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function destinations(): array
    {
        try {
            $tree = ProductShell::navigationTree(static fn(string $cap): bool => user()->can($cap));
        } catch (\Throwable $e) {
            logs()->warning('Admin palette navigation search failed: ' . $e->getMessage());

            return [];
        }

        $seen = [];
        $items = [];

        foreach ($tree as $group) {
            $section = __((string) ( $group['label'] ?? '' ));

            foreach ($group['items'] as $item) {
                $href = (string) ( $item['href'] ?? '' );
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }

                $seen[$href] = true;
                $item['section'] = $section;
                $items[] = $item;
            }
        }

        return $items;
    }
}
