<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Pages;

use Flute\Admin\Packages\Pages\Handlers\AddPageToMenuAction;
use Flute\Admin\Packages\Pages\Handlers\BulkDeletePagesAction;
use Flute\Admin\Packages\Pages\Handlers\CreatePageAction;
use Flute\Admin\Packages\Pages\Handlers\DeleteBlockAction;
use Flute\Admin\Packages\Pages\Handlers\DeletePageAction;
use Flute\Admin\Packages\Pages\Handlers\DeleteSitePageAction;
use Flute\Admin\Packages\Pages\Handlers\EditPageAction;
use Flute\Admin\Packages\Pages\Handlers\OpenPageOnSiteAction;
use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\Packages\Pages\Tables\PageColumns;
use Flute\Admin\Support\HubTabs;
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
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Page as PageEntity;
use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Http\StudioInjector;

/**
 * Pages list at /admin/pages: a page of the site opens in Studio, a title-and-SEO record opens its settings modal;
 * legal documents are a sibling tab.
 */
final class PageListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-pages.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.pages.view';
    }

    /** Studio opens on the live page itself; `?studio=1` asks for the editor shell. */
    public static function studioUrl(string $route): string
    {
        return (string) url(StudioInjector::urlOf($route, [], StudioInjector::SHELL));
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'pages-table', ['title', 'route', 'updatedAt'], []);

        $data = ( new PageListQuery() )->paginate($state);
        $maySite = $ctx->can(EditTarget::PERMISSION);
        $inMenu = $ctx->can('admin.navigation') ? self::menuRoutes() : null;

        $table = Table::make('pages-table')
            ->columns(PageColumns::columns())
            ->searchable(['title', 'route', 'description'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-pages.empty.title'))
            ->emptyView('admin-pages::empty-onboarding')
            ->rowActions([
                RowAction::make('editPage', __('admin-pages.buttons.edit'))
                    ->icon('sl.linear.pen-2')
                    ->color('muted')
                    ->visibleWhen(static fn(array $row): bool => !$row['site'] || $row['route'] !== ''),
                RowAction::make('openPageOnSite', __('admin-pages.buttons.open_on_site'))
                    ->icon('sl.linear.square-arrow-right-up')
                    ->color('muted')
                    ->visibleWhen(static fn(array $row): bool => $row['published'] && $row['route'] !== ''),
                RowAction::make('addPageToMenu', __('admin-pages.buttons.add_to_menu'))
                    ->icon('sl.linear.list')
                    ->color('muted')
                    ->visibleWhen(
                        static fn(array $row): bool => (
                            $inMenu !== null
                            && $row['site']
                            && $row['published']
                            && !$row['home']
                            && $row['route'] !== ''
                            && !isset($inMenu[$row['route']])
                        ),
                    ),
                RowAction::make('deletePage', __('admin-pages.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-pages.confirms.delete_page'))
                    ->visibleWhen(static fn(array $row): bool => !$row['site']),
                RowAction::make('deleteSitePage', __('admin-pages.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-pages.confirms.delete_page'))
                    ->visibleWhen(static fn(array $row): bool => $row['site'] && !$row['home'] && $maySite),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeletePages', __('def.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ]);

        $header = Component::make('page-header', 'pages-header')
            ->props([
                'title' => 'admin-pages.title.list',
                'description' => 'admin-pages.title.description',
                'docs' => 'site/pages',
            ])
            ->children([
                Component::make('button', 'pages-create')->props([
                    'label' => 'admin-pages.buttons.add_page',
                    'icon' => 'sl.linear.add-circle',
                    'variant' => 'primary',
                    'surface' => 'pages.form',
                ]),
            ]);

        return Schema::make([
            $header,
            HubTabs::pages(),
            $table,
        ]);
    }

    /** @return array<string, true> menu item addresses, without a trailing slash */
    private static function menuRoutes(): array
    {
        $routes = [];
        foreach (NavbarItem::query()->where('url', '!=', null)->fetchAll() as $item) {
            if ($item instanceof NavbarItem && $item->url !== null) {
                $routes[rtrim($item->url, '/') ?: '/'] = true;
            }
        }

        return $routes;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('addPageToMenu')->authorize('admin.navigation')->handler(AddPageToMenuAction::class),
        );

        $registry->register(
            ActionDescriptor::make('createPage')->authorize('admin.pages')->handler(CreatePageAction::class),
        );

        $registry->register(
            ActionDescriptor::make('editPage')
                ->authorize('admin.pages')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? PageEntity::findByPK($id)
                        : null,
                    'pages.update',
                    'admin.pages',
                )
                ->handler(EditPageAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deletePage')
                ->authorize('admin.pages')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? PageEntity::findByPK($id)
                        : null,
                    'pages.delete',
                    'admin.pages',
                )
                ->handler(DeletePageAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openPageOnSite')
                ->authorize('admin.pages.view')
                ->handler(OpenPageOnSiteAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteSitePage')->authorize('admin.pages')->handler(DeleteSitePageAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteBlock')
                ->authorize('admin.pages')
                ->authorizeRecord(
                    static function (PageContext $c): ?object {
                        $id = (int) $c->input('block_id');
                        if ($id <= 0) {
                            return null;
                        }
                        $block = PageBlock::findByPK($id);

                        return $block->page ?? null;
                    },
                    'pages.update',
                    'admin.pages',
                )
                ->handler(DeleteBlockAction::class),
        );

        // Bulk authorizes each id individually inside the handler.
        $registry->register(
            ActionDescriptor::make('bulkDeletePages')->authorize('admin.pages')->handler(BulkDeletePagesAction::class),
        );

        return $registry;
    }
}
