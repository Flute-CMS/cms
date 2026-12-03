<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Moderation;

use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\QueueReader;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\Moderation\FakeInboxSource;
use RuntimeException;

final class InboxTest extends FluteTestCase
{
    private SurfaceRegistry $registry;

    private Inbox $inbox;

    private Actor $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new SurfaceRegistry();
        $history = new InboxHistory(new AuditLogService());
        $this->inbox = new Inbox($this->registry, new InboxClaims($history), $history);
        $this->actor = Actor::guest();
    }

    public function test_source_is_found_and_hidden_without_its_permission(): void
    {
        $source = new FakeInboxSource();
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, $source);
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource('tickets', 'tickets.answer', ['9']));

        self::assertTrue($this->inbox->registered());
        self::assertSame(['reports', 'tickets'], $this->keys($this->allow('reports.moderate', 'tickets.answer')));
        self::assertSame(['reports'], $this->keys($this->allow('reports.moderate')));
        self::assertSame(['reports' => 3], $this->inbox->counts($this->actor, $this->allow('reports.moderate')));
        self::assertSame(
            4,
            array_sum($this->inbox->counts($this->actor, $this->allow('reports.moderate', 'tickets.answer'))),
        );

        $nobody = $this->allow();
        self::assertSame([], $this->keys($nobody));
        self::assertSame([], $this->inbox->counts($this->actor, $nobody));
        self::assertFalse($this->inbox->open($this->actor, $nobody));
        self::assertSame([], $this->inbox->page(new InboxQuery($this->actor, 'reports'), $nobody)->items);
        self::assertNull(
            $source->lastQuery,
            'a source was asked for items on behalf of someone without its permission',
        );
        self::assertNull($this->inbox->item('reports', '1', $this->actor, $nobody));

        $this->expectException(InboxDenied::class);
        try {
            $this->inbox->run('reports', '1', 'reports.close', $this->actor, FluteRequest::create('/'), $nobody);
        } finally {
            self::assertSame([], $source->closed);
        }
    }

    public function test_filters_and_search_reach_the_source_and_unknown_ones_do_not(): void
    {
        $source = new FakeInboxSource();
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, $source);
        $can = $this->allow('reports.moderate');

        $this->inbox->page(
            new InboxQuery($this->actor, 'reports', ['scope' => 'all', 'evil' => 'x'], 'cheater', 2, 10),
            $can,
        );
        self::assertSame(['scope' => 'all'], $source->lastQuery?->filters);
        self::assertSame('cheater', $source->lastQuery->search);
        self::assertSame(10, $source->lastQuery->offset());

        $this->inbox->page(new InboxQuery($this->actor, 'reports', ['scope' => 'nonsense']), $can);
        self::assertSame(
            ['scope' => 'mine'],
            $source->lastQuery->filters,
            'the default applies until a real option is picked',
        );
    }

    public function test_bulk_runs_only_what_each_item_allows(): void
    {
        $source = new FakeInboxSource(locked: ['2']);
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, $source);
        $can = $this->allow('reports.moderate');
        $request = FluteRequest::create('/', 'POST');

        $report = $this->inbox->bulk('reports', ['1', '2', '3', '404'], 'reports.close', $this->actor, $request, $can);
        self::assertSame(['done' => 2, 'skipped' => 2, 'failed' => ['2', '404']], $report);
        self::assertSame(['1', '3'], $source->closed);

        $source->closed = [];
        self::assertSame(
            ['done' => 0, 'skipped' => 2, 'failed' => ['1', '3']],
            $this->inbox->bulk('reports', ['1', '3'], 'reports.note', $this->actor, $request, $can),
            'an action not marked bulk ran over a selection',
        );
        self::assertSame(
            ['done' => 0, 'skipped' => 2, 'failed' => ['1', '3']],
            $this->inbox->bulk('reports', ['1', '3'], 'reports.purge', $this->actor, $request, $can),
            'an action that re-confirms the login ran over a selection',
        );
        self::assertSame(
            ['done' => 0, 'skipped' => 1, 'failed' => ['1']],
            $this->inbox->bulk('reports', ['1'], 'reports.close', $this->actor, $request, $this->allow()),
        );
        self::assertSame([], $source->closed);

        self::assertSame('SEAM-DONE', $this->inbox->run('reports', '1', 'reports.note', $this->actor, $request, $can));
    }

    public function test_broken_source_is_skipped(): void
    {
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, new class implements InboxSource {
            public function key(): string
            {
                return 'broken';
            }

            public function label(): string
            {
                return 'Broken';
            }

            public function permission(): string
            {
                return 'reports.moderate';
            }

            public function count(Actor $actor): int
            {
                throw new RuntimeException('count');
            }

            public function filters(Actor $actor): array
            {
                throw new RuntimeException('filters');
            }

            public function page(InboxQuery $query): InboxPage
            {
                throw new RuntimeException('page');
            }

            public function item(string $id, Actor $actor): ?InboxItem
            {
                throw new RuntimeException('item');
            }

            public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
            {
                throw new RuntimeException('handle');
            }
        });
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource());
        $can = $this->allow('reports.moderate');

        self::assertSame(['reports' => 3], array_filter($this->inbox->counts($this->actor, $can)));
        self::assertSame([], $this->inbox->page(new InboxQuery($this->actor, 'broken'), $can)->items);
        self::assertSame([], $this->inbox->filters('broken', $this->actor, $can));
        self::assertSame(
            ['done' => 0, 'skipped' => 1, 'failed' => ['1']],
            $this->inbox->bulk('broken', ['1'], 'x', $this->actor, FluteRequest::create('/'), $can),
        );
        self::assertCount(3, $this->inbox->page(new InboxQuery($this->actor, 'reports'), $can)->items);
    }

    public function test_activity_source_opens_the_workplace_and_is_gated_the_same_way(): void
    {
        self::assertFalse($this->inbox->registered());
        self::assertFalse($this->inbox->open($this->actor, $this->allow('punish.issue')));

        // How a module declares "what I issued and lifted".
        $this->registry->add(SurfaceKeys::STAFF_ACTIVITY, new class implements StaffActivitySource {
            public function key(): string
            {
                return 'punishments';
            }

            public function label(): string
            {
                return 'SEAM-ACTIVITY';
            }

            public function permission(): string
            {
                return 'punish.issue';
            }

            public function page(Actor $actor, InboxQuery $query): InboxPage
            {
                return new InboxPage([new InboxItem('7', 'SEAM-BAN-7', state: 'lifted')], 1);
            }
        });

        self::assertTrue($this->inbox->open($this->actor, $this->allow('punish.issue')));
        self::assertFalse($this->inbox->open($this->actor, $this->allow('reports.moderate')));
        self::assertSame(
            'SEAM-BAN-7',
            $this->inbox->activity(
                'punishments',
                new InboxQuery($this->actor),
                $this->allow('punish.issue'),
            )->items[0]->title,
        );
        self::assertSame(
            [],
            $this->inbox->activity('punishments', new InboxQuery($this->actor), $this->allow())->items,
        );
    }

    public function test_core_filters_and_order_are_applied_over_the_source_page(): void
    {
        $this->registry->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource());
        $reader = new QueueReader($this->inbox);
        $query = new InboxQuery($this->actor, 'reports');
        $can = $this->allow('reports.moderate');
        $ids = static fn(InboxPage $page): array => array_map(
            static fn(InboxItem $item): string => $item->id,
            $page->items,
        );

        self::assertSame(['1', '2', '3'], $ids($reader->arranged($query, can: $can)));
        self::assertSame(['3'], $ids($reader->arranged($query, [QueueReader::ONLY_OVERDUE], can: $can)));
        self::assertSame(1, $reader->arranged($query, [QueueReader::ONLY_OVERDUE], can: $can)->total);
        self::assertSame([], $ids($reader->arranged($query, [QueueReader::ONLY_URGENT], can: $can)));
        self::assertSame(
            '3',
            $reader->waiting($this->actor, can: $can)[0]['item']->id,
            'the overdue record is not first',
        );
        self::assertSame([], $reader->waiting($this->actor, can: $this->allow()));
    }

    public function test_evidence_drops_unsafe_addresses_and_caps_players(): void
    {
        self::assertTrue(Evidence::link('demo', 'https://demo.example.test/m/1')->usable());
        self::assertTrue(Evidence::link('local', '/demos/1')->usable());
        foreach ([
            'javascript:alert(1)',
            'data:text/html,x',
            '//evil.example.test',
            'ftp://x',
            '/\\evil',
            '',
        ] as $unsafe) {
            self::assertFalse(Evidence::link('x', $unsafe)->usable(), $unsafe);
            self::assertFalse(Evidence::image($unsafe)->usable(), $unsafe);
        }
        self::assertSame([3, 7], Evidence::players('related', [3, 3, 0, -2, 7])->playerIds);
        self::assertCount(20, Evidence::players('many', range(1, 60))->playerIds);
        self::assertFalse(Evidence::players('none', [])->usable());
        self::assertTrue(( new InboxItem('1', 't', dueAt: new \DateTimeImmutable('-1 minute')) )->overdue());
        self::assertFalse(( new InboxItem('1', 't') )->overdue());
    }

    public function test_filter_accepts_only_its_own_options(): void
    {
        $select = new InboxFilter('cat', 'Category', options: ['a' => 'A'], default: null);
        self::assertSame('a', $select->accept('a'));
        self::assertNull($select->accept('b'));
        self::assertNull($select->accept(['a']));

        $toggle = new InboxFilter('mine', 'Mine', InboxFilter::TOGGLE);
        self::assertSame('1', $toggle->accept('on'));
        self::assertNull($toggle->accept('0'));
    }

    /** @return callable(string): bool */
    private function allow(string ...$permissions): callable
    {
        return static fn(string $permission): bool => in_array($permission, $permissions, true);
    }

    /** @return list<string> */
    private function keys(callable $can): array
    {
        return array_map(static fn(InboxSource $s): string => $s->key(), $this->inbox->sources($this->actor, $can));
    }
}
