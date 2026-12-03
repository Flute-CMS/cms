<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\FindsByPlayer;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Players\Actor;

/** The waiting records about one player, across every queue that can find them. */
final class PlayerRecords
{
    public function __construct(
        private readonly Inbox $inbox,
    ) {
    }

    /**
     * @param ?array{0: string, 1: string} $except the record on screen: source key and id
     * @return list<array{source: InboxSource, item: InboxItem}>
     */
    public function of(int $playerId, Actor $actor, ?array $except = null): array
    {
        $entries = [];
        foreach ($this->inbox->sources($actor) as $source) {
            if (!$source instanceof FindsByPlayer) {
                continue;
            }
            $found = $this->inbox->guard($source, static fn(): array => $source->forPlayer($playerId, $actor), []);
            foreach ($found as $item) {
                if ($item instanceof InboxItem && $except !== [$source->key(), $item->id]) {
                    $entries[] = ['source' => $source, 'item' => $item];
                }
            }
        }

        return $entries;
    }
}
