<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Admin\Packages\Server\Contracts\PanelProvider;
use Flute\Admin\Packages\Server\Providers\AmpProvider;
use Flute\Admin\Packages\Server\Providers\CshostProvider;
use Flute\Admin\Packages\Server\Providers\GameApProvider;
use Flute\Admin\Packages\Server\Providers\McsManagerProvider;
use Flute\Admin\Packages\Server\Providers\MulticraftProvider;
use Flute\Admin\Packages\Server\Providers\MyArenaProvider;
use Flute\Admin\Packages\Server\Providers\NitradoProvider;
use Flute\Admin\Packages\Server\Providers\PterodactylProvider;
use Flute\Admin\Packages\Server\Providers\PufferPanelProvider;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Resolves the provider per connection type; add one with register(), never by branching on type.
 */
final class PanelProviderRegistry
{
    /** @var array<string, PanelProvider> type key => provider */
    private array $byType = [];

    public function __construct()
    {
        $this->register(new PterodactylProvider());
        $this->register(new MyArenaProvider());
        $this->register(new CshostProvider());
        $this->register(new GameApProvider());
        $this->register(new MulticraftProvider());
        $this->register(new NitradoProvider());
        $this->register(new PufferPanelProvider());
        $this->register(new AmpProvider());
        $this->register(new McsManagerProvider());
    }

    public function register(PanelProvider $provider): void
    {
        foreach ($provider->handles() as $type) {
            $this->byType[$type] = $provider;
        }
    }

    /** @deprecated use register() instead */
    public function add(PanelProvider $provider): void
    {
        $this->register($provider);
    }

    public function has(string $type): bool
    {
        return isset($this->byType[$type]);
    }

    /**
     * @throws \RuntimeException when no provider serves the type
     */
    public function get(string $type): PanelProvider
    {
        return (
            $this->byType[$type] ?? throw new \RuntimeException(__('admin-server.panel.errors.unknown_provider', [
                '%type%' => $type,
            ]))
        );
    }

    /** @return array<string, PanelProvider> type key => provider */
    public function all(): array
    {
        return $this->byType;
    }

    /**
     * @deprecated use get() instead
     *
     * @throws \RuntimeException when no provider serves the type
     */
    public function forType(string $type): PanelProvider
    {
        return $this->get($type);
    }

    /**
     * @throws \RuntimeException when no provider serves the connection type
     */
    public function for(PanelConnection $connection): PanelProvider
    {
        return $this->get($connection->type);
    }
}
