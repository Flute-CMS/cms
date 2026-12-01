<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Moderation\Bots\InboxBots;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Events\InboxItemAnnounced;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * How a module says "a record just landed in my queue": the counters on screen stop
 * waiting for their cache, listeners and webhooks hear of it, and an urgent record reaches
 * everyone who works that queue as a site notification and, with its action buttons, in the private chat
 * of whoever linked Telegram or Discord ({@see InboxBots}). An ordinary record notifies nobody.
 * No step may fail the module's own request.
 */
final class InboxAnnouncer
{
    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /** @param list<int|null> $exclude accounts never told: whoever the record is about works the queue too */
    public function announce(string $source, InboxItem $item, array $exclude = []): void
    {
        foreach ([
            static fn() => InboxTally::invalidate(),
            static fn() => events()->dispatch(new InboxItemAnnounced($source, $item), InboxItemAnnounced::NAME),
            fn() => $item->urgent ? $this->notify($source, $item, $exclude) : null,
        ] as $step) {
            try {
                $step();
            } catch (Throwable $e) {
                logs()->warning('Inbox announce step failed: ' . $e->getMessage(), ['source' => $source]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function granting(string $permission): array
    {
        $registry = app(PermissionRegistry::class);

        return array_values(array_unique([
            $permission,
            'admin.boss',
            ...array_filter($registry->names(), static fn(string $name): bool => in_array(
                $permission,
                $registry->resolveImplies([$name]),
                true,
            )),
        ]));
    }

    /** @param list<int|null> $exclude */
    private function notify(string $source, InboxItem $item, array $exclude): void
    {
        $provider = null;
        foreach ($this->registry->providersAs(SurfaceKeys::MODERATION_INBOX, InboxSource::class) as $one) {
            if ($one->key() === $source) {
                $provider = $one;
            }
        }
        if ($provider === null || $provider->permission() === '') {
            return;
        }

        $ids = array_column(
            db()
                ->select('ur.user_id')
                ->distinct()
                ->from('user_roles AS ur')
                ->innerJoin('role_permissions', 'rp')
                ->on('rp.role_id', 'ur.role_id')
                ->innerJoin('permissions', 'p')
                ->on('p.id', 'rp.permission_id')
                ->where('p.name', 'IN', new Parameter(self::granting($provider->permission())))
                ->fetchAll(),
            'user_id',
        );
        $ids = array_values(array_diff(array_map(intval(...), $ids), array_map(intval(...), array_filter($exclude))));
        if ($ids === []) {
            return;
        }

        // Written from someone else's request: each is told in the language of their own account.
        foreach (UserLookup::byLocale($ids) as $locale => $group) {
            notification()->createTextNotificationsForUserIds(
                $group,
                __('staff.notify.urgent_title', ['queue' => __($provider->label(), [], $locale)], $locale),
                $item->title,
                'sl.linear.danger-triangle',
                (string) url('staff') . '?'
                    . http_build_query(['view' => 'queue', 'source' => $source, 'item' => $item->id]),
            );
        }

        app(InboxBots::class)->relay($source, $item, __($provider->label()), $ids);
    }
}
