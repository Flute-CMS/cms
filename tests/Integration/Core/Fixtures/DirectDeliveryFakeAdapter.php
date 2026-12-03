<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Contracts\ExecutesCommands;
use Flute\Core\Servers\Contracts\GameAdapter;
use Flute\Core\Servers\Contracts\KicksPlayers;
use RuntimeException;

/** Stands in for a game's RCON adapter: records what it was asked to do. */
final class DirectDeliveryFakeAdapter implements GameAdapter, ExecutesCommands, KicksPlayers
{
    public const GAME = 'phpunit-direct-game';

    /** @var list<list<string>> */
    public static array $calls = [];

    public static bool $available = true;

    public static ?string $fail = null;

    public function game(): string
    {
        return self::GAME;
    }

    public function serves(string $game): bool
    {
        return $game === self::GAME;
    }

    public function capabilities(): array
    {
        return [self::CAP_EXECUTE_COMMANDS, self::CAP_KICK, self::CAP_RCON];
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    public function availableOn(Server $server, string $capability): bool
    {
        return self::$available && $this->supports($capability);
    }

    public function identityType(): string
    {
        return 'steam';
    }

    public function execute(Server $server, string $command): string
    {
        if (self::$fail !== null) {
            throw new RuntimeException(self::$fail);
        }
        self::$calls[] = ['execute', $command];

        return '';
    }

    public function kick(Server $server, IdentityRef $identity, string $reason = ''): void
    {
        self::$calls[] = ['kick', $identity->value, $reason];
    }
}
