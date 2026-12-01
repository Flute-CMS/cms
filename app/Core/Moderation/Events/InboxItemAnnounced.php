<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Events;

use Flute\Core\Moderation\Values\InboxItem;

/** A module told the core a new record landed in one of its queues. */
final class InboxItemAnnounced
{
    public const NAME = 'flute.moderation.item_announced';

    public function __construct(
        public readonly string $source,
        public readonly InboxItem $item,
    ) {
    }
}
