<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure\Support;

use Flute\Admin\Packages\Structure\Pages\StructurePage;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;

/**
 * Zone tab form: one kit-field row per item (`i<key>_title`, `i<key>_url`, …), a hidden `tree` for order and
 * nesting, and a `<template>` row (key `__KEY__`) the client clones for new
 * items. Nothing is saved until the page save bar posts the form.
 *
 * Keys: an existing record is its id; a browser-added row is n<number>; flat field names keep DirtyGuard counts right.
 */
final class StructureEditor
{
    public const TEMPLATE_KEY = '__KEY__';

    public const NAV_LEVELS = 3;

    public const FOOT_LEVELS = 2;

    /** @var array<int, string>|null ids => name of roles the actor may grant */
    private ?array $grantable = null;

    public function form(string $zone): Form
    {
        $nav = $zone === StructurePage::ZONE_NAV;
        $items = $nav ? $this->navTree() : $this->footerTree();
        $socials = $nav ? [] : $this->socialRows();

        $known = $nav
            ? array_map(
                static fn(NavbarItem $i): int => $i->id,
                self::only(NavbarItem::query()->fetchAll(), NavbarItem::class),
            )
            : array_map(
                static fn(FooterItem $i): int => $i->id,
                self::only(FooterItem::query()->fetchAll(), FooterItem::class),
            );

        $zoneComponent = Component::make('structure-zone', 'structure-' . $zone . '-zone')
            ->props([
                'zone' => $zone,
                'maxLevels' => $nav ? self::NAV_LEVELS : self::FOOT_LEVELS,
                'links' => $this->linkSuggestions(),
            ])
            ->children($items)
            ->child($this->itemRow($zone, self::TEMPLATE_KEY, null, 1)->prop('template', true));

        $fields = [
            Hidden::make('zone')->value($zone),
            Hidden::make('tree')->value(json_encode($this->shape($items), JSON_UNESCAPED_SLASHES)),
            Hidden::make('known')->value(implode(',', $known)),
            $zoneComponent,
        ];

        if (!$nav) {
            $fields[] = Hidden::make('socials')->value(implode(',', array_map(
                static fn(Component $c): string => (string) $c->getProp('key'),
                $socials,
            )));
            $fields[] = Hidden::make('sknown')->value(implode(',', array_map(
                static fn(Component $c): string => (string) $c->getProp('key'),
                $socials,
            )));
            $fields[] = Component::make('structure-socials', 'structure-socials')
                ->children($socials)
                ->child($this->socialRow(self::TEMPLATE_KEY, null)->prop('template', true));
        }

        return Form::make(self::formId($zone))
            ->action((string) url(StructurePage::URL . '?_action=saveStructure'))
            ->fields($fields);
    }

    public static function formId(string $zone): string
    {
        return 'structure-' . $zone . '-form';
    }

    /** @return list<Component> */
    private function navTree(): array
    {
        $all = self::only(
            NavbarItem::query()->load('roles')->orderBy('position', 'ASC')->fetchAll(),
            NavbarItem::class,
        );

        return $this->branch($this->byParent($all), 0, StructurePage::ZONE_NAV, 1);
    }

    /** @return list<Component> */
    private function footerTree(): array
    {
        $all = self::only(FooterItem::query()->orderBy('position', 'ASC')->fetchAll(), FooterItem::class);

        return $this->branch($this->byParent($all), 0, StructurePage::ZONE_FOOT, 1);
    }

    /**
     * @param iterable<NavbarItem|FooterItem> $all
     * @return array<int, list<NavbarItem|FooterItem>>
     */
    private function byParent(iterable $all): array
    {
        $byParent = [];

        foreach ($all as $item) {
            $byParent[$item->parent->id ?? 0][] = $item;
        }

        return $byParent;
    }

    /**
     * @param array<int, list<NavbarItem|FooterItem>> $byParent
     * @return list<Component>
     */
    private function branch(array $byParent, int $parentId, string $zone, int $level): array
    {
        $rows = [];

        foreach ($byParent[$parentId] ?? [] as $item) {
            $row = $this->itemRow($zone, (string) $item->id, $item, $level);
            $row->children($this->branch($byParent, $item->id, $zone, $level + 1));
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * One tree row: icon, title and link in slot row; the rest in the inline settings panel (slot panel).
     */
    private function itemRow(string $zone, string $key, NavbarItem|FooterItem|null $item, int $level): Component
    {
        $p = 'i' . $key . '_';
        $L = 'admin-structure.item.';

        $row = [
            Icon::make($p . 'icon')
                ->package('sl.linear')
                ->value($item->icon ?? '')
                ->prop('slot', 'icon'),
            Input::make($p . 'title', __($L . 'title'))
                ->translatable()
                ->placeholder(__(
                    $L
                    . (
                        $zone === StructurePage::ZONE_FOOT && $level === 1 ? 'column_placeholder' : 'title_placeholder'
                    ),
                ))
                ->value($item->title ?? '')
                ->prop('slot', 'row'),
            Input::make($p . 'url', __($L . 'url'))
                ->placeholder(__($L . 'url_placeholder'))
                ->value($item->url ?? '')
                ->prop('list', 'structure-links')
                ->prop('slot', 'row'),
        ];

        $panel = [];

        if ($item instanceof NavbarItem || $item === null && $zone === StructurePage::ZONE_NAV) {
            $panel[] = Textarea::make($p . 'description', __($L . 'description'))
                ->translatable()
                ->rows(2)
                ->placeholder(__($L . 'description_placeholder'))
                ->value($item->description ?? '');
            $panel[] = ButtonGroup::make($p . 'audience', __($L . 'audience'))
                ->options([
                    'all' => $L . 'audience_all',
                    'guests' => $L . 'audience_guests',
                    'logged_in' => $L . 'audience_logged_in',
                ])
                ->value($this->audience($item));
            $panel[] = ButtonGroup::make($p . 'visibility', __($L . 'device'))
                ->options([
                    'all' => $L . 'device_all',
                    'desktop' => $L . 'device_desktop',
                    'mobile' => $L . 'device_mobile',
                ])
                ->value($item->visibility ?? 'all');
            $panel[] = Picker::make($p . 'roles', __($L . 'roles'))
                ->source('roles')
                ->only(array_keys($this->grantableRoles()))
                ->help(__($L . 'roles_help'))
                ->value(array_map(static fn(Role $r): string => (string) $r->id, $item->roles ?? []));
        }

        $panel[] = SwitchField::make($p . 'new_tab', __($L . 'new_tab'))->value($item->new_tab ?? false);

        foreach ($panel as $field) {
            $field->prop('slot', 'panel');
        }

        return Component::make('structure-item')
            ->props([
                'key' => $key,
                'level' => $level,
                'zone' => $zone,
                'max' => $zone === StructurePage::ZONE_NAV ? self::NAV_LEVELS : self::FOOT_LEVELS,
            ])
            ->children([...$row, ...$panel]);
    }

    /** @return list<Component> */
    private function socialRows(): array
    {
        $rows = [];

        foreach (self::only(
            FooterSocial::query()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->fetchAll(),
            FooterSocial::class,
        ) as $social) {
            $rows[] = $this->socialRow((string) $social->id, $social);
        }

        return $rows;
    }

    private function socialRow(string $key, ?FooterSocial $social): Component
    {
        $p = 's' . $key . '_';
        $L = 'admin-structure.social.';

        return Component::make('structure-item')
            ->props(['key' => $key, 'level' => 1, 'zone' => 'social', 'max' => 1])
            ->children([
                Icon::make($p . 'icon')
                    ->package('si')
                    ->value($social->icon ?? '')
                    ->prop('slot', 'icon'),
                Input::make($p . 'name', __($L . 'name'))
                    ->translatable()
                    ->placeholder(__($L . 'name_placeholder'))
                    ->value($social->name ?? '')
                    ->prop('slot', 'row'),
                Input::make($p . 'url', __($L . 'url'))
                    ->placeholder(__($L . 'url_placeholder'))
                    ->value($social->url ?? '')
                    ->prop('slot', 'row'),
            ]);
    }

    /**
     * The `tree` value exactly as structure.js serializes it, so a fresh page
     * is not "changed".
     *
     * @param list<Component> $rows
     * @return list<array{id: string, children: array}>
     */
    private function shape(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $kids = array_values(array_filter(
                $row->getChildren(),
                static fn(Component $c): bool => $c->getType() === 'structure-item',
            ));
            $out[] = ['id' => (string) $row->getProp('key'), 'children' => $this->shape($kids)];
        }

        return $out;
    }

    private function audience(?NavbarItem $item): string
    {
        return match (true) {
            $item?->visibleOnlyForGuests === true => 'guests',
            $item?->visibleOnlyForLoggedIn === true => 'logged_in',
            default => 'all',
        };
    }

    /**
     * Roles the actor may put on an item (priority ceiling / admin.boss) — the
     * save handler applies the same filter.
     *
     * @return array<int, string>
     */
    private function grantableRoles(): array
    {
        if ($this->grantable !== null) {
            return $this->grantable;
        }

        $isBoss = user()->can('admin.boss');
        $ceiling = user()->getHighestPriority();
        $this->grantable = [];

        foreach (Role::findAll() as $role) {
            if ($isBoss || $role->priority <= $ceiling) {
                $this->grantable[(string) $role->id] = $role->name;
            }
        }

        return $this->grantable;
    }

    /** Routes a visitor never opens as a page: service endpoints, fragments, callbacks, files. */
    private const NOT_A_PAGE = '#^/(admin|api|_|live|assets|install|sitemap|robots|manifest|sw\\b|favicon|health|metrics|oauth|\\.well-known|social/|reauth|sidebar/|wire|offline|telegram|discord|[il]k/(fail|success)|staff/(peek|pulse)|profile/(editor|cosmetics)|recover-owner)|\\.[a-z0-9]{2,5}$#';

    /**
     * Link suggestions for URL fields: site pages, then plain GET routes (no parameters, no admin/API).
     *
     * @return array<string, string> path => label
     */
    public function linkSuggestions(): array
    {
        $links = [];
        $drafts = [];

        foreach (self::only(SectionPage::query()->fetchAll(), SectionPage::class) as $page) {
            // An unpublished page has no slug column yet: its address lives in the draft.
            $draftSlug = $page->draft['meta']['slug'] ?? null;
            $slug = $page->slug ?? ( is_string($draftSlug) && $draftSlug !== '' ? $draftSlug : null );
            if ($slug === null) {
                continue;
            }
            $path = $slug === ReservedSlugRegistry::HOME ? '/' : '/' . $slug;
            if ($page->slug === null) {
                $drafts[$path] = $page->displayName() . ' · ' . __('admin-pages.status.draft');
            } else {
                $links[$path] = $page->displayName();
            }
        }
        $links += $drafts;
        ksort($links);

        foreach (self::only(Page::query()->orderBy('route', 'ASC')->fetchAll(), Page::class) as $page) {
            $links[$page->route] ??= transValue($page->title);
        }

        foreach ($this->routePaths() as $path) {
            $links[$path] ??= '';
        }

        return array_slice($links, 0, 150, true);
    }

    /**
     * Plain GET paths the router serves (no parameters, no admin / API).
     *
     * @return list<string>
     */
    private function routePaths(): array
    {
        $paths = [];

        // @mago-expect analysis:invalid-method-access,unknown-iterator-type,mixed-assignment — Symfony RouteCollection is outside Mago's view
        foreach (router()->getRoutes()->all() as $route) {
            $path = (string) $route->getPath(); // @mago-expect analysis:mixed-method-access
            $methods = $route->getMethods(); // @mago-expect analysis:mixed-method-access,mixed-assignment

            if (
                !str_contains($path, '{')
                && ( !is_array($methods) || $methods === [] || in_array('GET', $methods, true) )
                && preg_match(self::NOT_A_PAGE, $path) !== 1
            ) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * Cycle's fetchAll() is untyped for the analyzer: keep the rows of one class.
     *
     * @template T of object
     *
     * @param iterable<mixed> $rows
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function only(iterable $rows, string $class): array
    {
        $out = [];

        foreach ($rows as $row) { // @mago-expect analysis:mixed-assignment — Cycle fetchAll returns mixed
            if ($row instanceof $class) {
                $out[] = $row;
            }
        }

        return $out;
    }
}
