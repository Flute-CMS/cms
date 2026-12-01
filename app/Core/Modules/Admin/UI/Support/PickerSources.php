<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\Packages\Structure\Support\StructureEditor;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Throwable;

/**
 * Data sources for the Picker field: a list source returns every option at once; any other is searched remotely as a SelectRegistry alias.
 * Built in: `roles`, `permissions`, `site-pages`. Option shape: `['value', 'label', 'desc' => ?string, 'group' => ?string, 'color' => ?string]`.
 */
final class PickerSources
{
    /** @var array<string, callable(): list<array<string, mixed>>> */
    private static array $sources = [];

    /** @param callable(): list<array<string, mixed>> $resolver */
    public static function register(string $source, callable $resolver): void
    {
        self::$sources[$source] = $resolver;
    }

    public static function isList(string $source): bool
    {
        return isset(self::$sources[$source]) || in_array($source, ['roles', 'permissions', 'site-pages'], true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function options(string $source): array
    {
        if (isset(self::$sources[$source])) {
            return array_values(self::$sources[$source]());
        }

        return match ($source) {
            'roles' => self::roles(),
            'permissions' => self::permissions(),
            'site-pages' => self::sitePages(),
            default => [],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function sitePages(): array
    {
        $out = [];
        try {
            foreach (( new StructureEditor() )->linkSuggestions() as $path => $title) {
                $out[] = $title === ''
                    ? ['value' => (string) $path, 'label' => (string) $path]
                    : ['value' => (string) $path, 'label' => (string) $title, 'desc' => (string) $path];
            }
        } catch (Throwable $e) {
            logs()->warning('admin.picker.site_pages_failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * @param array<int|string, mixed> $options
     *
     * @return list<array<string, mixed>>
     */
    public static function fromMap(array $options): array
    {
        $out = [];
        foreach ($options as $value => $option) {
            if ((string) $value === '') {
                continue;
            }
            $option = is_array($option) ? $option : ['label' => (string) $option];
            $out[] = ['value' => (string) $value, 'label' => (string) ( $option['label'] ?? $value )] + $option;
        }

        return $out;
    }

    /**
     * Labels for already-selected values of a remote source, so a saved value
     * shows its name before the first search.
     *
     * @return list<array<string, mixed>>
     */
    public static function remoteSelected(string $source, array $values): array
    {
        $out = [];
        foreach (RemoteSelect::preload($source, $values) as $value => $meta) {
            $out[] = [
                'value' => (string) $value,
                'label' => (string) ( $meta['text'] ?? $value ),
                'desc' => isset($meta['email']) && is_string($meta['email']) ? $meta['email'] : null,
            ];
        }

        return $out;
    }

    /** A DB colour reaches a style attribute only as a plain hex value. */
    public static function color(?string $color): ?string
    {
        return $color !== null && preg_match('/^#[0-9a-f]{3,8}$/i', $color) === 1 ? $color : null;
    }

    /**
     * Memoised per request, reset by RequestScope in worker mode; a screen renders one picker per row.
     *
     * @var list<array<string, mixed>>|null
     */
    private static ?array $roles = null;

    /** @return list<array<string, mixed>> */
    private static function roles(): array
    {
        return self::$roles ??= self::loadRoles();
    }

    /** @return list<array<string, mixed>> */
    private static function loadRoles(): array
    {
        $out = [];
        try {
            foreach (Role::query()->load('permissions')->orderBy('priority', 'DESC')->fetchAll() as $role) {
                $out[] = [
                    'value' => (string) $role->id,
                    'label' => (string) $role->name,
                    'desc' => (string) trans_choice('admin-roles.editor.perm_count', count($role->permissions)),
                    'color' => self::color($role->color),
                ];
            }
        } catch (Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * Permissions the current admin holds (nobody hands out what they lack),
     * grouped by area, with human names. Values are permission NAMES.
     *
     * @return list<array<string, mixed>>
     */
    private static function permissions(): array
    {
        $registry = app(PermissionRegistry::class);
        $out = [];
        try {
            foreach (Permission::findAll() as $permission) {
                $name = (string) $permission->name;
                if ($name === '' || !user()->can($name)) {
                    continue;
                }
                $declared = $registry->get($name);
                $group = $declared['group'] ?? explode('.', $name)[0];
                $out[] = [
                    'value' => $name,
                    'label' => PermissionCatalogPresenter::label($name),
                    'desc' => PermissionCatalogPresenter::describe($name),
                    'group' => PermissionCatalogPresenter::groupLabel($group),
                ];
            }
        } catch (Throwable) {
            return [];
        }

        usort($out, static fn(array $a, array $b): int => [$a['group'], $a['label']] <=> [$b['group'], $b['label']]);

        return $out;
    }
}
