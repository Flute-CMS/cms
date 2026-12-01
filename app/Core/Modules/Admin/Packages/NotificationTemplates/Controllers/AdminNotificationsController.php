<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Controllers;

use Flute\Admin\Services\AdminAlertScanner;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

/** Bell feed for the admin shell. The throttled scan runs after the response, never in the request. */
final class AdminNotificationsController extends BaseController
{
    private const FEED_LIMIT = 20;

    /** Rendered list (icons are server-side sprites), unread count travels as a data attribute. */
    public function feed(FluteRequest $request): View
    {
        // The scan costs ~a hundred queries on a cold cache; the bell must not wait for it. It runs
        // after the response is sent, and its own throttle makes the duplicate queues no-ops.
        SWRQueue::queue('admin.alerts.scan', static function (): void {
            try {
                app(AdminAlertScanner::class)->scan();
            } catch (Throwable $e) {
                logs()->warning('Admin alert scan failed: ' . $e->getMessage());
            }
        });

        return view('admin-ui::shell.notifications-list', [
            'notifications' => notification()->all(limit: self::FEED_LIMIT),
            'unread' => notification()->countUnread(),
        ]);
    }

    public function read(FluteRequest $request, int|string $id): JsonResponse
    {
        $id = (int) $id;

        if ($id > 0) {
            notification()->setViewed($id);
        }

        return $this->json(['count' => notification()->countUnread()]);
    }

    public function readAll(FluteRequest $request): JsonResponse
    {
        notification()->markAllAsRead();

        return $this->json(['count' => 0]);
    }

    public function delete(FluteRequest $request, int|string $id): JsonResponse
    {
        $id = (int) $id;

        if ($id > 0) {
            notification()->delete($id);
        }

        return $this->json(['count' => notification()->countUnread()]);
    }
}
