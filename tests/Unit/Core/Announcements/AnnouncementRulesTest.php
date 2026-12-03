<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Announcements;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementRules;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;
use Flute\Core\Modules\Announcements\Services\AnnouncementSnapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnnouncementRulesTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const UNITS = ['d' => 'д', 'h' => 'ч', 'm' => 'мин', 's' => 'с'];

    /** @param array<string, mixed> $props */
    private static function snap(array $props = []): AnnouncementSnapshot
    {
        $a = new Announcement();
        $a->id = 7;
        $a->status = 'published';
        $a->text = 'Вайп в пятницу';
        foreach ($props as $key => $value) {
            $a->{$key} = $value;
        }

        return AnnouncementSnapshot::of($a);
    }

    private static function at(int $offset): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . ( self::NOW + $offset ));
    }

    public function test_schedule_states_and_boundaries(): void
    {
        self::assertSame('draft', AnnouncementRules::state(self::snap(['status' => 'draft']), self::NOW));
        self::assertSame('live', AnnouncementRules::state(self::snap(), self::NOW));
        self::assertSame('scheduled', AnnouncementRules::state(self::snap(['startsAt' => self::at(1)]), self::NOW));
        self::assertSame('live', AnnouncementRules::state(self::snap(['startsAt' => self::at(0)]), self::NOW));
        self::assertSame('live', AnnouncementRules::state(self::snap(['endsAt' => self::at(1)]), self::NOW));
        self::assertSame('ended', AnnouncementRules::state(self::snap(['endsAt' => self::at(0)]), self::NOW));
    }

    public function test_countdown_at_zero_ends_unless_there_is_an_after_text(): void
    {
        self::assertSame('live', AnnouncementRules::state(self::snap(['countdownAt' => self::at(60)]), self::NOW));
        self::assertSame('ended', AnnouncementRules::state(self::snap(['countdownAt' => self::at(0)]), self::NOW));
        self::assertSame('live', AnnouncementRules::state(self::snap([
            'countdownAt' => self::at(-60),
            'afterText' => 'Вайп идёт!',
        ]), self::NOW));
    }

    public function test_audience(): void
    {
        $roles = self::snap(['audience' => 'roles', 'roles' => [3, 5]]);

        self::assertTrue(AnnouncementRules::matchesAudience(self::snap(), false, []));
        self::assertTrue(AnnouncementRules::matchesAudience(self::snap(['audience' => 'guests']), false, []));
        self::assertFalse(AnnouncementRules::matchesAudience(self::snap(['audience' => 'guests']), true, []));
        self::assertTrue(AnnouncementRules::matchesAudience(self::snap(['audience' => 'users']), true, []));
        self::assertFalse(AnnouncementRules::matchesAudience(self::snap(['audience' => 'users']), false, []));
        self::assertTrue(AnnouncementRules::matchesAudience($roles, true, [1, 5]));
        self::assertFalse(AnnouncementRules::matchesAudience($roles, true, [1, 2]));
        self::assertFalse(AnnouncementRules::matchesAudience($roles, false, [5]));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function paths(): iterable
    {
        yield 'home exact' => ['/', '/', true];
        yield 'home is not a prefix' => ['/', '/shop', false];
        yield 'exact' => ['/shop', '/shop', true];
        yield 'trailing slash' => ['/shop/', '/shop', true];
        yield 'no leading slash' => ['shop', '/shop', true];
        yield 'case' => ['/Shop', '/shop', true];
        yield 'section root' => ['/news/*', '/news', true];
        yield 'section child' => ['/news/*', '/news/wipe-friday', true];
        yield 'section sibling' => ['/news/*', '/newsletter', false];
        yield 'wildcard middle' => ['/servers/*/stats', '/servers/3/stats', true];
    }

    #[DataProvider('paths')]
    public function test_path_patterns(string $pattern, string $path, bool $expected): void
    {
        self::assertSame($expected, AnnouncementRules::pathMatches($pattern, $path));
    }

    public function test_page_modes(): void
    {
        $only = self::snap(['pagesMode' => 'only', 'pages' => "/shop\n/news/*"]);
        $except = self::snap(['pagesMode' => 'except', 'pages' => '/shop']);

        self::assertTrue(AnnouncementRules::matchesPage(self::snap(), '/anything'));
        self::assertTrue(AnnouncementRules::matchesPage($only, '/news/1'));
        self::assertFalse(AnnouncementRules::matchesPage($only, '/'));
        self::assertFalse(AnnouncementRules::matchesPage($except, '/shop'));
        self::assertTrue(AnnouncementRules::matchesPage($except, '/'));
    }

    /** @return iterable<string, array{int, string}> */
    public static function durations(): iterable
    {
        yield 'days and hours' => [( 2 * 86_400 ) + ( 4 * 3600 ) + 59, '2 д 4 ч'];
        yield 'whole days' => [( 3 * 86_400 ) + 30, '3 д'];
        yield 'hours and minutes' => [( 4 * 3600 ) + ( 5 * 60 ), '4 ч 5 мин'];
        yield 'minutes and seconds' => [( 5 * 60 ) + 12, '5 мин 12 с'];
        yield 'seconds' => [40, '40 с'];
        yield 'zero' => [0, '0 с'];
        yield 'negative clamps' => [-5, '0 с'];
    }

    #[DataProvider('durations')]
    public function test_countdown_format(int $seconds, string $expected): void
    {
        self::assertSame($expected, AnnouncementRules::countdown($seconds, self::UNITS));
    }

    public function test_hash_changes_with_content_only(): void
    {
        $base = self::snap();

        self::assertSame($base->hash(), self::snap(['priority' => 9, 'audience' => 'users'])->hash());
        self::assertNotSame($base->hash(), self::snap(['text' => 'Вайп в субботу'])->hash());
        self::assertNotSame($base->hash(), self::snap(['countdownAt' => self::at(60)])->hash());
    }

    public function test_pick_takes_the_highest_priority_live_match_per_slot(): void
    {
        $low = self::snap(['id' => 1, 'priority' => 0]);
        $high = self::snap(['id' => 2, 'priority' => 5]);
        $later = self::snap(['id' => 3, 'priority' => 9, 'startsAt' => self::at(3600)]);
        $guests = self::snap(['id' => 4, 'priority' => 8, 'audience' => 'guests']);
        $popup = self::snap(['id' => 5, 'type' => 'popup']);

        $picked = AnnouncementService::pick([$low, $high, $later, $guests, $popup], '/', true, [], [], self::NOW);

        self::assertSame(2, $picked['bar']?->id);
        self::assertSame(5, $picked['popup']?->id);
        self::assertSame(4, AnnouncementService::pick([$low, $guests], '/', false, [], [], self::NOW)['bar']?->id);
    }

    public function test_pick_skips_what_the_visitor_dismissed_until_the_content_changes(): void
    {
        $bar = self::snap(['id' => 1, 'priority' => 5]);
        $next = self::snap(['id' => 2]);
        $sticky = self::snap(['id' => 3, 'priority' => 5, 'dismissible' => false]);

        self::assertSame(
            2,
            AnnouncementService::pick([$bar, $next], '/', false, [], [$bar->token()], self::NOW)['bar']?->id,
        );
        self::assertSame(
            1,
            AnnouncementService::pick([$bar, $next], '/', false, [], ['1-00000000'], self::NOW)['bar']?->id,
        );
        self::assertSame(
            3,
            AnnouncementService::pick([$sticky], '/', false, [], [$sticky->token()], self::NOW)['bar']?->id,
        );

        $once = self::snap(['id' => 4, 'type' => 'popup']);
        $always = self::snap(['id' => 5, 'type' => 'popup', 'frequency' => 'always']);
        self::assertNull(AnnouncementService::pick([$once], '/', false, [], [$once->token()], self::NOW)['popup']);
        self::assertSame(
            5,
            AnnouncementService::pick([$always], '/', false, [], [$always->token()], self::NOW)['popup']?->id,
        );
    }

    public function test_cookie_tokens_are_whitelisted(): void
    {
        self::assertSame(
            ['7-0a1b2c3d', '12-ffffffff'],
            AnnouncementService::cookieTokens('7-0a1b2c3d.garbage.12-ffffffff.<script>.3-XYZ'),
        );
        self::assertSame([], AnnouncementService::cookieTokens(null));
    }

    public function test_an_announcement_saved_before_buttons_and_icons_keeps_its_dismissal_token(): void
    {
        $old = self::snap(['buttonLabel' => 'Go', 'buttonUrl' => '/shop', 'buttonNewTab' => true]);

        self::assertSame(
            substr(md5((string) json_encode(['bar', null, 'Вайп в пятницу', null, 'Go', '/shop', null, null])), 0, 8),
            $old->hash(),
        );
        self::assertNotSame(
            $old->hash(),
            self::snap(['buttonLabel' => 'Go', 'buttonUrl' => '/shop', 'icon' => 'sl.linear.star'])->hash(),
        );
    }

    public function test_links_are_site_paths_or_http_and_icons_are_pack_keys(): void
    {
        self::assertTrue(AnnouncementRules::isLink('/season'));
        self::assertTrue(AnnouncementRules::isLink('HTTPS://example.test'));
        self::assertFalse(AnnouncementRules::isLink('//evil.example'));
        self::assertFalse(AnnouncementRules::isLink('javascript:alert(1)'));
        self::assertFalse(AnnouncementRules::isLink('season'));
        self::assertTrue(AnnouncementRules::isIcon('sl.linear.home-2'));
        self::assertTrue(AnnouncementRules::isIcon('ph.bold.discord-logo-bold'));
        self::assertFalse(AnnouncementRules::isIcon('<svg/>'));
        self::assertFalse(AnnouncementRules::isIcon('sl'));
    }
}
