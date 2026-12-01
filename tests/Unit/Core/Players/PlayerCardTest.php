<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\Contracts\PlayerHeaderBadge;
use Flute\Core\Players\Contracts\PlayerQuickAction;
use Flute\Core\Players\Contracts\PlayerTabProvider;
use Flute\Core\Players\Contracts\PreloadsPlayers;
use Flute\Core\Players\Contracts\UnseenPlayerBlock;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Players\Values\PlayerTab;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PlayerCardTest extends TestCase
{
    private static function player(int $id = 5): Player
    {
        $player = new Player();
        $player->id = $id;
        $player->name = 'Gordon';

        return $player;
    }

    private static function user(int $id): User
    {
        $user = new User();
        $user->id = $id;

        return $user;
    }

    /** @param list<string> $granted */
    private static function can(array $granted = []): callable
    {
        return static fn(string $permission): bool => in_array($permission, $granted, true);
    }

    private static function card(SurfaceRegistry $registry): PlayerCard
    {
        return new PlayerCard($registry, new PlayerTimeline($registry));
    }

    private static function tab(string $id, int $order, ?string $visibility = null): PlayerTabProvider
    {
        return new class($id, $order, $visibility) implements PlayerTabProvider {
            public function __construct(
                private readonly string $id,
                private readonly int $order,
                private readonly ?string $visibility,
            ) {
            }

            public function getTab(Player $player): ?PlayerTab
            {
                return $this->visibility === null
                    ? new PlayerTab($this->id, $this->id, order: $this->order)
                    : new PlayerTab($this->id, $this->id, order: $this->order, visibility: $this->visibility);
            }

            public function render(Player $player): mixed
            {
                return '<p>' . $this->id . ' of ' . $player->id . '</p>';
            }
        };
    }

    public function test_tabs_written_for_the_admin_card_stay_staff_only_on_the_site(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::PLAYER_TAB, self::tab('punishments', 20, Audience::PUBLIC));
        $registry->add(SurfaceKeys::PLAYER_TAB, self::tab('legacy', 10));
        $registry->add(SurfaceKeys::PLAYER_TAB, self::tab('stats', 5, Audience::PUBLIC), permission: 'stats.view');
        $registry->add(SurfaceKeys::PLAYER_TAB, new class implements PlayerTabProvider {
            public function getTab(Player $player): ?PlayerTab
            {
                return new PlayerTab('broken', 'broken', visibility: Audience::PUBLIC);
            }

            public function render(Player $player): mixed
            {
                throw new RuntimeException('module is broken');
            }
        });
        $card = self::card($registry);
        $ids = static fn(array $tabs): array => array_map(static fn(array $t): string => $t['tab']->id, $tabs);

        self::assertSame(['punishments'], $ids($card->tabs(self::player(), null, self::can())));
        self::assertSame(
            ['stats', 'punishments'],
            $ids($card->tabs(
                self::player(),
                self::user(2),
                self::can([
                    'stats.view',
                ]),
            )),
        );
        self::assertSame(
            ['legacy', 'punishments'],
            $ids($card->tabs(
                self::player(),
                self::user(2),
                self::can([
                    'admin.users.view',
                ]),
            )),
        );
        self::assertSame('<p>punishments of 5</p>', $card->tabs(self::player(), null, self::can())[0]['body']);
        self::assertSame(
            ['stats', 'legacy', 'punishments'],
            $ids(( new PlayerTimeline($registry) )->tabs(self::player())),
            'the admin card keeps every working tab',
        );
    }

    public function test_guest_gets_public_badges_and_lines_only(): void
    {
        $registry = new SurfaceRegistry();
        $badge = static fn(string $id, string $visibility): PlayerHeaderBadge => new class($id, $visibility) implements
            PlayerHeaderBadge {
            public function __construct(
                private readonly string $id,
                private readonly string $visibility,
            ) {
            }

            public function provide(Player $player): ?Badge
            {
                return new Badge($this->id, $this->id, visibility: $this->visibility);
            }
        };
        $registry->add(SurfaceKeys::PLAYER_BADGE, $badge('banned', Badge::VISIBILITY_PUBLIC));
        $registry->add(SurfaceKeys::PLAYER_BADGE, $badge('alt-account', Badge::VISIBILITY_STAFF));
        // How a module adds a row to the player mini card.
        $registry->add(SurfaceKeys::PLAYER_CARD_LINE, new class implements PlayerCardLine {
            public function provide(Player $player, ?User $viewer): ?CardLine
            {
                return new CardLine('Played', '412 h', 'sl.linear.clock-circle');
            }
        });
        $registry->add(SurfaceKeys::PLAYER_CARD_LINE, new class implements PlayerCardLine {
            public function provide(Player $player, ?User $viewer): ?CardLine
            {
                return new CardLine('Last IP', '10.0.0.7', visibility: Audience::STAFF);
            }
        });
        $card = self::card($registry);
        $badges = static fn(array $list): array => array_map(static fn(Badge $b): string => $b->id, $list);
        $lines = static fn(array $list): array => array_map(static fn(CardLine $l): string => $l->label, $list);

        self::assertSame(['banned'], $badges($card->badges(self::player(), null, self::can())));
        self::assertSame(['Played'], $lines($card->lines(self::player(), null, self::can())));
        self::assertSame(['Played'], $lines($card->lines(self::player(), self::user(2), self::can())));

        $staff = self::can(['admin.users.view']);
        self::assertSame(['banned', 'alt-account'], $badges($card->badges(self::player(), self::user(2), $staff)));
        self::assertSame(['Played', 'Last IP'], $lines($card->lines(self::player(), self::user(2), $staff)));
    }

    public function test_public_action_runs_only_for_a_viewer_with_the_right_and_gets_the_place_of_the_call(): void
    {
        $handled = new \ArrayObject();
        $registry = new SurfaceRegistry();
        // How a module offers an action over a player outside the admin panel.
        $registry->add(
            SurfaceKeys::PLAYER_QUICK_ACTION,
            new class($handled) implements PlayerQuickAction {
                public function __construct(
                    private readonly \ArrayObject $handled,
                ) {
                }

                public function getAction(Player $player, Actor $actor): ?QuickAction
                {
                    return $actor->isGuest()
                        ? null
                        : new QuickAction('example.mute', 'Mute', elevated: true, visibility: Audience::PUBLIC);
                }

                public function handle(Player $player, FluteRequest $request): mixed
                {
                    $this->handled[] = [$player->id, $request->request->get('server_id')];

                    return 'Muted';
                }
            },
            permission: 'example.mute',
        );
        $registry->add(SurfaceKeys::PLAYER_QUICK_ACTION, new class implements PlayerQuickAction {
            public function getAction(Player $player, Actor $actor): ?QuickAction
            {
                return new QuickAction('legacy.wipe', 'Wipe');
            }

            public function handle(Player $player, FluteRequest $request): mixed
            {
                throw new RuntimeException('must not run from the site');
            }
        });
        $card = self::card($registry);
        $surface = static fn(?User $viewer, callable $can): QuickActionSurface => new QuickActionSurface(
            PlayerCard::ACTIONS_SURFACE,
            static fn(PageContext $ctx): array => $card->runnable(
                self::player((int) $ctx->input('player')),
                $viewer,
                $can,
            ),
            static fn(): FluteRequest => FluteRequest::create('/wire', 'POST', ['server_id' => '3']),
        );
        $ctx = PageContext::permissive(['player' => 5, 'server_id' => '3']);

        self::assertFalse($surface(null, self::can(['example.mute']))->actions($ctx)->has('example.mute'), 'guest');
        self::assertFalse($surface(self::user(2), self::can())->actions($ctx)->has('example.mute'), 'no right');
        self::assertFalse($surface(self::user(2), self::can())->actions($ctx)->has('legacy.wipe'), 'admin-card action');

        $actions = $surface(self::user(2), self::can(['example.mute']))->actions($ctx);
        self::assertTrue($actions->get('example.mute')->needsElevation($ctx));
        $result = $actions->get('example.mute')->run($ctx, static fn(string $class): callable => new $class());

        self::assertSame([[5, '3']], $handled->getArrayCopy());
        self::assertContains(
            ['event' => 'flute:toast', 'payload' => ['message' => 'Muted', 'type' => 'success']],
            $result->operations(),
        );
    }

    public function test_a_list_of_players_costs_a_batch_provider_one_load_and_keeps_plain_providers_working(): void
    {
        $registry = new SurfaceRegistry();
        $batch = new class implements PlayerHeaderBadge, PreloadsPlayers {
            public int $loads = 0;

            /** @var array<int, true> */
            private array $vip = [];

            public function preload(array $players): void
            {
                $this->loads++;
                foreach ($players as $player) {
                    if (( $player->id % 2 ) === 0) {
                        $this->vip[$player->id] = true;
                    }
                }
            }

            public function provide(Player $player): ?Badge
            {
                return isset($this->vip[$player->id]) ? new Badge('vip', 'VIP') : null;
            }
        };
        $plain = new class implements PlayerHeaderBadge {
            public int $asked = 0;

            public function provide(Player $player): ?Badge
            {
                $this->asked++;

                return $player->id === 1 ? new Badge('banned', 'Banned', severity: 10) : null;
            }
        };
        $registry->add(SurfaceKeys::PLAYER_BADGE, $batch);
        $registry->add(SurfaceKeys::PLAYER_BADGE, $plain);
        $registry->add(SurfaceKeys::PLAYER_BADGE, new class implements PlayerHeaderBadge, PreloadsPlayers {
            public function preload(array $players): void
            {
                throw new RuntimeException('a broken module');
            }

            public function provide(Player $player): ?Badge
            {
                return null;
            }
        });

        $players = array_map(self::player(...), range(1, 32));
        $badges = self::card($registry)->badgesOf($players, null, self::can());

        self::assertSame(1, $batch->loads, 'one call for the whole server window');
        self::assertSame(32, $plain->asked, 'a provider without the batch contract is asked as before');
        self::assertCount(32, $badges);
        self::assertSame(['banned'], array_map(static fn(Badge $b): string => $b->id, $badges[1]));
        self::assertSame(['vip'], array_map(static fn(Badge $b): string => $b->id, $badges[2]));
        self::assertSame([], $badges[3]);
    }

    public function test_the_action_menus_of_a_list_cost_a_batch_provider_one_load(): void
    {
        $registry = new SurfaceRegistry();
        $provider = new class implements PlayerQuickAction, PreloadsPlayers {
            public int $loads = 0;

            public function preload(array $players): void
            {
                $this->loads++;
            }

            public function getAction(Player $player, Actor $actor): ?QuickAction
            {
                return null;
            }

            public function handle(Player $player, FluteRequest $request): mixed
            {
                return null;
            }
        };
        $registry->add(SurfaceKeys::PLAYER_QUICK_ACTION, $provider);
        $card = self::card($registry);

        $players = array_map(self::player(...), range(1, 32));
        foreach ($players as $player) {
            $card->preloadActions($players);
            $card->actions($player, null, self::can());
        }
        self::assertSame(1, $provider->loads, 'every row passes the list, the provider hears it once');

        $card->preload($players);
        self::assertSame(1, $provider->loads, 'a warm badge cache or a cold one, the menu has its own announcement');

        $card->preloadActions(array_slice($players, 0, 4));
        self::assertSame(2, $provider->loads);
    }

    public function test_an_action_is_offered_only_where_its_place_says(): void
    {
        $registry = new SurfaceRegistry();
        foreach ([QuickAction::PLACE_ANY, QuickAction::PLACE_ADMIN, QuickAction::PLACE_STAFF] as $place) {
            $registry->add(SurfaceKeys::PLAYER_QUICK_ACTION, new class($place) implements PlayerQuickAction {
                public function __construct(
                    private readonly string $place,
                ) {
                }

                public function getAction(Player $player, Actor $actor): ?QuickAction
                {
                    return new QuickAction('example.' . $this->place, 'Example', place: $this->place);
                }

                public function handle(Player $player, FluteRequest $request): mixed
                {
                    return null;
                }
            });
        }
        $card = self::card($registry);
        $ids = static fn(array $entries): array => array_map(
            static fn(array $entry): string => $entry['action']->id,
            $entries,
        );

        self::assertSame(
            ['example.any', 'example.staff'],
            $ids($card->actions(self::player(), null, self::can(['admin.users']))),
        );
        self::assertSame(
            ['example.any', 'example.admin'],
            $ids($card->actions(self::player(), null, self::can(['admin.users']), true)),
        );
    }

    public function test_an_identity_not_seen_here_gets_the_blocks_modules_have_for_it(): void
    {
        $block = static fn(?string $html): UnseenPlayerBlock => new class($html) implements UnseenPlayerBlock {
            public function __construct(
                private readonly ?string $html,
            ) {
            }

            public function provide(IdentityRef $identity, ?User $viewer): ?string
            {
                return $this->html === null ? null : $this->html . ' ' . $identity->value;
            }
        };
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::PLAYER_UNSEEN_BLOCK, $block('<p>first</p>'));
        $registry->add(SurfaceKeys::PLAYER_UNSEEN_BLOCK, $block(null));
        $registry->add(SurfaceKeys::PLAYER_UNSEEN_BLOCK, $block('<p>staff</p>'), permission: 'admin.users');
        $registry->add(SurfaceKeys::PLAYER_UNSEEN_BLOCK, new class implements UnseenPlayerBlock {
            public function provide(IdentityRef $identity, ?User $viewer): ?string
            {
                throw new RuntimeException('broken module');
            }
        });
        $ref = new IdentityRef('steam', '76561197960287930');

        self::assertSame(['<p>first</p> 76561197960287930'], self::card($registry)->unseen($ref, null, self::can()));
        self::assertCount(2, self::card($registry)->unseen($ref, self::user(1), self::can(['admin.users'])));
    }
}
