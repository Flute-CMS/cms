<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Support\FluteRequest;

/**
 * One queue of things waiting for a moderator: reports, tickets, reviews on hold.
 * A module registers it with {@see \Flute\Core\Surfaces\Attributes\ModerationInbox} and
 * gets a tab on the shared inbox instead of a screen of its own.
 *
 * The core lets an actor near a source only with {@see permission()}; what the actor may
 * do to one item is the source's call, made again for every request that runs an action.
 */
interface InboxSource
{
    /** Stable id: the tab value and the prefix of an item reference. */
    public function key(): string;

    /** Tab label, a translation key or plain text. */
    public function label(): string;

    public function permission(): string;

    /** Items waiting for this actor. Runs on every page of a signed-in moderator: keep it cheap. */
    public function count(Actor $actor): int;

    /** @return list<InboxFilter> */
    public function filters(Actor $actor): array;

    /** Oldest first: the queue is worked from the top. */
    public function page(InboxQuery $query): InboxPage;

    /** The item as this actor sees it now, or null when it is gone or not theirs. */
    public function item(string $id, Actor $actor): ?InboxItem;

    /**
     * Runs an action the item offered to this actor.
     *
     * @return mixed a toast text, an {@see \Flute\Admin\UI\Action\ActionResult}, or nothing
     */
    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed;
}
