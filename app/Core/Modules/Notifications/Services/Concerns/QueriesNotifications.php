<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services\Concerns;

use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\Entities\Notification;

trait QueriesNotifications
{
    private const LIST_LIMIT = 100;

    public function all(bool $byDate = false, int $limit = self::LIST_LIMIT): array
    {
        $limit = min(self::LIST_LIMIT, $limit);
        if ($limit <= 0) {
            return [];
        }

        if ($this->cached) {
            $items = array_slice($this->cachedItems, 0, $limit);

            return $byDate ? $this->splitByDate($items) : $items;
        }

        $items = Notification::query()
            ->where(['user_id' => user()->id])
            ->orderBy('createdAt', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->fetchAll();

        if ($limit === self::LIST_LIMIT) {
            $this->cached = true;
            $this->cachedItems = $items;
        }

        return $byDate ? $this->splitByDate($items) : $items;
    }

    public function unread(bool $byDate = false): array
    {
        if ($this->unreadCached) {
            return $byDate ? $this->splitByDate($this->cachedUnreadItems) : $this->cachedUnreadItems;
        }

        $items = Notification::query()
            ->where([
                'user_id' => user()->id,
                'viewed' => false,
            ])
            ->orderBy('createdAt', 'DESC')
            ->limit(self::LIST_LIMIT)
            ->fetchAll();

        $this->unreadCached = true;
        $this->cachedUnreadItems = $items;

        return $byDate ? $this->splitByDate($items) : $items;
    }

    /**
     * One page of the panel's list, newest first: `$limit` rows below `$beforeId` (0 = from the newest).
     *
     * @return array{items: list<Notification>, more: bool}
     */
    public function page(bool $unreadOnly, int $limit, int $beforeId = 0): array
    {
        $select = Notification::query()->where('user_id', user()->id);

        if ($unreadOnly) {
            $select->where('viewed', false);
        }
        if ($beforeId > 0) {
            $select->where('id', '<', $beforeId);
        }

        $rows = array_values(
            $select
                ->orderBy('id', 'DESC')
                ->limit($limit + 1)
                ->fetchAll(),
        );

        return ['items' => array_slice($rows, 0, $limit), 'more' => count($rows) > $limit];
    }

    /**
     * Newest unread notifications above $afterId, grouped by date: the incremental form pollers use.
     *
     * @return array<string, list<Notification>>
     *
     * @mago-ignore analysis:non-existent-method,mixed-return-statement,non-documented-property
     */
    public function unreadAfter(int $afterId, int $limit): array
    {
        $items = Notification::query()
            ->where([
                'user_id' => user()->id,
                'viewed' => false,
                'id' => ['>' => $afterId],
            ])
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->fetchAll();

        return $this->splitByDate($items);
    }

    public function read(bool $byDate = false): array
    {
        if ($this->readCached) {
            return $byDate ? $this->splitByDate($this->cachedReadItems) : $this->cachedReadItems;
        }

        $items = Notification::query()
            ->where([
                'user_id' => user()->id,
                'viewed' => true,
            ])
            ->orderBy('createdAt', 'DESC')
            ->limit(self::LIST_LIMIT)
            ->fetchAll();

        $this->readCached = true;
        $this->cachedReadItems = $items;

        return $byDate ? $this->splitByDate($items) : $items;
    }

    /**
     * Whether the user has unread notifications; not cached.
     *
     * @return bool True if there are unread notifications.
     */
    public function hasUnread(): bool
    {
        return (
            Notification::query()
                ->where([
                    'user_id' => user()->id,
                    'viewed' => false,
                ])
                ->limit(1)
                ->count() > 0
        );
    }

    public function getNewestUnreadId(): ?int
    {
        if ($this->cachedNewestUnreadId === null) {
            $this->summarize();
        }

        return $this->cachedNewestUnreadId ?: null;
    }

    /**
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment — Cycle DBAL is vendor
     */
    private function summarize(): void
    {
        $row = db()
            ->select([
                new Fragment('COUNT(*) AS total'),
                new Fragment('SUM(CASE WHEN NOT viewed THEN 1 ELSE 0 END) AS unread'),
                new Fragment('MAX(CASE WHEN NOT viewed THEN id END) AS newest'),
            ])
            ->from('notifications')
            ->where('user_id', user()->id)
            ->run()
            ->fetch();

        $this->cachedTotalCount = (int) ( $row['total'] ?? 0 );
        $this->cachedUnreadCount = (int) ( $row['unread'] ?? 0 );
        $this->cachedNewestUnreadId = (int) ( $row['newest'] ?? 0 );
    }

    /**
     * @return int The number of unread notifications.
     */
    public function countUnread(): int
    {
        if ($this->cachedUnreadCount === null) {
            $this->summarize();
        }

        return $this->cachedUnreadCount;
    }

    /**
     * @return int The number of read notifications.
     */
    public function countRead(): int
    {
        if ($this->cachedReadCount !== null) {
            return $this->cachedReadCount;
        }

        $this->cachedReadCount = Notification::query()
            ->where([
                'user_id' => user()->id,
                'viewed' => true,
            ])
            ->count();

        return $this->cachedReadCount;
    }

    /**
     * @return int The total number of notifications.
     */
    public function countAll(): int
    {
        if ($this->cachedTotalCount === null) {
            $this->summarize();
        }

        return $this->cachedTotalCount;
    }
}
