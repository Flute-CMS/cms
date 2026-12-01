<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

use Flute\Core\App;

/**
 * Extension point for admin announcements; core seeds its own, modules register theirs from boot(). One instance per container.
 */
final class AnnouncementRegistry
{
    /** @var array<string, Announcement> */
    private array $items = [];

    public static function withCore(): self
    {
        $registry = new self();
        CoreAnnouncements::register($registry);

        return $registry;
    }

    /** Re-registering an id replaces it. */
    public function register(Announcement $announcement): self
    {
        $this->items[$announcement->id] = $announcement;

        return $this;
    }

    public function has(string $id): bool
    {
        return isset($this->items[$id]);
    }

    public function get(string $id): ?Announcement
    {
        return $this->items[$id] ?? null;
    }

    /** @return list<Announcement> by `order`, then registration order */
    public function all(): array
    {
        $items = array_values($this->items);
        usort($items, static fn(Announcement $a, Announcement $b): int => $a->order <=> $b->order);

        return $items;
    }

    /**
     * @return list<Announcement>
     */
    public function releases(string $version = App::VERSION): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn(Announcement $a): bool => $a->since !== null && version_compare($version, $a->since, '>='),
        ));
        usort($items, static fn(Announcement $a, Announcement $b): int => version_compare(
            (string) $b->since,
            (string) $a->since,
        ));

        return $items;
    }

    /**
     * First matching announcement by order, for this path and version, not yet seen. Only the newest release note opens by itself.
     *
     * @param callable(string):bool $can
     * @param array<string, int> $seen
     */
    public function next(string $path, callable $can, array $seen, string $version = App::VERSION): ?Announcement
    {
        $latest = $this->releases($version)[0]->since ?? null;

        foreach ($this->all() as $item) {
            if (isset($seen[$item->id]) || !$item->matches($path, $version)) {
                continue;
            }

            if ($item->since !== null && $item->since !== $latest) {
                continue;
            }

            try {
                if ($can($item->permission)) {
                    return $item;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
