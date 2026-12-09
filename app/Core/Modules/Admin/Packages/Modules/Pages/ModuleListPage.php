<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Pages;

use Flute\Admin\Packages\Modules\Handlers\ActivateModuleAction;
use Flute\Admin\Packages\Modules\Handlers\BulkActivateModulesAction;
use Flute\Admin\Packages\Modules\Handlers\BulkDisableModulesAction;
use Flute\Admin\Packages\Modules\Handlers\BulkUninstallModulesAction;
use Flute\Admin\Packages\Modules\Handlers\DisableModuleAction;
use Flute\Admin\Packages\Modules\Handlers\InstallModuleAction;
use Flute\Admin\Packages\Modules\Handlers\OpenUploadModuleAction;
use Flute\Admin\Packages\Modules\Handlers\RefreshModulesAction;
use Flute\Admin\Packages\Modules\Handlers\ToggleModuleAction;
use Flute\Admin\Packages\Modules\Handlers\UninstallModuleAction;
use Flute\Admin\Packages\Modules\Handlers\UpdateModuleAction;
use Flute\Admin\Packages\Modules\Queries\ModuleListQuery;
use Flute\Admin\Packages\Modules\Support\ModuleResolver;
use Flute\Admin\Packages\Modules\Tables\ModuleColumns;
use Flute\Admin\Packages\Modules\Tables\ModuleFilters;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Shell\ShellNavigation;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Modules list: filesystem-backed rows in one reactive table with per-row and bulk deploy actions. Page permission is admin.boss.
 */
final class ModuleListPage extends Page
{
    private const ELEVATED = ['installModule', 'activateModule', 'toggleModule', 'updateModule', 'uninstallModule'];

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
        $state = TableState::fromQuery($ctx->all(), 'modules-table', ['name', 'version', 'status'], ['status']);

        $query = new ModuleListQuery();
        $rows = $query->rows($state);
        $updates = count($query->marketUpdates());

        $table = Table::make('modules-table')
            ->prop('compact', true)
            ->columns(ModuleColumns::columns())
            ->filters(ModuleFilters::filters())
            ->searchable(['key', 'name'])
            ->selectable()
            ->state($state)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->groupBy('area', self::areas($rows))
            ->emptyText(__('admin-modules.extensions.empty'))
            ->prop('emptyAction', [
                'label' => 'admin-modules.extensions.open_catalog',
                'icon' => 'sl.linear.widget',
                'href' => (string) url('/admin/marketplace'),
            ])
            ->rowActions([
                RowAction::make('installModule', __('admin-modules.actions.install'))
                    ->icon('sl.linear.download')
                    ->color('success')
                    // Asks only when other modules come along; an empty prompt posts at once.
                    ->confirmUsing(static fn(array $row): string => $row['dependencyPrompt'] ?? '')
                    ->prop('confirmTone', 'primary')
                    ->visibleWhen(
                        static fn(array $row): bool => (
                            ( $row['status'] ?? '' ) === ModuleManager::NOTINSTALLED
                            && empty($row['needsAdaptation'])
                        ),
                    ),
                RowAction::make('updateModule', __('admin-modules.actions.update'))
                    ->icon('sl.linear.rocket')
                    ->color('success')
                    ->visibleWhen(static fn(array $row): bool => !empty($row['updatable'])),
                RowAction::make('uninstallModule', __('admin-modules.actions.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-modules.confirmations.delete'))
                    ->visibleWhen(
                        static fn(array $row): bool => ( $row['status'] ?? '' ) !== ModuleManager::NOTINSTALLED,
                    ),
            ])
            ->bulkActions([
                BulkAction::make('bulkActivateModules', __('admin.bulk.enable_selected'))
                    ->icon('sl.linear.play')
                    ->color('success'),
                BulkAction::make('bulkDisableModules', __('admin.bulk.disable_selected'))
                    ->icon('sl.linear.pause')
                    ->color('warning'),
                BulkAction::make('bulkUninstallModules', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ]);

        return Schema::make([
            Component::make('page-header', 'modules-header')
                ->props([
                    'title' => 'admin-modules.extensions.title',
                    'description' => 'admin-modules.extensions.description',
                    'icon' => 'sl.linear.widget',
                    'docs' => 'modules/install',
                ])
                ->children([
                    Component::make('button', 'modules-refresh')->props([
                        'label' => 'admin-modules.actions.refresh_list',
                        'icon' => 'sl.linear.restart',
                        'variant' => 'secondary',
                        'action' => 'refreshModules',
                    ]),
                    Component::make('button', 'modules-upload')->props([
                        'label' => 'admin-modules.actions.upload',
                        'icon' => 'sl.linear.add-circle',
                        'variant' => 'secondary',
                        'action' => 'openUploadModule',
                    ]),
                ]),
            HubTabs::extensions(),
            ...self::noneInstalled($rows, $state),
            ...self::updatesBanner(
                $updates,
                array_values(array_filter($rows, static fn(array $row): bool => !empty($row['updatable']))),
            ),
            $table,
            Component::make('raw', 'modules-script')->props(['html' => view('admin-marketplace::script')->render()]),
        ]);
    }

    /**
     * Sidebar areas in sidebar order, then modules without a row and the ones not installed; only groups that hold a module.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{key: string, label: string}>
     */
    private static function areas(array $rows): array
    {
        $groups = [];
        foreach (ShellNavigation::definition() as $group) {
            if ($group['key'] !== 'home') {
                $groups[] = ['key' => $group['key'], 'label' => __($group['label'])];
            }
        }
        $groups[] = ['key' => ModuleListQuery::UNLISTED, 'label' => __('admin-modules.extensions.no_area')];
        $groups[] = ['key' => ModuleListQuery::AVAILABLE, 'label' => __('admin-modules.extensions.available')];

        $used = array_flip(array_map(static fn(array $row): string => (string) $row['area'], $rows));

        return array_values(array_filter($groups, static fn(array $group): bool => isset($used[$group['key']])));
    }

    /**
     * Modules lie on disk but none is installed: say so above the list instead of leaving it to the group names.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<Component>
     */
    private static function noneInstalled(array $rows, TableState $state): array
    {
        $installed = array_filter(
            app(ModuleManager::class)->getModules()->all(),
            static fn(ModuleInformation $module): bool => $module->status !== ModuleManager::NOTINSTALLED,
        );
        if ($installed !== [] || $rows === [] || $state->search() !== '' || array_filter($state->filters()) !== []) {
            return [];
        }

        return [
            Component::make('alert', 'modules-none-installed')
                ->props([
                    'variant' => 'info',
                    'title' => 'admin-modules.extensions.none_installed',
                    'text' => 'admin-modules.extensions.none_installed_text',
                ])
                ->children([
                    Component::make('button', 'modules-none-installed-catalog')->props([
                        'label' => 'admin-modules.extensions.open_catalog',
                        'icon' => 'sl.linear.widget',
                        'variant' => 'secondary',
                        'href' => (string) url('/admin/marketplace'),
                    ]),
                ]),
        ];
    }

    /**
     * Newer catalogue releases and uploaded versions not applied yet share one banner; an unapplied one leads.
     *
     * @param list<array<string, mixed>> $pending rows whose files are newer than the installed version
     * @return list<Component>
     */
    private static function updatesBanner(int $market, array $pending): array
    {
        if ($market === 0 && $pending === []) {
            return [];
        }

        $buttons = [];
        if ($pending !== []) {
            $buttons[] = Component::make('button', 'modules-pending-open')->props([
                'label' => 'admin-modules.pending.open',
                'variant' => 'secondary',
                'href' => (string) $pending[0]['url'],
            ]);
        }
        if ($market > 0) {
            $buttons[] = Component::make('button', 'modules-updates-show')->props([
                'label' => 'admin-modules.updates.show',
                'variant' => 'secondary',
                'href' => (string) url(
                    '/admin/modules?' . http_build_query(['modules-table_filters' => ['status' => 'updates']]),
                ),
            ]);
        }

        return [
            Component::make('alert', 'modules-updates')
                ->props([
                    'variant' => $pending !== [] ? 'warning' : 'info',
                    'title' => $pending !== []
                        ? __('admin-modules.pending.named', [
                            'names' => implode(', ', array_map(
                                static fn(array $row): string => (string) $row['name'],
                                $pending,
                            )),
                        ])
                        : __('admin-modules.updates.title', ['count' => $market]),
                    'text' => implode(' ', array_filter([
                        $pending !== [] ? __('admin-modules.pending.text') : null,
                        $market > 0 ? __('admin-modules.updates.text') : null,
                    ])),
                ])
                ->children($buttons),
        ];
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('openUploadModule')->authorize('admin.boss')->handler(OpenUploadModuleAction::class),
        );

        $registry->register(
            ActionDescriptor::make('refreshModules')->authorize('admin.boss')->handler(RefreshModulesAction::class),
        );

        self::registerRecordActions($registry);

        // Bulk actions authorize each id individually inside the handler.
        $registry->register(
            ActionDescriptor::make('bulkActivateModules')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(BulkActivateModulesAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkDisableModules')
                ->authorize('admin.boss')
                ->handler(BulkDisableModulesAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkUninstallModules')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(BulkUninstallModulesAction::class),
        );

        return $registry;
    }

    /** Single-module deploy actions, shared with the module page ({@see ModuleViewPage}). */
    public static function registerRecordActions(ActionRegistry $registry): void
    {
        self::registerDeploy($registry, 'installModule', 'modules.install', InstallModuleAction::class);
        self::registerDeploy($registry, 'activateModule', 'modules.activate', ActivateModuleAction::class);
        self::registerDeploy($registry, 'disableModule', 'modules.disable', DisableModuleAction::class);
        // The card switch uses one action for both directions, with the same gate as the activate and disable buttons it replaces.
        self::registerDeploy($registry, 'toggleModule', 'modules.activate', ToggleModuleAction::class);
        self::registerDeploy($registry, 'updateModule', 'modules.update', UpdateModuleAction::class);
        self::registerDeploy($registry, 'uninstallModule', 'modules.uninstall', UninstallModuleAction::class);
    }

    /**
     * Register a single-record deploy action with the shared per-record IDOR
     * gate (resolved from the trusted string key).
     *
     * @param class-string $handler
     */
    private static function registerDeploy(
        ActionRegistry $registry,
        string $name,
        string $ability,
        string $handler,
    ): void {
        $registry->register(
            ActionDescriptor::make($name)
                ->authorize('admin.boss')
                ->authorizeRecord(ModuleResolver::guard(), $ability, 'admin.boss')
                // Loading module code or dropping a module's tables is sudo-gated.
                ->requiresElevation(in_array($name, self::ELEVATED, true))
                ->handler($handler),
        );
    }
}
