<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Surfaces;

use Flute\Admin\Packages\ApiIntegrations\Handlers\UpdateOAuthClientAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\OAuthClient;

/** Edit-client drawer surface; IDOR-gated by SurfaceController before render and re-authorized on update. */
final class OAuthClientEditSurface implements AdminSurface
{
    public const ID = 'oauth-client.edit';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.boss');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('update')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? OAuthClient::findByPK($id)
                        : null,
                    'oauth_clients.update',
                    'admin.boss',
                )
                ->handler(UpdateOAuthClientAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? OAuthClient::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        return 'oauth_clients.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.boss';
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');
        $client = $id > 0 ? OAuthClient::findByPK($id) : null;
        if ($client === null) {
            return null;
        }

        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=update&id=' . $client->id);

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-api-integrations.oauth.title.edit'),
            'icon' => 'sl.linear.plug-circle',
        ]);

        $form = OAuthClientFormBuilder::build($client, $action);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
