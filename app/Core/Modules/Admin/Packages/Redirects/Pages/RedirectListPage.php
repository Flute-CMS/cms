<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Pages;

use Flute\Admin\Packages\Redirects\Handlers\BulkDeleteRedirectsAction;
use Flute\Admin\Packages\Redirects\Handlers\ClearRedirectsCacheAction;
use Flute\Admin\Packages\Redirects\Handlers\CreateRedirectAction;
use Flute\Admin\Packages\Redirects\Handlers\DeleteRedirectAction;
use Flute\Admin\Packages\Redirects\Handlers\OpenEditRedirectAction;
use Flute\Admin\Packages\Redirects\Queries\RedirectListQuery;
use Flute\Admin\Packages\Redirects\Surfaces\RedirectFormSurface;
use Flute\Admin\Packages\Redirects\Tables\RedirectColumns;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Redirect;

/**
 * The tabs are the only filter and their counters are the page stats, so no number repeats on screen.
 */
final class RedirectListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-redirects.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.redirects.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'redirects-table', ['id', 'fromUrl', 'toUrl'], ['state']);

        $query = new RedirectListQuery();
        $data = $query->paginate($state);
        $counts = $query->counts();

        $table = Table::make('redirects-table')
            ->columns(RedirectColumns::columns())
            ->searchable(['fromUrl', 'toUrl'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-redirects.empty.title'))
            ->prop('emptyIcon', 'sl.linear.arrow-right-down')
            ->prop('emptyHint', 'admin-redirects.empty.sub')
            ->emptyView('admin-redirects::empty')
            ->rowActions([
                RowAction::make('openEditRedirect', __('admin-redirects.buttons.edit'))
                    ->icon('sl.linear.pen-2')
                    ->color('primary'),
                RowAction::make('deleteRedirect', __('admin-redirects.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-redirects.confirms.delete'))
                    ->confirmUsing(static fn(array $row): string => __('admin-redirects.confirms.delete_one', [
                        ':from' => (string) $row['fromUrl'],
                        ':to' => (string) $row['toUrl'],
                    ])),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeleteRedirects', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ])
            ->rowSurface(RedirectFormSurface::ID)
            ->prop('rowSurfaceType', 'modal');

        $header = Component::make('page-header', 'redirects-header')
            ->props([
                'title' => 'admin-redirects.title',
                'description' => 'admin-redirects.description',
                'docs' => 'site/redirects',
            ])
            ->children([
                Component::make('button', 'redirects-add')->props([
                    'label' => 'admin-redirects.buttons.add',
                    'icon' => 'sl.linear.add-circle',
                    'variant' => 'primary',
                    'surface' => RedirectFormSurface::ID,
                ]),
            ]);

        $tabs = [
            ['value' => '', 'label' => 'def.all', 'count' => $counts['all']],
            [
                'value' => 'conditional',
                'label' => 'admin-redirects.tabs.conditional',
                'count' => $counts['conditional'],
            ],
            ['value' => 'always', 'label' => 'admin-redirects.tabs.always', 'count' => $counts['always']],
        ];

        // Attention tab only when something is wrong: an always-zero counter trains people to ignore it.
        if ($counts['issues'] > 0) {
            $tabs[] = [
                'value' => 'issues',
                'label' => 'admin-redirects.tabs.issues',
                'count' => $counts['issues'],
            ];
        }

        // No rules yet: the counters would all read 0 — the empty state says it better.
        return Schema::make([
            $header,
            Component::make('list-tabs', 'redirects-tabs')->props([
                'table' => 'redirects-table',
                'filter' => 'state',
                'tabs' => $counts['all'] > 0 ? $tabs : [],
            ]),
            $table,
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('clearRedirectsCache')
                ->authorize('admin.redirects')
                ->handler(ClearRedirectsCacheAction::class),
        );

        $registry->register(
            ActionDescriptor::make('createRedirect')
                ->authorize('admin.redirects')
                ->handler(CreateRedirectAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openEditRedirect')
                ->authorize('admin.redirects')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Redirect::findByPK($id)
                        : null,
                    'redirects.update',
                    'admin.redirects',
                )
                ->handler(OpenEditRedirectAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteRedirect')
                ->authorize('admin.redirects')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Redirect::findByPK($id)
                        : null,
                    'redirects.delete',
                    'admin.redirects',
                )
                ->handler(DeleteRedirectAction::class),
        );

        // Bulk authorizes per id inside the handler; the executor's single-record gate would gate the whole batch.
        $registry->register(
            ActionDescriptor::make('bulkDeleteRedirects')
                ->authorize('admin.redirects')
                ->handler(BulkDeleteRedirectsAction::class),
        );

        return $registry;
    }
}
