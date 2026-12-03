<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Restrictions;

use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\Contracts\HasIcon;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Contracts\TeamActivitySource;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;

/** The restrictions a staff member issued or lifted, in "My actions" and "Whole team". */
final class RestrictionsActivity implements StaffActivitySource, TeamActivitySource, HasIcon
{
    public const KEY = 'moderation.restrictions.issued';

    public function __construct(
        private readonly RestrictionItems $items,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'moderation.activity.restrictions';
    }

    public function icon(): string
    {
        return 'tb.outline.message-off';
    }

    public function permission(): string
    {
        return WriteRestrictions::VIEW_PERMISSION;
    }

    public function page(Actor $actor, InboxQuery $query): InboxPage
    {
        $id = $actor->id();

        return $id === null
            ? InboxPage::empty()
            : $this->read(WriteRestriction::query()->where(
                static fn($where) => $where->where('createdBy', $id)->orWhere('liftedBy', $id),
            ), $query);
    }

    public function teamPage(Actor $viewer, InboxQuery $query, ?int $staffUserId = null): InboxPage
    {
        $select = WriteRestriction::query();

        return $this->read(
            $staffUserId === null ? $select->where('createdBy', '!=', null) : $select->where('createdBy', $staffUserId),
            $query,
        );
    }

    /** @param \Cycle\ORM\Select<WriteRestriction> $select */
    private function read(\Cycle\ORM\Select $select, InboxQuery $query): InboxPage
    {
        $total = ( clone $select )->count();
        $rows = $select->orderBy('id', 'DESC')->limit($query->perPage)->offset($query->offset())->fetchAll();

        return new InboxPage(
            $this->items->of($rows, $query->actor),
            $total,
            ( $query->offset() + count($rows) ) < $total,
        );
    }
}
