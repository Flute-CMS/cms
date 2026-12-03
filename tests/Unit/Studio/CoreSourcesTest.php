<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Modules\Studio\Components\Data\ComponentSource;
use Flute\Core\Modules\Studio\Components\Data\ComponentSources;
use Flute\Core\Modules\Studio\Components\Data\CoreSources;
use Flute\Core\Modules\Studio\Components\Data\NavigationSource;
use Flute\Core\Modules\Studio\Components\Data\SocialsSource;
use Flute\Core\Modules\Studio\Components\Data\UsersNewSource;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;

final class CoreSourcesTest extends TestCase
{
    public function test_every_core_source_describes_itself_for_the_brief(): void
    {
        $registry = new SurfaceRegistry();
        CoreSources::register($registry);
        $sources = new ComponentSources($registry);

        self::assertSame(
            [
                'servers',
                'players_online',
                'purchases_recent',
                'donors_top',
                'users_new',
                'users_online',
                'site_stats',
                'socials',
                'navigation',
                'json',
            ],
            array_keys($sources->all()),
        );

        foreach ($sources->all() as $key => $source) {
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $key);
            self::assertNotSame('', $source->label());
            self::assertNotSame('', $source->description());
            self::assertSame($key === 'json', $source->fields() === [], $key);
            self::assertArrayNotHasKey('limit', $source->params());

            foreach ($source->fields() as $field) {
                self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $field, $key);
                self::assertNotContains($field, ['email', 'login', 'ip', 'password', 'balance'], $key);
            }
        }

        $brief = implode("\n", $sources->brief());

        foreach (array_keys($sources->all()) as $key) {
            self::assertStringContainsString($key . ' — ', $brief);
        }

        self::assertStringContainsString(
            'row fields: name, avatar, link, date, datetime · params: limit: 1-12',
            $brief,
        );
    }

    public function test_samples_give_a_few_truncated_real_rows_per_source(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, self::fake('news', [
            ['title' => str_repeat('я', 200), 'views' => 7],
            ['title' => 'B', 'views' => 1],
            ['title' => 'C', 'views' => 0],
        ]));
        $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, self::fake('quiet', []));
        $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, self::fake(
            'boom',
            static fn(): array => throw new \RuntimeException('db down'),
        ));
        $sources = new ComponentSources($registry);

        self::assertSame(
            [
                'news' => [['title' => str_repeat('я', 80) . '…', 'views' => 7], ['title' => 'B', 'views' => 1]],
                'quiet' => [],
                'boom' => [],
            ],
            $sources->samples(),
        );
        self::assertCount(1, $sources->samples(1)['news']);
        self::assertCount(3, $sources->samples(99)['news']);
        self::assertCount(1, $sources->samples(0)['news']);
    }

    public function test_new_members_skip_hidden_temporary_and_banned_users(): void
    {
        $banned = self::user('banned');
        $block = new UserBlock();
        $block->isActive = true;
        $block->blockedUntil = null;
        $banned->blocksReceived = [$block];

        $served = self::user('served');
        $old = new UserBlock();
        $old->isActive = false;
        $served->blocksReceived = [$old];

        $hidden = self::user('hidden');
        $hidden->hidden = true;
        $temporary = self::user('temporary');
        $temporary->isTemporary = true;

        $users = [$hidden, self::user('a'), $temporary, $banned, 'not a user', $served, self::user('b')];

        self::assertSame(['a', 'served', 'b'], array_column(UsersNewSource::listable($users, 12), 'name'));
        self::assertSame(['a', 'served'], array_column(UsersNewSource::listable($users, 2), 'name'));
        self::assertSame([], UsersNewSource::listable([], 12));
    }

    public function test_navigation_is_the_guest_projection_of_the_top_level(): void
    {
        $group = self::item(1, 'Servers', null);
        $members = self::item(2, 'Cabinet', '/lk');
        $members->visibleOnlyForLoggedIn = true;
        $staff = self::item(3, 'Staff', '/staff');
        $staff->roles = [new Role()];
        $mobile = self::item(4, 'Tab', '/tab');
        $mobile->visibility = 'mobile';
        $guests = self::item(5, 'Rules', 'https://example.com/rules');
        $guests->visibleOnlyForGuests = true;
        $guests->new_tab = true;
        $gated = self::item(6, 'Secret list', '/secret', $group);
        $gated->visibleOnlyForLoggedIn = true;
        $child = self::item(7, 'All servers', 'https://example.com/servers', $group);
        $empty = self::item(8, 'Empty group', '');

        $rows = NavigationSource::project([
            $group,
            $members,
            $staff,
            $mobile,
            'junk',
            $guests,
            $gated,
            $child,
            $empty,
        ], 12);

        self::assertSame(
            [
                [
                    'title' => 'Servers',
                    'url' => 'https://example.com/servers',
                    'icon' => 'sl.linear.home',
                    'new_tab' => '',
                ],
                [
                    'title' => 'Rules',
                    'url' => 'https://example.com/rules',
                    'icon' => 'sl.linear.home',
                    'new_tab' => '1',
                ],
                ['title' => 'Empty group', 'url' => '#', 'icon' => 'sl.linear.home', 'new_tab' => ''],
            ],
            $rows,
        );
        self::assertCount(1, NavigationSource::project([$group, $guests], 1));
        self::assertSame([], NavigationSource::project([$members, $staff], 12));
        self::assertSame([], NavigationSource::project([], 12));
    }

    public function test_socials_keep_name_icon_and_a_safe_url_only(): void
    {
        $rows = SocialsSource::project([
            ['name' => 'Discord', 'icon' => 'si.brands.discord', 'url' => 'https://discord.gg/x', 'id' => 4],
            ['name' => 'Evil', 'icon' => 'x', 'url' => 'javascript:alert(1)'],
            (object) ['name' => 'Telegram', 'icon' => 'si.brands.telegram', 'url' => 'https://t.me/x'],
            ['name' => 'Third', 'icon' => '', 'url' => '/go'],
        ], 2);

        self::assertSame(
            [
                ['name' => 'Discord', 'icon' => 'si.brands.discord', 'url' => 'https://discord.gg/x'],
                ['name' => 'Telegram', 'icon' => 'si.brands.telegram', 'url' => 'https://t.me/x'],
            ],
            $rows,
        );
        self::assertSame([], SocialsSource::project([], 12));
    }

    private static function user(string $name): User
    {
        $user = new User();
        $user->name = $name;

        return $user;
    }

    private static function item(int $id, string $title, ?string $url, ?NavbarItem $parent = null): NavbarItem
    {
        $item = new NavbarItem();
        $item->id = $id;
        $item->title = $title;
        $item->url = $url;
        $item->icon = 'sl.linear.home';
        $item->parent = $parent;

        return $item;
    }

    /** @param list<array<string, scalar>>|\Closure $rows */
    private static function fake(string $key, array|\Closure $rows): ComponentSource
    {
        return new class($key, $rows) implements ComponentSource {
            public function __construct(
                private readonly string $key,
                private readonly array|\Closure $rows,
            ) {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return $this->key;
            }

            public function description(): string
            {
                return 'test rows';
            }

            public function params(): array
            {
                return [];
            }

            public function fields(): array
            {
                return ['title'];
            }

            public function rows(array $params, int $limit): array
            {
                return $this->rows instanceof \Closure ? ( $this->rows )($params, $limit) : $this->rows;
            }
        };
    }
}
