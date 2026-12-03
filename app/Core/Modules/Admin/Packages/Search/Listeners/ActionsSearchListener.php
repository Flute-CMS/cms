<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;

/**
 * Admin actions the actor may run: title matches rank above keyword matches; ">" alone lists them all.
 */
class ActionsSearchListener
{
    public static function handle(AdminSearchEvent $event): void
    {
        if (!$event->wants('actions')) {
            return;
        }

        $term = trim($event->getValue());
        $scoped = $event->getScope() === 'actions';

        if ($term === '' && !$scoped) {
            return;
        }

        foreach (AdminActionsRegistry::allowed(static fn(string $cap): bool => user()->can($cap)) as $action) {
            $score = $term === ''
                ? 50
                : max(SearchMatch::score($term, $action['title']), SearchMatch::score($term, $action['keywords']) - 15);

            if ($score <= 0) {
                continue;
            }

            $event->add(self::result($action, $score));
        }
    }

    /**
     * @param array{key: string, title: string, icon: string, action: string, keywords: string, href: string, permission: string, tip: string} $action
     */
    public static function result(array $action, int $score): AdminSearchResult
    {
        return (new AdminSearchResult(
            $action['title'],
            $action['href'] !== '' ? (string) url($action['href']) : '',
            $action['icon'],
            __('search.category_actions'),
            $score,
        ))
            ->setGroup('actions')
            ->setAction($action['action'] !== '' ? $action['action'] : null)
            ->setTip($action['tip']);
    }
}
