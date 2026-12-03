<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Surfaces;

use Flute\Admin\Packages\ApiIntegrations\Handlers\SaveOAuthClientAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/** Create-client drawer body. No record gate — mints a brand-new client; the page-level admin.boss gate guards it. */
final class OAuthClientCreateSurface implements AdminSurface
{
    public const ID = 'oauth-client.create';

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
            ActionDescriptor::make('save')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(SaveOAuthClientAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=save');

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-api-integrations.oauth.title.create'),
            'icon' => 'sl.linear.plug-circle',
        ]);

        $form = OAuthClientFormBuilder::build(null, $action);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
