<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Contracts\FiltersStaffList;
use Flute\Core\Moderation\Contracts\FindsByPlayer;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Contracts\ListsStaff;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Moderation\Contracts\TeamActivitySource;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\PlayerRecords;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\SearchProviders\PlayersSearchProvider;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Servers\Contracts\ServerQuickAction;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\FakeInboxSource;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StaffWorkplaceTest extends IntegrationTestCase
{
    private const SOURCE = 'phpunit_desk';

    /** @var list<object> */
    private array $created = [];

    public function test_records_of_colleagues_are_asked_out_of_the_page_and_named_beside_the_count(): void
    {
        $app = $this->boot();
        $source = new FakeInboxSource(self::SOURCE, 'desk.moderate', excludes: true);
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $source);

        $colleague = $this->become('desk.moderate');
        $app->get(InboxClaims::class)->take(self::SOURCE, '2', $colleague->id);
        $this->become('desk.moderate');

        $html = (string) $this->get($app, '/staff?source=' . self::SOURCE)->getContent();
        self::assertSame(['2'], $source->lastQuery?->exclude, 'the queue was not asked to leave the record out');
        self::assertSame(20, $source->lastQuery?->perPage, 'the whole queue was read to hide one record');
        self::assertStringNotContainsString('SEAM-ITEM-2', $html);
        self::assertStringContainsString(str_replace(':count', '1', __('staff.claim.colleagues')), $html);
        self::assertMatchesRegularExpression(
            '/staff__total">\s*2\s*</',
            $html,
            'the list head does not count what it shows',
        );

        $all = (string) $this->get($app, '/staff?claims=all&source=' . self::SOURCE)->getContent();
        self::assertStringContainsString('SEAM-ITEM-2', $all);
        self::assertStringNotContainsString(str_replace(':count', '1', __('staff.claim.colleagues')), $all);
    }

    public function test_an_action_over_a_selection_reports_what_it_could_not_do(): void
    {
        $app = $this->boot();
        $source = new FakeInboxSource(self::SOURCE, 'desk.moderate', ['1', '2', '3'], locked: ['3']);
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $source);
        $context = PageContext::permissive(['source' => self::SOURCE, 'items' => '1,2,3,404']);
        $offered = static fn() => $app->get(WireRegistry::class)->get(Inbox::ACTIONS_SURFACE)->actions($context);

        $this->become();
        self::assertFalse($offered()->has('reports.close'), 'a selection runs for a user without the right');

        $this->become('desk.moderate');
        self::assertFalse($offered()->has('reports.purge'), 'an elevated action is offered for a selection');
        self::assertFalse($offered()->has('reports.note'), 'an action not marked for a selection is offered for one');
        self::assertFalse($offered()->has(InboxClaims::TAKE), 'a selection can be taken as one record');

        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST'));
        $result = $offered()->get('reports.close')?->run($context, static fn(string $class) => $app->get($class));
        self::assertInstanceOf(ActionResult::class, $result);
        self::assertSame(['1', '2'], $source->closed);

        $events = array_column($result->operations(), 'payload', 'event');
        self::assertSame(['failed' => ['3', '404']], $events['staff:bulk'] ?? null);
        self::assertSame(strtr(__('staff.bulk.done'), [
            ':done' => '2',
            ':total' => '4',
        ]), $events['flute:toast']['message'] ?? null);
        self::assertStringContainsString(
            'picked=3%2C404',
            (string) ( $events['flute:toast']['actions'][0]['href'] ?? '' ),
        );

        $left = (string) $this->get($app, '/staff?source=' . self::SOURCE . '&picked=3,404')->getContent();
        self::assertStringContainsString('SEAM-ITEM-3', $left);
        self::assertStringContainsString(__('staff.bulk.picked'), $left);
    }

    public function test_an_action_with_input_asks_once_for_the_whole_selection(): void
    {
        $app = $this->boot();
        $source = new FakeInboxSource(self::SOURCE, 'desk.moderate', tagging: true);
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $source);
        $surface = $app->get(WireRegistry::class)->get(Inbox::ACTIONS_SURFACE);
        $this->become('desk.moderate');

        $form = (string) $surface->renderFragment(QuickActionSurface::FORM, PageContext::permissive([
            'source' => self::SOURCE,
            'items' => '1,3',
            'action' => 'reports.tag',
        ]));
        self::assertStringContainsString('SEAM-TAG-FIELD', $form);
        self::assertMatchesRegularExpression('/name="items"\s+value="1,3"/', $form, 'the form lost the selection');
        self::assertSame(1, substr_count($form, '<form'), 'the form is asked per record');

        $empty = PageContext::permissive(['source' => self::SOURCE, 'items' => '1,3']);
        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST'));
        $refused = $surface->actions($empty)->get('reports.tag')?->run($empty, static fn(string $class) => $app->get(
            $class,
        ));
        self::assertFalse($refused?->isOk(), 'a selection ran without the required input');
        self::assertSame([], $source->tagged);

        $filled = PageContext::permissive(['source' => self::SOURCE, 'items' => '1,3', 'tag' => 'a']);
        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST', ['tag' => 'a']));
        $surface->actions($filled)->get('reports.tag')?->run($filled, static fn(string $class) => $app->get($class));
        self::assertSame(['1' => 'a', '3' => 'a'], $source->tagged);
    }

    public function test_a_list_opens_with_its_right_and_runs_its_actions_without_claims(): void
    {
        $app = $this->boot();
        $list = new class implements StaffListSource, FiltersStaffList {
            /** @var list<string> */
            public array $lifted = [];

            /** @var array<string, string> */
            public array $asked = [];

            public function filters(Actor $actor): array
            {
                return [new InboxFilter(
                    'period',
                    'SEAM-PERIOD',
                    options: ['7' => 'SEAM-WEEK', '30' => 'SEAM-MONTH'],
                    default: '7',
                )];
            }

            public function key(): string
            {
                return 'phpunit_bans';
            }

            public function label(): string
            {
                return 'SEAM-LIST';
            }

            public function permission(): string
            {
                return 'desk.bans';
            }

            public function page(InboxQuery $query): InboxPage
            {
                $this->asked = $query->filters;

                return new InboxPage(array_values(array_filter([$this->item('b1', $query->actor)])), 1);
            }

            public function item(string $id, Actor $actor): ?InboxItem
            {
                return (
                    $id !== 'b1' || $this->lifted !== []
                        ? null
                        : new InboxItem('b1', 'SEAM-BAN', actions: [new QuickAction('lift', 'SEAM-LIFT')])
                );
            }

            public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
            {
                $this->lifted[] = $item->id;

                return 'SEAM-LIFTED';
            }
        };
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::STAFF_LIST, $list);
        $context = PageContext::permissive(['source' => 'phpunit_bans', 'item' => 'b1']);
        $offered = static fn() => $app->get(WireRegistry::class)->get(Inbox::ACTIONS_SURFACE)->actions($context);

        $this->become('desk.other');
        self::assertFalse($app->get(Inbox::class)->opensFor(Actor::fromUser(user()->getCurrentUser())));
        self::assertSame(403, $this->get($app, '/staff?view=list&source=phpunit_bans')->getStatusCode());
        self::assertFalse($offered()->has('lift'), 'a list action runs without the list right');

        $this->become('desk.bans');
        $page = $this->get($app, '/staff?view=list&source=phpunit_bans&item=b1');
        self::assertSame(200, $page->getStatusCode());
        $html = (string) $page->getContent();
        self::assertStringContainsString('SEAM-LIST', $html);
        self::assertStringContainsString('data-wire-action="lift"', $html);
        self::assertStringNotContainsString(InboxClaims::TAKE, $html, 'a list record can be taken');
        self::assertStringNotContainsString('data-wire-param-next', $html, 'a list action moves on to another record');
        self::assertSame(['period' => '7'], $list->asked, 'the declared default applies until another value is picked');
        self::assertStringContainsString('name="f[period]"', $html, 'the list offers its filter');
        $this->get($app, '/staff?view=list&source=phpunit_bans&f[period]=30&f[other]=x');
        self::assertSame(['period' => '30'], $list->asked);
        $this->get($app, '/staff?view=list&source=phpunit_bans&f[period]=999');
        self::assertSame(['period' => '7'], $list->asked, 'a value the list does not offer is not passed on');
        self::assertFalse($offered()->has(InboxClaims::TAKE));

        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST'));
        $offered()->get('lift')?->run($context, static fn(string $class) => $app->get($class));
        self::assertSame(['b1'], $list->lifted);
        self::assertStringContainsString(
            __('staff.gone_title'),
            (string) $this->get($app, '/staff?view=list&source=phpunit_bans&item=b1')->getContent(),
        );
    }

    public function test_a_selection_in_a_list_asks_the_login_once_and_checks_every_record(): void
    {
        $app = $this->boot();
        $list = new class implements StaffListSource {
            /** @var list<string> */
            public array $lifted = [];

            public function key(): string
            {
                return 'phpunit_bulk_bans';
            }

            public function label(): string
            {
                return 'SEAM-BULK-LIST';
            }

            public function permission(): string
            {
                return 'desk.bans';
            }

            public function page(InboxQuery $query): InboxPage
            {
                return new InboxPage(
                    array_values(array_filter(array_map(fn(string $id): ?InboxItem => $this->item(
                        $id,
                        $query->actor,
                    ), ['l1', 'l2', 'l3']))),
                    3,
                );
            }

            public function item(string $id, Actor $actor): ?InboxItem
            {
                if (!in_array($id, ['l1', 'l2', 'l3'], true) || in_array($id, $this->lifted, true)) {
                    return null;
                }

                // The third ban is not this moderator's to lift over a selection: one at a time only.
                return new InboxItem($id, 'SEAM-BAN-' . $id, actions: [
                    new QuickAction('lift', 'SEAM-LIFT', elevated: true, bulk: $id !== 'l3'),
                    new QuickAction('note', 'SEAM-NOTE'),
                ]);
            }

            public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
            {
                $this->lifted[] = $item->id;

                return null;
            }
        };
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::STAFF_LIST, $list);
        $context = PageContext::permissive(['source' => 'phpunit_bulk_bans', 'items' => 'l1,l2,l3,404']);
        $offered = static fn() => $app->get(WireRegistry::class)->get(Inbox::ACTIONS_SURFACE)->actions($context);

        $this->become('desk.other');
        self::assertFalse($offered()->has('lift'), 'a selection of a list runs without the list right');

        $this->become('desk.bans');
        $html = (string) $this->get($app, '/staff?view=list&source=phpunit_bulk_bans')->getContent();
        self::assertSame(
            2,
            substr_count($html, 'data-staff-check="l'),
            'rows that offer the action are not selectable',
        );
        self::assertStringContainsString('data-staff-bulkbar', $html);
        self::assertStringContainsString('data-staff-source="phpunit_bulk_bans"', $html);

        self::assertFalse($offered()->has('note'), 'an action not marked for a selection is offered for one');
        $lift = $offered()->get('lift');
        self::assertNotNull($lift);
        self::assertTrue($lift->needsElevation($context), 'the batch runs without confirming the login');

        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST'));
        $result = $lift->run($context, static fn(string $class) => $app->get($class));
        self::assertSame(['l1', 'l2'], $list->lifted);
        $events = array_column($result->operations(), 'payload', 'event');
        self::assertSame(['failed' => ['l3', '404']], $events['staff:bulk'] ?? null);
        self::assertSame(strtr(__('staff.bulk.done'), [
            ':done' => '2',
            ':total' => '4',
        ]), $events['flute:toast']['message']);
        self::assertContains(
            'moderation.inbox.action',
            array_column($app->get(InboxHistory::class)->of('phpunit_bulk_bans', 'l1'), 'event'),
            'a record of the batch left no history',
        );
    }

    public function test_open_records_of_a_player_come_from_queues_that_can_find_them(): void
    {
        $app = $this->boot();
        $finder = new class implements InboxSource, FindsByPlayer {
            public function key(): string
            {
                return 'phpunit_finder';
            }

            public function label(): string
            {
                return 'SEAM-FINDER';
            }

            public function permission(): string
            {
                return 'desk.moderate';
            }

            public function count(Actor $actor): int
            {
                return 2;
            }

            public function filters(Actor $actor): array
            {
                return [];
            }

            public function page(InboxQuery $query): InboxPage
            {
                return new InboxPage($this->forPlayer(7, $query->actor), 2);
            }

            public function item(string $id, Actor $actor): ?InboxItem
            {
                return new InboxItem($id, 'SEAM-ABOUT-' . $id, playerId: 7);
            }

            public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
            {
                return null;
            }

            public function forPlayer(int $playerId, Actor $actor): array
            {
                return $playerId === 7 ? [$this->item('a', $actor), $this->item('b', $actor)] : [];
            }
        };
        $registry = $app->get(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::MODERATION_INBOX, $finder);
        $registry->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource(self::SOURCE, 'desk.moderate'));
        $records = $app->get(PlayerRecords::class);

        self::assertSame([], $records->of(7, Actor::fromUser($this->become())), 'records leaked past the queue right');

        $actor = Actor::fromUser($this->become('desk.moderate'));
        self::assertSame(
            ['a', 'b'],
            array_map(static fn(array $entry): string => $entry['item']->id, $records->of(7, $actor)),
        );
        self::assertSame(
            ['b'],
            array_map(
                static fn(array $entry): string => $entry['item']->id,
                $records->of(7, $actor, ['phpunit_finder', 'a']),
            ),
            'the record on screen is listed among the others',
        );
        self::assertSame([], $records->of(8, $actor));
    }

    public function test_fresh_counters_are_short_json_for_moderators_only(): void
    {
        $app = $this->boot();
        $app->get(SurfaceRegistry::class)->add(
            SurfaceKeys::MODERATION_INBOX,
            new FakeInboxSource(self::SOURCE, 'desk.moderate'),
        );

        $this->become();
        self::assertSame(403, $this->get($app, '/staff/pulse')->getStatusCode());

        $moderator = $this->become('desk.moderate');
        $app->get(InboxClaims::class)->take(self::SOURCE, '1', $moderator->id);
        $pulse = $this->get($app, '/staff/pulse');
        self::assertSame(200, $pulse->getStatusCode());
        self::assertStringContainsString('no-store', (string) $pulse->headers->get('Cache-Control'));
        $data = json_decode((string) $pulse->getContent(), true);
        self::assertSame(3, $data['waiting']);
        self::assertSame([self::SOURCE => 3], $data['counts']);
        self::assertSame(1, $data['working']);
        self::assertArrayHasKey('online', $data);
    }

    public function test_the_member_filter_lists_whoever_the_feed_names(): void
    {
        $app = $this->boot();
        $feed = new class implements StaffActivitySource, TeamActivitySource, ListsStaff {
            public function key(): string
            {
                return 'phpunit_feed';
            }

            public function label(): string
            {
                return 'SEAM-FEED';
            }

            public function permission(): string
            {
                return 'desk.punish';
            }

            public function page(Actor $actor, InboxQuery $query): InboxPage
            {
                return InboxPage::empty();
            }

            public function teamPage(Actor $viewer, InboxQuery $query, ?int $staffUserId = null): InboxPage
            {
                return new InboxPage([new InboxItem('1', 'SEAM-TEAM-ROW')], 1);
            }

            public function staff(Actor $viewer): array
            {
                return [901 => 'SEAM-MEMBER-BEYOND-PAGE-ONE', 902 => 'SEAM-MEMBER-TWO'];
            }
        };
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::STAFF_ACTIVITY, $feed);

        $this->become('desk.punish', Inbox::TEAM_PERMISSION);
        $html = (string) $this->get($app, '/staff?view=team')->getContent();
        self::assertStringContainsString('SEAM-MEMBER-BEYOND-PAGE-ONE', $html);
        self::assertStringContainsString('SEAM-MEMBER-TWO', $html);
    }

    public function test_players_are_searched_for_moderators_only(): void
    {
        $app = $this->boot();
        $app->get(SurfaceRegistry::class)->add(
            SurfaceKeys::MODERATION_INBOX,
            new FakeInboxSource(self::SOURCE, 'desk.moderate'),
        );
        $player = new Player();
        $player->name = 'PHPUnitDesk' . bin2hex(random_bytes(3));
        $player->saveOrFail();
        $this->created[] = $player;
        $provider = new PlayersSearchProvider();
        $query = new SearchQuery($player->name, $player->name, mb_strtolower($player->name), 10);

        $this->become();
        self::assertFalse($provider->isEnabledByDefault());
        self::assertSame([], $provider->search($query), 'players are searchable without the moderation page');

        $this->become('desk.moderate');
        self::assertTrue($provider->isEnabledByDefault());
        $found = $provider->search($query);
        self::assertCount(1, $found);
        self::assertSame($player->name, $found[0]->title);
        self::assertStringEndsWith('/staff?player=' . $player->id, $found[0]->url);
    }

    public function test_a_linked_player_found_by_the_middle_of_a_name_is_not_dropped_as_shown_among_users(): void
    {
        $app = $this->boot();
        $app->get(SurfaceRegistry::class)->add(
            SurfaceKeys::MODERATION_INBOX,
            new FakeInboxSource(self::SOURCE, 'desk.moderate'),
        );
        $tag = 'Dragon' . bin2hex(random_bytes(3));
        $user = $this->become('desk.moderate');
        $user->name = 'PHPUnitSuper' . $tag;
        $user->saveOrFail();
        $player = new Player();
        $player->name = $user->name;
        $player->saveOrFail();
        $this->created[] = $player;
        db()
            ->insert('player_identities')
            ->values([
                'player_id' => $player->id,
                'type' => PlayerIdentity::TYPE_USER,
                'external_ref' => (string) $user->id,
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();
        $provider = new PlayersSearchProvider();
        $search = static fn(string $term): array => $provider->search(
            new SearchQuery($term, $term, mb_strtolower($term), 10),
        );

        try {
            self::assertSame([$player->name], array_map(static fn($row) => $row->title, $search($tag)));
            self::assertSame([], $search($user->name), 'the users search shows this person by the start of the name');
        } finally {
            db()->delete('player_identities', ['player_id' => $player->id])->run();
        }
    }

    public function test_server_actions_outside_the_admin_keep_the_admin_gate(): void
    {
        $app = $this->boot();
        $action = new class implements ServerQuickAction {
            public function getAction(Server $server, Actor $actor): ?QuickAction
            {
                return new QuickAction('desk.say', 'SEAM-SAY');
            }

            public function handle(Server $server, FluteRequest $request): mixed
            {
                return 'SEAM-SAID';
            }
        };
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::SERVER_QUICK_ACTION, $action);
        $server = new Server();
        $server->id = 990001;
        $card = $app->get(ServerCard::class);
        $offered = static fn(User $user): array => array_map(
            static fn(array $entry): string => $entry['action']->id,
            $card->runnable($server, Actor::fromUser($user)),
        );

        self::assertNotContains(
            'desk.say',
            $offered($this->become('desk.moderate')),
            'a moderator without the server right runs server actions',
        );
        self::assertContains('desk.say', $offered($this->become('admin.servers')));
    }

    protected function tearDown(): void
    {
        try {
            db()->delete('inbox_claims')->where('source', self::SOURCE)->run();
            db()->delete('audit_logs')->where('entity', 'inbox')->run();
            user()->clearCurrentUser();
            foreach (array_reverse($this->created) as $row) {
                $row->delete();
            }
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }

        parent::tearDown();
    }

    private function boot(): App
    {
        $app = $this->bootApp('/staff');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }

    private function get(App $app, string $path): Response
    {
        $request = FluteRequest::create($path, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    private function become(string ...$permissions): User
    {
        $role = new Role();
        $role->name = 'phpunit_desk_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $this->created[] = $role;
        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            if (!$permission instanceof Permission) {
                $permission = new Permission();
                $permission->name = $name;
                $permission->desc = $name;
                $permission->save();
                $this->created[] = $permission;
            }
            $role->addPermission($permission);
        }
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Desk Account';
        $user->email = 'phpunit_desk_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->save();
        $this->created[] = $user;
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return $user;
    }
}
