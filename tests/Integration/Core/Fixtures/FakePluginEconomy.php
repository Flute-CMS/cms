<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Contracts\PluginEconomy;
use RuntimeException;

/** `$fail` makes the next write throw. */
final class FakePluginEconomy implements PluginEconomy
{
    public const INTEGRATION = 'phpunit_economy';

    /** @var list<array{string, int, string, int, ?string}> */
    public static array $calls = [];

    public static ?string $fail = null;

    public function integration(): string
    {
        return self::INTEGRATION;
    }

    public function deposit(
        Server $server,
        DatabaseInterface $db,
        IdentityRef $player,
        int $amount,
        ?string $currency,
    ): void {
        $this->write('deposit', $server, $player, $amount, $currency);
    }

    public function withdraw(
        Server $server,
        DatabaseInterface $db,
        IdentityRef $player,
        int $amount,
        ?string $currency,
    ): void {
        $this->write('withdraw', $server, $player, $amount, $currency);
    }

    private function write(string $what, Server $server, IdentityRef $player, int $amount, ?string $currency): void
    {
        if (self::$fail !== null) {
            throw new RuntimeException(self::$fail);
        }
        self::$calls[] = [$what, $server->id, $player->value, $amount, $currency];
    }
}
