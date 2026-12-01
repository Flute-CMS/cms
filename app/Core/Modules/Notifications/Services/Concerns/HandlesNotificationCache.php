<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services\Concerns;

trait HandlesNotificationCache
{
    /**
     * @var array
     */
    protected array $cachedItems = [];

    /**
     * @var bool
     */
    protected bool $cached = false;

    /**
     * @var array
     */
    protected array $cachedUnreadItems = [];

    /**
     * @var bool
     */
    protected bool $unreadCached = false;

    /**
     * @var int|null
     */
    protected ?int $cachedUnreadCount = null;

    /**
     * @var int|null
     */
    protected ?int $cachedReadCount = null;

    /**
     * @var int|null
     */
    protected ?int $cachedTotalCount = null;

    /** Null = not read yet, 0 = nothing unread. */
    protected ?int $cachedNewestUnreadId = null;

    /**
     * @var array
     */
    protected array $cachedReadItems = [];

    /**
     * @var bool
     */
    protected bool $readCached = false;

    public function refresh(): void
    {
        $this->invalidateCache();
        $this->all();
    }

    /**
     * @param array $list List of notifications.
     *
     * @return array Notifications grouped by date.
     */
    public function splitByDate(array $list): array
    {
        $result = [];

        foreach ($list as $item) {
            $date = \Carbon\Carbon::parse($item->createdAt)->diffForHumans();

            unset($item->user);

            if (!isset($result[$date])) {
                $result[$date] = [];
            }

            $result[$date][] = $item;
        }

        return $result;
    }

    protected function invalidateCache(): void
    {
        $this->cached = false;
        $this->cachedItems = [];
        $this->unreadCached = false;
        $this->cachedUnreadItems = [];
        $this->cachedUnreadCount = null;
        $this->cachedReadCount = null;
        $this->cachedTotalCount = null;
        $this->cachedNewestUnreadId = null;
        $this->readCached = false;
        $this->cachedReadItems = [];
    }
}
