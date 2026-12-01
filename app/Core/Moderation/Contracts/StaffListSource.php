<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Support\FluteRequest;

/**
 * A standing list a moderator looks things up in and acts on — active bans, watched
 * players. Registered with {@see \Flute\Core\Surfaces\Attributes\StaffList}; its records
 * open in the same panel as a queue record, but nothing here waits for a decision: no
 * counter, nobody takes a record, and the page stays where it is after an action.
 */
interface StaffListSource
{
    /** Stable id, unique among queues and lists: an action addresses the record by it. */
    public function key(): string;

    public function label(): string;

    public function permission(): string;

    /** Newest first. */
    public function page(InboxQuery $query): InboxPage;

    public function item(string $id, Actor $actor): ?InboxItem;

    /**
     * @return mixed a toast text, an {@see \Flute\Admin\UI\Action\ActionResult}, or nothing
     */
    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed;
}
