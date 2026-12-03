<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Core\Database\Entities\Server;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ServerSearchListener implements EventSubscriberInterface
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

        if (!$event->wants('servers') || !user()->can('admin.servers.view') || mb_strlen($term, 'UTF-8') < 2) {
            return;
        }

        $like = '%' . addcslashes(mb_strtolower($term, 'UTF-8'), '%_\\') . '%';

        /** @var list<Server> $servers */
        $servers = Server::query()
            ->where(static function ($query) use ($like) {
                $query->orWhere('name', 'LIKE', $like)->orWhere('ip', 'LIKE', $like)->orWhere('mod', 'LIKE', $like);
            })
            ->limit(10)
            ->fetchAll();

        foreach ($servers as $server) {
            $address = $server->ip . ( $server->port ? ':' . $server->port : '' );

            $event->add(
                (new AdminSearchResult(
                    $server->name,
                    (string) url('admin/servers/' . $server->id),
                    'sl.linear.server',
                    __('search.category_servers'),
                    max(
                        SearchMatch::score($term, $server->name),
                        SearchMatch::score($term, $address, $server->mod) - 5,
                        40,
                    ),
                ))
                    ->setGroup('servers')
                    ->setSubtitle(trim($address . ' · ' . $server->mod, ' ·'))
                    ->setHint($server->enabled ? '' : __('search.meta.disabled')),
            );
        }
    }
}
