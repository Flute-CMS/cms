<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Players\SteamId;
use PHPUnit\Framework\TestCase;

class SteamIdTest extends TestCase
{
    public function test_steam2_to_steam64(): void
    {
        $this->assertSame('76561197960287930', SteamId::toSteam64('STEAM_0:0:11101'));
        $this->assertSame('76561197960287930', SteamId::toSteam64('STEAM_1:0:11101'));
    }

    public function test_steam3_to_steam64(): void
    {
        $this->assertSame('76561197960287930', SteamId::toSteam64('[U:1:22202]'));
        $this->assertSame('76561197960287930', SteamId::toSteam64('U:1:22202'));
    }

    public function test_steam64_passthrough_and_trim(): void
    {
        $this->assertSame('76561197960287930', SteamId::toSteam64(' 76561197960287930 '));
    }

    public function test_invalid_returns_null(): void
    {
        $this->assertNull(SteamId::toSteam64('nickname'));
        $this->assertNull(SteamId::toSteam64('STEAM_0:2:11101'));
        $this->assertNull(SteamId::toSteam64(''));
    }

    public function test_round_trip(): void
    {
        $this->assertSame('STEAM_1:0:11101', SteamId::toSteam2('76561197960287930'));
        $this->assertSame(22202, SteamId::accountId('76561197960287930'));
        $this->assertNull(SteamId::toSteam2('123'));
    }

    public function test_account_ids_past_the_7656119_prefix(): void
    {
        self::assertSame('76561200000000000', SteamId::toSteam64('76561200000000000'));
        self::assertSame('76561200000000000', SteamId::toSteam64('[U:1:2039734272]'));
        self::assertSame(2039734272, SteamId::accountId('76561200000000000'));
    }

    public function test_ids_outside_the_32_bit_account_range_are_never_converted(): void
    {
        self::assertSame('76561190000000000', SteamId::toSteam64('76561190000000000'));
        self::assertNull(SteamId::toSteam2('76561190000000000'));
        self::assertNull(SteamId::accountId('76561209999999999'));
        self::assertNull(SteamId::toSteam64('[U:1:4294967296]'));
        self::assertNull(SteamId::toSteam64('STEAM_0:1:99999999999999999999'));
        self::assertSame('76561202255233023', SteamId::toSteam64('[U:1:4294967295]'));
    }
}
