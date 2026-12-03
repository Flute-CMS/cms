<?php

declare(strict_types = 1);

namespace Tests\Unit\Core\Database;

use Flute\Core\Database\Entities\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserUriPatternTest extends TestCase
{
    #[DataProvider('addresses')]
    public function test_the_address_of_a_profile(string $uri, bool $allowed): void
    {
        self::assertSame($allowed, preg_match(User::URI_PATTERN, $uri) === 1);
    }

    /** @return iterable<array{string, bool}> */
    public static function addresses(): iterable
    {
        yield ['flames', true];
        yield ['1e5', true];
        yield ['editor2', true];
        yield ['42', false];
        yield ['4.2', false];
        yield ['settings', false];
        yield ['editor', false];
        yield ["flames\n", false];
        yield ['a/b', false];
    }
}
