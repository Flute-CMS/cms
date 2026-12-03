<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Modules\Profile\Contracts\UserCardLine;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\Contracts\PlayerHeaderBadge;
use Flute\Core\Players\Contracts\PlayerQuickAction;
use Flute\Core\Players\Contracts\PlayerTabProvider;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Players\Values\PlayerTab;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerPublicPageTest extends IntegrationTestCase
{
    /** @var list<object> */
    private array $created = [];

    public function test_guest_sees_only_public_data_and_staff_sees_the_rest(): void
    {
        $app = $this->boot();

        try {
            $player = $this->player('PHPUnit Lone Wolf', $steam = $this->steam());
            $this->moduleSurfaces($app->get(SurfaceRegistry::class));

            user()->clearCurrentUser();
            $guest = $this->get($app, '/players/' . $player->id);
            $html = (string) $guest->getContent();

            self::assertSame(200, $guest->getStatusCode());
            self::assertStringContainsString('PHPUnit Lone Wolf', $html);
            self::assertStringContainsString($steam, $html);
            self::assertStringContainsString('SEAM-PUBLIC-BADGE', $html);
            self::assertStringContainsString('SEAM-PUBLIC-TAB', $html);
            self::assertStringContainsString('SEAM-PUBLIC-BODY-' . $player->id, $html);
            self::assertStringContainsString('SEAM-PUBLIC-LINE', $html);
            foreach ([
                'SEAM-STAFF-BADGE',
                'SEAM-STAFF-TAB',
                'SEAM-STAFF-BODY',
                '10.20.30.40',
                'SEAM-MUTE',
                'admin/players/',
            ] as $private) {
                self::assertStringNotContainsString($private, $html, $private . ' leaked to a guest');
            }
            self::assertFalse(
                $this->playerActions($app, $player)->has('seam.mute'),
                'a guest reached the action by name',
            );

            $this->become('admin.users.view', 'seam.mute');
            $html = (string) $this->get($app, '/players/' . $player->id)->getContent();

            foreach ([
                'SEAM-STAFF-BADGE',
                'SEAM-STAFF-TAB',
                'SEAM-STAFF-BODY',
                '10.20.30.40',
                'SEAM-MUTE',
            ] as $private) {
                self::assertStringContainsString($private, $html);
            }
            self::assertStringContainsString('data-wire-surface="' . PlayerCard::ACTIONS_SURFACE . '"', $html);
            self::assertStringContainsString('data-wire-action="seam.mute"', $html);
            self::assertStringContainsString('<input type="hidden" name="player" value="' . $player->id . '">', $html);
            self::assertTrue($this->playerActions($app, $player)->has('seam.mute'));

            $mini = (string) $this->get($app, '/players/' . $player->id . '/mini')->getContent();
            self::assertStringContainsString('PHPUnit Lone Wolf', $mini);
            self::assertStringContainsString('SEAM-PUBLIC-LINE', $mini);
            self::assertStringContainsString('card-lines', $mini);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_linked_player_goes_to_the_profile_and_unknown_identity_creates_nothing(): void
    {
        $app = $this->boot();

        try {
            $account = $this->account();
            $linked = $this->player('PHPUnit Linked', $this->steam());
            $this->identity($linked, PlayerIdentity::TYPE_USER, (string) $account->id);
            $lone = $this->player('PHPUnit Lone', $loneSteam = $this->steam());

            $response = $this->get($app, '/players/' . $linked->id);
            self::assertSame(302, $response->getStatusCode());
            self::assertStringEndsWith('/profile/' . $account->getUrl(), (string) $response->headers->get('Location'));

            $byIdentity = $this->get($app, '/players/steam/' . $loneSteam);
            self::assertSame(302, $byIdentity->getStatusCode());
            self::assertStringEndsWith('/players/' . $lone->id, (string) $byIdentity->headers->get('Location'));

            $before = Player::query()->count();
            $unknown = $this->get($app, '/players/steam/' . $this->steam());
            self::assertSame(200, $unknown->getStatusCode());
            self::assertStringContainsString(__('profile.player.unknown_title'), (string) $unknown->getContent());
            $after = Player::query()->count();
            self::assertSame($before, $after, 'looking a player up must not create one');

            self::assertSame(404, $this->get($app, '/players/steam/not-a-steam-id')->getStatusCode());
            self::assertSame(404, $this->get($app, '/players/user/' . $account->id)->getStatusCode());
            self::assertSame(404, $this->get($app, '/players/nonsense/123')->getStatusCode());
            self::assertSame(404, $this->get($app, '/players/999999999')->getStatusCode());
        } finally {
            $this->cleanUp();
        }
    }

    public function test_resolve_many_answers_like_one_by_one(): void
    {
        $app = $this->boot();

        try {
            $a = $this->player('PHPUnit Many A', $steamA = $this->steam());
            $b = $this->player('PHPUnit Many B', $this->steam());
            $uuid = sprintf('%s-0000-4000-8000-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(6)));
            $this->identity($b, PlayerIdentity::TYPE_MINECRAFT, $uuid);
            $refs = [
                'a' => new IdentityRef(PlayerIdentity::TYPE_STEAM, $steamA),
                'a-steam2' => new IdentityRef(
                    PlayerIdentity::TYPE_STEAM,
                    \Flute\Core\Players\SteamId::toSteam2($steamA) ?? $steamA,
                ),
                'b' => new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, strtoupper(str_replace('-', '', $uuid))),
                'nobody' => new IdentityRef(PlayerIdentity::TYPE_STEAM, $this->steam()),
                'junk' => new IdentityRef(PlayerIdentity::TYPE_STEAM, 'junk'),
            ];
            $service = $app->get(PlayerService::class);

            $many = $service->resolveMany($refs);

            self::assertSame(array_keys($refs), array_keys($many));
            foreach ($refs as $key => $ref) {
                self::assertSame($service->resolvePlayer($ref)?->id, $many[$key]?->id, $key);
            }
            self::assertSame(
                [$a->id, $a->id, $b->id, null, null],
                array_values(array_map(static fn(?Player $p): ?int => $p?->id, $many)),
            );
            self::assertSame([], $service->resolveMany([]));
        } finally {
            $this->cleanUp();
        }
    }

    public function test_user_pop_up_card_shows_module_rows_and_actions_to_the_right_viewer(): void
    {
        $app = $this->boot();

        try {
            $subject = $this->account();
            $surfaces = $app->get(SurfaceRegistry::class);
            $surfaces->add(SurfaceKeys::USER_CARD_LINE, new class implements UserCardLine {
                public function provide(User $subject, ?User $viewer): ?CardLine
                {
                    return new CardLine('SEAM-CLAN', 'Night Owls');
                }
            });
            $surfaces->add(SurfaceKeys::USER_CARD_LINE, new class implements UserCardLine {
                public function provide(User $subject, ?User $viewer): ?CardLine
                {
                    return new CardLine('SEAM-STAFF-NOTE', 'alt of #4', visibility: Audience::STAFF);
                }
            });
            $surfaces->add(SurfaceKeys::USER_CARD_ACTION, new class implements UserCardAction {
                public function getAction(User $subject, ?User $viewer): ?QuickAction
                {
                    return $viewer === null
                        ? null
                        : new QuickAction('seam.invite', 'SEAM-INVITE', visibility: Audience::PUBLIC);
                }

                public function handle(User $subject, FluteRequest $request): mixed
                {
                    return 'ok';
                }
            });

            user()->clearCurrentUser();
            $html = (string) $this->get($app, '/profile/' . $subject->id . '/mini')->getContent();
            self::assertStringContainsString('SEAM-CLAN', $html);
            self::assertStringContainsString('Night Owls', $html);
            self::assertStringNotContainsString('SEAM-STAFF-NOTE', $html);
            self::assertStringNotContainsString('SEAM-INVITE', $html);

            $this->become('admin.users.view');
            $html = (string) $this->get($app, '/profile/' . $subject->id . '/mini')->getContent();
            self::assertStringContainsString('SEAM-STAFF-NOTE', $html);
            self::assertStringContainsString('data-wire-action="seam.invite"', $html);
            self::assertStringContainsString('<input type="hidden" name="user" value="' . $subject->id . '">', $html);

            $actions = $app->get(WireRegistry::class)->get(UserCard::ACTIONS_SURFACE)?->actions(PageContext::permissive([
                'user' => $subject->id,
            ]));
            self::assertTrue($actions?->has('seam.invite'));
        } finally {
            $this->cleanUp();
        }
    }

    public function test_admin_player_card_runs_a_module_action(): void
    {
        $app = $this->bootApp('/admin/players');
        $app->get(DatabaseConnection::class)->getOrm();

        try {
            $player = $this->player('PHPUnit Carded', $this->steam());
            $this->become('admin.boss');
            $app->get(\Flute\Admin\AdminPanel::class)->initialize();

            $action = new class implements PlayerQuickAction {
                public ?int $handled = null;

                public function getAction(Player $player, Actor $actor): ?QuickAction
                {
                    return new QuickAction('seam.kick', 'SEAM-KICK', 'sl.linear.logout');
                }

                public function handle(Player $player, FluteRequest $request): mixed
                {
                    $this->handled = $player->id;

                    return 'SEAM-KICKED';
                }
            };
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PLAYER_QUICK_ACTION, $action);

            $page = new \Flute\Admin\Packages\Players\Pages\PlayerCardPage();
            $ctx = PageContext::permissive([], ['player' => (string) $player->id]);
            $html = json_encode($page->schema($ctx)->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            self::assertStringContainsString('data-flute-action=\\"seam.kick\\"', $html);
            self::assertStringContainsString('SEAM-KICK', $html);

            $descriptor = $page->actions($ctx)->get('seam.kick');
            self::assertNotNull($descriptor, 'the module action did not become a page action');
            self::assertSame(['admin.users'], $descriptor->permissions());
            $result = $descriptor->run($ctx, static fn(string $class) => $app->get($class));

            self::assertSame($player->id, $action->handled);
            self::assertStringEndsWith('/admin/players/' . $player->id, (string) $result->getLocation());
        } finally {
            $this->cleanUp();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/players/1');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }

    private function get(App $app, string $path): Response
    {
        $request = FluteRequest::create($path, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    private function playerActions(App $app, Player $player): \Flute\Admin\UI\Action\ActionRegistry
    {
        $surface = $app->get(WireRegistry::class)->get(PlayerCard::ACTIONS_SURFACE);
        self::assertNotNull($surface, 'the player action surface is not registered');

        return $surface->actions(PageContext::permissive(['player' => $player->id]));
    }

    private function moduleSurfaces(SurfaceRegistry $surfaces): void
    {
        $badge = static fn(string $label, string $visibility): PlayerHeaderBadge => new class(
            $label,
            $visibility,
        ) implements PlayerHeaderBadge {
            public function __construct(
                private readonly string $label,
                private readonly string $visibility,
            ) {
            }

            public function provide(Player $player): ?Badge
            {
                return new Badge(strtolower($this->label), $this->label, visibility: $this->visibility);
            }
        };
        $tab = static fn(string $key, string $visibility): PlayerTabProvider => new class($key, $visibility) implements
            PlayerTabProvider {
            public function __construct(
                private readonly string $key,
                private readonly string $visibility,
            ) {
            }

            public function getTab(Player $player): ?PlayerTab
            {
                return new PlayerTab(strtolower($this->key), "SEAM-{$this->key}-TAB", visibility: $this->visibility);
            }

            public function render(Player $player): mixed
            {
                return "<p>SEAM-{$this->key}-BODY-{$player->id}</p>";
            }
        };
        $line = static fn(string $label, string $value, string $visibility): PlayerCardLine => new class(
            $label,
            $value,
            $visibility,
        ) implements PlayerCardLine {
            public function __construct(
                private readonly string $label,
                private readonly string $value,
                private readonly string $visibility,
            ) {
            }

            public function provide(Player $player, ?User $viewer): ?CardLine
            {
                return new CardLine($this->label, $this->value, visibility: $this->visibility);
            }
        };

        $surfaces->add(SurfaceKeys::PLAYER_BADGE, $badge('SEAM-PUBLIC-BADGE', Badge::VISIBILITY_PUBLIC));
        $surfaces->add(SurfaceKeys::PLAYER_BADGE, $badge('SEAM-STAFF-BADGE', Badge::VISIBILITY_STAFF));
        $surfaces->add(SurfaceKeys::PLAYER_TAB, $tab('PUBLIC', Audience::PUBLIC));
        $surfaces->add(SurfaceKeys::PLAYER_TAB, $tab('STAFF', Audience::STAFF));
        $surfaces->add(SurfaceKeys::PLAYER_CARD_LINE, $line('SEAM-PUBLIC-LINE', '412 h', Audience::PUBLIC));
        $surfaces->add(SurfaceKeys::PLAYER_CARD_LINE, $line('SEAM-IP', '10.20.30.40', Audience::STAFF));
        $surfaces->add(
            SurfaceKeys::PLAYER_QUICK_ACTION,
            new class implements PlayerQuickAction {
                public function getAction(Player $player, Actor $actor): ?QuickAction
                {
                    return new QuickAction('seam.mute', 'SEAM-MUTE', visibility: Audience::PUBLIC);
                }

                public function handle(Player $player, FluteRequest $request): mixed
                {
                    return 'ok';
                }
            },
            permission: 'seam.mute',
        );
    }

    private function steam(): string
    {
        return '7656119' . random_int(8000000000, 8999999999);
    }

    private function player(string $name, string $steam): Player
    {
        $player = new Player();
        $player->name = $name;
        $player->saveOrFail();
        $this->created[] = $player;
        $this->identity($player, PlayerIdentity::TYPE_STEAM, $steam);

        return $player;
    }

    private function identity(Player $player, string $type, string $ref): void
    {
        $identity = new PlayerIdentity();
        $identity->player = $player;
        $identity->type = $type;
        $identity->externalRef = $ref;
        $identity->saveOrFail();
        $this->created[] = $identity;
    }

    private function account(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Seam Account';
        $user->email = 'phpunit_seam_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->save();
        $this->created[] = $user;

        return $user;
    }

    private function become(string ...$permissions): void
    {
        $role = new Role();
        $role->name = 'phpunit_seam_' . bin2hex(random_bytes(3));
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
    }

    private function cleanUp(): void
    {
        user()->clearCurrentUser();
        foreach (array_reverse($this->created) as $row) {
            try {
                $row->delete();
            } catch (\Throwable $e) {
                fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
            }
        }
    }
}
