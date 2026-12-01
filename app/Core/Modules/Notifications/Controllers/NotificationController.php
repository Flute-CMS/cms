<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Controllers;

use Flute\Core\Markdown\Mentions;
use Flute\Core\Router\Annotations\Delete;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Put;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

#[Route('/api/notifications')]
#[Middleware(['auth', 'site_mode:notifications', 'csrf'])]
class NotificationController extends BaseController
{
    private const PAGE = 50;

    #[Get('/all')]
    public function getAll(FluteRequest $fluteRequest): JsonResponse
    {
        $query = $fluteRequest->query;
        $page = notification()->page(
            false,
            min(self::PAGE, max(1, (int) $query->get('limit', self::PAGE))),
            max(0, (int) $query->get('before', 0)),
        );

        return $this->json([
            'result' => $this->present(notification()->splitByDate($page['items'])),
            'more' => $page['more'],
        ]);
    }

    /**
     * Without parameters: the newest unread notifications (kept for existing callers).
     * `?after=<id>` and/or `?limit=<n>`: only the newest unread with a larger id,
     * at most `limit` (default and cap 50), plus the full unread count as `total`.
     */
    #[Get('/unread')]
    public function getUnread(FluteRequest $fluteRequest): JsonResponse
    {
        $query = $fluteRequest->query;

        if (!$query->has('after') && !$query->has('limit')) {
            return $this->json([
                'result' => $this->present(notification()->unread(true)),
            ]);
        }

        return $this->json([
            'result' => $this->present(notification()->unreadAfter(
                max(0, (int) $query->get('after', 0)),
                min(self::PAGE, max(1, (int) $query->get('limit', self::PAGE))),
            )),
            'total' => notification()->countUnread(),
        ]);
    }

    #[Get('/count-unread')]
    public function getCountUnread(): Response
    {
        return response()->make((string) notification()->countUnread());
    }

    #[Get('/has-unread')]
    public function hasUnread(): JsonResponse
    {
        $newestId = notification()->getNewestUnreadId();

        return $this->json([
            'hasUnread' => $newestId !== null,
            'newestId' => $newestId,
            // The header badges reconcile against these on every poll.
            'unread' => notification()->countUnread(),
            'total' => notification()->countAll(),
        ]);
    }

    #[Delete('/{id}', where: ['id' => '\d+'])]
    public function delete(FluteRequest $fluteRequest, mixed $id): JsonResponse
    {
        $id = $this->normalizeNotificationId($id);
        if ($id === null) {
            return $this->json(['error' => 'def.invalid_data'], 422);
        }

        $this->notifications()->delete($id);

        return $this->success();
    }

    #[Put('/{id}', where: ['id' => '\d+'])]
    public function read(FluteRequest $fluteRequest, mixed $id): JsonResponse
    {
        $id = $this->normalizeNotificationId($id);
        if ($id === null) {
            return $this->json(['error' => 'def.invalid_data'], 422);
        }

        $this->notifications()->setViewed($id);

        return $this->success();
    }

    #[Delete('/clear')]
    public function clear(FluteRequest $fluteRequest): JsonResponse
    {
        notification()->clear();

        return $this->success();
    }

    #[Put('/read-all')]
    public function readAll(FluteRequest $fluteRequest): JsonResponse
    {
        notification()->markAllAsRead();

        return $this->success();
    }

    /**
     * @param array<string, list<\Flute\Core\Database\Entities\Notification>> $groups
     * @return array<string, list<array<string, mixed>>>
     */
    private function present(array $groups): array
    {
        return array_map(static fn(array $items): array => array_map(static fn($n): array => [
            'id' => $n->id,
            'icon' => $n->icon,
            'url' => $n->url,
            'title' => transValue($n->title),
            'content' => transValue($n->content),
            'type' => $n->type,
            'extra_data' => $n->extra_data,
            'mention' => Mentions::isNotice($n->extra_data['template_key'] ?? null),
            'viewed' => $n->viewed,
            'createdAt' => $n->createdAt,
            'updatedAt' => $n->updatedAt,
        ], $items), $groups);
    }

    private function normalizeNotificationId(mixed $id): ?int
    {
        if (is_int($id)) {
            return $id > 0 ? $id : null;
        }

        if (!is_string($id) || !preg_match('/^[1-9][0-9]*$/', $id)) {
            return null;
        }

        return (int) $id;
    }

    protected function notifications(): mixed
    {
        return notification();
    }
}
