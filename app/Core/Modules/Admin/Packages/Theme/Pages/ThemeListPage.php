<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Pages;

use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Modules\Surfaces\ModuleUploadSurface;
use Flute\Admin\Packages\Theme\Handlers\ActivateThemeAction;
use Flute\Admin\Packages\Theme\Handlers\InstallMarketThemeAction;
use Flute\Admin\Packages\Theme\Handlers\InstallThemeAction;
use Flute\Admin\Packages\Theme\Handlers\RefreshThemesAction;
use Flute\Admin\Packages\Theme\Handlers\UninstallThemeAction;
use Flute\Admin\Packages\Theme\Queries\ThemeListQuery;
use Flute\Admin\Packages\Theme\Support\ThemeRecordResolver;
use Flute\Admin\Packages\Theme\Support\ThemeSkins;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Theme\ThemeManager;

/**
 * Themes page: the active theme, the other installed themes, and the catalogue.
 */
final class ThemeListPage extends Page
{
    /** Everything under the tabs: activation changes all three sections at once. */
    public const BODY = 'themes-body';

    public function title(): ?string
    {
        return 'admin-modules.extensions.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $local = ( new ThemeListQuery() )->all();
        $current = null;
        $library = [];
        foreach ($local as $theme) {
            if ($current === null && $theme['status'] === ThemeManager::ACTIVE) {
                $current = $theme + ['skins' => ThemeSkins::for((string) $theme['key'])];
            } else {
                $library[] = $theme;
            }
        }

        $hasKey = PlatformCatalogSource::connected();
        $market = $hasKey ? ( new MarketplaceCatalog() )->themes() : [];
        // Installed themes with a newer catalogue release: key => new version.
        $updates = array_column(
            array_filter($market, static fn(array $row): bool => !empty($row['needsUpdate'])),
            'version',
            'key',
        );
        $allInstalled = $market !== [];
        $market = array_values(array_filter($market, static fn(array $row): bool => !$row['isInstalled']));

        return Schema::make([
            Component::make('page-header', 'themes-header')
                ->props([
                    'title' => 'admin-modules.extensions.title',
                    'description' => 'admin-modules.extensions.description',
                    'icon' => 'sl.linear.widget',
                ])
                ->children([
                    Component::make('button', 'themes-refresh-btn')->props([
                        'label' => 'admin-theme.buttons.refresh',
                        'icon' => 'sl.linear.restart',
                        'variant' => 'secondary',
                        'action' => 'refreshThemes',
                    ]),
                    Component::make('button', 'themes-upload')->props([
                        'label' => 'admin-theme.buttons.upload_zip',
                        'icon' => 'sl.linear.upload',
                        'variant' => 'secondary',
                        'surface' => ModuleUploadSurface::ID,
                    ]),
                ]),
            HubTabs::extensions(),
            Component::make('raw', self::BODY)->props([
                'html' => view('admin-theme::index', [
                    'current' => $current,
                    'library' => $library,
                    'market' => $market,
                    'allInstalled' => $allInstalled && $market === [],
                    'updates' => $updates,
                    'hasKey' => $hasKey,
                    'keySurface' => FluteKeySurface::ID,
                ])->render(),
            ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('refreshThemes')->authorize('admin.boss')->handler(RefreshThemesAction::class),
        );

        self::registerRecordActions($registry);

        return $registry;
    }

    /** Single-theme actions, shared with the theme pages ({@see ThemeViewPage}, {@see ThemeMarketPage}). */
    public static function registerRecordActions(ActionRegistry $registry): void
    {
        $resolver = static fn(PageContext $c): ?object => ThemeRecordResolver::resolve((string) $c->input('id'));

        $registry->register(
            ActionDescriptor::make('installTheme')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'themes.install', 'admin.boss')
                ->handler(InstallThemeAction::class),
        );

        $registry->register(
            ActionDescriptor::make('activateTheme')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'themes.activate', 'admin.boss')
                ->handler(ActivateThemeAction::class),
        );

        $registry->register(
            ActionDescriptor::make('uninstallTheme')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'themes.uninstall', 'admin.boss')
                ->handler(UninstallThemeAction::class),
        );

        // Not record-gated: the theme is not on the site yet. The handler
        // re-resolves the slug against the catalogue and loads code → sudo.
        $registry->register(
            ActionDescriptor::make('installMarketTheme')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(InstallMarketThemeAction::class),
        );
    }
}
