<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\Inbox\Pages\InboxPage;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\App;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Bots\InboxCommand;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Contracts\TeamActivitySource;
use Flute\Core\Moderation\Controllers\StaffController;
use Flute\Core\Moderation\Events\InboxItemAnnounced;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxAnnouncer;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxTally;
use Flute\Core\Moderation\OnlineRoster;
use Flute\Core\Moderation\StaffNotes;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage as InboxItems;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\PlayerPanelSection;
use Flute\Core\Players\PlayerAvatars;
use Flute\Core\Players\Values\PanelRow;
use Flute\Core\Players\Values\PanelSection;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\FakeInboxSource;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModerationInboxTest extends IntegrationTestCase
{
    /** Reads of one move between two records of a queue, the record's player included. */
    private const PANEL_QUERY_BUDGET = 12;

    /** @var list<object> */
    private array $created = [];

    /** @var list<Server> */
    private array $servers = [];

    public function test_staff_page_is_closed_to_guests_and_users_and_open_to_a_moderator_without_admin(): void
    {
        $app = $this->boot('/staff');

        try {
            $source = new FakeInboxSource();
            $surfaces = $app->get(SurfaceRegistry::class);
            $surfaces->add(SurfaceKeys::MODERATION_INBOX, $source);
            $surfaces->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource('tickets', 'tickets.answer', ['9']));
            $surfaces->add(SurfaceKeys::STAFF_ACTIVITY, new class implements StaffActivitySource {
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
                    return 'seam.punish';
                }

                public function page(Actor $actor, InboxQuery $query): InboxItems
                {
                    return new InboxItems([new InboxItem('7', 'SEAM-BAN-BY-' . $actor->id(), state: 'SEAM-LIFTED')], 1);
                }
            });

            user()->clearCurrentUser();
            foreach (['/staff', '/staff/peek'] as $path) {
                $guest = $this->get($app, $path, ['HTTP_ACCEPT' => 'application/json']);
                self::assertSame(401, $guest->getStatusCode(), $path);
                self::assertStringNotContainsString('SEAM-', (string) $guest->getContent());
            }

            $plain = $this->become();
            foreach (['/staff', '/staff?source=reports&item=1', '/staff?view=online', '/staff/peek'] as $path) {
                $denied = $this->get($app, $path);
                self::assertSame(403, $denied->getStatusCode(), $path);
                self::assertStringNotContainsString('SEAM-', (string) $denied->getContent());
            }
            self::assertFalse(
                $this->itemActions($app, '1')->has('reports.close'),
                'a user without the right reached the action by name',
            );
            self::assertSame([], $this->staffMenu($app, $plain));

            $moderator = $this->become('reports.moderate');
            self::assertFalse(user()->can('admin'));
            $page = $this->get($app, '/staff?q=cheater&f[scope]=all&f[evil]=1');
            $html = (string) $page->getContent();

            self::assertSame(200, $page->getStatusCode());
            self::assertSame('cheater', $source->lastQuery?->search);
            self::assertSame(['scope' => 'all'], $source->lastQuery->filters);
            foreach ([
                'SEAM-ITEM-1',
                'SEAM-AUTHOR',
                'SEAM-OBJECT',
                'SEAM-STATE',
                'SEAM-CLOSE',
                'SEAM-FILTER-scope',
            ] as $shown) {
                self::assertStringContainsString($shown, $html);
            }
            self::assertStringContainsString('data-wire-surface="' . Inbox::ACTIONS_SURFACE . '"', $html);
            self::assertStringContainsString('data-wire-action="reports.close"', $html);
            self::assertStringContainsString('data-wire-param-item="1"', $html);
            self::assertStringNotContainsString('SEAM-ACTIVITY', $html);
            self::assertStringNotContainsString('SEAM-BAN', $html, 'an activity feed leaked past its permission');
            self::assertStringNotContainsString(
                'SEAM-SOURCE-tickets',
                $html,
                'a queue without its permission got a view',
            );

            foreach ([
                'SEAM-FACT-VALUE',
                'SEAM-DEMO',
                'SEAM-SPEAKER',
                'SEAM-BODY &lt;script&gt;',
                'SEAM-QUOTE &lt;b&gt;',
            ] as $shown) {
                self::assertStringContainsString($shown, $html);
            }
            self::assertStringNotContainsString('SEAM-UNSAFE', $html);
            self::assertStringNotContainsString('javascript:alert', $html);

            $second = (string) $this->get($app, '/staff?source=reports&item=2')->getContent();
            self::assertStringContainsString('data-wire-param-item="2"', $second);
            self::assertStringNotContainsString('data-wire-param-item="1"', $second);
            self::assertStringContainsString(
                'name="next" value="item=3&amp;',
                $second,
                'the action does not name the record to open next',
            );

            $overdue = (string) $this->get($app, '/staff?source=reports&only[overdue]=1')->getContent();
            self::assertStringContainsString('SEAM-ITEM-3', $overdue);
            self::assertStringNotContainsString(
                'SEAM-ITEM-1',
                $overdue,
                'the core overdue filter let a record in time through',
            );

            $foreign = $this->get($app, '/staff?source=tickets&item=9');
            self::assertSame(403, $foreign->getStatusCode(), 'a foreign queue opened by its address');
            self::assertStringNotContainsString('SEAM-ITEM-9', (string) $foreign->getContent());

            $unknown = $this->get($app, '/staff?source=no_such_queue');
            self::assertSame(200, $unknown->getStatusCode(), 'a stale address did not fall back to the first queue');

            $peek = $this->get($app, '/staff/peek');
            self::assertSame(200, $peek->getStatusCode());
            self::assertStringContainsString('SEAM-ITEM-3', (string) $peek->getContent());
            self::assertStringContainsString('item=3', (string) $peek->getContent());
            self::assertStringNotContainsString(
                'SEAM-ITEM-9',
                (string) $peek->getContent(),
                'a foreign queue leaked into the header',
            );
            self::assertStringNotContainsString(
                'data-wire-action',
                (string) $peek->getContent(),
                'the header list offers actions',
            );

            $menu = $this->staffMenu($app, $moderator);
            self::assertCount(1, $menu);
            self::assertSame(3, (int) $menu[0]->counter);

            $close = $this->itemActions($app, '1')->get('reports.close');
            self::assertNotNull($close);
            $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST'));
            $close->run(
                PageContext::permissive(['source' => 'reports', 'item' => '1']),
                static fn(string $class) => $app->get($class),
            );
            self::assertSame(['1'], $source->closed);
            self::assertFalse(
                $this->itemActions($app, '1')->has('reports.close'),
                'a closed item still offers its action',
            );
            $gone = (string) $this->get($app, '/staff?source=reports&item=1')->getContent();
            self::assertStringNotContainsString('data-wire-param-item="1"', $gone, 'a closed record still opens');
            self::assertStringContainsString(
                __('staff.gone_title'),
                $gone,
                'a closed record is not said to be handled',
            );
            self::assertStringNotContainsString(
                'data-wire-param-item=',
                $gone,
                'another record took its place silently',
            );
            self::assertStringContainsString('SEAM-ITEM-2', $gone, 'the queue is not listed beside the handled record');

            $officer = $this->become('seam.punish');
            $feed = (string) $this->get($app, '/staff')->getContent();
            self::assertStringContainsString('SEAM-BAN-BY-' . $officer->id, $feed);
            self::assertStringContainsString('SEAM-LIFTED', $feed);
            self::assertStringNotContainsString(
                'SEAM-ITEM',
                $feed,
                'the inbox leaked to someone with only an activity right',
            );
        } finally {
            $this->cleanUp();
        }
    }

    public function test_staff_player_search_finds_by_nick_and_steam_and_shows_only_public_data(): void
    {
        $app = $this->boot('/staff');

        try {
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource(ids: []));

            $steam = '7656119' . random_int(8000000000, 8999999999);
            $nick = 'PHPUnitStaff' . bin2hex(random_bytes(3));
            $owner = $this->account();
            $player = new Player();
            $player->name = $nick;
            $player->saveOrFail();
            $this->created[] = $player;
            foreach ([
                [PlayerIdentity::TYPE_STEAM, $steam],
                [PlayerIdentity::TYPE_GAME_USER, 'secret-game-ref-' . $owner->id],
            ] as [$type, $ref]) {
                $identity = new PlayerIdentity();
                $identity->player = $player;
                $identity->type = $type;
                $identity->externalRef = $ref;
                $identity->saveOrFail();
                $this->created[] = $identity;
            }

            $this->become('reports.moderate');

            foreach ([$nick, substr($nick, 0, 14), $steam] as $term) {
                $found = $this->get($app, '/staff?find=' . rawurlencode($term) . '&player=' . $player->id);
                $html = (string) $found->getContent();
                self::assertSame(
                    200,
                    $found->getStatusCode(),
                    trim(strip_tags(substr($html, (int) strpos($html, '<main'), 3000))),
                );
                self::assertStringContainsString($nick, $html, 'not found by ' . $term);
                self::assertStringContainsString('player=' . $player->id, $html, 'the result does not open the player');
                self::assertStringContainsString($steam, $html, 'the public game id is not on the panel');
                self::assertStringContainsString('/players/' . $player->id . '"', $html);
                foreach (['secret-game-ref', $owner->email, 'admin/players/'] as $private) {
                    self::assertStringNotContainsString($private, $html, $private . ' leaked into the staff search');
                }
            }

            $none = (string) $this->get(
                $app,
                '/staff?find=' . rawurlencode('nobody-' . bin2hex(random_bytes(6))),
            )->getContent();
            self::assertStringContainsString(__('staff.player.none_title'), $none);
            self::assertStringContainsString(__('staff.inbox.empty_title'), $none);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_online_view_lists_linked_servers_and_opens_a_player_without_a_queue(): void
    {
        $app = $this->boot('/staff');

        try {
            $steam = '7656119' . random_int(8000000000, 8999999999);
            $nick = 'PHPUnitOnline' . bin2hex(random_bytes(3));
            $player = new Player();
            $player->name = $nick;
            $player->saveOrFail();
            $this->created[] = $player;
            $identity = new PlayerIdentity();
            $identity->player = $player;
            $identity->type = PlayerIdentity::TYPE_STEAM;
            $identity->externalRef = $steam;
            $identity->saveOrFail();
            $this->created[] = $identity;

            $live = $this->server('PHPUnit Live');
            $silent = $this->server('PHPUnit Silent');
            LinkLiveState::put($live->id, [
                'at' => time(),
                'interval' => 30,
                'max_players' => 24,
                'metrics' => ['map' => 'seam_map'],
                'players' => [
                    ['identity' => ['type' => 'steam', 'value' => $steam], 'name' => 'SEAM-LIVE-NAME', 'ping' => 37],
                    [
                        'identity' => ['type' => 'steam', 'value' => '76561198999999990'],
                        'name' => 'SEAM-STRANGER',
                        'ping' => 90,
                    ],
                ],
            ]);

            $this->become('admin');
            $page = $this->get($app, '/staff');
            $html = (string) $page->getContent();
            self::assertSame(200, $page->getStatusCode());
            foreach ([
                $live->name,
                $silent->name,
                'SEAM-LIVE-NAME',
                'SEAM-STRANGER',
                'seam_map',
                __('staff.online.no_link'),
            ] as $shown) {
                self::assertStringContainsString($shown, $html);
            }
            self::assertStringContainsString('player=' . $player->id, $html, 'a known player is not selectable');
            self::assertSame(1, substr_count($html, 'data-staff-row'), 'a player the site has not stored got a link');

            $roster = $app->get(OnlineRoster::class);
            self::assertSame(2, $roster->count());

            $panel = (string) $this->get(
                $app,
                '/staff?view=online&player=' . $player->id . '&server=' . $live->id,
            )->getContent();
            self::assertStringContainsString($steam, $panel);
            self::assertStringContainsString('/players/' . $player->id . '"', $panel);

            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource(
                playerId: $player->id,
                related: [$player->id],
            ));
            $outsider = (string) $this->get($app, '/staff?source=reports&item=1')->getContent();
            self::assertStringNotContainsString(
                'SEAM-RELATED',
                $outsider,
                'evidence leaked past the source permission',
            );
            $this->become('reports.moderate');
            $record = (string) $this->get($app, '/staff?source=reports&item=1')->getContent();
            self::assertStringContainsString('SEAM-RELATED', $record);
            self::assertStringContainsString($nick, $record);
            self::assertStringNotContainsString('admin/players/', $record);

            $app->get(SurfaceRegistry::class)->add(
                SurfaceKeys::PLAYER_PANEL_SECTION,
                new class implements PlayerPanelSection {
                    public function provide(Player $player, Actor $viewer): ?PanelSection
                    {
                        return new PanelSection('seam', 'SEAM-SECTION', [new PanelRow(
                            'SEAM-SECTION-ROW',
                            'same address',
                        )]);
                    }
                },
                0,
                'seam.section',
            );
            self::assertStringNotContainsString(
                'SEAM-SECTION',
                (string) $this->get($app, '/staff?source=reports&item=1')->getContent(),
                'a panel section leaked past its permission',
            );
            $this->become('reports.moderate', 'seam.section');
            self::assertStringContainsString(
                'SEAM-SECTION-ROW',
                (string) $this->get($app, '/staff?source=reports&item=1')->getContent(),
            );
        } finally {
            foreach ($this->servers as $server) {
                cache()->delete(CacheKeys::linkServer($server->id));
            }
            $this->cleanUp();
        }
    }

    public function test_admin_inbox_lists_runs_and_bulk_runs_only_what_the_viewer_may(): void
    {
        $app = $this->boot('/admin/inbox');

        try {
            $page = new InboxPage();
            $ctx = static fn(array $input = []): PageContext => new PageContext(
                $input,
                [],
                static fn(array $permissions): bool => user()->can($permissions),
            );
            $render =
                static fn(PageContext $c): string => \Flute\Admin\UI\Support\AdminUI::renderer()->render($page->schema(
                    $c,
                ));

            $nav = static fn(): array => array_merge(...array_map(
                static fn(array $group): array => array_column($group['items'], 'key'),
                \Flute\Admin\UI\Shell\ProductShell::navigationTree(static fn(string $cap): bool => user()->can($cap)),
            ));

            $this->become('admin');
            $app->get(AdminPanel::class)->initialize();
            // An installed module may already contribute a queue; the bare state exists only without one.
            if (!$app->get(SurfaceRegistry::class)->has(SurfaceKeys::MODERATION_INBOX)) {
                self::assertStringContainsString(__('admin-inbox.empty.no_sources_title'), $render($ctx()));
            }

            $source = new FakeInboxSource(locked: ['2']);
            $surfaces = $app->get(SurfaceRegistry::class);
            $surfaces->add(SurfaceKeys::MODERATION_INBOX, $source);
            $surfaces->add(SurfaceKeys::MODERATION_INBOX, new FakeInboxSource('tickets', 'tickets.answer', ['9']));

            $outsider = $render($ctx());
            self::assertStringContainsString(__('admin-inbox.empty.no_access_title'), $outsider);
            self::assertStringNotContainsString('SEAM-', $outsider);
            self::assertNotContains('inbox', $nav(), 'the sidebar offers the inbox to someone with no queue');
            self::assertNull($page->actions($ctx(['id' => 'reports:1']))->get('reports.close'));
            $bulk = $page->actions($ctx(['_action' => 'bulk.reports.close', 'selected' => ['reports:1']]))->get(
                'bulk.reports.close',
            );
            self::assertNotNull($bulk);
            $bulk->run($ctx(['selected' => ['reports:1']]), static fn(string $class) => $app->get($class));
            self::assertSame([], $source->closed, 'bulk ran for a viewer without the source permission');

            $moderator = $this->become('admin', 'reports.moderate');
            self::assertContains('inbox', $nav());
            self::assertSame(3, $app->get(InboxTally::class)->count(Actor::fromUser($moderator)));
            $html = $render($ctx(['inbox-table_q' => 'cheater', 'inbox-table_filters' => ['f_scope' => 'all']]));
            foreach ([
                'SEAM-ITEM-1',
                'SEAM-AUTHOR',
                'SEAM-OBJECT',
                'SEAM-CLOSE',
                'SEAM-FILTER-scope',
                'bulk.reports.close',
            ] as $shown) {
                self::assertStringContainsString($shown, $html);
            }
            self::assertStringNotContainsString(
                'SEAM-SOURCE-tickets',
                $html,
                'a source without its permission got a tab',
            );
            self::assertStringNotContainsString(
                'bulk.reports.note',
                $html,
                'an action not marked bulk is offered for a selection',
            );
            self::assertStringNotContainsString('bulk.reports.purge', $html, 'an elevated action got a bulk button');
            self::assertSame('cheater', $source->lastQuery?->search);
            self::assertSame(['scope' => 'all'], $source->lastQuery->filters);

            $foreign = $render($ctx(['inbox-table_filters' => ['source' => 'tickets']]));
            self::assertStringContainsString(__('admin-inbox.empty.foreign_title'), $foreign);
            self::assertStringNotContainsString('SEAM-ITEM', $foreign, 'a foreign queue was swapped for an own one');
            self::assertStringContainsString(
                'SEAM-ITEM-1',
                $render($ctx(['inbox-table_filters' => ['source' => 'gone_queue']])),
                'a stale address to a queue that no longer exists lost the own queue',
            );

            $moderator->name = 'SEAM-WORKING';
            $moderator->save();
            $app->get(InboxClaims::class)->take('reports', '2', $moderator->id);
            $claimed = $render($ctx());
            self::assertStringContainsString(__('admin-inbox.columns.claim'), $claimed);
            self::assertStringContainsString('SEAM-WORKING', $claimed, 'the table does not say who works the record');
            $mine = $render($ctx(['inbox-table_filters' => ['claim' => 'mine']]));
            self::assertStringContainsString('SEAM-ITEM-2', $mine);
            self::assertStringNotContainsString('SEAM-ITEM-1', $mine, 'the claim filter let an unclaimed record in');
            $free = $render($ctx(['inbox-table_filters' => ['claim' => 'free']]));
            self::assertStringContainsString('SEAM-ITEM-1', $free);
            self::assertStringNotContainsString('SEAM-ITEM-2', $free, 'the claim filter let a taken record in');
            $app->get(InboxClaims::class)->release('reports', '2');

            // The route itself, as the shell asks for a screen (the chrome needs a browser session).
            template()->addNamespace('admin-ui', path('app/Core/Modules/Admin/UI/Resources/views'));
            $http = $this->get($app, '/admin/inbox', ['HTTP_HX_REQUEST' => 'true']);
            self::assertSame(
                200,
                $http->getStatusCode(),
                substr(trim(strip_tags((string) $http->getContent())), 0, 1500),
            );
            self::assertStringContainsString('SEAM-ITEM-1', (string) $http->getContent());
            self::assertStringContainsString('SEAM-CLOSE', (string) $http->getContent());

            $app->bind(FluteRequest::class, FluteRequest::create('/admin/inbox', 'POST'));
            self::assertNull(
                $page->actions($ctx(['id' => 'reports:2']))->get('reports.close'),
                'a locked item offers its action',
            );
            self::assertNull($page->actions($ctx(['id' => 'tickets:9']))->get('reports.close'));
            $close = $page->actions($ctx(['id' => 'reports:1']))->get('reports.close');
            self::assertNotNull($close);
            $close->run($ctx(['id' => 'reports:1']), static fn(string $class) => $app->get($class));
            self::assertSame(['1'], $source->closed);

            $selected = ['selected' => ['reports:1', 'reports:2', 'reports:3', 'tickets:9']];
            $bulk = $page->actions($ctx(['_action' => 'bulk.reports.close'] + $selected))->get('bulk.reports.close');
            self::assertNotNull($bulk);
            $bulk->run($ctx($selected), static fn(string $class) => $app->get($class));
            self::assertSame(
                ['1', '3'],
                $source->closed,
                'bulk must skip the handled, the locked and the foreign item',
            );
        } finally {
            $this->cleanUp();
        }
    }

    public function test_a_bot_button_never_runs_an_elevated_action(): void
    {
        $app = $this->boot('/');

        try {
            $source = new FakeInboxSource();
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $source);
            $moderator = $this->become('reports.moderate');
            $command = $app->get(InboxCommand::class);
            $press = static fn(string $action): BotReply => $command->handle(
                new BotRequest(
                    BotRequest::TELEGRAM,
                    $moderator,
                    '1',
                    'inbox',
                    ['s' => 'reports', 'i' => '1', 'a' => $action],
                    'go',
                ),
            );

            self::assertSame(BotReply::TONE_WARN, $press('reports.purge')->tone);
            self::assertSame([], $source->closed);
            self::assertSame(BotReply::TONE_GOOD, $press('reports.close')->tone);
            self::assertSame(['1'], $source->closed);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_queue_page_costs_the_same_queries_for_ten_and_fifty_records(): void
    {
        $app = $this->boot('/staff');

        try {
            $players = [];
            for ($i = 1; $i <= 50; $i++) {
                $player = new Player();
                $player->name = 'PHPUnitQueue' . $i . bin2hex(random_bytes(2));
                $player->saveOrFail();
                $this->created[] = $player;
                $players[(string) $i] = $player->id;
            }
            $moderator = $this->become('reports.moderate', StaffNotes::PERMISSION);
            $notes = $app->get(StaffNotes::class);

            $surfaces = $app->get(SurfaceRegistry::class);
            $cost = [];
            foreach ([10, 50] as $size) {
                $surfaces->add(
                    SurfaceKeys::MODERATION_INBOX,
                    new FakeInboxSource(
                        key: 'queue' . $size,
                        ids: array_map('strval', range(1, $size)),
                        related: array_slice(array_values($players), 0, $size),
                        players: $players,
                    ),
                );
                for ($i = 1; $i <= $size; $i++) {
                    $notes->add(StaffNotes::ITEM, 'queue' . $size . ':' . $i, $moderator->id, 'SEAM-NOTE');
                }
            }
            foreach ([10, 50] as $size) {
                // The first pass warms what is cached per process, the second one is counted.
                $this->get($app, '/staff?source=queue' . $size);
                $cost[$size] = $this->countQueries(function () use ($app, $size): void {
                    $page = $this->get($app, '/staff?source=queue' . $size);
                    self::assertSame(200, $page->getStatusCode());
                    self::assertSame($size, substr_count((string) $page->getContent(), 'data-staff-row'));
                    self::assertSame($size, substr_count((string) $page->getContent(), 'data-staff-noted-count>1<'));
                });
            }

            self::assertGreaterThan(0, $cost[10]);
            if (getenv('STAFF_QUERY_DUMP')) {
                file_put_contents((string) getenv('STAFF_QUERY_DUMP') . '.queue', (string) $cost[10]);
            }
            self::assertSame($cost[10], $cost[50], 'the queue page asks the database per record');
        } finally {
            db()->delete('staff_notes')->where('subject_key', 'like', 'queue%')->run();
            $this->cleanUp();
        }
    }

    public function test_evidence_players_are_resolved_in_one_batch(): void
    {
        $app = $this->boot('/staff');

        try {
            $ids = [];
            for ($i = 1; $i <= 12; $i++) {
                $player = new Player();
                $player->name = 'PHPUnitEvidence' . $i . bin2hex(random_bytes(2));
                $player->saveOrFail();
                $this->created[] = $player;
                $ids[] = $player->id;
            }

            self::assertSame([], $this->queriesOf(static fn() => Evidence::players('x', $ids)));

            $avatars = $app->get(PlayerAvatars::class);
            $few = $this->queriesOf(static fn() => $avatars->of(array_slice($ids, 0, 2)));
            $many = $this->queriesOf(static fn() => $avatars->of($ids));

            self::assertNotSame([], $few);
            self::assertCount(count($few), $many, 'a face is looked up per player');
            self::assertCount(12, $avatars->of($ids));
        } finally {
            $this->cleanUp();
        }
    }

    public function test_team_feed_opens_only_with_the_team_right_and_narrows_to_one_member(): void
    {
        $app = $this->boot('/staff');

        try {
            $colleague = $this->account();
            $colleague->name = 'SEAM-COLLEAGUE';
            $colleague->save();
            $feed = new class($colleague->id) implements StaffActivitySource, TeamActivitySource {
                /** @var list<?int> */
                public array $asked = [];

                public function __construct(
                    private readonly int $colleague,
                ) {
                }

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
                    return 'seam.punish';
                }

                public function page(Actor $actor, InboxQuery $query): InboxItems
                {
                    return new InboxItems([new InboxItem('7', 'SEAM-OWN')], 1);
                }

                public function teamPage(Actor $viewer, InboxQuery $query, ?int $staffUserId = null): InboxItems
                {
                    $this->asked[] = $staffUserId;

                    return new InboxItems([new InboxItem('8', 'SEAM-TEAM-BAN', staffId: $this->colleague)], 1);
                }
            };
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::STAFF_ACTIVITY, $feed);

            $this->become('seam.punish');
            $own = (string) $this->get($app, '/staff')->getContent();
            self::assertStringContainsString('SEAM-OWN', $own);
            self::assertStringNotContainsString('view=team', $own, 'the team view is offered without the right');
            $denied = $this->get($app, '/staff?view=team');
            self::assertSame(403, $denied->getStatusCode());
            self::assertStringNotContainsString('SEAM-TEAM-BAN', (string) $denied->getContent());

            $this->become(Inbox::TEAM_PERMISSION);
            self::assertSame(
                403,
                $this->get($app, '/staff?view=team')->getStatusCode(),
                'the team right alone opened a feed',
            );

            $this->become('seam.punish', Inbox::TEAM_PERMISSION);
            $team = $this->get($app, '/staff?view=team');
            self::assertSame(200, $team->getStatusCode());
            self::assertStringContainsString('SEAM-TEAM-BAN', (string) $team->getContent());
            self::assertStringContainsString(
                'SEAM-COLLEAGUE',
                (string) $team->getContent(),
                'the row does not name its author',
            );
            self::assertSame([null], array_values(array_unique($feed->asked)));

            $this->get($app, '/staff?view=team&staff=' . $colleague->id);
            self::assertContains($colleague->id, $feed->asked);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_an_announced_record_refreshes_the_counters_and_only_an_urgent_one_notifies(): void
    {
        $app = $this->boot('/staff');
        $key = 'announce' . bin2hex(random_bytes(3));
        $mine = static fn(User $user): int => count(
            db()
                ->select('id')
                ->from('notifications')
                ->where('user_id', $user->id)
                ->where('url', 'like', '%source=' . $key . '%')
                ->fetchAll(),
        );

        try {
            $source = new FakeInboxSource($key, 'announce.moderate', ['1', '2']);
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $source);
            $outsider = $this->become('reports.moderate');
            $moderator = $this->become('announce.moderate');
            $tally = $app->get(InboxTally::class);
            self::assertSame(2, $tally->count(Actor::fromUser($moderator)));

            $heard = [];
            events()->addListener(InboxItemAnnounced::NAME, static function (InboxItemAnnounced $event) use (
                &$heard,
            ): void {
                $heard[] = $event->source . ':' . $event->item->id;
            });

            // The source grows behind the cached number; announcing it makes the next page count again.
            $grown = new FakeInboxSource($key, 'announce.moderate', ['1', '2', '3']);
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $grown);
            $announcer = $app->get(InboxAnnouncer::class);
            $announcer->announce($key, new InboxItem('3', 'SEAM-ORDINARY'));
            self::assertSame(0, $mine($moderator), 'an ordinary record sent a notification');
            self::assertGreaterThan(
                2,
                $tally->count(Actor::fromUser($moderator)),
                'the counter kept its cached number',
            );

            $moderator->locale = 'ru';
            $moderator->save();
            $announcer->announce($key, new InboxItem('4', 'SEAM-URGENT', urgent: true));
            self::assertSame(1, $mine($moderator), 'an urgent record did not reach the queue\'s moderator');
            self::assertSame(
                translation()->trans(
                    'staff.notify.urgent_title',
                    normalize_translation_replacements(['queue' => 'SEAM-SOURCE-' . $key]),
                    'ru',
                ),
                db()->select('title')->from('notifications')->where('user_id', $moderator->id)->fetchAll()[0]['title'],
                'the moderator was told in a language that is not theirs',
            );
            self::assertSame(0, $mine($outsider), 'an urgent record reached someone without the queue\'s right');
            self::assertSame([$key . ':3', $key . ':4'], $heard);

            $announcer->announce($key, new InboxItem('5', 'SEAM-ABOUT-STAFF', urgent: true), exclude: [$moderator->id]);
            self::assertSame(1, $mine($moderator), 'the one the record is about was told of it');
            self::assertSame($key . ':5', end($heard), 'listeners still hear of the record');
        } finally {
            db()
                ->delete('notifications')
                ->where('url', 'like', '%source=' . $key . '%')
                ->run();
            $this->cleanUp();
        }
    }

    public function test_an_urgent_record_reaches_whoever_holds_the_queue_right_through_a_wider_one(): void
    {
        $app = $this->boot('/staff');
        $key = 'implied' . bin2hex(random_bytes(3));
        $notified = static fn(User $user): int => count(
            db()
                ->select('id')
                ->from('notifications')
                ->where('user_id', $user->id)
                ->where('url', 'like', '%source=' . $key . '%')
                ->fetchAll(),
        );

        try {
            $app->get(PermissionRegistry::class)->register([
                'name' => 'implied.lead',
                'implies' => ['implied.moderate'],
                'source' => 'phpunit',
            ]);
            $app->get(SurfaceRegistry::class)->add(
                SurfaceKeys::MODERATION_INBOX,
                new FakeInboxSource($key, 'implied.moderate'),
            );
            $outsider = $this->become('reports.moderate');
            $lead = $this->become('implied.lead');
            self::assertTrue(
                Actor::fromUser($lead)->can('implied.moderate'),
                'the wider right does not give the queue',
            );

            $app->get(InboxAnnouncer::class)->announce($key, new InboxItem('1', 'SEAM-URGENT', urgent: true));
            self::assertSame(1, $notified($lead), 'an urgent record did not reach the holder of an implying right');
            self::assertSame(0, $notified($outsider));
        } finally {
            db()
                ->delete('notifications')
                ->where('url', 'like', '%source=' . $key . '%')
                ->run();
            $this->cleanUp();
        }
    }

    public function test_moving_between_records_stays_within_the_query_budget(): void
    {
        $app = $this->boot('/staff');

        try {
            $player = new Player();
            $player->name = 'PHPUnitBudget' . bin2hex(random_bytes(3));
            $player->saveOrFail();
            $this->created[] = $player;
            $identity = new PlayerIdentity();
            $identity->player = $player;
            $identity->type = PlayerIdentity::TYPE_STEAM;
            $identity->externalRef = '7656119' . random_int(8000000000, 8999999999);
            $identity->saveOrFail();
            $this->created[] = $identity;

            $moderator = $this->become('reports.moderate', StaffNotes::PERMISSION);
            $app->get(StaffNotes::class)->add(StaffNotes::PLAYER, (string) $player->id, $moderator->id, 'SEAM-NOTE');
            self::withoutModuleSurfaces($app->get(SurfaceRegistry::class));
            $app->get(SurfaceRegistry::class)->add(
                SurfaceKeys::MODERATION_INBOX,
                new FakeInboxSource(playerId: $player->id),
            );
            $app->get(InboxClaims::class)->take('reports', '2', $moderator->id);

            $partial = [
                'HTTP_HX_REQUEST' => 'true',
                'HTTP_HX_BOOSTED' => 'true',
                'HTTP_HX_TARGET' => StaffController::PANEL,
            ];
            $this->get($app, '/staff?source=reports&item=1', $partial);
            $queries = $this->queriesOf(function () use ($app, $partial): void {
                $page = $this->get($app, '/staff?source=reports&item=2', $partial);
                self::assertSame(200, $page->getStatusCode());
                $html = (string) $page->getContent();
                self::assertStringContainsString($this->created[0]->name, $html);
                self::assertStringContainsString('data-wire-param-item="2"', $html);
                self::assertStringContainsString('SEAM-NOTE', $html);
                self::assertStringContainsString(__('staff.history.taken'), $html);
                self::assertStringNotContainsString('staff__nav', $html, 'a move between records redrew the views');
                self::assertStringNotContainsString('data-staff-row', $html, 'a move between records redrew the list');
            });
            if (getenv('STAFF_QUERY_DUMP')) {
                file_put_contents((string) getenv('STAFF_QUERY_DUMP'), implode(PHP_EOL, $queries));
            }

            self::assertLessThanOrEqual(self::PANEL_QUERY_BUDGET, count($queries), implode(PHP_EOL, $queries));
        } finally {
            db()->delete('inbox_claims')->where('source', 'reports')->run();
            db()
                ->delete('staff_notes')
                ->where('author_user_id', $moderator->id ?? 0)
                ->run();
            $this->cleanUp();
        }
    }

    private function countQueries(callable $run): int
    {
        return count($this->queriesOf($run));
    }

    /** @return list<string> */
    /** The budget is the core's own: lines installed modules add to the player card cost queries of their own. */
    private static function withoutModuleSurfaces(SurfaceRegistry $surfaces): void
    {
        $entries = new \ReflectionProperty($surfaces, 'entries');
        $kept = [];
        foreach ($entries->getValue($surfaces) as $key => $list) {
            $kept[$key] = array_values(array_filter(
                $list,
                static fn(array $entry): bool => !str_starts_with(
                    is_string($entry['provider']) ? $entry['provider'] : $entry['provider']::class,
                    'Flute\\Modules\\',
                ),
            ));
        }
        $entries->setValue($surfaces, $kept);
        ( new \ReflectionProperty($surfaces, 'resolved') )->setValue($surfaces, []);
    }

    private function queriesOf(callable $run): array
    {
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $queries = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->queries[] = (string) $message;
            }
        };
        $driver = dbal()->database('default')->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $driver->setLogger($log);

        try {
            $run();
        } finally {
            $driver->setLogger(new NullLogger());
        }

        return $log->queries;
    }

    private function boot(string $path): App
    {
        $app = $this->bootApp($path);
        $app->get(DatabaseConnection::class)->getOrm();
        // An installed sample module may claim records of a queue named like the fake one at boot.
        db()->delete('inbox_claims')->where('source', 'reports')->run();

        return $app;
    }

    /** @param array<string, string> $server */
    private function get(App $app, string $path, array $server = []): Response
    {
        $request = FluteRequest::create($path, 'GET', server: $server);
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    private function itemActions(App $app, string $item): \Flute\Admin\UI\Action\ActionRegistry
    {
        $surface = $app->get(WireRegistry::class)->get(Inbox::ACTIONS_SURFACE);
        self::assertNotNull($surface, 'the inbox action surface is not registered');

        return $surface->actions(PageContext::permissive(['source' => 'reports', 'item' => $item]));
    }

    /** @return list<\Flute\Core\Modules\Profile\Values\MenuItem> */
    private function staffMenu(App $app, User $user): array
    {
        return array_values(array_filter(
            $app->get(UserCard::class)->menu($user),
            static fn($item): bool => $item->url === '/staff',
        ));
    }

    private function server(string $name): Server
    {
        $server = new Server();
        $server->name = $name . ' ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = '730';
        $server->connect_token = hash('sha256', random_bytes(8));
        $server->saveOrFail();
        $this->created[] = $server;

        return $this->servers[] = $server;
    }

    private function account(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Inbox Account';
        $user->email = 'phpunit_inbox_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->save();
        $this->created[] = $user;

        return $user;
    }

    private function become(string ...$permissions): User
    {
        $role = new Role();
        $role->name = 'phpunit_inbox_' . bin2hex(random_bytes(3));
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

        $user = $this->account();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return $user;
    }

    private function cleanUp(): void
    {
        user()->clearCurrentUser();
        db()->delete('audit_logs')->where('entity', 'inbox')->run();
        foreach (array_reverse($this->created) as $row) {
            try {
                $row->delete();
            } catch (\Throwable $e) {
                fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
            }
        }
    }
}
