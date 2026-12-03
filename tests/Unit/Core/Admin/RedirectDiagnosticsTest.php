<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Redirects\Support\RedirectDiagnostics;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Tests\Support\FluteTestCase;

final class RedirectDiagnosticsTest extends FluteTestCase
{
    public function test_an_encoded_and_a_typed_path_are_the_same_rule(): void
    {
        $diagnostics = new RedirectDiagnostics([
            ['id' => 1, 'from' => '/новости', 'to' => '/news'],
            ['id' => 2, 'from' => '/%D0%BD%D0%BE%D0%B2%D0%BE%D1%81%D1%82%D0%B8', 'to' => '/blog'],
            ['id' => 3, 'from' => '/news', 'to' => '/%D0%BD%D0%BE%D0%B2%D0%BE%D1%81%D1%82%D0%B8'],
        ]);

        self::assertContains(RedirectDiagnostics::DUPLICATE, $diagnostics->issuesFor(2));
        self::assertContains(RedirectDiagnostics::LOOP, $diagnostics->issuesFor(3));
    }

    public function test_a_query_is_read_as_php_reads_it(): void
    {
        $decoded = RedirectsListener::decoded(...);

        self::assertNotSame($decoded('/search?q=C%2B%2B'), $decoded('/search?q=C%20%20'));
        self::assertSame($decoded('/search?q=C%2B%2B'), $decoded('/search?q=C%2b%2b'));
        self::assertSame($decoded('/x?a=1%202'), $decoded('/x?a=1+2'));
        self::assertNotSame($decoded('/x?a=1+2'), $decoded('/x?a=12'));
        self::assertNotSame($decoded('/x?q=a&sort=b'), $decoded('/x?q=a%26sort=b'));
        self::assertNotSame($decoded('/x?q=a'), $decoded('/x%3Fq=a'));
        self::assertSame('/a+b', $decoded('/a%2Bb'), 'a path keeps its plus');
    }

    public function test_a_typed_plus_and_an_encoded_space_are_one_rule(): void
    {
        $diagnostics = new RedirectDiagnostics([
            ['id' => 1, 'from' => '/x?q=a+b', 'to' => '/one'],
            ['id' => 2, 'from' => '/x?q=a%20b', 'to' => '/two'],
            ['id' => 3, 'from' => '/x?q=a%2Bb', 'to' => '/three'],
        ]);

        self::assertContains(RedirectDiagnostics::DUPLICATE, $diagnostics->issuesFor(2));
        self::assertNotContains(RedirectDiagnostics::DUPLICATE, $diagnostics->issuesFor(3));
    }

    public function test_a_rule_the_core_sends_back_is_a_loop_and_never_fires(): void
    {
        $diagnostics = new RedirectDiagnostics([['id' => 1, 'from' => '/', 'to' => '/home']]);
        self::assertSame([RedirectDiagnostics::LOOP], $diagnostics->issuesFor(1));

        $rule = static fn(string $to, array $groups = []): array => ['toUrl' => $to, 'conditionGroups' => $groups];
        $kept = RedirectsListener::withoutLoops([
            '/' => [$rule('/home'), $rule('/start')],
            '/home' => [$rule('/start')],
            '/a' => [$rule('/b')],
            '/b' => [$rule('/a')],
            '/shop' => [$rule('/shop?tab=1')],
            '/en' => [$rule('/en', [['conditions' => []]])],
            '/old' => [$rule('/new')],
        ]);

        self::assertSame(['/', '/home', '/en', '/old'], array_keys($kept));
        self::assertCount(2, $kept['/'], 'a rule of the admin goes before the built-in address');
        self::assertSame([], RedirectsListener::withoutLoops(['/' => [$rule('/home')]]));
    }
}
