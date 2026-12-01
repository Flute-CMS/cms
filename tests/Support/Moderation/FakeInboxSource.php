<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Moderation;

use DateTimeImmutable;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Values\Field;

/** A reports queue the way a module would declare one. */
final class FakeInboxSource implements InboxSource
{
    /** @var list<string> ids closed by an action */
    public array $closed = [];

    public ?InboxQuery $lastQuery = null;

    /** @var array<string, string> item id => the tag a selection gave it */
    public array $tagged = [];

    /**
     * @param list<string> $ids
     * @param list<string> $locked items this actor may see but not close
     * @param ?int $playerId the player every item is about
     * @param list<int> $related players named in the evidence
     * @param array<string, int> $players item id => its own player, over $playerId
     * @param bool $excludes whether the queue honours {@see InboxQuery::$exclude}
     * @param bool $tagging whether records also offer a selectable action that asks for input
     */
    public function __construct(
        private readonly string $key = 'reports',
        private readonly string $permission = 'reports.moderate',
        private readonly array $ids = ['1', '2', '3'],
        private readonly array $locked = [],
        private readonly ?int $playerId = null,
        private readonly array $related = [],
        private readonly array $players = [],
        private readonly bool $excludes = false,
        private readonly bool $tagging = false,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'SEAM-SOURCE-' . $this->key;
    }

    public function permission(): string
    {
        return $this->permission;
    }

    public function count(Actor $actor): int
    {
        return count($this->ids) - count($this->closed);
    }

    public function filters(Actor $actor): array
    {
        return [
            new InboxFilter('scope', 'SEAM-FILTER-scope', options: ['mine' => 'Mine', 'all' => 'All'], default: 'mine'),
        ];
    }

    public function page(InboxQuery $query): InboxPage
    {
        $this->lastQuery = $query;
        $items = array_values(array_filter(array_map(
            fn(string $id): ?InboxItem => $this->item($id, $query->actor),
            $this->excludes ? array_diff($this->ids, $query->exclude) : $this->ids,
        )));

        return new InboxPage($items, count($items));
    }

    public function item(string $id, Actor $actor): ?InboxItem
    {
        if (!in_array($id, $this->ids, true) || in_array($id, $this->closed, true)) {
            return null;
        }

        return new InboxItem(
            $id,
            'SEAM-ITEM-' . $id,
            author: 'SEAM-AUTHOR',
            object: 'SEAM-OBJECT',
            url: '/reports/' . $id,
            at: new DateTimeImmutable('-5 minutes'),
            state: 'SEAM-STATE',
            actions: in_array($id, $this->locked, true)
                ? []
                : [
                    new QuickAction('reports.close', 'SEAM-CLOSE', bulk: true),
                    new QuickAction('reports.note', 'SEAM-NOTE'),
                    new QuickAction('reports.purge', 'SEAM-PURGE', elevated: true, bulk: true),
                    ...(
                        $this->tagging
                            ? [
                                new QuickAction('reports.tag', 'SEAM-TAG', bulk: true, fields: [
                                    new Field('tag', 'SEAM-TAG-FIELD', Field::SELECT, required: true, options: [
                                        'a' => 'A',
                                    ]),
                                ]),
                            ]
                            : []
                    ),
                ],
            body: "SEAM-BODY <script>alert(1)</script>\nsecond line",
            facts: [['label' => 'SEAM-FACT', 'value' => 'SEAM-FACT-VALUE']],
            playerId: $this->players[$id] ?? $this->playerId,
            dueAt: $id === '3' ? new DateTimeImmutable('-1 hour') : new DateTimeImmutable('+1 hour'),
            evidence: [
                Evidence::link('SEAM-DEMO', 'https://demo.example.test/m/1?tick=2'),
                Evidence::link('SEAM-UNSAFE', 'javascript:alert(1)'),
                Evidence::quote('SEAM-QUOTE <b>bold</b>', 'SEAM-SPEAKER'),
                Evidence::players('SEAM-RELATED', $this->related),
            ],
        );
    }

    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
    {
        if ($action === 'reports.close') {
            $this->closed[] = $item->id;
        }
        if ($action === 'reports.tag') {
            $this->tagged[$item->id] = (string) $request->input('tag');
        }

        return 'SEAM-DONE';
    }
}
