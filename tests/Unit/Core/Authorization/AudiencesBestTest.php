<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\Audiences;
use PHPUnit\Framework\TestCase;

final class AudiencesBestTest extends TestCase
{
    public function test_an_account_gets_the_best_level_of_its_groups(): void
    {
        $levels = ['all' => 3, 'role:2' => 6, 'priv:vip' => 7];

        self::assertSame(3, Audiences::best($levels, ['all']));
        self::assertSame(6, Audiences::best($levels, ['all', 'role:2']));
        self::assertSame(7, Audiences::best($levels, ['all', 'role:2', 'priv:vip']));
    }

    public function test_everyone_and_unset_groups_take_their_defaults(): void
    {
        self::assertSame(7, Audiences::best([], ['all'], everyone: 7));
        self::assertSame(
            7,
            Audiences::best(['role:2' => 1], ['all', 'role:2'], everyone: 7),
            'a lower group never lowers',
        );
        self::assertSame(0, Audiences::best(['all' => 0], ['all', 'role:9']));
        self::assertSame(2, Audiences::best(['all' => 0], ['all', 'role:9'], missing: 2));
    }

    public function test_group_keys(): void
    {
        self::assertTrue(Audiences::isKey('all'));
        self::assertTrue(Audiences::isKey('role:12'));
        self::assertTrue(Audiences::isKey('priv:vip.gold'));
        self::assertFalse(Audiences::isKey('Role:1'));
        self::assertFalse(Audiences::isKey('bad key'));
        self::assertFalse(Audiences::isKey(5));
    }
}
