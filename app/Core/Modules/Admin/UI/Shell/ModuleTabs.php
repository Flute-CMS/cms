<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

use Flute\Admin\Packages\MainSettings\Pages\ModuleSettingsPage;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingsRegistry;

/**
 * Every screen of a module carries the same tab strip: its sidebar destinations, then its settings last.
 * A screen that draws its own tab strip (or a component marked `ownTabs`) keeps it and gets the settings button in its header instead,
 * unless its strip already links the settings.
 */
final class ModuleTabs
{
    public static function decorate(Page $page, Schema $schema, PageContext $ctx): void
    {
        $owner = $page instanceof ModuleSettingsPage
            ? (string) $ctx->routeParam('key', '')
            : SettingsPlacement::ownerOf($page);
        // A core screen a module lists among its destinations carries that module's strip too.
        $owner = $owner !== ''
            ? $owner
            : ModuleNav::ownerOfPath((string) request()->getPathInfo(), request()->query->all());

        $tabs = $owner === '' ? [] : self::tabs($owner, $ctx);
        // A page that places these destinations itself says so with `ownTabs`: a module strip above them reads as a duplicate.
        // A wizard is a flow with its own Cancel; tabs above it would invite leaving mid-way.
        $ownStrip = array_filter(
            $schema->components(),
            static fn(Component $c): bool => (
                in_array($c->getType(), ['page-tabs', 'wizard'], true)
                || $c->getProp('ownTabs') === true
            ),
        );

        if (count($tabs) < 2 || $ownStrip !== []) {
            if (!self::linksSettings($ownStrip, $owner)) {
                SettingsPlacement::headerLink($page, $schema, $ctx);
            }

            return;
        }

        $schema->insertAfterFirst('page-header', Component::make('page-tabs', 'module-tabs')->props(['tabs' => $tabs]));
    }

    /**
     * Whether the page's own strip already has the settings tab, so a header button would repeat it.
     *
     * @param array<Component> $strips
     */
    private static function linksSettings(array $strips, string $owner): bool
    {
        if ($owner === '') {
            return false;
        }
        foreach ($strips as $strip) {
            foreach ((array) $strip->getProp('tabs') as $tab) {
                if (( $tab['href'] ?? null ) === SettingsPlacement::modulePath($owner)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<array{label: string, href: string, query?: array<mixed>, exact?: bool}>
     */
    public static function tabs(string $owner, PageContext $ctx): array
    {
        $tabs = [];
        foreach (ModuleNav::contributions()[$owner] ?? [] as $item) {
            if ($item->permission === '' || $ctx->can($item->permission)) {
                parse_str((string) parse_url($item->href, PHP_URL_QUERY), $query);
                $tabs[] =
                    ['label' => $item->label, 'href' => (string) parse_url($item->href, PHP_URL_PATH)]
                    + ( $query === [] ? [] : ['query' => $query] );
            }
        }

        $settings = SettingsPlacement::modulePath($owner);
        if (
            !in_array($settings, array_column($tabs, 'href'), true)
            && SettingsPlacement::moduleSections(app(SettingsRegistry::class), $owner, $ctx) !== []
        ) {
            $tabs[] = ['label' => 'admin.shell.nav.module_settings', 'href' => $settings];
        }

        // A tab whose address prefixes a sibling's is active only on its own address.
        foreach ($tabs as $i => $tab) {
            foreach ($tabs as $other) {
                if (str_starts_with($other['href'], rtrim($tab['href'], '/') . '/')) {
                    $tabs[$i]['exact'] = true;
                }
            }
        }

        return $tabs;
    }
}
