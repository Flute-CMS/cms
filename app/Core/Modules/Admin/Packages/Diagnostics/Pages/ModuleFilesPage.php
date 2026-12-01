<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Pages;

use Flute\Admin\Packages\Diagnostics\Handlers\FetchModuleFilesAction;
use Flute\Admin\Packages\Logs\Support\JournalHub;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\SystemHealth\Checks\GrantCheck;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Core\Update\Package\IonCubePaths;
use Flute\Core\Update\Package\PackageRuntime;

/** Files module packages leave on the platform that this site has not fetched yet. */
final class ModuleFilesPage extends Page
{
    public const TABLE = 'module-files-table';

    public function title(): ?string
    {
        return 'admin-diagnostics.module_files.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $missing = app(ModuleRemoteFiles::class)->missing();

        return Schema::make(array_values(array_filter([
            Component::make('page-header', 'module-files-header')->props([
                'title' => 'admin-diagnostics.module_files.title',
                'description' => 'admin-diagnostics.module_files.description',
            ]),
            JournalHub::errorTabs($ctx),
            $this->ionCubeStatus(),
            $this->grantStatus(),
            $missing === [] ? $this->allInPlace() : $this->missingAlert($missing),
            $missing === [] ? null : $this->table($missing),
        ])));
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('fetchModuleFiles')->authorize('admin.boss')->handler(FetchModuleFilesAction::class),
        );
    }

    private function ionCubeStatus(): Component
    {
        $loaded = PackageRuntime::loaderLoaded();
        $items = [[
            'label' => 'ionCube Loader',
            'value' => PackageRuntime::loaderVersion() ?? __(
                $loaded ? 'admin-about-system.labels.ioncube_loaded' : 'admin-about-system.labels.ioncube_not_loaded',
            ),
            'dot' => $loaded ? 'success' : 'muted',
        ]];
        $recommendation = IonCubePaths::currentRecommendation(path('app/Modules'));
        if ($recommendation !== null) {
            $items[] = [
                'label' => 'delivery.ioncube_paths.title',
                'value' => $recommendation,
                'copy' => true,
                'stack' => true,
            ];
        }

        return Component::make('fact-list', 'module-files-ioncube')->props(['items' => $items]);
    }

    private function grantStatus(): ?Component
    {
        $grant = app(GrantCheck::class)->check();
        $reason = $grant->details['reason'] ?? null;
        if ($reason === 'idle') {
            return null;
        }

        $text = $reason === 'missing'
            ? __('admin-diagnostics.license_grant.missing')
            : __('admin-diagnostics.license_grant.timing', [
                'age' => $grant->details['age'] ?? 0,
                'remaining' => $grant->details['remaining'] ?? 0,
            ]);

        if ($grant->status !== HealthResult::OK) {
            return Component::make('alert', 'module-files-license-grant')->props([
                'variant' => 'danger',
                'title' => $text,
                'text' => 'admin-diagnostics.license_grant.cron',
            ]);
        }

        return Component::make('fact-list', 'module-files-license-grant')->props([
            'items' => [['label' => 'admin-diagnostics.license_grant.title', 'value' => $text]],
        ]);
    }

    private function allInPlace(): Component
    {
        return Component::make('alert', 'module-files-ok')->props([
            'variant' => 'success',
            'title' => 'admin-diagnostics.module_files.ok',
        ]);
    }

    /** @param list<array{module: string, path: string, size: int}> $missing */
    private function missingAlert(array $missing): Component
    {
        return Component::make('alert', 'module-files-missing')
            ->props([
                'variant' => 'warning',
                'title' => __('admin-diagnostics.module_files.missing', [
                    ':count' => count($missing),
                    ':size' => self::size(array_sum(array_column($missing, 'size'))),
                ]),
                'text' => 'admin-diagnostics.module_files.missing_text',
            ])
            ->child(Component::make('button', 'module-files-fetch')->props([
                'label' => 'admin-diagnostics.module_files.fetch',
                'icon' => 'sl.linear.download-minimalistic',
                'variant' => 'secondary',
                'action' => 'fetchModuleFiles',
            ]));
    }

    /** @param list<array{module: string, path: string, size: int}> $missing */
    private function table(array $missing): Table
    {
        $rows = array_map(static fn(array $file): array => [
            'id' => $file['module'] . '/' . $file['path'],
            'module' => $file['module'],
            'path' => $file['path'],
            'size' => self::size($file['size']),
        ], $missing);

        return Table::make(self::TABLE)
            ->columns([
                Column::make('module', 'admin-diagnostics.module_files.table.module')->width('12rem'),
                Column::make('path', 'admin-diagnostics.module_files.table.file'),
                Column::make('size', 'admin-diagnostics.module_files.table.size')->align('right')->width('8rem'),
            ])
            ->rows($rows)
            ->total(count($rows))
            ->footer(false);
    }

    private static function size(int $bytes): string
    {
        return (
            $bytes >= 1_048_576
                ? __('admin-diagnostics.module_files.mb', [':n' => number_format($bytes / 1_048_576, 1, ',', ' ')])
                : __('admin-diagnostics.module_files.kb', [':n' => (string) max(1, (int) round($bytes / 1024))])
        );
    }
}
