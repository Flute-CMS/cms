<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Contracts\GroupCarrier;
use RuntimeException;

/** Carries the groups of the servers listed in `$servers`, but for those in `$left`; `$fail` makes the next call throw. */
final class FakeGroupCarrier implements GroupCarrier
{
    /** @var list<int> */
    public static array $servers = [];

    /** @var list<array{string, int, string, string, ?string}> */
    public static array $calls = [];

    public static ?string $fail = null;

    /** @var list<string> groups left to the plugin */
    public static array $left = [];

    public function carries(Server $server, ?string $group = null): bool
    {
        return in_array($server->id, self::$servers, true) && !in_array($group, self::$left, true);
    }

    public function add(
        Server $server,
        IdentityRef $player,
        string $group,
        ?DateTimeImmutable $until,
        ?string $name,
    ): void {
        $this->note('add', $server, $player, $group, $until?->format(DATE_ATOM));
    }

    public function remove(Server $server, IdentityRef $player, string $group): void
    {
        $this->note('remove', $server, $player, $group, null);
    }

    private function note(string $what, Server $server, IdentityRef $player, string $group, ?string $until): void
    {
        if (self::$fail !== null) {
            throw new RuntimeException(self::$fail);
        }
        self::$calls[] = [$what, $server->id, $player->value, $group, $until];
    }
}
