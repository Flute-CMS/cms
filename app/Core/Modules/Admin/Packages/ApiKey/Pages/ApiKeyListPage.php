<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Pages;

use Flute\Admin\Packages\ApiKey\Handlers\BulkDeleteApiKeysAction;
use Flute\Admin\Packages\ApiKey\Handlers\DeleteApiKeyAction;
use Flute\Admin\Packages\ApiKey\Handlers\OpenCreateApiKeyAction;
use Flute\Admin\Packages\ApiKey\Handlers\OpenEditApiKeyAction;
use Flute\Admin\Packages\ApiKey\Handlers\RegenerateApiKeyAction;
use Flute\Admin\Packages\ApiKey\Handlers\ToggleApiKeyAction;
use Flute\Admin\Packages\ApiKey\Queries\ApiKeyListQuery;
use Flute\Admin\Packages\ApiKey\Support\PlaygroundCatalog;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyCreateSurface;
use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyEditSurface;
use Flute\Admin\Packages\ApiKey\Tables\ApiKeyColumns;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\ApiKey;

/**
 * API keys: one row per key, then how to call the API and a playground; the one-time secret lands in {@see SecretReveal}.
 */
final class ApiKeyListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-apikey.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'api-keys-table', ['name', 'createdAt', 'lastUsedAt'], ['order']);

        $data = ( new ApiKeyListQuery() )->paginate($state);

        $total = rep(ApiKey::class)->select()->count();
        $active = rep(ApiKey::class)->select()->where('lastUsedAt', '!=', null)->count();

        $table = Table::make('api-keys-table')
            ->header(
                __('admin-apikey.list.title'),
                __('admin-apikey.list.used_of', [
                    ':total' => $total,
                    ':active' => $active,
                ]),
            )
            ->columns(ApiKeyColumns::columns())
            ->cardView('admin-api::key-row')
            ->searchable(['name'])
            ->filters([
                Filter::choices(
                    'order',
                    __('admin-apikey.order.label'),
                    [
                        'used' => (string) __('admin-apikey.order.used'),
                        'name' => (string) __('admin-apikey.order.name'),
                    ],
                    'admin-apikey.order.recent',
                ),
            ])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyView('admin-api::empty')
            ->emptyText(__('admin-apikey.empty.sub'))
            ->bulkActions([
                BulkAction::make('bulkDeleteApiKeys', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ])
            ->rowSurface(ApiKeyEditSurface::ID)
            ->prop('rowSurfaceType', 'modal');

        $intro = view('admin-api::intro', ['baseUrl' => (string) url('/api/v1')])->render();

        return Schema::make([
            Component::make('page-header', 'api-keys-header')
                ->props([
                    'title' => 'admin-apikey.title.list',
                    'description' => 'admin-apikey.title.description',
                    'icon' => 'sl.linear.key',
                    'docs' => 'dev/api',
                ])
                ->children([
                    Component::make('button', 'api-keys-guide')->props([
                        'label' => 'admin-apikey.buttons.guide',
                        'icon' => 'sl.linear.code',
                        'variant' => 'secondary',
                        'href' => '#api-guide',
                    ]),
                    Component::make('button', 'api-keys-create')->props([
                        'label' => 'admin-apikey.buttons.add',
                        'icon' => 'sl.linear.add-circle',
                        'variant' => 'primary',
                        'surface' => ApiKeyCreateSurface::ID,
                    ]),
                ]),
            SecretReveal::slot('api-keys-reveal'),
            $table,
            Component::make('raw', 'api-keys-intro')->props(['html' => $intro]),
            Component::make('api-playground', 'api-keys-playground')->props([
                'presets' => PlaygroundCatalog::presets(),
            ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('openCreateApiKey')->authorize('admin.boss')->handler(OpenCreateApiKeyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openEditApiKey')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'api_keys.update', 'admin.boss')
                ->handler(OpenEditApiKeyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('regenerateApiKey')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'api_keys.regenerate', 'admin.boss')
                ->handler(RegenerateApiKeyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('toggleApiKey')
                ->requiresElevation(
                    static fn(PageContext $c): bool => (
                        (int) $c->input('id') > 0
                        && ApiKey::findByPK((int) $c->input('id'))?->isActive === false
                    ),
                )
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'api_keys.update', 'admin.boss')
                ->handler(ToggleApiKeyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteApiKey')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'api_keys.delete', 'admin.boss')
                ->handler(DeleteApiKeyAction::class),
        );

        // Bulk authorizes each id individually inside the handler.
        $registry->register(
            ActionDescriptor::make('bulkDeleteApiKeys')
                ->authorize('admin.boss')
                ->handler(BulkDeleteApiKeysAction::class),
        );

        return $registry;
    }

    /**
     * @return callable(PageContext): ?object
     */
    private function recordResolver(): callable
    {
        return static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0 ? ApiKey::findByPK($id) : null;
    }
}
