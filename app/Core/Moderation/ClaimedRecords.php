<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Values\ClaimSet;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Players\Actor;

/** The records a moderator took, across every queue they still hold the permission for. */
final class ClaimedRecords
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly InboxClaims $claims,
    ) {
    }

    /** How many the actor holds, without asking the sources: cheap enough for every page. */
    public function count(ClaimSet $claims, Actor $actor): int
    {
        return count($this->permitted($claims, $actor));
    }

    /**
     * The records as they are now; one its source already closed gives the claim back.
     *
     * @return list<array{source: InboxSource, item: InboxItem}>
     */
    public function of(ClaimSet $claims, Actor $actor, ?int $limit = null): array
    {
        $entries = [];
        foreach ($this->permitted($claims, $actor) as [$source, $id]) {
            $item = $this->inbox->item($source->key(), $id, $actor);
            if ($item === null) {
                $this->claims->release($source->key(), $id);

                continue;
            }
            $entries[] = ['source' => $source, 'item' => $item];
            if ($limit !== null && count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
    }

    /** @return list<array{0: InboxSource, 1: string}> */
    private function permitted(ClaimSet $claims, Actor $actor): array
    {
        $sources = [];
        foreach ($this->inbox->sources($actor) as $source) {
            $sources[$source->key()] = $source;
        }

        $held = [];
        foreach ($actor->id() === null ? [] : $claims->of($actor->id()) as $one) {
            if (isset($sources[$one['source']])) {
                $held[] = [$sources[$one['source']], $one['id']];
            }
        }

        return $held;
    }
}
