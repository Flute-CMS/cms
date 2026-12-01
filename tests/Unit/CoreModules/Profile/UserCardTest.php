<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Modules\Profile\Contracts\UserCardLine;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Contracts\UserSettingsSection;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Modules\Profile\Values\MenuItem;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\SurfaceScanner;
use Flute\Core\Surfaces\Values\FragmentTarget;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UserCardTest extends TestCase
{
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

    private static function line(string $label, int $order, string $visibility = Audience::PUBLIC): UserCardLine
    {
        return new class($label, $order, $visibility) implements UserCardLine {
            public function __construct(
                private readonly string $label,
                private readonly int $order,
                private readonly string $visibility,
            ) {
            }

            public function provide(User $subject, ?User $viewer): ?CardLine
            {
                return new CardLine(
                    $this->label,
                    'v' . $subject->id,
                    order: $this->order,
                    visibility: $this->visibility,
                );
            }
        };
    }

    private static function lines(): SurfaceRegistry
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::USER_CARD_LINE, new class implements UserCardLine {
            public function provide(User $subject, ?User $viewer): ?CardLine
            {
                return new CardLine('Clan', 'Night Owls', 'sl.linear.users-group-two-rounded', '/clans/7', order: 20);
            }
        });
        $registry->add(SurfaceKeys::USER_CARD_LINE, self::line('Hours', 10));
        $registry->add(SurfaceKeys::USER_CARD_LINE, self::line('Warnings', 30, Audience::OWNER));
        $registry->add(SurfaceKeys::USER_CARD_LINE, self::line('Last IP', 40, Audience::STAFF));
        $registry->add(SurfaceKeys::USER_CARD_LINE, self::line('Trust', 5), permission: 'trust.view');
        $registry->add(SurfaceKeys::USER_CARD_LINE, new class implements UserCardLine {
            public function provide(User $subject, ?User $viewer): ?CardLine
            {
                throw new RuntimeException('module is broken');
            }
        });
        $registry->add(SurfaceKeys::USER_CARD_LINE, new class implements UserCardLine {
            public function provide(User $subject, ?User $viewer): ?CardLine
            {
                return null;
            }
        });

        return $registry;
    }

    /** @param list<CardLine> $lines */
    private static function labels(array $lines): array
    {
        return array_map(static fn(CardLine $line): string => $line->label, $lines);
    }

    public function test_guest_sees_public_lines_in_order_and_a_broken_provider_is_skipped(): void
    {
        $card = new UserCard(self::lines());

        self::assertSame(['Hours', 'Clan'], self::labels($card->lines(self::user(1), null, self::can())));
    }

    public function test_owner_sees_owner_lines_but_not_staff_ones(): void
    {
        $card = new UserCard(self::lines());

        self::assertSame(
            ['Hours', 'Clan', 'Warnings'],
            self::labels($card->lines(self::user(1), self::user(1), self::can())),
        );
        self::assertSame(['Hours', 'Clan'], self::labels($card->lines(self::user(1), self::user(2), self::can())));
    }

    public function test_staff_sees_everything_and_the_provider_permission_is_respected(): void
    {
        $card = new UserCard(self::lines());

        self::assertSame(
            ['Hours', 'Clan', 'Warnings', 'Last IP'],
            self::labels($card->lines(self::user(1), self::user(2), self::can(['admin.users.view']))),
        );
        self::assertSame(
            ['Trust', 'Hours', 'Clan'],
            self::labels($card->lines(self::user(1), self::user(2), self::can(['trust.view']))),
        );
    }

    public function test_actions_follow_the_viewer_and_subject_pair(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(
            SurfaceKeys::USER_CARD_ACTION,
            new class implements UserCardAction {
                public function getAction(User $subject, ?User $viewer): ?QuickAction
                {
                    return $viewer === null || $viewer->id === $subject->id
                        ? null
                        : new QuickAction(
                            'clans.invite',
                            'Invite to clan',
                            'sl.linear.user-plus',
                            visibility: Audience::PUBLIC,
                        );
                }

                public function handle(User $subject, FluteRequest $request): mixed
                {
                    return 'Invited';
                }
            },
            order: 20,
        );
        $registry->add(SurfaceKeys::USER_CARD_ACTION, new class implements UserCardAction {
            public function getAction(User $subject, ?User $viewer): ?QuickAction
            {
                return new QuickAction('mod.warn', 'Warn', order: 10);
            }

            public function handle(User $subject, FluteRequest $request): mixed
            {
                return null;
            }
        });
        $card = new UserCard($registry);
        $ids = static fn(array $entries): array => array_map(
            static fn(array $entry): string => $entry['action']->id,
            $entries,
        );

        self::assertSame([], $ids($card->actions(self::user(1), null, self::can())));
        self::assertSame([], $ids($card->actions(self::user(1), self::user(1), self::can())));
        self::assertSame(['clans.invite'], $ids($card->actions(self::user(1), self::user(2), self::can())));
        self::assertSame(
            ['mod.warn', 'clans.invite'],
            $ids($card->actions(self::user(1), self::user(2), self::can(['admin.users']))),
        );
    }

    public function test_menu_items_are_sorted_gated_and_survive_a_broken_provider(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::USER_MENU_ITEM, new class implements UserMenuItem {
            public function provide(User $user): ?MenuItem
            {
                return new MenuItem(
                    'Daily bonus',
                    icon: 'sl.linear.gift',
                    counter: 1,
                    order: 20,
                    fragment: new FragmentTarget('bonus', 'claim'),
                );
            }
        });
        $registry->add(SurfaceKeys::USER_MENU_ITEM, new class implements UserMenuItem {
            public function provide(User $user): ?MenuItem
            {
                return new MenuItem('Tickets', '/support', order: 10);
            }
        });
        $registry->add(
            SurfaceKeys::USER_MENU_ITEM,
            new class implements UserMenuItem {
                public function provide(User $user): ?MenuItem
                {
                    return new MenuItem('Moderation', '/staff');
                }
            },
            permission: 'staff.inbox',
        );
        $registry->add(SurfaceKeys::USER_MENU_ITEM, new class implements UserMenuItem {
            public function provide(User $user): ?MenuItem
            {
                throw new RuntimeException('module is broken');
            }
        });
        $card = new UserCard($registry);
        $labels = static fn(array $items): array => array_map(
            static fn(MenuItem $item): string => $item->label,
            $items,
        );

        self::assertSame(['Tickets', 'Daily bonus'], $labels($card->menu(self::user(1), self::can())));
        self::assertSame(
            ['Tickets', 'Daily bonus', 'Moderation'],
            $labels($card->menu(
                self::user(1),
                self::can([
                    'staff.inbox',
                ]),
            )),
        );
        self::assertSame(
            '/wire?_surface=bonus&_fragment=claim',
            $card->menu(self::user(1), self::can())[1]->fragment?->path(),
        );
    }

    public function test_settings_sections_are_picked_by_tab(): void
    {
        $section = static fn(string $id, string $tab): UserSettingsSection => new class($id, $tab) implements
            UserSettingsSection {
            public function __construct(
                private readonly string $id,
                private readonly string $tab,
            ) {
            }

            public function id(): string
            {
                return $this->id;
            }

            public function tab(): string
            {
                return $this->tab;
            }

            public function title(): string
            {
                return $this->id;
            }

            public function fields(User $user): array
            {
                return [];
            }

            public function save(User $user, array $values): void
            {
            }
        };
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::USER_SETTINGS_SECTION, $section('stats.privacy', 'main'), order: 20);
        $registry->add(SurfaceKeys::USER_SETTINGS_SECTION, $section('clans.invites', 'main'), order: 10);
        $registry->add(SurfaceKeys::USER_SETTINGS_SECTION, $section('shop.mail', 'notifications'));
        $card = new UserCard($registry);
        $ids = static fn(array $sections): array => array_map(
            static fn(UserSettingsSection $s): string => $s->id(),
            $sections,
        );

        self::assertSame(['clans.invites', 'stats.privacy'], $ids($card->settingsSections('main', self::can())));
        self::assertSame(['shop.mail'], $ids($card->settingsSections('notifications', self::can())));
        self::assertSame([], $ids($card->settingsSections('account', self::can())));
    }

    public function test_attributes_in_a_surfaces_directory_reach_the_registry(): void
    {
        $registry = new SurfaceRegistry();
        $found = ( new SurfaceScanner() )->scanInto(
            $registry,
            [__DIR__ . '/Fixtures/Surfaces'],
            'Flute\\Tests\\Unit\\CoreModules\\Profile\\Fixtures\\Surfaces',
        );

        self::assertSame(6, $found);
        foreach ([
            SurfaceKeys::USER_CARD_LINE,
            SurfaceKeys::USER_CARD_ACTION,
            SurfaceKeys::USER_MENU_ITEM,
            SurfaceKeys::USER_NAME_DECORATION,
            SurfaceKeys::USER_SETTINGS_SECTION,
            SurfaceKeys::PLAYER_CARD_LINE,
        ] as $key) {
            self::assertTrue($registry->has($key), $key);
        }
        self::assertSame([], ( new UserCard($registry) )->lines(self::user(1), null, self::can()));
        self::assertSame(
            ['Scanned'],
            self::labels(( new UserCard($registry) )->lines(
                self::user(1),
                null,
                self::can([
                    'scan.view',
                ]),
            )),
        );
    }
}
