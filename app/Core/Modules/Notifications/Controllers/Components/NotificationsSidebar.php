<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Controllers\Components;

use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\Htmx\Response\HtmxResponse;
use Illuminate\View\View;

class NotificationsSidebar extends BaseController
{
    private const PAGE = 30;

    #[Get('sidebar/notifications', middleware: ['auth', 'htmx', 'site_mode:notifications'])]
    public function sidebarNotifications(): HtmxResponse
    {
        return $this->htmxRender('flute::partials.notifications', [
            'countAll' => notification()->countAll(),
            'countUnread' => notification()->countUnread(),
        ])->setTriggers('open-right-sidebar');
    }

    #[Get(
        'sidebar/notifications/all',
        name: 'notifications.all',
        middleware: ['auth', 'htmx', 'site_mode:notifications'],
    )]
    public function all(FluteRequest $request): View
    {
        return $this->page($request, false, 'notifications.all');
    }

    #[Get(
        'sidebar/notifications/unread',
        name: 'notifications.unread',
        middleware: ['auth', 'htmx', 'site_mode:notifications'],
    )]
    public function unread(FluteRequest $request): View
    {
        return $this->page($request, true, 'notifications.unread');
    }

    /** Keyset paging: «Show more» asks for the rows below the last id, not an offset. */
    private function page(FluteRequest $request, bool $unreadOnly, string $route): View
    {
        $before = max(0, (int) $request->input('before', 0));
        $page = notification()->page($unreadOnly, self::PAGE, $before);
        $last = end($page['items']);

        return view('flute::partials.notifications.list', [
            'notifications' => $page['items'],
            'continued' => $before > 0,
            'moreUrl' => $page['more'] && $last ? route($route, ['before' => $last->id]) : null,
        ]);
    }
}
