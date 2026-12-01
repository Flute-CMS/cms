<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

/**
 * Declarative catalog of permissions.
 *
 * A permission with no `implies` resolves to itself only, so declarations without implies keep behaviour identical.
 *
 * @phpstan-type PermissionDecl array{name:string,desc:string,group:string,implies:list<string>,source:string,orphaned:bool}
 */
class PermissionRegistry
{
    /**
     * @var array<string, array{name:string,desc:string,group:string,implies:list<string>,source:string,orphaned:bool}>
     */
    protected array $permissions = [];

    /**
     * Memoized transitive implies closure per permission name (per registry
     * mutation; cleared on register).
     *
     * @var array<string, list<string>>
     */
    protected array $closureCache = [];

    /**
     * Registers (or replaces) a single permission declaration.
     *
     * Only `name` is required; `desc`/`group` are derived when absent so callers
     * can declare minimally. Re-registering the same name overwrites the prior
     * declaration (last writer wins) and clears the orphaned flag.
     *
     * @param array<string, mixed> $declaration
     */
    public function register(array $declaration): void
    {
        $name = isset($declaration['name']) ? trim((string) $declaration['name']) : '';

        if ($name === '') {
            return;
        }

        $desc = isset($declaration['desc']) && $declaration['desc'] !== ''
            ? (string) $declaration['desc']
            : 'permissions.' . $name;

        $group = isset($declaration['group']) && $declaration['group'] !== ''
            ? (string) $declaration['group']
            : $this->deriveGroup($name);

        $source = isset($declaration['source']) && $declaration['source'] !== ''
            ? (string) $declaration['source']
            : 'core';

        $implies = [];
        foreach ((array) ( $declaration['implies'] ?? [] ) as $child) {
            $child = trim((string) $child);
            if ($child === '' || $child === $name) {
                continue;
            }

            // A non-core source (a module) must not imply a core permission: an untrusted module.json could grant admin.boss.
            if ($source !== 'core' && $this->isCorePermissionTarget($child)) {
                continue;
            }

            $implies[$child] = $child;
        }

        $this->permissions[$name] = [
            'name' => $name,
            'desc' => $desc,
            'group' => $group,
            'implies' => array_values($implies),
            'source' => $source,
            'orphaned' => (bool) ( $declaration['orphaned'] ?? false ),
            'sensitive' => (bool) ( $declaration['sensitive'] ?? false ),
        ];

        $this->closureCache = [];
    }

    /**
     * Registers many declarations at once.
     *
     * @param iterable<array<string, mixed>> $declarations
     */
    public function registerMany(iterable $declarations): void
    {
        foreach ($declarations as $declaration) {
            if (is_array($declaration)) {
                $this->register($declaration);
            }
        }
    }

    /**
     * All declarations keyed by permission name.
     *
     * @return array<string, array{name:string,desc:string,group:string,implies:list<string>,source:string,orphaned:bool}>
     */
    public function all(): array
    {
        return $this->permissions;
    }

    /**
     * Declaration for a single permission, or null when not registered.
     *
     * @return array{name:string,desc:string,group:string,implies:list<string>,source:string,orphaned:bool}|null
     */
    public function get(string $name): ?array
    {
        return $this->permissions[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->permissions[$name]);
    }

    /**
     * Flat list of every registered permission name.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->permissions);
    }

    /**
     * Marks a permission as orphaned (declaring source vanished) without
     * removing it — never auto-delete.
     */
    public function markOrphaned(string $name): void
    {
        if (isset($this->permissions[$name])) {
            $this->permissions[$name]['orphaned'] = true;
        }
    }

    /**
     * Expands the given permission names with everything they transitively
     * imply, returning a flat de-duplicated set (the input names are always
     * included).
     *
     * Identity for names with no implies, so existing maps stay byte-identical. Cycle-safe.
     *
     * @param array<int, string> $names
     *
     * @return list<string>
     */
    public function resolveImplies(array $names): array
    {
        $result = [];

        foreach ($names as $name) {
            $name = (string) $name;
            if ($name === '') {
                continue;
            }

            $result[$name] = $name;

            foreach ($this->closureFor($name) as $implied) {
                $result[$implied] = $implied;
            }
        }

        return array_values($result);
    }

    /** Moves money or gives control over the site itself, on its own or through what it implies: left out of role templates. */
    public function isSensitive(string $name): bool
    {
        foreach ([$name, ...$this->closureFor($name)] as $one) {
            if ($this->permissions[$one]['sensitive'] ?? false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Permission names grouped by their `group`.
     *
     * @return array<string, list<string>>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->permissions as $name => $declaration) {
            $groups[$declaration['group']][] = $name;
        }

        return $groups;
    }

    /**
     * Transitive implies closure for one permission (excluding the permission
     * itself). Iterative DFS with a visited-set so declared cycles terminate.
     *
     * @return list<string>
     */
    protected function closureFor(string $name): array
    {
        if (isset($this->closureCache[$name])) {
            return $this->closureCache[$name];
        }

        $closure = [];
        $visited = [$name => true];
        $stack = $this->permissions[$name]['implies'] ?? [];

        while ($stack !== []) {
            $current = array_pop($stack);

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;
            $closure[$current] = $current;

            foreach ($this->permissions[$current]['implies'] ?? [] as $child) {
                if (!isset($visited[$child])) {
                    $stack[] = $child;
                }
            }
        }

        return $this->closureCache[$name] = array_values($closure);
    }

    /**
     * True when `$name` is a core permission, which a non-core source may not imply.
     * The superuser names always count, so the guard holds even before the core catalog is seeded.
     */
    protected function isCorePermissionTarget(string $name): bool
    {
        if ($name === 'admin.boss' || $name === 'admin') {
            return true;
        }

        return isset($this->permissions[$name]) && $this->permissions[$name]['source'] === 'core';
    }

    /**
     * Derives a group from the permission name (first dotted segment) so that
     * `admin.users.view` groups under `admin` and `builder.pages.edit` under
     * `builder`. Falls back to the whole name when undotted.
     */
    protected function deriveGroup(string $name): string
    {
        $dot = strpos($name, '.');

        return $dot === false ? $name : substr($name, 0, $dot);
    }
}
