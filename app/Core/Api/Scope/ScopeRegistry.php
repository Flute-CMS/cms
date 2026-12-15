<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Scope;

use Flute\Core\Ai\Capabilities\CapabilityRegistry;
use Flute\Core\Api\ApiRegistry;
use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Http\Controllers\ActionApiController;

/**
 * Derives the scope vocabulary from the resource registry: `<name>:read`, and `<name>:write` where writable.
 */
final class ScopeRegistry
{
    public const READ = 'read';

    public const WRITE = 'write';

    /** Writes the config keys the admin guards with a confirmed login; never part of a preset. */
    public const SENSITIVE_CONFIG = 'config.sensitive:write';

    private const SENSITIVE_RESOURCE = 'config.sensitive';

    private const SENSITIVE_ABILITY = 'admin.boss';

    public function __construct(
        private ApiRegistry $registry,
    ) {
    }

    /**
     * Full scope catalogue.
     *
     * @return list<array{scope: string, resource: string, access: string, title: string, ability: ?string}>
     */
    public function all(): array
    {
        $scopes = [];

        foreach ($this->registry->all() as $resource) {
            $scopes[] = $this->descriptor($resource, self::READ);

            if ($resource->supportsWrite()) {
                $scopes[] = $this->descriptor($resource, self::WRITE);
            }
        }

        $scopes[] = [
            'scope' => self::SENSITIVE_CONFIG,
            'resource' => self::SENSITIVE_RESOURCE,
            'access' => self::WRITE,
            'title' => 'Security settings',
            'ability' => self::SENSITIVE_ABILITY,
        ];

        return [...$scopes, ...self::actions()];
    }

    /**
     * Scopes the given actor (a logged-in user) may grant onto a key — you
     * cannot hand out access you do not hold yourself.
     *
     * @return list<array{scope: string, resource: string, access: string, title: string, ability: ?string}>
     */
    public function grantable(): array
    {
        return array_values(array_filter($this->all(), static function (array $descriptor): bool {
            $ability = $descriptor['ability'];

            return $ability === null || user()->can($ability);
        }));
    }

    /**
     * One row per resource the current actor may grant, with per-access grantability
     * and a coarse group ('config' | 'entity') — shape for the admin scope matrix.
     *
     * @return list<array{resource: string, title: string, group: string, can_read: bool, can_write: bool, explicit?: bool}>
     */
    public function grantableResources(): array
    {
        $rows = [];

        foreach ($this->registry->all() as $resource) {
            $readAbility = $resource->readAbility();
            $canRead = $readAbility === null || user()->can($readAbility);

            if (!$canRead) {
                continue;
            }

            $writeAbility = $resource->writeAbility();
            $canWrite = $resource->supportsWrite() && ( $writeAbility === null || user()->can($writeAbility) );

            $rows[] = [
                'resource' => $resource->name(),
                // label() lives on the base classes, not the interface, so a module implementing the interface itself keeps loading.
                'title' => method_exists($resource, 'label') ? $resource->label() : $resource->title(),
                'group' => str_starts_with($resource->name(), 'config.') ? 'config' : 'entity',
                'can_read' => true,
                'can_write' => $canWrite,
            ];
        }
        if (user()->can(self::SENSITIVE_ABILITY)) {
            $rows[] = [
                'resource' => self::SENSITIVE_RESOURCE,
                'title' => __('admin-apikey.scopes.sensitive_config'),
                'group' => 'config',
                'can_read' => false,
                'can_write' => true,
                'explicit' => true,
            ];
        }
        $actions = [];
        foreach (self::actions() as $scope) {
            if ($scope['ability'] !== null && !user()->can($scope['ability'])) {
                continue;
            }
            $row = $actions[$scope['resource']] ?? [
                'resource' => $scope['resource'],
                'title' => $scope['title'],
                'group' => 'actions',
                'can_read' => false,
                'can_write' => false,
            ];
            $row[$scope['access'] === self::WRITE ? 'can_write' : 'can_read'] = true;
            $actions[$scope['resource']] = $row;
        }
        foreach ($actions as $row) {
            // A key holding `write` also reads, so a capability with only writing methods is offered as such.
            $row['can_read'] = true;
            $rows[] = $row;
        }

        return $rows;
    }

    /** Does a key holding $granted scopes satisfy the required $resource:$access? */
    public function satisfies(array $granted, string $resource, string $access): bool
    {
        if (in_array($resource . ':' . self::WRITE, $granted, true)) {
            return true;
        }

        if ($access === self::READ) {
            return in_array($resource . ':' . self::READ, $granted, true);
        }

        return false;
    }

    public function has(string $scope): bool
    {
        return $this->get($scope) !== null;
    }

    /**
     * Descriptor of one scope, or null when no resource yields it.
     *
     * @return array{scope: string, resource: string, access: string, title: string, ability: ?string}|null
     */
    public function get(string $scope): ?array
    {
        foreach ($this->all() as $descriptor) {
            if ($descriptor['scope'] === $scope) {
                return $descriptor;
            }
        }

        return null;
    }

    /** @deprecated use has() instead */
    public function isValidScope(string $scope): bool
    {
        return $this->has($scope);
    }

    /**
     * Scopes of `POST /api/v1/actions/{capability}/{method}`: `actions.<capability>:read` for the methods that write
     * nothing, `:write` for the rest; granting one asks the permission its methods declare.
     *
     * @return list<array{scope: string, resource: string, access: string, title: string, ability: ?string}>
     */
    private static function actions(): array
    {
        $scopes = [];
        foreach (app(CapabilityRegistry::class)->all() as $id => $capability) {
            $abilities = [self::READ => null, self::WRITE => null];
            $present = [self::READ => false, self::WRITE => false];
            foreach ($capability->methods as $method) {
                $access = $method->mutates() ? self::WRITE : self::READ;
                $present[$access] = true;
                $abilities[$access] ??= ( (array) $method->meta->permission )[0] ?? null;
            }
            foreach ($abilities as $access => $ability) {
                if ($present[$access]) {
                    $scopes[] = [
                        'scope' => ActionApiController::PREFIX . $id . ':' . $access,
                        'resource' => ActionApiController::PREFIX . $id,
                        'access' => $access,
                        'title' => $capability->meta->summary,
                        'ability' => $ability,
                    ];
                }
            }
        }

        return $scopes;
    }

    /**
     * @return array{scope: string, resource: string, access: string, title: string, ability: ?string}
     */
    private function descriptor(ResourceInterface $resource, string $access): array
    {
        $ability = $access === self::WRITE ? $resource->writeAbility() : $resource->readAbility();

        return [
            'scope' => $resource->name() . ':' . $access,
            'resource' => $resource->name(),
            'access' => $access,
            'title' => $resource->title(),
            'ability' => $ability,
        ];
    }
}
