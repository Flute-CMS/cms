<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\KeyValuesParser;
use Flute\Tests\Support\FluteTestCase;

final class KeyValuesParserTest extends FluteTestCase
{
    public function test_hostile_nesting_stops_at_the_depth_cap_instead_of_exhausting_the_stack(): void
    {
        $parsed = KeyValuesParser::parse(str_repeat('a { ', 200000));

        $depth = 0;
        while (is_array($parsed['a'] ?? null)) {
            $parsed = $parsed['a'];
            $depth++;
        }

        self::assertLessThanOrEqual(32, $depth);
    }

    public function test_normal_nesting_is_parsed(): void
    {
        $parsed = KeyValuesParser::parse('"Databases" { "lr" { "host" "db" "port" "3307" } }');

        self::assertSame(['Databases' => ['lr' => ['host' => 'db', 'port' => '3307']]], $parsed);
    }
}
