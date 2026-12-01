<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Flute\Core\Database\Entities\ModuleNavItem;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Router\SectionAddress;
use Flute\Core\Services\NavbarService;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Menu items a module declares in module.json: created on install, then the site owner's; removed with the module.
 */
final class ModuleMenu
{
    /** Install: the declared items appear, last in the menu and in their order, unless the module already has one. */
    public static function install(ModuleInformation $module): void
    {
        if ($module->menu === [] || self::owned($module->key)) {
            return;
        }

        foreach ($module->menu as $declared) {
            $url = SectionAddress::path($declared['url']);
            $item = NavbarItem::findOne(['url' => $url]);

            if ($item === null) {
                $item = new NavbarItem();
                $item->title = self::texts($module->key, $declared['title']);
                $item->url = $url;
                $item->icon = $declared['icon'];
                $item->visibleOnlyForLoggedIn = $declared['auth'];
            }

            self::own($module->key, $item);
        }
    }

    /** Update: an item a former installer of the module left without an owner becomes the module's. Nothing is created. */
    public static function adopt(ModuleInformation $module): void
    {
        if ($module->menu === [] || self::owned($module->key) !== []) {
            return;
        }

        foreach (self::unrecorded($module) as $item) {
            self::own($module->key, $item);
        }
    }

    /** Saves the item (a new one goes last) and records it as the module's. */
    public static function own(string $key, NavbarItem $item): void
    {
        if (!isset($item->id)) {
            $item->position = NavbarItem::nextPosition();
            $item->saveOrFail();
        }

        try {
            $record = new ModuleNavItem();
            $record->module = $key;
            $record->itemId = $item->id;
            $record->saveOrFail();
        } catch (Throwable $e) {
            self::unwritten($key, $e);
        }

        cache()->deleteByTag(NavbarService::CACHE_TAG);
    }

    /** Uninstall: the module's items go; the items nested under them move to the top level. */
    public static function remove(ModuleInformation $module): void
    {
        $ids = self::owned($module->key) ?? [];

        // Nothing recorded — the item was created by the module's own installer, or the table is not there yet.
        if ($ids === []) {
            $ids = array_map(static fn(NavbarItem $item): int => $item->id, self::unrecorded($module));
        }

        foreach ($ids as $id) {
            $item = NavbarItem::findByPK($id);
            if ($item === null) {
                continue;
            }
            foreach (NavbarItem::query()->where('parent_id', $id)->fetchAll() as $child) {
                $child->parent = null;
                $child->save();
            }
            $item->clearRoles();
            $item->save();
            $item->delete();
        }

        try {
            foreach (ModuleNavItem::findAll(['module' => $module->key]) as $record) {
                $record->delete();
            }
        } catch (Throwable $e) {
            self::unwritten($module->key, $e);
        }

        cache()->deleteByTag(NavbarService::CACHE_TAG);
    }

    /**
     * Hides items of a module that is not active and items whose `when` setting is off (never written counts as on); renames those with a `titleKey` setting.
     *
     * @param array<int, array<string, mixed>> $items the formatted tree
     * @param null|array<int, array{when?: ?string, titleKey?: ?string, off?: bool, ...}> $rules
     * @return array<int, array<string, mixed>>
     */
    public static function shape(array $items, ?array $rules = null): array
    {
        $rules ??= self::rules();
        if ($rules === []) {
            return $items;
        }

        $shown = [];
        foreach ($items as $item) {
            $rule = $rules[$item['id'] ?? 0] ?? null;
            if ($rule !== null) {
                if ($rule['off'] ?? false) {
                    continue;
                }
                if (( $rule['when'] ?? null ) !== null && !config($rule['when'], true)) {
                    continue;
                }
                $name = ( $rule['titleKey'] ?? null ) === null ? null : config($rule['titleKey']);
                if (is_string($name) && trim($name) !== '') {
                    $item['title'] = $name;
                }
            }
            $item['children'] = self::shape((array) ( $item['children'] ?? [] ), $rules);
            $shown[] = $item;
        }

        return $shown;
    }

    /** @return array<int, array{when?: ?string, titleKey?: ?string, off?: bool, ...}> by item id: off for modules that are not active, the declared item for active ones with a condition or a name */
    private static function rules(): array
    {
        $active = [];
        $declared = [];
        foreach (app(ModuleManager::class)->getActive() as $module) {
            $active[$module->key] = true;
            foreach ($module->menu as $menu) {
                if ($menu['when'] !== null || $menu['titleKey'] !== null) {
                    $declared[$module->key] = $module->menu;

                    break;
                }
            }
        }

        try {
            $owners = cache()->callback(
                'flute.navbar.module_items',
                static fn(): array => array_column(
                    db()->select('item_id', 'module')->from('module_nav_items')->orderBy('id')->fetchAll(),
                    'module',
                    'item_id',
                ),
                86400,
                [NavbarService::CACHE_TAG],
            );
        } catch (Throwable) {
            return [];
        }

        // ponytail: records are told apart by their order — the n-th record is the n-th declared item.
        // Holds while a module records its declared items first; give the record a column when that stops being true.
        $rules = [];
        $seen = [];
        foreach ($owners as $itemId => $key) {
            if (!isset($active[$key])) {
                $rules[(int) $itemId] = ['off' => true];

                continue;
            }
            $rule = $declared[$key][$seen[$key] ??= 0] ?? null;
            $seen[$key]++;
            if ($rule !== null) {
                $rules[(int) $itemId] = $rule;
            }
        }

        return $rules;
    }

    /** @return list<int>|null ids of the items recorded for the module; null while the table is not migrated */
    public static function owned(string $key): ?array
    {
        try {
            $ids = [];
            foreach (ModuleNavItem::findAll(['module' => $key]) as $record) {
                $ids[] = $record->itemId;
            }

            return $ids;
        } catch (Throwable $e) {
            self::unwritten($key, $e);

            return null;
        }
    }

    /**
     * A module text in every site language, as a JSON map; read from its lang files, since the translator may not serve the module yet.
     */
    public static function texts(string $module, string $key): string
    {
        [$domain, $path] = explode('.', $key, 2) + [1 => ''];
        $directory = path('app/Modules/' . $module . '/Resources/lang/');

        $texts = [];
        foreach ((array) config('lang.available', ['en']) as $locale) {
            $file = $directory . basename((string) $locale) . '/' . $domain . '.php';
            $file = is_file($file) ? $file : $directory . 'en/' . $domain . '.php';
            $text = is_file($file) ? Arr::get((array) require $file, $path) : null;
            $texts[(string) $locale] = is_string($text) ? $text : $key;
        }

        return (string) json_encode($texts, JSON_UNESCAPED_UNICODE);
    }

    /** @return list<NavbarItem> items at the declared addresses, whoever created them */
    private static function unrecorded(ModuleInformation $module): array
    {
        $items = [];
        foreach ($module->menu as $declared) {
            $item = NavbarItem::findOne(['url' => SectionAddress::path($declared['url'])]);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private static function unwritten(string $key, Throwable $e): void
    {
        logs('modules')->warning(
            "Menu item of module {$key} is not recorded (is `module_nav_items` migrated?): " . $e->getMessage(),
        );
    }
}
