<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Pages;

use Flute\Admin\Packages\ApiIntegrations\Handlers\BulkDeleteOAuthClientsAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\DeleteOAuthClientAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\OpenCreateOAuthClientAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\OpenEditOAuthClientAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\RegenerateOAuthSecretAction;
use Flute\Admin\Packages\ApiIntegrations\Queries\OAuthClientListQuery;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientCreateSurface;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientEditSurface;
use Flute\Admin\Packages\ApiIntegrations\Tables\OAuthClientColumns;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\OAuthClient;

/**
 * "Login with your site" clients: third-party apps that sign users in through this CMS's OAuth2/OIDC server; secrets are revealed once. Page permission is `admin.boss`.
 */
final class OAuthClientListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-api-integrations.oauth.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'oauth-clients-table', ['name', 'clientId', 'createdAt'], []);

        $data = ( new OAuthClientListQuery() )->paginate($state);

        $table = Table::make('oauth-clients-table')
            ->columns(OAuthClientColumns::columns())
            ->searchable(['name', 'clientId'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-api-integrations.oauth.empty'))
            ->prop('emptyHint', 'admin-api-integrations.oauth.empty_hint')
            ->prop('emptyIcon', 'sl.linear.plug-circle')
            ->prop('emptyAction', [
                'label' => 'admin-api-integrations.oauth.buttons.add',
                'action' => 'openCreateOAuthClient',
            ])
            ->prop('emptyDocs', Docs::url('integrations/oauth-apps'))
            ->rowActions([
                RowAction::make('openEditOAuthClient', __('admin-api-integrations.buttons.edit'))
                    ->icon('sl.linear.pen')
                    ->color('primary'),
                RowAction::make('regenerateOAuthSecret', __('admin-api-integrations.oauth.buttons.regenerate'))
                    ->icon('sl.linear.refresh')
                    ->color('warning')
                    ->confirmText(__('admin-api-integrations.oauth.confirms.regenerate')),
                RowAction::make('deleteOAuthClient', __('admin-api-integrations.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-api-integrations.oauth.confirms.delete')),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeleteOAuthClients', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ])
            ->rowSurface(OAuthClientEditSurface::ID)
            ->prop('rowSurfaceType', 'modal');

        return Schema::make([
            Component::make('page-header', 'oauth-clients-header')
                ->props([
                    'title' => 'admin-api-integrations.oauth.title.list',
                    'description' => 'admin-api-integrations.oauth.title.description',
                    'icon' => 'sl.linear.plug-circle',
                    'docs' => 'integrations/oauth-apps',
                ])
                ->children([
                    Component::make('button', 'oauth-clients-create')->props([
                        'label' => 'admin-api-integrations.oauth.buttons.add',
                        'icon' => 'sl.linear.add-circle',
                        'variant' => 'primary',
                        'surface' => OAuthClientCreateSurface::ID,
                    ]),
                ]),
            SecretReveal::slot('oauth-clients-reveal'),
            $table,
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('openCreateOAuthClient')
                ->authorize('admin.boss')
                ->handler(OpenCreateOAuthClientAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openEditOAuthClient')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'oauth_clients.update', 'admin.boss')
                ->handler(OpenEditOAuthClientAction::class),
        );

        $registry->register(
            ActionDescriptor::make('regenerateOAuthSecret')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'oauth_clients.regenerate', 'admin.boss')
                ->handler(RegenerateOAuthSecretAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteOAuthClient')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'oauth_clients.delete', 'admin.boss')
                ->handler(DeleteOAuthClientAction::class),
        );

        $registry->register(
            ActionDescriptor::make('bulkDeleteOAuthClients')
                ->authorize('admin.boss')
                ->handler(BulkDeleteOAuthClientsAction::class),
        );

        return $registry;
    }

    /**
     * @return callable(PageContext): ?object
     */
    private function recordResolver(): callable
    {
        return static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? OAuthClient::findByPK($id)
            : null;
    }
}
