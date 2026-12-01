<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Servers;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Servers\Contracts\ServerHeaderBadge;
use Flute\Core\Servers\Contracts\ServerQuickAction;
use Flute\Core\Servers\Contracts\ServerTabProvider;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Servers\Values\ServerTab;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Attributes\ServerBadge as ServerBadgeAttribute;
use Flute\Core\Surfaces\Attributes\ServerQuickAction as ServerQuickActionAttribute;
use Flute\Core\Surfaces\Attributes\ServerTab as ServerTabAttribute;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServerCardTest extends TestCase
{
    private static function server(int $id = 7): Server
    {
        $server = new Server();
        $server->id = $id;

        return $server;
    }

    private static function registry(): SurfaceRegistry
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::SERVER_TAB, new
            #[ServerTabAttribute(order: 20, permission: 'admin.demos')]
            class implements ServerTabProvider {
                public function getTab(Server $server): ?ServerTab
                {
                    return new ServerTab('demos', 'demos.tab', order: 20);
                }

                public function render(Server $server): mixed
                {
                    return '<p>demos of ' . $server->id . '</p>';
                }
            });
        $registry->add(SurfaceKeys::SERVER_TAB, new
            #[ServerTabAttribute(order: 10)]
            class implements ServerTabProvider {
                public function getTab(Server $server): ?ServerTab
                {
                    return $server->id === 7 ? new ServerTab('admins', 'example.tab', order: 10) : null;
                }

                public function render(Server $server): mixed
                {
                    return '<p>admins</p>';
                }
            });
        $registry->add(SurfaceKeys::SERVER_QUICK_ACTION, new
            #[ServerQuickActionAttribute(permission: 'admin.example')]
            class implements ServerQuickAction {
                public function getAction(Server $server, Actor $actor): ?QuickAction
                {
                    return new QuickAction('example.sync', 'example.sync', order: 5);
                }

                public function handle(Server $server, FluteRequest $request): mixed
                {
                    return 'synced ' . $server->id;
                }
            });
        $registry->add(SurfaceKeys::SERVER_BADGE, new
            #[ServerBadgeAttribute]
            class implements ServerHeaderBadge {
                public function provide(Server $server): ?Badge
                {
                    return new Badge('queue', '3 stuck', Badge::TONE_WARNING, severity: 50);
                }
            });

        return $registry;
    }

    /** @param list<array{tab: ServerTab, body: string}> $tabs */
    private static function tabIds(array $tabs): array
    {
        return array_map(static fn(array $entry): string => $entry['tab']->id, $tabs);
    }

    public function test_tabs_come_from_providers_in_order_with_their_bodies(): void
    {
        $tabs = ( new ServerCard(self::registry()) )->tabs(self::server());

        self::assertSame(['admins', 'demos'], self::tabIds($tabs));
        self::assertSame('<p>demos of 7</p>', $tabs[1]['body']);
    }

    public function test_tab_is_dropped_without_its_permission_or_when_it_has_nothing_to_show(): void
    {
        $card = new ServerCard(self::registry());
        $noDemos = static fn(string $permission): bool => $permission !== 'admin.demos';

        self::assertSame(['admins'], self::tabIds($card->tabs(self::server(), $noDemos)));
        self::assertSame(['demos'], self::tabIds($card->tabs(self::server(8))), 'getTab() вернул null');
    }

    public function test_broken_or_foreign_provider_never_blanks_the_card(): void
    {
        $registry = self::registry();
        $registry->add(SurfaceKeys::SERVER_TAB, new class implements ServerTabProvider {
            public function getTab(Server $server): ?ServerTab
            {
                return new ServerTab('broken', 'x');
            }

            public function render(Server $server): mixed
            {
                throw new RuntimeException('broken module');
            }
        });
        $registry->add(SurfaceKeys::SERVER_TAB, new \stdClass());
        $registry->add(SurfaceKeys::SERVER_BADGE, new class implements ServerHeaderBadge {
            public function provide(Server $server): ?Badge
            {
                throw new RuntimeException('broken module');
            }
        });
        $card = new ServerCard($registry);

        self::assertSame(['admins', 'demos'], self::tabIds($card->tabs(self::server())));
        self::assertCount(1, $card->badges(self::server()));
    }

    public function test_badges_sort_by_severity(): void
    {
        $registry = self::registry();
        $registry->add(SurfaceKeys::SERVER_BADGE, new class implements ServerHeaderBadge {
            public function provide(Server $server): ?Badge
            {
                return new Badge('down', 'Plugin is silent', Badge::TONE_DANGER, severity: 90);
            }
        });

        $badges = ( new ServerCard($registry) )->badges(self::server());

        self::assertSame(['down', 'queue'], array_map(static fn(Badge $b): string => $b->id, $badges));
    }

    public function test_quick_action_needs_its_permission(): void
    {
        $card = new ServerCard(self::registry());
        $actor = Actor::guest();

        $allowed = $card->quickActions(self::server(), $actor, static fn(string $p): bool => true);
        self::assertSame('example.sync', $allowed[0]['action']->id);
        self::assertSame('synced 7', $allowed[0]['provider']->handle(self::server(), FluteRequest::create('/')));

        self::assertSame([], $card->quickActions(self::server(), $actor, static fn(string $p): bool => false));
    }

    public function test_quick_action_is_offered_only_where_it_said(): void
    {
        $actor = Actor::guest();
        $all = static fn(string $p): bool => true;
        $ids = static fn(array $entries): array => array_map(static fn(array $e): string => $e['action']->id, $entries);
        $registry = self::registry();
        foreach ([QuickAction::PLACE_ADMIN, QuickAction::PLACE_STAFF] as $place) {
            $registry->add(SurfaceKeys::SERVER_QUICK_ACTION, new class($place) implements ServerQuickAction {
                public function __construct(
                    private readonly string $place,
                ) {
                }

                public function getAction(Server $server, Actor $actor): ?QuickAction
                {
                    return new QuickAction('example.' . $this->place, 'x', order: 9, place: $this->place);
                }

                public function handle(Server $server, FluteRequest $request): mixed
                {
                    return null;
                }
            });
        }
        $card = new ServerCard($registry);

        self::assertSame(['example.sync', 'example.admin'], $ids($card->quickActions(self::server(), $actor, $all)));
        self::assertSame(
            ['example.sync', 'example.staff'],
            $ids($card->quickActions(self::server(), $actor, $all, QuickAction::PLACE_STAFF)),
        );
    }
}
