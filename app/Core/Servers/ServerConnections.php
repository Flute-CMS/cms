<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\Contracts\ServerConnectionProvider;
use Flute\Core\Servers\Values\ConnectionCard;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Aggregates the server page's Connections cards. A provider that throws or returns null is skipped, so one broken integration cannot blank the section.
 */
final class ServerConnections
{
    /** @var array<int, list<ConnectionCard>> the server page draws the cards twice: plugins tab and health */
    private array $cards = [];

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * @return list<ConnectionCard>
     */
    public function cards(Server $server): array
    {
        return $this->cards[$server->id] ??= $this->collect($server);
    }

    /**
     * @return list<ConnectionCard>
     */
    private function collect(Server $server): array
    {
        $cards = [];
        foreach ($this->registry->providersAs(
            SurfaceKeys::SERVER_CONNECTION,
            ServerConnectionProvider::class,
        ) as $provider) {
            try {
                $card = $provider->forServer($server);
            } catch (Throwable $e) {
                $this->warn($provider, $e);

                continue;
            }
            if ($card instanceof ConnectionCard) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    private function warn(object $provider, Throwable $e): void
    {
        if (function_exists('logs')) {
            logs()->warning('Server connection provider failed: ' . $e->getMessage(), [
                'provider' => $provider::class,
            ]);
        }
    }
}
