<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Players\Actor;
use Throwable;

/**
 * The numbers of the inbox, kept for a moment: they are on every page of a signed-in
 * moderator (menu, header button) and asked again on every move between records.
 */
final class InboxTally
{
    private const TTL = 30;
    private const EPOCH = 'moderation_inbox_epoch';

    public function __construct(
        private readonly Inbox $inbox,
    ) {
    }

    /**
     * Waiting and overdue numbers per queue.
     *
     * @return array{counts: array<string, int>, overdue: array<string, int>}
     */
    public function tally(Actor $actor): array
    {
        $compute = fn(): array => [
            'counts' => $this->inbox->counts($actor),
            'overdue' => $this->inbox->overdue($actor),
        ];
        $sources = $this->inbox->sources($actor);
        if ($actor->id() === null || $sources === []) {
            return $compute();
        }

        try {
            $kept = cache()->callback(self::key($actor, $sources) . '_tally', $compute, self::TTL);

            if (is_array($kept) && is_array($kept['counts'] ?? null) && is_array($kept['overdue'] ?? null)) {
                return ['counts' => $kept['counts'], 'overdue' => $kept['overdue']];
            }

            return $compute();
        } catch (Throwable) {
            return $compute();
        }
    }

    /** The one number on the menu and the header button. */
    public function count(Actor $actor): int
    {
        $sources = $this->inbox->sources($actor);
        if ($actor->id() === null || $sources === []) {
            return 0;
        }

        $compute = fn(): int => array_sum($this->inbox->counts($actor));

        try {
            return (int) cache()->callback(self::key($actor, $sources), $compute, self::TTL);
        } catch (Throwable) {
            return $compute();
        }
    }

    /** Everyone's numbers are counted afresh on their next page: a record arrived. */
    public static function invalidate(): void
    {
        cache()->set(self::EPOCH, hrtime(true), 86400);
    }

    /** @param list<InboxSource> $sources the actor's permitted sources */
    public static function forget(Actor $actor, array $sources): void
    {
        try {
            $key = self::key($actor, $sources);
            cache()->delete($key);
            cache()->delete($key . '_tally');
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the count expires on its own within TTL
        }
    }

    /**
     * Keyed by the permitted sources: a revoked right must not keep its number on screen.
     *
     * @param list<InboxSource> $sources
     */
    private static function key(Actor $actor, array $sources): string
    {
        $keys = array_map(static fn(InboxSource $source): string => $source->key(), $sources);

        return 'moderation_inbox_count_'
        . (int) $actor->id()
        . '_'
        . md5(implode(',', $keys) . '|' . (string) cache()->get(self::EPOCH, 0));
    }
}
