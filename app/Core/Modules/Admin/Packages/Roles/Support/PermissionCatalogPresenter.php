<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Cycle\Database\Injection\Fragment;
use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Core\Authorization\Perm;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\UserRole;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Grantable set is the DB Permission rows; `can*` flags reuse the escalation guard RoleWriter applies on save.
 *
 * A read/write domain is one row with View and Manage switches; `admin.boss` is lifted out into the owner row.
 */
final class PermissionCatalogPresenter
{
    public const BOSS = 'admin.boss';

    public const TABS = ['display', 'permissions', 'members'];

    private const OWN_GROUPS = ['admin', 'moderation', 'sections'];

    /** Members listed on the Members tab; the rest are one search away. */
    private const MEMBER_LIMIT = 100;

    /** Rows of a removed feature still sit in the table; nothing checks them, so they are not offered. */
    private const RETIRED_PREFIXES = ['builder.'];

    private PermissionRegistry $registry;

    public function __construct(?PermissionRegistry $registry = null)
    {
        $this->registry = $registry ?? app(PermissionRegistry::class);
    }

    public static function renderPane(?Role $role, string $tab = 'permissions'): string
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : 'permissions';
        $catalog = $role !== null ? ( new self() )->forRole($role) : ['boss' => null, 'groups' => []];
        $members = $role !== null ? self::members($role) : ['rows' => [], 'total' => 0, 'canAssign' => false];

        return (string) view('admin-roles::editor.role-pane', [
            'role' => $role,
            'tab' => $tab,
            'boss' => $catalog['boss'],
            'groups' => $catalog['groups'],
            'presets' => self::presetOptions(),
            'members' => $members,
            'flags' => $role !== null ? self::flags($role) : [],
            'canWrite' => (bool) user()->can('admin.roles'),
            'displayHtml' => $role !== null ? ( new RoleFormFactory() )->displayHtml($role) : '',
            'addMemberHtml' => $role !== null && $members['canAssign'] ? RoleMembersRenderer::addForm($role) : '',
        ])->toHtml();
    }

    /**
     * @param list<int> $roleIds
     *
     * @return array<int,int>
     */
    public static function memberCounts(array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }

        $query = UserRole::query()->buildQuery();
        $query->columns(['role_id', new Fragment('COUNT(*) as cnt')]);
        $query->where('role_id', 'in', $roleIds);
        $query->groupBy('role_id');

        $out = [];
        foreach ($query->fetchAll() as $row) {
            $out[(int) $row['role_id']] = (int) $row['cnt'];
        }

        return $out;
    }

    /**
     * Why a role must not be deleted: it is what new players get, or it is the
     * only role that still carries full access. Empty = deletable.
     *
     * @return array{default: bool, lastOwner: bool, owner: bool}
     */
    public static function flags(Role $role): array
    {
        $owner = false;
        foreach ($role->permissions as $permission) {
            $owner = $owner || ( $permission->name ?? '' ) === self::BOSS;
        }

        $lastOwner = false;
        if ($owner) {
            $owners = 0;
            foreach (Role::query()->load('permissions')->fetchAll() as $other) {
                foreach ($other->permissions as $permission) {
                    if (( $permission->name ?? '' ) === self::BOSS) {
                        $owners++;
                        break;
                    }
                }
            }
            $lastOwner = $owners <= 1;
        }

        return [
            'default' => (string) config('auth.default_role') === (string) $role->id,
            'lastOwner' => $lastOwner,
            'owner' => $owner,
        ];
    }

    /**
     * @return array{rows: list<array<string,mixed>>, total: int, canAssign: bool}
     */
    public static function members(Role $role): array
    {
        $total = UserRole::query()->where('role_id', $role->id)->count();
        $grants = UserRole::query()
            ->load('user')
            ->where('role_id', $role->id)
            ->orderBy('id', 'DESC')
            ->limit(self::MEMBER_LIMIT)
            ->fetchAll();

        $rows = [];
        foreach ($grants as $grant) {
            $user = $grant->user;
            $rows[] = [
                'id' => $user->id,
                'name' => (string) $user->name,
                'login' => (string) ( $user->login ?? '' ),
                'avatar' => (string) ( $user->avatar ?? '' ),
                'until' => $grant->expiresAt?->format('d.m.Y H:i'),
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'canAssign' => user()->can('admin.roles') && ( new UserRoleAssigner() )->canAssign($role),
        ];
    }

    /**
     * @return list<array{key:string,label:string}>
     */
    public static function presetOptions(): array
    {
        $out = [];
        foreach (RolePresets::keys() as $key) {
            $label = 'admin-roles.editor.presets.' . $key;
            $translated = __($label);
            $out[] = [
                'key' => $key,
                'label' => $translated === $label ? ucfirst($key) : $translated,
            ];
        }

        return $out;
    }

    /**
     * @return array{boss: array<string,mixed>|null, groups: list<array{key:string,label:string,entries:list<array<string,mixed>>}>}
     */
    public function forRole(Role $role): array
    {
        $granted = [];
        foreach ($role->permissions as $permission) {
            if (isset($permission->name)) {
                $granted[(string) $permission->name] = true;
            }
        }

        $names = [];
        $meta = [];
        foreach (Permission::findAll() as $permission) {
            $name = (string) $permission->name;
            if ($name === '' || self::isRetired($name)) {
                continue;
            }

            $declaration = $this->registry->get($name);
            $names[] = $name;
            $meta[$name] = [
                'label' => self::label($name),
                'desc' => self::describe($name),
                'can' => (bool) user()->can($name),
                'group' => $declaration['group'] ?? $this->deriveGroup($name),
                'implies' => $declaration['implies'] ?? [],
            ];
        }

        $nameSet = array_fill_keys($names, true);
        $presetMembers = RolePresets::memberSets($names);

        $boss = null;
        $byGroup = [];
        foreach ($names as $name) {
            if ($name === self::BOSS) {
                $boss = $this->switchEntry($name, $granted, $meta, $presetMembers, $nameSet);
                continue;
            }

            // A `.view` sibling of a write permission lives inside that row.
            if (self::isViewName($name) && isset($nameSet[Perm::write($name)])) {
                continue;
            }

            $view = Perm::view($name);
            $byGroup[$meta[$name]['group']][] = !self::isViewName($name) && isset($nameSet[$view])
                ? $this->tierEntry($name, $view, $granted, $meta, $presetMembers, $nameSet)
                : $this->switchEntry($name, $granted, $meta, $presetMembers, $nameSet);
        }

        $out = [];
        foreach ($byGroup as $group => $entries) {
            usort($entries, static fn(array $a, array $b): int => strcmp($a['label'], $b['label']));
            $out[] = ['key' => (string) $group, 'label' => self::groupLabel((string) $group), 'entries' => $entries];
        }
        // The panel's own groups lead, the rest follow by the name the owner reads.
        $order = static fn(array $g): array => [!in_array($g['key'], self::OWN_GROUPS, true), $g['label']];
        usort($out, static fn(array $a, array $b): int => $order($a) <=> $order($b));

        return ['boss' => $boss, 'groups' => $out];
    }

    public static function label(string $name): string
    {
        $key = 'admin-roles.perm.' . $name;
        $translated = __($key);
        if ($translated !== $key) {
            return $translated;
        }

        $desc = (string) ( app(PermissionRegistry::class)->get($name)['desc'] ?? '' );
        $described = $desc !== '' ? __($desc) : $desc;
        if ($described !== $desc) {
            $text = trim((string) preg_replace('/^[^:]{1,40}:\s*/u', '', $described));

            return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        }

        $dot = strpos($name, '.');
        $leaf = $dot === false ? $name : substr($name, $dot + 1);

        return ucfirst(trim((string) preg_replace('/[._\-]+/', ' ', $leaf)));
    }

    /** Human description via the root `permissions.<name>` key; empty when none ships. */
    public static function describe(string $name): string
    {
        $key = 'permissions.' . $name;
        $translated = __($key);

        return $translated === $key ? '' : $translated;
    }

    /** A group a module declared and the panel has no name for is called as the module is. */
    public static function groupLabel(string $group): string
    {
        $key = 'admin-roles.editor.groups.' . $group;
        $translated = __($key);
        if ($translated !== $key) {
            return $translated;
        }

        $modules = app(ModuleManager::class);
        foreach (app(PermissionRegistry::class)->all() as $declaration) {
            if ($declaration['group'] === $group && $modules->issetModule($declaration['source'])) {
                return $modules->getModule($declaration['source'])->title();
            }
        }

        return ucfirst($group);
    }

    public static function isRetired(string $name): bool
    {
        foreach (self::RETIRED_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function isViewName(string $name): bool
    {
        return str_ends_with($name, '.view');
    }

    /**
     * @param array<string,true>                  $granted
     * @param array<string,array<string,mixed>>   $meta
     * @param array<string,array<string,true>>    $presetMembers
     * @param array<string,true>                  $nameSet
     *
     * @return array<string,mixed>
     */
    private function tierEntry(
        string $write,
        string $view,
        array $granted,
        array $meta,
        array $presetMembers,
        array $nameSet,
    ): array {
        return [
            'type' => 'tier',
            'name' => $write,
            'view' => $view,
            'label' => $meta[$write]['label'],
            'desc' => $meta[$write]['desc'],
            'write' => isset($granted[$write]),
            'read' => isset($granted[$write]) || isset($granted[$view]),
            'canWrite' => $meta[$write]['can'],
            'canRead' => $meta[$view]['can'] ?? false,
            'sensitive' => RolePresets::isSensitive($write),
            'implies' => $this->impliedRows($write, $nameSet, [$view]),
            'presetWrite' => $this->presetsFor($write, $presetMembers),
            'presetRead' => $this->presetsFor($view, $presetMembers),
        ];
    }

    /**
     * @param array<string,true>                  $granted
     * @param array<string,array<string,mixed>>   $meta
     * @param array<string,array<string,true>>    $presetMembers
     * @param array<string,true>                  $nameSet
     *
     * @return array<string,mixed>
     */
    private function switchEntry(
        string $name,
        array $granted,
        array $meta,
        array $presetMembers,
        array $nameSet,
    ): array {
        return [
            'type' => 'switch',
            'name' => $name,
            'label' => $meta[$name]['label'],
            'desc' => $meta[$name]['desc'],
            'granted' => isset($granted[$name]),
            'canGrant' => $meta[$name]['can'],
            'sensitive' => RolePresets::isSensitive($name),
            'implies' => $this->impliedRows($name, $nameSet),
            'presets' => $this->presetsFor($name, $presetMembers),
        ];
    }

    /**
     * Declared `implies` targets present in the catalog; the editor locks them while the parent is on.
     *
     * @param array<string,true> $nameSet
     * @param list<string>       $skip
     *
     * @return list<string>
     */
    private function impliedRows(string $name, array $nameSet, array $skip = []): array
    {
        $declared = $this->registry->get($name)['implies'] ?? [];

        return array_values(array_filter(
            $declared,
            static fn(string $child): bool => isset($nameSet[$child]) && !in_array($child, $skip, true),
        ));
    }

    /**
     * @param array<string,array<string,true>> $presetMembers
     *
     * @return list<string>
     */
    private function presetsFor(string $name, array $presetMembers): array
    {
        return array_values(array_filter(
            RolePresets::keys(),
            static fn(string $preset): bool => isset($presetMembers[$preset][$name]),
        ));
    }

    private function deriveGroup(string $name): string
    {
        $dot = strpos($name, '.');

        return $dot === false ? $name : substr($name, 0, $dot);
    }
}
