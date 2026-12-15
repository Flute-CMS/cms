<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Pages;

use Flute\Admin\Packages\Update\Handlers\ApplyUpdateAction;
use Flute\Admin\Packages\Update\Handlers\BulkApplyUpdatesAction;
use Flute\Admin\Packages\Update\Handlers\CancelCoreUpdateAction;
use Flute\Admin\Packages\Update\Handlers\CheckCoreUpdateAction;
use Flute\Admin\Packages\Update\Handlers\CheckUpdatesAction;
use Flute\Admin\Packages\Update\Handlers\DismissUpdateResultAction;
use Flute\Admin\Packages\Update\Handlers\FetchCoreUpdateAction;
use Flute\Admin\Packages\Update\Handlers\RestoreVersionAction;
use Flute\Admin\Packages\Update\Handlers\StartCoreUpdateAction;
use Flute\Admin\Packages\Update\Handlers\StepCoreUpdateAction;
use Flute\Admin\Packages\Update\Handlers\SwitchChannelAction;
use Flute\Admin\Packages\Update\Support\UpdateOverview;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;

/**
 * Update center (`/admin/update`). The body is one reloadable fragment; while an update runs, only the hero block polls.
 */
final class UpdateCenterPage extends Page
{
    public const PANEL = 'update-panel';

    public const HERO = 'update-hero';

    public function title(): ?string
    {
        return 'admin-update.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $data = ( new UpdateOverview() )->build($ctx);
        $view = static fn(string $name, string $id): Component => Component::make('raw', $id)->props([
            'html' => view('admin-update::' . $name, $data)->render(),
        ]);

        return Schema::make([
            Component::make('page-header', 'update-header')->props([
                'title' => 'admin-update.title',
                'description' => 'admin-update.description',
                'icon' => 'sl.linear.refresh',
                'docs' => 'maintenance/updates',
            ]),
            Component::make('stack', self::PANEL)
                ->props(['gap' => 'lg'])
                ->children([
                    $view('hero', self::HERO),
                    Component::make('split', 'update-body')
                        ->props(['side' => 'md'])
                        ->children([
                            Component::make('stack', 'update-main')
                                ->props(['gap' => 'lg'])
                                ->children([
                                    $view('whats-new', 'update-whats-new'),
                                    $view('components', 'update-components'),
                                    $view('history', 'update-history'),
                                ]),
                            $view('facts', 'update-facts'),
                        ]),
                ]),
            Component::make('raw', 'update-script')->props(['html' => view('admin-update::script')->render()]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('applyUpdate')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(ApplyUpdateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('startCoreUpdate')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(StartCoreUpdateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('stepCoreUpdate')->authorize('admin.boss')->handler(StepCoreUpdateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('checkCoreUpdate')->authorize('admin.boss')->handler(CheckCoreUpdateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('fetchCoreUpdate')->authorize('admin.boss')->handler(FetchCoreUpdateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('cancelCoreUpdate')->authorize('admin.boss')->handler(CancelCoreUpdateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('restoreCoreVersion')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(RestoreVersionAction::class),
        );

        $registry->register(
            ActionDescriptor::make('bulkApplyUpdates')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(BulkApplyUpdatesAction::class),
        );

        $registry->register(
            ActionDescriptor::make('switchChannel')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(SwitchChannelAction::class),
        );

        $registry->register(
            ActionDescriptor::make('checkUpdates')->authorize('admin.boss')->handler(CheckUpdatesAction::class),
        );

        $registry->register(
            ActionDescriptor::make('dismissUpdateResult')
                ->authorize('admin.boss')
                ->handler(DismissUpdateResultAction::class),
        );

        return $registry;
    }
}
