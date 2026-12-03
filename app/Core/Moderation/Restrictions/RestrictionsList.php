<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Restrictions;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\Contracts\HasIcon;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Support\FluteRequest;

/** "Who may not write right now" on the moderation page, with "Lift". */
final class RestrictionsList implements StaffListSource, HasIcon
{
    public const KEY = 'moderation.restrictions';

    private const SEARCH_MAX = 50;

    public function __construct(
        private readonly WriteRestrictions $restrictions,
        private readonly RestrictionItems $items,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'moderation.lists.restrictions';
    }

    public function icon(): string
    {
        return 'tb.outline.message-off';
    }

    public function permission(): string
    {
        return WriteRestrictions::VIEW_PERMISSION;
    }

    public function page(InboxQuery $query): InboxPage
    {
        $select = $this->restrictions->inForce();
        $search = trim($query->search);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $ids = array_column(
                User::query()
                    ->where(static fn($where) => $where->where('name', 'like', $like)->orWhere('login', 'like', $like))
                    ->limit(self::SEARCH_MAX)
                    ->fetchAll(),
                'id',
            );
            if ($ids === []) {
                return InboxPage::empty();
            }
            $select->where('userId', 'IN', new Parameter($ids));
        }

        $total = ( clone $select )->count();
        $rows = $select->orderBy('id', 'DESC')->limit($query->perPage)->offset($query->offset())->fetchAll();

        return new InboxPage(
            $this->items->of($rows, $query->actor, true),
            $total,
            ( $query->offset() + count($rows) ) < $total,
        );
    }

    public function item(string $id, Actor $actor): ?InboxItem
    {
        $row = ctype_digit($id)
            ? $this->restrictions
                ->inForce()
                ->where('id', (int) $id)
                ->fetchOne()
            : null;

        return $row instanceof WriteRestriction ? $this->items->of([$row], $actor, true)[0] : null;
    }

    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
    {
        $row = WriteRestriction::findByPK((int) $item->id);
        if ($action !== RestrictionItems::LIFT || !$row instanceof WriteRestriction || $actor->user() === null) {
            throw new ModerationDenied('action');
        }

        $this->restrictions->lift($row, $actor->user(), (string) $request->input('note', ''));

        return __('moderation.done.lifted', ['name' => strstr((string) $item->object, ' · ', true) ?: '']);
    }
}
