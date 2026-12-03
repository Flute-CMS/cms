<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Components\Data\ComponentSources;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\ServerQuery\OfflineServerQueries;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The member, counter, socials and menu sources against a real schema, read the way a block reads them. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CoreSourcesTest extends IntegrationTestCase
{
    public function test_member_sources_list_public_users_only_and_count_them(): void
    {
        $app = $this->bootApp('/');
        // The counters ask every enabled server for its live status; the seed rows hold real addresses.
        $app->bind(ServerQueryService::class, new OfflineServerQueries());
        $sources = $app->get(ComponentSources::class);
        $db = $app->get(DatabaseInterface::class);
        $tag = 'src' . bin2hex(random_bytes(3));
        cache()->clear();
        $before = $sources->rows('site_stats')[0];
        $ids = [];

        try {
            $ids[] = self::user($tag . '-old', new \DateTimeImmutable('-1 hour'));
            $ids[] = $seen = self::user($tag . '-seen', new \DateTimeImmutable());
            $ids[] = self::user($tag . '-hidden', new \DateTimeImmutable(), hidden: true);
            $ids[] = self::user($tag . '-temp', new \DateTimeImmutable(), temporary: true);
            cache()->clear();

            $new = array_column($sources->rows('users_new'), null, 'name');
            self::assertArrayHasKey($tag . '-old', $new);
            self::assertArrayNotHasKey($tag . '-hidden', $new);
            self::assertArrayNotHasKey($tag . '-temp', $new);
            self::assertSame(['name', 'avatar', 'link', 'date', 'datetime'], array_keys($new[$tag . '-seen']));
            self::assertStringEndsWith('/profile/' . $seen, $new[$tag . '-seen']['link']);
            self::assertSame(date('d.m.Y'), $new[$tag . '-seen']['date']);
            self::assertCount(1, $sources->bound('users_new limit=1'));
            self::assertLessThanOrEqual(12, count($sources->bound('users_new limit=99')));

            $online = $sources->rows('users_online');
            self::assertSame($tag . '-seen', $online[0]['name']);
            self::assertSame(['name', 'avatar', 'link'], array_keys($online[0]));
            self::assertNotContains($tag . '-old', array_column($online, 'name'));
            self::assertNotContains($tag . '-hidden', array_column($online, 'name'));

            $stats = $sources->rows('site_stats', ['junk' => '1'], 5);
            self::assertCount(1, $stats);
            self::assertSame(
                [
                    'users_total',
                    'users_online',
                    'users_today',
                    'servers',
                    'servers_online',
                    'players_online',
                    'max_players',
                ],
                array_keys($stats[0]),
            );
            self::assertSame($before['users_total'] + 2, $stats[0]['users_total']);
            self::assertSame($before['users_online'] + 1, $stats[0]['users_online']);
            self::assertSame($before['users_today'] + 2, $stats[0]['users_today']);

            foreach ([$new, $online, $stats] as $rows) {
                self::assertStringNotContainsString('@', (string) json_encode($rows));
            }
        } finally {
            // raw: the entity delete is a soft delete and would leave the rows behind
            foreach ($ids as $id) {
                $db->table('users')->delete(['id' => $id])->run();
            }

            cache()->clear();
        }
    }

    public function test_navigation_and_socials_read_the_site_menu_for_a_guest(): void
    {
        $app = $this->bootApp('/');
        $app->bind(ServerQueryService::class, new OfflineServerQueries());
        $sources = $app->get(ComponentSources::class);
        $tag = 'src' . bin2hex(random_bytes(3));

        try {
            self::item($tag . ' open', '/open-' . $tag, -3);
            self::item($tag . ' members', '/members', -2, loggedIn: true);
            self::item('{"en":"' . $tag . ' en","ru":"' . $tag . ' ру"}', '', -1);
            cache()->clear();

            $rows = $sources->rows('navigation', [], 2);
            self::assertCount(2, $rows);
            self::assertSame($tag . ' open', $rows[0]['title']);
            self::assertStringEndsWith('/open-' . $tag, $rows[0]['url']);
            self::assertSame(['title', 'url', 'icon', 'new_tab'], array_keys($rows[0]));
            self::assertContains($rows[1]['title'], [$tag . ' en', $tag . ' ру']);
            self::assertSame('#', $rows[1]['url']);

            foreach ($sources->rows('socials') as $social) {
                self::assertSame(['name', 'icon', 'url'], array_keys($social));
                self::assertStringStartsNotWith('{', $social['name']);
            }

            self::assertSame(array_keys($sources->all()), array_keys($sources->samples()));
            self::assertLessThanOrEqual(2, count($sources->samples()['navigation']));
        } finally {
            foreach (NavbarItem::query()
                ->where('title', 'like', '%' . $tag . '%')
                ->fetchAll() as $item) {
                $item->delete();
            }

            cache()->clear();
        }
    }

    private static function user(
        string $name,
        \DateTimeImmutable $seen,
        bool $hidden = false,
        bool $temporary = false,
    ): int {
        $user = new User();
        $user->name = $name;
        $user->email = $name . '@example.test';
        $user->hidden = $hidden;
        $user->isTemporary = $temporary;
        $user->last_logged = $seen;
        $user->save();

        return $user->id;
    }

    private static function item(string $title, string $url, int $position, bool $loggedIn = false): void
    {
        $item = new NavbarItem();
        $item->title = $title;
        $item->url = $url;
        $item->position = $position;
        $item->visibleOnlyForLoggedIn = $loggedIn;
        $item->createdAt = new \DateTimeImmutable();
        $item->save();
    }
}
