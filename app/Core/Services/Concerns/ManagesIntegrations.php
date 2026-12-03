<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns;

use Closure;
use Flute\Core\Database\Entities\CustomIntegration;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Throwable;

trait ManagesIntegrations
{
    /**
     * Named integrations registered by modules, keyed by their integration key (DatabaseConnection.integration).
     *
     * @var array<string, array<string, mixed>>
     */
    private array $integrations = [];

    /** @var list<Closure(): void> */
    private array $deferredIntegrations = [];

    private bool $settlingIntegrations = false;

    /**
     * Admin-defined integrations (`custom_integrations` table), keyed by integration key, cached per request.
     *
     * @var array<string, CustomIntegration>|null
     */
    private ?array $customIntegrations = null;

    /**
     * Register a named integration so the admin can find every server and connection wired to it, even before any connection row exists.
     *
     * Game-server plugins describe themselves for the admin plugin picker: `games` (server mods, required to be offered),
     * `logo`, `hint`, `popular`, `sections` (databases.cfg names the auto-scan maps here) and
     * `count` ({table, label}: a row count shown as the plugin's status); `shared` = one community-wide DB.
     *
     * Idempotent: re-registering merges metadata (provided keys win, the rest
     * keep their previous value).
     *
     * @param array<string, mixed> $meta
     */
    public function registerIntegration(string $key, array $meta = []): void
    {
        $key = trim($key);
        if ($key === '') {
            return;
        }
        if ($this->deferredIntegrations !== [] && !$this->settlingIntegrations) {
            $this->deferredIntegrations[] = fn() => $this->registerIntegration($key, $meta);

            return;
        }

        $existing = $this->integrations[$key] ?? [];

        $this->integrations[$key] = [
            ...$existing,
            ...array_filter($meta, static fn(mixed $v): bool => $v !== null),
            'label' => (string) ( $meta['label'] ?? $existing['label'] ?? $key ),
            'shared' => (bool) ( $meta['shared'] ?? $existing['shared'] ?? false ),
            'icon' => $meta['icon'] ?? $existing['icon'] ?? null,
            'url' => $meta['url'] ?? $existing['url'] ?? null,
        ];
    }

    /**
     * Runs `$register` (its own {@see registerIntegration()} calls) when the integrations are first read, in the order
     * of registration: a module that describes many plugins does not load them on every request.
     *
     * @param Closure(): void $register
     */
    public function integrationsLater(Closure $register): void
    {
        if (defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $register();

            return;
        }

        $this->deferredIntegrations[] = $register;
    }

    /** @return array<string, array<string, mixed>> */
    private function integrations(): array
    {
        if ($this->settlingIntegrations) {
            return $this->integrations;
        }

        $this->settlingIntegrations = true;

        try {
            while ($this->deferredIntegrations !== []) {
                try {
                    array_shift($this->deferredIntegrations)();
                } catch (Throwable $e) {
                    logs()->error('Integrations were not registered: ' . $e->getMessage());
                }
            }
        } finally {
            $this->settlingIntegrations = false;
        }

        return $this->integrations;
    }

    /**
     * @return array<string, CustomIntegration>
     */
    private function customIntegrations(): array
    {
        if ($this->customIntegrations === null) {
            $this->customIntegrations = [];
            foreach (CustomIntegration::findAll() as $row) {
                $this->customIntegrations[$row->integration_key] = $row;
            }
        }

        return $this->customIntegrations;
    }

    /**
     * The raw map of integrations registered via {@see registerIntegration()}.
     *
     * Pure (no DB): for tests and for suggesting known integration names in the connection form.
     *
     * @return array<string, array<string, mixed>> label, shared, icon, url + plugin metadata
     */
    public function registeredIntegrations(): array
    {
        return $this->integrations();
    }

    /**
     * Resolve ONE integration by name: its metadata plus every server and
     * DatabaseConnection wired to it. Servers are distinct; a server-less
     * (shared) connection contributes no server but still appears under
     * `connections`.
     *
     * @return array{
     *     key: string, label: string, shared: bool, registered: bool, custom: bool,
     *     custom_id: ?int, url: ?string, icon: ?string,
     *     servers: array<int, Server>, connections: array<int, DatabaseConnection>
     * }
     */
    public function integration(string $key): array
    {
        $connections = DatabaseConnection::query()->load('server')->where('integration', $key)->fetchAll();

        return $this->describeIntegration($key, $connections);
    }

    /**
     * Every integration known to the system, keyed by name: the union of
     * registered integrations and the distinct DatabaseConnection.integration
     * values present in the database. One query, grouped in memory.
     *
     * This is the "by name, in the admin" index — it powers the integrations
     * overview without touching config() or raw SQL.
     *
     * @return array<string, array{
     *     key: string, label: string, shared: bool, registered: bool, custom: bool,
     *     custom_id: ?int, url: ?string, icon: ?string,
     *     servers: array<int, Server>, connections: array<int, DatabaseConnection>
     * }>
     */
    public function getIntegrations(): array
    {
        $all = DatabaseConnection::query()->load('server')->fetchAll();

        $byIntegration = [];
        foreach ($all as $connection) {
            $byIntegration[$connection->integration][] = $connection;
        }

        // Registered-but-not-yet-wired integrations still get an (empty) row.
        foreach (array_keys($this->integrations()) as $key) {
            $byIntegration[$key] ??= [];
        }

        // Admin-defined custom integrations appear even without any connection.
        foreach (array_keys($this->customIntegrations()) as $key) {
            $byIntegration[$key] ??= [];
        }

        $out = [];
        foreach ($byIntegration as $key => $connections) {
            $out[(string) $key] = $this->describeIntegration((string) $key, $connections);
        }

        ksort($out);

        return $out;
    }

    /**
     * @param array<int, DatabaseConnection> $connections
     * @return array{
     *     key: string, label: string, shared: bool, registered: bool, custom: bool,
     *     custom_id: ?int, url: ?string, icon: ?string,
     *     servers: array<int, Server>, connections: array<int, DatabaseConnection>
     * }
     */
    private function describeIntegration(string $key, array $connections): array
    {
        $servers = [];
        foreach ($connections as $connection) {
            if ($connection->server !== null) {
                $servers[$connection->server->id] = $connection->server;
            }
        }

        $meta = $this->integrations()[$key] ?? [];
        $custom = $this->customIntegrations()[$key] ?? null;

        return [
            'key' => $key,
            'label' => (string) ( $custom->label ?? $meta['label'] ?? $key ),
            'shared' => (bool) ( $meta['shared'] ?? false ),
            'registered' => isset($this->integrations()[$key]),
            'custom' => $custom !== null,
            'custom_id' => $custom?->id,
            'url' => $custom->url ?? $meta['url'] ?? null,
            'icon' => $custom->icon ?? $meta['icon'] ?? null,
            'servers' => array_values($servers),
            'connections' => $connections,
        ];
    }
}
