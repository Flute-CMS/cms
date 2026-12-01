<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces;

use Flute\Core\Surfaces\Attributes\Surface;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;

/**
 * Central registry of host/plugin surfaces; consumers ask providers() and never talk to modules directly.
 * Class-string entries are resolved lazily on first read, so registering a surface costs nothing until a page renders it.
 */
final class SurfaceRegistry
{
    /** Drawn on every page of the admin or the site: a provider that cannot be built is left out, or nobody could reach the page that turns its module off. */
    private const PAGE_CHROME = [
        SurfaceKeys::ADMIN_NAV,
        SurfaceKeys::ADMIN_WIDGET,
        SurfaceKeys::ADMIN_SETTINGS,
        SurfaceKeys::ADMIN_JOURNAL,
        SurfaceKeys::HEADER_ITEM,
        SurfaceKeys::USER_MENU_ITEM,
        SurfaceKeys::SEARCH_PROVIDER,
    ];

    /** @var array<string, list<array{provider: object|class-string, order: ?int, permission: ?string}>> */
    private array $entries = [];

    /** @var array<string, array<class-string, true>> class-string providers already added, per key */
    private array $classes = [];

    /** @var array<string, list<array{provider: object|class-string, order: int, permission: ?string}>> described + order-sorted entries per key; a class-string becomes its instance on first use */
    private array $resolved = [];

    /** @var callable(class-string): object */
    private $resolver;

    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver ?? static fn(string $class): object => new $class();
    }

    /** @param object|class-string $provider */
    public function add(string $key, object|string $provider, ?int $order = null, ?string $permission = null): void
    {
        $this->assertKey($key);

        // Dedupe class-string providers per key: a re-initialized package or a scan plus a hand registration can add the same class twice.
        if (is_string($provider)) {
            if (isset($this->classes[$key][$provider])) {
                return;
            }

            $this->classes[$key][$provider] = true;
        }

        $this->entries[$key][] = [
            'provider' => $provider,
            'order' => $order,
            'permission' => $permission,
        ];
        unset($this->resolved[$key]);
    }

    /**
     * @param object|class-string $provider
     */
    public function register(string $key, object|string $provider, ?int $order = null, ?string $permission = null): void
    {
        $this->add($key, $provider, $order, $permission);
    }

    /**
     * Resolved provider instances for a key, sorted by `order`. Entries whose
     * `permission` the gate rejects are dropped — permission filtering lives
     * here, not in templates.
     *
     * @param null|callable(string): bool $can
     * @return list<object>
     */
    public function providers(string $key, ?callable $can = null): array
    {
        $this->assertKey($key);
        $this->resolve($key);

        $out = [];
        foreach ($this->resolved[$key] as $i => $entry) {
            if ($entry['permission'] !== null && $can !== null && !$can($entry['permission'])) {
                continue;
            }

            $provider = $entry['provider'];
            if (is_string($provider)) {
                try {
                    $provider = ( $this->resolver )($provider);
                } catch (Throwable $e) {
                    if (!in_array($key, self::PAGE_CHROME, true)) {
                        throw $e;
                    }

                    if (function_exists('logs')) {
                        logs('modules')->error("Surface {$key} left out, {$provider} cannot be built", [
                            'exception' => $e,
                        ]);
                    }

                    continue;
                }

                // A worker keeps this registry across requests; a kept instance would hold the first visitor's services.
                if (!( defined('FLUTE_WORKER') && FLUTE_WORKER )) {
                    $this->resolved[$key][$i]['provider'] = $provider;
                }
            }

            $out[] = $provider;
        }

        return $out;
    }

    /**
     * Typed projection of {@see providers()}: only instances of $contract
     * survive — a module registering the wrong class fails soft, not fatally.
     *
     * @template T of object
     * @param class-string<T> $contract
     * @param null|callable(string): bool $can
     * @return list<T>
     */
    public function providersAs(string $key, string $contract, ?callable $can = null): array
    {
        return array_values(array_filter(
            $this->providers($key, $can),
            static fn(object $provider): bool => $provider instanceof $contract,
        ));
    }

    /**
     * The #[Surface] of each provider a key's gate lets through, without building any: lets a page check a menu before opening it.
     *
     * @param null|callable(string): bool $can
     * @return list<?Surface>
     */
    public function declared(string $key, ?callable $can = null): array
    {
        $this->assertKey($key);
        $this->resolve($key);

        $out = [];
        foreach ($this->resolved[$key] as $entry) {
            if ($entry['permission'] !== null && $can !== null && !$can($entry['permission'])) {
                continue;
            }
            $out[] = $this->surfaceAttribute($entry['provider']);
        }

        return $out;
    }

    public function permissionOf(string $key, object $provider): ?string
    {
        foreach ($this->resolved[$key] ?? [] as $entry) {
            if ($entry['provider'] === $provider || $entry['provider'] === $provider::class) {
                return $entry['permission'];
            }
        }

        return null;
    }

    public function has(string $key): bool
    {
        $this->assertKey($key);

        return ( $this->entries[$key] ?? [] ) !== [];
    }

    /**
     * Resolves every registered class-string, so prefer providers($key) on hot paths.
     *
     * @param null|callable(string): bool $can
     * @return array<string, list<object>>
     */
    public function all(?callable $can = null): array
    {
        $out = [];
        foreach ($this->keys() as $key) {
            $out[$key] = $this->providers($key, $can);
        }

        return $out;
    }

    /** @return list<string> keys that have at least one provider */
    public function keys(): array
    {
        return array_keys(array_filter($this->entries, static fn(array $e): bool => $e !== []));
    }

    /**
     * Fills order and permission left out at registration, from the provider's #[Surface], on first read: add() runs for every surface on every request and must not load classes.
     *
     * @param list<array{provider: object|class-string, order: ?int, permission: ?string}> $entries
     * @return list<array{provider: object|class-string, order: int, permission: ?string}>
     */
    private function described(array $entries): array
    {
        $out = [];

        foreach ($entries as $entry) {
            if (is_string($entry['provider']) && !class_exists($entry['provider'])) {
                if (function_exists('logs')) {
                    logs()->warning('Surface provider class does not exist.', ['class' => $entry['provider']]);
                }

                continue;
            }

            if ($entry['order'] === null || $entry['permission'] === null) {
                $attribute = $this->surfaceAttribute($entry['provider']);
                $entry['order'] ??= $attribute?->order;
                $entry['permission'] ??= $attribute?->permission;
            }

            $entry['order'] ??= 0;
            $out[] = $entry;
        }

        return $out;
    }

    private function resolve(string $key): void
    {
        if (!isset($this->resolved[$key])) {
            $entries = $this->described($this->entries[$key] ?? []);
            usort($entries, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
            $this->resolved[$key] = $entries;
        }
    }

    /** @param object|class-string $provider */
    private function surfaceAttribute(object|string $provider): ?Surface
    {
        $reflection = new ReflectionClass($provider);
        $attributes = $reflection->getAttributes(Surface::class, \ReflectionAttribute::IS_INSTANCEOF);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }

    private function assertKey(string $key): void
    {
        static $known = null;
        $known ??= array_flip(SurfaceKeys::all());

        if (!isset($known[$key])) {
            throw new InvalidArgumentException(sprintf('Unknown surface key "%s".', $key));
        }
    }
}
