<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Pages;

use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
use Flute\Admin\Packages\Marketplace\Handlers\ActivateModuleAction;
use Flute\Admin\Packages\Marketplace\Handlers\DeactivateModuleAction;
use Flute\Admin\Packages\Marketplace\Handlers\InstallModuleAction;
use Flute\Admin\Packages\Marketplace\Handlers\RefreshCatalogAction;
use Flute\Admin\Packages\Marketplace\Handlers\UninstallModuleAction;
use Flute\Admin\Packages\Marketplace\Queries\ModuleListQuery;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ModuleLifecycle;
use Flute\Admin\Packages\Marketplace\Support\StorefrontNav;
use Flute\Admin\Packages\Marketplace\Tables\ModuleColumns;
use Flute\Admin\Packages\Marketplace\Tables\ModuleFilters;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;

/** Row identity is the module slug (string), not an int PK — each mutation re-resolves the record by key and re-authorizes (IDOR gate) in its handler. */
final class MarketplaceListPage extends Page
{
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
        $connected = PlatformCatalogSource::connected();
        $header = Component::make('page-header', 'marketplace-header')
            ->props([
                'title' => 'admin-modules.extensions.title',
                'description' => 'admin-modules.extensions.description',
                'icon' => 'sl.linear.widget',
            ])
            ->children(
                $connected
                    ? [
                        Component::make('button', 'marketplace-refresh')->props([
                            'label' => 'admin-marketplace.labels.refresh',
                            'icon' => 'sl.linear.refresh',
                            'variant' => 'secondary',
                            'action' => 'refreshCatalog',
                        ]),
                    ] : [],
            );

        // Not an error: the catalogue needs the site's Flute key first.
        if (!$connected) {
            return Schema::make([
                $header,
                HubTabs::extensions(),
                Component::make('empty-state', 'marketplace-no-key')
                    ->props([
                        'icon' => 'sl.linear.key',
                        'title' => 'admin-marketplace.connect.title',
                        'description' => 'admin-marketplace.connect.text',
                    ])
                    ->children([
                        Component::make('button', 'marketplace-connect')->props([
                            'label' => 'admin-marketplace.connect.action',
                            'icon' => 'sl.linear.key',
                            'variant' => 'primary',
                            'surface' => FluteKeySurface::ID,
                        ]),
                        Component::make('button', 'marketplace-get-key')->props([
                            'label' => 'admin-marketplace.connect.get_key',
                            'icon' => 'sl.linear.square-arrow-right-up',
                            'variant' => 'ghost',
                            'href' => 'https://flute-cms.com',
                            'target' => '_blank',
                        ]),
                    ]),
            ]);
        }

        $state = TableState::fromQuery(
            $ctx->all(),
            'marketplace-table',
            ['name', 'downloads', 'version'],
            ['status', 'price', 'category', 'sort'],
            24,
        );

        $catalog = new MarketplaceCatalog();
        $rows = $catalog->all();

        // Empty catalogue = the platform did not answer (it always lists modules).
        if ($rows === []) {
            return Schema::make([
                $header,
                HubTabs::extensions(),
                self::offline('marketplace-offline', 'refreshCatalog'),
            ]);
        }
        $data = ( new ModuleListQuery($catalog) )->paginate($state);
        $updates = count(array_filter($rows, static fn(array $row): bool => !empty($row['needsUpdate'])));

        $data['rows'] = array_map(
            static fn(array $row): array => $row
            + [
                'url' => MarketplaceModulePage::url((string) $row['slug']),
                '_href' => MarketplaceModulePage::url((string) $row['slug']),
            ],
            $data['rows'],
        );

        $table = Table::make('marketplace-table')
            ->cardView('admin-marketplace::module-card')
            ->columns(ModuleColumns::columns())
            ->filters(ModuleFilters::filters())
            ->searchable(['name', 'slug', 'author', 'description'])
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyView('admin-marketplace::module-empty')
            ->emptyText(__('admin-marketplace.labels.no_modules_found'));

        $schema = [$header, HubTabs::extensions()];

        // Paid modules without ionCube say so on their own rows; one banner is
        // kept for the thing an operator acts on — updates.
        if ($updates > 0 && ( $state->filters()['status'] ?? '' ) !== 'updates') {
            $schema[] = Component::make('alert', 'marketplace-updates')
                ->props([
                    'variant' => 'info',
                    'title' => __('admin-marketplace.updates.banner_title', ['count' => $updates]),
                    'text' => 'admin-marketplace.updates.banner_text',
                ])
                ->children([
                    Component::make('button', 'marketplace-updates-open')->props([
                        'label' => 'admin-marketplace.updates.banner_action',
                        'icon' => 'sl.linear.refresh-circle',
                        'variant' => 'secondary',
                        // Same link the rail builds for its "Обновления" item.
                        'href' => StorefrontNav::href(
                            request()->query->all(),
                            'marketplace-table',
                            'status',
                            'updates',
                        ),
                    ]),
                ]);
        }

        // Rail links are built from the RAW query string, not $ctx->all() — the
        // latter also carries router attributes (_route, _middleware, request_id)
        // that must never be echoed back into a URL.
        $rail = view('admin-marketplace::sidebar', [
            'groups' => StorefrontNav::build($rows, request()->query->all(), 'marketplace-table'),
        ])->render();

        $schema[] = Component::make('grid', 'marketplace-shell')
            ->props(['columns' => 2, 'gap' => 'md'])
            ->children([
                Component::make('raw', 'marketplace-rail')->props(['html' => $rail]),
                $table,
            ]);

        return Schema::make($schema);
    }

    /** «Каталог недоступен» with the one thing that can help: ask again. */
    public static function offline(string $id, string $retryAction): Component
    {
        return Component::make('empty-state', $id)
            ->props([
                'icon' => 'sl.linear.cloud-cross',
                'title' => 'admin-marketplace.offline.title',
                'description' => 'admin-marketplace.offline.text',
            ])
            ->children([
                Component::make('button', $id . '-retry')->props([
                    'label' => 'admin-marketplace.offline.retry',
                    'icon' => 'sl.linear.refresh',
                    'variant' => 'primary',
                    'action' => $retryAction,
                ]),
                Component::make('button', $id . '-site')->props([
                    'label' => 'admin-marketplace.offline.open_site',
                    'icon' => 'sl.linear.square-arrow-right-up',
                    'variant' => 'ghost',
                    'href' => 'https://flute-cms.com/market',
                    'target' => '_blank',
                ]),
            ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('refreshCatalog')->authorize('admin.boss')->handler(RefreshCatalogAction::class),
        );

        self::registerRecordActions($registry);

        return $registry;
    }

    /** Lifecycle actions of one module, shared with {@see MarketplaceModulePage}. */
    public static function registerRecordActions(ActionRegistry $registry): void
    {
        $registry->register(
            ActionDescriptor::make('installModule')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord(self::recordResolver(), 'modules.install', 'admin.boss')
                ->handler(InstallModuleAction::class),
        );

        $registry->register(
            ActionDescriptor::make('activateModule')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord(self::recordResolver(), 'modules.activate', 'admin.boss')
                ->handler(ActivateModuleAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deactivateModule')
                ->authorize('admin.boss')
                ->authorizeRecord(self::recordResolver(), 'modules.deactivate', 'admin.boss')
                ->handler(DeactivateModuleAction::class),
        );

        $registry->register(
            ActionDescriptor::make('uninstallModule')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord(self::recordResolver(), 'modules.uninstall', 'admin.boss')
                ->handler(UninstallModuleAction::class),
        );
    }

    /** @return callable(PageContext): ?object */
    private static function recordResolver(): callable
    {
        return static function (PageContext $c): ?object {
            $identity = (string) ( $c->input('key') ?: $c->input('id') );
            if ($identity === '') {
                return null;
            }

            $key = ( new MarketplaceCatalog() )->keyForIdentity($identity);

            return ( new ModuleLifecycle() )->resolveRecord($key);
        };
    }
}
