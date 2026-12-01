<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Core\Database\Entities\Page;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Site pages in ⌘K. A hit lands on the Pages list filtered to that page, since pages have no own admin route.
 */
class PageSearchListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            AdminSearchEvent::NAME => 'onAdminSearch',
        ];
    }

    public function onAdminSearch(AdminSearchEvent $event): void
    {
        $term = trim($event->getValue());

        if (!$event->wants('site_pages') || !user()->can('admin.pages.view') || mb_strlen($term, 'UTF-8') < 2) {
            return;
        }

        $like = '%' . addcslashes(mb_strtolower($term, 'UTF-8'), '%_\\') . '%';

        /** @var list<Page> $pages */
        $pages = Page::query()
            ->where(static function ($query) use ($like) {
                $query
                    ->orWhere('title', 'LIKE', $like)
                    ->orWhere('route', 'LIKE', $like)
                    ->orWhere('description', 'LIKE', $like);
            })
            ->limit(8)
            ->fetchAll();

        foreach ($pages as $page) {
            $title = transValue($page->title);
            $event->add(
                (new AdminSearchResult(
                    $title,
                    (string) url('/admin/pages') . '?' . http_build_query(['pages-table_q' => $page->route]),
                    'sl.linear.document-text',
                    __('search.category_pages'),
                    max(SearchMatch::score($term, $title), SearchMatch::score($term, $page->route) - 5, 35),
                ))
                    ->setGroup('site_pages')
                    ->setSubtitle($page->route),
            );
        }
    }
}
