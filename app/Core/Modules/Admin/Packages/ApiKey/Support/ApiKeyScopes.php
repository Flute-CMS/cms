<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Support;

use Flute\Core\Api\Http\Controllers\ActionApiController;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Granular REST scope helpers (`<resource>:read|write`): a key may read a resource and separately write it.
 */
final class ApiKeyScopes
{
    /**
     * Grantable resources grouped for the scope matrix; each row says whether a write toggle is offered.
     *
     * @return list<array{key: string, title: string, items: list<array{resource: string, title: string, can_read: bool, can_write: bool}>, collapsed?: bool}>
     */
    public static function groups(): array
    {
        $buckets = array_fill_keys(array_keys(self::GROUPS), []);

        foreach (app(ScopeRegistry::class)->grantableResources() as $row) {
            $buckets[self::groupOf($row['resource'])][] = [
                'resource' => $row['resource'],
                'title' => self::title($row['resource'], $row['title']),
                'can_read' => $row['can_read'],
                'can_write' => $row['can_write'],
            ];
        }

        $groups = [];

        foreach (self::GROUPS as $key => $collapsed) {
            if ($buckets[$key] === []) {
                continue;
            }

            $groups[] = [
                'key' => $key,
                'title' => __('admin-apikey.scopes.group_' . $key),
                'items' => $buckets[$key],
                'collapsed' => $collapsed,
            ];
        }

        return $groups;
    }

    /** Admin-language name of a resource; the API's own English title stays for OpenAPI and module resources. */
    public static function title(string $resource, string $fallback): string
    {
        return __('admin-apikey.scopes.resource.' . strtr($resource, '.', '_'), $fallback);
    }

    public static function groupOf(string $resource): string
    {
        if (str_starts_with($resource, 'config.')) {
            return 'config';
        }
        if (str_starts_with($resource, ActionApiController::PREFIX)) {
            return 'actions';
        }

        foreach (self::RESOURCE_GROUPS as $group => $resources) {
            if (in_array($resource, $resources, true)) {
                return $group;
            }
        }

        return 'site';
    }

    /**
     * Per-resource access level currently on the key: 'write' | 'read' | 'none'.
     *
     * @return array<string, string>
     */
    public static function stateFor(ApiKey $apiKey): array
    {
        $granted = $apiKey->scopeList();
        $state = [];

        foreach (app(ScopeRegistry::class)->grantableResources() as $row) {
            $resource = $row['resource'];

            if (in_array($resource . ':' . ScopeRegistry::WRITE, $granted, true)) {
                $state[$resource] = ScopeRegistry::WRITE;
            } elseif (in_array($resource . ':' . ScopeRegistry::READ, $granted, true)) {
                $state[$resource] = ScopeRegistry::READ;
            } else {
                $state[$resource] = 'none';
            }
        }

        return $state;
    }

    public const PRESETS = ['read', 'full', 'custom'];

    /** Matrix groups in display order: key => folded by default. */
    public const GROUPS = [
        'community' => false,
        'store' => false,
        'site' => true,
        'actions' => true,
        'config' => true,
    ];

    /** What integrations ask for first; any other resource lands in "site". */
    private const RESOURCE_GROUPS = [
        'community' => ['players', 'users', 'servers', 'roles'],
        'store' => ['payment-gateways', 'currencies', 'promocodes'],
    ];

    /** Which preset the key's current access equals; a new key starts read-only. */
    public static function presetFor(?ApiKey $apiKey): string
    {
        if ($apiKey === null) {
            return 'read';
        }

        $state = self::stateFor($apiKey);

        foreach (['read', 'full'] as $preset) {
            if ($state === self::presetState($preset)) {
                return $preset;
            }
        }

        return 'custom';
    }

    /**
     * @return array<string, string> resource => access for every grantable resource
     */
    public static function presetState(string $preset): array
    {
        $state = [];

        foreach (app(ScopeRegistry::class)->grantableResources() as $row) {
            $state[$row['resource']] = match (true) {
                $row['explicit'] ?? false => 'none',
                $preset === 'full' && $row['can_write'] => ScopeRegistry::WRITE,
                default => ScopeRegistry::READ,
            };
        }

        return $state;
    }

    /** The posted preset decides the access; only "custom" reads the per-resource choices. */
    public static function syncFromInput(ApiKey $apiKey, mixed $preset, mixed $state): void
    {
        self::syncFromState(
            $apiKey,
            in_array($preset, ['read', 'full'], true) ? self::presetState($preset) : (array) $state,
        );
    }

    /**
     * Persists the matrix choice per resource; only grantable choices survive, and 'write' stores only the write scope.
     *
     * @param array<string, mixed> $state
     */
    public static function syncFromState(ApiKey $apiKey, array $state): void
    {
        $grantable = [];
        foreach (app(ScopeRegistry::class)->grantableResources() as $row) {
            $grantable[$row['resource']] = $row;
        }

        $scopes = [];

        foreach ($state as $resource => $choice) {
            $resource = (string) $resource;
            $choice = is_scalar($choice) ? (string) $choice : 'none';

            if (!isset($grantable[$resource])) {
                continue;
            }

            if ($choice === ScopeRegistry::WRITE && $grantable[$resource]['can_write']) {
                $scopes[] = $resource . ':' . ScopeRegistry::WRITE;
            } elseif ($choice === ScopeRegistry::READ && $grantable[$resource]['can_read']) {
                $scopes[] = $resource . ':' . ScopeRegistry::READ;
            }
        }

        $apiKey->scopes = array_values(array_unique($scopes));
    }
}
