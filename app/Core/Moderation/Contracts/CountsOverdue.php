<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Players\Actor;

/**
 * An {@see InboxSource} that can tell how many of its waiting items are past their
 * {@see \Flute\Core\Moderation\Values\InboxItem::$dueAt}. Optional: without it the
 * queue shows no overdue number next to its count.
 */
interface CountsOverdue
{
    /** Runs with the queue counts on every moderation page: keep it cheap. */
    public function overdue(Actor $actor): int;
}
